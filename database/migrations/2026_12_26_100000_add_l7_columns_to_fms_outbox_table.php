<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L-7 (sisa kontrak final dan K-U2): kolom baru di fms_outbox. ADITIF: tidak ada kolom lama yang diubah atau dihapus, semua kolom
 * baru nullable atau bernilai bawaan (baris lama tetap utuh dan tetap sah), dan tidak ada data yang diisi di sini.
 *
 *  - percobaan_manual            : n pada kunci Idempotency 'lms-tx:<id>:r<n>' (naik tiap Kirim ulang manual; 0 = kunci biasa);
 *  - dilepas_at, alasan_disetujui: cuplikan persetujuan admin (Lepas atau Kirim ulang): alasan keadaan yang disetujui tidak menahan
 *                                  baris lagi saat pemeriksaan ulang sebelum kirim, kejadian D3 BARU menahan lagi;
 *  - ditutup_at                  : waktu Tutup tanpa kwitansi (dasar umur retensi K-U2 untuk baris 'ditutup');
 *  - ditandai_setelah_kirim_*    : tanda D3 yang jatuh SESUDAH baris terkirim (baris tidak berubah statusnya), beserta catatannya;
 *  - catatan_backfill            : perlakuan periode akses pada baris hasil fms:outbox-backfill;
 *  - pii_purged_at               : waktu fms:outbox-prune mengosongkan nama, email, dan NPWP pembeli di payload_json;
 *  - finance_notified_at         : penanda email ringkasan finance (bermakna saat status perlu_ditinjau).
 *
 * Kolom waktu memakai DATETIME (bukan TIMESTAMP yang berhenti di 2038), seperti migrasi fms_outbox. Tiap kolom dan indeks
 * ditambahkan hanya bila belum ada, dan down() membuang hanya yang ada: aman dijalankan ulang bila terhenti di tengah. down()
 * membuang data L-7 pada kolom-kolom itu (itu sifat membatalkan struktur baru); kolom lama tidak tersentuh.
 */
return new class extends Migration
{
    private const TABLE = 'fms_outbox';

    private const INDEXES = [
        'fms_outbox_retensi_index' => ['status', 'pii_purged_at'],
        'fms_outbox_notifikasi_index' => ['status', 'finance_notified_at'],
    ];

    public function up(): void
    {
        // Migrasi fms_outbox belum jalan (urutan tidak lazim): tidak ada yang ditambah.
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach ($this->columns() as $name => $definition) {
            if (! Schema::hasColumn(self::TABLE, $name)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $definition($table));
            }
        }

        foreach (self::INDEXES as $name => $columns) {
            if (! Schema::hasIndex(self::TABLE, $name)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        // Indeks dibuang lebih dulu: kolomnya tidak dapat dibuang selama masih dipakai indeks.
        foreach (array_keys(self::INDEXES) as $name) {
            if (Schema::hasIndex(self::TABLE, $name)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropIndex($name));
            }
        }

        foreach (array_keys($this->columns()) as $name) {
            if (Schema::hasColumn(self::TABLE, $name)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($name));
            }
        }
    }

    /** @return array<string, \Closure(Blueprint): mixed> nama kolom => definisi (satu kolom per ALTER agar bagian yang sudah ada tidak mengulang) */
    private function columns(): array
    {
        return [
            'percobaan_manual' => fn (Blueprint $table) => $table->unsignedInteger('percobaan_manual')->default(0),
            'dilepas_at' => fn (Blueprint $table) => $table->dateTime('dilepas_at')->nullable(),
            'alasan_disetujui' => fn (Blueprint $table) => $table->string('alasan_disetujui', 255)->nullable(),
            'ditutup_at' => fn (Blueprint $table) => $table->dateTime('ditutup_at')->nullable(),
            'ditandai_setelah_kirim_at' => fn (Blueprint $table) => $table->dateTime('ditandai_setelah_kirim_at')->nullable(),
            'ditandai_setelah_kirim_catatan' => fn (Blueprint $table) => $table->text('ditandai_setelah_kirim_catatan')->nullable(),
            'catatan_backfill' => fn (Blueprint $table) => $table->text('catatan_backfill')->nullable(),
            'pii_purged_at' => fn (Blueprint $table) => $table->dateTime('pii_purged_at')->nullable(),
            'finance_notified_at' => fn (Blueprint $table) => $table->dateTime('finance_notified_at')->nullable(),
        ];
    }
};
