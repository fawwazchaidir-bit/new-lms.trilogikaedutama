<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket D2: cache PDF sertifikat. ADITIF: dua kolom nullable di akhir tabel, tidak ada kolom lama yang diubah.
 *
 * - pdf_path: path RELATIF di disk privat 'local' (storage/app/private), mis. certificate-pdf/<hash>-<sidik>.pdf.
 * - pdf_generated_at: kapan PDF terakhir dibuat; cache dianggap basah bila certificates.updated_at <= nilai ini.
 *
 * Baris yang sudah ada tetap NULL sampai unduhan pertama (PDF dibuat lalu disimpan). down() hanya membuang dua kolom
 * itu; berkas PDF di disk tidak disentuh (dibuat ulang otomatis bila kolom kembali ada).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificates', function (Blueprint $table) {
            if (! Schema::hasColumn('certificates', 'pdf_path')) {
                $table->string('pdf_path')->nullable();
            }
            if (! Schema::hasColumn('certificates', 'pdf_generated_at')) {
                $table->timestamp('pdf_generated_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Tanpa pengecekan hasColumn: pada --pretend pengecekan itu selalu salah sehingga SQL drop tidak tercetak.
        Schema::table('certificates', function (Blueprint $table) {
            $table->dropColumn(['pdf_generated_at', 'pdf_path']);
        });
    }
};
