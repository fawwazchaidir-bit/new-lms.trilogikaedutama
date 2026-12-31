<?php

namespace App\Services\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\FmsTindakanAdmin;
use App\Models\User;
use App\Support\FmsNoteSanitizer;
use App\Support\Kewenangan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * L-8 email: tindakan admin "Kirim ulang email" pada email kwitansi sebuah penjualan. Layanan terpisah dari FmsOutboxActions (tabel transisi
 * outbox tidak disentuh): yang ditegakkan di sini hanya jadwal baris fms_receipt_emails, SATU transisi per klik:
 *
 *   terkirim            -> konfirmasi_terkirim  (email kwitansi yang membawa PDF dikirim lagi; penanda receipt_sent_at dikosongkan)
 *   gagal               -> menunggu             (bila email konfirmasi belum pernah terkirim)
 *                          konfirmasi_terkirim  (bila konfirmasi sudah terkirim; hanya kwitansi yang menyusul)
 *   konfirmasi_terkirim -> dirinya              (jadwal direset supaya cron mencoba sekarang)
 *
 * Yang dikirim ulang adalah email KWITANSI (PDF) saja: email konfirmasi tidak pernah dikirim dua kali. Layanan ini TIDAK mengirim email dan
 * TIDAK menghubungi FMS (permintaan Livewire tidak boleh menggantung pada SMTP atau FMS); ia hanya menjadwalkan, dan cron
 * fms:send-receipt-email yang mengirim. Satu klik = satu email: penanda receipt_sent_at hanya satu, jadi klik kedua sebelum cron berjalan
 * mengatur ulang jadwal yang sama tanpa menambah email, dan klik saat sewa kirim masih berlaku ditolak (sedang_diproses).
 *
 * Keamanan (pelajaran PR #49): (1) aktor dibaca ulang dari database dan WAJIB admin (Kewenangan::admin; AuthorizationException tanpa
 * efek); (2) baris dicari ulang dan DIKUNCI (lockForUpdate) di dalam transaksi, jadi klik ganda atau dua admin serentak membaca status
 * terbaru; (3) penolakan TIDAK punya efek samping (tidak ada perubahan baris, tidak ada riwayat); (4) catatan wajib 5 sampai 500 karakter dan
 * dibersihkan dari email, NPWP, dan telepon; (5) tiap tindakan yang berhasil menulis SATU baris riwayat fms_tindakan_admin.
 *
 * Privasi: tidak membaca nama atau email pembeli, tidak memuat payload outbox, dan tidak menyentuh tabel outbox, transaksi, atau enrollment
 * (hanya membaca kolom status dan nomor kwitansi baris outbox).
 */
final class FmsReceiptEmailActions
{
    /** Nama tampilan tindakan (juga di FmsTindakanAdmin::LABEL_KIRIM_ULANG_EMAIL). */
    public const LABEL = FmsTindakanAdmin::LABEL_KIRIM_ULANG_EMAIL;

    /**
     * @param  int  $outboxId  baris outbox yang sedang dibuka admin (kunci riwayat); baris email dicari lewat transaksinya
     *
     * @throws AuthorizationException bila aktor bukan admin
     */
    public function resend(int $outboxId, User $actor, string $note): ActionResult
    {
        // Pengguna dibaca ulang dari database: peran yang dicabut di tengah sesi tidak boleh lolos lewat instans model yang basi.
        $admin = User::find($actor->getKey());

        if (! Kewenangan::admin($admin)) {
            throw new AuthorizationException('Hanya admin yang boleh mengirim ulang email kwitansi.');
        }

        if (! FmsReceiptEmailSchema::ready()) {
            return ActionResult::refused('migrasi_belum_dijalankan', 'Migrasi email kwitansi belum dijalankan (php artisan migrate).');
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
            return DB::transaction(fn () => $this->apply($outboxId, $admin, $clean));
        } catch (\Throwable $e) {
            // Galat database membatalkan seluruh transaksi. Dibungkus tanpa SQL dan bindings (pesan QueryException memuat nilai kolom dan
            // catatan admin, dan pencatat galat bawaan mencetak pesan apa adanya).
            throw FmsOutboxWriteException::isDatabaseFailure($e) ? FmsOutboxWriteException::from($e) : $e;
        }
    }

