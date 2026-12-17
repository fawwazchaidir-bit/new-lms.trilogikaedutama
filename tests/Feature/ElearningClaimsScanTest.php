<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Paket E (E11 butir 4): tidak ada teks di LMS (view, email, notifikasi) yang menjanjikan Sertifikat Kompetensi
 * BNSP, gelar CPT, atau sesi live untuk produk e-learning. Daftar pola ada di config('program_pages.forbidden_phrases').
 *
 * Pengecualian tunggal: blok perbandingan, yang memang menjelaskan program BNSP sebagai program TERPISAH.
 * Yang dipindai adalah berkas sumber statis. Isi yang diketik admin (mis. "Apa yang Anda dapatkan?") adalah urusan
 * E0 (konten) dan tidak terjangkau tes ini.
 */
class ElearningClaimsScanTest extends TestCase
{
    private const EXCEPTIONS = [
        'resources/views/components/program/compare.blade.php',
    ];

    /** @return list<string> */
    private function patterns(): array
    {
        return (array) config('program_pages.forbidden_phrases');
    }

    private function patternMatches(string $pattern, string $text): bool
    {
        return preg_match('~'.str_replace('~', '\~', $pattern).'~iu', $text) === 1;
    }

    /** @return list<string> jalur relatif berkas yang dipindai */
    private function scannedFiles(): array
    {
        $roots = ['resources/views', 'app/Notifications', 'lang'];
        $files = [];

        foreach ($roots as $root) {
            if (! File::isDirectory(base_path($root))) {
                continue;
            }

            foreach (File::allFiles(base_path($root)) as $file) {
                if (! preg_match('/\.(php|json)$/', $file->getFilename())) {
                    continue;
                }

                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
                if (! in_array($relative, self::EXCEPTIONS, true)) {
                    $files[] = $relative;
                }
            }
        }

        return $files;
    }

    public function test_semua_pola_terlarang_valid(): void
    {
        $this->assertNotEmpty($this->patterns());

        foreach ($this->patterns() as $pattern) {
            $this->assertNotFalse(@preg_match('~'.str_replace('~', '\~', $pattern).'~iu', ''), "Pola tidak valid: {$pattern}");
        }
    }

    public function test_pemindai_menangkap_janji_yang_dilarang(): void
    {
        $contoh = [
            'Pelatihan dengan sesi live bersama trainer',
            'Anda mendapat Sertifikat Kompetensi BNSP',
            'Sertifikat Kompetensi Nasional dari BNSP',
            'Hak menyandang gelar non-akademik CPT',
            'Anda berhak atas gelar CPT',
            'Dibimbing Master Trainer BNSP',
            'Pin Trainer by BNSP',
            'Sertifikat Pelatihan Resmi 16 JPL',
            'Pendampingan alumni seumur hidup',
            'Pelatihan dibimbing langsung',
        ];

        foreach ($contoh as $teks) {
            $this->assertTrue($this->anyMatch($teks), "Seharusnya ditandai: {$teks}");
        }
    }

    public function test_pemindai_membiarkan_penyangkalan_dan_teks_biasa(): void
    {
        $aman = [
            'Kelas e-learning tanpa sesi live',
            'Tidak ada sesi live pada kelas ini',
            'Ini bukan sesi live',
            'Sertifikat penyelesaian ber-QR',
            'Daftar Sertifikasi BNSP',
            'Anda memenuhi syarat untuk mengikuti Sertifikasi Kompetensi BNSP',
            'Jam belajar fleksibel',
        ];

        foreach ($aman as $teks) {
            $this->assertFalse($this->anyMatch($teks), "Seharusnya lolos: {$teks}");
        }
    }

    private function anyMatch(string $text): bool
    {
        foreach ($this->patterns() as $pattern) {
            if ($this->patternMatches($pattern, $text)) {
                return true;
            }
        }

        return false;
    }

    public function test_tidak_ada_janji_terlarang_di_view_email_dan_notifikasi(): void
    {
        $files = $this->scannedFiles();
        $this->assertNotEmpty($files, 'Pemindai tidak menemukan berkas sama sekali.');

        $violations = [];
        foreach ($files as $relative) {
            $lines = preg_split('/\R/', (string) file_get_contents(base_path($relative)));

            foreach ($lines as $number => $line) {
                foreach ($this->patterns() as $pattern) {
                    if ($this->patternMatches($pattern, $line)) {
                        $violations[] = sprintf('%s:%d  [%s]  %s', $relative, $number + 1, $pattern, trim($line));
                    }
                }
            }
        }

        $this->assertSame([], $violations, "Teks yang menjanjikan program BNSP untuk produk e-learning:\n".implode("\n", $violations));
    }

    public function test_pengecualian_hanya_blok_perbandingan_dan_berkasnya_ada(): void
    {
        foreach (self::EXCEPTIONS as $relative) {
            $this->assertFileExists(base_path($relative));
        }

        $this->assertSame(['resources/views/components/program/compare.blade.php'], self::EXCEPTIONS);
    }
}
