<?php

namespace App\Services\Fms;

/**
 * L-2: tanda tangan permintaan mesin-ke-mesin skema FMS1-HMAC-SHA256 (spesifikasi: docs/INTEGRATION.md di repo FMS, klien contoh
 * docs/examples/fms-client.php dan fms-client.mjs). MURNI: tanpa jaringan, tanpa config, tanpa log; yang dihitung hanya string.
 *
 * String kanonik (dipisah "\n", tanpa baris tambahan di akhir):
 *   FMS1-HMAC-SHA256, METHOD (huruf besar), PATH (tanpa host dan query), QUERY kanonik, TIMESTAMP (detik Unix), NONCE,
 *   sha256-heksa dari BADAN MENTAH (byte persis yang dikirim)
 * Tanda tangan = hex(HMAC-SHA256(rahasia, string kanonik)).
 *
 * Hasilnya dicocokkan dengan klien contoh FMS lewat vektor emas di tests/Unit/Fms/FmsSignatureTest.php.
 */
final class FmsSignature
{
    public const SCHEME = 'FMS1-HMAC-SHA256';

    /**
     * Query kanonik: pasangan (nama, nilai) dikodekan RFC 3986, diurutkan menurut nama lalu nilai, digabung "&". Tanpa query = "".
     *
     * @param  array<string, string|list<string>>  $query
     */
    public static function canonicalQuery(array $query): string
    {
        $pairs = [];

        foreach ($query as $name => $value) {
            foreach ((array) $value as $one) {
                $pairs[] = [rawurlencode((string) $name), rawurlencode((string) $one)];
            }
        }

        usort($pairs, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return implode('&', array_map(fn (array $pair) => $pair[0].'='.$pair[1], $pairs));
    }

    /** @param  array<string, string|list<string>>  $query */
    public static function canonicalString(string $method, string $path, array $query, string|int $timestamp, string $nonce, string $body): string
    {
        return implode("\n", [
            self::SCHEME,
            strtoupper($method),
            $path,
            self::canonicalQuery($query),
            (string) $timestamp,
            $nonce,
            hash('sha256', $body),
        ]);
    }

    /**
     * @param  array<string, string|list<string>>  $query
     * @param  string  $body  BADAN MENTAH persis yang dikirim (jangan diserialisasi ulang sesudah ditandatangani)
     */
    public static function sign(string $secret, string $method, string $path, array $query, string|int $timestamp, string $nonce, string $body): string
    {
        return hash_hmac('sha256', self::canonicalString($method, $path, $query, $timestamp, $nonce, $body), $secret);
    }

    /** Nonce baru untuk SETIAP permintaan: 32 heksa (aturan FMS: 16-64 karakter [A-Za-z0-9_-]). */
    public static function newNonce(): string
    {
        return bin2hex(random_bytes(16));
    }
}
