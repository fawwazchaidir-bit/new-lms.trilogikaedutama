<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Support\FlyerOptimizer;
use App\Support\ProgramPage;
use App\Support\ProgramPoster;
use App\Support\ProgramPosterCopies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Concerns\ComparesJsonColumns;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-15: php artisan program:posters [--dry-run]. Salinan WebP (lebar maks 1280 px) untuk sampul video pratinjau yang diunggah admin
 * SEBELUM L-15. Dijalankan manual oleh pemilik. Idempoten, --dry-run tidak menulis apa pun (berkas, data, log), hanya menulis di
 * program/{id}/poster/, berkas asli tidak pernah disentuh, satu kursus gagal tidak menghentikan yang lain.
 */
class ProgramPostersCommandTest extends TestCase
{
    use BuildsLmsFixtures;
    use ComparesJsonColumns;
    use MakesTestImages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /** Kursus dengan sampul unggahan lama (tanpa catatan salinan), seperti kursus yang disimpan sebelum L-15. */
    private function kursusBersampul(string $slug, ?string $bytes = null, array $atribut = [], array $isi = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas '.$slug, 'slug' => $slug, 'price' => 250000], $atribut));
        $path = 'program/'.$course->id.'/'.$slug.'.jpg';
        Storage::disk('public')->put($path, $bytes ?? $this->jpegBytes(1920, 1080, 90, 1500));
        $course->forceFill(['page_content' => array_merge(['preview_poster' => 'storage/'.$path], $isi)])->save();

        return $course->fresh();
    }

    /** @return array{0: int, 1: string} [kode keluar, keluaran] */
    private function posters(array $options = []): array
    {
        $code = Artisan::call('program:posters', $options);

        return [$code, Artisan::output()];
    }

    /** @return array<string, string> jalur => md5, seluruh disk publik */
    private function snapshot(): array
    {
        $disk = Storage::disk('public');
        $files = [];

        foreach ($disk->allFiles() as $file) {
            $files[$file] = md5($disk->get($file));
        }
        ksort($files);

        return $files;
    }

    /** @return array<int, string> id => page_content mentah, untuk membandingkan basis data sebelum/sesudah */
    private function dump(): array
    {
        return DB::table('courses')->orderBy('id')->pluck('page_content', 'id')->all();
    }

    public function test_dry_run_tidak_menulis_berkas_data_atau_log(): void
    {
        Log::spy();
        $a = $this->kursusBersampul('kelas-a');
        $this->kursusBersampul('kelas-b');
        $berkas = $this->snapshot();
        $data = $this->dump();

        [$kode, $keluaran] = $this->posters(['--dry-run' => true]);

        $this->assertSame(0, $kode);
        $this->assertStringContainsString('[DRY-RUN]', $keluaran);
        $this->assertStringContainsString('akan dibuat 2', $keluaran);
        $this->assertStringContainsString('kelas-a (id '.$a->id.')', $keluaran);
        $this->assertStringContainsString('(perkiraan)', $keluaran);
        $this->assertSame($berkas, $this->snapshot(), 'tidak ada berkas berubah atau bertambah');
        $this->assertSame($data, $this->dump(), 'tidak ada data berubah');
        Log::shouldNotHaveReceived('warning');
    }

