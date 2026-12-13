<?php

namespace App\Support;

/**
 * Paket D2: penyamaran nama untuk pencarian sertifikat lewat NOMOR (keputusan pemilik, 12 Des 2026).
 *
 * Nomor sertifikat berurutan (LMS-YYYY-NNNNN) mudah ditebak, jadi hasil pencarian lewat nomor tidak boleh
 * membuka nama lengkap pemegang. Aturan (bukan contoh bebas):
 * - tiap kata dipisah spasi; spasi (ganda, awal, akhir, tab, NBSP) dipertahankan apa adanya;
 * - huruf pertama dan huruf terakhir tetap, huruf di antaranya menjadi `*` satu per huruf;
 * - kata dua huruf = huruf pertama + `*`; kata satu huruf tidak berubah;
 * - huruf besar/kecil dipertahankan; gelar yang berakhir titik ("Dr.", "S.Kom.") diperlakukan sebagai kata biasa;
 * - apostrof dan tanda hubung bukan pemisah ("O'Brien" dan "Siti-Aminah" masing-masing satu kata).
 *
 * "Huruf" dihitung per code point lewat fungsi mb_* (bukan byte), lalu tanda gabung (aksen tergabung/NFD,
 * penyambung ZWJ beserta pasangannya, penentu warna kulit emoji, bendera) dilekatkan ke huruf sebelumnya supaya
 * tidak terpecah. Sengaja tidak memakai `\X` PCRE: hasilnya berbeda antarversi PCRE di hosting. Untuk teks NFC
 * biasa hasilnya identik dengan `mb_substr`.
 *
 * Contoh: "Andi Wijaya" -> "A**i W****a", "Ünal Çelik" -> "Ü**l Ç***k".
 */
final class MaskName
{
    public static function make(?string $name): string
    {
        if ($name === null || $name === '') {
            return '';
        }

        // Byte rusak diganti '?' sebelum diproses supaya preg /u tidak gagal dan keluaran selalu UTF-8 sah.
        $name = mb_scrub($name, 'UTF-8');

        // [^\s]+ = satu kata; pemisah (spasi dalam bentuk apa pun) tidak disentuh sama sekali.
        $hasil = preg_replace_callback('/\S+/u', fn (array $m) => self::maskWord($m[0]), $name);

        return $hasil ?? '';
    }

    /** @return list<string> */
    private static function letters(string $word): array
    {
        $huruf = [];
        $lekat = false;     // huruf berikutnya melekat ke sebelumnya (setelah ZWJ)
        $bendera = false;   // penunjuk wilayah pertama sudah terbaca, menunggu pasangannya

        foreach (mb_str_split($word, 1, 'UTF-8') as $cp) {
            $ordinal = mb_ord($cp, 'UTF-8');
            $penunjuk = $ordinal >= 0x1F1E6 && $ordinal <= 0x1F1FF;
            $tandaGabung = $ordinal === 0x200D                                  // ZWJ
                || ($ordinal >= 0x1F3FB && $ordinal <= 0x1F3FF)                 // penentu warna kulit emoji
                || ($ordinal >= 0xE0020 && $ordinal <= 0xE007F)                 // tag (bendera subdivisi)
                || preg_match('/^\p{M}$/u', $cp) === 1;                         // aksen/tanda gabung

            if ($huruf !== [] && ($lekat || $tandaGabung || ($penunjuk && $bendera))) {
                $huruf[count($huruf) - 1] .= $cp;
                $bendera = false;
            } else {
                $huruf[] = $cp;
                $bendera = $penunjuk;
            }
            $lekat = $ordinal === 0x200D;
        }

        return $huruf;
    }

    private static function maskWord(string $word): string
    {
        $huruf = self::letters($word);
        $n = count($huruf);

        if ($n <= 1) {
            return $word;
        }
        if ($n === 2) {
            return $huruf[0] . '*';
        }

        return $huruf[0] . str_repeat('*', $n - 2) . $huruf[$n - 1];
    }
}
