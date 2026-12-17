<?php

namespace Tests\Feature;

use App\Livewire\Payment\Show as PaymentShow;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PromoCode;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\FinanceInvoiceRequestNotification;
use App\Notifications\PaymentInvoiceNotification;
use App\Services\CheckoutService;
use App\Services\FinanceInvoiceMailer;
use App\Services\ReceiptPdfGenerator;
use App\Support\CompanyBilling;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E7): Bukti Pembayaran (bukan invoice), data perusahaan di transaksi, email permintaan invoice ke finance (antrean,
 * sekali per transaksi), unduhan PDF, layar sukses, dan ekspor CSV admin.
 */
class PaymentReceiptAndCompanyBillingTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const FINANCE = 'finance@trilogika.test';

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
        config(['checkout.finance_email' => self::FINANCE, 'program_pages.admin_whatsapp' => '']);
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    private function company(array $overrides = []): array
    {
        return array_merge([
            'invoice_requested' => '1',
            'company_name' => 'PT Maju Bersama',
            'company_npwp' => '01.234.567.8-901.234',
            'company_address' => 'Jl. Merdeka No. 10, Jakarta Pusat',
            'billing_email' => 'Keuangan@Maju.test',
        ], $overrides);
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rina Kusuma', 'email' => 'rina@example.test', 'phone' => '812 3456 7890', 'elearning_ack' => '1', 'website' => '',
            '_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp),
        ], $overrides);
    }

    private function trx(User $buyer, Course $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok',
            'elearning_ack_at' => now(),
        ], $attributes));
    }

    private function paidTrx(User $buyer, Course $course, array $attributes = []): Transaction
    {
        return $this->trx($buyer, $course, array_merge(['status' => 'paid', 'payment_type' => 'qris'], $attributes));
    }

    private function gateway(Transaction $trx): array
    {
        return ['transaction_status' => 'settlement', 'fraud_status' => 'accept', 'order_id' => $trx->code, 'gross_amount' => (int) $trx->amount.'.00', 'payment_type' => 'qris'];
    }

    // ------------------------------------------------------------ 1. Istilah: Bukti Pembayaran, bukan Invoice

    public function test_email_dan_notifikasi_memakai_istilah_bukti_pembayaran(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->paidTrx($buyer, $this->course());
        $notification = new PaymentInvoiceNotification($trx);

        $mail = $notification->toMail($buyer);
        $html = (string) $mail->render();

        $this->assertSame('✅ Bukti Pembayaran - '.$trx->code, $mail->subject);
        $this->assertStringContainsString('<title>Bukti Pembayaran '.$trx->code.'</title>', $html);
        $this->assertStringContainsString('Bukti Pembayaran</p>', $html);
        $this->assertStringContainsString('bukti pembayaran transaksi Anda', $html);
        $this->assertStringNotContainsString('Invoice</p>', $html);              // label dokumen bukan lagi "Invoice"
        $this->assertStringNotContainsString('detail invoice', $html);
        $this->assertStringContainsString('diterbitkan oleh tim finance, bukan oleh LMS', $html);
        $this->assertStringStartsWith('Bukti pembayaran '.$trx->code, $notification->toArray($buyer)['message']);
        $this->assertSame('payment_invoice', $notification->toArray($buyer)['type']); // tipe data tidak berubah
    }

    // ------------------------------------------------------------ 2. Validasi dan normalisasi data perusahaan

    public function test_npwp_15_atau_16_digit_dengan_pemisah_dinormalkan(): void
    {
        $this->assertSame('012345678901234', CompanyBilling::normalizeNpwp('01.234.567.8-901.234'));
        $this->assertSame('012345678901234', CompanyBilling::normalizeNpwp(' 01 234 567 8 901 234 '));
        $this->assertSame('1234567890123456', CompanyBilling::normalizeNpwp('1234567890123456'));
        $this->assertSame('1234567890123456', CompanyBilling::normalizeNpwp('1234-5678-9012-3456'));

        foreach (['12345678901234', '12345678901234567', 'abcdefghijklmno', '', null, '01.234.567.8-901.23A'] as $bad) {
            $this->assertNull(CompanyBilling::normalizeNpwp($bad), (string) $bad);
        }
    }

    public function test_format_npwp_dan_teks_bersih(): void
    {
        $this->assertSame('01.234.567.8-901.234', CompanyBilling::formatNpwp('012345678901234'));
        $this->assertSame('1234 5678 9012 3456', CompanyBilling::formatNpwp('1234567890123456'));
        $this->assertSame('PT Maju Bersama', CompanyBilling::cleanText("  PT\x00 Maju \n\t Bersama  "));
    }

    public function test_atribut_dikosongkan_bila_tidak_diminta_dan_email_penagihan_opsional(): void
    {
        $off = CompanyBilling::attributes(false, $this->company());
        $this->assertFalse($off['invoice_requested']);
        $this->assertNull($off['company_name']);
        $this->assertNull($off['company_npwp']);

        $on = CompanyBilling::attributes(true, $this->company(['billing_email' => '']));
        $this->assertTrue($on['invoice_requested']);
        $this->assertSame('012345678901234', $on['company_npwp']);
        $this->assertNull($on['billing_email']);
        $this->assertSame('keuangan@maju.test', CompanyBilling::attributes(true, $this->company())['billing_email']);
    }

    // ------------------------------------------------------------ 3. Layar 1 (tamu)

    public function test_layar_1_menampilkan_bagian_lipat_untuk_kursus_berbayar_bukan_gratis(): void
    {
        $paid = $this->course();
        $free = $this->course(['slug' => 'kelas-gratis', 'title' => 'Kelas Gratis', 'price' => 0]);

        $html = $this->get('/checkout/'.$paid->slug)->assertOk()->getContent();
        foreach (['data-company-fold', 'Dibayar oleh perusahaan / butuh invoice resmi?', 'name="company_name"', 'name="company_npwp"', 'name="company_address"', 'name="billing_email"', 'name="invoice_requested"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }

        $this->assertStringNotContainsString('data-company-fold', $this->get('/checkout/'.$free->slug)->assertOk()->getContent());
    }

    public function test_tamu_meminta_invoice_data_tersimpan_di_transaksi(): void
    {
        $course = $this->course();

        $this->post('/checkout/'.$course->slug.'/tamu', $this->form($this->company()))->assertSessionHasNoErrors();

        $trx = Transaction::firstOrFail();
        $this->assertTrue($trx->invoice_requested);
        $this->assertSame('PT Maju Bersama', $trx->company_name);
        $this->assertSame('012345678901234', $trx->company_npwp);
        $this->assertSame('Jl. Merdeka No. 10, Jakarta Pusat', $trx->company_address);
        $this->assertSame('keuangan@maju.test', $trx->billing_email);
        $this->assertNull($trx->finance_emailed_at); // belum lunas
    }

    public function test_tanpa_centang_isian_perusahaan_diabaikan_dan_tidak_divalidasi(): void
    {
        $course = $this->course();

        // Kolom terisi tetapi kotak tidak dicentang (mis. sisa isian): tidak disimpan, tidak dicek.
        $this->post('/checkout/'.$course->slug.'/tamu', $this->form(['company_name' => 'PT X', 'company_npwp' => 'bukan-npwp']))->assertSessionHasNoErrors();

        $trx = Transaction::firstOrFail();
        $this->assertFalse($trx->invoice_requested);
        $this->assertNull($trx->company_name);
        $this->assertNull($trx->company_npwp);
    }

    public function test_validasi_data_perusahaan_pesan_jelas_dan_tidak_membuat_akun(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // yang diuji: validasi, bukan batas percobaan
        $course = $this->course();

        $r = $this->post('/checkout/'.$course->slug.'/tamu', $this->form(['invoice_requested' => '1']));
        $r->assertSessionHasErrors(['company_name', 'company_npwp', 'company_address']);
        $this->assertSame(0, User::where('email', 'rina@example.test')->count());
        $this->assertSame(0, Transaction::count());

        $this->post('/checkout/'.$course->slug.'/tamu', $this->form($this->company(['company_npwp' => '12345678901234'])))->assertSessionHasErrors(['company_npwp' => 'NPWP harus 15 atau 16 digit angka (boleh memakai titik dan strip).']);
        $this->post('/checkout/'.$course->slug.'/tamu', $this->form($this->company(['billing_email' => 'bukan-email'])))->assertSessionHasErrors('billing_email');
        $this->post('/checkout/'.$course->slug.'/tamu', $this->form($this->company(['company_address' => 'pendek'])))->assertSessionHasErrors('company_address');
        $this->post('/checkout/'.$course->slug.'/tamu', $this->form($this->company(['company_name' => str_repeat('x', 161)])))->assertSessionHasErrors('company_name');

        // 16 digit (dengan strip) diterima.
        $this->post('/checkout/'.$course->slug.'/tamu', $this->form($this->company(['company_npwp' => '1234-5678-9012-3456'])))->assertSessionHasNoErrors();
        $this->assertSame('1234567890123456', Transaction::firstOrFail()->company_npwp);
    }

    public function test_formulir_dibuka_dengan_isian_dan_galat_dan_nilai_di_escape(): void
    {
        $course = $this->course();
        $this->post('/checkout/'.$course->slug.'/tamu', $this->form($this->company(['company_name' => '"><script>alert(1)</script>', 'company_npwp' => '1'])));

        $html = $this->get('/checkout/'.$course->slug)->getContent();

        $this->assertStringContainsString('data-company-fold', $html);
        $this->assertMatchesRegularExpression('#<details[^>]*data-company-fold[^>]* open#', $html); // terbuka bila ada galat
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_pending_yang_dipakai_ulang_mengikuti_isian_terakhir_dan_bisa_dibatalkan(): void
    {
        $course = $this->course();
        $this->post('/checkout/'.$course->slug.'/tamu', $this->form($this->company()));
        $trx = Transaction::firstOrFail();
        $this->assertTrue($trx->invoice_requested);

        // Pembeli yang sama kembali (sesi baru, email terdaftar -> login lalu checkout) dan melepas centang.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->post('/checkout/'.$course->slug.'/tamu', $this->form($this->company(['company_name' => 'PT Baru'])));
        // Email sudah terdaftar: layar 2, tidak mengubah apa pun.
        $this->assertSame('PT Maju Bersama', $trx->fresh()->company_name);

        // Pembeli login memakai layar 3: perubahan lewat Livewire (lihat tes saveCompany).
        Livewire::actingAs($trx->user)->test(PaymentShow::class, ['transaction' => $trx])->set('invoice_requested', false)->call('saveCompany');
        $fresh = $trx->fresh();
        $this->assertFalse($fresh->invoice_requested);
        $this->assertNull($fresh->company_name);
        $this->assertNull($fresh->company_npwp);
    }

    // ------------------------------------------------------------ 4. Layar 3 (pembayaran)

    public function test_layar_3_menampilkan_bagian_lipat_terisi_dan_js_menyimpan_sebelum_snap(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->course(), ['invoice_requested' => true, 'company_name' => 'PT Maju', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Merdeka No. 10', 'billing_email' => 'k@maju.test']);

        $html = $this->actingAs($buyer)->get(route('payment.show', $trx->code))->assertOk()->getContent();

        $this->assertStringContainsString('data-company-fold', $html);
        $this->assertMatchesRegularExpression('#<details[^>]*data-company-fold[^>]* open#', $html);
        $this->assertStringContainsString('PT Maju', $html);
        $this->assertStringContainsString('01.234.567.8-901.234', $html); // NPWP tampil terformat
        // Tombol Bayar menyimpan dulu; gagal validasi = tidak lanjut ke Snap.
        $this->assertMatchesRegularExpression('/await window\.Livewire\.find\([^)]*\)\.saveCompany\(\)/', $html);
        $this->assertLessThan(strpos($html, 'if (currentToken)'), strpos($html, 'saveCompany'));
    }

    public function test_save_company_menyimpan_memvalidasi_dan_menghapus(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->course());
        $component = Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx]);

        $component->set('invoice_requested', true)->call('saveCompany')->assertHasErrors(['company_name', 'company_npwp', 'company_address']);
        $this->assertFalse($trx->fresh()->invoice_requested); // tidak tersimpan separuh

        $component->set('company_name', 'PT Maju')->set('company_npwp', '1234.5678.9012.345')->set('company_address', 'Jl. Merdeka No. 10, Jakarta')->set('billing_email', 'K@Maju.test')
            ->call('saveCompany')->assertHasNoErrors();
        $fresh = $trx->fresh();
        $this->assertTrue($fresh->invoice_requested);
        $this->assertSame('123456789012345', $fresh->company_npwp);
        $this->assertSame('k@maju.test', $fresh->billing_email);

        $component->set('invoice_requested', false)->call('saveCompany')->assertHasNoErrors();
        $this->assertNull($trx->fresh()->company_name);
    }

    public function test_save_company_tidak_menyentuh_transaksi_lunas_atau_ditinjau(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $paid = $this->paidTrx($buyer, $course);
        $review = $this->trx($buyer, $course, ['code' => Transaction::generateCode('TRX'), 'needs_review_at' => now()]);

        foreach ([$paid, $review] as $trx) {
            Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])
                ->set('invoice_requested', true)->set('company_name', 'PT Maju')->set('company_npwp', '012345678901234')->set('company_address', 'Jl. Merdeka No. 10')
                ->call('saveCompany');
            $this->assertFalse($trx->fresh()->invoice_requested);
            $this->assertNull($trx->fresh()->company_name);
        }
    }

    public function test_pengguna_lain_tidak_bisa_memuat_layar_3_transaksi_orang_lain(): void
    {
        $owner = $this->makeUser('student');
        $other = $this->makeUser('student');
        $trx = $this->trx($owner, $this->course());

        // Kebijakan mengembalikan 404 (bukan 403) supaya keberadaan transaksi orang lain tidak bocor.
        $this->actingAs($other)->get(route('payment.show', $trx->code))->assertNotFound();
        Livewire::actingAs($other)->test(PaymentShow::class, ['transaction' => $trx])->assertNotFound();
    }

    // ------------------------------------------------------------ 5. Email ke finance (antrean, sekali)

    public function test_lunas_dengan_invoice_diminta_mengirim_satu_email_ke_finance_lewat_antrean(): void
    {
        $this->assertInstanceOf(ShouldQueue::class, new FinanceInvoiceRequestNotification(new Transaction));

        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->course(), ['invoice_requested' => true, 'company_name' => 'PT Maju', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Merdeka No. 10', 'billing_email' => 'k@maju.test']);
        $service = app(CheckoutService::class);

        $service->applyGatewayStatus($trx, $this->gateway($trx));
        // Webhook ulang dan Sync admin: tetap SATU email.
        $service->applyGatewayStatus($trx->fresh(), $this->gateway($trx));
        $service->applyGatewayStatus($trx->fresh(), $this->gateway($trx));

        Notification::assertSentOnDemandTimes(FinanceInvoiceRequestNotification::class, 1);
        Notification::assertSentOnDemand(FinanceInvoiceRequestNotification::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === self::FINANCE && $channels === ['mail']);
        $this->assertNotNull($trx->fresh()->finance_emailed_at);
    }

    public function test_isi_email_finance_lengkap_dan_di_escape(): void
    {
        $buyer = User::factory()->create(['name' => 'Rina Kusuma', 'email' => 'rina@example.test']);
        $promo = PromoCode::create(['code' => 'HEMAT10', 'slug' => 'hemat10-uji', 'name' => 'Hemat', 'value' => 10, 'is_percentage' => true, 'is_active' => true, 'used_count' => 0, 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);
        $trx = $this->paidTrx($buyer, $this->course(), [
            'amount' => 269100, 'discount_amount' => 29900, 'promo_code_id' => $promo->id, 'invoice_requested' => true,
            'company_name' => '<script>alert(1)</script> PT Maju', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. <b>Merdeka</b> No. 10', 'billing_email' => null,
        ]);

        $mail = (new FinanceInvoiceRequestNotification($trx))->toMail(new \Illuminate\Notifications\AnonymousNotifiable);
        $html = (string) $mail->render();

        $this->assertStringContainsString('Permintaan invoice resmi - '.$trx->code, $mail->subject);
        foreach ([$trx->code, 'Rina Kusuma', 'rina@example.test', '01.234.567.8-901.234', 'Rp 269.100', 'Rp 299.000', 'HEMAT10', 'QRIS', 'E-Learning Mandiri: Professional Trainer'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        // Email penagihan kosong: memakai email pembeli.
        $this->assertSame(2, substr_count($html, 'rina@example.test'));
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<b>Merdeka</b>', $html);
        $this->assertStringContainsString('LMS tidak menerbitkan nomor invoice', $html);
    }

    public function test_tidak_dikirim_bila_tidak_diminta_gratis_ditinjau_atau_finance_email_kosong(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $mailer = app(FinanceInvoiceMailer::class);
        $base = ['invoice_requested' => true, 'company_name' => 'PT Maju', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Merdeka No. 10'];

        $notRequested = $this->paidTrx($buyer, $course);
        $free = $this->paidTrx($buyer, $course, $base + ['amount' => 0, 'code' => Transaction::generateCode('TRX')]);
        $review = $this->paidTrx($buyer, $course, $base + ['needs_review_at' => now(), 'code' => Transaction::generateCode('TRX')]);
        $pending = $this->trx($buyer, $course, $base + ['code' => Transaction::generateCode('TRX')]);

        foreach ([$notRequested, $free, $review, $pending] as $trx) {
            $this->assertFalse($mailer->send($trx->fresh()));
            $this->assertNull($trx->fresh()->finance_emailed_at);
        }

        config(['checkout.finance_email' => '']);
        $ok = $this->paidTrx($buyer, $course, $base + ['code' => Transaction::generateCode('TRX')]);
        $this->assertFalse($mailer->send($ok->fresh()));
        $this->assertNull($ok->fresh()->finance_emailed_at); // tidak ditandai: bisa dikirim nanti

        Notification::assertNothingSent();
    }

    public function test_dua_pengiriman_serentak_hanya_satu_yang_berhasil(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->paidTrx($buyer, $this->course(), ['invoice_requested' => true, 'company_name' => 'PT Maju', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Merdeka No. 10']);
        $mailer = app(FinanceInvoiceMailer::class);

        $this->assertTrue($mailer->send($trx->fresh()));
        $this->assertFalse($mailer->send($trx));          // objek lama yang masih menganggap belum terkirim
        Notification::assertSentOnDemandTimes(FinanceInvoiceRequestNotification::class, 1);
    }

    public function test_perintah_finance_send_pending_mengirim_yang_tertinggal(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $base = ['invoice_requested' => true, 'company_name' => 'PT Maju', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Merdeka No. 10'];
        $late = $this->paidTrx($buyer, $course, $base);
        $already = $this->paidTrx($buyer, $course, $base + ['finance_emailed_at' => now(), 'code' => Transaction::generateCode('TRX')]);
        $this->paidTrx($buyer, $course, ['code' => Transaction::generateCode('TRX')]); // tidak minta invoice

        $this->artisan('finance:send-pending', ['--dry-run' => true])->expectsOutputToContain('Dry-run: 1 transaksi')->assertSuccessful();
        Notification::assertNothingSent();

        $this->artisan('finance:send-pending')->expectsOutputToContain('Selesai: 1 dari 1')->assertSuccessful();
        Notification::assertSentOnDemandTimes(FinanceInvoiceRequestNotification::class, 1);
        $this->assertNotNull($late->fresh()->finance_emailed_at);
        $this->assertEquals($already->fresh()->finance_emailed_at, $already->finance_emailed_at);

        config(['checkout.finance_email' => null]);
        $this->artisan('finance:send-pending')->expectsOutputToContain('FINANCE_EMAIL belum diisi')->assertFailed();
    }

    // ------------------------------------------------------------ 6. PDF Bukti Pembayaran

    public function test_pemilik_mengunduh_pdf_bukti_pembayaran(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->paidTrx($buyer, $this->course());

        $response = $this->actingAs($buyer)->get(route('checkout.receipt', $trx->code))->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('bukti-pembayaran-'.$trx->code.'.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_html_pdf_memuat_data_dan_bukan_invoice_dan_di_escape(): void
    {
        $buyer = User::factory()->create(['name' => 'Rina <b>Kusuma</b>']);
        $trx = $this->paidTrx($buyer, $this->course(), ['invoice_requested' => true, 'company_name' => 'PT Maju & <i>Rekan</i>', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Merdeka No. 10']);

        $html = view('receipts.payment', ['transaction' => $trx->load('user', 'promoCode'), 'itemName' => 'Professional Trainer', 'isBundle' => false, 'paymentLabel' => 'QRIS'])->render();

        foreach (['Bukti Pembayaran', $trx->code, 'Lunas', 'Rp 299.000', 'QRIS', 'Data perusahaan', '01.234.567.8-901.234', 'bukan invoice atau faktur pajak'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringNotContainsString('<b>Kusuma</b>', $html);
        $this->assertStringContainsString('Rina &lt;b&gt;Kusuma&lt;/b&gt;', $html);
        $this->assertStringContainsString('PT Maju &amp; &lt;i&gt;Rekan&lt;/i&gt;', $html);
        $this->assertStringNotContainsString('No. invoice', $html);
    }

    public function test_pdf_tanpa_data_perusahaan_bila_tidak_diminta(): void
    {
        $trx = $this->paidTrx($this->makeUser('student'), $this->course());

        $html = view('receipts.payment', ['transaction' => $trx->load('user', 'promoCode'), 'itemName' => 'X', 'isBundle' => false, 'paymentLabel' => 'QRIS'])->render();

        $this->assertStringNotContainsString('Data perusahaan', $html);
    }

    public function test_pdf_hanya_untuk_pemilik_atau_admin_dan_hanya_lunas_berbayar_tanpa_tinjauan(): void
    {
        $owner = $this->makeUser('student');
        $other = $this->makeUser('student');
        $admin = $this->makeUser('admin');
        $course = $this->course();
        $paid = $this->paidTrx($owner, $course);

        $this->get(route('checkout.receipt', $paid->code))->assertRedirect(route('login'));      // tamu
        $this->actingAs($other)->get(route('checkout.receipt', $paid->code))->assertNotFound();  // pengguna lain (404: tidak membocorkan keberadaan)
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->get(route('checkout.receipt', $paid->code))->assertOk();        // admin

        $this->app['auth']->forgetGuards();
        foreach ([
            'pending' => ['status' => 'pending'],
            'gratis' => ['amount' => 0],
            'ditinjau' => ['needs_review_at' => now()],
        ] as $label => $attributes) {
            $trx = $this->paidTrx($owner, $course, $attributes + ['code' => Transaction::generateCode('TRX')]);
            $this->actingAs($owner)->get(route('checkout.receipt', $trx->code))->assertNotFound();
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_galat_pembuatan_pdf_menjadi_500_ramah_tanpa_bocor(): void
    {
        $owner = $this->makeUser('student');
        $trx = $this->paidTrx($owner, $this->course());
        $this->mock(ReceiptPdfGenerator::class, fn ($mock) => $mock->shouldReceive('render')->andThrow(new \RuntimeException('detail <rahasia> internal')));

        $this->actingAs($owner)->get(route('checkout.receipt', $trx->code))->assertStatus(500)->assertDontSee('rahasia');
    }

    // ------------------------------------------------------------ 7. Layar sukses

    public function test_layar_sukses_menampilkan_unduhan_dan_catatan_invoice_hanya_bila_diminta(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $plain = $this->paidTrx($buyer, $course);
        $requested = $this->paidTrx($buyer, $course, ['code' => Transaction::generateCode('TRX'), 'invoice_requested' => true, 'company_name' => 'PT Maju', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Merdeka No. 10', 'billing_email' => 'k@maju.test']);

        $html = $this->actingAs($buyer)->get(route('checkout.success', $plain->code))->assertOk()->getContent();
        $this->assertStringContainsString('data-receipt-download', $html);
        $this->assertStringContainsString(route('checkout.receipt', $plain->code), $html);
        $this->assertStringContainsString('Unduh Bukti Pembayaran (PDF)', $html);
        $this->assertStringNotContainsString('data-invoice-note', $html);

        $html = $this->actingAs($buyer)->get(route('checkout.success', $requested->code))->getContent();
        $this->assertStringContainsString('data-invoice-note', $html);
        $this->assertStringContainsString('Invoice resmi dikirim tim finance maks. 1×24 jam kerja', $html);
        $this->assertStringContainsString('k@maju.test', $html);
        $this->assertStringNotContainsString('data-invoice-help', $html);
    }

    public function test_kotak_butuh_invoice_resmi_lewat_whatsapp_hanya_bila_nomor_ada_dan_belum_diminta(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->paidTrx($buyer, $this->course());

        $this->assertStringNotContainsString('Butuh invoice resmi', $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->getContent()); // tanpa nomor: tersembunyi

        config(['program_pages.admin_whatsapp' => '6281234567890']);
        $html = $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->getContent();
        $this->assertStringContainsString('data-invoice-help', $html);
        $this->assertStringContainsString('Butuh invoice resmi / faktur pajak?', $html);
        $this->assertStringContainsString('https://wa.me/6281234567890?text=', $html);
        $this->assertStringContainsString(rawurlencode($trx->code), $html);

        $trx->update(['invoice_requested' => true, 'company_name' => 'PT Maju', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Merdeka No. 10']);
        $this->assertStringNotContainsString('data-invoice-help', $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->getContent());
    }

    public function test_layar_sukses_kursus_gratis_tanpa_unduhan(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course(['price' => 0, 'slug' => 'gratis', 'title' => 'Gratis']);
        $trx = $this->paidTrx($buyer, $course, ['amount' => 0, 'original_amount' => 0]);

        $html = $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->getContent();

        $this->assertStringNotContainsString('data-receipt-download', $html);
    }

    // ------------------------------------------------------------ 8. Ekspor CSV

    private function csv(\Illuminate\Testing\TestResponse $response): array
    {
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        return array_map('str_getcsv', array_values(array_filter(explode("\n", substr($content, 3)), fn ($l) => trim($l) !== '')));
    }

    public function test_ekspor_csv_hanya_admin(): void
    {
        $course = $this->course();
        $student = $this->makeUser('student');

        $this->get(route('admin.transactions.export'))->assertRedirect(route('login'));
        $this->actingAs($student)->get(route('admin.transactions.export'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($course->instructor)->get(route('admin.transactions.export'))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->makeUser('admin'))->get(route('admin.transactions.export'))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_ekspor_csv_kolom_dan_isi(): void
    {
        $buyer = User::factory()->create(['name' => 'Rina Kusuma', 'email' => 'rina@example.test']);
        $promo = PromoCode::create(['code' => 'HEMAT10', 'slug' => 'hemat10-uji', 'name' => 'Hemat', 'value' => 10, 'is_percentage' => true, 'is_active' => true, 'used_count' => 0, 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);
        $this->paidTrx($buyer, $this->course(), [
            'amount' => 269100, 'discount_amount' => 29900, 'promo_code_id' => $promo->id, 'invoice_requested' => true, 'company_name' => 'PT Maju', 'company_npwp' => '012345678901234',
            'company_address' => 'Jl. Merdeka No. 10', 'finance_emailed_at' => now(), 'attribution' => ['utm_source' => 'meta', 'utm_medium' => 'cpc', 'utm_campaign' => 'tot4', 'utm_content' => 'v1', 'utm_term' => 'trainer'],
        ]);
        $this->paidTrx($buyer, $this->course(['slug' => 'kelas-b', 'title' => 'Kelas B']), ['code' => Transaction::generateCode('TRX')]);

        $rows = $this->csv($this->actingAs($this->makeUser('admin'))->get(route('admin.transactions.export')));

        $this->assertSame(['Kode transaksi', 'Tanggal dibuat (WIB)', 'Nama', 'Email', 'Perusahaan', 'NPWP', 'Nominal (Rp)', 'Promo', 'Metode', 'Status', 'Status finance', 'UTM source', 'UTM medium', 'UTM campaign', 'UTM content', 'UTM term'], $rows[0]);
        $this->assertCount(3, $rows);
        $with = collect($rows)->first(fn ($r) => ($r[4] ?? '') === 'PT Maju');
        $this->assertSame('Rina Kusuma', $with[2]);
        $this->assertSame('01.234.567.8-901.234', $with[5]);
        $this->assertSame('269100', $with[6]);
        $this->assertSame('HEMAT10', $with[7]);
        $this->assertSame('QRIS', $with[8]);
        $this->assertSame('paid', $with[9]);
        $this->assertSame('Email invoice terkirim ke finance', $with[10]);
        $this->assertSame(['meta', 'cpc', 'tot4', 'v1', 'trainer'], array_slice($with, 11, 5));
        $plain = collect($rows)->first(fn ($r) => ($r[4] ?? null) === '' && $r[0] !== 'Kode transaksi');
        $this->assertSame('', $plain[5]);   // tanpa permintaan invoice: perusahaan dan NPWP kosong
        $this->assertSame('', $plain[10]);
    }

    public function test_ekspor_csv_filter_tanggal_wib_dan_status(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        // 2026-12-17 20:00 UTC = 2026-12-18 03:00 WIB; 2026-12-17 16:00 UTC = 2026-12-17 23:00 WIB.
        $lateNight = $this->paidTrx($buyer, $course, ['code' => 'TRX-MALAM']);
        $earlier = $this->paidTrx($buyer, $course, ['code' => 'TRX-SORE']);
        $pending = $this->trx($buyer, $course, ['code' => 'TRX-PENDING']);
        \Illuminate\Support\Facades\DB::table('transactions')->where('id', $lateNight->id)->update(['created_at' => '2026-12-17 20:00:00']);
        \Illuminate\Support\Facades\DB::table('transactions')->where('id', $earlier->id)->update(['created_at' => '2026-12-17 16:00:00']);
        \Illuminate\Support\Facades\DB::table('transactions')->where('id', $pending->id)->update(['created_at' => '2026-12-17 16:00:00']);
        $admin = $this->makeUser('admin');

        $codes = fn (array $query) => array_column(array_slice($this->csv($this->actingAs($admin)->get(route('admin.transactions.export', $query))), 1), 0);

        $this->assertEqualsCanonicalizing(['TRX-MALAM'], $codes(['from' => '2026-12-18', 'to' => '2026-12-18']));                  // hari 18 WIB
        $this->assertEqualsCanonicalizing(['TRX-SORE', 'TRX-PENDING'], $codes(['from' => '2026-12-17', 'to' => '2026-12-17']));  // hari 17 WIB
        $this->assertEqualsCanonicalizing(['TRX-SORE', 'TRX-PENDING', 'TRX-MALAM'], $codes(['from' => '2026-12-17', 'to' => '2026-12-18']));
        $this->assertEqualsCanonicalizing(['TRX-MALAM', 'TRX-SORE'], $codes(['status' => 'paid']));
        $this->assertEqualsCanonicalizing(['TRX-PENDING'], $codes(['status' => 'pending']));
        $this->assertSame([], $codes(['from' => '2027-01-01']));
    }

    public function test_ekspor_csv_validasi_filter_dan_perlu_tinjauan(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $this->paidTrx($buyer, $course, ['code' => 'TRX-OK']);
        $this->paidTrx($buyer, $course, ['code' => 'TRX-REVIEW', 'needs_review_at' => now()]);
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('admin.transactions.export', ['from' => 'kemarin']))->assertSessionHasErrors('from');
        $this->actingAs($admin)->get(route('admin.transactions.export', ['status' => 'rahasia']))->assertSessionHasErrors('status');

        $rows = $this->csv($this->actingAs($admin)->get(route('admin.transactions.export', ['status' => 'needs_review'])));
        $this->assertSame('TRX-REVIEW', $rows[1][0]);
        $this->assertStringContainsString('perlu tinjauan', $rows[1][9]);
        $this->assertCount(2, $rows);
    }

    public function test_ekspor_csv_mencegah_injeksi_rumus(): void
    {
        $buyer = User::factory()->create(['name' => '=HYPERLINK("http://jahat.test","klik")', 'email' => 'x@example.test']);
        $this->paidTrx($buyer, $this->course(), ['invoice_requested' => true, 'company_name' => '+SUM(1+1)', 'company_npwp' => '012345678901234', 'company_address' => 'Jl. Merdeka No. 10', 'attribution' => ['utm_source' => '@cmd', 'utm_campaign' => '-2+3']]);

        $rows = $this->csv($this->actingAs($this->makeUser('admin'))->get(route('admin.transactions.export')));

        $this->assertSame("'=HYPERLINK(\"http://jahat.test\",\"klik\")", $rows[1][2]);
        $this->assertSame("'+SUM(1+1)", $rows[1][4]);
        $this->assertSame("'@cmd", $rows[1][11]);
        $this->assertSame("'-2+3", $rows[1][13]);
        $this->assertSame('269100' === $rows[1][6] ? '269100' : '299000', $rows[1][6]); // angka tetap angka
    }

    public function test_halaman_pembayaran_admin_punya_tautan_ekspor_dan_filter_sampai_tanggal(): void
    {
        $admin = $this->makeUser('admin');

        $html = $this->actingAs($admin)->get(route('admin.transactions.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-export-csv', $html);
        $this->assertStringContainsString('Ekspor CSV', $html);
        $this->assertStringContainsString('data-date-to', $html);
        $this->assertStringContainsString(route('admin.transactions.export'), $html);
    }

    // ------------------------------------------------------------ 9. Lainnya

    public function test_faq_bawaan_perusahaan_mengarah_ke_bagian_checkout(): void
    {
        $course = $this->course();

        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertStringContainsString('Bisa dibayar oleh kantor dengan invoice?', $html);
        $this->assertStringContainsString('Dibayar oleh perusahaan / butuh invoice resmi?', html_entity_decode($html));
        $this->assertStringContainsString('1×24 jam kerja', $html);
    }

    public function test_migrasi_aditif_dengan_nilai_bawaan(): void
    {
        $trx = $this->trx($this->makeUser('student'), $this->course());
        $fresh = Transaction::find($trx->id);

        $this->assertFalse($fresh->invoice_requested);
        foreach (['company_name', 'company_npwp', 'company_address', 'billing_email', 'finance_emailed_at'] as $column) {
            $this->assertNull($fresh->{$column}, $column);
        }
    }
}
