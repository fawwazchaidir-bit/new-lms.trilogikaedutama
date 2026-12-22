<?php

namespace App\Livewire\Admin;

use App\Models\Course;
use App\Models\PostTest;
use App\Models\PostTestQuestion;
use App\Models\PostTestModuleQuota;
use App\Models\PostTestOption;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;

class PostTestManager extends Component
{
    #[Locked]
    public Course $course;

    #[Locked]
    public ?PostTest $postTest = null;

    // Post-Test form
    public $title = '';
    public $description = '';
    public $duration_minutes = null;
    public $allow_retry = true;
    public $max_attempts = 2;
    public $passing_score = 60;
    public $shuffle_questions = true;
    public $shuffle_options = true;
    public $is_active = true;
    public $random_questions_count = null;

    // Grading Settings (Course level)
    public $quiz_weight = 30;
    public $post_test_weight = 70;
    public $passing_grade = 60;

    // Question form
    public $showQuestionModal = false;
    public $editingQuestionId = null;
    public $questionText = '';
    public $questionPoint = 1;
    public $options = [];
    public $correctOptionIndex = 0;
    public $questionModuleId = null;

    /** Opsi soal terkunci (soal sudah dikerjakan peserta). Hanya diatur server; dihitung ulang saat simpan. */
    #[Locked]
    public bool $optionsLocked = false;

    // Bulk import
    public $showBulkModal = false;
    public $bulkText = '';
    public $bulkModuleId = null;

    // Bank Soal per Unit Kompetensi (UK)
    public $quotaInputs = [];          // [module_id => '' (otomatis) | angka (manual)]
    public $selectedQuestionIds = [];
    public $moveTargetModuleId = null; // '' / null = belum dipetakan

    public function mount(Course $course)
    {
        $user = auth()->user();
        if (!$user || (!$user->hasRole('admin') && $course->instructor_id !== $user->id)) {
            abort(403, 'Unauthorized action.');
        }

        $this->course = $course;
        $this->loadPostTest();
    }

    public function loadPostTest()
    {
        $this->postTest = $this->course->postTest;

        if ($this->postTest) {
            $this->title = $this->postTest->title;
            $this->description = $this->postTest->description ?? '';
            $this->duration_minutes = $this->postTest->duration_minutes;
            $this->allow_retry = $this->postTest->allow_retry;
            $this->max_attempts = $this->postTest->max_attempts ?: PostTest::DEFAULT_MAX_ATTEMPTS;
            $this->passing_score = $this->postTest->passing_score;
            $this->shuffle_questions = $this->postTest->shuffle_questions;
            $this->shuffle_options = $this->postTest->shuffle_options;
            $this->is_active = $this->postTest->is_active;
            $this->random_questions_count = $this->postTest->random_questions_count;
        } else {
            $this->title = 'Post-Test ' . $this->course->title;
        }

        $this->loadQuotaInputs();

        // Load grading settings from course
        $this->quiz_weight = $this->course->quiz_weight ?? 30;
        $this->post_test_weight = $this->course->post_test_weight ?? 70;
        $this->passing_grade = $this->course->passing_grade ?? 60;
    }

