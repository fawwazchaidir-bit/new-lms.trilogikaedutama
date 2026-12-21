<?php

namespace Tests\Feature;

use App\Support\FmsConfig;
use Tests\TestCase;

/**
 * L-1 (D1): config/fms.php dan App\Support\FmsConfig. Berkas config dimuat ulang (require) dengan variabel lingkungan yang
 * dikendalikan tes; nilai bawaan harus aman (pengiriman mati, produksi tidak dikirimi bila tidak diminta).
 */
class FmsConfigTest extends TestCase
{
    private const VARS = [
        'FMS_SYNC_ENABLED', 'FMS_SYNC_TARGETS', 'FMS_SYNC_SEND_TARGETS', 'FMS_SYNC_START_AT', 'FMS_ORDER_LIMIT',
        'FMS_STAGING_URL', 'FMS_STAGING_KEY_ID', 'FMS_STAGING_SECRET', 'FMS_PRODUKSI_URL', 'FMS_PRODUKSI_KEY_ID', 'FMS_PRODUKSI_SECRET',
        'FMS_HTTP_TIMEOUT', 'FMS_SEND_BATCH',
    ];

    /** @var array<string, mixed> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Bersihkan dari semua sumber yang dibaca env(): $_ENV, $_SERVER, dan getenv(). Dipulihkan di tearDown.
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

    /** Muat config/fms.php dengan variabel yang diberikan, lalu pasang ke config() aplikasi. */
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

    public function test_bawaan_aman(): void
    {
        $config = $this->load();

        $this->assertFalse($config['sync_enabled'], 'pengiriman mati bawaan');
        $this->assertSame(['staging', 'produksi'], $config['targets']);
        $this->assertSame(['staging', 'produksi'], $config['send_targets'], 'bawaan send_targets = targets');
        $this->assertSame('2027-01-01T00:00:00+07:00', $config['start_at']);
        $this->assertSame(5000000, $config['order_limit']);
        $this->assertSame(12, $config['http_timeout']);
        $this->assertSame(25, $config['batch_size']);
        $this->assertNull($config['connections']['staging']['secret']);

        $this->assertFalse(FmsConfig::syncEnabled());
        $this->assertSame(['staging', 'produksi'], FmsConfig::targetsWithoutCredentials());
        $this->assertSame('2027-01-01 00:00:00', FmsConfig::startAt()->format('Y-m-d H:i:s'));
        $this->assertSame('+07:00', FmsConfig::startAt()->format('P'));
        $this->assertSame(5000000, FmsConfig::orderLimit());
    }

    public function test_saklar_induk_hanya_menyala_untuk_nilai_yang_jelas_benar(): void
    {
        foreach (['true', '1', 'on', 'yes', 'TRUE'] as $value) {
            $this->assertTrue($this->load(['FMS_SYNC_ENABLED' => $value])['sync_enabled'], $value);
        }

        foreach (['false', '0', 'off', 'no', '', 'ya', 'tru', 'enable'] as $value) {
            $this->assertFalse($this->load(['FMS_SYNC_ENABLED' => $value])['sync_enabled'], "'{$value}' harus mati");
        }
    }

    public function test_daftar_target_dirapikan_dan_kosong_jatuh_ke_bawaan(): void
    {
        $config = $this->load(['FMS_SYNC_TARGETS' => ' Staging , PRODUKSI,staging, ,dev/../x ']);
        $this->assertSame(['staging', 'produksi', 'devx'], $config['targets']);

        $this->assertSame(['staging', 'produksi'], $this->load(['FMS_SYNC_TARGETS' => ''])['targets']);
        $this->assertSame(['staging', 'produksi'], $this->load(['FMS_SYNC_TARGETS' => ' , '])['targets'], 'hanya koma: bawaan, bukan daftar kosong');
        $this->assertSame(['staging', 'produksi'], $this->load(['FMS_SYNC_TARGETS' => 'staging,produksi', 'FMS_SYNC_SEND_TARGETS' => ','])['send_targets']);
    }

    public function test_mode_bayangan_hanya_staging_dikirimi_tetapi_kedua_target_terkumpul(): void
    {
        $this->load(['FMS_SYNC_SEND_TARGETS' => 'staging']);

        $this->assertSame(['staging', 'produksi'], FmsConfig::targets());
        $this->assertSame(['staging'], FmsConfig::sendTargets());
    }

