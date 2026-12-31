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

    /**
     * L-8 email: sakelar email "Pendaftaran terkonfirmasi" + kwitansi FMS (FMS_RECEIPT_EMAIL_ENABLED, bawaan mati). Hanya nilai true
     * yang sungguh boolean yang menyalakan (config/services.php sudah menyaring lewat FILTER_VALIDATE_BOOLEAN), jadi nilai rusak = mati.
     * Dibaca dari config/services.php, bukan config/fms.php: himpunan kunci env('FMS_*') di config/fms.php dikunci FmsL7cDocsTest.
     */
    public static function receiptEmailEnabled(): bool
    {
        return config('services.fms_receipt_email.enabled') === true;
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

    /** Bawaan umur retensi payload (K-U2): 90 hari sesudah status akhir. */
    public const DEFAULT_RETENTION_DAYS = 90;

    /**
     * L-7b (minor #50, U-33): batas bawah umur retensi (hari). Pembersihan tidak dapat dibatalkan dan finance masih membutuhkan data
     * penjualan untuk rekonsiliasi dan tutup buku, jadi umur di bawah ini tidak berlaku dari pengaturan (FMS_RETENTION_DAYS) dan
     * hanya dapat dipakai sekali jalan lewat `fms:outbox-prune --days=N --force`.
     */
    public const RETENTION_FLOOR_DAYS = 60;

    /**
     * L-7b (tinjauan R4): batas ATAS umur retensi (hari), sekitar 10 tahun. Tanpa batas ini nilai yang meluap (mis.
     * FMS_RETENTION_DAYS=9223372036854775807) membuat batas umur melompat ke MASA DEPAN dan membersihkan SEMUA baris terkirim atau
     * ditutup, termasuk yang baru terkirim, dan itu tidak dapat dibatalkan.
     */
    public const RETENTION_CEILING_DAYS = 3650;

    /** Bawaan jeda minimal antar email ringkasan (menit). */
    public const DEFAULT_REVIEW_NOTIFY_INTERVAL = 60;

    /**
     * L-7 (K-U2): umur (hari) sebelum data pribadi pembeli di payload baris terkirim atau ditutup dikosongkan. L-7b: nilai di bawah
     * batas aman (RETENTION_FLOOR_DAYS, 60 hari) atau di atas batas atas (RETENTION_CEILING_DAYS, 3650 hari) TIDAK berlaku dan jatuh
     * ke bawaan 90, sama seperti nilai kosong, nol, negatif, atau bukan angka. Satu-satunya titik baca umur dari pengaturan, jadi
     * pemanggil mana pun tidak dapat memakai umur yang kurang aman. Nilai yang ditolak dilaporkan oleh retentionDaysBelowFloor() dan
     * retentionDaysAboveCeiling().
     */
    public static function retentionDays(): int
    {
        $days = (int) config('fms.retention_days');

        return $days >= self::RETENTION_FLOOR_DAYS && $days <= self::RETENTION_CEILING_DAYS ? $days : self::DEFAULT_RETENTION_DAYS;
    }

    /** L-7b: nilai FMS_RETENTION_DAYS yang diisi tetapi di bawah batas aman (1 sampai 59) dan karena itu diabaikan; null bila tidak ada. */
    public static function retentionDaysBelowFloor(): ?int
    {
        $days = (int) config('fms.retention_days');

        return $days >= 1 && $days < self::RETENTION_FLOOR_DAYS ? $days : null;
    }

    /** L-7b (R4): FMS_RETENTION_DAYS di atas batas atas (3650) dan karena itu diabaikan (dipakai bawaan 90). */
    public static function retentionDaysAboveCeiling(): bool
    {
        return (int) config('fms.retention_days') > self::RETENTION_CEILING_DAYS;
    }

    /** L-7b (R1): batas bawah probe penahanan (menit); nilai positif di bawah ini dinaikkan ke sini supaya FMS tidak dibanjiri. */
    public const HOLD_PROBE_MIN_MINUTES = 5;

    /** L-7b (R1): batas atas probe penahanan (menit): satu hari. */
    public const HOLD_PROBE_MAX_MINUTES = 1440;

    /**
     * L-7b (R1): probe OPSIONAL penahanan target (FMS_HOLD_PROBE_MINUTES). 0 (bawaan, kosong, negatif, atau bukan angka) = MATI: target
     * yang ditahan tidak dikirimi apa pun sampai konfigurasi berubah atau admin menindak baris penanda (tes lama dan kontrak:
     * "berhenti sampai diperbaiki"). Bila diisi, tiap N menit HANYA baris penanda dicoba ulang (satu permintaan); diterima FMS =
     * penahanan lepas sendiri, ditolak lagi = tetap ditahan. Nilai di antara 1 dan 4 dinaikkan ke 5; di atas 1440 dipotong ke 1440.
     */
    public static function holdProbeMinutes(): int
    {
        $minutes = (int) config('fms.hold_probe_minutes');

        return $minutes <= 0 ? 0 : min(self::HOLD_PROBE_MAX_MINUTES, max(self::HOLD_PROBE_MIN_MINUTES, $minutes));
    }

    /** L-7: alamat email ringkasan finance, atau null (kosong atau tidak sah = fitur mati). */
    public static function reviewNotifyEmail(): ?string
    {
        $email = trim((string) config('fms.review_notify_email'));

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    /** L-7: jeda minimal antar email ringkasan, dalam menit (kurang dari 1 jatuh ke bawaan). */
    public static function reviewNotifyIntervalMinutes(): int
    {
        $minutes = (int) config('fms.review_notify_interval');

        return $minutes >= 1 ? $minutes : self::DEFAULT_REVIEW_NOTIFY_INTERVAL;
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

    /**
     * L-7b (L7-1): sidik jari konfigurasi sebuah target: 16 karakter heksa pertama dari HMAC-SHA256 atas nama target, URL, Key ID, dan
     * rahasia (sudah dinormalisasi connection()), berkunci APP_KEY. Dipakai pengirim untuk mengenali "kredensial yang sama yang tadi
     * ditolak FMS" tanpa menyimpan nilainya: sidik tidak pernah memuat atau menampilkan rahasia, Key ID, atau URL, dan tidak dapat
     * dibalik. Berubah bila salah satu dari target, URL, Key ID, atau rahasia berubah (juga bila APP_KEY diganti: penahanan lepas,
     * yang paling buruk menghanguskan satu baris lagi). null bila kredensial target belum lengkap.
     */
    public static function credentialFingerprint(string $target): ?string
    {
        $connection = self::connection($target);

        if ($connection === null) {
            return null;
        }

        $material = implode("\n", [$target, $connection['url'], $connection['key_id'], $connection['secret']]);

        return substr(hash_hmac('sha256', $material, (string) config('app.key')), 0, 16);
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
