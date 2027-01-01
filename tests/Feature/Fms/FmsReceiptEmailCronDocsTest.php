<?php

namespace Tests\Feature\Fms;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-8 email (C9): dokumen operasi untuk cron `fms:send-receipt-email` dan dokumen paket L-8. Bentuk dan penempatan entri cron dikunci karena tiga
 * tes dokumen lama menghitung persis tiga baris cron `fms:` (keputusan G-B12: entri baru di SEL TABEL bagian 13d, sebelum bagian 14, bukan blok
 * `cron`), dan karena baris ini sengaja TANPA `flock` (proses macet yang memegang kunci akan memadamkan semua eksekusi berikutnya tanpa suara, dan
 * di sini itu berarti batas 15 menit email konfirmasi terlewati). Dokumen dibaca sebagai teks (tidak ada cPanel di sini).
 */
class FmsReceiptEmailCronDocsTest extends TestCase
{
    private const ENTRI = '* * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:send-receipt-email --limit=10 >> ~/fms-kwitansi.log 2>&1';

    private function baca(string $jalur): string
    {
        $this->assertFileExists(base_path($jalur));

        return (string) file_get_contents(base_path($jalur));
    }

    /** Bagian 13d: dari judulnya sampai bagian 14 (tidak termasuk). */
    private function bagian13d(): string
    {
        $dokumen = $this->baca('docs/ops/CRON-CPANEL.md');
        $awal = strpos($dokumen, '### 13d. ');
        $akhir = strpos($dokumen, '## 14. ');

        $this->assertNotFalse($awal, 'bagian 13d ada');
        $this->assertNotFalse($akhir, 'bagian 14 ada');
        $this->assertLessThan($akhir, $awal, '13d disisipkan SEBELUM bagian 14 (tes bagian 14 memotong dari "## 14." sampai akhir berkas)');

        return substr($dokumen, $awal, $akhir - $awal);
    }

    public function test_bagian_13d_ada_sesudah_13c_dan_sebelum_bagian_14(): void
    {
        $dokumen = $this->baca('docs/ops/CRON-CPANEL.md');

        $this->assertGreaterThan((int) strpos($dokumen, '### 13c. '), (int) strpos($dokumen, '### 13d. '));
        $this->assertSame(1, substr_count($dokumen, '### 13d. '));
        $this->assertStringContainsString('fms:send-receipt-email', $this->bagian13d());
    }

    public function test_entri_cron_ada_di_sel_tabel_persis_dan_tidak_menjadi_baris_cron_yang_dihitung_tes_lama(): void
    {
        $bagian = $this->bagian13d();

        $this->assertStringContainsString('| Entri crontab | `'.self::ENTRI.'` |', $bagian, 'entri di sel tabel, persis');

        // Pola yang dipakai tiga tes dokumen lama (FmsCronFlockDocsTest, FmsFollowUpDocsTest, DokumenCronRekonsiliasiTest): baris yang DIAWALI lima kolom jadwal.
        $dokumen = $this->baca('docs/ops/CRON-CPANEL.md');
        preg_match_all('/^(?:[0-9*\/,-]+\s+){5}.*artisan fms:[a-z-]+.*$/m', $dokumen, $cocok);

        $this->assertCount(3, $cocok[0], 'tetap tepat tiga baris cron fms: (send-outbox, outbox-prune, notify-review)');
        $this->assertStringNotContainsString('send-receipt-email', implode("\n", $cocok[0]));
        $this->assertStringNotContainsString("```cron\n* * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:send-receipt-email", $dokumen, 'bukan blok cron');
    }

    public function test_entri_tanpa_flock_dan_alasannya_tertulis(): void
    {
        $bagian = $this->bagian13d();

        $this->assertStringNotContainsString('flock', self::ENTRI);
        $this->assertStringContainsString('Tanpa `flock`', $bagian);
        $this->assertStringContainsString('memadamkan **semua** eksekusi berikutnya tanpa suara', $bagian);
        $this->assertStringContainsString('klaim baris (`locked_until`', $bagian);
        $this->assertStringContainsString('kunci cache 55 detik', $bagian);

        // Pernyataan lama "flock hanya untuk dua baris cron BARU L-7" (dikunci FmsCronFlockDocsTest) tetap utuh.
        $this->assertStringContainsString('hanya untuk dua baris cron BARU', $this->baca('docs/ops/CRON-CPANEL.md'));
    }

    public function test_entri_memakai_perintah_dan_log_yang_sah(): void
    {
        $this->assertMatchesRegularExpression('#^\* \* \* \* \* /usr/local/bin/ea-php82 <APP>/artisan fms:send-receipt-email --limit=10 >> ~/fms-[a-z]+\.log 2>&1$#', self::ENTRI);

        $perintah = Artisan::all()['fms:send-receipt-email'] ?? null;
        $this->assertNotNull($perintah, 'perintah terdaftar');
        $definisi = $perintah->getDefinition();
        foreach (['limit', 'detik', 'dry-run'] as $opsi) {
            $this->assertTrue($definisi->hasOption($opsi), "opsi --{$opsi}");
        }

        $this->assertStringNotContainsString('fms:send-receipt-email', $this->baca('routes/console.php'), 'tidak didaftarkan di scheduler Laravel');
    }

