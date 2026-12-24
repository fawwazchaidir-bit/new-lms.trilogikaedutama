<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\CourseManager;
use App\Models\Category;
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
 * Keamanan: CourseManager::store() menghapus berkas lama berdasarkan $existingThumbnail, properti publik yang bisa
 * diubah klien, dan melakukannya (juga menyimpan unggahan) SEBELUM memeriksa kepemilikan kursus. Instruktur (boleh
 * membuka /admin/courses) bisa menghapus thumbnail kursus lain, flyer program, atau berkas apa pun di disk publik.
 *
 * Perbaikan berlapis: (1) courseId dan existingThumbnail #[Locked]; (2) walau tidak terkunci, berkas yang dihapus
 * HANYA yang tercatat di baris database yang sudah lolos otorisasi, dan otorisasi terjadi sebelum efek samping apa pun.
 * Lapis kedua diuji lewat subkelas yang melepas kunci (UnlockedCourseManager) supaya tidak bergantung pada lapis pertama.
 */
class AdminThumbnailTamperTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use TampersWithLivewireState;

    /** Dua instruktur dengan satu kursus masing-masing; thumbnail keduanya benar-benar ada di disk publik palsu. */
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

    private function gambar(string $nama = 'baru.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($nama, 640, 360);
    }

    /** @return array<string, array{0: class-string}> */
    public static function komponen(): array
    {
        return [
            'terkunci (kondisi sebenarnya)' => [CourseManager::class],
            'tanpa kunci (pertahanan berlapis)' => [UnlockedCourseManager::class],
        ];
    }

    /** Berkas milik orang lain di disk publik yang tidak boleh bisa dihapus lewat CourseManager. */
    public static function berkasKorban(): array
    {
        return [
            'thumbnail kursus lain' => ['thumbnails/milik-b.jpg'],
            'flyer halaman program' => ['program/999/flyer/poster.webp'],
            'berkas lain di disk publik' => ['article-images/gambar-artikel.png'],
        ];
    }

    /** @return array<string, array{0: class-string, 1: string, 2: string}> komponen x peran x berkas korban */
    public static function komponenPeranDanKorban(): array
    {
        $kasus = [];
        foreach (self::komponen() as $labelKomponen => [$kelas]) {
            foreach (['instructor', 'admin'] as $peran) {
                foreach (self::berkasKorban() as $labelBerkas => [$path]) {
                    $kasus["{$labelKomponen} / {$peran} / {$labelBerkas}"] = [$kelas, $peran, $path];
                }
            }
        }

        return $kasus;
    }

    // ------------------------------------------------------------------ 1. existingThumbnail dari klien

    #[DataProvider('komponenPeranDanKorban')]
    public function test_existing_thumbnail_dari_klien_tidak_menghapus_berkas_orang_lain(string $kelas, string $peran, string $korban): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();
        Storage::disk('public')->put($korban, 'MILIK-ORANG-LAIN');
        $pelaku = $peran === 'admin' ? $this->makeUser('admin') : $instrukturA;

        $komponen = Livewire::actingAs($pelaku)->test($kelas)->call('edit', $kursusA->id);
        $this->tamper($komponen, 'existingThumbnail', $korban);
        $komponen->set('thumbnail', $this->gambar())->call('store')->assertHasNoErrors();

        Storage::disk('public')->assertExists($korban);
        Storage::disk('public')->assertExists('thumbnails/milik-b.jpg');
        // Yang diganti adalah thumbnail kursus A sendiri, sesuai baris database.
        Storage::disk('public')->assertMissing('thumbnails/milik-a.jpg');
        $baru = $kursusA->fresh()->thumbnail;
        $this->assertNotSame('thumbnails/milik-a.jpg', $baru);
        Storage::disk('public')->assertExists($baru);
    }

    public function test_properti_penentu_baris_dan_berkas_terkunci_dari_browser(): void
    {
        [, , $kursusA, $kursusB] = $this->adegan();
        $komponen = Livewire::actingAs($this->makeUser('admin'))->test(CourseManager::class)->call('edit', $kursusA->id);

        foreach (['courseId' => $kursusB->id, 'existingThumbnail' => 'thumbnails/milik-b.jpg'] as $properti => $nilai) {
            $this->assertFalse($this->tamper($komponen, $properti, $nilai), "{$properti} seharusnya #[Locked]: dipercaya server tetapi bisa diubah klien");
        }
    }

    // ------------------------------------------------------------------ 2. courseId dari klien

    public function test_course_id_kursus_orang_lain_ditolak_403_tanpa_efek_samping(): void
    {
        [$instrukturA, , $kursusA, $kursusB] = $this->adegan();
        $komponen = Livewire::actingAs($instrukturA)->test(UnlockedCourseManager::class)->call('edit', $kursusA->id);
        $this->assertTrue($this->tamper($komponen, 'courseId', $kursusB->id), 'subkelas uji harus bisa dimanipulasi');
        $komponen->set('title', 'Judul Curian')->set('thumbnail', $this->gambar());

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('store')));

        // Tidak ada unggahan yang tersimpan, tidak ada berkas yang terhapus (milik A maupun B), data B utuh.
        $this->assertEqualsCanonicalizing(['thumbnails/milik-a.jpg', 'thumbnails/milik-b.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame('Kursus Milik B', $kursusB->fresh()->title);
        $this->assertSame('thumbnails/milik-b.jpg', $kursusB->fresh()->thumbnail);
        $this->assertSame('Kursus Milik A', $kursusA->fresh()->title);
    }

    #[DataProvider('peranPelaku')]
    public function test_course_id_yang_tidak_ada_menjadi_404_bukan_500_dan_tanpa_unggahan(string $peran): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();
        $pelaku = $peran === 'admin' ? $this->makeUser('admin') : $instrukturA;
        $komponen = Livewire::actingAs($pelaku)->test(UnlockedCourseManager::class)->call('edit', $kursusA->id);
        $this->assertTrue($this->tamper($komponen, 'courseId', 987654));
        // Judul diganti supaya lolos aturan unique (courseId palsu tidak mengecualikan kursus A) dan sampai ke penyimpanan.
        $komponen->set('title', 'Judul Untuk Kursus Gaib')->set('instructor_id', $instrukturA->id)->set('thumbnail', $this->gambar());

        $this->assertSame(404, $this->statusOf(fn () => $komponen->call('store')));

        $this->assertEqualsCanonicalizing(['thumbnails/milik-a.jpg', 'thumbnails/milik-b.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame(2, Course::count(), 'tidak boleh ada kursus baru');
    }

    public static function peranPelaku(): array
    {
        return ['instruktur' => ['instructor'], 'admin' => ['admin']];
    }

    public function test_course_id_bukan_bilangan_bulat_dari_klien_ditolak_sebelum_menyentuh_aturan_unique(): void
    {
        [, , $kursusA, $kursusB] = $this->adegan();
        $komponen = Livewire::actingAs($this->makeUser('admin'))->test(UnlockedCourseManager::class)->call('edit', $kursusA->id);
        // Aturan lama: 'unique:courses,title,'.$courseId menjadi unique:courses,title,<id>,id,status,draft = hanya cek di
        // antara kursus draf, jadi judul kursus B (terbit) lolos validasi lalu patah di database (slug kembar, 500).
        $this->tamper($komponen, 'courseId', $kursusA->id.',id,status,draft');
        $komponen->set('title', 'Kursus Milik B')->set('thumbnail', $this->gambar());

        $this->assertSame(404, $this->statusOf(fn () => $komponen->call('store')));

        $this->assertSame('Kursus Milik A', $kursusA->fresh()->title);
        $this->assertSame(1, Course::where('title', 'Kursus Milik B')->count());
        $this->assertEqualsCanonicalizing(['thumbnails/milik-a.jpg', 'thumbnails/milik-b.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_course_id_berbentuk_string_angka_tetap_bekerja_dan_aturan_unique_memakai_id_baris(): void
    {
        [, , $kursusA, $kursusB] = $this->adegan();
        $komponen = Livewire::actingAs($this->makeUser('admin'))->test(UnlockedCourseManager::class)->call('edit', $kursusA->id);
        $this->tamper($komponen, 'courseId', (string) $kursusA->id);

        // Judul sendiri boleh dipertahankan (dikecualikan dari aturan unique), judul kursus lain ditolak.
        $komponen->call('store')->assertHasNoErrors();
        $komponen = Livewire::actingAs($this->makeUser('admin'))->test(UnlockedCourseManager::class)->call('edit', $kursusA->id)
            ->set('title', 'Kursus Milik B')->call('store')->assertHasErrors(['title' => 'unique']);
        $this->assertSame('Kursus Milik A', $kursusA->fresh()->title);
    }

    // ------------------------------------------------------------------ 3. alur normal tidak boleh berubah

    public function test_admin_membuat_kursus_dengan_thumbnail(): void
    {
        [$instrukturA] = $this->adegan();
        $kategori = Category::factory()->create();

        Livewire::actingAs($this->makeUser('admin'))->test(CourseManager::class)->call('create')
            ->set('title', 'Kursus Baru Admin')->set('category_id', $kategori->id)->set('instructor_id', $instrukturA->id)
            ->set('description', 'Deskripsi yang cukup panjang')->set('price', 150000)->set('status', 'draft')
            ->set('thumbnail', $this->gambar('sampul.jpg'))->call('store')->assertHasNoErrors();

        $kursus = Course::where('title', 'Kursus Baru Admin')->firstOrFail();
        $this->assertStringStartsWith('thumbnails/', $kursus->thumbnail);
        Storage::disk('public')->assertExists($kursus->thumbnail);
        $this->assertSame($instrukturA->id, $kursus->instructor_id);
    }

    public function test_admin_mengganti_thumbnail_berkas_lama_terhapus_dan_kolom_menunjuk_yang_baru(): void
    {
        [, , $kursusA] = $this->adegan();

        Livewire::actingAs($this->makeUser('admin'))->test(CourseManager::class)->call('edit', $kursusA->id)
            ->set('thumbnail', $this->gambar())->call('store')->assertHasNoErrors();

        $baru = $kursusA->fresh()->thumbnail;
        $this->assertNotSame('thumbnails/milik-a.jpg', $baru);
        $this->assertStringStartsWith('thumbnails/', $baru);
        Storage::disk('public')->assertExists($baru);
        Storage::disk('public')->assertMissing('thumbnails/milik-a.jpg');
        Storage::disk('public')->assertExists('thumbnails/milik-b.jpg');
    }

    public function test_instruktur_mengganti_thumbnail_kursusnya_sendiri(): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();

        Livewire::actingAs($instrukturA)->test(CourseManager::class)->call('edit', $kursusA->id)
            ->set('thumbnail', $this->gambar())->call('store')->assertHasNoErrors();

        $baru = $kursusA->fresh()->thumbnail;
        $this->assertNotSame('thumbnails/milik-a.jpg', $baru);
        Storage::disk('public')->assertExists($baru);
        Storage::disk('public')->assertMissing('thumbnails/milik-a.jpg');
        Storage::disk('public')->assertExists('thumbnails/milik-b.jpg');
    }

    public function test_instruktur_mengedit_tanpa_thumbnail_baru_berkas_lama_tetap(): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();

        Livewire::actingAs($instrukturA)->test(CourseManager::class)->call('edit', $kursusA->id)
            ->set('description', 'Deskripsi yang sudah diperbarui oleh pemilik')->call('store')->assertHasNoErrors();

        $this->assertSame('thumbnails/milik-a.jpg', $kursusA->fresh()->thumbnail);
        $this->assertSame('Deskripsi yang sudah diperbarui oleh pemilik', $kursusA->fresh()->description);
        Storage::disk('public')->assertExists('thumbnails/milik-a.jpg');
    }

    #[DataProvider('komponen')]
    public function test_membuat_kursus_baru_dengan_existing_thumbnail_yang_dimanipulasi_tidak_menghapus_apa_pun(string $kelas): void
    {
        // L-13a (U2): hanya admin yang membuat kursus, jadi aktornya admin (dulu instruktur A) dan instruktur A dipilih lewat
        // instructor_id. Manipulasi existingThumbnail dan semua asersi berkas tidak berubah.
        [$instrukturA] = $this->adegan();

        $komponen = Livewire::actingAs($this->makeUser('admin'))->test($kelas)->call('create');
        $this->tamper($komponen, 'existingThumbnail', 'thumbnails/milik-b.jpg');
        $komponen->set('title', 'Kursus Baru Instruktur')->set('category_id', Category::factory()->create()->id)
            ->set('instructor_id', $instrukturA->id)
            ->set('description', 'Deskripsi yang cukup panjang')->set('price', 0)
            ->set('thumbnail', $this->gambar())->call('store')->assertHasNoErrors();

        Storage::disk('public')->assertExists('thumbnails/milik-a.jpg');
        Storage::disk('public')->assertExists('thumbnails/milik-b.jpg');
        $kursus = Course::where('title', 'Kursus Baru Instruktur')->firstOrFail();
        Storage::disk('public')->assertExists($kursus->thumbnail);
        $this->assertSame($instrukturA->id, $kursus->instructor_id);
    }

    // ------------------------------------------------------------------ 4. gagal simpan: unggahan dibuang, berkas lama dibiarkan

    public function test_update_gagal_membuang_unggahan_baru_dan_membiarkan_berkas_lama(): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();
        // Slug harus unik di database: "Kursus-Milik-B" lolos aturan unique judul tetapi bentrok slug dengan kursus B.
        $komponen = Livewire::actingAs($instrukturA)->test(CourseManager::class)->call('edit', $kursusA->id)
            ->set('title', 'Kursus-Milik-B')->set('thumbnail', $this->gambar());

        try {
            $komponen->call('store');
            $this->fail('seharusnya gagal di database (slug kembar)');
        } catch (QueryException) {
            // yang diharapkan: galat database tetap sampai ke pemanggil, bukan ditelan.
        }

        $this->assertEqualsCanonicalizing(['thumbnails/milik-a.jpg', 'thumbnails/milik-b.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame('thumbnails/milik-a.jpg', $kursusA->fresh()->thumbnail);
        $this->assertSame('Kursus Milik A', $kursusA->fresh()->title);
    }

    public function test_galat_sesudah_update_tidak_membuang_unggahan_yang_sudah_ditunjuk_baris(): void
    {
        [$instrukturA, , $kursusA] = $this->adegan();
        // Pendengar event yang melempar SESUDAH UPDATE berhasil (tidak ada transaksi di sekitarnya): baris sudah menunjuk berkas baru.
        // DomainException (bukan RuntimeException): AssertionFailedError milik PHPUnit turunan RuntimeException, jadi
        // $this->fail() di dalam try yang menangkap RuntimeException tertelan dan tes diam-diam menjadi tes jalur bahagia.
        Event::listen('eloquent.updated: '.Course::class, fn () => throw new \DomainException('galat sesudah update'));
        $komponen = Livewire::actingAs($instrukturA)->test(CourseManager::class)->call('edit', $kursusA->id)
            ->set('description', 'Deskripsi yang diperbarui pemilik')->set('thumbnail', $this->gambar());

        $melempar = false;
        try {
            $komponen->call('store');
        } catch (\DomainException) {
            $melempar = true;
        }
        $this->assertTrue($melempar, 'pendengar event harus terpicu dan galatnya sampai ke pemanggil');

        // Tautan yang putus lebih buruk daripada berkas yatim: berkas yang ditunjuk baris tidak boleh dibuang.
        $baru = $kursusA->fresh()->thumbnail;
        $this->assertNotSame('thumbnails/milik-a.jpg', $baru);
        Storage::disk('public')->assertExists($baru);
    }

    public function test_pembuatan_gagal_membuang_unggahan_baru(): void
    {
        // L-13a (U2): aktor admin (dulu instruktur A); asersi QueryException slug kembar, dua berkas, dan dua baris tidak berubah.
        [$instrukturA] = $this->adegan();
        $komponen = Livewire::actingAs($this->makeUser('admin'))->test(CourseManager::class)->call('create')
            ->set('title', 'Kursus-Milik-B')->set('category_id', Category::factory()->create()->id)
            ->set('instructor_id', $instrukturA->id)
            ->set('description', 'Deskripsi yang cukup panjang')->set('price', 0)->set('thumbnail', $this->gambar());

        try {
            $komponen->call('store');
            $this->fail('seharusnya gagal di database (slug kembar)');
        } catch (QueryException) {
        }

        $this->assertEqualsCanonicalizing(['thumbnails/milik-a.jpg', 'thumbnails/milik-b.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame(2, Course::count());
    }
}

/**
 * Hanya untuk tes: CourseManager tanpa #[Locked], seolah kunci Livewire hilang atau terlewati. Setelah perbaikan,
 * keputusan menghapus berkas tetap tidak boleh bergantung pada nilai yang dikirim klien.
 */
class UnlockedCourseManager extends CourseManager
{
    public $courseId;

    public $existingThumbnail = '';
}
