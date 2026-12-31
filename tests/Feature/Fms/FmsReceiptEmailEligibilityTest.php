<?php

namespace Tests\Feature\Fms;

use App\Models\FmsOutbox;
use App\Models\FmsReceiptEmail;
use App\Models\Transaction;
use App\Services\Fms\EligibilityDecision;
use App\Services\Fms\FmsReceiptEmailCodes;
use App\Services\Fms\FmsReceiptEmailEligibility;
use App\Support\FmsConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-8 email (L8-2, kelayakan): SATU predikat di SATU tempat. Transaksi dilunasi lewat alur NYATA (webhook Midtrans palsu) sehingga
 * baris outbox ditulis observer; kelas yang diuji hanya MEMBACA. Berjalan di MariaDB dan MySQL 8.
 */
class FmsReceiptEmailEligibilityTest extends TestCase
{
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2027-01-13 03:00:00', 'UTC'));
        $this->ensureFmsL7Schema();
        $this->setUpFms();
        $this->fakeFms();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Konfigurasi siap pakai: sakelar L-8 dan sync menyala, kredensial kedua target lengkap. $send = target yang DIKIRIMI;
     * $targets = target yang barisnya dikumpulkan (bawaan keduanya, seperti produksi nyata).
     *
     * @param  list<string>  $send
     * @param  list<string>|null  $targets
     */
    private function aturKwitansi(array $send = ['produksi'], ?array $targets = null): void
    {
        $this->enableFmsSync($send);
        config(['services.fms_receipt_email.enabled' => true, 'fms.targets' => $targets ?? ['staging', 'produksi'], 'fms.send_targets' => $send]);
    }

    /** Transaksi lunas lewat webhook (barisnya di outbox: menunggu untuk tiap target). */
    private function lunas(string $gross = '150000.00', array $course = []): Transaction
    {
        return $this->queueSale($gross, $course);
    }

    private function keputusan(Transaction $t): EligibilityDecision
    {
        return FmsReceiptEmailEligibility::forNewSale($t->fresh(['user']));
    }

    // ---------------------------------------------------------------------------------------------------- sakelar

    public function test_sakelar_bawaan_mati_dan_hanya_boolean_benar_yang_menyalakan(): void
    {
        $this->assertFalse(FmsConfig::receiptEmailEnabled(), 'bawaan MATI');

        foreach ([true => true, false => false] as $nilai => $hasil) {
            config(['services.fms_receipt_email.enabled' => (bool) $nilai]);
            $this->assertSame($hasil, FmsConfig::receiptEmailEnabled());
        }

        // Nilai yang bukan boolean sungguhan tidak menyalakan (salah ketik = mati).
        foreach (['true', 'yes', 1, '1', 'on', null, [], 'false'] as $nilai) {
            config(['services.fms_receipt_email.enabled' => $nilai]);
            $this->assertFalse(FmsConfig::receiptEmailEnabled(), 'tidak boleh menyala untuk '.var_export($nilai, true));
        }
    }

    #[DataProvider('nilaiEnv')]
    public function test_services_php_menyaring_nilai_env_sakelar(mixed $env, bool $diharapkan): void
    {
        $kunci = 'FMS_RECEIPT_EMAIL_ENABLED';
        $punyaAwal = array_key_exists($kunci, $_ENV);
        $awalEnv = $_ENV[$kunci] ?? null;
        $punyaServer = array_key_exists($kunci, $_SERVER);
        $awalServer = $_SERVER[$kunci] ?? null;

        try {
            if ($env === null) {
                unset($_ENV[$kunci], $_SERVER[$kunci]);
            } else {
                $_ENV[$kunci] = $_SERVER[$kunci] = $env;
            }

            $services = require config_path('services.php');

            $this->assertSame($diharapkan, $services['fms_receipt_email']['enabled']);
            $this->assertIsBool($services['fms_receipt_email']['enabled'], 'config:cache menyimpan boolean sungguhan');
        } finally {
            $punyaAwal ? $_ENV[$kunci] = $awalEnv : $_ENV = array_diff_key($_ENV, [$kunci => 1]);
            $punyaServer ? $_SERVER[$kunci] = $awalServer : $_SERVER = array_diff_key($_SERVER, [$kunci => 1]);
        }
    }

