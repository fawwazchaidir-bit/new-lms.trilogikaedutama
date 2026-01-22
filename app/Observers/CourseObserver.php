<?php

namespace App\Observers;

use App\Models\Course;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CourseObserver
{
    protected function sendWebhook(Course $course, string $event): void
    {
        $webhookUrl = env('MAIN_WEB_WEBHOOK_URL');
        $secret = env('LMS_WEBHOOK_SECRET', 'default-webhook-secret');

        if (empty($webhookUrl)) {
            Log::info("CourseObserver: Webhook URL not configured, skipping {$event}");
            return;
        }

        $payload = [
            'event' => $event,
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
                Log::info("CourseObserver: Webhook {$event} sent successfully", [
                    'course_id' => $course->id,
                    'response' => $response->json()
                ]);
            } else {
                Log::error("CourseObserver: Webhook {$event} failed", [
                    'course_id' => $course->id,
                    'status' => $response->status(),
                    'body' => $response->body()
                ]);
            }
        } catch (\Exception $e) {
            Log::error("CourseObserver: Webhook {$event} exception", [
                'course_id' => $course->id,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Handle the Course "created" event.
     */
    public function created(Course $course): void
    {
        $this->sendWebhook($course, 'course.created');
    }

    /**
     * Handle the Course "updated" event.
     */
    public function updated(Course $course): void
    {
        $this->sendWebhook($course, 'course.updated');
    }

    /**
     * Handle the Course "deleted" event.
     */
    public function deleted(Course $course): void
    {
        $this->sendWebhook($course, 'course.deleted');
    }
}
