<?php

namespace Tests\Feature\Concerns;

use App\Livewire\Classroom\PostTestPlayer;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\PostTest;
use App\Models\PostTestAttempt;
use App\Models\PostTestAttemptQuestion;
use App\Models\PostTestOption;
use App\Models\PostTestQuestion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;

/**
 * L-10: fixture bersama tes arsip soal Post-Test. Waktu dibekukan di setUpArsip() dan dikembalikan di tearDownArsip()
 * (dipanggil dari setUp/tearDown kelas tes) supaya tanggal arsip tidak bergantung pada jam mesin.
 */
trait BuildsArsipSoalFixtures
{
    use BuildsLmsFixtures;

    /** Saat dibekukan (UTC): konsisten dengan tes FMS dan dengan APP_TIMEZONE=UTC di phpunit.xml. */
    protected const SAAT_BEKU = '2027-01-13 03:00:00';

    protected function setUpArsip(): void
    {
        Carbon::setTestNow(Carbon::parse(self::SAAT_BEKU, 'UTC'));
    }

    protected function tearDownArsip(): void
    {
        Carbon::setTestNow();
    }

    /**
     * Kursus + Post-Test dengan satu UK (modul) per elemen $poolPerModule, masing-masing berisi sekian soal aktif.
     *
     * @param  array<int,int>  $poolPerModule
     * @return array{0:Course,1:PostTest,2:array<int,CourseModule>}
     */
    protected function bankArsip(array $poolPerModule, array $testAttrs = [], ?Course $course = null): array
    {
        $course ??= $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 0, array_merge(['allow_retry' => true], $testAttrs));

        $modules = [];
        foreach ($poolPerModule as $i => $count) {
            $module = CourseModule::factory()->create(['course_id' => $course->id, 'order' => $i + 1, 'title' => 'UK ' . ($i + 1)]);
            $modules[] = $module;
            $this->tambahSoal($test, $count, $module->id, 'U' . ($i + 1));
        }

        return [$course, $test->fresh(), $modules];
    }

    /**
     * Tambah $count soal (3 opsi, opsi pertama benar) ke Post-Test, lewat allQuestions() supaya nomor urut memperhitungkan arsip.
     *
     * @return Collection<int,PostTestQuestion>
     */
    protected function tambahSoal(PostTest $test, int $count, ?int $moduleId, string $label = 'S', int $point = 1): Collection
    {
        $order = (int) $test->allQuestions()->max('order');
        $dibuat = collect();

        for ($i = 1; $i <= $count; $i++) {
            $q = PostTestQuestion::create([
                'post_test_id' => $test->id,
                'course_module_id' => $moduleId,
                'question_text' => "Soal {$label}-" . (++$order),
                'order' => $order,
                'point' => $point,
            ]);
            foreach ([true, false, false] as $n => $benar) {
                PostTestOption::create(['post_test_question_id' => $q->id, 'option_text' => "Opsi {$n}", 'is_correct' => $benar, 'order' => $n + 1]);
            }
            $dibuat->push($q);
        }

        return $dibuat;
    }

    /**
     * Arsipkan langsung lewat basis data (tanpa komponen admin): bahan tes pengundian dan riwayat.
     *
     * @param  iterable<int|PostTestQuestion>  $soal
     */
    protected function arsipkanLangsung(iterable $soal, ?int $oleh = null): int
    {
        $ids = collect($soal)->map(fn ($s) => $s instanceof PostTestQuestion ? $s->id : (int) $s)->all();

        return PostTestQuestion::whereIn('id', $ids)->update(['archived_at' => now(), 'archived_by' => $oleh]);
    }

    protected function percobaanBaru(PostTest $test, User $user): PostTestAttempt
    {
        return PostTestAttempt::create(['user_id' => $user->id, 'post_test_id' => $test->id, 'started_at' => now()]);
    }

    /** @return array<int,int> id soal yang diundi untuk satu percobaan baru (terurut). */
    protected function undiId(PostTest $test, User $user): array
    {
        $percobaan = $this->percobaanBaru($test, $user);
        $test->generateQuestionsForAttempt($percobaan);

        return PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->pluck('question_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    /**
     * Peserta mengerjakan dan menyelesaikan satu percobaan lewat pemutar nyata (snapshot, jawaban, nilai, nilai akhir kursus).
     *
     * @param  int  $salah  jumlah soal pertama (urutan snapshot) yang dijawab salah
     */
    protected function kerjakanPercobaan(PostTest $test, User $peserta, int $salah = 0): PostTestAttempt
    {
        $pemutar = Livewire::actingAs($peserta)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');

        foreach (collect($pemutar->get('questions'))->values() as $i => $q) {
            $pemutar->call('selectOption', $q->id, $i < $salah ? $this->wrongOptionId($q) : $this->correctOptionId($q));
        }
        $pemutar->call('submitPostTest');

        return PostTestAttempt::where('user_id', $peserta->id)->where('post_test_id', $test->id)->latest('id')->firstOrFail();
    }

    /** Potret lengkap sebuah percobaan yang sudah selesai: dipakai untuk membuktikan "identik sebelum dan sesudah arsip". */
    protected function potretPercobaan(PostTestAttempt $percobaan): array
    {
        $segar = $percobaan->fresh();

        return [
            'skor' => (string) $segar->score,
            'lulus' => (bool) $segar->passed,
            'selesai' => $segar->completed_at?->toDateTimeString(),
            'snapshot' => PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->orderBy('display_order')
                ->get(['question_id', 'course_module_id', 'module_title', 'point', 'display_order'])->toArray(),
            // Dikunci per id UK: urutan baris bergantung pada tabel course_modules (UK yang sudah dihapus dicantumkan paling akhir),
            // sedangkan judul, poin diperoleh, dan total dibekukan di snapshot.
            'skor_per_uk' => collect(PostTestAttempt::moduleScoresFor([$percobaan->id])[$percobaan->id] ?? [])->keyBy('module_id')->sortKeys()->all(),
            'jawaban' => \App\Models\PostTestAnswer::where('attempt_id', $percobaan->id)->orderBy('question_id')
                ->get(['question_id', 'selected_option_id', 'is_correct'])->toArray(),
            'terbaik' => (string) $segar->postTest->getUserBestScore($segar->user_id),
            'soal_terkunci' => $segar->postTest->getLockedQuestionsForAttempt($segar)->pluck('id')->all(),
        ];
    }
}
