<?php

namespace Tests\Feature\Kewenangan;

use App\Livewire\Admin\CategoryManager;
use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\CourseManager;
use App\Models\Category;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-13a (instruksi L-13 butir 3.5 dan 5.3): kategori hanya admin. Terukur sebelum perubahan: CategoryManager tidak punya
 * pemeriksaan apa pun (hanya middleware rute, yang tidak berlaku di /livewire/update), sehingga instruktur DAN peserta yang
 * memegang snapshot menghapus kategori dengan HTTP 200.
 */
class KategoriAdminSajaTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    private Category $kategori;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAktor();
        $this->kategori = Category::factory()->create(['name' => 'Kategori Uji', 'slug' => 'kategori-uji']);
    }

    // ------------------------------------------------------------------ rute

    public function test_rute_kategori_admin_saja(): void
    {
        $this->bertindakSebagai(null)->get(route('admin.categories.index'))->assertRedirect();

        foreach ([$this->peserta, $this->pemilik, $this->lain] as $pengguna) {
            $this->bertindakSebagai($pengguna)->get(route('admin.categories.index'))->assertForbidden();
        }

        $this->bertindakSebagai($this->admin)->get(route('admin.categories.index'))->assertOk()->assertSee('Kategori Uji');
    }

    public function test_komponen_dimuat_langsung_instruktur_peserta_ditolak_403(): void
    {
        foreach ([$this->peserta, $this->pemilik, $this->lain] as $pengguna) {
            Livewire::actingAs($pengguna)->test(CategoryManager::class)->assertForbidden();
        }

        Livewire::actingAs($this->admin)->test(CategoryManager::class)->assertOk();
    }

    // ------------------------------------------------------------------ aksi oleh pemegang snapshot

    /** @return array<string, array{0: string}> */
    public static function pelakuDitolak(): array
    {
        return ['peserta' => ['peserta'], 'instruktur pemilik' => ['instruktur_pemilik'], 'instruktur lain' => ['instruktur_lain']];
    }

    #[DataProvider('pelakuDitolak')]
    public function test_pemegang_snapshot_tidak_bisa_hapus_buat_ubah_kategori(string $kunci): void
    {
        $pelaku = $this->aktorUntuk($kunci);
        $sebelum = $this->hitungBaris();

        // [siapkan oleh pemuat sah (admin), panggil oleh pemegang snapshot]. Isian disiapkan sebelum pengguna diganti: sesudah satu
        // permintaan ditolak (403), komponen uji Livewire tidak bisa dirangkai lagi.
        $aksi = [
            'create' => [fn ($c) => $c, fn ($c) => $c->call('create')],
            'edit' => [fn ($c) => $c, fn ($c) => $c->call('edit', $this->kategori->id)],
            'delete' => [fn ($c) => $c, fn ($c) => $c->call('delete', $this->kategori->id)],
            'store (baru)' => [fn ($c) => $c->set('name', 'Kategori Susupan')->set('description', 'x'), fn ($c) => $c->call('store')],
        ];

        foreach ($aksi as $nama => [$siapkan, $panggil]) {
            $komponen = $siapkan(Livewire::actingAs($this->admin)->test(CategoryManager::class));
            $this->bertindakSebagai($pelaku);

            $this->assertSame(403, $this->statusOf(fn () => $panggil($komponen)), "{$nama} oleh {$kunci}");
        }

        $this->assertTrue(Category::whereKey($this->kategori->id)->exists());
        $this->assertFalse(Category::where('name', 'Kategori Susupan')->exists());
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public function test_pemegang_snapshot_tidak_bisa_menimpa_kategori_yang_sedang_diubah_admin(): void
    {
        // Admin membuka form ubah; pengguna lain memegang snapshot itu lalu menyimpan: judul kategori tidak boleh berubah.
        $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class)->call('edit', $this->kategori->id)->set('name', 'Judul Dibajak');
        $this->bertindakSebagai($this->pemilik);

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('store')));
        $this->assertSame('Kategori Uji', $this->kategori->fresh()->name);
    }

    // ------------------------------------------------------------------ /livewire/update nyata (HTTP)

    public function test_replay_snapshot_nyata_ke_livewire_update_ditolak_403_dan_baris_utuh(): void
    {
        $snapshot = $this->snapshotDariHalaman($this->admin, 'admin.categories.index', [], 'admin.category-manager');
        $sebelum = $this->hitungBaris();

        foreach (['tamu' => null, 'peserta' => $this->peserta, 'instruktur_pemilik' => $this->pemilik, 'instruktur_lain' => $this->lain] as $kunci => $pengguna) {
            $respons = $this->kirimLivewire($pengguna, $snapshot, 'delete', [$this->kategori->id]);

            // Tamu tidak lolos pengamanan rute (302/401/419/403); yang lain 403. Tidak ada yang 200.
            $this->assertNotSame(200, $respons->getStatusCode(), "{$kunci} tidak boleh mendapat 200");
            $this->assertTrue(Category::whereKey($this->kategori->id)->exists(), "kategori utuh setelah replay {$kunci}");
        }

        $this->kirimLivewire($this->peserta, $snapshot, 'delete', [$this->kategori->id])->assertForbidden();
        $this->kirimLivewire($this->pemilik, $snapshot, 'delete', [$this->kategori->id])->assertForbidden();
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    // ------------------------------------------------------------------ admin

    public function test_admin_membuat_mengubah_dan_menghapus_kategori(): void
    {
        $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class)->call('create')
            ->set('name', 'Kategori Baru')->set('description', 'Deskripsi')->call('store')->assertHasNoErrors();

        $baru = Category::where('name', 'Kategori Baru')->firstOrFail();
        $this->assertSame('kategori-baru', $baru->slug);

        $komponen->call('edit', $baru->id)->set('name', 'Kategori Diubah')->call('store')->assertHasNoErrors();
        $this->assertSame('Kategori Diubah', $baru->fresh()->name);
        $this->assertSame(1, Category::where('name', 'Kategori Diubah')->count());

        $komponen->call('delete', $baru->id);
        $this->assertFalse(Category::whereKey($baru->id)->exists());
    }

    public function test_category_id_terkunci_dari_klien_dan_ubah_hanya_lewat_edit(): void
    {
        $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class);

        $this->assertFalse($this->tamper($komponen, 'categoryId', $this->kategori->id), 'categoryId seharusnya #[Locked]');
    }

    public function test_hapus_kategori_yang_tidak_ada_404_bukan_500(): void
    {
        $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class);

        $this->assertSame(404, $this->statusOf(fn () => $komponen->call('delete', 987654)));
    }

    public function test_kursus_yang_kategorinya_dipakai_menolak_hapus_dan_kursus_tetap_berkategori(): void
    {
        // L-13b (N6, diputuskan pemilik atas audit #66): kategori yang masih dipakai kursus tidak bisa dihapus. Tes ini sebelumnya
        // mengunci perilaku L-13a (usulan N6 lama: tanpa penjagaan, FK SET NULL membuat kursus tanpa kategori); perilaku itu SENGAJA
        // dibalik. Asersi pengganti lebih ketat: kursus dan kategori utuh, category_id tidak berubah, pesan persis, tanpa pesan sukses,
        // dan tidak ada baris yang berubah. Cakupan penuh N6 ada di HapusKategoriDipakaiTest.
        $kursus = $this->makeCourse($this->pemilik, ['category_id' => $this->kategori->id]);
        $sebelum = $this->hitungBaris();

        Livewire::actingAs($this->admin)->test(CategoryManager::class)
            ->call('delete', $this->kategori->id)
            ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'error'
                && $p['message'] === 'Kategori ini masih dipakai 1 kursus. Pindahkan kursusnya ke kategori lain dulu.')
            ->assertDontSee('Category Deleted Successfully.');

        $this->assertTrue(Course::whereKey($kursus->id)->exists());
        $this->assertSame($this->kategori->id, $kursus->fresh()->category_id);
        $this->assertTrue(Category::whereKey($this->kategori->id)->exists());
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    // ------------------------------------------------------------------ instruktur tetap bisa MEMILIH kategori di form kursus

    public function test_instruktur_tetap_melihat_daftar_kategori_di_form_kursus(): void
    {
        $kursus = $this->makeCourse($this->pemilik, ['category_id' => $this->kategori->id]);

        Livewire::actingAs($this->pemilik)->test(CourseManager::class)->call('edit', $kursus->id)->assertSee('Kategori Uji');
        Livewire::actingAs($this->pemilik)->test(CourseEdit::class, ['course' => $kursus])->assertSee('Kategori Uji');
    }
}
