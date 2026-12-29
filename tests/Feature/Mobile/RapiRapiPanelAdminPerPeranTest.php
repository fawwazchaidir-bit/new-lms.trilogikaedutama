<?php

namespace Tests\Feature\Mobile;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\CourseGradeViewer;
use App\Livewire\Admin\CourseManager;
use App\Livewire\Admin\HelpCenter\ArticleManager;
use App\Livewire\Admin\LessonSubmissionManager;
use App\Models\CourseGrade;
use App\Models\CourseModule;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\Lesson;
use App\Models\LessonTaskSubmission;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Akun\BangunAkun;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\TestCase;

/**
 * Rapi-rapi (sisa audit #75, butir A1-A6), berbasis PERAN (catatan keras pemilik, L-13): perapian tampilan HP tidak boleh mengubah siapa
 * melihat apa. Aktor: tamu, peserta, instruktur pemilik, instruktur lain, admin, superadmin, admin nonaktif, superadmin nonaktif (trait BangunAkun).
 *
 * Yang dibuktikan per butir:
 *  - kode respons rute sama seperti sebelum perubahan (200 / 403 / 302 ke login);
 *  - peran yang berhak menerima kelas baru dan tombol yang sama seperti sebelumnya;
 *  - peran lain TIDAK menerima apa pun dari HTML itu: nama, email, dan nilai nyata (unik) tidak ada (assertDontSee pada nilai sebenarnya),
 *    karena data yang disembunyikan CSS tetap ada di DOM;
 *  - tidak ada pemeriksaan peran baru di Blade: kewenangan tetap Gate/Policy/middleware yang sudah ada (app/Support/Kewenangan.php tidak disentuh).
 */
class RapiRapiPanelAdminPerPeranTest extends TestCase
{
    use BangunAkun;
    use ConfiguresMidtransForTests;
    use RefreshDatabase;

    private \App\Models\Course $kursusLain;

    private \App\Models\Lesson $pelajaran;

    private User $pesertaA;

    private User $pesertaB;

    protected function setUp(): void
    {
        parent::setUp();
        // Waktu dibekukan (aturan tes proyek): tanggal hitung nilai (calculated_at = now()) tidak bergantung pada jam mesin.
        Carbon::setTestNow('2026-12-28 09:00:00');
        $this->siapkanAkun();
        $this->setUpMidtransKeys();

        $this->pelajaran = $this->makeQuizLesson($this->kursus, 1, ['title' => 'Pelajaran Rapi Unik Satu']);
        $this->kursusLain = $this->makeCourse($this->lain, ['title' => 'Kursus Milik Instruktur Lain', 'slug' => 'kursus-lain-rapi', 'status' => 'draft']);
    }

    protected function tearDown(): void
    {
        // Livewire memasang Paginator::$defaultView = 'livewire::tailwind' saat memuat komponen berpaginasi dan TIDAK mengembalikannya bila komponen
        // ditolak (403) sebelum selesai dirender. Statik itu bocor ke tes sesudahnya di proses yang sama; dikembalikan di sini.
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: int}> aktor (kunci pembantu) => kode respons rute kursus milik $pemilik */
    public static function kodeRuteKursus(): array
    {
        return [
            'tamu' => ['tamu', 302],
            'peserta' => ['peserta', 403],
            'instruktur pemilik' => ['pemilik', 200],
            'instruktur lain' => ['lain', 403],
            'admin' => ['admin', 200],
            'superadmin' => ['superadmin', 200],
            'admin nonaktif' => ['admin_nonaktif', 302],
            'superadmin nonaktif' => ['superadmin_nonaktif', 302],
        ];
    }

    private function pelaku(string $kunci): ?User
    {
        return match ($kunci) {
            'pemilik' => $this->pemilik,
            'lain' => $this->lain,
            default => $this->aktorAkun($kunci),
        };
    }

