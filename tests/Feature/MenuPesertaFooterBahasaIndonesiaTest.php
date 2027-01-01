<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Permintaan pemilik (1 Januari 2027): menu area peserta dan footer beranda berbahasa Indonesia, seragam dengan menu beranda
 * (Beranda, Katalog Kelas, Tentang Kami, Bantuan, Dasbor, Ubah Profil, Keluar). Yang sengaja TIDAK diubah di paket ini: pemutar pelajaran
 * (Previous/Next Lesson, Zoom, Submit Quiz, Loading PDF; terkunci tes tata letak HP L-16) dan menu admin.
 */
class MenuPesertaFooterBahasaIndonesiaTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    /** Teks sebuah elemen persis (bukan potongan kalimat) di HTML: >Label<. */
    private function adaLabel(string $html, string $label): bool
    {
        return (bool) preg_match('/>\s*'.preg_quote($label, '/').'\s*</u', $html);
    }

    private function peserta(): \App\Models\User
    {
        return $this->actingAs($this->makeUser('student'))->app->make('auth')->user();
    }

    public function test_navbar_peserta_berbahasa_indonesia(): void
    {
        $this->peserta();
        $html = $this->blade('<x-user.navbar />')->__toString();

        foreach (['Beranda', 'Katalog Kelas', 'Tentang Kami', 'Bantuan', 'Dasbor', 'Ubah Profil', 'Keluar'] as $label) {
            $this->assertTrue($this->adaLabel($html, $label), "Navbar peserta memuat \"$label\".");
        }
        foreach (['Home', 'Courses', 'About', 'Help', 'Dashboard', 'Profile', 'Log out', 'Logout'] as $inggris) {
            $this->assertFalse($this->adaLabel($html, $inggris), "Navbar peserta tidak lagi memuat \"$inggris\".");
        }
    }

    public function test_sidebar_peserta_berbahasa_indonesia(): void
    {
        $this->peserta();
        $html = $this->blade('<x-user.sidebar />')->__toString();

        foreach (['Peserta', 'Dasbor', 'Semua Kelas', 'Pengaturan', 'Keluar'] as $label) {
            $this->assertTrue($this->adaLabel($html, $label), "Sidebar peserta memuat \"$label\".");
        }
        foreach (['Student', 'Dashboard', 'All Courses', 'Settings', 'Log Out'] as $inggris) {
            $this->assertFalse($this->adaLabel($html, $inggris), "Sidebar peserta tidak lagi memuat \"$inggris\".");
        }
    }

    public function test_halaman_dasbor_peserta_memakai_navbar_sidebar_dan_judul_tab_berbahasa_indonesia(): void
    {
        $html = $this->actingAs($this->makeUser('student'))->get(route('dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<title>[^<]* - Dasbor</title>#', $html, 'Judul tab layout peserta.');
        foreach (['Katalog Kelas', 'Semua Kelas', 'Pengaturan', 'Keluar'] as $label) {
            $this->assertTrue($this->adaLabel($html, $label), "Dasbor peserta memuat \"$label\".");
        }
        foreach (['All Courses', 'Settings', 'Log Out', 'Log out'] as $inggris) {
            $this->assertFalse($this->adaLabel($html, $inggris), "Dasbor peserta tidak lagi memuat \"$inggris\".");
        }
    }

    public function test_dropdown_layout_app_dan_kelas_serta_judul_tab_kelas_berbahasa_indonesia(): void
    {
        $app = (string) file_get_contents(resource_path('views/layouts/app.blade.php'));
        $kelas = (string) file_get_contents(resource_path('views/layouts/classroom.blade.php'));

        $this->assertMatchesRegularExpression('/>\s*Ubah Profil\s*<\/a>/u', $app);
        $this->assertMatchesRegularExpression('/>\s*Keluar\s*<\/button>/u', $app);
        $this->assertDoesNotMatchRegularExpression('/>\s*Profile\s*<\/a>|>\s*Log\s+out\s*<\/button>/iu', $app, 'Layout app: tidak ada label Inggris.');

        $this->assertMatchesRegularExpression('/>\s*Dasbor\s*<\/a>/u', $kelas);
        $this->assertMatchesRegularExpression('/>\s*Keluar\s*<\/button>/u', $kelas);
        $this->assertStringContainsString('- Ruang Kelas</title>', $kelas, 'Judul tab ruang kelas.');
        $this->assertDoesNotMatchRegularExpression('/>\s*Dashboard\s*<\/a>|>\s*Log\s+Out\s*<\/button>|- Classroom<\/title>/iu', $kelas, 'Layout kelas: tidak ada label Inggris.');
    }

    public function test_footer_beranda_berbahasa_indonesia_dan_alamat_kontak_tidak_berubah(): void
    {
        $html = $this->blade('<x-frontend.footer />')->__toString();
        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($html));

        foreach (['Ikuti Kami', 'Informasi', 'Pembelajaran', 'Pelatihan', 'Webinar', 'Hubungi Kami', 'Senin - Jumat', '08.00 - 17.00', 'Hak cipta dilindungi'] as $label) {
            $this->assertStringContainsString($label, $teks, "Footer beranda memuat \"$label\".");
        }
        foreach (['Follow Us', 'About Us', 'Learning', 'Training', 'Get In Touch', 'Monday', '08 am', 'All rights reserved'] as $inggris) {
            $this->assertStringNotContainsString($inggris, $teks, "Footer beranda tidak lagi memuat \"$inggris\".");
        }

        // Yang bukan teks label tidak boleh ikut berubah: alamat resmi, email, telepon, dan tautan.
        $this->assertStringContainsString('Grha Trilogika, Jl. Ontoseno No. 47', $teks);
        $this->assertStringContainsString('info@trilogikaedutama.id', $teks);
        $this->assertStringContainsString('+62 857 0124 6319', $teks);
        $this->assertStringContainsString(route('privacy'), $html);
        $this->assertStringContainsString(route('about'), $html);
    }

    public function test_judul_desktop_ruang_kelas_dan_tombol_selesai_kelas_berbahasa_indonesia(): void
    {
        $kelas = (string) file_get_contents(resource_path('views/layouts/classroom.blade.php'));
        $this->assertStringContainsString("@yield('title', 'Ruang Kelas')", $kelas);
        $this->assertStringContainsString("@yield('judul-kelas', 'Ruang Kelas')", $kelas);
        $this->assertStringNotContainsString("'Classroom'", $kelas);

        $selesai = (string) file_get_contents(resource_path('views/livewire/course/completion.blade.php'));
        $this->assertMatchesRegularExpression('/\n\s*Ke Dasbor\s*\n/u', $selesai);
        $this->assertDoesNotMatchRegularExpression('/\n\s*Ke Dashboard\s*\n/u', $selesai);
    }

    public function test_profil_menampilkan_bulan_bergabung_berbahasa_indonesia(): void
    {
        $pengguna = $this->makeUser('student');
        $pengguna->forceFill(['created_at' => '2026-08-05 10:00:00'])->save();

        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($this->actingAs($pengguna)->get(route('profile.edit'))->assertOk()->getContent()));

        $this->assertStringContainsString('Bergabung sejak 05 Agt 2026', $teks);
        $this->assertStringNotContainsString('05 Aug 2026', $teks);
        $this->assertStringContainsString('PT Contoh', (string) file_get_contents(resource_path('views/profile/edit.blade.php')));
    }

    public function test_dasbor_peserta_tanpa_program_memakai_kata_indonesia(): void
    {
        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($this->actingAs($this->makeUser('student'))->get(route('dashboard'))->assertOk()->getContent()));

        $this->assertStringContainsString('Setelah mendaftar, progres belajarmu akan langsung muncul di dasbor ini.', $teks);
        $this->assertStringNotContainsString('Setelah enroll', $teks);
    }

    public function test_pemutar_pelajaran_dan_menu_admin_sengaja_tidak_diubah(): void
    {
        // Label bar navigasi pelajaran dikunci tes tata letak HP (L-16a); menu admin di luar permintaan.
        $show = (string) file_get_contents(resource_path('views/livewire/classroom/show.blade.php'));
        $this->assertStringContainsString('Next Lesson', $show);
        $this->assertStringContainsString('Previous Lesson', $show);

        $admin = (string) file_get_contents(resource_path('views/components/admin/sidebar.blade.php'));
        $this->assertStringContainsString('Settings', $admin);
    }
}
