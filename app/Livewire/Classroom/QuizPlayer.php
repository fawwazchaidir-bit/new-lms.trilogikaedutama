<?php

namespace App\Livewire\Classroom;

use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

use function Livewire\store;

class QuizPlayer extends Component
{
    // Semua state dikunci: tidak bisa diubah dari console browser ($wire.set).
    // Status, skor, hitungan percobaan, dan flag akses selalu dihitung ulang dari database.
    #[Locked] public Lesson $lesson;
    #[Locked] public $questions = [];
    #[Locked] public $answers = []; // [question_id => selected_option_id] — hanya untuk tampilan; sumber kebenaran = tabel quiz_answers
    #[Locked] public $submitted = false;
    #[Locked] public $score = 0;
    #[Locked] public $passed = false;
    #[Locked] public $lastAttempt = null;

    // Quiz configuration
    #[Locked] public $currentAttempt = null;
    #[Locked] public $canRetry = true;
    #[Locked] public $remainingAttempts = null;
    #[Locked] public $noMoreAttempts = false;
    #[Locked] public $timeLimit = null;       // in seconds
    #[Locked] public $remainingTime = null;   // in seconds
    #[Locked] public $quizStarted = false;
    #[Locked] public $showAnswers = true;

    /** Toleransi latensi jaringan (detik) untuk jawaban/submit terakhir. */
    protected const GRACE_SECONDS = 15;

    /**
     * Request ini WAJIB dirender (penilaian atau resync dari DB terjadi). Hanya hidup selama satu request
     * (properti protected tidak ikut snapshot Livewire).
     */
    protected bool $wajibRender = false;

    /**
     * Pastikan hasil request ini sampai ke layar, apa pun urutan call di dalamnya. Livewire memakai SATU flag
     * skipRender per request: call Renderless (selectOption) yang ada di request yang sama, sebelum ataupun
     * sesudah penilaian, akan menelan render hasil. Klien Livewire menggabungkan call ke satu request bila sudah ada
     * request berjalan, jadi [selectOption, submitQuiz] / [submitQuiz, selectOption] bisa terjadi. Tanpa render,
     * penilaian di server sudah terjadi tetapi layar peserta tetap di kuis.
     */
    protected function pastikanRender(): void
    {
        $this->wajibRender = true;
        store($this)->set('skipRender', false); // mencabut skipRender dari call Renderless yang datang lebih dulu
    }

    /** Attempt milik user yang masih terbuka, diambil ulang dari DB. */
    protected function openAttempt(bool $lock = false): ?QuizAttempt
    {
        if (!$this->currentAttempt) {
            return null;
        }

        $query = QuizAttempt::whereKey($this->currentAttempt->id)
            ->where('user_id', Auth::id())
            ->where('lesson_id', $this->lesson->id)
            ->whereNull('completed_at');

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }

    /** Batas akhir attempt (null bila kuis tanpa batas waktu). */
    protected function deadlineFor(QuizAttempt $attempt): ?\Carbon\Carbon
    {
        if (!$this->lesson->quiz_time_limit || !$attempt->started_at) {
            return null;
        }

        return $attempt->started_at->copy()->addMinutes($this->lesson->quiz_time_limit);
    }

    /** Waktu sudah benar-benar habis (termasuk toleransi latensi)? */
    protected function isTimeUp(QuizAttempt $attempt): bool
    {
        $deadline = $this->deadlineFor($attempt);

        return $deadline && now()->greaterThan($deadline->copy()->addSeconds(self::GRACE_SECONDS));
    }

    /**
     * Himpunan soal yang dinilai SELALU dari soal yang terkunci di attempt (question_order di DB),
     * bukan dari $this->questions (C3-R1). Attempt lama tanpa question_order memakai semua soal lesson.
     */
    protected function lockedQuestionsFor(QuizAttempt $attempt)
    {
        $query = $this->lesson->questions()->with('options');
        $ids = array_filter((array) $attempt->question_order);

        if ($ids) {
            $query->whereIn('id', $ids);
        }

        return $query->get();
    }

    public function mount(Lesson $lesson)
    {
        $this->lesson = $lesson;
        $this->bootState();
    }

