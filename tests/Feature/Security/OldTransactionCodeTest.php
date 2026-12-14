<?php

namespace Tests\Feature\Security;

use App\Exceptions\CheckoutException;
use App\Livewire\Admin\TransactionManager;
use App\Models\Bundle;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Models\User;
use App\Notifications\AdminPaymentReceivedNotification;
use App\Notifications\InstructorNewEnrollmentNotification;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Paket D (D3): kode transaksi LAMA. Setiap pasang/lepas promo mengganti transactions.code, sedangkan token Snap
 * lama tetap bisa dibayar. Webhook untuk kode lama harus tetap melunasi transaksi yang benar, tepat satu kali,
 * dan pembayaran yang tidak cocok tidak boleh membuka akses.
 *
 * Midtrans dipalsukan seluruhnya: Snap lewat CheckoutService::requestSnapToken, pembatalan lewat
 * CheckoutService::cancelGatewayOrder, dan API status lewat Http::fake (tidak pernah menghubungi Midtrans nyata).
 */
class OldTransactionCodeTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const SERVER_KEY = 'SB-Mid-server-test';

    /** "Midtrans palsu": order_id => isi respons API status. */
    private array $orders = [];

    /** order_id yang ditanyakan ke API status, berurutan. */
    private array $statusCalls = [];

    /** URL penuh tiap panggilan ke API status, berurutan. */
    private array $statusUrls = [];

    private array $snapCalls = [];

    /** order_id yang diminta dibatalkan. */
    private array $cancelled = [];

    private bool $cancelFails = false;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);
        Notification::fake();

        Http::fake(function (Request $request) {
            if (preg_match('#/v2/(.+)/status$#', $request->url(), $m)) {
                $orderId = urldecode($m[1]);
                $this->statusCalls[] = $orderId;
                $this->statusUrls[] = $request->url();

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
            $mock->shouldReceive('cancelGatewayOrder')->andReturnUsing(function (string $code) {
                $this->cancelled[] = $code;
                if ($this->cancelFails) {
                    throw new \RuntimeException('Midtrans menolak pembatalan');
                }
            });
        });
    }

    // ------------------------------------------------------------------ Helper

    private function admin(): User
    {
        return $this->makeUser('admin');
    }

    private function promo(int $value = 10, string $code = 'HEMAT10'): PromoCode
    {
        return PromoCode::create([
            'code' => $code, 'slug' => strtolower($code), 'name' => 'Promo', 'value' => $value, 'is_percentage' => true,
            'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);
    }

    private function paidCourse(): Course
    {
        return $this->makeCourse(null, ['price' => 150000]);
    }

    /** Transaksi kursus lewat jalur checkout sungguhan (kode awal + token). */
    private function checkout(User $buyer, ?Course $course = null): Transaction
    {
        return app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course ?? $this->paidCourse())['transaction'];
    }

    private function applyPromo(User $buyer, string $code, string $promo = 'HEMAT10'): string
    {
        $res = $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => $promo, 'transaction_code' => $code]);
        $res->assertOk()->assertJson(['success' => true]);

        return $res->json('new_transaction_code');
    }

    private function removePromo(User $buyer, string $code): string
    {
        $res = $this->actingAs($buyer)->postJson(route('promo.remove'), ['transaction_code' => $code]);
        $res->assertOk()->assertJson(['success' => true]);

        return $res->json('new_transaction_code');
    }

    /** Atur apa yang dijawab API status Midtrans untuk $orderId. */
    private function midtransHas(string $orderId, string $status, string $gross, array $extra = []): void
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

    private function webhookFor(string $orderId, string $gross, string $status = 'settlement', ?string $signature = null)
    {
        $statusCode = '200';

        return $this->postJson(route('midtrans.callback'), [
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $gross,
            'transaction_status' => $status,
            'payment_type' => 'bank_transfer',
            'signature_key' => $signature ?? hash('sha512', $orderId.$statusCode.$gross.self::SERVER_KEY),
        ]);
    }

    /** Pembeli membayar order $orderId di Midtrans, lalu Midtrans mengirim webhook. */
    private function pay(string $orderId, string $gross, string $status = 'settlement')
    {
        $this->midtransHas($orderId, $status, $gross);

        return $this->webhookFor($orderId, $gross, $status);
    }

    private function agedDays(Transaction $trx, int $days): void
    {
        Transaction::whereKey($trx->id)->update(['created_at' => now()->subDays($days)]);
    }

    private function assertGrantedOnce(User $buyer, User $admin, Course $course): void
    {
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->count());
        Notification::assertSentToTimes($buyer, PaymentInvoiceNotification::class, 1);
        Notification::assertSentToTimes($admin, AdminPaymentReceivedNotification::class, 1);
        Notification::assertSentToTimes($buyer, NewEnrollmentNotification::class, 1);
        Notification::assertSentToTimes($course->instructor, InstructorNewEnrollmentNotification::class, 1);
    }

    // ------------------------------------------------------------------ (a) kode lama dengan nominal lama

    public function test_a_settlement_on_old_code_after_promo_grants_access_once_even_when_repeated(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo();
        $trx = $this->checkout($buyer, $course);
        $oldCode = $trx->code;

        $newCode = $this->applyPromo($buyer, $oldCode);
        $this->assertNotSame($oldCode, $newCode, 'prasyarat: promo mengganti kode');
        $this->assertSame('pending', $trx->fresh()->status);

        // Token lama dibayar penuh (nominal lama 150.000), webhook datang dengan kode LAMA; diulang 3 kali.
        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['message' => 'OK', 'result' => 'paid']);
        $this->webhookFor($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'already_paid']);
        $this->webhookFor($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'already_paid']);

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame($oldCode, $fresh->raw_response['order_id'], 'bukti: yang dibayar adalah kode lama');
        $this->assertSame(150000, (int) $fresh->amount, 'nominal transaksi disesuaikan dengan nominal yang benar-benar dibayar');
        $this->assertSame(0, (int) $fresh->discount_amount);
        $this->assertNull($fresh->promo_code_id, 'promo tidak dipakai karena pembeli membayar harga penuh');
        $this->assertGrantedOnce($buyer, $admin, $course);
        $this->assertSame(0, $promo->fresh()->used_count);
        $this->assertSame(0, DB::table('promo_code_usage')->count());
    }

    public function test_a2_settlement_on_a_middle_code_pays_with_its_own_amount_and_promo(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo();
        $trx = $this->checkout($buyer, $course);

        $c2 = $this->applyPromo($buyer, $trx->code);   // 135.000 + promo
        $c3 = $this->removePromo($buyer, $c2);          // 150.000 tanpa promo (aktif)
        $this->assertSame($c3, $trx->fresh()->code);
        $this->assertSame(150000, (int) $trx->fresh()->amount);

        // Peserta membayar token promo (kode tengah): 135.000 < nominal aktif 150.000, tetapi cocok dengan kode itu.
        $this->pay($c2, '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->webhookFor($c2, '135000.00')->assertOk()->assertJson(['result' => 'already_paid']);
        $this->webhookFor($c2, '135000.00')->assertOk()->assertJson(['result' => 'already_paid']);

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame(135000, (int) $fresh->amount);
        $this->assertSame(15000, (int) $fresh->discount_amount);
        $this->assertSame($promo->id, $fresh->promo_code_id);
        $this->assertGrantedOnce($buyer, $admin, $course);
        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertSame(1, DB::table('promo_code_usage')->where('transaction_id', $trx->id)->count());
    }

    public function test_apply_remove_apply_then_webhook_for_the_first_code(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo();
        $trx = $this->checkout($buyer, $course);
        $first = $trx->code;

        $c2 = $this->applyPromo($buyer, $first);
        $c3 = $this->removePromo($buyer, $c2);
        $c4 = $this->applyPromo($buyer, $c3);
        $this->assertCount(4, array_unique([$first, $c2, $c3, $c4]));

        $this->pay($first, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(4, TransactionCode::where('transaction_id', $trx->id)->count());
        $this->assertGrantedOnce($buyer, $admin, $course);
        $this->assertSame(0, $promo->fresh()->used_count);
    }

    public function test_bundle_transaction_is_paid_through_an_old_code(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $courseA = $this->paidCourse();
        $courseB = $this->paidCourse();
        $bundle = Bundle::create(['title' => 'Paket Hemat', 'slug' => 'paket-hemat', 'price' => 150000, 'is_active' => true]);
        $bundle->courses()->attach([$courseA->id, $courseB->id]);
        $this->promo();

        $trx = app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'))['transaction'];
        $oldCode = $trx->code;
        $newCode = $this->applyPromo($buyer, $oldCode);
        $this->assertNotSame($oldCode, $newCode);

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->webhookFor($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'already_paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(2, Enrollment::where('user_id', $buyer->id)->count());
        Notification::assertSentToTimes($buyer, NewEnrollmentNotification::class, 2);
        Notification::assertSentToTimes($buyer, PaymentInvoiceNotification::class, 1);
        Notification::assertSentToTimes($admin, AdminPaymentReceivedNotification::class, 1);
    }

    // ------------------------------------------------------------------ (b) nominal tidak cocok -> tinjauan

    public static function mismatchedAmounts(): array
    {
        return [
            'kurang dari nominal kode lama' => ['100000.00'],
            'lebih dari nominal kode lama' => ['200000.00'],
            'selisih sen' => ['150000.50'],
            'sama dengan nominal kode AKTIF, bukan kode lama' => ['135000.00'],
            'nol' => ['0.00'],
        ];
    }

    #[DataProvider('mismatchedAmounts')]
    public function test_b_old_code_with_another_amount_is_flagged_for_review_and_gets_no_access(string $gross): void
    {
        Log::spy();
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $this->promo();
        $trx = $this->checkout($buyer, $course);
        $oldCode = $trx->code;
        $activeCode = $this->applyPromo($buyer, $oldCode);

        $this->pay($oldCode, $gross)->assertOk()->assertJson(['result' => 'needs_review']);

        $fresh = $trx->fresh();
        $this->assertSame('pending', $fresh->status, 'status tetap pending: ENUM tidak diubah, tanda ada di kolom sendiri');
        $this->assertSame($activeCode, $fresh->code);
        $this->assertNotNull($fresh->needs_review_at);
        $this->assertStringContainsString($oldCode, (string) $fresh->needs_review_note);
        $this->assertSame(0, Enrollment::count());
        Notification::assertNothingSent();
        $this->assertSame(0, DB::table('promo_code_usage')->count());

        // Pengiriman ulang tidak menambah apa pun dan tidak mencatat critical lagi.
        $this->webhookFor($oldCode, $gross)->assertOk();
        $this->assertSame($fresh->needs_review_note, $trx->fresh()->needs_review_note);
        $this->assertSame(0, Enrollment::count());
        Log::shouldHaveReceived('critical')
            ->withArgs(function ($message, $context = []) use ($trx, $oldCode, $buyer) {
                $json = json_encode($context);

                return ($context['code'] ?? null) === $trx->fresh()->code
                    && ($context['old_code'] ?? null) === $oldCode
                    && ! str_contains($json, $buyer->email)
                    && ! str_contains($json, (string) $buyer->name);
            })
            ->once();
    }

    public function test_b2_flagged_transaction_is_neither_discarded_nor_duplicated_nor_editable(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $this->promo();
        $trx = $this->checkout($buyer, $course);
        $oldCode = $trx->code;
        $activeCode = $this->applyPromo($buyer, $oldCode);
        $this->pay($oldCode, '100000.00')->assertOk();
        $this->agedDays($trx, 3); // lewat 24 jam: tanpa tanda, discardIfStale akan menandainya expired

        $again = app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course);

        $this->assertTrue($again['is_existing']);
        $this->assertSame($trx->id, $again['transaction']->id);
        $this->assertSame('pending', $trx->fresh()->status, 'tidak boleh dibuang/di-expire otomatis');
        $this->assertSame(1, Transaction::where('user_id', $buyer->id)->count(), 'tidak ada transaksi ganda');

        // Pasang/lepas promo ditolak selama ditinjau: kode dan nominal tidak boleh bergeser lagi.
        $this->actingAs($buyer)->postJson(route('promo.remove'), ['transaction_code' => $activeCode])
            ->assertOk()->assertJson(['success' => false]);
        $this->assertSame($activeCode, $trx->fresh()->code);
        $this->assertNotNull($trx->fresh()->needs_review_at);
    }

    public function test_b3_flagged_bundle_transaction_is_not_recreated(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $bundle = Bundle::create(['title' => 'Paket Hemat', 'slug' => 'paket-hemat', 'price' => 150000, 'is_active' => true]);
        $bundle->courses()->attach([$this->paidCourse()->id]);
        $this->promo();

        $trx = app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'))['transaction'];
        $oldCode = $trx->code;
        $this->applyPromo($buyer, $oldCode);
        $this->pay($oldCode, '120000.00')->assertOk()->assertJson(['result' => 'needs_review']);
        $this->agedDays($trx, 3); // tanpa tanda, discardIfStale menandainya expired

        $again = app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'));

        $this->assertSame($trx->id, $again['transaction']->id);
        $this->assertNotNull(Transaction::find($trx->id));
        $this->assertSame('pending', $trx->fresh()->status);
    }

    public function test_b4_flagged_transaction_without_a_token_is_shown_as_is_not_recreated_or_deleted(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $bundle = Bundle::create(['title' => 'Paket Hemat', 'slug' => 'paket-hemat', 'price' => 150000, 'is_active' => true]);
        $bundle->courses()->attach([$this->paidCourse()->id]);
        $flaggedCourse = Transaction::create([
            'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000, 'amount' => 150000, 'discount_amount' => 0, 'status' => 'pending',
            'snap_token' => null, 'needs_review_at' => now(), 'needs_review_note' => 'uji',
        ]);
        $flaggedBundle = Transaction::create([
            'user_id' => $buyer->id, 'bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL'),
            'original_amount' => 150000, 'amount' => 150000, 'discount_amount' => 0, 'status' => 'pending',
            'snap_token' => null, 'needs_review_at' => now(), 'needs_review_note' => 'uji',
        ]);

        $c = app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course);
        $b = app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'));

        $this->assertSame($flaggedCourse->id, $c['transaction']->id);
        $this->assertSame($flaggedBundle->id, $b['transaction']->id);
        $this->assertNotNull(Transaction::find($flaggedBundle->id), 'tidak dihapus untuk dibuat ulang');
        $this->assertSame([], $this->snapCalls, 'tidak meminta token baru untuk transaksi yang sedang ditinjau');
        $this->assertNull($flaggedCourse->fresh()->snap_token);
    }

    public function test_b5_expire_or_cancel_on_the_active_code_does_not_release_a_flagged_transaction(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $this->promo();
        $trx = $this->checkout($buyer, $course);
        $oldCode = $trx->code;
        $active = $this->applyPromo($buyer, $oldCode);
        $this->pay($oldCode, '100000.00')->assertOk()->assertJson(['result' => 'needs_review']);

        foreach (['expire', 'cancel', 'deny'] as $status) {
            $this->pay($active, '135000.00', $status)->assertOk()->assertJson(['result' => 'ignored']);
        }

        $this->assertSame('pending', $trx->fresh()->status, 'tetap pending: pembeli tidak boleh bisa membuat transaksi baru');
        $this->assertTrue(app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course)['is_existing']);
        $this->assertSame(1, Transaction::where('user_id', $buyer->id)->count());
    }

    public function test_stale_tab_returning_from_an_old_token_lands_on_success_and_is_paid_at_once(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $this->promo();
        $trx = $this->checkout($buyer, $course);
        $oldCode = $trx->code;
        $this->applyPromo($buyer, $oldCode);
        $this->midtransHas($oldCode, 'settlement', '150000.00');

        // Snap di tab lama mengalihkan ke /checkout/success/{kode lama}: sebelumnya 404 padahal pembeli sudah membayar.
        $this->actingAs($buyer)->get(route('checkout.success', $oldCode))->assertOk();

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame(150000, (int) $fresh->amount);
        $this->assertSame($oldCode, $fresh->raw_response['order_id']);
        $this->assertGrantedOnce($buyer, $admin, $course);

        // Webhook yang menyusul tidak menambah efek.
        $this->webhookFor($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'already_paid']);
        $this->assertGrantedOnce($buyer, $admin, $course);
    }

    public function test_stale_success_page_with_an_unsettled_old_token_waits_without_granting(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $oldCode = $trx->code;
        $this->applyPromo($buyer, $oldCode);
        // Midtrans tidak mengenal order lama (404): belum ada pembayaran.

        $this->actingAs($buyer)->get(route('checkout.success', $oldCode))->assertRedirect(route('dashboard'));

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_old_code_urls_resolve_only_for_the_owner_or_admin(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $other = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $oldCode = $trx->code;
        $this->applyPromo($buyer, $oldCode);

        $this->actingAs($buyer)->get(route('payment.show', $oldCode))->assertOk();
        $this->actingAs($admin)->get(route('payment.show', $oldCode))->assertOk();
        $this->actingAs($other)->get(route('payment.show', $oldCode))->assertNotFound();
        $this->actingAs($other)->get(route('checkout.success', $oldCode))->assertNotFound();
        $this->actingAs($buyer)->get(route('payment.show', 'TRX-TIDAK-ADA'))->assertNotFound();
    }

    // ------------------------------------------------------------------ (c) kode aktif tetap bekerja (kontrol)

    public function test_c_active_code_keeps_working_after_promo_changes(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo();
        $trx = $this->checkout($buyer, $course);
        $active = $this->applyPromo($buyer, $trx->code);

        $this->pay($active, '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->webhookFor($active, '135000.00')->assertOk()->assertJson(['result' => 'already_paid']);

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame(135000, (int) $fresh->amount);
        $this->assertSame($promo->id, $fresh->promo_code_id);
        $this->assertGrantedOnce($buyer, $admin, $course);
        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertNull($fresh->needs_review_at);
    }

    // ------------------------------------------------------------------ (d) kuota promo tidak dipakai dua kali

    public function test_d_paying_the_promo_code_and_then_the_active_code_uses_the_promo_once(): void
    {
        Log::spy();
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo();
        $trx = $this->checkout($buyer, $course);
        $c2 = $this->applyPromo($buyer, $trx->code);
        $c3 = $this->removePromo($buyer, $c2);

        $this->pay($c2, '135000.00')->assertOk()->assertJson(['result' => 'paid']);            // kode lama (promo)
        $this->pay($c3, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']); // kode aktif juga dibayar

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame(135000, (int) $fresh->amount, 'pembayaran kedua tidak mengubah transaksi yang sudah lunas');
        $this->assertGrantedOnce($buyer, $admin, $course);
        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertSame(1, DB::table('promo_code_usage')->where('transaction_id', $trx->id)->count());
        $this->assertNotNull($fresh->needs_review_at, 'uang masuk dua kali: pemilik harus meninjau');
        $this->assertStringContainsString($c3, (string) $fresh->needs_review_note);
        Log::shouldHaveReceived('critical')->once();
    }

    public function test_d2_paying_the_active_code_and_then_an_old_code_is_flagged_as_double_payment(): void
    {
        Log::spy();
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo();
        $trx = $this->checkout($buyer, $course);
        $c1 = $trx->code;
        $c2 = $this->applyPromo($buyer, $c1);

        $this->pay($c2, '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->pay($c1, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);
        $this->webhookFor($c1, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']); // ulang: tetap satu catatan

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame(135000, (int) $fresh->amount);
        $this->assertGrantedOnce($buyer, $admin, $course);
        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertSame(1, substr_count((string) $fresh->needs_review_note, $c1), 'dicatat sekali, bukan tiap webhook');
        Log::shouldHaveReceived('critical')->once();
    }

    public function test_two_webhooks_for_old_and_new_code_back_to_back_apply_exactly_once(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo();
        $trx = $this->checkout($buyer, $course);
        $c1 = $trx->code;
        $c2 = $this->applyPromo($buyer, $c1);
        $this->midtransHas($c1, 'settlement', '150000.00');
        $this->midtransHas($c2, 'settlement', '135000.00');

        $results = [
            $this->webhookFor($c1, '150000.00')->json('result'),
            $this->webhookFor($c2, '135000.00')->json('result'),
            $this->webhookFor($c1, '150000.00')->json('result'),
            $this->webhookFor($c2, '135000.00')->json('result'),
        ];

        $this->assertSame(['paid', 'duplicate_payment', 'already_paid', 'duplicate_payment'], $results);
        $this->assertGrantedOnce($buyer, $admin, $course);
        $this->assertSame(0, $promo->fresh()->used_count, 'yang diterapkan adalah kode pertama (harga penuh, tanpa promo)');
        $this->assertSame(1, Transaction::count());
    }

    // ------------------------------------------------------------------ (e) transaksi gratis (promo 100%)

    public function test_e_free_transaction_from_full_promo_is_unaffected(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo(100);
        $trx = $this->checkout($buyer, $course);
        $free = $this->applyPromo($buyer, $trx->code);

        $fresh = $trx->fresh();
        $this->assertSame(0, (int) $fresh->amount);
        $this->assertNull($fresh->snap_token);

        $this->actingAs($buyer)->get(route('checkout.success', $free))->assertOk();

        $paid = $trx->fresh();
        $this->assertSame('paid', $paid->status);
        $this->assertSame('free', $paid->payment_type);
        $this->assertGrantedOnce($buyer, $admin, $course);
        $this->assertSame(1, $promo->fresh()->used_count);
        $this->assertNotContains($free, $this->statusCalls, 'transaksi gratis tidak menanyakan Midtrans');
    }

    public function test_e2_old_code_paid_in_full_before_the_free_transaction_is_completed(): void
    {
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo(100);
        $trx = $this->checkout($buyer, $course);
        $oldCode = $trx->code;
        $this->applyPromo($buyer, $oldCode);

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame(150000, (int) $fresh->amount, 'pembeli benar-benar membayar penuh, bukan gratis');
        $this->assertNull($fresh->promo_code_id);
        $this->assertSame(0, $promo->fresh()->used_count);
        $this->assertGrantedOnce($buyer, $admin, $course);
    }

    public function test_e3_old_code_paid_after_the_free_transaction_was_completed_is_flagged(): void
    {
        Log::spy();
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo(100);
        $trx = $this->checkout($buyer, $course);
        $oldCode = $trx->code;
        $free = $this->applyPromo($buyer, $oldCode);
        $this->actingAs($buyer)->get(route('checkout.success', $free))->assertOk();

        $this->pay($oldCode, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame('free', $fresh->payment_type);
        $this->assertNotNull($fresh->needs_review_at);
        $this->assertGrantedOnce($buyer, $admin, $course);
        $this->assertSame(1, $promo->fresh()->used_count);
        Log::shouldHaveReceived('critical')->once();
    }

    // ------------------------------------------------------------------ Status non-pembayaran kode lama

    public static function nonPaymentStatuses(): array
    {
        return [['expire'], ['cancel'], ['deny'], ['failure'], ['pending']];
    }

    #[DataProvider('nonPaymentStatuses')]
    public function test_non_payment_status_on_old_code_never_touches_the_parent_transaction(string $status): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $oldCode = $trx->code;
        $active = $this->applyPromo($buyer, $oldCode);
        $before = $trx->fresh();

        $this->pay($oldCode, '150000.00', $status)->assertOk()->assertJson(['result' => 'old_code_ignored']);

        $after = $trx->fresh();
        $this->assertSame('pending', $after->status);
        $this->assertSame($active, $after->code);
        $this->assertSame($before->snap_token, $after->snap_token, 'token aktif tidak boleh hilang karena kode lama kedaluwarsa');
        $this->assertSame(135000, (int) $after->amount);
        $this->assertNull($after->needs_review_at);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_expire_on_old_code_does_not_downgrade_a_transaction_paid_via_the_new_code(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $oldCode = $trx->code;
        $active = $this->applyPromo($buyer, $oldCode);
        $this->pay($active, '135000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->pay($oldCode, '150000.00', 'expire')->assertOk()->assertJson(['result' => 'old_code_ignored']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertNull($trx->fresh()->needs_review_at);
        $this->assertSame(1, Enrollment::count());
    }

    // ------------------------------------------------------------------ Tanda tangan, kode tak dikenal, kegagalan

    public function test_old_code_with_a_wrong_signature_is_rejected_and_unknown_codes_stay_404(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $oldCode = $trx->code;
        $this->applyPromo($buyer, $oldCode);
        $this->midtransHas($oldCode, 'settlement', '150000.00');
        $callsBefore = count($this->statusCalls);

        $this->webhookFor($oldCode, '150000.00', 'settlement', 'tanda-tangan-salah')->assertForbidden();
        $this->assertSame($callsBefore, count($this->statusCalls), 'tanpa tanda tangan sah, Midtrans tidak ditanya');
        $this->assertSame('pending', $trx->fresh()->status);

        $this->webhookFor('TRX-TIDAK-PERNAH-ADA', '150000.00')->assertNotFound();
        $this->assertSame(0, Enrollment::count());
    }

    public function test_old_code_webhook_returns_503_when_midtrans_status_cannot_be_read(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $oldCode = $trx->code;
        $this->applyPromo($buyer, $oldCode);

        // Midtrans tidak mengenal order itu (palsu menjawab 404): Midtrans harus mengulang, tidak ada yang berubah.
        $this->webhookFor($oldCode, '150000.00')->assertStatus(503);

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_webhook_for_the_code_of_a_deleted_transaction_is_404(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $oldCode = $trx->code;
        $this->applyPromo($buyer, $oldCode);
        $trx->delete();

        $this->pay($oldCode, '150000.00')->assertNotFound();
    }

    // ------------------------------------------------------------------ Buku kode (transaction_codes)

    public function test_every_code_a_transaction_ever_used_is_recorded_with_its_own_amount(): void
    {
        $buyer = $this->makeUser('student');
        $promo = $this->promo();
        $trx = $this->checkout($buyer);
        $c1 = $trx->code;

        $c2 = $this->applyPromo($buyer, $c1);
        $c3 = $this->removePromo($buyer, $c2);

        $rows = TransactionCode::where('transaction_id', $trx->id)->orderBy('id')->get();
        $this->assertSame([$c1, $c2, $c3], $rows->pluck('code')->all());
        $this->assertSame([150000, 135000, 150000], $rows->map(fn ($r) => (int) $r->amount)->all());
        $this->assertSame([0, 15000, 0], $rows->map(fn ($r) => (int) $r->discount_amount)->all());
        $this->assertSame([null, $promo->id, null], $rows->pluck('promo_code_id')->all());
        $this->assertNull($rows->first()->settled_at);
        $this->assertSame($c3, $trx->fresh()->code, 'kode aktif = baris terakhir');
    }

    public function test_free_promo_code_is_recorded_with_zero_amount(): void
    {
        $buyer = $this->makeUser('student');
        $this->promo(100);
        $trx = $this->checkout($buyer);

        $free = $this->applyPromo($buyer, $trx->code);

        $row = TransactionCode::where('code', $free)->firstOrFail();
        $this->assertSame(0, (int) $row->amount);
        $this->assertSame($trx->id, $row->transaction_id);
    }

    public function test_removing_a_full_promo_restores_the_price_and_the_old_free_code_stays_recorded(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo(100);
        $trx = $this->checkout($buyer);

        $free = $this->applyPromo($buyer, $trx->code);
        $restored = $this->removePromo($buyer, $free);

        $rows = TransactionCode::where('transaction_id', $trx->id)->orderBy('id')->get();
        $this->assertSame(3, $rows->count());
        $this->assertSame([150000, 0, 150000], $rows->map(fn ($r) => (int) $r->amount)->all());
        $this->assertSame($restored, $trx->fresh()->code);
        $this->assertNotNull($trx->fresh()->snap_token, 'harga penuh kembali punya token Snap');

        // Midtrans tidak pernah menerbitkan token bernilai 0, jadi "pelunasan" untuk kode gratis itu janggal:
        // tidak boleh memberi akses, hanya ditandai untuk ditinjau.
        $this->pay($free, '0.00')->assertOk()->assertJson(['result' => 'needs_review']);
        $this->assertSame(0, Enrollment::count());
        $this->assertNotNull($trx->fresh()->needs_review_at);
    }

    public function test_failed_snap_request_leaves_the_code_book_untouched(): void
    {
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $code = $trx->code;

        $this->partialMock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('requestSnapToken')->andThrow(new \RuntimeException('gateway mati'));
            $mock->shouldReceive('cancelGatewayOrder');
        });

        $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'HEMAT10', 'transaction_code' => $code])
            ->assertOk()->assertJson(['success' => false]);

        $this->assertSame([$code], TransactionCode::where('transaction_id', $trx->id)->pluck('code')->all());
        $this->assertSame($code, $trx->fresh()->code);
    }

    public function test_transaction_codes_are_unique_and_deleted_with_their_transaction(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkout($buyer);

        try {
            DB::table('transaction_codes')->insert([
                'transaction_id' => $trx->id, 'code' => $trx->code, 'amount' => 1, 'discount_amount' => 0,
            ]);
            $this->fail('kode ganda seharusnya ditolak oleh indeks unik');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame(1, TransactionCode::where('code', $trx->code)->count());
        }

        $trx->delete();
        $this->assertSame(0, TransactionCode::count(), 'buku kode ikut terhapus bersama transaksinya');
    }

    // ------------------------------------------------------------------ Pembatalan order lama (usaha terbaik)

    public function test_superseded_order_is_cancelled_only_while_it_is_pending_at_midtrans(): void
    {
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $c1 = $trx->code;
        $this->midtransHas($c1, 'pending', '150000.00');   // VA sudah dibuat tetapi belum dibayar

        $c2 = $this->applyPromo($buyer, $c1);

        $this->assertSame([$c1], $this->cancelled);
        $this->assertSame($c2, $trx->fresh()->code);
    }

    public function test_superseded_order_is_never_cancelled_when_unknown_or_already_paid_at_midtrans(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();

        $trxA = $this->checkout($buyer);
        $this->applyPromo($buyer, $trxA->code);           // Midtrans tidak mengenal order (404): belum dibayar sama sekali

        $other = $this->makeUser('student');
        $trxB = $this->checkout($other);
        $oldB = $trxB->code;
        $this->midtransHas($oldB, 'settlement', '150000.00');   // sudah lunas, webhook belum diproses
        $this->applyPromo($other, $oldB);

        $this->assertSame([], $this->cancelled, 'tidak boleh membatalkan pembayaran yang sedang berlangsung/lunas');
        $this->assertSame('pending', $trxB->fresh()->status);

        // Webhook susulan untuk kode lama itu tetap melunasi (inilah jalur yang menangkapnya).
        $this->webhookFor($oldB, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->assertSame('paid', $trxB->fresh()->status);
    }

    public function test_cancel_failure_never_fails_the_promo(): void
    {
        Log::spy();
        $this->cancelFails = true;
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $c1 = $trx->code;
        $this->midtransHas($c1, 'pending', '150000.00');

        $c2 = $this->applyPromo($buyer, $c1);

        $this->assertSame([$c1], $this->cancelled);
        $this->assertSame($c2, $trx->fresh()->code);
        $this->assertSame(135000, (int) $trx->fresh()->amount);
        Log::shouldHaveReceived('warning')->withArgs(fn ($m) => str_contains($m, 'membatalkan order lama'))->once();
    }

    public function test_cancellation_can_be_switched_off_by_config(): void
    {
        config(['services.midtrans.cancel_superseded' => false]);
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $c1 = $trx->code;
        $this->midtransHas($c1, 'pending', '150000.00');

        $this->applyPromo($buyer, $c1);

        $this->assertSame([], $this->cancelled);
        $this->assertNotContains($c1, $this->statusCalls, 'tidak menanyakan Midtrans sama sekali');
    }

    public function test_no_midtrans_call_at_all_when_the_server_key_is_not_configured(): void
    {
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer); // konfigurasi valid: D11 menolak transaksi baru bila server key kosong
        $kode = $trx->code;

        config(['services.midtrans.server_key' => '']);

        // D11: pasang promo bernominal butuh token baru, jadi ditolak dengan pesan jelas SEBELUM gateway disentuh.
        $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'HEMAT10', 'transaction_code' => $kode])
            ->assertOk()
            ->assertJson(['success' => false, 'message' => \App\Services\MidtransConfigCheck::PESAN_PEMBELI]);

        $this->assertSame([], $this->statusCalls);
        $this->assertSame([], $this->cancelled);
        $this->assertSame($kode, $trx->fresh()->code);
    }

    public function test_promo_flow_does_not_change_the_snap_amounts_it_already_sent(): void
    {
        // Pengaman regresi: gross_amount dan order_id yang dikirim ke Snap tetap pasangan (kode baru, nominal baru).
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);

        $c2 = $this->applyPromo($buyer, $trx->code);

        $last = end($this->snapCalls);
        $this->assertSame($c2, $last['transaction_details']['order_id']);
        $this->assertSame(135000, $last['transaction_details']['gross_amount']);
    }

    // ------------------------------------------------------------------ Perbaikan temuan peninjau (D3)

    /**
     * Pembeli X memasang lalu melepas promo: slot kuota dibebaskan, tetapi token berdiskon (kode B) tetap hidup.
     * Pembeli Y mengambil slot terakhir. Kode B kemudian dibayar: uangnya sudah masuk jadi akses tetap diberikan,
     * tetapi pelampauan kuota harus terlihat oleh pemilik.
     */
    private function overshootQuota(int $maxUses): array
    {
        $admin = $this->admin();
        $course = $this->paidCourse();
        $promo = $this->promo();
        $promo->update(['max_uses' => $maxUses]);

        $x = $this->makeUser('student');
        $y = $this->makeUser('student');
        $tx = $this->checkout($x, $course);
        $xb = $this->applyPromo($x, $tx->code);
        $this->removePromo($x, $xb);

        $ty = $this->checkout($y, $course);
        $yb = $this->applyPromo($y, $ty->code);
        $this->pay($yb, '135000.00')->assertOk()->assertJson(['result' => 'paid']);

        return [$x, $course, $promo, $tx, $xb];
    }

    public function test_old_code_payment_that_exceeds_the_promo_quota_keeps_access_but_is_flagged(): void
    {
        Log::spy();
        [$x, $course, $promo, $tx, $xb] = $this->overshootQuota(1);
        $this->assertSame(1, $promo->fresh()->used_count);

        $this->pay($xb, '135000.00')->assertOk()->assertJson(['result' => 'paid']);

        $fresh = $tx->fresh();
        $this->assertSame('paid', $fresh->status, 'uang sudah masuk: pembayaran tidak boleh ditolak');
        $this->assertSame(1, Enrollment::where('user_id', $x->id)->where('course_id', $course->id)->count(), 'akses tetap diberikan');
        $this->assertSame(2, $promo->fresh()->used_count, 'pemakaian tercatat apa adanya');
        $this->assertNotNull($fresh->needs_review_at, 'pelampauan kuota harus terlihat oleh pemilik');
        $this->assertStringContainsString('Kuota promo HEMAT10 terlampaui', (string) $fresh->needs_review_note);
        $this->assertStringContainsString($xb, (string) $fresh->needs_review_note);
        $this->assertStringNotContainsString($x->email, (string) $fresh->needs_review_note);

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) use ($fresh) {
            return str_contains((string) $message, 'kuota promo terlampaui')
                && ($context['code'] ?? null) === $fresh->code
                && ($context['promo'] ?? null) === 'HEMAT10'
                && ($context['used_count'] ?? null) === 2
                && ($context['max_uses'] ?? null) === 1
                && ! array_key_exists('email', $context) && ! array_key_exists('user_id', $context);
        })->once();

        // Webhook diulang: tidak ada catatan, log, atau pemakaian tambahan.
        $this->webhookFor($xb, '135000.00')->assertOk()->assertJson(['result' => 'already_paid']);
        $this->assertSame(1, substr_count((string) $tx->fresh()->needs_review_note, 'Kuota promo'));
        $this->assertSame(2, $promo->fresh()->used_count);
    }

    public function test_old_code_payment_that_just_fills_the_promo_quota_is_not_flagged(): void
    {
        [$x, , $promo, $tx, $xb] = $this->overshootQuota(2);

        $this->pay($xb, '135000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame(2, $promo->fresh()->used_count);
        $this->assertNull($tx->fresh()->needs_review_at, 'tepat mencapai batas bukan pelampauan');
    }

    public function test_old_code_payment_locks_the_promo_row_before_writing_the_promo_to_the_transaction(): void
    {
        // Deadlock InnoDB: UPDATE transactions SET promo_code_id mengambil kunci S pada baris promo (cek FK), lalu
        // recordPromoUsage meminta kunci X pada baris yang sama. Beberapa webhook kode lama berpromo sama yang serentak
        // saling menahan S sambil menunggu X. Urutan kunci harus transaksi -> promo (sama dengan applyPromoCode),
        // yaitu kunci X promo diambil SEBELUM promo_code_id ditulis. (Balapan sungguhan: harness-d3/concurrency3.php.)
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $withPromo = $this->applyPromo($buyer, $trx->code);
        $this->removePromo($buyer, $withPromo);
        $this->midtransHas($withPromo, 'settlement', '135000.00');

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        $this->webhookFor($withPromo, '135000.00')->assertOk()->assertJson(['result' => 'paid']);

        $lock = $write = null;
        foreach ($queries as $i => $sql) {
            if ($lock === null && str_contains($sql, 'from `promo_codes`') && str_contains($sql, 'for update')) {
                $lock = $i;
            }
            if ($write === null && str_starts_with($sql, 'update `transactions`') && str_contains($sql, '`promo_code_id`')) {
                $write = $i;
            }
        }

        $this->assertNotNull($lock, 'baris promo harus dikunci (FOR UPDATE)');
        $this->assertNotNull($write, 'prasyarat: promo_code_id kode lama ditulis ke transaksi');
        $this->assertLessThan($write, $lock, 'kunci baris promo harus diambil sebelum transactions.promo_code_id ditulis');
    }

    // ------------------------------------------------------------------ Harga pecahan

    public function test_first_code_of_a_fractional_priced_course_is_paid_through_the_old_token_without_review(): void
    {
        // Snap hanya menerima rupiah bulat: harga 99999.50 ditagih 99999 (gross_amount = (int) amount).
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 99999.50]);
        $this->promo();
        $trx = $this->checkout($buyer, $course);
        $old = $trx->code;
        $this->assertSame(99999, end($this->snapCalls)['transaction_details']['gross_amount']);
        $this->applyPromo($buyer, $old);

        $this->pay($old, '99999.00')->assertOk()->assertJson(['result' => 'paid']);

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertNull($fresh->needs_review_at);
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->count());
    }

    public function test_fractional_price_still_flags_a_payment_that_differs_from_what_snap_charged(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 99999.50]);
        $this->promo();
        $trx = $this->checkout($buyer, $course);
        $old = $trx->code;
        $this->applyPromo($buyer, $old);

        $this->pay($old, '99999.50')->assertOk()->assertJson(['result' => 'needs_review']);   // bukan yang ditagih Snap

        $this->assertSame(0, Enrollment::where('user_id', $buyer->id)->count());
        $this->assertStringContainsString(
            'lunas di Midtrans Rp 99.999,50, tetapi nominal saat kode itu terbit Rp 99.999.',
            (string) $trx->fresh()->needs_review_note,
            'catatan menyebut nominal yang ditagih Snap dan sen yang dibayar, tanpa pembulatan yang menyamarkan selisih'
        );
    }

    // ------------------------------------------------------------------ Kode awal yang belum tercatat di buku

    public function test_previous_code_missing_from_the_book_is_recorded_when_a_promo_replaces_or_removes_it(): void
    {
        // Transaksi yang tidak punya baris buku untuk kode aktifnya (dibuat lewat penulisan tanpa event model, atau di
        // antara migrasi dan pemasangan kode bila urutan deploy dibalik): kode yang digantikan tetap harus tercatat,
        // bila tidak, token lamanya dijawab 404 dan pembeli membayar tanpa akses.
        $this->admin();
        $buyer = $this->makeUser('student');
        $course = $this->paidCourse();
        $promo = $this->promo();
        $now = now();
        $insert = fn (string $code, array $extra = []) => DB::table('transactions')->insertGetId(array_merge([
            'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => $code, 'original_amount' => 150000,
            'amount' => 150000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok',
            'created_at' => $now, 'updated_at' => $now,
        ], $extra));

        // (1) kode awal tanpa buku, lalu promo dipasang
        $id1 = $insert('TRX-TANPA-BUKU-1');
        $this->assertSame(0, TransactionCode::where('transaction_id', $id1)->count());
        $new1 = $this->applyPromo($buyer, 'TRX-TANPA-BUKU-1');

        $this->assertEqualsCanonicalizing(['TRX-TANPA-BUKU-1', $new1], TransactionCode::where('transaction_id', $id1)->pluck('code')->all());
        $row = TransactionCode::where('code', 'TRX-TANPA-BUKU-1')->first();
        $this->assertSame(150000, (int) $row->amount, 'nominal SAAT kode itu terbit, bukan nominal sesudah promo');
        $this->assertNull($row->promo_code_id);
        $this->pay('TRX-TANPA-BUKU-1', '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->assertSame('paid', Transaction::find($id1)->status);

        // (2) kode berpromo tanpa buku, lalu promo dilepas: nominal, potongan, dan promo kode lama ikut tercatat
        $buyer2 = $this->makeUser('student');
        $id2 = DB::table('transactions')->insertGetId([
            'user_id' => $buyer2->id, 'course_id' => $this->paidCourse()->id, 'code' => 'TRX-TANPA-BUKU-2', 'promo_code_id' => $promo->id,
            'original_amount' => 150000, 'amount' => 135000, 'discount_amount' => 15000, 'status' => 'pending', 'snap_token' => 'tok',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->removePromo($buyer2, 'TRX-TANPA-BUKU-2');

        $row2 = TransactionCode::where('code', 'TRX-TANPA-BUKU-2')->first();
        $this->assertNotNull($row2, 'kode berpromo yang dilepas harus tercatat');
        $this->assertSame($id2, $row2->transaction_id);
        $this->assertSame(135000, (int) $row2->amount);
        $this->assertSame(15000, (int) $row2->discount_amount);
        $this->assertSame($promo->id, $row2->promo_code_id);
        $this->pay('TRX-TANPA-BUKU-2', '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $paid2 = Transaction::find($id2);
        $this->assertSame(135000, (int) $paid2->amount);
        $this->assertSame($promo->id, $paid2->promo_code_id);
    }

    // ------------------------------------------------------------------ Penjaga yang sebelumnya tidak teruji (audit)

    public function test_applying_a_promo_is_refused_when_the_transaction_was_paid_in_the_meantime(): void
    {
        // Controller menyaring status=pending DI LUAR kunci; penjaga di service-lah yang menutup balapan "webhook
        // melunasi di antara pemuatan halaman dan penekanan tombol promo" (nominal transaksi lunas tidak boleh tertimpa).
        $this->admin();
        $buyer = $this->makeUser('student');
        $promo = $this->promo();
        $trx = $this->checkout($buyer);
        $snapBefore = count($this->snapCalls);
        $stale = Transaction::find($trx->id);                          // pembeli memuat halaman saat pending
        Transaction::whereKey($trx->id)->update(['status' => 'paid']); // webhook menang balapan

        try {
            app(CheckoutService::class)->applyPromoCode($stale, 'HEMAT10');
            $this->fail('pasang promo pada transaksi yang sudah lunas harus ditolak');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('tidak lagi menunggu pembayaran', $e->getMessage());
        }

        $fresh = $trx->fresh();
        $this->assertSame(150000, (int) $fresh->amount);
        $this->assertSame($trx->code, $fresh->code);
        $this->assertNull($fresh->promo_code_id);
        $this->assertSame(1, TransactionCode::where('transaction_id', $trx->id)->count(), 'tidak ada kode baru');
        $this->assertCount($snapBefore, $this->snapCalls, 'tidak meminta token Snap baru');
        $this->assertSame(0, $promo->fresh()->used_count);
    }

    public function test_removing_a_promo_is_refused_when_the_transaction_was_paid_in_the_meantime(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $withPromo = $this->applyPromo($buyer, $trx->code);
        $stale = Transaction::find($trx->id);
        Transaction::whereKey($trx->id)->update(['status' => 'paid']);

        try {
            app(CheckoutService::class)->removePromoCode($stale);
            $this->fail('lepas promo pada transaksi yang sudah lunas harus ditolak');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('tidak lagi menunggu pembayaran', $e->getMessage());
        }

        $this->assertSame(135000, (int) $trx->fresh()->amount, 'nominal transaksi lunas tidak tertimpa');
        $this->assertSame($withPromo, $trx->fresh()->code);
    }

    public function test_removing_a_promo_also_cancels_the_superseded_pending_order(): void
    {
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $c2 = $this->applyPromo($buyer, $trx->code);
        $this->midtransHas($c2, 'pending', '135000.00');

        $c3 = $this->removePromo($buyer, $c2);

        $this->assertSame([$c2], $this->cancelled);
        $this->assertSame($c3, $trx->fresh()->code);
    }

    public function test_stale_success_page_with_a_paid_old_token_is_not_completed_as_free_when_the_active_transaction_is_free(): void
    {
        // Pembeli membuka token 150.000, memasang promo 100% di tab lain (kode aktif gratis), lalu membayar PENUH lewat
        // tab lama dan kembali ke /checkout/success/{kode lama}: yang terjadi adalah pembayaran, bukan transaksi gratis.
        $this->admin();
        $buyer = $this->makeUser('student');
        $promo = $this->promo(100);
        $trx = $this->checkout($buyer);
        $old = $trx->code;
        $this->applyPromo($buyer, $old);
        $this->midtransHas($old, 'settlement', '150000.00');

        $this->actingAs($buyer)->get(route('checkout.success', $old))->assertOk();

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame(150000, (int) $fresh->amount, 'pembeli membayar penuh, bukan gratis');
        $this->assertNotSame('free', $fresh->payment_type);
        $this->assertSame(0, $promo->fresh()->used_count, 'promo tidak terpakai: yang dibayar adalah kode tanpa promo');
    }

    public function test_stale_success_page_and_webhook_use_the_incoming_order_id_not_the_one_written_in_the_status_body(): void
    {
        // Tanpa pemaksaan order_id, jalur kode lama diam-diam jatuh ke jalur kode aktif (nominal dibandingkan dengan
        // nominal aktif, hasil "underpaid"): isi respons status tanpa order_id tidak boleh mengubah kode yang dibayar.
        $this->admin();
        $stale = $this->makeUser('student');
        $hook = $this->makeUser('student');
        $this->promo();

        $trxA = $this->checkout($stale);
        $oldA = $trxA->code;
        $this->applyPromo($stale, $oldA);
        $this->midtransHas($oldA, 'settlement', '150000.00');
        unset($this->orders[$oldA]['order_id']);
        $this->actingAs($stale)->get(route('checkout.success', $oldA))->assertOk();
        $this->assertSame('paid', $trxA->fresh()->status, 'halaman sukses kode lama');
        $this->assertSame(150000, (int) $trxA->fresh()->amount);

        $trxB = $this->checkout($hook);
        $oldB = $trxB->code;
        $this->applyPromo($hook, $oldB);
        $this->midtransHas($oldB, 'settlement', '150000.00');
        unset($this->orders[$oldB]['order_id']);
        $this->webhookFor($oldB, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->assertSame(150000, (int) $trxB->fresh()->amount, 'webhook kode lama');
    }

    public function test_status_url_follows_the_configured_midtrans_mode(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $trx = $this->checkout($buyer);
        $this->midtransHas($trx->code, 'pending', '150000.00');

        $this->webhookFor($trx->code, '150000.00', 'pending')->assertOk();
        $this->assertSame('https://api.sandbox.midtrans.com/v2/'.$trx->code.'/status', end($this->statusUrls));

        config(['services.midtrans.is_production' => true]);
        $this->webhookFor($trx->code, '150000.00', 'pending')->assertOk();
        $this->assertSame('https://api.midtrans.com/v2/'.$trx->code.'/status', end($this->statusUrls));
    }

    public static function equivalentAmountFormats(): array
    {
        return ['bulat' => ['150000'], '1 desimal' => ['150000.0'], '2 desimal' => ['150000.00'], '3 desimal' => ['150000.000'], 'ilmiah' => ['1.5E5']];
    }

    #[DataProvider('equivalentAmountFormats')]
    public function test_old_code_amount_is_compared_numerically_not_as_text(string $gross): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $old = $trx->code;
        $this->applyPromo($buyer, $old);

        $this->pay($old, $gross)->assertOk()->assertJson(['result' => 'paid']);

        $this->assertNull($trx->fresh()->needs_review_at);
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count());
    }

    // ------------------------------------------------------------------ Pembukuan pembayaran ganda

    public function test_late_webhook_for_the_same_code_after_a_manual_paid_is_not_a_duplicate_payment(): void
    {
        Log::spy();
        $admin = $this->admin();
        $buyer = $this->makeUser('student');
        $trx = $this->checkout($buyer);

        Livewire::actingAs($admin)->test(TransactionManager::class)
            ->call('openStatusModal', $trx->id)->set('newStatus', 'paid')->set('statusNote', 'transfer dicek')->call('updateStatus');
        $this->assertSame('paid', $trx->fresh()->status);

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'already_paid']);

        $this->assertNull($trx->fresh()->needs_review_at, 'webhook terlambat untuk kode yang sama bukan pembayaran ganda');
        Log::shouldNotHaveReceived('critical');
    }

    public function test_replayed_webhook_of_a_flagged_duplicate_is_noted_and_logged_once(): void
    {
        Log::spy();
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $c1 = $trx->code;
        $c2 = $this->applyPromo($buyer, $c1);

        $this->pay($c1, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $this->pay($c2, '135000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);
        $this->webhookFor($c2, '135000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);
        $this->webhookFor($c2, '135000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);

        $this->assertSame(1, substr_count((string) $trx->fresh()->needs_review_note, $c2), 'dicatat sekali');
        Log::shouldHaveReceived('critical')->once();
    }

    public function test_active_code_that_settles_is_marked_applied_and_named_in_a_later_duplicate_note(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $c1 = $trx->code;
        $c2 = $this->applyPromo($buyer, $c1);

        $this->pay($c2, '135000.00')->assertOk()->assertJson(['result' => 'paid']);
        $row = TransactionCode::where('code', $c2)->first();
        $this->assertSame(TransactionCode::OUTCOME_APPLIED, $row->settled_outcome);
        $this->assertNotNull($row->settled_at);

        $this->pay($c1, '150000.00')->assertOk()->assertJson(['result' => 'duplicate_payment']);
        $this->assertStringContainsString('lewat kode '.$c2, (string) $trx->fresh()->needs_review_note);
    }

    public function test_replayed_mismatch_webhook_keeps_answering_needs_review(): void
    {
        $this->admin();
        $buyer = $this->makeUser('student');
        $this->promo();
        $trx = $this->checkout($buyer);
        $old = $trx->code;
        $this->applyPromo($buyer, $old);

        $this->pay($old, '100000.00')->assertOk()->assertJson(['result' => 'needs_review']);
        $this->webhookFor($old, '100000.00')->assertOk()->assertJson(['result' => 'needs_review']);
        $this->assertSame(1, substr_count((string) $trx->fresh()->needs_review_note, 'Kode lama'), 'catatan tidak dobel');
    }

    // ------------------------------------------------------------------ Atomisitas pembuatan transaksi + kode awal

    public function test_course_transaction_and_its_first_code_commit_or_fail_together(): void
    {
        $buyer = $this->makeUser('student');
        TransactionCode::creating(function () {
            throw new \RuntimeException('buku kode gagal');
        });

        try {
            $this->checkout($buyer);
            $this->fail('pembuatan transaksi seharusnya gagal bersama buku kodenya');
        } catch (\RuntimeException $e) {
            $this->assertSame('buku kode gagal', $e->getMessage());
        } finally {
            TransactionCode::flushEventListeners();
        }

        $this->assertSame(0, Transaction::count(), 'baris transaksi tidak boleh tertinggal tanpa catatan kodenya');
        $this->assertSame(0, TransactionCode::count());
    }

    public function test_bundle_transaction_and_its_first_code_commit_or_fail_together(): void
    {
        $buyer = $this->makeUser('student');
        $bundle = Bundle::create(['title' => 'Paket Atomik', 'slug' => 'paket-atomik', 'price' => 150000, 'is_active' => true]);
        $bundle->courses()->attach([$this->paidCourse()->id, $this->paidCourse()->id]);
        TransactionCode::creating(function () {
            throw new \RuntimeException('buku kode gagal');
        });

        try {
            app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'));
            $this->fail('pembuatan transaksi bundle seharusnya gagal bersama buku kodenya');
        } catch (\RuntimeException $e) {
            $this->assertSame('buku kode gagal', $e->getMessage());
        } finally {
            TransactionCode::flushEventListeners();
        }

        $this->assertSame(0, Transaction::count(), 'baris transaksi bundle tidak boleh tertinggal tanpa catatan kodenya');
        $this->assertSame(0, TransactionCode::count());
    }
}
