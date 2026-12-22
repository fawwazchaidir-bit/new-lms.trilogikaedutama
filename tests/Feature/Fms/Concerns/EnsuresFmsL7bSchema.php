<?php

namespace Tests\Feature\Fms\Concerns;

use App\Services\Fms\FmsOutboxSchema;
use Illuminate\Support\Facades\DB;

/**
 * Pastikan skema L-7 DAN L-7b (kolom sidik_kredensial di fms_outbox) ada sebelum tes berjalan.
 *
 * FmsOutboxMigrationTest (tes L-1) menjatuhkan fms_outbox lalu membuatnya kembali dalam bentuk LAMA di tengah suite (tanpa kolom
 * L-7 maupun L-7b), dan DDL MySQL meng-commit transaksi tes. Tes penahanan target (L-7b) yang berjalan sesudahnya dalam proses yang
 * sama, atau dalam urutan acak, bisa menemukan skema lama. Dipanggil di setUp() SETELAH parent::setUp(): bila skema hilang,
 * transaksi tes ditutup, migrasi yang kurang dijalankan (up() aman diulang), dan transaksi dibuka lagi. Pola yang sama dengan
 * EnsuresFmsL7Schema; tests/TestCase.php tidak diubah.
 */
trait EnsuresFmsL7bSchema
{
    protected function ensureFmsL7bSchema(): void
    {
        if (FmsOutboxSchema::hasL7() && FmsOutboxSchema::hasL7b()) {
            return;
        }

        DB::rollBack();

        foreach ([
            '2026_12_26_100000_add_l7_columns_to_fms_outbox_table.php',
            '2026_12_26_110000_create_fms_tindakan_admin_table.php',
            '2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table.php',
        ] as $file) {
            (require base_path('database/migrations/'.$file))->up();
        }

        DB::beginTransaction();
    }
}
