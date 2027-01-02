<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Classroom\Show;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket C7: lesson video hanya menerima tautan YouTube; halaman kelas hanya menyematkan iframe youtube-nocookie.
 */
class YoutubeLessonTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    private const ID = 'dQw4w9WgXcQ';

    private function adminCurriculum(): array
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        return [$admin, $course, $module];
    }

    private function newVideoForm($component, int $moduleId, string $url, string $title = 'Video Uji')
    {
        return $component
            ->call('openLessonModal', $moduleId)
            ->set('lessonTitle', $title)
            ->set('lessonType', 'video')
            ->set('lessonVideoSource', 'url')
            ->set('lessonContent', $url);
    }

    private function videoLesson(string $content, string $slug = 'video-uji'): array
    {
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $lesson = Lesson::factory()->create([
            'module_id' => $module->id,
            'type' => 'video',
            'order' => 1,
            'title' => 'Video Uji',
            'slug' => $slug,
            'content' => $content,
            // Tes akses memeriksa penolakan untuk non-peserta; pratinjau (is_preview) tidak boleh ikut campur.
            'is_preview' => false,
        ]);

        return [$course, $lesson];
    }

    // ---------------------------------------------------------------- Simpan (CourseCurriculum)

    public static function acceptedUrls(): array
    {
        $id = self::ID;

        return [
            'watch' => ["https://www.youtube.com/watch?v={$id}"],
            'youtu.be + si' => ["https://youtu.be/{$id}?si=abcDEF123"],
            'watch + list + t' => ["https://www.youtube.com/watch?v={$id}&list=PLabc123&t=10s"],
            'embed' => ["https://www.youtube.com/embed/{$id}"],
            'shorts' => ["https://www.youtube.com/shorts/{$id}"],
            'nocookie' => ["https://www.youtube-nocookie.com/embed/{$id}"],
            'mobile' => ["https://m.youtube.com/watch?v={$id}"],
            'dengan spasi di tepi' => ["  https://youtu.be/{$id}  "],
        ];
    }

    #[DataProvider('acceptedUrls')]
    public function test_valid_youtube_url_is_stored_in_canonical_form(string $url): void
    {
        [$admin, $course, $module] = $this->adminCurriculum();

        $component = Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course]);
        $this->newVideoForm($component, $module->id, $url)
            ->call('saveLesson')
            ->assertHasNoErrors();

        $this->assertSame(
            'https://www.youtube.com/watch?v='.self::ID,
            Lesson::where('title', 'Video Uji')->firstOrFail()->content
        );
    }

    public static function rejectedUrls(): array
    {
        return [
            'vimeo' => ['https://vimeo.com/123456789'],
            'host lain' => ['https://contoh.test/video.mp4'],
            'youtube di query host lain' => ['https://evil.test/?u=youtube.com/watch?v=AAAAAAAAAAA'],
            'subdomain palsu' => ['https://youtube.com.evil.test/watch?v=AAAAAAAAAAA'],
            'userinfo' => ['https://youtube.com@evil.test/watch?v=AAAAAAAAAAA'],
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html,<script>alert(1)</script>'],
            'id kependekan' => ['https://www.youtube.com/watch?v=abc'],
            'hanya playlist' => ['https://www.youtube.com/playlist?list=PLabc123'],
            'path unggahan' => ['lesson_videos/video.mp4'],
        ];
    }

    #[DataProvider('rejectedUrls')]
    public function test_non_youtube_url_is_rejected_with_validation_message(string $url): void
    {
        [$admin, $course, $module] = $this->adminCurriculum();

        $component = Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course]);
        $this->newVideoForm($component, $module->id, $url, 'Video Ditolak')
            ->call('saveLesson')
            ->assertHasErrors(['lessonContent']);

        $this->assertDatabaseMissing('lessons', ['title' => 'Video Ditolak']);
    }

    public function test_empty_url_is_rejected(): void
    {
        [$admin, $course, $module] = $this->adminCurriculum();

        $component = Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course]);
        $this->newVideoForm($component, $module->id, '', 'Video Kosong')
            ->call('saveLesson')
            ->assertHasErrors(['lessonContent' => 'required']);

        $this->assertDatabaseMissing('lessons', ['title' => 'Video Kosong']);
    }

    public function test_editing_a_lesson_cannot_swap_in_a_foreign_url(): void
    {
        [$admin, $course, $module] = $this->adminCurriculum();
        $lesson = Lesson::factory()->create([
            'module_id' => $module->id,
            'type' => 'video',
            'order' => 1,
            'title' => 'Video Lama',
            'slug' => 'video-lama',
            'content' => 'https://www.youtube.com/watch?v='.self::ID,
        ]);

        Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course])
            ->call('openLessonModal', $module->id, $lesson->id)
            ->set('lessonContent', 'https://evil.test/embed/AAAAAAAAAAA')
            ->call('saveLesson')
            ->assertHasErrors(['lessonContent']);

        $this->assertSame('https://www.youtube.com/watch?v='.self::ID, $lesson->fresh()->content);
    }

    public function test_editing_a_legacy_non_youtube_lesson_requires_a_youtube_url(): void
    {
        [$admin, $course, $module] = $this->adminCurriculum();
        $lesson = Lesson::factory()->create([
            'module_id' => $module->id,
            'type' => 'video',
            'order' => 1,
            'title' => 'Video Vimeo Lama',
            'slug' => 'video-vimeo-lama',
            'content' => 'https://vimeo.com/123456789',
        ]);

        $component = Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course])
            ->call('openLessonModal', $module->id, $lesson->id)
            ->set('lessonTitle', 'Judul Diubah')
            ->call('saveLesson')
            ->assertHasErrors(['lessonContent']);

        // Data lama tidak diubah otomatis; instruktur harus menggantinya dengan tautan YouTube.
        $this->assertSame('https://vimeo.com/123456789', $lesson->fresh()->content);
        $this->assertSame('Video Vimeo Lama', $lesson->fresh()->title);

        $component->set('lessonContent', 'https://youtu.be/'.self::ID)
            ->call('saveLesson')
            ->assertHasNoErrors();

        $this->assertSame('https://www.youtube.com/watch?v='.self::ID, $lesson->fresh()->content);
        $this->assertSame('Judul Diubah', $lesson->fresh()->title);
    }

    public function test_switching_source_to_upload_does_not_smuggle_a_url_into_content(): void
    {
        [$admin, $course, $module] = $this->adminCurriculum();

        // Sumber "upload" tanpa berkas untuk lesson baru: wajib berkas, `lessonContent` diabaikan.
        $component = Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course]);
        $this->newVideoForm($component, $module->id, 'https://evil.test/x.mp4', 'Video Selundup')
            ->set('lessonVideoSource', 'upload')
            ->call('saveLesson')
            ->assertHasErrors(['lessonFile']);

        $this->assertDatabaseMissing('lessons', ['title' => 'Video Selundup']);
    }

    public function test_switching_a_youtube_lesson_to_upload_without_file_is_rejected(): void
    {
        [$admin, $course, $module] = $this->adminCurriculum();
        $lesson = Lesson::factory()->create([
            'module_id' => $module->id,
            'type' => 'video',
            'order' => 1,
            'title' => 'Video YouTube',
            'slug' => 'video-youtube',
            'content' => 'https://www.youtube.com/watch?v='.self::ID,
        ]);

        Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course])
            ->call('openLessonModal', $module->id, $lesson->id)
            ->set('lessonVideoSource', 'upload')
            ->call('saveLesson')
            ->assertHasErrors(['lessonFile']);

        $this->assertSame('https://www.youtube.com/watch?v='.self::ID, $lesson->fresh()->content);
    }

    public function test_uploaded_video_flow_is_unchanged(): void
    {
        Storage::fake('public');
        [$admin, $course, $module] = $this->adminCurriculum();

        $component = Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course]);
        $this->newVideoForm($component, $module->id, '', 'Video Unggahan')
            ->set('lessonVideoSource', 'upload')
            ->set('lessonFile', UploadedFile::fake()->create('materi.mp4', 100, 'video/mp4'))
            ->call('saveLesson')
            ->assertHasNoErrors();

        $content = Lesson::where('title', 'Video Unggahan')->firstOrFail()->content;
        $this->assertStringStartsWith('lesson_videos/', $content);
        Storage::disk('public')->assertExists($content);
    }

    // ---------------------------------------------------------------- Render (halaman kelas)

    public function test_enrolled_student_sees_nocookie_embed_and_not_the_raw_url(): void
    {
        [$course, $lesson] = $this->videoLesson('https://youtu.be/'.self::ID.'?si=abcDEF123&t=10s');
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $html = Livewire::actingAs($student)
            ->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug])
            ->assertSuccessful()
            ->html();

        $this->assertStringContainsString('src="https://www.youtube-nocookie.com/embed/'.self::ID.'?enablejsapi=1', $html);
        $this->assertStringContainsString('id="youtube-player"', $html);
        $this->assertStringContainsString('referrerpolicy="strict-origin-when-cross-origin"', $html);
        $this->assertStringNotContainsString('youtu.be/', $html);
        $this->assertStringNotContainsString('si=abcDEF123', $html);
        $this->assertStringNotContainsString('www.youtube.com/embed', $html);
        $this->assertStringNotContainsString('autoplay', $html);
        $this->assertStringNotContainsString('sandbox=', $html);
        $this->assertStringContainsString('lessonVideo({ videoId: \''.self::ID.'\' })', $html);
    }

    public function test_embed_origin_follows_the_host_the_student_actually_uses(): void
    {
        [$course, $lesson] = $this->videoLesson('https://www.youtube.com/watch?v='.self::ID);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        // APP_URL sengaja berbeda dari host yang dibuka (www vs tanpa www, http vs https).
        config(['app.url' => 'http://contoh-lain.test']);

        $response = $this->actingAs($student)
            ->get('https://www.lms-uji.test/courses/'.$course->slug.'/learn/'.$lesson->slug);

        $response->assertOk();
        $response->assertSee('origin=https%3A%2F%2Fwww.lms-uji.test', false);
        $response->assertDontSee('contoh-lain.test', false);
    }

    public static function legacyContents(): array
    {
        return [
            'vimeo' => ['https://vimeo.com/123456789'],
            'host lain' => ['https://contoh.test/video.mp4'],
            'youtube di query host lain' => ['https://evil.test/?u=youtube.com/watch?v=AAAAAAAAAAA'],
            'subdomain palsu' => ['https://youtube.com.evil.test/watch?v=AAAAAAAAAAA'],
            'userinfo' => ['https://youtube.com@evil.test/watch?v=AAAAAAAAAAA'],
        ];
    }

    #[DataProvider('legacyContents')]
    public function test_legacy_non_youtube_lesson_renders_placeholder_without_iframe(string $content): void
    {
        [$course, $lesson] = $this->videoLesson($content);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $html = Livewire::actingAs($student)
            ->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug])
            ->assertSuccessful()
            ->assertSee('Video belum dapat ditampilkan. Silakan hubungi instruktur.')
            ->html();

        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('evil.test', $html);
        $this->assertStringNotContainsString('vimeo.com', $html);
        $this->assertStringNotContainsString('contoh.test', $html);
        // Tidak ada pemantau YouTube untuk video yang tidak disematkan. Komponen Alpine lessonVideo hanya dimuat pada
        // lesson YouTube (resources/js/lesson-video.js lewat @push), jadi memanggilnya di sini menghasilkan
        // "lessonVideo is not defined" dan tombol "Tandai Selesai" kosong. Perilaku benar: tombol aktif tanpa komponen itu
        // (lihat juga MarkCompleteButtonTest).
        $this->assertStringNotContainsString('lessonVideo(', $html);
        $this->assertStringContainsString('Tandai Selesai', $html);
    }

    public function test_uploaded_mp4_lesson_still_renders_a_video_tag(): void
    {
        [$course, $lesson] = $this->videoLesson('lesson_videos/materi.mp4');
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $html = Livewire::actingAs($student)
            ->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug])
            ->assertSuccessful()
            ->html();

        $this->assertStringContainsString('<video controls', $html);
        $this->assertStringContainsString('lesson_videos/materi.mp4', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('Video belum dapat ditampilkan', $html);
    }

    public function test_student_without_enrollment_cannot_open_the_video_lesson(): void
    {
        [$course, $lesson] = $this->videoLesson('https://www.youtube.com/watch?v='.self::ID);
        $outsider = $this->makeUser('student');

        $response = $this->actingAs($outsider)->get(route('classroom.show', [$course->slug, $lesson->slug]));

        $this->assertNotSame(200, $response->getStatusCode());
        $this->assertStringNotContainsString(self::ID, (string) $response->getContent());
    }
}
