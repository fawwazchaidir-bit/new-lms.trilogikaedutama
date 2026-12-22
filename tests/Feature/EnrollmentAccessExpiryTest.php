<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\ManualEnrollment;
use App\Livewire\Classroom\PostTestPlayer;
use App\Livewire\Classroom\PreTestPlayer;
use App\Livewire\Classroom\QuizPlayer;
use App\Livewire\Classroom\Show;
use App\Livewire\Classroom\SubmissionForm;
use App\Models\Bundle;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\ExpiringAccessReminderNotification;
use App\Services\CheckoutService;
use App\Support\ProgramClaims;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E17): masa akses kursus (instruksi 8.12). Enrollment lama dan peserta dari web utama tetap tanpa batas; pembelian
 * lewat checkout LMS memberi sekarang + durasi kursus dan memperpanjang dari tanggal habis; akses habis menolak SEMUA titik akses
 * (kelas, dokumen, unduhan tugas, kuis, pre/post-test, tugas akhir) sedangkan sertifikat, nilai, dan progres tetap ada.
 */
class EnrollmentAccessExpiryTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;

    private const NOW = '2026-12-21 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOW);
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
        config(['program_pages.admin_whatsapp' => '', 'tracking.meta.pixel_id' => null]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        // Komponen Livewire dengan WithPagination (ManualEnrollment) mengganti tampilan paginasi bawaan secara statis; kembalikan
        // supaya tes lain yang membaca tampilan paginasi Laravel (LocaleIndonesiaTest) tidak bergantung pada urutan.
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Uji E17', 'slug' => 'kelas-uji-e17', 'price' => 299000, 'access_duration_days' => 365], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'video-1-'.$course->id, 'type' => 'video', 'content' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    private function enrollment(User $user, Course $course, ?string $expiresAt, string $status = 'active'): Enrollment
    {
        $enrollment = $this->enroll($user, $course, $status);
        $enrollment->setExpiry($expiresAt ? Carbon::parse($expiresAt) : null);

        return $enrollment->fresh();
    }

    private function firstLesson(Course $course): Lesson
    {
        return $course->lessons()->orderBy('lessons.id')->firstOrFail();
    }

    private function paid(User $user, Course $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $user->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok', 'elearning_ack_at' => now(),
        ], $attributes));
    }

    private function settle(Transaction $transaction): string
    {
        return app(CheckoutService::class)->applyGatewayStatus($transaction->fresh(), [
            'transaction_status' => 'settlement', 'fraud_status' => 'accept', 'order_id' => $transaction->code,
            'gross_amount' => (int) $transaction->amount.'.00', 'payment_type' => 'qris',
        ]);
    }

    // ------------------------------------------------------------ Scope: satu-satunya syarat akses

    public function test_scope_grants_access_menghormati_status_dan_masa_akses(): void
    {
        $course = $this->course();
        $rows = [
            'lama-tanpa-batas' => [null, 'active', true],
            'masih-berlaku' => ['2026-12-22 00:00:00', 'active', true],
            'tepat-habis' => [self::NOW, 'active', false],
            'sudah-habis' => ['2026-12-20 00:00:00', 'active', false],
            'selesai-berlaku' => ['2027-01-01 00:00:00', 'completed', true],
            'selesai-habis' => ['2026-12-01 00:00:00', 'completed', false],
            'dibatalkan-tanpa-batas' => [null, 'cancelled', false],
            'dibatalkan-berlaku' => ['2027-06-01 00:00:00', 'cancelled', false],
        ];

        $ids = [];
        foreach ($rows as $key => [$expires, $status]) {
            $ids[$key] = $this->enrollment($this->makeUser('student'), $course, $expires, $status)->id;
        }

        $granted = Enrollment::grantsAccess()->pluck('id')->all();
        foreach ($rows as $key => [, , $expected]) {
            $this->assertSame($expected, in_array($ids[$key], $granted, true), $key);
            $this->assertSame($expected, Enrollment::find($ids[$key])->hasAccess(), "hasAccess {$key}");
        }

        // enrolled() mengabaikan masa akses (daftar "kelas saya"), expired() hanya yang terdaftar dan habis.
        $this->assertEqualsCanonicalizing([$ids['sudah-habis'], $ids['tepat-habis'], $ids['selesai-habis']], Enrollment::expired()->pluck('id')->all());
        $this->assertContains($ids['sudah-habis'], Enrollment::enrolled()->pluck('id')->all());
        $this->assertNotContains($ids['dibatalkan-tanpa-batas'], Enrollment::enrolled()->pluck('id')->all());
    }

    public function test_enrollment_lama_tanpa_expires_at_tetap_punya_akses(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $legacy = $this->enroll($user, $course);

        $this->assertNull($legacy->fresh()->expires_at);
        $this->assertTrue(Enrollment::userHasAccess($user->id, $course->id));
        $this->actingAs($user)->get(route('classroom.show', [$course->slug, $this->firstLesson($course)->slug]))->assertOk();
    }

    // ------------------------------------------------------------ Aturan perpanjangan (pembelian)

    public function test_pembelian_baru_memberi_sekarang_ditambah_durasi(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();

        $enrollment = Enrollment::grantByPurchase($user->id, $course->id);

        $this->assertTrue($enrollment->wasRecentlyCreated);
        $this->assertEquals(Carbon::parse(self::NOW)->addDays(365), $enrollment->fresh()->expires_at);
        $this->assertSame(1, Enrollment::count());
    }

    public function test_beli_ulang_sebelum_habis_memperpanjang_dari_tanggal_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enrollment($user, $course, '2027-02-01 12:00:00');

        $enrollment = Enrollment::grantByPurchase($user->id, $course->id);

        $this->assertEquals(Carbon::parse('2027-02-01 12:00:00')->addDays(365), $enrollment->fresh()->expires_at);
        $this->assertSame(1, Enrollment::count());
    }

    public function test_beli_ulang_setelah_habis_dihitung_dari_tanggal_beli(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enrollment($user, $course, '2026-06-01 00:00:00');

        $enrollment = Enrollment::grantByPurchase($user->id, $course->id);

        $this->assertEquals(Carbon::parse(self::NOW)->addDays(365), $enrollment->fresh()->expires_at);
        $this->assertTrue($enrollment->fresh()->hasAccess());
    }

    public function test_akses_tanpa_batas_tidak_pernah_diperpendek_oleh_pembelian(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enrollment($user, $course, null);

        $enrollment = Enrollment::grantByPurchase($user->id, $course->id);

        $this->assertNull($enrollment->fresh()->expires_at);
    }

    public function test_enrollment_dibatalkan_yang_diaktifkan_lagi_dihitung_dari_tanggal_beli(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enrollment($user, $course, '2027-09-01 00:00:00', 'cancelled');

        $enrollment = Enrollment::grantByPurchase($user->id, $course->id);

        $this->assertSame('active', $enrollment->fresh()->status);
        $this->assertTrue($enrollment->wasChanged('status'));            // pemanggil tetap bisa mengirim notifikasi
        $this->assertEquals(Carbon::parse(self::NOW)->addDays(365), $enrollment->fresh()->expires_at);
    }

    public function test_kursus_tanpa_durasi_memberi_akses_tanpa_batas(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course(['access_duration_days' => null, 'slug' => 'tanpa-durasi']);

        $this->assertNull(Enrollment::grantByPurchase($user->id, $course->id)->fresh()->expires_at);

        // Kursus yang kemudian dibuat tanpa batas: pembelian melepas batas lama (memperpanjang, bukan memperpendek).
        $other = $this->makeUser('student');
        $limited = $this->course(['slug' => 'berbatas']);
        $this->enrollment($other, $limited, '2027-01-01 00:00:00');
        $limited->update(['access_duration_days' => null]);

        $this->assertNull(Enrollment::grantByPurchase($other->id, $limited->id)->fresh()->expires_at);
    }

    public function test_pembelian_berulang_menambah_dari_tanggal_habis_dan_hanya_satu_baris(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();

        Enrollment::grantByPurchase($user->id, $course->id);
        Enrollment::grantByPurchase($user->id, $course->id);

        $this->assertSame(1, Enrollment::count());
        $this->assertEquals(Carbon::parse(self::NOW)->addDays(730), Enrollment::firstOrFail()->expires_at);
    }

    public static function aturanPerpanjangan(): array
    {
        $now = Carbon::parse(self::NOW);

        return [
            'durasi 0' => [null, 0, false],
            'baru' => [null, 365, true],
            'tanpa batas' => [null, 365, false],
            'berlaku' => [$now->copy()->addDays(10), 365, false],
            'habis' => [$now->copy()->subDays(10), 365, false],
            'tepat sekarang' => [$now->copy(), 30, false],
        ];
    }

    #[DataProvider('aturanPerpanjangan')]
    public function test_perpanjangan_tidak_pernah_menghasilkan_tanggal_lebih_awal_dari_akses_yang_ada(?Carbon $current, int $days, bool $restart): void
    {
        $now = Carbon::parse(self::NOW);
        $next = Enrollment::extendedExpiry($current, $days, $restart, $now);

        if ($next === null) {
            $this->assertTrue($days <= 0 || $current === null);

            return;
        }

        $this->assertTrue($next->greaterThan($now));
        if ($current !== null && ! $restart) {
            $this->assertTrue($next->greaterThanOrEqualTo($current));
        }
    }

    // ------------------------------------------------------------ Checkout LMS memakai aturan itu, tepat sekali per transaksi

    public function test_transaksi_lunas_memberi_masa_akses_sekali_walau_webhook_diulang(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $trx = $this->paid($user, $course);

        $this->assertSame('paid', $this->settle($trx));
        $this->settle($trx);
        $this->settle($trx);

        $enrollment = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->firstOrFail();
        $this->assertEquals(Carbon::parse(self::NOW)->addDays(365), $enrollment->expires_at);
    }

    public function test_pembelian_ulang_lewat_transaksi_baru_memperpanjang_dari_tanggal_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->settle($this->paid($user, $course));
        $firstExpiry = Enrollment::firstOrFail()->expires_at->copy();

        Carbon::setTestNow(Carbon::parse(self::NOW)->addDays(300));
        $this->settle($this->paid($user, $course));

        $this->assertEquals($firstExpiry->copy()->addDays(365), Enrollment::firstOrFail()->expires_at);
        $this->assertSame(1, Enrollment::count());
    }

    public function test_bundle_memberi_masa_akses_per_kursus(): void
    {
        $user = $this->makeUser('student');
        $one = $this->course(['slug' => 'bundle-satu']);
        $two = $this->course(['slug' => 'bundle-dua', 'access_duration_days' => 90]);
        $bundle = Bundle::create(['title' => 'Paket', 'slug' => 'paket-uji', 'price' => 400000, 'is_active' => true]);
        $bundle->courses()->attach([$one->id, $two->id]);
        $trx = $this->paid($user, $one, ['course_id' => null, 'bundle_id' => $bundle->id, 'original_amount' => 400000, 'amount' => 400000]);

        $this->settle($trx);

        $this->assertEquals(Carbon::parse(self::NOW)->addDays(365), Enrollment::where('course_id', $one->id)->firstOrFail()->expires_at);
        $this->assertEquals(Carbon::parse(self::NOW)->addDays(90), Enrollment::where('course_id', $two->id)->firstOrFail()->expires_at);
    }

    public function test_pendaftaran_gratis_memakai_durasi_kursus(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course(['price' => 0, 'slug' => 'gratis-e17']);

        $enrollment = app(CheckoutService::class)->handleFreeEnrollment($user, $course);

        $this->assertEquals(Carbon::parse(self::NOW)->addDays(365), $enrollment->fresh()->expires_at);
    }

    // ------------------------------------------------------------ Web utama dan admin

    public function test_pendaftaran_dari_api_web_utama_tanpa_batas_termasuk_yang_sebelumnya_terbatas(): void
    {
        config(['services.lms.api_key' => 'kunci-uji']);
        $course = $this->course();
        $payload = ['name' => 'Peserta Web Utama', 'email' => 'utama@example.test', 'course_id' => $course->id];
        $this->seedRoles();

        $this->postJson('/api/v1/enroll', $payload, ['X-API-KEY' => 'kunci-uji'])->assertOk();

        $user = User::where('email', 'utama@example.test')->firstOrFail();
        $enrollment = Enrollment::where('user_id', $user->id)->firstOrFail();
        $this->assertNull($enrollment->expires_at);

        // Enrollment terbatas hasil pembelian LMS lalu didaftarkan lagi dari web utama (atau sudah habis): tanpa batas.
        $enrollment->setExpiry(Carbon::parse('2026-01-01 00:00:00'));
        $this->postJson('/api/v1/enroll', $payload, ['X-API-KEY' => 'kunci-uji'])->assertOk();
        $this->assertNull($enrollment->fresh()->expires_at);
        $this->assertTrue($enrollment->fresh()->hasAccess());

        // Panggilan ulang tidak mengubah apa pun dan tidak menggandakan baris.
        $this->postJson('/api/v1/enroll', $payload, ['X-API-KEY' => 'kunci-uji'])->assertOk();
        $this->assertSame(1, Enrollment::where('user_id', $user->id)->count());
    }

    public function test_pendaftaran_manual_admin_tanpa_batas_kecuali_tanggal_dipilih_dan_batas_bisa_diubah(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course();
        $one = $this->makeUser('student');
        $two = $this->makeUser('student');

        Livewire::actingAs($admin)->test(ManualEnrollment::class)
            ->set('selectedUserId', $one->id)->set('selectedCourseId', $course->id)->set('reason', 'Pembayaran di web utama')
            ->call('enroll')->assertHasNoErrors();
        $this->assertNull(Enrollment::where('user_id', $one->id)->firstOrFail()->expires_at);

        Livewire::actingAs($admin)->test(ManualEnrollment::class)
            ->set('selectedUserId', $two->id)->set('selectedCourseId', $course->id)->set('reason', 'Peserta uji coba')->set('expiresOn', '2027-03-15')
            ->call('enroll')->assertHasNoErrors();
        // Akhir hari 15 Maret 2027 WIB = 16:59:59 UTC.
        $this->assertEquals(Carbon::parse('2027-03-15 16:59:59'), Enrollment::where('user_id', $two->id)->firstOrFail()->expires_at->copy()->setMicroseconds(0));

        $component = Livewire::actingAs($admin)->test(ManualEnrollment::class);
        $enrollment = Enrollment::where('user_id', $two->id)->firstOrFail();
        $component->call('startEditExpiry', $enrollment->id)->assertSet('editingExpiryDate', '2027-03-15')
            ->set('editingExpiryDate', '2028-01-10')->call('saveExpiry')->assertHasNoErrors()->assertSet('editingExpiryId', null);
        $this->assertSame('2028-01-10', $enrollment->fresh()->expires_at->timezone('Asia/Jakarta')->format('Y-m-d'));

        $component->call('startEditExpiry', $enrollment->id)->set('editingExpiryDate', '')->call('saveExpiry');
        $this->assertNull($enrollment->fresh()->expires_at);
    }

    public function test_pendaftaran_manual_menolak_tanggal_lampau_dan_non_admin_tidak_bisa_mengubah_batas(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course();
        $student = $this->makeUser('student');
        $enrollment = $this->enrollment($this->makeUser('student'), $course, '2027-01-01 00:00:00');

        Livewire::actingAs($admin)->test(ManualEnrollment::class)
            ->set('selectedUserId', $student->id)->set('selectedCourseId', $course->id)->set('reason', 'Uji tanggal lampau')->set('expiresOn', '2020-01-01')
            ->call('enroll')->assertHasErrors('expiresOn');
        $this->assertSame(0, Enrollment::where('user_id', $student->id)->count());

        Livewire::actingAs($student)->test(ManualEnrollment::class)->assertForbidden();
        $this->assertEquals(Carbon::parse('2027-01-01 00:00:00'), $enrollment->fresh()->expires_at);
    }

    public function test_admin_mengisi_durasi_akses_kursus_dan_instruktur_tidak_bisa(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course(['access_duration_days' => null, 'slug' => 'isi-durasi']);

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])
            ->assertSet('access_duration_days', '')->set('access_duration_days', '365')->call('update')->assertHasNoErrors();
        $this->assertSame(365, $course->fresh()->access_duration_days);

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course->fresh()])->set('access_duration_days', 0)->call('update')->assertHasErrors('access_duration_days');
        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course->fresh()])->set('access_duration_days', '')->call('update')->assertHasNoErrors();
        $this->assertNull($course->fresh()->access_duration_days);

        $instructor = $course->instructor;
        $course->update(['access_duration_days' => 90]);
        Livewire::actingAs($instructor)->test(CourseEdit::class, ['course' => $course->fresh()])->set('access_duration_days', 1)->call('update');
        $this->assertSame(90, $course->fresh()->access_duration_days);
    }

    // ------------------------------------------------------------ Akses habis: semua titik akses menolak

    public function test_kelas_terkunci_dengan_pesan_tanggal_dan_kembali_setelah_diperpanjang(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $lesson = $this->firstLesson($course);
        $enrollment = $this->enrollment($user, $course, '2026-12-10 05:00:00');

        $response = $this->actingAs($user)->get(route('classroom.show', [$course->slug, $lesson->slug]));

        $response->assertRedirect(route('courses.show', $course->slug));
        $this->assertStringContainsString('Masa akses kelas berakhir pada 10 Desember 2026', session('error'));

        foreach (['pre-test', 'post-test', 'final-assignment'] as $page) {
            $this->actingAs($user)->get(route('classroom.show', [$course->slug, $page]))->assertRedirect(route('courses.show', $course->slug));
        }

        // Diperpanjang (mis. beli ulang): terbuka lagi, progres dan nilai tidak hilang.
        Enrollment::grantByPurchase($user->id, $course->id);
        $this->assertTrue($enrollment->fresh()->hasAccess());
        $this->actingAs($user)->get(route('classroom.show', [$course->slug, $lesson->slug]))->assertOk();
    }

    public function test_pelajaran_pratinjau_tetap_terbuka_untuk_peserta_yang_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $lesson = $this->firstLesson($course);
        $lesson->update(['is_preview' => true]);
        $this->enrollment($user, $course, '2026-12-10 05:00:00');

        $this->actingAs($user)->get(route('classroom.show', [$course->slug, $lesson->slug]))->assertOk();
    }

    public function test_tab_kelas_yang_masih_terbuka_menolak_aksi_setelah_akses_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $lesson = $this->firstLesson($course);
        $enrollment = $this->enrollment($user, $course, '2026-12-22 00:00:00');

        $component = Livewire::actingAs($user)->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug]);
        $component->call('toggleComplete', true)->assertOk();
        $this->assertSame(1, \App\Models\LessonProgress::where('user_id', $user->id)->where('is_completed', true)->count());

        Carbon::setTestNow(Carbon::parse('2026-12-23 00:00:00'));   // masa akses berakhir saat tab masih terbuka
        $component->call('toggleComplete', false)->assertForbidden();

        $this->assertSame(1, \App\Models\LessonProgress::where('user_id', $user->id)->where('is_completed', true)->count());
        $this->assertTrue($enrollment->fresh()->isExpired());
    }

    public function test_dokumen_dan_unduhan_tugas_ditolak_setelah_akses_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $module = $course->modules()->firstOrFail();
        Storage::disk('local')->put('lesson_documents/materi.pdf', '%PDF-1.4 contoh');
        $document = Lesson::create(['module_id' => $module->id, 'title' => 'PDF', 'slug' => 'pdf-e17', 'type' => 'document', 'content' => 'lesson_documents/materi.pdf', 'duration' => 1, 'order' => 2]);
        $enrollment = $this->enrollment($user, $course, '2027-01-01 00:00:00');

        $this->actingAs($user)->get(route('lesson.document', $document))->assertOk();

        $enrollment->setExpiry(Carbon::parse('2026-12-01 00:00:00'));
        $this->actingAs($user)->get(route('lesson.document', $document))->assertForbidden();
    }

    public function test_kuis_pre_test_dan_post_test_menolak_aksi_dari_tab_lama_setelah_akses_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $quizLesson = $this->makeQuizLesson($course, 2);
        $post = $this->makeTest($course, 'post_test', 2);
        $pre = $this->makeTest($course, 'pre_test', 2);
        $enrollment = $this->enrollment($user, $course, '2027-01-01 00:00:00');

        $quiz = Livewire::actingAs($user)->test(QuizPlayer::class, ['lesson' => $quizLesson]);
        $postPlayer = Livewire::actingAs($user)->test(PostTestPlayer::class, ['postTest' => $post]);
        $prePlayer = Livewire::actingAs($user)->test(PreTestPlayer::class, ['preTest' => $pre]);

        $quiz->call('startQuiz')->assertOk();                 // masih berlaku: normal
        $this->assertSame(1, \App\Models\QuizAttempt::where('user_id', $user->id)->count());

        $enrollment->setExpiry(Carbon::parse('2026-12-01 00:00:00'));   // habis saat tab masih terbuka

        $quiz->call('submitQuiz', true)->assertForbidden();
        $postPlayer->call('startAttempt')->assertForbidden();
        $prePlayer->call('startAttempt')->assertForbidden();
        $this->assertSame(0, \App\Models\PostTestAttempt::where('user_id', $user->id)->count());

        // Diperpanjang: aksi diterima lagi.
        $enrollment->setExpiry(Carbon::parse('2027-12-01 00:00:00'));
        Livewire::actingAs($user)->test(PostTestPlayer::class, ['postTest' => $post])->call('startAttempt')->assertOk();
        $this->assertSame(1, \App\Models\PostTestAttempt::where('user_id', $user->id)->count());
    }

    public function test_admin_dan_instruktur_tetap_bisa_memakai_pemutar_kuis(): void
    {
        $course = $this->course();
        $quizLesson = $this->makeQuizLesson($course, 1);

        Livewire::actingAs($this->makeUser('admin'))->test(QuizPlayer::class, ['lesson' => $quizLesson])->assertOk();
    }

    public function test_pengumpulan_tugas_akhir_ditolak_setelah_akses_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course(['submission_enabled' => true]);
        $this->enrollment($user, $course, '2026-12-01 00:00:00');

        Livewire::actingAs($user)->test(SubmissionForm::class, ['course' => $course])
            ->set('file', \Illuminate\Http\UploadedFile::fake()->create('tugas.pdf', 20, 'application/pdf'))->call('submit')->assertForbidden();

        $this->assertSame(0, \App\Models\Submission::count());
    }

    public function test_sertifikat_tetap_bisa_dibuka_dan_halaman_selesai_tidak_menerbitkan_sertifikat_baru_setelah_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enrollment($user, $course, '2026-12-01 00:00:00', 'completed');
        $certificate = Certificate::create([
            'user_id' => $user->id, 'course_id' => $course->id, 'certificate_code' => 'LMS-2026-00077', 'uuid' => (string) Str::uuid(),
            'status' => 'published', 'issued_at' => now()->subMonths(2),
        ]);

        // Halaman selesai menampilkan sertifikat yang sudah terbit, tanpa memanggil penerbitan baru.
        $this->actingAs($user)->get(route('course.completed', $course->slug))->assertOk();

        // Validasi publik tidak bergantung enrollment.
        $this->get(route('certificate.validate', $certificate->uuid))->assertOk();

        // Tanpa sertifikat: diarahkan ke halaman program dengan pesan masa akses (tidak ada penerbitan baru).
        $other = $this->makeUser('student');
        $this->enrollment($other, $course, '2026-12-01 00:00:00', 'completed');
        $this->actingAs($other)->get(route('course.completed', $course->slug))->assertRedirect(route('courses.show', $course->slug));
        $this->assertSame(1, Certificate::count());
    }

    // ------------------------------------------------------------ Pembelian ulang tidak ditolak "sudah terdaftar"

    public function test_peserta_yang_habis_bisa_membuka_checkout_lagi_sedangkan_yang_aktif_diarahkan_ke_kelas(): void
    {
        // Gateway dipalsukan: pemanggilan Snap sungguhan gagal di lingkungan uji (ditolak atau tak terjangkau), lalu Transaction
        // dihapus. Hanya requestSnapToken yang dipalsukan; pembuatan Transaction, aturan jendela perpanjangan, dan redirect tetap kode asli.
        $this->fakeSnap();

        $expired = $this->makeUser('student');
        $active = $this->makeUser('student');
        $course = $this->course();
        $this->enrollment($expired, $course, '2026-12-01 00:00:00');
        $this->enrollment($active, $course, '2027-12-01 00:00:00');

        $this->actingAs($active)->get(route('checkout.show', $course->slug))->assertRedirect(route('classroom.show', $course->slug));

        $response = $this->actingAs($expired)->get(route('checkout.show', $course->slug));
        $this->assertStringNotContainsString(route('classroom.show', $course->slug), (string) $response->headers->get('Location'));
        $this->assertSame(1, Transaction::where('user_id', $expired->id)->where('course_id', $course->id)->count());
    }

    public function test_halaman_program_menawarkan_perpanjangan_bagi_yang_habis_dan_lanjut_belajar_bagi_yang_aktif(): void
    {
        $expired = $this->makeUser('student');
        $active = $this->makeUser('student');
        $course = $this->course();
        $this->enrollment($expired, $course, '2026-12-10 05:00:00');
        $this->enrollment($active, $course, '2027-12-01 00:00:00');

        $html = $this->actingAs($expired)->get(route('courses.show', $course->slug))->assertOk()->getContent();
        $this->assertStringContainsString('data-access-expired', $html);
        $this->assertStringContainsString('10 Desember 2026', $html);
        $this->assertStringContainsString('Perpanjang Akses', $html);
        $this->assertStringNotContainsString('data-enrolled', $html);

        $html = $this->actingAs($active)->get(route('courses.show', $course->slug))->getContent();
        $this->assertStringContainsString('data-enrolled', $html);
        $this->assertStringNotContainsString('data-access-expired', $html);

        // Pengunjung biasa tidak melihat perpanjangan.
        auth()->logout();
        $this->assertStringNotContainsString('Perpanjang Akses', $this->get(route('courses.show', $course->slug))->getContent());
    }

    // ------------------------------------------------------------ Tampilan

    public function test_dasbor_tetap_menampilkan_kelas_habis_dengan_tombol_perpanjang_dan_sertifikatnya(): void
    {
        $user = $this->makeUser('student');
        $expired = $this->course(['slug' => 'dasbor-habis', 'title' => 'Kelas Habis']);
        $running = $this->course(['slug' => 'dasbor-aktif', 'title' => 'Kelas Aktif']);
        $done = $this->course(['slug' => 'dasbor-selesai', 'title' => 'Kelas Selesai']);
        $this->enrollment($user, $expired, '2026-12-10 05:00:00');
        $this->enrollment($user, $running, '2027-05-04 05:00:00');
        $this->enrollment($user, $done, '2026-11-01 00:00:00', 'completed');
        Certificate::create(['user_id' => $user->id, 'course_id' => $done->id, 'certificate_code' => 'LMS-2026-00088', 'uuid' => (string) Str::uuid(), 'status' => 'published', 'issued_at' => now()->subMonth()]);

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $html = \Livewire\Livewire::actingAs($user)->test(\App\Livewire\User\Dashboard::class)->html();

        $this->assertStringContainsString('Kelas Habis', $html);
        $this->assertStringContainsString('Masa akses berakhir pada', $html);
        $this->assertStringContainsString('10 Desember 2026', $html);
        $this->assertStringContainsString(route('checkout.show', $expired->slug), $html);
        $this->assertStringContainsString('data-renew-access', $html);
        $this->assertStringContainsString('Akses berlaku s.d.', $html);
        $this->assertStringContainsString('4 Mei 2027', $html);
        $this->assertStringContainsString('Kelas Selesai', $html);
        $this->assertStringContainsString('Sertifikat tetap bisa dibuka', $html);
    }

    public function test_layar_sukses_menampilkan_akses_berlaku_sampai_hanya_bila_ada_batas(): void
    {
        $user = $this->makeUser('student');
        $limited = $this->course(['slug' => 'sukses-berbatas']);
        $unlimited = $this->course(['slug' => 'sukses-tanpa-batas', 'access_duration_days' => null]);
        foreach ([$limited, $unlimited] as $course) {
            $this->settle($trx = $this->paid($user, $course));
            ${'trx'.$course->id} = $trx;
        }

        $html = $this->actingAs($user)->get(route('checkout.success', ${'trx'.$limited->id}->code))->assertOk()->getContent();
        $this->assertStringContainsString('Akses berlaku s.d.', $html);
        $this->assertStringContainsString('21 Desember 2027', $html);

        $this->assertStringNotContainsString('Akses berlaku s.d.', $this->actingAs($user)->get(route('checkout.success', ${'trx'.$unlimited->id}->code))->getContent());
    }

    public function test_pernyataan_masa_akses_di_halaman_program_mengikuti_durasi_kursus(): void
    {
        $this->assertSame('12 bulan', ProgramClaims::accessDuration($this->course(['slug' => 'klaim-365'])));
        $this->assertSame('tanpa batas waktu', ProgramClaims::accessDuration($this->course(['slug' => 'klaim-null', 'access_duration_days' => null])));
        $this->assertSame('3 bulan', ProgramClaims::accessDuration($this->course(['slug' => 'klaim-90', 'access_duration_days' => 90])));
    }

    // ------------------------------------------------------------ Pengingat 30 hari

    private function expiring(string $expiresAt, string $status = 'active'): Enrollment
    {
        return $this->enrollment($this->makeUser('student'), $this->course(['slug' => 'ing-'.Str::random(6)]), $expiresAt, $status);
    }

    public function test_pengingat_hanya_untuk_akses_yang_berakhir_dalam_30_hari_dan_idempoten(): void
    {
        $soon = $this->expiring('2027-01-05 00:00:00');            // 15 hari lagi
        $edge = $this->expiring('2027-01-20 10:00:00');            // tepat 30 hari lagi
        $far = $this->expiring('2027-03-01 00:00:00');
        $expired = $this->expiring('2026-12-01 00:00:00');
        $cancelled = $this->expiring('2027-01-05 00:00:00', 'cancelled');
        $unlimited = $this->enrollment($this->makeUser('student'), $this->course(['slug' => 'ing-null']), null);

        $this->artisan('enrollments:remind-expiring')->assertSuccessful();

        Notification::assertSentTo($soon->user, ExpiringAccessReminderNotification::class);
        Notification::assertSentTo($edge->user, ExpiringAccessReminderNotification::class);
        foreach ([$far, $expired, $cancelled, $unlimited] as $skipped) {
            Notification::assertNotSentTo($skipped->user, ExpiringAccessReminderNotification::class);
        }
        $this->assertEquals($soon->expires_at, $soon->fresh()->expiry_reminded_for);

        // Menjalankan lagi: tidak mengirim ulang.
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        Notification::assertSentToTimes($soon->user, ExpiringAccessReminderNotification::class, 1);
    }

    public function test_pengingat_boleh_terkirim_lagi_untuk_masa_akses_berikutnya_setelah_perpanjangan(): void
    {
        $enrollment = $this->expiring('2027-01-05 00:00:00');
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();

        Enrollment::grantByPurchase($enrollment->user_id, $enrollment->course_id);          // diperpanjang 365 hari dari 5 Jan 2027
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        Notification::assertSentToTimes($enrollment->user, ExpiringAccessReminderNotification::class, 1);   // belum waktunya

        Carbon::setTestNow(Carbon::parse('2027-12-20 00:00:00'));                            // 30 hari sebelum 5 Jan 2028
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        Notification::assertSentToTimes($enrollment->user, ExpiringAccessReminderNotification::class, 2);
    }

    public function test_pengingat_dry_run_tidak_menulis_apa_pun_dan_batas_per_eksekusi_berlaku(): void
    {
        $a = $this->expiring('2027-01-05 00:00:00');
        $b = $this->expiring('2027-01-06 00:00:00');
        $c = $this->expiring('2027-01-07 00:00:00');

        $this->artisan('enrollments:remind-expiring', ['--dry-run' => true])->expectsOutputToContain('Memenuhi syarat           : 3')->assertSuccessful();
        Notification::assertNothingSent();
        $this->assertNull($a->fresh()->expiry_reminded_for);

        $this->artisan('enrollments:remind-expiring', ['--limit' => 2])->expectsOutputToContain('sisa 1')->assertSuccessful();
        Notification::assertSentTimes(ExpiringAccessReminderNotification::class, 2);
        $this->assertNull($c->fresh()->expiry_reminded_for);          // yang di luar batas belum diklaim

        $this->artisan('enrollments:remind-expiring', ['--limit' => 2])->assertSuccessful();
        Notification::assertSentTimes(ExpiringAccessReminderNotification::class, 3);
    }

    public function test_pengingat_menolak_batas_tidak_sah_dan_isi_email_jujur(): void
    {
        $this->artisan('enrollments:remind-expiring', ['--limit' => '0'])->assertFailed();
        $this->artisan('enrollments:remind-expiring', ['--days' => 'x'])->assertFailed();

        $enrollment = $this->expiring('2027-01-05 00:00:00');
        $mail = (new ExpiringAccessReminderNotification($enrollment->load('course')))->toMail($enrollment->user);
        $html = (string) $mail->render();

        $this->assertStringContainsString('5 Januari 2027', $html);
        $this->assertStringContainsString('sertifikat', $html);
        $this->assertStringContainsString(route('courses.show', $enrollment->course->slug), $html);
        $this->assertSame('access_expiring', (new ExpiringAccessReminderNotification($enrollment))->toArray($enrollment->user)['type']);
    }

    public function test_pengingat_belajar_dan_tugas_akhir_lama_tidak_menyasar_peserta_yang_akses_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course(['submission_enabled' => true]);
        $this->enrollment($user, $course, '2026-12-01 00:00:00');
        $this->enrollment($this->makeUser('student'), $course, '2027-12-01 00:00:00');

        $this->artisan('notifications:send-reminders', ['--dry-run' => true])->assertSuccessful();

        $candidates = fn (string $method) => (new \ReflectionMethod(\App\Console\Commands\SendReminderNotifications::class, $method));
        $command = app(\App\Console\Commands\SendReminderNotifications::class);
        $learning = $candidates('learningCandidates')->invoke($command, 1, false);
        $assignment = $candidates('assignmentCandidates')->invoke($command, 1);

        foreach ([$learning, $assignment] as $list) {
            $this->assertNotContains($user->id, array_map(fn ($c) => $c['user']->id, $list));
        }
    }

    // ------------------------------------------------------------ Struktur data

    public function test_kolom_baru_aditif_nullable_dan_tidak_ada_data_yang_diisi_migrasi(): void
    {
        $this->assertTrue(Schema::hasColumn('enrollments', 'expires_at'));
        $this->assertTrue(Schema::hasColumn('enrollments', 'expiry_reminded_for'));
        $this->assertTrue(Schema::hasColumn('courses', 'access_duration_days'));

        // Baris yang dibuat tanpa menyebut kolom baru (seperti semua baris lama): NULL.
        $user = $this->makeUser('student');
        $course = $this->makeCourse(null, ['access_duration_days' => null, 'slug' => 'tanpa-kolom']);
        \Illuminate\Support\Facades\DB::table('enrollments')->insert(['user_id' => $user->id, 'course_id' => $course->id, 'status' => 'active', 'enrolled_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $row = Enrollment::firstOrFail();
        $this->assertNull($row->expires_at);
        $this->assertNull($row->expiry_reminded_for);
        $this->assertNull($course->fresh()->access_duration_days);
        $this->assertTrue($row->hasAccess());
    }

    public function test_tidak_ada_pemeriksaan_akses_mentah_di_luar_model_enrollment(): void
    {
        // Setiap titik akses harus lewat scope (grantsAccess/enrolled) agar masa akses ikut diperiksa. Pola lama
        // whereIn('status', ['active','completed']) di luar model Enrollment dilarang.
        $violations = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'))) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php' || str_ends_with($file->getPathname(), 'Models/Enrollment.php')) {
                continue;
            }

            if (preg_match("/status['\"]\\s*,\\s*\\[\\s*['\"]active['\"]\\s*,\\s*['\"]completed['\"]\\s*\\]/", (string) file_get_contents($file->getPathname())) === 1) {
                $violations[] = str_replace(base_path().'/', '', $file->getPathname());
            }
        }

        $this->assertSame([], $violations, "Pemeriksaan akses mentah (tanpa masa akses):\n".implode("\n", $violations));
    }
}
