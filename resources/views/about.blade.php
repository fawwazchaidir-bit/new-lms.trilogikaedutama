<x-symposium-layout>
    <div class="bg-white dark:bg-darkmode">
        <!-- Hero Section -->
        <section
            class="min-h-screen flex items-center pt-24 bg-gradient-to-br from-white to-red-200 dark:from-darkmode dark:to-secondary">
            <div class="container mx-auto px-7 max-w-[75rem]">
                <img src="{{ asset('img/symposium/images/hero/bg-hero-multisquare.png') }}" alt="Student" width="1440" height="707" fetchpriority="high"
                    class="absolute top-0 right-0 h-auto w-full overflow-hidden pointer-events-none">
                <div class="grid lg:grid-cols-2 gap-12 items-center">
                    <!-- Text Content -->
                    <div class="relative z-10">
                        <p class="inline-block text-primary text-sm font-bold mb-4 relative">
                            <span class="relative z-10">Tentang Kami</span>
                            <span class="absolute bottom-0 left-0 w-full h-2 bg-primary/20 -z-0"></span>
                        </p>
                        <h1
                            class="text-4xl md:text-3xl lg:text-4xl font-bold text-midnight-navy dark:text-white mb-6 leading-tight">
                            Lembaga Diklat <br>
                            <span class="text-primary">Profesi</span>
                        </h1>
                        <p class="text-base text-slate-blue dark:text-white/70 mb-8 max-w-xl">
                            LMS Trilogika Edutama hadir sebagai platform pembelajaran online yang berfokus pada
                            pengembangan
                            keterampilan dan
                            pengetahuan di berbagai bidang. Didirikan dengan pengalaman 5 tahun di
                            dunia
                            pendidikan, Trilogika Edutama berkomitmen untuk meningkatkan kualitas pendidikan di
                            Indonesia.
                        </p>
                        <a href="{{ url('#section-contact') }}"
                            class="inline-flex items-center gap-2 bg-primary text-white py-4 px-8 rounded-lg font-medium hover:bg-primary/90 transition shadow-lg hover:shadow-xl hover:-translate-y-1">
                            Hubungi Kami
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                            </svg>
                        </a>
                    </div>

                    <!-- Image Collage -->
                    <!-- <div
                        class="relative h-[400px] md:h-[500px] lg:h-[600px] flex items-center justify-center mt-12 lg:mt-0 hidden lg:block">
                        
                        <div
                            class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[500px] h-[500px] md:w-[400px] md:h-[400px] lg:w-[500px] lg:h-[500px] bg-blue-50 dark:bg-secondary/30 rounded-xl blur-2xl lg:blur-3xl -z-10">
                        </div>

                        <div class="relative w-full h-full">
                           
                            <div
                                class="rounded-2xl shadow-lg w-48 md:w-56 lg:w-64 h-48 md:h-56 lg:h-64 object-cover border-4 border-white dark:border-secondary shadow-xl animate-float-slow">
                                <img src="{{ asset('img/symposium/images/hero/john.png') }}" alt="Student"
                                    class="w-full h-full object-cover">
                            </div>
                            
                            <div
                                class="absolute bottom-4 lg:bottom-10 left-0 lg:left-10 w-48 h-48 md:w-60 md:h-60 lg:w-72 lg:h-72 rounded-full overflow-hidden border-4 border-white dark:border-secondary shadow-xl animate-float-medium z-10">
                                <img src="{{ asset('img/symposium/images/hero/hero.png') }}" alt="Student"
                                    class="w-full h-full object-cover">
                            </div>

                         
                            <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 z-20">
                                <div
                                    class="w-28 h-28 md:w-32 md:h-32 lg:w-40 lg:h-40 bg-primary rounded-full flex flex-col items-center justify-center text-white text-center shadow-2xl animate-pulse-slow border-4 border-white dark:border-secondary">
                                    <span class="text-2xl md:text-3xl lg:text-4xl font-bold">5</span>
                                    <span
                                        class="text-[10px] md:text-xs lg:text-sm font-medium leading-tight mt-1 lg:mt-0">Tahun
                                        <br> Pengalaman</span>
                                </div>
                            </div>

                            
                            <div
                                class="absolute top-10 lg:top-20 -left-2 md:left-4 lg:left-0 bg-white dark:bg-secondary p-2 md:p-3 lg:p-4 rounded-xl shadow-lg animate-float-fast z-20">
                                <p class="text-lg md:text-xl lg:text-2xl font-bold text-primary">99+</p>
                                <p class="text-[10px] md:text-xs text-slate-blue dark:text-white/60">Pembelajar Aktif
                                </p>
                            </div>

                            <div
                                class="absolute bottom-20 lg:bottom-40 -right-2 md:right-4 lg:right-0 bg-white dark:bg-secondary p-2 md:p-3 lg:p-4 rounded-xl shadow-lg animate-float-medium z-20">
                                <p class="text-lg md:text-xl lg:text-2xl font-bold text-primary">19+</p>
                                <p class="text-[10px] md:text-xs text-slate-blue dark:text-white/60">Partner</p>
                            </div>
                        </div>
                    </div> -->

                    <div class="hidden lg:block">
                        <div class="absolute right-0 bottom-0 w-[900px] h-auto">
                            <!-- <div class="bg-electric-aqua rounded-tl-[10rem] rounded-br-[10rem] overflow-hidden"> -->
                            {{-- L-16c (T9, T10): lihat penjelasan di welcome.blade.php (hero1); hero2 sama: desktop saja, WebP 640/960/1440. --}}
                            <picture>
                                <source media="(min-width: 1024px)" type="image/webp" sizes="900px"
                                    srcset="{{ asset('img/symposium/images/hero/hero2-640.webp') }} 640w, {{ asset('img/symposium/images/hero/hero2-960.webp') }} 960w, {{ asset('img/symposium/images/hero/hero2-1440.webp') }} 1440w">
                                <source media="(min-width: 1024px)" srcset="{{ asset('img/symposium/images/hero/hero2.png') }}">
                                <img src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="Student" width="2048" height="2048"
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
                                class="absolute bottom-72 left-72 bg-blue-100 dark:bg-secondary p-6 md:p-3 lg:p-4 rounded-xl shadow-lg animate-float-fast z-20">
                                <p class="text-lg md:text-xl lg:text-2xl font-bold text-primary">99+</p>
                                <p class="text-[10px] md:text-xs text-slate-blue dark:text-white/60">Pembelajar Aktif
                                </p>
                            </div>

                            <div
                                class="absolute bottom-52 right-24 bg-blue-100 dark:bg-secondary p-2 md:p-3 lg:p-4 rounded-xl shadow-lg animate-float-medium z-20">
                                <p class="text-lg md:text-xl lg:text-2xl font-bold text-primary">19+</p>
                                <p class="text-[10px] md:text-xs text-slate-blue dark:text-white/60">Partner</p>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Solutions Section -->
        <section class="py-20 bg-gray-50 dark:bg-secondary/20">
            <div class="container mx-auto px-7 max-w-[75rem]">
                <!-- <div class="text-center mb-16">
                    <span class="text-primary font-bold text-sm mb-2 block">Temukan Solusi</span>
                    <h2 class="text-3xl md:text-4xl font-bold text-midnight-navy dark:text-white">
                        Every Solutions To Your IT Excellence
                    </h2>
                </div> -->

                <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-8">
                    <!-- Events -->
                    <div class="bg-white dark:bg-secondary p-8 rounded-xl shadow-md hover:shadow-xl transition group">
                        <div
                            class="w-14 h-14 bg-blue-100 dark:bg-blue-900/30 rounded-lg flex items-center justify-center mb-6 text-primary group-hover:scale-110 transition">
                            <i class="fas fa-lightbulb text-2xl"></i>
                        </div>
                        <h3 class="text-xl font-bold text-midnight-navy dark:text-white mb-3">Events</h3>
                        <p class="text-slate-blue dark:text-white/60 text-sm mb-6">
                            Dapatkan update terbaru tentang program kami.
                        </p>
                        <a href="https://trilogikaedutama.id/programs" target="_blank" rel="noopener noreferrer" aria-label="Selengkapnya tentang Events"
                            class="text-primary hover:text-primary/80 transition group-hover:translate-x-2 inline-block">
                            <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>

                    <!-- Training -->
                    <div class="bg-white dark:bg-secondary p-8 rounded-xl shadow-md hover:shadow-xl transition group">
                        <div
                            class="w-14 h-14 bg-blue-100 dark:bg-blue-900/30 rounded-lg flex items-center justify-center mb-6 text-primary group-hover:scale-110 transition">
                            <i class="fas fa-chalkboard-teacher text-2xl"></i>
                        </div>
                        <h3 class="text-xl font-bold text-midnight-navy dark:text-white mb-3">Training</h3>
                        <p class="text-slate-blue dark:text-white/60 text-sm mb-6">
                            Dapatkan kompetensi dan keahlian terbaru.
                        </p>
                        <a href="https://trilogikaedutama.id/programs" target="_blank" rel="noopener noreferrer" aria-label="Selengkapnya tentang Training"
                            class="text-primary hover:text-primary/80 transition group-hover:translate-x-2 inline-block">
                            <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>

                    <!-- Flexibel Learning -->
                    <div class="bg-white dark:bg-secondary p-8 rounded-xl shadow-md hover:shadow-xl transition group">
                        <div
                            class="w-14 h-14 bg-blue-100 dark:bg-blue-900/30 rounded-lg flex items-center justify-center mb-6 text-primary group-hover:scale-110 transition">
                            <i class="fas fa-graduation-cap text-2xl"></i>
                        </div>
                        <h3 class="text-xl font-bold text-midnight-navy dark:text-white mb-3">Flexibel Learning</h3>
                        <p class="text-slate-blue dark:text-white/60 text-sm mb-6">
                            Belajar dari mana saja dan kapan saja.
                        </p>
                        <a href="#" aria-label="Selengkapnya tentang Flexibel Learning"
                            class="text-primary hover:text-primary/80 transition group-hover:translate-x-2 inline-block">
                            <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>

                    <!-- Insight -->
                    <div class="bg-white dark:bg-secondary p-8 rounded-xl shadow-md hover:shadow-xl transition group">
                        <div
                            class="w-14 h-14 bg-blue-100 dark:bg-blue-900/30 rounded-lg flex items-center justify-center mb-6 text-primary group-hover:scale-110 transition">
                            <i class="fas fa-book-open text-2xl"></i>
                        </div>
                        <h3 class="text-xl font-bold text-midnight-navy dark:text-white mb-3">Insight</h3>
                        <p class="text-slate-blue dark:text-white/60 text-sm mb-6">
                            Dapatkan berita dan artikel terbaru.
                        </p>
                        <a href="https://trilogikaedutama.id/" target="_blank" rel="noopener noreferrer" aria-label="Selengkapnya tentang Insight"
                            class="text-primary hover:text-primary/80 transition group-hover:translate-x-2 inline-block">
                            <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <!-- Contact Section -->
        <section class="py-20 bg-white dark:bg-darkmode" id="section-contact">
            <div class="container mx-auto px-7 max-w-[75rem]">
                <div class="grid lg:grid-cols-2 gap-12 items-center">
                    <div>
                        <span class="text-primary font-bold text-sm mb-2 block">Butuh Informasi Lebih Lanjut?</span>
                        <h2 class="text-3xl md:text-4xl font-bold text-midnight-navy dark:text-white mb-6">
                            Hubungi Kami
                        </h2>
                        <p class="text-slate-blue dark:text-white/70 mb-10">
                            Adalah Anda memiliki pertanyaan, umpan balik, atau hanya ingin menyapa? Jangan ragu untuk
                            menghubungi kami. Kami selalu senang membantu dan menjawab pertanyaan Anda.
                        </p>

                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                            <!-- Location -->
                            <div
                                class="bg-gray-50 dark:bg-secondary p-6 rounded-xl text-center hover:shadow-lg transition">
                                <div
                                    class="w-12 h-12 bg-primary/10 rounded-full flex items-center justify-center mx-auto mb-4 text-primary">
                                    <i class="fas fa-map-marker-alt text-xl"></i>
                                </div>
                                <h3 class="font-bold text-midnight-navy dark:text-white mb-2">Lokasi</h3>
                                <p class="text-xs text-slate-blue dark:text-white/60">
                                    Grha Trilogika, Jl. Ontoseno No. 47, Jambon 01/21, Trihanggo, Gamping, Sleman, Daerah Istimewa Yogyakarta 55291
                                </p>
                            </div>

                            <!-- Email -->
                            <div
                                class="bg-gray-50 dark:bg-secondary p-6 rounded-xl text-center hover:shadow-lg transition">
                                <div
                                    class="w-12 h-12 bg-primary/10 rounded-full flex items-center justify-center mx-auto mb-4 text-primary">
                                    <i class="fas fa-envelope text-xl"></i>
                                </div>
                                <h3 class="font-bold text-midnight-navy dark:text-white mb-2">Email</h3>
                                <p class="text-xs text-slate-blue dark:text-white/60 break-all">
                                    info@trilogikaedutama.id
                                </p>
                            </div>

                            <!-- Phone -->
                            <div
                                class="bg-gray-50 dark:bg-secondary p-6 rounded-xl text-center hover:shadow-lg transition">
                                <div
                                    class="w-12 h-12 bg-primary/10 rounded-full flex items-center justify-center mx-auto mb-4 text-primary">
                                    <i class="fas fa-phone-alt text-xl"></i>
                                </div>
                                <h3 class="font-bold text-midnight-navy dark:text-white mb-2">Telepon</h3>
                                <p class="text-xs text-slate-blue dark:text-white/60">
                                    +62 857 0124 6319
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="relative mt-8 lg:mt-0">
                        <div class="grid grid-cols-2 gap-3 md:gap-4">
                            <div class="space-y-3 md:space-y-4 translate-y-4 md:translate-y-8">
                                <!-- <img src="{{ asset('img/symposium/images/hero/about1.jpeg') }}"
                                    class="rounded-2xl shadow-lg w-full h-32 md:h-48 lg:h-48 object-cover"
                                    alt="Support"> -->
                                <div
                                    class="bg-red-800 p-4 lg:p-6 rounded-2xl shadow-lg flex items-center justify-center text-white h-32 md:h-48 lg:h-48">
                                    <div class="text-center">
                                        <!-- <i class="fas fa-headset text-2xl md:text-3xl lg:text-4xl mb-2 lg:mb-3"></i> -->
                                        <!-- <p class="font-bold text-sm lg:text-base">24/7 Support</p> -->
                                    </div>
                                </div>
                                {{-- L-16c (T10): di bawah lipatan: WebP + srcset/sizes + lazy. Tampil di semua lebar, jadi <img srcset> biasa (bukan <picture>). --}}
                                <img src="{{ asset('img/symposium/images/hero/about1-640.webp') }}"
                                    srcset="{{ asset('img/symposium/images/hero/about1-640.webp') }} 640w, {{ asset('img/symposium/images/hero/about1-960.webp') }} 960w"
                                    sizes="(min-width: 1024px) 266px, 50vw" width="1024" height="1024" loading="lazy" decoding="async"
                                    class="rounded-2xl shadow-lg w-full h-40 md:h-64 lg:h-64 object-cover"
                                    alt="Support">
                            </div>
                            <div class="space-y-3 md:space-y-4">
                                <img src="{{ asset('img/symposium/images/contact-page/contact-526.webp') }}" width="526" height="650" loading="lazy" decoding="async"
                                    class="rounded-2xl shadow-lg w-full h-40 md:h-64 lg:h-64 object-cover"
                                    alt="Support">
                                <div
                                    class="bg-primary p-4 lg:p-6 rounded-2xl shadow-lg flex items-center justify-center text-white h-32 md:h-48 lg:h-48">
                                    <div class="text-center">
                                        <i class="fas fa-headset text-2xl md:text-3xl lg:text-4xl mb-2 lg:mb-3"></i>
                                        <p class="font-bold text-sm lg:text-base">24/7 Support</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    @push('scripts')
        <!-- FontAwesome CDN -->
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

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
    @endpush
</x-symposium-layout>