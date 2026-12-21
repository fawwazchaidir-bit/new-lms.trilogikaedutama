<?php

namespace Tests\Unit;

use App\Support\FlyerOptimizer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\TestCase;

/**
 * Paket E (E20): salinan WebP flyer. Gagal tidak pernah melempar (pakai berkas asli + peringatan di log); salinan tidak
 * pernah lebih besar dari asli; gambar raksasa tidak didekode; transparansi PNG terjaga.
 */
class FlyerOptimizerTest extends TestCase
{
    use MakesTestImages;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function saved(string $path, string $bytes): string
    {
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    private function convert(string $source, ?FlyerOptimizer $optimizer = null, bool $write = true): array
    {
        return ($optimizer ?? new FlyerOptimizer)->make($source, 'program/7/flyer', 'hasil', $write);
    }

    public function test_jpg_besar_menjadi_webp_lebar_800_dan_lebih_ringan(): void
    {
        $source = $this->saved('thumbnails/besar.jpg', $this->jpegBytes(1600, 2000));

        $result = $this->convert($source);

        $this->assertSame('copy', $result['status']);
        $this->assertSame('program/7/flyer/hasil.webp', $result['path']);
        $this->assertSame([800, 1000], [$result['width'], $result['height']]);
        $this->assertSame([1600, 2000], [$result['source_width'], $result['source_height']]);
        $this->assertLessThan($result['source_bytes'], $result['bytes']);

        // Berkasnya benar-benar WebP dengan ukuran yang dilaporkan.
        $bytes = Storage::disk('public')->get($result['path']);
        $info = getimagesizefromstring($bytes);
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);
        $this->assertSame([800, 1000], [$info[0], $info[1]]);
        $this->assertSame($result['bytes'], strlen($bytes));
        $this->assertSame('RIFF', substr($bytes, 0, 4));

        // Berkas sumber tidak disentuh.
        $this->assertSame($this->jpegBytes(1600, 2000), Storage::disk('public')->get($source));
    }

    public function test_gambar_yang_sudah_sempit_tidak_diperbesar(): void
    {
        $source = $this->saved('thumbnails/sempit.jpg', $this->jpegBytes(600, 750));

        $result = $this->convert($source);

        $this->assertSame('copy', $result['status']);
        $this->assertSame([600, 750], [$result['width'], $result['height']]);
    }

    public function test_rasio_tinggi_mengikuti_berkas_untuk_flyer_persegi_dan_potret(): void
    {
        $square = $this->convert($this->saved('thumbnails/persegi.png', $this->pngBytes(1080, 1080, 600)));
        $portrait = $this->convert($this->saved('thumbnails/potret.jpg', $this->jpegBytes(1080, 1350)));

        $this->assertSame([800, 800], [$square['width'], $square['height']]);
        $this->assertSame([800, 1000], [$portrait['width'], $portrait['height']]);
    }

    public function test_salinan_tidak_dipakai_bila_tidak_lebih_ringan_dari_asli_kecil(): void
    {
        // WebP berkualitas rendah yang sudah kecil: menyandikan ulang pada kualitas 80 justru lebih besar.
        $source = $this->saved('thumbnails/kecil.webp', $this->webpBytes(600, 800, 15));
        $sourceSize = Storage::disk('public')->size($source);

        $result = $this->convert($source);

        $this->assertSame('original', $result['status']);
        $this->assertGreaterThanOrEqual($sourceSize, $result['bytes']);
        $this->assertArrayNotHasKey('path', $result);
        Storage::disk('public')->assertMissing('program/7/flyer/hasil.webp');
        $this->assertSame($sourceSize, Storage::disk('public')->size($source));
    }

    public function test_salinan_yang_lebih_besar_dari_asli_ditolak_walau_lebar_asli_lebih_dari_800(): void
    {
        $optimizer = new class extends FlyerOptimizer
        {
            protected function encode(\GdImage $image): string|false
            {
                return str_repeat('x', 5_000_000); // hasil sandi yang membengkak
            }
        };

        $result = $this->convert($this->saved('thumbnails/lebar.jpg', $this->jpegBytes(1200, 900)), $optimizer);

        $this->assertSame('original', $result['status']);
        Storage::disk('public')->assertMissing('program/7/flyer/hasil.webp');
    }

