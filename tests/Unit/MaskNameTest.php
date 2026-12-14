<?php

namespace Tests\Unit;

use App\Support\MaskName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Paket D2: penyamaran nama pada pencarian sertifikat lewat nomor (keputusan pemilik, 12 Des 2026).
 *
 * Aturan: tiap kata (dipisah spasi) menyisakan huruf pertama dan terakhir, huruf di antaranya menjadi '*' satu per
 * huruf. Kata 2 huruf = huruf pertama + '*'; kata 1 huruf tidak berubah. Spasi (termasuk ganda, awal, akhir) tidak
 * digeser atau dihapus. Gelar yang diakhiri titik diperlakukan sebagai kata biasa.
 */
class MaskNameTest extends TestCase
{
    public static function contohDokumen(): array
    {
        return [
            'Andi Wijaya' => ['Andi Wijaya', 'A**i W****a'],
            'Fawwaz Chaidir' => ['Fawwaz Chaidir', 'F****z C*****r'],
            'satu kata' => ['Siti', 'S**i'],
            'dua huruf' => ['Al', 'A*'],
            'kata satu huruf tidak berubah' => ['Budi S', 'B**i S'],
            'beraksen (mb_*)' => ['Ünal Çelik', 'Ü**l Ç***k'],
        ];
    }

    public static function tepi(): array
    {
        return [
            'spasi ganda dipertahankan' => ['Andi  Wijaya', 'A**i  W****a'],
            'spasi awal dan akhir dipertahankan' => ['  Andi Wijaya ', '  A**i W****a '],
            'hanya spasi' => ['   ', '   '],
            'string kosong' => ['', ''],
            'tab dan NBSP juga pemisah, tidak ikut disamarkan' => ["Andi\tWijaya\u{00A0}Putra", "A**i\tW****a\u{00A0}P***a"],
            'huruf besar-kecil dipertahankan' => ['ANDI wiJAYA', 'A**I w****A'],
            'apostrof satu kata biasa' => ["O'Brien", 'O*****n'],
            'tanda hubung satu kata biasa' => ['Siti-Aminah', 'S*********h'],
            'gelar berakhir titik = kata biasa' => ['Dr. Andi, S.Kom.', 'D*. A***, S****.'],
            'tiga huruf' => ['Ali', 'A*i'],
            'huruf Kiril' => ['Иван Петров', 'И**н П****в'],
            'CJK per karakter' => ['王小明', '王*明'],
            'emoji per karakter' => ['😀😀😀', '😀*😀'],
            'emoji dua karakter' => ['😀😀', '😀*'],
            'emoji urutan ZWJ dihitung satu huruf' => ["\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}", "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}"],
            'bendera (dua penunjuk wilayah) satu huruf' => ["\u{1F1EE}\u{1F1E9}\u{1F1EE}\u{1F1E9}", "\u{1F1EE}\u{1F1E9}*"],
            'emoji dengan penentu warna kulit' => ["\u{1F44B}\u{1F3FD}\u{1F44B}\u{1F3FD}", "\u{1F44B}\u{1F3FD}*"],
            'aksen tergabung (NFD) tidak terpecah' => ["Zoe\u{0308}", "Z*e\u{0308}"],
            'nama beraksen NFD lengkap' => ["U\u{0308}nal", "U\u{0308}**l"],
        ];
    }

    #[DataProvider('contohDokumen')]
    public function test_examples_from_the_owner_decision(string $asli, string $hasil): void
    {
        $this->assertSame($hasil, MaskName::make($asli));
    }

    #[DataProvider('tepi')]
    public function test_edge_cases(string $asli, string $hasil): void
    {
        $this->assertSame($hasil, MaskName::make($asli));
    }

    public function test_null_becomes_empty_string(): void
    {
        $this->assertSame('', MaskName::make(null));
    }

    public function test_invalid_utf8_never_throws_and_never_returns_broken_bytes(): void
    {
        $hasil = MaskName::make("Andi \xC3\x28 Wijaya");

        $this->assertTrue(mb_check_encoding($hasil, 'UTF-8'));
        $this->assertStringNotContainsString('Wijaya', $hasil);
    }

    #[DataProvider('contohDokumen')]
    public function test_middle_letters_never_survive(string $asli): void
    {
        $hasil = MaskName::make($asli);

        foreach (preg_split('/\s+/u', $asli) as $kata) {
            $huruf = preg_split('//u', $kata, -1, PREG_SPLIT_NO_EMPTY);
            if (count($huruf) < 3) {
                continue;
            }
            $tengah = implode('', array_slice($huruf, 1, -1));
            $this->assertStringNotContainsString($tengah, $hasil);
        }
        $this->assertSame(mb_strlen($asli), mb_strlen($hasil), 'panjang (huruf) tidak berubah');
    }
}
