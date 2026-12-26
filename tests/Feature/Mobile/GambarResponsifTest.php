<?php

namespace Tests\Feature\Mobile;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * L-16c (T9, T10): gambar halaman publik di HP.
 *
 * T9: gambar hero khusus desktop (pembungkusnya `hidden lg:block`) tetap DIUNDUH di HP karena display:none tidak mencegah `<img src>` diminta.
 *     Perbaikan: `<picture>` dengan `<source media="(min-width: 1024px)">` dan `<img src>` GIF 1x1 (pola L-14): di bawah lg tidak ada
 *     `<source>` yang cocok sehingga nol permintaan jaringan.
 * T10: gambar terlalu besar (beranda 3.427 KB, tentang 3.906, daftar 1.973, masuk 776 di HP). Salinan WebP 640/960/1440 dengan srcset/sizes,
 *     width/height, `loading="lazy"` di bawah lipatan, hero TIDAK lazy, berkas asli tidak dihapus.
 *
 * Tes ini menjaga STRUKTUR dan berkasnya; bobot nyata per halaman dan pilihan srcset di peramban dibuktikan harness
 * `docs/paket-e/harness-l16c/e2e.cjs` (kelompok B).
 */
class GambarResponsifTest extends TestCase
{
    use RefreshDatabase;

    private const GIF = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';

    private const DASAR = 'img/symposium/images/';

    /** Hero khusus desktop: halaman => [nama gambar asli (relatif DASAR), lebar WebP yang dijanjikan di srcset]. */
    private const HERO = [
        '/' => ['hero/hero1.png', [640, 960, 1440]],
        '/about' => ['hero/hero2.png', [640, 960, 1440]],
        '/login' => ['hero/hero3.jpeg', [640, 960, 1024]],
        '/register' => ['hero/hero22.png', [640, 960, 1440]],
    ];

    /** Berkas asli yang TIDAK boleh dihapus (cadangan peramban tanpa WebP dan jalur pembalikan). */
    private const ASLI = ['hero/hero1.png', 'hero/hero2.png', 'hero/hero22.png', 'hero/hero3.jpeg', 'hero/about1.jpeg', 'contact-page/contact.jpg'];

    private function html(string $url): string
    {
        return $this->get($url)->assertOk()->getContent();
    }

    /** Blok <picture> yang memuat gambar asli ($asli) sebagai cadangan, atau null. */
    private function picture(string $html, string $asli): ?string
    {
        preg_match_all('~<picture>.*?</picture>~s', $html, $semua);
        foreach ($semua[0] as $blok) {
            if (str_contains($blok, self::DASAR.$asli)) {
                return $blok;
            }
        }

        return null;
    }

    /** Pasangan [url, lebar] dari atribut srcset berdeskriptor w. */
    private function kandidat(string $srcset): array
    {
        $hasil = [];
        foreach (explode(',', $srcset) as $bagian) {
            if (preg_match('~^\s*(\S+)\s+(\d+)w\s*$~', $bagian, $m)) {
                $hasil[] = [$m[1], (int) $m[2]];
            }
        }

        return $hasil;
    }

    private function jalurPublik(string $url): string
    {
        return public_path(ltrim((string) parse_url($url, PHP_URL_PATH), '/'));
    }

