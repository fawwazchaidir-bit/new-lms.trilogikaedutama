<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Support\VirtualAccountInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E16): layar 4 "Menunggu pembayaran" untuk Virtual Account. Data dari API status Midtrans (di-fake di sini; cache
 * ±60 detik), hanya pemilik/admin, tanpa "ganti metode", tanpa WhatsApp, pelunasan lewat jalur yang sudah ada.
 */
class WaitingPaymentTest extends TestCase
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
        config(['services.midtrans.server_key' => 'SB-Mid-server-uji', 'services.midtrans.is_production' => false, 'program_pages.admin_whatsapp' => '6281234567890', 'checkout.va_email_instruction' => false]);
    }

    private function course(): Course
    {
        $course = $this->makeCourse(null, ['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-1', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    private function trx(array $attributes = [], $buyer = null, ?Course $course = null): Transaction
    {
        $buyer ??= $this->makeUser('student');
        $course ??= $this->sharedCourse ??= $this->course();

        return Transaction::create(array_merge([
            'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok', 'elearning_ack_at' => now(),
        ], $attributes));
    }

    private function fakeStatus(array|\Closure|null $body, int $status = 200): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.sandbox.midtrans.com/v2/*' => $body === null ? Http::response(['status_message' => 'not found'], 404) : Http::response($body, $status)]);
    }

    private function bca(array $extra = []): array
    {
        return array_merge([
            'transaction_status' => 'pending', 'fraud_status' => 'accept', 'payment_type' => 'bank_transfer', 'gross_amount' => '299000.00',
            'va_numbers' => [['bank' => 'bca', 'va_number' => '81234567890123']], 'expiry_time' => '2026-12-18 10:00:00',
        ], $extra);
    }

    private function open(Transaction $trx): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($trx->user)->get(route('checkout.waiting', $trx->code));
    }

    // ------------------------------------------------------------ Otorisasi

    public function test_hanya_pemilik_atau_admin_yang_boleh_membuka_halaman_dan_status(): void
    {
        $this->fakeStatus($this->bca());
        $trx = $this->trx();
        $other = $this->makeUser('student');
        $admin = $this->makeUser('admin');

        $this->get(route('checkout.waiting', $trx->code))->assertRedirect(route('login'));
        $this->get(route('checkout.waiting.status', $trx->code))->assertRedirect(route('login'));

        // Orang lain: 404 (bukan 403) supaya keberadaan transaksi tidak bocor.
        $this->actingAs($other)->get(route('checkout.waiting', $trx->code))->assertNotFound();
        $this->actingAs($other)->get(route('checkout.waiting.status', $trx->code))->assertNotFound();
        Http::assertNothingSent();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->get(route('checkout.waiting', $trx->code))->assertOk();
        $this->app['auth']->forgetGuards();
        $this->open($trx)->assertOk();
    }

    // ------------------------------------------------------------ Tampilan VA

    public function test_bca_menampilkan_bank_nomor_jumlah_tepat_batas_waktu_dan_instruksi(): void
    {
        $this->fakeStatus($this->bca());
        $trx = $this->trx();

        $html = $this->open($trx)->assertOk()->getContent();

        $this->assertStringContainsString('data-waiting-page', $html);
        $this->assertStringContainsString('Selesaikan pembayaran Anda', $html);
        $this->assertStringContainsString('Virtual Account BCA', $html);
        $this->assertStringContainsString('81234567890123', $html);
        $this->assertStringContainsString('data-copy="81234567890123"', $html);
        $this->assertStringContainsString('Rp299.000', $html);
        $this->assertStringContainsString('data-copy="299000"', $html);                  // salin jumlah: angka murni
        $this->assertStringContainsString('Bayar sebelum <strong>18 Des 2026, 10:00 WIB</strong>', $html);
        $this->assertStringContainsString('data-expires="2026-12-18T03:00:00+00:00"', $html);   // WIB -> UTC untuk hitung mundur
        $this->assertStringContainsString('data-countdown', $html);
        $this->assertStringContainsString('Cara membayar lewat BCA', $html);
        $this->assertStringContainsString('masukkan nomor 81234567890123', $html);       // placeholder instruksi terisi
        $this->assertStringContainsString('Pastikan jumlah yang tampil sama dengan Rp299.000', $html);
        $this->assertStringContainsString('Saya Sudah Bayar — Cek Status', $html);
        $this->assertSame(2, substr_count($html, 'data-copy="'));                        // nomor VA dan jumlah
    }

    public function test_jumlah_dari_midtrans_dipakai_bukan_tebakan_dan_batas_cadangan_24_jam(): void
    {
        $this->fakeStatus($this->bca(['gross_amount' => '269100.00', 'expiry_time' => null]));
        $trx = $this->trx(['amount' => 269100, 'discount_amount' => 29900]);

        $html = $this->open($trx)->getContent();

        $this->assertStringContainsString('Rp269.100', $html);
        $this->assertStringContainsString('data-copy="269100"', $html);
        $this->assertStringContainsString('data-expires="'.$trx->created_at->copy()->addHours(24)->toIso8601String().'"', $html);
    }

    public function test_permata_memakai_permata_va_number(): void
    {
        $this->fakeStatus($this->bca(['va_numbers' => null, 'permata_va_number' => '8778123456789012']));

        $html = $this->open($this->trx())->getContent();

        $this->assertStringContainsString('Virtual Account Permata', $html);
        $this->assertStringContainsString('8778123456789012', $html);
        $this->assertStringContainsString('Cara membayar lewat Permata', $html);
    }

    public function test_mandiri_menampilkan_kode_perusahaan_dan_kode_pembayaran(): void
    {
        $this->fakeStatus($this->bca(['payment_type' => 'echannel', 'va_numbers' => null, 'bill_key' => '990000123456', 'biller_code' => '70012']));

        $html = $this->open($this->trx())->getContent();

        $this->assertStringContainsString('data-biller', $html);
        $this->assertStringContainsString('70012', $html);
        $this->assertStringContainsString('data-bill-key', $html);
        $this->assertStringContainsString('990000123456', $html);
        $this->assertStringNotContainsString('data-va-number', $html);
        $this->assertStringContainsString('Cara membayar lewat Mandiri', $html);
        $this->assertStringContainsString('Bayar lewat Mandiri Bill Payment', $html);
        $this->assertStringContainsString('kode perusahaan 70012', $html);
        $this->assertSame(3, substr_count($html, 'data-copy="'));               // kode perusahaan, kode pembayaran, jumlah
    }

    public function test_bank_tak_dikenal_memakai_instruksi_umum_dan_kode_bank_aman(): void
    {
        $this->fakeStatus($this->bca(['va_numbers' => [['bank' => '<script>x</script>', 'va_number' => '81234567890123']]]));

        $html = $this->open($this->trx())->getContent();

        $this->assertStringNotContainsString('<script>x', $html);
        $this->assertStringContainsString('SCRIPTXSCRIPT', $html);                 // hanya huruf/angka, huruf besar
        $this->assertStringContainsString('menu pembayaran Virtual Account', $html); // instruksi default
    }

    public function test_nomor_va_hanya_angka_dan_tanpa_nomor_dianggap_bukan_va(): void
    {
        $this->fakeStatus($this->bca(['va_numbers' => [['bank' => 'bca', 'va_number' => '8123 4567-8901 23abc']]]));
        $this->assertStringContainsString('data-copy="81234567890123"', $this->open($this->trx())->getContent());

        Cache::flush();
        $this->fakeStatus($this->bca(['va_numbers' => [['bank' => 'bca', 'va_number' => 'abc']]]));
        $trx = $this->trx();
        $this->open($trx)->assertRedirect(route('payment.show', $trx->code));
    }

    public function test_tanpa_ganti_metode_tanpa_whatsapp_dan_kalimat_email_hanya_bila_flag_menyala(): void
    {
        $this->fakeStatus($this->bca());
        $trx = $this->trx();

        $html = $this->open($trx)->getContent();
        foreach (['Ganti metode', 'ganti metode', 'WhatsApp', 'whatsapp', 'wa.me'] as $banned) {
            $this->assertStringNotContainsString($banned, $html, $banned);
        }
        $this->assertStringNotContainsString('dikirim ke email Anda', $html);   // E10 belum ada: klaim tidak boleh tampil

        config(['checkout.va_email_instruction' => true]);
        $this->assertStringContainsString('Instruksi ini juga dikirim ke email Anda.', $this->open($trx)->getContent());
    }

    public function test_pesanan_bundle_tampil_tanpa_course(): void
    {
        $course = $this->course();
        $bundle = Bundle::create(['title' => 'Paket Hemat', 'slug' => 'paket-hemat', 'price' => 400000, 'is_active' => true]);
        $bundle->courses()->attach($course->id);
        $buyer = $this->makeUser('student');
        $trx = Transaction::create(['user_id' => $buyer->id, 'bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL'), 'original_amount' => 400000, 'amount' => 400000, 'discount_amount' => 0, 'status' => 'pending']);
        $this->fakeStatus($this->bca(['gross_amount' => '400000.00']));

        $html = $this->open($trx)->assertOk()->getContent();

        $this->assertStringContainsString('Paket Hemat', $html);
        $this->assertStringContainsString('Bundle E-Learning Mandiri', $html);
        $this->assertStringContainsString('Rp400.000', $html);
    }

    // ------------------------------------------------------------ Cache dan keadaan

    public function test_status_midtrans_di_cache_dan_tidak_membanjiri_api(): void
    {
        $this->fakeStatus($this->bca());
        $trx = $this->trx();

        for ($i = 0; $i < 4; $i++) {
            $this->open($trx)->assertOk();
            $this->actingAs($trx->user)->get(route('checkout.waiting.status', $trx->code))->assertOk(); // polling memakai cache yang sama
        }

        Http::assertSentCount(1);
    }

    public function test_belum_ada_tagihan_menampilkan_pesan_dan_jawaban_gagal_di_cache_singkat(): void
    {
        $this->fakeStatus(null);
        $trx = $this->trx();

        $html = $this->open($trx)->assertOk()->getContent();

        $this->assertStringContainsString('Tagihan belum terbentuk', $html);
        $this->assertStringContainsString('data-back-to-payment', $html);
        $this->assertStringContainsString(route('payment.show', $trx->code), $html);
        $this->assertStringNotContainsString('data-va-details', $html);

        $this->open($trx)->assertOk();
        Http::assertSentCount(1); // 404 juga tidak diulang-ulang dalam jendela singkat
    }

    public function test_metode_non_va_dialihkan_ke_layar_pembayaran(): void
    {
        foreach (['qris', 'credit_card', 'gopay'] as $type) {
            Cache::flush();
            $this->fakeStatus(['transaction_status' => 'pending', 'payment_type' => $type, 'gross_amount' => '299000.00']);
            $trx = $this->trx();

            $this->open($trx)->assertRedirect(route('payment.show', $trx->code));
        }
    }

    public function test_lunas_menurut_midtrans_diterapkan_lewat_jalur_yang_ada_dan_diarahkan_ke_layar_sukses(): void
    {
        $this->fakeStatus($this->bca(['transaction_status' => 'settlement', 'order_id' => 'x']));
        $trx = $this->trx();
        $this->fakeStatus($this->bca(['transaction_status' => 'settlement', 'order_id' => $trx->code]));

        $this->open($trx)->assertRedirect(route('checkout.success', $trx->code));

        $fresh = $trx->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame('bank_transfer', $fresh->payment_type);
        $this->assertTrue(Enrollment::where('user_id', $trx->user_id)->where('course_id', $trx->course_id)->exists());
    }

    public function test_sudah_lunas_langsung_ke_layar_sukses_dan_ditinjau_ke_layar_pembayaran(): void
    {
        $paid = $this->trx(['status' => 'paid']);
        $review = $this->trx(['needs_review_at' => now(), 'code' => Transaction::generateCode('TRX')], $paid->user, $paid->course);

        $this->open($paid)->assertRedirect(route('checkout.success', $paid->code));
        $this->open($review)->assertRedirect(route('payment.show', $review->code));
        Http::assertNothingSent();
    }

    public function test_kedaluwarsa_menurut_midtrans_menampilkan_pesan_tanpa_mengubah_status_dan_tanpa_ganti_metode(): void
    {
        $this->fakeStatus($this->bca(['transaction_status' => 'expire']));
        $trx = $this->trx();

        $html = $this->open($trx)->assertOk()->getContent();

        $this->assertStringContainsString('Waktu pembayaran habis', $html);
        $this->assertStringContainsString('data-back-to-program', $html);
        $this->assertStringContainsString(route('courses.show', 'professional-trainer'), $html);
        $this->assertStringNotContainsString('Ganti metode', $html);
        $this->assertStringNotContainsString('data-va-details', $html);
        $this->assertSame('pending', $trx->fresh()->status); // halaman tidak mengubah status sendiri
    }

    public function test_status_database_kedaluwarsa_dibatalkan_gagal_tanpa_memanggil_midtrans(): void
    {
        $this->fakeStatus($this->bca());

        foreach (['expired', 'cancelled', 'failed'] as $status) {
            $trx = $this->trx(['status' => $status, 'code' => Transaction::generateCode('TRX')]);
            $this->assertStringContainsString('Waktu pembayaran habis', $this->open($trx)->assertOk()->getContent());
        }

        Http::assertNothingSent();
    }

    // ------------------------------------------------------------ Endpoint status (polling dan tombol)

    public function test_polling_mengembalikan_status_ringan_tanpa_data_pembayaran(): void
    {
        $this->fakeStatus($this->bca());
        $trx = $this->trx();

        $response = $this->actingAs($trx->user)->get(route('checkout.waiting.status', $trx->code))->assertOk();

        $this->assertSame(['state' => 'waiting'], $response->json());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('81234567890123', $response->getContent());
    }

    public function test_polling_menerapkan_pelunasan_dan_memberi_alamat_layar_sukses(): void
    {
        $this->fakeStatus($this->bca());
        $trx = $this->trx();
        $this->fakeStatus($this->bca(['transaction_status' => 'settlement', 'order_id' => $trx->code]));

        $response = $this->actingAs($trx->user)->get(route('checkout.waiting.status', $trx->code))->assertOk();

        $this->assertSame('paid', $response->json('state'));
        $this->assertSame(route('checkout.success', $trx->code), $response->json('redirect'));
        $this->assertSame('paid', $trx->fresh()->status);
    }

    public function test_tombol_cek_status_memakai_jalur_pelunasan_langsung_dan_dibatasi(): void
    {
        $this->fakeStatus($this->bca(['order_id' => 'x']));
        $trx = $this->trx();
        $this->fakeStatus($this->bca(['order_id' => $trx->code])); // masih pending
        $url = route('checkout.waiting.status', $trx->code).'?check=1';

        $first = $this->actingAs($trx->user)->get($url)->assertOk();
        $this->assertSame('waiting', $first->json('state'));
        $this->assertSame('pending', $trx->fresh()->status);

        // Klik berikutnya dalam jendela singkat: tidak menembak Midtrans lagi dan diberi tahu.
        $second = $this->actingAs($trx->user)->get($url)->assertOk();
        $this->assertStringContainsString('Baru saja dicek', $second->json('message'));
        Http::assertSentCount(1);

        // Setelah jendela lewat dan Midtrans menyatakan lunas: dilunasi.
        Cache::forget('waiting-check:'.$trx->code);
        $this->fakeStatus($this->bca(['transaction_status' => 'settlement', 'order_id' => $trx->code]));
        $third = $this->actingAs($trx->user)->get($url)->assertOk();
        $this->assertSame('paid', $third->json('state'));
        $this->assertSame('paid', $trx->fresh()->status);
    }

    public function test_status_kedaluwarsa_dan_ditinjau_di_endpoint(): void
    {
        $this->fakeStatus($this->bca());
        $expired = $this->trx(['status' => 'expired']);
        $review = $this->trx(['needs_review_at' => now(), 'code' => Transaction::generateCode('TRX')], $expired->user, $expired->course);

        $this->assertSame('ended', $this->actingAs($expired->user)->get(route('checkout.waiting.status', $expired->code))->json('state'));
        $r = $this->actingAs($expired->user)->get(route('checkout.waiting.status', $review->code));
        $this->assertSame('review', $r->json('state'));
        $this->assertSame(route('payment.show', $review->code), $r->json('redirect'));
    }

    public function test_check_tidak_melunasi_transaksi_ditinjau_atau_yang_sudah_lunas_dipanggil_ulang(): void
    {
        $this->fakeStatus($this->bca(['transaction_status' => 'settlement']));
        $review = $this->trx(['needs_review_at' => now()]);

        $this->actingAs($review->user)->get(route('checkout.waiting.status', $review->code).'?check=1')->assertOk();
        $this->assertSame('pending', $review->fresh()->status);            // D3: tinjauan = keputusan admin
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------ Layar pembayaran: Snap pending -> layar 4

    public function test_snap_pending_bank_transfer_dan_echannel_diarahkan_ke_layar_menunggu(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx(['snap_token' => 'tok-ada'], $buyer);

        $html = $this->actingAs($buyer)->get(route('payment.show', $trx->code))->assertOk()->getContent();

        $this->assertStringContainsString('onPending: function (result)', $html);
        $this->assertStringContainsString("type === 'bank_transfer' || type === 'echannel'", $html);
        $this->assertStringContainsString(route('checkout.waiting', $trx->code), $html);
        // Metode pending lain tetap berperilaku lama; jalur sukses tidak berubah.
        $this->assertStringContainsString("alert('Pembayaran dalam proses.", $html);
        $this->assertStringContainsString('onSuccess: function () { window.location.href = "'.route('checkout.success', $trx->code).'"', $html);
    }

    // ------------------------------------------------------------ Pembaca data VA

    public function test_state_gateway_dipetakan_tanpa_menebak_status_tak_dikenal(): void
    {
        $this->assertSame('paid', VirtualAccountInfo::gatewayState(['transaction_status' => 'settlement']));
        $this->assertSame('paid', VirtualAccountInfo::gatewayState(['transaction_status' => 'capture', 'fraud_status' => 'accept']));
        $this->assertSame('waiting', VirtualAccountInfo::gatewayState(['transaction_status' => 'capture', 'fraud_status' => 'challenge']));
        $this->assertSame('waiting', VirtualAccountInfo::gatewayState(['transaction_status' => 'pending']));
        foreach (['expire', 'cancel', 'deny', 'failure'] as $ended) {
            $this->assertSame('ended', VirtualAccountInfo::gatewayState(['transaction_status' => $ended]), $ended);
        }
        $this->assertSame('other', VirtualAccountInfo::gatewayState(['transaction_status' => 'refund']));
        $this->assertSame('other', VirtualAccountInfo::gatewayState([]));
    }

    public function test_pembaca_data_va_bentuk_dan_kegagalan(): void
    {
        $va = VirtualAccountInfo::fromGateway($this->bca());
        $this->assertSame('bca', $va['bank']);
        $this->assertSame('BCA', $va['label']);
        $this->assertSame('81234567890123', $va['va_number']);
        $this->assertSame(299000, $va['amount']);
        $this->assertSame('2026-12-18 03:00:00', $va['expires_at']->format('Y-m-d H:i:s')); // WIB -> UTC

        $this->assertNull(VirtualAccountInfo::fromGateway(['payment_type' => 'qris']));
        $this->assertNull(VirtualAccountInfo::fromGateway(['payment_type' => 'bank_transfer']));
        $this->assertNull(VirtualAccountInfo::fromGateway(['payment_type' => 'echannel', 'bill_key' => '123']));
        $this->assertNull(VirtualAccountInfo::fromGateway($this->bca(['va_numbers' => []])));
        $this->assertNull(VirtualAccountInfo::fromGateway($this->bca(['expiry_time' => null]))['expires_at']);
        $this->assertNull(VirtualAccountInfo::fromGateway($this->bca(['expiry_time' => 'bukan tanggal']))['expires_at']);
    }
}
