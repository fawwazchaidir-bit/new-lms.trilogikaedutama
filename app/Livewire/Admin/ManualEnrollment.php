<?php

namespace App\Livewire\Admin;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ManualEnrollment extends Component
{
    use WithPagination;
    use RequiresAdmin;

    // Enrollment form
    public $searchUser = '';
    public $selectedUserId = null;
    public $selectedUserName = '';
    public $searchCourse = '';
    public $selectedCourseId = null;
    public $selectedCourseName = '';
    public $reason = '';
    /** Paket E (E17): batas akses (Y-m-d, akhir hari WIB). Kosong = tanpa batas. */
    public $expiresOn = '';

    // Edit batas akses di tabel (E17)
    public $editingExpiryId = null;
    public $editingExpiryDate = '';

    // Table filters
    public $search = '';
    public $searchCourseFilter = '';
    public $selectedCourseFilterId = null;
    public $selectedCourseFilterName = '';

    // Dropdown visibility
    public $showUserDropdown = false;
    public $showCourseDropdown = false;
    public $showCourseFilterDropdown = false;

    public function updatedSearchUser()
    {
        $this->showUserDropdown = strlen($this->searchUser) >= 2;
        $this->showCourseDropdown = false;
        $this->showCourseFilterDropdown = false;
        if (strlen($this->searchUser) < 2) {
            $this->selectedUserId = null;
            $this->selectedUserName = '';
        }
    }

    public function updatedSearchCourse()
    {
        $this->showCourseDropdown = strlen($this->searchCourse) >= 2;
        $this->showUserDropdown = false;
        $this->showCourseFilterDropdown = false;
    }

    public function updatedSearchCourseFilter()
    {
        $this->showCourseFilterDropdown = strlen($this->searchCourseFilter) >= 2;
        $this->showUserDropdown = false;
        $this->showCourseDropdown = false;
    }

    public function updatedSearch() { $this->resetPage(); }

    /**
     * Select a user from dropdown
     */
    public function selectUser($userId)
    {
        $user = User::find($userId);
        if ($user) {
            $this->selectedUserId = $user->id;
            $this->selectedUserName = $user->name . ' (' . $user->email . ')';
            $this->searchUser = $this->selectedUserName;
            $this->showUserDropdown = false;
            // Reset course selection when user changes
            $this->selectedCourseId = null;
            $this->selectedCourseName = '';
            $this->searchCourse = '';
        }
    }

    /**
     * Select a course from dropdown
     */
    public function selectCourse($courseId)
    {
        $course = Course::find($courseId);
        if ($course) {
            $this->selectedCourseId = $course->id;
            $this->selectedCourseName = $course->title;
            $this->searchCourse = $course->title;
            $this->showCourseDropdown = false;
        }
    }

    /**
     * Select course for table filter
     */
    public function selectCourseFilter($courseId)
    {
        $course = Course::find($courseId);
        if ($course) {
            $this->selectedCourseFilterId = $course->id;
            $this->selectedCourseFilterName = $course->title;
            $this->searchCourseFilter = $course->title;
            $this->showCourseFilterDropdown = false;
            $this->resetPage();
        }
    }

    /**
     * Clear selected user
     */
    public function clearUser()
    {
        $this->selectedUserId = null;
        $this->selectedUserName = '';
        $this->searchUser = '';
        $this->selectedCourseId = null;
        $this->selectedCourseName = '';
        $this->searchCourse = '';
    }

    /**
     * Clear selected course
     */
    public function clearCourse()
    {
        $this->selectedCourseId = null;
        $this->selectedCourseName = '';
        $this->searchCourse = '';
    }

    /**
     * Clear course filter
     */
    public function clearCourseFilter()
    {
        $this->selectedCourseFilterId = null;
        $this->selectedCourseFilterName = '';
        $this->searchCourseFilter = '';
        $this->resetPage();
    }

