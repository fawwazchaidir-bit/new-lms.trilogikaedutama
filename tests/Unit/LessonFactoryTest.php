<?php

namespace Tests\Unit;

use App\Models\Lesson;
use Tests\TestCase;

/**
 * is_preview acak (dulu boolean(10)) membuat tes akses non-peserta gagal sesekali: lesson pratinjau terbuka tanpa
 * pendaftaran. Default factory harus deterministik; tes yang butuh pratinjau memakai state preview().
 */
class LessonFactoryTest extends TestCase
{
    public function test_default_lesson_is_never_a_preview(): void
    {
        // module_id diisi agar make() tidak membuat CourseModule/Course ke database. Dengan factory lama
        // (peluang 10%) peluang lolosnya 300 sampel tanpa satu pun pratinjau hanya sekitar 1,8e-14.
        $lessons = Lesson::factory()->count(300)->make(['module_id' => 1]);

        $this->assertCount(300, $lessons);
        $this->assertCount(0, $lessons->filter(fn (Lesson $l) => $l->is_preview));
    }

    public function test_preview_state_makes_a_preview_lesson(): void
    {
        $lessons = Lesson::factory()->preview()->count(20)->make(['module_id' => 1]);

        $this->assertCount(20, $lessons->filter(fn (Lesson $l) => $l->is_preview === true));
    }
}
