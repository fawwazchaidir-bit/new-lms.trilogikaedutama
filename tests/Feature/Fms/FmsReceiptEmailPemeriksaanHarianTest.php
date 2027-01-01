<?php

namespace Tests\Feature\Fms;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fms\Concerns\MembuatBarisEmailKwitansi;
use Tests\TestCase;

/**
 * L-8 email (temuan F4 tinjauan ronde 1): tidak ada alarm otomatis bila cron `fms:send-receipt-email` berhenti, jadi dokumen paket menyuruh
 * admin memeriksa tiap hari kerja dengan SATU kueri SELECT di phpMyAdmin. Kueri itu ada di dokumen, bukan di kode, dan kueri yang tidak pernah
 * dijalankan mudah salah (kolom keliru, sintaks yang hanya jalan di satu mesin). Tes ini mengambil kueri DARI DOKUMEN dan menjalankannya pada
 * data uji, di MariaDB dan MySQL 8 (CI menjalankan keduanya), supaya yang dibaca pemilik terbukti benar.
 *
 * Kueri memakai jam basis data (UTC_TIMESTAMP), jadi waktu baris di sini dihitung dari jam dinding sungguhan (gmdate(... time()),
 * bukan Carbon::now() yang dibekukan tes).
 */
class FmsReceiptEmailPemeriksaanHarianTest extends TestCase
{
    use MembuatBarisEmailKwitansi;
    use RefreshDatabase;

