<?php

namespace Tests\Feature\Fms;

use App\Mail\FmsReviewSummaryMail;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FmsOutbox;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fms\FmsOutboxSender;
use App\Services\Fms\PostPurchasePeriodResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Feature\Fms\Concerns\BuildsFmsL7Fixtures;
use Tests\Feature\Fms\Concerns\EnsuresFmsL7Schema;
use Tests\Feature\Fms\Concerns\FakesFmsServer;
use Tests\TestCase;

/**
 * L-7 (audit mutasi): penutup mutan yang selamat dan bukan setara. Satu berkas, tiga kelompok:
 *
 *  - backfill (N20): kelonggaran prasaring SQL untuk transaksi tanpa paid_at;
 *  - resolver periode (N26, N27, N29): toleransi satu hari di batas atas dan bawah jendela, dan pemutus seri pembelian serentak;
 *  - notifikasi (N32, P07, P22): penanda email tidak mengubah updated_at, dan tanda D3 pada baris menunggu atau terkirim tidak pernah
 *    mengirim email dari observer.
 */
class FmsMutantSurvivorsTest extends TestCase
{
    use BuildsFmsL7Fixtures;
    use EnsuresFmsL7Schema;
    use FakesFmsServer;
    use RefreshDatabase;

    private const NOW = '2027-01-12 07:03:22'; // UTC = 14:03:22 WIB

