<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\BundleManager;
use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\CourseManager;
use App\Livewire\Admin\PromoCodeManager;
use App\Models\Bundle;
use App\Models\Category;
use App\Models\Course;
use App\Models\PromoCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Keamanan: tes penjaga di sekitar perbaikan thumbnail/gambar admin yang sebelumnya tidak terkunci oleh tes mana pun
 * (ditemukan lewat mutasi: perubahan kode yang salah tetap lolos CI). Urutan yang dijaga di keempat komponen:
 * otorisasi -> validasi -> simpan unggahan -> simpan data -> hapus berkas lama; unggahan yang gagal disimpan dibuang,
 * dan penjaga status/harga/pemilik di CourseManager tetap berlaku.
 *
 * Catatan penulisan: galat uji dilempar sebagai DomainException, bukan RuntimeException. AssertionFailedError milik
 * PHPUnit turunan RuntimeException, jadi $this->fail() di dalam try yang menangkap RuntimeException tertelan diam-diam.
 */
class AdminUploadGuardsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private function gambar(): UploadedFile
    {
        return UploadedFile::fake()->image('baru.jpg', 640, 360);
    }

    /** @return array{0: \App\Models\User, 1: Course} instruktur A dan kursus drafnya (thumbnail ada di disk) */
    private function kursusA(): array
    {
        Storage::fake('public');
        $a = $this->makeUser('instructor');
        $kursus = $this->makeCourse($a, ['title' => 'Kursus Milik A', 'slug' => 'kursus-milik-a', 'thumbnail' => 'thumbnails/milik-a.jpg', 'status' => 'draft']);
        Storage::disk('public')->put('thumbnails/milik-a.jpg', 'ISI-A');

        return [$a, $kursus];
    }

    /** @return array{0: \App\Models\User, 1: Bundle} */
    private function bundleA(): array
    {
        Storage::fake('public');
        $admin = $this->makeUser('admin');
        $bundle = Bundle::create(['title' => 'Paket Satu', 'slug' => 'paket-satu', 'description' => 'Deskripsi paket yang cukup panjang', 'price' => 1, 'thumbnail' => 'bundle_thumbnails/a.jpg', 'is_active' => true]);
        $bundle->courses()->sync([$this->makeCourse()->id, $this->makeCourse()->id]);
        Storage::disk('public')->put('bundle_thumbnails/a.jpg', 'A');

        return [$admin, $bundle];
    }

    /** @return array{0: \App\Models\User, 1: PromoCode} */
    private function promoA(): array
    {
        Storage::fake('public');
        $admin = $this->makeUser('admin');
        $promo = PromoCode::create(['code' => 'PROMOA', 'slug' => 'promo-a', 'name' => 'Promo A', 'value' => 10, 'is_percentage' => true, 'is_active' => true, 'image' => 'promos/a.jpg', 'created_by' => $admin->id]);
        Storage::disk('public')->put('promos/a.jpg', 'A');

        return [$admin, $promo];
    }

    /** Jalankan $aksi dan pastikan ia melempar $kelas: pernyataan dilakukan DI LUAR try supaya tidak bisa tertelan. */
    private function assertMelempar(string $kelas, \Closure $aksi): void
    {
        $melempar = false;
        try {
            $aksi();
        } catch (\Throwable $e) {
            $melempar = $e instanceof $kelas;
        }
        $this->assertTrue($melempar, "seharusnya melempar {$kelas}");
    }

    // ------------------------------------------------------------------ 1. validasi dulu, baru simpan unggahan

    public function test_course_manager_validasi_gagal_tidak_meninggalkan_unggahan(): void
    {
        [$a, $kursus] = $this->kursusA();

        Livewire::actingAs($a)->test(CourseManager::class)->call('edit', $kursus->id)
            ->set('title', '')->set('thumbnail', $this->gambar())->call('store')->assertHasErrors(['title']);

        $this->assertSame(['thumbnails/milik-a.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame('thumbnails/milik-a.jpg', $kursus->fresh()->thumbnail);
    }

    public function test_course_edit_validasi_gagal_tidak_meninggalkan_unggahan(): void
    {
        [$a, $kursus] = $this->kursusA();

        Livewire::actingAs($a)->test(CourseEdit::class, ['course' => $kursus])
            ->set('title', '')->set('thumbnail', $this->gambar())->call('update')->assertHasErrors(['title']);

        $this->assertSame(['thumbnails/milik-a.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_bundle_manager_validasi_gagal_tidak_meninggalkan_unggahan(): void
    {
        [$admin, $bundle] = $this->bundleA();

        Livewire::actingAs($admin)->test(BundleManager::class)->call('edit', $bundle->id)
            ->set('title', '')->set('thumbnail', $this->gambar())->call('store')->assertHasErrors(['title']);

        $this->assertSame(['bundle_thumbnails/a.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_promo_manager_validasi_gagal_tidak_meninggalkan_unggahan(): void
    {
        [$admin, $promo] = $this->promoA();

        Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', $promo->id)
            ->set('code', '')->set('image', $this->gambar())->call('store')->assertHasErrors(['code']);

        $this->assertSame(['promos/a.jpg'], Storage::disk('public')->allFiles());
    }

    // ------------------------------------------------------------------ 2. galat APA PUN sebelum UPDATE membuang unggahan

    public function test_course_manager_galat_non_database_sebelum_update_membuang_unggahan(): void
    {
        [$a, $kursus] = $this->kursusA();
        Event::listen('eloquent.updating: '.Course::class, fn () => throw new \DomainException('galat sebelum update'));
        $komponen = Livewire::actingAs($a)->test(CourseManager::class)->call('edit', $kursus->id)
            ->set('description', 'Deskripsi yang diperbarui pemilik')->set('thumbnail', $this->gambar());

        $this->assertMelempar(\DomainException::class, fn () => $komponen->call('store'));

        $this->assertSame(['thumbnails/milik-a.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame('thumbnails/milik-a.jpg', $kursus->fresh()->thumbnail);
    }

    public function test_course_edit_galat_non_database_sebelum_update_membuang_unggahan(): void
    {
        [$a, $kursus] = $this->kursusA();
        Event::listen('eloquent.updating: '.Course::class, fn () => throw new \DomainException('galat sebelum update'));
        $komponen = Livewire::actingAs($a)->test(CourseEdit::class, ['course' => $kursus])
            ->set('description', 'Deskripsi yang diperbarui pemilik')->set('thumbnail', $this->gambar());

        $this->assertMelempar(\DomainException::class, fn () => $komponen->call('update'));

        $this->assertSame(['thumbnails/milik-a.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame('thumbnails/milik-a.jpg', $kursus->fresh()->thumbnail);
    }

    public function test_bundle_manager_galat_non_database_sebelum_update_membuang_unggahan(): void
    {
        [$admin, $bundle] = $this->bundleA();
        Event::listen('eloquent.updating: '.Bundle::class, fn () => throw new \DomainException('galat sebelum update'));
        $komponen = Livewire::actingAs($admin)->test(BundleManager::class)->call('edit', $bundle->id)->set('thumbnail', $this->gambar());

        $this->assertMelempar(\DomainException::class, fn () => $komponen->call('store'));

        $this->assertSame(['bundle_thumbnails/a.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame('bundle_thumbnails/a.jpg', $bundle->fresh()->thumbnail);
    }

    public function test_promo_manager_galat_non_database_sebelum_update_membuang_unggahan(): void
    {
        [$admin, $promo] = $this->promoA();
        Event::listen('eloquent.updating: '.PromoCode::class, fn () => throw new \DomainException('galat sebelum update'));
        $komponen = Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', $promo->id)->set('image', $this->gambar());

        $this->assertMelempar(\DomainException::class, fn () => $komponen->call('store'));

        $this->assertSame(['promos/a.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame('promos/a.jpg', $promo->fresh()->image);
    }

    // ------------------------------------------------------------------ 3. galat SESUDAH update tidak membuang gambar yang sudah ditunjuk baris

    public function test_promo_manager_galat_sesudah_update_tidak_membuang_gambar_yang_sudah_ditunjuk_baris(): void
    {
        [$admin, $promo] = $this->promoA();
        Event::listen('eloquent.updated: '.PromoCode::class, fn () => throw new \DomainException('galat sesudah update'));
        $komponen = Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', $promo->id)->set('image', $this->gambar());

        $this->assertMelempar(\DomainException::class, fn () => $komponen->call('store'));

        // Tautan yang putus lebih buruk daripada berkas yatim: gambar yang sudah ditunjuk baris tidak boleh dibuang.
        $baru = $promo->fresh()->image;
        $this->assertNotSame('promos/a.jpg', $baru);
        Storage::disk('public')->assertExists($baru);
    }

    // ------------------------------------------------------------------ 4. penjaga status, draf, dan pemilik di CourseManager

    public function test_instruktur_tidak_bisa_mengubah_status_tayang_lewat_edit(): void
    {
        [$a, $kursus] = $this->kursusA();

        Livewire::actingAs($a)->test(CourseManager::class)->call('edit', $kursus->id)
            ->set('status', 'published')->call('store')->assertHasNoErrors();

        $this->assertSame('draft', $kursus->fresh()->status);
    }

    /**
     * L-13a (instruksi L-13 butir 3.4, keputusan U2): tes ini dulu mengunci "instruktur membuat kursus, dipaksa draf dan milik
     * sendiri". Perilaku itu SENGAJA diubah: instruktur tidak lagi bisa membuat kursus. Diganti asersi yang lebih ketat (403 di
     * create() dan store(), tidak ada baris, tidak ada berkas baru di disk). Varian admin membuat kursus dengan instruktur pilihan
     * dicakup AdminThumbnailTamperTest::test_admin_membuat_kursus_dengan_thumbnail dan tes di tests/Feature/Kewenangan.
     */
    public function test_instruktur_tidak_bisa_membuat_kursus_baru(): void
    {
        [$a] = $this->kursusA();
        $lain = $this->makeUser('instructor');
        $jumlahSebelum = Course::count();

        Livewire::actingAs($a)->test(CourseManager::class)->call('create')->assertForbidden();

        // store() tanpa kursus yang sedang diedit = pembuatan kursus: ditolak sebelum validasi dan sebelum berkas apa pun ditulis.
        Livewire::actingAs($a)->test(CourseManager::class)
            ->set('title', 'Kursus Baru')->set('category_id', Category::factory()->create()->id)
            ->set('description', 'Deskripsi yang cukup panjang')->set('price', 0)->set('thumbnail', $this->gambar())
            ->set('status', 'published')->set('instructor_id', $lain->id)->call('store')->assertForbidden();

        $this->assertSame($jumlahSebelum, Course::count());
        $this->assertNull(Course::where('title', 'Kursus Baru')->first());
        $this->assertSame(['thumbnails/milik-a.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_instruktur_tidak_bisa_menyerahkan_kursus_ke_instruktur_lain_lewat_edit(): void
    {
        [$a, $kursus] = $this->kursusA();
        $lain = $this->makeUser('instructor');

        Livewire::actingAs($a)->test(CourseManager::class)->call('edit', $kursus->id)
            ->set('instructor_id', $lain->id)->call('store')->assertHasNoErrors();

        $this->assertSame($a->id, $kursus->fresh()->instructor_id);
    }

    // ------------------------------------------------------------------ 5. create() sesudah edit() membuat baris baru

    public function test_course_manager_create_sesudah_edit_membuat_baris_baru_bukan_menimpa(): void
    {
        // L-13a (U2): hanya admin yang membuat kursus, jadi aktornya admin (dulu instruktur A); instruktur kursus baru dipilih admin.
        [$a, $kursus] = $this->kursusA();
        $admin = $this->makeUser('admin');

        Livewire::actingAs($admin)->test(CourseManager::class)->call('edit', $kursus->id)->call('create')
            ->set('title', 'Kursus Dua')->set('category_id', Category::factory()->create()->id)
            ->set('instructor_id', $a->id)
            ->set('description', 'Deskripsi yang cukup panjang')->set('price', 0)->call('store')->assertHasNoErrors();

        $this->assertSame('Kursus Milik A', $kursus->fresh()->title);
        $this->assertSame(2, Course::count());
    }

    public function test_bundle_manager_create_sesudah_edit_membuat_baris_baru_bukan_menimpa(): void
    {
        [$admin, $bundle] = $this->bundleA();
        $kursus = [$this->makeCourse(), $this->makeCourse()];

        Livewire::actingAs($admin)->test(BundleManager::class)->call('edit', $bundle->id)->call('create')
            ->set('title', 'Paket Dua')->set('description', 'Deskripsi paket dua')->set('price', 5000)
            ->set('selectedCourses', [$kursus[0]->id, $kursus[1]->id])->call('store')->assertHasNoErrors();

        $this->assertSame('Paket Satu', $bundle->fresh()->title);
        $this->assertSame(2, Bundle::count());
    }

    public function test_promo_manager_create_sesudah_edit_membuat_baris_baru_bukan_menimpa(): void
    {
        [$admin, $promo] = $this->promoA();

        Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', $promo->id)->call('create')
            ->set('code', 'PROMOB')->set('name', 'Promo B')->set('value', 15)->call('store')->assertHasNoErrors();

        $this->assertSame('PROMOA', $promo->fresh()->code);
        $this->assertSame(2, PromoCode::count());
    }

    // ------------------------------------------------------------------ 6. edit() mengisi pratinjau dan id kanonik; create() dan store() mengosongkan pratinjau

    public function test_course_manager_edit_mengisi_pratinjau_dan_id_kanonik_lalu_dikosongkan(): void
    {
        // L-13a (U2): alur edit lalu create() hanya mungkin bagi admin (dulu aktornya instruktur A).
        [, $kursus] = $this->kursusA();
        $admin = $this->makeUser('admin');

        // Id mentah dari klien tidak disimpan apa adanya: yang disimpan id baris hasil pencarian.
        $komponen = Livewire::actingAs($admin)->test(CourseManager::class)->call('edit', "{$kursus->id},id,status,draft")
            ->assertSet('existingThumbnail', 'thumbnails/milik-a.jpg')
            ->assertSet('courseId', $kursus->id)
            ->assertSeeHtml(Storage::disk('public')->url('thumbnails/milik-a.jpg'));

        $komponen->call('create')->assertSet('existingThumbnail', '')->assertSet('courseId', null);
        $komponen->call('edit', $kursus->id)->call('store')->assertHasNoErrors()
            ->assertSet('existingThumbnail', '')->assertSet('courseId', null);
    }

    public function test_bundle_manager_edit_mengisi_pratinjau_dan_id_kanonik_lalu_dikosongkan(): void
    {
        [$admin, $bundle] = $this->bundleA();

        $komponen = Livewire::actingAs($admin)->test(BundleManager::class)->call('edit', "{$bundle->id},id,is_active,0")
            ->assertSet('existingThumbnail', 'bundle_thumbnails/a.jpg')
            ->assertSet('bundleId', $bundle->id)
            ->assertSeeHtml(Storage::disk('public')->url('bundle_thumbnails/a.jpg'));

        $komponen->call('create')->assertSet('existingThumbnail', '')->assertSet('bundleId', null);
    }

    public function test_promo_manager_edit_mengisi_pratinjau_dan_id_kanonik_lalu_dikosongkan(): void
    {
        [$admin, $promo] = $this->promoA();

        $komponen = Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', "{$promo->id},id,is_percentage,0")
            ->assertSet('existingImage', 'promos/a.jpg')
            ->assertSet('promoId', $promo->id)
            ->assertSeeHtml(Storage::disk('public')->url('promos/a.jpg'));

        $komponen->call('create')->assertSet('existingImage', '')->assertSet('promoId', null);
    }

    // ------------------------------------------------------------------ 7. slug publik promo dipertahankan saat update

    public function test_promo_manager_update_mempertahankan_slug_publik(): void
    {
        [$admin, $promo] = $this->promoA();

        Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', $promo->id)
            ->set('name', 'Promo A Diperbarui')->call('store')->assertHasNoErrors();

        // Tautan /promos/{slug} yang sudah dibagikan tidak boleh putus tiap kali admin menyimpan perubahan.
        $this->assertSame('promo-a', $promo->fresh()->slug);
        $this->assertSame('Promo A Diperbarui', $promo->fresh()->name);
    }
}
