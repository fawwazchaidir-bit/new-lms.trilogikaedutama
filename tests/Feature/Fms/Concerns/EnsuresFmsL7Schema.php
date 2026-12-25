<?php

namespace Tests\Feature\Fms\Concerns;

use App\Services\Fms\FmsOutboxSchema;
use Illuminate\Support\Facades\DB;

/**
 * Pastikan skema L-7 (kolom fms_outbox dan tabel fms_tindakan_admin) ada sebelum tes berjalan.
 *
 * FmsOutboxMigrationTest (tes L-1) menjatuhkan fms_outbox lalu membuatnya kembali dalam bentuk LAMA di tengah suite (tanpa kolom
 * L-7), dan DDL MySQL meng-commit transaksi tes. Tes yang berjalan sesudahnya dalam proses yang sama, atau tes yang dijalankan
 * dalam urutan acak, bisa menemukan skema lama. Dipanggil di setUp() SETELAH parent::setUp(): bila skema L-7 hilang, transaksi
 * tes ditutup, kedua migrasi L-7 dijalankan (up() aman diulang), dan transaksi dibuka lagi. tests/TestCase.php tidak diubah.
 */
trait EnsuresFmsL7Schema
{
    protected function ensureFmsL7Schema(): void
    {
        if (FmsOutboxSchema::hasL7()) {
            return;
        }

        DB::rollBack();

        foreach (['2026_12_26_100000_add_l7_columns_to_fms_outbox_table.php', '2026_12_26_110000_create_fms_tindakan_admin_table.php'] as $file) {
            (require base_path('database/migrations/'.$file))->up();
        }

        DB::beginTransaction();
    }
}
