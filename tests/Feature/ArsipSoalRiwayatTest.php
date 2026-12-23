<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseGradeViewer;
use App\Livewire\Classroom\PostTestPlayer;
use App\Models\CourseGrade;
use App\Models\CourseModule;
use App\Models\PostTestAnswer;
use App\Models\PostTestAttempt;
use App\Models\PostTestAttemptQuestion;
use App\Models\PostTestQuestion;
use App\Services\GradingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsArsipSoalFixtures;
use Tests\TestCase;

/**
 * L-10 (instruksi 2.5 butir 4, "Selesai bila" butir 6 dan 7): mengarsipkan soal tidak mengubah riwayat. Nilai, snapshot, skor per UK,
 * jawaban, dan ulasan percobaan lama tetap SAMA PERSIS; percobaan yang sedang berjalan tetap memakai soal yang sudah terkunci di
 * snapshot-nya dan dinilai utuh.
 */
class ArsipSoalRiwayatTest extends TestCase
{
    use BuildsArsipSoalFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpArsip();
    }

    protected function tearDown(): void
    {
        $this->tearDownArsip();

        parent::tearDown();
    }

    public function test_nilai_dan_rincian_percobaan_lama_identik_sebelum_dan_sesudah_arsip(): void
    {
        [$course, $test, $uk] = $this->bankArsip([6, 6, 6]);
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);

        $percobaan = $this->kerjakanPercobaan($test, $murid, salah: 3);
        $this->assertSame(15, PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->count());
        $this->assertEquals(80, $percobaan->score, 'Prasyarat: 12 dari 15 benar');

        $sebelum = $this->potretPercobaan($percobaan);
        $nilaiAkhirSebelum = CourseGrade::where('user_id', $murid->id)->where('course_id', $course->id)->first()->only(['quiz_avg_score', 'post_test_score', 'final_score', 'grade', 'passed']);
        $this->assertCount(3, $sebelum['skor_per_uk'], 'Prasyarat: skor per UK untuk 3 UK');

        // Arsipkan SEMUA soal yang dipakai percobaan itu plus seluruh soal UK 1, lalu hapus UK 1 (soal arsip menjadi ber-NULL).
        $this->arsipkanLangsung(PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->pluck('question_id'));
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[0]->id)->pluck('id'));
        CourseModule::whereKey($uk[0]->id)->delete();
        $this->assertSame(0, $test->fresh()->questions()->whereIn('id', $sebelum['soal_terkunci'])->count(), 'Prasyarat: tidak satu pun soal percobaan itu aktif');

        $sesudah = $this->potretPercobaan($percobaan);
        // Satu-satunya yang boleh berbeda: kolom course_module_id pada soal arsip (NULL), bukan pada snapshot. Snapshot beku.
        $this->assertSame($sebelum, $sesudah, 'Skor, lulus, waktu selesai, snapshot, skor per UK, jawaban, nilai terbaik, dan soal terkunci identik');

        app(GradingService::class)->updateCourseGrade($murid->id, $course->id);
        $nilaiAkhirSesudah = CourseGrade::where('user_id', $murid->id)->where('course_id', $course->id)->first()->only(['quiz_avg_score', 'post_test_score', 'final_score', 'grade', 'passed']);
        $this->assertEquals($nilaiAkhirSebelum, $nilaiAkhirSesudah, 'Nilai akhir kursus (dihitung ulang) tidak berubah');
    }

    public function test_ulasan_peserta_lulus_tetap_menampilkan_soal_arsip(): void
    {
        [$course, $test] = $this->bankArsip([4, 4]);
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);

        $percobaan = $this->kerjakanPercobaan($test, $murid);
        $this->assertTrue((bool) $percobaan->passed);
        $dipakai = PostTestQuestion::whereIn('id', PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->pluck('question_id'))->get();
        $this->assertGreaterThan(0, $dipakai->count());

        $this->arsipkanLangsung($dipakai);

        $halaman = Livewire::actingAs($murid)->test(PostTestPlayer::class, ['postTest' => $test->fresh()])
            ->assertSet('submitted', true)
            ->assertSet('passed', true)
            ->assertSee('Review Jawaban');
        foreach ($dipakai as $soal) {
            $halaman->assertSee($soal->question_text);
        }
        $this->assertCount($dipakai->count(), $halaman->get('questions'), 'Ulasan membaca snapshot: seluruh soal arsip tetap tampil');
    }

    public function test_percobaan_berjalan_tetap_memakai_snapshot_dan_dinilai_utuh(): void
    {
        [$course, $test] = $this->bankArsip([5, 5]);
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);

        $pemutar = Livewire::actingAs($murid)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        $snapshot = collect($pemutar->get('questions'))->pluck('id')->sort()->values()->all();
        $this->assertCount(8, $snapshot, '2 UK x ceil(5 x 0,7) = 4');
        foreach (collect($pemutar->get('questions')) as $q) {
            $pemutar->call('selectOption', $q->id, $this->correctOptionId($q));
        }
        $pemutar->call('saveAnswers');

        // Admin mengarsipkan SEMUA soal Post-Test (termasuk yang sedang dikerjakan) selagi peserta masih mengerjakan.
        $this->arsipkanLangsung($test->allQuestions()->pluck('id'));
        $this->assertSame(0, $test->fresh()->questions()->count());

        // Muat ulang halaman: soal yang terkunci tetap yang sama.
        $ulang = Livewire::actingAs($murid)->test(PostTestPlayer::class, ['postTest' => $test->fresh()]);
        $this->assertSame($snapshot, collect($ulang->get('questions'))->pluck('id')->sort()->values()->all(), 'Percobaan berjalan tetap memakai snapshot');
        $ulang->call('submitPostTest');

        $percobaan = PostTestAttempt::where('user_id', $murid->id)->firstOrFail();
        $this->assertNotNull($percobaan->completed_at);
        $this->assertEquals(100, $percobaan->score, 'Dinilai utuh terhadap seluruh snapshot');
        $this->assertTrue((bool) $percobaan->passed);
        $this->assertSame(8, PostTestAnswer::where('attempt_id', $percobaan->id)->where('is_correct', true)->count());
        $this->assertSame($snapshot, PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->pluck('question_id')->sort()->values()->all());
    }

    public function test_percobaan_lama_tanpa_snapshot_selesai_memakai_seluruh_soal_termasuk_arsip(): void
    {
        // Percobaan dari sebelum fitur snapshot: tanpa baris post_test_attempt_questions. Memakai SELURUH soal, termasuk arsip.
        [$course, $test] = $this->bankArsip([3, 3]);
        $murid = $this->makeUser('student');
        $this->arsipkanLangsung($test->allQuestions()->limit(2)->pluck('id'));
        $test = $test->fresh();

        $selesai = PostTestAttempt::create(['user_id' => $murid->id, 'post_test_id' => $test->id, 'started_at' => now()->subHour(), 'completed_at' => now()->subMinutes(30), 'score' => 50, 'passed' => false]);
        $this->assertSame(0, PostTestAttemptQuestion::where('attempt_id', $selesai->id)->count());

        $this->assertSame(6, $test->getLockedQuestionsForAttempt($selesai)->count(), 'Selesai tanpa snapshot: semua soal termasuk 2 arsip');

        // Belum selesai tetapi sudah ada jawaban tersimpan: juga punya riwayat, memakai semua soal.
        $berjalan = PostTestAttempt::create(['user_id' => $this->makeUser('student')->id, 'post_test_id' => $test->id, 'started_at' => now()]);
        $soal = $test->allQuestions()->first();
        PostTestAnswer::create(['attempt_id' => $berjalan->id, 'question_id' => $soal->id, 'selected_option_id' => $this->correctOptionId($soal), 'is_correct' => true]);
        $this->assertSame(6, $test->getLockedQuestionsForAttempt($berjalan)->count(), 'Ada jawaban tersimpan: punya riwayat');
    }

    public function test_percobaan_baru_tanpa_snapshot_dan_undian_kosong_tidak_membuka_soal_arsip(): void
    {
        // Semua soal diarsipkan lalu percobaan baru dibuat: undiannya kosong sehingga tidak ada snapshot. Percobaan itu TIDAK punya
        // riwayat (belum selesai, belum ada jawaban), jadi fallback tidak boleh membuka soal arsip kepadanya.
        [, $test] = $this->bankArsip([4, 4]);
        $this->arsipkanLangsung($test->allQuestions()->pluck('id'));
        $test = $test->fresh();

        $baru = $this->percobaanBaru($test, $this->makeUser('student'));
        $test->generateQuestionsForAttempt($baru);

        $this->assertSame(0, PostTestAttemptQuestion::where('attempt_id', $baru->id)->count());
        $this->assertSame(0, $test->getLockedQuestionsForAttempt($baru)->count(), 'Percobaan baru yang kosong tidak boleh melihat soal arsip');
    }

    public function test_skor_per_uk_lama_tetap_setelah_modul_dihapus_dan_soal_diarsipkan(): void
    {
        [$course, $test, $uk] = $this->bankArsip([4, 4]);
        $admin = $this->makeUser('admin');
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);
        $percobaan = $this->kerjakanPercobaan($test, $murid, salah: 1);

        $skorSebelum = collect(PostTestAttempt::moduleScoresFor([$percobaan->id])[$percobaan->id])->keyBy('module_id')->sortKeys()->all();
        $this->assertSame(['UK 1', 'UK 2'], array_column(array_values($skorSebelum), 'title'));

        $this->arsipkanLangsung($test->allQuestions()->pluck('id'));
        CourseModule::whereKey($uk[0]->id)->delete();

        $skorSesudah = collect(PostTestAttempt::moduleScoresFor([$percobaan->id])[$percobaan->id])->keyBy('module_id')->sortKeys()->all();
        $this->assertSame($skorSebelum, $skorSesudah, 'Judul UK, poin diperoleh, dan total dibekukan di snapshot');

        // Halaman nilai admin menampilkan skor per UK dari percobaan terbaik, termasuk UK yang kini dihapus.
        Livewire::actingAs($admin)->test(CourseGradeViewer::class, ['course' => $course])
            ->assertSee('UK 1: 2/3 poin')
            ->assertSee('UK 2: 3/3 poin');
    }

    public function test_mulai_percobaan_ditolak_bila_semua_soal_diarsipkan_dan_tanpa_arsip_perilaku_lama_tetap(): void
    {
        [$course, $test] = $this->bankArsip([3]);
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);
        $this->arsipkanLangsung($test->allQuestions()->pluck('id'));
        $this->assertTrue($test->fresh()->hasOnlyArchivedQuestions());

        // Semua arsip: percobaan kosong (skor 0) akan menghabiskan jatah peserta, jadi tidak dibuat.
        Livewire::actingAs($murid)->test(PostTestPlayer::class, ['postTest' => $test->fresh()])
            ->call('startAttempt')
            ->assertSee('Post-Test ini belum memiliki soal aktif')
            ->assertSet('currentAttempt', null);
        $this->assertSame(0, PostTestAttempt::count(), 'Tidak ada percobaan yang dibuat, jatah peserta utuh');

        // Satu soal dipulihkan: percobaan bisa dimulai lagi.
        PostTestQuestion::whereKey($test->allQuestions()->first()->id)->update(['archived_at' => null]);
        $this->assertFalse($test->fresh()->hasOnlyArchivedQuestions());
        Livewire::actingAs($murid)->test(PostTestPlayer::class, ['postTest' => $test->fresh()])->call('startAttempt');
        $this->assertSame(1, PostTestAttempt::count());
        $this->assertSame(1, PostTestAttemptQuestion::count());

        // Post-Test yang memang belum punya soal sama sekali (tanpa arsip) berperilaku seperti sebelum L-10: percobaan tetap dibuat.
        $kosong = $this->makeTest($this->makeCourse(), 'post_test', 0);
        $this->assertFalse($kosong->hasOnlyArchivedQuestions());
        $murid2 = $this->makeUser('student');
        $this->enroll($murid2, $kosong->course);
        Livewire::actingAs($murid2)->test(PostTestPlayer::class, ['postTest' => $kosong])->call('startAttempt');
        $this->assertSame(1, PostTestAttempt::where('post_test_id', $kosong->id)->count());
    }

    public function test_soal_arsip_yang_sudah_dikerjakan_tetap_tidak_bisa_dihapus(): void
    {
        [$course, $test] = $this->bankArsip([3]);
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);
        $percobaan = $this->kerjakanPercobaan($test, $murid);
        $dikerjakan = PostTestQuestion::findOrFail(PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->value('question_id'));
        $this->arsipkanLangsung([$dikerjakan]);
        $this->assertTrue($dikerjakan->fresh()->isUsedInCompletedAttempt(), 'Aturan "terkunci" sama untuk soal aktif dan arsip');

        Livewire::actingAs($this->makeUser('admin'))->test(\App\Livewire\Admin\PostTestManager::class, ['course' => $course])
            ->call('deleteQuestion', $dikerjakan->id);

        $this->assertNotNull(PostTestQuestion::find($dikerjakan->id), 'Soal arsip yang sudah dikerjakan tidak terhapus');
        $this->assertSame(1, PostTestAnswer::where('attempt_id', $percobaan->id)->where('question_id', $dikerjakan->id)->count());
    }
}
