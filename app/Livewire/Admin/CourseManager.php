<?php

namespace App\Livewire\Admin;

use App\Models\Category;
use App\Models\Course;
use App\Support\ProgramFlyerCopies;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use App\Support\PublicDiskCleanup;

class CourseManager extends Component
{
    use WithPagination, WithFileUploads;

    // Search & Filter
    public $search = '';
    public $statusFilter = '';

    // Form Fields
    // Penentu baris yang disimpan dan berkas pratinjau dipilih server (edit/resetInputFields), bukan browser. Properti publik
    // Livewire bisa ditulis klien lewat payload, jadi keduanya #[Locked] dan store() tidak mempercayainya: kursus dan jalur
    // berkas lama selalu dibaca ulang dari database (lihat courseUnderEdit()).
    #[Locked]
    public $courseId;
    public $title = '';
    public $category_id = '';
    public $instructor_id = '';
    public $description = '';
    public $long_description = '';
    public $key_takeaways = [];
    public $new_takeaway = '';
    public $price = '';
    public $status = 'draft';
    public $submission_validity_days = 30;
    public $thumbnail;
    #[Locked]
    public $existingThumbnail = '';

    // Submission settings
    public $submission_enabled = false;
    public $submission_deadline = '';
    public $submission_instructions = '';
    public $bnsp_certification_link = '';

    // Modal State
    public $isOpen = false;
    public $showStudentsModal = false;
    public $selectedCourseStudents = [];
    public $selectedCourseTitle = '';

    protected $rules = [
        'title' => 'required|min:3|max:255',
        'category_id' => 'required|exists:categories,id',
        'description' => 'required|min:10',
        'long_description' => 'nullable|string',
        'key_takeaways' => 'nullable|array',
        'key_takeaways.*' => 'nullable|string',
        'price' => 'required|numeric|min:0',
        'status' => 'required|in:draft,published',
        'submission_validity_days' => 'nullable|integer|min:1',
        'thumbnail' => 'nullable|image|max:2048',
        'submission_enabled' => 'boolean',
        'submission_deadline' => 'nullable|date',
        'submission_instructions' => 'nullable|string|max:5000',
        'bnsp_certification_link' => 'nullable|url|max:500',
    ];

    /**
     * Middleware role: pada rute hanya berjalan saat halaman dimuat, bukan di /livewire/update, dan snapshot Livewire
     * tidak kedaluwarsa serta tidak terikat pengguna. Peran dicek ulang di setiap permintaan lanjutan supaya mantan
     * instruktur atau pengguna lain yang memegang snapshot tidak bisa menyimpan (atau membuat) kursus.
     */
    public function hydrate(): void
    {
        abort_unless(Auth::user()?->hasAnyRole(['admin', 'instructor']), 403, 'Unauthorized action.');
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedStatusFilter()
    {
        $this->resetPage();
    }

    // Students Modal
    public function viewStudents($courseId)
    {
        $course = Course::with(['enrollments.user', 'modules.lessons'])->find($courseId);
        
        if (!$course) return;

        // Authorization
        if (!Auth::user()->hasRole('admin') && $course->instructor_id !== Auth::id()) {
            abort(403, 'Unauthorized action.');
        }

        $this->selectedCourseTitle = $course->title;
        $totalLessons = $course->lessons()->count();

        $this->selectedCourseStudents = $course->enrollments->map(function ($enrollment) use ($totalLessons) {
            $completedLessons = \App\Models\LessonProgress::where('user_id', $enrollment->user_id)
                ->whereIn('lesson_id', function($q) use ($enrollment) {
                    $q->select('id')->from('lessons')->whereIn('module_id', function($sq) use ($enrollment) {
                        $sq->select('id')->from('course_modules')->where('course_id', $enrollment->course_id);
                    });
                })
                ->where('is_completed', true)
                ->count();

            $progress = $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100) : 0;

            return [
                'name' => $enrollment->user->name,
                'email' => $enrollment->user->email,
                'joined_at' => $enrollment->enrolled_at->format('d M Y'),
                'progress' => $progress,
                'status' => $enrollment->status, // active, completed, etc.
                'avatar' => $enrollment->user->avatar ?? null
            ];
        });

        $this->showStudentsModal = true;
    }

    public function closeStudentsModal()
    {
        $this->showStudentsModal = false;
        $this->selectedCourseStudents = [];
        $this->selectedCourseTitle = '';
    }

    public function create()
    {
        $this->resetInputFields();
        $this->openModal();
    }

