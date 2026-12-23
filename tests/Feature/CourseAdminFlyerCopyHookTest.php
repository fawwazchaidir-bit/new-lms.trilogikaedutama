<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\CourseManager;
use App\Models\Category;
use App\Models\Course;
use App\Support\FlyerOptimizer;
use App\Support\ProgramPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Concerns\ComparesJsonColumns;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20-1, saran 3): thumbnail yang disimpan lewat admin (Courses: simpan dan ubah status; Edit kursus) otomatis mendapat
 * salinan WebP, supaya halaman program tidak jatuh ke berkas asli (±1 MB) sampai `program:flyers` dijalankan. Menyimpan kursus tidak
 * boleh gagal atau berubah perilakunya karena salinan.
 */
class CourseAdminFlyerCopyHookTest extends TestCase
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

    private function course(array $attributes = []): Course
    {
        return $this->makeCourse(null, array_merge(['title' => 'Kelas Uji Hook', 'slug' => 'kelas-uji-hook', 'price' => 250000, 'description' => 'Deskripsi singkat kelas.'], $attributes))->fresh();
    }

    private function upload(string $name = 'thumb.jpg', int $width = 1600, int $height = 2000, int $shapes = 800): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->jpegBytes($width, $height, 92, $shapes));
    }

    private function edit(Course $course, $user = null): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs($user ?? $this->makeUser('admin'))->test(CourseEdit::class, ['course' => $course]);
    }

    /** @return list<string> */
    private function copies(Course $course): array
    {
        return Storage::disk('public')->allFiles('program/'.$course->id.'/flyer');
    }

    private function flyer(Course $course): ?array
    {
        return (new ProgramPage($course->fresh()))->flyer();
    }

    private function countingOptimizer(): FlyerOptimizer
    {
        return new class extends FlyerOptimizer
        {
            public int $made = 0;

            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                $this->made++;

                return parent::make($source, $directory, $name, $write);
            }
        };
    }

    // ------------------------------------------------------------ Edit kursus

    public function test_thumbnail_diunggah_lewat_edit_kursus_pada_kursus_terbit_langsung_mendapat_salinan_webp(): void
    {
        $course = $this->course();

        $this->edit($course)->set('thumbnail', $this->upload())->call('update')->assertHasNoErrors();

        $fresh = $course->fresh();
        $record = $fresh->page_content['flyer_thumb'];
        $this->assertSame($fresh->thumbnail, $record['source']);
        $this->assertNotNull($record['web']);
        $this->assertCount(1, $this->copies($course));
        Storage::disk('public')->assertExists(substr($record['web']['path'], 8));
        $flyer = $this->flyer($course);
        $this->assertTrue($flyer['optimized'], 'halaman memakai salinan, bukan berkas asli');
        $this->assertSame(asset($record['web']['path']), $flyer['url']);
        $this->assertSame(asset('storage/'.$fresh->thumbnail), $flyer['full_url'], 'tautan klik tetap berkas asli');
    }

    public function test_thumbnail_diganti_menghapus_salinan_lama_dan_membuat_yang_baru_tanpa_menyentuh_berkas_lain(): void
    {
        $course = $this->course();
        $other = $this->makeCourse(null, ['title' => 'Kursus Lain', 'slug' => 'kursus-lain', 'thumbnail' => 'thumbnails/lain.jpg']);
        Storage::disk('public')->put('thumbnails/lain.jpg', $this->jpegBytes(900, 900, 80, 100));
        Storage::disk('public')->put('program/'.$other->id.'/flyer/thumb-milik-lain.webp', 'bukan-gambar');
        Storage::disk('public')->put('program/'.$course->id.'/foto-persona.png', $this->pngBytes(80, 80));
        $this->edit($course)->set('thumbnail', $this->upload('a.jpg'))->call('update');
        $old = $course->fresh()->page_content['flyer_thumb']['web']['path'];

        $this->edit($course->fresh())->set('thumbnail', $this->upload('b.jpg', 1400, 1400, 700))->call('update')->assertHasNoErrors();

        $record = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame($course->fresh()->thumbnail, $record['source']);
        $this->assertNotSame($old, $record['web']['path']);
        Storage::disk('public')->assertMissing(substr($old, 8));
        Storage::disk('public')->assertExists(substr($record['web']['path'], 8));
        $this->assertCount(1, $this->copies($course));
        Storage::disk('public')->assertExists('thumbnails/lain.jpg');
        Storage::disk('public')->assertExists('program/'.$other->id.'/flyer/thumb-milik-lain.webp');
        Storage::disk('public')->assertExists('program/'.$course->id.'/foto-persona.png');
    }

    public function test_kursus_draf_tidak_mendapat_salinan_sampai_terbit_lalu_toggle_status_membuatnya(): void
    {
        $course = $this->course(['status' => 'draft']);
        $admin = $this->makeUser('admin');

        $this->edit($course, $admin)->set('thumbnail', $this->upload())->call('update')->assertHasNoErrors();

        $this->assertNull($course->fresh()->page_content, 'draf: tidak ada salinan');
        $this->assertSame([], $this->copies($course));

        Livewire::actingAs($admin)->test(CourseManager::class)->call('toggleStatus', $course->id);

        $this->assertSame('published', $course->fresh()->status);
        $this->assertCount(1, $this->copies($course), 'terbit lewat toggleStatus: salinan dibuat');
        $this->assertTrue($this->flyer($course)['optimized']);

        // Kembali ke draf tidak melakukan apa pun pada salinan.
        Livewire::actingAs($admin)->test(CourseManager::class)->call('toggleStatus', $course->id);
        $this->assertSame('draft', $course->fresh()->status);
        $this->assertCount(1, $this->copies($course));
    }

    public function test_kursus_draf_yang_diterbitkan_lewat_edit_kursus_mendapat_salinan(): void
    {
        $course = $this->course(['status' => 'draft', 'thumbnail' => 'thumbnails/draf.jpg']);
        Storage::disk('public')->put('thumbnails/draf.jpg', $this->jpegBytes(1600, 2000, 92, 800));

        $this->edit($course)->set('status', 'published')->call('update')->assertHasNoErrors();

        $this->assertSame('published', $course->fresh()->status);
        $this->assertCount(1, $this->copies($course));
        $this->assertTrue($this->flyer($course)['optimized']);
    }

    public function test_menyimpan_tanpa_perubahan_thumbnail_tidak_mengonversi_ulang(): void
    {
        $course = $this->course();
        $optimizer = $this->countingOptimizer();
        $this->app->instance(FlyerOptimizer::class, $optimizer);
        $this->edit($course)->set('thumbnail', $this->upload())->call('update')->assertHasNoErrors();
        $this->assertSame(1, $optimizer->made);
        $copy = $this->copies($course);

        $this->edit($course->fresh())->set('description', 'Deskripsi baru yang cukup panjang.')->call('update')->assertHasNoErrors();
        $this->edit($course->fresh())->set('description', 'Deskripsi ketiga yang cukup panjang.')->call('update')->assertHasNoErrors();

        $this->assertSame(1, $optimizer->made, 'catatan masih berlaku: tidak ada konversi lagi (hanya cek tanda tangan berkas)');
        $this->assertSame($copy, $this->copies($course));
    }

    public function test_isian_halaman_program_lain_tidak_berubah_oleh_hook(): void
    {
        $course = $this->course(['page_content' => ['subtitle' => 'Subjudul admin', 'faq' => [['q' => 'A', 'a' => 'B']]]]);

        $this->edit($course)->set('thumbnail', $this->upload())->call('update')->assertHasNoErrors();

        $content = $course->fresh()->page_content;
        $this->assertSame('Subjudul admin', $content['subtitle']);
        // Kolom json: MySQL 8 mengurutkan kunci objek (a sebelum q), MariaDB tidak. Urutan kunci tidak bermakna; nilai dan tipe tetap ketat.
        $this->assertSameJsonColumn([['q' => 'A', 'a' => 'B']], $content['faq']);
        $this->assertArrayHasKey('flyer_thumb', $content);
    }

    public function test_kursus_dengan_flyer_unggahan_admin_tidak_mendapat_salinan_thumbnail(): void
    {
        $course = $this->course();
        Storage::disk('public')->put('program/'.$course->id.'/flyer/unggahan.png', $this->pngBytes(300, 300));
        $course->forceFill(['page_content' => ['flyer' => 'storage/program/'.$course->id.'/flyer/unggahan.png']])->save();
        $optimizer = $this->countingOptimizer();
        $this->app->instance(FlyerOptimizer::class, $optimizer);

        $this->edit($course->fresh())->set('thumbnail', $this->upload())->call('update')->assertHasNoErrors();

        $this->assertSame(0, $optimizer->made);
        $this->assertSame(['storage/program/'.$course->id.'/flyer/unggahan.png'], [$course->fresh()->page_content['flyer']]);
        $this->assertArrayNotHasKey('flyer_thumb', $course->fresh()->page_content);
        $this->assertSame('upload', $this->flyer($course)['source']);
    }

    // ------------------------------------------------------------ Courses (CourseManager)

    public function test_kursus_baru_terbit_dengan_thumbnail_dibuat_lewat_course_manager_mendapat_salinan(): void
    {
        $admin = $this->makeUser('admin');
        $category = Category::factory()->create();

        Livewire::actingAs($admin)->test(CourseManager::class)
            ->call('create')
            ->set('title', 'Kursus Baru Terbit')
            ->set('category_id', $category->id)
            ->set('instructor_id', $admin->id)
            ->set('description', 'Deskripsi kursus baru yang cukup panjang.')
            ->set('price', 150000)
            ->set('status', 'published')
            ->set('thumbnail', $this->upload())
            ->call('store')
            ->assertHasNoErrors();

        $course = Course::where('title', 'Kursus Baru Terbit')->firstOrFail();
        $this->assertSame('published', $course->status);
        $this->assertNotNull($course->page_content['flyer_thumb']['web']);
        $this->assertCount(1, $this->copies($course));
        $this->assertTrue($this->flyer($course)['optimized']);
    }

    public function test_kursus_baru_berstatus_draf_tidak_mendapat_salinan(): void
    {
        $admin = $this->makeUser('admin');
        $category = Category::factory()->create();

        Livewire::actingAs($admin)->test(CourseManager::class)
            ->call('create')
            ->set('title', 'Kursus Baru Draf')
            ->set('category_id', $category->id)
            ->set('instructor_id', $admin->id)
            ->set('description', 'Deskripsi kursus baru yang cukup panjang.')
            ->set('price', 150000)
            ->set('status', 'draft')
            ->set('thumbnail', $this->upload())
            ->call('store')
            ->assertHasNoErrors();

        $course = Course::where('title', 'Kursus Baru Draf')->firstOrFail();
        $this->assertNull($course->page_content);
        $this->assertSame([], $this->copies($course));
    }

    public function test_thumbnail_diganti_lewat_course_manager_memperbarui_salinan(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course();

        $component = Livewire::actingAs($admin)->test(CourseManager::class);
        $component->call('edit', $course->id)->set('thumbnail', $this->upload('a.jpg'))->call('store')->assertHasNoErrors();
        $old = $course->fresh()->page_content['flyer_thumb']['web']['path'];

        $component->call('edit', $course->id)->set('thumbnail', $this->upload('b.jpg', 1300, 1300, 600))->call('store')->assertHasNoErrors();

        $record = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame($course->fresh()->thumbnail, $record['source']);
        Storage::disk('public')->assertMissing(substr($old, 8));
        Storage::disk('public')->assertExists(substr($record['web']['path'], 8));
        $this->assertCount(1, $this->copies($course));
    }

    // ------------------------------------------------------------ instruktur dan hak akses

    public function test_instruktur_menyimpan_kursusnya_sendiri_menjalankan_hook_dan_kursus_orang_lain_tetap_403(): void
    {
        $instructor = $this->makeUser('instructor');
        $own = $this->makeCourse($instructor, ['title' => 'Kursus Saya', 'slug' => 'kursus-saya', 'status' => 'published', 'price' => 100000]);
        $foreign = $this->makeCourse(null, ['title' => 'Kursus Orang', 'slug' => 'kursus-orang', 'status' => 'published', 'price' => 100000]);

        $this->edit($own, $instructor)->set('thumbnail', $this->upload())->call('update')->assertHasNoErrors();
        $this->assertCount(1, $this->copies($own), 'instruktur menyimpan kursusnya: salinan dibuat');

        $manager = Livewire::actingAs($instructor)->test(CourseManager::class);
        $manager->call('edit', $own->id)->set('thumbnail', $this->upload('b.jpg', 1200, 1200, 500))->call('store')->assertHasNoErrors();
        $this->assertCount(1, $this->copies($own));

        $manager->call('edit', $foreign->id)->assertForbidden();
        $this->assertSame([], $this->copies($foreign));
        $this->assertNull($foreign->fresh()->page_content);
    }

    public function test_instruktur_tidak_bisa_menerbitkan_lewat_toggle_status_dan_tidak_ada_salinan_dibuat(): void
    {
        $instructor = $this->makeUser('instructor');
        $draft = $this->makeCourse($instructor, ['status' => 'draft', 'thumbnail' => 'thumbnails/draf.jpg']);
        Storage::disk('public')->put('thumbnails/draf.jpg', $this->jpegBytes(1600, 2000, 92, 800));

        Livewire::actingAs($instructor)->test(CourseManager::class)->call('toggleStatus', $draft->id)->assertForbidden();

        $this->assertSame('draft', $draft->fresh()->status);
        $this->assertSame([], $this->copies($draft));
    }

    // ------------------------------------------------------------ galat tidak membatalkan simpanan

    public function test_gd_tanpa_webp_tidak_membuat_salinan_dan_kursus_tetap_tersimpan(): void
    {
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function webpAvailable(): bool
            {
                return false;
            }
        });
        $course = $this->course();

        $this->edit($course)->set('thumbnail', $this->upload())->set('description', 'Deskripsi tersimpan walau tanpa WebP.')->call('update')->assertHasNoErrors();

        $this->assertSame('Deskripsi tersimpan walau tanpa WebP.', $course->fresh()->description);
        $this->assertNotNull($course->fresh()->thumbnail);
        $this->assertNull($course->fresh()->page_content);
        $this->assertSame([], $this->copies($course));
        $this->assertFalse($this->flyer($course)['optimized'], 'halaman memakai berkas asli');
    }

    public function test_konversi_gagal_karena_berkas_rusak_tidak_membatalkan_simpanan(): void
    {
        Log::spy();
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            protected function decode(string $bytes): mixed
            {
                return false; // kepala berkas sah tetapi isinya tidak terbaca
            }
        });
        $course = $this->course();

        $this->edit($course)->set('thumbnail', $this->upload())->set('description', 'Deskripsi tersimpan walau berkas rusak.')->call('update')->assertHasNoErrors();

        $this->assertSame('Deskripsi tersimpan walau berkas rusak.', $course->fresh()->description);
        $this->assertNull($course->fresh()->page_content, 'konversi yang gagal tidak dicatat');
        $this->assertSame([], $this->copies($course));
        $this->assertFalse($this->flyer($course)['optimized']);
    }

    public function test_galat_tak_terduga_di_hook_ditelan_dan_dilog_tanpa_rincian_di_semua_pintu_simpan(): void
    {
        Log::spy();
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function webpAvailable(): bool
            {
                throw new \RuntimeException('disk penuh di /rahasia/jalur');
            }
        });
        $admin = $this->makeUser('admin');
        $course = $this->course();
        $draft = $this->course(['title' => 'Kelas Draf', 'slug' => 'kelas-draf', 'status' => 'draft', 'thumbnail' => 'thumbnails/draf.jpg']);

        $this->edit($course, $admin)->set('thumbnail', $this->upload())->set('description', 'Deskripsi lewat edit tetap tersimpan.')->call('update')->assertHasNoErrors();
        $manager = Livewire::actingAs($admin)->test(CourseManager::class);
        $manager->call('edit', $course->id)->set('description', 'Deskripsi lewat manager tetap tersimpan.')->call('store')->assertHasNoErrors();
        $manager->call('toggleStatus', $draft->id);

        $this->assertSame('Deskripsi lewat manager tetap tersimpan.', $course->fresh()->description);
        $this->assertSame('published', $draft->fresh()->status, 'toggleStatus tetap berhasil');
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'galat tak terduga')
            && array_keys($context) === ['kursus', 'galat'] && $context['galat'] === 'RuntimeException'
            && ! str_contains(json_encode($context), 'disk penuh') && ! str_contains($message, 'disk penuh'))->times(3);
    }

    // ------------------------------------------------------------ yang tidak boleh berubah

    public function test_daftar_kursus_dan_thumbnail_kursus_tidak_berubah_oleh_salinan(): void
    {
        $course = $this->course();
        $this->edit($course)->set('thumbnail', $this->upload())->call('update')->assertHasNoErrors();
        $fresh = $course->fresh();
        $this->assertNotNull($fresh->page_content['flyer_thumb']['web']);

        $this->assertStringStartsWith('thumbnails/', $fresh->thumbnail, 'kolom thumbnail tetap berkas asli');
        $this->get(route('courses.index'))->assertOk()
            ->assertSee('storage/'.$fresh->thumbnail, false)
            ->assertDontSee('program/'.$course->id.'/flyer', false);
    }
}
