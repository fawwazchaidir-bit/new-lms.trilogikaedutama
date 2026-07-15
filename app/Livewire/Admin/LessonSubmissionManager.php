<?php

namespace App\Livewire\Admin;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonTaskSubmission;
use App\Models\CourseModule;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\Storage;

class LessonSubmissionManager extends Component
{
    use WithPagination;

    public Course $course;
    public $lessons = [];
    public $selectedLessonId = null;
    public string $statusFilter = 'all';
    public string $search = '';

    // Grading Modal
    public bool $showGradingModal = false;
    public ?int $gradingSubmissionId = null;
    public ?float $gradingScore = null;
    public string $gradingFeedback = '';

    protected $queryString = [
        'selectedLessonId' => ['except' => ''],
        'statusFilter' => ['except' => 'all'],
        'search' => ['except' => ''],
    ];

    public function mount(Course $course)
    {
        $this->course = $course;
        
        $moduleIds = CourseModule::where('course_id', $this->course->id)->pluck('id');
        $this->lessons = Lesson::whereIn('module_id', $moduleIds)
            ->where('type', 'task')
            ->get();

        if (request()->has('selectedLessonId')) {
            $this->selectedLessonId = request('selectedLessonId');
        } else {
            $this->selectedLessonId = $this->lessons->first()?->id;
        }
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingStatusFilter()
    {
        $this->resetPage();
    }

    public function updatingSelectedLessonId()
    {
        $this->resetPage();
    }

    public function openGradingModal($submissionId)
    {
        $submission = LessonTaskSubmission::find($submissionId);
        if (!$submission) return;

        $this->gradingSubmissionId = $submission->id;
        $this->gradingScore = $submission->score;
        $this->gradingFeedback = $submission->feedback ?? '';
        $this->showGradingModal = true;
    }

    public function closeGradingModal()
    {
        $this->showGradingModal = false;
        $this->gradingSubmissionId = null;
        $this->gradingScore = null;
        $this->gradingFeedback = '';
    }

    public function saveGrading()
    {
        $this->validate([
            'gradingScore' => 'required|numeric|min:0|max:100',
            'gradingFeedback' => 'nullable|string|max:5000',
        ], [
            'gradingScore.required' => 'Nilai wajib diisi.',
            'gradingScore.numeric' => 'Nilai harus berupa angka.',
            'gradingScore.min' => 'Nilai minimal 0.',
            'gradingScore.max' => 'Nilai maksimal 100.',
        ]);

        $submission = LessonTaskSubmission::find($this->gradingSubmissionId);
        if (!$submission) {
            session()->flash('error', 'Submission tidak ditemukan.');
            return;
        }

        $submission->update([
            'score' => $this->gradingScore,
            'feedback' => $this->gradingFeedback,
            'status' => 'graded',
            'graded_at' => now(),
            'graded_by' => auth()->id(),
        ]);

        $this->closeGradingModal();
        session()->flash('success', 'Penilaian tugas berhasil disimpan.');
    }

    public function downloadFile($submissionId)
    {
        $submission = LessonTaskSubmission::find($submissionId);
        if (!$submission) {
            session()->flash('error', 'Berkas tidak ditemukan.');
            return;
        }

        if (Storage::disk('local')->exists($submission->file_path)) {
            return Storage::disk('local')->download($submission->file_path, $submission->file_name);
        }

        if (Storage::disk('public')->exists($submission->file_path)) {
            return Storage::disk('public')->download($submission->file_path, $submission->file_name);
        }

        session()->flash('error', 'Berkas fisik tidak ditemukan di server.');
        return;
    }

    public function render()
    {
        $submissions = LessonTaskSubmission::query()
            ->when($this->selectedLessonId, function ($query) {
                $query->where('lesson_id', $this->selectedLessonId);
            }, function ($query) {
                // If no lesson is selected, query using all task lesson IDs under this course
                $moduleIds = CourseModule::where('course_id', $this->course->id)->pluck('id');
                $taskLessonIds = Lesson::whereIn('module_id', $moduleIds)->where('type', 'task')->pluck('id');
                $query->whereIn('lesson_id', $taskLessonIds);
            })
            ->when($this->statusFilter !== 'all', function ($query) {
                $query->where('status', $this->statusFilter);
            })
            ->when($this->search, function ($query) {
                $query->whereHas('user', function ($q) {
                    $q->where('name', 'like', '%' . $this->search . '%')
                      ->orWhere('email', 'like', '%' . $this->search . '%');
                });
            })
            ->with(['user', 'lesson'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return view('livewire.admin.lesson-submission-manager', [
            'submissions' => $submissions
        ]);
    }
}
