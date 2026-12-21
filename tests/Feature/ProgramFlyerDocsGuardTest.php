<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Paket E (E20-1): penjaga dokumen. Produksi sengaja TIDAK memasang `schedule:run` untuk LMS (docs/ops/CRON-CPANEL.md bagian 1):
 * menyalakannya ikut menjalankan `notifications:send-reminders` untuk pertama kali, dan itu keputusan terpisah. Dokumen E20 tidak
 * boleh menyuruh pemilik menyalakannya atau mengklaim jadwal harian; `program:flyers` dijalankan manual. Pemeriksaannya sengaja
 * longgar (frasa klaim dan negasi), supaya penyuntingan kalimat biasa tidak membuatnya rapuh.
 */
class ProgramFlyerDocsGuardTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    /** @return list<string> */
    public static function claimFiles(): array
    {
        return [
            'docs/paket-e/E20-FLYER-HALAMAN-PROGRAM.md',
            'app/Support/ProgramFlyer.php',
            'app/Support/ProgramFlyerCopies.php',
            'app/Console/Commands/ProgramFlyers.php',
            'routes/console.php',
        ];
    }

    public function test_dokumen_dan_komentar_tidak_mengklaim_jadwal_harian_atau_menyuruh_menyalakan_cron(): void
    {
        foreach (self::claimFiles() as $file) {
            $text = mb_strtolower($this->read($file));

            foreach (['jadwal harian', 'dijadwalkan harian', 'dijalankan otomatis tiap hari', 'pastikan cron', 'pukul 03:30'] as $claim) {
                $this->assertStringNotContainsString($claim, $text, $file.' tidak boleh memuat klaim "'.$claim.'"');
            }
        }
    }

    public function test_setiap_penyebutan_schedule_run_di_dokumen_e20_berupa_larangan_atau_penjelasan(): void
    {
        $lines = preg_split('/\R/', $this->read('docs/paket-e/E20-FLYER-HALAMAN-PROGRAM.md')) ?: [];
        $mentions = array_values(array_filter($lines, fn (string $line) => str_contains($line, 'schedule:run')));

        $this->assertNotEmpty($mentions, 'dokumen harus menegaskan larangan menyalakan schedule:run');

        foreach ($mentions as $line) {
            $this->assertMatchesRegularExpression('/\b(jangan|belum|tidak|sengaja)\b/i', $line, 'baris menyebut schedule:run tanpa larangan atau penjelasan: '.mb_substr($line, 0, 120));
        }
    }

    public function test_dokumen_e20_menyuruh_menjalankan_program_flyers_manual_dan_melarang_menyalakan_schedule_run(): void
    {
        $doc = $this->read('docs/paket-e/E20-FLYER-HALAMAN-PROGRAM.md');

        $this->assertMatchesRegularExpression('/program:flyers[^\n]*\*\*dijalankan manual\*\*|\*\*dijalankan manual\*\*[^\n]*program:flyers|program:flyers[^\n]*MANUAL/i', $doc);
        $this->assertMatchesRegularExpression('/jangan\s+menyalakan\s+`schedule:run`/i', $doc);
        $this->assertStringContainsString('--dry-run', $doc, 'langkah pemilik pasca-deploy tetap memuat --dry-run');
        $this->assertStringContainsString('salinan baru 0', $doc, 'dan ulangannya (salinan baru 0)');
        $this->assertStringContainsString('di luar admin', $doc, 'dan penggantian thumbnail di luar admin');
        $this->assertStringContainsString('docs/ops/CRON-CPANEL.md', $doc);
    }

    public function test_daftar_tidak_terverifikasi_tidak_lagi_menyebut_cron_schedule_run_sebagai_ketergantungan(): void
    {
        $doc = $this->read('docs/paket-e/E20-FLYER-HALAMAN-PROGRAM.md');
        $section = substr($doc, (int) strpos($doc, '## Tidak terverifikasi'));

        $this->assertNotSame('', $section);
        $this->assertStringNotContainsString('schedule:run', $section);
        $this->assertStringNotContainsString('cron', mb_strtolower($section));
    }

    public function test_entri_jadwal_di_routes_console_dibiarkan_tetapi_komentarnya_menyatakan_tidak_diandalkan(): void
    {
        $lines = preg_split('/\R/', $this->read('routes/console.php')) ?: [];
        $at = null;

        foreach ($lines as $i => $line) {
            if (str_contains($line, "Schedule::command('program:flyers')")) {
                $at = $i;
            }
        }

        $this->assertNotNull($at, 'entri jadwal dibiarkan (boleh ada, tidak diandalkan)');
        $comment = mb_strtolower(implode("\n", array_slice($lines, max(0, $at - 8), 8)));

        $this->assertStringContainsString('tidak diandalkan', $comment);
        $this->assertStringContainsString('docs/ops/cron-cpanel.md', $comment);
        $this->assertStringContainsString('notifications:send-reminders', $comment);
        $this->assertStringContainsString('jangan menyalakan', $comment);
        $this->assertStringContainsString('manual', $comment);
    }
}
