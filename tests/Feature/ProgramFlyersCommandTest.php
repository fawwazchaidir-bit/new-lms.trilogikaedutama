<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Support\FlyerOptimizer;
use App\Support\ProgramPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20): php artisan program:flyers [--dry-run]. Salinan WebP untuk thumbnail kursus terbit yang belum punya salinan.
 * Idempoten, --dry-run tidak menulis apa pun, hanya menulis di program/{id}/flyer/, thumbnail asli tidak pernah disentuh.
 */
class ProgramFlyersCommandTest extends TestCase
{
    use BuildsLmsFixtures;
    use MakesTestImages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function course(string $slug, array $attributes = [], string|false|null $thumbnailBytes = null): Course
    {
        $thumbnail = array_key_exists('thumbnail', $attributes) ? $attributes['thumbnail'] : 'thumbnails/'.$slug.'.jpg';
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas '.$slug, 'slug' => $slug, 'price' => 250000, 'thumbnail' => $thumbnail], $attributes));

        if ($thumbnail !== null && $thumbnail !== '' && ! str_contains($thumbnail, '://') && $thumbnailBytes !== false) {
            Storage::disk('public')->put($thumbnail, $thumbnailBytes ?? $this->jpegBytes(1600, 2000, 92, 800));
        }

        return $course->fresh();
    }

    /** @return array{0: int, 1: string} [kode keluar, keluaran] */
    private function flyers(array $options = []): array
    {
        $code = Artisan::call('program:flyers', $options);

        return [$code, Artisan::output()];
    }

    /** @return array<string, string> jalur => md5, seluruh disk publik */
    private function snapshot(): array
    {
        $disk = Storage::disk('public');
        $files = [];

        foreach ($disk->allFiles() as $file) {
            $files[$file] = md5($disk->get($file));
        }
        ksort($files);

        return $files;
    }

    private function flyer(Course $course): ?array
    {
        return (new ProgramPage($course->fresh()))->flyer();
    }

    // ------------------------------------------------------------ dry-run

