<?php

namespace App\Livewire\Admin;

use App\Models\Course;
use App\Models\PostTest;
use App\Models\PostTestQuestion;
use App\Models\PostTestModuleQuota;
use App\Models\PostTestOption;
use App\Support\PostTestArchiveSchema;
use Illuminate\Support\Facades\DB;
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

    /**
     * L-10: filter daftar soal, 'aktif' atau 'arsip'. Properti publik (bisa dipalsukan klien): nilai lain dibersihkan di
     * updatedStatusFilter() dan render() menganggapnya 'aktif'. Hanya menentukan soal yang DITAMPILKAN, tidak pernah apa yang
     * diubah: semua id dari klien dicocokkan ulang ke soal Post-Test ini di server.
     */
    public string $statusFilter = 'aktif';

    /** Jumlah percobaan transaksi arsip/pulihkan bila kena kebuntuan (deadlock) dengan peserta yang sedang memulai percobaan. */
    protected const TRANSACTION_ATTEMPTS = 3;

    public function mount(Course $course)
    {
        $user = auth()->user();
        if (!$user || (!$user->hasRole('admin') && $course->instructor_id !== $user->id)) {
            abort(403, 'Unauthorized action.');
        }

        $this->course = $course;
        $this->loadPostTest();
    }

    /**
     * L-10: kepemilikan kursus dibaca ulang di SETIAP permintaan Livewire lanjutan (pola CourseCurriculum), bukan hanya saat
     * halaman dimuat. Pelajaran PR #49: snapshot dan properti publik tidak tepercaya; instruktur yang kepemilikannya dicabut di
     * tengah sesi (atau pemegang snapshot orang lain) tidak boleh lagi mengarsipkan, memulihkan, menghapus, atau memindahkan soal.
     */
    public function hydrate(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->hasRole('admin') || $this->course->instructor_id === $user->id), 403, 'Unauthorized action.');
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
        $jumlah = filled($this->random_questions_count) ? (int) $this->random_questions_count : 0;
        $bank = ($jumlah >= 1 && $this->postTest) ? $this->postTest->bankBreakdown() : null;

        if ($bank && $bank['modules'] > 0) {
            // L-11: ada soal AKTIF yang dipetakan ke UK, jadi angka ini adalah jumlah TOTAL soal yang diterima peserta, dibagi rata ke
            // semua UK (PostTest::moduleQuotaPlan). Bank dibaca dari database di sini, bukan dari properti publik yang bisa dipalsukan.
            // Mengulang dengan semua soal terambil (tanpa variasi) hanya diperingatkan di blok Bank Soal (totalSummary), tidak ditolak.
            $minimum = $bank['modules'] + $bank['unmapped'];

            if ($jumlah > $bank['bank']) {
                $this->addError('random_questions_count', "Tidak boleh lebih dari jumlah soal di bank ({$bank['bank']}).");
                return;
            }

            if ($jumlah < $minimum) {
                $this->addError('random_questions_count', "Minimal {$minimum}: {$bank['modules']} UK masing-masing 1 soal, ditambah {$bank['unmapped']} soal yang belum dipetakan.");
                return;
            }
        } elseif (!($this->postTest?->usesModuleBank()) && $this->allow_retry && $this->random_questions_count && $pool > 0 && (int) $this->random_questions_count >= $pool) {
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

        $this->toast('success', 'Post-Test berhasil disimpan.');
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
            $this->toast('error', 'Total bobot Quiz + Post-Test harus = 100%. Saat ini: ' . $total . '%');
            return;
        }

        $this->course->update([
            'quiz_weight' => $this->quiz_weight,
            'post_test_weight' => $this->post_test_weight,
            'passing_grade' => $this->passing_grade,
        ]);

        $this->toast('success', 'Pengaturan grading berhasil disimpan.');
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
            $this->toast('error', 'Unit Kompetensi tidak valid.');
            return;
        }

        $moduleId = (int) $moduleId;
        $raw = $this->quotaInputs[$moduleId] ?? '';

        if ($raw === '' || $raw === null) {
            $this->postTest->moduleQuotas()->where('course_module_id', $moduleId)->delete();
            $this->toast('success', 'Kuota UK dikembalikan ke otomatis.');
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

        $this->toast('success', 'Kuota UK disimpan.');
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
            $this->toast('error', 'Pilih Unit Kompetensi tujuan terlebih dahulu.');
            return;
        }

        $target = $this->moveTargetModuleId === 'none' ? null : (int) $this->moveTargetModuleId;
        if ($target !== null && !$this->moduleBelongsToCourse($target)) {
            $this->toast('error', 'Unit Kompetensi tujuan tidak valid.');
            return;
        }

        $ids = collect($this->selectedQuestionIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            $this->toast('error', 'Pilih soal yang akan dipindahkan.');
            return;
        }

        // Hanya soal AKTIF milik Post-Test ini yang boleh dipindahkan: soal arsip dikunci sampai dipulihkan
        $moved = $this->postTest->questions()->reorder()->whereIn('id', $ids)
            ->update(['course_module_id' => $target]);

        if ($moved === 0) {
            $this->toast('error', 'Tidak ada soal aktif yang dipindahkan. Soal arsip tidak bisa dipindah UK; pulihkan dulu.');
            return;
        }

        $this->selectedQuestionIds = [];
        $this->pruneStaleQuotas();
        $this->toast('success', "{$moved} soal dipindahkan.");
    }

    // Bulk Import Methods
    public function openBulkModal()
    {
        if (!$this->postTest) {
            $this->toast('error', 'Mohon simpan "Pengaturan Post-Test" (Judul, Durasi, dll) terlebih dahulu sebelum import soal.');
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
            $this->toast('error', 'Simpan Post-Test terlebih dahulu.');
            return;
        }

        if (empty(trim($this->bulkText))) {
            $this->toast('error', 'Teks tidak boleh kosong.');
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
            $this->toast('error', 'Tidak dapat menemukan pertanyaan yang valid. Pastikan format sesuai.');
            return;
        }

        // Save all questions. Nomor urut dihitung dari SEMUA soal (termasuk arsip) supaya tidak bentrok bila soal arsip dipulihkan.
        $maxOrder = $this->postTest->allQuestions()->max('order') ?? 0;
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
        $this->toast('success', "Berhasil mengimpor {$created} soal.");
    }

    public function openQuestionModal($questionId = null)
    {
        if (!$this->postTest && !$questionId) {
            $this->toast('error', 'Mohon simpan "Pengaturan Post-Test" (Judul, Durasi, dll) terlebih dahulu sebelum menambah soal.');
            return;
        }

        $this->resetErrorBag();
        $this->resetQuestionForm();

        if ($questionId) {
            $question = $this->postTest
                ? $this->postTest->questions()->reorder()->with('options')->whereKey($questionId)->first()
                : null;
            if (!$question && $this->postTest && $this->isArchivedQuestionOfThisTest($questionId)) {
                $this->toast('error', 'Soal arsip tidak dapat diubah. Pulihkan dulu bila ingin mengubahnya.');
                return;
            }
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
            $this->toast('error', 'Simpan Post-Test terlebih dahulu.');
            return;
        }

        // Soal yang diedit harus milik Post-Test ini dan AKTIF (id soal arsip yang dipalsukan jatuh ke "tidak ditemukan")
        $existing = null;
        if ($this->editingQuestionId) {
            $existing = $this->postTest->questions()->reorder()->whereKey($this->editingQuestionId)->first();
            if (!$existing) {
                $this->toast('error', 'Soal tidak ditemukan.');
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
                : ($this->postTest->allQuestions()->max('order') ?? 0) + 1,
        ])->save();

        if (!$optionsLocked) {
            $question->replaceOptions($this->options, (int) $this->correctOptionIndex);
        }

        $this->pruneStaleQuotas();
        $this->closeQuestionModal();
        $this->toast('success', $optionsLocked
            ? 'Soal disimpan. Opsi jawaban tidak diubah karena soal sudah dikerjakan peserta.'
            : 'Soal berhasil disimpan.');
    }

    public function deleteQuestion($questionId)
    {
        // Soal arsip yang belum pernah dikerjakan juga boleh dihapus, sehingga dicari lewat allQuestions().
        $question = $this->postTest
            ? $this->postTest->allQuestions()->reorder()->whereKey($questionId)->first()
            : null;
        if ($question) {
            if ($question->isUsedInCompletedAttempt()) {
                $this->toast('error', 'Soal ini sudah tercatat pada percobaan peserta yang selesai, sehingga tidak dapat dihapus (bukti asesmen).'.(PostTestArchiveSchema::ready() ? ' Gunakan Arsipkan agar soal tidak diundi lagi.' : ''));
                return;
            }

            // L-10: soal ARSIP yang masih ada di snapshot percobaan peserta yang belum selesai tidak boleh dihapus: baris snapshot
            // ikut terhapus (cascade) dan soal serta total poin percobaan itu berubah di tengah ujian. Mengarsipkan aman; hapus
            // setelah percobaan selesai. Aturan hapus soal AKTIF tidak diubah (tes lama test_in_progress_attempt_does_not_lock_question).
            if ($question->isArchived() && $question->isUsedInRunningAttempt()) {
                $this->toast('error', 'Soal arsip ini masih ada di percobaan peserta yang sedang berjalan sehingga belum bisa dihapus. Biarkan tetap diarsipkan; hapus setelah percobaan itu selesai.');
                return;
            }

            $question->delete();
            $this->selectedQuestionIds = array_values(array_diff(array_map('intval', $this->selectedQuestionIds), [(int) $questionId]));
            $this->pruneStaleQuotas();
            $this->toast('success', 'Soal berhasil dihapus.');
        }
    }

    // ---------------------------------------------------------------- Arsip soal (L-10)

    /** Notifikasi `fixed` di layar (komponen <x-admin.toast> di layout admin): terlihat tanpa scroll, juga pada daftar yang panjang. */
    protected function toast(string $type, string $message): void
    {
        $this->dispatch('toast', type: $type, message: $message, url: null, urlLabel: null);
    }

    /** Soal arsip milik Post-Test INI (id dari klien dicocokkan ulang ke soal Post-Test ini, bukan dipercaya). */
    protected function isArchivedQuestionOfThisTest($questionId): bool
    {
        return is_scalar($questionId)
            && PostTestArchiveSchema::ready()
            && $this->postTest->allQuestions()->reorder()->whereKey((int) $questionId)->whereNotNull('archived_at')->exists();
    }

    /** @return \Illuminate\Support\Collection<int,int> id bersih dari klien: hanya bilangan bulat positif yang unik. */
    protected function cleanIds($ids)
    {
        $daftar = $ids instanceof \Illuminate\Support\Collection ? $ids->all() : (is_array($ids) ? $ids : [$ids]);

        return collect($daftar)
            ->filter(fn ($id) => is_scalar($id))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();
    }

    public function setStatusFilter(string $filter): void
    {
        $this->statusFilter = ($filter === 'arsip' && PostTestArchiveSchema::ready()) ? 'arsip' : 'aktif';
        $this->selectedQuestionIds = [];
    }

    /** Nilai statusFilter yang dipalsukan klien dibersihkan; mengganti filter mengosongkan pilihan (aksi massal tidak mencampur aktif dan arsip). */
    public function updatedStatusFilter($value): void
    {
        $this->setStatusFilter((string) $value);
    }

    public function archiveQuestion($questionId): void
    {
        $this->archiveQuestions($this->cleanIds($questionId));
    }

    public function archiveSelected(): void
    {
        $this->archiveQuestions($this->cleanIds($this->selectedQuestionIds));
        $this->selectedQuestionIds = [];
    }

    /**
     * Arsipkan soal AKTIF Post-Test ini. Soal yang sudah dikerjakan (terkunci) maupun belum boleh diarsipkan; arsip tidak menghapus
     * apa pun, jadi nilai dan ulasan percobaan lama tetap utuh. Satu UPDATE atomik, lalu kuota manual yang melebihi pool aktif dibuang
     * (konsisten dengan hapus/pindah soal).
     */
    protected function archiveQuestions($ids): void
    {
        if (!$this->postTest) {
            return;
        }
        if (!PostTestArchiveSchema::ready()) {
            $this->toast('error', 'Fitur arsip belum aktif: migrasi database belum dijalankan.');
            return;
        }

        $ids = $this->cleanIds($ids);
        if ($ids->isEmpty()) {
            $this->toast('error', 'Pilih soal yang akan diarsipkan.');
            return;
        }

        // Percobaan ulang bila basis data membatalkan transaksi karena kebuntuan (deadlock, SQLSTATE 40001): UPDATE massal ini bisa
        // berpapasan dengan peserta yang sedang memulai percobaan (snapshot soal mengunci baris soal yang sama). Transaksi dibatalkan
        // utuh sehingga mengulang aman; setelah tiga kali gagal galatnya dilempar apa adanya.
        $archived = DB::transaction(function () use ($ids) {
            $n = $this->postTest->allQuestions()->reorder()->whereIn('id', $ids)->whereNull('archived_at')
                ->update(['archived_at' => now(), 'archived_by' => auth()->id()]);
            $this->pruneStaleQuotas();

            return $n;
        }, self::TRANSACTION_ATTEMPTS);

        $archived > 0
            ? $this->toast('success', "{$archived} soal diarsipkan. Soal arsip tidak diundi lagi pada percobaan baru dan tidak dihitung di pool/kuota; nilai dan ulasan percobaan lama tetap utuh.")
            : $this->toast('error', 'Tidak ada soal aktif yang cocok untuk diarsipkan.');
    }

    public function restoreQuestion($questionId): void
    {
        $this->restoreQuestions($this->cleanIds($questionId));
    }

    public function restoreSelected(): void
    {
        // Soal yang ditolak (arsip tanpa UK dan belum ada UK tujuan) tetap terpilih supaya admin cukup memilih UK tujuan lalu
        // menekan Pulihkan lagi; soal yang berhasil dipulihkan keluar dari pilihan.
        $this->selectedQuestionIds = $this->restoreQuestions($this->cleanIds($this->selectedQuestionIds))->all();
    }

    /**
     * Pulihkan soal arsip: kembali ke pengundian percobaan baru, di urutan paling akhir (nomor urut baru di atas semua soal, jadi
     * tidak pernah kembar dengan soal aktif yang sudah diurut ulang selama soal ini diarsipkan).
     *
     * Jebakan: soal arsip yang modulnya sudah dihapus punya course_module_id NULL. Pada kursus yang punya UK, soal "belum
     * dipetakan" SELALU ikut di tiap percobaan, jadi memulihkannya tanpa UK diam-diam menjadikannya soal wajib semua peserta.
     * Karena itu pemulihan soal tanpa UK wajib memilih UK tujuan (kotak "UK tujuan"); soal dipetakan dan dipulihkan dalam satu
     * transaksi. Pada pemulihan massal, soal yang UK-nya masih ada tetap dipulihkan dan hanya soal tanpa UK yang ditolak.
     *
     * @return \Illuminate\Support\Collection<int,int> id soal yang DITOLAK (tidak dipulihkan karena butuh UK tujuan)
     */
    protected function restoreQuestions($ids)
    {
        if (!$this->postTest || !PostTestArchiveSchema::ready()) {
            return collect();
        }

        $ids = $this->cleanIds($ids);
        $rows = $this->postTest->allQuestions()->reorder()->whereIn('id', $ids)->whereNotNull('archived_at')->orderBy('order')->orderBy('id')
            ->get(['id', 'course_module_id']);
        if ($rows->isEmpty()) {
            $this->toast('error', 'Pilih soal arsip yang akan dipulihkan.');
            return collect();
        }

        $orphans = $rows->whereNull('course_module_id')->pluck('id');
        $target = null;
        $ditolak = collect();
        if ($orphans->isNotEmpty() && $this->courseHasModules()) {
            if (blank($this->moveTargetModuleId) || $this->moveTargetModuleId === 'none' || !$this->moduleBelongsToCourse($this->moveTargetModuleId)) {
                // Tanpa UK tujuan yang sah: soal yatim ditolak, soal lain (UK-nya masih ada) tetap dipulihkan.
                $ditolak = $orphans->values();
                $rows = $rows->reject(fn ($r) => $ditolak->contains($r->id))->values();
                if ($rows->isEmpty()) {
                    $this->toast('error', 'Soal arsip ini tidak lagi terkait UK (modulnya sudah dihapus). Pilih UK tujuan di kotak "UK tujuan" lalu pulihkan lagi.');
                    return $ditolak;
                }
                $orphans = collect();
            } else {
                $target = (int) $this->moveTargetModuleId;
            }
        }

        DB::transaction(function () use ($rows, $orphans, $target) {
            if ($target !== null) {
                $this->postTest->allQuestions()->reorder()->whereIn('id', $orphans)->update(['course_module_id' => $target]);
            }

            // Nomor urut: di atas SEMUA soal (aktif maupun arsip), mengikuti urutan lama di antara soal yang dipulihkan.
            $urut = (int) $this->postTest->allQuestions()->reorder()->max('order');
            foreach ($rows as $row) {
                $this->postTest->allQuestions()->reorder()->whereKey($row->id)->whereNotNull('archived_at')
                    ->update(['archived_at' => null, 'archived_by' => null, 'order' => ++$urut]);
            }
        }, self::TRANSACTION_ATTEMPTS);

        $this->toast('success', "{$rows->count()} soal dipulihkan dan kembali masuk pengundian percobaan baru.");
        if ($ditolak->isNotEmpty()) {
            $this->toast('error', "{$ditolak->count()} soal arsip tidak dipulihkan: UK-nya sudah dihapus. Pilih UK tujuan di kotak \"UK tujuan\" lalu pulihkan lagi.");
        }

        return $ditolak;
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
        // Satu kueri untuk SEMUA soal, lalu dipartisi aktif/arsip di PHP supaya keduanya konsisten pada satu potret data.
        $archiveReady = PostTestArchiveSchema::ready();
        $everything = $this->postTest
            ? $this->postTest->allQuestions()->with('options')->orderBy('order')->get()
            : collect();
        $activeAll = $archiveReady ? $everything->whereNull('archived_at')->values() : $everything;
        $archivedAll = $archiveReady ? $everything->whereNotNull('archived_at')->values() : collect();
        $showArchive = $archiveReady && $this->statusFilter === 'arsip';

        // Pool, kuota, dan peringatan SELALU dari soal aktif; daftar yang tampil mengikuti filter.
        $questions = $showArchive ? $archivedAll : $activeAll;

        $poolSize = $activeAll->count();
        $modules = $this->course->modules()->get(['id', 'title', 'order']);
        $moduleBankActive = $this->postTest ? $activeAll->whereNotNull('course_module_id')->isNotEmpty() : false;

        $plan = $moduleBankActive
            ? collect($this->postTest->moduleQuotaPlan())->keyBy('module_id')
            : collect();

        // L-11: ringkasan mode "total dibagi rata" (jumlah per percobaan terisi + ada soal terpetakan) dari rencana yang SAMA dengan
        // pengundian, jadi angka di layar = jumlah soal di snapshot peserta. null bila mode itu tidak berlaku.
        $totalSummary = $moduleBankActive ? $this->postTest->totalQuotaSummary($plan->values()->all()) : null;

        // Kelompokkan soal per UK: semua UK kursus (termasuk yang kosong), lalu soal yang belum dipetakan
        $byModule = $questions->groupBy(fn ($q) => (int) ($q->course_module_id ?? 0));
        $activeBy = $activeAll->groupBy(fn ($q) => (int) ($q->course_module_id ?? 0));
        $sections = [];
        foreach ($modules as $module) {
            $group = $byModule->get($module->id, collect());
            if ($showArchive && $group->isEmpty()) {
                continue; // tab Arsip: hanya UK yang punya soal arsip
            }
            $row = $plan->get($module->id);
            $sections[] = [
                'module_id' => $module->id,
                'title' => $module->title,
                'questions' => $group,
                'pool' => $activeBy->get($module->id, collect())->count(),
                'quota' => $row['quota'] ?? null,
                'manual' => $row['manual'] ?? false,
            ];
        }
        $unmapped = $byModule->get(0, collect());
        $unmappedActive = $activeBy->get(0, collect())->count();
        if ($unmapped->isNotEmpty()) {
            $sections[] = [
                'module_id' => 0,
                'title' => $showArchive
                    ? 'Tanpa UK (belum dipetakan atau modulnya dihapus)'
                    : ($modules->count() > 0 ? 'Belum dipetakan ke UK' : 'Semua Soal'),
                'questions' => $unmapped,
                'pool' => $unmappedActive,
                'quota' => $unmappedActive,
                'manual' => false,
            ];
        }

        return view('livewire.admin.post-test-manager', [
            'questions' => $questions,
            'poolSize' => $poolSize,
            'modules' => $modules,
            'sections' => $sections,
            'moduleBankActive' => $moduleBankActive,
            'totalSummary' => $totalSummary,
            'lockedQuestionIds' => PostTestQuestion::usedInCompletedAttempts($questions->pluck('id')->all()),
            // Soal arsip yang masih ada di percobaan peserta yang belum selesai: tombol Hapus disembunyikan (hanya tab Arsip).
            'runningQuestionIds' => $showArchive ? PostTestQuestion::usedInRunningAttempts($questions->pluck('id')->all()) : [],
            'archiveReady' => $archiveReady,
            'showArchive' => $showArchive,
            'activeCount' => $activeAll->count(),
            'archivedCount' => $archivedAll->count(),
            'questionsPerAttempt' => $this->postTest ? $this->postTest->questionsPerAttempt() : 0,
            'unmappedCount' => $unmappedActive,
            'emptyModules' => $modules->filter(fn ($m) => $activeBy->get($m->id, collect())->isEmpty())->pluck('title')->all(),
            'effectiveBankCount' => $this->postTest?->effectiveBankCount(),
            'canEditMaxAttempts' => (bool) auth()->user()?->hasRole('admin'),
        ]);
    }
}
