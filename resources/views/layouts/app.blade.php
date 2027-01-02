<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', config('app.name', 'LMS'))</title>
    @include('layouts.partials.identitas')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles

    <style>
        [x-cloak] {
            display: none !important;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "Roboto", sans-serif;
        }

        /* Preloader Styles */
        #preloader {
            position: fixed;
            inset: 0;
            z-index: 9999;
            overflow: hidden;
            background-color: #f3f4f6;
            /* bg-gray-200 to match body */
            transition: all 0.6s ease-out;
            width: 100%;
            height: 100vh;
            height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        #preloader:before,
        #preloader:after {
            content: "";
            position: absolute;
            border: 4px solid #4f46e5;
            /* indigo-600 */
            border-radius: 50%;
            animation: animate-preloader 2s cubic-bezier(0, 0.2, 0.8, 1) infinite;
        }

        #preloader:after {
            animation-delay: -0.5s;
        }

        @keyframes animate-preloader {
            0% {
                width: 10px;
                height: 10px;
                opacity: 1;
            }

            100% {
                width: 72px;
                height: 72px;
                opacity: 0;
            }
        }
    </style>
    {{-- Tanpa JavaScript preloader tidak pernah hilang. Harus SESUDAH aturan #preloader di atas (spesifisitas sama, yang belakangan menang). --}}
    <noscript><style>#preloader { display: none; }</style></noscript>
</head>

<body class="bg-gray-200">
    <!-- Preloader -->
    <div id="preloader"></div>
    <script>
        // Preloader (L-16c): hilang pada DOMContentLoaded atau paling lama 1,5 detik, TIDAK menunggu semua gambar (event load).
        // Skrip ini sengaja ditaruh tepat sesudah #preloader: batas 1,5 detik mulai dihitung sebelum skrip/gambar lain diunduh.
        (function () {
            var preloader = document.getElementById('preloader');
            if (!preloader) return;
            var hidden = false;
            var hide = function () {
                if (hidden) return;
                hidden = true;
                preloader.style.pointerEvents = 'none'; // selama memudar jangan menahan sentuhan/klik
                preloader.style.opacity = '0';
                setTimeout(function () { preloader.remove(); }, 600); // tunggu transisi selesai
            };
            if (document.readyState !== 'loading') { hide(); } else { document.addEventListener('DOMContentLoaded', hide); }
            setTimeout(hide, 1500);
        })();
    </script>

    <div class="flex h-screen supports-[height:100dvh]:h-[100dvh] bg-gray-200" x-data="{ sidebarOpen: false }" x-cloak>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- Header -->
            <header class="flex items-center justify-between px-6 py-4 bg-white border-b-4 border-indigo-600">
                <div class="flex items-center">
                    <a href="{{ route('dashboard') }}" class="flex items-center">
                        <svg class="w-8 h-8 mr-2" viewBox="0 0 512 512" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path
                                d="M364.61 390.213C304.625 450.196 207.37 450.196 147.386 390.213C117.394 360.22 102.398 320.911 102.398 281.6C102.398 242.291 117.394 202.981 147.386 172.989C147.386 230.4 153.6 281.6 230.4 307.2C230.4 256 256 102.4 294.4 76.7999C320 128 334.618 142.997 364.608 172.989C394.601 202.981 409.597 242.291 409.597 281.6C409.597 320.911 394.601 360.22 364.61 390.213Z"
                                fill="#4C51BF" stroke="#4C51BF" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round" />
                            <path
                                d="M201.694 387.105C231.686 417.098 280.312 417.098 310.305 387.105C325.301 372.109 332.8 352.456 332.8 332.8C332.8 313.144 325.301 293.491 310.305 278.495C295.309 263.498 288 256 275.2 230.4C256 243.2 243.201 320 243.201 345.6C201.694 345.6 179.2 332.8 179.2 332.8C179.2 352.456 186.698 372.109 201.694 387.105Z"
                                fill="#4C51BF" />
                        </svg>
                        <span class="text-xl font-semibold text-gray-700">LMS Trilogika</span>
                    </a>
                </div>

                <div class="flex items-center">
                    <button class="flex mx-4 text-gray-600 focus:outline-none">
                        <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path
                                d="M15 17H20L18.5951 15.5951C18.2141 15.2141 18 14.6973 18 14.1585V11C18 8.38757 16.3304 6.16509 14 5.34142V5C14 3.89543 13.1046 3 12 3C10.8954 3 10 3.89543 10 5V5.34142C7.66962 6.16509 6 8.38757 6 11V14.1585C6 14.6973 5.78595 15.2141 5.40493 15.5951L4 17H9M15 17V18C15 19.6569 13.6569 21 12 21C10.3431 21 9 19.6569 9 18V17M15 17H9"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </button>

                    <div class="relative" x-data="{ dropdownOpen: false }">
                        <button @click="dropdownOpen = !dropdownOpen"
                            class="relative z-10 block w-8 h-8 overflow-hidden rounded-full shadow focus:outline-none">
                            <div
                                class="w-full h-full bg-indigo-600 flex items-center justify-center text-white font-bold text-sm">
                                {{ mb_substr(auth()->user()->name, 0, 1) }}</div>
                        </button>

                        <div x-show="dropdownOpen" @click="dropdownOpen = false"
                            class="fixed inset-0 z-10 w-full h-full"></div>

                        <div x-show="dropdownOpen" x-transition:enter="transition duration-150 ease-out transform"
                            x-transition:enter-start="scale-95 opacity-0" x-transition:enter-end="scale-100 opacity-100"
                            x-transition:leave="transition duration-150 ease-in transform"
                            x-transition:leave-start="scale-100 opacity-100" x-transition:leave-end="scale-95 opacity-0"
                            class="absolute right-0 z-20 w-48 py-2 mt-2 bg-white rounded-md shadow-xl">
                            <a href="{{ route('profile.edit') }}"
                                class="block px-4 py-2 text-sm text-gray-700 hover:bg-indigo-600 hover:text-white">Profile</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit"
                                    class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-indigo-600 hover:text-white">Log
                                    out</button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Main Content Area -->
            <main class="flex-1 overflow-y-auto bg-gray-200">
                <div class="container mx-auto px-6 py-8">
                    @yield('content')
                    {{ $slot ?? '' }}
                </div>
            </main>
        </div>
    </div>

    @livewireScripts
    <script>
        Livewire.hook('commit.response', ({ respond, skip }) => {
            respond();
            setTimeout(() => {
                document.querySelectorAll('[style*="z-index"]').forEach(el => {
                    if (el.style.zIndex) {
                        el.style.zIndex = Math.max(el.style.zIndex, 9999);
                    }
                });
            }, 0);
        });
    </script>
    @stack('scripts')
</body>

</html>