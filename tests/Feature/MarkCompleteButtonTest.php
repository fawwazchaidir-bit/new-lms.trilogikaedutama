<?php

namespace Tests\Feature;

use App\Livewire\Classroom\Show;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Tombol "Mark Complete" harus tampil dan aktif pada semua tipe lesson non-quiz/non-tugas.
 *
 * Akar masalah yang dikunci di sini: komponen Alpine `lessonVideo` hanya dimuat (resources/js/lesson-video.js lewat
 * @push('scripts')) pada lesson YouTube. Dulu tombol SELALU memakai x-data="lessonVideo(...)", sehingga pada lesson teks,
 * dokumen, video unggahan, dan video non-YouTube muncul "lessonVideo is not defined" / "canComplete is not defined" dan
 * labelnya kosong. Tes Livewire saja tidak melihat layout (script @vite), maka ada tes HTTP penuh untuk memeriksanya.
 */
class MarkCompleteButtonTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const ID = 'dQw4w9WgXcQ';

    // ---------------------------------------------------------------- Fixture

    /** Tipe lesson non-quiz/non-tugas yang TIDAK memakai pemantau YouTube. */
    public static function nonYoutubeLessons(): array
    {
        return [
            'teks' => ['text', '<p>Isi materi teks.</p>'],
            'dokumen' => ['document', 'lesson_documents/materi.pdf'],
            'mp4 unggahan' => ['video', 'lesson_videos/materi.mp4'],
            'video non-YouTube' => ['video', 'https://vimeo.com/123456789'],
        ];
    }

    /** @return array{0: Course, 1: Lesson, 2: User} kursus dengan satu lesson (urutan pertama, selalu terbuka) + siswa terdaftar. */
    private function lessonFor(string $type, string $content): array
    {
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $lesson = Lesson::factory()->create([
            'module_id' => $module->id,
            'type' => $type,
            'content' => $content,
            'title' => 'Lesson Uji',
            'slug' => 'lesson-uji',
            'order' => 1,
        ]);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        return [$course, $lesson, $student];
    }

    private function showHtml(Course $course, Lesson $lesson, User $student): string
    {
        return Livewire::actingAs($student)
            ->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug])
            ->assertSuccessful()
            ->html();
    }

    /** Teks awal label tombol (yang tampil sebelum/tanpa Alpine). */
    private function labelText(string $html): ?string
    {
        preg_match('/<span x-text="canComplete \? \'Mark Complete\' : \'Watch to Complete\'">\s*(.*?)\s*<\/span>/s', $html, $m);

        return $m[1] ?? null;
    }

    // ---------------------------------------------------------------- (a) Non-YouTube

    #[DataProvider('nonYoutubeLessons')]
    public function test_non_youtube_lessons_do_not_use_the_lesson_video_component(string $type, string $content): void
    {
        [$course, $lesson, $student] = $this->lessonFor($type, $content);

        $html = $this->showHtml($course, $lesson, $student);

        $this->assertStringNotContainsString('lessonVideo(', $html);
        $this->assertStringContainsString('x-data="{ canComplete: true }"', $html);
        $this->assertStringContainsString('Mark Complete', $html);
        $this->assertSame('Mark Complete', $this->labelText($html), 'Label awal dari server harus "Mark Complete", bukan kosong.');
        $this->assertStringContainsString('wire:click="toggleComplete"', $html);
    }

    #[DataProvider('nonYoutubeLessons')]
    public function test_completed_non_youtube_lesson_shows_completed_without_the_lesson_video_component(string $type, string $content): void
    {
        [$course, $lesson, $student] = $this->lessonFor($type, $content);
        LessonProgress::create(['user_id' => $student->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => now()]);

        $html = $this->showHtml($course, $lesson, $student);

        $this->assertStringNotContainsString('lessonVideo(', $html);
        $this->assertStringContainsString('Completed', $html);
    }

    // ---------------------------------------------------------------- (b) YouTube tidak berubah

    public function test_youtube_lesson_keeps_the_watch_gate_component(): void
    {
        [$course, $lesson, $student] = $this->lessonFor('video', 'https://youtu.be/'.self::ID.'?si=abc');

        $html = $this->showHtml($course, $lesson, $student);

        $this->assertStringContainsString('lessonVideo({ videoId: \''.self::ID.'\' })', $html);
        $this->assertStringNotContainsString('x-data="{ canComplete: true }"', $html);
        $this->assertStringContainsString('Watch to Complete', $html);
        // Keadaan awal = terkunci: teks awal dari server mengikuti komponen (canComplete=false sampai video selesai).
        $this->assertSame('Watch to Complete', $this->labelText($html));
        $this->assertStringContainsString(':disabled="!canComplete', $html);
    }

    // ---------------------------------------------------------------- (c) Komponen Alpine harus ikut dimuat

    /** Komponen Alpine bernama -> entri Vite yang mendaftarkannya. */
    private const COMPONENTS = [
        'lessonVideo(' => 'resources/js/lesson-video.js',
        'pdfViewer(' => 'resources/js/pdf-viewer.js',
    ];

    public static function everyLessonType(): array
    {
        return [
            'teks' => ['text', '<p>Isi materi teks.</p>', []],
            'dokumen' => ['document', 'lesson_documents/materi.pdf', ['pdfViewer(']],
            'mp4 unggahan' => ['video', 'lesson_videos/materi.mp4', []],
            'video non-YouTube' => ['video', 'https://vimeo.com/123456789', []],
            'video YouTube' => ['video', 'https://www.youtube.com/watch?v='.self::ID, ['lessonVideo(']],
        ];
    }

    /**
     * Lewat GET HTTP penuh (layout dirender, jadi @stack('scripts') ikut): setiap komponen Alpine yang dipanggil di HTML
     * wajib disertai script Vite pendaftarnya. Mencegah "X is not defined" terulang pada tipe lesson mana pun.
     *
     * @param  list<string>  $expectedComponents  komponen yang memang diharapkan dipakai tipe lesson ini
     */
    #[DataProvider('everyLessonType')]
    public function test_every_alpine_component_used_by_the_page_has_its_script_loaded(string $type, string $content, array $expectedComponents): void
    {
        [$course, $lesson, $student] = $this->lessonFor($type, $content);

        $html = $this->actingAs($student)
            ->get(route('classroom.show', [$course->slug, $lesson->slug]))
            ->assertOk()
            ->getContent();

        $used = [];
        foreach (self::COMPONENTS as $call => $entry) {
            if (str_contains($html, $call)) {
                $used[] = $call;
                $this->assertStringContainsString(
                    Vite::asset($entry),
                    $html,
                    "HTML memanggil {$call} tetapi script {$entry} tidak dimuat (x-data akan error 'is not defined')."
                );
            }
        }

        // Cegah tes kosong: tipe lesson ini harus memakai persis komponen yang diharapkan.
        $this->assertSame($expectedComponents, $used);
    }

    // ---------------------------------------------------------------- (d) Aksi server tidak berubah

    #[DataProvider('nonYoutubeLessons')]
    public function test_toggle_complete_still_records_and_clears_lesson_progress(string $type, string $content): void
    {
        [$course, $lesson, $student] = $this->lessonFor($type, $content);

        $component = Livewire::actingAs($student)->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug]);

        $component->call('toggleComplete');
        $this->assertDatabaseHas('lesson_progress', ['user_id' => $student->id, 'lesson_id' => $lesson->id, 'is_completed' => true]);

        // Setelah selesai, tombol menampilkan "Completed" dan klik berikutnya membatalkan (perilaku yang sudah ada).
        $this->assertStringContainsString('Completed', $component->html());
        $component->call('toggleComplete');
        $this->assertDatabaseMissing('lesson_progress', ['user_id' => $student->id, 'lesson_id' => $lesson->id]);
    }
}
