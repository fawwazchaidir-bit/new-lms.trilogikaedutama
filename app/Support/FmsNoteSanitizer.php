<?php

namespace App\Support;

/**
 * L-7: pembersih catatan wajib pada tindakan admin outbox FMS. Catatan tampil di halaman admin dan tersimpan di riwayat tindakan,
 * dan aturan privasi melarang nama, email, dan NPWP pembeli di sana.
 *
 *  - ruang putih (termasuk baris baru) dilipat menjadi satu spasi lalu di-trim;
 *  - alamat email diganti "[email]" (juga yang ditulis tersamar: spasi di sekitar @ atau titik, [at]/(at), [dot], @ lebar penuh);
 *  - deretan 15 atau 16 angka (boleh dipisah titik, garis, garis miring, atau spasi; NPWP lama dan baru, NIK) diganti "[npwp]";
 *  - nomor telepon (0, 62, atau +62 lalu 8 sampai 12 angka) diganti "[telepon]" (tinjauan SEC-3).
 *
 * NAMA orang tidak dapat dideteksi secara andal; halaman memberi petunjuk "jangan menulis nama, email, atau NPWP pembeli".
 * Catatan tidak pernah dicatat ke log.
 */
final class FmsNoteSanitizer
{
    public const MIN_LENGTH = 5;

    public const MAX_LENGTH = 500;

    /** Kode penolakan untuk catatan yang tidak sah. */
    public const EMPTY = 'catatan_kosong';

    public const TOO_LONG = 'catatan_terlalu_panjang';

    public static function clean(string $note): string
    {
        // Ruang putih dilipat LEBIH DULU supaya pola di bawah hanya berurusan dengan satu spasi biasa (tab, baris baru, dan spasi ganda
        // tidak menjadi cara menyelipkan pemisah).
        $note = trim((string) preg_replace('/\s+/u', ' ', $note));

        // Email, termasuk yang ditulis tersamar: spasi di sekitar @ atau titik bersekat spasi ("a @ b . com"), [at]/(at)/{at}, [dot]/(dot),
        // dan @ lebar penuh. Titik biasa di domain tidak boleh berspasi di depan: titik akhir kalimat sesudah email tidak ikut memakan
        // kata berikutnya.
        $note = preg_replace(
            '/[\w.+\-]+ ?(?:@|＠|\[at\]|\(at\)|\{at\}) ?[\w\-]+(?:(?:\.| \. | ?\[dot\] ?| ?\(dot\) ?| ?\{dot\} ?)[\w\-]+)+/iu',
            '[email]',
            $note
        ) ?? '';

        // 15 atau 16 angka (NPWP lama dan baru, NIK) dengan pemisah titik, garis, garis miring, atau satu spasi di antara angka.
        $note = preg_replace('/(?<!\d)(?:\d[.\-\/ ]?){14,15}\d(?!\d)/u', '[npwp]', $note) ?? '';

        // Nomor telepon Indonesia: awalan 0, 62, atau +62 lalu 8 sampai 12 angka (boleh dipisah titik, garis, atau satu spasi). Tidak
        // dicocokkan bila menempel pada huruf, angka, atau garis di depannya, supaya rujukan seperti TRX-20270112-0000000012345 utuh.
        $note = preg_replace('/(?<![\w\-])(?:\+?62|0)[. \-]?(?:\d[. \-]?){7,11}\d(?!\d)/u', '[telepon]', $note) ?? '';

        return trim($note);
    }

    /**
     * Kode penolakan untuk catatan yang SUDAH dibersihkan (clean), atau null bila sah: 5 sampai 500 karakter.
     */
    public static function problem(string $cleaned): ?string
    {
        $length = mb_strlen($cleaned);

        if ($length < self::MIN_LENGTH) {
            return self::EMPTY;
        }

        return $length > self::MAX_LENGTH ? self::TOO_LONG : null;
    }
}
