<?php

namespace Tests\Feature\Mobile;

use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16c (butir 7): tautan "About" di navbar peserta dan navbar admin dulu `href="#"` (tidak ke mana-mana). Sekarang menuju
 * halaman Tentang (route 'about'), sama dengan navbar publik (components/frontend/navbar). Navbar admin ikut diperbaiki (usul S2,
 * baris yang sama persis, nol risiko).
 */
class TautanAboutNavbarTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private function tautanAbout(string $html, string $label = 'About'): array
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        $hasil = [];
        foreach ((new DOMXPath($dom))->query('//a[normalize-space()="'.$label.'"]') as $a) {
            $hasil[] = $a->getAttribute('href');
        }

        return $hasil;
    }

    public function test_navbar_peserta_menuju_halaman_tentang(): void
    {
        $html = $this->actingAs($this->makeUser('student'))->get(route('dashboard'))->assertOk()->getContent();

        // Navbar peserta berlabel "Tentang Kami" sejak paket bahasa peserta (permintaan pemilik 1 Januari 2027).
        $this->assertSame([route('about')], $this->tautanAbout($html, 'Tentang Kami'));
    }

    public function test_navbar_admin_menuju_halaman_tentang(): void
    {
        $html = $this->actingAs($this->makeUser('admin'))->get(route('admin.dashboard'))->assertOk()->getContent();

        $this->assertSame([route('about')], $this->tautanAbout($html));
    }

    public function test_tidak_ada_tautan_about_ke_tanda_pagar_di_komponen_navbar(): void
    {
        foreach (['user', 'admin', 'frontend'] as $navbar) {
            // Komentar HTML lama (tautan mati yang dinonaktifkan) tidak dihitung.
            $isi = preg_replace('/<!--.*?-->/s', '', file_get_contents(resource_path("views/components/$navbar/navbar.blade.php")));
            $this->assertDoesNotMatchRegularExpression('/<a\s+href="#"[^>]*>\s*(?:About|Tentang Kami)\s*<\/a>/s', $isi, "components/$navbar/navbar: tautan About masih '#'.");
            // Navbar publik (frontend) berlabel "Tentang Kami" sejak L-20 dan navbar peserta (user) sejak paket bahasa peserta (permintaan pemilik: menu berbahasa Indonesia); navbar admin tetap "About".
            $label = $navbar === 'admin' ? 'About' : 'Tentang Kami';
            $this->assertMatchesRegularExpression('/href="\{\{\s*route\(\'about\'\)\s*\}\}"[^>]*>\s*'.$label.'\s*<\/a>/s', $isi, "components/$navbar/navbar: $label harus memakai route('about').");
        }
    }

    public function test_halaman_tentang_dapat_dibuka_dari_tautan_itu(): void
    {
        $this->get(route('about'))->assertOk();
    }
}
