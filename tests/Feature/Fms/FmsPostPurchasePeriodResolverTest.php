<?php

namespace Tests\Feature\Fms;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fms\AccessPeriod;
use App\Services\Fms\AccessPeriodCalculator;
use App\Services\Fms\AccessPeriodSource;
use App\Services\Fms\PostPurchasePeriodResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-7 (backfill dan pembangunan ulang payload): periode akses SESUDAH akses diberikan, dengan aturan dua cabang kontrak bagian 5 L-1h
 * dan bagian 7. Cabang 1 (enrollment belum berubah) harus sama dengan periode yang dibekukan observer SEBELUM akses diberikan, untuk
 * pembelian baru, perpanjangan saat masih berlaku, perpanjangan setelah habis, dan bundle berisi satu kursus. Cabang 2 memakai
 * tanggal bayar sampai tanggal bayar + 365 hari DENGAN catatan "perlu persetujuan finance". Resolver hanya membaca.
 */
class FmsPostPurchasePeriodResolverTest extends TestCase
{
    use EnsuresFmsL7Schema;
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    private const NOW = '2027-01-12 07:03:22'; // UTC = 14:03:22 WIB

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        $this->setUpFmsPayments();
        Carbon::setTestNow(self::NOW);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function resolver(): PostPurchasePeriodResolver
    {
        return app(PostPurchasePeriodResolver::class);
    }

    /** Bayar lewat webhook sungguhan. @return array{0: Transaction, 1: array} transaksi dan item payload yang dibekukan observer (SEBELUM akses) */
    private function buy(User $buyer, Course $course): array
    {
        $trx = $this->pendingTransaction($buyer, $course);
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        return [$trx->fresh(), $this->payloadOf($this->assertQueuedOncePerTarget($trx)->first())['items'][0]];
    }

    private function assertDerivedEqualsFrozen(AccessPeriod $period, array $frozenItem): void
    {
        $this->assertFalse($period->fallback, 'cabang 1: diturunkan, bukan cadangan');
        $this->assertSame(PostPurchasePeriodResolver::NOTE_DERIVED, $period->note);
        $this->assertSame(Carbon::parse($frozenItem['access_start'])->getTimestamp(), $period->start->getTimestamp(), 'access_start sama dengan yang dibekukan observer');
        $this->assertSame(Carbon::parse($frozenItem['access_end'])->getTimestamp(), $period->end->getTimestamp(), 'access_end sama dengan yang dibekukan observer');
    }

    // ----------------------------------------------------------------------------------------------- cabang 1: diturunkan

    public function test_pembelian_baru_diturunkan_dari_expires_at_dan_sama_dengan_payload_observer(): void
    {
        $course = $this->fmsCourse();
        [$trx, $frozen] = $this->buy($this->makeUser('student'), $course);

        $period = $this->resolver()->periodFor($trx, $course);

        $this->assertDerivedEqualsFrozen($period, $frozen);
        $enrollment = Enrollment::where('user_id', $trx->user_id)->where('course_id', $course->id)->firstOrFail();
        $this->assertSame($enrollment->expires_at->getTimestamp(), $period->end->getTimestamp(), 'access_end = enrollments.expires_at');
        $this->assertSame(365, (int) $period->start->diffInDays($period->end));
    }

    public function test_perpanjangan_saat_akses_masih_berlaku_mulai_dari_tanggal_habis_lama(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $oldExpiry = Carbon::parse(self::NOW)->addDays(10)->startOfSecond();
        Enrollment::create(['user_id' => $buyer->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(355), 'status' => 'active', 'expires_at' => $oldExpiry]);
        [$trx, $frozen] = $this->buy($buyer, $course);

        $period = $this->resolver()->periodFor($trx, $course);

        $this->assertDerivedEqualsFrozen($period, $frozen);
        $this->assertSame($oldExpiry->getTimestamp(), $period->start->getTimestamp(), 'mulai dari tanggal habis akses lama');
    }

    public function test_perpanjangan_setelah_akses_habis_mulai_saat_pembelian(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        Enrollment::create(['user_id' => $buyer->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(400), 'status' => 'active', 'expires_at' => now()->subDays(5)]);
        [$trx, $frozen] = $this->buy($buyer, $course);

        $period = $this->resolver()->periodFor($trx, $course);

        $this->assertDerivedEqualsFrozen($period, $frozen);
        $this->assertSame(Carbon::parse(self::NOW)->getTimestamp(), $period->start->getTimestamp());
    }

