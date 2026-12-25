<?php

namespace Tests\Feature\Kewenangan;

use App\Livewire\Admin\CategoryManager;
use App\Models\Category;
use App\Models\Course;
use App\Support\HapusKategoriAman;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * N6 (L-13b, permintaan pemilik atas audit #66): kategori yang masih dipakai kursus (status APA PUN) tidak bisa dihapus.
 * Pesan penolakan persis: "Kategori ini masih dipakai {n} kursus. Pindahkan kursusnya ke kategori lain dulu." ({n} = jumlah
 * kursus). Penolakan tanpa efek samping: kategori dan kursus utuh. Kategori kosong tetap bisa dihapus.
 *
 * Sebelumnya (usulan N6 di L-13a) CategoryManager::delete menghapus kategori apa adanya dan courses.category_id menjadi NULL (FK SET NULL):
 * kursus diam-diam kehilangan kategorinya.
 */
class HapusKategoriDipakaiTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    private Category $kategori;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAktor();
        $this->kategori = Category::factory()->create(['name' => 'Kategori Dipakai', 'slug' => 'kategori-dipakai']);
    }

    /** Pesan resmi, ditulis ulang di sini (bukan dari konstanta aplikasi) supaya perubahan kata diam-diam memutus tes. */
    private function pesan(int $n): string
    {
        return 'Kategori ini masih dipakai '.$n.' kursus. Pindahkan kursusnya ke kategori lain dulu.';
    }

    /** @return list<Course> $n kursus dalam kategori, berganti status dan pemilik. */
    private function isiKategori(Category $kategori, int $n): array
    {
        $kursus = [];

        for ($i = 0; $i < $n; $i++) {
            $kursus[] = $this->makeCourse($i % 2 === 0 ? $this->pemilik : $this->lain, [
                'category_id' => $kategori->id,
                'status' => $i % 2 === 0 ? 'draft' : 'published',
            ]);
        }

        return $kursus;
    }

    /** @return array<string, array{0: int}> */
    public static function jumlah(): array
    {
        return ['satu kursus' => [1], 'dua kursus' => [2], 'tiga kursus campuran' => [3], 'dua belas kursus' => [12]];
    }

    #[DataProvider('jumlah')]
    public function test_kategori_yang_dipakai_ditolak_dengan_pesan_persis_dan_tanpa_efek_samping(int $n): void
    {
        $kursus = $this->isiKategori($this->kategori, $n);
        Cache::put('categories', 'daftar-lama', 3600);
        $sebelum = $this->hitungBaris();

        Livewire::actingAs($this->admin)->test(CategoryManager::class)
            ->call('delete', $this->kategori->id)
            ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'error' && $p['message'] === $this->pesan($n))
            ->assertDontSee('Category Deleted Successfully.');

        $this->assertTrue(Category::whereKey($this->kategori->id)->exists(), 'kategori utuh');
        $this->assertSame($sebelum, $this->hitungBaris(), 'tidak ada baris yang berubah');
        $this->assertSame('daftar-lama', Cache::get('categories'), 'cache kategori tidak dilupakan oleh penolakan');

        foreach ($kursus as $k) {
            $this->assertSame($this->kategori->id, $k->fresh()->category_id, "kursus {$k->id} ({$k->status}) tetap berkategori");
        }
    }

    public function test_kategori_yang_dipakai_tetap_tampil_di_daftar_sesudah_penolakan(): void
    {
        $this->isiKategori($this->kategori, 1);

        Livewire::actingAs($this->admin)->test(CategoryManager::class)
            ->call('delete', $this->kategori->id)
            ->assertSee('Kategori Dipakai');
    }

    public function test_hanya_kursus_yang_masuk_hitungan_kategori_lain_tidak(): void
    {
        $lain = Category::factory()->create(['name' => 'Kategori Lain', 'slug' => 'kategori-lain']);
        $this->isiKategori($lain, 5);
        $this->isiKategori($this->kategori, 2);

        Livewire::actingAs($this->admin)->test(CategoryManager::class)
            ->call('delete', $this->kategori->id)
            ->assertDispatched('toast', fn (string $e, array $p) => $p['message'] === $this->pesan(2));
    }

    public function test_kategori_kosong_terhapus_dan_cache_dilupakan(): void
    {
        Cache::put('categories', 'daftar-lama', 3600);

        Livewire::actingAs($this->admin)->test(CategoryManager::class)
            ->call('delete', $this->kategori->id)
            ->assertNotDispatched('toast')
            ->assertSee('Category Deleted Successfully.');

        $this->assertFalse(Category::whereKey($this->kategori->id)->exists());
        $this->assertFalse(Cache::has('categories'), 'cache kategori dilupakan sesudah hapus');
    }

    public function test_cache_dilupakan_sesudah_commit_bukan_hanya_oleh_event_model(): void
    {
        // Event model `deleted` melupakan cache SEBELUM transaksi selesai; pembaca lain di jendela itu dapat mengisinya lagi dengan
        // daftar lama. Pendengar ini meniru pembaca itu (berjalan sesudah pendengar bawaan model) dan dimatikan di akhir tes supaya
        // tidak memengaruhi tes lain dalam proses yang sama.
        // Cache harus berisi dulu: pendengar bawaan model mengembalikan hasil Cache::forget (false bila kunci tidak ada), dan pendengar
        // yang mengembalikan false menghentikan pendengar sesudahnya.
        Cache::put('categories', 'daftar-lama', 3600);
        $aktif = true;
        Category::deleted(function () use (&$aktif) {
            if ($aktif) {
                Cache::put('categories', 'diisi-ulang-pembaca-lain', 3600);
            }
        });

        try {
            $this->assertNull(HapusKategoriAman::hapus($this->kategori->id));
            $this->assertFalse(Cache::has('categories'), 'cache harus dilupakan SESUDAH transaksi, bukan hanya oleh event model');
        } finally {
            $aktif = false;
        }
    }

    public function test_kategori_yang_kursusnya_sudah_dipindah_ke_kategori_lain_terhapus(): void
    {
        $tujuan = Category::factory()->create(['name' => 'Kategori Tujuan', 'slug' => 'kategori-tujuan']);
        $kursus = $this->isiKategori($this->kategori, 3);

        Course::whereIn('id', array_map(fn ($k) => $k->id, $kursus))->update(['category_id' => $tujuan->id]);

        Livewire::actingAs($this->admin)->test(CategoryManager::class)->call('delete', $this->kategori->id)->assertNotDispatched('toast');

        $this->assertFalse(Category::whereKey($this->kategori->id)->exists());

        foreach ($kursus as $k) {
            $this->assertSame($tujuan->id, $k->fresh()->category_id, 'kursus tetap berkategori (kategori tujuan)');
        }
    }

    public function test_hitungan_dibaca_di_server_saat_hapus_bukan_dari_tampilan_yang_usang(): void
    {
        // Admin membuka daftar saat kategori masih kosong; sebelum ia menekan hapus, kursus baru masuk ke kategori itu.
        $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class)->assertSee('Kategori Dipakai');
        $this->isiKategori($this->kategori, 1);

        $komponen->call('delete', $this->kategori->id)->assertDispatched('toast', fn (string $e, array $p) => $p['message'] === $this->pesan(1));

        $this->assertTrue(Category::whereKey($this->kategori->id)->exists());
    }

    public function test_kategori_yang_sudah_terhapus_dijawab_404_pada_klik_ganda(): void
    {
        $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class);
        $komponen->call('delete', $this->kategori->id);

        $this->assertSame(404, $this->statusOf(fn () => $komponen->call('delete', $this->kategori->id)));
    }

    public function test_hapus_kategori_yang_tidak_ada_tetap_404(): void
    {
        $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class);

        $this->assertSame(404, $this->statusOf(fn () => $komponen->call('delete', 987654)));
        $this->assertSame(404, $this->statusOf(fn () => $komponen->call('delete', 'bukan-angka')));
        $this->assertTrue(Category::whereKey($this->kategori->id)->exists());
    }

    public function test_id_dari_klien_yang_bukan_bilangan_bulat_positif_dijawab_404_dan_tidak_menghapus_apa_pun(): void
    {
        // Larik akan menjadi whereIn (menghapus baris pertama yang cocok), dan bool/desimal/nol/negatif tidak boleh dianggap id.
        $kedua = Category::factory()->create();
        $sebelum = $this->hitungBaris();

        foreach ([[$this->kategori->id, $kedua->id], [$this->kategori->id], true, 1.5, 0, -1, '0', '-1', '1.5', ' '.$this->kategori->id, $this->kategori->id.' OR 1=1', '', null] as $id) {
            $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class);

            $this->assertSame(404, $this->statusOf(fn () => $komponen->call('delete', $id)), 'id '.json_encode($id));
        }

        $this->assertSame($sebelum, $this->hitungBaris());
        $this->assertTrue(Category::whereKey($this->kategori->id)->exists());
        $this->assertTrue(Category::whereKey($kedua->id)->exists());
    }

    /**
     * Temuan tinjauan F1 (nit): `$` tanpa penanda D di PCRE juga cocok SEBELUM newline terakhir, sehingga "<id>\n" lolos validasi dan
     * (karena MariaDB dan MySQL 8 mengoersi teks itu ke angka saat membandingkan kunci) menghapus kategori. Klaim validasinya "teks yang
     * SELURUHNYA angka", jadi akhiran newline harus 404 dan tidak menghapus apa pun.
     */
    public function test_id_teks_berakhiran_newline_dijawab_404_dan_tidak_menghapus_kategori(): void
    {
        $sebelum = $this->hitungBaris();

        foreach ([$this->kategori->id."\n", $this->kategori->id."\n\n", $this->kategori->id."\r\n", "\n".$this->kategori->id, $this->kategori->id." \n"] as $id) {
            $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class);

            $this->assertSame(404, $this->statusOf(fn () => $komponen->call('delete', $id)), 'id '.json_encode($id));
        }

        $this->assertTrue(Category::whereKey($this->kategori->id)->exists(), 'kategori kosong tidak boleh terhapus oleh id berakhiran newline');
        $this->assertSame($sebelum, $this->hitungBaris());

        // Pemanggilan langsung ke layanan: sama, dan tanpa efek samping pada cache.
        Cache::put('categories', 'daftar-lama', 3600);

        try {
            HapusKategoriAman::hapus($this->kategori->id."\n");
            $this->fail('id berakhiran newline harus ditolak sebagai tidak ada');
        } catch (ModelNotFoundException) {
            // seperti yang diminta
        }

        $this->assertSame('daftar-lama', Cache::get('categories'));
        $this->assertTrue(Category::whereKey($this->kategori->id)->exists());
    }

    public function test_id_berupa_teks_angka_tetap_dikenali(): void
    {
        Livewire::actingAs($this->admin)->test(CategoryManager::class)->call('delete', (string) $this->kategori->id);

        $this->assertFalse(Category::whereKey($this->kategori->id)->exists());
    }

    // ------------------------------------------------------------------ yang tidak berwenang: 403 SEBELUM menghitung

    /** @return array<string, array{0: string}> */
    public static function pelakuDitolak(): array
    {
        return ['peserta' => ['peserta'], 'instruktur pemilik' => ['instruktur_pemilik'], 'instruktur lain' => ['instruktur_lain']];
    }

    #[DataProvider('pelakuDitolak')]
    public function test_non_admin_ditolak_403_sebelum_menghitung_dan_tanpa_membocorkan_jumlah(string $kunci): void
    {
        $this->isiKategori($this->kategori, 3);
        $komponen = Livewire::actingAs($this->admin)->test(CategoryManager::class);
        $sebelum = $this->hitungBaris();

        $this->bertindakSebagai($this->aktorUntuk($kunci));
        $kueri = [];
        DB::listen(function ($q) use (&$kueri) {
            $kueri[] = $q->sql;
        });

        $this->assertSame(403, $this->statusOf(fn () => $komponen->call('delete', $this->kategori->id)));

        $this->assertSame([], array_values(array_filter($kueri, fn ($sql) => str_contains($sql, 'courses') || str_contains($sql, 'categories'))), 'pemeriksaan kewenangan mendahului semua kueri kursus dan kategori');
        $this->assertSame($sebelum, $this->hitungBaris());
        $this->assertTrue(Category::whereKey($this->kategori->id)->exists());
    }

    public function test_replay_snapshot_nyata_oleh_non_admin_ditolak_403_dan_data_utuh(): void
    {
        $this->isiKategori($this->kategori, 2);
        $snapshot = $this->snapshotDariHalaman($this->admin, 'admin.categories.index', [], 'admin.category-manager');
        $sebelum = $this->hitungBaris();

        foreach ([$this->peserta, $this->pemilik, $this->lain] as $pengguna) {
            $respons = $this->kirimLivewire($pengguna, $snapshot, 'delete', [$this->kategori->id])->assertForbidden();
            $this->assertStringNotContainsString('masih dipakai', (string) $respons->getContent(), 'jumlah kursus tidak bocor di pesan galat');
        }

        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public function test_replay_snapshot_nyata_oleh_admin_ditolak_dengan_efek_toast_dan_data_utuh(): void
    {
        $this->isiKategori($this->kategori, 2);
        $snapshot = $this->snapshotDariHalaman($this->admin, 'admin.categories.index', [], 'admin.category-manager');
        $sebelum = $this->hitungBaris();

        $respons = $this->kirimLivewire($this->admin, $snapshot, 'delete', [$this->kategori->id])->assertOk();

        $this->assertStringContainsString('masih dipakai 2 kursus', (string) $respons->getContent());
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    // ------------------------------------------------------------------ urutan kueri dan lapisan layanan

    public function test_baris_kategori_dikunci_dalam_transaksi_sebelum_kursus_dihitung(): void
    {
        $this->isiKategori($this->kategori, 1);
        $dasar = DB::transactionLevel();
        $catatan = [];
        DB::listen(function ($q) use (&$catatan) {
            $catatan[] = [strtolower($q->sql), DB::transactionLevel()];
        });

        HapusKategoriAman::hapus($this->kategori->id);

        $kunci = $hitung = null;

        foreach ($catatan as $i => [$sql, $tingkat]) {
            if ($kunci === null && str_contains($sql, 'from `categories`') && str_contains($sql, 'for update')) {
                $kunci = $i;
                $this->assertGreaterThan($dasar, $tingkat, 'kunci baris kategori diambil di dalam transaksi layanan');
            }

            if ($hitung === null && str_contains($sql, 'count(*)') && str_contains($sql, 'from `courses`')) {
                $hitung = $i;
                $this->assertGreaterThan($dasar, $tingkat, 'kursus dihitung di dalam transaksi layanan');
            }
        }

        $this->assertNotNull($kunci, 'select ... for update pada categories');
        $this->assertNotNull($hitung, 'hitung kursus per kategori');
        $this->assertLessThan($hitung, $kunci, 'kunci diambil SEBELUM kursus dihitung (menutup balapan dengan kursus yang baru masuk)');
    }

    public function test_layanan_langsung_mengembalikan_null_atau_pesan(): void
    {
        $this->isiKategori($this->kategori, 3);
        $kosong = Category::factory()->create();

        $this->assertSame($this->pesan(3), HapusKategoriAman::hapus($this->kategori->id));
        $this->assertTrue(Category::whereKey($this->kategori->id)->exists());

        $this->assertNull(HapusKategoriAman::hapus($kosong->id));
        $this->assertFalse(Category::whereKey($kosong->id)->exists());

        $this->expectException(ModelNotFoundException::class);
        HapusKategoriAman::hapus(987654);
    }

    public function test_pesan_resmi_bilangan_polos_tanpa_pemisah_ribuan(): void
    {
        $this->assertSame('Kategori ini masih dipakai 1 kursus. Pindahkan kursusnya ke kategori lain dulu.', HapusKategoriAman::pesanDipakai(1));
        $this->assertSame('Kategori ini masih dipakai 1200 kursus. Pindahkan kursusnya ke kategori lain dulu.', HapusKategoriAman::pesanDipakai(1200));
    }

    // ------------------------------------------------------------------ definisi "dipakai" terkunci pada skema

    public function test_satu_satunya_rujukan_ke_kategori_adalah_kursus_dan_kursus_tanpa_soft_delete(): void
    {
        // Definisi "dipakai" = ada baris courses dengan category_id itu (status apa pun). Tabel baru yang merujuk categories memutus tes
        // ini sampai ditinjau: hitungan di HapusKategoriAman harus ikut menghitungnya.
        $fk = DB::select(
            'select table_name as t, column_name as c from information_schema.key_column_usage where table_schema = database() and referenced_table_name = ?',
            ['categories']
        );
        $this->assertSame([['courses', 'category_id']], array_map(fn ($b) => [$b->t, $b->c], $fk));

        // Kolom category_id tanpa FK juga dihitung: satu-satunya selain courses adalah help_articles, yang merujuk help_categories
        // (tabel lain, bukan categories) sehingga tidak ikut menentukan apakah sebuah kategori "dipakai".
        $kolom = DB::select(
            "select c.table_name as t, k.referenced_table_name as r from information_schema.columns c
             left join information_schema.key_column_usage k on k.table_schema = c.table_schema and k.table_name = c.table_name and k.column_name = c.column_name
             where c.table_schema = database() and c.column_name = 'category_id' order by c.table_name"
        );
        $this->assertSame([['courses', 'categories'], ['help_articles', 'help_categories']], array_map(fn ($b) => [$b->t, $b->r], $kolom));

        $this->assertNotContains(SoftDeletes::class, class_uses_recursive(Course::class), 'Course tidak memakai SoftDeletes: hitungan kursus = baris courses');
        $this->assertFalse(Schema::hasColumn('courses', 'deleted_at'));
    }

    public function test_tampilan_tetap_meminta_konfirmasi_sebelum_menghapus(): void
    {
        $this->assertStringContainsString("confirm('Hapus kategori ini?')", file_get_contents(resource_path('views/livewire/admin/category-manager.blade.php')));
    }
}
