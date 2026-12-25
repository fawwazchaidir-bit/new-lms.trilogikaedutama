<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\MengotorisasiKursus;
use App\Models\Course;
use App\Models\Submission;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;

class SubmissionManager extends Component
{
    use WithPagination;
    use MengotorisasiKursus;

    #[Locked] public Course $course;
    public string $statusFilter = 'all';
    public string $search = '';

    // Grading Modal
    public bool $showGradingModal = false;
    #[Locked] public ?int $gradingSubmissionId = null;
    public ?float $gradingScore = null;
    public string $gradingFeedback = '';
    public string $gradingStatus = 'graded';

    /** L-13a: menilai tugas akhir = Gate `kursus.nilai-peserta` (admin, atau instruktur pemilik yang masih berperan instruktur). */
    protected function gateKursus(): string
    {
        return 'kursus.nilai-peserta';
    }

    public function mount(Course $course)
    {
        $this->course = $course;

        // Dicek ulang di setiap request lanjutan oleh trait MengotorisasiKursus, bukan hanya saat halaman dimuat.
        $this->otorisasiKursus();
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingStatusFilter()
    {
        $this->resetPage();
    }

    public function openGradingModal($submissionId)
    {
        $submission = Submission::where('course_id', $this->course->id)->find($submissionId);
        if (!$submission) return;

        $this->gradingSubmissionId = $submission->id;
        $this->gradingScore = $submission->score;
        $this->gradingFeedback = $submission->feedback ?? '';
        $this->gradingStatus = $submission->status === 'pending' ? 'graded' : $submission->status;
        $this->showGradingModal = true;
    }

    public function closeGradingModal()
    {
        $this->showGradingModal = false;
        $this->gradingSubmissionId = null;
        $this->gradingScore = null;
        $this->gradingFeedback = '';
        $this->gradingStatus = 'graded';
    }

    public function saveGrading()
    {
        $this->validate([
            'gradingScore' => 'nullable|numeric|min:0|max:100',
            'gradingFeedback' => 'nullable|string|max:5000',
            'gradingStatus' => 'required|in:graded,revision',
        ]);

        $submission = Submission::where('course_id', $this->course->id)->find($this->gradingSubmissionId);
        if (!$submission) {
            session()->flash('error', 'Submission tidak ditemukan.');
            return;
        }

        $submission->update([
            'score' => $this->gradingScore,
            'feedback' => $this->gradingFeedback,
            'status' => $this->gradingStatus,
            'graded_at' => now(),
            'graded_by' => auth()->id(),
        ]);

        // Send Notification
        try {
            $submission->user->notify(new \App\Notifications\AssignmentGradedNotification($submission));
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send grading notification: ' . $e->getMessage());
        }

        $this->closeGradingModal();
        session()->flash('success', 'Grading berhasil disimpan.');
    }

    public function downloadFile($submissionId)
    {
        $submission = Submission::where('course_id', $this->course->id)->find($submissionId);
        if (!$submission) {
            session()->flash('error', 'Submission tidak ditemukan.');
            return;
        }

        return redirect()->route('submission.download', $submission);
    }

    #[Layout('layouts.admin')]
    public function render()
    {
        $query = Submission::where('course_id', $this->course->id)
            ->with(['user', 'grader']);

        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->search) {
            $query->whereHas('user', function ($q) {
                $q->where('name', 'like', '%' . $this->search . '%')
                  ->orWhere('email', 'like', '%' . $this->search . '%');
            });
        }

        $submissions = $query->latest()->paginate(15);

        return view('livewire.admin.submission-manager', [
            'submissions' => $submissions,
        ]);
    }
}
