<?php

namespace App\Livewire\Admin;

use App\Models\Transaction;
use App\Services\CheckoutService;
use App\Support\MidtransWebhookHealth;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class TransactionManager extends Component
{
    use WithPagination;
    use RequiresAdmin;

    /**
     * Status Midtrans yang berarti "kode lama itu tidak (atau tidak jadi) dibayar". HANYA ini yang boleh dianggap
     * terkonfirmasi tidak dibayar. Status lain (refund/chargeback berarti uang PERNAH masuk; authorize dan capture
     * dengan fraud challenge masih bisa menjadi lunas; status tak dikenal tidak boleh ditebak) = tidak pasti.
     */
    private const OLD_CODE_UNPAID_STATUSES = ['expire', 'cancel', 'deny', 'failure', 'pending'];

    // Filters
    public $search = '';
    public $statusFilter = '';
    public $dateFrom = '';
    public $dateTo = '';

    // Detail modal
    public $showDetail = false;
    public $selectedTransactionId = null;

    // Manual status update
    public $showStatusModal = false;
    public $statusTransactionId = null;
    public $newStatus = '';
    public $statusNote = '';

    public function updatedSearch() { $this->resetPage(); }
    public function updatedStatusFilter() { $this->resetPage(); }
    public function updatedDateFrom() { $this->resetPage(); }
    public function updatedDateTo() { $this->resetPage(); }

    /**
     * View transaction details
     */
    public function viewDetail($id)
    {
        $this->selectedTransactionId = $id;
        $this->showDetail = true;
    }

    public function closeDetail()
    {
        $this->showDetail = false;
        $this->selectedTransactionId = null;
    }

    /**
     * Open manual status update modal
     */
    public function openStatusModal($id)
    {
        $this->statusTransactionId = $id;
        $transaction = Transaction::find($id);
        $this->newStatus = $transaction->status ?? 'pending';
        $this->statusNote = '';
        $this->showStatusModal = true;
    }

    public function closeStatusModal()
    {
        $this->showStatusModal = false;
        $this->statusTransactionId = null;
        $this->newStatus = '';
        $this->statusNote = '';
    }

    /**
     * Manually update transaction status
     */
    public function updateStatus()
    {
        $this->validate([
            'newStatus' => 'required|in:pending,success,paid,expired,failed,cancelled',
        ]);

        $transaction = Transaction::with(['user', 'course', 'bundle.courses'])->find($this->statusTransactionId);

        if (!$transaction) {
            session()->flash('error', 'Transaksi tidak ditemukan.');
            $this->closeStatusModal();
            return;
        }

        $oldStatus = $transaction->status;

        if (in_array($this->newStatus, Transaction::PAID_STATUSES, true)) {
            // Lunas manual lewat jalur yang sama dengan webhook: enroll, promo, dan notifikasi tercatat sekali.
            $admin = auth()->user();
            app(CheckoutService::class)->applyGatewayStatus($transaction, [
                'transaction_status' => 'settlement',
                'gross_amount' => $transaction->amount,
                'payment_type' => 'manual',
                'status_message' => "Manual oleh admin #{$admin->id}: {$this->statusNote}",
            ]);
        } else {
            $transaction->status = $this->newStatus;
            $transaction->save();
        }

        // Status yang benar-benar tersimpan (input 'success' dari data lama ditulis sebagai 'paid').
        $finalStatus = $transaction->fresh()->status;

        Log::info("Transaction {$transaction->code} status manually changed from {$oldStatus} to {$finalStatus}" .
            ($this->statusNote ? " | Note: {$this->statusNote}" : ''));

        session()->flash('success', "Status transaksi {$transaction->code} berhasil diubah menjadi " . strtoupper($finalStatus) . ".");
        $this->closeStatusModal();
    }

    /**
     * Sync status with Midtrans for a specific transaction.
     *
     * Memakai lapisan HTTP yang sama dengan webhook (CheckoutService::requestMidtransStatus) supaya kode lama
     * (token Snap yang sudah diganti) juga bisa ditarik dari Midtrans bila webhook-nya tidak pernah sampai.
     */
    public function syncMidtrans($id)
    {
        $transaction = Transaction::find($id);
        if (!$transaction || !$transaction->code) {
            session()->flash('error', 'Transaksi tidak valid.');
            return;
        }

        try {
            $checkout = app(CheckoutService::class);
            $response = $checkout->requestMidtransStatus($transaction->code, 15);

            // Midtrans menjawab "Transaction doesn't exist" dengan HTTP 404 atau HTTP 200 + status_code 404 di isi.
            $notFound = $response->status() === 404
                || ($response->successful() && (string) $response->json('status_code') === '404');

            if ($notFound) {
                $this->handleMidtransNotFound($checkout, $transaction);
                return;
            }

            if (!$response->successful()) {
                throw new \RuntimeException('HTTP ' . $response->status());
            }

            $oldStatus = $transaction->status;

            $checkout->applyGatewayStatus($transaction, ['order_id' => $transaction->code] + ($response->json() ?? []));

            $oldCodes = $this->syncOldCodes($checkout, $transaction);
            $oldCodeNote = $this->describeOldCodes($oldCodes);

            $newStatus = $transaction->fresh()->status;

            if ($oldStatus !== $newStatus) {
                session()->flash('success', "Status transaksi {$transaction->code} di-sinkronisasi: {$oldStatus} → {$newStatus}" . $oldCodeNote);
            } elseif ($oldCodes['uncertain'] !== []) {
                session()->flash('warning', "Status transaksi {$transaction->code} menurut kode aktifnya: {$newStatus}, tetapi kode lamanya belum bisa dipastikan{$oldCodeNote}. Coba sinkronkan lagi nanti atau periksa dasbor Midtrans.");
            } else {
                session()->flash('info', "Status transaksi {$transaction->code} sudah sinkron ({$newStatus})." . $oldCodeNote);
            }
        } catch (\Exception $e) {
            Log::error('Midtrans sync failed for ' . $transaction->code . ': ' . $e->getMessage());
            session()->flash('error', 'Gagal sinkronisasi Midtrans: ' . $e->getMessage());
        }
    }

    /**
     * Order aktif tidak dikenal Midtrans (404). Ini keadaan UMUM sesudah pembeli memasang promo (kode baru belum punya
     * order), padahal token LAMA mungkin sudah dibayar dan webhook-nya hilang. Karena itu kode lama diperiksa DULU,
     * baru diputuskan:
     *  - lunas lewat kode lama: transaksi jadi paid (lewat applyGatewayStatus), TIDAK di-expire;
     *  - bertanda perlu tinjauan (sebelumnya atau karena nominal beda/ganda): TIDAK di-expire;
     *  - ada kode lama yang tidak bisa dipastikan (galat, timeout, 429, 5xx, atau status selain expire/cancel/deny/
     *    failure/pending seperti refund, chargeback, authorize): TIDAK di-expire, admin diminta mencoba lagi atau
     *    memeriksa dasbor Midtrans;
     *  - semua kode lama yang belum diproses terkonfirmasi 404/tak dibayar (atau tidak ada): perilaku lama, pending
     *    di-expire, lewat UPDATE bersyarat atomik supaya webhook yang masuk di sela tidak tertimpa.
     */
    private function handleMidtransNotFound(CheckoutService $checkout, Transaction $transaction): void
    {
        $oldStatus = $transaction->status;

        $oldCodes = $this->syncOldCodes($checkout, $transaction);
        $oldCodeNote = $this->describeOldCodes($oldCodes);

        // applyGatewayStatus bekerja pada salinan terkunci: baca ulang status dan tanda tinjauan yang sebenarnya.
        $transaction->refresh();

        if (! in_array($oldStatus, Transaction::PAID_STATUSES, true) && $transaction->isPaid()) {
            session()->flash('success', "Status transaksi {$transaction->code} di-sinkronisasi: {$oldStatus} → {$transaction->status}{$oldCodeNote}. Kode aktifnya tidak ditemukan di Midtrans; pembayaran masuk lewat kode lama.");
            Log::notice("Midtrans 404 for {$transaction->code}: dilunasi lewat kode lama saat sinkron admin, tidak di-expire.");
            return;
        }

        if ($transaction->needs_review_at) {
            session()->flash('warning', "Transaksi {$transaction->code} tidak ditemukan di Midtrans, tetapi bertanda PERLU TINJAUAN (uang mungkin masuk lewat kode lama), jadi statusnya tidak diubah otomatis. Lihat catatan di Detail.{$oldCodeNote}");
            Log::warning("Midtrans 404 for {$transaction->code}: transaksi bertanda perlu tinjauan, tidak di-expire. Local status: {$transaction->status}");
            return;
        }

        if ($oldCodes['uncertain'] !== []) {
            session()->flash('warning', "Transaksi {$transaction->code} tidak ditemukan di Midtrans, tetapi status kode lamanya belum bisa dipastikan{$oldCodeNote}. Statusnya tidak diubah ({$transaction->status}); coba sinkronkan lagi nanti atau periksa dasbor Midtrans.");
            Log::warning("Midtrans 404 for {$transaction->code}: kode lama tidak bisa dipastikan, tidak di-expire. Local status: {$transaction->status}", ['uncertain' => array_keys($oldCodes['uncertain'])]);
            return;
        }

        // Auto-mark as expired if still pending
        if ($transaction->status === 'pending') {
            // UPDATE bersyarat atomik, bukan save(): webhook yang melunasi atau menandai transaksi ini SESUDAH pembacaan
            // ulang di atas tidak boleh tertimpa. Baris yang sudah berubah tidak cocok dengan syaratnya (0 baris).
            // Terikat juga ke kode aktif yang dibaca: pembeli yang memasang promo di sela sinkron menerbitkan kode baru,
            // dan transaksi dengan kode baru itu tidak boleh ikut di-expire oleh jawaban 404 untuk kode lama.
            $expired = Transaction::whereKey($transaction->getKey())
                ->where('status', 'pending')
                ->where('code', $transaction->code)
                ->whereNull('needs_review_at')
                ->update(['status' => 'expired']);

            if ($expired === 0) {
                $transaction->refresh();
                session()->flash('info', "Status transaksi {$transaction->code} berubah saat disinkronkan (sekarang: {$transaction->status}), jadi sinkron ini tidak mengubahnya. Muat ulang halaman untuk melihat status terbaru.");
                Log::warning("Midtrans 404 for {$transaction->code}: status berubah saat sinkron admin, tidak di-expire. Local status: {$transaction->status}");
                return;
            }

            session()->flash('warning', "Transaksi {$transaction->code} tidak ditemukan di Midtrans (kemungkinan sudah expired). Status diubah: {$oldStatus} → expired");
        } else {
            session()->flash('warning', "Transaksi {$transaction->code} tidak ditemukan di Midtrans. Kemungkinan transaksi sudah lama expired atau belum pernah diproses di payment gateway. Status lokal tetap: {$transaction->status}");
        }

        Log::warning("Midtrans 404 for {$transaction->code}: transaction not found on Midtrans. Local status: {$oldStatus}");
    }

    /**
     * Periksa juga kode LAMA transaksi (belum pernah diproses) dan terapkan lewat jalur idempoten yang sama dengan
     * webhook. Kegagalan satu kode tidak menggagalkan sinkronisasi kode lainnya.
     *
     * Jawaban Midtrans dibedakan:
     *  - 404 (HTTP 404 atau HTTP 200 + status_code '404') = kode itu tak pernah dibayar, aman diabaikan;
     *  - jawaban berstatus diterapkan lewat applyGatewayStatus; hanya paid/needs_review/duplicate_payment yang
     *    dilaporkan sebagai hasil. Status yang terkonfirmasi tidak dibayar hanya expire/cancel/deny/failure/pending
     *    (OLD_CODE_UNPAID_STATUSES); status lain yang tidak berujung paid/needs_review/duplicate_payment (refund,
     *    chargeback, authorize, capture dengan fraud challenge, status tak dikenal) = TIDAK pasti;
     *  - selain itu (HTTP 5xx/429/401/403, timeout, jawaban tak terbaca, galat saat menerapkan) = TIDAK pasti: kode
     *    itu bisa saja sudah dibayar, jadi pemanggil tidak boleh menyimpulkan "tak pernah dibayar".
     *
     * Alasan ketidakpastian yang dikembalikan GENERIK (tanpa teks galat atau isi jawaban Midtrans): teks galat hanya
     * ke log, bukan ke layar admin.
     *
     * @return array{notes: list<string>, uncertain: array<string, string>} uncertain: kode lama => alasan singkat
     */
    private function syncOldCodes(CheckoutService $checkout, Transaction $transaction): array
    {
        $notes = [];
        $uncertain = [];

        $oldCodes = $transaction->codes()->where('code', '!=', $transaction->code)->whereNull('settled_at')->orderBy('id')->pluck('code');
        foreach ($oldCodes as $oldCode) {
            try {
                $response = $checkout->requestMidtransStatus($oldCode, 15);

                // Sama dengan kode aktif: Midtrans menjawab "Transaction doesn't exist" dengan HTTP 404 atau HTTP 200 + status_code 404.
                if ($response->status() === 404 || ($response->successful() && (string) $response->json('status_code') === '404')) {
                    continue; // token lama tidak pernah dipakai
                }

                if (! $response->successful()) {
                    $uncertain[$oldCode] = 'HTTP ' . $response->status();
                    Log::warning('Midtrans sync kode lama tidak pasti', ['code' => $transaction->code, 'old_code' => $oldCode, 'http' => $response->status()]);
                    continue;
                }

                $data = $response->json();
                if (!is_array($data) || !isset($data['transaction_status']) || !is_string($data['transaction_status'])) {
                    $uncertain[$oldCode] = 'jawaban tidak terbaca';
                    Log::warning('Midtrans sync kode lama tidak pasti', ['code' => $transaction->code, 'old_code' => $oldCode, 'error' => 'jawaban tanpa transaction_status']);
                    continue;
                }

                $outcome = $checkout->applyGatewayStatus($transaction, ['order_id' => $oldCode] + $data);
                if (in_array($outcome, ['paid', 'needs_review', 'duplicate_payment'], true)) {
                    $notes[] = "kode lama {$oldCode}: {$outcome}";
                } elseif (! in_array($data['transaction_status'], self::OLD_CODE_UNPAID_STATUSES, true)) {
                    // Tidak berujung lunas/tinjauan, tetapi juga BUKAN status "tak dibayar": mis. refund/chargeback (uang
                    // pernah masuk) atau authorize/capture challenge (masih bisa lunas). Jangan ditebak, jangan di-expire.
                    $uncertain[$oldCode] = 'status di Midtrans perlu diperiksa manual';
                    Log::warning('Midtrans sync kode lama tidak pasti', ['code' => $transaction->code, 'old_code' => $oldCode, 'gateway_status' => $data['transaction_status'], 'outcome' => $outcome]);
                }
            } catch (\Throwable $e) {
                $uncertain[$oldCode] = $e instanceof ConnectionException ? 'jaringan/timeout' : 'galat';
                Log::warning('Midtrans sync kode lama gagal', ['code' => $transaction->code, 'old_code' => $oldCode, 'error' => $e->getMessage()]);
            }
        }

        return ['notes' => $notes, 'uncertain' => $uncertain];
    }

    /** Catatan pendek untuk pesan admin: hasil kode lama yang diterapkan, dan kode lama yang tidak bisa dipastikan. */
    private function describeOldCodes(array $oldCodes): string
    {
        $parts = $oldCodes['notes'];

        foreach ($oldCodes['uncertain'] as $code => $reason) {
            $parts[] = "kode lama {$code}: tidak bisa memastikan, {$reason}";
        }

        return $parts === [] ? '' : ' (' . implode('; ', $parts) . ')';
    }

    /**
     * Tandai transaksi yang bertanda "perlu tinjauan" sudah selesai ditinjau (setelah admin memutuskan: beri akses
     * manual lewat Ubah Status, kembalikan dana lewat dasbor Midtrans, atau tidak perlu apa-apa). Catatan lama
     * tetap disimpan; hanya tandanya dilepas.
     */
    public function resolveReview($id)
    {
        $transaction = Transaction::find($id);
        if (!$transaction || !$transaction->needs_review_at) {
            session()->flash('error', 'Transaksi ini tidak bertanda perlu tinjauan.');
            return;
        }

        $admin = auth()->user();
        $transaction->forceFill([
            'needs_review_at' => null,
            'needs_review_note' => trim($transaction->needs_review_note . "\n[" . now()->format('Y-m-d H:i') . "] Selesai ditinjau oleh admin #{$admin->id}."),
        ])->save();

        Log::info("Transaction {$transaction->code} ditandai selesai ditinjau oleh admin #{$admin->id}");

        // Permintaan invoice yang tertahan selama tinjauan diteruskan ke finance sekarang (audit E7-2). Mailer idempoten
        // (penanda atomik, hanya yang lunas, Rp > 0, FINANCE_EMAIL terisi) dan tidak pernah melempar galat.
        app(\App\Services\FinanceInvoiceMailer::class)->send($transaction);
        session()->flash('success', "Transaksi {$transaction->code} ditandai selesai ditinjau.");
    }

    /**
     * Delete a transaction (only pending/expired/failed/cancelled)
     */
    public function deleteTransaction($id)
    {
        $transaction = Transaction::find($id);
        if (!$transaction) return;

        if ($transaction->isPaid()) {
            session()->flash('error', 'Transaksi yang berhasil tidak dapat dihapus.');
            return;
        }

        // Bertanda perlu tinjauan = uang mungkin sudah masuk; menghapusnya menghilangkan buktinya.
        if ($transaction->needs_review_at) {
            session()->flash('error', 'Transaksi ini bertanda perlu tinjauan dan tidak bisa dihapus. Selesaikan tinjauannya dulu (Detail → Tandai selesai ditinjau).');
            return;
        }

        $code = $transaction->code;
        $transaction->delete();
        session()->flash('success', "Transaksi {$code} berhasil dihapus.");
    }

    /**
     * Get summary statistics
     */
    public function getStatsProperty()
    {
        return [
            'total' => Transaction::count(),
            'pending' => Transaction::where('status', 'pending')->count(),
            'success' => Transaction::whereIn('status', Transaction::PAID_STATUSES)->count(),
            'expired' => Transaction::where('status', 'expired')->count(),
            'failed' => Transaction::whereIn('status', ['failed', 'cancelled'])->count(),
            'needs_review' => Transaction::needsReview()->count(),
            'revenue' => Transaction::whereIn('status', Transaction::PAID_STATUSES)->sum('amount'),
        ];
    }

    #[Layout('layouts.admin')]
    public function render()
    {
        $query = Transaction::with(['user', 'course', 'bundle', 'promoCode']);

        // Search
        if ($this->search) {
            $query->where(function ($q) {
                $q->where('code', 'like', '%' . $this->search . '%')
                  // Kode LAMA (order ID Midtrans yang sudah diganti pasang/lepas promo): yang dicari pemilik dari dasbor Midtrans.
                  ->orWhereHas('codes', function ($cq) {
                      $cq->where('code', 'like', '%' . $this->search . '%');
                  })
                  ->orWhereHas('user', function ($uq) {
                      $uq->where('name', 'like', '%' . $this->search . '%')
                         ->orWhere('email', 'like', '%' . $this->search . '%');
                  })
                  ->orWhereHas('course', function ($cq) {
                      $cq->where('title', 'like', '%' . $this->search . '%');
                  });
            });
        }

        // Status filter
        if ($this->statusFilter === 'needs_review') {
            $query->needsReview();
        } elseif ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        // Date filters
        // Hari WIB (sama dengan jam yang tampil di tabel dan dengan ekspor CSV).
        $query->createdBetweenDays($this->dateFrom ?: null, $this->dateTo ?: null);

        $transactions = $query->latest()->paginate(15);

        $selectedTransaction = $this->selectedTransactionId
            ? Transaction::with(['user', 'course', 'bundle.courses', 'promoCode', 'codes'])->find($this->selectedTransactionId)
            : null;

        $statusTransactionNeedsReview = $this->showStatusModal && $this->statusTransactionId
            ? Transaction::whereKey($this->statusTransactionId)->needsReview()->exists()
            : false;

        return view('livewire.admin.transaction-manager', [
            'transactions' => $transactions,
            'stats' => $this->stats,
            'selectedTransaction' => $selectedTransaction,
            'statusTransactionNeedsReview' => $statusTransactionNeedsReview,
            // L-17: indikator kesehatan notifikasi Midtrans. Hanya pemegang kewenangan keuangan (L-13); bukan properti
            // publik Livewire, jadi tidak ikut diserialisasi ke browser. null = tidak ditampilkan.
            'webhookHealth' => Gate::allows('keuangan.lihat') ? MidtransWebhookHealth::snapshot() : null,
        ]);
    }
}
