<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L-10: arsip soal Post-Test. Soal yang sudah dikerjakan peserta dikunci (tidak bisa dihapus), padahal admin perlu berhenti
 * memakainya (mis. UK-nya dibuang). Soal "arsip" tetap ada untuk riwayat nilai, tetapi tidak pernah diundi lagi.
 *
 * ADITIF: dua kolom baru yang nullable. Tidak ada kolom lama yang diubah atau dihapus dan tidak ada data yang diisi atau diubah:
 * semua soal lama otomatis archived_at = NULL (= aktif).
 *
 *  - archived_at: kapan soal diarsipkan. NULL = aktif (ikut diundi dan dihitung di pool/kuota).
 *  - archived_by: id staf (admin/instruktur) yang mengarsipkan. FK ke users dengan ON DELETE SET NULL (preseden graded_by, created_by,
 *    dan course_module_id): menghapus akun staf tidak boleh menahan atau menghapus soal; yang hilang hanya identitas pengarsip.
 *
 * Tanpa indeks baru: setiap kueri soal aktif memfilter post_test_id (sudah terindeks: ptq_posttest_order_idx, ptq_test_module_idx)
 * lalu archived_at IS NULL pada ratusan baris.
 *
 * Aman dijalankan ulang: up() bertahap (DDL MySQL tidak transaksional, jadi migrasi yang terhenti di tengah dilengkapi saat dijalankan
 * ulang: kolom, lalu kolom kedua, lalu FK, masing-masing hanya bila belum ada); down() melepas FK lalu membuang kolom hanya bila ada
 * dan tidak menyentuh kolom lain.
 *
 * Urutan deploy: kode L-10 yang terpasang SEBELUM migrasi ini tetap aman (App\Support\PostTestArchiveSchema membuat relasi soal
 * berperilaku seperti sebelum L-10 dan menyembunyikan tombol arsip), tetapi perlindungan "soal arsip tidak diundi" baru aktif sesudah
 * `php artisan migrate`. Jangan mengumumkan fitur arsip ke admin sebelum migrasi dijalankan.
 */
return new class extends Migration
{
    private const TABLE = 'post_test_questions';

    private const FK_NAME = 'ptq_archived_by_fk';

    public function up(): void
    {
        // Migrasi post_test_questions belum jalan (urutan tidak lazim): tidak ada yang ditambah.
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        if (! Schema::hasColumn(self::TABLE, 'archived_at')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->timestamp('archived_at')->nullable()->after('point');
            });
        }

        if (! Schema::hasColumn(self::TABLE, 'archived_by')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unsignedBigInteger('archived_by')->nullable()->after('archived_at');
            });
        }

        if (! $this->archivedByForeignKey()) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->foreign('archived_by', self::FK_NAME)->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        // Nama FK dibaca dari skema (bukan ditebak): FK yang dibuat tangan atau oleh versi lain tetap terlepas.
        if ($fk = $this->archivedByForeignKey()) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropForeign($fk['name']));
        }

        foreach (['archived_by', 'archived_at'] as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    /** @return array<string,mixed>|null */
    private function archivedByForeignKey(): ?array
    {
        return collect(Schema::getForeignKeys(self::TABLE))
            ->first(fn ($fk) => $fk['columns'] === ['archived_by']);
    }
};
