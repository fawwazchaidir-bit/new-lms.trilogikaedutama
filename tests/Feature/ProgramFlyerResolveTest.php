<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\ProgramContent;
use App\Support\ProgramFlyer;
use App\Support\ProgramPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20): ProgramPage::flyer(). Urutan sumber: isian admin "Flyer program" > courses.thumbnail > null.
 * Berkas hilang, bukan gambar, atau bukan berkas lokal = tidak ada elemen (tanpa gambar pengganti).
 */
class ProgramFlyerResolveTest extends TestCase
{
    use BuildsLmsFixtures;
    use MakesTestImages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Uji E20', 'slug' => 'kelas-uji-e20', 'price' => 250000], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'v1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    private function store(string $path, string $bytes): void
    {
        Storage::disk('public')->put($path, $bytes);
    }

    private function flyer(Course $course): ?array
    {
        return (new ProgramPage($course->fresh()))->flyer();
    }

    // ------------------------------------------------------------ sumber

    public function test_tanpa_flyer_dan_tanpa_thumbnail_tidak_ada_elemen(): void
    {
        $this->assertNull($this->flyer($this->course()));
    }

    public function test_thumbnail_dipakai_bila_tidak_ada_unggahan(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/flyer.jpg']);
        $this->store('thumbnails/flyer.jpg', $this->jpegBytes(1080, 1350, 90, 300));

        $flyer = $this->flyer($course);

        $this->assertSame(asset('storage/thumbnails/flyer.jpg'), $flyer['url']);
        $this->assertSame($flyer['url'], $flyer['full_url']);
        $this->assertSame([1080, 1350], [$flyer['width'], $flyer['height']]);
        $this->assertSame('Kelas Uji E20', $flyer['alt']);
        $this->assertSame('thumbnail', $flyer['source']);
        $this->assertFalse($flyer['optimized']);
    }

    public function test_unggahan_admin_mengalahkan_thumbnail(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/flyer.jpg']);
        $course->forceFill(['page_content' => ['flyer' => 'storage/program/'.$course->id.'/flyer/unggahan.png', 'flyer_alt' => 'Flyer promo kelas', 'flyer_width' => 1080, 'flyer_height' => 1080]])->save();
        $this->store('thumbnails/flyer.jpg', $this->jpegBytes(400, 500, 80, 50));
        $this->store('program/'.$course->id.'/flyer/unggahan.png', $this->pngBytes(300, 300));

        $flyer = $this->flyer($course);

        $this->assertSame(asset('storage/program/'.$course->id.'/flyer/unggahan.png'), $flyer['url']);
        $this->assertSame('Flyer promo kelas', $flyer['alt']);
        $this->assertSame([1080, 1080], [$flyer['width'], $flyer['height']]);
        $this->assertSame('upload', $flyer['source']);
    }

    public function test_alt_unggahan_yang_kosong_jatuh_ke_judul_kursus(): void
    {
        $course = $this->course();
        $course->forceFill(['page_content' => ['flyer' => 'storage/program/'.$course->id.'/flyer/a.png', 'flyer_alt' => '  ']])->save();
        $this->store('program/'.$course->id.'/flyer/a.png', $this->pngBytes(120, 60));

        $flyer = $this->flyer($course);

        $this->assertSame('Kelas Uji E20', $flyer['alt']);
        $this->assertSame([120, 60], [$flyer['width'], $flyer['height']], 'ukuran dibaca dari berkas bila tidak tercatat');
    }

    // ------------------------------------------------------------ berkas hilang atau tidak sah

    public function test_thumbnail_yang_berkasnya_tidak_ada_di_disk_tanpa_elemen(): void
    {
        $this->assertNull($this->flyer($this->course(['thumbnail' => 'thumbnails/hilang.jpg'])));
    }

    public function test_unggahan_yang_berkasnya_hilang_jatuh_ke_thumbnail_dan_tanpa_keduanya_null(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/flyer.jpg']);
        $course->forceFill(['page_content' => ['flyer' => 'storage/program/'.$course->id.'/flyer/hilang.png']])->save();
        $this->store('thumbnails/flyer.jpg', $this->jpegBytes(300, 400, 80, 50));

        $this->assertSame('thumbnail', $this->flyer($course)['source']);

        Storage::disk('public')->delete('thumbnails/flyer.jpg');
        $this->assertNull($this->flyer($course));
    }

