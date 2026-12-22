<?php

namespace Tests\Feature\Fms;

use App\Mail\FmsReviewSummaryMail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\Transaction;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsReviewNotifier;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (butir e): `php artisan fms:notify-review`, email ringkasan ke finance bila ada baris outbox perlu_ditinjau yang BARU.
 *
 * Saluran belum dikonfirmasi (0-B), jadi rancangannya konservatif: alamat dari FMS_REVIEW_NOTIFY_EMAIL (KOSONG = MATI), hanya hitungan
 * per alasan dan target di email (tanpa data pembeli), tidak ada email di observer atau di dalam transaksi pelunasan, dan kegagalan
 * email tidak menjatuhkan apa pun. Penanda "sudah diberi tahu" ada di fms_outbox.finance_notified_at.
 *
 * Saklar FMS_SYNC_ENABLED SENGAJA tidak mematikan notifikasi: yang dilaporkan adalah antrean internal, yang terisi walau pengiriman ke
 * FMS mati (mode bayangan, atau sebelum kredensial dipasang), dan finance justru perlu tahu baris mana yang menunggu keputusan.
 * Notifikasi tidak memakai Http sama sekali, jadi "mati = nol permintaan keluar" tetap berlaku. Semua email diuji dengan Mail::fake
 * atau transport tiruan; tidak ada email sungguhan dan tidak ada jaringan.
 */
class FmsReviewNotifyTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const ALAMAT = 'finance.uji@example.test';

    /** Cap waktu jam 10.05.03 WIB: cron per jam yang tidak persis tepat waktu. */
    private const NOW = '2027-02-10 03:05:03'; // UTC

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        config(['fms.review_notify_email' => self::ALAMAT, 'fms.review_notify_interval' => 60]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------------------------------------ pembantu

    /** @return array{0: int, 1: string} */
    private function notify(array $options = []): array
    {
        $code = Artisan::call('fms:notify-review', $options);

        return [$code, Artisan::output()];
    }

    /** Baris perlu_ditinjau penjualan langsung (OVER_LIMIT bawaan). */
    private function reviewSale(array $attributes = []): FmsOutbox
    {
        return $this->outboxRow($attributes);
    }

    /** Entri tinjauan internal (tidak pernah dikirim). */
    private function internalEntry(string $dedupe = 'dup:KODE-UJI-1'): FmsOutbox
    {
        return $this->outboxRow([
            'kind' => FmsOutbox::KIND_REVIEW, 'target' => FmsOutbox::TARGET_REVIEW, 'dedupe_key' => $dedupe,
            'alasan_kode' => FmsOutbox::REASON_DUPLICATE_PAYMENT, 'alasan_catatan' => 'DUPLICATE_PAYMENT: uji',
            'payload_json' => null, 'payload_sha256' => null,
        ]);
    }

    private function marker(FmsOutbox|int $row): ?string
    {
        return DB::table('fms_outbox')->where('id', $row instanceof FmsOutbox ? $row->id : $row)->value('finance_notified_at');
    }

    private function markedCount(): int
    {
        return DB::table('fms_outbox')->whereNotNull('finance_notified_at')->count();
    }

    // ------------------------------------------------------------------------------------------------------- mati bila alamat kosong

    public function test_alamat_kosong_atau_tidak_sah_mematikan_notifikasi_tanpa_email_dan_tanpa_penanda(): void
    {
        $this->reviewSale();
        $this->internalEntry();
        $updatedAt = DB::table('fms_outbox')->pluck('updated_at', 'id')->all();

        foreach (['', '   ', 'bukan-alamat-email', 'a@b', 'dua@example.test, tiga@example.test'] as $value) {
            Mail::fake();
            config(['fms.review_notify_email' => $value]);
            $before = count($this->outbound);

            [$code, $output] = $this->notify();

            $this->assertSame(0, $code, 'alamat '.json_encode($value));
            $this->assertStringContainsString('MATI', $output);
            $this->assertStringContainsString('FMS_REVIEW_NOTIFY_EMAIL', $output);
            $this->assertSame(1, substr_count(trim($output), "\n") + 1, 'satu baris saja per eksekusi');
            Mail::assertNothingSent();
            Mail::assertNothingQueued();
            $this->assertSame(0, $this->markedCount(), 'tidak ada penanda yang ditulis saat mati');
            $this->assertSame($before, count($this->outbound), 'tidak ada permintaan HTTP');
        }

        $this->assertSame($updatedAt, DB::table('fms_outbox')->pluck('updated_at', 'id')->all(), 'baris tidak disentuh sama sekali');
        $this->assertNull(FmsConfig::reviewNotifyEmail());
    }

    public function test_bawaan_konfigurasi_adalah_mati_dan_contoh_env_tidak_memuat_alamat(): void
    {
        // Dibaca dari sumbernya (bukan config() yang sudah diisi setUp atau env mesin ini): bawaan HARUS kosong = mati.
        $this->assertStringContainsString("(string) env('FMS_REVIEW_NOTIFY_EMAIL', '')", (string) file_get_contents(base_path('config/fms.php')));
        $example = (string) file_get_contents(base_path('.env.example'));
        $this->assertMatchesRegularExpression('/^FMS_REVIEW_NOTIFY_EMAIL=$/m', $example, 'contoh env: nilai kosong (mati)');
        $this->assertSame(60, FmsConfig::reviewNotifyIntervalMinutes());
    }

    // ------------------------------------------------------------------------------------------------------------ satu email, sekali

    public function test_baris_baru_dikirim_dalam_tepat_satu_email_dengan_hitungan_lalu_ditandai_dan_tidak_dikirim_dua_kali(): void
    {
        Mail::fake();
        $a = $this->reviewSale();
        $b = $this->reviewSale();
        $c = $this->reviewSale(['target' => 'produksi']);
        $d = $this->reviewSale(['alasan_kode' => FmsOutbox::REASON_MANUAL_PAYMENT, 'alasan_catatan' => 'MANUAL_PAYMENT: uji']);
        $internal = $this->internalEntry();
        // Bukan perlu_ditinjau: tidak pernah diberi tahu.
        $others = [
            $this->outboxRow(['status' => FmsOutbox::STATUS_PENDING, 'alasan_kode' => null, 'alasan_catatan' => null]),
            $this->outboxRow(['status' => FmsOutbox::STATUS_SENT, 'alasan_kode' => null, 'alasan_catatan' => null, 'receipt_number' => 'LMS-2027-000001']),
            $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'alasan_catatan' => null]),
            $this->outboxRow(['status' => FmsOutbox::STATUS_CLOSED, 'ditutup_at' => now()]),
        ];
        $updatedAt = DB::table('fms_outbox')->pluck('updated_at', 'id')->all();
        $before = count($this->outbound);

        [$code, $output] = $this->notify();

        $this->assertSame(0, $code, $output);
        Mail::assertSentCount(1);
        Mail::assertSent(FmsReviewSummaryMail::class, function (FmsReviewSummaryMail $mail) {
            $this->assertTrue($mail->hasTo(self::ALAMAT));
            $this->assertSame(['MANUAL_PAYMENT' => 1, 'OVER_LIMIT' => 3], $mail->byReason);
            $this->assertSame(['produksi' => 1, 'staging' => 3], $mail->byTarget);
            $this->assertSame(1, $mail->internalReviews);
            $this->assertSame(5, $mail->total);
            $this->assertSame('Outbox FMS: 5 baris perlu ditinjau', $mail->envelope()->subject);
            $this->assertSame(route('admin.fms-outbox.index'), $mail->url);

            $html = $mail->render();
            $this->assertStringContainsString('5 baris outbox FMS perlu ditinjau', $html);
            $this->assertStringContainsString('Nominal di atas batas', $html);
            $this->assertStringContainsString('(OVER_LIMIT)', $html);
            $this->assertStringContainsString('Pelunasan manual', $html);
            $this->assertStringContainsString('Tinjauan internal', $html);
            $this->assertStringContainsString('href="'.route('admin.fms-outbox.index').'"', $html);
            $this->assertStringContainsString('10 Feb 2027, 10:05 WIB', $html, 'tanggal baris tertua dalam WIB');

            return true;
        });

        foreach ([$a, $b, $c, $d, $internal] as $row) {
            $this->assertSame(now()->format('Y-m-d H:i:s'), $this->marker($row), 'penanda terisi dengan cap eksekusi');
        }

        foreach ($others as $row) {
            $this->assertNull($this->marker($row), 'status selain perlu_ditinjau tidak diberi tahu');
        }

        $this->assertSame($updatedAt, DB::table('fms_outbox')->pluck('updated_at', 'id')->all(), 'penanda tidak mengubah updated_at baris');
        $this->assertSame($before, count($this->outbound), 'nol permintaan HTTP');
        $this->assertStringContainsString('Selesai: 1 email ringkasan untuk 5 baris', $output);
        $this->assertStringNotContainsString(self::ALAMAT, $output, 'keluaran tidak mencetak alamat penerima');

        // Eksekusi berikutnya (sekarang juga, dan sesudah jeda): tidak ada baris baru, jadi tidak ada email kedua.
        [$code2, $output2] = $this->notify();
        $this->assertSame(0, $code2);
        $this->assertSame('', trim($output2), 'tanpa pekerjaan: tidak mencetak apa pun');
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addMinutes(61));
        $this->notify();
        $this->notify();
        Mail::assertSentCount(1);
    }

    public function test_baris_yang_sudah_ditandai_proses_lain_tidak_diklaim_lagi(): void
    {
        Mail::fake();
        $claimedElsewhere = $this->reviewSale();
        DB::table('fms_outbox')->where('id', $claimedElsewhere->id)->update(['finance_notified_at' => '2027-02-09 01:00:00']);
        $fresh = $this->reviewSale();

        $this->notify();

        Mail::assertSent(FmsReviewSummaryMail::class, fn (FmsReviewSummaryMail $mail) => $mail->total === 1);
        $this->assertSame('2027-02-09 01:00:00', $this->marker($claimedElsewhere), 'penanda lama dipertahankan');
        $this->assertSame(now()->format('Y-m-d H:i:s'), $this->marker($fresh));
    }

    public function test_dry_run_menghitung_tanpa_menandai_dan_tanpa_mengirim(): void
    {
        Mail::fake();
        $this->reviewSale();
        $this->reviewSale(['target' => 'produksi']);
        $this->internalEntry();

        [$code, $output] = $this->notify(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('[DRY-RUN]', $output);
        $this->assertStringContainsString('belum diberi tahu: 3', $output);
        $this->assertStringContainsString('OVER_LIMIT: 2', $output);
        $this->assertStringContainsString('tinjauan internal', $output);
        $this->assertStringContainsString('Akan dikirim pada eksekusi ini: 1 email ringkasan', $output);
        Mail::assertNothingSent();
        $this->assertSame(0, $this->markedCount());

        // Dry-run tanpa baris baru: tidak ada yang akan dikirim.
        DB::table('fms_outbox')->update(['status' => FmsOutbox::STATUS_CLOSED]);
        [, $empty] = $this->notify(['--dry-run' => true]);
        $this->assertStringContainsString('Tidak ada yang akan dikirim: tidak ada baris baru', $empty);
    }

    // --------------------------------------------------------------------------------------------- ditahan lagi dan tindakan admin

    public function test_baris_yang_dilepas_lalu_ditahan_lagi_diberi_tahu_lagi_dan_yang_tidak_berubah_tidak(): void
    {
        Mail::fake();
        $trx = $this->queueSale('6000000.00', ['price' => 6000000]);
        $staging = $this->saleRow($trx, 'staging');
        $produksi = $this->saleRow($trx, 'produksi');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $staging->status);

        $this->notify();
        Mail::assertSent(FmsReviewSummaryMail::class, fn (FmsReviewSummaryMail $mail) => $mail->total === 2);
        $this->assertNotNull($this->marker($staging));
        $this->assertNotNull($this->marker($produksi));

        // Admin melepas baris staging: keluar dari perlu_ditinjau, penanda dikosongkan.
        $result = app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_LEPAS, $staging->id, $this->adminUser(), 'Sudah dicek finance, boleh lanjut.');
        $this->assertTrue($result->ok, $result->message);
        $this->assertNull($this->marker($staging), 'Lepas mengosongkan penanda');
        $this->assertNotNull($this->marker($produksi), 'baris lain tidak disentuh');

        // D3 menandai transaksi lagi: baris staging (menunggu) ditahan kembali, baris produksi hanya digabung alasannya.
        $trx->fresh()->markNeedsReview('Nominal tidak cocok, perlu dicek ulang.');
        $held = $staging->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $held->status);
        $this->assertNull($held->dilepas_at, 'hold menggugurkan persetujuan lama');
        $this->assertNull($this->marker($staging), 'hold mengosongkan penanda');
        $this->assertNotNull($this->marker($produksi), 'baris yang tidak pernah keluar dari perlu_ditinjau tidak diberi tahu ulang');

        // Dalam jeda: ditunda. Sesudah jeda: tepat satu baris yang diberi tahu lagi.
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addMinutes(61));
        $this->notify();

        Mail::assertSentCount(2);
        Mail::assertSent(FmsReviewSummaryMail::class, fn (FmsReviewSummaryMail $mail) => $mail->total === 1 && $mail->byReason === [$held->alasan_kode => 1] && $mail->byTarget === ['staging' => 1]);
        $this->assertNotNull($this->marker($staging));
    }

    public function test_coba_lagi_dan_kirim_ulang_manual_juga_mengosongkan_penanda(): void
    {
        $admin = $this->adminUser();
        $actions = app(FmsOutboxActions::class);

        // Coba lagi: baris gagal.
        $failed = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'alasan_catatan' => null]);
        DB::table('fms_outbox')->where('id', $failed->id)->update(['finance_notified_at' => '2027-02-09 01:00:00']);
        $result = $actions->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $failed->id, $admin, 'Kredensial sudah dibetulkan.');
        $this->assertTrue($result->ok, $result->message);
        $this->assertNull($this->marker($failed));

        // Kirim ulang manual: baris yang ditolak FMS (422) pada transaksi nyata.
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->fmsRejectReason = 'PERIOD_CLOSED';
        app(FmsOutboxSender::class)->run();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
        $this->assertSame('PERIOD_CLOSED', $row->alasan_kode);
        DB::table('fms_outbox')->where('id', $row->id)->update(['finance_notified_at' => '2027-02-09 01:00:00']);

        $this->fmsRejectReason = null;
        $result = $actions->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row->id, $admin, 'Periode sudah dibuka kembali di FMS.');
        $this->assertTrue($result->ok, $result->message);
        $this->assertNull($this->marker($row), 'Kirim ulang mengosongkan penanda');
    }

    public function test_tutup_tidak_mengubah_penanda_dan_baris_ditutup_tidak_pernah_diberi_tahu_lagi(): void
    {
        Mail::fake();
        $row = $this->reviewSale();
        $this->notify();
        $this->assertNotNull($this->marker($row));

        $result = app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_TUTUP, $row->id, $this->adminUser(), 'Uang dikembalikan lewat Midtrans.');
        $this->assertTrue($result->ok, $result->message);

        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addDay());
        $this->notify();
        Mail::assertSentCount(1);
    }

    // --------------------------------------------------------------------------------------------------------------- anti-banjir

    public function test_anti_banjir_satu_email_per_jeda_dan_yang_menumpuk_dikirim_sesudahnya(): void
    {
        Mail::fake();
        $first = $this->reviewSale();

        $this->notify(); // 10.05.03 WIB
        Mail::assertSentCount(1);

        // Baris baru datang dalam jeda: tetap "baru", tidak ada email.
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addMinutes(10));
        $second = $this->reviewSale();
        [, $deferred] = $this->notify();
        $this->assertStringContainsString('Ditunda', $deferred);
        $this->assertStringContainsString('belum diberi tahu: 1', $deferred);
        Mail::assertSentCount(1);
        $this->assertNull($this->marker($second), 'baris yang ditunda tetap baru');

        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addMinutes(30));
        $third = $this->reviewSale(['target' => 'produksi']);
        $this->notify();
        Mail::assertSentCount(1);

        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addMinutes(58));
        $this->notify();
        Mail::assertSentCount(1); // toleransi hanya 90 detik, bukan satu jam

        // Sesudah jeda: satu email untuk semua yang menumpuk.
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addMinutes(61));
        $this->notify();
        Mail::assertSentCount(2);
        Mail::assertSent(FmsReviewSummaryMail::class, fn (FmsReviewSummaryMail $mail) => $mail->total === 2 && $mail->byTarget === ['produksi' => 1, 'staging' => 1]);
        $this->assertNotNull($this->marker($second));
        $this->assertNotNull($this->marker($third));
        $this->assertNotNull($this->marker($first));
    }

    public function test_cron_per_jam_yang_bergeser_beberapa_detik_tidak_melewatkan_satu_putaran(): void
    {
        Mail::fake();
        $this->reviewSale();
        $this->notify(); // 03.05.03 UTC
        Mail::assertSentCount(1);

        // Cron jam berikutnya jalan pada 04.05.02: satu detik KURANG dari 60 menit penuh sesudah email terakhir (03.05.03). Tetap dikirim.
        Carbon::setTestNow(Carbon::parse('2027-02-10 04:05:02', 'UTC'));
        $this->reviewSale();
        $this->notify();

        Mail::assertSentCount(2);
    }

    public function test_jeda_mengikuti_pengaturan_menit_dan_nilai_tidak_sah_jatuh_ke_bawaan(): void
    {
        Mail::fake();
        config(['fms.review_notify_interval' => 15]);
        $this->reviewSale();
        $this->notify();

        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addMinutes(10));
        $this->reviewSale();
        $this->notify();
        Mail::assertSentCount(1);

        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addMinutes(16));
        $this->notify();
        Mail::assertSentCount(2);

        foreach ([0, -5, 'abc'] as $bad) {
            config(['fms.review_notify_interval' => $bad]);
            $this->assertSame(60, FmsConfig::reviewNotifyIntervalMinutes());
        }
    }

    public function test_batas_baris_per_eksekusi_dan_bongkahan_klaim(): void
    {
        Mail::fake();
        $rows = collect(range(1, 5))->map(fn () => $this->reviewSale());
        $notifier = app(FmsReviewNotifier::class);

        // Bongkahan 2, batas 3: tiga baris pertama (urut id) diklaim.
        $report = $notifier->run(false, 2, 3);

        $this->assertSame(3, $report->notified);
        $this->assertTrue($report->limitReached);
        $this->assertTrue($report->mailSent);
        $this->assertSame([true, true, true, false, false], $rows->map(fn (FmsOutbox $row) => $this->marker($row) !== null)->all());
        Mail::assertSent(FmsReviewSummaryMail::class, fn (FmsReviewSummaryMail $mail) => $mail->total === 3);

        // Dalam jeda tidak ada email lagi; sesudah jeda sisanya (2 baris) diberi tahu.
        $this->assertTrue($notifier->run()->deferred);
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC')->addMinutes(61));
        $rest = $notifier->run();

        $this->assertSame(2, $rest->notified);
        $this->assertFalse($rest->limitReached);
        $this->assertSame(5, $this->markedCount());
        Mail::assertSentCount(2);
    }

    // -------------------------------------------------------------------------------------------------------- kegagalan pengiriman

    public function test_kegagalan_mengirim_email_tidak_melempar_melepas_klaim_dan_dicoba_lagi_pada_eksekusi_berikutnya(): void
    {
        $older = $this->reviewSale();
        DB::table('fms_outbox')->where('id', $older->id)->update(['finance_notified_at' => '2027-02-08 01:00:00']);
        $a = $this->reviewSale();
        $b = $this->reviewSale(['target' => 'produksi']);

        // Transport yang selalu gagal, dengan pesan galat yang memuat alamat dan host (tidak boleh sampai ke log).
        Mail::extend('gagal-uji', fn () => new GagalKirimTransport);
        config(['mail.default' => 'gagal-uji', 'mail.mailers.gagal-uji' => ['transport' => 'gagal-uji']]);
        $before = count($this->outbound);

        [$code, $output] = $this->notify();

        $this->assertSame(0, $code, 'kegagalan email tidak menjatuhkan perintah: '.$output);
        $this->assertStringContainsString('Email GAGAL dikirim', $output);
        $this->assertNull($this->marker($a), 'klaim dilepas');
        $this->assertNull($this->marker($b), 'klaim dilepas');
        $this->assertSame('2027-02-08 01:00:00', $this->marker($older), 'penanda lama (cap berbeda) tidak ikut dilepas');
        $this->assertSame($before, count($this->outbound), 'nol permintaan HTTP');

        $log = implode("\n", $this->loggedLines);
        $this->assertStringContainsString('fms.notify_failed', $log);
        $this->assertStringContainsString(str_replace('\\', '\\\\', TransportException::class), $log, 'hanya kelas galat yang dicatat');
        $this->assertStringNotContainsString(self::ALAMAT, $log);
        $this->assertStringNotContainsString('smtp.example.test', $log);
        $this->assertStringNotContainsString(self::ALAMAT, $output);
        $this->assertStringNotContainsString('smtp.example.test', $output);

        // Eksekusi berikutnya (email pulih): baris yang sama dikirim, dan hanya sekali.
        Mail::fake();
        config(['mail.default' => 'array']);
        $this->notify();

        Mail::assertSentCount(1);
        Mail::assertSent(FmsReviewSummaryMail::class, fn (FmsReviewSummaryMail $mail) => $mail->total === 2);
        $this->assertNotNull($this->marker($a));
        $this->assertNotNull($this->marker($b));
    }

    public function test_galat_ganda_email_lalu_database_dilaporkan_jelas_dengan_status_gagal(): void
    {
        $row = $this->reviewSale();
        Mail::extend('gagal-uji', fn () => new GagalKirimTransport);
        config(['mail.default' => 'gagal-uji', 'mail.mailers.gagal-uji' => ['transport' => 'gagal-uji']]);

        // Simulasi galat database HANYA pada UPDATE yang melepas klaim (set finance_notified_at = NULL). Klaim sendiri (cap non-null)
        // lolos. Tanpa DDL (pemicu) supaya transaksi tes tidak ter-commit.
        $armed = true;
        DB::beforeExecuting(function (string $query, array $bindings) use (&$armed) {
            if ($armed && str_starts_with($query, 'update `fms_outbox` set `finance_notified_at` = ?') && array_key_exists(0, $bindings) && $bindings[0] === null) {
                throw new \PDOException('simulasi galat database');
            }
        });

        try {
            [$code, $output] = $this->notify();
        } finally {
            $armed = false;
        }

        $this->assertSame(1, $code, 'galat ganda: status gagal');
        $this->assertStringContainsString('tidak dapat dilepas', $output);
        $this->assertStringContainsString('fms.notify_failed', implode("\n", $this->loggedLines));
        $this->assertStringContainsString('fms.notify_release_failed', implode("\n", $this->loggedLines));
        $this->assertNotNull($this->marker($row), 'inilah keadaan yang dilaporkan: penanda tertinggal');
        $this->assertStringNotContainsString('simulasi galat database', implode("\n", $this->loggedLines).$output, 'pesan galat database tidak dicatat');
    }

    // ------------------------------------------------------------------------------------------------------------------ isi email

    public function test_isi_email_tanpa_nama_email_npwp_kode_transaksi_nominal_atau_catatan_pembeli(): void
    {
        Mail::fake();
        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => 'Budi Santoso Uji', 'email' => 'budi.santoso.uji@example.test'])->save();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 6000000, 'title' => 'Kursus Rahasia Uji']));
        $trx->update(['invoice_requested' => true, 'company_name' => 'PT Rahasia Palsu', 'company_npwp' => '998877665544332', 'company_address' => 'Jl. Rahasia 1']);
        $this->pay($trx->code, '6000000.00')->assertOk();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::REASON_OVER_LIMIT, $row->alasan_kode);
        $secrets = [
            'Budi Santoso Uji', 'budi.santoso.uji@example.test', 'PT Rahasia Palsu', '998877665544332', '99.887.766', 'Jl. Rahasia 1',
            'Kursus Rahasia Uji', $trx->code, (string) $row->order_id, '6000000', '6.000.000', (string) $row->alasan_catatan, (string) $row->payload_sha256,
        ];

        $this->notify();

        Mail::assertSent(FmsReviewSummaryMail::class, function (FmsReviewSummaryMail $mail) use ($secrets) {
            $haystack = $mail->render()."\n".$mail->envelope()->subject."\n".json_encode([$mail->byReason, $mail->byTarget, $mail->internalReviews, $mail->total, $mail->url]);

            foreach (array_filter($secrets) as $secret) {
                $this->assertStringNotContainsString($secret, $haystack, 'email memuat data yang tidak boleh ada');
            }

            // Nama kolom payload juga tidak ikut.
            foreach (['buyer', 'npwp', 'payload', 'order_id'] as $word) {
                $this->assertStringNotContainsString($word, $haystack);
            }

            return true;
        });
        $this->assertLogsAreClean([...$this->secretNeedles(), 'Budi Santoso Uji', 'budi.santoso.uji@example.test', '998877665544332']);
    }

    public function test_keluaran_perintah_tanpa_alamat_id_baris_atau_data_pembeli(): void
    {
        Mail::fake();
        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => 'Siti Keluaran Uji', 'email' => 'siti.keluaran@example.test'])->save();
        $trx = $this->queueSale('6000000.00', ['price' => 6000000], $buyer);

        [, $output] = $this->notify();
        [, $dry] = $this->notify(['--dry-run' => true]);

        foreach ([$output, $dry] as $text) {
            foreach ([self::ALAMAT, 'Siti Keluaran Uji', 'siti.keluaran@example.test', $trx->code, '6000000', 'example.test'] as $secret) {
                $this->assertStringNotContainsString($secret, $text);
            }
        }
    }

    // ------------------------------------------------------------------------------------------------ tanpa jaringan dan tanpa observer

    public function test_saklar_fms_mati_tidak_mematikan_notifikasi_dan_tidak_ada_permintaan_ke_fms(): void
    {
        Mail::fake();
        $this->assertFalse(FmsConfig::syncEnabled(), 'prasyarat: saklar pengiriman mati (bawaan)');
        $this->queueSale('6000000.00', ['price' => 6000000]);
        $before = count($this->outbound);

        $this->notify();

        Mail::assertSentCount(1);
        Mail::assertSent(FmsReviewSummaryMail::class, fn (FmsReviewSummaryMail $mail) => $mail->total === 2);
        $this->assertNoFmsRequests('notifikasi tidak pernah menghubungi FMS');
        $this->assertSame($before, count($this->outbound), 'nol permintaan HTTP sama sekali');
    }

    public function test_pelunasan_yang_menghasilkan_baris_perlu_ditinjau_tidak_mengirim_email_di_observer_atau_transaksi(): void
    {
        Mail::fake();
        $trx = $this->queueSale('6000000.00', ['price' => 6000000]);

        $this->assertSame('paid', $trx->status);
        $this->assertSame([FmsOutbox::STATUS_NEEDS_REVIEW, FmsOutbox::STATUS_NEEDS_REVIEW], $this->saleRows($trx)->pluck('status')->all());
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        $this->assertSame(0, $this->markedCount(), 'penanda hanya ditulis perintah terjadwal');
        $this->assertNoFmsRequests();

        // D3 menandai transaksi lunas (jalur observer lain): tetap tanpa email.
        Transaction::find($trx->id)->markNeedsReview('Ditandai D3 setelah lunas.');
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_perintah_tidak_terdaftar_di_scheduler_dan_tidak_membaca_kredensial_fms(): void
    {
        $scheduler = (string) file_get_contents(base_path('routes/console.php'));
        $this->assertStringNotContainsString('fms:notify-review', $scheduler, 'cron cPanel tersendiri, bukan schedule:run');

        $source = (string) file_get_contents(app_path('Services/Fms/FmsReviewNotifier.php')).(string) file_get_contents(app_path('Console/Commands/NotifyFmsReview.php'));
        $this->assertDoesNotMatchRegularExpression('/Http::|FmsClient|FmsConfig::connection|fms\.connections/', $source, 'tanpa jaringan dan tanpa kredensial');
    }
}

/** Transport email tiruan yang selalu gagal; pesannya memuat alamat dan host (untuk membuktikan tidak masuk log). */
class GagalKirimTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        throw new TransportException('Connection to smtp.example.test:587 refused while sending to finance.uji@example.test');
    }

    public function __toString(): string
    {
        return 'gagal-uji://';
    }
}
