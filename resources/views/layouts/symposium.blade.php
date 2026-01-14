<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="shortcut icon" href="{{ asset('img/fav.png') }}" type="image/x-icon">
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- TailwindCSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        primary: '#2F73F2',
                        secondary: '#102C46',
                        'electric-aqua': '#46C4FF',
                        'light-yellow': '#FFE15A',
                        'aquamarine': '#7DF9C2',
                        'midnight-navy': '#102D47',
                        'slate-blue': '#547593',
                        'darkmode': '#011120',
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                }
            }
        }
    </script>
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="{{ asset('css/symposium.css') }}">
    
    <title>{{ $title ?? config('app.name', 'LMS Trilogi') }}</title>
    @livewireStyles
</head>
<body class="font-sans antialiased bg-white dark:bg-darkmode">
    
    <!-- Header -->
    <header id="header" class="fixed top-0 left-0 w-full z-50 transition-all duration-300 py-4">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <div class="flex items-center justify-between">
                <!-- Logo -->
                <a href="{{ url('/') }}" class="flex items-center space-x-2">
                    <img src="{{ asset('img/logo.png') }}" alt="Logo" class="w-10 h-10">
                    <span class="text-xl font-bold text-midnight-navy dark:text-white">LMS Trilogika</span>
                </a>
                
                <!-- Navigation -->
                <nav class="hidden lg:flex items-center space-x-8">
                    <a href="{{ url('/') }}" class="text-midnight-navy dark:text-white font-medium hover:text-primary transition">Home</a>
                    <a href="{{ url('/courses') }}" class="text-midnight-navy dark:text-white font-medium hover:text-primary transition">Courses</a>
                    <a href="#" class="text-midnight-navy dark:text-white font-medium hover:text-primary transition">About</a>
                    <a href="#" class="text-midnight-navy dark:text-white font-medium hover:text-primary transition">Contact</a>
                </nav>
                
                <!-- Auth Buttons -->
                <div class="flex items-center space-x-4">
                    @auth
                        <!-- User Dropdown -->
                        <div class="relative" x-data="{ open: false }">
                            <button onclick="toggleUserDropdown()" class="flex items-center gap-2 text-midnight-navy dark:text-white font-medium hover:text-primary transition">
                                <div class="w-8 h-8 bg-primary rounded-full flex items-center justify-center text-white text-sm font-bold">
                                    {{ substr(Auth::user()->name, 0, 1) }}
                                </div>
                                <span class="hidden md:block">{{ Auth::user()->name }}</span>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </button>
                            <div id="userDropdown" class="hidden absolute right-0 mt-2 w-48 bg-white dark:bg-secondary rounded-lg shadow-lg py-2 z-50">
                                @if(Auth::user()->role === 'admin')
                                    <a href="{{ route('admin.dashboard') }}" class="block px-4 py-2 text-sm text-midnight-navy dark:text-white hover:bg-gray-100 dark:hover:bg-gray-700">Dashboard</a>
                                @else
                                    <a href="{{ url('/dashboard') }}" class="block px-4 py-2 text-sm text-midnight-navy dark:text-white hover:bg-gray-100 dark:hover:bg-gray-700">Dashboard</a>
                                @endif
                                <a href="{{ route('profile.edit') }}" class="block px-4 py-2 text-sm text-midnight-navy dark:text-white hover:bg-gray-100 dark:hover:bg-gray-700">Edit Profile</a>
                                <hr class="my-1 border-gray-200 dark:border-gray-700">
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-gray-100 dark:hover:bg-gray-700">Logout</button>
                                </form>
                            </div>
                        </div>
                    @else
                        <a href="{{ route('login') }}" class="text-primary font-medium hover:text-primary/80 transition hidden lg:block">Sign In</a>
                        <a href="{{ route('register') }}" class="btn-primary text-sm py-2 px-4 rounded-lg">Sign Up</a>
                    @endauth
                    
                    <!-- Mobile Menu Toggle -->
                    <button id="mobileMenuBtn" class="lg:hidden p-2">
                        <svg class="w-6 h-6 text-midnight-navy dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </header>
    
    <!-- Mobile Menu -->
    <div id="mobileMenu" class="fixed inset-0 z-50 hidden">
        <div class="absolute inset-0 bg-black/50" id="mobileMenuOverlay"></div>
        <div class="absolute right-0 top-0 h-full w-64 bg-white dark:bg-darkmode p-6 transform transition-transform">
            <div class="flex justify-between items-center mb-8">
                <span class="text-lg font-bold text-midnight-navy dark:text-white">Menu</span>
                <button id="closeMobileMenu" class="p-2">
                    <svg class="w-6 h-6 text-midnight-navy dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            <nav class="flex flex-col space-y-4">
                <a href="{{ url('/') }}" class="text-midnight-navy dark:text-white font-medium">Home</a>
                <a href="{{ url('/courses') }}" class="text-midnight-navy dark:text-white font-medium">Courses</a>
                <a href="#" class="text-midnight-navy dark:text-white font-medium">About</a>
                <a href="#" class="text-midnight-navy dark:text-white font-medium">Contact</a>
                <hr class="my-4">
                @auth
                    @if(Auth::user()->role === 'admin')
                        <a href="{{ route('admin.dashboard') }}" class="btn-primary text-center">Dashboard</a>
                    @else
                        <a href="{{ url('/dashboard') }}" class="btn-primary text-center">Dashboard</a>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="btn-outline text-center">Sign In</a>
                    <a href="{{ route('register') }}" class="btn-primary text-center">Sign Up</a>
                @endauth
            </nav>
        </div>
    </div>
    
    <!-- Main Content -->
    <main>
        {{ $slot }}
    </main>
    
    <!-- Footer -->
    <footer class="bg-secondary text-white py-16">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
                <!-- Brand -->
                <div class="col-span-1 md:col-span-2">
                    <div class="flex items-center space-x-2 mb-4">
                        <img src="{{ asset('img/logo.png') }}" alt="Logo" class="w-10 h-10">
                        <span class="text-xl font-bold">LMS Trilogi</span>
                    </div>
                    <p class="text-white/70 mb-4">Platform pembelajaran online terbaik untuk meningkatkan skill dan karir Anda.</p>
                </div>
                
                <!-- Quick Links -->
                <div>
                    <h4 class="font-bold mb-4">Quick Links</h4>
                    <ul class="space-y-2">
                        <li><a href="{{ url('/courses') }}" class="text-white/70 hover:text-white transition">All Courses</a></li>
                        <li><a href="#" class="text-white/70 hover:text-white transition">Categories</a></li>
                        <li><a href="#" class="text-white/70 hover:text-white transition">About Us</a></li>
                    </ul>
                </div>
                
                <!-- Support -->
                <div>
                    <h4 class="font-bold mb-4">Support</h4>
                    <ul class="space-y-2">
                        <li><a href="#" class="text-white/70 hover:text-white transition">Contact</a></li>
                        <li><a href="#" class="text-white/70 hover:text-white transition">FAQ</a></li>
                        <li><a href="#" class="text-white/70 hover:text-white transition">Terms of Service</a></li>
                    </ul>
                </div>
            </div>
            
            <div class="border-t border-white/20 mt-12 pt-8 text-center text-white/50">
                <p>&copy; {{ date('Y') }} LMS Trilogi. All rights reserved.</p>
            </div>
        </div>
    </footer>
    
    <!-- Scripts -->
    <script>
        // Sticky Header
        window.addEventListener('scroll', function() {
            const header = document.getElementById('header');
            if (window.scrollY > 80) {
                header.classList.add('bg-white', 'shadow-lg', 'dark:bg-secondary');
            } else {
                header.classList.remove('bg-white', 'shadow-lg', 'dark:bg-secondary');
            }
        });
        
        // Mobile Menu
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const mobileMenu = document.getElementById('mobileMenu');
        const closeMobileMenu = document.getElementById('closeMobileMenu');
        const mobileMenuOverlay = document.getElementById('mobileMenuOverlay');
        
        mobileMenuBtn.addEventListener('click', function() {
            mobileMenu.classList.remove('hidden');
        });
        
        closeMobileMenu.addEventListener('click', function() {
            mobileMenu.classList.add('hidden');
        });
        
        mobileMenuOverlay.addEventListener('click', function() {
            mobileMenu.classList.add('hidden');
        });
        
        // User Dropdown
        function toggleUserDropdown() {
            const dropdown = document.getElementById('userDropdown');
            dropdown.classList.toggle('hidden');
        }
        
        // Close dropdown when clicking outside
        document.addEventListener('click', function(e) {
            const dropdown = document.getElementById('userDropdown');
            const button = e.target.closest('button[onclick="toggleUserDropdown()"]');
            if (!button && dropdown && !dropdown.contains(e.target)) {
                dropdown.classList.add('hidden');
            }
        });
    </script>
    @stack('scripts')
    @livewireScripts
</body>
</html>