    public function test_dry_run_melaporkan_kursus_dan_perkiraan_tanpa_menulis_apa_pun(): void
    {
        Log::spy();
        $course = $this->course('professional-trainer');
        $this->course('kursus-rusak', [], 'bukan gambar');
        $before = $this->snapshot();
        $rowBefore = $course->fresh()->getAttributes();

        [$code, $output] = $this->flyers(['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('[DRY-RUN]', $output);
        $this->assertStringContainsString('professional-trainer (id '.$course->id.')', $output);
        $this->assertStringContainsString('800x1000', $output);
        $this->assertStringContainsString('(perkiraan)', $output);
        $this->assertStringContainsString('akan dibuat 1', $output);
        $this->assertStringContainsString('akan gagal 1', $output);
        $this->assertSame($before, $this->snapshot(), 'tidak ada berkas ditulis');
        $this->assertSame($rowBefore, $course->fresh()->getAttributes(), 'tidak ada data diubah');
        $this->assertNull($course->fresh()->page_content);
        Log::shouldNotHaveReceived('warning');
    }

    // ------------------------------------------------------------ jalan nyata

    public function test_membuat_salinan_webp_lebar_800_mencatatnya_dan_halaman_memakainya(): void
    {
        $course = $this->course('professional-trainer');
        $original = Storage::disk('public')->get('thumbnails/professional-trainer.jpg');

        [$code, $output] = $this->flyers();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('salinan baru 1', $output);

        $record = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame('thumbnails/professional-trainer.jpg', $record['source']);
        $this->assertSame([1600, 2000], [$record['width'], $record['height']]);
        $this->assertSame([800, 1000], [$record['web']['width'], $record['web']['height']]);
        $this->assertStringStartsWith('storage/program/'.$course->id.'/flyer/thumb-', $record['web']['path']);

        $copy = Storage::disk('public')->get(substr($record['web']['path'], 8));
        $this->assertSame(IMAGETYPE_WEBP, getimagesizefromstring($copy)[2]);
        $this->assertLessThan(strlen($original), strlen($copy));
        $this->assertSame($original, Storage::disk('public')->get('thumbnails/professional-trainer.jpg'), 'thumbnail asli tidak berubah');

        $flyer = $this->flyer($course);
        $this->assertSame(asset($record['web']['path']), $flyer['url']);
        $this->assertSame(asset('storage/thumbnails/professional-trainer.jpg'), $flyer['full_url']);
        $this->assertTrue($flyer['optimized']);
    }

    public function test_idempoten_jalan_kedua_melaporkan_nol_baru_dan_tidak_mengubah_apa_pun(): void
    {
        $course = $this->course('professional-trainer');
        $this->flyers();
        $files = $this->snapshot();
        $content = $course->fresh()->page_content;

        [$code, $output] = $this->flyers();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('salinan baru 0', $output);
        $this->assertStringContainsString('dilewati 1', $output);
        $this->assertStringContainsString('sudah ada salinan', $output);
        $this->assertSame($files, $this->snapshot());
        $this->assertSame($content, $course->fresh()->page_content);
        $this->assertCount(1, Storage::disk('public')->allFiles('program/'.$course->id.'/flyer'));

        // Dry-run sesudahnya juga melaporkan tidak ada yang akan dibuat.
        [, $dry] = $this->flyers(['--dry-run' => true]);
        $this->assertStringContainsString('akan dibuat 0', $dry);
    }

    public function test_beberapa_kursus_diproses_sekaligus_dan_isian_halaman_lain_dipertahankan(): void
    {
        $a = $this->course('kursus-a', ['page_content' => ['subtitle' => 'Subjudul admin']]);
        $b = $this->course('kursus-b');
        $c = $this->course('kursus-c');

        [, $output] = $this->flyers();

        $this->assertStringContainsString('kursus diperiksa 3 | salinan baru 3', $output);
        foreach ([$a, $b, $c] as $course) {
            $this->assertCount(1, Storage::disk('public')->allFiles('program/'.$course->id.'/flyer'));
            $this->assertTrue($this->flyer($course)['optimized']);
        }
        $this->assertSame('Subjudul admin', $a->fresh()->page_content['subtitle']);
    }

    // ------------------------------------------------------------ yang dilewati

    public function test_kursus_tanpa_thumbnail_draf_unggahan_url_luar_dan_berkas_hilang_dilewati(): void
    {
        $this->course('tanpa-thumbnail', ['thumbnail' => null]);
        $this->course('thumbnail-kosong', ['thumbnail' => '']);
        $draft = $this->course('kursus-draf', ['status' => 'draft']);
        $this->course('url-luar', ['thumbnail' => 'https://cdn.example.com/flyer.jpg']);
        $this->course('berkas-hilang', ['thumbnail' => 'thumbnails/hilang.jpg'], false);
        $upload = $this->course('punya-unggahan');
        $upload->forceFill(['page_content' => ['flyer' => 'storage/program/'.$upload->id.'/flyer/a.png']])->save();
        Storage::disk('public')->put('program/'.$upload->id.'/flyer/a.png', $this->pngBytes(300, 300));
        $before = $this->snapshot();

        [$code, $output] = $this->flyers();

        $this->assertSame(0, $code);
        $this->assertSame($before, $this->snapshot(), 'tidak ada berkas baru untuk yang dilewati');
        $this->assertStringContainsString('salinan baru 0', $output);
        $this->assertStringContainsString('sudah punya flyer unggahan admin', $output);
        $this->assertStringContainsString('thumbnail bukan berkas lokal', $output);
        $this->assertStringContainsString('berkas thumbnail tidak ada di disk', $output);
        $this->assertStringNotContainsString('kursus-draf', $output, 'kursus draf tidak disentuh sama sekali');
        $this->assertNull($draft->fresh()->page_content);
    }

    public function test_hanya_menulis_di_folder_flyer_kursus_dan_tidak_menyentuh_berkas_lain(): void
    {
        $course = $this->course('kursus-a');
        $draft = $this->course('kursus-draf', ['status' => 'draft']);
        Storage::disk('public')->put('program/'.$course->id.'/foto-persona.png', $this->pngBytes(100, 100));
        Storage::disk('public')->put('program/'.$course->id.'/flyer/arsip.txt', 'catatan');
        Storage::disk('public')->put('avatars/orang.jpg', $this->jpegBytes(200, 200, 80, 20));
        $before = $this->snapshot();

        $this->flyers();

        $after = $this->snapshot();
        $added = array_diff_key($after, $before);
        $this->assertCount(1, $added);
        $this->assertStringStartsWith('program/'.$course->id.'/flyer/thumb-', array_key_first($added));
        $this->assertSame($before, array_intersect_key($after, $before), 'berkas yang sudah ada tidak berubah satu pun');
        $this->assertNull($draft->fresh()->page_content);
    }

    public function test_keluaran_tidak_memuat_data_pribadi(): void
    {
        $course = $this->course('professional-trainer');

        [, $output] = $this->flyers();

        $this->assertStringNotContainsString($course->instructor->email, $output);
        $this->assertStringNotContainsString($course->instructor->name, $output);
    }

    public function test_tidak_menyembunyikan_tentang_kelas_pada_kursus_tanpa_isi_sendiri(): void
    {
        $course = $this->course('kursus-lama', ['long_description' => 'Penjelasan panjang dari admin lama.']);
        $this->assertSame('Penjelasan panjang dari admin lama.', (new ProgramPage($course))->aboutText());

        $this->flyers();

        $this->assertNotNull($course->fresh()->page_content);
        $this->assertSame('Penjelasan panjang dari admin lama.', (new ProgramPage($course->fresh()))->aboutText());
    }

    // ------------------------------------------------------------ thumbnail diganti, asli sudah cukup

    public function test_thumbnail_yang_diganti_membuat_salinan_baru_dan_menghapus_salinan_lama(): void
    {
        $course = $this->course('professional-trainer');
        $this->flyers();
        $oldCopy = $course->fresh()->page_content['flyer_thumb']['web']['path'];

        $course->update(['thumbnail' => 'thumbnails/baru.jpg']);
        Storage::disk('public')->put('thumbnails/baru.jpg', $this->jpegBytes(1200, 1200, 90, 600));
        // Sebelum perintah dijalankan: catatan basi diabaikan, halaman memakai thumbnail baru apa adanya.
        $this->assertSame(asset('storage/thumbnails/baru.jpg'), $this->flyer($course)['url']);

        [, $output] = $this->flyers();

        $this->assertStringContainsString('salinan baru 1', $output);
        $record = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame('thumbnails/baru.jpg', $record['source']);
        $this->assertNotSame($oldCopy, $record['web']['path']);
        Storage::disk('public')->assertMissing(substr($oldCopy, 8));
        Storage::disk('public')->assertExists(substr($record['web']['path'], 8));
        Storage::disk('public')->assertExists('thumbnails/professional-trainer.jpg'); // thumbnail lama tetap milik pemiliknya
        $this->assertSame(asset($record['web']['path']), $this->flyer($course)['url']);
    }

    public function test_thumbnail_yang_sudah_cukup_ringan_dicatat_dan_tidak_dicoba_lagi(): void
    {
        $course = $this->course('kursus-kecil', ['thumbnail' => 'thumbnails/kecil.webp'], $this->webpBytes(600, 800, 15));
        $before = $this->snapshot();

        [$code, $output] = $this->flyers();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('asli sudah cukup 1', $output);
        $this->assertSame($before, $this->snapshot(), 'tidak ada salinan yang lebih besar dari asli');
        $record = $course->fresh()->page_content['flyer_thumb'];
        $this->assertNull($record['web']);
        $flyer = $this->flyer($course);
        $this->assertSame(asset('storage/thumbnails/kecil.webp'), $flyer['url']);
        $this->assertSame([600, 800], [$flyer['width'], $flyer['height']]);

        [, $second] = $this->flyers();
        $this->assertStringContainsString('salinan baru 0', $second);
        $this->assertStringContainsString('asli sudah cukup 0', $second);
        $this->assertStringContainsString('sudah ada salinan', $second);
    }

    // ------------------------------------------------------------ gagal

    public function test_konversi_yang_gagal_dilaporkan_tetap_kode_nol_halaman_memakai_berkas_asli_dan_dicoba_lagi_kemudian(): void
    {
        Log::spy();
        $good = $this->course('kursus-baik');
        $bad = $this->course('kursus-gagal');
        // Gambar yang kepalanya sah tetapi gagal didekode (simulasi berkas rusak): hanya milik kursus-gagal.
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            protected function decode(string $bytes): mixed
            {
                static $calls = 0;

                return ++$calls === 2 ? false : parent::decode($bytes);
            }
        });

        [$code, $output] = $this->flyers();

        $this->assertSame(0, $code, 'sebagian gagal tetap berhasil: halaman tidak rusak');
        $this->assertStringContainsString('kursus-gagal (id '.$bad->id.'): GAGAL', $output);
        $this->assertStringContainsString('salinan baru 1', $output);
        $this->assertStringContainsString('gagal 1', $output);
        $this->assertNotNull($good->fresh()->page_content['flyer_thumb']['web']);
        $this->assertNull($bad->fresh()->page_content, 'gagal tidak dicatat');
        $flyer = $this->flyer($bad);
        $this->assertSame(asset('storage/thumbnails/kursus-gagal.jpg'), $flyer['url'], 'berkas asli tetap tampil');
        $this->assertFalse($flyer['optimized']);
        Log::shouldHaveReceived('warning')->once();

        // Jalan berikutnya (berkas/GD sudah beres) mencoba lagi yang gagal saja.
        $this->app->instance(FlyerOptimizer::class, new FlyerOptimizer);
        [, $again] = $this->flyers();
        $this->assertStringContainsString('salinan baru 1', $again);
        $this->assertTrue($this->flyer($bad)['optimized']);
    }

    public function test_gd_tanpa_webp_keluar_dengan_kode_1_tanpa_menulis_dan_halaman_tetap_memakai_asli(): void
    {
        $course = $this->course('professional-trainer');
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function webpAvailable(): bool
            {
                return false;
            }
        });
        $before = $this->snapshot();

        [$code, $output] = $this->flyers();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('tanpa dukungan WebP', $output);
        $this->assertSame($before, $this->snapshot());
        $this->assertNull($course->fresh()->page_content);
        $this->assertSame(asset('storage/thumbnails/professional-trainer.jpg'), $this->flyer($course)['url']);
    }
}
