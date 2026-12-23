<?php

namespace Tests\Feature;

use App\Livewire\Admin\PostTestManager;
use App\Livewire\Classroom\PostTestPlayer;
use App\Models\CourseModule;
use App\Models\PostTest;
use App\Models\PostTestAttempt;
use App\Models\PostTestAttemptQuestion;
use App\Models\PostTestModuleQuota;
use App\Models\PostTestQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsArsipSoalFixtures;
use Tests\TestCase;

/**
 * L-11 (bagian 2.4): "Jumlah soal per percobaan" Post-Test berlaku juga saat soal dipetakan ke UK. Angka yang diisi admin adalah
 * jumlah TOTAL soal yang diterima peserta, dibagi rata ke semua UK (PostTest::moduleQuotaPlan, mode 'total'). Soal yang belum
 * dipetakan ikut semua dan dihitung di dalam jumlah itu; kuota manual per UK diabaikan (datanya tidak dihapus); jumlah kosong =
 * perilaku lama persis. Pengundian, snapshot, penilaian, dan arsip tidak berubah; tes ini mengujinya dari ujung ke ujung.
 *
 * Seluruh tes baru; tidak ada tes lama yang diubah. Pembanding perilaku lama (jumlah kosong) memakai angka yang diukur di main
 * 5c2bf71 SEBELUM perubahan (probe: 125 soal, 12 UK, jumlah kosong dan 5 soal belum dipetakan = 94 soal per percobaan).
 */
class PostTestJumlahTotalBagiRataTest extends TestCase
{
    use BuildsArsipSoalFixtures;
    use RefreshDatabase;

    /** 125 soal di 12 UK: 5 UK berisi 11 soal dan 7 UK berisi 10 soal. */
    private const BANK_125 = [11, 11, 11, 11, 11, 10, 10, 10, 10, 10, 10, 10];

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

    /**
     * Kursus + Post-Test (boleh diulang) dengan satu UK per elemen $pools, ditambah $belumDipetakan soal tanpa UK.
     *
     * @return array{0:\App\Models\Course,1:PostTest,2:array<int,CourseModule>}
     */
    private function bankUk(array $pools, ?int $n = null, int $belumDipetakan = 0, array $atribut = []): array
    {
        [$kursus, $test, $uk] = $this->bankArsip($pools, array_merge(['random_questions_count' => $n], $atribut));

        if ($belumDipetakan > 0) {
            $this->tambahSoal($test, $belumDipetakan, null, 'BD');
        }

        return [$kursus, $test->fresh(), $uk];
    }

    private function manager($pengguna, $kursus)
    {
        return Livewire::actingAs($pengguna)->test(PostTestManager::class, ['course' => $kursus]);
    }

    /** Kuota per UK (urutan UK), tanpa baris "belum dipetakan". @return array<int,int> */
    private function kuotaUk(PostTest $test): array
    {
        return collect($test->moduleQuotaPlan())->where('module_id', '!=', 0)->pluck('quota')->map(fn ($q) => (int) $q)->values()->all();
    }

    /** Baris rencana yang diharapkan pada mode total. */
    private function rencanaTotal(array $uk, array $pools, array $kuota, int $belumDipetakan = 0): array
    {
        $rencana = [];
        foreach ($uk as $i => $modul) {
            $rencana[] = ['module_id' => $modul->id, 'pool' => $pools[$i], 'quota' => $kuota[$i], 'manual' => false, 'mode' => 'total'];
        }
        if ($belumDipetakan > 0) {
            $rencana[] = ['module_id' => 0, 'pool' => $belumDipetakan, 'quota' => $belumDipetakan, 'manual' => false, 'mode' => 'total'];
        }

        return $rencana;
    }

    /** Peserta (terdaftar) menekan "Mulai" lewat pemutar nyata; mengembalikan percobaan yang dibuat. */
    private function mulaiPercobaan(PostTest $test, $kursus, $peserta = null): PostTestAttempt
    {
        $peserta ??= $this->makeUser('student');
        if (! $kursus->enrollments()->where('user_id', $peserta->id)->exists()) {
            $this->enroll($peserta, $kursus);
        }

        Livewire::actingAs($peserta)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');

        return PostTestAttempt::where('user_id', $peserta->id)->where('post_test_id', $test->id)->latest('id')->firstOrFail();
    }

    /** Jumlah soal snapshot per UK (kunci 0 = belum dipetakan). @return array<int,int> */
    private function snapshotPerUk(PostTestAttempt $percobaan): array
    {
        return PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->pluck('course_module_id')
            ->map(fn ($id) => (int) ($id ?? 0))->countBy()->sortKeys()->all();
    }

    /** Hitungan per UK yang diharapkan dari rencana: [module_id => quota], diurutkan menurut id. */
    private function kuotaMenurutRencana(PostTest $test): array
    {
        return collect($test->moduleQuotaPlan())->mapWithKeys(fn ($r) => [$r['module_id'] => $r['quota']])->sortKeys()->all();
    }

    // ------------------------------------------------------------------------------------------------ butir 9

    public function test_125_soal_12_uk_n40_empat_uk_empat_soal_dan_delapan_uk_tiga_soal(): void
    {
        [$kursus, $test, $uk] = $this->bankUk(self::BANK_125, 40);

        // 40 : 12 = 3 sisa 4. UK1-UK5 berbank terbesar (11), sisa 4 diberikan ke UK1-UK4 menurut urutan modul.
        $kuota = [4, 4, 4, 4, 3, 3, 3, 3, 3, 3, 3, 3];
        $this->assertSame($this->rencanaTotal($uk, self::BANK_125, $kuota), $test->moduleQuotaPlan());
        $this->assertSame(40, $test->questionsPerAttempt());
        $this->assertSame([3 => 8, 4 => 4], collect($kuota)->countBy()->sortKeys()->all(), 'Tepat 4 UK x 4 soal dan 8 UK x 3 soal');

        $percobaan = $this->mulaiPercobaan($test, $kursus);
        $this->assertSame(40, PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->count(), 'Snapshot peserta berisi tepat 40 soal');
        $this->assertSame($this->kuotaMenurutRencana($test), $this->snapshotPerUk($percobaan), 'Jumlah per UK di snapshot = rencana');

        $ids = PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->pluck('question_id');
        $this->assertSame($ids->count(), $ids->unique()->count(), 'Tanpa soal ganda');
        $this->assertSame(40, PostTestQuestion::where('post_test_id', $test->id)->whereIn('id', $ids)->count(), 'Semua dari bank Post-Test ini');
    }