    public static function nilaiEnv(): array
    {
        return [
            'tidak ada' => [null, false],
            'false' => ['false', false],
            'kosong' => ['', false],
            'salah ketik' => ['nyalakan', false],
            'nol' => ['0', false],
            'true' => ['true', true],
            'TRUE huruf besar' => ['TRUE', true],
            'satu' => ['1', true],
            'on' => ['on', true],
        ];
    }

    public function test_kunci_ada_di_services_php_dan_env_example_bukan_di_config_fms(): void
    {
        // FmsL7cDocsTest mengunci himpunan persis env('FMS_*') di config/fms.php: kunci L-8 harus di config/services.php.
        $this->assertStringNotContainsString('RECEIPT_EMAIL', (string) file_get_contents(config_path('fms.php')));
        $this->assertNull(config('fms.receipt_email'));
        $this->assertArrayHasKey('fms_receipt_email', config('services'));

        $contoh = (string) file_get_contents(base_path('.env.example'));
        $this->assertSame(1, preg_match_all('/^FMS_RECEIPT_EMAIL_ENABLED=false$/m', $contoh), '.env.example: satu baris bawaan false');
        $this->assertSame(0, preg_match('/^FMS_RECEIPT_EMAIL_ENABLED=(?!false$)/m', $contoh));
    }

    // ---------------------------------------------------------------------------------------------------- target

    /** @return array<string, array{0: list<string>, 1: list<string>, 2: ?string}> */
    public static function konfigurasiTarget(): array
    {
        return [
            'produksi dikirimi, keduanya dikumpulkan' => [['produksi'], ['staging', 'produksi'], 'produksi'],
            'keduanya dikirimi' => [['staging', 'produksi'], ['staging', 'produksi'], 'produksi'],
            'hanya produksi dikumpulkan dan dikirimi' => [['produksi'], ['produksi'], 'produksi'],
            'server staging LMS (hanya staging dikumpulkan dan dikirimi)' => [['staging'], ['staging'], 'staging'],
            'mode bayangan: staging dikirimi, produksi hanya terkumpul' => [['staging'], ['staging', 'produksi'], null],
            'tanpa target kirim' => [[], ['staging', 'produksi'], null],
            'target kirim tidak dikenal' => [['lain'], ['staging', 'produksi'], null],
            'tanpa target dikumpulkan' => [['produksi'], [], null],
        ];
    }

    #[DataProvider('konfigurasiTarget')]
    public function test_target_kwitansi_produksi_staging_tunggal_dan_mode_bayangan(array $send, array $targets, ?string $diharapkan): void
    {
        $this->aturKwitansi($send, $targets);

        $this->assertSame($diharapkan, FmsReceiptEmailEligibility::receiptTarget());
    }

    // ---------------------------------------------------------------------------------------------------- masalah global

