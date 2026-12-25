<?php

namespace Tests\Feature;

use App\Livewire\Admin\PreTestManager;
use App\Livewire\Classroom\PreTestPlayer;
use App\Livewire\Classroom\Show;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PostTest;
use App\Models\PostTestAnswer;
use App\Models\PostTestAttempt;
use App\Models\PostTestAttemptQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsArsipSoalFixtures;
use Tests\TestCase;

/**
 * L-11: Bank Soal untuk Pre-Test. Admin mengisi "Jumlah soal per peserta" (post_tests.random_questions_count, kolom lama, tanpa
 * migrasi); peserta hanya menerima sejumlah soal acak dari bank, skornya dihitung dari soal di snapshot percobaan, dan layar
 * sebelum mulai (serta sidebar kelas) menampilkan jumlah itu, bukan jumlah bank. Hak akses PreTestManager dites di
 * Security\PreTestManagerAccessTest.
 *
 * Fixture memakai kolom "Soal RAHASIA-n" / "Opsi k" supaya "tidak memuat teks soal/opsi dari bank" bisa dicek dengan teks nyata.
 * Waktu dibekukan di setUp (setUpArsip) dan dikembalikan di tearDown. Tidak ada kolom json yang dibandingkan di sini, jadi tes
 * ini aman terhadap urutan kunci JSON MySQL 8.
 */
class PreTestBankSoalTest extends TestCase
{
    use RefreshDatabase;
    use BuildsArsipSoalFixtures;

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

    // ------------------------------------------------------------------ fixture

    /**
     * Kursus + Pre-Test dengan $bank soal aktif (soal pertama benar di tiap soal, poin 1).
     *
     * @return array{0:Course,1:PostTest,2:User} kursus, Pre-Test, instruktur pemilik
     */
    private function preTestDenganBank(int $bank, array $atribut = []): array
    {
        $pemilik = $this->makeUser('instructor');
        $kursus = $this->makeCourse($pemilik);
        $pre = $this->makeTest($kursus, 'pre_test', 0, $atribut);
        $this->tambahSoal($pre, $bank, null, 'RAHASIA');

        return [$kursus, $pre->fresh(), $pemilik];
    }

    private function manager(User $user, Course $kursus): Testable
    {
        // fresh(): satu proses uji memakai objek model yang sama, relasi preTest yang sudah di-cache akan basi (bukan perilaku produksi).
        return Livewire::actingAs($user)->test(PreTestManager::class, ['course' => $kursus->fresh()]);
    }

    private function peserta(Course $kursus): User
    {
        $peserta = $this->makeUser('student');
        $this->enroll($peserta, $kursus);

        return $peserta;
    }

    private function pemain(User $peserta, PostTest $pre): Testable
    {
        return Livewire::actingAs($peserta)->test(PreTestPlayer::class, ['preTest' => $pre->fresh()]);
    }

    /** @return array{0:Testable,1:array<int,int>,2:PostTestAttempt} pemain, id soal di snapshot (urutan tampil), percobaan */
    private function mulai(User $peserta, PostTest $pre): array
    {
        $pemain = $this->pemain($peserta, $pre)->call('startAttempt');
        $percobaan = PostTestAttempt::where('user_id', $peserta->id)->where('post_test_id', $pre->id)->firstOrFail();

        return [$pemain, $this->idSnapshot($percobaan), $percobaan];
    }