    public function test_thumbnail_url_luar_atau_jalur_tidak_aman_tidak_dipakai(): void
    {
        $this->store('thumbnails/flyer.jpg', $this->jpegBytes(300, 400, 80, 50));

        foreach (['https://cdn.example.com/flyer.jpg', 'http://x.test/a.png', '//cdn.example.com/a.png', '/etc/passwd', 'thumbnails/../thumbnails/flyer.jpg', 'thumbnails\\flyer.jpg', "thumbnails/a\0.jpg"] as $thumbnail) {
            $course = $this->course(['thumbnail' => $thumbnail, 'slug' => 'k-'.md5($thumbnail)]);

            $this->assertNull(ProgramFlyer::thumbnailPath($course), 'dikenali sebagai bukan berkas lokal: '.$thumbnail);
            $this->assertNull($this->flyer($course), $thumbnail);
        }

        $this->assertSame('thumbnails/flyer.jpg', ProgramFlyer::thumbnailPath($this->course(['thumbnail' => ' thumbnails/flyer.jpg ', 'slug' => 'k-ok'])));
    }

    public function test_berkas_yang_bukan_gambar_tanpa_elemen(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/rusak.jpg']);
        $this->store('thumbnails/rusak.jpg', 'bukan gambar');

        $this->assertNull($this->flyer($course));
    }

    public function test_jalur_unggahan_di_luar_folder_flyer_kursus_ini_diabaikan(): void
    {
        $course = $this->course();
        $this->store('program/999/flyer/milik-lain.png', $this->pngBytes(100, 100));
        $this->store('program/'.$course->id.'/foto.png', $this->pngBytes(100, 100));

        foreach (['storage/program/999/flyer/milik-lain.png', 'storage/program/'.$course->id.'/foto.png'] as $path) {
            $course->forceFill(['page_content' => ['flyer' => $path]])->save();
            $this->assertNull($this->flyer($course), $path);
        }
    }

    // ------------------------------------------------------------ salinan WebP

    public function test_salinan_thumbnail_dipakai_dan_klik_membuka_berkas_asli(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/flyer.jpg']);
        $copy = 'program/'.$course->id.'/flyer/thumb-abc.webp';
        $this->store('thumbnails/flyer.jpg', $this->jpegBytes(1080, 1350, 90, 300));
        $this->store($copy, $this->webpBytes(800, 1000));
        $course->forceFill(['page_content' => ['flyer_thumb' => ['source' => 'thumbnails/flyer.jpg', 'width' => 1080, 'height' => 1350, 'web' => ['path' => 'storage/'.$copy, 'width' => 800, 'height' => 1000]]]])->save();

        $flyer = $this->flyer($course);

        $this->assertSame(asset('storage/'.$copy), $flyer['url']);
        $this->assertSame(asset('storage/thumbnails/flyer.jpg'), $flyer['full_url']);
        $this->assertSame([800, 1000], [$flyer['width'], $flyer['height']], 'width/height mengikuti berkas yang dirender');
        $this->assertTrue($flyer['optimized']);
    }

    public function test_catatan_salinan_basi_diabaikan_setelah_thumbnail_diganti(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/baru.jpg']);
        $copy = 'program/'.$course->id.'/flyer/thumb-lama.webp';
        $this->store('thumbnails/baru.jpg', $this->jpegBytes(1000, 1000, 80, 100));
        $this->store($copy, $this->webpBytes(800, 800));
        $course->forceFill(['page_content' => ['flyer_thumb' => ['source' => 'thumbnails/lama.jpg', 'width' => 1080, 'height' => 1080, 'web' => ['path' => 'storage/'.$copy, 'width' => 800, 'height' => 800]]]])->save();

        $flyer = $this->flyer($course);

        $this->assertSame(asset('storage/thumbnails/baru.jpg'), $flyer['url'], 'salinan milik thumbnail yang lama tidak boleh dipakai');
        $this->assertSame([1000, 1000], [$flyer['width'], $flyer['height']]);
        $this->assertFalse($flyer['optimized']);
    }