    public function openModal()
    {
        $this->isOpen = true;
        $this->resetValidation();
    }

    public function closeModal()
    {
        $this->isOpen = false;
    }

    private function resetInputFields()
    {
        $this->courseId = null;
        $this->title = '';
        $this->category_id = '';
        $this->instructor_id = Auth::user()->hasRole('admin') ? '' : Auth::id();
        $this->description = '';
        $this->long_description = '';
        $this->key_takeaways = [];
        $this->new_takeaway = '';
        $this->price = '';
        $this->status = 'draft';
        $this->submission_validity_days = 30;
        $this->thumbnail = null;
        $this->existingThumbnail = '';
        $this->submission_enabled = false;
        $this->submission_deadline = '';
        $this->submission_instructions = '';
        $this->bnsp_certification_link = '';
    }

    public function store()
    {
        // Urutan sengaja: otorisasi -> validasi -> simpan unggahan -> simpan data -> hapus berkas lama. Kursus yang diedit
        // dan jalur berkas lamanya dibaca dari database (bukan dari properti yang bisa diubah klien), dan tidak ada efek
        // samping (tulis berkas, hapus berkas, ubah data) sebelum otorisasi lolos.
        $course = $this->courseUnderEdit();

        // Custom validation for unique title
        $rules = $this->rules;
        if ($course) {
            $rules['title'] = 'required|min:3|max:255|unique:courses,title,' . $course->id;
        } else {
            $rules['title'] = 'required|min:3|max:255|unique:courses,title';
        }

        if (Auth::user()->hasRole('admin')) {
            $rules['instructor_id'] = 'required|exists:users,id';
        }

        $this->validate($rules);

        $oldThumbnail = $course?->thumbnail;
        $newThumbnail = $this->thumbnail ? ($this->thumbnail->store('thumbnails', 'public') ?: null) : null;

        try {
            $this->persist($course, $newThumbnail);
        } catch (\Throwable $e) {
            // Gagal menyimpan (mis. slug kembar): unggahan baru dibuang, berkas lama dibiarkan.
            PublicDiskCleanup::discardUnreferenced($newThumbnail, fn () => Course::where('thumbnail', $newThumbnail)->exists());

            throw $e;
        }

        // Baris sudah menunjuk berkas baru: berkas lama (dari baris database sebelum diperbarui) aman dihapus.
        PublicDiskCleanup::deleteReplaced($oldThumbnail, $newThumbnail);
    }

    /**
     * Kursus yang sedang diedit, dari baris database dan sudah diotorisasi (admin atau pemilik); null untuk kursus baru.
     * Nilai $courseId hanya dipakai sebagai kunci pencarian dan harus bilangan bulat: setelah ini semua keputusan
     * (otorisasi, aturan unique, berkas yang dihapus) memakai baris yang ditemukan, bukan nilai mentahnya.
     */
    private function courseUnderEdit(): ?Course
    {
        if (!$this->courseId) {
            return null;
        }

        $id = filter_var($this->courseId, FILTER_VALIDATE_INT);
        abort_if($id === false, 404);

        $course = Course::findOrFail($id);

        // Authorization Check
        if (!Auth::user()->hasRole('admin') && $course->instructor_id !== Auth::id()) {
            abort(403, 'Unauthorized action.');
        }

        return $course;
    }

    private function persist(?Course $course, ?string $newThumbnail): void
    {
        $data = [
            'title' => $this->title,
            'slug' => Str::slug($this->title),
            'category_id' => $this->category_id,
            'description' => $this->description,
            'long_description' => $this->long_description,
            'key_takeaways' => array_values(array_filter((array) $this->key_takeaways)),
            'price' => $this->price,
            'status' => $this->status,
            'submission_validity_days' => $this->submission_validity_days,
            'submission_enabled' => $this->submission_enabled,
            'submission_deadline' => $this->submission_deadline ?: null,
            'submission_instructions' => $this->submission_instructions,
            'bnsp_certification_link' => $this->bnsp_certification_link ?: null,
        ];

        if (!Auth::user()->hasRole('admin')) {
            if ($course) {
                // Pertahankan status asli jika instructor sedang update course
                $data['status'] = $course->status;
                // Harga kursus yang sudah terbit hanya boleh diubah admin; selama draf instruktur hanya mengusulkan.
                if ($course->status === 'published') {
                    $data['price'] = $course->price;
                }
            } else {
                // Paksa draft untuk course baru buatan instructor
                $data['status'] = 'draft';
            }
            $data['instructor_id'] = Auth::id();
        } else {
            $data['instructor_id'] = $this->instructor_id;
        }

        // Thumbnail: unggahan sudah disimpan di store(); berkas lama dihapus di sana, sesudah baris diperbarui.
        if ($newThumbnail) {
            $data['thumbnail'] = $newThumbnail;
        }

        if ($course) {
            $course->update($data);
            // Paket E (E20): salinan WebP thumbnail untuk halaman program, dibuat SESUDAH data tersimpan. Tidak pernah melempar.
            ProgramFlyerCopies::refresh($course);
            session()->flash('success', 'Course Updated Successfully.');
        } else {
            $created = Course::create($data);
            ProgramFlyerCopies::refresh($created);
            session()->flash('success', 'Course Created Successfully.');
        }

        $this->closeModal();
        $this->resetInputFields();
    }

