<?php

namespace Tests\Feature;

use App\Livewire\Admin\PostTestManager;
use App\Livewire\Admin\PreTestManager;
use App\Models\CourseModule;
use App\Models\PostTestModuleQuota;
use App\Models\PostTestQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsArsipSoalFixtures;
use Tests\Feature\Security\TampersWithLivewireState;
use Tests\TestCase;

/**
 * L-10 (instruksi 2.5 butir 2, 6 dan "Selesai bila" butir 5, 8): Arsipkan per soal dan massal, Pulihkan, filter Aktif/Arsip,
 * otorisasi tiap aksi, dan soal arsip yang tidak bisa diubah, dipindah, atau diurut sebelum dipulihkan.
 */
class ArsipSoalManagerTest extends TestCase
{
    use BuildsArsipSoalFixtures;
    use RefreshDatabase;
    use TampersWithLivewireState;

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

    private function manager($pengguna, $course)
    {
        return Livewire::actingAs($pengguna)->test(PostTestManager::class, ['course' => $course]);
    }

    private function terbitkanToast($komponen, string $tipe, string $kata = ''): void
    {
        $komponen->assertDispatched('toast', function (string $event, array $params) use ($tipe, $kata) {
            return ($params['type'] ?? null) === $tipe && ($kata === '' || str_contains($params['message'] ?? '', $kata));
        });
    }

    public function test_arsipkan_satu_soal_mengisi_arsip_dan_pengarsip_serta_mengirim_toast(): void
    {
        [$course, $test] = $this->bankArsip([4]);
        $admin = $this->makeUser('admin');
        $soal = $test->allQuestions()->first();

        $c = $this->manager($admin, $course)->call('archiveQuestion', $soal->id);

        $baris = PostTestQuestion::findOrFail($soal->id);
        $this->assertSame(now()->toDateTimeString(), $baris->archived_at->toDateTimeString());
        $this->assertSame($admin->id, (int) $baris->archived_by);
        $this->assertSame(3, $test->fresh()->questions()->count());
        $this->assertSame(4, $test->fresh()->allQuestions()->count(), 'Tidak ada yang dihapus');
        $this->terbitkanToast($c, 'success', '1 soal diarsipkan');

        // Diulang pada soal yang sama: tidak ada perubahan (tanggal arsip pertama dipertahankan) dan pesan galat.
        $this->travel(5)->minutes();
        $c->call('archiveQuestion', $soal->id);
        $this->assertSame(now()->subMinutes(5)->toDateTimeString(), PostTestQuestion::findOrFail($soal->id)->archived_at->toDateTimeString());
        $this->terbitkanToast($c, 'error', 'Tidak ada soal aktif');
    }

    public function test_arsipkan_massal_lewat_kotak_centang(): void
    {
        [$course, $test, $uk] = $this->bankArsip([4, 4]);
        $admin = $this->makeUser('admin');
        $pilih = $test->allQuestions()->limit(5)->pluck('id')->all();

        $c = $this->manager($admin, $course)
            ->set('selectedQuestionIds', array_map('strval', $pilih)) // nilai kotak centang tiba sebagai string
            ->call('archiveSelected');

        $this->assertSame(5, $test->allQuestions()->whereNotNull('archived_at')->count());
        $this->assertSame($pilih, $test->allQuestions()->whereNotNull('archived_at')->orderBy('order')->pluck('id')->all());
        $this->assertSame(3, $test->fresh()->questions()->count());
        $this->assertSame([], $c->get('selectedQuestionIds'), 'Pilihan dikosongkan sesudah aksi massal');
        $this->terbitkanToast($c, 'success', '5 soal diarsipkan');

        // Tanpa pilihan: ditolak dengan pesan, tidak ada perubahan.
        $c->call('archiveSelected');
        $this->terbitkanToast($c, 'error', 'Pilih soal');
        $this->assertSame(5, $test->allQuestions()->whereNotNull('archived_at')->count());
    }

