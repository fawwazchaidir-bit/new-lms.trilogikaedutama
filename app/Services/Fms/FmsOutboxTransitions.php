<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use Carbon\CarbonInterface;

/**
 * L-7: SATU-SATUNYA tabel transisi tindakan admin pada baris outbox (sumber kebenaran untuk layanan tindakan dan tampilan).
 * Fungsi murni: hanya membaca atribut baris yang diberikan, tanpa database dan tanpa jaringan.
 *
 * Tindakan (kontrak final bagian 3, "Siklus perlu_ditinjau"):
 *
 *  | tindakan     | jenis        | dari                    | ke       | catatan                                                |
 *  |--------------|--------------|-------------------------|----------|--------------------------------------------------------|
 *  | lepas        | sale         | perlu_ditinjau          | menunggu | alasan BUKAN jawaban FMS (itu jalurnya kirim_ulang)    |
 *  | tutup        | sale         | perlu_ditinjau, gagal   | ditutup  | gagal: keputusan pemilik 22 Des 2026 (L-7b, U-4)       |
 *  | tutup        | review       | perlu_ditinjau          | ditutup  | entri tinjauan internal (review) hanya bisa ditutup    |
 *  | coba_lagi    | sale         | gagal                   | menunggu | sesudah konfigurasi diperbaiki                         |
 *  | kirim_ulang  | sale         | perlu_ditinjau          | menunggu | alasan jawaban FMS (422); kunci baru lms-tx:<id>:r<n>  |
 *
 * L-7b: Tutup dari 'gagal' menyelesaikan penjualan yang tidak pernah dapat dikirim (mis. FMS menjawab 413 atau URL target dibuang) tanpa
 * kwitansi; baris itu final dan ikut retensi K-U2 dengan umur dari ditutup_at. Menutup baris penanda penahanan target (FmsTargetHold)
 * juga melepas penahanan. Entri review tidak pernah berstatus 'gagal', jadi Tutup dari 'gagal' hanya berlaku untuk penjualan.
 *
 * Tidak ada tindakan untuk menunggu, terkirim, dan ditutup. Syarat umum, diperiksa lebih dulu: baris belum dibersihkan (K-U2) dan
 * tidak sedang dikirim (locked_until di masa depan). Penolakan = [kode, pesan]; pesan bahasa Indonesia tanpa data pembeli.
 */
final class FmsOutboxTransitions
{
    /** Kode penolakan yang berasal dari tabel ini (kode lain dihasilkan layanan tindakan). */
    public const STATUS_NOT_ALLOWED = 'status_tidak_sah';

    public const KIND_NOT_ALLOWED = 'jenis_tidak_sah';

    public const USE_RESEND = 'gunakan_kirim_ulang';

    public const USE_RELEASE = 'gunakan_lepas';

    public const ONLY_CLOSE = 'hanya_tutup';

    public const SENDING = 'sedang_dikirim';

    public const PURGED = 'sudah_dibersihkan';

    /**
     * Tindakan yang berlaku untuk baris ini sekarang (untuk tombol di halaman; penegakan sebenarnya di layanan tindakan).
     *
     * @return list<string>
     */
    public static function actionsFor(FmsOutbox $row, ?CarbonInterface $now = null): array
    {
        return array_values(array_filter(
            FmsTindakanAdmin::AKSI,
            fn (string $action) => self::refusal($action, $row, $now) === null,
        ));
    }

