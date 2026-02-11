<?php

namespace App\Livewire\Classroom;

use App\Models\Course;
use App\Models\Submission;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Storage;

class SubmissionForm extends Component
{
    use WithFileUploads;

    public Course $course;
    public ?Submission $submission = null;
    public $file;
    public string $notes = '';
    public bool $showForm = false;

    protected $rules = [
        'file' => 'required|file|max:10240', // 10MB max
        'notes' => 'nullable|string|max:2000',
    ];

    protected $messages = [
        'file.required' => 'File tugas wajib diupload.',
        'file.file' => 'File tidak valid.',
        'file.max' => 'Ukuran file maksimal 10MB.',
    ];

    public function mount(Course $course)
    {
        $this->course = $course;
        $this->loadSubmission();
    }

    public function loadSubmission()
    {
        $this->submission = $this->course->getSubmissionForUser(auth()->id());
    }

    public function toggleForm()
    {
        $this->showForm = !$this->showForm;
        $this->resetValidation();
        $this->file = null;
        $this->notes = '';
    }

    public function submit()
    {
        $this->validate();

        $userId = auth()->id();
        $isLate = $this->course->isSubmissionExpiredForUser($userId);

        // Store the file
        $originalName = $this->file->getClientOriginalName();
        $path = $this->file->store('submissions/' . $this->course->id, 'public');

        // Delete old file if exists (since we only keep one submission)
        if ($this->submission && $this->submission->file_path) {
            Storage::disk('public')->delete($this->submission->file_path);
        }

        // Create or update submission
        $this->submission = Submission::updateOrCreate(
            [
                'user_id' => $userId,
                'course_id' => $this->course->id,
            ],
            [
                'file_path' => $path,
                'file_name' => $originalName,
                'file_type' => $this->file->getMimeType(),
                'file_size' => $this->file->getSize(),
                'notes' => $this->notes,
                'status' => 'pending', // Reset status on resubmit
                'is_late' => $isLate,
                'score' => null, // Reset score on resubmit
                'feedback' => null,
                'graded_at' => null,
                'graded_by' => null,
            ]
        );

        $this->showForm = false;
        $this->file = null;
        $this->notes = '';

        // Notify instructor about new submission
        try {
            $instructor = $this->course->instructor;
            if ($instructor) {
                $this->submission->load(['user', 'course']);
                $instructor->notify(new \App\Notifications\InstructorNewSubmissionNotification($this->submission));
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send instructor submission notification: ' . $e->getMessage());
        }

        session()->flash('success', 'Tugas akhir berhasil dikumpulkan' . ($isLate ? ' (terlambat)' : '') . '!');
    }

    public function render()
    {
        return view('livewire.classroom.submission-form');
    }
}
