{{-- Tombol utama checkout: menempel di bawah layar pada ponsel, biasa pada desktop. --}}
<div data-sticky-cta class="fixed inset-x-0 bottom-0 z-30 bg-white border-t border-line p-3 pb-[calc(12px+env(safe-area-inset-bottom))] lg:static lg:z-auto lg:border-0 lg:bg-transparent lg:p-0 flex items-center gap-3">
    <a href="{{ $back }}" class="hidden lg:inline-flex items-center min-h-[48px] text-[14px] font-semibold text-muted hover:text-primary">← Kembali ke halaman kelas</a>
    <button type="submit" data-checkout-submit
        class="flex-1 lg:flex-none lg:ml-auto min-h-[56px] lg:px-8 rounded-[14px] bg-cta hover:bg-cta-dark text-white font-extrabold text-[18px] lg:text-[19px] flex items-center justify-center gap-2.5">
        {{ $label }} <span aria-hidden="true">→</span>
    </button>
</div>