    private function buka(string $kunci, string $url): \Illuminate\Testing\TestResponse
    {
        return $this->bertindakSebagai($this->pelaku($kunci))->get($url);
    }

    /** Respons rute sesuai kode yang diharapkan; mengembalikan true bila halaman terbuka (200). */
    private function terbuka(\Illuminate\Testing\TestResponse $respons, int $kode): bool
    {
        if ($kode === 302) {
            $respons->assertRedirect();
        } else {
            $respons->assertStatus($kode);
        }

        return $kode === 200;
    }

    // ------------------------------------------------------------------ A1: daftar Kursus

    public function test_a1_daftar_kursus_memuat_min_w_0_polos_dan_hanya_data_yang_berhak(): void
    {
        $komponen = fn (User $u) => Livewire::actingAs($u)->test(CourseManager::class);

        $pemilik = $komponen($this->pemilik);
        $pemilik->assertSee('Kursus Matriks')->assertDontSee('Kursus Milik Instruktur Lain');
        $pemilik->assertSeeHtml('<div class="min-w-0 max-lg:max-w-[8rem]">')->assertDontSeeHtml('max-lg:min-w-0 max-lg:max-w-[8rem]');

        $lain = $komponen($this->lain);
        $lain->assertSee('Kursus Milik Instruktur Lain')->assertDontSee('Kursus Matriks');
        $lain->assertSeeHtml('<div class="min-w-0 max-lg:max-w-[8rem]">');

        foreach ([$this->admin, $this->superadmin] as $u) {
            $komponen($u)->assertSee('Kursus Matriks')->assertSee('Kursus Milik Instruktur Lain')
                ->assertSeeHtml('<div class="min-w-0 max-lg:max-w-[8rem]">')->assertDontSeeHtml('max-lg:min-w-0 max-lg:max-w-[8rem]');
        }
    }

    /** @return array<string, array{0: string}> */
    public static function tanpaAkses(): array
    {
        return ['peserta' => ['peserta'], 'admin nonaktif' => ['admin_nonaktif'], 'superadmin nonaktif' => ['superadmin_nonaktif']];
    }

    #[DataProvider('tanpaAkses')]
    public function test_a1_daftar_kursus_ditolak_bagi_peserta_dan_akun_nonaktif_tanpa_membocorkan_html(string $kunci): void
    {
        $this->bertindakSebagai($this->aktorAkun($kunci));

        Livewire::test(CourseManager::class)->assertForbidden();
    }

    /** @return array<string, array{0: string, 1: int, 2: bool, 3: bool}> aktor => [kode, melihat 'Kursus Matriks' (milik $pemilik), melihat kursus milik $lain] */
    public static function daftarKursusPerPeran(): array
    {
        return [
            'tamu' => ['tamu', 302, false, false],
            'peserta' => ['peserta', 403, false, false],
            'instruktur pemilik' => ['pemilik', 200, true, false],
            'instruktur lain' => ['lain', 200, false, true],
            'admin' => ['admin', 200, true, true],
            'superadmin' => ['superadmin', 200, true, true],
            'admin nonaktif' => ['admin_nonaktif', 302, false, false],
            'superadmin nonaktif' => ['superadmin_nonaktif', 302, false, false],
        ];
    }

    #[DataProvider('daftarKursusPerPeran')]
    public function test_a1_rute_daftar_kursus_memberi_kode_yang_sama_dan_judul_kursus_lain_tidak_bocor(string $kunci, int $kode, bool $lihatMatriks, bool $lihatLain): void
    {
        $respons = $this->buka($kunci, route('admin.courses.index'));
        $this->terbuka($respons, $kode);

        if ($kode !== 200) {
            $respons->assertDontSee('Kursus Matriks');
            $respons->assertDontSee('Kursus Milik Instruktur Lain');

            return;
        }

        $html = $respons->getContent();
        $this->assertSame($lihatMatriks, str_contains($html, 'Kursus Matriks'), 'Kursus Matriks');
        $this->assertSame($lihatLain, str_contains($html, 'Kursus Milik Instruktur Lain'), 'Kursus Milik Instruktur Lain');
        $this->assertStringContainsString('<div class="min-w-0 max-lg:max-w-[8rem]">', $html);
        $this->assertStringNotContainsString('max-lg:min-w-0 max-lg:max-w-[8rem]', $html);
    }