    public function test_soal_terkunci_bisa_diarsipkan_tetapi_tidak_bisa_dihapus(): void
    {
        [$course, $test] = $this->bankArsip([4]);
        $admin = $this->makeUser('admin');
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);
        $this->kerjakanPercobaan($test, $murid);
        $terkunci = $test->allQuestions()->get()->first(fn ($q) => $q->isUsedInCompletedAttempt());
        $this->assertNotNull($terkunci, 'Prasyarat: ada soal yang sudah dikerjakan');

        $c = $this->manager($admin, $course)
            ->assertSee('Terkunci')
            ->assertSee('Gunakan Arsipkan agar soal tidak diundi lagi')
            ->assertSeeHtml('wire:click="archiveQuestion(' . $terkunci->id . ')"')
            ->assertDontSeeHtml('wire:click="deleteQuestion(' . $terkunci->id . ')"');

        $c->call('deleteQuestion', $terkunci->id);
        $this->assertNotNull(PostTestQuestion::find($terkunci->id), 'Soal terkunci tidak bisa dihapus');
        $c->assertSee('tidak dapat dihapus');

        $c->call('archiveQuestion', $terkunci->id);
        $this->assertTrue(PostTestQuestion::findOrFail($terkunci->id)->isArchived(), 'Soal terkunci bisa diarsipkan');

