<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', config('app.name', 'LMS')) - Admin</title>
    @include('layouts.partials.identitas')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles

    <!-- Trix Editor Assets (for Article Lessons) -->
    <link rel="stylesheet" type="text/css" href="https://unpkg.com/trix@2.0.8/dist/trix.css">
    <script type="text/javascript" src="https://unpkg.com/trix@2.0.8/dist/trix.umd.min.js"></script>

    <!-- SortableJS for Drag & Drop -->
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>

    <style>
        /* Trix Editor Customization */
        .trix-content {
            min-height: 300px;
            font-size: 1rem;
        }

        trix-toolbar .trix-button--icon {
            transform: scale(1.1);
        }

        trix-editor {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
        }

        trix-editor:empty:not(:focus)::before {
            color: #9ca3af;
        }

        trix-editor .attachment {
            display: inline-block;
        }

        trix-editor .attachment img {
            max-width: 100%;
            border-radius: 0.5rem;
        }

        /* Sortable Drag Styles */
        .sortable-ghost {
            opacity: 0.4;
            background: #c8ebfb;
        }

        .sortable-chosen {
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
        }

        .drag-handle {
            cursor: grab;
        }

        .drag-handle:active {
            cursor: grabbing;
        }

        /* 
    </style>

    <style>
        */ [x-cloak] {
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
            border: 4px solid #800020;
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

<body class="bg-gray-50 font-sans antialiased">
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

    <div class="flex h-screen supports-[height:100dvh]:h-[100dvh] overflow-hidden" x-data="{ sidebarOpen: false }" x-cloak>
        <!-- Backdrop for mobile -->
        <div x-show="sidebarOpen" @click="sidebarOpen = false"
            x-transition:enter="transition-opacity ease-linear duration-300" x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100" x-transition:leave="transition-opacity ease-linear duration-300"
            x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-20 bg-black opacity-50 lg:hidden"></div>

        <!-- Sidebar Component -->
        <x-admin.sidebar />

        <div class="flex-1 flex flex-col overflow-hidden relative">
            <!-- Navbar Component -->
            <x-admin.navbar />

            <!-- Main Content Area -->
            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50">
                <x-admin.midtrans-config-alert />
                <div class="container mx-auto px-6 py-8 max-lg:!px-4">
                    <x-admin.queue-alert />
                    @yield('content')
                    {{ $slot ?? '' }}
                </div>
            </main>
        </div>
    </div>

    <x-admin.toast />

    @livewireScripts
</body>

</html>