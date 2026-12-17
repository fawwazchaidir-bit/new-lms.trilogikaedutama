<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paket E (E7): pembeli yang meminta invoice resmi untuk perusahaan. Data disimpan di TRANSAKSI (bukan di profil pengguna),
 * karena tiap pembelian bisa atas nama badan yang berbeda.
 *
 *  - invoice_requested : pembeli mencentang "Dibayar oleh perusahaan / butuh invoice resmi"
 *  - company_name, company_npwp (hanya angka, 15 atau 16 digit), company_address, billing_email
 *  - finance_emailed_at: waktu email permintaan invoice dikirim ke tim finance (penanda agar terkirim SEKALI per transaksi)
 *
 * ADITIF: kolom baru, semuanya nullable atau berdefault; baris lama tidak berubah. LMS tidak menerbitkan nomor invoice.
 */
return new class extends Migration
{
    private const COLUMNS = ['invoice_requested', 'company_name', 'company_npwp', 'company_address', 'billing_email', 'finance_emailed_at'];

    public function up(): void
    {
        $columns = [
            'invoice_requested' => fn (Blueprint $t) => $t->boolean('invoice_requested')->default(false),
            'company_name' => fn (Blueprint $t) => $t->string('company_name', 160)->nullable(),
            'company_npwp' => fn (Blueprint $t) => $t->string('company_npwp', 16)->nullable(),
            'company_address' => fn (Blueprint $t) => $t->string('company_address', 500)->nullable(),
            'billing_email' => fn (Blueprint $t) => $t->string('billing_email', 255)->nullable(),
            'finance_emailed_at' => fn (Blueprint $t) => $t->timestamp('finance_emailed_at')->nullable(),
        ];

        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn('transactions', $name)) {
                Schema::table('transactions', fn (Blueprint $table) => $add($table));
            }
        }
    }

    public function down(): void
    {
        $existing = array_values(array_filter(self::COLUMNS, fn (string $column) => Schema::hasColumn('transactions', $column)));

        if ($existing !== []) {
            Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
