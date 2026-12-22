<?php

namespace Tests\Feature;

use App\Livewire\Course\Completion;
use App\Models\AlumniCode;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseGrade;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LeadRequest;
use App\Models\Submission;
use App\Models\User;
use App\Support\ProgramClaims;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E19): satu ajakan BNSP di halaman selesai. Blok jembatan E13 adalah satu-satunya; kartu kuning lama ("Tingkatkan Kompetensi
 * Anda! Anda memenuhi syarat ...") dihapus. Kolom lama `bnsp_certification_link` hanya CADANGAN bila `related_certification_url` kosong,
 * dengan syarat kelayakan lama dan UTM yang sama; "Kabari saya" tetap hanya untuk `related_certification_url`.
 */
class CompletionSingleBnspCtaTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const MAIN = 'https://trilogikaedutama.id/pelatihan-dan-sertifikasi/professional-trainer';
    private const LEGACY = 'https://lsp.trilogika.id/register/pt';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config([
            'program_pages.alumni_codes_redeemable' => false,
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
            'related_certification_url' => null, 'bnsp_certification_link' => null, 'alumni_discount_percent' => null, 'submission_enabled' => false,
        ], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video', 'slug' => 'v-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 1, 'order' => 1]);

        return $course->fresh();
    }

    private function graduate(Course $course, string $code = 'LMS-2026-00500'): Certificate
    {
        $user = $this->makeUser('student');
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

    private function submission(Certificate $certificate, string $status): Submission
    {
        return Submission::create([
            'user_id' => $certificate->user_id, 'course_id' => $certificate->course_id, 'file_path' => 'submissions/x.pdf', 'file_name' => 'x.pdf',
            'file_type' => 'application/pdf', 'file_size' => 10, 'status' => $status,
        ]);
    }

    private function html(Certificate $certificate): string
    {
        return $this->actingAs($certificate->user)->get(route('course.completed', $certificate->course->slug))->assertOk()->getContent();
    }

    private function utm(string $slug = 'professional-trainer'): string
    {
        return 'utm_source=lms&amp;utm_medium=completion&amp;utm_campaign='.$slug;
    }

    private function assertNoLegacyCard(string $html): void
    {
        foreach (['Tingkatkan Kompetensi', 'memenuhi syarat', 'Diakui Nasional', 'Berlaku di Seluruh Indonesia', 'Meningkatkan Daya Saing', 'Daftar Sertifikasi BNSP'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, $needle);
        }
    }

    // ------------------------------------------------------------ Kedua kolom terisi

    public function test_kedua_kolom_terisi_hanya_satu_blok_jembatan_dengan_tautan_web_utama_dan_utm(): void
    {
        $certificate = $this->graduate($this->course(['related_certification_url' => self::MAIN, 'bnsp_certification_link' => self::LEGACY]));

        $html = $this->html($certificate);

        $this->assertSame(1, substr_count($html, 'data-bridge'));                       // data-bridge dan data-bridge-legacy dihitung bersama: hanya satu
        $this->assertStringNotContainsString('data-bridge-legacy', $html);
        $this->assertSame(1, substr_count($html, 'data-bnsp-link'));
        $this->assertStringContainsString('href="'.self::MAIN.'?'.$this->utm().'"', $html);
        $this->assertStringNotContainsString(self::LEGACY, $html);                       // tautan lama tidak muncul sama sekali
        $this->assertStringContainsString('dijual terpisah di web utama', $html);        // teks untuk related_certification_url tidak berubah
        $this->assertStringContainsString('data-notify-me', $html);                      // "Kabari saya" tetap aktif
        $this->assertNoLegacyCard($html);
    }

    // ------------------------------------------------------------ Hanya tautan lama, tanpa tugas akhir

    public function test_hanya_tautan_lama_tanpa_tugas_akhir_tampil_di_blok_jembatan_dengan_utm_teks_cadangan_dan_tanpa_kabari_saya(): void
    {
        $certificate = $this->graduate($this->course(['bnsp_certification_link' => self::LEGACY]));

        $html = $this->html($certificate);

        $this->assertSame(1, substr_count($html, 'data-bnsp-link'));
        $this->assertStringContainsString('data-bridge', $html);
        $this->assertStringContainsString('href="'.self::LEGACY.'?'.$this->utm().'"', $html);
        $this->assertStringContainsString('data-bridge-legacy', $html);
        $this->assertStringContainsString('Program sertifikasi BNSP diselenggarakan terpisah, lengkap dengan uji kompetensinya. Persyaratan dan jadwalnya ada di halaman pendaftaran.', $html);
        $this->assertStringNotContainsString('dijual terpisah di web utama', $html);     // domain bisa LSP: tidak menyebut "web utama"
        $this->assertStringNotContainsString('data-notify-me', $html);
        $this->assertStringNotContainsString('data-notified', $html);
        $this->assertNoLegacyCard($html);
    }

    public function test_kabari_saya_tetap_hanya_untuk_related_certification_url_dan_ditolak_server_untuk_tautan_cadangan(): void
    {
        $legacyOnly = $this->graduate($this->course(['bnsp_certification_link' => self::LEGACY]));

        $page = Livewire::actingAs($legacyOnly->user)->test(Completion::class, ['course' => $legacyOnly->course]);
        $page->assertSet('canNotify', false)->assertSet('legacyLink', true);
        $page->call('notifyMe')->assertStatus(404);

        $this->assertSame(0, LeadRequest::count());

        $main = $this->graduate($this->course(['slug' => 'ada-web-utama', 'related_certification_url' => self::MAIN]), 'LMS-2026-00501');
        Livewire::actingAs($main->user)->test(Completion::class, ['course' => $main->course])->assertSet('canNotify', true)->assertSet('legacyLink', false)
            ->call('notifyMe')->assertSet('notified', true);
        $this->assertSame(1, LeadRequest::count());
    }

    // ------------------------------------------------------------ Hanya tautan lama, dengan tugas akhir

    public function test_tautan_lama_dengan_tugas_akhir_aktif_tampil_hanya_setelah_tugas_dinilai_disetujui(): void
    {
        $certificate = $this->graduate($this->course(['bnsp_certification_link' => self::LEGACY, 'submission_enabled' => true]));

        // Belum mengumpulkan: tidak tampil.
        $html = $this->html($certificate);
        $this->assertStringNotContainsString('data-bridge', $html);
        $this->assertStringNotContainsString('data-bnsp-link', $html);
        $this->assertStringNotContainsString(self::LEGACY, $html);

        // Menunggu dan perlu revisi: tetap tidak tampil.
        $submission = $this->submission($certificate, 'pending');
        foreach (['pending', 'revision'] as $status) {
            $submission->update(['status' => $status]);
            $this->assertStringNotContainsString('data-bnsp-link', $this->html($certificate), $status);
        }

        // Dinilai (disetujui admin): tampil. Catatan: kolom `submissions.status` hanya mengenal pending/graded/revision; nilai 'approved'
        // yang dicek kode lama tidak pernah bisa tersimpan, jadi "disetujui" berarti `graded`.
        $submission->update(['status' => 'graded']);
        $html = $this->html($certificate);
        $this->assertStringContainsString('data-bridge-legacy', $html);
        $this->assertStringContainsString('href="'.self::LEGACY.'?'.$this->utm().'"', $html);
        $this->assertNoLegacyCard($html);
    }

    public function test_tugas_akhir_dinilai_milik_orang_lain_tidak_membuka_tautan_lama_untuk_peserta_ini(): void
    {
        $course = $this->course(['bnsp_certification_link' => self::LEGACY, 'submission_enabled' => true]);
        $other = $this->graduate($course, 'LMS-2026-00510');
        $this->submission($other, 'graded');
        $mine = $this->graduate($course, 'LMS-2026-00511');

        $this->assertStringContainsString('data-bnsp-link', $this->html($other));
        $this->assertStringNotContainsString('data-bnsp-link', $this->html($mine));
    }

    public function test_tugas_akhir_tidak_aktif_dan_kedua_kolom_terisi_tidak_butuh_persetujuan_karena_tautan_utama_dipakai(): void
    {
        $certificate = $this->graduate($this->course(['related_certification_url' => self::MAIN, 'bnsp_certification_link' => self::LEGACY, 'submission_enabled' => true]));

        $html = $this->html($certificate);

        $this->assertStringContainsString('href="'.self::MAIN.'?'.$this->utm().'"', $html);   // tautan utama tidak bergantung tugas akhir (perilaku E13)
        $this->assertSame(1, substr_count($html, 'data-bnsp-link'));
    }

    // ------------------------------------------------------------ Tanpa kedua kolom, kode alumni

    public function test_tanpa_kedua_kolom_tidak_ada_blok_jembatan(): void
    {
        $certificate = $this->graduate($this->course());

        $html = $this->html($certificate);

        $this->assertStringNotContainsString('data-bridge', $html);
        $this->assertStringNotContainsString('data-bnsp-link', $html);
        $this->assertNoLegacyCard($html);
    }

    public function test_kode_alumni_tampil_di_blok_jembatan_dengan_atau_tanpa_tautan_dan_dengan_tautan_cadangan(): void
    {
        // Tanpa kedua kolom, tetapi ada kode alumni (perilaku E13).
        $noLink = $this->graduate($this->course(['alumni_discount_percent' => 15]));
        $code = AlumniCode::where('user_id', $noLink->user_id)->firstOrFail();
        $html = $this->html($noLink);
        $this->assertStringContainsString('data-bridge', $html);
        $this->assertStringContainsString($code->code, $html);
        $this->assertStringNotContainsString('data-bnsp-link', $html);

        // Dengan tautan cadangan: kode tetap tampil bersama tombol tunggal.
        $legacy = $this->graduate($this->course(['slug' => 'cadangan-kode', 'alumni_discount_percent' => 15, 'bnsp_certification_link' => self::LEGACY]), 'LMS-2026-00520');
        $code = AlumniCode::where('user_id', $legacy->user_id)->firstOrFail();
        $html = $this->html($legacy);
        $this->assertStringContainsString($code->code, $html);
        $this->assertSame(1, substr_count($html, 'data-bnsp-link'));
        $this->assertStringContainsString('data-bridge-legacy', $html);
    }

    // ------------------------------------------------------------ UTM dan helper

    public static function tautanLama(): array
    {
        return [
            'polos' => ['https://lsp.trilogika.id/register/pt', 'https://lsp.trilogika.id/register/pt?utm_source=lms&utm_medium=completion&utm_campaign=professional-trainer'],
            'dengan query' => ['https://lsp.trilogika.id/daftar?skema=trainer&ref=lms-lama', 'https://lsp.trilogika.id/daftar?skema=trainer&ref=lms-lama&utm_source=lms&utm_medium=completion&utm_campaign=professional-trainer'],
            'dengan fragmen' => ['https://lsp.trilogika.id/daftar#form', 'https://lsp.trilogika.id/daftar?utm_source=lms&utm_medium=completion&utm_campaign=professional-trainer#form'],
            'query dan fragmen' => ['https://lsp.trilogika.id/daftar?skema=trainer#form', 'https://lsp.trilogika.id/daftar?skema=trainer&utm_source=lms&utm_medium=completion&utm_campaign=professional-trainer#form'],
            'UTM lama ditimpa' => ['https://lsp.trilogika.id/daftar?utm_source=lain&skema=a', 'https://lsp.trilogika.id/daftar?utm_source=lms&skema=a&utm_medium=completion&utm_campaign=professional-trainer'],
            'spasi di tepi' => ['  https://lsp.trilogika.id/daftar  ', 'https://lsp.trilogika.id/daftar?utm_source=lms&utm_medium=completion&utm_campaign=professional-trainer'],
        ];
    }

    #[DataProvider('tautanLama')]
    public function test_helper_with_utm_menjaga_query_dan_fragmen_seperti_certification_url(string $input, string $expected): void
    {
        $course = new Course(['slug' => 'professional-trainer']);

        $this->assertSame($expected, ProgramClaims::withUtm($input, $course, 'completion'));

        // certificationUrl() memakai helper yang sama: hasilnya identik untuk URL yang sama.
        $course->related_certification_url = $input;
        $this->assertSame($expected, ProgramClaims::certificationUrl($course, 'completion'));
    }

    public function test_certification_url_tanpa_tautan_tetap_null_dan_medium_bawaan_program_page(): void
    {
        $course = new Course(['slug' => 'x', 'related_certification_url' => '  ']);
        $this->assertNull(ProgramClaims::certificationUrl($course));

        $course->related_certification_url = self::MAIN;
        $this->assertSame(self::MAIN.'?utm_source=lms&utm_medium=program_page&utm_campaign=x', ProgramClaims::certificationUrl($course));
    }

    public function test_tautan_lama_di_halaman_selesai_membawa_query_dan_fragmen_utuh(): void
    {
        $certificate = $this->graduate($this->course(['bnsp_certification_link' => 'https://lsp.trilogika.id/daftar?skema=trainer#form']));

        $this->assertStringContainsString('href="https://lsp.trilogika.id/daftar?skema=trainer&amp;'.$this->utm().'#form"', $this->html($certificate));
    }

    public function test_tautan_cadangan_bukan_http_https_diabaikan_walau_lolos_ke_database(): void
    {
        foreach (['javascript:alert(1)', 'ftp://lsp.trilogika.id/x', 'data:text/html,x'] as $i => $link) {
            $course = $this->course(['slug' => 'skema-aneh-'.$i, 'bnsp_certification_link' => $link]);
            $certificate = $this->graduate($course, 'LMS-2026-0053'.$i);

            $html = $this->html($certificate);

            $this->assertStringNotContainsString('data-bnsp-link', $html, $link);
            $this->assertStringNotContainsString('data-bridge', $html, $link);
            $this->assertStringNotContainsString('href="'.$link, $html, $link);                     // tidak pernah menjadi tautan
            $this->assertDoesNotMatchRegularExpression('/href="(javascript|ftp|data):/i', $html);
        }
    }

    public function test_tautan_cadangan_tidak_divalidasi_sebagai_domain_web_utama(): void
    {
        $certificate = $this->graduate($this->course(['bnsp_certification_link' => 'https://domain-lsp-lain.example/daftar']));

        $this->assertStringContainsString('href="https://domain-lsp-lain.example/daftar?'.$this->utm().'"', $this->html($certificate));
    }

    // ------------------------------------------------------------ Kartu lama hilang

    public function test_properti_dan_markup_kartu_lama_sudah_dihapus(): void
    {
        $view = file_get_contents(resource_path('views/livewire/course/completion.blade.php'));
        $component = file_get_contents(app_path('Livewire/Course/Completion.php'));

        foreach (['showBnspRecommendation', 'bnspLink', 'checkBnspEligibility'] as $needle) {
            $this->assertStringNotContainsString($needle, $view, $needle);
            $this->assertStringNotContainsString($needle, $component, $needle);
        }
        foreach (['Tingkatkan Kompetensi', 'memenuhi syarat untuk mengikuti Sertifikasi', 'Diakui Nasional', 'Berlaku di Seluruh Indonesia', 'Daftar Sertifikasi BNSP'] as $needle) {
            $this->assertStringNotContainsString($needle, $view, $needle);
        }

        // grep -rn "memenuhi syarat untuk mengikuti Sertifikasi" resources/ harus kosong.
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && str_contains((string) file_get_contents($file->getPathname()), 'memenuhi syarat untuk mengikuti Sertifikasi')) {
                $found[] = $file->getPathname();
            }
        }
        $this->assertSame([], $found);
    }

    public function test_pemilik_tautan_cadangan_tidak_bisa_diubah_dari_browser(): void
    {
        $certificate = $this->graduate($this->course(['bnsp_certification_link' => self::LEGACY]));
        $page = Livewire::actingAs($certificate->user)->test(Completion::class, ['course' => $certificate->course]);

        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        $page->set('certificationUrl', 'https://jahat.example/');
    }

    // ------------------------------------------------------------ Teks admin

    public function test_teks_bantuan_admin_isian_lama_diperbarui_di_edit_dan_manajer_kursus(): void
    {
        $text = 'Opsional, cara lama. Dipakai hanya bila kolom "Tautan program BNSP di web utama" kosong. Tombol tampil setelah peserta lulus (dan tugas akhirnya disetujui, bila tugas akhir aktif).';

        foreach (['views/livewire/admin/course-edit.blade.php', 'views/livewire/admin/course-manager.blade.php'] as $file) {
            $source = preg_replace('/\s+/', ' ', file_get_contents(resource_path($file)));

            $this->assertStringContainsString($text, $source, $file);
            $this->assertStringNotContainsString('akan ditampilkan setelah siswa menyelesaikan tugas', $source);
        }
    }

    public function test_kolom_lama_dan_datanya_dipertahankan_tanpa_migrasi_baru(): void
    {
        $course = $this->course(['bnsp_certification_link' => self::LEGACY]);

        $this->assertSame(self::LEGACY, $course->fresh()->bnsp_certification_link);
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('courses', 'bnsp_certification_link'));
    }
}