    public function test_png_transparan_tetap_transparan(): void
    {
        $result = $this->convert($this->saved('thumbnails/transparan.png', $this->transparentPngBytes(1200, 400)));

        $this->assertSame('copy', $result['status']);
        $webp = Storage::disk('public')->get($result['path']);
        $this->assertSame([800, 267], [$result['width'], $result['height']]);
        $this->assertGreaterThanOrEqual(120, $this->alphaAt($webp, 10, 100), 'sisi kiri harus tetap transparan');
        $this->assertLessThanOrEqual(5, $this->alphaAt($webp, 790, 100), 'sisi kanan harus tetap pekat');
    }

    public function test_png_berpalet_dengan_warna_transparan_tetap_transparan(): void
    {
        $result = $this->convert($this->saved('thumbnails/palet.png', $this->palettePngBytes(1200, 400)));

        $this->assertSame('copy', $result['status']);
        $source = imagecreatefromstring(Storage::disk('public')->get('thumbnails/palet.png'));
        $this->assertFalse(imageistruecolor($source), 'sumber memang gambar berpalet');
        $webp = Storage::disk('public')->get($result['path']);
        $this->assertGreaterThanOrEqual(120, $this->alphaAt($webp, 10, 100));
        $this->assertLessThanOrEqual(5, $this->alphaAt($webp, 790, 100));
    }

