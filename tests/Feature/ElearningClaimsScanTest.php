<?php

namespace Tests\Feature;

use App\Support\ProgramClaims;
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

    /**
     * Audit E6 (MINOR): isi per kursus di config/program_pages.php ikut dipindai. Pengecualian yang disengaja dan terbatas:
     * deskripsi program BNSP terpisah (`certification_lines`, `upsell_title`, `upsell_text`), pertanyaan FAQ (menanyakan
     * hal yang dijawab "tidak"), dan jawaban FAQ yang hanya tampil bila kursus punya program BNSP (`only_with_certification`).
     *
     * @return array<string, string> jalur => teks
     */
    private function configTexts(): array
    {
        $allowedKeys = ['certification_lines', 'upsell_title', 'upsell_text'];
        $texts = [];

        $walk = function ($node, string $path, bool $exempt) use (&$walk, &$texts, $allowedKeys) {
            if (is_array($node) && isset($node['a'], $node['q'])) {          // butir FAQ
                $exempt = $exempt || ! empty($node['only_with_certification']);
                $node = ['a' => $node['a']];                                  // pertanyaan dikecualikan
            }

            if (is_array($node)) {
                foreach ($node as $key => $value) {
                    $walk($value, $path.'.'.$key, $exempt || in_array($key, $allowedKeys, true));
                }

                return;
            }

            if (is_string($node) && ! $exempt) {
                $texts[$path] = $node;
            }
        };

        $walk(config('program_pages.courses'), 'program_pages.courses', false);
        $walk(['ack' => config('checkout.elearning_ack_text')], 'checkout', false);

        return $texts;
    }

    public function test_isi_per_kursus_di_config_tidak_menjanjikan_program_bnsp(): void
    {
        $texts = $this->configTexts();
        $this->assertNotEmpty($texts);

        $violations = [];
        foreach ($texts as $path => $text) {
            foreach ($this->patterns() as $pattern) {
                if ($this->patternMatches($pattern, $text)) {
                    $violations[] = "{$path} [{$pattern}] {$text}";
                }
            }
        }

        $this->assertSame([], $violations, "Isi config yang menjanjikan program BNSP untuk produk e-learning:\n".implode("\n", $violations));
    }

    public function test_pemindai_config_menangkap_pelanggaran_dan_menghormati_pengecualian(): void
    {
        config(['program_pages.courses.uji' => [
            'subtitle' => 'Dapatkan Sertifikat Kompetensi BNSP setelah lulus',                     // dilarang
            'certification_lines' => ['Sertifikat Kompetensi BNSP bila kompeten'],                 // pengecualian
            'upsell_title' => 'Ingin gelar CPT?',                                                   // pengecualian
            'faq' => [
                ['q' => 'Apakah ada sesi live?', 'a' => 'Tidak ada sesi live.'],                   // pertanyaan dikecualikan, jawaban penyangkalan
                ['q' => 'BNSP?', 'a' => 'Sertifikat Kompetensi BNSP diperoleh di web utama.', 'only_with_certification' => true],
                ['q' => 'Apa yang didapat?', 'a' => 'Anda mendapat gelar CPT.'],                   // dilarang
            ],
        ]]);

        $texts = array_filter($this->configTexts(), fn ($path) => str_starts_with($path, 'program_pages.courses.uji'), ARRAY_FILTER_USE_KEY);
        $flagged = [];
        foreach ($texts as $path => $text) {
            $flagged[$path] = $this->anyMatch($text);
        }

        $this->assertSame([
            'program_pages.courses.uji.subtitle' => true,
            'program_pages.courses.uji.faq.0.a' => false,
            'program_pages.courses.uji.faq.2.a' => true,
        ], $flagged);
    }

    /**
     * Keputusan pemilik 17 Des 2026 (audit #31, bagian 3.1): klaim bersyarat ("sertifikat 2 halaman", "bonus", "kode
     * potongan/diskon/alumni") juga dipindai pada isi config/program_pages.php dengan kondisi bawaan (semua fitur belum
     * aktif, kursus tanpa pelajaran bonus). Satu-satunya pengecualian: `class_bonus_text`, yang hanya tampil bila kursus punya
     * pelajaran bonus (ProgramPage::classLines), jadi kata "bonus" di sana benar saat tampil.
     *
     * @return array<string, string> jalur => teks
     */
    private function conditionalConfigTexts(): array
    {
        $texts = array_filter($this->configTexts(), fn (string $path) => ! str_ends_with($path, '.class_bonus_text'), ARRAY_FILTER_USE_KEY);

        // Pengaturan di luar `courses` (mis. teks jejaring alumni, teks masa akses) ikut dipindai.
        $walk = function ($node, string $path) use (&$walk, &$texts) {
            if (is_array($node)) {
                foreach ($node as $key => $value) {
                    if ($path === 'program_pages' && in_array($key, ['courses', 'forbidden_phrases'], true)) {
                        continue;
                    }

                    $walk($value, $path.'.'.$key);
                }
            } elseif (is_string($node)) {
                $texts[$path] = $node;
            }
        };
        $walk(config('program_pages'), 'program_pages');

        return $texts;
    }

    public function test_isi_config_tidak_memuat_klaim_bersyarat_saat_fitur_belum_aktif(): void
    {
        config(['program_pages.certificate_two_pages' => false, 'program_pages.alumni_codes_redeemable' => false]);
        $claims = ProgramClaims::blockedClaims(null);
        $this->assertSame(['two_pages', 'bonus', 'alumni_code'], array_keys($claims));

        $violations = [];
        foreach ($this->conditionalConfigTexts() as $path => $text) {
            foreach ($claims as $name => $claim) {
                if (preg_match('~'.str_replace('~', '\~', $claim['pattern']).'~iu', $text) === 1) {
                    $violations[] = "{$path} [{$name}] {$text}";
                }
            }
        }

        $this->assertSame([], $violations, "Isi config yang menjanjikan fitur yang belum aktif:\n".implode("\n", $violations));
    }

    public function test_pemindai_klaim_bersyarat_menangkap_pelanggaran_dan_menghormati_pengecualian(): void
    {
        config(['program_pages.certificate_two_pages' => false, 'program_pages.alumni_codes_redeemable' => false, 'program_pages.courses.uji' => [
            'subtitle' => 'Dapatkan sertifikat 2 halaman',                                         // dilarang
            'persona_intro' => 'Ada bonus template',                                              // dilarang
            'closing_title' => 'Pakai kode alumni',                                               // dilarang
            'class_bonus_text' => 'Bonus template: program pelatihan',                            // pengecualian: tampil hanya dengan pelajaran bonus
            'certification_lines' => ['Sertifikat 2 halaman + bonus'],                            // pengecualian lama
            'faq' => [['q' => 'Ada bonus?', 'a' => 'Tidak ada bonus.']],                          // pertanyaan dikecualikan, penyangkalan lolos
        ]]);

        $flagged = [];
        foreach (array_filter($this->conditionalConfigTexts(), fn ($path) => str_starts_with($path, 'program_pages.courses.uji'), ARRAY_FILTER_USE_KEY) as $path => $text) {
            foreach (ProgramClaims::blockedClaims(null) as $claim) {
                if (preg_match('~'.str_replace('~', '\~', $claim['pattern']).'~iu', $text) === 1) {
                    $flagged[] = $path;
                }
            }
        }

        $this->assertEqualsCanonicalizing([
            'program_pages.courses.uji.subtitle', 'program_pages.courses.uji.persona_intro', 'program_pages.courses.uji.closing_title',
        ], $flagged);
    }

    public function test_pengecualian_hanya_blok_perbandingan_dan_berkasnya_ada(): void
    {
        foreach (self::EXCEPTIONS as $relative) {
            $this->assertFileExists(base_path($relative));
        }

        $this->assertSame(['resources/views/components/program/compare.blade.php'], self::EXCEPTIONS);
    }
}
