<?php

namespace Tests\Feature\Mobile;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Feature\Akun\BangunAkun;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\TestCase;

/**
 * Rapi-rapi B1 (sisa audit PR #75, S11): SortableJS dan Trix dibundel lokal lewat Vite, bukan dimuat dari CDN (jsdelivr dan unpkg) tanpa cadangan.
 *
 * Yang dijaga:
 *  - dependensi npm PERSIS versi CDN lama (sortablejs 1.15.0, trix 2.0.8; tanpa ^ atau ~), lockfile hanya memuat dua paket itu;
 *  - dua entri Vite terpisah (JS dan CSS; CSS tidak diimpor dari JS supaya manifest tetap memetakan CSS sebagai berkas entri sendiri);
 *  - layouts/admin tidak lagi memuat tag CDN dan memuat entri itu lewat @vite SEBELUM gaya kustom layout (urutan kaskade sama seperti dulu);
 *  - HANYA layout admin yang memuatnya: situs publik, kelas, dan layout lain tidak ikut menanggung bobotnya;
 *  - kode Blade yang memakai `Sortable` global dan `<trix-editor>` tidak berubah;
 *  - hasil build yang di-commit (hosting cPanel tanpa Node) memuat kedua entri dan berkasnya ada.
 *
 * Tes HTTP per peran membuktikan halaman admin mengirim tag bundel lokal bagi yang berhak (dasbor, Kurikulum, Artikel Bantuan) dan
 * tidak membuka apa pun bagi yang tidak berhak (kewenangan L-13 tidak disentuh). Urutan muat di peramban (modul defer berjalan sebelum
 * Alpine memulai x-init) dan seret/editor yang bekerja dibuktikan di Chromium (docs/paket-e/harness-rapi-rapi), bukan oleh tes ini.
 */
class RapiRapiBundelEditorTest extends TestCase
{
    use BangunAkun;
    use ConfiguresMidtransForTests;
    use RefreshDatabase;

    private const INTEGRITY_SORTABLE = 'sha512-bv9qgVMjUMf89wAvM6AxVvS/4MX3sPeN0+agqShejLU5z5GX4C75ow1O2e5k4L6XItUyAK3gH6AxSbXrOM5e8w==';

    private const INTEGRITY_TRIX = 'sha512-tPqJl+NjALVUOC8sNfRrY42K7cfp4QBb9svXxmfhxYrspF9fOOzXq+GnDa9l2ZAcfM43msnPpkJ7MrJQA3FgrA==';

    protected function tearDown(): void
    {
        // Livewire memasang Paginator::$defaultView = 'livewire::tailwind' saat memuat komponen berpaginasi dan TIDAK mengembalikannya bila komponen
        // ditolak (403) sebelum selesai dirender. Statik itu bocor ke tes sesudahnya di proses yang sama; dikembalikan di sini.
        Paginator::defaultView('pagination::tailwind');
        Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    private function baca(string $jalur): string
    {
        $isi = file_get_contents(base_path($jalur));
        $this->assertIsString($isi, "{$jalur} tidak terbaca");

        return $isi;
    }

    /** @return array<string, mixed> */
    private function bacaJson(string $jalur): array
    {
        $data = json_decode($this->baca($jalur), true);
        $this->assertIsArray($data, "{$jalur} bukan JSON yang sah");

        return $data;
    }

    /** @return array<string, array<string, mixed>> */
    private function manifest(): array
    {
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $this->assertIsArray($manifest);

        return $manifest;
    }

    /** @return list<string> jalur relatif seluruh *.blade.php di resources/views */
    private function semuaBlade(): array
    {
        $hasil = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $berkas) {
            if (str_ends_with($berkas->getFilename(), '.blade.php')) {
                $hasil[] = ltrim(str_replace(base_path(), '', $berkas->getPathname()), '/');
            }
        }
        sort($hasil);

        return $hasil;
    }

    // ------------------------------------------------------------------ Dependensi npm

