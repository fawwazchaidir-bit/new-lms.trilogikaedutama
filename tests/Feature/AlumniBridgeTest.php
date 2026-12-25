<?php

namespace Tests\Feature;

use App\Livewire\Admin\AlumniCodeChecker;
use App\Livewire\Course\Completion;
use App\Models\AlumniCode;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LeadRequest;
use App\Models\LessonProgress;
use App\Models\User;
use App\Notifications\BatchNotifyRequestNotification;
use App\Services\AlumniCodeService;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E13): halaman jembatan program BNSP di halaman selesai, kode alumni (dibuat sekali saat sertifikat terbit, API untuk web
 * utama tanpa data pribadi, halaman admin) dan "Kabari saya" (lead_requests idempoten, email ke SALES_EMAIL lewat antrean, Lead).
 */
class AlumniBridgeTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const KEY = 'kunci-uji-e13';
    private const BNSP = 'https://trilogikaedutama.id/pelatihan-dan-sertifikasi/professional-trainer';
    private const CODE_FORMAT = '/^ALM-[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{8}$/';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config([
            'services.lms.api_key' => self::KEY,
            'program_pages.alumni_codes_redeemable' => true,
            'program_pages.alumni_code_valid_days' => 90,
            'program_pages.sales_email' => 'sales@trilogika.test',
            'program_pages.admin_whatsapp' => '',
            'tracking.meta.pixel_id' => null,
            'tracking.meta.capi_token' => null,
        ]);
    }

    private function course(array $attributes = []): Course
    {
        $course = $this->makeCourse(null, array_merge([
            'title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000,
            'related_certification_url' => self::BNSP, 'alumni_discount_percent' => 15,
        ], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    /** Sertifikat terbit lewat model (kait penerbitan kode alumni berjalan di sini). */
    private function graduate(?User $user = null, ?Course $course = null, string $code = 'LMS-2026-00100'): Certificate
    {
        $user ??= $this->makeUser('student');
        $course ??= $this->course();
        $this->enroll($user, $course);

        // Syarat kelulusan terpenuhi (halaman selesai hanya terbuka untuk lulusan): semua materi selesai dan nilai lulus.
        foreach ($course->lessons()->get() as $lesson) {
            LessonProgress::firstOrCreate(['user_id' => $user->id, 'lesson_id' => $lesson->id], ['is_completed' => true, 'completed_at' => now()]);
        }
        CourseGrade::updateOrCreate(['user_id' => $user->id, 'course_id' => $course->id], ['final_score' => 90, 'grade' => 'Very Good', 'passed' => true, 'calculated_at' => now()]);

        return Certificate::create([
            'user_id' => $user->id, 'course_id' => $course->id, 'certificate_code' => $code, 'uuid' => (string) Str::uuid(),
            'status' => 'published', 'issued_at' => now(), 'final_score' => 90, 'grade' => 'Very Good',
        ]);
    }

    private function api(string $uri, array $data, bool $withKey = true)
    {
        return $this->postJson($uri, $data, $withKey ? ['X-API-KEY' => self::KEY] : []);
    }

    // ------------------------------------------------------------ Kode dibuat sekali saat sertifikat terbit

    public function test_kode_alumni_dibuat_saat_sertifikat_terbit_dengan_format_persen_dan_masa_berlaku(): void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');
        config(['program_pages.alumni_code_valid_days' => 30]);

        $certificate = $this->graduate();
        $code = AlumniCode::where('user_id', $certificate->user_id)->firstOrFail();

        $this->assertMatchesRegularExpression(self::CODE_FORMAT, $code->code);
        $this->assertSame(15, $code->percent);
        $this->assertEquals(Carbon::parse('2027-01-21 10:00:00'), $code->expires_at);
        $this->assertSame($certificate->course_id, $code->course_id);
        $this->assertNull($code->redeemed_at);

        Carbon::setTestNow();
    }

    public function test_kode_dibuat_tepat_sekali_per_pengguna_per_kursus(): void
    {
        $certificate = $this->graduate();
        $service = app(AlumniCodeService::class);
        $first = AlumniCode::firstOrFail();

        $this->assertSame($first->id, $service->issueFor($certificate)->id);
        $this->assertSame($first->id, $service->issueFor($certificate->fresh())->id);
        $this->assertSame(1, AlumniCode::count());
        $this->assertTrue(Schema::hasIndex('alumni_codes', ['user_id', 'course_id'], 'unique'));
    }

    public function test_tidak_ada_kode_bila_kursus_tanpa_potongan_atau_sertifikat_belum_terbit(): void
    {
        $this->graduate(null, $this->course(['alumni_discount_percent' => null, 'slug' => 'tanpa-potongan']), 'LMS-2026-00101');
        $this->graduate(null, $this->course(['alumni_discount_percent' => 0, 'slug' => 'nol-persen']), 'LMS-2026-00102');
        $this->graduate(null, $this->course(['alumni_discount_percent' => 60, 'slug' => 'terlalu-besar']), 'LMS-2026-00103');

        $user = $this->makeUser('student');
        $course = $this->course(['slug' => 'draft-cert']);
        Certificate::create(['user_id' => $user->id, 'course_id' => $course->id, 'certificate_code' => 'LMS-2026-00104', 'uuid' => (string) Str::uuid(), 'status' => 'draft', 'issued_at' => now()]);

        $this->assertSame(0, AlumniCode::count());
    }

    public function test_kode_acak_unik_dan_tidak_diturunkan_dari_data_peserta(): void
    {
        $service = app(AlumniCodeService::class);
        $method = new \ReflectionMethod($service, 'randomCode');

        $codes = array_map(fn () => $method->invoke($service), range(1, 500));

        $this->assertCount(500, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression(self::CODE_FORMAT, $code);
        }
    }

    public function test_gagal_membuat_kode_tidak_menggagalkan_sertifikat(): void
    {
        $this->mock(AlumniCodeService::class, fn ($mock) => $mock->shouldReceive('issueFor')->andThrow(new \RuntimeException('boom')));
        Log::spy();

        $certificate = $this->graduate();

        $this->assertNotNull($certificate->fresh());
        $this->assertSame(0, AlumniCode::count());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => $message === 'alumni_code.issue_failed');
    }

    public function test_kode_dibuat_lewat_penerbitan_sertifikat_sungguhan_dan_membuka_halaman_tidak_membuat_kode(): void
    {
        $student = $this->makeUser('student');
        $course = $this->course();
        $this->enroll($student, $course);
        $lesson = $course->lessons()->firstOrFail();
        LessonProgress::create(['user_id' => $student->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => now()]);
        CourseGrade::create(['user_id' => $student->id, 'course_id' => $course->id, 'final_score' => 88, 'grade' => 'Good', 'passed' => true, 'calculated_at' => now()]);

        $certificate = app(CertificateService::class)->generateCertificate($student->id, $course->id);
        // generateCertificate menghitung ulang nilai (tanpa post-test/kuis = 0): pulihkan nilai lulus agar halaman selesai terbuka.
        CourseGrade::where('user_id', $student->id)->where('course_id', $course->id)->update(['final_score' => 88, 'passed' => true]);

        $this->assertSame(1, AlumniCode::where('user_id', $student->id)->count());
        $before = AlumniCode::firstOrFail()->code;

        $this->actingAs($student)->get(route('course.completed', $course->slug))->assertOk();
        $this->actingAs($student)->get(route('course.completed', $course->slug))->assertOk();
        $this->assertSame([$before], AlumniCode::pluck('code')->all());
        $this->assertNotNull($certificate);
    }

    public function test_lulusan_lama_tanpa_kode_tidak_mendapat_kode_saat_halaman_dibuka(): void
    {
        $course = $this->course(['alumni_discount_percent' => null]);
        $certificate = $this->graduate(null, $course);
        $course->update(['alumni_discount_percent' => 20]);                   // potongan baru diaktifkan SESUDAH sertifikat terbit

        $this->actingAs($certificate->user)->get(route('course.completed', $course->slug))->assertOk()->assertDontSee('data-alumni-code', false);

        $this->assertSame(0, AlumniCode::count());
    }

    // ------------------------------------------------------------ API untuk web utama

    public function test_api_tanpa_kunci_ditolak_dan_tidak_menyentuh_data(): void
    {
        $this->graduate();
        $code = AlumniCode::firstOrFail()->code;

        $this->api('/api/v1/alumni-codes/validate', ['code' => $code], false)->assertStatus(401);
        $this->api('/api/v1/alumni-codes/redeem', ['code' => $code, 'reference' => 'WEB-1'], false)->assertStatus(401);
        $this->postJson('/api/v1/alumni-codes/redeem', ['code' => $code, 'reference' => 'WEB-1'], ['X-API-KEY' => 'salah'])->assertStatus(401);

        $this->assertNull(AlumniCode::firstOrFail()->redeemed_at);
    }

    public function test_validate_mengembalikan_status_persen_masa_berlaku_dan_program_tanpa_data_pribadi(): void
    {
        $certificate = $this->graduate();
        $row = AlumniCode::firstOrFail();

        $response = $this->api('/api/v1/alumni-codes/validate', ['code' => ' '.strtolower($row->code).' '])->assertOk();

        $response->assertJson(['success' => true, 'valid' => true, 'status' => 'valid', 'percent' => 15, 'program' => 'Professional Trainer']);
        $this->assertSame($row->expires_at->toIso8601String(), $response->json('expires_at'));
        $raw = $response->getContent();
        foreach ([$certificate->user->name, $certificate->user->email, (string) $certificate->uuid, 'user_id', 'email', 'name"'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw, $secret);
        }
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_validate_untuk_kode_tidak_dikenal_dipakai_dan_kedaluwarsa(): void
    {
        $this->graduate();
        $row = AlumniCode::firstOrFail();

        $this->api('/api/v1/alumni-codes/validate', ['code' => 'ALM-TIDAKADA'])->assertOk()->assertJson(['valid' => false, 'status' => 'not_found', 'percent' => null]);

        $row->update(['redeemed_at' => now(), 'redeemed_ref' => 'WEB-9']);
        $this->api('/api/v1/alumni-codes/validate', ['code' => $row->code])->assertJson(['valid' => false, 'status' => 'redeemed']);

        $row->update(['redeemed_at' => null, 'redeemed_ref' => null, 'expires_at' => now()->subMinute()]);
        $this->api('/api/v1/alumni-codes/validate', ['code' => $row->code])->assertJson(['valid' => false, 'status' => 'expired']);

        $this->api('/api/v1/alumni-codes/validate', [])->assertStatus(422);
    }

    public function test_redeem_idempoten_untuk_referensi_yang_sama_dan_ditolak_untuk_referensi_lain(): void
    {
        $this->graduate();
        $code = AlumniCode::firstOrFail()->code;

        $this->api('/api/v1/alumni-codes/redeem', ['code' => $code, 'reference' => 'WEB-2026-001'])
            ->assertOk()->assertJson(['success' => true, 'status' => 'redeemed', 'repeated' => false, 'percent' => 15]);
        $firstTime = AlumniCode::firstOrFail()->redeemed_at;

        // Referensi sama (ulang karena timeout, dst.): tetap sukses, tidak ada yang berubah.
        $this->api('/api/v1/alumni-codes/redeem', ['code' => $code, 'reference' => 'WEB-2026-001'])
            ->assertOk()->assertJson(['success' => true, 'status' => 'redeemed', 'repeated' => true]);
        $this->assertEquals($firstTime, AlumniCode::firstOrFail()->redeemed_at);

        // Referensi lain: ditolak, referensi pertama tetap.
        $this->api('/api/v1/alumni-codes/redeem', ['code' => $code, 'reference' => 'WEB-2026-002'])
            ->assertStatus(409)->assertJson(['success' => false, 'status' => 'already_redeemed']);
        $this->assertSame('WEB-2026-001', AlumniCode::firstOrFail()->redeemed_ref);
    }

    public function test_redeem_kode_kedaluwarsa_tidak_dikenal_dan_masukan_tidak_sah(): void
    {
        $this->graduate();
        $row = AlumniCode::firstOrFail();
        $row->update(['expires_at' => now()->subSecond()]);

        $this->api('/api/v1/alumni-codes/redeem', ['code' => $row->code, 'reference' => 'WEB-3'])->assertStatus(410)->assertJson(['status' => 'expired']);
        $this->api('/api/v1/alumni-codes/redeem', ['code' => 'ALM-TIDAKADA', 'reference' => 'WEB-3'])->assertStatus(404)->assertJson(['status' => 'not_found']);
        $this->api('/api/v1/alumni-codes/redeem', ['code' => $row->code])->assertStatus(422);
        $this->api('/api/v1/alumni-codes/redeem', ['code' => $row->code, 'reference' => 'x'])->assertStatus(422);
        $this->assertNull($row->fresh()->redeemed_at);
    }

    public function test_api_dibatasi_laju_dan_tidak_membuka_pengguna_lain(): void
    {
        $this->graduate();

        $statuses = [];
        foreach (range(1, 62) as $i) {
            $statuses[] = $this->api('/api/v1/alumni-codes/validate', ['code' => 'ALM-TEBAK'.$i])->status();
        }

        $this->assertSame(429, end($statuses));
        $this->assertCount(60, array_filter($statuses, fn ($s) => $s === 200));
    }

    // ------------------------------------------------------------ Halaman admin

    public function test_halaman_admin_memeriksa_dan_menandai_kode_dipakai_hanya_untuk_admin(): void
    {
        $certificate = $this->graduate();
        $code = AlumniCode::firstOrFail()->code;
        $admin = $this->makeUser('admin');

        $this->actingAs($this->makeUser('student'))->get(route('admin.alumni-codes.index'))->assertForbidden();

        $component = Livewire::actingAs($admin)->test(AlumniCodeChecker::class);
        $component->set('code', strtolower($code))->call('check')
            ->assertSeeHtml('data-status="valid"')->assertSee($certificate->user->name)->assertSee('15%');

        $component->set('reference', 'WEB-77')->call('redeem')->assertSee('Kode ditandai dipakai')->assertSeeHtml('data-status="redeemed"');
        $this->assertSame('WEB-77', AlumniCode::firstOrFail()->redeemed_ref);

        $component->set('code', 'ALM-TIDAKADA')->call('check')->assertSeeHtml('data-status="not_found"');
        Livewire::actingAs($this->makeUser('student'))->test(AlumniCodeChecker::class)->assertForbidden();
    }

    // ------------------------------------------------------------ Halaman selesai (jembatan)

    private function page(Certificate $certificate)
    {
        return Livewire::actingAs($certificate->user)->test(Completion::class, ['course' => $certificate->course]);
    }

    public function test_halaman_selesai_menampilkan_unduh_sertifikat_tombol_bnsp_ber_utm_dan_kode_alumni(): void
    {
        $certificate = $this->graduate();
        $code = AlumniCode::firstOrFail();

        $html = $this->actingAs($certificate->user)->get(route('course.completed', $certificate->course->slug))->assertOk()->getContent();

        $this->assertStringContainsString('data-download-certificate', $html);
        $this->assertStringContainsString(route('certificate.pdf', $certificate->uuid), $html);
        $this->assertStringContainsString('data-bnsp-link', $html);
        $this->assertStringContainsString('utm_source=lms&amp;utm_medium=completion&amp;utm_campaign=professional-trainer', $html);
        $this->assertStringContainsString($code->code, $html);
        $this->assertStringContainsString('15%', $html);
        $this->assertStringContainsString('Sebutkan kode ini ke admin saat mendaftar', $html);
        $this->assertStringContainsString('data-notify-me', $html);
    }

    public function test_kode_alumni_tampil_walau_saklar_mati_karena_masa_berlakunya_sudah_berjalan(): void
    {
        // Keputusan pemilik 18 Des 2026 (audit E13-1): saklar hanya mengatur JANJI di halaman program, bukan tampilnya kode milik lulusan.
        config(['program_pages.alumni_codes_redeemable' => false]);
        $certificate = $this->graduate();

        $html = $this->actingAs($certificate->user)->get(route('course.completed', $certificate->course->slug))->assertOk()->getContent();

        $this->assertStringContainsString('data-alumni-code', $html);
        $this->assertStringContainsString(AlumniCode::firstOrFail()->code, $html);
        $this->assertStringContainsString('data-bnsp-link', $html);
        $this->assertStringContainsString('data-notify-me', $html);
    }

    public function test_status_kode_dipakai_dan_kedaluwarsa_ditampilkan_tanpa_menampilkan_kodenya(): void
    {
        $certificate = $this->graduate();
        $row = AlumniCode::firstOrFail();

        $row->update(['redeemed_at' => now(), 'redeemed_ref' => 'WEB-1']);
        $html = $this->actingAs($certificate->user)->get(route('course.completed', $certificate->course->slug))->getContent();
        $this->assertStringContainsString('data-alumni-status="redeemed"', $html);
        $this->assertStringContainsString('sudah dipakai', $html);
        $this->assertStringNotContainsString($row->code, $html);

        $row->update(['redeemed_at' => null, 'redeemed_ref' => null, 'expires_at' => now()->subDay()]);
        $html = $this->actingAs($certificate->user)->get(route('course.completed', $certificate->course->slug))->getContent();
        $this->assertStringContainsString('data-alumni-status="expired"', $html);
        $this->assertStringNotContainsString($row->code, $html);
    }

    public function test_kode_milik_orang_lain_tidak_pernah_tampil_dan_tanpa_program_bnsp_tidak_ada_blok_jembatan(): void
    {
        $mine = $this->graduate(null, null, 'LMS-2026-00110');
        $theirs = $this->graduate(null, $mine->course, 'LMS-2026-00111');
        $theirCode = AlumniCode::where('user_id', $theirs->user_id)->firstOrFail()->code;

        $html = $this->actingAs($mine->user)->get(route('course.completed', $mine->course->slug))->getContent();
        $this->assertStringNotContainsString($theirCode, $html);

        $plain = $this->graduate(null, $this->course(['related_certification_url' => null, 'alumni_discount_percent' => null, 'slug' => 'tanpa-bnsp']), 'LMS-2026-00112');
        $html = $this->actingAs($plain->user)->get(route('course.completed', $plain->course->slug))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-bridge', $html);
        $this->assertStringNotContainsString('data-notify-me', $html);
    }

    // ------------------------------------------------------------ "Kabari saya"

    public function test_kabari_saya_menyimpan_satu_permintaan_dan_mengirim_satu_email_ke_sales(): void
    {
        $certificate = $this->graduate();
        $certificate->user->forceFill(['phone' => '0812 3456 7890'])->save();

        $page = $this->page($certificate);
        $page->call('notifyMe')->assertSet('notified', true)->assertSee('Terima kasih, kami akan mengabari Anda');
        $page->call('notifyMe');                                              // klik ganda
        Livewire::actingAs($certificate->user)->test(Completion::class, ['course' => $certificate->course])->assertSet('notified', true)->assertDontSeeHtml('data-notify-me');

        $this->assertSame(1, LeadRequest::count());
        $lead = LeadRequest::firstOrFail();
        $this->assertSame('batch_notify', $lead->type);
        $this->assertSame($certificate->user->name, $lead->name);
        $this->assertSame($certificate->user->email, $lead->email);
        $this->assertSame('6281234567890', $lead->whatsapp);
        $this->assertNotNull($lead->requested_at);
        $this->assertNotNull($lead->notified_at);

        Notification::assertSentOnDemandTimes(BatchNotifyRequestNotification::class, 1);
        Notification::assertSentOnDemand(BatchNotifyRequestNotification::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'sales@trilogika.test');
        $this->assertTrue(Schema::hasIndex('lead_requests', ['type', 'user_id', 'course_id'], 'unique'));
    }

    public function test_email_sales_berisi_data_yang_diberikan_peserta_dan_di_escape(): void
    {
        $certificate = $this->graduate(User::factory()->create(['name' => '<b>Rina</b> Kusuma', 'email' => 'rina@example.test']));
        $this->page($certificate)->call('notifyMe');
        $lead = LeadRequest::firstOrFail();

        $mail = (new BatchNotifyRequestNotification($lead))->toMail(new \Illuminate\Notifications\AnonymousNotifiable);
        $html = (string) $mail->render();

        $this->assertStringContainsString('Permintaan kabar jadwal batch - Professional Trainer', $mail->subject);
        $this->assertStringContainsString('rina@example.test', $html);
        $this->assertStringContainsString('Professional Trainer', $html);
        $this->assertStringNotContainsString('<b>Rina</b>', $html);
        $this->assertTrue(is_subclass_of(BatchNotifyRequestNotification::class, \Illuminate\Contracts\Queue\ShouldQueue::class));
    }

    public function test_tanpa_sales_email_permintaan_tetap_tersimpan_tanpa_email(): void
    {
        config(['program_pages.sales_email' => '']);
        Log::spy();
        $certificate = $this->graduate();

        $this->page($certificate)->call('notifyMe')->assertSet('notified', true);

        $this->assertSame(1, LeadRequest::count());
        $this->assertNull(LeadRequest::firstOrFail()->notified_at);
        Notification::assertNothingSent();
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => $message === 'lead_request.sales_email_not_configured');
    }

    public function test_kabari_saya_hanya_untuk_lulusan_dan_kursus_dengan_program_bnsp(): void
    {
        $certificate = $this->graduate();
        $stranger = $this->makeUser('student');
        $this->enroll($stranger, $certificate->course);

        // Peserta tanpa sertifikat tidak bisa memanggil aksi walau halaman dimuat sebagai lulusan lain.
        $component = Livewire::actingAs($certificate->user)->test(Completion::class, ['course' => $certificate->course]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($stranger);
        $component->call('notifyMe')->assertForbidden();
        $this->assertSame(0, LeadRequest::count());

        $plain = $this->graduate(null, $this->course(['related_certification_url' => null, 'slug' => 'tanpa-bnsp-2']), 'LMS-2026-00120');
        Livewire::actingAs($plain->user)->test(Completion::class, ['course' => $plain->course])->call('notifyMe')->assertNotFound();
        $this->assertSame(0, LeadRequest::count());
    }

    public function test_event_lead_server_side_dengan_dan_tanpa_persetujuan_cookie(): void
    {
        config(['tracking.meta.pixel_id' => '123456789', 'tracking.meta.capi_token' => 'token-uji']);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);

        foreach ([true, false] as $consented) {
            $held = $this->holdDeferred();
            $certificate = $this->graduate(null, $this->course(['slug' => 'lead-'.(int) $consented]), 'LMS-2026-0013'.(int) $consented);
            $component = $consented ? Livewire::withCookie('te_consent', 'granted') : Livewire::withCookie('te_consent', 'denied');
            $component->actingAs($certificate->user)->test(Completion::class, ['course' => $certificate->course])->call('notifyMe');

            $this->assertCount(1, $held->held);
            foreach ($held->held as $callback) {
                $callback();
            }
        }

        $events = [];
        Http::assertSentCount(2);
        Http::assertSent(function ($request) use (&$events) {
            $events[] = $request->data()['data'][0];

            return true;
        });

        [$withConsent, $without] = $events;
        $this->assertSame('Lead', $withConsent['event_name']);
        $this->assertSame('website', $withConsent['action_source']);
        $this->assertArrayHasKey('em', $withConsent['user_data']);
        $this->assertSame('other', $without['action_source']);
        $this->assertSame(['external_id'], array_keys($without['user_data']));        // tanpa persetujuan: tanpa data pribadi
        foreach ($events as $event) {
            $this->assertMatchesRegularExpression('/^lead-request-\d+$/', $event['event_id']);
            $this->assertStringNotContainsString('@', json_encode($event));            // tidak ada email mentah
        }
    }

    public function test_klik_ganda_tidak_menggandakan_event_lead(): void
    {
        config(['tracking.meta.pixel_id' => '123456789', 'tracking.meta.capi_token' => 'token-uji']);
        $held = $this->holdDeferred();
        $certificate = $this->graduate();

        $page = $this->page($certificate);
        $page->call('notifyMe')->call('notifyMe');

        $this->assertCount(1, $held->held);
    }

    // ------------------------------------------------------------ Struktur data

    public function test_tabel_baru_aditif(): void
    {
        $this->assertTrue(Schema::hasTable('alumni_codes'));
        $this->assertTrue(Schema::hasTable('lead_requests'));
        $this->assertTrue(Schema::hasColumns('alumni_codes', ['user_id', 'course_id', 'code', 'percent', 'expires_at', 'redeemed_at', 'redeemed_ref']));
        $this->assertTrue(Schema::hasColumns('lead_requests', ['type', 'user_id', 'course_id', 'name', 'email', 'whatsapp', 'requested_at']));
        $this->assertFalse(Schema::hasColumn('promo_codes', 'redeemed_ref'));      // kode alumni tidak bercampur dengan promo_codes
    }
}
