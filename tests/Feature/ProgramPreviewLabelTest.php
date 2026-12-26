<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-15 (instruksi 2.5 butir 2 dan 3): pemutar pratinjau TIDAK lagi menimpakan judul video di atas sampul (bertumpuk dengan teks yang
 * sudah ada di sampul). Judul hanya ada di label tombol bawah hero, "Putar: {judul}", dipotong rapi oleh CSS; kartu ponsel tetap
 * "Putar pratinjau kelas". aria-label = teks yang terlihat (WCAG 2.5.3, label dalam nama). Tinggi flyer (flyerReserve) tidak lagi
 * menambah ruang untuk pemutar. Komponen diuji langsung (data pratinjau diberikan), halaman diuji lewat HTTP.
 */
class ProgramPreviewLabelTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['program_pages.admin_whatsapp' => '', 'tracking.meta.pixel_id' => null, 'program_pages.inhouse_form' => false]);
    }

    /** @param  array<string, mixed>  $preview */
    private function render(array $preview, string $variant): string
    {
        return (string) $this->blade('<x-program.preview-player :preview="$preview" :variant="$variant" />', ['preview' => $preview, 'variant' => $variant]);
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

    /** @return list<\DOMElement> */
    private function nodes(string $html, string $query): array
    {
        return iterator_to_array($this->xpath($html)->query($query));
    }

    /** @return array{video_id: string, poster: string, title: string} */
    private function preview(string $title = 'Cuplikan Kelas Trainer'): array
    {
        return ['video_id' => 'AbCdEfGhIjK', 'poster' => 'https://contoh.test/poster.webp', 'title' => $title];
    }

    // ------------------------------------------------------------ tanpa judul bertumpuk

    public function test_hero_tidak_punya_judul_di_atas_gambar_hanya_tombol_di_kotak(): void
    {
        $html = $this->render($this->preview(), 'hero');

        $this->assertCount(0, $this->nodes($html, '//span[contains(@class,"line-clamp-2")]'));
        $this->assertCount(0, $this->nodes($html, '//span[contains(@class,"pointer-events-none")][contains(@class,"z-10")]'), 'tidak ada elemen judul yang menimpa gambar');
        $this->assertCount(0, $this->nodes($html, '//*[@data-preview-box]/*[not(self::button)]'), 'satu-satunya anak kotak 16:9 adalah tombol');
        $this->assertCount(1, $this->nodes($html, '//*[@data-preview-box]/button[@data-preview-open]'));
        // Judul muncul tepat sekali sebagai teks terlihat (label bawah) dan sekali sebagai atribut pelacakan; tidak di tempat lain.
        $this->assertSame(1, substr_count($html, '>Putar: Cuplikan Kelas Trainer<'));
    }

    public function test_label_bawah_hero_memuat_judul_dan_aria_label_sama_persis(): void
    {
        $html = $this->render($this->preview(), 'hero');

        $button = $this->nodes($html, '//button[@data-preview-open]')[0];
        $this->assertSame('Putar: Cuplikan Kelas Trainer', $button->getAttribute('aria-label'));
        $this->assertSame('Putar: Cuplikan Kelas Trainer', trim((string) preg_replace('/\s+/', ' ', $button->textContent)), 'teks terlihat = nama aksesibel');
        $this->assertSame('Cuplikan Kelas Trainer', $button->getAttribute('data-track-title'), 'pelacakan memakai judul apa adanya');
    }

    public function test_kartu_ponsel_tetap_putar_pratinjau_kelas_tanpa_judul(): void
    {
        $html = $this->render($this->preview(str_repeat('Judul Sangat Panjang ', 10)), 'card');

        $button = $this->nodes($html, '//button[@data-preview-open]')[0];
        $this->assertSame('Putar pratinjau kelas', $button->getAttribute('aria-label'));
        $this->assertSame('Putar pratinjau kelas', trim((string) preg_replace('/\s+/', ' ', $button->textContent)));
        $this->assertStringNotContainsString('Judul Sangat Panjang', strip_tags($html));
        $this->assertCount(0, $this->nodes($html, '//*[@data-preview-box]/*[not(self::button)]'));
    }

    public function test_judul_kosong_atau_spasi_memakai_label_umum_di_hero(): void
    {
        foreach (['', '   '] as $judul) {
            $html = $this->render($this->preview($judul), 'hero');
            $button = $this->nodes($html, '//button[@data-preview-open]')[0];

            $this->assertSame('Putar pratinjau kelas', $button->getAttribute('aria-label'), "judul '{$judul}'");
            $this->assertSame('Putar pratinjau kelas', trim((string) preg_replace('/\s+/', ' ', $button->textContent)));
        }
    }

    // ------------------------------------------------------------ judul panjang dan karakter khusus

    public function test_judul_panjang_dipotong_css_tanpa_memotong_teks_dom_atau_aria_label(): void
    {
        $judul = trim(str_repeat('Pelatihan Instruktur Profesional ', 8));
        $html = $this->render($this->preview($judul), 'hero');

        $label = $this->nodes($html, '//button//span[contains(@class,"truncate")]');
        $this->assertCount(1, $label);
        $kelas = explode(' ', $label[0]->getAttribute('class'));
        $this->assertContains('truncate', $kelas, 'dipotong CSS dengan elipsis, bukan di server');
        $this->assertContains('min-w-0', $kelas, 'boleh menyusut di dalam kapsul flex');
        $this->assertSame('Putar: '.$judul, trim($label[0]->textContent), 'teks DOM lengkap');
        $this->assertSame('Putar: '.$judul, $this->nodes($html, '//button[@data-preview-open]')[0]->getAttribute('aria-label'), 'aria-label lengkap');

        $kapsul = $this->nodes($html, '//button//span[contains(@class,"min-h-[44px]")]');
        $this->assertCount(1, $kapsul);
        $kelasKapsul = explode(' ', $kapsul[0]->getAttribute('class'));
        $this->assertContains('max-w-[calc(100%-2rem)]', $kelasKapsul, 'kapsul tidak melebihi kotak');
        $this->assertContains('shrink-0', explode(' ', $this->nodes($html, '//button//span[contains(@class,"min-h-[44px]")]/svg')[0]->getAttribute('class')), 'ikon putar tidak ikut menyusut');
    }

    public function test_judul_berisi_html_dan_kutip_di_escape_di_label_dan_aria_label(): void
    {
        $judul = '<img src=x onerror=alert(1)> "kutip" & \'apostrof\'';
        $html = $this->render($this->preview($judul), 'hero');

        $this->assertStringNotContainsString('<img src=x onerror', $html);
        $this->assertCount(0, $this->nodes($html, '//img[@src="x"]'));
        $button = $this->nodes($html, '//button[@data-preview-open]')[0];
        $this->assertSame('Putar: '.$judul, $button->getAttribute('aria-label'));
        $this->assertSame('Putar: '.$judul, trim($this->nodes($html, '//button//span[contains(@class,"truncate")]')[0]->textContent));
    }

    // ------------------------------------------------------------ target sentuh dan tombol sungguhan

    public function test_tombol_tetap_button_dengan_target_44_px_di_kedua_salinan(): void
    {
        foreach (['hero', 'card'] as $varian) {
            $html = $this->render($this->preview(), $varian);

            $button = $this->nodes($html, '//button[@data-preview-open]');
            $this->assertCount(1, $button, $varian);
            $this->assertSame('button', $button[0]->getAttribute('type'), $varian);
            $this->assertContains('inset-0', explode(' ', $button[0]->getAttribute('class')), $varian.': seluruh kotak 16:9 adalah target klik');
            $this->assertCount(1, $this->nodes($html, '//button//span[contains(@class,"min-h-[44px]")]'), $varian.': kapsul label minimal 44 px');
            $this->assertCount(1, $this->nodes($html, '//button/span[contains(@class,"group-focus-visible:opacity-100")][contains(@class,"ring-4")]'), $varian.': cincin fokus tetap ada');
        }
    }

    // ------------------------------------------------------------ sampul: hero 1280, kartu ponsel 640

    public function test_hero_memakai_poster_dan_kartu_ponsel_memakai_poster_small_bila_ada(): void
    {
        $preview = $this->preview() + ['poster_small' => 'https://contoh.test/poster-w640.webp'];

        $this->assertSame('https://contoh.test/poster.webp', $this->nodes($this->render($preview, 'hero'), '//picture/source')[0]->getAttribute('srcset'));
        $this->assertSame('https://contoh.test/poster-w640.webp', $this->nodes($this->render($preview, 'card'), '//picture/source')[0]->getAttribute('srcset'));
        // Tanpa salinan kecil, kartu jatuh ke sampul yang sama dengan hero.
        $this->assertSame('https://contoh.test/poster.webp', $this->nodes($this->render($this->preview(), 'card'), '//picture/source')[0]->getAttribute('srcset'));
    }

    // ------------------------------------------------------------ flyerReserve tanpa tambahan untuk pemutar (lewat halaman)

    private function kursus(string $slug, bool $denganPratinjau): Course
    {
        $course = $this->makeCourse(null, ['title' => 'Kelas '.$slug, 'slug' => $slug, 'price' => 299000, 'thumbnail' => 'thumbnails/trainer.jpg']);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'v1-'.$course->id, 'type' => 'video',
            'content' => $denganPratinjau ? 'https://youtu.be/AbCdEfGhIjK' : 'x', 'duration' => 60, 'order' => 1, 'is_preview' => $denganPratinjau]);

        return $course->fresh();
    }

    public function test_tinggi_flyer_di_halaman_sama_dengan_dan_tanpa_pemutar_di_hero(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'jpg');
        $gambar = imagecreatetruecolor(1080, 1350);
        imagejpeg($gambar, $tmp, 80);
        Storage::disk('public')->put('thumbnails/trainer.jpg', (string) file_get_contents($tmp));
        @unlink($tmp);

        $dengan = $this->kursus('dengan-pratinjau', true);
        $tanpa = $this->kursus('tanpa-pratinjau', false);

        $htmlDengan = $this->get('/courses/'.$dengan->slug)->assertOk()->getContent();
        $htmlTanpa = $this->get('/courses/'.$tanpa->slug)->assertOk()->getContent();

        $this->assertCount(1, $this->nodes($htmlDengan, '//*[@data-preview-hero]'), 'pemutar memang ada di hero');
        $this->assertCount(0, $this->nodes($htmlTanpa, '//*[@data-preview-hero]'));
        preg_match('/--flyer-reserve: (\d+)px/', $htmlDengan, $a);
        preg_match('/--flyer-reserve: (\d+)px/', $htmlTanpa, $b);
        $this->assertNotEmpty($a);
        $this->assertSame($b[1], $a[1], 'pemutar tidak menambah cadangan tinggi flyer (dulu +58)');
        $this->assertSame(413, (int) $a[1], 'kartu standar tanpa tautan in-house: 370 + 43 ruang napas');
    }
}
