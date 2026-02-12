<?php

namespace App\Livewire\Payment;

use Livewire\Component;
use Livewire\Attributes\Layout;
use App\Models\Transaction;
use Illuminate\Support\Carbon;

class Show extends Component
{
    public Transaction $transaction;
    public $expiryTime;

    public function mount(Transaction $transaction)
    {
        $this->transaction = $transaction;
        // Set expiry time to 24 hours after transaction creation
        $this->expiryTime = $transaction->created_at->addHours(24);
    }

    #[Layout('layouts.symposium')]
    public function render()
    {
        return view('livewire.payment.show');
    }

    public function regenerateToken()
    {
        // Regenerate Snap Token
        $params = [
            'transaction_details' => [
                'order_id' => $this->transaction->code,
                'gross_amount' => (int) $this->transaction->amount,
            ],
            'customer_details' => [
                'first_name' => $this->transaction->user->name,
                'email' => $this->transaction->user->email,
            ],
            // Item details could be added here if needed, but simple transaction is fine
        ];

        try {
            \Midtrans\Config::$serverKey = config('services.midtrans.server_key');
            \Midtrans\Config::$isProduction = config('services.midtrans.is_production');
            \Midtrans\Config::$isSanitized = true;
            \Midtrans\Config::$is3ds = true;

            $snapToken = \Midtrans\Snap::getSnapToken($params);
            $this->transaction->update(['snap_token' => $snapToken]);

            $this->dispatch('token-regenerated', token: $snapToken);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Midtrans Token Error: ' . $e->getMessage());
            $this->dispatch('token-regeneration-failed', message: $e->getMessage());
            session()->flash('error', 'Gagal memuat ulang pembayaran: ' . $e->getMessage());
        }
    }
}
