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

    /** Poin manfaat sertifikat. "(2 halaman)" hanya setelah E12 live (config program_pages.certificate_two_pages). */
    public static function certificateBenefit(): string
    {
        return 'Sertifikat penyelesaian ber-QR'.(config('program_pages.certificate_two_pages') ? ' (2 halaman)' : '');
    }

    /**
     * Masa akses sebagai kalimat pendek: "12 bulan", "tanpa batas waktu", atau "{n} hari".
     *
     * Sebelum E17 kolom `access_duration_days` belum ada: dipakai teks config (benar, karena akses saat ini tanpa
     * batas dan karenanya >= 12 bulan). Setelah E17, nilai dari kursus: null = tanpa batas, 365 = 12 bulan.
     * Kehadiran kolom dibaca dari atribut model yang sudah dimuat, tanpa kueri tambahan.
     */
    public static function accessDuration(Course $course): string
    {
        if (! array_key_exists('access_duration_days', $course->getAttributes())) {
            return (string) config('program_pages.access_text_default', '12 bulan');
        }

        $days = $course->getAttribute('access_duration_days');

        if ($days === null || (int) $days <= 0) {
            return 'tanpa batas waktu';
        }

        $days = (int) $days;

        return match (true) {
            $days === 365 => '12 bulan',
            $days % 30 === 0 => ($days / 30).' bulan',
            default => $days.' hari',
        };
    }

    /** Poin manfaat akses: "Akses materi 12 bulan — kapan saja, dari HP" atau "Akses tanpa batas waktu — ...". */
    public static function accessBenefit(Course $course): string
    {
        $duration = self::accessDuration($course);

        return ($duration === 'tanpa batas waktu' ? 'Akses tanpa batas waktu' : 'Akses materi '.$duration).' — kapan saja, dari HP';
    }

    /**
     * Tiga poin manfaat di kartu beli, ringkasan checkout, dan layar berhasil, dengan aturan 7.3:
     * sertifikat (tanpa "2 halaman" sebelum E12), akses (dari data kursus), dan bonus (HANYA bila kursus punya
     * pelajaran bonus yang terbit).
     *
     * @return list<string>
     */
    public static function benefits(Course $course, bool $hasBonus): array
    {
        $benefits = [self::certificateBenefit(), self::accessBenefit($course)];

        if ($hasBonus) {
            $benefits[] = 'Bonus paket template dokumen';
        }

        return $benefits;
    }

    /**
     * Jejaring alumni: teks dari config (pemilik bertanggung jawab atas kebenarannya) dan avatar HANYA dari foto
     * berizin yang berkasnya benar-benar ada di public/. Tanpa foto: teks saja.
     *
     * @return array{text: string, avatars: list<string>}|null
     */
    public static function alumniNetwork(): ?array
    {
        $text = trim((string) config('program_pages.alumni_network_text'));

        if ($text === '') {
            return null;
        }

        $avatars = [];
        foreach (array_slice((array) config('program_pages.alumni_avatars', []), 0, 4) as $path) {
            if (is_string($path) && $path !== '' && is_file(public_path($path))) {
                $avatars[] = asset($path);
            }
        }

        return ['text' => $text, 'avatars' => $avatars];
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
