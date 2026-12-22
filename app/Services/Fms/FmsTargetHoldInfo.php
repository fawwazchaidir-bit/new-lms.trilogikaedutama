<?php

namespace App\Services\Fms;

use Carbon\CarbonInterface;

/**
 * L-7b (L7-1): keadaan penahanan satu target (lihat FmsTargetHold). HANYA nilai yang aman ditampilkan: nama target, id baris penanda,
 * status HTTP dan kode alasan FMS yang sudah disaring, waktu penolakan terakhir, dan jumlah baris yang menunggu. Tidak pernah memuat
 * URL, Key ID, rahasia, sidik jari, isi payload, atau data pembeli.
 */
final class FmsTargetHoldInfo
{
    public function __construct(
        public readonly string $target,
        /** id baris penanda (baris 'gagal' yang ditolak FMS dengan konfigurasi yang masih berlaku). */
        public readonly int $outboxId,
        public readonly ?int $httpStatus,
        /** Kode galat FMS yang sudah disaring ([A-Za-z0-9_.:-]), mis. AUTH_FAILED; null bila FMS tidak menyebutnya. */
        public readonly ?string $reason,
        /** Waktu percobaan kirim terakhir baris penanda (saat penolakan terjadi). */
        public readonly ?CarbonInterface $since,
        /** Berapa baris 'sale' menunggu pada target ini (tidak dikirim selama penahanan). */
        public readonly int $pending,
        /** Berapa baris penanda AKTIF target ini (biasanya 1; lebih bila dua eksekusi yang tumpang tindih sama-sama ditolak FMS). */
        public readonly int $markers = 1,
    ) {}

    /** Teks pendek "HTTP 401 AUTH_FAILED" untuk halaman dan keluaran perintah. */
    public function describe(): string
    {
        return trim('HTTP '.($this->httpStatus ?? '?').' '.($this->reason ?? ''));
    }
}
