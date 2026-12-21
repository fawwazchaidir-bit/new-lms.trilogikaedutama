<?php

namespace Tests\Unit\Fms;

use App\Services\Fms\FmsSignature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * L-2: tanda tangan FMS1-HMAC-SHA256 harus SAMA dengan klien contoh FMS (docs/examples/fms-client.mjs dan fms-client.php di repo
 * FMS). Nilai di bawah adalah keluaran referensi yang dihitung SEKALI dengan fungsi sign() klien contoh .mjs lewat Node pada
 * masukan tetap (dan dicocokkan dengan fms-client.php untuk vektor pertama); tes ini TIDAK memanggil Node. Semua rahasia
 * jelas palsu.
 */
class FmsSignatureTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string, 2: string, 3: array<string, string|list<string>>, 4: int, 5: string, 6: string, 7: string, 8: string}> */
    public static function goldenVectors(): array
    {
        return [
            // Vektor tetap di docs/INTEGRATION.md FMS (diverifikasi silang PHP, openssl, dan Node oleh FMS).
            'vektor INTEGRATION.md' => [
                'fmss_test-secret', 'POST', '/api/integration/v1/demo', ['b' => '2', 'a' => ['1', 'é !']], 1790000000, 'abcdefghijklmnop0123456789',
                '{"nama":"Budi","jumlah":150000}',
                "FMS1-HMAC-SHA256\nPOST\n/api/integration/v1/demo\na=%C3%A9%20%21&a=1&b=2\n1790000000\nabcdefghijklmnop0123456789\ndd4f747734879562489488dc4a73adb1316fa50a188b0a14972434fb77093f86",
                'a70c7bfcd6ecd57efd951934949329c4b5e1c770411ddb127afe47ac2be06501',
            ],
            // Bentuk yang benar-benar dikirim LMS: POST ke lms-sales, tanpa query, badan JSON dengan unicode, tanda petik, dan garis miring.
            'lms-sales tanpa query' => [
                'fmss_secret-palsu-untuk-uji', 'POST', '/api/integration/v1/lms-sales', [], 1798761600, '0123456789abcdef0123456789abcdef',
                '{"event":"sale.paid","source":"lms_checkout","lms_transaction_id":4567,"order_id":"TRX-UJI-0001","gross_amount":299000,"buyer":{"name":"Pembeli Uji é/ü","email":"uji@example.test"},"items":[{"product_code":"EL-UJI-L1","title":"Kelas \"Uji\" & <Satu>","net_amount":299000}]}',
                "FMS1-HMAC-SHA256\nPOST\n/api/integration/v1/lms-sales\n\n1798761600\n0123456789abcdef0123456789abcdef\n40e5236a5575f8ab4b4699d2c2409b393181b1be0f339daeb5332d7ec55889b3",
                '76e617fd6417265855f48f6393688b6c96b81ce232b4f726919231f61498470b',
            ],
            // FMS di belakang prefiks path: yang ditandatangani adalah path yang dilihat aplikasi (apa adanya dari URL).
            'lms-sales di belakang prefiks path' => [
                'fmss_rahasia-lain-palsu', 'POST', '/fms/api/integration/v1/lms-sales', [], 1798761661, 'Zm9vYmFyLWJheg_-ABCDEF0123',
                '{"a":1}',
                "FMS1-HMAC-SHA256\nPOST\n/fms/api/integration/v1/lms-sales\n\n1798761661\nZm9vYmFyLWJheg_-ABCDEF0123\n015abd7f5cc57a2dd94b7590f04ad8084273905ee33ec5cebeae62276a97f862",
                '15c89ab19024a6e5852c5eb3a774dbbf364c11e26510806117a18220645885cb',
            ],
        ];
    }

    #[DataProvider('goldenVectors')]
    public function test_tanda_tangan_sama_dengan_klien_contoh_fms(string $secret, string $method, string $path, array $query, int $timestamp, string $nonce, string $body, string $canonical, string $signature): void
    {
        $this->assertSame($canonical, FmsSignature::canonicalString($method, $path, $query, $timestamp, $nonce, $body));
        $this->assertSame($signature, FmsSignature::sign($secret, $method, $path, $query, $timestamp, $nonce, $body));
    }

    public function test_metode_huruf_kecil_dinormalkan_dan_timestamp_boleh_teks(): void
    {
        $this->assertSame(
            'a70c7bfcd6ecd57efd951934949329c4b5e1c770411ddb127afe47ac2be06501',
            FmsSignature::sign('fmss_test-secret', 'post', '/api/integration/v1/demo', ['b' => '2', 'a' => ['1', 'é !']], '1790000000', 'abcdefghijklmnop0123456789', '{"nama":"Budi","jumlah":150000}')
        );
    }

    public function test_satu_bita_berbeda_pada_badan_atau_rahasia_mengubah_tanda_tangan(): void
    {
        [$secret, $method, $path, $query, $timestamp, $nonce, $body, , $signature] = self::goldenVectors()['lms-sales tanpa query'];

        $this->assertNotSame($signature, FmsSignature::sign($secret, $method, $path, $query, $timestamp, $nonce, $body.' '), 'badan yang diserialisasi ulang menghasilkan tanda tangan lain');
        $this->assertNotSame($signature, FmsSignature::sign($secret.'x', $method, $path, $query, $timestamp, $nonce, $body));
        $this->assertNotSame($signature, FmsSignature::sign($secret, $method, $path, $query, $timestamp + 1, $nonce, $body));
        $this->assertNotSame($signature, FmsSignature::sign($secret, $method, $path, $query, $timestamp, $nonce.'x', $body));
    }

    public function test_query_kanonik_dikodekan_rfc3986_dan_diurutkan(): void
    {
        $this->assertSame('', FmsSignature::canonicalQuery([]));
        $this->assertSame('a=%C3%A9%20%21&a=1&b=2', FmsSignature::canonicalQuery(['b' => '2', 'a' => ['1', 'é !']]));
        $this->assertSame('a%20b=c%2Bd', FmsSignature::canonicalQuery(['a b' => 'c+d']), 'spasi %20 (bukan +), plus dikodekan');
    }

    public function test_nonce_baru_tiap_panggilan_dan_sesuai_aturan_fms(): void
    {
        $nonces = array_map(fn () => FmsSignature::newNonce(), range(1, 50));

        $this->assertCount(50, array_unique($nonces));

        foreach ($nonces as $nonce) {
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{16,64}$/', $nonce);
        }
    }
}
