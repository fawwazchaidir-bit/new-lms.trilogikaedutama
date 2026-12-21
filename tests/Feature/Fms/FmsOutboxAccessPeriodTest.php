<?php

namespace Tests\Feature\Fms;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fms\Concerns\SimulatesMidtransPayments;
use Tests\TestCase;

/**
 * L-1 (D7) dan L-6: periode akses di payload (access_start / access_end) HARUS sama dengan expires_at yang disimpan
 * Enrollment::grantByPurchase SESUDAH pelunasan sungguhan (webhook), untuk pembelian baru, perpanjangan saat akses masih
 * berlaku, perpanjangan setelah akses habis, dan aktif ulang dari cancelled. Observer menulis baris SEBELUM akses diberikan
 * (di transaksi DB yang sama), jadi yang dibandingkan adalah prediksi dengan hasil yang kemudian tersimpan.
 */
class FmsOutboxAccessPeriodTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesMidtransPayments;

    private const NOW = '2027-01-12 07:03:22'; // UTC = 14:03:22 WIB

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFmsPayments();
        Carbon::setTestNow(self::NOW);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Bayar lewat webhook sungguhan; kembalikan payload baris pertama dan enrollment sesudah pelunasan. */
    private function buy(User $buyer, Course $course): array
    {
        $trx = $this->pendingTransaction($buyer, $course);
        $this->pay($trx->code, '150000.00')->assertOk()->assertJson(['result' => 'paid']);

        $payload = $this->payloadOf($this->assertQueuedOncePerTarget($trx)->first());
        $enrollment = Enrollment::where('user_id', $buyer->id)->where('course_id', $course->id)->firstOrFail();

        return [$payload['items'][0], $enrollment];
    }

    private function assertPeriod(array $item, Enrollment $enrollment, string $expectedStartUtc): void
    {
        $this->assertNotNull($enrollment->expires_at);
        $this->assertSame($enrollment->expires_at->getTimestamp(), Carbon::parse($item['access_end'])->getTimestamp(), 'access_end = expires_at yang disimpan grantByPurchase');
        $this->assertSame(Carbon::parse($expectedStartUtc, 'UTC')->getTimestamp(), Carbon::parse($item['access_start'])->getTimestamp());
        $this->assertStringEndsWith('+07:00', $item['access_start'], 'WIB');
        $this->assertStringEndsWith('+07:00', $item['access_end'], 'WIB');
    }

    public function test_pembelian_baru_mulai_saat_pembelian_dan_365_hari(): void
    {
        $buyer = $this->makeUser('student');

        [$item, $enrollment] = $this->buy($buyer, $this->fmsCourse());

        $this->assertPeriod($item, $enrollment, self::NOW);
        $this->assertSame('2027-01-12T14:03:22+07:00', $item['access_start']);
        $this->assertSame('2028-01-12T14:03:22+07:00', $item['access_end'], '365 hari (2028 kabisat), bukan tanggal yang sama tahun depan');
    }

    public function test_perpanjangan_saat_akses_masih_berlaku_mulai_dari_tanggal_habis_akses_lama(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $oldExpiry = Carbon::parse(self::NOW)->addDays(10)->startOfSecond();
        Enrollment::create(['user_id' => $buyer->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(355), 'status' => 'active', 'expires_at' => $oldExpiry]);

        [$item, $enrollment] = $this->buy($buyer, $course);

        $this->assertPeriod($item, $enrollment, $oldExpiry->format('Y-m-d H:i:s'));
        $this->assertSame($oldExpiry->copy()->addDays(365)->getTimestamp(), Carbon::parse($item['access_end'])->getTimestamp());
    }

    public function test_perpanjangan_setelah_akses_habis_mulai_saat_pembelian(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        Enrollment::create(['user_id' => $buyer->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(400), 'status' => 'active', 'expires_at' => now()->subDays(5)]);

        [$item, $enrollment] = $this->buy($buyer, $course);

        $this->assertPeriod($item, $enrollment, self::NOW);
        $this->assertSame('2027-01-12T14:03:22+07:00', $item['access_start'], 'masa kosong di antaranya tidak diakui');
    }

    public function test_aktif_ulang_dari_cancelled_mulai_saat_pembelian_walau_expires_at_lama_masih_di_depan(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        Enrollment::create(['user_id' => $buyer->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(100), 'status' => 'cancelled', 'expires_at' => now()->addDays(200)]);

        [$item, $enrollment] = $this->buy($buyer, $course);

        $this->assertSame('active', $enrollment->status);
        $this->assertPeriod($item, $enrollment, self::NOW);
        $this->assertSame('2028-01-12T14:03:22+07:00', $item['access_end'], 'bukan dari expires_at lama yang masih di depan');
    }

    public function test_durasi_kursus_lain_dipakai_apa_adanya(): void
    {
        $buyer = $this->makeUser('student');

        [$item, $enrollment] = $this->buy($buyer, $this->fmsCourse(['access_duration_days' => 180]));

        $this->assertPeriod($item, $enrollment, self::NOW);
        $this->assertSame(Carbon::parse(self::NOW)->addDays(180)->getTimestamp(), Carbon::parse($item['access_end'])->getTimestamp());
    }

    public function test_bundle_tiap_kursus_punya_periode_sendiri_sesuai_keadaan_enrollmentnya(): void
    {
        $buyer = $this->makeUser('student');
        $fresh = $this->fmsCourse();
        $renewing = $this->fmsCourse();
        $expired = $this->fmsCourse();
        $oldExpiry = Carbon::parse(self::NOW)->addDays(20)->startOfSecond();
        Enrollment::create(['user_id' => $buyer->id, 'course_id' => $renewing->id, 'enrolled_at' => now()->subDays(345), 'status' => 'active', 'expires_at' => $oldExpiry]);
        Enrollment::create(['user_id' => $buyer->id, 'course_id' => $expired->id, 'enrolled_at' => now()->subDays(500), 'status' => 'completed', 'expires_at' => now()->subDay()]);
        $bundle = $this->fmsBundle([$fresh, $renewing, $expired], 300000);
        $trx = $this->pendingTransaction($buyer, null, ['bundle_id' => $bundle->id, 'original_amount' => 300000, 'amount' => 300000]);

        $this->pay($trx->code, '300000.00')->assertOk()->assertJson(['result' => 'paid']);

        $items = collect($this->payloadOf($this->assertQueuedOncePerTarget($trx)->first())['items'])->keyBy('lms_course_id');
        $this->assertPeriod($items[$fresh->id], Enrollment::where('user_id', $buyer->id)->where('course_id', $fresh->id)->first(), self::NOW);
        $this->assertPeriod($items[$renewing->id], Enrollment::where('user_id', $buyer->id)->where('course_id', $renewing->id)->first(), $oldExpiry->format('Y-m-d H:i:s'));
        $this->assertPeriod($items[$expired->id], Enrollment::where('user_id', $buyer->id)->where('course_id', $expired->id)->first(), self::NOW);
    }

    public function test_menulis_baris_tidak_mengubah_enrollment_sama_sekali(): void
    {
        $buyer = $this->makeUser('student');
        $course = $this->fmsCourse();
        $oldExpiry = Carbon::parse(self::NOW)->addDays(10)->startOfSecond();
        $enrollment = Enrollment::create(['user_id' => $buyer->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(355), 'status' => 'active', 'expires_at' => $oldExpiry]);

        // Transisi lunas LANGSUNG (tanpa CheckoutService): observer hanya membaca, jadi enrollment persis seperti semula.
        $trx = $this->pendingTransaction($buyer, $course);
        $trx->update(['status' => 'paid', 'payment_type' => 'qris', 'raw_response' => ['order_id' => $trx->code, 'gross_amount' => '150000.00']]);

        $this->assertCount(2, $this->saleRows($trx));
        $this->assertSame($oldExpiry->getTimestamp(), $enrollment->fresh()->expires_at->getTimestamp(), 'observer tidak memberi atau memperpanjang akses');
        $this->assertSame($oldExpiry->copy()->addDays(365)->getTimestamp(), Carbon::parse($this->payloadOf($this->saleRows($trx)->first())['items'][0]['access_end'])->getTimestamp());
    }
}
