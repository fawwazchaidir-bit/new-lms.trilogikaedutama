<?php

namespace Tests\Feature\Security;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Bantuan bersama tes L-8 (masa akses peserta web utama): pemanggilan POST /api/v1/enroll, pembuatan enrollment dengan keadaan
 * tertentu, dan pembacaan baris langsung dari database (tanpa model, jadi tidak memicu hook Eloquent).
 * Dipakai bersama BuildsLmsFixtures (makeUser, makeCourse, enroll).
 */
trait PostsWebEnroll
{
    private const WEB_KEY = 'kunci-web-l8';

    /** Sekarang yang dibekukan untuk semua tes L-8: 21 Des 2026 10.00. */
    private const WEB_NOW = '2026-12-21 10:00:00';

    /** Atur kunci API dan mode kirim email setelah respons (seperti ApiContractL3L4Test). */
    protected function configureWebEnroll(string|int|bool|null $accessDays): void
    {
        config([
            'services.lms.api_key' => self::WEB_KEY,
            'services.api_reset_mail.mode' => 'after_response',
            'services.lms.web_enroll_access_days' => $accessDays,
        ]);
    }

    protected function postWebEnroll(User|array $who, Course $course): TestResponse
    {
        $payload = $who instanceof User
            ? ['name' => $who->name, 'email' => $who->email, 'course_id' => $course->id]
            : ($who + ['course_id' => $course->id]);

        return $this->postJson('/api/v1/enroll', $payload, ['X-API-KEY' => self::WEB_KEY]);
    }

    /** Enrollment dengan status dan expires_at tertentu (null = tanpa batas), dibuat lewat query langsung. */
    protected function enrollmentState(User $user, Course $course, string $status, ?string $expiresAt): Enrollment
    {
        $enrollment = $this->enroll($user, $course, $status);

        DB::table('enrollments')->where('id', $enrollment->id)->update(['expires_at' => $expiresAt]);

        return $enrollment->fresh();
    }

    /** Baris mentah enrollments untuk satu peserta dan kursus (null bila belum ada). */
    protected function rawEnrollment(User|int $user, Course|int $course): ?object
    {
        return DB::table('enrollments')
            ->where('user_id', $user instanceof User ? $user->id : $user)
            ->where('course_id', $course instanceof Course ? $course->id : $course)
            ->first();
    }

    protected function enrollmentCount(Course|int $course): int
    {
        return DB::table('enrollments')->where('course_id', $course instanceof Course ? $course->id : $course)->count();
    }
}
