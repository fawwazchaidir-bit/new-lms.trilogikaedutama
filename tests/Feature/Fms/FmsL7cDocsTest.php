<?php

namespace Tests\Feature\Fms;

use Tests\TestCase;

/**
 * L-7c (U-38 = YA): dokumen yang memuat keputusan pemilik dan daftar tes lama yang diubah tidak boleh hilang diam-diam, dan paket ini
 * tidak boleh menambah kunci .env atau migrasi (aturan keras: pilih tanpa migrasi bila sebab dapat diturunkan dari kolom yang ada).
 * Tes dokumen (teks saja) dan tes berkas (daftar kunci `env()` dan migrasi FMS); tidak ada jaringan dan tidak ada database.
 */
class FmsL7cDocsTest extends TestCase
{
    private const PROPOSAL = 'docs/paket-fms/USULAN-KEPUTUSAN-L7.md';

    private const SUMMARY = 'docs/paket-fms/L1-L6-OUTBOX-FMS.md';

    private const L7C = 'docs/paket-fms/L7C-TAHAN-TARGET-URL-SALAH.md';

    private const CRON = 'docs/ops/CRON-CPANEL.md';

    private function read(string $path): string
    {
        $content = file_get_contents(base_path($path));
        $this->assertIsString($content, $path);

        return $content;
    }

    /** Isi satu bagian "## U-n." sampai bagian berikutnya. */
    private function section(string $document, string $id): string
    {
        $this->assertSame(1, preg_match('/^## '.preg_quote($id, '/').'\. .*?(?=^## |^---$|\z)/ms', $document, $match), "bagian {$id} ada");

        return $match[0];
    }

    // ------------------------------------------------------------------------------------------------------- keputusan pemilik

    public function test_u38_ditandai_diputuskan_22_des_2026_di_judul_dan_baris_ringkasan(): void
    {
        $proposal = $this->read(self::PROPOSAL);

        $this->assertMatchesRegularExpression('/^## U-38\. .*DIPUTUSKAN: pemilik 22 Des 2026, YA/m', $proposal);
        $this->assertMatchesRegularExpression('/^\| U-38 \| [^|]+\| \*\*DIPUTUSKAN pemilik 22 Des 2026\*\*/m', $proposal);
        $section = $this->section($proposal, 'U-38');
        $this->assertStringContainsString('Keputusan pemilik (22 Des 2026): YA.', $section);
        $this->assertStringContainsString('isTargetConfigProblem()', $section);
        $this->assertStringNotContainsString('tidak diperluas', $section, 'pilihan bawaan lama (tidak diperluas) sudah diganti');
    }

    public function test_u39_tercakup_sebagian_dan_u37_diberi_catatan_probe(): void
    {
        $proposal = $this->read(self::PROPOSAL);

        $this->assertMatchesRegularExpression('/^## U-39\. .*TERCAKUP SEBAGIAN oleh L-7c/m', $proposal);
        $this->assertMatchesRegularExpression('/^\| U-39 \| [^|]+\| \*\*Tercakup sebagian oleh L-7c\*\*/m', $proposal);
        $this->assertStringContainsString('0-B', $this->section($proposal, 'U-39'));
        $this->assertStringContainsString('tetap terbuka', $this->section($proposal, 'U-39'));
        $this->assertStringContainsString('Catatan L-7c', $this->section($proposal, 'U-37'));
        $this->assertStringContainsString('U-57', $this->section($proposal, 'U-37'));
    }

    public function test_butir_u48_sampai_u59_punya_baris_ringkasan_dan_bagian_dan_tiap_bagian_memuat_empat_keterangan(): void
    {
        $proposal = $this->read(self::PROPOSAL);

        foreach (range(48, 59) as $number) {
            $id = 'U-'.$number;

            $this->assertMatchesRegularExpression('/^\| '.$id.' \|/m', $proposal, "baris ringkasan {$id}");
            $section = $this->section($proposal, $id);

            foreach (['Bertentangan atau belum diputuskan', 'Pilihan bawaan', 'Alasan', 'Dampak bila diubah'] as $label) {
                $this->assertStringContainsString('**'.$label.'**', $section, "{$id}: {$label}");
            }
        }

        preg_match_all('/^\| (U-\d+) \|/m', $proposal, $rows);
        preg_match_all('/^## (U-\d+)\./m', $proposal, $sections);
        $this->assertSame($rows[1], $sections[1], 'urutan dan isi baris ringkasan sama dengan bagian');
        $this->assertSame('U-59', end($rows[1]));
    }

