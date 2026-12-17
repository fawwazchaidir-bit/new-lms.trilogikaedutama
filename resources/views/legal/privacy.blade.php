{{-- Paket E (E2): halaman kebijakan privasi. Teks disediakan pemilik (disarankan dicek legal); isi lewat config/tracking.php. --}}
<x-program-layout title="Kebijakan Privasi — LMS Trilogika" description="Kebijakan privasi LMS Trilogika Edutama.">
    <div class="max-w-[760px] mx-auto px-4 lg:px-6 py-8 lg:py-12">
        <h1 class="text-[30px] lg:text-[40px] font-extrabold text-ink mb-4">Kebijakan Privasi</h1>
        @if (filled(config('tracking.privacy_policy')))
            <div class="prose max-w-none text-body whitespace-pre-line">{{ config('tracking.privacy_policy') }}</div>
        @else
            <p class="text-[16px] text-body">Teks kebijakan privasi LMS Trilogika Edutama sedang disiapkan. Untuk pertanyaan tentang data pribadi Anda, hubungi admin kami.</p>
        @endif
        <p class="mt-6"><button type="button" data-consent-open class="min-h-[44px] text-primary font-bold underline">Atur preferensi cookie</button></p>
    </div>
</x-program-layout>
