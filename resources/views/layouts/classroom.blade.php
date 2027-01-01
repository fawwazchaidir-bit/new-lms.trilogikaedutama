<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="lg:h-full">

<head>
    <meta charset="utf-8">
    {{-- L-16a: viewport-fit=cover supaya env(safe-area-inset-*) bernilai di iPhone berponi. TANPA user-scalable/maximum-scale: peserta tetap bisa memperbesar halaman. --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }} - Classroom</title>
    @include('layouts.partials.identitas')

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

{{-- L-16a: kunci tinggi (h-full overflow-hidden) hanya dari lg ke atas. Di bawah lg DOKUMEN yang bergulir, supaya header dan bar bawah bisa sticky. --}}
<body class="font-sans antialiased bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 lg:h-full lg:overflow-hidden">

    <!-- Classroom Layout: Sidebar + Main Content -->
    <div class="kelas-wadah flex flex-col lg:h-full">
        <!-- Minimal Header -->
        <header
            class="kelas-header sticky top-0 z-30 h-[52px] bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between gap-2 pl-[max(0.75rem,env(safe-area-inset-left))] pr-[max(0.75rem,env(safe-area-inset-right))] flex-shrink-0 lg:static lg:z-20 lg:h-16 lg:px-4">
            <div class="flex items-center gap-1 min-w-0 flex-1 lg:flex-initial lg:gap-4">
                <a href="{{ Gate::allows('panel.masuk') ? route('admin.dashboard') : route('dashboard') }}"
                    aria-label="Kembali ke dashboard"
                    class="text-gray-500 hover:text-indigo-600 transition-colors -ml-2 inline-flex h-11 w-11 flex-shrink-0 items-center justify-center lg:ml-0 lg:h-auto lg:w-auto">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                </a>
                {{-- L-16a: di bawah lg judul pelajaran (dan modul/kursus) dari komponen kelas; dari lg ke atas h1 "Classroom" seperti semula. --}}
                <div class="min-w-0 flex-1 lg:hidden">
                    <h1 class="truncate text-[15px] font-bold leading-tight text-gray-900 dark:text-white">@yield('judul-kelas', 'Classroom')</h1>
                    @if(trim($__env->yieldContent('subjudul-kelas')) !== '')
                        <p class="truncate text-xs leading-tight text-gray-500 dark:text-gray-400">@yield('subjudul-kelas')</p>
                    @endif
                </div>
                <h1 class="font-bold text-lg hidden lg:block truncate max-w-md">@yield('title', 'Classroom')</h1>
            </div>

            <div class="flex items-center gap-2 flex-shrink-0 lg:gap-3">
                {{-- L-16a: tombol Materi menggantikan baris "Menu Materi" di bawah header. Membuka panel lewat peristiwa window (panel ada di komponen kelas). --}}
                <div class="lg:hidden" x-data="{ terbuka: false }" @materi-status.window="terbuka = $event.detail">
                    <button type="button" id="tombol-materi" @click="$dispatch('materi-buka')" aria-haspopup="dialog"
                        aria-controls="menu-materi" :aria-expanded="terbuka ? 'true' : 'false'"
                        class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3 text-sm font-semibold text-gray-700 transition-colors hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"></path>
                        </svg>
                        <span>Materi</span>
                    </button>
                </div>

                <!-- User Dropdown (Simplified) -->
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" type="button" aria-haspopup="true" :aria-expanded="open ? 'true' : 'false'"
                        class="flex items-center justify-center gap-2 min-h-[44px] min-w-[44px] text-sm font-medium text-gray-700 hover:text-indigo-600 transition-colors lg:min-h-0 lg:min-w-0">
                        {{-- L-16a: nama lengkap disembunyikan di bawah lg (tetap terbaca pembaca layar); inisial tetap tampil. --}}
                        <span class="sr-only lg:not-sr-only">{{ Auth::user()->name }}</span>
                        <!-- <img class="w-8 h-8 rounded-full object-cover border border-gray-200"
                            src="https://ui-avatars.com/api/?name={{ urlencode(Auth::user()->name) }}&background=random"
                            alt="Avatar"> -->
                        <div
                            class="w-6 h-6 bg-primary rounded-full flex items-center justify-center text-white text-xs font-bold">
                            {{ mb_substr(Auth::user()->name, 0, 1) }}
                        </div>
                    </button>
                    <div x-show="open" @click.away="open = false"
                        class="absolute right-0 mt-2 w-48 bg-white dark:bg-gray-800 rounded-xl shadow-lg border border-gray-100 dark:border-gray-700 py-1 z-50 overflow-hidden"
                        style="display: none;">
                        <a href="{{ Gate::allows('panel.masuk') ? route('admin.dashboard') : route('dashboard') }}"
                            class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Dashboard</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                class="block w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-gray-50">Log
                                Out</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Workspace -->
        <main class="flex-1 flex min-w-0 relative lg:overflow-hidden">
            <!-- Flash Messages -->
            @if(session()->has('success') || session()->has('error') || session()->has('info'))
                <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)"
                    class="fixed top-[calc(var(--kelas-header)+1rem)] left-1/2 transform -translate-x-1/2 z-50 px-6 py-3 rounded-lg shadow-lg flex items-center gap-3 transition-all duration-300 lg:absolute lg:top-4"
                    :class="{
                                        'bg-emerald-500 text-white': '{{ session('success') }}',
                                        'bg-red-500 text-white': '{{ session('error') }}',
                                        'bg-blue-500 text-white': '{{ session('info') }}'
                                    }">

                    @if(session('success'))
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                        <span>{{ session('success') }}</span>
                    @elseif(session('error'))
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span>{{ session('error') }}</span>
                    @elseif(session('info'))
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span>{{ session('info') }}</span>
                    @endif

                    <button @click="show = false" class="ml-2 hover:bg-black/10 rounded-full p-1">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                            </path>
                        </svg>
                    </button>
                </div>
            @endif

            {{ $slot }}
        </main>
    </div>

    @stack('scripts')
    @livewireScripts
</body>

</html>
