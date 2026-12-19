<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\InhouseRequest;
use App\Models\Lesson;
use App\Models\User;
use App\Notifications\InhouseRequestNotification;
use App\Providers\AppServiceProvider;
use App\Services\QueueHealth;
use App\Support\FormGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E8), perbaikan audit #37 (docs/AUDIT-PAKET-E-PR36-39.md, E8-1 dan MINOR): email sales di antrean sendiri `sales`, batas
 * per IP per JAM, umur maksimal penanda waktu `_started` 2 jam (juga form tamu E1), ekspor CSV dengan pencarian panjang, dan kolom
 * telepon CSV tanpa apostrof.
 */
class InhouseRequestAuditFixesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const START = '2026-12-18 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::START);
        config([
            'program_pages.inhouse_form' => true,
            'program_pages.sales_email' => 'sales@trilogika.test',
            'program_pages.admin_whatsapp' => '',
            'tracking.meta.pixel_id' => null,
            'tracking.google.ga4_measurement_id' => null,
            'tracking.google.ads_id' => null,
        ]);
        Notification::fake();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        \Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
        \Illuminate\Pagination\Paginator::defaultSimpleView('pagination::simple-tailwind');

        parent::tearDown();
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course;
    }

    private function token(int $ageSeconds): string
    {
        return Crypt::encryptString((string) (now()->timestamp - $ageSeconds));
    }

    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso', 'organization' => 'PT Maju Bersama', 'participants' => '25', 'phone' => '812 3456 7890',
            'email' => 'budi@maju.test', 'notes' => 'Target Maret 2027', 'website' => '', '_started' => $this->token(30),
        ], $overrides);
    }

    private function submit(Course $course, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('inhouse.store', $course->slug), $this->form($overrides));
    }

    // ------------------------------------------------------------ E8-1: antrean sendiri

    public function test_email_sales_masuk_antrean_sales_bukan_default(): void
    {
        Queue::fake();
        Notification::swap(new ChannelManager(app()));            // pengiriman nyata (setUp memasang fake)
        $this->submit($this->course())->assertSessionHasNoErrors();

        Queue::assertPushedOn('sales', SendQueuedNotifications::class);
        Queue::assertNotPushed(SendQueuedNotifications::class, fn ($job) => $job->queue !== 'sales');
        $this->assertSame('sales', InhouseRequestNotification::QUEUE);
        $this->assertSame('sales', (new InhouseRequestNotification(InhouseRequest::firstOrFail()))->queue);
    }

    public function test_antrean_sales_yang_macet_terlihat_di_banner_antrean_email(): void
    {
        // Pemilik lupa mengubah crontab menjadi --queue=default,sales: job di antrean `sales` menumpuk. Kesehatan antrean tidak menyaring
        // menurut nama antrean, jadi banner "Antrean email macet" tetap menyala.
        DB::table('jobs')->insert([
            'queue' => 'sales', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null,
            'available_at' => now()->subMinutes(45)->timestamp, 'created_at' => now()->subMinutes(45)->timestamp,
        ]);

        $metrics = app(QueueHealth::class)->metrics();

        $this->assertTrue($metrics['stuck']);
        $this->assertSame(1, $metrics['total']);
    }

    public function test_dokumen_operasi_menyebut_crontab_dua_antrean_dengan_default_didahulukan(): void
    {
        $doc = file_get_contents(base_path('docs/ops/CRON-CPANEL.md'));
        $e8 = file_get_contents(base_path('docs/paket-e/E8-FORM-INHOUSE.md'));

        $this->assertStringContainsString('--queue=default,sales', $doc);
        $this->assertStringContainsString('--queue=default,sales', $e8);
    }

    // ------------------------------------------------------------ E8-1: batas per IP per jam

    public function test_batas_10_per_jam_per_ip_menolak_permintaan_ke_11_dengan_pesan_ramah(): void
    {
        $course = $this->course();
        RateLimiter::clear('ih-ip:127.0.0.1');
        $start = now()->copy();

        // 10 permintaan sah selama ~2 menit (maksimal 5 per menit), email dan instansi berbeda.
        for ($i = 0; $i < 10; $i++) {
            Carbon::setTestNow($start->copy()->addSeconds($i * 13));
            $this->submit($course, ['email' => "u{$i}@maju.test", 'organization' => "PT {$i}", '_started' => $this->token(30)])->assertSessionMissing('errors');
        }

        Carbon::setTestNow($start->copy()->addSeconds(10 * 13 + 10));                      // jendela per menit sudah baru; jendela per jam belum
        $this->submit($course, ['email' => 'u11@maju.test', 'organization' => 'PT 11', '_started' => $this->token(30)])
            ->assertRedirect(route('inhouse.create', $course->slug))->assertSessionHasErrors('throttle');

        $this->assertSame(10, InhouseRequest::count());
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('throttle'));
        $this->assertStringContainsString('menit', session('errors')->first('throttle'));

        // IP lain tidak terdampak.
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])->submit($course, ['email' => 'lain@maju.test', 'organization' => 'PT Lain', '_started' => $this->token(30)])->assertSessionMissing('errors');

        // Sejam kemudian jendela baru: sah lagi.
        Carbon::setTestNow($start->copy()->addSeconds(3601));
        $this->submit($course, ['email' => 'baru@maju.test', 'organization' => 'PT Baru', '_started' => $this->token(30)])->assertSessionMissing('errors');
        $this->assertSame(12, InhouseRequest::count());
    }

    public function test_batas_per_menit_5_tetap_berlaku_dan_konstanta_per_jam_adalah_10(): void
    {
        $this->assertSame(10, AppServiceProvider::INHOUSE_MAX_PER_HOUR);
        $course = $this->course();

        for ($i = 0; $i < 5; $i++) {
            $this->submit($course, ['email' => "m{$i}@maju.test", 'organization' => "PT {$i}"])->assertSessionMissing('errors');
        }

        $this->submit($course, ['email' => 'm6@maju.test', 'organization' => 'PT 6'])->assertSessionHasErrors('throttle');
        $this->assertSame(5, InhouseRequest::count());
    }

    // ------------------------------------------------------------ E8-1: umur penanda waktu

    public static function umurPenanda(): array
    {
        return [
            'baru lewat batas bawah' => [3, true],
            'satu jam' => [3600, true],
            'tepat 2 jam' => [7200, true],
            '2 jam lebih 1 detik' => [7201, false],
            'sehari' => [86400, false],
        ];
    }

    #[DataProvider('umurPenanda')]
    public function test_penanda_waktu_form_in_house_berlaku_dua_jam(int $age, bool $accepted): void
    {
        $course = $this->course();

        $response = $this->submit($course, ['_started' => $this->token($age)]);

        if ($accepted) {
            $response->assertSessionHas('inhouse.sent');
            $this->assertSame(1, InhouseRequest::count());

            return;
        }

        $response->assertRedirect(route('inhouse.create', $course->slug))->assertSessionHasErrors('throttle')->assertSessionHasInput('organization', 'PT Maju Bersama');
        $this->assertSame(FormGuard::EXPIRED_MESSAGE, session('errors')->first('throttle'));
        $this->assertSame(0, InhouseRequest::count());
        Notification::assertNothingSent();
    }

    public function test_penanda_kedaluwarsa_diganti_baru_di_form_dan_kirim_ulang_berhasil(): void
    {
        $course = $this->course();
        $old = $this->token(8000);

        $this->submit($course, ['_started' => $old])->assertSessionHasErrors('throttle');

        $html = $this->get(route('inhouse.create', $course->slug))->assertOk()->getContent();
        $this->assertStringNotContainsString('value="'.e($old).'"', $html);                // penanda lama tidak dipakai lagi
        $this->assertStringContainsString('value="PT Maju Bersama"', $html);               // isian utuh
        $this->assertStringContainsString('Formulir ini sudah terlalu lama terbuka', $html);
        preg_match('/name="_started" value="([^"]+)"/', $html, $m);
        $fresh = html_entity_decode($m[1]);

        // Penanda baru dipakai setelah > 2 detik: kirim ulang berhasil.
        Carbon::setTestNow(now()->addSeconds(5));
        $this->submit($course, ['_started' => $fresh])->assertSessionHas('inhouse.sent');
        $this->assertSame(1, InhouseRequest::count());
    }

    public function test_honeypot_terisi_dengan_penanda_kedaluwarsa_tetap_bot_diam_diam(): void
    {
        $course = $this->course();

        $this->submit($course, ['website' => 'http://spam.test', '_started' => $this->token(9000)])->assertSessionHasNoErrors()->assertSessionMissing('inhouse.sent');

        $this->assertSame(0, InhouseRequest::count());
    }

    public function test_penanda_dikirim_ulang_tanpa_batas_umur_tidak_lagi_bisa_dipakai_massal(): void
    {
        // Skrip yang memanen SATU penanda dan memakainya terus: setelah 2 jam semua permintaannya ditolak, tanpa baris dan tanpa email.
        $course = $this->course();
        $harvested = $this->token(0);

        Carbon::setTestNow(now()->addSeconds(30));
        $this->submit($course, ['_started' => $harvested, 'email' => 'a@maju.test', 'organization' => 'PT A'])->assertSessionHas('inhouse.sent');

        Carbon::setTestNow(now()->addHours(3));
        foreach (['b', 'c', 'd'] as $n) {
            $this->submit($course, ['_started' => $harvested, 'email' => "{$n}@maju.test", 'organization' => "PT {$n}"])->assertSessionHasErrors('throttle');
        }

        $this->assertSame(1, InhouseRequest::count());
        Notification::assertSentOnDemandTimes(InhouseRequestNotification::class, 1);
    }

    // ------------------------------------------------------------ FormGuard

    private function requestWith(array $input, array $old = []): Request
    {
        $request = Request::create('/x', 'POST', $input);
        $request->setLaravelSession(app('session')->driver());
        if ($old !== []) {
            $request->session()->flash('_old_input', $old);
            $request->session()->ageFlashData();
        }

        return $request;
    }

    public static function pemeriksaan(): array
    {
        return [
            '1 detik: bot' => [1, '', FormGuard::BOT],
            '2 detik: ok' => [2, '', FormGuard::OK],
            '2 jam: ok' => [7200, '', FormGuard::OK],
            '2 jam 1 detik: kedaluwarsa' => [7201, '', FormGuard::EXPIRED],
            'honeypot + kedaluwarsa: bot' => [7201, 'x', FormGuard::BOT],
            'honeypot + baik: bot' => [30, 'x', FormGuard::BOT],
        ];
    }

    #[DataProvider('pemeriksaan')]
    public function test_formguard_check(int $age, string $honeypot, string $expected): void
    {
        $this->assertSame($expected, FormGuard::check($this->requestWith(['website' => $honeypot, '_started' => $this->token($age)])));
    }

    public function test_formguard_penanda_hilang_rusak_atau_di_masa_depan_adalah_bot(): void
    {
        $this->assertSame(FormGuard::BOT, FormGuard::check($this->requestWith(['website' => ''])));
        $this->assertSame(FormGuard::BOT, FormGuard::check($this->requestWith(['website' => '', '_started' => 'dipalsukan'])));
        $this->assertSame(FormGuard::BOT, FormGuard::check($this->requestWith(['website' => '', '_started' => Crypt::encryptString((string) now()->addHour()->timestamp)])));
        $this->assertTrue(FormGuard::looksLikeBot($this->requestWith(['website' => 'x', '_started' => $this->token(30)])));
        $this->assertFalse(FormGuard::looksLikeBot($this->requestWith(['website' => '', '_started' => $this->token(9000)])));      // kedaluwarsa bukan bot
    }

    public function test_formguard_mark_mempertahankan_penanda_sah_dan_mengganti_yang_kedaluwarsa_rusak_atau_di_masa_depan(): void
    {
        $valid = $this->token(600);
        $this->assertSame($valid, FormGuard::mark($this->requestWith([], ['_started' => $valid])));

        foreach ([$this->token(7201), $this->token(86400), Crypt::encryptString((string) now()->addHour()->timestamp), 'rusak'] as $bad) {
            $mark = FormGuard::mark($this->requestWith([], ['_started' => $bad]));
            $this->assertNotSame($bad, $mark);
            $this->assertSame((string) now()->timestamp, Crypt::decryptString($mark));
        }
    }

    // ------------------------------------------------------------ Form tamu E1: umur penanda yang sama

    private function e1Form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Rina Kusuma', 'email' => 'rina@example.test', 'phone' => '812 3456 7890', 'elearning_ack' => '1',
            'website' => '', '_started' => $this->token(30),
        ], $overrides);
    }

    public function test_form_tamu_e1_menolak_penanda_lebih_tua_dari_2_jam_dengan_pesan_ramah_dan_isian_utuh(): void
    {
        $course = $this->course();
        $old = $this->token(7201);

        $this->post('/checkout/'.$course->slug.'/tamu', $this->e1Form(['_started' => $old]))
            ->assertRedirect(route('checkout.show', $course->slug))->assertSessionHasErrors('throttle')->assertSessionHasInput('name', 'Rina Kusuma');

        $this->assertSame(FormGuard::EXPIRED_MESSAGE, session('errors')->first('throttle'));
        $this->assertSame(0, User::where('email', 'rina@example.test')->count());

        $html = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();
        $this->assertStringContainsString('data-throttle-message', $html);
        $this->assertStringContainsString('value="Rina Kusuma"', $html);
        $this->assertStringNotContainsString('value="'.e($old).'"', $html);                // penanda baru diterbitkan
    }

    public function test_form_tamu_e1_masih_menerima_penanda_1_jam_dan_bot_tetap_diam_diam(): void
    {
        $course = $this->course();

        $this->post('/checkout/'.$course->slug.'/tamu', $this->e1Form(['_started' => $this->token(3600)]))->assertSessionHasNoErrors();
        $this->assertSame(1, User::where('email', 'rina@example.test')->count());

        $this->post('/checkout/'.$course->slug.'/tamu', $this->e1Form(['email' => 'bot@example.test', 'website' => 'http://spam.test', '_started' => $this->token(9000)]))
            ->assertSessionHasNoErrors();
        $this->assertSame(0, User::where('email', 'bot@example.test')->count());
    }

    // ------------------------------------------------------------ MINOR: ekspor CSV

    private function seedRow(): InhouseRequest
    {
        return InhouseRequest::create(['course_id' => null, 'course_title' => 'Professional Trainer', 'name' => 'Andi', 'organization' => 'PT Alfa', 'participants' => 10, 'phone' => '6281111111111', 'email' => 'andi@alfa.test']);
    }

    public function test_ekspor_csv_dengan_pencarian_panjang_dipotong_bukan_galat(): void
    {
        $this->seedRow();
        $admin = $this->makeUser('admin');

        // Pencarian 250 karakter: tidak lagi galat validasi.
        $long = $this->actingAs($admin)->get(route('admin.inhouse-requests.export', ['q' => str_repeat('a', 250)]))->assertOk()->assertSessionHasNoErrors();
        $this->assertStringContainsString('Instansi', $long->streamedContent());
        $this->assertStringNotContainsString('PT Alfa', $long->streamedContent());

        // Spasi berlebih dipangkas dulu, jadi pencarian yang sah tetap cocok.
        $padded = $this->actingAs($admin)->get(route('admin.inhouse-requests.export', ['q' => 'alfa'.str_repeat(' ', 200)]))->assertOk()->streamedContent();
        $this->assertStringContainsString('PT Alfa', $padded);
    }

    public function test_kolom_cari_admin_dibatasi_100_dan_tautan_ekspor_tidak_memuat_lebih_dari_itu(): void
    {
        $this->seedRow();
        $admin = $this->makeUser('admin');

        $component = Livewire::actingAs($admin)->test(\App\Livewire\Admin\InhouseRequestManager::class)->set('search', str_repeat('a', 150));
        $html = $component->html();

        $this->assertStringContainsString('maxlength="100"', $html);
        $this->assertStringContainsString('q='.str_repeat('a', 100).'"', str_replace('&amp;', '&', $html));
        $this->assertStringNotContainsString(str_repeat('a', 101), $html);
        $component->assertOk();
    }

    public function test_telepon_di_csv_berupa_teks_62_tanpa_apostrof_dan_tanpa_plus(): void
    {
        $this->seedRow();
        $admin = $this->makeUser('admin');

        $body = $this->actingAs($admin)->get(route('admin.inhouse-requests.export'))->streamedContent();

        $this->assertStringContainsString('WhatsApp (62...)', $body);
        $this->assertStringContainsString('62 811 1111 1111', $body);
        $this->assertStringNotContainsString("'+62", $body);
        $this->assertStringNotContainsString("'62", $body);
        $this->assertStringNotContainsString('+62', $body);
    }
}