    // ------------------------------------------------------------------ A2: kontainer isi dan banner Midtrans

    /** @return array<string, array{0: string, 1: int, 2: bool}> aktor => [kode dasbor admin, melihat banner Midtrans bila konfigurasi rusak] */
    public static function dasborPerPeran(): array
    {
        return [
            'tamu' => ['tamu', 302, false],
            'peserta' => ['peserta', 403, false],
            'instruktur pemilik' => ['pemilik', 200, false],
            'instruktur lain' => ['lain', 200, false],
            'admin' => ['admin', 200, true],
            'superadmin' => ['superadmin', 200, true],
            'admin nonaktif' => ['admin_nonaktif', 302, false],
            'superadmin nonaktif' => ['superadmin_nonaktif', 302, false],
        ];
    }

    #[DataProvider('dasborPerPeran')]
    public function test_a2_kontainer_isi_berpadding_hp_dan_banner_midtrans_hanya_untuk_admin(string $kunci, int $kode, bool $lihatBanner): void
    {
        $this->breakConfig();
        $respons = $this->buka($kunci, route('admin.dashboard'));

        if (! $this->terbuka($respons, $kode)) {
            $respons->assertDontSee('data-midtrans-config-alert', false);
            $respons->assertDontSee('container mx-auto px-6', false);

            return;
        }

        $html = $respons->getContent();
        $this->assertSame(1, substr_count($html, '<div class="container mx-auto px-6 py-8 max-lg:!px-4">'), 'kontainer isi');
        $this->assertSame($lihatBanner ? 1 : 0, substr_count($html, 'data-midtrans-config-alert'), 'banner Midtrans mengikuti peran (tidak berubah)');

        if ($lihatBanner) {
            $this->assertSame(1, substr_count($html, '<div class="container mx-auto px-6 pt-6 max-lg:!px-4" data-midtrans-config-alert>'));
            $this->assertLessThan(strpos($html, 'container mx-auto px-6 py-8'), strpos($html, 'data-midtrans-config-alert'), 'banner tetap sebelum kontainer isi');
        } else {
            $this->assertStringNotContainsString('container mx-auto px-6 pt-6', $html);
        }
    }

    // ------------------------------------------------------------------ A3: tombol pelajaran di Kurikulum tampak saat fokus papan ketik

    #[DataProvider('kodeRuteKursus')]
    public function test_a3_kurikulum_tombol_pelajaran_tampak_saat_fokus_hanya_untuk_yang_berhak(string $kunci, int $kode): void
    {
        $respons = $this->buka($kunci, route('admin.courses.curriculum', $this->kursus));

        if (! $this->terbuka($respons, $kode)) {
            $respons->assertDontSee('Pelajaran Rapi Unik Satu');
            $respons->assertDontSee('Preview Lesson');
            $respons->assertDontSee('group-focus-within:opacity-100', false);

            return;
        }

        $html = $respons->getContent();
        $this->assertStringContainsString('Pelajaran Rapi Unik Satu', $html);
        foreach (['Preview Lesson', 'Edit Lesson', 'Delete Lesson'] as $judul) {
            $this->assertSame(1, substr_count($html, 'title="'.$judul.'"'), $judul);
        }
        // Satu pelajaran = tiga tombol: pasangan fokus + hover + penangkal sentuh + 44 px di bawah lg (kelas L-16d tidak berubah).
        $this->assertSame(3, substr_count($html, 'group-focus-within:opacity-100 opacity-0 group-hover:opacity-100 [@media(hover:none)]:opacity-100 max-lg:w-11 max-lg:h-11'));
        // Hapus pelajaran tetap meminta konfirmasi dan Pratinjau tetap membuka kelas di tab baru (tidak berubah).
        $this->assertStringContainsString('wire:confirm="Hapus pelajaran ini? &quot;Pelajaran Rapi Unik Satu&quot; akan dihapus."', $html);
        $this->assertStringContainsString('target="_blank"', $html);
    }

