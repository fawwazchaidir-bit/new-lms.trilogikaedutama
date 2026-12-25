<?php

namespace Tests\Feature\Kewenangan;

use App\Models\Course;
use App\Models\Enrollment;
use App\Support\AksesKelas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * N5 (L-13b): penyaring tiga arah App\Support\AksesKelas, satu-satunya pintu jalur isi kelas.
 *  - STAF    : Gate `kursus.lihat-kelas` lolos (pratinjau, progres tidak dicatat).
 *  - PESERTA : aturan enrollment yang sudah ada berlaku apa adanya.
 *  - DITOLAK : admin/instruktur AKTIF yang ditolak Gate dan tidak punya enrollment (jalur menjawab 403).
 */
class AksesKelasTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bangunDuniaKelas();
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> pelaku, kursus, hasil */
    public static function tiga(): array
    {
        $staf = AksesKelas::STAF;
        $peserta = AksesKelas::PESERTA;
        $ditolak = AksesKelas::DITOLAK;

        return [
            // Tamu jatuh ke jalur peserta (semua jalur isi kelas sudah di balik `auth`; jalur peserta menolaknya sendiri).
            'tamu pada kursus draf' => ['tamu', 'draf', $peserta],
            'tamu pada kursus tayang' => ['tamu', 'tayang', $peserta],
            'peserta tak terdaftar pada kursus draf' => ['peserta_tak_terdaftar', 'draf', $peserta],
            'peserta terdaftar pada kursus draf' => ['peserta_terdaftar', 'draf', $peserta],
            'peserta terdaftar pada kursus tayang' => ['peserta_terdaftar', 'tayang', $peserta],
            'peserta kedaluwarsa pada kursus draf' => ['peserta_kedaluwarsa', 'draf', $peserta],
            'pemilik pada kursus draf miliknya' => ['pemilik', 'draf', $staf],
            'pemilik pada kursus tayang miliknya' => ['pemilik', 'tayang', $staf],
            'instruktur lain pada kursus draf' => ['instruktur_lain', 'draf', $ditolak],
            'instruktur lain pada kursus draf milik mantan pemilik' => ['instruktur_lain', 'draf_mantan', $ditolak],
            'instruktur lain pada kursus tayang' => ['instruktur_lain', 'tayang', $staf],
            // Usulan N24: instruktur lain yang terdaftar belajar sebagai peserta di kursus draf; di kursus tayang tetap pratinjau staf.
            'instruktur lain terdaftar pada kursus draf' => ['instruktur_lain_terdaftar', 'draf', $peserta],
            'instruktur lain terdaftar pada kursus tayang' => ['instruktur_lain_terdaftar', 'tayang', $staf],
            'mantan pemilik pada kursus draf miliknya dulu' => ['mantan_pemilik', 'draf_mantan', $peserta],
            'admin pada kursus draf' => ['admin', 'draf', $staf],
            'admin pada kursus tayang' => ['admin', 'tayang', $staf],
            'admin pada kursus draf milik mantan pemilik' => ['admin', 'draf_mantan', $staf],
            // Akun nonaktif tidak memegang peran: bukan staf, jatuh ke jalur peserta (dan middleware sudah menolaknya lebih dulu).
            'admin nonaktif pada kursus draf' => ['admin_nonaktif', 'draf', $peserta],
            'pemilik nonaktif pada kursus draf miliknya' => ['pemilik_nonaktif', 'draf_nonaktif', $peserta],
        ];
    }

    #[DataProvider('tiga')]
    public function test_tiga_arah(string $pelaku, string $kunciKursus, string $harapan): void
    {
        $this->assertSame($harapan, AksesKelas::untuk($this->pelaku[$pelaku], $this->dunia[$kunciKursus]['kursus']), "{$pelaku} pada kursus {$kunciKursus}");
    }

    public function test_enrollment_dibatalkan_tidak_menyelamatkan_instruktur_lain_dari_kursus_draf(): void
    {
        $b = $this->pelaku['instruktur_lain'];
        $draf = $this->dunia['draf']['kursus'];
        $enrollment = $this->enroll($b, $draf, 'cancelled');

        $this->assertSame(AksesKelas::DITOLAK, AksesKelas::untuk($b, $draf));

        $enrollment->forceFill(['status' => 'active'])->save();
        $this->assertSame(AksesKelas::PESERTA, AksesKelas::untuk($b, $draf));

        $enrollment->forceFill(['status' => 'completed'])->save();
        $this->assertSame(AksesKelas::PESERTA, AksesKelas::untuk($b, $draf));
    }

    public function test_enrollment_kedaluwarsa_jatuh_ke_jalur_peserta_bukan_dianggap_penyusup(): void
    {
        $b = $this->pelaku['instruktur_lain'];
        $draf = $this->dunia['draf']['kursus'];
        $this->enroll($b, $draf)->forceFill(['expires_at' => now()->subDay()])->save();

        $this->assertSame(AksesKelas::PESERTA, AksesKelas::untuk($b, $draf));

        // Jalur peserta yang sudah ada menolak enrollment yang habis masa aksesnya (dokumen non-pratinjau: 403; tanpa isi).
        $this->bukaKelas($b, route('lesson.document', $this->dunia['draf']['dokumen']))->assertForbidden();
    }

    public function test_admin_tetap_staf_walau_punya_enrollment_dibatalkan(): void
    {
        $admin = $this->pelaku['admin'];
        $draf = $this->dunia['draf']['kursus'];
        $this->enroll($admin, $draf, 'cancelled');

        $this->assertSame(AksesKelas::STAF, AksesKelas::untuk($admin, $draf));
    }

    public function test_enrollment_di_kursus_lain_tidak_menyelamatkan(): void
    {
        $b = $this->pelaku['instruktur_lain'];

        $this->enroll($b, $this->dunia['tayang']['kursus']);

        $this->assertSame(AksesKelas::DITOLAK, AksesKelas::untuk($b, $this->dunia['draf']['kursus']));
        $this->assertSame(AksesKelas::STAF, AksesKelas::untuk($b, $this->dunia['tayang']['kursus']));
    }

    public function test_kursus_yang_berubah_status_mengubah_hasil_pada_pemanggilan_berikutnya(): void
    {
        $b = $this->pelaku['instruktur_lain'];
        $kursus = Course::findOrFail($this->dunia['tayang']['kursus']->id);

        $this->assertSame(AksesKelas::STAF, AksesKelas::untuk($b, $kursus));

        $kursus->forceFill(['status' => 'draft'])->save();
        $this->assertSame(AksesKelas::DITOLAK, AksesKelas::untuk($b, $kursus));

        $kursus->forceFill(['status' => 'published'])->save();
        $this->assertSame(AksesKelas::STAF, AksesKelas::untuk($b, $kursus));
    }

    /** @return array<string, array{0: string, 1: string, 2: int}> pelaku, kursus, jumlah kueri tabel enrollments */
    public static function biayaKueri(): array
    {
        return [
            // Peserta dan staf yang lolos Gate tidak menambah kueri enrollment; hanya staf yang DITOLAK Gate membayar satu kueri `exists`.
            'peserta terdaftar' => ['peserta_terdaftar', 'draf', 0],
            'peserta tak terdaftar' => ['peserta_tak_terdaftar', 'draf', 0],
            'tamu' => ['tamu', 'draf', 0],
            'pemilik' => ['pemilik', 'draf', 0],
            'admin' => ['admin', 'draf', 0],
            'instruktur lain pada kursus tayang' => ['instruktur_lain', 'tayang', 0],
            'instruktur lain pada kursus draf' => ['instruktur_lain', 'draf', 1],
            'instruktur lain terdaftar pada kursus draf' => ['instruktur_lain_terdaftar', 'draf', 1],
        ];
    }

    #[DataProvider('biayaKueri')]
    public function test_biaya_kueri_enrollment(string $pelaku, string $kunciKursus, int $jumlah): void
    {
        $user = $this->pelaku[$pelaku];
        $kursus = $this->dunia[$kunciKursus]['kursus'];
        $user?->load('roles');

        DB::flushQueryLog();
        DB::enableQueryLog();
        AksesKelas::untuk($user, $kursus);
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount($jumlah, array_filter($log, fn ($q) => str_contains($q['query'], 'from `enrollments`') || str_contains($q['query'], 'from "enrollments"')), "{$pelaku}: kueri enrollments");
    }

    public function test_enrollment_milik_pengguna_lain_tidak_dihitung(): void
    {
        $b = $this->pelaku['instruktur_lain'];
        $draf = $this->dunia['draf']['kursus'];

        $this->assertTrue(Enrollment::where('course_id', $draf->id)->exists(), 'sudah ada enrollment peserta lain di kursus ini');
        $this->assertSame(AksesKelas::DITOLAK, AksesKelas::untuk($b, $draf));
    }
}
