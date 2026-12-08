<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan akun yang sudah diproses oleh `php artisan lms:reset-legacy-enroll-passwords --execute`.
 * Penanda ini sengaja terpisah dari users.updated_at: perintah itu sendiri menggeser updated_at, dan tanpa catatan
 * ini akun yang sudah di-reset (atau sudah dipasangi password pilihan pemiliknya) bisa terpilih lagi di jalankan berikutnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_password_resets', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->timestamp('processed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_password_resets');
    }
};
