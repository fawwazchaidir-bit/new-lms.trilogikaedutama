<?php

namespace Tests\Unit\Fms;

use App\Support\FmsConfig;
use Tests\TestCase;

/**
 * L-7: tiga kunci konfigurasi baru (retensi K-U2, alamat dan jeda email ringkasan finance). Bawaan harus aman: retensi 90 hari,
 * email MATI (alamat kosong). Berkas config dimuat ulang dengan variabel lingkungan yang dikendalikan tes, seperti FmsConfigTest.
 */
class FmsL7ConfigTest extends TestCase
{
    private const VARS = ['FMS_RETENTION_DAYS', 'FMS_REVIEW_NOTIFY_EMAIL', 'FMS_REVIEW_NOTIFY_INTERVAL'];

    /** @var array<string, mixed> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::VARS as $name) {
            $this->saved[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => [$env, $server, $getenv]) {
            $env === null ? null : $_ENV[$name] = $env;
            $server === null ? null : $_SERVER[$name] = $server;
            $getenv === false ? putenv($name) : putenv("{$name}={$getenv}");
        }

        parent::tearDown();
    }

    private function load(array $vars = []): array
    {
        foreach ($vars as $name => $value) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        $config = require base_path('config/fms.php');
        config(['fms' => $config]);

        foreach (array_keys($vars) as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }

        return $config;
    }

    public function test_bawaan_retensi_sembilan_puluh_hari_dan_email_mati(): void
    {
        $config = $this->load();

        $this->assertSame(90, $config['retention_days']);
        $this->assertSame('', $config['review_notify_email']);
        $this->assertSame(60, $config['review_notify_interval']);

        $this->assertSame(90, FmsConfig::retentionDays());
        $this->assertNull(FmsConfig::reviewNotifyEmail(), 'alamat kosong = mati');
        $this->assertSame(60, FmsConfig::reviewNotifyIntervalMinutes());
    }

    public function test_retensi_diatur_dari_env_dan_nilai_tidak_sah_jatuh_ke_bawaan(): void
    {
        // L-7b: 30 di bawah batas aman 60 hari dan tidak berlaku lagi (kasusnya diuji di FmsRetentionFloorConfigTest); 75 berlaku.
        $this->load(['FMS_RETENTION_DAYS' => '75']);
        $this->assertSame(75, FmsConfig::retentionDays());

        foreach (['0', '-5', 'abc', ''] as $value) {
            $this->load(['FMS_RETENTION_DAYS' => $value]);
            $this->assertSame(90, FmsConfig::retentionDays(), "'{$value}' jatuh ke bawaan 90");
        }
    }

    public function test_alamat_email_hanya_menyala_bila_sah(): void
    {
        $this->load(['FMS_REVIEW_NOTIFY_EMAIL' => 'finance@example.test']);
        $this->assertSame('finance@example.test', FmsConfig::reviewNotifyEmail());

        $this->load(['FMS_REVIEW_NOTIFY_EMAIL' => '  finance@example.test  ']);
        $this->assertSame('finance@example.test', FmsConfig::reviewNotifyEmail(), 'spasi di ujung dibuang');

        foreach (['finance', 'a@', '@b.test', 'a b@c.test', 'bukan email'] as $value) {
            $this->load(['FMS_REVIEW_NOTIFY_EMAIL' => $value]);
            $this->assertNull(FmsConfig::reviewNotifyEmail(), "'{$value}' tidak sah: fitur mati");
        }
    }

    public function test_jeda_email_diatur_dan_nilai_tidak_sah_jatuh_ke_bawaan(): void
    {
        $this->load(['FMS_REVIEW_NOTIFY_INTERVAL' => '15']);
        $this->assertSame(15, FmsConfig::reviewNotifyIntervalMinutes());

        foreach (['0', '-1', 'x'] as $value) {
            $this->load(['FMS_REVIEW_NOTIFY_INTERVAL' => $value]);
            $this->assertSame(60, FmsConfig::reviewNotifyIntervalMinutes(), "'{$value}'");
        }
    }

    public function test_pengirim_tetap_mati_bawaan_dan_kunci_baru_tidak_mengubahnya(): void
    {
        $config = $this->load();

        $this->assertFalse($config['sync_enabled']);
        $this->assertFalse(FmsConfig::syncEnabled());
    }
}
