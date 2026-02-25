<?php

namespace App\Livewire\Classroom;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Models\PostTest;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;

class Show extends Component
{
    public Course $course;
    public ?Lesson $activeLesson = null;
    public $progress = [];
    public bool $isEnrolled = false;
    public bool $isPreviewMode = false;
    public bool $quizPassed = false;
    public bool $showSubmission = false; // Flag to show submission page
    public bool $showPostTest = false; // Flag to show post-test page
    public ?PostTest $postTest = null;
    public bool $showPreTest = false; // Flag to show pre-test page
    public ?PostTest $preTest = null;
    public bool $showCompletionModal = false;
    public ?array $certificateData = null;
    public bool $hasCompletedPreTest = false;

    public function mount(Course $course, $lesson = null)
    {
        $this->course = $course;
        $userId = auth()->id();
        $user = auth()->user();

        // Admin/Instructor can preview any lesson without enrollment
        if ($user && $user->hasRole(['admin', 'instructor'])) {
            $this->isPreviewMode = true;
            $this->isEnrolled = true; // Treat as enrolled for UI purposes
        } else {
            // Check if already enrolled
            $this->isEnrolled = \App\Models\Enrollment::where('user_id', $userId)
                ->where('course_id', $this->course->id)
                ->exists();
        }

        // Check pre-test completion status early (needed for lesson accessibility)
        $coursePreTest = $this->course->preTest;
        if ($coursePreTest && $coursePreTest->is_active && $userId) {
            $this->hasCompletedPreTest = \App\Models\PostTestAttempt::where('user_id', $userId)
                ->where('post_test_id', $coursePreTest->id)
                ->whereNotNull('completed_at')
                ->exists();
        } else {
            // No pre-test or not active means no restriction
            $this->hasCompletedPreTest = true;
        }

        // Check if viewing final assignment page
        if ($lesson === 'final-assignment') {
            if (!$this->isEnrolled) {
                session()->flash('error', 'Anda harus bergabung ke course ini untuk mengakses tugas akhir.');
                return redirect()->route('courses.show', $this->course->slug);
            }

            if (!$this->course->submission_enabled) {
                session()->flash('error', 'Tugas akhir belum diaktifkan untuk course ini.');
                return redirect()->route('classroom.show', $this->course->slug);
            }

            $this->showSubmission = true;
            $this->activeLesson = null;

            // Still load progress for sidebar
            if ($userId) {
                $this->progress = LessonProgress::where('user_id', $userId)
                    ->whereIn('lesson_id', $this->course->lessons->pluck('id'))
                    ->pluck('is_completed', 'lesson_id')
                    ->toArray();
            }
            return;
        }

        // Check if viewing Post-Test page
        if ($lesson === 'post-test') {
            if (!$this->isEnrolled) {
                session()->flash('error', 'Anda harus bergabung ke course ini untuk mengakses Post-Test.');
                return redirect()->route('courses.show', $this->course->slug);
            }

            $this->postTest = $this->course->postTest;
            if (!$this->postTest || !$this->postTest->is_active) {
                session()->flash('error', 'Post-Test belum tersedia untuk course ini.');
                return redirect()->route('classroom.show', $this->course->slug);
            }

            // Check if all lessons are completed (except for admin/instructor)
            if ($userId && !$user->hasRole(['admin', 'instructor'])) {
                $totalLessons = $this->course->lessons->count();
                $this->progress = LessonProgress::where('user_id', $userId)
                    ->whereIn('lesson_id', $this->course->lessons->pluck('id'))
                    ->pluck('is_completed', 'lesson_id')
                    ->toArray();
                $completedLessons = count(array_filter($this->progress));

                if ($completedLessons < $totalLessons) {
                    session()->flash('error', 'Selesaikan semua materi terlebih dahulu untuk mengakses Post-Test.');
                    return redirect()->route('classroom.show', $this->course->slug);
                }
            }

            $this->showPostTest = true;
            $this->activeLesson = null;

            // Still load progress for sidebar
            if ($userId) {
                $this->progress = LessonProgress::where('user_id', $userId)
                    ->whereIn('lesson_id', $this->course->lessons->pluck('id'))
                    ->pluck('is_completed', 'lesson_id')
                    ->toArray();
            }
            return;
        }

        // Check if viewing Pre-Test page
        if ($lesson === 'pre-test') {
            if (!$this->isEnrolled) {
                session()->flash('error', 'Anda harus bergabung ke course ini untuk mengakses Pre-Test.');
                return redirect()->route('courses.show', $this->course->slug);
            }

            $this->preTest = $this->course->preTest;
            if (!$this->preTest || !$this->preTest->is_active) {
                session()->flash('error', 'Pre-Test belum tersedia untuk course ini.');
                return redirect()->route('classroom.show', $this->course->slug);
            }

            $this->showPreTest = true;
            $this->activeLesson = null;

            // Still load progress for sidebar
            if ($userId) {
                $this->progress = LessonProgress::where('user_id', $userId)
                    ->whereIn('lesson_id', $this->course->lessons->pluck('id'))
                    ->pluck('is_completed', 'lesson_id')
                    ->toArray();
            }
            return;
        }

        // Determine active lesson
        if ($lesson) {
            $this->activeLesson = $this->course->lessons()->where('slug', $lesson)->firstOrFail();

            // Check if lesson is accessible (sequential learning)
            if ($userId && $this->isEnrolled) {
                // Load progress first
                $this->progress = LessonProgress::where('user_id', $userId)
                    ->whereIn('lesson_id', $this->course->lessons->pluck('id'))
                    ->pluck('is_completed', 'lesson_id')
                    ->toArray();

                $allLessons = Lesson::whereHas('module', function ($q) {
                    $q->where('course_id', $this->course->id);
                })
                    ->with('module')
                    ->get()
                    ->sortBy([['module.order', 'asc'], ['order', 'asc']])
                    ->values();

                if (!$this->isLessonAccessible($this->activeLesson, $allLessons, $this->progress)) {
                    // Check if the block is due to pre-test not completed
                    if (!$this->hasCompletedPreTest) {
                        session()->flash('error', 'Selesaikan Pre-Test terlebih dahulu untuk membuka materi.');
                        return redirect()->route('classroom.show', [$this->course->slug, 'pre-test']);
                    }

                    session()->flash('error', 'Selesaikan materi sebelumnya terlebih dahulu untuk membuka materi ini.');

                    // Redirect to first accessible lesson
                    $firstAccessibleLesson = null;
                    foreach ($allLessons as $l) {
                        if ($this->isLessonAccessible($l, $allLessons, $this->progress)) {
                            $firstAccessibleLesson = $l;
                        } else {
                            break;
                        }
                    }

                    if ($firstAccessibleLesson) {
                        return redirect()->route('classroom.show', [$this->course->slug, $firstAccessibleLesson->slug]);
                    } else {
                        return redirect()->route('classroom.show', $this->course->slug);
                    }
                }
            }
        } else {
            // If pre-test exists and not completed, redirect to pre-test
            if (!$this->hasCompletedPreTest && $this->isEnrolled && !$this->isPreviewMode) {
                $coursePreTest = $this->course->preTest;
                if ($coursePreTest && $coursePreTest->is_active) {
                    $this->showPreTest = true;
                    $this->preTest = $coursePreTest;
                    $this->activeLesson = null;

                    // Load progress for sidebar
                    if ($userId) {
                        $this->progress = LessonProgress::where('user_id', $userId)
                            ->whereIn('lesson_id', $this->course->lessons->pluck('id'))
                            ->pluck('is_completed', 'lesson_id')
                            ->toArray();
                    }
                    return;
                }
            }

            // Default to first lesson of first module
            $firstModule = $this->course->modules()->orderBy('order')->first();
            if ($firstModule) {
                $this->activeLesson = $firstModule->lessons()->orderBy('order')->first();
            }
        }

        // Access Control Logic
        if (!$this->isEnrolled) {
            // If strictly not enrolled, check if active lesson allows preview
            if ($this->activeLesson && !$this->activeLesson->is_preview) {
                session()->flash('error', 'Anda harus bergabung ke course ini untuk mengakses materi ini.');
                return redirect()->route('courses.show', $this->course->slug);
            }
            // If it is a preview, allow access but maybe show a banner?
        }

        // Load progress for this user and course (only if enrolled or maybe guest progress?)
        // For now, only load progress if logged in.
        if ($userId) {
            $this->progress = LessonProgress::where('user_id', $userId)
                ->whereIn('lesson_id', $this->course->lessons->pluck('id'))
                ->pluck('is_completed', 'lesson_id')
                ->toArray();
        }

        // Check if current lesson is a quiz and if user has passed it
        $this->loadQuizStatus();
    }

