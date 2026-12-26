<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseProgramContent;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\FlyerOptimizer;
use App\Support\HapusKursusAman;
use App\Support\ProgramPage;
use App\Support\ProgramPoster;
use App\Support\ProgramPosterCopies;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Concerns\ComparesJsonColumns;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-15 (instruksi 2.5 butir 1): sampul video pratinjau yang diunggah admin dikecilkan otomatis menjadi salinan WebP lebar maks
 * 1280 px (hero) dan 640 px (kartu ponsel, S20) saat isi program disimpan, dan halaman program menyajikan salinan itu. Berkas asli tetap disimpan. Gagal (GD tanpa WebP,
 * berkas rusak) tidak pernah melempar ke admin: halaman memakai berkas asli. Ganti, hapus, dan reset ke bawaan tidak menyisakan
 * berkas yatim. Pencatatan di `page_content.preview_poster_web` (tanpa migrasi).
 */
class ProgramPosterCopiesTest extends TestCase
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

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();

        parent::tearDown();
    }

    private function course(array $attrs = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Sampul', 'slug' => 'kelas-sampul', 'price' => 250000], $attrs));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video',
            'content' => 'https://youtu.be/AbCdEfGhIjK', 'duration' => 1, 'order' => 1, 'is_preview' => true]);

        return $course->fresh();
    }

    /** Gambar unggahan "berat" (JPG). Bawaan 1920x1080: lebih lebar dari 1280 dan jauh lebih berat dari salinannya. */
    private function upload(int $w = 1920, int $h = 1080, int $quality = 90, int $shapes = 1500): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sampul.jpg', $this->jpegBytes($w, $h, $quality, $shapes));
    }

    /** @return list<string> seluruh berkas program kursus di disk publik, terurut */
    private function files(Course $course): array
    {
        $files = Storage::disk('public')->allFiles('program/'.$course->id);
        sort($files);

        return $files;
    }

    private function form(Course $course): Testable
    {
        return Livewire::actingAs($this->makeUser('admin'))->test(CourseProgramContent::class, ['course' => $course]);
    }

    private function simpan(Course $course, ?UploadedFile $file = null): Testable
    {
        $form = $this->form($course);
        $file !== null && $form->set('uploads.preview_poster', $file);

        return $form->call('save')->assertHasNoErrors();
    }

    /** @return array<string, mixed> */
    private function record(Course $course): array
    {
        return (array) ($course->fresh()->page_content[ProgramPoster::KEY] ?? []);
    }

    private function sizeOf(string $storagePath): int
    {
        return Storage::disk('public')->size(substr($storagePath, 8));
    }

    // ------------------------------------------------------------ unggah: salinan dibuat dan dipakai halaman

    public function test_unggah_membuat_salinan_webp_maks_1280_px_dicatat_dan_asli_tetap_ada(): void
    {
        $course = $this->course();

        $this->simpan($course, $this->upload());

        $fresh = $course->fresh();
        $original = $fresh->page_content['preview_poster'];
        $record = $this->record($course);

        $this->assertStringStartsWith('storage/program/'.$course->id.'/', $original);
        $this->assertSame(substr($original, 8), $record['source']);
        $this->assertSame([1920, 1080], [$record['width'], $record['height']]);
        $this->assertSame([1280, 720], [$record['web']['width'], $record['web']['height']]);
        $this->assertSame('storage/program/'.$course->id.'/poster/'.pathinfo($original, PATHINFO_FILENAME).'-w1280.webp', $record['web']['path']);
        $this->assertSame([640, 360], [$record['web_sm']['width'], $record['web_sm']['height']]);
        $this->assertSame('storage/program/'.$course->id.'/poster/'.pathinfo($original, PATHINFO_FILENAME).'-w640.webp', $record['web_sm']['path']);

        $disk = Storage::disk('public');
        $info = getimagesizefromstring($disk->get(substr($record['web']['path'], 8)));
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);
        $this->assertLessThanOrEqual(1280, $info[0]);
        $this->assertSame([1280, 720], [$info[0], $info[1]]);
        $this->assertLessThan($this->sizeOf($original), $this->sizeOf($record['web']['path']), 'salinan lebih ringan dari asli');
        $this->assertSame(IMAGETYPE_WEBP, getimagesizefromstring($disk->get(substr($record['web_sm']['path'], 8)))[2]);
        $this->assertLessThan($this->sizeOf($record['web']['path']), $this->sizeOf($record['web_sm']['path']), 'salinan ponsel lebih ringan');
        $this->assertTrue($disk->exists(substr($original, 8)), 'berkas asli tetap disimpan');
        $this->assertCount(3, $this->files($course), 'tepat asli + dua salinan');
    }

    public function test_halaman_program_menyajikan_salinan_bukan_berkas_asli(): void
    {
        $course = $this->course();
        $this->simpan($course, $this->upload());
        $original = $course->fresh()->page_content['preview_poster'];
        $copy = $this->record($course)['web']['path'];
        $small = $this->record($course)['web_sm']['path'];

        $preview = (new ProgramPage($course->fresh()))->preview;
        $this->assertSame(asset($copy), $preview['poster']);
        $this->assertSame(asset($small), $preview['poster_small']);

        $html = $this->get('/courses/kelas-sampul')->assertOk()->getContent();

        // Hero (desktop) memakai salinan 1280 px, kartu (ponsel) salinan 640 px: tidak ada yang berkas asli.
        $this->assertSame(1, substr_count($html, 'srcset="'.asset($copy).'"'));
        $this->assertSame(1, substr_count($html, 'srcset="'.asset($small).'"'));
        $this->assertStringNotContainsString(basename($original), $html, 'berkas asli tidak disajikan');
    }

    public function test_sampul_1280x720_biasa_disajikan_di_bawah_100_kb(): void
    {
        // Setara sampul unggahan admin yang membuat LCP L-14 memburuk (JPG ±200 KB, 1280x720).
        $course = $this->course();
        $this->simpan($course, $this->upload(1280, 720, 90, 300));
        $original = $course->fresh()->page_content['preview_poster'];

        $this->assertGreaterThan(150 * 1024, $this->sizeOf($original), 'sumber memang berat');
        $this->assertLessThanOrEqual(100 * 1024, $this->sizeOf($this->record($course)['web']['path']));
    }

    public function test_simpan_tanpa_mengubah_sampul_tidak_mengubah_berkas_maupun_catatan(): void
    {
        $course = $this->course();
        $this->simpan($course, $this->upload());
        $before = [$this->files($course), $this->record($course)];

        $this->simpan($course->fresh());

        $this->assertSame($before[0], $this->files($course));
        $this->assertSameJsonColumn($before[1], $this->record($course));
    }

    public function test_gambar_lebih_kecil_dari_batas_tidak_diperbesar(): void
    {
        $course = $this->course();

        $this->simpan($course, $this->upload(900, 506, 95, 1500));

        $record = $this->record($course);
        $this->assertNotSame([], $record, 'salinan WebP dari JPG q95 lebih ringan');
        $this->assertSame([900, 506], [$record['web']['width'], $record['web']['height']]);
        $this->assertSame([640, 360], [$record['web_sm']['width'], $record['web_sm']['height']]);
    }

    public function test_salinan_yang_tidak_lebih_ringan_tidak_dipakai_dan_halaman_memakai_asli(): void
    {
        $course = $this->course();
        // WebP berkualitas rendah yang sudah kecil: disandi ulang pada kualitas 80 justru lebih besar.
        $kecil = UploadedFile::fake()->createWithContent('sampul.webp', $this->webpBytes(600, 338, 15));

        $this->simpan($course, $kecil);

        $original = $course->fresh()->page_content['preview_poster'];
        $this->assertArrayNotHasKey(ProgramPoster::KEY, $course->fresh()->page_content);
        $this->assertCount(1, $this->files($course));
        $this->assertSame(asset($original), (new ProgramPage($course->fresh()))->preview['poster']);
        $this->assertArrayNotHasKey('poster_small', (new ProgramPage($course->fresh()))->preview);
    }

    // ------------------------------------------------------------ ganti, hapus, reset: tanpa berkas yatim

    public function test_ganti_sampul_menghapus_asli_dan_salinan_lama_tanpa_berkas_yatim(): void
    {
        $course = $this->course();
        $form = $this->simpan($course, $this->upload());
        $lama = [$course->fresh()->page_content['preview_poster'], $this->record($course)['web']['path'], $this->record($course)['web_sm']['path']];
        $this->assertCount(3, $this->files($course));

        $form->set('uploads.preview_poster', $this->upload(1600, 900, 88, 1200))->call('save')->assertHasNoErrors();

        $baru = [$course->fresh()->page_content['preview_poster'], $this->record($course)['web']['path']];
        $this->assertNotSame($lama[0], $baru[0]);
        $this->assertCount(3, $this->files($course), 'tetap tiga berkas: asli baru + dua salinan baru');
        $this->assertFalse(Storage::disk('public')->exists(substr($lama[0], 8)), 'asli lama dihapus');
        $this->assertFalse(Storage::disk('public')->exists(substr($lama[1], 8)), 'salinan 1280 lama dihapus');
        $this->assertFalse(Storage::disk('public')->exists(substr($lama[2], 8)), 'salinan 640 lama dihapus');
        $this->assertSame(substr($baru[0], 8), $this->record($course)['source']);
        $this->assertSame(asset($baru[1]), (new ProgramPage($course->fresh()))->preview['poster']);
    }

    public function test_hapus_sampul_menghapus_asli_dan_salinan_dan_membuang_catatan(): void
    {
        $course = $this->course();
        $form = $this->simpan($course, $this->upload());
        $this->assertCount(3, $this->files($course));

        $form->call('removeImage', 'preview_poster')->call('save')->assertHasNoErrors();

        $this->assertSame([], $this->files($course));
        $this->assertArrayNotHasKey(ProgramPoster::KEY, (array) $course->fresh()->page_content);
        $this->assertSame('', $course->fresh()->page_content['preview_poster'], 'dikosongkan dengan sengaja');
    }

    public function test_reset_ke_bawaan_membersihkan_asli_dan_salinan(): void
    {
        $course = $this->course();
        $this->simpan($course, $this->upload());
        $this->assertCount(3, $this->files($course));

        $this->form($course->fresh())->call('resetToDefaults');

        $this->assertSame([], $this->files($course));
        $this->assertNull($course->fresh()->page_content);
    }

    public function test_hapus_kursus_ikut_membersihkan_folder_salinan(): void
    {
        $course = $this->course();
        $this->simpan($course, $this->upload());
        $this->assertCount(3, $this->files($course));

        $this->assertNull(HapusKursusAman::hapus($course->id));

        $this->assertSame([], Storage::disk('public')->allFiles('program/'.$course->id));
    }

    // ------------------------------------------------------------ gagal tidak melempar

    public function test_gd_tanpa_webp_tidak_melempar_dan_halaman_memakai_berkas_asli(): void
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

        $this->simpan($course, $this->upload());

        $fresh = $course->fresh();
        $this->assertArrayNotHasKey(ProgramPoster::KEY, $fresh->page_content);
        $this->assertCount(1, $this->files($course), 'hanya berkas asli');
        $this->assertSame(asset($fresh->page_content['preview_poster']), (new ProgramPage($fresh))->preview['poster']);
        $this->get('/courses/kelas-sampul')->assertOk();
        Log::shouldHaveReceived('warning')->withArgs(fn (string $pesan) => str_starts_with($pesan, 'Sampul pratinjau:'))->once();
    }

    public function test_konversi_yang_gagal_tidak_menggagalkan_simpan(): void
    {
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            protected function encode(\GdImage $image): string|false
            {
                return false;
            }
        });
        $course = $this->course();

        $this->simpan($course, $this->upload());

        $this->assertArrayNotHasKey(ProgramPoster::KEY, $course->fresh()->page_content);
        $this->assertStringStartsWith('storage/program/'.$course->id.'/', $course->fresh()->page_content['preview_poster']);
        $this->assertCount(1, $this->files($course));
    }

    // ------------------------------------------------------------ yang tidak boleh disentuh

    public function test_sampul_bawaan_config_tidak_pernah_disentuh_dan_tidak_dibuatkan_salinan(): void
    {
        // Aset berkas milik config (public/...), bukan unggahan: berkas yang ada di repo dipakai supaya tes tidak menulis ke public/.
        config(['program_pages.courses.kelas-sampul.preview_poster' => 'favicon.ico']);
        $course = $this->course();

        $hasil = ProgramPosterCopies::sync($course);

        $this->assertSame(ProgramPosterCopies::SKIPPED, $hasil['status']);
        $this->assertNull(ProgramPoster::uploadPath($course));
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(asset('favicon.ico'), (new ProgramPage($course))->preview['poster']);
        $this->assertFileExists(public_path('favicon.ico'));
    }

    public function test_catatan_basi_diabaikan_ketika_sampul_diganti_atau_berkasnya_ditimpa(): void
    {
        $course = $this->course();
        $this->simpan($course, $this->upload());
        $fresh = $course->fresh();
        $original = $fresh->page_content['preview_poster'];
        $copy = $this->record($course)['web']['path'];

        // (a) berkas asli ditimpa di jalur yang sama (mis. lewat File Manager): tanda tangan berubah, salinan lama tidak disajikan.
        Storage::disk('public')->put(substr($original, 8), $this->jpegBytes(1700, 956, 80, 400));
        $this->assertSame(asset($original), (new ProgramPage($fresh->fresh()))->preview['poster']);

        // (b) sampul diganti langsung di basis data ke berkas lain: catatan milik berkas yang berbeda, diabaikan.
        Storage::disk('public')->put('program/'.$course->id.'/lain.jpg', $this->jpegBytes(800, 450, 90, 200));
        $content = $fresh->page_content;
        $content['preview_poster'] = 'storage/program/'.$course->id.'/lain.jpg';
        $fresh->forceFill(['page_content' => $content])->save();
        $this->assertSame(asset('storage/program/'.$course->id.'/lain.jpg'), (new ProgramPage($fresh->fresh()))->preview['poster']);
        $this->assertNotSame(asset($copy), (new ProgramPage($fresh->fresh()))->preview['poster']);
    }

    public function test_berkas_salinan_yang_hilang_membuat_halaman_jatuh_ke_yang_tersedia_lalu_asli(): void
    {
        $course = $this->course();
        $this->simpan($course, $this->upload());
        $original = $course->fresh()->page_content['preview_poster'];
        $record = $this->record($course);

        // Salinan 1280 hilang: hero memakai asli, kartu tetap salinan 640.
        Storage::disk('public')->delete(substr($record['web']['path'], 8));
        $preview = (new ProgramPage($course->fresh()))->preview;
        $this->assertSame(asset($original), $preview['poster']);
        $this->assertSame(asset($record['web_sm']['path']), $preview['poster_small']);

        // Keduanya hilang: halaman memakai asli di mana-mana dan tidak error.
        Storage::disk('public')->delete(substr($record['web_sm']['path'], 8));
        $preview = (new ProgramPage($course->fresh()))->preview;
        $this->assertSame(asset($original), $preview['poster']);
        $this->assertArrayNotHasKey('poster_small', $preview);
        $this->get('/courses/kelas-sampul')->assertOk()->assertSee(basename($original), false);
    }

    public function test_hanya_unggahan_kursus_ini_yang_boleh_dibuatkan_salinan(): void
    {
        $this->assertFalse(ProgramPoster::isUpload('images/program/professional-trainer/poster.webp', 5));
        $this->assertFalse(ProgramPoster::isUpload('storage/program/6/x.jpg', 5), 'unggahan kursus lain');
        $this->assertFalse(ProgramPoster::isUpload('storage/program/5/../6/x.jpg', 5));
        $this->assertFalse(ProgramPoster::isUpload('storage/program/5/flyer/x.jpg', 5), 'flyer bukan sampul');
        $this->assertFalse(ProgramPoster::isUpload('storage/program/5/poster/x-w1280.webp', 5), 'salinan tidak disalin lagi');
        $this->assertTrue(ProgramPoster::isUpload('storage/program/5/x.jpg', 5));

        $hasil = ProgramPosterCopies::make(5, 'storage/program/5/../6/x.jpg');
        $this->assertSame(ProgramPosterCopies::FAILED, $hasil['status']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_penghapusan_salinan_hanya_di_folder_poster_kursus_itu(): void
    {
        $disk = Storage::disk('public');
        $disk->put('program/5/asli.jpg', 'asli');
        $disk->put('program/5/poster/asli-w1280.webp', 'salinan');
        $disk->put('program/5/poster/asli-w640.webp', 'salinan ponsel');
        $disk->put('program/5/flyer/f.webp', 'flyer');
        $disk->put('program/6/poster/lain-w1280.webp', 'kursus lain');

        // Catatan yang dirusak: menunjuk berkas asli, flyer, kursus lain, dan jalur dengan "..".
        foreach (['storage/program/5/asli.jpg', 'storage/program/5/flyer/f.webp', 'storage/program/6/poster/lain-w1280.webp', 'storage/program/5/poster/../asli.jpg'] as $jalur) {
            ProgramPoster::forgetFiles(['web' => ['path' => $jalur], 'web_sm' => ['path' => $jalur]], 5);
        }

        $this->assertTrue($disk->exists('program/5/asli.jpg'));
        $this->assertTrue($disk->exists('program/5/flyer/f.webp'));
        $this->assertTrue($disk->exists('program/6/poster/lain-w1280.webp'));

        ProgramPoster::forgetFiles(['web' => ['path' => 'storage/program/5/poster/asli-w1280.webp'], 'web_sm' => ['path' => 'storage/program/5/poster/asli-w640.webp']], 5);
        $this->assertFalse($disk->exists('program/5/poster/asli-w1280.webp'));
        $this->assertFalse($disk->exists('program/5/poster/asli-w640.webp'));
        ProgramPoster::forgetFiles(null, 5);
        ProgramPoster::forgetFiles('bukan catatan', 5);
    }

    // ------------------------------------------------------------ balapan dengan perintah sekali jalan

    public function test_simpan_membawa_catatan_baru_dari_perintah_yang_ditulis_di_jendela_baca_tulis(): void
    {
        $course = $this->course();
        // Sampul lama (diunggah sebelum L-15): ada berkasnya, belum ada catatan salinan.
        Storage::disk('public')->put('program/'.$course->id.'/lama.jpg', $this->jpegBytes(1920, 1080, 90, 1500));
        $course->forceFill(['page_content' => ['preview_poster' => 'storage/program/'.$course->id.'/lama.jpg']])->save();
        $courseId = $course->id;

        // Seam nyata: konversi flyer berjalan di antara pembacaan awal dan penulisan akhir save(); di jendela itu perintah mencatat
        // salinan sampul untuk sampul yang SAMA.
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public int $courseId = 0;

            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                ProgramPosterCopies::sync(Course::query()->findOrFail($this->courseId));

                return parent::make($source, $directory, $name, $write);
            }
        });
        $this->app->make(FlyerOptimizer::class)->courseId = $courseId;

        $form = $this->form($course->fresh());
        $form->set('uploads.flyer', UploadedFile::fake()->createWithContent('flyer.jpg', $this->jpegBytes(600, 600, 80, 50)));
        $form->call('save')->assertHasNoErrors();

        $record = $this->record($course);
        $this->assertSame('program/'.$courseId.'/lama.jpg', $record['source'], 'catatan perintah tidak terhapus oleh simpanan admin');
        $this->assertSame(1280, $record['web']['width']);
        $this->assertTrue(Storage::disk('public')->exists(substr($record['web']['path'], 8)));
        $this->assertSame(asset($record['web']['path']), (new ProgramPage($course->fresh()))->preview['poster']);
    }

    // ------------------------------------------------------------ celah dari audit mutasi (S05, E05, E07, E09, E10, E30)

    /**
     * S05. Unggahan pengganti yang TIDAK menghasilkan catatan (salinannya tidak lebih ringan dari berkas asli) tetap harus membuang
     * ketiga berkas sampul lama; hanya jalur "ada catatan baru" yang dibahas tes ganti sampul di atas.
     */
    public function test_ganti_sampul_dengan_gambar_yang_salinannya_tidak_lebih_ringan_tetap_menghapus_salinan_lama(): void
    {
        $course = $this->course();
        $form = $this->simpan($course, $this->upload());
        $lama = [$course->fresh()->page_content['preview_poster'], $this->record($course)['web']['path'], $this->record($course)['web_sm']['path']];
        $this->assertCount(3, $this->files($course));

        // WebP kualitas rendah yang sudah kecil: salinannya tidak lebih ringan, jadi TIDAK ada catatan baru.
        $form->set('uploads.preview_poster', UploadedFile::fake()->createWithContent('sampul.webp', $this->webpBytes(600, 338, 15)))->call('save')->assertHasNoErrors();

        $fresh = $course->fresh();
        $this->assertArrayNotHasKey(ProgramPoster::KEY, $fresh->page_content, 'tanpa catatan: salinan baru tidak dibuat');
        foreach ($lama as $jalur) {
            $this->assertFalse(Storage::disk('public')->exists(substr($jalur, 8)), "tidak boleh ada berkas yatim: {$jalur}");
        }
        $this->assertCount(1, $this->files($course), 'hanya berkas asli yang baru');
        $this->assertSame(asset($fresh->page_content['preview_poster']), (new ProgramPage($fresh))->preview['poster']);
    }

    /** S05, varian GD tanpa WebP pada simpanan kedua: salinan lama tetap dibuang, halaman memakai berkas asli yang baru. */
    public function test_ganti_sampul_saat_gd_tanpa_webp_tetap_menghapus_salinan_lama(): void
    {
        $course = $this->course();
        $form = $this->simpan($course, $this->upload());
        $lama = [$this->record($course)['web']['path'], $this->record($course)['web_sm']['path']];

        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function webpAvailable(): bool
            {
                return false;
            }
        });
        $form->set('uploads.preview_poster', $this->upload(1700, 956, 88, 900))->call('save')->assertHasNoErrors();

        $this->assertArrayNotHasKey(ProgramPoster::KEY, $course->fresh()->page_content);
        foreach ($lama as $jalur) {
            $this->assertFalse(Storage::disk('public')->exists(substr($jalur, 8)), "tidak boleh ada berkas yatim: {$jalur}");
        }
        $this->assertCount(1, $this->files($course));
    }

    /**
     * E07. Catatan di basis data bisa rusak atau diubah di luar aplikasi: jalur salinan yang bukan di `program/{id}/poster/` kursus
     * ini (berkas lain kursus ini, atau berkas kursus lain) tidak pernah disajikan, walau berkasnya ada di disk.
     */
    public function test_catatan_dengan_jalur_salinan_di_luar_folder_poster_tidak_pernah_disajikan(): void
    {
        $course = $this->course();
        $this->simpan($course, $this->upload());
        $fresh = $course->fresh();
        $original = $fresh->page_content['preview_poster'];

        Storage::disk('public')->put('program/'.$course->id.'/rahasia-kursus-ini.webp', 'x');
        Storage::disk('public')->put('program/999/poster/milik-lain-w1280.webp', 'x');
        $content = $fresh->page_content;
        $content[ProgramPoster::KEY]['web']['path'] = 'storage/program/'.$course->id.'/rahasia-kursus-ini.webp';
        $content[ProgramPoster::KEY]['web_sm']['path'] = 'storage/program/999/poster/milik-lain-w1280.webp';
        $fresh->forceFill(['page_content' => $content])->save();

        $preview = (new ProgramPage($fresh->fresh()))->preview;
        $this->assertSame(asset($original), $preview['poster'], 'hero jatuh ke berkas asli, bukan jalur dari catatan');
        $this->assertArrayNotHasKey('poster_small', $preview, 'kartu ponsel tidak memakai jalur di luar poster/ kursus ini');
    }

    /**
     * E09. Instruksi 2.5: kualitas WebP sekitar 80. Tes ukuran 100 KB saja masih lulus pada kualitas 95, jadi bandingkan dengan dua
     * rujukan yang dikodekan GD yang sama (kualitas 80 dan 95) pada gambar berdetail: salinan harus lebih dekat ke yang pertama.
     */
    public function test_kualitas_webp_salinan_sampul_sekitar_80(): void
    {
        $this->assertSame(80, FlyerOptimizer::QUALITY, 'instruksi 2.5: kualitas sekitar 80');

        $course = $this->course();
        $bytes = $this->jpegBytes(1920, 1080, 92, 1500);
        $this->simpan($course, UploadedFile::fake()->createWithContent('sampul.jpg', $bytes));

        $ref = imagescale(imagecreatefromstring($bytes), 1280, 720);
        $ukuran = function (int $kualitas) use ($ref): int {
            ob_start();
            imagewebp($ref, null, $kualitas);

            return strlen((string) ob_get_clean());
        };
        $q80 = $ukuran(80);
        $q95 = $ukuran(95);
        $this->assertGreaterThan($q80, $q95, 'prasyarat: rujukan kualitas 95 lebih berat dari 80');

        $this->assertLessThan(($q80 + $q95) / 2, $this->sizeOf($this->record($course)['web']['path']), 'salinan lebih dekat ke kualitas 80 daripada 95');
    }

    /**
     * E10. Nama berkas salinan deterministik dari nama berkas asli; bila unggahan pengganti kebetulan bernama sama, salinan baru jatuh
     * di jalur salinan lama. Penghapusan salinan lama tidak boleh ikut menghapus berkas yang baru dipakai catatan baru. (Lewat antarmuka
     * nama asli selalu acak, jadi tabrakan dipaksa dengan nama acak tetap.)
     */
    public function test_salinan_baru_yang_jalurnya_sama_dengan_yang_lama_tidak_ikut_dihapus(): void
    {
        Str::createRandomStringsUsing(fn (int $length = 16) => str_repeat('a', $length));
        $course = $this->course();
        $form = $this->simpan($course, $this->upload());
        $lama = $this->record($course);

        $form->set('uploads.preview_poster', $this->upload(1700, 956, 88, 900))->call('save')->assertHasNoErrors();

        $baru = $this->record($course);
        $this->assertSame($lama['web']['path'], $baru['web']['path'], 'prasyarat: jalur salinan sama');
        $this->assertTrue(Storage::disk('public')->exists(substr($baru['web']['path'], 8)), 'salinan yang baru dipakai tidak boleh terhapus');
        $this->assertTrue(Storage::disk('public')->exists(substr($baru['web_sm']['path'], 8)));
        $this->assertCount(3, $this->files($course), 'asli + dua salinan');
        $this->assertSame(asset($baru['web']['path']), (new ProgramPage($course->fresh()))->preview['poster']);
    }

    /**
     * E05. Pencatatan salinan sampul oleh perintah dan sinkronisasi membaca ulang baris kursus dengan SELECT ... FOR UPDATE di dalam
     * transaksi, sebelum menulis (simpanan admin yang bersamaan tidak tertimpa). Tes satu proses tidak melihat kunci itu, jadi rekam
     * urutan SQL yang sebenarnya (pola ProgramFlyerRowLockTest).
     */
    public function test_pencatatan_salinan_sampul_mengunci_baris_kursus_sebelum_menulis(): void
    {
        $course = $this->course();
        $this->simpan($course, $this->upload());
        $content = $course->fresh()->page_content;
        unset($content[ProgramPoster::KEY]);
        $course->fresh()->forceFill(['page_content' => $content])->save();

        $trace = [];
        Event::listen(TransactionBeginning::class, function () use (&$trace) {
            $trace[] = 'BEGIN';
        });
        Event::listen(TransactionCommitted::class, function () use (&$trace) {
            $trace[] = 'COMMIT';
        });
        DB::listen(function (QueryExecuted $query) use (&$trace) {
            $trace[] = strtolower($query->sql);
        });

        $hasil = ProgramPosterCopies::sync($course->fresh());

        $this->assertSame(ProgramPosterCopies::CREATED, $hasil['status']);
        $begin = array_search('BEGIN', $trace, true);
        $this->assertNotFalse($begin, 'ada transaksi');
        $lock = $write = $commit = null;
        foreach ($trace as $i => $line) {
            if ($i <= $begin) {
                continue;
            }
            if ($lock === null && str_contains($line, 'from `courses`') && str_contains($line, 'for update')) {
                $lock = $i;
            } elseif ($lock !== null && $write === null && str_starts_with($line, 'update `courses`')) {
                $write = $i;
            } elseif ($write !== null && $commit === null && $line === 'COMMIT') {
                $commit = $i;
            }
        }
        $this->assertNotNull($lock, 'baris kursus dibaca dengan SELECT ... FOR UPDATE di dalam transaksi, sebelum ditulis');
        $this->assertNotNull($write, 'UPDATE courses datang sesudah kunci, di transaksi yang sama');
        $this->assertNotNull($commit, 'COMMIT datang sesudah UPDATE (kunci dipegang sampai penulisan selesai)');
    }

    /**
     * E30. Hasil konversi basi dibuang bila BERKAS ASLI ditimpa di jalur yang sama selama konversi (mis. lewat File Manager) walau
     * jalur sampul di basis data tidak berubah: yang menentukan hanya tanda tangan berkas (ukuran dan waktu ubah). Tes basi yang lain
     * hanya mengganti jalur sampul.
     */
    public function test_berkas_sampul_yang_ditimpa_di_jalur_sama_selama_konversi_tidak_dicatat_dan_salinannya_dibuang(): void
    {
        $course = $this->course();
        Storage::disk('public')->put('program/'.$course->id.'/asli.jpg', $this->jpegBytes(1920, 1080, 90, 1500));
        $course->forceFill(['page_content' => ['preview_poster' => 'storage/program/'.$course->id.'/asli.jpg']])->save();

        $optimizer = new class extends FlyerOptimizer
        {
            public string $timpa = '';

            public string $jalur = '';

            public function makeScaled(string $source, string $directory, string $name, int $maxWidth, bool $write = true, string $label = 'Flyer program'): array
            {
                $hasil = parent::makeScaled($source, $directory, $name, $maxWidth, $write, $label);
                Storage::disk('public')->put($this->jalur, $this->timpa);

                return $hasil;
            }
        };
        $optimizer->jalur = 'program/'.$course->id.'/asli.jpg';
        $optimizer->timpa = $this->jpegBytes(1700, 956, 70, 300);

        $hasil = ProgramPosterCopies::sync($course->fresh(), true, $optimizer);

        $this->assertSame(ProgramPosterCopies::SKIPPED, $hasil['status']);
        $this->assertStringContainsString('sampul berubah', (string) $hasil['reason']);
        $this->assertArrayNotHasKey(ProgramPoster::KEY, (array) $course->fresh()->page_content, 'hasil basi tidak dicatat');
        $this->assertSame(['program/'.$course->id.'/asli.jpg'], $this->files($course), 'salinan yang baru ditulis dibuang');
    }
}
