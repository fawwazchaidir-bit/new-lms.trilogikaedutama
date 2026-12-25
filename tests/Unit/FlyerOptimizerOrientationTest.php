<?php

namespace Tests\Unit;

use App\Support\FlyerOptimizer;
use App\Support\ProgramFlyer;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesTestImages;
use Tests\TestCase;

/**
 * Paket E (E20): orientasi EXIF JPEG. Browser memutar berkas asli sesuai EXIF, jadi salinan WebP harus ikut diputar (kalau tidak,
 * flyer di kartu beli miring dibanding gambar yang terbuka saat diklik), dan ukuran yang dicatat untuk atribut width/height adalah
 * ukuran SEBAGAIMANA TAMPIL (ditukar untuk orientasi 5-8).
 */
class FlyerOptimizerOrientationTest extends TestCase
{
    use MakesTestImages;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /** @return array<int, array{0: int, 1: string}> orientasi => kuadran [kiri-atas, kanan-atas, kiri-bawah, kanan-bawah] yang diharapkan */
    public static function orientations(): array
    {
        // Sumber: merah (kiri-atas), hijau (kanan-atas), kuning (kiri-bawah), biru (kanan-bawah).
        return [
            'tanpa perubahan' => [1, 'RGYB'],
            'cermin kiri-kanan' => [2, 'GRBY'],
            'putar 180' => [3, 'BYGR'],
            'cermin atas-bawah' => [4, 'YBRG'],
            'transposisi' => [5, 'RYGB'],
            'putar 90 searah jarum jam' => [6, 'YRBG'],
            'transversal' => [7, 'BGYR'],
            'putar 90 berlawanan jarum jam' => [8, 'GBRY'],
        ];
    }

    #[DataProvider('orientations')]
    public function test_salinan_webp_diputar_sesuai_orientasi_exif(int $orientation, string $expected): void
    {
        Storage::disk('public')->put('thumbnails/foto.jpg', $this->withExifOrientation($this->quadrantJpegBytes(800, 400), $orientation));

        $result = (new FlyerOptimizer)->make('thumbnails/foto.jpg', 'program/7/flyer', 'hasil');

        $this->assertSame('copy', $result['status'], 'salinan dibuat');
        $swapped = $orientation >= 5;
        $this->assertSame($swapped ? [400, 800] : [800, 400], [$result['width'], $result['height']], 'ukuran salinan sebagaimana tampil');
        $this->assertSame($swapped ? [400, 800] : [800, 400], [$result['source_width'], $result['source_height']], 'ukuran asli sebagaimana tampil');

        $webp = Storage::disk('public')->get($result['path']);
        $this->assertSame($expected, implode('', $this->quadrantColors($webp)));
        $this->assertSame($swapped ? [400, 800] : [800, 400], array_slice(getimagesizefromstring($webp), 0, 2));
    }

    public function test_orientasi_little_endian_juga_dibaca(): void
    {
        Storage::disk('public')->put('thumbnails/foto.jpg', $this->withExifOrientation($this->quadrantJpegBytes(800, 400), 6, true));

        $result = (new FlyerOptimizer)->make('thumbnails/foto.jpg', 'program/7/flyer', 'hasil');

        $this->assertSame('YRBG', implode('', $this->quadrantColors(Storage::disk('public')->get($result['path']))));
    }

    public function test_ukuran_berkas_yang_ditampilkan_menukar_lebar_dan_tinggi_untuk_orientasi_5_sampai_8(): void
    {
        Storage::disk('public')->put('thumbnails/sisi.jpg', $this->withExifOrientation($this->quadrantJpegBytes(800, 400), 6));
        Storage::disk('public')->put('thumbnails/tegak.jpg', $this->withExifOrientation($this->quadrantJpegBytes(800, 400), 3));
        Storage::disk('public')->put('thumbnails/polos.jpg', $this->quadrantJpegBytes(800, 400));

        $this->assertSame([400, 800], ProgramFlyer::dimensions('thumbnails/sisi.jpg'));
        $this->assertSame([800, 400], ProgramFlyer::dimensions('thumbnails/tegak.jpg'));
        $this->assertSame([800, 400], ProgramFlyer::dimensions('thumbnails/polos.jpg'));
    }

    public function test_jpeg_tanpa_exif_dan_berkas_bukan_jpeg_dianggap_orientasi_1(): void
    {
        $this->assertSame(1, FlyerOptimizer::orientation($this->quadrantJpegBytes(40, 20)));
        $this->assertSame(1, FlyerOptimizer::orientation($this->pngBytes(40, 20)));
        $this->assertSame(1, FlyerOptimizer::orientation(''));
        $this->assertSame(1, FlyerOptimizer::orientation('bukan gambar'));
    }

    public function test_png_dengan_orientasi_tidak_diputar_dan_tidak_ditukar(): void
    {
        // Hanya JPEG yang dibaca EXIF-nya: PNG (tanpa segmen APP1) tidak berubah.
        Storage::disk('public')->put('thumbnails/a.png', $this->pngBytes(800, 400, 300));

        $result = (new FlyerOptimizer)->make('thumbnails/a.png', 'program/7/flyer', 'hasil');

        $this->assertSame([800, 400], [$result['source_width'], $result['source_height']]);
    }

    public function test_nilai_orientasi_tidak_sah_dan_exif_terpotong_tidak_melempar(): void
    {
        $this->assertSame(1, FlyerOptimizer::orientation($this->withExifOrientation($this->quadrantJpegBytes(40, 20), 9)));
        $this->assertSame(1, FlyerOptimizer::orientation($this->withExifOrientation($this->quadrantJpegBytes(40, 20), 0)));

        $exif = $this->withExifOrientation($this->quadrantJpegBytes(40, 20), 6);

        foreach ([3, 5, 9, 14, 20, 28, 33] as $cut) {
            $this->assertContains(FlyerOptimizer::orientation(substr($exif, 0, $cut)), [1, 6], "dipotong di byte {$cut}");
        }
    }
}
