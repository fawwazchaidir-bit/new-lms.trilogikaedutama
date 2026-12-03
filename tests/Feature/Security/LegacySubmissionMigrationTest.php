<?php

namespace Tests\Feature\Security;

use App\Models\Submission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Audit C1-R1 & C1-R2: config Livewire privat + migrasi file tugas lama.
 */
class LegacySubmissionMigrationTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function legacySubmission(string $path, string $content = 'isi')
    {
        $course = $this->makeCourse();
        $student = $this->makeUser('student');
        Storage::disk('public')->put($path, $content);

        return Submission::create([
            'user_id' => $student->id, 'course_id' => $course->id,
            'file_path' => $path, 'file_name' => basename($path),
            'file_type' => 'application/pdf', 'file_size' => strlen($content), 'status' => 'pending',
        ]);
    }

    public function test_livewire_temporary_uploads_always_use_private_disk(): void
    {
        $this->assertSame('local', config('livewire.temporary_file_upload.disk'));
    }

    public function test_safe_legacy_files_are_moved_to_private_disk(): void
    {
        $s = $this->legacySubmission('submissions/1/lama.pdf');

        $this->artisan('submissions:secure-legacy')->assertExitCode(0);

        Storage::disk('local')->assertExists($s->file_path);
        Storage::disk('public')->assertMissing($s->file_path);
    }

    public function test_dry_run_moves_nothing(): void
    {
        $s = $this->legacySubmission('submissions/1/lama.pdf');

        $this->artisan('submissions:secure-legacy --dry-run')->assertExitCode(0);

        Storage::disk('public')->assertExists($s->file_path);
        Storage::disk('local')->assertMissing($s->file_path);
    }

    public function test_suspicious_files_are_reported_and_left_untouched(): void
    {
        $s = $this->legacySubmission('submissions/1/shell.php', '<?php echo 1;');

        $this->artisan('submissions:secure-legacy')->assertExitCode(1);

        Storage::disk('public')->assertExists($s->file_path);
        Storage::disk('local')->assertMissing($s->file_path);
    }

    public function test_orphan_suspicious_file_in_public_folder_is_reported(): void
    {
        Storage::disk('public')->put('submissions/9/yatim.phtml', '<?php ?>');

        $this->artisan('submissions:secure-legacy')->assertExitCode(1);
    }
}
