<?php

namespace App\Livewire\Hooks;

use App\Livewire\Classroom\PostTestPlayer;
use App\Livewire\Classroom\PreTestPlayer;
use App\Livewire\Classroom\QuizPlayer;
use App\Livewire\Classroom\SubmissionForm;
use App\Models\Course;
use App\Models\Enrollment;
use App\Support\AksesKelas;
use Livewire\ComponentHook;

/**
 * Paket E (E17): kuis dan pre/post-test yang tetap terbuka di sebuah tab TIDAK boleh terus menerima aksi setelah masa akses habis
 * (atau enrollment dibatalkan). Hook ini berjalan di SETIAP permintaan Livewire berikutnya untuk ketiga komponen itu dan membaca
 * ulang akses dari database dengan aturan yang sama dengan semua titik akses lain (Enrollment::hasAccess = scopeGrantsAccess).
 * Dipasang sebagai hook, bukan method di komponen, supaya permukaan method publik komponen (yang dikunci tes keamanan) tidak berubah.
 *
 * Yang ditolak (403): pengguna yang PUNYA enrollment untuk kursus itu tetapi sudah tidak berlaku. Pengguna tanpa enrollment tidak
 * diubah perilakunya (pintu masuknya Classroom\Show, termasuk pelajaran pratinjau).
 *
 * N5 (L-13b): STAF dinilai oleh App\Support\AksesKelas (Gate `kursus.lihat-kelas`), bukan hasRole: admin boleh semua kursus, instruktur
 * hanya kursus miliknya atau yang sudah tayang. Staf yang ditolak Gate dan tidak punya enrollment mendapat 403 di SETIAP permintaan
 * Livewire, termasuk di tengah sesi (kursus kembali draf, kepemilikan pindah, peran dicabut). Hook ini juga mencakup SubmissionForm,
 * tetapi hanya untuk cabang staf; peserta SubmissionForm tetap memakai pemeriksaannya sendiri di submit() (tidak diubah).
 *
 * Classroom\Show memeriksa dirinya sendiri (Show::hydrate).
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

        $akses = AksesKelas::untuk($user, $course);

        abort_if($akses === AksesKelas::DITOLAK, 403);

        if ($akses === AksesKelas::STAF || $this->component instanceof SubmissionForm) {
            return;
        }

        abort_unless($user, 403);

        $enrollment = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->first();

        abort_if($enrollment && ! $enrollment->hasAccess(), 403, 'Masa akses kelas ini sudah berakhir atau pendaftaran Anda tidak berlaku.');
    }

    private function courseOfComponent(): ?Course
    {
        return match (true) {
            $this->component instanceof QuizPlayer => $this->component->lesson->loadMissing('module.course')->module?->course,
            $this->component instanceof PostTestPlayer => $this->component->postTest->course,
            $this->component instanceof PreTestPlayer => $this->component->preTest->course,
            $this->component instanceof SubmissionForm => $this->component->course,
            default => null,
        };
    }
}
