<?php

namespace App\Livewire\Admin;

use App\Models\Course;
use App\Models\PostTest;
use App\Models\PostTestQuestion;
use App\Models\PostTestOption;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;

class PreTestManager extends Component
{
    /** L-11: dikunci (pola PostTestManager). Kursus dan Pre-Test yang dikelola hanya boleh diatur server, tidak dari klien. */
    #[Locked]
    public Course $course;

    #[Locked]
    public ?PostTest $preTest = null;
    
    // Pre-Test form
    public $title = '';
    public $description = '';
    public $duration_minutes = null;
    public $passing_score = 60;
    public $shuffle_questions = true;
    public $shuffle_options = true;
    public $is_active = true;

    /**
     * L-11: jumlah soal yang diterima tiap peserta dari bank Pre-Test ini. Kosong (null) = semua soal. Properti publik (bisa
     * dipalsukan klien): selalu divalidasi ulang di savePreTest(). Pre-Test tidak punya jumlah otomatis ±70% (hanya satu percobaan).
     */
    public $random_questions_count = null;
    
    // Question form
    public $showQuestionModal = false;
    public $editingQuestionId = null;
    public $questionText = '';
    public $questionPoint = 1;
    public $options = [];
    public $correctOptionIndex = 0;

    /** Opsi soal terkunci (soal sudah dikerjakan peserta). Hanya diatur server; dihitung ulang saat simpan. */
    #[Locked]
    public bool $optionsLocked = false;
    
    // Bulk import
    public $showBulkModal = false;
    public $bulkText = '';
    
    public function mount(Course $course)
    {
        $user = auth()->user();
        if (!$user || (!$user->hasRole('admin') && $course->instructor_id !== $user->id)) {
            abort(403, 'Unauthorized action.');
        }

        $this->course = $course;
        $this->loadPreTest();
    }