    /**
     * Mengapa tindakan ini tidak sah untuk baris ini: [kode, pesan], atau null bila sah.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function refusal(string $action, FmsOutbox $row, ?CarbonInterface $now = null): ?array
    {
        $label = FmsTindakanAdmin::LABEL[$action] ?? $action;
        $now ??= now();

        // Syarat umum 1: baris sudah dibersihkan retensi K-U2 (final).
        if ($row->isPurged()) {
            return [self::PURGED, 'Baris sudah dibersihkan (K-U2) dan final.'];
        }

        // Syarat umum 2: baris sedang dikirim pengirim. Tindakan sekarang dapat menggandakan pengiriman atau menutup baris yang
        // kwitansinya sudah dibuat FMS.
        $lockedUntil = $row->locked_until;
        if ($lockedUntil !== null && $lockedUntil->greaterThanOrEqualTo($now)) {
            return [self::SENDING, 'Baris sedang dikirim; coba lagi beberapa menit lagi.'];
        }

        if (! in_array($action, FmsTindakanAdmin::AKSI, true)) {
            return [self::STATUS_NOT_ALLOWED, 'Tindakan tidak dikenal.'];
        }

        // Entri tinjauan internal (review) tidak pernah dikirim: hanya bisa ditutup.
        if ($row->isReview() && $action !== FmsTindakanAdmin::AKSI_TUTUP) {
            return [self::KIND_NOT_ALLOWED, 'Entri tinjauan internal tidak pernah dikirim; hanya bisa ditutup.'];
        }

        // Status asal yang sah per tindakan. Tutup juga sah dari 'gagal' (L-7b, keputusan pemilik 22 Des 2026), hanya untuk penjualan.
        $allowed = match ($action) {
            FmsTindakanAdmin::AKSI_COBA_LAGI => [FmsOutbox::STATUS_FAILED],
            FmsTindakanAdmin::AKSI_TUTUP => $row->isReview() ? [FmsOutbox::STATUS_NEEDS_REVIEW] : [FmsOutbox::STATUS_NEEDS_REVIEW, FmsOutbox::STATUS_FAILED],
            default => [FmsOutbox::STATUS_NEEDS_REVIEW],
        };

        if (! in_array($row->status, $allowed, true)) {
            return [self::STATUS_NOT_ALLOWED, sprintf('Tindakan %s tidak berlaku untuk baris berstatus %s.', $label, (string) $row->status)];
        }

        $reason = $row->alasan_kode;

        if ($action === FmsTindakanAdmin::AKSI_LEPAS || $action === FmsTindakanAdmin::AKSI_KIRIM_ULANG) {
            // FMS menjawab 200/201 tanpa nomor kwitansi: tidak ada yang dilepas atau dikirim ulang (kwitansi kemungkinan sudah ada di
            // FMS). Finance mencocokkannya di Admin FMS, lalu baris ditutup.
            if ($reason === FmsOutbox::REASON_FMS_NO_RECEIPT) {
                return [self::ONLY_CLOSE, 'FMS menjawab tanpa nomor kwitansi. Cocokkan di Admin FMS, lalu pakai Tutup tanpa kwitansi.'];
            }

            // Tinjauan F1: kwitansi untuk transaksi ini sudah ada di FMS dengan isi berbeda. Isi lain dengan kunci lain hanya menghasilkan
            // 409 lagi (atau kwitansi ganda), jadi tidak ada Lepas atau Kirim ulang.
            if ($reason === FmsOutbox::REASON_FMS_CONFLICT) {
                return [self::ONLY_CLOSE, 'FMS sudah punya kwitansi untuk transaksi ini dengan isi berbeda (409). Cocokkan di Admin FMS, lalu pakai Tutup tanpa kwitansi.'];
            }

            $rejected = FmsOutbox::isFmsRejectionReason($reason);

            if ($action === FmsTindakanAdmin::AKSI_LEPAS && $rejected) {
                return [self::USE_RESEND, sprintf('Baris ini ditolak FMS (%s). Pakai Kirim ulang manual (kunci baru), bukan Lepas.', (string) $reason)];
            }

            if ($action === FmsTindakanAdmin::AKSI_KIRIM_ULANG && ! $rejected) {
                return [self::USE_RELEASE, 'Baris ini belum pernah ditolak FMS. Pakai Lepas ke antrean.'];
            }
        }

        return null;
    }
}
