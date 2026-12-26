<?php

namespace Tests\Feature\Midtrans;

use App\Models\Enrollment;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-17 (2.1): akun Midtrans dipakai bersama website utama, jadi webhook LMS juga menerima notifikasi yang bukan
 * miliknya (pesanan website utama, "Test notification URL" berisi payment_notif_test_...).
 *
 * Yang dikunci di sini:
 *  - tanda tangan diperiksa PERTAMA untuk SEMUA order_id: tanda tangan salah = 403, juga untuk kode bukan LMS;
 *  - bukan kode LMS (tanda tangan benar) = 200 "Ignored", nol kueri dan nol panggilan ke Midtrans;
 *  - kode LMS yang tidak ada = 404 + peringatan; kode LMS yang ada (ULID, format lama, rantai promo, kode lama di
 *    transaction_codes) diproses seperti sebelumnya;
 *  - log "diabaikan" hanya level info, maksimal satu baris per order_id per jam, tanpa data pribadi.
 *
 * Midtrans dipalsukan seluruhnya (Http::fake); tidak ada panggilan nyata.
 */
class WebhookBukanLmsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const SERVER_KEY = 'SB-Mid-server-test';

    private const DIABAIKAN = ['message' => 'Ignored: not an LMS order'];

    /** order_id => isi respons API status Midtrans palsu; tidak terdaftar = 404. */
    private array $orders = [];

    /** order_id yang ditanyakan ke API status palsu, berurutan. */
    private array $statusCalls = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);
        Notification::fake();
        // Penanda "notifikasi terakhir" memakai disk local: jangan menulis ke storage sungguhan.
        Storage::fake('local');

        Http::fake(function (Request $request) {
            if (preg_match('#/v2/(.+)/status$#', $request->url(), $m)) {
                $orderId = urldecode($m[1]);
                $this->statusCalls[] = $orderId;

                return isset($this->orders[$orderId])
                    ? Http::response($this->orders[$orderId], 200)
                    : Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404);
            }

            return Http::response([], 200);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ Helper

    private function trx(string $code, int $amount = 150000): Transaction
    {
        $buyer = $this->makeUser('student');

        return Transaction::create([
            'user_id' => $buyer->id,
            'course_id' => $this->makeCourse(null, ['price' => $amount])->id,
            'code' => $code,
            'original_amount' => $amount,
            'amount' => $amount,
            'discount_amount' => 0,
            'status' => 'pending',
            'snap_token' => 'tok-test',
        ]);
    }

    private function settlement(string $orderId, string $gross = '150000.00'): void
    {
        $this->orders[$orderId] = [
            'status_code' => '200', 'transaction_id' => 'mid-'.md5($orderId), 'order_id' => $orderId, 'gross_amount' => $gross,
            'payment_type' => 'bank_transfer', 'transaction_status' => 'settlement', 'fraud_status' => 'accept',
        ];
    }

    private function sign(string $orderId, string $statusCode = '200', string $gross = '150000.00'): string
    {
        return hash('sha512', $orderId.$statusCode.$gross.self::SERVER_KEY);
    }

    /** Notifikasi bertanda tangan BENAR (seperti dikirim Midtrans). */
    private function notify(string $orderId, string $gross = '150000.00', string $status = 'settlement')
    {
        return $this->postJson(route('midtrans.callback'), [
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => $status,
            'signature_key' => $this->sign($orderId, '200', $gross),
        ]);
    }

    /** Notifikasi dengan tanda tangan SALAH. */
    private function notifyForged(string $orderId, string $gross = '150000.00')
    {
        return $this->postJson(route('midtrans.callback'), [
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
            'signature_key' => 'tanda-tangan-palsu',
        ]);
    }

    private function snapshot(): array
    {
        $snap = [];
        foreach (['transactions', 'transaction_codes', 'enrollments', 'users', 'notifications', 'jobs'] as $table) {
            $snap[$table] = md5(DB::table($table)->orderBy('id')->get()->toJson());
        }

        return $snap;
    }

    private function ulid(string $prefix = 'TRX'): string
    {
        return Transaction::generateCode($prefix);
    }

    /** @return array<string, array{string}> */
    public static function bukanKodeLms(): array
    {
        return [
            'pesanan uji "Test notification URL" Midtrans' => ['payment_notif_test_G123456789_abcdef01-2345-6789-abcd-ef0123456789'],
            'order website utama (ORD-)' => ['ORD-20261226-00123'],
            'order website utama (ORD- bentuk lain)' => ['ORD-2026-0001'],
            'order website utama (UUID)' => ['6f1a0c1e-8b7d-4c1e-9a3b-0d6f5e4c3b2a'],
            'angka saja' => ['1793278988'],
            'huruf kecil' => ['trx-01m9qfj5ascg3r8n36b96af6dp'],
        ];
    }

    // ------------------------------------------------------------------ 1. Bukan milik LMS: 200, nol kueri, nol HTTP

    public function test_payment_notif_test_dengan_tanda_tangan_benar_dijawab_200_tanpa_kueri_dan_tanpa_http(): void
    {
        DB::enableQueryLog();

        $this->notify('payment_notif_test_G123456789_abcdef01-2345-6789-abcd-ef0123456789', '10000.00')
            ->assertOk()
            ->assertExactJson(self::DIABAIKAN);

        $this->assertSame([], DB::getQueryLog(), 'kode bukan LMS tidak boleh memicu kueri APA PUN (apalagi ke transactions)');
        Http::assertNothingSent();
        $this->assertSame([], $this->statusCalls);
    }

    #[DataProvider('bukanKodeLms')]
    public function test_kode_bukan_lms_dijawab_200_diabaikan_dan_tidak_mengubah_data(string $orderId): void
    {
        $this->trx($this->ulid()); // ada transaksi lain: tidak boleh tersentuh
        $before = $this->snapshot();
        DB::enableQueryLog();

        $this->notify($orderId)->assertOk()->assertExactJson(self::DIABAIKAN);

        $this->assertSame([], DB::getQueryLog());
        Http::assertNothingSent();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, Enrollment::count());
    }

    public function test_order_id_sangat_panjang_dengan_tanda_tangan_benar_tetap_200_tanpa_melempar(): void
    {
        $orderId = str_repeat('Z', 5000);
        DB::enableQueryLog();

        $this->notify($orderId)->assertOk()->assertExactJson(self::DIABAIKAN);

        $this->assertSame([], DB::getQueryLog());
        // Kunci penahan memakai hash: panjangnya tetap, bukan panjang order_id.
        $this->assertTrue(Cache::has('midtrans:diabaikan:'.hash('sha256', $orderId)));
        Http::assertNothingSent();
    }

    public function test_order_id_kosong_dengan_tanda_tangan_benar_diabaikan_bukan_404(): void
    {
        DB::enableQueryLog();

        $this->postJson(route('midtrans.callback'), [
            'order_id' => '',
            'status_code' => '200',
            'gross_amount' => '1.00',
            'signature_key' => $this->sign('', '200', '1.00'),
        ])->assertOk()->assertExactJson(self::DIABAIKAN);

        $this->assertSame([], DB::getQueryLog());
    }

    // ------------------------------------------------------------------ 2. Tanda tangan SALAH selalu 403, dan diperiksa lebih dulu

    #[DataProvider('bukanKodeLms')]
    public function test_tanda_tangan_salah_untuk_kode_bukan_lms_tetap_403_bukan_200(string $orderId): void
    {
        Log::spy();
        DB::enableQueryLog();

        $this->notifyForged($orderId)->assertForbidden()->assertJson(['message' => 'Invalid signature']);

        // Pengirim palsu: tidak ada jawaban 200, tidak ada log "diabaikan", tidak ada penahan terpasang, tidak ada kueri.
        $this->assertSame([], DB::getQueryLog());
        $this->assertFalse(Cache::has('midtrans:diabaikan:'.hash('sha256', $orderId)));
        Log::shouldNotHaveReceived('info');
        Http::assertNothingSent();
    }

    public function test_tanda_tangan_salah_untuk_kode_lms_yang_ada_tetap_403_dan_tidak_mengubah_apa_pun(): void
    {
        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);
        $before = $this->snapshot();

        $this->notifyForged($trx->code)->assertForbidden();

        $this->assertSame($before, $this->snapshot());
        $this->assertSame('pending', $trx->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_tanpa_tanda_tangan_dan_badan_kosong_tetap_403(): void
    {
        $this->postJson(route('midtrans.callback'), ['order_id' => 'payment_notif_test_x'])->assertForbidden();
        $this->postJson(route('midtrans.callback'), [])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_server_key_kosong_membuat_semua_notifikasi_403_termasuk_bukan_lms(): void
    {
        config(['services.midtrans.server_key' => '']);

        $this->postJson(route('midtrans.callback'), [
            'order_id' => 'payment_notif_test_x', 'status_code' => '200', 'gross_amount' => '1.00',
            'signature_key' => hash('sha512', 'payment_notif_test_x2001.00'),
        ])->assertForbidden();
    }

    public function test_isi_berbentuk_larik_dijawab_403_bukan_500(): void
    {
        $valid = $this->sign('payment_notif_test_x', '200', '1.00');

        $this->postJson(route('midtrans.callback'), ['order_id' => ['a', 'b'], 'status_code' => '200', 'gross_amount' => '1.00', 'signature_key' => $valid])
            ->assertForbidden();
        $this->postJson(route('midtrans.callback'), ['order_id' => 'payment_notif_test_x', 'status_code' => ['200'], 'gross_amount' => '1.00', 'signature_key' => $valid])
            ->assertForbidden();
        $this->postJson(route('midtrans.callback'), ['order_id' => 'payment_notif_test_x', 'status_code' => '200', 'gross_amount' => ['1.00'], 'signature_key' => $valid])
            ->assertForbidden();
        $this->postJson(route('midtrans.callback'), ['order_id' => 'payment_notif_test_x', 'status_code' => '200', 'gross_amount' => '1.00', 'signature_key' => [$valid]])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_tanda_tangan_diperiksa_sebelum_pola_kode_artinya_urutan_tidak_boleh_ditukar(): void
    {
        // Bila pemeriksaan "bukan LMS" ada SEBELUM tanda tangan, tiga kasus ini akan 200. Semuanya harus 403.
        foreach (['payment_notif_test_urutan', 'ORD-URUTAN-1', $this->ulid()] as $orderId) {
            $this->notifyForged($orderId)->assertForbidden();
        }
        $this->assertSame([], $this->statusCalls);
    }

    // ------------------------------------------------------------------ 3. Kode LMS yang tidak ada: tetap 404 + peringatan

    #[DataProvider('prefiksLms')]
    public function test_kode_lms_ulid_yang_tidak_ada_tetap_404_dengan_peringatan_dan_tanpa_panggilan_midtrans(string $prefix): void
    {
        $orderId = $this->ulid($prefix);
        Log::spy();

        $this->notify($orderId)->assertNotFound()->assertJson(['message' => 'Transaction not found']);

        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'Midtrans webhook: transaksi tidak ditemukan'
            && ($context['order_id'] ?? null) === $orderId)->once();
        Log::shouldNotHaveReceived('info');
        Http::assertNothingSent();
    }

    /** @return array<string, array{string}> */
    public static function prefiksLms(): array
    {
        return ['TRX' => ['TRX'], 'BDL (bundel)' => ['BDL']];
    }

    public function test_kode_lms_format_lama_yang_tidak_ada_juga_404_bukan_diabaikan(): void
    {
        foreach (['TRX-1793278988-474', 'TRX-1793278988-474-P1793279000', 'TRX-TIDAK-ADA'] as $orderId) {
            $this->notify($orderId)->assertNotFound();
        }
    }

    // ------------------------------------------------------------------ 4. Kode LMS yang ada: diproses seperti sebelumnya

    public function test_kode_ulid_yang_ada_dilunasi_lewat_status_otoritatif_dari_midtrans(): void
    {
        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);

        $this->notify($trx->code)->assertOk()->assertJson(['message' => 'OK', 'result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::count());
        $this->assertSame([$trx->code], $this->statusCalls, 'status diambil dari API Midtrans, bukan dari isi notifikasi');
    }

    public function test_kode_ulid_bundel_yang_ada_diproses_sama(): void
    {
        $trx = $this->trx($this->ulid('BDL'));
        $this->settlement($trx->code);

        $this->notify($trx->code)->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
    }

    public function test_kode_format_lama_yang_ada_dilunasi_seperti_sekarang(): void
    {
        $trx = $this->trx('TRX-1793278988-474');
        $this->settlement($trx->code);

        $this->notify($trx->code)->assertOk()->assertJson(['message' => 'OK', 'result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::count());
        $this->assertSame(['TRX-1793278988-474'], $this->statusCalls);
    }

    public function test_kode_bundel_format_lama_yang_ada_diproses(): void
    {
        $trx = $this->trx('BDL-1793278988-101');
        $this->settlement($trx->code);

        $this->notify($trx->code)->assertOk()->assertJson(['result' => 'paid']);
    }

    public function test_kode_rantai_promo_lama_yang_ada_diproses_dan_tidak_diabaikan(): void
    {
        // CheckoutService sebelum Paket B2 memasang "-P<time()>" pada kode yang sudah ada; bisa berantai. Mengabaikannya
        // berarti membuang notifikasi uang untuk transaksi yang nyata.
        $satu = $this->trx('TRX-1793278988-474-P1793279000');
        $this->settlement($satu->code);
        $this->notify($satu->code)->assertOk()->assertJson(['result' => 'paid']);
        $this->assertSame('paid', $satu->fresh()->status);

        $dua = $this->trx('BDL-1793278988-101-P1793279000-P1793279042');
        $this->settlement($dua->code);
        $this->notify($dua->code)->assertOk()->assertJson(['result' => 'paid']);
        $this->assertSame('paid', $dua->fresh()->status);
    }

    public function test_kode_sintetis_berawalan_trx_diproses_seperti_sekarang(): void
    {
        $trx = $this->trx('TRX-TANPA-BUKU-9');
        $this->settlement($trx->code);

        $this->notify($trx->code)->assertOk()->assertJson(['result' => 'paid']);
    }

    public function test_kode_lama_di_transaction_codes_dilunasi_lewat_jalur_kode_lama(): void
    {
        $trx = $this->trx($this->ulid());
        $kodeLama = $trx->code;
        $trx->update(['code' => $this->ulid()]); // pasang promo: kode diganti, kode lama tercatat di buku
        $this->assertSame(1, TransactionCode::where('code', $kodeLama)->count());
        $this->settlement($kodeLama);

        $this->notify($kodeLama)->assertOk()->assertJson(['message' => 'OK']);

        $this->assertSame([$kodeLama], $this->statusCalls);
        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::count());
    }

    public function test_kode_lama_berbentuk_format_lama_di_transaction_codes_diproses(): void
    {
        $trx = $this->trx('TRX-1793278988-474');
        $trx->update(['code' => $this->ulid()]);
        $this->settlement('TRX-1793278988-474');

        $this->notify('TRX-1793278988-474')->assertOk()->assertJson(['message' => 'OK']);

        $this->assertSame(['TRX-1793278988-474'], $this->statusCalls);
        $this->assertSame('paid', $trx->fresh()->status);
    }

    public function test_cek_status_gagal_tetap_503_agar_midtrans_mengulang(): void
    {
        $trx = $this->trx($this->ulid()); // Midtrans palsu tidak mengenalnya: 404

        $this->notify($trx->code)->assertStatus(503)->assertJson(['message' => 'Status check failed']);

        $this->assertSame('pending', $trx->fresh()->status);
    }

    public function test_galat_internal_tetap_500_tanpa_pesan_exception(): void
    {
        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);
        $this->partialMock(CheckoutService::class, function ($mock) {
            $mock->shouldReceive('applyGatewayStatus')->andThrow(new \RuntimeException('rahasia-di-pesan-exception'));
        });

        $response = $this->notify($trx->code)->assertStatus(500)->assertExactJson(['message' => 'Internal error']);

        $this->assertStringNotContainsString('rahasia', $response->getContent());
    }

    // ------------------------------------------------------------------ 5. Log "diabaikan": info, sekali per order_id per jam, tanpa data pribadi

    public function test_log_diabaikan_hanya_satu_kali_per_order_id_per_jam(): void
    {
        Carbon::setTestNow('2026-12-26 03:00:00');
        Log::spy();
        $orderId = 'ORD-20261226-00123';

        for ($i = 0; $i < 5; $i++) {
            $this->notify($orderId)->assertOk()->assertExactJson(self::DIABAIKAN);
        }
        Log::shouldHaveReceived('info')->withArgs(fn ($message) => str_contains($message, 'bukan pesanan LMS'))->once();

        // Masih dalam satu jam: tetap satu.
        Carbon::setTestNow('2026-12-26 03:59:00');
        $this->notify($orderId)->assertOk();
        Log::shouldHaveReceived('info')->once();

        // Lewat satu jam: satu baris lagi.
        Carbon::setTestNow('2026-12-26 04:01:00');
        $this->notify($orderId)->assertOk();
        $this->notify($orderId)->assertOk();
        Log::shouldHaveReceived('info')->twice();
    }

    public function test_order_id_berbeda_masing_masing_mendapat_satu_baris_log(): void
    {
        Log::spy();

        foreach (['ORD-1', 'ORD-2', 'ORD-3', 'ORD-1', 'ORD-2'] as $orderId) {
            $this->notify($orderId)->assertOk();
        }

        Log::shouldHaveReceived('info')->times(3);
    }

    public function test_log_diabaikan_level_info_tanpa_order_id_penuh_ip_atau_payload(): void
    {
        Log::spy();
        $orderId = 'ORD-PELANGGAN-budi.santoso@contoh.test-081234567890';

        $this->notify($orderId, '99999.00')->assertOk();

        $captured = null;
        Log::shouldHaveReceived('info')->withArgs(function ($message, $context = []) use (&$captured) {
            $captured = [$message, $context];

            return true;
        })->once();
        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');

        [$message, $context] = $captured;
        $json = $message.' '.json_encode($context);

        $this->assertStringNotContainsString($orderId, $json, 'order_id penuh tidak dicatat (order_id website utama bisa memuat data pribadi)');
        $this->assertStringNotContainsString('budi', $json);
        $this->assertStringNotContainsString('081234567890', $json);
        $this->assertStringNotContainsString('99999', $json, 'nominal tidak dicatat');
        $this->assertStringNotContainsString('127.0.0.1', $json, 'IP tidak dicatat');
        $this->assertEqualsCanonicalizing(['awalan', 'panjang', 'ref'], array_keys($context));
        $this->assertSame('ORD-', $context['awalan'], 'hanya awalan daftar putih yang dicatat, bukan 12 karakter order_id');
        $this->assertStringNotContainsString('PELANGGA', $json);
        $this->assertSame(strlen($orderId), $context['panjang']);
        $this->assertSame(substr(hash('sha256', $orderId), 0, 12), $context['ref'], 'ops bisa mencocokkan ke dasbor lewat sha256sum');
    }

    /**
     * Format order_id website utama tidak diketahui: 12 karakter pertamanya bisa memuat nama atau nomor. Yang boleh tertulis
     * hanya konstanta daftar putih (payment_notif_test_, ORD-); selain itu "-".
     *
     * @return array<string, array{string, string}>
     */
    public static function awalanLog(): array
    {
        return [
            'pesanan uji dashboard' => ['payment_notif_test_G123456789_abcdef01', 'payment_notif_test_'],
            'bentuk contoh website utama' => ['ORD-20261226-00123', 'ORD-'],
            'berisi nama dan nomor' => ['BUDI-SANTOSO-081234567890', '-'],
            'karakter kendali' => ["ORD\n\x1b[31mmerah\"; DROP", '-'],
            'UUID' => ['6f1a0c1e-8b7d-4c1e-9a3b-0d6f5e4c3b2a', '-'],
            'huruf kecil bukan daftar putih' => ['ord-huruf-kecil-bukan-daftar-putih', '-'],
        ];
    }

    #[DataProvider('awalanLog')]
    public function test_awalan_log_hanya_dari_daftar_putih_bukan_karakter_order_id(string $orderId, string $awalan): void
    {
        Log::spy();

        $this->notify($orderId)->assertOk()->assertExactJson(self::DIABAIKAN);

        $context = null;
        Log::shouldHaveReceived('info')->withArgs(function ($message, $c = []) use (&$context) {
            $context = $c;

            return true;
        })->once();

        $this->assertSame($awalan, $context['awalan']);
        $this->assertSame(strlen($orderId), $context['panjang']);
        if ($awalan === '-') {
            $this->assertStringNotContainsString(substr($orderId, 0, 4), json_encode($context), 'karakter order_id di luar daftar putih tidak boleh tertulis');
        }
    }

    // ------------------------------------------------------------------ 5b. Mirip kode LMS tetapi bukan polanya: tetap 200, tetapi WARNING

    public static function mirip(): array
    {
        return [
            'huruf kecil' => ['trx-01m9qfj5ascg3r8n36b96af6dp', 'TRX-'],
            'bundel huruf kecil' => ['bdl-01m9qfj5ascg3r8n36b96af6dp', 'BDL-'],
            'campuran huruf' => ['Trx-01M9QFJ5ASCG3R8N36B96AF6DP', 'TRX-'],
            'rantai promo melebihi 50 karakter' => ['TRX-1793278988-474-P1793279000-P1793279999-P1793280001', 'TRX-'],
            'hanya awalan' => ['TRX-', 'TRX-'],
            'karakter di luar pola' => ['TRX-01M9QFJ5ASCG3R8N36B96AF6D_', 'TRX-'],
        ];
    }

    #[DataProvider('mirip')]
    public function test_order_id_mirip_kode_lms_tetap_200_tanpa_kueri_tetapi_dicatat_level_warning(string $orderId, string $awalan): void
    {
        Log::spy();
        DB::enableQueryLog();

        $this->notify($orderId)->assertOk()->assertExactJson(self::DIABAIKAN);

        $this->assertSame([], DB::getQueryLog(), 'tetap nol kueri ke transaksi');
        Http::assertNothingSent();

        $context = null;
        Log::shouldHaveReceived('warning')->withArgs(function ($message, $c = []) use (&$context) {
            $context = $c;

            return str_contains($message, 'mirip kode LMS');
        })->once();
        Log::shouldNotHaveReceived('info');

        $this->assertEqualsCanonicalizing(['awalan', 'panjang', 'ref'], array_keys($context));
        $this->assertSame($awalan, $context['awalan']);
        $this->assertSame(strlen($orderId), $context['panjang']);
        $this->assertSame(substr(hash('sha256', $orderId), 0, 12), $context['ref']);
        if (strlen($orderId) > 4) {
            $this->assertStringNotContainsString($orderId, json_encode($context), 'order_id penuh tidak dicatat');
        }
    }

    public function test_peringatan_mirip_kode_lms_satu_baris_per_order_id_per_jam_dengan_penahan_sendiri(): void
    {
        Carbon::setTestNow('2026-12-26 03:00:00');
        Log::spy();
        $orderId = 'trx-01m9qfj5ascg3r8n36b96af6dp';

        for ($i = 0; $i < 4; $i++) {
            $this->notify($orderId)->assertOk();
        }
        Log::shouldHaveReceived('warning')->once();

        // Penahan info untuk order_id lain tidak menutupi peringatan, dan sebaliknya.
        $this->notify('ORD-20261226-00123')->assertOk();
        Log::shouldHaveReceived('info')->once();
        Log::shouldHaveReceived('warning')->once();

        Carbon::setTestNow('2026-12-26 04:01:00');
        $this->notify($orderId)->assertOk();
        Log::shouldHaveReceived('warning')->twice();
    }

    public function test_order_id_mirip_kode_lms_dengan_tanda_tangan_salah_tetap_403_tanpa_peringatan_mirip(): void
    {
        Log::spy();

        $this->notifyForged('trx-01m9qfj5ascg3r8n36b96af6dp')->assertForbidden();

        Log::shouldNotHaveReceived('warning', [\Mockery::on(fn ($message) => str_contains((string) $message, 'mirip kode LMS')), \Mockery::any()]);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => $message === 'Midtrans webhook: signature mismatch')->once();
    }

    public function test_kode_lms_sungguhan_tidak_pernah_masuk_jalur_mirip(): void
    {
        Log::spy();
        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);

        $this->notify($trx->code)->assertOk()->assertJsonPath('result', 'paid');

        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('info');
    }

    public function test_cache_yang_gagal_tidak_mengubah_jawaban_tetap_200(): void
    {
        Cache::shouldReceive('add')->andThrow(new \RuntimeException('tabel cache hilang'));
        DB::enableQueryLog();

        $this->notify('ORD-CACHE-MATI')->assertOk()->assertExactJson(self::DIABAIKAN);

        $this->assertSame([], DB::getQueryLog());
        Http::assertNothingSent();
    }

    public function test_notifikasi_bukan_lms_tidak_membuat_penanda_atau_efek_samping_lain(): void
    {
        Storage::fake('local');

        $this->notify('payment_notif_test_efek')->assertOk();

        $this->assertSame([], Storage::disk('local')->allFiles(), 'bukan notifikasi untuk transaksi LMS: tidak ada berkas yang ditulis');
        Notification::assertNothingSent();
    }
}