    public function test_masalah_global_berurutan(): void
    {
        // 1. sakelar mati menang atas semuanya.
        config(['services.fms_receipt_email.enabled' => false, 'fms.sync_enabled' => false]);
        $this->assertSame('SAKELAR_MATI', FmsReceiptEmailEligibility::globalProblem());

        // 2. sakelar menyala, sync mati.
        config(['services.fms_receipt_email.enabled' => true]);
        $this->assertSame('SYNC_MATI', FmsReceiptEmailEligibility::globalProblem());

        // 3. target tidak jelas (mode bayangan) sebelum kredensial.
        $this->aturKwitansi(['staging'], ['staging', 'produksi']);
        $this->assertSame('TARGET_TIDAK_JELAS', FmsReceiptEmailEligibility::globalProblem());

        // 4. kredensial target kwitansi tidak lengkap.
        $this->enableFmsSync(['produksi'], without: ['produksi']);
        config(['services.fms_receipt_email.enabled' => true]);
        $this->assertSame('KREDENSIAL_TIDAK_SIAP', FmsReceiptEmailEligibility::globalProblem());

        // 5. kredensial target LAIN yang kosong tidak mengganggu.
        $this->enableFmsSync(['produksi'], without: ['staging']);
        config(['services.fms_receipt_email.enabled' => true]);
        $this->assertNull(FmsReceiptEmailEligibility::globalProblem(), 'hanya target kwitansi yang diperiksa');

        // 6. URL target kwitansi tidak sah (http polos ke host publik di luar lingkungan lokal tidak dibahas: yang diuji adalah problem()).
        $this->aturKwitansi();
        $this->assertNull(FmsReceiptEmailEligibility::globalProblem());
        config(['fms.connections.produksi.url' => 'bukan url']);
        $this->assertSame('KREDENSIAL_TIDAK_SIAP', FmsReceiptEmailEligibility::globalProblem());
    }

    public function test_masalah_global_skema_belum_ada(): void
    {
        $this->aturKwitansi();
        $migrasi = require base_path('database/migrations/2026_12_31_100000_create_receipt_emails_table.php');

        try {
            $migrasi->down();

            $this->assertSame('SKEMA_BELUM_ADA', FmsReceiptEmailEligibility::globalProblem());
            $this->assertSame('SKEMA_BELUM_ADA', FmsReceiptEmailEligibility::forNewSale(new Transaction)->code);
        } finally {
            $migrasi->up();
        }

        $this->assertNull(FmsReceiptEmailEligibility::globalProblem());
    }

