<div class="bg-gradient-to-br from-white to-blue-50 mx-auto pt-32 pb-12"
    x-data="paymentTimer('{{ $expiryTime->toIso8601String() }}')">
    <!-- Header -->
    <div class="container mx-auto px-7 max-w-[75rem]">
        <div class="mb-8">
            <a href="{{ url('/courses') }}" class="inline-flex items-center text-primary mb-4 hover:underline">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
                Kembali ke Courses
            </a><br>
            <h1 class="text-2xl pb-4 font-bold text-midnight-navy dark:text-white">Detail Pembayaran</h1>
            <p class="text-slate-blue dark:text-white/60">Selesaikan pembayaran Anda sebelum waktu habis</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Left Column: Payment Details -->
            <div class="lg:col-span-2 space-y-6">
                <!-- Course Info -->
                <div
                    class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm border border-gray-100 dark:border-gray-700">
                    <div class="flex gap-4">
                        <div class="w-24 h-24 rounded-lg overflow-hidden flex-shrink-0 bg-gray-100 dark:bg-gray-700">
                            @if($transaction->course->thumbnail)
                                <img src="{{ Storage::url($transaction->course->thumbnail) }}"
                                    alt="{{ $transaction->course->title }}" class="w-full h-full object-cover">
                            @endif
                        </div>
                        <div>
                            <span class="inline-block px-2 py-1 bg-primary/10 text-primary text-xs rounded mb-2">
                                {{ $transaction->course->category->name ?? 'Course' }}
                            </span>
                            <h3 class="font-bold text-lg text-midnight-navy dark:text-white mb-1">
                                {{ $transaction->course->title }}
                            </h3>
                            <p class="text-sm text-slate-blue dark:text-white/60">Oleh
                                {{ $transaction->course->instructor->name ?? 'Instructor' }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Payment Status -->
                <div
                    class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm border border-gray-100 dark:border-gray-700">
                    <h3 class="font-bold text-midnight-navy dark:text-white mb-4">Status Pembayaran</h3>

                    <div
                        class="flex items-center justify-between p-4 bg-orange-50 dark:bg-orange-900/10 border border-orange-100 dark:border-orange-900/30 rounded-lg mb-4">
                        <div class="flex items-center gap-3">
                            <div
                                class="w-10 h-10 rounded-full bg-orange-100 dark:bg-orange-900/30 flex items-center justify-center text-orange-600">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                            </div>
                            <div>
                                <p class="font-bold text-orange-700 dark:text-orange-400">Menunggu Pembayaran</p>
                                <p class="text-xs text-orange-600/80 dark:text-orange-400/80">Mohon selesaikan
                                    pembayaran
                                    sebelum batas waktu</p>
                            </div>
                        </div>
                        <div class="text-right">
                            <p class="text-xs text-slate-blue dark:text-white/60 mb-1">Batas Waktu</p>
                            <p class="font-mono font-bold text-lg text-orange-600 dark:text-orange-400"
                                x-text="timeLeft">
                            </p>
                        </div>
                    </div>

                    <!-- Payment Details -->
                    <div class="space-y-3">
                        <div class="flex justify-between text-sm">
                            <span class="text-slate-blue dark:text-white/60">No. Transaksi</span>
                            <span
                                class="font-mono font-medium text-midnight-navy dark:text-white">{{ $transaction->code }}</span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-slate-blue dark:text-white/60">Tanggal Pemesanan</span>
                            <span
                                class="font-medium text-midnight-navy dark:text-white">{{ $transaction->created_at->format('d M Y, H:i') }}</span>
                        </div>
                        <div class="border-t border-gray-100 dark:border-gray-700 my-3"></div>
                        <div class="flex justify-between items-center">
                            <span class="font-bold text-midnight-navy dark:text-white">Total Pembayaran</span>
                            <span class="text-2xl font-bold text-primary">Rp
                                {{ number_format($transaction->amount, 0, ',', '.') }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Action -->
            <div class="space-y-6">
                <div
                    class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm border border-gray-100 dark:border-gray-700 sticky top-24">
                    <h3 class="font-bold text-midnight-navy dark:text-white mb-4">Lakukan Pembayaran</h3>

                    <p class="text-sm text-slate-blue dark:text-white/60 mb-6">
                        Klik tombol di bawah ini untuk memilih metode pembayaran melalui Midtrans (Transfer Bank,
                        E-Wallet,
                        QRIS, dll).
                    </p>

                    {{-- <button id="pay-button"
                        class="w-full bg-green-600 text-black py-3 px-6 rounded-lg font-bold hover:bg-green-700 transition shadow-lg shadow-green-500/30 flex items-center justify-center gap-2">
                        --}}
                        <button id="pay-button"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-lg shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 transition-all flex items-center justify-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z">
                                </path>
                            </svg>
                            Bayar Sekarang
                        </button>

                        <div class="mt-4 flex items-center justify-center gap-2 opacity-50">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/5/5e/Visa_Inc._logo.svg/2560px-Visa_Inc._logo.svg.png"
                                class="h-4" alt="Visa">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/2/2a/Mastercard-logo.svg/1280px-Mastercard-logo.svg.png"
                                class="h-4" alt="Mastercard">
                            <span class="text-xs text-gray-500">Secured by Midtrans</span>
                        </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
    @php
        $snapJsUrl = config('services.midtrans.is_production')
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js';
    @endphp
    <script src="{{ $snapJsUrl }}" data-client-key="{{ config('services.midtrans.client_key') }}"></script>
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('paymentTimer', (expiryTime) => ({
                expiryDate: new Date(expiryTime).getTime(),
                timeLeft: '',
                timer: null,

                init() {
                    this.updateTimer();
                    this.timer = setInterval(() => {
                        this.updateTimer();
                    }, 1000);
                },

                updateTimer() {
                    const now = new Date().getTime();
                    const distance = this.expiryDate - now;

                    if (distance < 0) {
                        clearInterval(this.timer);
                        this.timeLeft = 'EXPIRED';
                        return;
                    }

                    const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                    const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                    const seconds = Math.floor((distance % (1000 * 60)) / 1000);

                    this.timeLeft = `${hours}h ${minutes}m ${seconds}s`;
                }
            }));
        });

        // Midtrans Snap Action
        const payButton = document.getElementById('pay-button');

        payButton.addEventListener('click', function () {
            let snapToken = '{{ $transaction->snap_token }}';

            if (!snapToken) {
                // If token logic is needed, call Livewire
                @this.regenerateToken();
                return;
            }

            startSnap(snapToken);
        });

        // Listen for regenerated token
        document.addEventListener('livewire:initialized', () => {
            @this.on('token-regenerated', (event) => {
                startSnap(event.token);
            });
        });

        function startSnap(token) {
            console.log('Starting Snap with token:', token);
            snap.pay(token, {
                onSuccess: function (result) {
                    // Pembayaran berhasil, redirect ke halaman sukses
                    window.location.href = "{{ route('checkout.success', $transaction->code) }}";
                },
                onPending: function (result) {
                    // Pembayaran pending (menunggu transfer bank/e-wallet)
                    // Tetap di halaman ini dan refresh untuk update status
                    alert('Pembayaran dalam proses. Silakan selesaikan pembayaran sesuai instruksi yang diberikan.');
                    window.location.reload();
                },
                onError: function (result) {
                    alert('Pembayaran gagal. Silakan coba lagi.');
                },
                onClose: function () {
                    // User menutup popup tanpa menyelesaikan pembayaran
                    // Tidak redirect, biarkan user tetap di halaman pembayaran
                    console.log('Popup ditutup tanpa pembayaran.');
                }
            });
        }
    </script>
@endpush