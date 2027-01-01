<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\FmsTindakanAdmin;
use App\Services\Fms\FmsOutboxWriteException;
use App\Services\Fms\FmsReceiptEmailActions;
use App\Services\Fms\FmsReceiptEmailEligibility;
use App\Services\Fms\FmsReceiptEmailSchema;
use App\Support\FmsConfig;
use App\Support\FmsNoteSanitizer;
use App\Support\Kewenangan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * L-8 email: panel anak di halaman rincian baris outbox (FmsOutboxDetail): status email "Pendaftaran terkonfirmasi" dan kwitansi untuk
 * penjualan itu, dan tombol "Kirim ulang email". Komponen ANAK (bukan metode baru di FmsOutboxDetail) karena tes lama mengunci daftar
 * metode dan properti publik FmsOutboxDetail persis.
 *
 * Keamanan (pola yang sama dengan FmsOutboxDetail; middleware rute hanya berjalan saat halaman dimuat, bukan di /livewire/update):
 *  1. RequiresAdmin memeriksa peran admin di SETIAP permintaan Livewire, ditambah pemeriksaan ulang di awal tindakan;
 *  2. id baris hanya dari properti #[Locked] outboxId; metode tindakan TANPA parameter, jadi klien tidak dapat menyebut baris lain;
 *  3. status dibaca ulang dengan kunci di dalam transaksi oleh layanan (FmsReceiptEmailActions); klik ganda tidak menggandakan email;
 *  4. pesan hasil #[Locked]; semua keluaran di-escape; layanan memeriksa ulang aktor dan membersihkan catatan.
 *
 * Privasi: properti publik tidak memuat baris Eloquent, nama, email, atau isi payload; render() membaca kolom status saja dari
 * fms_receipt_emails dan fms_outbox (tanpa payload_json). Tidak ada permintaan jaringan dan tidak ada pengiriman email di sini: tombol hanya
 * MENJADWALKAN, cron fms:send-receipt-email yang mengirim.
 *
 * Aman dimuat tanpa data: mount() tidak membatalkan permintaan dan render() menampilkan kotak kosong bila sakelar FMS_RECEIPT_EMAIL_ENABLED
 * mati (tanpa kueri), atau bila baris outbox atau baris email tidak ada (tes struktur memuat setiap komponen admin dengan parameter mount `outbox` = 1).
 */
class FmsReceiptEmailPanel extends Component
{
    use RequiresAdmin;

    /** id baris outbox yang sedang dibuka (induk); diisi sekali saat mount dan tidak dapat diubah klien. */
    #[Locked]
    public int $outboxId = 0;

    /** Catatan wajib tindakan (input admin). Tidak boleh memuat nama, email, atau NPWP pembeli; layanan menyamarkan email dan NPWP. */
    public string $catatan = '';

    #[Locked]
    public string $pesan = '';

    #[Locked]
    public bool $pesanOk = false;

    #[Locked]
    public string $pesanKode = '';

    /** Riwayat kirim ulang yang ditampilkan: yang terbaru, sebanyak ini. */
    private const HISTORY_LIMIT = 10;

    public function mount(int|string $outbox): void
    {
        $this->outboxId = ctype_digit((string) $outbox) && strlen((string) $outbox) <= 18 ? (int) $outbox : 0;
    }

    /** Kirim ulang email: jadwalkan email kwitansi (PDF) untuk dikirim cron pada eksekusi berikutnya. */
    public function kirimUlangEmail(): void
    {
        // Pemeriksaan ulang di awal tindakan (selain hook boot RequiresAdmin dan pemeriksaan layanan).
        $actor = auth()->user();
        abort_unless(Kewenangan::admin($actor), 403);

        $this->pesan = '';
        $this->pesanOk = false;
        $this->pesanKode = '';

        $this->validate(
            ['catatan' => 'required|string|min:'.FmsNoteSanitizer::MIN_LENGTH.'|max:'.FmsNoteSanitizer::MAX_LENGTH],
            [
                'catatan.required' => 'Catatan wajib diisi (minimal '.FmsNoteSanitizer::MIN_LENGTH.' karakter).',
                'catatan.min' => 'Catatan wajib diisi (minimal '.FmsNoteSanitizer::MIN_LENGTH.' karakter).',
                'catatan.max' => 'Catatan maksimal '.FmsNoteSanitizer::MAX_LENGTH.' karakter.',
            ],
        );

        try {
            // Id SELALU properti terkunci, bukan argumen.
            $result = app(FmsReceiptEmailActions::class)->resend($this->outboxId, $actor, $this->catatan);
        } catch (AuthorizationException) {
            abort(403);
        } catch (\Throwable $e) {
            if (! FmsOutboxWriteException::isDatabaseFailure($e)) {
                throw $e;
            }

            // Galat database: transaksi layanan sudah dibatalkan seluruhnya. Hanya id, tindakan, dan kelas galat yang dicatat.
            Log::warning('fms.action_failed', ['outbox_id' => $this->outboxId, 'aksi' => FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL, 'exception' => $e::class]);
            $this->pesan = 'Gagal menyimpan; coba lagi.';
            $this->pesanKode = 'galat_database';

            return;
        }

        $this->pesan = $result->message;
        $this->pesanOk = $result->ok;
        $this->pesanKode = $result->code;

        if ($result->ok) {
            $this->catatan = '';
        } elseif (in_array($result->code, [FmsNoteSanitizer::EMPTY, FmsNoteSanitizer::TOO_LONG], true)) {
            $this->addError('catatan', $result->message);
        }
    }

