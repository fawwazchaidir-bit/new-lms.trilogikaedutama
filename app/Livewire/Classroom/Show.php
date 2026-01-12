<?php

namespace App\Livewire\Classroom;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonProgress;
use Livewire\Component;
use Livewire\Attributes\Layout;

class Show extends Component
{
    public Course $course;
    public ?Lesson $activeLesson = null;
    public $progress = [];
    public bool $isEnrolled = false;

    public function mount(Course $course, $lesson = null)
    {
        $this->course = $course;
        $userId = auth()->id();

        // Check if already enrolled
        $this->isEnrolled = \App\Models\Enrollment::where('user_id', $userId)
            ->where('course_id', $this->course->id)
            ->exists();

        // Determine active lesson
        if ($lesson) {
            $this->activeLesson = $this->course->lessons()->where('slug', $lesson)->firstOrFail();
        } else {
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
    }

    public function toggleComplete()
    {
        if (!$this->activeLesson) return;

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
            
            // Optional: Auto redirect to next lesson?
        }
    }

    #[Layout('layouts.classroom')] 
    public function render()
    {
        return view('livewire.classroom.show');
    }
}
