<?php

namespace Tests\Feature\Fms;

use App\Services\Fms\FmsReceiptEmailCodes;
use App\Services\Fms\FmsReceiptPdfResult;
use App\Services\Fms\FmsReceiptPdfVerifier;
use App\Services\Fms\VerifiedReceiptPdf;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\FakesFmsReceiptPdf;
use Tests\TestCase;

/**
 * L-8 email (L8-2): verifikasi PDF kwitansi dari FMS sebelum dilampirkan. Kelas murni: tanpa jaringan dan tanpa database. Yang diuji:
 * nomor sama persis dengan nomor di baris outbox, batas ukuran 2 MiB (panjang base64 diperiksa SEBELUM decode), base64 ketat, dan
 * awalan %PDF-.
 */
class FmsReceiptPdfVerifierTest extends TestCase
{
    use FakesFmsReceiptPdf;

    private const NOMOR = 'KW-LMS-2027-000123';

    private function hasil(string $base64, string $nomor = self::NOMOR): FmsReceiptPdfResult
    {
        return new FmsReceiptPdfResult(FmsReceiptPdfResult::OK, 200, null, $nomor, 'RECEIPT', $base64);
    }

    private function verifikasi(string $base64, string $nomor = self::NOMOR, string $diharapkan = self::NOMOR): VerifiedReceiptPdf
    {
        return (new FmsReceiptPdfVerifier)->verify($this->hasil($base64, $nomor), $diharapkan);
    }

    private function pdfDenganUkuran(int $byte): string
    {
        return '%PDF-'.str_repeat('A', $byte - 5);
    }

    public function test_batas_dan_konstanta_sesuai_instruksi(): void
    {
        $this->assertSame(2 * 1024 * 1024, FmsReceiptPdfVerifier::MAX_BYTES);
        $this->assertSame(2_796_204, FmsReceiptPdfVerifier::MAX_BASE64_CHARS);
        $this->assertSame((int) (ceil(FmsReceiptPdfVerifier::MAX_BYTES / 3) * 4), FmsReceiptPdfVerifier::MAX_BASE64_CHARS, 'ceil(2 MiB / 3) * 4');
        $this->assertSame(strlen(base64_encode($this->pdfDenganUkuran(2 * 1024 * 1024))), FmsReceiptPdfVerifier::MAX_BASE64_CHARS, 'PDF tepat 2 MiB memenuhi batas panjang persis');
    }

    public function test_pdf_sah_lolos_dengan_byte_persis(): void
    {
        $pdf = self::tinyPdf();

        $hasil = $this->verifikasi(base64_encode($pdf));

        $this->assertTrue($hasil->ok);
        $this->assertNull($hasil->code);
        $this->assertSame($pdf, $hasil->bytes, 'byte persis sama');
        $this->assertSame(self::NOMOR, $hasil->invoiceNumber);
        $this->assertSame(strlen($pdf), $hasil->size());
    }

    public function test_tiny_pdf_uji_adalah_pdf_yang_sah(): void
    {
        $pdf = self::tinyPdf();

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        $this->assertSame(586, strlen($pdf));
        // Tabel xref dihitung dari offset sebenarnya: startxref menunjuk ke kata "xref".
        preg_match('/startxref\n(\d+)\n/', $pdf, $m);
        $this->assertSame('xref', substr($pdf, (int) $m[1], 4));
    }

    #[DataProvider('nomorSah')]
    public function test_nomor_tidak_divalidasi_polanya_selama_sama_persis(string $nomor): void
    {
        $hasil = $this->verifikasi(base64_encode(self::tinyPdf()), $nomor, $nomor);

        $this->assertTrue($hasil->ok, $nomor);
    }

    public static function nomorSah(): array
    {
        return [
            'seri kontrak LMS v1.1' => ['KW-LMS-2027-000123'],
            'seri kontrak FMS v2' => ['LMS-2027-000123'],
            'pola lain sama sekali' => ['INV/2027/A.0001_x'],
            'satu karakter' => ['7'],
            'bagian dari nomor lain' => ['KW'],
        ];
    }

