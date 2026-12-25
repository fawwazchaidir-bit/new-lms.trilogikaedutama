<?php

namespace Tests\Feature\Kewenangan;

use App\Models\Course;
use App\Models\User;
use App\Policies\CoursePolicy;
use App\Support\Kewenangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Akun\BangunAkun;
use Tests\TestCase;

/**
 * N5 (L-13b): tabel kebenaran Gate `kursus.lihat-kelas` (CoursePolicy::viewClassroom): siapa boleh membuka KELAS kursus sebagai staf
 * (pratinjau). Admin: semua kursus. Instruktur: kursus miliknya (status apa pun) atau kursus yang sudah tayang. Yang lain: tidak.
 * Gate ini bukan hak belajar (peserta memakai aturan enrollment), jadi peserta dan tamu selalu false di sini.
 *
 * Gate berbahasa Indonesia dan metode policy berbahasa Inggris wajib memberi jawaban yang sama (satu logika, dua pintu).
 */
class CoursePolicyLihatKelasTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    private User $mantan;

    private User $pemilikNonaktif;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
        // Mantan instruktur: kursusnya masih tercatat atas namanya, tetapi perannya sudah dicabut (usulan N2).
        $this->mantan = $this->makeUser('student');
        $this->pemilikNonaktif = $this->nonaktifkanLangsung($this->makeUser('instructor'));
    }

    private function pelakuLihatKelas(string $kunci): ?User
    {
        return match ($kunci) {
            'mantan_pemilik' => $this->mantan,
            'pemilik_nonaktif' => $this->pemilikNonaktif,
            'tanpa_peran' => $this->tanpaPeran,
            'superadmin' => $this->superadmin,
            'admin_nonaktif' => $this->adminNonaktif,
            'superadmin_nonaktif' => $this->superadminNonaktif,
            default => $this->aktorUntuk($kunci),
        };
    }

    /** Kursus tersimpan milik pemilik tertentu dengan status tertentu. */
    private function kursusMilik(string $pemilik, string $status): Course
    {
        $pemilikModel = match ($pemilik) {
            'mantan_pemilik' => $this->mantan,
            'pemilik_nonaktif' => $this->pemilikNonaktif,
            default => $this->pemilik,
        };

        return $this->makeCourse($pemilikModel, ['status' => $status]);
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool}> pelaku, pemilik kursus, status, diizinkan */
    public static function tabel(): array
    {
        $baris = [];

        // [pelaku => [diizinkan pada draf milik instruktur pemilik, diizinkan pada tayang milik instruktur pemilik]]
        $pelaku = [
            'tamu' => [false, false],
            'peserta' => [false, false],
            'tanpa_peran' => [false, false],
            'instruktur_pemilik' => [true, true],
            'instruktur_lain' => [false, true], // N5: draf instruktur lain TERTUTUP, kursus tayang terbuka
            'mantan_pemilik' => [false, false],
            'admin' => [true, true],
            'superadmin' => [true, true],
            // Akun nonaktif tidak memegang peran apa pun (L-13b).
            'pemilik_nonaktif' => [false, false],
            'admin_nonaktif' => [false, false],
            'superadmin_nonaktif' => [false, false],
        ];

        foreach ($pelaku as $kunci => [$draf, $tayang]) {
            $baris["{$kunci} pada kursus draf"] = [$kunci, 'pemilik', 'draft', $draf];
            $baris["{$kunci} pada kursus tayang"] = [$kunci, 'pemilik', 'published', $tayang];
        }

        // Pemilik di tabel: kursus milik mantan_pemilik dan pemilik_nonaktif (instructor_id masih mereka).
        $baris['mantan pemilik pada kursus draf miliknya dulu'] = ['mantan_pemilik', 'mantan_pemilik', 'draft', false];
        $baris['pemilik nonaktif pada kursus draf miliknya'] = ['pemilik_nonaktif', 'pemilik_nonaktif', 'draft', false];
        $baris['instruktur lain pada kursus tayang milik mantan pemilik'] = ['instruktur_lain', 'mantan_pemilik', 'published', true];
        $baris['instruktur lain pada kursus draf milik mantan pemilik'] = ['instruktur_lain', 'mantan_pemilik', 'draft', false];
        $baris['instruktur pemilik pada kursus draf milik mantan pemilik'] = ['instruktur_pemilik', 'mantan_pemilik', 'draft', false];
        $baris['admin pada kursus draf milik mantan pemilik'] = ['admin', 'mantan_pemilik', 'draft', true];

        return $baris;
    }

    #[DataProvider('tabel')]
    public function test_tabel_kebenaran(string $pelaku, string $pemilikKursus, string $status, bool $diizinkan): void
    {
        $user = $this->pelakuLihatKelas($pelaku);
        $kursus = $this->kursusMilik($pemilikKursus, $status);

        $this->assertSame($diizinkan, Gate::forUser($user)->allows('kursus.lihat-kelas', $kursus), "Gate: {$pelaku} pada kursus {$pemilikKursus}/{$status}");
        $this->assertSame($diizinkan, Gate::forUser($user)->allows('viewClassroom', $kursus), "Policy: {$pelaku} pada kursus {$pemilikKursus}/{$status}");
        $this->assertSame($diizinkan, (new CoursePolicy)->viewClassroom($user, $kursus), "Metode: {$pelaku} pada kursus {$pemilikKursus}/{$status}");
    }

    public function test_status_selain_published_menutup_instruktur_lain_dan_tidak_menutup_pemilik_dan_admin(): void
    {
        // Gagal-tutup: kolom status adalah enum('draft','published'), tetapi nilai apa pun selain 'published' (termasuk NULL dan kosong,
        // model tak tersimpan atau data menyimpang) tidak boleh membuka kelas bagi instruktur lain.
        foreach (['draft', 'archived', 'Published', ' published', 'PUBLISHED', '', null] as $status) {
            $kursus = new Course(['status' => $status, 'instructor_id' => $this->pemilik->id]);

            $this->assertFalse(Gate::forUser($this->lain)->allows('kursus.lihat-kelas', $kursus), 'status '.var_export($status, true).': instruktur lain');
            $this->assertTrue(Gate::forUser($this->pemilik)->allows('kursus.lihat-kelas', $kursus), 'status '.var_export($status, true).': pemilik');
            $this->assertTrue(Gate::forUser($this->admin)->allows('kursus.lihat-kelas', $kursus), 'status '.var_export($status, true).': admin');
        }

        $this->assertTrue(Gate::forUser($this->lain)->allows('kursus.lihat-kelas', new Course(['status' => 'published', 'instructor_id' => $this->pemilik->id])));
    }

    public function test_kursus_tanpa_instruktur_tidak_membuat_siapa_pun_menjadi_pemilik(): void
    {
        // courses.instructor_id NOT NULL, jadi keadaan ini tidak ada di basis data; predikatnya tetap harus aman pada model tak tersimpan.
        foreach (['draft', 'published'] as $status) {
            $kursus = new Course(['status' => $status, 'instructor_id' => null]);

            $this->assertSame($status === 'published', Gate::forUser($this->lain)->allows('kursus.lihat-kelas', $kursus), "instruktur lain, {$status}");
            $this->assertFalse(Gate::forUser($this->peserta)->allows('kursus.lihat-kelas', $kursus));
            $this->assertTrue(Gate::forUser($this->admin)->allows('kursus.lihat-kelas', $kursus));
        }
    }

    public function test_peran_dicabut_dan_dipulihkan_mengubah_jawaban_gate_tanpa_cache_basi(): void
    {
        $kursus = $this->makeCourse($this->pemilik, ['status' => 'draft']);

        $this->assertTrue(Gate::forUser($this->pemilik)->allows('kursus.lihat-kelas', $kursus));

        $this->gantiPeran($this->pemilik, 'student');
        $this->assertFalse(Gate::forUser($this->pemilik)->allows('kursus.lihat-kelas', $kursus), 'peran dicabut: bukan pemilik lagi (N2)');

        $this->gantiPeran($this->pemilik, 'instructor');
        $this->assertTrue(Gate::forUser($this->pemilik)->allows('kursus.lihat-kelas', $kursus));
    }

    public function test_gate_terdaftar_di_daftar_kewenangan_dan_di_peta_policy(): void
    {
        $this->assertArrayHasKey('kursus.lihat-kelas', Kewenangan::daftarGate());
        $this->assertArrayHasKey('kursus.lihat-kelas', CoursePolicy::GATE);
        $this->assertArrayHasKey('kursus.lihat-kelas', CoursePolicy::BARIS_MATRIKS);
        $this->assertSame('viewClassroom', CoursePolicy::GATE['kursus.lihat-kelas']);
        $this->assertTrue(method_exists(CoursePolicy::class, 'viewClassroom'));
        $this->assertTrue(Gate::has('kursus.lihat-kelas'));
        $this->assertSame(array_keys(CoursePolicy::GATE), array_keys(CoursePolicy::BARIS_MATRIKS));
        $this->assertMatchesRegularExpression('/^[a-z]+(-[a-z]+)*\.[a-z]+(-[a-z]+)*$/', 'kursus.lihat-kelas');
    }

    public function test_tidak_ada_permission_spatie_bernama_gate_ini(): void
    {
        // spatie/laravel-permission memasang Gate::before yang mencari Permission bernama sama dan MENANG atas Gate kita.
        $this->assertNull(Permission::query()->where('name', 'kursus.lihat-kelas')->first());
        $this->assertSame(0, Permission::count());
    }

    public function test_dokumentasi_gate_menyatakan_ini_bukan_izin_belajar(): void
    {
        $sumber = file_get_contents(base_path('app/Policies/CoursePolicy.php'));

        $this->assertStringContainsString('BUKAN izin "boleh belajar"', $sumber);
    }
}
