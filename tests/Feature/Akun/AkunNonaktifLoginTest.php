<?php

namespace Tests\Feature\Akun;

use App\Mail\LoginLinkMail;
use App\Models\LoginLink;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\MagicLinkService;
use App\Services\PengelolaAkun;
use App\Support\AkunNonaktif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * L-13b (instruksi 3.3 dan butir 5.4): akun nonaktif tidak bisa masuk lewat kata sandi, tautan masuk, maupun API/token, dan sesi yang
 * sedang berjalan diputus pada permintaan berikutnya (termasuk /livewire/update). Akun sudah dinonaktifkan; baris sessions, tautan masuk,
 * token API, dan token ingat-saya dicabut.
 */
class AkunNonaktifLoginTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
        RateLimiter::clear('x');
        Mail::fake();
        Notification::fake();
        config(['services.api_auth.allow_get' => true]);
    }

    private function masuk(string $email, string $sandi = 'password', bool $ingat = false)
    {
        return $this->from('/login')->post('/login', ['email' => $email, 'password' => $sandi] + ($ingat ? ['remember' => 'on'] : []));
    }

    /** Sesi berjalan ala peramban: id pengguna tersimpan di sesi, dimuat dari basis data di permintaan berikutnya. */
    private function denganSesi(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withSession([Auth::guard('web')->getName() => $user->getKey()]);
    }

    // ------------------------------------------------------------------ kata sandi

    public function test_akun_nonaktif_dengan_kata_sandi_benar_tidak_masuk_dan_mendapat_pesan_khusus(): void
    {
        $this->nonaktifkanLangsung($this->peserta);
        $sebelum = $this->peserta->fresh();

        $this->masuk($this->peserta->email)->assertSessionHasErrors(['email' => 'Akun Anda dinonaktifkan. Hubungi admin untuk mengaktifkannya kembali.']);

        $this->assertGuest();
        $this->assertSame($sebelum->remember_token, $this->peserta->fresh()->remember_token, 'baris pengguna tidak disentuh');
        $this->assertEquals($sebelum->updated_at, $this->peserta->fresh()->updated_at);
    }

    public function test_pesan_khusus_hanya_bila_kata_sandi_benar_selain_itu_pesan_umum_yang_sama_dengan_akun_aktif(): void
    {
        $this->nonaktifkanLangsung($this->peserta);

        $umum = 'Email atau kata sandi tidak sesuai.';

        $this->masuk($this->peserta->email, 'salah-total')->assertSessionHasErrors(['email' => $umum]);
        $this->assertGuest();

        $this->masuk('tidak.ada@example.test')->assertSessionHasErrors(['email' => $umum]);
        $this->assertGuest();

        // Akun aktif dengan kata sandi salah: pesan identik (status akun tidak bocor kepada yang tidak punya kata sandi).
        $this->masuk($this->tanpaPeran->email, 'salah-total')->assertSessionHasErrors(['email' => $umum]);
    }

    public function test_admin_dan_superadmin_nonaktif_juga_tidak_masuk_dan_ingat_saya_tidak_menanam_cookie(): void
    {
        foreach ([$this->adminNonaktif, $this->superadminNonaktif] as $akun) {
            $respons = $this->masuk($akun->email, 'password', ingat: true);

            $respons->assertSessionHasErrors('email');
            $this->assertGuest();
            $this->assertNull($respons->getCookie(Auth::guard('web')->getRecallerName()), 'tidak ada cookie ingat-saya');
        }
    }

    public function test_akun_aktif_tetap_bisa_masuk_dan_aktifkan_kembali_memulihkan_login(): void
    {
        $this->masuk($this->peserta->email)->assertRedirect();
        $this->assertAuthenticatedAs($this->peserta);
        Auth::guard('web')->logout();

        app(PengelolaAkun::class)->nonaktifkan($this->admin, $this->peserta);
        $this->masuk($this->peserta->email)->assertSessionHasErrors('email');
        $this->assertGuest();

        app(PengelolaAkun::class)->aktifkan($this->admin, $this->peserta);
        $this->app['auth']->forgetGuards();
        $this->masuk($this->peserta->email)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->peserta);
    }

    public function test_pesan_login_selalu_satu_pemeriksaan_kata_sandi_dan_tidak_melempar_untuk_masukan_aneh(): void
    {
        $this->nonaktifkanLangsung($this->peserta);

        $this->assertSame(trans('auth.nonaktif'), AkunNonaktif::pesanLogin(['email' => $this->peserta->email, 'password' => 'password']));
        $this->assertSame(trans('auth.failed'), AkunNonaktif::pesanLogin(['email' => $this->peserta->email, 'password' => 'salah']));
        $this->assertSame(trans('auth.failed'), AkunNonaktif::pesanLogin(['email' => 'x@example.test', 'password' => 'password']));
        $this->assertSame(trans('auth.failed'), AkunNonaktif::pesanLogin(['email' => ['a'], 'password' => null]));
        $this->assertSame(trans('auth.failed'), AkunNonaktif::pesanLogin([]));
    }

    // ------------------------------------------------------------------ tautan masuk (magic link)

    public function test_tautan_masuk_tidak_diterbitkan_untuk_akun_nonaktif_dan_responsnya_tetap_seragam(): void
    {
        $this->nonaktifkanLangsung($this->peserta);

        $nonaktif = $this->post('/login/link', ['email' => $this->peserta->email]);
        $aktif = $this->post('/login/link', ['email' => $this->tanpaPeran->email]);

        $nonaktif->assertSessionHas('login_link_status');
        $this->assertSame(session('login_link_status'), \App\Http\Controllers\MagicLinkController::GENERIC_MESSAGE);
        $aktif->assertSessionHas('login_link_status');
        $this->assertSame(0, LoginLink::where('user_id', $this->peserta->id)->count(), 'tidak ada tautan untuk akun nonaktif');
        $this->assertSame(1, LoginLink::where('user_id', $this->tanpaPeran->id)->count(), 'akun aktif tetap menerima tautan');
    }

    public function test_tautan_yang_diterbitkan_sebelum_dinonaktifkan_tidak_bisa_dipakai(): void
    {
        $token = app(MagicLinkService::class)->issue($this->peserta, null, '127.0.0.1');
        $this->nonaktifkanLangsung($this->peserta); // sengaja lewat basis data: tautan belum dibersihkan, pemeriksaan eligible yang menolak

        $this->get(route('login.link.consume', $token))->assertRedirect(route('login'));
        $this->post(route('login.link.confirm', $token))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_menonaktifkan_lewat_layanan_membersihkan_tautan_masuk_yang_belum_dipakai(): void
    {
        app(MagicLinkService::class)->issue($this->peserta, null, '127.0.0.1');
        $this->assertSame(1, LoginLink::where('user_id', $this->peserta->id)->count());

        app(PengelolaAkun::class)->nonaktifkan($this->admin, $this->peserta);

        $this->assertSame(0, LoginLink::where('user_id', $this->peserta->id)->count());
    }

    public function test_kelayakan_tautan_masuk_menolak_admin_instruktur_superadmin_dan_nonaktif(): void
    {
        $this->assertTrue(MagicLinkService::eligible($this->peserta));
        $this->assertTrue(MagicLinkService::eligible($this->tanpaPeran));
        $this->assertFalse(MagicLinkService::eligible($this->admin));
        $this->assertFalse(MagicLinkService::eligible($this->pemilik));
        $this->assertFalse(MagicLinkService::eligible($this->superadmin));
        $this->assertFalse(MagicLinkService::eligible($this->adminNonaktif));
        $this->assertFalse(MagicLinkService::eligible($this->nonaktifkanLangsung($this->peserta)));
    }

    // ------------------------------------------------------------------ API dan token

    public function test_login_api_admin_dan_superadmin_nonaktif_401_dengan_pesan_generik_yang_sama(): void
    {
        $generik = $this->postJson('/api/v1/auth', ['email' => 'tidak.ada@example.test', 'password' => 'password'])->assertStatus(401);

        foreach ([$this->adminNonaktif, $this->superadminNonaktif] as $akun) {
            $r = $this->postJson('/api/v1/auth', ['email' => $akun->email, 'password' => 'password'])->assertStatus(401);
            $this->assertSame($generik->json(), $r->json(), 'tidak membocorkan status nonaktif');
        }

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_token_api_akun_nonaktif_ditolak_dan_dicabut_saat_dinonaktifkan(): void
    {
        Route::middleware('auth:sanctum')->get('/api/uji-token-l13b', fn () => response()->json(['id' => auth()->id()]));

        $token = $this->adminLain->createToken('uji')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/uji-token-l13b')->assertOk()->assertJson(['id' => $this->adminLain->id]);

        // (1) Dinonaktifkan lewat layanan: token dicabut (baris tabel dihapus).
        app(PengelolaAkun::class)->nonaktifkan($this->superadmin, $this->adminLain);
        $this->assertSame(0, $this->adminLain->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/uji-token-l13b')->assertUnauthorized();
    }

    public function test_token_yang_lolos_pencabutan_tetap_ditolak_panggilan_balik_sanctum(): void
    {
        Route::middleware('auth:sanctum')->get('/api/uji-token-l13b', fn () => response()->json(['id' => auth()->id()]));

        $token = $this->adminLain->createToken('uji')->plainTextToken;
        $this->nonaktifkanLangsung($this->adminLain); // token TIDAK dicabut (keadaan menyimpang): lapisan kedua yang menolak

        $this->assertSame(1, $this->adminLain->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/uji-token-l13b')->assertUnauthorized();

        // Aktifkan kembali: token yang sama berlaku lagi (hanya dicabut bila dinonaktifkan lewat layanan).
        DB::table('users')->where('id', $this->adminLain->id)->update(['deactivated_at' => null]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/uji-token-l13b')->assertOk();
    }

    // ------------------------------------------------------------------ sesi yang sedang berjalan

    public function test_sesi_berjalan_diputus_pada_permintaan_berikutnya_dan_dialihkan_ke_halaman_masuk(): void
    {
        $this->denganSesi($this->peserta)->get('/dashboard')->assertOk();

        $this->nonaktifkanLangsung($this->peserta);

        $this->denganSesi($this->peserta)->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Akun Anda dinonaktifkan. Hubungi admin untuk mengaktifkannya kembali.']);
        $this->assertGuest();
    }

    public function test_sesi_admin_nonaktif_diputus_dari_halaman_admin_bukan_403(): void
    {
        $this->denganSesi($this->superadmin)->get(route('admin.users.index'))->assertOk();

        $this->nonaktifkanLangsung($this->superadmin);

        $this->denganSesi($this->superadmin)->get(route('admin.users.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_permintaan_livewire_dari_sesi_nonaktif_dijawab_efek_redirect_ke_halaman_masuk_dengan_pesan(): void
    {
        $snapshot = $this->snapshotDariHalaman($this->superadmin, 'admin.users.index', [], 'admin.user-manager');
        $this->nonaktifkanLangsung($this->admin);
        $badan = ['_token' => 'x', 'components' => [['snapshot' => $snapshot, 'updates' => (object) [], 'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]]]]];

        // livewire.js (Accept text/html) maupun klien JSON: jawaban Livewire yang sah berisi efek redirect, snapshot dikembalikan apa adanya
        // dan tidak ada data server lain. Tidak ada 302 (fetch akan menghabiskan pesan sekali-baca dan livewire.js membaca HTML sebagai JSON).
        foreach ([['Accept' => 'text/html'], ['Accept' => 'application/json']] as $header) {
            $this->flushSession();
            $respons = $this->bertindakSebagai($this->segarkan($this->admin))
                ->post('/livewire/update', $badan, ['X-Livewire' => 'true'] + $header)->assertOk();

            $this->assertSame(
                ['components' => [['snapshot' => $snapshot, 'effects' => ['redirect' => route('login')]]], 'assets' => []],
                $respons->json(),
            );
            $respons->assertSessionHasErrors(['email' => trans('auth.nonaktif')]);
            $this->assertGuest();
        }

        // Tanpa header Livewire (permintaan web biasa ke alamat yang sama): peramban dialihkan, klien JSON 401.
        $this->bertindakSebagai($this->segarkan($this->admin))->post('/livewire/update', $badan, ['Accept' => 'text/html'])->assertRedirect(route('login'));
        $this->bertindakSebagai($this->segarkan($this->admin))->postJson('/livewire/update', $badan)->assertUnauthorized();

        // Muatan tanpa komponen yang sah: tidak ada yang dijawab sebagai Livewire (jatuh ke 401 untuk klien JSON).
        $this->bertindakSebagai($this->segarkan($this->admin))->postJson('/livewire/update', ['components' => 'bukan-larik'], ['X-Livewire' => 'true'])->assertUnauthorized();

        $this->assertNotNull($this->segarkan($this->admin)->deactivated_at);
    }

    public function test_unggahan_livewire_dari_sesi_nonaktif_ditolak(): void
    {
        $this->bertindakSebagai($this->segarkan($this->adminNonaktif))->postJson('/livewire/upload-file', [])->assertUnauthorized();
    }

    public function test_cookie_ingat_saya_lama_ditolak_dengan_atau_tanpa_rotasi_token(): void
    {
        $recaller = fn (User $u) => $u->getKey().'|'.$u->getRememberToken().'|'.$u->password;
        $nama = Auth::guard('web')->getRecallerName();

        // Kontrol: akun aktif dengan cookie ingat-saya masuk.
        $this->app['auth']->forgetGuards();
        $this->withCookie($nama, $recaller($this->peserta))->get('/dashboard')->assertOk();

        // (a) Dinonaktifkan lewat layanan: token ingat-saya diputar, jadi cookie lama tidak lagi masuk.
        $lama = $recaller($this->peserta);
        app(PengelolaAkun::class)->nonaktifkan($this->admin, $this->peserta);
        $this->assertNotSame($lama, $recaller($this->peserta->fresh()));
        $this->app['auth']->forgetGuards();
        $this->withCookie($nama, $lama)->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        // (b) Dinonaktifkan langsung (token TIDAK diputar): middleware yang menolak.
        $lain = User::factory()->create();
        $this->nonaktifkanLangsung($lain);
        $this->app['auth']->forgetGuards();
        $this->withCookie($nama, $recaller($lain->fresh()))->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    // ------------------------------------------------------------------ pencabutan akses saat dinonaktifkan

    public function test_menonaktifkan_mencabut_sesi_tautan_token_api_dan_memutar_token_ingat_saya(): void
    {
        $this->peserta->forceFill(['remember_token' => 'token-lama'])->save();
        DB::table('sessions')->insert(['id' => 'sesi-korban', 'user_id' => $this->peserta->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        DB::table('sessions')->insert(['id' => 'sesi-lain', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        app(MagicLinkService::class)->issue($this->peserta, null, '127.0.0.1');
        $this->peserta->createToken('integrasi');

        app(PengelolaAkun::class)->nonaktifkan($this->admin, $this->peserta);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->peserta->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $this->admin->id)->count(), 'sesi orang lain tidak tersentuh');
        $this->assertSame(0, LoginLink::where('user_id', $this->peserta->id)->count());
        $this->assertSame(0, $this->peserta->tokens()->count());
        $this->assertNotSame('token-lama', $this->peserta->fresh()->remember_token);
    }

    // ------------------------------------------------------------------ jalur lain yang tidak boleh memberi sesi

    public function test_registrasi_dengan_email_akun_nonaktif_ditolak_dan_tidak_membuat_sesi(): void
    {
        $this->nonaktifkanLangsung($this->peserta);

        $this->post('/register', ['name' => 'Penyusup', 'email' => $this->peserta->email, 'password' => 'Sandi-Uji-12345', 'password_confirmation' => 'Sandi-Uji-12345'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(1, User::where('email', $this->peserta->email)->count());
    }

    public function test_reset_kata_sandi_akun_nonaktif_tidak_memberi_sesi_dan_akun_tetap_nonaktif(): void
    {
        // Usulan N18: reset kata sandi tidak diblokir (tidak memberi sesi; login tetap tertolak sampai akunnya diaktifkan).
        $this->nonaktifkanLangsung($this->peserta);
        $token = Password::createToken($this->peserta);

        $this->post('/reset-password', ['token' => $token, 'email' => $this->peserta->email, 'password' => 'Sandi-Baru-12345', 'password_confirmation' => 'Sandi-Baru-12345'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNotNull($this->peserta->fresh()->deactivated_at);

        $this->masuk($this->peserta->email, 'Sandi-Baru-12345')->assertSessionHasErrors(['email' => trans('auth.nonaktif')]);
        $this->assertGuest();
    }

    public function test_checkout_tamu_dengan_email_akun_nonaktif_tidak_login_dan_dianggap_sudah_terdaftar(): void
    {
        $this->partialMock(CheckoutService::class, fn ($mock) => $mock->shouldReceive('requestSnapToken')->andReturn('snap-token'));
        $kursus = $this->makeCourse(null, ['title' => 'Kursus Tamu', 'slug' => 'kursus-tamu', 'price' => 100000]);
        $modul = \App\Models\CourseModule::create(['course_id' => $kursus->id, 'title' => 'Modul 1', 'order' => 1]);
        \App\Models\Lesson::create(['module_id' => $modul->id, 'title' => 'Video', 'slug' => 'v-tamu', 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);
        $this->nonaktifkanLangsung($this->peserta);

        $this->post('/checkout/'.$kursus->slug.'/tamu', [
            'name' => 'Peserta', 'email' => $this->peserta->email, 'phone' => '812 3456 7890', 'elearning_ack' => '1', 'website' => '',
            '_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp),
        ])->assertRedirect(route('checkout.show', $kursus->slug));

        $this->assertGuest();
        $this->assertSame(1, User::where('email', $this->peserta->email)->count());
    }

    public function test_surat_tautan_masuk_tidak_dikirim_untuk_akun_nonaktif(): void
    {
        $this->nonaktifkanLangsung($this->peserta);

        $this->post('/login/link', ['email' => $this->peserta->email]);

        Mail::assertNothingSent();
        Mail::assertNotQueued(LoginLinkMail::class);
    }
}
