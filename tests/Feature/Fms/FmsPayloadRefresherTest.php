<?php

namespace Tests\Feature\Fms;

use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Services\Fms\FmsPayloadRefresher;
use App\Services\Fms\SalePayloadBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-7: kebijakan membangun ulang payload (Lepas untuk payload belum lengkap, dan Kirim ulang manual). Dasar: pembangun yang sama
 * dengan observer; periode dan paid_at beku menang; kode produk dan judul dari data sekarang; penjaga identitas (uang kedua tidak
 * boleh menjadi kwitansi) dan komposisi bundle; penghalang versus yang dapat disetujui. Hanya membaca.
 */
class FmsPayloadRefresherTest extends TestCase
{
    use EnsuresFmsL7Schema;
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        $this->setUpFmsPayments();
        Carbon::setTestNow(Carbon::parse('2027-01-12 07:03:22', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function refresher(): FmsPayloadRefresher
    {
        return app(FmsPayloadRefresher::class);
    }

    /** @return array{0: Transaction, 1: FmsOutbox} transaksi kursus tunggal yang sudah dilunasi dan baris staging-nya */
    private function paid(array $courseAttributes = [], string $gross = '150000.00'): array
    {
        $trx = $this->checkoutCourse($this->makeUser('student'), $this->fmsCourse($courseAttributes));
        $this->pay($trx->code, $gross)->assertOk()->assertJson(['result' => 'paid']);

        return [$trx->fresh(), $this->saleRows($trx)->firstWhere('target', 'staging')];
    }

    private function changeRaw(Transaction $trx, array $changes): void
    {
        DB::table('transactions')->where('id', $trx->id)->update(['raw_response' => json_encode(array_merge($trx->fresh()->raw_response, $changes))]);
    }

    // ------------------------------------------------------------------------------------------------------ isi sama

    public function test_tanpa_perubahan_byte_payload_hasil_bangun_ulang_sama_persis_dengan_yang_beku(): void
    {
        [$trx, $row] = $this->paid();
        // Akses sudah diberikan (enrollment berubah sejak payload dibekukan), tetapi periode beku menang.
        $this->assertSame(1, Enrollment::where('user_id', $trx->user_id)->count());

        $result = $this->refresher()->refresh($row, $trx);

        $this->assertTrue($result->ok, (string) $result->message);
        $this->assertSame($row->payload_json, $result->json, 'byte sama persis');
        $this->assertSame($row->payload_sha256, $result->sha256);
        $this->assertFalse($result->usedFallbackPeriod);
        $this->assertSame([], $result->approvable);
    }

    public function test_kode_produk_dan_judul_diambil_dari_data_sekarang_sedangkan_periode_dan_paid_at_tetap_beku(): void
    {
        [$trx, $row] = $this->paid(['fms_product_code' => null]);
        $frozen = $this->payloadOf($row);
        $trx->course->update(['fms_product_code' => 'EL-BARU', 'title' => 'Judul Baru']);
        // paid_at kolom berubah, dan enrollment diperpanjang admin: keduanya tidak boleh menggeser yang beku.
        DB::table('transactions')->where('id', $trx->id)->update(['paid_at' => Carbon::parse('2027-02-01 00:00:00', 'UTC')]);
        DB::table('enrollments')->where('user_id', $trx->user_id)->update(['expires_at' => Carbon::parse('2029-01-01 00:00:00', 'UTC')]);

        $result = $this->refresher()->refresh($row, $trx->fresh());

        $this->assertTrue($result->ok, (string) $result->message);
        $payload = json_decode($result->json, true);
        $this->assertSame('EL-BARU', $payload['items'][0]['product_code']);
        $this->assertSame('Judul Baru', $payload['items'][0]['title']);
        $this->assertSame($frozen['items'][0]['access_start'], $payload['items'][0]['access_start']);
        $this->assertSame($frozen['items'][0]['access_end'], $payload['items'][0]['access_end']);
        $this->assertSame($frozen['paid_at'], $payload['paid_at'], 'paid_at beku dipertahankan');
        $this->assertSame($frozen['order_id'], $payload['order_id']);
        $this->assertSame($frozen['gross_amount'], $payload['gross_amount']);
        $this->assertSame(hash('sha256', $result->json), $result->sha256);
    }

    public function test_item_tanpa_periode_beku_dihitung_dengan_aturan_pasca_pembelian_dan_butuh_persetujuan_bila_cadangan(): void
    {
        [$trx, $row] = $this->paid(['access_duration_days' => null]);
        $this->assertNull($this->payloadOf($row)['items'][0]['access_start'], 'prasyarat: periode beku kosong');

        $result = $this->refresher()->refresh($row, $trx);

        $this->assertTrue($result->ok, (string) $result->message);
        $this->assertTrue($result->usedFallbackPeriod);
        $item = json_decode($result->json, true)['items'][0];
        $this->assertSame($this->payloadOf($row)['paid_at'], $item['access_start']);
        $this->assertSame(Carbon::parse($item['access_start'])->addDays(365)->getTimestamp(), Carbon::parse($item['access_end'])->getTimestamp());
        $this->assertNotEmpty($result->notes);
        $this->assertStringContainsString('perlu persetujuan finance', $result->notes[0]);
    }

    public function test_periode_beku_yang_lengkap_menghindari_persetujuan_walau_resolver_akan_memakai_cadangan(): void
    {
        [$trx, $row] = $this->paid();
        Enrollment::where('user_id', $trx->user_id)->delete(); // resolver sendirian akan jatuh ke cadangan

        $result = $this->refresher()->refresh($row, $trx);

        $this->assertTrue($result->ok);
        $this->assertFalse($result->usedFallbackPeriod, 'periode beku lengkap: tidak ada yang cadangan');
        $this->assertSame($row->payload_json, $result->json);
    }

    // -------------------------------------------------------------------------------------------- penjaga identitas

    public function test_kode_dibayar_nominal_atau_id_midtrans_yang_berbeda_ditolak(): void
    {
        foreach ([['order_id' => 'TRX-PEMBAYARAN-LAIN'], ['gross_amount' => '175000.00'], ['transaction_id' => 'mid-pembayaran-kedua']] as $change) {
            [$trx, $row] = $this->paid();
            $this->changeRaw($trx, $change);

            $result = $this->refresher()->refresh($row, $trx->fresh());

            $this->assertFalse($result->ok, json_encode($change));
            $this->assertSame('identitas_berubah', $result->code, json_encode($change));
            $this->assertNull($result->json);
        }
    }

    // ------------------------------------------------------------------------------------- penjaga komposisi bundle

    public function test_komposisi_bundle_yang_berubah_ditolak_baik_dikurangi_maupun_ditambah(): void
    {
        $a = $this->fmsCourse();
        $b = $this->fmsCourse();
        $c = $this->fmsCourse();
        $bundle = $this->fmsBundle([$a, $b], 200000);
        $trx = $this->checkoutBundle($this->makeUser('student'), $bundle);
        $this->pay($trx->code, '200000.00')->assertOk()->assertJson(['result' => 'paid']);
        $row = $this->saleRows($trx)->firstWhere('target', 'staging');
        $this->assertCount(2, $this->payloadOf($row)['items']);

        $bundle->courses()->detach($b->id);
        $removed = $this->refresher()->refresh($row, $trx->fresh());
        $this->assertSame('komposisi_berubah', $removed->code);

        $bundle->courses()->attach([$b->id, $c->id]);
        $added = $this->refresher()->refresh($row, $trx->fresh());
        $this->assertSame('komposisi_berubah', $added->code);

        $bundle->courses()->detach($c->id);
        $same = $this->refresher()->refresh($row, $trx->fresh());
        $this->assertTrue($same->ok, 'komposisi kembali sama: boleh');
        $this->assertSame(200000, array_sum(array_column(json_decode($same->json, true)['items'], 'net_amount')));
    }

    // ----------------------------------------------------------------------------------- penghalang dan yang disetujui

    public function test_kode_produk_kosong_menghalangi(): void
    {
        [$trx, $row] = $this->paid(['fms_product_code' => null]);

        $result = $this->refresher()->refresh($row, $trx);

        $this->assertFalse($result->ok);
        $this->assertSame('payload_tidak_lengkap', $result->code);
        $this->assertStringContainsString('kode produk', (string) $result->message);
    }

    public function test_bagi_bundle_tidak_sah_menghalangi(): void
    {
        [$trx, $row] = $this->paid();
        // Pembagian negatif hampir tidak mungkin dibuat lewat alur nyata (BundleSplitter tidak pernah menghasilkan nilai negatif
        // dari masukan sah), jadi hasilnya disimulasikan pada pembangun: kebijakan penghalangnya yang diuji.
        $this->app->instance(SalePayloadBuilder::class, new class(app(\App\Services\Fms\AccessPeriodCalculator::class)) extends SalePayloadBuilder
        {
            public function buildUsing(Transaction $transaction, \App\Services\Fms\AccessPeriodSource $periods): \App\Services\Fms\SalePayloadResult
            {
                $real = parent::buildUsing($transaction, $periods);

                return new \App\Services\Fms\SalePayloadResult(
                    $real->payload, $real->json, $real->orderId, $real->midtransTransactionId, $real->grossAmount,
                    $real->reasons + [FmsOutbox::REASON_BUNDLE_SPLIT_INVALID => 'simulasi'], $real->notes, $real->usedFallbackPeriod,
                );
            }
        });

        $result = app(FmsPayloadRefresher::class)->refresh($row, $trx);

        $this->assertFalse($result->ok);
        $this->assertSame('payload_tidak_lengkap', $result->code);
        $this->assertStringContainsString('pembagian harga bundle', (string) $result->message);
    }

    public function test_bundle_atau_kursus_yang_terhapus_menghalangi_dengan_pesan_jelas(): void
    {
        $bundle = $this->fmsBundle([$this->fmsCourse()], 100000, 'paket-akan-kosong');
        $trx = $this->checkoutBundle($this->makeUser('student'), $bundle);
        $this->pay($trx->code, '100000.00')->assertOk();
        $row = $this->saleRows($trx)->firstWhere('target', 'staging');
        $bundle->courses()->detach();

        $result = $this->refresher()->refresh($row, $trx->fresh());

        $this->assertFalse($result->ok);
        $this->assertSame('payload_tidak_lengkap', $result->code);
        $this->assertStringContainsString('tidak ditemukan', (string) $result->message);
    }

    public function test_nominal_di_atas_batas_tidak_menghalangi_tetapi_dilaporkan_sebagai_dapat_disetujui(): void
    {
        [$trx, $row] = $this->paid(['price' => 6000000], '6000000.00');

        $result = $this->refresher()->refresh($row, $trx);

        $this->assertTrue($result->ok);
        $this->assertArrayHasKey(FmsOutbox::REASON_OVER_LIMIT, $result->approvable);
        $this->assertSame($row->payload_json, $result->json);
    }

    // ------------------------------------------------------------------------------------------------- galat dan hanya baca

    public function test_galat_isi_data_menjadi_hasil_gagal_tanpa_membocorkan_pesan(): void
    {
        [$trx, $row] = $this->paid();
        Log::spy();
        $this->app->instance(SalePayloadBuilder::class, new class(app(\App\Services\Fms\AccessPeriodCalculator::class)) extends SalePayloadBuilder
        {
            public function buildUsing(Transaction $transaction, \App\Services\Fms\AccessPeriodSource $periods): \App\Services\Fms\SalePayloadResult
            {
                throw new \RuntimeException('rahasia pembeli@contoh.test');
            }
        });

        $result = app(FmsPayloadRefresher::class)->refresh($row, $trx);

        $this->assertFalse($result->ok);
        $this->assertSame('galat_data', $result->code);
        $this->assertStringContainsString('RuntimeException', (string) $result->message);
        $this->assertStringNotContainsString('rahasia', (string) $result->message);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'fms.refresh_failed'
            && ($context['exception'] ?? null) === \RuntimeException::class
            && ! str_contains(json_encode($context), 'rahasia'))->once();
    }

    public function test_galat_database_naik_dan_tidak_ditelan(): void
    {
        [$trx, $row] = $this->paid();
        $this->app->instance(SalePayloadBuilder::class, new class(app(\App\Services\Fms\AccessPeriodCalculator::class)) extends SalePayloadBuilder
        {
            public function buildUsing(Transaction $transaction, \App\Services\Fms\AccessPeriodSource $periods): \App\Services\Fms\SalePayloadResult
            {
                throw new QueryException('mysql', 'select 1', [], new \Exception('deadlock simulasi'));
            }
        });

        $this->expectException(QueryException::class);
        app(FmsPayloadRefresher::class)->refresh($row, $trx);
    }

    public function test_pembangunan_ulang_hanya_membaca_dan_tidak_memuat_data_pembeli_di_pesan(): void
    {
        [$trx, $row] = $this->paid(['fms_product_code' => null]);
        $buyer = $trx->user;
        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            $statements[] = strtolower($query->sql);
        });

        $result = $this->refresher()->refresh($row, $trx);

        foreach ($statements as $sql) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete)\b/', $sql, 'hanya membaca: '.$sql);
            $this->assertStringNotContainsString('for update', $sql);
        }
        $this->assertStringNotContainsString($buyer->name, (string) $result->message);
        $this->assertStringNotContainsString($buyer->email, (string) $result->message);
    }
}
