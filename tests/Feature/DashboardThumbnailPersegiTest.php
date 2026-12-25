<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\CourseModule;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-12: thumbnail kursus (persegi 1:1) tampil utuh di dashboard peserta.
 *
 * Sebelum L-12 kotak gambar "Program aktif" memakai `h-full min-h-[10rem]` (melar mengikuti tinggi kartu) dan "Program selesai"
 * memakai `h-36`: keduanya bukan persegi sehingga flyer persegi terpotong. Tes ini mengunci bentuk kotaknya lewat kelas pada HTML
 * yang dirender (hanya view; tanpa perubahan logika). Keutuhan visual sebenarnya diperiksa dengan tangkapan layar di PR.
 */
class DashboardThumbnailPersegiTest extends TestCase
{
    use RefreshDatabase;
    use BuildsLmsFixtures;

    /** Satu kursus aktif dan satu kursus selesai (punya sertifikat), keduanya dengan thumbnail. */
    private function pesertaDenganDuaKursus(?string $thumbnailAktif = 'thumbnails/aktif.jpg', ?string $thumbnailSelesai = 'thumbnails/selesai.jpg'): array
    {
        $peserta = $this->makeUser('student');

        $aktif = $this->makeCourse(null, ['title' => 'Kursus Aktif Contoh', 'slug' => 'kursus-aktif-contoh', 'thumbnail' => $thumbnailAktif]);
        $selesai = $this->makeCourse(null, ['title' => 'Kursus Selesai Contoh', 'slug' => 'kursus-selesai-contoh', 'thumbnail' => $thumbnailSelesai]);

        foreach ([$aktif, $selesai] as $course) {
            $modul = CourseModule::factory()->create(['course_id' => $course->id, 'order' => 1]);
            Lesson::factory()->create(['module_id' => $modul->id, 'order' => 1, 'type' => 'text']);
            $this->enroll($peserta, $course);
        }

        Certificate::create([
            'user_id' => $peserta->id, 'course_id' => $selesai->id, 'certificate_code' => 'LMS-2026-12001', 'uuid' => (string) Str::uuid(),
            'status' => 'published', 'issued_at' => now()->subMonth(),
        ]);

        return [$peserta, $aktif, $selesai];
    }

    private function dashboardXpath(\App\Models\User $peserta): DOMXPath
    {
        $response = $this->actingAs($peserta)->get(route('dashboard'))->assertOk();

        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$response->getContent());
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /** Daftar kelas CSS sebuah elemen (kata utuh). */
    private function kelas(DOMElement $element): array
    {
        return preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [];
    }

    /** Tautan kotak gambar (<a>) milik kursus ber-slug tertentu: tautan ke kelas yang membungkus gambar atau blok gradien. */
    private function kotakGambar(DOMXPath $xpath, string $slug): DOMElement
    {
        $href = route('classroom.show', $slug);
        $hasil = $xpath->query('//a[@href="'.$href.'"][.//img[starts-with(@alt, "Thumbnail ")] or .//div[contains(@class, "from-maroon-200")]]');
        $this->assertSame(1, $hasil->length, "Tepat satu kotak gambar untuk {$slug}.");

        return $hasil->item(0);
    }

    public function test_kotak_gambar_program_aktif_dan_selesai_persegi_tanpa_h_36_dan_min_h_10rem(): void
    {
        [$peserta, $aktif, $selesai] = $this->pesertaDenganDuaKursus();
        $xpath = $this->dashboardXpath($peserta);

        foreach ([$aktif, $selesai] as $course) {
            $kotak = $this->kotakGambar($xpath, $course->slug);
            $kelas = $this->kelas($kotak);

            $this->assertContains('aspect-square', $kelas, "Kotak gambar {$course->title} harus persegi.");
            $this->assertNotContains('h-36', $kelas, "Kotak gambar {$course->title} tidak boleh h-36 (memotong atas-bawah).");
            $this->assertNotContains('min-h-[10rem]', $kelas);
            $this->assertNotContains('h-full', $kelas, 'Kotak tidak boleh melar mengikuti tinggi kartu.');

            $gambar = $xpath->query('.//img', $kotak);
            $this->assertSame(1, $gambar->length);
            $kelasGambar = $this->kelas($gambar->item(0));
            foreach (['h-full', 'w-full', 'object-cover'] as $perlu) {
                $this->assertContains($perlu, $kelasGambar, "Gambar harus {$perlu}.");
            }
            $this->assertNotContains('object-contain', $kelasGambar, 'object-contain meninggalkan pita kosong yang tidak seragam.');
        }
    }

