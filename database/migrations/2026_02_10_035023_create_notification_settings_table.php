<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('value')->nullable();
            $table->string('type')->default('string'); // string, boolean, integer
            $table->string('group')->default('general'); // general, reminder, email
            $table->string('label')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        // Seed default settings
        DB::table('notification_settings')->insert([
            // Reminder Settings
            [
                'key' => 'reminder_enabled',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'reminder',
                'label' => 'Aktifkan Reminder Otomatis',
                'description' => 'Kirim reminder belajar dan tugas secara otomatis',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'reminder_inactive_days',
                'value' => '3',
                'type' => 'integer',
                'group' => 'reminder',
                'label' => 'Hari Tidak Aktif',
                'description' => 'Kirim reminder setelah siswa tidak aktif selama X hari',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'reminder_frequency_days',
                'value' => '7',
                'type' => 'integer',
                'group' => 'reminder',
                'label' => 'Frekuensi Reminder (hari)',
                'description' => 'Jangan kirim ulang reminder dalam X hari',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'reminder_send_time',
                'value' => '08:00',
                'type' => 'string',
                'group' => 'reminder',
                'label' => 'Jam Pengiriman',
                'description' => 'Jam berapa reminder dikirim setiap hari',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            // Notification Toggles
            [
                'key' => 'notif_enrollment_student',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'toggle',
                'label' => 'Notifikasi Enrollment (Student)',
                'description' => 'Kirim email ke student saat mendaftar kursus',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'notif_enrollment_instructor',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'toggle',
                'label' => 'Notifikasi Enrollment (Instructor)',
                'description' => 'Beritahu instructor saat ada siswa baru',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'notif_payment_admin',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'toggle',
                'label' => 'Notifikasi Pembayaran (Admin)',
                'description' => 'Beritahu admin saat ada pembayaran masuk',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'notif_submission_instructor',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'toggle',
                'label' => 'Notifikasi Tugas Baru (Instructor)',
                'description' => 'Beritahu instructor saat ada tugas masuk',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'notif_grading_student',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'toggle',
                'label' => 'Notifikasi Penilaian (Student)',
                'description' => 'Kirim email ke student saat tugas dinilai',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'notif_certificate_student',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'toggle',
                'label' => 'Notifikasi Sertifikat (Student)',
                'description' => 'Kirim email ke student saat sertifikat terbit',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'notif_invoice_student',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'toggle',
                'label' => 'Invoice Pembayaran (Student)',
                'description' => 'Kirim invoice email ke student setelah pembayaran',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'notif_learning_reminder',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'toggle',
                'label' => 'Reminder Belajar',
                'description' => 'Ingatkan siswa yang tidak aktif belajar',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'notif_assignment_reminder',
                'value' => '1',
                'type' => 'boolean',
                'group' => 'toggle',
                'label' => 'Reminder Tugas Akhir',
                'description' => 'Ingatkan siswa yang belum mengumpulkan tugas',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_settings');
    }
};
