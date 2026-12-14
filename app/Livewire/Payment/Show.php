<?php

namespace App\Livewire\Payment;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use App\Exceptions\CheckoutException;
use App\Models\Transaction;
use App\Services\MidtransConfigCheck;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class Show extends Component
{
    #[Locked]
    public Transaction $transaction;
    public $expiryTime;

    public function mount(Transaction $transaction)
    {
        Gate::authorize('view', $transaction);

        $this->transaction = $transaction;
        // Set expiry time to 24 hours after transaction creation
        $this->expiryTime = $transaction->created_at->addHours(24);
    }

    // Dicek ulang di setiap request lanjutan, bukan hanya saat halaman dimuat.
    public function hydrate(): void
    {
        Gate::authorize('view', $this->transaction);
    }

    #[Layout('layouts.symposium')]
    public function render()
    {
        return view('livewire.payment.show');
    }

    public function regenerateToken()
    {
        // Transaksi yang sudah lunas/gagal/kedaluwarsa tidak boleh dibuatkan token bayar baru.
        if ($this->transaction->status !== 'pending') {
            $this->dispatch('token-regeneration-failed', message: 'Transaksi ini tidak lagi menunggu pembayaran.');

            return;
        }

        // D3: sedang ditinjau admin (uang mungkin sudah masuk): jangan beri kesempatan membayar lagi.
        if ($this->transaction->fresh()?->needs_review_at) {
            $this->dispatch('token-regeneration-failed', message: 'Pembayaran Anda sedang ditinjau. Mohon jangan membayar ulang; hubungi admin bila perlu.');

            return;
        }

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

        // Konfigurasi Midtrans salah (diperiksa tepat sebelum memanggil gateway, bukan di awal metode, supaya tidak
        // berebut baris dengan penjaga status di atas): pesan jelas ke pembeli (rinciannya di log, kata kunci midtrans.config_invalid)
        // dan jangan menembak gateway yang pasti menolak.
        try {
            app(MidtransConfigCheck::class)->assertUsable('payment.regenerate_token');
        } catch (CheckoutException $e) {
            $this->dispatch('token-regeneration-failed', message: $e->getMessage());
            session()->flash('error', $e->getMessage());

            return;
        }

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
            // Pesan SDK Midtrans memuat isi respons gateway; ke browser hanya pesan umum (detail ada di log).
            $this->dispatch('token-regeneration-failed', message: 'Gagal memuat ulang pembayaran. Silakan coba lagi.');
            session()->flash('error', 'Gagal memuat ulang pembayaran. Silakan coba lagi.');
        }
    }
}