    /** @return array<int,int> */
    private function idSnapshot(PostTestAttempt $percobaan): array
    {
        return PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->orderBy('display_order')
            ->pluck('question_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Jawab semua soal di komponen: $benar soal pertama (urutan snapshot) dijawab benar, sisanya salah. */
    private function jawab(Testable $pemain, int $benar): Testable
    {
        foreach (collect($pemain->get('questions'))->values() as $i => $soal) {
            $pemain->call('selectOption', $soal->id, $i < $benar ? $this->correctOptionId($soal) : $this->wrongOptionId($soal));
        }

        return $pemain;
    }

    private function simpanJumlah(Testable $manager, mixed $nilai): Testable
    {
        return $manager->set('random_questions_count', $nilai)->call('savePreTest');
    }

    // ------------------------------------------------------------------ butir 1: tepat N soal dari bank, tanpa duplikat

    public function test_admin_menyimpan_jumlah_per_peserta_dan_peserta_mendapat_tepat_n_soal_dari_bank_pre_test_itu_tanpa_duplikat(): void
    {
        [$kursus, $pre, $pemilik] = $this->preTestDenganBank(10);
        // Pengecoh: bank Post-Test di kursus yang sama dan bank Pre-Test kursus lain TIDAK boleh ikut diundi.
        $this->makeTest($kursus, 'post_test', 10);
        [, $preLain] = $this->preTestDenganBank(10);
        $idBank = $pre->questions()->pluck('id')->map(fn ($id) => (int) $id)->all();

        $manager = $this->manager($pemilik, $kursus);
        $this->simpanJumlah($manager, '4')->assertHasNoErrors()->assertSet('random_questions_count', 4);
        $this->assertSame(4, $pre->fresh()->random_questions_count);
        $this->assertNull($preLain->fresh()->random_questions_count, 'Pre-Test kursus lain tidak ikut berubah');

        // Diuji berulang: tiap peserta mendapat tepat 4 soal, semuanya dari bank Pre-Test ini, tanpa duplikat.
        $semua = [];
        foreach (range(1, 8) as $ke) {
            [$pemain, $ids, $percobaan] = $this->mulai($this->peserta($kursus), $pre);

            $this->assertCount(4, $ids, "peserta ke-{$ke}");
            $this->assertSame($ids, array_values(array_unique($ids)), 'tanpa duplikat');
            $this->assertSame([], array_diff($ids, $idBank), 'semua soal berasal dari bank Pre-Test ini');
            $this->assertSame([1, 2, 3, 4], PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->orderBy('display_order')
                ->pluck('display_order')->map(fn ($n) => (int) $n)->all());
            $this->assertCount(4, $pemain->get('questions'));
            $semua = array_merge($semua, $ids);
        }

        // Undian benar-benar acak dari bank (bukan 4 soal pertama yang tetap).
        $this->assertGreaterThan(4, count(array_unique($semua)));
    }

    // ------------------------------------------------------------------ butir 2: skor dari N soal di snapshot

    public function test_skor_dihitung_dari_soal_di_snapshot_saja(): void
    {
        [$kursus, $pre] = $this->preTestDenganBank(10, ['random_questions_count' => 4]);

        // 4 benar dari 4 = 100 (bukan 4/10 = 40).
        [$pemainA, , $percobaanA] = $this->mulai($this->peserta($kursus), $pre);
        $this->jawab($pemainA, 4)->call('submitPreTest')->assertSet('submitted', true);
        $this->assertEquals(100.0, (float) $percobaanA->fresh()->score);
        $this->assertTrue((bool) $percobaanA->fresh()->passed);
        $this->assertEquals(100.0, (float) $pemainA->get('score'));
        $this->assertSame(4, PostTestAnswer::where('attempt_id', $percobaanA->id)->count(), 'hanya 4 soal yang dinilai');

        // 2 benar, 2 salah, poin sama = 50 (di bawah passing 60).
        [$pemainB, , $percobaanB] = $this->mulai($this->peserta($kursus), $pre);
        $this->jawab($pemainB, 2)->call('submitPreTest')->assertSet('submitted', true);
        $this->assertEquals(50.0, (float) $percobaanB->fresh()->score);
        $this->assertFalse((bool) $percobaanB->fresh()->passed);
        $this->assertSame(2, PostTestAnswer::where('attempt_id', $percobaanB->id)->where('is_correct', true)->count());
    }

    public function test_penghitung_soal_belum_dijawab_hanya_menghitung_soal_di_snapshot(): void
    {
        [$kursus, $pre] = $this->preTestDenganBank(10, ['random_questions_count' => 4]);
        [$pemain] = $this->mulai($this->peserta($kursus), $pre);

        $pemain->assertSee('0/4 soal dijawab');
        $soal = collect($pemain->get('questions'))->first();
        $pemain->call('selectOption', $soal->id, $this->correctOptionId($soal))
            ->assertSee('1/4 soal dijawab')
            ->call('submitPreTest')
            ->assertSee('Masih ada 3 soal yang belum dijawab.');
    }

    // ------------------------------------------------------------------ butir 3: kolom kosong = semua soal

    public function test_kolom_kosong_berarti_semua_soal_dan_kolom_diisi_dari_database(): void
    {
        [$kursus, $pre, $pemilik] = $this->preTestDenganBank(10, ['random_questions_count' => 4]);

        $manager = $this->manager($pemilik, $kursus)->assertSet('random_questions_count', 4); // dimuat dari database

        $this->simpanJumlah($manager, '')->assertHasNoErrors()->assertSet('random_questions_count', null);
        $this->assertNull($pre->fresh()->random_questions_count, 'string kosong disimpan sebagai null');

        [$pemain, $ids] = $this->mulai($this->peserta($kursus), $pre);
        $this->assertCount(10, $ids, 'perilaku lama: semua soal');
        $pemain->assertSee('0/10 soal dijawab');

        // Spasi saja juga dianggap kosong.
        $this->simpanJumlah($this->manager($pemilik, $kursus), 7)->assertHasNoErrors();
        $this->assertSame(7, $pre->fresh()->random_questions_count);
        $this->simpanJumlah($this->manager($pemilik, $kursus), '   ')->assertHasNoErrors();
        $this->assertNull($pre->fresh()->random_questions_count);
    }

    public function test_pre_test_lama_tanpa_nilai_tetap_menerima_semua_soal_dan_menyimpan_pengaturan_lain_tidak_mengisi_nilai(): void
    {
        [$kursus, $pre, $pemilik] = $this->preTestDenganBank(6);
        $this->assertNull($pre->random_questions_count);

        $this->manager($pemilik, $kursus)->set('title', 'Judul Diubah')->set('passing_score', 55)->call('savePreTest')->assertHasNoErrors();

        $this->assertNull($pre->fresh()->random_questions_count);
        $this->assertSame('Judul Diubah', $pre->fresh()->title);
        $this->assertCount(6, $this->mulai($this->peserta($kursus), $pre)[1]);
    }

    // ------------------------------------------------------------------ butir 4: lebih besar dari bank ditolak; sama dengan bank boleh

    public function test_nilai_lebih_besar_dari_bank_ditolak_dengan_pesan_dan_sama_dengan_bank_boleh_artinya_semua_soal(): void
    {
        [$kursus, $pre, $pemilik] = $this->preTestDenganBank(10, ['random_questions_count' => 4]);
        $manager = $this->manager($pemilik, $kursus);

        // 11 > 10: ditolak, tidak ada yang tersimpan (nilai lama 4 tetap, judul tidak ikut berubah).
        $manager->set('title', 'Tidak Boleh Tersimpan');
        $this->simpanJumlah($manager, 11)
            ->assertHasErrors(['random_questions_count'])
            ->assertSee('Tidak boleh lebih dari jumlah soal di bank (10).');
        $this->assertSame(4, $pre->fresh()->random_questions_count);
        $this->assertSame('Pre-Test', $pre->fresh()->title);

        // Dalam bentuk teks seperti yang dikirim kolom angka di browser.
        $this->simpanJumlah($manager, '12')->assertHasErrors(['random_questions_count']);
        $this->assertSame(4, $pre->fresh()->random_questions_count);

        // 10 = 10: boleh; peserta mendapat semua soal.
        $manager->set('title', 'Pre-Test');
        $this->simpanJumlah($manager, 10)->assertHasNoErrors();
        $this->assertSame(10, $pre->fresh()->random_questions_count);
        $this->assertCount(10, $this->mulai($this->peserta($kursus), $pre)[1]);

        // 9 = bank - 1: peserta mendapat 9 dari 10. (Masuk kembali sebagai pemilik: pemain peserta tadi mengganti pengguna aktif.)
        $this->actingAs($pemilik);
        $this->simpanJumlah($manager, 9)->assertHasNoErrors();
        $this->assertCount(9, $this->mulai($this->peserta($kursus), $pre)[1]);
    }

    public function test_nilai_bukan_bilangan_bulat_positif_ditolak_tanpa_menyimpan_apa_pun(): void
    {
        [$kursus, $pre, $pemilik] = $this->preTestDenganBank(10);

        foreach (['abc', '0', 0, '-3', -3, '2.5', 2.5, '4abc', '1e2', [4]] as $nilai) {
            $manager = $this->manager($pemilik, $kursus);
            $manager->set('title', 'Tidak Boleh Tersimpan');
            $this->simpanJumlah($manager, $nilai)->assertHasErrors(['random_questions_count']);

            $this->assertNull($pre->fresh()->random_questions_count, 'nilai ' . json_encode($nilai) . ' tidak boleh tersimpan');
            $this->assertSame('Pre-Test', $pre->fresh()->title, 'penolakan tidak menyimpan sebagian');
        }

        // Pesan memakai nama kolom yang dikenal admin, bukan nama properti.
        $this->simpanJumlah($this->manager($pemilik, $kursus), 'abc')->assertSee('Jumlah soal per peserta harus berupa bilangan bulat.');
        $this->simpanJumlah($this->manager($pemilik, $kursus), 0)->assertSee('Jumlah soal per peserta harus bernilai minimal 1.');
    }

    public function test_bank_kosong_menerima_nilai_tanpa_pembanding_dan_pre_test_baru_langsung_menyimpan_nilai(): void
    {
        $pemilik = $this->makeUser('instructor');
        $kursus = $this->makeCourse($pemilik);

        // Pre-Test belum ada: form tanpa status, hanya teks bantu.
        $manager = $this->manager($pemilik, $kursus)
            ->assertSee('Jumlah soal per peserta')
            ->assertSee('Kosongkan untuk menampilkan semua soal. Isi lebih kecil dari jumlah soal di bank agar tiap peserta mendapat soal acak dari bank.')
            ->assertSeeHtml('wire:model="random_questions_count"')
            ->assertDontSeeHtml('data-bank-status');

        // Pagar teknis kolom (unsigned integer, maksimum 4294967295): angka raksasa ditolak sebagai galat validasi, bukan galat
        // basis data (500). Nilai di bawah batas itu (mis. 70000) tetap boleh karena bank masih kosong dan tidak ada pembanding.
        foreach ([4294967296, '99999999999999999999'] as $raksasa) {
            $this->simpanJumlah($manager, $raksasa)->assertHasErrors(['random_questions_count']);
            $this->assertNull($kursus->preTest()->first(), 'penolakan tidak membuat Pre-Test');
        }
        $this->simpanJumlah($manager, 4294967295)->assertHasNoErrors();
        $this->assertSame(4294967295, $kursus->preTest()->first()->random_questions_count, 'batas kolom: tersimpan utuh');

        // Bank masih kosong: nilai disimpan tanpa pembandingan (Pre-Test sudah dibuat oleh penyimpanan di atas).
        $this->simpanJumlah($manager, 7)->assertHasNoErrors()->assertSet('random_questions_count', 7);
        $pre = $kursus->preTest()->first();
        $this->assertSame(7, $pre->random_questions_count);
        $manager->assertSee('Bank masih kosong. Jumlah soal per peserta berlaku setelah soal ditambahkan.')
            ->assertDontSeeHtml('data-bank-warning');

        // Soal ditambahkan sesudahnya: 7 dari 10 berlaku, tanpa peringatan.
        $this->tambahSoal($pre, 10, null, 'RAHASIA');
        $this->manager($pemilik, $kursus)
            ->assertSee('Bank Soal aktif: tiap peserta mendapat 7 dari 10 soal.')
            ->assertDontSeeHtml('data-bank-warning');
        $this->assertCount(7, $this->mulai($this->peserta($kursus), $pre)[1]);
    }

    // ------------------------------------------------------------------ butir 5: layar sebelum mulai

    public function test_layar_sebelum_mulai_menampilkan_n_bukan_bank_dan_tidak_memuat_soal_atau_opsi_mana_pun(): void
    {
        [$kursus, $pre] = $this->preTestDenganBank(10, ['random_questions_count' => 4]);
        $peserta = $this->peserta($kursus);

        $layar = $this->pemain($peserta, $pre);
        $layar->assertSee('4 Soal')
            ->assertSee('4 soal pilihan ganda')
            ->assertDontSee('10 Soal')
            ->assertDontSee('10 soal');
        // Tidak ada teks soal maupun opsi dari bank di halaman sebelum mulai (termasuk di snapshot komponen).
        $layar->assertDontSee('RAHASIA')->assertDontSee('Opsi 0')->assertDontSee('Opsi 1')->assertDontSee('Opsi 2');
        $this->assertStringNotContainsString('RAHASIA', $layar->html());
        $this->assertCount(0, $layar->get('questions'), 'bank tidak dimuat ke komponen sebelum ada percobaan');

        // Sesudah percobaan dibuat: 4 soal snapshot tampil (hanya yang diundi), penghitung memakai 4.
        $layar->call('startAttempt');
        $ids = $this->idSnapshot(PostTestAttempt::where('user_id', $peserta->id)->firstOrFail());
        $layar->assertSee('4 Soal')->assertSee('0/4 soal dijawab')->assertDontSee('10 Soal');
        // Teks soal dibungkus <p>...</p> supaya "Soal RAHASIA-1" tidak salah cocok dengan "Soal RAHASIA-10".
        foreach ($pre->questions()->get() as $soal) {
            in_array($soal->id, $ids, true)
                ? $layar->assertSeeHtml('>' . $soal->question_text . '</p>')
                : $layar->assertDontSeeHtml('>' . $soal->question_text . '</p>');
        }
    }

    public function test_layar_sebelum_mulai_tanpa_nilai_menampilkan_jumlah_bank_dan_pratinjau_bank_tidak_dimuat(): void
    {
        [$kursus, $pre] = $this->preTestDenganBank(10);

        $layar = $this->pemain($this->peserta($kursus), $pre);
        $layar->assertSee('10 Soal')->assertSee('10 soal pilihan ganda')->assertDontSee('RAHASIA');
        $this->assertCount(0, $layar->get('questions'));
    }

    public function test_halaman_kelas_dan_payload_livewire_sebelum_mulai_tidak_membawa_bank_soal(): void
    {
        [$kursus, $pre] = $this->preTestDenganBank(10, ['random_questions_count' => 4]);
        $modul = CourseModule::factory()->create(['course_id' => $kursus->id, 'order' => 1]);
        Lesson::factory()->create(['module_id' => $modul->id, 'slug' => 'm1-l1', 'type' => 'text', 'order' => 1, 'is_preview' => false]);
        $peserta = $this->peserta($kursus);

        // 1) Permintaan HTTP nyata. Livewire tidak menaruh isi model di snapshot, melainkan KELAS dan ID-nya (elcln: keys). Sebelum
        // L-11 snapshot pemain memuat id seluruh bank (keys = 10 id); kini koleksi soal kosong sampai percobaan dibuat.
        $html = $this->actingAs($peserta)
            ->get(route('classroom.show', ['course' => $kursus->slug, 'lesson' => 'pre-test']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('4 soal pilihan ganda', $html);
        $this->assertStringNotContainsString('10 soal pilihan ganda', $html);
        foreach (['RAHASIA', 'Opsi 0', 'Opsi 1', 'Opsi 2'] as $teks) {
            $this->assertStringNotContainsString($teks, $html, "halaman kelas sebelum mulai tidak memuat \"{$teks}\" dari bank");
        }
        $snapshot = $this->snapshotKomponen($html, 'classroom.pre-test-player');
        $this->assertNotNull($snapshot, 'snapshot komponen pemain ada di halaman (pemeriksaan di bawah bermakna)');
        $this->assertSame([], $snapshot['data']['questions'][1]['keys'], 'payload halaman tidak memuat id soal bank');

        // 2) Komponen pemain di tingkat Livewire, sesudah render awal dan sesudah permintaan lanjutan.
        $pemain = $this->pemain($peserta, $pre);
        $this->assertSame([], $pemain->snapshot['data']['questions'][1]['keys'], 'render awal');
        $pemain->call('refreshRemainingTime');
        $this->assertSame([], $pemain->snapshot['data']['questions'][1]['keys'], 'permintaan lanjutan');
        $this->assertStringNotContainsString('RAHASIA', json_encode($pemain->snapshot));

        // 3) Sesudah percobaan dibuat: hanya id soal yang diundi (4 dari 10) yang ada di snapshot.
        $pemain->call('startAttempt');
        $this->assertCount(4, $pemain->snapshot['data']['questions'][1]['keys']);
        $this->assertSame([], array_diff($pemain->snapshot['data']['questions'][1]['keys'], $pre->questions()->pluck('id')->all()));
    }

    /** Snapshot (diurai) milik komponen Livewire bernama $nama di dalam HTML halaman, atau null. */
    private function snapshotKomponen(string $html, string $nama): ?array
    {
        preg_match_all('/wire:snapshot="([^"]*)"/', $html, $cocok);
        foreach ($cocok[1] as $mentah) {
            $data = json_decode(html_entity_decode($mentah, ENT_QUOTES), true);
            if (($data['memo']['name'] ?? null) === $nama) {
                return $data;
            }
        }

        return null;
    }

    public function test_layar_awal_untuk_bank_kosong_dan_untuk_peserta_yang_sudah_selesai_tidak_berubah(): void
    {
        // Bank kosong: tidak ada galat, tampil "0 Soal" seperti sebelumnya.
        [$kursusKosong, $preKosong] = $this->preTestDenganBank(0);
        $this->pemain($this->peserta($kursusKosong), $preKosong)->assertOk()->assertSee('0 Soal');

        // Peserta yang sudah selesai: layar hasil memuat snapshot (4 soal), bukan bank.
        [$kursus, $pre] = $this->preTestDenganBank(10, ['random_questions_count' => 4]);
        $peserta = $this->peserta($kursus);
        [$pemain] = $this->mulai($peserta, $pre);
        $this->jawab($pemain, 3)->call('submitPreTest');

        $ulang = $this->pemain($peserta, $pre)->assertSet('submitted', true)->assertSee('Pre-Test Selesai')->assertSee('4 Soal')->assertDontSee('10 Soal');
        $this->assertCount(4, $ulang->get('questions'));
    }

    public function test_sidebar_kelas_menampilkan_jumlah_per_peserta_bukan_jumlah_bank(): void
    {
        [$kursus, $pre] = $this->preTestDenganBank(10, ['random_questions_count' => 4]);
        $modul = CourseModule::factory()->create(['course_id' => $kursus->id, 'order' => 1]);
        Lesson::factory()->create(['module_id' => $modul->id, 'slug' => 'm1-l1', 'type' => 'text', 'order' => 1, 'is_preview' => false]);
        $peserta = $this->peserta($kursus);

        Livewire::actingAs($peserta)->test(Show::class, ['course' => $kursus, 'lesson' => 'pre-test'])
            ->assertSee('4 soal • 1x percobaan')
            ->assertDontSee('10 soal • 1x percobaan')
            ->assertSee('4 Soal')
            ->assertDontSee('RAHASIA');

        // Tanpa nilai: sidebar tetap menampilkan jumlah bank (semua soal), sama seperti sebelum L-11.
        $pre->update(['random_questions_count' => null]);
        Livewire::actingAs($peserta)->test(Show::class, ['course' => $kursus->fresh(), 'lesson' => 'pre-test'])->assertSee('10 soal • 1x percobaan');
    }

    // ------------------------------------------------------------------ butir 6: nilai 8, bank dikurangi menjadi 6

    public function test_nilai_tersimpan_8_lalu_bank_dikurangi_menjadi_6_admin_diperingatkan_dan_peserta_mendapat_6_soal(): void
    {
        [$kursus, $pre, $pemilik] = $this->preTestDenganBank(10);
        $manager = $this->manager($pemilik, $kursus);

        $this->simpanJumlah($manager, 8)->assertHasNoErrors()
            ->assertSee('Bank Soal aktif: tiap peserta mendapat 8 dari 10 soal.')
            ->assertDontSeeHtml('data-bank-warning');

        // Empat soal dihapus (belum pernah dikerjakan): bank 10 -> 6, nilai tersimpan 8 tidak lebih kecil dari bank.
        foreach ($pre->questions()->limit(4)->pluck('id') as $id) {
            $manager->call('deleteQuestion', $id);
        }
        $this->assertSame(6, $pre->questions()->count());
        $this->assertSame(8, $pre->fresh()->random_questions_count);

        $manager->assertSeeHtml('data-bank-warning')
            ->assertSee('Jumlah soal per peserta (8) tidak lebih kecil dari jumlah soal di bank (6); semua soal akan ditampilkan.')
            ->assertSee('Semua 6 soal ditampilkan.')
            ->assertDontSee('Bank Soal aktif:');
        // Halaman yang dimuat ulang menampilkan peringatan yang sama.
        $this->manager($pemilik, $kursus)->assertSeeHtml('data-bank-warning');

        // Peserta mendapat 6 soal (semua yang ada), layar awalnya "6 Soal".
        $peserta = $this->peserta($kursus);
        $this->pemain($peserta, $pre)->assertSee('6 Soal')->assertDontSee('8 Soal');
        $this->assertCount(6, $this->mulai($peserta, $pre)[1]);

        // Menyimpan pengaturan lain dengan kolom yang masih 8 ditolak sampai admin memperbaikinya (usulan L11-U8c).
        $this->actingAs($pemilik);
        $this->simpanJumlah($manager, 8)->assertHasErrors(['random_questions_count'])->assertSee('Tidak boleh lebih dari jumlah soal di bank (6).');
        $this->simpanJumlah($manager, '')->assertHasNoErrors()->assertDontSeeHtml('data-bank-warning');
        $this->assertNull($pre->fresh()->random_questions_count);
    }

    public function test_status_di_form_admin_mengikuti_pengundian(): void
    {
        [$kursus, $pre, $pemilik] = $this->preTestDenganBank(10);
        $manager = $this->manager($pemilik, $kursus);

        // Kosong: semua soal.
        $manager->assertSee('Semua 10 soal ditampilkan.')->assertDontSee('Bank Soal aktif:')->assertDontSeeHtml('data-bank-warning');

        // 4 dari 10.
        $this->simpanJumlah($manager, 4)->assertSee('Bank Soal aktif: tiap peserta mendapat 4 dari 10 soal.')
            ->assertDontSee('Semua 10 soal ditampilkan.')->assertDontSeeHtml('data-bank-warning');
        $this->assertSame(4, $pre->fresh()->effectiveBankCount());

        // Sama dengan bank: artinya semua soal, dan peringatan "tidak lebih kecil" ikut tampil (>= bank, sesuai instruksi).
        $this->simpanJumlah($manager, 10)->assertHasNoErrors()
            ->assertSee('Semua 10 soal ditampilkan.')
            ->assertSee('Jumlah soal per peserta (10) tidak lebih kecil dari jumlah soal di bank (10); semua soal akan ditampilkan.');
        $this->assertNull($pre->fresh()->effectiveBankCount());
    }

    // ------------------------------------------------------------------ tambahan: percobaan berjalan, arsip L-10, Post-Test

    public function test_percobaan_yang_sedang_berjalan_tidak_berubah_saat_admin_mengubah_n(): void
    {
        [$kursus, $pre, $pemilik] = $this->preTestDenganBank(10);
        $berjalan = $this->peserta($kursus);
        [, $idsLama, $percobaan] = $this->mulai($berjalan, $pre);
        $this->assertCount(10, $idsLama);

        // Admin menetapkan 4 sesudah peserta mulai.
        $this->simpanJumlah($this->manager($pemilik, $kursus), 4)->assertHasNoErrors();

        // Peserta yang sama memuat ulang halaman: tetap 10 soal dari snapshot lamanya, dan dinilai dari 10 soal itu.
        $ulang = $this->pemain($berjalan, $pre)->assertSee('10 Soal')->assertSee('0/10 soal dijawab');
        $this->assertCount(10, $ulang->get('questions'));
        $this->assertSame($idsLama, $this->idSnapshot($percobaan));
        $this->jawab($ulang, 10)->call('submitPreTest')->assertSet('submitted', true);
        $this->assertEquals(100.0, (float) $percobaan->fresh()->score);
        $this->assertSame(10, PostTestAnswer::where('attempt_id', $percobaan->id)->count());

        // Peserta yang mulai SESUDAH disimpan memakai pengaturan baru.
        $this->assertCount(4, $this->mulai($this->peserta($kursus), $pre)[1]);
    }

    public function test_soal_arsip_tidak_dihitung_sebagai_bank_dan_tidak_diundi_di_pre_test(): void
    {
        [$kursus, $pre, $pemilik] = $this->preTestDenganBank(10);
        $arsip = $pre->allQuestions()->limit(3)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->arsipkanLangsung($arsip);
        $manager = $this->manager($pemilik, $kursus);

        // Bank = 7 soal aktif: 8 ditolak dengan jumlah aktif, 7 boleh.
        $manager->assertSeeHtml('<strong>7</strong>');
        $this->simpanJumlah($manager, 8)->assertHasErrors(['random_questions_count'])->assertSee('Tidak boleh lebih dari jumlah soal di bank (7).');
        $this->simpanJumlah($manager, 7)->assertHasNoErrors();

        // Tanpa nilai: layar awal dan snapshot memakai 7 soal aktif.
        $this->simpanJumlah($manager, '')->assertHasNoErrors();
        $peserta = $this->peserta($kursus);
        $this->pemain($peserta, $pre)->assertSee('7 Soal')->assertDontSee('10 Soal');
        $ids = $this->mulai($peserta, $pre)[1];
        $this->assertCount(7, $ids);
        $this->assertSame([], array_intersect($ids, $arsip), 'soal arsip tidak diundi');

        // N = 4: diundi dari 7 soal aktif saja, berulang.
        $this->actingAs($pemilik);
        $this->simpanJumlah($manager, 4)->assertHasNoErrors();
        foreach (range(1, 6) as $ke) {
            $diundi = $this->mulai($this->peserta($kursus), $pre)[1];
            $this->assertCount(4, $diundi);
            $this->assertSame([], array_intersect($diundi, $arsip), "undian ke-{$ke}: soal arsip tidak ikut");
        }
    }

    public function test_pre_test_tanpa_jumlah_otomatis_70_persen_sedangkan_post_test_yang_boleh_diulang_tetap_otomatis(): void
    {
        [$kursus, $pre] = $this->preTestDenganBank(10, ['allow_retry' => true]);
        $post = $this->makeTest($kursus, 'post_test', 0, ['allow_retry' => true]);
        $this->tambahSoal($post, 10, null, 'POST');

        // L11-U1 (disetujui pemilik): Pre-Test hanya satu percobaan, jadi hanya angka yang diisi admin yang berlaku.
        $this->assertNull($pre->effectiveBankCount());
        $this->assertSame(10, $pre->questionsPerAttempt());
        $this->assertCount(10, $this->mulai($this->peserta($kursus), $pre)[1]);

        // Regresi: perilaku Post-Test tidak berubah (otomatis ±70% saat boleh diulang).
        $this->assertSame(7, $post->effectiveBankCount());
        $this->assertCount(7, $this->undiId($post, $this->peserta($kursus)));
    }

    public function test_bank_pre_test_dan_post_test_terpisah_dan_pengaturan_pre_test_tidak_menyentuh_post_test(): void
    {
        [$kursus, $pre, $pemilik] = $this->preTestDenganBank(10);
        $post = $this->makeTest($kursus, 'post_test', 0, ['allow_retry' => false, 'random_questions_count' => 3]);
        $this->tambahSoal($post, 9, null, 'POST');
        $idPost = $post->questions()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $idPre = $pre->questions()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $kolomPostSebelum = PostTest::whereKey($post->id)->first()->only(['title', 'random_questions_count', 'allow_retry', 'max_attempts', 'passing_score', 'is_active']);

        $this->simpanJumlah($this->manager($pemilik, $kursus), 4)->assertHasNoErrors();

        // Post-Test tidak tersentuh sama sekali.
        $this->assertEquals($kolomPostSebelum, PostTest::whereKey($post->id)->first()->only(['title', 'random_questions_count', 'allow_retry', 'max_attempts', 'passing_score', 'is_active']));
        $this->assertSame(3, $post->fresh()->random_questions_count);

        // Masing-masing hanya mengundi dari bank sendiri.
        $dariPre = $this->mulai($this->peserta($kursus), $pre)[1];
        $dariPost = $this->undiId($post->fresh(), $this->peserta($kursus));
        $this->assertCount(4, $dariPre);
        $this->assertSame([], array_diff($dariPre, $idPre));
        $this->assertCount(3, $dariPost);
        $this->assertSame([], array_diff($dariPost, $idPost));
    }
}
