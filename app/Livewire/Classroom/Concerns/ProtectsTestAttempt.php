<?php

namespace App\Livewire\Classroom\Concerns;

use App\Models\PostTestAnswer;
use App\Models\PostTestAttempt;
use App\Models\PostTest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\User;

/**
 * Pengaman bersama untuk PostTestPlayer & PreTestPlayer (audit C2).
 *
 * Prinsip: state penting (questions, currentAttempt, submitted, score, ...) dikunci
 * dengan #[Locked] di komponen, dan setiap aksi selalu memverifikasi attempt langsung
 * dari database (milik user, belum selesai, belum lewat batas waktu).
 */
trait ProtectsTestAttempt
{
    /** Toleransi latensi jaringan (detik) agar jawaban terakhir saat auto-submit tidak hilang. */
    protected int $deadlineGraceSeconds = 10;

    /** Attempt milik user yang masih terbuka, diambil ulang dari DB. */
    protected function openAttempt(bool $lock = false): ?PostTestAttempt
    {
        if (!$this->currentAttempt) {
            return null;
        }

        $query = PostTestAttempt::whereKey($this->currentAttempt->id)
            ->where('user_id', Auth::id())
            ->whereNull('completed_at');

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }

    /** Masih boleh menerima jawaban (belum lewat batas waktu + toleransi)? */
    protected function acceptsAnswers(PostTestAttempt $attempt): bool
    {
        $duration = $attempt->postTest->duration_minutes;
        if (!$duration) {
            return true;
        }

        return !now()->isAfter($attempt->started_at->copy()->addMinutes($duration)->addSeconds($this->deadlineGraceSeconds));
    }

    /** Buang jawaban untuk soal/opsi yang bukan bagian attempt ini. */
    protected function sanitizedAnswers(): array
    {
        $clean = [];
        foreach (collect($this->questions) as $question) {
            $optionId = $this->answers[$question->id] ?? null;
            $clean[$question->id] = ($optionId !== null && $question->options->contains('id', (int) $optionId))
                ? (int) $optionId
                : null;
        }

        return $clean;
    }

    /** Muat jawaban yang sudah tersimpan di DB (dipakai saat waktu habis). */
    protected function savedAnswersFor(PostTestAttempt $attempt): array
    {
        return PostTestAnswer::where('attempt_id', $attempt->id)
            ->pluck('selected_option_id', 'question_id')
            ->toArray();
    }

    /** Cek jawaban benar memakai opsi yang sudah dimuat (tanpa query per soal). */
    protected function isCorrectOption($questionId, $optionId): bool
    {
        $question = collect($this->questions)->firstWhere('id', (int) $questionId);
        if (!$question) {
            return false;
        }

        $correct = $question->options->firstWhere('is_correct', true);

        return $correct && (int) $correct->id === (int) $optionId;
    }

    public function selectOption($questionId, $optionId)
    {
        $attempt = $this->submitted ? null : $this->openAttempt();
        if (!$attempt || !$this->acceptsAnswers($attempt)) {
            return;
        }

        $this->answers[(int) $questionId] = (int) $optionId;
        $this->answers = $this->sanitizedAnswers();
    }

    public function saveAnswers()
    {
        $attempt = $this->submitted ? null : $this->openAttempt();
        if (!$attempt || !$this->acceptsAnswers($attempt)) {
            return;
        }

        foreach ($this->sanitizedAnswers() as $questionId => $optionId) {
            if ($optionId !== null) {
                PostTestAnswer::updateOrCreate(
                    ['attempt_id' => $attempt->id, 'question_id' => $questionId],
                    ['selected_option_id' => $optionId, 'is_correct' => $this->isCorrectOption($questionId, $optionId)]
                );
            }
        }
    }

    /**
     * Jalankan pembuatan attempt secara serial per siswa (dua request "Mulai" paralel
     * tidak bisa sama-sama lolos pengecekan). Mengembalikan hasil callback.
     */
    protected function serializedForUser(callable $callback)
    {
        return DB::transaction(function () use ($callback) {
            User::whereKey(Auth::id())->lockForUpdate()->first();

            return $callback();
        });
    }

    /**
     * Sabuk pengaman: attempt hasil race tidak boleh dinilai bila peserta sudah menghabiskan
     * jatah percobaan (Pre-Test / tanpa retry = 1x, Post-Test boleh ulang = max_attempts, default 2x; kursus e-learning mandiri = tanpa batas).
     */
    protected function isDuplicateAttempt(PostTest $test, PostTestAttempt $attempt): bool
    {
        $otherCompleted = PostTestAttempt::where('user_id', Auth::id())
            ->where('post_test_id', $test->id)
            ->whereNotNull('completed_at')
            ->where('id', '!=', $attempt->id)
            ->count();

        $max = $test->maxAttempts();

        return $max !== null && $otherCompleted >= $max;
    }

    /** Model Post/Pre-Test yang dimainkan komponen ini. */
    abstract protected function testModel(): PostTest;

    /** Deadline benar-benar terlewat (tanpa toleransi)? Dipakai untuk memutuskan "waktu habis, nilai sekarang". */
    protected function isPastDeadline(PostTestAttempt $attempt): bool
    {
        $duration = $attempt->postTest->duration_minutes;

        return $duration && now()->isAfter($attempt->started_at->copy()->addMinutes($duration));
    }

    /**
     * Tidak ada attempt terbuka (sudah dinilai di tab/request lain): muat hasil sebenarnya dari DB
     * alih-alih menampilkan skor default 0. Bila belum pernah selesai, state dibiarkan apa adanya.
     */
    protected function syncFinishedAttempt(): void
    {
        $done = PostTestAttempt::where('user_id', Auth::id())
            ->where('post_test_id', $this->testModel()->id)
            ->whereNotNull('completed_at')
            ->orderByDesc('passed')
            ->orderByDesc('completed_at')
            ->first();

        if (!$done) {
            return;
        }

        $this->currentAttempt = $done;
        $this->score = $done->score;
        $this->passed = (bool) $done->passed;
        $this->submitted = true;
        $this->answers = [];
        $this->loadAnswersFromAttempt($done);
    }
}
