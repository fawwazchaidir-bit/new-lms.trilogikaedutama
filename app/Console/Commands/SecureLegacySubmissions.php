<?php

namespace App\Console\Commands;

use App\Models\Submission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Audit C1-R2: pindahkan file tugas akhir lama dari disk 'public' ke disk privat 'local'
 * dan laporkan file mencurigakan (ekstensi di luar whitelist) tanpa menghapusnya.
 *
 * Aman dijalankan berulang. Path di database TIDAK berubah (SubmissionDownloadController
 * mencari di disk 'local' lebih dulu, lalu 'public').
 */
class SecureLegacySubmissions extends Command
{
    protected $signature = 'submissions:secure-legacy {--dry-run : Hanya laporkan, jangan memindahkan file}';

    protected $description = 'Pindahkan file tugas akhir lama ke disk privat dan laporkan file berekstensi mencurigakan';

    private const ALLOWED = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip', 'rar', 'jpg', 'jpeg', 'png'];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $public = Storage::disk('public');
        $local = Storage::disk('local');

        $moved = $skipped = $missing = 0;
        $suspicious = [];

        Submission::query()->whereNotNull('file_path')->orderBy('id')->chunkById(200, function ($submissions) use ($public, $local, $dry, &$moved, &$skipped, &$missing, &$suspicious) {
            foreach ($submissions as $submission) {
                $path = $submission->file_path;

                if ($local->exists($path)) {
                    // Sudah privat; bersihkan sisa salinan publik bila ada
                    if (!$dry && $public->exists($path) && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::ALLOWED, true)) {
                        $public->delete($path);
                    }
                    $skipped++;
                    continue;
                }

                if (!$public->exists($path)) {
                    $missing++;
                    $this->warn("Hilang: submission #{$submission->id} ({$path})");
                    continue;
                }

                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                if (!in_array($ext, self::ALLOWED, true)) {
                    $suspicious[] = "submission #{$submission->id}: {$path}";
                    continue; // jangan dipindah/dihapus: perlu diperiksa manual
                }

                if ($dry) {
                    $this->line("[dry-run] pindah: {$path}");
                    $moved++;
                    continue;
                }

                $stream = $public->readStream($path);
                $ok = $stream && $local->writeStream($path, $stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }

                if ($ok && $local->exists($path) && $local->size($path) === $public->size($path)) {
                    $public->delete($path);
                    $moved++;
                } else {
                    $this->error("Gagal memindahkan: {$path}");
                }
            }
        });

        // File yatim / berekstensi aneh di folder publik yang tidak tercatat di database
        foreach ($public->allFiles('submissions') as $file) {
            if (!in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::ALLOWED, true)) {
                $suspicious[] = "file di disk publik: {$file}";
            }
        }

        $this->info(($dry ? '[dry-run] ' : '') . "Dipindah: {$moved}, sudah privat: {$skipped}, hilang: {$missing}");

        if ($suspicious) {
            $this->newLine();
            $this->error('FILE MENCURIGAKAN (ekstensi di luar whitelist) — periksa manual, unduh sebagai bukti lalu hapus:');
            foreach (array_unique($suspicious) as $line) {
                $this->line(" - {$line}");
            }
            $this->warn('Jika ada file .php/.phtml/.phar/.html/.svg yang bukan buatan Anda, anggap server pernah disusupi: ganti password DB, APP_KEY, Server Key Midtrans, dan password SMTP.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
