<?php

namespace App\Console\Commands;

use App\Models\Certificate;
use App\Services\CertificatePdfCache;
use App\Support\CertificateSnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Paket E (E12): bangun ulang PDF sebuah sertifikat LAMA dengan templat 2 halaman "Course Content", TANPA mengubah kode sertifikat,
 * UUID, tanggal terbit, nilai akhir, dan predikat. Hanya dijalankan atas permintaan pemilik; selalu jalankan `--dry-run` lebih dulu. Tanpa `--force` perintah meminta konfirmasi.
 *
 * Sertifikat lama tidak punya snapshot modul. Yang dibekukan di sini adalah kurikulum kursus SAAT PERINTAH INI DIJALANKAN (bukan saat
 * sertifikat terbit): catat ini bila kurikulum pernah berubah. Sertifikat yang sudah berformat baru tidak disentuh.
 */
class ReissueCertificate extends Command
{
    protected $signature = 'certificates:reissue {code : Nomor sertifikat, mis. LMS-2026-00001} {--dry-run : Hanya tampilkan yang akan terjadi} {--force : Lewati pertanyaan konfirmasi}';

    protected $description = 'Bangun ulang PDF sertifikat lama dengan templat baru (kode, UUID, tanggal terbit, dan predikat tidak berubah)';

    public function handle(CertificatePdfCache $pdf): int
    {
        $certificate = Certificate::where('certificate_code', (string) $this->argument('code'))->where('status', 'published')->with('course')->first();

        if (! $certificate || ! $certificate->course) {
            $this->error('Sertifikat terbit dengan nomor itu tidak ditemukan.');

            return self::FAILURE;
        }

        if ($certificate->hasContentSnapshot()) {
            $this->info("{$certificate->certificate_code} sudah memakai templat baru dengan isi yang dibekukan saat terbit. Tidak ada yang diubah.");

            return self::SUCCESS;
        }

        $snapshot = CertificateSnapshot::forCourse($certificate->course);
        $dryRun = (bool) $this->option('dry-run');

        $this->line(($dryRun ? '[DRY-RUN] ' : '').'Sertifikat '.$certificate->certificate_code);
        $this->line('  UUID, tanggal terbit, nilai akhir, predikat : tetap ('.$certificate->issued_at?->toDateString().', '.($certificate->final_score ?? '-').', "'.$certificate->grade.'")');
        $this->line('  Isi halaman 2 (kurikulum SAAT INI, bukan saat terbit): '.count($snapshot['modules']).' modul'.($snapshot['material_basis'] ? ', dasar materi terisi' : ', dasar materi kosong'));

        if ($dryRun) {
            $this->info('Dry-run: tidak ada yang diubah.');

            return self::SUCCESS;
        }

        // Perintah ini menulis ke sertifikat yang sudah terbit: minta konfirmasi kecuali --force (tanpa terminal interaktif, jawabannya tidak).
        if (! $this->option('force') && ! $this->confirm('Bangun ulang sertifikat '.$certificate->certificate_code.' dengan templat baru? Isi halaman 2 dibekukan dari kurikulum SAAT INI.', false)) {
            $this->warn('Dibatalkan. Tidak ada yang diubah (tambahkan --force untuk melewati pertanyaan ini).');

            return self::SUCCESS;
        }

        $before = $certificate->only(['certificate_code', 'uuid', 'issued_at', 'final_score', 'grade']);

        $certificate->content_snapshot = $snapshot;
        $certificate->save();

        // Tulisan di atas tidak boleh menyentuh identitas dan hasil sertifikat.
        if ($certificate->fresh()->only(['certificate_code', 'uuid', 'issued_at', 'final_score', 'grade']) != $before) {
            Log::critical('certificates:reissue mengubah kolom yang seharusnya tetap', ['certificate_id' => $certificate->id]);
            $this->error('Kolom identitas sertifikat berubah di luar rencana; periksa log.');

            return self::FAILURE;
        }

        Log::info('Sertifikat dibangun ulang dengan templat baru', ['certificate_id' => $certificate->id, 'code' => $certificate->certificate_code]);

        try {
            $pdf->ensure($certificate->fresh());
            $this->info('PDF dibangun ulang dengan templat baru.');
        } catch (Throwable $e) {
            // Isi sudah tersimpan; PDF akan dibuat saat diunduh berikutnya.
            Log::warning('PDF sertifikat belum bisa dibangun setelah reissue', ['certificate_id' => $certificate->id, 'exception' => $e::class]);
            $this->warn('Isi tersimpan, tetapi PDF belum bisa dibangun sekarang; dibuat saat sertifikat diunduh.');
        }

        return self::SUCCESS;
    }
}
