<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name', 'LMS Trilogika') }}</title>
    @include('layouts.partials.identitas')
    @if ($description)
        <meta name="description" content="{{ $description }}">
        <meta property="og:description" content="{{ $description }}">
    @endif
    <meta property="og:title" content="{{ $title ?? config('app.name', 'LMS Trilogika') }}">
    <meta property="og:type" content="website">
    @if ($canonical)
        <link rel="canonical" href="{{ $canonical }}">
        <meta property="og:url" content="{{ $canonical }}">
    @endif
    @if ($noindex)
        <meta name="robots" content="noindex, nofollow">
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    {{-- Font tidak boleh memblokir render (LCP halaman iklan): dimuat sebagai media=print lalu diaktifkan saat selesai;
         display=swap membuat teks langsung tampil dengan font cadangan. <noscript> untuk peramban tanpa JS. --}}
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"></noscript>

    @vite(['resources/css/app.css'])
    @stack('head')
</head>
<body class="font-jakarta antialiased bg-white text-body">

    @if ($step)
        {{-- Header checkout (Desain D): logo, langkah, "Checkout aman". Tanpa menu supaya pembeli tidak tersesat. --}}
        <header class="bg-white border-b border-line">
            <div class="max-w-[1200px] mx-auto px-4 lg:px-6 py-2.5 lg:py-3 flex items-center justify-between gap-3">
                <a href="{{ $backUrl ?? route('courses.index') }}" class="flex items-center gap-2.5 font-extrabold text-ink text-[16px] lg:text-[18px] min-h-[44px]">
                    <img src="{{ asset('img/TE.png') }}" alt="" width="36" height="36" class="w-8 h-8 lg:w-9 lg:h-9 rounded-[9px]">
                    <span>LMS Trilogika</span>
                </a>
                <ol class="hidden sm:flex items-center gap-2 lg:gap-4 text-[13px] lg:text-[14px] font-semibold text-muted" aria-label="Langkah pembelian">
                    @foreach ([1 => 'Data diri', 2 => 'Pembayaran', 3 => 'Mulai belajar'] as $n => $label)
                        <li class="flex items-center gap-1.5 {{ $n === $step ? 'text-ink' : '' }}" @if ($n === $step) aria-current="step" @endif>
                            <span class="w-6 h-6 rounded-full flex items-center justify-center text-[12px] font-extrabold {{ $n < $step ? 'bg-primary text-white' : ($n === $step ? 'bg-primary text-white' : 'bg-line text-muted') }}">{{ $n < $step ? '✓' : $n }}</span>
                            {{ $label }}
                        </li>
                        @if ($n < 3)<li aria-hidden="true" class="w-6 lg:w-10 h-px bg-line"></li>@endif
                    @endforeach
                </ol>
                <span class="flex items-center gap-1.5 text-[12px] lg:text-[13px] font-semibold text-muted">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
                    Checkout aman
                </span>
            </div>
            <p class="sm:hidden text-center text-[12px] font-semibold text-muted pb-2">Langkah {{ $step }} dari 3 ·
                {{ [1 => 'Data diri', 2 => 'Pembayaran', 3 => 'Mulai belajar'][$step] }}</p>
        </header>
    @else
    {{-- Navbar ringkas (Desain D): logo, Katalog Kelas, Bantuan, Kebijakan Privasi (L-20), Masuk. Tanpa JS: menu ponsel memakai <details>. --}}
    <header class="bg-white">
        <div class="max-w-[1200px] mx-auto px-4 lg:px-6 py-2 lg:py-3 flex items-center justify-between gap-3">
            <a href="{{ route('courses.index') }}" class="flex items-center gap-2.5 font-extrabold text-ink text-[16px] lg:text-[18px] min-h-[44px]">
                <img src="{{ asset('img/TE.png') }}" alt="" width="36" height="36" class="w-8 h-8 lg:w-9 lg:h-9 rounded-[9px]">
                <span>LMS Trilogika</span>
            </a>

            <nav class="flex items-center gap-1 lg:gap-2 font-bold text-[15px]" aria-label="Menu utama">
                <a href="{{ route('courses.index') }}" class="hidden lg:flex items-center min-h-[44px] px-3.5 text-body hover:text-primary">Katalog Kelas</a>
                <a href="{{ route('help-center.index') }}" class="hidden lg:flex items-center min-h-[44px] px-3.5 text-body hover:text-primary">Bantuan</a>
                <a href="{{ route('privacy') }}" class="hidden lg:flex items-center min-h-[44px] px-3.5 text-body hover:text-primary">Kebijakan Privasi</a>

                @auth
                    <a href="{{ Gate::allows('panel.masuk') ? route('admin.dashboard') : route('dashboard') }}"
                        class="flex items-center min-h-[44px] px-3 lg:px-4 border-2 border-primary rounded-[10px] text-primary text-[14px] lg:text-[15px] hover:bg-primary-tint">Dasbor</a>
                @else
                    <a href="{{ route('login') }}"
                        class="flex items-center min-h-[44px] px-3 lg:px-4 border-2 border-primary rounded-[10px] text-primary text-[14px] lg:text-[15px] hover:bg-primary-tint">Masuk</a>
                @endauth

                <details class="relative lg:hidden">
                    <summary aria-label="Menu" class="list-none [&::-webkit-details-marker]:hidden w-11 h-11 flex items-center justify-center cursor-pointer">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#070D1B" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                    </summary>
                    <div class="absolute right-0 top-12 z-40 w-48 bg-white rounded-xl shadow-lg border border-line py-2">
                        <a href="{{ route('courses.index') }}" class="flex items-center min-h-[44px] px-4 text-body hover:bg-soft-gray">Katalog Kelas</a>
                        <a href="{{ route('help-center.index') }}" class="flex items-center min-h-[44px] px-4 text-body hover:bg-soft-gray">Bantuan</a>
                        <a href="{{ route('privacy') }}" class="flex items-center min-h-[44px] px-4 text-body hover:bg-soft-gray">Kebijakan Privasi</a>
                    </div>
                </details>
            </nav>
        </div>
    </header>

    @endif

    <main>
        {{ $slot }}
    </main>

    @if ($withFooter)
        {{-- Ruang bawah untuk bar beli ponsel (E4): tetap ada walau bar tersembunyi, jadi tidak ada pergeseran tata letak. --}}
        <footer data-program-footer class="bg-white pb-[calc(88px+env(safe-area-inset-bottom))] lg:pb-0">
            <div class="max-w-[1200px] mx-auto px-4 lg:px-6 py-6 flex flex-col lg:flex-row gap-3 lg:gap-4 lg:items-center lg:justify-between text-[14px] lg:text-[15px] text-center lg:text-left">
                <span class="font-extrabold text-ink">TE · LMS Trilogika</span>
                <span class="flex justify-center gap-5">
                    <a href="{{ route('courses.index') }}" class="text-body font-semibold hover:text-primary min-h-[44px] inline-flex items-center">Katalog Kelas</a>
                    <a href="{{ route('help-center.index') }}" class="text-body font-semibold hover:text-primary min-h-[44px] inline-flex items-center">Bantuan</a>
                </span>
                <span class="text-muted">© {{ date('Y') }} Trilogika Edutama ·
                    <a href="{{ route('privacy') }}" class="underline hover:text-primary">Kebijakan privasi</a> ·
                    <button type="button" data-consent-open class="underline hover:text-primary min-h-[44px]">Cookie</button></span>
            </div>
        </footer>
    @endif

    @stack('scripts')
    <x-tracking.scripts />
</body>
</html>