    /** Muat state awal dari DB (dipakai mount & saat tab usang perlu disinkronkan ulang). */
    protected function bootState(): void
    {
        $this->loadCanRetry();

        // Check for active (incomplete) attempt - resume if exists
        $this->loadActiveAttempt();

        if ($this->currentAttempt && !$this->currentAttempt->completed_at) {
            // Resume active attempt
            $this->quizStarted = true;
            $this->loadQuestions($this->currentAttempt->question_order);
            $this->loadSavedAnswers();
            $this->calculateRemainingTime();
        } else {
            // Show last completed attempt or prepare for new one
            $this->loadLastAttempt();
        }
    }

    /** Tab/request usang: attempt sudah selesai di tempat lain -> tampilkan keadaan sebenarnya dari DB. */
    protected function resyncFromDb(): void
    {
        $this->pastikanRender();

        $sedangMengerjakan = $this->currentAttempt !== null; // tab ini memang sedang mengerjakan sebuah attempt

        $this->quizStarted = false;
        $this->submitted = false;
        $this->currentAttempt = null;
        $this->answers = [];
        $this->questions = [];
        $this->score = 0;
        $this->passed = false;
        $this->bootState();

        // Attempt yang sedang dikerjakan tab ini sudah dinilai (mis. balasan submit hilang di jaringan) dan tidak ada attempt
        // terbuka lain: tampilkan hasil percobaan terakhir, jangan layar "Siap Mengerjakan Quiz?" (satu percobaan sudah terpakai).
        if ($sedangMengerjakan && !$this->quizStarted && !$this->submitted && $this->lastAttempt) {
            $this->tampilkanHasil($this->lastAttempt);
        }
    }

    /** Tampilkan layar hasil (skor, lulus/tidak, jawaban) dari attempt yang sudah selesai. */
    protected function tampilkanHasil(QuizAttempt $attempt): void
    {
        $this->submitted = true;
        $this->score = $attempt->score;
        $this->passed = (bool) $attempt->passed;
        $this->showAnswers = $this->lesson->shouldShowAnswers($this->passed);

        // Soal dengan urutan yang tersimpan di attempt, jawaban dari attempt itu untuk review
        $this->loadQuestions($attempt->question_order);
        $attemptAnswers = QuizAnswer::where('attempt_id', $attempt->id)->get();
        foreach ($attemptAnswers as $answer) {
            $this->answers[$answer->question_id] = $answer->selected_option_id;
        }
    }

    protected function loadCanRetry()
    {
        $this->canRetry = $this->lesson->userCanRetry(Auth::id());
        $this->remainingAttempts = $this->lesson->getRemainingAttempts(Auth::id());
        $this->noMoreAttempts = !$this->canRetry && !$this->passed;
    }

    protected function loadActiveAttempt()
    {
        // Find incomplete attempt
        $this->currentAttempt = QuizAttempt::where('user_id', Auth::id())
            ->where('lesson_id', $this->lesson->id)
            ->whereNull('completed_at')
            ->latest()
            ->first();
    }

    protected function loadQuestions($savedOrder = null)
    {
        // Load questions with options
        $query = $this->lesson->questions()->with('options');

        if ($savedOrder && is_array($savedOrder)) {
            // Himpunan soal dikunci per attempt: soal baru/terhapus tidak mengubah penyebut skor
            $query->whereIn('id', $savedOrder);
            // Use saved order
            $this->questions = $query->get()->sortBy(function ($q) use ($savedOrder) {
                $index = array_search($q->id, $savedOrder);
                return $index !== false ? $index : 999;
            })->values();
        } else {
            // Get questions and optionally shuffle
            $this->questions = $query->orderBy('order')->get();

            if ($this->lesson->shouldShuffleQuestions()) {
                $this->questions = $this->questions->shuffle();
            }
        }

        // Initialize answers array
        foreach ($this->questions as $question) {
            $this->answers[$question->id] = null;
        }
    }

