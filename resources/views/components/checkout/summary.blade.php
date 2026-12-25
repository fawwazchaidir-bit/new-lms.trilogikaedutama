{{--
    Paket E (E1, 2.3): ringkasan pesanan Desain D. Isi (judul, label "E-Learning Mandiri", tiga poin manfaat, total, catatan)
    diambil dari sumber yang sama dengan kartu beli halaman program (App\Support\ProgramPage/ProgramClaims), termasuk
    aturan klaim 7.3.

    Props:
      page   : App\Support\ProgramPage
      slot   : isian tambahan di atas total (mis. kode promo di layar 3)
--}}
@props(['page', 'total' => null])

@php($course = $page->course)

<aside aria-label="Ringkasan pesanan" {{ $attributes->merge(['class' => 'bg-white rounded-2xl border border-line p-4 lg:p-5 shadow-[0_8px_24px_rgba(7,13,27,0.06)]']) }}>
    <div class="text-[12px] font-extrabold tracking-[0.14em] text-muted mb-3">RINGKASAN PESANAN</div>

    <div class="flex gap-3 items-start">
        @if ($course->thumbnail)
            <img src="{{ str_starts_with($course->thumbnail, 'http') ? $course->thumbnail : \Illuminate\Support\Facades\Storage::url($course->thumbnail) }}"
                alt="" width="64" height="64" class="w-16 h-16 rounded-xl object-cover bg-soft-gray shrink-0">
        @endif
        <div class="min-w-0">
            <div class="font-extrabold text-ink text-[16px] leading-snug">{{ $course->title }}</div>
            <span class="inline-block mt-1 text-[12px] font-bold bg-primary-tint text-primary px-2 py-0.5 rounded-full">E-Learning Mandiri</span>
        </div>
    </div>

    @if ($page->benefits !== [])
        <ul class="mt-3 text-[14px] text-body space-y-1.5" data-benefits>
            @foreach ($page->benefits as $benefit)
                <li class="flex gap-2 items-start">
                    <svg class="mt-1 shrink-0" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#8C1C1C" stroke-width="3" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                    {{ $benefit }}
                </li>
            @endforeach
        </ul>
    @endif

    {{ $slot }}

    <div class="mt-4 pt-3 border-t border-line flex items-baseline justify-between">
        <span class="text-[14px] text-muted font-semibold">Total</span>
        <span class="text-[24px] font-extrabold text-ink" data-summary-total>
            @php($amount = $total ?? $page->finalPrice)
            {{ $amount > 0 ? \App\Support\ProgramClaims::rupiah($amount) : 'Gratis' }}
        </span>
    </div>
    @if ($page->promo && $total === null)
        <div class="text-[12px] text-primary font-semibold text-right">Kode {{ $page->promo['code'] }} diterapkan</div>
    @endif

    {{-- L-4: aturan masa akses (hanya bila courses.access_duration_days terisi). --}}
    @if ($accessRule = \App\Support\ProgramClaims::accessRule($course))
        <p class="mt-3 text-[12px] leading-relaxed text-muted font-semibold" data-access-rule>{{ $accessRule }}.</p>
    @endif

    <p class="mt-3 text-[12px] leading-relaxed text-muted">Kelas e-learning tanpa sesi live. Program Pelatihan &amp; Sertifikasi BNSP dijual terpisah di web utama.</p>
</aside>
