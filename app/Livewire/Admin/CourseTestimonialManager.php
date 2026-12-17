<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Course;
use App\Models\CourseTestimonial;
use App\Rules\NoForbiddenClaims;
use App\Support\ProgramContent;
use App\Support\ProgramUploads;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Paket E (E5): testimoni halaman program, hanya admin. Bagian testimoni tampil hanya bila ada baris aktif: isi hanya
 * testimoni asli dan terverifikasi. Teks biasa (di-escape saat tampil). Foto opsional: jpg/png/webp, maks 1 MB, disk publik.
 */
class CourseTestimonialManager extends Component
{
    use RequiresAdmin;
    use WithFileUploads;

    public const MAX_ROWS = 12;

    #[Locked]
    public int $courseId;

    /** @var list<array{id: ?int, name: string, role_org: string, quote: string, photo_path: string, is_active: bool}> */
    public array $rows = [];

    /** @var array<int, mixed> unggahan foto per indeks baris */
    public array $photos = [];

    public function mount(Course $course): void
    {
        $this->courseId = $course->id;
        $this->load();
    }

    private function load(): void
    {
        $this->rows = CourseTestimonial::where('course_id', $this->courseId)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (CourseTestimonial $t) => [
                'id' => $t->id, 'name' => $t->name, 'role_org' => (string) $t->role_org, 'quote' => $t->quote,
                'photo_path' => (string) $t->photo_path, 'is_active' => $t->is_active,
            ])->all();
        $this->photos = [];
    }

    protected function rules(): array
    {
        $claims = new NoForbiddenClaims($this->courseId, conditionalOnly: true);

        return [
            'rows' => ['array', 'max:'.self::MAX_ROWS],
            // Testimoni asli boleh menyebut apa pun yang dialami peserta; yang dijaga hanya klaim bersyarat (bonus, sertifikat 2 halaman, kode alumni).
            'rows.*.name' => ['required', 'string', 'max:120', $claims],
            'rows.*.role_org' => ['nullable', 'string', 'max:160', $claims],
            'rows.*.quote' => ['required', 'string', 'max:600', $claims],
            'rows.*.is_active' => ['boolean'],
            'photos.*' => \App\Support\ProgramUploads::IMAGE_RULES,
        ];
    }

    protected function messages(): array
    {
        return ['rows.*.name.required' => 'Nama wajib diisi.', 'rows.*.quote.required' => 'Isi testimoni wajib diisi.'];
    }

    public function addRow(): void
    {
        if (count($this->rows) < self::MAX_ROWS) {
            $this->rows[] = ['id' => null, 'name' => '', 'role_org' => '', 'quote' => '', 'photo_path' => '', 'is_active' => true];
        }
    }

    public function removeRow(int $index): void
    {
        if (isset($this->rows[$index])) {
            // Foto baris yang dihapus baru dibuang dari disk saat Simpan: bila admin batal, fotonya tetap utuh.
            unset($this->rows[$index]);
            $this->rows = array_values($this->rows);
            $this->photos = [];
        }
    }

    public function removePhoto(int $index): void
    {
        if (isset($this->rows[$index])) {
            $this->rows[$index]['photo_path'] = '';
            unset($this->photos[$index]);
        }
    }

    public function moveUp(int $index): void
    {
        $this->swap($index, $index - 1);
    }

    public function moveDown(int $index): void
    {
        $this->swap($index, $index + 1);
    }

    private function swap(int $a, int $b): void
    {
        if (isset($this->rows[$a], $this->rows[$b]) && $this->photos === []) {
            [$this->rows[$a], $this->rows[$b]] = [$this->rows[$b], $this->rows[$a]];
        }
    }

    public function save(): void
    {
        $this->validate();

        $dir = ProgramUploads::directory($this->courseId, 'testimonials');
        $prefix = ProgramUploads::prefix($this->courseId, 'testimonials');

        DB::transaction(function () use ($dir, $prefix) {
            $keep = [];

            foreach ($this->rows as $position => $row) {
                $existing = ! empty($row['id']) ? CourseTestimonial::where('course_id', $this->courseId)->whereKey($row['id'])->first() : null;
                $photo = trim((string) $row['photo_path']);

                // Jalur foto dari formulir hanya dipercaya bila sama dengan yang tersimpan; selain itu dianggap kosong.
                if ($photo !== '' && $photo !== (string) $existing?->photo_path) {
                    $photo = '';
                }

                if (isset($this->photos[$position])) {
                    ProgramUploads::delete($photo, $prefix);
                    $photo = ProgramUploads::store($this->photos[$position], $dir);
                }

                if ($existing && (string) $existing->photo_path !== '' && (string) $existing->photo_path !== $photo) {
                    ProgramUploads::delete($existing->photo_path, $prefix);
                }

                $attributes = [
                    'name' => trim($row['name']),
                    'role_org' => trim((string) $row['role_org']) ?: null,
                    'quote' => trim($row['quote']),
                    'photo_path' => $photo !== '' ? $photo : null,
                    'is_active' => (bool) ($row['is_active'] ?? true),
                    'sort_order' => $position,
                ];

                $keep[] = $existing ? tap($existing)->update($attributes)->id : CourseTestimonial::create($attributes + ['course_id' => $this->courseId])->id;
            }

            // Baris yang dihapus ikut membuang fotonya.
            CourseTestimonial::where('course_id', $this->courseId)->whereNotIn('id', $keep)->get()->each(function (CourseTestimonial $gone) use ($prefix) {
                ProgramUploads::delete($gone->photo_path, $prefix);
                $gone->delete();
            });
        });

        $this->load();
        session()->flash('testimonial_status', 'Testimoni disimpan.');
    }

    public function render()
    {
        return view('livewire.admin.course-testimonial-manager', [
            'photoUrls' => array_map(fn ($row) => ProgramContent::image($row['photo_path'] ?? null), $this->rows),
        ]);
    }
}
