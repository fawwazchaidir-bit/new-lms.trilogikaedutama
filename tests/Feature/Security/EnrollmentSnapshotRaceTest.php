<?php

namespace Tests\Feature\Security;

use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Tindak lanjut B (review PR #2): balapan enroll di dalam transaksi REPEATABLE READ.
 *
 * Tes ini memakai DUA koneksi nyata ke MySQL/MariaDB: koneksi "request lain" meng-commit baris pemenang
 * SETELAH transaksi tes membuat snapshot-nya, persis urutan kejadian pada dua request bersamaan. Karena itu
 * tes ini tidak dibungkus transaksi RefreshDatabase; data dibuat benar-benar ter-commit dan dibersihkan di tearDown.
 */
class EnrollmentSnapshotRaceTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const KEY = 'kunci-uji';

    /** @var array<int> */
    private array $userIds = [];
    private array $emails = [];
    private ?int $courseId = null;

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

        config([
            'services.lms.api_key' => self::KEY,
            'database.connections.mysql_other' => config('database.connections.mysql'),
        ]);
        Notification::fake();
    }

    protected function tearDown(): void
    {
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

    public function test_grant_sees_enrollment_committed_by_a_concurrent_request_after_snapshot(): void
    {
        $courseId = $this->committedCourse();
        $user = User::factory()->create();
        $this->userIds[] = $user->id;

        DB::beginTransaction();
        DB::table('courses')->where('id', $courseId)->first(); // snapshot REPEATABLE READ dibuat di sini

        $this->otherRequest()->table('enrollments')->insert([
            'user_id' => $user->id, 'course_id' => $courseId, 'status' => 'active',
            'enrolled_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertNull(
            Enrollment::where('user_id', $user->id)->where('course_id', $courseId)->first(),
            'prasyarat tes: SELECT biasa memang tidak melihat baris pemenang (snapshot lama)'
        );

        $enrollment = Enrollment::grant($user->id, $courseId);

        $this->assertSame('active', $enrollment->status);
        $this->assertSame($user->id, $enrollment->user_id);
        DB::rollBack();
    }

    public function test_enroll_api_survives_user_and_enrollment_committed_by_a_concurrent_request(): void
    {
        $courseId = $this->committedCourse();
        $this->seedRoles();
        $email = 'balapan-snapshot-'.uniqid().'@contoh.test';
        $this->emails[] = $email;

        DB::beginTransaction();
        DB::table('courses')->where('id', $courseId)->first(); // snapshot lama

        $winnerId = $this->otherRequest()->table('users')->insertGetId([
            'name' => 'Pemenang', 'email' => $email, 'password' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->userIds[] = $winnerId;
        $this->otherRequest()->table('enrollments')->insert([
            'user_id' => $winnerId, 'course_id' => $courseId, 'status' => 'active',
            'enrolled_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertNull(User::where('email', $email)->first(), 'prasyarat tes: snapshot lama tidak melihat user pemenang');

        $this->postJson('/api/v1/enroll', ['name' => 'Yang Kalah', 'email' => $email, 'course_id' => $courseId], ['X-API-KEY' => self::KEY])
            ->assertOk()
            ->assertJson(['success' => true, 'enrolled' => true, 'is_new_user' => false])
            ->assertJsonPath('user.id', $winnerId);

        DB::rollBack();
        $this->assertSame(1, DB::table('users')->where('email', $email)->count());
        $this->assertSame(1, DB::table('enrollments')->where('user_id', $winnerId)->where('course_id', $courseId)->count());
    }
}