    #[DataProvider('nomorTidakCocok')]
    public function test_nomor_berbeda_ditolak_sebelum_apa_pun(string $dariFms, string $diharapkan): void
    {
        $hasil = $this->verifikasi('!!!bukan base64 sama sekali!!!', $dariFms, $diharapkan);

        $this->assertFalse($hasil->ok);
        $this->assertSame('NOMOR_TIDAK_COCOK', $hasil->code, 'nomor diperiksa PERTAMA (paling murah)');
        $this->assertNull($hasil->bytes);
    }

    public static function nomorTidakCocok(): array
    {
        return [
            'beda satu karakter' => ['KW-LMS-2027-000124', 'KW-LMS-2027-000123'],
            'huruf besar kecil' => ['kw-lms-2027-000123', 'KW-LMS-2027-000123'],
            'spasi di ujung' => ['KW-LMS-2027-000123 ', 'KW-LMS-2027-000123'],
            'awalan saja' => ['KW-LMS-2027', 'KW-LMS-2027-000123'],
            'seri lain' => ['LMS-2027-000123', 'KW-LMS-2027-000123'],
            'nomor harapan kosong' => ['KW-LMS-2027-000123', ''],
        ];
    }

    public function test_base64_kosong_dan_hanya_spasi_ditolak_sebagai_kosong(): void
    {
        $this->assertSame('PDF_KOSONG', $this->verifikasi('')->code);
        $this->assertSame('PDF_KOSONG', $this->verifikasi("  \n ")->code, 'hanya spasi: hasil decode kosong');
    }

    #[DataProvider('base64Rusak')]
    public function test_base64_rusak_ditolak_dengan_mode_ketat(string $base64): void
    {
        $this->assertSame('PDF_BASE64_RUSAK', $this->verifikasi($base64)->code);
    }

    public static function base64Rusak(): array
    {
        return [
            'karakter di luar alfabet' => ['!!!bukan-base64!!!'],
            'url-safe (garis bawah dan minus)' => ['JVBERi0-_w'],
            'data uri' => ['data:application/pdf;base64,JVBERi0xLjQK'],
            'tanda sama di tengah' => ['JVBE=Ri0x'],
            'tag html' => ['<html></html>'],
        ];
    }

    public function test_base64_dengan_baris_baru_spasi_dan_tanpa_padding_diterima_karena_yang_menentukan_awalan_pdf(): void
    {
        $pdf = self::tinyPdf();
        $encoded = base64_encode($pdf);

        $this->assertTrue($this->verifikasi(chunk_split($encoded, 76, "\r\n"))->ok, 'MIME 76 kolom');
        $this->assertTrue($this->verifikasi(' '.$encoded.' ')->ok, 'spasi di ujung');
        $this->assertTrue($this->verifikasi(rtrim($encoded, '='))->ok, 'tanpa padding');
    }

    public function test_pdf_tepat_2_mib_diterima_dan_2_mib_lebih_satu_byte_ditolak_sesudah_decode(): void
    {
        $tepat = $this->verifikasi(base64_encode($this->pdfDenganUkuran(2 * 1024 * 1024)));
        $this->assertTrue($tepat->ok, 'tepat 2 MiB diterima');
        $this->assertSame(2 * 1024 * 1024, $tepat->size());

        $lebih = $this->verifikasi(base64_encode($this->pdfDenganUkuran(2 * 1024 * 1024 + 1)));
        $this->assertFalse($lebih->ok);
        $this->assertSame('PDF_TERLALU_BESAR', $lebih->code, '2 MiB + 1 byte lolos batas panjang base64 (2.796.204) tetapi gagal ukuran hasil decode');
        $this->assertSame(FmsReceiptPdfVerifier::MAX_BASE64_CHARS, strlen(base64_encode($this->pdfDenganUkuran(2 * 1024 * 1024 + 1))), 'prasyarat: panjang base64 tepat di batas');
    }

    public function test_ukuran_diperiksa_sebelum_decode_string_raksasa_yang_bukan_base64_tetap_terlalu_besar(): void
    {
        // Seandainya decode dijalankan lebih dulu hasilnya PDF_BASE64_RUSAK (tanda seru). Hasil harus PDF_TERLALU_BESAR.
        $hasil = $this->verifikasi(str_repeat('A', FmsReceiptPdfVerifier::MAX_BASE64_CHARS + 1).'!');

        $this->assertFalse($hasil->ok);
        $this->assertSame('PDF_TERLALU_BESAR', $hasil->code);
    }

