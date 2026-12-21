<?php

namespace App\Support;

use App\Models\Course;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Paket E (E20): flyer di halaman program. Satu sumber kebenaran untuk "gambar apa yang tampil" dan untuk pencatatan datanya.
 *
 * Urutan sumber: isian admin "Flyer program" > `courses.thumbnail` > tidak ada (tanpa elemen, tanpa gambar pengganti).
 *
 * Penyimpanan (konsisten dengan E5: `courses.page_content`, JSON; tanpa migrasi):
 *  - `flyer`          jalur unggahan admin (`storage/program/{id}/flyer/...`)
 *  - `flyer_alt`      teks alternatif (bawaan judul kursus)
 *  - `flyer_width`, `flyer_height`  ukuran berkas asli (dari getimagesize), untuk atribut width/height
 *  - `flyer_web`      salinan WebP unggahan: {path, width, height}; tidak ada bila salinan tidak dibuat/tidak lebih ringan
 *  - `flyer_thumb`    catatan salinan untuk thumbnail: {source, signature, width, height, web: {path, width, height}|null}.
 *                     `source` = nilai `courses.thumbnail` saat salinan dibuat; `signature` = ukuran + waktu ubah berkasnya. Bila
 *                     thumbnail diganti ATAU berkasnya ditimpa di jalur yang sama (mis. lewat File Manager), catatan basi dan
 *                     DIABAIKAN (halaman memakai berkas asli sampai salinan dibuat ulang: otomatis saat thumbnail disimpan lewat
 *                     admin, atau `php artisan program:flyers` yang dijalankan MANUAL; tidak ada jadwal yang diandalkan, produksi
 *                     belum memasang `schedule:run`). `web` null = berkas asli sudah cukup ringan (dicatat supaya perintah idempoten).
 *                     Ditulis oleh ProgramFlyerCopies (transaksi + baca-ulang terkunci, hanya kunci ini).
 *
 * Semua berkas salinan dan unggahan ada di `program/{id}/flyer/`: hanya folder itu yang pernah ditulis atau dihapus. Berkas
 * thumbnail asli tidak pernah diubah atau dihapus oleh kode ini.
 */
final class ProgramFlyer
{
    /** Kunci `page_content` milik fitur ini; bukan "isi halaman" (tidak dihitung ProgramContent::hasOwnContent). */
    public const KEYS = ['flyer', 'flyer_alt', 'flyer_width', 'flyer_height', 'flyer_web', 'flyer_thumb'];

    /** Kunci milik unggahan admin (catatan salinan thumbnail `flyer_thumb` dikelola sistem: perintah dan hook admin, bukan isian admin). */
    public const UPLOAD_KEYS = ['flyer', 'flyer_alt', 'flyer_width', 'flyer_height', 'flyer_web'];

    public static function directory(int $courseId): string
    {
        return ProgramUploads::directory($courseId, 'flyer');
    }

    /** Awalan jalur `storage/program/{id}/flyer/`: satu-satunya tempat berkas flyer ditulis/dihapus. */
    public static function prefix(int $courseId): string
    {
        return ProgramUploads::prefix($courseId, 'flyer');
    }

    /**
     * Flyer yang tampil, atau null bila tidak ada. `url` = yang dirender (salinan WebP bila ada, selain itu berkas asli);
     * `full_url` = berkas asli (tautan klik); `width`/`height` = ukuran berkas di `url`.
     *
     * @return array{url: string, full_url: string, width: int, height: int, alt: string, source: 'upload'|'thumbnail', optimized: bool}|null
     */
    public static function resolve(Course $course): ?array
    {
        $content = is_array($course->page_content) ? $course->page_content : [];

        return self::uploaded($course, $content) ?? self::fromThumbnail($course, $content);
    }

    /** @param  array<string, mixed>  $content */
    private static function uploaded(Course $course, array $content): ?array
    {
        $path = $content['flyer'] ?? null;

        if (! is_string($path) || ! str_starts_with($path, self::prefix($course->id))) {
            return null;
        }

        $full = ProgramContent::image($path);

        if ($full === null) {
            return null; // berkas hilang: jatuh ke thumbnail
        }

        $alt = trim((string) ($content['flyer_alt'] ?? ''));

        return self::build($course, $full, self::size($content['flyer_width'] ?? null, $content['flyer_height'] ?? null, substr($path, 8)),
            $content['flyer_web'] ?? null, $alt !== '' ? $alt : (string) $course->title, 'upload');
    }

    /** @param  array<string, mixed>  $content */
    private static function fromThumbnail(Course $course, array $content): ?array
    {
        $thumb = self::thumbnailPath($course);

        if ($thumb === null) {
            return null;
        }

        $full = ProgramContent::image('storage/'.$thumb);

        if ($full === null) {
            return null;
        }

        $record = $content['flyer_thumb'] ?? null;
        $current = self::recordIsCurrent($record, $thumb);

        return self::build($course, $full,
            self::size($current ? ($record['width'] ?? null) : null, $current ? ($record['height'] ?? null) : null, $thumb),
            $current ? ($record['web'] ?? null) : null, (string) $course->title, 'thumbnail');
    }

