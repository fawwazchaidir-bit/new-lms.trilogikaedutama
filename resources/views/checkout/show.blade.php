<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Checkout') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-xl rounded-2xl">
                <div class="p-8">
                    <!-- Course Info -->
                    <div class="flex items-start gap-6 mb-8 pb-8 border-b border-gray-100 dark:border-gray-700">
                        <div class="w-32 h-24 rounded-xl overflow-hidden bg-gradient-to-br from-indigo-500 to-purple-600 flex-shrink-0">
                            @if($course->thumbnail)
                                <img src="{{ Storage::url($course->thumbnail) }}" alt="{{ $course->title }}" class="w-full h-full object-cover">
                            @endif
                        </div>
                        <div class="flex-1">
                            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $course->title }}</h1>
                            <p class="text-gray-500 dark:text-gray-400 mt-1">{{ $course->category->name ?? 'Course' }}</p>
                        </div>
                    </div>

                    <!-- Order Summary -->
                    <div class="mb-8">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Ringkasan Pesanan</h3>
                        <div class="bg-gray-50 dark:bg-gray-700/50 rounded-xl p-6">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-gray-600 dark:text-gray-300">Harga Course</span>
                                <span class="font-semibold text-gray-900 dark:text-white">Rp {{ number_format($course->price, 0, ',', '.') }}</span>
                            </div>
                            <div class="flex items-center justify-between pt-3 border-t border-gray-200 dark:border-gray-600">
                                <span class="text-lg font-bold text-gray-900 dark:text-white">Total</span>
                                <span class="text-2xl font-bold text-indigo-600">Rp {{ number_format($transaction->amount, 0, ',', '.') }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Button -->
                    <button id="pay-button" class="w-full py-4 px-6 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-bold text-lg rounded-xl shadow-lg shadow-indigo-500/30 hover:shadow-indigo-500/50 transition-all flex items-center justify-center gap-3">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                        Bayar Sekarang
                    </button>

                    <p class="text-center text-sm text-gray-500 dark:text-gray-400 mt-4">
                        Pembayaran aman via Midtrans. Mendukung Gopay, OVO, kartu kredit, dan transfer bank.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Midtrans Snap JS -->
    @php
        $snapJsUrl = config('services.midtrans.is_production') 
            ? 'https://app.midtrans.com/snap/snap.js' 
            : 'https://app.sandbox.midtrans.com/snap/snap.js';
    @endphp
    <script src="{{ $snapJsUrl }}" data-client-key="{{ config('services.midtrans.client_key') }}"></script>
    <script>
        document.getElementById('pay-button').addEventListener('click', function () {
            snap.pay('{{ $snapToken }}', {
                onSuccess: function(result) {
                    window.location.href = '{{ route('checkout.success', $transaction->id) }}';
                },
                onPending: function(result) {
                    window.location.href = '{{ route('dashboard') }}';
                },
                onError: function(result) {
                    alert('Pembayaran gagal. Silakan coba lagi.');
                    console.error(result);
                },
                onClose: function() {
                    console.log('Popup closed.');
                }
            });
        });
    </script>
</x-app-layout>
