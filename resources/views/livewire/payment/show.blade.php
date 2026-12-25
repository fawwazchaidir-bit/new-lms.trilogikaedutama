{{--
    Paket E (E1): layar 3 Desain D "Pembayaran". Tetap memakai Midtrans Snap sebagai satu-satunya jalur bayar.
    Dipertahankan dari tampilan lama (dijaga tes): #pay-button hanya bila bisa dibayar, blok "sedang ditinjau" untuk
    transaksi bertanda perlu tinjauan, dan tombol "Selesaikan Transaksi" untuk transaksi Rp 0 (promo 100%).
--}}
@php
    $item = $transaction->bundle_id ? $transaction->bundle : $transaction->course;
    $payable = ! $transaction->needs_review_at && $transaction->amount > 0;
    $page = $transaction->course ? \App\Support\ProgramPage::forCourse($transaction->course) : null;
    // L-4: aturan masa akses untuk syarat pembelian dan ringkasan bundle (hanya bila access_duration_days terisi).
    $accessRule = $transaction->bundle_id
        ? \App\Support\ProgramClaims::accessRuleForCourses($transaction->bundle?->courses ?? [])
        : \App\Support\ProgramClaims::accessRule($transaction->course);
    $user = $transaction->user;
    $carry = (bool) config('checkout.carry_method_to_snap');
    // Metode yang bisa dipakai untuk nominal ini (gerai/paylater punya batas nominal); kosong = pilihan disembunyikan.
    $methods = $carry ? app(\App\Services\CheckoutService::class)->availableMethods((int) round($transaction->amount)) : [];
    $amount = (int) round($transaction->amount);
    // Paket E (E2/E3): AddPaymentInfo memakai nilai setelah promo; Lead (flash dari checkout) dipicu sekali di halaman ini.
    $tracking = \App\Support\TrackingContext::current();
    $tracking->product($transaction->bundle_id ?: $transaction->course_id, (string) ($item?->title ?? 'Pembelian'), $amount);
    if ($flashLead = session('track.lead')) {
        $tracking->lead((string) $flashLead['event_id'], (int) $flashLead['value']);
    }
    $snapJsUrl = config('services.midtrans.is_production') ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js';
@endphp