    public function test_bagian_13d_memuat_semua_hal_operasional_yang_dijanjikan(): void
    {
        $bagian = $this->bagian13d();

        foreach ([
            'FMS_RECEIPT_EMAIL_ENABLED=false',      // bawaan aman
            'FMS_SYNC_TARGETS=staging',             // server staging LMS
            '--dry-run',                            // memeriksa tanpa mengirim
            '~/fms-kwitansi.log',                   // log dan rotasinya
            'tail -n 1000',
            'config:clear',                         // mematikan cepat
            'sinkron',                              // bukan antrean
            'tidak pernah ditulis ke disk, database, tabel `jobs`, atau log',
            'php artisan migrate',                  // urutan memasang
            '`lms-sales:read`',                     // prasyarat sisi FMS
            'mode bayangan',
            'Menghapus entri cron saja **tidak** cukup',
            'docs/paket-fms/L8-EMAIL-KONFIRMASI-KWITANSI.md',
        ] as $kalimat) {
            $this->assertStringContainsString($kalimat, $bagian, "bagian 13d memuat: {$kalimat}");
        }
    }

    public function test_baris_cron_fms_yang_sudah_ada_dan_bagian_14_tetap_utuh_dan_13d_tidak_bocor_ke_bagian_14(): void
    {
        $dokumen = $this->baca('docs/ops/CRON-CPANEL.md');

        // Baris pengirim outbox dan baris worker tetap persis.
        $this->assertStringContainsString("```cron\n* * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:send-outbox --limit=25 >> ~/fms-outbox.log 2>&1\n```", $dokumen);
        $this->assertStringContainsString('17 2 * * * /usr/bin/flock -n "$HOME/.fms-outbox-prune.lock" /usr/local/bin/ea-php82 <APP>/artisan fms:outbox-prune >> ~/fms-prune.log 2>&1', $dokumen);
        $this->assertStringContainsString('5 * * * * /usr/bin/flock -n "$HOME/.fms-notify-review.lock" /usr/local/bin/ea-php82 <APP>/artisan fms:notify-review >> ~/fms-notify.log 2>&1', $dokumen);

        // Bagian 14 (rekonsiliasi) tidak memuat baris cron fms: (dikunci DokumenCronRekonsiliasiTest) dan 13d tidak bocor ke sana.
        $bagian14 = substr($dokumen, (int) strpos($dokumen, '## 14. '));
        $this->assertStringNotContainsString('artisan fms:', $bagian14);
        $this->assertStringNotContainsString('send-receipt-email', $bagian14);
    }

    // ---------------------------------------------------------------------------------------------------- dokumen paket L-8

    public function test_dokumen_paket_l8_memuat_checklist_aktivasi_prasyarat_dan_rollback(): void
    {
        $dokumen = $this->baca('docs/paket-fms/L8-EMAIL-KONFIRMASI-KWITANSI.md');

        foreach ([
            'FMS_RECEIPT_EMAIL_ENABLED',
            'Checklist aktivasi',
            'FMS_SYNC_TARGETS=staging',                          // konfigurasi server staging
            'GET /api/integration/v1/lms-sales/{lmsTransactionId}/pdf',
            '`lms-sales:read`',                                  // izin FMS (G-B19)
            'MAIL_FROM_NAME', 'SPF/DKIM/DMARC', 'APP_URL=https', // prasyarat email/ops
            'Kuota email per jam',                               // kuota cPanel
            'Rollback',
            'migrate',
            'belum terverifikasi',                               // kejujuran
            'G-B2', 'G-B12', 'G-B13', 'G-B19',                   // keputusan untuk pemilik
            'KIRIM_TIDAK_PASTI', 'FMS_404_BELUM_ADA', 'NOMOR_TIDAK_COCOK',
            'Kirim ulang email',
        ] as $kalimat) {
            $this->assertStringContainsString($kalimat, $dokumen, "dokumen L-8 memuat: {$kalimat}");
        }
    }