    public function test_package_json_mengunci_tepat_dua_dependensi_baru_dengan_versi_pasti(): void
    {
        $paket = $this->bacaJson('package.json');

        $this->assertSame('1.15.0', $paket['dependencies']['sortablejs'], 'sama dengan versi CDN jsdelivr lama');
        $this->assertSame('2.0.8', $paket['dependencies']['trix'], 'sama dengan versi CDN unpkg lama');
        $this->assertSame('5.4.149', $paket['dependencies']['pdfjs-dist'], 'dependensi runtime lain tidak berubah');
        $this->assertCount(3, $paket['dependencies'], 'hanya pdfjs-dist, sortablejs, dan trix');
        $this->assertArrayNotHasKey('sortablejs', $paket['devDependencies']);
        $this->assertArrayNotHasKey('trix', $paket['devDependencies']);
        $this->assertDoesNotMatchRegularExpression('/"(sortablejs|trix)":\s*"[\^~><=]/', $this->baca('package.json'), 'versi pasti, tanpa rentang');
    }

    public function test_package_lock_memuat_dua_paket_itu_saja_tanpa_dependensi_transitif(): void
    {
        $lock = $this->bacaJson('package-lock.json');

        $this->assertSame('lms.trilogikaedutama', $lock['name'], 'nama lock tidak boleh ikut nama direktori kerja (npm install menulis ulang)');
        $this->assertSame(
            ['pdfjs-dist' => '5.4.149', 'sortablejs' => '1.15.0', 'trix' => '2.0.8'],
            $lock['packages']['']['dependencies'],
        );

        foreach (['sortablejs' => ['1.15.0', self::INTEGRITY_SORTABLE], 'trix' => ['2.0.8', self::INTEGRITY_TRIX]] as $nama => [$versi, $integritas]) {
            $paket = $lock['packages']["node_modules/{$nama}"];
            $this->assertSame($versi, $paket['version'], $nama);
            $this->assertSame($integritas, $paket['integrity'], "{$nama}: integritas tarball registri npm");
            $this->assertSame("https://registry.npmjs.org/{$nama}/-/{$nama}-{$versi}.tgz", $paket['resolved'], $nama);
            $this->assertArrayNotHasKey('dependencies', $paket, "{$nama} tidak punya dependensi transitif");
            $this->assertArrayNotHasKey('dev', $paket, "{$nama} adalah dependensi runtime (kode ikut ke bundel produksi)");
        }
    }

    // ------------------------------------------------------------------ Entri Vite

    public function test_entri_vite_admin_editor_terdaftar_dan_mengatur_global_sortable_dan_trix(): void
    {
        $vite = $this->baca('vite.config.js');
        $this->assertSame(1, substr_count($vite, "'resources/css/admin-editor.css'"));
        $this->assertSame(1, substr_count($vite, "'resources/js/admin-editor.js'"));
        // Entri lama tetap ada (hanya ditambah).
        foreach (['resources/css/app.css', 'resources/js/app.js', 'resources/js/pdf-viewer.js', 'resources/js/certificate-validate.js', 'resources/js/lesson-video.js', 'resources/js/program-page.js', 'resources/js/tracking.js'] as $entri) {
            $this->assertStringContainsString("'{$entri}'", $vite, $entri);
        }

        $js = $this->baca('resources/js/admin-editor.js');
        $this->assertStringContainsString("import Trix from 'trix';", $js);
        $this->assertStringContainsString("import Sortable from 'sortablejs';", $js);
        $this->assertStringContainsString('window.Trix = Trix;', $js);
        $this->assertStringContainsString('window.Sortable = Sortable;', $js, 'kode Blade memakai `new Sortable(...)` global');
        $this->assertStringNotContainsString('.css', $js, 'CSS Trix lewat entri CSS tersendiri, bukan impor dari JS (manifest tetap memetakan CSS sebagai berkas entri)');

        $this->assertStringContainsString("@import 'trix/dist/trix.css';", $this->baca('resources/css/admin-editor.css'));
    }

