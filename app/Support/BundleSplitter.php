<?php

namespace App\Support;

/**
 * L-6: SATU fungsi pembagi nominal bundle ke kursus-kursusnya, dipakai bersama oleh pembuat item_details Midtrans
 * (CheckoutService::findOrCreateBundleTransaction) dan pembuat payload FMS, supaya tagihan Midtrans dan penjualan
 * di FMS selalu sama dan tidak memicu AMOUNT_MISMATCH.
 *
 * Aturan (sama dengan item_details bundle sebelum fungsi ini ada; kontrak LMS-FMS v1 bagian 3, A3):
 *  - tiap item = (int) round(nominal / n), dihitung pada nilai MENTAH (harga pecahan 99999.50 tidak dibulatkan dulu);
 *  - selisih terhadap (int) nominal (bisa negatif) ditambahkan ke item PERTAMA, jadi jumlah item SELALU = (int) nominal.
 *
 * Satu tambahan: bila aturan di atas menghasilkan nilai negatif (hanya pada nominal sangat kecil terhadap jumlah kursus,
 * mis. 3 untuk 5 kursus: [-1, 1, 1, 1, 1]), dipakai pembagian lantai dengan sisa ke item pertama ([3, 0, 0, 0, 0]).
 * Tidak pernah ada item negatif.
 */
final class BundleSplitter
{
    /**
     * @param  int|float|string  $total  nominal rupiah; boleh pecahan atau teks desimal ("99999.50"). Nominal negatif diperlakukan 0.
     * @param  int  $count  jumlah kursus (item); kurang dari 1 menghasilkan daftar kosong
     * @return list<int> satu nilai per item (tidak pernah negatif), berjumlah (int) $total
     */
    public static function split(int|float|string $total, int $count): array
    {
        if ($count < 1) {
            return [];
        }

        $target = max(0, (int) $total);
        $each = (int) round(max(0, (float) $total) / $count);

        $parts = array_fill(0, $count, $each);
        $parts[0] += $target - $each * $count;

        if (min($parts) >= 0) {
            return $parts;
        }

        $base = intdiv($target, $count);
        $parts = array_fill(0, $count, $base);
        $parts[0] += $target - $base * $count;

        return $parts;
    }
}
