<?php

namespace Tests\Unit\Fms;

use App\Support\FmsConfig;
use Tests\TestCase;

/**
 * L-7b (L7-1): sidik jari konfigurasi target (FmsConfig::credentialFingerprint). Dipakai pengirim untuk mengenali "kredensial yang sama
 * yang tadi ditolak FMS" TANPA menyimpan URL, Key ID, atau rahasia. Murni konfigurasi: tanpa database dan tanpa jaringan.
 */
class FmsCredentialFingerprintTest extends TestCase
{
    private const URL = 'https://fms-staging.example.test/api/integration/v1/lms-sales';

    private const KEY_ID = 'fmsk_0123456789abcdef0123';

    private const SECRET = 'fmss_STAGING-palsu-uji-satu';

    protected function setUp(): void
    {
        parent::setUp();

        $this->connect();
    }

    private function connect(array $staging = [], array $produksi = []): void
    {
        config(['fms.connections' => [
            'staging' => array_merge(['url' => self::URL, 'key_id' => self::KEY_ID, 'secret' => self::SECRET], $staging),
            'produksi' => array_merge(['url' => 'https://fms-produksi.example.test/api/integration/v1/lms-sales', 'key_id' => 'fmsk_fedcba98765432100123', 'secret' => 'fmss_PRODUKSI-palsu-uji-dua'], $produksi),
        ]]);
    }

    public function test_deterministik_dan_tepat_enam_belas_karakter_heksa(): void
    {
        $first = FmsConfig::credentialFingerprint('staging');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', (string) $first);
        $this->assertSame($first, FmsConfig::credentialFingerprint('staging'), 'panggilan berulang menghasilkan nilai yang sama');
    }

    public function test_berbeda_bila_salah_satu_dari_target_url_key_id_atau_rahasia_berbeda(): void
    {
        $base = FmsConfig::credentialFingerprint('staging');

        $this->connect(['url' => 'https://fms-lain.example.test/api/integration/v1/lms-sales']);
        $this->assertNotSame($base, FmsConfig::credentialFingerprint('staging'), 'URL berbeda');

        $this->connect(['key_id' => 'fmsk_0000000000000000abcd']);
        $this->assertNotSame($base, FmsConfig::credentialFingerprint('staging'), 'Key ID berbeda');

        $this->connect(['secret' => 'fmss_STAGING-palsu-uji-baru']);
        $this->assertNotSame($base, FmsConfig::credentialFingerprint('staging'), 'rahasia berbeda');

        // Kredensial yang SAMA di dua target tetap berbeda sidiknya (nama target ikut dihitung).
        $this->connect([], ['url' => self::URL, 'key_id' => self::KEY_ID, 'secret' => self::SECRET]);
        $this->assertNotSame(FmsConfig::credentialFingerprint('staging'), FmsConfig::credentialFingerprint('produksi'), 'target berbeda');
    }

    public function test_perubahan_satu_karakter_pada_rahasia_mengubah_sidik(): void
    {
        $base = FmsConfig::credentialFingerprint('staging');

        $this->connect(['secret' => self::SECRET.'x']);
        $this->assertNotSame($base, FmsConfig::credentialFingerprint('staging'));

        $this->connect(['secret' => substr(self::SECRET, 0, -1)]);
        $this->assertNotSame($base, FmsConfig::credentialFingerprint('staging'));
    }

    public function test_berbeda_bila_app_key_berbeda_dan_tidak_dapat_ditebak_dari_hash_polos(): void
    {
        $base = FmsConfig::credentialFingerprint('staging');
        $plain = substr(hash('sha256', implode("\n", ['staging', self::URL, self::KEY_ID, self::SECRET])), 0, 16);

        $this->assertNotSame($plain, $base, 'berkunci APP_KEY: bukan hash polos yang dapat dicoba-coba dari salinan database');

        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        $this->assertNotSame($base, FmsConfig::credentialFingerprint('staging'), 'APP_KEY berbeda: sidik berbeda (penahanan lepas, paling buruk satu baris hangus lagi)');
    }

    public function test_normalisasi_spasi_dan_garis_miring_akhir_tidak_mengubah_sidik(): void
    {
        $base = FmsConfig::credentialFingerprint('staging');

        $this->connect(['url' => '  '.self::URL.'/  ', 'key_id' => ' '.self::KEY_ID.' ', 'secret' => "\t".self::SECRET."\n"]);

        $this->assertSame($base, FmsConfig::credentialFingerprint('staging'), 'yang dipakai pengirim sama, jadi sidiknya sama');
    }

    public function test_null_bila_kredensial_belum_lengkap_atau_url_bukan_http(): void
    {
        foreach ([['url' => ''], ['url' => null], ['key_id' => ''], ['secret' => ''], ['secret' => '   '], ['url' => 'ftp://fms.example.test/x'], ['url' => 'bukan-url']] as $broken) {
            $this->connect($broken);
            $this->assertNull(FmsConfig::credentialFingerprint('staging'), json_encode($broken));
        }

        $this->connect();
        $this->assertNull(FmsConfig::credentialFingerprint('tidak-ada'), 'target yang tidak dikonfigurasi');
        $this->assertNotNull(FmsConfig::credentialFingerprint('produksi'), 'target lain tidak terpengaruh');
    }

    public function test_sidik_tidak_memuat_rahasia_key_id_atau_url_dan_tidak_dapat_dibalik_menjadi_rahasia(): void
    {
        $fingerprint = (string) FmsConfig::credentialFingerprint('staging');

        $this->assertSame(16, strlen($fingerprint));

        foreach ([self::SECRET, self::KEY_ID, self::URL, 'example.test', 'fmss_', 'fmsk_', 'staging'] as $needle) {
            $this->assertStringNotContainsString($needle, $fingerprint);
        }

        // 16 heksa = 64 bit: cukup untuk mendeteksi perubahan, jauh dari cukup untuk menyimpulkan rahasia.
        $this->assertSame(64, strlen($fingerprint) * 4);
    }
}
