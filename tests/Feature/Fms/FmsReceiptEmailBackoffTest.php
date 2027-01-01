<?php

namespace Tests\Feature\Fms;

use App\Services\Fms\FmsReceiptEmailBackoff;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * L-8 email (L8-2): jadwal coba ulang email kwitansi. Murni (tanpa aplikasi, jaringan, atau database).
 */
class FmsReceiptEmailBackoffTest extends TestCase
{
    public function test_jadwal_baku_1_menit_5_menit_30_menit_2_jam_12_jam_lalu_gagal(): void
    {
        $this->assertSame([60, 300, 1800, 7200, 43200], FmsReceiptEmailBackoff::DELAYS);
        $this->assertSame(6, FmsReceiptEmailBackoff::MAX_ATTEMPTS);
        $this->assertSame(
            [60, 300, 1800, 7200, 43200, null],
            array_map(fn (int $percobaan) => FmsReceiptEmailBackoff::delaySeconds($percobaan), [1, 2, 3, 4, 5, 6])
        );
    }

    #[DataProvider('percobaanDiLuarRentang')]
    public function test_percobaan_di_luar_rentang_tidak_melempar(int $percobaan, ?int $diharapkan): void
    {
        $this->assertSame($diharapkan, FmsReceiptEmailBackoff::delaySeconds($percobaan));
    }

    public static function percobaanDiLuarRentang(): array
    {
        return [
            'nol dianggap percobaan pertama' => [0, 60],
            'negatif dianggap percobaan pertama' => [-3, 60],
            'tujuh' => [7, null],
            'sangat besar' => [PHP_INT_MAX, null],
        ];
    }

    public function test_total_sebelum_gagal_sekitar_876_menit(): void
    {
        $this->assertSame(876 * 60, array_sum(FmsReceiptEmailBackoff::DELAYS), 'dari percobaan pertama sampai kegagalan keenam: 876 menit');
        $this->assertSame(60, FmsReceiptEmailBackoff::FOLLOWUP_DELAY_SECONDS);
    }

    public function test_waktu_berikutnya_tanpa_tenggat_adalah_sekarang_ditambah_jeda_dan_null_bila_habis(): void
    {
        $sekarang = Carbon::parse('2027-01-13 03:00:00', 'UTC');

        $this->assertEquals($sekarang->copy()->addSeconds(60), FmsReceiptEmailBackoff::nextAttemptAt(1, $sekarang));
        $this->assertEquals($sekarang->copy()->addSeconds(43200), FmsReceiptEmailBackoff::nextAttemptAt(5, $sekarang));
        $this->assertNull(FmsReceiptEmailBackoff::nextAttemptAt(6, $sekarang));
        $this->assertNull(FmsReceiptEmailBackoff::nextAttemptAt(6, $sekarang, $sekarang->copy()->addMinutes(5)), 'tenggat tidak memperpanjang percobaan');
        $this->assertSame('2027-01-13 03:00:00', $sekarang->toDateTimeString(), 'objek masukan tidak diubah');
    }

    public function test_tenggat_menjepit_jeda_yang_melompatinya(): void
    {
        $sekarang = Carbon::parse('2027-01-13 03:06:00', 'UTC');
        $tenggat = Carbon::parse('2027-01-13 03:15:00', 'UTC');

        // Jeda 30 menit akan jatuh di 03:36: dijepit ke tenggat 03:15 supaya email konfirmasi tanpa lampiran keluar tepat waktu.
        $this->assertEquals($tenggat, FmsReceiptEmailBackoff::nextAttemptAt(3, $sekarang, $tenggat));
        $this->assertEquals($sekarang->copy()->addSeconds(60), FmsReceiptEmailBackoff::nextAttemptAt(1, $sekarang, $tenggat), 'jeda pendek tidak dijepit');
        $this->assertNotSame($tenggat, FmsReceiptEmailBackoff::nextAttemptAt(3, $sekarang, $tenggat), 'salinan, bukan objek yang sama');
    }

    public function test_tenggat_yang_sudah_lewat_atau_sama_dengan_sekarang_tidak_menjepit(): void
    {
        $sekarang = Carbon::parse('2027-01-13 03:15:00', 'UTC');

        foreach ([$sekarang->copy(), $sekarang->copy()->subMinute(), $sekarang->copy()->subHour()] as $tenggat) {
            $this->assertEquals($sekarang->copy()->addSeconds(1800), FmsReceiptEmailBackoff::nextAttemptAt(3, $sekarang, $tenggat), 'sesudah tenggat jadwal baku berlaku (tanpa loop tiap menit)');
        }
    }

    public function test_zona_waktu_tidak_mempengaruhi_jepitan(): void
    {
        $utc = Carbon::parse('2027-01-13 03:06:00', 'UTC');
        $wib = Carbon::parse('2027-01-13 10:06:00', 'Asia/Jakarta');
        $tenggatWib = Carbon::parse('2027-01-13 10:15:00', 'Asia/Jakarta');

        $this->assertSame(
            FmsReceiptEmailBackoff::nextAttemptAt(3, $utc, $tenggatWib)->getTimestamp(),
            FmsReceiptEmailBackoff::nextAttemptAt(3, $wib, $tenggatWib)->getTimestamp()
        );
    }
}
