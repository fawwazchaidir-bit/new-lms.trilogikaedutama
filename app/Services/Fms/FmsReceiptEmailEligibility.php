<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use App\Support\FmsConfig;

/**
 * L-8 email: SATU tempat untuk pertanyaan "email pembeli transaksi ini diurus jalur kwitansi FMS atau jalur lama?". Tanpa jaringan.
 * Dipakai planner (saat lunas, forNewSale) dan perintah pengirim (sesudah lunas, verdictForRow), supaya aturan tidak bercabang dua.
 *
 * Syarat "punya kode produk" dan "bukan di atas Rp 5.000.000" SENGAJA tidak diduplikasi: keduanya sudah terwakili status baris outbox
 * (PRODUCT_CODE_MISSING dan OVER_LIMIT berstatus perlu_ditinjau), dan outbox adalah satu-satunya sumber kebenaran tentang apakah FMS
 * akan menerbitkan kwitansi untuk transaksi ini. Perintah dan kelas ini hanya MEMBACA outbox dan transaksi; tidak pernah menulis
 * needs_review_at, fms_outbox, atau tabel D3 apa pun.
 */
final class FmsReceiptEmailEligibility
{
    /** Hasil verdictForRow: lanjut mengambil PDF dan mengirim. */
    public const VERDICT_PROCEED = 'LANJUT';

    /** Hasil verdictForRow: outbox belum terkirim (menunggu atau gagal); tidak ada percobaan dan tidak ada email lama. */
    public const VERDICT_WAIT = 'TUNGGU';

    /** Awalan hasil verdictForRow: 'LEWATI:<kode>' (jalur lama dipakai). */
    public const VERDICT_SKIP_PREFIX = 'LEWATI:';

    /**
     * Target FMS yang nomor kwitansinya dipakai email ini, diturunkan dari konfigurasi yang ada (tanpa kunci baru). Nomor kwitansi
     * staging dan produksi BERBEDA, dan mode bayangan mengirim penjualan produksi sungguhan ke FMS staging; email ke pembeli sungguhan
     * dengan nomor staging adalah kesalahan serius. Aturan:
     *
     *   'produksi' ada di FMS_SYNC_SEND_TARGETS                                 -> 'produksi'
     *   kirim HANYA ke staging dan produksi tidak ikut dikumpulkan (FMS_SYNC_TARGETS) -> 'staging' (server staging LMS)
     *   selain itu (mode bayangan, tanpa target kirim, atau tidak jelas)        -> null (email lama)
     */
    public static function receiptTarget(): ?string
    {
        $send = FmsConfig::sendTargets();

        if (in_array('produksi', $send, true)) {
            return 'produksi';
        }

        if ($send === ['staging'] && ! in_array('produksi', FmsConfig::targets(), true)) {
            return 'staging';
        }

        return null;
    }

    /**
     * Alasan global jalur ini belum dapat dipakai (kode tanpa awalan), atau null bila siap. Berurutan dari yang murah ke yang mahal:
     * SAKELAR_MATI, SYNC_MATI, dan MAILER_TIDAK_NYATA hanya membaca config (nol kueri, jaminan "sakelar mati = perilaku persis seperti
     * sebelumnya"), lalu SKEMA_BELUM_ADA (kueri skema), TARGET_TIDAK_JELAS, dan KREDENSIAL_TIDAK_SIAP.
     */
    public static function globalProblem(): ?string
    {
        if (! FmsConfig::receiptEmailEnabled()) {
            return FmsReceiptEmailCodes::WHY_SWITCH_OFF;
        }

        if (! FmsConfig::syncEnabled()) {
            return FmsReceiptEmailCodes::WHY_SYNC_OFF;
        }

        if (! self::mailerIsReal()) {
            return FmsReceiptEmailCodes::WHY_MAILER_NOT_REAL;
        }

        if (! FmsReceiptEmailSchema::ready()) {
            return FmsReceiptEmailCodes::WHY_SCHEMA_MISSING;
        }

        $target = self::receiptTarget();

        if ($target === null) {
            return FmsReceiptEmailCodes::WHY_TARGET_UNCLEAR;
        }

        if (FmsClient::problem($target) !== null) {
            return FmsReceiptEmailCodes::WHY_CREDENTIALS_NOT_READY;
        }

        return null;
    }

    /**
     * Apakah mailer bawaan benar-benar mengirim email? Bawaan repo (config/mail.php dan .env.example) adalah 'log': ia tidak mengirim apa pun
     * dan MENULIS seluruh pesan MIME, termasuk lampiran PDF base64 dan alamat pembeli, ke storage/logs/laravel.log. Server staging yang
     * disalin dari .env.example akan menandai baris `terkirim` tanpa ada email yang keluar dan membocorkan PDF ke log (tinjauan TSU-04),
     * jadi 'log', 'array', dan gabungan (failover atau roundrobin) yang memuat salah satunya dianggap TIDAK NYATA: pembeli mendapat email
     * lama dan baris yang berjalan dikuras ke jalur lama (kode MAILER_TIDAK_NYATA). Hanya membaca config. Lingkungan 'testing' dikecualikan:
     * phpunit.xml memakai MAIL_MAILER=array dan tes memasang transport ujinya sendiri, jadi tanpa pengecualian ini tidak ada tes jalur kwitansi yang dapat berjalan.
     */
    public static function mailerIsReal(): bool
    {
        if (app()->environment('testing')) {
            return true;
        }

        return self::mailerNamedIsReal((string) config('mail.default'), 0);
    }