    public function test_sakelar_mati_nol_kueri_untuk_masalah_global_dan_keputusan_saat_lunas(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas()->fresh(['user']);
        $this->aturKwitansi();
        config(['services.fms_receipt_email.enabled' => false]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->assertSame('SAKELAR_MATI', FmsReceiptEmailEligibility::globalProblem());
        $keputusan = FmsReceiptEmailEligibility::forNewSale($trx);
        $this->assertFalse($keputusan->eligible);
        $this->assertSame('SAKELAR_MATI', $keputusan->code);
        $this->assertSame('DILEWATI_SAKELAR_MATI', $keputusan->skipCode());

        $kueri = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([], $kueri, 'sakelar mati: nol kueri (perilaku persis seperti sebelum L-8 email)');
        $this->assertNoFmsRequests();
    }

    public function test_sync_mati_juga_nol_kueri(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas()->fresh(['user']);
        config(['fms.sync_enabled' => false]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $keputusan = FmsReceiptEmailEligibility::forNewSale($trx);
        $kueri = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame('SYNC_MATI', $keputusan->code);
        $this->assertSame([], $kueri);
    }

    // ---------------------------------------------------------------------------------------------------- forNewSale

    public function test_transaksi_layak_dari_alur_nyata(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas();

        $keputusan = $this->keputusan($trx);

        $this->assertTrue($keputusan->eligible);
        $this->assertNull($keputusan->code);
        $this->assertNull($keputusan->skipCode());
        $this->assertSame(FmsOutbox::STATUS_PENDING, $this->saleRow($trx, 'produksi')->status, 'prasyarat: outbox menunggu pada saat notifikasi');
    }

    public function test_server_staging_lms_memakai_baris_staging(): void
    {
        $this->aturKwitansi(['staging'], ['staging']);
        $trx = $this->lunas();

        $this->assertSame(['staging'], $this->saleRows($trx)->pluck('target')->all(), 'hanya target staging dikumpulkan');
        $this->assertTrue($this->keputusan($trx)->eligible);
        $this->assertSame('staging', FmsReceiptEmailEligibility::saleRow($trx->id)->target);
    }

    public function test_mode_bayangan_bukan_layak_karena_target_tidak_jelas(): void
    {
        $this->aturKwitansi(['staging'], ['staging', 'produksi']);
        $trx = $this->lunas();

        $keputusan = $this->keputusan($trx);

        $this->assertFalse($keputusan->eligible);
        $this->assertSame('TARGET_TIDAK_JELAS', $keputusan->code);
        $this->assertSame('DILEWATI_TARGET_TIDAK_JELAS', $keputusan->skipCode());
    }

    public function test_hanya_baris_target_kwitansi_yang_menentukan(): void
    {
        $this->aturKwitansi(['produksi']);
        $trx = $this->lunas();
        FmsOutbox::where('transaction_id', $trx->id)->where('target', 'staging')->update(['status' => 'perlu_ditinjau', 'alasan_kode' => 'OVER_LIMIT']);

        $this->assertTrue($this->keputusan($trx)->eligible, 'baris staging bermasalah tidak mengganggu target produksi');

        FmsOutbox::where('transaction_id', $trx->id)->where('target', 'produksi')->update(['status' => 'perlu_ditinjau', 'alasan_kode' => 'OVER_LIMIT']);
        FmsOutbox::where('transaction_id', $trx->id)->where('target', 'staging')->update(['status' => 'menunggu', 'alasan_kode' => null]);

        $this->assertSame('OUTBOX_OVER_LIMIT', $this->keputusan($trx)->code, 'baris produksi bermasalah: staging yang sehat tidak menyelamatkan');
    }

    public function test_nominal_nol_dilewati(): void
    {
        $this->aturKwitansi();
        $pembeli = $this->makeUser('student');
        $trx = $this->pendingTransaction($pembeli, $this->fmsCourse(), ['status' => 'paid', 'amount' => 0, 'original_amount' => 0, 'payment_type' => 'free']);

        $keputusan = $this->keputusan($trx);

        $this->assertSame('NOMINAL_NOL', $keputusan->code);
        $this->assertSame('DILEWATI_NOMINAL_NOL', $keputusan->skipCode());
    }

    public function test_transaksi_belum_lunas_tidak_layak(): void
    {
        $this->aturKwitansi();
        $trx = $this->pendingTransaction($this->makeUser('student'), $this->fmsCourse());

        $this->assertSame('TRANSAKSI_TIDAK_LUNAS', $this->keputusan($trx)->code);
        $this->assertSame('DILEWATI_TRANSAKSI_TIDAK_LUNAS', $this->keputusan($trx)->skipCode());
    }

    public function test_tanda_d3_dilewati_dan_pengecekan_tidak_menulis_apa_pun(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas();
        DB::table('transactions')->where('id', $trx->id)->update(['needs_review_at' => now()]);
        $sebelum = (array) DB::table('transactions')->find($trx->id);
        $outboxSebelum = FmsOutbox::where('transaction_id', $trx->id)->orderBy('id')->get()->toArray();

        $keputusan = $this->keputusan($trx);

        $this->assertSame('TANDA_D3', $keputusan->code);
        $this->assertSame($sebelum, (array) DB::table('transactions')->find($trx->id), 'kode uang D3 tidak disentuh');
        $this->assertSame($outboxSebelum, FmsOutbox::where('transaction_id', $trx->id)->orderBy('id')->get()->toArray(), 'outbox tidak disentuh');
    }

    public function test_pelunasan_manual_dilewati(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas();
        DB::table('transactions')->where('id', $trx->id)->update(['payment_type' => 'manual']);

        $this->assertSame('PELUNASAN_MANUAL', $this->keputusan($trx)->code);
    }

    public function test_email_pembeli_tidak_sah_atau_pembeli_hilang_dilewati(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas();

        foreach (['bukan-email', 'a@b', ' ', 'dua@contoh.test, tiga@contoh.test'] as $email) {
            DB::table('users')->where('id', $trx->user_id)->update(['email' => $email]);
            $this->assertSame('EMAIL_TIDAK_SAH', $this->keputusan($trx)->code, 'email: '.$email);
        }

        DB::table('users')->where('id', $trx->user_id)->update(['email' => 'pembeli-baru@contoh.test']);
        $this->assertTrue($this->keputusan($trx)->eligible);

        $tanpaPembeli = $trx->fresh();
        $tanpaPembeli->setRelation('user', null);
        $this->assertSame('EMAIL_TIDAK_SAH', FmsReceiptEmailEligibility::forNewSale($tanpaPembeli)->code);
    }

    public function test_tanpa_baris_outbox_dilewati(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas();
        FmsOutbox::where('transaction_id', $trx->id)->delete();

        $this->assertSame('TANPA_OUTBOX', $this->keputusan($trx)->code);
        $this->assertSame('DILEWATI_TANPA_OUTBOX', $this->keputusan($trx)->skipCode());
    }

    public function test_lunas_sebelum_batas_awal_sinkron_tidak_punya_outbox_dan_dilewati(): void
    {
        $this->aturKwitansi();
        config(['fms.start_at' => '2030-01-01T00:00:00+07:00']);
        $trx = $this->lunas();

        $this->assertSame([], $this->saleRows($trx)->all(), 'prasyarat: observer tidak membuat baris');
        $this->assertSame('TANPA_OUTBOX', $this->keputusan($trx)->code);
    }

    public function test_di_atas_batas_nominal_membuat_outbox_perlu_ditinjau_dan_dilewati(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas('6000000.00', ['price' => 6000000]);

        $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $this->saleRow($trx, 'produksi')->status, 'prasyarat');
        $this->assertSame('OUTBOX_OVER_LIMIT', $this->keputusan($trx)->code);
        $this->assertSame('DILEWATI_OUTBOX_OVER_LIMIT', $this->keputusan($trx)->skipCode());
    }

    public function test_tanpa_kode_produk_membuat_outbox_perlu_ditinjau_dan_dilewati(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas('150000.00', ['fms_product_code' => null]);

        $this->assertSame('OUTBOX_PRODUCT_CODE_MISSING', $this->keputusan($trx)->code);
    }

    /** @return array<string, array{0: string, 1: ?string, 2: ?string}> */
    public static function statusOutbox(): array
    {
        return [
            'perlu ditinjau dengan alasan' => ['perlu_ditinjau', 'NEEDS_REVIEW', 'OUTBOX_NEEDS_REVIEW'],
            'pelunasan manual' => ['perlu_ditinjau', 'MANUAL_PAYMENT', 'OUTBOX_MANUAL_PAYMENT'],
            'ditolak FMS' => ['perlu_ditinjau', 'PERIOD_CLOSED', 'OUTBOX_PERIOD_CLOSED'],
            'konflik FMS' => ['perlu_ditinjau', 'LMS_TRANSACTION_CONFLICT', 'OUTBOX_LMS_TRANSACTION_CONFLICT'],
            'perlu ditinjau tanpa alasan' => ['perlu_ditinjau', null, 'OUTBOX_PERLU_DITINJAU'],
            'ditutup' => ['ditutup', null, 'OUTBOX_DITUTUP'],
            'gagal' => ['gagal', null, 'OUTBOX_GAGAL'],
            'menunggu tetapi beralasan' => ['menunggu', 'OVER_LIMIT', 'OUTBOX_OVER_LIMIT'],
            'menunggu bersih' => ['menunggu', null, null],
            'terkirim bersih' => ['terkirim', null, null],
        ];
    }

    #[DataProvider('statusOutbox')]
    public function test_keputusan_menurut_status_dan_alasan_baris_outbox(string $status, ?string $alasan, ?string $kode): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas();
        FmsOutbox::where('transaction_id', $trx->id)->where('target', 'produksi')->update(['status' => $status, 'alasan_kode' => $alasan]);

        $keputusan = $this->keputusan($trx);

        $this->assertSame($kode === null, $keputusan->eligible);
        $this->assertSame($kode, $keputusan->code);

        if ($kode !== null) {
            $this->assertTrue(FmsReceiptEmailCodes::isValid($keputusan->skipCode()), 'last_error harus kode sah dalam daftar tertutup: '.$keputusan->skipCode());
            $this->assertLessThanOrEqual(64, strlen((string) $keputusan->skipCode()));
        }
    }

