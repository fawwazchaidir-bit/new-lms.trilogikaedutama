<?php

namespace Tests\Feature\Kewenangan;

use App\Models\LessonProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * N5 (L-13b, permintaan pemilik atas audit #66): instruktur hanya melihat KELAS kursus miliknya (status apa pun) atau kursus yang
 * sudah tayang; admin semua kursus; peserta memakai aturan enrollment yang sudah ada (tidak berubah).
 *
 * Peta jalur x aktor x status kursus lewat HTTP nyata: halaman kelas (7 URL), pelajaran pratinjau, unduhan dokumen (biasa dan
 * pratinjau), unduhan berkas tugas, unduhan kiriman tugas akhir, dan halaman selesai. Sel peta (urutan sama dengan URUTAN):
 *  `200` isi tampil; `200+` isi tampil dan memuat isi kursus; `403` ditolak; `->masuk`/`->dasbor`/`->program`/`->kelas`/`->pre-test` alihan.
 *
 * Yang baru: instruktur LAIN pada kursus DRAF = 403 untuk semua jalur isi. Yang tidak berubah (regresi nol): peserta, pemilik, admin,
 * dan instruktur lain pada kursus yang sudah tayang.
 */
class KelasLintasInstrukturTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKelas;

    /** Urutan kolom peta. */
    private const URUTAN = [
        'kelas', 'teks', 'pratinjau', 'kuis', 'tugas', 'post-test', 'pre-test', 'tugas-akhir',
        'dokumen', 'dokumen-pratinjau', 'berkas-tugas', 'unduh-kiriman', 'halaman-selesai',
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

    /** @return array<string, array{0: string, 1: string, 2: string}> [pelaku, kursus, sel dalam urutan URUTAN] */
    public static function peta(): array
    {
        $masuk = implode(' ', array_fill(0, 13, '->masuk'));
        $tidakTerdaftar = '->program ->program 200+ ->program ->program ->program ->program ->program 403 200 403 403 ->program';
        $terdaftar = '200 ->pre-test ->pre-test ->pre-test ->pre-test ->kelas 200 200 200 200 200 200 ->kelas';
        $stafPenuh = '200+ 200+ 200+ 200 200 200 200 200 200 200 200 200 ->program';
        $stafLain = '200+ 200+ 200+ 200 200 200 200 200 200 200 200 403 ->program';
        $ditolak = '403 403 403 403 403 403 403 403 403 403 403 403 ->program';

        return [
            'tamu pada kursus draf' => ['tamu', 'draf', $masuk],
            'tamu pada kursus tayang' => ['tamu', 'tayang', $masuk],

            'peserta tak terdaftar pada kursus draf' => ['peserta_tak_terdaftar', 'draf', $tidakTerdaftar],
            'peserta tak terdaftar pada kursus tayang' => ['peserta_tak_terdaftar', 'tayang', $tidakTerdaftar],
            'peserta terdaftar pada kursus draf' => ['peserta_terdaftar', 'draf', $terdaftar],
            'peserta terdaftar pada kursus tayang' => ['peserta_terdaftar', 'tayang', $terdaftar],
            // Masa akses habis: kursus draf tidak punya halaman program (404), jadi peserta diantar ke dasbor; kursus tayang ke programnya.
            'peserta kedaluwarsa pada kursus draf' => ['peserta_kedaluwarsa', 'draf', '->dasbor ->dasbor 200+ ->dasbor ->dasbor ->dasbor ->dasbor ->dasbor 403 200 403 403 ->dasbor'],
            'peserta kedaluwarsa pada kursus tayang' => ['peserta_kedaluwarsa', 'tayang', $tidakTerdaftar],

            'pemilik pada kursus draf miliknya' => ['pemilik', 'draf', $stafPenuh],
            'pemilik pada kursus tayang miliknya' => ['pemilik', 'tayang', $stafPenuh],

            // N5: instruktur LAIN. Kursus draf milik instruktur lain tertutup di SEMUA jalur isi (403, bukan alihan, bukan 404).
            'instruktur lain pada kursus draf' => ['instruktur_lain', 'draf', $ditolak],
            'instruktur lain pada kursus tayang' => ['instruktur_lain', 'tayang', $stafLain],

            // Instruktur lain yang TERDAFTAR sebagai peserta (usulan N24): draf = belajar sebagai peserta; tayang = pratinjau staf.
            'instruktur lain terdaftar pada kursus draf' => ['instruktur_lain_terdaftar', 'draf', str_replace('200 200 200 200 200 200 ->kelas', '200 200 200 200 200 403 ->kelas', $terdaftar)],
            'instruktur lain terdaftar pada kursus tayang' => ['instruktur_lain_terdaftar', 'tayang', '200+ 200+ 200+ 200 200 200 200 200 200 200 200 403 ->kelas'],

            // Mantan pemilik (peran sudah peserta, instructor_id masih dia): diperlakukan sebagai peserta tak terdaftar.
            'mantan pemilik pada kursus draf miliknya dulu' => ['mantan_pemilik', 'draf_mantan', $tidakTerdaftar],

            'admin pada kursus draf' => ['admin', 'draf', $stafPenuh],
            'admin pada kursus tayang' => ['admin', 'tayang', $stafPenuh],
            'admin pada kursus draf milik mantan pemilik' => ['admin', 'draf_mantan', $stafPenuh],

            'admin nonaktif pada kursus draf' => ['admin_nonaktif', 'draf', $masuk],
            'pemilik nonaktif pada kursus draf miliknya' => ['pemilik_nonaktif', 'draf_nonaktif', $masuk],
        ];
    }

    #[DataProvider('peta')]
    public function test_peta_jalur_isi_kelas(string $pelaku, string $kunciKursus, string $harapan): void
    {
        $kursus = $this->dunia[$kunciKursus]['kursus'];
        $harapanPerJalur = array_combine(self::URUTAN, explode(' ', $harapan));
        $sebelum = $this->hitungBaris();

        foreach ($this->jalurKelas($kunciKursus) as $jalur => $url) {
            $respons = $this->bukaKelas($this->pelaku[$pelaku], $url);
            $sel = $this->selRespons($respons, $kursus);

            $this->assertSame($harapanPerJalur[$jalur], $sel, "{$pelaku} pada kursus {$kunciKursus}, jalur {$jalur}");

            if ($sel === '403') {
                // Tanpa membocorkan data di pesan galat atau halaman galat.
                $isi = (string) $respons->getContent();
                $this->assertStringNotContainsString('RAHASIA', $isi, "{$pelaku}/{$jalur}: isi bocor di halaman 403");
                $this->assertStringNotContainsString($kursus->title, $isi, "{$pelaku}/{$jalur}: judul kursus bocor di halaman 403");
            }
        }

        // Nol efek samping: tidak ada baris yang berubah (tanpa progres, percobaan, atau catatan lain) pada jalur mana pun.
        $this->assertSame($sebelum, $this->hitungBaris(), "{$pelaku} pada kursus {$kunciKursus}: permintaan GET mengubah data");
    }

    public function test_instruktur_b_membuka_kelas_draf_dan_mengunduh_dokumen_instruktur_a_403(): void
    {
        $b = $this->pelaku['instruktur_lain'];
        $d = $this->dunia['draf'];

        $this->assertSame('instructor', $b->roles->first()->name);
        $this->assertNotSame($b->id, $d['kursus']->instructor_id);
        $this->assertSame('draft', $d['kursus']->status);

        $this->bukaKelas($b, route('classroom.show', ['course' => $d['kursus']->slug]))->assertForbidden();
        $this->bukaKelas($b, route('classroom.show', ['course' => $d['kursus']->slug, 'lesson' => $d['teks']->slug]))->assertForbidden();
        $this->bukaKelas($b, route('lesson.document', $d['dokumen']))->assertForbidden();
        $this->bukaKelas($b, route('lesson.document', $d['dokumenPratinjau']))->assertForbidden();
        $this->bukaKelas($b, route('lesson.task.download', $d['tugas']))->assertForbidden();
    }

    public function test_403_dijawab_sebelum_tipe_dan_jalur_berkas_diperiksa_jadi_isi_kursus_draf_tidak_terpetakan(): void
    {
        // Pelajaran dokumen tanpa berkas dan pelajaran tugas tanpa berkas: yang berwenang mendapat 404 (berkas tidak ada), instruktur lain
        // harus tetap 403 (bukan 404), supaya B tidak dapat membedakan pelajaran mana yang berisi berkas di kursus draf milik A.
        $d = $this->dunia['draf'];
        $d['dokumen']->forceFill(['content' => ''])->save();
        $d['tugas']->forceFill(['content' => ''])->save();
        $b = $this->pelaku['instruktur_lain'];

        $this->bukaKelas($b, route('lesson.document', $d['dokumen']))->assertForbidden();
        $this->bukaKelas($b, route('lesson.task.download', $d['tugas']))->assertForbidden();
        $this->bukaKelas($this->pelaku['pemilik'], route('lesson.document', $d['dokumen']))->assertNotFound();
        $this->bukaKelas($this->pelaku['pemilik'], route('lesson.task.download', $d['tugas']))->assertNotFound();
    }

    public function test_isi_berkas_yang_diunduh_pemilik_dan_admin_tetap_benar_dan_instruktur_lain_tidak_menerimanya(): void
    {
        $d = $this->dunia['draf'];

        foreach (['pemilik', 'admin'] as $pelaku) {
            $dokumen = $this->bukaKelas($this->pelaku[$pelaku], route('lesson.document', $d['dokumen']))->assertOk();
            $this->assertStringContainsString('RAHASIA-dokumen-draf', file_get_contents($dokumen->baseResponse->getFile()->getPathname()));

            $tugas = $this->bukaKelas($this->pelaku[$pelaku], route('lesson.task.download', $d['tugas']))->assertOk();
            $this->assertStringContainsString('RAHASIA-tugas-draf', $tugas->streamedContent());

            $kiriman = $this->bukaKelas($this->pelaku[$pelaku], route('submission.download', $d['kiriman']))->assertOk();
            $this->assertStringContainsString('RAHASIA-kiriman-draf', $kiriman->streamedContent());
        }

        $dokumen = $this->bukaKelas($this->pelaku['instruktur_lain'], route('lesson.document', $d['dokumen']))->assertForbidden();
        $this->assertStringNotContainsString('RAHASIA', (string) $dokumen->getContent());
    }

    public function test_instruktur_lain_pada_kursus_tayang_tetap_pratinjau_staf_tanpa_mencatat_progres(): void
    {
        $b = $this->pelaku['instruktur_lain'];
        $t = $this->dunia['tayang'];
        $sebelum = LessonProgress::count();

        $halaman = $this->bukaKelas($b, route('classroom.show', ['course' => $t['kursus']->slug, 'lesson' => $t['teks']->slug]))->assertOk();
        $halaman->assertSee('Mode Preview');
        $halaman->assertSee('RAHASIA-teks-tayang');

        // Menandai selesai dari pratinjau staf tidak menulis progres (perilaku yang sudah ada dan tidak berubah).
        $this->bertindakSebagai($b);
        Livewire::test(\App\Livewire\Classroom\Show::class, ['course' => $t['kursus'], 'lesson' => $t['teks']->slug])
            ->assertSet('isPreviewMode', true)
            ->call('toggleComplete');

        $this->assertSame($sebelum, LessonProgress::count());
        $this->assertSame(0, LessonProgress::where('user_id', $b->id)->count());
    }

    public function test_pemilik_pada_kursus_draf_miliknya_tetap_pratinjau_staf(): void
    {
        $a = $this->pelaku['pemilik'];
        $d = $this->dunia['draf'];

        $this->bukaKelas($a, route('classroom.show', ['course' => $d['kursus']->slug, 'lesson' => $d['teks']->slug]))
            ->assertOk()->assertSee('Mode Preview')->assertSee('RAHASIA-teks-draf');
    }

    public function test_instruktur_lain_terdaftar_belajar_sebagai_peserta_di_kursus_draf_dan_pratinjau_staf_di_kursus_tayang(): void
    {
        // Usulan N24: aturan enrollment tidak boleh hilang hanya karena orangnya juga instruktur.
        $b2 = $this->pelaku['instruktur_lain_terdaftar'];
        $d = $this->dunia['draf'];
        $t = $this->dunia['tayang'];

        $this->bukaKelas($b2, route('classroom.show', ['course' => $d['kursus']->slug]))->assertOk()->assertDontSee('Mode Preview');
        $this->bukaKelas($b2, route('classroom.show', ['course' => $t['kursus']->slug]))->assertOk()->assertSee('Mode Preview');
    }

    public function test_pemilik_nonaktif_dan_admin_nonaktif_ditolak_di_semua_jalur_isi(): void
    {
        foreach ([['pemilik_nonaktif', 'draf_nonaktif'], ['admin_nonaktif', 'draf'], ['admin_nonaktif', 'tayang']] as [$pelaku, $kunciKursus]) {
            foreach ($this->jalurKelas($kunciKursus) as $jalur => $url) {
                $respons = $this->bukaKelas($this->pelaku[$pelaku], $url);
                $this->assertSame('->masuk', $this->selRespons($respons, $this->dunia[$kunciKursus]['kursus']), "{$pelaku}/{$kunciKursus}/{$jalur}");
            }
        }
    }
}
