<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\CourseEdit;
use App\Models\Course;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Keamanan: CourseEdit::update() menghapus berkas lama berdasarkan $existingThumbnail, properti publik yang bisa diubah
 * klien. Instruktur pemilik kursus A (yang boleh membuka halamannya) bisa menghapus berkas apa pun di disk publik.
 * Lihat AdminThumbnailTamperTest untuk penjelasan dua lapis perbaikan dan subkelas tanpa kunci.
 *
 * $course sendiri aman: properti model Livewire hanya membawa kunci baris (bertanda tangan) dan dimuat ulang dari
 * database di tiap permintaan; klien tidak bisa menulis atributnya (diuji di bawah).
 */
class AdminThumbnailTamperCourseEditTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use TampersWithLivewireState;

    private function adegan(): array
    {
        Storage::fake('public');
        $instrukturA = $this->makeUser('instructor');
        $instrukturB = $this->makeUser('instructor');
        $kursusA = $this->makeCourse($instrukturA, ['title' => 'Kursus Milik A', 'slug' => 'kursus-milik-a', 'thumbnail' => 'thumbnails/milik-a.jpg']);
        $kursusB = $this->makeCourse($instrukturB, ['title' => 'Kursus Milik B', 'slug' => 'kursus-milik-b', 'thumbnail' => 'thumbnails/milik-b.jpg']);
        Storage::disk('public')->put('thumbnails/milik-a.jpg', 'ISI-A');
        Storage::disk('public')->put('thumbnails/milik-b.jpg', 'ISI-B');

        return [$instrukturA, $instrukturB, $kursusA, $kursusB];
    }

    private function gambar(): UploadedFile
    {
        return UploadedFile::fake()->image('baru.jpg', 640, 360);
    }

    public static function komponen(): array
    {
        return [
            'terkunci (kondisi sebenarnya)' => [CourseEdit::class],
            'tanpa kunci (pertahanan berlapis)' => [UnlockedCourseEdit::class],
        ];
    }

    public static function komponenPeranDanKorban(): array
    {
        $korban = [
            'thumbnail kursus lain' => 'thumbnails/milik-b.jpg',
            'flyer halaman program' => 'program/999/flyer/poster.webp',
            'berkas lain di disk publik' => 'article-images/gambar-artikel.png',
        ];
        $kasus = [];
        foreach (self::komponen() as $labelKomponen => [$kelas]) {
            foreach (['instructor', 'admin'] as $peran) {
                foreach ($korban as $labelBerkas => $path) {
                    $kasus["{$labelKomponen} / {$peran} / {$labelBerkas}"] = [$kelas, $peran, $path];
                }
            }
        }

        return $kasus;
    }

    #[DataProvider('komponenPeranDanKorban')]
    public function test_existing_thumbnail_dari_klien_tidak_menghapus_berkas_orang_lain(string $kelas, string $peran, string $korban): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();
        Storage::disk('public')->put($korban, 'MILIK-ORANG-LAIN');
        $pelaku = $peran === 'admin' ? $this->makeUser('admin') : $instrukturA;

        $komponen = Livewire::actingAs($pelaku)->test($kelas, ['course' => $kursusA]);
        $this->tamper($komponen, 'existingThumbnail', $korban);
        $komponen->set('thumbnail', $this->gambar())->call('update')->assertHasNoErrors();

        Storage::disk('public')->assertExists($korban);
        Storage::disk('public')->assertExists('thumbnails/milik-b.jpg');
        // Yang diganti adalah thumbnail kursus A sendiri, sesuai baris database.
        Storage::disk('public')->assertMissing('thumbnails/milik-a.jpg');
        $baru = $kursusA->fresh()->thumbnail;
        $this->assertNotSame('thumbnails/milik-a.jpg', $baru);
        Storage::disk('public')->assertExists($baru);
        $komponen->assertSet('existingThumbnail', $baru);
    }

    public function test_properti_jalur_berkas_terkunci_dari_browser(): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();
        $komponen = Livewire::actingAs($instrukturA)->test(CourseEdit::class, ['course' => $kursusA]);

        $this->assertFalse($this->tamper($komponen, 'existingThumbnail', 'thumbnails/milik-b.jpg'), 'existingThumbnail seharusnya #[Locked]');
    }

    public function test_atribut_model_course_tidak_bisa_ditulis_dari_browser(): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();
        $komponen = Livewire::actingAs($instrukturA)->test(CourseEdit::class, ['course' => $kursusA]);

        try {
            $komponen->set('course.thumbnail', 'thumbnails/milik-b.jpg');
            $this->fail('atribut model tidak boleh bisa ditulis klien');
        } catch (\Throwable $e) {
            $this->assertStringContainsString("Can't set model properties directly", $e->getMessage());
        }
        $this->assertSame('thumbnails/milik-a.jpg', $kursusA->fresh()->thumbnail);
    }

    // ------------------------------------------------------------------ alur normal

    public function test_admin_mengganti_thumbnail_berkas_lama_terhapus_dan_kolom_menunjuk_yang_baru(): void
    {
        [, , $kursusA] = $this->adegan();

        $komponen = Livewire::actingAs($this->makeUser('admin'))->test(CourseEdit::class, ['course' => $kursusA])
            ->set('thumbnail', $this->gambar())->call('update')->assertHasNoErrors();

        $baru = $kursusA->fresh()->thumbnail;
        $this->assertStringStartsWith('thumbnails/', $baru);
        $this->assertNotSame('thumbnails/milik-a.jpg', $baru);
        Storage::disk('public')->assertExists($baru);
        Storage::disk('public')->assertMissing('thumbnails/milik-a.jpg');
        Storage::disk('public')->assertExists('thumbnails/milik-b.jpg');
        $komponen->assertSet('existingThumbnail', $baru)->assertSet('thumbnail', null);
    }

    public function test_instruktur_mengganti_thumbnail_dua_kali_berturut_turut_di_halaman_yang_sama(): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();

        $komponen = Livewire::actingAs($instrukturA)->test(CourseEdit::class, ['course' => $kursusA])
            ->set('thumbnail', $this->gambar())->call('update')->assertHasNoErrors();
        $pertama = $kursusA->fresh()->thumbnail;

        $komponen->set('thumbnail', $this->gambar())->call('update')->assertHasNoErrors();
        $kedua = $kursusA->fresh()->thumbnail;

        $this->assertNotSame($pertama, $kedua);
        Storage::disk('public')->assertMissing($pertama);
        Storage::disk('public')->assertMissing('thumbnails/milik-a.jpg');
        Storage::disk('public')->assertExists($kedua);
        Storage::disk('public')->assertExists('thumbnails/milik-b.jpg');
    }

    public function test_mengedit_tanpa_thumbnail_baru_berkas_lama_tetap(): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();

        Livewire::actingAs($instrukturA)->test(CourseEdit::class, ['course' => $kursusA])
            ->set('description', 'Deskripsi yang sudah diperbarui oleh pemilik')->call('update')->assertHasNoErrors();

        $this->assertSame('thumbnails/milik-a.jpg', $kursusA->fresh()->thumbnail);
        Storage::disk('public')->assertExists('thumbnails/milik-a.jpg');
    }

    public function test_kursus_tanpa_thumbnail_lalu_diberi_thumbnail(): void
    {
        [$instrukturA, , , $kursusB] = $this->adegan();
        $polos = $this->makeCourse($instrukturA, ['title' => 'Kursus Polos', 'slug' => 'kursus-polos', 'thumbnail' => null]);

        Livewire::actingAs($instrukturA)->test(CourseEdit::class, ['course' => $polos])
            ->set('thumbnail', $this->gambar())->call('update')->assertHasNoErrors();

        Storage::disk('public')->assertExists($polos->fresh()->thumbnail);
        Storage::disk('public')->assertExists('thumbnails/milik-a.jpg');
        Storage::disk('public')->assertExists('thumbnails/milik-b.jpg');
    }

    public function test_update_gagal_membuang_unggahan_baru_dan_membiarkan_berkas_lama(): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();
        // Slug harus unik: "Kursus-Milik-B" lolos aturan unique judul tetapi bentrok slug dengan kursus B.
        $komponen = Livewire::actingAs($instrukturA)->test(CourseEdit::class, ['course' => $kursusA])
            ->set('title', 'Kursus-Milik-B')->set('thumbnail', $this->gambar());

        try {
            $komponen->call('update');
            $this->fail('seharusnya gagal di database (slug kembar)');
        } catch (QueryException) {
            // galat database tetap sampai ke pemanggil, bukan ditelan.
        }

        $this->assertEqualsCanonicalizing(['thumbnails/milik-a.jpg', 'thumbnails/milik-b.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame('thumbnails/milik-a.jpg', $kursusA->fresh()->thumbnail);
    }

    public function test_galat_sesudah_update_tidak_membuang_unggahan_yang_sudah_ditunjuk_baris(): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();
        // Pendengar event yang melempar SESUDAH UPDATE berhasil: baris sudah menunjuk berkas baru.
        // DomainException (bukan RuntimeException): AssertionFailedError milik PHPUnit turunan RuntimeException, jadi
        // $this->fail() di dalam try yang menangkap RuntimeException tertelan dan tes diam-diam menjadi tes jalur bahagia.
        Event::listen('eloquent.updated: '.Course::class, fn () => throw new \DomainException('galat sesudah update'));
        $komponen = Livewire::actingAs($instrukturA)->test(CourseEdit::class, ['course' => $kursusA])
            ->set('description', 'Deskripsi yang diperbarui pemilik')->set('thumbnail', $this->gambar());

        $melempar = false;
        try {
            $komponen->call('update');
        } catch (\DomainException) {
            $melempar = true;
        }
        $this->assertTrue($melempar, 'pendengar event harus terpicu dan galatnya sampai ke pemanggil');

        $baru = $kursusA->fresh()->thumbnail;
        $this->assertNotSame('thumbnails/milik-a.jpg', $baru);
        Storage::disk('public')->assertExists($baru);
    }
}

/**
 * Hanya untuk tes: CourseEdit tanpa #[Locked] pada $existingThumbnail, seolah kunci Livewire hilang atau terlewati.
 */
class UnlockedCourseEdit extends CourseEdit
{
    public $existingThumbnail;
}
