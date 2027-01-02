@if(config('terjemahan.aktif'))
    <x-frontend.pilihan-bahasa-skrip />
@endif
<header id="header" class="fixed top-0 left-0 w-full z-50 transition-all duration-300 py-4" x-data="{ 
        scrolled: false,
        mobileMenuOpen: false, 
        userDropdownOpen: false 
    }" @scroll.window="scrolled = (window.pageYOffset > 80)"
    :class="{ 'bg-white shadow-lg dark:bg-secondary': scrolled }">
    <div class="container mx-auto px-7 max-w-[75rem]">
        <div class="flex items-center justify-between">
            <!-- Logo -->
            <a href="{{ url('/') }}" class="flex items-center space-x-2">
                <img src="{{ asset('img/TE.png') }}" alt="Logo" class="w-10 h-10">
                <span class="text-md font-bold text-midnight-navy dark:text-white" translate="no">LMS Trilogika</span>
            </a>

            <!-- Navigation -->
            {{-- Pilihan bahasa menyala: jarak antartautan 24 px (bukan 32 px) supaya menu tidak patah baris di 1024 px; gap flex tidak menghitung elemen display:none. --}}
            <nav class="hidden lg:flex items-center {{ config('terjemahan.aktif') ? 'gap-6' : 'space-x-8' }}">
                <a href="{{ url('/') }}"
                    class="text-midnight-navy dark:text-white font-sm hover:text-primary transition">Beranda</a>
                <a href="{{ url('/courses') }}"
                    class="text-midnight-navy dark:text-white font-sm hover:text-primary transition">Katalog Kelas</a>
                <a href="{{ route('about') }}"
                    class="text-midnight-navy dark:text-white font-sm hover:text-primary transition">Tentang Kami</a>
                <a href="{{ url('/help-center') }}"
                    class="text-midnight-navy dark:text-white font-sm hover:text-primary transition">Bantuan</a>
                {{-- L-20: sejajar dengan Katalog Kelas dan Bantuan (permintaan pemilik); footer tetap memuat tautan yang sama. --}}
                <a href="{{ route('privacy') }}"
                    class="text-midnight-navy dark:text-white font-sm hover:text-primary transition">Kebijakan Privasi</a>
            </nav>

            <!-- Auth Buttons -->
            <div class="flex items-center {{ config('terjemahan.aktif') ? 'gap-4' : 'space-x-4' }}">
                <x-frontend.pilihan-bahasa />
                @auth
                    <!-- User Dropdown -->
                    <div class="relative">
                        <button @click="userDropdownOpen = !userDropdownOpen" @click.away="userDropdownOpen = false" translate="no"
                            class="flex items-center gap-2 text-midnight-navy dark:text-white text-sm hover:text-primary transition">
                            <div
                                class="w-6 h-6 bg-primary rounded-full flex items-center justify-center text-white text-xs font-bold">
                                {{ mb_substr(Auth::user()->name, 0, 1) }}
                            </div>
                            {{-- L-20: label menu kini bahasa Indonesia (lebih panjang); nama akun dipotong agar navbar tidak patah baris di lebar 1024 px (nama lengkap ada di title). --}}
                            {{-- Pilihan bahasa menyala: nama akun dipotong lebih pendek (5,5 rem) di 1024-1279 px supaya menu tidak patah baris; dari 1280 px tetap 8 rem. --}}
                            <span class="hidden md:block truncate {{ config('terjemahan.aktif') ? 'max-w-[5.5rem] xl:max-w-[8rem]' : 'max-w-[8rem]' }}" title="{{ Auth::user()->name }}">{{ Auth::user()->name }}</span>
                            <svg class="w-4 h-4 ml-1" :class="{'rotate-180': userDropdownOpen}" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7">
                                </path>
                            </svg>
                        </button>
                        <div x-show="userDropdownOpen" x-transition:enter="transition ease-out duration-100"
                            x-transition:enter-start="transform opacity-0 scale-95"
                            x-transition:enter-end="transform opacity-100 scale-100"
                            x-transition:leave="transition ease-in duration-75"
                            x-transition:leave-start="transform opacity-100 scale-100"
                            x-transition:leave-end="transform opacity-0 scale-95"
                            class="absolute right-0 mt-2 w-48 bg-white dark:bg-secondary rounded-lg shadow-lg py-2 z-50">
                            @can('panel.masuk')
                                <a href="{{ route('admin.dashboard') }}"
                                    class="block px-4 py-2 text-sm text-midnight-navy dark:text-white hover:bg-gray-100 dark:hover:bg-gray-700">Dasbor</a>
                            @else
                                <a href="{{ url('/dashboard') }}"
                                    class="block px-4 py-2 text-sm text-midnight-navy dark:text-white hover:bg-gray-100 dark:hover:bg-gray-700">Dasbor</a>
                            @endcan
                            <a href="{{ route('profile.edit') }}"
                                class="block px-4 py-2 text-sm text-midnight-navy dark:text-white hover:bg-gray-100 dark:hover:bg-gray-700">Ubah
                                Profil</a>
                            <hr class="my-1 border-gray-200 dark:border-gray-700">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit"
                                    class="w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-gray-100 dark:hover:bg-gray-700">Keluar</button>
                            </form>
                        </div>
                    </div>
                @else
                    <a href="{{ route('login') }}"
                        class="text-primary font-medium hover:text-primary/80 transition hidden lg:block">Masuk</a>
                    <a href="{{ route('register') }}"
                        class="inline-flex items-center gap-2 bg-primary text-white py-2 px-4 rounded-full font-medium hover:bg-primary/90 transition hidden lg:block">Daftar</a>
                    <!-- <a href="{{ route('register') }}"
                                    class="btn-primary text-sm py-2 px-4 !rounded-full !hidden md:!inline-flex items-center justify-center">Sign
                                    Up</a> -->
                @endauth

                <!-- Mobile Menu Toggle -->
                <button @click="$dispatch('open-mobile-menu')" class="lg:hidden p-2.5 -m-0.5" aria-label="Buka menu">
                    <svg class="w-6 h-6 text-midnight-navy dark:text-white" fill="none" stroke="currentColor"
                        viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
            </div>
        </div>
    </div>
</header>