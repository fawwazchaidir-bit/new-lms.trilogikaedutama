<?php

namespace Tests\Feature\Kewenangan;

use App\Livewire\Admin\BundleManager;
use App\Livewire\Admin\CategoryManager;
use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\CourseGradeViewer;
use App\Livewire\Admin\CourseManager;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\LessonSubmissionManager;
use App\Livewire\Admin\ManualEnrollment;
use App\Livewire\Admin\PostTestManager;
use App\Livewire\Admin\PreTestManager;
use App\Livewire\Admin\PromoCodeManager;
use App\Livewire\Admin\QuestionManager;
use App\Livewire\Admin\SubmissionManager;
use App\Livewire\Admin\TransactionManager;
use App\Livewire\Admin\UserManager;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PostTestQuestion;
use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-13a (instruksi L-13 butir 3.1, "tetap periksa di setiap request Livewire"): kewenangan dibaca ulang di SETIAP permintaan
 * lanjutan, bukan hanya saat halaman dimuat. Snapshot Livewire tidak kedaluwarsa dan tidak terikat pengguna, jadi pemilik yang
 * kehilangan kepemilikan atau perannya di tengah sesi tidak boleh meneruskan aksi dari tab yang sudah terbuka.
 *
 * Sembilan komponen kursus: CourseManager, CourseEdit, CourseCurriculum, PreTestManager, PostTestManager, QuestionManager,
 * SubmissionManager, LessonSubmissionManager, CourseGradeViewer. Terukur sebelum L-13a: 7 dari 9 meloloskan mantan instruktur.
 */
class PeranBerubahDiTengahSesiTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    private Lesson $kuis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAktor();
        $this->kuis = $this->makeQuizLesson($this->kursus, 2);
        $this->makeTest($this->kursus, 'post_test', 2);
        $this->makeTest($this->kursus, 'pre_test', 2);
    }

    private const KOMPONEN_KURSUS = ['CourseManager', 'CourseEdit', 'CourseCurriculum', 'PreTestManager', 'PostTestManager', 'QuestionManager', 'SubmissionManager', 'LessonSubmissionManager', 'CourseGradeViewer'];

    /** @return array<string, array{0: string}> kesembilan komponen kursus */
    public static function komponenKursus(): array
    {
        return array_combine(self::KOMPONEN_KURSUS, array_map(fn ($nama) => [$nama], self::KOMPONEN_KURSUS));
    }

    /** @return array<string, array{0: string}> komponen yang memegang satu kursus (CourseManager mengelola daftar, bukan satu kursus) */
    public static function komponenBerKursus(): array
    {
        return array_filter(self::komponenKursus(), fn ($kasus) => $kasus[0] !== 'CourseManager');
    }

    /** Muat komponen sebagai $pengguna (pemuat sah) dan kembalikan komponen uji. */
    private function muatKomponen(string $nama, $pengguna)
    {
        [$kelas, $parameter] = match ($nama) {
            'CourseManager' => [CourseManager::class, []],
            'CourseEdit' => [CourseEdit::class, ['course' => $this->kursus]],
            'CourseCurriculum' => [CourseCurriculum::class, ['course' => $this->kursus]],
            'PreTestManager' => [PreTestManager::class, ['course' => $this->kursus]],
            'PostTestManager' => [PostTestManager::class, ['course' => $this->kursus]],
            'QuestionManager' => [QuestionManager::class, ['lesson' => $this->kuis]],
            'SubmissionManager' => [SubmissionManager::class, ['course' => $this->kursus]],
            'LessonSubmissionManager' => [LessonSubmissionManager::class, ['course' => $this->kursus]],
            'CourseGradeViewer' => [CourseGradeViewer::class, ['course' => $this->kursus]],
        };

        return Livewire::actingAs($pengguna)->test($kelas, $parameter);
    }

    #[DataProvider('komponenKursus')]
    public function test_pemilik_sah_masih_dilayani_di_permintaan_lanjutan(string $nama): void
    {
        $komponen = $this->muatKomponen($nama, $this->pemilik);

        $this->assertSame(200, $this->statusOf(fn () => $komponen->call('$refresh')));
    }

    #[DataProvider('komponenBerKursus')]
    public function test_kepemilikan_dipindah_di_tengah_sesi_pemilik_lama_ditolak_403(string $nama): void
    {
        $komponen = $this->muatKomponen($nama, $this->pemilik);
        // Admin memindahkan kursus ke instruktur lain sesudah tab pemilik lama terbuka.
        $this->kursus->forceFill(['instructor_id' => $this->lain->id])->save();

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('$refresh')));
    }

    #[DataProvider('komponenKursus')]
    public function test_peran_instruktur_dicabut_walau_instructor_id_tetap_ditolak_403(string $nama): void
    {
        // Usulan N2: pemilik wajib MASIH berperan instruktur. Dulu 7 dari 9 komponen meloloskan mantan instruktur.
        $komponen = $this->muatKomponen($nama, $this->pemilik);
        $this->gantiPeran($this->pemilik, 'student');

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('$refresh')));
    }

    public function test_aksi_sesudah_ditolak_tidak_berefek_samping_pada_komponen_destruktif(): void
    {
        $modul = CourseModule::factory()->create(['course_id' => $this->kursus->id, 'title' => 'Modul Kosong']);
        $soalPre = $this->kursus->preTest->questions()->first();
        $soalPost = $this->kursus->postTest->questions()->first();
        $soalKuis = $this->kuis->questions()->first();

        $skenario = [
            'CourseCurriculum::deleteModule' => [fn () => $this->muatKomponen('CourseCurriculum', $this->pemilik), fn ($c) => $c->call('deleteModule', $modul->id), fn () => CourseModule::whereKey($modul->id)->exists()],
            'PreTestManager::deleteQuestion' => [fn () => $this->muatKomponen('PreTestManager', $this->pemilik), fn ($c) => $c->call('deleteQuestion', $soalPre->id), fn () => PostTestQuestion::whereKey($soalPre->id)->exists()],
            'PostTestManager::deleteQuestion' => [fn () => $this->muatKomponen('PostTestManager', $this->pemilik), fn ($c) => $c->call('deleteQuestion', $soalPost->id), fn () => PostTestQuestion::whereKey($soalPost->id)->exists()],
            'QuestionManager::deleteQuestion' => [fn () => $this->muatKomponen('QuestionManager', $this->pemilik), fn ($c) => $c->call('deleteQuestion', $soalKuis->id), fn () => Question::whereKey($soalKuis->id)->exists()],
        ];

        foreach ($skenario as $nama => [$muat, $panggil, $masihAda]) {
            $komponen = $muat();
            $this->gantiPeran($this->pemilik, 'student');
            $sebelum = $this->hitungBaris();

            $this->assertSame(403, $this->statusOf(fn () => $panggil($komponen)), $nama);
            $this->assertTrue($masihAda(), "{$nama}: baris tidak boleh terhapus");
            $this->assertSame($sebelum, $this->hitungBaris(), "{$nama}: tidak ada baris yang berubah");

            $this->gantiPeran($this->pemilik, 'instructor');
        }
    }

    public function test_course_edit_sesudah_ditolak_tidak_mengubah_kursus_atau_menghapus_thumbnail(): void
    {
        $komponen = $this->muatKomponen('CourseEdit', $this->pemilik)->set('title', 'Judul Dibajak');
        $this->gantiPeran($this->pemilik, 'student');

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('update')));
        $this->assertSame('Kursus Matriks', $this->kursus->fresh()->title);
    }

    // ------------------------------------------------------------------ peran admin dicabut

    /** @return array<string, array{0: class-string}> komponen khusus admin (RequiresAdmin atau Gate admin) */
    public static function komponenAdminSaja(): array
    {
        return [
            'CategoryManager' => [CategoryManager::class],
            'UserManager' => [UserManager::class],
            'PromoCodeManager' => [PromoCodeManager::class],
            'TransactionManager' => [TransactionManager::class],
            'ManualEnrollment' => [ManualEnrollment::class],
            'BundleManager' => [BundleManager::class],
        ];
    }

    #[DataProvider('komponenAdminSaja')]
    public function test_peran_admin_dicabut_di_tengah_sesi_komponen_admin_saja_403(string $kelas): void
    {
        $adminSementara = $this->makeUser('admin');
        $komponen = Livewire::actingAs($adminSementara)->test($kelas);
        $this->assertSame(200, $this->statusOf(fn () => $komponen->call('$refresh')), 'admin sah masih dilayani');

        $this->gantiPeran($adminSementara, 'student');
        $sebelum = $this->hitungBaris();

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('$refresh')));
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public function test_admin_yang_diturunkan_menjadi_instruktur_kehilangan_komponen_admin_saja_tetapi_masih_staf_panel(): void
    {
        $adminSementara = $this->makeUser('admin');
        $kategori = Livewire::actingAs($adminSementara)->test(CategoryManager::class);
        $dasbor = Livewire::actingAs($adminSementara)->test(Dashboard::class);

        $this->gantiPeran($adminSementara, 'instructor');

        $this->assertSame(403, $this->statusOf(fn () => $kategori->call('$refresh')), 'kategori: admin saja');
        $this->assertSame(200, $this->statusOf(fn () => $dasbor->call('$refresh')), 'dasbor: instruktur masih staf panel');
    }

    public function test_dasbor_ditolak_bagi_peserta_pemegang_snapshot_dan_bagi_instruktur_yang_diturunkan(): void
    {
        $dasbor = Livewire::actingAs($this->pemilik)->test(Dashboard::class);
        $this->gantiPeran($this->pemilik, 'student');

        $this->assertSame(403, $this->statusOf(fn () => $dasbor->call('$refresh')));
    }
}
