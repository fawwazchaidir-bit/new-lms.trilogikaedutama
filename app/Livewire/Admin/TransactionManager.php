<?php

namespace App\Livewire\Admin;

use App\Models\Transaction;
use App\Models\Enrollment;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Illuminate\Support\Facades\Log;

class TransactionManager extends Component
{
    use WithPagination;
    use RequiresAdmin;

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
        $transaction->status = $this->newStatus;
        $transaction->save();

        // If manually marked as paid/success, enroll the user
        if (in_array($this->newStatus, ['success', 'paid']) && !in_array($oldStatus, ['success', 'paid'])) {
            $this->enrollUser($transaction);
        }

        Log::info("Transaction {$transaction->code} status manually changed from {$oldStatus} to {$this->newStatus}" .
            ($this->statusNote ? " | Note: {$this->statusNote}" : ''));

        session()->flash('success', "Status transaksi {$transaction->code} berhasil diubah menjadi " . strtoupper($this->newStatus) . ".");
        $this->closeStatusModal();
    }

    /**
     * Enroll user after manual success
     */
    private function enrollUser(Transaction $transaction)
    {
        $user = $transaction->user;

        if ($transaction->bundle_id && $transaction->bundle) {
            foreach ($transaction->bundle->courses as $course) {
                Enrollment::firstOrCreate([
                    'user_id' => $user->id,
                    'course_id' => $course->id,
                ], [
                    'enrolled_at' => now(),
                ]);
            }
        } elseif ($transaction->course_id) {
            Enrollment::firstOrCreate([
                'user_id' => $user->id,
                'course_id' => $transaction->course_id,
            ], [
                'enrolled_at' => now(),
            ]);
        }

        // Record promo code usage if applicable
        if ($transaction->promo_code_id && $transaction->promoCode) {
            $transaction->promoCode->incrementUsage();
        }
    }

    /**
     * Sync status with Midtrans for a specific transaction
     */
    public function syncMidtrans($id)
    {
        $transaction = Transaction::find($id);
        if (!$transaction || !$transaction->code) {
            session()->flash('error', 'Transaksi tidak valid.');
            return;
        }

        try {
            \Midtrans\Config::$serverKey = config('services.midtrans.server_key');
            \Midtrans\Config::$isProduction = config('services.midtrans.is_production');

            $status = \Midtrans\Transaction::status($transaction->code);

            $oldStatus = $transaction->status;
            $midtransStatus = $status->transaction_status ?? null;

            $newStatus = match ($midtransStatus) {
                'capture', 'settlement' => 'success',
                'pending', 'authorize' => 'pending',
                'deny', 'cancel' => 'cancelled',
                'expire' => 'expired',
                'failure' => 'failed',
                default => $transaction->status,
            };

            $transaction->status = $newStatus;
            $transaction->payment_type = $status->payment_type ?? $transaction->payment_type;
            $transaction->raw_response = json_decode(json_encode($status), true);
            $transaction->save();

            // Auto-enroll if newly successful
            if (in_array($newStatus, ['success', 'paid']) && !in_array($oldStatus, ['success', 'paid'])) {
                $this->enrollUser($transaction);
            }

            if ($oldStatus !== $newStatus) {
                session()->flash('success', "Status transaksi {$transaction->code} di-sinkronisasi: {$oldStatus} → {$newStatus}");
            } else {
                session()->flash('info', "Status transaksi {$transaction->code} sudah sinkron ({$newStatus}).");
            }
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();

            // Handle Midtrans 404 — transaction not found (common for old/expired sandbox transactions)
            if (str_contains($errorMsg, '404') || str_contains($errorMsg, "doesn't exist")) {
                $oldStatus = $transaction->status;

                // Auto-mark as expired if still pending
                if (in_array($oldStatus, ['pending'])) {
                    $transaction->status = 'expired';
                    $transaction->save();
                    session()->flash('warning', "Transaksi {$transaction->code} tidak ditemukan di Midtrans (kemungkinan sudah expired). Status diubah: {$oldStatus} → expired");
                } else {
                    session()->flash('warning', "Transaksi {$transaction->code} tidak ditemukan di Midtrans. Kemungkinan transaksi sudah lama expired atau belum pernah diproses di payment gateway. Status lokal tetap: {$oldStatus}");
                }

                Log::warning("Midtrans 404 for {$transaction->code}: transaction not found on Midtrans. Local status: {$oldStatus}");
                return;
            }

            Log::error('Midtrans sync failed for ' . $transaction->code . ': ' . $errorMsg);
            session()->flash('error', 'Gagal sinkronisasi Midtrans: ' . $errorMsg);
        }
    }

    /**
     * Delete a transaction (only pending/expired/failed/cancelled)
     */
    public function deleteTransaction($id)
    {
        $transaction = Transaction::find($id);
        if (!$transaction) return;

        if ($transaction->status === 'success') {
            session()->flash('error', 'Transaksi yang berhasil tidak dapat dihapus.');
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
            'success' => Transaction::whereIn('status', ['success', 'paid'])->count(),
            'expired' => Transaction::where('status', 'expired')->count(),
            'failed' => Transaction::whereIn('status', ['failed', 'cancelled'])->count(),
            'revenue' => Transaction::whereIn('status', ['success', 'paid'])->sum('amount'),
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
        if ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        // Date filters
        if ($this->dateFrom) {
            $query->whereDate('created_at', '>=', $this->dateFrom);
        }
        if ($this->dateTo) {
            $query->whereDate('created_at', '<=', $this->dateTo);
        }

        $transactions = $query->latest()->paginate(15);

        $selectedTransaction = $this->selectedTransactionId
            ? Transaction::with(['user', 'course', 'bundle.courses', 'promoCode'])->find($this->selectedTransactionId)
            : null;

        return view('livewire.admin.transaction-manager', [
            'transactions' => $transactions,
            'stats' => $this->stats,
            'selectedTransaction' => $selectedTransaction,
        ]);
    }
}
