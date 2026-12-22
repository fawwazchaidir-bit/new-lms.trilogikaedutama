<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseProgramContent;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\FlyerOptimizer;
use App\Support\ProgramPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Concerns\ComparesJsonColumns;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20): isian "Flyer program" di Admin > Courses > Edit (CourseProgramContent). Unggah, ganti, hapus (kembali ke
 * thumbnail), teks alternatif wajib (bawaan judul, dipindai aturan klaim), ukuran asli dicatat, salinan WebP dibuat saat
 * simpan, berkas lama dihapus. Konversi gagal tidak menggagalkan simpan.
 */
class CourseProgramFlyerAdminTest extends TestCase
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

    private function jpg(string $name = 'flyer.jpg', int $width = 1200, int $height = 1500): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->jpegBytes($width, $height, 80, 250));
    }

    /** @return list<string> berkas di folder flyer kursus (jalur relatif disk publik) */
    private function flyerFiles(Course $course): array
    {
        $files = Storage::disk('public')->allFiles('program/'.$course->id.'/flyer');
        sort($files);

        return $files;
    }

    private function flyer(Course $course): ?array
    {
        return (new ProgramPage($course->fresh()))->flyer();
    }

    // ------------------------------------------------------------ unggah

    public function test_unggah_menyimpan_flyer_ukuran_asli_alt_bawaan_judul_dan_salinan_webp(): void
    {
        $course = $this->course();

        $this->form($course)->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();

        $content = $course->fresh()->page_content;
        $this->assertStringStartsWith('storage/program/'.$course->id.'/flyer/', $content['flyer']);
        $this->assertSame([1200, 1500], [$content['flyer_width'], $content['flyer_height']]);
        $this->assertSame('Kelas Uji E20', $content['flyer_alt'], 'teks alternatif wajib: bawaan judul kursus');
        $this->assertSame([800, 1000], [$content['flyer_web']['width'], $content['flyer_web']['height']]);
        $this->assertStringEndsWith('.webp', $content['flyer_web']['path']);
        $this->assertStringStartsWith('storage/program/'.$course->id.'/flyer/', $content['flyer_web']['path']);

        $this->assertCount(2, $this->flyerFiles($course));
        Storage::disk('public')->assertExists(substr($content['flyer'], 8));
        Storage::disk('public')->assertExists(substr($content['flyer_web']['path'], 8));
        $this->assertSame(IMAGETYPE_WEBP, getimagesizefromstring(Storage::disk('public')->get(substr($content['flyer_web']['path'], 8)))[2]);

        // Halaman memakai salinan; klik membuka berkas asli.
        $flyer = $this->flyer($course);
        $this->assertSame(asset($content['flyer_web']['path']), $flyer['url']);
        $this->assertSame(asset($content['flyer']), $flyer['full_url']);
        $this->assertSame([800, 1000], [$flyer['width'], $flyer['height']]);
        $this->assertSame('upload', $flyer['source']);
    }

    public function test_alt_dari_admin_disimpan_dan_alt_kosong_kembali_ke_judul(): void
    {
        $course = $this->course();
        $component = $this->form($course)->set('uploads.flyer', $this->jpg())->set('flyer_alt', '  Flyer kelas dengan jadwal  ')->call('save')->assertHasNoErrors();
        $this->assertSame('Flyer kelas dengan jadwal', $course->fresh()->page_content['flyer_alt']);
        $this->assertSame('Flyer kelas dengan jadwal', $this->flyer($course)['alt']);

        $component->set('flyer_alt', '')->call('save')->assertHasNoErrors();

        $this->assertSame('Kelas Uji E20', $course->fresh()->page_content['flyer_alt']);
        $component->assertSet('flyer_alt', 'Kelas Uji E20');
    }

    public function test_menyimpan_isian_lain_tidak_mengubah_flyer_dan_isian_lain_tidak_hilang_saat_unggah(): void
    {
        $course = $this->course(['page_content' => ['subtitle' => 'Subjudul admin']]);
        $component = $this->form($course);

        $component->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();
        $stored = $course->fresh()->page_content;
        $this->assertSame('Subjudul admin', $stored['subtitle']);

        $component->set('price_note', 'Catatan baru')->call('save')->assertHasNoErrors();

        $after = $course->fresh()->page_content;
        $this->assertSame($stored['flyer'], $after['flyer']);
        $this->assertSame($stored['flyer_web'], $after['flyer_web']);
        $this->assertCount(2, $this->flyerFiles($course));
    }

    // ------------------------------------------------------------ ganti dan hapus

    public function test_ganti_menghapus_berkas_lama_asli_dan_salinan(): void
    {
        $course = $this->course();
        $component = $this->form($course)->set('uploads.flyer', $this->jpg('satu.jpg'))->call('save')->assertHasNoErrors();
        $first = $this->flyerFiles($course);
        $this->assertCount(2, $first);

        $component->set('uploads.flyer', $this->jpg('dua.jpg', 1000, 1000))->call('save')->assertHasNoErrors();

        $second = $this->flyerFiles($course);
        $this->assertCount(2, $second);
        $this->assertSame([], array_intersect($first, $second), 'asli dan salinan lama harus terhapus');
        $content = $course->fresh()->page_content;
        $this->assertSame([1000, 1000], [$content['flyer_width'], $content['flyer_height']]);
        $this->assertSame([800, 800], [$content['flyer_web']['width'], $content['flyer_web']['height']]);
    }

    public function test_hapus_menghapus_berkas_dan_halaman_kembali_ke_thumbnail(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/kursus.jpg']);
        Storage::disk('public')->put('thumbnails/kursus.jpg', $this->jpegBytes(1080, 1350, 80, 100));
        $component = $this->form($course)->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();
        $this->assertSame('upload', $this->flyer($course)['source']);

        $component->call('removeImage', 'flyer')->call('save')->assertHasNoErrors();

        // Berkas unggahan (asli dan salinannya) hilang. Yang tersisa hanya salinan WebP thumbnail yang dibuat saat flyer dihapus (E20-1: halaman
        // tidak jatuh ke berkas asli); tes yang menjaganya: CourseProgramFlyerRefreshOnSaveTest.
        $this->assertSame([], array_values(array_filter($this->flyerFiles($course), fn (string $file) => ! str_contains($file, '/thumb-'))));
        $content = $course->fresh()->page_content;
        foreach (['flyer', 'flyer_alt', 'flyer_width', 'flyer_height', 'flyer_web'] as $key) {
            $this->assertArrayNotHasKey($key, (array) $content, $key);
        }
        $flyer = $this->flyer($course);
        $this->assertSame('thumbnail', $flyer['source']);
        $this->assertSame(asset('storage/thumbnails/kursus.jpg'), $flyer['full_url']);
        $this->assertTrue($flyer['optimized']);
        Storage::disk('public')->assertExists('thumbnails/kursus.jpg'); // thumbnail asli tidak pernah dihapus
        $component->assertSet('flyer', '')->assertSet('flyer_alt', '');
    }

    public function test_batal_pilih_unggahan_sebelum_simpan_tidak_menulis_apa_pun(): void
    {
        $course = $this->course();

        $this->form($course)->set('uploads.flyer', $this->jpg())->call('removeImage', 'flyer')->call('save')->assertHasNoErrors();

        $this->assertSame([], $this->flyerFiles($course));
        $this->assertNull($this->flyer($course));
    }

    public function test_formulir_tidak_bisa_mengubah_jalur_flyer_dari_klien(): void
    {
        $course = $this->course();
        $component = $this->form($course);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('flyer', 'storage/program/'.$course->id.'/flyer/palsu.png');
    }

    // ------------------------------------------------------------ validasi

    public function test_alt_dengan_klaim_terlarang_ditolak_dan_tidak_ada_yang_tersimpan(): void
    {
        $course = $this->course();
        $component = $this->form($course);

        // Kursus ini belum punya pelajaran bonus: klaim "bonus" diblokir (aturan klaim bersyarat, sama dengan alt gambar lain).
        $component->set('uploads.flyer', $this->jpg())->set('flyer_alt', 'Flyer dengan bonus template dokumen')->call('save')->assertHasErrors('flyer_alt');
        $component->set('flyer_alt', 'Flyer kelas: sertifikat 2 halaman')->call('save')->assertHasErrors('flyer_alt');

        $this->assertNull($course->fresh()->page_content);
        $this->assertSame([], $this->flyerFiles($course), 'tidak ada berkas tersimpan bila validasi gagal');
        $component->set('flyer_alt', 'Flyer kelas manajemen proyek')->call('save')->assertHasNoErrors();
        $this->assertSame('Flyer kelas manajemen proyek', $course->fresh()->page_content['flyer_alt']);
    }

    public function test_alt_maksimal_160_karakter(): void
    {
        $course = $this->course();

        $this->form($course)->set('uploads.flyer', $this->jpg())->set('flyer_alt', str_repeat('a', 161))->call('save')->assertHasErrors('flyer_alt');
        $this->assertNull($course->fresh()->page_content);
    }

    public function test_alt_yang_sudah_ada_dipindai_ulang_saat_diubah_tanpa_unggahan_baru(): void
    {
        $course = $this->course();
        $component = $this->form($course)->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();

        $component->set('flyer_alt', 'Dapat bonus eksklusif')->call('save')->assertHasErrors('flyer_alt');

        $this->assertSame('Kelas Uji E20', $course->fresh()->page_content['flyer_alt']);
    }

    public function test_hanya_jpg_png_webp_maks_1mb_dan_harus_gambar_yang_terbaca(): void
    {
        $course = $this->course();
        $component = $this->form($course);

        $component->set('uploads.flyer', UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml'))->call('save')->assertHasErrors('uploads.flyer');
        $component->set('uploads.flyer', UploadedFile::fake()->create('x.pdf', 5, 'application/pdf'))->call('save')->assertHasErrors('uploads.flyer');
        $component->set('uploads.flyer', UploadedFile::fake()->image('besar.png', 600, 400)->size(1500))->call('save')->assertHasErrors('uploads.flyer');
        // Ekstensi jpg tetapi isinya bukan gambar: ukuran tidak terbaca, ditolak sebelum disimpan.
        $component->set('uploads.flyer', UploadedFile::fake()->createWithContent('palsu.jpg', 'ini bukan gambar'))->call('save')->assertHasErrors('uploads.flyer');

        $this->assertNull($course->fresh()->page_content);
        $this->assertSame([], $this->flyerFiles($course));
    }

    public function test_berkas_berkepala_jpeg_tetapi_rusak_ditolak_sebelum_disimpan(): void
    {
        $course = $this->course();
        // Lolos aturan mimes/mimetypes (kepala JPEG) tetapi tidak punya ukuran gambar yang terbaca.
        $broken = UploadedFile::fake()->createWithContent('rusak.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat("\x00", 64));

        $component = $this->form($course)->set('uploads.flyer', $broken)->call('save')->assertHasErrors('uploads.flyer');

        $this->assertStringContainsString('bukan gambar yang sah', $component->errors()->first('uploads.flyer'));
        $this->assertNull($course->fresh()->page_content);
        $this->assertSame([], $this->flyerFiles($course));
    }

    public function test_hanya_admin_yang_bisa_mengunggah_flyer(): void
    {
        $course = $this->course();

        Livewire::actingAs($course->instructor)->test(CourseProgramContent::class, ['course' => $course])->assertForbidden();
        Livewire::test(CourseProgramContent::class, ['course' => $course])->assertForbidden();
    }

    // ------------------------------------------------------------ konversi gagal

    public function test_gd_tanpa_webp_tetap_menyimpan_berkas_asli_dengan_peringatan_dan_tanpa_galat(): void
    {
        Log::spy();
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function webpAvailable(): bool
            {
                return false;
            }
        });
        $course = $this->course();

        $this->form($course)->set('uploads.flyer', $this->jpg())->call('save')->assertHasNoErrors();

        $content = $course->fresh()->page_content;
        $this->assertArrayNotHasKey('flyer_web', $content);
        $this->assertSame([1200, 1500], [$content['flyer_width'], $content['flyer_height']], 'ukuran asli tetap tercatat');
        $this->assertCount(1, $this->flyerFiles($course));
        $flyer = $this->flyer($course);
        $this->assertSame(asset($content['flyer']), $flyer['url']);
        $this->assertFalse($flyer['optimized']);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message) => str_contains($message, 'Flyer program'));
    }

    public function test_ganti_dari_flyer_tanpa_salinan_tidak_meninggalkan_sisa(): void
    {
        $course = $this->course();
        $component = $this->form($course);
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function webpAvailable(): bool
            {
                return false;
            }
        });
        $component->set('uploads.flyer', $this->jpg('satu.jpg'))->call('save');
        $this->assertCount(1, $this->flyerFiles($course));

        $this->app->instance(FlyerOptimizer::class, new FlyerOptimizer);
        $component->set('uploads.flyer', $this->jpg('dua.jpg'))->call('save')->assertHasNoErrors();

        $this->assertCount(2, $this->flyerFiles($course));
        $this->assertArrayHasKey('flyer_web', $course->fresh()->page_content);
    }

    // ------------------------------------------------------------ kembali ke isi bawaan

    public function test_kembali_ke_isi_bawaan_menghapus_flyer_unggahan_tetapi_menjaga_salinan_thumbnail(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/kursus.jpg']);
        Storage::disk('public')->put('thumbnails/kursus.jpg', $this->jpegBytes(1080, 1350, 80, 100));
        $copy = 'program/'.$course->id.'/flyer/thumb-abc.webp';
        Storage::disk('public')->put($copy, $this->webpBytes(800, 1000));
        $record = ['source' => 'thumbnails/kursus.jpg', 'width' => 1080, 'height' => 1350, 'web' => ['path' => 'storage/'.$copy, 'width' => 800, 'height' => 1000]];
        $course->forceFill(['page_content' => ['flyer_thumb' => $record]])->save();

        $component = $this->form($course)->set('uploads.flyer', $this->jpg())->set('headline', 'Judul admin')->call('save')->assertHasNoErrors();
        $this->assertCount(3, $this->flyerFiles($course));

        $component->call('resetToDefaults');

        // Kolom json: MySQL 8 mengurutkan kunci objek, MariaDB tidak. Urutan kunci tidak bermakna; nilai dan tipe tetap ketat.
        $this->assertSameJsonColumn(['flyer_thumb' => $record], $course->fresh()->page_content, 'catatan salinan thumbnail dibuat sistem: tidak ikut terhapus');
        $this->assertSame([$copy], $this->flyerFiles($course), 'hanya unggahan admin (asli + salinan) yang dihapus');
        $this->assertSame(asset('storage/'.$copy), $this->flyer($course)['url']);
    }

    public function test_kembali_ke_isi_bawaan_tanpa_catatan_salinan_mengosongkan_page_content(): void
    {
        $course = $this->course();
        $component = $this->form($course)->set('uploads.flyer', $this->jpg())->call('save');

        $component->call('resetToDefaults');

        $this->assertNull($course->fresh()->page_content);
        $this->assertSame([], $this->flyerFiles($course));
    }

    // ------------------------------------------------------------ tampilan formulir

    public function test_formulir_menunjukkan_flyer_bawaan_dari_thumbnail_atau_keadaan_kosong(): void
    {
        $withThumb = $this->course(['thumbnail' => 'thumbnails/kursus.jpg']);
        Storage::disk('public')->put('thumbnails/kursus.jpg', $this->jpegBytes(300, 400, 80, 50));
        $this->form($withThumb)->assertSee('Flyer program')->assertSee('Memakai thumbnail kursus (bawaan).')->assertSee(asset('storage/thumbnails/kursus.jpg'));

        $none = $this->course(['slug' => 'tanpa-thumbnail']);
        $this->form($none)->assertSee('Flyer program')->assertDontSee('Memakai thumbnail kursus (bawaan).')->assertSee('kartu beli tampil tanpa gambar');
    }
}
