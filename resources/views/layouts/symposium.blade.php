<!doctype html>
<html lang="id" translate="no">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    {{-- Halaman publik LMS sudah berbahasa Indonesia: jangan menawarkan terjemahan otomatis peramban (ikon globe / bilah "Terjemahkan ke Bahasa Inggris"). --}}
    <meta name="google" content="notranslate">
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <title>{{ $title ?? config('app.name', 'LMS Trilogika') }}</title>
    @include('layouts.partials.identitas')
    
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="font-sans antialiased bg-white dark:bg-darkmode">
    
    <x-frontend.navbar />
    
    <x-frontend.mobile-menu />
    
    <!-- Main Content -->
    <main>
        {{ $slot }}
    </main>
    
    <x-frontend.footer />
    
    @stack('scripts')
    <x-tracking.scripts />
    @livewireScripts
</body>
</html>