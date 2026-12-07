<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseCurriculum;
use App\Livewire\Admin\HelpCenter\ArticleManager;
use App\Livewire\Classroom\Show;
use App\Livewire\HelpCenter\Index;
use App\Models\CourseModule;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\Lesson;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket C6: HTML lesson `text` dan artikel Help Center dibersihkan saat render (data lama) dan saat simpan.
 */
class HtmlSanitizationTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    /** Muatan XSS dan fragmen yang tidak boleh lolos dalam bentuk apa pun. */
    public static function payloads(): array
    {
        return [
            'script' => ['<p>aman</p><script>alert(1)</script>', ['<script', 'alert(1)']],
            'img onerror' => ['<p>aman</p><img src=x onerror=alert(1)>', ['onerror', 'alert(1)']],
            'javascript href' => ['<p>aman</p><a href="javascript:alert(1)">klik</a>', ['javascript:']],
            'javascript href beda huruf' => ['<p>aman</p><a href=" JaVaScRiPt:alert(1)">klik</a>', ['javascript:']],
            'svg onload' => ['<p>aman</p><svg onload=alert(1)><circle r="1"/></svg>', ['<svg', 'onload', 'alert(1)']],
            'iframe' => ['<p>aman</p><iframe src="https://evil.test/x"></iframe>', ['<iframe', 'evil.test']],
            'style' => ['<p>aman</p><style>body{display:none}</style>', ['<style', 'display:none']],
            'data href' => ['<p>aman</p><a href="data:text/html,<script>alert(1)</script>">x</a>', ['data:text', '<script']],
            'data img' => ['<p>aman</p><img src="data:image/svg+xml;base64,PHN2Zz4=">', ['data:image']],
            'atribut on* pada elemen sah' => ['<p onclick="alert(1)" onmouseover="alert(2)">aman</p>', ['onclick', 'onmouseover', 'alert(']],
            'atribut style' => ['<p style="position:fixed;inset:0">aman</p>', ['position:fixed']],
            'form' => ['<p>aman</p><form action="https://evil.test"><input name="password"></form>', ['<form', '<input', 'evil.test']],
            'object/embed' => ['<p>aman</p><object data="x.swf"></object><embed src="x.swf">', ['<object', '<embed']],
        ];
    }

    #[DataProvider('payloads')]
    public function test_payload_is_neutralised_by_the_sanitizer(string $payload, array $forbidden): void
    {
        $clean = RichText::clean($payload);

        foreach ($forbidden as $fragment) {
            $this->assertStringNotContainsStringIgnoringCase($fragment, $clean, "Lolos: {$fragment}");
        }
    }

    public function test_legitimate_trix_output_is_preserved(): void
    {
        $html = '<h1>Judul</h1><div><!--block--><strong>tebal</strong> <em>miring</em> <del>coret</del><br></div>'
            .'<blockquote>kutipan</blockquote><pre>kode</pre><ul><li>satu</li></ul><ol><li>dua</li></ol>'
            .'<figure data-trix-attachment="{}"><img src="https://contoh.test/g.png" alt="gambar" width="100" class="rounded-xl shadow-md mb-6">'
            .'<figcaption class="attachment__caption">keterangan</figcaption></figure>'
            .'<a href="https://contoh.test/materi">tautan</a> <a href="/courses/x">relatif</a> <a href="mailto:a@contoh.test">surel</a>';

        $clean = RichText::clean($html);

        foreach ([
            '<h1>Judul</h1>', '<strong>tebal</strong>', '<em>miring</em>', '<del>coret</del>', '<blockquote>kutipan</blockquote>',
            '<pre>kode</pre>', '<li>satu</li>', '<li>dua</li>', '<figcaption>keterangan</figcaption>',
            'href="https://contoh.test/materi"', 'href="/courses/x"', 'href="mailto:a&#64;contoh.test"',
            'src="https://contoh.test/g.png"', 'alt="gambar"', 'width="100"',
        ] as $expected) {
            $this->assertStringContainsString($expected, $clean);
        }

        // class pada img dipertahankan (CourseCurriculum menyisipkan gambar dengan kelas Tailwind).
        $this->assertStringContainsString('class="rounded-xl shadow-md mb-6"', $clean);
    }

    public function test_links_always_get_rel_noopener_noreferrer(): void
    {
        $clean = RichText::clean('<a href="https://contoh.test" target="_blank" rel="opener">a</a><a href="/x">b</a>');

        $this->assertSame(2, substr_count($clean, 'rel="noopener noreferrer"'));
        $this->assertStringNotContainsString('rel="opener"', $clean);
        $this->assertStringContainsString('target="_blank"', $clean);
    }

    public function test_long_content_is_not_truncated(): void
    {
        // Bawaan Symfony memotong input diam-diam di 20.000 byte.
        $html = str_repeat('<p>baris materi</p>', 5000).'<p>PENUTUP</p>';

        $this->assertStringContainsString('<p>PENUTUP</p>', RichText::clean($html));
    }

    public function test_null_and_blank_input(): void
    {
        $this->assertSame('', RichText::clean(null));
        $this->assertSame('', RichText::clean("  \n "));
        $this->assertTrue(RichText::isBlank(''));
        $this->assertTrue(RichText::isBlank('<div><br></div>'));
        $this->assertTrue(RichText::isBlank('<p>&nbsp;</p>'));
        $this->assertFalse(RichText::isBlank('<p>isi</p>'));
        $this->assertFalse(RichText::isBlank('<figure><img src="/a.png"></figure>'));
    }

    // ---------------------------------------------------------------- Render (data lama di database)

    public function test_classroom_renders_stored_text_lesson_sanitised(): void
    {
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $lesson = Lesson::factory()->create([
            'module_id' => $module->id,
            'type' => 'text',
            'order' => 1,
            'title' => 'Materi Teks',
            'slug' => 'materi-teks',
            // Data lama: ditulis langsung ke DB tanpa melewati sanitasi saat simpan.
            'content' => '<h1>Judul Sah</h1><p><strong>Tebal sah</strong></p>'
                .'<script>window.xss1=1</script><img src=x onerror="window.xss2=1">'
                .'<a href="javascript:window.xss3=1">jahat</a><iframe src="https://evil.test"></iframe>'
                .'<a href="https://contoh.test/ok" target="_blank">tautan sah</a>',
        ]);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        Livewire::actingAs($student)
            ->test(Show::class, ['course' => $course, 'lesson' => $lesson->slug])
            ->assertSeeHtml('<h1>Judul Sah</h1>')
            ->assertSeeHtml('<strong>Tebal sah</strong>')
            ->assertSeeHtml('href="https://contoh.test/ok"')
            ->assertSeeHtml('rel="noopener noreferrer"')
            ->assertDontSeeHtml('window.xss1')
            ->assertDontSeeHtml('onerror')
            ->assertDontSeeHtml('javascript:')
            ->assertDontSeeHtml('<iframe src="https://evil.test"');
    }

    public function test_help_center_renders_stored_article_sanitised(): void
    {
        $category = HelpCategory::create(['name' => 'Umum', 'slug' => 'umum', 'order' => 1, 'is_admin_only' => false]);
        HelpArticle::create([
            'category_id' => $category->id,
            'title' => 'Cara Belajar',
            'slug' => 'cara-belajar',
            'is_published' => true,
            'content' => '<h2>Langkah Sah</h2><ul><li>satu</li></ul><img src="https://contoh.test/a.png" class="rounded-xl">'
                .'<script>window.xss1=1</script><img src=x onerror="window.xss2=1"><a href="javascript:window.xss3=1">jahat</a>'
                .'<svg onload="window.xss4=1"></svg>',
        ]);

        Livewire::test(Index::class)
            ->assertSeeHtml('<h2>Langkah Sah</h2>')
            ->assertSeeHtml('<li>satu</li>')
            ->assertSeeHtml('src="https://contoh.test/a.png"')
            ->assertDontSeeHtml('window.xss1')
            ->assertDontSeeHtml('onerror')
            ->assertDontSeeHtml('javascript:')
            ->assertDontSeeHtml('onload');
    }

    // ---------------------------------------------------------------- Simpan

    public function test_saving_a_text_lesson_stores_sanitised_html(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course])
            ->call('openLessonModal', $module->id)
            ->set('lessonTitle', 'Materi Aman')
            ->set('lessonType', 'text')
            ->set('lessonContent', '<h1>Judul</h1><p>Isi materi yang cukup panjang.</p><img src=x onerror=alert(1)><script>alert(2)</script>')
            ->call('saveLesson')
            ->assertHasNoErrors();

        $lesson = Lesson::where('title', 'Materi Aman')->firstOrFail();

        $this->assertStringContainsString('<h1>Judul</h1>', $lesson->content);
        $this->assertStringContainsString('Isi materi yang cukup panjang.', $lesson->content);
        $this->assertStringNotContainsString('onerror', $lesson->content);
        $this->assertStringNotContainsString('<script', $lesson->content);
        $this->assertStringNotContainsString('alert(', $lesson->content);
    }

    public function test_saving_a_text_lesson_that_is_only_scripts_is_rejected(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);

        Livewire::actingAs($admin)->test(CourseCurriculum::class, ['course' => $course])
            ->call('openLessonModal', $module->id)
            ->set('lessonTitle', 'Hanya Skrip')
            ->set('lessonType', 'text')
            ->set('lessonContent', '<script>alert("isi skrip yang panjang")</script>')
            ->call('saveLesson')
            ->assertHasErrors(['lessonContent']);

        $this->assertDatabaseMissing('lessons', ['title' => 'Hanya Skrip']);
    }

    public function test_saving_a_help_article_stores_sanitised_html(): void
    {
        $admin = $this->makeUser('admin');
        $category = HelpCategory::create(['name' => 'Umum', 'slug' => 'umum', 'order' => 1, 'is_admin_only' => false]);

        Livewire::actingAs($admin)->test(ArticleManager::class)
            ->set('title', 'Artikel Aman')
            ->set('slug', 'artikel-aman')
            ->set('category_id', $category->id)
            ->set('content', '<h2>Sub</h2><p>Isi.</p><a href="javascript:alert(1)">x</a><iframe src="https://evil.test"></iframe>')
            ->call('store')
            ->assertHasNoErrors();

        $article = HelpArticle::where('slug', 'artikel-aman')->firstOrFail();

        $this->assertStringContainsString('<h2>Sub</h2>', $article->content);
        $this->assertStringNotContainsString('javascript:', $article->content);
        $this->assertStringNotContainsString('<iframe', $article->content);
    }

    public function test_saving_a_help_article_that_is_only_scripts_is_rejected(): void
    {
        $admin = $this->makeUser('admin');
        $category = HelpCategory::create(['name' => 'Umum', 'slug' => 'umum', 'order' => 1, 'is_admin_only' => false]);

        Livewire::actingAs($admin)->test(ArticleManager::class)
            ->set('title', 'Kosong')
            ->set('slug', 'kosong')
            ->set('category_id', $category->id)
            ->set('content', '<script>alert(1)</script>')
            ->call('store')
            ->assertHasErrors(['content']);

        $this->assertDatabaseMissing('help_articles', ['slug' => 'kosong']);
    }

    // ---------------------------------------------------------------- Dry-run

    public function test_dry_run_reports_only_meaningful_changes_and_writes_nothing(): void
    {
        $course = $this->makeCourse();
        $module = CourseModule::factory()->create(['course_id' => $course->id]);
        $bersih = Lesson::factory()->create([
            'module_id' => $module->id, 'type' => 'text', 'title' => 'Bersih',
            'content' => '<div><!--block--><strong>tebal</strong><br></div><figure data-trix-attachment="{}" class="attachment"><img src="/a.png" class="rounded-xl"></figure>',
        ]);
        $kotor = Lesson::factory()->create([
            'module_id' => $module->id, 'type' => 'text', 'title' => 'Kotor',
            'content' => '<p>isi</p><img src=x onerror=alert(1)><script>alert(2)</script>',
        ]);
        $video = Lesson::factory()->create(['module_id' => $module->id, 'type' => 'video', 'content' => 'https://youtu.be/x']);
        $before = $kotor->content;

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('content:sanitize-dry-run', ['--all' => true]));
        $output = \Illuminate\Support\Facades\Artisan::output();

        $this->assertStringContainsString('Berubah berarti: 1', $output);
        $this->assertStringContainsString('lesson #'.$kotor->id, $output);
        $this->assertStringContainsString('<script>', $output);
        $this->assertStringContainsString('img@onerror', $output);
        $this->assertStringNotContainsString('#'.$bersih->id.' ', $output);

        $this->assertSame($before, $kotor->fresh()->content, 'dry-run tidak boleh menulis ke database');
        $this->assertNotNull($bersih->fresh());
        $this->assertNotNull($video->fresh());
    }
}
