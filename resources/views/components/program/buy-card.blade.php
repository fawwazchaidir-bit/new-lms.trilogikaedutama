{{--
    Paket E (E6 + E4): kartu beli. Desktop: sticky di kanan hero. Ponsel: di bawah hero, menimpa tepi hero.
    Tombol beli di sini adalah yang diamati bar beli ponsel ([data-buy-hero]).

    E20: flyer kursus (ProgramPage::flyer()) = SATU <img> di dalam kartu. Ponsel: sesudah tombol beli dan catatannya (urutan DOM =
    urutan tampil; bukan di atas harga, supaya layar pertama tetap memuat label, judul, harga, dan tombol beli). Desktop (lg): naik
    ke paling atas kartu lewat `lg:order-first`.

    L-14: video pratinjau tidak lagi ada di kartu pada desktop; pemutarnya di kolom kiri hero (courses/show). Tombol "Pratinjau Kelas"
    di bawah flyer dan poster di atas harga (tanpa flyer) DIHAPUS, jadi tanpa flyer kartu langsung mulai dari harga. Di ponsel,
    pemutar (x-program.preview-player variant="card", `lg:hidden`) ada sesudah tombol beli dan catatannya, sebelum flyer dan kartu
    promo; layar pertama tidak berubah. Tanpa video pratinjau, komponen itu tidak merender apa pun (kartu sama dengan sebelum L-14).

    Props: page = App\Support\ProgramPage
--}}
@props(['page'])

@php($course = $page->course)
@php($flyer = $page->flyer())
{{-- Kartu promo dihitung sekali: dipakai batas tinggi flyer (di bawah) dan daftar kartu promo (paling bawah). --}}
@php($promos = ($page->enrolled || $page->contactAdmin()) ? [] : $page->promos())

