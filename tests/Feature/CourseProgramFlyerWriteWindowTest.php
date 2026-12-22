<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseProgramContent;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\FlyerOptimizer;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Concerns\ComparesJsonColumns;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20-3, sisi admin): simpanan formulir "Flyer program" menulis SELURUH page_content dari bacaan awal, padahal unggah +
 * konversi WebP memakan waktu. Catatan salinan thumbnail (`flyer_thumb`, milik sistem) yang ditulis perintah/hook di jendela
 * baca-tulis itu harus tetap ada: tulis akhir memakai transaksi + baca-ulang terkunci dan membawa HANYA kunci `flyer_thumb` dari
 * baris segar (isian admin lain tetap perilaku lama).
 *
 * Jendela baca-tulis dibuka dengan seam nyata: FlyerOptimizer pengganti yang MENULIS ke database di dalam make() (tepat di antara
 * pembacaan awal dan penulisan akhir CourseProgramContent::save). Untuk resetToDefaults dipakai event `retrieved` model Course.
 */
class CourseProgramFlyerWriteWindowTest extends TestCase
{
    use BuildsLmsFixtures;
    use ComparesJsonColumns;
    use MakesTestImages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['program_pages.admin_whatsapp' => '', 'tracking.meta.pixel_id' => null]);
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Uji E20', 'slug' => 'kelas-uji-e20', 'price' => 250000, 'description' => 'Deskripsi singkat.'], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'v1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    private function form(Course $course): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs($this->makeUser('admin'))->test(CourseProgramContent::class, ['course' => $course]);
    }

    private function jpg(string $name = 'flyer.jpg', int $width = 600, int $height = 600, int $shapes = 50): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->jpegBytes($width, $height, 80, $shapes));
    }

    private function content(Course $course): array
    {
        return (array) $course->fresh()->page_content;
    }

    /** Tulis (atau hapus, bila null) catatan `flyer_thumb` LANGSUNG ke database, seperti perintah/hook di proses lain. */
    private function writeThumbRecord(int $courseId, ?array $record): void
    {
        $row = DB::table('courses')->where('id', $courseId)->first();
        $content = json_decode((string) $row->page_content, true) ?: [];

        if ($record === null) {
            unset($content['flyer_thumb']);
        } else {
            $content['flyer_thumb'] = $record;
        }

        DB::table('courses')->where('id', $courseId)->update(['page_content' => $content === [] ? null : json_encode($content)]);
    }

    private function thumbRecord(string $tag): array
    {
        return ['source' => 'thumbnails/'.$tag.'.jpg', 'signature' => '100-'.$tag, 'width' => 1080, 'height' => 1350, 'web' => null];
    }

    /** FlyerOptimizer yang menjalankan $inWindow tepat sebelum konversi: itu jendela antara baca awal dan tulis akhir simpanan admin. */
    private function optimizerWithWindow(\Closure $inWindow): FlyerOptimizer
    {
        return new class($inWindow) extends FlyerOptimizer
        {
            public function __construct(private \Closure $inWindow) {}

            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                ($this->inWindow)();

                return parent::make($source, $directory, $name, $write);
            }
        };
    }

    // ============================================================ E20-3 (admin): catatan flyer_thumb di jendela baca-tulis

    public function test_catatan_salinan_thumbnail_yang_ditulis_di_jendela_simpan_tidak_hilang(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/kursus.jpg']);
        Storage::disk('public')->put('thumbnails/kursus.jpg', $this->jpegBytes(1080, 1350, 80, 100));
        $record = $this->thumbRecord('baru');
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(fn () => $this->writeThumbRecord($course->id, $record)));

        $this->form($course)->set('uploads.flyer', $this->jpg())->set('subtitle', 'Subjudul admin')->call('save')->assertHasNoErrors();

        $content = $this->content($course);
        // Kolom json: MySQL 8 mengurutkan kunci objek, MariaDB tidak. Urutan kunci tidak bermakna; nilai dan tipe tetap ketat.
        $this->assertSameJsonColumn($record, $content['flyer_thumb'], 'catatan yang ditulis perintah di tengah simpanan harus bertahan');
        $this->assertSame('Subjudul admin', $content['subtitle'], 'isian admin tetap tersimpan');
        $this->assertStringStartsWith('storage/program/'.$course->id.'/flyer/', $content['flyer']);
        $this->assertArrayHasKey('flyer_web', $content);
    }

    public function test_catatan_yang_diganti_di_jendela_simpan_memakai_yang_terbaru(): void
    {
        $old = $this->thumbRecord('lama');
        $course = $this->course(['thumbnail' => 'thumbnails/kursus.jpg', 'page_content' => ['flyer_thumb' => $old, 'subtitle' => 'Subjudul awal']]);
        Storage::disk('public')->put('thumbnails/kursus.jpg', $this->jpegBytes(1080, 1350, 80, 100));
        $new = $this->thumbRecord('baru');
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(fn () => $this->writeThumbRecord($course->id, $new)));

        $this->form($course)->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();

        $content = $this->content($course);
        // Kolom json: MySQL 8 mengurutkan kunci objek, MariaDB tidak. Urutan kunci tidak bermakna; nilai dan tipe tetap ketat.
        $this->assertSameJsonColumn($new, $content['flyer_thumb'], 'bukan catatan lama dari bacaan awal formulir');
        $this->assertSame('Subjudul awal', $content['subtitle']);
    }

    public function test_catatan_yang_dihapus_di_jendela_simpan_tidak_dihidupkan_lagi(): void
    {
        $old = $this->thumbRecord('lama');
        $course = $this->course(['thumbnail' => 'thumbnails/kursus.jpg', 'page_content' => ['flyer_thumb' => $old]]);
        Storage::disk('public')->put('thumbnails/kursus.jpg', $this->jpegBytes(1080, 1350, 80, 100));
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(fn () => $this->writeThumbRecord($course->id, null)));

        $this->form($course)->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();

        $this->assertArrayNotHasKey('flyer_thumb', $this->content($course), 'baris segar yang menentukan: kunci milik sistem tidak dihidupkan dari bacaan basi');
        $this->assertArrayHasKey('flyer', $this->content($course));
    }

    public function test_simpan_tanpa_jendela_tetap_menjaga_catatan_yang_sudah_ada(): void
    {
        $record = $this->thumbRecord('ada');
        $course = $this->course(['thumbnail' => 'thumbnails/kursus.jpg', 'page_content' => ['flyer_thumb' => $record]]);

        $this->form($course)->set('subtitle', 'Subjudul')->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();

        $content = $this->content($course);
        // Kolom json: MySQL 8 mengurutkan kunci objek, MariaDB tidak. Urutan kunci tidak bermakna; nilai dan tipe tetap ketat.
        $this->assertSameJsonColumn($record, $content['flyer_thumb']);
        $this->assertSame('Subjudul', $content['subtitle']);
    }

    public function test_admin_tidak_bisa_mengisi_flyer_thumb_lewat_formulir(): void
    {
        $course = $this->course();
        $component = $this->form($course);

        // Kunci milik sistem: tidak ada properti formulir yang memetakannya, jadi tidak bisa diisi dari klien.
        $this->assertFalse(property_exists($component->instance(), 'flyer_thumb'));
        $component->set('headline', 'Judul')->call('save')->assertHasNoErrors();

        $this->assertArrayNotHasKey('flyer_thumb', $this->content($course));
    }

    public function test_kembali_ke_isi_bawaan_menjaga_catatan_yang_ditulis_di_jendela_baca_tulis(): void
    {
        $old = $this->thumbRecord('lama');
        $new = $this->thumbRecord('baru');
        $course = $this->course(['page_content' => ['flyer_thumb' => $old, 'subtitle' => 'Subjudul admin']]);
        $component = $this->form($course);

        // Jendela: tepat sesudah resetToDefaults membaca kursus (pembacaan pertama sejak diaktifkan), sebelum menulis.
        $armed = true;
        Course::retrieved(function (Course $retrieved) use (&$armed, $course, $new) {
            if ($armed && $retrieved->id === $course->id) {
                $armed = false;
                $this->writeThumbRecord($course->id, $new);
            }
        });

        $component->call('resetToDefaults');

        $this->assertFalse($armed, 'seam harus terpicu di dalam resetToDefaults');
        // Kolom json: MySQL 8 mengurutkan kunci objek, MariaDB tidak. Urutan kunci tidak bermakna; nilai dan tipe tetap ketat.
        $this->assertSameJsonColumn(['flyer_thumb' => $new], $this->content($course), 'isian admin dihapus, catatan sistem terbaru dijaga');
    }

    public function test_kursus_dihapus_di_jendela_simpan_menghasilkan_404_bukan_penulisan_diam_diam(): void
    {
        $course = $this->course();
        $this->app->instance(FlyerOptimizer::class, $this->optimizerWithWindow(fn () => DB::table('courses')->where('id', $course->id)->delete()));

        $this->expectException(ModelNotFoundException::class);

        $this->form($course)->set('uploads.flyer', $this->jpg())->call('save');
    }
}
