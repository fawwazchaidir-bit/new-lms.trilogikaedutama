<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Support\FlyerOptimizer;
use App\Support\ProgramPosterCopies;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * L-15: salinan WebP (lebar maks 1280 px untuk hero dan 640 px untuk kartu ponsel) untuk sampul video pratinjau yang SUDAH diunggah
 * admin sebelum L-15 (`page_content.preview_poster`). Sampul yang diunggah sesudah L-15 otomatis punya salinan saat disimpan;
 * perintah ini hanya untuk yang lama. DIJALANKAN MANUAL oleh pemilik, sekali setelah deploy, dan TIDAK dijadwalkan (produksi tidak memasang `schedule:run`,
 * dan routes/console.php sengaja tidak diubah):
 *
 *   php artisan program:posters --dry-run     (hanya melaporkan, tanpa menulis apa pun)
 *   php artisan program:posters               (membuat salinan)
 *   php artisan program:posters               (ulang: harus "salinan baru 0")
 *
 * Pola program:flyers: idempoten, --dry-run tanpa berkas/data/log, satu kursus gagal tidak menghentikan yang lain, berkas asli tidak
 * pernah diubah atau dihapus, keluaran tanpa data pribadi. Memproses kursus semua status (kursus draf yang kelak terbit sudah siap).
 * Perintah terpisah dari program:flyers karena keluaran dan kode keluar program:flyers dikunci tes; keduanya tidak saling mengubah.
 */
class ProgramPosters extends Command
{
    protected $signature = 'program:posters {--dry-run : Hanya laporkan kursus dan perkiraan: tidak menulis berkas dan tidak mengubah data}';

    protected $description = 'Buat salinan WebP ringan (lebar maks 1280 px dan 640 px) dari sampul video pratinjau unggahan admin (idempoten, jalankan manual)';

    public function handle(FlyerOptimizer $optimizer): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->info($dryRun
            ? '[DRY-RUN] Hanya menghitung: tidak ada berkas ditulis dan tidak ada data diubah.'
            : 'Membuat salinan WebP untuk sampul pratinjau unggahan yang belum punya salinan.');

        if (! $optimizer->webpAvailable()) {
            $this->error('GD di server ini tanpa dukungan WebP: salinan tidak bisa dibuat. Halaman program tetap memakai berkas asli.');

            return self::FAILURE;
        }

        $counts = ['dibuat' => 0, 'asli_cukup' => 0, 'dilewati' => 0, 'gagal' => 0];
        $total = 0;

        Course::query()->whereNotNull('page_content')->orderBy('id')->chunkById(50, function ($courses) use ($optimizer, $dryRun, &$counts, &$total) {
            foreach ($courses as $course) {
                // Hanya kursus yang page_content-nya memuat sampul: kursus lain tidak dihitung sebagai "diperiksa".
                if (! is_array($course->page_content) || ! is_string($course->page_content['preview_poster'] ?? null) || $course->page_content['preview_poster'] === '') {
                    continue;
                }

                $total++;
                $counts[$this->process($course, $optimizer, $dryRun)]++;
            }
        });

        $this->newLine();
        $this->line($dryRun
            ? sprintf('Ringkasan (DRY-RUN): kursus bersampul diperiksa %d | akan dibuat %d | asli sudah cukup %d | dilewati %d | akan gagal %d',
                $total, $counts['dibuat'], $counts['asli_cukup'], $counts['dilewati'], $counts['gagal'])
            : sprintf('Ringkasan: kursus bersampul diperiksa %d | salinan baru %d | asli sudah cukup %d | dilewati %d | gagal %d',
                $total, $counts['dibuat'], $counts['asli_cukup'], $counts['dilewati'], $counts['gagal']));

        if ($counts['gagal'] > 0) {
            $this->warn('Kursus yang gagal tetap memakai berkas asli (halaman tidak error); peringatannya ada di log. Jalankan lagi setelah berkasnya diperbaiki.');
        }

        return self::SUCCESS;
    }

    /** Proses satu kursus dan cetak satu baris. Mengembalikan kunci hitungan: dibuat, asli_cukup, dilewati, atau gagal. */
    private function process(Course $course, FlyerOptimizer $optimizer, bool $dryRun): string
    {
        // Hanya slug dan id: tanpa data pribadi.
        $label = sprintf('%s (id %d)', $course->slug, $course->id);

        try {
            $result = ProgramPosterCopies::sync($course, ! $dryRun, $optimizer);
        } catch (Throwable $e) {
            $this->line(sprintf('  - %s: GAGAL (galat tak terduga). Halaman tetap memakai berkas asli.', $label));
            $dryRun || Log::warning('Sampul pratinjau: kursus dilewati karena galat tak terduga.', ['kursus' => $course->id, 'galat' => class_basename($e)]);

            return 'gagal';
        }

        $kb = fn (?int $bytes) => $bytes === null ? '-' : number_format($bytes / 1024, 0, ',', '.').' KB';
        $info = $result['info'] ?? [];

        switch ($result['status']) {
            case ProgramPosterCopies::SKIPPED:
                $this->line(sprintf('  - %s: dilewati (%s)', $label, $result['reason'] ?? ''));

                return 'dilewati';

            case ProgramPosterCopies::FAILED:
                $this->line(sprintf('  - %s: GAGAL (%s). Halaman tetap memakai berkas asli.', $label, $result['reason'] ?? ''));

                return 'gagal';

            case ProgramPosterCopies::ORIGINAL_ENOUGH:
                $this->line(sprintf('  - %s: sampul %s, %dx%d; salinan WebP tidak lebih ringan, berkas asli dipakai.',
                    $label, $kb($info['source_bytes'] ?? null), $info['source_width'] ?? 0, $info['source_height'] ?? 0));

                return 'asli_cukup';

            default:
                $this->line(sprintf('  - %s: sampul %s, %dx%d -> WebP %s, ponsel %s%s',
                    $label, $kb($info['source_bytes'] ?? null), $info['source_width'] ?? 0, $info['source_height'] ?? 0,
                    isset($result['record']['web']) ? $info['width'].'px '.$kb($info['bytes'] ?? null) : 'asli', // salinan 1280 px; asli bila tidak lebih ringan
                    isset($result['record']['web_sm']) ? ($info['small_width'] ?? 0).'px '.$kb($info['small_bytes'] ?? null) : 'asli', // salinan 640 px (S20)
                    $dryRun ? ' (perkiraan)' : ''));

                return 'dibuat';
        }
    }
}
