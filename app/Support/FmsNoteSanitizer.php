<?php

namespace App\Support;

/**
 * L-7: pembersih catatan wajib pada tindakan admin outbox FMS. Catatan tampil di halaman admin dan tersimpan di riwayat tindakan,
 * dan aturan privasi melarang nama, email, dan NPWP pembeli di sana.
 *
 *  - ruang putih (termasuk baris baru) dilipat menjadi satu spasi lalu di-trim;
 *  - alamat email diganti "[email]";
 *  - deretan 15 atau 16 angka (boleh dipisah titik atau garis, format NPWP lama dan baru) diganti "[npwp]".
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
        $note = preg_replace('/[\w.+\-]+@[\w\-]+(\.[\w\-]+)+/u', '[email]', $note) ?? '';
        // 15 atau 16 angka berurutan, masing-masing boleh diikuti titik atau garis (01.234.567.8-901.000 atau 16 angka polos).
        $note = preg_replace('/(?<!\d)(?:\d[.\-]?){14,15}\d(?!\d)/u', '[npwp]', $note) ?? '';

        return trim((string) preg_replace('/\s+/u', ' ', $note));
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
