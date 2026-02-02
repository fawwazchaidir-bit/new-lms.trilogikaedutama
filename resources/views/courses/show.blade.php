<x-symposium-layout>
    <!-- Course Header -->
    <section class="pt-32 pb-12 bg-gradient-to-br from-white to-blue-50 dark:from-darkmode dark:to-secondary">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <div class="grid lg:grid-cols-2 gap-12">
                <!-- Course Info --> 
                <div>
                    <a href="{{ url('/courses') }}" class="inline-flex items-center text-primary mb-4 hover:underline">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                        </svg>
                        Kembali ke Courses
                    </a><br>
                    <span class="text-secondary font-medium text-end">{{ $course->category->name ?? 'Uncategorized' }}</span>
                    <h1 class="text-3xl md:text-4xl font-bold text-midnight-navy dark:text-white mt-2 mb-4">{{ $course->title }}</h1>
                    <p class="text-slate-blue dark:text-white/70 text-lg mb-6">{{ $course->description }}</p>
                    
                    <div class="flex items-center gap-6 mb-8">
                        <div class="flex items-center gap-2">
                            <svg class="w-5 h-5 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                            </svg>
                            <span class="text-midnight-navy dark:text-white">{{ $course->modules->count() }} Modul</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <svg class="w-5 h-5 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                            </svg>
                            <span class="text-midnight-navy dark:text-white">{{ $course->modules->sum(fn($m) => $m->lessons->count()) }} Lesson</span>
                        </div>
                    </div>

                    <div class="flex items-center gap-4">
                        <span class="text-3xl font-bold text-primary">
                            @if($course->price > 0)
                                Rp {{ number_format($course->price, 0, ',', '.') }}
                            @else
                                Gratis
                            @endif
                        </span>
                    </div>
                    
                    <div class="mt-6">
                        @php
                            $isEnrolled = auth()->check() && \App\Models\Enrollment::where('user_id', auth()->id())
                                ->where('course_id', $course->id)
                                ->exists();
                        @endphp
                        
                        @if($isEnrolled)
                            <a href="{{ route('classroom.show', $course->slug) }}" class="inline-flex items-center justify-center gap-2 bg-emerald-600 text-white py-4 px-8 rounded-lg font-medium hover:bg-emerald-700 transition w-full md:w-auto">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                Lanjutkan Belajar
                            </a>
                        @else
                            @auth
                                <a href="{{ route('checkout.show', $course->slug) }}" class="inline-flex items-center justify-center gap-2 bg-primary text-white py-4 px-8 rounded-lg font-medium hover:bg-primary/90 transition w-full md:w-auto">
                                    @if($course->price > 0)
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                                        Beli Sekarang
                                    @else
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                                        Bergabung Gratis
                                    @endif
                                </a>
                            @else
                                <button x-data x-on:click="$dispatch('open-modal', 'auth-modal')" class="inline-flex items-center justify-center gap-2 bg-primary text-white py-4 px-8 rounded-lg font-medium hover:bg-primary/90 transition w-full md:w-auto">
                                    @if($course->price > 0)
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                                        Beli Sekarang
                                    @else
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                                        Bergabung Gratis
                                    @endif
                                </button>
                            @endauth
                        @endif
                    </div>

    <!-- Auth Modal -->
    <x-modal name="auth-modal" :show="false" focusable>
        <div class="p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-xl font-bold text-midnight-navy dark:text-white">
                    Masuk atau Daftar
                </h2>
                <button x-on:click="$dispatch('close-modal', 'auth-modal')" class="text-slate-blue hover:text-midnight-navy dark:hover:text-white">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            
            <p class="text-slate-blue dark:text-gray-300 mb-6">
                Untuk membeli atau bergabung dengan kursus <strong>{{ $course->title }}</strong>, Anda perlu memiliki akun. Silakan masuk jika sudah punya akun, atau daftar gratis.
            </p>
            
            <div class="flex flex-col sm:flex-row gap-4 justify-end">
                <a href="{{ route('login') }}" class="inline-flex justify-center items-center px-4 py-2 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-md font-semibold text-xs text-gray-700 dark:text-gray-300 uppercase tracking-widest shadow-sm hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 disabled:opacity-25 transition">
                    Masuk
                </a>
                <a href="{{ route('register') }}" class="inline-flex justify-center items-center px-4 py-2 bg-primary border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-primary/90 focus:bg-primary/90 active:bg-primary focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 transition">
                    Daftar Gratis
                </a>
            </div>
        </div>
    </x-modal>
                </div>
                
                <!-- Course Thumbnail -->
                <div>
                    <div class="rounded-2xl overflow-hidden shadow-xl">
                        @if($course->thumbnail)
                            <img src="{{ str_starts_with($course->thumbnail, 'http') ? $course->thumbnail : Storage::url($course->thumbnail) }}" alt="{{ $course->title }}" class="w-full h-80 object-cover">
                        @else
                            <div class="w-full h-80 bg-gradient-to-br from-primary to-electric-aqua flex items-center justify-center">
                                <svg class="w-24 h-24 text-white/50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                                </svg>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Course Curriculum -->
    <section class="py-16 bg-white dark:bg-darkmode">
        <div class="container mx-auto px-7 max-w-[75rem]">
            <h2 class="text-base font-bold text-midnight-navy dark:text-white mb-8">Silabus Materi</h2>
            
            @forelse($course->modules as $index => $module)
            <div class="mb-4">
                <div class="bg-gray-50 dark:bg-secondary rounded-xl overflow-hidden">
                    <button class="w-full flex items-center justify-between p-6 text-left" onclick="toggleModule({{ $index }})">
                        <div class="flex items-center gap-4">
                            <span class="w-8 h-8 bg-primary text-white rounded-full flex items-center justify-center text-sm font-bold">{{ $index + 1 }}</span>
                            <div>
                                <h3 class="font-bold text-midnight-navy dark:text-white">{{ $module->title }}</h3>
                                <p class="text-sm text-slate-blue dark:text-white/60">{{ $module->lessons->count() }} lessons</p>
                            </div>
                        </div>
                        <svg class="w-5 h-5 text-midnight-navy dark:text-white transform transition-transform" id="icon-{{ $index }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    
                    <div class="hidden px-6 pb-6" id="module-{{ $index }}">
                        <ul class="space-y-3">
                            @foreach($module->lessons as $lesson)
                            <li class="flex items-center justify-between p-3 bg-white dark:bg-darkmode rounded-lg">
                                <div class="flex items-center gap-3">
                                    @if($lesson->type === 'video')
                                    <svg class="w-5 h-5 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                    @else
                                    <svg class="w-5 h-5 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                    </svg>
                                    @endif
                                    
                                    @if($isEnrolled || $lesson->is_preview)
                                        <a href="{{ route('classroom.show', [$course->slug, $lesson->slug]) }}" class="text-midnight-navy dark:text-white hover:text-primary hover:underline">
                                            {{ $lesson->title }}
                                        </a>
                                    @else
                                        <span class="text-midnight-navy dark:text-white cursor-not-allowed opacity-70" title="Enroll to access">
                                            {{ $lesson->title }}
                                        </span>
                                    @endif

                                    @if($lesson->is_preview)
                                    <span class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded">Preview</span>
                                    @endif
                                </div>
                                @if($lesson->duration)
                                <span class="text-sm text-slate-blue">{{ gmdate('i:s', $lesson->duration) }}</span>
                                @endif
                            </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
            @empty
            <p class="text-slate-blue text-center py-8">Kurikulum belum tersedia.</p>
            @endforelse
        </div>
    </section>

    <script>
        function toggleModule(index) {
            const content = document.getElementById('module-' + index);
            const icon = document.getElementById('icon-' + index);
            content.classList.toggle('hidden');
            icon.classList.toggle('rotate-180');
        }
    </script>
</x-symposium-layout>
