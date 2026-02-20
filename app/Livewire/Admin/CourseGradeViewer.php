<?php

namespace App\Livewire\Admin;

use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\PostTestAttempt;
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
        
        // Fetch pre-test scores for all users in this page
        $preTest = $this->course->preTest;
        $preTestScores = [];
        if ($preTest) {
            $userIds = $grades->pluck('user_id')->toArray();
            $preTestScores = PostTestAttempt::where('post_test_id', $preTest->id)
                ->whereIn('user_id', $userIds)
                ->whereNotNull('completed_at')
                ->selectRaw('user_id, MAX(score) as best_score')
                ->groupBy('user_id')
                ->pluck('best_score', 'user_id')
                ->toArray();
        }
        
        // Statistics
        $stats = [
            'total' => CourseGrade::where('course_id', $this->course->id)->count(),
            'passed' => CourseGrade::where('course_id', $this->course->id)->where('passed', true)->count(),
            'failed' => CourseGrade::where('course_id', $this->course->id)->where('passed', false)->count(),
            'avg_score' => CourseGrade::where('course_id', $this->course->id)->avg('final_score') ?? 0,
        ];
        
        // Pre-test stats
        if ($preTest) {
            $allPreTestScores = PostTestAttempt::where('post_test_id', $preTest->id)
                ->whereNotNull('completed_at')
                ->selectRaw('user_id, MAX(score) as best_score')
                ->groupBy('user_id')
                ->pluck('best_score');
            
            $stats['avg_pretest'] = $allPreTestScores->count() > 0 ? round($allPreTestScores->avg(), 1) : null;
            $stats['pretest_count'] = $allPreTestScores->count();
            
            // Calculate avg gain for users who have both pre-test and post-test
            $allGrades = CourseGrade::where('course_id', $this->course->id)->get();
            $gains = [];
            foreach ($allGrades as $g) {
                $preScore = PostTestAttempt::where('post_test_id', $preTest->id)
                    ->where('user_id', $g->user_id)
                    ->whereNotNull('completed_at')
                    ->max('score');
                if ($preScore !== null && $g->post_test_score > 0) {
                    $gains[] = $g->post_test_score - $preScore;
                }
            }
            $stats['avg_gain'] = count($gains) > 0 ? round(array_sum($gains) / count($gains), 1) : null;
        }
        
        return view('livewire.admin.course-grade-viewer', [
            'grades' => $grades,
            'stats' => $stats,
            'preTestScores' => $preTestScores,
            'hasPreTest' => (bool) $preTest,
        ]);
    }
}
