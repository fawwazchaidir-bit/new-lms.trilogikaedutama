<?php

namespace Tests\Feature\Security;

use App\Exceptions\CheckoutException;
use App\Livewire\Admin\BundleManager;
use App\Models\Bundle;
use App\Models\Enrollment;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Notifications\AdminPaymentReceivedNotification;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tindak lanjut B (review adversarial PR #2): checkout, promo, dan transaksi bundle.
 * Snap diganti lewat CheckoutService::requestSnapToken sehingga tes tidak menyentuh jaringan.
 */
class ReviewPaymentFindingsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const SERVER_KEY = 'SB-Mid-server-test';

    /** Parameter yang dikirim ke Snap pada panggilan terakhir. */
    private array $snapCalls = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);
        Notification::fake();
        Http::fake();
    }

    /** Pasang CheckoutService yang tokennya diatur tes (mengembalikan token atau melempar galat). */
    private function fakeSnap(?\Closure $respond = null): void
    {
        $this->snapCalls = [];
        $this->partialMock(CheckoutService::class, function ($mock) use ($respond) {
            $mock->shouldReceive('requestSnapToken')->andReturnUsing(function (array $params) use ($respond) {
                $this->snapCalls[] = $params;

                return $respond ? $respond($params) : 'snap-'.count($this->snapCalls);
            });
        });
    }

    private function trx($buyer, $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id,
            'course_id' => $course?->id,
            'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000,
            'amount' => 150000,
            'discount_amount' => 0,
            'status' => 'pending',
            'snap_token' => 'tok-lama',
        ], $attributes));
    }

    private function promo(array $attributes = []): PromoCode
    {
        return PromoCode::create(array_merge([
            'code' => 'HEMAT10', 'slug' => 'hemat10', 'name' => 'Hemat', 'value' => 10, 'is_percentage' => true,
            'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ], $attributes));
    }

    private function bundle(array $courses, array $attributes = []): Bundle
    {
        $bundle = Bundle::create(array_merge(['title' => 'Paket Hemat', 'slug' => 'paket-hemat', 'price' => 150000, 'is_active' => true], $attributes));
        $bundle->courses()->attach(array_map(fn ($c) => $c->id, $courses));

        return $bundle;
    }

    // ------------------------------------------------------------------ Promo per kursus

    public function test_course_restricted_promo_only_applies_to_its_courses(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $cheap = $this->makeCourse(null, ['price' => 150000]);
        $other = $this->makeCourse(null, ['price' => 150000]);
        $promo = $this->promo(['value' => 100]);
        $promo->courses()->attach($cheap->id);

        $wrong = $this->trx($buyer, $other);
        $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'HEMAT10', 'transaction_code' => $wrong->code])
            ->assertOk()->assertJson(['success' => false])
            ->assertJsonFragment(['message' => 'Kode promo ini tidak berlaku untuk kursus ini.']);
        $this->assertSame(150000, (int) $wrong->fresh()->amount);
        $this->assertNull($wrong->fresh()->promo_code_id);

        $right = $this->trx($buyer, $cheap);
        $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'HEMAT10', 'transaction_code' => $right->code])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame(0, (int) $right->fresh()->amount);
    }

    public function test_course_restricted_promo_is_rejected_for_bundles(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse();
        $bundle = $this->bundle([$course, $this->makeCourse()]);
        $this->promo()->courses()->attach($course->id);
        $trx = $this->trx($buyer, null, ['bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL')]);

        $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'HEMAT10', 'transaction_code' => $trx->code])
            ->assertJson(['success' => false]);
        $this->assertNull($trx->fresh()->promo_code_id);
    }

    public function test_unrestricted_promo_applies_to_any_course_and_bundle(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $promo = $this->promo();
        $trxCourse = $this->trx($buyer, $this->makeCourse());
        $bundle = $this->bundle([$this->makeCourse()]);
        $trxBundle = $this->trx($buyer, null, ['bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL')]);

        $service = app(CheckoutService::class);
        $this->actingAs($buyer);
        $this->assertSame(135000, $service->applyPromoCode($trxCourse, 'HEMAT10')['final_amount']);
        $this->assertSame(135000, $service->applyPromoCode($trxBundle, 'HEMAT10')['final_amount']);
        $this->assertSame($promo->id, $trxBundle->fresh()->promo_code_id);
    }

    // ------------------------------------------------------------------ Snap gagal tidak merusak transaksi

    public function test_failed_snap_when_applying_promo_leaves_transaction_untouched_and_hides_gateway_message(): void
    {
        $this->fakeSnap(fn () => throw new \RuntimeException('API response: {"server_key":"rahasia-gateway"}'));
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->makeCourse());
        $this->promo();
        $code = $trx->code;

        $response = $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'HEMAT10', 'transaction_code' => $code])
            ->assertOk()->assertJson(['success' => false]);

        $this->assertStringNotContainsString('rahasia-gateway', $response->getContent());
        $fresh = $trx->fresh();
        $this->assertSame($code, $fresh->code);
        $this->assertSame('tok-lama', $fresh->snap_token);
        $this->assertSame(150000, (int) $fresh->amount);
        $this->assertNull($fresh->promo_code_id);
        $this->assertSame(0, (int) $fresh->discount_amount);
    }

    public function test_failed_snap_when_removing_promo_leaves_transaction_untouched(): void
    {
        $this->fakeSnap(fn () => throw new \RuntimeException('timeout gateway'));
        $buyer = $this->makeUser('student');
        $promo = $this->promo();
        $trx = $this->trx($buyer, $this->makeCourse(), ['amount' => 135000, 'discount_amount' => 15000, 'promo_code_id' => $promo->id]);
        $code = $trx->code;

        $this->actingAs($buyer)->postJson(route('promo.remove'), ['transaction_code' => $code])
            ->assertOk()->assertJson(['success' => false]);

        $fresh = $trx->fresh();
        $this->assertSame($code, $fresh->code);
        $this->assertSame('tok-lama', $fresh->snap_token);
        $this->assertSame(135000, (int) $fresh->amount, 'nominal harus tetap cocok dengan token Snap lama');
        $this->assertSame($promo->id, $fresh->promo_code_id);
    }

    public function test_apply_and_remove_promo_update_amount_code_and_token_together(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->makeCourse());
        $this->promo();

        $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'HEMAT10', 'transaction_code' => $trx->code])
            ->assertJson(['success' => true]);
        $applied = $trx->fresh();
        $this->assertSame(135000, (int) $applied->amount);
        $this->assertSame(135000, $this->snapCalls[0]['transaction_details']['gross_amount']);
        $this->assertSame($applied->code, $this->snapCalls[0]['transaction_details']['order_id']);

        $this->actingAs($buyer)->postJson(route('promo.remove'), ['transaction_code' => $applied->code])
            ->assertJson(['success' => true]);
        $removed = $trx->fresh();
        $this->assertSame(150000, (int) $removed->amount);
        $this->assertNull($removed->promo_code_id);
        $this->assertSame(150000, $this->snapCalls[1]['transaction_details']['gross_amount']);
        $this->assertSame($removed->code, $this->snapCalls[1]['transaction_details']['order_id']);
    }

    // ------------------------------------------------------------------ Pesan galat tidak bocor

    public function test_unexpected_exceptions_in_checkout_are_not_leaked_to_the_buyer(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);
        $trx = $this->trx($buyer, $course);

        $this->mock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('applyPromoCode')->andThrow(new \RuntimeException('SQLSTATE[40001] select * from promo_codes where rahasia-sql'));
            $mock->shouldReceive('removePromoCode')->andThrow(new \RuntimeException('rahasia-hapus'));
            $mock->shouldReceive('findOrCreateCourseTransaction')->andThrow(new \RuntimeException('API response: rahasia-gateway'));
        });

        $json = $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'X', 'transaction_code' => $trx->code])
            ->assertStatus(500)->assertJson(['success' => false]);
        $this->assertStringNotContainsString('rahasia', $json->getContent());

        $json = $this->actingAs($buyer)->postJson(route('promo.remove'), ['transaction_code' => $trx->code])
            ->assertStatus(500)->assertJson(['success' => false]);
        $this->assertStringNotContainsString('rahasia', $json->getContent());

        $this->actingAs($buyer)->from(route('courses.show', $course->slug))->get(route('checkout.show', $course->slug))
            ->assertRedirect()
            ->assertSessionHas('error', 'Terjadi kesalahan. Silakan coba lagi.');
    }

    public function test_domain_messages_from_checkout_exception_are_still_shown(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->makeCourse());
        $this->mock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('applyPromoCode')->andThrow(new CheckoutException('Kode promo sudah kadaluarsa.'));
        });

        $this->actingAs($buyer)->postJson(route('promo.validate'), ['code' => 'X', 'transaction_code' => $trx->code])
            ->assertOk()->assertJson(['success' => false, 'message' => 'Kode promo sudah kadaluarsa.']);
    }

    // ------------------------------------------------------------------ Bundle

    public function test_success_page_renders_for_bundle_transactions(): void
    {
        $buyer = $this->makeUser('student');
        $bundle = $this->bundle([$this->makeCourse(), $this->makeCourse()], ['title' => 'Paket Lengkap Uji']);
        $trx = $this->trx($buyer, null, ['bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL'), 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($buyer)->get(route('checkout.success', $trx->code))
            ->assertOk()
            ->assertSee('Paket Lengkap Uji')
            ->assertSee(route('dashboard'));
    }

    public function test_success_page_survives_a_bundle_deleted_after_payment(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, null, ['bundle_id' => null, 'course_id' => null, 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->assertOk();
    }

    public function test_admin_payment_notification_handles_bundle_transactions(): void
    {
        $buyer = $this->makeUser('student');
        $admin = $this->makeUser('admin');
        $bundle = $this->bundle([$this->makeCourse()], ['title' => 'Paket Notifikasi']);

        $viaBundle = $this->trx($buyer, null, ['bundle_id' => $bundle->id]);
        $data = (new AdminPaymentReceivedNotification($viaBundle))->toArray($admin);
        $this->assertStringContainsString('Paket Notifikasi', $data['message']);

        $orphan = $this->trx($buyer, null, ['bundle_id' => null]);
        $data = (new AdminPaymentReceivedNotification($orphan))->toArray($admin);
        $this->assertStringContainsString('Bundle', $data['message']);

        $course = $this->makeCourse(null, ['title' => 'Kursus Tunggal']);
        $data = (new AdminPaymentReceivedNotification($this->trx($buyer, $course)))->toArray($admin);
        $this->assertStringContainsString('Kursus Tunggal', $data['message']);
    }

    public function test_bundle_with_pending_transactions_cannot_be_deleted(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $bundle = $this->bundle([$this->makeCourse()]);
        $trx = $this->trx($buyer, null, ['bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL')]);

        Livewire::actingAs($admin)->test(BundleManager::class)->call('delete', $bundle->id);
        $this->assertNotNull($bundle->fresh(), 'bundle dengan transaksi pending tidak boleh terhapus');

        $trx->update(['status' => 'expired']);
        Livewire::actingAs($admin)->test(BundleManager::class)->call('delete', $bundle->id);
        $this->assertNull(Bundle::find($bundle->id));
    }

    public function test_paid_transaction_without_courses_logs_critical(): void
    {
        $this->makeUser('admin');
        $buyer = $this->makeUser('student');
        $bundle = $this->bundle([$this->makeCourse()]);
        $trx = $this->trx($buyer, null, ['bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL')]);
        $bundle->courses()->detach();

        Log::spy();
        app(CheckoutService::class)->applyGatewayStatus($trx, ['transaction_status' => 'settlement', 'gross_amount' => '150000.00', 'payment_type' => 'bank_transfer']);

        Log::shouldHaveReceived('critical')->withArgs(fn ($message) => str_contains($message, 'tidak ada kursus'))->once();
    }

    public function test_empty_bundle_cannot_be_checked_out(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $bundle = Bundle::create(['title' => 'Kosong', 'slug' => 'kosong', 'price' => 100000, 'is_active' => true]);

        $this->expectException(CheckoutException::class);
        app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'));
    }

    // ------------------------------------------------------------------ Kursus draf

    public function test_draft_courses_cannot_be_enrolled_or_purchased_through_checkout(): void
    {
        $this->fakeSnap();
        $student = $this->makeUser('student');
        $free = $this->makeCourse(null, ['price' => 0, 'status' => 'draft']);
        $paid = $this->makeCourse(null, ['price' => 150000, 'status' => 'draft']);

        $this->actingAs($student)->get(route('checkout.show', $free->slug))->assertNotFound();
        $this->actingAs($student)->get(route('checkout.show', $paid->slug))->assertNotFound();

        $this->assertSame(0, Enrollment::where('user_id', $student->id)->count());
        $this->assertSame(0, Transaction::where('user_id', $student->id)->count());
    }

    public function test_existing_access_to_an_unpublished_course_is_kept(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000, 'status' => 'draft']);
        $this->enroll($student, $course);

        $this->actingAs($student)->get(route('checkout.show', $course->slug))
            ->assertRedirect(route('classroom.show', $course->slug));
    }

    public function test_published_free_course_still_enrolls(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 0]);

        $this->actingAs($student)->get(route('checkout.show', $course->slug))
            ->assertRedirect(route('classroom.show', $course->slug));
        $this->assertSame(1, Enrollment::where('user_id', $student->id)->count());
    }

    // ------------------------------------------------------------------ Transaksi gratis, kedaluwarsa, pembulatan, multibyte

    public function test_free_transaction_from_full_promo_survives_reopening_checkout(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);
        $trx = $this->trx($buyer, $course, ['amount' => 0, 'discount_amount' => 150000, 'snap_token' => null]);

        $result = app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course);

        $this->assertSame($trx->id, $result['transaction']->id);
        $this->assertNotNull(Transaction::find($trx->id), 'transaksi gratis tidak boleh dihapus');
        $this->assertCount(0, $this->snapCalls, 'Snap tidak boleh dipanggil untuk nominal 0');

        $bundle = $this->bundle([$course]);
        $bundleTrx = $this->trx($buyer, null, ['bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL'), 'amount' => 0, 'snap_token' => null]);
        $result = app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'));
        $this->assertSame($bundleTrx->id, $result['transaction']->id);
        $this->assertNotNull(Transaction::find($bundleTrx->id));
    }

    public function test_pending_transaction_older_than_24_hours_is_not_reused(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);
        $old = $this->trx($buyer, $course);
        $old->forceFill(['created_at' => now()->subHours(25)])->save();

        $result = app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course);

        $this->assertNotSame($old->id, $result['transaction']->id);
        $this->assertFalse($result['is_existing']);
        $this->assertSame('expired', $old->fresh()->status);
    }

    public function test_recent_pending_transaction_is_reused(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $course = $this->makeCourse(null, ['price' => 150000]);
        $recent = $this->trx($buyer, $course);
        $recent->forceFill(['created_at' => now()->subHours(23)])->save();

        $result = app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course);

        $this->assertSame($recent->id, $result['transaction']->id);
        $this->assertTrue($result['is_existing']);
    }

    public function test_percentage_discount_is_rounded_to_whole_rupiah_everywhere(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->makeCourse(), ['original_amount' => 100001, 'amount' => 100001]);
        $this->promo(['value' => 33]);

        $this->actingAs($buyer);
        $result = app(CheckoutService::class)->applyPromoCode($trx, 'HEMAT10');

        $this->assertSame(67001, $result['final_amount']);
        $this->assertSame(33000, $result['discount_amount']);
        $this->assertSame(67001, (int) $trx->fresh()->amount);
        $this->assertEquals(67001, $trx->fresh()->amount, 'nominal tersimpan harus bilangan bulat');
        $this->assertSame(67001, $this->snapCalls[0]['transaction_details']['gross_amount']);
    }

    public function test_item_names_are_cut_by_characters_not_bytes(): void
    {
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        // 49 karakter ASCII + tanda pisah 3-byte tepat di batas byte ke-50.
        $title = str_repeat('a', 49).'–Lanjutan Materi';
        $course = $this->makeCourse(null, ['price' => 150000, 'title' => $title]);

        app(CheckoutService::class)->findOrCreateCourseTransaction($buyer, $course);

        $name = $this->snapCalls[0]['item_details'][0]['name'];
        $this->assertTrue(mb_check_encoding($name, 'UTF-8'));
        $this->assertNotFalse(json_encode(['name' => $name]), 'item_details harus bisa di-json_encode');
        $this->assertSame(50, mb_strlen($name));
        $this->assertSame(str_repeat('a', 49).'–', $name);
    }
}
