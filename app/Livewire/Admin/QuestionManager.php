<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\MengotorisasiKursus;
use App\Models\Course;
use Livewire\Attributes\Locked;
use Livewire\Component;
use App\Models\Lesson;
use App\Models\Question;
use App\Models\QuestionOption;

class QuestionManager extends Component
{
    use MengotorisasiKursus;

    #[Locked]
    public Lesson $lesson;
    public $questions = [];
    public $showModal = false;
    public $showBulkModal = false;
    #[Locked]
    public $editingQuestionId = null;
    
    // Form fields
    public $questionText = '';
    public $options = [
        ['text' => '', 'is_correct' => false],
        ['text' => '', 'is_correct' => false],
        ['text' => '', 'is_correct' => false],
        ['text' => '', 'is_correct' => false],
    ];
    
    // Bulk import
    public $bulkText = '';

    protected $rules = [
        'questionText' => 'required|min:5',
        'options.*.text' => 'required|min:1',
    ];

    protected $messages = [
        'questionText.required' => 'Pertanyaan wajib diisi.',
        'options.*.text.required' => 'Semua opsi jawaban wajib diisi.',
    ];

    public function mount(Lesson $lesson)
    {
        $this->lesson = $lesson;

        // L-13a: Gate `kursus.kelola-isi` atas kursus pelajaran ini (admin, atau instruktur pemilik yang masih berperan
        // instruktur). Dicek ulang di SETIAP request lanjutan oleh trait MengotorisasiKursus, bukan hanya saat halaman dimuat.
        $this->otorisasiKursus();
        $this->loadQuestions();
    }

    /** Kursus pemilik pelajaran ini; dibaca dari DB (relasi dimuat ulang di tiap permintaan), bukan dari payload klien. */
    protected function kursusDiotorisasi(): Course
    {
        return $this->lesson->module->course;
    }

    public function loadQuestions()
    {
        $this->questions = $this->lesson->questions()->with('options')->orderBy('order')->get();
    }

    public function openModal()
    {
        $this->resetForm();
        $this->showModal = true;
    }

    public function closeModal()
    {
        $this->showModal = false;
        $this->resetForm();
    }

    public function resetForm()
    {
        $this->editingQuestionId = null;
        $this->questionText = '';
        $this->options = [
            ['text' => '', 'is_correct' => false],
            ['text' => '', 'is_correct' => false],
            ['text' => '', 'is_correct' => false],
            ['text' => '', 'is_correct' => false],
        ];
    }

    public function setCorrectOption($index)
    {
        foreach ($this->options as $i => $option) {
            $this->options[$i]['is_correct'] = ($i === $index);
        }
    }

    public function editQuestion($questionId)
    {
        $question = $this->lesson->questions()->with('options')->findOrFail($questionId);
        if ($question) {
            $this->editingQuestionId = $question->id;
            $this->questionText = $question->question_text;
            $this->options = $question->options->map(function ($opt) {
                return ['text' => $opt->option_text, 'is_correct' => $opt->is_correct];
            })->toArray();
            
            // Ensure we have 4 options
            while (count($this->options) < 4) {
                $this->options[] = ['text' => '', 'is_correct' => false];
            }
            
            $this->showModal = true;
        }
    }

    public function saveQuestion()
    {
        $this->validate();

        // Check at least one correct answer
        $hasCorrect = collect($this->options)->contains('is_correct', true);
        if (!$hasCorrect) {
            session()->flash('error', 'Pilih setidaknya satu jawaban benar.');
            return;
        }

        if ($this->editingQuestionId) {
            $question = $this->lesson->questions()->findOrFail($this->editingQuestionId);
            $question->update(['question_text' => $this->questionText]);
            
            // Delete old options and recreate
            $question->options()->delete();
        } else {
            $maxOrder = $this->lesson->questions()->max('order') ?? 0;
            $question = $this->lesson->questions()->create([
                'question_text' => $this->questionText,
                'order' => $maxOrder + 1,
            ]);
        }

        // Create options
        foreach ($this->options as $index => $opt) {
            if (!empty($opt['text'])) {
                $question->options()->create([
                    'option_text' => $opt['text'],
                    'is_correct' => $opt['is_correct'],
                    'order' => $index + 1,
                ]);
            }
        }

        $this->closeModal();
        $this->loadQuestions();
        session()->flash('message', 'Pertanyaan berhasil disimpan.');
    }

    public function deleteQuestion($questionId)
    {
        $this->lesson->questions()->whereKey($questionId)->first()?->delete();
        $this->loadQuestions();
        session()->flash('message', 'Pertanyaan berhasil dihapus.');
    }
    
    // Bulk Import Methods
    public function openBulkModal()
    {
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
        $maxOrder = $this->lesson->questions()->max('order') ?? 0;
        $created = 0;
        
        foreach ($questions as $q) {
            // Ensure at least one correct answer (default to first if none marked)
            $hasCorrect = collect($q['options'])->contains('is_correct', true);
            if (!$hasCorrect && !empty($q['options'])) {
                $firstKey = array_key_first($q['options']);
                $q['options'][$firstKey]['is_correct'] = true;
            }
            
            $maxOrder++;
            $question = $this->lesson->questions()->create([
                'question_text' => $q['question'],
                'order' => $maxOrder,
            ]);
            
            $optOrder = 1;
            foreach (['A', 'B', 'C', 'D'] as $letter) {
                if (isset($q['options'][$letter])) {
                    $question->options()->create([
                        'option_text' => $q['options'][$letter]['text'],
                        'is_correct' => $q['options'][$letter]['is_correct'],
                        'order' => $optOrder++,
                    ]);
                }
            }
            $created++;
        }
        
        $this->closeBulkModal();
        $this->loadQuestions();
        session()->flash('message', "Berhasil mengimpor {$created} pertanyaan.");
    }

    #[\Livewire\Attributes\Layout('layouts.admin')]
    public function render()
    {
        return view('livewire.admin.question-manager');
    }
}