<div class="max-w-[1100px] mx-auto px-4 lg:px-6 pt-5 pb-28 lg:py-10 flex flex-col lg:flex-row lg:items-start gap-5 lg:gap-10" data-payment-page>

    {{-- Ringkasan pesanan (kanan pada desktop): kode promo di dalamnya. --}}
    <div class="lg:order-2 lg:w-[380px] lg:shrink-0 lg:sticky lg:top-6">
        @if ($page)
            <x-checkout.summary :page="$page" :total="$amount">
                @if (! $transaction->needs_review_at && ! $transaction->bundle_id)
                    <div class="mt-4 pt-3 border-t border-line" id="promo-box">
                        @if ($transaction->promo_code_id)
                            <div class="flex items-center justify-between gap-2 text-[14px]">
                                <span class="font-bold text-emerald-700">Kode {{ $transaction->promoCode->code }} (diskon {{ $transaction->promoCode->discount_label }})</span>
                                <button type="button" id="promo-remove" class="min-h-[44px] px-2 text-[13px] text-red-600 underline">Hapus</button>
                            </div>
                        @else
                            <label for="promo-input" class="block text-[13px] font-bold text-ink mb-1.5">Kode promo</label>
                            <div class="flex gap-2">
                                <input id="promo-input" type="text" placeholder="Kode promo" autocomplete="off"
                                    class="flex-1 min-w-0 min-h-[44px] px-3 rounded-xl border border-line text-[15px] uppercase focus:border-primary focus:ring-4 focus:ring-primary/15 outline-none">
                                <button type="button" id="promo-apply" class="min-h-[44px] px-4 rounded-xl border-2 border-primary text-primary font-bold text-[14px] hover:bg-primary-tint">Pakai</button>
                            </div>
                        @endif
                        <p id="promo-message" class="text-[13px] mt-1.5 hidden" role="status"></p>
                    </div>
                @endif
            </x-checkout.summary>
        @else
            {{-- Transaksi bundle --}}
            <aside class="bg-white rounded-2xl border border-line p-4 lg:p-5" aria-label="Ringkasan pesanan">
                <div class="text-[12px] font-extrabold tracking-[0.14em] text-muted mb-3">RINGKASAN PESANAN</div>
                <div class="font-extrabold text-ink">{{ $item?->title ?? 'Pembelian bundle' }}</div>
                <span class="inline-block mt-1 text-[12px] font-bold bg-primary-tint text-primary px-2 py-0.5 rounded-full">Bundle E-Learning Mandiri</span>
                <div class="mt-4 pt-3 border-t border-line flex items-baseline justify-between">
                    <span class="text-[14px] text-muted font-semibold">Total</span>
                    <span class="text-[24px] font-extrabold text-ink" data-summary-total>{{ \App\Support\ProgramClaims::rupiah($amount) }}</span>
                </div>
                @if ($accessRule)
                    <p class="mt-3 text-[12px] leading-relaxed text-muted font-semibold" data-access-rule>{{ $accessRule }}.</p>
                @endif
            </aside>
        @endif
    </div>

    <div class="flex-1 min-w-0 lg:order-1" x-data="paymentTimer('{{ $expiryTime->toIso8601String() }}')">
        <h1 class="text-[26px] lg:text-[32px] leading-tight font-extrabold text-ink mb-4">Pembayaran</h1>

        @if (session('success'))
            <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-[14px] p-3.5" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-[14px] p-3.5" role="alert">{{ session('error') }}</div>
        @endif

        {{-- Peserta --}}
        <div class="rounded-2xl border border-line p-4 mb-5 flex items-start justify-between gap-3" data-participant>
            <div class="min-w-0 text-[14px]">
                <div class="text-[12px] font-extrabold tracking-[0.14em] text-muted mb-1">PESERTA</div>
                <div class="font-extrabold text-ink text-[16px]">{{ $user->name }}</div>
                <div class="text-muted break-all">{{ $user->email }}@if ($user->phone) · {{ \App\Support\PhoneNumber::display($user->phone) }}@endif</div>
            </div>
            @if ($transaction->course)
                <a href="{{ route('checkout.show', $transaction->course->slug) }}" class="min-h-[44px] inline-flex items-center text-primary font-bold text-[14px] underline shrink-0">Ubah</a>
            @endif
        </div>

        <div class="text-[13px] text-muted mb-4">No. transaksi <span class="font-mono font-bold text-ink">{{ $transaction->code }}</span> ·
            Sisa waktu <span class="font-bold text-ink" x-text="timeLeft">…</span></div>

        @if ($transaction->needs_review_at)
            <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl text-[14px] text-amber-800">
                <p class="font-bold mb-1">Pembayaran Anda sedang ditinjau</p>
                <p>Kami menerima pembayaran untuk transaksi ini dan tim kami sedang memeriksanya. Mohon <strong>jangan membayar ulang</strong>. Bila ada pertanyaan, hubungi admin dengan menyebut nomor transaksi di atas.</p>
            </div>
        @elseif ($transaction->amount <= 0)
            <p class="text-[14px] text-muted mb-4">Transaksi ini gratis. Klik tombol di bawah untuk menyelesaikan proses.</p>
            @unless ($transaction->elearning_ack_at)
                <div class="mb-4" data-ack-block>
                    <label class="flex gap-3 items-start cursor-pointer min-h-[44px]">
                        <input type="checkbox" wire:model="ack" class="mt-0.5 w-6 h-6 shrink-0 rounded border-line text-primary focus:ring-primary/30" data-elearning-ack>
                        <span class="text-[14px] lg:text-[15px] text-body leading-snug">{{ config('checkout.elearning_ack_text') }}@if ($accessRule)<span class="block mt-1 text-[13px] text-muted" data-access-rule>{{ $accessRule }}.</span>@endif</span>
                    </label>
                    @error('ack') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                </div>
            @endunless
            <button type="button" wire:click="completeFree" data-complete-free
                class="w-full lg:w-auto min-h-[56px] lg:px-8 rounded-[14px] bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold text-[18px] flex items-center justify-center gap-2">
                <span>Selesaikan Transaksi</span>
            </button>
        @else
            {{-- Paket E (E7): "Dibayar oleh perusahaan / butuh invoice resmi?" Disimpan di transaksi saat Bayar diklik. --}}
            @php($inputC = 'w-full min-h-[48px] px-3.5 rounded-xl border border-line bg-white text-[16px] text-ink focus:border-primary focus:ring-4 focus:ring-primary/15 outline-none')
            @if (\App\Support\CompanyBilling::available())
            <details class="mb-5 rounded-xl border border-line bg-soft-gray/40" data-company-fold @if ($invoice_requested || $errors->hasAny(['company_name', 'company_npwp', 'company_address', 'billing_email'])) open @endif>
                <summary class="list-none [&::-webkit-details-marker]:hidden cursor-pointer min-h-[48px] px-4 py-2.5 flex items-center justify-between gap-2 font-bold text-ink text-[15px]">
                    Dibayar oleh perusahaan / butuh invoice resmi?
                    <span aria-hidden="true" class="text-primary text-[13px] font-extrabold">Isi data</span>
                </summary>
                <div class="px-4 pb-4 pt-1 space-y-4 border-t border-line">
                    <label class="flex gap-3 items-start cursor-pointer min-h-[44px] pt-3">
                        <input type="checkbox" wire:model="invoice_requested" class="mt-0.5 w-6 h-6 shrink-0 rounded border-line text-primary focus:ring-primary/30" data-invoice-toggle>
                        <span class="text-[14px] lg:text-[15px] text-body leading-snug">Ya, saya butuh invoice resmi atas nama perusahaan. Invoice dikirim tim finance maks. 1×24 jam kerja setelah pembayaran.</span>
                    </label>
                    <div>
                        <label for="company_name" class="block text-[14px] font-bold text-ink mb-1.5">Nama perusahaan</label>
                        <input id="company_name" type="text" wire:model="company_name" maxlength="160" autocomplete="organization" class="{{ $inputC }}">
                        @error('company_name') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="company_npwp" class="block text-[14px] font-bold text-ink mb-1.5">NPWP</label>
                        <input id="company_npwp" type="text" inputmode="numeric" wire:model="company_npwp" maxlength="40" placeholder="15 atau 16 digit" class="{{ $inputC }}">
                        <p class="text-[12px] text-muted mt-1">Boleh memakai titik dan strip.</p>
                        @error('company_npwp') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="company_address" class="block text-[14px] font-bold text-ink mb-1.5">Alamat perusahaan</label>
                        <textarea id="company_address" rows="3" wire:model="company_address" maxlength="500" class="{{ $inputC }} py-2.5"></textarea>
                        @error('company_address') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="billing_email" class="block text-[14px] font-bold text-ink mb-1.5">Email penagihan (opsional)</label>
                        <input id="billing_email" type="email" wire:model="billing_email" maxlength="255" autocomplete="off" placeholder="Kosong = email akun Anda" class="{{ $inputC }}">
                        @error('billing_email') <p class="text-red-600 text-[13px] mt-1" role="alert">{{ $message }}</p> @enderror
                    </div>
                </div>
            </details>
            @endif

            @if ($carry && $methods !== [])
                {{-- Metode dibawa ke Snap (config checkout.carry_method_to_snap): pembeli tidak memilih dua kali. --}}
                <fieldset class="mb-5" data-method-picker>
                    <legend class="text-[16px] font-extrabold text-ink mb-3">Pilih metode pembayaran</legend>
                    <div class="space-y-2.5">
                        @foreach ($methods as $key => $method)
                            <label class="flex gap-3 items-start p-3.5 rounded-xl border-2 border-line has-[:checked]:border-primary has-[:checked]:bg-soft-rose-2 cursor-pointer min-h-[56px]">
                                <input type="radio" name="payment_method" value="{{ $key }}" class="mt-1 w-5 h-5 text-primary focus:ring-primary/30" @checked($transaction->selected_method === $key || (! $transaction->selected_method && $loop->first))>
                                <span>
                                    <span class="block font-extrabold text-ink text-[16px]">{{ $method['label'] }}</span>
                                    <span class="block text-[13px] text-muted">{{ $method['hint'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @else
                <p class="text-[14px] text-muted mb-4">Klik <strong>Bayar</strong> lalu pilih metode pembayaran (QRIS, Virtual Account, e-wallet, atau kartu) di jendela Midtrans.</p>
            @endif

            @unless ($transaction->elearning_ack_at)
                {{-- Persetujuan e-learning (item K3): pengguna login dan bundle mencentang di sini, sekali per transaksi. --}}
                <div class="mb-5" data-ack-block>
                    <label class="flex gap-3 items-start cursor-pointer min-h-[44px]">
                        <input type="checkbox" id="ack-checkbox" class="mt-0.5 w-6 h-6 shrink-0 rounded border-line text-primary focus:ring-primary/30" data-elearning-ack>
                        <span class="text-[14px] lg:text-[15px] text-body leading-snug">{{ config('checkout.elearning_ack_text') }}@if ($accessRule)<span class="block mt-1 text-[13px] text-muted" data-access-rule>{{ $accessRule }}.</span>@endif</span>
                    </label>
                    <p id="ack-error" class="hidden text-red-600 text-[13px] mt-1" role="alert">Centang pernyataan di atas untuk melanjutkan.</p>
                </div>
            @endunless

            <div data-sticky-cta class="fixed inset-x-0 bottom-0 z-30 bg-white border-t border-line p-3 pb-[calc(12px+env(safe-area-inset-bottom))] lg:static lg:z-auto lg:border-0 lg:bg-transparent lg:p-0">
                <button id="pay-button" type="button"
                    class="w-full lg:w-auto min-h-[56px] lg:px-10 rounded-[14px] bg-cta hover:bg-cta-dark text-white font-extrabold text-[18px] lg:text-[19px] flex items-center justify-center gap-2.5 disabled:opacity-60">
                    <span id="pay-button-text">Bayar {{ \App\Support\ProgramClaims::rupiah($amount) }} <span aria-hidden="true">→</span></span>
                    <svg id="pay-loader" class="animate-spin h-5 w-5 text-white hidden" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                </button>
            </div>
            <p class="mt-3 text-[12px] text-muted lg:max-w-[480px]">Pembayaran diproses aman oleh Midtrans. Data kartu tidak disimpan di LMS.</p>
        @endif
    </div>
</div>

@push('scripts')
    <script src="{{ $snapJsUrl }}" data-client-key="{{ config('services.midtrans.client_key') }}"></script>
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('paymentTimer', (expiryTime) => ({
                expiryDate: new Date(expiryTime).getTime(),
                timeLeft: '',
                timer: null,
                init() { this.updateTimer(); this.timer = setInterval(() => this.updateTimer(), 1000); },
                updateTimer() {
                    const distance = this.expiryDate - Date.now();
                    if (distance < 0) { clearInterval(this.timer); this.timeLeft = 'kedaluwarsa'; return; }
                    const h = Math.floor(distance / 3600000), m = Math.floor((distance % 3600000) / 60000), s = Math.floor((distance % 60000) / 1000);
                    this.timeLeft = `${h}j ${m}m ${s}d`;
                },
            }));
        });

        // ---- Kode promo (endpoint lama: promo.validate / promo.remove) ----
        (function () {
            const csrf = '{{ csrf_token() }}';
            const code = '{{ $transaction->code }}';
            const msg = document.getElementById('promo-message');
            const show = (text, ok) => { if (!msg) return; msg.textContent = text; msg.className = 'text-[13px] mt-1.5 ' + (ok ? 'text-emerald-700' : 'text-red-600'); };
            const call = async (url, body) => {
                const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, body: JSON.stringify(body) });
                return r.json();
            };
            const go = (data) => { window.location.href = data.new_transaction_code ? '{{ url('/payment') }}/' + data.new_transaction_code : window.location.href; };

            document.getElementById('promo-apply')?.addEventListener('click', async () => {
                const value = document.getElementById('promo-input').value.trim();
                if (!value) return;
                try { const d = await call('{{ route('promo.validate') }}', { code: value, transaction_code: code }); show(d.message, d.success); if (d.success) go(d); }
                catch (e) { show('Terjadi kesalahan. Silakan coba lagi.', false); }
            });
            document.getElementById('promo-remove')?.addEventListener('click', async () => {
                try { const d = await call('{{ route('promo.remove') }}', { transaction_code: code }); if (d.success) go(d); else show(d.message, false); }
                catch (e) { show('Terjadi kesalahan. Silakan coba lagi.', false); }
            });
        })();

        // ---- Midtrans Snap ----
        const payButton = document.getElementById('pay-button');
        const payButtonText = document.getElementById('pay-button-text');
        const payLoader = document.getElementById('pay-loader');
        const needsAck = {{ $transaction->elearning_ack_at ? 'false' : 'true' }};
        let currentToken = null; // token yang sudah dibuka di Snap: klik Bayar berikutnya memakai ulang, tanpa meminta token baru
        const chosenMethod = () => document.querySelector('input[name="payment_method"]:checked')?.value ?? null;
        const resetButton = () => { if (!payButton) return; payButton.disabled = false; payButtonText.classList.remove('hidden'); payLoader.classList.add('hidden'); };

        if (payButton) {
            payButton.addEventListener('click', async function () {
                payButton.disabled = true;
                payButtonText.classList.add('hidden');
                payLoader.classList.remove('hidden');

                const method = chosenMethod();

                // Paket E (E7): simpan data perusahaan (atau hapus bila centang dilepas) SEBELUM Snap dibuka. Gagal validasi =
                // bagian lipat dibuka menampilkan galatnya dan pembayaran tidak dilanjutkan.
                const companyFold = document.querySelector('[data-company-fold]');
                if (companyFold) {
                    // Jaringan putus saat menyimpan: tombol dikembalikan (bukan berputar selamanya) dan pembayaran tidak dilanjutkan.
                    let saved = false;
                    try { saved = await @this.saveCompany(); } catch (error) {
                        alert('Data perusahaan belum tersimpan. Periksa koneksi internet Anda, lalu coba lagi.');
                        resetButton();
                        return;
                    }
                    if (!saved) { companyFold.open = true; companyFold.scrollIntoView({ behavior: 'smooth', block: 'center' }); resetButton(); return; }
                }

                if (currentToken) { startSnap(currentToken); return; }

                // Belum ada persetujuan e-learning: tokennya TIDAK tertanam di halaman; server memberikannya setelah dicatat.
                if (needsAck) {
                    const box = document.getElementById('ack-checkbox');
                    if (!box.checked) {
                        document.getElementById('ack-error').classList.remove('hidden');
                        resetButton();
                        return;
                    }
                    document.getElementById('ack-error').classList.add('hidden');
                    @this.acknowledgeAndPay(method, true);
                    return;
                }

                // Token hanya tertanam setelah persetujuan e-learning tercatat (sebelumnya server yang memberikannya).
                const snapToken = '{{ $transaction->elearning_ack_at ? $transaction->snap_token : '' }}';

                if (!snapToken) { @this.regenerateToken(method); return; }

                // Token sudah ada (mis. promo dipasang): Snap menampilkan semua metode; metode pilihan tetap dicatat.
                if (method) { @this.rememberMethod(method); }
                startSnap(snapToken);
            });
        }

        document.addEventListener('livewire:initialized', () => {
            @this.on('token-regenerated', (event) => startSnap(event.token));
            @this.on('token-regeneration-failed', (event) => { alert('Gagal memuat pembayaran: ' + event.message); resetButton(); });
        });

        // Audit E2-1: AddPaymentInfo dipicu saat jendela Snap benar-benar dibuka (bukan saat tombol diklik tetapi ditolak
        // karena belum dicentang atau token gagal), sekali per halaman.
        let addPaymentInfoSent = false;
        const trackAddPaymentInfo = () => {
            if (addPaymentInfoSent) return;
            addPaymentInfoSent = true;
            window.dispatchEvent(new CustomEvent('program:track', { detail: { event: 'add_payment_info', source: 'payment' } }));
        };

        function startSnap(token) {
            resetButton();
            currentToken = token;
            if (typeof snap === 'undefined') { alert('Sistem pembayaran belum siap. Silakan refresh halaman.'); return; }
            trackAddPaymentInfo();
            snap.pay(token, {
                onSuccess: function () { window.location.href = "{{ route('checkout.success', $transaction->code) }}"; },
                // Paket E (E16): bank transfer (VA) dan Mandiri Bill -> layar 4 "Menunggu pembayaran" (nomor VA, jumlah, batas waktu,
                // instruksi). Metode lain yang pending (gerai, dsb.) tetap memakai perilaku lama.
                onPending: function (result) {
                    const type = result && result.payment_type;
                    if (type === 'bank_transfer' || type === 'echannel') { window.location.href = "{{ route('checkout.waiting', $transaction->code) }}"; return; }
                    alert('Pembayaran dalam proses. Silakan selesaikan pembayaran sesuai instruksi yang diberikan.'); window.location.reload();
                },
                onError: function () { alert('Pembayaran gagal. Silakan coba lagi.'); },
                onClose: function () { /* ditutup tanpa pembayaran */ },
            });
        }
    </script>
@endpush
