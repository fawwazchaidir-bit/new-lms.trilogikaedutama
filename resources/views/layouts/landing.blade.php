<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Training Center - Platform Pelatihan Profesional</title>
        @include('layouts.partials.identitas')

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">

        <!-- Styles / Scripts -->
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
            <style>
                /* ! tailwindcss v3.4.17 | MIT License | https://tailwindcss.com */
                /* Tailwind CSS will be compiled */
            </style>
        @endif
    </head>
    <body class="font-sans antialiased bg-cream-50 text-gray-900 scroll-smooth">
        <!-- Navbar -->
        <x-navbar />

        <!-- Hero Section -->
        <x-hero-section />

        <!-- Learning Path Section -->
        <x-learning-path />

        <!-- Testimonial Section -->
        <x-testimonial />

        <!-- How It Works Section -->
        <x-how-it-works />

        <!-- Footer -->
        <x-footer />

        <!-- Floating WhatsApp Button -->
        <x-floating-whatsapp />
    </body>
</html>