    // ------------------------------------------------------------------ A4: tombol hapus gambar artikel

    private const TOMBOL_HAPUS_GAMBAR = 'max-lg:-top-5 max-lg:-right-5 max-lg:w-11 max-lg:h-11 max-lg:z-[1]';

    private function artikelBergambar(): string
    {
        return '<p>Teks artikel uji.</p><img src="/storage/article-images/rapi-satu.webp"><img src="/storage/article-images/rapi-dua.webp">';
    }

    public function test_a4_modal_pelajaran_teks_menampilkan_tombol_hapus_gambar_44_px_hanya_bagi_yang_berhak(): void
    {
        $artikel = Lesson::create([
            'module_id' => $this->pelajaran->module_id, 'title' => 'Artikel Bergambar Rapi', 'slug' => 'artikel-bergambar-rapi', 'type' => 'text', 'order' => 2, 'duration' => 1,
            'content' => $this->artikelBergambar(),
        ]);

        foreach ([$this->pemilik, $this->admin, $this->superadmin] as $u) {
            $k = Livewire::actingAs($u)->test(CourseCurriculum::class, ['course' => $this->kursus]);
            $k->call('openLessonModal', $artikel->module_id, $artikel->id);
            $html = $k->html();

            $this->assertSame(2, substr_count($html, 'wire:click="removeArticleImage('), 'dua gambar, dua tombol');
            $this->assertSame(2, substr_count($html, self::TOMBOL_HAPUS_GAMBAR), 'kelas 44 px di kedua tombol');
            $this->assertStringNotContainsString('max-lg:z-10', substr($html, strpos($html, 'removeArticleImage')), 'z-10 akan menimpa bilah Simpan/Batal yang menempel');
            $this->assertNotFalse(strpos($html, 'modal-hp-foot', (int) strrpos($html, 'removeArticleImage')), 'bilah Simpan/Batal sesudah tombol di DOM');
            $this->assertStringContainsString('<div class="flex flex-wrap gap-2 max-lg:pt-3">', $html);
            // Aksi dan pelajaran tidak berubah: tombol hapus gambar tetap hanya membuang tag <img> (removeArticleImage), tanpa wire:confirm baru.
            $this->assertStringContainsString('wire:click="removeArticleImage(\'/storage/article-images/rapi-satu.webp\')"', $html);
        }

        // Instruktur lain ditolak sebelum satu byte pun dirender; isi artikel tidak bocor.
        Livewire::actingAs($this->lain)->test(CourseCurriculum::class, ['course' => $this->kursus])->assertForbidden();
        $this->assertStringNotContainsString('removeArticleImage', (string) Livewire::actingAs($this->pemilik)->test(CourseCurriculum::class, ['course' => $this->kursus])->html(), 'tanpa modal terbuka tidak ada tombol hapus gambar');
    }

