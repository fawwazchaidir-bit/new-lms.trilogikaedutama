<?php

namespace Tests\Feature\Kewenangan;

use App\Livewire\Admin\CategoryManager;
use App\Livewire\Admin\CourseManager;
use App\Models\Category;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-13a, perbaikan atas temuan tinjauan (matriks, bypass, UI). Semua tes di sini ditulis lebih dulu dan gagal sebelum perbaikan.
 *
 *  - Id kursus tak ada di daftar kursus: instruktur selalu 403 (sama dengan kursus orang lain, tidak ada beda 403/404 yang
 *    membocorkan id kursus draf), admin mendapat toast "tidak ditemukan" (klik ganda atau admin lain sudah menghapus), bukan 404.
 *  - Teks "Pengaturan lengkap" tidak menjanjikan pengaturan khusus admin kepada instruktur.
 *  - Pesan alur hapus kursus dan kategori berbahasa Indonesia.
 */
class PerbaikanTinjauanKewenanganTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    private const ID_TAK_ADA = 987654;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAktor();
    }

    /** Aksi daftar kursus yang menerima id dari klien, dengan parameter pembantu. @return array<string, array{0: string}> */
    public static function aksiBerid(): array
    {
        return [
            'edit' => ['edit'],
            'delete' => ['delete'],
            'toggleStatus' => ['toggleStatus'],
            'viewStudents' => ['viewStudents'],
        ];
    }

    #[DataProvider('aksiBerid')]
    public function test_non_admin_mendapat_403_untuk_id_ada_orang_lain_maupun_tidak_ada(string $aksi): void
    {
        $milikLain = $this->makeCourse($this->lain, ['title' => 'Milik Instruktur Lain', 'slug' => 'milik-instruktur-lain']);

        foreach ([$this->lain, $this->pemilik, $this->peserta] as $pelaku) {
            // pemilik atas kursus miliknya sendiri BOLEH untuk edit dan viewStudents, jadi uji hanya id orang lain dan id tak ada
            foreach ([self::ID_TAK_ADA, $milikLain->id, 'bukan-angka', ['x']] as $id) {
                if ($pelaku->is($this->lain) && $id === $milikLain->id) {
                    continue; // kursus milik instruktur ini sendiri
                }

                $komponen = Livewire::actingAs($this->admin)->test(CourseManager::class);
                $this->bertindakSebagai($pelaku);

                $this->assertSame(
                    403,
                    $this->statusOf(fn () => $komponen->call($aksi, $id)),
                    "{$aksi}: ".($pelaku->is($this->peserta) ? 'peserta' : 'instruktur').' id '.json_encode($id)
                );
            }
        }

        $this->assertSame('draft', $this->kursus->fresh()->status);
        $this->assertTrue(Course::whereKey($milikLain->id)->exists());
    }

    #[DataProvider('aksiBerid')]
    public function test_admin_pada_id_tak_ada_mendapat_toast_tanpa_galat_dan_tanpa_efek_samping(string $aksi): void
    {
        $sebelum = $this->hitungBaris();

        foreach ([self::ID_TAK_ADA, 'bukan-angka', ['x'], 0, -1] as $id) {
            $komponen = Livewire::actingAs($this->admin)->test(CourseManager::class);

            $this->assertSame(200, $this->statusOf(fn () => $komponen->call($aksi, $id)), "{$aksi}: id ".json_encode($id));

            $komponen->assertDispatched('toast', type: 'error', message: 'Kursus tidak ditemukan. Mungkin sudah dihapus; muat ulang halaman.')
                ->assertSet('isOpen', false)
                ->assertSet('showStudentsModal', false);
        }

        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public function test_admin_menghapus_kursus_dua_kali_kedua_kalinya_hanya_toast(): void
    {
        $kosong = $this->makeCourse(null, ['title' => 'Kursus Kosong Dua Kali', 'slug' => 'kursus-kosong-dua-kali']);

        $pertama = Livewire::actingAs($this->admin)->test(CourseManager::class)->call('delete', $kosong->id);
        $this->assertFalse(Course::whereKey($kosong->id)->exists());
        $pertama->assertSee('Kursus berhasil dihapus.');

        $kedua = Livewire::actingAs($this->admin)->test(CourseManager::class);
        $this->assertSame(200, $this->statusOf(fn () => $kedua->call('delete', $kosong->id)));
        $kedua->assertDispatched('toast', type: 'error');
    }

    public function test_pemilik_tetap_bisa_edit_dan_melihat_peserta_kursus_miliknya(): void
    {
        $peserta = $this->makeUser('student');
        $this->enroll($peserta, $this->kursus);

        Livewire::actingAs($this->pemilik)->test(CourseManager::class)
            ->call('edit', $this->kursus->id)->assertSet('isOpen', true)->assertSet('courseId', $this->kursus->id)
            ->call('closeModal')
            ->call('viewStudents', $this->kursus->id)->assertSet('showStudentsModal', true);
    }

    public function test_tautan_pengaturan_lengkap_tidak_menjanjikan_pengaturan_admin_kepada_instruktur(): void
    {
        $instruktur = Livewire::actingAs($this->pemilik)->test(CourseManager::class)
            ->assertSeeHtml('data-testid="course-full-settings"')
            ->assertDontSee('masa akses, e-learning, sertifikasi, konten program')
            ->call('edit', $this->kursus->id)
            ->assertSeeHtml('data-testid="course-modal-full-settings"')
            ->assertDontSee('sertifikasi BNSP')
            ->assertDontSee('e-learning mandiri')
            ->assertSee('usulan harga');

        $admin = Livewire::actingAs($this->admin)->test(CourseManager::class)
            ->assertSee('masa akses, e-learning, sertifikasi, konten program')
            ->call('edit', $this->kursus->id)
            ->assertSee('sertifikasi BNSP')
            ->assertSee('e-learning mandiri');

        $this->assertNotNull($instruktur);
        $this->assertNotNull($admin);
    }

    public function test_konfirmasi_hapus_kursus_dan_kategori_berbahasa_indonesia(): void
    {
        Livewire::actingAs($this->admin)->test(CourseManager::class)
            ->assertSeeHtml("confirm('Hapus kursus ini secara permanen?")
            ->assertDontSeeHtml('Hapus course');

        Category::factory()->create(['name' => 'Kategori Uji Teks']);

        Livewire::actingAs($this->admin)->test(CategoryManager::class)
            ->assertSeeHtml("confirm('Hapus kategori ini?")
            ->assertDontSeeHtml('Delete this category');
    }
}
