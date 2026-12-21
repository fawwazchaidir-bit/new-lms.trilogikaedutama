<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseProgramContent;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\FlyerOptimizer;
use App\Support\ProgramFlyerCopies;
use App\Support\ProgramPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20-1, temuan KD-1 dan RV2-HOOK-2): selama kursus punya flyer unggahan admin, salinan WebP thumbnail tidak dibuat (tidak ada
 * yang memakainya), jadi thumbnail yang diganti pada masa itu tidak mendapat salinan. "Hapus flyer" dan "Kembali ke isi bawaan" di
 * Isi halaman program mengembalikan halaman ke thumbnail; keduanya harus langsung membuat salinannya, supaya halaman tidak jatuh ke
 * berkas asli (sekitar 1 MB). Hook hanya berjalan saat flyer baru saja hilang (bukan pada tiap simpan isi halaman), tidak pernah
 * membuat simpanan gagal, dan tidak membuat apa pun untuk kursus draf.
 */
class CourseProgramFlyerRefreshOnSaveTest extends TestCase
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
        $course = $this->makeCourse(null, array_merge([
            'title' => 'Kelas Uji E20', 'slug' => 'kelas-uji-e20', 'price' => 250000, 'description' => 'Deskripsi singkat.',
            'status' => 'published', 'thumbnail' => 'thumbnails/t1.jpg',
        ], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'v1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        Storage::disk('public')->put('thumbnails/t1.jpg', $this->jpegBytes(1600, 2000, 92, 800));

        return $course->fresh();
    }

    private function form(Course $course): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs($this->makeUser('admin'))->test(CourseProgramContent::class, ['course' => $course]);
    }

    /** @return list<string> berkas salinan thumbnail di folder flyer kursus */
    private function thumbCopies(Course $course): array
    {
        $files = array_values(array_filter(
            Storage::disk('public')->allFiles('program/'.$course->id.'/flyer'),
            fn (string $file) => str_contains($file, '/thumb-'),
        ));
        sort($files);

        return $files;
    }

    /** @return list<string> semua berkas di folder flyer kursus */
    private function flyerFiles(Course $course): array
    {
        $files = Storage::disk('public')->allFiles('program/'.$course->id.'/flyer');
        sort($files);

        return $files;
    }

    /**
     * Keadaan tujuan: thumbnail T1 sudah punya salinan; admin mengunggah flyer; thumbnail lalu diganti ke T2 sementara flyer ada
     * (hook di CourseEdit tidak berbuat apa-apa untuk kursus dengan flyer unggahan), jadi catatan T1 basi dan T2 tanpa salinan.
     * Mengembalikan formulir yang masih terbuka dan salinan T1 yang tertinggal.
     *
     * @return array{0: \Livewire\Features\SupportTesting\Testable, 1: string}
     */
    private function courseWithFlyerAndSwappedThumbnail(Course $course): array
    {
        ProgramFlyerCopies::refresh($course);
        $t1Copy = substr($course->fresh()->page_content['flyer_thumb']['web']['path'], strlen('storage/'));
        Storage::disk('public')->assertExists($t1Copy);

        $form = $this->form($course->fresh())
            ->set('uploads.flyer', UploadedFile::fake()->createWithContent('flyer.jpg', $this->jpegBytes(1200, 1500, 80, 250)))
            ->call('save')->assertHasNoErrors();
        $this->assertSame('upload', (new ProgramPage($course->fresh()))->flyer()['source']);

        // Thumbnail diganti ke T2 selama flyer ada: catatan T1 basi, T2 belum punya salinan, dan salinan T1 tertinggal di disk.
        Storage::disk('public')->put('thumbnails/t2.jpg', $this->jpegBytes(1500, 1900, 90, 700));
        $course->forceFill(['thumbnail' => 'thumbnails/t2.jpg'])->save();
        ProgramFlyerCopies::refresh($course->fresh());

        $this->assertSame('thumbnails/t1.jpg', $course->fresh()->page_content['flyer_thumb']['source'], 'prasyarat: catatan masih milik T1');
        Storage::disk('public')->assertExists($t1Copy);

        return [$form, $t1Copy];
    }

    private function assertPageUsesCopyOfSecondThumbnail(Course $course, string $t1Copy): void
    {
        $flyer = (new ProgramPage($course->fresh()))->flyer();

        $this->assertSame('thumbnail', $flyer['source']);
        $this->assertTrue($flyer['optimized'], 'halaman memakai salinan, bukan berkas asli sekitar 1 MB');
        $this->assertNotSame(asset('storage/thumbnails/t2.jpg'), $flyer['url']);
        $this->assertSame(asset('storage/thumbnails/t2.jpg'), $flyer['full_url'], 'tautan klik tetap berkas asli T2');

        $record = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame('thumbnails/t2.jpg', $record['source']);

        $copies = $this->thumbCopies($course);
        $this->assertCount(1, $copies, 'hanya salinan T2: salinan T1 yang tertinggal ikut dihapus');
        $this->assertSame('storage/'.$copies[0], $record['web']['path']);
        Storage::disk('public')->assertMissing($t1Copy);
        Storage::disk('public')->assertExists('thumbnails/t1.jpg'); // berkas thumbnail asli tidak pernah disentuh
        Storage::disk('public')->assertExists('thumbnails/t2.jpg');
    }

    // ------------------------------------------------------------ Hapus flyer

    public function test_hapus_flyer_membuat_salinan_untuk_thumbnail_yang_berganti_selama_flyer_ada(): void
    {
        $course = $this->course();
        [$form, $t1Copy] = $this->courseWithFlyerAndSwappedThumbnail($course);

        $form->call('removeImage', 'flyer')->call('save')->assertHasNoErrors();

        $this->assertPageUsesCopyOfSecondThumbnail($course, $t1Copy);
        $content = $course->fresh()->page_content;
        foreach (['flyer', 'flyer_alt', 'flyer_width', 'flyer_height', 'flyer_web'] as $key) {
            $this->assertArrayNotHasKey($key, $content, $key);
        }
        $this->assertCount(1, $this->flyerFiles($course), 'tidak ada berkas unggahan yang tertinggal');
    }

    public function test_kembali_ke_isi_bawaan_membuat_salinan_untuk_thumbnail_yang_berganti_selama_flyer_ada(): void
    {
        $course = $this->course();
        [$form, $t1Copy] = $this->courseWithFlyerAndSwappedThumbnail($course);

        $form->call('resetToDefaults');

        $this->assertPageUsesCopyOfSecondThumbnail($course, $t1Copy);
        $this->assertCount(1, $this->flyerFiles($course));
        $this->assertSame(['flyer_thumb'], array_keys($course->fresh()->page_content), 'hanya catatan sistem yang tersisa');
    }

    public function test_hapus_flyer_pada_kursus_draf_tidak_membuat_salinan(): void
    {
        $course = $this->course(['status' => 'draft']);
        $form = $this->form($course)
            ->set('uploads.flyer', UploadedFile::fake()->createWithContent('flyer.jpg', $this->jpegBytes(1200, 1500, 80, 250)))
            ->call('save')->assertHasNoErrors();

        $form->call('removeImage', 'flyer')->call('save')->assertHasNoErrors();

        $this->assertSame([], $this->flyerFiles($course));
        $this->assertArrayNotHasKey('flyer_thumb', (array) $course->fresh()->page_content);
    }

    // ------------------------------------------------------------ hanya saat flyer baru saja hilang

    private function countingOptimizer(): FlyerOptimizer
    {
        $optimizer = new class extends FlyerOptimizer
        {
            public int $made = 0;

            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                $this->made++;

                return parent::make($source, $directory, $name, $write);
            }
        };
        $this->app->instance(FlyerOptimizer::class, $optimizer);

        return $optimizer;
    }

    public function test_menyimpan_isi_halaman_tanpa_flyer_yang_hilang_tidak_mengonversi_apa_pun(): void
    {
        $course = $this->course();
        $optimizer = $this->countingOptimizer();

        // Kursus terbit dengan thumbnail tetapi belum punya catatan: simpan teks biasa, lalu simpan ulang.
        $form = $this->form($course)->set('headline', 'Judul baru')->call('save')->assertHasNoErrors();
        $form->set('headline', 'Judul lain')->call('save')->assertHasNoErrors();

        $this->assertSame(0, $optimizer->made);
        $this->assertSame([], $this->flyerFiles($course));
    }

    public function test_menyimpan_saat_flyer_tetap_ada_tidak_mengonversi_thumbnail(): void
    {
        $course = $this->course();
        $form = $this->form($course)
            ->set('uploads.flyer', UploadedFile::fake()->createWithContent('flyer.jpg', $this->jpegBytes(1200, 1500, 80, 250)))
            ->call('save')->assertHasNoErrors();
        $optimizer = $this->countingOptimizer();

        $form->set('headline', 'Judul baru')->call('save')->assertHasNoErrors();

        $this->assertSame(0, $optimizer->made);
        $this->assertSame([], $this->thumbCopies($course));
        $this->assertSame('upload', (new ProgramPage($course->fresh()))->flyer()['source']);
    }

    public function test_hapus_flyer_dengan_catatan_yang_masih_berlaku_tidak_mengonversi_ulang(): void
    {
        $course = $this->course();
        ProgramFlyerCopies::refresh($course); // catatan T1 berlaku
        $form = $this->form($course->fresh())
            ->set('uploads.flyer', UploadedFile::fake()->createWithContent('flyer.jpg', $this->jpegBytes(1200, 1500, 80, 250)))
            ->call('save')->assertHasNoErrors();
        $copy = $this->thumbCopies($course);
        $optimizer = $this->countingOptimizer();

        $form->call('removeImage', 'flyer')->call('save')->assertHasNoErrors();

        $this->assertSame(0, $optimizer->made, 'catatan berlaku: hanya tanda tangan berkas yang diperiksa');
        $this->assertSame($copy, $this->thumbCopies($course));
        $this->assertTrue((new ProgramPage($course->fresh()))->flyer()['optimized']);
    }

    // ------------------------------------------------------------ tidak pernah menggagalkan simpanan

    private function throwingOptimizer(): void
    {
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                throw new \RuntimeException('galat_konversi_rahasia');
            }
        });
    }

    private function assertWarnedSafely(Course $course): void
    {
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => ($context['kursus'] ?? null) === $course->id
            && ($context['galat'] ?? null) === 'RuntimeException' && ! str_contains(json_encode($context), 'galat_konversi_rahasia'))->once();
    }

    public function test_galat_saat_membuat_salinan_tidak_menggagalkan_hapus_flyer(): void
    {
        $course = $this->course();
        [$form] = $this->courseWithFlyerAndSwappedThumbnail($course);
        Log::spy();
        $this->throwingOptimizer();

        $form->call('removeImage', 'flyer')->call('save')->assertHasNoErrors();

        $content = $course->fresh()->page_content;
        $this->assertArrayNotHasKey('flyer', $content, 'flyer tetap terhapus');
        $this->assertSame('thumbnails/t1.jpg', $content['flyer_thumb']['source'], 'catatan lama tidak rusak');
        $this->assertSame('thumbnail', (new ProgramPage($course->fresh()))->flyer()['source']);
        $this->assertWarnedSafely($course);
    }

    public function test_galat_saat_membuat_salinan_tidak_menggagalkan_kembali_ke_isi_bawaan(): void
    {
        $course = $this->course();
        [$form] = $this->courseWithFlyerAndSwappedThumbnail($course);
        $form->set('headline', 'Judul admin')->call('save')->assertHasNoErrors();
        Log::spy();
        $this->throwingOptimizer();

        $form->call('resetToDefaults')->assertHasNoErrors();

        $content = $course->fresh()->page_content;
        $this->assertSame(['flyer_thumb'], array_keys($content), 'isian admin dan flyer terhapus, catatan sistem utuh');
        $this->assertSame('thumbnails/t1.jpg', $content['flyer_thumb']['source']);
        $this->assertWarnedSafely($course);
    }
}
