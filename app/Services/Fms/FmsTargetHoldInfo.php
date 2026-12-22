<?php

namespace App\Services\Fms;

use Carbon\CarbonInterface;

/**
 * L-7b (L7-1): keadaan penahanan satu target (lihat FmsTargetHold). HANYA nilai yang aman ditampilkan: nama target, id baris penanda,
 * status HTTP dan kode alasan FMS yang sudah disaring, waktu penolakan terakhir, dan jumlah baris yang menunggu. Tidak pernah memuat
 * URL, Key ID, rahasia, sidik jari, isi payload, atau data pembeli.
 *
 * L-7c: sebab penahanan (kredensial ditolak atau URL target salah) ikut dibawa; lihat FmsTargetHold::causeFor().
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
        /** L-7c: sebab penanda TERTUA (FmsTargetHold::CAUSE_*): 'kredensial' (401/403/kosong) atau 'url' (404/405/3xx). */
        public readonly string $cause = FmsTargetHold::CAUSE_CREDENTIAL,
        /**
         * L-7c: himpunan sebab seluruh penanda aktif target. Lebih dari satu hanya bila dua eksekusi yang tumpang tindih mendapat
         * jawaban berbeda (kredensial dan URL); kosong dibaca sebagai hanya $cause.
         *
         * @var list<string>
         */
        public readonly array $causes = [],
    ) {}

    /**
     * Teks pendek untuk halaman dan keluaran perintah. Sebab kredensial: "HTTP 401 AUTH_FAILED" (kode FMS yang sudah disaring, seperti
     * L-7b). Sebab URL: hanya "HTTP 404": kode reason dari URL yang salah tidak ditampilkan (U-51); teks sebab buatan LMS sendiri.
     */
    public function describe(): string
    {
        if ($this->cause === FmsTargetHold::CAUSE_URL) {
            return 'HTTP '.($this->httpStatus ?? '?');
        }

        return trim('HTTP '.($this->httpStatus ?? '?').' '.($this->reason ?? ''));
    }

    /** L-7c: semua sebab aktif (tidak pernah kosong). @return list<string> */
    public function allCauses(): array
    {
        return $this->causes === [] ? [$this->cause] : $this->causes;
    }

    /** L-7c: ada penanda aktif dengan sebab yang berbeda dari sebab tertua (kredensial dan URL sekaligus). */
    public function mixedCauses(): bool
    {
        return count($this->allCauses()) > 1;
    }

    /** L-7c: kalimat tetap bila ada lebih dari satu sebab; kosong bila tidak. Hanya kata tetap, tanpa data. */
    public function mixedNote(): string
    {
        return $this->mixedCauses()
            ? 'Ada penanda lain dengan sebab berbeda (kredensial dan URL target): Coba lagi mengembalikan semuanya; Tutup hanya satu.'
            : '';
    }
}