    private static function mailerNamedIsReal(string $name, int $depth): bool
    {
        $config = config('mail.mailers.'.$name);

        // Mailer tidak terdefinisi atau gabungan yang berputar: Laravel akan melempar saat kirim; jangan andalkan.
        if (! is_array($config) || $depth > 3) {
            return false;
        }

        $transport = (string) ($config['transport'] ?? '');

        if (in_array($transport, ['log', 'array'], true)) {
            return false;
        }

        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $members = array_values(array_filter((array) ($config['mailers'] ?? []), 'is_string'));

            if ($members === []) {
                return false;
            }

            foreach ($members as $member) {
                if (! self::mailerNamedIsReal($member, $depth + 1)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Keputusan SAAT transaksi lunas (dipanggil planner). Urutan: masalah global, lunas dan nominal, tanda D3, pelunasan manual,
     * email pembeli, lalu baris outbox 'sale' target kwitansi (harus menunggu atau terkirim dan tanpa alasan tinjauan).
     */
    public static function forNewSale(Transaction $transaction): EligibilityDecision
    {
        $problem = self::globalProblem();

        if ($problem !== null) {
            return EligibilityDecision::not($problem);
        }

        if (! $transaction->isPaid()) {
            return EligibilityDecision::not(FmsReceiptEmailCodes::TRANSACTION_NOT_PAID);
        }

        // Ekspresi yang sama dengan FmsOutboxWriter::inScope: Rp 0 tidak dikirim ke FMS dan tidak ada kwitansinya.
        if ((int) $transaction->amount <= 0) {
            return EligibilityDecision::not(FmsReceiptEmailCodes::WHY_ZERO_AMOUNT);
        }

        if ($transaction->needs_review_at !== null) {
            return EligibilityDecision::not(FmsReceiptEmailCodes::WHY_D3_FLAG);
        }

        if ($transaction->payment_type === 'manual') {
            return EligibilityDecision::not(FmsReceiptEmailCodes::WHY_MANUAL_PAYMENT);
        }

        $email = trim((string) $transaction->user?->email);

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return EligibilityDecision::not(FmsReceiptEmailCodes::EMAIL_INVALID);
        }

        $sale = self::saleRow((int) $transaction->getKey());

        if ($sale === null) {
            return EligibilityDecision::not(FmsReceiptEmailCodes::WHY_NO_OUTBOX);
        }

        $reason = trim((string) $sale->alasan_kode);

        if (in_array($sale->status, [FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_SENT], true) && $reason === '') {
            return EligibilityDecision::eligible();
        }

        return EligibilityDecision::not(FmsReceiptEmailCodes::outboxReason($reason, (string) $sale->status));
    }

    /**
     * Keputusan untuk baris yang sudah ada (dipanggil perintah). $sale = hasil saleRow() (null bila tidak ada):
     *
     *  - 'LANJUT'          : outbox target terkirim dan punya nomor kwitansi;
     *  - 'TUNGGU'          : outbox menunggu atau gagal (gagal = konfigurasi FMS rusak, menunggu "Coba lagi" admin; tidak dilewati);
     *                        juga terkirim tanpa nomor (tidak ada yang dapat dicocokkan) dan status tak dikenal (konservatif);
     *  - 'LEWATI:<kode>'   : baris outbox tidak ada, perlu_ditinjau, atau ditutup (jalur lama dipakai).
     *
     * Baris outbox terkirim tetap final (tidak ada tindakan admin yang membukanya lagi, dan tanda D3 sesudah terkirim hanya menambah
     * catatan), jadi 'LANJUT' tidak pernah berbalik menjadi 'LEWATI'.
     */
    public static function verdictForRow(FmsReceiptEmail $row, ?FmsOutbox $sale): string
    {
        if ($sale === null || (int) $sale->transaction_id !== (int) $row->transaction_id) {
            return self::VERDICT_SKIP_PREFIX.FmsReceiptEmailCodes::WHY_NO_OUTBOX;
        }

        return match ($sale->status) {
            FmsOutbox::STATUS_SENT => trim((string) $sale->receipt_number) !== '' ? self::VERDICT_PROCEED : self::VERDICT_WAIT,
            FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_FAILED => self::VERDICT_WAIT,
            FmsOutbox::STATUS_NEEDS_REVIEW => self::VERDICT_SKIP_PREFIX.FmsReceiptEmailCodes::WHY_OUTBOX_NEEDS_REVIEW,
            FmsOutbox::STATUS_CLOSED => self::VERDICT_SKIP_PREFIX.FmsReceiptEmailCodes::WHY_OUTBOX_CLOSED,
            default => self::VERDICT_WAIT,
        };
    }

    /**
     * Baris outbox 'sale' target kwitansi untuk transaksi ini, atau null (target tidak jelas atau barisnya tidak ada). Membaca kolom
     * eksplisit: TIDAK PERNAH memuat payload_json (berisi nama dan email pembeli).
     */
    public static function saleRow(int $transactionId): ?FmsOutbox
    {
        $target = self::receiptTarget();

        if ($target === null) {
            return null;
        }

        return FmsOutbox::sales()
            ->where('transaction_id', $transactionId)
            ->where('target', $target)
            ->where('dedupe_key', FmsOutbox::DEDUPE_SALE)
            ->first(['id', 'transaction_id', 'target', 'status', 'alasan_kode', 'receipt_number', 'gross_amount', 'sent_at']);
    }
}
