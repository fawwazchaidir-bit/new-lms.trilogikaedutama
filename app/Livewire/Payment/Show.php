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

    #[Layout('layouts.program-livewire')]
    public function render()
    {
        return view('livewire.payment.show');
    }

    /**
     * Paket E (E1, layar 3): simpan metode pilihan pembeli (qris|va|card) untuk laporan dan event AddPaymentInfo.
     * Tidak memanggil gateway. Metode tak dikenal diabaikan.
     */
    public function rememberMethod(?string $method = null): void
    {
        if ($method !== null && $this->transaction->status === 'pending' && is_array(config("checkout.methods.{$method}"))) {
            $this->transaction->update(['selected_method' => $method]);
        }
    }

    /**
     * Paket E (E1, item K3): persetujuan "e-learning mandiri" untuk pembeli yang transaksinya belum mencatatnya
     * (pengguna login dan bundle; tamu sudah mencentang di layar 1). Dicatat SEKALI di transactions.elearning_ack_at,
     * lalu token diberikan: token yang sudah ada TIDAK ikut tertanam di halaman sebelum persetujuan (lihat view).
     *
     * Ini catatan persetujuan (bukti bila ada sengketa), bukan batas keamanan: regenerateToken() tetap bisa dipanggil
     * langsung dan test D11 memanggilnya tanpa persetujuan.
     */
    public function acknowledgeAndPay(?string $method = null, bool $ack = false)
    {
        if ($this->transaction->status !== 'pending') {
            $this->dispatch('token-regeneration-failed', message: 'Transaksi ini tidak lagi menunggu pembayaran.');

            return;
        }

        if ($this->transaction->fresh()?->needs_review_at) {
            $this->dispatch('token-regeneration-failed', message: 'Pembayaran Anda sedang ditinjau. Mohon jangan membayar ulang; hubungi admin bila perlu.');

            return;
        }

        if (! $this->transaction->elearning_ack_at) {
            if (! $ack) {
                $this->dispatch('token-regeneration-failed', message: 'Centang pernyataan e-learning mandiri untuk melanjutkan.');

                return;
            }

            $this->transaction->update(['elearning_ack_at' => now()]);
        }

        $this->rememberMethod($method);

        if ($token = $this->transaction->snap_token) {
            $this->dispatch('token-regenerated', token: $token);

            return;
        }

        $this->regenerateToken($method);
    }

    /**
     * Minta token Snap. $method (E1): bila config checkout.carry_method_to_snap menyala dan metodenya dikenal, token
     * dibatasi ke kanalnya lewat `enabled_payments`; selain itu Snap menampilkan semua metode (perilaku lama).
     */
    public function regenerateToken(?string $method = null)
    {
        $this->rememberMethod($method);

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

        // Paket E (E1): kanal pilihan pembeli (null bila fitur mati atau metode tidak dikenal).
        if ($enabled = app(\App\Services\CheckoutService::class)->enabledPaymentsFor($method)) {
            $params['enabled_payments'] = $enabled;
        }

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
            // Lewat seam CheckoutService::requestSnapToken (yang menyetel konfigurasi SDK di konstruktornya), sama dengan
            // jalur token lain dan bisa diganti di tes.
            $snapToken = app(\App\Services\CheckoutService::class)->requestSnapToken($params);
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
