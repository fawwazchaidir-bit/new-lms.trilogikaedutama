<?php

namespace Tests\Feature\Kewenangan;

use App\Models\Course;
use App\Models\User;
use App\Policies\CoursePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-13a: tabel kebenaran CoursePolicy. Tujuh kemampuan x enam pelaku x dua status kursus. Pelaku:
 *  - tamu, peserta;
 *  - mantan instruktur (peran dicabut, tetapi instructor_id kursus masih dirinya: usulan N2, wajib ditolak);
 *  - instruktur pemilik, instruktur lain, admin.
 *
 * Gate berbahasa Indonesia dan metode policy berbahasa Inggris wajib memberi jawaban yang sama (satu logika, dua pintu).
 */
class CoursePolicyTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    private User $mantan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAktor();
        // Mantan instruktur: kursusnya masih tercatat atas namanya, tetapi perannya sudah dicabut (menjadi peserta).
        $this->mantan = $this->makeUser('student');
    }

    private function kursusDengan(string $status, ?User $instruktur = null): Course
    {
        return $this->makeCourse($instruktur ?? $this->pemilik, ['status' => $status]);
    }

    private function pelaku(string $kunci): ?User
    {
        return $kunci === 'mantan_instruktur' ? $this->mantan : $this->aktorUntuk($kunci);
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool}> gate, pelaku, status kursus, diizinkan */
    public static function tabel(): array
    {
        $pelaku = ['tamu', 'peserta', 'mantan_instruktur', 'instruktur_pemilik', 'instruktur_lain', 'admin'];

        // kemampuan => [pelaku yang diizinkan pada kursus draf, pada kursus terbit]
        $kemampuan = [
            'kursus.buat' => [['admin'], ['admin']],
            'kursus.ubah-info' => [['instruktur_pemilik', 'admin'], ['instruktur_pemilik', 'admin']],
            'kursus.usul-harga' => [['instruktur_pemilik', 'admin'], ['admin']], // pemilik hanya mengusulkan selama kursus draf
            'kursus.atur-harga' => [['admin'], ['admin']],
            'kursus.hapus' => [['admin'], ['admin']], // instruktur pemilik TIDAK boleh menghapus
            'kursus.kelola-isi' => [['instruktur_pemilik', 'admin'], ['instruktur_pemilik', 'admin']],
            'kursus.nilai-peserta' => [['instruktur_pemilik', 'admin'], ['instruktur_pemilik', 'admin']],
        ];

        $kasus = [];
        foreach ($kemampuan as $gate => [$draf, $terbit]) {
            foreach (['draft' => $draf, 'published' => $terbit] as $status => $diizinkan) {
                foreach ($pelaku as $kunci) {
                    $kasus["{$gate} / {$kunci} / {$status}"] = [$gate, $kunci, $status, in_array($kunci, $diizinkan, true)];
                }
            }
        }

        return $kasus;
    }

    #[DataProvider('tabel')]
    public function test_tabel_kebenaran_gate_kursus(string $gate, string $kunci, string $status, bool $diizinkan): void
    {
        $kursus = $this->kursusDengan($status);
        $pengguna = $this->pelaku($kunci);
        $gerbang = Gate::forUser($pengguna);

        // Gate tanpa model (kursus.buat) tidak membawa kursus; yang lain membawa kursus.
        $hasil = $gate === 'kursus.buat' ? $gerbang->allows($gate) : $gerbang->allows($gate, $kursus);

        $this->assertSame($diizinkan, $hasil, "{$gate} untuk {$kunci} pada kursus {$status}");
    }

    public function test_gate_indonesia_dan_metode_policy_memberi_jawaban_sama_untuk_semua_pelaku(): void
    {
        foreach (['draft', 'published'] as $status) {
            $kursus = $this->kursusDengan($status);

            foreach (['peserta', 'mantan_instruktur', 'instruktur_pemilik', 'instruktur_lain', 'admin'] as $kunci) {
                $pengguna = $this->pelaku($kunci);
                $gerbang = Gate::forUser($pengguna);

                foreach (CoursePolicy::GATE as $nama => $metode) {
                    if ($nama === 'kursus.buat') {
                        $this->assertSame($gerbang->allows($nama), $gerbang->allows('create', Course::class), "{$nama} vs create untuk {$kunci}");

                        continue;
                    }

                    $this->assertSame(
                        $gerbang->allows($nama, $kursus),
                        $gerbang->allows($metode, $kursus),
                        "{$nama} vs {$metode} untuk {$kunci} pada kursus {$status}"
                    );
                    $this->assertSame($gerbang->allows($metode, $kursus), $pengguna->can($metode, $kursus));
                }
            }
        }
    }

    public function test_mantan_instruktur_ditolak_di_semua_kemampuan_kursus_walau_instructor_id_tetap(): void
    {
        $kursus = $this->kursusDengan('draft', $this->mantan);
        $this->mantan->syncRoles(['instructor']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        // Selagi masih instruktur: pemilik sah.
        $this->assertTrue(Gate::forUser($this->mantan->fresh())->allows('kursus.kelola-isi', $kursus));

        $this->gantiPeran($this->mantan, 'student');

        foreach (['kursus.ubah-info', 'kursus.usul-harga', 'kursus.kelola-isi', 'kursus.nilai-peserta'] as $gate) {
            $this->assertFalse(Gate::forUser($this->mantan->fresh())->allows($gate, $kursus), "{$gate} untuk mantan instruktur");
        }
    }

    public function test_pemilik_diukur_dari_instructor_id_bukan_dari_peran_saja(): void
    {
        $kursusLain = $this->makeCourse($this->lain);

        $this->assertFalse(Gate::forUser($this->pemilik)->allows('kursus.kelola-isi', $kursusLain));
        $this->assertFalse(Gate::forUser($this->pemilik)->allows('kursus.nilai-peserta', $kursusLain));
        $this->assertFalse(Gate::forUser($this->pemilik)->allows('kursus.ubah-info', $kursusLain));
        $this->assertTrue(Gate::forUser($this->admin)->allows('kursus.kelola-isi', $kursusLain), 'admin mengelola semua kursus');
    }

    public function test_admin_yang_juga_instruktur_tetap_admin(): void
    {
        $this->admin->assignRole('instructor');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $kursus = $this->kursusDengan('published');

        $this->assertTrue(Gate::forUser($this->admin->fresh())->allows('kursus.hapus', $kursus));
        $this->assertTrue(Gate::forUser($this->admin->fresh())->allows('kursus.atur-harga', $kursus));
    }

    public function test_tamu_ditolak_di_semua_gate_tanpa_galat(): void
    {
        $kursus = $this->kursusDengan('published');

        foreach (CoursePolicy::GATE as $nama => $metode) {
            $hasil = $nama === 'kursus.buat' ? Gate::forUser(null)->allows($nama) : Gate::forUser(null)->allows($nama, $kursus);
            $this->assertFalse($hasil, "{$nama} untuk tamu");
        }
    }
}
