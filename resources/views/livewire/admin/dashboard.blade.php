@section('title', 'Dashboard')

<div class="space-y-6 py-6">
    <!-- Page Header -->
    <div style="margin-bottom: 2rem;">
        <h1 class="text-base font-bold text-gray-900">Dashboard</h1>
        <p class="text-gray-500 text-sm mt-1">Selamat datang kembali, <strong>{{ Auth::user()->name }}</strong>! Berikut
            ringkasan aktivitas LMS Anda.</p>
    </div>

    <!-- Stats Cards - Using inline flex for guaranteed layout -->
    <div
        style="display: grid; grid-template-columns: repeat({{ $isInstructor ? 3 : 4 }}, 1fr); gap: 1.5rem; margin-bottom: 2rem;">
        <!-- Total Courses -->
        {{-- <div class="card" style="padding: 1.5rem;"> --}}
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6" style="padding: 1.5rem;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                    <div
                        style="width: 3rem; height: 3rem; background-color: #e0e7ff; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                        <svg style="width: 1.5rem; height: 1.5rem; color: #4f46e5;" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                            </path>
                        </svg>
                    </div>
                    <span
                        style="font-size: 0.75rem; font-weight: 500; color: #059669; background-color: #d1fae5; padding: 0.25rem 0.5rem; border-radius: 9999px;">
                        +{{ rand(5, 15) }}%
                    </span>
                </div>
                <h3 style="font-size: 2rem; font-weight: 700; color: #1f2937;">{{ $stats['courses'] }}</h3>
                <p style="color: #6b7280; font-size: 0.875rem; margin-top: 0.25rem;">Total Kursus</p>
            </div>

            <!-- Total Students -->
            {{-- <div class="card" style="padding: 1.5rem;"> --}}
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6" style="padding: 1.5rem;">
                    <div
                        style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                        <div
                            style="width: 3rem; height: 3rem; background-color: #d1fae5; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                            <svg style="width: 1.5rem; height: 1.5rem; color: #059669;" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z">
                                </path>
                            </svg>
                        </div>
                        <span
                            style="font-size: 0.75rem; font-weight: 500; color: #059669; background-color: #d1fae5; padding: 0.25rem 0.5rem; border-radius: 9999px;">
                            +{{ rand(3, 10) }}%
                        </span>
                    </div>
                    <h3 style="font-size: 2rem; font-weight: 700; color: #1f2937;">
                        {{ number_format($stats['students']) }}
                    </h3>
                    <p style="color: #6b7280; font-size: 0.875rem; margin-top: 0.25rem;">Total Peserta</p>
                </div>

                <!-- Total Enrollments -->
                {{-- <div class="card" style="padding: 1.5rem;"> --}}
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6" style="padding: 1.5rem;">
                        <div
                            style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                            <div
                                style="width: 3rem; height: 3rem; background-color: #fef3c7; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                                <svg style="width: 1.5rem; height: 1.5rem; color: #d97706;" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4">
                                    </path>
                                </svg>
                            </div>
                            <span
                                style="font-size: 0.75rem; font-weight: 500; color: #059669; background-color: #d1fae5; padding: 0.25rem 0.5rem; border-radius: 9999px;">
                                +{{ rand(8, 20) }}%
                            </span>
                        </div>
                        <h3 style="font-size: 2rem; font-weight: 700; color: #1f2937;">
                            {{ number_format($stats['enrollments']) }}
                        </h3>
                        <p style="color: #6b7280; font-size: 0.875rem; margin-top: 0.25rem;">Total Pendaftaran</p>
                    </div>

                    <!-- Revenue (Admin only) -->
                    @if(!$isInstructor)
                        {{-- <div class="card" style="padding: 1.5rem;"> --}}
                            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6"
                                style="padding: 1.5rem;">
                                <div
                                    style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem;">
                                    <div
                                        style="width: 3rem; height: 3rem; background-color: #ede9fe; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                                        <svg style="width: 1.5rem; height: 1.5rem; color: #7c3aed;" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                            </path>
                                        </svg>
                                    </div>
                                    <span
                                        style="font-size: 0.75rem; font-weight: 500; color: #059669; background-color: #d1fae5; padding: 0.25rem 0.5rem; border-radius: 9999px;">
                                        +{{ rand(10, 25) }}%
                                    </span>
                                </div>
                                <h3 style="font-size: 2rem; font-weight: 700; color: #1f2937;">Rp
                                    {{ number_format($stats['revenue'] / 1000000, 1) }}M
                                </h3>
                                <p style="color: #6b7280; font-size: 0.875rem; margin-top: 0.25rem;">Total Pemasukan</p>
                            </div>
                    @endif
                    </div>

                    <!-- Main Content - 2 column layout -->

                    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 1.5rem;">
                        <!-- Left Column -->
                        <div style="display: flex; flex-direction: column; gap: 1.5rem;">
                            <!-- Recent Courses -->
                            {{-- <div class="card"> --}}
                                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                                    <div
                                        style="padding: 1rem 1.5rem; border-bottom: 1px solid #e5e7eb; display: flex; align-items: center; justify-content: space-between;">
                                        <h2 class="text-sm" style="font-weight: 700; color: #1f2937;">Kursus Terbaru
                                        </h2>
                                        <a href="{{ route('admin.courses.index') }}"
                                            style="font-size: 0.875rem; color: #4f46e5;">Lihat Semua →</a>
                                    </div>
                                    <div style="overflow-x: auto;">
                                        <table style="width: 100%;">
                                            <thead style="background-color: #f9fafb;">
                                                <tr>
                                                    <th
                                                        style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem; color: #6b7280; text-transform: uppercase;">
                                                        Kursus</th>
                                                    <th
                                                        style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem; color: #6b7280; text-transform: uppercase;">
                                                        Kategori</th>
                                                    <th
                                                        style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem; color: #6b7280; text-transform: uppercase;">
                                                        Status</th>
                                                    <th
                                                        style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem; color: #6b7280; text-transform: uppercase;">
                                                        Pendaftaran</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @forelse($recentCourses as $course)
                                                    <tr style="border-top: 1px solid #e5e7eb;">
                                                        <td style="padding: 0.75rem 1rem;">
                                                            <div style="display: flex; align-items: center; gap: 0.75rem;">
                                                                @if($course->thumbnail)
                                                                    <img src="{{ Storage::url($course->thumbnail) }}"
                                                                        style="width: 2.5rem; height: 2.5rem; border-radius: 0.25rem; object-fit: cover;">
                                                                @else
                                                                    <div
                                                                        style="width: 2.5rem; height: 2.5rem; background-color: #e0e7ff; border-radius: 0.25rem; display: flex; align-items: center; justify-content: center;">
                                                                        <svg style="width: 1.25rem; height: 1.25rem; color: #4f46e5;"
                                                                            fill="none" stroke="currentColor"
                                                                            viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                                stroke-width="2"
                                                                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                                                                            </path>
                                                                        </svg>
                                                                    </div>
                                                                @endif
                                                                <span
                                                                    style="font-weight: 500; color: #1f2937;">{{ Str::limit($course->title, 25) }}</span>
                                                            </div>
                                                        </td>
                                                        <td style="padding: 0.75rem 1rem; color: #6b7280;">
                                                            {{ $course->category->name ?? '-' }}
                                                        </td>
                                                        <td style="padding: 0.75rem 1rem;">
                                                            <span
                                                                style="padding: 0.25rem 0.5rem; font-size: 0.75rem; border-radius: 9999px; {{ $course->status === 'published' ? 'background-color: #d1fae5; color: #059669;' : 'background-color: #fef3c7; color: #d97706;' }}">
                                                                {{ ucfirst($course->status) }}
                                                            </span>
                                                        </td>
                                                        <td style="padding: 0.75rem 1rem; color: #6b7280;">
                                                            {{ $course->enrollments_count ?? 0 }}
                                                        </td>
                                                    </tr>
                                                @empty
                                                    <tr>
                                                        <td colspan="4"
                                                            style="padding: 2rem; text-align: center; color: #6b7280;">Belum
                                                            ada kursus</td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- Recent Enrollments -->
                                {{-- <div class="card"> --}}
                                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                                        <div style="padding: 1rem 1.5rem; border-bottom: 1px solid #e5e7eb;">
                                            <h2 class="text-sm" style="font-weight: 700; color: #1f2937;">Pendaftaran
                                                Terbaru</h2>
                                        </div>
                                        <div style="padding: 1rem 1.5rem;">
                                            @forelse($recentEnrollments as $enrollment)
                                                <div
                                                    style="display: flex; align-items: center; justify-content: space-between; padding: 0.75rem 0; {{ !$loop->last ? 'border-bottom: 1px solid #e5e7eb;' : '' }}">
                                                    <div style="display: flex; align-items: center; gap: 0.75rem;">
                                                        <div
                                                            style="width: 2.5rem; height: 2.5rem; background-color: #e5e7eb; border-radius: 9999px; display: flex; align-items: center; justify-content: center; font-weight: 700; color: #6b7280;">
                                                            {{ substr($enrollment->user->name ?? 'U', 0, 1) }}
                                                        </div>
                                                        <div>
                                                            <p style="font-weight: 500; color: #1f2937;">
                                                                {{ $enrollment->user->name ?? 'Unknown' }}
                                                            </p>
                                                            <p style="font-size: 0.75rem; color: #6b7280;">enrolled in
                                                                {{ Str::limit($enrollment->course->title ?? '-', 20) }}
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <span
                                                        style="font-size: 0.75rem; color: #9ca3af;">{{ $enrollment->created_at->diffForHumans() }}</span>
                                                </div>
                                            @empty
                                                <p style="text-align: center; color: #6b7280; padding: 1rem;">Belum ada
                                                    pendaftaran</p>
                                            @endforelse
                                        </div>
                                    </div>
                                </div>

                                <!-- Right Column -->
                                <div style="display: flex; flex-direction: column; gap: 1.5rem;">
                                    <!-- Quick Actions -->
                                    {{-- <div class="card" style="padding: 1.5rem;"> --}}
                                        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden"
                                            style="padding: 1.5rem;">
                                            <h2 class="text-sm"
                                                style="font-weight: 700; color: #1f2937; margin-bottom: 1rem;">Aksi
                                                Cepat</h2>
                                            <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                                                <a href="{{ route('admin.courses.index') }}"
                                                    style="display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #e5e7eb; text-decoration: none;">
                                                    <div
                                                        style="width: 2.5rem; height: 2.5rem; background-color: #e0e7ff; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                                                        <svg style="width: 1.25rem; height: 1.25rem; color: #4f46e5;"
                                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2" d="M12 4v16m8-8H4"></path>
                                                        </svg>
                                                    </div>
                                                    <span style="font-weight: 500; color: #374151;">Tambah Kursus
                                                        Baru</span>
                                                </a>
                                                <a href="{{ route('admin.categories.index') }}"
                                                    style="display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #e5e7eb; text-decoration: none;">
                                                    <div
                                                        style="width: 2.5rem; height: 2.5rem; background-color: #d1fae5; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                                                        <svg style="width: 1.25rem; height: 1.25rem; color: #059669;"
                                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M9 13h6m-3-3v6m-9 1V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z">
                                                            </path>
                                                        </svg>
                                                    </div>
                                                    <span style="font-weight: 500; color: #374151;">Kelola
                                                        Kategori</span>
                                                </a>
                                                @if(!$isInstructor)
                                                    <a href="{{ route('admin.users.index') }}"
                                                        style="display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #e5e7eb; text-decoration: none;">
                                                        <div
                                                            style="width: 2.5rem; height: 2.5rem; background-color: #fef3c7; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center;">
                                                            <svg style="width: 1.25rem; height: 1.25rem; color: #d97706;"
                                                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z">
                                                                </path>
                                                            </svg>
                                                        </div>
                                                        <span style="font-weight: 500; color: #374151;">Kelola
                                                            Pengguna</span>
                                                    </a>
                                                @endif
                                            </div>
                                        </div>

                                        <!-- Course Status -->
                                        {{-- <div class="card" style="padding: 1.5rem;"> --}}
                                            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden"
                                                style="padding: 1.5rem;">
                                                <h2 class="text-sm"
                                                    style="font-weight: 700; color: #1f2937; margin-bottom: 1rem;">
                                                    Status Kursus</h2>
                                                <div style="margin-bottom: 1rem;">
                                                    <div
                                                        style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.5rem;">
                                                        <span
                                                            style="font-size: 0.875rem; color: #6b7280;">Dipublikasikan</span>
                                                        <span
                                                            style="font-size: 0.875rem; font-weight: 700; color: #059669;">{{ $stats['published_courses'] }}</span>
                                                    </div>
                                                    <div
                                                        style="width: 100%; background-color: #e5e7eb; border-radius: 9999px; height: 0.5rem;">
                                                        <div
                                                            style="background-color: #10b981; height: 0.5rem; border-radius: 9999px; width: {{ $stats['courses'] > 0 ? ($stats['published_courses'] / $stats['courses']) * 100 : 0 }}%;">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div>
                                                    <div
                                                        style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.5rem;">
                                                        <span style="font-size: 0.875rem; color: #6b7280;">Draf</span>
                                                        <span
                                                            style="font-size: 0.875rem; font-weight: 700; color: #d97706;">{{ $stats['draft_courses'] }}</span>
                                                    </div>
                                                    <div
                                                        style="width: 100%; background-color: #e5e7eb; border-radius: 9999px; height: 0.5rem;">
                                                        <div
                                                            style="background-color: #f59e0b; height: 0.5rem; border-radius: 9999px; width: {{ $stats['courses'] > 0 ? ($stats['draft_courses'] / $stats['courses']) * 100 : 0 }}%;">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Top Categories -->
                                            {{-- <div class="card" style="padding: 1.5rem;"> --}}
                                                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden"
                                                    style="padding: 1.5rem;">
                                                    <h2 class="text-sm"
                                                        style="font-weight: 700; color: #1f2937; margin-bottom: 1rem;">
                                                        Kategori Teratas</h2>
                                                    @forelse($topCategories as $category)
                                                        <div
                                                            style="display: flex; align-items: center; justify-content: space-between; padding: 0.5rem 0; {{ !$loop->last ? 'border-bottom: 1px solid #e5e7eb;' : '' }}">
                                                            <span
                                                                style="font-size: 0.875rem; color: #6b7280;">{{ $category->name }}</span>
                                                            <span
                                                                style="font-size: 0.75rem; color: #6b7280; background-color: #f3f4f6; padding: 0.25rem 0.5rem; border-radius: 0.25rem;">{{ $category->courses_count }}
                                                                kursus</span>
                                                        </div>
                                                    @empty
                                                        <p style="text-align: center; color: #6b7280; font-size: 0.875rem;">
                                                            Belum ada kategori</p>
                                                    @endforelse
                                                </div>
                                            </div>
                                        </div>

                                    </div>