    /** @return list<int> */
    protected function drawQuestionOrder(): array
    {
        $bank = $this->lesson->questions()->orderBy('id')->pluck('id');
        $limit = $this->lesson->quizQuestionCount($bank->count());
        $selected = $bank;

        if ($limit < $bank->count()) {
            $seen = $this->lesson->quizAttempts()
                ->where('user_id', Auth::id())
                ->whereNotNull('question_order')
                ->get(['question_order'])
                ->flatMap(fn (QuizAttempt $attempt) => (array) $attempt->question_order)
                ->map(fn ($id) => (int) $id)
                ->countBy();

            // Equally familiar questions start in random order; unseen questions sort first.
            $selected = $bank->shuffle()->sortBy(fn ($id) => $seen[$id] ?? 0)->take($limit);

            if (! $this->lesson->shouldShuffleQuestions()) {
                return $bank->intersect($selected)->values()->all();
            }
        }

        return ($this->lesson->shouldShuffleQuestions() ? $selected->shuffle() : $selected)->values()->all();
    }

    protected function loadSavedAnswers()
    {
        if ($this->currentAttempt) {
            $savedAnswers = QuizAnswer::where('attempt_id', $this->currentAttempt->id)->get();
            foreach ($savedAnswers as $answer) {
                $this->answers[$answer->question_id] = $answer->selected_option_id;
            }
        }
    }

    protected function loadLastAttempt()
    {
        $this->lastAttempt = QuizAttempt::where('user_id', Auth::id())
            ->where('lesson_id', $this->lesson->id)
            ->whereNotNull('completed_at')
            ->latest()
            ->first();

        // If user has a passing attempt, show results instead of questions
        if ($this->lastAttempt && $this->lastAttempt->passed) {
            $this->tampilkanHasil($this->lastAttempt);
        } elseif ($this->lastAttempt && !$this->canRetry) {
            // Show last attempt even if failed but no more retries
            $this->tampilkanHasil($this->lastAttempt);
        }
    }

    public function startQuiz()
    {
        // startQuiz mengubah layar (attempt dibuat / pesan batas percobaan): wajib dirender walau di request yang sama
        // ada call Renderless (selectOption) sebelum maupun sesudahnya.
        $this->pastikanRender();

        // Selalu hitung ulang dari DB, jangan percaya properti $canRetry dari client
        $this->loadCanRetry();

        $attempt = DB::transaction(function () {
            // Serialisasi per-user: dua request paralel tidak bisa membuka dua attempt sekaligus
            User::whereKey(Auth::id())->lockForUpdate()->first();

            // Masih ada attempt berjalan -> lanjutkan, jangan buat attempt baru (reset timer / lewati batas percobaan)
            $inProgress = QuizAttempt::where('user_id', Auth::id())
                ->where('lesson_id', $this->lesson->id)
                ->whereNull('completed_at')
                ->latest()
                ->first();
            if ($inProgress) {
                return $inProgress;
            }

            if (!$this->lesson->userCanRetry(Auth::id())) {
                return null;
            }

            return QuizAttempt::create([
                'user_id' => Auth::id(),
                'lesson_id' => $this->lesson->id,
                'started_at' => now(),
                'question_order' => $this->drawQuestionOrder(),
            ]);
        });

        if (!$attempt) {
            session()->flash('error', 'Anda telah mencapai batas maksimal percobaan.');
            return;
        }

        $this->currentAttempt = $attempt;
        // Soal selalu mengikuti urutan yang terkunci di attempt; jawaban dari DB
        $this->answers = [];
        $this->loadQuestions($attempt->question_order);
        $this->loadSavedAnswers();

        $this->quizStarted = true;
        $this->submitted = false;
        $this->calculateRemainingTime();

        if ($this->timeLimit && $this->currentAttempt) {
            $this->dispatch('quiz-started', timeLimit: $this->timeLimit, remainingTime: $this->remainingTime);
        }
    }

    protected function calculateRemainingTime()
    {
        if ($this->lesson->quiz_time_limit && $this->currentAttempt && $this->currentAttempt->started_at) {
            $deadline = $this->deadlineFor($this->currentAttempt);
            $this->timeLimit = $this->lesson->quiz_time_limit * 60; // convert to seconds
            // diffInSeconds bertanda (deadline - sekarang); jangan pakai arah sebaliknya
            $this->remainingTime = max(0, (int) now()->diffInSeconds($deadline, false));

            // If time already expired, auto submit
            if ($this->remainingTime <= 0) {
                $this->timeExpired();
            }
        }
    }

