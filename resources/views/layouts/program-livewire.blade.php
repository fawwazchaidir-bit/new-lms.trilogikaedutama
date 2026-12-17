{{-- Paket E (E1): layout halaman penuh Livewire untuk layar checkout (langkah 2, pembayaran). --}}
<x-program-layout :title="($title ?? 'Pembayaran').' — '.config('app.name', 'LMS Trilogika')" :noindex="true" :with-footer="false" :step="2">
    {{ $slot }}
</x-program-layout>
