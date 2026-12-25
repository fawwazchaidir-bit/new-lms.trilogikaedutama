<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20): flyer di kartu beli halaman program. Satu <img>, atribut yang mencegah CLS dan tidak merusak LCP, klik membuka
 * berkas asli, urutan ponsel (flyer sesudah tombol beli dan manfaat) dan desktop (lg:order-first), tanpa flyer = tanpa elemen,
 * serta checkout dan daftar kursus yang tetap memakai thumbnail.
 *
 * L-14: video pratinjau pindah ke hero (desktop) dan ke sesudah tombol beli (ponsel), jadi blok flyer tidak lagi memuat tombol
 * "Pratinjau Kelas" dan kartu tanpa flyer tidak lagi diawali poster. Dua tes yang mengunci perilaku lama itu diganti di bawah
 * (daftar dan alasannya: docs/paket-e/L14-VIDEO-PRATINJAU-HERO.md); pengujian pemutar baru ada di ProgramPreviewPlayerTest.
 */
class ProgramFlyerViewTest extends TestCase
{
    use BuildsLmsFixtures;
    use MakesTestImages;
    use RefreshDatabase;

    private const PREVIEW_ID = 'AbCdEfGhIjK';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function course(array $attributes = [], bool $withThumbnailFile = true): Course
    {
        $course = $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'v1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 60, 'order' => 1]);

        if ($withThumbnailFile && filled($course->thumbnail) && ! str_contains($course->thumbnail, '://')) {
            Storage::disk('public')->put($course->thumbnail, $this->jpegBytes(1080, 1350, 92, 1500));
        }

        return $course->fresh();
    }

    /** Tandai pelajaran video sebagai pratinjau gratis (E6 7.4). */
    private function withPreview(Course $course): void
    {
        $course->modules()->first()->lessons()->where('type', 'video')->first()
            ->update(['is_preview' => true, 'content' => 'https://youtu.be/'.self::PREVIEW_ID]);
    }

    private function html(Course $course, string $path = ''): string
    {
        return $this->get($path !== '' ? $path : '/courses/'.$course->slug)->assertOk()->getContent();
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }

    /** @return array<int, DOMElement> */
    private function nodes(string $html, string $query): array
    {
        return iterator_to_array($this->xpath($html)->query($query));
    }

    private function flyerImg(string $html): DOMElement
    {
        $images = $this->nodes($html, '//img[@data-flyer]');
        $this->assertCount(1, $images, 'harus tepat satu <img> flyer');

        return $images[0];
    }

    /** Posisi teks di HTML: urutan DOM = urutan posisi (tanpa CSS). */
    private function pos(string $html, string $needle): int
    {
        $pos = strpos($html, $needle);
        $this->assertNotFalse($pos, "tidak ditemukan: {$needle}");

        return $pos;
    }

    // ------------------------------------------------------------ satu elemen, atribut

    public function test_flyer_dari_thumbnail_dirender_sebagai_satu_img_dengan_atribut_yang_benar(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        $html = $this->html($course);

        $img = $this->flyerImg($html);

        $this->assertSame(asset('storage/thumbnails/trainer.jpg'), $img->getAttribute('src'));
        $this->assertSame('1080', $img->getAttribute('width'));
        $this->assertSame('1350', $img->getAttribute('height'));
        $this->assertSame('Professional Trainer', $img->getAttribute('alt'));
        $this->assertSame('async', $img->getAttribute('decoding'));
        // Di desktop flyer ada di layar pertama (LCP): tidak boleh malas dimuat. fetchpriority=high tidak dipasang: pengukuran
        // Lighthouse (lihat docs/paket-e/E20) menunjukkan tidak ada bedanya, dan instruksi: bila ragu, jangan.
        $this->assertFalse($img->hasAttribute('loading'), 'flyer tidak boleh loading=lazy');
        $this->assertFalse($img->hasAttribute('fetchpriority'));
        foreach (['h-auto', 'w-full', 'object-contain'] as $class) {
            $this->assertContains($class, explode(' ', $img->getAttribute('class')), "kelas {$class}");
        }
        $block = $this->nodes($html, '//*[@data-flyer-block]')[0];
        $this->assertStringNotContainsString('lazy', $block->ownerDocument->saveHTML($block));
    }

    public function test_hanya_satu_gambar_flyer_di_html_tanpa_versi_ganda_desktop_ponsel(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        $html = $this->html($course);

        $this->assertCount(1, $this->nodes($html, '//img[@data-flyer]'));
        $this->assertCount(1, $this->nodes($html, '//*[@data-flyer-block]'));
        // URL gambar flyer hanya muncul di satu <img src>; tidak ada <source>/<picture> atau gambar latar kedua.
        $this->assertCount(1, $this->nodes($html, '//img[@src="'.asset('storage/thumbnails/trainer.jpg').'"]'));
        $this->assertCount(0, $this->nodes($html, '//aside//picture | //aside//source'));
        $this->assertStringNotContainsString('background-image', $html);
    }

