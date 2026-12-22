<?php

namespace Tests\Unit\Fms;

use App\Support\FmsNoteSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-7 (tinjauan SEC-3): pembersih catatan admin juga menyamarkan variasi yang lolos pada versi pertama: NPWP/NIK bersekat spasi atau
 * garis miring, nomor telepon, dan email yang ditulis tersamar (spasi di sekitar @ atau titik, [at]/(at), [dot], @ lebar penuh).
 * Nama orang tetap tidak dapat dideteksi (U-2). Tes juga menjaga yang BUKAN data pribadi tetap utuh (nominal, nomor kwitansi, kode
 * transaksi, tanggal, jam), karena catatan yang kehilangan rujukan tidak berguna bagi audit.
 */
class FmsNoteSanitizerHardeningTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function redacted(): array
    {
        return [
            'NPWP bersekat spasi' => ['NPWP 99 887 766 5 544 332 ok', 'NPWP [npwp] ok'],
            'NPWP campuran titik dan spasi' => ['NPWP 99.887.766.5 544.332 ok', 'NPWP [npwp] ok'],
            'NPWP bersekat garis miring' => ['NPWP 99/887/766/5/544/332 ok', 'NPWP [npwp] ok'],
            'NPWP 16 angka bersekat spasi' => ['NIK 3201 1234 5678 9012 ok', 'NIK [npwp] ok'],
            'NPWP dengan spasi ganda dan tab' => ["NPWP 99 887\t766  5 544 332 ok", 'NPWP [npwp] ok'],
            'telepon nol di depan' => ['telp 081234567890 dicek', 'telp [telepon] dicek'],
            'telepon +62 bergaris' => ['telp +62 812-3456-7890 dicek', 'telp [telepon] dicek'],
            'telepon 62 tanpa plus' => ['telp 6281234567890 dicek', 'telp [telepon] dicek'],
            'telepon bersekat spasi' => ['telp 0812 3456 7890 dicek', 'telp [telepon] dicek'],
            'telepon rumah dengan kode area' => ['telp 021-5551234 dicek', 'telp [telepon] dicek'],
            'email dengan spasi di sekitar @ dan titik' => ['kirim ke budi.santoso @ gmail . com ya', 'kirim ke [email] ya'],
            'email dengan [at] dan [dot]' => ['kirim ke budi.santoso [at] gmail [dot] com ya', 'kirim ke [email] ya'],
            'email dengan (at)' => ['kirim ke budi.santoso(at)gmail.com ya', 'kirim ke [email] ya'],
            'email dengan @ lebar penuh' => ['kirim ke budi.santoso＠gmail.com ya', 'kirim ke [email] ya'],
            'email huruf besar [AT]' => ['kirim ke Budi.S[AT]Gmail[DOT]Com ya', 'kirim ke [email] ya'],
            'email biasa tetap' => ['kirim ke budi@contoh.co.id ya', 'kirim ke [email] ya'],
        ];
    }

    #[DataProvider('redacted')]
    public function test_variasi_data_pribadi_disamarkan(string $input, string $expected): void
    {
        $clean = FmsNoteSanitizer::clean($input);

        $this->assertSame($expected, $clean);
        $this->assertNull(FmsNoteSanitizer::problem($clean));
    }

    /** @return array<string, array{0: string}> */
    public static function untouched(): array
    {
        return [
            'nominal' => ['Rp 150.000 dan Rp 135.000 cocok'],
            'nominal besar bertitik' => ['dana Rp 5.000.000 lebih'],
            'nomor kwitansi' => ['kwitansi LMS-2027-000123 ada'],
            'kode transaksi panjang berawalan nol setelah garis' => ['kode TRX-20270112-0000000012345 cocok'],
            'tanggal dan jam' => ['dibayar 13 01 2027 jam 10 00 WIB'],
            'tanggal bergaris' => ['dibayar 2027-01-13 dan 2027-02-20'],
            '17 angka bukan NPWP' => ['angka 12345678901234567 panjang'],
            '14 angka bukan NPWP' => ['angka 12345678901234 pendek'],
            'kalimat dengan titik dan huruf besar' => ['kirim ke a@b. Lalu cek'],
            'at sebagai kata' => ['dibayar at the counter pukul 10.00'],
            'persen dan desimal' => ['diskon 10,5 persen dari 1.000.000'],
        ];
    }

    #[DataProvider('untouched')]
    public function test_yang_bukan_data_pribadi_tidak_berubah(string $input): void
    {
        $this->assertSame($input, FmsNoteSanitizer::clean($input));
    }

    public function test_titik_akhir_kalimat_setelah_email_tidak_ikut_memakan_kata_berikutnya(): void
    {
        $this->assertSame('hubungi [email]. Lalu cek', FmsNoteSanitizer::clean('hubungi budi@gmail.com. Lalu cek'));
    }

    public function test_pembersih_cepat_untuk_masukan_panjang_dan_berulang(): void
    {
        foreach ([str_repeat('1 ', 250), str_repeat('a@', 250), str_repeat('0', 500), str_repeat('+62 ', 120), str_repeat('x . ', 120), str_repeat('[at]', 120)] as $input) {
            $start = microtime(true);
            FmsNoteSanitizer::clean($input);

            $this->assertLessThan(0.5, microtime(true) - $start, 'tidak ada pencocokan yang meledak (ReDoS)');
        }
    }

    public function test_hasil_membuang_ruang_putih_berlebih_seperti_semula(): void
    {
        $this->assertSame('satu dua tiga', FmsNoteSanitizer::clean("  satu\n\n  dua\t\ttiga \r\n"));
    }
}
