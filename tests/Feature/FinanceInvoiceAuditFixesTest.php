<?php

namespace Tests\Feature;

use App\Livewire\Admin\TransactionManager;
use App\Livewire\Payment\Show as PaymentShow;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\FinanceInvoiceRequestNotification;
use App\Services\CheckoutService;
use App\Services\FinanceInvoiceMailer;
use App\Support\CompanyBilling;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E7), audit #32:
 *  - E7-1: kalimat "Invoice resmi dikirim tim finance" hanya bila email memang akan terkirim (nominal > 0, tidak ditinjau,
 *    FINANCE_EMAIL terisi); bagian "Dibayar oleh perusahaan" disembunyikan bila FINANCE_EMAIL kosong;
 *  - E7-2: email finance ikut terkirim saat admin menyelesaikan tinjauan;
 *  - E7-3: penanda finance_emailed_at dilepas bila pengiriman gagal, supaya finance:send-pending mengirim ulang;
 *  - MINOR: filter tanggal CSV dan tabel admin sama (hari WIB, zona penyimpanan dari config), baris potongan di PDF tetap
 *    tampil bila promonya dihapus, tombol Bayar tidak macet saat jaringan putus.
 */
class FinanceInvoiceAuditFixesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const FINANCE = 'finance@trilogika.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->partialMock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('requestSnapToken')->andReturn('snap-token-uji');
        });

        Notification::fake();
        config(['checkout.finance_email' => self::FINANCE, 'program_pages.admin_whatsapp' => '']);
    }

    private function course(): Course
    {
        $course = $this->makeCourse(null, ['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    private function trx(User $buyer, Course $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok',
            'elearning_ack_at' => now(),
        ], $attributes));
    }

    private function requested(User $buyer, Course $course, array $attributes = []): Transaction
    {
        return $this->trx($buyer, $course, array_merge([
            'status' => 'paid', 'payment_type' => 'qris', 'invoice_requested' => true, 'company_name' => 'PT Maju', 'company_npwp' => '012345678901234',
            'company_address' => 'Jl. Merdeka No. 10', 'billing_email' => 'k@maju.test',
        ], $attributes));
    }

    private function successHtml(User $buyer, Transaction $trx): string
    {
        return $this->actingAs($buyer)->get(route('checkout.success', $trx->code))->assertOk()->getContent();
    }

    /** Pengganti dispatcher notifikasi yang mencatat atau menggagalkan pengiriman (Notification::fake tidak bisa gagal). */
    private function dispatcher(bool $fail): object
    {
        $dispatcher = new class($fail) implements Dispatcher
        {
            public array $sent = [];

            public function __construct(public bool $fail) {}

            public function send($notifiables, $notification)
            {
                if ($this->fail) {
                    throw new \RuntimeException('smtp down alamat-rahasia@example.test');
                }

                $this->sent[] = $notification;
            }

            public function sendNow($notifiables, $notification, ?array $channels = null)
            {
                $this->send($notifiables, $notification);
            }
        };

        $this->app->instance(Dispatcher::class, $dispatcher);

        return $dispatcher;
    }

    // ------------------------------------------------------------ E7-1: kalimat invoice hanya bila email benar-benar akan terkirim

    public function test_kalimat_invoice_tampil_hanya_bila_email_finance_akan_terkirim(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();

        $normal = $this->requested($buyer, $course);
        $this->assertStringContainsString('data-invoice-note', $this->successHtml($buyer, $normal));
        $this->assertStringContainsString('Invoice resmi dikirim tim finance maks. 1×24 jam kerja', $this->successHtml($buyer, $normal));

        // Rp 0 (promo 100%): email finance tidak pernah dikirim.
        $free = $this->requested($buyer, $course, ['code' => Transaction::generateCode('TRX'), 'amount' => 0, 'discount_amount' => 299000]);
        $this->assertStringNotContainsString('data-invoice-note', $this->successHtml($buyer, $free));

        // Bertanda tinjauan: ditahan sampai tinjauan selesai.
        $review = $this->requested($buyer, $course, ['code' => Transaction::generateCode('TRX'), 'needs_review_at' => now(), 'needs_review_note' => 'cek']);
        $html = $this->successHtml($buyer, $review);
        $this->assertStringNotContainsString('data-invoice-note', $html);
        $this->assertStringNotContainsString('Invoice resmi dikirim', $html);

        // FINANCE_EMAIL kosong: tidak ada email, jadi tidak ada janji.
        config(['checkout.finance_email' => '']);
        $this->assertStringNotContainsString('data-invoice-note', $this->successHtml($buyer, $normal));
    }

    public function test_bagian_dibayar_oleh_perusahaan_disembunyikan_bila_finance_email_kosong(): void
    {
        $course = $this->course();

        // Layar 1 (tamu)
        $this->assertStringContainsString('Dibayar oleh perusahaan', $this->get('/checkout/'.$course->slug)->assertOk()->getContent());
        config(['checkout.finance_email' => '']);
        $html = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();
        $this->assertStringNotContainsString('Dibayar oleh perusahaan', $html);
        $this->assertStringNotContainsString('data-company-fold', $html);

        // Layar 3 (pembayaran)
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $course);
        $this->assertStringNotContainsString('data-company-fold', Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])->html());

        config(['checkout.finance_email' => self::FINANCE]);
        $this->assertStringContainsString('data-company-fold', Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])->html());
    }

    public function test_alamat_finance_tidak_sah_dianggap_kosong(): void
    {
        config(['checkout.finance_email' => 'bukan-email']);
        $this->assertFalse(CompanyBilling::available());

        config(['checkout.finance_email' => self::FINANCE]);
        $this->assertTrue(CompanyBilling::available());
    }

    public function test_isian_perusahaan_dari_halaman_lama_tidak_disimpan_saat_finance_email_kosong(): void
    {
        $course = $this->course();
        config(['checkout.finance_email' => '']);

        // Layar 3: saveCompany tidak menulis apa pun.
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $course);
        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $trx])
            ->set('invoice_requested', true)->set('company_name', 'PT Maju')->set('company_npwp', '1234.5678.9012.345')->set('company_address', 'Jl. Merdeka No. 10, Jakarta')
            ->call('saveCompany')->assertHasNoErrors();
        $this->assertFalse($trx->fresh()->invoice_requested);
        $this->assertNull($trx->fresh()->company_name);

        // Layar 1: kiriman dengan centang invoice tidak divalidasi sebagai permintaan invoice dan tidak tersimpan.
        $this->post('/checkout/'.$course->slug, [
            'name' => 'Rina Kusuma', 'email' => 'rina@example.test', 'phone' => '812 3456 7890', 'elearning_ack' => '1', 'website' => '',
            '_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp), 'invoice_requested' => '1', 'company_name' => '',
        ])->assertSessionHasNoErrors();
        $created = Transaction::latest('id')->first();
        $this->assertNotNull($created);
        $this->assertFalse($created->invoice_requested);
    }

    // ------------------------------------------------------------ E7-2: tinjauan selesai -> email finance terkirim

    public function test_selesai_ditinjau_mengirim_email_finance_sekali(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->requested($buyer, $this->course(), ['needs_review_at' => now(), 'needs_review_note' => 'cek']);
        $admin = $this->makeUser('admin');

        Notification::assertNothingSent();
        $component = Livewire::actingAs($admin)->test(TransactionManager::class);
        $component->call('resolveReview', $trx->id);

        Notification::assertSentOnDemandTimes(FinanceInvoiceRequestNotification::class, 1);
        $this->assertNotNull($trx->fresh()->finance_emailed_at);
        $this->assertNull($trx->fresh()->needs_review_at);

        // Mengulang (atau Sync/webhook sesudahnya) tidak menggandakan.
        $component->call('resolveReview', $trx->id);
        app(FinanceInvoiceMailer::class)->send($trx->fresh());
        Notification::assertSentOnDemandTimes(FinanceInvoiceRequestNotification::class, 1);
    }

    public function test_selesai_ditinjau_tanpa_permintaan_atau_finance_email_tidak_mengirim_dan_tidak_menandai(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $admin = $this->makeUser('admin');
        $plain = $this->trx($buyer, $course, ['status' => 'paid', 'needs_review_at' => now(), 'needs_review_note' => 'cek']);
        $noFinance = $this->requested($buyer, $course, ['code' => Transaction::generateCode('TRX'), 'needs_review_at' => now(), 'needs_review_note' => 'cek']);

        Livewire::actingAs($admin)->test(TransactionManager::class)->call('resolveReview', $plain->id);
        config(['checkout.finance_email' => '']);
        Livewire::actingAs($admin)->test(TransactionManager::class)->call('resolveReview', $noFinance->id);

        Notification::assertNothingSent();
        $this->assertNull($noFinance->fresh()->finance_emailed_at);   // tidak ditandai: bisa dikirim lewat finance:send-pending nanti
        $this->assertNull($noFinance->fresh()->needs_review_at);      // tinjauan tetap selesai
    }

    // ------------------------------------------------------------ E7-3: penanda dilepas bila pengiriman gagal

    public function test_penanda_dilepas_bila_pengantrean_gagal_dan_finance_send_pending_mengirim_ulang(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->requested($buyer, $this->course());
        Log::spy();

        $this->dispatcher(fail: true);
        $this->assertFalse(app(FinanceInvoiceMailer::class)->send($trx));

        $this->assertNull($trx->fresh()->finance_emailed_at);        // tidak menyisakan "sudah terkirim"
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context = []) => $message === 'finance.email_failed' && ! str_contains(json_encode($context), 'alamat-rahasia'));

        // Pulih: finance:send-pending menemukannya lagi dan mengirim.
        $ok = $this->dispatcher(fail: false);
        $this->artisan('finance:send-pending')->expectsOutputToContain('1 dari 1 diantrekan')->assertSuccessful();
        $this->assertCount(1, $ok->sent);
        $this->assertNotNull($trx->fresh()->finance_emailed_at);
    }

    public function test_job_antrean_gagal_permanen_melepas_penanda_tanpa_membocorkan_data_dan_tanpa_menyentuh_pembayaran(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->requested($buyer, $this->course(), ['finance_emailed_at' => now()]);
        Log::spy();

        (new FinanceInvoiceRequestNotification($trx))->failed(new \RuntimeException('smtp down alamat-rahasia@example.test'));

        $fresh = $trx->fresh();
        $this->assertNull($fresh->finance_emailed_at);
        $this->assertSame('paid', $fresh->status);                       // uang dan akses tidak disentuh
        $this->assertTrue($fresh->invoice_requested);
        $this->assertSame('PT Maju', $fresh->company_name);
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context = []) => ! str_contains(json_encode($context), 'alamat-rahasia') && ($context['transaction_code'] ?? null) === $trx->code);
    }

    public function test_job_gagal_lalu_pending_mengirim_ulang_dan_hanya_sekali_setelahnya(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->requested($buyer, $this->course(), ['finance_emailed_at' => now()]);

        // Selama penanda terpasang, finance:send-pending tidak menyentuhnya.
        $this->artisan('finance:send-pending')->expectsOutputToContain('0 dari 0 diantrekan')->assertSuccessful();
        Notification::assertNothingSent();

        (new FinanceInvoiceRequestNotification($trx))->failed(new \RuntimeException('x'));
        $this->artisan('finance:send-pending')->expectsOutputToContain('1 dari 1 diantrekan')->assertSuccessful();
        $this->artisan('finance:send-pending')->expectsOutputToContain('0 dari 0 diantrekan')->assertSuccessful();

        Notification::assertSentOnDemandTimes(FinanceInvoiceRequestNotification::class, 1);
    }

    // ------------------------------------------------------------ MINOR: filter tanggal CSV dan tabel admin sama

    private function csvCodes(User $admin, array $query): array
    {
        $content = $this->actingAs($admin)->get(route('admin.transactions.export', $query))->streamedContent();
        $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", substr($content, 3)), fn ($l) => trim($l) !== '')));

        return array_column(array_slice($rows, 1), 0);
    }

    private function tableCodes(User $admin, string $from, string $to): array
    {
        return Livewire::actingAs($admin)->test(TransactionManager::class)->set('dateFrom', $from)->set('dateTo', $to)->viewData('transactions')->pluck('code')->all();
    }

    /** @return array<string, array{0: string, 1: string}> zona penyimpanan => [dibuat (zona itu) malam, dibuat dini hari] */
    public static function storageZones(): array
    {
        return [
            'UTC' => ['UTC'],
            'WIB' => ['Asia/Jakarta'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('storageZones')]
    public function test_filter_tanggal_csv_dan_tabel_admin_memakai_hari_wib_di_zona_penyimpanan_mana_pun(string $zone): void
    {
        config(['app.timezone' => $zone]);
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $admin = $this->makeUser('admin');
        $malam = $this->trx($buyer, $course, ['code' => 'TRX-MALAM']);   // 2026-12-17 23:30 WIB
        $dini = $this->trx($buyer, $course, ['code' => 'TRX-DINI']);     // 2026-12-18 00:30 WIB

        $wib = new \DateTimeZone('Asia/Jakarta');
        $stored = fn (string $wibWallClock) => (new \DateTimeImmutable($wibWallClock, $wib))->setTimezone(new \DateTimeZone($zone))->format('Y-m-d H:i:s');
        \Illuminate\Support\Facades\DB::table('transactions')->where('id', $malam->id)->update(['created_at' => $stored('2026-12-17 23:30:00')]);
        \Illuminate\Support\Facades\DB::table('transactions')->where('id', $dini->id)->update(['created_at' => $stored('2026-12-18 00:30:00')]);

        foreach ([['2026-12-17', '2026-12-17', ['TRX-MALAM']], ['2026-12-18', '2026-12-18', ['TRX-DINI']], ['2026-12-17', '2026-12-18', ['TRX-MALAM', 'TRX-DINI']]] as [$from, $to, $expected]) {
            $this->assertEqualsCanonicalizing($expected, $this->csvCodes($admin, ['from' => $from, 'to' => $to]), "CSV {$from}..{$to} ({$zone})");
            $this->assertEqualsCanonicalizing($expected, $this->tableCodes($admin, $from, $to), "Tabel {$from}..{$to} ({$zone})");
        }
    }

    public function test_filter_tanggal_tabel_mengabaikan_isian_yang_bukan_tanggal(): void
    {
        $buyer = $this->makeUser('student');
        $admin = $this->makeUser('admin');
        $this->trx($buyer, $this->course(), ['code' => 'TRX-SATU']);

        $this->assertSame(['TRX-SATU'], $this->tableCodes($admin, 'bukan-tanggal', 'juga-bukan'));
    }

    // ------------------------------------------------------------ MINOR: PDF tetap menampilkan potongan bila promonya sudah dihapus

    public function test_pdf_menampilkan_baris_potongan_walau_kode_promo_sudah_dihapus(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->course();
        $deleted = $this->trx($buyer, $course, ['status' => 'paid', 'payment_type' => 'qris', 'amount' => 269100, 'discount_amount' => 29900, 'promo_code_id' => null]);
        $none = $this->trx($buyer, $course, ['code' => Transaction::generateCode('TRX'), 'status' => 'paid', 'payment_type' => 'qris']);

        $render = fn (Transaction $t) => view('receipts.payment', [
            'transaction' => $t->load('user', 'course', 'promoCode'), 'itemName' => 'Professional Trainer', 'isBundle' => false, 'paymentLabel' => 'QRIS',
        ])->render();

        $html = $render($deleted);
        $this->assertStringContainsString('Potongan promo', $html);
        $this->assertStringContainsString('29.900', $html);
        $this->assertStringNotContainsString('Potongan promo', $render($none));
    }

    // ------------------------------------------------------------ MINOR: tombol Bayar tidak macet saat jaringan putus

    public function test_tombol_bayar_dikembalikan_dan_pesan_tampil_bila_penyimpanan_data_perusahaan_gagal_jaringan(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->trx($buyer, $this->course());

        $html = $this->actingAs($buyer)->get(route('payment.show', $trx->code))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/try\s*\{\s*saved\s*=\s*await window\.Livewire\.find\([^)]*\)\.saveCompany\(\);\s*\}\s*catch/', $html);
        $this->assertStringContainsString('Data perusahaan belum tersimpan', $html);
        // Pada jalur galat tombol dikembalikan lagi (resetButton) dan pembayaran tidak dilanjutkan (return).
        $catch = substr($html, strpos($html, 'catch (error)'), 300);
        $this->assertStringContainsString('resetButton();', $catch);
        $this->assertStringContainsString('return;', $catch);
    }
}
