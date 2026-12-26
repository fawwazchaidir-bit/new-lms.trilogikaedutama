<?php

namespace Tests\Feature\Mobile;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16c (butir 5): papan ketik yang tepat di HP dan `autocomplete` pada formulir akun.
 *
 * Telepon di Profil dulu `type="text"` (papan ketik huruf) dan tanpa autocomplete; kolom nama, email, dan kata sandi di Profil/Daftar/
 * Lupa sandi tanpa autocomplete sehingga pengelola kata sandi dan isi-otomatis HP tidak bekerja. Isian telepon di Daftar TIDAK ADA
 * (RegisteredUserController hanya memvalidasi name/email/password): menambahkannya = mengubah formulir dan validasi, jadi dicatat sebagai
 * usul S1 dan dijaga di sini supaya tidak muncul diam-diam.
 */
class PapanKetikDanAutocompleteTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    /** Token autocomplete HTML yang sah dan dipakai aplikasi ini. */
    private const TOKEN_SAH = ['name', 'given-name', 'family-name', 'email', 'username', 'new-password', 'current-password', 'tel', 'tel-national', 'street-address', 'address-level1', 'address-level2', 'postal-code', 'organization', 'off'];

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /** Satu isian ber-name tertentu (opsional hanya yang di dalam form tertentu); gagal bila bukan tepat satu. */
    private function isian(DOMXPath $xp, string $name, string $dalam = ''): DOMElement
    {
        $hasil = $xp->query($dalam.'//input[@name="'.$name.'"]');
        $this->assertSame(1, $hasil->length, "Isian name=\"$name\" harus tepat satu.");

        return $hasil->item(0);
    }

    public function test_telepon_profil_memakai_papan_ketik_telepon_dan_autocomplete_tel(): void
    {
        $peserta = $this->makeUser('student');
        $xp = $this->xpath($this->actingAs($peserta)->get(route('profile.edit'))->assertOk()->getContent());

        $telepon = $this->isian($xp, 'phone');
        $this->assertSame('tel', $telepon->getAttribute('type'));
        $this->assertSame('tel', $telepon->getAttribute('inputmode'));
        $this->assertSame('tel', $telepon->getAttribute('autocomplete'));
    }

    public function test_profil_melengkapi_autocomplete_nama_email_dan_kata_sandi(): void
    {
        $peserta = $this->makeUser('student');
        $xp = $this->xpath($this->actingAs($peserta)->get(route('profile.edit'))->assertOk()->getContent());

        $this->assertSame('name', $this->isian($xp, 'name')->getAttribute('autocomplete'));
        $this->assertSame('email', $this->isian($xp, 'email')->getAttribute('autocomplete'));
        $this->assertSame('current-password', $this->isian($xp, 'current_password')->getAttribute('autocomplete'));
        // Dua isian sandi baru: "password" dan konfirmasinya.
        $this->assertSame('new-password', $this->isian($xp, 'password')->getAttribute('autocomplete'));
        $this->assertSame('new-password', $this->isian($xp, 'password_confirmation')->getAttribute('autocomplete'));
    }

    public function test_daftar_memakai_autocomplete_nama_email_dan_sandi_baru_dan_tidak_punya_isian_telepon(): void
    {
        $html = $this->get('/register')->assertOk()->getContent();
        $xp = $this->xpath($html);

        $this->assertSame('name', $this->isian($xp, 'name')->getAttribute('autocomplete'));
        $this->assertSame('email', $this->isian($xp, 'email')->getAttribute('autocomplete'));
        $this->assertSame('new-password', $this->isian($xp, 'password')->getAttribute('autocomplete'));
        $this->assertSame('new-password', $this->isian($xp, 'password_confirmation')->getAttribute('autocomplete'));

        // S1: Daftar tidak mengumpulkan telepon (formulir dan validasi tidak diubah di L-16c).
        $this->assertSame(0, $xp->query('//input[@type="tel"] | //input[@name="phone"]')->length, 'Isian telepon di Daftar adalah usul S1, bukan bagian L-16c.');
    }

    public function test_masuk_dan_lupa_sandi_memakai_autocomplete_yang_tepat(): void
    {
        $masuk = $this->xpath($this->get('/login')->assertOk()->getContent());
        $this->assertSame('username', $this->isian($masuk, 'email')->getAttribute('autocomplete'));
        $this->assertSame('current-password', $this->isian($masuk, 'password')->getAttribute('autocomplete'));

        $lupa = $this->xpath($this->get('/forgot-password')->assertOk()->getContent());
        $this->assertSame('email', $this->isian($lupa, 'email')->getAttribute('autocomplete'));
    }

    public function test_telepon_checkout_tamu_dan_inhouse_tetap_tel_national(): void
    {
        foreach (['checkout/data', 'inhouse/create'] as $nama) {
            $isi = file_get_contents(resource_path("views/$nama.blade.php"));
            $this->assertMatchesRegularExpression('/<input id="phone" name="phone" type="tel" inputmode="tel"[^>]*autocomplete="tel-national"/', $isi, "$nama: telepon harus tetap type=tel inputmode=tel autocomplete=tel-national (diawali +62 di sampingnya).");
        }
    }

    public function test_semua_nilai_autocomplete_di_resources_views_adalah_token_html_yang_sah(): void
    {
        $ditemukan = 0;
        $iter = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS));
        foreach ($iter as $berkas) {
            if (! str_ends_with($berkas->getPathname(), '.blade.php')) {
                continue;
            }
            preg_match_all('/\sautocomplete="([^"{]*)"/', file_get_contents($berkas->getPathname()), $m);
            foreach ($m[1] as $nilai) {
                $ditemukan++;
                foreach (preg_split('/\s+/', trim($nilai)) as $token) {
                    $this->assertContains($token, self::TOKEN_SAH, basename($berkas->getPathname()).": autocomplete=\"$nilai\" memuat token yang tidak sah/tak dikenal.");
                }
            }
        }
        $this->assertGreaterThan(15, $ditemukan);
    }
}
