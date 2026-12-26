{{--
    L-14: pemutar pratinjau bergaya facade. Awalnya hanya sampul + tombol play + label; iframe youtube-nocookie baru dibuat oleh
    resources/js/program-page.js saat tombol diklik (Enter/Spasi = klik pada <button>), di tempat, tanpa modal.

    DUA salinan server-side, bukan satu elemen yang dipindah: kotak marun hero (kolom kiri, desktop) dan kartu beli (ponsel, sesudah
    tombol beli) tidak punya induk yang sama, jadi CSS saja tidak bisa memindahkannya, dan pemindahan lewat JS menggeser tata letak
    setelah muat (CLS). Supaya salinan yang tersembunyi TIDAK memuat gambar apa pun, sampulnya <picture>: <source media> hanya cocok
    pada lebar layar salinan itu sendiri (hero: >= 1024 px = lg; kartu: kebalikannya persis), dan <img src> cadangannya GIF 1x1 data URI
    (tanpa permintaan jaringan). display:none saja tidak cukup: <img src> tetap diminta walau tersembunyi. Bentuk `not all and (...)`
    dipilih supaya tepat satu <source> cocok di setiap lebar, juga lebar pecahan (zoom); sintaks rentang `(width < 1024px)` tidak
    dikenal Safari lama sehingga sampul hilang.

    Penanda yang stabil (dipakai tes dan skrip): data-preview-hero | data-preview-card (pembungkus), data-preview-box (kotak 16:9
    tempat iframe), data-preview-open + data-video-id (tombol). data-track="preview_play" memicu pelacakan lewat tracking.js
    (pengubah klik tunggal; program-page.js tidak memancarkan event apa pun).

    Aksesibilitas (tinjauan F2, F3, F5; diubah L-15): (a) judul video TIDAK lagi ditimpakan di atas sampul (bertumpuk dengan teks yang
    sudah ada di sampul, usulan S4 audit L-14). Judul hanya ada di label bawah hero, "Putar: {judul}", dipotong rapi oleh CSS (truncate),
    sehingga teks DOM tetap lengkap; aria-label = teks label persis (WCAG 2.5.3, label dalam nama; axe label-content-name-mismatch),
    jadi pembaca layar dan pengguna suara menyebut label yang sama dengan yang terlihat. Kartu ponsel: "Putar pratinjau kelas" saja;
    (b) fokus
    keyboard: cincin putih + lapis gelap (kontras pada sampul putih) dan, untuk mode warna paksa (Windows High Contrast, yang
    menghapus box-shadow), kontur transparan di DALAM tepi pada elemen cincin (kontur pada <button> sendiri tertutup <img>, dan di luar
    tepi terpotong overflow-hidden) di atas pita Canvas; (c) segitiga putar memakai currentColor (putih lewat text-white; mengikuti warna sistem pada warna paksa).

    URL sampul di srcset: spasi dan koma dikodekan (%20, %2C) karena srcset memisahkan kandidat dengan koma dan deskriptor dengan spasi
    (jalur config yang diketik developer boleh memuat keduanya); {{ }} mengurus escape HTML (tanda kutip di nama berkas).

    Sampul tanpa loading="lazy" di kedua salinan: pemutar hero ada di layar pertama desktop, dan sampul kartu ponsel sudah sebagian
    terlihat di layar pertama. Salinan yang tersembunyi tetap tidak memuat apa pun karena <source>-nya tidak cocok.
    Hanya ID video yang sampai ke halaman (ProgramPage::preview()); tidak ada tautan atau isi pelajaran lain.

    Props: preview = array{video_id, poster, title, poster_small?} | null (ProgramPage::preview(); null = tidak dirender sama sekali)
           variant = hero | card
--}}
@props(['preview' => null, 'variant' => 'card'])

