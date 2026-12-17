{{--
    Catatan: m-auto wajib. Reset global `* { margin: 0 }` di app.css menghapus margin:auto bawaan <dialog>, sehingga
    tanpa itu dialog menempel di pojok kiri-atas.

    Paket E (E6, 7.4): pratinjau gratis di kartu beli. Poster (config atau thumbnail YouTube) + tombol "Pratinjau Kelas".
    Iframe YouTube baru dibuat saat tombol diklik (resources/js/program-page.js). Hanya ID video pelajaran yang
    ditandai pratinjau yang ada di halaman; tanpa pelajaran pratinjau, komponen ini tidak dirender sama sekali.

    Props: preview = array{video_id, poster, title} | null
--}}
@props(['preview' => null])

@if ($preview)
    <div class="relative" data-preview>
        <img src="{{ $preview['poster'] }}" alt="Cuplikan video: {{ $preview['title'] }}" width="640" height="360"
            class="w-full aspect-video object-cover rounded-[14px] lg:rounded-2xl bg-[#2B3A4F]" decoding="async" fetchpriority="low">
        <button type="button" data-preview-open data-video-id="{{ $preview['video_id'] }}" aria-label="Putar pratinjau kelas"
            class="absolute left-2.5 bottom-2.5 lg:left-3 lg:bottom-3 flex items-center gap-2 bg-white text-ink font-bold text-[13px] lg:text-[14px] pl-1.5 pr-3 lg:pl-2 lg:pr-3.5 py-1.5 lg:py-2 rounded-full min-h-[44px] shadow">
            <span class="w-[26px] h-[26px] lg:w-7 lg:h-7 rounded-full bg-primary flex items-center justify-center">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="#FFFFFF" aria-hidden="true"><path d="M7 4l14 8-14 8z"/></svg>
            </span>
            Pratinjau Kelas
        </button>

        <dialog data-preview-dialog aria-label="Pratinjau kelas"
            class="m-auto p-0 bg-transparent w-[min(92vw,900px)] max-w-none backdrop:bg-black/70 rounded-2xl overflow-visible">
            <div class="relative w-full aspect-video bg-black rounded-2xl overflow-hidden" data-preview-stage></div>
            <button type="button" data-preview-close aria-label="Tutup pratinjau"
                class="absolute -top-12 right-0 min-h-[44px] min-w-[44px] flex items-center justify-center text-white text-[28px] leading-none">&times;</button>
        </dialog>
    </div>
@endif
