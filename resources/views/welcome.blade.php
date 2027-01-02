<x-symposium-layout>
    <!-- Hero Section -->
    <section
        class="min-h-screen flex items-center pt-24 bg-gradient-to-br from-white to-red-200 dark:from-darkmode dark:to-secondary">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <img src="{{ asset('img/symposium/images/hero/bg-hero-multisquare.png') }}" alt="Student" width="1440" height="707" fetchpriority="high"
                class="absolute top-0 right-0 h-auto w-full overflow-hidden pointer-events-none">
            <div class="grid lg:grid-cols-2 gap-12 items-center">

                <div>
                    <p class="inline-block text-primary text-sm font-bold mb-4 relative">
                        <span class="relative z-10">Platform Pembelajaran Online</span>
                        <span class="absolute bottom-0 left-0 w-full h-2 bg-primary/20 z-0"></span>
                    </p>
                    <h1 class="text-4xl md:text-4xl font-bold text-midnight-navy dark:text-white mb-6">
                        Tingkatkan Skill Anda Bersama <span class="text-primary">Trilogika Edutama</span>
                    </h1>
                    <p class="text-base text-slate-blue dark:text-white/70 mb-8">
                        Akses ribuan course berkualitas dari instruktur profesional. Belajar kapan saja, di mana saja.
                    </p>
                    <div class="flex flex-wrap gap-4 mb-10">
                        <a href="{{ url('/courses') }}"
                            class="inline-flex items-center gap-2 bg-primary text-white py-4 px-8 rounded-lg font-medium hover:bg-primary/90 transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                                </path>
                            </svg>
                            Jelajahi Course
                        </a>
                        @guest
                            <a href="{{ route('register') }}"
                                class="inline-flex items-center gap-2 border border-primary text-primary py-4 px-8 rounded-lg font-medium hover:bg-primary hover:text-white transition">
                                Daftar Gratis
                            </a>
                        @endguest
                    </div>

                    <!-- Stats -->
                    <div class="grid grid-cols-3 gap-6">
                        <div class="text-left">
                            <p class="text-3xl md:text-4xl font-bold text-primary">500+</p>
                            <p class="text-slate-blue dark:text-white/60 text-sm">Total Kursus</p>
                        </div>
                        <div class="text-left">
                            <p class="text-3xl md:text-4xl font-bold text-primary">10K+</p>
                            <p class="text-slate-blue dark:text-white/60 text-sm">Alumni</p>
                        </div>
                        <div class="text-left">
                            <p class="text-3xl md:text-4xl font-bold text-primary">50+</p>
                            <p class="text-slate-blue dark:text-white/60 text-sm">Instruktur</p>
                        </div>
                    </div>
                </div>

                <div class="hidden lg:block">
                    <div class="absolute right-0 bottom-0 w-[900px] h-auto">
                        <!-- <div class="bg-electric-aqua rounded-tl-[10rem] rounded-br-[10rem] overflow-hidden"> -->
                        {{-- L-16c (T9, T10): gambar khusus desktop. <picture> + GIF 1x1: di bawah lg tidak ada <source> yang cocok, jadi TIDAK ada unduhan
                             (display:none pada pembungkus saja tidak mencegah <img src> diminta). WebP 640/960/1440 dibuat make-webp.php; PNG asli = cadangan. --}}
                        <picture>
                            <source media="(min-width: 1024px)" type="image/webp" sizes="900px"
                                srcset="{{ asset('img/symposium/images/hero/hero1-640.webp') }} 640w, {{ asset('img/symposium/images/hero/hero1-960.webp') }} 960w, {{ asset('img/symposium/images/hero/hero1-1440.webp') }} 1440w">
                            <source media="(min-width: 1024px)" srcset="{{ asset('img/symposium/images/hero/hero1.png') }}">
                            <img src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="Student" width="2400" height="1792"
                                decoding="async" fetchpriority="high" class="w-full h-auto object-contain">
                        </picture>
                        <!-- </div> -->
                        <!-- <div
                            class="absolute top-64 left-64 bg-light-yellow size-40 rounded-full shadow-lg p-4 flex flex-col items-center justify-center">
                            <p class="text-lg font-bold text-yellow-900 text-center">Sertifikasi</p>
                            <p class="text-sm text-yellow-800 text-center">BNSP</p>
                        </div> -->
                        <!-- Stats Floating -->
                        <div
                            class="absolute top-40 left-72 bg-white dark:bg-secondary p-6 md:p-3 lg:p-4 rounded-xl shadow-lg animate-float-fast z-20">
                            <p class="text-lg md:text-xl lg:text-2xl font-bold text-primary">99+</p>
                            <p class="text-[10px] md:text-xs text-slate-blue dark:text-white/60">Pembelajar Aktif
                            </p>
                        </div>

                        <div
                            class="absolute bottom-64 right-24 bg-white dark:bg-secondary p-2 md:p-3 lg:p-4 rounded-xl shadow-lg animate-float-medium z-20">
                            <p class="text-lg md:text-xl lg:text-2xl font-bold text-primary">19+</p>
                            <p class="text-[10px] md:text-xs text-slate-blue dark:text-white/60">Partner</p>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Featured Courses Section -->
    <section class="py-20 bg-white dark:bg-darkmode">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <div class="text-center mb-12">
                <h2 class="text-3xl md:text-4xl font-bold text-midnight-navy dark:text-white mb-4">Course Populer</h2>
                <p class="text-slate-blue dark:text-white/70 max-w-2xl mx-auto">Temukan course terbaik yang paling
                    banyak diminati oleh pelajar kami</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                @forelse($featuredCourses ?? [] as $course)
                    <a href="{{ url('/courses/' . $course->slug) }}"
                        class="course-card block bg-white dark:bg-secondary/50 rounded-xl overflow-hidden shadow-lg hover:shadow-xl transition-all hover:-translate-y-2">
                        <div class="aspect-square overflow-hidden">
                            @if($course->thumbnail)
                                <img src="{{ str_starts_with($course->thumbnail, 'http') ? $course->thumbnail : Storage::url($course->thumbnail) }}"
                                    alt="{{ $course->title }}" loading="lazy" decoding="async" class="w-full h-full object-cover">
                            @else
                                <div
                                    class="w-full h-full bg-gradient-to-br from-primary to-electric-aqua flex items-center justify-center">
                                    <svg class="w-16 h-16 text-white/50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                                        </path>
                                    </svg>
                                </div>
                            @endif
                        </div>
                        <div class="p-6">
                            <span
                                class="text-sm text-primary font-medium">{{ $course->category->name ?? 'Tanpa Kategori' }}</span>
                            <h3 class="text-lg font-bold text-midnight-navy dark:text-white mt-2 mb-3">{{ $course->title }}
                            </h3>
                            <p class="text-slate-blue dark:text-white/60 text-sm mb-4 line-clamp-2">
                                {{ Str::limit($course->description, 80) }}
                            </p>
                            <div class="flex items-center justify-between">
                                <span class="text-xl font-bold text-primary">
                                    @if($course->price > 0)
                                        Rp {{ number_format($course->price, 0, ',', '.') }}
                                    @else
                                        Gratis
                                    @endif
                                </span>
                                <span class="text-primary hover:text-primary/80 font-medium text-sm">
                                    Lihat Detail →
                                </span>
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="col-span-3 text-center py-12">
                        <p class="text-slate-blue">Belum ada course tersedia.</p>
                    </div>
                @endforelse
            </div>

            <div class="text-center mt-12">
                <a href="{{ url('/courses') }}"
                    class="inline-flex items-center gap-2 border border-primary text-primary py-3 px-6 rounded-lg font-medium hover:bg-primary hover:text-white transition">
                    Lihat Semua Course
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </a>
            </div>
        </div>
    </section>

    <!-- Learning Path Section -->
    <!-- <section class="py-20 bg-gradient-to-b from-blue-50 to-white dark:from-secondary dark:to-darkmode">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <div class="text-center mb-12">
                <h2 class="text-3xl md:text-4xl font-bold text-midnight-navy dark:text-white mb-4">Learning Path</h2>
                <p class="text-slate-blue dark:text-white/70 max-w-2xl mx-auto">
                    Semua kurikulum dirancang bersama para profesional dari industri. Kami telah dipercaya oleh berbagai
                    perusahaan teknologi terdepan sebagai partner resmi.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-12">
                
                <div
                    class="bg-white dark:bg-darkmode p-6 rounded-xl shadow-md hover:shadow-lg transition group cursor-pointer">
                    <div
                        class="w-14 h-14 bg-blue-100 dark:bg-blue-900/30 rounded-xl flex items-center justify-center mb-4 group-hover:scale-110 transition">
                        <svg class="w-7 h-7 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"></path>
                        </svg>
                    </div>
                    <h3 class="font-bold text-midnight-navy dark:text-white mb-2">Web Development</h3>
                    <p class="text-slate-blue dark:text-white/60 text-sm">Belajar HTML, CSS, JavaScript, React, dan
                        Node.js</p>
                </div>

                
                <div
                    class="bg-white dark:bg-darkmode p-6 rounded-xl shadow-md hover:shadow-lg transition group cursor-pointer">
                    <div
                        class="w-14 h-14 bg-green-100 dark:bg-green-900/30 rounded-xl flex items-center justify-center mb-4 group-hover:scale-110 transition">
                        <svg class="w-7 h-7 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z">
                            </path>
                        </svg>
                    </div>
                    <h3 class="font-bold text-midnight-navy dark:text-white mb-2">Machine Learning</h3>
                    <p class="text-slate-blue dark:text-white/60 text-sm">Python, TensorFlow, Data Science, dan AI</p>
                </div>

                
                <div
                    class="bg-white dark:bg-darkmode p-6 rounded-xl shadow-md hover:shadow-lg transition group cursor-pointer">
                    <div
                        class="w-14 h-14 bg-purple-100 dark:bg-purple-900/30 rounded-xl flex items-center justify-center mb-4 group-hover:scale-110 transition">
                        <svg class="w-7 h-7 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                        </svg>
                    </div>
                    <h3 class="font-bold text-midnight-navy dark:text-white mb-2">Mobile Development</h3>
                    <p class="text-slate-blue dark:text-white/60 text-sm">Flutter, React Native, Android, dan iOS</p>
                </div>

                
                <div
                    class="bg-white dark:bg-darkmode p-6 rounded-xl shadow-md hover:shadow-lg transition group cursor-pointer">
                    <div
                        class="w-14 h-14 bg-orange-100 dark:bg-orange-900/30 rounded-xl flex items-center justify-center mb-4 group-hover:scale-110 transition">
                        <svg class="w-7 h-7 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01">
                            </path>
                        </svg>
                    </div>
                    <h3 class="font-bold text-midnight-navy dark:text-white mb-2">DevOps & Cloud</h3>
                    <p class="text-slate-blue dark:text-white/60 text-sm">AWS, GCP, Docker, Kubernetes, dan CI/CD</p>
                </div>
            </div>

            <div class="text-center">
                <a href="{{ url('/courses') }}"
                    class="inline-flex items-center gap-2 bg-white dark:bg-secondary border border-gray-200 dark:border-gray-700 text-midnight-navy dark:text-white py-3 px-6 rounded-full font-medium hover:shadow-lg transition">
                    Semua Learning Path
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
                    </svg>
                </a>
            </div>
        </div>
    </section> -->

    <!-- Partners Section -->
    <!-- <section class="py-16 bg-white dark:bg-darkmode overflow-hidden">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <p class="text-center text-slate-blue dark:text-white/50 mb-8">Bekerja sama dengan tech principal global</p>
        </div>

        
        <div class="relative">
            <div class="flex animate-marquee space-x-12">
                
                <div
                    class="flex-shrink-0 flex items-center justify-center px-8 py-4 bg-gray-50 dark:bg-secondary rounded-lg min-w-[200px]">
                    <span class="text-slate-blue dark:text-white/70 font-medium">Meta Tech Provider</span>
                </div>
                <div
                    class="flex-shrink-0 flex items-center justify-center px-8 py-4 bg-gray-50 dark:bg-secondary rounded-lg min-w-[200px]">
                    <span class="font-bold text-xl">G</span>
                    <span class="ml-2 text-slate-blue dark:text-white/70">Google for Education Partner</span>
                </div>
                <div
                    class="flex-shrink-0 flex items-center justify-center px-8 py-4 border border-gray-200 dark:border-gray-700 rounded-lg min-w-[200px]">
                    <span class="text-midnight-navy dark:text-white font-medium">Microsoft AI Cloud Partner</span>
                </div>
                <div
                    class="flex-shrink-0 flex items-center justify-center px-8 py-4 bg-gray-50 dark:bg-secondary rounded-lg min-w-[200px]">
                    <span class="font-bold text-2xl text-blue-900 dark:text-blue-400">IBM</span>
                </div>
                <div
                    class="flex-shrink-0 flex items-center justify-center px-8 py-4 bg-gray-50 dark:bg-secondary rounded-lg min-w-[200px]">
                    <span class="text-midnight-navy dark:text-white font-medium">AWS Authorized Training Partner</span>
                </div>
                
                <div
                    class="flex-shrink-0 flex items-center justify-center px-8 py-4 bg-gray-50 dark:bg-secondary rounded-lg min-w-[200px]">
                    <span class="text-slate-blue dark:text-white/70 font-medium">Meta Tech Provider</span>
                </div>
                <div
                    class="flex-shrink-0 flex items-center justify-center px-8 py-4 bg-gray-50 dark:bg-secondary rounded-lg min-w-[200px]">
                    <span class="font-bold text-xl">G</span>
                    <span class="ml-2 text-slate-blue dark:text-white/70">Google for Education Partner</span>
                </div>
                <div
                    class="flex-shrink-0 flex items-center justify-center px-8 py-4 border border-gray-200 dark:border-gray-700 rounded-lg min-w-[200px]">
                    <span class="text-midnight-navy dark:text-white font-medium">Microsoft AI Cloud Partner</span>
                </div>
            </div>
        </div>
    </section> -->

    <!-- Alumni Stories Section -->
    <!-- <section class="py-20 bg-gradient-to-b from-white to-blue-50 dark:from-darkmode dark:to-secondary">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <div class="text-center mb-12">
                <h2 class="text-3xl md:text-4xl font-bold text-midnight-navy dark:text-white mb-4">Kisah Alumni</h2>
                <p class="text-slate-blue dark:text-white/70 max-w-2xl mx-auto">Dengarkan cerita dari alumni kami yang
                    telah berhasil meningkatkan karir mereka</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                
                <div class="bg-white dark:bg-secondary rounded-xl overflow-hidden shadow-lg">
                    <div class="relative aspect-video bg-gray-900">
                        <img src="{{ asset('img/symposium/images/testimonials/testimonials-01.png') }}"
                            alt="Alumni Video" class="w-full h-full object-cover opacity-80">
                        <button class="absolute inset-0 flex items-center justify-center group">
                            <div
                                class="w-16 h-16 bg-primary rounded-full flex items-center justify-center group-hover:scale-110 transition shadow-lg">
                                <svg class="w-6 h-6 text-white ml-1" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M8 5v14l11-7z" />
                                </svg>
                            </div>
                        </button>
                    </div>
                    <div class="p-6">
                        <h3 class="font-bold text-midnight-navy dark:text-white text-lg">Ahmad Rizki</h3>
                        <p class="text-primary text-sm mb-2">Frontend Developer @ Tokopedia</p>
                        <p class="text-slate-blue dark:text-white/60 text-sm">"Setelah mengikuti learning path Web
                            Development, saya berhasil mendapatkan pekerjaan impian saya."</p>
                    </div>
                </div>

                
                <div class="bg-white dark:bg-secondary rounded-xl overflow-hidden shadow-lg">
                    <div class="relative aspect-video bg-gray-900">
                        <img src="{{ asset('img/symposium/images/testimonials/testimonials-02.png') }}"
                            alt="Alumni Video" class="w-full h-full object-cover opacity-80">
                        <button class="absolute inset-0 flex items-center justify-center group">
                            <div
                                class="w-16 h-16 bg-primary rounded-full flex items-center justify-center group-hover:scale-110 transition shadow-lg">
                                <svg class="w-6 h-6 text-white ml-1" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M8 5v14l11-7z" />
                                </svg>
                            </div>
                        </button>
                    </div>
                    <div class="p-6">
                        <h3 class="font-bold text-midnight-navy dark:text-white text-lg">Siti Nurhaliza</h3>
                        <p class="text-primary text-sm mb-2">Data Scientist @ Gojek</p>
                        <p class="text-slate-blue dark:text-white/60 text-sm">"Machine Learning path di sini sangat
                            komprehensif. Sekarang saya bekerja dengan data setiap hari."</p>
                    </div>
                </div>

                
                <div class="bg-white dark:bg-secondary rounded-xl overflow-hidden shadow-lg">
                    <div class="relative aspect-video bg-gray-900">
                        <img src="{{ asset('img/symposium/images/testimonials/testimonials-03.png') }}"
                            alt="Alumni Video" class="w-full h-full object-cover opacity-80">
                        <button class="absolute inset-0 flex items-center justify-center group">
                            <div
                                class="w-16 h-16 bg-primary rounded-full flex items-center justify-center group-hover:scale-110 transition shadow-lg">
                                <svg class="w-6 h-6 text-white ml-1" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M8 5v14l11-7z" />
                                </svg>
                            </div>
                        </button>
                    </div>
                    <div class="p-6">
                        <h3 class="font-bold text-midnight-navy dark:text-white text-lg">Budi Santoso</h3>
                        <p class="text-primary text-sm mb-2">DevOps Engineer @ Bukalapak</p>
                        <p class="text-slate-blue dark:text-white/60 text-sm">"Sertifikasi AWS dari sini membantu saya
                            naik jabatan dalam 6 bulan."</p>
                    </div>
                </div>
            </div>
        </div>
    </section> -->

    <!-- CSS for Marquee Animation -->
    <!-- <style>
        @keyframes marquee {
            0% {
                transform: translateX(0);
            }

            100% {
                transform: translateX(-50%);
            }
        }

        .animate-marquee {
            animation: marquee 20s linear infinite;
        }

        .animate-marquee:hover {
            animation-play-state: paused;
        }
    </style> -->
    <style>
        @keyframes float-slow {

            0%,
            100% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-20px);
            }
        }

        @keyframes float-medium {

            0%,
            100% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-15px);
            }
        }

        @keyframes float-fast {

            0%,
            100% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-10px);
            }
        }

        @keyframes pulse-slow {

            0%,
            100% {
                transform: translate(-50%, -50%) scale(1);
            }

            50% {
                transform: translate(-50%, -50%) scale(1.05);
            }
        }

        .animate-float-slow {
            animation: float-slow 6s ease-in-out infinite;
        }

        .animate-float-medium {
            animation: float-medium 5s ease-in-out infinite;
        }

        .animate-float-fast {
            animation: float-fast 4s ease-in-out infinite;
        }

        .animate-pulse-slow {
            animation: pulse-slow 3s ease-in-out infinite;
        }
    </style>
</x-symposium-layout>