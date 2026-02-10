<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Kirim notifikasi pengingat setiap hari (jam diatur dari panel admin)
$sendTime = \App\Models\NotificationSetting::getValue('reminder_send_time', '08:00');
Schedule::command('notifications:send-reminders')->dailyAt($sendTime);