    // -------------------------------------------------------------------------------------------------------- dokumen L-7c

    public function test_dokumen_l7c_ada_dan_mendaftar_dua_tes_lama_yang_diubah_beserta_alasannya(): void
    {
        $doc = $this->read(self::L7C);

        $this->assertStringContainsString('U-38 = YA', $doc);
        $this->assertStringContainsString('FmsAuthHoldTest', $doc);
        $this->assertStringContainsString("'404 tidak ditemukan'", $doc);
        $this->assertStringContainsString('FmsHoldFollowUpTest', $doc);
        $this->assertStringContainsString('assertSame(0, FmsTindakanAdmin::count()', $doc);
        $this->assertStringContainsString('lebih ketat', $doc, 'pengganti tidak melemah');
        $this->assertStringContainsString('dua, minimal, tidak melemah', $doc);
        $this->assertStringContainsString('`FmsClientTest` dan semua yang menyangkut `isAuthProblem()` tidak disentuh', $doc);
        $this->assertStringContainsString('Mengapa tanpa migrasi', $doc);
        $this->assertStringContainsString('Belum dicoba terhadap FMS, proksi, atau WAF sungguhan', $doc);
    }

    public function test_dokumen_l7c_mencatat_tindak_lanjut_tinjauan_dan_usulan_u58_u59(): void
    {
        $doc = $this->read(self::L7C);
        $proposal = $this->read(self::PROPOSAL);

        $this->assertStringContainsString('## 8. Tindak lanjut tinjauan dan audit mutasi', $doc);
        $this->assertStringContainsString('FmsL7cFollowUpTest', $doc);
        $this->assertStringContainsString('dua tes lama yang diubah di bagian 4 tetap dua', $doc, 'tindak lanjut tidak mengubah tes lama lagi');
        $this->assertStringContainsString('200 tanpa kwitansi', $this->section($proposal, 'U-58'));
        $this->assertStringContainsString('`timeout-minutes: 20`', $this->section($proposal, 'U-59'));
        $this->assertStringContainsString('safeReason', $this->section($proposal, 'U-51'));
        $this->assertStringContainsString('FmsL7cFollowUpTest', $this->read(self::SUMMARY));
    }

    public function test_batas_waktu_job_tes_ci_empat_puluh_menit_dan_job_build_check_tetap_sepuluh(): void
    {
        $workflow = $this->read('.github/workflows/tests.yml');

        $this->assertSame(1, preg_match('/^  tests:\n(?:(?!^  \S).*\n)*?    timeout-minutes: (\d+)$/m', $workflow, $tests), 'job tests punya timeout-minutes');
        // L-13b (audit #66): dinaikkan dari 20 (U-59, L-7c) ke 40 karena suite sekitar 22 menit di MySQL 8 lokal dan CI PR #66 dibatalkan
        // di menit ke-20. Asersi bagian U-59 dokumen usulan L-7 (baris 112) bersifat sejarah dan sengaja tidak diubah.
        $this->assertSame(40, (int) $tests[1], 'L-13b (audit #66): suite ±22 menit di MySQL 8; batas 20 menit membatalkan CI oleh batas waktu');
        $this->assertSame(1, preg_match('/^  build-check:\n(?:(?!^  \S).*\n)*?    timeout-minutes: (\d+)$/m', $workflow, $build));
        $this->assertSame(10, (int) $build[1]);
    }

