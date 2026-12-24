<?php

namespace Tests\Feature\Kewenangan;

use App\Livewire\Admin\CourseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L-13a (instruksi L-13 butir 3.5): sidebar per peran. Instruktur hanya melihat Dashboard, Kursus Saya, dan Pengaturan Profil;
 * menu admin-only tidak dirender DAN rutenya tetap 403. Sidebar diuji dari HTML nyata yang dikirim server, dan setiap tautannya
 * dibuka (data-driven): tidak boleh ada tautan yang menuju 403, dan setiap rute admin yang tidak ada di sidebar instruktur harus 403.
 */
class SidebarPerPeranTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAktor();
    }

    /** HTML bagian <nav> sidebar pada halaman dasbor. */
    private function navSidebar(\App\Models\User $pengguna): string
    {
        $html = $this->bertindakSebagai($pengguna)->get(route('admin.dashboard'))->assertOk()->getContent();
        $awal = strpos($html, '<nav class="space-y-2">');
        $this->assertNotFalse($awal, 'sidebar ada di halaman admin');

        // Komentar HTML dibuang: yang diuji adalah yang dirender ke pengguna, bukan catatan pengembang.
        return preg_replace('/<!--.*?-->/s', '', substr($html, $awal, strpos($html, '</nav>', $awal) - $awal));
    }

    /** @return list<string> jalur (path) setiap tautan di sidebar */
    private function tautan(string $nav): array
    {
        preg_match_all('/<a\s+href="([^"]+)"/', $nav, $cocok);

        return array_values(array_unique(array_map(fn ($url) => parse_url(html_entity_decode($url), PHP_URL_PATH), $cocok[1])));
    }

    private function jalur(string $rute): string
    {
        return parse_url(route($rute), PHP_URL_PATH);
    }

    public function test_sidebar_instruktur_persis_dashboard_kursus_saya_dan_pengaturan_profil(): void
    {
        $nav = $this->navSidebar($this->pemilik);

        $this->assertEqualsCanonicalizing(
            [$this->jalur('admin.dashboard'), $this->jalur('admin.courses.index'), $this->jalur('profile.edit')],
            $this->tautan($nav)
        );
        $this->assertStringContainsString('>Kursus Saya</span>', $nav);
        $this->assertStringContainsString('>Pengaturan Profil</span>', $nav);
        $this->assertStringNotContainsString('>Courses</span>', $nav);
        $this->assertStringNotContainsString('<button', $nav, 'grup Settings (tombol) tidak dirender untuk instruktur');

        foreach (['Categories', 'Promo Codes', 'Pembayaran', 'Permintaan In-House', 'Outbox FMS', 'Enrollment', 'Kode Alumni', 'Users', 'Settings', 'Help Center'] as $menu) {
            $this->assertStringNotContainsString($menu, $nav, "menu {$menu} tidak boleh tampil untuk instruktur");
        }
    }

    public function test_sidebar_admin_lengkap_dan_memuat_pengaturan_profil(): void
    {
        $nav = $this->navSidebar($this->admin);

        $this->assertEqualsCanonicalizing(
            array_map($this->jalur(...), [
                'admin.dashboard', 'admin.courses.index', 'admin.categories.index', 'admin.promo-codes.index', 'admin.transactions.index',
                'admin.inhouse-requests.index', 'admin.fms-outbox.index', 'admin.enrollments.index', 'admin.alumni-codes.index',
                'admin.users.index', 'admin.help.categories', 'admin.help.articles', 'profile.edit',
            ]),
            $this->tautan($nav)
        );
        $this->assertStringContainsString('>Courses</span>', $nav);
        $this->assertStringNotContainsString('Kursus Saya', $nav);
        $this->assertStringContainsString('Settings', $nav);
    }

    public function test_penanda_data_nav_hanya_untuk_admin_dan_profil_untuk_semua(): void
    {
        $navAdmin = $this->navSidebar($this->admin);
        $navInstruktur = $this->navSidebar($this->pemilik);

        foreach (['data-nav-fms-outbox', 'data-nav-inhouse'] as $penanda) {
            $this->assertStringContainsString($penanda, $navAdmin);
            $this->assertStringNotContainsString($penanda, $navInstruktur);
        }

        $this->assertStringContainsString('data-nav-profil', $navAdmin);
        $this->assertStringContainsString('data-nav-profil', $navInstruktur);
    }

    public function test_setiap_tautan_sidebar_membuka_200_bagi_perannya(): void
    {
        foreach (['instruktur' => $this->pemilik, 'admin' => $this->admin] as $peran => $pengguna) {
            foreach ($this->tautan($this->navSidebar($pengguna)) as $jalur) {
                $this->bertindakSebagai($pengguna)->get($jalur)->assertOk("Tautan sidebar {$jalur} untuk {$peran} seharusnya 200");
            }
        }
    }

    public function test_setiap_rute_admin_tanpa_parameter_di_luar_sidebar_instruktur_403_bagi_instruktur(): void
    {
        $diSidebar = $this->tautan($this->navSidebar($this->pemilik));
        $diuji = 0;

        foreach (Route::getRoutes() as $rute) {
            $nama = $rute->getName();

            if (! $nama || ! str_starts_with($nama, 'admin.') || ! in_array('GET', $rute->methods(), true) || str_contains($rute->uri(), '{')) {
                continue;
            }

            if (in_array(parse_url(route($nama), PHP_URL_PATH), $diSidebar, true)) {
                continue;
            }

            $this->bertindakSebagai($this->pemilik)->get(route($nama))->assertForbidden("Rute {$nama} bukan menu instruktur dan harus 403");
            $diuji++;
        }

        $this->assertGreaterThanOrEqual(10, $diuji, 'rute admin-only ikut diuji');
    }

    public function test_dasbor_instruktur_tanpa_pendapatan_dan_tanpa_tautan_admin(): void
    {
        $this->bertindakSebagai($this->pemilik)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('Total Pemasukan')
            ->assertDontSee('Tambah Kursus Baru')
            ->assertDontSee('Kelola Kategori')
            ->assertDontSee('Kelola Pengguna')
            ->assertSee('Kelola Kursus Saya');
    }

    public function test_dasbor_admin_memuat_pendapatan_dan_tautan_admin(): void
    {
        $this->bertindakSebagai($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Total Pemasukan')
            ->assertSee('Tambah Kursus Baru')
            ->assertSee('Kelola Kategori')
            ->assertSee('Kelola Pengguna')
            ->assertDontSee('Kelola Kursus Saya');
    }

    public function test_daftar_kursus_instruktur_tanpa_tambah_hapus_dan_status_dan_hanya_kursus_miliknya(): void
    {
        $milikLain = $this->makeCourse($this->lain, ['title' => 'Kursus Orang Lain', 'slug' => 'kursus-orang-lain']);

        Livewire::actingAs($this->pemilik)->test(CourseManager::class)
            ->assertSee('Kursus Matriks')
            ->assertDontSee($milikLain->title)
            ->assertDontSeeHtml('wire:click="create()"')
            ->assertDontSeeHtml('wire:click="delete(')
            ->assertDontSeeHtml('wire:click="toggleStatus(')
            ->assertSeeHtml('wire:click="edit(')
            ->assertOk();
    }

    public function test_daftar_kursus_admin_memuat_tambah_hapus_dan_status_untuk_semua_kursus(): void
    {
        $milikLain = $this->makeCourse($this->lain, ['title' => 'Kursus Orang Lain', 'slug' => 'kursus-orang-lain']);

        Livewire::actingAs($this->admin)->test(CourseManager::class)
            ->assertSee('Kursus Matriks')
            ->assertSee($milikLain->title)
            ->assertSeeHtml('wire:click="create()"')
            ->assertSeeHtml('wire:click="delete(')
            ->assertSeeHtml('wire:click="toggleStatus(');
    }

    public function test_instruktur_tanpa_kursus_melihat_teks_kosong_tanpa_ajakan_membuat_kursus(): void
    {
        $instrukturBaru = $this->makeUser('instructor');

        Livewire::actingAs($instrukturBaru)->test(CourseManager::class)
            ->assertSee('Belum ada kursus yang ditugaskan kepada Anda')
            ->assertDontSee('Mulai dengan membuat kursus pertama Anda');
    }

    public function test_instruktur_membuka_halaman_profil_dengan_sidebar_panel(): void
    {
        $this->bertindakSebagai($this->pemilik)->get(route('profile.edit'))->assertOk()->assertSee('Kursus Saya');
    }
}
