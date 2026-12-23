<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use App\Notifications\ExpiringAccessReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\SentMessage;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\Feature\Security\PostsWebEnroll;
use Tests\TestCase;

/**
 * L-9 (instruksi resmi 3.2 dan "Selesai bila" butir 3): email pengingat 30 hari untuk kursus yang TIDAK dapat diperpanjang di LMS
 * (draf, gratis, tanpa lama akses NULL atau 0) tetap TERKIRIM, tetapi berisi kalimat "Masa akses Anda berakhir {tanggal}. Hubungi admin
 * untuk perpanjangan." dan tautan WhatsApp admin (tersembunyi bila ADMIN_WHATSAPP kosong), BUKAN tombol checkout. Kursus yang dapat
 * diperpanjang tidak berubah (kontrol). Syarat dihitung saat email dibangun (worker), bukan saat diantrekan.
 *
 * Peserta web dibuat lewat POST /api/v1/enroll yang nyata (730 hari); hari ke-701 = 29 hari sebelum habis. Aman untuk MariaDB dan MySQL 8.
 */
class PengingatKursusTakDapatDiperpanjangTest extends TestCase
{
    use BuildsLmsFixtures;
    use PostsWebEnroll;
    use RefreshDatabase;

    private const KALIMAT = 'Masa akses Anda berakhir 20 Desember 2028. Hubungi admin untuk perpanjangan.';

    private const NOMOR = '6281200000000';

