<?php

namespace App\Livewire\User;

use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PostTestAttempt;
use App\Models\UserPoint;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public function render()
    {
        $user = Auth::user();

        // Relasi untuk kartu dashboard: hanya yang benar-benar dibaca halaman ini (Paket D4).
        // - lessons: hanya `id` (menghitung total/selesai dan jumlah menit). Kolom `content` (longText, puluhan KB per
        //   materi) tidak dibaca dashboard. Relasi ini hasManyThrough (lessons -> course_modules), jadi kolom wajib
        //   diawali nama tabel: `id` saja ambigu dengan course_modules.id. Kunci pencocok eager loading
        //   (laravel_through_key) ditambahkan Laravel sendiri. Bila view kelak membaca kolom lesson lain, tambahkan di
        //   sini; atribut yang tidak dipilih menjadi null tanpa galat (angka/teks salah diam-diam).
        // - grades: hanya nilai milik pengguna ini. Tanpa pembatasan, tiap siswa memuat nilai SEMUA siswa pada kursusnya.
        $with = [
            'course.category',
            'course.lessons' => fn ($query) => $query->select('lessons.id'),
            'course.postTest',
            'course.grades' => fn ($query) => $query->where('user_id', $user->id),
        ];

        // Get enrolled courses with progress calculation and eager load relationships
        // Paket E (E17): enrolled() (bukan grantsAccess()): kelas yang masa aksesnya habis TETAP tampil, dengan keterangan dan tombol
        // "Perpanjang akses"; nilai, progres, dan sertifikat tidak hilang. Materinya sendiri terkunci di halaman kelas.
        $enrolledCourses = Enrollment::with($with)
            ->where('user_id', $user->id)
            ->enrolled()
            ->whereDoesntHave('course.certificates', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->latest()
            ->get();

        // Get completed courses (with certificates)
        $completedCourses = Enrollment::with($with)
            ->where('user_id', $user->id)
            ->enrolled()
            ->whereHas('course.certificates', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->latest()
            ->get();

        $lessonIdsByCourse = $enrolledCourses->mapWithKeys(function ($enrollment) {
            return [
                $enrollment->course_id => $enrollment->course->lessons->pluck('id')->unique()->values(),
            ];
        });

        $activeLessonIds = $lessonIdsByCourse->flatten()->unique()->values();
        $completedLessonIds = collect();

        if ($activeLessonIds->isNotEmpty()) {
            $completedLessonIds = LessonProgress::where('user_id', $user->id)
                ->where('is_completed', true)
                ->whereIn('lesson_id', $activeLessonIds)
                ->distinct()
                ->pluck('lesson_id')
                ->flip();
        }

        $postTestIds = $enrolledCourses->pluck('course.postTest.id')->filter()->unique()->values();
        $passedPostTestIds = collect();

        if ($postTestIds->isNotEmpty()) {
            $passedPostTestIds = PostTestAttempt::where('user_id', $user->id)
                ->whereIn('post_test_id', $postTestIds)
                ->where('passed', true)
                ->pluck('post_test_id')
                ->flip();
        }

        // Calculate progress for each enrollment
        foreach ($enrolledCourses as $enrollment) {
            $courseLessonIds = $lessonIdsByCourse->get($enrollment->course_id, collect());
            $totalLessons = $courseLessonIds->count();
            $completedLessons = $courseLessonIds
                ->filter(fn($lessonId) => $completedLessonIds->has($lessonId))
                ->count();

            $progress = $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100) : 0;
            $postTest = $enrollment->course->postTest;
            $isPostTestRequired = $postTest && $postTest->is_active;
            $hasPassedPostTest = !$isPostTestRequired || $passedPostTestIds->has($postTest->id);

            $enrollment->progress = $progress;
            $enrollment->completedLessonsCount = $completedLessons;
            $enrollment->totalLessonsCount = $totalLessons;
            $enrollment->remainingLessonsCount = max($totalLessons - $completedLessons, 0);
            $enrollment->isPostTestRequired = $isPostTestRequired;
            $enrollment->hasPassedPostTest = $hasPassedPostTest;
            $enrollment->isReadyForCertificate = $progress >= 100 && $hasPassedPostTest;
        }

        $completedCourseIds = $completedCourses->pluck('course_id')->unique()->values();
        $certificatesByCourse = collect();

        if ($completedCourseIds->isNotEmpty()) {
            $certificatesByCourse = Certificate::where('user_id', $user->id)
                ->whereIn('course_id', $completedCourseIds)
                ->get()
                ->keyBy('course_id');
        }

        $learnedLessonIds = LessonProgress::where('user_id', $user->id)
            ->where('is_completed', true)
            ->distinct()
            ->pluck('lesson_id');

        $totalMinutesLearned = 0;
        if ($learnedLessonIds->isNotEmpty()) {
            $totalMinutesLearned = Lesson::whereIn('id', $learnedLessonIds)->sum('duration');
        }

        // Calculate real stats
        $hoursLearned = round($totalMinutesLearned / 60);

        // E17: kelas yang masa aksesnya habis tetap TAMPIL di daftar (dengan tombol perpanjang), tetapi tidak dihitung "aktif" dan tidak
        // menjadi "kelas prioritas" (materinya terkunci).
        $activeEnrollments = $enrolledCourses->reject(fn ($enrollment) => $enrollment->isExpired());

        $overallProgress = $activeEnrollments->isNotEmpty()
            ? round($activeEnrollments->avg('progress'))
            : ($completedCourses->isNotEmpty() ? 100 : 0);

        $nextCourse = $activeEnrollments
            ->sortByDesc('progress')
            ->first();

        $stats = [
            'active_courses' => $activeEnrollments->count(),
            'completed_courses' => $completedCourses->count(),
            'hours' => $hoursLearned,
            'certificates' => $certificatesByCourse->count(),
            'overall_progress' => $overallProgress,
            'points' => UserPoint::where('user_id', $user->id)->sum('points'),
        ];

        return view('livewire.user.dashboard', compact(
            'enrolledCourses',
            'completedCourses',
            'certificatesByCourse',
            'nextCourse',
            'stats'
        ));
    }
}