    public function test_sisa_pembagian_diberikan_ke_uk_berbank_terbesar_lalu_urutan_modul(): void
    {
        // UK2 dan UK4 berbank 12, UK5 berbank 10, sisanya 9. Sisa 4 (40 mod 12) : UK2, UK4, UK5, lalu UK1 (bank 9 yang paling awal).
        $pools = [9, 12, 9, 12, 10, 9, 9, 9, 9, 9, 9, 9];
        [, $test, $uk] = $this->bankUk($pools, 40);

        $kuota = [4, 4, 3, 4, 4, 3, 3, 3, 3, 3, 3, 3];
        $this->assertSame($this->rencanaTotal($uk, $pools, $kuota), $test->moduleQuotaPlan());
        $this->assertSame(40, array_sum($kuota));
    }

    // ------------------------------------------------------------------------------------------------ butir 10

    public function test_uk_berbank_dua_soal_mendapat_dua_dan_kelebihannya_dibagikan_ulang_total_tetap_40(): void
    {
        $pools = [10, 10, 10, 2, 10, 10, 10, 10, 10, 10, 10, 10];
        [$kursus, $test, $uk] = $this->bankUk($pools, 40);

        // UK4 penuh di 2; sisa 38 dibagi ke 11 UK lain: 38 : 11 = 3 sisa 5, jadi 5 UK x 4 (UK1,2,3,5,6) dan 6 UK x 3.
        $kuota = [4, 4, 4, 2, 4, 4, 3, 3, 3, 3, 3, 3];
        $this->assertSame($this->rencanaTotal($uk, $pools, $kuota), $test->moduleQuotaPlan());
        $this->assertSame(40, $test->questionsPerAttempt());

        $percobaan = $this->mulaiPercobaan($test, $kursus);
        $this->assertSame(40, PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->count());
        $this->assertSame(2, $this->snapshotPerUk($percobaan)[$uk[3]->id], 'UK berbank 2 soal mengirim kedua soalnya');
    }

    public function test_pembagian_air_lebih_adil_daripada_putaran_naif(): void
    {
        // Bank 2, 10, 10 dan total 10: pembagian rata dengan batas bank = 2, 4, 4 (bukan 2, 5, 3).
        $this->assertSame([1 => 2, 2 => 4, 3 => 4], PostTest::splitTotalAcrossModules([1 => 2, 2 => 10, 3 => 10], 10));
        // Tiga UK, total 9, bank 1/4/4: UK1 penuh (1), sisa 8 dibagi 4 dan 4.
        $this->assertSame([5 => 1, 6 => 4, 7 => 4], PostTest::splitTotalAcrossModules([5 => 1, 6 => 4, 7 => 4], 9));
    }

    // ------------------------------------------------------------------------------------------------ butir 11

    public function test_soal_belum_dipetakan_ikut_semua_dan_dihitung_di_dalam_n(): void
    {
        $pools = array_fill(0, 12, 10);
        [$kursus, $test, $uk] = $this->bankUk($pools, 40, 5);

        // 5 belum dipetakan + 35 untuk 12 UK: 35 : 12 = 2 sisa 11, jadi 11 UK x 3 (UK1-UK11) dan 1 UK x 2 (UK12).
        $kuota = [3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 2];
        $this->assertSame($this->rencanaTotal($uk, $pools, $kuota, 5), $test->moduleQuotaPlan());
        $this->assertSame(40, $test->questionsPerAttempt());

        $tanpaUk = $test->questions()->whereNull('course_module_id')->pluck('id')->sort()->values()->all();
        for ($i = 0; $i < 5; $i++) {
            $percobaan = $this->mulaiPercobaan($test, $kursus);
            $this->assertSame(40, PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->count());
            $this->assertSame($this->kuotaMenurutRencana($test), $this->snapshotPerUk($percobaan));

            $ikut = PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->whereNull('course_module_id')->pluck('question_id')->sort()->values()->all();
            $this->assertSame($tanpaUk, $ikut, 'Kelima soal belum dipetakan selalu ikut semua');
        }
    }

    // ------------------------------------------------------------------------------------------------ butir 12

