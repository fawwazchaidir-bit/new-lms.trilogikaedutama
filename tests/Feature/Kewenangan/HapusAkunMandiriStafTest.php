<?php

namespace Tests\Feature\Kewenangan;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * L-13a (usulan N4): hapus akun mandiri (DELETE /profile) adalah hapus permanen berantai. Terukur sebelum L-13a: instruktur yang
 * menghapus akunnya membuat semua kursus miliknya ikut terhapus (courses.instructor_id cascade), sehingga jalan ini menembus
 * larangan "instruktur tidak bisa menghapus kursus". Admin, instruktur, dan pemilik kursus kini ditolak (403) SEBELUM validasi kata
 * sandi dan tanpa efek samping. Peserta tidak berubah sampai L-13b mengganti hapus permanen dengan Nonaktifkan (keputusan U4);
 * ProfileTest lama (pengguna tanpa peran) tetap lulus tanpa diubah.
 */
class HapusAkunMandiriStafTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAktor();
    }

    private function hapusAkun(User $pengguna, string $kataSandi = 'password')
    {
        return $this->bertindakSebagai($pengguna)->delete('/profile', ['password' => $kataSandi]);
    }

    public function test_instruktur_pemilik_kursus_ditolak_dan_kursusnya_tidak_hilang(): void
    {
        $sebelum = $this->hitungBaris();

        $this->hapusAkun($this->pemilik)->assertForbidden();

        $this->assertTrue(User::whereKey($this->pemilik->id)->exists());
        $this->assertTrue(Course::whereKey($this->kursus->id)->exists());
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public function test_instruktur_tanpa_kursus_dan_admin_juga_ditolak(): void
    {
        foreach ([$this->lain, $this->admin] as $pengguna) {
            $this->hapusAkun($pengguna)->assertForbidden();
            $this->assertTrue(User::whereKey($pengguna->id)->exists());
        }
    }

    public function test_mantan_instruktur_yang_masih_tercatat_pemilik_kursus_ditolak(): void
    {
        $this->gantiPeran($this->pemilik, 'student');

        $this->hapusAkun($this->pemilik->fresh())->assertForbidden();

        $this->assertTrue(Course::whereKey($this->kursus->id)->exists());
    }

    public function test_penolakan_terjadi_sebelum_validasi_kata_sandi(): void
    {
        // Kata sandi salah dan kosong: tetap 403 (bukan galat validasi), jadi tidak ada informasi kata sandi yang bocor ke staf.
        $this->hapusAkun($this->admin, 'salah-total')->assertForbidden();
        $this->hapusAkun($this->pemilik, '')->assertForbidden();
    }

    public function test_peserta_tetap_bisa_menghapus_akunnya_sendiri_sampai_l13b(): void
    {
        $this->hapusAkun($this->peserta)->assertRedirect('/');

        $this->assertFalse(User::whereKey($this->peserta->id)->exists());
    }

    public function test_pengguna_tanpa_peran_tetap_bisa_dan_kata_sandi_salah_tetap_galat_validasi(): void
    {
        $tanpaPeran = User::factory()->create();

        $this->hapusAkun($tanpaPeran, 'salah')->assertSessionHasErrorsIn('userDeletion', 'password');
        $this->assertTrue(User::whereKey($tanpaPeran->id)->exists());

        $this->hapusAkun($tanpaPeran)->assertRedirect('/');
        $this->assertFalse(User::whereKey($tanpaPeran->id)->exists());
    }

    public function test_peserta_bukan_pemilik_kursus_dan_peserta_yang_pernah_membeli_tidak_terpengaruh(): void
    {
        // Peserta dengan enrollment tidak memiliki kursus mana pun: jalur N4 hanya menyentuh staf dan pemilik kursus.
        $this->enroll($this->peserta, $this->kursus);

        $this->hapusAkun($this->peserta)->assertRedirect('/');
        $this->assertTrue(Course::whereKey($this->kursus->id)->exists(), 'kursus tidak ikut terhapus');
    }

    public function test_halaman_profil_staf_dan_pemilik_kursus_tidak_menampilkan_tombol_hapus_akun(): void
    {
        // Tampilan mengikuti Gate yang sama dengan server: tombol dan modal "Hapus Akun" yang pasti berakhir 403 tidak dirender.
        // Pemeriksaan server (tes di atas) tetap yang menentukan.
        $mantanPemilik = $this->makeUser('student');
        $this->kursus->forceFill(['instructor_id' => $mantanPemilik->id])->save();

        foreach ([$this->admin, $this->pemilik, $this->lain, $mantanPemilik] as $pengguna) {
            $this->bertindakSebagai($pengguna)->get('/profile')->assertOk()
                ->assertDontSee('Hapus Akun Saya')
                ->assertDontSee('Hapus Akun Permanen')
                ->assertDontSee('HAPUS AKUN')
                ->assertDontSeeHtml('showDeleteModal')
                ->assertSeeHtml('data-profil-akun-staf')
                ->assertSee('Akun ini tidak dapat dihapus sendiri. Hubungi admin');
        }
    }

    public function test_halaman_profil_peserta_dan_pengguna_tanpa_peran_tetap_menampilkan_tombol_hapus_akun(): void
    {
        foreach ([$this->peserta, User::factory()->create()] as $pengguna) {
            $this->bertindakSebagai($pengguna)->get('/profile')->assertOk()
                ->assertSee('Hapus Akun Saya')
                ->assertSee('Hapus Akun Permanen')
                ->assertDontSeeHtml('data-profil-akun-staf');
        }
    }
}
