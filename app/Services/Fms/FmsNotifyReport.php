<?php

namespace App\Services\Fms;

use Carbon\CarbonInterface;

/**
 * L-7 (butir e): ringkasan satu eksekusi fms:notify-review. HANYA hitungan, alasan, dan waktu: tidak pernah memuat id baris,
 * order_id, nominal, payload, catatan, atau data pembeli, supaya aman dicetak ke log cron dan dimasukkan ke email.
 */
final class FmsNotifyReport
{
    public function __construct(
        /** Dry-run: hanya menghitung, tidak menandai dan tidak mengirim. */
        public readonly bool $dryRun = false,
    ) {}

    /** Migrasi L-7 belum dijalankan (kolom finance_notified_at belum ada): tidak ada yang dilakukan. */
    public bool $schemaMissing = false;

    /** FMS_REVIEW_NOTIFY_EMAIL kosong atau tidak sah: fitur mati, tidak ada yang ditulis dan tidak ada email. */
    public bool $disabled = false;

    /** Baris perlu_ditinjau yang belum pernah diberi tahu (dry-run: yang AKAN diberi tahu). */
    public int $pending = 0;

    /** Ada baris baru tetapi email terakhir masih dalam jeda anti-banjir: ditunda ke eksekusi berikutnya yang melewati jeda. */
    public bool $deferred = false;

    /** Kapan jeda berakhir (hanya bila $deferred). */
    public ?CarbonInterface $deferredUntil = null;

    /** Baris yang diklaim dan masuk email (nol bila tidak ada pekerjaan, ditunda, atau dry-run). */
    public int $notified = 0;

    /** Email terkirim ke penyedia email (bukan jaminan sampai di kotak masuk). */
    public bool $mailSent = false;

    /** Pengiriman email gagal: klaim dilepas dan baris dicoba lagi pada eksekusi berikutnya. */
    public bool $mailFailed = false;

    /** Email gagal DAN klaim tidak dapat dilepas (galat database): baris tidak akan diberi tahu lagi sampai penandanya dikosongkan. */
    public bool $releaseFailed = false;

    /** Berhenti karena batas baris per eksekusi tercapai; sisanya diberi tahu eksekusi berikutnya (sesudah jeda). */
    public bool $limitReached = false;

    /** @var array<string, int> alasan_kode => jumlah baris penjualan */
    public array $byReason = [];

    /** @var array<string, int> target => jumlah baris penjualan */
    public array $byTarget = [];

    /** Entri tinjauan internal (kind=review: tidak pernah dikirim ke FMS). */
    public int $internalReviews = 0;

    /** Waktu baris tertua dalam ringkasan dibuat. */
    public ?CarbonInterface $oldest = null;

    /**
     * L-7c (U-39 sebagian): SEMUA target yang sedang ditahan (FmsTargetHold) beserta kode sebabnya (KREDENSIAL_DITOLAK atau URL_TARGET_SALAH),
     * target => kode. Hanya nama target dan kode tetap: tanpa status HTTP, jumlah baris, URL, atau data pembeli. Kosong bila saklar
     * FMS_SYNC_ENABLED mati atau migrasi L-7b belum dijalankan (tidak ada kueri penahanan).
     *
     * @var array<string, string>
     */
    public array $holds = [];

    /** L-7c: berapa baris penanda penahanan yang BELUM diumumkan (dry-run: yang AKAN diumumkan). */
    public int $heldNew = 0;

    /** L-7c: baris penanda yang diklaim dan masuk email (nol bila tidak ada pekerjaan, ditunda, atau dry-run). */
    public int $heldNotified = 0;

    /**
     * L-8 email: baris email kwitansi yang gagal (status gagal, atau KIRIM_TIDAK_PASTI) dan BELUM diumumkan (dry-run: yang AKAN diumumkan).
     * Nol bila sakelar FMS_RECEIPT_EMAIL_ENABLED mati atau tabel belum ada (nol kueri).
     */
    public int $receiptPending = 0;

    /** L-8 email: baris email kwitansi yang diklaim dan masuk email (nol bila tidak ada pekerjaan, ditunda, atau dry-run). */
    public int $receiptNotified = 0;

    /**
     * L-8 email: kode galat => jumlah baris email kwitansi yang gagal. Hanya kode dari daftar tertutup (FmsReceiptEmailCodes): tanpa id,
     * nama, email, kode transaksi, atau nominal.
     *
     * @var array<string, int>
     */
    public array $receiptFailed = [];

    /** L-8 email: waktu baris email kwitansi tertua dalam ringkasan dibuat. */
    public ?CarbonInterface $receiptOldest = null;
}