    public function test_bundle_berisi_satu_kursus_diturunkan_dari_enrollment_kursus_itu(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $bundle = $this->fmsBundle([$course], 150000, 'paket-satu');
        $trx = $this->checkoutBundle($buyer, $bundle);
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $frozen = $this->payloadOf($this->assertQueuedOncePerTarget($trx)->first())['items'][0];

        $period = $this->resolver()->periodFor($trx->fresh(), $course);

        $this->assertDerivedEqualsFrozen($period, $frozen);
    }

    public function test_pembelian_terakhir_diturunkan_walau_ada_pembelian_lama_yang_sudah_habis(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        [$first, $frozenFirst] = $this->buy($buyer, $course);
        // Akses pembelian pertama habis, lalu perpanjang.
        Carbon::setTestNow(Carbon::parse(self::NOW)->addDays(400));
        [$second, $frozenSecond] = $this->buy($buyer, $course);

        $this->assertDerivedEqualsFrozen($this->resolver()->periodFor($second, $course), $frozenSecond);
        $this->assertNotSame($frozenFirst['access_start'], $frozenSecond['access_start'], 'prasyarat: dua pembelian berperiode berbeda');
    }

    // ----------------------------------------------------------------------------------------------- cabang 2: cadangan

    private function assertFallback(AccessPeriod $period, Transaction $trx, string $why): void
    {
        $paid = $trx->paidMoment()->copy()->startOfSecond();

        $this->assertTrue($period->fallback);
        $this->assertTrue($period->isComputable());
        $this->assertSame($paid->getTimestamp(), $period->start->getTimestamp(), 'access_start = tanggal bayar');
        $this->assertSame($paid->copy()->addDays(365)->getTimestamp(), $period->end->getTimestamp(), 'access_end = tanggal bayar + 365 hari (literal)');
        $this->assertStringContainsString('perlu persetujuan finance', (string) $period->note);
        $this->assertStringContainsString('(sebab: '.$why.')', (string) $period->note);
    }

    public function test_enrollment_tanpa_batas_memakai_periode_cadangan(): void
    {
        $course = $this->fmsCourse();
        [$trx] = $this->buy($this->makeUser('student'), $course);
        Enrollment::where('user_id', $trx->user_id)->where('course_id', $course->id)->firstOrFail()->setExpiry(null);

        $this->assertFallback($this->resolver()->periodFor($trx, $course), $trx, 'ENROLLMENT_TANPA_BATAS');
    }

    public function test_durasi_kursus_kosong_memakai_periode_cadangan_bukan_durasi_kursus(): void
    {
        $course = $this->fmsCourse(['access_duration_days' => 180]);
        [$trx] = $this->buy($this->makeUser('student'), $course);
        $course->update(['access_duration_days' => null]);

        $period = $this->resolver()->periodFor($trx, $course->fresh());

        $this->assertFallback($period, $trx, 'DURASI_KOSONG');
    }

    public function test_durasi_lain_dari_365_tetap_memakai_365_hari_pada_cabang_cadangan(): void
    {
        $course = $this->fmsCourse(['access_duration_days' => 180]);
        [$trx] = $this->buy($this->makeUser('student'), $course);
        Enrollment::where('user_id', $trx->user_id)->where('course_id', $course->id)->delete();

        $period = $this->resolver()->periodFor($trx, $course);

        $this->assertFallback($period, $trx, 'ENROLLMENT_TIDAK_ADA');
        $this->assertSame(365, (int) $period->start->diffInDays($period->end), '365 literal sesuai kontrak bagian 7, bukan durasi kursus');
    }

    public function test_enrollment_yang_kini_cancelled_memakai_periode_cadangan(): void
    {
        $course = $this->fmsCourse();
        [$trx] = $this->buy($this->makeUser('student'), $course);
        Enrollment::where('user_id', $trx->user_id)->where('course_id', $course->id)->update(['status' => 'cancelled']);

        $this->assertFallback($this->resolver()->periodFor($trx, $course), $trx, 'ENROLLMENT_DIBATALKAN');
    }