    /**
     * L-11 (menutup K17): kepemilikan kursus dibaca ulang di SETIAP permintaan Livewire lanjutan, bukan hanya saat halaman
     * dimuat (pola PostTestManager). Snapshot dan properti publik tidak tepercaya: instruktur lain yang memegang snapshot, atau
     * instruktur yang kepemilikannya/perannya dicabut di tengah sesi, tidak boleh lagi mengubah pengaturan atau soal Pre-Test.
     *
     * Sedikit lebih ketat daripada PostTestManager (usulan L11-U6): pemilik kursus harus MASIH berperan instruktur. Tanpa itu,
     * pengguna yang perannya dicabut (diturunkan menjadi siswa) tetapi masih tercatat sebagai instructor_id lolos dan terus bisa
     * menghapus soal dari snapshot lamanya. Halaman ini hanya dapat dibuka admin/instruktur (middleware rute), sehingga pemilik
     * yang sah tidak terpengaruh.
     */
    public function hydrate(): void
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->hasRole('admin') || ($user->hasRole('instructor') && $this->course->instructor_id === $user->id)),
            403,
            'Unauthorized action.'
        );
    }
    
    public function loadPreTest()
    {
        $this->preTest = $this->course->preTest;
        
        if ($this->preTest) {
            $this->title = $this->preTest->title;
            $this->description = $this->preTest->description ?? '';
            $this->duration_minutes = $this->preTest->duration_minutes;
            $this->passing_score = $this->preTest->passing_score;
            $this->shuffle_questions = $this->preTest->shuffle_questions;
            $this->shuffle_options = $this->preTest->shuffle_options;
            $this->is_active = $this->preTest->is_active;
            $this->random_questions_count = $this->preTest->random_questions_count;
        } else {
            $this->title = 'Pre-Test ' . $this->course->title;
        }
    }
    
    public function savePreTest()
    {
        $this->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'duration_minutes' => 'nullable|integer|min:1',
            'passing_score' => 'required|integer|min:0|max:100',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'is_active' => 'boolean',
            // Plafon 4294967295 hanya pagar teknis kolom (unsigned integer), supaya angka raksasa menjadi galat validasi, bukan galat
            // basis data (500), saat bank masih kosong. Batas yang bermakna adalah jumlah bank (dibandingkan di bawah).
            'random_questions_count' => 'nullable|integer|min:1|max:4294967295',
        ], [], ['random_questions_count' => 'Jumlah soal per peserta']);

        // L-11: kolom kosong = semua soal (null). "0"/negatif/desimal/bukan angka sudah ditolak aturan di atas.
        $jumlahPerPeserta = filled($this->random_questions_count) ? (int) $this->random_questions_count : null;

        // Bank = soal AKTIF (questions(); soal arsip L-10 tidak diundi), yaitu hitungan yang sama dengan effectiveBankCount().
        // Dibaca ulang dari DB (bukan dari $this->preTest yang bisa basi bila Pre-Test baru dibuat di tab/admin lain).
        // Bank kosong: nilai boleh disimpan tanpa pembandingan. Nilai sama dengan bank boleh (artinya semua soal).
        $bank = $this->course->preTest()->first()?->questions()->count() ?? 0;
        if ($jumlahPerPeserta !== null && $bank > 0 && $jumlahPerPeserta > $bank) {
            $this->addError('random_questions_count', "Tidak boleh lebih dari jumlah soal di bank ({$bank}).");
            return;
        }
        
        $this->preTest = PostTest::updateOrCreate(
            [
                'course_id' => $this->course->id,
                'type' => 'pre_test',
            ],
            [
                'title' => $this->title,
                'description' => $this->description,
                'duration_minutes' => $this->duration_minutes,
                'allow_retry' => false, // Pre-test: always no retry
                'passing_score' => $this->passing_score,
                'shuffle_questions' => $this->shuffle_questions,
                'shuffle_options' => $this->shuffle_options,
                'is_active' => $this->is_active,
                'random_questions_count' => $jumlahPerPeserta,
            ]
        );

        // Cerminkan nilai yang benar-benar tersimpan (string kosong -> null, "4" -> 4) ke kolom form.
        $this->random_questions_count = $this->preTest->random_questions_count;
        
        session()->flash('success', 'Pre-Test berhasil disimpan.');
    }
    
    // Bulk Import Methods
    public function openBulkModal()
    {
        if (!$this->preTest) {
            session()->flash('error', 'Mohon simpan "Pengaturan Pre-Test" (Judul, Durasi, dll) terlebih dahulu sebelum import soal.');
            return;
        }
        $this->bulkText = '';
        $this->showBulkModal = true;
    }
    
    public function closeBulkModal()
    {
        $this->showBulkModal = false;
        $this->bulkText = '';
    }
    
    public function processBulkImport()
    {
        if (!$this->preTest) {
            session()->flash('error', 'Simpan Pre-Test terlebih dahulu.');
            return;
        }
        
        if (empty(trim($this->bulkText))) {
            session()->flash('error', 'Teks tidak boleh kosong.');
            return;
        }
        
        $lines = preg_split('/\r\n|\r|\n/', trim($this->bulkText));
        $questions = [];
        $currentQuestion = null;
        $currentOptions = [];        $optionCounter = 0;        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // Check if line is an option (starts with A. B. C. D. or A) B) etc)
            if (preg_match('/^([A-Da-d])[.)\]:]\s*(.+)/', $line, $matches)) {
                $letter = strtoupper($matches[1]);
                $optionText = trim($matches[2]);
                $isCorrect = false;
                
                // Check if marked as correct with * or [benar] or (benar)
                if (preg_match('/\*$/', $optionText) || 
                    preg_match('/\[benar\]$/i', $optionText) || 
                    preg_match('/\(benar\)$/i', $optionText) ||
                    preg_match('/\[correct\]$/i', $optionText)) {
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
                if (preg_match('/\*$/', $optionText) || 
                    preg_match('/\[benar\]$/i', $optionText) || 
                    preg_match('/\(benar\)$/i', $optionText) ||
                    preg_match('/\[correct\]$/i', $optionText)) {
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
            }
            else {
                // If we have a previous question, save it
                if ($currentQuestion && count($currentOptions) >= 2) {
                    $questions[] = [
                        'question' => $currentQuestion,
                        'options' => $currentOptions
                    ];
                }
                
                // Start new question - remove leading number if present
                $currentQuestion = preg_replace('/^\d+[.):]\s*/', '', $line);
                $currentOptions = [];                $optionCounter = 0;            }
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
        $maxOrder = $this->preTest->questions()->max('order') ?? 0;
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
                'post_test_id' => $this->preTest->id,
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
        if (!$this->preTest && !$questionId) {
            session()->flash('error', 'Mohon simpan "Pengaturan Pre-Test" (Judul, Durasi, dll) terlebih dahulu sebelum menambah soal.');
            return;
        }

        $this->resetQuestionForm();
        
        if ($questionId) {
            $question = $this->preTest
                ? $this->preTest->questions()->reorder()->with('options')->whereKey($questionId)->first()
                : null;
            if ($question) {
                $this->editingQuestionId = $question->id;
                $this->questionText = $question->question_text;
                $this->questionPoint = $question->point;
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
        $this->showQuestionModal = false;
        $this->resetQuestionForm();
    }
    
    public function resetQuestionForm()
    {
        $this->editingQuestionId = null;
        $this->questionText = '';
        $this->questionPoint = 1;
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
        if (!$this->preTest) {
            session()->flash('error', 'Simpan Pre-Test terlebih dahulu.');
            return;
        }

        // Soal yang diedit harus milik Pre-Test ini
        $existing = null;
        if ($this->editingQuestionId) {
            $existing = $this->preTest->questions()->reorder()->whereKey($this->editingQuestionId)->first();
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

        $question = $existing ?? new PostTestQuestion(['post_test_id' => $this->preTest->id]);
        $question->fill([
            'question_text' => $this->questionText,
            // Poin soal yang sudah dikerjakan dikunci (bobot penilaian peserta lain tidak boleh bergeser)
            'point' => $optionsLocked ? $existing->point : $this->questionPoint,
            'order' => $existing ? $existing->order : ($this->preTest->questions()->max('order') ?? 0) + 1,
        ])->save();

        if (!$optionsLocked) {
            $question->replaceOptions($this->options, (int) $this->correctOptionIndex);
        }

        $this->closeQuestionModal();
        session()->flash('success', $optionsLocked
            ? 'Soal disimpan. Opsi jawaban tidak diubah karena soal sudah dikerjakan peserta.'
            : 'Soal berhasil disimpan.');
    }

    public function deleteQuestion($questionId)
    {
        $question = $this->preTest
            ? $this->preTest->questions()->reorder()->whereKey($questionId)->first()
            : null;
        if ($question) {
            if ($question->isUsedInCompletedAttempt()) {
                session()->flash('error', 'Soal ini sudah tercatat pada percobaan peserta yang selesai, sehingga tidak dapat dihapus (bukti asesmen).');
                return;
            }

            $question->delete();
            session()->flash('success', 'Soal berhasil dihapus.');
        }
    }
    
    public function updateQuestionOrder($orderedIds)
    {
        if (!$this->preTest || !is_array($orderedIds)) {
            return;
        }

        foreach (array_values($orderedIds) as $index => $id) {
            $this->preTest->questions()->reorder()->whereKey((int) $id)->update(['order' => $index]);
        }
    }
    
    #[Layout('layouts.admin')]
    public function render()
    {
        $questions = $this->preTest 
            ? $this->preTest->questions()->with('options')->orderBy('order')->get() 
            : collect();
            
        return view('livewire.admin.pre-test-manager', [
            'questions' => $questions,
            // L-11: jumlah bank (soal aktif, sama dengan daftar di atas) dan jumlah per peserta yang berlaku, untuk status di form.
            'poolSize' => $questions->count(),
            'effectiveBankCount' => $this->preTest?->effectiveBankCount(),
        ]);
    }
}
