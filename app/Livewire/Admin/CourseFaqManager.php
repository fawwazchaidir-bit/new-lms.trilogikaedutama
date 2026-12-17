<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Course;
use App\Models\CourseFaq;
use App\Rules\NoForbiddenClaims;
use App\Support\ProgramContent;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Paket E (E5): FAQ halaman program, hanya admin. Bila kursus punya baris di sini, daftar inilah yang tampil (hanya yang
 * aktif); tanpa baris sama sekali, halaman memakai FAQ bawaan (config). "Muat FAQ bawaan" menyalinnya ke sini supaya bisa diubah.
 * Jawaban teks biasa (di-escape saat tampil), bukan HTML.
 *
 * FAQ bawaan yang menjelaskan program BNSP terpisah (`only_with_certification`) membawa penandanya ke baris admin
 * (kolom course_faqs.only_with_certification): baris itu hanya tampil di kursus yang punya tautan program BNSP dan
 * dikecualikan dari aturan frasa terlarang, karena memang membicarakan program BNSP. Penanda TIDAK dipercaya dari
 * formulir: dibaca dari baris tersimpan, atau, untuk baris baru, dari kecocokan pertanyaan dengan FAQ bawaan bertanda itu.
 */
class CourseFaqManager extends Component
{
    use RequiresAdmin;

    public const MAX_ROWS = 20;

    #[Locked]
    public int $courseId;

    /** @var list<array{id: ?int, question: string, answer: string, is_active: bool, only_with_certification?: bool}> */
    public array $rows = [];

    /** @var list<int>|null id baris tersimpan yang bertanda only_with_certification (dibaca sekali per permintaan) */
    private ?array $storedCertificationIds = null;

    /** @var list<string>|null pertanyaan FAQ bawaan bertanda only_with_certification, dinormalkan */
    private ?array $defaultCertificationQuestions = null;

    public function mount(Course $course): void
    {
        $this->courseId = $course->id;
        $this->load();
    }

    private function load(): void
    {
        $this->rows = CourseFaq::where('course_id', $this->courseId)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (CourseFaq $faq) => [
                'id' => $faq->id, 'question' => $faq->question, 'answer' => $faq->answer, 'is_active' => $faq->is_active,
                'only_with_certification' => $faq->only_with_certification,
            ])
            ->all();
        $this->storedCertificationIds = null;
    }

    /**
     * Aturan per baris (bukan wildcard) karena baris program BNSP dikecualikan dari frasa terlarang. Pertanyaan boleh
     * menanyakan hal yang dijawab "tidak" (mis. "Apakah ada sesi live?"), jadi hanya klaim bersyarat yang diperiksa.
     */
    protected function rules(): array
    {
        $rules = ['rows' => ['array', 'max:'.self::MAX_ROWS]];

        foreach (array_keys($this->rows) as $i) {
            $rules["rows.$i.question"] = ['required', 'string', 'max:255', new NoForbiddenClaims($this->courseId, conditionalOnly: true)];
            $rules["rows.$i.answer"] = ['required', 'string', 'max:2000', ...($this->isCertificationRow($this->rows[$i]) ? [] : [new NoForbiddenClaims($this->courseId)])];
            $rules["rows.$i.is_active"] = ['boolean'];
        }

        return $rules;
    }

    /** Baris program BNSP yang sah: tersimpan dengan penanda, atau baris baru dari FAQ bawaan bertanda. Penanda dari formulir diabaikan. */
    private function isCertificationRow(array $row): bool
    {
        if (! empty($row['id'])) {
            $this->storedCertificationIds ??= CourseFaq::where('course_id', $this->courseId)->where('only_with_certification', true)->pluck('id')->all();

            return in_array((int) $row['id'], $this->storedCertificationIds, true);
        }

        $this->defaultCertificationQuestions ??= collect((array) ProgramContent::get(Course::findOrFail($this->courseId), 'faq', []))
            ->filter(fn ($item) => ! empty($item['only_with_certification']))
            ->map(fn ($item) => $this->normalize((string) ($item['q'] ?? '')))
            ->all();

        return in_array($this->normalize((string) ($row['question'] ?? '')), $this->defaultCertificationQuestions, true);
    }

    private function normalize(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));
    }

    protected function messages(): array
    {
        return ['rows.*.question.required' => 'Pertanyaan wajib diisi.', 'rows.*.answer.required' => 'Jawaban wajib diisi.'];
    }

    public function addRow(): void
    {
        if (count($this->rows) < self::MAX_ROWS) {
            $this->rows[] = ['id' => null, 'question' => '', 'answer' => '', 'is_active' => true, 'only_with_certification' => false];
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

        foreach ((array) ProgramContent::get($course, 'faq', []) as $item) {
            if (! empty($item['only_with_certification']) && ! $hasCertification) {
                continue;
            }

            $this->rows[] = [
                'id' => null, 'question' => (string) ($item['q'] ?? ''), 'answer' => (string) ($item['a'] ?? ''), 'is_active' => true,
                'only_with_certification' => ! empty($item['only_with_certification']),
            ];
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
                    'only_with_certification' => $this->isCertificationRow($row),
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