    public function test_program_aktif_tidak_melar_di_desktop_dan_kecil_di_ponsel(): void
    {
        [$peserta, $aktif] = $this->pesertaDenganDuaKursus();
        $xpath = $this->dashboardXpath($peserta);

        $kelas = $this->kelas($this->kotakGambar($xpath, $aktif->slug));

        $this->assertContains('self-start', $kelas, 'Kotak tidak boleh melar mengikuti tinggi isi kartu.');
        $this->assertContains('w-36', $kelas, 'Di ponsel gambar persegi kecil, bukan selebar layar.');
        $this->assertContains('md:w-full', $kelas, 'Dari md ke atas gambar mengisi kolom 13rem.');
    }

    public function test_program_selesai_kecil_di_ponsel_dan_selebar_kartu_di_layar_lebar(): void
    {
        [$peserta, , $selesai] = $this->pesertaDenganDuaKursus();
        $xpath = $this->dashboardXpath($peserta);

        $kelas = $this->kelas($this->kotakGambar($xpath, $selesai->slug));

        $this->assertContains('w-36', $kelas);
        $this->assertContains('md:w-full', $kelas);
        $this->assertContains('shrink-0', $kelas, 'Kartu selesai adalah kolom flex setinggi baris grid; tanpa shrink-0 kotak menyusut dan tidak lagi persegi.');
    }

    public function test_peserta_tanpa_thumbnail_mendapat_blok_pengganti_persegi_tanpa_galat(): void
    {
        [$peserta, $aktif, $selesai] = $this->pesertaDenganDuaKursus(null, null);
        $xpath = $this->dashboardXpath($peserta);

        foreach ([$aktif, $selesai] as $course) {
            $kotak = $this->kotakGambar($xpath, $course->slug);

            $this->assertContains('aspect-square', $this->kelas($kotak));
            $pengganti = $xpath->query('.//div[contains(@class, "from-maroon-200")]', $kotak);
            $this->assertSame(1, $pengganti->length, 'Blok gradien pengganti tampil di dalam kotak persegi.');
            $this->assertSame(0, $xpath->query('.//img', $kotak)->length);
        }
    }

    public function test_hanya_kotak_gambar_yang_berubah_judul_dan_tombol_tetap_ada(): void
    {
        [$peserta, $aktif, $selesai] = $this->pesertaDenganDuaKursus();

        $this->actingAs($peserta)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Kursus Aktif Contoh')
            ->assertSee('Kursus Selesai Contoh')
            ->assertSee(route('classroom.show', $aktif->slug), false)
            ->assertSee(route('classroom.show', $selesai->slug), false);
    }

    public function test_admin_edit_kursus_menampilkan_teks_bantu_rasio_1_banding_1(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->makeCourse($admin, ['title' => 'Kursus Admin Contoh', 'slug' => 'kursus-admin-contoh']);

        $this->actingAs($admin)->get(route('admin.courses.edit', $course))
            ->assertOk()
            ->assertSee('Gunakan gambar persegi 1:1, misalnya 1080×1080 px. Gambar ini tampil di katalog, beranda, dan dashboard peserta.', false);
    }

    public function test_tidak_ada_validasi_rasio_gambar_lama_tetap_boleh(): void
    {
        $sumber = file_get_contents(base_path('app/Livewire/Admin/CourseEdit.php'));

        // Aturan unggahan thumbnail tidak mengandung batas rasio/dimensi (instruksi L-12: jangan menambah validasi rasio).
        $this->assertDoesNotMatchRegularExpression("/'thumbnail'\s*=>\s*'[^']*(dimensions|ratio)/i", $sumber);
        $this->assertStringNotContainsString('dimensions:', $sumber);
    }
}