    // Tampilan kuis sepenuhnya dikendalikan Alpine; method ini hanya menyimpan jawaban ke quiz_answers.
    // Tanpa #[Renderless], Livewire merender ulang komponen dan me-morph DOM: tombol Submit yang dirender Alpine
    // tertimpa dan state navigasi kembali ke soal pertama, sehingga peserta terjebak di soal terakhir.
    #[Renderless]
    public function selectOption($questionId, $optionId)
    {
        // #[Renderless] menyalakan skipRender SEBELUM method ini berjalan. Bila di request yang sama penilaian/resync
        // sudah terjadi (call [submitQuiz, selectOption]), hasilnya tetap wajib dirender.
        if ($this->wajibRender) {
            store($this)->set('skipRender', false);
        }

        if ($this->submitted) {
            return;
        }

        // Seluruh pengecekan + penulisan berlangsung dalam SATU transaksi dengan baris attempt terkunci (FOR UPDATE), sama
        // seperti gradeAttempt(). Tanpa itu, selectOption paralel yang lolos cek "attempt belum selesai" sebelum penilaian
        // commit bisa menulis SESUDAH penilaian: jawaban berubah setelah dinilai (is_correct/skor basi) atau terbentuk baris
        // ganda untuk soal yang sama. Dengan kunci, penulisan per attempt berurutan dan menunggu penilaian yang sedang berjalan.
        DB::transaction(function () use ($questionId, $optionId) {
            $attempt = $this->openAttempt(true);
            if (!$attempt || $this->isTimeUp($attempt)) {
                return;
            }

            $question = collect($this->questions)->firstWhere('id', (int) $questionId);
            if (!$question || !$question->options->contains('id', (int) $optionId)) {
                return; // soal/opsi bukan bagian dari kuis ini
            }

            $this->answers[$question->id] = (int) $optionId;

            // Save answer immediately (for page refresh persistence)
            QuizAnswer::updateOrCreate(
                [
                    'attempt_id' => $attempt->id,
                    'question_id' => $question->id,
                ],
                [
                    'selected_option_id' => (int) $optionId,
                    'is_correct' => false, // Will be calculated on submit
                ]
            );
        });
    }

    public function timeExpired()
    {
        // Dipanggil timer client. Server memutuskan sendiri: hanya menutup attempt
        // bila batas waktu memang sudah (hampir) habis menurut jam server.
        if ($this->submitted) {
            return;
        }

        $attempt = $this->openAttempt();
        if (!$attempt) {
            $this->resyncFromDb();
            return;
        }

        $deadline = $this->deadlineFor($attempt);
        if (!$deadline) {
            return; // kuis tanpa batas waktu
        }

        if (now()->lessThan($deadline->copy()->subSeconds(5))) {
            // Client terlalu cepat / jam client salah: sinkronkan ulang, jangan submit
            $this->remainingTime = max(0, (int) now()->diffInSeconds($deadline, false));
            return;
        }

        $this->gradeAttempt($attempt);
    }

    public function submitQuiz($forceSubmit = false)
    {
        // $forceSubmit dari client diabaikan; hanya waktu server yang menentukan
        if ($this->submitted) {
            return;
        }

        $attempt = $this->openAttempt();
        if (!$attempt) {
            $this->resyncFromDb(); // tidak ada attempt terbuka -> tolak submit ulang, tampilkan keadaan sebenarnya
            return;
        }

        if (!$this->isTimeUp($attempt)) {
            // Sumber kebenaran = jawaban yang tersimpan di DB lewat selectOption()
            $answers = QuizAnswer::where('attempt_id', $attempt->id)
                ->pluck('selected_option_id', 'question_id')->toArray();

            $missing = $this->lockedQuestionsFor($attempt)
                ->filter(fn ($q) => empty($answers[$q->id]))
                ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

            if ($missing) {
                // Tanpa render ulang (render ulang me-reset navigasi Alpine). Browser diberi tahu soal mana
                // yang belum tersimpan di server, lalu menandai dan membuka soal tersebut.
                if (!$this->wajibRender) {
                    $this->skipRender();
                }
                $this->dispatch('quiz-answers-missing', ids: $missing);
                return;
            }
        }

        $this->gradeAttempt($attempt);
    }

