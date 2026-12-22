<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Support\FlyerOptimizer;
use App\Support\ProgramFlyerCopies;
use Illuminate\Console\Scheduling\Event as ScheduleEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20-1, temuan RV2-HOOK-1 dan RV2-HOOK-3): dokumen harus jujur tentang apa yang dilakukan kode. Dua kalimat terbukti salah dan
 * diluruskan: (1) "konversi hanya terjadi saat thumbnail benar-benar berubah" (sebenarnya: bila belum ada catatan yang berlaku, dan
 * konversi yang gagal tidak dicatat sehingga dicoba lagi pada tiap simpan); (2) docs/ops/CRON-CPANEL.md bagian 7 yang menyebut scheduler
 * hanya menjadwalkan `notifications:send-reminders`. Tes perilaku di sini mengunci apa yang dikatakan dokumen: bila perilakunya diubah
 * kelak (mis. kegagalan permanen dicatat), tes ini gagal dan dokumen ikut diperbarui.
 */
class ProgramFlyerDocsAccuracyTest extends TestCase
{
    use BuildsLmsFixtures;
    use MakesTestImages;
    use RefreshDatabase;

    private function read(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    private function e20(): string
    {
        return $this->read('docs/paket-e/E20-FLYER-HALAMAN-PROGRAM.md');
    }

    private function section(string $doc, string $heading): string
    {
        $start = strpos($doc, $heading);
        $this->assertNotFalse($start, 'bagian "'.$heading.'" harus ada');

        $next = strpos($doc, "\n## ", $start + 1);

        return substr($doc, $start, $next === false ? null : $next - $start);
    }

    private function course(array $attributes = []): Course
    {
        return $this->makeCourse(null, array_merge(['title' => 'Kelas Uji', 'slug' => 'kelas-uji', 'price' => 250000, 'status' => 'published', 'thumbnail' => 'thumbnails/kelas.jpg'], $attributes));
    }

    private function countingOptimizer(): FlyerOptimizer
    {
        $optimizer = new class extends FlyerOptimizer
        {
            public int $made = 0;

            public function make(string $source, string $directory, string $name, bool $write = true): array
            {
                $this->made++;

                return parent::make($source, $directory, $name, $write);
            }
        };
        $this->app->instance(FlyerOptimizer::class, $optimizer);

        return $optimizer;
    }

    // ------------------------------------------------------------ dokumen E20

    public function test_dokumen_tidak_lagi_mengklaim_konversi_hanya_saat_thumbnail_berubah(): void
    {
        $doc = mb_strtolower($this->e20());

        $this->assertStringNotContainsString('konversi hanya terjadi saat thumbnail benar-benar berubah', $doc);
        $this->assertStringNotContainsString('menyimpan kursus tanpa perubahan thumbnail hanya memeriksa tanda tangan', $doc);
    }

    public function test_dokumen_menjelaskan_kapan_konversi_terjadi_dan_bahwa_yang_gagal_diulang(): void
    {
        $section = $this->section($this->e20(), '## Thumbnail yang disimpan lewat admin');

        $this->assertStringContainsString('belum ada catatan yang berlaku', $section);
        $this->assertStringContainsString('simpan pertama sesudah deploy', $section);
        $this->assertMatchesRegularExpression('/konversi yang gagal tidak dicatat/i', $section);
        $this->assertMatchesRegularExpression('/setiap\*\* simpan/', $section, 'konversi gagal diulang pada setiap simpan');
        $this->assertStringContainsString('Log::warning', $section);
    }

    public function test_dokumen_menyebut_hapus_flyer_dan_kembali_ke_isi_bawaan_sebagai_pemicu_salinan(): void
    {
        $doc = $this->e20();
        $section = $this->section($doc, '## Thumbnail yang disimpan lewat admin');

        $this->assertStringContainsString('Hapus flyer', $section);
        $this->assertStringContainsString('Kembali ke isi bawaan', $section);
        $this->assertStringContainsString('flyer unggahan baru saja hilang', $section, 'hook isi halaman hanya berjalan saat flyer baru saja hilang');
        $this->assertStringNotContainsString('tidak membuat salinan thumbnail pada saat itu', $section, 'batas lama (Hapus flyer tanpa salinan) sudah ditutup');
    }

    // ------------------------------------------------------------ docs/ops/CRON-CPANEL.md

    public function test_cron_cpanel_bagian_7_menyebut_semua_entri_scheduler_yang_ada(): void
    {
        $section = $this->section($this->read('docs/ops/CRON-CPANEL.md'), '### Memasang `schedule:run` LMS');
        $commands = collect(app(Schedule::class)->events())
            ->map(fn (ScheduleEvent $event) => (string) preg_replace('/^.*artisan[\'"]?\s+/', '', (string) $event->command))
            ->map(fn (string $command) => trim(explode(' ', trim($command))[0]))
            ->filter()
            ->values();

        $this->assertContains('notifications:send-reminders', $commands->all(), 'entri pengingat ada di scheduler');
        $this->assertContains('program:flyers', $commands->all(), 'entri program:flyers dibiarkan di routes/console.php');

        foreach ($commands as $command) {
            $this->assertStringContainsString('`'.$command.'`', $section, 'bagian 7 harus menyebut `'.$command.'`: keputusan memasang schedule:run harus tahu semua yang ikut berjalan');
        }

        $this->assertStringNotContainsString('hanya menjadwalkan `notifications:send-reminders`', $section);
        $this->assertMatchesRegularExpression('/`program:flyers`[^\n]*\*\*tidak diandalkan\*\*/', $section);
        $this->assertStringContainsString('docs/paket-e/E20-FLYER-HALAMAN-PROGRAM.md', $section);
    }

    // ------------------------------------------------------------ perilaku yang dikatakan dokumen

    public function test_simpan_pertama_atas_kursus_terbit_tanpa_catatan_mengonversi_sekali_lalu_hanya_memeriksa_tanda_tangan(): void
    {
        Storage::fake('public');
        $course = $this->course();
        Storage::disk('public')->put('thumbnails/kelas.jpg', $this->jpegBytes(1600, 2000, 92, 800));
        $optimizer = $this->countingOptimizer();

        ProgramFlyerCopies::refresh($course); // thumbnail tidak berubah, tetapi belum ada catatan
        $this->assertSame(1, $optimizer->made);

        ProgramFlyerCopies::refresh($course->fresh());
        ProgramFlyerCopies::refresh($course->fresh());
        $this->assertSame(1, $optimizer->made, 'sudah tercatat: hanya tanda tangan berkas yang diperiksa');
    }

    public function test_konversi_yang_gagal_tidak_dicatat_dan_diulang_pada_setiap_simpan_dengan_satu_peringatan_tiap_kali(): void
    {
        Storage::fake('public');
        Log::spy();
        $course = $this->course(['thumbnail' => 'thumbnails/animasi.gif']);
        ob_start();
        imagegif($this->gdImage(400, 500, 20));
        Storage::disk('public')->put('thumbnails/animasi.gif', (string) ob_get_clean());
        $optimizer = $this->countingOptimizer();

        foreach ([1, 2, 3] as $save) {
            ProgramFlyerCopies::refresh($course->fresh());
        }

        $this->assertSame(3, $optimizer->made, 'kegagalan tidak dicatat, jadi dicoba lagi pada tiap simpan');
        $this->assertNull($course->fresh()->page_content, 'tidak ada catatan untuk konversi yang gagal');
        $this->assertSame([], Storage::disk('public')->allFiles('program'));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'salinan WebP tidak dibuat'))->times(3);
    }
}
