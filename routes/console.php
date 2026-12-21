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

// E20: entri ini TIDAK DIANDALKAN. Produksi sengaja belum memasang `schedule:run` untuk LMS (docs/ops/CRON-CPANEL.md bagian 1): menyalakannya
// ikut menjalankan `notifications:send-reminders` untuk PERTAMA KALI, dan itu keputusan terpisah, bukan bagian E20. JANGAN menyalakan
// `schedule:run` demi fitur ini. Salinan WebP flyer dibuat otomatis saat thumbnail disimpan lewat admin, dan selebihnya dengan
// `php artisan program:flyers` yang dijalankan MANUAL (sekali setelah deploy, dan setiap kali thumbnail diganti di luar admin).
// Entri dibiarkan supaya, bila pemilik kelak memutuskan memasang scheduler, perintah idempoten ini ikut berjalan.
Schedule::command('program:flyers')->dailyAt('03:30')->withoutOverlapping();
