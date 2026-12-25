<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Support\FlyerOptimizer;
use App\Support\ProgramFlyerCopies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20-1): layanan salinan WebP bersama (perintah `program:flyers` dan hook admin).
 *  - sync(): hasil berstruktur untuk satu kursus (perintah yang mencetaknya).
 *  - refresh(): pintu aman untuk admin. Tidak pernah melempar, murah bila catatan masih berlaku, tidak melakukan apa-apa untuk kursus
 *    bukan 'published', GD tanpa WebP, thumbnail bukan berkas lokal, atau kursus dengan flyer unggahan admin; membersihkan salinan
 *    dan catatan bila thumbnail dikosongkan, diubah ke URL luar, atau ke jalur tidak aman.
 */
class ProgramFlyerCopiesTest extends TestCase
{
    use BuildsLmsFixtures;
    use MakesTestImages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function course(array $attributes = [], bool $withFile = true): Course
    {
        $thumbnail = array_key_exists('thumbnail', $attributes) ? $attributes['thumbnail'] : 'thumbnails/kelas-uji.jpg';
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Uji', 'slug' => 'kelas-uji', 'price' => 250000, 'thumbnail' => $thumbnail], $attributes));

        if ($withFile && is_string($thumbnail) && $thumbnail !== '' && ! str_contains($thumbnail, '..') && ! str_contains($thumbnail, '://') && ! str_starts_with($thumbnail, '/')) {
            Storage::disk('public')->put($thumbnail, $this->jpegBytes(1600, 2000, 92, 800));
        }

        return $course->fresh();
    }

    /** @return list<string> */
    private function copies(Course $course): array
    {
        return Storage::disk('public')->allFiles('program/'.$course->id.'/flyer');
    }

