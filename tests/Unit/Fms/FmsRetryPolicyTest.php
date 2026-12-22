<?php

namespace Tests\Unit\Fms;

use App\Services\Fms\FmsRetryPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * L-2 (kontrak bagian 3): jeda percobaan ulang 1 menit, 5 menit, 30 menit, 2 jam, 6 jam, lalu harian; Retry-After diikuti.
 */
class FmsRetryPolicyTest extends TestCase
{
    /** @return array<string, array{0: int, 1: int}> */
    public static function schedule(): array
    {
        return [
            'gagal ke-1: 1 menit' => [1, 60],
            'gagal ke-2: 5 menit' => [2, 300],
            'gagal ke-3: 30 menit' => [3, 1800],
            'gagal ke-4: 2 jam' => [4, 7200],
            'gagal ke-5: 6 jam' => [5, 21600],
            'gagal ke-6: harian' => [6, 86400],
            'gagal ke-7: harian' => [7, 86400],
            'gagal ke-100: harian' => [100, 86400],
            'angka nol dibaca sebagai percobaan pertama' => [0, 60],
        ];
    }

    #[DataProvider('schedule')]
    public function test_jadwal_jeda(int $attempts, int $seconds): void
    {
        $this->assertSame($seconds, FmsRetryPolicy::delaySeconds($attempts));
    }

    public function test_retry_after_diikuti_persis_dan_dibatasi(): void
    {
        $this->assertSame(7, FmsRetryPolicy::delaySeconds(1, 7), 'Retry-After lebih pendek dari jadwal tetap diikuti');
        $this->assertSame(3600, FmsRetryPolicy::delaySeconds(1, 3600), 'Retry-After lebih panjang dari jadwal diikuti');
        $this->assertSame(1, FmsRetryPolicy::delaySeconds(3, 0), 'nol atau negatif dibatasi 1 detik');
        $this->assertSame(1, FmsRetryPolicy::delaySeconds(3, -50));
        $this->assertSame(86400, FmsRetryPolicy::delaySeconds(1, 999999999), 'dibatasi 24 jam');
    }
}
