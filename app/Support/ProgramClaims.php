<?php

namespace App\Support;

use App\Models\Course;

/**
 * Paket E, aturan klaim bersyarat (bagian 7.3 instruksi): setiap klaim hanya tampil bila benar saat itu. Logikanya
 * ada di SATU tempat ini dan dipakai halaman program, ringkasan checkout, dan layar berhasil, supaya satu halaman
 * tidak menjanjikan hal yang tidak dijanjikan halaman lain.
 *
 * E11 mengisi klaim kode alumni; E6 melengkapi klaim lainnya (sertifikat, masa akses, bonus template, jejaring alumni).
 */
class ProgramClaims
{
    /**
     * Baris "Lulus e-learning? Dapatkan kode potongan {x}% ..." (blok perbandingan, ringkasan, layar berhasil).
     *
     * Tampil HANYA bila `alumni_discount_percent` terisi (> 0) DAN config program_pages.alumni_codes_redeemable
     * menyala (dinyalakan setelah E13 dan validasi di web utama siap; sebelum itu kode belum bisa ditukar, jadi
     * menjanjikannya melanggar aturan klaim).
     *
     * `discounted_price` hanya berisi angka bila harga program BNSP bisa dibaca dari `certification_price_label`;
     * bila tidak, kalimatnya tampil tanpa "jadi sekitar Rp…" (angka tidak pernah dikarang).
     *
     * @return array{percent: int, discounted_price: ?int}|null
     */
    public static function alumniDiscount(Course $course): ?array
    {
        $percent = (int) $course->alumni_discount_percent;

        if ($percent <= 0 || $percent > 50 || ! config('program_pages.alumni_codes_redeemable')) {
            return null;
        }

        $base = self::priceFromLabel($course->certification_price_label);

        return [
            'percent' => $percent,
            'discounted_price' => $base === null ? null : (int) round($base * (100 - $percent) / 100),
        ];
    }

    /**
     * Angka rupiah pertama pada teks harga bebas, mis. "mulai Rp2.025.000" -> 2025000. Null bila tidak ada angka
     * berawalan "Rp" yang bisa dibaca (mis. "Hubungi kami").
     */
    public static function priceFromLabel(?string $label): ?int
    {
        if ($label === null || preg_match('/Rp\.?\s*(\d{1,3}(?:\.\d{3})+|\d+)(?![\d,])/i', $label, $m) !== 1) {
            return null;
        }

        $amount = (int) str_replace('.', '', $m[1]);

        return $amount > 0 ? $amount : null;
    }

    /** "Rp1.822.500", tanpa spasi, seperti tulisan harga di desain. */
    public static function rupiah(int|float $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    /**
     * Tautan program BNSP di web utama dengan UTM tetap (E11 butir 2): utm_source=lms&utm_medium=program_page&
     * utm_campaign=<slug>. Parameter yang sudah ada di URL admin dipertahankan; UTM kita menimpa UTM sejenis.
     */
    public static function certificationUrl(Course $course, string $medium = 'program_page'): ?string
    {
        $url = trim((string) $course->related_certification_url);

        if ($url === '') {
            return null;
        }

        $fragment = '';
        if (($pos = strpos($url, '#')) !== false) {
            $fragment = substr($url, $pos);
            $url = substr($url, 0, $pos);
        }

        $query = [];
        if (($pos = strpos($url, '?')) !== false) {
            parse_str(substr($url, $pos + 1), $query);
            $url = substr($url, 0, $pos);
        }

        $query = array_merge($query, [
            'utm_source' => 'lms',
            'utm_medium' => $medium,
            'utm_campaign' => $course->slug,
        ]);

        return $url.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986).$fragment;
    }
}
