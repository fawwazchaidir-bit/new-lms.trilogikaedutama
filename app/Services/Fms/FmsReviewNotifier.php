<?php

namespace App\Services\Fms;

use App\Mail\FmsReviewSummaryMail;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Support\FmsConfig;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * L-7 (butir e): email ringkasan ke alamat finance bila ada baris outbox perlu_ditinjau yang BARU. Saluran belum dikonfirmasi
 * (pertanyaan 0-B belum terjawab), jadi bawaannya paling konservatif: alamat dari FMS_REVIEW_NOTIFY_EMAIL, KOSONG = MATI (tidak ada
 * email, tidak ada penanda yang ditulis).
 *
 * Dijalankan HANYA oleh perintah terjadwal fms:notify-review (cron tersendiri tiap jam), tidak pernah dari observer atau dari
 * dalam transaksi database pelunasan: pelunasan tidak boleh menunggu SMTP dan tidak boleh gagal karena email. Tidak memakai Http,
 * jadi tidak ada permintaan ke FMS; baris perlu_ditinjau tidak bergantung pada FMS_SYNC_ENABLED (yang dilaporkan adalah keadaan antrean
 * internal, yang terisi walau pengiriman mati). Kredensial FMS dibaca HANYA untuk menghitung sidik konfigurasi (HMAC, L-7c) saat saklar
 * menyala, tidak pernah dicetak atau disimpan.
 *
 * "Baru" = status perlu_ditinjau dan finance_notified_at kosong (termasuk entri tinjauan internal kind=review). Penanda dikosongkan
 * oleh hold() (baris ditahan lagi) dan oleh tindakan admin Lepas, Coba lagi, dan Kirim ulang (baris keluar dari perlu_ditinjau),
 * sehingga baris yang ditahan lagi diberi tahu lagi.
 *
 * Aman dijalankan tumpang tindih: baris diklaim dengan UPDATE bersyarat (status dan penanda kosong) memakai satu cap waktu per
 * eksekusi, jadi satu baris masuk paling banyak ke satu email. Bila pengiriman email gagal, klaim dilepas (berdasarkan cap yang
 * sama) dan baris dicoba lagi pada eksekusi berikutnya; kegagalan itu tidak pernah naik ke pemanggil (hanya kelas galat yang
 * dicatat, tanpa pesan galat yang dapat memuat alamat).
 *
 * Anti-banjir: paling sering satu email per FMS_REVIEW_NOTIFY_INTERVAL menit (bawaan 60), dihitung dari penanda terbaru di tabel.
 * Baris baru yang datang dalam jeda tetap "baru" dan masuk email berikutnya. Jeda dikurangi toleransi GRACE_SECONDS supaya cron
 * tiap jam yang bergeser beberapa detik tidak melewatkan satu putaran penuh.
 *
 * Isi email hanya hitungan per alasan dan target, tanggal baris tertua, dan tautan ke halaman admin: tidak ada kode transaksi,
 * order_id, nominal, catatan, nama, email, atau NPWP pembeli.
 *
 * L-7c (U-39 sebagian): email juga menyebut TARGET YANG SEDANG DITAHAN (FmsTargetHold: kredensial ditolak atau URL target salah), hanya
 * nama target dan kode sebab (KREDENSIAL_DITOLAK atau URL_TARGET_SALAH). Penahanan karena URL salah tidak menghasilkan satu pun baris
 * perlu_ditinjau, jadi tanpa ini email tidak pernah menyebutnya. Tanpa saluran atau kunci .env baru; tetap mati bila alamat kosong.
 *  - Penahanan dihitung HANYA bila FMS_SYNC_ENABLED menyala dan kolom L-7b ada (saklar mati = nol kueri penahanan; perilaku email lama
 *    untuk baris perlu_ditinjau tidak berubah dan tetap tidak bergantung pada saklar).
 *  - Tanda "sudah diumumkan" = finance_notified_at pada baris PENANDA itu sendiri (kolom L-7 yang sudah ada; Coba lagi sudah
 *    mengosongkannya). Pengirim mengosongkannya hanya saat penanda BARU terbentuk (sidik atau sebab berbeda), bukan pada ulangan probe,
 *    jadi satu kejadian penahanan diumumkan sekali: tanpa pengingat berulang tiap jam. Klaim memakai cap waktu yang sama dengan baris
 *    perlu_ditinjau (satu eksekusi, satu cap, satu email); email gagal melepas keduanya lewat release().
 *  - Penahanan dan baris perlu_ditinjau berbagi jeda anti-banjir yang sama (MAX(finance_notified_at)).
 *
 * L-8 email: email juga menyebut email KWITANSI yang gagal (fms_receipt_emails berstatus gagal, atau KIRIM_TIDAK_PASTI), hanya hitungan per
 * kode galat (daftar tertutup) dan tanggal tertua. Tanpa kanal atau kunci .env baru; tetap mati bila alamat kosong.
 *  - Dihitung HANYA bila FMS_RECEIPT_EMAIL_ENABLED menyala dan tabelnya ada (sakelar mati = nol kueri tambahan; perilaku email lama tidak
 *    berubah), seperti penahanan di atas.
 *  - Tanda "sudah diumumkan" = fms_receipt_emails.finance_notified_at: satu kejadian gagal = satu pengumuman (perintah mengosongkannya saat
 *    baris menjadi gagal baru, dan aksi admin "Kirim ulang email" juga). Klaim memakai cap waktu yang sama dengan baris lain (satu eksekusi,
 *    satu cap, satu email); email gagal melepas semuanya lewat release().
 *  - Jeda anti-banjir dibagi dengan dua bagian lain (maksimum finance_notified_at kedua tabel).
 */
