<?php

namespace Tests\Feature;

use App\Livewire\Payment\Show as PaymentShow;
use App\Mail\LoginLinkMail;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LoginLink;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Services\CheckoutService;
use App\Services\GuestAccountService;
use App\Services\MagicLinkService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ComparesJsonColumns;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E1): checkout tamu Desain D, magic link, atribusi, persetujuan e-learning, layar 3 dan 5.
 * Snap diganti lewat CheckoutService::requestSnapToken (tidak ada permintaan ke Midtrans).
 */
class GuestCheckoutTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use ComparesJsonColumns;

    /** @var list<array> parameter yang dikirim ke Snap */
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
        RateLimiter::clear('x');
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    /** Isian formulir tamu yang sah (penanda waktu sudah > 2 detik). */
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

    private function postGuest(Course $course, array $overrides = [], string $query = ''): \Illuminate\Testing\TestResponse
    {
        return $this->post('/checkout/'.$course->slug.'/tamu'.$query, $this->form($overrides));
    }

    // ------------------------------------------------------------ Normalisasi nomor

    #[DataProvider('phoneProvider')]
    public function test_normalisasi_nomor_whatsapp(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }

    public static function phoneProvider(): array
    {
        return [
            ['081234567890', '6281234567890'],
            ['+6281234567890', '6281234567890'],
            ['6281234567890', '6281234567890'],
            ['812 3456 7890', '6281234567890'],
            ['0812-3456-7890', '6281234567890'],
            ['+62 812 3456 7890', '6281234567890'],
            ['620812345678', '62812345678'],
            ['12345', null],
            ['abcdef', null],
            ['', null],
            [null, null],
            ['0812345', null], // terlalu pendek
            ['08123456789012345678', null], // terlalu panjang
            ['5551234567890', null],
        ];
    }

    // ------------------------------------------------------------ Layar 1 dan pembuatan akun

    public function test_tamu_melihat_layar_1_dengan_ringkasan_dan_bagian_lipat_perusahaan_tanpa_invoice_perusahaan(): void
    {
        $course = $this->course();

        $html = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();

        $this->assertStringContainsString('Data peserta', $html);
        $this->assertStringContainsString('Nama lengkap untuk sertifikat', $html);
        $this->assertStringContainsString('No. WhatsApp', $html);
        $this->assertStringContainsString('type="email"', $html);
        $this->assertStringContainsString('inputmode="tel"', $html);
        $this->assertStringContainsString('Saya paham ini e-learning mandiri tanpa sesi live', $html);
        $this->assertStringContainsString('RINGKASAN PESANAN', $html);
        $this->assertStringContainsString('Rp299.000', $html);
        $this->assertStringContainsString('Kelas e-learning tanpa sesi live. Program Pelatihan &amp; Sertifikasi BNSP dijual terpisah di web utama.', $html);
        // E7: bagian lipat "Dibayar oleh perusahaan" tampil (data perusahaan untuk invoice resmi); metode "Invoice perusahaan" menunggu E15.
        $this->assertStringContainsString('Dibayar oleh perusahaan', $html);
        $this->assertStringContainsString('NPWP', $html);
        $this->assertStringNotContainsString('Invoice perusahaan', $html);
        // Ukuran huruf isian >= 16 px (iOS tidak memperbesar layar).
        $this->assertStringContainsString('text-[16px]', $html);
        // Tidak ada tombol WhatsApp mengambang di checkout.
        $this->assertStringNotContainsString('Butuh Bantuan?', $html);
    }

    public function test_kursus_draf_404_untuk_tamu(): void
    {
        $course = $this->course(['status' => 'draft']);

        $this->get('/checkout/'.$course->slug)->assertNotFound();
        $this->postGuest($course)->assertNotFound();
    }

    public function test_email_baru_membuat_akun_login_dan_transaksi_dengan_persetujuan_dan_atribusi(): void
    {
        $course = $this->course();

        // UTM ditangkap saat halaman program dibuka, lalu ikut ke transaksi.
        $this->get('/courses/'.$course->slug.'?utm_source=meta&utm_medium=paid&utm_campaign=tot4&utm_content=v1&utm_term=trainer&fbclid=IwAR0&gclid=G123&aneh=1')->assertOk();

        $response = $this->postGuest($course);

        $user = User::where('email', 'rina@example.test')->first();
        $this->assertNotNull($user);
        $this->assertSame('Rina Kusuma', $user->name);
        $this->assertSame('6281234567890', $user->phone);
        $this->assertSame('guest_checkout', $user->created_via);
        $this->assertTrue($user->hasRole('student'));
        $this->assertAuthenticatedAs($user);

        $transaction = Transaction::where('user_id', $user->id)->firstOrFail();
        $this->assertNotNull($transaction->elearning_ack_at);
        // Kolom json: MySQL 8 mengurutkan kunci objek, MariaDB tidak. Urutan kunci tidak bermakna; nilai dan tipe tetap ketat.
        $this->assertSameJsonColumn([
            'utm_source' => 'meta', 'utm_medium' => 'paid', 'utm_campaign' => 'tot4', 'utm_content' => 'v1',
            'utm_term' => 'trainer', 'fbclid' => 'IwAR0', 'gclid' => 'G123',
        ], $transaction->attribution);
        $this->assertSame('snap-token-1', $transaction->snap_token);
        $response->assertRedirect(route('payment.show', $transaction->code));
    }

    public function test_atribusi_dari_url_checkout_langsung_dan_tanpa_atribusi_tetap_null(): void
    {
        $course = $this->course();
        $this->get('/checkout/'.$course->slug.'?utm_source=google&gclid=ABC')->assertOk();
        $this->postGuest($course);
        // Kolom json: MySQL 8 mengurutkan kunci objek, MariaDB tidak. Urutan kunci tidak bermakna; nilai dan tipe tetap ketat.
        $this->assertSameJsonColumn(['utm_source' => 'google', 'gclid' => 'ABC'], Transaction::first()->attribution);

        $other = $this->course(['title' => 'Lain', 'slug' => 'lain']);
        $this->postGuest($other, ['email' => 'dua@example.test']);
        // Sesi yang sama masih membawa atribusi lama; sesi baru tanpa UTM -> null.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $third = $this->course(['title' => 'Tiga', 'slug' => 'tiga']);
        $this->postGuest($third, ['email' => 'tiga@example.test']);
        $this->assertNull(Transaction::whereHas('user', fn ($q) => $q->where('email', 'tiga@example.test'))->first()->attribution);
    }

    public function test_email_atur_kata_sandi_dikirim_langsung_tanpa_antrean_untuk_akun_baru(): void
    {
        Queue::fake();
        $course = $this->course();

        $this->postGuest($course);

        $user = User::where('email', 'rina@example.test')->first();
        Notification::assertSentTo($user, QueuedResetPassword::class, fn ($n) => $n->newAccount === true);
        // Antrean produksi (1 job per menit) tidak dipakai: tidak ada job yang menunggu worker.
        Queue::assertNothingPushed();
    }

    public function test_tamu_tidak_bisa_membuat_transaksi_tanpa_centang_e_learning(): void
    {
        $course = $this->course();

        $this->postGuest($course, ['elearning_ack' => ''])->assertSessionHasErrors('elearning_ack');
        $this->postGuest($course, ['elearning_ack' => null])->assertSessionHasErrors('elearning_ack');

        $this->assertSame(0, User::where('email', 'rina@example.test')->count());
        $this->assertSame(0, Transaction::count());
    }

    public function test_kursus_gratis_tanpa_centang_langsung_daftar_ke_kelas(): void
    {
        $course = $this->course(['price' => 0]);

        $response = $this->postGuest($course, ['elearning_ack' => '']);

        $user = User::where('email', 'rina@example.test')->firstOrFail();
        $response->assertRedirect(route('classroom.show', $course->slug));
        $this->assertTrue($user->enrollments()->where('course_id', $course->id)->exists());
        $this->assertSame(0, Transaction::count());
    }

    #[DataProvider('invalidFormProvider')]
    public function test_validasi_formulir(array $overrides, string $errorField): void
    {
        $course = $this->course();

        $this->postGuest($course, $overrides)->assertSessionHasErrors($errorField);

        $this->assertSame(0, User::where('created_via', 'guest_checkout')->count());
    }

    public static function invalidFormProvider(): array
    {
        return [
            'nama kosong' => [['name' => ''], 'name'],
            'nama 2 huruf' => [['name' => 'Ri'], 'name'],
            'nama > 100' => [['name' => str_repeat('a', 101)], 'name'],
            'email kosong' => [['email' => ''], 'email'],
            'email tanpa @' => [['email' => 'bukan-email'], 'email'],
            'email tanpa domain' => [['email' => 'rina@'], 'email'],
            'wa kosong' => [['phone' => ''], 'phone'],
            'wa bukan nomor' => [['phone' => 'abc'], 'phone'],
            'wa terlalu pendek' => [['phone' => '0812345'], 'phone'],
        ];
    }

    #[DataProvider('validPhoneProvider')]
    public function test_nomor_wa_diterima_dalam_berbagai_format_dan_disimpan_62(string $input): void
    {
        $course = $this->course();

        $this->postGuest($course, ['phone' => $input]);

        $this->assertSame('6281234567890', User::where('email', 'rina@example.test')->value('phone'));
    }

    public static function validPhoneProvider(): array
    {
        return [['081234567890'], ['+6281234567890'], ['6281234567890'], ['812 3456 7890']];
    }

    // ------------------------------------------------------------ Proteksi bot dan batas laju

    public function test_honeypot_terisi_ditolak_diam_diam(): void
    {
        $course = $this->course();

        $response = $this->postGuest($course, ['website' => 'http://spam.test']);

        $response->assertRedirect(route('checkout.show', $course->slug))->assertSessionHasNoErrors();
        $this->assertSame(0, User::where('email', 'rina@example.test')->count());
        $this->assertSame(0, Transaction::count());
        $this->assertGuest();
    }

    public function test_pengisian_kurang_dari_2_detik_atau_tanpa_penanda_waktu_ditolak_diam_diam(): void
    {
        $course = $this->course();

        $this->postGuest($course, ['_started' => Crypt::encryptString((string) now()->timestamp)])
            ->assertRedirect(route('checkout.show', $course->slug))->assertSessionHasNoErrors();
        $this->postGuest($course, ['_started' => ''])->assertSessionHasNoErrors();
        $this->postGuest($course, ['_started' => 'dipalsukan'])->assertSessionHasNoErrors();

        $this->assertSame(0, User::where('email', 'rina@example.test')->count());

        // Lewat 2 detik: diterima (email lain: batas 3 per jam per email sudah terpakai oleh tiga percobaan di atas).
        $this->postGuest($course, ['email' => 'lambat@example.test', '_started' => Crypt::encryptString((string) now()->subSeconds(3)->timestamp)]);
        $this->assertSame(1, User::where('email', 'lambat@example.test')->count());
    }

    public function test_batas_5_per_menit_per_ip(): void
    {
        $course = $this->course();

        for ($i = 1; $i <= 5; $i++) {
            $this->postGuest($course, ['email' => "u{$i}@example.test", 'name' => 'Pengguna Baru'])->assertStatus(302);
            $this->flushSession();
            $this->app['auth']->forgetGuards();
        }

        // Audit E1-4: bukan lagi 429 polos, melainkan kembali ke formulir dengan pesan ramah dan isian utuh.
        $this->postGuest($course, ['email' => 'u6@example.test'])->assertRedirect(route('checkout.show', $course->slug))->assertSessionHasErrors('throttle');
        $this->assertSame(0, User::where('email', 'u6@example.test')->count());
    }

    public function test_batas_3_per_jam_per_email(): void
    {
        $course = $this->course();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // yang diuji: batas per email di controller

        // Audit E1-4: isian yang GAGAL validasi tidak menghabiskan jatah email.
        for ($i = 1; $i <= 3; $i++) {
            $this->postGuest($course, ['name' => ''])->assertSessionHasErrors('name');
        }

        // Tiga isian yang lolos validasi dihitung; yang keempat ditolak dengan pesan ramah.
        for ($i = 1; $i <= 3; $i++) {
            $this->postGuest($course)->assertSessionHasNoErrors();
            $this->flushSession();
            $this->app['auth']->forgetGuards();
        }

        $this->postGuest($course)->assertRedirect(route('checkout.show', $course->slug))->assertSessionHasErrors('throttle');
        // Email lain tidak ikut terhambat.
        $this->postGuest($course, ['email' => 'lain@example.test'])->assertSessionHasNoErrors()->assertStatus(302);
    }

    // ------------------------------------------------------------ Layar 2: email terdaftar

    public function test_email_terdaftar_tidak_membuat_akun_tidak_login_dan_menampilkan_layar_2(): void
    {
        $course = $this->course();
        $existing = User::factory()->create(['email' => 'rina@example.test', 'name' => 'Akun Lama']);

        $response = $this->postGuest($course);

        $response->assertRedirect(route('checkout.show', $course->slug));
        $this->assertSame(1, User::where('email', 'rina@example.test')->count());
        $this->assertSame('Akun Lama', $existing->fresh()->name); // tidak ditimpa
        $this->assertGuest();
        $this->assertSame(0, Transaction::count());

        $html = $this->get(route('checkout.show', $course->slug))->assertOk()->getContent();
        $this->assertStringContainsString('Email ini sudah punya akun.', $html);
        $this->assertStringContainsString('Kirim link masuk ke email', $html);
        $this->assertStringContainsString('Masuk dengan kata sandi', $html);
        $this->assertStringContainsString('Lupa kata sandi?', $html);
        // Isian tetap tersimpan.
        $this->assertStringContainsString('value="Rina Kusuma"', $html);
        $this->assertStringContainsString('value="812 3456 7890"', $html);
        $this->assertStringContainsString('value="rina@example.test"', $html);
        // Tombol "Lanjut ke Pembayaran" tidak ada sebelum masuk.
        $this->assertStringNotContainsString('data-checkout-submit', $html);
        // Tidak membocorkan detail akun lain.
        $this->assertStringNotContainsString('Akun Lama', $html);
    }

    public function test_pesan_email_terdaftar_sama_untuk_akun_aktif_dan_akun_tanpa_kata_sandi(): void
    {
        $course = $this->course();
        User::factory()->create(['email' => 'aktif@example.test']);
        $guest = new User(['name' => 'Tamu', 'email' => 'tamu@example.test', 'password' => bcrypt('x')]);
        $guest->created_via = 'guest_checkout';
        $guest->save();

        $boxes = [];
        foreach (['aktif@example.test', 'tamu@example.test'] as $email) {
            $this->flushSession();
            $this->postGuest($course, ['email' => $email]);
            $html = $this->get(route('checkout.show', $course->slug))->getContent();
            preg_match('#<div class="mt-3 rounded-xl bg-amber-50.*?</div>\s*</div>#s', $html, $m);
            $boxes[] = str_replace(urlencode($email), 'EMAIL', preg_replace('/\s+/', ' ', $m[0] ?? ''));
        }

        $this->assertNotSame('', $boxes[0]);
        $this->assertSame($boxes[0], $boxes[1]);
    }

    public function test_ganti_email_mengosongkan_email_dan_mempertahankan_nama_dan_wa(): void
    {
        $course = $this->course();
        User::factory()->create(['email' => 'rina@example.test']);
        $this->postGuest($course);

        $html = $this->get(route('checkout.show', ['course' => $course->slug, 'ganti_email' => 1]))->getContent();

        $this->assertStringNotContainsString('Email ini sudah punya akun.', $html);
        $this->assertStringContainsString('value="Rina Kusuma"', $html);
        $this->assertStringNotContainsString('value="rina@example.test"', $html);
    }

    public function test_layar_2_mengatur_tujuan_masuk_ke_checkout_dengan_promo_dan_utm_utuh(): void
    {
        $course = $this->course();
        User::factory()->create(['email' => 'rina@example.test']);

        $this->get('/courses/'.$course->slug.'?utm_source=meta&gclid=G1');
        $this->postGuest($course, [], '?promo=HEMAT10');
        $html = $this->get(route('checkout.show', ['course' => $course->slug, 'promo' => 'HEMAT10']))->getContent();

        // Tujuan setelah masuk dengan kata sandi (url.intended) dan lewat tautan masuk (redirect_to) memuat promo + UTM.
        $this->assertStringContainsString('name="redirect_to" value="/checkout/'.$course->slug.'?promo=HEMAT10&amp;utm_source=meta&amp;gclid=G1"', $html);
        $this->assertStringContainsString($course->slug.'?promo=HEMAT10&utm_source=meta&gclid=G1', session('url.intended'));
    }

    public function test_dua_permintaan_dengan_email_baru_yang_sama_tidak_membuat_dua_akun(): void
    {
        $course = $this->course();

        // Klik ganda / dua tab: dua sesi berbeda mengirim email baru yang sama.
        $this->postGuest($course);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $second = $this->postGuest($course);

        $this->assertSame(1, User::where('email', 'rina@example.test')->count());
        $second->assertRedirect(route('checkout.show', $course->slug));
        $this->assertGuest(); // yang kedua diperlakukan sebagai email terdaftar
        $this->assertSame(1, Transaction::count());
    }

    public function test_balapan_pembuatan_akun_ditangani_lewat_pelanggaran_unik_tanpa_akun_ganda(): void
    {
        // Request lain menyisipkan email yang sama persis di antara pemeriksaan dan INSERT.
        User::creating(function (User $user) {
            static $done = false;
            if (! $done) {
                $done = true;
                DB::table('users')->insert(['name' => 'Pemenang Balapan', 'email' => $user->email, 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        [$user, $created] = app(GuestAccountService::class)->findOrCreateStudent('Kalah', 'balap@example.test', null, 'guest_checkout');

        $this->assertFalse($created);
        $this->assertSame('Pemenang Balapan', $user->name);
        $this->assertSame(1, User::where('email', 'balap@example.test')->count());
    }

    // ------------------------------------------------------------ Magic link

    public function test_magic_link_dikirim_sinkron_hash_disimpan_dan_berlaku_15_menit(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'rina@example.test']);

        $response = $this->from('/checkout/x')->post('/login/link', ['email' => 'rina@example.test', 'redirect_to' => '/checkout/professional-trainer?promo=A&utm_source=meta']);

        $response->assertSessionHas('login_link_status', 'Bila email terdaftar, tautan masuk sudah dikirim. Cek kotak masuk Anda (berlaku 15 menit).');
        Mail::assertSent(LoginLinkMail::class, 1);
        Mail::assertNotQueued(LoginLinkMail::class);
        Queue::assertNothingPushed();

        $sent = Mail::sent(LoginLinkMail::class)->first();
        preg_match('#/login/link/([A-Za-z0-9]{64})#', $sent->url, $m);
        $token = $m[1];

        $link = LoginLink::firstOrFail();
        $this->assertNotSame($token, $link->token_hash);
        $this->assertSame(hash('sha256', $token), $link->token_hash);
        $this->assertSame('/checkout/professional-trainer?promo=A&utm_source=meta', $link->redirect_to);
        $this->assertEqualsWithDelta(15 * 60, $link->expires_at->diffInSeconds(now(), true), 5);
        $this->assertStringContainsString('berlaku 15 menit', $sent->envelope()->subject);
        $this->assertSame('Tautan masuk LMS Trilogika (berlaku 15 menit)', $sent->envelope()->subject);
        $this->assertStringContainsString('Masuk ke LMS', $sent->render());
    }

    private function issueLink(User $user, ?string $redirect = '/dashboard'): string
    {
        return app(MagicLinkService::class)->issue($user, $redirect, '127.0.0.1');
    }

    public function test_klik_tautan_masuk_sekali_pakai_dan_kembali_ke_checkout_dengan_promo_dan_utm_utuh(): void
    {
        $course = $this->course();
        $user = User::factory()->create(['email' => 'rina@example.test']);
        $token = $this->issueLink($user, '/checkout/'.$course->slug.'?promo=HEMAT10&utm_source=meta');

        $this->post('/login/link/'.$token)->assertRedirect('/checkout/'.$course->slug.'?promo=HEMAT10&utm_source=meta');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(LoginLink::first()->used_at);

        // Klik kedua: ditolak.
        $this->post('/logout');
        $this->post('/login/link/'.$token)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_tautan_kedaluwarsa_setelah_15_menit_dan_tautan_baru_membatalkan_yang_lama(): void
    {
        $user = User::factory()->create();
        $old = $this->issueLink($user);
        $new = $this->issueLink($user);

        $this->assertSame(1, LoginLink::count()); // yang lama dihapus
        $this->post('/login/link/'.$old)->assertRedirect(route('login'));
        $this->assertGuest();

        $this->travel(16)->minutes();
        $this->post('/login/link/'.$new)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_tautan_dalam_15_menit_masih_berlaku(): void
    {
        $user = User::factory()->create();
        $token = $this->issueLink($user);

        $this->travel(14)->minutes();
        $this->post('/login/link/'.$token)->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('badRedirectProvider')]
    public function test_redirect_hanya_ke_jalur_internal(?string $redirect): void
    {
        $user = User::factory()->create();
        $token = $this->issueLink($user, $redirect);

        $this->post('/login/link/'.$token)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public static function badRedirectProvider(): array
    {
        return [['https://penyerang.test/x'], ['//penyerang.test/x'], ['/\\penyerang.test'], ['javascript:alert(1)'], ["/ok\r\nLocation: x"], [''], [null]];
    }

    public function test_tautan_masuk_tidak_berlaku_untuk_admin_dan_instruktur_dan_respons_tetap_sama(): void
    {
        $admin = $this->makeUser('admin');
        $instructor = $this->makeUser('instructor');
        $student = User::factory()->create();

        $messages = [];
        foreach ([$admin->email, $instructor->email, $student->email, 'tidak-ada@example.test'] as $email) {
            $messages[] = $this->post('/login/link', ['email' => $email])->assertSessionHas('login_link_status')->getSession()->get('login_link_status');
            RateLimiter::clear('ll-ip:127.0.0.1');
        }

        $this->assertCount(1, array_unique($messages)); // respons sama untuk semua
        Mail::assertSent(LoginLinkMail::class, 1);      // hanya siswa yang menerima email
        Mail::assertSent(LoginLinkMail::class, fn ($mail) => $mail->hasTo($student->email));
        $this->assertSame(1, LoginLink::count());

        // Walau tautan dibuat paksa untuk admin, klik ditolak.
        $forced = $this->issueLink($admin);
        $this->post('/login/link/'.$forced)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_batas_3_per_jam_per_email_dan_5_per_menit_per_ip_untuk_tautan_masuk(): void
    {
        User::factory()->create(['email' => 'rina@example.test']);

        for ($i = 1; $i <= 3; $i++) {
            $this->post('/login/link', ['email' => 'rina@example.test'])->assertStatus(302);
        }
        $this->post('/login/link', ['email' => 'rina@example.test'])->assertSessionHasErrors('throttle'); // pesan ramah, bukan 429
        Mail::assertSent(LoginLinkMail::class, 3);
        $this->post('/login/link', ['email' => 'lain@example.test'])->assertSessionHasNoErrors()->assertStatus(302);

        RateLimiter::clear('ll-em:'.sha1('rina@example.test'));
        for ($i = 0; $i < 3; $i++) {
            $this->post('/login/link', ['email' => "ip{$i}@example.test"]);
        }
        // total permintaan dari satu IP: 4 + 1 + 3 = 8 > 5 per menit
        $this->post('/login/link', ['email' => 'zzz@example.test'])->assertSessionHasErrors('throttle');
    }

    public function test_pemakaian_tautan_dicatat_di_log_tanpa_token(): void
    {
        Log::spy();
        $user = User::factory()->create();
        $token = $this->issueLink($user);

        $this->post('/login/link/'.$token);

        Log::shouldHaveReceived('info')->with('login_link.used', ['user_id' => $user->id])->once();
        Log::shouldNotHaveReceived('info', fn ($message, $context = []) => str_contains(json_encode($context), $token));
    }

    public function test_sesi_diregenerasi_saat_masuk_lewat_tautan(): void
    {
        $user = User::factory()->create();
        $this->get('/courses'); // sesi dimulai
        $before = session()->getId();
        $token = $this->issueLink($user);

        $this->post('/login/link/'.$token);

        $this->assertNotSame($before, session()->getId());
    }

    // ------------------------------------------------------------ Pengguna login (alur lama) dan persetujuan di layar 3

    public function test_pengguna_login_alur_lama_tetap_membuat_transaksi_lalu_layar_3_meminta_persetujuan(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');

        $response = $this->actingAs($buyer)->get('/checkout/'.$course->slug.'?utm_source=meta');

        $transaction = Transaction::firstOrFail();
        $response->assertRedirect(route('payment.show', $transaction->code));
        $this->assertNull($transaction->elearning_ack_at); // belum mencentang
        $this->assertSame(['utm_source' => 'meta'], $transaction->attribution);

        $html = $this->actingAs($buyer)->get(route('payment.show', $transaction->code))->assertOk()->getContent();
        $this->assertStringContainsString('data-ack-block', $html);
        $this->assertStringContainsString('Saya paham ini e-learning mandiri', $html);
        // Token Snap yang sudah ada TIDAK tertanam di halaman sebelum persetujuan.
        $pos = strpos($html, $transaction->snap_token);
        $this->assertFalse($pos, 'token ditemukan di: '.($pos === false ? '' : substr($html, max(0, $pos - 160), 260)));
        $this->assertStringContainsString('const needsAck = true', $html);
    }

    public function test_acknowledge_and_pay_wajib_centang_dan_mencatat_waktu_sekali(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $this->actingAs($buyer)->get('/checkout/'.$course->slug);
        $transaction = Transaction::firstOrFail();

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $transaction])
            ->call('acknowledgeAndPay', 'qris', false)
            ->assertDispatched('token-regeneration-failed');
        $this->assertNull($transaction->fresh()->elearning_ack_at);

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $transaction])
            ->call('acknowledgeAndPay', 'qris', true)
            ->assertDispatched('token-regenerated', token: $transaction->snap_token);

        $ackAt = $transaction->fresh()->elearning_ack_at;
        $this->assertNotNull($ackAt);
        $this->assertSame('qris', $transaction->fresh()->selected_method);

        // Panggilan berikutnya tidak menimpa waktu pertama.
        $this->travel(5)->minutes();
        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $transaction->fresh()])
            ->call('acknowledgeAndPay', 'va', true);
        $this->assertTrue($ackAt->equalTo($transaction->fresh()->elearning_ack_at));

        // Setelah persetujuan, halaman tidak lagi meminta dan token tertanam.
        $html = $this->actingAs($buyer)->get(route('payment.show', $transaction->code))->getContent();
        $this->assertStringNotContainsString('data-ack-block', $html);
        $this->assertStringContainsString('const needsAck = false', $html);
    }

    public function test_acknowledge_and_pay_ditolak_untuk_transaksi_ditinjau_atau_bukan_pending(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student');
        $this->actingAs($buyer)->get('/checkout/'.$course->slug);
        $transaction = Transaction::firstOrFail();

        $transaction->update(['needs_review_at' => now()]);
        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $transaction->fresh()])
            ->call('acknowledgeAndPay', null, true)->assertDispatched('token-regeneration-failed');

        $transaction->update(['needs_review_at' => null, 'status' => 'cancelled']);
        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $transaction->fresh()])
            ->call('acknowledgeAndPay', null, true)->assertDispatched('token-regeneration-failed');

        $this->assertNull($transaction->fresh()->elearning_ack_at);
    }

    public function test_bundle_juga_mengumpulkan_persetujuan_di_layar_3(): void
    {
        $course = $this->course();
        $bundle = \App\Models\Bundle::create(['title' => 'Paket', 'slug' => 'paket', 'price' => 400000, 'is_active' => true]);
        $bundle->courses()->attach($course->id);
        $buyer = $this->makeUser('student');

        $this->actingAs($buyer)->get('/checkout/bundle/'.$bundle->slug)->assertRedirect();
        $transaction = Transaction::whereNotNull('bundle_id')->firstOrFail();
        $this->assertNull($transaction->elearning_ack_at);

        $html = $this->actingAs($buyer)->get(route('payment.show', $transaction->code))->getContent();
        $this->assertStringContainsString('data-ack-block', $html);
        $this->assertStringContainsString('Bundle E-Learning Mandiri', $html);

        Livewire::actingAs($buyer)->test(PaymentShow::class, ['transaction' => $transaction])->call('acknowledgeAndPay', null, true);
        $this->assertNotNull($transaction->fresh()->elearning_ack_at);
    }

    // ------------------------------------------------------------ Layar 3 dan metode pilihan (spike enabled_payments)

    public function test_metode_pilihan_tidak_tampil_dan_tidak_dibawa_ke_snap_saat_fitur_mati(): void
    {
        config(['checkout.carry_method_to_snap' => false]);
        $course = $this->course();
        $this->postGuest($course);
        $transaction = Transaction::firstOrFail();

        $html = $this->get(route('payment.show', $transaction->code))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-method-picker', $html);
        $this->assertStringContainsString('Klik <strong>Bayar</strong>', $html);
        $this->assertCount(1, $this->snapCalls);
        $this->assertArrayNotHasKey('enabled_payments', $this->snapCalls[0]);
        $this->assertStringContainsString('id="pay-button"', $html);
        $this->assertStringContainsString('Bayar Rp299.000', $html);
        $this->assertStringContainsString('Pembayaran diproses aman oleh Midtrans. Data kartu tidak disimpan di LMS.', $html);
    }

    public function test_metode_pilihan_dibawa_ke_snap_lewat_enabled_payments_saat_fitur_menyala(): void
    {
        config(['checkout.carry_method_to_snap' => true]);
        $course = $this->course();
        $this->postGuest($course);
        $transaction = Transaction::firstOrFail();

        // Token ditunda: belum ada panggilan ke gateway sampai tombol Bayar.
        $this->assertCount(0, $this->snapCalls);
        $this->assertNull($transaction->snap_token);

        $html = $this->get(route('payment.show', $transaction->code))->getContent();
        $this->assertStringContainsString('data-method-picker', $html);
        foreach (['QRIS', 'Virtual Account', 'Kartu kredit / debit'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        $this->assertStringNotContainsString('Invoice perusahaan', $html);

        Livewire::actingAs($transaction->user)->test(PaymentShow::class, ['transaction' => $transaction])
            ->call('regenerateToken', 'va')
            ->assertDispatched('token-regenerated');

        $this->assertCount(1, $this->snapCalls);
        $this->assertSame(['bca_va', 'bni_va', 'bri_va', 'permata_va', 'echannel', 'cimb_va', 'bsi_va', 'other_va'], $this->snapCalls[0]['enabled_payments']);
        $this->assertSame($transaction->code, $this->snapCalls[0]['transaction_details']['order_id']);
        $this->assertSame(299000, $this->snapCalls[0]['transaction_details']['gross_amount']);
        $this->assertSame('va', $transaction->fresh()->selected_method);
    }

    public function test_metode_tidak_dikenal_tidak_menambah_enabled_payments(): void
    {
        config(['checkout.carry_method_to_snap' => true]);
        $course = $this->course();
        $this->postGuest($course);
        $transaction = Transaction::firstOrFail();

        Livewire::actingAs($transaction->user)->test(PaymentShow::class, ['transaction' => $transaction])->call('regenerateToken', 'bitcoin');

        $this->assertArrayNotHasKey('enabled_payments', $this->snapCalls[0]);
        $this->assertNull($transaction->fresh()->selected_method);
    }

    public function test_layar_3_menampilkan_peserta_ringkasan_dan_promo(): void
    {
        $course = $this->course();
        $this->postGuest($course);
        $transaction = Transaction::firstOrFail();

        $html = $this->get(route('payment.show', $transaction->code))->getContent();

        $this->assertStringContainsString('data-participant', $html);
        $this->assertStringContainsString('Rina Kusuma', $html);
        $this->assertStringContainsString('rina@example.test', $html);
        $this->assertStringContainsString('+62 812 3456 7890', $html);
        $this->assertStringContainsString('Ubah', $html);
        $this->assertStringContainsString('RINGKASAN PESANAN', $html);
        $this->assertStringContainsString('id="promo-input"', $html);
        $this->assertStringContainsString('Rp299.000', $html);
    }

    // ------------------------------------------------------------ Layar 5

    private function paid(User $buyer, Course $course): Transaction
    {
        return Transaction::create([
            'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 299000, 'amount' => 299000, 'discount_amount' => 0, 'status' => 'paid', 'payment_type' => 'qris',
        ]);
    }

    public function test_layar_5_judul_nama_depan_langkah_detail_dan_bagian_yang_belum_dibangun_tersembunyi(): void
    {
        $course = $this->course();
        $this->postGuest($course);
        $buyer = User::where('email', 'rina@example.test')->first();
        $transaction = $this->paid($buyer, $course);

        $html = $this->actingAs($buyer)->get(route('checkout.success', $transaction->code))->assertOk()->getContent();

        $this->assertStringContainsString('Pembayaran berhasil, Rina!', $html);
        $this->assertStringContainsString('Mulai Belajar', $html);
        $this->assertStringContainsString(route('classroom.show', $course->slug), $html);
        $this->assertStringContainsString('Anda sudah masuk otomatis', $html);
        $this->assertStringContainsString('Tuntaskan 1 modul dalam masa akses 12 bulan.', $html);
        $this->assertStringContainsString($transaction->code, $html);
        $this->assertStringContainsString('Rp299.000 · QRIS', $html);
        $this->assertStringContainsString('Tautan atur kata sandi dikirim ke', $html);
        $this->assertStringContainsString('rina@example.test', $html);
        // Menunggu E17 / E7:
        $this->assertStringNotContainsString('Akses berlaku', $html);
        $this->assertStringNotContainsString('Unduh bukti pembayaran', $html);
        $this->assertStringNotContainsString('Butuh invoice resmi', $html);
        // Tanpa tautan program BNSP: tidak ada upsell.
        $this->assertStringNotContainsString('data-upsell', $html);
    }

    public function test_layar_5_upsell_bnsp_dengan_utm_dan_aturan_klaim_alumni(): void
    {
        $course = $this->course(['related_certification_url' => 'https://trilogikaedutama.id/tot', 'certification_price_label' => 'mulai Rp2.025.000', 'alumni_discount_percent' => 10]);
        $buyer = $this->makeUser('student');
        $transaction = $this->paid($buyer, $course);

        config(['program_pages.alumni_codes_redeemable' => false]);
        $html = $this->actingAs($buyer)->get(route('checkout.success', $transaction->code))->getContent();
        $this->assertStringContainsString('Ingin sertifikat BNSP + gelar CPT?', $html);
        $this->assertStringContainsString('utm_medium=checkout_success', $html);
        $this->assertStringContainsString('Mulai Rp2.025.000', $html);
        $this->assertStringNotContainsString('kode potongan', $html);

        config(['program_pages.alumni_codes_redeemable' => true]);
        $this->assertStringContainsString('Lulus e-learning, dapat kode potongan 10%.', $this->actingAs($buyer)->get(route('checkout.success', $transaction->code))->getContent());
    }

    public function test_langkah_kata_sandi_hanya_untuk_akun_hasil_checkout_tamu(): void
    {
        $course = $this->course();
        $buyer = $this->makeUser('student'); // bukan akun tamu
        $transaction = $this->paid($buyer, $course);

        $html = $this->actingAs($buyer)->get(route('checkout.success', $transaction->code))->getContent();

        $this->assertStringNotContainsString('Buat kata sandi lewat email', $html);
        $this->assertStringNotContainsString('Kirim ulang', $html);
        $this->assertStringContainsString('Tuntaskan 1 modul', $html);
    }

    public function test_kirim_ulang_tautan_atur_kata_sandi_dibatasi_3_per_jam(): void
    {
        $course = $this->course();
        $this->postGuest($course);
        $buyer = User::where('email', 'rina@example.test')->first();
        $transaction = $this->paid($buyer, $course);
        Notification::fake();

        for ($i = 1; $i <= 3; $i++) {
            $this->travel(61)->seconds(); // broker kata sandi: 1 tautan per menit per pengguna
            $this->actingAs($buyer)->post(route('checkout.resend-password', $transaction->code))
                ->assertSessionHas('resend_status', fn ($m) => str_contains($m, 'dikirim ulang'));
        }
        Notification::assertSentToTimes($buyer, QueuedResetPassword::class, 3);

        $this->travel(61)->seconds();
        $this->actingAs($buyer)->post(route('checkout.resend-password', $transaction->code))
            ->assertSessionHas('resend_status', fn ($m) => str_contains($m, 'Terlalu sering'));
        Notification::assertSentToTimes($buyer, QueuedResetPassword::class, 3);
    }

    public function test_kirim_ulang_tidak_bisa_dipakai_pengguna_lain_atau_akun_bukan_tamu(): void
    {
        $course = $this->course();
        $this->postGuest($course);
        $guest = User::where('email', 'rina@example.test')->first();
        $transaction = $this->paid($guest, $course);
        $other = $this->makeUser('student');

        $this->actingAs($other)->post(route('checkout.resend-password', $transaction->code))->assertNotFound();

        $regular = $this->makeUser('student');
        $regularTx = $this->paid($regular, $course);
        Notification::fake();
        $this->actingAs($regular)->post(route('checkout.resend-password', $regularTx->code));
        Notification::assertNothingSent();
    }

    // ------------------------------------------------------------ users:prune-guest

    private function guestUser(string $email, array $state = []): User
    {
        $user = new User(['name' => 'Tamu', 'email' => $email, 'password' => bcrypt('x')]);
        $user->created_via = array_key_exists('via', $state) ? $state['via'] : 'guest_checkout';
        $user->save();
        DB::table('users')->where('id', $user->id)->update(['created_at' => now()->subDays($state['age'] ?? 45), 'updated_at' => now()->subDays($state['age'] ?? 45)]);

        return $user->fresh();
    }

    public function test_prune_guest_dry_run_tidak_menghapus_dan_hanya_akun_yang_memenuhi_semua_syarat_dihapus(): void
    {
        $course = $this->course();
        $eligible = $this->guestUser('layak@example.test');
        $young = $this->guestUser('muda@example.test', ['age' => 10]);
        $notGuest = $this->guestUser('biasa@example.test', ['via' => null]);
        $paid = $this->guestUser('bayar@example.test');
        $this->paid($paid, $course);
        $enrolled = $this->guestUser('daftar@example.test');
        $this->enroll($enrolled, $course);
        $touched = $this->guestUser('disentuh@example.test');
        DB::table('users')->where('id', $touched->id)->update(['updated_at' => now()->subDays(5)]); // kata sandi/profil pernah diubah
        $usedLink = $this->guestUser('tautan@example.test');
        $link = LoginLink::create(['user_id' => $usedLink->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->subDays(40), 'used_at' => now()->subDays(40)]);
        $pending = $this->guestUser('pending@example.test');
        Transaction::create(['user_id' => $pending->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'), 'original_amount' => 1, 'amount' => 1, 'discount_amount' => 0, 'status' => 'pending']);

        $this->artisan('users:prune-guest', ['--dry-run' => true])
            ->expectsOutputToContain('Dry-run: 2 akun akan dihapus.')->assertSuccessful();
        $this->assertSame(8, User::whereIn('id', [$eligible->id, $young->id, $notGuest->id, $paid->id, $enrolled->id, $touched->id, $usedLink->id, $pending->id])->count());

        // Audit E1-2: tanpa --force hanya melapor; penghapusan butuh --force dan konfirmasi.
        $this->artisan('users:prune-guest')->expectsOutputToContain('Dry-run: 2 akun')->assertSuccessful();
        $this->assertSame(8, User::whereIn('id', [$eligible->id, $young->id, $notGuest->id, $paid->id, $enrolled->id, $touched->id, $usedLink->id, $pending->id])->count());

        $this->artisan('users:prune-guest', ['--force' => true])
            ->expectsConfirmation('Hapus 2 akun di atas secara permanen?', 'yes')
            ->expectsOutputToContain('2 akun dihapus')->assertSuccessful();

        $this->assertNull(User::find($eligible->id));
        $this->assertNull(User::find($pending->id)); // transaksi belum dibayar ikut terhapus
        foreach ([$young, $notGuest, $paid, $enrolled, $touched, $usedLink] as $kept) {
            $this->assertNotNull(User::find($kept->id), $kept->email);
        }
        $this->assertSame(1, Transaction::where('status', 'paid')->count());
        $this->assertNotNull($link->fresh());
    }

    public function test_prune_guest_tidak_menghapus_akun_yang_punya_sesi(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('sessions')) {
            $this->markTestSkipped('Tabel sessions tidak ada.');
        }

        $withSession = $this->guestUser('sesi@example.test');
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $withSession->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->artisan('users:prune-guest', ['--force' => true])->assertSuccessful();

        $this->assertNotNull(User::find($withSession->id));
    }

    // ------------------------------------------------------------ Admin dan lainnya

    public function test_admin_mengganti_email_pengguna_tercatat_di_log_tanpa_alamat(): void
    {
        Log::spy();
        $admin = $this->makeUser('admin');
        $buyer = User::factory()->create(['email' => 'salah@example.test']);

        Livewire::actingAs($admin)->test(\App\Livewire\Admin\UserManager::class)
            ->call('edit', $buyer->id)
            ->set('email', 'benar@example.test')
            ->call('store');

        $this->assertSame('benar@example.test', $buyer->fresh()->email);
        Log::shouldHaveReceived('info')->with('admin.user_email_changed', ['admin_id' => $admin->id, 'user_id' => $buyer->id])->once();
    }

    public function test_midtrans_config_salah_menolak_tamu_tanpa_membuat_transaksi_tetapi_akun_dibuat(): void
    {
        config(['services.midtrans.server_key' => '', 'services.midtrans.client_key' => '']);
        $course = $this->course();

        $response = $this->postGuest($course);

        // D11: checkout tamu melewati MidtransConfigCheck yang sama; transaksi tidak dibuat dan pembeli diberi pesan jelas.
        $response->assertRedirect(route('courses.show', $course->slug));
        $this->assertSame(0, Transaction::count());
        $this->assertSame(1, User::where('email', 'rina@example.test')->count());
    }
}
