<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E5): isi halaman program Desain D yang diisi admin (menggantikan config/program_pages.php, yang tetap jadi cadangan).
 *
 * Semua kolom ADITIF dan nullable. NULL = belum diisi (halaman memakai config, lalu menyembunyikan bagiannya); nilai kosong
 * ('' atau []) = admin sengaja mengosongkan (config TIDAK dipakai, bagian disembunyikan).
 *
 *  - headline          : judul berbasis hasil (H1)
 *  - target_audience   : JSON daftar persona "Untuk siapa kelas ini?"
 *  - requirements      : JSON daftar "Yang perlu disiapkan" (bukan syarat membeli)
 *  - includes          : JSON daftar "Yang Anda dapatkan"
 *  - price_compare     : harga coret (hanya tampil bila lebih besar dari harga kelas)
 *  - price_note        : catatan harga, mis. "Belum termasuk biaya uji kompetensi BNSP"
 *  - intro_video_url   : video perkenalan YouTube (divalidasi YoutubeUrl); bila diisi jadi video kartu beli
 *  - next_batch_at     : batch berikutnya, dipakai E9 (belum tampil)
 *  - seats_left        : sisa kursi, dipakai E9 (belum tampil)
 *  - page_content      : JSON sisa isi halaman (subjudul, kartu materi, persona, isi kelas, judul penutup, baris klaim, gambar)
 */
return new class extends Migration
{
    private const COLUMNS = ['headline', 'target_audience', 'requirements', 'includes', 'price_compare', 'price_note', 'intro_video_url', 'next_batch_at', 'seats_left', 'page_content'];

    public function up(): void
    {
        $columns = [
            'headline' => fn (Blueprint $t) => $t->string('headline', 160)->nullable(),
            'target_audience' => fn (Blueprint $t) => $t->json('target_audience')->nullable(),
            'requirements' => fn (Blueprint $t) => $t->json('requirements')->nullable(),
            'includes' => fn (Blueprint $t) => $t->json('includes')->nullable(),
            'price_compare' => fn (Blueprint $t) => $t->decimal('price_compare', 12, 2)->nullable(),
            'price_note' => fn (Blueprint $t) => $t->string('price_note', 160)->nullable(),
            'intro_video_url' => fn (Blueprint $t) => $t->string('intro_video_url', 255)->nullable(),
            'next_batch_at' => fn (Blueprint $t) => $t->timestamp('next_batch_at')->nullable(),
            'seats_left' => fn (Blueprint $t) => $t->unsignedInteger('seats_left')->nullable(),
            'page_content' => fn (Blueprint $t) => $t->json('page_content')->nullable(),
        ];

        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn('courses', $name)) {
                Schema::table('courses', fn (Blueprint $table) => $add($table));
            }
        }
    }

    public function down(): void
    {
        $existing = array_values(array_filter(self::COLUMNS, fn (string $column) => Schema::hasColumn('courses', $column)));

        if ($existing !== []) {
            Schema::table('courses', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
