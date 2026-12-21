<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Kirim notifikasi pengingat setiap hari (jam diatur dari panel admin)
$sendTime = '08:00';
try {
    if (\Illuminate\Support\Facades\Schema::hasTable('notification_settings')) {
        $sendTime = \App\Models\NotificationSetting::getValue('reminder_send_time', '08:00');
    }
} catch (\Throwable $e) {
    // Ignore error (e.g. valid DB connection but table not found yet)
}

Schedule::command('notifications:send-reminders')->dailyAt($sendTime);

// E20: salinan WebP flyer untuk thumbnail kursus terbit. Idempoten (kursus yang sudah punya salinan dilewati), jadi aman setiap hari:
// thumbnail yang diganti admin sesudah rilis ikut mendapat salinan tanpa perlu menjalankan perintahnya dengan tangan.
Schedule::command('program:flyers')->dailyAt('03:30')->withoutOverlapping();