    public function test_hero_di_empat_halaman_adalah_picture_khusus_desktop_dengan_gif_cadangan(): void
    {
        foreach (self::HERO as $url => [$asli, $lebar]) {
            $blok = $this->picture($this->html($url), $asli);
            $this->assertNotNull($blok, "$url: gambar $asli harus berada di dalam <picture>.");

            preg_match_all('~<source\b([^>]*)>~', $blok, $sources);
            $this->assertCount(2, $sources[1], "$url: tepat dua <source> (WebP lalu berkas asli).");
            foreach ($sources[1] as $atribut) {
                // Syarat media memakai bentuk lama (min-width) yang dikenal semua peramban; bentuk rentang tidak dikenal Safari lama.
                $this->assertStringContainsString('media="(min-width: 1024px)"', $atribut, "$url: <source> hanya cocok di lg ke atas (= breakpoint lg Tailwind).");
            }
            $this->assertStringContainsString('type="image/webp"', $sources[1][0], "$url: <source> pertama = WebP.");
            $this->assertMatchesRegularExpression('~\ssizes="[^"]+"~', $sources[1][0], "$url: WebP wajib punya sizes.");
            $this->assertCount(count($lebar), $this->kandidat($this->srcsetDari($sources[1][0])), "$url: srcset WebP berdeskriptor w.");
            $this->assertStringNotContainsString('type=', $sources[1][1], "$url: <source> kedua = berkas asli tanpa type (cadangan tanpa WebP).");
            $this->assertStringContainsString(self::DASAR.$asli, $sources[1][1]);

            // <img> cadangan: GIF 1x1 (nol permintaan di HP) dan tidak lagi menunjuk berkas besar.
            $this->assertMatchesRegularExpression('~<img\s[^>]*src="'.preg_quote(self::GIF, '~').'"~', $blok, "$url: <img src> = GIF 1x1.");
            $this->assertMatchesRegularExpression('~<img\s[^>]*\swidth="\d+"[^>]*\sheight="\d+"~', $blok, "$url: <img> wajib width dan height (cegah CLS).");
            $this->assertDoesNotMatchRegularExpression('~<img\s[^>]*src="[^"]*(hero|about1|contact)[^"]*"~', $blok, "$url: <img src> tidak boleh berkas gambar besar.");
        }
    }

    private function srcsetDari(string $atributSource): string
    {
        $this->assertSame(1, preg_match('~\ssrcset="([^"]+)"~', $atributSource, $m), 'srcset tidak ditemukan.');

        return html_entity_decode($m[1]);
    }

    public function test_hero_tidak_lazy_dan_memakai_dimensi_asli_agar_rasio_terjaga(): void
    {
        foreach (self::HERO as $url => [$asli]) {
            $blok = $this->picture($this->html($url), $asli);
            $this->assertNotNull($blok);
            $this->assertStringNotContainsString('loading="lazy"', $blok, "$url: gambar hero di atas lipatan TIDAK boleh lazy.");
            $this->assertStringContainsString('fetchpriority="high"', $blok, "$url: hero diprioritaskan.");

            [$w, $h] = array_slice(getimagesize(public_path(self::DASAR.$asli)), 0, 2);
            $this->assertStringContainsString('width="'.$w.'" height="'.$h.'"', $blok, "$url: width/height = dimensi berkas asli ($w x $h).");
        }
    }

    public function test_gambar_bawah_lipatan_di_tentang_lazy_berukuran_dan_bersrcset(): void
    {
        $html = $this->html('/about');

        preg_match('~<img\b[^>]*about1-640\.webp[^>]*>~s', $html, $a);
        $this->assertNotEmpty($a, 'gambar about1 (WebP) tidak ditemukan.');
        $this->assertStringContainsString('loading="lazy"', $a[0]);
        $this->assertStringContainsString('width="1024" height="1024"', $a[0]);
        $this->assertStringContainsString('sizes="(min-width: 1024px) 266px, 50vw"', $a[0]);
        $this->assertCount(2, $this->kandidat($this->srcsetDari($a[0])), 'about1: srcset 640w dan 960w.');
        $this->assertStringContainsString('src="'.asset(self::DASAR.'hero/about1-640.webp').'"', $a[0], 'src = kandidat terkecil.');

        preg_match('~<img\b[^>]*contact-526\.webp[^>]*>~s', $html, $c);
        $this->assertNotEmpty($c, 'gambar contact (WebP) tidak ditemukan.');
        $this->assertStringContainsString('loading="lazy"', $c[0]);
        $this->assertStringContainsString('width="526" height="650"', $c[0]);

        // Tidak lagi memuat JPEG besar sebagai <img src>. Komentar HTML di sumber (mis. blok lama about1.jpeg) ikut keluar di respons, jadi dibuang dulu.
        $tampak = preg_replace('~<!--.*?-->~s', '', $html);
        $this->assertDoesNotMatchRegularExpression('~<img\b[^>]*(about1\.jpeg|contact\.jpg)~', $tampak);
    }

