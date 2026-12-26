<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PromoCode;
use App\Support\ProgramPage;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesTestImages;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Paket E (E20): batas tinggi flyer di desktop sadar isi kartu. Kartu beli sticky harus muat di layar 900 px dan tombol beli tidak
 * boleh turun ke bawah lipatan; isi kartu yang lazim diisi admin (batch dan kuota, harga coret, catatan harga, pratinjau, promo,
 * in-house) memakan tinggi, jadi flyer memendek sesuai perkiraannya (ProgramPage::flyerReserve). Angka di bawah adalah hasil ukur
 * Chromium (lihat docs/paket-e/E20): kartu standar 457 px tanpa flyer dengan tautan in-house, 370 px tanpa.
 */
class ProgramFlyerReserveTest extends TestCase
{
    use BuildsLmsFixtures;
    use MakesTestImages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['program_pages.admin_whatsapp' => '', 'program_pages.inhouse_form' => false]);
    }

    private int $sequence = 0;

    private function course(array $attributes = [], bool $bonus = false, bool $preview = false): Course
    {
        $slug = $this->sequence++ === 0 ? 'professional-trainer' : 'professional-trainer-'.$this->sequence;
        $course = $this->makeCourse(null, array_merge(['title' => 'Professional Trainer', 'slug' => $slug, 'price' => 299000, 'thumbnail' => 'thumbnails/trainer.jpg'], $attributes));
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'v1-'.$course->id, 'type' => 'video', 'content' => $preview ? 'https://youtu.be/AbCdEfGhIjK' : 'x', 'duration' => 60, 'order' => 1, 'is_preview' => $preview]);

        if ($bonus) {
            Lesson::create(['module_id' => $module->id, 'title' => 'Bonus', 'slug' => 'b1-'.$course->id, 'type' => 'video', 'content' => 'x', 'duration' => 5, 'order' => 2, 'is_bonus' => true]);
        }

        Storage::disk('public')->put('thumbnails/trainer.jpg', $this->jpegBytes(1080, 1350, 92, 1500));

        return $course->fresh();
    }

    private function reserve(Course $course, int $promoCards = 0, ?string $promoCode = null): int
    {
        return (new ProgramPage($course->fresh(), false, $promoCode))->flyerReserve($promoCards);
    }

    private function promo(string $code, int $percent = 10): PromoCode
    {
        return PromoCode::create([
            'code' => $code, 'slug' => strtolower($code), 'name' => 'Promo '.$code, 'value' => $percent, 'is_percentage' => true,
            'is_active' => true, 'start_date' => now()->subDay(), 'end_date' => now()->addDays(5),
        ]);
    }

    // ------------------------------------------------------------ perkiraan isi kartu

    public function test_kartu_standar_tanpa_dan_dengan_tautan_in_house(): void
    {
        $course = $this->course();
        $this->assertSame(370, $this->reserve($course));

        config(['program_pages.admin_whatsapp' => '6281234567890']);
        $this->assertSame(457, $this->reserve($course), 'tautan in-house +87');

        config(['program_pages.admin_whatsapp' => '', 'program_pages.inhouse_form' => true]);
        $this->assertSame(457, $this->reserve($course), 'form in-house juga memakan tempat yang sama');
    }

    public function test_batch_dan_kuota_menambah_satu_kotak(): void
    {
        $this->assertSame(370 + 69, $this->reserve($this->course(['next_batch_at' => now()->addDays(10), 'seats_left' => 12])), 'batch + kuota');
    }

    public function test_batch_saja_atau_kuota_saja_lebih_pendek_dari_keduanya_dan_batch_lewat_tidak_dihitung(): void
    {
        $this->assertSame(370 + 49, $this->reserve($this->course(['seats_left' => 12])));
        $this->assertSame(370, $this->reserve($this->course(['next_batch_at' => now()->subDay(), 'seats_left' => 0])), 'batch yang sudah lewat dan kuota 0 tidak tampil');
    }

    public function test_harga_coret_hanya_dihitung_bila_lebih_mahal_dari_harga_kelas(): void
    {
        $this->assertSame(370 + 22, $this->reserve($this->course(['price_compare' => 999000])), 'harga coret');
        $this->assertSame(370, $this->reserve($this->course(['price_compare' => 100000])), 'harga coret lebih murah dari harga kelas tidak tampil');
    }

    public function test_catatan_harga_pendek_dan_panjang(): void
    {
        $this->assertSame(370 + 21, $this->reserve($this->course(['price_note' => 'Sekali bayar, akses 12 bulan'])));
        $this->assertSame(370 + 41, $this->reserve($this->course(['price_note' => 'Sekali bayar, akses 12 bulan penuh untuk semua materi dan pembaruan'])), 'membungkus jadi dua baris');
    }

    public function test_pratinjau_tidak_menambah_cadangan_dan_bonus_menambah_satu_manfaat(): void
    {
        // L-15: pemutar pratinjau ada di hero (desktop), bukan di kartu beli, jadi tidak menambah tinggi kartu (dulu +58 untuk tombol
        // pratinjau yang sudah dihapus L-14). Tanpa pratinjau dan dengan pratinjau sama persis.
        $tanpa = $this->reserve($this->course());
        $this->assertSame(370, $this->reserve($this->course([], preview: true)));
        $this->assertSame($tanpa, $this->reserve($this->course([], preview: true)));
        $this->assertSame(370 + 43, $this->reserve($this->course([], bonus: true)));
    }

    public function test_tiap_kartu_promo_menambah_tinggi_dan_peserta_terdaftar_tidak_melihatnya(): void
    {
        $course = $this->course();

        $this->assertSame(370 + 232, $this->reserve($course, 1));
        $this->assertSame(370 + 464, $this->reserve($course, 2));
        $this->assertSame(370, (new ProgramPage($course->fresh(), true))->flyerReserve(2), 'peserta terdaftar: tanpa kartu promo dan kotak batch');
    }

    public function test_promo_terpasang_menambah_baris_harga_asli_catatan_dan_batas_waktu(): void
    {
        $course = $this->course();
        $this->promo('HEMAT10');

        $this->assertSame(370 + 22 + 32 + 49, $this->reserve($course, 0, 'HEMAT10'));
    }

    public function test_kartu_kaya_sama_dengan_hasil_ukur_chromium(): void
    {
        $course = $this->course(['next_batch_at' => now()->addDays(10), 'seats_left' => 12, 'price_compare' => 999000, 'price_note' => 'Sekali bayar, akses 12 bulan'], preview: true);
        config(['program_pages.admin_whatsapp' => '6281234567890']);

        // 457 + 69 + 22 + 21 + 2 x 232 = 1033 (L-15: tanpa +58 tombol pratinjau; hasil ukur Chromium E20 1093 px memuatnya, dihitung ulang).
        // Angka ini TURUNAN dari rumus yang terkalibrasi, bukan ukuran baru kartu kaya: untuk kartu tanpa promo, sisa layar di bawah tombol Beli
        // terukur konstan 29 px di Chromium (L-15, tinjauan Z-5); kartu dua promo berada di lantai flyer 160 px sehingga tinggi flyernya tak teramati.
        $this->assertSame(1033, $this->reserve($course, 2));
    }

    // ------------------------------------------------------------ HTML

    private function img(string $html): \DOMElement
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $images = (new DOMXPath($dom))->query('//img[@data-flyer]');
        $this->assertSame(1, $images->length);

        return $images->item(0);
    }

    public function test_batas_tinggi_flyer_ada_di_img_dan_mengikuti_isi_kartu(): void
    {
        config(['program_pages.admin_whatsapp' => '6281234567890']);
        $course = $this->course();

        $img = $this->img($this->get('/courses/'.$course->slug)->assertOk()->getContent());

        $classes = explode(' ', $img->getAttribute('class'));
        $limit = array_values(array_filter($classes, fn (string $class) => str_starts_with($class, 'lg:max-h-')));
        $this->assertCount(1, $limit, 'tinggi flyer dibatasi di desktop (lg)');
        $this->assertStringContainsString('--flyer-reserve', $limit[0], 'batas memakai perkiraan isi kartu, bukan angka tetap');
        $this->assertStringContainsString('clamp(160px', $limit[0], 'lantai: flyer tidak pernah menciut di bawah 160 px');
        $this->assertStringContainsString('420px', $limit[0]);
        $this->assertSame('--flyer-reserve: 500px', $img->getAttribute('style'), 'kartu standar + in-house: 457 + 43 px ruang napas = 500 (400 px pada layar 900)');
    }

    public function test_kartu_penuh_memberi_flyer_batas_lebih_pendek_dan_kartu_promo_dihitung(): void
    {
        config(['program_pages.admin_whatsapp' => '6281234567890']);
        $course = $this->course(['next_batch_at' => now()->addDays(10), 'seats_left' => 12], preview: true);
        $promos = [$this->promo('HEMAT10'), $this->promo('BARU25', 25)];
        $course->promos()->sync(array_map(fn (PromoCode $promo) => $promo->id, $promos));

        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-promo-card'), 'dua kartu promo dirender');
        // 457 + 69 + 2 x 232 = 990, + 43 = 1033 px (L-15: tanpa +58 tombol pratinjau).
        $this->assertSame('--flyer-reserve: 1033px', $this->img($html)->getAttribute('style'));
    }

    public function test_kartu_promo_hanya_dikueri_sekali_walau_flyer_membutuhkan_jumlahnya(): void
    {
        $with = $this->course();
        $with->promos()->sync([$this->promo('HEMAT10')->id]);
        $without = $this->makeCourse(null, ['title' => 'Tanpa Flyer', 'slug' => 'tanpa-flyer', 'price' => 299000]);
        $module = CourseModule::create(['course_id' => $without->id, 'title' => 'Modul 1', 'order' => 1]);
        Lesson::create(['module_id' => $module->id, 'title' => 'Video 1', 'slug' => 'v1-'.$without->id, 'type' => 'video', 'content' => 'x', 'duration' => 60, 'order' => 1]);
        $without->promos()->sync([PromoCode::first()->id]);

        $count = function (string $slug): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/courses/'.$slug)->assertOk();
            $queries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'course_promo_code'))->count();
            DB::disableQueryLog();

            return $queries;
        };

        $this->assertSame($count('tanpa-flyer'), $count($with->slug), 'halaman dengan flyer tidak menambah kueri promo');
    }

    public function test_tanpa_flyer_tidak_ada_batas_tinggi_dan_tidak_ada_kesalahan_hitung(): void
    {
        $course = $this->course(['thumbnail' => null]);

        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();

        $this->assertStringNotContainsString('--flyer-reserve', $html);
        $this->assertStringNotContainsString('data-flyer', $html);
    }
}
