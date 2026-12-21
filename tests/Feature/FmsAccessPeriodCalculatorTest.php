<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\Fms\AccessPeriod;
use App\Services\Fms\AccessPeriodCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-1 (D7): periode akses payload FMS (access_start/access_end) HARUS sama dengan expires_at yang kemudian disimpan
 * Enrollment::grantByPurchase. Setiap tes memanggil kalkulator LEBIH DULU (seperti observer, sebelum akses diberikan),
 * lalu grantByPurchase sungguhan, dan membandingkan hasilnya dengan baris enrollment di database.
 */
class FmsAccessPeriodCalculatorTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private const NOW = '2027-01-12 14:03:22';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOW);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function course(?int $days = 365): Course
    {
        return $this->makeCourse(null, ['access_duration_days' => $days]);
    }

    private function calculate(User $user, Course|int $course): AccessPeriod
    {
        return app(AccessPeriodCalculator::class)->calculate($user->id, $course);
    }

    /** Jalankan pembelian sungguhan lalu kembalikan expires_at yang TERSIMPAN di database. */
    private function purchase(User $user, Course $course): ?Carbon
    {
        Enrollment::grantByPurchase($user->id, $course->id);

        return Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->firstOrFail()->expires_at;
    }

    private function assertSamePeriodAsPurchase(AccessPeriod $period, ?Carbon $stored, string $expectedStart): void
    {
        $this->assertTrue($period->isComputable());
        $this->assertNull($period->problem);
        $this->assertNotNull($stored);
        $this->assertSame($stored->getTimestamp(), $period->end->getTimestamp(), 'access_end harus sama dengan expires_at hasil grantByPurchase');
        $this->assertSame(Carbon::parse($expectedStart)->getTimestamp(), $period->start->getTimestamp());
    }

    public function test_pembelian_baru_mulai_sekarang_dan_berakhir_sama_dengan_expires_at_grantByPurchase(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();

        $period = $this->calculate($user, $course);
        $stored = $this->purchase($user, $course);

        $this->assertSamePeriodAsPurchase($period, $stored, self::NOW);
        $this->assertSame('2028-01-12 14:03:22', $period->end->format('Y-m-d H:i:s'), '365 hari, bukan "tanggal yang sama tahun depan" (2028 kabisat)');
        $this->assertSame(Carbon::parse(self::NOW)->addDays(365)->getTimestamp(), $period->end->getTimestamp());
    }

    public function test_perpanjangan_saat_akses_masih_berlaku_mulai_dari_tanggal_habis_lama(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $old = Carbon::parse(self::NOW)->addDays(10);
        $enrollment = $this->enroll($user, $course);
        $enrollment->setExpiry($old);

        $period = $this->calculate($user, $course);
        $stored = $this->purchase($user, $course);

        $this->assertSamePeriodAsPurchase($period, $stored, $old->toDateTimeString());
        $this->assertSame($old->copy()->addDays(365)->getTimestamp(), $period->end->getTimestamp(), 'tidak ada hari yang hilang');
    }

    public function test_perpanjangan_tepat_di_batas_jendela_30_hari_tetap_dari_tanggal_habis_lama(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $old = Carbon::parse(self::NOW)->addDays(30);
        $this->enroll($user, $course)->setExpiry($old);

        $period = $this->calculate($user, $course);
        $stored = $this->purchase($user, $course);

        $this->assertSamePeriodAsPurchase($period, $stored, $old->toDateTimeString());
    }

    public function test_perpanjangan_setelah_akses_habis_mulai_dari_sekarang(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enroll($user, $course)->setExpiry(Carbon::parse(self::NOW)->subDays(40));

        $period = $this->calculate($user, $course);
        $stored = $this->purchase($user, $course);

        $this->assertSamePeriodAsPurchase($period, $stored, self::NOW);
        $this->assertSame(Carbon::parse(self::NOW)->addDays(365)->getTimestamp(), $period->end->getTimestamp(), 'masa kosong tidak diakui');
    }

    public function test_akses_yang_habis_tepat_sekarang_dianggap_habis(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enroll($user, $course)->setExpiry(Carbon::parse(self::NOW));

        $period = $this->calculate($user, $course);
        $stored = $this->purchase($user, $course);

        $this->assertSamePeriodAsPurchase($period, $stored, self::NOW);
    }

    public function test_aktif_ulang_dari_cancelled_mulai_sekarang_walau_expires_at_lama_masih_di_masa_depan(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $enrollment = $this->enroll($user, $course, 'cancelled');
        $enrollment->setExpiry(Carbon::parse(self::NOW)->addDays(200));

        $period = $this->calculate($user, $course);
        $stored = $this->purchase($user, $course);

        $this->assertSamePeriodAsPurchase($period, $stored, self::NOW);
        $this->assertSame(Carbon::parse(self::NOW)->addDays(365)->getTimestamp(), $period->end->getTimestamp());
        $this->assertSame('active', Enrollment::where('user_id', $user->id)->value('status'));
    }

    public function test_aktif_ulang_dari_cancelled_tanpa_batas_lama_tetap_mulai_sekarang(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enroll($user, $course, 'cancelled');

        $period = $this->calculate($user, $course);
        $stored = $this->purchase($user, $course);

        $this->assertSamePeriodAsPurchase($period, $stored, self::NOW);
    }

    public function test_enrollment_selesai_yang_masih_berlaku_diperpanjang_seperti_aktif(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $old = Carbon::parse(self::NOW)->addDays(5);
        $this->enroll($user, $course, 'completed')->setExpiry($old);

        $period = $this->calculate($user, $course);
        $stored = $this->purchase($user, $course);

        $this->assertSamePeriodAsPurchase($period, $stored, $old->toDateTimeString());
    }

    public function test_enrollment_lama_tanpa_batas_tidak_punya_periode_dan_grantByPurchase_membiarkannya(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $this->enroll($user, $course); // expires_at NULL (peserta lama / web utama)

        $period = $this->calculate($user, $course);

        $this->assertFalse($period->isComputable());
        $this->assertNull($period->start);
        $this->assertNull($period->end);
        $this->assertSame(AccessPeriod::PROBLEM_UNLIMITED_ENROLLMENT, $period->problem);
        $this->assertNull($this->purchase($user, $course), 'grantByPurchase tidak pernah memperpendek akses tanpa batas');
    }

    public function test_durasi_kursus_kosong_tidak_punya_periode_dan_pembelian_tanpa_batas(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course(null);

        $period = $this->calculate($user, $course);

        $this->assertFalse($period->isComputable());
        $this->assertSame(AccessPeriod::PROBLEM_NO_DURATION, $period->problem);
        $this->assertNull($this->purchase($user, $course));
    }

    public function test_durasi_nol_juga_tidak_dapat_dihitung(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course(0);

        $this->assertSame(AccessPeriod::PROBLEM_NO_DURATION, $this->calculate($user, $course)->problem);
        $this->assertNull($this->purchase($user, $course));
    }

    public function test_durasi_kosong_menang_atas_enrollment_yang_ada(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course(null);
        $this->enroll($user, $course)->setExpiry(Carbon::parse(self::NOW)->addDays(5));

        $this->assertSame(AccessPeriod::PROBLEM_NO_DURATION, $this->calculate($user, $course)->problem);
    }

    public function test_kursus_yang_sudah_tidak_ada_tidak_dapat_dihitung_dan_tidak_melempar(): void
    {
        $user = $this->makeUser('student');

        $this->assertSame(AccessPeriod::PROBLEM_NO_DURATION, $this->calculate($user, 999999)->problem);
    }

    public function test_durasi_bukan_365_dan_argumen_id_atau_model_sama(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course(30);

        $byModel = $this->calculate($user, $course);
        $byId = $this->calculate($user, $course->id);
        $stored = $this->purchase($user, $course);

        $this->assertSamePeriodAsPurchase($byModel, $stored, self::NOW);
        $this->assertSame($byModel->end->getTimestamp(), $byId->end->getTimestamp());
        $this->assertSame(Carbon::parse(self::NOW)->addDays(30)->getTimestamp(), $byModel->end->getTimestamp());
    }

    public function test_pecahan_detik_dibuang_seperti_penyimpanan_database(): void
    {
        Carbon::setTestNow('2027-01-12 14:03:22.789456');
        $user = $this->makeUser('student');
        $course = $this->course();

        $period = $this->calculate($user, $course);
        $stored = $this->purchase($user, $course);

        $this->assertSame(0, $period->start->micro);
        $this->assertSame(0, $period->end->micro);
        $this->assertSame($stored->getTimestamp(), $period->end->getTimestamp());
        $this->assertSame('2028-01-12 14:03:22', $period->end->format('Y-m-d H:i:s'));
    }

    public function test_dua_pembelian_berurutan_menghasilkan_periode_yang_menyambung(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();

        $first = $this->calculate($user, $course);
        $storedFirst = $this->purchase($user, $course);
        $second = $this->calculate($user, $course);
        $storedSecond = $this->purchase($user, $course);

        $this->assertSamePeriodAsPurchase($first, $storedFirst, self::NOW);
        $this->assertSamePeriodAsPurchase($second, $storedSecond, $storedFirst->toDateTimeString());
        $this->assertSame($first->end->getTimestamp(), $second->start->getTimestamp(), 'periode kedua mulai tepat saat periode pertama berakhir');
    }

    public function test_waktu_sekarang_dapat_disuntikkan(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $at = Carbon::parse('2027-06-01 08:00:00');

        $period = app(AccessPeriodCalculator::class)->calculate($user->id, $course, $at);

        $this->assertSame($at->getTimestamp(), $period->start->getTimestamp());
        $this->assertSame($at->copy()->addDays(365)->getTimestamp(), $period->end->getTimestamp());
    }

    public function test_perhitungan_tidak_menulis_apa_pun_dan_tidak_mengubah_objek_waktu_masukan(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();
        $enrollment = $this->enroll($user, $course);
        $enrollment->setExpiry(Carbon::parse(self::NOW)->addDays(10));
        $before = DB::table('enrollments')->get()->toArray();
        $at = Carbon::parse(self::NOW);

        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        app(AccessPeriodCalculator::class)->calculate($user->id, $course, $at);

        $this->assertSame([], $writes);
        $this->assertEquals($before, DB::table('enrollments')->get()->toArray());
        $this->assertSame(self::NOW, $at->format('Y-m-d H:i:s'));
    }

    public function test_enrollment_yang_ada_dibaca_dengan_kunci_baris_tetapi_yang_belum_ada_tidak_dikunci(): void
    {
        $user = $this->makeUser('student');
        $course = $this->course();

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            if (str_contains($query->sql, 'from `enrollments`')) {
                $queries[] = $query->sql;
            }
        });

        $this->calculate($user, $course);
        $this->assertNotEmpty($queries);
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('for update', $sql, 'baris yang belum ada tidak boleh dikunci (gap lock = deadlock)');
        }

        $this->enroll($user, $course)->setExpiry(Carbon::parse(self::NOW)->addDays(10));
        $queries = [];
        $this->calculate($user, $course);
        $this->assertTrue(collect($queries)->contains(fn ($sql) => str_contains($sql, 'for update')), 'baris yang ada dibaca dengan lockForUpdate');
    }
}
