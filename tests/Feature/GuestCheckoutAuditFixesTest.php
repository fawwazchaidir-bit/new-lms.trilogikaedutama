<?php

namespace Tests\Feature;

use App\Livewire\Admin\UserManager;
use App\Livewire\Payment\Show as PaymentShow;
use App\Mail\LoginLinkMail;
use App\Models\Bundle;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LoginLink;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Providers\AppServiceProvider;
use App\Services\CheckoutService;
use App\Services\MagicLinkService;
use App\Support\EmailThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Audit Gelombang 1, Paket E / E1 (PR #27): tiap perbaikan temuan E1-1 s.d. E1-5 dan MINOR punya tes di sini.
 * Tes E1 lama tidak dipakai ulang; yang perilakunya sengaja berubah disesuaikan di GuestCheckoutTest.
 */
class GuestCheckoutAuditFixesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    /** @var list<array> */
    private array $snapCalls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->snapCalls = [];
        $this->partialMock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('requestSnapToken')->andReturnUsing(function (array $params) {
                $this->snapCalls[] = $params;

                return 'snap-token-'.count($this->snapCalls);
            });
        });

        Notification::fake();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        URL::forceRootUrl(null);
        URL::forceScheme(null);

        parent::tearDown();
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rina Kusuma',
            'email' => 'rina@example.test',
            'phone' => '812 3456 7890',
            'elearning_ack' => '1',
            'website' => '',
            '_started' => Crypt::encryptString((string) now()->subSeconds(30)->timestamp),
        ], $overrides);
    }

    private function trx(User $user, Course $course, array $attributes = []): Transaction
    {
        return Transaction::create(array_merge([
            'user_id' => $user->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'pending', 'snap_token' => 'tok-lama',
        ], $attributes));
    }

    // ------------------------------------------------------------ E1-1 URL kanonik (Host header)

    public function test_tautan_masuk_memakai_app_url_bukan_host_header(): void
    {
        config(['app.url' => 'https://lms.example.test']);
        app(AppServiceProvider::class, ['app' => $this->app])->forceCanonicalUrl();
        User::factory()->create(['email' => 'korban@example.test']);

        $this->post('http://penyerang.test/login/link', ['email' => 'korban@example.test']);

        Mail::assertSent(LoginLinkMail::class, fn (LoginLinkMail $mail) => str_starts_with($mail->url, 'https://lms.example.test/login/link/') && ! str_contains($mail->url, 'penyerang'));
    }

    public function test_email_atur_kata_sandi_tamu_memakai_app_url_bukan_host_header(): void
    {
        config(['app.url' => 'https://lms.example.test']);
        app(AppServiceProvider::class, ['app' => $this->app])->forceCanonicalUrl();
        $course = $this->course();

        $this->post('http://penyerang.test/checkout/'.$course->slug.'/tamu', $this->form());

        Notification::assertSentTo(User::where('email', 'rina@example.test')->first(), QueuedResetPassword::class, function (QueuedResetPassword $n, $channels, $notifiable) {
            $url = (string) \Closure::bind(fn () => $this->resetUrl($notifiable), $n, QueuedResetPassword::class)();

            return str_starts_with($url, 'https://lms.example.test/') && ! str_contains($url, 'penyerang');
        });
    }

    public function test_app_url_bawaan_localhost_tidak_memaksa_host(): void
    {
        config(['app.url' => 'http://localhost']);
        app(AppServiceProvider::class, ['app' => $this->app])->forceCanonicalUrl();

        $this->assertStringStartsNotWith('https://', route('login'));
    }

    // ------------------------------------------------------------ E1-2 prune: aman secara bawaan

    private function guestUser(string $email): User
    {
        $user = new User(['name' => 'Tamu', 'email' => $email, 'password' => bcrypt('x')]);
        $user->created_via = 'guest_checkout';
        $user->save();
        DB::table('users')->where('id', $user->id)->update(['created_at' => now()->subDays(45), 'updated_at' => now()->subDays(45)]);

        return $user->fresh();
    }

    public function test_prune_tanpa_force_hanya_melapor(): void
    {
        $user = $this->guestUser('layak@example.test');

        $this->artisan('users:prune-guest')->expectsOutputToContain('Dry-run: 1 akun akan dihapus')->assertSuccessful();

        $this->assertNotNull(User::find($user->id));
    }

    public function test_prune_force_tanpa_konfirmasi_tidak_menghapus(): void
    {
        $user = $this->guestUser('layak@example.test');

        $this->artisan('users:prune-guest', ['--force' => true])->expectsConfirmation('Hapus 1 akun di atas secara permanen?', 'no')->assertSuccessful();
        $this->assertNotNull(User::find($user->id));

        // Tanpa terminal interaktif (cron / --no-interaction) bawaan konfirmasi adalah "tidak".
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('users:prune-guest', ['--force' => true, '--no-interaction' => true]));
        $this->assertStringContainsString('Dibatalkan', \Illuminate\Support\Facades\Artisan::output());
        $this->assertNotNull(User::find($user->id));
    }

    public function test_prune_dry_run_menang_atas_force(): void
    {
        $user = $this->guestUser('layak@example.test');

        $this->artisan('users:prune-guest', ['--force' => true, '--dry-run' => true])->expectsOutputToContain('Dry-run')->assertSuccessful();

        $this->assertNotNull(User::find($user->id));
    }

    public function test_prune_tidak_menghapus_akun_dengan_transaksi_bernilai_bukti_uang(): void
    {
        $course = $this->course();
        $review = $this->guestUser('tinjau@example.test');
        $failedWithMethod = $this->guestUser('gagal-metode@example.test');
        $settled = $this->guestUser('settle@example.test');
        $expired = $this->guestUser('kedaluwarsa@example.test');

        $this->trx($review, $course, ['status' => 'pending', 'needs_review_at' => now()->subDays(40)]);
        $this->trx($failedWithMethod, $course, ['status' => 'failed', 'payment_type' => 'qris']);
        $this->trx($settled, $course, ['status' => 'paid', 'payment_type' => 'qris']);
        $this->trx($expired, $course, ['status' => 'expired']); // tak bernilai: boleh terhapus

        $this->artisan('users:prune-guest', ['--force' => true])->expectsConfirmation('Hapus 1 akun di atas secara permanen?', 'yes')->assertSuccessful();

        foreach ([$review, $failedWithMethod, $settled] as $kept) {
            $this->assertNotNull(User::find($kept->id), $kept->email);
        }
        $this->assertNull(User::find($expired->id));
        $this->assertSame(3, Transaction::count());
    }

    // ------------------------------------------------------------ E1-3 persetujuan e-learning ditegakkan di server

    public function test_regenerate_token_login_tanpa_persetujuan_tidak_menembak_midtrans(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $tx = $this->trx($buyer, $course, ['snap_token' => null]);

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $tx])
            ->call('regenerateToken', 'qris')
            ->assertDispatched('token-regeneration-failed')
            ->assertNotDispatched('token-regenerated');

        $this->assertSame([], $this->snapCalls);
        $this->assertNull($tx->fresh()->snap_token);
    }

    public function test_regenerate_token_bundle_tanpa_persetujuan_ditolak(): void
    {
        $course = $this->course();
        $bundle = Bundle::create(['title' => 'Paket', 'slug' => 'paket', 'price' => 400000, 'is_active' => true]);
        $bundle->courses()->attach($course->id);
        $buyer = $this->makeUser('student');
        $tx = Transaction::create([
            'user_id' => $buyer->id, 'bundle_id' => $bundle->id, 'code' => Transaction::generateCode('BDL'),
            'original_amount' => 400000, 'amount' => 400000, 'discount_amount' => 0, 'status' => 'pending',
        ]);

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $tx])
            ->call('regenerateToken')->assertDispatched('token-regeneration-failed');

        $this->assertSame([], $this->snapCalls);
    }

    public function test_regenerate_token_dengan_persetujuan_meminta_token_sekali_lalu_memakai_ulang(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $tx = $this->trx($buyer, $course, ['snap_token' => null, 'elearning_ack_at' => now()]);

        $component = Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $tx]);
        $component->call('regenerateToken', 'qris')->assertDispatched('token-regenerated', token: 'snap-token-1');
        $component->call('regenerateToken', 'qris')->assertDispatched('token-regenerated', token: 'snap-token-1');

        $this->assertCount(1, $this->snapCalls); // klik Bayar kedua tidak meminta token baru
        $this->assertSame('snap-token-1', $tx->fresh()->snap_token);
    }

    public function test_transaksi_baru_pengguna_login_dan_bundle_bertanda_wajib_persetujuan(): void
    {
        $course = $this->course();
        $bundle = Bundle::create(['title' => 'Paket', 'slug' => 'paket', 'price' => 400000, 'is_active' => true]);
        $bundle->courses()->attach($course->id);
        $buyer = $this->makeUser('student');

        $this->actingAs($buyer)->get('/checkout/'.$course->slug);
        $this->actingAs($buyer)->get('/checkout/bundle/'.$bundle->slug);

        $this->assertSame(2, Transaction::where('elearning_ack_required', true)->count());
    }

    public function test_transaksi_rp0_bertanda_tidak_lunas_lewat_url_sukses_tanpa_persetujuan(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $tx = $this->trx($buyer, $course, ['amount' => 0, 'discount_amount' => 299000, 'snap_token' => null, 'elearning_ack_required' => true]);

        $this->actingAs($buyer)->get(route('checkout.success', $tx->code))->assertRedirect(route('payment.show', $tx->code));

        $this->assertSame('pending', $tx->fresh()->status);
    }

    public function test_rp0_selesai_lewat_aksi_dengan_centang_dan_mencatat_persetujuan(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $tx = $this->trx($buyer, $course, ['amount' => 0, 'discount_amount' => 299000, 'snap_token' => null, 'elearning_ack_required' => true]);

        $html = $this->actingAs($buyer)->get(route('payment.show', $tx->code))->assertOk()->getContent();
        $this->assertStringContainsString('Selesaikan Transaksi', $html);
        $this->assertStringContainsString('data-ack-block', $html);

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $tx])
            ->call('completeFree')->assertHasErrors('ack')->assertNoRedirect();
        $this->assertNull($tx->fresh()->elearning_ack_at);

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $tx])
            ->set('ack', true)->call('completeFree')->assertRedirect(route('checkout.success', $tx->code));
        $this->assertNotNull($tx->fresh()->elearning_ack_at);

        // Sesudah persetujuan tercatat, URL sukses melunasi transaksi gratis seperti biasa.
        $this->actingAs($buyer)->get(route('checkout.success', $tx->code))->assertOk();
        $this->assertSame('paid', $tx->fresh()->status);
    }

    public function test_complete_free_menolak_transaksi_berbayar_atau_ditinjau(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $paid = $this->trx($buyer, $course);

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $paid])
            ->set('ack', true)->call('completeFree')->assertNoRedirect();
        $this->assertNull($paid->fresh()->elearning_ack_at);
    }

    // ------------------------------------------------------------ E1-4 batas percobaan ramah, _started dipertahankan

    public function test_started_pertama_dipertahankan_setelah_galat_validasi(): void
    {
        $course = $this->course();
        $first = Crypt::encryptString((string) now()->subSeconds(40)->timestamp);

        $this->post('/checkout/'.$course->slug.'/tamu', $this->form(['_started' => $first, 'name' => '']))->assertSessionHasErrors('name');

        $html = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();
        $this->assertStringContainsString('value="'.e($first).'"', $html);
    }

    public function test_started_rusak_atau_di_masa_depan_diganti_yang_baru(): void
    {
        $course = $this->course();
        $future = Crypt::encryptString((string) now()->addHour()->timestamp);

        $this->post('/checkout/'.$course->slug.'/tamu', $this->form(['_started' => $future, 'name' => '']));
        $html = $this->get('/checkout/'.$course->slug)->getContent();

        $this->assertStringNotContainsString('value="'.e($future).'"', $html);
        $this->assertStringContainsString('name="_started"', $html);
    }

    public function test_batas_ip_checkout_tampil_sebagai_pesan_ramah_dengan_isian_utuh(): void
    {
        $course = $this->course();

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/checkout/'.$course->slug.'/tamu', $this->form(['name' => '']))->assertSessionHasErrors('name');
        }

        $response = $this->post('/checkout/'.$course->slug.'/tamu', $this->form(['name' => 'Rina Kusuma']));
        $response->assertRedirect(route('checkout.show', $course->slug))->assertSessionHasErrors('throttle');

        $html = $this->followingRedirects()->post('/checkout/'.$course->slug.'/tamu', $this->form(['name' => 'Rina Kusuma']))->getContent();
        $this->assertStringContainsString('data-throttle-message', $html);
        $this->assertStringContainsString('Terlalu banyak percobaan', $html);
        $this->assertStringContainsString('rina@example.test', $html); // isian tetap terisi
    }

    public function test_email_tidak_valid_tidak_menghabiskan_jatah_tautan_masuk(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        User::factory()->create(['email' => 'rina@example.test']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login/link', ['email' => 'bukan-email'])->assertSessionHasErrors('email');
        }

        for ($i = 0; $i < 3; $i++) {
            $this->post('/login/link', ['email' => 'rina@example.test'])->assertSessionHas('login_link_status');
        }
        Mail::assertSent(LoginLinkMail::class, 3);
    }

    public function test_waktu_tunggu_ditulis_ramah(): void
    {
        $this->assertSame('30 detik', EmailThrottle::waitText(30));
        $this->assertSame('sekitar 12 menit', EmailThrottle::waitText(700));
    }

    // ------------------------------------------------------------ E1-5 tautan masuk: GET tidak mengonsumsi

    private function issueLink(User $user, ?string $redirect = '/dashboard'): string
    {
        return app(MagicLinkService::class)->issue($user, $redirect, '127.0.0.1');
    }

    public function test_get_tautan_masuk_hanya_konfirmasi_dan_tidak_menghanguskan_tautan(): void
    {
        $user = User::factory()->create(['email' => 'rina@example.test']);
        $token = $this->issueLink($user);

        // Pemindai tautan email membuka GET berkali-kali.
        for ($i = 0; $i < 3; $i++) {
            $response = $this->get('/login/link/'.$token)->assertOk();
            $response->assertSee('Masuk sebagai')->assertSee('rina@example.test')->assertSee('data-login-link-confirm-button', false);
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
            $this->assertGuest();
            $this->assertNull(LoginLink::first()->used_at);
        }

        // Pembeli menekan tombol: baru masuk dan tautan hangus.
        $this->post('/login/link/'.$token)->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(LoginLink::first()->used_at);

        // Dipakai ulang: ditolak, dan halaman konfirmasi pun tidak tampil.
        $this->post('/logout');
        $this->post('/login/link/'.$token)->assertRedirect(route('login'));
        $this->get('/login/link/'.$token)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_get_tautan_kedaluwarsa_atau_milik_admin_tidak_menampilkan_konfirmasi(): void
    {
        $admin = $this->makeUser('admin');
        $this->get('/login/link/'.$this->issueLink($admin))->assertRedirect(route('login'));

        $user = User::factory()->create();
        $token = $this->issueLink($user);
        $this->travel(16)->minutes();
        $this->get('/login/link/'.$token)->assertRedirect(route('login'));
        $this->get('/login/link/'.str_repeat('a', 64))->assertRedirect(route('login'));
    }

    public function test_dua_post_serentak_hanya_satu_yang_masuk(): void
    {
        $user = User::factory()->create();
        $token = $this->issueLink($user);
        $service = app(MagicLinkService::class);

        $this->assertNotNull($service->consume($token));
        $this->assertNull($service->consume($token));
    }

    // ------------------------------------------------------------ MINOR E1

    public function test_email_atur_kata_sandi_tamu_tetap_langsung_walau_mode_antrean(): void
    {
        config(['services.api_reset_mail.mode' => 'queue']);
        Queue::fake();
        $course = $this->course();

        $this->post('/checkout/'.$course->slug.'/tamu', $this->form());

        $user = User::where('email', 'rina@example.test')->firstOrFail();
        Notification::assertSentTo($user, QueuedResetPassword::class);
        Queue::assertNothingPushed();
    }

    public function test_token_atur_kata_sandi_berlaku_60_menit_alasan_jalur_langsung(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->travel(59)->minutes();
        $this->assertTrue(Password::tokenExists($user, $token));

        $this->travel(2)->minutes();
        $this->assertFalse(Password::tokenExists($user, $token));
    }

    public function test_url_intended_disimpan_di_layar_1_untuk_tamu(): void
    {
        $course = $this->course();

        $this->get('/checkout/'.$course->slug.'?promo=HEMAT&utm_source=meta')->assertOk();

        $intended = session('url.intended');
        $this->assertStringContainsString('/checkout/'.$course->slug, (string) $intended);
        $this->assertStringContainsString('promo=HEMAT', (string) $intended);
        $this->assertStringContainsString('utm_source=meta', (string) $intended);
    }

    public function test_promo_array_tidak_menyebabkan_galat_500(): void
    {
        $course = $this->course();

        $this->get('/checkout/'.$course->slug.'?promo[]=x')->assertOk();
        $this->post('/checkout/'.$course->slug.'/tamu?promo[]=x', $this->form(['name' => '']))->assertSessionHasErrors('name');
        $this->post('/checkout/'.$course->slug.'/tamu', $this->form(['promo' => ['a']]))->assertStatus(302);
    }

    public function test_tombol_kirim_dikunci_saat_submit_dan_dibuka_lagi_dari_cache_peramban(): void
    {
        $course = $this->course();

        $html = $this->get('/checkout/'.$course->slug)->getContent();

        $this->assertStringContainsString("form.dataset.submitting === '1'", $html);
        $this->assertStringContainsString("addEventListener('pageshow'", $html);
        $this->assertStringContainsString('data-checkout-submit', $html);
    }

    public function test_javascript_pembayaran_memakai_ulang_token_yang_sudah_dibuka(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $tx = $this->trx($buyer, $course, ['elearning_ack_at' => now()]);

        $html = $this->actingAs($buyer)->get(route('payment.show', $tx->code))->getContent();

        $this->assertStringContainsString('let currentToken = null', $html);
        $this->assertStringContainsString('if (currentToken) { startSnap(currentToken); return; }', $html);
    }

    public function test_admin_mengganti_email_mencabut_tautan_token_sesi_dan_remember(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = User::factory()->create(['email' => 'salah@example.test', 'remember_token' => 'token-lama']);
        $this->issueLink($buyer);
        Password::createToken($buyer);
        DB::table('sessions')->insert(['id' => 'sesi-korban', 'user_id' => $buyer->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        DB::table('sessions')->insert(['id' => 'sesi-lain', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        Livewire::actingAs($admin)->test(UserManager::class)
            ->call('edit', $buyer->id)
            ->set('email', 'benar@example.test')
            ->call('store');

        $this->assertSame('benar@example.test', $buyer->fresh()->email);
        $this->assertSame(0, LoginLink::where('user_id', $buyer->id)->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', 'salah@example.test')->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $buyer->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $admin->id)->count()); // sesi orang lain tidak tersentuh
        $this->assertNotSame('token-lama', $buyer->fresh()->remember_token);
    }

    public function test_admin_menyimpan_tanpa_ganti_email_tidak_mencabut_apa_pun(): void
    {
        $admin = $this->makeUser('admin');
        $buyer = User::factory()->create(['email' => 'sama@example.test']);
        $this->issueLink($buyer);

        Livewire::actingAs($admin)->test(UserManager::class)->call('edit', $buyer->id)->set('name', 'Nama Baru')->call('store');

        $this->assertSame(1, LoginLink::where('user_id', $buyer->id)->count());
    }
}
