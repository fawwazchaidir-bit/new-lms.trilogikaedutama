<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PromoCode;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-14: video pratinjau tayang di hero halaman program (versi B). Pemutar bergaya facade: DUA salinan server-side (hero untuk desktop,
 * kartu beli untuk ponsel) lewat x-program.preview-player; sampulnya <picture> yang <source media>-nya saling melengkapi, jadi salinan
 * yang tersembunyi tidak memuat gambar apa pun. Yang dijaga di sini: penempatan dan urutan DOM, tanpa modal dan tanpa iframe sebelum
 * klik, hanya ID video yang sampai ke halaman, kursus tanpa video tidak berubah, serta aksesibilitas (tombol sungguhan, label, fokus).
 * Perilaku di peramban (klik, Enter/Spasi, permintaan jaringan, event) dibuktikan harness docs/paket-e/harness-l14/e2e.cjs.
 */
class ProgramPreviewPlayerTest extends TestCase
{
    use BuildsLmsFixtures;
    use MakesTestImages;
    use RefreshDatabase;

    private const PREVIEW_ID = 'AbCdEfGhIjK';

    private const OTHER_ID = 'ZyXwVuTsRqP';

    private const INTRO_ID = 'IntroVid_12';

    private const POSTER = 'https://i.ytimg.com/vi/AbCdEfGhIjK/hqdefault.jpg';

    private const BLANK_PREFIX = 'data:image/gif;base64,';

    /** @var array<string, string|null> berkas di public/ yang dibuat tes ini => isi aslinya (null = belum ada) */
    private array $publicFiles = [];

