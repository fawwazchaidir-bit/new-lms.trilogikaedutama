<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\TransactionManager;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fms\ActionResult;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxWriteException;
use App\Services\Fms\FmsOutboxWriter;
use App\Services\Fms\SalePayloadBuilder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (butir a dan b): layanan tindakan admin pada baris outbox (Lepas ke antrean, Tutup tanpa kwitansi, Coba lagi, Kirim ulang
 * manual). Transaksi dilunasi lewat alur NYATA (webhook Midtrans palsu) bila isi payloadnya penting; baris langsung dipakai untuk
 * matriks transisi. FMS adalah Http::fake; tidak ada jaringan sungguhan. Tindakan sendiri TIDAK PERNAH membuat permintaan: hanya
 * pengirim (fms:send-outbox) yang mengirim, dan itu diuji dengan menjalankannya sesudah tindakan.
 */
class FmsOutboxActionsTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOTE = 'Sudah dicek finance, boleh dilanjutkan.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------------------------- pembantu

    private function perform(string $action, FmsOutbox|int $row, string $note = self::NOTE, bool $approvePeriod = false, ?User $actor = null): ActionResult
    {
        return app(FmsOutboxActions::class)->perform($action, $row instanceof FmsOutbox ? $row->id : $row, $actor ?? $this->admin(), $note, $approvePeriod);
    }

    private ?User $admin = null;

    private function admin(): User
    {
        return $this->admin ??= $this->adminUser();
    }

    private function sendOutbox(): void
    {
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();
    }

    /** Transaksi Rp 6.000.000 yang dilunasi: kedua baris 'sale' berstatus perlu_ditinjau OVER_LIMIT dengan payload lengkap. */
    private function overLimitTransaction(): Transaction
    {
        return $this->queueSale('6000000.00', ['price' => 6000000]);
    }

    private function history(FmsOutbox|int $row): \Illuminate\Support\Collection
    {
        return FmsTindakanAdmin::where('outbox_id', $row instanceof FmsOutbox ? $row->id : $row)->orderBy('id')->get();
    }

    /** Seluruh atribut baris dari database (bukan dari model yang mungkin basi). */
    private function stored(FmsOutbox $row): array
    {
        return (array) DB::table('fms_outbox')->find($row->id);
    }

    private function manualPayment(Transaction $trx): void
    {
        Livewire::actingAs($this->admin())->test(TransactionManager::class)
            ->call('openStatusModal', $trx->id)->set('newStatus', 'paid')->set('statusNote', 'cek bank')->call('updateStatus');
    }

    // ------------------------------------------------------------------------------------------------------ Lepas

    public function test_lepas_over_limit_mengirim_payload_beku_apa_adanya_dengan_kunci_biasa_dan_tidak_ditahan_ulang(): void
    {
        $trx = $this->overLimitTransaction();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
        $this->assertSame(FmsOutbox::REASON_OVER_LIMIT, $row->alasan_kode);
        $shaBefore = $row->payload_sha256;

        $result = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertTrue($result->ok, $result->message);
        $released = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $released->status);
        $this->assertNotNull($released->next_attempt_at);
        $this->assertNotNull($released->dilepas_at);
        $this->assertSame('OVER_LIMIT', $released->alasan_disetujui);
        $this->assertSame($shaBefore, $released->payload_sha256, 'payload beku tidak berubah');
        $this->assertSame(0, (int) $released->percobaan_manual, 'Lepas tidak mengganti kunci');
        $this->assertNoFmsRequests('Lepas tidak mengirim apa pun');

        $this->sendOutbox();

        $this->assertCount(1, $this->fmsRequests, 'hanya baris staging yang dilepas; produksi tetap perlu_ditinjau');
        $request = $this->fmsRequests[0]['request'];
        $this->assertSame('lms-tx:'.$trx->id, $this->headerOf($request, 'Idempotency-Key'));
        $this->assertSame($shaBefore, hash('sha256', $request->body()), 'byte yang dikirim = payload beku');
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $this->saleRow($trx, 'produksi')->status);
    }

    public function test_lepas_pelunasan_manual_tidak_ditahan_ulang_oleh_pemeriksaan_ulang(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->manualPayment($trx);
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::REASON_MANUAL_PAYMENT, $row->alasan_kode);

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row)->ok);
        $this->assertSame('MANUAL_PAYMENT', $row->fresh()->alasan_disetujui);

        $this->sendOutbox();

        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status, 'pelunasan manual yang dilepas finance terkirim, tidak ditahan tiap menit');
        $this->assertNotNull($row->fresh()->receipt_number);
    }

    public function test_lepas_needs_review_d3_bersama_manual_tidak_ditahan_ulang(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $trx->markNeedsReview('Nominal tidak cocok, diputuskan admin.');
        $this->manualPayment($trx);
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $row->alasan_kode);

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row)->ok);
        $this->assertEqualsCanonicalizing(['NEEDS_REVIEW', 'MANUAL_PAYMENT'], explode(',', (string) $row->fresh()->alasan_disetujui));

        $this->sendOutbox();

        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
    }

    public function test_d3_menandai_lagi_sesudah_dilepas_menahan_baris_dan_mengosongkan_persetujuan(): void
    {
        $trx = $this->overLimitTransaction();
        $row = $this->saleRow($trx, 'staging');
        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row)->ok);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->fresh()->status);

        // Kejadian D3 BARU sesudah dilepas: transaksi ditandai perlu tinjauan.
        $trx->fresh()->markNeedsReview('Ada kejanggalan baru yang perlu dilihat finance.');

        $held = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $held->status, 'ditahan lagi');
        $this->assertNull($held->dilepas_at, 'persetujuan lama gugur');
        $this->assertNull($held->alasan_disetujui);
        $this->assertNull($held->next_attempt_at);
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $held->alasan_kode);

        $this->sendOutbox();
        $this->assertNoFmsRequests('tidak terkirim sebelum admin melepas lagi dengan catatan baru');
    }

    public function test_pemeriksaan_ulang_masih_menangkap_alasan_baru_yang_belum_disetujui(): void
    {
        $trx = $this->overLimitTransaction();
        $row = $this->saleRow($trx, 'staging');
        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row)->ok);

        // Penandaan D3 lewat penulisan mentah (tanpa observer): hanya pemeriksaan ulang sebelum kirim yang dapat menangkapnya.
        DB::table('transactions')->where('id', $trx->id)->update(['needs_review_at' => now(), 'needs_review_note' => '[uji] tanda baru']);

        $this->sendOutbox();

        $this->assertNoFmsRequests();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->fresh()->status);
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $row->fresh()->alasan_kode);
    }

    public function test_lepas_produk_tanpa_kode_membangun_ulang_payload_sesudah_kode_diisi_dan_mempertahankan_periode_beku(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse(['fms_product_code' => null]);
        $trx = $this->checkoutCourse($buyer, $course);
        $this->pay($trx->code, '150000.00')->assertOk();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::REASON_PRODUCT_CODE_MISSING, $row->alasan_kode);
        $frozenItem = $this->payloadOf($row)['items'][0];
        $this->assertNull($frozenItem['product_code']);

        // Kode belum diisi: ditolak jelas, baris tetap perlu_ditinjau, tanpa riwayat dan tanpa galat 500.
        $before = $this->stored($row);
        $refused = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);
        $this->assertFalse($refused->ok);
        $this->assertSame('payload_tidak_lengkap', $refused->code);
        $this->assertStringContainsString('kode produk', $refused->message);
        $this->assertSame($before, $this->stored($row), 'ditolak tanpa efek samping');
        $this->assertCount(0, $this->history($row));

        // Admin mengisi kode produk di halaman kursus, lalu melepas.
        $course->update(['fms_product_code' => 'EL-BARU-1']);
        $result = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertTrue($result->ok, $result->message);
        $released = $row->fresh();
        $payload = $this->payloadOf($released);
        $this->assertSame('EL-BARU-1', $payload['items'][0]['product_code']);
        $this->assertSame($frozenItem['access_start'], $payload['items'][0]['access_start'], 'periode beku (sebelum akses diberikan) dipertahankan');
        $this->assertSame($frozenItem['access_end'], $payload['items'][0]['access_end']);
        $this->assertSame($this->payloadOf($row)['paid_at'], $payload['paid_at']);
        $this->assertSame(hash('sha256', $released->payload_json), $released->payload_sha256, 'sha dihitung ulang dengan benar');
        $this->assertNotSame($row->payload_sha256, $released->payload_sha256);
        $this->assertSame(0, (int) $released->percobaan_manual);

        $entry = $this->history($row)->first();
        $this->assertSame($row->payload_sha256, $entry->payload_sha256_sebelum);
        $this->assertSame($released->payload_sha256, $entry->payload_sha256_sesudah);

        $this->sendOutbox();

        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
        $this->assertSame('lms-tx:'.$trx->id, $this->headerOf($this->fmsRequests[0]['request'], 'Idempotency-Key'));
        $this->assertSame('EL-BARU-1', json_decode($this->fmsRequests[0]['request']->body(), true)['items'][0]['product_code']);
    }

    public function test_lepas_bundle_yang_kehilangan_kursus_ditolak_jelas_dan_berhasil_sesudah_kursus_dipulihkan(): void
    {
        $buyer = $this->makeUser('student');
        $a = $this->fmsCourse();
        $b = $this->fmsCourse();
        $bundle = $this->fmsBundle([$a, $b], 200000);
        $trx = $this->checkoutBundle($buyer, $bundle);
        $bundle->courses()->detach();
        $this->pay($trx->code, '200000.00')->assertOk();
        $row = $this->saleRow($trx, 'staging');
        $this->assertNull($row->payload_json, 'payload tidak dapat disusun tanpa kursus');

        $before = $this->stored($row);
        $refused = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertFalse($refused->ok);
        $this->assertSame('payload_tidak_lengkap', $refused->code);
        $this->assertSame($before, $this->stored($row), 'baris tetap perlu_ditinjau, tanpa perubahan');
        $this->assertCount(0, $this->history($row));

        // Kursus dipulihkan. Pelunasan terjadi saat bundle kosong, jadi tidak ada akses yang diberikan: periodenya tidak dapat
        // diturunkan dari enrollment dan hanya aturan cadangan (tanggal bayar + 365 hari) yang tersedia, dengan persetujuan finance.
        $bundle->courses()->attach([$a->id, $b->id]);
        $needsApproval = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);
        $this->assertSame('perlu_persetujuan_periode', $needsApproval->code);
        $this->assertSame($before, $this->stored($row));

        $result = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row, self::NOTE, approvePeriod: true);

        $this->assertTrue($result->ok, $result->message);
        $payload = $this->payloadOf($row->fresh());
        $this->assertCount(2, $payload['items']);
        $this->assertSame(200000, array_sum(array_column($payload['items'], 'net_amount')));
        $this->assertSame($payload['paid_at'], $payload['items'][0]['access_start']);
    }

    public function test_lepas_ditolak_bila_transaksi_hilang_dan_payload_belum_lengkap(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['fms_product_code' => null]));
        $this->pay($trx->code, '150000.00')->assertOk();
        $row = $this->saleRow($trx, 'staging');
        DB::table('transactions')->where('id', $trx->id)->delete();

        $refused = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertFalse($refused->ok);
        $this->assertSame('transaksi_hilang', $refused->code);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->fresh()->status);
    }

    public function test_lepas_payload_lengkap_tanpa_transaksi_tetap_boleh_karena_penjualan_memang_terjadi(): void
    {
        $trx = $this->overLimitTransaction();
        $row = $this->saleRow($trx, 'staging');
        DB::table('transactions')->where('id', $trx->id)->delete();

        $result = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertTrue($result->ok, $result->message);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->fresh()->status);
    }

    public function test_lepas_ditolak_bila_transaksi_tidak_lagi_lunas(): void
    {
        $trx = $this->overLimitTransaction();
        $row = $this->saleRow($trx, 'staging');
        DB::table('transactions')->where('id', $trx->id)->update(['status' => 'cancelled']);
        $before = $this->stored($row);

        $refused = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertFalse($refused->ok);
        $this->assertSame('transaksi_tidak_lunas', $refused->code);
        $this->assertSame($before, $this->stored($row));
        $this->assertCount(0, $this->history($row));
    }

    public function test_lepas_periode_belum_dihitung_butuh_persetujuan_finance_lalu_memakai_periode_cadangan(): void
    {
        $buyer = $this->makeUser('student');
        // Kursus tanpa durasi: periode akses tidak dapat dihitung (ACCESS_PERIOD_MISSING).
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['access_duration_days' => null]));
        $this->pay($trx->code, '150000.00')->assertOk();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::REASON_ACCESS_PERIOD_MISSING, $row->alasan_kode);
        $paidAt = $this->payloadOf($row)['paid_at'];
        $before = $this->stored($row);

        $refused = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertFalse($refused->ok);
        $this->assertSame('perlu_persetujuan_periode', $refused->code);
        $this->assertSame($before, $this->stored($row));
        $this->assertCount(0, $this->history($row));

        $result = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row, self::NOTE, approvePeriod: true);

        $this->assertTrue($result->ok, $result->message);
        $released = $row->fresh();
        $item = $this->payloadOf($released)['items'][0];
        $this->assertSame($paidAt, $item['access_start'], 'periode cadangan: mulai tanggal bayar');
        $this->assertSame(Carbon::parse($paidAt)->addDays(365)->getTimestamp(), Carbon::parse($item['access_end'])->getTimestamp(), 'tanggal bayar + 365 hari');
        $this->assertStringContainsString('Periode cadangan disetujui admin #'.$this->admin()->id, (string) $released->catatan_backfill);
        $this->assertTrue((bool) $this->history($row)->first()->persetujuan_periode);
    }

    public function test_lepas_ditolak_untuk_baris_yang_sudah_pernah_dicoba_bila_payload_belum_lengkap(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['fms_product_code' => null]));
        $this->pay($trx->code, '150000.00')->assertOk();
        $row = $this->saleRow($trx, 'staging');
        $row->forceFill(['attempts' => 1])->save();
        $trx->fresh()->course->update(['fms_product_code' => 'EL-X']);

        $refused = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertFalse($refused->ok);
        $this->assertSame('payload_tidak_lengkap_sudah_dicoba', $refused->code);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->fresh()->status);
    }

    public function test_lepas_ditolak_untuk_alasan_jawaban_fms_dan_tanpa_nomor_kwitansi(): void
    {
        $rejected = $this->outboxRow(['alasan_kode' => 'PERIOD_CLOSED', 'attempts' => 1]);
        $noReceipt = $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_FMS_NO_RECEIPT, 'attempts' => 1]);

        $a = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $rejected);
        $b = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $noReceipt);

        $this->assertSame('gunakan_kirim_ulang', $a->code);
        $this->assertSame('hanya_tutup', $b->code);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $rejected->fresh()->status);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $noReceipt->fresh()->status);
        $this->assertCount(0, FmsTindakanAdmin::all());
    }

    // -------------------------------------------------------------------------------------------------------- Tutup

    public function test_tutup_membuat_baris_final_dan_tidak_pernah_diambil_pengirim(): void
    {
        $trx = $this->overLimitTransaction();
        $row = $this->saleRow($trx, 'staging');

        $result = $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $row, 'Uang sudah direfund lewat Midtrans oleh finance.');

        $this->assertTrue($result->ok, $result->message);
        $closed = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $closed->status);
        $this->assertNotNull($closed->ditutup_at);
        $this->assertNull($closed->next_attempt_at);
        $this->assertNull($closed->receipt_number);

        $this->sendOutbox();
        $this->assertNoFmsRequests('baris ditutup tidak pernah dikirim');
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $row->fresh()->status);

        // Final: tidak ada tindakan yang membukanya lagi.
        foreach (FmsTindakanAdmin::AKSI as $action) {
            $this->assertSame('status_tidak_sah', $this->perform($action, $row)->code, $action);
        }
    }

    public function test_entri_tinjauan_internal_hanya_bisa_ditutup(): void
    {
        $entry = $this->outboxRow(['kind' => FmsOutbox::KIND_REVIEW, 'target' => '*', 'dedupe_key' => 'dup:TRX-KEDUA', 'alasan_kode' => 'DUPLICATE_PAYMENT', 'payload_json' => null, 'payload_sha256' => null]);

        foreach ([FmsTindakanAdmin::AKSI_LEPAS, FmsTindakanAdmin::AKSI_COBA_LAGI, FmsTindakanAdmin::AKSI_KIRIM_ULANG] as $action) {
            $this->assertSame('jenis_tidak_sah', $this->perform($action, $entry)->code, $action);
        }
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $entry->fresh()->status);
        $this->assertCount(0, $this->history($entry));

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_TUTUP, $entry)->ok);
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $entry->fresh()->status);
    }

    public function test_tutup_baris_tanpa_nomor_kwitansi_diizinkan(): void
    {
        $row = $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_FMS_NO_RECEIPT, 'attempts' => 1]);

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_TUTUP, $row, 'Sudah dicocokkan di Admin FMS, kwitansi ada.')->ok);
    }

    // ----------------------------------------------------------------------------------------------------- Coba lagi

    public function test_coba_lagi_mengembalikan_baris_gagal_ke_antrean_dengan_isi_dan_kunci_yang_sama(): void
    {
        $row = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null, 'attempts' => 1, 'last_http_status' => 401, 'last_reason' => 'AUTH_FAILED']);
        $shaBefore = $row->payload_sha256;

        $result = $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $row, 'Kunci FMS sudah diperbaiki di .env produksi.');

        $this->assertTrue($result->ok, $result->message);
        $retried = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $retried->status);
        $this->assertNotNull($retried->next_attempt_at);
        $this->assertSame($shaBefore, $retried->payload_sha256);
        $this->assertSame(1, (int) $retried->attempts, 'jejak percobaan dipertahankan');
        $this->assertSame(0, (int) $retried->percobaan_manual);
        $this->assertSame('lms-tx:'.$row->transaction_id, $retried->idempotencyKey());
        $this->assertNoFmsRequests();
    }

    public function test_coba_lagi_hanya_untuk_baris_gagal(): void
    {
        foreach ([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_SENT, FmsOutbox::STATUS_NEEDS_REVIEW, FmsOutbox::STATUS_CLOSED] as $status) {
            $row = $this->outboxRow(['status' => $status]);

            $this->assertSame('status_tidak_sah', $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $row)->code, $status);
            $this->assertSame($status, $row->fresh()->status);
        }
    }

    // ---------------------------------------------------------------------------------------------------- Kirim ulang

    public function test_kirim_ulang_sesudah_422_membangun_ulang_payload_memakai_kunci_r1_dan_tidak_mengirim_sendiri(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'PRODUCT_CODE_UNKNOWN';
        $this->sendOutbox();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame('PRODUCT_CODE_UNKNOWN', $row->alasan_kode);
        $this->assertSame(1, (int) $row->attempts);
        $frozen = $this->payloadOf($row);

        // Finance membuat kode produk di FMS dan admin memperbaiki kode di LMS.
        $trx->fresh()->course->update(['fms_product_code' => 'EL-DIPERBAIKI']);
        $this->fmsRequests = [];

        $result = $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row, 'Kode produk sudah dibuat di FMS dan diperbaiki di LMS.');

        $this->assertTrue($result->ok, $result->message);
        $this->assertStringContainsString('lms-tx:'.$trx->id.':r1', $result->message);
        $resent = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_PENDING, $resent->status);
        $this->assertSame(1, (int) $resent->percobaan_manual);
        $this->assertSame('lms-tx:'.$trx->id.':r1', $resent->idempotencyKey());
        $this->assertSame(1, (int) $resent->attempts, 'attempts tidak direset');
        $this->assertNotNull($resent->dilepas_at);

        $payload = $this->payloadOf($resent);
        $this->assertSame('EL-DIPERBAIKI', $payload['items'][0]['product_code'], 'payload dibangun ulang');
        $this->assertSame($frozen['items'][0]['access_start'], $payload['items'][0]['access_start'], 'periode beku menang');
        $this->assertSame($frozen['paid_at'], $payload['paid_at']);
        $this->assertSame($frozen['lms_transaction_id'], $payload['lms_transaction_id']);
        $this->assertNoFmsRequests('Kirim ulang hanya menjadwalkan; yang mengirim cron');

        $this->fmsRejectReason = null;
        $this->sendOutbox();

        $this->assertSame(['lms-tx:'.$trx->id.':r1'], $this->fmsKeysSentTo('staging'));
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
    }

    public function test_kirim_ulang_yang_terhalang_ditolak_dan_percobaan_manual_tidak_naik(): void
    {
        $trx = $this->queueSale('150000.00', ['fms_product_code' => 'EL-ADA']);
        $this->fmsRejectReason = 'PRODUCT_CODE_UNKNOWN';
        $this->sendOutbox();
        $row = $this->saleRow($trx, 'staging');
        $trx->fresh()->course->update(['fms_product_code' => null]);
        $before = $this->stored($row);

        $refused = $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row);

        $this->assertFalse($refused->ok);
        $this->assertSame('payload_tidak_lengkap', $refused->code);
        $this->assertSame($before, $this->stored($row), 'percobaan_manual dan seluruh baris tidak berubah');
        $this->assertCount(0, $this->history($row));
    }

    public function test_kirim_ulang_hanya_untuk_alasan_jawaban_fms_dan_lepas_hanya_untuk_alasan_lain(): void
    {
        $notRejected = $this->outboxRow(['alasan_kode' => 'OVER_LIMIT']);
        $noReceipt = $this->outboxRow(['alasan_kode' => FmsOutbox::REASON_FMS_NO_RECEIPT]);

        $this->assertSame('gunakan_lepas', $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $notRejected)->code);
        $this->assertSame('hanya_tutup', $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $noReceipt)->code);
        $this->assertSame(0, (int) $notRejected->fresh()->percobaan_manual);
    }

    public function test_kirim_ulang_ditolak_bila_transaksi_hilang_atau_tidak_lunas(): void
    {
        $gone = $this->outboxRow(['alasan_kode' => 'PERIOD_CLOSED', 'attempts' => 1]);
        $this->assertSame('transaksi_hilang', $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $gone)->code);

        $trx = $this->overLimitTransaction();
        $row = $this->saleRow($trx, 'staging');
        $row->forceFill(['alasan_kode' => 'PERIOD_CLOSED', 'attempts' => 1])->save();
        DB::table('transactions')->where('id', $trx->id)->update(['status' => 'failed']);

        $this->assertSame('transaksi_tidak_lunas', $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row)->code);
        $this->assertSame(0, (int) $row->fresh()->percobaan_manual);
    }

    // ------------------------------------------------------------------------------------------------------- catatan

    public function test_catatan_kosong_spasi_pendek_dan_terlalu_panjang_ditolak_tanpa_efek(): void
    {
        $row = $this->saleRow($this->overLimitTransaction(), 'staging');
        $before = $this->stored($row);

        foreach (['' => 'catatan_kosong', '     ' => 'catatan_kosong', "\n\t" => 'catatan_kosong', '1234' => 'catatan_kosong', str_repeat('x', 501) => 'catatan_terlalu_panjang'] as $note => $code) {
            $result = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row, (string) $note);

            $this->assertFalse($result->ok);
            $this->assertSame($code, $result->code, var_export($note, true));
            $this->assertNotSame('', $result->message);
            $this->assertSame($before, $this->stored($row), 'baris tidak berubah');
        }

        $this->assertCount(0, FmsTindakanAdmin::all());
        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row, '12345')->ok, 'lima karakter sah');
    }

    public function test_email_dan_npwp_pada_catatan_disamarkan_di_riwayat(): void
    {
        $row = $this->saleRow($this->overLimitTransaction(), 'staging');

        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row, "Pembeli budi@contoh.id\nNPWP 01.234.567.8-901.000 sudah dicek")->ok);

        $note = $this->history($row)->first()->catatan;
        $this->assertSame('Pembeli [email] NPWP [npwp] sudah dicek', $note);
        $this->assertStringNotContainsString('budi@contoh.id', $note);
    }

    // ------------------------------------------------------------------------------------------------------ otorisasi

    public function test_aktor_bukan_admin_ditolak_dengan_pengecualian_dan_tanpa_efek(): void
    {
        $row = $this->saleRow($this->overLimitTransaction(), 'staging');
        $before = $this->stored($row);
        $noRole = User::factory()->create();

        foreach ([$this->makeUser('student'), $this->makeUser('instructor'), $noRole] as $actor) {
            foreach (FmsTindakanAdmin::AKSI as $action) {
                try {
                    $this->perform($action, $row, self::NOTE, true, $actor);
                    $this->fail('seharusnya AuthorizationException untuk '.$action);
                } catch (AuthorizationException) {
                    $this->assertSame($before, $this->stored($row));
                }
            }
        }

        $this->assertCount(0, FmsTindakanAdmin::all());
    }

    public function test_peran_admin_yang_dicabut_langsung_berlaku_walau_instans_model_basi(): void
    {
        $row = $this->saleRow($this->overLimitTransaction(), 'staging');
        $actor = $this->adminUser();
        $this->assertTrue($actor->hasRole('admin'), 'peran sudah dimuat ke instans ini');

        User::find($actor->id)->removeRole('admin'); // dicabut lewat instans lain, seperti di tengah sesi

        $this->expectException(AuthorizationException::class);
        $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row, self::NOTE, false, $actor);
    }

    public function test_aktor_yang_sudah_dihapus_ditolak(): void
    {
        $row = $this->saleRow($this->overLimitTransaction(), 'staging');
        $actor = $this->adminUser();
        $actor->delete();

        $this->expectException(AuthorizationException::class);
        $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $row, self::NOTE, false, $actor);
    }

    public function test_tindakan_tidak_dikenal_adalah_kesalahan_pemrograman(): void
    {
        $row = $this->outboxRow();

        $this->expectException(\InvalidArgumentException::class);
        app(FmsOutboxActions::class)->perform('hapus', $row->id, $this->admin(), self::NOTE);
    }

    public function test_id_yang_tidak_ada_ditolak_jelas(): void
    {
        $result = $this->perform(FmsTindakanAdmin::AKSI_TUTUP, 99999999);

        $this->assertFalse($result->ok);
        $this->assertSame('tidak_ditemukan', $result->code);
    }

    // ------------------------------------------------------------------------------------------- transisi tidak sah

    public function test_transisi_tidak_sah_tidak_mengubah_satu_atribut_pun_dan_tidak_menulis_riwayat(): void
    {
        $cases = [
            [FmsOutbox::STATUS_PENDING, ['lepas', 'tutup', 'coba_lagi', 'kirim_ulang']],
            [FmsOutbox::STATUS_SENT, ['lepas', 'tutup', 'coba_lagi', 'kirim_ulang']],
            [FmsOutbox::STATUS_CLOSED, ['lepas', 'tutup', 'coba_lagi', 'kirim_ulang']],
            [FmsOutbox::STATUS_FAILED, ['lepas', 'kirim_ulang']], // L-7b: Tutup dari gagal sah (keputusan pemilik 22 Des 2026; FmsCloseFromFailedTest)
            [FmsOutbox::STATUS_NEEDS_REVIEW, ['coba_lagi']],
        ];

        foreach ($cases as [$status, $actions]) {
            $row = $this->outboxRow(['status' => $status]);
            $before = $this->stored($row);

            foreach ($actions as $action) {
                Carbon::setTestNow(Carbon::now()->addMinutes(7));
                $result = $this->perform($action, $row);

                $this->assertFalse($result->ok, "{$action} dari {$status}");
                $this->assertSame('status_tidak_sah', $result->code, "{$action} dari {$status}");
                $this->assertStringContainsString($status, $result->message);
                $this->assertSame($before, $this->stored($row), "{$action} dari {$status}: tidak ada atribut yang berubah (termasuk updated_at)");
            }
        }

        $this->assertCount(0, FmsTindakanAdmin::all());
    }

    public function test_baris_yang_sedang_dikirim_atau_sudah_dibersihkan_ditolak_untuk_semua_tindakan(): void
    {
        $sending = $this->outboxRow(['locked_until' => now()->addMinutes(2)]);
        $purged = $this->outboxRow(['pii_purged_at' => now()->subDay(), 'status' => FmsOutbox::STATUS_SENT, 'receipt_number' => 'LMS-2027-000001']);

        foreach (FmsTindakanAdmin::AKSI as $action) {
            $this->assertSame('sedang_dikirim', $this->perform($action, $sending)->code, $action);
            $this->assertSame('sudah_dibersihkan', $this->perform($action, $purged)->code, $action);
        }

        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $sending->fresh()->status);
        $this->assertCount(0, FmsTindakanAdmin::all());

        // Klaim yang sudah lewat tidak menghalangi lagi.
        Carbon::setTestNow(now()->addMinutes(3));
        $this->assertTrue($this->perform(FmsTindakanAdmin::AKSI_TUTUP, $sending)->ok);
    }

    // ------------------------------------------------------------------------------------------- klik ganda dan balapan

    public function test_klik_ganda_menghasilkan_tepat_satu_perubahan_dan_satu_riwayat(): void
    {
        $row = $this->saleRow($this->overLimitTransaction(), 'staging');

        $first = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);
        $second = $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row);

        $this->assertTrue($first->ok);
        $this->assertFalse($second->ok);
        $this->assertSame('status_tidak_sah', $second->code);
        $this->assertCount(1, $this->history($row));
    }

    public function test_dua_admin_berurutan_hanya_yang_pertama_berhasil_dan_percobaan_manual_naik_sekali(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'PERIOD_CLOSED';
        $this->sendOutbox();
        $row = $this->saleRow($trx, 'staging');
        $other = $this->adminUser();

        $first = $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row);
        $second = $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row, 'Saya juga menekannya.', false, $other);
        $third = $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $row, 'Dan saya menutupnya.', false, $other);

        $this->assertTrue($first->ok, $first->message);
        $this->assertSame('status_tidak_sah', $second->code);
        $this->assertSame('status_tidak_sah', $third->code, 'baris sudah menunggu: tidak bisa ditutup');
        $this->assertSame(1, (int) $row->fresh()->percobaan_manual);
        $this->assertCount(1, $this->history($row));
        $this->assertSame($this->admin()->id, (int) $this->history($row)->first()->user_id);
    }

    public function test_baris_ditutup_admin_selagi_dikirim_tetap_menjadi_terkirim_bila_fms_sudah_membuat_kwitansi(): void
    {
        $trx = $this->queueSale();
        $row = $this->saleRow($trx, 'staging');
        $admin = $this->admin();
        $closedByAdmin = false;

        // Selagi permintaan berjalan: D3 menandai transaksi (hold() melepas klaim) lalu admin menutup barisnya, sebelum jawaban FMS tiba.
        $this->fakeFms(function (Request $request, string $target, int $nth) use ($trx, $row, $admin, &$closedByAdmin) {
            if ($target === 'staging' && ! $closedByAdmin) {
                $closedByAdmin = true;
                Transaction::find($trx->id)->markNeedsReview('Tanda D3 jatuh selagi permintaan berjalan.');
                $result = app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_TUTUP, $row->id, $admin, 'Ditutup tanpa tahu permintaan sedang berjalan.');
                $this->assertTrue($result->ok, $result->message);
            }

            return self::created($nth);
        });
        $this->enableFmsSync(['staging']);

        app(FmsOutboxSender::class)->run();

        $this->assertTrue($closedByAdmin);
        $sent = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_SENT, $sent->status, 'kwitansi ada di FMS: terkirim menang');
        $this->assertNotNull($sent->receipt_number);
        $this->assertStringContainsString('selagi baris ditutup admin', (string) $sent->alasan_catatan);
        $this->assertNotNull($sent->ditutup_at, 'jejak penutupan dipertahankan');
    }

    // --------------------------------------------------------------------------------------------------------- riwayat

    public function test_riwayat_mencatat_siapa_kapan_dari_ke_alasan_catatan_kunci_dan_sidik_jari(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'AMOUNT_MISMATCH';
        $this->sendOutbox();
        $row = $this->saleRow($trx, 'staging');
        $shaBefore = $row->payload_sha256;
        Carbon::setTestNow(Carbon::parse('2027-01-14 10:00:00', 'UTC'));

        $result = $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row, 'Perbaikan nominal sudah dikonfirmasi finance.');

        $entry = FmsTindakanAdmin::findOrFail($result->historyId);
        $this->assertSame($row->id, $entry->outbox_id);
        $this->assertSame($trx->id, $entry->transaction_id);
        $this->assertSame($this->admin()->id, $entry->user_id);
        $this->assertSame('kirim_ulang', $entry->aksi);
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $entry->dari_status);
        $this->assertSame(FmsOutbox::STATUS_PENDING, $entry->ke_status);
        $this->assertSame('AMOUNT_MISMATCH', $entry->alasan_sebelum);
        $this->assertSame('Perbaikan nominal sudah dikonfirmasi finance.', $entry->catatan);
        $this->assertSame('lms-tx:'.$trx->id.':r1', $entry->kunci_idempotensi);
        $this->assertSame(1, $entry->percobaan_manual);
        $this->assertFalse($entry->persetujuan_periode);
        $this->assertSame($shaBefore, $entry->payload_sha256_sebelum);
        $this->assertSame($row->fresh()->payload_sha256, $entry->payload_sha256_sesudah);
        $this->assertSame('2027-01-14 10:00:00', $entry->created_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($entry->updated_at ?? null, 'riwayat hanya tambah');
    }

    public function test_riwayat_tidak_memuat_data_pembeli(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->queueSale('6000000.00', ['price' => 6000000], $buyer);
        $row = $this->saleRow($trx, 'staging');

        $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $row, 'Dicek '.$buyer->email.' selesai.');

        $json = json_encode(FmsTindakanAdmin::all()->toArray());
        $this->assertStringNotContainsString($buyer->email, $json);
        $this->assertStringNotContainsString($buyer->name, $json);
    }

    public function test_tindakan_tidak_pernah_membuat_permintaan_walau_pengiriman_menyala(): void
    {
        $this->enableFmsSync();
        $trx = $this->overLimitTransaction();
        $over = $this->saleRow($trx, 'staging');
        $failed = $this->outboxRow(['status' => FmsOutbox::STATUS_FAILED, 'alasan_kode' => null]);
        $rejected = $this->saleRow($trx, 'produksi');
        $rejected->forceFill(['alasan_kode' => 'PERIOD_CLOSED', 'attempts' => 1])->save();

        $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $over);
        $this->perform(FmsTindakanAdmin::AKSI_COBA_LAGI, $failed);
        $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $this->outboxRow());
        $this->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $rejected);

        $this->assertNoFmsRequests('hanya cron fms:send-outbox yang boleh mengirim');
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'example.test'));
    }

    public function test_galat_database_membatalkan_tindakan_seluruhnya_dan_pesannya_bersih_dari_data_pembeli(): void
    {
        $trx = $this->overLimitTransaction();
        $row = $this->saleRow($trx, 'staging');
        $before = $this->stored($row);
        $secret = 'budi.rahasia@contoh.test';

        // Galat database di tengah tindakan (sesudah baris diperbarui, sebelum riwayat ditulis): seluruh transaksi batal.
        $this->app->instance(FmsOutboxWriter::class, new class(app(SalePayloadBuilder::class), $secret) extends FmsOutboxWriter
        {
            public function __construct(SalePayloadBuilder $builder, private string $secret)
            {
                parent::__construct($builder);
            }

            public function approvableReasons(FmsOutbox $row): array
            {
                throw new QueryException('mysql', 'update fms_outbox set payload_json = ?', [$this->secret], new \Exception('deadlock simulasi'));
            }
        });

        try {
            app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_LEPAS, $row->id, $this->admin(), self::NOTE);
            $this->fail('galat database seharusnya naik');
        } catch (FmsOutboxWriteException $e) {
            $this->assertStringNotContainsString($secret, $e->getMessage());
            $this->assertStringNotContainsString('payload_json', $e->getMessage());
            $this->assertNull($e->getPrevious(), 'galat asli (dengan bindings) tidak dipasang sebagai previous');
        }

        $this->assertSame($before, $this->stored($row), 'transaksi batal: baris tidak berubah');
        $this->assertCount(0, FmsTindakanAdmin::all());
    }

    public function test_perintah_tidak_membuat_baris_outbox_baru(): void
    {
        $trx = $this->overLimitTransaction();
        $count = FmsOutbox::count();

        $this->perform(FmsTindakanAdmin::AKSI_LEPAS, $this->saleRow($trx, 'staging'));
        $this->perform(FmsTindakanAdmin::AKSI_TUTUP, $this->saleRow($trx, 'produksi'));

        $this->assertSame($count, FmsOutbox::count(), 'tindakan hanya mengubah baris yang ada');
    }
}
