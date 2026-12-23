<?php

namespace Tests\Feature;

use App\Models\CourseModule;
use App\Models\PostTest;
use App\Models\PostTestAttemptQuestion;
use App\Models\PostTestModuleQuota;
use App\Models\PostTestQuestion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsArsipSoalFixtures;
use Tests\TestCase;

/**
 * L-10 (instruksi 2.5 butir 3, "Selesai bila" butir 5, 7, 8): soal arsip tidak pernah diundi lagi dan tidak dihitung di mana pun
 * untuk percobaan baru: pengundian, pool, kuota per UK, jumlah soal per percobaan, total poin, dan peringatan "belum dipetakan".
 *
 * PostTest::questions() = soal AKTIF; PostTest::allQuestions() = semua termasuk arsip (daftar admin dan riwayat).
 */
class ArsipSoalUndianTest extends TestCase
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

    public function test_soal_arsip_tidak_pernah_diundi_pada_banyak_percobaan_per_uk(): void
    {
        [, $test, $uk] = $this->bankArsip([10, 10, 10]);
        $murid = $this->makeUser('student');

        // UK 1: 4 soal arsip (sisa 6); UK 2: semua arsip; UK 3: 1 soal arsip (sisa 9).
        $arsip = $test->allQuestions()->where('course_module_id', $uk[0]->id)->limit(4)->pluck('id')
            ->merge($test->allQuestions()->where('course_module_id', $uk[1]->id)->pluck('id'))
            ->merge($test->allQuestions()->where('course_module_id', $uk[2]->id)->limit(1)->pluck('id'));
        $this->assertCount(15, $arsip);
        $this->arsipkanLangsung($arsip);

        $muncul = collect();
        for ($i = 0; $i < 120; $i++) {
            $ids = $this->undiId($test->fresh(), $murid);
            $this->assertCount(12, $ids, 'UK 1: 5 dari 6, UK 3: 7 dari 9, UK 2 tidak diuji = 12 soal');
            $muncul = $muncul->merge($ids);
        }

        $this->assertSame(0, $muncul->intersect($arsip)->count(), 'Soal arsip tidak boleh muncul pada percobaan baru mana pun');
        $this->assertSame(0, $muncul->filter(fn ($id) => PostTestQuestion::find($id)->course_module_id === $uk[1]->id)->count());
        $this->assertGreaterThan(0, $muncul->count());
    }

    public function test_pool_dan_kuota_per_uk_hanya_menghitung_soal_aktif(): void
    {
        [, $test, $uk] = $this->bankArsip([10, 10]);
        $this->assertSame(14, $test->questionsPerAttempt(), 'Sebelum arsip: 7 + 7');

        // UK 1 kehilangan 3 soal (sisa 7), UK 2 kehilangan semuanya.
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[0]->id)->limit(3)->pluck('id'));
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[1]->id)->pluck('id'));
        $test = $test->fresh();

        $this->assertSame(7, $test->questions()->count());
        $this->assertSame(20, $test->allQuestions()->count(), 'Soal arsip tetap ada di allQuestions()');
        $this->assertTrue($test->usesModuleBank());
        $this->assertSame(
            [['module_id' => $uk[0]->id, 'pool' => 7, 'quota' => 5, 'manual' => false]],
            $test->moduleQuotaPlan(),
            'Hanya UK 1 yang tersisa; pool 7 -> kuota otomatis ceil(7 x 0,7) = 5'
        );
        $this->assertSame(5, $test->questionsPerAttempt());
        $this->assertNull($test->effectiveBankCount(), 'Kursus yang punya UK tidak memakai acak otomatis lintas-UK');
    }

    public function test_kuota_manual_di_atas_pool_aktif_jatuh_ke_otomatis(): void
    {
        [, $test, $uk] = $this->bankArsip([10]);
        PostTestModuleQuota::create(['post_test_id' => $test->id, 'course_module_id' => $uk[0]->id, 'questions_count' => 8]);

        $this->assertSame([['module_id' => $uk[0]->id, 'pool' => 10, 'quota' => 8, 'manual' => true]], $test->fresh()->moduleQuotaPlan());

        // Pool aktif turun ke 6: kuota manual 8 tidak valid lagi, jatuh ke otomatis (ceil(6 x 0,7) = 5).
        $this->arsipkanLangsung($test->allQuestions()->limit(4)->pluck('id'));

        $this->assertSame([['module_id' => $uk[0]->id, 'pool' => 6, 'quota' => 5, 'manual' => false]], $test->fresh()->moduleQuotaPlan());

        // Kuota manual yang masih muat (<= pool aktif) tetap dipakai.
        PostTestModuleQuota::where('post_test_id', $test->id)->update(['questions_count' => 3]);
        $this->assertSame([['module_id' => $uk[0]->id, 'pool' => 6, 'quota' => 3, 'manual' => true]], $test->fresh()->moduleQuotaPlan());
    }

    public function test_uk_tanpa_soal_aktif_tidak_masuk_rencana_dan_tidak_mengganggu_uk_lain(): void
    {
        [, $test, $uk] = $this->bankArsip([5, 5, 5]);
        $sebelum = collect($test->moduleQuotaPlan())->keyBy('module_id');

        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[1]->id)->pluck('id'));
        $sesudah = collect($test->fresh()->moduleQuotaPlan())->keyBy('module_id');

        $this->assertFalse($sesudah->has($uk[1]->id), 'UK tanpa soal aktif tidak muncul di rencana');
        $this->assertSame($sebelum[$uk[0]->id], $sesudah[$uk[0]->id]);
        $this->assertSame($sebelum[$uk[2]->id], $sesudah[$uk[2]->id]);
        $this->assertFalse($sesudah->has(0), 'Tidak ada grup "belum dipetakan" palsu');
    }

    public function test_soal_arsip_tanpa_uk_setelah_modul_dihapus_tidak_ikut_sebagai_belum_dipetakan(): void
    {
        // Jebakan utama: soal arsip yang modulnya dihapus menjadi course_module_id NULL (nullOnDelete). Soal NULL yang aktif SELALU
        // ikut di setiap percobaan, jadi soal arsip ber-NULL tidak boleh dianggap "belum dipetakan".
        [, $test, $uk] = $this->bankArsip([5, 5]);
        $murid = $this->makeUser('student');
        $arsip = $test->allQuestions()->where('course_module_id', $uk[0]->id)->pluck('id');
        $this->arsipkanLangsung($arsip);

        CourseModule::whereKey($uk[0]->id)->delete();

        $this->assertSame(5, $test->allQuestions()->whereNull('course_module_id')->count(), 'Prasyarat: kelima soal arsip kini ber-NULL');
        $this->assertSame(5, PostTestQuestion::whereIn('id', $arsip)->whereNotNull('archived_at')->count(), 'Soal arsip tetap ada');

        $test = $test->fresh();
        $this->assertSame(5, $test->questions()->count());
        $this->assertSame(0, $test->questions()->whereNull('course_module_id')->count());
        $this->assertFalse(collect($test->moduleQuotaPlan())->contains('module_id', 0), 'Tidak ada grup 0 dari soal arsip');
        $this->assertSame([['module_id' => $uk[1]->id, 'pool' => 5, 'quota' => 4, 'manual' => false]], $test->moduleQuotaPlan());

        for ($i = 0; $i < 30; $i++) {
            $ids = $this->undiId($test, $murid);
            $this->assertCount(4, $ids);
            $this->assertSame(0, collect($ids)->intersect($arsip)->count(), 'Soal arsip ber-NULL tidak boleh ikut sebagai "belum dipetakan"');
        }
    }

    public function test_kursus_tanpa_uk_bank_otomatis_memakai_pool_aktif(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 10, ['allow_retry' => true]);
        $murid = $this->makeUser('student');
        $this->assertSame(7, $test->effectiveBankCount(), 'Pool 10: ceil(10 x 0,7) = 7');

        $arsip = $test->allQuestions()->limit(3)->pluck('id');
        $this->arsipkanLangsung($arsip);
        $test = $test->fresh();

        $this->assertSame(5, $test->effectiveBankCount(), 'Pool aktif 7: ceil(7 x 0,7) = 5');
        $this->assertFalse($test->usesModuleBank());
        $this->assertSame(5, $test->questionsPerAttempt());

        for ($i = 0; $i < 40; $i++) {
            $ids = $this->undiId($test, $murid);
            $this->assertCount(5, $ids);
            $this->assertSame(0, collect($ids)->intersect($arsip)->count());
        }
    }

    public function test_soal_arsip_bermodul_tidak_menyalakan_mode_per_uk(): void
    {
        // Satu-satunya soal bermodul diarsipkan; sisanya soal belum dipetakan yang aktif: mode per UK TIDAK aktif.
        $course = $this->makeCourse();
        $uk = CourseModule::factory()->create(['course_id' => $course->id, 'order' => 1, 'title' => 'UK 1']);
        $test = $this->makeTest($course, 'post_test', 3, ['allow_retry' => true]);
        $bermodul = $this->tambahSoal($test, 2, $uk->id, 'B');
        $this->assertTrue($test->fresh()->usesModuleBank());

        $this->arsipkanLangsung($bermodul);
        $test = $test->fresh();

        $this->assertFalse($test->usesModuleBank());
        $this->assertSame(3, $test->questionsPerAttempt(), 'Tinggal 3 soal belum dipetakan: semuanya ikut');
        $this->assertCount(3, $this->undiId($test, $this->makeUser('student')));
    }

    public function test_total_poin_hanya_soal_aktif(): void
    {
        [, $test, $uk] = $this->bankArsip([2]);
        $this->tambahSoal($test, 1, $uk[0]->id, 'P', point: 5);
        $this->assertSame(7, (int) $test->fresh()->total_points);

        $this->arsipkanLangsung($test->allQuestions()->where('point', 5)->pluck('id'));

        $this->assertSame(2, (int) $test->fresh()->total_points, 'Soal arsip (5 poin) tidak dihitung');
    }

    public function test_pulihkan_mengembalikan_soal_ke_pengundian(): void
    {
        [, $test] = $this->bankArsip([10]);
        $murid = $this->makeUser('student');
        $soal = $test->allQuestions()->first();
        $this->arsipkanLangsung([$soal]);

        $muncul = 0;
        for ($i = 0; $i < 30; $i++) {
            $muncul += in_array($soal->id, $this->undiId($test->fresh(), $murid), true) ? 1 : 0;
        }
        $this->assertSame(0, $muncul, 'Selama arsip: tidak pernah diundi');
        $this->assertSame(9, $test->fresh()->questions()->count());

        // Pulihkan (kosongkan penanda arsip): kembali ke pool dan diundi lagi (kuota 7 dari 10 -> sering muncul).
        PostTestQuestion::whereKey($soal->id)->update(['archived_at' => null, 'archived_by' => null]);
        $this->assertSame(10, $test->fresh()->questions()->count());

        for ($i = 0; $i < 50; $i++) {
            $muncul += in_array($soal->id, $this->undiId($test->fresh(), $murid), true) ? 1 : 0;
        }
        $this->assertGreaterThan(0, $muncul, 'Setelah dipulihkan, soal kembali ikut pengundian');
    }

    public function test_dua_percobaan_peserta_yang_sama_tetap_berbeda_setelah_arsip(): void
    {
        [, $test] = $this->bankArsip([10, 10]);
        $murid = $this->makeUser('student');
        $this->arsipkanLangsung($test->allQuestions()->limit(3)->pluck('id'));
        $test = $test->fresh();

        $himpunan = [];
        $berurutanBeda = 0;
        $sebelumnya = null;
        for ($i = 0; $i < 50; $i++) {
            $ids = $this->undiId($test, $murid);
            $himpunan[implode(',', $ids)] = true;
            if ($sebelumnya !== null && $ids !== $sebelumnya) {
                $berurutanBeda++;
            }
            $sebelumnya = $ids;
        }

        $this->assertGreaterThan(1, count($himpunan), 'Percobaan harus mendapat kombinasi soal berbeda');
        $this->assertGreaterThan(40, $berurutanBeda, 'Dua percobaan berturutan hampir selalu berbeda (soal yang jarang muncul diutamakan)');
    }

    public function test_relasi_questions_aktif_dan_allquestions_semua_termasuk_eager_load_dan_properti(): void
    {
        // Karakterisasi kontrak: yang mengandalkan questions() mendapat soal aktif saja; allQuestions() memuat semuanya.
        [, $test, $uk] = $this->bankArsip([4]);
        $arsip = $test->allQuestions()->limit(1)->pluck('id');
        $this->arsipkanLangsung($arsip);

        $segar = PostTest::with('questions')->findOrFail($test->id);
        $this->assertSame(3, $test->fresh()->questions()->count());
        $this->assertSame(4, $test->fresh()->allQuestions()->count());
        $this->assertSame(3, $segar->questions->count(), 'Eager load questions = aktif');
        $this->assertSame(3, $test->fresh()->questions->count(), 'Properti dinamis $test->questions = aktif');
        $this->assertSame(0, $segar->questions->whereIn('id', $arsip)->count());
        $this->assertSame(3, PostTest::withCount('questions')->findOrFail($test->id)->questions_count);
        $this->assertSame(4, PostTest::withCount('allQuestions')->findOrFail($test->id)->all_questions_count);
        $this->assertSame(1, $test->allQuestions()->whereNotNull('archived_at')->count());
        $this->assertTrue($test->allQuestions()->whereKey($arsip->first())->first()->isArchived());
        $this->assertSame(now()->toDateTimeString(), $test->allQuestions()->whereKey($arsip->first())->first()->archived_at->toDateTimeString(), 'Waktu dibekukan');
        $this->assertSame($uk[0]->id, $test->allQuestions()->whereKey($arsip->first())->value('course_module_id'), 'Pemetaan UK tidak berubah saat diarsipkan');
    }

    public function test_pre_test_tidak_terpengaruh_oleh_relasi_baru(): void
    {
        $course = $this->makeCourse();
        $pre = $this->makeTest($course, 'pre_test', 4);
        $murid = $this->makeUser('student');

        $this->assertSame(4, $pre->questions()->count());
        $this->assertSame($pre->allQuestions()->pluck('id')->all(), $pre->questions()->pluck('id')->all());
        $this->assertSame([], $pre->questions()->whereNotNull('archived_at')->pluck('id')->all(), 'Tidak ada jalur yang mengarsipkan soal Pre-Test');
        $this->assertCount(4, $this->undiId($pre, $murid), 'Pre-Test tetap mengundi semua soalnya');
    }

    public function test_arsip_di_tengah_undian_tidak_merusak_percobaan_berjalan_dan_percobaan_berikutnya_mengecualikannya(): void
    {
        // Admin mengarsipkan soal TEPAT saat percobaan sedang diundi (setelah daftar soal dibaca, sebelum snapshot tertulis semua).
        // Percobaan itu tetap utuh dengan soal yang sudah terbaca; percobaan berikutnya tidak lagi memuat soal arsip.
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 5, ['allow_retry' => false]);
        $terakhir = $test->allQuestions()->orderByDesc('order')->first();
        $pertama = $this->makeUser('student');
        $kedua = $this->makeUser('student');

        $dipicu = false;
        $dispatcher = Model::getEventDispatcher();
        $nama = 'eloquent.creating: ' . PostTestAttemptQuestion::class;
        $dispatcher->listen($nama, function () use (&$dipicu, $terakhir) {
            if (! $dipicu) {
                $dipicu = true;
                PostTestQuestion::whereKey($terakhir->id)->update(['archived_at' => now()]);
            }
        });

        try {
            $berjalan = $this->undiId($test, $pertama);
        } finally {
            $dispatcher->forget($nama);
        }

        $this->assertTrue($dipicu);
        $this->assertCount(5, $berjalan, 'Percobaan yang sedang diundi tetap memakai 5 soal yang sudah terbaca');
        $this->assertContains($terakhir->id, $berjalan);

        $berikutnya = $this->undiId($test->fresh(), $kedua);
        $this->assertCount(4, $berikutnya);
        $this->assertNotContains($terakhir->id, $berikutnya, 'Percobaan berikutnya tidak memuat soal arsip');
    }
}
