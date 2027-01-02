<?php

namespace Tests\Feature\Mobile;

use App\Models\PromoCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Rapi-rapi K6 (sisa audit PR #72/#73, S27): atribut `lang` dokumen HTML.
 *
 * layouts/symposium.blade.php (dipakai beranda, tentang, daftar kursus, promo, Pusat Bantuan, dan validasi sertifikat) memakai
 * `<html lang="en">` padahal seluruh isinya berbahasa Indonesia: pembaca layar memakai suara dan aturan baca bahasa Inggris, dan peramban
 * menawarkan terjemahan. Kini `lang="id"`. Dokumen lain sudah benar (`id` tetap, atau mengikuti locale aplikasi yang dikunci `id`).
 *
 * Tes ini menyapu SEMUA berkas Blade yang memuat `<html` (supaya dokumen baru yang lupa `lang` tertangkap) dan memeriksa HTML nyata halaman
 * yang memakai layout symposium. Tanpa HTTP keluar.
 */
class RapiRapiLangDokumenTest extends TestCase
{
    use RefreshDatabase;

    /** Ungkapan lang yang mengikuti locale aplikasi (config/app.php mengunci locale `id`). */
    private const LANG_LOCALE = "lang=\"{{ str_replace('_', '-', app()->getLocale()) }}\"";

    /** @return array<string, string> jalur relatif => isi, untuk setiap berkas Blade yang memuat tag <html. */
    private function dokumenHtml(): array
    {
        $akar = resource_path('views');
        $hasil = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($akar, RecursiveDirectoryIterator::SKIP_DOTS)) as $berkas) {
            if (! str_ends_with($berkas->getFilename(), '.blade.php')) {
                continue;
            }
            $isi = (string) file_get_contents($berkas->getPathname());
            if (preg_match('/<html\b/i', $isi)) {
                $hasil[ltrim(str_replace($akar, '', $berkas->getPathname()), '/')] = $isi;
            }
        }
        ksort($hasil);

        return $hasil;
    }

    public function test_locale_aplikasi_dikunci_indonesia_sehingga_lang_yang_mengikuti_locale_berarti_id(): void
    {
        $this->assertSame('id', config('app.locale'));
        $this->assertSame('id', app()->getLocale());
    }

    public function test_semua_dokumen_html_punya_lang_id_atau_mengikuti_locale_dan_tidak_ada_yang_en(): void
    {
        $dokumen = $this->dokumenHtml();

        // Jumlah dikunci supaya dokumen HTML BARU ikut diperiksa (tes ini gagal bila ada layout baru: tambahkan ke daftar sesudah memeriksa lang-nya).
        $this->assertCount(17, $dokumen, 'Daftar dokumen HTML berubah: '.implode(', ', array_keys($dokumen)));

        foreach ($dokumen as $jalur => $isi) {
            // Satu baris saja: ungkapan locale memuat `->` (app()->getLocale()) yang memotong pola `[^>]*>` di tengah atribut.
            $this->assertSame(1, preg_match('/<html\b[^\n]*/i', $isi, $tag), "{$jalur}: tag <html> tidak ditemukan.");
            $this->assertStringNotContainsString('lang="en"', $tag[0], "{$jalur}: <html lang=\"en\"> pada halaman berbahasa Indonesia.");
            $this->assertTrue(
                str_contains($tag[0], 'lang="id"') || str_contains($tag[0], self::LANG_LOCALE),
                "{$jalur}: <html> harus memuat lang=\"id\" atau mengikuti locale aplikasi. Ditemukan: {$tag[0]}"
            );
        }
    }

    public function test_layout_symposium_memakai_lang_id_tetap(): void
    {
        $isi = (string) file_get_contents(resource_path('views/layouts/symposium.blade.php'));

        // Bahasa tetap id. translate="no" dari paket UI dicabut (pemilik justru ingin pilihan bahasa, 2 Januari 2027): peramban boleh menawarkan terjemahan.
        $this->assertSame(1, substr_count($isi, '<html lang="id">'));
        $this->assertStringNotContainsString('lang="en"', $isi);
    }

    public function test_tidak_ada_atribut_lang_di_luar_tag_html_yang_menyatakan_bahasa_inggris(): void
    {
        // Potongan teks berbahasa lain (mis. kutipan) boleh memakai lang sendiri; yang tidak boleh: lang="en" di mana pun pada view.
        $akar = resource_path('views');
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($akar, RecursiveDirectoryIterator::SKIP_DOTS)) as $berkas) {
            // Pengecualian: tombol "English" di pilihan bahasa memang berbahasa Inggris dan benar bertanda lang="en".
            if (str_ends_with($berkas->getFilename(), '.blade.php') && ! str_ends_with(str_replace('\\', '/', $berkas->getPathname()), 'components/frontend/pilihan-bahasa.blade.php')) {
                $this->assertStringNotContainsString('lang="en"', (string) file_get_contents($berkas->getPathname()), $berkas->getPathname());
            }
        }
    }

    /** @return array<string, array{0: string}> */
    public static function halamanSymposium(): array
    {
        return [
            'beranda' => ['/'],
            'tentang' => ['/about'],
            'daftar kursus' => ['/courses'],
            'Pusat Bantuan' => ['/help-center'],
            'validasi sertifikat' => ['/certificate/validate'],
            'promo' => ['/promos/promo-bahasa-uji'],
            'masuk' => ['/login'],
            'daftar' => ['/register'],
        ];
    }

    #[DataProvider('halamanSymposium')]
    public function test_halaman_publik_mengirim_html_lang_id(string $jalur): void
    {
        Cache::flush();
        PromoCode::create([
            'code' => 'BAHASAUJI', 'slug' => 'promo-bahasa-uji', 'name' => 'Promo Bahasa Uji', 'value' => 10,
            'is_percentage' => true, 'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);

        $respons = $this->get($jalur)->assertOk();

        $this->assertSame(1, preg_match('/<html\b[^>]*>/i', $respons->getContent(), $tag));
        $this->assertStringContainsString('lang="id"', $tag[0], "{$jalur}: html harus lang=\"id\" tetapi ditemukan {$tag[0]}");
        $this->assertStringNotContainsString('lang="en"', $respons->getContent());
    }
}