    public function render()
    {
        return view('livewire.admin.fms-receipt-email-panel', $this->keadaan());
    }

    /**
     * Keadaan panel untuk view. Tidak melempar bila tabel, baris outbox, atau baris email tidak ada: panel kosong ('row' = null).
     *
     * @return array<string, mixed>
     */
    private function keadaan(): array
    {
        $kosong = ['row' => null, 'sale' => null, 'problem' => null, 'canResend' => false, 'whyNot' => '', 'history' => collect()];

        // Sakelar mati = halaman rincian persis seperti sebelum paket ini: panel kosong tanpa satu kueri pun (tinjauan TSU-10; pemeriksaan
        // skema dan dua kueri per render dulu tetap berjalan walau fitur belum pernah dinyalakan). Baris lama tetap ada di tabel dan tampil
        // lagi begitu sakelar menyala.
        if ($this->outboxId < 1 || ! FmsConfig::receiptEmailEnabled() || ! FmsReceiptEmailSchema::ready()) {
            return $kosong;
        }

        // Kolom eksplisit, tanpa payload_json.
        $sale = FmsOutbox::query()->whereKey($this->outboxId)->first(['id', 'transaction_id', 'target', 'kind', 'status', 'receipt_number']);

        if ($sale === null || $sale->kind !== FmsOutbox::KIND_SALE) {
            return $kosong;
        }

        $row = FmsReceiptEmail::query()->where('transaction_id', $sale->transaction_id)->first([
            'id', 'transaction_id', 'status', 'attempts', 'next_attempt_at', 'confirmation_sent_at', 'receipt_sent_at', 'last_error', 'locked_until',
            'receipt_number', 'fallback_sent_at',
        ]);

        if ($row === null) {
            return $kosong;
        }

        $problem = FmsReceiptEmailEligibility::globalProblem();
        $target = $problem === null ? FmsReceiptEmailEligibility::receiptTarget() : null;
        [$canResend, $whyNot] = $this->canResend($row, $sale, $problem, $target);

        return [
            'row' => $row,
            'sale' => $sale,
            'problem' => $problem,
            'target' => $target,
            'canResend' => $canResend,
            'whyNot' => $whyNot,
            'history' => $this->history(),
        ];
    }

    /**
     * Apakah tombol ditampilkan, dan bila tidak, mengapa (hanya kenyamanan tampilan; yang MENEGAKKAN adalah FmsReceiptEmailActions).
     *
     * @return array{0: bool, 1: string}
     */
    private function canResend(FmsReceiptEmail $row, FmsOutbox $sale, ?string $problem, ?string $target): array
    {
        if ($problem !== null) {
            return [false, 'Jalur email kwitansi belum siap ('.$problem.'): tidak ada yang dapat dijadwalkan.'];
        }

        if ($sale->target !== $target) {
            return [false, 'Email kwitansi memakai nomor kwitansi target '.$target.'. Buka baris outbox target itu untuk mengirim ulang.'];
        }

        if ($sale->status !== FmsOutbox::STATUS_SENT || trim((string) $sale->receipt_number) === '') {
            return [false, 'Penjualan ini belum terkirim ke FMS, jadi belum ada nomor kwitansi untuk diambil PDF-nya.'];
        }

        if ($row->status === FmsReceiptEmail::STATUS_PENDING) {
            return [false, 'Email konfirmasi belum dikirim; cron pengiriman akan mengirimnya.'];
        }

        if ($row->status === FmsReceiptEmail::STATUS_SKIPPED) {
            return [false, 'Baris ini dilewati (email lama yang dipakai) dan final.'];
        }

        if ($row->locked_until !== null && $row->locked_until->greaterThanOrEqualTo(now())) {
            return [false, 'Email sedang diproses cron; muat ulang halaman beberapa menit lagi.'];
        }

        return [true, ''];
    }

    /** Riwayat kirim ulang email baris ini (terbaru dulu) dengan nama admin dari users.name lewat join dan kolom eksplisit. */
    private function history()
    {
        return FmsTindakanAdmin::query()
            ->leftJoin('users', 'users.id', '=', 'fms_tindakan_admin.user_id')
            ->where('fms_tindakan_admin.outbox_id', $this->outboxId)
            ->where('fms_tindakan_admin.aksi', FmsTindakanAdmin::AKSI_KIRIM_ULANG_EMAIL)
            ->orderByDesc('fms_tindakan_admin.id')
            ->limit(self::HISTORY_LIMIT)
            ->get([
                'fms_tindakan_admin.id', 'fms_tindakan_admin.dari_status', 'fms_tindakan_admin.ke_status', 'fms_tindakan_admin.alasan_sebelum',
                'fms_tindakan_admin.catatan', 'fms_tindakan_admin.created_at', 'users.name as admin_name',
            ]);
    }
}
