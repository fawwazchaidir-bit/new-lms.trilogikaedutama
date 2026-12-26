<?php

namespace Tests\Feature\Mobile;

use App\Models\CourseModule;
use App\Models\Lesson;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16c (butir 6): di HP kartu "Program aktif" (tempat tombol "Lanjutkan belajar") naik ke layar pertama dashboard peserta.
 *
 * Dulu sapaan, empat kotak angka, dan tiga tombol (semuanya di dalam <header>) mendorong kartu ke y=763 pada layar 640 px.
 * `order` hanya bekerja antar saudara, jadi di bawah `md` <header> dan pembungkus dalamnya dibuat `display: contents`
 * (max-md:contents) sehingga sapaan, kotak angka, dan tombol menjadi saudara kartu, lalu diurutkan dengan max-md:order-*.
 * DOM TIDAK berubah dan isi tidak ada yang dihapus; dari md ke atas tata letak identik (akar kembali `block space-y-8`).
 * Dampak pada urutan Tab/pembaca layar: urutan DOM tetap (sapaan, kotak angka, tombol, kartu); hanya letak visual di HP yang berbeda,
 * dan tautan "Lewati ke daftar program aktif" yang sudah ada tetap pertama. Posisi nyata (piksel) dibuktikan harness Chromium.
 *
 * Tinjauan: `order` saja tidak cukup. Kartu kursus setinggi ±700 px di HP (thumbnail persegi dikunci L-12), jadi tombol "Lanjutkan belajar"
 * kursus pertama tetap di y=1091 pada layar 640 px. Karena itu ditambah KARTU RINGKAS "Kelas prioritas" (hanya di bawah md; judul kelas,
 * progres, tombol "Lanjutkan kelas") tepat sesudah sapaan: memakai $nextCourse yang sama dengan "Langkah berikutnya", tanpa menghapus isi.
 */
class DashboardUrutanHpTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private function halaman(?int $jumlahKursus = 1): array
    {
        $peserta = $this->makeUser('student');
        for ($i = 1; $i <= $jumlahKursus; $i++) {
            $kursus = $this->makeCourse(null, ['title' => "Kursus Aktif $i", 'slug' => "kursus-aktif-$i"]);
            $modul = CourseModule::factory()->create(['course_id' => $kursus->id, 'order' => 1]);
            Lesson::factory()->create(['module_id' => $modul->id, 'order' => 1, 'type' => 'text']);
            $this->enroll($peserta, $kursus);
        }

        $html = $this->actingAs($peserta)->get(route('dashboard'))->assertOk()->getContent();
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return [$html, new DOMXPath($dom)];
    }

    private function satu(DOMXPath $xp, string $query): DOMElement
    {
        $hasil = $xp->query($query);
        $this->assertSame(1, $hasil->length, "Harus tepat satu elemen untuk: $query");

        return $hasil->item(0);
    }

    /** Daftar kelas (kata utuh). */
    private function kelas(DOMElement $el): array
    {
        return preg_split('/\s+/', trim($el->getAttribute('class'))) ?: [];
    }

    private function assertKelas(DOMElement $el, array $harus, string $nama): void
    {
        foreach ($harus as $k) {
            $this->assertContains($k, $this->kelas($el), "$nama: kelas '$k' hilang.");
        }
    }

    public function test_kelas_contents_dan_order_pada_elemen_yang_benar_dan_akar_flex_di_hp_block_di_md(): void
    {
        [, $xp] = $this->halaman();

        $akar = $this->satu($xp, '//div[@*[name()="wire:loading.remove"]]');
        $this->assertKelas($akar, ['flex', 'flex-col', 'gap-8', 'md:block', 'md:space-y-8'], 'akar');
        $this->assertNotContains('space-y-8', $this->kelas($akar), 'space-y-8 tanpa awalan md: akan menimpa gap flex di HP.');

        $header = $this->satu($xp, '//div[@*[name()="wire:loading.remove"]]/header');
        $this->assertKelas($header, ['max-md:contents'], 'header');

        $pembungkus = $this->satu($xp, '//div[@*[name()="wire:loading.remove"]]/header/div[contains(@class, "xl:flex-row")]');
        $this->assertKelas($pembungkus, ['max-md:contents'], 'pembungkus sapaan + angka');

        $sapaan = $this->satu($xp, '//h1/parent::div');
        $this->assertKelas($sapaan, ['max-md:order-1', 'max-md:rounded-3xl', 'max-md:border', 'max-md:p-5'], 'kartu sapaan');

        $angka = $this->satu($xp, '//p[normalize-space()="Jam belajar"]/ancestor::div[contains(@class, "grid-cols-2")][1]');
        $this->assertKelas($angka, ['max-md:order-4'], 'kotak angka');

        $tombol = $this->satu($xp, '//a[normalize-space()="Jelajahi program baru"]/parent::div');
        $this->assertKelas($tombol, ['max-md:order-5', 'max-md:mt-0'], 'tiga tombol');

        $ringkas = $this->satu($xp, '//*[@data-kelas-ringkas]');
        $this->assertKelas($ringkas, ['max-md:order-2', 'md:hidden'], 'kartu ringkas Kelas prioritas');

        $grid = $this->satu($xp, '//article[@id="program-aktif"]/parent::div');
        $this->assertKelas($grid, ['max-md:order-3'], 'grid program aktif + aside');

        $selesai = $this->satu($xp, '//article[@id="program-selesai"]');
        $this->assertKelas($selesai, ['max-md:order-6'], 'program selesai');

        // Dua blob dekoratif absolut tidak boleh melayang di leluhur ber-relative saat <header> menjadi contents.
        foreach ($xp->query('//div[@*[name()="wire:loading.remove"]]/header/div[contains(@class, "blur-3xl")]') as $blob) {
            $this->assertContains('max-md:hidden', $this->kelas($blob));
        }
    }

    public function test_semua_isi_dashboard_masih_ada_tidak_ada_yang_dihapus(): void
    {
        [$html] = $this->halaman();

        foreach (['Dashboard siswa', 'Halo,', 'Kamu bisa lihat progres', 'Program aktif', 'Program selesai', 'Jam belajar', 'Progres rata-rata',
            'Jelajahi program baru', 'Lihat program yang selesai', 'Buka pusat bantuan', 'Belajar sekarang', 'Tambah program',
            'Langkah berikutnya', 'Aksi cepat', 'Riwayat belajar', 'Lewati ke daftar program aktif', 'Kursus Aktif 1', 'Lanjutkan belajar'] as $teks) {
            $this->assertStringContainsString($teks, $html, "Teks '$teks' hilang dari dashboard.");
        }
    }

    public function test_urutan_dom_tidak_berubah_sapaan_angka_tombol_kartu_aside_selesai(): void
    {
        [$html] = $this->halaman();

        $urut = [
            'tautan lewati' => strpos($html, 'Lewati ke daftar program aktif'),
            'sapaan' => strpos($html, 'Dashboard siswa'),
            'kartu ringkas' => strpos($html, 'data-kelas-ringkas'),
            'kotak angka' => strpos($html, 'Progres rata-rata'),
            'tiga tombol' => strpos($html, 'Jelajahi program baru'),
            'kartu program aktif' => strpos($html, 'id="program-aktif"'),
            'aside' => strpos($html, 'Langkah berikutnya'),
            'program selesai' => strpos($html, 'id="program-selesai"'),
        ];
        foreach ($urut as $nama => $posisi) {
            $this->assertNotFalse($posisi, "$nama tidak ditemukan.");
        }
        $sebelumnya = -1;
        foreach ($urut as $nama => $posisi) {
            $this->assertGreaterThan($sebelumnya, $posisi, "Urutan DOM berubah di '$nama' (order hanya boleh mengubah letak visual, bukan DOM).");
            $sebelumnya = $posisi;
        }
    }

    public function test_frasa_lanjutkan_belajar_tidak_bertambah_dan_cta_di_hp_minimal_44px(): void
    {
        [$html, $xp] = $this->halaman(2);

        // Satu tombol per kursus aktif (tes lama menghitung frasa ini; jangan menaruhnya di aria-label/title/teks lain, juga bukan di kartu ringkas).
        $this->assertSame(2, substr_count($html, 'Lanjutkan belajar'));

        foreach ($xp->query('//a[normalize-space()="Lanjutkan belajar"]') as $a) {
            $this->assertContains('max-md:min-h-touch', $this->kelas($a), 'Tombol Lanjutkan belajar >= 44 px di HP.');
        }
        $this->assertContains('max-md:min-h-touch', $this->kelas($this->satu($xp, '//a[normalize-space()="Tambah program"]')));
        // `min-h-touch` = 44 px (tailwind.config.js minHeight.touch); jaga nilainya.
        $this->assertMatchesRegularExpression("/touch:\s*'44px'/", file_get_contents(base_path('tailwind.config.js')));
    }

    public function test_kartu_ringkas_kelas_prioritas_hanya_di_hp_dengan_judul_progres_dan_tombol_44px(): void
    {
        [$html, $xp] = $this->halaman(2);

        $kartu = $this->satu($xp, '//*[@data-kelas-ringkas]');
        $this->assertContains('md:hidden', $this->kelas($kartu), 'Kartu ringkas hanya untuk HP; desktop tidak berubah.');

        // Kelas yang sama dengan "Langkah berikutnya" ($nextCourse): tombolnya menuju kelas yang sama.
        $tautan = $xp->query('.//a', $kartu);
        $this->assertSame(1, $tautan->length, 'Satu tombol di kartu ringkas.');
        $tombol = $tautan->item(0);
        $prioritas = $this->satu($xp, '//a[normalize-space()="Buka kelas prioritas"]');
        $this->assertSame($prioritas->getAttribute('href'), $tombol->getAttribute('href'));
        $this->assertMatchesRegularExpression('~/courses/kursus-aktif-[12]/learn$~', $tombol->getAttribute('href'));

        $this->assertSame('Lanjutkan kelas', trim($tombol->textContent));
        $this->assertContains('min-h-touch', $this->kelas($tombol), 'Tombol di kartu ringkas >= 44 px.');
        $this->assertStringContainsString('Kelas prioritas', $kartu->textContent);
        $this->assertMatchesRegularExpression('/\b\d+%/', $kartu->textContent, 'Progres kelas tampil.');
        $this->assertMatchesRegularExpression('/Kursus Aktif [12]/', $kartu->textContent, 'Judul kelas tampil.');

        // Frasa yang dihitung tes lama tidak boleh muncul di kartu ringkas (EnrollmentRenewalWindowTest: tepat satu per kursus).
        $this->assertStringNotContainsString('Lanjutkan belajar', $kartu->textContent);
        $this->assertSame(2, substr_count($html, 'Lanjutkan belajar'));
    }

    public function test_tanpa_kelas_aktif_kartu_ringkas_tidak_tampil_dan_ajakan_menjelajah_tetap_ada(): void
    {
        [$html] = $this->halaman(0);

        $this->assertStringNotContainsString('data-kelas-ringkas', $html);
        $this->assertStringContainsString('Belum ada program aktif', $html);
        $this->assertStringContainsString('Jelajahi program', $html);
    }
}
