<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E16), audit #33:
 *  - E16-1: transaksi Rp 0 tidak boleh dilunasi dari layar menunggu bayar;
 *  - E16-2: Midtrans lambat/putus tidak menjadi error 500, tidak dipanggil berulang, dan memakai timeout pendek;
 *  - saran: tautan kode lama, polling melaporkan "berakhir", prefix throttle, batas waktu tanpa expiry_time, cache hanya
 *    respons yang memuat transaction_status.
 */
class WaitingPaymentAuditFixesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private ?Course $sharedCourse = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sharedCourse = null;
        Notification::fake();
        Cache::flush();
        config(['services.midtrans.server_key' => 'SB-Mid-server-uji', 'services.midtrans.is_production' => false, 'program_pages.admin_whatsapp' => '', 'checkout.va_email_instruction' => false]);
    }

    private function course(): Course
    {
        $course = $this->makeCourse(null, ['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-1', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    private function trx(array $attributes = []): Transaction
    {
        $buyer = $this->makeUser('student');
        $course = $this->sharedCourse ??= $this->course();

        return Transaction::create(array_merge([
            'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok', 'elearning_ack_at' => now(),
        ], $attributes));
    }

    private function free(array $attributes = []): Transaction
    {
        return $this->trx(array_merge(['original_amount' => 299000, 'amount' => 0, 'discount_amount' => 299000, 'elearning_ack_required' => true, 'elearning_ack_at' => null], $attributes));
    }

    private function fake(mixed $response): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.sandbox.midtrans.com/v2/*' => $response]);
    }

    private function bca(array $extra = []): array
    {
        return array_merge([
            'transaction_status' => 'pending', 'fraud_status' => 'accept', 'payment_type' => 'bank_transfer', 'gross_amount' => '299000.00',
            'va_numbers' => [['bank' => 'bca', 'va_number' => '81234567890123']], 'expiry_time' => '2026-12-18 10:00:00',
        ], $extra);
    }

    private function open(Transaction $trx, ?string $code = null)
    {
        return $this->actingAs($trx->user)->get(route('checkout.waiting', $code ?? $trx->code));
    }

    private function pollStatus(Transaction $trx, string $query = '', ?string $code = null)
    {
        return $this->actingAs($trx->user)->getJson(route('checkout.waiting.status', $code ?? $trx->code).$query);
    }

    // ------------------------------------------------------------ E16-1: Rp 0 tidak dilunasi dari layar menunggu bayar

    public function test_transaksi_rp_0_tanpa_persetujuan_diarahkan_ke_pembayaran_dan_tidak_dilunasi(): void
    {
        $this->partialMock(CheckoutService::class, fn ($mock) => $mock->shouldNotReceive('handlePaymentSuccess')->shouldNotReceive('requestMidtransStatus'));
        $this->fake(Http::response($this->bca()));
        $trx = $this->free();

        $this->open($trx)->assertRedirect(route('payment.show', $trx->code));
        $this->pollStatus($trx)->assertOk()->assertJson(['state' => 'payment', 'redirect' => route('payment.show', $trx->code)]);
        $this->pollStatus($trx, '?check=1')->assertOk()->assertJson(['state' => 'payment', 'redirect' => route('payment.show', $trx->code)]);

        $fresh = $trx->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertNull($fresh->elearning_ack_at);
        $this->assertSame(0, Enrollment::count());
        Http::assertNothingSent();
    }

    public function test_transaksi_rp_0_dengan_persetujuan_pun_hanya_dilunasi_lewat_layar_pembayaran(): void
    {
        $this->partialMock(CheckoutService::class, fn ($mock) => $mock->shouldNotReceive('handlePaymentSuccess'));
        $trx = $this->free(['elearning_ack_at' => now()]);

        $this->open($trx)->assertRedirect(route('payment.show', $trx->code));
        $this->pollStatus($trx, '?check=1')->assertJson(['state' => 'payment']);

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertSame(0, Enrollment::count());
    }

    public function test_rp_0_sudah_lunas_tetap_ke_halaman_sukses_dan_rp_0_kedaluwarsa_menampilkan_berakhir(): void
    {
        $paid = $this->free(['status' => 'paid', 'elearning_ack_at' => now()]);
        $expired = $this->free(['status' => 'expired']);

        $this->open($paid)->assertRedirect(route('checkout.success', $paid->code));
        $this->assertStringContainsString('data-ended', $this->open($expired)->assertOk()->getContent());
    }

    // ------------------------------------------------------------ E16-2: Midtrans gangguan bukan error 500

    public function test_galat_koneksi_ke_midtrans_menampilkan_halaman_ramah_dan_dicatat_tanpa_pesan_galat(): void
    {
        Log::spy();
        $this->fake(fn () => throw new ConnectionException('cURL error 28: timed out https://api.sandbox.midtrans.com rahasia-url'));
        $trx = $this->trx();

        $html = $this->open($trx)->assertOk()->getContent();

        $this->assertStringContainsString('data-no-charge', $html);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'midtrans.status_unreachable'
            && ($context['exception'] ?? null) === ConnectionException::class && ! str_contains(json_encode($context), 'rahasia-url'));
    }

    public function test_polling_dan_tombol_cek_status_tetap_200_saat_midtrans_putus(): void
    {
        $this->fake(fn () => throw new ConnectionException('timeout'));
        $trx = $this->trx();

        $this->pollStatus($trx)->assertOk()->assertJson(['state' => 'waiting']);
        // Tombol memakai jalur pelunasan lama: galatnya ditangkap di sana, tampilan tetap 200 (tanpa error 500).
        Cache::flush();
        $this->pollStatus($trx, '?check=1')->assertOk()->assertJson(['state' => 'waiting']);
        $this->assertSame('pending', $trx->fresh()->status);
    }

    public function test_gangguan_disimpan_sebentar_sehingga_banyak_tab_tidak_memanggil_midtrans_berulang(): void
    {
        $calls = 0;
        $this->fake(function () use (&$calls) {
            $calls++;

            throw new ConnectionException('timeout');
        });
        $trx = $this->trx();

        foreach (range(1, 4) as $i) {
            $this->open($trx)->assertOk();
            $this->pollStatus($trx)->assertOk();
        }

        $this->assertSame(1, $calls);   // 8 permintaan pembeli, 1 panggilan ke Midtrans
        $this->assertTrue(Cache::has('midtrans-status:'.$trx->code.':down'));
    }

    public function test_setelah_gangguan_reda_data_va_tampil_lagi(): void
    {
        $this->fake(fn () => throw new ConnectionException('timeout'));
        $trx = $this->trx();
        $this->open($trx)->assertOk();

        Cache::forget('midtrans-status:'.$trx->code.':down');   // jendela gangguan berlalu
        $this->fake(Http::response($this->bca()));

        $this->assertStringContainsString('81234567890123', $this->open($trx)->getContent());
    }

    public function test_respons_5xx_dan_429_dianggap_gangguan_dan_404_dianggap_belum_ada(): void
    {
        foreach ([[503, ':down'], [429, ':down'], [404, ':miss']] as [$http, $suffix]) {
            Cache::flush();
            $trx = $this->trx();
            $this->fake(Http::response(['status_message' => 'x'], $http));

            $this->open($trx)->assertOk()->assertSee('data-no-charge', false);
            $this->assertTrue(Cache::has('midtrans-status:'.$trx->code.$suffix), "HTTP {$http}");
            $this->assertFalse(Cache::has('midtrans-status:'.$trx->code), "HTTP {$http}");
            $this->open($trx)->assertOk();
            Http::assertSentCount(1);
        }
    }

    public function test_respons_tanpa_transaction_status_tidak_disimpan_sebagai_data_va(): void
    {
        // Midtrans kadang membalas HTTP 200 dengan status_code 404 di dalam body.
        $this->fake(Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 200));
        $trx = $this->trx();

        $this->open($trx)->assertOk()->assertSee('data-no-charge', false);

        $this->assertFalse(Cache::has('midtrans-status:'.$trx->code));
        $this->assertTrue(Cache::has('midtrans-status:'.$trx->code.':miss'));
    }

    public function test_cache_pembungkus_memakai_timeout_pendek_dan_jalur_pelunasan_tidak_berubah(): void
    {
        $trx = $this->trx();
        $body = new HttpResponse(new \GuzzleHttp\Psr7\Response(200, [], json_encode($this->bca())));

        // Pembungkus bertembolok: timeout 8 detik.
        $this->partialMock(CheckoutService::class, fn ($mock) => $mock->shouldReceive('requestMidtransStatus')->once()->with($trx->code, 8)->andReturn($body));
        $this->assertSame(8, CheckoutService::WAITING_STATUS_TIMEOUT);
        $this->assertSame('pending', app(CheckoutService::class)->fetchMidtransStatusCached($trx->code)['transaction_status']);

        // Jalur D3 (fetchMidtransStatus): tanpa argumen timeout, perilaku lama.
        $this->partialMock(CheckoutService::class, fn ($mock) => $mock->shouldReceive('requestMidtransStatus')->once()->with($trx->code)->andReturn($body));
        $this->assertSame('pending', app(CheckoutService::class)->fetchMidtransStatus($trx->code)['transaction_status']);
    }

    // ------------------------------------------------------------ Saran: tautan kode lama

    public function test_tautan_kode_lama_diarahkan_ke_pembayaran_dengan_penjelasan_tanpa_memeriksa_kode_lama(): void
    {
        $this->fake(Http::response($this->bca()));
        $trx = $this->trx();
        TransactionCode::create(['transaction_id' => $trx->id, 'code' => 'TRX-KODE-LAMA', 'amount' => 299000, 'discount_amount' => 0]);

        $this->open($trx, 'TRX-KODE-LAMA')->assertRedirect(route('payment.show', $trx->code))->assertSessionHas('error');
        $this->pollStatus($trx, '?check=1', 'TRX-KODE-LAMA')->assertOk()->assertJson(['state' => 'replaced', 'redirect' => route('payment.show', $trx->code)])
            ->assertJsonStructure(['message']);

        Http::assertNothingSent();
        $this->assertSame('pending', $trx->fresh()->status);

        // Kode aktif tetap normal.
        $this->open($trx)->assertOk()->assertSee('81234567890123', false);
    }

    // ------------------------------------------------------------ Saran: polling melaporkan "berakhir"

    public function test_polling_melaporkan_berakhir_bila_hanya_midtrans_yang_tahu_va_kedaluwarsa(): void
    {
        $this->fake(Http::response($this->bca(['transaction_status' => 'expire'])));
        $trx = $this->trx();

        $this->pollStatus($trx)->assertOk()->assertJson(['state' => 'ended']);
        $this->assertSame('pending', $trx->fresh()->status);        // status uang tidak diubah dari sini (webhook/D3 yang memutuskan)

        $this->assertStringContainsString('data-ended', $this->open($trx)->getContent());
    }

    // ------------------------------------------------------------ Saran: throttle dengan prefix sendiri

    public function test_rute_status_memakai_penghitung_batas_laju_tersendiri(): void
    {
        $middleware = Route::getRoutes()->getByName('checkout.waiting.status')->gatherMiddleware();

        $this->assertContains('throttle:60,1,waiting-status', $middleware);
        $this->assertNotContains('throttle:60,1', $middleware);
    }

    // ------------------------------------------------------------ Saran: batas waktu tanpa expiry_time

    public function test_tanpa_expiry_time_tidak_ada_tanggal_atau_hitung_mundur_yang_menyesatkan(): void
    {
        $this->fake(Http::response($this->bca(['expiry_time' => null])));
        $trx = $this->trx();

        $html = $this->open($trx)->assertOk()->getContent();

        $this->assertStringContainsString('data-estimate', $html);
        $this->assertStringContainsString('Cek batas waktu pastinya di aplikasi bank Anda', $html);
        $this->assertStringNotContainsString('Bayar sebelum', $html);
        $this->assertStringNotContainsString('data-countdown>', $html);     // elemen hitung mundur tidak ada (selektor di skrip tetap)
    }

    public function test_dengan_expiry_time_tanggal_dan_hitung_mundur_tampil(): void
    {
        $this->fake(Http::response($this->bca()));
        $trx = $this->trx();

        $html = $this->open($trx)->assertOk()->getContent();

        $this->assertStringContainsString('Bayar sebelum <strong>18 Des 2026, 10:00 WIB</strong>', $html);
        $this->assertStringContainsString('data-countdown>', $html);
        $this->assertStringNotContainsString('data-estimate', $html);
    }
}
