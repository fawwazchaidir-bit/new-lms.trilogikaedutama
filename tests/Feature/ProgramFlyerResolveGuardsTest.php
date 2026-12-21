<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\ProgramFlyer;
use App\Support\ProgramPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20): penjaga ProgramFlyer::resolve() pada data yang REALISTIS (ukuran sudah tercatat, tetapi berkas hilang atau
 * ditimpa). Di produksi admin selalu menyimpan flyer_width/flyer_height dan perintah selalu mencatat ukuran, jadi penjaga "berkas
 * tidak ada" harus bekerja walau ukuran ada, dan salinan WebP yang basi karena berkas ditimpa di jalur yang sama harus diabaikan.
 */
class ProgramFlyerResolveGuardsTest extends TestCase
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

    private function flyer(Course $course): ?array
    {
        return (new ProgramPage($course->fresh()))->flyer();
    }

    // ------------------------------------------------------------ berkas hilang walau ukuran tercatat

    public function test_thumbnail_hilang_walau_catatan_ukuran_ada_tanpa_elemen(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/hilang.jpg']);
        $course->forceFill(['page_content' => ['flyer_thumb' => ['source' => 'thumbnails/hilang.jpg', 'width' => 1080, 'height' => 1350, 'web' => null]]])->save();

        $this->assertNull($this->flyer($course), 'berkas tidak ada: tanpa elemen, bukan <img> rusak');
    }

    public function test_unggahan_hilang_walau_ukuran_tercatat_jatuh_ke_thumbnail(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/flyer.jpg']);
        Storage::disk('public')->put('thumbnails/flyer.jpg', $this->jpegBytes(300, 400, 80, 50));
        $course->forceFill(['page_content' => ['flyer' => 'storage/program/'.$course->id.'/flyer/hilang.png', 'flyer_width' => 1080, 'flyer_height' => 1080, 'flyer_alt' => 'x']])->save();

        $flyer = $this->flyer($course);

        $this->assertSame('thumbnail', $flyer['source']);
        $this->assertSame([300, 400], [$flyer['width'], $flyer['height']]);
    }

    public function test_unggahan_hilang_dan_thumbnail_hilang_tanpa_elemen(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/hilang.jpg']);
        $course->forceFill(['page_content' => ['flyer' => 'storage/program/'.$course->id.'/flyer/hilang.png', 'flyer_width' => 1080, 'flyer_height' => 1080]])->save();

        $this->assertNull($this->flyer($course));
    }

    public function test_ukuran_tercatat_nol_dibaca_ulang_dari_berkas_bukan_atribut_nol(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/a.jpg']);
        Storage::disk('public')->put('thumbnails/a.jpg', $this->jpegBytes(300, 400, 80, 50));
        $course->forceFill(['page_content' => ['flyer_thumb' => ['source' => 'thumbnails/a.jpg', 'width' => 0, 'height' => 0, 'web' => null]]])->save();

        $flyer = $this->flyer($course);

        $this->assertSame([300, 400], [$flyer['width'], $flyer['height']]);
    }

    public function test_ukuran_unggahan_nol_dibaca_ulang_dari_berkas(): void
    {
        $course = $this->course();
        $path = 'program/'.$course->id.'/flyer/u.jpg';
        Storage::disk('public')->put($path, $this->jpegBytes(320, 240, 80, 50));
        $course->forceFill(['page_content' => ['flyer' => 'storage/'.$path, 'flyer_width' => 0, 'flyer_height' => 0, 'flyer_alt' => 'x']])->save();

        $flyer = $this->flyer($course);

        $this->assertSame([320, 240], [$flyer['width'], $flyer['height']]);
    }

    // ------------------------------------------------------------ berkas ditimpa di jalur yang sama

    public function test_tanda_tangan_berkas_berubah_bila_isinya_ditimpa_dan_kosong_untuk_folder_atau_berkas_hilang(): void
    {
        Storage::disk('public')->put('thumbnails/a.jpg', $this->jpegBytes(300, 400, 80, 50));
        $first = ProgramFlyer::signature('thumbnails/a.jpg');

        Storage::disk('public')->put('thumbnails/a.jpg', $this->jpegBytes(600, 800, 90, 300));
        $second = ProgramFlyer::signature('thumbnails/a.jpg');

        $this->assertNotNull($first);
        $this->assertNotSame($first, $second);

        Storage::disk('public')->makeDirectory('thumbnails/folder');
        $this->assertNull(ProgramFlyer::signature('thumbnails/folder'), 'folder bukan berkas');
        $this->assertNull(ProgramFlyer::signature('thumbnails/tidak-ada.jpg'));
    }

    public function test_catatan_salinan_tanpa_tanda_tangan_dianggap_berlaku_dan_yang_berbeda_jalur_atau_tanda_tangan_basi(): void
    {
        Storage::disk('public')->put('thumbnails/a.jpg', $this->jpegBytes(300, 400, 80, 50));
        $signature = ProgramFlyer::signature('thumbnails/a.jpg');

        $this->assertTrue(ProgramFlyer::recordIsCurrent(['source' => 'thumbnails/a.jpg'], 'thumbnails/a.jpg'));
        $this->assertTrue(ProgramFlyer::recordIsCurrent(['source' => 'thumbnails/a.jpg', 'signature' => $signature], 'thumbnails/a.jpg'));
        $this->assertFalse(ProgramFlyer::recordIsCurrent(['source' => 'thumbnails/a.jpg', 'signature' => '1-1'], 'thumbnails/a.jpg'));
        $this->assertFalse(ProgramFlyer::recordIsCurrent(['source' => 'thumbnails/lain.jpg', 'signature' => $signature], 'thumbnails/a.jpg'));
        $this->assertFalse(ProgramFlyer::recordIsCurrent(null, 'thumbnails/a.jpg'));
    }

    public function test_thumbnail_ditimpa_di_jalur_sama_salinan_lama_diabaikan_dan_perintah_membuat_salinan_baru(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/a.jpg']);
        Storage::disk('public')->put('thumbnails/a.jpg', $this->jpegBytes(1600, 2000, 92, 800));
        Artisan::call('program:flyers');

        $old = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame([800, 1000], [$old['web']['width'], $old['web']['height']]);
        Storage::disk('public')->assertExists(substr($old['web']['path'], 8));

        // Berkas ditimpa dengan gambar lain di jalur yang sama (mis. lewat File Manager cPanel).
        Storage::disk('public')->put('thumbnails/a.jpg', $this->jpegBytes(1080, 1080, 92, 800));

        $stale = $this->flyer($course);
        $this->assertFalse($stale['optimized'], 'salinan lama (gambar lain) tidak boleh dipakai');
        $this->assertSame(asset('storage/thumbnails/a.jpg'), $stale['url']);
        $this->assertSame([1080, 1080], [$stale['width'], $stale['height']], 'ukuran dibaca dari berkas yang sekarang');

        Artisan::call('program:flyers');
        $this->assertStringContainsString('salinan baru 1', Artisan::output(), 'bukan "dilewati (sudah ada salinan)"');

        $fresh = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame([1080, 1080], [$fresh['width'], $fresh['height']]);
        $this->assertSame([800, 800], [$fresh['web']['width'], $fresh['web']['height']]);
        $this->assertNotSame($old['signature'], $fresh['signature']);
        Storage::disk('public')->assertMissing(substr($old['web']['path'], 8));
        Storage::disk('public')->assertExists(substr($fresh['web']['path'], 8));

        $page = $this->flyer($course);
        $this->assertTrue($page['optimized']);
        $this->assertSame([800, 800], [$page['width'], $page['height']]);
    }
}
