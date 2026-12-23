<?php

namespace Tests\Feature;

use App\Livewire\Classroom\Show;
use App\Livewire\User\Dashboard;
use App\Models\Bundle;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\ExpiringAccessReminderNotification;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\ComponentHookRegistry;
use Livewire\Livewire;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E17), audit #34: penjaga kuis/pre/post-test terpasang di permintaan nyata (bukan hanya di urutan tes tertentu), perpanjangan
 * dalam jendela 30 hari terakhir (keputusan pemilik 17 Des 2026), "Akses berlaku s.d." di halaman kelas, dan perbaikan MINOR.
 */
class EnrollmentRenewalWindowTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;

    private const NOW = '2026-12-21 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOW);
        Notification::fake();
        config(['program_pages.admin_whatsapp' => '', 'tracking.meta.pixel_id' => null, 'checkout.renewal_window_days' => 30]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Perpanjangan', 'slug' => 'kelas-perpanjangan', 'price' => 299000, 'access_duration_days' => 365], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'video-1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    /** Enrollment aktif dengan sisa akses $days hari (null = tanpa batas). */
    private function enrolled(User $user, Course $course, ?int $days, string $status = 'active'): Enrollment
    {
        $enrollment = $this->enroll($user, $course, $status);
        $enrollment->setExpiry($days === null ? null : Carbon::parse(self::NOW)->addDays($days));

        return $enrollment->fresh();
    }

    private function settle(Transaction $transaction): void
    {
        app(CheckoutService::class)->applyGatewayStatus($transaction->fresh(), [
            'transaction_status' => 'settlement', 'fraud_status' => 'accept', 'order_id' => $transaction->code,
            'gross_amount' => (int) $transaction->amount.'.00', 'payment_type' => 'qris',
        ]);
    }

    // ------------------------------------------------------------ E17-1: penjaga terpasang di permintaan nyata

    public function test_hook_penjaga_akses_terdaftar_sebelum_livewire_memasang_hook(): void
    {
        // Livewire memasang hook yang SUDAH terdaftar saat boot-nya; pendaftaran di boot() aplikasi terlambat dan tidak pernah tersambung.
        // Tes perilaku (kuis/pre/post-test menolak aksi) ada di EnrollmentAccessExpiryTest dan harus lulus sendirian dengan --filter.
        $registered = (new \ReflectionProperty(ComponentHookRegistry::class, 'componentHooks'))->getValue();

        $this->assertContains(\App\Livewire\Hooks\EnforceCourseAccess::class, $registered);

        $provider = file_get_contents(app_path('Providers/AppServiceProvider.php'));
        $this->assertMatchesRegularExpression('/function register\(\): void\s*\{[^}]*ComponentHookRegistry::register\(\\\\App\\\\Livewire\\\\Hooks\\\\EnforceCourseAccess::class\)/s', $provider);
        $this->assertStringNotContainsString('componentHook(', $provider);
    }

    // ------------------------------------------------------------ Keputusan 4.1 butir 1: perpanjangan dalam 30 hari terakhir

    public function test_beli_di_hari_ke_20_sebelum_habis_memperpanjang_dari_tanggal_habis(): void
    {
        // Gateway dipalsukan: pemanggilan Snap sungguhan gagal di lingkungan uji (ditolak atau tak terjangkau), lalu Transaction
        // dihapus. Hanya requestSnapToken yang dipalsukan; pembuatan Transaction, aturan jendela perpanjangan, dan redirect tetap kode asli.
        $this->fakeSnap();

        $user = $this->makeUser('student');
        $course = $this->course();
        $enrollment = $this->enrolled($user, $course, 20);
        $oldExpiry = $enrollment->expires_at->copy();

        // Checkout TIDAK mengarahkan ke kelas: transaksi dibuat dan pembeli dibawa ke pembayaran.
        $response = $this->actingAs($user)->get(route('checkout.show', $course->slug));
        $this->assertStringNotContainsString(route('classroom.show', $course->slug), (string) $response->headers->get('Location'));
        $transaction = Transaction::where('user_id', $user->id)->where('course_id', $course->id)->firstOrFail();

        $this->settle($transaction);

        $this->assertEquals($oldExpiry->copy()->addDays(365), $enrollment->fresh()->expires_at);
        $this->assertSame(1, Enrollment::count());
    }

    public function test_sisa_31_hari_tidak_ada_tombol_dan_checkout_mengarahkan_ke_kelas_sedangkan_tepat_30_hari_boleh(): void
    {
        // Gateway dipalsukan: pemanggilan Snap sungguhan gagal di lingkungan uji (ditolak atau tak terjangkau), lalu Transaction
        // dihapus. Hanya requestSnapToken yang dipalsukan; pembuatan Transaction, aturan jendela perpanjangan, dan redirect tetap kode asli.
        $this->fakeSnap();

        $outside = $this->makeUser('student');
        $edge = $this->makeUser('student');
        $course = $this->course();
        $this->enrolled($outside, $course, 31);
        $this->enrolled($edge, $course, 30);

        $this->actingAs($outside)->get(route('checkout.show', $course->slug))->assertRedirect(route('classroom.show', $course->slug));
        $html = $this->actingAs($outside)->get(route('courses.show', $course->slug))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-renew-access', $html);
        $this->assertStringNotContainsString('data-access-expiring', $html);
        $this->assertSame(0, Transaction::count());

        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($edge)->get(route('checkout.show', $course->slug));
        $this->assertStringNotContainsString(route('classroom.show', $course->slug), (string) $response->headers->get('Location'));
        $this->assertSame(1, Transaction::where('user_id', $edge->id)->count());
    }

    public function test_akses_tanpa_batas_tidak_bisa_dibeli_ulang_dan_tidak_ada_tombol_perpanjangan(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enrolled($user, $course, null);

        $this->actingAs($user)->get(route('checkout.show', $course->slug))->assertRedirect(route('classroom.show', $course->slug));
        $html = $this->actingAs($user)->get(route('courses.show', $course->slug))->getContent();
        $this->assertStringNotContainsString('data-renew-access', $html);
        $this->assertStringContainsString('data-enrolled', $html);
        $this->assertSame(0, Transaction::count());
        $this->assertFalse(Enrollment::firstOrFail()->canRenew());
        $this->assertFalse(Enrollment::firstOrFail()->inRenewalWindow());
    }

    public function test_jendela_perpanjangan_mengikuti_config_dan_dipakai_juga_oleh_pengingat(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $enrollment = $this->enrolled($user, $course, 20);

        $this->assertTrue($enrollment->inRenewalWindow());

        config(['checkout.renewal_window_days' => 10]);
        $this->assertFalse($enrollment->fresh()->inRenewalWindow());
        $this->actingAs($user)->get(route('checkout.show', $course->slug))->assertRedirect(route('classroom.show', $course->slug));

        // Jendela pengingat = jendela perpanjangan: 20 hari lagi di luar jendela 10 hari.
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        Notification::assertNothingSent();

        config(['checkout.renewal_window_days' => 30]);
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        Notification::assertSentTo($user, ExpiringAccessReminderNotification::class);
    }

    public function test_halaman_program_menampilkan_perpanjang_akses_di_kartu_bar_dan_penutup_di_samping_lanjutkan_belajar(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enrolled($user, $course, 20);

        $html = $this->actingAs($user)->get(route('courses.show', $course->slug))->assertOk()->getContent();

        $this->assertStringContainsString('data-access-expiring', $html);
        $this->assertStringContainsString('10 Januari 2027', $html);                       // 20 hari dari 21 Des 2026
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'data-renew-access'));        // kartu beli, bar ponsel, penutup
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'data-enrolled'));             // Lanjutkan Belajar tetap ada di tiap posisi
        $this->assertStringContainsString('Perpanjang Akses', $html);
        $this->assertStringContainsString(route('checkout.show', $course->slug), $html);
    }

    public function test_bar_ponsel_memakai_perpanjang_akses_bukan_beli_sekarang_setelah_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enrolled($user, $course, -5);

        $html = $this->actingAs($user)->get(route('courses.show', $course->slug))->getContent();
        $bar = substr($html, strpos($html, 'data-buy-bar'), 1500);

        $this->assertStringContainsString('Perpanjang Akses', $bar);
        $this->assertStringNotContainsString('Beli Sekarang', $bar);
    }

    public function test_pesan_masa_akses_habis_tampil_sekali_di_halaman_program_setelah_dialihkan_dari_kelas(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $lesson = $course->lessons()->firstOrFail();
        $this->enrolled($user, $course, -11);

        $html = $this->actingAs($user)->followingRedirects()->get(route('classroom.show', [$course->slug, $lesson->slug]))->assertOk()->getContent();

        $this->assertStringContainsString('data-access-expired', $html);
        $this->assertSame(1, substr_count($html, 'Masa akses kelas Anda berakhir pada'));        // banner saja, tanpa pesan galat kedua
        $this->assertStringNotContainsString('Perpanjang akses untuk melanjutkan belajar', $html);
        $this->assertStringNotContainsString('data-checkout-error', $html);
    }

    public function test_halaman_kelas_menampilkan_akses_berlaku_sampai_dan_tombol_perpanjang_sesuai_jendela(): void
    {
        $inside = $this->makeUser('student');
        $outside = $this->makeUser('student');
        $unlimited = $this->makeUser('student');
        $course = $this->course();
        $lesson = $course->lessons()->firstOrFail();
        $this->enrolled($inside, $course, 20);
        $this->enrolled($outside, $course, 200);
        $this->enrolled($unlimited, $course, null);

        $html = $this->actingAs($inside)->get(route('classroom.show', [$course->slug, $lesson->slug]))->assertOk()->getContent();
        $this->assertStringContainsString('data-access-until', $html);
        $this->assertStringContainsString('Akses berlaku s.d. 10 Januari 2027', $html);
        $this->assertStringContainsString('data-renew-access', $html);

        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($outside)->get(route('classroom.show', [$course->slug, $lesson->slug]))->getContent();
        $this->assertStringContainsString('Akses berlaku s.d. 09 Juli 2027', $html);
        $this->assertStringNotContainsString('data-renew-access', $html);

        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($unlimited)->get(route('classroom.show', [$course->slug, $lesson->slug]))->getContent();
        $this->assertStringNotContainsString('data-access-until', $html);
    }

    public function test_dasbor_menampilkan_perpanjang_akses_di_samping_lanjutkan_belajar_hanya_dalam_jendela(): void
    {
        $user = $this->makeUser('student');
        $this->enrolled($user, $this->course(['slug' => 'dalam-jendela', 'title' => 'Kelas Dalam Jendela']), 12);
        $this->enrolled($user, $this->course(['slug' => 'luar-jendela', 'title' => 'Kelas Luar Jendela']), 120);

        $html = Livewire::actingAs($user)->test(Dashboard::class)->html();

        $this->assertSame(1, substr_count($html, 'data-renew-access'));
        $this->assertSame(2, substr_count($html, 'Lanjutkan belajar'));
        $this->assertStringContainsString(route('checkout.show', 'dalam-jendela'), $html);
    }

    public function test_bundle_dengan_kursus_di_jendela_perpanjangan_tidak_dianggap_sudah_terdaftar(): void
    {
        // Gateway dipalsukan: pemanggilan Snap sungguhan gagal di lingkungan uji (ditolak atau tak terjangkau), lalu Transaction
        // dihapus. Hanya requestSnapToken yang dipalsukan; pembuatan Transaction, aturan jendela perpanjangan, dan redirect tetap kode asli.
        $this->fakeSnap();

        $user = $this->makeUser('student');
        $one = $this->course(['slug' => 'bundel-satu']);
        $two = $this->course(['slug' => 'bundel-dua']);
        $bundle = Bundle::create(['title' => 'Paket', 'slug' => 'paket-uji', 'price' => 400000, 'is_active' => true]);
        $bundle->courses()->attach([$one->id, $two->id]);
        $this->enrolled($user, $one, 200);
        $this->enrolled($user, $two, 200);

        $this->actingAs($user)->get(route('checkout.bundle', $bundle->slug))->assertRedirect(route('courses.index'));         // semua aman: "sudah terdaftar"

        Enrollment::where('user_id', $user->id)->where('course_id', $two->id)->firstOrFail()->setExpiry(Carbon::parse(self::NOW)->addDays(10));   // satu kursus masuk jendela
        $response = $this->actingAs($user)->get(route('checkout.bundle', $bundle->slug));
        $this->assertStringNotContainsString(route('courses.index'), (string) $response->headers->get('Location'));
        $this->assertSame(1, Transaction::where('user_id', $user->id)->where('bundle_id', $bundle->id)->count());
    }

    public function test_kursus_tidak_terbit_tetap_mengarahkan_pemiliknya_ke_kelas_walau_di_jendela(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course(['status' => 'draft', 'slug' => 'draf-jendela']);
        $this->enrolled($user, $course, 5);

        $this->actingAs($user)->get(route('checkout.show', $course->slug))->assertRedirect(route('classroom.show', $course->slug));
    }

    public function test_email_pengingat_mengarah_ke_checkout_dan_menghitung_sisa_hari_menurut_wib(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        // 5 Jan 2027 18:00 UTC = 6 Jan 2027 01:00 WIB. Sekarang 21 Des 2026 10:00 UTC = 17:00 WIB. Menurut kalender WIB: 16 hari (UTC: 15).
        $enrollment = $this->enroll($user, $course);
        $enrollment->setExpiry(Carbon::parse('2027-01-05 18:00:00'));

        $mail = (new ExpiringAccessReminderNotification($enrollment->fresh()->load('course')))->toMail($user);
        $html = (string) $mail->render();

        $this->assertStringContainsString('(16 hari lagi)', $html);
        $this->assertStringContainsString('6 Januari 2027', $html);
        $this->assertStringContainsString('href="'.route('checkout.show', $course->slug).'"', $html);
        $this->assertStringContainsString('tidak ada hari yang hilang', $html);
    }

    // ------------------------------------------------------------ MINOR

    public function test_klik_ganda_serentak_pada_kursus_gratis_tidak_menjadi_dua_tahun(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course(['price' => 0, 'slug' => 'gratis-serentak']);
        $fired = false;

        // Permintaan lain menyelesaikan pembuatan baris SESUDAH pemeriksaan "sudah ada?" kita (belum ada) dan SEBELUM firstOrCreate
        // membacanya: baris itu sudah membawa masa aksesnya sendiri (12 bulan) dan tidak boleh diperpanjang lagi (dulu menjadi 2 tahun).
        DB::connection()->beforeExecuting(function (string $query) use (&$fired, $user, $course) {
            if (! $fired && str_starts_with($query, 'select * from `enrollments`')) {
                $fired = true;
                DB::table('enrollments')->insert([
                    'user_id' => $user->id, 'course_id' => $course->id, 'status' => 'active', 'enrolled_at' => now(),
                    'expires_at' => now()->addDays(365), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $enrollment = Enrollment::grantByPurchase($user->id, $course->id);

        $this->assertTrue($fired, 'pembuatan serentak harus tersimulasi');
        $this->assertSame(1, Enrollment::count());
        $this->assertEquals(Carbon::parse(self::NOW)->addDays(365), Enrollment::firstOrFail()->expires_at);     // 12 bulan, bukan 24
        $this->assertEquals(Carbon::parse(self::NOW)->addDays(365), $enrollment->expires_at);
    }

    public function test_pembelian_pada_baris_yang_sudah_ada_tetap_memperpanjang(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enrolled($user, $course, 10);

        Enrollment::grantByPurchase($user->id, $course->id);

        $this->assertEquals(Carbon::parse(self::NOW)->addDays(10 + 365), Enrollment::firstOrFail()->expires_at);
    }

    public function test_peserta_yang_aksesnya_habis_tidak_bisa_menerbitkan_sertifikat_dari_halaman_pratinjau(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $lesson = $course->lessons()->firstOrFail();
        $lesson->update(['is_preview' => true]);
        $enrollment = $this->enrolled($user, $course, -3);

        // Penerbitan dicegat dengan mock supaya tes ini tidak bergantung pada tampilan modal sertifikat. shouldIgnoreMissing: method lain
        // layanan ini (mis. penyegaran nilai di PR lain) boleh dipanggil tanpa memutus tes.
        $service = \Mockery::mock(\App\Services\CertificateService::class)->shouldIgnoreMissing();
        $service->shouldReceive('hasCompletedCourse')->andReturn(true);
        $service->shouldReceive('issueCertificateIfCompleted')->once()->andReturn(null);   // hanya untuk panggilan kedua (akses berlaku)
        $this->app->instance(\App\Services\CertificateService::class, $service);

        Livewire::actingAs($user)->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug])->call('checkCourseCompletion');

        $enrollment->setExpiry(Carbon::parse(self::NOW)->addDays(100));
        Livewire::actingAs($user)->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug])->call('checkCourseCompletion');
    }

    public function test_tanggal_akses_setelah_2038_tersimpan_dan_kolom_bertipe_datetime(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $enrollment = $this->enroll($user, $course);

        $enrollment->setExpiry(Carbon::parse('2045-06-15 12:00:00'));

        $this->assertSame('2045-06-15', $enrollment->fresh()->expires_at->format('Y-m-d'));
        $this->assertTrue($enrollment->fresh()->hasAccess());
        $this->assertSame('datetime', Schema::getColumnType('enrollments', 'expires_at'));
        $this->assertSame('datetime', Schema::getColumnType('enrollments', 'expiry_reminded_for'));
    }

    public function test_kelas_yang_aksesnya_habis_tidak_dihitung_aktif_atau_menjadi_kelas_prioritas_di_dasbor(): void
    {
        $user = $this->makeUser('student');
        $expired = $this->course(['slug' => 'prioritas-habis', 'title' => 'Kelas Habis']);
        $running = $this->course(['slug' => 'prioritas-aktif', 'title' => 'Kelas Berjalan']);
        $this->enrolled($user, $expired, -2);
        $this->enrolled($user, $running, 100);
        // Kelas yang habis punya progres lebih tinggi, tetapi tidak boleh menjadi "kelas prioritas".
        $lesson = $expired->lessons()->firstOrFail();
        LessonProgress::create(['user_id' => $user->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => now()]);

        $component = Livewire::actingAs($user)->test(Dashboard::class);
        $stats = $component->viewData('stats');

        $this->assertSame(1, $stats['active_courses']);
        $this->assertSame($running->id, $component->viewData('nextCourse')->course_id);
        $component->assertSee('Kelas Habis');                                     // tetap tampil di daftar, dengan tombol perpanjang
    }
}
