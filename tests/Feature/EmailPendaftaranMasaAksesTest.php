<?php

namespace Tests\Feature;

use App\Livewire\Admin\ManualEnrollment;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\NewEnrollmentNotification;
use App\Services\CheckoutService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\SentMessage;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-9 (bagian B): kalimat masa akses di email pendaftaran harus benar untuk akses tanpa batas MAUPUN berbatas.
 *
 * Sebelum L-9 view menulis "Akses selamanya ke semua materi kursus" kepada SETIAP penerima (peserta web, pembeli LMS, kursus gratis,
 * pendaftaran manual admin). Sejak L-8 peserta web bisa berbatas 730 hari, jadi kalimat itu keliru. Aturannya sekarang:
 *  - expires_at terisi: "Akses ke semua materi kursus sampai {d F Y}" (WIB, tanpa jam; pola yang sama dengan email pengingat,
 *    halaman kelas, dan dasbor);
 *  - expires_at NULL: kalimat lama PERSIS (byte-demi-byte), supaya akses tanpa batas dan mode bawaan tidak berubah.
 * Kapan email dikirim, ke siapa, dan lewat antrean mana TIDAK berubah (dikunci di sini juga).
 *
 * Aman untuk MariaDB dan MySQL 8: tanggal dibaca sebagai teks email, tidak ada array asosiatif dari kolom json yang dibandingkan.
 */
class EmailPendaftaranMasaAksesTest extends TestCase
{
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;
    use PostsWebEnroll;
    use RefreshDatabase;

    private const KALIMAT_LAMA = 'Akses selamanya ke semua materi kursus';

    /** Sisa teks Inggris yang tidak boleh muncul di email mana pun (salinan EmailBahasaIndonesiaTest::SISA_TEKS_INGGRIS). */
    private const SISA_TEKS_INGGRIS = [
        'Learning Management System', 'N/A', 'Lessons', 'Completed', 'Excellent', 'Good Job', 'Keep Trying', 'Download', 'Ready',
        'Submission', 'Review &', 'Progress Anda', 'Feedback', 'Deadline', 'Beginner', 'Intermediate', 'Advanced', 'Level:',
        'Certificate', 'submit', 'Free',
    ];

    private string $zonaAwal;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->zonaAwal = date_default_timezone_get();
        Carbon::setTestNow(self::WEB_NOW);
        $this->setUpMidtransKeys();
        $this->configureWebEnroll('730');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set($this->zonaAwal);
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    // ---------------------------------------------------------------- pembantu

