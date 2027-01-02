<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Permintaan pemilik (2 Januari 2027): pilihan bahasa seperti oss.go.id, dropdown "ID" dengan "Bahasa Indonesia" dan "English" di navbar
 * beranda (desktop) dan di panel menu HP. English = Google Translate yang DIMUAT MALAS (hanya setelah pengunjung memilih English).
 * Sakelar TRANSLATE_SWITCHER_ENABLED bawaan mati. Perilaku di peramban (memilih, kuki, pemuatan malas, HP) diukur harness Chromium
 * docs/paket-e/harness-bahasa/e2e.cjs; yang dikunci di sini adalah markup dan kontrak yang menjadikan perilaku itu mungkin.
 */
class PilihanBahasaTest extends TestCase
{
    use RefreshDatabase;

    private const HALAMAN = ['/', '/about', '/courses', '/help-center'];

    public function test_bawaan_mati_tidak_ada_pilihan_bahasa_dan_tidak_ada_jejak_google_translate(): void
    {
        $this->assertFalse(config('terjemahan.aktif'));

        foreach (self::HALAMAN as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            foreach (['data-pilihan-bahasa', 'lmsBahasa', 'translate.google', 'googtrans', 'Pilih bahasa'] as $jejak) {
                $this->assertStringNotContainsString($jejak, $html, "$url: sakelar mati tidak boleh meninggalkan \"$jejak\".");
            }
        }
    }

    public function test_sakelar_hidup_menampilkan_dropdown_desktop_dan_pilihan_di_panel_hp(): void
    {
        config(['terjemahan.aktif' => true]);

        foreach (self::HALAMAN as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertSame(1, preg_match_all('/data-pilihan-bahasa(?!-)/', $html), "$url: satu dropdown desktop.");
            $this->assertSame(1, substr_count($html, 'data-pilihan-bahasa-hp'), "$url: satu blok pilihan di panel HP.");
            foreach (['Bahasa Indonesia', 'English', 'aria-label="Pilih bahasa / Select language"', 'window.lmsBahasa.pilih(\'en\')', 'window.lmsBahasa.pilih(\'id\')'] as $isi) {
                $this->assertStringContainsString($isi, $html, "$url: memuat \"$isi\".");
            }
            // Dropdown desktop hanya dari lg (navbar desktop); di HP pilihannya ada di panel menu, bukan di header yang sempit.
            $this->assertMatchesRegularExpression('/<div class="relative hidden lg:block"[^>]*data-pilihan-bahasa/', $html, "$url: dropdown desktop hidden lg:block.");
            // Label pilihan tidak ikut diterjemahkan: kedua wadah translate="no".
            $this->assertMatchesRegularExpression('/translate="no"[^>]*data-pilihan-bahasa(?!-hp)/', $html);
            $this->assertMatchesRegularExpression('/translate="no"[^>]*data-pilihan-bahasa-hp/', $html);
        }
    }

    public function test_google_translate_dimuat_malas_tidak_ada_tag_skrip_google_statis(): void
    {
        config(['terjemahan.aktif' => true]);
        $html = $this->get('/')->assertOk()->getContent();

        // Tidak ada <script src> atau <link> ke Google untuk terjemahan: alamatnya hanya ada di dalam fungsi yang disisipkan saat pengunjung memilih English.
        $this->assertDoesNotMatchRegularExpression('#<(?:script|link|iframe|img)\b[^>]*translate\.(?:google|googleapis)#i', $html);
        $this->assertSame(1, substr_count($html, 'translate.google.com/translate_a/element.js'), 'Alamat element.js muncul tepat sekali (di fungsi muatGoogle).');
        $this->assertStringContainsString('if (sekarang() === TARGET)', $html, 'Pemuatan dijaga oleh pilihan pengunjung (cookie lms_bahasa=en).');
        $this->assertStringContainsString('bacaKuki(PILIHAN) === TARGET', $html);
        // Tanpa pilihan, tidak ada yang memuat: selain definisinya, muatGoogle hanya dirujuk di dalam blok penjaga itu.
        $this->assertSame(3, substr_count($html, 'muatGoogle'), 'muatGoogle: satu definisi dan dua rujukan (langsung dan saat DOMContentLoaded).');
        $this->assertSame(2, substr_count(substr($html, (int) strpos($html, 'if (sekarang() === TARGET) {')), 'muatGoogle'), 'Kedua rujukan ada di bawah penjaga.');
    }

