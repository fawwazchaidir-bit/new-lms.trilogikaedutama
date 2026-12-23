<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\PreTestManager;
use App\Models\Course;
use App\Models\PostTest;
use App\Models\PostTestQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * L-11 (menutup K17, audit #61): PreTestManager dulu hanya memeriksa hak akses di mount(). Snapshot Livewire tidak terikat
 * pengguna dan tidak kedaluwarsa, jadi instruktur lain (atau siapa pun) yang memegang snapshot, serta pengguna yang
 * perannya/kepemilikannya dicabut di tengah sesi, masih bisa menghapus soal dan mengubah pengaturan Pre-Test. Sekarang hydrate()
 * memeriksa ulang di SETIAP permintaan, dan course/preTest tidak bisa diganti dari klien (#[Locked]).
 *
 * Pola tes: komponen dibuat oleh pembuka yang sah, state disiapkan, LALU keadaan diubah (pengguna lain memegang snapshot,
 * peran/kepemilikan dicabut), lalu aksi dipanggil. Satu komponen per aksi: sesudah permintaan yang ditolak, snapshot itu tidak
 * dipakai lagi. Waktu dibekukan dan dikembalikan di tearDown.
 */
class PreTestManagerAccessTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use TampersWithLivewireState;

    /** Aksi Livewire PreTestManager yang mengubah atau membaca data Pre-Test. */
    private const AKSI = ['deleteQuestion', 'savePreTest', 'saveQuestion', 'updateQuestionOrder', 'processBulkImport', 'openQuestionModal'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0:User,1:Course,2:PostTest} pemilik (instruktur), kursus, Pre-Test berisi 4 soal ("Soal 1".."Soal 4", urutan 1..4) */
    private function adegan(): array
    {
        $pemilik = $this->makeUser('instructor');
        $kursus = $this->makeCourse($pemilik);

        return [$pemilik, $kursus, $this->makeTest($kursus, 'pre_test', 4)];
    }

    private function manager(User $user, Course $kursus): Testable
    {
        return Livewire::actingAs($user)->test(PreTestManager::class, ['course' => $kursus->fresh()]);
    }

    private function cabutPeran(User $user, string $peran): void
    {
        $user->removeRole($peran);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($user->hasRole($peran), 'peran seharusnya sudah dicabut');
    }

    /** State yang akan dikirim aksi disiapkan SEBELUM keadaan diubah (permintaan ini sah). */
    private function siapkan(string $aksi, Testable $c): void
    {
        match ($aksi) {
            'savePreTest' => $c->set('title', 'DIBAJAK')->set('random_questions_count', 2),
            'saveQuestion' => $c->call('openQuestionModal')->set('questionText', 'SOAL SISIPAN')
                ->set('options', [['id' => null, 'text' => 'A'], ['id' => null, 'text' => 'B']]),
            'processBulkImport' => $c->call('openBulkModal')->set('bulkText', "1. Soal sisipan\nA. satu*\nB. dua"),
            default => null,
        };
    }

    private function panggil(string $aksi, Testable $c, PostTest $pre): Testable
    {
        $soal = $pre->questions()->get();

        return match ($aksi) {
            'deleteQuestion' => $c->call('deleteQuestion', $soal[0]->id),
            'savePreTest' => $c->call('savePreTest'),
            'saveQuestion' => $c->call('saveQuestion'),
            'updateQuestionOrder' => $c->call('updateQuestionOrder', $soal->pluck('id')->reverse()->values()->all()),
            'processBulkImport' => $c->call('processBulkImport'),
            'openQuestionModal' => $c->call('openQuestionModal', $soal[0]->id),
        };
    }

    private function assertTidakBerefek(PostTest $pre, string $konteks): void
    {
        $pre = $pre->fresh();

        $this->assertSame(['Soal 1', 'Soal 2', 'Soal 3', 'Soal 4'], $pre->questions()->pluck('question_text')->all(), "soal tidak berubah ({$konteks})");
        $this->assertSame([1, 2, 3, 4], $pre->questions()->pluck('order')->map(fn ($n) => (int) $n)->all(), "urutan tidak berubah ({$konteks})");
        $this->assertSame('Pre-Test', $pre->title, "judul tidak berubah ({$konteks})");
        $this->assertNull($pre->random_questions_count, "jumlah per peserta tidak berubah ({$konteks})");
    }

    // ------------------------------------------------------------------ butir 7a/7b: 403 di tiap permintaan

    /** @return array<string, array{0:string}> */
    public static function skenarioPenolakan(): array
    {
        return [
            'instruktur kursus lain memegang snapshot curian' => ['instruktur-lain'],
            'siswa memegang snapshot curian' => ['siswa'],
            'pengguna tanpa peran memegang snapshot curian' => ['tanpa-peran'],
            'sesi berakhir (tamu)' => ['tamu'],
            'peran admin dicabut di tengah sesi' => ['admin-dicabut'],
            'peran instruktur pemilik dicabut di tengah sesi' => ['instruktur-dicabut'],
            'kepemilikan kursus dipindahkan di tengah sesi' => ['kepemilikan-dipindah'],
        ];
    }

    #[DataProvider('skenarioPenolakan')]
    public function test_setiap_aksi_dijawab_403_dan_tidak_berefek_bila_pemegang_tidak_lagi_berhak(string $skenario): void
    {
        foreach (self::AKSI as $aksi) {
            [$pemilik, $kursus, $pre] = $this->adegan();
            $pembuka = $skenario === 'admin-dicabut' ? $this->makeUser('admin') : $pemilik;

            $c = $this->manager($pembuka, $kursus);
            $this->siapkan($aksi, $c);

            match ($skenario) {
                'instruktur-lain' => $this->actingAs($this->makeUser('instructor')),
                'siswa' => $this->actingAs($this->makeUser('student')),
                'tanpa-peran' => $this->actingAs(User::factory()->create()),
                'tamu' => $this->app['auth']->forgetGuards(),
                'admin-dicabut' => $this->cabutPeran($pembuka, 'admin'),
                'instruktur-dicabut' => $this->cabutPeran($pemilik, 'instructor'),
                'kepemilikan-dipindah' => $kursus->update(['instructor_id' => $this->makeUser('instructor')->id]),
            };

            $this->assertSame(403, $this->statusOf(fn () => $this->panggil($aksi, $c, $pre)), "{$skenario} / {$aksi}");
            $this->assertTidakBerefek($pre, "{$skenario} / {$aksi}");
        }
    }

    public function test_permintaan_yang_hanya_mengubah_properti_juga_dijawab_403(): void
    {
        // hydrate() berjalan di tiap permintaan lanjutan, termasuk set() properti tanpa memanggil aksi apa pun.
        [$pemilik, $kursus] = $this->adegan();
        $c = $this->manager($pemilik, $kursus);
        $this->actingAs($this->makeUser('instructor'));

        $this->assertSame(403, $this->statusOf(fn () => $c->set('title', 'DIBAJAK')));
    }

    public function test_instruktur_lain_siswa_dan_tamu_tidak_bisa_membuka_halaman(): void
    {
        [, $kursus] = $this->adegan();

        Livewire::actingAs($this->makeUser('instructor'))->test(PreTestManager::class, ['course' => $kursus])->assertForbidden();
        Livewire::actingAs($this->makeUser('student'))->test(PreTestManager::class, ['course' => $kursus])->assertForbidden();
        $this->app['auth']->forgetGuards();
        Livewire::test(PreTestManager::class, ['course' => $kursus])->assertForbidden();
    }

    public function test_pemilik_dan_admin_tetap_bisa_di_permintaan_lanjutan_tanpa_perubahan_perilaku(): void
    {
        foreach (['pemilik', 'admin'] as $pembuka) {
            [$pemilik, $kursus, $pre] = $this->adegan();
            $pengguna = $pembuka === 'admin' ? $this->makeUser('admin') : $pemilik;
            $c = $this->manager($pengguna, $kursus);

            // Permintaan lanjutan berulang pada komponen yang sama: pengaturan, tambah soal, urutan, hapus.
            $c->set('title', 'Judul Baru')->set('random_questions_count', 3)->call('savePreTest')->assertHasNoErrors();
            $this->assertSame('Judul Baru', $pre->fresh()->title, $pembuka);
            $this->assertSame(3, $pre->fresh()->random_questions_count, $pembuka);

            $c->call('openQuestionModal')->set('questionText', 'Soal Tambahan')
                ->set('options', [['id' => null, 'text' => 'A'], ['id' => null, 'text' => 'B']])->call('saveQuestion')->assertHasNoErrors();
            $this->assertSame(5, $pre->questions()->count(), $pembuka);

            $ids = $pre->questions()->pluck('id')->reverse()->values()->all();
            $c->call('updateQuestionOrder', $ids);
            $this->assertSame($ids, $pre->questions()->reorder()->orderBy('order')->pluck('id')->map(fn ($id) => (int) $id)->all(), $pembuka);

            $c->call('deleteQuestion', $ids[0]);
            $this->assertSame(4, $pre->questions()->count(), $pembuka);

            $c->call('openBulkModal')->set('bulkText', "1. Soal impor\nA. satu*\nB. dua")->call('processBulkImport');
            $this->assertSame(5, $pre->questions()->count(), $pembuka);
        }
    }

    // ------------------------------------------------------------------ butir 7c: properti terkunci

    public function test_course_dan_pre_test_tidak_bisa_diubah_dari_klien(): void
    {
        [, $kursus, $pre] = $this->adegan();
        [, $kursusLain, $preLain] = $this->adegan();
        $c = $this->manager($this->makeUser('admin'), $kursus);

        $this->assertFalse($this->tamper($c, 'course', $kursusLain->id), 'course #[Locked]');
        $this->assertFalse($this->tamper($c, 'preTest', $preLain->id), 'preTest #[Locked]');
        $this->assertFalse($this->tamper($c, 'optionsLocked', true), 'optionsLocked #[Locked]');

        // Komponen tetap mengelola Pre-Test miliknya sendiri sesudah percobaan itu.
        $c->set('title', 'Judul Sah')->call('savePreTest')->assertHasNoErrors();
        $this->assertSame('Judul Sah', $pre->fresh()->title);
        $this->assertSame('Pre-Test', $preLain->fresh()->title);
    }

    public function test_properti_formulir_yang_boleh_diubah_klien_tidak_membuka_soal_milik_tes_lain(): void
    {
        [, $kursus, $pre] = $this->adegan();
        // Pengecoh: Post-Test di kursus yang sama dan Pre-Test kursus lain.
        $post = $this->makeTest($kursus, 'post_test', 3);
        [, , $preLain] = $this->adegan();
        $asing = collect([$post->questions()->first(), $preLain->questions()->first()]);
        $c = $this->manager($this->makeUser('admin'), $kursus);

        foreach ($asing as $soal) {
            // Membuka soal milik tes lain tidak memuat apa pun.
            $c->call('openQuestionModal', $soal->id)->assertSet('editingQuestionId', null)->assertSet('questionText', '');
            $c->call('closeQuestionModal');

            // Menghapus, menimpa lewat editingQuestionId, dan mengubah urutannya tidak berefek.
            $c->call('deleteQuestion', $soal->id);
            $c->set('editingQuestionId', $soal->id)->set('questionText', 'DITIMPA')
                ->set('options', [['id' => null, 'text' => 'A'], ['id' => null, 'text' => 'B']])->call('saveQuestion');
            $c->call('closeQuestionModal');
        }
        $c->call('updateQuestionOrder', $asing->pluck('id')->all());

        foreach ($asing as $soal) {
            $segar = PostTestQuestion::find($soal->id);
            $this->assertNotNull($segar, 'soal tes lain tidak terhapus');
            $this->assertSame($soal->question_text, $segar->question_text);
            $this->assertSame((int) $soal->order, (int) $segar->order);
            $this->assertSame((int) $soal->post_test_id, (int) $segar->post_test_id);
        }
        $this->assertSame(4, $pre->questions()->count());
    }

    public function test_nilai_jumlah_per_peserta_yang_dipalsukan_tetap_melewati_validasi_di_server(): void
    {
        [$pemilik, $kursus, $pre] = $this->adegan();
        $c = $this->manager($pemilik, $kursus);

        // Properti publik biasa (tidak dikunci): apa pun yang dikirim klien divalidasi ulang saat simpan.
        foreach ([99, -1, 'x', [1], 4.5] as $nilai) {
            $c->set('random_questions_count', $nilai)->call('savePreTest')->assertHasErrors(['random_questions_count']);
            $this->assertNull($pre->fresh()->random_questions_count, 'nilai ' . json_encode($nilai));
        }
    }
}
