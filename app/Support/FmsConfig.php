<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Pembaca pengaturan integrasi FMS (config/fms.php) dengan nilai yang sudah dirapikan dan aman dipakai, supaya observer,
 * pengirim, dan halaman admin tidak mengulang aturan yang sama. Hanya MEMBACA config(); tidak pernah mencatat rahasia.
 */
final class FmsConfig
{
    /** Bawaan kontrak: transaksi lunas 1 Jan 2027 00.00 WIB atau sesudahnya. */
    public const DEFAULT_START_AT = '2027-01-01T00:00:00+07:00';

    public const DEFAULT_ORDER_LIMIT = 5000000;

    /** Saklar induk pengiriman (bawaan mati). */
    public static function syncEnabled(): bool
    {
        return config('fms.sync_enabled') === true;
    }

    /** @return list<string> target yang barisnya dibuat */
    public static function targets(): array
    {
        return self::names(config('fms.targets'));
    }

    /** @return list<string> target yang dikirimi bila saklar induk menyala (sudah dibatasi ke target yang barisnya dibuat) */
    public static function sendTargets(): array
    {
        return array_values(array_intersect(self::names(config('fms.send_targets')), self::targets()));
    }

    /** Batas awal (inklusif): transaksi yang lunasnya sebelum ini tidak masuk outbox. Nilai rusak jatuh ke bawaan kontrak. */
    public static function startAt(): CarbonInterface
    {
        try {
            $raw = trim((string) config('fms.start_at'));

            return Carbon::parse($raw === '' ? self::DEFAULT_START_AT : $raw)->setTimezone('Asia/Jakarta');
        } catch (\Throwable) {
            return Carbon::parse(self::DEFAULT_START_AT)->setTimezone('Asia/Jakarta');
        }
    }

    public static function orderLimit(): int
    {
        $limit = (int) config('fms.order_limit');

        return $limit > 0 ? $limit : self::DEFAULT_ORDER_LIMIT;
    }

    public static function httpTimeout(): int
    {
        $seconds = (int) config('fms.http_timeout');

        return $seconds > 0 ? $seconds : 12;
    }

    public static function batchSize(): int
    {
        $size = (int) config('fms.batch_size');

        return $size > 0 ? $size : 25;
    }

    /**
     * Kredensial LENGKAP sebuah target, atau null bila ada yang kosong atau URL-nya bukan http(s). Hasilnya memuat rahasia:
     * JANGAN dicatat ke log, pesan galat, atau tampilan; pemanggil hanya memakainya untuk menandatangani permintaan.
     *
     * @return array{url: string, key_id: string, secret: string}|null
     */
    public static function connection(string $target): ?array
    {
        $raw = config('fms.connections.'.$target);

        if (! is_array($raw)) {
            return null;
        }

        $url = rtrim(trim((string) ($raw['url'] ?? '')), '/');
        $keyId = trim((string) ($raw['key_id'] ?? ''));
        $secret = trim((string) ($raw['secret'] ?? ''));

        if ($url === '' || $keyId === '' || $secret === '' || ! preg_match('#^https?://[^\s/]+#i', $url)) {
            return null;
        }

        return ['url' => $url, 'key_id' => $keyId, 'secret' => $secret];
    }

    public static function isConfigured(string $target): bool
    {
        return self::connection($target) !== null;
    }

    /**
     * Target yang barisnya dibuat tetapi tidak punya kredensial lengkap (tidak akan dikirimi). Untuk laporan di halaman
     * admin dan perintah; hanya nama target, tidak pernah nilainya.
     *
     * @return list<string>
     */
    public static function targetsWithoutCredentials(): array
    {
        return array_values(array_filter(self::targets(), fn (string $target) => ! self::isConfigured($target)));
    }

    /** @return list<string> */
    private static function names(mixed $value): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($name) => is_string($name) ? $name : '',
            is_array($value) ? $value : [],
        ))));
    }
}