    public function test_nyata_membuat_salinan_untuk_sampul_lama_dan_halaman_memakainya(): void
    {
        $course = $this->kursusBersampul('kelas-a');
        $asli = Storage::disk('public')->get('program/'.$course->id.'/kelas-a.jpg');
        $this->assertNull((new ProgramPage($course))->preview, 'belum ada video pratinjau; sampul lama dibaca lewat ProgramPoster');

        [$kode, $keluaran] = $this->posters();

        $this->assertSame(0, $kode);
        $this->assertStringContainsString('salinan baru 1', $keluaran);
        $record = (array) $course->fresh()->page_content[ProgramPoster::KEY];
        $this->assertSame('program/'.$course->id.'/kelas-a.jpg', $record['source']);
        $this->assertSame([1280, 720], [$record['web']['width'], $record['web']['height']]);
        $this->assertSame('storage/program/'.$course->id.'/poster/kelas-a-w1280.webp', $record['web']['path']);
        $this->assertSame([640, 360], [$record['web_sm']['width'], $record['web_sm']['height']]);
        $this->assertSame('storage/program/'.$course->id.'/poster/kelas-a-w640.webp', $record['web_sm']['path']);
        $this->assertSame(IMAGETYPE_WEBP, getimagesizefromstring(Storage::disk('public')->get(substr($record['web']['path'], 8)))[2]);
        $this->assertSame(IMAGETYPE_WEBP, getimagesizefromstring(Storage::disk('public')->get(substr($record['web_sm']['path'], 8)))[2]);
        $this->assertStringContainsString('ponsel 640px', $keluaran);
        $this->assertSame($asli, Storage::disk('public')->get('program/'.$course->id.'/kelas-a.jpg'), 'berkas asli tidak berubah');
        $this->assertSame(['url' => asset($record['web']['path']), 'small' => asset($record['web_sm']['path'])], ProgramPoster::resolve($course->fresh()));
        $this->assertSame('storage/program/'.$course->id.'/kelas-a.jpg', $course->fresh()->page_content['preview_poster'], 'isian admin tidak berubah');
    }

    public function test_dijalankan_ulang_tidak_membuat_apa_pun_lagi(): void
    {
        $this->kursusBersampul('kelas-a');
        $this->kursusBersampul('kelas-b');
        $this->posters();
        $berkas = $this->snapshot();
        $data = $this->dump();

        [$kode, $keluaran] = $this->posters();

        $this->assertSame(0, $kode);
        $this->assertStringContainsString('salinan baru 0', $keluaran);
        $this->assertStringContainsString('dilewati 2', $keluaran);
        $this->assertSame($berkas, $this->snapshot());
        $this->assertSame($data, $this->dump());

        [, $dry] = $this->posters(['--dry-run' => true]);
        $this->assertStringContainsString('akan dibuat 0', $dry);
    }

    public function test_salinan_yang_berkasnya_hilang_dibuat_ulang_untuk_salah_satu_ukuran(): void
    {
        $course = $this->kursusBersampul('kelas-a');
        $this->posters();

        foreach (['web', 'web_sm'] as $varian) {
            $salinan = substr((string) $course->fresh()->page_content[ProgramPoster::KEY][$varian]['path'], 8);
            Storage::disk('public')->delete($salinan);

            [, $keluaran] = $this->posters();

            $this->assertStringContainsString('salinan baru 1', $keluaran, $varian);
            $this->assertTrue(Storage::disk('public')->exists($salinan), $varian);
        }
    }

    public function test_sampul_yang_diganti_sesudah_salinan_dibuat_dihitung_belum_punya_salinan(): void
    {
        $course = $this->kursusBersampul('kelas-a');
        $this->posters();
        $lama = $course->fresh()->page_content[ProgramPoster::KEY]['web']['path'];

        // Berkas asli ditimpa di jalur yang sama (File Manager): tanda tangan berubah.
        Storage::disk('public')->put('program/'.$course->id.'/kelas-a.jpg', $this->jpegBytes(1700, 956, 85, 900));
        [, $keluaran] = $this->posters();

        $this->assertStringContainsString('salinan baru 1', $keluaran);
        $record = (array) $course->fresh()->page_content[ProgramPoster::KEY];
        $this->assertSame($lama, $record['web']['path'], 'nama deterministik: berkas yang sama ditimpa, bukan bertambah');
        $this->assertCount(3, Storage::disk('public')->allFiles('program/'.$course->id), 'asli + dua salinan, tidak bertambah');
        $this->assertSame([1700, 956], [$record['width'], $record['height']]);
    }

