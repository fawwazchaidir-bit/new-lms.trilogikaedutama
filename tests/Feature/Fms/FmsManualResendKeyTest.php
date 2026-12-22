<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Services\Fms\FmsOutboxActions;
use App\Services\Fms\FmsOutboxSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (butir b): kunci Idempotency 'lms-tx:<id>:r<n>' pada Kirim ulang manual. FMS memutar ulang jawaban 4xx untuk kunci yang sama,
 * jadi sesudah 422 hanya kunci BARU yang dapat berhasil; percobaan OTOMATIS sesudahnya tetap memakai kunci dan isi yang sama persis;
 * dan kwitansi tidak pernah ganda. FMS adalah tiruan berstate (BuildsFmsL7Fixtures::fakeStatefulFms): perilakunya SESUAI KONTRAK
 * bagian 3, BELUM diverifikasi terhadap FMS sungguhan (konfirmasi developer FMS atas ':r<n>' masih terbuka).
 */
class FmsManualResendKeyTest extends TestCase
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

    private function resend(FmsOutbox $row, string $note = 'Penyebab penolakan sudah diperbaiki.'): void
    {
        $result = app(FmsOutboxActions::class)->perform(FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row->id, $this->adminUser(), $note);
        $this->assertTrue($result->ok, $result->message);
    }

    // ------------------------------------------------------------------------------------------------------- kunci

    public function test_kunci_otomatis_tetap_lms_tx_lalu_r1_dan_r2_pada_tiap_kirim_ulang_manual(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'PERIOD_CLOSED';

        $this->send();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame('PERIOD_CLOSED', $row->alasan_kode);
        $this->assertSame(['lms-tx:'.$trx->id], $this->fmsKeysSentTo());

        $this->resend($row);
        $this->send(); // FMS tetap menolak: kunci baru, jawaban 422 lagi
        $this->assertSame('PERIOD_CLOSED', $row->fresh()->alasan_kode);

        $this->resend($row);
        $this->fmsRejectReason = null; // periode sudah dibuka di FMS
        $this->send();

        $this->assertSame(['lms-tx:'.$trx->id, 'lms-tx:'.$trx->id.':r1', 'lms-tx:'.$trx->id.':r2'], $this->fmsKeysSentTo());
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
        $this->assertSame(2, (int) $row->fresh()->percobaan_manual);
        $this->assertSame(3, (int) $row->fresh()->attempts, 'jejak total percobaan: otomatis, r1, r2');
        $this->assertSame(1, $this->fmsReceiptCount(), 'satu kwitansi');

        $keys = FmsTindakanAdmin::where('outbox_id', $row->id)->orderBy('id')->pluck('kunci_idempotensi')->all();
        $this->assertSame(['lms-tx:'.$trx->id.':r1', 'lms-tx:'.$trx->id.':r2'], $keys, 'tiap percobaan manual tercatat dengan kuncinya');
    }

    public function test_kunci_yang_sama_sesudah_422_tidak_berguna_hanya_kunci_baru_yang_diproses_ulang(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'PERIOD_CLOSED';
        $this->send();
        $this->fmsRejectReason = null; // periode dibuka di FMS, tetapi kunci lama tetap dijawab 422 (diputar ulang)

        // Contoh bahwa kunci lama memang diputar ulang: kirim ulang byte yang sama dengan kunci yang sama.
        $first = $this->fmsRequests[0]['request'];
        $replay = \Illuminate\Support\Facades\Http::withHeaders(['Idempotency-Key' => $this->headerOf($first, 'Idempotency-Key')])
            ->withBody($first->body(), 'application/json')->post($this->stagingUrl);
        $this->assertSame(422, $replay->status(), 'FMS tiruan memutar ulang 422 untuk kunci yang sama');

        $row = $this->saleRow($trx, 'staging');
        $this->resend($row);
        $this->send();

        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status, 'kunci :r1 yang baru berhasil');
    }

    public function test_retry_otomatis_sesudah_kirim_ulang_memakai_kunci_dan_isi_persis_sama_dengan_nonce_baru(): void
    {
        $trx = $this->queueSale();
        $rejected = true;
        $attempts = 0;
        $this->fakeFms(function (Request $request, string $target, int $nth) use (&$rejected, &$attempts) {
            if ($rejected) {
                return \Illuminate\Support\Facades\Http::response(['error' => ['code' => 'VALIDATION_FAILED', 'reason' => 'PRODUCT_CODE_UNKNOWN']], 422);
            }

            return ++$attempts === 1
                ? \Illuminate\Support\Facades\Http::response(['error' => ['code' => 'UNAVAILABLE']], 503)
                : self::created($nth);
        });
        $this->send();
        $row = $this->saleRow($trx, 'staging');
        $this->assertSame('PRODUCT_CODE_UNKNOWN', $row->alasan_kode);

        $this->resend($row);
        $rejected = false;
        $shaAfterResend = $row->fresh()->payload_sha256;

        $this->send(); // 503: dijadwalkan ulang
        $this->assertSame(FmsOutbox::STATUS_PENDING, $row->fresh()->status);
        $this->assertSame($shaAfterResend, $row->fresh()->payload_sha256);

        // Data berubah di antara dua percobaan otomatis: isi beku TIDAK dibangun ulang.
        $trx->fresh()->course->update(['title' => 'Judul diganti sesudah kirim ulang']);
        // attempts kumulatif (otomatis + manual) melanjutkan jenjang jeda: percobaan ke-2 menunggu 5 menit.
        Carbon::setTestNow(Carbon::now()->addMinutes(6));
        $this->send(); // 201

        $requests = array_values(array_filter($this->fmsRequests, fn (array $e) => $e['target'] === 'staging'));
        $this->assertCount(3, $requests, '422, lalu 503, lalu 201');
        [$rejection, $failed, $accepted] = array_map(fn (array $e) => $e['request'], $requests);

        $this->assertSame('lms-tx:'.$trx->id, $this->headerOf($rejection, 'Idempotency-Key'));
        $this->assertSame('lms-tx:'.$trx->id.':r1', $this->headerOf($failed, 'Idempotency-Key'));
        $this->assertSame('lms-tx:'.$trx->id.':r1', $this->headerOf($accepted, 'Idempotency-Key'), 'retry otomatis memakai kunci manual yang sama');
        $this->assertSame($failed->body(), $accepted->body(), 'isi persis sama antar percobaan otomatis');
        $this->assertSame($shaAfterResend, hash('sha256', $accepted->body()));
        $this->assertStringNotContainsString('Judul diganti', $accepted->body());
        $this->assertNotSame($this->headerOf($failed, 'X-FMS-Nonce'), $this->headerOf($accepted, 'X-FMS-Nonce'), 'nonce baru');
        $this->assertNotSame($this->headerOf($failed, 'X-FMS-Signature'), $this->headerOf($accepted, 'X-FMS-Signature'), 'tanda tangan baru');
        $this->assertSame($trx->id, json_decode($accepted->body(), true)['lms_transaction_id'], 'body memuat lms_transaction_id yang cocok dengan awalan kunci');
        $this->assertSame(FmsOutbox::STATUS_SENT, $row->fresh()->status);
        $this->assertSame(1, (int) $row->fresh()->percobaan_manual, 'retry otomatis tidak menaikkan nomor manual');

        foreach ([$failed, $accepted] as $request) {
            $this->assertSignedFor($request, 'staging');
        }
    }

    // ------------------------------------------------------------------------------------------------ tanpa kwitansi ganda

    public function test_r1_tidak_menggandakan_kwitansi_fms_menjawab_200_dengan_nomor_yang_sama(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'AMOUNT_MISMATCH';
        $this->send();
        $row = $this->saleRow($trx, 'staging');

        $this->resend($row);

        // Kwitansi untuk lms_transaction_id ini ternyata SUDAH ada di FMS (isi yang sama persis dengan yang akan dikirim ulang):
        // misalnya dibuat finance di Admin FMS. FMS menjawab 200 dengan nomor yang sama, bukan kwitansi kedua.
        $this->fmsReceipts['staging|'.$trx->id] = ['number' => 'LMS-2027-000042', 'sha' => hash('sha256', $row->fresh()->payload_json)];

        $this->send();

        $sent = $row->fresh();
        $this->assertSame(FmsOutbox::STATUS_SENT, $sent->status);
        $this->assertSame('LMS-2027-000042', $sent->receipt_number, 'nomor yang sudah ada dipakai');
        $this->assertSame(1, $this->fmsReceiptCount(), 'tepat satu kwitansi di FMS tiruan');
        $this->assertSame(1, FmsOutbox::where('transaction_id', $trx->id)->where('target', 'staging')->count(), 'satu baris LMS untuk target ini');
        $this->assertSame(200, (int) $sent->last_http_status);
        $this->assertSame(0, FmsOutbox::where('kind', FmsOutbox::KIND_REVIEW)->count());
    }

    public function test_isi_berbeda_untuk_kwitansi_yang_sudah_ada_dijawab_409_dan_tidak_membuat_kwitansi_baru(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'AMOUNT_MISMATCH';
        $this->send();
        $row = $this->saleRow($trx, 'staging');
        $this->resend($row);
        $this->fmsReceipts['staging|'.$trx->id] = ['number' => 'LMS-2027-000042', 'sha' => str_repeat('a', 64)];

        $this->send();

        $this->assertSame(1, $this->fmsReceiptCount(), 'tidak ada kwitansi kedua');
        $this->assertSame(409, (int) $row->fresh()->last_http_status);
        $this->assertNotSame(FmsOutbox::STATUS_SENT, $row->fresh()->status, 'LMS tidak mengaku terkirim untuk isi yang berbeda');
    }

    // ------------------------------------------------------------------------------------------------------- model

    public function test_kunci_pada_model_tak_tersimpan_atau_tanpa_kolom_baru_tetap_lms_tx(): void
    {
        $this->assertSame('lms-tx:4567', (new FmsOutbox)->forceFill(['transaction_id' => 4567])->idempotencyKey());
        $this->assertSame('lms-tx:4567', (new FmsOutbox)->forceFill(['transaction_id' => 4567, 'percobaan_manual' => null])->idempotencyKey());
        $this->assertSame('lms-tx:4567', (new FmsOutbox)->forceFill(['transaction_id' => 4567, 'percobaan_manual' => 0])->idempotencyKey());
        $this->assertSame('lms-tx:4567:r3', (new FmsOutbox)->forceFill(['transaction_id' => 4567, 'percobaan_manual' => 3])->idempotencyKey());
        $this->assertSame('lms-tx:4567:r2', (new FmsOutbox)->forceFill(['transaction_id' => 4567, 'percobaan_manual' => '2'])->idempotencyKey());

        // Baris dimuat dari tabel bentuk lama (tanpa kolom): atribut tidak ada.
        $legacy = (new FmsOutbox)->newFromBuilder(['id' => 1, 'transaction_id' => 4567, 'target' => 'staging']);
        $this->assertSame('lms-tx:4567', $legacy->idempotencyKey());
    }

    public function test_format_kunci_selalu_cocok_pola_kontrak_dan_lolos_pemeriksaan_tanda_tangan(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'PERIOD_CLOSED';
        $this->send();
        $row = $this->saleRow($trx, 'staging');
        $this->resend($row);
        $this->send();

        foreach ($this->fmsRequests as $entry) {
            $this->assertMatchesRegularExpression('/^lms-tx:\d+(:r\d+)?$/', $this->headerOf($entry['request'], 'Idempotency-Key'));
            $this->assertSignedFor($entry['request'], $entry['target']);
        }
    }

    public function test_kirim_ulang_tidak_mengubah_baris_target_lain(): void
    {
        $trx = $this->queueSale();
        $this->fmsRejectReason = 'PERIOD_CLOSED';
        $this->enableFmsSync();
        app(FmsOutboxSender::class)->run();
        $staging = $this->saleRow($trx, 'staging');
        $produksiBefore = $this->saleRow($trx, 'produksi')->getAttributes();

        $this->resend($staging);

        $this->assertSame(1, (int) $staging->fresh()->percobaan_manual);
        $this->assertSame($produksiBefore, $this->saleRow($trx, 'produksi')->getAttributes(), 'target lain tidak tersentuh');
        $this->assertSame('lms-tx:'.$trx->id, $this->saleRow($trx, 'produksi')->idempotencyKey());
    }
}
