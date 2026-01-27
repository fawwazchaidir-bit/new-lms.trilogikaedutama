<?php

namespace App\Livewire\Admin;

use App\Models\Course;
use App\Models\CourseGrade;
use App\Services\GradingService;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;

class CourseGradeViewer extends Component
{
    use WithPagination;
    
    public Course $course;
    public string $search = '';
    public string $gradeFilter = 'all';
    
    protected GradingService $gradingService;
    
    public function boot(GradingService $gradingService)
    {
        $this->gradingService = $gradingService;
    }
    
    public function mount(Course $course)
    {
        $this->course = $course;
    }
    
    public function updatingSearch()
    {
        $this->resetPage();
    }
    
    public function updatingGradeFilter()
    {
        $this->resetPage();
    }
    
    public function recalculateAll()
    {
        $count = $this->gradingService->recalculateCourseGrades($this->course->id);
        session()->flash('success', "Nilai berhasil dihitung ulang untuk {$count} peserta.");
    }
    
    public function recalculateOne($userId)
    {
        $this->gradingService->updateCourseGrade($userId, $this->course->id);
        session()->flash('success', 'Nilai berhasil dihitung ulang.');
    }
    
    #[Layout('layouts.admin')]
    public function render()
    {
        $query = CourseGrade::where('course_id', $this->course->id)
            ->with('user');
        
        if ($this->search) {
            $query->whereHas('user', function ($q) {
                $q->where('name', 'like', '%' . $this->search . '%')
                  ->orWhere('email', 'like', '%' . $this->search . '%');
            });
        }
        
        if ($this->gradeFilter !== 'all') {
            if ($this->gradeFilter === 'passed') {
                $query->where('passed', true);
            } elseif ($this->gradeFilter === 'failed') {
                $query->where('passed', false);
            } else {
                $query->where('grade', $this->gradeFilter);
            }
        }
        
        $grades = $query->orderBy('final_score', 'desc')->paginate(20);
        
        // Statistics
        $stats = [
            'total' => CourseGrade::where('course_id', $this->course->id)->count(),
            'passed' => CourseGrade::where('course_id', $this->course->id)->where('passed', true)->count(),
            'failed' => CourseGrade::where('course_id', $this->course->id)->where('passed', false)->count(),
            'avg_score' => CourseGrade::where('course_id', $this->course->id)->avg('final_score') ?? 0,
        ];
        
        return view('livewire.admin.course-grade-viewer', [
            'grades' => $grades,
            'stats' => $stats,
        ]);
    }
}