    /** @var list<string> direktori di public/ yang dibuat tes ini (dari induk ke anak) */
    private array $publicDirs = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-25 10:00:00');
        Storage::fake('public');
        config([
            'program_pages.admin_whatsapp' => '6281234567890',
            'program_pages.inhouse_form' => false,
            'program_pages.alumni_network_text' => 'Jejaring 1.000+ alumni',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        // Kembalikan public/ ke keadaan semula (tinjauan R-H5): berkas asli developer dipulihkan, berkas uji dihapus, dan direktori yang
        // dibuat tes ini dibuang dari anak ke induk bila sudah kosong. Dijalankan juga saat tes gagal.
        foreach ($this->publicFiles as $path => $asli) {
            $asli === null ? File::delete($path) : File::put($path, $asli);
        }
        foreach (array_reverse($this->publicDirs) as $dir) {
            if (File::isDirectory($dir) && count(File::allFiles($dir)) === 0 && count(File::directories($dir)) === 0) {
                File::deleteDirectory($dir);
            }
        }

        parent::tearDown();
    }

    /** Buat berkas di public/ (sampul uji) dengan jejak yang dibersihkan tearDown(). */
    private function putPublicFile(string $relative, string $content): void
    {
        $path = public_path($relative);
        $dir = dirname($path);
        $baru = [];
        while (! File::isDirectory($dir) && $dir !== dirname($dir)) {
            array_unshift($baru, $dir);
            $dir = dirname($dir);
        }
        File::ensureDirectoryExists(dirname($path));
        $this->publicDirs = array_merge($this->publicDirs, $baru);
        if (! array_key_exists($path, $this->publicFiles)) {
            $this->publicFiles[$path] = File::exists($path) ? File::get($path) : null;
        }
        File::put($path, $content);
    }

    // ------------------------------------------------------------ pembantu

    private function course(array $attributes = [], bool $flyer = false): Course
    {
        $course = $this->makeCourse(null, array_merge([
            'title' => 'Professional Trainer', 'slug' => 'professional-trainer', 'price' => 299000,
            'description' => 'Kelas e-learning mandiri untuk calon trainer.', 'thumbnail' => $flyer ? 'thumbnails/trainer.jpg' : null,
        ], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'v1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 60, 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 2', 'slug' => 'v2-'.$course->id, 'type' => 'video', 'content' => 'https://www.youtube.com/watch?v='.self::OTHER_ID, 'duration' => 60, 'order' => 2]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Dokumen', 'slug' => 'd1-'.$course->id, 'type' => 'document', 'content' => 'private/rahasia-1.pdf', 'duration' => 60, 'order' => 3]);

        if ($flyer) {
            Storage::disk('public')->put('thumbnails/trainer.jpg', $this->jpegBytes(1080, 1350, 92, 1500));
        }

        return $course->fresh();
    }

    /** Tandai pelajaran video pertama sebagai pratinjau gratis (E6 7.4). */
    private function withPreview(Course $course, string $id = self::PREVIEW_ID, ?string $title = null): void
    {
        $values = ['is_preview' => true, 'content' => 'https://youtu.be/'.$id];
        if ($title !== null) {
            $values['title'] = $title;
        }

        $course->modules()->first()->lessons()->where('type', 'video')->orderBy('order')->first()->update($values);
    }

    private function html(Course $course): string
    {
        return $this->get('/courses/'.$course->slug)->assertOk()->getContent();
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

    private function pos(string $html, string $needle): int
    {
        $pos = strpos($html, $needle);
        $this->assertNotFalse($pos, "tidak ditemukan: {$needle}");

        return $pos;
    }

    /**
     * Urutan anak langsung kartu beli (<aside>) sebagai label: hanya blok yang punya penanda. Urutan DOM = urutan tampil di ponsel
     * (flyer naik ke atas hanya di desktop lewat CSS order).
     *
     * @return list<string>
     */
    private function cardOrder(string $html): array
    {
        $xpath = $this->xpath($html);
        $aside = $xpath->query('//aside[@aria-label="Harga dan pembelian"]')->item(0);
        $this->assertNotNull($aside, 'kartu beli tidak ada');

        $labels = [];
        foreach ($aside->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            foreach ([
                'flyer' => 'self::*[@data-flyer-block]', 'preview' => 'self::*[@data-preview-card]', 'promo' => 'self::*[@data-promo-card]',
                'price' => 'descendant-or-self::*[@data-price]', 'benefits' => 'self::*[@data-benefits]', 'buy' => 'self::*[@data-buy-hero]',
                'note' => 'self::*[@data-buy-note]',
            ] as $label => $query) {
                if ($xpath->evaluate('boolean('.$query.')', $child)) {
                    $labels[] = $label;
                    break;
                }
            }
        }

        return $labels;
    }

    private function promo(Course $course): void
    {
        $promo = PromoCode::create([
            'code' => 'HEMAT10', 'slug' => 'hemat10', 'name' => 'Promo HEMAT10', 'value' => 10, 'is_percentage' => true,
            'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDays(5),
        ]);
        $course->promos()->sync([$promo->id]);
    }

    // ------------------------------------------------------------ 1. video + flyer

    public function test_video_dan_flyer_hero_memuat_pemutar_kartu_memuat_flyer_tanpa_tombol_pratinjau_kelas_dan_tanpa_iframe(): void
    {
        $course = $this->course(flyer: true);
        $this->withPreview($course);

        $html = $this->html($course);

        // Hero (blok marun yang memuat <h1>) memuat tepat satu pemutar desktop; tidak ada yang ke luar hero.
        $this->assertCount(1, $this->nodes($html, '//h1/ancestor::*[contains(@class,"bg-primary")]//*[@data-preview-hero]'));
        $this->assertCount(1, $this->nodes($html, '//*[@data-preview-hero]'));
        // Kartu: flyer tetap ada, pemutar ponsel ada, dan blok flyer tidak lagi memuat tombol apa pun.
        $this->assertCount(1, $this->nodes($html, '//aside[@aria-label="Harga dan pembelian"]//img[@data-flyer]'));
        $this->assertCount(1, $this->nodes($html, '//aside[@aria-label="Harga dan pembelian"]//*[@data-preview-card]'));
        $this->assertCount(0, $this->nodes($html, '//*[@data-flyer-block]//*[@data-preview-open]'));
        $this->assertStringNotContainsString('Pratinjau Kelas', $html);
        // Tanpa iframe dan tanpa modal sebelum klik.
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('youtube-nocookie', $html);
        $this->assertStringNotContainsString('<dialog', $html);
        foreach (['data-preview-dialog', 'data-preview-stage', 'data-preview-compact', 'data-preview-close', 'showModal'] as $penandaModal) {
            $this->assertStringNotContainsString($penandaModal, $html);
        }
    }

    // ------------------------------------------------------------ 2. video tanpa flyer

    public function test_video_tanpa_flyer_hero_memuat_pemutar_dan_kartu_mulai_dari_harga(): void
    {
        $course = $this->course();
        $this->withPreview($course);

        $html = $this->html($course);

        $this->assertCount(1, $this->nodes($html, '//h1/ancestor::*[contains(@class,"bg-primary")]//*[@data-preview-hero]'));
        $this->assertCount(0, $this->nodes($html, '//*[@data-flyer-block]'));
        $labels = $this->cardOrder($html);
        $this->assertSame('price', $labels[0], 'kartu langsung mulai dari harga: tanpa poster atau tombol pratinjau di atasnya');
        $this->assertCount(0, $this->nodes($html, '//aside[@aria-label="Harga dan pembelian"]/*[1]//img'));
        $this->assertCount(0, $this->nodes($html, '//aside[@aria-label="Harga dan pembelian"]/*[1]//*[@data-preview-open]'));
        // Pemutar ponsel sesudah tombol beli dan catatannya.
        $this->assertSame(['buy', 'note', 'preview'], array_values(array_intersect($labels, ['buy', 'note', 'preview'])));
    }

    // ------------------------------------------------------------ 3. tanpa video

    /** @return array<string, array{0: string}> */
    public static function tanpaVideo(): array
    {
        return [['tidak ada yang ditandai'], ['pelajaran bertanda bukan video'], ['tautan bukan YouTube'], ['tautan Vimeo']];
    }

    #[DataProvider('tanpaVideo')]
    public function test_tanpa_video_pratinjau_tidak_ada_pemutar_dan_kartu_serta_flyer_sama_dengan_sebelum(string $kasus): void
    {
        foreach ([false, true] as $denganFlyer) {
            $course = $this->course(['slug' => 'kelas-'.($denganFlyer ? 'flyer' : 'polos')], $denganFlyer);
            $lessons = $course->modules()->first()->lessons();

            match ($kasus) {
                'tidak ada yang ditandai' => null,
                'pelajaran bertanda bukan video' => $lessons->where('type', 'document')->first()->update(['is_preview' => true]),
                'tautan bukan YouTube' => $lessons->where('type', 'video')->orderBy('order')->first()->update(['is_preview' => true, 'content' => 'uploads/video.mp4']),
                'tautan Vimeo' => $lessons->where('type', 'video')->orderBy('order')->first()->update(['is_preview' => true, 'content' => 'https://vimeo.com/123456789']),
            };

            $html = $this->html($course);

            $this->assertCount(0, $this->nodes($html, '//*[@data-preview-hero or @data-preview-card or @data-preview-open or @data-preview-box or @data-video-id]'));
            $this->assertCount(0, $this->nodes($html, '//picture | //source'));
            foreach (['i.ytimg.com', 'youtu.be', 'youtube-nocookie', 'Pratinjau Kelas', 'Putar pratinjau kelas', 'preview_play', '<dialog', self::BLANK_PREFIX] as $jejak) {
                $this->assertStringNotContainsString($jejak, $html, $kasus.': '.$jejak);
            }

            // Susunan kartu persis seperti sebelum L-14: tanpa blok pratinjau; flyer (bila ada) sesudah catatan beli, tautannya satu-satunya anak blok.
            $labels = $this->cardOrder($html);
            $this->assertSame('price', $labels[0]);
            $this->assertNotContains('preview', $labels);
            if ($denganFlyer) {
                $this->assertSame(['buy', 'note', 'flyer'], array_values(array_intersect($labels, ['buy', 'note', 'flyer', 'preview'])));
                $this->assertCount(1, $this->nodes($html, '//*[@data-flyer-block]/*'));
                $this->assertCount(1, $this->nodes($html, '//*[@data-flyer-block]/a[@data-flyer-link]'));
                $this->assertCount(1, $this->nodes($html, '//aside//img[@data-flyer]'));
            } else {
                $this->assertCount(0, $this->nodes($html, '//*[@data-flyer-block]'));
                $this->assertSame(['buy', 'note'], array_values(array_intersect($labels, ['buy', 'note', 'flyer', 'preview'])));
            }
        }
    }

    // ------------------------------------------------------------ 4. video perkenalan admin

    public function test_video_perkenalan_admin_menang_atas_pelajaran_bertanda_pratinjau(): void
    {
        $course = $this->course(['intro_video_url' => 'https://www.youtube.com/watch?v='.self::INTRO_ID]);
        $this->withPreview($course);

        $html = $this->html($course);

        $buttons = $this->nodes($html, '//*[@data-preview-open]');
        $this->assertCount(2, $buttons);
        foreach ($buttons as $button) {
            $this->assertSame(self::INTRO_ID, $button->getAttribute('data-video-id'));
            $this->assertSame('Video perkenalan', $button->getAttribute('data-track-title'));
        }
        $this->assertStringNotContainsString(self::PREVIEW_ID, $html);
        $this->assertStringContainsString('https://i.ytimg.com/vi/'.self::INTRO_ID.'/hqdefault.jpg', $html);
        // L-15: judul tidak lagi ditimpakan di atas sampul; ia ada di label bawah hero ("Putar: {judul}"), dan aria-label sama persis.
        $this->assertSame('Putar: Video perkenalan', trim($this->nodes($html, '//*[@data-preview-hero]//button//span[contains(@class,"truncate")]')[0]->textContent));
        $this->assertSame('Putar: Video perkenalan', $this->nodes($html, '//*[@data-preview-hero]//*[@data-preview-open]')[0]->getAttribute('aria-label'));
    }

    // ------------------------------------------------------------ 5. peserta, gratis, hubungi admin

    public function test_peserta_terdaftar_tetap_melihat_pemutar_sesudah_tombol_lanjutkan_belajar(): void
    {
        $course = $this->course(flyer: true);
        $this->withPreview($course);
        $student = $this->makeUser('student');
        $this->enroll($student, $course);

        $html = $this->actingAs($student)->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertStringContainsString('Lanjutkan Belajar', $html);
        $this->assertCount(0, $this->nodes($html, '//*[@data-buy-note]'));
        $this->assertCount(1, $this->nodes($html, '//*[@data-preview-hero]'));
        $this->assertCount(1, $this->nodes($html, '//aside//*[@data-preview-card]'));
        $this->assertSame(['buy', 'preview', 'flyer'], array_values(array_intersect($this->cardOrder($html), ['buy', 'preview', 'flyer'])));
        $this->assertCount(2, $this->nodes($html, '//*[@data-preview-open][@data-video-id="'.self::PREVIEW_ID.'"]'));
    }

    public function test_kursus_gratis_tetap_memuat_pemutar_sesudah_tombol_bergabung_gratis(): void
    {
        $course = $this->course(['price' => 0]);
        $this->withPreview($course);

        $html = $this->html($course);

        $this->assertStringContainsString('Bergabung Gratis', $html);
        $this->assertCount(1, $this->nodes($html, '//*[@data-preview-hero]'));
        $labels = $this->cardOrder($html);
        $this->assertSame('price', $labels[0]);
        $this->assertSame(['buy', 'note', 'preview'], array_values(array_intersect($labels, ['buy', 'note', 'preview'])));
    }

    public function test_peserta_akses_habis_pada_kursus_tak_dapat_diperpanjang_melihat_hubungi_admin_dan_pemutar(): void
    {
        $course = $this->course(['access_duration_days' => null], true);
        $this->withPreview($course);
        $student = $this->makeUser('student');
        $enrollment = $this->enroll($student, $course);
        DB::table('enrollments')->where('id', $enrollment->id)->update(['expires_at' => now()->subDay()]);

        $html = $this->actingAs($student)->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertCount(0, $this->nodes($html, '//*[@data-buy-button]'), 'tidak ada tombol beli: kursus tak dapat diperpanjang di LMS');
        $this->assertCount(1, $this->nodes($html, '//aside//a[@data-contact-admin]'));
        $this->assertCount(1, $this->nodes($html, '//*[@data-preview-hero]'));
        $this->assertCount(1, $this->nodes($html, '//aside//*[@data-preview-card]'));
        $this->assertSame(['buy', 'preview', 'flyer'], array_values(array_intersect($this->cardOrder($html), ['buy', 'preview', 'flyer'])));
    }

    // ------------------------------------------------------------ 6. hanya ID video yang sampai ke halaman

    public function test_hanya_id_video_pratinjau_yang_sampai_ke_halaman_tanpa_tautan_atau_isi_pelajaran_lain(): void
    {
        $course = $this->course(flyer: true);
        $this->withPreview($course);

        $html = $this->html($course);

        foreach ($this->nodes($html, '//*[@data-preview-open]') as $button) {
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{11}$/', $button->getAttribute('data-video-id'));
            $this->assertSame(self::PREVIEW_ID, $button->getAttribute('data-video-id'));
        }
        foreach ([self::OTHER_ID, 'youtu.be/', 'youtube.com/watch', 'youtube-nocookie', '/learn/', 'private/rahasia', 'lesson-document', 'embed/'] as $bocor) {
            $this->assertStringNotContainsString($bocor, $html, 'bocor: '.$bocor);
        }
        // URL iframe baru dibentuk skrip saat klik; yang ada di halaman hanya ID dan sampul.
        $this->assertSame(1, preg_match_all('/data-video-id="([^"]*)"/', $html, $match) ? count(array_unique($match[1])) : 0, 'satu ID unik');
    }

    // ------------------------------------------------------------ 7-9. sampul: salinan tersembunyi tanpa sumber gambar nyata

    public function test_salinan_tersembunyi_tanpa_sumber_gambar_nyata_url_sampul_hanya_di_source_srcset(): void
    {
        $course = $this->course();
        $this->withPreview($course);

        $html = $this->html($course);

        // Kedua salinan: <img src> cadangan = GIF 1x1 data URI (tanpa permintaan jaringan), sampul asli hanya di <source srcset>.
        foreach (['//*[@data-preview-hero]', '//*[@data-preview-card]'] as $wrapper) {
            // (Pengurai HTML libxml menganggap <source> bukan elemen kosong dan menaruh <img> di dalamnya; peramban tidak. Karena itu
            // kueri memakai // (keturunan), bukan picture/img.)
            $images = $this->nodes($html, $wrapper.'//img');
            $this->assertCount(1, $images);
            $this->assertStringStartsWith(self::BLANK_PREFIX, $images[0]->getAttribute('src'));
            $this->assertCount(1, $this->nodes($html, $wrapper.'//picture//source[@srcset="'.self::POSTER.'"]'));
        }
        $this->assertCount(2, $this->nodes($html, '//source[@srcset="'.self::POSTER.'"]'));
        $this->assertCount(0, $this->nodes($html, '//img[@src="'.self::POSTER.'"]'));
        $this->assertCount(0, $this->nodes($html, '//img[@srcset]'));
        $this->assertSame(2, substr_count($html, self::POSTER), 'URL sampul hanya muncul dua kali (satu srcset per salinan)');
        // Tidak ada gambar latar yang memuat sampul.
        $this->assertStringNotContainsString('background-image', $html);
        // Media saling melengkapi persis (D2): hero >= lg, kartu kebalikannya.
        $this->assertSame('(min-width: 1024px)', $this->nodes($html, '//*[@data-preview-hero]//source')[0]->getAttribute('media'));
        $this->assertSame('not all and (min-width: 1024px)', $this->nodes($html, '//*[@data-preview-card]//source')[0]->getAttribute('media'));
    }

    /** @return array<string, array{0: float|int}> */
    public static function lebarLayar(): array
    {
        $kasus = [];
        foreach ([320, 390, 767, 768, 1000, 1023, 1023.98, 1023.99999, 1024, 1024.02, 1280, 1440, 1920] as $lebar) {
            $kasus['lebar '.$lebar] = [$lebar];
        }

        return $kasus;
    }

    #[DataProvider('lebarLayar')]
    public function test_di_setiap_lebar_layar_tepat_satu_sampul_yang_diminta(float|int $lebar): void
    {
        $course = $this->course();
        $this->withPreview($course);

        $html = $this->html($course);

        $cocok = 0;
        foreach ($this->nodes($html, '//*[@data-preview-open]//picture/source') as $source) {
            $cocok += $this->mediaCocok($source->getAttribute('media'), (float) $lebar) ? 1 : 0;
        }

        $this->assertSame(1, $cocok, "tepat satu <source> cocok pada lebar {$lebar} px");
    }

    /** Evaluator media kecil untuk dua bentuk yang dipakai komponen: `(min-width: Npx)` dan `not all and (min-width: Npx)`. */
    private function mediaCocok(string $media, float $lebar): bool
    {
        $this->assertSame(1, preg_match('/^(not all and )?\(min-width: (\d+)px\)$/', $media, $m), 'bentuk media tak dikenal: '.$media);
        $cocok = $lebar >= (float) $m[2];

        return $m[1] === '' ? $cocok : ! $cocok;
    }

    public function test_sampul_tanpa_loading_lazy_dan_tanpa_fetchpriority_di_kedua_salinan(): void
    {
        $course = $this->course();
        $this->withPreview($course);

        $html = $this->html($course);

        foreach (['//*[@data-preview-hero]', '//*[@data-preview-card]'] as $wrapper) {
            $block = $this->nodes($html, $wrapper)[0];
            $markup = $block->ownerDocument->saveHTML($block);
            $this->assertStringNotContainsString('lazy', $markup);
            $this->assertStringNotContainsString('fetchpriority', $markup);
            $this->assertSame('', $this->nodes($html, $wrapper.'//img')[0]->getAttribute('loading'));
        }
    }

    // ------------------------------------------------------------ 10. judul ber-HTML

    public function test_judul_pelajaran_berisi_html_di_escape_pada_teks_dan_atribut_dan_judul_panjang_tidak_merusak_markup(): void
    {
        $course = $this->course();
        $judul = trim('<img src=x onerror=alert(1)> "kutip" & '.str_repeat('Judul panjang ', 14));
        $this->withPreview($course, title: $judul);

        $html = $this->html($course);

        $this->assertStringNotContainsString('<img src=x onerror', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $buttons = $this->nodes($html, '//*[@data-preview-open]');
        $this->assertCount(2, $buttons, 'markup tidak rusak: tetap dua tombol');
        foreach ($buttons as $button) {
            $this->assertSame($judul, $button->getAttribute('data-track-title'));
        }
        // L-15: judul tampil sebagai TEKS di label bawah hero ("Putar: {judul}", dipotong CSS truncate; teks DOM tetap lengkap), bukan
        // sebagai elemen, dan aria-label hero sama persis dengan label terlihat (ter-escape di atribut).
        $label = $this->nodes($html, '//*[@data-preview-hero]//button//span[contains(@class,"truncate")]');
        $this->assertCount(1, $label);
        $this->assertSame('Putar: '.$judul, trim($label[0]->textContent));
        $this->assertSame('Putar: '.$judul, $this->nodes($html, '//*[@data-preview-hero]//*[@data-preview-open]')[0]->getAttribute('aria-label'));
        $this->assertContains('min-w-0', explode(' ', $label[0]->getAttribute('class')), 'label panjang menyusut di dalam kapsul, tidak meluapkan markup');
        $this->assertCount(0, $this->nodes($html, '//*[@data-preview-hero]//span[contains(@class,"line-clamp-2")]'), 'tidak ada judul di atas gambar');
        $this->assertCount(0, $this->nodes($html, '//*[@data-preview-hero]//img[@src="x"]'));
    }

    public function test_judul_hanya_di_salinan_hero_dan_salinan_kartu_hanya_label(): void
    {
        $course = $this->course();
        $this->withPreview($course, title: 'Cuplikan Kelas Trainer');

        $html = $this->html($course);

        // L-15: judul hanya di label bawah hero ("Putar: {judul}"); tidak ada judul di atas gambar di salinan mana pun.
        $this->assertCount(1, $this->nodes($html, '//*[@data-preview-hero]//span[contains(@class,"truncate")][normalize-space(.)="Putar: Cuplikan Kelas Trainer"]'));
        $this->assertCount(0, $this->nodes($html, '//*[@data-preview-hero]//span[contains(@class,"line-clamp-2")]'));
        $this->assertCount(0, $this->nodes($html, '//*[@data-preview-card]//span[contains(@class,"line-clamp-2")]'));
        // Satu-satunya anak kotak 16:9 adalah tombol: tidak ada elemen lain (judul bertumpuk dengan teks sampul) di atas gambar.
        foreach (['hero', 'card'] as $varian) {
            $this->assertCount(0, $this->nodes($html, '//*[@data-preview-'.$varian.']//*[@data-preview-box]/*[not(self::button)]'), $varian);
        }
        $kartu = $this->nodes($html, '//*[@data-preview-card]')[0];
        // Judul hanya ikut sebagai data-track-title (untuk pengukuran); tidak ada teks judul yang tampil di salinan kartu.
        $this->assertStringNotContainsString('Cuplikan Kelas Trainer', $kartu->textContent);
        $this->assertSame('Cuplikan Kelas Trainer', $this->nodes($html, '//*[@data-preview-card]//*[@data-preview-open]')[0]->getAttribute('data-track-title'));
        $this->assertCount(1, $this->nodes($html, '//*[@data-preview-card]//span[contains(@class,"truncate")][normalize-space(.)="Putar pratinjau kelas"]'));
    }

    // ------------------------------------------------------------ 11-12. urutan DOM

    public function test_urutan_dom_ponsel_tombol_beli_pemutar_flyer_lalu_kartu_promo(): void
    {
        $course = $this->course(flyer: true);
        $this->withPreview($course);
        $this->promo($course);

        $html = $this->html($course);

        $buy = $this->pos($html, 'data-buy-hero');
        $note = $this->pos($html, 'data-buy-note');
        $player = $this->pos($html, 'data-preview-card');
        $flyer = $this->pos($html, 'data-flyer-block');
        $promo = $this->pos($html, 'data-promo-card');
        $this->assertLessThan($note, $buy);
        $this->assertLessThan($player, $note);
        $this->assertLessThan($flyer, $player);
        $this->assertLessThan($promo, $flyer);

        $labels = $this->cardOrder($html);
        $this->assertSame('price', $labels[0]);
        $this->assertSame(['buy', 'note', 'preview', 'flyer', 'promo'], array_values(array_intersect($labels, ['buy', 'note', 'preview', 'flyer', 'promo'])));
        // Pemutar kartu hanya tampil di ponsel; blok flyer tetap naik ke atas di desktop (E20) tanpa tersentuh.
        $this->assertContains('lg:hidden', explode(' ', $this->nodes($html, '//*[@data-preview-card]')[0]->getAttribute('class')));
        $this->assertContains('lg:order-first', explode(' ', $this->nodes($html, '//*[@data-flyer-block]')[0]->getAttribute('class')));
    }

    public function test_urutan_hero_judul_subjudul_pemutar_lalu_baris_alumni(): void
    {
        $course = $this->course();
        $this->withPreview($course);

        $html = $this->html($course);

        $this->assertCount(1, $this->nodes($html, '//h1/following-sibling::p[1]/following-sibling::*[1][@data-preview-hero]'), 'pemutar langsung sesudah subjudul');
        $this->assertCount(1, $this->nodes($html, '//*[@data-preview-hero]/following-sibling::*[1][@data-alumni-network]'), 'baris alumni langsung sesudah pemutar');
        $kelas = explode(' ', $this->nodes($html, '//*[@data-preview-hero]')[0]->getAttribute('class'));
        foreach (['hidden', 'lg:block', 'mt-7', 'mb-[22px]', 'max-w-[680px]'] as $kelasHero) {
            $this->assertContains($kelasHero, $kelas);
        }
    }

    // ------------------------------------------------------------ 13. penanda dan aksesibilitas

    public function test_tombol_sungguhan_berlabel_dengan_penanda_stabil_target_besar_dan_cincin_fokus(): void
    {
        $course = $this->course();
        $this->withPreview($course);

        $html = $this->html($course);

        foreach (['hero', 'card'] as $varian) {
            $buttons = $this->nodes($html, '//*[@data-preview-'.$varian.']//*[@data-preview-open]');
            $this->assertCount(1, $buttons);
            $button = $buttons[0];
            $this->assertSame('button', $button->nodeName, 'tombol sungguhan: Enter dan Spasi menembakkan klik');
            $this->assertSame('button', $button->getAttribute('type'));
            // L-15: hero memuat judul di label (aria-label = label terlihat); kartu ponsel tetap label umum.
            $this->assertSame($varian === 'hero' ? 'Putar: Video 1' : 'Putar pratinjau kelas', $button->getAttribute('aria-label'));
            $this->assertSame(self::PREVIEW_ID, $button->getAttribute('data-video-id'));
            $this->assertSame('preview_play', $button->getAttribute('data-track'));
            $this->assertSame($varian, $button->getAttribute('data-track-source'));
            $this->assertContains('group', explode(' ', $button->getAttribute('class')));
            // Seluruh kotak 16:9 adalah target klik (absolute inset-0), dan kapsul label minimal 44 px.
            $this->assertContains('inset-0', explode(' ', $button->getAttribute('class')));
            $this->assertCount(1, $this->nodes($html, '//*[@data-preview-'.$varian.']//*[@data-preview-box]/button[@data-preview-open]'));
            $this->assertNotEmpty($this->nodes($html, '//*[@data-preview-'.$varian.']//button//span[contains(@class,"min-h-[44px]")]'));
            // Cincin fokus terlihat: elemen terpisah di atas gambar, tampil hanya saat :focus-visible pada tombol.
            $this->assertCount(1, $this->nodes($html, '//*[@data-preview-'.$varian.']//button/span[contains(@class,"group-focus-visible:opacity-100")][contains(@class,"ring-4")]'));
            // Dekoratif disembunyikan dari pembaca layar; nama tombol datang dari aria-label.
            $this->assertSame('', $this->nodes($html, '//*[@data-preview-'.$varian.']//img')[0]->getAttribute('alt'));
        }
    }

    // ------------------------------------------------------------ 14. sampul

    public function test_sampul_unggahan_admin_dipakai_di_srcset_dan_tanpa_poster_memakai_hqdefault(): void
    {
        $course = $this->course();
        $this->withPreview($course);

        $this->assertCount(2, $this->nodes($this->html($course), '//source[@srcset="'.self::POSTER.'"]'));

        // Tinjauan R-H5: putPublicFile() + tearDown() memulihkan poster.webp asli milik developer (bila ada) dan tidak meninggalkan direktori kosong.
        $this->putPublicFile('images/program/professional-trainer/poster.webp', 'RIFFxxxxWEBP');

        $html = $this->html($course);
        $this->assertCount(2, $this->nodes($html, '//source[@srcset="'.asset('images/program/professional-trainer/poster.webp').'"]'));
        $this->assertStringNotContainsString('ytimg.com', $html, 'sampul milik sendiri: tidak ada permintaan atau tautan ke i.ytimg.com');
        $this->assertCount(0, $this->nodes($html, '//img[@src="'.asset('images/program/professional-trainer/poster.webp').'"]'));
    }

    // ------------------------------------------------------------ 14b. URL sampul di-escape (audit mutasi M21)

    public function test_url_sampul_unggahan_berisi_tanda_kutip_di_escape_di_srcset_dan_tidak_menyuntik_atribut(): void
    {
        $course = $this->course();
        $this->withPreview($course);

        // Admin boleh mengisi jalur sampul bebas selama berkasnya ada di public/; nama berkas bisa memuat tanda kutip.
        $path = 'images/program-uji-l14/poster"onerror="alert(1)" x.webp';
        $this->putPublicFile($path, 'RIFFxxxxWEBP');
        $course->update(['page_content' => ['preview_poster' => $path]]);

        $html = $this->html($course);

        $sources = $this->nodes($html, '//*[@data-preview-open]//picture/source');
        $this->assertCount(2, $sources);
        foreach ($sources as $source) {
            // Tepat dua atribut (media, srcset) dan srcset utuh: tanda kutip di nama berkas tidak memutus atribut.
            $this->assertSame(2, $source->attributes->length, 'atribut tersuntik lewat nama berkas sampul');
            $this->assertSame(str_replace(' ', '%20', asset($path)), $source->getAttribute('srcset'));
        }
        $this->assertStringNotContainsString('onerror="alert(1)"', $html);
        $this->assertStringContainsString('poster&quot;onerror=&quot;alert(1)&quot;%20x.webp', $html);
    }

    public function test_url_sampul_dengan_spasi_dan_koma_dikodekan_agar_srcset_tidak_terpotong(): void
    {
        // Tinjauan R-H2: srcset memisahkan kandidat dengan koma dan deskriptor dengan spasi; jalur config yang diketik developer
        // (public/images/program/...) boleh memuat keduanya. Tanpa pengodean peramban memakai potongan sebelum koma/spasi dan sampul hilang.
        $course = $this->course();
        $this->withPreview($course);

        $path = 'images/program-uji-l14/poster dengan spasi, koma.webp';
        $this->putPublicFile($path, 'RIFFxxxxWEBP');
        $course->update(['page_content' => ['preview_poster' => $path]]);

        $html = $this->html($course);

        $diharapkan = asset('images/program-uji-l14/poster%20dengan%20spasi%2C%20koma.webp');
        $sources = $this->nodes($html, '//*[@data-preview-open]//picture/source');
        $this->assertCount(2, $sources);
        foreach ($sources as $source) {
            $srcset = $source->getAttribute('srcset');
            $this->assertSame($diharapkan, $srcset);
            $this->assertDoesNotMatchRegularExpression('/[\s,]/', $srcset, 'srcset satu kandidat tanpa spasi atau koma');
        }
        $this->assertStringNotContainsString('poster dengan spasi', $html);
    }

    // ------------------------------------------------------------ 14c. aksesibilitas tambahan (tinjauan F2, F3, F5)

    public function test_teks_terlihat_di_dalam_tombol_sama_dengan_aria_label_di_kedua_salinan(): void
    {
        // F3 (WCAG 2.5.3, label dalam nama), diubah L-15: judul tidak lagi ditimpakan di atas sampul sebagai saudara tombol. Judul ada di
        // label bawah hero ("Putar: {judul}"), dan aria-label = teks terlihat persis di KEDUA salinan: hero memuat judul, kartu ponsel
        // "Putar pratinjau kelas". Pemotongan judul panjang dilakukan CSS (truncate), jadi teks DOM dan aria-label tetap lengkap.
        $course = $this->course();
        $this->withPreview($course, title: 'Cuplikan Kelas Trainer');

        $html = $this->html($course);

        $diharapkan = ['hero' => 'Putar: Cuplikan Kelas Trainer', 'card' => 'Putar pratinjau kelas'];
        foreach ($diharapkan as $varian => $label) {
            $button = $this->nodes($html, '//*[@data-preview-'.$varian.']//*[@data-preview-open]')[0];
            $this->assertSame($label, $button->getAttribute('aria-label'));
            $this->assertSame($label, trim((string) preg_replace('/\s+/', ' ', $button->textContent)), $varian.': teks terlihat di dalam tombol harus persis aria-label');
            $this->assertCount(0, $this->nodes($html, '//*[@data-preview-'.$varian.']//*[@data-preview-box]/*[not(self::button)]'), $varian.': tidak ada judul di atas gambar');
            $this->assertCount(0, $this->nodes($html, '//*[@data-preview-'.$varian.']//span[contains(@class,"line-clamp-2")]'), $varian);
        }

        // Hero: label dipotong CSS (truncate + min-w-0) di dalam kapsul yang tingginya minimal 44 px dan tidak melebihi kotak.
        $teks = $this->nodes($html, '//*[@data-preview-hero]//button//span[contains(@class,"min-h-[44px]")]/span[contains(@class,"truncate")]');
        $this->assertCount(1, $teks);
        $this->assertContains('min-w-0', explode(' ', $teks[0]->getAttribute('class')));
        $kapsul = explode(' ', $this->nodes($html, '//*[@data-preview-hero]//button//span[contains(@class,"min-h-[44px]")]')[0]->getAttribute('class'));
        $this->assertContains('max-w-[calc(100%-2rem)]', $kapsul);
        $this->assertContains('min-h-[44px]', $kapsul);
        // Kotak tetap isolate (tes CSS pemutar mengunci kelasnya), dan judul tidak lagi menjadi elemen terpisah.
        $this->assertContains('isolate', explode(' ', $this->nodes($html, '//*[@data-preview-hero]//*[@data-preview-box]')[0]->getAttribute('class')));
    }

    public function test_fokus_keyboard_terlihat_juga_pada_mode_warna_paksa_dan_pada_sampul_terang(): void
    {
        // F2: pada mode warna paksa (Windows High Contrast) box-shadow dihapus, jadi cincin fokus (ring) hilang. Outline pada <button> sendiri
        // tidak menolong: di luar tepi ia terpotong overflow-hidden, di dalam tepi ia tertutup <img> (anak absolut). Maka outline transparan
        // (menjadi warna sistem pada mode itu) dipasang pada elemen cincin di atas gambar, 2 px di dalam tepi, di atas pita Canvas 6 px
        // supaya kontras pada sampul apa pun. Pada tampilan biasa outline transparan tidak terlihat.
        // F5: cincin putih saja nyaris tak terlihat pada sampul putih; lapis gelap di bawahnya menjaga kontras.
        $course = $this->course();
        $this->withPreview($course);

        $html = $this->html($course);

        foreach (['hero', 'card'] as $varian) {
            $ring = $this->nodes($html, '//*[@data-preview-'.$varian.']//button/span[contains(@class,"group-focus-visible:opacity-100")]');
            $this->assertCount(1, $ring);
            $kelasRing = explode(' ', $ring[0]->getAttribute('class'));
            foreach ([
                'ring-4', 'ring-inset', 'ring-white', 'shadow-[inset_0_0_0_7px_rgba(0,0,0,0.45)]',
                'group-focus-visible:outline', 'group-focus-visible:outline-2', 'group-focus-visible:-outline-offset-4', 'group-focus-visible:outline-transparent',
                'group-focus-visible:forced-colors:border-[6px]', 'group-focus-visible:forced-colors:border-[color:Canvas]',
            ] as $perlu) {
                $this->assertContains($perlu, $kelasRing, $varian.': cincin fokus dua lapis dengan outline untuk mode warna paksa');
            }
            // Cincin ada SESUDAH <picture> di DOM (dan absolut): tampil di atas gambar, tidak tertutup.
            $this->assertCount(1, $this->nodes($html, '//*[@data-preview-'.$varian.']//button/picture/following-sibling::span[contains(@class,"group-focus-visible:opacity-100")]'));
        }
    }

    public function test_segitiga_putar_mengikuti_warna_teks_agar_terbaca_pada_mode_warna_paksa(): void
    {
        // F2 (kosmetik): fill putih literal menjadi putih di atas lingkaran yang dipaksa putih pada mode warna paksa; currentColor ikut warna
        // teks yang dipaksa sistem. Pada tampilan biasa tetap putih (kelas text-white pada lingkaran dan kapsul).
        $course = $this->course();
        $this->withPreview($course);

        $html = $this->html($course);

        foreach (['hero', 'card'] as $varian) {
            $svgs = $this->nodes($html, '//*[@data-preview-'.$varian.']//button//svg');
            $this->assertCount(2, $svgs, 'lingkaran play dan kapsul label');
            foreach ($svgs as $svg) {
                $this->assertSame('currentColor', $svg->getAttribute('fill'));
                $this->assertContains('text-white', explode(' ', $svg->parentNode->getAttribute('class')), 'induk svg memberi warna putih pada tampilan biasa');
            }
        }
        $this->assertStringNotContainsString('fill="#FFFFFF"', (string) file_get_contents(resource_path('views/components/program/preview-player.blade.php')));
    }

    // ------------------------------------------------------------ 15. komponen modal lama sudah tiada

    public function test_komponen_modal_lama_dihapus_dan_tidak_dipakai_lagi(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/components/program/preview.blade.php'));
        $this->assertFileExists(resource_path('views/components/program/preview-player.blade.php'));

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/<x-program\.preview(?![-\w])/', (string) file_get_contents($file->getPathname()), $file->getPathname());
            $this->assertStringNotContainsString("components.program.preview'", (string) file_get_contents($file->getPathname()), $file->getPathname());
        }
    }

    public function test_komponen_tidak_merender_apa_pun_tanpa_data_pratinjau(): void
    {
        $html = trim(\Illuminate\Support\Facades\Blade::render('<x-program.preview-player :preview="null" variant="hero" /><x-program.preview-player :preview="null" variant="card" />'));

        $this->assertSame('', $html);
    }
}
