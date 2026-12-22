<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E5): profil fasilitator yang TAMPIL PUBLIK di halaman program (foto, gelar, ringkasan pengalaman).
 * Sengaja tabel terpisah, bukan users.bio/users.avatar: kolom itu data akun pribadi, sedangkan profil ini hanya terbit
 * bila admin mengisinya untuk ditampilkan. ADITIF: tabel baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('instructor_profiles')) {
            Schema::create('instructor_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
                $table->string('title', 160)->nullable();
                $table->text('bio')->nullable();
                $table->string('photo_path', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_profiles');
    }
};
