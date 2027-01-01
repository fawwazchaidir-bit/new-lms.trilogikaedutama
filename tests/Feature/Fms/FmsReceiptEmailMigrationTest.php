<?php

namespace Tests\Feature\Fms;

use App\Models\FmsReceiptEmail;
use App\Services\Fms\FmsReceiptEmailSchema;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * L-8 email (L8-1): migrasi ADITIF tabel fms_receipt_emails, model, dan pembantu skema. down() dijalankan sungguhan oleh tes ini dan
 * tabel dipulihkan di finally (DDL meng-commit transaksi tes MySQL, jadi baris yang dibuat di sini dihapus sendiri). Latihan penuh
 * dengan data sintetis: docs/paket-fms/L8-LATIHAN-MIGRASI.md. Berjalan di MariaDB dan MySQL 8 lewat suite yang sama.
 */
class FmsReceiptEmailMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const KOLOM = [
        'id', 'transaction_id', 'status', 'attempts', 'next_attempt_at', 'confirmation_sent_at', 'receipt_sent_at', 'last_error',
        'locked_until', 'last_attempt_at', 'receipt_number', 'enrollment_ids', 'fallback_sent_at', 'finance_notified_at',
        'created_at', 'updated_at',
    ];

    private const KOLOM_WAKTU = [
        'next_attempt_at', 'confirmation_sent_at', 'receipt_sent_at', 'locked_until', 'last_attempt_at', 'fallback_sent_at', 'finance_notified_at',
    ];

    private function migrasi(): object
    {
        return require base_path('database/migrations/2026_12_31_100000_create_receipt_emails_table.php');
    }

    private function sisipBaris(int $transactionId = 910001, array $lain = []): int
    {
        return DB::table('fms_receipt_emails')->insertGetId(array_merge([
            'transaction_id' => $transactionId, 'created_at' => '2027-01-12 07:00:00', 'updated_at' => '2027-01-12 07:00:00',
        ], $lain));
    }

    public function test_skema_kolom_dan_indeks_sesuai_di_mariadb_dan_mysql8(): void
    {
        $this->assertTrue(Schema::hasTable('fms_receipt_emails'));
        $this->assertSame(self::KOLOM, Schema::getColumnListing('fms_receipt_emails'), 'kolom dan urutannya persis rancangan');

        $kolom = collect(Schema::getColumns('fms_receipt_emails'))->keyBy('name');

        foreach (self::KOLOM_WAKTU as $nama) {
            $this->assertSame('datetime', $kolom[$nama]['type_name'], $nama.': TIMESTAMP berhenti di 2038');
            $this->assertTrue($kolom[$nama]['nullable'], $nama);
        }

        foreach (['last_error', 'receipt_number', 'enrollment_ids'] as $nama) {
            $this->assertTrue($kolom[$nama]['nullable'], $nama);
        }

        $this->assertFalse($kolom['transaction_id']['nullable']);
        $this->assertFalse($kolom['status']['nullable']);
        $this->assertFalse($kolom['attempts']['nullable']);

        // Panjang kolom yang dijaga tes lain (kode galat 64, nomor kwitansi 64, status 20).
        $this->assertStringContainsString('(20)', $kolom['status']['type']);
        $this->assertStringContainsString('(64)', $kolom['last_error']['type']);
        $this->assertStringContainsString('(64)', $kolom['receipt_number']['type']);

        $indeks = collect(Schema::getIndexes('fms_receipt_emails'))->keyBy('name');

        $this->assertSame(['transaction_id'], $indeks['fms_receipt_emails_tx_unique']['columns']);
        $this->assertTrue($indeks['fms_receipt_emails_tx_unique']['unique']);
        $this->assertSame(['status', 'next_attempt_at'], $indeks['fms_receipt_emails_pick_index']['columns']);
        $this->assertFalse($indeks['fms_receipt_emails_pick_index']['unique']);
        $this->assertSame(['status', 'finance_notified_at'], $indeks['fms_receipt_emails_finance_index']['columns']);
        $this->assertFalse($indeks['fms_receipt_emails_finance_index']['unique']);
        $this->assertSame(['id'], $indeks['primary']['columns']);
        $this->assertCount(4, $indeks, 'primary + tiga indeks rancangan, tidak lebih');
    }

    public function test_baris_tanpa_kolom_lain_mendapat_bawaan_menunggu_dan_nol(): void
    {
        $id = $this->sisipBaris();
        $baris = DB::table('fms_receipt_emails')->find($id);

        $this->assertSame('menunggu', $baris->status);
        $this->assertSame(0, (int) $baris->attempts);

        foreach (array_diff(self::KOLOM_WAKTU, []) as $nama) {
            $this->assertNull($baris->{$nama}, $nama);
        }

        $this->assertNull($baris->last_error);
        $this->assertNull($baris->receipt_number);
        $this->assertNull($baris->enrollment_ids);
    }

    public function test_indeks_unik_transaction_id_menolak_baris_kedua(): void
    {
        $this->sisipBaris(910002);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->sisipBaris(910002);
    }

    public function test_model_menolak_baris_kedua_untuk_transaksi_yang_sama_dan_firstOrCreate_aman(): void
    {
        $a = FmsReceiptEmail::create(['transaction_id' => 910003]);
        $b = FmsReceiptEmail::firstOrCreate(['transaction_id' => 910003]);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, FmsReceiptEmail::where('transaction_id', 910003)->count());
        $this->assertSame(FmsReceiptEmail::STATUS_PENDING, $a->fresh()->status);

        $this->expectException(UniqueConstraintViolationException::class);
        FmsReceiptEmail::create(['transaction_id' => 910003]);
    }

    public function test_tidak_ada_kolom_user_id_dan_tidak_ada_fk(): void
    {
        $this->assertFalse(Schema::hasColumn('fms_receipt_emails', 'user_id'), 'HapusAkunAmanTest memindai semua kolom user_id');
        $this->assertFalse(Schema::hasColumn('fms_receipt_emails', 'course_id'));
        $this->assertSame([], Schema::getForeignKeys('fms_receipt_emails'));

        $menunjuk = DB::select(
            'select table_name from information_schema.referential_constraints where constraint_schema = database() and referenced_table_name = ?',
            ['fms_receipt_emails']
        );
        $this->assertSame([], $menunjuk, 'tidak ada kunci asing yang menunjuk tabel ini (down() harus selalu dapat menjatuhkannya)');

        // Tidak ada kolom yang dapat memuat data pembeli.
        foreach (['name', 'nama', 'email', 'pdf', 'payload', 'payload_json', 'body'] as $nama) {
            $this->assertFalse(Schema::hasColumn('fms_receipt_emails', $nama), $nama);
        }
    }

    public function test_up_dua_kali_aman_dan_tidak_menyentuh_baris_atau_indeks(): void
    {
        $id = $this->sisipBaris(910004, ['status' => 'terkirim', 'attempts' => 3, 'last_error' => 'KIRIM_TIDAK_PASTI']);
        $sebelum = (array) DB::table('fms_receipt_emails')->find($id);
        $tabelSebelum = array_column(Schema::getTables(), 'name');

        $this->migrasi()->up();
        $this->migrasi()->up();

        $this->assertSame($sebelum, (array) DB::table('fms_receipt_emails')->find($id), 'baris tidak berubah');
        $this->assertSame(self::KOLOM, Schema::getColumnListing('fms_receipt_emails'));
        $nama = array_column(Schema::getIndexes('fms_receipt_emails'), 'name');
        $this->assertSame(1, count(array_keys($nama, 'fms_receipt_emails_tx_unique', true)));
        $this->assertEqualsCanonicalizing($tabelSebelum, array_column(Schema::getTables(), 'name'), 'tidak ada tabel lain yang muncul');
    }

    public function test_down_menjatuhkan_tabel_dan_up_ulang_pulih(): void
    {
        $migrasi = $this->migrasi();
        $tabelSebelum = array_column(Schema::getTables(), 'name');
        $this->assertContains('fms_outbox', $tabelSebelum, 'prasyarat: tabel lain ada');
        $kolomOutbox = Schema::getColumnListing('fms_outbox');

        try {
            $migrasi->down();

            $this->assertFalse(Schema::hasTable('fms_receipt_emails'));
            $this->assertFalse(FmsReceiptEmailSchema::ready(), 'pembantu skema melaporkan tabel tidak ada');
            $this->assertEqualsCanonicalizing(array_values(array_diff($tabelSebelum, ['fms_receipt_emails'])), array_column(Schema::getTables(), 'name'), 'hanya tabel ini yang hilang');
            $this->assertSame($kolomOutbox, Schema::getColumnListing('fms_outbox'), 'tabel outbox tidak tersentuh');

            // Aman diulang (rollback yang terhenti di tengah lalu dijalankan lagi tidak boleh galat).
            $migrasi->down();
        } finally {
            $migrasi->up();
        }

        $this->assertTrue(Schema::hasTable('fms_receipt_emails'));
        $this->assertSame(self::KOLOM, Schema::getColumnListing('fms_receipt_emails'));
        $this->assertTrue(FmsReceiptEmailSchema::ready());
        $this->assertEqualsCanonicalizing($tabelSebelum, array_column(Schema::getTables(), 'name'));
        $this->assertSame(0, DB::table('fms_receipt_emails')->count(), 'tabel dibuat ulang kosong');
    }

    public function test_pembantu_skema_butuh_tabel_email_dan_outbox(): void
    {
        $this->assertTrue(FmsReceiptEmailSchema::ready());
    }

    public function test_nama_berkas_migrasi_tanpa_fms_dan_tabelnya_fms_receipt_emails(): void
    {
        // FmsL7cDocsTest mengunci daftar persis berkas migrasi *fms*: berkas L-8 sengaja tidak memuat kata itu.
        $berkas = glob(base_path('database/migrations/*receipt_emails*.php'));

        $this->assertCount(1, $berkas);
        $this->assertStringNotContainsStringIgnoringCase('fms', basename($berkas[0]));
        $this->assertSame('fms_receipt_emails', (new FmsReceiptEmail)->getTable());
    }

    public function test_status_konstanta_sesuai_instruksi(): void
    {
        $this->assertSame(['menunggu', 'konfirmasi_terkirim', 'terkirim', 'gagal', 'dilewati'], FmsReceiptEmail::STATUSES);
        $this->assertSame(['menunggu', 'konfirmasi_terkirim'], FmsReceiptEmail::ACTIVE);
    }

    public function test_scope_belum_dikirim_dan_penanda_terputus(): void
    {
        $menunggu = FmsReceiptEmail::create(['transaction_id' => 920001]);
        $terputusKonfirmasi = FmsReceiptEmail::create(['transaction_id' => 920002, 'confirmation_sent_at' => now()]);
        $konfirmasi = FmsReceiptEmail::create(['transaction_id' => 920003, 'status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now()]);
        $terputusKwitansi = FmsReceiptEmail::create(['transaction_id' => 920004, 'status' => 'konfirmasi_terkirim', 'confirmation_sent_at' => now(), 'receipt_sent_at' => now()]);
        $terkirim = FmsReceiptEmail::create(['transaction_id' => 920005, 'status' => 'terkirim', 'receipt_sent_at' => now()]);
        $gagal = FmsReceiptEmail::create(['transaction_id' => 920006, 'status' => 'gagal']);

        $this->assertEqualsCanonicalizing(
            [$menunggu->id, $konfirmasi->id],
            FmsReceiptEmail::belumDikirim()->pluck('id')->all(),
            'baris dengan penanda terisi tidak boleh dikirim ulang; baris final dan gagal bukan antrean'
        );
        $this->assertEqualsCanonicalizing(
            [$menunggu->id, $terputusKonfirmasi->id, $konfirmasi->id, $terputusKwitansi->id],
            FmsReceiptEmail::active()->pluck('id')->all()
        );

        $this->assertFalse($menunggu->isInterrupted());
        $this->assertTrue($terputusKonfirmasi->isInterrupted());
        $this->assertFalse($konfirmasi->isInterrupted());
        $this->assertTrue($terputusKwitansi->isInterrupted());
        $this->assertFalse($terkirim->isInterrupted(), 'status final tidak "terputus"');
        $this->assertFalse($gagal->isInterrupted());
        $this->assertTrue($menunggu->isActive());
        $this->assertFalse($terkirim->isActive());
    }

    public function test_enrollment_ids_null_kosong_daftar_dan_rusak(): void
    {
        $this->assertNull((new FmsReceiptEmail)->enrollmentIds(), 'tidak diketahui');
        $this->assertNull((new FmsReceiptEmail(['enrollment_ids' => '']))->enrollmentIds());
        $this->assertNull((new FmsReceiptEmail(['enrollment_ids' => 'bukan json']))->enrollmentIds());
        $this->assertNull((new FmsReceiptEmail(['enrollment_ids' => '"teks"']))->enrollmentIds());
        $this->assertSame([], (new FmsReceiptEmail(['enrollment_ids' => '[]']))->enrollmentIds(), 'perpanjangan: tidak ada pendaftaran baru');
        $this->assertSame([4, 9], (new FmsReceiptEmail(['enrollment_ids' => '[4,"9"]']))->enrollmentIds());
        $this->assertSame([4], (new FmsReceiptEmail(['enrollment_ids' => '[4,"x",null]']))->enrollmentIds());
    }

    public function test_kolom_waktu_tersimpan_sebagai_utc_aplikasi_dan_dibaca_sebagai_carbon(): void
    {
        $baris = FmsReceiptEmail::create(['transaction_id' => 930001, 'next_attempt_at' => '2027-01-12 07:00:00', 'locked_until' => '2027-01-12 07:03:00']);
        $baris = $baris->fresh();

        $this->assertInstanceOf(\Carbon\CarbonInterface::class, $baris->next_attempt_at);
        $this->assertSame('2027-01-12 07:00:00', $baris->next_attempt_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-12 07:03:00', $baris->locked_until->format('Y-m-d H:i:s'));
        $this->assertNotNull($baris->created_at);
    }
}
