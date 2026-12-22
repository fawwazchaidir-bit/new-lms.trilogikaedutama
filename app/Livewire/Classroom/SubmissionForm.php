<?php

namespace App\Livewire\Classroom;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Submission;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SubmissionForm extends Component
{
    use WithFileUploads;

    public Course $course;
    public ?Submission $submission = null;
    public $file;
    public string $notes = '';
    public bool $showForm = false;

    /**
     * Whitelist ekstensi file tugas akhir (C1: cegah upload .php/.html/.svg).
     */
    private const ALLOWED_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip', 'rar', 'jpg', 'jpeg', 'png'];

    protected $rules = [
        'file' => 'required|file|max:10240|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,zip,rar,jpg,jpeg,png', // 10MB max
        'notes' => 'nullable|string|max:2000',
    ];

    protected $messages = [
        'file.required' => 'File tugas wajib diupload.',
        'file.file' => 'File tidak valid.',
        'file.max' => 'Ukuran file maksimal 10MB.',
        'file.mimes' => 'Tipe file tidak diizinkan. Gunakan PDF, Word, Excel, PowerPoint, ZIP/RAR, atau gambar (JPG/PNG).',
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

        abort_unless($this->course->submission_enabled, 403);

        // Hanya siswa yang terdaftar (aktif/selesai) yang boleh mengumpulkan tugas
        // (E17: lewat scope yang sama dengan titik akses lain, jadi masa akses yang habis ikut menolak.)
        abort_unless(
            Enrollment::where('user_id', $userId)
                ->where('course_id', $this->course->id)
                ->grantsAccess()
                ->exists(),
            403
        );

        // Ekstensi ditentukan dari MIME hasil deteksi (bukan nama file dari client),
        // lalu dicocokkan sekali lagi dengan whitelist.
        $ext = strtolower((string) $this->file->extension());
        abort_unless(in_array($ext, self::ALLOWED_EXTENSIONS, true), 422, 'Tipe file tidak diizinkan.');

        // Ambil ulang dari DB (tab usang): status & path file lama harus yang terbaru
        $this->submission = $this->course->getSubmissionForUser($userId);
        if ($this->submission && $this->submission->status === 'graded') {
            $this->addError('file', 'Tugas Anda sudah dinilai dan tidak dapat dikumpulkan ulang.');
            return;
        }

        $isLate = $this->course->isSubmissionExpiredForUser($userId);

        // Store the file
        $originalName = $this->file->getClientOriginalName();
        // Disk 'local' = storage/app/private -> tidak bisa diakses via URL publik
        $path = $this->file->storeAs('submissions/' . $this->course->id, Str::uuid() . '.' . $ext, 'local');

        // Simpan path lama; file lama baru dihapus SETELAH database berhasil diperbarui
        $oldPath = ($this->submission && $this->submission->file_path) ? $this->submission->file_path : null;

        // Create or update submission
        try {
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
        } catch (\Throwable $e) {
            // Database gagal: buang file baru, biarkan file lama tetap utuh
            Storage::disk('local')->delete($path);
            throw $e;
        }

        // Database sudah menunjuk file baru -> aman menghapus file lama
        if ($oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
            Storage::disk('public')->delete($oldPath); // file lama sebelum perbaikan C1
        }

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