    public function test_target_kirim_dibatasi_ke_target_yang_barisnya_dibuat(): void
    {
        $this->load(['FMS_SYNC_TARGETS' => 'staging', 'FMS_SYNC_SEND_TARGETS' => 'staging,produksi']);

        $this->assertSame(['staging'], FmsConfig::targets());
        $this->assertSame(['staging'], FmsConfig::sendTargets(), 'produksi tidak punya baris, jadi tidak ada yang dikirim');
    }

    public function test_batas_waktu_dan_nominal_dari_env_dengan_nilai_rusak_jatuh_ke_bawaan(): void
    {
        $this->load(['FMS_SYNC_START_AT' => '2027-02-01T08:30:00+07:00', 'FMS_ORDER_LIMIT' => '7500000', 'FMS_HTTP_TIMEOUT' => '15', 'FMS_SEND_BATCH' => '10']);
        $this->assertSame('2027-02-01 08:30:00', FmsConfig::startAt()->format('Y-m-d H:i:s'));
        $this->assertSame(7500000, FmsConfig::orderLimit());
        $this->assertSame(15, FmsConfig::httpTimeout());
        $this->assertSame(10, FmsConfig::batchSize());

        $this->load(['FMS_SYNC_START_AT' => 'bukan tanggal', 'FMS_ORDER_LIMIT' => 'abc', 'FMS_HTTP_TIMEOUT' => '-3', 'FMS_SEND_BATCH' => '0']);
        $this->assertSame('2027-01-01 00:00:00', FmsConfig::startAt()->format('Y-m-d H:i:s'), 'tanggal rusak jatuh ke bawaan kontrak');
        $this->assertSame(5000000, FmsConfig::orderLimit());
        $this->assertSame(12, FmsConfig::httpTimeout());
        $this->assertSame(25, FmsConfig::batchSize());
    }

    public function test_kredensial_lengkap_per_target_dan_tidak_lengkap_dilaporkan(): void
    {
        $this->load([
            'FMS_STAGING_URL' => 'https://fms-staging.contoh.test/api/integration/v1/lms-sales/',
            'FMS_STAGING_KEY_ID' => 'fmsk_palsu_uji',
            'FMS_STAGING_SECRET' => 'fmss_rahasia-palsu-uji',
            'FMS_PRODUKSI_URL' => 'https://fms.contoh.test/api/integration/v1/lms-sales',
            'FMS_PRODUKSI_KEY_ID' => 'fmsk_palsu_produksi',
            // rahasia produksi sengaja kosong
        ]);

        $this->assertTrue(FmsConfig::isConfigured('staging'));
        $this->assertSame([
            'url' => 'https://fms-staging.contoh.test/api/integration/v1/lms-sales',
            'key_id' => 'fmsk_palsu_uji',
            'secret' => 'fmss_rahasia-palsu-uji',
        ], FmsConfig::connection('staging'), 'garis miring di ujung URL dibuang');

        $this->assertFalse(FmsConfig::isConfigured('produksi'));
        $this->assertNull(FmsConfig::connection('produksi'));
        $this->assertSame(['produksi'], FmsConfig::targetsWithoutCredentials());
        $this->assertNull(FmsConfig::connection('tidak-ada'));
    }

    public function test_url_yang_bukan_http_dan_spasi_kosong_dianggap_tidak_lengkap(): void
    {
        foreach (['ftp://fms.contoh.test/x', 'fms.contoh.test/api', '   ', 'javascript:alert(1)'] as $url) {
            $this->load(['FMS_STAGING_URL' => $url, 'FMS_STAGING_KEY_ID' => 'fmsk_palsu', 'FMS_STAGING_SECRET' => 'fmss_palsu']);
            $this->assertFalse(FmsConfig::isConfigured('staging'), $url);
        }

        $this->load(['FMS_STAGING_URL' => 'http://127.0.0.1:8355/api/integration/v1/lms-sales', 'FMS_STAGING_KEY_ID' => ' fmsk_palsu ', 'FMS_STAGING_SECRET' => 'fmss_palsu']);
        $this->assertSame('fmsk_palsu', FmsConfig::connection('staging')['key_id'], 'spasi di ujung dibuang');
    }
}