    /**
     * Nilai attempt dari jawaban yang tersimpan di DB. Aman dipanggil paralel:
     * baris attempt dikunci dan hanya attempt terbuka yang bisa dinilai (sekali).
     */
    protected function gradeAttempt(QuizAttempt $attempt): void
    {
        $graded = DB::transaction(function () use ($attempt) {
            $locked = QuizAttempt::whereKey($attempt->id)
                ->where('user_id', Auth::id())
                ->whereNull('completed_at')
                ->lockForUpdate()
                ->first();
            if (!$locked) {
                return false;
            }

            $saved = QuizAnswer::where('attempt_id', $locked->id)
                ->pluck('selected_option_id', 'question_id')->toArray();

            $questions = $this->lockedQuestionsFor($locked);
            $totalQuestions = $questions->count();
            $correctAnswers = 0;
            $this->answers = [];

            foreach ($questions as $question) {
                $selectedOptionId = $saved[$question->id] ?? null;
                // Opsi harus milik soal ini
                if ($selectedOptionId && !$question->options->contains('id', (int) $selectedOptionId)) {
                    $selectedOptionId = null;
                }

                $correctOption = $question->options->where('is_correct', true)->first();
                $isCorrect = $selectedOptionId && $selectedOptionId == $correctOption?->id;
                if ($isCorrect) {
                    $correctAnswers++;
                }

                $this->answers[$question->id] = $selectedOptionId;

                if ($selectedOptionId) {
                    QuizAnswer::updateOrCreate(
                        ['attempt_id' => $locked->id, 'question_id' => $question->id],
                        ['selected_option_id' => $selectedOptionId, 'is_correct' => $isCorrect]
                    );
                }
            }

            // Calculate percentage score
            $this->score = $totalQuestions > 0 ? round(($correctAnswers / $totalQuestions) * 100) : 0;
            $this->passed = $this->score >= ($this->lesson->passing_score ?? 70);

            $locked->update([
                'score' => $this->score,
                'passed' => $this->passed,
                'completed_at' => now(),
            ]);

            // Mark lesson as complete based on quiz_complete_on setting
            $completeOn = $this->lesson->quiz_complete_on ?? 'pass';
            if ($completeOn === 'submission' || $this->passed) {
                LessonProgress::updateOrCreate(
                    [
                        'user_id' => Auth::id(),
                        'lesson_id' => $this->lesson->id,
                    ],
                    [
                        'is_completed' => true,
                        'completed_at' => now(),
                    ]
                );
            }

            $this->currentAttempt = $locked;

            return true;
        });

        if (!$graded) {
            $this->resyncFromDb(); // sudah dinilai di request/tab lain
            return;
        }

        $this->pastikanRender();

        $this->submitted = true;
        $this->lastAttempt = $this->currentAttempt;
        $this->showAnswers = $this->lesson->shouldShowAnswers($this->passed);

        // Award points for passing quiz
        if ($this->passed) {
            app(\App\Services\PointService::class)->awardQuizPass(Auth::id(), $this->lesson->id);
        }

        // Update retry status
        $this->loadCanRetry();

        // Dispatch event to clear localStorage
        $this->dispatch('quiz-submitted');
    }

    public function retryQuiz()
    {
        $this->pastikanRender(); // sama seperti startQuiz(): layar berubah (kuis baru / pesan batas percobaan)

        // Selalu hitung ulang dari DB, jangan percaya properti $canRetry dari client
        if (!$this->lesson->userCanRetry(Auth::id())) {
            session()->flash('error', 'Anda telah mencapai batas maksimal percobaan.');
            return;
        }

        $this->submitted = false;
        $this->score = 0;
        $this->passed = false;
        $this->quizStarted = false;
        $this->currentAttempt = null;
        $this->answers = [];

        // Start fresh quiz
        $this->startQuiz();
    }

    public function render()
    {
        return view('livewire.classroom.quiz-player');
    }
}
