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

    private function tautanAbout(string $html): array
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        $hasil = [];
        foreach ((new DOMXPath($dom))->query('//a[normalize-space()="About"]') as $a) {
            $hasil[] = $a->getAttribute('href');
        }

        return $hasil;
    }

    public function test_navbar_peserta_menuju_halaman_tentang(): void
    {
        $html = $this->actingAs($this->makeUser('student'))->get(route('dashboard'))->assertOk()->getContent();

        $this->assertSame([route('about')], $this->tautanAbout($html));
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
            $this->assertDoesNotMatchRegularExpression('/<a\s+href="#"[^>]*>\s*About\s*<\/a>/s', $isi, "components/$navbar/navbar: tautan About masih '#'.");
            $this->assertMatchesRegularExpression('/href="\{\{\s*route\(\'about\'\)\s*\}\}"[^>]*>\s*About\s*<\/a>/s', $isi, "components/$navbar/navbar: About harus memakai route('about').");
        }
    }

    public function test_halaman_tentang_dapat_dibuka_dari_tautan_itu(): void
    {
        $this->get(route('about'))->assertOk();
    }
}
