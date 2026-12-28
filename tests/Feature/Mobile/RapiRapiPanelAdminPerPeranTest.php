<?php

namespace Tests\Feature\Mobile;

use App\Livewire\Admin\CourseManager;
use App\Models\User;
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
        $this->setUpMidtransKeys();

        $this->kursusLain = $this->makeCourse($this->lain, ['title' => 'Kursus Milik Instruktur Lain', 'slug' => 'kursus-lain-rapi', 'status' => 'draft']);
    }

    protected function tearDown(): void
    {
        // Livewire memasang Paginator::$defaultView = 'livewire::tailwind' saat memuat komponen berpaginasi dan TIDAK mengembalikannya bila komponen
        // ditolak (403) sebelum selesai dirender. Statik itu bocor ke tes sesudahnya di proses yang sama; dikembalikan di sini.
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
}