    public function test_dokumen_ringkasan_dan_cron_diperbarui_dan_tidak_lagi_menyebut_url_salah_belum_tercakup(): void
    {
        $summary = $this->read(self::SUMMARY);
        $cron = $this->read(self::CRON);

        $this->assertStringContainsString('## 17. URL FMS salah menahan target (L-7c, U-38 = YA)', $summary);
        $this->assertStringContainsString('L1-L6-OUTBOX-FMS.md', $this->read(self::L7C));
        $this->assertStringNotContainsString('belum tercakup dan menghanguskan seluruh batch', $summary);
        $this->assertStringNotContainsString('**Belum tercakup**: URL salah', $cron);
        $this->assertStringContainsString('URL salah (L-7c, U-38 = YA)', $cron);
        $this->assertStringContainsString('FMS_HOLD_PROBE_MINUTES=30', $cron);
        $this->assertStringContainsString('Perintah tidak memakai `Http`, jadi tidak ada permintaan ke FMS.', $summary);
        $this->assertStringNotContainsString('Perintah tidak memakai `Http` dan tidak membaca kredensial FMS', $summary, 'klaim lama dikoreksi: sidik konfigurasi dihitung dari kredensial');
        $this->assertStringContainsString('sudah **diputuskan pemilik YA dan dikerjakan di L-7c**', $summary);
        $this->assertStringContainsString('Gerbang sebelum `FMS_SYNC_ENABLED=true`', $summary, 'string yang dikunci FmsFollowUpDocsTest');
    }

    // ------------------------------------------------------------------------------------------------ tanpa kunci env dan migrasi

    public function test_tidak_ada_kunci_env_fms_baru_di_konfigurasi_dan_contoh_env(): void
    {
        $config = $this->read('config/fms.php');
        preg_match_all("/env\\('(FMS_[A-Z_]+)'/", $config, $matches);

        $this->assertEqualsCanonicalizing([
            'FMS_SYNC_ENABLED', 'FMS_SYNC_TARGETS', 'FMS_SYNC_SEND_TARGETS', 'FMS_SYNC_START_AT', 'FMS_ORDER_LIMIT', 'FMS_HTTP_TIMEOUT', 'FMS_SEND_BATCH',
            'FMS_STAGING_URL', 'FMS_STAGING_KEY_ID', 'FMS_STAGING_SECRET', 'FMS_PRODUKSI_URL', 'FMS_PRODUKSI_KEY_ID', 'FMS_PRODUKSI_SECRET',
            'FMS_RETENTION_DAYS', 'FMS_HOLD_PROBE_MINUTES', 'FMS_REVIEW_NOTIFY_EMAIL', 'FMS_REVIEW_NOTIFY_INTERVAL',
        ], array_values(array_unique($matches[1])), 'L-7c tidak menambah kunci .env (probe memakai FMS_HOLD_PROBE_MINUTES yang sudah ada)');

        $this->assertDoesNotMatchRegularExpression('/^FMS_HOLD_PROBE_MINUTES=[1-9]/m', $this->read('.env.example'), 'probe tetap mati bawaan');
    }

    public function test_tidak_ada_migrasi_fms_baru_sesudah_l7b(): void
    {
        $files = array_map('basename', glob(base_path('database/migrations/*fms*.php')));
        sort($files);

        $this->assertSame([
            '2026_12_25_100000_add_fms_product_code_to_courses_table.php',
            '2026_12_25_110000_create_fms_outbox_table.php',
            '2026_12_26_100000_add_l7_columns_to_fms_outbox_table.php',
            '2026_12_26_110000_create_fms_tindakan_admin_table.php',
            '2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table.php',
        ], $files, 'sebab penahanan diturunkan dari last_http_status: tanpa migrasi (U-49)');

        $this->assertStringContainsString('tanpa migrasi', strtolower($this->read(self::L7C)));
    }

    // ---------------------------------------------------------------------------------------------------------------- privasi

    public function test_dokumen_baru_tanpa_rahasia_key_id_atau_alamat_email_nyata(): void
    {
        foreach ([self::L7C, self::PROPOSAL, self::SUMMARY, self::CRON] as $path) {
            $doc = $this->read($path);

            $this->assertDoesNotMatchRegularExpression('/fmss_[A-Za-z0-9_-]{6,}/', $doc, $path);
            $this->assertDoesNotMatchRegularExpression('/fmsk_[A-Za-z0-9_-]{6,}/', $doc, $path);
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z0-9._%+-]+@(?!example\.test|contoh\.test)[A-Za-z0-9.-]+\.[a-z]{2,}/i', $doc, $path.': alamat email nyata');
        }
    }
}
