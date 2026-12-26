<?php

namespace Tests\Feature\Midtrans;

use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Support\MidtransWebhookHealth;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-17 (2.3): penanda "notifikasi Midtrans sah terakhir diterima" yang dicatat webhook.
 *
 * Yang dikunci:
 *  - dicatat HANYA bila tanda tangan benar DAN transaksi LMS ditemukan (juga lewat kode lama; juga bila cek status ke
 *    Midtrans gagal dengan 503); tidak untuk 403, "diabaikan" (website utama / Test notification URL), maupun 404;
 *  - isinya ISO-8601 UTC, ditulis paling banyak sekali per 60 detik;
 *  - TAHAN cache:clear (inti keputusan penyimpanan: Cache::forever hilang pada setiap rilis);
 *  - kegagalan menyimpan TIDAK PERNAH menggagalkan webhook (uang), hanya satu peringatan per jam.
 *
 * Disk local dipalsukan seluruhnya (Storage::fake): tidak ada berkas nyata. Midtrans dipalsukan (Http::fake).
 */
class WebhookPenandaTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const SERVER_KEY = 'SB-Mid-server-test';

    /** order_id => isi respons API status Midtrans palsu; tidak terdaftar = 404. */
    private array $orders = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => self::SERVER_KEY, 'services.midtrans.is_production' => false]);
        Notification::fake();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-26 03:23:00', 'UTC'));

        Http::fake(function (Request $request) {
            if (preg_match('#/v2/(.+)/status$#', $request->url(), $m)) {
                $orderId = urldecode($m[1]);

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

    private function notify(string $orderId, string $gross = '150000.00')
    {
        return $this->postJson(route('midtrans.callback'), [
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
            'signature_key' => hash('sha512', $orderId.'200'.$gross.self::SERVER_KEY),
        ]);
    }

    private function notifyForged(string $orderId)
    {
        return $this->postJson(route('midtrans.callback'), [
            'order_id' => $orderId,
            'status_code' => '200',
            'gross_amount' => '150000.00',
            'transaction_status' => 'settlement',
            'signature_key' => 'tanda-tangan-palsu',
        ]);
    }

    private function ulid(): string
    {
        return Transaction::generateCode('TRX');
    }

    private function penanda(): ?string
    {
        return Storage::disk('local')->exists(MidtransWebhookHealth::PATH) ? Storage::disk('local')->get(MidtransWebhookHealth::PATH) : null;
    }

    private function tulisPenanda(string $isi): void
    {
        Storage::disk('local')->put(MidtransWebhookHealth::PATH, $isi);
    }

    // ------------------------------------------------------------------ 1. Kapan dicatat

    public function test_notifikasi_sah_untuk_kode_lms_menulis_penanda_iso_8601_utc(): void
    {
        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);
        $this->assertNull($this->penanda(), 'sebelum notifikasi pertama belum ada penanda');

        $this->notify($trx->code)->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda());
        $this->assertSame('2026-12-26 03:23:00', MidtransWebhookHealth::lastReceivedAt()->utc()->format('Y-m-d H:i:s'));
    }

    public function test_notifikasi_untuk_format_lama_dan_rantai_promo_juga_dicatat(): void
    {
        $lama = $this->trx('TRX-1793278988-474');
        $this->settlement($lama->code);

        $this->notify($lama->code)->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda());

        Storage::disk('local')->delete(MidtransWebhookHealth::PATH);
        $promo = $this->trx('BDL-1793278988-101-P1793279000');
        $this->settlement($promo->code);

        $this->notify($promo->code)->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda());
    }

    public function test_notifikasi_untuk_kode_lama_di_transaction_codes_juga_dicatat(): void
    {
        $trx = $this->trx($this->ulid());
        $kodeLama = $trx->code;
        $trx->update(['code' => $this->ulid()]); // pasang promo: kode diganti, kode lama tercatat di buku
        $this->assertSame(1, TransactionCode::where('code', $kodeLama)->count());
        $this->settlement($kodeLama);

        $this->notify($kodeLama)->assertOk();

        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda());
    }

    public function test_cek_status_ke_midtrans_gagal_503_tetap_dicatat_karena_midtrans_menjangkau_lms(): void
    {
        $trx = $this->trx($this->ulid());
        // Tidak ada di $this->orders: API status palsu menjawab 404 sehingga fetchMidtransStatus() null = 503.

        $this->notify($trx->code)->assertStatus(503);

        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda(), '503 berarti Midtrans sampai ke LMS dengan tanda tangan sah');
        $this->assertSame('pending', $trx->fresh()->status);
    }

    public function test_tanda_tangan_salah_403_tidak_mencatat_penanda_walau_kodenya_ada(): void
    {
        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);

        $this->notifyForged($trx->code)->assertForbidden();
        $this->notifyForged('payment_notif_test_G123')->assertForbidden();
        $this->notifyForged('ORD-20261226-00123')->assertForbidden();

        $this->assertNull($this->penanda(), 'pengirim palsu tidak boleh membuat indikator tampak sehat');
        $this->assertSame('pending', $trx->fresh()->status);
    }

    public function test_payload_berbentuk_larik_403_tidak_mencatat_penanda(): void
    {
        $this->postJson(route('midtrans.callback'), [
            'order_id' => ['TRX-A'], 'status_code' => ['200'], 'gross_amount' => ['1'], 'signature_key' => ['x'],
        ])->assertForbidden();

        $this->assertNull($this->penanda());
    }

    public function test_notifikasi_bukan_lms_diabaikan_dan_tidak_mencatat_penanda(): void
    {
        // Website utama dan "Test notification URL" Midtrans: sah (tanda tangan benar) tetapi bukan urusan LMS. Bila ikut
        // dicatat, indikator tampak hijau walau LMS tidak menerima satu pun pesanannya sendiri.
        foreach (['payment_notif_test_G123456789_abcdef01', 'ORD-20261226-00123', '6f1a0c1e-8b7d-4c1e-9a3b-0d6f5e4c3b2a'] as $orderId) {
            $this->notify($orderId)->assertOk()->assertExactJson(['message' => 'Ignored: not an LMS order']);
        }

        $this->assertNull($this->penanda());
    }

    public function test_kode_lms_yang_tidak_ada_404_tidak_mencatat_penanda(): void
    {
        $this->notify($this->ulid())->assertNotFound();

        $this->assertNull($this->penanda(), '404 bukan bukti Midtrans menjangkau transaksi LMS');
    }

    // ------------------------------------------------------------------ 2. Isi dan frekuensi tulis

    public function test_penanda_tidak_ditulis_ulang_dalam_60_detik_dan_ditulis_ulang_sesudahnya(): void
    {
        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);

        $this->notify($trx->code)->assertOk();
        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda());

        // Kurang dari 60 detik: tidak ditulis ulang (webhook ramai tidak menulis berkas tiap permintaan).
        Carbon::setTestNow(Carbon::parse('2026-12-26 03:23:59', 'UTC'));
        $this->notify($trx->code)->assertOk();
        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda());

        // Tepat 60 detik: ditulis ulang.
        Carbon::setTestNow(Carbon::parse('2026-12-26 03:24:00', 'UTC'));
        $this->notify($trx->code)->assertOk();
        $this->assertSame('2026-12-26T03:24:00+00:00', $this->penanda());

        Carbon::setTestNow(Carbon::parse('2026-12-26 09:00:00', 'UTC'));
        $this->notify($trx->code)->assertOk();
        $this->assertSame('2026-12-26T09:00:00+00:00', $this->penanda());
    }

    public function test_penanda_di_masa_depan_karena_jam_mundur_ditimpa_bukan_dibiarkan(): void
    {
        $this->tulisPenanda('2026-12-26T04:23:00+00:00'); // satu jam LEBIH BARU daripada jam server
        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);

        $this->notify($trx->code)->assertOk();

        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda());
    }

    public function test_isi_penanda_yang_rusak_dianggap_belum_pernah_dan_diperbaiki_notifikasi_berikutnya(): void
    {
        foreach (['', "  \n", 'bukan-tanggal-sama-sekali'] as $isi) {
            $this->tulisPenanda($isi);
            $this->assertNull(MidtransWebhookHealth::lastReceivedAt(), 'isi rusak = "belum pernah" (gagal-aman: kotak kuning, bukan diam)');
        }

        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);
        $this->notify($trx->code)->assertOk();

        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda());
    }

    // ------------------------------------------------------------------ 3. Tahan cache:clear (alasan penyimpanan berkas)

    public function test_penanda_selamat_dari_cache_clear_sedangkan_cache_forever_hilang(): void
    {
        // Seperti produksi: CACHE_STORE=database (.env.example, config/cache.php). Langkah baku rilis menjalankan
        // optimize:clear, yang memanggil cache:clear.
        config(['cache.default' => 'database']);
        Cache::forever('midtrans.webhook.last_ok', now()->toIso8601String()); // kontrol: cara yang disebut contoh instruksi
        $this->assertNotNull(Cache::get('midtrans.webhook.last_ok'));
        $this->assertGreaterThan(0, DB::table('cache')->count(), 'benar-benar tersimpan di tabel cache (store database)');

        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);
        $this->notify($trx->code)->assertOk();
        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda());

        $this->assertSame(0, Artisan::call('cache:clear'));

        $this->assertSame(0, DB::table('cache')->count(), 'cache:clear mengosongkan tabel cache');
        $this->assertNull(Cache::get('midtrans.webhook.last_ok'), 'Cache::forever hilang pada cache:clear: itu sebabnya penanda bukan di cache');
        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda(), 'penanda berkas selamat');
        $this->assertSame('2026-12-26 03:23:00', MidtransWebhookHealth::lastReceivedAt()->utc()->format('Y-m-d H:i:s'));
        $this->assertFalse(MidtransWebhookHealth::snapshot()['warn'], 'tidak ada kotak kuning palsu setelah rilis');
    }

    public function test_penanda_tidak_memakai_cache_sama_sekali_untuk_nilainya(): void
    {
        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);
        $this->notify($trx->code)->assertOk();

        Cache::flush();

        $this->assertSame('2026-12-26T03:23:00+00:00', $this->penanda());
        $this->assertNotNull(MidtransWebhookHealth::lastReceivedAt());
    }

    // ------------------------------------------------------------------ 4. Gagal menyimpan TIDAK menggagalkan webhook

    public function test_penanda_tidak_bisa_ditulis_webhook_tetap_melunasi_dan_hanya_satu_peringatan_per_jam(): void
    {
        // Jalur penanda berupa DIREKTORI: put() mengembalikan false (disk local throw=false).
        Storage::disk('local')->makeDirectory(MidtransWebhookHealth::PATH);
        Log::spy();

        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);
        $this->notify($trx->code)->assertOk()->assertJson(['result' => 'paid']);
        $this->assertSame('paid', $trx->fresh()->status, 'pelunasan jalan terus walau penanda gagal');

        $dua = $this->trx($this->ulid());
        $this->settlement($dua->code);
        $this->notify($dua->code)->assertOk()->assertJson(['result' => 'paid']);

        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'midtrans.penanda_webhook_gagal')->once();

        // Lewat satu jam: peringatan lagi (supaya kegagalan menahun tetap terlihat), tetap sekali.
        Carbon::setTestNow(Carbon::parse('2026-12-26 04:30:00', 'UTC'));
        $tiga = $this->trx($this->ulid());
        $this->settlement($tiga->code);
        $this->notify($tiga->code)->assertOk()->assertJson(['result' => 'paid']);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => $message === 'midtrans.penanda_webhook_gagal')->twice();
    }

    public function test_disk_penanda_melempar_exception_webhook_tetap_200_dan_peringatan_tanpa_pesan_galat(): void
    {
        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('get')->andThrow(new \RuntimeException('rahasia-jalur /home/akun/storage'));
        $disk->shouldReceive('put')->andThrow(new \RuntimeException('rahasia-jalur /home/akun/storage'));
        Storage::set('local', $disk);
        Log::spy();

        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);

        $this->notify($trx->code)->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context = []) {
            return $message === 'midtrans.penanda_webhook_gagal'
                && $context === ['sebab' => \RuntimeException::class]
                && ! str_contains(json_encode($context), 'rahasia-jalur');
        })->once();
    }

    public function test_cache_penahan_peringatan_mati_webhook_tetap_200(): void
    {
        Storage::disk('local')->makeDirectory(MidtransWebhookHealth::PATH);
        Cache::shouldReceive('add')->andThrow(new \RuntimeException('cache mati'));
        Cache::shouldReceive('get', 'put', 'has', 'forget')->andReturnNull();

        $trx = $this->trx($this->ulid());
        $this->settlement($trx->code);

        $this->notify($trx->code)->assertOk()->assertJson(['result' => 'paid']);
        $this->assertSame('paid', $trx->fresh()->status);
    }

    public function test_markReceived_tidak_pernah_melempar_walau_disk_rusak(): void
    {
        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('get')->andThrow(new \RuntimeException('x'));
        $disk->shouldReceive('put')->andThrow(new \RuntimeException('x'));
        Storage::set('local', $disk);

        MidtransWebhookHealth::markReceived();

        $this->assertNull(MidtransWebhookHealth::lastReceivedAt(), 'baca gagal = null, bukan exception');
        $this->assertTrue(true);
    }
}
