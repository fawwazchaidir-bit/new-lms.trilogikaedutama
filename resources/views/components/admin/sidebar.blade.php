<div :class="sidebarOpen ? 'translate-x-0 ease-out' : '-translate-x-full ease-in'"
    class="fixed inset-y-0 left-0 z-30 w-64 overflow-y-auto transition duration-300 transform bg-white lg:translate-x-0 lg:static lg:inset-0 shadow-xl border-r border-gray-100 flex flex-col">

    <!-- Header / Logo -->
    <div class="flex items-center justify-center mt-8 relative">
        <div class="flex items-center flex-col">
            <img src="{{ asset('img/TE.png') }}" alt="Logo" class="w-16 h-16 object-contain mb-2">
            <!-- Toggle Button for Mobile (Top Right of Sidebar) -->
            <button @click="sidebarOpen = false"
                class="absolute top-0 right-0 text-gray-500 hover:text-gray-900 lg:hidden focus:outline-none">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                    </path>
                </svg>
            </button>
        </div>
    </div>

    <!-- User Profile Section -->
    <div class="flex flex-col items-center mt-6 px-6">
        <div
            class="w-16 h-16 bg-cyan-500 rounded-full flex items-center justify-center text-white text-3xl font-bold mb-4 shadow-sm">
            @if(Auth::user()->profile_photo_path)
                <img src="{{ Storage::url(Auth::user()->profile_photo_path) }}" alt="{{ Auth::user()->name }}"
                    class="w-full h-full rounded-full object-cover">
            @else
                <!-- <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd">
                    </path>
                </svg> -->
                <img src="{{ asset('img/user.svg') }}" alt="{{ Auth::user()->name }}"
                    class="w-full h-full rounded-full object-cover">
            @endif
        </div>
        <h3 class="text-gray-900 font-bold text-center text-base leading-tight">{{ Auth::user()->name }}</h3>
        <p class="text-gray-500 text-sm mt-1 capitalize">{{ Auth::user()->roles->pluck('name')->first() ?? 'Admin' }}
        </p>
    </div>

    <!-- Navigation -->
    <div class="px-4 mt-8 flex-1">
        <h4 class="text-sm font-bold text-gray-900 mb-4 px-4 uppercase tracking-wider">Menu</h4>
        <nav class="space-y-2">

            <!-- Dashboard -->
            <a href="{{ route('admin.dashboard') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.dashboard') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.dashboard') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                </svg>
                <span class="mx-8 text-sm">Dashboard</span>
            </a>

            <!-- Courses -->
            <a href="{{ route('admin.courses.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.courses.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.courses.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                </svg>
                <span class="mx-8 text-sm">Courses</span>
            </a>

            <!-- Categories -->
            <a href="{{ route('admin.categories.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.categories.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.categories.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                </svg>
                <span class="mx-8 text-sm">Categories</span>
            </a>

            <!-- Users -->
            @role('admin')
            <a href="{{ route('admin.users.index') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.users.*') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.users.*') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
                <span class="mx-8 text-sm">Users</span>
            </a>
            @endrole

            <!-- Settings (Placeholder) -->
            <a href="#"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 text-gray-600 hover:bg-gray-100 hover:text-gray-900">
                <svg class="w-5 h-5 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span class="mx-8 text-sm">Settings</span>
            </a>

        </nav>
    </div>
</div>