    public function test_tag_html_tidak_memblokir_terjemahan_dan_merek_serta_kontak_tidak_diterjemahkan(): void
    {
        foreach ([false, true] as $aktif) {
            config(['terjemahan.aktif' => $aktif]);
            $html = $this->get('/')->assertOk()->getContent();

            $this->assertStringContainsString('<html lang="id">', $html);
            $this->assertStringNotContainsString('name="google" content="notranslate"', $html);
            $this->assertStringContainsString('<span class="text-md font-bold text-midnight-navy dark:text-white" translate="no">LMS Trilogika</span>', $html);
            $this->assertStringContainsString('<strong translate="no">Trilogika Edutama</strong>', $html);
            $this->assertStringContainsString('href="mailto:info@trilogikaedutama.id" translate="no"', $html);
            $this->assertMatchesRegularExpression('/<span class="text-white\/70 text-sm" translate="no">\s*Grha Trilogika/', $html);
        }
    }

    public function test_halaman_program_dan_kebijakan_privasi_tidak_memuat_pilihan_bahasa(): void
    {
        config(['terjemahan.aktif' => true]);
        $html = $this->get('/kebijakan-privasi')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-pilihan-bahasa', $html);
        $this->assertStringNotContainsString('translate.google', $html);
    }

    public function test_kelas_tailwind_pilihan_bahasa_sudah_ada_di_css_yang_di_commit(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('public/build/manifest.json')), true);
        $css = (string) file_get_contents(base_path('public/build/'.$manifest['resources/css/app.css']['file']));
        $hilang = [];

        foreach (['pilihan-bahasa.blade.php'] as $berkas) {
            $isi = (string) file_get_contents(resource_path('views/components/frontend/'.$berkas));
            // Kelas statis (class="...") dan kelas bersyarat Alpine (:class="... 'kelas-a kelas-b' ...").
            preg_match_all('/(?<![:\w-])class="([^"]*)"/', $isi, $statis);
            preg_match_all('/:class="([^"]*)"/', $isi, $dinamis);
            $nilaiKelas = $statis[1];
            foreach ($dinamis[1] as $ekspresi) {
                preg_match_all("/'([^']+)'/", $ekspresi, $literal);
                // 'id' dan 'en' adalah nilai pembanding bahasa, bukan kelas.
                $nilaiKelas = array_merge($nilaiKelas, array_diff($literal[1], ['id', 'en']));
            }
            foreach ($nilaiKelas as $nilai) {
                foreach (preg_split('/\s+/', trim($nilai)) ?: [] as $token) {
                    if ($token !== '' && ! str_contains($css, '.'.preg_replace('/([^a-zA-Z0-9_-])/', '\\\\$1', $token))) {
                        $hilang[$token] = true;
                    }
                }
            }
        }

        $this->assertSame([], array_keys($hilang), 'Kelas Tailwind yang belum ada di public/build (butuh npm run build atau ganti kelas).');
    }

    public function test_sakelar_tercatat_di_env_example_dan_config_bawaan_mati(): void
    {
        $this->assertStringContainsString('TRANSLATE_SWITCHER_ENABLED=false', (string) file_get_contents(base_path('.env.example')));
        $config = (string) file_get_contents(config_path('terjemahan.php'));
        $this->assertStringContainsString("env('TRANSLATE_SWITCHER_ENABLED', false)", $config);
    }
}
