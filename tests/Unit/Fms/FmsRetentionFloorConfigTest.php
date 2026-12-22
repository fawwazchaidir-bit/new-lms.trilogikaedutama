<?php

namespace Tests\Unit\Fms;

use App\Support\FmsConfig;
use Tests\TestCase;

/**
 * L-7b (minor #50, U-33): batas aman retensi 60 hari pada pembaca pengaturan. FMS_RETENTION_DAYS di bawah 60 TIDAK berlaku (dipakai
 * bawaan 90); nilai kosong, nol, negatif, atau bukan angka tetap jatuh ke bawaan seperti sebelumnya. Berkas config dimuat ulang dengan
 * variabel lingkungan yang dikendalikan tes, seperti FmsL7ConfigTest.
 */
class FmsRetentionFloorConfigTest extends TestCase
{
    /** @var array{0: mixed, 1: mixed, 2: string|false} */
    private array $saved;

    protected function setUp(): void
    {
        parent::setUp();

        $this->saved = [$_ENV['FMS_RETENTION_DAYS'] ?? null, $_SERVER['FMS_RETENTION_DAYS'] ?? null, getenv('FMS_RETENTION_DAYS')];
        unset($_ENV['FMS_RETENTION_DAYS'], $_SERVER['FMS_RETENTION_DAYS']);
        putenv('FMS_RETENTION_DAYS');
    }

    protected function tearDown(): void
    {
        [$env, $server, $getenv] = $this->saved;
        $env === null ? null : $_ENV['FMS_RETENTION_DAYS'] = $env;
        $server === null ? null : $_SERVER['FMS_RETENTION_DAYS'] = $server;
        $getenv === false ? putenv('FMS_RETENTION_DAYS') : putenv("FMS_RETENTION_DAYS={$getenv}");

        parent::tearDown();
    }

    private function loadWithEnv(?string $value): void
    {
        if ($value !== null) {
            putenv("FMS_RETENTION_DAYS={$value}");
            $_ENV['FMS_RETENTION_DAYS'] = $value;
            $_SERVER['FMS_RETENTION_DAYS'] = $value;
        }

        config(['fms' => require base_path('config/fms.php')]);

        unset($_ENV['FMS_RETENTION_DAYS'], $_SERVER['FMS_RETENTION_DAYS']);
        putenv('FMS_RETENTION_DAYS');
    }

    public function test_batas_aman_enam_puluh_hari_dan_bawaan_sembilan_puluh(): void
    {
        $this->assertSame(60, FmsConfig::RETENTION_FLOOR_DAYS);
        $this->assertSame(90, FmsConfig::DEFAULT_RETENTION_DAYS);
        $this->assertGreaterThanOrEqual(FmsConfig::RETENTION_FLOOR_DAYS, FmsConfig::DEFAULT_RETENTION_DAYS);
    }

    public function test_env_di_bawah_batas_tidak_berlaku_dan_dilaporkan_sebagai_di_bawah_batas(): void
    {
        foreach ([1, 30, 59] as $value) {
            $this->loadWithEnv((string) $value);

            $this->assertSame(90, FmsConfig::retentionDays(), "FMS_RETENTION_DAYS={$value} tidak berlaku");
            $this->assertSame($value, FmsConfig::retentionDaysBelowFloor(), "FMS_RETENTION_DAYS={$value} dilaporkan");
        }
    }

    public function test_env_enam_puluh_ke_atas_berlaku_apa_adanya(): void
    {
        foreach ([60, 61, 90, 180, 3650] as $value) {
            $this->loadWithEnv((string) $value);

            $this->assertSame($value, FmsConfig::retentionDays());
            $this->assertNull(FmsConfig::retentionDaysBelowFloor(), "{$value} bukan di bawah batas");
        }
    }

    public function test_nilai_kosong_nol_negatif_atau_bukan_angka_jatuh_ke_bawaan_tanpa_peringatan(): void
    {
        foreach ([null, '', '0', '-5', 'abc'] as $value) {
            $this->loadWithEnv($value);

            $this->assertSame(90, FmsConfig::retentionDays(), var_export($value, true));
            $this->assertNull(FmsConfig::retentionDaysBelowFloor(), var_export($value, true).': bukan "di bawah batas", jadi tanpa peringatan');
        }
    }

    public function test_pembaca_aman_untuk_nilai_langsung_di_config(): void
    {
        foreach ([null, 0, -1, 1, 59] as $setting) {
            config(['fms.retention_days' => $setting]);
            $this->assertSame(90, FmsConfig::retentionDays(), var_export($setting, true));
        }

        config(['fms.retention_days' => 60]);
        $this->assertSame(60, FmsConfig::retentionDays(), 'tepat di batas berlaku');
    }
}
