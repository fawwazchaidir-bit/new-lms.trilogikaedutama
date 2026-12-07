<div class="flex-1 flex overflow-hidden w-full h-full relative" x-data="{ 
         sidebarOpen: window.innerWidth >= 1024,
         isMobile: window.innerWidth < 1024,
         init() {
             window.addEventListener('resize', () => {
                 const wasMobile = this.isMobile;
                 this.isMobile = window.innerWidth < 1024;
                 if (this.isMobile !== wasMobile) {
                     this.sidebarOpen = !this.isMobile;
                 }
             });
         }
     }">

    <!-- Mobile Backdrop -->
    <div x-show="isMobile && sidebarOpen" @click="sidebarOpen = false"
        x-transition:enter="transition-opacity ease-linear duration-300" x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100" x-transition:leave="transition-opacity ease-linear duration-300"
        x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-40 lg:hidden" style="display: none;">
    </div>

    <!-- Sidebar Container -->
    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
        class="fixed inset-y-0 left-0 z-50 w-80 lg:static lg:inset-auto lg:w-80 transition-transform duration-300 ease-in-out flex flex-col h-full">
        <!-- The Card Itself -->
        <div class="h-full flex flex-col p-4 lg:py-6 lg:pl-6 lg:pr-2">
            <div
                class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 flex-1 flex flex-col overflow-hidden relative">

                <!-- Mobile Close Button -->
                <button @click="sidebarOpen = false"
                    class="absolute right-1 top-4 lg:hidden text-gray-500 hover:text-gray-700 bg-gray-50 rounded-full p-1">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                        </path>
                    </svg>
                </button>

                <!-- Sidebar Content -->
                <div class="p-5 border-b border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/50">
                    <h2 class="text-base font-bold text-gray-900 dark:text-white line-clamp-2 pr-6">{{ $course->title }}
                    </h2>
                    <div class="mt-3 w-full bg-gray-200 rounded-full h-1.5 dark:bg-gray-700">
                        @php
                            $totalLessons = $course->lessons->count();
                            $completedLessons = count($progress);
                            $percent = $totalLessons > 0 ? ($completedLessons / $totalLessons) * 100 : 0;
                        @endphp
                        <div class="bg-indigo-600 h-1.5 rounded-full transition-all duration-500"
                            style="width: {{ $percent }}%"></div>
                    </div>
                    <p class="text-xs text-gray-500 mt-2">{{ $completedLessons }} of {{ $totalLessons }} lessons
                        completed ({{ round($percent) }}%)</p>
                </div>

                <div class="flex-1 overflow-y-auto custom-scrollbar">
                    <div class="px-2 py-4 space-y-4">
                        {{-- Pre-Test Section (above modules) --}}
                        @php
                            $coursePreTest = $course->preTest;
                        @endphp
                        @if($coursePreTest && $coursePreTest->is_active && $isEnrolled)
                            <div class="pb-4 mb-2 border-b border-gray-200 dark:border-gray-700">
                                <div class="px-3 pb-2">
                                    <p class="text-xs font-semibold text-blue-500 uppercase tracking-wider">Pre-Test</p>
                                </div>
                                <a href="{{ route('classroom.show', [$course->slug, 'pre-test']) }}"
                                    class="flex items-start gap-3 px-3 py-2.5 text-sm rounded-lg transition-colors group
                                                                                                           {{ $showPreTest ? 'bg-blue-50 text-blue-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900' }}">
                                    <div class="mt-0.5 flex-shrink-0">
                                        @if($showPreTest)
                                            <div
                                                class="w-5 h-5 rounded-full border-2 border-blue-600 flex items-center justify-center">
                                                <div class="w-2 h-2 bg-blue-600 rounded-full animate-pulse"></div>
                                            </div>
                                        @elseif($hasCompletedPreTest)
                                            <div
                                                class="w-5 h-5 rounded-full bg-emerald-500 text-white flex items-center justify-center">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                                        d="M5 13l4 4L19 7"></path>
                                                </svg>
                                            </div>
                                        @else
                                            <div
                                                class="w-5 h-5 rounded-full border-2 border-blue-400 bg-blue-50 flex items-center justify-center">
                                                <svg class="w-3 h-3 text-blue-500" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                                                    </path>
                                                </svg>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="flex-1">
                                        <p>{{ $coursePreTest->title }}</p>
                                        <p class="text-xs text-gray-400 mt-0.5">
                                            @if($hasCompletedPreTest)
                                                ✅ Selesai
                                            @else
                                                {{ $coursePreTest->questions->count() }} soal • 1x percobaan
                                            @endif
                                        </p>
                                    </div>
                                </a>
                            </div>
                        @endif

                        @foreach($course->modules()->orderBy('order')->get() as $module)
                            <div x-data="{ open: true }">
                                <button @click="open = !open"
                                    class="flex items-center justify-between w-full px-3 py-2 text-left text-sm font-semibold text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700/50 rounded-lg group">
                                    <span>{{ $module->title }}</span>
                                    <svg class="w-4 h-4 text-gray-400 group-hover:text-gray-600 transition-transform"
                                        :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </button>

                                <div x-show="open" class="mt-1 space-y-1">
                                    @foreach($module->lessons()->orderBy('order')->get() as $lesson)
                                        @php
                                            $isActive = $activeLesson && $activeLesson->id === $lesson->id;
                                            $isCompleted = isset($progress[$lesson->id]);
                                            $isAccessible = $this->isLessonAccessible($lesson, $allLessons, $progress);
                                        @endphp

                                        @if($isAccessible)
                                            <a href="{{ route('classroom.show', [$course->slug, $lesson->slug]) }}"
                                                class="flex items-start gap-3 px-3 py-2.5 text-sm rounded-lg transition-colors group relative
                                                                                                                                                                {{ $isActive ? 'bg-indigo-50 text-indigo-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900' }}">

                                                <!-- Status Icon -->
                                                <div class="mt-0.5 flex-shrink-0">
                                                    @if($isActive)
                                                        <div
                                                            class="w-5 h-5 rounded-full border-2 border-indigo-600 flex items-center justify-center">
                                                            <div class="w-2 h-2 bg-indigo-600 rounded-full animate-pulse"></div>
                                                        </div>
                                                    @elseif($isCompleted)
                                                        <div
                                                            class="w-5 h-5 rounded-full bg-emerald-500 text-white flex items-center justify-center">
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                                                    d="M5 13l4 4L19 7"></path>
                                                            </svg>
                                                        </div>
                                                    @else
                                                        <div
                                                            class="w-5 h-5 rounded-full border-2 border-gray-300 group-hover:border-gray-400">
                                                        </div>
                                                    @endif
                                                </div>

                                                <div class="flex-1">
                                                    <p class="{{ $isCompleted && !$isActive ? 'line-through text-gray-400' : '' }}">
                                                        {{ $lesson->title }}
                                                    </p>
                                                    <div class="flex items-center gap-2 mt-1 text-xs opacity-70">
                                                        @if($lesson->type === 'video')
                                                            <span class="flex items-center"><svg class="w-3 h-3 mr-1" fill="none"
                                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z">
                                                                    </path>
                                                                </svg> {{ floor($lesson->duration / 60) }} min</span>
                                                        @elseif($lesson->type === 'document')
                                                            <span class="flex items-center"><svg class="w-3 h-3 mr-1" fill="none"
                                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                                    </path>
                                                                </svg> PDF</span>
                                                        @elseif($lesson->type === 'quiz')
                                                            <span class="flex items-center text-indigo-600"><svg class="w-3 h-3 mr-1"
                                                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                                                    </path>
                                                                </svg> Quiz</span>
                                                        @elseif($lesson->type === 'task')
                                                            <span class="flex items-center text-violet-600"><svg class="w-3 h-3 mr-1"
                                                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                                                                    </path>
                                                                </svg> Tugas</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </a>
                                        @else
                                            {{-- Locked Lesson --}}
                                            <div
                                                class="flex items-start gap-3 px-3 py-2.5 text-sm rounded-lg opacity-50 cursor-not-allowed relative">
                                                <!-- Lock Icon -->
                                                <div class="mt-0.5 flex-shrink-0">
                                                    <div
                                                        class="w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center">
                                                        <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z">
                                                            </path>
                                                        </svg>
                                                    </div>
                                                </div>

                                                <div class="flex-1">
                                                    <p class="text-gray-400">{{ $lesson->title }}</p>
                                                    <div class="flex items-center gap-2 mt-1 text-xs text-gray-400">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z">
                                                            </path>
                                                        </svg>
                                                        {{ !$hasCompletedPreTest ? 'Selesaikan Pre-Test terlebih dahulu' : 'Selesaikan materi sebelumnya' }}
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @endforeach

                        {{-- Post-Test Section --}}
                        @php
                            $coursePostTest = $course->postTest;
                            $hasPassedPostTest = $coursePostTest && $coursePostTest->hasUserPassed(auth()->id());
                            $totalLessonsCount = $course->lessons->count();
                            $completedLessonsCount = count($progress);
                            $allLessonsCompleted = $totalLessonsCount > 0 && $completedLessonsCount >= $totalLessonsCount;
                            $canAccessPostTest = $allLessonsCompleted || auth()->user()?->hasRole(['admin', 'instructor']);
                        @endphp
                        @if($coursePostTest && $coursePostTest->is_active && $isEnrolled)
                                <div class="border-t border-gray-200 dark:border-gray-700 pt-4 mt-4">
                                    <div class="px-3 pb-2">
                                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Post-Test</p>
                                    </div>

                                    @if($canAccessPostTest)
                                        <a href="{{ route('classroom.show', [$course->slug, 'post-test']) }}"
                                            class="flex items-start gap-3 px-3 py-2.5 text-sm rounded-lg transition-colors group
                                                                                                                                            {{ $showPostTest ? 'bg-indigo-50 text-indigo-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900' }}">
                                    @else
                                            <div
                                                class="flex items-start gap-3 px-3 py-2.5 text-sm rounded-lg opacity-50 cursor-not-allowed">
                                        @endif

                                            <div class="mt-0.5 flex-shrink-0">
                                                @if(!$canAccessPostTest)
                                                    <div
                                                        class="w-5 h-5 rounded-full border-2 border-gray-300 bg-gray-100 flex items-center justify-center">
                                                        <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z">
                                                            </path>
                                                        </svg>
                                                    </div>
                                                @elseif($showPostTest)
                                                    <div
                                                        class="w-5 h-5 rounded-full border-2 border-indigo-600 flex items-center justify-center">
                                                        <div class="w-2 h-2 bg-indigo-600 rounded-full animate-pulse"></div>
                                                    </div>
                                                @elseif($hasPassedPostTest)
                                                    <div
                                                        class="w-5 h-5 rounded-full bg-emerald-500 text-white flex items-center justify-center">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                                                d="M5 13l4 4L19 7"></path>
                                                        </svg>
                                                    </div>
                                                @else
                                                    <div
                                                        class="w-5 h-5 rounded-full border-2 border-amber-400 bg-amber-50 flex items-center justify-center">
                                                        <svg class="w-3 h-3 text-amber-500" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4">
                                                            </path>
                                                        </svg>
                                                    </div>
                                                @endif
                                            </div>
                                            <div class="flex-1">
                                                <p class="{{ !$canAccessPostTest ? 'text-gray-400' : '' }}">
                                                    {{ $coursePostTest->title }}
                                                </p>
                                                <p class="text-xs text-gray-400 mt-0.5">
                                                    @if(!$canAccessPostTest)
                                                        🔒 Selesaikan semua materi
                                                    @elseif($hasPassedPostTest)
                                                        ✅ Lulus
                                                    @else
                                                        {{ $coursePostTest->questionsPerAttempt() }} soal • Min:
                                                        {{ $coursePostTest->passing_score }}%
                                                    @endif
                                                </p>
                                            </div>

                                            @if($canAccessPostTest)
                                                </a>
                                            @else
                                        </div>
                                    @endif
                            </div>
                        @endif

                    {{-- Final Assignment Section --}}
                    @if($course->submission_enabled && $isEnrolled)
                        <div class="border-t border-gray-200 dark:border-gray-700 pt-4 mt-4">
                            <div class="px-3 pb-2">
                                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Tugas Akhir</p>
                            </div>
                            @php
                                $userSubmission = $course->getSubmissionForUser(auth()->id());
                            @endphp
                            <a href="{{ route('classroom.show', [$course->slug, 'final-assignment']) }}"
                                class="flex items-start gap-3 px-3 py-2.5 text-sm rounded-lg transition-colors group
                                                                                                       {{ $showSubmission ? 'bg-indigo-50 text-indigo-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900' }}">
                                <div class="mt-0.5 flex-shrink-0">
                                    @if($showSubmission)
                                        <div
                                            class="w-5 h-5 rounded-full border-2 border-indigo-600 flex items-center justify-center">
                                            <div class="w-2 h-2 bg-indigo-600 rounded-full animate-pulse"></div>
                                        </div>
                                    @elseif($userSubmission && $userSubmission->status === 'graded')
                                        <div
                                            class="w-5 h-5 rounded-full bg-emerald-500 text-white flex items-center justify-center">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                                    d="M5 13l4 4L19 7"></path>
                                            </svg>
                                        </div>
                                    @elseif($userSubmission && $userSubmission->status === 'pending')
                                        <div
                                            class="w-5 h-5 rounded-full bg-yellow-500 text-white flex items-center justify-center">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                        </div>
                                    @elseif($userSubmission && $userSubmission->status === 'revision')
                                        <div
                                            class="w-5 h-5 rounded-full bg-orange-500 text-white flex items-center justify-center">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M12 9v2m0 4h.01"></path>
                                            </svg>
                                        </div>
                                    @else
                                        <div class="w-5 h-5 rounded-full border-2 border-gray-300 group-hover:border-gray-400">
                                        </div>
                                    @endif
                                </div>
                                <div class="flex-1">
                                    <p>Final Assignment</p>
                                    <p class="text-xs text-gray-400 mt-0.5">
                                        @if($userSubmission)
                                            @if($userSubmission->status === 'graded')
                                                Nilai: {{ number_format($userSubmission->score, 0) }}
                                            @elseif($userSubmission->status === 'pending')
                                                Menunggu penilaian
                                            @else
                                                Perlu revisi
                                            @endif
                                        @else
                                            Belum dikumpulkan
                                        @endif
                                    </p>
                                </div>
                            </a>
                        </div>
                    @endif

                    {{-- Course Completion Button --}}
                    @php
                        $totalLessonsCount = $course->lessons->count();
                        $completedLessonsCount = count($progress);
                        $progressPercent = $totalLessonsCount > 0 ? ($completedLessonsCount / $totalLessonsCount) * 100 : 0;
                        $hasCertificate = \App\Models\Certificate::where('user_id', auth()->id())
                            ->where('course_id', $course->id)
                            ->exists();

                        // Check if user meets all completion requirements
                        $meetsAllRequirements = $progressPercent >= 100;

                        // Check post-test requirement if active
                        if ($coursePostTest && $coursePostTest->is_active) {
                            $meetsAllRequirements = $meetsAllRequirements && $hasPassedPostTest;
                        }

                        // Check grade requirement
                        $courseGrade = \App\Models\CourseGrade::where('user_id', auth()->id())
                            ->where('course_id', $course->id)
                            ->first();
                        if ($courseGrade) {
                            $meetsAllRequirements = $meetsAllRequirements && $courseGrade->passed;
                        } else {
                            $meetsAllRequirements = false;
                        }
                    @endphp

                    @if($meetsAllRequirements && $isEnrolled)
                        <div class="border-t border-gray-200 dark:border-gray-700 pt-4 mt-4 px-3 pb-4">
                            @if($hasCertificate)
                                {{-- Already has certificate --}}
                                <a href="{{ route('course.completed', $course->slug) }}"
                                    class="flex items-center justify-center gap-2 w-full py-3 px-4 bg-gradient-to-r from-yellow-400 to-amber-500 text-white rounded-xl font-semibold hover:from-yellow-500 hover:to-amber-600 transition shadow-lg translate-y-0 hover:-translate-y-0.5">
                                    <span class="text-lg">🏆</span>
                                    Lihat Sertifikat
                                </a>
                            @else
                                {{-- Ready to get certificate --}}
                                <a href="{{ route('course.completed', $course->slug) }}"
                                    class="flex items-center justify-center gap-2 w-full py-3 px-4 bg-gradient-to-r from-emerald-500 to-teal-500 text-white rounded-xl font-semibold hover:from-emerald-600 hover:to-teal-600 transition shadow-lg animate-pulse">
                                    <span class="text-lg">🎉</span>
                                    Selesai & Dapatkan Sertifikat
                                </a>
                            @endif
                        </div>
                    @endif

                    {{-- Syarat Kelulusan Checklist --}}
                    @if($isEnrolled)
                        <div class="border-t border-gray-200 dark:border-gray-700 pt-4 mt-4 px-3 pb-4">
                            <div class="mb-2">
                                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Syarat Kelulusan</p>
                            </div>
                            <div class="space-y-2">
                                {{-- Lessons Completion --}}
                                <div class="flex items-center gap-2 text-sm">
                                    @if($completedLessonsCount >= $totalLessonsCount)
                                        <span class="text-emerald-500 text-base">✅</span>
                                    @else
                                        <span class="text-gray-400 text-base">⬜</span>
                                    @endif
                                    <span class="text-gray-600 dark:text-gray-300">Materi:
                                        {{ $completedLessonsCount }}/{{ $totalLessonsCount }}</span>
                                </div>

                                {{-- Post Test Status --}}
                                @if($coursePostTest && $coursePostTest->is_active)
                                    <div class="flex items-center gap-2 text-sm">
                                        @if($hasPassedPostTest)
                                            <span class="text-emerald-500 text-base">✅</span>
                                            <span class="text-gray-600 dark:text-gray-300">Post Test: Lulus</span>
                                        @else
                                            <span class="text-amber-500 text-base">⚠️</span>
                                            <span class="text-gray-600 dark:text-gray-300">Post Test: Belum Lulus</span>
                                        @endif
                                    </div>
                                @endif

                                {{-- Final Score --}}
                                @if($hasCertificate)
                                    @php
                                        $cert = \App\Models\Certificate::where('user_id', auth()->id())
                                            ->where('course_id', $course->id)
                                            ->first();
                                    @endphp
                                    @if($cert)
                                        <div class="flex items-center gap-2 text-sm">
                                            <span class="text-emerald-500 text-base">✅</span>
                                            <span class="text-gray-600 dark:text-gray-300">Nilai Akhir:
                                                {{ number_format($cert->final_score, 0) }}%</span>
                                        </div>
                                    @endif
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
</div>
</aside>

