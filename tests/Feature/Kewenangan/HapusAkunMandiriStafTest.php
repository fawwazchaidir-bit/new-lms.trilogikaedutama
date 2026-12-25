<?php

namespace Tests\Feature\Kewenangan;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * L-13a (usulan N4): hapus akun mandiri (DELETE /profile) adalah hapus permanen berantai. Terukur sebelum L-13a: instruktur yang
 * menghapus akunnya membuat semua kursus miliknya ikut terhapus (courses.instructor_id cascade), sehingga jalan ini menembus
 * larangan "instruktur tidak bisa menghapus kursus". Admin, instruktur, dan pemilik kursus ditolak (403) SEBELUM validasi kata
 * sandi dan tanpa efek samping.
 *
 * L-13b (keputusan U4, usulan N12): hapus permanen tidak ada lagi untuk SIAPA PUN. Empat tes untuk peserta dan pengguna tanpa peran
 * di bawah SENGAJA diubah (sebelumnya mengunci "peserta tetap bisa menghapus akunnya sampai L-13b"): kini 403 untuk semua peran,
 * dan baris users, transaksi, enrollment, serta sertifikat tetap. Empat tes untuk staf dan pemilik kursus tidak berubah.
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

    public function test_peserta_ditolak_menghapus_akunnya_sendiri(): void
    {
        $this->enroll($this->peserta, $this->kursus);
        $this->tambahTransaksi($this->kursus, $this->peserta, 'paid');
        $this->tambahSertifikat($this->kursus, $this->peserta);
        $sebelum = $this->hitungBaris();

        $this->hapusAkun($this->peserta)->assertForbidden();

        $this->assertTrue(User::whereKey($this->peserta->id)->exists());
        $this->assertSame($sebelum, $this->hitungBaris(), 'transaksi, enrollment, dan sertifikat peserta tidak ikut terhapus');
    }

    public function test_pengguna_tanpa_peran_ditolak_untuk_kata_sandi_salah_maupun_benar(): void
    {
        $tanpaPeran = User::factory()->create();

        // Kata sandi salah: 403 (bukan galat validasi); kata sandi benar: 403 juga. Akunnya tetap ada.
        $this->hapusAkun($tanpaPeran, 'salah')->assertForbidden();
        $this->assertTrue(User::whereKey($tanpaPeran->id)->exists());

        $this->hapusAkun($tanpaPeran)->assertForbidden();
        $this->assertTrue(User::whereKey($tanpaPeran->id)->exists());
    }

    public function test_peserta_bukan_pemilik_kursus_dan_peserta_yang_pernah_membeli_juga_ditolak(): void
    {
        // Peserta dengan enrollment tidak memiliki kursus mana pun; tetap ditolak (hapus permanen tidak ada untuk siapa pun).
        $this->enroll($this->peserta, $this->kursus);

        $this->hapusAkun($this->peserta)->assertForbidden();

        $this->assertTrue(User::whereKey($this->peserta->id)->exists());
        $this->assertTrue(Course::whereKey($this->kursus->id)->exists(), 'kursus tidak ikut terhapus');
        $this->assertSame(1, $this->kursus->enrollments()->count(), 'enrollment tetap');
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

    public function test_halaman_profil_peserta_dan_pengguna_tanpa_peran_tidak_menampilkan_tombol_hapus_akun(): void
    {
        // L-13b: tombol dan modal hapus akun hilang untuk semua peran; yang tampil kartu penjelasan dan tautan Pusat Bantuan.
        foreach ([$this->peserta, User::factory()->create()] as $pengguna) {
            $this->bertindakSebagai($pengguna)->get('/profile')->assertOk()
                ->assertDontSee('Hapus Akun Saya')
                ->assertDontSee('Hapus Akun Permanen')
                ->assertDontSee('HAPUS AKUN')
                ->assertDontSeeHtml('showDeleteModal')
                ->assertSeeHtml('data-profil-akun-staf')
                ->assertSee('Akun ini tidak dapat dihapus sendiri. Hubungi admin')
                ->assertSee(route('help-center.index'));
        }
    }
}
