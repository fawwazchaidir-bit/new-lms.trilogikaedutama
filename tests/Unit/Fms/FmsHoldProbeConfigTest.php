<?php

namespace Tests\Unit\Fms;

use App\Support\FmsConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-7b (tinjauan R1): pembaca pengaturan probe penahanan (FMS_HOLD_PROBE_MINUTES). Bawaan MATI (0): target yang ditahan tidak dikirimi
 * apa pun sampai konfigurasi berubah atau admin menindak baris penanda; tes lama dan kontrak menegaskan "berhenti sampai diperbaiki".
 * Berkas config dimuat ulang dengan variabel lingkungan yang dikendalikan tes, seperti FmsL7ConfigTest.
 */
class FmsHoldProbeConfigTest extends TestCase
{
    /** @var array{0: mixed, 1: mixed, 2: string|false} */
    private array $saved;

    protected function setUp(): void
    {
        parent::setUp();

        $this->saved = [$_ENV['FMS_HOLD_PROBE_MINUTES'] ?? null, $_SERVER['FMS_HOLD_PROBE_MINUTES'] ?? null, getenv('FMS_HOLD_PROBE_MINUTES')];
        unset($_ENV['FMS_HOLD_PROBE_MINUTES'], $_SERVER['FMS_HOLD_PROBE_MINUTES']);
        putenv('FMS_HOLD_PROBE_MINUTES');
    }

    protected function tearDown(): void
    {
        [$env, $server, $getenv] = $this->saved;
        $env === null ? null : $_ENV['FMS_HOLD_PROBE_MINUTES'] = $env;
        $server === null ? null : $_SERVER['FMS_HOLD_PROBE_MINUTES'] = $server;
        $getenv === false ? putenv('FMS_HOLD_PROBE_MINUTES') : putenv("FMS_HOLD_PROBE_MINUTES={$getenv}");

        parent::tearDown();
    }

    private function loadWithEnv(?string $value): void
    {
        if ($value !== null) {
            putenv("FMS_HOLD_PROBE_MINUTES={$value}");
            $_ENV['FMS_HOLD_PROBE_MINUTES'] = $value;
            $_SERVER['FMS_HOLD_PROBE_MINUTES'] = $value;
        }

        config(['fms' => require base_path('config/fms.php')]);

        unset($_ENV['FMS_HOLD_PROBE_MINUTES'], $_SERVER['FMS_HOLD_PROBE_MINUTES']);
        putenv('FMS_HOLD_PROBE_MINUTES');
    }

    public function test_bawaan_mati_tanpa_variabel_lingkungan(): void
    {
        $this->loadWithEnv(null);

        $this->assertSame(0, config('fms.hold_probe_minutes'));
        $this->assertSame(0, FmsConfig::holdProbeMinutes());
    }

    /** @return array<string, array{0: ?string, 1: int}> */
    public static function envValues(): array
    {
        return [
            'kosong' => ['', 0],
            'nol' => ['0', 0],
            'negatif' => ['-30', 0],
            'bukan angka' => ['abc', 0],
            'satu dinaikkan ke batas bawah' => ['1', 5],
            'empat dinaikkan ke batas bawah' => ['4', 5],
            'lima berlaku' => ['5', 5],
            'tiga puluh berlaku' => ['30', 30],
            'satu hari berlaku' => ['1440', 1440],
            'di atas satu hari dipotong' => ['1441', 1440],
            'meluap dipotong' => ['99999999999999999999', 1440],
        ];
    }

    #[DataProvider('envValues')]
    public function test_nilai_lingkungan_dirapikan(?string $env, int $expected): void
    {
        $this->loadWithEnv($env);

        $this->assertSame($expected, FmsConfig::holdProbeMinutes(), var_export($env, true));
    }

    public function test_batas_probe_adalah_konstanta_tunggal(): void
    {
        $this->assertSame(5, FmsConfig::HOLD_PROBE_MIN_MINUTES);
        $this->assertSame(1440, FmsConfig::HOLD_PROBE_MAX_MINUTES);
    }
}
