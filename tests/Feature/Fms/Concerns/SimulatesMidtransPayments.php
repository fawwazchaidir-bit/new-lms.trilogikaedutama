<?php

namespace Tests\Feature\Fms\Concerns;

use App\Models\Bundle;
use App\Models\Course;
use App\Models\FmsOutbox;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Security\BuildsLmsFixtures;

/**
 * Pembantu tes outbox FMS (L-1): alur pembayaran NYATA lewat kode produksi (rute webhook bertanda tangan, CheckoutService,
 * TransactionManager, perintah reconcile), dengan Midtrans dipalsukan seluruhnya (API status lewat Http::fake, Snap lewat
 * CheckoutService::requestSnapToken). Tidak ada tes yang menghubungi jaringan sungguhan, dan nilai di sini jelas palsu.
 */
trait SimulatesMidtransPayments
{
    use BuildsLmsFixtures;

    protected string $fmsServerKey = 'SB-Mid-server-fms-uji-palsu';

    /** "Midtrans palsu": order_id => isi respons API status. */
    protected array $orders = [];

    /** URL penuh semua permintaan HTTP keluar yang dilihat Http::fake, berurutan. */
    protected array $outbound = [];

    protected array $snapCalls = [];

    protected function setUpFmsPayments(): void
    {
        config([
            'services.midtrans.server_key' => $this->fmsServerKey,
            'services.midtrans.is_production' => false,
            // Outbox hanya mencatat transaksi lunas sejak batas ini; tes memajukan/memundurkannya sendiri bila perlu.
            'fms.start_at' => '2020-01-01T00:00:00+07:00',
            'fms.targets' => ['staging', 'produksi'],
            'fms.send_targets' => ['staging', 'produksi'],
            'fms.sync_enabled' => false,
            'fms.order_limit' => 5000000,
        ]);

        Notification::fake();

        Http::fake(function (Request $request) {
            $this->outbound[] = $request->url();

            if (preg_match('#/v2/(.+)/status$#', $request->url(), $m)) {
                $orderId = urldecode($m[1]);

                return isset($this->orders[$orderId])
                    ? Http::response($this->orders[$orderId], 200)
                    : Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404);
            }

            return Http::response([], 200);
        });