    public function test_kursus_tanpa_sampul_unggahan_dilewati_dan_tidak_dihitung(): void
    {
        $this->makeCourse(null, ['slug' => 'tanpa-isi']);
        $this->makeCourse(null, ['slug' => 'isi-lain'])->forceFill(['page_content' => ['subtitle' => 'x']])->save();
        $this->makeCourse(null, ['slug' => 'sampul-kosong'])->forceFill(['page_content' => ['preview_poster' => '']])->save();
        $config = $this->makeCourse(null, ['slug' => 'sampul-config']);
        $config->forceFill(['page_content' => ['preview_poster' => 'favicon.ico']])->save();
        $berkas = $this->snapshot();

        [$kode, $keluaran] = $this->posters();

        $this->assertSame(0, $kode);
        // Hanya kursus yang page_content-nya memuat sampul tak kosong yang diperiksa: sampul config diperiksa lalu dilewati.
        $this->assertStringContainsString('kursus bersampul diperiksa 1 | salinan baru 0 | asli sudah cukup 0 | dilewati 1 | gagal 0', $keluaran);
        $this->assertStringContainsString('dilewati (tidak punya sampul unggahan admin', $keluaran);
        $this->assertSame($berkas, $this->snapshot());
        $this->assertArrayNotHasKey(ProgramPoster::KEY, (array) $config->fresh()->page_content);
    }