    public function test_thumbnail_kursus_unggulan_beranda_lazy(): void
    {
        // Beranda menampilkan 6 kursus terbit terbaru; thumbnail unggahan ada di bawah lipatan dan ukurannya tak terkendali.
        $kursus = \App\Models\Course::factory()->create(['status' => 'published', 'thumbnail' => 'thumbs/uji.jpg']);
        $html = $this->html('/');

        $this->assertMatchesRegularExpression('~<img\b[^>]*alt="'.preg_quote(e($kursus->title), '~').'"[^>]*loading="lazy"~', $html, 'thumbnail kursus unggulan berada di bawah lipatan: lazy (usul S6).');
    }

    public function test_semua_berkas_yang_dirujuk_ada_dan_lebarnya_sesuai_deskriptor_dan_tidak_memperbesar(): void
    {
        $diperiksa = 0;
        foreach (['/', '/about', '/login', '/register'] as $url) {
            $html = $this->html($url);
            preg_match_all('~\ssrcset="([^"]+)"~', $html, $semua);
            foreach ($semua[1] as $srcset) {
                foreach ($this->kandidat(html_entity_decode($srcset)) as [$u, $lebar]) {
                    $jalur = $this->jalurPublik($u);
                    $this->assertFileExists($jalur, "$url: $u dirujuk tetapi tidak ada.");
                    $this->assertSame($lebar, getimagesize($jalur)[0], "$url: deskriptor {$lebar}w tidak sama dengan lebar berkas $u.");

                    // Tidak memperbesar: lebar WebP <= lebar berkas asli bernama sama (hero1-960.webp -> hero1.png).
                    $nama = preg_replace('~-\d+\.webp$~', '', basename($jalur));
                    $asli = glob(dirname($jalur)."/$nama.{png,jpeg,jpg}", GLOB_BRACE);
                    $this->assertNotEmpty($asli, "Berkas asli untuk $u tidak ditemukan.");
                    $this->assertLessThanOrEqual(getimagesize($asli[0])[0], $lebar, "$u memperbesar gambar asli.");
                    $diperiksa++;
                }
            }
            // <source srcset> berkas asli (tanpa deskriptor) dan <img src> gambar hero/about/contact juga harus ada di disk.
            // (Gambar lain, mis. testimonials, di luar lingkup PR ini.)
            preg_match_all('~(?:src|srcset)="(https?://[^"\s,]+/(?:hero|contact-page)/[^"\s,]+\.(?:png|jpe?g|webp))"~', $html, $berkas);
            $this->assertNotEmpty($berkas[1], "$url: tidak ada rujukan gambar hero yang terdeteksi.");
            foreach ($berkas[1] as $u) {
                $this->assertFileExists($this->jalurPublik($u), "$url: $u dirujuk tetapi tidak ada.");
            }
        }
        $this->assertGreaterThanOrEqual(14, $diperiksa, 'Seluruh kandidat srcset di empat halaman harus terperiksa (3+3+3+3 hero, 2 about1).');
    }

    public function test_berkas_asli_tidak_dihapus_dan_total_webp_baru_wajar(): void
    {
        foreach (self::ASLI as $rel) {
            $this->assertFileExists(public_path(self::DASAR.$rel), "$rel (berkas asli) tidak boleh dihapus: cadangan peramban tanpa WebP dan jalur pembalikan.");
        }

        $total = 0;
        foreach (array_merge(glob(public_path(self::DASAR.'hero/*.webp')), glob(public_path(self::DASAR.'contact-page/*.webp'))) as $webp) {
            $ukuran = filesize($webp);
            $this->assertLessThanOrEqual(150 * 1024, $ukuran, basename($webp).' terlalu besar untuk gambar responsif.');
            $total += $ukuran;
        }
        $this->assertGreaterThan(0, $total);
        $this->assertLessThanOrEqual(3 * 1024 * 1024, $total, 'Total WebP baru dibatasi ±3 MB (riwayat Git dan paket rilis).');
    }

