<?php

namespace Tests\Feature\Fms;

use Tests\TestCase;

/**
 * L-7b, tindak lanjut tinjauan: teks dokumen operasi yang memuat keputusan dan petunjuk yang tidak boleh hilang diam-diam. Tes dokumen
 * (teks saja; tidak ada cPanel di sini). Rujukan temuan: R1, R-03, R-04, R-06, RT-KEP-4, RT-KEP-6, RT-KEP-7.
 */
class FmsFollowUpDocsTest extends TestCase
{
    private function read(string $path): string
    {
        $content = file_get_contents(base_path($path));
        $this->assertIsString($content, $path);

        return $content;
    }

    public function test_contoh_prune_sekali_jalan_dengan_force_lengkap_dan_menunjuk_cara_tanpa_ssh(): void
    {
        $doc = $this->read('docs/ops/CRON-CPANEL.md');

        $this->assertStringContainsString('/usr/local/bin/ea-php82 <APP>/artisan fms:outbox-prune --days=30 --dry-run', $doc, 'laporan dulu');
        $this->assertStringContainsString('/usr/local/bin/ea-php82 <APP>/artisan fms:outbox-prune --days=30 --force', $doc, 'perintah nyata utuh');
        $this->assertMatchesRegularExpression('/terminal cPanel; bila tidak tersedia, entri cron sementara.*Tanpa SSH.*13c/s', $doc);
        $this->assertStringContainsString('tidak dapat dibatalkan', $doc);
    }

    public function test_contoh_prune_bukan_baris_crontab_dan_tidak_menambah_baris_cron_fms(): void
    {
        preg_match_all('/^(?:[0-9*\/,-]+\s+){5}.*artisan fms:[a-z-]+.*$/m', $this->read('docs/ops/CRON-CPANEL.md'), $matches);

        $this->assertCount(3, $matches[0], 'contoh sekali jalan tidak boleh tampak sebagai baris crontab');
    }

    public function test_petunjuk_rollback_tidak_menyuruh_step_tiga_tanpa_memeriksa_migrate_status(): void
    {
        foreach (['docs/paket-fms/L1-L6-OUTBOX-FMS.md', 'docs/paket-fms/L7B-LATIHAN-MIGRASI.md'] as $path) {
            $doc = $this->read($path);

            $this->assertStringContainsString('migrate:status', $doc, $path);
            $this->assertStringContainsString('migrasi **terbaru', $doc, $path.': --step=N membatalkan N migrasi TERBARU apa pun');
            $this->assertDoesNotMatchRegularExpression('/`php artisan migrate:rollback --step=3`\s+bila migrasi L-7b sudah dijalankan/', $doc, $path.': kalimat lama tanpa syarat');
        }

        $this->assertStringContainsString('L-8', $this->read('docs/paket-fms/L1-L6-OUTBOX-FMS.md'), 'contoh migrasi lain yang lebih baru disebut');
    }

    public function test_baris_yang_dibersihkan_sebelum_l7b_dicatat_tidak_dibersihkan_ulang(): void
    {
        $summary = $this->read('docs/paket-fms/L1-L6-OUTBOX-FMS.md');
        $proposal = $this->read('docs/paket-fms/USULAN-KEPUTUSAN-L7.md');

        $this->assertStringContainsString('tidak dibersihkan ulang', $summary);
        $this->assertStringContainsString('`company.name` di payload-nya tetap ada', $summary);
        $this->assertStringContainsString('tidak dibersihkan ulang', $proposal);
        $this->assertStringContainsString('RT-KEP-7', $proposal);
    }

    public function test_teks_basi_diperbarui_rotasi_log_dan_data_pribadi_payload(): void
    {
        $cron = $this->read('docs/ops/CRON-CPANEL.md');
        $summary = $this->read('docs/paket-fms/L1-L6-OUTBOX-FMS.md');

        $this->assertStringNotContainsString('`~/fms-prune.log` hanya berisi baris saat ada pekerjaan, tetapi pangkas', $cron, 'klaim lama tidak benar bila peringatan retensi tampil tiap eksekusi');
        $this->assertStringContainsString('kecuali** bila `FMS_RETENTION_DAYS` bernilai 1 sampai 59 atau di atas 3650', $cron);
        $this->assertStringContainsString('payload beku memuat nama pembeli, email pembeli, nama perusahaan, dan NPWP', $summary);
        $this->assertStringNotContainsString('payload beku memuat nama, email, dan NPWP pembeli', $summary);
    }

    public function test_probe_penahanan_terdokumentasi_di_semua_tempat_dan_mati_bawaan(): void
    {
        $env = $this->read('.env.example');
        $summary = $this->read('docs/paket-fms/L1-L6-OUTBOX-FMS.md');
        $proposal = $this->read('docs/paket-fms/USULAN-KEPUTUSAN-L7.md');
        $cron = $this->read('docs/ops/CRON-CPANEL.md');

        $this->assertStringContainsString('# FMS_HOLD_PROBE_MINUTES=0', $env, 'contoh dikomentari dan mati');
        $this->assertDoesNotMatchRegularExpression('/^FMS_HOLD_PROBE_MINUTES=[1-9]/m', $env, 'tidak menyala bawaan');
        $this->assertMatchesRegularExpression('/`FMS_HOLD_PROBE_MINUTES`[^|]*\|\s*`0` = \*\*mati\*\*/', $summary);
        $this->assertStringContainsString('FMS_HOLD_PROBE_MINUTES', $cron);
        $this->assertStringContainsString('MATI bawaan', $proposal);
        $this->assertStringContainsString('Admin → Outbox FMS setiap hari kerja', $summary, 'pemeriksaan harian di SOP go-live (R1)');
        $this->assertStringContainsString('Gerbang sebelum `FMS_SYNC_ENABLED=true`', $summary, 'U-38 dan U-39 menjadi gerbang');
    }

    public function test_setiap_butir_usulan_punya_baris_ringkasan_dan_bagian(): void
    {
        $proposal = $this->read('docs/paket-fms/USULAN-KEPUTUSAN-L7.md');

        preg_match_all('/^\| (U-\d+) \|/m', $proposal, $rows);
        preg_match_all('/^## (U-\d+)\./m', $proposal, $sections);

        $this->assertSame($rows[1], $sections[1], 'urutan dan isi baris ringkasan sama dengan bagian');
        $this->assertContains('U-45', $rows[1]);
        $this->assertContains('U-46', $rows[1]);
        $this->assertContains('U-47', $rows[1]);
        $this->assertMatchesRegularExpression('/## U-4\. .*DITUTUP: diputuskan pemilik 22 Des 2026/', $proposal);
        $this->assertMatchesRegularExpression('/## U-12\. .*DITUTUP: diputuskan pemilik 22 Des 2026/', $proposal);
    }
}