    public function test_salinan_yang_berkasnya_hilang_jatuh_ke_berkas_asli(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/flyer.jpg']);
        $this->store('thumbnails/flyer.jpg', $this->jpegBytes(900, 900, 80, 100));
        $course->forceFill(['page_content' => ['flyer_thumb' => ['source' => 'thumbnails/flyer.jpg', 'width' => 900, 'height' => 900,
            'web' => ['path' => 'storage/program/'.$course->id.'/flyer/thumb-hilang.webp', 'width' => 800, 'height' => 800]]]])->save();

        $flyer = $this->flyer($course);

        $this->assertSame(asset('storage/thumbnails/flyer.jpg'), $flyer['url']);
        $this->assertSame([900, 900], [$flyer['width'], $flyer['height']]);
    }

    public function test_catatan_asli_sudah_cukup_memakai_berkas_asli_dengan_ukuran_tercatat(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/kecil.webp']);
        $this->store('thumbnails/kecil.webp', $this->webpBytes(600, 800, 15));
        $course->forceFill(['page_content' => ['flyer_thumb' => ['source' => 'thumbnails/kecil.webp', 'width' => 600, 'height' => 800, 'web' => null]]])->save();

        $flyer = $this->flyer($course);

        $this->assertSame(asset('storage/thumbnails/kecil.webp'), $flyer['url']);
        $this->assertSame([600, 800], [$flyer['width'], $flyer['height']]);
        $this->assertFalse($flyer['optimized']);
    }

    public function test_salinan_unggahan_dipakai_dan_jalur_salinan_di_luar_folder_flyer_ditolak(): void
    {
        $course = $this->course();
        $id = $course->id;
        $this->store("program/$id/flyer/a.png", $this->pngBytes(1080, 1080, 300));
        $this->store("program/$id/flyer/a-web.webp", $this->webpBytes(800, 800));
        $this->store("program/$id/lain.webp", $this->webpBytes(800, 800));
        $base = ['flyer' => "storage/program/$id/flyer/a.png", 'flyer_width' => 1080, 'flyer_height' => 1080];

        $course->forceFill(['page_content' => $base + ['flyer_web' => ['path' => "storage/program/$id/flyer/a-web.webp", 'width' => 800, 'height' => 800]]])->save();
        $flyer = $this->flyer($course);
        $this->assertSame(asset("storage/program/$id/flyer/a-web.webp"), $flyer['url']);
        $this->assertSame(asset("storage/program/$id/flyer/a.png"), $flyer['full_url']);
        $this->assertSame([800, 800], [$flyer['width'], $flyer['height']]);

        $course->forceFill(['page_content' => $base + ['flyer_web' => ['path' => "storage/program/$id/lain.webp", 'width' => 800, 'height' => 800]]])->save();
        $this->assertSame(asset("storage/program/$id/flyer/a.png"), $this->flyer($course)['url']);
    }

    // ------------------------------------------------------------ efek samping

    public function test_kunci_flyer_bukan_isi_halaman_dan_tidak_menyembunyikan_tentang_kelas(): void
    {
        $course = $this->course(['long_description' => 'Penjelasan panjang dari admin lama.']);
        $this->assertFalse(ProgramContent::hasOwnContent($course));
        $this->assertSame('Penjelasan panjang dari admin lama.', (new ProgramPage($course))->aboutText());

        // Hanya kunci flyer di page_content (unggahan admin + catatan salinan thumbnail dari perintah): tetap bukan isi halaman.
        $course->forceFill(['page_content' => [
            'flyer' => 'storage/program/'.$course->id.'/flyer/a.png', 'flyer_alt' => 'x', 'flyer_width' => 1, 'flyer_height' => 1,
            'flyer_web' => null, 'flyer_thumb' => ['source' => 'thumbnails/a.jpg', 'width' => 1, 'height' => 1, 'web' => null],
        ]])->save();
        $course = $course->fresh();

        $this->assertFalse(ProgramContent::hasOwnContent($course));
        $this->assertSame('Penjelasan panjang dari admin lama.', (new ProgramPage($course))->aboutText());

        // Isian halaman yang sebenarnya tetap dihitung.
        $course->forceFill(['page_content' => ['subtitle' => 'Subjudul', 'flyer_thumb' => ['source' => 'x']]])->save();
        $this->assertTrue(ProgramContent::hasOwnContent($course->fresh()));
    }

    public function test_hasil_dihitung_sekali_per_halaman(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/flyer.jpg']);
        $this->store('thumbnails/flyer.jpg', $this->jpegBytes(300, 400, 80, 50));
        $page = new ProgramPage($course);

        $first = $page->flyer();
        Storage::disk('public')->delete('thumbnails/flyer.jpg');

        $this->assertSame($first, $page->flyer());
    }
}
