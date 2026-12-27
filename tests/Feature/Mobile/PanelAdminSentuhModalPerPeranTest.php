<?php

namespace Tests\Feature\Mobile;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\CourseManager;
use App\Livewire\Admin\TransactionManager;
use App\Livewire\Admin\UserManager;
use App\Models\CourseGrade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Akun\BangunAkun;
use Tests\TestCase;

/**
 * L-16d (bagian A), berbasis PERAN (catatan keras pemilik, L-13): perubahan tampilan HP tidak boleh mengubah siapa melihat apa.
 *
 * Aktor: tamu, peserta, instruktur pemilik, instruktur lain, admin, superadmin, admin nonaktif, superadmin nonaktif (trait BangunAkun).
 * Yang dibuktikan di sini, per halaman yang disentuh pelaksana A:
 *  - kode respons rute sama seperti sebelum perubahan (200 / 403 / 302 ke login);
 *  - peran yang berhak melihat isi dan tombol baru (penangkal sentuh, tab bertanda, tabel dibungkus gulir, modal berkelas HP);
 *  - peran lain TIDAK menerima apa pun dari HTML itu: nama, email, dan nilai nyata (unik) tidak ada (assertDontSee pada nilai sebenarnya,
 *    bukan teks generik), karena data yang disembunyikan CSS tetap ada di DOM;
 *  - instruktur hanya melihat data kursusnya sendiri (daftar Kursus dan tabel Nilai).
 * Tidak ada pemeriksaan peran baru di Blade: semuanya tetap Gate/Policy/middleware yang sudah ada.
 */
class PanelAdminSentuhModalPerPeranTest extends TestCase
{
    use BangunAkun;
    use RefreshDatabase;

    private User $pesertaA;

    private User $pesertaB;

    private \App\Models\Course $kursusLain;

    private \App\Models\Lesson $pelajaran;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();

        // Kursus A (milik $pemilik, sudah ada: 'Kursus Matriks') berisi satu pelajaran dan satu nilai; kursus B milik $lain berisi nilai peserta lain.
        $this->pelajaran = $this->makeQuizLesson($this->kursus, 1, ['title' => 'Pelajaran Sentuh Unik Satu']);
        $this->kursusLain = $this->makeCourse($this->lain, ['title' => 'Kursus Milik Instruktur Lain', 'slug' => 'kursus-lain-hp', 'status' => 'draft']);

