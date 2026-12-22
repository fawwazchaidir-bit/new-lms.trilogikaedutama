<?php

namespace Tests\Feature\Fms;

use Tests\TestCase;

/**
 * L-7b (minor #50): baris cron FMS BARU (`fms:outbox-prune` dan `fms:notify-review`) di dokumen operasi memakai `flock -n` supaya
 * eksekusi yang masih berjalan membuat eksekusi berikutnya dilewati, bukan menumpuk. Permintaan pemilik hanya untuk baris BARU:
 * baris `fms:send-outbox` yang sudah ada di origin/main TIDAK diberi awalan (tinjauan RT-KEP-4: jalur `flock` di cPanel belum
 * terverifikasi dan kunci yang dipegang proses macet tidak kedaluwarsa, sedangkan klaim baris kedaluwarsa sendiri; U-42). Tes dokumen:
 * bentuk baris diperiksa sebagai teks (tidak ada cPanel di sini; `flock` di cPanel belum diverifikasi dan itu dinyatakan di dokumen).
 * Baris worker antrean di docs/ops/CRON-CPANEL.md bagian 2 tidak berubah.
 */
class FmsCronFlockDocsTest extends TestCase
{
    private const CRON_DOC = 'docs/ops/CRON-CPANEL.md';

    private const SUMMARY_DOC = 'docs/paket-fms/L1-L6-OUTBOX-FMS.md';

    private function read(string $path): string
    {
        $content = file_get_contents(base_path($path));
        $this->assertIsString($content, $path);

        return $content;
    }

    /** @return list<string> baris crontab (jadwal + perintah) yang memanggil `artisan fms:...` */
    private function fmsCronLines(string $document): array
    {
        preg_match_all('/^(?:[0-9*\/,-]+\s+){5}.*artisan fms:[a-z-]+.*$/m', $document, $matches);

        return array_map('trim', $matches[0]);
    }

    /** @return list<string> */
    private function lockFilesOf(array $lines): array
    {
        return array_map(function (string $line): string {
            preg_match('#/usr/bin/flock -n "\$HOME/(\.[a-z-]+\.lock)"#', $line, $m);

            return $m[1] ?? '';
        }, $lines);
    }

    public function test_baris_cron_baru_memakai_flock_n_dengan_berkas_kunci_di_home_dan_pengirim_tidak(): void
    {
        $lines = $this->fmsCronLines($this->read(self::CRON_DOC));

        $this->assertCount(3, $lines, 'tepat tiga baris cron FMS: send-outbox, outbox-prune, notify-review');

        $sender = array_values(array_filter($lines, fn (string $line) => str_contains($line, 'fms:send-outbox')));
        $this->assertSame(['* * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:send-outbox --limit=25 >> ~/fms-outbox.log 2>&1'], $sender, 'baris pengirim persis seperti di origin/main (tanpa flock)');
        $this->assertStringNotContainsString('flock', $sender[0]);

        $new = array_values(array_filter($lines, fn (string $line) => ! str_contains($line, 'fms:send-outbox')));
        $this->assertCount(2, $new, 'dua baris BARU: prune dan notify');
        foreach ($new as $line) {
            $this->assertMatchesRegularExpression('#^\S+\s+\S+\s+\S+\s+\S+\s+\S+\s+/usr/bin/flock -n "\$HOME/\.[a-z-]+\.lock" /usr/local/bin/ea-php82 <APP>/artisan fms:[a-z-]+#', $line, $line);
            $this->assertStringNotContainsString('/tmp', $line, 'berkas kunci di $HOME, bukan /tmp bersama');
            $this->assertMatchesRegularExpression('#>> ~/fms-[a-z]+\.log 2>&1$#', $line, 'keluaran tetap dialihkan ke log di home');
        }
    }

    public function test_berkas_kunci_berbeda_per_entri_dan_tidak_berbagi_dengan_yang_lain(): void
    {
        $locks = $this->lockFilesOf(array_values(array_filter(
            $this->fmsCronLines($this->read(self::CRON_DOC)),
            fn (string $line) => ! str_contains($line, 'fms:send-outbox'),
        )));

        $this->assertNotContains('', $locks);
        $this->assertCount(2, array_unique($locks), 'kunci bersama membuat satu perintah menghalangi yang lain');
        $this->assertEqualsCanonicalizing(['.fms-outbox-prune.lock', '.fms-notify-review.lock'], $locks);
    }

    public function test_perintah_dan_jadwal_tidak_berubah_selain_awalan_flock(): void
    {
        $lines = $this->fmsCronLines($this->read(self::CRON_DOC));
        $normalized = array_map(fn (string $line) => preg_replace('#/usr/bin/flock -n "\$HOME/\.[a-z-]+\.lock" #', '', $line), $lines);

        $this->assertEqualsCanonicalizing([
            '* * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:send-outbox --limit=25 >> ~/fms-outbox.log 2>&1',
            '17 2 * * * /usr/local/bin/ea-php82 <APP>/artisan fms:outbox-prune >> ~/fms-prune.log 2>&1',
            '5 * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:notify-review >> ~/fms-notify.log 2>&1',
        ], $normalized);
    }

