<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\BundleManager;
use App\Livewire\Admin\PromoCodeManager;
use App\Models\Bundle;
use App\Models\PromoCode;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Keamanan (pola sama dengan CourseManager, admin saja): BundleManager::store() dan PromoCodeManager::store() menghapus
 * berkas lama berdasarkan $existingThumbnail / $existingImage, properti publik yang bisa diubah klien, dan memakai
 * $bundleId / $promoId mentah dari klien (find() lalu update() pada null = 500; nilai mentah masuk ke aturan unique).
 * Admin saja yang bisa membukanya (BundleManager bahkan tidak dipasang di rute), jadi risikonya lebih rendah, tetapi
 * aturannya sama: berkas yang dihapus hanya yang tercatat di baris database.
 */
class AdminThumbnailTamperBundlePromoTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use TampersWithLivewireState;

    private function gambar(): UploadedFile
    {
        return UploadedFile::fake()->image('baru.jpg', 640, 360);
    }

    /** Dua bundle dengan thumbnail nyata + satu thumbnail kursus yang tidak boleh tersentuh. */
    private function adeganBundle(): array
    {
        Storage::fake('public');
        $admin = $this->makeUser('admin');
        $kursus = [$this->makeCourse(), $this->makeCourse()];
        $bundleA = Bundle::create(['title' => 'Paket Satu', 'slug' => 'paket-satu', 'description' => 'Paket pertama', 'price' => 100000, 'thumbnail' => 'bundle_thumbnails/paket-a.jpg', 'is_active' => true]);
        $bundleB = Bundle::create(['title' => 'Paket Dua', 'slug' => 'paket-dua', 'description' => 'Paket kedua', 'price' => 200000, 'thumbnail' => 'bundle_thumbnails/paket-b.jpg', 'is_active' => true]);
        foreach ([$bundleA, $bundleB] as $bundle) {
            $bundle->courses()->sync([$kursus[0]->id, $kursus[1]->id]);
        }
        Storage::disk('public')->put('bundle_thumbnails/paket-a.jpg', 'ISI-A');
        Storage::disk('public')->put('bundle_thumbnails/paket-b.jpg', 'ISI-B');
        Storage::disk('public')->put('thumbnails/milik-kursus.jpg', 'ISI-KURSUS');

        return [$admin, $bundleA, $bundleB, $kursus];
    }

    private function adeganPromo(): array
    {
        Storage::fake('public');
        $admin = $this->makeUser('admin');
        $promoA = PromoCode::create(['code' => 'PROMOA', 'slug' => 'promo-a', 'name' => 'Promo A', 'value' => 10, 'is_percentage' => true, 'is_active' => true, 'image' => 'promos/promo-a.jpg', 'created_by' => $admin->id]);
        $promoB = PromoCode::create(['code' => 'PROMOB', 'slug' => 'promo-b', 'name' => 'Promo B', 'value' => 20, 'is_percentage' => true, 'is_active' => true, 'image' => 'promos/promo-b.jpg', 'created_by' => $admin->id]);
        Storage::disk('public')->put('promos/promo-a.jpg', 'ISI-A');
        Storage::disk('public')->put('promos/promo-b.jpg', 'ISI-B');
        Storage::disk('public')->put('thumbnails/milik-kursus.jpg', 'ISI-KURSUS');

        return [$admin, $promoA, $promoB];
    }

    public static function korban(): array
    {
        return [
            'thumbnail kursus' => ['thumbnails/milik-kursus.jpg'],
            'flyer halaman program' => ['program/999/flyer/poster.webp'],
        ];
    }

    // ------------------------------------------------------------------ BundleManager

    public static function komponenBundleDanKorban(): array
    {
        $kasus = [];
        foreach (['terkunci (kondisi sebenarnya)' => BundleManager::class, 'tanpa kunci (pertahanan berlapis)' => UnlockedBundleManager::class] as $label => $kelas) {
            foreach (self::korban() as $labelBerkas => [$path]) {
                $kasus["{$label} / {$labelBerkas}"] = [$kelas, $path];
            }
        }

        return $kasus;
    }

    #[DataProvider('komponenBundleDanKorban')]
    public function test_bundle_existing_thumbnail_dari_klien_tidak_menghapus_berkas_orang_lain(string $kelas, string $korban): void
    {
        [$admin, $bundleA] = $this->adeganBundle();
        Storage::disk('public')->put($korban, 'MILIK-ORANG-LAIN');

        $komponen = Livewire::actingAs($admin)->test($kelas)->call('edit', $bundleA->id);
        $this->tamper($komponen, 'existingThumbnail', $korban);
        $komponen->set('thumbnail', $this->gambar())->call('store')->assertHasNoErrors();

        Storage::disk('public')->assertExists($korban);
        Storage::disk('public')->assertExists('thumbnails/milik-kursus.jpg');
        Storage::disk('public')->assertExists('bundle_thumbnails/paket-b.jpg');
        Storage::disk('public')->assertMissing('bundle_thumbnails/paket-a.jpg');
        $baru = $bundleA->fresh()->thumbnail;
        $this->assertStringStartsWith('bundle_thumbnails/', $baru);
        Storage::disk('public')->assertExists($baru);
    }

    public function test_bundle_properti_penentu_baris_dan_berkas_terkunci_dari_browser(): void
    {
        [$admin, $bundleA, $bundleB] = $this->adeganBundle();
        $komponen = Livewire::actingAs($admin)->test(BundleManager::class)->call('edit', $bundleA->id);

        foreach (['bundleId' => $bundleB->id, 'existingThumbnail' => 'bundle_thumbnails/paket-b.jpg'] as $properti => $nilai) {
            $this->assertFalse($this->tamper($komponen, $properti, $nilai), "{$properti} seharusnya #[Locked]");
        }
    }

    public function test_bundle_id_yang_tidak_ada_menjadi_404_bukan_500_dan_tanpa_unggahan(): void
    {
        [$admin, $bundleA] = $this->adeganBundle();
        $komponen = Livewire::actingAs($admin)->test(UnlockedBundleManager::class)->call('edit', $bundleA->id);
        $this->assertTrue($this->tamper($komponen, 'bundleId', 987654));
        $komponen->set('title', 'Paket Gaib')->set('thumbnail', $this->gambar());

        $this->assertSame(404, $this->statusOf(fn () => $komponen->call('store')));

        $this->assertEqualsCanonicalizing(
            ['bundle_thumbnails/paket-a.jpg', 'bundle_thumbnails/paket-b.jpg', 'thumbnails/milik-kursus.jpg'],
            Storage::disk('public')->allFiles(),
        );
        $this->assertSame(2, Bundle::count());
    }

    public function test_bundle_id_bukan_bilangan_bulat_dari_klien_ditolak_sebelum_menyentuh_aturan_unique(): void
    {
        [$admin, $bundleA] = $this->adeganBundle();
        $komponen = Livewire::actingAs($admin)->test(UnlockedBundleManager::class)->call('edit', $bundleA->id);
        // Aturan lama menjadi unique:bundles,title,<id>,id,is_active,0 = hanya cek di antara bundle nonaktif; "Paket Dua"
        // aktif, jadi judul kembar lolos validasi lalu patah di database (slug kembar, 500).
        $this->tamper($komponen, 'bundleId', $bundleA->id.',id,is_active,0');
        $komponen->set('title', 'Paket Dua')->set('thumbnail', $this->gambar());

        $this->assertSame(404, $this->statusOf(fn () => $komponen->call('store')));

        $this->assertSame('Paket Satu', $bundleA->fresh()->title);
        $this->assertSame(1, Bundle::where('title', 'Paket Dua')->count());
        $this->assertEqualsCanonicalizing(
            ['bundle_thumbnails/paket-a.jpg', 'bundle_thumbnails/paket-b.jpg', 'thumbnails/milik-kursus.jpg'],
            Storage::disk('public')->allFiles(),
        );
    }

    public function test_bundle_id_berbentuk_string_angka_tetap_bekerja_dan_aturan_unique_memakai_id_baris(): void
    {
        [$admin, $bundleA] = $this->adeganBundle();
        $komponen = Livewire::actingAs($admin)->test(UnlockedBundleManager::class)->call('edit', $bundleA->id);
        $this->tamper($komponen, 'bundleId', (string) $bundleA->id);
        $komponen->call('store')->assertHasNoErrors();

        Livewire::actingAs($admin)->test(UnlockedBundleManager::class)->call('edit', $bundleA->id)
            ->set('title', 'Paket Dua')->call('store')->assertHasErrors(['title' => 'unique']);
        $this->assertSame('Paket Satu', $bundleA->fresh()->title);
    }

    public function test_bundle_membuat_dan_mengganti_thumbnail_seperti_biasa(): void
    {
        [$admin, $bundleA, , $kursus] = $this->adeganBundle();

        Livewire::actingAs($admin)->test(BundleManager::class)->call('create')
            ->set('title', 'Paket Tiga')->set('description', 'Deskripsi paket tiga')->set('price', 300000)
            ->set('selectedCourses', [$kursus[0]->id, $kursus[1]->id])->set('thumbnail', $this->gambar())
            ->call('store')->assertHasNoErrors();
        $baru = Bundle::where('title', 'Paket Tiga')->firstOrFail();
        $this->assertStringStartsWith('bundle_thumbnails/', $baru->thumbnail);
        Storage::disk('public')->assertExists($baru->thumbnail);

        Livewire::actingAs($admin)->test(BundleManager::class)->call('edit', $bundleA->id)
            ->set('thumbnail', $this->gambar())->call('store')->assertHasNoErrors();
        $ganti = $bundleA->fresh()->thumbnail;
        $this->assertNotSame('bundle_thumbnails/paket-a.jpg', $ganti);
        Storage::disk('public')->assertExists($ganti);
        Storage::disk('public')->assertMissing('bundle_thumbnails/paket-a.jpg');
        Storage::disk('public')->assertExists('bundle_thumbnails/paket-b.jpg');
        Storage::disk('public')->assertExists($baru->thumbnail);
    }

    public function test_bundle_mengedit_tanpa_thumbnail_baru_berkas_lama_tetap(): void
    {
        [$admin, $bundleA] = $this->adeganBundle();

        Livewire::actingAs($admin)->test(BundleManager::class)->call('edit', $bundleA->id)
            ->set('description', 'Deskripsi paket yang diperbarui')->call('store')->assertHasNoErrors();

        $this->assertSame('bundle_thumbnails/paket-a.jpg', $bundleA->fresh()->thumbnail);
        Storage::disk('public')->assertExists('bundle_thumbnails/paket-a.jpg');
    }

    public function test_bundle_gagal_simpan_membuang_unggahan_baru_dan_membiarkan_berkas_lama(): void
    {
        [$admin, $bundleA, , $kursus] = $this->adeganBundle();

        // Slug harus unik: "Paket-Dua" lolos aturan unique judul tetapi bentrok slug dengan bundle B.
        $ubah = Livewire::actingAs($admin)->test(BundleManager::class)->call('edit', $bundleA->id)
            ->set('title', 'Paket-Dua')->set('thumbnail', $this->gambar());
        $buat = Livewire::actingAs($admin)->test(BundleManager::class)->call('create')
            ->set('title', 'Paket-Dua')->set('description', 'Deskripsi paket kembar')->set('price', 1000)
            ->set('selectedCourses', [$kursus[0]->id, $kursus[1]->id])->set('thumbnail', $this->gambar());

        foreach ([$ubah, $buat] as $komponen) {
            try {
                $komponen->call('store');
                $this->fail('seharusnya gagal di database (slug kembar)');
            } catch (QueryException) {
            }
        }

        $this->assertEqualsCanonicalizing(
            ['bundle_thumbnails/paket-a.jpg', 'bundle_thumbnails/paket-b.jpg', 'thumbnails/milik-kursus.jpg'],
            Storage::disk('public')->allFiles(),
        );
        $this->assertSame('bundle_thumbnails/paket-a.jpg', $bundleA->fresh()->thumbnail);
    }

    public function test_bundle_sync_gagal_sesudah_update_tidak_membuang_unggahan_yang_sudah_ditunjuk_baris(): void
    {
        [$admin, $bundleA, , $kursus] = $this->adeganBundle();
        // Kursus yang tidak ada melanggar kunci asing saat sync, SESUDAH baris bundle diperbarui (tanpa transaksi di sekitarnya).
        $komponen = Livewire::actingAs($admin)->test(BundleManager::class)->call('edit', $bundleA->id)
            ->set('selectedCourses', [$kursus[0]->id, 987654])->set('thumbnail', $this->gambar());

        try {
            $komponen->call('store');
            $this->fail('seharusnya gagal di database (kursus tidak ada)');
        } catch (QueryException) {
        }

        // Tautan yang putus lebih buruk daripada berkas yatim: berkas yang ditunjuk baris tidak boleh dibuang.
        $baru = $bundleA->fresh()->thumbnail;
        $this->assertNotSame('bundle_thumbnails/paket-a.jpg', $baru);
        Storage::disk('public')->assertExists($baru);
    }

    // ------------------------------------------------------------------ PromoCodeManager

    public static function komponenPromoDanKorban(): array
    {
        $kasus = [];
        foreach (['terkunci (kondisi sebenarnya)' => PromoCodeManager::class, 'tanpa kunci (pertahanan berlapis)' => UnlockedPromoCodeManager::class] as $label => $kelas) {
            foreach (self::korban() as $labelBerkas => [$path]) {
                $kasus["{$label} / {$labelBerkas}"] = [$kelas, $path];
            }
        }

        return $kasus;
    }

    #[DataProvider('komponenPromoDanKorban')]
    public function test_promo_existing_image_dari_klien_tidak_menghapus_berkas_orang_lain(string $kelas, string $korban): void
    {
        [$admin, $promoA] = $this->adeganPromo();
        Storage::disk('public')->put($korban, 'MILIK-ORANG-LAIN');

        $komponen = Livewire::actingAs($admin)->test($kelas)->call('edit', $promoA->id);
        $this->tamper($komponen, 'existingImage', $korban);
        $komponen->set('image', $this->gambar())->call('store')->assertHasNoErrors();

        Storage::disk('public')->assertExists($korban);
        Storage::disk('public')->assertExists('thumbnails/milik-kursus.jpg');
        Storage::disk('public')->assertExists('promos/promo-b.jpg');
        Storage::disk('public')->assertMissing('promos/promo-a.jpg');
        $baru = $promoA->fresh()->image;
        $this->assertStringStartsWith('promos/', $baru);
        Storage::disk('public')->assertExists($baru);
    }

    public function test_promo_properti_penentu_baris_dan_berkas_terkunci_dari_browser(): void
    {
        [$admin, $promoA, $promoB] = $this->adeganPromo();
        $komponen = Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', $promoA->id);

        foreach (['promoId' => $promoB->id, 'existingImage' => 'promos/promo-b.jpg'] as $properti => $nilai) {
            $this->assertFalse($this->tamper($komponen, $properti, $nilai), "{$properti} seharusnya #[Locked]");
        }
    }

    public function test_promo_id_yang_tidak_ada_menjadi_404_bukan_500_dan_tanpa_unggahan(): void
    {
        [$admin, $promoA] = $this->adeganPromo();
        $komponen = Livewire::actingAs($admin)->test(UnlockedPromoCodeManager::class)->call('edit', $promoA->id);
        $this->assertTrue($this->tamper($komponen, 'promoId', 987654));
        $komponen->set('code', 'PROMOGAIB')->set('image', $this->gambar());

        $this->assertSame(404, $this->statusOf(fn () => $komponen->call('store')));

        $this->assertEqualsCanonicalizing(['promos/promo-a.jpg', 'promos/promo-b.jpg', 'thumbnails/milik-kursus.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame(2, PromoCode::count());
    }

    public function test_promo_id_bukan_bilangan_bulat_dari_klien_ditolak_sebelum_menyentuh_aturan_unique(): void
    {
        [$admin, $promoA] = $this->adeganPromo();
        $komponen = Livewire::actingAs($admin)->test(UnlockedPromoCodeManager::class)->call('edit', $promoA->id);
        // Aturan lama menjadi unique:promo_codes,code,<id>,id,is_percentage,0 = hanya cek di antara promo nominal; PROMOB
        // persentase, jadi kode kembar lolos validasi lalu patah di database (500).
        $this->tamper($komponen, 'promoId', $promoA->id.',id,is_percentage,0');
        $komponen->set('code', 'PROMOB')->set('image', $this->gambar());

        $this->assertSame(404, $this->statusOf(fn () => $komponen->call('store')));

        $this->assertSame('PROMOA', $promoA->fresh()->code);
        $this->assertSame(1, PromoCode::where('code', 'PROMOB')->count());
        $this->assertEqualsCanonicalizing(['promos/promo-a.jpg', 'promos/promo-b.jpg', 'thumbnails/milik-kursus.jpg'], Storage::disk('public')->allFiles());
    }

    public function test_promo_id_berbentuk_string_angka_tetap_bekerja_dan_aturan_unique_memakai_id_baris(): void
    {
        [$admin, $promoA] = $this->adeganPromo();
        $komponen = Livewire::actingAs($admin)->test(UnlockedPromoCodeManager::class)->call('edit', $promoA->id);
        $this->tamper($komponen, 'promoId', (string) $promoA->id);
        $komponen->call('store')->assertHasNoErrors();

        Livewire::actingAs($admin)->test(UnlockedPromoCodeManager::class)->call('edit', $promoA->id)
            ->set('code', 'PROMOB')->call('store')->assertHasErrors(['code' => 'unique']);
        $this->assertSame('PROMOA', $promoA->fresh()->code);
    }

    public function test_promo_membuat_dan_mengganti_gambar_seperti_biasa(): void
    {
        [$admin, $promoA] = $this->adeganPromo();

        Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('create')
            ->set('code', 'PROMOC')->set('name', 'Promo C')->set('value', 15)->set('image', $this->gambar())
            ->call('store')->assertHasNoErrors();
        $baru = PromoCode::where('code', 'PROMOC')->firstOrFail();
        $this->assertStringStartsWith('promos/', $baru->image);
        Storage::disk('public')->assertExists($baru->image);

        Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', $promoA->id)
            ->set('image', $this->gambar())->call('store')->assertHasNoErrors();
        $ganti = $promoA->fresh()->image;
        $this->assertNotSame('promos/promo-a.jpg', $ganti);
        Storage::disk('public')->assertExists($ganti);
        Storage::disk('public')->assertMissing('promos/promo-a.jpg');
        Storage::disk('public')->assertExists('promos/promo-b.jpg');
        Storage::disk('public')->assertExists($baru->image);
    }

    public function test_promo_mengedit_tanpa_gambar_baru_berkas_lama_tetap(): void
    {
        [$admin, $promoA] = $this->adeganPromo();

        Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', $promoA->id)
            ->set('name', 'Promo A Diperbarui')->call('store')->assertHasNoErrors();

        $this->assertSame('promos/promo-a.jpg', $promoA->fresh()->image);
        $this->assertSame('Promo A Diperbarui', $promoA->fresh()->name);
        Storage::disk('public')->assertExists('promos/promo-a.jpg');
    }

    public function test_promo_gagal_simpan_membuang_unggahan_baru_dan_membiarkan_berkas_lama(): void
    {
        [$admin, $promoA] = $this->adeganPromo();

        // Nilai nominal di luar jangkauan kolom decimal(12,2): lolos validasi aplikasi, ditolak MariaDB (mode ketat).
        $ubah = Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', $promoA->id)
            ->set('is_percentage', false)->set('value', '99999999999999')->set('image', $this->gambar());
        $buat = Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('create')
            ->set('code', 'PROMOD')->set('name', 'Promo D')->set('is_percentage', false)->set('value', '99999999999999')->set('image', $this->gambar());

        foreach ([$ubah, $buat] as $komponen) {
            try {
                $komponen->call('store');
                $this->fail('seharusnya gagal di database (nilai di luar jangkauan)');
            } catch (QueryException) {
            }
        }

        $this->assertEqualsCanonicalizing(['promos/promo-a.jpg', 'promos/promo-b.jpg', 'thumbnails/milik-kursus.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame('promos/promo-a.jpg', $promoA->fresh()->image);
    }
}

/** Hanya untuk tes: BundleManager tanpa #[Locked], seolah kunci Livewire hilang atau terlewati. */
class UnlockedBundleManager extends BundleManager
{
    public $bundleId;

    public $existingThumbnail = '';
}

/** Hanya untuk tes: PromoCodeManager tanpa #[Locked], seolah kunci Livewire hilang atau terlewati. */
class UnlockedPromoCodeManager extends PromoCodeManager
{
    public $promoId;

    public $existingImage = '';
}