        $this->pesertaA = User::factory()->create(['name' => 'Peserta Alfa Sentuh', 'email' => 'alfa.sentuh@example.test']);
        $this->pesertaB = User::factory()->create(['name' => 'Peserta Beta Rahasia', 'email' => 'beta.rahasia@example.test']);
        $this->pesertaA->assignRole('student');
        $this->pesertaB->assignRole('student');
        $this->enroll($this->pesertaA, $this->kursus);
        $this->enroll($this->pesertaB, $this->kursusLain);
        CourseGrade::create(['user_id' => $this->pesertaA->id, 'course_id' => $this->kursus->id, 'quiz_avg_score' => 71.3, 'post_test_score' => 72.7, 'final_score' => 83.4, 'grade' => 'Good', 'passed' => true, 'calculated_at' => now()]);
        CourseGrade::create(['user_id' => $this->pesertaB->id, 'course_id' => $this->kursusLain->id, 'quiz_avg_score' => 64.1, 'post_test_score' => 65.9, 'final_score' => 91.7, 'grade' => 'Very Good', 'passed' => true, 'calculated_at' => now()]);
    }

    protected function tearDown(): void
    {
        // Livewire memasang Paginator::$defaultView = 'livewire::tailwind' saat memuat komponen berpaginasi dan TIDAK mengembalikannya bila komponen
        // ditolak (403) sebelum selesai dirender. Statik itu bocor ke tes sesudahnya di proses yang sama (LocaleIndonesiaTest memeriksa tampilan
        // paginasi bawaan Laravel dan gagal pada label "Pagination Navigation" milik Livewire). Dikembalikan di sini.
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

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

    // ------------------------------------------------------------------ Edit Kursus: tab

    /** @return array<string, array{0: string, 1: int, 2: string, 3: ?string}> */
    public static function tabPerPeran(): array
    {
        $hasil = [];
        foreach (['', 'curriculum', 'submissions', 'lesson-submissions'] as $tab) {
            $nama = $tab === '' ? 'info' : $tab;
            foreach (self::kodeRuteKursus() as $peran => [$kunci, $kode]) {
                $hasil["$nama / $peran"] = [$kunci, $kode, $tab, $tab === '' ? 'Course Info' : match ($tab) {
                    'curriculum' => 'Curriculum', 'submissions' => 'Tugas Akhir', 'lesson-submissions' => 'Tugas Harian',
                }];
            }
        }

        return $hasil;
    }

    #[DataProvider('tabPerPeran')]
    public function test_tab_edit_kursus_bergulir_dan_tab_aktif_bertanda_hanya_untuk_peran_yang_berhak(string $kunci, int $kode, string $tab, string $namaTab): void
    {
        $url = route('admin.courses.edit', ['course' => $this->kursus] + ($tab === '' ? [] : ['tab' => $tab]));
        $respons = $this->buka($kunci, $url);

        if ($kode === 302) {
            $respons->assertRedirect();
        } else {
            $respons->assertStatus($kode);
        }

        if ($kode !== 200) {
            $respons->assertDontSee('Kursus Matriks');
            $respons->assertDontSee('aria-current="page"', false);

            return;
        }

        $html = $respons->getContent();
        $this->assertStringContainsString('Kursus Matriks', $html);
        $this->assertStringContainsString('max-lg:overflow-x-auto', $html, 'nav tab dapat digulir di HP');
        $this->assertSame(1, substr_count($html, 'aria-current="page"'), 'tepat satu tab bertanda aktif');
        $this->assertSame(4, preg_match_all('/inline-flex shrink-0 items-center gap-2 whitespace-nowrap/', $html), 'keempat tab tidak menyusut');
        // Tab yang bertanda = tab yang sedang dibuka.
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*<i class="[^"]*"><\/i>\s*'.preg_quote($namaTab, '/').'/', $html);
    }

    // ------------------------------------------------------------------ Kurikulum: tombol hover tampak di sentuh

    #[DataProvider('kodeRuteKursus')]
    public function test_kurikulum_tombol_pelajaran_berpenangkal_sentuh_hanya_untuk_yang_berhak(string $kunci, int $kode): void
    {
        $respons = $this->buka($kunci, route('admin.courses.curriculum', $this->kursus));

        if ($kode === 302) {
            $respons->assertRedirect();
        } else {
            $respons->assertStatus($kode);
        }

        if ($kode !== 200) {
            $respons->assertDontSee('Pelajaran Sentuh Unik Satu');
            $respons->assertDontSee('Preview Lesson');

            return;
        }

        $html = $respons->getContent();
        $this->assertStringContainsString('Pelajaran Sentuh Unik Satu', $html);
        foreach (['Preview Lesson', 'Edit Lesson', 'Delete Lesson'] as $judul) {
            $this->assertSame(1, substr_count($html, 'title="'.$judul.'"'), $judul);
        }
        // Ketiga tombol (satu pelajaran) membawa pasangan hover DAN penangkal sentuh DAN ukuran 44 px di bawah lg.
        $this->assertSame(3, substr_count($html, 'opacity-0 group-hover:opacity-100 [@media(hover:none)]:opacity-100 max-lg:w-11 max-lg:h-11'));
        $this->assertStringContainsString('class="drag-handle', $html);
        $this->assertStringContainsString('delayOnTouchOnly: true', $html);
        // Hapus pelajaran tetap meminta konfirmasi (wire:confirm) dan Pratinjau tetap membuka kelas di tab baru.
        $this->assertStringContainsString('wire:confirm="Hapus pelajaran ini? &quot;Pelajaran Sentuh Unik Satu&quot; akan dihapus."', $html);
        $this->assertStringContainsString('target="_blank"', $html);
    }

    // ------------------------------------------------------------------ Nilai: tabel dibungkus gulir, data per kursus

    /** @return array<string, array{0: string, 1: int}> */
    public static function nilaiPemilik(): array
    {
        return self::kodeRuteKursus();
    }

    #[DataProvider('nilaiPemilik')]
    public function test_tabel_nilai_dapat_digulir_dan_hanya_data_kursus_yang_boleh_dilihat(string $kunci, int $kode): void
    {
        $respons = $this->buka($kunci, route('admin.courses.grades', $this->kursus));

        if ($kode === 302) {
            $respons->assertRedirect();
        } else {
            $respons->assertStatus($kode);
        }

        if ($kode !== 200) {
            foreach (['Peserta Alfa Sentuh', 'alfa.sentuh@example.test', '83.4'] as $nilai) {
                $respons->assertDontSee($nilai);
            }

            return;
        }

        $html = $respons->getContent();
        $this->assertStringContainsString('Peserta Alfa Sentuh', $html);
        $this->assertStringContainsString('alfa.sentuh@example.test', $html);
        $this->assertStringContainsString('83.4', $html);
        // Data kursus LAIN tidak ada di HTML sama sekali (bukan sekadar disembunyikan CSS).
        foreach (['Peserta Beta Rahasia', 'beta.rahasia@example.test', '91.7', 'Kursus Milik Instruktur Lain'] as $nilai) {
            $this->assertStringNotContainsString($nilai, $html, "bocor: $nilai");
        }
        $this->assertMatchesRegularExpression('/<div class="bg-white border border-gray-200 rounded-xl overflow-hidden">\s*<div class="overflow-x-auto">\s*<table /', $html);
        $this->assertStringContainsString('max-lg:sticky max-lg:left-0', $html);
    }

    public function test_instruktur_lain_hanya_melihat_nilai_kursusnya_sendiri(): void
    {
        $respons = $this->bertindakSebagai($this->lain)->get(route('admin.courses.grades', $this->kursusLain))->assertOk();
        $html = $respons->getContent();

        $this->assertStringContainsString('Peserta Beta Rahasia', $html);
        $this->assertStringContainsString('91.7', $html);
        foreach (['Peserta Alfa Sentuh', 'alfa.sentuh@example.test', '83.4'] as $nilai) {
            $this->assertStringNotContainsString($nilai, $html, "bocor: $nilai");
        }
    }

    // ------------------------------------------------------------------ Daftar Kursus: kolom pertama menempel, per peran

    public function test_daftar_kursus_instruktur_hanya_miliknya_dan_admin_semua_dengan_kolom_pertama_menempel(): void
    {
        $komponen = fn (User $u) => Livewire::actingAs($u)->test(CourseManager::class);

        $pemilik = $komponen($this->pemilik);
        $pemilik->assertSee('Kursus Matriks')->assertDontSee('Kursus Milik Instruktur Lain');
        $pemilik->assertSeeHtml('max-lg:sticky max-lg:left-0 max-lg:z-[1]');

        $lain = $komponen($this->lain);
        $lain->assertSee('Kursus Milik Instruktur Lain')->assertDontSee('Kursus Matriks');

        foreach ([$this->admin, $this->superadmin] as $u) {
            $komponen($u)->assertSee('Kursus Matriks')->assertSee('Kursus Milik Instruktur Lain')->assertSeeHtml('max-lg:sticky max-lg:left-0 max-lg:z-[1]');
        }
    }

    /** @return array<string, array{0: string}> */
    public static function tanpaAkses(): array
    {
        return ['peserta' => ['peserta'], 'admin nonaktif' => ['admin_nonaktif'], 'superadmin nonaktif' => ['superadmin_nonaktif']];
    }

    #[DataProvider('tanpaAkses')]
    public function test_komponen_panel_ditolak_bagi_peserta_dan_akun_nonaktif_dan_tidak_membocorkan_html(string $kunci): void
    {
        $this->bertindakSebagai($this->aktorAkun($kunci));

        foreach ([CourseManager::class, UserManager::class, TransactionManager::class] as $kelas) {
            Livewire::test($kelas)->assertForbidden();
        }
        Livewire::test(CourseCurriculum::class, ['course' => $this->kursus])->assertForbidden();
    }

    // ------------------------------------------------------------------ Modal: kelas HP hanya pada modal yang terbuka dan sah

    public function test_modal_pelajaran_dan_modul_berkelas_hp_bagi_pemilik_admin_dan_superadmin_dan_ditolak_bagi_instruktur_lain(): void
    {
        foreach ([$this->pemilik, $this->admin, $this->superadmin] as $u) {
            $k = Livewire::actingAs($u)->test(CourseCurriculum::class, ['course' => $this->kursus]);

            $k->assertDontSeeHtml('modal-hp');
            $k->call('openLessonModal', $this->pelajaran->module_id)
                ->assertSeeHtml('class="relative z-[9999] w-full max-w-[720px] m-5 max-h-[90vh] overflow-y-auto modal-hp"')
                ->assertSeeHtml('modal-hp-foot');
            $k->call('closeLessonModal')->call('openModuleModal')
                ->assertSeeHtml('class="relative z-[9999] w-full max-w-[480px] m-5 modal-hp"')
                ->assertSeeHtml('modal-hp-foot');
        }

        Livewire::actingAs($this->lain)->test(CourseCurriculum::class, ['course' => $this->kursus])->assertForbidden();
    }

    public function test_modal_pengguna_berkelas_hp_dan_pilihan_peran_mengikuti_kewenangan(): void
    {
        // Pilihan peran DI DALAM modal (select wire:model="role"); select filter peran di kepala halaman punya opsi sendiri.
        $opsiModal = function ($komponen): array {
            preg_match('/<select wire:model="role".*?<\/select>/s', $komponen->html(), $m);
            preg_match_all('/<option value="([a-z]+)"/', $m[0] ?? '', $o);

            return $o[1];
        };

        $admin = Livewire::actingAs($this->admin)->test(UserManager::class)->call('create');
        $admin->assertSeeHtml('modal-hp max-lg:rounded-none')->assertSeeHtml('modal-hp-foot');
        $this->assertSame(['student', 'instructor'], $opsiModal($admin), 'admin biasa tidak membuat admin (L-13b), tidak berubah oleh tampilan HP');

        $super = Livewire::actingAs($this->superadmin)->test(UserManager::class)->call('create');
        $super->assertSeeHtml('modal-hp max-lg:rounded-none')->assertSeeHtml('modal-hp-foot');
        $this->assertSame(['student', 'instructor', 'admin'], $opsiModal($super));
    }

    public function test_modal_detail_transaksi_hanya_admin_dan_superadmin(): void
    {
        $transaksi = $this->tambahTransaksi($this->kursus, $this->pesertaA, 'pending');

        foreach ([$this->admin, $this->superadmin] as $u) {
            Livewire::actingAs($u)->test(TransactionManager::class)->call('viewDetail', $transaksi->id)
                ->assertSeeHtml('modal-hp max-lg:rounded-none')->assertSeeHtml('modal-hp-foot')->assertSee($transaksi->code);
        }

        foreach ([$this->pemilik, $this->lain, $this->peserta] as $u) {
            Livewire::actingAs($u)->test(TransactionManager::class)->assertForbidden();
        }
    }
}
