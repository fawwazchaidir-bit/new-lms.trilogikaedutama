<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Support\FlyerOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Concerns\ComparesJsonColumns;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20-3, sisi perintah): `program:flyers` membaca page_content SEBELUM konversi (lama) lalu menulis seluruh page_content
 * dari bacaan itu. Simpanan admin di antara baca dan tulis hilang, dan hasil konversi yang sudah basi (thumbnail diganti atau
 * berkasnya ditimpa) tercatat sebagai salinan yang berlaku. Pencatatan kini memakai transaksi + baca-ulang terkunci, mengubah HANYA
 * kunci `flyer_thumb`, dan tidak mencatat hasil basi (salinan yatim yang baru ditulis dihapus; dihitung "dilewati", bukan galat).
 *
 * Jendela baca-tulis dibuka dengan seam nyata: FlyerOptimizer pengganti yang MENULIS ke database (atau berkas) di dalam make(),
 * tepat di antara pembacaan awal dan pencatatan akhir.
 */
class ProgramFlyersCommandWriteWindowTest extends TestCase
{
    use BuildsLmsFixtures;
    use ComparesJsonColumns;
    use MakesTestImages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function course(string $slug = 'professional-trainer', array $attributes = []): Course
    {
        $thumbnail = array_key_exists('thumbnail', $attributes) ? $attributes['thumbnail'] : 'thumbnails/'.$slug.'.jpg';
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas '.$slug, 'slug' => $slug, 'price' => 250000, 'thumbnail' => $thumbnail], $attributes));
        Storage::disk('public')->put($thumbnail, $this->jpegBytes(1600, 2000, 92, 800));

        return $course->fresh();
    }

    /** @return array{0: int, 1: string} */
    private function flyers(array $options = []): array
    {
        $code = Artisan::call('program:flyers', $options);

        return [$code, Artisan::output()];
    }

    /** @return list<string> berkas di folder flyer kursus */
    private function copies(Course|int $course): array
    {
        $id = $course instanceof Course ? $course->id : $course;

        return Storage::disk('public')->allFiles('program/'.$id.'/flyer');
    }

