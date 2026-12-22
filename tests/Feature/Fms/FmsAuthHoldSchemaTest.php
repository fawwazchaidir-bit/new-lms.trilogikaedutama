<?php

namespace Tests\Feature\Fms;

use App\Services\Fms\FmsOutboxSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7bSchema;
use Tests\TestCase;

/**
 * L-7b (L7-1): migrasi ADITIF kolom fms_outbox.sidik_kredensial. down() dijalankan sungguhan oleh tes ini dan skema dipulihkan di
 * finally. DDL meng-commit transaksi tes MySQL, jadi data yang dibuat di sini (satu baris outbox langsung, tanpa transaksi) dihapus
 * sendiri di finally. Latihan penuh dengan banyak data: docs/paket-fms/L7B-LATIHAN-MIGRASI.md.
 */
class FmsAuthHoldSchemaTest extends TestCase
{
    use EnsuresFmsL7bSchema;
    use RefreshDatabase;

    private const COLUMN = 'sidik_kredensial';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7bSchema();
    }

    private function migration(): object
    {
        return require base_path('database/migrations/2026_12_27_100000_add_sidik_kredensial_to_fms_outbox_table.php');
    }

    /** @return list<string> kolom fms_outbox selain kolom baru */
    private function oldColumns(): array
    {
        return array_values(array_diff(Schema::getColumnListing('fms_outbox'), [self::COLUMN]));
    }

    public function test_kolom_ada_nullable_pendek_dan_tanpa_nilai_bawaan(): void
    {
        $this->assertTrue(Schema::hasColumn('fms_outbox', self::COLUMN));
        $this->assertTrue(FmsOutboxSchema::hasL7b());

        $column = collect(Schema::getColumns('fms_outbox'))->firstWhere('name', self::COLUMN);

        $this->assertTrue($column['nullable'], 'baris lama tetap sah tanpa nilai');
        $this->assertContains($column['default'], [null, 'NULL'], 'tanpa nilai bawaan');
        $this->assertStringContainsString('(16)', (string) $column['type'], 'hanya 16 karakter: cukup untuk sidik, tidak cukup untuk menyimpan rahasia');
    }

    public function test_baris_yang_dibuat_tanpa_menyebut_kolom_baru_mendapat_null(): void
    {
        $id = DB::table('fms_outbox')->insertGetId(['transaction_id' => 1, 'target' => 'staging', 'order_id' => 'TRX-A', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertNull(DB::table('fms_outbox')->find($id)->{self::COLUMN});
    }

    public function test_kolom_hanya_menambah_dan_indeks_lama_tetap(): void
    {
        foreach (['fms_outbox_tx_target_dedupe_unique', 'fms_outbox_pick_index', 'fms_outbox_order_id_index'] as $name) {
            $this->assertTrue(Schema::hasIndex('fms_outbox', $name), $name.' (lama) harus tetap');
        }

        $columns = Schema::getColumnListing('fms_outbox');
        $this->assertSame(self::COLUMN, end($columns), 'ditambah di akhir seperti migrasi L-7');
    }

    public function test_down_membuang_hanya_kolom_baru_dan_aman_diulang_lalu_up_memulihkannya(): void
    {
        $migration = $this->migration();
        $old = $this->oldColumns();
        $tablesBefore = array_column(Schema::getTables(), 'name');
        $this->assertContains('payload_json', $old, 'prasyarat: kolom lama ada');

        try {
            $migration->down();

            $this->assertFalse(Schema::hasColumn('fms_outbox', self::COLUMN));
            $this->assertFalse(FmsOutboxSchema::hasL7b());
            $this->assertSame($old, Schema::getColumnListing('fms_outbox'), 'kolom lama (termasuk kolom L-7) utuh dan berurutan sama');
            $this->assertEqualsCanonicalizing($tablesBefore, array_column(Schema::getTables(), 'name'), 'tabel lain utuh');
            $this->assertTrue(FmsOutboxSchema::hasL7(), 'kolom dan tabel L-7 tidak tersentuh');

            // Aman diulang (rollback yang terhenti di tengah lalu dijalankan lagi tidak boleh galat).
            $migration->down();
            $this->assertFalse(Schema::hasColumn('fms_outbox', self::COLUMN));
        } finally {
            $migration->up();
        }

        $this->assertTrue(FmsOutboxSchema::hasL7b());
        $this->assertSame($old, $this->oldColumns());
    }

    public function test_up_aman_dijalankan_dua_kali(): void
    {
        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $columns = Schema::getColumnListing('fms_outbox');
        $this->assertSame(1, count(array_keys($columns, self::COLUMN, true)), 'kolom tidak ganda');
    }

    public function test_up_down_up_membiarkan_nilai_kolom_lama_sebuah_baris_tidak_berubah(): void
    {
        $migration = $this->migration();

        $id = DB::table('fms_outbox')->insertGetId([
            'transaction_id' => 987101, 'target' => 'produksi', 'kind' => 'sale', 'dedupe_key' => 'sale', 'status' => 'gagal',
            'alasan_kode' => null, 'order_id' => 'TRX-LAMA-7B', 'midtrans_transaction_id' => 'mid-7b', 'gross_amount' => 299000,
            'payload_json' => '{"a":1}', 'payload_sha256' => hash('sha256', '{"a":1}'), 'attempts' => 1, 'last_http_status' => 401,
            'last_reason' => 'AUTH_FAILED', self::COLUMN => 'abcdef0123456789',
            'created_at' => '2027-01-12 07:00:00', 'updated_at' => '2027-01-12 07:00:00',
        ]);

        $old = $this->oldColumns();
        $snapshot = fn () => collect((array) DB::table('fms_outbox')->find($id))->only($old)->all();
        $before = $snapshot();

        try {
            $migration->down();
            $this->assertSame($before, $snapshot(), 'sesudah down(): kolom lama sama');

            $migration->up();
            $this->assertSame($before, $snapshot(), 'sesudah up() ulang: kolom lama sama');
            $this->assertNull(DB::table('fms_outbox')->find($id)->{self::COLUMN}, 'down() membuang sidik: penahanan lepas (perilaku sebelum L-7b)');
        } finally {
            $migration->up();
            DB::table('fms_outbox')->where('id', $id)->delete();
        }

        $this->assertSame(0, DB::table('fms_outbox')->where('transaction_id', 987101)->count(), 'baris uji dihapus');
    }

    public function test_migrasi_tidak_gagal_bila_tabel_outbox_belum_ada(): void
    {
        $migration = $this->migration();
        $outbox = require base_path('database/migrations/2026_12_25_110000_create_fms_outbox_table.php');
        $columnsL7 = require base_path('database/migrations/2026_12_26_100000_add_l7_columns_to_fms_outbox_table.php');

        try {
            // Urutan tidak lazim: tabel fms_outbox belum ada. up() dan down() tidak boleh melempar galat dan tidak membuat tabel.
            $outbox->down();
            $this->assertFalse(Schema::hasTable('fms_outbox'));
            $this->assertFalse(FmsOutboxSchema::hasL7b());

            $migration->up();
            $migration->down();

            $this->assertFalse(Schema::hasTable('fms_outbox'), 'migrasi ini tidak membuat tabel');
        } finally {
            $outbox->up();
            $columnsL7->up();
            $migration->up();
        }

        $this->assertTrue(FmsOutboxSchema::hasL7b());
        $this->assertTrue(FmsOutboxSchema::hasL7());
    }
}
