<?php

namespace Tests\Feature\Mobile;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16c (T16): setiap tombol dan tautan ikon punya nama yang dapat dibaca pembaca layar (aria-label), dan ikon di HP cukup besar untuk
 * disentuh. Harness L-16 menghitung "noname" (tombol/tautan tanpa teks, aria-label, title, alt, atau sr-only): 86 di 40 halaman.
 *
 * Tes ini memeriksa HTML hasil render halaman publik, dashboard, profil, dan dashboard admin dengan pemeriksa nama aksesibel yang
 * sama maknanya. Ikon per halaman admin adalah lingkup L-16d dan elemen ruang kelas lingkup L-16a; halaman validasi sertifikat
 * dijaga di ValidasiSertifikatBundelTest.
 */
class NamaAksesibelTombolIkonTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private function dom(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /** Nama aksesibel sederhana: aria-label, aria-labelledby, teks (termasuk sr-only), title, alt gambar, atau <title> pada svg di dalamnya. */
    private function punyaNama(DOMElement $el, DOMXPath $xp): bool
    {
        if (trim($el->getAttribute('aria-label')) !== '' || trim($el->getAttribute('aria-labelledby')) !== '' || trim($el->getAttribute('title')) !== '') {
            return true;
        }
        if (trim(preg_replace('/\s+/u', ' ', $el->textContent)) !== '') {
            return true;
        }
        foreach ($xp->query('.//img[@alt] | .//*[local-name()="title"]', $el) as $anak) {
            if (trim($anak->getAttribute('alt') ?: $anak->textContent) !== '') {
                return true;
            }
        }

        return false;
    }

    /** Tombol dan tautan tanpa nama aksesibel pada HTML. */
    private function tanpaNama(string $html): array
    {
        $xp = $this->dom($html);
        $hasil = [];
        foreach ($xp->query('//button | //a[@href] | //*[@role="button"] | //input[@type="button" or @type="submit"][not(@value)]') as $el) {
            if (! $this->punyaNama($el, $xp)) {
                $hasil[] = '<'.$el->nodeName.' class="'.mb_substr($el->getAttribute('class'), 0, 70).'"'.($el->hasAttribute('href') ? ' href="'.$el->getAttribute('href').'"' : '').'>';
            }
        }

        return $hasil;
    }

    private function halaman(string $untuk): string
    {
        return match ($untuk) {
            'beranda' => $this->get('/')->assertOk()->getContent(),
            'tentang' => $this->get('/about')->assertOk()->getContent(),
            'katalog' => $this->get('/courses')->assertOk()->getContent(),
            'bantuan' => $this->get('/help-center')->assertOk()->getContent(),
            'dashboard' => $this->actingAs($this->makeUser('student'))->get(route('dashboard'))->assertOk()->getContent(),
            'profil' => $this->actingAs($this->makeUser('student'))->get(route('profile.edit'))->assertOk()->getContent(),
            'admin' => $this->actingAs($this->makeUser('admin'))->get(route('admin.dashboard'))->assertOk()->getContent(),
        };
    }

    public function test_halaman_publik_tidak_punya_tombol_atau_tautan_ikon_tanpa_nama(): void
    {
        foreach (['beranda', 'tentang', 'katalog', 'bantuan'] as $nama) {
            $this->assertSame([], $this->tanpaNama($this->halaman($nama)), "Halaman $nama punya tombol/tautan tanpa nama aksesibel.");
        }
    }

    public function test_dashboard_profil_dan_admin_tidak_punya_tombol_atau_tautan_ikon_tanpa_nama(): void
    {
        foreach (['dashboard', 'profil', 'admin'] as $nama) {
            $this->assertSame([], $this->tanpaNama($this->halaman($nama)), "Halaman $nama punya tombol/tautan tanpa nama aksesibel.");
        }
    }

    public function test_pemeriksa_menangkap_tombol_tanpa_nama_agar_tes_di_atas_bermakna(): void
    {
        $this->assertCount(3, $this->tanpaNama('<button><svg></svg></button><a href="/x"><svg></svg></a><button><svg><title></title></svg></button><button aria-label="Ok"></button><a href="/y">Teks</a>'));
    }

    public function test_label_spesifik_navigasi_publik_footer_dan_menu_ada_dan_berbahasa_indonesia(): void
    {
        $beranda = $this->halaman('beranda');

        foreach (['aria-label="Buka menu"', 'aria-label="Facebook Trilogika Edutama"', 'aria-label="Instagram Trilogika Edutama"', 'aria-label="TikTok Trilogika Edutama"',
            'aria-label="WhatsApp Trilogika Edutama"', 'aria-label="Kembali ke atas"', 'aria-label="Tutup menu"'] as $label) {
            $this->assertStringContainsString($label, $beranda, "Label $label hilang di beranda.");
        }
        // Tautan sosial yang membuka tab baru tidak boleh membocorkan window.opener.
        $this->assertSame(0, preg_match_all('/<a [^>]*target="_blank"(?![^>]*rel="[^"]*noopener)[^>]*>/', $beranda), 'Tautan target=_blank di beranda wajib rel="noopener".');
    }

    public function test_label_spesifik_navbar_peserta_dan_admin_notifikasi_dan_tutup_sidebar(): void
    {
        foreach (['dashboard', 'admin'] as $nama) {
            $html = $this->halaman($nama);
            foreach (['aria-label="Buka menu navigasi"', 'aria-label="Tutup menu navigasi"', 'aria-label="Menu akun"', 'aria-label="Notifikasi'] as $label) {
                $this->assertStringContainsString($label, $html, "Label $label hilang di halaman $nama.");
            }
        }
    }

    /** Survivor mutasi A3: area sentuh tombol "Tutup menu navigasi" di sidebar peserta DAN admin (ikon 24 px + padding 10 px x 2 = 44 px; margin menjaga posisi). */
    public function test_tombol_tutup_sidebar_peserta_dan_admin_berarea_sentuh_44px(): void
    {
        foreach (['dashboard' => 'peserta', 'admin' => 'admin'] as $nama => $peran) {
            $this->assertMatchesRegularExpression(
                '/aria-label="Tutup menu navigasi"\s+class="[^"]*\bp-2\.5 -m-2\.5\b/',
                $this->halaman($nama),
                "Sidebar $peran: tombol Tutup menu navigasi harus p-2.5 -m-2.5 (44 px).",
            );
        }
    }

    /**
     * Tinjauan: aria-haspopup menjanjikan popup (menu/dialog) yang panelnya tidak berperan sepadan (panel akun hanyalah <div> berisi tautan; panel menu
     * seluler tanpa role=dialog), jadi pembaca layar mengumumkan sesuatu yang tidak ada. Dibuang; tombol akun memakai aria-expanded yang dijaga Alpine.
     */
    public function test_tombol_menu_akun_dan_menu_seluler_tidak_menjanjikan_popup_yang_tidak_ada(): void
    {
        foreach (['dashboard', 'admin', 'beranda'] as $nama) {
            $this->assertStringNotContainsString('aria-haspopup', $this->halaman($nama), "Halaman $nama: aria-haspopup tanpa peran popup yang sepadan.");
        }
        foreach (['dashboard', 'admin'] as $nama) {
            $this->assertMatchesRegularExpression('/aria-label="Menu akun"[^>]*:aria-expanded="dropdownOpen"/', $this->halaman($nama), "Halaman $nama: tombol Menu akun butuh aria-expanded.");
        }
    }

    public function test_notifikasi_menyebut_jumlah_belum_dibaca(): void
    {
        $peserta = $this->makeUser('student');
        $peserta->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'App\\Notifications\\Contoh', 'data' => ['message' => 'Uji'], 'read_at' => null,
        ]);

        $html = $this->actingAs($peserta)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Notifikasi, 1 belum dibaca"', $html);
    }

    public function test_profil_tautan_kembali_bernama_dan_area_sentuh_44px_tanpa_menggeser_desktop(): void
    {
        $html = $this->halaman('profil');

        $this->assertStringContainsString('aria-label="Kembali ke dasbor"', $html);
        // padding 12 px + margin negatif 12 px: area 44 px, tata letak desktop tidak bergeser.
        $this->assertMatchesRegularExpression('/aria-label="Kembali ke dasbor" class="-m-3 p-3 /', $html);
    }

    public function test_target_sentuh_hp_aksi_utama_44px_dan_tombol_ikon_shell_44px(): void
    {
        $dashboard = $this->halaman('dashboard');
        // Hamburger (lg:hidden) dan lonceng: ikon 24 px + padding 10 px x 2 = 44 px; margin -2 px menjaga tinggi bilah atas.
        $this->assertMatchesRegularExpression('/aria-label="Buka menu navigasi"\s+class="[^"]*\bp-2\.5 -m-0\.5\b/', $dashboard);
        // Lonceng terlihat di desktop juga: padding/margin baru HANYA di bawah lg (tanpa awalan, lencana jumlah belum dibaca bergeser 2 px di desktop).
        $this->assertMatchesRegularExpression('/aria-label="Notifikasi[^"]*" class="[^"]*\bp-2 max-lg:p-2\.5 max-lg:-m-0\.5\b/', $dashboard);
        $this->assertDoesNotMatchRegularExpression('/aria-label="Notifikasi[^"]*" class="[^"]*(?<![\w:-])(?:p-2\.5|-m-0\.5)\b/', $dashboard, 'p-2.5/-m-0.5 tanpa awalan max-lg: menggeser lencana notifikasi di desktop.');

        $publik = $this->halaman('beranda');
        $this->assertMatchesRegularExpression('/class="lg:hidden p-2\.5 -m-0\.5" aria-label="Buka menu"/', $publik);

        // Aksi utama lain (HP saja): katalog Filter, profil Simpan/Ubah Kata Sandi, masuk Lupa Kata Sandi dan Ingat saya.
        $this->assertMatchesRegularExpression('/max-md:min-h-touch[^"]*"[^>]*>\s*Filter/', $this->halaman('katalog'));
        $this->assertSame(4, preg_match_all('/max-md:min-h-touch[^"]*"[^>]*>\s*(?:Simpan|Ubah Kata Sandi)/', $this->halaman('profil')));
    }

    public function test_halaman_masuk_lupa_password_dan_ingat_saya_berarea_sentuh_44px_di_hp(): void
    {
        $masuk = $this->get('/login')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/max-md:-my-3 max-md:py-3"\s+href="[^"]*forgot-password">\s*Lupa Kata Sandi\?/', $masuk);
        $this->assertStringContainsString('<label for="remember_me" class="inline-flex items-center cursor-pointer max-md:-my-3 max-md:py-3">', $masuk);
    }
}