    public function test_a4_modal_artikel_bantuan_hanya_admin_dan_superadmin(): void
    {
        $kategori = HelpCategory::create(['name' => 'Umum Rapi', 'slug' => 'umum-rapi', 'order' => 1]);
        $artikel = HelpArticle::create(['category_id' => $kategori->id, 'title' => 'Artikel Bantuan Rapi', 'slug' => 'artikel-bantuan-rapi', 'content' => $this->artikelBergambar(), 'is_published' => true]);

        foreach ([$this->admin, $this->superadmin] as $u) {
            $k = Livewire::actingAs($u)->test(ArticleManager::class)->call('edit', $artikel->id);
            $html = $k->html();

            $this->assertSame(2, substr_count($html, 'wire:click="removeArticleImage('));
            $this->assertSame(2, substr_count($html, self::TOMBOL_HAPUS_GAMBAR));
            $this->assertNotFalse(strpos($html, 'modal-hp-foot', (int) strrpos($html, 'removeArticleImage')), 'bilah Simpan/Batal sesudah tombol di DOM');
            $this->assertStringContainsString('<div class="flex flex-wrap gap-2 max-lg:pt-3">', $html);
        }

        // Pusat Bantuan = admin saja (RequiresAdmin): instruktur, peserta, dan akun nonaktif ditolak.
        foreach ([$this->pemilik, $this->lain, $this->peserta, $this->adminNonaktif, $this->superadminNonaktif] as $u) {
            Livewire::actingAs($u)->test(ArticleManager::class)->assertForbidden();
        }
    }

    // ------------------------------------------------------------------ A6: tabel Nilai, tombol Hitung Ulang per baris

    private function siapkanNilai(): void
    {
        $this->pesertaA = User::factory()->create(['name' => 'Peserta Alfa Rapi', 'email' => 'alfa.rapi@example.test']);
        $this->pesertaB = User::factory()->create(['name' => 'Peserta Beta Rahasia Rapi', 'email' => 'beta.rapi@example.test']);
        $this->pesertaA->assignRole('student');
        $this->pesertaB->assignRole('student');
        $this->enroll($this->pesertaA, $this->kursus);
        $this->enroll($this->pesertaB, $this->kursusLain);
        CourseGrade::create(['user_id' => $this->pesertaA->id, 'course_id' => $this->kursus->id, 'quiz_avg_score' => 71.3, 'post_test_score' => 72.7, 'final_score' => 83.4, 'grade' => 'Good', 'passed' => true, 'calculated_at' => now()]);
        CourseGrade::create(['user_id' => $this->pesertaB->id, 'course_id' => $this->kursusLain->id, 'quiz_avg_score' => 64.1, 'post_test_score' => 65.9, 'final_score' => 91.7, 'grade' => 'Very Good', 'passed' => true, 'calculated_at' => now()]);
    }

    #[DataProvider('kodeRuteKursus')]
    public function test_a6_tabel_nilai_memuat_tombol_hitung_ulang_44_px_hanya_bagi_yang_berhak_dan_tanpa_data_kursus_lain(string $kunci, int $kode): void
    {
        $this->siapkanNilai();
        $respons = $this->buka($kunci, route('admin.courses.grades', $this->kursus));

        if (! $this->terbuka($respons, $kode)) {
            foreach (['Peserta Alfa Rapi', 'alfa.rapi@example.test', '83.4', 'Hitung Ulang'] as $nilai) {
                $respons->assertDontSee($nilai);
            }

            return;
        }

        $html = $respons->getContent();
        $this->assertStringContainsString('Peserta Alfa Rapi', $html);
        $this->assertSame(1, substr_count($html, 'wire:click="recalculateOne('.$this->pesertaA->id.')" class="text-indigo-600 hover:text-indigo-800 text-xs max-lg:min-h-11 max-lg:px-3"'), 'satu tombol per baris');
        $this->assertSame(1, substr_count($html, 'wire:click="recalculateOne('), 'hanya baris peserta kursus ini');
        $this->assertSame(1, substr_count($html, 'wire:click="recalculateAll"'));
        foreach (['Peserta Beta Rahasia Rapi', 'beta.rapi@example.test', '91.7', 'Kursus Milik Instruktur Lain', 'recalculateOne('.$this->pesertaB->id.')'] as $nilai) {
            $this->assertStringNotContainsString($nilai, $html, "bocor: $nilai");
        }
    }