    /**
     * Temuan F3 (tinjauan ronde 1): dokumen latihan migrasi pernah menyebut sakelar lebih dulu, baru cron, padahal sakelar yang menyala sebelum cron
     * ada membuat pembeli layak tanpa email apa pun. Urutan yang benar (migrate, cron, sakelar) dikunci di SEMUA tempat yang menyebutnya.
     */
    public function test_urutan_aktivasi_migrate_lalu_cron_lalu_sakelar_sama_di_semua_dokumen(): void
    {
        // Dokumen latihan migrasi: butir "Urutan deploy yang aman".
        $latihan = $this->baca('docs/paket-fms/L8-LATIHAN-MIGRASI.md');
        $butir = substr($latihan, (int) strpos($latihan, 'Urutan deploy yang aman'));
        $this->assertNotSame('', $butir);
        $this->assertLessThan((int) strpos($butir, 'terakhir nyalakan sakelar'), (int) strpos($butir, 'pasang entri cron'), 'latihan migrasi: cron dipasang sebelum sakelar');
        $this->assertLessThan((int) strpos($butir, 'pasang entri cron'), (int) strpos($butir, '`php artisan migrate`'), 'latihan migrasi: migrate paling awal');
        $this->assertStringNotContainsString('baru sakelar `FMS_RECEIPT_EMAIL_ENABLED=true` dan cron', $latihan, 'kalimat lama (sakelar dulu, cron belakangan) sudah tidak ada');

        // Dokumen paket L-8, bagian 9: langkah cron lebih kecil nomornya daripada langkah sakelar.
        $l8 = $this->baca('docs/paket-fms/L8-EMAIL-KONFIRMASI-KWITANSI.md');
        $this->assertLessThan((int) strpos($l8, 'Nyalakan `FMS_RECEIPT_EMAIL_ENABLED=true`'), (int) strpos($l8, '**Pasang entri cron lebih dulu**'), 'dokumen L-8: cron sebelum sakelar');

        // CRON-CPANEL 13d, baris "Urutan memasang".
        $urutan = $this->bagian13d();
        $this->assertLessThan((int) strpos($urutan, '(5) nyalakan `FMS_RECEIPT_EMAIL_ENABLED=true`'), (int) strpos($urutan, '(4) pasang entri cron'), 'cron 13d: cron sebelum sakelar');

        // .env.example: peringatan urutan ada DI ATAS kunci sakelar (yang dibaca pemilik saat menyalakannya).
        $env = $this->baca('.env.example');
        $peringatan = strpos($env, 'pasang cron fms:send-receipt-email LEBIH DULU');
        $kunci = strpos($env, "\nFMS_RECEIPT_EMAIL_ENABLED=false");
        $this->assertNotFalse($peringatan, '.env.example memuat peringatan urutan');
        $this->assertNotFalse($kunci);
        $this->assertLessThan($kunci, $peringatan, 'peringatan berada di komentar sebelum kunci sakelar');
        $this->assertStringNotContainsString("\n\n", substr($env, $peringatan, $kunci - $peringatan), 'peringatan satu blok komentar dengan kunci sakelar');
    }

    /** @return array<string, array{0: string}> */
    public static function dokumenL8(): array
    {
        return [
            'dokumen paket L-8' => ['docs/paket-fms/L8-EMAIL-KONFIRMASI-KWITANSI.md'],
            'latihan migrasi' => ['docs/paket-fms/L8-LATIHAN-MIGRASI.md'],
            'sisi email' => ['docs/paket-e/L8E-EMAIL-KONFIRMASI-KWITANSI-FMS.md'],
            'cron cPanel' => ['docs/ops/CRON-CPANEL.md'],
        ];
    }

    #[DataProvider('dokumenL8')]
    public function test_dokumen_tanpa_rahasia_alamat_email_nyata_dan_kata_terlarang_masa_akses(string $jalur): void
    {
        $dokumen = $this->baca($jalur);
        $tanpaKode = (string) preg_replace('/`[^`]*`/', '', $dokumen);

        $this->assertDoesNotMatchRegularExpression('/fmss_[A-Za-z0-9]|fmsk_[A-Za-z0-9]/', $dokumen, "{$jalur}: tanpa Key ID atau rahasia FMS");
        $this->assertDoesNotMatchRegularExpression('/[A-Za-z0-9._-]+@(?!example\.test|contoh\.test|trilogika\.id|b\.com\b|l15\.test)[A-Za-z0-9.-]+\.[a-z]{2,}/', $tanpaKode, "{$jalur}: tanpa alamat email nyata");

        // Kata terlarang di berkas baru (TeksMasaAksesPenjagaTest memindai app, resources, config, lang, routes; aturan yang sama dijaga di dokumen
        // paket ini). CRON-CPANEL.md sudah memuatnya di bagian lama yang tidak boleh diubah, jadi hanya bagian 13d yang diperiksa.
        $periksa = $jalur === 'docs/ops/CRON-CPANEL.md' ? $this->bagian13d() : $dokumen;
        // Pola dirangkai dari potongan supaya berkas tes ini sendiri tidak memuat kata-kata itu.
        $terlarang = '/selama'.'nya|seumur'.' hidup|life'.'time/i';
        $this->assertDoesNotMatchRegularExpression($terlarang, $periksa, "{$jalur}: tanpa kata terlarang masa akses");
    }
}
