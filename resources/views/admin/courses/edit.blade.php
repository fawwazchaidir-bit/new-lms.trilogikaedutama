@extends('layouts.admin')

@section('title', 'Edit Course')

@section('content')
    <!-- Header -->
    <div class="mb-8 pt-6">
        <div class="flex flex-col max-lg:gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <a href="{{ route('admin.courses.index') }}"
                    class="inline-flex items-center text-sm text-gray-500 hover:text-indigo-600 transition mb-2 max-lg:min-h-11">
                    <i class="fad fa-arrow-left mr-2"></i> Back to Courses
                </a>
                <h1 class="text-2xl font-bold text-gray-900 pt-6">{{ $course->title }}</h1>
            </div>
            <div class="flex items-center gap-2">
                <span
                    class="inline-flex items-center px-3 py-1.5 rounded-full text-xs font-bold {{ $course->status == 'published' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                    @if($course->status == 'published')
                        <span class="w-2 h-2 bg-emerald-500 rounded-full mr-1.5"></span>
                    @else
                        <span class="w-2 h-2 bg-amber-500 rounded-full mr-1.5"></span>
                    @endif
                    {{ ucfirst($course->status) }}
                </span>
            </div>
        </div>
    </div>

    @php
        $moduleIds = $course->modules->pluck('id');
        $lessonTaskIds = \App\Models\Lesson::whereIn('module_id', $moduleIds)->where('type', 'task')->pluck('id');
        $lessonSubmissionsCount = \App\Models\LessonTaskSubmission::whereIn('lesson_id', $lessonTaskIds)->count();
        // L-16d: tab yang sedang dibuka (sama dengan percabangan @if di bawah); dipakai untuk aria-current dan gulir tab di HP.
        $tabAktif = in_array(request('tab'), ['curriculum', 'submissions', 'lesson-submissions'], true) ? request('tab') : 'info';
    @endphp

    <!-- Tabs -->
    <div class="mb-6">
        <div class="border-b border-gray-200">
            {{-- L-16d (T14): di HP keempat tab lebih lebar dari layar (588 px); nav dapat digulir ke samping dan tab yang aktif digulirkan ke
                 tengah. $nextTick wajib: saat x-init berjalan induk masih x-cloak (display:none) sehingga ukuran belum ada. Hanya nav yang
                 digulir (bukan scrollIntoView, yang ikut menggulir <main>). Di desktop (>= lg) tab muat dan perilakunya tidak berubah. --}}
            <nav class="-mb-px flex flex-nowrap space-x-1 max-lg:overflow-x-auto" x-data
                x-init="$nextTick(() => { const a = $el.querySelector('[aria-current=page]'); if (a) { $el.scrollLeft = a.getBoundingClientRect().left - $el.getBoundingClientRect().left + $el.scrollLeft - ($el.clientWidth - a.offsetWidth) / 2; } })">
                <a href="{{ route('admin.courses.edit', $course) }}" @if($tabAktif === 'info') aria-current="page" @endif class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap py-3 px-4 border-b-2 font-medium text-sm transition-all {{ !in_array(request('tab'), ['curriculum', 'submissions', 'lesson-submissions'])
        ? 'border-indigo-500 text-indigo-600 bg-indigo-50/50'
        : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                    <i class="fad fa-info-circle"></i>
                    Course Info
                </a>
                <a href="{{ route('admin.courses.edit', ['course' => $course, 'tab' => 'curriculum']) }}" @if($tabAktif === 'curriculum') aria-current="page" @endif class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap py-3 px-4 border-b-2 font-medium text-sm transition-all {{ request('tab') === 'curriculum'
        ? 'border-indigo-500 text-indigo-600 bg-indigo-50/50'
        : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                    <i class="fad fa-book-open"></i>
                    Curriculum
                    <span
                        class="inline-flex items-center justify-center w-6 h-6 text-xs bg-gray-200 text-gray-600 rounded-full font-bold">{{ $course->modules->count() }}</span>
                </a>
                <a href="{{ route('admin.courses.edit', ['course' => $course, 'tab' => 'submissions']) }}" @if($tabAktif === 'submissions') aria-current="page" @endif class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap py-3 px-4 border-b-2 font-medium text-sm transition-all {{ request('tab') === 'submissions'
        ? 'border-indigo-500 text-indigo-600 bg-indigo-50/50'
        : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                    <i class="fad fa-file-upload"></i>
                    Tugas Akhir
                    @if($course->submission_enabled)
                        <span
                            class="inline-flex items-center justify-center w-6 h-6 text-xs bg-indigo-100 text-indigo-600 rounded-full font-bold">{{ $course->submissions->count() }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.courses.edit', ['course' => $course, 'tab' => 'lesson-submissions']) }}" @if($tabAktif === 'lesson-submissions') aria-current="page" @endif class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap py-3 px-4 border-b-2 font-medium text-sm transition-all {{ request('tab') === 'lesson-submissions'
        ? 'border-indigo-500 text-indigo-600 bg-indigo-50/50'
        : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                    <i class="fad fa-tasks"></i>
                    Tugas Harian
                    @if($lessonSubmissionsCount > 0)
                        <span
                            class="inline-flex items-center justify-center w-6 h-6 text-xs bg-indigo-100 text-indigo-600 rounded-full font-bold">{{ $lessonSubmissionsCount }}</span>
                    @endif
                </a>
            </nav>
        </div>
    </div>

    @if(request('tab') === 'curriculum')
        <!-- Curriculum Tab (Livewire) -->
        <livewire:admin.course-curriculum :course="$course" />
    @elseif(request('tab') === 'submissions')
        <!-- Submissions Tab -->
        <livewire:admin.submission-manager :course="$course" />
    @elseif(request('tab') === 'lesson-submissions')
        <!-- Lesson Submissions Tab (Livewire) -->
        <livewire:admin.lesson-submission-manager :course="$course" />
    @else
        <!-- Course Info Tab -->
        <livewire:admin.course-edit :course="$course" />
    @endif
@endsection