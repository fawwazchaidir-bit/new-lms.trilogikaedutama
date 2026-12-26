<?php

namespace Tests\Feature\Mobile;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16c (T11): tinggi layar di HP dan preloader.
 *
 * `h-screen` (100vh) di Safari iOS dan Chrome Android lebih tinggi daripada layar yang terlihat (bilah alamat), sehingga dasar halaman
 * tertutup. Kelas `h-screen h-[100dvh]` seperti di instruksi TIDAK bekerja di repo ini: Tailwind menerbitkan `.h-[100dvh]` SEBELUM
 * `.h-screen` di CSS hasil build, sehingga vh tetap menang pada spesifisitas yang sama. Yang terbukti menang (diukur di Chromium
 * dengan getComputedStyle) adalah varian `supports-[height:100dvh]:h-[100dvh]`, karena varian terbit di area belakang CSS.
 * Tes di sini menjaga bentuk kelas, urutan di CSS hasil build, dan skrip preloader (hilang pada DOMContentLoaded atau 1,5 detik).
 */
class TinggiLayarDanPreloaderTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private const LAYOUT_DVH = ['app', 'user', 'admin'];

    private const KELAS_DVH = 'h-screen supports-[height:100dvh]:h-[100dvh]';

    private function layout(string $nama): string
    {
        return file_get_contents(resource_path("views/layouts/$nama.blade.php"));
    }

    /** Isi CSS hasil build yang dirujuk manifest (tanpa menyebut nama berhash). */
    private function cssBuild(): string
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);

        return file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file']));
    }

    public function test_tiga_layout_memakai_h_screen_dengan_varian_dvh_dan_tidak_ada_h_screen_telanjang(): void
    {
        foreach (self::LAYOUT_DVH as $nama) {
            $isi = $this->layout($nama);

            $this->assertSame(1, substr_count($isi, self::KELAS_DVH), "layouts/$nama: kelas tinggi layar harus '".self::KELAS_DVH."' tepat sekali.");
            $this->assertSame(
                0,
                preg_match_all('/(?<![\w-])h-screen(?!\s+supports-\[height:100dvh\]:h-\[100dvh\])/', $isi),
                "layouts/$nama: ada h-screen tanpa varian dvh (di HP bagian bawah tertutup bilah peramban)."
            );
            $this->assertDoesNotMatchRegularExpression('/(?<![\w:-])h-\[100dvh\]/', $isi, "layouts/$nama: h-[100dvh] tanpa varian supports- kalah dari .h-screen di CSS hasil build (urutan terbit).");
        }
    }

    public function test_css_build_menerbitkan_varian_dvh_sesudah_h_screen_agar_dvh_menang(): void
    {
        $css = $this->cssBuild();

        $posisiVh = strpos($css, '.h-screen{height:100vh}');
        $this->assertNotFalse($posisiVh, '.h-screen{height:100vh} tidak ada di CSS hasil build.');

        $this->assertSame(1, preg_match('/@supports\s*\(height:\s*100dvh\)\s*\{\s*\.supports-\\\\\[height\\\\:100dvh\\\\\]\\\\:h-\\\\\[100dvh\\\\\]\s*\{\s*height:\s*100dvh\s*;?\s*\}\s*\}/', $css, $cocok, PREG_OFFSET_CAPTURE),
            'Varian supports-[height:100dvh]:h-[100dvh] tidak terbit di CSS hasil build (jalankan npm run build dari storage/framework/views kosong).');
        $this->assertGreaterThan($posisiVh, $cocok[0][1], 'Aturan @supports dvh harus terbit SESUDAH .h-screen supaya dvh menang pada spesifisitas sama.');
    }

    public function test_css_preloader_memakai_vh_lalu_dvh_di_tiga_layout(): void
    {
        foreach (self::LAYOUT_DVH as $nama) {
            $this->assertMatchesRegularExpression(
                '/#preloader\s*\{[^}]*height:\s*100vh;\s*height:\s*100dvh;/s',
                $this->layout($nama),
                "layouts/$nama: tinggi preloader harus 'height: 100vh;' (cadangan) lalu 'height: 100dvh;'."
            );
        }
    }

    public function test_skrip_preloader_hilang_pada_domcontentloaded_atau_satu_setengah_detik_dan_tidak_menunggu_load(): void
    {
        foreach (self::LAYOUT_DVH as $nama) {
            $isi = $this->layout($nama);

            $this->assertStringContainsString("document.addEventListener('DOMContentLoaded', hide)", $isi, "layouts/$nama: preloader harus hilang pada DOMContentLoaded.");
            $this->assertStringContainsString('setTimeout(hide, 1500)', $isi, "layouts/$nama: batas paling lama 1,5 detik.");
            $this->assertStringContainsString("preloader.style.pointerEvents = 'none'", $isi, "layouts/$nama: preloader yang memudar tidak boleh menahan sentuhan.");
            $this->assertDoesNotMatchRegularExpression('/addEventListener\(\s*[\'"]load[\'"]/', $isi, "layouts/$nama: tidak boleh menunggu event load (semua gambar).");
            $this->assertSame(1, substr_count($isi, '<noscript><style>#preloader { display: none; }</style></noscript>'), "layouts/$nama: tanpa JavaScript preloader tidak pernah hilang.");
            // Spesifisitas sama (#preloader): aturan noscript harus terbit SESUDAH aturan "#preloader { ... display: flex }" supaya menang.
            $this->assertGreaterThan(strpos($isi, '#preloader {'), strpos($isi, '<noscript><style>#preloader'), "layouts/$nama: noscript harus sesudah CSS #preloader.");
        }
    }

    /** Survivor mutasi L7: preloader yang sudah memudar dilepas dari DOM 600 ms kemudian (bukan menggantung transparan menutupi halaman). */
    public function test_preloader_dilepas_dari_dom_600ms_sesudah_memudar_di_tiga_layout(): void
    {
        foreach (self::LAYOUT_DVH as $nama) {
            $this->assertStringContainsString('setTimeout(function () { preloader.remove(); }, 600);', $this->layout($nama), "layouts/$nama: preloader harus dilepas 600 ms sesudah mulai memudar.");
        }
    }

    public function test_skrip_preloader_ditaruh_tepat_sesudah_elemen_agar_batas_waktu_tidak_menunggu_skrip_lain(): void
    {
        foreach (self::LAYOUT_DVH as $nama) {
            $isi = $this->layout($nama);
            $this->assertMatchesRegularExpression('/<div id="preloader"><\/div>\s*<script>\s*\/\/ Preloader \(L-16c\)/', $isi, "layouts/$nama: skrip preloader harus langsung sesudah #preloader.");
        }
    }

    public function test_halaman_dashboard_peserta_dan_admin_memuat_skrip_dan_kelas_baru(): void
    {
        $peserta = $this->makeUser('student');
        $admin = $this->makeUser('admin');

        foreach ([$this->actingAs($peserta)->get(route('dashboard')), $this->actingAs($admin)->get(route('admin.dashboard'))] as $respons) {
            $respons->assertOk();
            $html = $respons->getContent();
            $this->assertSame(1, substr_count($html, self::KELAS_DVH));
            $this->assertStringContainsString('setTimeout(hide, 1500)', $html);
            $this->assertSame(1, substr_count($html, '<div id="preloader"></div>'));
        }
    }

    public function test_meta_viewport_semua_dokumen_tetap_dapat_diperbesar_pengguna(): void
    {
        $diperiksa = 0;
        $iter = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS));
        foreach ($iter as $berkas) {
            $jalur = $berkas->getPathname();
            if (! str_ends_with($jalur, '.blade.php') || str_contains($jalur, '/views/emails/')) {
                continue;
            }
            if (preg_match('/<meta name="viewport"[^>]*>/', file_get_contents($jalur), $m) === 1) {
                $diperiksa++;
                $this->assertStringContainsString('width=device-width, initial-scale=1', $m[0], basename($jalur));
                $this->assertDoesNotMatchRegularExpression('/user-scalable|maximum-scale|minimum-scale/i', $m[0], basename($jalur).': pengguna harus tetap bisa memperbesar halaman (aturan 6).');
            }
        }
        $this->assertGreaterThanOrEqual(11, $diperiksa);
    }
}
