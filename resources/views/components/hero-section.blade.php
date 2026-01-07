<section class="relative bg-maroon-800 py-20 lg:py-32 overflow-hidden">
    <!-- Background Image with Overlay -->
    <div class="absolute inset-0">
        <img 
            src="https://via.placeholder.com/1200x600/5C0017/FEFBF6?text=Elderly+Learning+Technology" 
            alt="Elderly learning" 
            class="w-full h-full object-cover opacity-20"
        >
        <div class="absolute inset-0 bg-gradient-to-r from-maroon-800 via-maroon-800/80 to-transparent"></div>
    </div>

    <!-- Content -->
    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col lg:flex-row items-center justify-between gap-12">
            <!-- Text Content -->
            <div class="flex-1 space-y-6 lg:space-y-8">
                <h1 class="text-4xl lg:text-5xl font-bold text-white leading-tight">
                    Belajar Teknologi Tidak Memandang Usia
                </h1>

                <p class="text-xl lg:text-2xl text-orange-50 leading-loose">
                    Kami menyediakan platform pembelajaran yang mudah dan terjangkau untuk mengembangkan keterampilan baru, tanpa batasan usia. Mulai dari memasak profesional, pemasaran digital, hingga pengembangan wisata.
                </p>

                <div class="flex flex-col sm:flex-row gap-4 pt-4">
                    <a href="{{ route('register') }}" class="bg-white text-maroon-800 px-10 py-4 rounded-lg font-bold text-xl hover:shadow-xl transition-all transform hover:scale-105 focus:outline-none focus:ring-4 focus:ring-orange-50 min-h-touch flex items-center justify-center text-center">
                        Mulai Belajar Sekarang
                    </a>
                    <a href="#learning-paths" class="bg-orange-50 text-maroon-800 px-10 py-4 rounded-lg font-bold text-xl hover:shadow-xl transition-all hover:bg-white focus:outline-none focus:ring-4 focus:ring-orange-50 min-h-touch flex items-center justify-center text-center">
                        Lihat Program
                    </a>
                </div>

                <!-- Trust Badge -->
                <div class="pt-8 flex items-center gap-4">
                    <div class="flex -space-x-2">
                        <img src="https://via.placeholder.com/50x50/800020/FEFBF6?text=User1" alt="" class="w-12 h-12 rounded-full border-2 border-white object-cover">
                        <img src="https://via.placeholder.com/50x50/800020/FEFBF6?text=User2" alt="" class="w-12 h-12 rounded-full border-2 border-white object-cover">
                        <img src="https://via.placeholder.com/50x50/800020/FEFBF6?text=User3" alt="" class="w-12 h-12 rounded-full border-2 border-white object-cover">
                    </div>
                    <p class="text-lg text-orange-50 leading-loose">
                        <span class="font-bold text-white">500+</span> peserta telah memulai perjalanan belajar mereka
                    </p>
                </div>
            </div>

            <!-- Illustration / Image -->
            <div class="flex-1 hidden lg:flex justify-center">
                <div class="relative w-80 h-80">
                    <img 
                        src="https://via.placeholder.com/500x500/800020/FEFBF6?text=Senior+Happy+Learning" 
                        alt="Happy senior learning" 
                        class="w-full h-full rounded-3xl shadow-2xl object-cover"
                    >
                    <div class="absolute -bottom-6 -right-6 bg-white px-6 py-3 rounded-xl shadow-lg">
                        <p class="text-2xl font-bold text-maroon-800">⭐ 4.9/5</p>
                        <p class="text-sm text-gray-600 font-medium">Dari 200+ ulasan</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