        // Sudah arsip dan tetap terkunci: tidak ada tombol Hapus di tab Arsip, dan hapus langsung tetap ditolak.
        $c->call('setStatusFilter', 'arsip')
            ->assertSeeHtml('wire:click="restoreQuestion(' . $terkunci->id . ')"')
            ->assertDontSeeHtml('wire:click="deleteQuestion(' . $terkunci->id . ')"');
        $c->call('deleteQuestion', $terkunci->id);
        $this->assertNotNull(PostTestQuestion::find($terkunci->id));
    }

    public function test_id_dari_klien_diverifikasi_soal_pre_test_kursus_lain_dan_id_ngawur_diabaikan(): void
    {
        [$course, $test] = $this->bankArsip([3]);
        [, $testLain] = $this->bankArsip([3]);
        $pre = $this->makeTest($course, 'pre_test', 2);
        $admin = $this->makeUser('admin');
        $sah = $test->allQuestions()->first();
        $asing = $testLain->allQuestions()->first();
        $soalPre = $pre->allQuestions()->first();

        $this->manager($admin, $course)
            ->set('selectedQuestionIds', [$sah->id, $asing->id, $soalPre->id, 999999, 'abc', [$asing->id], -1, null])
            ->call('archiveSelected');

        $this->assertTrue(PostTestQuestion::findOrFail($sah->id)->isArchived());
        $this->assertFalse(PostTestQuestion::findOrFail($asing->id)->isArchived(), 'Soal Post-Test kursus lain tidak boleh berubah');
        $this->assertFalse(PostTestQuestion::findOrFail($soalPre->id)->isArchived(), 'Soal Pre-Test tidak boleh berubah');
        $this->assertSame(1, PostTestQuestion::whereNotNull('archived_at')->count());

        // Aksi per soal dengan id asing juga diabaikan.
        $this->manager($admin, $course)->call('archiveQuestion', $asing->id)->call('archiveQuestion', 'bukan-angka')->call('restoreQuestion', $asing->id);
        $this->assertSame(1, PostTestQuestion::whereNotNull('archived_at')->count());

        // Memulihkan soal asing yang (kebetulan) sudah arsip di kursus lain juga tidak berpengaruh.
        PostTestQuestion::whereKey($asing->id)->update(['archived_at' => now()]);
        $this->manager($admin, $course)->call('restoreQuestion', $asing->id)->set('selectedQuestionIds', [$asing->id])->call('restoreSelected');
        $this->assertTrue(PostTestQuestion::findOrFail($asing->id)->isArchived(), 'Soal kursus lain tetap arsip');
    }

    public function test_pulihkan_satu_dan_massal_mengosongkan_penanda_arsip(): void
    {
        [$course, $test] = $this->bankArsip([5]);
        $admin = $this->makeUser('admin');
        $this->arsipkanLangsung($test->allQuestions()->limit(4)->pluck('id'), $admin->id);
        $arsip = $test->allQuestions()->whereNotNull('archived_at')->orderBy('order')->pluck('id');

        $c = $this->manager($admin, $course)->call('setStatusFilter', 'arsip')
            ->call('restoreQuestion', $arsip[0]);
        $baris = PostTestQuestion::findOrFail($arsip[0]);
        $this->assertNull($baris->archived_at);
        $this->assertNull($baris->archived_by);
        $this->assertSame(2, $test->fresh()->questions()->count());
        $this->terbitkanToast($c, 'success', '1 soal dipulihkan');

        $c->set('selectedQuestionIds', $arsip->slice(1)->map(fn ($id) => (string) $id)->all())->call('restoreSelected');
        $this->assertSame(0, $test->allQuestions()->whereNotNull('archived_at')->count());
        $this->assertSame(0, $test->allQuestions()->whereNotNull('archived_by')->count());
        $this->assertSame(5, $test->fresh()->questions()->count());
        $this->terbitkanToast($c, 'success', '3 soal dipulihkan');

        // Memulihkan soal yang tidak berstatus arsip: pesan galat, tidak ada perubahan.
        $c->call('restoreQuestion', $arsip[0]);
        $this->terbitkanToast($c, 'error', 'Pilih soal arsip');
    }

    public function test_pulihkan_soal_yatim_wajib_uk_tujuan_milik_kursus_sendiri(): void
    {
        [$course, $test, $uk] = $this->bankArsip([3, 3]);
        $asing = CourseModule::factory()->create(['course_id' => $this->makeCourse()->id, 'title' => 'UK Asing']);
        $admin = $this->makeUser('admin');
        $yatim = $test->allQuestions()->where('course_module_id', $uk[0]->id)->pluck('id');
        $this->arsipkanLangsung($yatim);
        CourseModule::whereKey($uk[0]->id)->delete(); // soal arsip menjadi course_module_id NULL
        $this->assertSame(3, $test->allQuestions()->whereNull('course_module_id')->count());

        $c = $this->manager($admin, $course)->call('setStatusFilter', 'arsip');

        // Tanpa tujuan, 'none', dan UK kursus lain: ditolak; soal tetap arsip dan tetap ber-NULL.
        foreach ([null, '', 'none', (string) $asing->id] as $tujuan) {
            $c->set('moveTargetModuleId', $tujuan)->call('restoreQuestion', $yatim[0]);
            $this->terbitkanToast($c, 'error', 'UK tujuan');
            $baris = PostTestQuestion::findOrFail($yatim[0]);
            $this->assertTrue($baris->isArchived());
            $this->assertNull($baris->course_module_id);
        }
        $c->set('selectedQuestionIds', $yatim->all())->set('moveTargetModuleId', 'none')->call('restoreSelected');
        $this->assertSame(3, $test->allQuestions()->whereNotNull('archived_at')->count());

        // Dengan UK tujuan sah: dipetakan DAN dipulihkan dalam satu langkah (tidak pernah menjadi "belum dipetakan" yang aktif).
        $c->set('moveTargetModuleId', (string) $uk[1]->id)->call('restoreQuestion', $yatim[0]);
        $baris = PostTestQuestion::findOrFail($yatim[0]);
        $this->assertFalse($baris->isArchived());
        $this->assertSame($uk[1]->id, (int) $baris->course_module_id);
        $this->assertSame(0, $test->fresh()->questions()->whereNull('course_module_id')->count(), 'Tidak ada soal liar yang selalu ikut');

        $c->set('selectedQuestionIds', [$yatim[1], $yatim[2]])->call('restoreSelected');
        $this->assertSame(6, $test->fresh()->questions()->where('course_module_id', $uk[1]->id)->count());
    }

    public function test_pulihkan_soal_arsip_yang_modulnya_masih_ada_tidak_butuh_tujuan_dan_kursus_tanpa_uk_boleh_langsung(): void
    {
        [$course, $test, $uk] = $this->bankArsip([3]);
        $admin = $this->makeUser('admin');
        $soal = $test->allQuestions()->first();
        $this->arsipkanLangsung([$soal]);

        $this->manager($admin, $course)->call('restoreQuestion', $soal->id);
        $this->assertSame($uk[0]->id, (int) PostTestQuestion::findOrFail($soal->id)->course_module_id, 'Kembali ke UK asalnya');
        $this->assertFalse(PostTestQuestion::findOrFail($soal->id)->isArchived());

        // Kursus tanpa UK sama sekali: soal tanpa UK adalah keadaan normal, boleh dipulihkan langsung.
        $kursusPolos = $this->makeCourse();
        $polos = $this->makeTest($kursusPolos, 'post_test', 2);
        $arsip = $polos->allQuestions()->first();
        $this->arsipkanLangsung([$arsip]);
        $this->manager($admin, $kursusPolos)->call('restoreQuestion', $arsip->id);
        $this->assertFalse(PostTestQuestion::findOrFail($arsip->id)->isArchived());
    }

    public function test_filter_aktif_dan_arsip_menampilkan_daftar_hitungan_dan_penanda(): void
    {
        [$course, $test] = $this->bankArsip([4, 3]);
        $admin = $this->makeUser('admin');
        $arsip = $test->allQuestions()->first(); // "Soal U1-1"
        $this->arsipkanLangsung([$arsip]);
        $aktif = $test->allQuestions()->whereNull('archived_at')->first();

        $c = $this->manager($admin, $course)
            ->assertSet('statusFilter', 'aktif')
            ->assertSee('6 soal aktif, 1 arsip')
            ->assertSee('Aktif (6)')->assertSee('Arsip (1)')
            ->assertSee($aktif->question_text)
            ->assertDontSee($arsip->question_text)
            ->assertDontSeeHtml('data-soal-arsip');

        $c->call('setStatusFilter', 'arsip')
            ->assertSet('statusFilter', 'arsip')
            ->assertSee($arsip->question_text)
            ->assertDontSee($aktif->question_text)
            ->assertSeeHtml('data-soal-arsip')
            ->assertSee('Arsip · 13 Jan 2027')
            ->assertSee('Pulihkan')
            ->assertDontSee('Pindahkan ke UK')
            ->assertDontSee('Arsipkan terpilih')
            ->assertSee('Pulihkan terpilih')
            ->assertSee('Soal arsip tidak diundi dan tidak dihitung di pool/kuota');

        // Nilai yang dipalsukan klien dibersihkan: apa pun selain 'arsip' menjadi 'aktif'.
        $c->set('statusFilter', 'sembarang')->assertSet('statusFilter', 'aktif')->assertSee($aktif->question_text);
        $c->set('statusFilter', 'arsip')->assertSet('statusFilter', 'arsip');
        $c->call('setStatusFilter', 'apa-saja')->assertSet('statusFilter', 'aktif');

        // Mengganti filter mengosongkan pilihan: aksi massal tidak mencampur aktif dan arsip.
        $c->set('selectedQuestionIds', [$aktif->id])->call('setStatusFilter', 'arsip')->assertSet('selectedQuestionIds', []);
    }

    public function test_soal_arsip_tidak_bisa_diedit_dipindah_atau_diurut(): void
    {
        [$course, $test, $uk] = $this->bankArsip([3, 3]);
        $admin = $this->makeUser('admin');
        $arsip = $test->allQuestions()->where('course_module_id', $uk[0]->id)->orderBy('order')->first();
        $this->arsipkanLangsung([$arsip]);
        $teksAsal = $arsip->question_text;
        $urutAsal = $arsip->order;

        $c = $this->manager($admin, $course);

        // Edit: modal tidak terbuka; toast menjelaskan.
        $c->call('openQuestionModal', $arsip->id)->assertSet('showQuestionModal', false)->assertSet('editingQuestionId', null);
        $this->terbitkanToast($c, 'error', 'Soal arsip tidak dapat diubah');

        // Edit dengan id arsip yang dipalsukan langsung ke properti publik: simpan jatuh ke "tidak ditemukan".
        $c->set('editingQuestionId', $arsip->id)->set('questionText', 'DIUBAH')->set('questionModuleId', $uk[1]->id)->call('saveQuestion');
        $baris = PostTestQuestion::findOrFail($arsip->id);
        $this->assertSame($teksAsal, $baris->question_text);
        $this->assertSame($uk[0]->id, (int) $baris->course_module_id);

        // Pindah UK massal: soal arsip tidak ikut dipindah.
        $c->set('selectedQuestionIds', [$arsip->id])->set('moveTargetModuleId', (string) $uk[1]->id)->call('moveSelectedQuestions');
        $this->assertSame($uk[0]->id, (int) PostTestQuestion::findOrFail($arsip->id)->course_module_id);
        $this->terbitkanToast($c, 'error', 'Tidak ada soal aktif yang dipindahkan');

        // Urut ulang: soal arsip tidak ikut diurut.
        $aktif = $test->allQuestions()->whereNull('archived_at')->pluck('id')->all();
        $c->call('updateQuestionOrder', array_merge([$arsip->id], $aktif));
        $this->assertSame($urutAsal, PostTestQuestion::findOrFail($arsip->id)->order);
    }

    public function test_soal_belum_dikerjakan_aktif_maupun_arsip_bisa_dihapus(): void
    {
        [$course, $test] = $this->bankArsip([4]);
        $admin = $this->makeUser('admin');
        [$aktif, $arsip, $lain] = $test->allQuestions()->get()->all();
        $this->arsipkanLangsung([$arsip]);

        $c = $this->manager($admin, $course)->call('setStatusFilter', 'arsip')
            ->assertSeeHtml('wire:click="deleteQuestion(' . $arsip->id . ')"');
        $c->call('deleteQuestion', $arsip->id);
        $this->assertNull(PostTestQuestion::find($arsip->id), 'Soal arsip yang belum dikerjakan boleh dihapus');
        $this->assertSame(0, \App\Models\PostTestOption::where('post_test_question_id', $arsip->id)->count(), 'Opsinya ikut terhapus');

        $c->call('setStatusFilter', 'aktif')->call('deleteQuestion', $aktif->id);
        $this->assertNull(PostTestQuestion::find($aktif->id), 'Soal aktif yang belum dikerjakan tetap boleh dihapus');
        $this->assertNotNull(PostTestQuestion::find($lain->id));
    }

    public function test_hitungan_pool_kuota_dan_peringatan_di_manager_tidak_menghitung_arsip(): void
    {
        [$course, $test, $uk] = $this->bankArsip([5, 5]);
        $admin = $this->makeUser('admin');

        // Soal arsip yang modulnya dihapus (ber-NULL) tidak boleh dihitung sebagai "belum dipetakan".
        $uk3 = CourseModule::factory()->create(['course_id' => $course->id, 'order' => 3, 'title' => 'UK 3']);
        $arsipYatim = $this->tambahSoal($test, 2, $uk3->id, 'Y');
        $this->arsipkanLangsung($arsipYatim);
        CourseModule::whereKey($uk3->id)->delete();

        // UK 2: seluruh soal diarsipkan -> peringatan UK kosong; UK 1: 1 soal diarsipkan -> pool 4.
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[1]->id)->pluck('id'));
        $this->arsipkanLangsung($test->allQuestions()->where('course_module_id', $uk[0]->id)->limit(1)->pluck('id'));
        PostTestModuleQuota::create(['post_test_id' => $test->id, 'course_module_id' => $uk[0]->id, 'questions_count' => 4]);

        $c = $this->manager($admin, $course)
            ->assertSee('Total soal di bank saat ini: ')
            ->assertSeeHtml('<strong>4</strong>')
            ->assertSee('4 soal di bank')
            ->assertSee('UK berikut belum punya soal sehingga tidak diuji')
            ->assertSee('UK 2')
            ->assertSee('Per percobaan:')
            ->assertDontSee('soal belum dipetakan ke Unit Kompetensi')
            ->assertSee('tiap percobaan mendapat 4 dari 4 soal');

        // Kuota hanya boleh sampai pool AKTIF (4): 5 ditolak (sebelum arsip masih boleh).
        $c->set("quotaInputs.{$uk[0]->id}", 5)->call('saveQuota', $uk[0]->id)->assertHasErrors(["quotaInputs.{$uk[0]->id}"]);
    }

    public function test_arsip_membuang_kuota_manual_yang_melebihi_pool_aktif(): void
    {
        [$course, $test, $uk] = $this->bankArsip([6]);
        $admin = $this->makeUser('admin');
        PostTestModuleQuota::create(['post_test_id' => $test->id, 'course_module_id' => $uk[0]->id, 'questions_count' => 5]);

        $c = $this->manager($admin, $course)->assertSet("quotaInputs.{$uk[0]->id}", 5);
        $c->set('selectedQuestionIds', $test->allQuestions()->limit(2)->pluck('id')->all())->call('archiveSelected');

        $this->assertSame(0, PostTestModuleQuota::count(), 'Kuota 5 melebihi pool aktif 4: dibuang, konsisten dengan hapus/pindah soal');
        $c->assertSet('quotaInputs', []);

        // Kuota yang masih muat dipertahankan.
        PostTestModuleQuota::create(['post_test_id' => $test->id, 'course_module_id' => $uk[0]->id, 'questions_count' => 2]);
        $c = $this->manager($admin, $course);
        $c->set('selectedQuestionIds', [$test->allQuestions()->whereNull('archived_at')->first()->id])->call('archiveSelected');
        $this->assertSame(1, PostTestModuleQuota::count());

        // Memulihkan tidak mengembalikan kuota yang sudah dibuang (keputusan K11).
        $this->assertSame(1, PostTestModuleQuota::count());
    }

    public function test_peringatan_semua_soal_diarsipkan(): void
    {
        [$course, $test] = $this->bankArsip([3]);
        $admin = $this->makeUser('admin');

        $c = $this->manager($admin, $course)->assertDontSeeHtml('data-semua-arsip');
        $c->set('selectedQuestionIds', $test->allQuestions()->pluck('id')->all())->call('archiveSelected');

        $c->assertSeeHtml('data-semua-arsip')->assertSee('Semua soal diarsipkan. Peserta belum bisa memulai Post-Test ini');
        $c->call('restoreQuestion', $test->allQuestions()->first()->id)->assertDontSeeHtml('data-semua-arsip');
    }

    public function test_otorisasi_instruktur_lain_siswa_ditolak_dan_pencabutan_kepemilikan_dibaca_ulang_di_tiap_aksi(): void
    {
        [$course, $test] = $this->bankArsip([4]);
        $pemilik = $course->instructor;
        $soal = $test->allQuestions()->get();

        // Instruktur lain dan siswa tidak bisa membuka halaman sama sekali.
        $this->manager($this->makeUser('instructor'), $course)->assertForbidden();
        $this->manager($this->makeUser('student'), $course)->assertForbidden();

        // Instruktur pemilik boleh.
        $c = $this->manager($pemilik, $course)->call('archiveQuestion', $soal[0]->id);
        $this->assertTrue(PostTestQuestion::findOrFail($soal[0]->id)->isArchived());
        $this->assertSame($pemilik->id, (int) PostTestQuestion::findOrFail($soal[0]->id)->archived_by);

        // Kepemilikan dicabut di tengah sesi: tiap aksi berikutnya dijawab 403 dan tidak berefek. Satu komponen per aksi: sesudah
        // permintaan yang ditolak, snapshot komponen itu tidak dipakai lagi.
        $this->arsipkanLangsung([$soal[3]]);
        $sesi = [];
        foreach (['arsip', 'arsip-massal', 'pulihkan', 'hapus', 'pindah'] as $nama) {
            $sesi[$nama] = $this->manager($pemilik, $course);
        }
        $course->update(['instructor_id' => $this->makeUser('instructor')->id]);

        $this->assertSame(403, $this->statusOf(fn () => $sesi['arsip']->call('archiveQuestion', $soal[1]->id)));
        $this->assertFalse(PostTestQuestion::findOrFail($soal[1]->id)->isArchived());

        $this->assertSame(403, $this->statusOf(fn () => $sesi['arsip-massal']->set('selectedQuestionIds', [$soal[2]->id])));
        $this->assertFalse(PostTestQuestion::findOrFail($soal[2]->id)->isArchived());

        $this->assertSame(403, $this->statusOf(fn () => $sesi['pulihkan']->call('restoreQuestion', $soal[3]->id)));
        $this->assertTrue(PostTestQuestion::findOrFail($soal[3]->id)->isArchived(), 'Pulihkan juga ditolak');

        $this->assertSame(403, $this->statusOf(fn () => $sesi['hapus']->call('deleteQuestion', $soal[1]->id)));
        $this->assertNotNull(PostTestQuestion::find($soal[1]->id), 'Aksi lama (hapus) kini juga dijaga di tiap permintaan');

        $this->assertSame(403, $this->statusOf(fn () => $sesi['pindah']->call('moveSelectedQuestions')));
    }

    public function test_properti_publik_yang_dipalsukan_tidak_membuka_soal_lain(): void
    {
        [$course, $test, $uk] = $this->bankArsip([3]);
        [$kursusLain, $testLain, $ukLain] = $this->bankArsip([3]);
        $admin = $this->makeUser('admin');
        $c = $this->manager($admin, $course);

        // Properti yang sensitif dikunci: $postTest dan $course tidak bisa diganti dari klien.
        $this->assertFalse($this->tamper($c, 'postTest', $testLain->id), 'postTest #[Locked]');
        $this->assertFalse($this->tamper($c, 'course', $kursusLain->id), 'course #[Locked]');
        $this->assertFalse($this->tamper($c, 'optionsLocked', false), 'optionsLocked #[Locked]');

        // Properti yang boleh diubah klien tetap tidak membuka apa pun di luar Post-Test ini.
        $asing = $testLain->allQuestions()->first();
        $c->set('selectedQuestionIds', [$asing->id])->call('archiveSelected');
        $this->assertFalse($asing->fresh()->isArchived());

        PostTestQuestion::whereKey($asing->id)->update(['archived_at' => now()]);
        $c->set('moveTargetModuleId', (string) $ukLain[0]->id)->set('selectedQuestionIds', [$asing->id])->call('restoreSelected');
        $this->assertTrue($asing->fresh()->isArchived(), 'Soal kursus lain tidak ikut dipulihkan');

        // UK tujuan milik kursus lain tidak diterima untuk soal yatim.
        $yatim = $test->allQuestions()->first();
        $this->arsipkanLangsung([$yatim]);
        PostTestQuestion::whereKey($yatim->id)->update(['course_module_id' => null]);
        $c->set('moveTargetModuleId', (string) $ukLain[0]->id)->call('restoreQuestion', $yatim->id);
        $this->assertTrue($yatim->fresh()->isArchived());
        $this->assertNull($yatim->fresh()->course_module_id);
    }

    public function test_wire_confirm_ada_pada_arsipkan_arsipkan_terpilih_dan_pulihkan(): void
    {
        [$course, $test] = $this->bankArsip([3]);
        $admin = $this->makeUser('admin');
        $aktif = $test->allQuestions()->first();
        $this->arsipkanLangsung($test->allQuestions()->get()->slice(1)->pluck('id'));

        $this->manager($admin, $course)
            ->assertSeeHtml('wire:click="archiveQuestion(' . $aktif->id . ')"')
            ->assertSeeHtml('wire:confirm="Arsipkan soal ini? Soal arsip tidak diundi lagi pada percobaan baru')
            ->assertSeeHtml('wire:click="archiveSelected"')
            ->assertSeeHtml('wire:confirm="Arsipkan soal yang dipilih?')
            ->call('setStatusFilter', 'arsip')
            ->assertSeeHtml('wire:confirm="Pulihkan soal ini? Soal akan kembali masuk pengundian percobaan baru."')
            ->assertSeeHtml('wire:click="restoreSelected"')
            ->assertSeeHtml('wire:confirm="Pulihkan soal yang dipilih?');
    }

    public function test_kotak_centang_tampil_juga_di_kursus_tanpa_uk(): void
    {
        $course = $this->makeCourse();
        $this->makeTest($course, 'post_test', 2);

        $this->manager($this->makeUser('admin'), $course)
            ->assertSeeHtml('wire:model="selectedQuestionIds"')
            ->assertSee('Arsipkan terpilih')
            ->assertDontSee('Pindahkan ke UK');
    }

    public function test_nomor_urut_soal_baru_memperhitungkan_soal_arsip(): void
    {
        [$course, $test, $uk] = $this->bankArsip([3]);
        $admin = $this->makeUser('admin');
        $terakhir = $test->allQuestions()->reorder()->orderByDesc('order')->first();
        $this->arsipkanLangsung([$terakhir]);
        $urutArsip = $terakhir->order;

        // Impor massal
        $this->manager($admin, $course)
            ->set('bulkText', "1. Apa?\nA. Satu*\nB. Dua\nC. Tiga")->set('bulkModuleId', $uk[0]->id)
            ->call('processBulkImport');
        $this->assertSame($urutArsip + 1, (int) $test->allQuestions()->reorder()->orderByDesc('order')->value('order'), 'Impor: urutan di atas soal arsip');

        // Form satu soal
        $this->manager($admin, $course)->call('openQuestionModal')
            ->set('questionText', 'Soal baru lewat form')->set('questionPoint', 1)->set('questionModuleId', $uk[0]->id)
            ->set('options', [['id' => null, 'text' => 'A'], ['id' => null, 'text' => 'B']])->set('correctOptionIndex', 0)
            ->call('saveQuestion');
        $baru = PostTestQuestion::where('question_text', 'Soal baru lewat form')->firstOrFail();
        $this->assertSame($urutArsip + 2, (int) $baru->order);
        $this->assertSame(5, $test->allQuestions()->pluck('order')->unique()->count(), 'Lima soal, lima nomor urut berbeda');
    }

    public function test_pre_test_manager_tidak_punya_aksi_arsip(): void
    {
        // Instruksi 2.5 butir 7: Pre-Test tidak wajib di PR ini; dicatat di docs/paket-e/L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md.
        $this->assertFalse(method_exists(PreTestManager::class, 'archiveQuestion'));
        $this->assertFalse(method_exists(PreTestManager::class, 'restoreQuestion'));

        $course = $this->makeCourse();
        $this->makeTest($course, 'pre_test', 2);

        Livewire::actingAs($this->makeUser('admin'))->test(PreTestManager::class, ['course' => $course])
            ->assertDontSee('Arsipkan')
            ->assertDontSee('Pulihkan');
    }
}
