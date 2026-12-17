{{--
    Paket E (E4): SATU komponen tombol beli untuk semua posisi (hero, kartu sticky, bar ponsel, penutup, blok
    perbandingan). Memicu event pelacakan `initiate_checkout` (E2/E3 mendengarkan 'program:track').

    Props:
      course   : App\Models\Course
      enrolled : bool, peserta yang sudah punya akses melihat "Lanjutkan Belajar" di SEMUA posisi (E4 butir 6)
      source   : hero | card | bar | closing | compare (dicatat di event)
      promo    : kode promo dari URL halaman program, diteruskan ke checkout
      label    : teks tombol beli (bawaan: "Beli Kelas Sekarang")
      renewal  : bool, masa akses peserta sudah habis (E17): tombol beli menjadi "Perpanjang Akses"
      renewable: bool, peserta masih punya akses tetapi tinggal <= jendela perpanjangan (E17): "Perpanjang Akses" tampil di samping "Lanjutkan Belajar"
--}}
@props(['course', 'enrolled' => false, 'source' => 'card', 'promo' => null, 'label' => null, 'renewal' => false, 'renewable' => false])

@php
    $free = (float) $course->price <= 0;
    // E17: peserta yang masa aksesnya habis ($renewal) melihat "Perpanjang Akses", bukan "Beli".
    $text = $label ?? ($renewal ? 'Perpanjang Akses' : ($free ? 'Bergabung Gratis' : 'Beli Kelas Sekarang'));
    $query = array_filter(['promo' => $promo]);
@endphp

@if ($enrolled)
    <a href="{{ route('classroom.show', $course->slug) }}" data-buy-button data-enrolled
        {{ $attributes->merge(['class' => 'flex items-center justify-center gap-2.5 rounded-[14px] bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold transition']) }}>
        Lanjutkan Belajar <span aria-hidden="true">→</span>
    </a>
    @if ($renewable)
        <a href="{{ route('checkout.show', ['course' => $course->slug] + $query) }}" data-renew-access
            data-track="initiate_checkout" data-track-source="{{ $source }}"
            class="flex items-center justify-center rounded-xl border-2 border-primary text-primary font-bold min-h-[44px] px-4 text-[14px] hover:bg-primary-tint shrink-0">Perpanjang Akses</a>
    @endif
@else
    <a href="{{ route('checkout.show', ['course' => $course->slug] + $query) }}" data-buy-button
        data-track="initiate_checkout" data-track-source="{{ $source }}"
        {{ $attributes->merge(['class' => 'flex items-center justify-center gap-2.5 rounded-[14px] bg-cta hover:bg-cta-dark text-white font-extrabold transition']) }}>
        {{ $text }} <span aria-hidden="true">→</span>
    </a>
@endif