    private function kursus(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Uji L9', 'slug' => 'kelas-uji-l9-'.(++$this->urut), 'price' => 299000, 'access_duration_days' => 365], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'video-1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    /** Enrollment aktif dengan expires_at tertentu (string jam dinding zona aplikasi; null = tanpa batas), dibaca ulang dari database. */
    private function enrollmentDengan(?string $expiresAt, ?User $user = null, ?Course $course = null): Enrollment
    {
        $user ??= $this->makeUser('student');
        $course ??= $this->kursus();
        $enrollment = $this->enroll($user, $course);
        DB::table('enrollments')->where('id', $enrollment->id)->update(['expires_at' => $expiresAt]);

        return Enrollment::with('course')->findOrFail($enrollment->id);
    }

    /** HTML email persis seperti yang dibangun NewEnrollmentNotification untuk enrollment ini. */
    private function htmlEmail(Enrollment $enrollment): string
    {
        return (string) (new NewEnrollmentNotification($enrollment))->toMail($enrollment->user)->render();
    }

    /** Teks butir pertama daftar "Yang Akan Anda Dapatkan" (baris masa akses). */
    private function barisAkses(string $html): string
    {
        $this->assertSame(1, preg_match('/✓<\/span>\s*(Akses[^<\n]*)\n/u', $html, $m), 'Baris masa akses tidak ditemukan di email.');

        return trim($m[1]);
    }

    /** Teks yang terlihat pembaca (tanpa tag, skrip, dan gaya). */
    private function teksTerlihat(string $html): string
    {
        $html = preg_replace('~<(style|script|head)\b.*?</\1>~is', ' ', $html);

        return html_entity_decode(trim(preg_replace('/\s+/', ' ', strip_tags($html))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Email pendaftaran yang BENAR-BENAR dikirim ke $user (Notification::fake aktif), dirender. */
    private function htmlTerkirim(User $user): string
    {
        $dikirim = Notification::sent($user, NewEnrollmentNotification::class);
        $this->assertCount(1, $dikirim, 'Tepat satu email pendaftaran seharusnya dikirim.');

        return (string) $dikirim->first()->toMail($user)->render();
    }

    private function login(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    private function settle(Transaction $transaction): void
    {
        app(CheckoutService::class)->applyGatewayStatus($transaction->fresh(), [
            'transaction_status' => 'settlement', 'fraud_status' => 'accept', 'order_id' => $transaction->code,
            'gross_amount' => (int) $transaction->amount.'.00', 'payment_type' => 'qris',
        ]);
    }

    // ---------------------------------------------------------------- tanpa batas: kalimat lama persis

    public function test_akses_tanpa_batas_memakai_kalimat_lama_persis_byte_demi_byte(): void
    {
        $enrollment = $this->enrollmentDengan(null);

        $html = $this->htmlEmail($enrollment);

        // Blok HTML utuh, termasuk indentasi dan pemisah baris: bukan hanya kalimatnya.
        $this->assertStringContainsString(
            "✓</span>\n".str_repeat(' ', 28).self::KALIMAT_LAMA."\n".str_repeat(' ', 24).'</td>',
            $html
        );
        $this->assertSame(self::KALIMAT_LAMA, $this->barisAkses($html));
        $this->assertStringNotContainsString(' sampai ', $this->barisAkses($html));
    }

    public function test_view_tanpa_variabel_atau_dengan_variabel_null_menghasilkan_keluaran_yang_sama_dengan_notifikasi(): void
    {
        $enrollment = $this->enrollmentDengan(null);
        $course = $enrollment->course;
        $data = ['student' => $enrollment->user, 'course' => $course, 'totalLessons' => $course->lessons()->count()];

        $tanpaVariabel = view('emails.new-enrollment', $data)->render();
        $variabelNull = view('emails.new-enrollment', $data + ['accessLine' => null])->render();
        $lewatNotifikasi = $this->htmlEmail($enrollment);

        // Pemakai view yang tidak mengirim accessLine (pratinjau, kode lama) tetap mendapat kalimat lama, dan notifikasi untuk akses
        // tanpa batas menghasilkan byte yang sama dengan view lama.
        $this->assertSame($tanpaVariabel, $variabelNull);
        $this->assertSame($tanpaVariabel, $lewatNotifikasi);
        $this->assertStringContainsString(self::KALIMAT_LAMA, $tanpaVariabel);
        $this->assertNull(NewEnrollmentNotification::accessLine(null));
    }

    // ---------------------------------------------------------------- berbatas: tanggal yang benar

    public function test_akses_berbatas_menulis_tanggal_habis_dan_tidak_menulis_selamanya(): void
    {
        $enrollment = $this->enrollmentDengan('2028-12-20 10:00:00');

        $html = $this->htmlEmail($enrollment);

        $this->assertSame('Akses ke semua materi kursus sampai 20 Desember 2028', $this->barisAkses($html));
        $this->assertStringNotContainsStringIgnoringCase('selamanya', $html);
        $this->assertStringNotContainsString(self::KALIMAT_LAMA, $html);
        // Sisa isi email tidak berubah: butir lain, tombol, dan judul tetap ada.
        $this->assertStringContainsString('Video pembelajaran berkualitas tinggi', $html);
        $this->assertStringContainsString('Tugas dan latihan praktis', $html);
    }

    /** @return array<string, array{0: string, 1: string}> expires_at (UTC, jam dinding aplikasi) lalu tanggal yang tampil (WIB) */
    public static function batasHariWib(): array
    {
        return [
            'satu detik sebelum tengah malam WIB' => ['2028-12-20 16:59:59', '20 Desember 2028'],
            'tepat tengah malam WIB' => ['2028-12-20 17:00:00', '21 Desember 2028'],
            'pagi UTC sudah hari berikutnya di WIB' => ['2029-05-01 03:00:00', '01 Mei 2029'],
            'bulan Agustus' => ['2029-08-17 05:00:00', '17 Agustus 2029'],
            'akhir tahun lewat batas WIB' => ['2027-12-31 20:00:00', '01 Januari 2028'],
            'tahun kabisat' => ['2028-02-28 18:00:00', '29 Februari 2028'],
            'bulan Maret' => ['2027-03-15 16:59:59', '15 Maret 2027'],
        ];
    }

    #[DataProvider('batasHariWib')]
    public function test_tanggal_di_email_mengikuti_hari_kalender_wib(string $expiresAt, string $tanggal): void
    {
        $html = $this->htmlEmail($this->enrollmentDengan($expiresAt));

        $this->assertSame("Akses ke semua materi kursus sampai {$tanggal}", $this->barisAkses($html));
    }

    public function test_zona_waktu_aplikasi_wib_tidak_menggeser_tanggal(): void
    {
        // Produksi boleh memakai app.timezone = Asia/Jakarta: jam dinding yang tersimpan berubah, tampilan tetap WIB. Bootstrap
        // aplikasi menyetel zona bawaan PHP dari config, jadi tes menirunya (dikembalikan di tearDown).
        config(['app.timezone' => 'Asia/Jakarta']);
        date_default_timezone_set('Asia/Jakarta');
        Carbon::setTestNow(Carbon::parse(self::WEB_NOW, 'Asia/Jakarta'));
        $user = $this->makeUser('student');
        $course = $this->kursus();

        $enrollment = Enrollment::grant($user->id, $course->id, Carbon::parse('2028-12-20 23:59:59', 'Asia/Jakarta'));
        $baris = DB::table('enrollments')->where('id', $enrollment->id)->value('expires_at');
        $html = $this->htmlEmail(Enrollment::with('course')->findOrFail($enrollment->id));

        $this->assertSame('2028-12-20 23:59:59', $baris, 'Jam dinding yang tersimpan mengikuti app.timezone.');
        $this->assertSame('Akses ke semua materi kursus sampai 20 Desember 2028', $this->barisAkses($html));

        $this->assertSame(
            'Akses ke semua materi kursus sampai 21 Desember 2028',
            NewEnrollmentNotification::accessLine(Carbon::parse('2028-12-21 00:00:00', 'Asia/Jakarta'))
        );
    }

    public function test_email_berbatas_dan_tanpa_batas_tidak_memuat_teks_inggris_atau_frasa_terlarang(): void
    {
        foreach ([null, '2028-12-20 10:00:00'] as $expiresAt) {
            $teks = $this->teksTerlihat($this->htmlEmail($this->enrollmentDengan($expiresAt)));

            foreach (self::SISA_TEKS_INGGRIS as $frasa) {
                $this->assertStringNotContainsStringIgnoringCase($frasa, $teks, "Teks Inggris \"{$frasa}\" muncul di email pendaftaran (".($expiresAt ?? 'tanpa batas').').');
            }

            foreach ((array) config('program_pages.forbidden_phrases') as $pola) {
                $this->assertSame(0, preg_match('~'.str_replace('~', '\~', $pola).'~iu', $teks), "Frasa terlarang \"{$pola}\" muncul di email pendaftaran.");
            }
        }
    }

    // ---------------------------------------------------------------- jalur penerima yang NYATA (email yang benar-benar dikirim)

    public function test_pendaftaran_web_730_hari_mengirim_email_berbatas(): void
    {
        Notification::fake();
        $course = $this->kursus();

        $this->postWebEnroll(['name' => 'Peserta Web', 'email' => 'web@contoh.test'], $course)->assertOk();

        $user = User::where('email', 'web@contoh.test')->firstOrFail();
        $html = $this->htmlTerkirim($user);
        $this->assertSame('Akses ke semua materi kursus sampai 20 Desember 2028', $this->barisAkses($html));
        $this->assertStringNotContainsStringIgnoringCase('selamanya', $html);
    }

    public function test_pendaftaran_web_mode_mati_tetap_mengirim_kalimat_lama(): void
    {
        Notification::fake();
        $this->configureWebEnroll('');
        $course = $this->kursus();

        $this->postWebEnroll(['name' => 'Peserta Tanpa Batas', 'email' => 'tanpabatas@contoh.test'], $course)->assertOk();

        $user = User::where('email', 'tanpabatas@contoh.test')->firstOrFail();
        $this->assertNull($this->rawEnrollment($user, $course)->expires_at);
        $this->assertSame(self::KALIMAT_LAMA, $this->barisAkses($this->htmlTerkirim($user)));
    }

    public function test_reaktivasi_enrollment_cancelled_mode_730_menulis_tanggal_baru_bukan_sisa_lama(): void
    {
        Notification::fake();
        $course = $this->kursus();
        $user = $this->makeUser('student');
        $this->enrollmentState($user, $course, 'cancelled', '2026-03-01 00:00:00');

        $this->postWebEnroll($user, $course)->assertOk();

        $this->assertSame('2028-12-20 10:00:00', $this->rawEnrollment($user, $course)->expires_at);
        $this->assertSame('Akses ke semua materi kursus sampai 20 Desember 2028', $this->barisAkses($this->htmlTerkirim($user)));
    }

    public function test_reaktivasi_mode_mati_pada_enrollment_berbatas_lama_menulis_kalimat_lama(): void
    {
        Notification::fake();
        $this->configureWebEnroll('');
        $course = $this->kursus();
        $user = $this->makeUser('student');
        $this->enrollmentState($user, $course, 'cancelled', '2026-03-01 00:00:00');

        $this->postWebEnroll($user, $course)->assertOk();

        $this->assertNull($this->rawEnrollment($user, $course)->expires_at);
        $this->assertSame(self::KALIMAT_LAMA, $this->barisAkses($this->htmlTerkirim($user)));
    }

    public function test_kursus_gratis_365_hari_menulis_tanggal_dan_tanpa_durasi_menulis_kalimat_lama(): void
    {
        Notification::fake();
        $berdurasi = $this->kursus(['price' => 0, 'title' => 'Gratis Berdurasi', 'slug' => 'gratis-berdurasi']);
        $tanpaDurasi = $this->kursus(['price' => 0, 'access_duration_days' => null, 'title' => 'Gratis Tanpa Durasi', 'slug' => 'gratis-tanpa-durasi']);
        $user = $this->makeUser('student');

        $this->login($user);
        $this->get(route('checkout.show', $berdurasi->slug))->assertRedirect(route('classroom.show', $berdurasi->slug));
        $this->assertSame('Akses ke semua materi kursus sampai 21 Desember 2027', $this->barisAkses($this->htmlTerkirim($user)));

        $lain = $this->makeUser('student');
        $this->login($lain);
        $this->get(route('checkout.show', $tanpaDurasi->slug))->assertRedirect(route('classroom.show', $tanpaDurasi->slug));
        $this->assertNull($this->rawEnrollment($lain, $tanpaDurasi)->expires_at);
        $this->assertSame(self::KALIMAT_LAMA, $this->barisAkses($this->htmlTerkirim($lain)));
    }

    public function test_pembelian_berbayar_di_checkout_lms_365_hari_menulis_tanggal(): void
    {
        Notification::fake();
        $this->fakeSnap();
        $course = $this->kursus();
        $user = $this->makeUser('student');

        $this->login($user);
        $this->get(route('checkout.show', $course->slug));
        $transaction = Transaction::where('user_id', $user->id)->where('course_id', $course->id)->firstOrFail();
        $this->settle($transaction);

        $this->assertSame('2027-12-21 10:00:00', $this->rawEnrollment($user, $course)->expires_at);
        $html = $this->htmlTerkirim($user);
        $this->assertSame('Akses ke semua materi kursus sampai 21 Desember 2027', $this->barisAkses($html));
        $this->assertStringNotContainsStringIgnoringCase('selamanya', $html);
    }

    public function test_pembelian_berbayar_kursus_tanpa_durasi_menulis_kalimat_lama(): void
    {
        Notification::fake();
        $this->fakeSnap();
        $course = $this->kursus(['access_duration_days' => null]);
        $user = $this->makeUser('student');

        $this->login($user);
        $this->get(route('checkout.show', $course->slug));
        $this->settle(Transaction::where('user_id', $user->id)->firstOrFail());

        $this->assertNull($this->rawEnrollment($user, $course)->expires_at);
        $this->assertSame(self::KALIMAT_LAMA, $this->barisAkses($this->htmlTerkirim($user)));
    }

    public function test_pendaftaran_manual_admin_dengan_tanggal_menulis_tanggal_itu_dan_tanpa_tanggal_kalimat_lama(): void
    {
        Notification::fake();
        $admin = $this->makeUser('admin');
        $course = $this->kursus();
        $berbatas = $this->makeUser('student');
        $tanpaBatas = $this->makeUser('student');

        Livewire::actingAs($admin)->test(ManualEnrollment::class)
            ->set('selectedUserId', $berbatas->id)->set('selectedCourseId', $course->id)->set('reason', 'Peserta uji coba')->set('expiresOn', '2027-03-15')
            ->call('enroll')->assertHasNoErrors();
        Livewire::actingAs($admin)->test(ManualEnrollment::class)
            ->set('selectedUserId', $tanpaBatas->id)->set('selectedCourseId', $course->id)->set('reason', 'Pembayaran di web utama')
            ->call('enroll')->assertHasNoErrors();

        $this->assertSame('Akses ke semua materi kursus sampai 15 Maret 2027', $this->barisAkses($this->htmlTerkirim($berbatas)));
        $this->assertSame(self::KALIMAT_LAMA, $this->barisAkses($this->htmlTerkirim($tanpaBatas)));
    }

    // ---------------------------------------------------------------- pengiriman TIDAK berubah

    public function test_kelas_notifikasi_tetap_diantrekan_lewat_email_dan_database_dengan_pesan_lama(): void
    {
        $enrollment = $this->enrollmentDengan('2028-12-20 10:00:00');
        $notifikasi = new NewEnrollmentNotification($enrollment);

        $this->assertInstanceOf(ShouldQueue::class, $notifikasi);
        $this->assertSame(['mail', 'database'], $notifikasi->via($enrollment->user));
        $this->assertSame([
            'title' => 'Pendaftaran Berhasil',
            'message' => 'Anda telah terdaftar di kelas '.$enrollment->course->title,
            'url' => route('classroom.show', $enrollment->course->slug),
            'type' => 'enrollment',
        ], $notifikasi->toArray($enrollment->user));
        $this->assertSame('Selamat Bergabung di Kelas '.$enrollment->course->title, $notifikasi->toMail($enrollment->user)->subject);
    }

    public function test_panggilan_web_ulang_tidak_mengirim_email_kedua_dan_tidak_mengubah_tanggal(): void
    {
        Notification::fake();
        $course = $this->kursus();

        $this->postWebEnroll(['name' => 'Peserta Ulang', 'email' => 'ulang@contoh.test'], $course)->assertOk();
        $user = User::where('email', 'ulang@contoh.test')->firstOrFail();
        Carbon::setTestNow(Carbon::parse(self::WEB_NOW)->addDays(3));
        $this->postWebEnroll($user, $course)->assertOk();

        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
        $this->assertSame('2028-12-20 10:00:00', $this->rawEnrollment($user, $course)->expires_at);
    }

    public function test_perpanjangan_murni_di_checkout_lms_tidak_mengirim_email_pendaftaran_lagi(): void
    {
        Notification::fake();
        $this->fakeSnap();
        $course = $this->kursus();
        $user = $this->makeUser('student');

        // Peserta web yang masuk jendela perpanjangan (hari ke-701), lalu membeli perpanjangan di LMS.
        $this->postWebEnroll($user, $course)->assertOk();
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
        Carbon::setTestNow(Carbon::parse(self::WEB_NOW)->addDays(701));
        $this->login($user);
        $this->get(route('checkout.show', $course->slug));
        $this->settle(Transaction::where('user_id', $user->id)->where('course_id', $course->id)->firstOrFail());

        $this->assertSame('2029-12-20 10:00:00', $this->rawEnrollment($user, $course)->expires_at);
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }

    // ---------------------------------------------------------------- antrean: tanggal saat worker jalan

    public function test_notifikasi_yang_diserialisasi_memuat_ulang_enrollment_sehingga_tanggal_terbaru_yang_tampil(): void
    {
        $enrollment = $this->enrollmentDengan('2027-12-21 10:00:00');
        $payload = serialize(new NewEnrollmentNotification($enrollment));

        // Admin mengubah batas akses sebelum worker memproses antrean.
        DB::table('enrollments')->where('id', $enrollment->id)->update(['expires_at' => '2026-12-26 10:00:00']);
        $dimuat = unserialize($payload);

        $this->assertSame(
            'Akses ke semua materi kursus sampai 26 Desember 2026',
            $this->barisAkses((string) $dimuat->toMail($enrollment->user)->render()),
            'SerializesModels memuat ulang enrollment: email menampilkan batas yang berlaku saat worker jalan, sama dengan yang dilihat peserta di kelas.'
        );
    }

    public function test_worker_antrean_database_nyata_mengirim_email_dengan_tanggal_saat_pekerjaan_diproses(): void
    {
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        $enrollment = $this->enrollmentDengan('2027-12-21 10:00:00');
        $user = $enrollment->user;

        $user->notify(new NewEnrollmentNotification($enrollment));
        // Laravel mengantrekan satu pekerjaan per kanal (mail dan database).
        $this->assertSame(2, DB::table('jobs')->count(), 'Email pendaftaran diantrekan (ShouldQueue), tidak dikirim langsung.');
        $this->assertCount(0, $this->emailTerkirim());

        DB::table('enrollments')->where('id', $enrollment->id)->update(['expires_at' => '2026-12-26 10:00:00']);
        // Dua kali: satu pekerjaan untuk kanal mail dan satu untuk kanal database.
        for ($i = 0; $i < 2; $i++) {
            Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1, '--sleep' => 0, '--memory' => 1024]);
        }

        $email = $this->emailTerkirim();
        $this->assertCount(1, $email);
        $this->assertStringContainsString('Akses ke semua materi kursus sampai 26 Desember 2026', (string) $email[0]->getHtmlBody());
        $this->assertStringNotContainsString('selamanya', (string) $email[0]->getHtmlBody());
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $user->id)->count(), 'Kanal database tetap menyimpan satu notifikasi.');
        $this->assertSame(0, DB::table('jobs')->count());
    }

    /** @return list<\Symfony\Component\Mime\Email> */
    private function emailTerkirim(): array
    {
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();

        return array_map(fn (SentMessage $m) => $m->getOriginalMessage(), $transport->messages()->all());
    }
}