<!-- Main Content Container -->
<div class="flex-1 flex flex-col h-full overflow-hidden relative min-w-0">
    <div class="flex-1 flex flex-col h-full p-4 lg:py-6 lg:pr-6 lg:pl-2">

        <!-- Mobile Toggle -->
        <div class="lg:hidden mb-4 flex items-center justify-between gap-3">
            <button @click="sidebarOpen = true"
                class="flex items-center gap-2 bg-white dark:bg-gray-800 py-2.5 px-4 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-50 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7">
                    </path>
                </svg>
                <span class="text-sm font-semibold">Menu Materi</span>
            </button>
            <div class="font-bold text-gray-900 dark:text-white truncate flex-1 text-right">{{ $course->title }}
            </div>
        </div>

        {{-- Preview Mode Banner --}}
        @if($isPreviewMode)
            <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 mb-4 flex items-center gap-3">
                <div class="w-8 h-8 bg-amber-100 rounded-full flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                        </path>
                    </svg>
                </div>
                <div>
                    <p class="font-semibold text-amber-800 text-sm">Mode Preview</p>
                    <p class="text-xs text-amber-600">Anda melihat lesson ini sebagai admin/instruktur. Progress tidak
                        akan dicatat.</p>
                </div>
            </div>
        @endif

        <!-- Content Card -->
        <div
            class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 flex-1 flex flex-col overflow-hidden relative">
            @if($showSubmission)
                {{-- Dedicated Final Assignment Page --}}
                <div class="flex-1 overflow-y-auto bg-white dark:bg-gray-800 p-4 lg:p-8 flex flex-col items-center">
                    <div class="w-full max-w-3xl space-y-6">
                        <livewire:classroom.submission-form :course="$course" />
                    </div>
                </div>
            @elseif($showPreTest && $preTest)
                {{-- Dedicated Pre-Test Page --}}
                <div class="flex-1 overflow-y-auto bg-gray-50/50 dark:bg-gray-900 p-4 lg:p-8 flex flex-col items-center">
                    <div class="w-full max-w-3xl space-y-6">
                        <livewire:classroom.pre-test-player :preTest="$preTest" :key="$preTest->id" />
                    </div>
                </div>
            @elseif($showPostTest && $postTest)
                {{-- Dedicated Post-Test Page --}}
                <div class="flex-1 overflow-y-auto bg-gray-50/50 dark:bg-gray-900 p-4 lg:p-8 flex flex-col items-center">
                    <div class="w-full max-w-3xl space-y-6">
                        <livewire:classroom.post-test-player :postTest="$postTest" :key="$postTest->id" />
                    </div>
                </div>
            @elseif($activeLesson)
                <!-- Viewer -->
                <div class="flex-1 overflow-y-auto bg-gray-50/50 dark:bg-gray-900 p-4 lg:p-8 flex flex-col items-center">
                    <div class="w-full max-w-[1600px] space-y-6 flex-1 flex flex-col">

                        <!-- Media Player / Content Area -->
                        @if($activeLesson->type === 'video')
                            <div
                                class="bg-black rounded-2xl shadow-2xl overflow-hidden aspect-video relative group w-full max-w-6xl mx-auto ring-1 ring-gray-900/5">
                                @if(\Illuminate\Support\Str::startsWith($activeLesson->content, 'http'))
                                    @php
                                        $pattern = '/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/i';
                                        $hasMatch = preg_match($pattern, $activeLesson->content, $matches);
                                        $videoId = $hasMatch ? $matches[1] : null;
                                        $embedUrl = $videoId ? "https://www.youtube.com/embed/{$videoId}?enablejsapi=1" : $activeLesson->content;
                                    @endphp
                                    <iframe id="youtube-player" src="{{ $embedUrl }}" class="w-full h-full" frameborder="0"
                                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                        allowfullscreen></iframe>
                                @else
                                    <video controls class="w-full h-full object-contain">
                                        <source src="{{ \Illuminate\Support\Facades\Storage::url($activeLesson->content) }}"
                                            type="video/mp4">
                                        Your browser does not support the video tag.
                                    </video>
                                @endif
                            </div>
                        @elseif($activeLesson->type === 'document')
                            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden h-[85vh] w-full relative"
                                x-data="pdfViewer()" data-src="{{ route('lesson.document', $activeLesson) }}"
                                @contextmenu.prevent>

                                <!-- PDF Canvas. wire:ignore: kanvas digambar oleh JS, jangan direset saat Livewire me-render ulang.
                                     scrollbar-gutter menjaga lebar tetap agar render ulang tidak berulang karena scrollbar. -->
                                <div class="w-full h-[calc(100%-60px)] overflow-auto bg-gray-100 p-4" x-ref="container" wire:ignore
                                    style="scrollbar-gutter: stable"
                                    :class="{'cursor-grab': isHandToolActive && !isDragging, 'cursor-grabbing': isHandToolActive && isDragging}"
                                    @mousedown="startDrag($event)" @mousemove="drag($event)" @mouseup="stopDrag()"
                                    @mouseleave="stopDrag()">
                                    <canvas id="pdf-canvas" x-ref="canvas" class="shadow-lg mx-auto block"></canvas>
                                </div>

                                <!-- Custom Controls -->
                                <div
                                    class="absolute bottom-0 left-0 right-0 bg-white border-t border-gray-200 px-2 sm:px-4 py-2 sm:py-3 flex items-center justify-between gap-2">
                                    <button @click="previousPage()" :disabled="currentPage <= 1"
                                        class="px-3 sm:px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 disabled:bg-gray-300 disabled:cursor-not-allowed transition-colors flex items-center gap-1 sm:gap-2">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M15 19l-7-7 7-7"></path>
                                        </svg>
                                        <span class="hidden sm:inline">Previous</span>
                                    </button>

                                    <div class="flex items-center gap-2 sm:gap-4 flex-1 justify-center min-w-0">
                                        <span class="text-xs sm:text-sm text-gray-600 whitespace-nowrap">
                                            <span class="hidden sm:inline">Page</span> <span x-text="currentPage"></span>
                                            / <span x-text="totalPages"></span>
                                        </span>
                                        <div class="flex gap-1 sm:gap-2">
                                            <!-- Hand Tool Button -->
                                            <button @click="toggleHandTool()"
                                                class="p-1.5 sm:p-2 rounded-lg transition-colors border"
                                                :class="isHandToolActive ? 'bg-indigo-100 text-indigo-700 border-indigo-200' : 'hover:bg-gray-100 border-transparent text-gray-600'"
                                                title="Hand Tool (Pan)">
                                                <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M7 11.5V14m0-2.5v-6a1.5 1.5 0 113 0m-3 6a1.5 1.5 0 00-3 0v2a7.5 7.5 0 0015 0v-5a1.5 1.5 0 00-3 0m-6-3V11m0-5.5v-1a1.5 1.5 0 013 0v1m0 0V11m0-5.5a1.5 1.5 0 013 0v3m0 0V11">
                                                    </path>
                                                </svg>
                                            </button>
                                            <div class="w-px h-6 bg-gray-300 mx-1"></div>
                                            <button @click="zoomOut()" :disabled="!canZoomOut"
                                                class="p-1.5 sm:p-2 hover:bg-gray-100 rounded-lg transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                                                title="Zoom Out">
                                                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-gray-600" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM13 10H7"></path>
                                                </svg>
                                            </button>
                                            <span
                                                class="px-1 sm:px-3 py-2 text-xs sm:text-sm text-gray-600 min-w-[3rem] text-center"
                                                x-text="Math.round(zoom * 100) + '%'"></span>
                                            <button @click="zoomIn()" :disabled="!canZoomIn"
                                                class="p-1.5 sm:p-2 hover:bg-gray-100 rounded-lg transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                                                title="Zoom In">
                                                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-gray-600" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7">
                                                    </path>
                                                </svg>
                                            </button>
                                        </div>
                                    </div>

                                    <button @click="nextPage()" :disabled="currentPage >= totalPages"
                                        class="px-3 sm:px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 disabled:bg-gray-300 disabled:cursor-not-allowed transition-colors flex items-center gap-1 sm:gap-2">
                                        <span class="hidden sm:inline">Next</span>
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 5l7 7-7 7"></path>
                                        </svg>
                                    </button>
                                </div>

                                <!-- Pesan galat (menggantikan alert()) -->
                                <div x-show="error" style="display: none;" role="alert"
                                    class="absolute inset-0 bg-white flex items-center justify-center p-6 text-center">
                                    <p class="text-sm text-gray-700" x-text="error"></p>
                                </div>

                                <!-- Loading Indicator -->
                                <div x-show="loading && !error"
                                    class="absolute inset-0 bg-white bg-opacity-90 flex items-center justify-center">
                                    <div class="text-center">
                                        <svg class="animate-spin h-12 w-12 text-indigo-600 mx-auto mb-4" fill="none"
                                            viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                        <p class="text-gray-600">Loading PDF...</p>
                                    </div>
                                </div>
                            </div>

                            @push('scripts')
                                <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
                                <script>
                                    // Set PDF.js worker
                                    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

                                    function pdfViewer() {
                                        // Objek PDF.js dan penanda render disimpan di closure, BUKAN di state reaktif Alpine:
                                        // Proxy Alpine merusak private member PDF.js ("Cannot read private member #d").
                                        let pdfDocument = null;
                                        let loadingTask = null;
                                        let renderTask = null;
                                        let renderSeq = 0;
                                        let renderedPage = 0;
                                        let resizeObserver = null;
                                        let resizeTimer = null;
                                        let lastWidth = 0;
                                        let keyHandler = null;
                                        let destroyed = false;

                                        const ZOOM_STEPS = [0.75, 1, 1.25, 1.5, 2, 3];
                                        const MAX_PIXELS = 16000000; // batas aman canvas di HP (Safari iOS ketat)
                                        const LOAD_ERROR = 'Dokumen tidak dapat dimuat. Muat ulang halaman atau hubungi admin.';

                                        return {
                                            currentPage: 1,
                                            totalPages: 0,
                                            zoom: 1, // 1 = pas lebar kontainer
                                            loading: true,
                                            error: null,
                                            isHandToolActive: false,
                                            isDragging: false,
                                            startX: 0,
                                            startY: 0,
                                            scrollLeft: 0,
                                            scrollTop: 0,

                                            get canZoomIn() { return this.zoom < ZOOM_STEPS[ZOOM_STEPS.length - 1]; },
                                            get canZoomOut() { return this.zoom > ZOOM_STEPS[0]; },

                                            toggleHandTool() {
                                                this.isHandToolActive = !this.isHandToolActive;
                                                this.isDragging = false;
                                            },

                                            startDrag(e) {
                                                if (!this.isHandToolActive) return;
                                                this.isDragging = true;
                                                this.startX = e.pageX - this.$refs.container.offsetLeft;
                                                this.startY = e.pageY - this.$refs.container.offsetTop;
                                                this.scrollLeft = this.$refs.container.scrollLeft;
                                                this.scrollTop = this.$refs.container.scrollTop;
                                            },

                                            drag(e) {
                                                if (!this.isDragging || !this.isHandToolActive) return;
                                                e.preventDefault();
                                                const x = e.pageX - this.$refs.container.offsetLeft;
                                                const y = e.pageY - this.$refs.container.offsetTop;
                                                const walkX = (x - this.startX);
                                                const walkY = (y - this.startY);
                                                this.$refs.container.scrollLeft = this.scrollLeft - walkX;
                                                this.$refs.container.scrollTop = this.scrollTop - walkY;
                                            },

                                            stopDrag() {
                                                this.isDragging = false;
                                            },

                                            // Alpine memanggil init() otomatis satu kali.
                                            init() {
                                                const url = this.$el.dataset.src;
                                                if (!url) {
                                                    console.error('Invalid PDF URL:', url);
                                                    this.fail(LOAD_ERROR);
                                                    return;
                                                }

                                                // Pintasan Ctrl+S / Ctrl+P diblok hanya demi kenyamanan, BUKAN proteksi berkas.
                                                keyHandler = (e) => {
                                                    if ((e.ctrlKey || e.metaKey) && (e.key === 'p' || e.key === 's')) {
                                                        e.preventDefault();
                                                    }
                                                };
                                                document.addEventListener('keydown', keyHandler);

                                                this.load(url);
                                            },

                                            destroy() {
                                                destroyed = true;
                                                clearTimeout(resizeTimer);
                                                resizeObserver?.disconnect();
                                                if (keyHandler) document.removeEventListener('keydown', keyHandler);
                                                renderTask?.cancel();
                                                loadingTask?.destroy();
                                                pdfDocument = null;
                                            },

                                            fail(message) {
                                                this.error = message;
                                                this.loading = false;
                                            },

                                            async load(url) {
                                                try {
                                                    // Muat via url (bukan fetch -> ArrayBuffer) agar PDF.js memakai Range request
                                                    // dan halaman pertama tampil sebelum seluruh berkas selesai diunduh.
                                                    loadingTask = pdfjsLib.getDocument({ url: url, isEvalSupported: false });
                                                    const pdf = await loadingTask.promise;
                                                    if (destroyed) return;

                                                    pdfDocument = pdf;
                                                    this.totalPages = pdf.numPages;
                                                    lastWidth = Math.round(this.$refs.container.clientWidth);
                                                    this.observeResize();
                                                    await this.renderPage(1);
                                                } catch (error) {
                                                    if (destroyed) return;
                                                    console.error('Error loading PDF:', url, error);
                                                    this.fail(LOAD_ERROR);
                                                }
                                            },

                                            // Render ulang saat lebar kontainer berubah (rotasi HP, ubah ukuran jendela).
                                            observeResize() {
                                                if (!('ResizeObserver' in window)) return;
                                                resizeObserver = new ResizeObserver(() => {
                                                    clearTimeout(resizeTimer);
                                                    resizeTimer = setTimeout(() => {
                                                        if (destroyed || !pdfDocument) return;
                                                        const width = Math.round(this.$refs.container.clientWidth);
                                                        if (width === 0 || width === lastWidth) return;
                                                        lastWidth = width;
                                                        this.renderPage(this.currentPage);
                                                    }, 150);
                                                });
                                                resizeObserver.observe(this.$refs.container);
                                            },

                                            async renderPage(num) {
                                                if (!pdfDocument) return;
                                                const seq = ++renderSeq;
                                                this.loading = true;

                                                try {
                                                    // Klik zoom/halaman cepat: batalkan render lama sebelum memakai canvas yang sama.
                                                    const previous = renderTask;
                                                    renderTask = null;
                                                    if (previous) {
                                                        previous.cancel();
                                                        try { await previous.promise; } catch (e) { /* dibatalkan */ }
                                                    }
                                                    if (seq !== renderSeq) return;

                                                    const page = await pdfDocument.getPage(num);
                                                    if (seq !== renderSeq) return;

                                                    const canvas = this.$refs.canvas;
                                                    const container = this.$refs.container;

                                                    // Ukuran CSS: pas lebar kontainer x zoom. Ukuran bitmap: ukuran CSS x devicePixelRatio,
                                                    // supaya tidak diperbesar oleh browser (penyebab utama tulisan buram di layar 2x/3x).
                                                    const avail = Math.max(container.clientWidth - 32, 200);
                                                    const base = page.getViewport({ scale: 1 });
                                                    const cssScale = (avail / base.width) * this.zoom;
                                                    const cssW = base.width * cssScale;
                                                    const cssH = base.height * cssScale;

                                                    let out = Math.min(window.devicePixelRatio || 1, 3);
                                                    if (cssW * cssH * out * out > MAX_PIXELS) {
                                                        out = Math.sqrt(MAX_PIXELS / (cssW * cssH));
                                                    }

                                                    // Simpan posisi gulir relatif agar zoom/rotasi pada halaman yang sama tidak melompat ke atas.
                                                    const samePage = renderedPage === num;
                                                    const ratioX = container.scrollWidth ? container.scrollLeft / container.scrollWidth : 0;
                                                    const ratioY = container.scrollHeight ? container.scrollTop / container.scrollHeight : 0;

                                                    const viewport = page.getViewport({ scale: cssScale * out });
                                                    canvas.width = Math.floor(viewport.width);
                                                    canvas.height = Math.floor(viewport.height);
                                                    canvas.style.width = Math.floor(cssW) + 'px';
                                                    canvas.style.height = Math.floor(cssH) + 'px';

                                                    const task = page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport });
                                                    renderTask = task;
                                                    await task.promise;
                                                    if (seq !== renderSeq) return;

                                                    renderedPage = num;
                                                    this.loading = false;
                                                    if (samePage) {
                                                        container.scrollLeft = ratioX * container.scrollWidth;
                                                        container.scrollTop = ratioY * container.scrollHeight;
                                                    } else {
                                                        container.scrollLeft = 0;
                                                        container.scrollTop = 0;
                                                    }
                                                } catch (error) {
                                                    if (error && error.name === 'RenderingCancelledException') return;
                                                    if (destroyed) return;
                                                    console.error('Error rendering PDF page:', error);
                                                    this.fail(LOAD_ERROR);
                                                }
                                            },

                                            nextPage() {
                                                if (this.currentPage < this.totalPages) {
                                                    this.currentPage++;
                                                    this.renderPage(this.currentPage);
                                                }
                                            },

                                            previousPage() {
                                                if (this.currentPage > 1) {
                                                    this.currentPage--;
                                                    this.renderPage(this.currentPage);
                                                }
                                            },

                                            zoomIn() {
                                                const next = ZOOM_STEPS.find((z) => z > this.zoom + 1e-6);
                                                if (next) {
                                                    this.zoom = next;
                                                    this.renderPage(this.currentPage);
                                                }
                                            },

                                            zoomOut() {
                                                const previous = [...ZOOM_STEPS].reverse().find((z) => z < this.zoom - 1e-6);
                                                if (previous) {
                                                    this.zoom = previous;
                                                    this.renderPage(this.currentPage);
                                                }
                                            }
                                        }
                                    }
                                </script>
                            @endpush
                        @elseif($activeLesson->type === 'text')
                            <div class="w-full max-w-3xl mx-auto">
                                <div class="bg-white dark:bg-gray-800 rounded-3xl p-2 lg:p-8">
                                    <article class="prose prose-lg prose-indigo dark:prose-invert max-w-none 
                                                   prose-img:rounded-2xl prose-img:shadow-lg prose-img:mx-auto prose-img:border prose-img:border-gray-100
                                                   prose-headings:font-bold prose-headings:tracking-tight prose-headings:text-gray-900 dark:prose-headings:text-white
                                                   prose-p:text-gray-600 dark:prose-p:text-gray-300 prose-p:leading-relaxed
                                                   prose-a:text-indigo-600 prose-a:no-underline hover:prose-a:underline
                                                   prose-blockquote:border-indigo-500 prose-blockquote:bg-indigo-50/50 prose-blockquote:py-2 prose-blockquote:px-6 prose-blockquote:rounded-r-lg prose-blockquote:not-italic
                                                   prose-li:text-gray-600 dark:prose-li:text-gray-300">
                                        {!! $activeLesson->content !!}
                                    </article>
                                </div>
                            </div>
                        @elseif($activeLesson->type === 'quiz')
                            <livewire:classroom.quiz-player :lesson="$activeLesson" :key="$activeLesson->id" />
                        @elseif($activeLesson->type === 'task')
                            <div class="w-full max-w-4xl mx-auto space-y-6">
                                <!-- Task Info Card -->
                                <div class="bg-white dark:bg-gray-800 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-sm p-6 lg:p-8">
                                    <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
                                        <div class="flex-1 space-y-2">
                                            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-violet-50 text-violet-700 dark:bg-violet-900/30 dark:text-violet-400">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path>
                                                </svg>
                                                Tugas Materi Harian
                                            </div>
                                            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $activeLesson->title }}</h2>
                                            <p class="text-gray-500 dark:text-gray-400 text-sm">Unduh dokumen tugas/soal di bawah ini, kerjakan, lalu unggah kembali berkas hasil pekerjaan Anda.</p>
                                        </div>

                                        @if($activeLesson->content)
                                            <div class="flex-shrink-0">
                                                <a href="{{ route('lesson.task.download', $activeLesson) }}"
                                                    class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-2xl font-bold text-sm bg-indigo-600 hover:bg-indigo-700 text-white shadow-lg shadow-indigo-500/20 transition-all">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                                                    </svg>
                                                    Unduh Soal Tugas
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                <!-- Submission Section -->
                                @if($successMessage)
                                    <div class="mb-6 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl flex items-center gap-3">
                                        <svg class="w-5 h-5 text-emerald-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                        </svg>
                                        <p class="font-medium">{{ $successMessage }}</p>
                                    </div>
                                @endif

                                @if($studentSubmission)
                                    <!-- Already Submitted View -->
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                        <!-- Left: Submission Details -->
                                        <div class="md:col-span-2 space-y-6">
                                            <div class="bg-white dark:bg-gray-800 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-sm p-6 space-y-4">
                                                <h3 class="text-lg font-bold text-gray-900 dark:text-white">Detail Tugas</h3>
                                                
                                                <div class="flex items-start gap-4 p-4 bg-gray-50 dark:bg-gray-700/50 rounded-2xl border border-gray-100 dark:border-gray-700">
                                                    <div class="w-10 h-10 rounded-xl bg-violet-100 dark:bg-violet-900/30 text-violet-600 dark:text-violet-400 flex items-center justify-center flex-shrink-0">
                                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                                        </svg>
                                                    </div>
                                                    <div class="flex-1 min-w-0">
                                                        <p class="font-semibold text-gray-900 dark:text-white truncate">{{ $studentSubmission->file_name }}</p>
                                                        <p class="text-xs text-gray-400 mt-0.5">{{ $studentSubmission->file_size_formatted }} • Dikirim pada {{ $studentSubmission->created_at->format('d M Y H:i') }}</p>
                                                    </div>
                                                    <div class="flex-shrink-0">
                                                        <button wire:click="downloadSubmission" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 hover:underline">Unduh Berkas</button>
                                                    </div>
                                                </div>

                                                @if($studentSubmission->notes)
                                                    <div class="space-y-1">
                                                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Catatan Anda</p>
                                                        <p class="text-sm text-gray-600 dark:text-gray-300 bg-gray-50 dark:bg-gray-900 p-3.5 rounded-xl border border-gray-100 dark:border-gray-800">{{ $studentSubmission->notes }}</p>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>

                                        <!-- Right: Status / Score / Feedback -->
                                        <div class="space-y-6">
                                            <!-- Status / Grading Box -->
                                            <div class="bg-white dark:bg-gray-800 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-sm p-6 text-center space-y-4">
                                                <h3 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">Status Tugas</h3>
                                                
                                                @if($studentSubmission->status === 'pending')
                                                    <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-400 dark:border-amber-800">
                                                        <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                                                        Menunggu Penilaian
                                                    </div>
                                                    <p class="text-xs text-gray-500 dark:text-gray-400">Jawaban Anda sudah masuk dan menunggu diperiksa oleh instruktur.</p>
                                                @else
                                                    <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path>
                                                        </svg>
                                                        Sudah Dinilai
                                                    </div>

                                                    <div class="py-2">
                                                        <div class="text-5xl font-black text-indigo-600 dark:text-indigo-400">{{ number_format($studentSubmission->score, 0) }}<span class="text-sm text-gray-400">/100</span></div>
                                                    </div>
                                                @endif
                                            </div>

                                            @if($studentSubmission->status === 'graded' && $studentSubmission->feedback)
                                                <div class="bg-indigo-50/50 dark:bg-indigo-900/10 border border-indigo-100 dark:border-indigo-900/50 rounded-3xl p-6 space-y-2">
                                                    <h4 class="text-xs font-bold text-indigo-800 dark:text-indigo-400 uppercase tracking-wider flex items-center gap-1.5">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
                                                        </svg>
                                                        Feedback Instruktur
                                                    </h4>
                                                    <p class="text-sm text-indigo-950 dark:text-indigo-300 leading-relaxed italic">"{!! nl2br(e($studentSubmission->feedback)) !!}"</p>
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    <!-- If Pending: Allow Re-upload/Resubmit -->
                                    @if($studentSubmission->status === 'pending')
                                        <div x-data="{ open: false }" class="bg-white dark:bg-gray-800 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
                                            <button @click="open = !open" class="w-full flex items-center justify-between px-6 py-4 text-left hover:bg-gray-50/50 dark:hover:bg-gray-700/50 transition-colors">
                                                <span class="text-sm font-semibold text-gray-600 dark:text-gray-300">Unggah Ulang / Perbarui Jawaban Tugas?</span>
                                                <svg class="w-4 h-4 text-gray-400 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                                </svg>
                                            </button>

                                            <div x-show="open" class="p-6 border-t border-gray-100 dark:border-gray-700 bg-gray-50/20 space-y-6">
                                                <form wire:submit.prevent="submitTask" class="space-y-4">
                                                    <div>
                                                        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Unggah Berkas Baru</label>
                                                        <div class="relative bg-white dark:bg-gray-800 border border-dashed border-gray-300 dark:border-gray-600 rounded-2xl p-6 text-center hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                                                            <input type="file" wire:model="taskFile" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" accept=".pdf,.doc,.docx,.xls,.xlsx,.zip,.rar">
                                                            <div class="pointer-events-none space-y-1 text-gray-500">
                                                                <svg class="mx-auto h-8 w-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                                                                </svg>
                                                                <p class="text-sm font-semibold text-gray-900 dark:text-white">Klik atau seret berkas Anda ke sini</p>
                                                                <p class="text-xs text-gray-400">PDF, Word, Excel, ZIP, RAR (Maksimal 5MB)</p>
                                                            </div>
                                                        </div>
                                                        @error('taskFile') <p class="text-red-500 text-xs mt-1.5 font-medium">{{ $message }}</p> @enderror
                                                    </div>

                                                    <div>
                                                        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Catatan Tambahan (Opsional)</label>
                                                        <textarea wire:model="taskNotes" rows="3" class="w-full px-4 py-3 bg-white dark:bg-gray-850 border border-gray-200 dark:border-gray-700 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" placeholder="Masukkan catatan pengerjaan di sini..."></textarea>
                                                        @error('taskNotes') <p class="text-red-500 text-xs mt-1.5 font-medium">{{ $message }}</p> @enderror
                                                    </div>

                                                    <div class="flex justify-end pt-2">
                                                        <button type="submit" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl text-sm shadow-md transition-all flex items-center gap-2">
                                                            <div wire:loading wire:target="taskFile" class="animate-spin w-4 h-4 border-2 border-white border-t-transparent rounded-full"></div>
                                                            Simpan Perubahan
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    @endif
                                @else
                                    <!-- Fresh Upload Form -->
                                    <div class="bg-white dark:bg-gray-800 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-sm p-6 lg:p-8 space-y-6">
                                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">Kirimkan Jawaban Tugas Anda</h3>


                                        <form wire:submit.prevent="submitTask" class="space-y-6">
                                            <div>
                                                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Unggah Berkas Tugas</label>
                                                <div class="relative bg-gray-50 dark:bg-gray-900 border border-dashed border-gray-300 dark:border-gray-700 rounded-2xl p-8 text-center hover:bg-gray-100/50 dark:hover:bg-gray-800/50 transition-colors">
                                                    <input type="file" wire:model="taskFile" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" accept=".pdf,.doc,.docx,.xls,.xlsx,.zip,.rar">
                                                    <div class="pointer-events-none space-y-1 text-gray-500">
                                                        <svg class="mx-auto h-10 w-10 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                                                        </svg>
                                                        <p class="text-sm font-bold text-gray-900 dark:text-white">Klik atau seret berkas jawaban Anda ke sini</p>
                                                        <p class="text-xs text-gray-400">PDF, Word, Excel, ZIP, RAR (Maksimal 5MB)</p>
                                                    </div>
                                                </div>
                                                
                                                <!-- Loading bar for Livewire upload -->
                                                <div wire:loading wire:target="taskFile" class="w-full mt-3">
                                                    <div class="h-1.5 w-full bg-gray-100 rounded-full overflow-hidden">
                                                        <div class="h-full bg-indigo-600 animate-pulse w-full"></div>
                                                    </div>
                                                    <p class="text-xs text-indigo-600 text-center mt-1">Mengunggah file ke sistem...</p>
                                                </div>

                                                @error('taskFile') <p class="text-red-500 text-xs mt-1.5 font-medium">{{ $message }}</p> @enderror
                                            </div>

                                            <div>
                                                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Catatan Tambahan (Opsional)</label>
                                                <textarea wire:model="taskNotes" rows="3" class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-850 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none" placeholder="Masukkan catatan pengerjaan di sini..."></textarea>
                                                @error('taskNotes') <p class="text-red-500 text-xs mt-1.5 font-medium">{{ $message }}</p> @enderror
                                            </div>

                                            <div class="flex justify-end">
                                                <button type="submit" class="w-full sm:w-auto px-8 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-2xl shadow-lg shadow-indigo-500/20 hover:shadow-indigo-500/30 transition-all flex items-center justify-center gap-2">
                                                    <div wire:loading wire:target="taskFile" class="animate-spin w-4 h-4 border-2 border-white border-t-transparent rounded-full"></div>
                                                    Kirim Tugas
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        @elseif($activeLesson->type === 'quiz')
                            <livewire:classroom.quiz-player :lesson="$activeLesson" :key="$activeLesson->id" />
                        @endif

                        <!-- Lesson Footer -->
                        <div class="pb-20 w-full max-w-6xl mx-auto pt-6 border-t border-gray-200 dark:border-gray-700 mt-6">
                            <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-6">
                                <div class="flex-1">
                                    <h1 class="text-base font-bold text-gray-900 dark:text-white">
                                        {{ $activeLesson->title }}
                                    </h1>
                                    <p class="text-gray-500 mt-1">Module: {{ $activeLesson->module->title }}</p>
                                </div>

                                <div class="flex-shrink-0">
                                    @if($isEnrolled)
                                        @if($activeLesson->type === 'quiz')
                                            @if($quizPassed || isset($progress[$activeLesson->id]))
                                                <div
                                                    class="flex items-center gap-2 px-6 py-3 rounded-xl font-bold bg-emerald-100 text-emerald-700">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M5 13l4 4L19 7"></path>
                                                    </svg>
                                                    Quiz Selesai
                                                </div>
                                            @else
                                                <div
                                                    class="flex items-center gap-2 px-6 py-3 rounded-xl font-bold bg-amber-100 text-amber-700">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                                                        </path>
                                                    </svg>
                                                    Selesaikan Quiz
                                                </div>
                                            @endif
                                        @elseif($activeLesson->type === 'task')
                                            @if(isset($progress[$activeLesson->id]))
                                                <div
                                                    class="flex items-center gap-2 px-6 py-3 rounded-xl font-bold bg-emerald-100 text-emerald-700">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M5 13l4 4L19 7"></path>
                                                    </svg>
                                                    Tugas Terkirim & Selesai
                                                </div>
                                            @else
                                                <div
                                                    class="flex items-center gap-2 px-6 py-3 rounded-xl font-bold bg-amber-100 text-amber-700">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                                                        </path>
                                                    </svg>
                                                    Kirimkan Tugas untuk Menyelesaikan
                                                </div>
                                            @endif
                                        @else
                                            {{-- For non-quiz, non-task lessons --}}
                                            <div x-data="{ canComplete: false, player: null, videoId: '{{ $videoId ?? '' }}' }"
                                                 x-init="
                                                     if (videoId) {
                                                         if (!window.YT) {
                                                             var tag = document.createElement('script');
                                                             tag.src = 'https://www.youtube.com/iframe_api';
                                                             var firstScriptTag = document.getElementsByTagName('script')[0];
                                                             firstScriptTag.parentNode.insertBefore(tag, firstScriptTag);

                                                             window.onYouTubeIframeAPIReady = () => {
                                                                 player = new YT.Player('youtube-player', {
                                                                     events: {
                                                                         'onStateChange': (event) => {
                                                                             if (event.data === YT.PlayerState.ENDED) {
                                                                                 canComplete = true;
                                                                             }
                                                                         }
                                                                     }
                                                                 });
                                                             }
                                                         } else {
                                                             player = new YT.Player('youtube-player', {
                                                                 events: {
                                                                     'onStateChange': (event) => {
                                                                         if (event.data === YT.PlayerState.ENDED) {
                                                                             canComplete = true;
                                                                         }
                                                                     }
                                                                 }
                                                             });
                                                         }
                                                     } else {
                                                         canComplete = true; 
                                                     }
                                                 ">
                                                <button wire:click="toggleComplete"
                                                    :disabled="!canComplete && '{{ !isset($progress[$activeLesson->id]) }}'"
                                                    :class="{ 'opacity-50 cursor-not-allowed': !canComplete && '{{ !isset($progress[$activeLesson->id]) }}' }"
                                                    class="w-full md:w-auto flex items-center justify-center gap-2 px-6 py-3 rounded-xl font-bold transition-all shadow-lg
                                                        {{ isset($progress[$activeLesson->id])
                                                            ? 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200'
                                                            : 'bg-indigo-600 text-white hover:bg-indigo-700 shadow-indigo-500/30' }}">
                                                    @if(isset($progress[$activeLesson->id]))
                                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                                d="M5 13l4 4L19 7"></path>
                                                        </svg>
                                                        Completed
                                                    @else
                                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                        </svg>
                                                        <span x-text="canComplete ? 'Mark Complete' : 'Watch to Complete'"></span>
                                                    @endif
                                                </button>
                                            </div>
                                        @endif
                                    @else
                                        <a href="{{ route('checkout.show', $course->slug) }}"
                                            class="flex-shrink-0 flex items-center gap-2 px-6 py-3 rounded-xl font-bold transition-all shadow-lg bg-orange-500 text-white hover:bg-orange-600 shadow-orange-500/30 animate-pulse">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z">
                                                </path>
                                            </svg>
                                            Beli Full Course
                                        </a>
                                    @endif
                                </div>
                            </div>

                            {{-- Navigation Buttons --}}
                            <div
                                class="flex items-center justify-between gap-4 mt-8 pt-6 border-t border-gray-100 dark:border-gray-800">
                                {{-- Back Button --}}
                                @if($previousLesson)
                                    <a href="{{ route('classroom.show', [$course->slug, $previousLesson->slug]) }}"
                                        class="flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-600 dark:hover:bg-gray-700 transition-colors">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M15 19l-7-7 7-7"></path>
                                        </svg>
                                        Previous Lesson
                                    </a>
                                @else
                                    <div></div> {{-- Spacer --}}
                                @endif

                                {{-- Next Button --}}
                                @if($nextLesson)
                                    @if(isset($progress[$activeLesson->id]) || $isPreviewMode)
                                        {{-- Only show active link if current lesson is completed or admin preview --}}
                                        <a href="{{ route('classroom.show', [$course->slug, $nextLesson->slug]) }}"
                                            class="flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition-colors shadow-lg shadow-indigo-500/30">
                                            Next Lesson
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M9 5l7 7-7 7"></path>
                                            </svg>
                                        </a>
                                    @else
                                        <button disabled
                                            class="flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-gray-400 bg-gray-100 border border-gray-200 rounded-lg cursor-not-allowed dark:bg-gray-800 dark:text-gray-500 dark:border-gray-700">
                                            Next Lesson
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M9 5l7 7-7 7"></path>
                                            </svg>
                                        </button>
                                    @endif
                                @else
                                    {{-- No next lesson — show Post-Test button if all lessons complete --}}
                                    @php
                                        $navPostTest = $course->postTest;
                                        $navTotalLessons = $course->lessons->count();
                                        $navCompletedLessons = count($progress);
                                        $navAllComplete = $navTotalLessons > 0 && $navCompletedLessons >= $navTotalLessons;
                                    @endphp
                                    @if($navPostTest && $navPostTest->is_active && $navAllComplete && $isEnrolled)
                                        <a href="{{ route('classroom.show', [$course->slug, 'post-test']) }}"
                                            class="flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-white bg-gradient-to-r from-amber-500 to-orange-500 rounded-lg hover:from-amber-600 hover:to-orange-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-amber-500 transition-all shadow-lg shadow-amber-500/30">
                                            Lanjut ke Post-Test
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M9 5l7 7-7 7"></path>
                                            </svg>
                                        </a>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <div class="flex-1 flex items-center justify-center text-gray-500">
                    <div class="text-center">
                        <svg class="w-16 h-16 mx-auto mb-4 text-gray-300" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                            </path>
                        </svg>
                        <h3 class="text-lg font-medium">Select a lesson to start learning</h3>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Completion Celebration Modal --}}
