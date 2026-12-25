<?php

namespace Tests\Feature\Kewenangan;

use App\Livewire\Classroom\QuizPlayer;
use App\Livewire\Classroom\Show;
use App\Models\LessonProgress;
use App\Models\LessonTaskSubmission;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * N5 (L-13b): penguat dari audit mutasi PR #66. Penjaga produksi dirusak satu per satu di salinan (49 mutan); delapan selamat dari
 * tes N5 awal dan bukan setara. Setiap tes di sini membunuh satu atau lebih mutan itu (nomor M.. atau PR.. di docblock tiap tes), dan
 * lulus pada kode asli. Tes ini tidak mengubah perilaku apa pun; ia mengunci kontrak yang sebelumnya hanya "kebetulan benar".
 *
 * Dua mutan lain (M21 dan PR06) setara: setelah `abort_if($akses === DITOLAK, 403)` nilai `$akses` hanya bisa STAF atau PESERTA,
 * sehingga `=== PESERTA` dan `!== STAF` selalu menghasilkan jawaban yang sama. Tidak ada tes yang mungkin membedakannya.
 */
class PenguatanMutasiKelasTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bangunDuniaKelas();
    }

    protected function tearDown(): void
    {
        $this->resetKeadaanLivewire();
        parent::tearDown();
    }

    /**
     * M17: pratinjau staf yang JUGA terdaftar tidak boleh mencatat progres. Instruktur lain yang terdaftar di kursus tayang lolos Gate
     * (jadi pratinjau staf) sekaligus punya enrollment aktif, sehingga pemeriksaan enrollment di bawahnya lolos baginya; hanya penjaga
     * `isPreviewMode` yang mencegah progres tertulis. Tes lama memakai staf TANPA enrollment, yang ditutupi pemeriksaan enrollment.
     */
    public function test_pratinjau_staf_yang_juga_terdaftar_tidak_mencatat_progres(): void
    {
        $b2 = $this->pelaku['instruktur_lain_terdaftar'];
        $t = $this->dunia['tayang'];
        $this->bertindakSebagai($b2);
        $sebelum = $this->hitungBaris();

        Livewire::test(Show::class, ['course' => $t['kursus'], 'lesson' => $t['teks']->slug])
            ->assertSet('isPreviewMode', true)
            ->call('toggleComplete')
            ->call('toggleComplete', true);

        $this->assertSame(0, LessonProgress::where('user_id', $b2->id)->count());
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    /**
     * M18: slug pelajaran milik kursus LAIN dijawab 404. Slug pelajaran unik secara global; tanpa pencarian yang dicakup kursus dari
     * URL, instruktur lain yang berhak atas kursus TAYANG dapat memuat isi pelajaran kursus DRAF milik A lewat URL kursus tayang (Gate
     * memeriksa kursus dari URL, bukan kursus pemilik pelajaran).
     */
    public function test_slug_pelajaran_milik_kursus_lain_dijawab_404_dan_isinya_tidak_bocor(): void
    {
        $d = $this->dunia['draf'];
        $t = $this->dunia['tayang'];

        foreach (['instruktur_lain', 'admin', 'peserta_terdaftar'] as $pelaku) {
            $respons = $this->bukaKelas($this->pelaku[$pelaku], route('classroom.show', ['course' => $t['kursus']->slug, 'lesson' => $d['teks']->slug]));

            $respons->assertNotFound();
            $this->assertStringNotContainsString('RAHASIA-teks-draf', (string) $respons->getContent(), $pelaku);
        }

        // Kontrol positif: slug pelajaran milik kursus itu sendiri tetap terbuka.
        $this->bukaKelas($this->pelaku['instruktur_lain'], route('classroom.show', ['course' => $t['kursus']->slug, 'lesson' => $t['teks']->slug]))
            ->assertOk()->assertSee('RAHASIA-teks-tayang');
    }

    /**
     * M23 dan PR12: peserta yang terdaftar di kursus X tidak mengunduh berkas tugas atau dokumen kursus Y. Dunia uji lain memberi
     * peserta terdaftar enrollment di SEMUA kursus, jadi tanpa tes ini pencarian enrollment tanpa `course_id` (peserta kursus mana
     * pun lolos di kursus lain) tidak terdeteksi, di kedua controller unduhan.
     */
    public function test_peserta_terdaftar_di_satu_kursus_tidak_mengunduh_berkas_dan_dokumen_kursus_lain(): void
    {
        $d = $this->dunia['draf'];
        $t = $this->dunia['tayang'];
        $peserta = $this->makeUser('student');
        $this->enroll($peserta, $t['kursus']);

        // Kontrol positif: di kursus tempat ia terdaftar, semuanya terbuka.
        $this->bukaKelas($peserta, route('lesson.task.download', $t['tugas']))->assertOk();
        $this->bukaKelas($peserta, route('lesson.document', $t['dokumen']))->assertOk();

        // Kursus lain (pelajaran bukan pratinjau): 403, bukan berkasnya.
        $this->bukaKelas($peserta, route('lesson.task.download', $d['tugas']))->assertForbidden();
        $this->bukaKelas($peserta, route('lesson.document', $d['dokumen']))->assertForbidden();
    }

    /**
     * PR13: staf pratinjau yang juga terdaftar tidak dapat mengunggah tugas pelajaran. Tanpa penjaga `isPreviewMode` di `submitTask`,
     * instruktur atau admin terdaftar yang membuka kursus tayang sebagai pratinjau staf menyimpan baris `LessonTaskSubmission`.
     */
    public function test_staf_pratinjau_yang_juga_terdaftar_tidak_dapat_mengunggah_tugas_pelajaran(): void
    {
        $b2 = $this->pelaku['instruktur_lain_terdaftar'];
        $t = $this->dunia['tayang'];
        $this->bertindakSebagai($b2);

        Livewire::test(Show::class, ['course' => $t['kursus'], 'lesson' => $t['tugas']->slug])
            ->assertSet('isPreviewMode', true)
            ->set('taskFile', UploadedFile::fake()->create('jawaban.pdf', 10, 'application/pdf'))
            ->call('submitTask');

        $this->assertSame(0, LessonTaskSubmission::count());
    }

    /**
     * PR14: staf pratinjau yang juga terdaftar tidak memicu penerbitan sertifikat. `checkCourseCompletion` adalah metode publik yang
     * dapat dipanggil klien; satu-satunya pemanggil internal (`toggleComplete`) sudah berhenti lebih dulu di penjaganya sendiri.
     */
    public function test_staf_pratinjau_yang_juga_terdaftar_tidak_memicu_penerbitan_sertifikat(): void
    {
        $b2 = $this->pelaku['instruktur_lain_terdaftar'];
        $t = $this->dunia['tayang'];
        $this->bertindakSebagai($b2);

        $this->mock(CertificateService::class, function ($mock) {
            $mock->shouldNotReceive('refreshGradeBeforeIssue');
            $mock->shouldNotReceive('hasCompletedCourse');
            $mock->shouldNotReceive('issueCertificateIfCompleted');
        });

        Livewire::test(Show::class, ['course' => $t['kursus'], 'lesson' => $t['teks']->slug])
            ->assertSet('isPreviewMode', true)
            ->call('checkCourseCompletion')
            ->assertSet('showCompletionModal', false);
    }

    /**
     * PR04: staf yang lolos Gate memakai pratinjau staf apa pun keadaan enrollment-nya (perilaku sebelum N5: staf selalu lolos hook).
     * Tanpa jalan pintas STAF di hook `EnforceCourseAccess`, admin dengan enrollment dibatalkan mendapat 403 di pemain kuis, Pre-Test,
     * dan Post-Test. Tes lama untuk enrollment dibatalkan hanya menguji `AksesKelas::untuk`, bukan hook.
     */
    public function test_admin_dengan_enrollment_dibatalkan_tetap_lolos_hook_pemain_kuis(): void
    {
        $admin = $this->pelaku['admin'];
        $t = $this->dunia['tayang'];
        $this->enroll($admin, $t['kursus'], 'cancelled');
        $sebelum = $this->hitungPercobaan();

        Livewire::actingAs($admin)->test(QuizPlayer::class, ['lesson' => $t['kuis']])->call('startQuiz');

        $this->assertSame($sebelum + 1, $this->hitungPercobaan());
    }

    /**
     * PR07: 403 untuk instruktur lain dijawab SEBELUM tipe pelajaran diperiksa. Pelajaran bertipe salah untuk rute itu (teks, kuis,
     * atau tugas di rute dokumen; teks atau dokumen di rute berkas tugas) menjawab pemilik 404, tetapi instruktur lain tetap 403,
     * supaya tipe pelajaran kursus draf milik A tidak dapat dipetakan lewat beda 403 dan 404.
     */
    public function test_403_untuk_instruktur_lain_dijawab_sebelum_tipe_pelajaran_diperiksa(): void
    {
        $d = $this->dunia['draf'];
        $b = $this->pelaku['instruktur_lain'];
        $a = $this->pelaku['pemilik'];

        foreach ([['lesson.document', 'teks'], ['lesson.document', 'kuis'], ['lesson.document', 'tugas'], ['lesson.task.download', 'teks'], ['lesson.task.download', 'dokumen']] as [$rute, $pelajaran]) {
            $this->bukaKelas($b, route($rute, $d[$pelajaran]))->assertForbidden();
            $this->bukaKelas($a, route($rute, $d[$pelajaran]))->assertNotFound();
        }
    }

    /**
     * PR05 dan M19: tautan Post-Test di sidebar terkunci bagi peserta yang belum menyelesaikan syaratnya dan terbuka bagi staf
     * pratinjau. Penguncian di tampilan saja (server tetap menolak), tetapi tautan yang salah membuka jalan bagi peserta ke halaman
     * yang menolaknya; sebelumnya hanya asersi teks di tes struktur yang menangkap mutan ini.
     */
    public function test_tautan_post_test_di_sidebar_terkunci_bagi_peserta_yang_belum_selesai_dan_terbuka_bagi_staf(): void
    {
        $t = $this->dunia['tayang'];
        $tautan = route('classroom.show', [$t['kursus']->slug, 'post-test']);

        // Peserta terdaftar tanpa progres: tautan Post-Test tidak boleh menjadi tautan.
        $this->assertStringNotContainsString('href="'.$tautan.'"', (string) $this->bukaKelas($this->pelaku['peserta_terdaftar'], route('classroom.show', ['course' => $t['kursus']->slug]))->assertOk()->getContent());

        // Staf pratinjau (instruktur lain pada kursus tayang, dan admin): tautan terbuka walau tanpa progres.
        foreach (['instruktur_lain', 'admin'] as $pelaku) {
            $this->assertStringContainsString('href="'.$tautan.'"', (string) $this->bukaKelas($this->pelaku[$pelaku], route('classroom.show', ['course' => $t['kursus']->slug, 'lesson' => $t['teks']->slug]))->assertOk()->getContent(), $pelaku);
        }
    }
}
