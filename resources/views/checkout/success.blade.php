<x-symposium-layout>
    <section class="min-h-screen bg-gray-50 dark:bg-darkmode pt-32 pb-12 flex flex-col justify-center sm:px-6 lg:px-8">
        <div class="sm:mx-auto sm:w-full sm:max-w-md">
            <div class="bg-white dark:bg-secondary py-8 px-4 shadow sm:rounded-lg sm:px-10 text-center">
                <div
                    class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-green-100 dark:bg-green-900/30 mb-6">
                    <svg class="h-10 w-10 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                </div>

                <h2 class="text-2xl font-bold text-midnight-navy dark:text-white mb-2">Pembayaran Berhasil!</h2>
                <p class="text-slate-blue dark:text-white/70 mb-6">Terima kasih telah membeli course ini. Selamat
                    belajar!</p>

                <div class="border-t border-gray-100 dark:border-gray-700 py-6 mb-6">
                    <div class="flex items-center gap-4 text-left">
                        <div class="w-16 h-16 rounded-lg bg-gray-100 dark:bg-gray-700 overflow-hidden flex-shrink-0">
                            {{-- Transaksi bundle tidak punya course_id; pakai bundle (bisa juga sudah dihapus). --}}
                            @php($item = $transaction->course ?? $transaction->bundle)
                            @if($item?->thumbnail)
                                <img src="{{ Storage::url($item->thumbnail) }}"
                                    class="w-full h-full object-cover">
                            @endif
                        </div>
                        <div>
                            {{-- Paket E (E11): nama produk yang dibeli --}}
                            <p data-product-label class="text-xs font-bold uppercase tracking-wide text-primary mb-1">{{ $transaction->bundle_id ? 'Bundle E-Learning Mandiri' : 'E-Learning Mandiri' }}</p>
                            <h3 class="font-bold text-midnight-navy dark:text-white line-clamp-2">
                                {{ $item?->title ?? 'Pembelian bundle' }}</h3>
                            <p class="text-sm text-slate-blue dark:text-white/60 mt-1">{{ $transaction->code }}</p>
                        </div>
                    </div>
                </div>

                <div class="space-y-3">
                    <a href="{{ $transaction->course ? route('classroom.show', $transaction->course->slug) : route('dashboard') }}"
                        class="w-full flex justify-center py-3 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-primary hover:bg-primary/90 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary transition">
                        Mulai Belajar Sekarang
                    </a>

                    <a href="{{ route('dashboard') }}"
                        class="w-full flex justify-center py-3 px-4 border border-gray-300 dark:border-gray-600 rounded-md shadow-sm text-sm font-medium text-gray-700 dark:text-white bg-white dark:bg-secondary hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary transition">
                        Ke Dashboard
                    </a>
                </div>
            </div>
        </div>
    </section>
</x-symposium-layout>