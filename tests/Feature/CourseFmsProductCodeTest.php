<?php

namespace Tests\Feature;

use App\Livewire\Admin\CourseEdit;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-3: kode produk FMS per kursus (courses.fms_product_code, format EL-[program]-[level]) diisi admin di halaman edit kursus.
 * Kursus tanpa kode tetap sah (kolom nullable); keputusan "perlu ditinjau" untuk transaksinya ada di outbox, bukan di sini.
 */
class CourseFmsProductCodeTest extends TestCase
{
    use BuildsLmsFixtures;
    use RefreshDatabase;

    private function course(array $attributes = []): Course
    {
        return $this->makeCourse(null, $attributes + ['slug' => 'kursus-kode-produk']);
    }

    public function test_kolom_ada_nullable_dan_kosong_secara_bawaan(): void
    {
        $this->assertTrue(Schema::hasColumn('courses', 'fms_product_code'));

        $column = collect(Schema::getColumns('courses'))->firstWhere('name', 'fms_product_code');
        $this->assertTrue($column['nullable']);
        $this->assertNull($this->course()->fresh()->fms_product_code);
    }

    public function test_admin_mengisi_kode_produk_dan_formulir_menampilkannya_lagi(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course();

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])
            ->assertSet('fms_product_code', '')
            ->assertSee('Kode Produk FMS')
            ->set('fms_product_code', 'EL-PTOT-L4')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertSame('EL-PTOT-L4', $course->fresh()->fms_product_code);

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course->fresh()])->assertSet('fms_product_code', 'EL-PTOT-L4');
    }

    public function test_huruf_kecil_dan_spasi_di_ujung_dirapikan_menjadi_huruf_besar(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course();

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])
            ->set('fms_product_code', '  el-ptot-l4 ')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertSame('EL-PTOT-L4', $course->fresh()->fms_product_code);
    }

    /** @return array<string, array{0: string}> */
    public static function kodeSah(): array
    {
        return [
            'program dan level' => ['EL-PTOT-L4'],
            'satu segmen' => ['EL-A'],
            'angka' => ['EL-123'],
            'tiga segmen' => ['EL-PTOT-L4-V2'],
        ];
    }

    #[DataProvider('kodeSah')]
    public function test_format_yang_sah_diterima(string $code): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course();

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])
            ->set('fms_product_code', $code)->call('update')->assertHasNoErrors();

        $this->assertSame($code, $course->fresh()->fms_product_code);
    }

    /** @return array<string, array{0: string}> */
    public static function kodeTakSah(): array
    {
        return [
            'tanpa awalan EL' => ['PTOT-L4'],
            'hanya awalan' => ['EL'],
            'awalan tanpa isi' => ['EL-'],
            'berakhir tanda hubung' => ['EL-PTOT-'],
            'dua tanda hubung berurutan' => ['EL-PTOT--L4'],
            'garis bawah' => ['EL-PTOT_L4'],
            'spasi di tengah' => ['EL-PTOT L4'],
            'awalan lain' => ['XL-PTOT-L4'],
            'huruf non-ASCII' => ['EL-PTÖT-L4'],
            'terlalu panjang (65 karakter)' => ['EL-'.str_repeat('A', 62)],
        ];
    }

    #[DataProvider('kodeTakSah')]
    public function test_format_yang_salah_ditolak_dan_tidak_menyimpan_apa_pun(string $code): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course(['fms_product_code' => 'EL-LAMA']);

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])
            ->set('fms_product_code', $code)->call('update')->assertHasErrors('fms_product_code');

        $this->assertSame('EL-LAMA', $course->fresh()->fms_product_code);
    }

    public function test_kode_dikosongkan_menjadi_null_dan_kursus_tetap_sah(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course(['fms_product_code' => 'EL-PTOT-L4']);

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])
            ->set('fms_product_code', '   ')->call('update')->assertHasNoErrors();

        $this->assertNull($course->fresh()->fms_product_code);
        $this->assertSame('published', $course->fresh()->status);
    }

    public function test_instruktur_tidak_melihat_dan_tidak_bisa_mengubah_kode_produk(): void
    {
        $course = $this->course(['fms_product_code' => 'EL-PTOT-L4']);
        $instructor = $course->instructor;

        Livewire::actingAs($instructor)->test(CourseEdit::class, ['course' => $course->fresh()])
            ->assertDontSee('Kode Produk FMS')
            ->set('fms_product_code', 'EL-HASIL-UBAHAN')
            ->call('update');

        $this->assertSame('EL-PTOT-L4', $course->fresh()->fms_product_code);

        // Isian palsu yang tidak lolos format juga tidak menggagalkan simpan oleh instruktur (aturannya tidak berlaku baginya).
        Livewire::actingAs($instructor)->test(CourseEdit::class, ['course' => $course->fresh()])
            ->set('fms_product_code', 'bukan kode')
            ->call('update')
            ->assertHasNoErrors();
        $this->assertSame('EL-PTOT-L4', $course->fresh()->fms_product_code);
    }

    public function test_menyimpan_kursus_tanpa_menyentuh_kode_tidak_menghapus_kode_yang_ada(): void
    {
        $admin = $this->makeUser('admin');
        $course = $this->course(['fms_product_code' => 'EL-PTOT-L4']);

        Livewire::actingAs($admin)->test(CourseEdit::class, ['course' => $course])
            ->set('price', 175000)->call('update')->assertHasNoErrors();

        $this->assertSame('EL-PTOT-L4', $course->fresh()->fms_product_code);
        $this->assertEquals(175000, $course->fresh()->price);
    }
}
