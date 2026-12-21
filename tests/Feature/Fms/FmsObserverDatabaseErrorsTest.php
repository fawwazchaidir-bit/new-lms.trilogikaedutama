<?php

namespace Tests\Feature\Fms;

use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Models\TransactionCode;
use App\Observers\TransactionFmsObserver;
use App\Services\CheckoutService;
use App\Services\Fms\AccessPeriod;
use App\Services\Fms\AccessPeriodCalculator;
use App\Services\Fms\FmsOutboxWriteException;
use Carbon\CarbonInterface;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\LostConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (D4), temuan peninjau F1/KS-1/F4 dan F2/KS-2.
 *
 * (1) Galat DATABASE di jalur penyusunan payload (pembacaan terkunci enrollment oleh AccessPeriodCalculator) TIDAK boleh ditelan
 *     observer. Bila galat itu deadlock (SQLSTATE 40001 / 1213), InnoDB sudah membatalkan SELURUH transaksi di server; menelannya
 *     membuat sisa pelunasan (akses, kuota promo, tanda settled) berjalan permanen di luar transaksi sementara statusnya tetap
 *     pending, dan webhook ulang Midtrans dijawab already_paid sehingga transaksi tidak pernah lunas. Yang benar: galat naik,
 *     DB::transaction batal, webhook dijawab 500, Midtrans mengulang.
 * (2) Galat database yang naik tidak boleh membawa data pembeli: pesan QueryException memuat SQL dengan bindings (seluruh
 *     payload beku), dan pemanggil mencatat getMessage() apa adanya ke storage/logs.
 */
class FmsObserverDatabaseErrorsTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    /** @var list<string> semua yang tercatat di log (pesan, konteks JSON, dan galat yang dilampirkan sebagai teks penuh) */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
        TransactionFmsObserver::forgetWarnings();

        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            $line = $event->level.' '.$event->message.' '.json_encode($event->context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

            foreach ($event->context as $value) {
                if ($value instanceof \Throwable) {
                    $line .= ' '.(string) $value; // termasuk rantai previous dan jejak
                }
            }

            $this->logged[] = $line;
        });
    }

    // ------------------------------------------------------------------ pembantu

    private static function queryException(string $sqlState, int $driverCode, string $message): QueryException
    {
        $pdo = new PDOException($message);
        $pdo->errorInfo = [$sqlState, $driverCode, $message];

        return new QueryException('mysql', 'select * from `enrollments` where `user_id` = ? for update', [1], $pdo);
    }

    /** Penghitung periode yang melempar $error saat membaca enrollment (tempat deadlock nyata terjadi). */
    private function calculatorThrows(\Throwable $error): void
    {
        $this->app->bind(AccessPeriodCalculator::class, fn () => new class($error) extends AccessPeriodCalculator
        {
            public function __construct(private \Throwable $error) {}

            public function calculate(int $userId, int|\App\Models\Course $course, ?CarbonInterface $now = null): AccessPeriod
            {
                throw $this->error;
            }
        });
    }

    private function calculatorHealthy(): void
    {
        $this->app->bind(AccessPeriodCalculator::class, fn () => new AccessPeriodCalculator);
    }

    /**
     * Bendera kedua: apakah pembatalan terlihat di tes. Untuk SQLSTATE 40001 Laravel sengaja TIDAK membatalkan savepoint transaksi
     * bersarang (di server, InnoDB sudah membatalkan seluruh transaksi; yang luar yang membatalkan) dan melempar DeadlockException.
     * Tes berjalan di dalam transaksi pembungkus RefreshDatabase sehingga pembatalan itu tidak terlihat; di produksi (transaksi
     * teratas) DB::transaction membatalkan dan melempar ulang.
     *
     * @return array<string, array{0: \Closure(): \Throwable, 1: bool}>
     */
    public static function databaseFailures(): array
    {
        return [
            'deadlock 40001/1213 (QueryException)' => [fn () => self::queryException('40001', 1213, 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'), false],
            'DeadlockException' => [fn () => new DeadlockException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock'), true],
            'lock wait timeout 1205' => [fn () => self::queryException('HY000', 1205, 'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction'), true],
            'koneksi putus' => [fn () => new LostConnectionException('Lost connection and no reconnector available.'), true],
        ];
    }

    // ------------------------------------------------------------------ F1 / KS-1 / F4

    #[DataProvider('databaseFailures')]
    public function test_galat_database_di_penyusun_payload_naik_dan_membatalkan_seluruh_pelunasan(\Closure $makeError, bool $rollbackVisible): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->calculatorThrows($makeError());

        // Webhook dijawab 500 (bukan 200 'paid'): Midtrans mengulang. Menelan galat ini membuat transaksi macet pending padahal uang masuk.
        $this->pay($trx->code, '150000.00')->assertStatus(500);

        $this->assertSame(0, FmsOutbox::count(), 'tidak ada baris outbox yatim (termasuk baris perlu_ditinjau tanpa payload)');
        $this->assertStringContainsString('Midtrans webhook error', implode("\n", $this->logged), 'galat sampai ke pemanggil dan dilaporkan');

        if (! $rollbackVisible) {
            return;
        }

        $this->assertSame('pending', $trx->fresh()->status, 'pelunasan batal');
        $this->assertNull($trx->fresh()->raw_response);
        $this->assertSame(0, Enrollment::where('user_id', $buyer->id)->count(), 'akses tidak diberikan');
        $this->assertSame(0, TransactionCode::where('transaction_id', $trx->id)->whereNotNull('settled_at')->count(), 'kode tidak ditandai sudah dibayar: webhook ulang tidak dijawab already_paid');
    }

    public function test_webhook_ulang_sesudah_galat_database_melunasi_transaksi_dengan_benar(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->calculatorThrows(self::queryException('HY000', 1205, 'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction'));
        $this->pay($trx->code, '150000.00')->assertStatus(500);

        // Midtrans mengulang webhook sesudah gangguan reda.
        $this->calculatorHealthy();
        $this->webhookFor($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status);
        $this->assertSame(1, Enrollment::where('user_id', $buyer->id)->count(), 'akses sekali saja');
        $rows = $this->saleRows($trx);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_PENDING, $row->status);
            $this->assertNotNull($row->payload_json);
        }
    }

    public function test_galat_database_yang_naik_membawa_sqlstate_agar_deteksi_konkurensi_laravel_mengenalinya(): void
    {
        $wrapped = FmsOutboxWriteException::from(self::queryException('40001', 1213, 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock'));

        $this->assertInstanceOf(PDOException::class, $wrapped);
        $this->assertSame('40001', $wrapped->getCode(), 'SQLSTATE 40001 = deadlock/serialization failure');
        $this->assertSame('40001', $wrapped->errorInfo[0]);
        $this->assertSame(1213, $wrapped->errorInfo[1]);
        $this->assertNull($wrapped->getPrevious(), 'galat asli (memuat SQL dan bindings) tidak dilampirkan');

        $detector = new class
        {
            use DetectsConcurrencyErrors;

            public function check(\Throwable $e): bool
            {
                return $this->causedByConcurrencyError($e);
            }
        };
        $this->assertTrue($detector->check($wrapped), 'DB::transaction mengenalinya sebagai deadlock seperti galat aslinya');
        $this->assertFalse($detector->check(FmsOutboxWriteException::from(self::queryException('22001', 1406, 'Data too long'))));

        // Lewat alur nyata: galat sampai ke pemanggil sebagai deadlock, bukan ditelan.
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->calculatorThrows(self::queryException('40001', 1213, 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock'));

        try {
            app(CheckoutService::class)->applyGatewayStatus($trx, ['transaction_status' => 'settlement', 'gross_amount' => '150000.00', 'order_id' => $trx->code, 'payment_type' => 'bank_transfer']);
            $this->fail('galat database harus naik');
        } catch (PDOException $e) {
            // Di dalam transaksi pembungkus tes Laravel membungkusnya menjadi DeadlockException (previous = galat kita yang bersih).
            $original = $e instanceof FmsOutboxWriteException ? $e : $e->getPrevious();
            $this->assertInstanceOf(FmsOutboxWriteException::class, $original);
            $this->assertSame('fms_outbox: operasi database gagal (SQLSTATE 40001, kode driver 1213)', $original->getMessage());
        }
    }

    public function test_galat_bukan_database_di_penyusun_payload_tetap_menjadi_baris_perlu_ditinjau_dan_pelunasan_berhasil(): void
    {
        $buyer = $this->makeUser('student');
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());
        $this->calculatorThrows(new \InvalidArgumentException('data cacat pembeli@contoh.test'));

        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $trx->fresh()->status, 'galat isi data tidak boleh menggagalkan pelunasan');
        $rows = $this->saleRows($trx);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(FmsOutbox::STATUS_NEEDS_REVIEW, $row->status);
            $this->assertNull($row->payload_json);
            $this->assertStringContainsString('InvalidArgumentException', (string) $row->alasan_catatan);
            $this->assertStringNotContainsString('pembeli@contoh.test', (string) $row->alasan_catatan);
        }
    }

    // ------------------------------------------------------------------ F2 / KS-2

    public function test_galat_penulisan_outbox_tidak_membocorkan_data_pembeli_ke_pesan_galat_maupun_log(): void
    {
        // Memaksa galat tulis database (kolom order_id NOT NULL diisi null): pesan QueryException aslinya memuat INSERT lengkap
        // dengan seluruh payload beku sebagai bindings.
        FmsOutbox::creating(function (FmsOutbox $row) {
            $row->order_id = null;
        });

        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => 'Budi Rahasia Pembeli', 'email' => 'budi.rahasia@contoh.example'])->save();
        $trx = $this->pendingTransaction($buyer, $this->fmsCourse(), [
            'invoice_requested' => true,
            'company_name' => 'PT Rahasia Perusahaan',
            'company_npwp' => '0123456789012345',
        ]);

        $this->pay($trx->code, '150000.00')->assertStatus(500);

        $this->assertSame('pending', $trx->fresh()->status);
        $this->assertSame(0, FmsOutbox::count());
        $this->assertNotEmpty($this->logged, 'webhook mencatat galat 500');

        $joined = implode("\n", $this->logged);
        foreach (['budi.rahasia@contoh.example', 'Budi Rahasia Pembeli', 'PT Rahasia Perusahaan', '0123456789012345', 'insert into'] as $secret) {
            $this->assertStringNotContainsString($secret, $joined, 'log tidak boleh memuat: '.$secret);
        }
        $this->assertStringContainsString('Midtrans webhook error', $joined);
        $this->assertStringContainsString('SQLSTATE', $joined, 'yang tercatat hanya SQLSTATE dan kode driver, cukup untuk diagnosis');
    }

    public function test_pesan_galat_penulisan_outbox_bersih_tanpa_sql_dan_tanpa_previous(): void
    {
        FmsOutbox::creating(function (FmsOutbox $row) {
            $row->order_id = null;
        });
        $buyer = $this->makeUser('student');
        $buyer->forceFill(['name' => 'Siti Rahasia Pembeli', 'email' => 'siti.rahasia@contoh.example'])->save();
        $trx = $this->checkoutCourse($buyer, $this->fmsCourse());

        try {
            app(CheckoutService::class)->applyGatewayStatus($trx, ['transaction_status' => 'settlement', 'gross_amount' => '150000.00', 'order_id' => $trx->code, 'payment_type' => 'bank_transfer']);
            $this->fail('galat penulisan database harus naik');
        } catch (FmsOutboxWriteException $e) {
            $this->assertNull($e->getPrevious());
            $this->assertMatchesRegularExpression('/^fms_outbox: operasi database gagal \(SQLSTATE [0-9A-Z]{5}, kode driver \d+\)$/', $e->getMessage());
            foreach (['siti.rahasia@contoh.example', 'Siti Rahasia Pembeli', $buyer->email, 'insert', 'payload'] as $secret) {
                $this->assertStringNotContainsStringIgnoringCase($secret, $e->getMessage().' '.$e->getTraceAsString());
            }
        }

        $this->assertSame('pending', $trx->fresh()->status);
    }

    public function test_pembungkus_hanya_membawa_sqlstate_dan_kode_driver_dari_galat_apa_pun(): void
    {
        $leaky = self::queryException('22001', 1406, "SQLSTATE[22001]: Data too long for column 'order_id' ... budi@contoh.example");
        $wrapped = FmsOutboxWriteException::from($leaky);

        $this->assertSame('fms_outbox: operasi database gagal (SQLSTATE 22001, kode driver 1406)', $wrapped->getMessage());
        $this->assertSame('22001', $wrapped->getCode());
        $this->assertNull($wrapped->getPrevious());

        // Tanpa errorInfo (mis. koneksi putus): nilai netral, tetap tanpa isi galat asli.
        $lost = FmsOutboxWriteException::from(new LostConnectionException('Lost connection ke host-rahasia.example'));
        $this->assertSame('fms_outbox: operasi database gagal (SQLSTATE HY000, kode driver -)', $lost->getMessage());
        $this->assertStringNotContainsString('host-rahasia', $lost->getMessage());
    }

    public function test_hanya_galat_database_yang_dianggap_galat_database(): void
    {
        $this->assertTrue(FmsOutboxWriteException::isDatabaseFailure(self::queryException('40001', 1213, 'x')));
        $this->assertTrue(FmsOutboxWriteException::isDatabaseFailure(new DeadlockException('x')));
        $this->assertTrue(FmsOutboxWriteException::isDatabaseFailure(new PDOException('x')));
        $this->assertTrue(FmsOutboxWriteException::isDatabaseFailure(new LostConnectionException('x')));

        foreach ([new \RuntimeException('x'), new \LogicException('x'), new \InvalidArgumentException('x'), new \JsonException('x'), new \TypeError('x')] as $other) {
            $this->assertFalse(FmsOutboxWriteException::isDatabaseFailure($other), $other::class);
        }
    }
}
