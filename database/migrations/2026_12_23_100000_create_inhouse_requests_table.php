<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E8): permintaan penawaran In-House dari halaman program. Tabel BARU (aditif); tidak menyentuh tabel yang ada.
 *
 *  - course_id nullable + nullOnDelete: permintaan tidak hilang bila kursusnya dihapus; course_title menyimpan judulnya saat diminta.
 *  - phone disimpan ternormalisasi (62...); notes dibatasi di aplikasi.
 *  - attribution: UTM/fbclid/gclid dari sesi (Attribution), untuk melihat iklan mana yang menghasilkan permintaan.
 *  - sales_notified_at: penanda atomik "email ke SALES_EMAIL sudah diantrekan" (dilepas bila pengiriman gagal permanen).
 *  - contacted_at: diisi admin setelah tim sales menghubungi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inhouse_requests')) {
            return;
        }

        Schema::create('inhouse_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('course_title', 255);
            $table->string('name', 100);
            $table->string('organization', 150);
            $table->unsignedInteger('participants');
            $table->string('phone', 20);
            $table->string('email', 255);
            $table->text('notes')->nullable();
            $table->json('attribution')->nullable();
            $table->dateTime('sales_notified_at')->nullable();
            $table->dateTime('contacted_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inhouse_requests');
    }
};
