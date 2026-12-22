<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Defer\DeferredCallbackCollection;
use App\Models\Category;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\PostTest;
use App\Models\PostTestOption;
use App\Models\PostTestQuestion;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fixture minimal untuk tes keamanan C1-C3 (factory untuk Enrollment, PostTest, Question, dll. belum ada).
 */
trait BuildsLmsFixtures
{
    protected function seedRoles(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['admin', 'instructor', 'student'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    protected function makeUser(string $role): User
    {
        $this->seedRoles();
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** Tahan callback defer() agar bisa diperiksa SEBELUM dijalankan (tes HTTP biasanya langsung menjalankannya saat terminate). */
    protected function holdDeferred(): object
    {
        $held = new class extends DeferredCallbackCollection
        {
            public array $held = [];

            public function offsetSet(mixed $offset, mixed $value): void
            {
                $this->held[] = $value;
            }
        };
        $this->swap(DeferredCallbackCollection::class, $held);

        return $held;
    }

    protected function makeCourse(?User $instructor = null, array $attributes = []): Course
    {
        $instructor ??= $this->makeUser('instructor');

        return Course::factory()->create(array_merge([
            'category_id' => Category::factory()->create()->id,
            'instructor_id' => $instructor->id,
            'status' => 'published',
            'submission_enabled' => true,
        ], $attributes));
    }

    protected function enroll(User $user, Course $course, string $status = 'active'): Enrollment
    {
        return Enrollment::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'enrolled_at' => now(),
            'status' => $status,
        ]);
    }

    // ---------------------------------------------------------------- Post/Pre-Test

    /**
     * Buat Post/Pre-Test dengan $questionCount soal; opsi pertama selalu benar.
     * Tiap soal punya 3 opsi: [benar, salah, salah].
     */
    protected function makeTest(Course $course, string $type = 'post_test', int $questionCount = 2, array $attributes = []): PostTest
    {
        $test = PostTest::create(array_merge([
            'course_id' => $course->id,
            'type' => $type,
            'title' => $type === 'pre_test' ? 'Pre-Test' : 'Post-Test',
            'duration_minutes' => null,
            'allow_retry' => true,
            'passing_score' => 60,
            'shuffle_questions' => false,
            'shuffle_options' => false,
            'is_active' => true,
        ], $attributes));

        for ($i = 1; $i <= $questionCount; $i++) {
            $q = PostTestQuestion::create([
                'post_test_id' => $test->id,
                'question_text' => "Soal {$i}",
                'order' => $i,
                'point' => 1,
            ]);
            foreach ([true, false, false] as $n => $correct) {
                PostTestOption::create([
                    'post_test_question_id' => $q->id,
                    'option_text' => "Opsi {$n}",
                    'is_correct' => $correct,
                    'order' => $n + 1,
                ]);
            }
        }

        return $test->fresh();
    }

    protected function correctOptionId(PostTestQuestion $q): int
    {
        return $q->options()->where('is_correct', true)->value('id');
    }

    protected function wrongOptionId(PostTestQuestion $q): int
    {
        return $q->options()->where('is_correct', false)->value('id');
    }

    // ---------------------------------------------------------------- Kuis lesson

    /**
     * Buat lesson kuis dengan $questionCount soal; opsi pertama selalu benar.
     */
    protected function makeQuizLesson(Course $course, int $questionCount = 2, array $attributes = []): Lesson
    {
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        $lesson = Lesson::factory()->create(array_merge([
            'module_id' => $module->id,
            'type' => 'quiz',
            'passing_score' => 70,
            'quiz_retry_policy' => 'unlimited',
            'quiz_max_attempts' => null,
            'quiz_time_limit' => null,
            'quiz_complete_on' => 'pass',
            'quiz_shuffle_questions' => false,
            'quiz_show_answers' => 'show',
        ], $attributes));

        for ($i = 1; $i <= $questionCount; $i++) {
            $q = Question::create([
                'lesson_id' => $lesson->id,
                'question_text' => "Soal kuis {$i}",
                'order' => $i,
            ]);
            foreach ([true, false, false] as $n => $correct) {
                QuestionOption::create([
                    'question_id' => $q->id,
                    'option_text' => "Opsi {$n}",
                    'is_correct' => $correct,
                    'order' => $n + 1,
                ]);
            }
        }

        return $lesson->fresh();
    }

    protected function quizCorrectOptionId(Question $q): int
    {
        return $q->options()->where('is_correct', true)->value('id');
    }

    protected function quizWrongOptionId(Question $q): int
    {
        return $q->options()->where('is_correct', false)->value('id');
    }
}
