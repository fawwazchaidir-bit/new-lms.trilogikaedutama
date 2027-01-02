<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Permintaan pemilik (2 Januari 2027): satu istilah, "Kata Sandi", di halaman masuk, daftar, profil, formulir akun admin, dan email.
 * "Password" tetap dipakai di kode (nama kolom, name="password", rute, kelas). Label "Lupa Kata Sandi?" dikutip persis di email
 * (reset akun baru dan konfirmasi FMS), jadi label halaman masuk dan kutipan email harus selalu sama.
 */
class KataSandiIstilahTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private function teks(string $html): string
    {
        return (string) preg_replace('/\s+/u', ' ', strip_tags($html));
    }

    public function test_halaman_masuk_memakai_kata_sandi(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('placeholder="Kata Sandi"', $html);
        $this->assertStringContainsString('Lupa Kata Sandi?', $this->teks($html));
        foreach (['placeholder="Password"', 'Lupa Password'] as $lama) {
            $this->assertStringNotContainsString($lama, $html, "Halaman masuk tidak lagi memuat \"$lama\".");
        }
    }

    public function test_halaman_daftar_memakai_kata_sandi(): void
    {
        $html = $this->get('/register')->assertOk()->getContent();

        $this->assertStringContainsString('placeholder="Kata Sandi"', $html);
        $this->assertStringContainsString('placeholder="Konfirmasi Kata Sandi"', $html);
        foreach (['placeholder="Password"', 'placeholder="Konfirmasi Password"'] as $lama) {
            $this->assertStringNotContainsString($lama, $html, "Halaman daftar tidak lagi memuat \"$lama\".");
        }
    }

    public function test_halaman_profil_memakai_kata_sandi(): void
    {
        $teks = $this->teks($this->actingAs($this->makeUser('student'))->get(route('profile.edit'))->assertOk()->getContent());

        foreach (['Ubah Kata Sandi', 'Kata Sandi Lama', 'Kata Sandi Baru', 'Konfirmasi Kata Sandi'] as $baru) {
            $this->assertStringContainsString($baru, $teks, "Profil memuat \"$baru\".");
        }
        foreach (['Ubah Password', 'Password Lama', 'Password Baru', 'Konfirmasi Password'] as $lama) {
            $this->assertStringNotContainsString($lama, $teks, "Profil tidak lagi memuat \"$lama\".");
        }
    }

    public function test_label_lupa_kata_sandi_di_email_sama_persis_dengan_halaman_masuk(): void
    {
        $login = (string) file_get_contents(resource_path('views/auth/login.blade.php'));
        $this->assertSame(1, preg_match('/>\s*(Lupa [^<?]+\?)\s*</', $login, $cocok), 'Label tautan lupa kata sandi di halaman masuk.');
        $label = $cocok[1];
        $this->assertSame('Lupa Kata Sandi?', $label);

        foreach ([
            'emails/reset-password.blade.php' => 1,
            'emails/fms/pendaftaran-terkonfirmasi.blade.php' => 2,
            'emails/fms/pendaftaran-terkonfirmasi-teks.blade.php' => 2,
        ] as $berkas => $jumlah) {
            $isi = (string) file_get_contents(resource_path('views/'.$berkas));
            $this->assertSame($jumlah, substr_count($isi, $label), "$berkas mengutip \"$label\" sebanyak $jumlah kali.");
            $this->assertStringNotContainsString('Lupa Password', $isi, "$berkas tidak lagi mengutip label lama.");
        }
    }

    public function test_formulir_akun_admin_dan_sisa_view_tidak_memakai_label_password(): void
    {
        $admin = (string) file_get_contents(resource_path('views/livewire/admin/user-manager.blade.php'));
        $this->assertStringContainsString('Konfirmasi Kata Sandi', $admin);
        $this->assertDoesNotMatchRegularExpression('/>\s*Konfirmasi Password\s*</', $admin);

        // Label tampak di view peserta dan tamu: tidak ada "Password" sebagai teks label (kode seperti name="password" tetap).
        foreach (['auth/login.blade.php', 'auth/register.blade.php', 'profile/edit.blade.php'] as $berkas) {
            $isi = (string) preg_replace('/\{\{--.*?--\}\}|<!--.*?-->/s', '', (string) file_get_contents(resource_path('views/'.$berkas)));
            $this->assertDoesNotMatchRegularExpression('/>\s*[^<>{}]*\bPassword\b[^<>{}]*</', $isi, "$berkas: label tampak memuat \"Password\".");
            $this->assertDoesNotMatchRegularExpression('/placeholder="[^"]*Password[^"]*"/', $isi, "$berkas: placeholder memuat \"Password\".");
        }
    }

    public function test_bagian_yang_sengaja_tidak_diubah(): void
    {
        // Menu admin berbahasa Inggris dan pesan API ke FMS mengikuti paket terpisah (kontrak dengan sistem lain).
        $this->assertStringContainsString('Change Password', (string) file_get_contents(resource_path('views/components/admin/navbar.blade.php')));
        $this->assertStringContainsString('tautan atur password', (string) file_get_contents(app_path('Http/Controllers/Api/EnrollmentApiController.php')));
    }
}
