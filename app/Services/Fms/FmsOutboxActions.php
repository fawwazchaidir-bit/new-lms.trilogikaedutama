<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsTindakanAdmin;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Models\User;
use App\Support\FmsNoteSanitizer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * L-7: tindakan admin pada baris outbox FMS (kontrak final bagian 3, "Siklus perlu_ditinjau"):
 *
 *  - lepas        : Lepas ke antrean (perlu_ditinjau -> menunggu). Payload beku dikirim apa adanya bila lengkap; dibangun ulang SEKALI
 *                   hanya bila belum lengkap dan baris belum pernah dicoba (mis. kode produk baru diisi). Kunci Idempotency tetap.
 *  - tutup        : Tutup tanpa kwitansi (perlu_ditinjau -> ditutup, final; L-7b: juga gagal -> ditutup untuk penjualan, keputusan pemilik
 *                   22 Des 2026). Uang dikembalikan lewat refund Midtrans oleh finance. Menutup baris penanda penahanan target melepas penahanan.
 *  - coba_lagi    : Coba lagi (gagal -> menunggu) sesudah konfigurasi diperbaiki. Isi dan kunci tidak berubah. Pada baris penanda penahanan
 *                   target (L-7b) ini juga melepas penahanan.
 *  - kirim_ulang  : Kirim ulang manual sesudah penolakan FMS (perlu_ditinjau dengan alasan jawaban FMS -> menunggu). Payload SELALU
 *                   dibangun ulang dan kunci Idempotency baru 'lms-tx:<id>:r<n>' (n = percobaan_manual + 1).
 *
 * TIDAK ADA permintaan jaringan di sini (juga tidak lewat jalur lain): tindakan hanya mengubah status dan jadwal; yang mengirim tetap
 * cron fms:send-outbox, dan hanya bila FMS_SYNC_ENABLED menyala. Dengan begitu "mati = nol permintaan keluar" berlaku untuk semua
 * jalur tindakan, dan permintaan admin tidak menggantung pada FMS.
 *
 * Keamanan (pelajaran PR #49): (1) aktor dibaca ulang dari database dan WAJIB admin (AuthorizationException, tanpa efek); (2) baris
 * dicari ulang dengan id dan dikunci (lockForUpdate) di dalam transaksi DB, sehingga klik ganda atau dua admin serentak membaca
 * status terbaru; (3) transisi dan syarat diperiksa di FmsOutboxTransitions (sumber tunggal) dan penolakan TIDAK punya efek samping
 * (tidak ada perubahan baris, tidak ada riwayat, percobaan_manual tidak naik); (4) catatan wajib 5 sampai 500 karakter dan dibersihkan
 * dari email dan pola NPWP; (5) tiap tindakan yang berhasil menulis SATU baris riwayat (siapa, kapan, dari-ke status, catatan).
 *
 * Hanya baris outbox yang dikunci (bukan transactions/enrollments): urutan kunci observer adalah transaksi lalu outbox, jadi tindakan
 * yang hanya mengunci outbox tidak dapat berebut urutan dengannya.
 */
class FmsOutboxActions
{
    public function __construct(private FmsOutboxWriter $writer, private FmsPayloadRefresher $refresher) {}

    /**
     * @param  string  $action  salah satu FmsTindakanAdmin::AKSI
     * @param  bool  $approvePeriod  persetujuan finance atas periode akses cadangan (tanggal bayar + 365 hari)
     * @param  string|null  $reasonToken  sidik jari alasan yang DILIHAT admin (FmsReasonToken saat halaman dimuat); bila diberikan dan
     *                                    berbeda dari keadaan baris yang dikunci, Lepas dan Kirim ulang ditolak 'alasan_berubah' tanpa
     *                                    efek samping (alasan yang muncul sesudah halaman dimuat tidak ikut disetujui). null = tanpa pemeriksaan
     *
     * @throws AuthorizationException bila aktor bukan admin
     * @throws \InvalidArgumentException bila tindakan tidak dikenal (kesalahan pemrograman, bukan masukan pengguna)
     */
    public function perform(string $action, int $outboxId, User $actor, string $note, bool $approvePeriod = false, ?string $reasonToken = null): ActionResult
    {
        if (! in_array($action, FmsTindakanAdmin::AKSI, true)) {
            throw new \InvalidArgumentException('Tindakan outbox tidak dikenal.');
        }

        // Pengguna dibaca ulang dari database: peran yang dicabut di tengah sesi tidak boleh lolos lewat instans model yang basi.
        $admin = User::find($actor->getKey());

        if ($admin === null || ! $admin->hasRole('admin')) {
            throw new AuthorizationException('Hanya admin yang boleh menindak baris outbox FMS.');
        }

        if (! FmsOutboxSchema::hasL7()) {
            return ActionResult::refused('migrasi_belum_dijalankan', 'Migrasi L-7 belum dijalankan (php artisan migrate).');
        }

        $clean = FmsNoteSanitizer::clean($note);
        $problem = FmsNoteSanitizer::problem($clean);

        if ($problem !== null) {
            return ActionResult::refused($problem, $problem === FmsNoteSanitizer::EMPTY
                ? 'Catatan wajib diisi (minimal '.FmsNoteSanitizer::MIN_LENGTH.' karakter).'
                : 'Catatan maksimal '.FmsNoteSanitizer::MAX_LENGTH.' karakter.');
        }

        try {
            return DB::transaction(fn () => $this->apply($action, $outboxId, $admin, $clean, $approvePeriod, $reasonToken));
        } catch (\Throwable $e) {
            // Galat database membatalkan seluruh transaksi (tidak ada perubahan setengah jalan) dan tetap naik supaya pemanggil
            // menampilkannya sebagai kegagalan menyimpan. Dibungkus tanpa SQL/bindings: pesan QueryException memuat payload beku
            // (nama, email, NPWP pembeli) dan catatan admin, dan pencatat galat bawaan mencetak pesan apa adanya.
            throw FmsOutboxWriteException::isDatabaseFailure($e) ? FmsOutboxWriteException::from($e) : $e;
        }
    }

    private function apply(string $action, int $outboxId, User $admin, string $note, bool $approvePeriod, ?string $reasonToken): ActionResult
    {
        // Baris dicari ulang dan DIKUNCI: status yang dipakai memutuskan adalah status saat ini, bukan yang dilihat admin di layar.
        $row = FmsOutbox::whereKey($outboxId)->lockForUpdate()->first();

        if ($row === null) {
            return ActionResult::refused('tidak_ditemukan', 'Baris outbox tidak ditemukan.');
        }

        $refusal = FmsOutboxTransitions::refusal($action, $row);

        if ($refusal !== null) {
            return ActionResult::refused($refusal[0], $refusal[1]);
        }

        // Tinjauan F-1: Lepas dan Kirim ulang MENYETUJUI alasan keadaan yang berlaku saat ini. Yang disetujui harus yang dilihat admin:
        // alasan (mis. tanda D3) yang muncul sesudah halaman dimuat tidak boleh ikut disetujui diam-diam.
        if ($reasonToken !== null
            && in_array($action, [FmsTindakanAdmin::AKSI_LEPAS, FmsTindakanAdmin::AKSI_KIRIM_ULANG], true)
            && ! hash_equals((new FmsReasonToken($this->writer))->for($row), $reasonToken)) {
            return ActionResult::refused('alasan_berubah', 'Alasan baris berubah sejak halaman dimuat. Tinjau alasan terbaru di halaman ini, lalu ulangi tindakan.');
        }

        return match ($action) {
            FmsTindakanAdmin::AKSI_TUTUP => $this->close($row, $admin, $note),
            FmsTindakanAdmin::AKSI_COBA_LAGI => $this->retry($row, $admin, $note),
            FmsTindakanAdmin::AKSI_LEPAS => $this->release($row, $admin, $note, $approvePeriod),
            default => $this->resend($row, $admin, $note, $approvePeriod),
        };
    }

    // ------------------------------------------------------------------------------------------------------------- tutup

    /**
     * Tutup: perlu_ditinjau atau gagal (L-7b) -> ditutup. Umur retensi K-U2 baris ini dihitung dari ditutup_at. Menutup baris penanda
     * penahanan target melepas penahanan HANYA bila tidak ada penanda aktif lain pada target itu; pesan hasilnya menyebutnya.
     */
    private function close(FmsOutbox $row, User $admin, string $note): ActionResult
    {
        $before = $this->snapshot($row);
        $wasMarker = FmsOutboxSchema::hasL7b() && FmsTargetHold::markerState($row) === 'aktif';

        $row->forceFill([
            'status' => FmsOutbox::STATUS_CLOSED,
            'ditutup_at' => now(),
            'next_attempt_at' => null,
            // Catatan permanen tidak boleh mengklaim penahanan yang tidak berlaku lagi (tinjauan R5).
            'alasan_catatan' => FmsTargetHold::stripNote($row->alasan_catatan),
        ])->save();

        $history = $this->record(FmsTindakanAdmin::AKSI_TUTUP, $row, $admin, $note, $before);

        return ActionResult::success('Baris ditutup tanpa kwitansi.'.($wasMarker ? $this->holdRemark($row, closed: true) : ''), $history->getKey());
    }

    // ------------------------------------------------------------------------------------------------------------ coba lagi

    private function retry(FmsOutbox $row, User $admin, string $note): ActionResult
    {
        $before = $this->snapshot($row);

        // L-7b (tinjauan R3): bila baris ini penanda penahanan target AKTIF, penanda aktif lain pada target dan sidik yang sama (muncul
        // bila dua eksekusi yang tumpang tindih sama-sama ditolak FMS) dikembalikan bersamanya: satu klik melepas penahanan. Dikunci
        // sebelum diubah, di dalam transaksi tindakan yang sama.
        $siblings = $this->activeSiblings($row);

        // Isi payload dan kunci Idempotency tidak berubah; last_* dibiarkan sampai percobaan berikut menimpanya.
        $row->forceFill([
            'status' => FmsOutbox::STATUS_PENDING,
            'next_attempt_at' => now(),
            'finance_notified_at' => null,
            // Catatan permanen tidak boleh mengklaim penahanan yang tidak berlaku lagi (tinjauan R5).
            'alasan_catatan' => FmsTargetHold::stripNote($row->alasan_catatan),
        ])->save();

        $history = $this->record(FmsTindakanAdmin::AKSI_COBA_LAGI, $row, $admin, $note, $before);

        foreach ($siblings as $sibling) {
            $siblingBefore = $this->snapshot($sibling);

            $sibling->forceFill([
                'status' => FmsOutbox::STATUS_PENDING,
                'next_attempt_at' => now(),
                'finance_notified_at' => null,
                'alasan_catatan' => FmsTargetHold::stripNote($sibling->alasan_catatan),
            ])->save();

            // Satu catatan admin, satu jejak riwayat per baris yang berubah.
            $this->record(FmsTindakanAdmin::AKSI_COBA_LAGI, $sibling, $admin, $note, $siblingBefore);
        }

        $message = 'Baris dikembalikan ke antrean; cron pengiriman akan mencobanya lagi.';

        if ($siblings !== []) {
            $message .= ' '.count($siblings).' baris penanda lain target '.$row->target.' ikut dikembalikan.';
        }

        return ActionResult::success($message.$this->holdRemark($row), $history->getKey());
    }

    /**
     * L-7b: baris penanda aktif LAIN pada target dan sidik yang sama dengan baris ini, terkunci. Kosong bila baris ini bukan penanda
     * aktif (bukan 'gagal' bersidik, atau sidiknya sudah basi) atau migrasi L-7b belum dijalankan.
     *
     * @return list<FmsOutbox>
     */
    private function activeSiblings(FmsOutbox $row): array
    {
        if (! FmsOutboxSchema::hasL7b() || FmsTargetHold::markerState($row) !== 'aktif') {
            return [];
        }

        $ids = array_values(array_diff(FmsTargetHold::activeMarkerIds((string) $row->target, (string) $row->getAttribute(FmsOutboxSchema::FINGERPRINT_COLUMN), lock: true), [(int) $row->getKey()]));

        return $ids === [] ? [] : FmsOutbox::whereIn('id', $ids)->orderBy('id')->get()->all();
    }

    /**
     * L-7b (tinjauan R-02 dan R3): keterangan tambahan pada pesan hasil bila target baris ini MASIH ditahan sesudah tindakan. Baris yang
     * dikembalikan ke antrean tidak dikirim sampai penahanan lepas ($closed = false); Tutup satu penanda tidak melepas bila ada penanda
     * lain ($closed = true). Hanya nama target, sebab (kata tetap), dan id baris penanda: tanpa URL, Key ID, rahasia, sidik, atau data pembeli.
     */
    private function holdRemark(FmsOutbox $row, bool $closed = false): string
    {
        if (! FmsOutboxSchema::hasL7b() || ! $row->isSale()) {
            return '';
        }

        $hold = FmsTargetHold::activeFor([(string) $row->target])[(string) $row->target] ?? null;

        if ($hold === null) {
            return '';
        }

        if ($closed) {
            return sprintf(' Target %s masih ditahan oleh baris penanda #%d; Coba lagi atau Tutup baris itu juga untuk melepas penahanan.', $row->target, $hold->outboxId);
        }

        // L-7c: sebab penahanan (teks tetap buatan LMS); kalimat sebab kredensial tidak berubah satu byte dari L-7b.
        $why = $hold->cause === FmsTargetHold::CAUSE_URL ? 'URL target tidak ditemukan atau ditolak FMS' : 'FMS menolak kredensial';

        return sprintf(
            ' Target %s masih ditahan (%s; baris penanda #%d): baris ini tidak dikirim sampai penahanan lepas. Lepaskan dengan Coba lagi atau Tutup pada baris penanda, atau perbaiki URL, Key ID, atau rahasia di .env.',
            $row->target, $why, $hold->outboxId
        );
    }

    // -------------------------------------------------------------------------------------------------------------- lepas

    private function release(FmsOutbox $row, User $admin, string $note, bool $approvePeriod): ActionResult
    {
        $transaction = Transaction::find($row->transaction_id);

        if ($this->isSecondPayment($row)) {
            return $this->secondPaymentRefusal();
        }

        $problems = PayloadCompleteness::problems($row);
        $fresh = null;

        if ($problems === []) {
            // Payload lengkap dikirim apa adanya. Transaksi yang sudah tidak ada tidak menghalangi (penjualan memang terjadi), tetapi
            // transaksi yang ada namun tidak lagi lunas tidak boleh dikirim.
            if ($transaction !== null && ! $transaction->isPaid()) {
                return ActionResult::refused('transaksi_tidak_lunas', 'Transaksi tidak lagi berstatus lunas.');
            }
        } else {
            // Payload belum lengkap: boleh dibangun ulang hanya bila FMS belum pernah melihat kuncinya (attempts = 0). Isi yang berbeda
            // dengan kunci yang sama ditolak FMS (IDEMPOTENCY_KEY_REUSED); untuk baris yang pernah ditolak, jalurnya Kirim ulang manual.
            if ((int) $row->attempts > 0) {
                return ActionResult::refused('payload_tidak_lengkap_sudah_dicoba', 'Payload tidak lengkap tetapi baris pernah dicoba; tidak dibangun ulang. Gunakan Tutup tanpa kwitansi.');
            }

            if ($transaction === null) {
                return ActionResult::refused('transaksi_hilang', 'Transaksi sudah tidak ada; payload tidak dapat dibangun ulang. Gunakan Tutup tanpa kwitansi.');
            }

            if (! $transaction->isPaid()) {
                return ActionResult::refused('transaksi_tidak_lunas', 'Transaksi tidak lagi berstatus lunas.');
            }

            $fresh = $this->refresher->refresh($row, $transaction);

            if (! $fresh->ok) {
                return ActionResult::refused((string) $fresh->code, (string) $fresh->message);
            }
        }

        // Periode cadangan (tanggal bayar + 365 hari) hanya boleh dikirim dengan persetujuan finance yang eksplisit (kontrak bagian 7).
        // Mencakup baris backfill yang membawa periode cadangan di payload yang sudah lengkap.
        $needsApproval = ($fresh !== null && $fresh->usedFallbackPeriod) || $row->carriesFallbackPeriod();

        if ($needsApproval && ! $approvePeriod) {
            return $this->periodApprovalRefusal();
        }

        $before = $this->snapshot($row);
        $approvable = $this->writer->approvableReasons($row);
        $approved = array_keys($approvable);

        $values = [
            'status' => FmsOutbox::STATUS_PENDING,
            'next_attempt_at' => now(),
            'dilepas_at' => now(),
            'alasan_disetujui' => $approved === [] ? null : implode(',', $approved),
            'finance_notified_at' => null,
        ];

        if ($fresh !== null) {
            $values['payload_json'] = $fresh->json;
            $values['payload_sha256'] = $fresh->sha256;
        }

        if ($needsApproval) {
            $values['catatan_backfill'] = $this->appendApprovalNote($row, $admin);
        }

        $row->forceFill($values)->save();

        // Pembayaran ganda: yang dilepas adalah pembayaran PERTAMA. Uang kedua dipastikan punya entri tinjauan internal (tidak pernah
        // dikirim) supaya refund-nya tidak terlupa begitu baris pertama keluar dari perlu_ditinjau. Tinjauan SEC-1: sama untuk uang kedua
        // yang bukan pembayaran ganda (tanda D3 lain, mis. kode lama dibayar dengan nominal berbeda), karena pengirim mengosongkan
        // alasan_catatan saat baris terkirim dan catatan D3 itu tidak punya jejak lain di outbox.
        if ($transaction !== null && (isset($approvable[FmsOutbox::REASON_DUPLICATE_PAYMENT]) || isset($approvable[FmsOutbox::REASON_NEEDS_REVIEW]))) {
            $this->writer->ensureReviewEntries($transaction, $row);
        }

        $history = $this->record(FmsTindakanAdmin::AKSI_LEPAS, $row, $admin, $note, $before, approvedPeriod: $needsApproval && $approvePeriod);

        return ActionResult::success('Baris dilepas ke antrean; cron pengiriman akan mengirimnya.', $history->getKey());
    }

    // ------------------------------------------------------------------------------------------------------- kirim ulang

    private function resend(FmsOutbox $row, User $admin, string $note, bool $approvePeriod): ActionResult
    {
        $transaction = Transaction::find($row->transaction_id);

        if ($transaction === null) {
            return ActionResult::refused('transaksi_hilang', 'Transaksi sudah tidak ada; payload tidak dapat dibangun ulang. Gunakan Tutup tanpa kwitansi.');
        }

        if (! $transaction->isPaid()) {
            return ActionResult::refused('transaksi_tidak_lunas', 'Transaksi tidak lagi berstatus lunas.');
        }

        if ($this->isSecondPayment($row)) {
            return $this->secondPaymentRefusal();
        }

        $fresh = $this->refresher->refresh($row, $transaction);

        if (! $fresh->ok) {
            // Penghalang menolak TANPA menaikkan percobaan_manual: nomor naik hanya di dalam transaksi yang berhasil.
            return ActionResult::refused((string) $fresh->code, (string) $fresh->message);
        }

        if ($fresh->usedFallbackPeriod && ! $approvePeriod) {
            return $this->periodApprovalRefusal();
        }

        $before = $this->snapshot($row);
        $manual = (int) $row->percobaan_manual + 1;
        $approved = array_keys($this->writer->approvableReasons($row));

        $values = [
            'percobaan_manual' => $manual,
            'payload_json' => $fresh->json,
            'payload_sha256' => $fresh->sha256,
            'status' => FmsOutbox::STATUS_PENDING,
            // Tinjauan F7: alasan penolakan lama (mis. AMOUNT_MISMATCH) tidak lagi berlaku untuk percobaan baru dan tidak boleh tampil
            // di baris menunggu; jejaknya tetap di riwayat tindakan (alasan_sebelum) dan diganti satu keterangan.
            'alasan_kode' => null,
            'alasan_catatan' => 'Dikirim ulang manual ke-'.$manual.' (kunci '.'lms-tx:'.$row->transaction_id.':r'.$manual.').',
            'next_attempt_at' => now(),
            'dilepas_at' => now(),
            'alasan_disetujui' => $approved === [] ? null : implode(',', $approved),
            'finance_notified_at' => null,
        ];

        if ($fresh->usedFallbackPeriod) {
            $values['catatan_backfill'] = $this->appendApprovalNote($row, $admin);
        }

        // attempts TIDAK direset: jejak total percobaan, dan jadwal retry melanjutkan jenjangnya.
        $row->forceFill($values)->save();

        $history = $this->record(
            FmsTindakanAdmin::AKSI_KIRIM_ULANG, $row, $admin, $note, $before,
            key: $row->idempotencyKey(), manual: $manual, approvedPeriod: $fresh->usedFallbackPeriod && $approvePeriod,
        );

        return ActionResult::success('Baris dikirim ulang dengan kunci '.$row->idempotencyKey().'; cron pengiriman akan mengirimnya.', $history->getKey());
    }

    // ------------------------------------------------------------------------------------------------------------ pembantu

    /**
     * Penjaga pembayaran kedua: kode yang dibayar baris ini tercatat D3 sebagai pembayaran ganda (uang kedua). Yang boleh menjadi
     * kwitansi hanya pembayaran PERTAMA.
     */
    private function isSecondPayment(FmsOutbox $row): bool
    {
        return TransactionCode::where('transaction_id', $row->transaction_id)
            ->where('code', $row->order_id)
            ->where('settled_outcome', TransactionCode::OUTCOME_DUPLICATE)
            ->exists();
    }

    private function secondPaymentRefusal(): ActionResult
    {
        return ActionResult::refused('pembayaran_kedua', 'Kode yang dibayar baris ini tercatat sebagai pembayaran ganda (kedua); tidak boleh menjadi kwitansi.');
    }

    private function periodApprovalRefusal(): ActionResult
    {
        return ActionResult::refused('perlu_persetujuan_periode', 'Periode akses hanya dapat memakai aturan cadangan (tanggal bayar + 365 hari). Centang persetujuan finance.');
    }

    private function appendApprovalNote(FmsOutbox $row, User $admin): string
    {
        $note = sprintf('Periode cadangan disetujui admin #%d pada %s WIB', $admin->getKey(), now()->setTimezone(SalePayloadBuilder::TIMEZONE)->format('Y-m-d H:i'));
        $existing = trim((string) $row->getAttribute('catatan_backfill'));

        return Str::limit($existing === '' ? $note : $existing.'; '.$note, 2000, '');
    }

    /** Keadaan baris SEBELUM tindakan (untuk riwayat). @return array{status: string, reason: ?string, sha: ?string} */
    private function snapshot(FmsOutbox $row): array
    {
        return ['status' => (string) $row->status, 'reason' => $row->alasan_kode, 'sha' => $row->payload_sha256];
    }

    /** @param  array{status: string, reason: ?string, sha: ?string}  $before */
    private function record(string $action, FmsOutbox $row, User $admin, string $note, array $before, ?string $key = null, ?int $manual = null, bool $approvedPeriod = false): FmsTindakanAdmin
    {
        return FmsTindakanAdmin::create([
            'outbox_id' => $row->getKey(),
            'transaction_id' => $row->transaction_id,
            'user_id' => $admin->getKey(),
            'aksi' => $action,
            'dari_status' => $before['status'],
            'ke_status' => (string) $row->status,
            'alasan_sebelum' => $before['reason'],
            'catatan' => $note,
            'kunci_idempotensi' => $key,
            'percobaan_manual' => $manual,
            'persetujuan_periode' => $approvedPeriod,
            'payload_sha256_sebelum' => $before['sha'],
            'payload_sha256_sesudah' => $row->payload_sha256,
        ]);
    }
}
