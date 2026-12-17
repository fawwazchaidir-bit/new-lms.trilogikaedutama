<?php

namespace App\Livewire\Hooks;

use App\Livewire\Classroom\PostTestPlayer;
use App\Livewire\Classroom\PreTestPlayer;
use App\Livewire\Classroom\QuizPlayer;
use App\Models\Course;
use App\Models\Enrollment;
use Livewire\ComponentHook;

/**
 * Paket E (E17): kuis dan pre/post-test yang tetap terbuka di sebuah tab TIDAK boleh terus menerima aksi setelah masa akses habis
 * (atau enrollment dibatalkan). Hook ini berjalan di SETIAP permintaan Livewire berikutnya untuk ketiga komponen itu dan membaca
 * ulang akses dari database dengan aturan yang sama dengan semua titik akses lain (Enrollment::hasAccess = scopeGrantsAccess).
 * Dipasang sebagai hook, bukan method di komponen, supaya permukaan method publik komponen (yang dikunci tes keamanan) tidak berubah.
 *
 * Yang ditolak (403): pengguna yang PUNYA enrollment untuk kursus itu tetapi sudah tidak berlaku. Pengguna tanpa enrollment tidak
 * diubah perilakunya (pintu masuknya Classroom\Show, termasuk pelajaran pratinjau). Admin dan instruktur tetap boleh (mode preview).
 *
 * Classroom\Show dan SubmissionForm memeriksa dirinya sendiri (Show::hydrate, SubmissionForm::submit).
 */
class EnforceCourseAccess extends ComponentHook
{
    public function hydrate(...$params): void
    {
        $course = $this->courseOfComponent();

        if (! $course) {
            return;
        }

        $user = auth()->user();

        abort_unless($user, 403);

        if ($user->hasRole(['admin', 'instructor'])) {
            return;
        }

        $enrollment = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->first();

        abort_if($enrollment && ! $enrollment->hasAccess(), 403, 'Masa akses kelas ini sudah berakhir atau pendaftaran Anda tidak berlaku.');
    }

    private function courseOfComponent(): ?Course
    {
        return match (true) {
            $this->component instanceof QuizPlayer => $this->component->lesson->loadMissing('module.course')->module?->course,
            $this->component instanceof PostTestPlayer => $this->component->postTest->course,
            $this->component instanceof PreTestPlayer => $this->component->preTest->course,
            default => null,
        };
    }
}