    /** FlyerOptimizer yang menjalankan $inWindow tepat sebelum konversi: itu jendela antara baca awal dan tulis akhir perintah. */
    private function optimizerWithWindow(\Closure $inWindow): FlyerOptimizer
    {
        return new class($inWindow) extends FlyerOptimizer
        {
            public int $calls = 0;

            public function __construct(private \Closure $inWindow) {}

            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                if ($this->calls++ === 0) {
                    ($this->inWindow)();
                }

                return parent::make($source, $directory, $name, $write);
            }
        };
    }

    /** Simpanan admin: tulis isian halaman LANGSUNG ke database seperti proses lain. */
    private function adminSaves(int $courseId, array $content, array $columns = []): void
    {
        $row = DB::table('courses')->where('id', $courseId)->first();
        $current = json_decode((string) $row->page_content, true) ?: [];

        DB::table('courses')->where('id', $courseId)->update(['page_content' => json_encode(array_merge($current, $content))] + $columns);
    }

    // ------------------------------------------------------------ simpanan admin di jendela konversi

    public function test_simpanan_admin_di_jendela_konversi_selamat_dan_catatan_tetap_tercatat(): void
    {
        $course = $this->course();
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(
            fn () => $this->adminSaves($course->id, ['subtitle' => 'Subjudul baru admin', 'flyer_alt' => 'Alt dari admin'], ['headline' => 'Judul dari admin'])
        ));

        [$code, $output] = $this->flyers();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('salinan baru 1', $output);
        $fresh = $course->fresh();
        $this->assertSame('Subjudul baru admin', $fresh->page_content['subtitle'], 'simpanan admin di jendela tidak boleh hilang');
        $this->assertSame('Alt dari admin', $fresh->page_content['flyer_alt']);
        $this->assertSame('Judul dari admin', $fresh->headline);
        $record = $fresh->page_content['flyer_thumb'];
        $this->assertSame('thumbnails/professional-trainer.jpg', $record['source']);
        $this->assertNotNull($record['web']);
        Storage::disk('public')->assertExists(substr($record['web']['path'], 8));
        $this->assertCount(1, $this->copies($course));
    }

    public function test_perintah_hanya_mengubah_kunci_flyer_thumb(): void
    {
        $course = $this->course('kursus-a', ['page_content' => ['subtitle' => 'Lama', 'faq' => [['q' => 'A', 'a' => 'B']]]]);
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(
            fn () => $this->adminSaves($course->id, ['subtitle' => 'Baru', 'faq' => [['q' => 'C', 'a' => 'D']], 'tambahan' => 'x'])
        ));

        $this->flyers();

        $content = $course->fresh()->page_content;
        $this->assertSame('Baru', $content['subtitle']);
        // Kolom json: MySQL 8 mengurutkan kunci objek (a sebelum q), MariaDB tidak. Urutan kunci tidak bermakna; nilai dan tipe tetap ketat.
        $this->assertSameJsonColumn([['q' => 'C', 'a' => 'D']], $content['faq']);
        $this->assertSame('x', $content['tambahan']);
        $this->assertSame(['faq', 'flyer_thumb', 'subtitle', 'tambahan'], collect(array_keys($content))->sort()->values()->all());
    }

    // ------------------------------------------------------------ hasil konversi basi tidak dicatat

    public function test_thumbnail_diganti_di_jendela_konversi_tidak_mencatat_hasil_basi_dan_tidak_meninggalkan_berkas_yatim(): void
    {
        $course = $this->course();
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(function () use ($course) {
            Storage::disk('public')->put('thumbnails/baru.jpg', $this->jpegBytes(1200, 1200, 90, 600));
            DB::table('courses')->where('id', $course->id)->update(['thumbnail' => 'thumbnails/baru.jpg']);
        }));

        [$code, $output] = $this->flyers();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('salinan baru 0', $output);
        $this->assertStringContainsString('dilewati 1', $output);
        $this->assertStringContainsString('gagal 0', $output);
        $this->assertStringContainsString('dilewati (', $output);
        $this->assertNull($course->fresh()->page_content, 'hasil konversi thumbnail lama tidak boleh dicatat untuk thumbnail baru');
        $this->assertSame([], $this->copies($course), 'salinan yatim yang baru ditulis dihapus');
        Storage::disk('public')->assertExists('thumbnails/professional-trainer.jpg');
        Storage::disk('public')->assertExists('thumbnails/baru.jpg');

        // Jalan berikutnya (tanpa jendela) membuat salinan untuk thumbnail yang baru.
        $this->app->instance(FlyerOptimizer::class, new FlyerOptimizer);
        [, $again] = $this->flyers();
        $this->assertStringContainsString('salinan baru 1', $again);
        $this->assertSame('thumbnails/baru.jpg', $course->fresh()->page_content['flyer_thumb']['source']);
        $this->assertCount(1, $this->copies($course));
    }

    public function test_berkas_thumbnail_ditimpa_di_jendela_konversi_tidak_dicatat_dengan_tanda_tangan_lama(): void
    {
        $course = $this->course();
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(function () {
            Storage::disk('public')->put('thumbnails/professional-trainer.jpg', $this->jpegBytes(1000, 1000, 70, 300));
            touch(Storage::disk('public')->path('thumbnails/professional-trainer.jpg'), time() + 120);
        }));

        [, $output] = $this->flyers();

        $this->assertStringContainsString('salinan baru 0', $output);
        $this->assertStringContainsString('dilewati 1', $output);
        $this->assertNull($course->fresh()->page_content);
        $this->assertSame([], $this->copies($course));

        $this->app->instance(FlyerOptimizer::class, new FlyerOptimizer);
        [, $again] = $this->flyers();
        $this->assertStringContainsString('salinan baru 1', $again);
        $this->assertCount(1, $this->copies($course));
    }

    public function test_kursus_dihapus_di_jendela_konversi_tidak_membuat_galat_dan_tidak_meninggalkan_berkas_yatim(): void
    {
        $course = $this->course();
        $other = $this->course('kursus-lain');
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(function () use ($course) {
            DB::table('courses')->where('id', $course->id)->delete();
        }));

        [$code, $output] = $this->flyers();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('dilewati 1', $output);
        $this->assertStringContainsString('gagal 0', $output);
        $this->assertStringContainsString('salinan baru 1', $output, 'kursus berikutnya tetap diproses');
        $this->assertNull(Course::find($course->id));
        $this->assertSame([], $this->copies($course), 'salinan kursus yang sudah hilang tidak ditinggalkan');
        $this->assertCount(1, $this->copies($other));
    }

    public function test_salinan_lama_hanya_dihapus_sesudah_pencatatan_berhasil(): void
    {
        $course = $this->course();
        $this->flyers();
        $oldCopy = $course->fresh()->page_content['flyer_thumb']['web']['path'];

        // Thumbnail diganti, lalu di jendela konversi diganti lagi: hasil konversi pertama basi.
        Storage::disk('public')->put('thumbnails/kedua.jpg', $this->jpegBytes(1200, 1200, 90, 600));
        Storage::disk('public')->put('thumbnails/ketiga.jpg', $this->jpegBytes(1100, 1100, 90, 500));
        $course->update(['thumbnail' => 'thumbnails/kedua.jpg']);
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(
            fn () => DB::table('courses')->where('id', $course->id)->update(['thumbnail' => 'thumbnails/ketiga.jpg'])
        ));

        $this->flyers();

        $record = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame('thumbnails/professional-trainer.jpg', $record['source'], 'catatan lama tidak diganti oleh hasil basi');
        Storage::disk('public')->assertExists(substr($oldCopy, 8));
        $this->assertCount(1, $this->copies($course), 'hanya salinan lama; salinan basi yang baru ditulis dihapus');

        // Jalan yang bersih: salinan baru dicatat, salinan lama dihapus.
        $this->app->instance(FlyerOptimizer::class, new FlyerOptimizer);
        $this->flyers();
        $record = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame('thumbnails/ketiga.jpg', $record['source']);
        Storage::disk('public')->assertMissing(substr($oldCopy, 8));
        $this->assertCount(1, $this->copies($course));
    }

    public function test_dry_run_tidak_mencatat_dan_tidak_menulis_walau_ada_perubahan_di_jendela(): void
    {
        $course = $this->course();
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(
            fn () => $this->adminSaves($course->id, ['subtitle' => 'Admin'])
        ));

        [, $output] = $this->flyers(['--dry-run' => true]);

        $this->assertStringContainsString('akan dibuat 1', $output);
        $this->assertSame(['subtitle' => 'Admin'], $course->fresh()->page_content);
        $this->assertSame([], $this->copies($course));
    }
}
