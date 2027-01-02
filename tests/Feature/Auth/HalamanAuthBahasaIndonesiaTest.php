<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Permintaan pemilik (2 Januari 2027): halaman verifikasi email dan teks bawaan framework yang masih Inggris diindonesiakan lewat
 * lang/id.json (tanpa menerbitkan views/vendor): halaman /verify-email, email VerifyEmail bawaan Laravel, dan halaman galat
 * (401, 402, 403, 404, 419, 429, 500, 503). Judul tab login dan daftar memakai "Masuk" dan "Daftar".
 * Yang SENGAJA tidak diubah: istilah "Password" di halaman masuk, daftar, profil, dan email (keputusan pemilik; menyentuh email L-8).
 */
class HalamanAuthBahasaIndonesiaTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private const KUNCI_BARU = [
        'Unauthorized' => 'Tidak Diizinkan',
        'Payment Required' => 'Pembayaran Diperlukan',
        'Forbidden' => 'Akses Ditolak',
        'This action is unauthorized.' => 'Anda tidak berwenang melakukan tindakan ini.',
        'Not Found' => 'Halaman Tidak Ditemukan',
        'Page Expired' => 'Halaman Kedaluwarsa',
        'Too Many Requests' => 'Terlalu Banyak Permintaan',
        'Server Error' => 'Terjadi Gangguan pada Server',
        'Service Unavailable' => 'Layanan Sedang Tidak Tersedia',
        'Invalid signature.' => 'Tautan tidak valid atau sudah kedaluwarsa.',
        'User does not have the right roles.' => 'Anda tidak memiliki peran yang diperlukan untuk membuka halaman ini.',
        'User does not have the right permissions.' => 'Anda tidak memiliki izin yang diperlukan untuk melakukan tindakan ini.',
        'User does not have any of the necessary access rights.' => 'Anda tidak memiliki hak akses yang diperlukan.',
        'User is not logged in.' => 'Anda belum masuk. Silakan masuk terlebih dahulu.',
        'Log Out' => 'Keluar',
        'Resend Verification Email' => 'Kirim Ulang Verifikasi',
        'Verify Email Address' => 'Verifikasi Alamat Email',
        'Please click the button below to verify your email address.' => 'Silakan klik tombol di bawah ini untuk memverifikasi alamat email Anda.',
        'If you did not create an account, no further action is required.' => 'Jika Anda tidak merasa membuat akun, abaikan saja email ini.',
    ];

    public function test_kunci_baru_di_lang_id_json_diterjemahkan_dan_bahasa_aplikasi_id(): void
    {
        $this->assertSame('id', app()->getLocale());

        foreach (self::KUNCI_BARU as $inggris => $indonesia) {
            $this->assertSame($indonesia, __($inggris), "Terjemahan \"$inggris\".");
        }
    }

    public function test_halaman_verifikasi_email_berbahasa_indonesia(): void
    {
        $pengguna = User::factory()->unverified()->create();

        $html = $this->actingAs($pengguna)->withSession(['status' => 'verification-link-sent'])->get('/verify-email')->assertOk()->getContent();
        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($html));

        foreach (['Terima kasih sudah mendaftar!', 'Tautan verifikasi baru sudah dikirim', 'Kirim Ulang Verifikasi', 'Keluar'] as $indonesia) {
            $this->assertStringContainsString($indonesia, $teks, "Halaman verifikasi email memuat \"$indonesia\".");
        }
        foreach (['Thanks for signing up', 'A new verification link', 'Resend Verification Email', 'Log Out'] as $inggris) {
            $this->assertStringNotContainsString($inggris, $teks, "Halaman verifikasi email tidak lagi memuat \"$inggris\".");
        }
    }

    public function test_email_verifikasi_bawaan_laravel_berbahasa_indonesia(): void
    {
        $pengguna = User::factory()->unverified()->create();

        $surat = (new VerifyEmail)->toMail($pengguna);
        $teks = $surat->subject.' '.implode(' ', $surat->introLines).' '.$surat->actionText.' '.implode(' ', $surat->outroLines);

        $this->assertSame('Verifikasi Alamat Email', $surat->subject);
        $this->assertStringContainsString('Silakan klik tombol di bawah ini', $teks);
        $this->assertStringContainsString('abaikan saja email ini', $teks);
        foreach (['Verify Email Address', 'Please click the button', 'no further action is required'] as $inggris) {
            $this->assertStringNotContainsString($inggris, $teks, "Email verifikasi tidak lagi memuat \"$inggris\".");
        }
    }

    public function test_halaman_tidak_ditemukan_404_berbahasa_indonesia(): void
    {
        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($this->get('/halaman-yang-tidak-ada-'.uniqid())->assertNotFound()->getContent()));

        $this->assertStringContainsString('Halaman Tidak Ditemukan', $teks);
        $this->assertStringNotContainsString('Not Found', $teks);
    }

    public function test_halaman_akses_ditolak_403_berbahasa_indonesia(): void
    {
        // Peserta membuka dasbor admin: otorisasi menolak tanpa pesan sendiri, sehingga pesan bawaan "This action is unauthorized." tampil.
        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($this->actingAs($this->makeUser('student'))->get('/admin/dashboard')->assertForbidden()->getContent()));

        $this->assertStringContainsString('Anda tidak berwenang melakukan tindakan ini.', $teks);
        $this->assertStringNotContainsString('This action is unauthorized', $teks);
    }

    public function test_tautan_verifikasi_tanpa_tanda_tangan_dan_instruktur_di_rute_admin_memakai_pesan_indonesia(): void
    {
        $pengguna = User::factory()->unverified()->create();
        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($this->actingAs($pengguna)->get('/verify-email/'.$pengguna->id.'/'.sha1($pengguna->email))->assertForbidden()->getContent()));
        $this->assertStringContainsString('Tautan tidak valid atau sudah kedaluwarsa.', $teks);
        $this->assertStringNotContainsString('Invalid signature', $teks);

        // Instruktur membuka rute khusus admin (middleware role:admin dari Spatie).
        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($this->actingAs($this->makeUser('instructor'))->get(route('admin.promo-codes.index'))->assertForbidden()->getContent()));
        $this->assertStringContainsString('Anda tidak memiliki peran yang diperlukan untuk membuka halaman ini.', $teks);
        $this->assertStringNotContainsString('User does not have', $teks);
    }

    public function test_halaman_kedaluwarsa_419_berbahasa_indonesia(): void
    {
        // CSRF dimatikan saat PHPUnit: nyalakan lagi agar 419 yang sebenarnya terjadi (cara yang sama dengan SecurityHeadersTest).
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $respons = $this->post('/login', ['email' => 'a@contoh.test', 'password' => 'x']);
        $this->assertSame(419, $respons->getStatusCode());
        $teks = (string) preg_replace('/\s+/u', ' ', strip_tags($respons->getContent()));

        $this->assertStringContainsString('Halaman Kedaluwarsa', $teks);
        $this->assertStringNotContainsString('Page Expired', $teks);
    }

    public function test_judul_tab_login_dan_daftar_berbahasa_indonesia_dan_gambar_latar_dekoratif(): void
    {
        $login = $this->get('/login')->assertOk()->getContent();
        $daftar = $this->get('/register')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<title>Masuk - #', $login);
        $this->assertMatchesRegularExpression('#<title>Daftar - #', $daftar);
        foreach (['login' => $login, 'daftar' => $daftar] as $nama => $html) {
            $this->assertStringNotContainsString('alt="Background"', $html, "$nama: gambar latar dekoratif tanpa alt berbahasa Inggris.");
            $this->assertStringNotContainsString('<title>Login', $html);
            $this->assertStringNotContainsString('<title>Register', $html);
        }
    }

    public function test_istilah_password_di_halaman_masuk_sengaja_tidak_diubah(): void
    {
        // Penyeragaman "Password" menjadi "Kata Sandi" menyentuh email L-8 dan menunggu keputusan pemilik; label masuk dan email harus berubah bersama.
        $login = (string) file_get_contents(resource_path('views/auth/login.blade.php'));
        $this->assertStringContainsString('Lupa Password?', $login);
        $this->assertStringContainsString('Lupa Password?', (string) file_get_contents(resource_path('views/emails/reset-password.blade.php')));
    }
}
