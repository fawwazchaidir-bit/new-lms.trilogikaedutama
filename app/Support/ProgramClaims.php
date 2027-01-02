<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Lesson;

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
     * Klaim bersyarat (aturan 7.3) yang sedang TIDAK BOLEH ditulis di teks bebas admin (keputusan pemilik 17 Des 2026:
     * diblokir otomatis, bukan diserahkan ke tanggung jawab konten). Kondisinya dibaca dari sumber yang sama dengan
     * klaim di atas, jadi aturannya tetap satu tempat:
     *  - "sertifikat 2 halaman" / "sertifikat dua halaman": diblokir selama sertifikat 2 halaman (E12) belum aktif
     *    (config program_pages.certificate_two_pages);
     *  - "bonus": diblokir bila kursus belum punya pelajaran bonus (lessons.is_bonus) yang terbit;
     *  - "kode potongan/diskon/alumni", "potongan/diskon alumni": diblokir selama kode alumni belum bisa ditukar
     *    (config program_pages.alumni_codes_redeemable).
     * Bentuk penyangkalan ("tanpa bonus", "tidak ada bonus") lolos, sama dengan frasa terlarang lain.
     *
     * @param  int|list<int>|null  $courseIds  kursus tempat teks tampil; bonus dianggap ada bila SETIAP kursus itu punya
     *                                         pelajaran bonus (profil fasilitator tampil di semua kursus instrukturnya).
     *                                         Null/kosong: tidak ada kursus, jadi bonus dianggap belum ada.
     * @return array<string, array{pattern: string, reason: string}> pola PCRE (tanpa pembatas) beserta alasan galatnya,
     *                                                                dikunci nama klaim: two_pages, bonus, alumni_code
     */
    public static function blockedClaims(int|array|null $courseIds = null): array
    {
        $blocked = [];

        if (! config('program_pages.certificate_two_pages')) {
            $blocked['two_pages'] = [
                'pattern' => '(?:sertifikat\b[^.!?\n]{0,60}\b(?:2|dua) halaman|\b(?:2|dua) halaman[^.!?\n]{0,60}\bsertifikat)',
                'reason' => "Klaim 'sertifikat 2 halaman' baru boleh ditulis setelah sertifikat e-learning 2 halaman (E12) aktif.",
            ];
        }

        if (! self::everyCourseHasBonus($courseIds)) {
            $blocked['bonus'] = [
                'pattern' => '(?<!tanpa )(?<!tidak ada )(?<!bukan )\bbonus',
                'reason' => "Klaim 'bonus' baru boleh ditulis setelah pelajaran bonus terbit di kursus ini.",
            ];
        }

        if (! config('program_pages.alumni_codes_redeemable')) {
            $blocked['alumni_code'] = [
                'pattern' => '(?<!tanpa )(?<!tidak ada )(?<!bukan )\b(?:kode (?:potongan|diskon|alumni)|(?:potongan|diskon) alumni)',
                'reason' => "Klaim 'kode potongan/diskon alumni' baru boleh ditulis setelah kode alumni bisa ditukar di checkout (E13).",
            ];
        }

        return $blocked;
    }

    /**
     * Kursus punya pelajaran bonus yang terbit. Pelajaran tidak punya status terbit sendiri: yang tampil di halaman
     * program (ProgramPage::scanLessons) adalah pelajaran yang ada di modul kursus, jadi itu pula ukurannya di sini.
     *
     * @param  int|list<int>|null  $courseIds
     */
    public static function everyCourseHasBonus(int|array|null $courseIds): bool
    {
        $ids = array_values(array_unique(array_filter((array) $courseIds)));

        if ($ids === []) {
            return false;
        }

        $withBonus = Lesson::query()
            ->join('course_modules', 'course_modules.id', '=', 'lessons.module_id')
            ->where('lessons.is_bonus', true)
            ->whereIn('course_modules.course_id', $ids)
            ->distinct()
            ->count('course_modules.course_id');

        return $withBonus === count($ids);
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
     * L-4: aturan masa akses sebagai kalimat untuk calon pembeli: "Akses 12 bulan sejak pembelian". Tampil HANYA bila
     * courses.access_duration_days terisi (> 0); kursus tanpa batas waktu, atau sebelum kolomnya ada (E17), tidak
     * menampilkan apa pun (null). Dipakai di kartu beli halaman produk, ringkasan checkout, dan syarat pembelian.
     */
    public static function accessRule(?Course $course): ?string
    {
        if ($course === null || ! array_key_exists('access_duration_days', $course->getAttributes())) {
            return null;
        }

        if ((int) $course->getAttribute('access_duration_days') <= 0) {
            return null;
        }

        return 'Akses '.self::accessDuration($course).' sejak pembelian';
    }

    /**
     * L-4: aturan masa akses untuk beberapa kursus sekaligus (bundle). Semua kursus beraturan sama: kalimat itu; ada yang
     * berbeda atau sebagian tanpa batas: kalimat umum (lama tiap kelas tertera di halaman kelasnya); tidak ada yang
     * berbatas waktu: null.
     *
     * @param  iterable<Course>  $courses
     */
    public static function accessRuleForCourses(iterable $courses): ?string
    {
        $rules = [];
        foreach ($courses as $course) {
            $rules[] = self::accessRule($course);
        }

        $distinct = array_values(array_unique($rules));

        if ($rules === [] || $distinct === [null]) {
            return null;
        }

        if (count($distinct) === 1) {
            return $distinct[0];
        }

        return 'Masa akses tiap kelas dihitung sejak pembelian (lama akses tertera di halaman masing-masing kelas)';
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

    /**
     * Syarat program BNSP (teks bebas admin, `courses.certification_requirements`) sebagai daftar poin untuk kartu "Program terpisah"
     * di blok perbandingan, supaya tidak tampil sebagai satu paragraf panjang. Hanya penyajian: teks di database tidak diubah.
     *
     * Urutan aturan:
     *  1. Admin menulis SATU SYARAT PER BARIS: tiap baris satu poin, persis seperti ditulis.
     *  2. Satu baris saja: dipecah pada pemisah " · " atau "•" (bentuk contoh lama: "WNI min. 21 th · min. D3 atau SMA ..."), lalu
     *     pada batas KALIMAT: titik, tanda tanya, atau seru, spasi, lalu huruf besar, angka, kurung buka, atau tanda kutip.
     *  3. Titik singkatan yang lazim diikuti huruf besar atau angka dalam kalimat yang sama ("min. D3", "maks. 40", "No. KTP",
     *     "Rp. 1.000", "Dr. Ahmad", "Jl.", "s.d.") bukan batas kalimat; pecahannya digabung kembali. Singkatan yang sering
     *     MENGAKHIRI kalimat ("dll.", "dsb.", "th.", "SD.", inisial satu huruf) sengaja tidak dilindungi, sehingga kalimat
     *     berikutnya tetap menjadi poin sendiri. Nomor urut sebaris ("1. ... 2. ...") menjadi poin berurutan tanpa nomornya.
     *  4. Penanda daftar di awal poin ("-", "*", "•", "1.", "2)") dan awalan "Syarat:" dibuang (labelnya sudah ada di kartu).
     *     Poin tanpa huruf atau angka dibuang. Teks bukan UTF-8 yang sah tidak dipecah (satu poin).
     *
     * @return list<string> poin polos (belum di-escape; view memakai {{ }}), kosong bila tidak ada teks.
     */
    public static function requirementItems(?string $text): array
    {
        $text = trim((string) $text);

        if ($text === '') {
            return [];
        }

        // Teks rusak (bukan UTF-8): jangan dipecah; view meng-escape dan mengganti byte yang rusak.
        if (! mb_check_encoding($text, 'UTF-8')) {
            return [$text];
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), fn (string $line): bool => $line !== ''));

        if (count($lines) > 1) {
            // Aturan 1.
            $items = $lines;
        } else {
            // Aturan 2 dan 3.
            $abbreviation = '/(?<!\p{L})(?:min|maks|no|rp|dr|drs|ir|prof|mis|jl|hlm|tgl|s\.d)\.$/iu';
            $items = [];

            foreach (preg_split('/\s+[·•]\s+|\s*•\s*/u', $lines[0] ?? '') ?: [] as $part) {
                $pieces = preg_split('/(?<=[.!?])\s+(?=[\p{Lu}\p{N}(\[“‘"])/u', trim($part)) ?: [];
                $merged = [];

                foreach ($pieces as $piece) {
                    $last = count($merged) - 1;

                    // Singkatan di ujung potongan sebelumnya, atau nomor urut ("1.") yang berdiri sendiri: gabung dengan potongan berikutnya.
                    if ($last >= 0 && (preg_match($abbreviation, $merged[$last]) === 1 || preg_match('/^\d{1,2}[.)]$/', $merged[$last]) === 1)) {
                        $merged[$last] .= ' '.$piece;
                    } else {
                        $merged[] = $piece;
                    }
                }

                array_push($items, ...$merged);
            }
        }

        // Aturan 4.
        $items = array_map(fn (string $item): string => trim((string) preg_replace('/^\s*(?:[-*•·–—]|\d{1,2}[.)])(?:\s+|$)/u', '', $item)), $items);

        if ($items !== []) {
            $items[0] = trim((string) preg_replace('/^\s*syarat\s*:\s*/iu', '', $items[0]));
            // Awalan "Syarat:" sering diikuti nomor urut pertama ("Syarat: 1. Punya KTP").
            $items[0] = trim((string) preg_replace('/^\d{1,2}[.)](?:\s+|$)/u', '', $items[0]));
        }

        return array_values(array_filter($items, fn (string $item): bool => preg_match('/[\p{L}\p{N}]/u', $item) === 1));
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

        return $url === '' ? null : self::withUtm($url, $course, $medium);
    }

    /**
     * Tambahkan UTM tetap (utm_source=lms, utm_medium=$medium, utm_campaign=<slug kursus>) ke URL APA PUN. Query dan fragmen yang sudah
     * ada dipertahankan (UTM kita menimpa UTM sejenis). Satu-satunya pembuat UTM: dipakai tautan web utama (certificationUrl) dan
     * tautan cadangan `bnsp_certification_link` (E19), yang bisa berupa domain LSP.
     */
    public static function withUtm(string $url, Course $course, string $medium): string
    {
        $url = trim($url);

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
