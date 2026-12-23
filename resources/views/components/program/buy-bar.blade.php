{{--
    Paket E (E4): bar beli yang menempel di bawah layar ponsel (< 1024 px). Tinggi minimal 56 px,
    padding-bottom: safe-area. Muncul setelah tombol beli hero keluar layar dan disembunyikan saat footer terlihat
    (resources/js/program-page.js). Tanpa JS, bar tetap tersembunyi (kartu beli sudah ada di halaman).

    Props: page = App\Support\ProgramPage
--}}
@props(['page'])

<div data-buy-bar data-visible="false" data-sticky-cta
    class="buy-bar lg:hidden fixed inset-x-0 bottom-0 z-30 bg-white border-t border-line shadow-[0_-6px_20px_rgba(7,13,27,0.10)] px-3 pt-2.5 pb-[calc(10px+env(safe-area-inset-bottom))] flex items-center gap-3">
    <div class="flex-1 min-w-0">
        <div class="font-extrabold text-ink text-[18px] leading-tight">{{ $page->isFree ? 'Gratis' : \App\Support\ProgramClaims::rupiah($page->finalPrice) }}</div>
        <div class="text-[11px] text-muted truncate">E-learning {{ $page->course->title }}</div>
    </div>
    <x-program.buy-button :course="$page->course" :enrolled="$page->enrolled" source="bar" :renewal="(bool) $page->accessExpiredAt" :renewable="(bool) $page->accessExpiresAt" :contact-admin="$page->contactAdmin()" :promo="$page->promo['code'] ?? null"
        :label="$page->accessExpiredAt ? null : 'Beli Sekarang'" class="min-h-[48px] px-[18px] rounded-xl text-[16px] shrink-0" />
</div>
