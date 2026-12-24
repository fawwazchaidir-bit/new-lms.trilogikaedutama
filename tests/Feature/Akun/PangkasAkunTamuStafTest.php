<?php

namespace Tests\Feature\Akun;

use App\Models\Enrollment;
use App\Models\User;
use App\Services\PengelolaAkun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * L-13b (U4 dan U6, temuan tinjauan E-1): `users:prune-guest` adalah satu-satunya penghapus baris users yang tersisa. Akun tamu yang
 * kemudian dijadikan instruktur, admin, atau superadmin, atau yang memegang kursus, TIDAK boleh ikut terpangkas: FK cascade akan
 * menghapus kursus beserta enrollment dan transaksinya. Perubahan peran lewat panel Users tidak mengubah users.updated_at, jadi akun
 * semacam itu lolos filter "tidak pernah diubah" yang lama.
 */
class PangkasAkunTamuStafTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    private const KONFIRMASI = 'Hapus 1 akun di atas secara permanen?';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    /** Akun tamu berumur 60 hari yang tidak pernah diubah (updated_at = created_at), persis kandidat pangkas. */
    private function akunTamu(string $email): User
    {
        $akun = new User(['name' => 'Tamu', 'email' => $email, 'password' => bcrypt('x')]);
        $akun->created_via = 'guest_checkout';
        $akun->save();
        DB::table('users')->where('id', $akun->id)->update(['created_at' => now()->subDays(60), 'updated_at' => now()->subDays(60)]);

        return $akun->fresh();
    }

    /** Daftar kandidat yang dilaporkan dry-run (id). @return list<int> */
    private function kandidatDilaporkan(): array
    {
        Artisan::call('users:prune-guest');

        preg_match_all('/hapus akun #(\d+)/', Artisan::output(), $cocok);

        return array_map('intval', $cocok[1]);
    }

    public function test_tamu_murni_tanpa_peran_atau_hanya_peserta_tetap_kandidat(): void
    {
        $tanpaPeran = $this->akunTamu('tanpa-peran@example.test');
        $peserta = $this->akunTamu('peserta@example.test');
        $peserta->assignRole('student');

        $this->assertEqualsCanonicalizing([$tanpaPeran->id, $peserta->id], $this->kandidatDilaporkan());
    }

    public function test_tamu_yang_dijadikan_instruktur_pemilik_kursus_tidak_terpangkas_beserta_data_berantainya(): void
    {
        $tamu = $this->akunTamu('tamu-instruktur@example.test');
        $tamu->assignRole('instructor');
        $kursus = $this->makeCourse($tamu, ['title' => 'Kursus Mantan Tamu', 'slug' => 'kursus-mantan-tamu', 'status' => 'published']);
        $pembeli = $this->makeUser('student');
        $this->enroll($pembeli, $kursus);
        $this->tambahTransaksi($kursus, $pembeli, 'paid');

        $this->assertSame([], $this->kandidatDilaporkan(), 'tidak masuk daftar dry-run');

        $sebelum = $this->hitungBaris();
        $this->artisan('users:prune-guest', ['--force' => true])->expectsOutputToContain('Tidak ada akun yang memenuhi syarat')->assertSuccessful();

        $this->assertSame($sebelum, $this->hitungBaris(), 'tidak ada baris yang hilang di tabel mana pun');
        $this->assertTrue(User::whereKey($tamu->id)->exists());
        $this->assertTrue($kursus->fresh()->exists);
        $this->assertSame(1, Enrollment::where('course_id', $kursus->id)->count());
    }

    public function test_tamu_yang_dijadikan_admin_atau_superadmin_tidak_terpangkas(): void
    {
        $admin = $this->akunTamu('tamu-admin@example.test');
        $admin->assignRole('admin');
        $superadmin = $this->akunTamu('tamu-superadmin@example.test');
        app(PengelolaAkun::class)->jadikanSuperadmin(null, $superadmin);

        $this->assertSame([], $this->kandidatDilaporkan());

        $this->artisan('users:prune-guest', ['--force' => true])->assertSuccessful();

        $this->assertTrue(User::whereKey($admin->id)->exists());
        $this->assertTrue(User::whereKey($superadmin->id)->exists());
    }

    public function test_tamu_pemegang_kursus_tanpa_peran_instruktur_lagi_tetap_tidak_terpangkas(): void
    {
        // Mantan instruktur yang perannya diturunkan menjadi peserta tetap memegang kursusnya (courses.instructor_id).
        $tamu = $this->akunTamu('mantan-instruktur@example.test');
        $tamu->assignRole('student');
        $kursus = $this->makeCourse($tamu, ['title' => 'Kursus Yatim', 'slug' => 'kursus-yatim', 'status' => 'draft']);

        $this->assertSame([], $this->kandidatDilaporkan());

        $this->artisan('users:prune-guest', ['--force' => true])->assertSuccessful();

        $this->assertTrue(User::whereKey($tamu->id)->exists());
        $this->assertTrue($kursus->fresh()->exists);
    }

    public function test_tamu_nonaktif_tidak_terpangkas(): void
    {
        $tamu = $this->akunTamu('tamu-nonaktif@example.test');
        DB::table('users')->where('id', $tamu->id)->update(['deactivated_at' => now()->subDays(50), 'deactivated_by' => null]);

        $this->assertSame([], $this->kandidatDilaporkan());

        $this->artisan('users:prune-guest', ['--force' => true])->assertSuccessful();

        $this->assertTrue(User::whereKey($tamu->id)->exists());
    }

    public function test_akun_yang_dijadikan_instruktur_di_antara_laporan_dan_konfirmasi_dilewati_saat_menghapus(): void
    {
        // Syarat dievaluasi ULANG saat menghapus: akun yang lolos laporan tetapi di antara laporan dan penghapusan diberi peran
        // staf dan kursus (mis. admin sedang bekerja di panel) tidak boleh terhapus. Perubahan disisipkan tepat sebelum kueri
        // kandidat KEDUA (fase menghapus) dijalankan.
        $tamu = $this->akunTamu('berubah-di-tengah@example.test');
        $kursus = $this->makeCourse($this->makeUser('admin'), ['title' => 'Kursus Sisipan', 'slug' => 'kursus-sisipan', 'status' => 'draft']);
        $kali = 0;

        DB::beforeExecuting(function (string $sql) use (&$kali, $tamu, $kursus) {
            if (str_contains($sql, 'from `users`') && str_contains($sql, '`created_via`') && ++$kali === 2) {
                $peran = DB::table('roles')->where('name', 'instructor')->value('id');
                DB::table('model_has_roles')->insert(['role_id' => $peran, 'model_type' => User::class, 'model_id' => $tamu->id]);
                DB::table('courses')->where('id', $kursus->id)->update(['instructor_id' => $tamu->id]);
            }
        });

        $this->artisan('users:prune-guest', ['--force' => true])
            ->expectsConfirmation(self::KONFIRMASI, 'yes')
            ->expectsOutputToContain('0 akun dihapus')
            ->assertSuccessful();

        $this->assertSame(2, $kali, 'kueri kandidat dijalankan dua kali: laporan dan saat menghapus');
        $this->assertTrue(User::whereKey($tamu->id)->exists());
        $this->assertTrue($kursus->fresh()->exists);
    }
}
