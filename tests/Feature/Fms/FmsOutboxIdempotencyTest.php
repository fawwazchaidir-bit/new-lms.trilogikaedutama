<?php

namespace Tests\Feature\Fms;

use App\Livewire\Admin\TransactionManager;
use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Services\Fms\AccessPeriodCalculator;
use App\Services\Fms\FmsOutboxWriter;
use App\Services\Fms\SalePayloadBuilder;
use App\Services\Fms\SalePayloadResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (A2/D4): satu penjualan = satu baris per target. Webhook yang diulang tidak membuat baris kedua dan tidak melempar galat;
 * admin yang menurunkan transaksi lunas lalu melunasinya lagi juga tidak menggandakan baris, dan pelunasannya tidak gagal.
 */
class FmsOutboxIdempotencyTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
    }

    public function test_webhook_berulang_tidak_membuat_baris_kedua_dan_tidak_melempar_galat(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $snapshot = fn () => $this->saleRows($trx)->map(fn (FmsOutbox $row) => [$row->id, $row->payload_sha256, $row->status, $row->updated_at->format('Y-m-d H:i:s.u')])->all();
        $before = $snapshot();

        foreach (range(1, 3) as $i) {
            $this->webhookFor($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'already_paid']);
        }

        $this->assertSame(2, FmsOutbox::count());
        $this->assertSame($before, $snapshot(), 'baris pertama tidak disentuh sama sekali');
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
    }

    public function test_webhook_kode_aktif_dan_kode_lama_bergantian_menghasilkan_tepat_dua_baris_sale(): void
    {
        $buyer = $this->makeUser('student');
        $this->fmsPromo();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $c1 = $trx->code;
        $c2 = $this->applyPromoTo($buyer, $c1);
        $this->midtransHas($c1, 'settlement', '150000.00');
        $this->midtransHas($c2, 'settlement', '135000.00');

        $results = [
            $this->webhookFor($c1, '150000.00')->json('result'),
            $this->webhookFor($c2, '135000.00')->json('result'),
            $this->webhookFor($c1, '150000.00')->json('result'),
            $this->webhookFor($c2, '135000.00')->json('result'),
        ];

        $this->assertSame(['paid', 'duplicate_payment', 'already_paid', 'duplicate_payment'], $results);
        $this->assertCount(2, $this->saleRows($trx), 'satu baris sale per target, tidak pernah ada baris sale kedua');
    }

    public function test_lunas_diturunkan_admin_ke_pending_lalu_lunas_lagi_tetap_satu_baris(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $first = $this->saleRows($trx)->map->only(['id', 'payload_sha256', 'status', 'order_id'])->all();
        $this->assertCount(2, $first);

        $component = Livewire::actingAs($admin)->test(TransactionManager::class);

        // Turun ke pending (save() biasa) ...
        $component->call('openStatusModal', $trx->id)->set('newStatus', 'pending')->call('updateStatus');
        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertSame(2, FmsOutbox::count(), 'menurunkan status tidak menulis apa pun');

        // ... lalu lunas lagi (jalur pelunasan manual): tidak boleh galat dan tidak boleh baris kedua.
        $component->call('openStatusModal', $trx->id)->set('newStatus', 'paid')->set('statusNote', 'lunas ulang')->call('updateStatus');

        $this->assertSame('paid', $trx->fresh()->status, 'pelunasan tidak gagal');
        $this->assertSame(2, FmsOutbox::count());
        $this->assertSame($first, $this->saleRows($trx)->map->only(['id', 'payload_sha256', 'status', 'order_id'])->all(), 'baris pertama tetap, payload beku tidak berubah');
    }

    public function test_status_success_legacy_turun_dan_naik_lagi_tetap_satu_baris(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->pendingTransaction($buyer, $this->fmsCourse());
        $raw = ['order_id' => $trx->code, 'gross_amount' => '150000.00', 'transaction_id' => 'mid-uji'];

        $trx->update(['status' => 'success', 'payment_type' => 'qris', 'raw_response' => $raw]);
        $trx->update(['status' => 'paid']); // success -> paid: sama-sama lunas, bukan transisi
        $this->assertSame(2, FmsOutbox::count());

        $trx->update(['status' => 'pending']);
        $trx->update(['status' => 'paid']);
        $this->assertSame(2, FmsOutbox::count());
    }

    public function test_baris_lama_tidak_berubah_walau_target_baru_ditambahkan_kemudian(): void
    {
        $buyer = $this->makeUser('student');
        config(['fms.targets' => ['staging']]);
        $trx = $this->pendingTransaction($buyer, $this->fmsCourse());
        $trx->update(['status' => 'paid', 'payment_type' => 'qris', 'raw_response' => ['order_id' => $trx->code, 'gross_amount' => '150000.00']]);
        $this->assertSame(['staging'], $this->saleRows($trx)->pluck('target')->all());
        $stagingId = $this->saleRows($trx)->first()->id;

        // Produksi dinyalakan kemudian: transisi lunas berikutnya melengkapi target yang belum punya baris, tanpa menyentuh staging.
        config(['fms.targets' => ['staging', 'produksi']]);
        $trx->update(['status' => 'pending']);
        $trx->update(['status' => 'paid']);

        $rows = $this->saleRows($trx);
        $this->assertSame(['produksi', 'staging'], $rows->pluck('target')->sort()->values()->all());
        $this->assertSame($stagingId, $rows->firstWhere('target', 'staging')->id);
    }

    public function test_transisi_antar_status_lunas_dan_lunas_kedua_tidak_menyusun_payload_lagi(): void
    {
        $counter = new class
        {
            public int $built = 0;

            public int $recorded = 0;
        };
        $this->app->instance(SalePayloadBuilder::class, new class(app(AccessPeriodCalculator::class), $counter) extends SalePayloadBuilder
        {
            public function __construct(AccessPeriodCalculator $periods, private object $counter)
            {
                parent::__construct($periods);
            }

            public function build(Transaction $transaction): SalePayloadResult
            {
                $this->counter->built++;

                return parent::build($transaction);
            }
        });
        $this->app->instance(FmsOutboxWriter::class, new class(app(SalePayloadBuilder::class), $counter) extends FmsOutboxWriter
        {
            public function __construct(SalePayloadBuilder $builder, private object $counter)
            {
                parent::__construct($builder);
            }

            public function recordSale(Transaction $transaction): int
            {
                $this->counter->recorded++;

                return parent::recordSale($transaction);
            }
        });
        $buyer = $this->makeUser('student');
        $trx = $this->pendingTransaction($buyer, $this->fmsCourse());

        $trx->update(['status' => 'paid', 'payment_type' => 'qris', 'raw_response' => ['order_id' => $trx->code, 'gross_amount' => '150000.00']]);
        $this->assertSame([1, 1], [$counter->recorded, $counter->built]);

        $trx->update(['status' => 'success']); // lunas -> lunas (data lama): bukan transisi
        $this->assertSame([1, 1], [$counter->recorded, $counter->built], 'perubahan antar status lunas tidak memanggil penulis');

        $trx->update(['status' => 'pending']);
        $trx->update(['status' => 'paid']); // lunas kedua: penulis dipanggil tetapi baris sudah ada, tidak ada pekerjaan ulang
        $this->assertSame(2, $counter->recorded);
        $this->assertSame(1, $counter->built, 'payload tidak disusun ulang untuk baris yang sudah ada');
        $this->assertSame(2, FmsOutbox::count());
    }
}
