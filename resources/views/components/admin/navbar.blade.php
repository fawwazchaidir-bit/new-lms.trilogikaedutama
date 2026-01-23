<header class="flex items-center justify-between px-6 py-4 bg-white border-b border-gray-100 shadow-sm relative z-20">
    <div class="flex items-center">
        <!-- Mobile Toggle -->
        <button @click="sidebarOpen = true"
            class="text-gray-500 focus:outline-none lg:hidden p-2 rounded-md hover:bg-gray-100">
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M4 6H20M4 12H20M4 18H11" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" />
            </svg>
        </button>

        <!-- Navbar Links (Desktop) -->
        <div class="hidden lg:flex items-center space-x-8 ml-4">
            <!-- <a href="{{ url('/') }}" class="text-gray-900 font-medium hover:text-primary transition">Home</a>
        
            <a href="#" class="text-gray-900 font-medium hover:text-primary transition">Learning</a>
            <a href="#" class="text-gray-900 font-medium hover:text-primary transition">Webinar</a>
            <a href="#" class="text-gray-900 font-medium hover:text-primary transition">About</a> -->

            <a href="{{ url('/') }}"
                class="text-midnight-navy text-sm dark:text-white font-medium hover:text-primary transition">Home</a>
            <a href="{{ url('/courses') }}"
                class="text-midnight-navy text-sm dark:text-white font-medium hover:text-primary transition">Courses</a>
            <a href="#"
                class="text-midnight-navy text-sm dark:text-white font-medium hover:text-primary transition">About</a>
            <a href="#"
                class="text-midnight-navy text-sm dark:text-white font-medium hover:text-primary transition">Contact</a>
        </div>
    </div>

    <div class="flex items-center space-x-4">
        <!-- Icons -->
        <!-- <button class="text-cyan-500 hover:text-cyan-600 transition p-2">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
            </svg>
        </button> -->
        <!-- <button class="text-cyan-500 hover:text-cyan-600 transition p-2">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
            </svg>
        </button> -->
        <button class="text-cyan-500 hover:text-cyan-600 transition p-2 relative">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
            </svg>
            <span class="absolute top-1 right-1 w-2 h-2 bg-red-500 rounded-full"></span>
        </button>

        <!-- User Dropdown -->
        <div class="relative" x-data="{ dropdownOpen: false }">
            <button @click="dropdownOpen = !dropdownOpen"
                class="w-8 h-8 rounded-full bg-cyan-500 flex items-center justify-center text-white focus:outline-none focus:ring-2 focus:ring-cyan-500 ring-offset-2">
                @if(Auth::user()->profile_photo_path)
                    <img src="{{ Storage::url(Auth::user()->profile_photo_path) }}" alt="{{ Auth::user()->name }}"
                        class="w-full h-full rounded-full object-cover">
                @else
                    <!-- <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z"
                                                clip-rule="evenodd"></path>
                                        </svg> -->
                    <img src="{{ asset('img/user.svg') }}" alt="{{ Auth::user()->name }}"
                        class="w-full h-full rounded-full object-cover">
                @endif
            </button>

            <div x-show="dropdownOpen" @click="dropdownOpen = false" class="fixed inset-0 z-10 w-full h-full"></div>

            <div x-show="dropdownOpen" x-transition:enter="transition duration-150 ease-out transform"
                x-transition:enter-start="scale-95 opacity-0" x-transition:enter-end="scale-100 opacity-100"
                x-transition:leave="transition duration-150 ease-in transform"
                x-transition:leave-start="scale-100 opacity-100" x-transition:leave-end="scale-95 opacity-0"
                class="absolute right-0 z-20 w-48 py-2 mt-2 bg-white rounded-md shadow-xl border border-gray-100">
                <a href="{{ route('dashboard') }}"
                    class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Dashboard</a>
                <a href="{{ route('profile.edit') }}"
                    class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Profile</a>
                <a href="{{ route('profile.edit') }}#password"
                    class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Change Password</a>
                <hr class="my-1 border-gray-100">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                        class="block w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">Log out</button>
                </form>
            </div>
        </div>
    </div>
</header>