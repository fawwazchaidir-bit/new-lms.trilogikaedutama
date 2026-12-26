<?php

namespace App\Support;

use App\Models\Course;

/**
 * L-15: sampul video pratinjau halaman program (`page_content.preview_poster`). Satu sumber kebenaran untuk "gambar mana yang
 * disajikan". Unggahan admin bisa berukuran besar (sampul 198 KB menaikkan LCP ponsel dari 1,58 s menjadi 2,85 s, bukti L-14), jadi
 * halaman menyajikan salinan WebP yang dikecilkan, sedangkan berkas asli tetap disimpan. Hanya UNGGAHAN admin
 * (`storage/program/{id}/...`) yang punya salinan; aset config (`images/program/...`) tidak pernah disentuh.
 *
 * Penyimpanan (tanpa migrasi, pola `flyer_thumb` E20): kunci `page_content.preview_poster_web` =
 *   {source, signature, width, height, web: {path, width, height}|null}
 *  - `source`    jalur relatif disk publik berkas asli yang disalin ("program/12/abc.jpg"); catatan basi (sampul diganti, berkas
 *                ditimpa) DIABAIKAN dan halaman memakai berkas asli
 *  - `signature` ukuran + waktu ubah berkas asli (ProgramFlyer::signature)
 *  - `web`       salinan WebP lebar maks 1280 px; null = salinan tidak lebih ringan dari aslinya (pakai asli; dicatat supaya
 *                perintah `program:posters` idempoten)
 * Berkas salinan ada di `program/{id}/poster/{nama-asli}-w1280.webp`; hanya folder itu yang ditulis atau dihapus kode ini.
 * Berkas asli tidak pernah diubah atau dihapus oleh pengecilan.
 */
final class ProgramPoster
{
    /** Kunci `page_content` milik sistem (bukan isian admin): hidup dan mati bersama `preview_poster`. */
    public const KEY = 'preview_poster_web';

    /** Lebar maksimum salinan untuk pemutar hero (desktop). */
    public const WIDTH = 1280;

    /** Varian yang tercatat di `preview_poster_web` (satu berkas WebP per varian). */
    public const VARIANTS = ['web'];

    public static function directory(int $courseId): string
    {
        return ProgramUploads::directory($courseId, 'poster');
    }

    /** Awalan jalur `storage/program/{id}/poster/`: satu-satunya tempat salinan sampul ditulis/dihapus. */
    public static function prefix(int $courseId): string
    {
        return ProgramUploads::prefix($courseId, 'poster');
    }

    /**
     * Jalur unggahan sampul ("storage/program/{id}/x.jpg") bila nilai yang SEKARANG tampil adalah unggahan kursus ini; null bila
     * kosong atau aset config.
     */
    public static function uploadPath(Course $course): ?string
    {
        $path = ProgramContent::get($course, 'preview_poster');

        return is_string($path) && self::isUpload($path, $course->id) ? $path : null;
    }

    /** Unggahan admin kursus ini (bukan salinan, bukan flyer, tanpa `..`)? Hanya yang ini yang boleh dibuatkan salinan. */
    public static function isUpload(string $path, int $courseId): bool
    {
        return str_starts_with($path, ProgramUploads::prefix($courseId))
            && ! str_contains($path, '..') && ! str_contains($path, '\\')
            && ! str_starts_with($path, self::prefix($courseId))
            && ! str_starts_with($path, ProgramFlyer::prefix($courseId));
    }

    /**
     * URL sampul yang disajikan halaman, atau null bila tidak ada sampul (berkasnya hilang). Salinan WebP dipakai bila catatannya
     * masih berlaku untuk berkas yang sekarang tampil dan berkas salinannya ada; selain itu berkas asli (atau aset config).
     */
    public static function resolve(Course $course): ?string
    {
        $path = ProgramContent::get($course, 'preview_poster');
        $original = ProgramContent::image($path);

        if ($original === null) {
            return null;
        }

        if (! is_string($path) || ! self::isUpload($path, $course->id)) {
            return $original;
        }

        $content = is_array($course->page_content) ? $course->page_content : [];
        $record = $content[self::KEY] ?? null;

        if (! ProgramFlyer::recordIsCurrent($record, substr($path, 8))) {
            return $original;
        }

        return self::copyUrl($course->id, $record['web'] ?? null) ?? $original;
    }

    private static function copyUrl(int $courseId, mixed $copy): ?string
    {
        if (! is_array($copy) || ! is_string($copy['path'] ?? null) || ! str_starts_with($copy['path'], self::prefix($courseId)) || str_contains($copy['path'], '..')) {
            return null;
        }

        return ProgramContent::image($copy['path']);
    }

    /** Hapus berkas salinan yang tercatat di $record (hanya di bawah `program/{id}/poster/`; ProgramUploads::delete menolak jalur lain). */
    public static function forgetFiles(mixed $record, int $courseId): void
    {
        if (! is_array($record)) {
            return;
        }

        foreach (self::VARIANTS as $variant) {
            $path = is_array($record[$variant] ?? null) ? ($record[$variant]['path'] ?? null) : null;
            ProgramUploads::delete(is_string($path) ? $path : null, self::prefix($courseId));
        }
    }
}
