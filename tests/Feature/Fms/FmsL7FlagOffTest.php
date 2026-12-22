<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\Transaction;
use App\Services\Fms\FmsOutboxActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7, aturan keras 4: FMS_SYNC_ENABLED bawaan MATI, dan mati = nol permintaan HTTP keluar. Berlaku untuk SEMUA jalur baru L-7:
 * tindakan admin (Lepas, Coba lagi, Kirim ulang manual, Tutup), fms:outbox-backfill, fms:notify-review, fms:outbox-prune, dan
 * fms:send-outbox sesudah Kirim ulang (baris tetap menunggu).
 *
 * Kontrol positif: dengan saklar MENYALA, jalur yang sama tetap tidak membuat permintaan sendiri. HANYA fms:send-outbox yang
 * menghubungi host FMS, dan permintaannya memakai kunci Idempotency yang benar ('lms-tx:<id>' dan 'lms-tx:<id>:r<n>'). Pengamatan
 * memakai Http::fake (FakesFmsServer): $this->outbound mencatat SEMUA permintaan HTTP (termasuk Midtrans), $this->fmsRequests yang
 * sampai ke host FMS tiruan. Tidak ada jaringan sungguhan.
 */
class FmsL7FlagOffTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-04-20 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        Mail::fake();
        config(['fms.review_notify_email' => 'finance.uji@example.test']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Keadaan awal yang mencakup semua jalur baru, dibuat lewat pelunasan nyata (observer; tanpa permintaan FMS).
     *
     * @return array{over: Transaction, rejected: Transaction, unbacked: Transaction, old: FmsOutbox}
     */
    private function scenario(): array
    {
        // Dua baris perlu_ditinjau OVER_LIMIT (staging untuk Lepas, produksi untuk Tutup).
        $over = $this->queueSale('6000000.00', ['price' => 6000000]);

        // Staging: pernah ditolak FMS (untuk Kirim ulang manual). Produksi: gagal (untuk Coba lagi).
        $rejected = $this->queueSale('150000.00');
        DB::table('fms_outbox')->where('id', $this->saleRow($rejected, 'staging')->id)->update([
            'status' => FmsOutbox::STATUS_NEEDS_REVIEW, 'alasan_kode' => 'PERIOD_CLOSED', 'alasan_catatan' => 'PERIOD_CLOSED: uji',
            'attempts' => 1, 'last_http_status' => 422, 'last_reason' => 'PERIOD_CLOSED', 'next_attempt_at' => null,
        ]);
        DB::table('fms_outbox')->where('id', $this->saleRow($rejected, 'produksi')->id)->update([
            'status' => FmsOutbox::STATUS_FAILED, 'attempts' => 1, 'last_http_status' => 403, 'next_attempt_at' => null,
        ]);

        // Transaksi lunas yang belum punya baris outbox (kandidat backfill).
        $unbacked = $this->queueSale('150000.00');
        FmsOutbox::where('transaction_id', $unbacked->id)->delete();

        // Baris terkirim yang sudah melewati umur retensi (kandidat prune).
        $old = $this->outboxRow([
            'status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'alasan_catatan' => null,
            'receipt_number' => 'LMS-2027-000009', 'sent_at' => now()->subDays(100),
        ]);

        return ['over' => $over, 'rejected' => $rejected, 'unbacked' => $unbacked, 'old' => $old];
    }

    /**
     * Jalankan SEMUA jalur baru selain pengirim, lalu pastikan tidak ada permintaan HTTP baru.
     *
     * @return array<string, int> id baris hasil tindakan (kunci: nama tindakan)
     */
    private function runNewPaths(array $s): array
    {
        $admin = $this->adminUser();
        $actions = app(FmsOutboxActions::class);
        $before = count($this->outbound);
        $beforeFms = count($this->fmsRequests);
        $ids = [];

        // Notifikasi lebih dulu: tindakan di bawah menghabiskan baris perlu_ditinjau, dan email harus punya baris untuk dilaporkan.
        foreach ([['fms:notify-review', ['--dry-run' => true]], ['fms:notify-review', []]] as [$command, $options]) {
            $this->assertSame(0, Artisan::call($command, $options), $command.' '.json_encode($options).': '.Artisan::output());
            $this->assertSame($before, count($this->outbound), $command.' '.json_encode($options).' tidak boleh membuat permintaan HTTP');
        }

        $steps = [
            FmsTindakanAdmin::AKSI_LEPAS => $this->saleRow($s['over'], 'staging')->id,
            FmsTindakanAdmin::AKSI_TUTUP => $this->saleRow($s['over'], 'produksi')->id,
            FmsTindakanAdmin::AKSI_COBA_LAGI => $this->saleRow($s['rejected'], 'produksi')->id,
            FmsTindakanAdmin::AKSI_KIRIM_ULANG => $this->saleRow($s['rejected'], 'staging')->id,
        ];

        foreach ($steps as $action => $id) {
            $result = $actions->perform($action, $id, $admin, 'Catatan uji untuk tindakan '.$action.'.');
            $this->assertTrue($result->ok, $action.': '.$result->message);
            $this->assertSame($before, count($this->outbound), 'tindakan '.$action.' tidak boleh membuat permintaan HTTP');
            $ids[$action] = $id;
        }

        foreach ([['fms:outbox-backfill', []], ['fms:outbox-backfill', ['--apply' => true]], ['fms:outbox-prune', ['--dry-run' => true]], ['fms:outbox-prune', []]] as [$command, $options]) {
            $this->assertSame(0, Artisan::call($command, $options), $command.' '.json_encode($options).': '.Artisan::output());
            $this->assertSame($before, count($this->outbound), $command.' '.json_encode($options).' tidak boleh membuat permintaan HTTP');
        }

        $this->assertSame($beforeFms, count($this->fmsRequests), 'tidak ada permintaan ke host FMS');

        return $ids;
    }

    public function test_saklar_mati_semua_jalur_baru_membuat_nol_permintaan_dan_pengirim_tidak_mengirim_apa_pun(): void
    {
        $this->assertFalse(\App\Support\FmsConfig::syncEnabled(), 'prasyarat: saklar mati (bawaan)');
        $s = $this->scenario();
        $this->assertNoFmsRequests('pelunasan (observer) tanpa permintaan FMS');
        $baseline = count($this->outbound);

        $ids = $this->runNewPaths($s);

        // Efek tindakan nyata (bukan tes kosong): Lepas, Coba lagi, Kirim ulang -> menunggu; Tutup -> ditutup; backfill membuat baris; notify mengirim email; prune membersihkan.
        $status = fn (int $id) => DB::table('fms_outbox')->where('id', $id)->value('status');
        $this->assertSame(FmsOutbox::STATUS_PENDING, $status($ids['lepas']));
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $status($ids['tutup']));
        $this->assertSame(FmsOutbox::STATUS_PENDING, $status($ids['coba_lagi']));
        $this->assertSame(FmsOutbox::STATUS_PENDING, $status($ids['kirim_ulang']));
        $this->assertSame(1, (int) DB::table('fms_outbox')->where('id', $ids['kirim_ulang'])->value('percobaan_manual'));
        $this->assertSame(2, FmsOutbox::where('transaction_id', $s['unbacked']->id)->count(), 'backfill --apply membuat baris');
        Mail::assertSentCount(1);
        $this->assertNotNull(DB::table('fms_outbox')->where('id', $s['old']->id)->value('pii_purged_at'), 'prune berjalan walau saklar mati (retensi bukan pengiriman)');

        // Pengirim sesudah semua itu: saklar mati, tidak ada permintaan, dan baris menunggu tetap menunggu.
        $pending = FmsOutbox::where('status', FmsOutbox::STATUS_PENDING)->pluck('id')->sort()->values()->all();
        $this->assertNotSame([], $pending);
        $this->assertSame(0, Artisan::call('fms:send-outbox'));
        $this->assertStringContainsString('FMS_SYNC_ENABLED mati', Artisan::output());
        $this->assertSame($baseline, count($this->outbound), 'saklar mati: pengirim juga nol permintaan');
        $this->assertNoFmsRequests();
        $this->assertSame($pending, FmsOutbox::where('status', FmsOutbox::STATUS_PENDING)->pluck('id')->sort()->values()->all(), 'baris menunggu tetap menunggu');
    }

    public function test_saklar_menyala_jalur_baru_tetap_tanpa_permintaan_sendiri_hanya_pengirim_yang_mengirim_dengan_kunci_benar(): void
    {
        $this->enableFmsSync();
        $s = $this->scenario();
        $ids = $this->runNewPaths($s);

        $this->assertSame(1, (int) DB::table('fms_outbox')->where('id', $ids['kirim_ulang'])->value('percobaan_manual'));

        // Hanya sekarang pengirim berjalan.
        $this->assertSame(0, Artisan::call('fms:send-outbox'), Artisan::output());

        $this->assertNotSame([], $this->fmsRequests, 'pengirim mengirim');
        $keys = $this->fmsKeysSentTo('staging');
        $this->assertContains('lms-tx:'.$s['over']->id, $keys, 'baris yang dilepas: kunci biasa');
        $this->assertContains('lms-tx:'.$s['rejected']->id.':r1', $keys, 'Kirim ulang manual ke-1: kunci :r1');
        $this->assertContains('lms-tx:'.$s['unbacked']->id, $keys, 'baris backfill: kunci biasa');
        $this->assertContains('lms-tx:'.$s['rejected']->id, $this->fmsKeysSentTo('produksi'), 'Coba lagi: kunci biasa (isi dan kunci tidak berubah)');

        foreach ($this->fmsRequests as $entry) {
            $this->assertSame('POST', $entry['request']->method());
            $this->assertSame('fms-'.$entry['target'].'.example.test', parse_url($entry['request']->url(), PHP_URL_HOST));
            $this->assertSignedFor($entry['request'], $entry['target']);
        }

        // Baris yang ditutup tidak pernah dikirim, dan tidak ada kwitansi ganda untuk transaksi yang sama di satu target.
        $this->assertNotContains('lms-tx:'.$s['over']->id, $this->fmsKeysSentTo('produksi'));
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $this->saleRow($s['over'], 'produksi')->status);
        $this->assertSame(count($this->fmsRequests), $this->fmsReceiptCount('staging') + $this->fmsReceiptCount('produksi'), 'tiap permintaan menghasilkan tepat satu kwitansi (tanpa ganda)');
    }

    public function test_pelunasan_dan_penandaan_d3_oleh_observer_tidak_membuat_permintaan_ke_fms_saat_saklar_mati_maupun_menyala(): void
    {
        foreach ([false, true] as $enabled) {
            if ($enabled) {
                $this->enableFmsSync();
            }

            $before = count($this->fmsRequests);
            $trx = $this->queueSale('6000000.00', ['price' => 6000000]);
            Transaction::find($trx->id)->markNeedsReview('Ditandai D3 uji.');
            app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_TUTUP, $this->saleRow($trx, 'staging')->id, $this->adminUser(), 'Ditutup pada uji observer.');

            $this->assertSame($before, count($this->fmsRequests), 'saklar '.($enabled ? 'menyala' : 'mati').': observer dan tindakan tidak menghubungi FMS');
        }

        $this->assertOnlyMidtransCalls();
    }
}