    public function test_alasan_outbox_aneh_disaring_menjadi_token_aman(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas();
        FmsOutbox::where('transaction_id', $trx->id)->where('target', 'produksi')->update(['status' => 'perlu_ditinjau', 'alasan_kode' => 'dwi@contoh.test <b>x</b>']);

        $kode = (string) $this->keputusan($trx)->skipCode();

        $this->assertMatchesRegularExpression('/^[A-Z0-9_]{1,64}$/', $kode);
        $this->assertStringNotContainsString('@', $kode);
        $this->assertStringNotContainsString('<', $kode);
        $this->assertStringStartsWith('DILEWATI_OUTBOX_', $kode);
    }

    // ---------------------------------------------------------------------------------------------------- verdictForRow

    /** @return array<string, array{0: ?array<string, mixed>, 1: string}> */
    public static function putusanBaris(): array
    {
        return [
            'terkirim dengan nomor' => [['status' => 'terkirim', 'receipt_number' => 'KW-LMS-2027-000001'], 'LANJUT'],
            'terkirim tanpa nomor tidak diambil' => [['status' => 'terkirim', 'receipt_number' => null], 'TUNGGU'],
            'terkirim nomor kosong tidak diambil' => [['status' => 'terkirim', 'receipt_number' => ' '], 'TUNGGU'],
            'menunggu' => [['status' => 'menunggu'], 'TUNGGU'],
            'gagal menunggu Coba lagi admin' => [['status' => 'gagal'], 'TUNGGU'],
            'perlu ditinjau' => [['status' => 'perlu_ditinjau'], 'LEWATI:OUTBOX_PERLU_DITINJAU'],
            'ditutup' => [['status' => 'ditutup'], 'LEWATI:OUTBOX_DITUTUP'],
            'status tak dikenal ditunggu' => [['status' => 'aneh'], 'TUNGGU'],
            'tidak ada baris' => [null, 'LEWATI:TANPA_OUTBOX'],
        ];
    }