    private const ALAMAT = 'finance.uji@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFmsL7Schema();
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));
        $this->setUpFms();
        $this->fakeStatefulFms();
        config(['fms.start_at' => '2027-01-01T00:00:00+07:00', 'fms.review_notify_email' => self::ALAMAT, 'fms.review_notify_interval' => 60]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ------------------------------------------------------------------------------------------------------ N20: backfill

    /** Transaksi lunas langsung tanpa paid_at (data lama): waktu lunasnya dari settlement_time atau updated_at. */
    private function unpaidAtTransaction(array $raw, string $updatedAtUtc): Transaction
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $code = Transaction::generateCode('TRX');
        $trx = Transaction::create([
            'user_id' => $buyer->id, 'course_id' => $course->id, 'code' => $code, 'original_amount' => 150000, 'amount' => 150000,
            'discount_amount' => 0, 'status' => 'paid', 'snap_token' => 'tok-uji', 'payment_type' => 'bank_transfer', 'paid_at' => null,
            'raw_response' => array_merge(['order_id' => $code, 'transaction_id' => 'mid-'.substr(md5($code), 0, 8), 'gross_amount' => '150000.00', 'transaction_status' => 'settlement'], $raw),
        ]);
        DB::table('transactions')->where('id', $trx->id)->update(['paid_at' => null, 'updated_at' => $updatedAtUtc]);

        return $trx->fresh();
    }

    public function test_backfill_menjangkau_transaksi_tanpa_paid_at_yang_lunasnya_sesudah_batas_walau_updated_at_dekat_batas(): void
    {
        // Batas 2027-01-01 00:00 WIB = 2026-12-31 17:00 UTC.
        // A: tanpa settlement_time, waktu lunas = updated_at = 2 jam SESUDAH batas.
        $afterByUpdatedAt = $this->unpaidAtTransaction([], '2026-12-31 19:00:00');
        // B: settlement_time 1 jam sesudah batas (WIB), tetapi updated_at 20 jam SEBELUM batas (di dalam kelonggaran satu hari).
        $afterBySettlement = $this->unpaidAtTransaction(['settlement_time' => '2027-01-01 01:00:00'], '2026-12-30 21:00:00');
        // C (kontrol): tanpa settlement_time, updated_at 2 jam SEBELUM batas: di luar cakupan.
        $before = $this->unpaidAtTransaction([], '2026-12-31 15:00:00');

        $this->assertSame(0, Artisan::call('fms:outbox-backfill', ['--apply' => true]), Artisan::output());

        $targets = count(config('fms.targets'));
        $this->assertSame($targets, $this->saleRows($afterByUpdatedAt)->count(), 'A: lunas sesudah batas menurut updated_at');
        $this->assertSame($targets, $this->saleRows($afterBySettlement)->count(), 'B: lunas sesudah batas menurut settlement_time');
        $this->assertSame(0, $this->saleRows($before)->count(), 'C: lunas sebelum batas tidak masuk');
    }

    // ----------------------------------------------------------------------------------------------- N26, N27, N29: resolver

    private function resolver(): PostPurchasePeriodResolver
    {
        return app(PostPurchasePeriodResolver::class);
    }

    /** @return array{0: Transaction, 1: Course, 2: Carbon} transaksi, kursus (durasi 365 hari), waktu lunas (detik penuh) */
    private function bought(?User $buyer = null, ?Course $course = null): array
    {
        $buyer ??= $this->makeUser('student');
        $course ??= $this->fmsCourse();
        $trx = $this->pendingTransaction($buyer, $course);
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);
        $trx = $trx->fresh();

        return [$trx, $course, $trx->paidMoment()->copy()->startOfSecond()];
    }

    /** Atur expires_at supaya access_start hasil turunan = $start (expires_at - durasi 365 hari). */
    private function setStart(Transaction $trx, Course $course, Carbon $start): void
    {
        Enrollment::where('user_id', $trx->user_id)->where('course_id', $course->id)->update(['expires_at' => $start->copy()->addDays(365)]);
    }

    private function assertDerived(Transaction $trx, Course $course, string $message): void
    {
        $period = $this->resolver()->periodFor($trx->fresh(), $course);
        $this->assertFalse($period->fallback, $message.': diturunkan dari enrollment');
    }

    private function assertOutsideWindow(Transaction $trx, Course $course, string $message): void
    {
        $period = $this->resolver()->periodFor($trx->fresh(), $course);
        $this->assertTrue($period->fallback, $message.': cadangan');
        $this->assertStringContainsString('(sebab: DI_LUAR_JENDELA)', (string) $period->note);
    }

    public function test_batas_atas_jendela_access_start_sampai_lunas_plus_durasi_plus_satu_hari(): void
    {
        [$trx, $course, $paid] = $this->bought();

        $this->setStart($trx, $course, $paid->copy()->addDays(365)->addHours(20));
        $this->assertDerived($trx, $course, 'lunas + durasi + 20 jam masih di dalam toleransi');

        $this->setStart($trx, $course, $paid->copy()->addDays(366));
        $this->assertDerived($trx, $course, 'tepat lunas + durasi + 1 hari masih di dalam');

        $this->setStart($trx, $course, $paid->copy()->addDays(366)->addSecond());
        $this->assertOutsideWindow($trx, $course, 'sedetik lewat batas atas');
    }

    public function test_batas_bawah_jendela_access_start_dari_lunas_minus_satu_hari(): void
    {
        [$trx, $course, $paid] = $this->bought();

        $this->setStart($trx, $course, $paid->copy()->subHours(20));
        $this->assertDerived($trx, $course, 'lunas - 20 jam masih di dalam toleransi');

        $this->setStart($trx, $course, $paid->copy()->subDay());
        $this->assertDerived($trx, $course, 'tepat lunas - 1 hari masih di dalam');

        $this->setStart($trx, $course, $paid->copy()->subDay()->subSecond());
        $this->assertOutsideWindow($trx, $course, 'sedetik sebelum batas bawah');
    }

    public function test_dua_pembelian_pada_detik_yang_sama_yang_lebih_awal_bukan_pembelian_terakhir(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        [$first] = $this->bought($buyer, $course);
        [$second] = $this->bought($buyer, $course);
        $this->assertSame($first->paidMoment()->copy()->startOfSecond()->getTimestamp(), $second->paidMoment()->copy()->startOfSecond()->getTimestamp(), 'prasyarat: waktu lunas sama sampai detik');
        $this->assertGreaterThan($first->id, $second->id);

        $firstPeriod = $this->resolver()->periodFor($first->fresh(), $course);
        $secondPeriod = $this->resolver()->periodFor($second->fresh(), $course);

        $this->assertTrue($firstPeriod->fallback, 'id lebih kecil pada waktu sama: dianggap lebih awal');
        $this->assertStringContainsString('(sebab: BUKAN_PEMBELIAN_TERAKHIR)', (string) $firstPeriod->note);
        $this->assertFalse($secondPeriod->fallback, 'id lebih besar pada waktu sama: pembelian terakhir, diturunkan dari enrollment');
    }

    // ------------------------------------------------------------------------------------------- N32, P07, P22: notifikasi

    private function notify(): int
    {
        return Artisan::call('fms:notify-review');
    }

    public function test_penanda_email_tidak_mengubah_updated_at_baik_saat_berhasil_maupun_saat_klaim_dilepas(): void
    {
        $row = $this->outboxRow();
        DB::table('fms_outbox')->where('id', $row->id)->update(['updated_at' => '2027-01-10 01:00:00', 'created_at' => '2027-01-10 01:00:00']);
        Carbon::setTestNow(Carbon::parse('2027-01-12 09:00:00', 'UTC'));

        // Email gagal: klaim lalu dilepas; updated_at tetap.
        Mail::extend('gagal-uji', fn () => new GagalKirimTransportSurvivor);
        config(['mail.default' => 'gagal-uji', 'mail.mailers.gagal-uji' => ['transport' => 'gagal-uji']]);
        $this->assertSame(0, $this->notify());
        $this->assertNull(DB::table('fms_outbox')->where('id', $row->id)->value('finance_notified_at'), 'klaim dilepas');
        $this->assertSame('2027-01-10 01:00:00', DB::table('fms_outbox')->where('id', $row->id)->value('updated_at'), 'updated_at tidak berubah saat klaim dilepas');

        // Email berhasil: penanda terisi; updated_at tetap.
        Mail::fake();
        config(['mail.default' => 'array']);
        $this->assertSame(0, $this->notify());
        Mail::assertSentCount(1);
        $this->assertNotNull(DB::table('fms_outbox')->where('id', $row->id)->value('finance_notified_at'));
        $this->assertSame('2027-01-10 01:00:00', DB::table('fms_outbox')->where('id', $row->id)->value('updated_at'), 'updated_at tidak berubah oleh penanda email');
    }

    public function test_tanda_d3_pada_baris_menunggu_menahannya_tanpa_email_dari_observer_lalu_perintah_mengirim_satu_email(): void
    {
        Mail::fake();
        $trx = $this->queueSale();
        $this->assertSame([FmsOutbox::STATUS_PENDING, FmsOutbox::STATUS_PENDING], $this->saleRows($trx)->pluck('status')->all());

        Transaction::find($trx->id)->markNeedsReview('Ditandai D3 setelah lunas.');

        $this->assertSame([FmsOutbox::STATUS_NEEDS_REVIEW, FmsOutbox::STATUS_NEEDS_REVIEW], $this->saleRows($trx)->pluck('status')->all(), 'jalur hold() terjadi');
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        $this->assertSame(0, DB::table('fms_outbox')->whereNotNull('finance_notified_at')->count(), 'penanda hanya ditulis perintah terjadwal');

        $this->assertSame(0, $this->notify());

        Mail::assertSentCount(1);
        Mail::assertSent(FmsReviewSummaryMail::class, fn (FmsReviewSummaryMail $mail) => $mail->total === 2);
        $this->assertSame(2, DB::table('fms_outbox')->whereNotNull('finance_notified_at')->count());
    }

    public function test_tanda_d3_sesudah_terkirim_tidak_mengirim_email_dari_observer_dan_baru_diringkas_oleh_perintah(): void
    {
        Mail::fake();
        $trx = $this->queueSale();
        $this->enableFmsSync(['staging']);
        $this->assertSame(1, app(FmsOutboxSender::class)->run()->sent);
        config(['fms.sync_enabled' => false]);

        Transaction::find($trx->id)->markNeedsReview('Pembayaran kedua masuk lewat kode lain; perlu refund.');

        $staging = $this->saleRow($trx, 'staging');
        $this->assertSame(FmsOutbox::STATUS_SENT, $staging->status, 'baris terkirim tidak berubah');
        $this->assertNotNull($staging->ditandai_setelah_kirim_at);
        $this->assertCount(1, $this->reviewRows($trx), 'entri tinjauan internal dibuat');
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        $this->assertSame(0, DB::table('fms_outbox')->whereNotNull('finance_notified_at')->count());

        $this->assertSame(0, $this->notify());

        Mail::assertSentCount(1);
        $this->assertNotNull(DB::table('fms_outbox')->where('kind', FmsOutbox::KIND_REVIEW)->value('finance_notified_at'));
    }
}

/** Transport email tiruan yang selalu gagal (untuk mencoba jalur klaim dilepas). */
class GagalKirimTransportSurvivor extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        throw new TransportException('transport gagal uji');
    }

    public function __toString(): string
    {
        return 'gagal-uji://';
    }
}
