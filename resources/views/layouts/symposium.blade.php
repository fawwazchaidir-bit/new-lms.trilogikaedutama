<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="shortcut icon" href="{{ asset('img/TE.png') }}" type="image/x-icon">
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <title>{{ $title ?? config('app.name', 'LMS Trilogika') }}</title>
    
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