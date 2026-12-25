<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\MengotorisasiKursus;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\PostTestAttempt;
use App\Services\GradingService;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;

class CourseGradeViewer extends Component
{
    use WithPagination;
    use MengotorisasiKursus;
    
    #[Locked]
    public Course $course;
    public string $search = '';
    public string $gradeFilter = 'all';
    
    protected GradingService $gradingService;
    
    public function boot(GradingService $gradingService)
    {
        $this->gradingService = $gradingService;
    }
    
    /**
     * L-13a: nilai + skor per UK peserta adalah data asesmen: Gate `kursus.nilai-peserta` (admin, atau instruktur pemilik yang
     * masih berperan instruktur). Sebelumnya hanya dicek di mount(), sehingga pemegang snapshot orang lain atau pemilik lama
     * masih bisa memanggil recalculateAll()/recalculateOne() lewat /livewire/update. Kini dicek di setiap permintaan.
     */
    protected function gateKursus(): string
    {
        return 'kursus.nilai-peserta';
    }

    public function mount(Course $course)
    {
        $this->course = $course;
        $this->otorisasiKursus();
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
        $report = $this->gradingService->recalculateCourseGradesReport($this->course->id);
        session()->flash('success', "Nilai berhasil dihitung ulang untuk {$report['updated']} peserta."
            .($report['skipped'] > 0 ? " {$report['skipped']} peserta yang sudah punya sertifikat dilewati: predikat mereka tidak diubah." : ''));
    }
    
    public function recalculateOne($userId)
    {
        // Hanya peserta yang terdaftar di kursus ini
        if (!$this->course->enrollments()->where('user_id', (int) $userId)->exists()) {
            session()->flash('error', 'Peserta tidak terdaftar di kursus ini.');
            return;
        }

        // E12: peserta bersertifikat tidak dihitung ulang (predikat di baris nilainya dipakai sertifikat yang sudah terbit).
        if (\App\Models\Certificate::where('course_id', $this->course->id)->where('user_id', (int) $userId)->exists()) {
            session()->flash('error', 'Peserta ini sudah punya sertifikat: nilai dan predikatnya tidak dihitung ulang.');
            return;
        }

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
            } elseif ($this->gradeFilter === 'legacy') {
                // Predikat sebelum E12 (nama-namanya hanya ada di model CourseGrade).
                $query->whereIn('grade', CourseGrade::legacyGrades());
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
        
        // Skor per UK dari percobaan Post-Test terbaik tiap peserta (satu query agregat)
        $moduleScores = [];
        $postTest = $this->course->postTest;
        if ($postTest) {
            $bestAttemptByUser = PostTestAttempt::where('post_test_id', $postTest->id)
                ->whereIn('user_id', $grades->pluck('user_id'))
                ->whereNotNull('completed_at')
                ->orderByDesc('score')->orderByDesc('id')
                ->get(['id', 'user_id'])
                ->unique('user_id')
                ->pluck('id', 'user_id');

            $byAttempt = PostTestAttempt::moduleScoresFor($bestAttemptByUser->values()->all());
            foreach ($bestAttemptByUser as $userId => $attemptId) {
                $rows = $byAttempt[$attemptId] ?? [];
                if (count($rows) === 1 && $rows[0]['module_id'] === 0) {
                    $rows = [];
                }
                $moduleScores[$userId] = $rows;
            }
        }

        return view('livewire.admin.course-grade-viewer', [
            'moduleScores' => $moduleScores,
            'grades' => $grades,
            'stats' => $stats,
            'preTestScores' => $preTestScores,
            'hasPreTest' => (bool) $preTest,
        ]);
    }
}
