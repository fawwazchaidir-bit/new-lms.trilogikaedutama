<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Support\ProgramFlyerCopies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20-1, temuan AU2-2): "salinan lama dihapus hanya SESUDAH pencatatan salinan baru berhasil" harus berlaku juga bila
 * pencatatan GAGAL (transaksi dibatalkan). Kalau salinan lama dihapus di dalam transaksi atau sebelum penyimpanan, kegagalan
 * meninggalkan catatan lama yang menunjuk berkas yang sudah hilang, dan halaman membuat tautan gambar yang patah sampai konversi
 * berikutnya. Tes sebelumnya hanya menguji cabang hasil basi, dan kasus pencatatan gagal tidak punya catatan sebelumnya.
 */
class ProgramFlyerCopiesRecordFailureTest extends TestCase
{
    use BuildsLmsFixtures;
    use MakesTestImages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /** Kursus terbit dengan salinan thumbnail A tercatat, lalu thumbnail diganti ke B (belum punya salinan). @return array{0: Course, 1: array} */
    private function courseWithRecordedCopyAndSwappedThumbnail(): array
    {
        $course = $this->makeCourse(null, ['title' => 'Kelas Uji', 'slug' => 'kelas-uji', 'price' => 250000, 'thumbnail' => 'thumbnails/a.jpg']);
        Storage::disk('public')->put('thumbnails/a.jpg', $this->jpegBytes(1600, 2000, 92, 800));
        ProgramFlyerCopies::refresh($course);

        $old = $course->fresh()->page_content['flyer_thumb'];
        Storage::disk('public')->assertExists(substr($old['web']['path'], strlen('storage/')));

        Storage::disk('public')->put('thumbnails/b.jpg', $this->jpegBytes(1500, 1900, 90, 700));
        $course->forceFill(['thumbnail' => 'thumbnails/b.jpg'])->save();

        return [$course->fresh(), $old];
    }

    /** Gagalkan penulisan baris kursus (event `updating`) sampai $armed false. Dispatcher event dibuat ulang per tes. */
    private function failCourseWrites(bool &$armed): void
    {
        Course::updating(function () use (&$armed) {
            if ($armed) {
                throw new \RuntimeException('gagal_catat');
            }
        });
    }

    private function assertOldCopyAndRecordIntact(Course $course, array $old): void
    {
        $this->assertSame($old, $course->fresh()->page_content['flyer_thumb'], 'catatan lama utuh');
        Storage::disk('public')->assertExists(substr($old['web']['path'], strlen('storage/')));
        $this->assertSame(
            [substr($old['web']['path'], strlen('storage/'))],
            Storage::disk('public')->allFiles('program/'.$course->id.'/flyer'),
            'hanya salinan lama: salinan baru yang yatim dihapus, dan tidak ada yang lain'
        );
        Storage::disk('public')->assertExists('thumbnails/a.jpg'); // thumbnail asli tidak pernah disentuh
        Storage::disk('public')->assertExists('thumbnails/b.jpg');
    }

    public function test_pencatatan_gagal_lewat_refresh_menjaga_salinan_lama_dan_catatan_lama(): void
    {
        [$course, $old] = $this->courseWithRecordedCopyAndSwappedThumbnail();
        $armed = true;
        $this->failCourseWrites($armed);

        ProgramFlyerCopies::refresh($course); // tidak pernah melempar
        $armed = false;

        $this->assertOldCopyAndRecordIntact($course, $old);
    }

    public function test_pencatatan_gagal_lewat_sync_melempar_tetapi_menjaga_salinan_lama_dan_catatan_lama(): void
    {
        [$course, $old] = $this->courseWithRecordedCopyAndSwappedThumbnail();
        $armed = true;
        $this->failCourseWrites($armed);

        try {
            ProgramFlyerCopies::sync($course); // pemanggilnya (perintah) yang menangkap galat per kursus
            $this->fail('sync() semestinya meneruskan galat pencatatan ke pemanggil');
        } catch (\RuntimeException $e) {
            $this->assertSame('gagal_catat', $e->getMessage());
        }
        $armed = false;

        $this->assertOldCopyAndRecordIntact($course, $old);
    }

    public function test_sesudah_pencatatan_gagal_percobaan_berikutnya_menggantikan_salinan_lama(): void
    {
        [$course, $old] = $this->courseWithRecordedCopyAndSwappedThumbnail();
        $armed = true;
        $this->failCourseWrites($armed);
        ProgramFlyerCopies::refresh($course);
        $armed = false;

        ProgramFlyerCopies::refresh($course->fresh());

        $record = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame('thumbnails/b.jpg', $record['source']);
        $this->assertNotSame($old['web']['path'], $record['web']['path']);
        Storage::disk('public')->assertMissing(substr($old['web']['path'], strlen('storage/')));
        $this->assertSame([substr($record['web']['path'], strlen('storage/'))], Storage::disk('public')->allFiles('program/'.$course->id.'/flyer'));
    }
}
