<?php

namespace Tests\Feature\Kelas;

use Tests\TestCase;

/**
 * L-16b: kelas dan aturan CSS yang ditambahkan butir 4.2 dan 4.3 harus ada di CSS TERKOMPILASI yang DI-COMMIT (hosting cPanel tanpa Node:
 * yang dilayani adalah public/build, bukan hasil `npm run build` di server). Pola yang sama dengan M35 di PenyintasMutasiKelasHpTest, diperluas ke dua
 * berkas yang tidak dicakupnya (komponen unggah baru dan form Tugas Akhir) dan ke aturan CSS kustom materi teks.
 *
 * Tes ini gagal bila `public/build` tidak dibangun ulang sesudah menambah kelas (Tailwind hanya memindai resources/views/**; resources/js tidak dipindai).
 */
class CssBuildL16bTest extends TestCase
{
    /** Token tanpa gaya apa pun di CSS (penanda atau kelas lama): sengaja diabaikan. */
    private const TANPA_GAYA = ['unggah-berkas'];

    private function css(): string
    {
        $manifest = json_decode((string) file_get_contents(base_path('public/build/manifest.json')), true);
        $berkas = base_path('public/build/'.$manifest['resources/css/app.css']['file']);
        $this->assertFileExists($berkas, 'manifest.json menunjuk berkas CSS yang tidak ada.');

        return (string) file_get_contents($berkas);
    }

    private function ada(string $css, string $token): bool
    {
        return str_contains($css, '.'.preg_replace('/([^a-zA-Z0-9_-])/', '\\\\$1', $token));
    }

    /** @return list<string> token kelas statis (dari atribut class="...") sebuah berkas Blade. */
    private function tokenStatis(string $jalur): array
    {
        preg_match_all('/(?<![:\w@-])class="([^"]*)"/', (string) file_get_contents(base_path($jalur)), $atribut);
        $token = [];
        foreach ($atribut[1] as $nilai) {
            foreach (preg_split('/\s+/', trim($nilai)) ?: [] as $t) {
                // Lewati sisipan Blade ({{ }}) dan token yang bukan nama kelas utilitas.
                if ($t !== '' && preg_match('/^[a-z0-9:\/\[\]\.%_-]+$/i', $t) === 1 && preg_match('/[a-z]/i', $t) === 1) {
                    $token[$t] = true;
                }
            }
        }

        return array_keys($token);
    }

    public function test_semua_kelas_komponen_unggah_dan_form_tugas_akhir_ada_di_css_yang_di_commit(): void
    {
        $css = $this->css();
        $hilang = [];
        foreach (['resources/views/components/unggah-berkas.blade.php', 'resources/views/livewire/classroom/submission-form.blade.php'] as $view) {
            foreach ($this->tokenStatis($view) as $token) {
                if (in_array($token, self::TANPA_GAYA, true)) {
                    continue;
                }
                $this->ada($css, $token) || $hilang[$view][] = $token;
            }
        }

        $this->assertSame([], $hilang, 'Kelas yang tidak ada di public/build (jalankan npm run build dan commit public/build).');
    }

    public function test_kelas_bervarian_baru_pada_form_tugas_dan_materi_teks_ada_di_css_yang_di_commit(): void
    {
        $css = $this->css();

        foreach ([
            'max-lg:min-h-[44px]', 'max-lg:min-h-[48px]', 'max-lg:inline-flex', 'max-lg:items-center', 'max-lg:px-2',
            'lg:prose-lg', 'disabled:opacity-50', 'disabled:cursor-not-allowed',
            'min-h-[44px]', 'h-16', 'w-16', 'object-cover', 'transition-[width]', 'duration-150', 'text-emerald-600', 'bg-indigo-600', 'text-red-600',
        ] as $token) {
            $this->assertTrue($this->ada($css, $token), "`{$token}` tidak ada di CSS build: jalankan npm run build dan commit public/build.");
        }
    }

    public function test_aturan_css_kustom_materi_teks_ada_di_build_dengan_media_query_yang_benar(): void
    {
        $css = $this->css();

        // Pembungkus tabel: menggulir di HP, tidak membentuk kotak dari lg (desktop 0 piksel beda).
        $this->assertStringContainsString('.tabel-gulir{max-width:100%;overflow-x:auto}', $css);
        $this->assertStringContainsString('@media(min-width:1024px){.tabel-gulir{display:contents}}', $css);

        // Tautan dan teks panjang dipatahkan hanya di bawah lg; sel tabel (td/th) tidak termasuk; blok kode/gambar/iframe max-width 100%.
        $this->assertSame(1, preg_match('/@media\(max-width:1023\.98px\)\{\.materi-teks :is\((?<teks>[^)]*)\)\{overflow-wrap:anywhere\}\.materi-teks :is\((?<blok>[^)]*)\)\{max-width:100%\}\}/', $css, $m), 'Aturan HP materi teks tidak ditemukan di CSS build.');
        $teks = explode(',', $m['teks']);
        foreach (['p', 'li', 'a', 'blockquote'] as $tag) {
            $this->assertContains($tag, $teks);
        }
        foreach (['td', 'th', 'table'] as $tag) {
            $this->assertNotContains($tag, $teks);
        }
        foreach (['pre', 'img', 'iframe', 'video', 'figure'] as $tag) {
            $this->assertContains($tag, explode(',', $m['blok']));
        }
    }

    public function test_blok_hp_miring_l16a_tetap_blok_media_landscape_terakhir_dan_blok_l16b_tidak_menimpanya(): void
    {
        // KerangkaKelasHpTest mengambil blok @media (orientation: landscape) and (max-height: 500px) and (max-width: 1023px) TERAKHIR sebagai aturan L-16a.
        // Aturan HP miring L-16b (bar PDF) memakai penulisan kueri yang berbeda supaya tidak menjadi blok terakhir itu.
        $sumber = (string) file_get_contents(resource_path('css/app.css'));
        preg_match_all('/@media \(orientation: landscape\) and \(max-height: 500px\) and \(max-width: 1023px\) \{/', $sumber, $sama);
        preg_match_all('/@media \(max-width: 1023px\) and \(max-height: 500px\) and \(orientation: landscape\) \{/', $sumber, $l16b);
        $this->assertGreaterThanOrEqual(1, count($l16b[0]), 'Blok HP miring L-16b memakai penulisan kueri yang berbeda dari L-16a.');
        $this->assertSame(2, count($sama[0]), 'Blok L-16a (variabel di @layer base dan aturan HP miring) tetap dua dan tidak bertambah.');
    }
}
