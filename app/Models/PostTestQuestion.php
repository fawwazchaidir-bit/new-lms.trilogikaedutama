<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PostTestQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'post_test_id',
        'course_module_id',
        'question_text',
        'order',
        'point',
    ];

    // archived_at / archived_by (L-10) sengaja TIDAK ada di $fillable: hanya diisi PostTestManager lewat update() kueri,
    // tidak bisa terisi dari formulir atau fill() massal.
    protected $casts = [
        'archived_at' => 'datetime',
    ];

    /** Soal diarsipkan: tidak diundi dan tidak dihitung di pool/kuota, tetapi tetap ada untuk riwayat nilai. */
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function postTest()
    {
        return $this->belongsTo(PostTest::class);
    }

    /** Staf yang mengarsipkan soal (NULL bila belum diarsipkan atau akunnya sudah dihapus). */
    public function archivedBy()
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /**
     * Dari $questionIds, id soal yang sudah tercatat pada percobaan peserta yang SELESAI
     * (snapshot soal atau jawaban). Soal seperti ini adalah bukti asesmen dan tidak boleh dihapus.
     *
     * @param  array<int,int>  $questionIds
     * @return array<int,int>
     */
    public static function usedInCompletedAttempts(array $questionIds): array
    {
        $questionIds = array_values(array_unique(array_map('intval', $questionIds)));
        if (!$questionIds) {
            return [];
        }

        $completed = PostTestAttempt::whereNotNull('completed_at')->select('id');

        $fromSnapshot = PostTestAttemptQuestion::whereIn('question_id', $questionIds)
            ->whereIn('attempt_id', $completed)->pluck('question_id');
        $fromAnswers = PostTestAnswer::whereIn('question_id', $questionIds)
            ->whereIn('attempt_id', PostTestAttempt::whereNotNull('completed_at')->select('id'))->pluck('question_id');

        return $fromSnapshot->merge($fromAnswers)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function isUsedInCompletedAttempt(): bool
    {
        return in_array((int) $this->id, self::usedInCompletedAttempts([$this->id]), true);
    }

    /**
     * L-10: dari $questionIds, id soal yang tercatat pada percobaan peserta yang BELUM selesai (snapshot atau jawaban). Menghapus
     * soal seperti ini menghapus barisnya dari snapshot percobaan berjalan (FK cascade) sehingga soal dan total poin berubah di
     * tengah ujian. Hanya dipakai untuk menolak penghapusan soal ARSIP; aturan hapus soal aktif tidak berubah
     * (isUsedInCompletedAttempt dan usedInCompletedAttempts tetap seperti sebelum L-10).
     *
     * @param  array<int,int>  $questionIds
     * @return array<int,int>
     */
    public static function usedInRunningAttempts(array $questionIds): array
    {
        $questionIds = array_values(array_unique(array_map('intval', $questionIds)));
        if (!$questionIds) {
            return [];
        }

        $fromSnapshot = PostTestAttemptQuestion::whereIn('question_id', $questionIds)
            ->whereIn('attempt_id', PostTestAttempt::whereNull('completed_at')->select('id'))->pluck('question_id');
        $fromAnswers = PostTestAnswer::whereIn('question_id', $questionIds)
            ->whereIn('attempt_id', PostTestAttempt::whereNull('completed_at')->select('id'))->pluck('question_id');

        return $fromSnapshot->merge($fromAnswers)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function isUsedInRunningAttempt(): bool
    {
        return in_array((int) $this->id, self::usedInRunningAttempts([$this->id]), true);
    }

    /**
     * Ganti seluruh opsi soal (transaksional). Ditolak bila soal sudah tercatat pada percobaan peserta
     * yang selesai: menghapus/membuat ulang opsi akan memutus riwayat jawaban (selected_option_id) dan
     * mengubah arti jawaban benar/salah yang sudah dinilai.
     *
     * @param  array<int, array{text:string}>  $options
     * @throws \DomainException
     */
    public function replaceOptions(array $options, int $correctIndex): void
    {
        if ($this->exists && $this->isUsedInCompletedAttempt()) {
            throw new \DomainException('Opsi soal yang sudah dikerjakan peserta tidak dapat diubah.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($options, $correctIndex) {
            $this->options()->delete();

            foreach (array_values($options) as $index => $option) {
                PostTestOption::create([
                    'post_test_question_id' => $this->id,
                    'option_text' => $option['text'],
                    'is_correct' => $index === $correctIndex,
                    'order' => $index,
                ]);
            }
        });
    }

    public function module()
    {
        return $this->belongsTo(CourseModule::class, 'course_module_id');
    }

    public function options()
    {
        return $this->hasMany(PostTestOption::class)->orderBy('order');
    }

    public function correctOption()
    {
        return $this->hasOne(PostTestOption::class)->where('is_correct', true);
    }

    /**
     * Get shuffled options for the question
     * Uses session-based seed for consistent shuffling per user session
     */
    public function getShuffledOptionsAttribute()
    {
        $postTest = $this->postTest;
        
        // If shuffle not enabled, return as-is
        if (!$postTest || !$postTest->shuffle_options) {
            return $this->options;
        }
        
        // Use session ID + question ID as seed
        $seed = crc32(session()->getId() . '_pt_' . $this->id);
        
        $options = $this->options->toArray();
        mt_srand($seed);
        shuffle($options);
        mt_srand();
        
        return collect($options)->map(function ($option) {
            return (object) $option;
        });
    }
}
