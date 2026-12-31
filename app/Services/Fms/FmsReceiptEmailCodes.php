<?php

namespace App\Services\Fms;

/**
 * L-8 email: daftar TERTUTUP kode galat dan kode lewati untuk fms_receipt_emails.last_error, log aplikasi, dan keluaran perintah.
 * Hanya token kapital [A-Z0-9_]{1,64}: tanpa nama, email, isi PDF, URL, host, Key ID, rahasia, atau pesan galat dari SMTP/Guzzle/FMS.
 * Kode dinamis hanya dua (FMS_HTTP_<3 angka> dan DILEWATI_OUTBOX_<alasan outbox>) dan dibangun lewat fungsi di sini, yang menyaring isinya.
 */
final class FmsReceiptEmailCodes
{
    public const MAX_LENGTH = 64;

    // ---------------------------------------------------------------------------------------------------- FMS (GET PDF)

    /** 404: kwitansi belum ada di FMS (bukan galat; menunggu dengan backoff). */
    public const FMS_NOT_FOUND = 'FMS_404_BELUM_ADA';

    /** 401 selain jam melenceng dan nonce terpakai: kredensial salah. */
    public const FMS_AUTH = 'FMS_401_AUTH';

    /** 401 TIMESTAMP_SKEW atau NONCE_REPLAYED: sementara. */
    public const FMS_AUTH_TEMPORARY = 'FMS_401_SEMENTARA';

    /** 403: kunci HMAC tidak punya izin baca (lms-sales:read) atau ditolak. */
    public const FMS_FORBIDDEN = 'FMS_403_IZIN';

    public const FMS_RATE_LIMITED = 'FMS_429';

    public const FMS_SERVER_ERROR = 'FMS_5XX';

    public const FMS_TIMEOUT = 'FMS_TIMEOUT';

    public const FMS_CONNECTION = 'FMS_KONEKSI';

    public const FMS_CLIENT_ERROR = 'FMS_GALAT_KLIEN';

    /** 200 tetapi bukan JSON, tanpa bidang yang dibutuhkan, atau lebih besar dari batas. */
    public const FMS_INVALID_RESPONSE = 'FMS_RESPONS_TIDAK_SAH';

    /** Awalan kode dinamis status HTTP lain: FMS_HTTP_<3 angka>. */
    public const FMS_HTTP_PREFIX = 'FMS_HTTP_';

    // ---------------------------------------------------------------------------------------------------- PDF

    public const NUMBER_MISMATCH = 'NOMOR_TIDAK_COCOK';

    public const PDF_EMPTY = 'PDF_KOSONG';

    public const PDF_BASE64_INVALID = 'PDF_BASE64_RUSAK';

    public const PDF_TOO_LARGE = 'PDF_TERLALU_BESAR';

    public const PDF_NOT_PDF = 'PDF_BUKAN_PDF';

    // ---------------------------------------------------------------------------------------------------- email

    /** SMTP/transport menolak atau tidak terjangkau (kirim melempar galat transport). */
    public const MAIL_TRANSPORT = 'SMTP_GAGAL';

    /** Kirim melempar galat selain transport. */
    public const MAIL_ERROR = 'KIRIM_GALAT';

    /** Proses mati, atau koneksi SMTP putus atau habis waktu SESUDAH isi pesan terkirim, antara penanda kirim dan hasil kirim: email mungkin terkirim, tidak dikirim ulang (paling banyak sekali). */
    public const MAIL_UNCERTAIN = 'KIRIM_TIDAK_PASTI';

    // ---------------------------------------------------------------------------------------------------- data

    public const EMAIL_INVALID = 'EMAIL_TIDAK_SAH';

    public const USER_MISSING = 'PENGGUNA_HILANG';

    public const TRANSACTION_MISSING = 'TRANSAKSI_HILANG';

    public const TRANSACTION_NOT_PAID = 'TRANSAKSI_TIDAK_LUNAS';

    public const COURSE_MISSING = 'KELAS_HILANG';

    // ---------------------------------------------------------------------------------------------------- akhir

    /** Enam percobaan habis (atau pengaman putaran macet): baris menjadi gagal. */
    public const ATTEMPTS_EXHAUSTED = 'PERCOBAAN_HABIS';

    // ---------------------------------------------------------------------------------------------------- dilewati

    /** Awalan kode alasan baris dilewati: last_error = 'DILEWATI_'.<alasan>. */
    public const SKIP_PREFIX = 'DILEWATI_';

    // Alasan kelayakan (FmsReceiptEmailEligibility); yang pertama enam adalah masalah global (globalProblem).
    public const WHY_SWITCH_OFF = 'SAKELAR_MATI';

    public const WHY_SYNC_OFF = 'SYNC_MATI';

    /** Mailer bawaan 'log' atau 'array' (atau failover/roundrobin yang memuatnya): tidak mengirim apa pun, dan 'log' menulis PDF ke laravel.log. */
    public const WHY_MAILER_NOT_REAL = 'MAILER_TIDAK_NYATA';

    public const WHY_SCHEMA_MISSING = 'SKEMA_BELUM_ADA';

    public const WHY_TARGET_UNCLEAR = 'TARGET_TIDAK_JELAS';

    public const WHY_CREDENTIALS_NOT_READY = 'KREDENSIAL_TIDAK_SIAP';

    public const WHY_ZERO_AMOUNT = 'NOMINAL_NOL';

    public const WHY_D3_FLAG = 'TANDA_D3';

