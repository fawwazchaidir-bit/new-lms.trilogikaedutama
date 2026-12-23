<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\PostTestManager;
use App\Livewire\Classroom\PostTestPlayer;
use App\Models\PostTestAttempt;
use App\Models\PostTestAttemptQuestion;
use App\Models\PostTestQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsArsipSoalFixtures;
use Tests\TestCase;

/**
 * L-10 (tindak lanjut tinjauan dan audit mutasi): penutup celah yang ditemukan mutan penyintas dan temuan tinjauan. Tiap tes memuat
 * kode butir yang ditutupnya: Mnn/Enn = mutan audit, Rn/Bn/UIn = temuan tinjauan. Tes baru semua; tes lama tidak diubah.
 */
class ArsipSoalPenutupTest extends TestCase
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

    private function manager($pengguna, $course)
    {
        return Livewire::actingAs($pengguna)->test(PostTestManager::class, ['course' => $course]);
    }

    /** Ada (setidaknya) satu toast bertipe $tipe yang pesannya memuat $kata di antara SEMUA toast pada respons terakhir. */
    private function terbitkanToast($komponen, string $tipe, string $kata = ''): void
    {
        $toast = collect($komponen->effects['dispatches'] ?? [])->where('name', 'toast')->pluck('params');

        $this->assertTrue(
            $toast->contains(fn ($p) => ($p['type'] ?? null) === $tipe && ($kata === '' || str_contains($p['message'] ?? '', $kata))),
            "Toast {$tipe} \"{$kata}\" tidak ditemukan; toast yang terbit: " . $toast->pluck('message')->implode(' | ')
        );
    }

    private function formSoalBaru($komponen, string $teks)
    {
        return $komponen->call('openQuestionModal')
            ->set('questionText', $teks)->set('questionPoint', 1)
            ->set('options', [['id' => null, 'text' => 'A'], ['id' => null, 'text' => 'B']])->set('correctOptionIndex', 0)
            ->call('saveQuestion');
    }

    // ---------------------------------------------------------------- mutan penyintas (audit mutasi)

    /** M16: kolom arsip tidak boleh terisi dari massal (hanya lewat UPDATE kueri di PostTestManager). */
    public function test_kolom_arsip_tidak_masuk_fillable_dan_tidak_terisi_massal(): void
    {
        $this->assertNotContains('archived_at', (new PostTestQuestion())->getFillable());
        $this->assertNotContains('archived_by', (new PostTestQuestion())->getFillable());

        [$course, $test] = $this->bankArsip([1]);
        $soal = new PostTestQuestion();
        try {
            $soal->fill(['post_test_id' => $test->id, 'question_text' => 'X', 'order' => 9, 'point' => 1,
                'archived_at' => now(), 'archived_by' => $course->instructor_id]);
        } catch (\Illuminate\Database\Eloquent\MassAssignmentException) {
            // preventSilentlyDiscardingAttributes aktif: penolakan juga sah.
        }
        $this->assertNull($soal->archived_at);
        $this->assertNull($soal->archived_by);
    }

    /** M27 dan R2: id soal arsip yang dipalsukan ke editingQuestionId (properti publik tak terkunci) tidak boleh menimpa soal arsip. */
    public function test_simpan_soal_dengan_editing_id_soal_arsip_ditolak_dan_soal_tidak_berubah(): void
    {
        [$course, $test] = $this->bankArsip([3]);
        $admin = $this->makeUser('admin');
        $arsip = $test->allQuestions()->first();
        $teksAsli = $arsip->question_text;
        $poinAsli = $arsip->point;
        $this->arsipkanLangsung([$arsip]);

        // Seluruh isian sah (opsi, UK, poin) supaya yang menahan HANYA pencarian soal aktif di saveQuestion.
        $c = $this->manager($admin, $course)
            ->set('editingQuestionId', $arsip->id)
            ->set('questionText', 'DITIMPA OLEH KLIEN')->set('questionPoint', 7)->set('questionModuleId', $arsip->course_module_id)
            ->set('options', [['id' => null, 'text' => 'A'], ['id' => null, 'text' => 'B']])->set('correctOptionIndex', 1)
            ->call('saveQuestion');
        $this->terbitkanToast($c, 'error', 'Soal tidak ditemukan');

        $segar = $arsip->fresh();
        $this->assertSame($teksAsli, $segar->question_text);
        $this->assertSame($poinAsli, $segar->point);
        $this->assertTrue($segar->isArchived(), 'Tetap arsip');
        $this->assertSame(3, $segar->options()->count(), 'Opsi tidak diganti');
        $this->assertSame(3, $test->allQuestions()->count(), 'Tidak ada soal baru yang dibuat');
    }

    /** M33: id sampah dibersihkan seluruhnya, sehingga yang tampil adalah "Pilih soal ..." (bukan "tidak ada soal aktif yang cocok"). */
    public function test_id_sampah_dibersihkan_dan_pesan_pilih_soal_tampil(): void
    {
        [$course, $test] = $this->bankArsip([2]);
        $admin = $this->makeUser('admin');

        $c = $this->manager($admin, $course)
            ->set('selectedQuestionIds', [0, -3, 'abc', [], null, [['x']]])
            ->call('archiveSelected');
        $this->terbitkanToast($c, 'error', 'Pilih soal yang akan diarsipkan');
        $this->assertSame(0, $test->allQuestions()->whereNotNull('archived_at')->count());

        $c = $this->manager($admin, $course)
            ->set('selectedQuestionIds', [0, -3, 'abc'])
            ->call('restoreSelected');
        $this->terbitkanToast($c, 'error', 'Pilih soal arsip yang akan dipulihkan');
    }

    /** M39: soal arsip bermodul tidak menyalakan "mode per UK" di tampilan; semua soal aktif belum dipetakan. */
    public function test_tampilan_manager_mode_per_uk_hanya_dari_soal_aktif(): void
    {
        [$course, $test, $uk] = $this->bankArsip([2]);
        $admin = $this->makeUser('admin');
        PostTestQuestion::where('post_test_id', $test->id)->update(['course_module_id' => null]); // semua aktif belum dipetakan
        $this->arsipkanLangsung($this->tambahSoal($test, 1, $uk[0]->id, 'AR'));

        $c = $this->manager($admin, $course);
        $this->assertFalse($c->viewData('moduleBankActive'), 'Mode per UK mati: tidak ada soal AKTIF yang dipetakan');
        $c->assertDontSee('selalu ikut semua pada tiap percobaan')
            ->assertSee('Memetakan soal ke UK mengaktifkan Bank Soal per UK');   // wire:confirm pemindahan masih aktif
        $this->assertFalse($test->fresh()->usesModuleBank());
    }

    /** M46: pratinjau pemutar (sebelum mulai) tidak memuat soal arsip, termasuk kunci $answers. */
    public function test_pratinjau_pemutar_sebelum_mulai_tidak_memuat_soal_arsip(): void
    {
        [$course, $test] = $this->bankArsip([3]);
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);
        $arsip = $test->allQuestions()->first();
        $this->arsipkanLangsung([$arsip]);

        $pemutar = Livewire::actingAs($murid)->test(PostTestPlayer::class, ['postTest' => $test->fresh()]);
        $ids = collect($pemutar->get('questions'))->pluck('id')->all();
        $this->assertNotContains($arsip->id, $ids);
        $this->assertCount(2, $ids);
        $this->assertArrayNotHasKey($arsip->id, $pemutar->get('answers'));
    }

    /** E03: validasi "harus lebih kecil dari bank" memakai pool AKTIF (arsip tidak menambah pool). */
    public function test_jumlah_soal_acak_divalidasi_terhadap_pool_aktif(): void
    {
        [$course, $test] = $this->bankArsip([]);
        $this->tambahSoal($test, 3, null, 'A');
        $this->arsipkanLangsung($this->tambahSoal($test, 2, null, 'AR'));
        $admin = $this->makeUser('admin');

        $this->manager($admin, $course)
            ->set('allow_retry', true)->set('random_questions_count', 4)   // pool aktif 3, jadi 4 >= 3: ditolak
            ->call('savePostTest')
            ->assertHasErrors('random_questions_count');
        $this->assertNull($test->fresh()->random_questions_count);

        $this->manager($admin, $course)
            ->set('allow_retry', true)->set('random_questions_count', 2)
            ->call('savePostTest')
            ->assertHasNoErrors();
        $this->assertSame(2, (int) $test->fresh()->random_questions_count);
    }

    /** E04: nomor urut soal baru dari form berada di atas SEMUA soal, termasuk arsip yang memegang urutan tertinggi. */
    public function test_nomor_urut_soal_baru_dari_form_di_atas_soal_arsip_tertinggi(): void
    {
        [$course, $test] = $this->bankArsip([]);
        $soal = $this->tambahSoal($test, 3, null, 'A');   // urutan 1..3
        $this->arsipkanLangsung([$soal[2]]);               // arsip memegang urutan tertinggi (3), aktif tertinggi 2
        $admin = $this->makeUser('admin');

        $this->formSoalBaru($this->manager($admin, $course), 'Soal baru di atas arsip');

        $baru = PostTestQuestion::where('question_text', 'Soal baru di atas arsip')->firstOrFail();
        $this->assertSame(4, (int) $baru->order);
        $this->assertSame(4, $test->allQuestions()->pluck('order')->unique()->count());
    }

    /** E09: sesudah Pulihkan massal yang berhasil seluruhnya, pilihan dikosongkan (seperti Arsipkan terpilih). */
    public function test_pulihkan_terpilih_mengosongkan_pilihan(): void
    {
        [$course, $test] = $this->bankArsip([3]);
        $admin = $this->makeUser('admin');
        $soal = $test->allQuestions()->take(2)->get();
        $this->arsipkanLangsung($soal);

        $this->manager($admin, $course)
            ->call('setStatusFilter', 'arsip')
            ->set('selectedQuestionIds', $soal->pluck('id')->all())
            ->call('restoreSelected')
            ->assertSet('selectedQuestionIds', []);
        $this->assertSame(0, $test->allQuestions()->whereNotNull('archived_at')->count());
    }

    /** E21: peringatan merah "Semua soal diarsipkan" hanya bila memang ada soal arsip (UK tanpa soal sama sekali tidak memicunya). */
    public function test_peringatan_semua_diarsipkan_tidak_muncul_pada_kursus_ber_uk_tanpa_soal(): void
    {
        [$course] = $this->bankArsip([0]);   // satu UK, nol soal
        $admin = $this->makeUser('admin');

        $this->manager($admin, $course)->assertDontSee('Semua soal diarsipkan')->assertDontSeeHtml('data-semua-arsip');
    }

    /** M59: komponen toast mencetak pesan sebagai TEKS (judul modul berasal dari pengguna); x-html tidak boleh dipakai. */
    public function test_komponen_toast_mencetak_pesan_dengan_x_text_bukan_x_html(): void
    {
        $this->blade('<x-admin.toast />')
            ->assertSee('x-text="item.message"', false)
            ->assertDontSee('x-html', false);

        $this->assertStringNotContainsString('x-html', file_get_contents(resource_path('views/components/admin/toast.blade.php')));
    }

    // ---------------------------------------------------------------- temuan tinjauan

    /** R4 dan B-3: kursus TANPA UK yang semua soalnya diarsipkan tetap diberi tahu (dulu jatuh ke "Belum ada soal"). */
    public function test_peringatan_semua_diarsipkan_juga_muncul_pada_kursus_tanpa_uk(): void
    {
        $course = $this->makeCourse();
        $test = $this->makeTest($course, 'post_test', 3);
        $admin = $this->makeUser('admin');

        $c = $this->manager($admin, $course)->assertDontSeeHtml('data-semua-arsip');
        $c->set('selectedQuestionIds', $test->allQuestions()->pluck('id')->all())->call('archiveSelected');

        $c->assertSeeHtml('data-semua-arsip')->assertSee('Semua soal diarsipkan');
        $this->assertSame(0, $test->fresh()->questions()->count());

        // Tab Arsip: peringatan tetap ada dan daftar arsip tampil.
        $c->call('setStatusFilter', 'arsip')->assertSeeHtml('data-semua-arsip')->assertSeeHtml('data-soal-arsip');

        // Satu soal dipulihkan: peringatan hilang.
        $c->call('restoreQuestion', $test->allQuestions()->first()->id)->assertDontSeeHtml('data-semua-arsip');

        // Kursus tanpa UK dan tanpa soal sama sekali: tidak ada peringatan.
        $kosong = $this->makeCourse();
        $this->makeTest($kosong, 'post_test', 0);
        $this->manager($admin, $kosong)->assertDontSeeHtml('data-semua-arsip');
    }

    /** B-4: pulihkan massal memulihkan soal yang UK-nya masih ada dan hanya menolak soal tanpa UK; yang ditolak tetap terpilih. */
    public function test_pulihkan_massal_hanya_menolak_soal_tanpa_uk_dan_menyisakan_pilihan_itu(): void
    {
        [$course, $test, $uk] = $this->bankArsip([4]);
        $liar = $this->tambahSoal($test, 2, null, 'LIAR');   // sejak awal belum dipetakan
        $admin = $this->makeUser('admin');
        $this->arsipkanLangsung($test->allQuestions()->get());

        $c = $this->manager($admin, $course)->call('setStatusFilter', 'arsip')
            ->set('selectedQuestionIds', $test->allQuestions()->pluck('id')->all())
            ->call('restoreSelected');

        $this->assertSame(4, $test->fresh()->questions()->where('course_module_id', $uk[0]->id)->count(), 'Soal ber-UK dipulihkan');
        $this->assertSame($liar->pluck('id')->sort()->values()->all(), $test->allQuestions()->whereNotNull('archived_at')->pluck('id')->sort()->values()->all(), 'Hanya soal tanpa UK yang tetap arsip');
        $this->assertSame($liar->pluck('id')->sort()->values()->all(), collect($c->get('selectedQuestionIds'))->sort()->values()->all(), 'Soal yang ditolak tetap terpilih');
        $this->terbitkanToast($c, 'success', '4 soal dipulihkan');
        $this->terbitkanToast($c, 'error', '2 soal arsip tidak dipulihkan');

        // Cukup memilih UK tujuan lalu menekan Pulihkan lagi (tanpa mencentang ulang).
        $c->set('moveTargetModuleId', (string) $uk[0]->id)->call('restoreSelected')->assertSet('selectedQuestionIds', []);
        $this->assertSame(0, $test->allQuestions()->whereNotNull('archived_at')->count());
        $this->assertSame(6, $test->fresh()->questions()->where('course_module_id', $uk[0]->id)->count());
    }

    /** R5: soal yang dipulihkan ditaruh di urutan paling akhir, sehingga tidak kembar dengan soal aktif yang diurut ulang. */
    public function test_pulihkan_menaruh_soal_di_urutan_paling_akhir_tanpa_nomor_kembar(): void
    {
        [$course, $test] = $this->bankArsip([4]);
        $admin = $this->makeUser('admin');
        [$pertama, $kedua, $ketiga, $keempat] = $test->allQuestions()->orderBy('order')->get()->all();
        $this->arsipkanLangsung([$pertama]);

        $c = $this->manager($admin, $course);
        $c->call('updateQuestionOrder', [$keempat->id, $kedua->id, $ketiga->id]);   // drag-urut: 0, 1, 2
        $c->call('setStatusFilter', 'arsip')->call('restoreQuestion', $pertama->id);

        $urut = $test->allQuestions()->orderBy('order')->pluck('order', 'id');
        $this->assertSame(4, $urut->unique()->count(), 'Empat soal, empat nomor urut berbeda');
        $this->assertSame([$keempat->id, $kedua->id, $ketiga->id, $pertama->id], $urut->keys()->all(), 'Soal pulihan di paling akhir');
    }

    /** B-2: soal arsip yang masih ada di percobaan peserta yang BELUM selesai tidak bisa dihapus (snapshot percobaan itu utuh). */
    public function test_soal_arsip_tidak_bisa_dihapus_selama_percobaan_berjalan_dan_snapshot_utuh(): void
    {
        [$course, $test] = $this->bankArsip([6]);
        $murid = $this->makeUser('student');
        $this->enroll($murid, $course);
        $admin = $this->makeUser('admin');

        Livewire::actingAs($murid)->test(PostTestPlayer::class, ['postTest' => $test->fresh()])->call('startAttempt');
        $percobaan = PostTestAttempt::where('user_id', $murid->id)->where('post_test_id', $test->id)->firstOrFail();
        $snapshot = PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->pluck('question_id')->map(fn ($id) => (int) $id);
        $this->assertGreaterThan(1, $snapshot->count(), 'Prasyarat: percobaan berjalan punya snapshot soal');
        $dipakai = (int) $snapshot->first();
        $tidakDipakai = $test->allQuestions()->whereNotIn('id', $snapshot)->first();   // soal di luar percobaan itu
        $this->arsipkanLangsung([$dipakai, $tidakDipakai]);

        $c = $this->manager($admin, $course)->call('setStatusFilter', 'arsip');
        $c->assertSeeHtml('data-soal-sedang-dikerjakan')
            ->assertDontSeeHtml('wire:click="deleteQuestion(' . $dipakai . ')"')
            ->assertSeeHtml('wire:click="deleteQuestion(' . $tidakDipakai->id . ')"');

        // Dipaksa lewat server: ditolak, soal dan snapshot utuh.
        $c->call('deleteQuestion', $dipakai);
        $this->terbitkanToast($c, 'error', 'sedang berjalan');
        $this->assertNotNull(PostTestQuestion::find($dipakai));
        $this->assertSame($snapshot->count(), PostTestAttemptQuestion::where('attempt_id', $percobaan->id)->count(), 'Snapshot percobaan berjalan utuh');

        // Soal arsip yang tidak ada di percobaan mana pun tetap bisa dihapus.
        $c->call('deleteQuestion', $tidakDipakai->id);
        $this->assertNull(PostTestQuestion::find($tidakDipakai->id));

        // Sesudah percobaan selesai, soalnya terkunci sebagai bukti asesmen (aturan lama): tetap tidak bisa dihapus.
        $percobaan->update(['completed_at' => now()]);
        $c->call('deleteQuestion', $dipakai);
        $this->assertNotNull(PostTestQuestion::find($dipakai));
        $c->assertDontSeeHtml('data-soal-sedang-dikerjakan');
    }

    /** UI-2: placeholder "UK tujuan" tidak disabled supaya nilai server kosong tampil sebagai placeholder, bukan UK pertama. */
    public function test_placeholder_uk_tujuan_tidak_disabled_di_kedua_tab(): void
    {
        [$course, $test] = $this->bankArsip([2, 2]);
        $this->arsipkanLangsung($test->allQuestions()->limit(1)->pluck('id'));
        $admin = $this->makeUser('admin');

        $c = $this->manager($admin, $course);
        $c->assertSeeHtml('<option value="">— Pilih UK tujuan —</option>')->assertDontSeeHtml('value="" disabled');
        $c->call('setStatusFilter', 'arsip');
        $c->assertSeeHtml('<option value="">— UK tujuan (untuk soal yang UK-nya sudah dihapus) —</option>')->assertDontSeeHtml('value="" disabled');
    }

    /** UI-7: tanggal arsip memakai nama bulan Indonesia (locale aplikasi) dan tidak boleh terbelah baris. */
    public function test_tanggal_arsip_memakai_bulan_indonesia_dan_tidak_terbelah(): void
    {
        [$course, $test] = $this->bankArsip([2]);
        $admin = $this->makeUser('admin');
        Carbon::setTestNow(Carbon::parse('2027-08-17 03:00:00', 'UTC'));
        $this->arsipkanLangsung($test->allQuestions()->limit(1)->pluck('id'));

        $this->manager($admin, $course)->call('setStatusFilter', 'arsip')
            ->assertSee('Arsip · 17 Agt 2027')
            ->assertDontSee('17 Aug 2027')
            ->assertSeeHtml('whitespace-nowrap">Arsip · 17 Agt 2027');
    }

    /** UI-8: kontrol baru punya keadaan terbaca pembaca layar (aria-pressed, nama kotak centang) dan teks hitungan arsip berkontras cukup. */
    public function test_kontrol_arsip_punya_aria_dan_kontras_teks_hitungan(): void
    {
        [$course, $test] = $this->bankArsip([2]);
        $this->arsipkanLangsung($test->allQuestions()->limit(1)->pluck('id'));
        $admin = $this->makeUser('admin');

        $c = $this->manager($admin, $course);
        $c->assertSeeHtml('data-filter-aktif aria-pressed="true"')->assertSeeHtml('data-filter-arsip aria-pressed="false"')
            ->assertSeeHtml('aria-label="Pilih soal 1"');

        $c->call('setStatusFilter', 'arsip');
        $c->assertSeeHtml('data-filter-aktif aria-pressed="false"')->assertSeeHtml('data-filter-arsip aria-pressed="true"')
            ->assertSeeHtml('text-gray-500">· 1 arsip')->assertDontSeeHtml('text-gray-400">· 1 arsip');
    }

    /** UI-3, UI-4, UI-6: toast membungkus teks tanpa spasi, muat di layar sempit, dan tidak menumpuk (perilaku nyata: harness Chromium). */
    public function test_komponen_toast_membungkus_teks_panjang_muat_di_layar_sempit_dan_tidak_menumpuk(): void
    {
        $this->blade('<x-admin.toast />')
            ->assertSee('flex-1 min-w-0 break-words', false)            // judul panjang tanpa spasi tidak mendorong tautan keluar layar
            ->assertSee('fixed top-4 left-4 right-4 sm:left-auto', false) // di bawah 640 px kotak mengikuti lebar layar, bukan 384 px tetap
            ->assertSee('sm:w-full sm:max-w-sm', false)
            ->assertSee('i.type === item.type && i.message === item.message', false)  // pesan sama tidak ditumpuk
            ->assertSee('this.items.length > 3', false);                              // paling banyak tiga sekaligus
    }

    /** UI-5: semua aksi di halaman Post-Test memakai satu mekanisme (toast fixed), bukan flash di atas halaman yang tak terlihat setelah scroll. */
    public function test_aksi_manager_memakai_toast_bukan_flash_di_atas_halaman(): void
    {
        [$course, $test, $uk] = $this->bankArsip([3, 3]);
        $admin = $this->makeUser('admin');
        $soal = $test->allQuestions()->first();

        $c = $this->manager($admin, $course);

        $c->call('moveSelectedQuestions');   // tanpa tujuan
        $this->terbitkanToast($c, 'error', 'Pilih Unit Kompetensi tujuan');

        $c->set('selectedQuestionIds', [$soal->id])->set('moveTargetModuleId', (string) $uk[1]->id)->call('moveSelectedQuestions');
        $this->terbitkanToast($c, 'success', '1 soal dipindahkan');

        $c->call('deleteQuestion', $soal->id);
        $this->terbitkanToast($c, 'success', 'Soal berhasil dihapus');

        $c->call('savePostTest');
        $this->terbitkanToast($c, 'success', 'Post-Test berhasil disimpan');

        $this->assertFalse(session()->has('success'), 'Tidak ada pesan flash sukses');
        $this->assertFalse(session()->has('error'), 'Tidak ada pesan flash galat');
    }

    /** UI-9: saran "arsipkan" pada pesan penolakan hapus modul hanya bila fitur arsip aktif (skema sebelum migrasi diuji di ArsipSoalMigrasiTest). */
    public function test_pesan_penolakan_hapus_modul_menyebut_arsipkan_bila_fitur_aktif(): void
    {
        [$course, , $uk] = $this->bankArsip([2]);
        $admin = $this->makeUser('admin');

        $this->assertStringContainsString('Pindahkan, arsipkan, atau hapus', CourseCurriculum::moduleBlockedMessage('UK 1', 2));

        Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course])
            ->call('deleteModule', $uk[0]->id)
            ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'error' && str_contains($p['message'], 'Pindahkan, arsipkan, atau hapus'));
    }
}