@if($showCompletionModal && $certificateData)
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4" x-data="{ show: true }" x-show="show" x-cloak>
        {{-- Backdrop --}}
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="$wire.closeCompletionModal()"></div>

        {{-- Modal Content --}}
        <div
            class="relative bg-white dark:bg-gray-800 rounded-3xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-hidden animate-bounce-in">
            {{-- Confetti Animation --}}
            <div class="absolute inset-0 pointer-events-none overflow-hidden">
                @for($i = 0; $i < 50; $i++)
                    <div class="confetti"
                        style="
                                                                                                                                                                left: {{ rand(0, 100) }}%;
                                                                                                                                                                animation-delay: {{ rand(0, 30) / 10 }}s;
                                                                                                                                                                background: {{ ['#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899', '#ef4444'][rand(0, 5)] }};
                                                                                                                                                            ">
                    </div>
                @endfor
            </div>

            {{-- Header with Celebration --}}
            <div
                class="relative bg-gradient-to-r from-indigo-600 via-purple-600 to-pink-500 px-8 py-12 text-center text-white">
                <div class="absolute inset-0 bg-white/10"></div>
                <div class="relative">
                    {{-- Trophy Icon --}}
                    <div
                        class="w-20 h-20 mx-auto mb-4 bg-yellow-400 rounded-full flex items-center justify-center shadow-lg animate-bounce">
                        <svg class="w-12 h-12 text-yellow-800" fill="currentColor" viewBox="0 0 24 24">
                            <path
                                d="M5 4h14v2h-1v6a7 7 0 01-6 6.92V21h3v2H9v-2h3v-2.08A7 7 0 016 12V6H5V4zm7 10a5 5 0 005-5V6H7v3a5 5 0 005 5z" />
                        </svg>
                    </div>
                    <h2 class="text-3xl font-bold mb-2">🎉 Selamat!</h2>
                    <p class="text-lg opacity-90">Anda telah menyelesaikan kursus</p>
                    <p class="text-xl font-semibold mt-2">"{{ $course->title }}"</p>
                </div>
            </div>

            {{-- Certificate Info --}}
            <div class="px-8 py-6 border-b border-gray-100 dark:border-gray-700">
                <div
                    class="bg-gradient-to-r from-emerald-50 to-teal-50 dark:from-emerald-900/20 dark:to-teal-900/20 rounded-2xl p-6 text-center">
                    <p class="text-sm text-gray-600 dark:text-gray-400 mb-2">Sertifikat Anda telah diterbitkan dengan
                        nomor:</p>
                    <p class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 font-mono">
                        {{ $certificateData['certificate_code'] ?? 'N/A' }}
                    </p>

                    @if(isset($certificateData['validation_url']))
                        <a href="{{ $certificateData['validation_url'] }}" target="_blank"
                            class="inline-flex items-center gap-2 mt-4 px-6 py-3 bg-gradient-to-r from-indigo-600 to-purple-600 text-white font-semibold rounded-xl shadow-lg hover:shadow-xl transition-all hover:scale-105">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Lihat Sertifikat
                        </a>
                    @endif
                </div>
            </div>

            {{-- Recommended Courses --}}
            @if($recommendedCourses && count($recommendedCourses) > 0)
                <div class="px-8 py-6">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Lanjutkan Belajar 🚀</h3>
                    <div class="grid gap-4">
                        @foreach($recommendedCourses as $recCourse)
                            <a href="{{ route('courses.show', $recCourse->slug) }}"
                                class="flex items-center gap-4 p-4 bg-gray-50 dark:bg-gray-700/50 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors group">
                                @if($recCourse->thumbnail)
                                    <img src="{{ Storage::url($recCourse->thumbnail) }}" alt="{{ $recCourse->title }}"
                                        class="w-16 h-16 object-cover rounded-lg flex-shrink-0">
                                @else
                                    <div
                                        class="w-16 h-16 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-lg flex items-center justify-center flex-shrink-0">
                                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                        </svg>
                                    </div>
                                @endif
                                <div class="flex-1 min-w-0">
                                    <p
                                        class="font-medium text-gray-900 dark:text-white group-hover:text-indigo-600 dark:group-hover:text-indigo-400 truncate">
                                        {{ $recCourse->title }}
                                    </p>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">
                                        {{ $recCourse->category?->name ?? 'Uncategorized' }}
                                    </p>
                                </div>
                                <svg class="w-5 h-5 text-gray-400 group-hover:text-indigo-600 transition-colors" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Footer --}}
            <div
                class="px-8 py-4 bg-gray-50 dark:bg-gray-800/50 border-t border-gray-100 dark:border-gray-700 flex justify-end">
                <button wire:click="closeCompletionModal"
                    class="px-6 py-2 text-gray-600 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200 font-medium transition-colors">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <style>
        @keyframes bounce-in {
            0% {
                transform: scale(0.5);
                opacity: 0;
            }

            50% {
                transform: scale(1.05);
            }

            100% {
                transform: scale(1);
                opacity: 1;
            }
        }

        .animate-bounce-in {
            animation: bounce-in 0.5s ease-out;
        }

        @keyframes confetti-fall {
            0% {
                transform: translateY(-100vh) rotate(0deg);
                opacity: 1;
            }

            100% {
                transform: translateY(100vh) rotate(720deg);
                opacity: 0;
            }
        }

        .confetti {
            position: absolute;
            width: 10px;
            height: 10px;
            animation: confetti-fall 4s linear infinite;
        }
    </style>
@endif
</div>