    /**
     * Enroll user to course
     */
    public function enroll()
    {
        $this->validate([
            'selectedUserId' => 'required|exists:users,id',
            'selectedCourseId' => 'required|exists:courses,id',
            'reason' => 'required|string|min:5|max:500',
            'expiresOn' => 'nullable|date_format:Y-m-d|after_or_equal:today',
        ], [
            'expiresOn.date_format' => 'Tanggal batas akses tidak valid.',
            'expiresOn.after_or_equal' => 'Batas akses tidak boleh sebelum hari ini.',
            'selectedUserId.required' => 'Pilih user terlebih dahulu.',
            'selectedCourseId.required' => 'Pilih kursus terlebih dahulu.',
            'reason.required' => 'Alasan enrollment wajib diisi.',
            'reason.min' => 'Alasan minimal 5 karakter.',
        ]);

        $user = User::find($this->selectedUserId);
        $course = Course::find($this->selectedCourseId);

        if (!$user || !$course) {
            session()->flash('error', 'User atau kursus tidak ditemukan.');
            return;
        }

        // Check if already enrolled
        $existing = Enrollment::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->first();

        // Yang sudah punya akses (active/completed) ditolak; yang 'cancelled' diaktifkan kembali.
        if ($existing && $existing->status !== 'cancelled') {
            session()->flash('error', "User {$user->name} sudah terdaftar di kursus {$course->title}."
                .($existing->isExpired() ? ' Masa aksesnya sudah habis: ubah batas aksesnya lewat kolom "Akses s.d." di tabel.' : ''));
            return;
        }

        $reactivated = $existing !== null;
        $enrollment = Enrollment::grant($user->id, $course->id);

        // E17: pendaftaran manual = tanpa batas, kecuali admin memilih tanggal. Berlaku juga untuk yang diaktifkan kembali
        // (batas lama dari pendaftaran sebelumnya tidak dibawa).
        $enrollment->setExpiry(self::endOfDay((string) $this->expiresOn));

        // Send notification
        try {
            $enrollment->load('course');
            $user->notify(new \App\Notifications\NewEnrollmentNotification($enrollment));
        } catch (\Exception $e) {
            Log::error('Failed to send enrollment notification (manual): ' . $e->getMessage());
        }

        // Audit log
        $admin = auth()->user();
        Log::info("Manual Enrollment: Admin {$admin->name} (ID:{$admin->id}) enrolled user {$user->name} (ID:{$user->id}) to course {$course->title} (ID:{$course->id}). Reason: {$this->reason}");

        session()->flash('success', $reactivated
            ? "Pendaftaran {$user->name} di kursus {$course->title} diaktifkan kembali."
            : "Berhasil mendaftarkan {$user->name} ke kursus {$course->title}.");

        // Reset form
        $this->clearUser();
        $this->reason = '';
        $this->expiresOn = '';
    }

