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
use App\Models\LessonProgress;
use App\Models\User;
use App\Notifications\CourseCompletedNotification;
use App\Services\AlumniCodeService;
use App\Support\ProgramClaims;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E13), perbaikan audit #36 (docs/AUDIT-PAKET-E-PR36-39.md): kode alumni tampil di halaman selesai dan di email "Kursus selesai"
 * tanpa menunggu saklar (keputusan pemilik 18 Des 2026, E13-1), penukaran admin memakai kode hasil pemeriksaan yang terkunci (E13-2),
 * kode dibuat SESUDAH commit transaksi sertifikat, dan jejak audit penukaran (redeemed_by + log).
 */
class AlumniBridgeAuditFixesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const BNSP = 'https://trilogikaedutama.id/pelatihan-dan-sertifikasi/professional-trainer';
    private const KEY = 'kunci-uji-e13';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.lms.api_key' => self::KEY,
            'program_pages.alumni_codes_redeemable' => false,        // saklar MATI: inti keputusan E13-1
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

    private function graduate(?User $user = null, ?Course $course = null, string $code = 'LMS-2026-00100'): Certificate
    {
        $user ??= $this->makeUser('student');
        $course ??= $this->course();
        $this->enroll($user, $course);

        foreach ($course->lessons()->get() as $lesson) {
            LessonProgress::firstOrCreate(['user_id' => $user->id, 'lesson_id' => $lesson->id], ['is_completed' => true, 'completed_at' => now()]);
        }
        CourseGrade::updateOrCreate(['user_id' => $user->id, 'course_id' => $course->id], ['final_score' => 90, 'grade' => 'Very Good', 'passed' => true, 'calculated_at' => now()]);

        return Certificate::create([
            'user_id' => $user->id, 'course_id' => $course->id, 'certificate_code' => $code, 'uuid' => (string) Str::uuid(),
            'status' => 'published', 'issued_at' => now(), 'final_score' => 90, 'grade' => 'Very Good',
        ]);
    }

    private function completionHtml(Certificate $certificate): string
    {
        return $this->actingAs($certificate->user)->get(route('course.completed', $certificate->course->slug))->assertOk()->getContent();
    }

    // ------------------------------------------------------------ E13-1: halaman selesai, saklar mati

    public function test_kode_tampil_di_halaman_selesai_dengan_teks_keputusan_pemilik_walau_saklar_mati(): void
    {
        $certificate = $this->graduate();
        $code = AlumniCode::firstOrFail();

        $html = $this->completionHtml($certificate);

        $this->assertStringContainsString('data-alumni-code-value', $html);
        $this->assertStringContainsString($code->code, $html);
        $this->assertStringContainsString('Kode potongan alumni <strong>15%</strong> untuk program Pelatihan &amp; Sertifikasi BNSP.', $html);
        $this->assertStringContainsString('Berlaku s.d. '.$code->expires_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y').'.', $html);
        $this->assertStringContainsString('Sebutkan kode ini ke admin saat mendaftar.', $html);
        $this->assertStringContainsString('data-bnsp-link', $html);                                               // tombol ke program BNSP (UTM tetap)
        $this->assertStringContainsString('utm_source=lms&amp;utm_medium=completion&amp;utm_campaign=professional-trainer', $html);
    }

    public function test_saklar_mati_tidak_ada_janji_potongan_di_halaman_program_dan_saklar_nyala_janji_muncul(): void
    {
        $course = $this->course();

        $this->assertNull(ProgramClaims::alumniDiscount($course));
        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();
        $this->assertStringNotContainsString('data-alumni-claim', $html);
        $this->assertStringNotContainsString('Dapatkan kode potongan', $html);

        config(['program_pages.alumni_codes_redeemable' => true]);
        $this->assertSame(15, ProgramClaims::alumniDiscount($course)['percent']);
        $this->assertStringContainsString('Dapatkan kode potongan 15%', $this->get('/courses/'.$course->slug)->getContent());
    }

    public function test_kursus_tanpa_potongan_tidak_menampilkan_kode_atau_blok_kode(): void
    {
        $certificate = $this->graduate(null, $this->course(['alumni_discount_percent' => null, 'slug' => 'tanpa-potongan']), 'LMS-2026-00120');

        $html = $this->completionHtml($certificate);

        $this->assertSame(0, AlumniCode::count());
        $this->assertStringNotContainsString('data-alumni-code', $html);
        $this->assertStringNotContainsString('kode potongan', strtolower($html));
        $this->assertStringContainsString('data-bnsp-link', $html);                                                // jembatan BNSP biasa tetap
    }

    public function test_kode_tetap_tampil_walau_kursus_tidak_punya_tautan_bnsp_tanpa_tombol_dan_kabari_saya(): void
    {
        $certificate = $this->graduate(null, $this->course(['related_certification_url' => null, 'slug' => 'tanpa-tautan']), 'LMS-2026-00121');
        $code = AlumniCode::firstOrFail();

        $html = $this->completionHtml($certificate);

        $this->assertStringContainsString($code->code, $html);
        $this->assertStringNotContainsString('data-bnsp-link', $html);
        $this->assertStringNotContainsString('data-notify-me', $html);
    }

    public function test_kode_orang_lain_tidak_pernah_tampil_dan_status_dipakai_atau_kedaluwarsa_tidak_membocorkan_kode(): void
    {
        $mine = $this->graduate(null, null, 'LMS-2026-00130');
        $theirs = $this->graduate(null, $mine->course, 'LMS-2026-00131');
        $theirCode = AlumniCode::where('user_id', $theirs->user_id)->firstOrFail();
        $myCode = AlumniCode::where('user_id', $mine->user_id)->firstOrFail();

        $this->assertStringNotContainsString($theirCode->code, $this->completionHtml($mine));

        $myCode->update(['redeemed_at' => now(), 'redeemed_ref' => 'WEB-1']);
        $html = $this->completionHtml($mine);
        $this->assertStringContainsString('data-alumni-status="redeemed"', $html);
        $this->assertStringNotContainsString($myCode->code, $html);
    }

    // ------------------------------------------------------------ E13-1: email "Kursus selesai"

    private function mailHtml(Certificate $certificate): string
    {
        return (string) (new CourseCompletedNotification($certificate->course, $certificate))->toMail($certificate->user)->render();
    }

    public function test_email_kursus_selesai_membawa_kode_masa_berlaku_dan_tombol_bnsp_walau_saklar_mati(): void
    {
        $certificate = $this->graduate();
        $code = AlumniCode::firstOrFail();

        $html = $this->mailHtml($certificate);

        $this->assertStringContainsString('data-alumni-email', $html);
        $this->assertStringContainsString($code->code, $html);
        $this->assertStringContainsString('Kode potongan alumni 15%', $html);
        $this->assertStringContainsString('untuk program Pelatihan &amp; Sertifikasi BNSP', $html);
        $this->assertStringContainsString('Berlaku s.d. '.$code->expires_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d F Y'), $html);
        $this->assertStringContainsString('Sebutkan kode ini ke admin saat mendaftar', $html);
        $this->assertStringContainsString('Lihat Program Sertifikasi BNSP', $html);
        $this->assertStringContainsString('utm_source=lms&amp;utm_medium=email&amp;utm_campaign=professional-trainer', $html);
        $this->assertStringContainsString('Unduh Sertifikat', $html);                                              // isi lama tetap
    }

    public function test_email_tanpa_potongan_tanpa_kode_atau_kode_tidak_berlaku_tidak_memuat_bagian_alumni(): void
    {
        $plain = $this->graduate(null, $this->course(['alumni_discount_percent' => null, 'slug' => 'tanpa-potongan']), 'LMS-2026-00140');
        $this->assertStringNotContainsString('data-alumni-email', $this->mailHtml($plain));
        $this->assertStringContainsString('Unduh Sertifikat', $this->mailHtml($plain));

        $used = $this->graduate(null, $this->course(['slug' => 'dipakai']), 'LMS-2026-00141');
        $row = AlumniCode::where('user_id', $used->user_id)->firstOrFail();
        $row->update(['redeemed_at' => now(), 'redeemed_ref' => 'WEB-1']);
        $this->assertStringNotContainsString($row->code, $this->mailHtml($used));

        $expired = $this->graduate(null, $this->course(['slug' => 'kedaluwarsa']), 'LMS-2026-00142');
        $row = AlumniCode::where('user_id', $expired->user_id)->firstOrFail();
        $row->update(['expires_at' => now()->subDay()]);
        $this->assertStringNotContainsString($row->code, $this->mailHtml($expired));
    }

    public function test_email_hanya_memuat_kode_milik_penerima_sendiri(): void
    {
        $mine = $this->graduate(null, null, 'LMS-2026-00150');
        $theirs = $this->graduate(null, $mine->course, 'LMS-2026-00151');
        $theirCode = AlumniCode::where('user_id', $theirs->user_id)->firstOrFail()->code;

        $this->assertStringNotContainsString($theirCode, $this->mailHtml($mine));
    }

    public function test_email_tanpa_tautan_bnsp_tetap_memuat_kode_tanpa_tombol(): void
    {
        $certificate = $this->graduate(null, $this->course(['related_certification_url' => null, 'slug' => 'tanpa-tautan']), 'LMS-2026-00152');

        $html = $this->mailHtml($certificate);

        $this->assertStringContainsString(AlumniCode::firstOrFail()->code, $html);
        $this->assertStringNotContainsString('Lihat Program Sertifikasi BNSP', $html);
    }

    public function test_email_diantrekan_sesudah_commit_dan_kode_sudah_ada_saat_email_dikirim(): void
    {
        $this->assertInstanceOf(ShouldQueueAfterCommit::class, new CourseCompletedNotification(new Course, new Certificate));

        // Penerbitan nyata: sertifikat + notifikasi di dalam SATU transaksi (seperti CertificateService::generateCertificate). Antrean sync
        // menjalankan job tepat saat commit; kode alumni sudah dibuat lebih dulu (sama-sama sesudah commit, terdaftar lebih awal).
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enroll($user, $course);

        $sending = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSending::class, function ($event) use (&$sending) {
            if ($event->channel === 'mail' && $event->notification instanceof CourseCompletedNotification) {
                $sending[] = [
                    'codes_at_send' => AlumniCode::count(),
                    'html' => (string) $event->notification->toMail($event->notifiable)->render(),
                ];
            }
        });

        DB::transaction(function () use ($user, $course, &$sending) {
            $certificate = Certificate::create([
                'user_id' => $user->id, 'course_id' => $course->id, 'certificate_code' => 'LMS-2026-00160', 'uuid' => (string) Str::uuid(),
                'status' => 'published', 'issued_at' => now(), 'final_score' => 90, 'grade' => 'Very Good',
            ]);
            $user->notify(new CourseCompletedNotification($course, $certificate));
            $this->assertSame([], $sending, 'email tidak boleh disusun/dikirim sebelum commit');
        });

        $code = AlumniCode::where('user_id', $user->id)->firstOrFail();
        $this->assertCount(1, $sending, 'email keluar tepat sekali setelah commit');
        $this->assertSame(1, $sending[0]['codes_at_send']);                      // kode sudah ada saat email disusun
        $this->assertStringContainsString($code->code, $sending[0]['html']);
    }

    // ------------------------------------------------------------ Saran: kode dibuat sesudah commit

    public function test_kode_dibuat_sesudah_commit_bukan_di_dalam_transaksi_sertifikat(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $insideCount = null;

        DB::transaction(function () use ($user, $course, &$insideCount) {
            Certificate::create([
                'user_id' => $user->id, 'course_id' => $course->id, 'certificate_code' => 'LMS-2026-00170', 'uuid' => (string) Str::uuid(),
                'status' => 'published', 'issued_at' => now(), 'final_score' => 90, 'grade' => 'Very Good',
            ]);
            $insideCount = AlumniCode::count();
        });

        $this->assertSame(0, $insideCount);                          // belum ada kode selama transaksi berjalan
        $this->assertSame(1, AlumniCode::count());                   // ada sesudah commit
    }

    public function test_transaksi_sertifikat_yang_dibatalkan_tidak_meninggalkan_kode_yatim(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();

        try {
            DB::transaction(function () use ($user, $course) {
                Certificate::create([
                    'user_id' => $user->id, 'course_id' => $course->id, 'certificate_code' => 'LMS-2026-00171', 'uuid' => (string) Str::uuid(),
                    'status' => 'published', 'issued_at' => now(), 'final_score' => 90, 'grade' => 'Very Good',
                ]);
                throw new \RuntimeException('gagal di langkah berikutnya');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, Certificate::count());
        $this->assertSame(0, AlumniCode::count());
    }

    public function test_kegagalan_membuat_kode_tidak_menggagalkan_sertifikat_di_dalam_transaksi(): void
    {
        Log::spy();
        $this->mock(AlumniCodeService::class, fn ($mock) => $mock->shouldReceive('issueFor')->andThrow(new \RuntimeException('deadlock')));
        $user = $this->makeUser('student');
        $course = $this->course();

        DB::transaction(function () use ($user, $course) {
            Certificate::create([
                'user_id' => $user->id, 'course_id' => $course->id, 'certificate_code' => 'LMS-2026-00172', 'uuid' => (string) Str::uuid(),
                'status' => 'published', 'issued_at' => now(), 'final_score' => 90, 'grade' => 'Very Good',
            ]);
        });

        $this->assertSame(1, Certificate::count());                  // sertifikat tersimpan
        $this->assertSame(0, AlumniCode::count());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => $message === 'alumni_code.issue_failed')->once();
    }

    // ------------------------------------------------------------ E13-2: admin menukar kode hasil pemeriksaan

    private function twoCodes(): array
    {
        $a = $this->graduate(null, null, 'LMS-2026-00180');
        $b = $this->graduate(null, $a->course, 'LMS-2026-00181');

        return [AlumniCode::where('user_id', $a->user_id)->firstOrFail(), AlumniCode::where('user_id', $b->user_id)->firstOrFail()];
    }

    public function test_tandai_dipakai_menukar_kode_hasil_pemeriksaan_bukan_isian_yang_diubah(): void
    {
        [$a, $b] = $this->twoCodes();
        $admin = $this->makeUser('admin');

        $component = Livewire::actingAs($admin)->test(AlumniCodeChecker::class)->set('code', $a->code)->call('check')->assertSeeHtml('data-status="valid"');

        // Admin mengubah isian ke kode LAIN (yang juga berlaku) setelah memeriksa, lalu menekan "Tandai dipakai".
        $component->set('code', $b->code)->set('reference', 'WEB-100')->call('redeem');

        $this->assertNotNull($a->fresh()->redeemed_at);                    // yang ditampilkan
        $this->assertSame('WEB-100', $a->fresh()->redeemed_ref);
        $this->assertNull($b->fresh()->redeemed_at);                       // yang diketik belakangan tidak tersentuh
        $component->assertSee($a->code)->assertSeeHtml('data-status="redeemed"');
    }

    public function test_kode_yang_tidak_berlaku_tidak_pernah_ditukar_dari_halaman_admin(): void
    {
        [$a] = $this->twoCodes();
        $admin = $this->makeUser('admin');

        // Kedaluwarsa
        $a->update(['expires_at' => now()->subHour()]);
        $component = Livewire::actingAs($admin)->test(AlumniCodeChecker::class)->set('code', $a->code)->call('check')->assertSeeHtml('data-status="expired"');
        $component->set('reference', 'WEB-200')->call('redeem')->assertSee('Periksa dulu kode yang masih berlaku');
        $this->assertNull($a->fresh()->redeemed_at);

        // Sudah dipakai: tidak ditimpa referensi lain
        $a->update(['expires_at' => now()->addDays(10), 'redeemed_at' => now(), 'redeemed_ref' => 'WEB-ASLI', 'redeemed_by' => 'api']);
        $component = Livewire::actingAs($admin)->test(AlumniCodeChecker::class)->set('code', $a->code)->call('check');
        $component->set('reference', 'WEB-LAIN')->call('redeem')->assertSee('Periksa dulu kode yang masih berlaku');
        $this->assertSame('WEB-ASLI', $a->fresh()->redeemed_ref);
        $this->assertSame('api', $a->fresh()->redeemed_by);

        // Tidak ditemukan, dan menekan tombol tanpa memeriksa lebih dulu
        $component = Livewire::actingAs($admin)->test(AlumniCodeChecker::class)->set('code', 'ALM-TIDAKADA')->call('check');
        $component->set('reference', 'WEB-300')->call('redeem')->assertSee('Periksa dulu kode yang masih berlaku');
        Livewire::actingAs($admin)->test(AlumniCodeChecker::class)->set('code', $a->code)->set('reference', 'WEB-301')->call('redeem')->assertSee('Periksa dulu kode yang masih berlaku');
        $this->assertSame(1, AlumniCode::whereNotNull('redeemed_at')->count());
    }

    public function test_hasil_pemeriksaan_terkunci_dari_browser(): void
    {
        [$a, $b] = $this->twoCodes();
        $admin = $this->makeUser('admin');
        $component = Livewire::actingAs($admin)->test(AlumniCodeChecker::class)->set('code', $a->code)->call('check');

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('result', ['found' => true, 'code' => $b->code, 'status' => 'valid']);
    }

    public function test_pesan_dan_tampilan_admin_menyebut_kode_yang_ditukar_dan_pelakunya(): void
    {
        [$a] = $this->twoCodes();
        $admin = $this->makeUser('admin');

        $component = Livewire::actingAs($admin)->test(AlumniCodeChecker::class)->set('code', $a->code)->call('check');
        $component->set('reference', 'WEB-400')->call('redeem')->assertSee('Kode ditandai dipakai: '.$a->code)->assertSeeHtml('data-redeemed-by')->assertSee('oleh admin #'.$admin->id);
    }

    // ------------------------------------------------------------ Saran: jejak audit penukaran

    public function test_kolom_redeemed_by_aditif_dan_kosong_untuk_kode_yang_belum_dipakai(): void
    {
        $this->assertTrue(Schema::hasColumn('alumni_codes', 'redeemed_by'));
        $this->graduate();

        $this->assertNull(AlumniCode::firstOrFail()->redeemed_by);
    }

    public function test_penukaran_lewat_api_dan_admin_tercatat_pelakunya_dan_di_log_tanpa_kode(): void
    {
        Log::spy();
        [$a, $b] = $this->twoCodes();

        $this->postJson('/api/v1/alumni-codes/redeem', ['code' => $a->code, 'reference' => 'WEB-500'], ['X-API-KEY' => self::KEY])->assertOk();
        $this->assertSame('api', $a->fresh()->redeemed_by);

        $admin = $this->makeUser('admin');
        Livewire::actingAs($admin)->test(AlumniCodeChecker::class)->set('code', $b->code)->call('check')->set('reference', 'WEB-501')->call('redeem');
        $this->assertSame('admin:'.$admin->id, $b->fresh()->redeemed_by);

        Log::shouldHaveReceived('info')->withArgs(function ($message, $context = []) use ($a) {
            return $message === 'alumni_code.redeem' && ($context['alumni_code_id'] ?? null) === $a->id && $context['reference'] === 'WEB-500'
                && $context['by'] === 'api' && $context['status'] === 'redeemed' && $context['repeated'] === false;
        })->once();
        Log::shouldHaveReceived('info')->withArgs(fn ($message, $context = []) => $message === 'alumni_code.redeem' && $context['by'] === 'admin:'.$admin->id && $context['reference'] === 'WEB-501')->once();
        // Kode itu sendiri tidak pernah masuk log.
        Log::shouldNotHaveReceived('info', [\Mockery::any(), \Mockery::on(fn ($context) => in_array($a->code, (array) $context, true) || in_array($b->code, (array) $context, true))]);
    }

    public function test_percobaan_ditolak_juga_dicatat_dan_tidak_mengubah_pelaku_semula(): void
    {
        Log::spy();
        [$a] = $this->twoCodes();
        $service = app(AlumniCodeService::class);

        $service->redeem($a->code, 'WEB-600', 'api');
        $service->redeem($a->code, 'WEB-601', 'admin:9');           // referensi lain: ditolak
        $service->redeem($a->code, 'WEB-600', 'admin:9');           // referensi sama: idempoten, pelaku semula tetap
        $service->redeem('ALM-TIDAKADA', 'WEB-602', 'api');

        $row = $a->fresh();
        $this->assertSame('WEB-600', $row->redeemed_ref);
        $this->assertSame('api', $row->redeemed_by);
        Log::shouldHaveReceived('info')->withArgs(fn ($message, $context = []) => $message === 'alumni_code.redeem' && $context['status'] === 'already_redeemed' && $context['reference'] === 'WEB-601')->once();
        Log::shouldHaveReceived('info')->withArgs(fn ($message, $context = []) => $message === 'alumni_code.redeem' && $context['status'] === 'not_found' && $context['alumni_code_id'] === null)->once();
    }

    public function test_respons_api_tidak_berubah_dan_tetap_tanpa_data_pribadi(): void
    {
        [$a] = $this->twoCodes();

        $response = $this->postJson('/api/v1/alumni-codes/redeem', ['code' => $a->code, 'reference' => 'WEB-700'], ['X-API-KEY' => self::KEY])->assertOk()
            ->assertExactJson(['success' => true, 'status' => 'redeemed', 'repeated' => false, 'percent' => 15, 'expires_at' => $a->fresh()->expires_at->toIso8601String(), 'program' => 'Professional Trainer']);

        $this->assertStringNotContainsString('redeemed_by', $response->getContent());
    }
}
