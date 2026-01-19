<div>
    <!-- Dashboard Header -->
    <section class="pt-8 pb-8 bg-gradient-to-br from-white to-blue-50 dark:from-darkmode dark:to-secondary rounded-xl mb-6">
        <div class="px-7">
            <!-- Greeting -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-8">
                <div>
                    <h1 class="text-2xl md:text-3xl font-bold text-midnight-navy dark:text-white mb-2">
                        Halo, {{ Auth::user()->name }}! 👋
                    </h1>
                    <p class="text-slate-blue dark:text-white/70">Terus semangat dalam perjalanan belajarmu</p>
                </div>
                <div class="flex items-center gap-6 mt-4 md:mt-0">
                    <div class="text-center">
                        <p class="text-3xl font-bold text-primary">{{ $stats['points'] ?? 0 }}</p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Poin</p>
                    </div>
                    <div class="text-center">
                        <p class="text-3xl font-bold text-orange-500">{{ $stats['streak'] ?? 0 }} 🔥</p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Hari Streak</p>
                    </div>
                </div>
            </div>
            
            <!-- Stats Cards -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-white dark:bg-secondary rounded-xl p-4 shadow-sm flex items-center gap-4">
                    <div class="w-12 h-12 bg-primary/10 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                        </svg>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-midnight-navy dark:text-white">{{ $stats['enrolled'] ?? 0 }}</p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Program Aktif</p>
                    </div>
                </div>
                
                <div class="bg-white dark:bg-secondary rounded-xl p-4 shadow-sm flex items-center gap-4">
                    <div class="w-12 h-12 bg-green-100 dark:bg-green-900/30 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-midnight-navy dark:text-white">{{ $stats['hours'] ?? 0 }}</p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Jam Belajar</p>
                    </div>
                </div>
                
                <div class="bg-white dark:bg-secondary rounded-xl p-4 shadow-sm flex items-center gap-4">
                    <div class="w-12 h-12 bg-yellow-100 dark:bg-yellow-900/30 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"></path>
                        </svg>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-midnight-navy dark:text-white">{{ $stats['certificates'] ?? 0 }}</p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Sertifikat</p>
                    </div>
                </div>
                
                <div class="bg-white dark:bg-secondary rounded-xl p-4 shadow-sm flex items-center gap-4">
                    <div class="w-12 h-12 bg-purple-100 dark:bg-purple-900/30 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                        </svg>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-midnight-navy dark:text-white">{{ $stats['streak'] ?? 0 }}</p>
                        <p class="text-sm text-slate-blue dark:text-white/60">Streak Hari</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Main Content -->
    <section class="py-8 bg-gray-50 dark:bg-darkmode rounded-xl">
        <div class="container mx-auto px-7 max-w-[75rem]"> <!-- Removed min-h-screen/container adjustment for dashboard partial -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left Column (2/3) -->
                <div class="lg:col-span-2 space-y-8">
                    <!-- Program Berlangsung -->
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <h2 class="text-xl font-bold text-midnight-navy dark:text-white">📚 Program Berlangsung</h2>
                            <a href="{{ url('/courses') }}" class="text-primary hover:underline text-sm">Jelajahi Program →</a>
                        </div>
                        
                        @if(isset($enrolledCourses) && $enrolledCourses->count() > 0)
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            @foreach($enrolledCourses as $enrollment)
                            <div class="bg-white dark:bg-secondary rounded-xl shadow-sm">
                                <div class="relative h-32 rounded-t-xl overflow-hidden">
                                    @if($enrollment->course->thumbnail)
                                        <img src="{{ Storage::url($enrollment->course->thumbnail) }}" alt="{{ $enrollment->course->title }}" class="w-full h-full object-cover">
                                    @else
                                        <div class="w-full h-full bg-gradient-to-br from-primary to-electric-aqua"></div>
                                    @endif
                                    <span class="absolute top-2 left-2 bg-primary text-white text-xs px-2 py-1 rounded">{{ $enrollment->course->category->name ?? 'Course' }}</span>
                                    <!-- Progress Badge -->
                                    <div class="absolute bottom-2 left-2 bg-black/70 text-white text-xs px-2 py-1 rounded flex items-center gap-1">
                                        <span>Progress</span>
                                        <span class="font-bold">{{ $enrollment->progress ?? 0 }}%</span>
                                    </div>
                                </div>
                                <div class="p-4">
                                    <h3 class="font-bold text-midnight-navy dark:text-white mb-2 line-clamp-1">{{ $enrollment->course->title }}</h3>
                                    <!-- Progress Bar -->
                                    <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2 mb-3">
                                        <div class="bg-primary h-2 rounded-full transition-all" style="width: {{ $enrollment->progress ?? 0 }}%"></div>
                                    </div>
                                    {{-- Continue Learning --}}
                                    <a href="{{ route('classroom.show', $enrollment->course->slug) }}" class="inline-flex items-center gap-2 w-full justify-center bg-green-100 dark:bg-green-900/30 py-2 px-4 rounded-lg text-green-600 text-sm font-medium hover:bg-green-600 hover:text-white transition">
                                        Lanjutkan Belajar
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                                        </svg>
                                    </a>
                                </div>
                            </div>
                            @endforeach
                        </div>
                        @else
                        <div class="bg-white dark:bg-secondary rounded-xl p-8 text-center">
                            <div class="w-16 h-16 bg-gray-100 dark:bg-gray-700 rounded-full flex items-center justify-center mx-auto mb-4">
                                <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                                </svg>
                            </div>
                            <p class="text-slate-blue dark:text-white/60 mb-4">Belum ada program yang diikuti</p>
                            <a href="{{ url('/courses') }}" class="inline-flex items-center gap-2 bg-primary text-white py-2 px-6 rounded-lg font-medium hover:bg-primary/90 transition">
                                Jelajahi Program
                            </a>
                        </div>
                        @endif
                    </div>

                    <!-- Program Diselesaikan -->
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <h2 class="text-xl font-bold text-midnight-navy dark:text-white">🎓 Program Diselesaikan</h2>
                        </div>
                        
                        @if(isset($completedCourses) && $completedCourses->count() > 0)
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            @foreach($completedCourses as $enrollment)
                            <div class="bg-white dark:bg-secondary rounded-xl shadow-sm opacity-90 hover:opacity-100 transition">
                                <div class="relative h-32 rounded-t-xl overflow-hidden grayscale hover:grayscale-0 transition duration-500">
                                    @if($enrollment->course->thumbnail)
                                        <img src="{{ Storage::url($enrollment->course->thumbnail) }}" alt="{{ $enrollment->course->title }}" class="w-full h-full object-cover">
                                    @else
                                        <div class="w-full h-full bg-gradient-to-br from-primary to-electric-aqua"></div>
                                    @endif
                                    <span class="absolute top-2 left-2 bg-green-600 text-white text-xs px-2 py-1 rounded">Selesai</span>
                                </div>
                                <div class="p-4">
                                    <h3 class="font-bold text-midnight-navy dark:text-white mb-2 line-clamp-1">{{ $enrollment->course->title }}</h3>
                                    
                                    @php
                                        $certificate = \App\Models\Certificate::where('user_id', auth()->id())
                                            ->where('course_id', $enrollment->course_id)
                                            ->first();
                                    @endphp
                                    
                                    @if($certificate)
                                        <a href="{{ route('certificate.show', $certificate->uuid) }}" 
                                           target="_blank"
                                           class="inline-flex items-center gap-2 w-full justify-center bg-gradient-to-r from-yellow-400 to-amber-500 py-2 px-4 rounded-lg text-white text-sm font-medium hover:from-yellow-500 hover:to-amber-600 transition shadow-sm">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
                                            </svg>
                                            Lihat Sertifikat
                                        </a>
                                    @else
                                        <button disabled class="inline-flex items-center gap-2 w-full justify-center bg-gray-100 text-gray-400 py-2 px-4 rounded-lg text-sm font-medium cursor-not-allowed">
                                            Sertifikat Belum Tersedia
                                        </button>
                                    @endif
                                </div>
                            </div>
                            @endforeach
                        </div>
                        @else
                        <div class="bg-white dark:bg-secondary rounded-xl p-6 text-center">
                            <p class="text-slate-blue dark:text-white/60 text-sm">Belum ada program yang diselesaikan</p>
                        </div>
                        @endif
                    </div>
                        <h2 class="text-xl font-bold text-midnight-navy dark:text-white mb-4">🏆 Pencapaian</h2>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div class="bg-white dark:bg-secondary rounded-xl p-4 text-center">
                                <div class="w-14 h-14 bg-orange-100 dark:bg-orange-900/30 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <span class="text-2xl">🔥</span>
                                </div>
                                <p class="font-bold text-midnight-navy dark:text-white text-sm">7 Hari Beruntun</p>
                                <p class="text-xs text-slate-blue dark:text-white/60">Belajar setiap hari selama seminggu</p>
                            </div>
                            
                            <div class="bg-white dark:bg-secondary rounded-xl p-4 text-center">
                                <div class="w-14 h-14 bg-green-100 dark:bg-green-900/30 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <span class="text-2xl">🎯</span>
                                </div>
                                <p class="font-bold text-midnight-navy dark:text-white text-sm">First Completion</p>
                                <p class="text-xs text-slate-blue dark:text-white/60">Menyelesaikan program pertama</p>
                            </div>
                            
                            <div class="bg-white dark:bg-secondary rounded-xl p-4 text-center opacity-50">
                                <div class="w-14 h-14 bg-yellow-100 dark:bg-yellow-900/30 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <span class="text-2xl">⭐</span>
                                </div>
                                <p class="font-bold text-midnight-navy dark:text-white text-sm">Rising Star</p>
                                <p class="text-xs text-slate-blue dark:text-white/60">Mencapai 1000 poin</p>
                            </div>
                            
                            <div class="bg-white dark:bg-secondary rounded-xl p-4 text-center opacity-50">
                                <div class="w-14 h-14 bg-blue-100 dark:bg-blue-900/30 rounded-full flex items-center justify-center mx-auto mb-2">
                                    <span class="text-2xl">📱</span>
                                </div>
                                <p class="font-bold text-midnight-navy dark:text-white text-sm">Social Learner</p>
                                <p class="text-xs text-slate-blue dark:text-white/60">Bergabung dalam 3 diskusi</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column (1/3) - Sidebar -->
                <div class="space-y-6">
                    <!-- Aksi Cepat -->
                    <div class="bg-white dark:bg-secondary rounded-xl p-6 shadow-sm">
                        <h3 class="font-bold text-midnight-navy dark:text-white mb-4">Aksi Cepat</h3>
                        <div class="space-y-3">
                            <a href="{{ url('/courses') }}" class="flex items-center gap-3 p-3 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                <div class="w-10 h-10 bg-primary/10 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                                    </svg>
                                </div>
                                <div>
                                    <p class="font-medium text-midnight-navy dark:text-white">Jelajahi Program</p>
                                    <p class="text-xs text-slate-blue dark:text-white/60">500+ program tersedia</p>
                                </div>
                            </a>
                            
                            <a href="#" class="flex items-center gap-3 p-3 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                <div class="w-10 h-10 bg-green-100 dark:bg-green-900/30 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                                    </svg>
                                </div>
                                <div>
                                    <p class="font-medium text-midnight-navy dark:text-white">Jalur Belajar</p>
                                    <p class="text-xs text-slate-blue dark:text-white/60">4 jalur tersedia</p>
                                </div>
                            </a>
                            
                            <a href="#" class="flex items-center gap-3 p-3 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                <div class="w-10 h-10 bg-purple-100 dark:bg-purple-900/30 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z"></path>
                                    </svg>
                                </div>
                                <div>
                                    <p class="font-medium text-midnight-navy dark:text-white">Forum Diskusi</p>
                                    <p class="text-xs text-slate-blue dark:text-white/60">Tanya jawab bersama</p>
                                </div>
                            </a>
                                
                                {{-- Sertifikat Saya --}}
                                @php
                                    $userCertificates = \App\Models\Certificate::where('user_id', auth()->id())
                                        ->with('course')
                                        ->latest()
                                        ->take(3)
                                        ->get();
                                @endphp
                                @if($userCertificates->count() > 0)
                                <div class="mt-2 pt-3 border-t border-gray-100 dark:border-gray-700">
                                    <a href="#" class="flex items-center gap-3 p-3 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                        <div class="w-10 h-10 bg-yellow-100 dark:bg-yellow-900/30 rounded-lg flex items-center justify-center">
                                            <svg class="w-5 h-5 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <p class="font-medium text-midnight-navy dark:text-white">Sertifikat Saya</p>
                                            <p class="text-xs text-slate-blue dark:text-white/60">{{ $userCertificates->count() }} sertifikat diperoleh</p>
                                        </div>
                                    </a>
                                    
                                    {{-- Recent Certificates --}}
                                    <div class="space-y-2 mt-2">
                                        @foreach($userCertificates as $cert)
                                        <a href="{{ route('certificate.show', $cert->uuid) }}" 
                                           target="_blank"
                                           class="block p-2 px-3 bg-gradient-to-r from-yellow-50 to-amber-50 dark:from-yellow-900/10 dark:to-amber-900/10 rounded-lg hover:from-yellow-100 hover:to-amber-100 transition">
                                            <p class="text-sm font-medium text-gray-700 dark:text-gray-300 truncate">{{ $cert->course?->title ?? 'Course' }}</p>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $cert->certificate_code }}</p>
                                        </a>
                                        @endforeach
                                    </div>
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Butuh Bantuan -->
                    <div class="bg-gray-50 from-primary to-blue-600 rounded-xl p-6 text-black">
                        <h3 class="font-bold mb-2">Butuh Bantuan?</h3>
                        <p class="text-black/80 text-sm mb-4">Tim support kami siap membantu Anda 24/7</p>
                        <a href="#" class="inline-flex items-center gap-2 bg-gray-100 py-2 px-4 rounded-lg text-sm font-medium hover:bg-gray-200 transition">
                            Hubungi Support
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
