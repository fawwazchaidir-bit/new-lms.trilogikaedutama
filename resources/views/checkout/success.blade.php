<x-app-layout>
    <div class="min-h-screen bg-gray-50 flex flex-col justify-center py-12 sm:px-6 lg:px-8">
        <div class="sm:mx-auto sm:w-full sm:max-w-md">
            <div class="bg-white py-8 px-4 shadow sm:rounded-lg sm:px-10 text-center">
                <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-green-100 mb-6">
                    <svg class="h-10 w-10 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                    </svg>
                </div>
                
                <h2 class="text-2xl font-bold text-gray-900 mb-2">Pembayaran Berhasil!</h2>
                <p class="text-gray-600 mb-6">Terima kasih telah membeli course ini. Selamat belajar!</p>
                
                <div class="border-t border-gray-100 py-6 mb-6">
                    <div class="flex items-center gap-4 text-left">
                        <div class="w-16 h-16 rounded-lg bg-gray-100 overflow-hidden flex-shrink-0">
                            @if($transaction->course->thumbnail)
                                <img src="{{ Storage::url($transaction->course->thumbnail) }}" class="w-full h-full object-cover">
                            @endif
                        </div>
                        <div>
                            <h3 class="font-bold text-gray-900 line-clamp-2">{{ $transaction->course->title }}</h3>
                            <p class="text-sm text-gray-500 mt-1">{{ $transaction->code }}</p>
                        </div>
                    </div>
                </div>

                <div class="space-y-3">
                    <a href="{{ route('classroom.show', $transaction->course->slug) }}" class="w-full flex justify-center py-3 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        Mulai Belajar Sekarang
                    </a>
                    
                    <a href="{{ route('dashboard') }}" class="w-full flex justify-center py-3 px-4 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        Ke Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