    public function loadQuizStatus()
    {
        $this->quizPassed = false;

        if ($this->activeLesson && $this->activeLesson->type === 'quiz') {
            $passingAttempt = QuizAttempt::where('user_id', auth()->id())
                ->where('lesson_id', $this->activeLesson->id)
                ->where('passed', true)
                ->exists();

            $this->quizPassed = $passingAttempt;
        }
    }

    #[On('quiz-submitted')]
    public function onQuizSubmitted()
    {
        // Refresh quiz passed status
        $this->loadQuizStatus();

        // Refresh progress (quiz may have marked lesson as complete)
        $userId = auth()->id();
        if ($userId) {
            $this->progress = LessonProgress::where('user_id', $userId)
                ->whereIn('lesson_id', $this->course->lessons->pluck('id'))
                ->pluck('is_completed', 'lesson_id')
                ->toArray();
        }
    }

    public function toggleComplete()
    {
        if (!$this->activeLesson)
            return;

        // Admin/Instructor preview mode — don't track progress
        if ($this->isPreviewMode) {
            session()->flash('info', 'Mode preview: progress tidak dicatat.');
            return;
        }

        $userId = auth()->id();
        $lessonId = $this->activeLesson->id;

        // Verify enrollment before tracking
        $isEnrolled = \App\Models\Enrollment::where('user_id', $userId)
            ->where('course_id', $this->course->id)
            ->exists();

        if (!$isEnrolled) {
            // Do not track progress for previews if not enrolled
            return;
        }

        // For quiz lessons, check if user has passed
        if ($this->activeLesson->type === 'quiz') {
            $hasPassed = QuizAttempt::where('user_id', $userId)
                ->where('lesson_id', $lessonId)
                ->where('passed', true)
                ->exists();

            if (!$hasPassed) {
                session()->flash('error', 'Anda harus lulus quiz ini terlebih dahulu sebelum bisa menyelesaikan materi.');
                return;
            }
        }

        if (isset($this->progress[$lessonId]) && $this->progress[$lessonId]) {
            // Mark incomplete
            LessonProgress::where('user_id', $userId)->where('lesson_id', $lessonId)->delete();
            unset($this->progress[$lessonId]);
        } else {
            // Mark complete
            LessonProgress::updateOrCreate(
                ['user_id' => $userId, 'lesson_id' => $lessonId],
                ['is_completed' => true, 'completed_at' => now()]
            );
            $this->progress[$lessonId] = true;

            // Award points for lesson completion
            app(\App\Services\PointService::class)->awardLessonComplete($userId, $lessonId);

            // Check for course completion
            $this->checkCourseCompletion();

            // Optional: Auto redirect to next lesson?
        }
    }