    public function test_transparansi_png_hero_terjaga_di_webp(): void
    {
        // Tanpa dukungan WebP di GD pengaman alfa ini harus GAGAL KERAS, bukan hilang diam-diam (aturan: tanpa tes yang dilewati).
        $this->assertTrue(function_exists('imagecreatefromwebp'), 'GD tanpa dukungan WebP: pengaman transparansi PNG tidak bisa diperiksa.');
        foreach (['hero/hero1-960.webp', 'hero/hero2-960.webp'] as $rel) {
            $gd = imagecreatefromwebp(public_path(self::DASAR.$rel));
            // Pojok PNG ini transparan penuh (alfa GD 127) dan pusatnya tubuh gambar yang opak: alfa tidak hilang saat konversi.
            $this->assertSame(127, (imagecolorat($gd, 0, 0) >> 24) & 0x7f, "$rel: pojok harus tetap transparan.");
            $this->assertSame(0, (imagecolorat($gd, intdiv(imagesx($gd), 2), intdiv(imagesy($gd), 2)) >> 24) & 0x7f, "$rel: pusat harus opak.");
        }
    }

    /**
     * Survivor mutasi G8: nilai `sizes` menentukan kandidat srcset yang dipilih peramban (bukan hanya keberadaannya). Hero beranda/tentang
     * tampil dalam kotak tetap `w-[900px]` (kandidat 960, bukan 1440); kolom masuk/daftar = setengah layar atau setinggi layar (sisi persegi
     * `object-cover`), sehingga `max(50vw, 100vh)`.
     */
    public function test_sizes_hero_sama_dengan_lebar_slot_desktop(): void
    {
        $harapan = ['/' => '900px', '/about' => '900px', '/login' => 'max(50vw, 100vh)', '/register' => 'max(50vw, 100vh)'];
        foreach ($harapan as $url => $sizes) {
            $this->assertSame(1, preg_match('~<source\b[^>]*type="image/webp"[^>]*>~', $this->html($url), $m), "$url: <source> WebP tidak ditemukan.");
            $this->assertStringContainsString('sizes="'.$sizes.'"', $m[0], "$url: sizes hero harus '$sizes' (lebar slot desktop), bukan nilai lain.");
        }
        // Kotak hero beranda/tentang memang 900 px, sehingga sizes="900px" bukan angka sembarang.
        foreach (['welcome', 'about'] as $tampilan) {
            $this->assertStringContainsString('w-[900px]', file_get_contents(resource_path("views/$tampilan.blade.php")), "$tampilan: kotak hero 900 px berubah; sesuaikan sizes.");
        }
    }

    /**
     * Tinjauan (Lighthouse seluler): `bg-hero-multisquare.png` (45 KB) adalah elemen LCP beranda/tentang di HP sekarang karena hero besar tidak diunduh lagi.
     * Diberi fetchpriority="high" dan width/height asli (1440x707; kelas w-full h-auto tetap menentukan tampilan, jadi desktop tidak bergeser).
     */
    public function test_latar_hero_elemen_lcp_di_hp_berprioritas_tinggi_dan_berdimensi(): void
    {
        [$lebar, $tinggi] = getimagesize(public_path(self::DASAR.'hero/bg-hero-multisquare.png'));
        foreach (['/', '/about'] as $url) {
            $this->assertSame(1, preg_match('~<img\s[^>]*src="[^"]*bg-hero-multisquare\.png"[^>]*>~', $this->html($url), $m), "$url: <img> latar hero tidak ditemukan.");
            $this->assertStringContainsString('fetchpriority="high"', $m[0], "$url: latar hero = elemen LCP di HP.");
            $this->assertStringContainsString('width="'.$lebar.'" height="'.$tinggi.'"', $m[0], "$url: width/height harus dimensi asli berkas.");
            $this->assertStringNotContainsString('loading="lazy"', $m[0], "$url: elemen LCP tidak boleh lazy.");
            $this->assertStringContainsString('h-auto w-full', $m[0], "$url: kelas h-auto w-full yang menentukan tampilan (desktop tidak bergeser) harus tetap.");
        }
    }

    public function test_skrip_pembuat_webp_menyatakan_semua_salinan_ada_dan_berlebar_benar(): void
    {
        $proses = new Process([PHP_BINARY, base_path('docs/paket-e/harness-l16c/make-webp.php'), '--cek'], base_path());
        $proses->run();

        $this->assertSame(0, $proses->getExitCode(), $proses->getErrorOutput().$proses->getOutput());
    }
}
