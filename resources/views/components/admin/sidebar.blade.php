<div :class="sidebarOpen ? 'translate-x-0 ease-out' : '-translate-x-full ease-in'"
    class="fixed inset-y-0 left-0 z-30 w-64 overflow-y-auto transition duration-300 transform bg-white lg:translate-x-0 lg:static lg:inset-0 shadow-xl border-r border-gray-100 flex flex-col">

    <!-- Header / Logo -->
    <div class="flex items-center justify-center mt-8 relative">
        <div class="flex items-center flex-col">
            <img src="{{ asset('img/TE.png') }}" alt="Logo" class="w-14 h-14 object-contain mb-2">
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
    <div class="flex flex-col items-center mt-4 px-4">
        <div
            class="w-12 h-12 bg-cyan-500 rounded-full flex items-center justify-center text-white text-xl font-bold mb-2 shadow-sm">
            @if(Auth::user()->profile_photo_path)
                <img src="{{ Storage::url(Auth::user()->profile_photo_path) }}" alt="{{ Auth::user()->name }}"
                    class="w-full h-full rounded-full object-cover">
            @else
                <img src="{{ asset('img/user.svg') }}" alt="{{ Auth::user()->name }}"
                    class="w-full h-full rounded-full object-cover">
            @endif
        </div>
        <h3 class="text-gray-900 font-bold text-center text-sm leading-tight">{{ Auth::user()->name }}</h3>
        <p class="text-gray-500 text-xs mt-1 capitalize">{{ Auth::user()->roles->pluck('name')->first() ?? 'Admin' }}
        </p>
    </div>

    <!-- Navigation -->
    <div class="px-4 mt-8 flex-1">
        <h4 class="text-xs text-gray-900 mb-4 px-4 uppercase tracking-wider">Menu</h4>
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

            <!-- Notification Settings (Admin Only) -->
            @role('admin')
            <a href="{{ route('admin.notification-settings') }}"
                class="flex space-x-4 px-4 py-4 rounded-lg transition-colors duration-200 {{ request()->routeIs('admin.notification-settings') ? 'bg-secondary text-white shadow-md' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                <svg class="w-5 h-5 {{ request()->routeIs('admin.notification-settings') ? 'text-white' : 'text-gray-500' }}"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
                <span class="mx-8 text-sm">Notifikasi</span>
            </a>
            @endrole

        </nav>
    </div>
</div>