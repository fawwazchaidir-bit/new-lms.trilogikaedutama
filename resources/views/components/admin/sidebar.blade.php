<div :class="sidebarOpen ? 'translate-x-0 ease-out' : '-translate-x-full ease-in'"
    class="fixed inset-y-0 left-0 z-30 w-64 overflow-y-auto transition duration-300 transform bg-white lg:translate-x-0 lg:static lg:inset-0 shadow-xl border-r border-gray-100 flex flex-col">

    <!-- Header / Logo -->
    <div class="flex items-center justify-center mt-8 relative">
        <div class="flex items-center flex-col">
            <img src="{{ asset('img/TE.png') }}" alt="Logo" class="w-14 h-14 object-contain mb-2">
            <!-- Toggle Button for Mobile (Top Right of Sidebar) -->
            <button @click="sidebarOpen = false" aria-label="Tutup menu navigasi"
                class="absolute top-0 right-0 p-2.5 -m-2.5 text-gray-500 hover:text-gray-900 lg:hidden focus:outline-none">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                    </path>
                </svg>
            </button>
        </div>
    </div>

    <!-- User Profile Section -->
    <!-- <div class="flex flex-col items-center mt-4 px-4">
        <div
            class="w-12 h-12 bg-cyan-500 rounded-full flex items-center justify-center text-white text-xl font-bold mb-2 shadow-sm">
            @if(Auth::user()->profile_photo_path)
                <img src="{{ Storage::url(Auth::user()->profile_photo_path) }}" alt="{{ Auth::user()->name }}"
                    class="w-full h-full rounded-full object-cover">
            @else
                <img src="{{ asset('img/user.svg') }}" alt="{{ Auth::user()->name }}"
                    class="w-full h-full rounded-full object-cover">
            @endif
        </div>
        <h3 class="text-gray-900 font-bold text-center text-sm leading-tight">{{ Auth::user()->name }}</h3>
        <p class="text-gray-500 text-xs mt-1 capitalize">{{ Auth::user()->roles->pluck('name')->first() ?? 'Admin' }}
        </p>
    </div> -->

    <!-- Navigation -->
    {{-- L-13a: setiap item mengikuti Gate yang sama dengan rutenya (App\Support\Kewenangan), bukan pemeriksaan peran. Instruktur hanya melihat
         Dashboard, Kursus Saya, dan Pengaturan Profil; item lain tidak dirender DAN rutenya 403. Penanda data-nav-* dipertahankan. --}}
    <div class="px-4 mt-8 flex-1">
        <h4 class="text-xs text-gray-900 mb-4 px-4 uppercase tracking-wider">Menu</h4>
        <nav class="space-y-2">

            <!-- Dashboard -->
            <a href="{{ route('admin.dashboard') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.dashboard') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.dashboard') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                </svg>
                <span class="mx-8 text-sm">Dashboard</span>
            </a>

            <!-- Courses (instruktur: Kursus Saya, hanya kursus miliknya) -->
            @can('kursus.lihat-daftar')
            <a href="{{ route('admin.courses.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.courses.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.courses.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                </svg>
                <span class="mx-8 text-sm">{{ Gate::allows('kursus.lihat-semua') ? 'Courses' : 'Kursus Saya' }}</span>
            </a>
            @endcan

            <!-- Categories -->
            @can('kategori.kelola')
            <a href="{{ route('admin.categories.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.categories.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.categories.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                </svg>
                <span class="mx-8 text-sm">Categories</span>
            </a>
            @endcan

            {{-- Bundles (disabled - belum diminta atasan)
            <a href="{{ route('admin.bundles.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.bundles.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.bundles.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                </svg>
                <span class="mx-8 text-sm">Bundles</span>
            </a>
            --}}

            @can('promo.kelola')
            <a href="{{ route('admin.promo-codes.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.promo-codes.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.promo-codes.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                </svg>
                <span class="mx-8 text-sm">Promo Codes</span>
            </a>
            @endcan

            <!-- Pembayaran -->
            @can('keuangan.lihat')
            <a href="{{ route('admin.transactions.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.transactions.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.transactions.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                </svg>
                <span class="mx-8 text-sm">Pembayaran</span>
            </a>
            @endcan

            <!-- Paket E (E8): permintaan penawaran In-House -->
            @can('inhouse.kelola')
            <a href="{{ route('admin.inhouse-requests.index') }}" data-nav-inhouse
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.inhouse-requests.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.inhouse-requests.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                </svg>
                <span class="mx-8 text-sm">Permintaan In-House</span>
            </a>
            @endcan

            <!-- L-1: outbox penjualan ke FMS -->
            @can('keuangan.lihat')
            <a href="{{ route('admin.fms-outbox.index') }}" data-nav-fms-outbox
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.fms-outbox.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.fms-outbox.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                <span class="mx-8 text-sm">Outbox FMS</span>
            </a>
            @endcan

            <!-- Enrollment -->
            @can('enrollment.kelola')
            <a href="{{ route('admin.enrollments.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.enrollments.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.enrollments.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                </svg>
                <span class="mx-8 text-sm">Enrollment</span>
            </a>
            @endcan

            <!-- Paket E (E13): Cek kode alumni -->
            @can('kode-alumni.lihat')
            <a href="{{ route('admin.alumni-codes.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.alumni-codes.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.alumni-codes.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                </svg>
                <span class="mx-8 text-sm">Kode Alumni</span>
            </a>
            @endcan

            <!-- Users -->
            @can('pengguna.kelola')
            <a href="{{ route('admin.users.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.users.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.users.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
                <span class="mx-8 text-sm">Users</span>
            </a>
            @endcan

            {{-- Notification Settings (disabled - belum diminta atasan)
            @role('admin')
            <a href="{{ route('admin.notification-settings') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.notification-settings') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.notification-settings') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
                <span class="mx-8 text-sm">Notifikasi</span>
            </a>
            @endrole
            --}}

            @can('pusat-bantuan.kelola')
            <!-- Settings Group -->
            @php
                // L-10: rute dicocokkan di PHP lalu dicetak sebagai nilai jadi. Atribut Alpine (x-data, :class) dijalankan browser sebagai
                // JavaScript, jadi kode PHP seperti request()->routeIs(...) tidak boleh ada di dalamnya ("Alpine Expression Error").
                $helpActive = request()->routeIs('admin.help.*');
                $settingsActive = request()->routeIs('admin.settings.*') || $helpActive;
            @endphp
            <div x-data="{ open: @js($settingsActive) }"
                class="space-y-1">
                <button @click="open = !open"
                    @class([
                        'flex items-center w-full space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 focus:outline-none',
                        'bg-secondary text-white shadow-md' => $settingsActive,
                        'text-gray-600 hover:bg-gray-100 hover:text-gray-900' => ! $settingsActive,
                    ])>
                    <svg @class(['w-5 h-5 flex-shrink-0', 'text-white' => $settingsActive, 'text-gray-500' => ! $settingsActive])
                        fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    <span @class(['mx-8 text-sm flex-1 text-left', 'text-gray-600' => ! $settingsActive])>Settings</span>
                    <svg class="w-4 h-4 transition-transform duration-200" :class="open ? 'transform rotate-180' : ''"
                        fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div x-show="open" class="space-y-1" style="display: none;">

                    <!-- Help Center (Nested Dropdown) -->
                    <div x-data="{ openHelp: @js($helpActive) }"
                        class="space-y-1">
                        <button @click="openHelp = !openHelp"
                            @class([
                                'flex items-center w-full px-4 py-3 rounded-lg transition-colors duration-200 pl-14 hover:bg-gray-100 focus:outline-none',
                                'text-indigo-600 font-semibold' => $helpActive,
                                'text-gray-600' => ! $helpActive,
                            ])>
                            <svg @class(['w-5 h-5 flex-shrink-0', 'text-indigo-600' => $helpActive, 'text-gray-500' => ! $helpActive])
                                fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span @class(['ml-3 text-sm flex-1 text-left', 'text-gray-600' => ! $helpActive])>Help Center</span>
                            <svg class="w-4 h-4 transition-transform duration-200"
                                :class="openHelp ? 'transform rotate-180' : ''" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>

                        <!-- Help Center Submenu -->
                        <div x-show="openHelp" class="space-y-1" style="display: none;">
                            <a href="{{ route('admin.help.categories') }}"
                                class="flex items-center px-4 py-2 text-sm rounded-lg transition-colors duration-200 pl-20 hover:text-gray-900 {{ request()->routeIs('admin.help.categories') ? 'text-indigo-600 font-semibold' : 'text-gray-500' }}">
                                <span
                                    class="w-1.5 h-1.5 rounded-full mr-2 {{ request()->routeIs('admin.help.categories') ? 'bg-indigo-600' : 'bg-gray-400' }}"></span>
                                Categories
                            </a>
                            <a href="{{ route('admin.help.articles') }}"
                                class="flex items-center px-4 py-2 text-sm rounded-lg transition-colors duration-200 pl-20 hover:text-gray-900 {{ request()->routeIs('admin.help.articles') ? 'text-indigo-600 font-semibold' : 'text-gray-500' }}">
                                <span
                                    class="w-1.5 h-1.5 rounded-full mr-2 {{ request()->routeIs('admin.help.articles') ? 'bg-indigo-600' : 'bg-gray-400' }}"></span>
                                Articles
                            </a>
                        </div>
                    </div>

                </div>
            </div>
            @endcan

            <!-- Pengaturan Profil: semua peran panel (instruktur hanya punya Dashboard, Kursus Saya, dan ini) -->
            <a href="{{ route('profile.edit') }}" data-nav-profil
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('profile.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('profile.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
                <span class="mx-8 text-sm">Pengaturan Profil</span>
            </a>

        </nav>
    </div>
</div>