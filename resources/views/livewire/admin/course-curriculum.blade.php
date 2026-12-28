<div class="space-y-6 py-6">
    <!-- Success Alert -->
    @if(session()->has('success'))
        <div
            class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl flex items-center gap-3 animate-fade-in-down">
            <div class="w-8 h-8 bg-emerald-100 rounded-full flex items-center justify-center flex-shrink-0">
                <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
            </div>
            <p class="font-medium">{{ session('success') }}</p>
        </div>
    @endif

    @if(session()->has('error'))
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm font-medium">
            {{ session('error') }}
        </div>
    @endif

    <!-- Header -->
    <div class="flex flex-col max-lg:gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <a href="{{ route('admin.courses.index') }}"
                class="inline-flex items-center text-primary mb-4 hover:underline">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
                Kembali ke Kursus
            </a><br>

            <h1 class="text-base font-bold text-gray-900">Kurikulum Kursus</h1>
            <p class="text-gray-500 text-sm mt-1">Atur kursus Anda ke dalam modul dan pelajaran</p>
        </div>
        <div class="flex max-lg:flex-wrap items-center gap-2">
            <!-- Pre-Test Button -->
            <a href="{{ route('admin.courses.pre-test', $course) }}"
                class="inline-flex items-center px-4 py-2.5 bg-blue-500 text-white font-semibold rounded-lg shadow-lg shadow-blue-500/25 hover:shadow-blue-500/40 transition-all text-sm">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                    </path>
                </svg>
                Pre-Test
            </a>
            <!-- Post-Test Button -->
            <a href="{{ route('admin.courses.post-test', $course) }}"
                class="inline-flex items-center px-4 py-2.5 bg-amber-500 text-white font-semibold rounded-lg shadow-lg shadow-amber-500/25 hover:shadow-amber-500/40 transition-all text-sm">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4">
                    </path>
                </svg>
                Post-Test
            </a>
            <!-- Grades Button -->
            <a href="{{ route('admin.courses.grades', $course) }}"
                class="inline-flex items-center px-4 py-2.5 bg-emerald-500 text-white font-semibold rounded-lg shadow-lg shadow-emerald-500/25 hover:shadow-emerald-500/40 transition-all text-sm">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                    </path>
                </svg>
                Nilai
            </a>
            <!-- Tugas Harian Button -->
            <a href="{{ route('admin.courses.edit', ['course' => $course, 'tab' => 'lesson-submissions']) }}"
                class="inline-flex items-center px-4 py-2.5 bg-violet-600 hover:bg-violet-700 text-white font-semibold rounded-lg shadow-lg shadow-violet-500/25 hover:shadow-violet-500/40 transition-all text-sm">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path>
                </svg>
                Tugas Harian
            </a>
            <!-- Tugas Akhir Button -->
            <a href="{{ route('admin.courses.edit', ['course' => $course, 'tab' => 'submissions']) }}"
                class="inline-flex items-center px-4 py-2.5 bg-indigo-500 hover:bg-indigo-600 text-white font-semibold rounded-lg shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 transition-all text-sm">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                </svg>
                Tugas Akhir
            </a>
            <!-- Add Module Button -->
            <button wire:click="openModuleModal()"
                class="inline-flex items-center px-4 py-2.5 bg-secondary hover:bg-indigo-700 text-white font-semibold rounded-lg shadow-lg shadow-indigo-500/25 transition-all text-sm">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                </svg>
                Tambah Modul
            </button>
        </div>
    </div>

    {{-- L-15: video yang tayang di halaman program dan dari mana sumbernya. Dihitung di render() (pratinjauProgram), jadi ikut segar
         setelah simpan/hapus/urut ulang pelajaran tanpa muat ulang halaman. role=status: perubahan dibacakan pembaca layar. --}}
    <div data-sumber-pratinjau role="status"
        @class(['rounded-2xl border px-5 py-4 text-sm break-words', 'bg-emerald-50 border-emerald-200 text-emerald-900' => $pratinjau['sumber'], 'bg-gray-50 border-gray-200 text-gray-700' => ! $pratinjau['sumber']])>
        @if ($pratinjau['sumber'])
            <p data-sumber="{{ $pratinjau['sumber']['sumber'] }}">Video pratinjau di halaman program: <strong>{{ $pratinjau['sumber']['judul'] }}</strong>
                (dari @if ($pratinjau['sumber']['sumber'] === 'perkenalan')<strong>Video perkenalan</strong>@else pelajaran <strong>{{ $pratinjau['sumber']['judul'] }}</strong>@endif)</p>
        @else
            <p data-sumber="kosong">Belum ada video pratinjau di halaman program. Tandai satu pelajaran <strong>video YouTube</strong> sebagai Pratinjau, atau isi Video perkenalan.</p>
        @endif
        @if ($pratinjau['introTidakSah'])
            <p class="mt-1 text-xs text-amber-700" data-intro-tidak-sah>Video perkenalan terisi tetapi bukan tautan YouTube yang sah, jadi diabaikan.</p>
        @endif
        <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs font-semibold">
            @if ($course->status === 'published')
                <a href="{{ route('courses.show', $course->slug) }}" target="_blank" rel="noopener" class="text-indigo-700 underline" data-lihat-halaman-program>Lihat halaman program</a>
            @else
                <span class="font-normal text-gray-500" data-kursus-draf>Kursus masih draf: halaman program belum bisa dibuka publik.</span>
            @endif
            {{-- Isi program khusus admin (kursus.ubah-halaman-program): instruktur pemilik melihat kotak ini tanpa tautan itu. --}}
            @can('kursus.ubah-halaman-program', $course)
                <a href="{{ route('admin.courses.edit', $course) }}#pc-video" class="text-indigo-700 underline" data-ubah-video-perkenalan>Ubah Video perkenalan</a>
            @else
                <span class="font-normal text-gray-500" data-video-perkenalan-hanya-admin>Video perkenalan hanya dapat diubah oleh admin.</span>
            @endcan
        </p>
    </div>

    <!-- Modules List -->
    @forelse($course->modules as $module)
        @php
            // Hitungan soal Post-Test per modul datang dari SATU kueri agregat (moduleQuestionCounts), bukan per modul.
            $qc = $moduleQuestionCounts[$module->id] ?? ['aktif' => 0, 'arsip' => 0];
            $postTestUrl = route('admin.courses.post-test', $course);
            $blockedMessage = $qc['aktif'] > 0 ? \App\Livewire\Admin\CourseCurriculum::moduleBlockedMessage($module->title, $qc['aktif']) : null;
            $deleteModuleConfirm = 'Hapus modul "'.$module->title.'" beserta '.$module->lessons->count().' pelajarannya? Tindakan ini tidak dapat dibatalkan.'
                .($qc['arsip'] > 0 ? "\n\n{$qc['arsip']} soal arsip dari UK ini tetap tersimpan untuk riwayat nilai." : '');
        @endphp
        <div wire:key="module-{{ $module->id }}"
            class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <!-- Module Header -->
            <div class="bg-gradient-to-r from-slate-50 to-gray-50 px-5 py-4 border-b border-gray-100">
                <div class="flex items-center justify-between max-lg:flex-wrap max-lg:gap-2">
                    <div class="flex items-center gap-4 max-lg:min-w-0">
                        <div
                            class="w-12 h-12 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-xl flex items-center justify-center shadow-lg shadow-indigo-500/20 max-lg:flex-shrink-0">
                            <span class="text-white font-bold">{{ $loop->iteration }}</span>
                        </div>
                        <div class="max-lg:min-w-0">
                            <h3 class="font-bold text-gray-900 text-lg max-lg:break-words">{{ $module->title }}</h3>
                            @if($qc['aktif'] > 0)
                                <a href="{{ $postTestUrl }}" data-modul-dipakai
                                    class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium bg-amber-100 text-amber-700 hover:underline"
                                    title="Buka Post-Test kursus ini">Dipakai {{ $qc['aktif'] }} soal Post-Test</a>
                            @endif
                            <p class="text-sm text-gray-500 mt-0.5 flex items-center">
                                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                                    </path>
                                </svg>
                                {{ $module->lessons->count() }} lessons
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1">
                        <button wire:click="openModuleModal({{ $module->id }})"
                            class="w-10 h-10 flex items-center justify-center rounded-xl text-gray-500 hover:text-indigo-600 hover:bg-indigo-50 transition-all max-lg:w-11 max-lg:h-11"
                            title="Edit Modul">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z">
                                </path>
                            </svg>
                        </button>
                        <button
                            @if($qc['aktif'] > 0)
                                {{-- Dipakai soal AKTIF: tidak ada permintaan ke server. Alasan dan tautan ke Post-Test ditampilkan sebagai
                                     notifikasi fixed (confirm() bawaan browser tidak bisa memuat tautan). Server tetap menolak bila dipaksa. --}}
                                type="button" data-hapus-modul-diblokir
                                @click="$dispatch('toast', @js(['type' => 'error', 'message' => $blockedMessage, 'url' => $postTestUrl, 'urlLabel' => 'Buka Post-Test']))"
                            @else
                                wire:click="deleteModule({{ $module->id }})" wire:confirm="{{ $deleteModuleConfirm }}"
                            @endif
                            class="w-10 h-10 flex items-center justify-center rounded-xl text-gray-500 hover:text-red-600 hover:bg-red-50 transition-all max-lg:w-11 max-lg:h-11"
                            title="Hapus Modul">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                </path>
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Lessons List (Sortable) -->
            <div class="p-4 space-y-3" x-data x-init="
                                                                                                            new Sortable($el, {
                                                                                                                handle: '.drag-handle',
                                                                                                                animation: 150,
                                                                                                                delay: 150,
                                                                                                                delayOnTouchOnly: true,
                                                                                                                touchStartThreshold: 5,
                                                                                                                ghostClass: 'sortable-ghost',
                                                                                                                chosenClass: 'sortable-chosen',
                                                                                                                onEnd: function(evt) {
                                                                                                                    let items = [...evt.from.querySelectorAll('[data-lesson-id]')].map(el => el.dataset.lessonId);
                                                                                                                    $wire.updateLessonOrder(items);
                                                                                                                }
                                                                                                            });
                                                                                                         ">
                @foreach($module->lessons as $lesson)
                    <div wire:key="lesson-{{ $lesson->id }}" data-lesson-id="{{ $lesson->id }}"
                        class="flex items-center justify-between max-lg:flex-wrap p-4 max-lg:p-3 bg-gray-50 hover:bg-gray-100/80 border border-gray-100 rounded-xl transition-all group">

                        <!-- Drag Handle -->
                        <div class="drag-handle flex items-center justify-center w-8 h-8 text-gray-300 hover:text-gray-500 flex-shrink-0 mr-2 max-lg:w-11 max-lg:h-11 max-lg:mr-0 max-lg:text-gray-500"
                            title="Seret untuk mengubah urutan">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                <path
                                    d="M7 2a2 2 0 1 0 .001 4.001A2 2 0 0 0 7 2zm0 6a2 2 0 1 0 .001 4.001A2 2 0 0 0 7 8zm0 6a2 2 0 1 0 .001 4.001A2 2 0 0 0 7 14zm6-8a2 2 0 1 0-.001-4.001A2 2 0 0 0 13 6zm0 2a2 2 0 1 0 .001 4.001A2 2 0 0 0 13 8zm0 6a2 2 0 1 0 .001 4.001A2 2 0 0 0 13 14z">
                                </path>
                            </svg>
                        </div>

                        <div class="flex items-center gap-4 max-lg:gap-3 flex-1 max-lg:min-w-0">
                            <!-- Lesson Type Icon -->
                            @if($lesson->type === 'video')
                                <div
                                    class="w-12 h-12 bg-gradient-to-br from-red-500 to-rose-600 rounded-xl flex items-center justify-center shadow-lg shadow-red-500/20 flex-shrink-0 max-lg:w-10 max-lg:h-10">
                                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z">
                                        </path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                            @elseif($lesson->type === 'document')
                                <div
                                    class="w-12 h-12 bg-gradient-to-br from-indigo-500 to-blue-600 rounded-xl flex items-center justify-center shadow-lg shadow-blue-500/20 flex-shrink-0 max-lg:w-10 max-lg:h-10">
                                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z">
                                        </path>
                                    </svg>
                                </div>
                            @elseif($lesson->type === 'task')
                                <div
                                    class="w-12 h-12 bg-gradient-to-br rounded-xl flex items-center justify-center shadow-lg flex-shrink-0 from-emerald-500 to-emerald-600 shadow-emerald-500/20 max-lg:w-10 max-lg:h-10 max-lg:flex-shrink-0">
                                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                                        </path>
                                    </svg>
                                </div>
                            @elseif($lesson->type === 'text')
                                <div
                                    class="w-12 h-12 bg-gradient-to-br from-slate-500 to-gray-600 rounded-xl flex items-center justify-center shadow-lg shadow-gray-500/20 flex-shrink-0 max-lg:w-10 max-lg:h-10">
                                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 6h16M4 12h16m-7 6h7"></path>
                                    </svg>
                                </div>
                            @else
                                <div
                                    class="w-12 h-12 bg-gradient-to-br from-amber-500 to-orange-600 rounded-xl flex items-center justify-center shadow-lg shadow-amber-500/20 flex-shrink-0 max-lg:w-10 max-lg:h-10">
                                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                        </path>
                                    </svg>
                                </div>
                            @endif

                            <div class="max-lg:min-w-0">
                                <h4 class="font-semibold text-gray-900 max-lg:break-words">{{ $lesson->title }}</h4>
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mt-1">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-medium 
                                                                                                                                                                                                                        {{ $lesson->type === 'video' ? 'bg-red-100 text-red-700' : ($lesson->type === 'document' ? 'bg-blue-100 text-blue-700' : ($lesson->type === 'task' ? 'bg-violet-100 text-violet-700' : ($lesson->type === 'text' ? 'bg-gray-100 text-gray-700' : 'bg-amber-100 text-amber-700'))) }}">
                                        {{ $lesson->type === 'task' ? 'Tugas' : ucfirst($lesson->type) }}
                                    </span>
                                    @if($lesson->type === 'quiz' && $lesson->quiz_questions_per_attempt !== null)
                                        <span class="text-xs text-gray-500">
                                            {{ $lesson->quizQuestionCount($lesson->questions_count) }} dari {{ $lesson->questions_count }} soal
                                        </span>
                                    @endif
                                    @if($lesson->duration)
                                        <span class="text-xs text-gray-500 flex items-center">
                                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                            {{ floor($lesson->duration / 60) }}:{{ str_pad($lesson->duration % 60, 2, '0', STR_PAD_LEFT) }}
                                        </span>
                                    @endif
                                    @if($lesson->is_preview)
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-bold bg-emerald-100 text-emerald-700">
                                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                                </path>
                                            </svg>
                                            Preview
                                        </span>
                                    @endif
                                    @if ($pratinjau['tayangLessonId'] !== null && $pratinjau['tayangLessonId'] === (int) $lesson->id)
                                        <span data-tayang-di-program
                                            class="inline-flex items-center whitespace-nowrap max-lg:whitespace-normal px-2 py-0.5 rounded-md text-xs font-bold bg-indigo-100 text-indigo-700">
                                            Tayang di halaman program
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <!-- Lesson Actions -->
                        <div class="flex items-center gap-1 max-lg:w-full max-lg:justify-end max-lg:gap-2 max-lg:pt-2 max-lg:border-t max-lg:border-gray-100">
                            <!-- Arrow Up/Down Buttons (always visible) -->
                            <!-- <button wire:click="moveLessonUp({{ $lesson->id }})" 
                                                                                                                                                                                                                class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-indigo-600 hover:bg-indigo-100 transition-all" 
                                                                                                                                                                                                                title="Move Up">
                                                                                                                                                                                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"></path></svg>
                                                                                                                                                                                                            </button>
                                                                                                                                                                                                            <button wire:click="moveLessonDown({{ $lesson->id }})" 
                                                                                                                                                                                                                class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-indigo-600 hover:bg-indigo-100 transition-all" 
                                                                                                                                                                                                                title="Move Down">
                                                                                                                                                                                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                                                                                                                                                                                            </button>

                                                                                                                                                                                                            <div class="w-px h-6 bg-gray-200 mx-1"></div> -->

                            <!-- Edit & Delete (show on hover) -->
                            <a href="{{ route('classroom.show', ['course' => $course->slug, 'lesson' => $lesson->slug]) }}"
                                target="_blank"
                                class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-emerald-600 hover:bg-emerald-100 transition-all group-focus-within:opacity-100 opacity-0 group-hover:opacity-100 [@media(hover:none)]:opacity-100 max-lg:w-11 max-lg:h-11 max-lg:bg-white max-lg:border max-lg:border-gray-200 max-lg:text-gray-600"
                                title="Preview Lesson">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                    </path>
                                </svg>
                            </a>
                            <button wire:click="openLessonModal({{ $module->id }}, {{ $lesson->id }})"
                                class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-indigo-600 hover:bg-indigo-100 transition-all group-focus-within:opacity-100 opacity-0 group-hover:opacity-100 [@media(hover:none)]:opacity-100 max-lg:w-11 max-lg:h-11 max-lg:bg-white max-lg:border max-lg:border-gray-200 max-lg:text-gray-600"
                                title="Edit Lesson">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z">
                                    </path>
                                </svg>
                            </button>
                            <button wire:click="deleteLesson({{ $lesson->id }})"
                                wire:confirm="{{ 'Hapus pelajaran ini? "'.$lesson->title.'" akan dihapus.' }}"
                                class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-100 transition-all group-focus-within:opacity-100 opacity-0 group-hover:opacity-100 [@media(hover:none)]:opacity-100 max-lg:w-11 max-lg:h-11 max-lg:bg-white max-lg:border max-lg:border-gray-200 max-lg:text-gray-600"
                                title="Delete Lesson">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                    </path>
                                </svg>
                            </button>
                        </div>
                    </div>
                @endforeach

                <!-- Add Lesson Button -->
                <button wire:click="openLessonModal({{ $module->id }})"
                    class="w-full flex items-center justify-center gap-2 p-4 border-2 border-dashed border-gray-200 rounded-xl text-gray-400 hover:border-indigo-300 hover:text-indigo-600 hover:bg-indigo-50/50 transition-all group">
                    <svg class="w-6 h-6 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor"
                        viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v3m0 0v3m0-3h3m-3 0H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <span class="font-medium">Tambah Lesson ke "{{ $module->title }}"</span>
                </button>
            </div>
        </div>
    @empty
        <!-- Empty State -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 px-6 py-16 text-center">
            <div class="flex flex-col items-center">
                <div
                    class="w-20 h-20 bg-gradient-to-br from-indigo-100 to-purple-100 rounded-2xl flex items-center justify-center mb-6">
                    <svg class="w-10 h-10 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10">
                        </path>
                    </svg>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-2">Tidak ada content</h3>
                <p class="text-gray-500 mb-6 max-w-sm">Mulai bangun kurikulum Anda dengan menambahkan modul. Setiap modul
                    dapat berisi beberapa pelajaran.</p>
                <button wire:click="openModuleModal()"
                    class="inline-flex items-center px-5 py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 hover:shadow-indigo-500/40 transition-all">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                    </svg>
                    Tambah Module Pertama
                </button>
            </div>
        </div>
    @endforelse

    <!-- Module Modal -->
    @if($isModuleModalOpen)
        {{-- max-lg:!mt-0: margin-top space-y-6 dari induk menggeser pembungkus fixed 24 px; di HP panel harus menempel di tepi layar (L-16d). --}}
        <div class="max-lg:!mt-0"
            style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; display: flex; align-items: center; justify-content: center;">
            <div wire:click="closeModuleModal()"
                style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 9998;">
            </div>
            <div class="relative z-[9999] w-full max-w-[480px] m-5 modal-hp">
                <div class="bg-white rounded-2xl shadow-2xl max-lg:rounded-none">
                    <div class="px-6 py-5 border-b border-gray-100">
                        <h3 class="text-xl font-bold text-gray-900">
                            {{ $moduleId ? 'Edit Modul' : 'Tambah Modul Baru' }}
                        </h3>
                    </div>
                    <form wire:submit.prevent="saveModule()">
                        <div class="p-6">
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Judul Modul <span class="text-red-500">*</span>
                            </label>
                            <input type="text" wire:model="moduleTitle"
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                placeholder="e.g. Getting Started">
                            @error('moduleTitle') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror

                            <label class="block text-sm font-semibold text-gray-700 mb-2 mt-4">
                                Judul modul (English)
                            </label>
                            <input type="text" wire:model="moduleTitleEn" maxlength="255" data-module-title-en
                                class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                placeholder="e.g. Getting Started">
                            @error('moduleTitleEn') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            <p class="text-xs text-gray-500 mt-1.5">Opsional. Dicetak di halaman 2 sertifikat di bawah judul modul; kosong = tidak dicetak.</p>
                        </div>
                        <div
                            class="px-6 py-4 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex items-center justify-end gap-3 modal-hp-foot max-lg:rounded-none">
                            <button type="button" wire:click="closeModuleModal()"
                                class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">
                                Cancel
                            </button>
                            <button type="submit"
                                class="px-6 py-2.5 bg-secondary hover:bg-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 transition-all disabled:opacity-50 disabled:cursor-not-allowed flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4">
                                    </path>
                                </svg>
                                Simpan Modul
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <!-- Lesson Modal -->
    @if($isLessonModalOpen)
        <div class="max-lg:!mt-0"
            style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999; display: flex; align-items: center; justify-content: center; overflow-y: auto;">
            <div wire:click="closeLessonModal()"
                style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 9998;">
            </div>
            <div class="relative z-[9999] w-full max-w-[720px] m-5 max-h-[90vh] overflow-y-auto modal-hp">
                <div class="relative w-full bg-white rounded-2xl shadow-2xl max-lg:rounded-none">
                    <div class="px-6 py-5 border-b border-gray-100">
                        <h3 class="text-xl font-bold text-gray-900">
                            {{ $lessonId ? 'Edit Lesson' : 'Add New Lesson' }}
                        </h3>
                        <p class="text-sm text-gray-500 mt-1">Pilih jenis pelajaran dan isi detailnya</p>
                    </div>
                    <form wire:submit.prevent="saveLesson()">
                        <div class="p-6 space-y-6">
                            <!-- Lesson Title -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Judul Pelajaran <span class="text-red-500">*</span>
                                </label>
                                <input type="text" wire:model="lessonTitle"
                                    class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:bg-white focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                    placeholder="e.g. Introduction to Variables">
                                @error('lessonTitle') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                            </div>

                            <!-- Visual Type Selector -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-3">Jenis Konten Pelajaran</label>
                                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                                    <!-- Video -->
                                    <label class="cursor-pointer relative">
                                        <input type="radio" wire:model.live="lessonType" value="video" class="peer sr-only">
                                        <div
                                            class="p-4 rounded-xl border-2 border-gray-100 hover:border-indigo-200 bg-white peer-checked:border-indigo-500 peer-checked:bg-indigo-50/50 transition-all text-center">
                                            <div
                                                class="w-10 h-10 mx-auto bg-red-100 text-red-600 rounded-full flex items-center justify-center mb-2 peer-checked:bg-red-500 peer-checked:text-white transition-colors">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z">
                                                    </path>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                </svg>
                                            </div>
                                            <span class="font-bold text-gray-800 text-sm block">Video</span>
                                        </div>
                                    </label>
                                    <!-- Document -->
                                    <label class="cursor-pointer relative">
                                        <input type="radio" wire:model.live="lessonType" value="document"
                                            class="peer sr-only">
                                        <div
                                            class="p-4 rounded-xl border-2 border-gray-100 hover:border-indigo-200 bg-white peer-checked:border-indigo-500 peer-checked:bg-indigo-50/50 transition-all text-center">
                                            <div
                                                class="w-10 h-10 mx-auto bg-blue-100 text-blue-600 rounded-full flex items-center justify-center mb-2 peer-checked:bg-blue-500 peer-checked:text-white transition-colors">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z">
                                                    </path>
                                                </svg>
                                            </div>
                                            <span class="font-bold text-gray-800 text-sm block">Document</span>
                                        </div>
                                    </label>
                                    <!-- Task -->
                                    <label class="cursor-pointer relative">
                                        <input type="radio" wire:model.live="lessonType" value="task"
                                            class="peer sr-only">
                                        <div
                                            class="p-4 rounded-xl border-2 border-gray-100 hover:border-indigo-200 bg-white peer-checked:border-indigo-500 peer-checked:bg-indigo-50/50 transition-all text-center">
                                            <div
                                                class="w-10 h-10 mx-auto bg-violet-100 text-violet-600 rounded-full flex items-center justify-center mb-2 peer-checked:bg-violet-500 peer-checked:text-white transition-colors">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                                                    </path>
                                                </svg>
                                            </div>
                                            <span class="font-bold text-gray-800 text-sm block">Tugas</span>
                                        </div>
                                    </label>
                                    <!-- Text -->
                                    <label class="cursor-pointer relative">
                                        <input type="radio" wire:model.live="lessonType" value="text" class="peer sr-only">
                                        <div
                                            class="p-4 rounded-xl border-2 border-gray-100 hover:border-indigo-200 bg-white peer-checked:border-indigo-500 peer-checked:bg-indigo-50/50 transition-all text-center">
                                            <div
                                                class="w-10 h-10 mx-auto bg-gray-100 text-gray-600 rounded-full flex items-center justify-center mb-2 peer-checked:bg-gray-700 peer-checked:text-white transition-colors">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M4 6h16M4 12h16m-7 6h7"></path>
                                                </svg>
                                            </div>
                                            <span class="font-bold text-gray-800 text-sm block">Text/Article</span>
                                        </div>
                                    </label>
                                    <!-- Quiz -->
                                    <label class="cursor-pointer relative">
                                        <input type="radio" wire:model.live="lessonType" value="quiz" class="peer sr-only">
                                        <div
                                            class="p-4 rounded-xl border-2 border-gray-100 hover:border-indigo-200 bg-white peer-checked:border-indigo-500 peer-checked:bg-indigo-50/50 transition-all text-center">
                                            <div
                                                class="w-10 h-10 mx-auto bg-amber-100 text-amber-600 rounded-full flex items-center justify-center mb-2 peer-checked:bg-amber-500 peer-checked:text-white transition-colors">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                                    </path>
                                                </svg>
                                            </div>
                                            <span class="font-bold text-gray-800 text-sm block">Quiz</span>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <!-- Dynamic Content Fields -->

                            <!-- VIDEO -->
                            @if($lessonType === 'video')
                                <div class="bg-gray-50 border border-gray-100 rounded-xl p-4">
                                    <label class="block text-sm font-semibold text-gray-700 mb-3">Video Source</label>
                                    <div class="flex items-center gap-4 mb-4">
                                        <label class="flex items-center gap-2 cursor-pointer">
                                            <input type="radio" wire:model.live="lessonVideoSource" value="url"
                                                class="text-indigo-600 focus:ring-indigo-500">
                                            <span class="text-sm font-medium text-gray-700">Tautan YouTube</span>
                                        </label>
                                        <label class="flex items-center gap-2 cursor-pointer">
                                            <input type="radio" wire:model.live="lessonVideoSource" value="upload"
                                                class="text-indigo-600 focus:ring-indigo-500">
                                            <span class="text-sm font-medium text-gray-700">Upload Video File</span>
                                        </label>
                                    </div>

                                    @if($lessonVideoSource === 'url')
                                        <input type="text" wire:model.blur="lessonContent"
                                            class="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                            placeholder="https://www.youtube.com/watch?v=...">
                                        @error('lessonContent') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                        <p class="text-xs text-gray-500 mt-2 leading-relaxed">
                                            Di YouTube Studio: Konten &rarr; pilih video &rarr; Visibilitas: <strong>Tidak publik (Unlisted)</strong>.
                                            Di Detail &rarr; Tampilkan lainnya &rarr; centang <strong>Izinkan penyematan</strong>.
                                            Jangan gunakan <em>Pribadi (Private)</em>: video tidak akan bisa diputar.
                                            Tidak publik berarti siapa pun yang memegang tautannya bisa menonton; ini bukan perlindungan konten.
                                        </p>
                                        {{-- Tanpa @php() inline: Blade bisa salah mengurai @php() inline bila file juga punya blok @php...@endphp. --}}
                                        @if($previewId = \App\Support\YouTube::id($lessonContent))
                                            <div class="mt-3 flex items-center gap-3">
                                                <img src="https://i.ytimg.com/vi/{{ $previewId }}/hqdefault.jpg" alt="Pratinjau video YouTube"
                                                    class="w-32 aspect-video object-cover rounded-lg border border-gray-200 bg-gray-100" loading="lazy">
                                                <p class="text-xs text-emerald-600">Tautan valid. Pastikan gambar muncul; bila tidak, cek visibilitas video.</p>
                                            </div>
                                        @endif
                                    @else
                                        <div
                                            class="bg-white border border-dashed border-gray-300 rounded-xl p-8 text-center hover:bg-gray-50 transition-colors relative">
                                            <input type="file" wire:model="lessonFile"
                                                class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                                                accept="video/mp4,video/quicktime">
                                            <div class="pointer-events-none">
                                                <svg class="mx-auto h-10 w-10 text-gray-400 mb-2" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12">
                                                    </path>
                                                </svg>
                                                <p class="text-sm font-medium text-gray-900">Klik atau seret video ke sini</p>
                                                <p class="text-xs text-gray-500 mt-1">MP4 atau MOV, maks 50MB</p>
                                            </div>
                                        </div>
                                        <div wire:loading wire:target="lessonFile" class="w-full mt-2">
                                            <div class="h-1 w-full bg-gray-100 rounded-full overflow-hidden">
                                                <div class="h-full bg-indigo-500 animate-pulse w-full"></div>
                                            </div>
                                            <p class="text-xs text-center text-indigo-600 mt-1">Uploading video...</p>
                                        </div>
                                        @if($lessonFile)
                                            <div class="mt-2 text-sm text-emerald-600 flex items-center">
                                                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M5 13l4 4L19 7"></path>
                                                </svg>
                                                Ready to upload: {{ $lessonFile->getClientOriginalName() }}
                                            </div>
                                        @endif
                                        @error('lessonFile') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                    @endif

                                    <div class="mt-4">
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">Durasi (Detik)</label>
                                        <input type="number" wire:model="lessonDuration"
                                            class="w-full sm:w-1/3 px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                            placeholder="e.g. 300">
                                    </div>
                                </div>
                            @endif

                            <!-- DOCUMENT (PDF) -->
                            @if($lessonType === 'document')
                                <div class="bg-gray-50 border border-gray-100 rounded-xl p-4"
                                    x-data="{ tooBig: false, uploadError: false }"
                                    x-on:livewire-upload-start="uploadError = false"
                                    x-on:livewire-upload-error="uploadError = true">
                                    <label class="block text-sm font-semibold text-gray-700 mb-3">Upload Document</label>

                                    <div
                                        class="bg-white border border-dashed border-gray-300 rounded-xl p-8 text-center hover:bg-gray-50 transition-colors relative">
                                        <input type="file" wire:model="lessonFile"
                                            class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                                            accept="application/pdf"
                                            x-on:change="tooBig = ($event.target.files[0]?.size ?? 0) > 10 * 1024 * 1024">
                                        <div class="pointer-events-none">
                                            <svg class="mx-auto h-10 w-10 text-gray-400 mb-2" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                </path>
                                            </svg>
                                            <p class="text-sm font-medium text-gray-900">Klik atau seret PDF ke sini</p>
                                            <p class="text-xs text-gray-500 mt-1">Hanya PDF, maksimal 10 MB</p>
                                        </div>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-2">
                                        Maksimal 10 MB. Kompres dulu sesuai SOP Kompres PDF Materi agar teks tetap tajam:
                                        turunkan resolusi gambar saja dan jangan jadikan seluruh halaman sebagai gambar.
                                        PDF yang lebih besar sebaiknya dipecah per bab (satu PDF = satu lesson).
                                    </p>
                                    <p x-show="tooBig" x-cloak class="text-red-500 text-xs mt-1.5">
                                        Berkas ini lebih dari 10 MB dan akan ditolak. Kompres atau pecah per bab dulu.
                                    </p>
                                    <p x-show="uploadError" x-cloak class="text-red-500 text-xs mt-1.5">
                                        Unggahan gagal. Pastikan berkas PDF tidak lebih dari 10 MB dan koneksi stabil, lalu coba lagi.
                                    </p>
                                    <div wire:loading wire:target="lessonFile" class="text-xs text-center text-indigo-600 mt-2">
                                        Uploading document...</div>

                                    @if($lessonFile)
                                        <div class="mt-2 text-sm text-emerald-600 flex items-center">
                                            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M5 13l4 4L19 7"></path>
                                            </svg>
                                            {{ $lessonFile->getClientOriginalName() }}
                                        </div>
                                    @elseif($lessonId && $lessonType == 'document' && !Str::startsWith($lessonContent, 'http'))
                                        <div class="mt-2 text-sm text-gray-600 flex items-center">
                                            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                </path>
                                            </svg>
                                            Current file: ...{{ substr($lessonContent, -20) }}
                                        </div>
                                    @endif
                                    @error('lessonFile') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            <!-- TASK (TUGAS HARIAN) -->
                            @if($lessonType === 'task')
                                <div class="bg-gray-50 border border-gray-100 rounded-xl p-4">
                                    <label class="block text-sm font-semibold text-gray-700 mb-3">Upload Dokumen Soal Tugas</label>

                                    <div
                                        class="bg-white border border-dashed border-gray-300 rounded-xl p-8 text-center hover:bg-gray-50 transition-colors relative">
                                        <input type="file" wire:model="lessonFile"
                                            class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                                            accept=".pdf,.doc,.docx,.xls,.xlsx,.zip,.rar">
                                        <div class="pointer-events-none">
                                            <svg class="mx-auto h-10 w-10 text-gray-400 mb-2" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                </path>
                                            </svg>
                                            <p class="text-sm font-medium text-gray-900">Klik atau seret berkas soal tugas ke sini</p>
                                            <p class="text-xs text-gray-500 mt-1">PDF, Word, Excel, ZIP, RAR, maks 10MB</p>
                                        </div>
                                    </div>
                                    <div wire:loading wire:target="lessonFile" class="text-xs text-center text-indigo-600 mt-2">
                                        Uploading document...</div>

                                    @if($lessonFile)
                                        <div class="mt-2 text-sm text-emerald-600 flex items-center">
                                            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M5 13l4 4L19 7"></path>
                                            </svg>
                                            Ready to upload: {{ $lessonFile->getClientOriginalName() }}
                                        </div>
                                    @elseif($lessonId && $lessonType == 'task' && !Str::startsWith($lessonContent, 'http'))
                                        <div class="mt-2 text-sm text-gray-600 flex items-center">
                                            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                </path>
                                            </svg>
                                            Current file: ...{{ substr($lessonContent, -20) }}
                                        </div>
                                    @endif
                                    @error('lessonFile') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            <!-- TEXT -->
                            @if($lessonType === 'text')
                                <div class="bg-gray-50 border border-gray-100 rounded-xl p-4">
                                    <!-- Image Upload Section -->
                                    <div class="mb-6 p-4 bg-white border border-dashed border-indigo-200 rounded-xl">
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">Masukkan Gambar ke
                                            Artikel</label>
                                        <div class="flex items-center gap-3">
                                            <div class="flex-1">
                                                <input type="file" wire:model="articleImage"
                                                    class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 transition-all"
                                                    accept="image/*">
                                            </div>
                                            <button type="button" wire:click="uploadArticleImage" wire:loading.attr="disabled"
                                                class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700 transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2">
                                                <svg wire:loading.remove wire:target="uploadArticleImage" class="w-4 h-4"
                                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12">
                                                    </path>
                                                </svg>
                                                <svg wire:loading wire:target="uploadArticleImage" class="animate-spin w-4 h-4"
                                                    fill="none" viewBox="0 0 24 24">
                                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                        stroke-width="4"></circle>
                                                    <path class="opacity-75" fill="currentColor"
                                                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                                    </path>
                                                </svg>
                                                Upload & Insert
                                            </button>
                                        </div>

                                        <!-- Validation Error -->
                                        @error('articleImage') <p class="text-red-500 text-xs mt-2">{{ $message }}</p> @enderror

                                        <!-- Success Message -->
                                        @if(session()->has('success_upload'))
                                            <p class="text-emerald-600 text-xs mt-2 flex items-center">
                                                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M5 13l4 4L19 7"></path>
                                                </svg>
                                                {{ session('success_upload') }}
                                            </p>
                                        @endif

                                        <p class="text-xs text-gray-500 mt-2">
                                            <span class="font-medium text-indigo-600">Catatan:</span> Gambar akan otomatis
                                            di-resize (max 1200px) dan dikonversi ke format <strong>WebP</strong> untuk
                                            menghemat bandwidth.
                                        </p>
                                    </div>

                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Isi Pelajaran (Rich
                                        Text)</label>

                                    <!-- Uploaded Images Preview Section -->
                                    @php
                                        preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/', $lessonContent ?? '', $matches);
                                        $existingImages = $matches[1] ?? [];
                                    @endphp
                                    @if(count($existingImages) > 0)
                                        <div class="mb-4 p-3 bg-gray-100 rounded-xl">
                                            <p class="text-xs font-semibold text-gray-600 mb-2 flex items-center gap-1">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z">
                                                    </path>
                                                </svg>
                                                Gambar dalam Artikel ({{ count($existingImages) }})
                                            </p>
                                            <div class="flex flex-wrap gap-2 max-lg:pt-3">
                                                @foreach($existingImages as $imgUrl)
                                                    <div class="relative group">
                                                        <img src="{{ $imgUrl }}"
                                                            class="w-20 h-20 object-cover rounded-lg border border-gray-200 shadow-sm">
                                                        <button type="button" wire:click="removeArticleImage('{{ $imgUrl }}')"
                                                            class="absolute -top-2 -right-2 w-6 h-6 max-lg:-top-5 max-lg:-right-5 max-lg:w-11 max-lg:h-11 max-lg:z-[1] bg-red-500 text-white rounded-full group-focus-within:opacity-100 opacity-0 group-hover:opacity-100 [@media(hover:none)]:opacity-100 transition-opacity flex items-center justify-center shadow-lg"
                                                            title="Hapus gambar">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                                    d="M6 18L18 6M6 6l12 12"></path>
                                                            </svg>
                                                        </button>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    <!-- Trix Editor Setup -->
                                    <div wire:ignore
                                        x-data="{ 
                                                                                                                                                                                                                            value: @entangle('lessonContent'),
                                                                                                                                                                                                                            isUpdating: false,
                                                                                                                                                                                                                            editorInitialized: false
                                                                                                                                                                                                                         }"
                                        x-init="
                                                                                                                                                                                                                            // Initialize editor on first load
                                                                                                                                                                                                                            $nextTick(() => {
                                                                                                                                                                                                                                if ($refs.trix && $refs.trix.editor && value) {
                                                                                                                                                                                                                                    $refs.trix.editor.loadHTML(value);
                                                                                                                                                                                                                                    editorInitialized = true;
                                                                                                                                                                                                                                }
                                                                                                                                                                                                                            });

                                                                                                                                                                                                                            // Watch for external value changes
                                                                                                                                                                                                                            $watch('value', val => {
                                                                                                                                                                                                                                if (!isUpdating && $refs.trix && $refs.trix.editor) {
                                                                                                                                                                                                                                    $refs.trix.editor.loadHTML(val || '');
                                                                                                                                                                                                                                }
                                                                                                                                                                                                                            });
                                                                                                                                                                                                                         ">
                                        <!-- Hidden input for Trix -->
                                        <input id="lesson-trix-input" type="hidden" :value="value">
                                        <trix-editor x-ref="trix" input="lesson-trix-input"
                                            @trix-initialize="if(value) { $refs.trix.editor.loadHTML(value); }"
                                            @trix-change="isUpdating = true; $wire.set('lessonContent', $event.target.value); setTimeout(() => isUpdating = false, 100)"
                                            class="trix-content prose max-w-none w-full border-gray-200 focus:border-indigo-500 focus:ring-indigo-500 rounded-xl shadow-sm min-h-[300px]"
                                            placeholder="Start writing nicely formatted content here...">
                                        </trix-editor>

                                        <p class="text-xs text-gray-500 mt-2">
                                            <span class="font-bold">Tips:</span> Gunakan toolbar di atas untuk H1, Bold, Quote,
                                            List, dll. Gambar yang diupload di atas akan otomatis muncul di baris pertama
                                            editor.
                                        </p>
                                    </div>


                                    @error('lessonContent') <p class="text-red-500 text-xs mt-1.5">{{ $message }}</p> @enderror

                                    <div class="mt-4">
                                        <label class="block text-sm font-semibold text-gray-700 mb-2">Estimasi Waktu Baca
                                            (detik)</label>
                                        <input type="number" wire:model="lessonDuration"
                                            class="w-full sm:w-1/3 px-4 py-3 bg-white border border-gray-200 rounded-xl text-sm focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 transition-all outline-none"
                                            placeholder="e.g. 120">
                                    </div>
                                </div>
                            @endif

                            <!-- QUIZ -->
                            @if($lessonType === 'quiz')
                                <div class="space-y-4">
                                    <!-- Quiz Info Box -->
                                    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4">
                                        <div class="flex items-start gap-3">
                                            <div
                                                class="w-10 h-10 bg-amber-100 text-amber-600 rounded-full flex items-center justify-center flex-shrink-0">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                </svg>
                                            </div>
                                            <div>
                                                <h4 class="font-bold text-amber-800">Quiz Lesson</h4>
                                                @if($lessonId)
                                                    <p class="text-sm text-amber-700 mt-1">Klik tombol di bawah untuk mengelola
                                                        pertanyaan quiz.</p>
                                                    <a href="{{ route('admin.lessons.questions', $lessonId) }}" target="_blank"
                                                        class="inline-flex items-center gap-2 mt-3 px-4 py-2 bg-amber-600 text-white rounded-lg text-sm font-medium hover:bg-amber-700 transition">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                                d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z">
                                                            </path>
                                                        </svg>
                                                        Kelola Pertanyaan Quiz
                                                    </a>
                                                @else
                                                    <p class="text-sm text-amber-700 mt-1">Simpan lesson terlebih dahulu, kemudian
                                                        Anda dapat menambahkan pertanyaan quiz.</p>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Quiz Settings -->
                                    <div class="bg-indigo-50 border border-indigo-200 rounded-xl p-4">
                                        <h4 class="font-bold text-indigo-800 mb-4 flex items-center gap-2">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z">
                                                </path>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                            </svg>
                                            Pengaturan Quiz
                                        </h4>

                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <!-- Passing Score -->
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Nilai Minimum Lulus
                                                    (%)</label>
                                                <input type="number" wire:model="quizPassingScore" min="0" max="100"
                                                    class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                                                    placeholder="70">
                                            </div>

                                            <div>
                                                <label for="quiz-questions-per-attempt" class="block text-sm font-medium text-gray-700 mb-1">
                                                    Jumlah soal yang tampil per percobaan
                                                </label>
                                                <input id="quiz-questions-per-attempt" type="number" wire:model.live.debounce.300ms="quizQuestionsPerAttempt"
                                                    min="1" step="1" aria-describedby="quiz-questions-per-attempt-help"
                                                    class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                                <p id="quiz-questions-per-attempt-help" class="text-xs text-gray-500 mt-1">
                                                    Kosongkan untuk menampilkan semua soal. Bank soal saat ini: {{ $quizBankSize }} soal.
                                                    @if(filter_var($quizQuestionsPerAttempt, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false)
                                                        @if((int) $quizQuestionsPerAttempt < $quizBankSize)
                                                            Peserta mengerjakan {{ (int) $quizQuestionsPerAttempt }} soal acak setiap percobaan.
                                                        @else
                                                            Semua soal akan tampil.
                                                        @endif
                                                    @endif
                                                </p>
                                                @error('quizQuestionsPerAttempt') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                                            </div>

                                            <!-- Time Limit -->
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Batas Waktu
                                                    (menit)</label>
                                                <input type="number" wire:model="quizTimeLimit" min="0"
                                                    class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                                                    placeholder="0 = tanpa batas">
                                                <p class="text-xs text-gray-500 mt-1">Kosongkan atau 0 untuk tanpa batas waktu
                                                </p>
                                            </div>

                                            <!-- Retry Policy -->
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Kebijakan
                                                    Pengulangan</label>
                                                <select wire:model.live="quizRetryPolicy"
                                                    class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                                    <option value="unlimited">Boleh Diulang (Tanpa Batas)</option>
                                                    <option value="limited">Batas Maksimal Percobaan</option>
                                                    <option value="no_retry">Tidak Boleh Diulang (1x Saja)</option>
                                                </select>
                                            </div>

                                            <!-- Max Attempts (show only if limited) -->
                                            @if($quizRetryPolicy === 'limited')
                                                <div>
                                                    <label class="block text-sm font-medium text-gray-700 mb-1">Maksimal
                                                        Percobaan</label>
                                                    <input type="number" wire:model="quizMaxAttempts" min="1" max="10"
                                                        class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                                                        placeholder="3">
                                                </div>
                                            @endif

                                            <!-- Complete On -->
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Tandai Selesai
                                                    Saat</label>
                                                <select wire:model="quizCompleteOn"
                                                    class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                                    <option value="pass">Lulus (Score >= Nilai Minimum)</option>
                                                    <option value="submission">Submit (Apapun Skornya)</option>
                                                </select>
                                            </div>

                                            <!-- Show Answers -->
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Tampilkan Jawaban
                                                    Benar</label>
                                                <select wire:model="quizShowAnswers"
                                                    class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                                    <option value="show">Tampilkan Setelah Submit</option>
                                                    <option value="hide">Sembunyikan (Hanya Benar/Salah)</option>
                                                    <option value="hide_until_pass">Tampilkan Hanya Jika Lulus</option>
                                                </select>
                                                @if($quizCompleteOn === 'pass' && $quizRetryPolicy !== 'no_retry')
                                                    <p class="text-xs text-amber-700 mt-1">
                                                        Kuis syarat kelulusan yang boleh diulang: jawaban benar hanya ditampilkan setelah lulus
                                                        (pilihan "Tampilkan Setelah Submit" otomatis diperlakukan sebagai "Hanya Jika Lulus").
                                                    </p>
                                                @endif
                                            </div>
                                        </div>

                                        <!-- Shuffle Questions Toggle -->
                                        <div
                                            class="mt-4 flex items-center gap-3 p-3 bg-white rounded-lg border border-gray-200">
                                            <label class="relative inline-flex items-center cursor-pointer">
                                                <input type="checkbox" wire:model="quizShuffleQuestions" class="sr-only peer">
                                                <div
                                                    class="w-11 h-6 bg-gray-300 peer-focus:ring-4 peer-focus:ring-indigo-100 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                                                </div>
                                            </label>
                                            <div>
                                                <span class="font-medium text-gray-900 text-sm">Acak Urutan Soal</span>
                                                <p class="text-xs text-gray-500">Setiap peserta akan mendapat urutan soal yang
                                                    berbeda {{ $quizCompleteOn === 'pass' ? '(selalu aktif untuk kuis syarat kelulusan)' : '' }}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <!-- Preview Toggle -->
                            <div class="flex items-center gap-3 p-4 bg-gray-50 rounded-xl">
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" wire:model="lessonIsPreview" class="sr-only peer" aria-label="Izinkan Pratinjau Gratis" aria-describedby="catatan-pratinjau-pelajaran">
                                    <div
                                        class="w-11 h-6 bg-gray-300 peer-focus:ring-4 peer-focus:ring-indigo-100 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                                    </div>
                                </label>
                                <div>
                                    <span class="font-medium text-gray-900">Izinkan Pratinjau Gratis</span>
                                    <p class="text-xs text-gray-500">User yang belum mendaftar dapat melihat pelajaran ini
                                    </p>
                                </div>
                            </div>

                            {{-- L-15: apa yang terjadi bila pelajaran ini dijadikan Pratinjau. Tampil hanya saat saklar menyala: saklar sengaja
                                 TIDAK .live, jadi keadaannya dibaca di klien ($wire.lessonIsPreview). Kondisi lain dihitung server (pratinjauProgram). --}}
                            <div id="catatan-pratinjau-pelajaran" class="space-y-2 -mt-2 break-words" x-data x-show="$wire.lessonIsPreview" x-cloak data-catatan-pratinjau>
                                @if ($pratinjau['modal']['perkenalan'])
                                    <p data-pratinjau-peringatan="perkenalan" role="alert" class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-900">Video perkenalan sedang terisi, sehingga halaman program menampilkan video perkenalan, bukan pratinjau pelajaran ini. Pelajaran ini tetap bisa dibuka gratis oleh pengguna yang login.</p>
                                @endif
                                @if ($pratinjau['modal']['bukanYoutube'])
                                    <p data-pratinjau-catatan="bukan-youtube" class="px-1 text-xs text-gray-500">Pelajaran ini bisa dibuka gratis, tetapi tidak tampil sebagai video di halaman program (hanya video YouTube yang bisa).</p>
                                @endif
                                {{-- Bila Video perkenalan menang, "pratinjau paling awal" tidak benar: yang tayang perkenalan (kotak kuning di atas). --}}
                                @if ($pratinjau['modal']['lebihAwal'] !== null)
                                    <p data-pratinjau-catatan="lebih-awal" class="px-1 text-xs text-gray-500">Halaman program menampilkan pratinjau paling awal: {{ $pratinjau['modal']['lebihAwal'] }}.</p>
                                @endif
                            </div>

                            <!-- Paket E (E6): Bonus Toggle -->
                            <div class="flex items-center gap-3 p-4 bg-gray-50 rounded-xl">
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" wire:model="lessonIsBonus" class="sr-only peer">
                                    <div
                                        class="w-11 h-6 bg-gray-300 peer-focus:ring-4 peer-focus:ring-indigo-100 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600">
                                    </div>
                                </label>
                                <div>
                                    <span class="font-medium text-gray-900">Pelajaran Bonus</span>
                                    <p class="text-xs text-gray-500">Mis. paket template dokumen. Halaman program hanya menyebut "bonus" bila ada pelajaran bonus di kursus ini.
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div
                            class="px-6 py-4 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex items-center justify-end gap-3 modal-hp-foot max-lg:rounded-none">
                            <button type="button" wire:click="closeLessonModal()"
                                class="px-5 py-2.5 text-gray-700 font-medium hover:bg-gray-200 rounded-xl transition-all">Cancel</button>
                            <button type="submit" wire:loading.attr="disabled"
                                class="px-6 py-2.5 bg-secondary hover:bg-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-500/25 transition-all disabled:opacity-50 disabled:cursor-not-allowed flex items-center">
                                <svg wire:loading wire:target="saveLesson"
                                    class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                        stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor"
                                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                    </path>
                                </svg>
                                <svg wire:loading.remove wire:target="saveLesson" class="w-5 h-5 mr-2" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4">
                                    </path>
                                </svg>
                                Simpan Lesson
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>