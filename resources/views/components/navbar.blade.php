<nav class="sticky top-0 z-50 bg-maroon-800 shadow-lg">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between items-center h-20">
            <!-- Logo -->
            <a href="/" class="flex items-center gap-3 group">
                <div class="w-12 h-12 bg-white rounded-lg flex items-center justify-center group-hover:shadow-md transition-shadow">
                    <svg class="w-8 h-8 text-maroon-800" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8zm3.5-9c.83 0 1.5-.67 1.5-1.5S16.33 8 15.5 8 14 8.67 14 9.5s.67 1.5 1.5 1.5zm-7 0c.83 0 1.5-.67 1.5-1.5S9.33 8 8.5 8 7 8.67 7 9.5 7.67 11 8.5 11zm3.5 6.5c2.33 0 4.31-1.46 5.11-3.5H6.89c.8 2.04 2.78 3.5 5.11 3.5z"/>
                    </svg>
                </div>
                <div class="hidden sm:block">
                    <h1 class="text-xl lg:text-2xl font-bold text-white leading-tight">Training Center</h1>
                    <p class="text-xs lg:text-sm text-orange-50">Platform Pelatihan Profesional</p>
                </div>
            </a>

            <!-- Menu Desktop -->
            <div class="hidden lg:flex items-center gap-12">
                <a href="#" class="text-lg text-white hover:text-orange-50 font-medium transition-colors focus:outline-none focus:ring-4 focus:ring-orange-50 rounded px-2 py-1">
                    Beranda
                </a>
                <a href="#" class="text-lg text-white hover:text-orange-50 font-medium transition-colors focus:outline-none focus:ring-4 focus:ring-orange-50 rounded px-2 py-1">
                    Program
                </a>
                <a href="#" class="text-lg text-white hover:text-orange-50 font-medium transition-colors focus:outline-none focus:ring-4 focus:ring-orange-50 rounded px-2 py-1">
                    Pembelajaran Saya
                </a>
                <a href="#" class="text-lg text-white hover:text-orange-50 font-medium transition-colors focus:outline-none focus:ring-4 focus:ring-orange-50 rounded px-2 py-1">
                    Jalur Belajar
                </a>
            </div>

            <!-- CTA Button -->
            <div class="flex items-center gap-4">
                <a href="{{ route('register') }}" class="bg-white text-maroon-800 px-8 py-3 rounded-lg font-bold text-lg hover:shadow-lg transition-all transform hover:scale-105 focus:outline-none focus:ring-4 focus:ring-orange-50 min-h-touch min-w-touch flex items-center justify-center">
                    Daftar Gratis
                </a>
                
                <!-- Menu Mobile (Hamburger) -->
                <button class="lg:hidden w-12 h-12 flex items-center justify-center text-white hover:bg-maroon-700 rounded-lg transition-colors focus:outline-none focus:ring-4 focus:ring-orange-50" onclick="toggleMobileMenu()">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Mobile Menu -->
        <div id="mobileMenu" class="hidden lg:hidden pb-4 space-y-2">
            <a href="#" class="block text-lg text-white hover:bg-maroon-700 px-4 py-3 rounded font-medium transition-colors">
                Beranda
            </a>
            <a href="#" class="block text-lg text-white hover:bg-maroon-700 px-4 py-3 rounded font-medium transition-colors">
                Program
            </a>
            <a href="#" class="block text-lg text-white hover:bg-maroon-700 px-4 py-3 rounded font-medium transition-colors">
                Pembelajaran Saya
            </a>
            <a href="#" class="block text-lg text-white hover:bg-maroon-700 px-4 py-3 rounded font-medium transition-colors">
                Jalur Belajar
            </a>
        </div>
    </div>
</nav>

<script>
    function toggleMobileMenu() {
        const menu = document.getElementById('mobileMenu');
        menu.classList.toggle('hidden');
    }
</script>
