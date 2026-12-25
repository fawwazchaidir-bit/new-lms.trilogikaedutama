<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\CourseManager;
use App\Models\Category;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Keamanan: middleware role: pada rute hanya berjalan saat halaman dimuat, bukan di /livewire/update, dan snapshot
 * Livewire tidak kedaluwarsa serta tidak terikat pengguna. CourseManager dan CourseEdit sebelumnya hanya mengotorisasi
 * pada method tertentu (CourseEdit sama sekali tidak), sehingga:
 *  - mantan instruktur (peran dicabut) atau siswa yang memegang snapshot instruktur masih bisa menyimpan kursus,
 *    termasuk membuat kursus baru atas nama dirinya;
 *  - pemilik lama kursus (instructor_id dipindah admin) masih bisa mengubah data dan mengganti thumbnail kursus itu lewat
 *    CourseEdit, yaitu menulis berkas baru dan menghapus berkas lama tanpa otorisasi.
 * CourseCurriculum sudah memeriksa ulang di hydrate(); kedua komponen ini sekarang sama.
 */
class AdminStaleSnapshotTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use TampersWithLivewireState;

    /** @return array{0: \App\Models\User, 1: \App\Models\User, 2: Course} instruktur A, instruktur B, kursus A (thumbnail ada di disk) */
    private function adegan(): array
    {
        Storage::fake('public');
        $a = $this->makeUser('instructor');
        $b = $this->makeUser('instructor');
        $kursusA = $this->makeCourse($a, ['title' => 'Kursus Milik A', 'slug' => 'kursus-milik-a', 'thumbnail' => 'thumbnails/milik-a.jpg', 'status' => 'draft']);
        Storage::disk('public')->put('thumbnails/milik-a.jpg', 'ISI-A');

        return [$a, $b, $kursusA];
    }

    private function gambar(): UploadedFile
    {
        return UploadedFile::fake()->image('baru.jpg', 640, 360);
    }

    private function cabutPeran(\App\Models\User $user, string $peran): void
    {
        $user->removeRole($peran);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($user->hasRole($peran), 'peran seharusnya sudah dicabut');
    }

    // ------------------------------------------------------------------ CourseManager

    public function test_course_manager_peran_dicabut_sesudah_memuat_ditolak_tanpa_efek_samping(): void
    {
        [$a, , $kursusA] = $this->adegan();
        $komponen = Livewire::actingAs($a)->test(CourseManager::class)->call('edit', $kursusA->id)
            ->set('title', 'Judul Mantan Instruktur')->set('thumbnail', $this->gambar());
        $this->cabutPeran($a, 'instructor');

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('store')));

        $this->assertSame('Kursus Milik A', $kursusA->fresh()->title);
        $this->assertSame('thumbnails/milik-a.jpg', $kursusA->fresh()->thumbnail);
        $this->assertSame(['thumbnails/milik-a.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_course_manager_siswa_tanpa_peran_dengan_snapshot_admin_tidak_bisa_membuat_kursus(): void
    {
        // L-13a (U2): tidak ada lagi snapshot "buat kursus" milik instruktur (create() instruktur = 403), jadi snapshot dibuat admin.
        // Makna tes tetap: pengguna tanpa peran yang memegang snapshot itu tidak bisa membuat kursus (403, tanpa baris dan tanpa berkas).
        [$a] = $this->adegan();
        $kategori = Category::factory()->create();
        $komponen = Livewire::actingAs($this->makeUser('admin'))->test(CourseManager::class)->call('create')
            ->set('title', 'Kursus Buatan Siswa')->set('category_id', $kategori->id)->set('instructor_id', $a->id)
            ->set('description', 'Deskripsi yang cukup panjang')->set('price', 0)->set('thumbnail', $this->gambar());
        // Snapshot tidak terikat pengguna: pengguna lain yang memegangnya mengirim permintaan lanjutan atas namanya sendiri.
        $this->actingAs($this->makeUser('student'));

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('store')));

        $this->assertFalse(Course::where('title', 'Kursus Buatan Siswa')->exists());
        $this->assertSame(['thumbnails/milik-a.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_course_manager_tetap_bekerja_untuk_instruktur_dan_admin_di_permintaan_lanjutan(): void
    {
        [$a, , $kursusA] = $this->adegan();

        Livewire::actingAs($a)->test(CourseManager::class)->call('edit', $kursusA->id)
            ->set('description', 'Deskripsi yang diperbarui pemilik')->call('store')->assertHasNoErrors();
        $this->assertSame('Deskripsi yang diperbarui pemilik', $kursusA->fresh()->description);

        Livewire::actingAs($this->makeUser('admin'))->test(CourseManager::class)->call('edit', $kursusA->id)
            ->set('description', 'Deskripsi yang diperbarui admin')->call('store')->assertHasNoErrors();
        $this->assertSame('Deskripsi yang diperbarui admin', $kursusA->fresh()->description);
    }

    // ------------------------------------------------------------------ CourseEdit

    public function test_course_edit_pemilik_lama_ditolak_setelah_kepemilikan_dipindah_tanpa_efek_samping(): void
    {
        [$a, $b, $kursusA] = $this->adegan();
        $komponen = Livewire::actingAs($a)->test(CourseEdit::class, ['course' => $kursusA])
            ->set('title', 'Diubah Pemilik Lama')->set('thumbnail', $this->gambar());
        // Admin memindahkan kursus A ke instruktur B sesudah tab A terbuka.
        $kursusA->forceFill(['instructor_id' => $b->id])->save();

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('update')));

        $this->assertSame('Kursus Milik A', $kursusA->fresh()->title);
        $this->assertSame('thumbnails/milik-a.jpg', $kursusA->fresh()->thumbnail);
        // Tidak ada unggahan yang tersimpan dan berkas lama tidak terhapus.
        $this->assertSame(['thumbnails/milik-a.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_course_edit_siswa_dengan_snapshot_orang_lain_ditolak(): void
    {
        [$a, , $kursusA] = $this->adegan();
        $komponen = Livewire::actingAs($a)->test(CourseEdit::class, ['course' => $kursusA])
            ->set('title', 'Diubah Siswa')->set('thumbnail', $this->gambar());
        $this->actingAs($this->makeUser('student'));

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('update')));

        $this->assertSame('Kursus Milik A', $kursusA->fresh()->title);
        $this->assertSame(['thumbnails/milik-a.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_course_edit_tetap_bekerja_untuk_pemilik_dan_admin_di_permintaan_lanjutan(): void
    {
        [$a, , $kursusA] = $this->adegan();

        Livewire::actingAs($a)->test(CourseEdit::class, ['course' => $kursusA])
            ->set('description', 'Deskripsi yang diperbarui pemilik')->set('thumbnail', $this->gambar())
            ->call('update')->assertHasNoErrors();
        $this->assertSame('Deskripsi yang diperbarui pemilik', $kursusA->fresh()->description);
        Storage::disk('public')->assertMissing('thumbnails/milik-a.jpg');

        Livewire::actingAs($this->makeUser('admin'))->test(CourseEdit::class, ['course' => $kursusA->fresh()])
            ->set('description', 'Deskripsi yang diperbarui admin')->call('update')->assertHasNoErrors();
        $this->assertSame('Deskripsi yang diperbarui admin', $kursusA->fresh()->description);
    }
}