        $this->partialMock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('requestSnapToken')->andReturnUsing(function (array $params) {
                $this->snapCalls[] = $params;

                return 'snap-'.count($this->snapCalls);
            });
            $mock->shouldReceive('cancelGatewayOrder')->andReturnNull();
        });
    }

    // ------------------------------------------------------------------ data

    private int $fmsSequence = 0;

    protected function fmsCourse(array $attributes = []): Course
    {
        $this->fmsSequence++;

        return $this->makeCourse(null, array_merge([
            'price' => 150000,
            'access_duration_days' => 365,
            'fms_product_code' => 'EL-UJI-L'.$this->fmsSequence,
        ], $attributes));
    }

    /** @param  list<Course>  $courses */
    protected function fmsBundle(array $courses, int|float $price, string $slug = 'paket-uji'): Bundle
    {
        $bundle = Bundle::create(['title' => 'Paket Uji', 'slug' => $slug, 'price' => $price, 'is_active' => true]);
        $bundle->courses()->attach(array_map(fn (Course $course) => $course->id, $courses));

        return $bundle->load('courses');
    }

    protected function fmsPromo(int $value = 10, string $code = 'HEMAT10'): PromoCode
    {
        return PromoCode::create([
            'code' => $code, 'slug' => strtolower($code), 'name' => 'Promo', 'value' => $value, 'is_percentage' => true,
            'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);
    }

    /** Transaksi kursus lewat jalur checkout sungguhan (kode awal + token Snap palsu). */
    protected function checkoutCourse(User $buyer, Course $course): Transaction
    {
        return app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course)['transaction'];
    }

    protected function checkoutBundle(User $buyer, Bundle $bundle): Transaction
    {
        return app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'))['transaction'];
    }

    /** Pasang promo lewat rute sungguhan; mengembalikan kode transaksi BARU. */
    protected function applyPromoTo(User $buyer, string $code, string $promo = 'HEMAT10'): string
    {
        $res = $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => $promo, 'transaction_code' => $code]);
        $res->assertOk()->assertJson(['success' => true]);

        return $res->json('new_transaction_code');
    }

    /** Transaksi pending langsung (tanpa checkout): nominal, status, dan kolom lain bebas diatur. */
    protected function pendingTransaction(User $buyer, ?Course $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id,
            'course_id' => $course?->id,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000,
            'amount' => 150000,
            'discount_amount' => 0,
            'status' => 'pending',
            'snap_token' => 'tok-uji',
        ], $attributes));
    }

    // ------------------------------------------------------------------ Midtrans palsu

    /** Atur apa yang dijawab API status Midtrans untuk $orderId. */
    protected function midtransHas(string $orderId, string $status, string $gross, array $extra = []): void
    {
        $this->orders[$orderId] = array_merge([
            'status_code' => '200',
            'transaction_id' => 'mid-'.substr(md5($orderId), 0, 8),
            'order_id' => $orderId,
            'gross_amount' => $gross,
            'payment_type' => 'bank_transfer',
            'transaction_status' => $status,
            'fraud_status' => 'accept',
        ], $extra);
    }

    /** Webhook Midtrans dengan tanda tangan SAH (rute sungguhan). */
    protected function webhookFor(string $orderId, string $gross, string $status = 'settlement', ?string $signature = null)
    {
        $statusCode = '200';

        return $this->postJson(route('midtrans.callback'), [
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $gross,
            'transaction_status' => $status,
            'payment_type' => 'bank_transfer',
            'signature_key' => $signature ?? hash('sha512', $orderId.$statusCode.$gross.$this->fmsServerKey),
        ]);
    }

    /** Pembeli membayar order $orderId di Midtrans, lalu Midtrans mengirim webhook. */
    protected function pay(string $orderId, string $gross, string $status = 'settlement', array $extra = [])
    {
        $this->midtransHas($orderId, $status, $gross, $extra);

        return $this->webhookFor($orderId, $gross, $status);
    }

    // ------------------------------------------------------------------ outbox

    /** Semua baris outbox sebuah transaksi (sale dan review), berurutan. */
    protected function outboxOf(Transaction|int $transaction): \Illuminate\Support\Collection
    {
        return FmsOutbox::where('transaction_id', $transaction instanceof Transaction ? $transaction->id : $transaction)->orderBy('id')->get();
    }

    protected function saleRows(Transaction|int $transaction): \Illuminate\Support\Collection
    {
        return $this->outboxOf($transaction)->where('kind', FmsOutbox::KIND_SALE)->values();
    }

    protected function reviewRows(Transaction|int $transaction): \Illuminate\Support\Collection
    {
        return $this->outboxOf($transaction)->where('kind', FmsOutbox::KIND_REVIEW)->values();
    }

    /** Payload beku sebuah baris sebagai array (gagal bila kosong). */
    protected function payloadOf(FmsOutbox $row): array
    {
        $this->assertNotNull($row->payload_json, 'baris ini seharusnya punya payload beku');
        $decoded = json_decode($row->payload_json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    /** Tepat satu baris 'sale' per target yang dikonfigurasi, semuanya menunggu dan tanpa alasan. */
    protected function assertQueuedOncePerTarget(Transaction $transaction): \Illuminate\Support\Collection
    {
        $rows = $this->saleRows($transaction);

        $this->assertSame(['produksi', 'staging'], $rows->pluck('target')->sort()->values()->all(), 'tepat satu baris per target');
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::DEDUPE_SALE, $row->dedupe_key);
            $this->assertSame(FmsOutbox::STATUS_PENDING, $row->status, 'transaksi sah: menunggu dikirim');
            $this->assertNull($row->alasan_kode);
        }

        return $rows;
    }

    /** Semua permintaan HTTP keluar hanya ke API status Midtrans: tidak ada satu pun ke FMS. */
    protected function assertOnlyMidtransCalls(): void
    {
        foreach ($this->outbound as $url) {
            $this->assertStringContainsString('midtrans.com', $url, 'hanya Midtrans yang boleh dihubungi saat pelunasan');
        }
    }
}