class FmsReviewNotifier
{
    /** Baris maksimal yang diklaim per eksekusi; sisanya masuk email berikutnya (sesudah jeda). */
    public const MAX_PER_RUN = 5000;

    public const CHUNK = 500;

    /** Toleransi (detik) pada jeda anti-banjir untuk cron per jam yang tidak persis tepat waktu. */
    public const GRACE_SECONDS = 90;

    public function run(bool $dryRun = false, int $chunk = self::CHUNK, int $max = self::MAX_PER_RUN): FmsNotifyReport
    {
        $chunk = max(1, $chunk);
        $max = max(1, $max);
        $report = new FmsNotifyReport($dryRun);

        // Kolom finance_notified_at ada pada migrasi L-7: tanpa migrasi tidak ada penanda untuk ditulis.
        if (! FmsOutboxSchema::hasL7()) {
            $report->schemaMissing = true;

            return $report;
        }

        $recipient = FmsConfig::reviewNotifyEmail();

        if ($recipient === null) {
            $report->disabled = true;

            return $report;
        }

        $report->pending = $this->fresh()->count();

        // L-7c: target yang sedang ditahan. Kosong bila saklar mati atau migrasi L-7b belum jalan (nol kueri penahanan).
        $fingerprints = [];
        $holds = $this->activeHolds($fingerprints);

        foreach ($holds as $target => $hold) {
            $report->holds[$target] = FmsTargetHold::codeFor($hold->cause);
        }

        $report->heldNew = $holds === [] ? 0 : $this->freshMarkers($fingerprints)->count();

        // L-8 email: email kwitansi yang gagal. Nol kueri bila sakelar mati atau tabel belum ada.
        $receipt = $this->receiptActive();
        $report->receiptPending = $receipt ? $this->freshReceipts()->count() : 0;

        if ($report->pending === 0 && $report->heldNew === 0 && $report->receiptPending === 0) {
            return $report;
        }

        $until = $this->deferredUntil($receipt);

        if ($until !== null) {
            $report->deferred = true;
            $report->deferredUntil = $until;

            return $report;
        }

        if ($dryRun) {
            $this->summarize($this->fresh(), $report);
            $receipt && $this->summarizeReceipts($this->freshReceipts(), $report);

            return $report;
        }

        // Cap waktu SATU eksekusi: pengenal klaim ini (dilepas lagi berdasarkan cap yang sama bila email gagal).
        $stamp = now()->format('Y-m-d H:i:s');
        $report->notified = $this->claim($stamp, $chunk, $max);
        $report->heldNotified = $holds === [] ? 0 : $this->claimMarkers($stamp, $fingerprints);
        $report->receiptNotified = $receipt ? $this->claimReceipts($stamp, $max) : 0;
        $report->limitReached = $report->notified >= $max && $this->fresh()->exists();

        if ($report->notified === 0 && $report->heldNotified === 0 && $report->receiptNotified === 0) {
            // Proses lain sudah mengambil semuanya (atau baris berpindah status sejak dihitung): tidak ada yang dikirim.
            return $report;
        }

        $this->summarize($this->claimed($stamp), $report);
        $report->receiptNotified > 0 && $this->summarizeReceipts($this->claimedReceipts($stamp), $report);

        try {
            Mail::to($recipient)->send(new FmsReviewSummaryMail(
                byReason: $report->byReason,
                byTarget: $report->byTarget,
                internalReviews: $report->internalReviews,
                total: array_sum($report->byReason) + $report->internalReviews,
                oldest: $report->oldest,
                url: route('admin.fms-outbox.index'),
                holds: $report->holds,
                receiptFailed: $report->receiptFailed,
                receiptOldest: $report->receiptOldest,
            ));
            $report->mailSent = true;
        } catch (\Throwable $e) {
            // Hanya kelas galat: pesan galat transport dapat memuat alamat penerima atau host SMTP.
            $report->mailFailed = true;
            Log::warning('fms.notify_failed', ['exception' => $e::class]);
            $this->release($stamp, $report, $receipt);
        }

        return $report;
    }

