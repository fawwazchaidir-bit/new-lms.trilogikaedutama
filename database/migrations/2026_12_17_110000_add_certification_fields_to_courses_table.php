<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E11): pemisahan E-Learning Mandiri dan Pelatihan & Sertifikasi BNSP di halaman program.
 *
 * Empat kolom ADITIF dan semuanya nullable (kursus yang belum diisi tidak berubah perilakunya):
 * - related_certification_url   : URL program BNSP di web utama (divalidasi https + domain web utama di form admin)
 * - certification_price_label   : teks bebas harga program BNSP, mis. "mulai Rp2.025.000"
 * - certification_requirements  : syarat singkat program BNSP
 * - alumni_discount_percent     : potongan untuk alumni e-learning, 0-50 (dipakai E13 dan aturan klaim 7.3)
 *
 * Sengaja terpisah dari courses.bnsp_certification_link yang sudah ada (tautan pendaftaran yang tampil di halaman
 * selesai setelah tugas akhir): itu urusan alur belajar, ini urusan halaman penjualan.
 */
return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'related_certification_url' => fn (Blueprint $t) => $t->string('related_certification_url', 500)->nullable()->after('bnsp_certification_link'),
            'certification_price_label' => fn (Blueprint $t) => $t->string('certification_price_label', 120)->nullable()->after('related_certification_url'),
            'certification_requirements' => fn (Blueprint $t) => $t->string('certification_requirements', 500)->nullable()->after('certification_price_label'),
            'alumni_discount_percent' => fn (Blueprint $t) => $t->unsignedTinyInteger('alumni_discount_percent')->nullable()->after('certification_requirements'),
        ];

        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn('courses', $name)) {
                Schema::table('courses', fn (Blueprint $table) => $add($table));
            }
        }
    }

    public function down(): void
    {
        $existing = array_values(array_filter(
            ['related_certification_url', 'certification_price_label', 'certification_requirements', 'alumni_discount_percent'],
            fn (string $column) => Schema::hasColumn('courses', $column)
        ));

        if ($existing !== []) {
            Schema::table('courses', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
