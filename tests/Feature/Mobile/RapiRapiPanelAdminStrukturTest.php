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
}