    public const WHY_MANUAL_PAYMENT = 'PELUNASAN_MANUAL';

    public const WHY_NO_OUTBOX = 'TANPA_OUTBOX';

    public const WHY_OUTBOX_NEEDS_REVIEW = 'OUTBOX_PERLU_DITINJAU';

    public const WHY_OUTBOX_CLOSED = 'OUTBOX_DITUTUP';

    /** Awalan alasan dinamis dari baris outbox: OUTBOX_<alasan_kode outbox>. */
    public const WHY_OUTBOX_PREFIX = 'OUTBOX_';

    /** Semua kode tetap (kode dinamis dibangun lewat http() dan outboxReason()). */
    public const ALL = [
        self::FMS_NOT_FOUND, self::FMS_AUTH, self::FMS_AUTH_TEMPORARY, self::FMS_FORBIDDEN, self::FMS_RATE_LIMITED, self::FMS_SERVER_ERROR,
        self::FMS_TIMEOUT, self::FMS_CONNECTION, self::FMS_CLIENT_ERROR, self::FMS_INVALID_RESPONSE,
        self::NUMBER_MISMATCH, self::PDF_EMPTY, self::PDF_BASE64_INVALID, self::PDF_TOO_LARGE, self::PDF_NOT_PDF,
        self::MAIL_TRANSPORT, self::MAIL_ERROR, self::MAIL_UNCERTAIN,
        self::EMAIL_INVALID, self::USER_MISSING, self::TRANSACTION_MISSING, self::TRANSACTION_NOT_PAID, self::COURSE_MISSING,
        self::ATTEMPTS_EXHAUSTED,
        self::SKIP_PREFIX.self::WHY_SWITCH_OFF, self::SKIP_PREFIX.self::WHY_SYNC_OFF, self::SKIP_PREFIX.self::WHY_MAILER_NOT_REAL, self::SKIP_PREFIX.self::WHY_SCHEMA_MISSING, self::SKIP_PREFIX.self::WHY_TARGET_UNCLEAR,
        self::SKIP_PREFIX.self::WHY_CREDENTIALS_NOT_READY, self::SKIP_PREFIX.self::WHY_ZERO_AMOUNT, self::SKIP_PREFIX.self::WHY_D3_FLAG,
        self::SKIP_PREFIX.self::WHY_MANUAL_PAYMENT, self::SKIP_PREFIX.'EMAIL_TIDAK_SAH', self::SKIP_PREFIX.'TRANSAKSI_TIDAK_LUNAS',
        self::SKIP_PREFIX.self::WHY_NO_OUTBOX, self::SKIP_PREFIX.self::WHY_OUTBOX_NEEDS_REVIEW, self::SKIP_PREFIX.self::WHY_OUTBOX_CLOSED,
    ];

    /** Kode status HTTP lain: FMS_HTTP_<3 angka> (status di luar 100 sampai 599 dijatuhkan ke FMS_GALAT_KLIEN). */
    public static function http(int $status): string
    {
        return $status >= 100 && $status <= 599 ? self::FMS_HTTP_PREFIX.$status : self::FMS_CLIENT_ERROR;
    }

    /**
     * Alasan dinamis dari alasan_kode baris outbox (mis. OVER_LIMIT menjadi OUTBOX_OVER_LIMIT). Disaring ke [A-Z0-9_] kapital dan dipotong
     * supaya kode 'DILEWATI_'.<ini> tidak melewati batas kolom last_error; nilai kosong atau tak terbaca dipakai $fallback (mis. status).
     */
    public static function outboxReason(?string $alasan, string $fallback = 'TIDAK_DIKENAL'): string
    {
        $bersih = self::token((string) $alasan);

        if ($bersih === '') {
            $bersih = self::token($fallback);
        }

        if ($bersih === '') {
            $bersih = 'TIDAK_DIKENAL';
        }

        return mb_substr(self::WHY_OUTBOX_PREFIX.$bersih, 0, self::MAX_LENGTH - strlen(self::SKIP_PREFIX));
    }

    /** Kode last_error untuk baris dilewati dengan alasan ini ('DILEWATI_'.<alasan>), dipastikan sah dan muat kolom. */
    public static function skip(string $alasan): string
    {
        $bersih = self::token($alasan);

        return mb_substr(self::SKIP_PREFIX.($bersih === '' ? 'TIDAK_DIKENAL' : $bersih), 0, self::MAX_LENGTH);
    }

    /** Apakah ini kode yang sah: dalam daftar tetap, atau FMS_HTTP_<3 angka>, atau DILEWATI_OUTBOX_<token>. */
    public static function isValid(?string $kode): bool
    {
        if ($kode === null || preg_match('/^[A-Z0-9_]{1,'.self::MAX_LENGTH.'}$/', $kode) !== 1) {
            return false;
        }

        return in_array($kode, self::ALL, true)
            || preg_match('/^FMS_HTTP_[1-5][0-9]{2}$/', $kode) === 1
            || preg_match('/^DILEWATI_OUTBOX_[A-Z0-9_]+$/', $kode) === 1;
    }

    /** Token kapital [A-Z0-9_]: selain itu menjadi garis bawah, garis bawah beruntun dilipat, ujung dipangkas. */
    private static function token(string $nilai): string
    {
        $kapital = strtoupper((string) preg_replace('/[^A-Za-z0-9_]+/', '_', $nilai));

        return trim((string) preg_replace('/_+/', '_', $kapital), '_');
    }
}
