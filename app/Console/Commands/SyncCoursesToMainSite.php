<?php

namespace App\Console\Commands;

use App\Models\Course;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncCoursesToMainSite extends Command
{
    protected $signature = 'courses:sync-to-main';
    protected $description = 'Send all existing courses to Main Site via webhook';

    public function handle()
    {
        $webhookUrl = env('MAIN_WEB_WEBHOOK_URL');
        $secret = env('LMS_WEBHOOK_SECRET', 'default-webhook-secret');

        if (empty($webhookUrl)) {
            $this->error('MAIN_WEB_WEBHOOK_URL not configured in .env');
            return 1;
        }

        $courses = Course::with('category')->get();
        $this->info("Found {$courses->count()} courses to sync...");

        $bar = $this->output->createProgressBar($courses->count());

        foreach ($courses as $course) {
            $payload = [
                'event' => 'course.created',
                'course' => [
                    'id' => $course->id,
                    'title' => $course->title,
                    'slug' => $course->slug,
                    'description' => $course->description,
                    'price' => $course->price ?? 0,
                    'thumbnail' => $course->thumbnail,
                    'status' => $course->status,
                    'category_name' => $course->category?->name,
                ],
            ];

            try {
                $response = Http::withHeaders([
                    'X-LMS-Signature' => $secret,
                    'Content-Type' => 'application/json',
                ])->timeout(10)->post($webhookUrl, $payload);

                if ($response->successful()) {
                    $this->line(" ✓ {$course->title}");
                } else {
                    $this->warn(" ✗ {$course->title}: " . $response->status());
                }
            } catch (\Exception $e) {
                $this->error(" ✗ {$course->title}: " . $e->getMessage());
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Sync completed!');

        return 0;
    }
}
