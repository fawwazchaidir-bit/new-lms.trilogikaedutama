<?php

namespace Tests\Unit;

use App\Support\WebEnrollAccess;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * L-8: penguraian ketat WEB_ENROLL_ACCESS_DAYS. Murni (tanpa aplikasi dan tanpa database): hanya WebEnrollAccess::parse(),
 * problem(), dan isMisconfigured(). Nilai valid = bilangan bulat 1..3650; yang lain = null (tanpa batas), dan hanya nilai yang
 * TERISI tetapi salah yang dianggap salah konfigurasi (kosong dan "0" sengaja mati, bukan salah).
 */
class WebEnrollAccessParseTest extends TestCase
{
    public function test_batas_atas_wajar_adalah_3650_hari(): void
    {
        $this->assertSame(3650, WebEnrollAccess::MAX_DAYS);
    }

    /** @return array<string, array{0: mixed, 1: ?int}> */
    public static function nilaiValid(): array
    {
        return [
            'string 730 (nilai pemilik)' => ['730', 730],
            'int 730' => [730, 730],
            'spasi di tepi dibuang' => [' 730 ', 730],
            'baris baru di tepi dibuang' => ["730\n", 730],
            'tab di tepi dibuang' => ["\t365\t", 365],
            'batas bawah 1' => ['1', 1],
            'int 1' => [1, 1],
            'batas atas 3650' => ['3650', 3650],
            'int 3650' => [3650, 3650],
            '365' => ['365', 365],
            '90' => ['90', 90],
        ];
    }

    #[DataProvider('nilaiValid')]
    public function test_nilai_valid_menghasilkan_jumlah_hari_dan_bukan_salah_konfigurasi(mixed $raw, int $expected): void
    {
        $this->assertSame($expected, WebEnrollAccess::parse($raw));
        $this->assertNull(WebEnrollAccess::problem($raw));
        $this->assertFalse(WebEnrollAccess::isMisconfigured($raw));
    }

    /** @return array<string, array{0: mixed}> nilai yang SENGAJA mati: tidak ada, kosong, nol, atau false */
    public static function nilaiMatiEksplisit(): array
    {
        return [
            'null (env tidak ada)' => [null],
            'string kosong' => [''],
            'hanya spasi' => ['   '],
            'hanya baris baru' => ["\n"],
            'string 0' => ['0'],
            'string 0 dengan spasi' => [' 0 '],
            'int 0' => [0],
            'false (env bernilai false)' => [false],
        ];
    }

    #[DataProvider('nilaiMatiEksplisit')]
    public function test_nilai_mati_eksplisit_adalah_tanpa_batas_dan_bukan_salah_konfigurasi(mixed $raw): void
    {
        $this->assertNull(WebEnrollAccess::parse($raw));
        $this->assertNull(WebEnrollAccess::problem($raw));
        $this->assertFalse(WebEnrollAccess::isMisconfigured($raw));
    }

    /** @return array<string, array{0: mixed, 1: string}> */
    public static function nilaiTidakValid(): array
    {
        $bukanBulatPositif = WebEnrollAccess::REASON_NOT_POSITIVE_INTEGER;
        $diAtasBatas = WebEnrollAccess::REASON_ABOVE_LIMIT;

        return [
            'satu di atas batas (string)' => ['3651', $diAtasBatas],
            'satu di atas batas (int)' => [3651, $diAtasBatas],
            'empat digit di atas batas' => ['9999', $diAtasBatas],
            'lima digit' => ['10000', $diAtasBatas],
            'angka raksasa (string)' => ['99999999999999999999', $diAtasBatas],
            'int sangat besar' => [PHP_INT_MAX, $diAtasBatas],
            'negatif (string)' => ['-5', $bukanBulatPositif],
            'negatif (int)' => [-5, $bukanBulatPositif],
            'minus satu' => ['-1', $bukanBulatPositif],
            'pecahan titik' => ['7.5', $bukanBulatPositif],
            'pecahan 730.5' => ['730.5', $bukanBulatPositif],
            'pecahan koma' => ['7,5', $bukanBulatPositif],
            'notasi ilmiah' => ['1e3', $bukanBulatPositif],
            'tanda plus' => ['+730', $bukanBulatPositif],
            'nol di depan' => ['0730', $bukanBulatPositif],
            'dua nol' => ['00', $bukanBulatPositif],
            'angka dengan satuan' => ['730 hari', $bukanBulatPositif],
            'teks' => ['abc', $bukanBulatPositif],
            'teks "null"' => ['null-teks', $bukanBulatPositif],
            'heksadesimal' => ['0x2DA', $bukanBulatPositif],
            'angka di tengah spasi' => ['7 30', $bukanBulatPositif],
            'boolean true' => [true, $bukanBulatPositif],
            'float bulat' => [730.0, $bukanBulatPositif],
            'float pecahan' => [730.5, $bukanBulatPositif],
            'array' => [[730], $bukanBulatPositif],
            'array kosong' => [[], $bukanBulatPositif],
            'objek' => [new \stdClass, $bukanBulatPositif],
        ];
    }

    #[DataProvider('nilaiTidakValid')]
    public function test_nilai_terisi_tetapi_tidak_valid_menjadi_tanpa_batas_dan_dihitung_salah_konfigurasi(mixed $raw, string $reason): void
    {
        $this->assertNull(WebEnrollAccess::parse($raw), 'Nilai tidak valid tidak boleh menghasilkan masa akses.');
        $this->assertSame($reason, WebEnrollAccess::problem($raw));
        $this->assertTrue(WebEnrollAccess::isMisconfigured($raw));
    }

    public function test_alasan_tidak_pernah_memuat_nilai_yang_diberikan(): void
    {
        foreach (['abc', '-5', '99999999999999999999', 'rahasia-salah-tempel'] as $raw) {
            $reason = (string) WebEnrollAccess::problem($raw);

            $this->assertNotSame('', $reason);
            $this->assertStringNotContainsString($raw, $reason);
        }
    }

    public function test_tidak_ada_nilai_yang_menghasilkan_masa_akses_nol_atau_negatif_atau_di_atas_batas(): void
    {
        $semua = [];
        foreach ([self::nilaiValid(), self::nilaiMatiEksplisit(), self::nilaiTidakValid()] as $set) {
            foreach ($set as $row) {
                $semua[] = $row[0];
            }
        }

        foreach ($semua as $raw) {
            $days = WebEnrollAccess::parse($raw);

            $this->assertTrue($days === null || ($days >= 1 && $days <= WebEnrollAccess::MAX_DAYS));
        }
    }
}
