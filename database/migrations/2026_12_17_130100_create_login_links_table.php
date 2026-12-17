<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E1, 2.4): tautan masuk lewat email ("magic link"). Yang disimpan HANYA hash token (SHA-256): isi tabel
 * ini tidak cukup untuk masuk sebagai siapa pun. Berlaku 15 menit, sekali pakai.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('login_links')) {
            Schema::create('login_links', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->char('token_hash', 64)->unique();
                $table->string('redirect_to', 500)->nullable();
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamps();

                $table->index(['user_id', 'used_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('login_links');
    }
};