    public function test_tepat_di_batas_panjang_base64_masih_sampai_ke_decode(): void
    {
        $hasil = $this->verifikasi(str_repeat('!', FmsReceiptPdfVerifier::MAX_BASE64_CHARS));

        $this->assertSame('PDF_BASE64_RUSAK', $hasil->code, 'panjang == batas tidak ditolak lebih awal');
    }

    #[DataProvider('bukanPdf')]
    public function test_isi_tanpa_awalan_pdf_ditolak(string $isi): void
    {
        $this->assertSame('PDF_BUKAN_PDF', $this->verifikasi(base64_encode($isi))->code);
    }

    public static function bukanPdf(): array
    {
        return [
            'html' => ['<html><body>Kwitansi</body></html>'],
            'tanpa tanda hubung' => ['%PDF1.4 isi'],
            'spasi di depan' => [' %PDF-1.4 isi'],
            'bom di depan' => ["\xEF\xBB\xBF%PDF-1.4 isi"],
            'huruf kecil' => ['%pdf-1.4 isi'],
            'json galat' => ['{"error":"x"}'],
            'zip' => ["PK\x03\x04isi"],
        ];
    }

    public function test_hasil_bukan_ok_tidak_menjatuhkan_verifikator(): void
    {
        foreach ([
            new FmsReceiptPdfResult(FmsReceiptPdfResult::NOT_FOUND, 404, FmsReceiptEmailCodes::FMS_NOT_FOUND),
            new FmsReceiptPdfResult(FmsReceiptPdfResult::OK, 200),
        ] as $hasil) {
            $verifikasi = (new FmsReceiptPdfVerifier)->verify($hasil, self::NOMOR);

            $this->assertFalse($verifikasi->ok);
            $this->assertSame('FMS_RESPONS_TIDAK_SAH', $verifikasi->code);
        }
    }

    public function test_semua_kode_galat_ada_di_daftar_tertutup(): void
    {
        $kode = [
            $this->verifikasi('', self::NOMOR)->code,
            $this->verifikasi('x', 'lain')->code,
            $this->verifikasi('!!!')->code,
            $this->verifikasi(str_repeat('A', FmsReceiptPdfVerifier::MAX_BASE64_CHARS + 1))->code,
            $this->verifikasi(base64_encode('<html>'))->code,
        ];

        foreach ($kode as $k) {
            $this->assertTrue(FmsReceiptEmailCodes::isValid($k), (string) $k);
        }

        $this->assertSame(['PDF_KOSONG', 'NOMOR_TIDAK_COCOK', 'PDF_BASE64_RUSAK', 'PDF_TERLALU_BESAR', 'PDF_BUKAN_PDF'], $kode);
    }

    public function test_objek_hasil_menyembunyikan_pdf_dan_menolak_serialisasi(): void
    {
        $pdf = self::tinyPdf('RAHASIA-ISI-PDF');
        $hasil = $this->verifikasi(base64_encode($pdf));
        $mentah = $this->hasil(base64_encode($pdf));

        foreach ([$hasil, $mentah] as $objek) {
            $this->assertStringNotContainsString('RAHASIA-ISI-PDF', print_r($objek, true));
            $this->assertStringNotContainsString(base64_encode('RAHASIA-ISI-PDF'), print_r($objek, true));
            $this->assertStringNotContainsString(substr(base64_encode($pdf), 0, 40), print_r($objek, true));
        }

        $this->assertStringContainsString('disembunyikan', print_r($hasil, true));

        foreach ([$hasil, $mentah] as $objek) {
            try {
                serialize($objek);
                $this->fail('serialisasi harus ditolak');
            } catch (LogicException $e) {
                $this->assertStringContainsString('tidak boleh diserialkan', $e->getMessage());
            }
        }
    }

    public function test_verifikator_tidak_menulis_apa_pun_ke_disk(): void
    {
        $sebelum = glob(sys_get_temp_dir().'/*') ?: [];
        $this->verifikasi(base64_encode(self::tinyPdf('TIDAK-BOLEH-TERTULIS')));
        $sesudah = glob(sys_get_temp_dir().'/*') ?: [];

        $this->assertSame([], array_values(array_diff($sesudah, $sebelum)), 'tidak ada berkas baru di direktori sementara');
    }
}