    public function test_ringkasan_l1_l6_bagian_4_memuat_baris_yang_sama(): void
    {
        $this->assertEqualsCanonicalizing(
            $this->fmsCronLines($this->read(self::CRON_DOC)),
            $this->fmsCronLines($this->read(self::SUMMARY_DOC)),
            'dua dokumen tidak boleh berbeda satu karakter pun pada baris cron',
        );
    }

    public function test_baris_worker_antrean_tidak_disentuh(): void
    {
        $doc = $this->read(self::CRON_DOC);

        preg_match_all('/^.*queue:work.*$/m', $doc, $matches);
        $this->assertNotEmpty($matches[0], 'prasyarat: baris worker ada di dokumen');
        foreach (array_filter($matches[0], fn (string $line) => preg_match('/^\s*[0-9*]/', $line) === 1) as $line) {
            $this->assertStringNotContainsString('flock', $line, 'baris worker produksi tidak diubah');
        }
    }

    public function test_dokumen_menyatakan_flock_belum_diverifikasi_dan_menyebut_jalan_keluarnya(): void
    {
        $doc = $this->read(self::CRON_DOC);

        $this->assertStringContainsString('belum diverifikasi di cPanel produksi', $doc);
        $this->assertStringContainsString('command -v flock', $doc);
        $this->assertStringContainsString('tanpa** awalan', $doc, 'jalan keluar bila flock tidak ada');
        $this->assertStringContainsString('klaim baris', $doc, 'pengaman kedua tetap ada');
        $this->assertStringContainsString('hanya untuk dua baris cron BARU', $doc, 'flock tidak diperluas ke pengirim (U-42)');
        $this->assertStringContainsString('`-n` = tidak menunggu', $doc);

        $summary = $this->read(self::SUMMARY_DOC);
        $this->assertStringContainsString('Belum diverifikasi di cPanel produksi', $summary);
        $this->assertStringContainsString('command -v flock', $summary);
    }

    public function test_dokumen_tidak_mengklaim_kunci_selalu_lepas_dan_menjelaskan_proses_macet_dan_pemulihannya(): void
    {
        $doc = $this->read(self::CRON_DOC);

        $this->assertStringNotContainsString('tidak ada kunci basi yang menghalangi selamanya', $doc, 'klaim lama tidak benar untuk proses yang macet');
        $this->assertStringContainsString('Proses yang MACET', $doc);
        $this->assertStringContainsString('tidak melepas kunci', $doc);
        $this->assertStringContainsString('tanpa suara', $doc);
        $this->assertStringContainsString('ps -u "$USER"', $doc, 'langkah mencari proses yang menggantung lewat terminal cPanel');
        $this->assertStringContainsString('hapus awalan `flock` dari baris itu **sementara**', $doc, 'jalan keluar tanpa terminal');
        $this->assertStringContainsString('command -v timeout', $doc, 'timeout hanya opsi yang belum diverifikasi');

        $summary = $this->read(self::SUMMARY_DOC);
        $this->assertStringContainsString('Proses yang macet tidak melepas kunci', $summary);
    }

    public function test_dokumen_menyatakan_migrasi_l7b_sebelum_saklar_dinyalakan(): void
    {
        foreach ([self::CRON_DOC, self::SUMMARY_DOC] as $path) {
            $doc = $this->read($path);

            $this->assertMatchesRegularExpression('/migrasi L-7b|L-7b.*migrate|php artisan migrate.*L-7b/s', $doc, $path);
            $this->assertStringContainsString('FMS_SYNC_ENABLED', $doc, $path);
        }

        $this->assertStringContainsString('Jalankan `php artisan migrate` (migrasi L-7b) sebelum menyalakan saklar', $this->read(self::CRON_DOC));
    }

    public function test_dokumen_tidak_memuat_rahasia_key_id_atau_data_pembeli(): void
    {
        foreach ([self::CRON_DOC, self::SUMMARY_DOC, 'docs/paket-fms/L7B-LATIHAN-MIGRASI.md', 'docs/paket-fms/USULAN-KEPUTUSAN-L7.md'] as $path) {
            $doc = $this->read($path);

            $this->assertDoesNotMatchRegularExpression('/fmss_[A-Za-z0-9_-]{8,}|fmsk_[A-Za-z0-9]{12,}/', $doc, $path.': tidak ada rahasia atau Key ID');
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z0-9._-]+@(?!example\.test|b\.com\b)[A-Za-z0-9.-]+\.[a-z]{2,}/', preg_replace('/`[^`]*`/', '', $doc), $path.': tidak ada alamat email nyata');
        }
    }
}