    #[DataProvider('putusanBaris')]
    public function test_putusan_untuk_baris(?array $outbox, string $diharapkan): void
    {
        $baris = new FmsReceiptEmail(['transaction_id' => 77]);
        $sale = $outbox === null ? null : new FmsOutbox($outbox + ['transaction_id' => 77]);

        $this->assertSame($diharapkan, FmsReceiptEmailEligibility::verdictForRow($baris, $sale));
    }

    public function test_putusan_menolak_baris_outbox_milik_transaksi_lain(): void
    {
        $baris = new FmsReceiptEmail(['transaction_id' => 77]);
        $sale = new FmsOutbox(['transaction_id' => 78, 'status' => 'terkirim', 'receipt_number' => 'KW-1']);

        $this->assertSame('LEWATI:TANPA_OUTBOX', FmsReceiptEmailEligibility::verdictForRow($baris, $sale));
    }

    // ---------------------------------------------------------------------------------------------------- saleRow

    public function test_sale_row_membaca_baris_target_kwitansi_tanpa_payload(): void
    {
        $this->aturKwitansi();
        $trx = $this->lunas();
        $this->assertNotEmpty($this->saleRow($trx, 'produksi')->payload_json, 'prasyarat: payload ada di tabel');

        $baris = FmsReceiptEmailEligibility::saleRow($trx->id);

        $this->assertNotNull($baris);
        $this->assertSame('produksi', $baris->target);
        $this->assertSame(['id', 'transaction_id', 'target', 'status', 'alasan_kode', 'receipt_number', 'gross_amount', 'sent_at'], array_keys($baris->getAttributes()));
        $this->assertArrayNotHasKey('payload_json', $baris->getAttributes(), 'payload_json memuat nama dan email pembeli: tidak pernah dimuat');
        $this->assertStringNotContainsString('payload', json_encode($baris->toArray()));
    }

