<?php

namespace Tests\Feature;

use App\Livewire\User\Dashboard;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use App\Notifications\ExpiringAccessReminderNotification;
use App\Notifications\NewEnrollmentNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-9: tanggal masa akses di semua tampilan peserta harus HARI KALENDER WIB, bukan hari kalender UTC.
 *
 * `enrollments.expires_at` disimpan UTC. Tes L-9 lain memakai waktu 10.00 UTC (17.00 WIB), jadi hari kalender UTC dan WIB selalu sama
 * dan zona waktu yang salah tidak terlihat. Di produksi, peserta yang batasnya jatuh pada 17.00-24.00 UTC melihat tanggal KEMARIN bila
 * tampilan lupa menggeser ke WIB. Berkas ini memakai batas 2027-01-10 17.30 UTC = 11 Januari 2027 00.30 WIB (hari berbeda) di
 * setiap tempat yang menampilkan tanggal: dasbor (jendela, habis, program selesai bersertifikat), halaman kelas, pesan kelas terkunci,
 * halaman program (jendela dan habis), notifikasi database pengingat, dan kemurnian `NewEnrollmentNotification::accessLine`.
 * (Email pendaftaran dan email pengingat pada batas hari WIB sudah dikunci di EmailPendaftaranMasaAksesTest dan tes pengingat E17.)
 */
class TanggalMasaAksesHariWibTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    /** 11 Januari 2027 00.30 WIB; hari kalender UTC-nya masih 10 Januari. */
    private const BATAS_UTC = '2027-01-10 17:30:00';

    private const DI_JENDELA = '2026-12-21 10:00:00';

    private const SUDAH_HABIS = '2027-01-12 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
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

    // ---------------------------------------------------------------- pembantu

    private function kursus(): Course
    {
        $course = $this->makeCourse(null, ['title' => 'Kelas Hari WIB', 'slug' => 'kelas-hari-wib', 'price' => 299000, 'access_duration_days' => 365]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'video-1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    /** @return array{0: User, 1: Enrollment} peserta dengan batas akses tepat BATAS_UTC (teks kolom mentah, tanpa cast). */
    private function peserta(Course $course, string $status = 'active'): array
    {
        $user = $this->makeUser('student');
        $enrollment = $this->enroll($user, $course, $status);
        DB::table('enrollments')->where('id', $enrollment->id)->update(['expires_at' => self::BATAS_UTC]);

        return [$user, Enrollment::with('course')->findOrFail($enrollment->id)];
    }

    private function teks(string $html): string
    {
        return preg_replace('/\s+/', ' ', $html);
    }

    private function lamanKelas(User $user, Course $course): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->get(route('classroom.show', [$course->slug, $course->lessons()->firstOrFail()->slug]));
    }

    // ---------------------------------------------------------------- dasbor

    public function test_dasbor_di_jendela_menulis_hari_wib_bukan_hari_utc(): void
    {
        Carbon::setTestNow(self::DI_JENDELA);
        [$user] = $this->peserta($this->kursus());

        $dasbor = $this->teks(Livewire::actingAs($user)->test(Dashboard::class)->html());

        $this->assertStringContainsString('Akses berlaku s.d. 11 Januari 2027', $dasbor);
        $this->assertStringNotContainsString('10 Januari 2027', $dasbor);
    }

    public function test_dasbor_sesudah_habis_menulis_hari_wib_bukan_hari_utc(): void
    {
        Carbon::setTestNow(self::SUDAH_HABIS);
        [$user] = $this->peserta($this->kursus());

        $dasbor = $this->teks(Livewire::actingAs($user)->test(Dashboard::class)->html());

        $this->assertStringContainsString('Masa akses berakhir pada 11 Januari 2027', $dasbor);
        $this->assertStringNotContainsString('10 Januari 2027', $dasbor);
    }

    public function test_dasbor_program_selesai_dengan_sertifikat_menulis_hari_wib_bukan_hari_utc(): void
    {
        Carbon::setTestNow(self::SUDAH_HABIS);
        $course = $this->kursus();
        [$user] = $this->peserta($course, 'completed');
        Certificate::create([
            'user_id' => $user->id, 'course_id' => $course->id, 'certificate_code' => 'LMS-2026-00099', 'uuid' => (string) Str::uuid(),
            'status' => 'published', 'issued_at' => now()->subMonth(),
        ]);

        $dasbor = $this->teks(Livewire::actingAs($user)->test(Dashboard::class)->html());

        $this->assertStringContainsString('Masa akses materi berakhir pada 11 Januari 2027. Sertifikat tetap bisa dibuka.', $dasbor);
        $this->assertStringNotContainsString('10 Januari 2027', $dasbor);
    }

    // ---------------------------------------------------------------- halaman kelas

    public function test_halaman_kelas_di_jendela_menulis_hari_wib_bukan_hari_utc(): void
    {
        Carbon::setTestNow(self::DI_JENDELA);
        $course = $this->kursus();
        [$user] = $this->peserta($course);

        $kelas = $this->teks($this->lamanKelas($user, $course)->assertOk()->getContent());

        $this->assertStringContainsString('Akses berlaku s.d. 11 Januari 2027', $kelas);
        $this->assertStringNotContainsString('10 Januari 2027', $kelas);
    }

    public function test_kelas_terkunci_sesudah_habis_menulis_pesan_dengan_hari_wib_bukan_hari_utc(): void
    {
        Carbon::setTestNow(self::SUDAH_HABIS);
        $course = $this->kursus();
        [$user] = $this->peserta($course);

        $this->lamanKelas($user, $course)->assertRedirect(route('courses.show', $course->slug));

        $this->assertSame('Masa akses kelas berakhir pada 11 Januari 2027. Perpanjang akses untuk melanjutkan belajar.', session('error'));
    }

    // ---------------------------------------------------------------- halaman program

    public function test_halaman_program_di_jendela_menulis_hari_wib_bukan_hari_utc(): void
    {
        Carbon::setTestNow(self::DI_JENDELA);
        $course = $this->kursus();
        [$user] = $this->peserta($course);

        $program = $this->teks($this->actingAs($user)->get(route('courses.show', $course->slug))->assertOk()->getContent());

        $this->assertStringContainsString('Akses kelas Anda berlaku sampai <strong>11 Januari 2027</strong>', $program);
        $this->assertStringNotContainsString('10 Januari 2027', $program);
    }

    public function test_halaman_program_sesudah_habis_menulis_hari_wib_bukan_hari_utc(): void
    {
        Carbon::setTestNow(self::SUDAH_HABIS);
        $course = $this->kursus();
        [$user] = $this->peserta($course);

        $program = $this->teks($this->actingAs($user)->get(route('courses.show', $course->slug))->assertOk()->getContent());

        $this->assertStringContainsString('Masa akses kelas Anda berakhir pada <strong>11 Januari 2027</strong>', $program);
        $this->assertStringNotContainsString('10 Januari 2027', $program);
    }

    // ---------------------------------------------------------------- pengingat 30 hari

    public function test_notifikasi_database_pengingat_menulis_hari_wib_bukan_hari_utc(): void
    {
        Carbon::setTestNow(self::DI_JENDELA);
        [$user, $enrollment] = $this->peserta($this->kursus());

        $pesan = (new ExpiringAccessReminderNotification($enrollment))->toArray($user)['message'];

        $this->assertStringEndsWith('akses berakhir 11 Januari 2027', $pesan);
        $this->assertStringNotContainsString('10 Januari 2027', $pesan);
    }

    // ---------------------------------------------------------------- email pendaftaran

    public function test_membangun_email_pendaftaran_tidak_mengubah_zona_waktu_expires_at_milik_enrollment(): void
    {
        Carbon::setTestNow(self::DI_JENDELA);
        [$user, $enrollment] = $this->peserta($this->kursus());
        $zonaSebelum = $enrollment->expires_at->getTimezone()->getName();

        $html = (string) (new NewEnrollmentNotification($enrollment))->toMail($user)->render();

        $this->assertStringContainsString('Akses ke semua materi kursus sampai 11 Januari 2027', $this->teks($html));
        $this->assertSame($zonaSebelum, $enrollment->expires_at->getTimezone()->getName(), 'Pembuatan email tidak boleh menggeser zona waktu objek tanggal milik enrollment.');
    }

    public function test_access_line_tidak_mengubah_zona_waktu_objek_tanggal_argumennya(): void
    {
        $tanggal = Carbon::parse('2028-12-20 17:30:00', 'UTC');

        $this->assertSame(
            'Akses ke semua materi kursus sampai 21 Desember 2028. Perpanjangan tersedia di LMS menjelang masa akses berakhir.',
            NewEnrollmentNotification::accessLine($tanggal, true)
        );
        $this->assertSame(
            'Akses ke semua materi kursus sampai 21 Desember 2028. Hubungi admin untuk perpanjangan.',
            NewEnrollmentNotification::accessLine($tanggal, false)
        );
        $this->assertSame('UTC', $tanggal->getTimezone()->getName());
        $this->assertSame('2028-12-20 17:30:00', $tanggal->format('Y-m-d H:i:s'));
    }
}
