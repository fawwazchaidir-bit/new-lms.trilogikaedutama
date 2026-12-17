<?php

namespace Tests\Feature;

use App\Livewire\Payment\Show as PaymentShow;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Keputusan pemilik (17 Des 2026): DANA, gerai (Alfamart/Indomaret), dan paylater (Akulaku/Kredivo) punya pilihan sendiri di
 * layar 3, dengan batas nominal per kanal. Hanya berlaku bila MIDTRANS_CARRY_METHOD menyala (bawaan mati).
 */
class PaymentMethodPickerTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    /** @var list<array> */
    private array $snapCalls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->snapCalls = [];
        $this->partialMock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('requestSnapToken')->andReturnUsing(function (array $params) {
                $this->snapCalls[] = $params;

                return 'snap-token-'.count($this->snapCalls);
            });
        });

        Notification::fake();
        Mail::fake();
        config(['checkout.carry_method_to_snap' => true]);
    }

    private function trx(int $amount): Transaction
    {
        $course = $this->makeCourse(null, ['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-1', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return Transaction::create([
            'user_id' => $this->makeUser('student')->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => $amount, 'discount_amount' => 299000 - $amount, 'status' => 'pending',
            'elearning_ack_at' => now(),
        ]);
    }

    public function test_pemetaan_kanal_enam_pilihan(): void
    {
        $service = app(CheckoutService::class);

        $this->assertSame(['qris', 'va', 'card', 'dana', 'store', 'paylater'], array_keys(config('checkout.methods')));
        $this->assertSame(['dana'], $service->enabledPaymentsFor('dana', 299000));
        $this->assertSame(['alfamart', 'indomaret'], $service->enabledPaymentsFor('store', 299000));
        $this->assertSame(['akulaku', 'kredivo'], $service->enabledPaymentsFor('paylater', 299000));
        // Pilihan lama tidak berubah.
        $this->assertSame(['other_qris', 'gopay', 'shopeepay'], $service->enabledPaymentsFor('qris', 299000));
        $this->assertSame(['credit_card'], $service->enabledPaymentsFor('card', 299000));
    }

    public function test_batas_nominal_gerai_dan_paylater(): void
    {
        $service = app(CheckoutService::class);

        $this->assertNull($service->enabledPaymentsFor('store', 9999));
        $this->assertSame(['alfamart', 'indomaret'], $service->enabledPaymentsFor('store', 10000));
        $this->assertSame(['alfamart', 'indomaret'], $service->enabledPaymentsFor('store', 5000000));
        $this->assertNull($service->enabledPaymentsFor('store', 5000001));

        $this->assertNull($service->enabledPaymentsFor('paylater', 4999));
        $this->assertSame(['akulaku', 'kredivo'], $service->enabledPaymentsFor('paylater', 5000));
        $this->assertSame(['akulaku', 'kredivo'], $service->enabledPaymentsFor('paylater', 99000000)); // paylater tanpa batas atas

        // Metode tanpa batas tidak dipengaruhi nominal; tanpa nominal, batas tidak diperiksa (pemanggil lama).
        $this->assertSame(['dana'], $service->enabledPaymentsFor('dana', 100));
        $this->assertSame(['alfamart', 'indomaret'], $service->enabledPaymentsFor('store'));
        $this->assertFalse($service->methodAvailableFor('bitcoin', 100000));
    }

    public function test_fitur_mati_tidak_membatasi_kanal_apa_pun(): void
    {
        config(['checkout.carry_method_to_snap' => false]);

        $this->assertNull(app(CheckoutService::class)->enabledPaymentsFor('dana', 299000));
    }

    public function test_layar_3_menampilkan_enam_pilihan_untuk_nominal_biasa(): void
    {
        $trx = $this->trx(299000);

        $html = $this->actingAs($trx->user)->get(route('payment.show', $trx->code))->assertOk()->getContent();

        foreach (['QRIS', 'Virtual Account', 'Kartu kredit / debit', 'DANA', 'Bayar di gerai', 'Bayar nanti (paylater)'] as $label) {
            $this->assertStringContainsString($label, $html, $label);
        }
        $this->assertSame(6, substr_count($html, 'type="radio" name="payment_method"'));
        $this->assertStringContainsString('Alfamart atau Indomaret', $html);
    }

    public function test_pilihan_di_luar_batas_nominal_disembunyikan(): void
    {
        $small = $this->trx(7000); // di bawah batas gerai (10.000) tetapi di atas batas paylater (5.000)
        $html = $this->actingAs($small->user)->get(route('payment.show', $small->code))->getContent();
        $this->assertStringNotContainsString('Bayar di gerai', $html);
        $this->assertStringContainsString('Bayar nanti (paylater)', $html);
        $this->assertSame(5, substr_count($html, 'type="radio" name="payment_method"'));
    }

    public function test_pilihan_tersembunyi_tidak_pernah_menghasilkan_token_terbatas(): void
    {
        $trx = $this->trx(7000);

        // Pembeli (atau klien yang dimanipulasi) memilih gerai untuk nominal di bawah batas: token dibuat tanpa pembatasan kanal.
        Livewire::actingAs($trx->user)->test(PaymentShow::class, ['transaction' => $trx])
            ->call('regenerateToken', 'store')->assertDispatched('token-regenerated');

        $this->assertCount(1, $this->snapCalls);
        $this->assertArrayNotHasKey('enabled_payments', $this->snapCalls[0]);
    }

    public function test_pilihan_baru_dibawa_ke_snap_dan_tercatat(): void
    {
        foreach (['dana' => ['dana'], 'store' => ['alfamart', 'indomaret'], 'paylater' => ['akulaku', 'kredivo']] as $method => $channels) {
            $this->snapCalls = [];
            $trx = $this->trx(299000);

            Livewire::actingAs($trx->user)->test(PaymentShow::class, ['transaction' => $trx])
                ->call('regenerateToken', $method)->assertDispatched('token-regenerated');

            $this->assertSame($channels, $this->snapCalls[0]['enabled_payments'], $method);
            $this->assertSame($method, $trx->fresh()->selected_method);
            \Illuminate\Support\Facades\DB::table('transactions')->delete();
            \Illuminate\Support\Facades\DB::table('course_modules')->delete();
            \Illuminate\Support\Facades\DB::table('courses')->delete();
        }
    }

    public function test_tidak_ada_pilihan_yang_cocok_menampilkan_petunjuk_snap_biasa(): void
    {
        config(['checkout.methods' => ['store' => config('checkout.methods.store')]]); // hanya gerai, nominal di bawah batasnya
        $trx = $this->trx(7000);

        $html = $this->actingAs($trx->user)->get(route('payment.show', $trx->code))->getContent();

        $this->assertStringNotContainsString('data-method-picker', $html);
        $this->assertStringContainsString('Klik <strong>Bayar</strong>', $html);
    }
}