    public function test_a6_aksi_hitung_ulang_tetap_diotorisasi_seperti_sebelumnya(): void
    {
        $this->siapkanNilai();

        foreach ([$this->pemilik, $this->admin, $this->superadmin] as $u) {
            Livewire::actingAs($u)->test(CourseGradeViewer::class, ['course' => $this->kursus])
                ->call('recalculateOne', $this->pesertaA->id)
                ->assertSee('Peserta Alfa Rapi');
        }

        // Instruktur lain, peserta, dan akun nonaktif ditolak sejak komponen dimuat; peserta kursus lain tidak bisa dihitung ulang lewat kursus ini.
        foreach ([$this->lain, $this->peserta, $this->adminNonaktif, $this->superadminNonaktif] as $u) {
            Livewire::actingAs($u)->test(CourseGradeViewer::class, ['course' => $this->kursus])->assertForbidden();
        }

        Livewire::actingAs($this->pemilik)->test(CourseGradeViewer::class, ['course' => $this->kursus])->call('recalculateOne', $this->pesertaB->id);
        $this->assertFalse(CourseGrade::where('user_id', $this->pesertaB->id)->where('course_id', $this->kursus->id)->exists(), 'tidak ada nilai baru bagi peserta kursus lain');
        $this->assertEquals(91.7, CourseGrade::where('user_id', $this->pesertaB->id)->where('course_id', $this->kursusLain->id)->value('final_score'), 'nilai di kursus lain tidak disentuh');
    }

    // ------------------------------------------------------------------ A5: modal Nilai Tugas Harian (form membungkus kotak info dan isian)

    private function buatTugasHarian(\App\Models\Course $kursus, User $siswa, string $berkas, string $judul): LessonTaskSubmission
    {
        $modul = CourseModule::factory()->create(['course_id' => $kursus->id]);
        $pelajaran = Lesson::factory()->create(['module_id' => $modul->id, 'type' => 'task', 'title' => $judul, 'content' => 'lesson_tasks/soal.pdf', 'order' => 1]);

        return LessonTaskSubmission::create([
            'user_id' => $siswa->id, 'lesson_id' => $pelajaran->id, 'file_path' => 'lesson_task_submissions/'.$berkas,
            'file_name' => $berkas, 'file_type' => 'application/pdf', 'file_size' => 1024, 'status' => 'pending', 'notes' => 'Catatan siswa rapi unik',
        ]);
    }

    /** @return array{0: LessonTaskSubmission, 1: LessonTaskSubmission} tugas di kursus $pemilik dan di kursus $lain */
    private function siapkanTugasHarian(): array
    {
        $this->siapkanNilai();

        return [
            $this->buatTugasHarian($this->kursus, $this->pesertaA, 'alfa-harian-rapi.pdf', 'Tugas Harian Rapi A'),
            $this->buatTugasHarian($this->kursusLain, $this->pesertaB, 'beta-harian-rahasia.pdf', 'Tugas Harian Rapi B'),
        ];
    }

