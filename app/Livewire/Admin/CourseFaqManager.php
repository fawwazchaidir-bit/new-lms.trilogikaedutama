<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Course;
use App\Models\CourseFaq;
use App\Rules\NoForbiddenClaims;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Paket E (E5): FAQ halaman program, hanya admin. Bila kursus punya baris di sini, daftar inilah yang tampil (hanya yang
 * aktif); tanpa baris sama sekali, halaman memakai FAQ bawaan (config). "Muat FAQ bawaan" menyalinnya ke sini supaya bisa diubah.
 * Jawaban teks biasa (di-escape saat tampil), bukan HTML.
 */
class CourseFaqManager extends Component
{
    use RequiresAdmin;

    public const MAX_ROWS = 20;

    #[Locked]
    public int $courseId;

    /** @var list<array{id: ?int, question: string, answer: string, is_active: bool}> */
    public array $rows = [];

    public function mount(Course $course): void
    {
        $this->courseId = $course->id;
        $this->load();
    }

    private function load(): void
    {
        $this->rows = CourseFaq::where('course_id', $this->courseId)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (CourseFaq $faq) => ['id' => $faq->id, 'question' => $faq->question, 'answer' => $faq->answer, 'is_active' => $faq->is_active])
            ->all();
    }

    protected function rules(): array
    {
        return [
            'rows' => ['array', 'max:'.self::MAX_ROWS],
            'rows.*.question' => ['required', 'string', 'max:255'],
            'rows.*.answer' => ['required', 'string', 'max:2000', new NoForbiddenClaims],
            'rows.*.is_active' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return ['rows.*.question.required' => 'Pertanyaan wajib diisi.', 'rows.*.answer.required' => 'Jawaban wajib diisi.'];
    }

    public function addRow(): void
    {
        if (count($this->rows) < self::MAX_ROWS) {
            $this->rows[] = ['id' => null, 'question' => '', 'answer' => '', 'is_active' => true];
        }
    }

    public function removeRow(int $index): void
    {
        if (isset($this->rows[$index])) {
            unset($this->rows[$index]);
            $this->rows = array_values($this->rows);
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
        if (isset($this->rows[$a], $this->rows[$b])) {
            [$this->rows[$a], $this->rows[$b]] = [$this->rows[$b], $this->rows[$a]];
        }
    }

    /** Salin FAQ bawaan (config) sebagai baris baru; hanya bila belum ada baris. */
    public function loadDefaults(): void
    {
        if ($this->rows !== []) {
            return;
        }

        $course = Course::findOrFail($this->courseId);
        $hasCertification = filled($course->related_certification_url);

        foreach ((array) \App\Support\ProgramContent::get($course, 'faq', []) as $item) {
            if (! empty($item['only_with_certification']) && ! $hasCertification) {
                continue;
            }

            $this->rows[] = ['id' => null, 'question' => (string) ($item['q'] ?? ''), 'answer' => (string) ($item['a'] ?? ''), 'is_active' => true];
        }
    }

    public function save(): void
    {
        $this->validate();

        DB::transaction(function () {
            $keep = [];

            foreach ($this->rows as $position => $row) {
                $attributes = [
                    'question' => trim($row['question']),
                    'answer' => trim($row['answer']),
                    'is_active' => (bool) ($row['is_active'] ?? true),
                    'sort_order' => $position,
                ];

                // Id dari formulir hanya dipercaya bila memang baris milik kursus ini.
                $existing = ! empty($row['id']) ? CourseFaq::where('course_id', $this->courseId)->whereKey($row['id'])->first() : null;

                if ($existing) {
                    $existing->update($attributes);
                    $keep[] = $existing->id;
                } else {
                    $keep[] = CourseFaq::create($attributes + ['course_id' => $this->courseId])->id;
                }
            }

            CourseFaq::where('course_id', $this->courseId)->whereNotIn('id', $keep)->delete();
        });

        $this->load();
        session()->flash('faq_status', 'FAQ disimpan.');
    }

    public function render()
    {
        return view('livewire.admin.course-faq-manager');
    }
}
