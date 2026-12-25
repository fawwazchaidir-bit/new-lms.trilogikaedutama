<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\FmsOutboxDetail;
use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Services\Fms\FmsClient;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\FmsOutboxTransitions;
use App\Services\Fms\FmsSendResult;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (tindak lanjut tinjauan, F1): 409 LMS_TRANSACTION_CONFLICT (kwitansi untuk lms_transaction_id ini sudah ada di FMS dengan isi
 * BERBEDA) tidak boleh diulang harian tanpa akhir. Kontrak bagian 3: "Tidak diretry; perlu_ditinjau". Pemulihannya hanya Tutup
 * (kwitansi sudah ada di FMS; finance mencocokkannya di Admin FMS), bukan Lepas atau Kirim ulang: isi lain dengan kunci lain
 * hanya menghasilkan 409 lagi atau kwitansi ganda.
 *
 * 409 lain TIDAK berubah: IDEMPOTENCY_IN_PROGRESS dan 409 tanpa kode tetap dicoba lagi (dikunci tes lama FmsClientTest dan
 * FmsOutboxSenderTest). Tes ini hanya MENAMBAH pernyataan; tidak ada tes lama yang diubah.
 */
class FmsConflict409Test extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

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

    private function send(): void
    {
        $this->enableFmsSync(['staging']);
        app(FmsOutboxSender::class)->run();
    }

    private function response(int $status, array $body, array $headers = []): Response
    {
        return new Response(new PsrResponse($status, $headers + ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR)));
    }

    /** Baris yang ditolak 422, dikirim ulang manual, lalu dijawab 409 konflik karena kwitansi lain sudah ada di FMS. */
    private function conflictedRow(): FmsOutbox
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'AMOUNT_MISMATCH';
        $this->send();
        $row = $this->saleRow($trx, 'staging');

        $result = app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row->id, $this->adminUser(), 'Penyebab penolakan sudah diperbaiki.');
        $this->assertTrue($result->ok, $result->message);

        // Kwitansi untuk transaksi ini ternyata sudah ada di FMS dengan isi lain (mis. dibuat finance di Admin FMS).
        $this->fmsReceipts['staging|'.$trx->id] = ['number' => 'LMS-2027-000042', 'sha' => str_repeat('a', 64)];

        return $row->fresh();
    }

    // ---------------------------------------------------------------------------------------------------- klasifikasi

    public function test_409_konflik_transaksi_ditolak_bukan_diulang(): void
    {
        $result = FmsClient::interpret($this->response(409, ['error' => ['code' => 'LMS_TRANSACTION_CONFLICT']]));

        $this->assertSame(FmsSendResult::REJECTED, $result->kind);
        $this->assertSame(409, $result->httpStatus);
        $this->assertSame('LMS_TRANSACTION_CONFLICT', $result->reason);
        $this->assertNull($result->retryAfter);
        $this->assertFalse($result->isRetry());
        $this->assertFalse($result->isTransportProblem());
    }

    public function test_409_lain_tetap_dicoba_lagi_seperti_semula(): void
    {
        $busy = FmsClient::interpret($this->response(409, ['error' => ['code' => 'IDEMPOTENCY_IN_PROGRESS']], ['Retry-After' => '7']));
        $this->assertSame(FmsSendResult::RETRY, $busy->kind);
        $this->assertSame(7, $busy->retryAfter);

        $noCode = FmsClient::interpret($this->response(409, []));
        $this->assertSame(FmsSendResult::RETRY, $noCode->kind, '409 tanpa kode tidak dikenal tetap retry');

        $other = FmsClient::interpret($this->response(409, ['error' => ['code' => 'KODE_LAIN']]));
        $this->assertSame(FmsSendResult::RETRY, $other->kind);

        // Kode konflik pada status lain bukan konflik.
        $this->assertNotSame(FmsSendResult::REJECTED, FmsClient::interpret($this->response(500, ['error' => ['code' => 'LMS_TRANSACTION_CONFLICT']]))->kind);
    }

    // ------------------------------------------------------------------------------------------------ alur pengirim

    public function test_baris_konflik_menjadi_perlu_ditinjau_tanpa_jadwal_dan_tidak_diulang_harian(): void
    {
        $row = $this->conflictedRow();
        $requestsBefore = count($this->fmsRequests);

        $this->send();

        $stored = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $stored->status, 'bukan menunggu: tidak dicoba lagi');
        $this->assertSame(FmsOutbox::REASON_FMS_CONFLICT, $stored->alasan_kode, 'alasan baru, bukan alasan 422 yang basi');
        $this->assertNull($stored->next_attempt_at);
        $this->assertSame(409, (int) $stored->last_http_status);
        $this->assertSame(1, count($this->fmsRequests) - $requestsBefore, 'satu permintaan konflik');
        $this->assertStringNotContainsString('AMOUNT_MISMATCH', (string) $stored->alasan_catatan);

        // Berhari-hari kemudian pengirim tidak menyentuh baris itu lagi.
        foreach ([1, 2, 5, 30] as $days) {
            Carbon::setTestNow(Carbon::now()->addDays($days));
            $this->send();
        }

        $this->assertSame(1, count($this->fmsRequests) - $requestsBefore, 'tidak ada permintaan ulang sesudah konflik');
        $this->assertSame(1, $this->fmsReceiptCount(), 'kwitansi tidak pernah ganda');
        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->fresh()->status);
    }

    public function test_baris_konflik_hanya_dapat_ditutup_bukan_dilepas_atau_dikirim_ulang(): void
    {
        $row = $this->conflictedRow();
        $this->send();
        $row = $row->fresh();

        $this->assertSame([FmsTindakanAdmin::AKSI_TUTUP], FmsOutboxTransitions::actionsFor($row));

        $before = $row->getAttributes();
        $admin = $this->adminUser();
        $historyBefore = FmsTindakanAdmin::count();

        foreach ([FmsTindakanAdmin::AKSI_LEPAS, FmsTindakanAdmin::AKSI_KIRIM_ULANG] as $action) {
            $refused = app(FmsOutboxActions::class)->perform($action, $row->id, $admin, 'Mencoba melewati konflik.');

            $this->assertFalse($refused->ok, $action);
            $this->assertSame(FmsOutboxTransitions::ONLY_CLOSE, $refused->code, $action);
            $this->assertStringContainsString('Admin FMS', $refused->message);
        }

        $this->assertSame($before, FmsOutbox::find($row->id)->getAttributes(), 'penolakan tanpa efek samping');
        $this->assertSame($historyBefore, FmsTindakanAdmin::count());
        $this->assertSame(1, (int) $row->fresh()->percobaan_manual, 'nomor percobaan manual tidak naik');

        $closed = app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_TUTUP, $row->id, $admin, 'Kwitansi sudah ada di Admin FMS, dicocokkan finance.');
        $this->assertTrue($closed->ok, $closed->message);
        $this->assertSame(FmsOutbox::STATUS_CLOSED, $row->fresh()->status);
    }

    public function test_alasan_konflik_dikenal_di_filter_dan_label_email(): void
    {
        $this->assertContains(FmsOutbox::REASON_FMS_CONFLICT, FmsOutbox::knownReasons());
        $this->assertSame('LMS_TRANSACTION_CONFLICT', FmsOutbox::REASON_FMS_CONFLICT);
        $this->assertLessThanOrEqual(40, strlen(FmsOutbox::REASON_FMS_CONFLICT), 'muat di kolom alasan_kode');
        $this->assertFalse(FmsOutbox::isFmsRejectionReason(FmsOutbox::REASON_FMS_CONFLICT), 'bukan jalur Kirim ulang');
        $this->assertNotContains(FmsOutbox::REASON_FMS_CONFLICT, FmsOutbox::FMS_REASONS, 'daftar alasan 422 (dikunci tes lama) tidak berubah');
    }

    public function test_halaman_rincian_baris_konflik_hanya_menampilkan_tombol_tutup(): void
    {
        $row = $this->conflictedRow();
        $this->send();

        $page = Livewire::actingAs($this->adminUser())->test(FmsOutboxDetail::class, ['outbox' => $row->id]);

        preg_match_all('/<button[^>]*data-action="([a-z_]+)"/', $page->html(), $matches);
        $this->assertSame(['tutup'], $matches[1]);
        $page->assertSee('Admin FMS')->assertSee('LMS_TRANSACTION_CONFLICT');
    }
}
