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
                <!-- Item Info: Course or Bundle -->
                <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm border border-gray-100 dark:border-gray-700">
                    @if($transaction->bundle_id && $transaction->bundle)
                        {{-- Bundle Display --}}
                        <div class="flex gap-4">
                            <div class="w-24 h-24 rounded-lg overflow-hidden flex-shrink-0 bg-gradient-to-br from-indigo-500 to-purple-600 flex items-center justify-center">
                                @if($transaction->bundle->thumbnail)
                                    <img src="{{ str_starts_with($transaction->bundle->thumbnail, 'http') ? $transaction->bundle->thumbnail : Storage::url($transaction->bundle->thumbnail) }}"
                                        alt="{{ $transaction->bundle->title }}" class="w-full h-full object-cover">
                                @else
                                    <svg class="w-10 h-10 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                                    </svg>
                                @endif
                            </div>
                            <div>
                                <span class="inline-block px-2 py-1 bg-purple-100 text-purple-700 text-xs rounded mb-2 font-bold">
                                    📦 Bundle
                                </span>
                                <h3 class="font-bold text-lg text-midnight-navy dark:text-white mb-1">
                                    {{ $transaction->bundle->title }}
                                </h3>
                                <p class="text-sm text-slate-blue dark:text-white/60">
                                    {{ $transaction->bundle->courses->count() }} kursus termasuk
                                </p>
                            </div>
                        </div>
                        {{-- List courses in bundle --}}
                        <div class="mt-4 border-t border-gray-100 pt-4">
                            <p class="text-xs font-bold text-gray-500 uppercase mb-2">Kursus yang termasuk:</p>
                            <div class="space-y-2">
                                @foreach($transaction->bundle->courses as $course)
                                    <div class="flex items-center gap-2 text-sm text-gray-700">
                                        <svg class="w-4 h-4 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                        </svg>
                                        {{ $course->title }}
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @else
                        {{-- Single Course Display --}}
                        <div class="flex gap-4">
                            <div class="w-24 h-24 rounded-lg overflow-hidden flex-shrink-0 bg-gray-100 dark:bg-gray-700">
                                @if($transaction->course->thumbnail)
                                    <img src="{{ str_starts_with($transaction->course->thumbnail, 'http') ? $transaction->course->thumbnail : Storage::url($transaction->course->thumbnail) }}"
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
                    @endif
                </div>

                <!-- Promo Code Section -->
                <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm border border-gray-100 dark:border-gray-700"
                    x-data="promoCode()">
                    <h3 class="font-bold text-midnight-navy dark:text-white mb-4 flex items-center gap-2">
                        <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"></path>
                        </svg>
                        Kode Promo
                    </h3>

                    @if($transaction->promo_code_id)
                        {{-- Applied promo --}}
                        <div class="flex items-center justify-between p-3 bg-emerald-50 border border-emerald-200 rounded-lg">
                            <div class="flex items-center gap-3">
                                <span class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center text-emerald-600">✓</span>
                                <div>
                                    <p class="font-bold text-emerald-700 text-sm">{{ $transaction->promoCode->code }}</p>
                                    <p class="text-xs text-emerald-600">Diskon {{ $transaction->promoCode->discount_label }}</p>
                                </div>
                            </div>
                            <button @click="removePromo()" :disabled="loading"
                                class="text-xs text-red-500 hover:text-red-700 font-medium transition-colors">
                                <span x-show="!loading">Hapus</span>
                                <span x-show="loading">...</span>
                            </button>
                        </div>
                    @else
                        {{-- Promo input --}}
                        <div class="flex gap-2">
                            <input type="text" x-model="code"
                                class="flex-1 px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none font-mono uppercase"
                                placeholder="Masukkan kode promo" @keydown.enter="applyPromo()">
                            <button @click="applyPromo()" :disabled="loading || !code"
                                class="px-5 py-3 bg-indigo-600 hover:bg-indigo-700 disabled:bg-gray-300 text-white font-semibold rounded-xl text-sm transition-all">
                                <span x-show="!loading">Terapkan</span>
                                <span x-show="loading" class="flex items-center gap-1">
                                    <svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                    </svg>
                                </span>
                            </button>
                        </div>
                    @endif

                    {{-- Messages --}}
                    <template x-if="message">
                        <div class="mt-3 p-3 rounded-lg text-sm"
                            :class="success ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200'">
                            <span x-text="message"></span>
                        </div>
                    </template>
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

                        @if($transaction->discount_amount > 0)
                            <div class="border-t border-gray-100 dark:border-gray-700 my-3"></div>
                            <div class="flex justify-between text-sm">
                                <span class="text-slate-blue dark:text-white/60">Harga Asli</span>
                                <span class="font-medium text-gray-500 line-through">Rp {{ number_format($transaction->original_amount, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-emerald-600 dark:text-emerald-400 font-medium">Diskon Promo</span>
                                <span class="font-medium text-emerald-600 dark:text-emerald-400">- Rp {{ number_format($transaction->discount_amount, 0, ',', '.') }}</span>
                            </div>
                        @endif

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

                    @if($transaction->needs_review_at)
                        <div class="p-4 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
                            <p class="font-bold mb-1">Pembayaran Anda sedang ditinjau</p>
                            <p>Kami menerima pembayaran untuk transaksi ini dan tim kami sedang memeriksanya. Mohon <strong>jangan membayar ulang</strong>. Bila ada pertanyaan, hubungi admin dengan menyebut nomor transaksi di atas.</p>
                        </div>
                    @elseif($transaction->amount <= 0)
                        <p class="text-sm text-slate-blue dark:text-white/60 mb-6">
                            Transaksi ini gratis. Klik tombol di bawah untuk menyelesaikan proses.
                        </p>
                        <form action="{{ route('checkout.success', $transaction->code) }}" method="GET">
                            <button type="submit"
                                class="w-full px-4 py-2.5 bg-gradient-to-r from-emerald-500 to-emerald-600 text-white font-semibold rounded-lg shadow-lg shadow-emerald-500/25 hover:shadow-emerald-500/40 transition-all flex items-center justify-center gap-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                   <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                                <span>Selesaikan Transaksi</span>
                            </button>
                        </form>
                    @else
                        <p class="text-sm text-slate-blue dark:text-white/60 mb-6">
                            Klik tombol di bawah ini untuk memilih metode pembayaran melalui Midtrans (Transfer Bank,
                            E-Wallet,
                            QRIS, dll).
                        </p>

                        <button id="pay-button"
                            class="w-full px-4 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-lg shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z">
                                </path>
                            </svg>
                            <span id="pay-button-text">Bayar Sekarang</span>
                            <svg id="pay-loader" class="animate-spin h-5 w-5 text-white hidden" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                        </button>

                        <div class="mt-4 flex items-center justify-center gap-2 opacity-50">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/5/5e/Visa_Inc._logo.svg/2560px-Visa_Inc._logo.svg.png"
                                class="h-4" alt="Visa">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/2/2a/Mastercard-logo.svg/1280px-Mastercard-logo.svg.png"
                                class="h-4" alt="Mastercard">
                            <span class="text-xs text-gray-500">Secured by Midtrans</span>
                        </div>
                    @endif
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

            Alpine.data('promoCode', () => ({
                code: '',
                loading: false,
                message: '',
                success: false,

                async applyPromo() {
                    if (!this.code.trim()) return;
                    this.loading = true;
                    this.message = '';

                    try {
                        const response = await fetch('{{ route("promo.validate") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({
                                code: this.code,
                                transaction_code: '{{ $transaction->code }}',
                            })
                        });

                        const data = await response.json();
                        this.success = data.success;
                        this.message = data.message;

                        if (data.success) {
                            if (data.new_transaction_code) {
                                window.location.href = '{{ url("/payment") }}/' + data.new_transaction_code;
                            } else {
                                setTimeout(() => window.location.reload(), 1000);
                            }
                        }
                    } catch (e) {
                        this.success = false;
                        this.message = 'Terjadi kesalahan. Silakan coba lagi.';
                    }

                    this.loading = false;
                },

                async removePromo() {
                    this.loading = true;
                    this.message = '';

                    try {
                        const response = await fetch('{{ route("promo.remove") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({
                                transaction_code: '{{ $transaction->code }}',
                            })
                        });

                        const data = await response.json();
                        if (data.success) {
                            if (data.new_transaction_code) {
                                window.location.href = '{{ url("/payment") }}/' + data.new_transaction_code;
                            } else {
                                window.location.reload();
                            }
                        } else {
                            this.message = data.message;
                            this.success = false;
                        }
                    } catch (e) {
                        this.message = 'Terjadi kesalahan. Silakan coba lagi.';
                        this.success = false;
                    }

                    this.loading = false;
                }
            }));
        });

        // Midtrans Snap Action
        const payButton = document.getElementById('pay-button');
        const payButtonText = document.getElementById('pay-button-text');
        const payLoader = document.getElementById('pay-loader');

        if (payButton) {
            payButton.addEventListener('click', function () {
                // Disable button and show loader
                payButton.disabled = true;
                payButtonText.classList.add('hidden');
                payLoader.classList.remove('hidden');

                let snapToken = '{{ $transaction->snap_token }}';

                if (!snapToken) {
                    console.log('Token missing, regenerating...');
                    @this.regenerateToken();
                    return;
                }

                startSnap(snapToken);
            });
        }

        // Listen for regenerated token
        document.addEventListener('livewire:initialized', () => {
            @this.on('token-regenerated', (event) => {
                console.log('Token regenerated:', event.token);
                startSnap(event.token);
            });

            @this.on('token-regeneration-failed', (event) => {
                console.error('Token regeneration failed:', event.message);
                alert('Gagal memuat pembayaran: ' + event.message);
                // Reset button state
                payButton.disabled = false;
                payButtonText.classList.remove('hidden');
                payLoader.classList.add('hidden');
            });
        });

        function startSnap(token) {
            // Re-enable button
            payButton.disabled = false;
            payButtonText.classList.remove('hidden');
            payLoader.classList.add('hidden');

            if (typeof snap === 'undefined') {
                alert('Sistem pembayaran belum siap. Silakan refresh halaman.');
                return;
            }

            console.log('Starting Snap with token:', token);
            snap.pay(token, {
                onSuccess: function (result) {
                    window.location.href = "{{ route('checkout.success', $transaction->code) }}";
                },
                onPending: function (result) {
                    alert('Pembayaran dalam proses. Silakan selesaikan pembayaran sesuai instruksi yang diberikan.');
                    window.location.reload();
                },
                onError: function (result) {
                    console.error('Payment error:', result);
                    alert('Pembayaran gagal. Silakan coba lagi.');
                },
                onClose: function () {
                    console.log('Popup ditutup tanpa pembayaran.');
                }
            });
        }
    </script>
@endpush