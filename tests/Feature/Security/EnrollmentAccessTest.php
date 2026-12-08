<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\ManualEnrollment;
use App\Livewire\Classroom\Show;
use App\Livewire\User\Dashboard;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Transaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Paket B3 (H5): enrollment 'cancelled' tidak punya akses, satu pintu pembuatan enrollment
 * (Enrollment::grant), dan kunci unik di database.
 */
class EnrollmentAccessTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private function fileLesson($course, string $type): Lesson
    {
        // Folder sama dengan folder unggahan asli (CourseCurriculum::saveLesson); endpoint menolak folder lain.
        $folder = $type === 'task' ? 'lesson_tasks' : 'lesson_documents';
        $lesson = $this->makeQuizLesson($course, 0, ['type' => $type, 'is_preview' => false, 'content' => "{$folder}/{$type}.pdf"]);
        Storage::disk('local')->put("{$folder}/{$type}.pdf", '%PDF-1.4 test');

        return $lesson;
    }

    // ------------------------------------------------------------------ Titik akses

    public function test_classroom_denies_cancelled_but_allows_active_and_completed(): void
    {
        $course = $this->makeCourse();

        foreach (['cancelled' => false, 'active' => true, 'completed' => true] as $status => $expected) {
            $student = $this->makeUser('student');
            $this->enroll($student, $course, $status);

            Livewire::actingAs($student)
                ->test(Show::class, ['course' => $course])
                ->assertSet('isEnrolled', $expected);
        }
    }

    public function test_lesson_document_requires_access_granting_status(): void
    {
        Storage::fake('local');
        $course = $this->makeCourse();
        $lesson = $this->fileLesson($course, 'document');

        $cancelled = $this->makeUser('student');
        $this->enroll($cancelled, $course, 'cancelled');
        $this->actingAs($cancelled)->get(route('lesson.document', $lesson))->assertForbidden();

        foreach (['active', 'completed'] as $status) {
            $student = $this->makeUser('student');
            $this->enroll($student, $course, $status);
            $this->actingAs($student)->get(route('lesson.document', $lesson))->assertOk();
        }
    }

    public function test_task_download_requires_access_granting_status(): void
    {
        Storage::fake('local');
        $course = $this->makeCourse();
        $lesson = $this->fileLesson($course, 'task');

        $cancelled = $this->makeUser('student');
        $this->enroll($cancelled, $course, 'cancelled');
        $this->actingAs($cancelled)->get(route('lesson.task.download', $lesson))->assertForbidden();

        foreach (['active', 'completed'] as $status) {
            $student = $this->makeUser('student');
            $this->enroll($student, $course, $status);
            $this->actingAs($student)->get(route('lesson.task.download', $lesson))->assertOk();
        }
    }

    public function test_dashboard_hides_cancelled_course_and_shows_active_and_completed(): void
    {
        $cancelledCourse = $this->makeCourse(null, ['title' => 'Kursus Dibatalkan XYZ']);
        $activeCourse = $this->makeCourse(null, ['title' => 'Kursus Aktif XYZ']);
        $doneCourse = $this->makeCourse(null, ['title' => 'Kursus Selesai XYZ']);

        $student = $this->makeUser('student');
        $this->enroll($student, $cancelledCourse, 'cancelled');
        $this->enroll($student, $activeCourse, 'active');
        $this->enroll($student, $doneCourse, 'completed');

        Livewire::actingAs($student)
            ->test(Dashboard::class)
            ->assertDontSee('Kursus Dibatalkan XYZ')
            ->assertSee('Kursus Aktif XYZ')
            ->assertSee('Kursus Selesai XYZ');
    }

    public function test_cancelled_student_can_rejoin_free_course_via_checkout(): void
    {
        $course = $this->makeCourse(null, ['price' => 0]);
        $student = $this->makeUser('student');
        $this->enroll($student, $course, 'cancelled');

        $this->actingAs($student)->get(route('checkout.show', $course->slug))
            ->assertRedirect(route('classroom.show', $course->slug));

        $this->assertSame('active', Enrollment::where('user_id', $student->id)->value('status'));
        $this->assertSame(1, Enrollment::where('user_id', $student->id)->count());
    }

    public function test_cancelled_student_is_sent_to_payment_not_bounced_to_classroom_for_paid_course(): void
    {
        $course = $this->makeCourse(null, ['price' => 150000]);
        $student = $this->makeUser('student');
        $this->enroll($student, $course, 'cancelled');
        $trx = Transaction::create([
            'user_id' => $student->id, 'course_id' => $course->id, 'code' => Transaction::generateCode('TRX'),
            'original_amount' => 150000, 'amount' => 150000, 'discount_amount' => 0, 'status' => 'pending',
            'snap_token' => 'tok-test',
        ]);

        // Pemilik enrollment active dilempar ke kelas; yang cancelled harus bisa membeli ulang.
        $this->actingAs($student)->get(route('checkout.show', $course->slug))
            ->assertRedirect(route('payment.show', $trx->code));
    }

    // ------------------------------------------------------------------ Enrollment::grant

    public function test_grant_twice_creates_single_row(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse();

        $first = Enrollment::grant($student->id, $course->id);
        $second = Enrollment::grant($student->id, $course->id);

        $this->assertTrue($first->wasRecentlyCreated);
        $this->assertFalse($second->wasRecentlyCreated);
        $this->assertFalse($second->wasChanged('status'));
        $this->assertSame(1, Enrollment::where('user_id', $student->id)->where('course_id', $course->id)->count());
        $this->assertSame('active', $first->status);
        $this->assertNotNull($first->enrolled_at);
    }

    public function test_grant_reactivates_cancelled_enrollment(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse();
        $this->enroll($student, $course, 'cancelled');

        $enrollment = Enrollment::grant($student->id, $course->id);

        $this->assertSame('active', $enrollment->status);
        $this->assertTrue($enrollment->wasChanged('status'));
        $this->assertSame(1, Enrollment::where('user_id', $student->id)->count());
    }

    public function test_grant_never_downgrades_completed(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse();
        $this->enroll($student, $course, 'completed');

        $enrollment = Enrollment::grant($student->id, $course->id);

        $this->assertSame('completed', $enrollment->fresh()->status);
        $this->assertFalse($enrollment->wasChanged('status'));
    }

    // ------------------------------------------------------------------ Kunci unik

    public function test_duplicate_enrollment_row_is_rejected_by_database(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse();
        $this->enroll($student, $course);

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('enrollments')->insert([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_duplicate_promo_usage_per_transaction_is_rejected_by_database(): void
    {
        $student = $this->makeUser('student');
        $course = $this->makeCourse();
        $promoId = DB::table('promo_codes')->insertGetId([
            'code' => 'UNIK1', 'slug' => 'unik1', 'name' => 'Unik', 'value' => 10, 'is_percentage' => true,
            'is_active' => true, 'used_count' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $trxId = DB::table('transactions')->insertGetId([
            'user_id' => $student->id, 'course_id' => $course->id, 'code' => 'TRX-UNIK', 'original_amount' => 1000,
            'amount' => 900, 'discount_amount' => 100, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = ['promo_code_id' => $promoId, 'transaction_id' => $trxId, 'user_id' => $student->id, 'discount_amount' => 100, 'used_at' => now()];
        DB::table('promo_code_usage')->insert($row);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('promo_code_usage')->insert($row);
    }

    // ------------------------------------------------------------------ ManualEnrollment

    public function test_manual_enrollment_reactivates_cancelled_and_still_rejects_active(): void
    {
        Notification::fake();
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();

        $cancelled = $this->makeUser('student');
        $this->enroll($cancelled, $course, 'cancelled');

        Livewire::actingAs($admin)
            ->test(ManualEnrollment::class)
            ->set('selectedUserId', $cancelled->id)
            ->set('selectedCourseId', $course->id)
            ->set('reason', 'Pembayaran sudah dikonfirmasi')
            ->call('enroll')
            ->assertSee('diaktifkan kembali');

        $this->assertSame('active', Enrollment::where('user_id', $cancelled->id)->value('status'));
        $this->assertSame(1, Enrollment::where('user_id', $cancelled->id)->count());

        // Sudah active -> ditolak seperti sebelumnya
        $active = $this->makeUser('student');
        $this->enroll($active, $course, 'active');

        Livewire::actingAs($admin)
            ->test(ManualEnrollment::class)
            ->set('selectedUserId', $active->id)
            ->set('selectedCourseId', $course->id)
            ->set('reason', 'Coba lagi')
            ->call('enroll')
            ->assertSee('sudah terdaftar');

        $this->assertSame(1, Enrollment::where('user_id', $active->id)->count());
    }

    public function test_course_page_offers_purchase_not_classroom_link_to_cancelled_student(): void
    {
        $course = $this->makeCourse(null, ['price' => 150000, 'title' => 'Kursus Beli Ulang']);

        $cancelled = $this->makeUser('student');
        $this->enroll($cancelled, $course, 'cancelled');
        $this->actingAs($cancelled)->get(route('courses.show', $course->slug))
            ->assertSee('Beli Sekarang')
            ->assertDontSee('Lanjutkan Belajar');

        $active = $this->makeUser('student');
        $this->enroll($active, $course, 'active');
        $this->actingAs($active)->get(route('courses.show', $course->slug))
            ->assertSee('Lanjutkan Belajar');
    }

    public function test_manual_enrollment_course_picker_lists_cancelled_but_hides_active(): void
    {
        $admin = $this->makeUser('admin');
        $student = $this->makeUser('student');
        $cancelledCourse = $this->makeCourse(null, ['title' => 'Kursus Picker Batal']);
        $activeCourse = $this->makeCourse(null, ['title' => 'Kursus Picker Aktif']);
        $this->enroll($student, $cancelledCourse, 'cancelled');
        $this->enroll($student, $activeCourse, 'active');

        $component = Livewire::actingAs($admin)
            ->test(ManualEnrollment::class)
            ->set('selectedUserId', $student->id)
            ->set('showCourseDropdown', true)
            ->set('searchCourse', 'Kursus Picker');

        // Tabel pendaftaran di halaman yang sama memuat semua judul, jadi periksa data dropdown-nya.
        $titles = $component->viewData('courseResults')->pluck('title')->all();
        $this->assertContains('Kursus Picker Batal', $titles);
        $this->assertNotContains('Kursus Picker Aktif', $titles);
    }
}
