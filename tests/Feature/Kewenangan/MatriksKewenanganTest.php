<?php

namespace Tests\Feature\Kewenangan;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\CourseGradeViewer;
use App\Livewire\Admin\CourseManager;
use App\Livewire\Admin\LessonSubmissionManager;
use App\Livewire\Admin\PostTestManager;
use App\Livewire\Admin\PreTestManager;
use App\Livewire\Admin\QuestionManager;
use App\Livewire\Admin\SubmissionManager;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PostTest;
use App\Models\PostTestQuestion;
use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-13a (instruksi L-13 butir 5.1): matriks kewenangan bagian 2 sebagai tes berdata, setiap baris x setiap peran.
 *
 * Aktor: tamu, peserta, instruktur pemilik, instruktur LAIN, dan admin. Kolom Superadmin dilengkapi di L-13b: superadmin selalu
 * juga memegang peran admin (instruksi 3.2), jadi aktor admin mewakilinya untuk baris yang tidak menyangkut akun.
 *
 * Dua bagian: (1) rute halaman (200/302/403); (2) aksi Livewire penting. Komponen dimuat oleh admin lalu pengguna uji mengambil
 * alih snapshot-nya, seperti klien jahat yang memegang snapshot (snapshot tidak kedaluwarsa dan tidak terikat pengguna). Tes
 * HTTP nyata ke /livewire/update ada di PesertaTanpaAksesAdminTest dan KategoriAdminSajaTest.
 */
class MatriksKewenanganTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAktor();
    }

    // ------------------------------------------------------------------ 1. rute halaman

    /** @return array<string, array{0: string, 1: ?string, 2: string, 3: int}> */
    public static function barisRute(): array
    {
        $adminSaja = ['tamu' => 302, 'peserta' => 403, 'instruktur_pemilik' => 403, 'instruktur_lain' => 403, 'admin' => 200];
        $staf = ['tamu' => 302, 'peserta' => 403, 'instruktur_pemilik' => 200, 'instruktur_lain' => 200, 'admin' => 200];
        $kursusSendiri = ['tamu' => 302, 'peserta' => 403, 'instruktur_pemilik' => 200, 'instruktur_lain' => 403, 'admin' => 200];

        $baris = [
            // Masuk panel (panel.masuk) dan daftar kursus (kursus.lihat-daftar): instruktur boleh, peserta tidak.
            'admin.dashboard' => [null, $staf],
            'admin.courses.index' => [null, $staf],
            // Satu kursus: hanya admin dan pemilik (kursus.ubah-info, kursus.kelola-isi, kursus.nilai-peserta).
            'admin.courses.edit' => ['kursus', $kursusSendiri],
            'admin.courses.curriculum' => ['kursus', $kursusSendiri],
            'admin.courses.pre-test' => ['kursus', $kursusSendiri],
            'admin.courses.post-test' => ['kursus', $kursusSendiri],
            'admin.courses.submissions' => ['kursus', $kursusSendiri],
            'admin.courses.grades' => ['kursus', $kursusSendiri],
            'admin.lessons.questions' => ['pelajaran', $kursusSendiri],
            // Kategori (kategori.kelola): instruktur tidak boleh (instruksi 3.5).
            'admin.categories.index' => [null, $adminSaja],
            // Belakang layar admin: tidak berubah (admin saja).
            'admin.users.index' => [null, $adminSaja],
            'admin.enrollments.index' => [null, $adminSaja],
            'admin.alumni-codes.index' => [null, $adminSaja],
            'admin.promo-codes.index' => [null, $adminSaja],
            'admin.help.categories' => [null, $adminSaja],
            'admin.help.articles' => [null, $adminSaja],
            'admin.transactions.index' => [null, $adminSaja],
            'admin.transactions.export' => [null, $adminSaja],
            'admin.fms-outbox.index' => [null, $adminSaja],
            'admin.inhouse-requests.index' => [null, $adminSaja],
            'admin.inhouse-requests.export' => [null, $adminSaja],
        ];

        $kasus = [];
        foreach ($baris as $rute => [$parameter, $harapan]) {
            foreach (self::AKTOR as $aktor) {
                $kasus["{$rute} / {$aktor}"] = [$rute, $parameter, $aktor, $harapan[$aktor]];
            }
        }

        return $kasus;
    }

    #[DataProvider('barisRute')]
    public function test_rute_halaman_sesuai_matriks(string $rute, ?string $parameter, string $aktor, int $status): void
    {
        $pelajaran = $this->makeQuizLesson($this->kursus, 1);
        $parameterRute = match ($parameter) {
            'kursus' => ['course' => $this->kursus],
            'pelajaran' => ['lesson' => $pelajaran],
            default => [],
        };

        $this->bertindakSebagai($this->aktorUntuk($aktor));

        $this->get(route($rute, $parameterRute))->assertStatus($status);
    }

    // ------------------------------------------------------------------ 2. aksi Livewire

    /** @return array<string, array{0: string, 1: string, 2: bool}> aksi, aktor, diizinkan */
    public static function barisAksi(): array
    {
        // aksi => aktor yang diizinkan. Semua aktor lain wajib 403 dan tanpa efek samping.
        $adminSaja = ['admin'];
        $adminDanPemilik = ['instruktur_pemilik', 'admin'];

        $aksi = [
            'CourseManager::create' => $adminSaja,
            'CourseManager::store (kursus baru)' => $adminSaja,
            'CourseManager::store (ubah kursus)' => $adminDanPemilik,
            'CourseManager::edit' => $adminDanPemilik,
            'CourseManager::toggleStatus' => $adminSaja,
            'CourseManager::delete' => $adminSaja,
            'CourseManager::viewStudents' => $adminDanPemilik,
            'CourseEdit::update' => $adminDanPemilik,
            'CourseCurriculum::saveModule' => $adminDanPemilik,
            'CourseCurriculum::deleteModule' => $adminDanPemilik,
            'CourseCurriculum::deleteLesson' => $adminDanPemilik,
            'PreTestManager::deleteQuestion' => $adminDanPemilik,
            'PostTestManager::deleteQuestion' => $adminDanPemilik,
            'QuestionManager::deleteQuestion' => $adminDanPemilik,
            'SubmissionManager::openGradingModal' => $adminDanPemilik,
            'LessonSubmissionManager::openGradingModal' => $adminDanPemilik,
            'CourseGradeViewer::recalculateAll' => $adminDanPemilik,
        ];

        $kasus = [];
        foreach ($aksi as $nama => $diizinkan) {
            foreach (['peserta', 'instruktur_pemilik', 'instruktur_lain', 'admin'] as $aktor) {
                $kasus["{$nama} / {$aktor}"] = [$nama, $aktor, in_array($aktor, $diizinkan, true)];
            }
        }

        return $kasus;
    }

    #[DataProvider('barisAksi')]
    public function test_aksi_livewire_sesuai_matriks(string $aksi, string $aktor, bool $diizinkan): void
    {
        // Persiapan dilakukan admin (pemuat sah) di dalam jalankanAksi(); hitungan baris diambil SETELAH persiapan.
        [$status, $efek, $barisSebelum, $barisSesudah] = $this->jalankanAksi($aksi, $aktor);

        if ($diizinkan) {
            $this->assertSame(200, $status, "{$aksi} oleh {$aktor} seharusnya diizinkan");
            $this->assertTrue($efek, "{$aksi} oleh {$aktor} seharusnya berefek");
        } else {
            $this->assertSame(403, $status, "{$aksi} oleh {$aktor} seharusnya 403");
            $this->assertFalse($efek, "{$aksi} oleh {$aktor} yang ditolak tidak boleh berefek");
            $this->assertSame($barisSebelum, $barisSesudah, "{$aksi} oleh {$aktor} yang ditolak tidak boleh mengubah data apa pun");
        }
    }

    /**
     * Muat komponen sebagai admin (pemuat sah), ganti pengguna menjadi $aktor, panggil aksi.
     *
     * @return array{0: int, 1: bool, 2: array<string, int>, 3: array<string, int>} status, efek terjadi, hitungan baris sebelum dan sesudah
     */
    private function jalankanAksi(string $aksi, string $aktor): array
    {
        $kursus = $this->kursus;
        $muat = fn (string $kelas, array $parameter = []) => Livewire::actingAs($this->admin)->test($kelas, $parameter);
        $pengguna = $this->aktorUntuk($aktor);

        // Setiap skenario menyiapkan komponen dan data, mengembalikan [komponen, closure aksi, closure efek].
        switch ($aksi) {
            case 'CourseManager::create':
                $c = $muat(CourseManager::class);
                $panggil = fn () => $c->call('create');
                $efek = fn ($hasil) => $hasil->get('isOpen') === true;
                break;

            case 'CourseManager::store (kursus baru)':
                $c = $muat(CourseManager::class)->call('create')
                    ->set('title', 'Kursus Baru Matriks')->set('category_id', Category::factory()->create()->id)
                    ->set('instructor_id', $this->pemilik->id)->set('description', 'Deskripsi yang cukup panjang')->set('price', 0);
                $panggil = fn () => $c->call('store');
                $efek = fn () => Course::where('title', 'Kursus Baru Matriks')->exists();
                break;

            case 'CourseManager::store (ubah kursus)':
                $c = $muat(CourseManager::class)->call('edit', $kursus->id)->set('description', 'Deskripsi diubah oleh aktor uji');
                $panggil = fn () => $c->call('store');
                $efek = fn () => $kursus->fresh()->description === 'Deskripsi diubah oleh aktor uji';
                break;

            case 'CourseManager::edit':
                $c = $muat(CourseManager::class);
                $panggil = fn () => $c->call('edit', $kursus->id);
                $efek = fn ($hasil) => $hasil->get('courseId') === $kursus->id;
                break;

            case 'CourseManager::toggleStatus':
                $c = $muat(CourseManager::class);
                $panggil = fn () => $c->call('toggleStatus', $kursus->id);
                $efek = fn () => $kursus->fresh()->status === 'published';
                break;

            case 'CourseManager::delete':
                $c = $muat(CourseManager::class);
                $panggil = fn () => $c->call('delete', $kursus->id);
                $efek = fn () => ! Course::whereKey($kursus->id)->exists();
                break;

            case 'CourseManager::viewStudents':
                $c = $muat(CourseManager::class);
                $panggil = fn () => $c->call('viewStudents', $kursus->id);
                $efek = fn ($hasil) => $hasil->get('showStudentsModal') === true;
                break;

            case 'CourseEdit::update':
                $c = $muat(CourseEdit::class, ['course' => $kursus])->set('description', 'Deskripsi diubah oleh aktor uji');
                $panggil = fn () => $c->call('update');
                $efek = fn () => $kursus->fresh()->description === 'Deskripsi diubah oleh aktor uji';
                break;

            case 'CourseCurriculum::saveModule':
                $c = $muat(CourseCurriculum::class, ['course' => $kursus])->call('openModuleModal')->set('moduleTitle', 'Modul Matriks');
                $panggil = fn () => $c->call('saveModule');
                $efek = fn () => CourseModule::where('course_id', $kursus->id)->where('title', 'Modul Matriks')->exists();
                break;

            case 'CourseCurriculum::deleteModule':
                $modul = CourseModule::factory()->create(['course_id' => $kursus->id, 'title' => 'Modul Kosong']);
                $c = $muat(CourseCurriculum::class, ['course' => $kursus]);
                $panggil = fn () => $c->call('deleteModule', $modul->id);
                $efek = fn () => ! CourseModule::whereKey($modul->id)->exists();
                break;

            case 'CourseCurriculum::deleteLesson':
                $modul = CourseModule::factory()->create(['course_id' => $kursus->id, 'title' => 'Modul Teks']);
                $pelajaran = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'text', 'content' => 'Isi', 'order' => 1]);
                $c = $muat(CourseCurriculum::class, ['course' => $kursus]);
                $panggil = fn () => $c->call('deleteLesson', $pelajaran->id);
                $efek = fn () => ! Lesson::whereKey($pelajaran->id)->exists();
                break;

            case 'PreTestManager::deleteQuestion':
                $soal = $this->makeTest($kursus, 'pre_test', 2)->questions()->first();
                $c = $muat(PreTestManager::class, ['course' => $kursus]);
                $panggil = fn () => $c->call('deleteQuestion', $soal->id);
                $efek = fn () => ! PostTestQuestion::whereKey($soal->id)->exists();
                break;

            case 'PostTestManager::deleteQuestion':
                $soal = $this->makeTest($kursus, 'post_test', 2)->questions()->first();
                $c = $muat(PostTestManager::class, ['course' => $kursus]);
                $panggil = fn () => $c->call('deleteQuestion', $soal->id);
                $efek = fn () => ! PostTestQuestion::whereKey($soal->id)->exists();
                break;

            case 'QuestionManager::deleteQuestion':
                $kuis = $this->makeQuizLesson($kursus, 2);
                $soal = $kuis->questions()->first();
                $c = $muat(QuestionManager::class, ['lesson' => $kuis]);
                $panggil = fn () => $c->call('deleteQuestion', $soal->id);
                $efek = fn () => ! Question::whereKey($soal->id)->exists();
                break;

            case 'SubmissionManager::openGradingModal':
                $id = DB::table('submissions')->insertGetId([
                    'user_id' => $this->peserta->id, 'course_id' => $kursus->id, 'file_path' => 'submissions/a.pdf', 'file_name' => 'a.pdf',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $c = $muat(SubmissionManager::class, ['course' => $kursus]);
                $panggil = fn () => $c->call('openGradingModal', $id);
                $efek = fn ($hasil) => $hasil->get('showGradingModal') === true;
                break;

            case 'LessonSubmissionManager::openGradingModal':
                $modul = CourseModule::factory()->create(['course_id' => $kursus->id, 'title' => 'Modul Tugas']);
                $tugas = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'task', 'content' => 'Kerjakan', 'order' => 1]);
                $id = DB::table('lesson_task_submissions')->insertGetId([
                    'user_id' => $this->peserta->id, 'lesson_id' => $tugas->id, 'file_path' => 'tugas/a.pdf', 'file_name' => 'a.pdf',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $c = $muat(LessonSubmissionManager::class, ['course' => $kursus]);
                $panggil = fn () => $c->call('openGradingModal', $id);
                $efek = fn ($hasil) => $hasil->get('showGradingModal') === true;
                break;

            case 'CourseGradeViewer::recalculateAll':
                $c = $muat(CourseGradeViewer::class, ['course' => $kursus]);
                $panggil = fn () => $c->call('recalculateAll');
                $efek = fn () => true; // tanpa peserta tidak ada baris nilai yang berubah; yang diukur: diizinkan (200) atau 403
                break;

            default:
                $this->fail("Aksi tidak dikenal: {$aksi}");
        }

        $sebelum = $this->hitungBaris();
        $this->bertindakSebagai($pengguna);

        $hasil = null;
        $status = $this->statusOf(function () use ($panggil, &$hasil) {
            return $hasil = $panggil();
        });

        $sesudah = $this->hitungBaris();

        return [$status, $status === 200 && (bool) $efek($hasil), $sebelum, $sesudah];
    }

    // ------------------------------------------------------------------ 3. kolom admin di CourseEdit

    public function test_instruktur_pemilik_tidak_bisa_mengubah_kolom_admin_lewat_permintaan_yang_dipalsukan(): void
    {
        $kursus = $this->makeCourse($this->pemilik, [
            'title' => 'Kursus Terbit', 'slug' => 'kursus-terbit', 'status' => 'published', 'price' => 500000,
            'fms_product_code' => 'EL-ASLI', 'access_duration_days' => 365,
        ]);

        // Pemilik memalsukan semua kolom keputusan admin lewat payload; Livewire menerima nilainya tetapi server mengabaikannya.
        Livewire::actingAs($this->pemilik)->test(CourseEdit::class, ['course' => $kursus])
            ->set('description', 'Deskripsi sah yang diubah pemilik')
            ->set('price', 1)->set('status', 'draft')->set('fms_product_code', 'EL-PALSU')->set('access_duration_days', 1)
            ->set('alumni_discount_percent', 99)->set('certification_price_label', 'PALSU')
            ->call('update')->assertHasNoErrors();

        $kursus = $kursus->fresh();
        $this->assertSame('Deskripsi sah yang diubah pemilik', $kursus->description);
        $this->assertSame('published', $kursus->status);
        $this->assertSame(500000, (int) $kursus->price);
        $this->assertSame('EL-ASLI', $kursus->fms_product_code);
        $this->assertSame(365, (int) $kursus->access_duration_days);
        $this->assertNull($kursus->alumni_discount_percent);
        $this->assertNull($kursus->certification_price_label);
    }

    public function test_instruktur_pemilik_masih_boleh_mengusulkan_harga_selama_kursus_draf(): void
    {
        Livewire::actingAs($this->pemilik)->test(CourseEdit::class, ['course' => $this->kursus])
            ->set('price', 250000)->call('update')->assertHasNoErrors();

        $this->assertSame(250000, (int) $this->kursus->fresh()->price);
        $this->assertSame('draft', $this->kursus->fresh()->status);
    }

    public function test_admin_mengubah_kolom_admin_di_course_edit(): void
    {
        Livewire::actingAs($this->admin)->test(CourseEdit::class, ['course' => $this->kursus])
            ->set('price', 777000)->set('status', 'published')->set('fms_product_code', 'el-baru')->set('access_duration_days', 90)
            ->call('update')->assertHasNoErrors();

        $kursus = $this->kursus->fresh();
        $this->assertSame(777000, (int) $kursus->price);
        $this->assertSame('published', $kursus->status);
        $this->assertSame('EL-BARU', $kursus->fms_product_code);
        $this->assertSame(90, (int) $kursus->access_duration_days);
    }

    // ------------------------------------------------------------------ 4. batas percobaan Post-Test (BNSP): hanya admin

    public function test_batas_percobaan_post_test_hanya_admin(): void
    {
        PostTest::create([
            'course_id' => $this->kursus->id, 'type' => 'post_test', 'title' => 'Post-Test', 'allow_retry' => true, 'max_attempts' => 2,
            'passing_score' => 60, 'shuffle_questions' => false, 'shuffle_options' => false, 'is_active' => true,
        ]);

        Livewire::actingAs($this->pemilik)->test(PostTestManager::class, ['course' => $this->kursus])
            ->set('max_attempts', 5)->call('savePostTest')->assertHasNoErrors();
        $this->assertSame(2, (int) PostTest::where('course_id', $this->kursus->id)->value('max_attempts'), 'pemilik tidak bisa mengubah batas percobaan');

        Livewire::actingAs($this->admin)->test(PostTestManager::class, ['course' => $this->kursus])
            ->set('max_attempts', 5)->call('savePostTest')->assertHasNoErrors();
        $this->assertSame(5, (int) PostTest::where('course_id', $this->kursus->id)->value('max_attempts'), 'admin bisa mengubah batas percobaan');
    }
}
