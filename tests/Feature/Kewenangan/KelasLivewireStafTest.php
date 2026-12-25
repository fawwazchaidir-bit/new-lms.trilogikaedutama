<?php

namespace Tests\Feature\Kewenangan;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * N5 (L-13b): kelas lewat /livewire/update NYATA. Klien jahat memegang snapshot komponen (tidak terikat pengguna dan tidak kedaluwarsa)
 * dan mengirim aksi sebagai pengguna lain; kursus juga bisa berubah di tengah sesi (kembali draf, kepemilikan pindah, peran dicabut,
 * dihapus). Pemeriksaan harus ada di SETIAP permintaan, bukan hanya saat halaman dimuat: Show::hydrate (pratinjau staf) dan hook
 * EnforceCourseAccess (kuis, Pre-Test, Post-Test, tugas akhir).
 *
 * Sel peta: status HTTP, `+` bila respons memuat isi kursus, `/aN` bila N percobaan (kuis/Pre/Post) terbentuk. `x` = tidak dikunci.
 * Urutan komponen: Show, QuizPlayer, PreTestPlayer, PostTestPlayer, SubmissionForm.
 */
class KelasLivewireStafTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKelas;

    /** Komponen => [nama komponen Livewire, aksi yang dipanggil, halaman pemuat snapshot (kunci pelajaran)]. */
    private const KOMPONEN = [
        'Show' => ['classroom.show', 'closeCompletionModal', null],
        'QuizPlayer' => ['classroom.quiz-player', 'startQuiz', 'kuis'],
        'PreTestPlayer' => ['classroom.pre-test-player', 'startAttempt', 'pre-test'],
        'PostTestPlayer' => ['classroom.post-test-player', 'startAttempt', 'post-test'],
        'SubmissionForm' => ['classroom.submission-form', 'toggleForm', 'final-assignment'],
    ];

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

    /** Snapshot semua komponen kelas kursus $kunciKursus, dimuat oleh $pemuat. @return array<string, string> */
    private function snapshotKelas(User $pemuat, string $kunciKursus): array
    {
        $slug = $this->dunia[$kunciKursus]['kursus']->slug;
        $hasil = [];

        foreach (self::KOMPONEN as $nama => [$komponen, , $pelajaran]) {
            $this->resetKeadaanLivewire();
            $parameter = ['course' => $slug] + ($pelajaran === null ? [] : ['lesson' => $pelajaran === 'kuis' ? $this->dunia[$kunciKursus]['kuis']->slug : $pelajaran]);
            $hasil[$nama] = $this->snapshotDariHalaman($pemuat, 'classroom.show', $parameter, $komponen);
        }

        return $hasil;
    }

    /** Satu aksi Livewire nyata dan ringkasannya (lihat sel peta); percobaan yang terbentuk dibersihkan supaya sel berikutnya independen. */
    private function ulang(?User $pelaku, string $snapshot, string $aksi): string
    {
        $this->resetKeadaanLivewire();
        $sebelum = $this->hitungPercobaan();
        $respons = $this->kirimLivewire($pelaku, $snapshot, $aksi);
        $selisih = $this->hitungPercobaan() - $sebelum;
        $this->hapusPercobaan();

        $status = $respons->getStatusCode();
        $isi = (string) $respons->getContent();

        return $status.($status === 200 && preg_match('/RAHASIA|Soal 1/', $isi) ? '+' : '').($selisih > 0 ? "/a{$selisih}" : '');
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> [pelaku, kursus, sel untuk Show Quiz Pre Post Form] */
    public static function petaLivewire(): array
    {
        $staf = '200+ 200+/a1 200+/a1 200+/a1 200';
        // Peserta/pemegang snapshot staf yang BUKAN staf: Show menolak (replay snapshot pratinjau staf = 403). Kuis dan tes pemain
        // peserta terdaftar tetap jalan (percobaan miliknya sendiri); pemain bagi yang tak terdaftar tidak dikunci di sini (usulan N25).
        $tamu = '401 401 401 401 401';

        return [
            'tamu pada kursus draf' => ['tamu', 'draf', $tamu],
            'tamu pada kursus tayang' => ['tamu', 'tayang', $tamu],
            'peserta tak terdaftar pada kursus draf' => ['peserta_tak_terdaftar', 'draf', '403 x x x 200'],
            'peserta terdaftar pada kursus draf' => ['peserta_terdaftar', 'draf', '403 200+/a1 200+/a1 200+/a1 200'],
            'peserta terdaftar pada kursus tayang' => ['peserta_terdaftar', 'tayang', '403 200+/a1 200+/a1 200+/a1 200'],
            'peserta kedaluwarsa pada kursus draf' => ['peserta_kedaluwarsa', 'draf', '403 403 403 403 200'],
            'peserta kedaluwarsa pada kursus tayang' => ['peserta_kedaluwarsa', 'tayang', '403 403 403 403 200'],
            'pemilik pada kursus draf miliknya' => ['pemilik', 'draf', $staf],
            'pemilik pada kursus tayang miliknya' => ['pemilik', 'tayang', $staf],

            // N5: instruktur LAIN pada kursus draf = 403 di setiap komponen, tanpa percobaan yang terbentuk. Pada kursus tayang tetap boleh.
            'instruktur lain pada kursus draf' => ['instruktur_lain', 'draf', '403 403 403 403 403'],
            'instruktur lain pada kursus tayang' => ['instruktur_lain', 'tayang', $staf],

            'instruktur lain terdaftar pada kursus draf' => ['instruktur_lain_terdaftar', 'draf', '403 200+/a1 200+/a1 200+/a1 200'],
            'instruktur lain terdaftar pada kursus tayang' => ['instruktur_lain_terdaftar', 'tayang', $staf],

            'mantan pemilik pada kursus draf miliknya dulu' => ['mantan_pemilik', 'draf_mantan', '403 x x x 200'],

            'admin pada kursus draf' => ['admin', 'draf', $staf],
            'admin pada kursus tayang' => ['admin', 'tayang', $staf],
            'admin pada kursus draf milik mantan pemilik' => ['admin', 'draf_mantan', $staf],
        ];
    }

    #[DataProvider('petaLivewire')]
    public function test_peta_replay_livewire(string $pelaku, string $kunciKursus, string $harapan): void
    {
        $snapshot = $this->snapshotKelas($this->pelaku['admin'], $kunciKursus);
        $sel = explode(' ', $harapan);
        $sebelum = $this->hitungBaris();
        $i = 0;

        foreach (self::KOMPONEN as $nama => [, $aksi]) {
            $hasil = $this->ulang($this->pelaku[$pelaku], $snapshot[$nama], $aksi);

            if ($sel[$i] !== 'x') {
                $this->assertSame($sel[$i], $hasil, "{$pelaku} pada kursus {$kunciKursus}, komponen {$nama}.{$aksi}");
            }

            $i++;
        }

        // Pelaku yang ditolak semua komponen tidak boleh meninggalkan jejak apa pun.
        if (! str_contains($harapan, '200')) {
            $this->assertSame($sebelum, $this->hitungBaris(), "{$pelaku} pada kursus {$kunciKursus}: replay yang ditolak mengubah data");
        }
    }

    public function test_pelaku_nonaktif_tidak_mendapat_isi_atau_membentuk_percobaan(): void
    {
        foreach ([['admin_nonaktif', 'draf'], ['admin_nonaktif', 'tayang'], ['pemilik_nonaktif', 'draf_nonaktif']] as [$pelaku, $kunciKursus]) {
            $snapshot = $this->snapshotKelas($this->pelaku['admin'], $kunciKursus);

            foreach (self::KOMPONEN as $nama => [, $aksi]) {
                $hasil = $this->ulang($this->pelaku[$pelaku], $snapshot[$nama], $aksi);

                $this->assertStringNotContainsString('+', $hasil, "{$pelaku}/{$kunciKursus}/{$nama}: isi bocor");
                $this->assertStringNotContainsString('/a', $hasil, "{$pelaku}/{$kunciKursus}/{$nama}: percobaan terbentuk");
            }
        }
    }

    // ------------------------------------------------------------------------------------------------------------------
    // Berubah di tengah sesi
    // ------------------------------------------------------------------------------------------------------------------

    public function test_kursus_tayang_menjadi_draf_di_tengah_sesi_menutup_instruktur_lain_di_semua_komponen_lalu_terbuka_lagi(): void
    {
        $b = $this->pelaku['instruktur_lain'];
        $kursus = $this->dunia['tayang']['kursus'];
        $snapshot = $this->snapshotKelas($b, 'tayang');

        // Tayang: semua komponen jalan (pratinjau staf).
        foreach (self::KOMPONEN as $nama => [, $aksi]) {
            $this->assertStringStartsWith('200', $this->ulang($b, $snapshot[$nama], $aksi), "tayang: {$nama}");
        }

        // Kursus kembali menjadi draf: snapshot yang sama sekarang 403 dan TIDAK membentuk percobaan, 5 dari 5.
        $kursus->forceFill(['status' => 'draft'])->save();
        $sebelum = $this->hitungBaris();

        foreach (self::KOMPONEN as $nama => [, $aksi]) {
            $this->assertSame('403', $this->ulang($b, $snapshot[$nama], $aksi), "draf di tengah sesi: {$nama}");
        }

        $this->bukaKelas($b, route('lesson.document', $this->dunia['tayang']['dokumen']))->assertForbidden();
        $this->bukaKelas($b, route('lesson.task.download', $this->dunia['tayang']['tugas']))->assertForbidden();
        $this->assertSame($sebelum, $this->hitungBaris());

        // Dipublikasikan lagi: kembali normal.
        $kursus->forceFill(['status' => 'published'])->save();

        foreach (self::KOMPONEN as $nama => [, $aksi]) {
            $this->assertStringStartsWith('200', $this->ulang($b, $snapshot[$nama], $aksi), "tayang lagi: {$nama}");
        }

        $this->bukaKelas($b, route('lesson.document', $this->dunia['tayang']['dokumen']))->assertOk();
    }

    public function test_kepemilikan_kursus_draf_berpindah_di_tengah_sesi(): void
    {
        $a = $this->pelaku['pemilik'];
        $b = $this->pelaku['instruktur_lain'];
        $kursus = $this->dunia['draf']['kursus'];
        $snapshot = $this->snapshotKelas($a, 'draf');

        $this->assertSame('200+', $this->ulang($a, $snapshot['Show'], 'closeCompletionModal'), 'A pemilik');

        $kursus->forceFill(['instructor_id' => $b->id])->save();

        $this->assertSame('403', $this->ulang($a, $snapshot['Show'], 'closeCompletionModal'), 'A bukan pemilik lagi');
        $this->assertSame('403', $this->ulang($a, $snapshot['QuizPlayer'], 'startQuiz'));
        $this->assertSame('200+', $this->ulang($b, $snapshot['Show'], 'closeCompletionModal'), 'B kini pemilik');
        $this->bukaKelas($a, route('lesson.document', $this->dunia['draf']['dokumen']))->assertForbidden();
        $this->bukaKelas($b, route('lesson.document', $this->dunia['draf']['dokumen']))->assertOk();
    }

    public function test_peran_instruktur_pemilik_dicabut_di_tengah_sesi(): void
    {
        $a = $this->pelaku['pemilik'];
        $snapshot = $this->snapshotKelas($a, 'draf');

        $this->assertSame('200+', $this->ulang($a, $snapshot['Show'], 'closeCompletionModal'));

        // Peran dicabut (menjadi peserta), instructor_id kursus masih dia (usulan N2: pemilik wajib masih berperan instruktur).
        $this->gantiPeran($a, 'student');

        $this->assertSame('403', $this->ulang($a, $snapshot['Show'], 'closeCompletionModal'), 'Show: peran dicabut');
        $this->bukaKelas($a, route('lesson.document', $this->dunia['draf']['dokumen']))->assertForbidden();
        $this->bukaKelas($a, route('lesson.task.download', $this->dunia['draf']['tugas']))->assertForbidden();
        // Sebagai peserta tak terdaftar: halaman kelas dialihkan seperti peserta lain (aturan peserta lama), tanpa isi.
        $this->assertSame('->program', $this->selRespons($this->bukaKelas($a, route('classroom.show', ['course' => 'kelas-draf'])), $this->dunia['draf']['kursus']));
    }

    public function test_staf_dinonaktifkan_di_tengah_sesi_tidak_lagi_membuka_kelas(): void
    {
        $a = $this->pelaku['pemilik'];
        $snapshot = $this->snapshotKelas($a, 'draf');

        $this->assertSame('200+', $this->ulang($a, $snapshot['Show'], 'closeCompletionModal'));

        $a->forceFill(['deactivated_at' => now()])->save();
        $hasil = $this->ulang($a, $snapshot['Show'], 'closeCompletionModal');

        $this->assertStringNotContainsString('+', $hasil);
        $this->bukaKelas($a, route('lesson.document', $this->dunia['draf']['dokumen']))->assertRedirect(route('login'));
    }

    public function test_kursus_dihapus_di_tengah_sesi_dijawab_404_bukan_isi(): void
    {
        $admin = $this->pelaku['admin'];
        $snapshot = $this->snapshotKelas($admin, 'draf_mantan');

        $this->assertSame('200+', $this->ulang($admin, $snapshot['Show'], 'closeCompletionModal'));

        Course::whereKey($this->dunia['draf_mantan']['kursus']->id)->delete();

        $this->assertSame('404', $this->ulang($admin, $snapshot['Show'], 'closeCompletionModal'));
    }

    public function test_peserta_yang_memutar_snapshot_staf_ditolak_di_show_tetapi_belajar_normal_dengan_snapshot_sendiri(): void
    {
        $p1 = $this->pelaku['peserta_terdaftar'];
        $slug = $this->dunia['tayang']['kursus']->slug;

        // Snapshot milik STAF dipakai peserta: 403 (replay pratinjau staf).
        $snapshotStaf = $this->snapshotKelas($this->pelaku['admin'], 'tayang')['Show'];
        $this->assertSame('403', $this->ulang($p1, $snapshotStaf, 'closeCompletionModal'));

        // Snapshot MILIKNYA sendiri: tetap jalan (regresi nol bagi peserta).
        $this->resetKeadaanLivewire();
        $snapshotSendiri = $this->snapshotDariHalaman($p1, 'classroom.show', ['course' => $slug], 'classroom.show');
        $this->assertStringStartsWith('200', $this->ulang($p1, $snapshotSendiri, 'closeCompletionModal'));
    }
}