    public function test_bukan_pembelian_terakhir_memakai_periode_cadangan_dan_yang_terakhir_diturunkan(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        [$first] = $this->buy($buyer, $course);
        Carbon::setTestNow(Carbon::parse(self::NOW)->addDays(340)); // perpanjangan di jendela 30 hari terakhir
        [$second, $frozenSecond] = $this->buy($buyer, $course);

        // expires_at sekarang mencerminkan pembelian KEDUA, jadi pembelian pertama tidak dapat diturunkan darinya.
        $this->assertFallback($this->resolver()->periodFor($first->fresh(), $course), $first->fresh(), 'BUKAN_PEMBELIAN_TERAKHIR');
        $this->assertDerivedEqualsFrozen($this->resolver()->periodFor($second, $course), $frozenSecond);
    }

    public function test_pembelian_lewat_bundle_yang_memuat_kursus_dihitung_sebagai_pembelian_lebih_akhir(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $other = $this->fmsCourse();
        [$first] = $this->buy($buyer, $course);
        Carbon::setTestNow(Carbon::parse(self::NOW)->addDays(10));
        $bundle = $this->fmsBundle([$course, $other], 300000, 'paket-dua');
        $bundleTrx = $this->checkoutBundle($buyer, $bundle);
        $this->pay($bundleTrx->code, '300000.00')->assertOk()->assertJson(['result' => 'paid']);

        $this->assertFallback($this->resolver()->periodFor($first->fresh(), $course), $first->fresh(), 'BUKAN_PEMBELIAN_TERAKHIR');
    }

    public function test_awal_periode_di_luar_jendela_memakai_periode_cadangan(): void
    {
        $course = $this->fmsCourse();
        [$trx] = $this->buy($this->makeUser('student'), $course);
        // expires_at disunting jauh ke depan (mis. admin menyetel 3 tahun): turunannya tidak masuk akal untuk pembelian ini.
        Enrollment::where('user_id', $trx->user_id)->where('course_id', $course->id)->update(['expires_at' => now()->addYears(3)]);

        $this->assertFallback($this->resolver()->periodFor($trx, $course), $trx, 'DI_LUAR_JENDELA');
    }

    public function test_enrollment_yang_diubah_beberapa_jam_dari_pembelian_masih_dalam_jendela_toleransi(): void
    {
        $course = $this->fmsCourse();
        [$trx, $frozen] = $this->buy($this->makeUser('student'), $course);
        Enrollment::where('user_id', $trx->user_id)->where('course_id', $course->id)->update(['expires_at' => Carbon::parse($frozen['access_end'])->addHours(20)]);

        $period = $this->resolver()->periodFor($trx, $course);

        $this->assertFalse($period->fallback, 'selisih 20 jam masih dalam jendela 1 hari');
    }

    // --------------------------------------------------------------------------------------------- hanya membaca

    public function test_resolver_tidak_menulis_dan_tidak_mengunci(): void
    {
        $course = $this->fmsCourse();
        [$trx] = $this->buy($this->makeUser('student'), $course);
        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            $statements[] = strtolower($query->sql);
        });

        $this->resolver()->periodFor($trx, $course);
        Enrollment::where('user_id', $trx->user_id)->where('course_id', $course->id)->delete();
        $statementsBefore = count($statements);
        $this->resolver()->periodFor($trx, $course);

        $this->assertGreaterThan(0, $statementsBefore);
        foreach ($statements as $sql) {
            if (str_starts_with($sql, 'delete from `enrollments`')) {
                continue; // penghapusan oleh tes itu sendiri
            }
            $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete)\b/', $sql, 'resolver tidak menulis: '.$sql);
            $this->assertStringNotContainsString('for update', $sql, 'resolver tidak mengunci: '.$sql);
            $this->assertStringNotContainsString('lock in share mode', $sql);
        }
    }

    public function test_keduanya_adalah_sumber_periode_dan_kalkulator_observer_tidak_berubah(): void
    {
        $this->assertInstanceOf(AccessPeriodSource::class, app(AccessPeriodCalculator::class));
        $this->assertInstanceOf(AccessPeriodSource::class, app(PostPurchasePeriodResolver::class));

        $course = $this->fmsCourse();
        $buyer = $this->makeUser('student');
        $trx = $this->pendingTransaction($buyer, $course);

        $viaInterface = app(AccessPeriodCalculator::class)->periodFor($trx, $course);
        $direct = app(AccessPeriodCalculator::class)->calculate($buyer->id, $course);

        $this->assertSame($direct->start->getTimestamp(), $viaInterface->start->getTimestamp());
        $this->assertSame($direct->end->getTimestamp(), $viaInterface->end->getTimestamp());
        $this->assertNull($viaInterface->note, 'jalur observer tidak membawa catatan');
        $this->assertFalse($viaInterface->fallback);
    }
}
