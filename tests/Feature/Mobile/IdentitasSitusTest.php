<?php

namespace Tests\Feature\Mobile;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16c (T17): identitas situs. `public/favicon.ico` dulu 0 byte, tidak ada ikon layar utama iOS, tidak ada `theme-color`.
 *
 * Satu partial (`layouts/partials/identitas`) memasang ketiganya, dan SETIAP dokumen HTML aplikasi wajib memuat partial itu
 * (tes menyisir seluruh `resources/views`, jadi layout baru di masa depan ikut terjaga). Berkas biner dibuat oleh
 * `docs/paket-e/harness-l16c/make-icons.php` dan di-commit (produksi cPanel tanpa Node).
 */
class IdentitasSitusTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private const PARTIAL = 'layouts.partials.identitas';

    private function viewsDir(): string
    {
        return resource_path('views');
    }

    /** Semua berkas Blade yang berisi `<head` sungguhan (dokumen HTML penuh), tanpa surel (surel bukan halaman web). */
    private function dokumenHtml(): array
    {
        $hasil = [];
        $iter = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->viewsDir(), \FilesystemIterator::SKIP_DOTS));
        foreach ($iter as $berkas) {
            $jalur = str_replace('\\', '/', $berkas->getPathname());
            if (! str_ends_with($jalur, '.blade.php') || str_contains($jalur, '/views/emails/')) {
                continue;
            }
            if (preg_match('/<head[\s>]/', file_get_contents($jalur)) === 1) {
                $hasil[] = $jalur;
            }
        }
        sort($hasil);

        return $hasil;
    }

    private function jumlahTag(string $html): array
    {
        return [
            'icon' => preg_match_all('/<link rel="icon" href="[^"]*favicon\.ico[^"]*"/', $html),
            'apple' => preg_match_all('/<link rel="apple-touch-icon" href="[^"]*apple-touch-icon\.png[^"]*"/', $html),
            'tema' => preg_match_all('/<meta name="theme-color" content="#8C1C1C"/', $html),
        ];
    }

    public function test_partial_memuat_ikon_tab_ikon_layar_utama_dan_theme_color_merek(): void
    {
        $isi = file_get_contents($this->viewsDir().'/layouts/partials/identitas.blade.php');

        $this->assertStringContainsString("<link rel=\"icon\" href=\"{{ asset('favicon.ico') }}\"", $isi);
        $this->assertStringContainsString("<link rel=\"apple-touch-icon\" href=\"{{ asset('apple-touch-icon.png') }}\"", $isi);
        $this->assertStringContainsString('<meta name="theme-color" content="#8C1C1C">', $isi);
    }

    public function test_theme_color_sama_dengan_warna_primary_tailwind(): void
    {
        $this->assertMatchesRegularExpression('/primary:\s*\'#8C1C1C\'/', file_get_contents(base_path('tailwind.config.js')), 'theme-color harus warna merek (primary).');
    }

    public function test_setiap_dokumen_html_memuat_partial_identitas_dan_tidak_ada_shortcut_icon_lama(): void
    {
        $dokumen = $this->dokumenHtml();
        // Penjaga daftar: bila ada layout dihapus/ditambah tes tetap bermakna, tetapi daftar yang dikenal pada L-16c tidak boleh menyusut.
        $dikenal = ['auth/login', 'auth/register', 'layouts/admin', 'layouts/app', 'layouts/blank', 'layouts/classroom', 'layouts/guest', 'layouts/landing', 'layouts/program', 'layouts/symposium', 'layouts/user'];
        foreach ($dikenal as $nama) {
            $this->assertContains(str_replace('\\', '/', $this->viewsDir()).'/'.$nama.'.blade.php', $dokumen, "Dokumen $nama tidak terdeteksi.");
        }

        foreach ($dokumen as $jalur) {
            $isi = file_get_contents($jalur);
            $this->assertSame(1, substr_count($isi, "@include('".self::PARTIAL."')"), basename($jalur).' wajib memuat @include partial identitas tepat sekali.');
            $this->assertStringNotContainsString('shortcut icon', $isi, basename($jalur).' masih memuat tautan ikon lama (dua ikon bersaing).');
        }
    }

    public function test_favicon_ico_sah_berisi_gambar_png_dengan_ukuran_sesuai_direktori(): void
    {
        $jalur = public_path('favicon.ico');
        $this->assertFileExists($jalur);
        $this->assertGreaterThan(0, filesize($jalur), 'favicon.ico tidak boleh 0 byte (T17).');

        $b = file_get_contents($jalur);
        $kepala = unpack('vcadangan/vjenis/vjumlah', $b);
        $this->assertSame(0, $kepala['cadangan']);
        $this->assertSame(1, $kepala['jenis'], 'jenis 1 = ikon (.ico).');
        $this->assertGreaterThanOrEqual(2, $kepala['jumlah'], 'minimal dua ukuran (16 dan 32).');

        $ukuran = [];
        for ($i = 0; $i < $kepala['jumlah']; $i++) {
            $e = unpack('Clebar/Ctinggi/Cwarna/Ccadangan/vbidang/vbit/Vukuran/Vgeser', substr($b, 6 + 16 * $i, 16));
            $png = substr($b, $e['geser'], $e['ukuran']);
            $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8), "Entri ke-$i bukan PNG.");
            $info = getimagesizefromstring($png);
            $this->assertNotFalse($info, "Entri ke-$i rusak.");
            $this->assertSame([$e['lebar'], $e['tinggi']], [$info[0], $info[1]], "Ukuran entri ke-$i tidak sama dengan direktorinya.");
            $ukuran[] = $e['lebar'];
        }
        $this->assertContains(16, $ukuran);
        $this->assertContains(32, $ukuran);
    }

    public function test_apple_touch_icon_180_piksel_dan_opak(): void
    {
        $jalur = public_path('apple-touch-icon.png');
        $this->assertFileExists($jalur);
        $info = getimagesize($jalur);
        $this->assertSame(IMAGETYPE_PNG, $info[2]);
        $this->assertSame([180, 180], [$info[0], $info[1]]);

        // iOS mengisi latar transparan dengan HITAM: ikon wajib opak (alfa penuh di semua piksel yang disampel).
        $gd = imagecreatefrompng($jalur);
        foreach ([[0, 0], [179, 0], [0, 179], [179, 179], [90, 90], [20, 90], [160, 160]] as [$x, $y]) {
            $this->assertSame(0, (imagecolorat($gd, $x, $y) >> 24) & 0x7f, "Piksel ($x,$y) transparan.");
        }
    }

    public function test_skrip_pembuat_ikon_menyatakan_berkas_sah(): void
    {
        $proses = new Process([PHP_BINARY, base_path('docs/paket-e/harness-l16c/make-icons.php'), '--cek'], base_path());
        $proses->run();

        $this->assertSame(0, $proses->getExitCode(), $proses->getErrorOutput().$proses->getOutput());
    }

    public function test_halaman_nyata_memuat_ketiga_tag_identitas_tepat_sekali(): void
    {
        $peserta = $this->makeUser('student');
        $admin = $this->makeUser('admin');

        $halaman = [
            'beranda' => $this->get('/'),
            'masuk' => $this->get('/login'),
            'daftar' => $this->get('/register'),
            'lupa sandi' => $this->get('/forgot-password'),
            'dashboard peserta' => $this->actingAs($peserta)->get(route('dashboard')),
            'dashboard admin' => $this->actingAs($admin)->get(route('admin.dashboard')),
        ];

        foreach ($halaman as $nama => $respons) {
            $respons->assertOk();
            $this->assertSame(['icon' => 1, 'apple' => 1, 'tema' => 1], $this->jumlahTag($respons->getContent()), "Halaman $nama: tag identitas harus tepat satu per jenis.");
        }
    }
}
