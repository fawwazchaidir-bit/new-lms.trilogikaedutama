<?php

namespace Tests\Feature;

use App\Livewire\Classroom\Show;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\PostTestAttempt;
use App\Models\User;
use App\Services\GradingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Livewire\Features\SupportTesting\Testable;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Modal kelulusan di kelas (Classroom\Show) harus tampil saat peserta menyelesaikan kursus.
 *
 * Bug yang dikunci: view memakai $recommendedCourses, tetapi komponen Show tidak punya data itu (hanya
 * Course\Completion yang punya). Begitu checkCourseCompletion() menerbitkan sertifikat dan membuka modal,
 * render melempar ViewException "Undefined variable $recommendedCourses".
 */
class ClassroomCompletionModalTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    /** @return array{0: Course, 1: User, 2: string} kursus (2 lesson, semuanya selesai, Post-Test lulus 90), peserta terdaftar, slug lesson. */
    private function completedCourse(): array
    {
        $course = $this->makeCourse(null, ['title' => 'Kursus Selesai Uji']);
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $lessons = [
            Lesson::factory()->create(['module_id' => $module->id, 'type' => 'text', 'content' => '<p>A</p>', 'slug' => 'lesson-a', 'order' => 1]),
            Lesson::factory()->create(['module_id' => $module->id, 'type' => 'text', 'content' => '<p>B</p>', 'slug' => 'lesson-b', 'order' => 2]),
        ];

        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        foreach ($lessons as $lesson) {
            LessonProgress::create(['user_id' => $student->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => now()]);
        }

        // E12-1: nilai akhir dihitung ulang dari data penilaian sebelum sertifikat terbit, jadi CourseGrade lulus harus datang dari
        // Post-Test yang benar-benar lulus (tanpa kuis, nilai akhir = skor Post-Test), bukan baris yang disisipkan manual.
        $postTest = $this->makeTest($course, 'post_test', 2, ['passing_score' => 60]);
        PostTestAttempt::create(['user_id' => $student->id, 'post_test_id' => $postTest->id, 'score' => 90, 'passed' => true, 'started_at' => now(), 'completed_at' => now()]);
        app(GradingService::class)->updateCourseGrade($student->id, $course->id);

        return [$course, $student, 'lesson-b'];
    }

    private function openClassroom(Course $course, User $student, string $lessonSlug): Testable
    {
        return Livewire::actingAs($student)->test(Show::class, ['course' => $course, 'lesson' => $lessonSlug]);
    }

    /** Kursus lain yang bisa direkomendasikan (instruktur sama agar fixture ringan). */
    private function otherCourse(Course $like, string $title, array $attributes = []): Course
    {
        return $this->makeCourse(
            User::find($like->instructor_id),
            array_merge(['category_id' => $like->category_id, 'title' => $title, 'slug' => str($title)->slug()->toString()], $attributes)
        );
    }

    public function test_completing_the_course_opens_the_certificate_modal_without_error(): void
    {
        [$course, $student, $slug] = $this->completedCourse();

        $component = $this->openClassroom($course, $student, $slug)
            ->assertSet('showCompletionModal', false)
            ->call('checkCourseCompletion')
            ->assertHasNoErrors()
            ->assertSet('showCompletionModal', true);

        $certificate = Certificate::where('user_id', $student->id)->where('course_id', $course->id)->first();
        $this->assertNotNull($certificate, 'Sertifikat harus diterbitkan.');
        $this->assertSame($certificate->uuid, $component->get('certificateData')['uuid']);

        $component->assertSee('Selamat!')->assertSee('Kursus Selesai Uji');
    }

    public function test_modal_recommends_published_same_category_courses_the_student_is_not_enrolled_in(): void
    {
        [$course, $student, $slug] = $this->completedCourse();
        $this->otherCourse($course, 'Rekomendasi Alfa');
        $this->otherCourse($course, 'Rekomendasi Beta');
        $this->otherCourse($course, 'Rekomendasi Draf', ['status' => 'draft']);
        $enrolled = $this->otherCourse($course, 'Rekomendasi Sudah Diikuti');
        $this->enroll($student, $enrolled);

        $this->openClassroom($course, $student, $slug)
            ->call('checkCourseCompletion')
            ->assertSet('showCompletionModal', true)
            ->assertSee('Lanjutkan Belajar')
            ->assertSee('Rekomendasi Alfa')
            ->assertSee('Rekomendasi Beta')
            ->assertDontSee('Rekomendasi Draf')
            ->assertDontSee('Rekomendasi Sudah Diikuti');
    }

    public function test_modal_fills_recommendations_with_the_most_popular_courses_of_other_categories(): void
    {
        [$course, $student, $slug] = $this->completedCourse();
        $this->otherCourse($course, 'Sekategori Alfa');

        // Kategori lain; jumlah peserta: Populer Satu 3, Populer Dua 2, Populer Tiga 1, Populer Nol 0.
        $otherCategory = Category::factory()->create();
        $popular = [
            'Populer Satu' => 3,
            'Populer Dua' => 2,
            'Populer Tiga' => 1,
            'Populer Nol' => 0,
        ];
        $fans = User::factory()->count(3)->create();
        foreach ($popular as $title => $enrollments) {
            $candidate = $this->otherCourse($course, $title, ['category_id' => $otherCategory->id]);
            foreach ($fans->take($enrollments) as $fan) {
                $this->enroll($fan, $candidate);
            }
        }

        // 1 sekategori + 2 terpopuler = 3 rekomendasi.
        $this->openClassroom($course, $student, $slug)
            ->call('checkCourseCompletion')
            ->assertSee('Sekategori Alfa')
            ->assertSee('Populer Satu')
            ->assertSee('Populer Dua')
            ->assertDontSee('Populer Tiga')
            ->assertDontSee('Populer Nol');
    }

    public function test_modal_without_any_recommendation_still_opens_and_hides_the_block(): void
    {
        [$course, $student, $slug] = $this->completedCourse();

        $this->openClassroom($course, $student, $slug)
            ->call('checkCourseCompletion')
            ->assertHasNoErrors()
            ->assertSet('showCompletionModal', true)
            ->assertSee('Selamat!')
            ->assertDontSee('Lanjutkan Belajar');
    }

    public function test_modal_is_not_opened_and_no_certificate_issued_while_the_course_is_incomplete(): void
    {
        [$course, $student] = $this->completedCourse();
        LessonProgress::where('user_id', $student->id)->whereHas('lesson', fn ($q) => $q->where('slug', 'lesson-b'))->delete();

        // Belajar berurutan: lesson-a (urutan pertama) selalu terbuka, lesson-b yang belum selesai.
        $this->openClassroom($course, $student, 'lesson-a')
            ->call('checkCourseCompletion')
            ->assertHasNoErrors()
            ->assertSet('showCompletionModal', false)
            ->assertDontSee('Selamat!');

        $this->assertSame(0, Certificate::where('user_id', $student->id)->count());
    }

    /**
     * Bug yang dikunci: komponen mengisi $certificateData dengan key code/uuid/issued_at/download_url, tetapi view membaca
     * certificate_code/validation_url, sehingga modal menampilkan nomor "N/A" dan tombol "Lihat Sertifikat" tidak pernah muncul.
     */
    public function test_modal_shows_the_issued_certificate_code_and_a_link_to_the_certificate(): void
    {
        [$course, $student, $slug] = $this->completedCourse();

        $component = $this->openClassroom($course, $student, $slug)
            ->call('checkCourseCompletion')
            ->assertHasNoErrors()
            ->assertSet('showCompletionModal', true);

        $certificate = Certificate::where('user_id', $student->id)->where('course_id', $course->id)->firstOrFail();
        $this->assertNotEmpty($certificate->certificate_code);

        $component
            ->assertSee($certificate->certificate_code)
            ->assertDontSee('N/A')
            ->assertSee('Lihat Sertifikat')
            ->assertSee('href="' . route('certificate.show', $certificate->uuid) . '"', false);
    }
}