    public function test_klik_flyer_membuka_berkas_asli_di_tab_baru(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        $html = $this->html($course);

        $img = $this->flyerImg($html);
        $link = $img->parentNode;

        $this->assertSame('a', $link->nodeName);
        $this->assertSame(asset('storage/thumbnails/trainer.jpg'), $link->getAttribute('href'));
        $this->assertSame('_blank', $link->getAttribute('target'));
        $this->assertContains('noopener', explode(' ', $link->getAttribute('rel')));
    }

    public function test_halaman_memakai_salinan_webp_dan_tautan_klik_ke_berkas_asli(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD tanpa WebP.');
        }

        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        $this->assertSame(0, Artisan::call('program:flyers'));

        $course = $course->fresh();
        $web = $course->page_content['flyer_thumb']['web'] ?? null;
        $this->assertNotNull($web, 'perintah harus membuat salinan');

        $html = $this->html($course);
        $img = $this->flyerImg($html);

        $this->assertSame(asset($web['path']), $img->getAttribute('src'));
        $this->assertStringEndsWith('.webp', $img->getAttribute('src'));
        // width/height = ukuran salinan yang dirender (bukan ukuran berkas asli): rasio sama, CLS nol.
        $this->assertSame((string) $web['width'], $img->getAttribute('width'));
        $this->assertSame((string) $web['height'], $img->getAttribute('height'));
        $this->assertLessThanOrEqual(800, (int) $img->getAttribute('width'));
        // Tautan klik tetap ke berkas asli, dan berkas asli tidak dimuat sebagai gambar halaman.
        $this->assertSame(asset('storage/thumbnails/trainer.jpg'), $img->parentNode->getAttribute('href'));
        $this->assertCount(0, $this->nodes($html, '//img[@src="'.asset('storage/thumbnails/trainer.jpg').'"]'));
    }

    public function test_tanpa_salinan_halaman_memakai_berkas_asli(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);

        $img = $this->flyerImg($this->html($course));

        $this->assertSame(asset('storage/thumbnails/trainer.jpg'), $img->getAttribute('src'));
        $this->assertSame($img->getAttribute('src'), $img->parentNode->getAttribute('href'));
    }

    public function test_unggahan_admin_menang_atas_thumbnail_dengan_alt_dari_isian(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        $dir = 'program/'.$course->id.'/flyer';
        Storage::disk('public')->put($dir.'/unggahan.jpg', $this->jpegBytes(1080, 1080, 90, 200));
        $course->forceFill(['page_content' => ['flyer' => 'storage/'.$dir.'/unggahan.jpg', 'flyer_alt' => 'Flyer diskon kelas Professional Trainer', 'flyer_width' => 1080, 'flyer_height' => 1080]])->save();

        $html = $this->html($course);
        $img = $this->flyerImg($html);

        $this->assertSame(asset('storage/'.$dir.'/unggahan.jpg'), $img->getAttribute('src'));
        $this->assertSame('Flyer diskon kelas Professional Trainer', $img->getAttribute('alt'));
        $this->assertSame(['1080', '1080'], [$img->getAttribute('width'), $img->getAttribute('height')]);
        $this->assertStringNotContainsString('thumbnails/trainer.jpg', $html); // thumbnail tidak muncul di halaman
    }

    public function test_alt_di_escape_dan_tidak_bisa_menyuntikkan_markup(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg', 'title' => 'Kelas "A" <script>alert(1)</script>']);

        $html = $this->html($course);

        $this->assertSame('Kelas "A" <script>alert(1)</script>', $this->flyerImg($html)->getAttribute('alt'));
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    // ------------------------------------------------------------ tanpa flyer

    public function test_tanpa_flyer_dan_tanpa_thumbnail_tidak_ada_elemen_dan_halaman_tetap_normal(): void
    {
        $course = $this->course();
        $html = $this->html($course);

        $this->assertCount(0, $this->nodes($html, '//*[@data-flyer or @data-flyer-block or @data-flyer-link]'));
        $this->assertCount(1, $this->nodes($html, '//*[@data-buy-hero]'));
        $this->assertStringContainsString('Rp299.000', $html);
    }

    public function test_berkas_thumbnail_hilang_di_disk_tanpa_elemen_dan_tanpa_galat(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/hilang.jpg'], withThumbnailFile: false);

        $html = $this->html($course);

        $this->assertCount(0, $this->nodes($html, '//*[@data-flyer or @data-flyer-block]'));
        $this->assertStringNotContainsString('thumbnails/hilang.jpg', $html);
    }

    public function test_berkas_rusak_bukan_gambar_tanpa_elemen(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/rusak.jpg'], withThumbnailFile: false);
        Storage::disk('public')->put('thumbnails/rusak.jpg', 'bukan gambar sama sekali');

        $html = $this->html($course);

        $this->assertCount(0, $this->nodes($html, '//*[@data-flyer or @data-flyer-block]'));
    }

    public function test_tanpa_flyer_kartu_mulai_dari_harga_dan_pemutar_pindah_ke_hero_dan_sesudah_catatan_beli(): void
    {
        // L-14: menggantikan test_tanpa_flyer_pratinjau_tetap_poster_dan_tombol_di_atas_seperti_e6 (poster + tombol di atas harga
        // di kartu dihapus karena videonya kini tampil di hero).
        $course = $this->course();
        $this->withPreview($course);

        $html = $this->html($course);

        $this->assertCount(0, $this->nodes($html, '//*[@data-flyer-block]'));
        $this->assertCount(0, $this->nodes($html, '//*[@data-preview-compact]'));
        // Kartu langsung mulai dari harga: anak pertama <aside> memuat harga, dan tidak ada gambar atau tombol pratinjau di atasnya.
        $this->assertCount(1, $this->nodes($html, '//aside[@aria-label="Harga dan pembelian"]/*[1]//*[@data-price]'));
        $this->assertCount(0, $this->nodes($html, '//aside[@aria-label="Harga dan pembelian"]/*[1]//*[@data-preview-open]'));
        $this->assertCount(0, $this->nodes($html, '//aside[@aria-label="Harga dan pembelian"]/*[1]//img'));
        // Pemutar desktop ada di hero (di luar kartu); salinan ponsel di kartu, SESUDAH catatan beli.
        $this->assertCount(1, $this->nodes($html, '//*[@data-preview-hero]'));
        $this->assertCount(0, $this->nodes($html, '//aside//*[@data-preview-hero]'));
        $this->assertCount(1, $this->nodes($html, '//aside[@aria-label="Harga dan pembelian"]//*[@data-preview-card]'));
        $this->assertLessThan($this->pos($html, 'data-preview-card'), $this->pos($html, 'data-buy-note'));
        // Sampul = thumbnail YouTube yang sudah ada, hanya di <source srcset> (satu per salinan).
        $this->assertCount(2, $this->nodes($html, '//source[@srcset="https://i.ytimg.com/vi/'.self::PREVIEW_ID.'/hqdefault.jpg"]'));
        $this->assertCount(0, $this->nodes($html, '//img[@src="https://i.ytimg.com/vi/'.self::PREVIEW_ID.'/hqdefault.jpg"]'));
    }

    // ------------------------------------------------------------ penempatan

    public function test_urutan_dom_flyer_sesudah_harga_manfaat_dan_tombol_beli_naik_ke_atas_di_desktop(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        $html = $this->html($course);

        $flyer = $this->pos($html, 'data-flyer-block');
        // Ponsel: flyer TIDAK di atas harga; sesudah daftar manfaat dan tombol beli kartu.
        $this->assertLessThan($flyer, $this->pos($html, 'data-price'));
        $this->assertLessThan($flyer, $this->pos($html, 'data-benefits'));
        $this->assertLessThan($flyer, $this->pos($html, 'data-buy-hero'));
        $this->assertLessThan($flyer, $this->pos($html, 'data-buy-note'));

        // Desktop: kolom flex kartu, blok flyer naik ke paling atas lewat order (tanpa menggandakan elemen).
        $block = $this->nodes($html, '//*[@data-flyer-block]')[0];
        $this->assertContains('lg:order-first', explode(' ', $block->getAttribute('class')));
        $card = $block->parentNode;
        $this->assertSame('aside', $card->nodeName);
        $this->assertContains('flex-col', explode(' ', $card->getAttribute('class')));
    }

    public function test_flyer_di_dalam_kartu_beli_bukan_di_hero(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        $html = $this->html($course);

        $this->assertCount(1, $this->nodes($html, '//aside[@aria-label="Harga dan pembelian"]//img[@data-flyer]'));
        $this->assertCount(0, $this->nodes($html, '//h1/ancestor::*[contains(@class,"bg-primary")]//img[@data-flyer]'));
    }

    public function test_blok_flyer_tidak_lagi_memuat_tombol_pratinjau_dan_pemutar_ada_di_hero_dan_kartu_ponsel(): void
    {
        // L-14: menggantikan test_tombol_pratinjau_di_bawah_flyer_dan_tidak_menimpanya (tombol "Pratinjau Kelas" di bawah flyer
        // dihapus; pemutar pindah ke hero desktop dan, di ponsel, ke sesudah tombol beli).
        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        $this->withPreview($course);

        $html = $this->html($course);

        $this->flyerImg($html);
        // Blok flyer hanya berisi tautan flyer: tanpa tombol pratinjau, tanpa pemutar, tanpa saudara lain.
        $this->assertCount(1, $this->nodes($html, '//*[@data-flyer-block]/*'));
        $this->assertCount(1, $this->nodes($html, '//*[@data-flyer-block]/a[@data-flyer-link]'));
        $this->assertCount(0, $this->nodes($html, '//*[@data-flyer-block]//*[@data-preview-open or @data-preview-hero or @data-preview-card]'));
        $this->assertStringNotContainsString('Pratinjau Kelas', $html);
        // Tepat satu pemutar di hero (di luar kartu, hanya tampil di lg) dan satu di kartu (hanya tampil di bawah lg).
        $hero = $this->nodes($html, '//*[@data-preview-hero]');
        $card = $this->nodes($html, '//aside[@aria-label="Harga dan pembelian"]//*[@data-preview-card]');
        $this->assertCount(1, $hero);
        $this->assertCount(1, $card);
        $this->assertCount(0, $this->nodes($html, '//aside//*[@data-preview-hero]'));
        $this->assertContains('hidden', explode(' ', $hero[0]->getAttribute('class')));
        $this->assertContains('lg:block', explode(' ', $hero[0]->getAttribute('class')));
        $this->assertContains('lg:hidden', explode(' ', $card[0]->getAttribute('class')));
        // Dua tombol putar (satu per salinan), keduanya hanya membawa ID video; pemutar tidak berada di dalam tautan flyer.
        $buttons = $this->nodes($html, '//*[@data-preview-open]');
        $this->assertCount(2, $buttons);
        foreach ($buttons as $button) {
            $this->assertSame('button', $button->nodeName);
            $this->assertSame(self::PREVIEW_ID, $button->getAttribute('data-video-id'));
        }
        $this->assertCount(0, $this->nodes($html, '//a[@data-flyer-link]//*[@data-preview-open]'));
        // Tanpa modal dan tanpa iframe sebelum klik.
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('<dialog', $html);
        foreach (['data-preview-dialog', 'data-preview-stage', 'data-preview-compact', 'data-preview-close'] as $penandaModal) {
            $this->assertStringNotContainsString($penandaModal, $html);
        }
    }

    public function test_peserta_yang_sudah_punya_akses_tetap_melihat_flyer(): void
    {
        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $html = $this->actingAs($student)->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->flyerImg($html);
        $this->assertCount(0, $this->nodes($html, '//*[@data-buy-note]')); // bukan kartu pembeli baru
    }

    // ------------------------------------------------------------ tempat lain tidak berubah

    public function test_checkout_dan_daftar_kursus_tetap_memakai_thumbnail_bukan_flyer(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD tanpa WebP.');
        }

        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        $dir = 'program/'.$course->id.'/flyer';
        Storage::disk('public')->put($dir.'/unggahan.jpg', $this->jpegBytes(1080, 1080, 90, 200));
        $course->forceFill(['page_content' => ['flyer' => 'storage/'.$dir.'/unggahan.jpg', 'flyer_alt' => 'Flyer unggahan', 'flyer_width' => 1080, 'flyer_height' => 1080]])->save();
        Artisan::call('program:flyers'); // dilewati karena sudah ada unggahan; salinan thumbnail tidak dibuat
        $thumbnailUrl = Storage::url('thumbnails/trainer.jpg');

        $checkout = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();
        $index = $this->get('/courses')->assertOk()->getContent();

        foreach (['checkout' => $checkout, 'daftar kursus' => $index] as $name => $html) {
            $this->assertStringContainsString($thumbnailUrl, $html, "{$name} memakai thumbnail");
            $this->assertStringNotContainsString($dir, $html, "{$name} tidak memakai flyer");
            $this->assertCount(0, $this->nodes($html, '//*[@data-flyer or @data-flyer-block]'));
        }

        // Halaman program memang memakai unggahan: pemisahan sumber dibuktikan pada kursus yang sama.
        $this->assertSame(asset('storage/'.$dir.'/unggahan.jpg'), $this->flyerImg($this->html($course))->getAttribute('src'));
    }

    public function test_checkout_dan_daftar_kursus_tidak_memakai_salinan_webp_thumbnail(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD tanpa WebP.');
        }

        $course = $this->course(['thumbnail' => 'thumbnails/trainer.jpg']);
        Artisan::call('program:flyers');
        $web = $course->fresh()->page_content['flyer_thumb']['web']['path'] ?? null;
        $this->assertNotNull($web);

        $checkout = $this->get('/checkout/'.$course->slug)->assertOk()->getContent();
        $index = $this->get('/courses')->assertOk()->getContent();

        foreach ([$checkout, $index] as $html) {
            $this->assertStringContainsString(Storage::url('thumbnails/trainer.jpg'), $html);
            $this->assertStringNotContainsString(basename($web), $html);
        }
    }
}