    public function test_bundel_lokal_tidak_masuk_ke_entri_situs_dan_kelas(): void
    {
        foreach (['resources/js/app.js', 'resources/js/bootstrap.js', 'resources/js/pdf-viewer.js', 'resources/js/lesson-video.js', 'resources/js/program-page.js', 'resources/js/tracking.js', 'resources/js/certificate-validate.js', 'resources/css/app.css'] as $berkas) {
            $isi = $this->baca($berkas);
            $this->assertDoesNotMatchRegularExpression('/\b(sortablejs|trix)\b/i', $isi, "{$berkas} tidak boleh mengimpor Sortable atau Trix");
        }

        // Dan hasil build entri situs memang tidak membawa kodenya (jaga bobot situs publik dan kelas).
        $manifest = $this->manifest();
        $app = (string) file_get_contents(public_path('build/'.$manifest['resources/js/app.js']['file']));
        $this->assertStringNotContainsString('trix-editor', $app);
        $this->assertStringNotContainsString('sortable-ghost', $app);
    }

    public function test_tidak_ada_berkas_sumber_lain_yang_merujuk_entri_admin_editor(): void
    {
        // Entri admin-editor hanya dirujuk layout admin (dan vite.config.js). Entri situs/kelas yang meng-impor-nya (mis. `import './admin-editor'`)
        // akan membuat SEMUA pengunjung mengunduh Trix dan Sortable; pemeriksaan kata `trix|sortablejs` saja tidak menangkap impor lewat nama berkas.
        foreach (['resources/js', 'resources/css'] as $akar) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($akar), \FilesystemIterator::SKIP_DOTS)) as $berkas) {
                if (! $berkas->isFile() || str_starts_with($berkas->getFilename(), 'admin-editor.')) {
                    continue;
                }
                $isi = (string) file_get_contents($berkas->getPathname());
                $this->assertStringNotContainsString('admin-editor', $isi, $berkas->getPathname());
                $this->assertDoesNotMatchRegularExpression('/\b(sortablejs|trix)\b/i', $isi, $berkas->getPathname());
            }
        }
    }

    // ------------------------------------------------------------------ Layout admin

    public function test_layout_admin_tidak_memuat_cdn_dan_memuat_empat_entri_lewat_vite(): void
    {
        $layout = $this->baca('resources/views/layouts/admin.blade.php');

        $this->assertStringNotContainsString('unpkg', $layout);
        $this->assertStringNotContainsString('jsdelivr', $layout);
        $this->assertSame(0, preg_match('/<script\b[^>]*\bsrc\s*=\s*["\']?(https?:)?\/\//i', $layout), 'tidak ada <script src> ke luar');
        $this->assertSame(0, preg_match('/<link\b[^>]*\bhref\s*=\s*["\']?(https?:)?\/\//i', $layout), 'tidak ada <link href> ke luar');
        $this->assertStringNotContainsString('sortablejs@', $layout);
        $this->assertStringNotContainsString('trix@', $layout);

        $this->assertSame(1, substr_count($layout, '@vite('), 'satu panggilan @vite');
        $this->assertStringContainsString(
            "@vite(['resources/css/app.css', 'resources/js/app.js', 'resources/css/admin-editor.css', 'resources/js/admin-editor.js'])",
            $layout,
        );

        // Urutan kaskade seperti dulu: app.css, lalu CSS Trix, lalu gaya kustom layout (yang menimpa Trix).
        $posVite = strpos($layout, '@vite(');
        $posGaya = strpos($layout, '<style>');
        $this->assertNotFalse($posVite);
        $this->assertNotFalse($posGaya);
        $this->assertLessThan($posGaya, $posVite, '@vite sebelum <style> kustom layout');
        $this->assertLessThan(strpos($layout, '</head>'), $posGaya);
    }

    public function test_gaya_kustom_trix_dan_sortable_di_layout_admin_tidak_berubah(): void
    {
        $layout = $this->baca('resources/views/layouts/admin.blade.php');

        foreach ([
            '.trix-content {',
            'trix-toolbar .trix-button--icon {',
            'trix-editor {',
            'trix-editor:empty:not(:focus)::before {',
            'trix-editor .attachment {',
            'trix-editor .attachment img {',
            '.sortable-ghost {',
            '.sortable-chosen {',
            '.drag-handle {',
            '.drag-handle:active {',
        ] as $aturan) {
            $this->assertSame(1, substr_count($layout, $aturan), $aturan);
        }
    }

    public function test_hanya_layout_admin_yang_memuat_entri_admin_editor(): void
    {
        $pemuat = [];
        foreach ($this->semuaBlade() as $jalur) {
            if (str_contains($this->baca($jalur), 'admin-editor')) {
                $pemuat[] = $jalur;
            }
        }

        $this->assertSame(['resources/views/layouts/admin.blade.php'], $pemuat, 'situs publik, kelas, program, dan layout lain tidak boleh memuat bundel editor admin');
    }

    public function test_tidak_ada_rujukan_cdn_sortable_atau_trix_di_seluruh_view_dan_kode_aplikasi(): void
    {
        foreach ($this->semuaBlade() as $jalur) {
            $isi = $this->baca($jalur);
            $this->assertStringNotContainsString('unpkg.com', $isi, $jalur);
            $this->assertStringNotContainsString('cdn.jsdelivr.net', $isi, $jalur);
        }
        foreach (['resources/js', 'app', 'config'] as $akar) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($akar), \FilesystemIterator::SKIP_DOTS)) as $berkas) {
                if (! $berkas->isFile()) {
                    continue;
                }
                $isi = (string) file_get_contents($berkas->getPathname());
                $this->assertStringNotContainsString('unpkg.com', $isi, $berkas->getPathname());
                $this->assertStringNotContainsString('cdn.jsdelivr.net', $isi, $berkas->getPathname());
            }
        }
    }

    // ------------------------------------------------------------------ Kode Blade yang memakainya (tidak berubah)

    public function test_kode_blade_pemakai_sortable_dan_trix_tidak_berubah(): void
    {
        $kurikulum = $this->baca('resources/views/livewire/admin/course-curriculum.blade.php');
        $artikel = $this->baca('resources/views/livewire/admin/help-center/article-manager.blade.php');

        // Sortable global dipakai satu kali (opsi L-16d dikunci tes struktur L-16d).
        $this->assertSame(1, substr_count($kurikulum, 'new Sortable('));
        $this->assertStringContainsString('$wire.updateLessonOrder(items)', $kurikulum);

        // Dua editor Trix (materi teks, artikel bantuan) dengan input tersembunyi yang sama seperti sebelumnya.
        $this->assertSame(1, substr_count($kurikulum, '<trix-editor x-ref="trix" input="lesson-trix-input"'));
        $this->assertSame(1, substr_count($artikel, '<trix-editor x-ref="trix" input="article-trix-input"'));
        foreach ([$kurikulum, $artikel] as $isi) {
            $this->assertStringContainsString('@trix-initialize', $isi);
            $this->assertStringContainsString('@trix-change', $isi);
            // Tidak ada kode unggah lampiran Trix; membundel tidak butuh titik akhir unggah baru.
            $this->assertStringNotContainsString('trix-attachment-add', $isi);
            $this->assertStringNotContainsString('Trix.config', $isi);
        }
    }

    // ------------------------------------------------------------------ Hasil build yang di-commit

    public function test_manifest_memuat_dua_entri_baru_dan_berkasnya_ada_dengan_isi_yang_benar(): void
    {
        $manifest = $this->manifest();

        foreach (['resources/js/admin-editor.js', 'resources/css/admin-editor.css'] as $entri) {
            $this->assertArrayHasKey($entri, $manifest);
            $this->assertTrue($manifest[$entri]['isEntry'] ?? false, $entri);
            $this->assertFileExists(public_path('build/'.$manifest[$entri]['file']));
            $this->assertMatchesRegularExpression('#^assets/admin-editor-[A-Za-z0-9_-]+\.(js|css)$#', $manifest[$entri]['file']);
        }
        $this->assertArrayNotHasKey('css', $manifest['resources/js/admin-editor.js'], 'CSS Trix lewat entri CSS tersendiri');

        $js = (string) file_get_contents(public_path('build/'.$manifest['resources/js/admin-editor.js']['file']));
        $this->assertStringContainsString('trix-editor', $js, 'Trix mendaftarkan elemen <trix-editor>');
        $this->assertStringContainsString('sortable-ghost', $js, 'kode SortableJS ikut dibundel');
        $this->assertStringContainsString('2.0.8', $js, 'versi Trix');

        $css = (string) file_get_contents(public_path('build/'.$manifest['resources/css/admin-editor.css']['file']));
        $this->assertStringContainsString('trix-editor', $css);
        $this->assertStringContainsString('trix-button', $css);
        $this->assertStringContainsString('trix-toolbar', $css);
    }

    public function test_hasil_build_memasang_global_sortable_dan_trix_di_window(): void
    {
        // Kode Blade memakai `new Sortable(...)` dan `Trix` sebagai global. Modul ESM sortablejs TIDAK memasang global sendiri, jadi tanpa
        // `window.Sortable = ...` di bundel seret urutan pelajaran mati. Trix memasang `window.Trix` sendiri (pemasangan di admin-editor.js
        // hanya menegaskan), jadi untuk Trix cukup dipastikan global itu ada di bundel.
        $manifest = $this->manifest();
        $js = (string) file_get_contents(public_path('build/'.$manifest['resources/js/admin-editor.js']['file']));

        $this->assertSame(1, preg_match_all('/window\.Sortable\s*=\s*[\w$]+/', $js), 'window.Sortable dipasang tepat satu kali');
        $this->assertGreaterThanOrEqual(1, preg_match_all('/window\.Trix\s*=\s*[\w$]+/', $js), 'window.Trix tersedia');
    }

    // ------------------------------------------------------------------ HTTP per peran

    /** @return array<string, array{0: string, 1: int, 2: bool}> aktor, kode respons dasbor admin, apakah halaman admin terbuka (mengirim bundel) */
    public static function dasborPerPeran(): array
    {
        return [
            'tamu' => ['tamu', 302, false],
            'peserta' => ['peserta', 403, false],
            'instruktur pemilik' => ['pemilik', 200, true],
            'instruktur lain' => ['lain', 200, true],
            'admin' => ['admin', 200, true],
            'superadmin' => ['superadmin', 200, true],
            'admin nonaktif' => ['admin_nonaktif', 302, false],
            'superadmin nonaktif' => ['superadmin_nonaktif', 302, false],
        ];
    }

    private function pelaku(string $kunci): ?\App\Models\User
    {
        return match ($kunci) {
            'pemilik' => $this->pemilik,
            'lain' => $this->lain,
            default => $this->aktorAkun($kunci),
        };
    }

    /** Tag bundel lokal yang dikirim @vite: tepat satu <link stylesheet> dan satu <script type=module> per entri baru, tanpa CDN. */
    private function periksaBundelDikirim(string $html): void
    {
        $manifest = $this->manifest();
        $berkasJs = basename($manifest['resources/js/admin-editor.js']['file']);
        $berkasCss = basename($manifest['resources/css/admin-editor.css']['file']);

        $this->assertSame(1, preg_match_all('#<script type="module" src="[^"]*/build/assets/'.preg_quote($berkasJs, '#').'"#', $html), 'modul admin-editor (defer)');
        $this->assertSame(1, preg_match_all('#<link rel="stylesheet" href="[^"]*/build/assets/'.preg_quote($berkasCss, '#').'"#', $html), 'CSS admin-editor');
        $this->assertStringNotContainsString('unpkg.com', $html);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $html);

        // CSS Trix sesudah app.css dan sebelum <style> kustom layout; semuanya di <head>; modul editor bukan skrip sinkron.
        $posApp = strpos($html, $this->petaBuild('resources/css/app.css'));
        $posTrix = strpos($html, $berkasCss);
        $posGaya = strpos($html, '/* Trix Editor Customization */');
        $this->assertNotFalse($posApp);
        $this->assertNotFalse($posTrix);
        $this->assertNotFalse($posGaya);
        $this->assertLessThan($posTrix, $posApp);
        $this->assertLessThan($posGaya, $posTrix);
        $posJs = strpos($html, $berkasJs);
        $this->assertNotFalse($posJs);
        $this->assertLessThan(strpos($html, '</head>'), $posJs, 'modul editor dimuat di <head> (defer), bukan di akhir <body>');
        $this->assertSame(0, preg_match('#<script(?![^>]*type="module")[^>]*\ssrc="[^"]*admin-editor#', $html), 'tidak ada skrip sinkron untuk admin-editor');
    }

    private function petaBuild(string $entri): string
    {
        return basename($this->manifest()[$entri]['file']);
    }

    #[DataProvider('dasborPerPeran')]
    public function test_dasbor_admin_mengirim_bundel_lokal_hanya_bagi_yang_berhak(string $kunci, int $kode, bool $terbuka): void
    {
        $this->siapkanAkun();
        $this->setUpMidtransKeys();

        $respons = $this->bertindakSebagai($this->pelaku($kunci))->get(route('admin.dashboard'));

        if ($kode === 302) {
            $respons->assertRedirect();
        } else {
            $respons->assertStatus($kode);
        }

        if (! $terbuka) {
            $respons->assertDontSee('admin-editor', false);
            $respons->assertDontSee('Trix Editor Customization', false);

            return;
        }

        $this->periksaBundelDikirim($respons->getContent());
    }

    public function test_kurikulum_pemilik_mengirim_bundel_dan_kode_sortable_sedangkan_bukan_pemilik_ditolak(): void
    {
        $this->siapkanAkun();
        $this->setUpMidtransKeys();
        $this->makeQuizLesson($this->kursus, 1, ['title' => 'Pelajaran Bundel Unik Satu']);
        $url = route('admin.courses.curriculum', $this->kursus);

        foreach (['pemilik', 'admin', 'superadmin'] as $kunci) {
            $respons = $this->bertindakSebagai($this->pelaku($kunci))->get($url)->assertOk();
            $html = $respons->getContent();
            $this->periksaBundelDikirim($html);
            $this->assertStringContainsString('Pelajaran Bundel Unik Satu', $html, $kunci);
            $this->assertStringContainsString('new Sortable($el', $html, "{$kunci}: daftar pelajaran memasang Sortable");
            // Skrip inline Sortable ada di Alpine (x-init), bukan skrip sinkron di <head>: berjalan sesudah modul defer admin-editor.
            $this->assertStringNotContainsString('<script>new Sortable', $html);
        }

        foreach (['lain', 'peserta', 'tamu'] as $kunci) {
            $respons = $this->bertindakSebagai($this->pelaku($kunci))->get($url);
            $respons->assertDontSee('Pelajaran Bundel Unik Satu');
            $respons->assertDontSee('admin-editor', false);
            $respons->assertDontSee('new Sortable', false);
        }
    }

    public function test_artikel_bantuan_mengirim_bundel_hanya_bagi_admin_dan_superadmin(): void
    {
        $this->siapkanAkun();
        $this->setUpMidtransKeys();
        $url = route('admin.help.articles');

        foreach (['admin', 'superadmin'] as $kunci) {
            $respons = $this->bertindakSebagai($this->pelaku($kunci))->get($url)->assertOk();
            $this->periksaBundelDikirim($respons->getContent());
        }

        foreach (['pemilik' => 403, 'lain' => 403, 'peserta' => 403, 'tamu' => 302, 'admin_nonaktif' => 302, 'superadmin_nonaktif' => 302] as $kunci => $kode) {
            $respons = $this->bertindakSebagai($this->pelaku($kunci))->get($url);
            if ($kode === 302) {
                $respons->assertRedirect();
            } else {
                $respons->assertStatus($kode);
            }
            $respons->assertDontSee('admin-editor', false);
        }
    }

    /** @return array<string, array{0: string}> */
    public static function halamanNonAdmin(): array
    {
        return [
            'beranda' => ['/'],
            'daftar kursus' => ['/courses'],
            'tentang' => ['/about'],
            'masuk' => ['/login'],
            'daftar' => ['/register'],
            'Pusat Bantuan' => ['/help-center'],
        ];
    }

    #[DataProvider('halamanNonAdmin')]
    public function test_halaman_publik_tidak_memuat_bundel_editor_admin(string $jalur): void
    {
        Cache::flush();

        $respons = $this->get($jalur)->assertOk();

        $respons->assertDontSee('admin-editor', false);
        $respons->assertDontSee('<trix-editor', false);
        $respons->assertDontSee('new Sortable', false);
    }
}