    public function test_sampul_yang_berkasnya_hilang_dilewati(): void
    {
        $course = $this->kursusBersampul('kelas-a');
        Storage::disk('public')->delete('program/'.$course->id.'/kelas-a.jpg');

        [$kode, $keluaran] = $this->posters();

        $this->assertSame(0, $kode);
        $this->assertStringContainsString('dilewati (berkas sampul tidak ada di disk)', $keluaran);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_sampul_yang_asli_sudah_cukup_ringan_dicatat_agar_idempoten(): void
    {
        $course = $this->kursusBersampul('kelas-a', $this->webpBytes(600, 338, 15));

        [, $keluaran] = $this->posters();

        $this->assertStringContainsString('asli sudah cukup 1', $keluaran);
        $record = (array) $course->fresh()->page_content[ProgramPoster::KEY];
        $this->assertNull($record['web']);
        $this->assertCount(1, Storage::disk('public')->allFiles('program/'.$course->id), 'tidak ada salinan yang lebih berat');

        [, $ulang] = $this->posters();
        $this->assertStringContainsString('salinan baru 0', $ulang);
        $this->assertStringContainsString('dilewati 1', $ulang);
    }

    public function test_satu_kursus_rusak_tidak_menghentikan_yang_lain_dan_tidak_dicatat(): void
    {
        Log::spy();
        $rusak = $this->kursusBersampul('kelas-rusak', 'bukan gambar');
        $baik = $this->kursusBersampul('kelas-baik');

        [$kode, $keluaran] = $this->posters();

        $this->assertSame(0, $kode, 'kursus rusak tidak menggagalkan perintah');
        $this->assertStringContainsString('salinan baru 1', $keluaran);
        $this->assertStringContainsString('gagal 1', $keluaran);
        $this->assertStringContainsString('kelas-rusak (id '.$rusak->id.'): GAGAL', $keluaran);
        $this->assertArrayNotHasKey(ProgramPoster::KEY, (array) $rusak->fresh()->page_content, 'gagal tidak dicatat: dicoba lagi lain kali');
        $this->assertArrayHasKey(ProgramPoster::KEY, (array) $baik->fresh()->page_content);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $pesan) => str_starts_with($pesan, 'Sampul pratinjau:'))->once();
    }

    public function test_galat_tak_terduga_pada_satu_kursus_tidak_menghentikan_yang_lain(): void
    {
        $this->kursusBersampul('kelas-a');
        $this->kursusBersampul('kelas-b');
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            private int $dipanggil = 0;

            public function makeScaled(string $source, string $directory, string $name, int $maxWidth, bool $write = true, string $label = 'Flyer program'): array
            {
                if (++$this->dipanggil === 1) {
                    throw new \RuntimeException('galat uji');
                }

                return parent::makeScaled($source, $directory, $name, $maxWidth, $write, $label);
            }
        });

        [$kode, $keluaran] = $this->posters();

        $this->assertSame(0, $kode);
        $this->assertStringContainsString('GAGAL (galat tak terduga)', $keluaran);
        $this->assertStringContainsString('salinan baru 1', $keluaran);
        $this->assertStringNotContainsString('galat uji', $keluaran, 'pesan galat mentah tidak dicetak');
    }

    public function test_gd_tanpa_webp_keluar_dengan_kode_1_tanpa_menulis_apa_pun(): void
    {
        $this->kursusBersampul('kelas-a');
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function webpAvailable(): bool
            {
                return false;
            }
        });
        $berkas = $this->snapshot();
        $data = $this->dump();

        [$kode, $keluaran] = $this->posters();

        $this->assertSame(1, $kode);
        $this->assertStringContainsString('tanpa dukungan WebP', $keluaran);
        $this->assertSame($berkas, $this->snapshot());
        $this->assertSame($data, $this->dump());
    }

    public function test_hanya_menulis_di_folder_poster_dan_kursus_semua_status_diproses(): void
    {
        $draf = $this->kursusBersampul('kelas-draf', null, ['status' => 'draft']);
        $terbit = $this->kursusBersampul('kelas-terbit');
        $sebelum = $this->snapshot();

        $this->posters();

        $baru = array_diff_key($this->snapshot(), $sebelum);
        $this->assertCount(4, $baru, 'dua kursus x dua salinan');

        foreach (array_keys($baru) as $berkas) {
            $this->assertMatchesRegularExpression('#^program/('.$draf->id.'|'.$terbit->id.')/poster/[^/]+-w(1280|640)\.webp$#', $berkas);
        }

        $this->assertSame(array_intersect_key($this->snapshot(), $sebelum), $sebelum, 'berkas yang sudah ada tidak berubah');
    }

    public function test_keluaran_tanpa_data_pribadi(): void
    {
        $course = $this->kursusBersampul('kelas-a', null, ['description' => 'Rahasia Deskripsi Panjang']);

        [, $keluaran] = $this->posters();

        $this->assertStringContainsString('kelas-a', $keluaran);
        $this->assertStringNotContainsString('Rahasia', $keluaran);
        $this->assertStringNotContainsString((string) $course->instructor->email, $keluaran);
        $this->assertStringNotContainsString('@', $keluaran);
    }

    public function test_make_dan_sync_dry_run_hanya_menghitung(): void
    {
        $course = $this->kursusBersampul('kelas-a');

        $hasil = ProgramPosterCopies::sync($course, false);

        $this->assertSame(ProgramPosterCopies::CREATED, $hasil['status']);
        $this->assertSame(1280, $hasil['record']['web']['width']);
        $this->assertSame(640, $hasil['record']['web_sm']['width']);
        $this->assertCount(1, Storage::disk('public')->allFiles('program/'.$course->id));
        $this->assertArrayNotHasKey(ProgramPoster::KEY, (array) $course->fresh()->page_content);
    }

    public function test_hasil_basi_karena_sampul_diganti_selama_konversi_tidak_dicatat_dan_salinannya_dibuang(): void
    {
        $course = $this->kursusBersampul('kelas-a');
        $courseId = $course->id;

        // Seam nyata: di tengah konversi, sampul diganti lewat jalur lain (mis. admin menyimpan sampul baru).
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public int $courseId = 0;

            public function makeScaled(string $source, string $directory, string $name, int $maxWidth, bool $write = true, string $label = 'Flyer program'): array
            {
                $hasil = parent::makeScaled($source, $directory, $name, $maxWidth, $write, $label);
                $baris = DB::table('courses')->where('id', $this->courseId)->first();
                $isi = json_decode((string) $baris->page_content, true);
                $isi['preview_poster'] = 'storage/program/'.$this->courseId.'/pengganti.jpg';
                DB::table('courses')->where('id', $this->courseId)->update(['page_content' => json_encode($isi)]);

                return $hasil;
            }
        });
        $this->app->make(FlyerOptimizer::class)->courseId = $courseId;
        Storage::disk('public')->put('program/'.$courseId.'/pengganti.jpg', $this->jpegBytes(800, 450, 90, 200));

        [$kode, $keluaran] = $this->posters();

        $this->assertSame(0, $kode);
        $this->assertStringContainsString('salinan baru 0', $keluaran);
        $this->assertStringContainsString('sampul berubah selama konversi', $keluaran);
        $this->assertArrayNotHasKey(ProgramPoster::KEY, (array) $course->fresh()->page_content);
        $this->assertSame(
            ['program/'.$courseId.'/kelas-a.jpg', 'program/'.$courseId.'/pengganti.jpg'],
            Storage::disk('public')->allFiles('program/'.$courseId),
            'salinan yatim yang baru ditulis dibuang'
        );
    }
}
