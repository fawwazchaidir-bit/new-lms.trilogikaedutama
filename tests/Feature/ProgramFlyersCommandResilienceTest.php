<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Support\FlyerOptimizer;
use App\Support\ProgramPage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20): php artisan program:flyers pada keadaan tidak mulus. Satu kursus bermasalah tidak menghentikan yang lain,
 * salinan yang tercatat tetapi berkasnya hilang dibuat ulang (dan tidak terhapus oleh dirinya sendiri), dan entri jadwal perintah
 * tetap seperti semula. Entri itu TIDAK diandalkan: produksi belum memasang `schedule:run` untuk LMS, jadi perintah dijalankan
 * MANUAL (docs/paket-e/E20-FLYER-HALAMAN-PROGRAM.md, bagian "Kapan perintah dijalankan").
 */
class ProgramFlyersCommandResilienceTest extends TestCase
{
    use BuildsLmsFixtures;
    use MakesTestImages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function course(string $slug, ?string $thumbnail = null, bool $withFile = true): Course
    {
        $thumbnail ??= 'thumbnails/'.$slug.'.jpg';
        $course = $this->makeCourse(null, ['title' => 'Kelas '.$slug, 'slug' => $slug, 'price' => 250000, 'thumbnail' => $thumbnail]);

        if ($withFile) {
            Storage::disk('public')->put($thumbnail, $this->jpegBytes(1600, 2000, 92, 800));
        }

        return $course->fresh();
    }

    private function flyer(Course $course): ?array
    {
        return (new ProgramPage($course->fresh()))->flyer();
    }

    // ------------------------------------------------------------ salinan tercatat tetapi berkasnya hilang

    public function test_salinan_tercatat_tetapi_berkasnya_hilang_dibuat_ulang_dan_tidak_terhapus_oleh_dirinya_sendiri(): void
    {
        $course = $this->course('kelas-a');
        Artisan::call('program:flyers');
        $path = $course->fresh()->page_content['flyer_thumb']['web']['path'];
        Storage::disk('public')->delete(substr($path, 8)); // salinan terhapus (mis. pembersihan storage)
        $this->assertFalse($this->flyer($course)['optimized'], 'berkas salinan hilang: halaman memakai berkas asli');

        Artisan::call('program:flyers');

        $this->assertStringContainsString('salinan baru 1', Artisan::output());
        // Nama salinan deterministik: jalur baru sama dengan jalur lama, dan salinan yang baru ditulis tidak boleh ikut terhapus.
        $this->assertSame($path, $course->fresh()->page_content['flyer_thumb']['web']['path']);
        Storage::disk('public')->assertExists(substr($path, 8));
        $this->assertTrue($this->flyer($course)['optimized']);
    }

    // ------------------------------------------------------------ satu kursus bermasalah

    public function test_thumbnail_berupa_folder_dilewati_dan_kursus_sesudahnya_tetap_diproses(): void
    {
        $bad = $this->course('kelas-a-folder', 'thumbnails/folder', false);
        Storage::disk('public')->makeDirectory('thumbnails/folder');
        $good = $this->course('kelas-b');

        $code = Artisan::call('program:flyers');
        $output = Artisan::output();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('kelas-a-folder (id '.$bad->id.'): dilewati', $output);
        $this->assertStringContainsString('salinan baru 1', $output);
        $this->assertNull($bad->fresh()->page_content);
        $this->assertTrue($this->flyer($good)['optimized']);
    }

    public function test_galat_tak_terduga_pada_satu_kursus_dihitung_gagal_dan_tidak_menghentikan_yang_lain(): void
    {
        Log::spy();
        $bad = $this->course('kelas-a-rusak');
        $good = $this->course('kelas-b');

        // Pengecualian di luar make() (yang sendiri aman): mis. galat disk atau DB di tengah pemrosesan satu kursus.
        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                if (str_contains($source, 'kelas-a-rusak')) {
                    throw new \RuntimeException('disk penuh di /rahasia/jalur');
                }

                return parent::make($source, $directory, $name, $write);
            }
        });

        $code = Artisan::call('program:flyers');
        $output = Artisan::output();

        $this->assertSame(0, $code, 'sebagian gagal tetap kode 0');
        $this->assertStringContainsString('kelas-a-rusak (id '.$bad->id.'): GAGAL (galat tak terduga)', $output);
        $this->assertStringContainsString('salinan baru 1', $output);
        $this->assertStringContainsString('gagal 1', $output);
        $this->assertStringNotContainsString('disk penuh', $output, 'pesan pengecualian tidak dicetak');
        $this->assertStringNotContainsString('/rahasia', $output);
        $this->assertNull($bad->fresh()->page_content);
        $this->assertTrue($this->flyer($good)['optimized'], 'kursus sesudahnya tetap diproses');

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'galat tak terduga')
            && ($context['kursus'] ?? null) === $bad->id && ($context['galat'] ?? null) === 'RuntimeException'
            && ! str_contains(json_encode($context), 'disk penuh'))->once();
    }

    public function test_dry_run_dengan_galat_tak_terduga_tidak_mencatat_log_dan_tidak_menulis(): void
    {
        Log::spy();
        $this->course('kelas-a-rusak');
        $before = Storage::disk('public')->allFiles();

        $this->app->instance(FlyerOptimizer::class, new class extends FlyerOptimizer
        {
            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                throw new \RuntimeException('x');
            }
        });

        $code = Artisan::call('program:flyers', ['--dry-run' => true]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('akan gagal 1', Artisan::output());
        $this->assertSame($before, Storage::disk('public')->allFiles());
        Log::shouldNotHaveReceived('warning');
    }

    // ------------------------------------------------------------ jadwal (entri dibiarkan; tidak diandalkan, lihat routes/console.php)

    public function test_perintah_dijadwalkan_harian_tanpa_tumpang_tindih(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains((string) $event->command, 'program:flyers'));

        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertSame('30 3 * * *', $event->expression, 'sekali sehari, dini hari');
        $this->assertTrue($event->withoutOverlapping);
        $this->assertStringNotContainsString('--dry-run', (string) $event->command);
    }
}