    public function test_a5_modal_nilai_membungkus_kotak_info_dan_isian_dalam_satu_form_bagi_pemilik_admin_dan_superadmin(): void
    {
        [$milikA] = $this->siapkanTugasHarian();

        foreach ([$this->pemilik, $this->admin, $this->superadmin] as $u) {
            $k = Livewire::actingAs($u)->test(LessonSubmissionManager::class, ['course' => $this->kursus])->assertDontSeeHtml('wire:submit.prevent="saveGrading"');
            $k->call('openGradingModal', $milikA->id)->assertSet('showGradingModal', true);

            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$k->html());
            $xp = new \DOMXPath($dom);

            $form = $xp->query('//form[@*[name()="wire:submit.prevent"]="saveGrading"]');
            $this->assertSame(1, $form->length, 'tepat satu form saveGrading (dikenali pembaca layar)');
            $f = $form->item(0);
            $this->assertStringContainsString('p-6 space-y-6', (string) $f->getAttribute('class'));
            $this->assertStringNotContainsString('contents', (string) $f->getAttribute('class'));

            // Kotak info (nama dan email siswa, catatan), kedua isian, dan bilah Simpan ada di dalam form yang sama.
            $di = fn (string $xpath) => $xp->query($xpath, $f)->length;
            $this->assertSame(1, $di('.//div[contains(concat(" ", normalize-space(@class), " "), " bg-indigo-50/50 ")]'), 'kotak info');
            $this->assertSame(1, $di('.//input[@*[name()="wire:model"]="gradingScore"]'));
            $this->assertSame(1, $di('.//textarea[@*[name()="wire:model"]="gradingFeedback"]'));
            $this->assertSame(1, $di('.//div[contains(concat(" ", normalize-space(@class), " "), " modal-hp-foot ")]'), 'bilah Simpan');
            $this->assertStringContainsString('Peserta Alfa Rapi', $f->textContent);
            $this->assertStringContainsString('alfa.rapi@example.test', $f->textContent);
            $this->assertStringContainsString('Catatan siswa rapi unik', $f->textContent);

            // Setiap tombol bertipe eksplisit; Unduh bukan submit.
            $tipe = [];
            foreach ($xp->query('.//button', $f) as $b) {
                $tipe[] = $b->getAttribute('type').':'.trim(preg_replace('/\s+/', ' ', $b->textContent));
            }
            $this->assertSame(['button:Unduh Hasil Tugas', 'button:Batal', 'submit:Simpan Nilai'], $tipe);

            // Data kursus lain tidak ada di HTML sama sekali.
            foreach (['Peserta Beta Rahasia Rapi', 'beta.rapi@example.test', 'beta-harian-rahasia.pdf', 'Tugas Harian Rapi B'] as $nilai) {
                $this->assertStringNotContainsString($nilai, $k->html(), "bocor: $nilai");
            }
        }
    }

    public function test_a5_menyimpan_nilai_tetap_bekerja_dan_hanya_untuk_yang_berhak(): void
    {
        [$milikA, $milikB] = $this->siapkanTugasHarian();

        foreach ([[$this->pemilik, 81], [$this->admin, 82], [$this->superadmin, 83]] as [$u, $nilai]) {
            Livewire::actingAs($u)->test(LessonSubmissionManager::class, ['course' => $this->kursus])
                ->call('openGradingModal', $milikA->id)
                ->set('gradingScore', $nilai)->set('gradingFeedback', 'Umpan balik rapi '.$nilai)
                ->call('saveGrading')
                ->assertHasNoErrors()->assertSet('showGradingModal', false);

            $segar = $milikA->fresh();
            $this->assertSame('graded', $segar->status);
            $this->assertEquals($nilai, $segar->score);
            $this->assertSame('Umpan balik rapi '.$nilai, $segar->feedback);
            $this->assertSame($u->id, (int) $segar->graded_by);
        }

        // Nilai di luar rentang tetap ditolak validasi (aturan tidak berubah).
        Livewire::actingAs($this->pemilik)->test(LessonSubmissionManager::class, ['course' => $this->kursus])
            ->call('openGradingModal', $milikA->id)->set('gradingScore', 101)->call('saveGrading')->assertHasErrors(['gradingScore' => 'max']);

        // Instruktur pemilik tidak bisa membuka tugas di kursus lain (modal tidak terbuka, tidak ada data), dan peran lain ditolak sejak dimuat.
        $k = Livewire::actingAs($this->pemilik)->test(LessonSubmissionManager::class, ['course' => $this->kursus])->call('openGradingModal', $milikB->id);
        $k->assertSet('showGradingModal', false)->assertSet('gradingSubmissionId', null);
        $this->assertStringNotContainsString('Peserta Beta Rahasia Rapi', $k->html());
        $this->assertStringNotContainsString('wire:submit.prevent="saveGrading"', $k->html());
        $this->assertSame('pending', $milikB->fresh()->status);

        foreach ([$this->lain, $this->peserta, $this->adminNonaktif, $this->superadminNonaktif] as $u) {
            Livewire::actingAs($u)->test(LessonSubmissionManager::class, ['course' => $this->kursus])->assertForbidden();
        }
    }
}
