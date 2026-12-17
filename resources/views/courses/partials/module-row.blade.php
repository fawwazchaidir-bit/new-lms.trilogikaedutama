{{-- Paket E (E6): satu baris modul di silabus (<details>, tanpa JS). Daftar pelajaran hanya judul: tidak ada tautan
     ke pelajaran, jadi halaman penjualan tidak membuka materi mana pun (pratinjau hanya lewat modal). --}}
<details class="group border-b border-line">
    <summary class="list-none [&::-webkit-details-marker]:hidden cursor-pointer min-h-[56px] flex items-center gap-3 lg:gap-3.5 py-2 lg:py-3 text-[15px] lg:text-[17px] text-ink">
        <span class="bg-primary-tint text-primary font-extrabold rounded-md px-2 lg:px-2.5 py-[3px] lg:py-1">{{ str_pad((string) $number, 2, '0', STR_PAD_LEFT) }}</span>
        <span class="flex-1">{{ $module->title }}</span>
        <svg class="shrink-0 transition-transform group-open:rotate-180" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8C1C1C" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    </summary>
    @if ($module->lessons->isNotEmpty())
        <ul class="pb-3 pl-12 lg:pl-14 pr-2 text-[14px] lg:text-[15px] text-body space-y-1.5">
            @foreach ($module->lessons as $lesson)
                <li class="flex gap-2 items-baseline">
                    <span class="text-primary" aria-hidden="true">•</span>
                    <span>{{ $lesson->title }}@if ($lesson->is_preview) <span class="ml-1 text-[11px] font-bold bg-primary-tint text-primary rounded-full px-2 py-0.5">Pratinjau</span>@endif</span>
                </li>
            @endforeach
        </ul>
    @endif
</details>
