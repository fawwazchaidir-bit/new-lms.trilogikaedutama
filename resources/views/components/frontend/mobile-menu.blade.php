<div x-data="{ open: false }" @open-mobile-menu.window="open = true" class="relative z-50">

    <!-- Backdrop -->
    <div x-show="open" x-transition:enter="transition-opacity ease-linear duration-300"
        x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity ease-linear duration-300" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0" @click="open = false" class="fixed inset-0 bg-black/50"
        style="display: none;"></div>

    <!-- Menu Panel -->
    <div x-show="open" x-transition:enter="transition ease-in-out duration-300 transform"
        x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in-out duration-300 transform" x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="fixed right-0 top-0 h-full w-64 overflow-y-auto bg-white dark:bg-darkmode p-6 shadow-xl" style="display: none;">

        <div class="flex justify-between items-center mb-8">
            <span class="text-lg font-bold text-midnight-navy dark:text-white">Menu</span>
            <button @click="open = false" class="p-2.5 -m-0.5" aria-label="Tutup menu">
                <svg class="w-6 h-6 text-midnight-navy dark:text-white" fill="none" stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                    </path>
                </svg>
            </button>
        </div>

        <nav class="flex flex-col space-y-4">
            <a href="{{ url('/') }}"
                class="text-midnight-navy dark:text-white font-medium hover:text-primary transition">Beranda</a>
            <a href="{{ url('/courses') }}"
                class="text-midnight-navy dark:text-white font-medium hover:text-primary transition">Katalog Kelas</a>
            <a href="{{ route('about') }}"
                class="text-midnight-navy dark:text-white font-medium hover:text-primary transition">Tentang Kami</a>
            <a href="{{ url('/help-center') }}"
                class="text-midnight-navy dark:text-white font-medium hover:text-primary transition">Bantuan</a>
            <a href="{{ route('privacy') }}"
                class="text-midnight-navy dark:text-white font-medium hover:text-primary transition">Kebijakan Privasi</a>
            <hr class="my-4 border-gray-200 dark:border-gray-700">
            @auth
                @can('panel.masuk')
                    <a href="{{ route('admin.dashboard') }}" class="btn-primary text-center">Dasbor</a>
                @else
                    <a href="{{ url('/dashboard') }}" class="btn-primary text-center">Dasbor</a>
                @endcan
            @else
                <a href="{{ route('login') }}" class="btn-outline text-center">Masuk</a>
                <a href="{{ route('register') }}" class="btn-primary text-center">Daftar</a>
            @endauth
        </nav>
        <x-frontend.pilihan-bahasa hp />
    </div>
</div>