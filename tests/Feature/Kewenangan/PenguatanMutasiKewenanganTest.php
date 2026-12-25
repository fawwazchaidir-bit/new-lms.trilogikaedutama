<?php

namespace Tests\Feature\Kewenangan;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\CourseManager;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\LessonSubmissionManager;
use App\Models\Course;
use App\Support\Kewenangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L-13a: penguat dari audit mutasi. Penjaga produksi dirusak satu per satu di salinan (45 mutan); delapan selamat dari tes
 * L-13a awal dan empat hanya terbunuh tes lama. Setiap tes di sini menutup satu mutan itu (nomor M.. di docblock tiap tes), dan
 * lulus pada kode asli. Tes ini tidak mengubah perilaku apa pun; ia mengunci kontrak yang sebelumnya tidak dijaga tes baru.
 */
class PenguatanMutasiKewenanganTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->siapkanAktor();
    }

    /** M18: hapus yang DITOLAK tidak boleh menyentuh berkas apa pun milik kursus (flyer dan gambar program, thumbnail). */
    public function test_hapus_ditolak_tidak_membersihkan_berkas_kursus(): void
    {
        $kursus = $this->makeCourse($this->pemilik, ['title' => 'Kursus Berpeserta', 'slug' => 'kursus-berpeserta', 'thumbnail' => 'thumbnails/utuh.jpg']);
        Storage::disk('public')->put('thumbnails/utuh.jpg', 'ISI');
        Storage::disk('public')->put("program/{$kursus->id}/flyer/a.webp", 'WEBP');
        Storage::disk('public')->put("program/{$kursus->id}/foto.jpg", 'FOTO');
        $this->enroll($this->peserta, $kursus, 'active');

        Livewire::actingAs($this->admin)->test(CourseManager::class)->call('delete', $kursus->id)->assertDispatched('toast');

        $this->assertTrue(Course::whereKey($kursus->id)->exists());
        Storage::disk('public')->assertExists('thumbnails/utuh.jpg');
        Storage::disk('public')->assertExists("program/{$kursus->id}/flyer/a.webp");
        Storage::disk('public')->assertExists("program/{$kursus->id}/foto.jpg");
    }

    /** M22: toggleStatus oleh non-admin selalu 403, juga untuk id yang tidak ada (tanpa beda 403/404 yang membocorkan id). */
    public function test_toggle_status_non_admin_403_untuk_id_ada_maupun_tidak_ada(): void
    {
        foreach ([987654, $this->kursus->id] as $id) {
            foreach ([$this->pemilik, $this->lain, $this->peserta] as $pelaku) {
                $komponen = Livewire::actingAs($this->admin)->test(CourseManager::class);
                $this->bertindakSebagai($pelaku);

                $this->assertSame(403, $this->statusOf(fn () => $komponen->call('toggleStatus', $id)), "id {$id}");
            }
        }

        $this->assertSame('draft', $this->kursus->fresh()->status);
    }

    /** M23: instruktur menyimpan kursus BARU: 403 sebelum validasi (judul kembar dan isian tidak valid tidak bocor sebagai galat validasi). */
    public function test_store_kursus_baru_oleh_instruktur_403_sebelum_validasi(): void
    {
        $komponen = Livewire::actingAs($this->admin)->test(CourseManager::class)->call('create')
            ->set('title', 'Kursus Matriks') // sudah dipakai $this->kursus: aturan unique akan gagal bila validasi berjalan lebih dulu
            ->set('description', 'pendek');
        $this->bertindakSebagai($this->pemilik);

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('store')));
        $this->assertSame(1, Course::where('title', 'Kursus Matriks')->count());
    }

    /** M25, M26: pemilik tidak bisa mengubah status tayang, harga kursus terbit, atau instruktur lewat CourseManager::store. */
    public function test_store_pemilik_tidak_mengubah_status_harga_terbit_dan_instruktur(): void
    {
        $terbit = $this->makeCourse($this->pemilik, ['title' => 'Kursus Terbit CM', 'slug' => 'kursus-terbit-cm', 'status' => 'published', 'price' => 500000]);

        $komponen = Livewire::actingAs($this->pemilik)->test(CourseManager::class)->call('edit', $terbit->id)
            ->set('description', 'Deskripsi sah yang diubah pemilik')
            ->set('status', 'draft')->set('price', 1)->set('instructor_id', $this->lain->id)
            ->call('store')->assertHasNoErrors();

        $terbit = $terbit->fresh();
        $this->assertSame('Deskripsi sah yang diubah pemilik', $terbit->description);
        $this->assertSame('published', $terbit->status);
        $this->assertSame(500000, (int) $terbit->price);
        $this->assertSame($this->pemilik->id, (int) $terbit->instructor_id);

        // Kursus draf: pemilik boleh mengusulkan harga tetapi tidak boleh menerbitkan.
        Livewire::actingAs($this->pemilik)->test(CourseManager::class)->call('edit', $this->kursus->id)
            ->set('status', 'published')->set('price', 250000)->call('store')->assertHasNoErrors();
        $this->assertSame('draft', $this->kursus->fresh()->status);
        $this->assertSame(250000, (int) $this->kursus->fresh()->price);
    }

    /** M34, M35: kursus yang dikelola dikunci dari klien di komponen kurikulum dan tugas pelajaran. */
    public function test_properti_course_terkunci_di_kurikulum_dan_tugas_pelajaran(): void
    {
        $lain = $this->makeCourse($this->lain, ['title' => 'Kursus Lain', 'slug' => 'kursus-lain']);

        foreach ([CourseCurriculum::class, LessonSubmissionManager::class] as $kelas) {
            $komponen = Livewire::actingAs($this->pemilik)->test($kelas, ['course' => $this->kursus]);

            $this->assertFalse($this->tamper($komponen, 'course', $lain->id), "{$kelas}::\$course seharusnya #[Locked]");
        }
    }

    /** M39: dasbor instruktur hanya menghitung dan menampilkan kursus miliknya. */
    public function test_dasbor_instruktur_hanya_memuat_kursus_dan_peserta_miliknya(): void
    {
        $milikLain = $this->makeCourse($this->lain, ['title' => 'Kursus Orang Lain Dasbor', 'slug' => 'kursus-orang-lain-dasbor']);
        $pesertaLain = $this->makeUser('student');
        $pesertaLain->forceFill(['name' => 'Peserta Milik Instruktur Lain'])->save();
        $this->enroll($pesertaLain, $milikLain);

        $dasbor = Livewire::actingAs($this->pemilik)->test(Dashboard::class)
            ->assertDontSee('Kursus Orang Lain Dasbor')
            ->assertDontSee('Peserta Milik Instruktur Lain')
            ->assertSee('Kursus Matriks');

        $stats = $dasbor->viewData('stats');
        $this->assertSame(1, $stats['courses'], 'hanya kursus miliknya');
        $this->assertSame(0, $stats['enrollments'], 'pendaftaran kursus orang lain tidak dihitung');
        $this->assertNull($stats['revenue']);
    }

    /** M44: modal Kursus: pilihan Instruktur hanya dirender untuk pemegang kursus.atur-harga (admin). */
    public function test_modal_kursus_memuat_pilihan_instruktur_hanya_untuk_admin(): void
    {
        Livewire::actingAs($this->pemilik)->test(CourseManager::class)->call('edit', $this->kursus->id)
            ->assertDontSeeHtml('wire:model="instructor_id"');

        Livewire::actingAs($this->admin)->test(CourseManager::class)->call('edit', $this->kursus->id)
            ->assertSeeHtml('wire:model="instructor_id"');
    }

    /** M43: CourseEdit: kolom keputusan admin tidak dirender bagi instruktur pemilik (hanya admin). */
    public function test_course_edit_tidak_merender_kolom_admin_bagi_instruktur(): void
    {
        Livewire::actingAs($this->pemilik)->test(CourseEdit::class, ['course' => $this->kursus])
            ->assertDontSeeHtml('id="masa-akses"')
            ->assertDontSeeHtml('wire:model="fms_product_code"')
            ->assertDontSeeHtml('wire:model="status"');

        Livewire::actingAs($this->admin)->test(CourseEdit::class, ['course' => $this->kursus])
            ->assertSeeHtml('id="masa-akses"')
            ->assertSeeHtml('wire:model="fms_product_code"')
            ->assertSeeHtml('wire:model="status"');
    }

    /** M08: tamu (null) ditolak tanpa galat di SETIAP Gate (nama Indonesia dan metode policy) dan di setiap helper peran. */
    public function test_tamu_null_ditolak_tanpa_galat_di_setiap_gate_dan_helper_peran(): void
    {
        $tamu = Gate::forUser(null);

        foreach (array_keys(Kewenangan::daftarGate()) as $nama) {
            $this->assertFalse($tamu->allows($nama, $this->kursus), "{$nama} untuk tamu");
            $this->assertFalse($tamu->allows($nama), "{$nama} (tanpa model) untuk tamu");
        }

        foreach (['create', 'update', 'delete', 'proposePrice', 'setPricing', 'manageContent', 'grade'] as $metode) {
            $this->assertFalse($tamu->allows($metode, $this->kursus), "metode policy {$metode} untuk tamu");
        }

        $this->assertFalse(Kewenangan::admin(null));
        $this->assertFalse(Kewenangan::instruktur(null));
        $this->assertFalse(Kewenangan::stafPanel(null));
        $this->assertFalse(Kewenangan::pemilikKursus(null, $this->kursus));
        $this->assertFalse(Kewenangan::punyaPeran(null, 'admin', 'instructor'));
    }

    /** M31: rute kategori memuat sendiri Gate kategori.kelola (lapis rute), bukan hanya penjaga komponen. */
    public function test_rute_kategori_dan_rute_admin_saja_memuat_gate_di_middleware(): void
    {
        $peta = [
            'admin.categories.index' => 'can:kategori.kelola',
            'admin.courses.edit' => 'can:kursus.ubah-info,course',
            'admin.courses.curriculum' => 'can:kursus.kelola-isi,course',
            'admin.courses.grades' => 'can:kursus.nilai-peserta,course',
            'admin.dashboard' => 'can:panel.masuk',
        ];

        foreach ($peta as $nama => $middleware) {
            $this->assertContains($middleware, Route::getRoutes()->getByName($nama)->gatherMiddleware(), "{$nama} memuat {$middleware}");
        }

        $this->assertNotContains('can:panel.masuk', Route::getRoutes()->getByName('admin.categories.index')->gatherMiddleware(), 'kategori bukan rute staf panel');
    }
}
