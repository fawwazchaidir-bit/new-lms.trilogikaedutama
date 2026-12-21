<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * L-1: migrasi fms_outbox ADITIF. down() dijalankan sungguhan oleh SATU tes khusus (tanpa baris data karena DDL
 * meng-commit transaksi tes MySQL; skema dipulihkan di finally), dan up() aman dijalankan ulang. Latihan penuh dengan data
 * (pretend, migrate, rollback, migrate lagi; hash tabel lain tidak berubah) ada di docs/paket-fms/L1-LATIHAN-MIGRASI.md.
 */
class FmsOutboxMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function outbox(): object
    {
        return require base_path('database/migrations/2026_12_25_110000_create_fms_outbox_table.php');
    }

    private function productCode(): object
    {
        return require base_path('database/migrations/2026_12_25_100000_add_fms_product_code_to_courses_table.php');
    }

    public function test_rollback_hanya_membuang_struktur_baru_dan_migrasi_ulang_memulihkannya(): void
    {
        $outbox = $this->outbox();
        $productCode = $this->productCode();

        $coursesBefore = Schema::getColumnListing('courses');
        $oldCourseColumns = array_values(array_diff($coursesBefore, ['fms_product_code']));
        $this->assertContains('access_duration_days', $oldCourseColumns, 'prasyarat: kolom lama ada');
        $this->assertTrue(Schema::hasTable('fms_outbox') && Schema::hasColumn('courses', 'fms_product_code'));
        $tablesBefore = array_column(Schema::getTables(), 'name');

        try {
            $outbox->down();
            $productCode->down();

            $this->assertFalse(Schema::hasTable('fms_outbox'));
            $this->assertFalse(Schema::hasColumn('courses', 'fms_product_code'));
            $this->assertSame($oldCourseColumns, Schema::getColumnListing('courses'), 'hanya kolom baru yang hilang');
            $this->assertEqualsCanonicalizing(array_values(array_diff($tablesBefore, ['fms_outbox'])), array_column(Schema::getTables(), 'name'), 'tabel lain utuh');

            // Aman diulang (rollback yang terhenti di tengah lalu dijalankan lagi tidak boleh galat).
            $outbox->down();
            $productCode->down();
        } finally {
            $productCode->up();
            $outbox->up();
        }

        $this->assertTrue(Schema::hasTable('fms_outbox'));
        $this->assertEqualsCanonicalizing($coursesBefore, Schema::getColumnListing('courses'));
        $this->assertEqualsCanonicalizing($tablesBefore, array_column(Schema::getTables(), 'name'));
    }

    public function test_up_aman_dijalankan_dua_kali(): void
    {
        $this->outbox()->up();
        $this->productCode()->up();

        $this->assertTrue(Schema::hasTable('fms_outbox'));
        $this->assertTrue(Schema::hasColumn('courses', 'fms_product_code'));
    }

    public function test_kolom_baru_di_courses_nullable_dan_baris_lama_tidak_berubah(): void
    {
        $column = collect(Schema::getColumns('courses'))->firstWhere('name', 'fms_product_code');

        $this->assertTrue($column['nullable']);
        $this->assertContains($column['default'], [null, 'NULL'], 'tanpa nilai bawaan: baris lama tetap NULL');
    }
}
