<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Course;
use App\Models\InstructorProfile;
use App\Rules\NoForbiddenClaims;
use App\Support\ProgramContent;
use App\Support\ProgramUploads;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Paket E (E5): profil fasilitator yang tampil PUBLIK di halaman program (foto, gelar, ringkasan pengalaman), hanya admin.
 * Pemilik profil diturunkan dari kursus (instructor_id), bukan dari input formulir. Terpisah dari bio/avatar akun pribadi.
 */
class CourseInstructorProfile extends Component
{
    use RequiresAdmin;
    use WithFileUploads;

    #[Locked]
    public int $courseId;

    public string $title = '';
    public string $bio = '';
    public string $photo_path = '';
    public $photo = null;

    public function mount(Course $course): void
    {
        $this->courseId = $course->id;
        $profile = $course->instructor?->instructorProfile;
        $this->title = (string) $profile?->title;
        $this->bio = (string) $profile?->bio;
        $this->photo_path = (string) $profile?->photo_path;
    }

    protected function rules(): array
    {
        // Profil fasilitator tampil di SEMUA kursus instruktur itu, jadi syarat "bonus" harus terpenuhi di semuanya.
        $claims = new NoForbiddenClaims($this->instructorCourseIds());

        return [
            'title' => ['nullable', 'string', 'max:160', $claims],
            'bio' => ['nullable', 'string', 'max:1000', $claims],
            'photo' => ProgramUploads::IMAGE_RULES,
        ];
    }

    /** @return list<int> kursus yang menampilkan profil ini (semua kursus instruktur dari kursus yang sedang dibuka) */
    private function instructorCourseIds(): array
    {
        $instructorId = Course::whereKey($this->courseId)->value('instructor_id');

        return $instructorId ? Course::where('instructor_id', $instructorId)->pluck('id')->map(fn ($id) => (int) $id)->all() : [$this->courseId];
    }

    public function removePhoto(): void
    {
        $this->photo_path = '';
        $this->photo = null;
    }

    public function save(): void
    {
        $this->validate();

        $course = Course::with('instructor')->findOrFail($this->courseId);

        if (! $course->instructor) {
            $this->addError('title', 'Kursus ini belum punya instruktur.');

            return;
        }

        $profile = InstructorProfile::firstOrNew(['user_id' => $course->instructor->id]);
        // Foto lama hanya dihapus bila unggahan admin (bukan berkas lain); jalur dari formulir tidak dipercaya.
        $current = (string) $profile->photo_path;
        $photo = $this->photo_path === $current ? $current : '';

        if ($this->photo) {
            ProgramUploads::delete($photo, 'storage/program/instructors/');
            $photo = ProgramUploads::store($this->photo, 'program/instructors');
        }

        if ($current !== '' && $current !== $photo) {
            ProgramUploads::delete($current, 'storage/program/instructors/');
        }

        $profile->fill([
            'title' => trim($this->title) ?: null,
            'bio' => trim($this->bio) ?: null,
            'photo_path' => $photo !== '' ? $photo : null,
        ])->save();

        $this->photo = null;
        $this->photo_path = $photo;
        session()->flash('instructor_status', 'Profil fasilitator disimpan.');
    }

    public function render()
    {
        $course = Course::with('instructor')->findOrFail($this->courseId);

        return view('livewire.admin.course-instructor-profile', [
            'instructorName' => $course->instructor?->name,
            'instructorCourseCount' => $course->instructor_id ? Course::where('instructor_id', $course->instructor_id)->count() : 0,
            'photoUrl' => ProgramContent::image($this->photo_path),
        ]);
    }
}
