<?php

namespace Tests\Feature;

use App\Livewire\User\Dashboard;
use App\Models\Bundle;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\ExpiringAccessReminderNotification;
use App\Notifications\NewEnrollmentNotification;
use App\Notifications\QueuedResetPassword;
use App\Services\CheckoutService;
use App\Services\MagicLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-9 (bagian A): peserta dari web utama yang berbatas (WEB_ENROLL_ACCESS_DAYS = 730) memperpanjang di LMS saja (keputusan pemilik U-7,
 * 22 Des 2026; instruksi resmi L-9): tombol "Perpanjang Akses", checkout LMS, harga LMS, aturan masa akses LMS. Dibuktikan ujung ke
 * ujung dengan permintaan HTTP nyata: dibuat lewat POST /api/v1/enroll, mengatur kata sandi lewat token reset, masuk, lalu dasbor,
 * halaman kelas, halaman program, pengingat 30 hari, checkout perpanjangan, pelunasan, penjualan di outbox FMS, dan /enroll ulang pada
 * hari ke-1, hari ke-701 (di dalam jendela perpanjangan), dan hari ke-731 (sudah habis). Waktu dibekukan di 21 Des 2026 10.00.
 *
 * Untuk kursus yang memenuhi syarat (Course::renewableInLms(): terbit, berbayar, punya lama akses) perpanjangan memakai alur E17 yang
 * sudah ada. Untuk kursus yang TIDAK memenuhi syarat (gratis, tanpa lama akses) tidak ada tombol dan checkout tidak memperpanjang
 * (tidak ada perpanjangan gratis dan tidak pernah akses tanpa batas): peserta diarahkan ke kelas dengan pesan "hubungi admin". Matriks
 * lengkapnya ada di PerpanjanganKursusTakDapatDiperpanjangTest; di sini hanya jalur peserta web yang utama.
 *
 * Gateway Midtrans dipalsukan (fakeSnap) karena Snap sungguhan tidak terjangkau di lingkungan uji, dan tanggal dibandingkan sebagai
 * teks kolom mentah.
 *
 * Yang masih berupa usulan keputusan (docs/paket-e/USULAN-KEPUTUSAN-L9.md): L9-U4 (/enroll ulang sesudah habis), L9-U5 (teks umum
 * halaman program dan layar pembayaran), L9-U12 (bundel), L9-U13 (kursus gratis berbatas).
 */
class PesertaWebPerpanjanganLmsTest extends TestCase
{
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;
    use EnsuresFmsL7Schema;
    use PostsWebEnroll;
    use RefreshDatabase;