    public function test_sale_row_mengabaikan_baris_tinjauan_dan_transaksi_lain(): void
    {
        $this->aturKwitansi();
        $a = $this->lunas();
        $b = $this->lunas();
        FmsOutbox::create([
            'transaction_id' => $a->id, 'target' => '*', 'kind' => 'review', 'dedupe_key' => 'review:abc', 'status' => 'perlu_ditinjau',
            'alasan_kode' => 'DUPLICATE_PAYMENT', 'order_id' => 'TRX-DUP-1',
        ]);

        $this->assertSame($a->id, (int) FmsReceiptEmailEligibility::saleRow($a->id)->transaction_id);
        $this->assertSame('sale', FmsOutbox::find(FmsReceiptEmailEligibility::saleRow($a->id)->id)->kind);
        $this->assertSame($b->id, (int) FmsReceiptEmailEligibility::saleRow($b->id)->transaction_id);
        $this->assertNull(FmsReceiptEmailEligibility::saleRow(987654));
    }

    public function test_sale_row_null_bila_target_tidak_jelas(): void
    {
        $this->aturKwitansi(['staging'], ['staging', 'produksi']);
        $trx = $this->lunas();

        $this->assertNull(FmsReceiptEmailEligibility::saleRow($trx->id));
    }

    // ---------------------------------------------------------------------------------------------------- kode

    public function test_semua_kode_tetap_berformat_aman_unik_dan_muat_kolom(): void
    {
        $this->assertSame(array_values(array_unique(FmsReceiptEmailCodes::ALL)), FmsReceiptEmailCodes::ALL, 'tanpa duplikat');

        foreach (FmsReceiptEmailCodes::ALL as $kode) {
            $this->assertMatchesRegularExpression('/^[A-Z0-9_]{1,64}$/', $kode);
            $this->assertTrue(FmsReceiptEmailCodes::isValid($kode), $kode);
        }

        $this->assertSame('FMS_HTTP_418', FmsReceiptEmailCodes::http(418));
        $this->assertSame('FMS_GALAT_KLIEN', FmsReceiptEmailCodes::http(0));
        $this->assertSame('FMS_GALAT_KLIEN', FmsReceiptEmailCodes::http(1000));
        $this->assertTrue(FmsReceiptEmailCodes::isValid('FMS_HTTP_418'));
        $this->assertFalse(FmsReceiptEmailCodes::isValid('FMS_HTTP_9999'));
        $this->assertFalse(FmsReceiptEmailCodes::isValid('dwi@contoh.test'));
        $this->assertFalse(FmsReceiptEmailCodes::isValid('kode kecil'));
        $this->assertFalse(FmsReceiptEmailCodes::isValid(null));
        $this->assertFalse(FmsReceiptEmailCodes::isValid(str_repeat('A', 65)));
    }

    public function test_kode_lewati_dari_alasan_panjang_dipotong_dan_tetap_sah(): void
    {
        $kode = FmsReceiptEmailCodes::skip(FmsReceiptEmailCodes::outboxReason(str_repeat('abc-', 40)));

        $this->assertLessThanOrEqual(64, strlen($kode));
        $this->assertMatchesRegularExpression('/^DILEWATI_OUTBOX_[A-Z0-9_]+$/', $kode);
        $this->assertTrue(FmsReceiptEmailCodes::isValid($kode));
        $this->assertSame('DILEWATI_OUTBOX_TIDAK_DIKENAL', FmsReceiptEmailCodes::skip(FmsReceiptEmailCodes::outboxReason('@@@')));
        $this->assertSame('OUTBOX_GAGAL', FmsReceiptEmailCodes::outboxReason('', 'gagal'));
    }
}
