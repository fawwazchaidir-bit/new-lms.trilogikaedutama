<?php

namespace App\Observers;

use App\Models\Course;
use App\Services\WebUtamaWebhook;

/**
 * Pengirim webhook otomatis ke web utama. SAAT INI TIDAK TERDAFTAR (lihat komentar DISABLED di App\Models\Course);
 * sinkron dilakukan manual lewat `php artisan courses:sync-to-main`. Bila didaftarkan lagi, pengiriman
 * memakai App\Services\WebUtamaWebhook (HMAC + timestamp).
 */
class CourseObserver
{
    protected function sendWebhook(Course $course, string $event): void
    {
        // Hasil sudah dicatat oleh WebUtamaWebhook (tanpa secret/signature); galat tidak boleh menggagalkan simpan kursus.
        app(WebUtamaWebhook::class)->send($event, WebUtamaWebhook::coursePayload($course));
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
