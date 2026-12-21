<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseProgramContent;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\FlyerOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20): isian "Flyer program" di admin, bagian yang tidak terjangkau tes properti/aksi: kabel template (input file, input
 * alt, tombol Hapus, pratinjau), formulir basi (dua tab atau dua admin), urutan simpan-baru-dulu-baru-hapus-lama, dan kolom alt
 * yang dikunci selama kursus memakai thumbnail.
 */
class CourseProgramFlyerAdminWiringTest extends TestCase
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

    /** Apakah kolom alt flyer di HTML formulir bertanda `disabled` (bukan sekadar kelas `disabled:*`)? */
    private function altDisabled(string $html): bool
    {
        $this->assertSame(1, preg_match('/<input[^>]*id="pc-flyer-alt"[^>]*>/', $html, $match), 'input alt flyer ada di formulir');

        return preg_match('/\sdisabled(="[^"]*")?\s*\/?>$/', $match[0]) === 1;
    }

    // ------------------------------------------------------------ kabel template

    public function test_formulir_memuat_input_file_input_alt_dan_tombol_hapus_yang_terhubung_ke_flyer(): void
    {
        $course = $this->course();
        $component = $this->form($course)
            ->assertSeeHtml('wire:model="uploads.flyer"')
            ->assertSeeHtml('wire:model="flyer_alt"')
            ->assertDontSee('Hapus flyer');

        $component->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();

        // Tombol hapus memanggil slot FLYER (bukan slot gambar lain) dan pratinjau memuat berkas flyer yang tersimpan.
        $stored = $course->fresh()->page_content['flyer'];
        $component->assertSeeHtml("wire:click=\"removeImage('flyer')\"")
            ->assertSee('Hapus flyer')
            ->assertSeeHtml('src="'.asset($stored).'"');
    }

    // ------------------------------------------------------------ kolom alt dikunci tanpa flyer unggahan

    public function test_alt_dikunci_selama_memakai_thumbnail_dan_aktif_sesudah_ada_flyer_unggahan(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/a.jpg']);
        Storage::disk('public')->put('thumbnails/a.jpg', $this->jpegBytes(300, 400, 80, 50));
        $component = $this->form($course);

        $html = $component->html();
        $this->assertTrue($this->altDisabled($html), 'kolom alt tidak bisa diisi: tidak akan dipakai');
        $this->assertStringContainsString('Aktif setelah ada flyer unggahan', $html);

        // Berkas baru dipilih: kolom aktif sebelum Simpan.
        $component->set('uploads.flyer', $this->jpg());
        $this->assertFalse($this->altDisabled($component->html()));
        $this->assertStringNotContainsString('Aktif setelah ada flyer unggahan', $component->html());

        $component->set('flyer_alt', 'Flyer baru')->call('save')->assertHasNoErrors();
        $this->assertFalse($this->altDisabled($component->html()), 'aktif juga sesudah flyer tersimpan');
        $this->assertSame('Flyer baru', $course->fresh()->page_content['flyer_alt']);

        // Sesudah dihapus, kembali dikunci.
        $component->call('removeImage', 'flyer')->call('save');
        $this->assertTrue($this->altDisabled($component->html()));
    }

    // ------------------------------------------------------------ formulir basi

    public function test_formulir_basi_tidak_menulis_alt_tanpa_flyer(): void
    {
        $course = $this->course();
        $component = $this->form($course)->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();
        // Admin lain menghapus flyer sementara formulir ini masih terbuka.
        $course->fresh()->forceFill(['page_content' => null])->save();

        $component->set('flyer_alt', 'Alt baru')->call('save');

        $this->assertArrayNotHasKey('flyer_alt', (array) $course->fresh()->page_content);
    }

    public function test_formulir_basi_tidak_menghapus_flyer_yang_diunggah_admin_lain(): void
    {
        $course = $this->course();
        $a = $this->form($course); // dua tab/admin: keduanya dimuat saat belum ada flyer
        $b = $this->form($course);

        $a->set('uploads.flyer', $this->jpg())->set('flyer_alt', 'Flyer dari tab A')->call('save')->assertHasNoErrors();
        $files = $this->flyerFiles($course);
        $this->assertCount(2, $files);
        $path = $course->fresh()->page_content['flyer'];

        // Tab B (basi: flyer '' saat dimuat) menyimpan isian lain.
        $b->set('headline', 'Judul baru')->call('save')->assertHasNoErrors();

        $this->assertSame($files, $this->flyerFiles($course), 'berkas flyer (asli dan salinan) utuh');
        $content = $course->fresh()->page_content;
        $this->assertSame($path, $content['flyer']);
        $this->assertSame('Flyer dari tab A', $content['flyer_alt'], 'alt dari tab A tidak ditimpa judul kursus');
        $this->assertArrayHasKey('flyer_web', $content);
        $this->assertSame('Judul baru', $course->fresh()->headline, 'isian tab B tetap tersimpan');
    }

    public function test_hapus_flyer_di_formulir_sendiri_tetap_menghapus_berkas(): void
    {
        $course = $this->course();
        $component = $this->form($course)->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();
        $this->assertCount(2, $this->flyerFiles($course));

        $component->call('removeImage', 'flyer')->call('save')->assertHasNoErrors();

        $this->assertSame([], $this->flyerFiles($course));
        $this->assertArrayNotHasKey('flyer', (array) $course->fresh()->page_content);
    }

    public function test_tanda_hapus_dan_jalur_flyer_tidak_bisa_diubah_dari_klien(): void
    {
        $course = $this->course();
        $component = $this->form($course);

        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

        $component->set('flyerRemoved', true);
    }

    // ------------------------------------------------------------ simpan yang baru dulu, baru hapus yang lama

    public function test_gagal_menyimpan_unggahan_baru_tidak_menghilangkan_flyer_lama(): void
    {
        $course = $this->course();
        $component = $this->form($course)->set('uploads.flyer', $this->jpg('lama.jpg'))->call('save')->assertHasNoErrors();
        $old = $this->flyerFiles($course);
        $oldContent = $course->fresh()->page_content;
        $this->assertCount(2, $old);

        // Simulasi: langkah sesudah penyimpanan berkas baru gagal (mis. disk penuh saat membuat salinan).
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                throw new \RuntimeException('disk penuh');
            }
        });

        try {
            $component->set('uploads.flyer', $this->jpg('baru.jpg', 640, 640, 60))->call('save');
        } catch (\Throwable) {
            // yang diperiksa: keadaan sesudahnya
        }

        foreach ($old as $file) {
            Storage::disk('public')->assertExists($file);
        }
        $this->assertSame($oldContent['flyer'], $course->fresh()->page_content['flyer'], 'catatan tetap menunjuk flyer lama');
    }
}
