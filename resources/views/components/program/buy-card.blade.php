{{--
    Paket E (E6 + E4): kartu beli. Desktop: sticky di kanan hero. Ponsel: di bawah hero, menimpa tepi hero.
    Tombol beli di sini adalah yang diamati bar beli ponsel ([data-buy-hero]).

    Props: page = App\Support\ProgramPage
--}}
@props(['page'])

@php($course = $page->course)

<aside aria-label="Harga dan pembelian"
    {{ $attributes->merge(['class' => 'relative z-10 bg-white rounded-[22px] lg:rounded-3xl p-3.5 lg:p-5 shadow-[0_14px_32px_rgba(7,13,27,0.16)] flex flex-col gap-3 lg:gap-3.5']) }}>

    <x-program.preview :preview="$page->preview" />

    <div>
        <div class="text-[13px] lg:text-[14px] text-muted font-semibold">Harga kelas e-learning</div>
        @if ($page->isFree)
            <div class="text-[36px] lg:text-[46px] leading-[1.1] font-extrabold text-ink" data-price>Gratis</div>
        @else
            @if ($page->promo)
                <div class="text-[15px] text-muted line-through" data-price-original>{{ \App\Support\ProgramClaims::rupiah($page->listPrice) }}</div>
            @endif
            <div class="text-[36px] lg:text-[46px] leading-[1.1] font-extrabold text-ink" data-price>{{ \App\Support\ProgramClaims::rupiah($page->finalPrice) }}</div>
            @if ($page->promo)
                <div class="mt-1 inline-block bg-primary-tint text-primary text-[13px] font-bold px-2.5 py-1 rounded-full" data-promo-note>
                    Kode {{ $page->promo['code'] }} diterapkan: hemat {{ \App\Support\ProgramClaims::rupiah($page->promo['discount']) }}
                </div>
            @endif
        @endif
    </div>

    @if ($page->benefits !== [])
        <ul class="text-[14px] lg:text-[15px] text-body border-y border-line" data-benefits>
            @foreach ($page->benefits as $benefit)
                <li class="flex gap-2.5 items-center py-2.5 {{ ! $loop->first ? 'border-t border-line' : '' }}">
                    <span class="w-[22px] h-[22px] rounded-full bg-primary flex items-center justify-center shrink-0">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="3" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                    </span>
                    {{ $benefit }}
                </li>
            @endforeach
        </ul>
    @endif

    <x-program.buy-button :course="$course" :enrolled="$page->enrolled" source="card" :promo="$page->promo['code'] ?? null"
        data-buy-hero class="min-h-[56px] lg:min-h-[58px] text-[20px] lg:text-[21px]" />

    @unless ($page->enrolled)
        <p class="text-[12px] lg:text-[12.5px] text-muted leading-normal text-center">
            Tanpa perlu daftar akun dulu · QRIS, VA, e-wallet, kartu<br>
            Kelas e-learning mandiri.
            <a href="#beda" class="inline-flex items-center min-h-[44px] text-primary underline">Sertifikasi BNSP adalah program terpisah</a>
        </p>
    @endunless

    @if ($inhouse = $page->whatsappInhouseUrl())
        <div class="bg-soft-rose-2 rounded-xl px-3.5 py-1 text-[13px] lg:text-[14px] text-body flex flex-wrap items-center gap-x-1.5">
            Untuk tim perusahaan?
            <a href="{{ $inhouse }}" target="_blank" rel="noopener" data-track="contact" data-track-source="inhouse"
                class="inline-flex items-center min-h-[44px] font-bold text-primary underline">Minta penawaran in-house</a>
        </div>
    @endif
</aside>
