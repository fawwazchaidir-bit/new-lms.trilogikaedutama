<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\SubmissionManager;
use App\Livewire\Classroom\SubmissionForm;
use App\Models\Submission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Audit C1: upload & unduh tugas akhir.
 */
class SubmissionUploadSecurityTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function pdf(string $name = 'tugas.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    private function enrolledStudent($course, string $status = 'active')
    {
        $student = $this->makeUser('student');
        $this->enroll($student, $course, $status);

        return $student;
    }

    // ------------------------------------------------------------------ C1(a)

    #[DataProvider('dangerousFiles')]
    public function test_dangerous_extensions_are_rejected_by_validation(string $name, string $mime, string $content): void
    {
        $course = $this->makeCourse();
        $student = $this->enrolledStudent($course);

        Livewire::actingAs($student)
            ->test(SubmissionForm::class, ['course' => $course])
            ->set('file', UploadedFile::fake()->createWithContent($name, $content))
            ->call('submit')
            ->assertHasErrors(['file']);

        $this->assertSame(0, Submission::count());
        $this->assertSame([], Storage::disk('local')->allFiles('submissions'));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public static function dangerousFiles(): array
    {
        return [
            '.php'   => ['shell.php', 'application/x-php', '<?php system($_GET["c"]); ?>'],
            '.phtml' => ['shell.phtml', 'text/html', '<?php echo 1; ?>'],
            '.html'  => ['xss.html', 'text/html', '<html><script>alert(1)</script></html>'],
            '.svg'   => ['xss.svg', 'image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            '.phar'  => ['x.phar', 'application/octet-stream', 'phar'],
            '.js'    => ['x.js', 'text/javascript', 'alert(1)'],
        ];
    }

    /**
     * Pada Livewire::test(), MIME file upload diturunkan dari NAMA file (bukan isi), sehingga pengecekan
     * berbasis isi tidak teruji. Helper ini menaruh file langsung di disk upload sementara Livewire
     * (tanpa penanda "-mimeType="), sehingga MIME dideteksi dari isi sebenarnya seperti di produksi.
     */
    private function rawTemporaryUpload(string $clientName, string $content): string
    {
        $storage = \Livewire\Features\SupportFileUploads\FileUploadConfiguration::storage();
        $ext = pathinfo($clientName, PATHINFO_EXTENSION);
        $filename = \Illuminate\Support\Str::random(30) . '-meta' . str_replace('/', '_', base64_encode($clientName)) . '-.' . $ext;
        $storage->put(\Livewire\Features\SupportFileUploads\FileUploadConfiguration::path($filename), $content);

        return $filename;
    }

    #[DataProvider('disguisedFiles')]
    public function test_dangerous_content_disguised_with_safe_extension_is_rejected(string $name, string $content): void
    {
        Storage::fake('tmp-for-tests');
        $course = $this->makeCourse();
        $student = $this->enrolledStudent($course);

        $rejected = false;
        try {
            $test = Livewire::actingAs($student)
                ->test(SubmissionForm::class, ['course' => $course])
                ->call('_finishUpload', 'file', [$this->rawTemporaryUpload($name, $content)], false)
                ->call('submit');
            $rejected = $test->errors()->has('file');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $rejected = true;
        }

        $this->assertTrue($rejected, "File {$name} berisi konten berbahaya tetapi diterima");
        $this->assertSame(0, Submission::count(), 'File berbahaya tidak boleh menghasilkan Submission');
        $this->assertSame([], Storage::disk('local')->allFiles('submissions'));
    }

    public static function disguisedFiles(): array
    {
        return [
            'php as .pdf'  => ['evil.pdf', '<?php system($_GET["c"]); ?>'],
            'html as .jpg' => ['evil.jpg', '<html><script>alert(1)</script></html>'],
            'svg as .png'  => ['evil.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
        ];
    }

    public function test_real_pdf_content_via_raw_temporary_upload_is_accepted(): void
    {
        Storage::fake('tmp-for-tests');
        $course = $this->makeCourse();
        $student = $this->enrolledStudent($course);

        Livewire::actingAs($student)
            ->test(SubmissionForm::class, ['course' => $course])
            ->call('_finishUpload', 'file', [$this->rawTemporaryUpload('asli.pdf', self::PDF)], false)
            ->call('submit')
            ->assertHasNoErrors();

        $submission = Submission::firstOrFail();
        $this->assertStringEndsWith('.pdf', $submission->file_path);
        $this->assertSame('application/pdf', $submission->file_type);
        Storage::disk('local')->assertExists($submission->file_path);
    }

    // ------------------------------------------------------------------ C1(b)

    public function test_valid_pdf_is_stored_on_private_disk_with_uuid_name(): void
    {
        $course = $this->makeCourse();
        $student = $this->enrolledStudent($course);

        Livewire::actingAs($student)
            ->test(SubmissionForm::class, ['course' => $course])
            ->set('file', $this->pdf('Laporan Akhir Saya.pdf'))
            ->set('notes', 'catatan')
            ->call('submit')
            ->assertHasNoErrors();

        $submission = Submission::firstOrFail();
        $this->assertMatchesRegularExpression(
            '#^submissions/' . $course->id . '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.pdf$#',
            $submission->file_path
        );
        $this->assertStringNotContainsString('Laporan', $submission->file_path);
        $this->assertSame('Laporan Akhir Saya.pdf', $submission->file_name);
        $this->assertSame($student->id, $submission->user_id);

        Storage::disk('local')->assertExists($submission->file_path);
        Storage::disk('public')->assertMissing($submission->file_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_resubmit_replaces_old_file_on_both_disks(): void
    {
        $course = $this->makeCourse();
        $student = $this->enrolledStudent($course);

        $component = Livewire::actingAs($student)->test(SubmissionForm::class, ['course' => $course]);
        $component->set('file', $this->pdf('a.pdf'))->call('submit')->assertHasNoErrors();
        $old = Submission::firstOrFail()->file_path;

        // simulasikan file lama di disk public juga
        Storage::disk('public')->put($old, 'legacy');

        $component->set('file', $this->pdf('b.pdf'))->call('submit')->assertHasNoErrors();

        $this->assertSame(1, Submission::count());
        $new = Submission::firstOrFail()->file_path;
        $this->assertNotSame($old, $new);
        Storage::disk('local')->assertMissing($old);
        Storage::disk('public')->assertMissing($old);
        Storage::disk('local')->assertExists($new);
    }

    // ------------------------------------------------------------------ C1(c)

    public function test_student_without_enrollment_gets_403_and_nothing_is_stored(): void
    {
        $course = $this->makeCourse();
        $outsider = $this->makeUser('student');

        Livewire::actingAs($outsider)
            ->test(SubmissionForm::class, ['course' => $course])
            ->set('file', $this->pdf())
            ->call('submit')
            ->assertForbidden();

        $this->assertSame(0, Submission::count());
        $this->assertSame([], Storage::disk('local')->allFiles('submissions'));
    }

    public function test_student_with_cancelled_enrollment_gets_403(): void
    {
        $course = $this->makeCourse();
        $student = $this->enrolledStudent($course, 'cancelled');

        Livewire::actingAs($student)
            ->test(SubmissionForm::class, ['course' => $course])
            ->set('file', $this->pdf())
            ->call('submit')
            ->assertForbidden();

        $this->assertSame(0, Submission::count());
    }

    public function test_completed_enrollment_may_submit(): void
    {
        $course = $this->makeCourse();
        $student = $this->enrolledStudent($course, 'completed');

        Livewire::actingAs($student)
            ->test(SubmissionForm::class, ['course' => $course])
            ->set('file', $this->pdf())
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(1, Submission::count());
    }

    // ------------------------------------------------------------------ C1(d)

    private function storedSubmission(string $disk = 'local', ?string $ext = 'pdf', string $content = 'ISI-FILE'): array
    {
        $instructor = $this->makeUser('instructor');
        $course = $this->makeCourse($instructor);
        $owner = $this->enrolledStudent($course);

        $path = "submissions/{$course->id}/" . \Illuminate\Support\Str::uuid() . ".{$ext}";
        Storage::disk($disk)->put($path, $content);

        $submission = Submission::create([
            'user_id' => $owner->id,
            'course_id' => $course->id,
            'file_path' => $path,
            'file_name' => 'tugas-asli.pdf',
            'file_type' => 'application/pdf',
            'file_size' => strlen($content),
            'status' => 'pending',
        ]);

        return [$submission, $owner, $instructor, $course];
    }

    public function test_download_owner_is_allowed_with_attachment_and_nosniff_headers(): void
    {
        [$submission, $owner] = $this->storedSubmission();

        $response = $this->actingAs($owner)->get(route('submission.download', $submission));

        $response->assertOk();
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('tugas-asli.pdf', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
    }

    public function test_download_other_student_is_forbidden(): void
    {
        [$submission, , , $course] = $this->storedSubmission();
        $other = $this->enrolledStudent($course); // terdaftar di kursus yang sama pun tidak boleh

        $this->actingAs($other)->get(route('submission.download', $submission))->assertForbidden();

        $stranger = $this->makeUser('student');
        $this->actingAs($stranger)->get(route('submission.download', $submission))->assertForbidden();
    }

    public function test_download_admin_is_allowed(): void
    {
        [$submission] = $this->storedSubmission();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('submission.download', $submission))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_download_instructor_of_other_course_is_forbidden(): void
    {
        [$submission] = $this->storedSubmission();
        $otherInstructor = $this->makeUser('instructor');
        $this->makeCourse($otherInstructor);

        $this->actingAs($otherInstructor)->get(route('submission.download', $submission))->assertForbidden();
    }

    public function test_download_instructor_of_own_course_is_allowed(): void
    {
        [$submission, , $instructor] = $this->storedSubmission();

        $this->actingAs($instructor)->get(route('submission.download', $submission))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_download_requires_authentication(): void
    {
        [$submission] = $this->storedSubmission();

        $this->get(route('submission.download', $submission))->assertRedirect();
    }

    public function test_download_never_serves_html_inline_even_when_content_is_html(): void
    {
        // File lama/berbahaya yang sudah terlanjur ada: tetap harus attachment + octet-stream + nosniff
        [$submission, $owner] = $this->storedSubmission('local', 'html', '<script>alert(1)</script>');

        $response = $this->actingAs($owner)->get(route('submission.download', $submission));

        $response->assertOk();
        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_legacy_file_on_public_disk_is_still_downloadable(): void
    {
        [$submission, $owner] = $this->storedSubmission('public', 'pdf', 'LEGACY');

        $response = $this->actingAs($owner)->get(route('submission.download', $submission));

        $response->assertOk();
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('LEGACY', $response->streamedContent());
    }

    public function test_download_missing_file_returns_404(): void
    {
        [$submission, $owner] = $this->storedSubmission();
        Storage::disk('local')->delete($submission->file_path);

        $this->actingAs($owner)->get(route('submission.download', $submission))->assertNotFound();
    }

    public function test_submission_files_are_not_reachable_via_public_storage_url(): void
    {
        [$submission] = $this->storedSubmission();

        // Tidak ada di disk public, jadi URL /storage/... tidak bisa menyajikannya
        Storage::disk('public')->assertMissing($submission->file_path);
    }

    // ------------------------------------------------------------------ C1(e)

    public function test_admin_manager_download_only_for_submission_of_opened_course(): void
    {
        $admin = $this->makeUser('admin');
        [$subA, , , $courseA] = $this->storedSubmission();
        [$subB] = $this->storedSubmission(); // kursus lain

        // Submission milik kursus yang dibuka -> redirect ke route unduh
        Livewire::actingAs($admin)
            ->test(SubmissionManager::class, ['course' => $courseA])
            ->call('downloadFile', $subA->id)
            ->assertRedirect(route('submission.download', $subA));

        // Submission kursus lain (IDOR) -> tidak ada redirect, ada pesan error
        Livewire::actingAs($admin)
            ->test(SubmissionManager::class, ['course' => $courseA])
            ->call('downloadFile', $subB->id)
            ->assertNoRedirect();

        // ID yang tidak ada -> tidak redirect
        Livewire::actingAs($admin)
            ->test(SubmissionManager::class, ['course' => $courseA])
            ->call('downloadFile', 999999)
            ->assertNoRedirect();
    }

    public function test_student_cannot_open_admin_submission_manager(): void
    {
        [, $owner, , $course] = $this->storedSubmission();

        $this->actingAs($owner)->get(route('admin.courses.submissions', $course))->assertForbidden();
    }
}
