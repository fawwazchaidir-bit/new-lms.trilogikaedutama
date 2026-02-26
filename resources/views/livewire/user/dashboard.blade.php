<div class="py-6">
    <!-- Dashboard Header -->
    <section
        class="pt-8 pb-8 bg-gradient-to-br from-white to-blue-50 dark:from-darkmode dark:to-secondary rounded-xl mb-6">
        <div class="px-7">
            <!-- Greeting -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-8">
                <div>
                    <h1 class="text-base md:text-base font-bold text-midnight-navy dark:text-white mb-2">
                        Halo, {{ Auth::user()->name }}! 👋
                    </h1>
                    <p class="text-sm md:text-sm text-slate-blue dark:text-white/70">Terus semangat dalam perjalanan
                        belajarmu</p>
                </div>
                <div class="flex items-center gap-6 mt-4 md:mt-0">
                    <!-- <div class="text-center">
                        <p class="text-xl md:text-xl font-bold text-primary">{{ $stats['points'] ?? 0 }}</p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Poin</p>
                    </div> -->
                    <!-- <div class="text-center">
                        <p class="text-xl md:text-xl font-bold text-orange-500">{{ $stats['streak'] ?? 0 }} 🔥</p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Hari Streak</p>
                    </div> -->
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-white dark:bg-secondary rounded-xl p-4 shadow-sm flex items-center gap-4">
                    <div class="w-12 h-12 bg-primary/10 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                            </path>
                        </svg>
                    </div>
                    <div>
                        <p class="text-xl md:text-xl font-bold text-midnight-navy dark:text-white">
                            {{ $stats['enrolled'] ?? 0 }}
                        </p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Program Aktif</p>
                    </div>
                </div>

                <div class="bg-white dark:bg-secondary rounded-xl p-4 shadow-sm flex items-center gap-4">
                    <div
                        class="w-12 h-12 bg-green-100 dark:bg-green-900/30 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div>
                        <p class="text-xl md:text-xl font-bold text-midnight-navy dark:text-white">
                            {{ $stats['hours'] ?? 0 }}
                        </p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Jam Belajar</p>
                    </div>
                </div>

                <div class="bg-white dark:bg-secondary rounded-xl p-4 shadow-sm flex items-center gap-4">
                    <div
                        class="w-12 h-12 bg-yellow-100 dark:bg-yellow-900/30 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z">
                            </path>
                        </svg>
                    </div>
                    <div>
                        <p class="text-xl md:text-xl font-bold text-midnight-navy dark:text-white">
                            {{ $stats['certificates'] ?? 0 }}
                        </p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Sertifikat</p>
                    </div>
                </div>

                <div class="bg-white dark:bg-secondary rounded-xl p-4 shadow-sm flex items-center gap-4">
                    <div
                        class="w-12 h-12 bg-purple-100 dark:bg-purple-900/30 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                        </svg>
                    </div>
                    <div>
                        <p class="text-xl md:text-xl font-bold text-midnight-navy dark:text-white">
                            {{ $stats['points'] ?? 0 }}
                        </p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Poin</p>
                        <!-- <p class="text-sm text-slate-blue dark:text-white/60">Streak Hari</p> -->
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Main Content -->
    <section class="py-6 bg-gray-50 dark:bg-darkmode rounded-xl">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <!-- Removed min-h-screen/container adjustment for dashboard partial -->
            <div class="grid grid-cols-1 gap-8">
                <!-- Left Column (2/3) -->
                <div class="col-span-1 border-0">
                    <!-- Program Berlangsung -->
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <h2 class="text-sm font-bold text-midnight-navy dark:text-white">Program Berlangsung</h2>
                            <a href="{{ url('/courses') }}" class="text-primary hover:underline text-sm">Jelajahi
                                Program →</a>
                        </div>

                        @if(isset($enrolledCourses) && $enrolledCourses->count() > 0)
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-2 gap-6">
                                @foreach($enrolledCourses as $enrollment)
                                    <a href="{{ route('classroom.show', $enrollment->course->slug) }}"
                                        class="group bg-white hover:bg-midnight-navy dark:bg-secondary rounded-3xl shadow-sm hover:bg-midnight-navy hover:shadow-xl transition-all duration-300 block overflow-hidden relative">

                                        <!-- Image Section -->
                                        <div class="relative h-48 overflow-hidden">
                                            @if($enrollment->course->thumbnail)
                                                <img src="{{ Storage::url($enrollment->course->thumbnail) }}"
                                                    alt="{{ $enrollment->course->title }}"
                                                    class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105">
                                            @else
                                                <div class="w-full h-full bg-gradient-to-br from-primary to-electric-aqua"></div>
                                            @endif

                                            <!-- Badges -->
                                            <div class="absolute top-4 left-4 flex gap-2">
                                                <span class="bg-orange-500 text-white text-xs px-3 py-1.5 rounded-lg">
                                                    {{ $enrollment->course->category->name ?? 'Course' }}
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Content Section -->
                                        <div class="p-6">
                                            <!-- Label -->
                                            <h3
                                                class="text-md font-bold text-midnight-navy dark:text-white group-hover:text-white mb-6 line-clamp-2 leading-tight">
                                                {{ $enrollment->course->title }}
                                            </h3>

                                            <!-- Progress Section -->
                                            <div>
                                                <div class="flex justify-between text-sm mb-2">
                                                    <span class="text-gray-500 font-semibold group-hover:text-gray-400">Progress
                                                        Kelas</span>
                                                </div>

                                                <div class="flex items-center gap-4">
                                                    <div
                                                        class="flex-1 bg-gray-200 dark:bg-gray-700 rounded-full h-3 overflow-hidden">
                                                        <div class="bg-primary h-full rounded-full transition-all duration-500 group-hover:bg-primary"
                                                            style="width: {{ $enrollment->progress ?? 0 }}%"></div>
                                                    </div>
                                                    <span
                                                        class="text-midnight-navy dark:text-white font-bold text-lg group-hover:text-white w-12 text-right">
                                                        {{ $enrollment->progress ?? 0 }}%
                                                    </span>
                                                </div>
                                                
                                                {{-- Status Indicators --}}
                                                <div class="flex items-center gap-2 mt-2 text-xs">
                                                    @php
                                                        $totalLessons = $enrollment->totalLessonsCount ?? $enrollment->course->lessons->count();
                                                        $completedLessons = $enrollment->completedLessonsCount ?? 0;
                                                        $postTest = $enrollment->course->postTest;
                                                        $passedPostTest = $postTest && $postTest->is_active ? $postTest->hasUserPassed(auth()->id()) : true;
                                                    @endphp
                                                    
                                                    <span class="inline-flex items-center gap-1 {{ $completedLessons >= $totalLessons ? 'text-emerald-600 group-hover:text-emerald-300' : 'text-gray-500 group-hover:text-gray-300' }}">
                                                        {{ $completedLessons >= $totalLessons ? '✅' : '📚' }} {{ $completedLessons }}/{{ $totalLessons }}
                                                    </span>
                                                    
                                                    @if($postTest && $postTest->is_active)
                                                        <span class="inline-flex items-center gap-1 {{ $passedPostTest ? 'text-emerald-600 group-hover:text-emerald-300' : 'text-amber-600 group-hover:text-amber-300' }}">
                                                            {{ $passedPostTest ? '✅' : '⚠️' }} Test
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <div class="bg-white dark:bg-secondary rounded-xl p-8 text-center">
                                <div
                                    class="w-16 h-16 bg-gray-100 dark:bg-gray-700 rounded-full flex items-center justify-center mx-auto mb-4">
                                    <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                                        </path>
                                    </svg>
                                </div>
                                <p class="text-slate-blue dark:text-white/60 mb-4">Belum ada program yang diikuti</p>
                                <a href="{{ url('/courses') }}"
                                    class="inline-flex items-center gap-2 bg-primary text-white py-2 px-6 rounded-lg font-medium hover:bg-primary/90 transition">
                                    Jelajahi Program
                                </a>
                            </div>
                        @endif
                    </div>

                    <!-- Program Diselesaikan -->
                    <div>
                        <div class="flex items-center justify-between mt-12 mb-4">
                            <h2 class="text-sm font-bold text-midnight-navy dark:text-white">Program Diselesaikan
                            </h2>
                        </div>

                        @if(isset($completedCourses) && $completedCourses->count() > 0)
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                @foreach($completedCourses as $enrollment)
                                    <div
                                        class="relative group bg-white dark:bg-secondary rounded-3xl shadow-sm hover:bg-midnight-navy hover:shadow-xl transition-all duration-300 block overflow-hidden ">

                                        <!-- Main Card Link -->
                                        <a href="{{ route('classroom.show', $enrollment->course->slug) }}"
                                            class="absolute inset-0 z-10 w-full h-full"></a>

                                        <!-- Image Section -->
                                        <div class="relative h-48 overflow-hidden">
                                            @if($enrollment->course->thumbnail)
                                                <img src="{{ Storage::url($enrollment->course->thumbnail) }}"
                                                    alt="{{ $enrollment->course->title }}"
                                                    class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105">
                                            @else
                                                <div class="w-full h-full bg-gradient-to-br from-primary to-electric-aqua"></div>
                                            @endif

                                            <!-- Badges -->
                                            <div class="absolute top-4 left-4 flex gap-2">
                                                <span class="bg-orange-500 text-white text-xs px-3 py-1.5 rounded-lg">
                                                    {{ $enrollment->course->category->name ?? 'Course' }}
                                                </span>
                                                <span
                                                    class="bg-green-600 text-white text-xs px-3 py-1.5 rounded-lg">Selesai</span>
                                            </div>
                                        </div>

                                        <!-- Content Section -->
                                        <div class="p-6">
                                            <h3
                                                class="text-md font-bold text-midnight-navy dark:text-white group-hover:text-white mb-6 line-clamp-2 leading-tight">
                                                {{ $enrollment->course->title }}
                                            </h3>

                                            @php
                                                $certificate = \App\Models\Certificate::where('user_id', auth()->id())
                                                    ->where('course_id', $enrollment->course_id)
                                                    ->first();
                                            @endphp

                                            <div class="relative z-20">
                                                @if($certificate)
                                                    <a href="{{ route('certificate.show', $certificate->uuid) }}" target="_blank"
                                                        class="inline-flex items-center gap-2 w-full justify-center bg-gradient-to-r from-yellow-400 to-amber-500 py-2 px-4 rounded-lg text-black text-sm font-medium hover:from-yellow-500 hover:to-amber-600 transition shadow-sm">
                                                        Lihat Sertifikat
                                                    </a>
                                                @else
                                                    <button disabled
                                                        class="inline-flex items-center gap-2 w-full justify-center bg-gray-100 text-gray-400 py-2 px-4 rounded-lg text-sm font-medium cursor-not-allowed">
                                                        Sertifikat Belum Tersedia
                                                    </button>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="bg-white dark:bg-secondary rounded-xl p-6 text-center">
                                <p class="text-slate-blue dark:text-white/60 text-sm">Belum ada program yang diselesaikan
                                </p>
                            </div>
                        @endif
                    </div>

                    <!-- Pencapaian -->
                    <!-- <div>
                        <h2 class="text-sm font-bold text-midnight-navy dark:text-white mb-4 mt-12">Pencapaian</h2>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div class="bg-white dark:bg-secondary rounded-xl p-4 text-center">
                                <div
                                    class="w-14 h-14 bg-orange-100 dark:bg-orange-900/30 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <span class="text-2xl">🔥</span>
                                </div>
                                <p class="font-bold text-midnight-navy dark:text-white text-sm">7 Hari Beruntun</p>
                                <p class="text-xs text-slate-blue dark:text-white/60">Belajar setiap hari selama
                                    seminggu</p>
                            </div>

                            <div class="bg-white dark:bg-secondary rounded-xl p-4 text-center">
                                <div
                                    class="w-14 h-14 bg-green-100 dark:bg-green-900/30 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <span class="text-2xl">🎯</span>
                                </div>
                                <p class="font-bold text-midnight-navy dark:text-white text-sm">First Completion</p>
                                <p class="text-xs text-slate-blue dark:text-white/60">Menyelesaikan program pertama</p>
                            </div>

                            <div class="bg-white dark:bg-secondary rounded-xl p-4 text-center opacity-50">
                                <div
                                    class="w-14 h-14 bg-yellow-100 dark:bg-yellow-900/30 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <span class="text-2xl">⭐</span>
                                </div>
                                <p class="font-bold text-midnight-navy dark:text-white text-sm">Rising Star</p>
                                <p class="text-xs text-slate-blue dark:text-white/60">Mencapai 1000 poin</p>
                            </div>

                            <div class="bg-white dark:bg-secondary rounded-xl p-4 text-center opacity-50">
                                <div
                                    class="w-14 h-14 bg-blue-100 dark:bg-blue-900/30 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <span class="text-2xl">📱</span>
                                </div>
                                <p class="font-bold text-midnight-navy dark:text-white text-sm">Social Learner</p>
                                <p class="text-xs text-slate-blue dark:text-white/60">Bergabung dalam 3 diskusi</p>
                            </div>
                        </div>
                    </div> -->
                </div>
            </div>
        </div>
    </section>
</div>