    /** Akhir hari (WIB) dari tanggal Y-m-d, atau null bila kosong/tidak sah. */
    private static function endOfDay(string $date): ?\Illuminate\Support\Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $date, Enrollment::REPORT_TIMEZONE)->endOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    public function startEditExpiry($enrollmentId)
    {
        $enrollment = Enrollment::find($enrollmentId);

        if ($enrollment) {
            $this->editingExpiryId = $enrollment->id;
            $this->editingExpiryDate = $enrollment->expires_at?->copy()->timezone(Enrollment::REPORT_TIMEZONE)->format('Y-m-d') ?? '';
        }
    }

    public function cancelEditExpiry()
    {
        $this->editingExpiryId = null;
        $this->editingExpiryDate = '';
    }

    /** Admin mengubah batas akses; tanggal kosong = tanpa batas. Tanggal lampau = akses langsung berakhir. */
    public function saveExpiry()
    {
        $this->validate(['editingExpiryDate' => 'nullable|date_format:Y-m-d'], ['editingExpiryDate.date_format' => 'Tanggal batas akses tidak valid.']);

        $enrollment = Enrollment::with(['user', 'course'])->find($this->editingExpiryId);

        if (! $enrollment) {
            session()->flash('error', 'Enrollment tidak ditemukan.');
            return;
        }

        $expiresAt = self::endOfDay((string) $this->editingExpiryDate);
        $enrollment->setExpiry($expiresAt);

        $admin = auth()->user();
        Log::info("Enrollment expiry changed: Admin #{$admin->id} set enrollment #{$enrollment->id} (user #{$enrollment->user_id}, course #{$enrollment->course_id}) to ".($expiresAt ? $expiresAt->toDateString() : 'unlimited'));

        session()->flash('success', 'Batas akses '.($enrollment->user->name ?? '-').' di kursus '.($enrollment->course->title ?? '-').' '.($expiresAt ? 'diubah menjadi '.$expiresAt->translatedFormat('d F Y').'.' : 'dihapus (tanpa batas).'));

        $this->cancelEditExpiry();
    }

    /**
     * Remove enrollment
     */
    public function removeEnrollment($enrollmentId)
    {
        $enrollment = Enrollment::with(['user', 'course'])->find($enrollmentId);
        if (!$enrollment) {
            session()->flash('error', 'Enrollment tidak ditemukan.');
            return;
        }

        $userName = $enrollment->user->name ?? '-';
        $courseTitle = $enrollment->course->title ?? '-';

        $admin = auth()->user();
        Log::info("Manual Enrollment Removed: Admin {$admin->name} (ID:{$admin->id}) removed enrollment of user {$userName} (ID:{$enrollment->user_id}) from course {$courseTitle} (ID:{$enrollment->course_id}).");

        $enrollment->delete();

        session()->flash('success', "Enrollment {$userName} dari kursus {$courseTitle} berhasil dihapus.");
    }

    /**
     * Get stats - single query instead of 4 separate queries
     */
    public function getStatsProperty()
    {
        return Enrollment::query()
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
            ")
            ->first()
            ->toArray();
    }

    #[Layout('layouts.admin')]
    public function render()
    {
        // Users search - debounced, limited to 10
        $userResults = collect();
        if (strlen($this->searchUser) >= 2 && $this->showUserDropdown) {
            $userResults = User::where(function ($q) {
                    $q->where('name', 'like', '%' . $this->searchUser . '%')
                      ->orWhere('email', 'like', '%' . $this->searchUser . '%');
                })
                ->limit(10)
                ->get(['id', 'name', 'email']);
        }

        // Course search (for enrollment form) - debounced, limited to 10
        $courseResults = collect();
        if (strlen($this->searchCourse) >= 2 && $this->showCourseDropdown) {
            $query = Course::where('status', 'published')
                ->where('title', 'like', '%' . $this->searchCourse . '%');

            // Exclude already enrolled courses if user is selected
            if ($this->selectedUserId) {
                // Enrollment 'cancelled' tidak dikecualikan: admin boleh mengaktifkannya kembali.
                $enrolledIds = Enrollment::where('user_id', $this->selectedUserId)
                    ->grantsAccess()
                    ->pluck('course_id');
                $query->whereNotIn('id', $enrolledIds);
            }

            $courseResults = $query->orderBy('title')
                ->limit(10)
                ->get(['id', 'title', 'price']);
        }

        // Course filter search (for table) - debounced, limited to 10
        $courseFilterResults = collect();
        if (strlen($this->searchCourseFilter) >= 2 && $this->showCourseFilterDropdown) {
            $courseFilterResults = Course::where('title', 'like', '%' . $this->searchCourseFilter . '%')
                ->orderBy('title')
                ->limit(10)
                ->get(['id', 'title']);
        }

        // Enrollments table - paginated
        $query = Enrollment::with(['user', 'course']);

        if ($this->search) {
            $query->where(function ($q) {
                $q->whereHas('user', function ($uq) {
                    $uq->where('name', 'like', '%' . $this->search . '%')
                       ->orWhere('email', 'like', '%' . $this->search . '%');
                })
                ->orWhereHas('course', function ($cq) {
                    $cq->where('title', 'like', '%' . $this->search . '%');
                });
            });
        }

        if ($this->selectedCourseFilterId) {
            $query->where('course_id', $this->selectedCourseFilterId);
        }

        $enrollments = $query->latest('enrolled_at')->paginate(15);

        return view('livewire.admin.manual-enrollment', [
            'userResults' => $userResults,
            'courseResults' => $courseResults,
            'courseFilterResults' => $courseFilterResults,
            'enrollments' => $enrollments,
            'stats' => $this->stats,
        ]);
    }
}
