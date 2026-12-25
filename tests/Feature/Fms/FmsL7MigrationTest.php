<?php

namespace Tests\Feature\Fms;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\TestCase;

/**
 * L-7: migrasi ADITIF (kolom baru di fms_outbox dan tabel riwayat tindakan admin). down() dijalankan sungguhan oleh tes ini dan
 * skema dipulihkan di finally. DDL meng-commit transaksi tes MySQL, jadi satu-satunya data yang dibuat di sini (satu baris outbox
 * langsung, tanpa transaksi) dihapus sendiri di finally. Latihan penuh dengan banyak data: docs/paket-fms/L7-LATIHAN-MIGRASI.md.
 */
class FmsL7MigrationTest extends TestCase
{
    use EnsuresFmsL7Schema;
    use RefreshDatabase;

    private const NEW_COLUMNS = [
        'percobaan_manual', 'dilepas_at', 'alasan_disetujui', 'ditutup_at', 'ditandai_setelah_kirim_at',
        'ditandai_setelah_kirim_catatan', 'catatan_backfill', 'pii_purged_at', 'finance_notified_at',
    ];

    private const INDEXES = [
        'fms_outbox_retensi_index' => ['status', 'pii_purged_at'],
        'fms_outbox_notifikasi_index' => ['status', 'finance_notified_at'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureFmsL7Schema();
    }

    private function columnsMigration(): object
    {
        return require base_path('database/migrations/2026_12_26_100000_add_l7_columns_to_fms_outbox_table.php');
    }

    private function historyMigration(): object
    {
        return require base_path('database/migrations/2026_12_26_110000_create_fms_tindakan_admin_table.php');
    }

    private function oldColumns(): array
    {
        return array_values(array_diff(Schema::getColumnListing('fms_outbox'), self::NEW_COLUMNS));
    }

    public function test_kolom_baru_ada_semuanya_nullable_kecuali_percobaan_manual_yang_bawaannya_nol(): void
    {
        $this->assertTrue(Schema::hasColumns('fms_outbox', self::NEW_COLUMNS));

        $columns = collect(Schema::getColumns('fms_outbox'))->keyBy('name');

        foreach (array_diff(self::NEW_COLUMNS, ['percobaan_manual']) as $name) {
            $this->assertTrue($columns[$name]['nullable'], $name.' harus nullable (baris lama tidak berubah)');
        }

        $this->assertFalse($columns['percobaan_manual']['nullable']);

        // Perilaku nyata: baris yang dibuat tanpa menyebut kolom baru mendapat 0 dan NULL.
        $id = DB::table('fms_outbox')->insertGetId(['transaction_id' => 1, 'target' => 'staging', 'order_id' => 'TRX-A', 'created_at' => now(), 'updated_at' => now()]);
        $row = DB::table('fms_outbox')->find($id);

        $this->assertSame(0, (int) $row->percobaan_manual);
        foreach (array_diff(self::NEW_COLUMNS, ['percobaan_manual']) as $name) {
            $this->assertNull($row->{$name}, $name);
        }
    }

    public function test_kolom_waktu_memakai_datetime_bukan_timestamp(): void
    {
        $columns = collect(Schema::getColumns('fms_outbox'))->keyBy('name');

        foreach (['dilepas_at', 'ditutup_at', 'ditandai_setelah_kirim_at', 'pii_purged_at', 'finance_notified_at'] as $name) {
            $this->assertSame('datetime', $columns[$name]['type_name'], $name.': TIMESTAMP berhenti di 2038');
        }
    }

    public function test_dua_indeks_baru_ada_dengan_kolom_yang_dirancang(): void
    {
        $indexes = collect(Schema::getIndexes('fms_outbox'))->keyBy('name');

        foreach (self::INDEXES as $name => $columns) {
            $this->assertTrue(Schema::hasIndex('fms_outbox', $name), $name);
            $this->assertSame($columns, $indexes[$name]['columns'], $name);
        }
    }

    public function test_tabel_riwayat_ada_tanpa_kunci_asing_dan_tidak_ada_kunci_asing_yang_menunjuk_fms_outbox(): void
    {
        $this->assertTrue(Schema::hasTable('fms_tindakan_admin'));
        $this->assertTrue(Schema::hasColumns('fms_tindakan_admin', [
            'id', 'outbox_id', 'transaction_id', 'user_id', 'aksi', 'dari_status', 'ke_status', 'alasan_sebelum', 'catatan',
            'kunci_idempotensi', 'percobaan_manual', 'persetujuan_periode', 'payload_sha256_sebelum', 'payload_sha256_sesudah', 'created_at',
        ]));
        $this->assertFalse(Schema::hasColumn('fms_tindakan_admin', 'updated_at'), 'riwayat hanya tambah');
        $this->assertSame([], Schema::getForeignKeys('fms_tindakan_admin'));

        $referencing = DB::select(
            'select table_name from information_schema.referential_constraints where constraint_schema = database() and referenced_table_name = ?',
            ['fms_outbox']
        );
        $this->assertSame([], $referencing, 'down() migrasi lama menjatuhkan fms_outbox: tidak boleh ada kunci asing yang menunjuknya');
        $this->assertTrue(Schema::hasIndex('fms_tindakan_admin', 'fms_tindakan_outbox_index'));
    }

    public function test_down_membuang_hanya_struktur_l7_dan_aman_diulang_lalu_up_memulihkannya(): void
    {
        $columns = $this->columnsMigration();
        $history = $this->historyMigration();

        $oldColumns = $this->oldColumns();
        $tablesBefore = array_column(Schema::getTables(), 'name');
        $this->assertContains('payload_json', $oldColumns, 'prasyarat: kolom lama ada');

        try {
            $history->down();
            $columns->down();

            $this->assertFalse(Schema::hasTable('fms_tindakan_admin'));
            $this->assertFalse(Schema::hasColumn('fms_outbox', 'percobaan_manual'));
            $this->assertSame([], array_values(array_intersect(Schema::getColumnListing('fms_outbox'), self::NEW_COLUMNS)));
            $this->assertSame($oldColumns, Schema::getColumnListing('fms_outbox'), 'kolom lama utuh dan berurutan sama');
            $this->assertEqualsCanonicalizing(array_values(array_diff($tablesBefore, ['fms_tindakan_admin'])), array_column(Schema::getTables(), 'name'), 'tabel lain utuh');
            foreach (array_keys(self::INDEXES) as $name) {
                $this->assertFalse(Schema::hasIndex('fms_outbox', $name), $name);
            }
            // Indeks lama tetap.
            foreach (['fms_outbox_tx_target_dedupe_unique', 'fms_outbox_pick_index', 'fms_outbox_order_id_index'] as $name) {
                $this->assertTrue(Schema::hasIndex('fms_outbox', $name), $name.' (lama) harus tetap');
            }

            // Aman diulang (rollback yang terhenti di tengah lalu dijalankan lagi tidak boleh galat).
            $history->down();
            $columns->down();
        } finally {
            $columns->up();
            $history->up();
        }

        $this->assertTrue(Schema::hasColumns('fms_outbox', self::NEW_COLUMNS));
        $this->assertTrue(Schema::hasTable('fms_tindakan_admin'));
        $this->assertEqualsCanonicalizing($tablesBefore, array_column(Schema::getTables(), 'name'));
    }

    public function test_up_aman_dijalankan_dua_kali_dan_tidak_menggandakan_indeks(): void
    {
        $this->columnsMigration()->up();
        $this->historyMigration()->up();
        $this->columnsMigration()->up();

        $this->assertTrue(Schema::hasColumns('fms_outbox', self::NEW_COLUMNS));

        $names = array_column(Schema::getIndexes('fms_outbox'), 'name');
        $this->assertSame(1, count(array_keys($names, 'fms_outbox_retensi_index', true)));
        $this->assertSame(1, count(array_keys($names, 'fms_outbox_notifikasi_index', true)));
    }

    public function test_up_down_up_membiarkan_nilai_kolom_lama_sebuah_baris_tidak_berubah(): void
    {
        $columns = $this->columnsMigration();
        $history = $this->historyMigration();

        $id = DB::table('fms_outbox')->insertGetId([
            'transaction_id' => 987001, 'target' => 'produksi', 'kind' => 'sale', 'dedupe_key' => 'sale', 'status' => 'terkirim',
            'alasan_kode' => null, 'order_id' => 'TRX-LAMA-1', 'midtrans_transaction_id' => 'mid-1', 'gross_amount' => 299000,
            'payload_json' => '{"a":1}', 'payload_sha256' => hash('sha256', '{"a":1}'), 'attempts' => 2, 'receipt_number' => 'LMS-2027-000001',
            'sent_at' => '2027-01-12 07:00:00', 'created_at' => '2027-01-12 07:00:00', 'updated_at' => '2027-01-12 07:00:00',
        ]);

        $old = $this->oldColumns();
        $snapshot = fn () => collect((array) DB::table('fms_outbox')->find($id))->only($old)->all();
        $before = $snapshot();

        try {
            $history->down();
            $columns->down();
            $this->assertSame($before, $snapshot(), 'sesudah down(): kolom lama sama');

            $columns->up();
            $history->up();
            $this->assertSame($before, $snapshot(), 'sesudah up() ulang: kolom lama sama');

            $row = DB::table('fms_outbox')->find($id);
            $this->assertSame(0, (int) $row->percobaan_manual);
            $this->assertNull($row->pii_purged_at);
            $this->assertNull($row->ditandai_setelah_kirim_at);
        } finally {
            $columns->up();
            $history->up();
            DB::table('fms_outbox')->where('id', $id)->delete();
        }

        $this->assertSame(0, DB::table('fms_outbox')->where('transaction_id', 987001)->count(), 'baris uji dihapus');
    }
}