    public function checkCourseCompletion()
    {
        $certService = app(\App\Services\CertificateService::class);
        $userId = auth()->id();

        if ($certService->hasCompletedCourse($userId, $this->course->id)) {
            // Generate or retrieve certificate
            $certificate = $certService->issueCertificateIfCompleted($userId, $this->course->id);

            if ($certificate) {
                $this->certificateData = [
                    'code' => $certificate->certificate_code,
                    'uuid' => $certificate->uuid,
                    'issued_at' => $certificate->issued_at->format('d F Y'),
                    'download_url' => route('certificate.show', $certificate->uuid),
                ];
                $this->showCompletionModal = true;
            }
        }
    }

    public function closeCompletionModal()
    {
        $this->showCompletionModal = false;
        // Opsional: redirect ke halaman course completed?
        // return redirect()->route('course.completed', $this->course->slug);
    }

    public function getPreviousLessonProperty()
    {
        if (!$this->activeLesson)
            return null;

        $allLessons = $this->course->lessons()
            ->orderBy('course_modules.order')
            ->orderBy('lessons.order')
            ->select('lessons.*')
            ->get();

        $currentIndex = $allLessons->search(function ($lesson) {
            return $lesson->id === $this->activeLesson->id;
        });

        if ($currentIndex === false || $currentIndex === 0) {
            return null;
        }

        return $allLessons[$currentIndex - 1];
    }

    public function getNextLessonProperty()
    {
        if (!$this->activeLesson)
            return null;

        $allLessons = $this->course->lessons()
            ->orderBy('course_modules.order')
            ->orderBy('lessons.order')
            ->select('lessons.*')
            ->get();

        $currentIndex = $allLessons->search(function ($lesson) {
            return $lesson->id === $this->activeLesson->id;
        });

        if ($currentIndex === false || $currentIndex === $allLessons->count() - 1) {
            return null;
        }

        return $allLessons[$currentIndex + 1];
    }

    /**
     * Check if a lesson is accessible (sequential learning)
     */
    public function isLessonAccessible($lesson, $allLessons, $progress)
    {
        // Admin/Instructor can access all lessons
        if ($this->isPreviewMode) {
            return true;
        }

        // Not enrolled users can only access preview lessons
        if (!$this->isEnrolled) {
            return $lesson->is_preview ?? false;
        }

        // Pre-test must be completed before accessing any lesson
        if (!$this->hasCompletedPreTest) {
            return false;
        }

        // Find lesson index in sequential order
        $currentIndex = $allLessons->search(function ($l) use ($lesson) {
            return $l->id === $lesson->id;
        });

        if ($currentIndex === false || $currentIndex === 0) {
            // First lesson is always accessible
            return true;
        }

        // Check if previous lesson is completed
        $previousLesson = $allLessons[$currentIndex - 1];
        return isset($progress[$previousLesson->id]) && $progress[$previousLesson->id];
    }

    #[Layout('layouts.classroom')]
    public function render()
    {
        // Get all lessons in order for accessibility checking
        $allLessons = Lesson::whereHas('module', function ($q) {
            $q->where('course_id', $this->course->id);
        })
            ->with('module')
            ->get()
            ->sortBy([['module.order', 'asc'], ['order', 'asc']])
            ->values();

        return view('livewire.classroom.show', [
            'previousLesson' => $this->previousLesson,
            'nextLesson' => $this->nextLesson,
            'allLessons' => $allLessons,
        ]);
    }
}