    public function test_validasi_minimal_satu_soal_per_uk_ditambah_soal_belum_dipetakan(): void
    {
        [$kursus, $test] = $this->bankUk(self::BANK_125);
        $admin = $this->makeUser('admin');

        foreach ([10, 11] as $terlaluKecil) {
            $c = $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', $terlaluKecil)->call('savePostTest');
            $c->assertHasErrors(['random_questions_count']);
            $this->assertSame('Minimal 12: 12 UK masing-masing 1 soal, ditambah 0 soal yang belum dipetakan.', $c->errors()->first('random_questions_count'));
            $c->assertSee('Minimal 12: 12 UK masing-masing 1 soal, ditambah 0 soal yang belum dipetakan.');
            $this->assertNull($test->fresh()->random_questions_count, "Nilai {$terlaluKecil} tidak boleh tersimpan");
        }

        // Batas bawah persis (1 soal per UK) boleh.
        $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 12)->call('savePostTest')->assertHasNoErrors();
        $this->assertSame(12, $test->fresh()->random_questions_count);
        $this->assertSame(array_fill(0, 12, 1), $this->kuotaUk($test->fresh()));
    }

    public function test_validasi_minimal_menghitung_soal_belum_dipetakan(): void
    {
        [$kursus, $test] = $this->bankUk(array_fill(0, 12, 10), null, 5);
        $admin = $this->makeUser('admin');

        $c = $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 16)->call('savePostTest');
        $c->assertHasErrors(['random_questions_count']);
        $this->assertSame('Minimal 17: 12 UK masing-masing 1 soal, ditambah 5 soal yang belum dipetakan.', $c->errors()->first('random_questions_count'));
        $this->assertNull($test->fresh()->random_questions_count);

        $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 17)->call('savePostTest')->assertHasNoErrors();
        $this->assertSame(17, $test->fresh()->random_questions_count);
    }

    public function test_validasi_tidak_boleh_melebihi_jumlah_soal_aktif_di_bank(): void
    {
        [$kursus, $test] = $this->bankUk(self::BANK_125);
        $admin = $this->makeUser('admin');

        $c = $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 126)->call('savePostTest');
        $c->assertHasErrors(['random_questions_count']);
        $this->assertSame('Tidak boleh lebih dari jumlah soal di bank (125).', $c->errors()->first('random_questions_count'));
        $c->assertSee('Tidak boleh lebih dari jumlah soal di bank (125).');
        $this->assertNull($test->fresh()->random_questions_count);

        // Sama dengan bank boleh (semua soal): ditolak hanya bila LEBIH besar.
        $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 125)->call('savePostTest')->assertHasNoErrors();
        $this->assertSame(125, $test->fresh()->random_questions_count);
    }

    public function test_n_sama_dengan_bank_pada_mode_uk_hanya_diperingatkan_bila_boleh_mengulang_bukan_ditolak(): void
    {
        [$kursus, $test] = $this->bankUk([6, 6], null);
        $admin = $this->makeUser('admin');

        $c = $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 12)->call('savePostTest');
        $c->assertHasNoErrors();
        $this->assertSame(12, $test->fresh()->random_questions_count, 'Peringatan, bukan penolakan');
        $c->assertSeeHtml('data-peringatan-total-variasi')->assertSee('tidak ada variasi');

        // Tanpa opsi mengulang tidak ada yang perlu bervariasi: tanpa peringatan.
        $c->set('allow_retry', false)->assertDontSeeHtml('data-peringatan-total-variasi');

        // Lebih kecil dari bank: bervariasi, tanpa peringatan.
        $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 8)->call('savePostTest')
            ->assertHasNoErrors()->assertDontSeeHtml('data-peringatan-total-variasi');
    }

    public function test_tanpa_pemetaan_uk_validasi_dan_rencana_lama_tidak_berubah(): void
    {
        [$kursus, $test] = $this->bankUk([], null, 10);
        $admin = $this->makeUser('admin');

        // Aturan lama "harus lebih kecil dari bank" tetap berlaku di mode tanpa UK.
        $c = $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 10)->call('savePostTest');
        $c->assertHasErrors(['random_questions_count']);
        $this->assertSame('Harus lebih kecil dari jumlah soal di bank (10) agar tiap percobaan mendapat soal berbeda.', $c->errors()->first('random_questions_count'));

        $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 4)->call('savePostTest')->assertHasNoErrors();
        $test = $test->fresh();
        $this->assertFalse($test->usesModuleBank());
        $this->assertSame([['module_id' => 0, 'pool' => 10, 'quota' => 10, 'manual' => false]], $test->moduleQuotaPlan(), 'Tanpa UK: baris lama, tanpa kunci mode');
        $this->assertSame(4, $test->questionsPerAttempt());
        $this->assertCount(4, $this->undiId($test, $this->makeUser('student')));
    }

    // ------------------------------------------------------------------------------------------------ butir 13

    public function test_kuota_manual_diabaikan_saat_n_terisi_tidak_terhapus_dan_berlaku_lagi_setelah_n_dikosongkan(): void
    {
        [$kursus, $test, $uk] = $this->bankUk([10, 10, 10], null);
        PostTestModuleQuota::create(['post_test_id' => $test->id, 'course_module_id' => $uk[0]->id, 'questions_count' => 2]);
        PostTestModuleQuota::create(['post_test_id' => $test->id, 'course_module_id' => $uk[1]->id, 'questions_count' => 5]);
        $admin = $this->makeUser('admin');

        $sebelum = $test->fresh()->moduleQuotaPlan();
        $this->assertSame([2, 5, 7], $this->kuotaUk($test->fresh()), 'Dasar: kuota manual 2 dan 5, UK3 otomatis 7');
        $this->assertTrue($sebelum[0]['manual'] && $sebelum[1]['manual']);

        // N diisi 9: dibagi rata 3-3-3, kuota manual (2 dan 5) diabaikan.
        $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 9)->call('savePostTest')->assertHasNoErrors();
        $test = $test->fresh();
        $this->assertSame($this->rencanaTotal($uk, [10, 10, 10], [3, 3, 3]), $test->moduleQuotaPlan());
        $this->assertSame(9, $test->questionsPerAttempt());

        // Datanya TIDAK dihapus.
        $this->assertSame([$uk[0]->id => 2, $uk[1]->id => 5], $test->moduleQuotas()->pluck('questions_count', 'course_module_id')->map(fn ($v) => (int) $v)->sortKeys()->all());

        // N dikosongkan: kuota manual berlaku kembali, rencana sama persis dengan sebelum N diisi.
        $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', '')->call('savePostTest')->assertHasNoErrors();
        $this->assertNull($test->fresh()->random_questions_count);
        $this->assertSame($sebelum, $test->fresh()->moduleQuotaPlan());
        $this->assertSame([2, 5, 7], $this->kuotaUk($test->fresh()));
    }

    // ------------------------------------------------------------------------------------------------ butir 14

    public function test_n_kosong_hasilnya_sama_persis_dengan_perilaku_sebelum_l11(): void
    {
        $pools = self::BANK_125;
        [$kursus, $test, $uk] = $this->bankUk($pools, null, 5);

        // Angka ini diukur di main 5c2bf71 SEBELUM L-11 (probe): kuota otomatis ~70% per UK + 5 soal belum dipetakan = 94.
        $kuota = [8, 8, 8, 8, 8, 7, 7, 7, 7, 7, 7, 7];
        $harap = [];
        foreach ($uk as $i => $modul) {
            $harap[] = ['module_id' => $modul->id, 'pool' => $pools[$i], 'quota' => $kuota[$i], 'manual' => false];
        }
        $harap[] = ['module_id' => 0, 'pool' => 5, 'quota' => 5, 'manual' => false];

        $this->assertSame($harap, $test->moduleQuotaPlan(), 'Empat kunci per baris, tanpa penanda mode');
        $this->assertSame(94, $test->questionsPerAttempt());
        $this->assertSame(94, PostTestAttemptQuestion::where('attempt_id', $this->mulaiPercobaan($test, $kursus)->id)->count());

        // Angka 0 tersimpan (bukan null) juga berarti kosong.
        $test->update(['random_questions_count' => 0]);
        $this->assertSame($harap, $test->fresh()->moduleQuotaPlan());

        // Tanpa opsi mengulang: semua soal tiap UK (perilaku lama).
        $test->update(['random_questions_count' => null, 'allow_retry' => false]);
        $this->assertSame(130, $test->fresh()->questionsPerAttempt());
    }

    // ------------------------------------------------------------------------------------------------ butir 15

    public function test_status_hijau_menampilkan_angka_yang_sama_dengan_snapshot_dan_kotak_kuota_nonaktif(): void
    {
        [$kursus, $test, $uk] = $this->bankUk(self::BANK_125, 40);
        $admin = $this->makeUser('admin');

        $c = $this->manager($admin, $kursus);
        $c->assertSee('Jumlah soal per percobaan (total)')
            ->assertSee('Tiap percobaan mendapat 40 dari 125 soal, dibagi rata ke 12 UK (8 UK × 3 soal, 4 UK × 4 soal).')
            ->assertDontSee('tidak dipakai')
            ->assertDontSee('Isi jumlah total di atas untuk membagi rata ke semua UK.');

        $html = $c->html();
        $this->assertSame(12, substr_count($html, 'disabled data-kuota-input'), 'Kotak kuota tiap UK nonaktif');
        $this->assertSame(12, substr_count($html, 'disabled data-kuota-atur'), 'Tombol Atur tiap UK nonaktif');
        $this->assertSame(12, substr_count($html, 'diatur dari jumlah total'));
        $this->assertSame(12, substr_count($html, '(bagi rata)'));
        $this->assertStringNotContainsString('(manual)', $html);
        $this->assertStringNotContainsString('(otomatis)', $html);
        $c->assertDontSeeHtml('saveQuota(')->assertDontSeeHtml('wire:model="quotaInputs.');

        // Angka di layar (40) = jumlah soal di snapshot peserta, dan label per UK = kuota rencana.
        preg_match('/Tiap percobaan mendapat (\d+) dari (\d+) soal/', $html, $m);
        $percobaan = $this->mulaiPercobaan($test, $kursus);
        $this->assertSame((int) $m[1], PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->count());
        $this->assertSame(40, $c->viewData('totalSummary')['per_attempt']);
        $this->assertSame(40, $c->viewData('questionsPerAttempt'));
        $this->assertSame([[8, 3], [4, 4]], $c->viewData('totalSummary')['groups']);

        $rencana = collect($test->moduleQuotaPlan())->keyBy('module_id');
        foreach ($c->viewData('sections') as $bagian) {
            if ($bagian['module_id'] !== 0) {
                $this->assertSame($rencana[$bagian['module_id']]['quota'], $bagian['quota'], 'Label per UK = kuota rencana yang sama dengan pengundian');
                $this->assertFalse($bagian['manual']);
            }
        }
        $c->assertSee('Per percobaan:');

        // Layar peserta (sebelum mulai) juga memakai angka yang sama.
        $peserta = $this->makeUser('student');
        $this->enroll($peserta, $kursus);
        Livewire::actingAs($peserta)->test(PostTestPlayer::class, ['postTest' => $test])->assertSee('40 Soal')->assertDontSee('125 Soal');
    }

    public function test_status_hijau_menyebut_soal_belum_dipetakan(): void
    {
        [$kursus] = $this->bankUk(array_fill(0, 12, 10), 40, 5);
        $admin = $this->makeUser('admin');

        $this->manager($admin, $kursus)
            ->assertSee('Tiap percobaan mendapat 40 dari 125 soal, dibagi rata ke 12 UK (1 UK × 2 soal, 11 UK × 3 soal), ditambah 5 soal belum dipetakan.')
            ->assertSee('dan dihitung di dalam jumlah total');
    }

    public function test_status_hijau_satu_nilai_bila_semua_uk_mendapat_jumlah_sama(): void
    {
        [$kursus] = $this->bankUk([10, 10, 10], 9);
        $admin = $this->makeUser('admin');

        $this->manager($admin, $kursus)->assertSee('Tiap percobaan mendapat 9 dari 30 soal, dibagi rata ke 3 UK (3 UK × 3 soal).');
    }

    public function test_n_kosong_tampilan_lama_tetap_dengan_kalimat_penutup_baru(): void
    {
        [$kursus, , $uk] = $this->bankUk([10, 10, 10], null);
        $admin = $this->makeUser('admin');

        $c = $this->manager($admin, $kursus);
        $c->assertSee('Isi jumlah total di atas untuk membagi rata ke semua UK.')
            ->assertSee('tiap percobaan mendapat 21 dari 30 soal')
            ->assertSee('(otomatis)')
            ->assertDontSee('tidak dipakai')
            ->assertDontSee('diatur dari jumlah total')
            ->assertDontSee('(bagi rata)')
            ->assertSeeHtml('wire:model="quotaInputs.' . $uk[0]->id . '"')
            ->assertSeeHtml('saveQuota(' . $uk[0]->id . ')');
        $this->assertNull($c->viewData('totalSummary'));
        $this->assertStringNotContainsString('disabled data-kuota-input', $c->html());
    }

    public function test_konfirmasi_pindah_uk_tidak_lagi_menyatakan_jumlah_tidak_dipakai(): void
    {
        // Kursus punya UK tetapi belum ada soal terpetakan: tombol "Pindahkan ke UK" memakai konfirmasi pengaktifan Bank Soal per UK.
        [$kursus] = $this->bankUk([], null, 4);
        CourseModule::factory()->create(['course_id' => $kursus->id, 'order' => 1]);
        $admin = $this->makeUser('admin');

        $this->manager($admin, $kursus)
            ->assertSee('Memetakan soal ke UK mengaktifkan Bank Soal per UK')
            ->assertSee('menjadi jumlah total yang dibagi rata ke semua UK')
            ->assertDontSee('tidak dipakai lagi');
    }

    // ------------------------------------------------------------------------------------------------ butir 16

    public function test_soal_arsip_tidak_dihitung_di_bank_uk_maupun_di_m_dan_pembagian_memakai_soal_aktif(): void
    {
        [$kursus, $test, $uk] = $this->bankUk([6, 6, 6], 7);
        // UK1: 3 dari 6 soal diarsipkan (pool aktif 3). UK3: semua diarsipkan (UK keluar dari pembagian). Bank aktif M = 3 + 6 = 9.
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[0]->id)->limit(3)->pluck('id'));
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[2]->id)->pluck('id'));
        $test = $test->fresh();

        // 7 : 2 UK = 3 sisa 1. UK1 (bank 3) penuh di 3, sisa 4 untuk UK2.
        $this->assertSame([
            ['module_id' => $uk[0]->id, 'pool' => 3, 'quota' => 3, 'manual' => false, 'mode' => 'total'],
            ['module_id' => $uk[1]->id, 'pool' => 6, 'quota' => 4, 'manual' => false, 'mode' => 'total'],
        ], $test->moduleQuotaPlan());

        $percobaan = $this->mulaiPercobaan($test, $kursus);
        $arsip = PostTestQuestion::where('post_test_id', $test->id)->whereNotNull('archived_at')->pluck('id');
        $dipilih = PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->pluck('question_id');
        $this->assertCount(7, $dipilih);
        $this->assertSame([], $dipilih->intersect($arsip)->values()->all(), 'Soal arsip tidak diundi');
        $this->assertArrayNotHasKey($uk[2]->id, $this->snapshotPerUk($percobaan));

        // Validasi memakai bank AKTIF (9), bukan seluruh soal (18): 10 ditolak dengan angka 9.
        $admin = $this->makeUser('admin');
        $c = $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 10)->call('savePostTest');
        $this->assertSame('Tidak boleh lebih dari jumlah soal di bank (9).', $c->errors()->first('random_questions_count'));
        // Minimum = 2 UK aktif (bukan 3 UK), jadi 2 diterima.
        $this->manager($admin, $kursus)->set('allow_retry', true)->set('random_questions_count', 2)->call('savePostTest')->assertHasNoErrors();
        $this->assertSame([1, 1], $this->kuotaUk($test->fresh()));
    }

    public function test_uk_tanpa_soal_aktif_tidak_dihitung_dan_tidak_menerima_kuota(): void
    {
        [$kursus, $test, $uk] = $this->bankUk([10, 10], 9);
        CourseModule::factory()->create(['course_id' => $kursus->id, 'order' => 9, 'title' => 'UK Kosong']);

        // 9 : 2 UK (UK kosong tidak dihitung) = 4 sisa 1: UK1 mendapat 5 (bank sama besar, urutan modul), UK2 mendapat 4.
        $this->assertSame($this->rencanaTotal($uk, [10, 10], [5, 4]), $test->fresh()->moduleQuotaPlan());
        $this->assertSame(9, $test->fresh()->questionsPerAttempt());
    }

    // ------------------------------------------------------------------------------------------------ determinisme dan sifat pembagian

    public function test_rencana_deterministik_sama_di_tiap_panggilan_dan_tiap_salinan(): void
    {
        [, $test] = $this->bankUk([9, 12, 9, 12, 10, 9, 9, 9, 9, 9, 9, 9], 40, 3);
        $pertama = $test->moduleQuotaPlan();

        for ($i = 0; $i < 10; $i++) {
            $this->assertSame($pertama, $test->moduleQuotaPlan());
            $this->assertSame($pertama, PostTest::findOrFail($test->id)->moduleQuotaPlan());
        }
        $this->assertSame(40, array_sum(array_column($pertama, 'quota')));
    }

    public function test_pembagian_selalu_tepat_n_adil_dan_tanpa_uk_kosong_untuk_semua_n_yang_sah(): void
    {
        $kumpulanBank = [
            [11, 11, 11, 11, 11, 10, 10, 10, 10, 10, 10, 10],
            [10, 10, 10, 2, 10, 10, 10, 10, 10, 10, 10, 10],
            [1, 1, 20, 3, 7, 7, 2, 15, 4, 9],
            [5],
            [1, 1, 1],
            [30, 1],
        ];

        foreach ($kumpulanBank as $pools) {
            $bank = array_sum($pools);
            $pools = array_combine(range(100, 99 + count($pools)), $pools);

            for ($n = count($pools); $n <= $bank; $n++) {
                $kuota = PostTest::splitTotalAcrossModules($pools, $n);
                $label = 'bank ' . implode(',', $pools) . " N={$n}";

                $this->assertSame(array_keys($pools), array_keys($kuota), $label . ': urutan UK dipertahankan');
                $this->assertSame($n, array_sum($kuota), $label . ': total tepat N');
                foreach ($kuota as $id => $k) {
                    $this->assertGreaterThanOrEqual(1, $k, $label . ': tidak ada UK dengan 0 soal');
                    $this->assertLessThanOrEqual($pools[$id], $k, $label . ': tidak melebihi bank UK');
                }
                // Adil: UK yang belum penuh tidak pernah kalah lebih dari 1 soal dari UK mana pun.
                $belumPenuh = array_filter($kuota, fn ($k, $id) => $k < $pools[$id], ARRAY_FILTER_USE_BOTH);
                if ($belumPenuh !== []) {
                    $this->assertLessThanOrEqual(min($belumPenuh) + 1, max($kuota), $label . ': pembagian rata');
                }
                $this->assertSame($kuota, PostTest::splitTotalAcrossModules($pools, $n), $label . ': deterministik');
            }
        }
    }

    public function test_n_di_luar_batas_diperlakukan_aman_oleh_pembagi(): void
    {
        $pools = [10 => 4, 11 => 6, 12 => 1];

        // Di bawah minimum (3 UK): satu soal per UK.
        $this->assertSame([10 => 1, 11 => 1, 12 => 1], PostTest::splitTotalAcrossModules($pools, 2));
        $this->assertSame([10 => 1, 11 => 1, 12 => 1], PostTest::splitTotalAcrossModules($pools, 0));
        $this->assertSame([10 => 1, 11 => 1, 12 => 1], PostTest::splitTotalAcrossModules($pools, -7));
        // Di atas bank: ambil semua.
        $this->assertSame($pools, PostTest::splitTotalAcrossModules($pools, 11));
        $this->assertSame($pools, PostTest::splitTotalAcrossModules($pools, 5000));
        $this->assertSame([], PostTest::splitTotalAcrossModules([], 10));
    }

    // ------------------------------------------------------------------------------------------------ ketahanan (bank berubah sesudah N disimpan)

    public function test_n_di_atas_bank_sesudah_soal_diarsipkan_percobaan_tidak_gagal_dan_admin_diperingatkan(): void
    {
        [$kursus, $test, $uk] = $this->bankUk([10, 10, 10], 20);
        $admin = $this->makeUser('admin');
        $this->manager($admin, $kursus)->assertDontSeeHtml('data-peringatan-total-bank');

        // 18 dari 30 soal diarsipkan: bank aktif 12 < N tersimpan (20).
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[0]->id)->limit(8)->pluck('id'));
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[1]->id)->limit(5)->pluck('id'));
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[2]->id)->limit(5)->pluck('id'));
        $test = $test->fresh();

        $this->assertSame(12, $test->questionsPerAttempt(), 'N di atas bank: ambil semua');
        $percobaan = $this->mulaiPercobaan($test, $kursus);
        $this->assertSame(12, PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->count(), 'Percobaan tidak gagal');

        $c = $this->manager($admin, $kursus);
        $c->assertSeeHtml('data-peringatan-total-bank')->assertSee('lebih besar dari jumlah soal di bank (12)')
            ->assertSee('Peserta mendapat semua 12 soal');
        $this->assertTrue($c->viewData('totalSummary')['above_bank']);
    }

    public function test_n_di_bawah_minimum_sesudah_soal_dipindah_percobaan_tidak_gagal_dan_admin_diperingatkan(): void
    {
        [$kursus, $test, $uk] = $this->bankUk([10, 10, 10, 10], 8);   // minimum 4 (aman), disimpan 8
        $admin = $this->makeUser('admin');
        $this->manager($admin, $kursus)->assertDontSeeHtml('data-peringatan-total-minimum');

        // 7 soal dilepas dari UK (belum dipetakan): minimum menjadi 4 UK + 7 = 11 > N tersimpan (8).
        PostTestQuestion::whereIn('id', $test->questions()->where('course_module_id', $uk[3]->id)->limit(7)->pluck('id'))->update(['course_module_id' => null]);
        $test = $test->fresh();

        $this->assertSame(11, $test->questionsPerAttempt(), '1 soal per UK + semua soal belum dipetakan');
        $percobaan = $this->mulaiPercobaan($test, $kursus);
        $this->assertSame(11, PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->count(), 'Percobaan tidak gagal');
        $this->assertSame(7, $this->snapshotPerUk($percobaan)[0]);
        $this->assertSame([1, 1, 1, 1], array_values(array_diff_key($this->snapshotPerUk($percobaan), [0 => 1])), 'Tiap UK tetap diuji dengan 1 soal');

        $c = $this->manager($admin, $kursus);
        $c->assertSeeHtml('data-peringatan-total-minimum')->assertSee('kurang dari minimum 11')
            ->assertSee('Peserta tetap mendapat 11 soal');
        $this->assertTrue($c->viewData('totalSummary')['below_minimum']);
    }

    public function test_soal_dihapus_atau_dipindah_antar_uk_n_tetap_tepat_selama_bank_cukup(): void
    {
        [$kursus, $test, $uk] = $this->bankUk([10, 10, 10], 12);
        $this->assertSame([4, 4, 4], $this->kuotaUk($test));

        // Soal dihapus (UK2 tinggal 3) dan sisa soal UK3 dipindah ke UK1: total tetap 12 dan UK2 penuh di batas banknya.
        PostTestQuestion::whereIn('id', $test->questions()->where('course_module_id', $uk[1]->id)->limit(7)->pluck('id'))->delete();
        PostTestQuestion::where('course_module_id', $uk[2]->id)->update(['course_module_id' => $uk[0]->id]);
        $test = $test->fresh();

        // Dua UK tersisa: UK1 20 soal, UK2 3 soal. 12 : 2 = 6 sisa 0; UK2 penuh di 3, sisa 9 untuk UK1.
        $this->assertSame([9, 3], $this->kuotaUk($test));
        $this->assertSame(12, $test->questionsPerAttempt());
        $this->assertSame(12, PostTestAttemptQuestion::where('attempt_id', $this->mulaiPercobaan($test, $kursus)->id)->count());
    }

    // ------------------------------------------------------------------------------------------------ banyak percobaan, snapshot, penilaian

    public function test_seratus_lebih_percobaan_selalu_tepat_n_dengan_jumlah_per_uk_sesuai_rencana(): void
    {
        $pools = [8, 8, 8, 8, 6, 6, 6, 6, 5, 5, 5, 5];
        [$kursus, $test] = $this->bankUk($pools, 41, 4);
        $kuotaRencana = $this->kuotaMenurutRencana($test);
        $this->assertSame(41, array_sum($kuotaRencana));
        $this->assertSame(4, $kuotaRencana[0]);

        $peserta = collect(range(1, 6))->map(fn () => $this->makeUser('student'));
        $semuaSoalMuncul = [];

        for ($i = 0; $i < 108; $i++) {
            $percobaan = $this->percobaanBaru($test, $peserta[$i % 6]);
            $test->generateQuestionsForAttempt($percobaan);

            $this->assertSame(41, PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->count(), "Percobaan ke-{$i}");
            $this->assertSame($kuotaRencana, $this->snapshotPerUk($percobaan), "Percobaan ke-{$i}: jumlah per UK");
            foreach (PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->pluck('question_id') as $id) {
                $semuaSoalMuncul[$id] = true;
            }
        }

        // Pengundian lama (prioritas soal yang belum pernah muncul) tetap bekerja: seluruh bank akhirnya muncul.
        $this->assertCount($test->questions()->count(), $semuaSoalMuncul, 'Semua soal bank pernah diundi');
    }

    public function test_pengundian_memprioritaskan_soal_yang_belum_pernah_muncul_pada_mode_total(): void
    {
        [, $test] = $this->bankUk([6, 6], 6);   // 3 per UK dari bank 6: dua percobaan berurutan harus saling lepas
        $peserta = $this->makeUser('student');

        $pertama = $this->undiId($test, $peserta);
        $kedua = $this->undiId($test, $peserta);

        $this->assertCount(6, $pertama);
        $this->assertSame([], array_values(array_intersect($pertama, $kedua)), 'Percobaan kedua mengambil soal yang belum pernah muncul');
    }

    public function test_percobaan_lama_memakai_snapshot_walau_n_atau_bank_berubah_sesudahnya(): void
    {
        // Sebelum rilis: N kosong, percobaan lama berisi 94 soal (jalur lama). Sesudah N diisi 40, percobaan baru berisi 40.
        [$kursus, $test, $uk] = $this->bankUk(self::BANK_125, null, 5);
        $pesertaLama = $this->makeUser('student');
        $lama = $this->mulaiPercobaan($test, $kursus, $pesertaLama);
        $idLama = PostTestAttemptQuestion::where('attempt_id', $lama->id)->orderBy('display_order')->pluck('question_id')->all();
        $this->assertCount(94, $idLama);

        $test->update(['random_questions_count' => 40]);
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[0]->id)->limit(4)->pluck('id'));
        $test = $test->fresh();

        $this->assertCount(94, $test->getLockedQuestionsForAttempt($lama->fresh()), 'Percobaan lama utuh (snapshot)');
        $this->assertSame($idLama, $test->getLockedQuestionsForAttempt($lama->fresh())->pluck('id')->all());
        $this->assertSame(94, PostTestAttemptQuestion::where('attempt_id', $lama->id)->count());

        $baru = $this->mulaiPercobaan($test, $kursus);
        $this->assertSame(40, PostTestAttemptQuestion::where('attempt_id', $baru->id)->count());
    }

    public function test_poin_berbeda_antar_uk_skor_dihitung_dari_snapshot_tanpa_pembobotan_kuota(): void
    {
        [$kursus, $test] = $this->bankUk([], 6);
        $ukA = CourseModule::factory()->create(['course_id' => $kursus->id, 'order' => 1, 'title' => 'UK A']);
        $ukB = CourseModule::factory()->create(['course_id' => $kursus->id, 'order' => 2, 'title' => 'UK B']);
        $this->tambahSoal($test, 6, $ukA->id, 'A', 1);
        $this->tambahSoal($test, 6, $ukB->id, 'B', 3);
        $test = $test->fresh();

        // 6 : 2 UK = 3 per UK. Poin tiap soal ikut dari soalnya (UK A = 1, UK B = 3), bukan dari kuota.
        $this->assertSame([3, 3], $this->kuotaUk($test));
        $peserta = $this->makeUser('student');
        $this->enroll($peserta, $kursus);

        $pemutar = Livewire::actingAs($peserta)->test(PostTestPlayer::class, ['postTest' => $test])->call('startAttempt');
        $percobaan = PostTestAttempt::where('user_id', $peserta->id)->firstOrFail();
        $this->assertSame(3 * 1 + 3 * 3, (int) PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->sum('point'));
        $this->assertSame([1 => 3, 3 => 3], PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->pluck('point')->countBy()->sortKeys()->all());

        // Jawab benar hanya soal UK B (poin 3): 9 dari 12 poin = 75, dihitung dari snapshot.
        foreach ($test->getLockedQuestionsForAttempt($percobaan) as $q) {
            $pemutar->call('selectOption', $q->id, (int) $q->course_module_id === $ukB->id ? $this->correctOptionId($q) : $this->wrongOptionId($q));
        }
        $pemutar->call('submitPostTest');
        $this->assertEquals(75, $percobaan->fresh()->score);

        $skorUk = collect(PostTestAttempt::moduleScoresFor([$percobaan->id])[$percobaan->id])->keyBy('module_id');
        $this->assertEquals(0, $skorUk[$ukA->id]['percent']);
        $this->assertEquals(100, $skorUk[$ukB->id]['percent']);
        $this->assertSame(3, $skorUk[$ukA->id]['total']);
        $this->assertSame(9, $skorUk[$ukB->id]['total']);
    }

    public function test_pengaturan_baru_tidak_mengubah_post_test_lain(): void
    {
        [$kursus, $test] = $this->bankUk(self::BANK_125, 40);
        [, $lain] = $this->bankUk(self::BANK_125, null);

        $this->assertSame(40, $test->questionsPerAttempt());
        $this->assertNull($lain->random_questions_count);
        $this->assertSame(89, $lain->fresh()->questionsPerAttempt(), 'Post-Test lain dengan N kosong tetap memakai kuota otomatis lama');
    }

    // ------------------------------------------------------------------------------------------------ kueri baca ops (dampak rilis)

    /** Kueri dari instruksi L-11 bagian 2.4, PERSIS (spasi dinormalkan saat dibandingkan dengan dokumen). */
    private const KUERI_OPS_INSTRUKSI = <<<'SQL'
