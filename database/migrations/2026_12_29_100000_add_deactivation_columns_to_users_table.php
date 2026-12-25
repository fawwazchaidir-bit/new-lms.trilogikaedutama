<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L-13b: akun dinonaktifkan, bukan dihapus (keputusan U4). Menghapus akun adalah hapus permanen berantai (FK onDelete cascade):
 * akun peserta membawa transaksi, enrollment, sertifikat, dan progresnya; akun instruktur membawa semua kursusnya, lalu transaksi
 * dan enrollment kursus itu. Akun nonaktif tidak bisa masuk, tetapi seluruh datanya tetap utuh dan bisa diaktifkan kembali.
 *
 * ADITIF: dua kolom baru yang nullable pada `users`. Tidak ada kolom lama yang diubah atau dihapus, tidak ada data yang diisi atau
 * diubah (semua akun lama otomatis deactivated_at = NULL = aktif), dan FK cascade yang ada TIDAK disentuh (keputusan U6).
 *
 *  - deactivated_at: kapan akun dinonaktifkan. NULL = aktif.
 *  - deactivated_by: id pelaku (admin atau superadmin) yang menonaktifkan. FK ke users dengan ON DELETE SET NULL (preseden
 *    archived_by dan graded_by): menghapus akun pelaku tidak boleh menahan atau menghapus akun yang dinonaktifkannya; yang hilang
 *    hanya identitas pelaku.
 *
 * Tanpa indeks baru selain yang dibuat FK: login memakai indeks unik email, dan penyaringan "nonaktif" hanya di daftar pengguna
 * admin (tabel kecil).
 *
 * Aman dijalankan ulang: up() bertahap (DDL MySQL tidak transaksional, jadi migrasi yang terhenti di tengah dilengkapi saat dijalankan
 * ulang: kolom, lalu kolom kedua, lalu FK, masing-masing hanya bila belum ada); down() melepas FK lalu membuang kolom hanya bila ada
 * dan tidak menyentuh kolom lain.
 *
 * PERINGATAN down(): membuang kolom MENGHAPUS status nonaktif. Akun yang sedang dinonaktifkan bisa masuk lagi di kode lama (yang tidak
 * mengenal kolom ini). Catat dan kunci akun-akun itu lebih dulu (lihat docs/paket-e/L13B-SUPERADMIN-NONAKTIFKAN-AKUN.md, bagian Rollback).
 *
 * Urutan deploy: kode L-13b yang terpasang SEBELUM migrasi ini tetap aman (App\Support\AkunNonaktif membaca atribut model, bukan SQL
 * ke kolom, dan aksi nonaktifkan/aktifkan menolak dengan pesan sampai kolom ada).
 */
return new class extends Migration
{
    private const TABLE = 'users';

    private const FK_NAME = 'users_deactivated_by_fk';

    public function up(): void
    {
        if (! Schema::hasColumn(self::TABLE, 'deactivated_at')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->timestamp('deactivated_at')->nullable();
            });
        }

        if (! Schema::hasColumn(self::TABLE, 'deactivated_by')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unsignedBigInteger('deactivated_by')->nullable();
            });
        }

        if (! $this->deactivatedByForeignKey()) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->foreign('deactivated_by', self::FK_NAME)->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Nama FK dibaca dari skema (bukan ditebak): FK yang dibuat tangan atau oleh versi lain tetap terlepas.
        if ($fk = $this->deactivatedByForeignKey()) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropForeign($fk['name']));
        }

        foreach (['deactivated_by', 'deactivated_at'] as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    /** @return array<string,mixed>|null */
    private function deactivatedByForeignKey(): ?array
    {
        return collect(Schema::getForeignKeys(self::TABLE))
            ->first(fn ($fk) => $fk['columns'] === ['deactivated_by']);
    }
};