    private const SANDI = 'Sandi-Contoh-9!x';

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::WEB_NOW);
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
        $this->setUpMidtransKeys();
        $this->fakeSnap();
        $this->configureWebEnroll('730');
        config(['program_pages.admin_whatsapp' => '', 'tracking.meta.pixel_id' => null, 'checkout.renewal_window_days' => 30]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    // ---------------------------------------------------------------- pembantu

    /** Kursus terbit dengan satu pelajaran; durasi LMS 365 hari kecuali diganti. */
    private function kursus(array $attributes = []): Course
    {
        $n = ++$this->urut;
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Perpanjangan '.$n, 'slug' => 'kelas-perpanjangan-'.$n, 'price' => 299000, 'access_duration_days' => 365], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'video-1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    /** Geser "sekarang" ke N hari setelah WEB_NOW. */
    private function atDay(int $days): void
    {
        Carbon::setTestNow(Carbon::parse(self::WEB_NOW)->addDays($days));
    }

    /** expires_at (teks kolom, jam dinding zona aplikasi) untuk WEB_NOW + N hari. */
    private function plus(int $days): string
    {
        return Carbon::parse(self::WEB_NOW)->addDays($days)->format('Y-m-d H:i:s');
    }

    /** Peserta dibuat oleh web utama lewat POST /api/v1/enroll yang NYATA (akun otomatis, tanpa kata sandi yang diketahui). */
    private function daftarWeb(Course $course, string $email = 'peserta@contoh.test'): User
    {
        $this->postWebEnroll(['name' => 'Peserta Web Contoh', 'email' => $email], $course)->assertOk()->assertJsonPath('data.is_new_user', true);

        return User::where('email', $email)->firstOrFail();
    }

    /** Kata sandi diatur lewat token reset nyata (yang dikirim web utama lewat tautan atur-password). */
    private function aturSandi(User $user): void
    {
        $token = Password::broker()->createToken($user);

        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => self::SANDI, 'password_confirmation' => self::SANDI])
            ->assertSessionHasNoErrors()->assertRedirect(route('login'));
    }

    private function sebagai(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    /** Isi halaman dengan spasi diratakan (tanggal dan keterangan di tampilan sering terpisah baris). */
    private function teks(TestResponse|string $response): string
    {
        $html = $response instanceof TestResponse ? $response->getContent() : $response;

        return preg_replace('/\s+/', ' ', $html);
    }

    private function halamanKelas(User $user, Course $course): TestResponse
    {
        return $this->sebagai($user)->get(route('classroom.show', [$course->slug, $course->lessons()->firstOrFail()->slug]));
    }

    private function transaksiTerbaru(User $user, ?Course $course = null): Transaction
    {
        return Transaction::where('user_id', $user->id)
            ->when($course, fn ($q) => $q->where('course_id', $course->id))
            ->latest('id')->firstOrFail();
    }

    private function lunasi(Transaction $transaction): void
    {
        app(CheckoutService::class)->applyGatewayStatus($transaction->fresh(), [
            'transaction_status' => 'settlement', 'fraud_status' => 'accept', 'order_id' => $transaction->code,
            'gross_amount' => (int) $transaction->amount.'.00', 'payment_type' => 'qris',
        ]);
    }

    /** Beli lewat checkout LMS yang nyata: GET checkout (transaksi pending), lalu pelunasan. */
    private function belilahLewatCheckout(User $user, Course $course): Transaction
    {
        $this->sebagai($user)->get(route('checkout.show', $course->slug))->assertRedirect();
        $transaction = $this->transaksiTerbaru($user, $course);
        $this->assertSame('pending', $transaction->status);
        $this->lunasi($transaction);

        return $transaction->fresh();
    }

    /** @return \ArrayObject<int, array{0: string, 1: string, 2: array}> */
    private function tangkapLog(): \ArrayObject
    {
        $records = new \ArrayObject;
        Event::listen(MessageLogged::class, function (MessageLogged $log) use ($records) {
            $records[] = [$log->level, (string) $log->message, $log->context];
        });

        return $records;
    }

    // ---------------------------------------------------------------- akun dan masuk

    public function test_peserta_web_mendapat_akun_otomatis_bisa_mengatur_sandi_masuk_dan_respons_enroll_tidak_berubah(): void
    {
        $course = $this->kursus();

        $response = $this->postWebEnroll(['name' => 'Peserta Web Contoh', 'email' => 'peserta@contoh.test'], $course)->assertOk();

        // Bentuk respons sama dengan kontrak (tanpa expires_at: itu usulan U-5 L-8 yang belum diputuskan).
        $this->assertEqualsCanonicalizing(['success', 'message', 'data', 'is_new_user', 'enrolled', 'user'], array_keys($response->json()));
        $this->assertEqualsCanonicalizing(['is_new_user', 'enrolled', 'user'], array_keys($response->json('data')));
        $this->assertEqualsCanonicalizing(['id', 'name', 'email'], array_keys($response->json('data.user')));
        $this->assertStringNotContainsString('expires_at', $response->getContent());

        $user = User::where('email', 'peserta@contoh.test')->firstOrFail();
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('created_via'), 'Bukan akun tamu checkout: tidak disentuh users:prune-guest.');
        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $course)->expires_at);

        $this->aturSandi($user);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->post('/login', ['email' => $user->email, 'password' => self::SANDI])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    // ---------------------------------------------------------------- hari ke-1

    public function test_hari_1_tidak_ada_tombol_perpanjang_checkout_ke_kelas_dan_tidak_bisa_beli_ganda(): void
    {
        $course = $this->kursus();
        $user = $this->daftarWeb($course);
        $this->atDay(1);

        $dasbor = $this->teks($this->sebagai($user)->get(route('dashboard'))->assertOk());
        $this->assertStringContainsString('Akses berlaku s.d. 20 Desember 2028', $dasbor);
        $this->assertStringNotContainsString('data-renew-access', $dasbor);

        $kelas = $this->teks($this->halamanKelas($user, $course)->assertOk());
        $this->assertStringContainsString('Akses berlaku s.d. 20 Desember 2028', $kelas);
        $this->assertStringNotContainsString('data-renew-access', $kelas);

        $program = $this->teks($this->sebagai($user)->get(route('courses.show', $course->slug))->assertOk());
        $this->assertStringContainsString('data-enrolled', $program);
        $this->assertStringNotContainsString('data-renew-access', $program);
        $this->assertStringNotContainsString('data-access-expiring', $program);
        $this->assertStringNotContainsString('data-access-expired', $program);

        $this->sebagai($user)->get(route('checkout.show', $course->slug))->assertRedirect(route('classroom.show', $course->slug));
        $this->assertSame(0, Transaction::count(), 'Tidak ada transaksi: peserta di luar jendela tidak bisa membeli ganda.');
    }

    // ---------------------------------------------------------------- hari ke-701 (29 hari sebelum habis, di dalam jendela)

    public function test_hari_701_dasbor_kelas_dan_program_menawarkan_perpanjangan_dengan_tanggal_habis_yang_benar(): void
    {
        $course = $this->kursus();
        $user = $this->daftarWeb($course);
        $this->atDay(701);

        $dasbor = $this->teks(Livewire::actingAs($user)->test(Dashboard::class)->html());
        $this->assertStringContainsString('Akses berlaku s.d. 20 Desember 2028', $dasbor);
        $this->assertSame(1, substr_count($dasbor, 'data-renew-access'));
        $this->assertStringContainsString('Perpanjang akses', $dasbor);
        $this->assertStringContainsString(route('checkout.show', $course->slug), $dasbor);

        $kelas = $this->teks($this->halamanKelas($user, $course)->assertOk());
        $this->assertStringContainsString('Akses berlaku s.d. 20 Desember 2028', $kelas);
        $this->assertStringContainsString('data-renew-access', $kelas);
        $this->assertStringContainsString('Perpanjang Akses', $kelas);

        $program = $this->teks($this->sebagai($user)->get(route('courses.show', $course->slug))->assertOk());
        $this->assertStringContainsString('data-access-expiring', $program);
        $this->assertStringContainsString('Akses kelas Anda berlaku sampai <strong>20 Desember 2028</strong>', $program);
        $this->assertStringContainsString('tidak ada hari yang hilang', $program);
        $this->assertGreaterThanOrEqual(3, substr_count($program, 'data-renew-access'));
        $this->assertStringNotContainsString('data-access-expired', $program);
    }

    public function test_hari_701_pengingat_30_hari_terkirim_ke_peserta_web_dengan_isi_dan_tautan_perpanjangan_yang_benar(): void
    {
        $course = $this->kursus();
        $user = $this->daftarWeb($course);

        $this->atDay(100);
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        Notification::assertNotSentTo($user, ExpiringAccessReminderNotification::class);

        $this->atDay(701);
        $this->artisan('enrollments:remind-expiring', ['--dry-run' => true])->expectsOutputToContain('Memenuhi syarat           : 1')->assertSuccessful();
        $this->assertNull($this->rawEnrollment($user, $course)->expiry_reminded_for, 'Dry-run tidak menulis penanda.');
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();

        Notification::assertSentToTimes($user, ExpiringAccessReminderNotification::class, 1);
        $pengingat = Notification::sent($user, ExpiringAccessReminderNotification::class)->first();
        $mail = $pengingat->toMail($user);
        $html = $this->teks((string) $mail->render());

        $this->assertSame('Masa akses kelas Anda segera berakhir - '.$course->title, $mail->subject);
        $this->assertStringContainsString('berakhir pada <strong>20 Desember 2028</strong> (29 hari lagi)', $html);
        $this->assertStringContainsString('tidak ada hari yang hilang', $html);
        $this->assertStringContainsString('href="'.route('checkout.show', $course->slug).'"', $html, 'Tombol perpanjang menuju checkout LMS.');
        $this->assertStringContainsString('href="'.route('classroom.show', $course->slug).'"', $html);
        $this->assertStringNotContainsStringIgnoringCase('selamanya', $html);
        // Email pengingat tidak menyebut harga atau lama perpanjangan: tidak menjanjikan hal yang belum diputuskan (L9-U3).
        $tampak = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('~<(style|head)\b.*?</\1>~is', ' ', (string) $mail->render()))));
        $this->assertDoesNotMatchRegularExpression('/\bRp\b|\b730\b|\b365\b/', $tampak);
        $this->assertSame('20 Desember 2028', explode(' — akses berakhir ', $pengingat->toArray($user)['message'])[1]);
        $this->assertSame('/courses/'.$course->slug, $pengingat->toArray($user)['url']);
    }

    public function test_hari_701_pengingat_idempoten_tidak_menjangkau_tanpa_batas_dan_berhenti_setelah_perpanjangan(): void
    {
        $course = $this->kursus();
        $web = $this->daftarWeb($course);
        $tanpaBatas = $this->makeUser('student');
        $this->enrollmentState($tanpaBatas, $course, 'active', null);

        $this->atDay(701);
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        Notification::assertSentToTimes($web, ExpiringAccessReminderNotification::class, 1);
        Notification::assertNotSentTo($tanpaBatas, ExpiringAccessReminderNotification::class);

        // Setelah perpanjangan, masa akses baru di luar jendela: tidak ada pengingat lagi sampai 30 hari sebelum 20 Des 2029.
        $this->belilahLewatCheckout($web, $course);
        $this->atDay(702);
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        Notification::assertSentToTimes($web, ExpiringAccessReminderNotification::class, 1);
    }

    public function test_hari_701_checkout_perpanjangan_membuat_transaksi_dan_pelunasan_memperpanjang_dari_tanggal_habis(): void
    {
        $course = $this->kursus();
        $user = $this->daftarWeb($course);
        $this->atDay(701);

        $this->sebagai($user)->get(route('checkout.show', $course->slug))->assertRedirect();
        $transaksi = $this->transaksiTerbaru($user, $course);
        $this->assertSame('pending', $transaksi->status);
        $this->assertSame(299000, (int) $transaksi->amount, 'Harga perpanjangan = harga LMS kursus (L9-U3).');
        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $course)->expires_at, 'Belum lunas: belum berubah.');

        $this->lunasi($transaksi);

        // 20 Des 2028 + 365 hari = 20 Des 2029: dihitung dari tanggal habis, tanpa hari yang hilang (aturan E17), bukan 730 hari.
        $this->assertSame($this->plus(730 + 365), $this->rawEnrollment($user, $course)->expires_at);
        $this->assertSame(1, $this->enrollmentCount($course), 'Tetap satu enrollment.');
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1); // hanya yang dari /enroll; perpanjangan murni tidak mengirim email pendaftaran

        $sukses = $this->teks($this->sebagai($user)->get(route('checkout.success', $transaksi->code))->assertOk());
        $this->assertStringContainsString('Akses berlaku s.d.', $sukses);
        $this->assertStringContainsString('20 Desember 2029', $sukses);
    }

    public function test_hari_701_layar_pembayaran_perpanjangan_menyebut_12_bulan_sejak_pembelian_padahal_dihitung_dari_tanggal_habis_dan_dikunci_sampai_ada_keputusan(): void
    {
        // L9-U5 (temuan peninjau RB-1): teks aturan pembelian di layar pembayaran sama untuk pembeli baru dan pembeli perpanjangan. Bagi peserta
        // web yang memperpanjang di dalam jendela, "12 bulan sejak pembelian" kurang tepat: masa akses baru dihitung dari tanggal habis lama
        // (beli hari ke-701 = 21 Nov 2028, habis 20 Des 2028, jadi berlaku sampai 20 Des 2029: sekitar 13 bulan sejak pembelian), sehingga
        // teks itu paling banyak MENGURANGI janji (tidak merugikan pembeli) dan tidak ada hari yang hilang. Tes ini MENGUNCI keadaan sekarang; bila pemilik
        // memutuskan kalimat netral untuk perpanjangan (L9-U5), ubah tes ini bersama keputusannya.
        $course = $this->kursus();
        $user = $this->daftarWeb($course);
        $this->atDay(701);

        $lokasi = (string) $this->sebagai($user)->get(route('checkout.show', $course->slug))->assertRedirect()->headers->get('Location');
        $transaksi = $this->transaksiTerbaru($user, $course);
        $this->assertStringContainsString($transaksi->code, $lokasi);

        $layar = $this->teks($this->sebagai($user)->get($lokasi)->assertOk());
        $this->assertStringContainsString('Akses 12 bulan sejak pembelian', $layar);
        $this->assertStringNotContainsString('tidak ada hari yang hilang', $layar, 'Janji itu hanya ada di halaman program.');

        $this->lunasi($transaksi);
        $this->assertSame($this->plus(730 + 365), $this->rawEnrollment($user, $course)->expires_at, 'Hasilnya dihitung dari tanggal habis lama, bukan dari tanggal pembelian.');
    }

    public function test_hari_701_enroll_ulang_dari_web_tidak_mengubah_apa_pun_baik_sebelum_maupun_sesudah_perpanjangan(): void
    {
        $course = $this->kursus();
        $user = $this->daftarWeb($course);
        $this->atDay(701);

        $this->postWebEnroll($user, $course)->assertOk();
        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $course)->expires_at, 'Memanggil ulang /enroll tidak memperpanjang.');

        $this->belilahLewatCheckout($user, $course);
        $this->atDay(702);
        $this->postWebEnroll($user, $course)->assertOk();

        $this->assertSame($this->plus(730 + 365), $this->rawEnrollment($user, $course)->expires_at);
        $this->assertSame(1, $this->enrollmentCount($course));
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    // ---------------------------------------------------------------- hari ke-731 (sudah habis)

    public function test_hari_731_kelas_terkunci_dengan_pesan_tanggal_sedangkan_dasbor_dan_program_menawarkan_perpanjangan(): void
    {
        $course = $this->kursus();
        $user = $this->daftarWeb($course);
        $this->atDay(731);

        $dasbor = $this->teks(Livewire::actingAs($user)->test(Dashboard::class)->html());
        $this->assertStringContainsString('Masa akses berakhir pada 20 Desember 2028', $dasbor);
        $this->assertStringContainsString('Perpanjang akses', $dasbor);
        $this->assertStringContainsString('data-renew-access', $dasbor);
        $this->assertStringContainsString($course->title, $dasbor, 'Kelas yang habis tetap tampil di daftar peserta.');

        // Halaman kelas tidak dibuka: peserta dialihkan ke halaman program dengan satu pesan yang menyebut tanggalnya.
        $this->halamanKelas($user, $course)->assertRedirect(route('courses.show', $course->slug));
        $this->assertSame(
            'Masa akses kelas berakhir pada 20 Desember 2028. Perpanjang akses untuk melanjutkan belajar.',
            session('error')
        );
        $this->assertFalse(Enrollment::userHasAccess($user->id, $course->id));

        $program = $this->teks($this->sebagai($user)->get(route('courses.show', $course->slug))->assertOk());
        $this->assertStringContainsString('data-access-expired', $program);
        $this->assertStringContainsString('Masa akses kelas Anda berakhir pada <strong>20 Desember 2028</strong>', $program);
        $this->assertStringContainsString('Nilai, progres, dan sertifikat Anda tetap tersimpan', $program);
        $this->assertStringContainsString('Perpanjang Akses', $program);
        $this->assertStringNotContainsString('data-access-expiring', $program);
    }

    public function test_hari_731_enroll_ulang_tidak_memulihkan_akses_dan_menulis_satu_jejak_operator_tanpa_data_pribadi(): void
    {
        $course = $this->kursus();
        $user = $this->daftarWeb($course);
        $this->atDay(731);
        $log = $this->tangkapLog();
        $enrollment = $this->rawEnrollment($user, $course);

        $this->postWebEnroll($user, $course)->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Pendaftaran berhasil. Pengguna sudah terdaftar di LMS.');

        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $course)->expires_at, 'U-2: akses yang sudah habis tidak dipulihkan.');
        $this->assertFalse(Enrollment::userHasAccess($user->id, $course->id));
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1); // hanya yang pertama

        $notices = array_values(array_filter($log->getArrayCopy(), fn (array $r) => $r[0] === 'notice'));
        $this->assertCount(1, $notices);
        $this->assertStringContainsString('masa aksesnya sudah habis', $notices[0][1]);
        // Konteks hanya dua id: dibandingkan per kunci (urutan kunci tidak dijamin MySQL 8 untuk data json, dan di sini tidak perlu).
        $this->assertEqualsCanonicalizing(['enrollment_id', 'course_id'], array_keys($notices[0][2]));
        $this->assertSame($enrollment->id, $notices[0][2]['enrollment_id']);
        $this->assertSame($course->id, $notices[0][2]['course_id']);
        $semua = json_encode($log->getArrayCopy());
        $this->assertStringNotContainsString($user->email, $semua);
        $this->assertStringNotContainsString($user->name, $semua);
        $this->assertStringNotContainsString(self::WEB_KEY, $semua);
    }

    public function test_hari_731_checkout_perpanjangan_menghitung_dari_sekarang_dan_memulihkan_akses(): void
    {
        $course = $this->kursus();
        $user = $this->daftarWeb($course);
        $this->atDay(731);
        $this->assertFalse(Enrollment::userHasAccess($user->id, $course->id));

        $transaksi = $this->belilahLewatCheckout($user, $course);

        $this->assertSame(299000, (int) $transaksi->amount, 'Harga perpanjangan = harga LMS kursus (L9-U3), sama seperti pembeli LMS biasa.');
        // Akses sudah tertutup, jadi hari sejak habis tidak diganti: sekarang (hari 731) + 365 hari.
        $this->assertSame($this->plus(731 + 365), $this->rawEnrollment($user, $course)->expires_at);
        $this->assertTrue(Enrollment::userHasAccess($user->id, $course->id));
        $this->halamanKelas($user, $course)->assertOk();
        $this->assertSame(1, $this->enrollmentCount($course));

        // /enroll sesudah pemulihan tidak mengubah apa pun.
        $this->atDay(732);
        $this->postWebEnroll($user, $course)->assertOk();
        $this->assertSame($this->plus(731 + 365), $this->rawEnrollment($user, $course)->expires_at);
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    public function test_hari_731_lupa_kata_sandi_mengirim_tautan_dan_tautan_masuk_ke_checkout_mengantar_pembeli_ke_pembayaran(): void
    {
        $course = $this->kursus();
        $user = $this->daftarWeb($course);
        $this->atDay(731);

        // Peserta yang akunnya dibuat otomatis dan lupa kata sandinya setelah akses habis tetap bisa masuk lagi. Tautan atur-password
        // pertama dikirim saat /enroll (hari 0); yang kedua datang dari permintaan lupa kata sandi ini.
        Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();
        Notification::assertSentToTimes($user, QueuedResetPassword::class, 2);

        $token = app(MagicLinkService::class)->issue($user, '/checkout/'.$course->slug, '127.0.0.1');
        $this->app['auth']->forgetGuards();
        $this->get('/login/link/'.$token)->assertOk()->assertSee('data-login-link-confirm-button', false);
        $this->post('/login/link/'.$token)->assertRedirect('/checkout/'.$course->slug);
        $this->assertAuthenticatedAs($user);

        $this->get('/checkout/'.$course->slug)->assertRedirect();
        $this->assertSame('pending', $this->transaksiTerbaru($user, $course)->status, 'Transaksi perpanjangan dibuat setelah masuk lewat tautan.');
    }

    // ---------------------------------------------------------------- batas jendela

    public function test_batas_jendela_perpanjangan_hari_699_700_729_dan_730(): void
    {
        $course = $this->kursus();
        $user = $this->daftarWeb($course);
        $id = $this->rawEnrollment($user, $course)->id;

        $this->atDay(699);
        $this->assertFalse(Enrollment::findOrFail($id)->inRenewalWindow());
        $this->assertFalse(Enrollment::findOrFail($id)->canRenew());
        $this->sebagai($user)->get(route('checkout.show', $course->slug))->assertRedirect(route('classroom.show', $course->slug));
        $this->assertSame(0, Transaction::count());

        $this->atDay(700); // tepat 30 hari sebelum habis
        $this->assertTrue(Enrollment::findOrFail($id)->inRenewalWindow());
        $this->assertTrue(Enrollment::findOrFail($id)->canRenew());
        $this->sebagai($user)->get(route('checkout.show', $course->slug))->assertRedirect();
        $this->assertSame(1, Transaction::count());
        $this->assertStringContainsString('/payment/', (string) $this->sebagai($user)->get(route('checkout.show', $course->slug))->headers->get('Location'));

        $this->atDay(729);
        $this->assertTrue(Enrollment::findOrFail($id)->inRenewalWindow());
        $this->assertTrue(Enrollment::findOrFail($id)->hasAccess());

        $this->atDay(730); // tepat pada expires_at: habis, tetapi masih boleh diperpanjang
        $this->assertFalse(Enrollment::findOrFail($id)->hasAccess());
        $this->assertFalse(Enrollment::findOrFail($id)->inRenewalWindow());
        $this->assertTrue(Enrollment::findOrFail($id)->canRenew());
    }

    // ---------------------------------------------------------------- kursus gratis dan bundel

    public function test_kursus_gratis_peserta_web_tidak_diperpanjang_gratis_dan_diarahkan_ke_kelas_dengan_pesan_hubungi_admin(): void
    {
        // Instruksi L-9 2.3 dan 3.2: kursus gratis tidak menjual perpanjangan; checkout lewat URL tidak memberi akses gratis. Sebelumnya
        // (tahap 1) tes ini mengunci perpanjangan gratis +365 hari; itu kini dilarang (usulan L9-U13).
        $course = $this->kursus(['price' => 0]);
        $user = $this->daftarWeb($course);

        foreach ([701, 731] as $hari) {
            $this->atDay($hari);

            $this->sebagai($user)->get(route('checkout.show', $course->slug))
                ->assertRedirect(route('classroom.show', $course->slug))
                ->assertSessionHas('error', 'Masa akses Anda berakhir 20 Desember 2028. Hubungi admin untuk perpanjangan.');

            $this->assertSame($this->plus(730), $this->rawEnrollment($user, $course)->expires_at, "Hari {$hari}: tidak diperpanjang gratis.");
            $this->assertSame(0, Transaction::count());
            $this->assertSame(1, $this->enrollmentCount($course));
            $this->assertSame([], $this->snapCalls, 'Tidak ada permintaan ke Midtrans.');
        }

        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    public function test_bundel_memperpanjang_kursus_di_jendela_dan_membuat_kursus_baru_dengan_durasinya_sendiri(): void
    {
        $a = $this->kursus();
        $b = $this->kursus(['access_duration_days' => 180]);
        $paket = Bundle::create(['title' => 'Paket Perpanjangan', 'slug' => 'paket-perpanjangan', 'price' => 450000, 'is_active' => true]);
        $paket->courses()->attach([$a->id, $b->id]);
        $user = $this->daftarWeb($a);
        $this->atDay(701);

        $this->sebagai($user)->get(route('checkout.bundle', $paket->slug))->assertRedirect();
        $this->lunasi($this->transaksiTerbaru($user));

        $this->assertSame($this->plus(730 + 365), $this->rawEnrollment($user, $a)->expires_at, 'A di jendela: +365 dari tanggal habis.');
        $this->assertSame($this->plus(701 + 180), $this->rawEnrollment($user, $b)->expires_at, 'B baru: sekarang + 180 hari.');
        $this->assertSame(1, $this->enrollmentCount($a));
        $this->assertSame(1, $this->enrollmentCount($b));
    }

    public function test_bundel_kursus_yang_sudah_habis_dihitung_dari_sekarang_dan_yang_di_luar_jendela_ikut_diperpanjang_dari_tanggal_habis(): void
    {
        $a = $this->kursus();
        $b = $this->kursus(['access_duration_days' => 180]);
        $paket = Bundle::create(['title' => 'Paket Habis', 'slug' => 'paket-habis', 'price' => 450000, 'is_active' => true]);
        $paket->courses()->attach([$a->id, $b->id]);

        // Habis (hari 731): A dihitung dari sekarang, B baru.
        $habis = $this->daftarWeb($a, 'habis@contoh.test');
        $this->atDay(731);
        $this->sebagai($habis)->get(route('checkout.bundle', $paket->slug))->assertRedirect();
        $this->lunasi($this->transaksiTerbaru($habis));
        $this->assertSame($this->plus(731 + 365), $this->rawEnrollment($habis, $a)->expires_at);
        $this->assertSame($this->plus(731 + 180), $this->rawEnrollment($habis, $b)->expires_at);

        // Di luar jendela (hari 100) dan B belum dimiliki: bundel boleh dibeli, A ikut diperpanjang +365 dari tanggal habisnya
        // (aturan E17 berlaku untuk semua pembeli, bukan khusus peserta web). Dikunci agar tidak berubah diam-diam.
        Carbon::setTestNow(self::WEB_NOW);
        $jauh = $this->daftarWeb($a, 'jauh@contoh.test');
        $this->atDay(100);
        $this->sebagai($jauh)->get(route('checkout.bundle', $paket->slug))->assertRedirect();
        $this->lunasi($this->transaksiTerbaru($jauh));
        $this->assertSame($this->plus(730 + 365), $this->rawEnrollment($jauh, $a)->expires_at);
        $this->assertSame($this->plus(100 + 180), $this->rawEnrollment($jauh, $b)->expires_at);
    }

    public function test_bundel_yang_semua_kursusnya_dimiliki_di_luar_jendela_ditolak(): void
    {
        $a = $this->kursus();
        $b = $this->kursus();
        $paket = Bundle::create(['title' => 'Paket Lengkap', 'slug' => 'paket-lengkap', 'price' => 450000, 'is_active' => true]);
        $paket->courses()->attach([$a->id, $b->id]);
        $user = $this->daftarWeb($a);
        $this->postWebEnroll($user, $b)->assertOk();
        $this->atDay(100);

        $this->sebagai($user)->get(route('checkout.bundle', $paket->slug))->assertRedirect(route('courses.index'));

        $this->assertSame(0, Transaction::count());
    }

    // ---------------------------------------------------------------- kursus tanpa durasi (U-11, diselesaikan oleh Course::renewableInLms)

    public function test_kursus_tanpa_durasi_tidak_pernah_menjadikan_peserta_web_tanpa_batas_dan_tidak_ada_tombol_perpanjangan(): void
    {
        // U-11: peserta web tetap mendapat 730 hari walau kursusnya tidak punya access_duration_days. Dulu satu pembelian di LMS untuk
        // kursus tanpa durasi menjadikan peserta berbatas TANPA BATAS (grantByPurchase). Sejak L-9 kursus seperti itu tidak dapat
        // diperpanjang di LMS: tidak ada tombol, ada teks + tautan admin, dan checkout lewat URL dialihkan ke kelas.
        config(['program_pages.admin_whatsapp' => '6281200000000']);
        $course = $this->kursus(['access_duration_days' => null]);
        $user = $this->daftarWeb($course);
        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $course)->expires_at);

        $this->atDay(701);

        $program = $this->teks($this->sebagai($user)->get(route('courses.show', $course->slug))->assertOk());
        $this->assertStringContainsString('data-access-admin', $program);
        $this->assertStringContainsString('Masa akses Anda berakhir 20 Desember 2028. Hubungi admin untuk perpanjangan.', $program);
        $this->assertStringContainsString('https://wa.me/6281200000000', $program);
        $this->assertStringNotContainsString('data-renew-access', $program);
        $this->assertStringNotContainsString('data-access-expiring', $program);
        $this->assertStringNotContainsString(route('checkout.show', $course->slug), $program);

        $dasbor = $this->teks(Livewire::actingAs($user)->test(Dashboard::class)->html());
        $this->assertStringContainsString('Masa akses Anda berakhir 20 Desember 2028. Hubungi admin untuk perpanjangan.', $dasbor);
        $this->assertStringNotContainsString('data-renew-access', $dasbor);

        $this->sebagai($user)->get(route('checkout.show', $course->slug))
            ->assertRedirect(route('classroom.show', $course->slug))
            ->assertSessionHas('error', 'Masa akses Anda berakhir 20 Desember 2028. Hubungi admin untuk perpanjangan.');

        $this->assertSame(0, Transaction::count());
        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $course)->expires_at, 'Masih 730 hari, bukan NULL.');
        $this->assertTrue(Enrollment::userHasAccess($user->id, $course->id));

        // Sesudah habis: tetap tidak ada jalan memperpanjang sendiri, dan akses tidak pernah menjadi tanpa batas.
        $this->atDay(731);
        $this->sebagai($user)->get(route('checkout.show', $course->slug))
            ->assertRedirect(route('classroom.show', $course->slug))
            ->assertSessionHas('error', 'Masa akses Anda berakhir 20 Desember 2028. Hubungi admin untuk perpanjangan.');
        $this->assertSame(0, Transaction::count());
        $this->assertSame($this->plus(730), $this->rawEnrollment($user, $course)->expires_at);
        $this->assertFalse(Enrollment::userHasAccess($user->id, $course->id));
    }

    // ---------------------------------------------------------------- FMS (kode tidak disentuh): penjualan biasa dan periode yang dibeli benar

    private function siapkanFms(): void
    {
        $this->ensureFmsL7Schema();
        config([
            'fms.start_at' => '2020-01-01T00:00:00+07:00',
            'fms.targets' => ['staging', 'produksi'],
            'fms.send_targets' => ['staging', 'produksi'],
            'fms.sync_enabled' => false,
            'fms.order_limit' => 5000000,
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: \Illuminate\Database\Eloquent\Collection<int, FmsOutbox>} item pertama payload dan semua baris outbox */
    private function itemPenjualanFms(): array
    {
        $baris = FmsOutbox::query()->get();
        $this->assertGreaterThanOrEqual(1, $baris->count(), 'Pelunasan menulis baris outbox.');

        // Setiap baris adalah penjualan LMS biasa (lms-sales), bukan peninjauan: perpanjangan tidak diperlakukan khusus.
        foreach ($baris as $b) {
            $this->assertSame(FmsOutbox::KIND_SALE, $b->kind);
            $payload = json_decode($b->payload_json, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('sale.paid', $payload['event']);
            $this->assertSame('lms_checkout', $payload['source']);
            $this->assertStringNotContainsString(FmsOutbox::REASON_ACCESS_PERIOD_MISSING, (string) $b->alasan_catatan, 'Periode akses dapat dihitung: bukan ACCESS_PERIOD_MISSING.');
        }

        return [json_decode($baris->first()->payload_json, true, 512, JSON_THROW_ON_ERROR)['items'][0], $baris];
    }

    public function test_perpanjangan_peserta_web_menulis_periode_akses_outbox_dari_tanggal_habis_lama_ke_yang_baru(): void
    {
        $this->siapkanFms();
        $course = $this->kursus(['fms_product_code' => 'EL-UJI-L9']);
        $user = $this->daftarWeb($course);
        $this->atDay(701);

        $transaksi = $this->belilahLewatCheckout($user, $course);

        [$item, $baris] = $this->itemPenjualanFms();
        $payload = json_decode($baris->first()->payload_json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame((int) $transaksi->getKey(), $payload['lms_transaction_id']);
        $this->assertSame(299000, $payload['gross_amount'], 'Harga LMS.');

        // Dibaca per kunci dan dibandingkan sebagai instan: urutan kunci objek json tidak dijamin MySQL 8.
        $this->assertSame(Carbon::parse($this->plus(730), 'UTC')->getTimestamp(), Carbon::parse($item['access_start'])->getTimestamp(), 'access_start = tanggal habis lama');
        $this->assertSame(Carbon::parse($this->plus(730 + 365), 'UTC')->getTimestamp(), Carbon::parse($item['access_end'])->getTimestamp(), 'access_end = tanggal habis baru');
    }

    public function test_perpanjangan_sesudah_habis_menulis_periode_akses_outbox_dari_tanggal_bayar(): void
    {
        $this->siapkanFms();
        $course = $this->kursus(['fms_product_code' => 'EL-UJI-L9']);
        $user = $this->daftarWeb($course);
        $this->atDay(731);

        $this->belilahLewatCheckout($user, $course);

        [$item] = $this->itemPenjualanFms();
        $this->assertSame(Carbon::parse($this->plus(731), 'UTC')->getTimestamp(), Carbon::parse($item['access_start'])->getTimestamp(), 'access_start = tanggal bayar');
        $this->assertSame(Carbon::parse($this->plus(731 + 365), 'UTC')->getTimestamp(), Carbon::parse($item['access_end'])->getTimestamp(), 'access_end = tanggal bayar + 365 hari');
    }

    public function test_pendaftaran_web_dan_perpanjangan_yang_tidak_dibeli_tidak_menulis_outbox_penjualan(): void
    {
        $this->siapkanFms();
        $course = $this->kursus(['fms_product_code' => 'EL-UJI-L9']);
        $gratis = $this->kursus(['price' => 0, 'fms_product_code' => 'EL-UJI-L9G']);
        $user = $this->daftarWeb($course);
        $this->postWebEnroll($user, $gratis)->assertOk();
        $this->atDay(701);

        $this->sebagai($user)->get(route('checkout.show', $gratis->slug))->assertRedirect(route('classroom.show', $gratis->slug));

        $this->assertSame(0, FmsOutbox::query()->count(), '/enroll bukan pemicu penjualan, dan kursus gratis tidak menjual perpanjangan.');
    }
}