SELECT pt.id, pt.course_id, pt.type, pt.random_questions_count,
       COUNT(q.id) AS bank_aktif,
       SUM(q.course_module_id IS NOT NULL) AS terpetakan
FROM post_tests pt
JOIN post_test_questions q ON q.post_test_id = pt.id AND q.archived_at IS NULL
WHERE pt.type = 'post_test' AND pt.random_questions_count IS NOT NULL
GROUP BY pt.id, pt.course_id, pt.type, pt.random_questions_count
HAVING terpetakan > 0;
SQL;

    /** Blok ```sql pertama sesudah judul bagian tertentu di dokumen L-11 (kueri ops tidak boleh menyimpang dari yang diuji di sini). */
    private function kueriDariDokumen(string $judul): string
    {
        $dokumen = file_get_contents(base_path('docs/paket-e/L11-JUMLAH-TOTAL-POST-TEST-BAGI-RATA.md'));
        $this->assertSame(1, preg_match('/' . preg_quote($judul, '/') . '.*?```sql\R(.*?)```/s', $dokumen, $m), "Kueri \"{$judul}\" tidak ditemukan di dokumen");

        return trim($m[1]);
    }

    private function rapikan(string $sql): string
    {
        return trim(preg_replace('/\s+/', ' ', $sql));
    }

    /** Post-Test uji kueri ops: A = target (ber-N, ada soal terpetakan), lainnya pengecoh yang TIDAK boleh muncul. */
    private function seedKueriOps(): array
    {
        // A: N=40, 3 soal aktif terpetakan + 2 belum dipetakan + 4 soal arsip terpetakan (arsip tidak dihitung).
        [, $a, $ukA] = $this->bankUk([2, 1], 40, 2);
        $this->arsipkanLangsung($this->tambahSoal($a, 4, $ukA[0]->id, 'AR'));

        // B: N terisi tetapi tidak ada soal terpetakan. C: terpetakan tetapi N kosong. D: N terisi tetapi satu-satunya soal
        // terpetakan sudah diarsipkan (tidak terpetakan secara aktif). E: Pre-Test dengan N dan soal terpetakan.
        [, $b] = $this->bankUk([], 5, 6);
        [, $c] = $this->bankUk([3], null);
        [, $d, $ukD] = $this->bankUk([], 5, 4);
        $this->arsipkanLangsung($this->tambahSoal($d, 2, CourseModule::factory()->create(['course_id' => $d->course_id])->id, 'AD'));
        $kursusE = $this->makeCourse();
        $e = $this->makeTest($kursusE, 'pre_test', 0, ['random_questions_count' => 3]);
        $this->tambahSoal($e, 4, CourseModule::factory()->create(['course_id' => $kursusE->id])->id, 'PRE');

        return compact('a', 'b', 'c', 'd', 'e');
    }

    public function test_kueri_ops_di_dokumen_sama_dengan_instruksi_dan_hanya_mengembalikan_post_test_yang_terpengaruh(): void
    {
        $this->assertSame($this->rapikan(self::KUERI_OPS_INSTRUKSI), $this->rapikan($this->kueriDariDokumen('Kueri baca untuk ops')), 'Kueri di dokumen harus PERSIS kueri instruksi');

        ['a' => $a] = $this->seedKueriOps();
        $baris = DB::select($this->kueriDariDokumen('Kueri baca untuk ops'));

        $this->assertCount(1, $baris, 'Hanya Post-Test yang punya N dan soal aktif terpetakan');
        $this->assertSame($a->id, (int) $baris[0]->id);
        $this->assertSame($a->course_id, (int) $baris[0]->course_id);
        $this->assertSame('post_test', $baris[0]->type);
        $this->assertSame(40, (int) $baris[0]->random_questions_count);
        $this->assertSame(5, (int) $baris[0]->bank_aktif, 'Soal arsip tidak dihitung');
        $this->assertSame(3, (int) $baris[0]->terpetakan);
    }

    public function test_kueri_ops_tambahan_memberi_estimasi_jumlah_soal_sesudah_rilis(): void
    {
        ['a' => $a] = $this->seedKueriOps();
        $baris = DB::select($this->kueriDariDokumen('Kueri tambahan (opsional)'));

        $this->assertCount(1, $baris);
        $this->assertSame($a->id, (int) $baris[0]->id);
        $this->assertSame(5, (int) $baris[0]->bank_aktif);
        $this->assertSame(2, (int) $baris[0]->uk_bersoal);
        $this->assertSame(2, (int) $baris[0]->belum_dipetakan);
        $this->assertSame(4, (int) $baris[0]->minimum_soal, '2 UK + 2 belum dipetakan');
        $this->assertSame(5, (int) $baris[0]->setelah_rilis, 'N=40 di atas bank 5: peserta mendapat semua 5 soal');
        $this->assertSame($a->fresh()->questionsPerAttempt(), (int) $baris[0]->setelah_rilis, 'Estimasi kueri = angka yang dihitung kode');
    }
}