    private const DOKUMEN = 'docs/paket-fms/L8-EMAIL-KONFIRMASI-KWITANSI.md';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanKwitansi();
    }

    protected function tearDown(): void
    {
        $this->bersihkanKwitansi();
        parent::tearDown();
    }

    /** Teks subbagian "Pemeriksaan harian" di dokumen (sampai bagian 10). */
    private function subbagian(): string
    {
        $dokumen = (string) file_get_contents(base_path(self::DOKUMEN));
        $awal = strpos($dokumen, '### Pemeriksaan harian');
        $akhir = strpos($dokumen, "\n## 10. ");

        $this->assertNotFalse($awal, 'subbagian Pemeriksaan harian ada');
        $this->assertNotFalse($akhir);
        $this->assertLessThan($akhir, $awal);

        return substr($dokumen, $awal, $akhir - $awal);
    }

    /** Kueri di blok ```sql pertama pada subbagian itu, persis seperti yang akan ditempel admin. */
    private function kueriDokumen(): string
    {
        $this->assertSame(1, preg_match('/```sql\n(.+?)\n```/s', $this->subbagian(), $cocok), 'tepat satu blok sql yang dapat diambil');

        return $cocok[1];
    }

    private function menitLalu(int $menit): string
    {
        return gmdate('Y-m-d H:i:s', time() - $menit * 60);
    }

    /**
     * Baris email kwitansi untuk transaksi lunas baru (outbox ke FMS tiruan: 'terkirim' bila $outboxTerkirim), dengan atribut dan umur tertentu.
     *
     * @return int id baris email
     */
    private function baris(int $umurMenit, array $atribut = [], bool $outboxTerkirim = true): int
    {
        [, $email] = $this->lunasDenganBaris($outboxTerkirim);
        DB::table('fms_receipt_emails')->where('id', $email->id)->update($atribut + ['created_at' => $this->menitLalu($umurMenit)]);

        return (int) $email->id;
    }

    // ---------------------------------------------------------------------------------------------------------------------- bentuk kueri

    public function test_kueri_di_dokumen_hanya_select_dan_tidak_menyentuh_data_pembeli(): void
    {
        $sql = $this->kueriDokumen();

        $this->assertMatchesRegularExpression('/\ASELECT\b/', $sql);
        $this->assertDoesNotMatchRegularExpression('/\b(INSERT|UPDATE|DELETE|REPLACE|DROP|ALTER|TRUNCATE|CREATE|GRANT|CALL|SET|LOCK|RENAME)\b/i', $sql, 'hanya baca');
        $this->assertStringNotContainsString(';', rtrim($sql, ';'), 'satu pernyataan (phpMyAdmin tidak menjalankan dua sekaligus dengan aman)');

        // Hanya dua tabel L-8/outbox; tidak ada tabel pembeli dan tidak ada kolom nama/email/kode transaksi.
        preg_match_all('/\b(?:FROM|JOIN)\s+([a-z_]+)/i', $sql, $tabel);
        $this->assertEqualsCanonicalizing(['fms_receipt_emails', 'fms_outbox'], $tabel[1]);
        $this->assertDoesNotMatchRegularExpression('/\b(users|transactions|name|email|order_id|code|payload_json)\b/i', $sql);
    }

    public function test_dokumen_menjelaskan_hasil_sehat_tindakan_dan_mengapa_bukan_alarm(): void
    {
        $bagian = $this->subbagian();

        foreach ([
            'Hasil sehat: nol baris',
            '(belum pernah dicoba)',
            'SMTP_GAGAL',
            '--dry-run',
            'Akan dikerjakan pada eksekusi ini',
            'Mematikan sakelar saja **tidak** mengirim email',
            'U-B8',
            'TIDAK dikerjakan',
            'Keputusan pemilik',
            "Ganti `'produksi'` menjadi `'staging'`",
        ] as $kalimat) {
            $this->assertStringContainsString($kalimat, $bagian, "pemeriksaan harian memuat: {$kalimat}");
        }

        $dokumen = (string) file_get_contents(base_path(self::DOKUMEN));
        $this->assertStringContainsString('8. **Sesudah menyala, periksa tiap hari kerja**', $dokumen, 'butir 8 di checklist aktivasi');
        $this->assertStringContainsString('U-B8 spanduk di halaman Outbox', $dokumen);

        $cron = (string) file_get_contents(base_path('docs/ops/CRON-CPANEL.md'));
        $this->assertStringContainsString('tidak ada alarm otomatis', $cron, 'baris Pemantauan 13d menunjuk pemeriksaan harian');
    }

    // ---------------------------------------------------------------------------------------------------------------------- dijalankan

    public function test_kueri_dokumen_menemukan_baris_menunggu_lama_yang_outboxnya_terkirim_dan_hanya_itu(): void
    {
        $this->baris(45);
        $lamaDenganGalat = $this->baris(90, ['attempts' => 3, 'last_error' => 'FMS_404_BELUM_ADA']);
        $this->baris(60, ['attempts' => 5, 'last_error' => 'FMS_404_BELUM_ADA']);

        // Yang TIDAK boleh terhitung:
        $this->baris(10);                                                                                   // baru (belum 30 menit)
        $this->baris(45, ['status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => $this->menitLalu(30)]); // konfirmasi sudah keluar
        $this->baris(45, ['status' => 'terkirim', 'confirmation_sent_at' => $this->menitLalu(30), 'receipt_sent_at' => $this->menitLalu(30)]);
        $this->baris(45, ['status' => 'gagal', 'last_error' => 'PERCOBAAN_HABIS']);                         // sudah di email ringkasan finance
        $this->baris(45, ['status' => 'dilewati', 'last_error' => 'DILEWATI_TANDA_D3']);                    // jalur email lama
        $this->baris(45, ['confirmation_sent_at' => $this->menitLalu(40)]);                                 // penanda kirim terisi (sapuan pemulihan yang menanganinya)
        // Paling akhir: pengirim outbox dijalankan pada tiap baris yang membuat outbox terkirim dan akan ikut mengirim baris ini bila lebih awal.
        $this->baris(45, [], outboxTerkirim: false);                                                        // outbox belum terkirim (cron outbox, bukan cron ini)

        $hasil = collect(DB::select($this->kueriDokumen()))->keyBy('kode_galat_terakhir');

        $this->assertEqualsCanonicalizing(['(belum pernah dicoba)', 'FMS_404_BELUM_ADA'], $hasil->keys()->all(), 'dua golongan kode galat, tanpa baris lain');

        $this->assertEquals(1, $hasil['(belum pernah dicoba)']->jumlah_baris);
        $this->assertEquals(0, $hasil['(belum pernah dicoba)']->percobaan_terbanyak);

        $this->assertEquals(2, $hasil['FMS_404_BELUM_ADA']->jumlah_baris);
        $this->assertEquals(5, $hasil['FMS_404_BELUM_ADA']->percobaan_terbanyak);

        // Terurut dari yang tertua: golongan kode FMS (90 menit) lebih dulu daripada yang tanpa percobaan (45 menit).
        $this->assertSame(['FMS_404_BELUM_ADA', '(belum pernah dicoba)'], collect(DB::select($this->kueriDokumen()))->pluck('kode_galat_terakhir')->all());

        $tertua = DB::table('fms_receipt_emails')->where('id', $lamaDenganGalat)->value('created_at');
        $this->assertSame((string) $tertua, (string) $hasil['FMS_404_BELUM_ADA']->tertua_dibuat_utc);
    }

    public function test_sehat_berarti_nol_baris(): void
    {
        $this->baris(5);                                                                                  // baru
        $this->baris(45, ['status' => 'terkirim', 'confirmation_sent_at' => $this->menitLalu(30), 'receipt_sent_at' => $this->menitLalu(30)]);

        $this->assertSame([], DB::select($this->kueriDokumen()));
    }

    public function test_batas_tiga_puluh_menit_dan_penggantian_target_staging(): void
    {
        $this->baris(29);
        $this->assertSame([], DB::select($this->kueriDokumen()), '29 menit belum terhitung');

        $this->baris(31);
        $this->assertCount(1, DB::select($this->kueriDokumen()), '31 menit terhitung');

        // Server staging LMS mengganti 'produksi' menjadi 'staging' (kalimat di dokumen): tanpa baris outbox staging, hasilnya kosong.
        $this->assertSame([], DB::select(str_replace("'produksi'", "'staging'", $this->kueriDokumen())));
    }

    public function test_kueri_tidak_mengubah_apa_pun(): void
    {
        $this->baris(45);
        $sebelum = [DB::table('fms_receipt_emails')->get()->toJson(), DB::table('fms_outbox')->get()->toJson()];

        DB::select($this->kueriDokumen());

        $this->assertSame($sebelum, [DB::table('fms_receipt_emails')->get()->toJson(), DB::table('fms_outbox')->get()->toJson()]);
    }
}