    public function test_gd_tanpa_webp_memakai_berkas_asli_dengan_peringatan_dan_tanpa_galat(): void
    {
        Log::spy();
        $optimizer = new class extends FlyerOptimizer
        {
            public function webpAvailable(): bool
            {
                return false;
            }
        };

        $result = $this->convert($this->saved('thumbnails/a.jpg', $this->jpegBytes(1200, 900)), $optimizer);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('WebP', $result['reason']);
        $this->assertSame([1200, 900], [$result['source_width'], $result['source_height']], 'ukuran asli tetap terbaca');
        Storage::disk('public')->assertMissing('program/7/flyer/hasil.webp');
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context) => str_contains($message, 'Flyer program') && ($context['berkas'] ?? null) === 'thumbnails/a.jpg');
    }

    public function test_berkas_rusak_dan_berkas_kosong_tidak_melempar(): void
    {
        Log::spy();

        $rusak = $this->convert($this->saved('thumbnails/rusak.jpg', 'ini bukan gambar sama sekali'));
        $kosong = $this->convert($this->saved('thumbnails/kosong.jpg', ''));
        $terpotong = $this->convert($this->saved('thumbnails/terpotong.png', substr($this->pngBytes(300, 300, 200), 0, 120)));
        $hilang = $this->convert('thumbnails/tidak-ada.jpg');

        foreach ([$rusak, $kosong, $terpotong, $hilang] as $result) {
            $this->assertSame('failed', $result['status']);
            $this->assertNotSame('', $result['reason']);
        }
        $this->assertStringContainsString('ukuran 0', $kosong['reason']);
        $this->assertStringContainsString('tidak ada', $hilang['reason']);
        $this->assertSame([], Storage::disk('public')->allFiles('program'));
        Log::shouldHaveReceived('warning')->times(4);
    }

    public function test_galat_tak_terduga_saat_konversi_tidak_melempar(): void
    {
        Log::spy();
        $optimizer = new class extends FlyerOptimizer
        {
            protected function decode(string $bytes): mixed
            {
                throw new \RuntimeException('GD meledak');
            }
        };

        $result = $this->convert($this->saved('thumbnails/a.jpg', $this->jpegBytes(900, 900, 80, 100)), $optimizer);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('galat tak terduga', $result['reason']);
        $this->assertStringNotContainsString('meledak', $result['reason'], 'pesan galat mentah tidak bocor ke laporan');
        $this->assertSame([900, 900], [$result['source_width'], $result['source_height']]);
        Storage::disk('public')->assertMissing('program/7/flyer/hasil.webp');
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_jenis_yang_tidak_didukung_tidak_diproses(): void
    {
        $gif = imagecreatetruecolor(50, 50);
        ob_start();
        imagegif($gif);
        $bytes = (string) ob_get_clean();

        $result = $this->convert($this->saved('thumbnails/animasi.gif', $bytes));

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('tidak didukung', $result['reason']);
    }

    public function test_gambar_raksasa_tidak_pernah_didekode(): void
    {
        Log::spy();
        $optimizer = new class extends FlyerOptimizer
        {
            public int $decoded = 0;

            protected function decode(string $bytes): mixed
            {
                $this->decoded++;

                return parent::decode($bytes);
            }
        };

        // 20000 x 20000 = 400 juta piksel (~1,6 GB bila didekode); hanya header yang ada, jadi tes sendiri tetap murah.
        $result = $this->convert($this->saved('thumbnails/raksasa.png', $this->hugePngHeader()), $optimizer);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('terlalu besar untuk memori', $result['reason']);
        $this->assertSame(0, $optimizer->decoded, 'dekode tidak boleh dipanggil');
        $this->assertSame([20000, 20000], [$result['source_width'], $result['source_height']]);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_batas_piksel_mengikuti_memory_limit_php(): void
    {
        $small = new class extends FlyerOptimizer
        {
            protected function memoryLimit(): int
            {
                return memory_get_usage(true) + 20 * 1024 * 1024; // hanya 20 MB lega
            }
        };
        $unlimited = new class extends FlyerOptimizer
        {
            protected function memoryLimit(): int
            {
                return 0; // -1 / tanpa batas
            }
        };

        $this->assertSame(FlyerOptimizer::MAX_PIXELS, $unlimited->maxPixels());
        $this->assertLessThan(3_000_000, $small->maxPixels()); // 20 MB x 0,5 / 5 byte = ~2 juta piksel

        // 1600 x 2000 = 3,2 juta piksel melebihi batas ini: tidak didekode, berkas asli dipakai.
        $result = $this->convert($this->saved('thumbnails/besar.jpg', $this->jpegBytes(1600, 2000, 60, 50)), $small);
        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('memori', $result['reason']);
    }

    public function test_berkas_sumber_terlalu_besar_tidak_dibaca(): void
    {
        $optimizer = new class extends FlyerOptimizer
        {
            protected function maxBytes(): int
            {
                return 100;
            }
        };

        $result = $this->convert($this->saved('thumbnails/a.jpg', $this->jpegBytes(300, 300)), $optimizer);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('terlalu besar', $result['reason']);
    }

    public function test_mode_hitung_tidak_menulis_berkas_dan_tidak_mencatat_log(): void
    {
        Log::spy();
        $source = $this->saved('thumbnails/a.jpg', $this->jpegBytes(1600, 2000));

        $copy = $this->convert($source, null, false);
        $broken = $this->convert($this->saved('thumbnails/rusak.jpg', 'rusak'), null, false);

        $this->assertSame('copy', $copy['status']);
        $this->assertSame([800, 1000], [$copy['width'], $copy['height']]);
        $this->assertGreaterThan(0, $copy['bytes']);
        $this->assertSame('failed', $broken['status']);
        $this->assertSame([], Storage::disk('public')->allFiles('program'));
        Log::shouldNotHaveReceived('warning');
    }

    public function test_hasil_tidak_berubah_saat_dijalankan_dua_kali_dengan_nama_sama(): void
    {
        $source = $this->saved('thumbnails/a.jpg', $this->jpegBytes(1600, 2000));

        $first = $this->convert($source);
        $second = $this->convert($source);

        $this->assertSame($first, $second);
        $this->assertCount(1, Storage::disk('public')->allFiles('program/7/flyer'));
    }
}
