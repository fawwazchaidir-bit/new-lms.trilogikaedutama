@section('title', 'Dashboard')

<div class="space-y-6 py-6">
    <!-- Page Header -->
    <div class="mb-8">
        <h1 class="text-base font-bold text-gray-900">Dashboard</h1>
        <p class="text-gray-500 text-sm mt-1">Selamat datang kembali, <strong>{{ Auth::user()->name }}</strong>! Berikut
            ringkasan aktivitas LMS Anda.</p>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-{{ Gate::allows('keuangan.lihat') ? '4' : '3' }} gap-6 mb-8">
        <!-- Total Courses -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <div class="flex items-center justify-between mb-4">
                <div class="w-12 h-12 bg-indigo-50 rounded-lg flex items-center justify-center">
                    <svg class="w-6 h-6 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                        </path>
                    </svg>
                </div>
                <span class="text-xs font-medium text-emerald-600 bg-emerald-100 py-1 px-2 rounded-full">
                    +{{ rand(5, 15) }}%
                </span>
            </div>
            <h3 class="text-3xl font-bold text-gray-800">{{ $stats['courses'] }}</h3>
            <p class="text-gray-500 text-sm mt-1">Total Kursus</p>
        </div>

        <!-- Total Students -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <div class="flex items-center justify-between mb-4">
                <div class="w-12 h-12 bg-emerald-50 rounded-lg flex items-center justify-center">
                    <svg class="w-6 h-6 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z">
                        </path>
                    </svg>
                </div>
                <span class="text-xs font-medium text-emerald-600 bg-emerald-100 py-1 px-2 rounded-full">
                    +{{ rand(3, 10) }}%
                </span>
            </div>
            <h3 class="text-3xl font-bold text-gray-800">
                {{ number_format($stats['students']) }}
            </h3>
            <p class="text-gray-500 text-sm mt-1">Total Peserta</p>
        </div>

        <!-- Total Enrollments -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <div class="flex items-center justify-between mb-4">
                <div class="w-12 h-12 bg-amber-50 rounded-lg flex items-center justify-center">
                    <svg class="w-6 h-6 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4">
                        </path>
                    </svg>
                </div>
                <span class="text-xs font-medium text-emerald-600 bg-emerald-100 py-1 px-2 rounded-full">
                    +{{ rand(8, 20) }}%
                </span>
            </div>
            <h3 class="text-3xl font-bold text-gray-800">
                {{ number_format($stats['enrollments']) }}
            </h3>
            <p class="text-gray-500 text-sm mt-1">Total Pendaftaran</p>
        </div>

        <!-- Pendapatan: hanya pemegang Gate keuangan.lihat (admin) -->
        @can('keuangan.lihat')
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 bg-purple-50 rounded-lg flex items-center justify-center">
                        <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                            </path>
                        </svg>
                    </div>
                    <span class="text-xs font-medium text-emerald-600 bg-emerald-100 py-1 px-2 rounded-full">
                        +{{ rand(10, 25) }}%
                    </span>
                </div>
                <h3 class="text-3xl font-bold text-gray-800">Rp
                    {{ number_format($stats['revenue'] / 1000000, 1) }}M
                </h3>
                <p class="text-gray-500 text-sm mt-1">Total Pemasukan</p>
            </div>
        @endcan
    </div>

    <!-- Main Content - Responsive layout -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left Column (spans 2 columns on lg screens) -->
        <div class="lg:col-span-2 flex flex-col gap-6">
            <!-- Recent Courses -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-gray-800">Kursus Terbaru</h2>
                    <a href="{{ route('admin.courses.index') }}"
                        class="text-sm text-indigo-600 hover:text-indigo-800 transition-colors">Lihat Semua &rarr;</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left">
                        <thead class="text-xs text-gray-500 uppercase bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 font-medium max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3 max-lg:bg-gray-50">Kursus</th>
                                <th class="px-6 py-3 font-medium">Kategori</th>
                                <th class="px-6 py-3 font-medium">Status</th>
                                <th class="px-6 py-3 font-medium">Pendaftaran</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse($recentCourses as $course)
                                <tr>
                                    <td class="px-6 py-3 whitespace-nowrap max-lg:sticky max-lg:left-0 max-lg:z-[1] max-lg:shadow-[2px_0_4px_-2px_rgba(0,0,0,0.15)] max-lg:px-3 max-lg:bg-white">
                                        <div class="flex items-center gap-3 max-lg:max-w-[9rem]">
                                            @if($course->thumbnail)
                                                <img src="{{ Storage::url($course->thumbnail) }}"
                                                    class="w-10 h-10 rounded object-cover">
                                            @else
                                                <div class="w-10 h-10 bg-indigo-50 rounded flex items-center justify-center">
                                                    <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor"
                                                        viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                                                        </path>
                                                    </svg>
                                                </div>
                                            @endif
                                            <span
                                                class="font-medium text-gray-800 max-lg:min-w-0 max-lg:line-clamp-2 max-lg:break-words">{{ Str::limit($course->title, 25) }}</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-3 text-gray-500 whitespace-nowrap">
                                        {{ $course->category->name ?? '-' }}
                                    </td>
                                    <td class="px-6 py-3 whitespace-nowrap">
                                        <span
                                            class="px-2.5 py-1 text-xs rounded-full {{ $course->status === 'published' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                                            {{ ucfirst($course->status) }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-3 text-gray-500 whitespace-nowrap">
                                        {{ $course->enrollments_count ?? 0 }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-6 py-8 text-center text-gray-500">Belum ada kursus</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Recent Enrollments -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-sm font-bold text-gray-800">Pendaftaran Terbaru</h2>
                </div>
                <div class="px-6 py-4">
                    <div class="divide-y divide-gray-100">
                        @forelse($recentEnrollments as $enrollment)
                            <div class="flex items-center justify-between py-3">
                                <div class="flex items-center gap-3 overflow-hidden">
                                    <div
                                        class="w-10 h-10 bg-gray-200 rounded-full flex-shrink-0 flex items-center justify-center font-bold text-gray-500">
                                        {{ mb_substr($enrollment->user->name ?? 'U', 0, 1) }}
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-medium text-gray-800 truncate">
                                            {{ $enrollment->user->name ?? 'Unknown' }}
                                        </p>
                                        <p class="text-xs text-gray-500 truncate">
                                            enrolled in <span
                                                class="text-gray-600">{{ $enrollment->course->title ?? '-' }}</span>
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="text-xs text-gray-400 whitespace-nowrap ml-4">{{ $enrollment->created_at->diffForHumans() }}</span>
                            </div>
                        @empty
                            <p class="text-center text-gray-500 py-4">Belum ada pendaftaran</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column -->
        <div class="flex flex-col gap-6">
            <!-- Quick Actions -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-800 mb-4">Aksi Cepat</h2>
                <div class="flex flex-col gap-2">
                    {{-- L-13a: instruktur tidak membuat kursus (U2) dan tidak mengelola kategori; mereka mendapat tautan ke kursus miliknya. --}}
                    @can('kursus.buat')
                    <a href="{{ route('admin.courses.index') }}"
                        class="flex items-center gap-3 p-3 rounded-lg border border-gray-200 hover:bg-gray-50 transition-colors group">
                        <div
                            class="w-10 h-10 bg-indigo-50 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 transition-colors">
                            <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 4v16m8-8H4"></path>
                            </svg>
                        </div>
                        <span class="font-medium text-gray-700">Tambah Kursus Baru</span>
                    </a>
                    @else
                    <a href="{{ route('admin.courses.index') }}"
                        class="flex items-center gap-3 p-3 rounded-lg border border-gray-200 hover:bg-gray-50 transition-colors group">
                        <div
                            class="w-10 h-10 bg-indigo-50 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 transition-colors">
                            <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 6h16M4 10h16M4 14h16M4 18h16"></path>
                            </svg>
                        </div>
                        <span class="font-medium text-gray-700">Kelola Kursus Saya</span>
                    </a>
                    @endcan
                    @can('kategori.kelola')
                    <a href="{{ route('admin.categories.index') }}"
                        class="flex items-center gap-3 p-3 rounded-lg border border-gray-200 hover:bg-gray-50 transition-colors group">
                        <div
                            class="w-10 h-10 bg-emerald-50 rounded-lg flex items-center justify-center group-hover:bg-emerald-100 transition-colors">
                            <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 13h6m-3-3v6m-9 1V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z">
                                </path>
                            </svg>
                        </div>
                        <span class="font-medium text-gray-700">Kelola Kategori</span>
                    </a>
                    @endcan
                    @can('pengguna.kelola')
                        <a href="{{ route('admin.users.index') }}"
                            class="flex items-center gap-3 p-3 rounded-lg border border-gray-200 hover:bg-gray-50 transition-colors group">
                            <div
                                class="w-10 h-10 bg-amber-50 rounded-lg flex items-center justify-center group-hover:bg-amber-100 transition-colors">
                                <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z">
                                    </path>
                                </svg>
                            </div>
                            <span class="font-medium text-gray-700">Kelola Pengguna</span>
                        </a>
                    @endcan
                </div>
            </div>

            <!-- Course Status -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-800 mb-4">Status Kursus</h2>
                <div class="space-y-4">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-sm text-gray-500">Dipublikasikan</span>
                            <span class="text-sm font-bold text-emerald-600">{{ $stats['published_courses'] }}</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-emerald-500 h-2 rounded-full"
                                style="width: {{ $stats['courses'] > 0 ? ($stats['published_courses'] / $stats['courses']) * 100 : 0 }}%;">
                            </div>
                        </div>
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-sm text-gray-500">Draf</span>
                            <span class="text-sm font-bold text-amber-500">{{ $stats['draft_courses'] }}</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-amber-500 h-2 rounded-full"
                                style="width: {{ $stats['courses'] > 0 ? ($stats['draft_courses'] / $stats['courses']) * 100 : 0 }}%;">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Top Categories -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-800 mb-4">Kategori Teratas</h2>
                <div class="divide-y divide-gray-100">
                    @forelse($topCategories as $category)
                        <div class="flex items-center justify-between py-2">
                            <span class="text-sm text-gray-600 truncate mr-2">{{ $category->name }}</span>
                            <span
                                class="text-xs text-gray-500 bg-gray-100 px-2 py-1 rounded whitespace-nowrap">{{ $category->courses_count }}
                                kursus</span>
                        </div>
                    @empty
                        <p class="text-center text-gray-500 text-sm py-2">Belum ada kategori</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>