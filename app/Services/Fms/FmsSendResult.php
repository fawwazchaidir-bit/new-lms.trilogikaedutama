<?php

namespace App\Services\Fms;

/**
 * L-2: hasil SATU percobaan kirim ke FMS, sudah diklasifikasi menurut kontrak (bagian 3). Nilai tidak dapat diubah dan TIDAK
 * memuat isi respons, rahasia, Key ID, maupun data pembeli: hanya status HTTP, kode galat/reason FMS yang sudah disaring,
 * dan teks pendek yang aman.
 *
 *  - SENT     : 201 (kwitansi dibuat) atau 200 (pengiriman ulang yang sama, idempoten) DENGAN nomor kwitansi yang terbaca -> terkirim;
 *  - UNCONFIRMED : 200/201 tanpa nomor kwitansi yang terbaca (bentuk respons menyimpang dari kontrak) -> TIDAK ditandai terkirim
 *                  dan tidak diulang (jawaban idempoten yang sama), melainkan perlu_ditinjau (FMS_NO_RECEIPT);
 *  - REJECTED : 422 (ditolak karena data) dan 409 LMS_TRANSACTION_CONFLICT (kwitansi sudah ada dengan isi berbeda) -> TIDAK di-retry,
 *               perlu_ditinjau dengan alasan dari reason FMS (409 konflik: alasan LMS_TRANSACTION_CONFLICT, hanya Tutup);
 *  - FAILED   : 400/401/403 dan 4xx/3xx lain yang deterministik (konfigurasi atau permintaan salah) -> gagal, berhenti; 401/403
 *               (kredensial salah) dan 404/405/3xx (URL target salah, L-7c) juga MENAHAN target (isAuthProblem, isTargetConfigProblem);
 *  - RETRY    : 409 (selain konflik)/429/5xx/timeout/koneksi gagal (dan 2xx tak terduga), serta 401 TIMESTAMP_SKEW / NONCE_REPLAYED (gangguan
 *               sementara menurut docs/INTEGRATION.md FMS) -> coba lagi dengan jeda bertahap.
 */
final class FmsSendResult
{
    public const SENT = 'sent';

    public const UNCONFIRMED = 'unconfirmed';

    public const REJECTED = 'rejected';

    public const FAILED = 'failed';

    public const RETRY = 'retry';

    public function __construct(
        public readonly string $kind,
        public readonly ?int $httpStatus = null,
        /** Kode galat atau reason dari FMS yang sudah disaring ([A-Za-z0-9_.:-], maks. 100); bukan isi respons. */
        public readonly ?string $reason = null,
        /** Retry-After dalam detik (sudah dibatasi 1 detik sampai 24 jam), bila FMS mengirimnya. */
        public readonly ?int $retryAfter = null,
        public readonly ?string $receiptNumber = null,
        /** Teks pendek yang aman untuk kolom last_error (tanpa data pembeli, rahasia, atau URL). */
        public readonly ?string $error = null,
        /** 200 = permintaan yang sama pernah diterima (idempoten), bukan kwitansi baru. */
        public readonly bool $replay = false,
    ) {}

    public function isSent(): bool
    {
        return $this->kind === self::SENT;
    }

    public function isUnconfirmed(): bool
    {
        return $this->kind === self::UNCONFIRMED;
    }

    public function isRetry(): bool
    {
        return $this->kind === self::RETRY;
    }

    /** Kegagalan tingkat kredensial (401/403): target dihentikan untuk eksekusi ini supaya kunci yang salah tidak menghanguskan banyak baris. */
    public function isAuthProblem(): bool
    {
        return $this->kind === self::FAILED && in_array($this->httpStatus, [401, 403], true);
    }

    /**
     * L-7c (U-38, keputusan pemilik 22 Des 2026): jawaban yang menandakan KONFIGURASI TARGET salah, yaitu URL salah: 404 (tidak
     * ditemukan), 405 (metode tidak diizinkan), dan 3xx (dialihkan; redirect TIDAK diikuti, lihat FmsClient::pending). Diperlakukan sama
     * dengan kredensial salah: satu baris menjadi penanda, target ditahan, baris lain tetap menunggu (FmsTargetHold), supaya URL yang
     * salah tidak menghanguskan seluruh batch per eksekusi. Sengaja predikat TERPISAH: isAuthProblem() dan klasifikasi FmsClient tidak
     * berubah. Hanya untuk jenis FAILED; 2xx, 4xx lain (400, 410, 413, ...), 429, dan 5xx bukan masalah URL (ditangani seperti sebelumnya).
     */
    public function isTargetConfigProblem(): bool
    {
        if ($this->kind !== self::FAILED || $this->httpStatus === null) {
            return false;
        }

        return in_array($this->httpStatus, [404, 405], true) || ($this->httpStatus >= 300 && $this->httpStatus <= 399);
    }

    /** L-7c: pemicu penahanan target = kredensial salah (isAuthProblem) ATAU URL target salah (isTargetConfigProblem). */
    public function isHoldTrigger(): bool
    {
        return $this->isAuthProblem() || $this->isTargetConfigProblem();
    }

    /**
     * Gangguan di sisi FMS, jaringan, atau batas laju (bukan penolakan atas satu baris): dasar pemutus sirkuit per target.
     * 401 yang dapat dicoba lagi (TIMESTAMP_SKEW: jam server melenceng, berlaku untuk semua baris) ikut: tidak ada gunanya
     * mengirim sisa baris pada eksekusi yang sama.
     */
    public function isTransportProblem(): bool
    {
        return $this->kind === self::RETRY && ($this->httpStatus === null || $this->httpStatus >= 500 || in_array($this->httpStatus, [401, 429], true));
    }
}
