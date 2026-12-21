<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseProgramContent;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20-2): formulir "Flyer program" yang BASI tidak boleh menimpa teks alt flyer yang diubah admin lain. `flyer_alt` hanya
 * ditulis bila admin mengubahnya di formulir INI (dibandingkan dengan alt dasar yang dimuat formulir) atau sedang mengunggah flyer
 * baru; alt tetap wajib (kosong = judul kursus) dan tetap dipindai aturan klaim.
 */
class CourseProgramFlyerStaleFormTest extends TestCase
{
    use BuildsLmsFixtures;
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

    /** @return list<string> */
    private function flyerFiles(Course $course): array
    {
        $files = Storage::disk('public')->allFiles('program/'.$course->id.'/flyer');
        sort($files);

        return $files;
    }

    private function content(Course $course): array
    {
        return (array) $course->fresh()->page_content;
    }

    /** Kursus dengan flyer unggahan (alt "Alt X") dan dua formulir yang sama-sama dimuat saat alt itu berlaku. */
    private function courseWithTwoOpenForms(): array
    {
        $course = $this->course();
        $this->form($course)->set('uploads.flyer', $this->jpg())->set('flyer_alt', 'Alt X')->call('save')->assertHasNoErrors();
        $this->assertSame('Alt X', $this->content($course)['flyer_alt']);

        return [$course, $this->form($course->fresh()), $this->form($course->fresh())];
    }

    public function test_formulir_basi_tidak_menimpa_alt_yang_diubah_admin_lain(): void
    {
        [$course, $a, $b] = $this->courseWithTwoOpenForms();

        $b->set('flyer_alt', 'Alt Y')->call('save')->assertHasNoErrors();
        $this->assertSame('Alt Y', $this->content($course)['flyer_alt']);

        // Formulir A dimuat saat alt "Alt X"; A hanya mengubah kolom lain.
        $a->set('headline', 'Judul dari A')->call('save')->assertHasNoErrors();

        $this->assertSame('Alt Y', $this->content($course)['flyer_alt'], 'alt dari admin B tidak boleh kembali ke "Alt X"');
        $this->assertSame('Judul dari A', $course->fresh()->headline, 'isian A sendiri tetap tersimpan');
        $a->assertSet('flyer_alt', 'Alt Y')->assertSet('flyerAltBase', 'Alt Y');
        $this->assertCount(2, $this->flyerFiles($course));
    }

    public function test_alt_yang_diubah_di_formulir_sendiri_tetap_tertulis_walau_formulir_basi(): void
    {
        [$course, $a, $b] = $this->courseWithTwoOpenForms();
        $b->set('flyer_alt', 'Alt Y')->call('save')->assertHasNoErrors();

        $a->set('flyer_alt', '  Alt Z dari A  ')->call('save')->assertHasNoErrors();

        $this->assertSame('Alt Z dari A', $this->content($course)['flyer_alt']);
        $a->assertSet('flyer_alt', 'Alt Z dari A')->assertSet('flyerAltBase', 'Alt Z dari A');
    }

    public function test_alt_dikosongkan_di_formulir_sendiri_kembali_ke_judul_kursus(): void
    {
        [$course, $a, $b] = $this->courseWithTwoOpenForms();
        $b->set('flyer_alt', 'Alt Y')->call('save')->assertHasNoErrors();

        $a->set('flyer_alt', '   ')->call('save')->assertHasNoErrors();

        $this->assertSame('Kelas Uji E20', $this->content($course)['flyer_alt'], 'alt tetap wajib: kosong = judul kursus');
    }

    public function test_alt_dasar_dimuat_ulang_sesudah_simpan_sehingga_perubahan_berikutnya_tidak_ditimpa(): void
    {
        [$course, $a, $b] = $this->courseWithTwoOpenForms();

        $a->set('flyer_alt', 'Alt Z')->call('save')->assertHasNoErrors();
        $b->set('flyer_alt', 'Alt W')->call('save')->assertHasNoErrors(); // B juga basi: ia mengubah alt di formulirnya sendiri
        $this->assertSame('Alt W', $this->content($course)['flyer_alt']);

        // A menyimpan lagi tanpa menyentuh alt: dasar A kini "Alt Z" (hasil simpan A), jadi "Alt W" dari B tidak ditimpa.
        $a->set('headline', 'Judul kedua')->call('save')->assertHasNoErrors();

        $this->assertSame('Alt W', $this->content($course)['flyer_alt']);
    }

    public function test_formulir_basi_tidak_menimpa_alt_flyer_pengganti_dari_admin_lain(): void
    {
        [$course, $a, $b] = $this->courseWithTwoOpenForms();
        $b->set('uploads.flyer', $this->jpg('pengganti.jpg', 640, 640, 60))->set('flyer_alt', 'Alt flyer pengganti')->call('save')->assertHasNoErrors();
        $replacement = $this->content($course);
        $files = $this->flyerFiles($course);

        $a->set('headline', 'Judul dari A')->call('save')->assertHasNoErrors();

        $after = $this->content($course);
        $this->assertSame($replacement['flyer'], $after['flyer']);
        $this->assertSame('Alt flyer pengganti', $after['flyer_alt']);
        $this->assertSame($files, $this->flyerFiles($course), 'berkas flyer pengganti utuh');
    }

    public function test_unggah_flyer_baru_menulis_alt_dari_formulir_ini(): void
    {
        [$course, $a, $b] = $this->courseWithTwoOpenForms();
        $b->set('flyer_alt', 'Alt Y')->call('save')->assertHasNoErrors();

        // Mengunggah flyer baru selalu menulis alt dari formulir ini (alt dasar "Alt X" ikut tertulis).
        $a->set('uploads.flyer', $this->jpg('baru.jpg', 700, 700, 60))->call('save')->assertHasNoErrors();

        $this->assertSame('Alt X', $this->content($course)['flyer_alt']);
        $this->assertCount(2, $this->flyerFiles($course));
    }

    public function test_alt_yang_diubah_di_formulir_basi_tetap_dipindai_aturan_klaim(): void
    {
        [$course, $a, $b] = $this->courseWithTwoOpenForms();
        $b->set('flyer_alt', 'Alt Y')->call('save')->assertHasNoErrors();

        $a->set('flyer_alt', 'Dapat bonus eksklusif')->call('save')->assertHasErrors('flyer_alt');

        $this->assertSame('Alt Y', $this->content($course)['flyer_alt']);
    }

    public function test_flyer_tanpa_alt_tersimpan_tetap_mendapat_alt_bawaan_judul_saat_formulir_disimpan(): void
    {
        $course = $this->course();
        $component = $this->form($course)->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();
        // Data lama: flyer ada tetapi kunci alt tidak ada.
        $content = $this->content($course);
        unset($content['flyer_alt']);
        $course->fresh()->forceFill(['page_content' => $content])->save();

        $component->set('headline', 'Judul')->call('save')->assertHasNoErrors();

        $this->assertSame('Kelas Uji E20', $this->content($course)['flyer_alt']);
    }

    public function test_alt_dasar_tidak_bisa_diubah_dari_klien(): void
    {
        $course = $this->course();
        $component = $this->form($course);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('flyerAltBase', 'Alt palsu');
    }
}
