<?php

namespace Tests\Unit;

use App\Support\FlyerOptimizer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use Tests\Concerns\MakesTestImages;
use Tests\TestCase;

/**
 * L-15: FlyerOptimizer::makeScaled() (lebar maksimum ditentukan pemanggil), dipakai sampul video pratinjau (1280 px). Flyer tidak
 * berubah: make() tetap 800 px dengan tanda tangan yang sama (belasan tes mewarisi kelas ini dan menimpa make()).
 */
class FlyerOptimizerScaledTest extends TestCase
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

    public function test_make_tetap_lebar_800_dan_tanda_tangannya_tidak_berubah(): void
    {
        $source = $this->saved('thumbnails/lebar.jpg', $this->jpegBytes(1920, 1080));

        $result = (new FlyerOptimizer)->make($source, 'program/7/flyer', 'hasil');

        $this->assertSame('copy', $result['status']);
        $this->assertSame([800, 450], [$result['width'], $result['height']], 'flyer tetap 800 px');

        // Kelas tes yang menimpa make() memakai tanda tangan ini; berubah = fatal "tidak kompatibel" pada belasan kelas tes.
        $parameters = array_map(fn ($p) => ($p->getType() ?? '').' $'.$p->getName().($p->isOptional() ? '=' : ''), (new ReflectionMethod(FlyerOptimizer::class, 'make'))->getParameters());
        $this->assertSame(['string $source', 'string $directory', 'string $name', 'bool $write='], $parameters);
        $this->assertSame('array', (string) (new ReflectionMethod(FlyerOptimizer::class, 'make'))->getReturnType());
    }

    public function test_lebar_maksimum_ditentukan_pemanggil_dan_berkas_asli_tidak_disentuh(): void
    {
        $bytes = $this->jpegBytes(1920, 1080, 90, 1500);
        $source = $this->saved('program/7/asli.jpg', $bytes);

        $besar = (new FlyerOptimizer)->makeScaled($source, 'program/7/poster', 'asli-w1280', 1280);
        $kecil = (new FlyerOptimizer)->makeScaled($source, 'program/7/poster', 'asli-w640', 640);

        $this->assertSame('copy', $besar['status']);
        $this->assertSame('program/7/poster/asli-w1280.webp', $besar['path']);
        $this->assertSame([1280, 720], [$besar['width'], $besar['height']]);
        $this->assertSame([1920, 1080], [$besar['source_width'], $besar['source_height']]);
        $this->assertLessThan($besar['source_bytes'], $besar['bytes']);

        $this->assertSame('copy', $kecil['status']);
        $this->assertSame([640, 360], [$kecil['width'], $kecil['height']]);
        $this->assertLessThan($besar['bytes'], $kecil['bytes'], 'salinan 640 lebih ringan dari 1280');

        $info = getimagesizefromstring(Storage::disk('public')->get($besar['path']));
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);
        $this->assertSame([1280, 720], [$info[0], $info[1]]);
        $this->assertSame($bytes, Storage::disk('public')->get($source), 'berkas asli tidak berubah satu byte pun');
    }

    public function test_gambar_yang_lebih_sempit_dari_batas_tidak_diperbesar(): void
    {
        $source = $this->saved('program/7/sempit.jpg', $this->jpegBytes(900, 506, 95, 1500));

        $result = (new FlyerOptimizer)->makeScaled($source, 'program/7/poster', 'sempit-w1280', 1280);

        $this->assertContains($result['status'], ['copy', 'original']);

        if ($result['status'] === 'copy') {
            $this->assertSame([900, 506], [$result['width'], $result['height']], 'tidak diperbesar ke 1280');
        }
    }

    public function test_png_transparan_tetap_transparan_pada_lebar_1280(): void
    {
        $source = $this->saved('program/7/alfa.png', $this->transparentPngBytes(1600, 400));

        $result = (new FlyerOptimizer)->makeScaled($source, 'program/7/poster', 'alfa-w1280', 1280);

        $this->assertSame('copy', $result['status']);
        $this->assertSame([1280, 320], [$result['width'], $result['height']]);
        $webp = Storage::disk('public')->get($result['path']);
        $this->assertGreaterThanOrEqual(120, $this->alphaAt($webp, 10, 100), 'sisi kiri tetap transparan');
        $this->assertLessThanOrEqual(5, $this->alphaAt($webp, 1270, 100), 'sisi kanan tetap pekat');
    }

    public function test_orientasi_exif_diterapkan_pada_salinan_sampul(): void
    {
        $source = $this->saved('program/7/foto.jpg', $this->withExifOrientation($this->quadrantJpegBytes(1600, 800), 6));

        $result = (new FlyerOptimizer)->makeScaled($source, 'program/7/poster', 'foto-w1280', 1280);

        $this->assertSame('copy', $result['status']);
        $this->assertSame([800, 1600], [$result['source_width'], $result['source_height']], 'ukuran sebagaimana tampil (ditukar)');
        $this->assertSame('YRBG', implode('', $this->quadrantColors(Storage::disk('public')->get($result['path']))));
    }

    public function test_gagal_tidak_melempar_dan_log_berawalan_sampul_pratinjau(): void
    {
        Log::spy();
        $optimizer = new class extends FlyerOptimizer
        {
            public function webpAvailable(): bool
            {
                return false;
            }
        };
        $source = $this->saved('program/7/asli.jpg', $this->jpegBytes(1920, 1080));

        $result = $optimizer->makeScaled($source, 'program/7/poster', 'asli-w1280', 1280, true, 'Sampul pratinjau');

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('WebP', $result['reason']);
        Storage::disk('public')->assertMissing('program/7/poster/asli-w1280.webp');
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $pesan, array $konteks) => str_starts_with($pesan, 'Sampul pratinjau:')
            && $konteks === ['berkas' => $source, 'alasan' => $result['reason']]);
    }

    public function test_log_flyer_tidak_berubah_dan_berkas_rusak_tidak_melempar(): void
    {
        Log::spy();
        $source = $this->saved('thumbnails/rusak.jpg', 'bukan gambar sama sekali');

        $flyer = (new FlyerOptimizer)->make($source, 'program/7/flyer', 'hasil');
        $sampul = (new FlyerOptimizer)->makeScaled($source, 'program/7/poster', 'rusak-w1280', 1280, true, 'Sampul pratinjau');

        $this->assertSame('failed', $flyer['status']);
        $this->assertSame('failed', $sampul['status']);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $pesan) => str_starts_with($pesan, 'Flyer program:'))->once();
        Log::shouldHaveReceived('warning')->withArgs(fn (string $pesan) => str_starts_with($pesan, 'Sampul pratinjau:'))->once();
    }

    public function test_hitung_saja_tidak_menulis_berkas_dan_tidak_mencatat_log(): void
    {
        Log::spy();
        $source = $this->saved('program/7/asli.jpg', $this->jpegBytes(1920, 1080, 90, 1500));
        $before = Storage::disk('public')->allFiles();

        $result = (new FlyerOptimizer)->makeScaled($source, 'program/7/poster', 'asli-w1280', 1280, false, 'Sampul pratinjau');

        $this->assertSame('copy', $result['status']);
        $this->assertSame($before, Storage::disk('public')->allFiles(), 'tidak ada berkas baru');
        Log::shouldNotHaveReceived('warning');
    }
}
