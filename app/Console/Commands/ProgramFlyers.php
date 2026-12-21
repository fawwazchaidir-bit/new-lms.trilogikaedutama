<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Support\FlyerOptimizer;
use App\Support\ProgramFlyerCopies;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Paket E (E20): salinan WebP ringan (lebar maks 800 px) untuk `courses.thumbnail` yang dipakai sebagai flyer halaman program.
 * DIJALANKAN MANUAL (produksi tidak memasang `schedule:run` untuk LMS, lihat docs/ops/CRON-CPANEL.md bagian 1): sekali setelah deploy
 * (`php artisan program:flyers --dry-run`, lalu `php artisan program:flyers`, lalu sekali lagi = salinan baru 0), dan setiap kali
 * thumbnail kursus diganti DI LUAR admin (File Manager cPanel, perubahan data langsung). Thumbnail yang disimpan lewat admin
 * (Courses dan Edit kursus) otomatis mendapat salinan lewat ProgramFlyerCopies::refresh, jadi perintah ini bukan jalur harian.
 * Logikanya ada di ProgramFlyerCopies (dipakai bersama hook admin); kelas ini hanya memilih kursus dan mencetak laporan.
 *
 *  - Hanya kursus TERBIT (satu-satunya yang dilayani halaman program) yang punya thumbnail berkas lokal di disk publik.
 *    Kursus draf dilewati; jalankan lagi setelah terbit (perintah idempoten).
 *  - Dilewati: sudah punya flyer unggahan (yang berkasnya ada), thumbnail URL luar, berkas tidak ada, atau sudah punya catatan
 *    salinan untuk thumbnail yang SAMA (jalur sama DAN berkas belum ditimpa: ukuran + waktu ubahnya dicatat). Thumbnail yang
 *    diganti atau ditimpa sesudah salinan dibuat dianggap belum punya salinan; salinan lama dihapus saat yang baru dibuat.
 *  - Kegagalan satu kursus (berkas rusak, galat tak terduga) tidak menghentikan yang lain: dihitung `gagal`, kursus berikutnya
 *    tetap diproses.
 *  - Berkas thumbnail asli TIDAK PERNAH diubah atau dihapus. Satu-satunya yang ditulis: `program/{id}/flyer/thumb-*.webp` dan
 *    catatannya di `courses.page_content.flyer_thumb`.
 *  - `--dry-run`: menghitung (termasuk perkiraan ukuran salinan di memori) tanpa menulis berkas, mengubah data, atau mencatat log.
 *  - Idempoten: jalan kedua melaporkan 0 salinan baru. Thumbnail yang sudah cukup ringan dicatat ("asli sudah cukup") agar tidak
 *    dicoba lagi. Konversi yang gagal tidak dicatat: dicoba lagi pada jalan berikutnya.
 *  - Kode keluar: 0 bila perintah berjalan, walau sebagian kursus gagal (jumlahnya dilaporkan; halaman tetap memakai berkas asli,
 *    jadi tidak ada yang rusak). 1 hanya bila GD di server tanpa dukungan WebP (perintah tidak bisa bekerja sama sekali).
 *  - Pencatatan hasil memakai transaksi + baca-ulang terkunci dan hanya mengubah kunci `flyer_thumb`: simpanan admin selama
 *    konversi tidak tertimpa. Hasil yang basi (kursus dihapus, thumbnail diganti atau ditimpa selama konversi) tidak dicatat,
 *    salinan yatim yang baru ditulis dihapus, dan kursusnya dihitung `dilewati` (bukan galat).
 *  - Keluaran: slug, id, ukuran berkas. Tanpa data pembeli atau pengguna.
 */
class ProgramFlyers extends Command
{
    protected $signature = 'program:flyers {--dry-run : Hanya laporkan kursus dan perkiraan: tidak menulis berkas dan tidak mengubah data}';

    protected $description = 'Buat salinan WebP ringan (lebar maks 800 px) dari thumbnail kursus untuk flyer halaman program (idempoten)';

    public function handle(FlyerOptimizer $optimizer): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $this->info($dryRun
            ? '[DRY-RUN] Hanya menghitung: tidak ada berkas ditulis dan tidak ada data diubah.'
            : 'Membuat salinan WebP untuk thumbnail kursus terbit yang belum punya salinan.');

        if (! $optimizer->webpAvailable()) {
            $this->error('GD di server ini tanpa dukungan WebP: salinan tidak bisa dibuat. Halaman program tetap memakai berkas asli.');

            return self::FAILURE;
        }

