<?php

namespace App\Livewire\Payment;

use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use App\Exceptions\CheckoutException;
use App\Models\Transaction;
use App\Services\MidtransConfigCheck;
use App\Support\CompanyBilling;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class Show extends Component
{
    #[Locked]
    public Transaction $transaction;
    public $expiryTime;

    /** Audit E1-3: kotak centang persetujuan e-learning di jalur transaksi Rp 0. */
    public bool $ack = false;

    // Paket E (E7): data perusahaan untuk invoice resmi (disimpan di transaksi). Diisi dari transaksi saat dimuat.
    public bool $invoice_requested = false;
    public string $company_name = '';
    public string $company_npwp = '';
    public string $company_address = '';
    public string $billing_email = '';

    public function mount(Transaction $transaction)
    {
        Gate::authorize('view', $transaction);

        // Audit E2: persetujuan cookie yang ditarik dihormati pada transaksi pending yang dibuka lagi.
        \App\Support\Consent::sync($transaction);

        $this->transaction = $transaction;
        $this->invoice_requested = (bool) $transaction->invoice_requested;
        $this->company_name = (string) $transaction->company_name;
        $this->company_npwp = $transaction->company_npwp ? CompanyBilling::formatNpwp($transaction->company_npwp) : '';
        $this->company_address = (string) $transaction->company_address;
        $this->billing_email = (string) $transaction->billing_email;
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
     * Audit E1-3: persetujuan juga ditegakkan di server oleh regenerateToken() (lihat di sana), jadi memanggil
     * regenerateToken() langsung tidak lagi menghindarinya.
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
     * Paket E (E7): simpan data perusahaan (atau hapus bila centang dilepas). Dipanggil tombol Bayar SEBELUM Snap dibuka, supaya
     * data yang diisi tidak hilang bila pembeli langsung membayar. true = aman melanjutkan; validasi gagal = galat tampil di
     * bagian lipat dan pembayaran tidak dilanjutkan. Hanya untuk transaksi pending yang tidak sedang ditinjau.
     */
    public function saveCompany(): bool
    {
        $transaction = $this->transaction->fresh();

        if (! $transaction || $transaction->status !== 'pending' || $transaction->needs_review_at) {
            return true; // tidak ada yang bisa diubah; penjaga status di jalur pembayaran yang memutuskan
        }

        // Tanpa FINANCE_EMAIL bagian ini disembunyikan; panggilan dari halaman lama tidak mengubah apa pun (audit E7-1).
        if (! CompanyBilling::available()) {
            return true;
        }

        // Tanpa centang tidak ada aturan (Livewire menolak validate() dengan aturan kosong): isian cukup dikosongkan.
        if ($this->invoice_requested) {
            $this->validate(CompanyBilling::rules(true), CompanyBilling::messages());
        } else {
            $this->resetErrorBag();
        }

        $transaction->update(CompanyBilling::attributes($this->invoice_requested, [
            'company_name' => $this->company_name, 'company_npwp' => $this->company_npwp,
            'company_address' => $this->company_address, 'billing_email' => $this->billing_email,
        ]));

        $this->transaction = $transaction->fresh();

        return true;
    }

    /**
     * Audit E1-3: menyelesaikan transaksi Rp 0 (promo 100%) memerlukan persetujuan e-learning juga. Dicatat sekali, lalu
     * pembeli diarahkan ke halaman sukses yang melunasi transaksi.
     */
    public function completeFree()
    {
        $transaction = $this->transaction->fresh();

        if (! $transaction || $transaction->status !== 'pending' || (float) $transaction->amount > 0 || $transaction->needs_review_at) {
            session()->flash('error', 'Transaksi ini tidak bisa diselesaikan dari halaman ini.');

            return;
        }

        if (! $transaction->elearning_ack_at) {
            if (! $this->ack) {
                $this->addError('ack', 'Centang pernyataan di atas untuk melanjutkan.');

                return;
            }

            $transaction->update(['elearning_ack_at' => now()]);
        }

        return redirect()->route('checkout.success', $transaction->code);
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
        if ($enabled = app(\App\Services\CheckoutService::class)->enabledPaymentsFor($method, (int) $this->transaction->amount)) {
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

        // Audit E1-3: persetujuan e-learning wajib sebelum token bayar diberikan. Diperiksa TEPAT sebelum memanggil Midtrans,
        // setelah semua penjaga yang sudah ada (status, tinjauan, konfigurasi) supaya urutan dan pesan lama tidak berubah.
        // Bagi transaksi yang sudah punya token (mis. dibuat sebelum persetujuan dikumpulkan) token itu dipakai ulang, bukan
        // meminta token baru ke Midtrans untuk order yang sama.
        $fresh = $this->transaction->fresh();
        if (! $fresh?->elearning_ack_at) {
            $this->dispatch('token-regeneration-failed', message: 'Centang pernyataan e-learning mandiri untuk melanjutkan.');

            return;
        }

        if ($existing = $fresh->snap_token) {
            $this->dispatch('token-regenerated', token: $existing);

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
