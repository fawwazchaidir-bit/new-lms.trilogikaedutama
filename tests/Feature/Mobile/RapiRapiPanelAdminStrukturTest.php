<?php

namespace Tests\Feature\Mobile;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Rapi-rapi (sisa audit #75, butir A1-A6): panel admin di HP. Yang dijaga lewat BENTUK berkas (tanpa basis data):
 *
 *  - A1: pembungkus judul kursus kembali memakai `min-w-0` polos (perilaku desktop asli sebelum L-16d).
 *  - A2: kontainer isi admin dan kontainer banner Midtrans memakai padding 16 px di HP (`max-lg:!px-4`), desktop tetap 28 px.
 *  - A3: tombol yang muncul saat hover juga muncul saat fokus papan ketik (`group-focus-within:opacity-100`).
 *  - A4: tombol hapus gambar artikel 44 px di HP dan bergeser keluar dari gambar.
 *  - A5: form Nilai Tugas Harian membungkus kotak info dan isian (bukan `display: contents`).
 *  - A6: tombol "Hitung Ulang" per baris tabel Nilai 44 px di HP.
 *
 * Semua kelas baru berawalan `max-lg:` (hanya di bawah 1024 px) kecuali A1 (mengembalikan perilaku asli) dan A3 (fokus papan ketik, disengaja).
 * Kelas bervarian yang baru wajib ada di CSS hasil build yang di-commit (hosting cPanel tanpa Node memakai public/build).
 * Piksel desktop dan angka sebenarnya di Chromium dibuktikan harness docs/paket-e/harness-rapi-rapi, bukan tes ini.
 * Tes per peran (tidak ada kebocoran data atau tombol): RapiRapiPanelAdminPerPeranTest.
 */
class RapiRapiPanelAdminStrukturTest extends TestCase
{
    private function baca(string $jalur): string
    {
        $isi = file_get_contents(base_path($jalur));
        $this->assertIsString($isi, $jalur);

        return $isi;
    }

    /** @return list<string> */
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

    private function cssBuild(): string
    {
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $css = file_get_contents(public_path('build/'.$manifest['resources/css/app.css']['file']));
        $this->assertIsString($css);

        return $css;
    }

    // ------------------------------------------------------------------ A1: min-w-0 polos pada pembungkus judul kursus

    public function test_a1_pembungkus_judul_kursus_memakai_min_w_0_polos_dan_hanya_lebar_maksimum_khusus_hp(): void
    {
        $kursus = $this->baca('resources/views/livewire/admin/course-manager.blade.php');

        $this->assertSame(1, substr_count($kursus, '<div class="min-w-0 max-lg:max-w-[8rem]">'));
        $this->assertStringNotContainsString('max-lg:min-w-0 max-lg:max-w-[8rem]', $kursus, 'min-w-0 berawalan max-lg: mengubah desktop (sel flex yang tidak boleh menyusut)');
        // Judul tetap satu baris terpotong di desktop dan dua baris di HP (L-16d, tidak berubah).
        $this->assertStringContainsString('truncate max-w-[300px] max-lg:max-w-full max-lg:whitespace-normal max-lg:line-clamp-2 max-lg:break-words block', $kursus);
    }

    // ------------------------------------------------------------------ A2: padding kontainer admin di HP

    public function test_a2_kontainer_isi_dan_banner_midtrans_memakai_padding_16_px_di_hp(): void
    {
        $layout = $this->baca('resources/views/layouts/admin.blade.php');
        $banner = $this->baca('resources/views/components/admin/midtrans-config-alert.blade.php');

        // Awalan `container mx-auto px-6 py-8` dikunci MidtransConfigCheckTest (banner harus mendahului kontainer isi); kelas baru di AKHIR.
        $this->assertSame(1, substr_count($layout, '<div class="container mx-auto px-6 py-8 max-lg:!px-4">'));
        $this->assertSame(1, substr_count($banner, '<div class="container mx-auto px-6 pt-6 max-lg:!px-4" data-midtrans-config-alert>'));

        // Dua `.container` berdampingan di <main>: padding horizontal keduanya harus sama, kalau tidak banner meleset dari isi.
        foreach ([$layout, $banner] as $isi) {
            preg_match_all('/class="(container [^"]*)"/', $isi, $m);
            $this->assertCount(1, $m[1]);
            $token = preg_split('/\s+/', $m[1][0]) ?: [];
            $this->assertContains('px-6', $token, 'desktop: padding 28 px dari .container (px-6 tidak menang atas aturan .container, tidak berubah)');
            $this->assertContains('max-lg:!px-4', $token);
            $this->assertNotContains('px-4', $token, 'px-4 polos akan mengubah desktop');
            $this->assertNotContains('!px-4', $token, '!px-4 tanpa max-lg: akan mengubah desktop');
        }
    }

    public function test_a2_css_build_memuat_padding_hp_hanya_di_bawah_lg_dan_aturan_container_desktop_tidak_berubah(): void
    {
        $css = $this->cssBuild();
        $aturan = '.max-lg\\:\\!px-4{padding-left:1rem!important;padding-right:1rem!important}';
        $posisi = strpos($css, $aturan);

        $this->assertNotFalse($posisi, 'max-lg:!px-4 tidak ada di CSS hasil build (kosongkan storage/framework/views lalu npm run build)');
        // Di dalam @media not all and (min-width:1024px) = di bawah lg; tidak ada di luar blok media itu.
        $awalMedia = strrpos(substr($css, 0, $posisi), '@media');
        $this->assertNotFalse($awalMedia);
        $this->assertStringStartsWith('@media not all and (min-width:1024px){', substr($css, $awalMedia, 60));
        $this->assertSame(1, substr_count($css, $aturan), 'satu aturan, hanya di blok max-lg');

        // Aturan .container di app.css (tak berlapis, 28 px) tetap: desktop memakainya.
        $this->assertMatchesRegularExpression('/\.container\s*\{\s*width:\s*100%;\s*max-width:\s*75rem;\s*margin:\s*0 auto;\s*padding:\s*0 1\.75rem;\s*\}/', $this->baca('resources/css/app.css'));
    }
}