    private function apply(int $outboxId, User $admin, string $note): ActionResult
    {
        // Kolom eksplisit, tanpa payload_json (memuat nama dan email pembeli).
        $outbox = FmsOutbox::query()->whereKey($outboxId)->first(['id', 'transaction_id', 'target', 'kind', 'dedupe_key', 'status', 'receipt_number']);

        if ($outbox === null) {
            return ActionResult::refused('tidak_ditemukan', 'Baris outbox tidak ditemukan.');
        }

        if ($outbox->kind !== FmsOutbox::KIND_SALE) {
            return ActionResult::refused('bukan_penjualan', 'Entri tinjauan internal tidak punya email kwitansi.');
        }

        // Baris email dicari lewat transaksinya dan DIKUNCI: status yang dipakai memutuskan adalah status saat ini, bukan yang dilihat admin.
        $row = FmsReceiptEmail::query()->where('transaction_id', $outbox->transaction_id)->lockForUpdate()->first();

        if ($row === null) {
            return ActionResult::refused('email_belum_ada', 'Transaksi ini tidak punya baris email kwitansi (dibuat hanya saat lunas, bila sakelar menyala).');
        }

        $globalProblem = FmsReceiptEmailEligibility::globalProblem();

        if ($globalProblem !== null) {
            // Jalur kwitansi belum siap: mengirim ulang hanya akan menguras baris ke email lama. Tidak ada gunanya dijadwalkan.
            return ActionResult::refused('fitur_tidak_siap', 'Jalur email kwitansi belum siap ('.$globalProblem.'): tidak ada yang dijadwalkan.');
        }

        $target = FmsReceiptEmailEligibility::receiptTarget();

        if ($outbox->target !== $target) {
            return ActionResult::refused('bukan_target_kwitansi', 'Email kwitansi memakai nomor kwitansi target '.$target.'. Buka baris outbox target itu untuk mengirim ulang.');
        }

        if ($outbox->status !== FmsOutbox::STATUS_SENT || trim((string) $outbox->receipt_number) === '') {
            return ActionResult::refused('outbox_belum_terkirim', 'Penjualan ini belum terkirim ke FMS, jadi belum ada nomor kwitansi untuk diambil PDF-nya.');
        }

        if (! in_array($row->status, [FmsReceiptEmail::STATUS_SENT, FmsReceiptEmail::STATUS_FAILED, FmsReceiptEmail::STATUS_CONFIRMED], true)) {
            return ActionResult::refused('status_tidak_sah', $row->status === FmsReceiptEmail::STATUS_PENDING
                ? 'Email konfirmasi belum dikirim; cron pengiriman akan mengirimnya. Tidak ada yang perlu dikirim ulang.'
                : 'Baris email ini dilewati (email lama yang dipakai) dan final; tidak ada yang dapat dikirim ulang.');
        }

        if ($row->locked_until !== null && $row->locked_until->greaterThanOrEqualTo(now())) {
            return ActionResult::refused('sedang_diproses', 'Email sedang diproses cron; muat ulang halaman beberapa menit lagi.');
        }

        $from = (string) $row->status;
        $reason = $row->last_error;
        $to = $from === FmsReceiptEmail::STATUS_FAILED && $row->confirmation_sent_at === null
            ? FmsReceiptEmail::STATUS_PENDING
            : FmsReceiptEmail::STATUS_CONFIRMED;

        // Satu penanda kirim yang dikosongkan = satu email: konfirmasi tidak pernah diulang, hanya kwitansi (atau gabungan bila konfirmasi
        // belum pernah keluar). Percobaan dan jadwal diatur ulang supaya cron mencoba pada eksekusi berikut.
        FmsReceiptEmail::query()->whereKey($row->getKey())->update([
            'status' => $to,
            'attempts' => 0,
            'next_attempt_at' => now(),
            'receipt_sent_at' => null,
            'last_error' => null,
            'locked_until' => null,
            // Kejadian baru: bila gagal lagi, finance diberi tahu lagi.
            'finance_notified_at' => null,
        ]);

        $history = FmsTindakanAdmin::create([
            'outbox_id' => $outbox->getKey(),
            'transaction_id' => $outbox->transaction_id,
            'user_id' => $admin->getKey(),
            'aksi' => FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL,
            'dari_status' => $from,
            'ke_status' => $to,
            'alasan_sebelum' => $reason === null ? null : mb_substr($reason, 0, 40),
            'catatan' => $note,
            'persetujuan_periode' => false,
        ]);

        return ActionResult::success('Email kwitansi dijadwalkan untuk dikirim ulang pada eksekusi cron berikutnya (paling lambat satu menit).', (int) $history->getKey());
    }
}