    public function savePostTest()
    {
        $this->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'duration_minutes' => 'nullable|integer|min:1',
            'allow_retry' => 'boolean',
            'max_attempts' => 'required|integer|min:1|max:5',
            'passing_score' => 'required|integer|min:0|max:100',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'is_active' => 'boolean',
            'random_questions_count' => 'nullable|integer|min:1',
        ]);

        // Kebijakan BNSP: batas percobaan hanya boleh diubah admin. Instruktur selalu
        // memakai nilai yang sudah ada (default 2x).
        $isAdmin = (bool) auth()->user()?->hasRole('admin');
        $maxAttempts = $isAdmin
            ? (int) $this->max_attempts
            : (int) ($this->postTest?->max_attempts ?: PostTest::DEFAULT_MAX_ATTEMPTS);

        // Bank Soal: jumlah soal per percobaan harus lebih kecil dari bank agar tiap percobaan berbeda
        $pool = $this->postTest ? $this->postTest->questions()->count() : 0;
        if (!($this->postTest?->usesModuleBank()) && $this->allow_retry && $this->random_questions_count && $pool > 0 && (int) $this->random_questions_count >= $pool) {
            $this->addError('random_questions_count', "Harus lebih kecil dari jumlah soal di bank ({$pool}) agar tiap percobaan mendapat soal berbeda.");
            return;
        }

        $this->postTest = PostTest::updateOrCreate(
            [
                'course_id' => $this->course->id,
                'type' => 'post_test',
            ],
            [
                'title' => $this->title,
                'description' => $this->description,
                'duration_minutes' => $this->duration_minutes,
                'allow_retry' => $this->allow_retry,
                'max_attempts' => $maxAttempts,
                'passing_score' => $this->passing_score,
                'shuffle_questions' => $this->shuffle_questions,
                'shuffle_options' => $this->shuffle_options,
                'is_active' => $this->is_active,
                'random_questions_count' => $this->random_questions_count ?: null,
            ]
        );

        $this->max_attempts = $maxAttempts;

        session()->flash('success', 'Post-Test berhasil disimpan.');
    }

    public function saveGradingSettings()
    {
        $this->validate([
            'quiz_weight' => 'required|integer|min:0|max:100',
            'post_test_weight' => 'required|integer|min:0|max:100',
            'passing_grade' => 'required|integer|min:0|max:100',
        ]);

        // Ensure weights sum to 100
        $total = $this->quiz_weight + $this->post_test_weight;
        if ($total != 100) {
            session()->flash('error', 'Total bobot Quiz + Post-Test harus = 100%. Saat ini: ' . $total . '%');
            return;
        }

        $this->course->update([
            'quiz_weight' => $this->quiz_weight,
            'post_test_weight' => $this->post_test_weight,
            'passing_grade' => $this->passing_grade,
        ]);

        session()->flash('success', 'Pengaturan grading berhasil disimpan.');
    }

    // ---------------------------------------------------------------- Bank Soal per UK

    protected function loadQuotaInputs(): void
    {
        $this->quotaInputs = [];

        if (!$this->postTest) {
            return;
        }

        $this->quotaInputs = $this->postTest->moduleQuotas()->pluck('questions_count', 'course_module_id')
            ->mapWithKeys(fn ($v, $k) => [(int) $k => (int) $v])->all();
    }

    /** UK (modul) valid hanya bila milik kursus yang sedang dikelola. */
    protected function moduleBelongsToCourse($moduleId): bool
    {
        return filled($moduleId)
            && $this->course->modules()->whereKey((int) $moduleId)->exists();
    }

    /**
     * Validasi pilihan UK pada form soal / impor massal.
     * Mengembalikan id UK, null (kursus tanpa UK), atau false bila ditolak (error sudah di-set).
     */
    protected function resolveQuestionModuleId($moduleId, string $field, bool $allowBlank = false)
    {
        if (!$this->courseHasModules()) {
            return null;
        }

        if (blank($moduleId)) {
            if ($allowBlank) {
                return null; // soal lama yang memang belum dipetakan: boleh disunting tanpa memilih UK
            }

            $this->addError($field, 'Pilih Unit Kompetensi untuk soal ini.');
            return false;
        }

        if (!$this->moduleBelongsToCourse($moduleId)) {
            $this->addError($field, 'Unit Kompetensi tidak valid untuk kursus ini.');
            return false;
        }

        return (int) $moduleId;
    }

    protected function courseHasModules(): bool
    {
        return $this->course->modules()->exists();
    }

    public function saveQuota($moduleId)
    {
        if (!$this->postTest || !$this->moduleBelongsToCourse($moduleId)) {
            session()->flash('error', 'Unit Kompetensi tidak valid.');
            return;
        }

        $moduleId = (int) $moduleId;
        $raw = $this->quotaInputs[$moduleId] ?? '';

        if ($raw === '' || $raw === null) {
            $this->postTest->moduleQuotas()->where('course_module_id', $moduleId)->delete();
            session()->flash('success', 'Kuota UK dikembalikan ke otomatis.');
            return;
        }

        $pool = $this->postTest->questions()->where('course_module_id', $moduleId)->count();

        if (!is_numeric($raw) || (int) $raw != $raw || (int) $raw < 1 || (int) $raw > $pool) {
            $this->addError("quotaInputs.{$moduleId}", "Kuota harus angka 1–{$pool} (jumlah soal UK ini).");
            return;
        }

        PostTestModuleQuota::updateOrCreate(
            ['post_test_id' => $this->postTest->id, 'course_module_id' => $moduleId],
            ['questions_count' => (int) $raw]
        );

        session()->flash('success', 'Kuota UK disimpan.');
    }

    /** Hapus kuota manual yang sudah tidak valid (melebihi jumlah soal UK) dan segarkan input. */
    protected function pruneStaleQuotas(): void
    {
        if (!$this->postTest) {
            return;
        }

        $pools = $this->postTest->questions()->reorder()->whereNotNull('course_module_id')
            ->selectRaw('course_module_id, COUNT(*) as n')->groupBy('course_module_id')
            ->pluck('n', 'course_module_id');

        foreach ($this->postTest->moduleQuotas()->get() as $quota) {
            if ($quota->questions_count > (int) ($pools[$quota->course_module_id] ?? 0)) {
                $quota->delete();
            }
        }

        $this->loadQuotaInputs();
    }

    public function moveSelectedQuestions()
    {
        if (!$this->postTest) {
            return;
        }

        // '' = belum memilih tujuan; 'none' = lepas pemetaan (belum dipetakan)
        if (blank($this->moveTargetModuleId)) {
            session()->flash('error', 'Pilih Unit Kompetensi tujuan terlebih dahulu.');
            return;
        }

        $target = $this->moveTargetModuleId === 'none' ? null : (int) $this->moveTargetModuleId;
        if ($target !== null && !$this->moduleBelongsToCourse($target)) {
            session()->flash('error', 'Unit Kompetensi tujuan tidak valid.');
            return;
        }

        $ids = collect($this->selectedQuestionIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            session()->flash('error', 'Pilih soal yang akan dipindahkan.');
            return;
        }

        // Hanya soal milik Post-Test ini yang boleh dipindahkan
        $moved = $this->postTest->questions()->reorder()->whereIn('id', $ids)
            ->update(['course_module_id' => $target]);

        $this->selectedQuestionIds = [];
        $this->pruneStaleQuotas();
        session()->flash('success', "{$moved} soal dipindahkan.");
    }

    // Bulk Import Methods
    public function openBulkModal()
    {
        if (!$this->postTest) {
            session()->flash('error', 'Mohon simpan "Pengaturan Post-Test" (Judul, Durasi, dll) terlebih dahulu sebelum import soal.');
            return;
        }
        $this->resetErrorBag();
        $this->bulkText = '';
        $this->bulkModuleId = null;
        $this->showBulkModal = true;
    }

    public function closeBulkModal()
    {
        $this->resetErrorBag();
        $this->showBulkModal = false;
        $this->bulkText = '';
        $this->bulkModuleId = null;
    }

    public function processBulkImport()
    {
        if (!$this->postTest) {
            session()->flash('error', 'Simpan Post-Test terlebih dahulu.');
            return;
        }

        if (empty(trim($this->bulkText))) {
            session()->flash('error', 'Teks tidak boleh kosong.');
            return;
        }

        $moduleId = $this->resolveQuestionModuleId($this->bulkModuleId, 'bulkModuleId');
        if ($moduleId === false) {
            return;
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($this->bulkText));
        $questions = [];
        $currentQuestion = null;
        $currentOptions = [];
        $optionCounter = 0;
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line))
                continue;

            // Check if line is an option (starts with A. B. C. D. or A) B) etc)
            if (preg_match('/^([A-Da-d])[.)\]:]\s*(.+)/', $line, $matches)) {
                $letter = strtoupper($matches[1]);
                $optionText = trim($matches[2]);
                $isCorrect = false;

                // Check if marked as correct with * or [benar] or (benar)
                if (
                    preg_match('/\*$/', $optionText) ||
                    preg_match('/\[benar\]$/i', $optionText) ||
                    preg_match('/\(benar\)$/i', $optionText) ||
                    preg_match('/\[correct\]$/i', $optionText)
                ) {
                    $isCorrect = true;
                    $optionText = preg_replace('/\s*(\*|\[benar\]|\(benar\)|\[correct\])$/i', '', $optionText);
                }

                $currentOptions[$letter] = [
                    'text' => $optionText,
                    'is_correct' => $isCorrect
                ];
                $optionCounter++;
            }
            // NEW: Check if line starts with - or * or • (list format without letters)
            elseif (preg_match('/^[-*•]\ s*(.+)/', $line, $matches)) {
                $optionText = trim($matches[1]);
                $isCorrect = false;

                // Check if marked as correct
                if (
                    preg_match('/\*$/', $optionText) ||
                    preg_match('/\[benar\]$/i', $optionText) ||
                    preg_match('/\(benar\)$/i', $optionText) ||
                    preg_match('/\[correct\]$/i', $optionText)
                ) {
                    $isCorrect = true;
                    $optionText = preg_replace('/\s*(\*|\[benar\]|\(benar\)|\[correct\])$/i', '', $optionText);
                }

                // Auto-assign letter A, B, C, D
                $letters = ['A', 'B', 'C', 'D'];
                if ($optionCounter < 4) {
                    $currentOptions[$letters[$optionCounter]] = [
                        'text' => $optionText,
                        'is_correct' => $isCorrect
                    ];
                    $optionCounter++;
                }
            } else {
                // If we have a previous question, save it
                if ($currentQuestion && count($currentOptions) >= 2) {
                    $questions[] = [
                        'question' => $currentQuestion,
                        'options' => $currentOptions
                    ];
                }

                // Start new question - remove leading number if present
                $currentQuestion = preg_replace('/^\d+[.):]\s*/', '', $line);
                $currentOptions = [];
                $optionCounter = 0;
            }
        }

        // Don't forget the last question
        if ($currentQuestion && count($currentOptions) >= 2) {
            $questions[] = [
                'question' => $currentQuestion,
                'options' => $currentOptions
            ];
        }

        if (empty($questions)) {
            session()->flash('error', 'Tidak dapat menemukan pertanyaan yang valid. Pastikan format sesuai.');
            return;
        }

        // Save all questions
        $maxOrder = $this->postTest->questions()->max('order') ?? 0;
        $created = 0;

        foreach ($questions as $q) {
            // Ensure at least one correct answer (default to first if none marked)
            $hasCorrect = collect($q['options'])->contains('is_correct', true);
            if (!$hasCorrect && !empty($q['options'])) {
                $firstKey = array_key_first($q['options']);
                $q['options'][$firstKey]['is_correct'] = true;
            }

            $maxOrder++;
            $question = PostTestQuestion::create([
                'post_test_id' => $this->postTest->id,
                'course_module_id' => $moduleId,
                'question_text' => $q['question'],
                'point' => 1,
                'order' => $maxOrder,
            ]);

            $optOrder = 1;
            foreach (['A', 'B', 'C', 'D'] as $letter) {
                if (isset($q['options'][$letter])) {
                    PostTestOption::create([
                        'post_test_question_id' => $question->id,
                        'option_text' => $q['options'][$letter]['text'],
                        'is_correct' => $q['options'][$letter]['is_correct'],
                        'order' => $optOrder++,
                    ]);
                }
            }
            $created++;
        }

        $this->closeBulkModal();
        session()->flash('success', "Berhasil mengimpor {$created} soal.");
    }

    public function openQuestionModal($questionId = null)
    {
        if (!$this->postTest && !$questionId) {
            session()->flash('error', 'Mohon simpan "Pengaturan Post-Test" (Judul, Durasi, dll) terlebih dahulu sebelum menambah soal.');
            return;
        }

        $this->resetErrorBag();
        $this->resetQuestionForm();

        if ($questionId) {
            $question = $this->postTest
                ? $this->postTest->questions()->reorder()->with('options')->whereKey($questionId)->first()
                : null;
            if ($question) {
                $this->editingQuestionId = $question->id;
                $this->questionText = $question->question_text;
                $this->questionPoint = $question->point;
                $this->questionModuleId = $question->course_module_id;
                $this->optionsLocked = $question->isUsedInCompletedAttempt();

                $this->options = [];
                foreach ($question->options as $index => $option) {
                    $this->options[] = [
                        'id' => $option->id,
                        'text' => $option->option_text,
                    ];
                    if ($option->is_correct) {
                        $this->correctOptionIndex = $index;
                    }
                }
            }
        } else {
            // Default 4 empty options for new question
            $this->options = [
                ['id' => null, 'text' => ''],
                ['id' => null, 'text' => ''],
                ['id' => null, 'text' => ''],
                ['id' => null, 'text' => ''],
            ];
        }

        $this->showQuestionModal = true;
    }

    public function closeQuestionModal()
    {
        $this->resetErrorBag();
        $this->showQuestionModal = false;
        $this->resetQuestionForm();
    }

    public function resetQuestionForm()
    {
        $this->editingQuestionId = null;
        $this->questionText = '';
        $this->questionPoint = 1;
        $this->questionModuleId = null;
        $this->optionsLocked = false;
        $this->options = [];
        $this->correctOptionIndex = 0;
    }

    public function addOption()
    {
        $this->options[] = ['id' => null, 'text' => ''];
    }

    public function removeOption($index)
    {
        if (count($this->options) > 2) {
            unset($this->options[$index]);
            $this->options = array_values($this->options);

            // Adjust correct option index if needed
            if ($this->correctOptionIndex >= count($this->options)) {
                $this->correctOptionIndex = 0;
            }
        }
    }

    public function saveQuestion()
    {
        if (!$this->postTest) {
            session()->flash('error', 'Simpan Post-Test terlebih dahulu.');
            return;
        }

        // Soal yang diedit harus milik Post-Test ini
        $existing = null;
        if ($this->editingQuestionId) {
            $existing = $this->postTest->questions()->reorder()->whereKey($this->editingQuestionId)->first();
            if (!$existing) {
                session()->flash('error', 'Soal tidak ditemukan.');
                $this->closeQuestionModal();
                return;
            }
        }

        // Soal yang sudah dikerjakan peserta: opsi dikunci (selalu dihitung ulang di server)
        $optionsLocked = $existing !== null && $existing->isUsedInCompletedAttempt();

        $rules = [
            'questionText' => 'required|string',
        ];
        if (!$optionsLocked) {
            $rules += [
                'questionPoint' => 'required|integer|min:1',
                'options' => 'required|array|min:2',
                'options.*.text' => 'required|string',
                'correctOptionIndex' => 'required|integer|min:0',
            ];
        }
        $this->validate($rules);

        $moduleId = $this->resolveQuestionModuleId(
            $this->questionModuleId,
            'questionModuleId',
            allowBlank: $existing !== null && $existing->course_module_id === null,
        );
        if ($moduleId === false) {
            return;
        }

        $question = $existing ?? new PostTestQuestion(['post_test_id' => $this->postTest->id]);
        $question->fill([
            'course_module_id' => $moduleId,
            'question_text' => $this->questionText,
            // Poin soal yang sudah dikerjakan dikunci (bobot penilaian peserta lain tidak boleh bergeser)
            'point' => $optionsLocked ? $existing->point : $this->questionPoint,
            'order' => $existing
                ? $existing->order
                : ($this->postTest->questions()->max('order') ?? 0) + 1,
        ])->save();

        if (!$optionsLocked) {
            $question->replaceOptions($this->options, (int) $this->correctOptionIndex);
        }

        $this->pruneStaleQuotas();
        $this->closeQuestionModal();
        session()->flash('success', $optionsLocked
            ? 'Soal disimpan. Opsi jawaban tidak diubah karena soal sudah dikerjakan peserta.'
            : 'Soal berhasil disimpan.');
    }

    public function deleteQuestion($questionId)
    {
        $question = $this->postTest
            ? $this->postTest->questions()->reorder()->whereKey($questionId)->first()
            : null;
        if ($question) {
            if ($question->isUsedInCompletedAttempt()) {
                session()->flash('error', 'Soal ini sudah tercatat pada percobaan peserta yang selesai, sehingga tidak dapat dihapus (bukti asesmen).');
                return;
            }

            $question->delete();
            $this->selectedQuestionIds = array_values(array_diff(array_map('intval', $this->selectedQuestionIds), [(int) $questionId]));
            $this->pruneStaleQuotas();
            session()->flash('success', 'Soal berhasil dihapus.');
        }
    }

    public function updateQuestionOrder($orderedIds)
    {
        if (!$this->postTest || !is_array($orderedIds)) {
            return;
        }

        foreach (array_values($orderedIds) as $index => $id) {
            $this->postTest->questions()->reorder()->whereKey((int) $id)->update(['order' => $index]);
        }
    }

    #[Layout('layouts.admin')]
    public function render()
    {
        $questions = $this->postTest
            ? $this->postTest->questions()->with('options')->orderBy('order')->get()
            : collect();

        $poolSize = $questions->count();
        $modules = $this->course->modules()->get(['id', 'title', 'order']);
        $moduleBankActive = $this->postTest ? $questions->whereNotNull('course_module_id')->isNotEmpty() : false;

        $plan = $moduleBankActive
            ? collect($this->postTest->moduleQuotaPlan())->keyBy('module_id')
            : collect();

        // Kelompokkan soal per UK: semua UK kursus (termasuk yang kosong), lalu soal yang belum dipetakan
        $byModule = $questions->groupBy(fn ($q) => (int) ($q->course_module_id ?? 0));
        $sections = [];
        foreach ($modules as $module) {
            $group = $byModule->get($module->id, collect());
            $row = $plan->get($module->id);
            $sections[] = [
                'module_id' => $module->id,
                'title' => $module->title,
                'questions' => $group,
                'pool' => $group->count(),
                'quota' => $row['quota'] ?? null,
                'manual' => $row['manual'] ?? false,
            ];
        }
        $unmapped = $byModule->get(0, collect());
        if ($unmapped->isNotEmpty()) {
            $sections[] = [
                'module_id' => 0,
                'title' => $modules->count() > 0 ? 'Belum dipetakan ke UK' : 'Semua Soal',
                'questions' => $unmapped,
                'pool' => $unmapped->count(),
                'quota' => $unmapped->count(),
                'manual' => false,
            ];
        }

        return view('livewire.admin.post-test-manager', [
            'questions' => $questions,
            'poolSize' => $poolSize,
            'modules' => $modules,
            'sections' => $sections,
            'moduleBankActive' => $moduleBankActive,
            'lockedQuestionIds' => PostTestQuestion::usedInCompletedAttempts($questions->pluck('id')->all()),
            'questionsPerAttempt' => $this->postTest ? $this->postTest->questionsPerAttempt() : 0,
            'unmappedCount' => $unmapped->count(),
            'emptyModules' => collect($sections)->where('pool', 0)->where('module_id', '!=', 0)->pluck('title')->all(),
            'effectiveBankCount' => $this->postTest?->effectiveBankCount(),
            'canEditMaxAttempts' => (bool) auth()->user()?->hasRole('admin'),
        ]);
    }
}
