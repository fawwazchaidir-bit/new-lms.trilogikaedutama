<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\BundleManager;
use App\Livewire\Admin\CourseEdit;
use App\Livewire\Admin\CourseManager;
use App\Livewire\Admin\PromoCodeManager;
use App\Models\Bundle;
use App\Models\PromoCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Keamanan: data lama (impor, seeder, atau perubahan manual di database; bukan sesuatu yang bisa ditulis klien) bisa
 * berisi jalur thumbnail dengan karakter kontrol, mis. "thumbnails/a.jpg\n". Flysystem melempar CorruptedPathDetected
 * untuk jalur seperti itu, dan galat itu tidak ditelan Laravel. Karena pembersihan berkas lama berjalan SESUDAH baris
 * dikomit, pengguna melihat 500 padahal unggahan baru sudah tersimpan dan baris sudah menunjuk ke sana.
 *
 * Pembersihan adalah usaha terbaik: jalur lama yang rusak dilewati (dibiarkan yatim), penyimpanan yang sudah sukses
 * tidak boleh gagal karenanya, dan berkas lain yang bentuknya "mirip" tidak ikut terhapus.
 */
class AdminThumbnailLegacyPathTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const BERKAS_SAH = 'thumbnails/sah.jpg';

    /** @return array<string, array{0: string}> */
    public static function jalurLamaRusak(): array
    {
        return [
            'newline di ujung' => ["thumbnails/sah.jpg\n"],
            'carriage return di ujung' => ["thumbnails/sah.jpg\r"],
            'tab di ujung' => ["thumbnails/sah.jpg\t"],
            'karakter lebar nol di tengah' => ["thumbnails/sah\u{200B}.jpg"],
        ];
    }

    private function gambar(): UploadedFile
    {
        return UploadedFile::fake()->image('baru.jpg', 640, 360);
    }

    /** Berkas "sah" yang jalurnya mirip jalur rusak harus tetap ada: tidak ada yang boleh menormalkan jalur rusak ke sana. */
    private function siapkanDisk(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put(self::BERKAS_SAH, 'KANARI');
    }

    private function assertTersimpanTanpaGalat(string $berkasBaru): void
    {
        Storage::disk('public')->assertExists($berkasBaru);
        Storage::disk('public')->assertExists(self::BERKAS_SAH);
    }

    #[DataProvider('jalurLamaRusak')]
    public function test_course_manager_jalur_lama_rusak_tidak_menggagalkan_penyimpanan(string $jalurRusak): void
    {
        $this->siapkanDisk();
        $instruktur = $this->makeUser('instructor');
        $kursus = $this->makeCourse($instruktur);
        DB::table('courses')->where('id', $kursus->id)->update(['thumbnail' => $jalurRusak]);

        Livewire::actingAs($instruktur)->test(CourseManager::class)->call('edit', $kursus->id)
            ->set('thumbnail', $this->gambar())->call('store')->assertHasNoErrors();

        $baru = $kursus->fresh()->thumbnail;
        $this->assertNotSame($jalurRusak, $baru);
        $this->assertStringStartsWith('thumbnails/', $baru);
        $this->assertTersimpanTanpaGalat($baru);
    }

    #[DataProvider('jalurLamaRusak')]
    public function test_course_edit_jalur_lama_rusak_tidak_menggagalkan_penyimpanan(string $jalurRusak): void
    {
        $this->siapkanDisk();
        $instruktur = $this->makeUser('instructor');
        $kursus = $this->makeCourse($instruktur);
        DB::table('courses')->where('id', $kursus->id)->update(['thumbnail' => $jalurRusak]);

        Livewire::actingAs($instruktur)->test(CourseEdit::class, ['course' => $kursus->fresh()])
            ->set('thumbnail', $this->gambar())->call('update')->assertHasNoErrors();

        $baru = $kursus->fresh()->thumbnail;
        $this->assertNotSame($jalurRusak, $baru);
        $this->assertTersimpanTanpaGalat($baru);
    }

    #[DataProvider('jalurLamaRusak')]
    public function test_bundle_manager_jalur_lama_rusak_tidak_menggagalkan_penyimpanan(string $jalurRusak): void
    {
        $this->siapkanDisk();
        $admin = $this->makeUser('admin');
        $bundle = Bundle::create(['title' => 'Paket Satu', 'slug' => 'paket-satu', 'description' => 'Deskripsi paket yang cukup panjang', 'price' => 100000, 'is_active' => true]);
        $bundle->courses()->sync([$this->makeCourse()->id, $this->makeCourse()->id]);
        DB::table('bundles')->where('id', $bundle->id)->update(['thumbnail' => $jalurRusak]);

        Livewire::actingAs($admin)->test(BundleManager::class)->call('edit', $bundle->id)
            ->set('thumbnail', $this->gambar())->call('store')->assertHasNoErrors();

        $baru = $bundle->fresh()->thumbnail;
        $this->assertNotSame($jalurRusak, $baru);
        $this->assertTersimpanTanpaGalat($baru);
    }

    #[DataProvider('jalurLamaRusak')]
    public function test_promo_manager_jalur_lama_rusak_tidak_menggagalkan_penyimpanan(string $jalurRusak): void
    {
        $this->siapkanDisk();
        $admin = $this->makeUser('admin');
        $promo = PromoCode::create(['code' => 'PROMOA', 'slug' => 'promo-a', 'name' => 'Promo A', 'value' => 10, 'is_percentage' => true, 'is_active' => true, 'created_by' => $admin->id]);
        DB::table('promo_codes')->where('id', $promo->id)->update(['image' => $jalurRusak]);

        Livewire::actingAs($admin)->test(PromoCodeManager::class)->call('edit', $promo->id)
            ->set('image', $this->gambar())->call('store')->assertHasNoErrors();

        $baru = $promo->fresh()->image;
        $this->assertNotSame($jalurRusak, $baru);
        $this->assertTersimpanTanpaGalat($baru);
    }
}