    /** Sisa teks Inggris yang tidak boleh muncul di email mana pun (salinan EmailBahasaIndonesiaTest::SISA_TEKS_INGGRIS). */
    private const SISA_TEKS_INGGRIS = [
        'Learning Management System', 'N/A', 'Lessons', 'Completed', 'Excellent', 'Good Job', 'Keep Trying', 'Download', 'Ready',
        'Submission', 'Review &', 'Progress Anda', 'Feedback', 'Deadline', 'Beginner', 'Intermediate', 'Advanced', 'Level:',
        'Certificate', 'submit', 'Free',
    ];

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::WEB_NOW);
        Storage::fake('local');
        Storage::fake('public');
        $this->configureWebEnroll('730');
        config(['program_pages.admin_whatsapp' => self::NOMOR, 'tracking.meta.pixel_id' => null, 'checkout.renewal_window_days' => 30]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    // ---------------------------------------------------------------- pembantu

    private function kursus(array $attributes = []): Course
    {
        $n = ++$this->urut;
        $course = $this->makeCourse(null, array_merge(['title' => 'Kelas Pengingat '.$n, 'slug' => 'kelas-pengingat-'.$n, 'price' => 299000, 'access_duration_days' => 365], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'video-1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    private function atDay(int $days): void
    {
        Carbon::setTestNow(Carbon::parse(self::WEB_NOW)->addDays($days));
    }

    private function daftarWeb(Course $course): User
    {
        $email = 'peserta'.$course->id.'@contoh.test';
        $this->postWebEnroll(['name' => 'Peserta Web Contoh', 'email' => $email], $course)->assertOk();

        return User::where('email', $email)->firstOrFail();
    }

    /** Email pengingat persis seperti yang dibangun notifikasi untuk enrollment ini (dimuat ulang dari basis data). */
    private function emailPengingat(User $user, Course $course): array
    {
        $enrollment = Enrollment::with('course')->where('user_id', $user->id)->where('course_id', $course->id)->firstOrFail();
        $notifikasi = new ExpiringAccessReminderNotification($enrollment);

        return [(string) $notifikasi->toMail($user)->render(), $notifikasi, $notifikasi->toMail($user)];
    }

    private function teks(string $html): string
    {
        $html = preg_replace('~<(style|script|head)\b.*?</\1>~is', ' ', $html);

        return html_entity_decode(trim(preg_replace('/\s+/', ' ', strip_tags($html))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function kursusTakLayak(): array
    {
        return [
            'draf' => [['status' => 'draft']],
            'gratis' => [['price' => 0]],
            'tanpa durasi (NULL)' => [['access_duration_days' => null]],
            'durasi 0' => [['access_duration_days' => 0]],
        ];
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function kursusDanNomor(): array
    {
        $kasus = [];
        foreach (self::kursusTakLayak() as $nama => [$atribut]) {
            $kasus["{$nama}, nomor admin ada"] = [$atribut, self::NOMOR];
            $kasus["{$nama}, nomor admin kosong"] = [$atribut, ''];
        }

        return $kasus;
    }

    // ---------------------------------------------------------------- tetap terkirim

    #[DataProvider('kursusTakLayak')]
    public function test_pengingat_tetap_diantrekan_untuk_kursus_tak_layak_dan_idempoten(array $atribut): void
    {
        Notification::fake();
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);

        $this->atDay(100);
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        Notification::assertNotSentTo($user, ExpiringAccessReminderNotification::class);

        $this->atDay(701);
        $this->artisan('enrollments:remind-expiring', ['--dry-run' => true])->expectsOutputToContain('Memenuhi syarat           : 1')->assertSuccessful();
        Notification::assertNotSentTo($user, ExpiringAccessReminderNotification::class);
        $this->assertNull($this->rawEnrollment($user, $kursus)->expiry_reminded_for, 'Dry-run tidak menulis penanda.');

        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        $this->artisan('enrollments:remind-expiring')->assertSuccessful();

        Notification::assertSentToTimes($user, ExpiringAccessReminderNotification::class, 1);
        $this->assertSame($this->rawEnrollment($user, $kursus)->expires_at, $this->rawEnrollment($user, $kursus)->expiry_reminded_for, 'Penanda = batas akses yang diingatkan.');
    }

    // ---------------------------------------------------------------- isi: kalimat dan tautan admin, bukan checkout

    #[DataProvider('kursusDanNomor')]
    public function test_email_berisi_kalimat_resmi_dan_tautan_admin_bukan_tombol_checkout(array $atribut, string $nomor): void
    {
        config(['program_pages.admin_whatsapp' => $nomor]);
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay(701);

        [$html] = $this->emailPengingat($user, $kursus);
        $teks = $this->teks($html);

        $this->assertStringContainsString('berakhir pada 20 Desember 2028 (29 hari lagi)', $teks, 'Kalimat dan hitungan hari lama tetap ada.');
        $this->assertStringContainsString(self::KALIMAT, $teks);
        $this->assertStringContainsString('data-access-admin', $html);

        // BUKAN checkout: tidak ada tautan ke checkout, tidak ada tombol "Perpanjang Akses", dan tidak ada janji "tidak ada hari yang hilang".
        $this->assertStringNotContainsString('/checkout/', $html);
        $this->assertStringNotContainsString(route('checkout.show', $kursus->slug), $html);
        $this->assertStringNotContainsString('Perpanjang Akses', $html);
        $this->assertStringNotContainsString('tidak ada hari yang hilang', $teks);
        $this->assertStringNotContainsStringIgnoringCase('selamanya', $html);
        $this->assertDoesNotMatchRegularExpression('/\bRp\b|\b730\b|\b365\b/', $teks);

        // Tautan "lanjutkan belajar" selagi akses berlaku tetap ada.
        $this->assertStringContainsString('href="'.route('classroom.show', $kursus->slug).'"', $html);

        if ($nomor === '') {
            $this->assertStringNotContainsString('Hubungi Admin', $html, 'Tanpa nomor admin tidak ada tombol (tersembunyi, bukan nomor tiruan).');
            $this->assertStringNotContainsString('wa.me', $html);
        } else {
            $this->assertStringContainsString('Hubungi Admin', $teks);
            preg_match_all('~href="(https://wa\.me/[^"]+)"~', $html, $cocok);
            $this->assertCount(1, array_unique($cocok[1]), 'Satu tombol Hubungi Admin.');
            parse_str((string) parse_url(html_entity_decode($cocok[1][0]), PHP_URL_QUERY), $kueri);
            $this->assertStringStartsWith('https://wa.me/'.self::NOMOR.'?text=', html_entity_decode($cocok[1][0]));
            $this->assertSame('Halo Admin, saya ingin memperpanjang akses kelas '.$kursus->title, $kueri['text'], 'Pesan terisi hanya memuat judul kursus.');
            $this->assertStringNotContainsString($user->email, rawurldecode($cocok[1][0]));
            $this->assertStringNotContainsString($user->name, rawurldecode($cocok[1][0]));
        }
    }

    #[DataProvider('kursusTakLayak')]
    public function test_subjek_dan_pesan_notifikasi_database_tidak_berubah_dan_url_menuju_halaman_yang_hidup(array $atribut): void
    {
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay(701);

        [, $notifikasi, $mail] = $this->emailPengingat($user, $kursus);

        $this->assertSame('Masa akses kelas Anda segera berakhir - '.$kursus->title, $mail->subject);
        $this->assertSame(['mail', 'database'], $notifikasi->via($user));
        $data = $notifikasi->toArray($user);
        $this->assertSame('access_expiring', $data['type']);
        $this->assertSame('⏳ Masa Akses Segera Berakhir', $data['title']);
        $this->assertSame($kursus->title.' — akses berakhir 20 Desember 2028', $data['message']);
        // Halaman program kursus draf 404; notifikasi di lonceng mengarah ke dasbor (tempat teks + tautan admin ada).
        $this->assertSame($kursus->status === 'published' ? '/courses/'.$kursus->slug : '/dashboard', $data['url']);
    }

    // ---------------------------------------------------------------- kontrol: kursus yang dapat diperpanjang tidak berubah

    public function test_kursus_yang_dapat_diperpanjang_tetap_berisi_tombol_checkout_dan_tanpa_teks_admin(): void
    {
        $kursus = $this->kursus();
        $this->assertTrue($kursus->renewableInLms());
        $user = $this->daftarWeb($kursus);
        $this->atDay(701);

        [$html, $notifikasi] = $this->emailPengingat($user, $kursus);
        $teks = $this->teks($html);

        $this->assertStringContainsString('href="'.route('checkout.show', $kursus->slug).'"', $html);
        $this->assertStringContainsString('Perpanjang Akses', $teks);
        $this->assertStringContainsString('tidak ada hari yang hilang', $teks);
        $this->assertStringNotContainsString('data-access-admin', $html);
        $this->assertStringNotContainsString('Hubungi admin untuk perpanjangan', $teks);
        $this->assertStringNotContainsString('Hubungi Admin', $teks);
        $this->assertStringNotContainsString('wa.me', $html);
        $this->assertSame('/courses/'.$kursus->slug, $notifikasi->toArray($user)['url']);
    }

    public function test_kursus_gratis_di_luar_syarat_tidak_mengubah_pengingat_peserta_tanpa_batas_yang_tidak_diingatkan(): void
    {
        Notification::fake();
        $gratis = $this->kursus(['price' => 0]);
        $tanpaBatas = $this->makeUser('student');
        $this->enrollmentState($tanpaBatas, $gratis, 'active', null);
        $this->atDay(701);

        $this->artisan('enrollments:remind-expiring')->assertSuccessful();

        Notification::assertNotSentTo($tanpaBatas, ExpiringAccessReminderNotification::class);
    }

    // ---------------------------------------------------------------- syarat dihitung saat email dibangun

    public function test_syarat_dihitung_saat_worker_membangun_email_bukan_saat_diantrekan(): void
    {
        $kursus = $this->kursus();
        $user = $this->daftarWeb($kursus);
        $this->atDay(701);
        $enrollment = Enrollment::with('course')->where('user_id', $user->id)->firstOrFail();
        $payload = serialize(new ExpiringAccessReminderNotification($enrollment));

        // Admin menjadikan kursus gratis sebelum worker memproses antrean.
        $kursus->update(['price' => 0]);
        $dimuat = unserialize($payload);
        $html = (string) $dimuat->toMail($user)->render();

        $this->assertStringContainsString(self::KALIMAT, $this->teks($html));
        $this->assertStringNotContainsString('/checkout/', $html);
        $this->assertStringNotContainsString('Perpanjang Akses', $html);
    }

    public function test_worker_antrean_database_nyata_mengirim_pengingat_dengan_tautan_admin_bukan_checkout(): void
    {
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        $kursus = $this->kursus(['access_duration_days' => null]);
        $user = $this->makeUser('student');
        $this->enrollmentState($user, $kursus, 'active', '2027-01-05 10:00:00');

        $this->artisan('enrollments:remind-expiring')->assertSuccessful();
        // Satu pekerjaan per kanal (mail dan database).
        $this->assertSame(2, DB::table('jobs')->count(), 'Pengingat diantrekan (ShouldQueue), tidak dikirim langsung.');
        for ($i = 0; $i < 2; $i++) {
            Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1, '--sleep' => 0, '--memory' => 1024]);
        }

        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();
        $email = array_map(fn (SentMessage $m) => $m->getOriginalMessage(), $transport->messages()->all());
        $this->assertCount(1, $email);
        $html = (string) $email[0]->getHtmlBody();
        $this->assertStringContainsString('Masa akses Anda berakhir 05 Januari 2027. Hubungi admin untuk perpanjangan.', $this->teks($html));
        $this->assertStringContainsString('https://wa.me/'.self::NOMOR, $html);
        $this->assertStringNotContainsString('/checkout/', $html);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $user->id)->count());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    // ---------------------------------------------------------------- bahasa dan frasa terlarang

    #[DataProvider('kursusDanNomor')]
    public function test_email_tidak_memuat_teks_inggris_atau_frasa_terlarang_pada_varian_admin(array $atribut, string $nomor): void
    {
        config(['program_pages.admin_whatsapp' => $nomor]);
        $kursus = $this->kursus($atribut);
        $user = $this->daftarWeb($kursus);
        $this->atDay(701);

        [$html] = $this->emailPengingat($user, $kursus);
        $teks = $this->teks($html);

        foreach (self::SISA_TEKS_INGGRIS as $frasa) {
            $this->assertStringNotContainsStringIgnoringCase($frasa, $teks, "Teks Inggris \"{$frasa}\" muncul di email pengingat.");
        }

        foreach ((array) config('program_pages.forbidden_phrases') as $pola) {
            $this->assertSame(0, preg_match('~'.str_replace('~', '\~', $pola).'~iu', $teks), "Frasa terlarang \"{$pola}\" muncul di email pengingat.");
        }
    }
}
