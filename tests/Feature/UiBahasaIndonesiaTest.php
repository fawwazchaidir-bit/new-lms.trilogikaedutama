<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Permintaan pemilik (1 Januari 2027): (1) inisial avatar memakai karakter utuh (mb_substr), bukan satu byte pertama yang merusak nama
 * berawalan huruf non-ASCII; (2) judul "Edit Profile" menjadi "Ubah Profil" dan "Semua Course" menjadi "Semua Kelas" (termasuk tombol
 * "Lihat Semua Kelas" di beranda); (3) layout publik beranda (symposium) tidak menawarkan terjemahan otomatis peramban (ikon globe).
 */
class UiBahasaIndonesiaTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private const NAMA_BERAKSEN = 'Élodie Ñandú';

    private function penggunaBernama(string $peran, string $nama = self::NAMA_BERAKSEN): \App\Models\User
    {
        $pengguna = $this->makeUser($peran);
        $pengguna->forceFill(['name' => $nama])->save();

        return $pengguna;
    }

    // ------------------------------------------------------------------ inisial avatar

    public function test_inisial_avatar_navbar_peserta_memakai_karakter_utuh(): void
    {
        $html = $this->actingAs($this->penggunaBernama('student'))->get(route('dashboard'))->assertOk()->getContent();

        $this->assertTrue(mb_check_encoding($html, 'UTF-8'), 'Halaman harus UTF-8 sah (tidak ada byte terpotong).');
        $this->assertMatchesRegularExpression('/rounded-full[^>]*>\s*É\s*<\/div>/u', $html, 'Inisial "É" utuh di avatar navbar peserta.');
    }

    public function test_inisial_avatar_navbar_admin_memakai_karakter_utuh(): void
    {
        $html = $this->actingAs($this->penggunaBernama('admin'))->get(route('admin.dashboard'))->assertOk()->getContent();

        $this->assertTrue(mb_check_encoding($html, 'UTF-8'), 'Halaman harus UTF-8 sah (tidak ada byte terpotong).');
        $this->assertMatchesRegularExpression('/rounded-full[^>]*>\s*É\s*<\/div>/u', $html, 'Inisial "É" utuh di avatar navbar admin.');
    }

    public function test_inisial_avatar_halaman_profil_memakai_karakter_utuh(): void
    {
        $html = $this->actingAs($this->penggunaBernama('student', 'Ñoño Pérez'))->get(route('profile.edit'))->assertOk()->getContent();

        $this->assertTrue(mb_check_encoding($html, 'UTF-8'), 'Halaman harus UTF-8 sah.');
        $this->assertMatchesRegularExpression('/rounded-full[^>]*>\s*Ñ\s*<\/div>/u', $html, 'Inisial "Ñ" utuh di avatar halaman profil.');
    }

    public function test_tidak_ada_inisial_nama_yang_memakai_substr_byte_di_view(): void
    {
        $sisa = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $berkas) {
            $jalur = str_replace('\\', '/', $berkas->getPathname());

            // navbar publik (components/frontend) diperbaiki di paket L-20 (PR terpisah) dengan tes sendiri.
            if (! str_ends_with($jalur, '.blade.php') || str_ends_with($jalur, 'components/frontend/navbar.blade.php')) {
                continue;
            }

            if (preg_match_all('/(?<![A-Za-z_])substr\(\s*[^()]*(?:name|selectedUserName)[^()]*?,\s*0\s*,\s*1\s*\)/i', (string) file_get_contents($jalur), $cocok) > 0) {
                $sisa[$jalur] = $cocok[0];
            }
        }

        $this->assertSame([], $sisa, 'Inisial nama harus memakai mb_substr, bukan substr (memotong satu byte).');
    }

    // ------------------------------------------------------------------ judul berbahasa Indonesia

    public function test_halaman_profil_berjudul_ubah_profil(): void
    {
        $html = $this->actingAs($this->makeUser('student'))->get(route('profile.edit'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<h1[^>]*>\s*Ubah Profil\s*</h1>#', $html);
        $this->assertStringNotContainsString('Edit Profile', $html);
    }

    public function test_tidak_ada_judul_semua_course_di_view_dan_tombol_beranda_berbunyi_semua_kelas(): void
    {
        foreach (['welcome.blade.php', 'courses/index.blade.php'] as $berkas) {
            $isi = (string) file_get_contents(resource_path("views/$berkas"));

            $this->assertStringNotContainsString('Semua Course', $isi, "$berkas: gunakan \"Semua Kelas\".");
        }

        $this->assertStringContainsString('Lihat Semua Kelas', (string) file_get_contents(resource_path('views/welcome.blade.php')));
        $this->assertStringContainsString('Semua Kelas', (string) file_get_contents(resource_path('views/courses/index.blade.php')));
    }

    // ------------------------------------------------------------------ tanpa tawaran terjemahan peramban

    public function test_layout_publik_beranda_menolak_tawaran_terjemahan_peramban(): void
    {
        foreach (['/', '/about', '/courses', '/help-center'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('<html lang="id" translate="no">', $html, "$url: atribut translate=\"no\" pada <html>.");
            $this->assertStringContainsString('<meta name="google" content="notranslate">', $html, "$url: meta notranslate.");
        }
    }

    public function test_layout_lain_tidak_ikut_diubah_oleh_pengaturan_terjemahan(): void
    {
        // Lingkup permintaan pemilik: beranda (layout symposium). Halaman program (kebijakan privasi, iklan) tidak diubah.
        $html = $this->get('/kebijakan-privasi')->assertOk()->getContent();

        $this->assertStringNotContainsString('translate="no"', $html);
        $this->assertStringNotContainsString('name="google"', $html);
    }
}
