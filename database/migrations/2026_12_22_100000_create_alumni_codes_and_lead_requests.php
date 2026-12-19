<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E13). ADITIF: dua tabel baru.
 *
 *  - alumni_codes: kode potongan untuk lulusan e-learning yang mendaftar program BNSP di WEB UTAMA. Dibuat sekali per pengguna
 *    per kursus saat sertifikat terbit. SENGAJA terpisah dari promo_codes (kode ini dipakai di web utama, bukan di checkout LMS;
 *    memisahkannya tidak menyentuh kode promo yang diuji D3).
 *  - lead_requests: permintaan "Kabari saya" (jadwal batch berikutnya). Satu per jenis per pengguna per kursus; sumber ekspor bila
 *    kelak ada CRM.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('alumni_codes')) {
            Schema::create('alumni_codes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('course_id')->constrained()->cascadeOnDelete();
                $table->string('code', 24)->unique();
                $table->unsignedTinyInteger('percent');
                $table->timestamp('expires_at');
                $table->timestamp('redeemed_at')->nullable();
                $table->string('redeemed_ref', 120)->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'course_id']);
            });
        }

        if (! Schema::hasTable('lead_requests')) {
            Schema::create('lead_requests', function (Blueprint $table) {
                $table->id();
                $table->string('type', 40);
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('course_id')->constrained()->cascadeOnDelete();
                $table->string('name', 255);
                $table->string('email', 255);
                $table->string('whatsapp', 40)->nullable();
                $table->timestamp('requested_at');
                $table->timestamp('notified_at')->nullable();
                $table->timestamps();

                $table->unique(['type', 'user_id', 'course_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_requests');
        Schema::dropIfExists('alumni_codes');
    }
};
