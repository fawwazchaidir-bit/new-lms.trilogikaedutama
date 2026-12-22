<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Services\WebUtamaWebhook;
use Illuminate\Console\Command;

class SyncCoursesToMainSite extends Command
{
    protected $signature = 'courses:sync-to-main';
    protected $description = 'Send all existing courses to Main Site via signed (HMAC) webhook';

    public function handle(WebUtamaWebhook $webhook)
    {
        // Tidak ada secret bawaan: tanpa konfigurasi lengkap tidak ada yang dikirim.
        if ($problem = $webhook->configurationProblem()) {
            $this->error($problem);

            return self::FAILURE;
        }

        $courses = Course::with('category')->get();
        $this->info("Found {$courses->count()} courses to sync...");

        $failed = 0;
        $ignored = 0;

        foreach ($courses as $course) {
            $result = $webhook->send('course.created', WebUtamaWebhook::coursePayload($course));

            if (! $result->ok) {
                $failed++;
                $this->error(" ✗ {$course->title}: {$result->message}");
            } elseif ($result->ignored) {
                $ignored++;
                $this->warn(" ○ {$course->title}: {$result->message}");
            } else {
                $this->line(" ✓ {$course->title}");
            }
        }

        $this->newLine();
        $sent = $courses->count() - $failed - $ignored;
        $this->info("Sync selesai: {$sent} diterima, {$ignored} diabaikan, {$failed} gagal.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