    public function edit($id)
    {
        $course = Course::findOrFail($id);
        
        // Authorization Check
        if (!Auth::user()->hasRole('admin') && $course->instructor_id !== Auth::id()) {
            abort(403, 'Unauthorized action.');
        }

        $this->courseId = $course->id;
        $this->title = $course->title;
        $this->category_id = $course->category_id;
        $this->instructor_id = $course->instructor_id;
        $this->description = $course->description;
        $this->long_description = $course->long_description;
        $this->key_takeaways = is_array($course->key_takeaways) ? $course->key_takeaways : [];
        $this->price = $course->price;
        $this->status = $course->status;
        $this->submission_validity_days = $course->submission_validity_days;
        $this->existingThumbnail = $course->thumbnail;
        $this->thumbnail = null;
        $this->submission_enabled = $course->submission_enabled ?? false;
        $this->submission_deadline = $course->submission_deadline ? $course->submission_deadline->format('Y-m-d\TH:i') : '';
        $this->submission_instructions = $course->submission_instructions ?? '';
        $this->bnsp_certification_link = $course->bnsp_certification_link ?? '';

        $this->openModal();
    }

    public function delete($id)
    {
        $course = Course::find($id);
        
        if ($course) {
            // Authorization Check
            if (!Auth::user()->hasRole('admin') && $course->instructor_id !== Auth::id()) {
                abort(403, 'Unauthorized action.');
            }

            if ($course->thumbnail) {
                Storage::disk('public')->delete($course->thumbnail);
            }
            $course->delete();
            session()->flash('success', 'Course Deleted Successfully.');
        }
    }

    public function toggleStatus($id)
    {
        if (!Auth::user()->hasRole('admin')) {
            abort(403, 'Hanya Admin yang dapat mengubah status tayang kursus.');
        }

        $course = Course::find($id);
        
        if ($course) {
            $course->status = $course->status === 'published' ? 'draft' : 'published';
            $course->save();

            // Paket E (E20): kursus yang baru terbit mendapat salinan WebP thumbnail (kursus draf tidak diproses). Tidak pernah melempar.
            if ($course->status === 'published') {
                ProgramFlyerCopies::refresh($course);
            }

            session()->flash('success', 'Course status updated to ' . ucfirst($course->status) . '.');
        }
    }

    public function addTakeaway()
    {
        if (!empty(trim($this->new_takeaway))) {
            $this->key_takeaways[] = trim($this->new_takeaway);
            $this->new_takeaway = '';
        }
    }

    public function removeTakeaway($index)
    {
        if (isset($this->key_takeaways[$index])) {
            unset($this->key_takeaways[$index]);
            $this->key_takeaways = array_values($this->key_takeaways);
        }
    }

    public function render()
    {
        $query = Course::with('category', 'instructor')->withCount('enrollments');

        // Role-based filtering
        if (!Auth::user()->hasRole('admin')) {
            $query->where('instructor_id', Auth::id());
        }

        // Search filter
        if ($this->search) {
            $query->where('title', 'like', '%' . $this->search . '%');
        }

        // Status filter
        if ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        $courses = $query->latest()->paginate(10);
        $categories = Cache::remember('categories', 3600, fn() => Category::all());
        $instructors = Auth::user()->hasRole('admin') ? \App\Models\User::role(['admin', 'instructor'])->get() : collect();

        return view('livewire.admin.course-manager', [
            'courses' => $courses,
            'categories' => $categories,
            'instructors' => $instructors,
        ])->layout('layouts.admin');
    }
}
