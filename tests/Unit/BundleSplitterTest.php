<?php

namespace Tests\Unit;

use App\Support\BundleSplitter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * L-6: fungsi pembagi bundle bersama (item_details Midtrans dan payload FMS). Murni, tanpa database.
 */
class BundleSplitterTest extends TestCase
{
    public function test_satu_kursus_membawa_seluruh_nominal(): void
    {
        $this->assertSame([150000], BundleSplitter::split(150000, 1));
        $this->assertSame([0], BundleSplitter::split(0, 1));
    }

    public function test_habis_dibagi_rata(): void
    {
        $this->assertSame([100000, 100000, 100000], BundleSplitter::split(300000, 3));
    }

    public function test_tidak_habis_dibagi_sisa_pembulatan_ke_item_pertama(): void
    {
        $this->assertSame([33334, 33333, 33333], BundleSplitter::split(100000, 3));
        $this->assertSame([100000, 100001], BundleSplitter::split(200001, 2));
    }

    public function test_harga_pecahan_dibagi_pada_nilai_mentah_dan_jumlahnya_terpotong(): void
    {
        // 99999.50 / 1 = 99999.5 dibulatkan 100000, selisih terhadap (int) 99999 = -1 ke item pertama.
        $this->assertSame([99999], BundleSplitter::split('99999.50', 1));
        $this->assertSame([99999], BundleSplitter::split(99999.5, 1));
        // 100000.50 / 3 = 33333.5 -> 33334 per item (100002), selisih -2 ke item pertama.
        $this->assertSame([33332, 33334, 33334], BundleSplitter::split('100000.50', 3));
    }

    public function test_nominal_sangat_kecil_memakai_pembagian_lantai_dan_tidak_pernah_negatif(): void
    {
        // Aturan pembulatan murni akan menghasilkan [-1, 1, 1, 1, 1].
        $this->assertSame([3, 0, 0, 0, 0], BundleSplitter::split(3, 5));
        $this->assertSame([1, 0, 0], BundleSplitter::split(1, 3));
        $this->assertSame([2, 1, 1], BundleSplitter::split(4, 3), 'tanpa nilai negatif aturan pembulatan tetap dipakai');
    }

    /** @return array<string, array{0: int|string}> */
    public static function nominalAcak(): array
    {
        return [
            'nol' => [0], 'satu' => [1], 'kecil' => [7], 'ganjil' => [99999], 'bulat' => [250000], 'besar' => [4999999],
            'pecahan .50' => ['99999.50'], 'pecahan .99' => ['10000.99'], 'pecahan .01' => ['10000.01'], 'teks bulat' => ['150000'],
        ];
    }

    #[DataProvider('nominalAcak')]
    public function test_jumlah_selalu_sama_dengan_nominal_bulat_dan_tidak_ada_nilai_negatif(int|string $total): void
    {
        foreach (range(1, 12) as $count) {
            $parts = BundleSplitter::split($total, $count);

            $this->assertCount($count, $parts);
            $this->assertSame((int) $total, array_sum($parts), "n={$count}");
            $this->assertGreaterThanOrEqual(0, min($parts), "n={$count}");
            $this->assertContainsOnly('int', $parts);
        }
    }

    public function test_jumlah_kursus_kurang_dari_satu_menghasilkan_daftar_kosong(): void
    {
        $this->assertSame([], BundleSplitter::split(100000, 0));
        $this->assertSame([], BundleSplitter::split(100000, -2));
    }

    public function test_nominal_negatif_diperlakukan_nol(): void
    {
        $this->assertSame([0, 0], BundleSplitter::split(-5000, 2));
    }

    public function test_diskon_dan_harga_daftar_dibagi_dengan_cara_sama_sehingga_net_berjumlah_gross(): void
    {
        // Cara payload FMS memakainya: list = gross + diskon, dua-duanya dibagi dengan fungsi yang sama.
        $gross = 233333;
        $discount = 66667;
        $list = BundleSplitter::split($gross + $discount, 3);
        $disc = BundleSplitter::split($discount, 3);
        $net = array_map(fn ($l, $d) => $l - $d, $list, $disc);

        $this->assertSame($gross + $discount, array_sum($list));
        $this->assertSame($discount, array_sum($disc));
        $this->assertSame($gross, array_sum($net));
    }
}