        $counts = ['dibuat' => 0, 'asli_cukup' => 0, 'dilewati' => 0, 'gagal' => 0];
        $total = 0;

        Course::query()
            ->where('status', 'published')
            ->whereNotNull('thumbnail')
            ->where('thumbnail', '!=', '')
            ->orderBy('id')
            ->chunkById(50, function ($courses) use ($optimizer, $dryRun, &$counts, &$total) {
                foreach ($courses as $course) {
                    $total++;
                    $counts[$this->guarded($course, $optimizer, $dryRun)]++;
                }
            });

        $this->newLine();
        $this->line($dryRun
            ? sprintf('Ringkasan (DRY-RUN): kursus diperiksa %d | akan dibuat %d | asli sudah cukup %d | dilewati %d | akan gagal %d', $total, $counts['dibuat'], $counts['asli_cukup'], $counts['dilewati'], $counts['gagal'])
            : sprintf('Ringkasan: kursus diperiksa %d | salinan baru %d | asli sudah cukup %d | dilewati %d | gagal %d', $total, $counts['dibuat'], $counts['asli_cukup'], $counts['dilewati'], $counts['gagal']));

        if ($counts['gagal'] > 0) {
            $this->warn('Kursus yang gagal tetap memakai berkas asli (halaman tidak error); peringatannya ada di log. Jalankan lagi setelah berkasnya diperbaiki.');
        }

        return self::SUCCESS;
    }

    /**
     * Satu kursus tidak boleh menghentikan yang lain: galat tak terduga (DB, disk, berkas yang berubah di tengah jalan) dihitung
     * gagal. Pesan pengecualian tidak dicetak (bisa memuat jalur atau data); log hanya berisi id kursus dan kelas galatnya.
     *
     * @return 'dibuat'|'asli_cukup'|'dilewati'|'gagal'
     */
    private function guarded(Course $course, FlyerOptimizer $optimizer, bool $dryRun): string
    {
        try {
            return $this->process($course, $optimizer, $dryRun);
        } catch (Throwable $e) {
            $this->line(sprintf('  - %s (id %d): GAGAL (galat tak terduga). Halaman tetap memakai berkas asli.', $course->slug, $course->id));

            if (! $dryRun) {
                Log::warning('Flyer program: kursus dilewati karena galat tak terduga.', ['kursus' => $course->id, 'galat' => class_basename($e)]);
            }

            return 'gagal';
        }
    }

    /**
     * Proses satu kursus lewat layanan bersama lalu cetak barisnya. Keluaran sama seperti sebelum logika dipindah ke layanan.
     *
     * @return 'dibuat'|'asli_cukup'|'dilewati'|'gagal'
     */
    private function process(Course $course, FlyerOptimizer $optimizer, bool $dryRun): string
    {
        $label = sprintf('%s (id %d)', $course->slug, $course->id);
        $result = ProgramFlyerCopies::sync($course, ! $dryRun, $optimizer);
        $kb = fn (int $bytes) => number_format($bytes / 1024, 0, ',', '.').' KB';
        $source = isset($result['source_bytes']) ? sprintf('%s, %dx%d', $kb($result['source_bytes']), $result['source_width'] ?? 0, $result['source_height'] ?? 0) : '?';

        switch ($result['status']) {
            case ProgramFlyerCopies::SKIPPED:
                return $this->skip($label, (string) ($result['reason'] ?? ''));

            case ProgramFlyerCopies::FAILED:
                $this->line(sprintf('  - %s: GAGAL (%s). Halaman tetap memakai berkas asli.', $label, $result['reason'] ?? ''));

                return 'gagal';

            case ProgramFlyerCopies::ORIGINAL_ENOUGH:
                $this->line(sprintf('  - %s: thumbnail %s; salinan WebP tidak lebih ringan (%s), berkas asli dipakai.', $label, $source, $kb((int) $result['bytes'])));

                return 'asli_cukup';

            default:
                $this->line(sprintf('  - %s: thumbnail %s -> salinan WebP %dx%d, %s%s', $label, $source, $result['width'], $result['height'], $kb((int) $result['bytes']), $dryRun ? ' (perkiraan)' : ''));

                return 'dibuat';
        }
    }

    private function skip(string $label, string $reason): string
    {
        $this->line(sprintf('  - %s: dilewati (%s)', $label, $reason));

        return 'dilewati';
    }
}
