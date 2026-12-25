<?php

namespace Tests\Feature\Fms;

use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Notifications\AdminPaymentReceivedNotification;
use App\Notifications\FinanceInvoiceRequestNotification;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-5 (kontrak keputusan 3 dan C1): pesanan di atas Rp 5.000.000 (batas e-meterai) TIDAK ditolak. Jalur checkout sampai
 * pelunasan berjalan seperti biasa (akses, bukti pembayaran, GA4, email finance), needs_review_at TIDAK terisi oleh fitur ini,
 * dan satu-satunya akibat adalah baris outbox berstatus perlu_ditinjau (OVER_LIMIT) yang tidak dikirim otomatis.
 */
class FmsOverLimitCheckoutTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    private const FINANCE = 'finance@trilogika.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
        config([
            'checkout.finance_email' => self::FINANCE,
            'tracking.meta.pixel_id' => null, 'tracking.meta.capi_token' => null,
            'tracking.google.ga4_measurement_id' => 'G-UJI1234567', 'tracking.google.ga4_api_secret' => 'rahasia-ga4-uji-palsu',
            'tracking.google.ads_id' => null, 'tracking.google.ads_purchase_label' => null,
        ]);
    }

    public function test_pembelian_di_atas_5_juta_berhasil_dari_halaman_checkout_sampai_pelunasan(): void
    {
        $held = $this->holdDeferred();
        $buyer = $this->makeUser('student');
        $admin = $this->makeUser('admin');
        $course = $this->fmsCourse(['price' => 6000000, 'slug' => 'kelas-mahal', 'status' => 'published']);

        // 1) Halaman checkout membuat transaksi Rp 6.000.000 (tidak ditolak, tidak dialihkan ke tanda tinjauan).
        $this->actingAs($buyer)->get('/checkout/'.$course->slug)->assertRedirect();
        $trx = Transaction::where('user_id', $buyer->id)->firstOrFail();
        $this->assertSame(6000000, (int) $trx->amount);
        $this->assertSame('pending', $trx->status);
        $this->assertNull($trx->needs_review_at);
        $trx->update([
            'invoice_requested' => true, 'company_name' => 'PT Uji Palsu', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Uji 1',
            'billing_email' => 'tagihan@uji.test', 'marketing_consent' => true, 'attribution' => ['google' => ['client_id' => '123456789.1700000000']],
            'elearning_ack_at' => now(),
        ]);

        // 2) Midtrans melunasi: webhook sungguhan.
        $this->pay($trx->code, '6000000.00', 'settlement', ['payment_type' => 'qris'])->assertOk()->assertJson(['result' => 'paid']);
        foreach ($held->held as $callback) {
            $callback();
        }

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertNull($fresh->needs_review_at, 'L-5: ditandai di outbox, BUKAN di transaksi (D3 tidak tersentuh)');
        $this->assertNull($fresh->needs_review_note);

        // Akses diberikan.
        $enrollment = Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->firstOrFail();
        $this->assertSame('active', $enrollment->status);
        $this->assertNotNull($enrollment->expires_at);

        // Notifikasi pembayaran, notifikasi admin, dan akses baru.
        Notification::assertSentToTimes($buyer, PaymentInvoiceNotification::class, 1);
        Notification::assertSentToTimes($admin, AdminPaymentReceivedNotification::class, 1);
        Notification::assertSentToTimes($buyer, NewEnrollmentNotification::class, 1);

        // Email finance (invoice resmi diminta pembeli) tetap berjalan.
        Notification::assertSentOnDemand(FinanceInvoiceRequestNotification::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === self::FINANCE);
        $this->assertNotNull($fresh->finance_emailed_at);

        // GA4 purchase dari server tetap terkirim (satu kali).
        $this->assertSame(1, Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'google-analytics.com'))->count());

        // Bukti pembayaran (PDF) tetap bisa diunduh pembeli.
        $receipt = $this->actingAs($buyer)->get(route('checkout.receipt', $fresh->code));
        $receipt->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $receipt->headers->get('Content-Type'));

        // Satu-satunya akibatnya: baris outbox perlu_ditinjau OVER_LIMIT per target; tidak dikirim.
        $rows = $this->saleRows($trx);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertSame(FmsOutbox::REASON_OVER_LIMIT, $row->alasan_kode);
            $this->assertNull($row->next_attempt_at);
            $this->assertSame(6000000, (int) $row->gross_amount);
        }
        $this->assertCount(0, $this->reviewRows($trx));
    }

    public function test_pembelian_bundle_di_atas_5_juta_juga_tidak_ditolak_di_checkout(): void
    {
        $buyer = $this->makeUser('student');
        $bundle = $this->fmsBundle([$this->fmsCourse(['status' => 'published']), $this->fmsCourse(['status' => 'published'])], 7000000, 'bundle-mahal');

        $this->actingAs($buyer)->get(route('checkout.bundle', $bundle->slug))->assertRedirect();

        $trx = Transaction::where('user_id', $buyer->id)->firstOrFail();
        $this->assertSame(7000000, (int) $trx->amount);
        $this->assertNull($trx->needs_review_at);
        $this->assertSame(7000000, $this->snapCalls[0]['transaction_details']['gross_amount'], 'Snap menerima nominal penuh, tanpa penolakan');
        $this->assertSame(7000000, array_sum(array_column($this->snapCalls[0]['item_details'], 'price')));
    }

    public function test_pembayaran_lewat_applyGatewayStatus_di_atas_batas_tidak_pernah_melempar_galat_atau_menandai_transaksi(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse(['price' => 12345678]));

        $outcome = app(CheckoutService::class)->applyGatewayStatus($trx, ['order_id' => $trx->code, 'transaction_status' => 'settlement', 'gross_amount' => '12345678.00', 'payment_type' => 'bank_transfer']);

        $this->assertSame('paid', $outcome);
        $this->assertNull($trx->fresh()->needs_review_at);
        $this->assertSame(FmsOutbox::REASON_OVER_LIMIT, $this->saleRows($trx)->first()->alasan_kode);
    }
}