<aside aria-label="Harga dan pembelian"
    {{ $attributes->merge(['class' => 'relative z-10 bg-white rounded-[22px] lg:rounded-3xl p-3.5 lg:p-5 shadow-[0_14px_32px_rgba(7,13,27,0.16)] flex flex-col gap-3 lg:gap-3.5']) }}>

    <div>
        <div class="text-[13px] lg:text-[14px] text-muted font-semibold">Harga kelas e-learning</div>
        @if ($page->isFree)
            <div class="text-[36px] lg:text-[46px] leading-[1.1] font-extrabold text-ink" data-price>Gratis</div>
        @else
            @if ($page->promo)
                <div class="text-[15px] text-muted line-through" data-price-original>{{ \App\Support\ProgramClaims::rupiah($page->listPrice) }}</div>
            @elseif ($compare = $page->priceCompare())
                {{-- Harga coret dari admin (E5): hanya bila lebih besar dari harga kelas; tidak ditampilkan bersama promo. --}}
                <div class="text-[15px] text-muted line-through" data-price-compare>{{ \App\Support\ProgramClaims::rupiah($compare) }}</div>
            @endif
            <div class="text-[36px] lg:text-[46px] leading-[1.1] font-extrabold text-ink" data-price>{{ \App\Support\ProgramClaims::rupiah($page->finalPrice) }}</div>
            @if ($priceNote = $page->priceNote())
                <div class="text-[12px] lg:text-[13px] text-muted mt-0.5" data-price-note>{{ $priceNote }}</div>
            @endif
            @if ($page->promo)
                <div class="mt-1 inline-block bg-primary-tint text-primary text-[13px] font-bold px-2.5 py-1 rounded-full" data-promo-note>
                    Kode {{ $page->promo['code'] }} diterapkan: hemat {{ \App\Support\ProgramClaims::rupiah($page->promo['discount']) }}
                </div>
            @endif
        @endif
    </div>

    @unless ($page->enrolled || $page->contactAdmin())
        <x-program.deadline :deadline="$course->next_batch_at" :seats="$course->seats_left" label="Batch berikutnya dimulai dalam" />
        <x-program.deadline :deadline="$page->appliedPromoEndsAt" label="Promo berakhir dalam" />
    @endunless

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

    <x-program.buy-button :course="$course" :enrolled="$page->enrolled" source="card" :renewal="(bool) $page->accessExpiredAt" :renewable="(bool) $page->accessExpiresAt" :contact-admin="$page->contactAdmin()" :promo="$page->promo['code'] ?? null"
        data-buy-hero class="min-h-[56px] lg:min-h-[58px] text-[20px] lg:text-[21px]" />

    @unless ($page->enrolled || $page->contactAdmin())
        {{-- L-4: aturan masa akses terang-terangan (hanya bila courses.access_duration_days terisi). --}}
        @if ($accessRule = \App\Support\ProgramClaims::accessRule($course))
            <p class="text-[12px] lg:text-[12.5px] text-muted leading-normal text-center font-semibold" data-access-rule>{{ $accessRule }}.</p>
        @endif
        <p class="text-[12px] lg:text-[12.5px] text-muted leading-normal text-center" data-buy-note>
            @if ($page->isFree)
                Tanpa perlu daftar akun dulu<br>
            @else
                Tanpa perlu daftar akun dulu · QRIS, VA, e-wallet, kartu<br>
            @endif
            Kelas e-learning mandiri.
            @if (filled($course->related_certification_url))
                <a href="#beda" class="inline-flex items-center min-h-[44px] text-primary underline">Sertifikasi BNSP adalah program terpisah</a>
            @else
                Sertifikasi BNSP adalah program terpisah.
            @endif
        </p>
    @endunless

    {{-- L-14: ponsel: pemutar pratinjau sesudah tombol beli dan catatannya, sebelum flyer dan kartu promo. Desktop: salinan ini
         tersembunyi (display:none, tidak ikut flex/gap kartu); pemutarnya ada di hero. --}}
    <x-program.preview-player :preview="$page->preview" variant="card" />

    @if ($flyer)
        <div class="flex flex-col gap-3 lg:order-first" data-flyer-block>
            {{-- Satu <img>, tanpa loading="lazy": di desktop flyer ada di layar pertama (kandidat LCP). width/height asli mencegah CLS.
                 Klik membuka berkas asli di tab baru; yang dirender salinan WebP bila ada (url), tautannya ke berkas asli (full_url).
                 Desktop: tinggi dibatasi supaya kartu sticky muat di layar. Batasnya = tinggi layar dikurangi perkiraan isi kartu selain
                 flyer (ProgramPage::flyerReserve + 43 px ruang napas), antara 160 dan 420 px: kartu standar 500 px (400 px pada layar 900),
                 kartu dengan batch atau promo memberi flyer lebih pendek. Tombol beli tetap di atas lipatan; kartu yang
                 sangat penuh tetap bisa lebih tinggi dari layar (flyer sudah di batas bawah). object-contain menjaga flyer tidak
                 terpotong atau meregang. L-14: flyerReserve masih menghitung +58 untuk tombol pratinjau yang kini tidak ada di kartu
                 desktop, jadi pada kursus bervideo batas ini konservatif (flyer paling banyak 58 px lebih pendek dari yang muat):
                 aman, tidak ada yang meluap; konstanta sengaja tidak diubah (usulan S1 di docs/paket-e/L14-VIDEO-PRATINJAU-HERO.md). --}}
            <a href="{{ $flyer['full_url'] }}" target="_blank" rel="noopener" data-flyer-link
                class="block rounded-[14px] lg:rounded-2xl overflow-hidden bg-soft-rose-2">
                <img src="{{ $flyer['url'] }}" alt="{{ $flyer['alt'] }}" width="{{ $flyer['width'] }}" height="{{ $flyer['height'] }}" decoding="async"
                    style="--flyer-reserve: {{ $page->flyerReserve(count($promos)) + 43 }}px"
                    class="block h-auto w-full object-contain lg:max-h-[clamp(160px,calc(100vh_-_var(--flyer-reserve,500px)),420px)]" data-flyer>
            </a>
        </div>
    @endif

    {{-- Promo aktif kursus ini (audit E6-2): kode, tombol salin, dan "Gunakan Promo Ini" lewat komponen tombol beli yang
         sama. Tersembunyi bagi peserta yang sudah punya akses dan bila tidak ada promo yang bisa dipakai. --}}
    @unless ($page->enrolled)
        @foreach ($promos as $promo)
            <div class="rounded-xl border border-dashed border-primary/50 bg-soft-rose-2 p-3" data-promo-card>
                <div class="flex items-center justify-between gap-2">
                    @php($discountText = $promo->is_percentage ? rtrim(rtrim(number_format((float) $promo->value, 2, ',', ''), '0'), ',').'%' : \App\Support\ProgramClaims::rupiah($promo->value))
                    <span class="text-[12px] font-extrabold tracking-wide text-primary">PROMO • {{ $discountText }}</span>
                    @if ($promo->end_date)
                        <span class="text-[11px] text-muted">s.d. {{ $promo->end_date->translatedFormat('d M Y') }}</span>
                    @endif
                </div>
                <div class="font-bold text-ink text-[14px] mt-0.5">{{ $promo->name }}</div>
                <x-program.deadline :deadline="$promo->end_date" label="Promo berakhir dalam" class="mt-2" />
                <div class="mt-2 flex items-center gap-2">
                    <code class="flex-1 min-w-0 truncate bg-white border border-line rounded-lg px-3 py-2 font-mono font-bold text-ink text-[14px]" data-promo-code>{{ $promo->code }}</code>
                    <button type="button" data-copy="{{ $promo->code }}" class="min-h-[44px] px-3 rounded-lg border border-primary text-primary font-bold text-[13px] hover:bg-primary-tint">Salin</button>
                </div>
                <x-program.buy-button :course="$course" :enrolled="false" source="promo" :promo="$promo->code" label="Gunakan Promo Ini"
                    class="mt-2 min-h-[48px] text-[15px] !bg-primary hover:!bg-primary-dark" />
            </div>
        @endforeach
    @endunless

    @if ($inhouse = $page->inhouseUrl())
        <div class="bg-soft-rose-2 rounded-xl px-3.5 py-1 text-[13px] lg:text-[14px] text-body flex flex-wrap items-center gap-x-1.5">
            Untuk tim perusahaan?
            @if ($page->inhouseIsForm())
                {{-- E8: form permintaan penawaran (event Lead dipicu saat form terkirim, bukan saat klik). --}}
                <a href="{{ $inhouse }}" data-inhouse-link
                    class="inline-flex items-center min-h-[44px] font-bold text-primary underline">Minta penawaran in-house</a>
            @else
                <a href="{{ $inhouse }}" target="_blank" rel="noopener" data-track="contact" data-track-source="inhouse"
                    class="inline-flex items-center min-h-[44px] font-bold text-primary underline">Minta penawaran in-house</a>
            @endif
        </div>
    @endif
</aside>
