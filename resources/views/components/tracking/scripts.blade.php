{{--
    Paket E (E2): banner persetujuan cookie + pemuat Meta Pixel. Dirender di akhir layout publik dan layout checkout.
    TIDAK merender apa pun bila META_PIXEL_ID kosong (lokal/staging aman). Skrip Meta baru dimuat OLEH resources/js/tracking.js
    SETELAH pengunjung menekan "Setuju"; sebelum itu dan bila "Tolak", tidak ada permintaan ke facebook.net/facebook.com.
--}}
@php($tracking = \App\Support\TrackingContext::current())

@if ($tracking->enabled())
    <script type="application/json" id="tracking-config">{!! json_encode($tracking->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

    {{-- Lembar bawah persetujuan. Disembunyikan sampai JS memastikan belum ada pilihan; berada di atas bar beli ponsel
         (offset --buy-bar-offset diukur tracking.js dari [data-sticky-cta]; `bottom` sengaja TIDAK memakai kelas bottom-0 supaya offset itu berlaku)
         sehingga tidak menutupinya. --}}
    <div id="consent-banner" role="dialog" aria-live="polite" aria-label="Persetujuan cookie" hidden
        class="consent-banner fixed inset-x-0 z-40 bg-white border-t border-line shadow-[0_-6px_24px_rgba(7,13,27,0.14)] px-4 py-3 lg:px-6">
        <div class="max-w-[1200px] mx-auto flex flex-col lg:flex-row lg:items-center gap-3 lg:gap-6">
            <p class="text-[14px] leading-snug text-body flex-1">
                Kami memakai cookie untuk mengukur iklan dan meningkatkan layanan.
                <a href="{{ route('privacy') }}" class="text-primary underline font-semibold inline-flex items-center min-h-[44px]">Kebijakan privasi</a>
            </p>
            <div class="flex gap-2.5">
                <button type="button" data-consent="denied" class="flex-1 lg:flex-none min-h-[44px] px-5 rounded-xl border-2 border-line text-body font-bold text-[14px] hover:bg-soft-gray">Tolak</button>
                <button type="button" data-consent="granted" class="flex-1 lg:flex-none min-h-[44px] px-6 rounded-xl bg-primary hover:bg-primary-dark text-white font-extrabold text-[14px]">Setuju</button>
            </div>
        </div>
    </div>

    @vite(['resources/js/tracking.js'])
@endif