@if ($preview)
    @php
        $hero = $variant === 'hero';
        $blank = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
        $media = $hero ? '(min-width: 1024px)' : 'not all and (min-width: 1024px)';
        // L-15: label terlihat = aria-label. Hero memuat judul ("Putar: {judul}"); kartu ponsel tetap "Putar pratinjau kelas". Judul kosong = label umum.
        $label = $hero && trim((string) $preview['title']) !== '' ? 'Putar: '.$preview['title'] : 'Putar pratinjau kelas';
        // L-15 (S20): kartu ponsel memakai salinan 640 px bila ada (sampul tampil ±340 px; 1280 px memburuk LCP ponsel); hero tetap 1280 px.
        $poster = preg_replace_callback('/[\s,]/', fn (array $m) => rawurlencode($m[0]), (string) ($hero ? $preview['poster'] : ($preview['poster_small'] ?? $preview['poster'])));
    @endphp
    <div @class(['hidden lg:block mt-7 mb-[22px] max-w-[680px]' => $hero, 'lg:hidden' => ! $hero]) @if ($hero) data-preview-hero @else data-preview-card @endif>
        <div @class([
            'relative isolate aspect-video overflow-hidden bg-[#1A0D0E]',
            'rounded-[18px] shadow-[0_18px_40px_rgba(0,0,0,0.35)]' => $hero,
            'rounded-[14px] shadow-[0_10px_28px_rgba(7,13,27,0.22)]' => ! $hero,
        ]) data-preview-box>
            <button type="button" data-preview-open data-video-id="{{ $preview['video_id'] }}" aria-label="{{ $label }}"
                data-track="preview_play" data-track-source="{{ $variant }}" data-track-title="{{ $preview['title'] }}"
                class="group absolute inset-0 block w-full h-full rounded-[inherit] text-left cursor-pointer">
                <picture>
                    <source media="{{ $media }}" srcset="{{ $poster }}">
                    <img src="{{ $blank }}" alt="" width="640" height="360" decoding="async" class="absolute inset-0 w-full h-full object-cover">
                </picture>
                <span class="absolute inset-0 bg-gradient-to-b from-black/55 via-black/10 to-black/55" aria-hidden="true"></span>
                <span @class([
                    'absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 flex items-center justify-center rounded-full text-white bg-[#C80F2E] shadow-[0_6px_20px_rgba(0,0,0,0.45)] transition-transform group-hover:scale-105',
                    'w-[84px] h-[84px]' => $hero,
                    'w-16 h-16' => ! $hero,
                ]) aria-hidden="true">
                    <svg @class(['ml-1', 'w-9 h-9' => $hero, 'w-7 h-7' => ! $hero]) viewBox="0 0 24 24" fill="currentColor"><path d="M7 4l14 8-14 8z"/></svg>
                </span>
                <span @class([
                    'absolute inline-flex items-center gap-2 min-h-[44px] rounded-full bg-black/55 px-3.5 font-bold text-white',
                    'left-4 bottom-4 max-w-[calc(100%-2rem)] text-[15px]' => $hero,
                    'left-3 bottom-3 text-[13px]' => ! $hero,
                ]) aria-hidden="true">
                    <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4l14 8-14 8z"/></svg>
                    <span class="min-w-0 truncate">{{ $label }}</span>
                </span>
                {{-- Cincin fokus: DI ATAS gambar (ring dan kontur pada <button> sendiri tertutup <img>, anak absolut) dan di dalam tepi
                     (overflow-hidden memotong ring luar). Lapis gelap 7 px di bawah cincin putih 4 px: tetap terlihat pada sampul putih (F5).
                     Mode warna paksa (F2): box-shadow dihapus, jadi elemen ini memakai kontur CSS transparan 2 px di dalam tepi (menjadi warna
                     sistem pada mode itu; tidak terlihat pada tampilan biasa) di atas pita Canvas 6 px, supaya kontras pada sampul apa pun. --}}
                <span class="pointer-events-none absolute inset-0 rounded-[inherit] ring-4 ring-inset ring-white shadow-[inset_0_0_0_7px_rgba(0,0,0,0.45)] opacity-0 group-focus-visible:opacity-100 group-focus-visible:outline group-focus-visible:outline-2 group-focus-visible:-outline-offset-4 group-focus-visible:outline-transparent group-focus-visible:forced-colors:border-[6px] group-focus-visible:forced-colors:border-[color:Canvas]" aria-hidden="true"></span>
            </button>
        </div>
    </div>
@endif
