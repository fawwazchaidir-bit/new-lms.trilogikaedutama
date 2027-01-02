<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseEdit;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * Permintaan pemilik (2 Januari 2027): syarat program BNSP di kartu "Program terpisah · web utama" (halaman kursus) dibuat poin-poin;
 * sebagai satu paragraf panjang sulit dibaca. Pemecahan di ProgramClaims::requirementItems (tes unit), tampilan di sini.
 */
class ProgramSyaratBnspPoinTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private const TEKS_PEMILIK = 'Warga Negara Indonesia (WNI). Berusia minimal 21 tahun. Pendidikan minimal Diploma III (D3) semua jurusan Atau lulusan SMA/sederajat dengan pengalaman kerja minimal 3 tahun. Memiliki pengalaman mengajar, melatih, membimbing, atau menjadi fasilitator minimal 2 tahun. Pengalaman dapat berasal dari berbagai bidang, seperti guru, dosen, trainer, mentor, instruktur, coach, atau fasilitator.';

    private function kursus(?string $syarat): Course
    {
        return $this->makeCourse(null, [
            'title' => 'Professional Trainer',
            'slug' => 'professional-trainer',
            'price' => 299000,
            'related_certification_url' => 'https://trilogikaedutama.id/program/tot-level-4',
            'certification_price_label' => 'Rp1.999.000',
            'certification_requirements' => $syarat,
        ]);
    }

    /** Potongan kartu BNSP dari halaman kursus. */
    private function kartu(Course $course): string
    {
        $html = $this->get('/courses/'.$course->slug)->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<div data-compare-bnsp.*?<a href=[^>]*data-compare-bnsp-link#s', $html, $m), 'Kartu BNSP tidak ditemukan.');

        return $m[0];
    }

    /** @return list<string> */
    private function poin(string $kartu): array
    {
        $this->assertSame(1, preg_match('#<ul data-compare-requirements-list[^>]*>(.*?)</ul>#s', $kartu, $m), 'Daftar syarat tidak ditemukan.');
        preg_match_all('#<li>(.*?)</li>#s', $m[1], $li);

        return array_map(fn ($t) => html_entity_decode(trim($t), ENT_QUOTES), $li[1]);
    }

    public function test_teks_pemilik_tampil_sebagai_lima_poin_dengan_label_syarat(): void
    {
        $kartu = $this->kartu($this->kursus(self::TEKS_PEMILIK));

        $this->assertSame([
            'Warga Negara Indonesia (WNI).',
            'Berusia minimal 21 tahun.',
            'Pendidikan minimal Diploma III (D3) semua jurusan Atau lulusan SMA/sederajat dengan pengalaman kerja minimal 3 tahun.',
            'Memiliki pengalaman mengajar, melatih, membimbing, atau menjadi fasilitator minimal 2 tahun.',
            'Pengalaman dapat berasal dari berbagai bidang, seperti guru, dosen, trainer, mentor, instruktur, coach, atau fasilitator.',
        ], $this->poin($kartu));

        // Label "Syarat:" sekali, di luar daftar; bukan lagi kalimat "Syarat: Warga Negara ..." berurutan.
        $this->assertSame(1, substr_count($kartu, 'Syarat:'));
        $this->assertStringNotContainsString('Syarat: Warga', $kartu);
        $this->assertMatchesRegularExpression('#<span class="font-bold text-white">Syarat:</span>\s*<ul data-compare-requirements-list class="mt-1 list-disc pl-5 space-y-1">#', $kartu);
    }

    public function test_satu_syarat_tetap_satu_baris_tanpa_daftar(): void
    {
        $kartu = $this->kartu($this->kursus('WNI min. 21 th'));

        $this->assertStringContainsString('<li data-compare-requirements>Syarat: WNI min. 21 th</li>', $kartu);
        $this->assertStringNotContainsString('data-compare-requirements-list', $kartu);
    }

    public function test_admin_yang_menulis_satu_syarat_per_baris_dipatuhi(): void
    {
        $kartu = $this->kartu($this->kursus("Warga Negara Indonesia. Usia minimal 21 tahun\n- Pendidikan D3\r\n\n* Pengalaman mengajar 2 tahun"));

        $this->assertSame([
            'Warga Negara Indonesia. Usia minimal 21 tahun',
            'Pendidikan D3',
            'Pengalaman mengajar 2 tahun',
        ], $this->poin($kartu));
    }

    public function test_tanpa_syarat_kartu_tidak_memuat_label_atau_daftar(): void
    {
        foreach ([null, '   ', 'Syarat:'] as $nilai) {
            $kartu = $this->kartu($this->kursus($nilai));

            $this->assertStringNotContainsString('data-compare-requirements', $kartu, json_encode($nilai));
            $this->assertStringNotContainsString('Syarat:', $kartu, json_encode($nilai));
            Course::query()->delete();
        }
    }

    public function test_isian_admin_tetap_di_escape_di_dalam_daftar(): void
    {
        $kartu = $this->kartu($this->kursus("<script>alert(1)</script>\n<img src=x onerror=alert(2)> Usia 21."));
        $html = $kartu;

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertCount(2, $this->poin($kartu));
    }

    public function test_isi_database_tidak_diubah_oleh_penyajian(): void
    {
        $course = $this->kursus(self::TEKS_PEMILIK);

        $this->get('/courses/'.$course->slug)->assertOk();

        $this->assertSame(self::TEKS_PEMILIK, $course->fresh()->certification_requirements);
    }

    public function test_kelas_tailwind_daftar_sudah_ada_di_css_yang_di_commit(): void
    {
        $berkas = glob(base_path('public/build/assets/app-*.css'));
        $this->assertNotEmpty($berkas);
        $css = (string) file_get_contents($berkas[0]);

        foreach (['.list-disc{', '.pl-5{', '.space-y-1>', '.mt-1{', '.font-bold{', '.text-white{'] as $selektor) {
            $this->assertStringContainsString($selektor, $css, "CSS build tidak memuat $selektor: jalankan npm run build dan commit public/build.");
        }
    }

    public function test_field_admin_berupa_textarea_satu_syarat_per_baris_dan_tersimpan_dengan_baris_baru(): void
    {
        $course = $this->makeCourse(null, ['price' => 299000]);
        $admin = $this->makeUser('admin');

        $html = Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])->html();
        $this->assertMatchesRegularExpression('#<textarea[^>]*wire:model="certification_requirements"[^>]*id="certification_requirements"#', $html);
        $this->assertStringNotContainsString('<input type="text" wire:model="certification_requirements"', $html);
        $this->assertStringContainsString('satu syarat per baris', $html);

        Livewire::actingAs($admin)
            ->test(CourseEdit::class, ['course' => $course])
            ->set('related_certification_url', 'https://trilogikaedutama.id/program/tot')
            ->set('certification_requirements', "  Warga Negara Indonesia\nUsia minimal 21 tahun  \n")
            ->call('update')
            ->assertHasNoErrors();

        $this->assertSame("Warga Negara Indonesia\nUsia minimal 21 tahun", $course->fresh()->certification_requirements);
    }
}
