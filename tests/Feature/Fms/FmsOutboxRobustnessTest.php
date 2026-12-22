<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\TransactionManager;
use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Observers\TransactionFmsObserver;
use App\Services\CheckoutService;
use App\Services\Fms\AccessPeriodCalculator;
use App\Services\Fms\FmsOutboxWriter;
use App\Services\Fms\SalePayloadBuilder;
use App\Services\Fms\SalePayloadResult;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (D4): galat di observer membatalkan pelunasan dan membuat webhook dijawab 500 untuk uang yang SUDAH masuk. Karena itu:
 *  - data cacat (bundle/kursus terhapus, raw_response kosong atau aneh, penyusun payload gagal) TIDAK menggagalkan pelunasan:
 *    baris perlu_ditinjau atau dilewati dengan log yang aman;
 *  - tabel fms_outbox belum ada (kode terpasang sebelum migrasi): pelunasan tetap commit;
 *  - hanya galat penulisan database yang boleh naik, dan saat itu pelunasan batal BERSAMA baris outbox (satu transaksi DB);
 *  - observer tidak memakai jaringan, antrean, ataupun penanganan sesudah commit.
 */
class FmsOutboxRobustnessTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
        TransactionFmsObserver::forgetWarnings();
    }

    // ------------------------------------------------------------------ data cacat

    public function test_bundle_terhapus_sebelum_pelunasan_baris_ditahan_tanpa_payload_dan_pelunasan_berhasil(): void
    {
        $buyer = $this->makeUser('student');
        $bundle = $this->fmsBundle([$this->fmsCourse(), $this->fmsCourse()], 200000);
        $trx = $this->checkoutBundle($buyer, $bundle);
        $bundle->delete(); // transactions.bundle_id: nullOnDelete

        $this->pay($trx->code, '200000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status, 'uang sudah masuk: pelunasan tidak boleh gagal');
        $rows = $this->saleRows($trx);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame(FmsOutbox::REASON_PRODUCT_CODE_MISSING, $row->alasan_kode);
            $this->assertNull($row->payload_json, 'payload tidak dapat disusun tanpa kursus');
            $this->assertNull($row->payload_sha256);
            $this->assertSame($trx->code, $row->order_id);
            $this->assertSame(200000, (int) $row->gross_amount, 'nominal tetap dicatat supaya finance melihat uangnya');
            $this->assertStringContainsString('tidak ditemukan', (string) $row->alasan_catatan);
        }
    }

    public function test_bundle_tanpa_kursus_baris_ditahan_tanpa_payload(): void
    {
        $buyer = $this->makeUser('student');
        $bundle = $this->fmsBundle([$this->fmsCourse()], 100000);
        $trx = $this->checkoutBundle($buyer, $bundle);
        $bundle->courses()->detach();

        $this->pay($trx->code, '100000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $row = $this->saleRows($trx)->first();
        $this->assertSame(FmsOutbox::REASON_PRODUCT_CODE_MISSING, $row->alasan_kode);
        $this->assertNull($row->payload_json);
    }

    public function test_transaksi_tanpa_raw_response_dan_tanpa_jenis_pembayaran_tidak_melempar_galat(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pendingTransaction($buyer, $this->fmsCourse());

        $trx->update(['status' => 'paid']); // tanpa raw_response, tanpa payment_type

        $rows = $this->saleRows($trx);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame(FmsOutbox::REASON_GROSS_AMOUNT_INVALID, $row->alasan_kode);
            $this->assertSame($trx->code, $row->order_id, 'cadangan: transactions.code');
            $this->assertNull($row->midtrans_transaction_id);
            $this->assertSame(150000, (int) $row->gross_amount);
        }
        $this->assertNull($this->payloadOf($rows->first())['payment_method']);
    }

    public function test_raw_response_berformat_aneh_tidak_melempar_galat(): void
    {
        $buyer = $this->makeUser('student');
        foreach (['"teks-biasa"', '12345', 'true', '[]', '{"gross_amount":{"x":1},"order_id":["a"],"transaction_id":{"y":2}}'] as $json) {
            $trx = $this->pendingTransaction($buyer, $this->fmsCourse());
            DB::table('transactions')->where('id', $trx->id)->update(['raw_response' => $json]);

            $trx->fresh()->update(['status' => 'paid', 'payment_type' => 'qris']);

            $rows = $this->saleRows($trx);
            $this->assertCount(2, $rows, $json);
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $rows->first()->status, $json);
            $this->assertSame($trx->code, $rows->first()->order_id, $json);
        }
    }

    public function test_nominal_midtrans_tidak_wajar_tidak_menulis_nilai_negatif_atau_raksasa_ke_kolom_bigint(): void
    {
        $buyer = $this->makeUser('student');
        foreach (['-5000', '1e30', 'abc', ''] as $gross) {
            $trx = $this->pendingTransaction($buyer, $this->fmsCourse());

            $trx->update(['status' => 'paid', 'payment_type' => 'qris', 'raw_response' => ['order_id' => $trx->code, 'gross_amount' => $gross]]);

            $row = $this->saleRows($trx)->first();
            $this->assertNotNull($row, $gross);
            $this->assertSame(FmsOutbox::REASON_GROSS_AMOUNT_INVALID, $row->alasan_kode, $gross);
            $this->assertSame(150000, (int) $row->gross_amount, $gross);
        }
    }

    public function test_penyusun_payload_yang_melempar_galat_menjadi_baris_perlu_ditinjau_tanpa_membocorkan_pesan(): void
    {
        Log::spy();
        $this->app->instance(SalePayloadBuilder::class, new class(app(AccessPeriodCalculator::class)) extends SalePayloadBuilder
        {
            public function build(Transaction $transaction): SalePayloadResult
            {
                throw new \RuntimeException('rahasia pembeli@contoh.test dan isi payload');
            }
        });
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $rows = $this->saleRows($trx);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $row->alasan_kode);
            $this->assertNull($row->payload_json);
            $this->assertStringContainsString('RuntimeException', (string) $row->alasan_catatan, 'hanya kelas galat');
            $this->assertStringNotContainsString('rahasia', (string) $row->alasan_catatan);
            $this->assertStringNotContainsString('pembeli@contoh.test', (string) $row->alasan_catatan);
            $this->assertSame($trx->code, $row->order_id);
            $this->assertSame(150000, (int) $row->gross_amount);
        }
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'fms.payload_failed'
            && ($context['exception'] ?? null) === \RuntimeException::class
            && ! str_contains(json_encode($context), 'rahasia'))->atLeast()->once();
    }

    public function test_galat_bukan_database_di_penulis_dilewati_dengan_log_aman_dan_pelunasan_tetap_commit(): void
    {
        Log::spy();
        $this->app->instance(FmsOutboxWriter::class, new class(app(SalePayloadBuilder::class)) extends FmsOutboxWriter
        {
            public function recordSale(Transaction $transaction): int
            {
                throw new \LogicException('detail internal pembeli@contoh.test');
            }
        });
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status, 'galat non-database tidak boleh membatalkan pelunasan');
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertSame(0, FmsOutbox::count());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'fms.observer_skipped'
            && ($context['exception'] ?? null) === \LogicException::class
            && $context['transaction_id'] === $trx->id
            && ! str_contains(json_encode($context), 'pembeli@contoh.test'))->once();
    }

    // ------------------------------------------------------------------ hanya galat database yang naik

    public function test_galat_penulisan_database_naik_dan_membatalkan_pelunasan_bersama_barisnya(): void
    {
        $this->app->instance(FmsOutboxWriter::class, new class(app(SalePayloadBuilder::class)) extends FmsOutboxWriter
        {
            public function recordSale(Transaction $transaction): int
            {
                throw new QueryException('mysql', 'insert into fms_outbox ...', [], new \Exception('simulasi disk penuh'));
            }
        });
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        // Tanpa baris outbox, penjualan tidak boleh dianggap lunas: webhook dijawab 500 dan Midtrans mengulang nanti.
        $this->pay($trx->code, '150000.00')->assertStatus(500);

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertSame(0, Enrollment::where('user_id', $buyer->id)->count(), 'akses tidak diberikan tanpa baris outbox');
        $this->assertSame(0, FmsOutbox::count());
    }

    // ------------------------------------------------------------------ satu transaksi DB

    public function test_observer_berjalan_di_transaksi_db_yang_sama_pelunasan_batal_tanpa_meninggalkan_baris(): void
    {
        $seenInside = null;
        // Didaftarkan SESUDAH observer (event `saved` berjalan sesudah `updated`): simulasi galat setelah update status ditulis.
        Transaction::saved(function (Transaction $transaction) use (&$seenInside) {
            if ($transaction->wasChanged('status') && $transaction->isPaid()) {
                $seenInside = FmsOutbox::where('transaction_id', $transaction->id)->count();

                throw new \RuntimeException('galat setelah update status');
            }
        });
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertStatus(500);

        $this->assertSame(2, $seenInside, 'baris outbox SUDAH tertulis saat galat terjadi (observer jalan sinkron di dalam update)');
        $this->assertSame('pending', $trx->fresh()->status, 'status lunas dibatalkan');
        $this->assertSame(0, FmsOutbox::count(), 'baris outbox ikut batal: tidak ada yatim');
        $this->assertSame(0, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertNull($trx->fresh()->raw_response);
    }

    public function test_pelunasan_yang_commit_membawa_barisnya_dalam_satu_transaksi_bersama_status(): void
    {
        $levels = [];
        DB::listen(function ($query) use (&$levels) {
            if (str_starts_with($query->sql, 'insert into `fms_outbox`')) {
                $levels[] = DB::transactionLevel();
            }
        });
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk();

        $this->assertCount(2, $levels);
        foreach ($levels as $level) {
            // RefreshDatabase membungkus tes dalam 1 transaksi; applyGatewayStatus membuka satu lagi (savepoint): level >= 2.
            $this->assertGreaterThanOrEqual(2, $level, 'insert outbox terjadi di dalam DB::transaction milik applyGatewayStatus');
        }
    }

    // ------------------------------------------------------------------ tabel belum ada

    public function test_tabel_outbox_belum_ada_pelunasan_tetap_commit_dan_peringatan_hanya_sekali(): void
    {
        Log::spy();
        $real = Schema::getFacadeRoot();
        Schema::swap(new class($real)
        {
            public function __construct(private object $real) {}

            public function hasTable($table)
            {
                return $table === 'fms_outbox' ? false : $this->real->hasTable($table);
            }

            public function __call($method, $arguments)
            {
                return $this->real->$method(...$arguments);
            }
        });
        $touched = [];
        DB::listen(function ($query) use (&$touched) {
            if (str_contains($query->sql, 'fms_outbox')) {
                $touched[] = $query->sql;
            }
        });
        $buyer = $this->makeUser('student');
        $first = $this->checkoutCourse($buyer, $this->fmsCourse());
        $second = $this->checkoutCourse($buyer, $this->fmsCourse());

        $this->pay($first->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->pay($second->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $first->fresh()->status);
        $this->assertSame('paid', $second->fresh()->status);
        $this->assertSame(2, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertSame([], $touched, 'tidak ada satu pun query ke tabel yang belum ada');
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'fms.outbox_table_missing')->once();
    }

    // ------------------------------------------------------------------ tanpa jaringan, tanpa antrean

    public function test_seluruh_alur_pelunasan_tanpa_satu_pun_permintaan_http_keluar(): void
    {
        config([
            'fms.sync_enabled' => true,
            'fms.connections.staging' => ['url' => 'https://fms-staging.contoh.test/api/integration/v1/lms-sales', 'key_id' => 'kid-palsu', 'secret' => 'rahasia-palsu'],
            'fms.connections.produksi' => ['url' => 'https://fms.contoh.test/api/integration/v1/lms-sales', 'key_id' => 'kid-palsu', 'secret' => 'rahasia-palsu'],
        ]);
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $this->fmsPromo();

        // Jalur kode aktif, kode lama, duplikat, dan pelunasan manual, semuanya lewat applyGatewayStatus tanpa API Midtrans.
        $a = $this->checkoutCourse($buyer, $this->fmsCourse());
        $oldCode = $a->code;
        $newCode = $this->applyPromoTo($buyer, $oldCode); // memasang promo memang bertanya ke Midtrans (di luar pelunasan)

        // Mulai dari pencatat HTTP yang bersih: sejak sini TIDAK boleh ada permintaan HTTP keluar sama sekali.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake();
        Queue::fake();
        $service = app(CheckoutService::class);
        $service->applyGatewayStatus($a->fresh(), ['order_id' => $newCode, 'transaction_status' => 'settlement', 'gross_amount' => '135000.00', 'payment_type' => 'qris']);
        $service->applyGatewayStatus($a->fresh(), ['order_id' => $oldCode, 'transaction_status' => 'settlement', 'gross_amount' => '150000.00', 'payment_type' => 'qris']);

        $b = $this->checkoutCourse($buyer, $this->fmsCourse());
        Livewire::actingAs($admin)->test(TransactionManager::class)->call('openStatusModal', $b->id)->set('newStatus', 'paid')->call('updateStatus');

        $this->assertGreaterThan(0, FmsOutbox::count());
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_observer_dan_penulis_tidak_memakai_jaringan_antrean_atau_penanganan_sesudah_commit(): void
    {
        $observer = app(TransactionFmsObserver::class);
        $this->assertNotInstanceOf(ShouldHandleEventsAfterCommit::class, $observer);
        $this->assertNotInstanceOf(ShouldQueue::class, $observer);
        $this->assertFalse(property_exists($observer, 'afterCommit'));

        foreach (['app/Observers/TransactionFmsObserver.php', 'app/Services/Fms/FmsOutboxWriter.php', 'app/Services/Fms/SalePayloadBuilder.php'] as $file) {
            $source = file_get_contents(base_path($file));
            foreach (['Http::', 'dispatch(', 'Queue::', 'Bus::', 'Mail::', 'Notification::', 'curl_', 'file_get_contents(', 'ShouldQueue', 'ShouldHandleEventsAfterCommit'] as $forbidden) {
                // Pembanding membaca kode, bukan komentar: baris komentar dibuang.
                $code = preg_replace('#^\s*(//|\*|/\*).*$#m', '', $source);
                $this->assertStringNotContainsString($forbidden, (string) $code, "$file memakai $forbidden");
            }
        }
    }

    public function test_observer_terdaftar_di_service_provider_bukan_di_booted_milik_d3(): void
    {
        $provider = file_get_contents(base_path('app/Providers/AppServiceProvider.php'));
        $this->assertStringContainsString('Transaction::observe(\App\Observers\TransactionFmsObserver::class)', $provider);

        $transaction = file_get_contents(base_path('app/Models/Transaction.php'));
        $this->assertStringNotContainsString('TransactionFmsObserver', $transaction, 'Transaction::booted() milik D3 tidak disentuh');
        $this->assertStringNotContainsString('fms', strtolower($transaction));
    }

    public function test_transaksi_yang_tidak_lunas_tidak_memicu_pembacaan_tabel_outbox(): void
    {
        $touched = [];
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        DB::listen(function ($query) use (&$touched) {
            if (str_contains($query->sql, 'fms_outbox') || str_contains($query->sql, 'information_schema')) {
                $touched[] = $query->sql;
            }
        });

        $trx->update(['status' => 'expired']);
        $trx->update(['payment_type' => 'qris']);

        $this->assertSame([], $touched, 'observer keluar lebih awal untuk perubahan yang bukan pelunasan');
        $this->assertSame(0, FmsOutbox::count());
    }

    public function test_nilai_terlalu_panjang_dipotong_dan_tidak_pernah_menjadi_galat_penulisan(): void
    {
        $tooLong = str_repeat('x', 25);
        config(['fms.targets' => ['staging', $tooLong]]);
        $buyer = $this->makeUser('student');
        $trx = $this->pendingTransaction($buyer, $this->fmsCourse());

        $trx->update(['status' => 'paid', 'payment_type' => 'qris', 'raw_response' => [
            'order_id' => str_repeat('A', 150), 'transaction_id' => str_repeat('B', 150), 'gross_amount' => '150000.00',
        ]]);

        $rows = $this->saleRows($trx);
        $this->assertSame(['staging'], $rows->pluck('target')->all(), 'nama target di atas 20 karakter tidak dibuatkan baris (kolom terbatas)');
        $this->assertSame(100, strlen($rows->first()->order_id));
        $this->assertSame(100, strlen($rows->first()->midtrans_transaction_id));
        $this->assertSame('paid', $trx->fresh()->status);
    }

    public function test_catatan_alasan_dibatasi_panjangnya(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pendingTransaction($buyer, $this->fmsCourse(['fms_product_code' => null]));
        $trx->markNeedsReview(str_repeat('catatan panjang tanpa data pribadi ', 80));
        $trx->fresh()->update(['status' => 'paid', 'payment_type' => 'manual']);

        $row = $this->saleRows($trx)->first();

        $this->assertLessThanOrEqual(1000, strlen((string) $row->alasan_catatan));
        $this->assertSame(FmsOutbox::REASON_NEEDS_REVIEW, $row->alasan_kode);
    }

    public function test_alamat_email_di_catatan_d3_tidak_disalin_ke_catatan_outbox(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pendingTransaction($buyer, $this->fmsCourse());
        $trx->markNeedsReview('Dihubungi lewat orang@contoh.test soal nominal.');

        $trx->fresh()->update(['status' => 'paid', 'payment_type' => 'qris', 'raw_response' => ['order_id' => $trx->code, 'gross_amount' => '150000.00']]);

        $note = (string) $this->saleRows($trx)->first()->alasan_catatan;
        $this->assertStringNotContainsString('orang@contoh.test', $note);
        $this->assertStringContainsString('[email]', $note);
    }
}