    /**
     * Tanda tangan berkas thumbnail (ukuran + waktu ubah): berubah bila isi berkas ditimpa di jalur yang sama. Null bila bukan
     * berkas biasa (tidak ada, atau folder) atau tidak terbaca.
     */
    public static function signature(string $diskPath): ?string
    {
        try {
            $disk = Storage::disk('public');

            return $disk->fileExists($diskPath) ? $disk->size($diskPath).'-'.$disk->lastModified($diskPath) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Catatan `flyer_thumb` masih berlaku untuk thumbnail ini? Jalur harus sama, dan bila catatan menyimpan `signature` berkas
     * saat ini harus cocok (berkas ditimpa = basi). Catatan tanpa `signature` tidak bisa diperiksa dan dianggap berlaku.
     */
    public static function recordIsCurrent(mixed $record, string $thumb): bool
    {
        if (! is_array($record) || ($record['source'] ?? null) !== $thumb) {
            return false;
        }

        return ! array_key_exists('signature', $record) || $record['signature'] === self::signature($thumb);
    }

    /**
     * @param  array{0: int, 1: int}|null  $size  ukuran berkas asli; null = berkas tidak terbaca sebagai gambar
     * @param  mixed  $web  catatan salinan {path, width, height}
     */
    private static function build(Course $course, string $full, ?array $size, mixed $web, string $alt, string $source): ?array
    {
        if ($size === null) {
            return null; // ada di disk tetapi bukan gambar yang bisa dibaca: lebih baik tanpa elemen daripada gambar rusak
        }

        $url = $full;
        [$width, $height] = $size;
        $optimized = false;

        if (is_array($web) && is_string($web['path'] ?? null) && str_starts_with($web['path'], self::prefix($course->id))) {
            $webUrl = ProgramContent::image($web['path']);
            $webSize = self::size($web['width'] ?? null, $web['height'] ?? null, null);

            if ($webUrl !== null && $webSize !== null) {
                $url = $webUrl;
                [$width, $height] = $webSize;
                $optimized = true;
            }
        }

        return ['url' => $url, 'full_url' => $full, 'width' => $width, 'height' => $height, 'alt' => $alt, 'source' => $source, 'optimized' => $optimized];
    }

    /**
     * Ukuran dari catatan bila sah; kalau tidak, dibaca dari berkas ($diskPath) dengan getimagesize. Null bila keduanya gagal.
     *
     * @return array{0: int, 1: int}|null
     */
    private static function size(mixed $width, mixed $height, ?string $diskPath): ?array
    {
        if (is_int($width) && is_int($height) && $width > 0 && $height > 0) {
            return [$width, $height];
        }

        return $diskPath !== null ? self::dimensions($diskPath) : null;
    }

    /**
     * Lebar dan tinggi berkas di disk publik SEBAGAIMANA TAMPIL (JPEG dengan orientasi EXIF 5-8 ditukar: browser memutarnya),
     * null bila bukan gambar yang terbaca.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function dimensions(string $diskPath): ?array
    {
        try {
            $path = Storage::disk('public')->path($diskPath);
            $info = @getimagesize($path);

            if (! is_array($info) || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
                return null;
            }

            $swap = ($info[2] ?? null) === IMAGETYPE_JPEG
                && FlyerOptimizer::orientation((string) @file_get_contents($path, false, null, 0, FlyerOptimizer::EXIF_SCAN_BYTES)) >= 5;
        } catch (Throwable) {
            return null;
        }

        return $swap ? [(int) $info[1], (int) $info[0]] : [(int) $info[0], (int) $info[1]];
    }

    /**
     * Jalur relatif thumbnail di disk publik (mis. "thumbnails/a.jpg"), atau null bila kosong atau bukan berkas lokal. Thumbnail
     * berupa URL luar tidak bisa diperiksa atau dioptimalkan, jadi tidak dipakai sebagai flyer.
     */
    public static function thumbnailPath(Course $course): ?string
    {
        $thumb = trim((string) $course->thumbnail);

        if ($thumb === '' || str_contains($thumb, '://') || str_starts_with($thumb, '//') || str_starts_with($thumb, '/')
            || str_contains($thumb, '..') || str_contains($thumb, '\\') || str_contains($thumb, "\0")) {
            return null;
        }

        return $thumb;
    }

    /**
     * Hapus berkas unggahan flyer (asli + salinan WebP) milik kursus dan kembalikan $content tanpa kunci unggahan. Hanya jalur di
     * bawah `storage/program/{id}/flyer/` yang dihapus (ProgramUploads::delete); catatan `flyer_thumb` tidak disentuh.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public static function forgetUpload(array $content, int $courseId): array
    {
        $prefix = self::prefix($courseId);

        ProgramUploads::delete(is_string($content['flyer'] ?? null) ? $content['flyer'] : null, $prefix);
        ProgramUploads::delete(is_array($content['flyer_web'] ?? null) && is_string($content['flyer_web']['path'] ?? null) ? $content['flyer_web']['path'] : null, $prefix);

        return array_diff_key($content, array_flip(self::UPLOAD_KEYS));
    }

    /** Hapus berkas salinan thumbnail (bukan thumbnail aslinya) yang tercatat di `flyer_thumb`. */
    public static function forgetThumbnailCopy(array $content, int $courseId): void
    {
        $record = $content['flyer_thumb'] ?? null;

        if (is_array($record) && is_array($record['web'] ?? null) && is_string($record['web']['path'] ?? null)) {
            ProgramUploads::delete($record['web']['path'], self::prefix($courseId));
        }
    }
}