    /**
     * L-7c: target yang sedang ditahan di antara target kirim yang siap (kredensial lengkap dan sah). Kosong, TANPA kueri penahanan, bila
     * saklar FMS_SYNC_ENABLED mati atau kolom sidik L-7b belum ada. Mengisi $fingerprints (target => sidik konfigurasi sekarang).
     *
     * @param  array<string, string|null>  $fingerprints
     * @return array<string, FmsTargetHoldInfo>
     */
    private function activeHolds(array &$fingerprints): array
    {
        if (! FmsConfig::syncEnabled() || ! FmsOutboxSchema::hasL7b()) {
            return [];
        }

        // Hanya target kirim yang kredensialnya lengkap (sidik non-null); nilai kredensial tidak pernah dibaca di sini, hanya sidik HMAC-nya.
        $targets = [];

        foreach (FmsConfig::sendTargets() as $target) {
            $fingerprint = FmsConfig::credentialFingerprint($target);

            if ($fingerprint !== null && $fingerprint !== '') {
                $targets[] = $target;
                $fingerprints[$target] = $fingerprint;
            }
        }

        return $targets === [] ? [] : FmsTargetHold::activeFor($targets, $fingerprints);
    }

    /**
     * L-7c: baris penanda penahanan AKTIF (gagal, sidik sama dengan konfigurasi target sekarang) yang belum diumumkan. Hanya target yang
     * ditahan (kunci $fingerprints sudah dibatasi pemanggil ke target yang punya penanda).
     *
     * @param  array<string, string|null>  $fingerprints
     */
    private function freshMarkers(array $fingerprints): Builder
    {
        $wanted = array_filter($fingerprints, fn ($fingerprint) => $fingerprint !== null && $fingerprint !== '');

        $query = FmsOutbox::sales()
            ->withStatus(FmsOutbox::STATUS_FAILED)
            ->whereNull('finance_notified_at');

        // Tanpa sidik yang sah tidak ada penanda untuk dicocokkan (jangan sampai kelompok OR kosong mencocokkan semua baris gagal).
        if ($wanted === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $group) use ($wanted) {
            foreach ($wanted as $target => $fingerprint) {
                $group->orWhere(fn (Builder $one) => $one->where('target', $target)->where(FmsOutboxSchema::FINGERPRINT_COLUMN, $fingerprint));
            }
        });
    }

    /**
     * L-7c: klaim penanda yang belum diumumkan dengan cap yang sama dengan baris perlu_ditinjau (UPDATE bersyarat: status gagal, sidik
     * masih cocok, penanda kosong). Query builder polos: updated_at baris tidak ikut berubah.
     *
     * @param  array<string, string|null>  $fingerprints
     */
    private function claimMarkers(string $stamp, array $fingerprints): int
    {
        $claimed = 0;

        foreach ($fingerprints as $target => $fingerprint) {
            if ($fingerprint === null || $fingerprint === '') {
                continue;
            }

            $claimed += DB::table('fms_outbox')
                ->where('kind', FmsOutbox::KIND_SALE)
                ->where('status', FmsOutbox::STATUS_FAILED)
                ->where('target', $target)
                ->where(FmsOutboxSchema::FINGERPRINT_COLUMN, $fingerprint)
                ->whereNull('finance_notified_at')
                ->update(['finance_notified_at' => $stamp]);
        }

        return $claimed;
    }

    /** Baris perlu_ditinjau yang belum diberi tahu (penjualan dan entri tinjauan internal). */
    private function fresh(): Builder
    {
        return FmsOutbox::query()
            ->where('status', FmsOutbox::STATUS_NEEDS_REVIEW)
            ->whereNull('finance_notified_at');
    }

    /** Baris yang diklaim eksekusi dengan cap ini dan masih perlu_ditinjau. */
    private function claimed(string $stamp): Builder
    {
        return FmsOutbox::query()
            ->where('status', FmsOutbox::STATUS_NEEDS_REVIEW)
            ->where('finance_notified_at', $stamp);
    }

    /** Akhir jeda anti-banjir bila email terakhir masih terlalu baru, selain itu null. $receipt = ikut membaca penanda email kwitansi (L-8 email). */
    private function deferredUntil(bool $receipt = false): ?CarbonInterface
    {
        $last = FmsOutbox::query()->max('finance_notified_at');

        if ($receipt) {
            $lastReceipt = DB::table(FmsReceiptEmailSchema::TABLE)->max('finance_notified_at');

            if ($lastReceipt !== null && $lastReceipt !== '' && ($last === null || $last === '' || (string) $lastReceipt > (string) $last)) {
                $last = $lastReceipt;
            }
        }

        if ($last === null || $last === '') {
            return null;
        }

        $until = Carbon::parse((string) $last)
            ->addMinutes(FmsConfig::reviewNotifyIntervalMinutes())
            ->subSeconds(self::GRACE_SECONDS);

        return $until->greaterThan(now()) ? $until : null;
    }

    /**
     * Klaim atomik: tiap bongkahan diberi cap lewat UPDATE bersyarat (status dan penanda masih kosong). Memakai query builder
     * polos supaya updated_at baris TIDAK ikut berubah (penanda ini metadata, bukan perubahan isi baris).
     */
    private function claim(string $stamp, int $chunk, int $max): int
    {
        $claimed = 0;
        // Pagar putaran: tiap putaran tanpa hasil berarti baris berpindah ke proses lain, dan pemilihan berikutnya tidak memuatnya.
        $rounds = (int) ceil($max / $chunk) + 5;

        while ($claimed < $max && $rounds-- > 0) {
            $ids = $this->fresh()->orderBy('id')->limit(min($chunk, $max - $claimed))->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $claimed += DB::table('fms_outbox')
                ->whereIn('id', $ids->all())
                ->where('status', FmsOutbox::STATUS_NEEDS_REVIEW)
                ->whereNull('finance_notified_at')
                ->update(['finance_notified_at' => $stamp]);
        }

        return $claimed;
    }

    /** Lepas klaim eksekusi ini (email gagal): baris kembali "baru" dan dicoba lagi pada eksekusi berikutnya. */
    private function release(string $stamp, FmsNotifyReport $report, bool $receipt = false): void
    {
        try {
            DB::table('fms_outbox')->where('finance_notified_at', $stamp)->update(['finance_notified_at' => null]);

            if ($receipt) {
                DB::table(FmsReceiptEmailSchema::TABLE)->where('finance_notified_at', $stamp)->update(['finance_notified_at' => null]);
            }
        } catch (\Throwable $e) {
            // Galat ganda (email lalu database): tidak ada yang bisa dilakukan di sini selain melaporkannya dengan jelas.
            $report->releaseFailed = true;
            Log::error('fms.notify_release_failed', ['exception' => $e::class]);
        }
    }

    /** L-8 email: apakah bagian email kwitansi dihitung (sakelar menyala dan tabelnya ada). Sakelar mati = nol kueri. */
    private function receiptActive(): bool
    {
        return FmsConfig::receiptEmailEnabled() && FmsReceiptEmailSchema::ready();
    }

    /** L-8 email: baris email kwitansi yang gagal (atau tidak pasti terkirim) dan belum diumumkan. */
    private function freshReceipts(): Builder
    {
        return FmsReceiptEmail::query()
            ->whereNull('finance_notified_at')
            ->where(fn (Builder $w) => $w->where('status', FmsReceiptEmail::STATUS_FAILED)->orWhere('last_error', FmsReceiptEmailCodes::MAIL_UNCERTAIN));
    }

    /** L-8 email: baris yang diklaim eksekusi dengan cap ini. */
    private function claimedReceipts(string $stamp): Builder
    {
        return FmsReceiptEmail::query()
            ->where('finance_notified_at', $stamp)
            ->where(fn (Builder $w) => $w->where('status', FmsReceiptEmail::STATUS_FAILED)->orWhere('last_error', FmsReceiptEmailCodes::MAIL_UNCERTAIN));
    }

    /**
     * L-8 email: klaim atomik (UPDATE bersyarat: masih gagal atau tidak pasti, penanda kosong) dengan cap yang sama dengan baris lain.
     * Query builder polos: updated_at baris tidak ikut berubah (penanda ini metadata).
     */
    private function claimReceipts(string $stamp, int $max): int
    {
        $ids = $this->freshReceipts()->orderBy('id')->limit($max)->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        return DB::table(FmsReceiptEmailSchema::TABLE)
            ->whereIn('id', $ids->all())
            ->whereNull('finance_notified_at')
            ->where(fn ($w) => $w->where('status', FmsReceiptEmail::STATUS_FAILED)->orWhere('last_error', FmsReceiptEmailCodes::MAIL_UNCERTAIN))
            ->update(['finance_notified_at' => $stamp]);
    }

    /** L-8 email: hitungan per kode galat (hanya kode dari daftar tertutup) dan baris tertua. Tanpa data pembeli. */
    private function summarizeReceipts(Builder $rows, FmsNotifyReport $report): void
    {
        $groups = $rows
            ->select(['last_error'])
            ->selectRaw('COUNT(*) AS total, MIN(created_at) AS oldest')
            ->groupBy('last_error')
            ->get();

        $oldest = null;

        foreach ($groups as $group) {
            $code = (string) ($group->last_error ?? '');
            $code = FmsReceiptEmailCodes::isValid($code) ? $code : 'TIDAK_DIKENAL';
            $report->receiptFailed[$code] = ($report->receiptFailed[$code] ?? 0) + (int) $group->getAttribute('total');

            $created = $group->getAttribute('oldest');

            if ($created !== null && ($oldest === null || (string) $created < $oldest)) {
                $oldest = (string) $created;
            }
        }

        ksort($report->receiptFailed);
        $report->receiptOldest = $oldest === null ? null : Carbon::parse($oldest);
    }

    /** Hitungan per alasan (penjualan) dan per target, jumlah entri tinjauan internal, dan baris tertua. Tanpa data pembeli. */
    private function summarize(Builder $rows, FmsNotifyReport $report): void
    {
        $groups = $rows
            ->select(['kind', 'target', 'alasan_kode'])
            ->selectRaw('COUNT(*) AS total, MIN(created_at) AS oldest')
            ->groupBy('kind', 'target', 'alasan_kode')
            ->get();

        $oldest = null;

        foreach ($groups as $group) {
            $count = (int) $group->getAttribute('total');

            if ($group->kind === FmsOutbox::KIND_REVIEW) {
                $report->internalReviews += $count;
            } else {
                $reason = (string) ($group->alasan_kode ?: 'TANPA_ALASAN');
                $report->byReason[$reason] = ($report->byReason[$reason] ?? 0) + $count;
                $report->byTarget[(string) $group->target] = ($report->byTarget[(string) $group->target] ?? 0) + $count;
            }

            $created = $group->getAttribute('oldest');

            if ($created !== null && ($oldest === null || (string) $created < $oldest)) {
                $oldest = (string) $created;
            }
        }

        ksort($report->byReason);
        ksort($report->byTarget);
        $report->oldest = $oldest === null ? null : Carbon::parse($oldest);
    }
}
