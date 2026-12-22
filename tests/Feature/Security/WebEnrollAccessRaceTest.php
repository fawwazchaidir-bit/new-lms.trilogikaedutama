<?php

namespace Tests\Feature\Security;

use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\NewEnrollmentNotification;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * L-8: balapan /enroll pada MODE AKTIF (WEB_ENROLL_ACCESS_DAYS=730) di dalam transaksi REPEATABLE READ.
 *
 * Seperti EnrollmentSnapshotRaceTest: DUA koneksi nyata ke MySQL/MariaDB; koneksi "request lain" meng-commit baris pemenang SETELAH
 * transaksi tes membuat snapshot-nya. Yang kalah tidak boleh menulis apa pun ke baris pemenang (tidak menimpa expires_at, tidak
 * memperpanjang), dan hanya satu baris yang ada. KETERBATASAN: ini simulasi URUTAN kejadian dengan dua koneksi, bukan dua proses
 * paralel sungguhan.
 */
class WebEnrollAccessRaceTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;
    use PostsWebEnroll;

    /** @var array<int> */
    private array $userIds = [];

    private array $emails = [];

    private ?int $courseId = null;

    /** @var array<int> id peran yang sudah ada sebelum tes (yang dibuat tes ini harus dibersihkan: tes ini tidak dibungkus transaksi) */
    private array $rolesBefore = [];

    protected function connectionsToTransact(): array
    {
        return [];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Butuh MySQL/MariaDB (isolasi REPEATABLE READ dan dua koneksi).');
        }

        $this->rolesBefore = DB::table('roles')->pluck('id')->all();
        $this->configureWebEnroll('730');
        config(['database.connections.mysql_other' => config('database.connections.mysql')]);
        Carbon::setTestNow(self::WEB_NOW);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        if ($this->courseId) {
            DB::table('enrollments')->where('course_id', $this->courseId)->delete();
        }
        if ($this->emails) {
            $ids = DB::table('users')->whereIn('email', $this->emails)->pluck('id')->all();
            $this->userIds = array_merge($this->userIds, $ids);
        }
        if ($this->userIds) {
            DB::table('model_has_roles')->where('model_type', User::class)->whereIn('model_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        if ($this->courseId) {
            $course = DB::table('courses')->find($this->courseId);
            DB::table('courses')->where('id', $this->courseId)->delete();
            if ($course) {
                DB::table('categories')->where('id', $course->category_id)->delete();
                DB::table('users')->where('id', $course->instructor_id)->delete();
            }
        }
        // Peran dibuat oleh seedRoles() di luar transaksi: hapus yang baru (penetapan peran ikut terhapus lewat FK cascade) supaya tes
        // lain yang mengharapkan tabel roles kosong (mis. PenjagaSeedProduksiTest) tidak terpengaruh urutan eksekusi.
        DB::table('roles')->whereNotIn('id', $this->rolesBefore)->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        DB::purge('mysql_other');

        parent::tearDown();
    }

    private function committedCourse(): int
    {
        $instructor = $this->makeUser('instructor');
        $this->courseId = $this->makeCourse($instructor)->id;

        return $this->courseId;
    }

    private function otherRequest(): \Illuminate\Database\Connection
    {
        return DB::connection('mysql_other');
    }

    /** "Request lain" meng-commit enrollment SETELAH snapshot transaksi tes dibuat. */
    private function commitEnrollmentFromOtherRequest(int $userId, int $courseId, string $status, ?string $expiresAt): void
    {
        $this->otherRequest()->table('enrollments')->insert([
            'user_id' => $userId, 'course_id' => $courseId, 'status' => $status, 'expires_at' => $expiresAt,
            'enrolled_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<string> pernyataan UPDATE/DELETE ke enrollments pada koneksi bawaan selama blok berjalan */
    private function updatesToEnrollments(callable $block): array
    {
        $updates = [];
        DB::listen(function (QueryExecuted $query) use (&$updates) {
            if (preg_match('/^(update|delete from) `enrollments`/', $query->sql) === 1) {
                $updates[] = $query->sql;
            }
        });

        $block();

        return $updates;
    }

    public function test_pemenang_tanpa_batas_yang_baru_commit_tidak_disentuh_oleh_yang_kalah(): void
    {
        $courseId = $this->committedCourse();
        $user = User::factory()->create();
        $this->userIds[] = $user->id;

        DB::beginTransaction();
        DB::table('courses')->where('id', $courseId)->first(); // snapshot REPEATABLE READ dibuat di sini
        $this->commitEnrollmentFromOtherRequest($user->id, $courseId, 'active', null);
        $this->assertNull(Enrollment::where('user_id', $user->id)->where('course_id', $courseId)->first(), 'prasyarat: snapshot lama tidak melihat baris pemenang');

        $updates = $this->updatesToEnrollments(function () use ($user, $courseId) {
            $this->postJson('/api/v1/enroll', ['name' => $user->name, 'email' => $user->email, 'course_id' => $courseId], ['X-API-KEY' => self::WEB_KEY])
                ->assertOk()->assertJson(['success' => true, 'enrolled' => true, 'is_new_user' => false]);
        });

        DB::rollBack();
        $this->assertSame([], $updates, 'Yang kalah tidak boleh menulis ke baris pemenang.');
        $this->assertSame(1, DB::table('enrollments')->where('user_id', $user->id)->where('course_id', $courseId)->count());
        $this->assertNull(DB::table('enrollments')->where('user_id', $user->id)->where('course_id', $courseId)->value('expires_at'), 'Tanpa batas tetap tanpa batas (aturan 3).');
        Notification::assertNotSentTo($user, NewEnrollmentNotification::class);
    }

    public function test_pemenang_berbatas_tidak_direset_dan_tidak_diperpanjang_oleh_yang_kalah(): void
    {
        $courseId = $this->committedCourse();
        $user = User::factory()->create();
        $this->userIds[] = $user->id;
        $winnerExpiry = '2027-06-01 08:30:00';

        DB::beginTransaction();
        DB::table('courses')->where('id', $courseId)->first();
        $this->commitEnrollmentFromOtherRequest($user->id, $courseId, 'active', $winnerExpiry);

        $updates = $this->updatesToEnrollments(function () use ($user, $courseId) {
            $this->postJson('/api/v1/enroll', ['name' => $user->name, 'email' => $user->email, 'course_id' => $courseId], ['X-API-KEY' => self::WEB_KEY])->assertOk();
        });

        DB::rollBack();
        $this->assertSame([], $updates);
        $this->assertSame(1, DB::table('enrollments')->where('user_id', $user->id)->where('course_id', $courseId)->count());
        $this->assertSame($winnerExpiry, DB::table('enrollments')->where('user_id', $user->id)->where('course_id', $courseId)->value('expires_at'));
    }

    public function test_pengguna_dan_enrollment_yang_dibuat_serentak_tetap_is_new_user_false_dan_tidak_disentuh(): void
    {
        $courseId = $this->committedCourse();
        $this->seedRoles();
        $email = 'balapan-l8-'.uniqid().'@contoh.test';
        $this->emails[] = $email;
        $winnerExpiry = '2028-03-01 00:00:00';

        DB::beginTransaction();
        DB::table('courses')->where('id', $courseId)->first();

        $winnerId = $this->otherRequest()->table('users')->insertGetId([
            'name' => 'Pemenang', 'email' => $email, 'password' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->userIds[] = $winnerId;
        $this->commitEnrollmentFromOtherRequest($winnerId, $courseId, 'active', $winnerExpiry);
        $this->assertNull(User::where('email', $email)->first(), 'prasyarat: snapshot lama tidak melihat user pemenang');

        $this->postJson('/api/v1/enroll', ['name' => 'Yang Kalah', 'email' => $email, 'course_id' => $courseId], ['X-API-KEY' => self::WEB_KEY])
            ->assertOk()
            ->assertJson(['success' => true, 'enrolled' => true, 'is_new_user' => false])
            ->assertJsonPath('user.id', $winnerId);

        DB::rollBack();
        $this->assertSame(1, DB::table('users')->where('email', $email)->count());
        $this->assertSame(1, DB::table('enrollments')->where('user_id', $winnerId)->where('course_id', $courseId)->count());
        $this->assertSame($winnerExpiry, DB::table('enrollments')->where('user_id', $winnerId)->where('course_id', $courseId)->value('expires_at'));
    }

    public function test_enrollment_cancelled_yang_baru_commit_diaktifkan_dengan_730_hari_dan_satu_email(): void
    {
        $courseId = $this->committedCourse();
        $user = User::factory()->create();
        $this->userIds[] = $user->id;

        DB::beginTransaction();
        DB::table('courses')->where('id', $courseId)->first();
        $this->commitEnrollmentFromOtherRequest($user->id, $courseId, 'cancelled', '2027-06-01 00:00:00');

        $this->postJson('/api/v1/enroll', ['name' => $user->name, 'email' => $user->email, 'course_id' => $courseId], ['X-API-KEY' => self::WEB_KEY])->assertOk();

        DB::commit();
        $row = DB::table('enrollments')->where('user_id', $user->id)->where('course_id', $courseId)->first();
        $this->assertSame('active', $row->status);
        $this->assertSame(Carbon::parse(self::WEB_NOW)->addDays(730)->timezone(config('app.timezone'))->format('Y-m-d H:i:s'), $row->expires_at);
        $this->assertSame(1, DB::table('enrollments')->where('user_id', $user->id)->where('course_id', $courseId)->count());
        Notification::assertSentToTimes($user, NewEnrollmentNotification::class, 1);
    }
}