    private function countingOptimizer(): FlyerOptimizer
    {
        return new class extends FlyerOptimizer
        {
            public int $made = 0;

            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                $this->made++;

                return parent::make($source, $directory, $name, $write);
            }
        };
    }

    // ------------------------------------------------------------ sync(): hasil berstruktur

    public function test_sync_mengembalikan_hasil_berstruktur_dan_mencatat(): void
    {
        $course = $this->course();

        $result = ProgramFlyerCopies::sync($course);

        $this->assertSame(ProgramFlyerCopies::CREATED, $result['status']);
        $this->assertSame([1600, 2000], [$result['source_width'], $result['source_height']]);
        $this->assertSame([800, 1000], [$result['width'], $result['height']]);
        $this->assertGreaterThan($result['bytes'], $result['source_bytes']);
        $record = $course->fresh()->page_content['flyer_thumb'];
        $this->assertSame('thumbnails/kelas-uji.jpg', $record['source']);
        $this->assertCount(1, $this->copies($course));

        $again = ProgramFlyerCopies::sync($course->fresh());
        $this->assertSame(ProgramFlyerCopies::SKIPPED, $again['status']);
        $this->assertSame('sudah ada salinan', $again['reason']);
    }

    public function test_sync_tanpa_menulis_tidak_mengubah_apa_pun(): void
    {
        $course = $this->course();
        $before = Storage::disk('public')->allFiles();

        $result = ProgramFlyerCopies::sync($course, false);

        $this->assertSame(ProgramFlyerCopies::CREATED, $result['status']);
        $this->assertNull($course->fresh()->page_content);
        $this->assertSame($before, Storage::disk('public')->allFiles());
    }

    public function test_sync_melaporkan_alasan_dilewati_dan_gagal(): void
    {
        $upload = $this->course(['title' => 'A', 'slug' => 'a']);
        Storage::disk('public')->put('program/'.$upload->id.'/flyer/u.png', $this->pngBytes(200, 200));
        $upload->forceFill(['page_content' => ['flyer' => 'storage/program/'.$upload->id.'/flyer/u.png']])->save();
        $this->assertSame('sudah punya flyer unggahan admin', ProgramFlyerCopies::sync($upload->fresh())['reason']);

        $url = $this->course(['title' => 'B', 'slug' => 'b', 'thumbnail' => 'https://cdn.example.com/x.jpg']);
        $this->assertStringContainsString('bukan berkas lokal', ProgramFlyerCopies::sync($url)['reason']);

        $missing = $this->course(['title' => 'C', 'slug' => 'c', 'thumbnail' => 'thumbnails/hilang.jpg'], false);
        $this->assertStringContainsString('tidak ada di disk', ProgramFlyerCopies::sync($missing)['reason']);

        $broken = $this->course(['title' => 'D', 'slug' => 'd', 'thumbnail' => 'thumbnails/rusak.jpg'], false);
        Storage::disk('public')->put('thumbnails/rusak.jpg', 'bukan gambar');
        $failed = ProgramFlyerCopies::sync($broken);
        $this->assertSame(ProgramFlyerCopies::FAILED, $failed['status']);
        $this->assertNotSame('', $failed['reason']);
        $this->assertNull($broken->fresh()->page_content);
    }

    public function test_sync_asli_sudah_cukup_dicatat_tanpa_salinan(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/kecil.webp'], false);
        Storage::disk('public')->put('thumbnails/kecil.webp', $this->webpBytes(600, 800, 15));

        $result = ProgramFlyerCopies::sync($course);

        $this->assertSame(ProgramFlyerCopies::ORIGINAL_ENOUGH, $result['status']);
        $this->assertNull($course->fresh()->page_content['flyer_thumb']['web']);
        $this->assertSame([], $this->copies($course));
    }

    // ------------------------------------------------------------ refresh(): tidak melakukan apa-apa

    public function test_refresh_tidak_melakukan_apa_pun_untuk_kursus_bukan_terbit(): void
    {
        $optimizer = $this->countingOptimizer();
        $this->app->instance(FlyerOptimizer::class, $optimizer);
        $course = $this->course(['status' => 'draft']);

        ProgramFlyerCopies::refresh($course);

        $this->assertSame(0, $optimizer->made);
        $this->assertNull($course->fresh()->page_content);
        $this->assertSame([], $this->copies($course));
    }

    public function test_refresh_tidak_melakukan_apa_pun_bila_gd_tanpa_webp(): void
    {
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function webpAvailable(): bool
            {
                return false;
            }
        });
        $course = $this->course();

        ProgramFlyerCopies::refresh($course);

        $this->assertNull($course->fresh()->page_content);
        $this->assertSame([], $this->copies($course));
    }

    public function test_refresh_tidak_menyentuh_kursus_dengan_thumbnail_url_luar_tanpa_catatan(): void
    {
        $optimizer = $this->countingOptimizer();
        $this->app->instance(FlyerOptimizer::class, $optimizer);
        $course = $this->course(['thumbnail' => 'https://cdn.example.com/flyer.jpg', 'page_content' => ['subtitle' => 'Admin']]);

        ProgramFlyerCopies::refresh($course);

        $this->assertSame(0, $optimizer->made);
        $this->assertSame(['subtitle' => 'Admin'], $course->fresh()->page_content);
    }

    public function test_refresh_murah_bila_catatan_masih_berlaku_dan_mengonversi_lagi_bila_berkas_ditimpa(): void
    {
        $optimizer = $this->countingOptimizer();
        $this->app->instance(FlyerOptimizer::class, $optimizer);
        $course = $this->course();

        ProgramFlyerCopies::refresh($course);
        ProgramFlyerCopies::refresh($course);
        ProgramFlyerCopies::refresh($course);
        $this->assertSame(1, $optimizer->made);
        $copy = $course->fresh()->page_content['flyer_thumb']['web']['path'];

        // Berkas ditimpa di jalur yang sama (mis. File Manager): tanda tangan berubah, salinan baru, salinan lama dihapus.
        Storage::disk('public')->put('thumbnails/kelas-uji.jpg', $this->jpegBytes(1500, 1900, 90, 700));
        touch(Storage::disk('public')->path('thumbnails/kelas-uji.jpg'), time() + 300);

        ProgramFlyerCopies::refresh($course);

        $this->assertSame(2, $optimizer->made);
        $new = $course->fresh()->page_content['flyer_thumb']['web']['path'];
        $this->assertNotSame($copy, $new);
        Storage::disk('public')->assertMissing(substr($copy, 8));
        $this->assertCount(1, $this->copies($course));
    }

    // ------------------------------------------------------------ refresh(): pembersihan

    public function test_refresh_membersihkan_salinan_dan_catatan_bila_thumbnail_dikosongkan_atau_diubah_ke_url_luar_atau_jalur_tidak_aman(): void
    {
        foreach ([null, '', 'https://cdn.example.com/x.jpg', '//cdn.example.com/x.jpg', '../rahasia.jpg', '/etc/passwd', 'thumbnails\\x.jpg'] as $i => $thumbnail) {
            $course = $this->course(['title' => 'Kursus '.$i, 'slug' => 'kursus-'.$i]);
            ProgramFlyerCopies::refresh($course);
            $this->assertCount(1, $this->copies($course), 'awal: salinan ada ('.var_export($thumbnail, true).')');

            DB::table('courses')->where('id', $course->id)->update(['thumbnail' => $thumbnail]);
            ProgramFlyerCopies::refresh($course);

            $this->assertSame([], $this->copies($course), 'salinan dihapus untuk thumbnail '.var_export($thumbnail, true));
            $this->assertNull($course->fresh()->page_content, 'kunci flyer_thumb dibersihkan (page_content kembali kosong)');
            Storage::disk('public')->assertExists('thumbnails/kelas-uji.jpg');
        }
    }

    public function test_pembersihan_menjaga_isian_halaman_lain_dan_hanya_menghapus_di_folder_flyer_kursus(): void
    {
        $course = $this->course(['page_content' => ['subtitle' => 'Admin']]);
        $other = $this->course(['title' => 'Lain', 'slug' => 'lain', 'thumbnail' => 'thumbnails/lain.jpg']);
        ProgramFlyerCopies::refresh($course);
        ProgramFlyerCopies::refresh($other);
        Storage::disk('public')->put('program/'.$course->id.'/foto-persona.png', $this->pngBytes(80, 80));

        DB::table('courses')->where('id', $course->id)->update(['thumbnail' => null]);
        ProgramFlyerCopies::refresh($course);

        $this->assertSame(['subtitle' => 'Admin'], $course->fresh()->page_content);
        $this->assertSame([], $this->copies($course));
        Storage::disk('public')->assertExists('program/'.$course->id.'/foto-persona.png');
        $this->assertCount(1, $this->copies($other), 'salinan kursus lain tidak tersentuh');
        Storage::disk('public')->assertExists('thumbnails/lain.jpg');
    }

    public function test_pembersihan_dibatalkan_bila_thumbnail_sah_lagi_di_jendela_baca_tulis(): void
    {
        $course = $this->course();
        ProgramFlyerCopies::refresh($course);
        $copy = $course->fresh()->page_content['flyer_thumb']['web']['path'];
        DB::table('courses')->where('id', $course->id)->update(['thumbnail' => null]);

        // Sesudah refresh() membaca kursus (thumbnail kosong) dan sebelum pembersihan membaca ulang dengan kunci, admin memasang
        // thumbnail lagi: catatan dan salinannya tidak boleh dibuang.
        $reads = 0;
        Course::retrieved(function () use (&$reads, $course) {
            if (++$reads === 1) {
                DB::table('courses')->where('id', $course->id)->update(['thumbnail' => 'thumbnails/kelas-uji.jpg']);
            }
        });

        ProgramFlyerCopies::refresh($course);

        $this->assertSame($copy, $course->fresh()->page_content['flyer_thumb']['web']['path']);
        Storage::disk('public')->assertExists(substr($copy, 8));
    }

    public function test_catatan_yang_dirusak_tidak_bisa_membuat_berkas_di_luar_folder_flyer_terhapus(): void
    {
        $course = $this->course();
        Storage::disk('public')->put('thumbnails/milik-lain.jpg', $this->jpegBytes(300, 300, 80, 20));
        Storage::disk('public')->put('program/'.$course->id.'/foto-persona.png', $this->pngBytes(80, 80));
        // Catatan basi yang menunjuk berkas di luar program/{id}/flyer/ (data rusak atau diubah langsung).
        $course->forceFill(['page_content' => ['flyer_thumb' => [
            'source' => 'thumbnails/dulu.jpg', 'signature' => '1-1', 'width' => 10, 'height' => 10,
            'web' => ['path' => 'storage/thumbnails/milik-lain.jpg', 'width' => 10, 'height' => 10],
        ]]])->save();

        ProgramFlyerCopies::refresh($course->fresh()); // thumbnail berganti: catatan lama diganti, salinan lama "dihapus"

        Storage::disk('public')->assertExists('thumbnails/milik-lain.jpg');
        Storage::disk('public')->assertExists('program/'.$course->id.'/foto-persona.png');
        Storage::disk('public')->assertExists('thumbnails/kelas-uji.jpg');
        $this->assertSame('thumbnails/kelas-uji.jpg', $course->fresh()->page_content['flyer_thumb']['source']);

        // Pembersihan (thumbnail dikosongkan) dengan catatan menunjuk jalur di luar folder juga tidak menghapusnya.
        $course->forceFill(['page_content' => ['flyer_thumb' => [
            'source' => 'thumbnails/dulu.jpg', 'web' => ['path' => 'storage/thumbnails/milik-lain.jpg', 'width' => 10, 'height' => 10],
        ]], 'thumbnail' => null])->save();
        ProgramFlyerCopies::refresh($course->fresh());

        Storage::disk('public')->assertExists('thumbnails/milik-lain.jpg');
        $this->assertNull($course->fresh()->page_content);
    }

    // ------------------------------------------------------------ refresh(): tidak pernah melempar

    public function test_refresh_tidak_pernah_melempar_dan_log_hanya_memuat_id_dan_kelas_galat(): void
    {
        Log::spy();
        $course = $this->course();
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                throw new \RuntimeException('disk penuh di /rahasia/jalur');
            }
        });

        ProgramFlyerCopies::refresh($course); // tidak melempar

        $this->assertNull($course->fresh()->page_content);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => $context === ['kursus' => $course->id, 'galat' => 'RuntimeException']
            && ! str_contains($message, 'disk penuh') && ! str_contains($message, '/rahasia'))->once();
    }

    public function test_refresh_untuk_kursus_yang_sudah_tidak_ada_tidak_melempar(): void
    {
        $course = $this->course();
        $id = $course->id;
        DB::table('courses')->where('id', $id)->delete();

        ProgramFlyerCopies::refresh($course); // model basi di tangan pemanggil

        $this->assertNull(Course::find($id));
        $this->assertSame([], Storage::disk('public')->allFiles('program'));
    }

    public function test_refresh_tetap_aman_bila_pencatatan_database_gagal_dan_tidak_meninggalkan_salinan_yatim(): void
    {
        Log::spy();
        $course = $this->course();
        // Pencatatan menulis baris kursus (forceFill->save): gagalkan di event `updating`. Dispatcher event dibuat ulang per tes.
        $armed = true;
        Course::updating(function () use (&$armed) {
            if ($armed) {
                throw new \RuntimeException('gagal_catat_flyer');
            }
        });

        ProgramFlyerCopies::refresh($course); // tidak melempar
        $armed = false;

        $this->assertNull($course->fresh()->page_content);
        $this->assertSame([], $this->copies($course), 'salinan yang baru ditulis dihapus bila pencatatan gagal');
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => ($context['kursus'] ?? null) === $course->id
            && ($context['galat'] ?? null) === 'RuntimeException' && ! str_contains(json_encode($context), 'gagal_catat'))->once();
    }

    // ------------------------------------------------------------ refresh(): jendela baca-tulis

    public function test_refresh_tidak_menimpa_simpanan_lain_di_jendela_konversi(): void
    {
        $course = $this->course();
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                DB::table('courses')->update(['page_content' => json_encode(['subtitle' => 'Simpanan lain di jendela'])]);

                return parent::make($source, $directory, $name, $write);
            }
        });

        ProgramFlyerCopies::refresh($course);

        $content = $course->fresh()->page_content;
        $this->assertSame('Simpanan lain di jendela', $content['subtitle']);
        $this->assertSame('thumbnails/kelas-uji.jpg', $content['flyer_thumb']['source']);
    }
}
