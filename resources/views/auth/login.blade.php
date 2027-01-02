<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - {{ config('app.name', 'Trilogika Edutama') }}</title>
    @include('layouts.partials.identitas')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>

<body class="font-sans antialiased bg-white text-gray-800">

    <div class="min-h-screen flex">

        <!-- Kolom Kiri: Form -->
        <div class="w-full lg:w-1/2 flex flex-col justify-center px-8 sm:px-16 md:px-24 xl:px-32 relative">

            <!-- Logo -->
            <div class="absolute top-8 left-8 sm:left-16 md:left-24 xl:left-32">
                <a href="/">
                    <img src="{{ asset('img/TE.png') }}" alt="Logo" class="h-10">
                </a>
            </div>

            <div class="w-full max-w-md mx-auto !mt-24 lg:mt-0">
                <!-- Headers -->
                <div class="mb-10">
                    <h1 class="text-[28px] font-bold text-gray-900 mb-2">Selamat Datang Kembali! 👋</h1>
                    <p class="text-gray-500 text-sm">Silakan masuk ke akun Anda untuk melanjutkan belajar.</p>
                </div>

                <!-- Session Status -->
                <x-auth-session-status class="mb-4" :status="session('status')" />

                <!-- Form -->
                <form method="POST" action="{{ route('login') }}" class="space-y-4">
                    @csrf

                    <!-- Email -->
                    <div>
                        <input id="email" type="email" name="email" placeholder="Email" value="{{ old('email', request('email')) }}"
                            required autofocus autocomplete="username"
                            class="w-full px-4 py-3.5 rounded-xl border border-gray-200 focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 transition-colors shadow-sm">
                        @error('email') <span class="text-red-500 text-xs mt-1">{{ $message }}</span> @enderror
                    </div>

                    <!-- Kata Sandi -->
                    <div>
                        <input id="password" type="password" name="password" placeholder="Kata Sandi" required
                            autocomplete="current-password"
                            class="w-full px-4 py-3.5 rounded-xl border border-gray-200 focus:outline-none focus:border-orange-500 focus:ring-1 focus:ring-orange-500 transition-colors shadow-sm">
                        @error('password') <span class="text-red-500 text-xs mt-1">{{ $message }}</span> @enderror
                    </div>

                    <!-- Ingat Saya & Lupa Kata Sandi -->
                    <div class="flex items-center justify-between pt-2">
                        <label for="remember_me" class="inline-flex items-center cursor-pointer max-md:-my-3 max-md:py-3">
                            <input id="remember_me" type="checkbox" name="remember"
                                class="rounded border-gray-300 text-[#800020] shadow-sm focus:ring-[#800020] w-4 h-4 cursor-pointer">
                            <span class="ms-2 text-sm text-gray-600 font-medium">{{ __('Remember me') }}</span>
                        </label>

                        @if (Route::has('password.request'))
                            <a class="text-sm font-semibold text-[#800020] hover:underline max-md:-my-3 max-md:py-3"
                                href="{{ route('password.request') }}">
                                Lupa Kata Sandi?
                            </a>
                        @endif
                    </div>

                    <!-- Tombol Login -->
                    <div class="pt-4">
                        <button type="submit"
                            class="w-full py-4 px-4 bg-[#800020] hover:bg-[#EA4335] text-white font-bold rounded-xl transition-colors shadow-md">
                            Masuk
                        </button>
                    </div>
                </form>

                <!-- Divider -->
                <div class="mt-6 flex items-center justify-center">
                    <div class="border-t border-gray-200 flex-grow"></div>
                    <!-- <span class="px-3 text-xs font-semibold text-gray-400">ATAU MASUK DENGAN</span> -->
                    <div class="border-t border-gray-200 flex-grow"></div>
                </div>

                <!-- Google Sign In -->
                <!-- <div class="mt-6">
                    <a href="#"
                        class="w-full flex items-center justify-center gap-3 py-3.5 px-4 border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors font-semibold text-sm text-gray-600 shadow-sm">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path
                                d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"
                                fill="#4285F4" />
                            <path
                                d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"
                                fill="#34A853" />
                            <path
                                d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"
                                fill="#FBBC05" />
                            <path
                                d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"
                                fill="#EA4335" />
                        </svg>
                        Google
                    </a>
                </div> -->

                <!-- Register Link -->
                <div class="mt-8 text-center text-sm font-medium text-gray-500 pb-10">
                    Belum punya akun? <a href="{{ route('register') }}"
                        class="text-[#800020] font-bold hover:underline">Daftar Sekarang</a>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Gambar -->
        <div class="hidden lg:block lg:w-1/2 min-h-screen p-4 xl:p-6 sticky top-0">
            <div class="w-full h-full rounded-[2rem] overflow-hidden relative">
                {{-- L-16c (T9, T10): kolom ini hidden di bawah lg; <picture> + GIF 1x1 mencegah unduhan di HP (display:none tidak cukup). --}}
                <picture>
                    <source media="(min-width: 1024px)" type="image/webp" sizes="max(50vw, 100vh)"
                        srcset="{{ asset('img/symposium/images/hero/hero3-640.webp') }} 640w, {{ asset('img/symposium/images/hero/hero3-960.webp') }} 960w, {{ asset('img/symposium/images/hero/hero3-1024.webp') }} 1024w">
                    <source media="(min-width: 1024px)" srcset="{{ asset('img/symposium/images/hero/hero3.jpeg') }}">
                    <img src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="Background" width="1024" height="1024"
                        decoding="async" fetchpriority="high" class="w-full h-full object-cover object-center filter brightness-[0.95]">
                </picture>
                <!-- Optional highlight overlay -->
                <div class="absolute inset-0 bg-gradient-to-t from-gray-900/40 via-transparent to-transparent"></div>
            </div>
        </div>

    </div>
</body>

</html>