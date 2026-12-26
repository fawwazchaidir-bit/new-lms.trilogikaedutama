<?php

namespace App\Support;

use App\Models\Course;
use Illuminate\Support\Facades\DB;

/**
 * L-15: salinan WebP sampul video pratinjau (lebar maks 1280 px untuk hero dan 640 px untuk kartu ponsel, kualitas
 * FlyerOptimizer::QUALITY). Dua pemakai: simpan isi program
 * di admin (CourseProgramContent::save, lewat make(), untuk unggahan baru) dan perintah `php artisan program:posters` (lewat sync(),
 * untuk sampul yang sudah ada sebelum L-15, dijalankan MANUAL).
 *
 * Pola ProgramFlyerCopies: GAGAL TIDAK PERNAH MELEMPAR ke pengguna (GD tanpa WebP, berkas rusak, terlalu besar = hasil `gagal` + log
 * peringatan berawalan "Sampul pratinjau", halaman memakai berkas asli); berkas asli tidak pernah diubah atau dihapus; salinan lama
 * dihapus SESUDAH catatan baru tersimpan; hasil konversi yang basi (kursus dihapus, sampul diganti atau ditimpa selama konversi)
 * tidak dicatat dan berkas yang baru ditulis dibuang. Yang ditulis atau dihapus hanya `program/{id}/poster/`.
 */
final class ProgramPosterCopies
{
    public const CREATED = 'dibuat';

    public const ORIGINAL_ENOUGH = 'asli_cukup';

    public const SKIPPED = 'dilewati';

    public const FAILED = 'gagal';

    /**
     * Buat salinan WebP dari satu berkas sampul unggahan. TIDAK menyentuh database. $write=false: hanya hitung (--dry-run): tanpa
     * berkas ditulis dan tanpa log.
     *
     * @param  string  $posterPath  "storage/program/{id}/x.jpg"
     * @return array{status: 'dibuat'|'asli_cukup'|'gagal', record?: array<string, mixed>, reason?: string, info: array<string, int|null>}
     */
    public static function make(int $courseId, string $posterPath, bool $write = true, ?FlyerOptimizer $optimizer = null): array
    {
        if (! ProgramPoster::isUpload($posterPath, $courseId)) {
            return ['status' => self::FAILED, 'reason' => 'bukan unggahan sampul kursus ini', 'info' => []];
        }

        $optimizer ??= app(FlyerOptimizer::class);
        $disk = substr($posterPath, 8);
        $signature = ProgramFlyer::signature($disk);

        if ($signature === null) {
            return ['status' => self::FAILED, 'reason' => 'berkas sampul tidak ada di disk', 'info' => []];
        }

        $name = pathinfo($disk, PATHINFO_FILENAME);
        $directory = ProgramPoster::directory($courseId);
        $big = $optimizer->makeScaled($disk, $directory, $name.'-w'.ProgramPoster::WIDTH, ProgramPoster::WIDTH, $write, 'Sampul pratinjau');
        $info = array_intersect_key($big, array_flip(['source_bytes', 'source_width', 'source_height', 'bytes', 'width', 'height']));

        if ($big['status'] === 'failed') {
            return ['status' => self::FAILED, 'reason' => (string) ($big['reason'] ?? ''), 'info' => $info];
        }

        // Salinan ponsel (S20) hanya dicoba bila yang besar tidak gagal; kegagalannya sendiri tidak menggagalkan salinan utama.
        $small = $optimizer->makeScaled($disk, $directory, $name.'-w'.ProgramPoster::WIDTH_SMALL, ProgramPoster::WIDTH_SMALL, $write, 'Sampul pratinjau');
        $copy = fn (array $r) => $r['status'] === 'copy' ? ['path' => 'storage/'.$r['path'], 'width' => $r['width'], 'height' => $r['height']] : null;
        $record = [
            'source' => $disk,
            'signature' => $signature,
            'width' => (int) ($big['source_width'] ?? 0),
            'height' => (int) ($big['source_height'] ?? 0),
            'web' => $copy($big),
            'web_sm' => $copy($small),
        ];

        return [
            'status' => $record['web'] !== null || $record['web_sm'] !== null ? self::CREATED : self::ORIGINAL_ENOUGH,
            'record' => $record,
            'info' => $info + ['small_bytes' => $record['web_sm'] !== null ? $small['bytes'] : null, 'small_width' => $record['web_sm']['width'] ?? null],
        ];
    }

    /**
     * Perintah sekali jalan: proses SATU kursus. Idempoten (catatan yang masih berlaku dan berkasnya ada = dilewati). $write=false =
     * --dry-run: tanpa berkas, tanpa database, tanpa log. Boleh melempar galat tak terduga: perintah yang menangkapnya per kursus.
     *
     * @return array{status: string, reason?: string, record?: array<string, mixed>, info?: array<string, int|null>}
     */
    public static function sync(Course $course, bool $write = true, ?FlyerOptimizer $optimizer = null): array
    {
        $path = ProgramPoster::uploadPath($course);

        if ($path === null) {
            return ['status' => self::SKIPPED, 'reason' => 'tidak punya sampul unggahan admin (kosong atau aset config)'];
        }

        if (ProgramContent::image($path) === null) {
            return ['status' => self::SKIPPED, 'reason' => 'berkas sampul tidak ada di disk'];
        }

        $content = is_array($course->page_content) ? $course->page_content : [];
        $record = $content[ProgramPoster::KEY] ?? null;

        if (ProgramFlyer::recordIsCurrent($record, substr($path, 8)) && self::filesPresent($record)) {
            return ['status' => self::SKIPPED, 'reason' => 'sudah ada salinan'];
        }

        $result = self::make($course->id, $path, $write, $optimizer);

        if ($result['status'] === self::FAILED) {
            return $result;
        }

        if ($write) {
            $stale = self::record($course, $path, $result['record']);

            if ($stale !== null) {
                return ['status' => self::SKIPPED, 'reason' => $stale, 'info' => $result['info']];
            }
        }

        return ['status' => $result['status'], 'record' => $result['record'], 'info' => $result['info']];
    }

    /** Semua berkas salinan yang tercatat masih ada? (catatan yang berkasnya hilang dibuat ulang) */
    private static function filesPresent(array $record): bool
    {
        foreach (ProgramPoster::VARIANTS as $variant) {
            $path = is_array($record[$variant] ?? null) ? ($record[$variant]['path'] ?? null) : null;

            if ($path !== null && ProgramContent::image($path) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Catat di `page_content.preview_poster_web`: transaksi + baca-ulang terkunci, HANYA kunci itu yang diubah (simpanan admin di
     * antara baca dan tulis tidak tertimpa). Basi (kursus hilang, sampul diganti atau ditimpa selama konversi) = tidak dicatat dan
     * salinan yang baru ditulis dibuang. Mengembalikan alasan bila basi, null bila tercatat.
     *
     * @param  array<string, mixed>  $record
     */
    private static function record(Course $course, string $posterPath, array $record): ?string
    {
        $stale = null;
        $previous = null;
        $referenced = [];

        try {
            DB::transaction(function () use ($course, $posterPath, $record, &$stale, &$previous, &$referenced) {
                $fresh = Course::query()->whereKey($course->getKey())->lockForUpdate()->first();

                if ($fresh === null) {
                    $stale = 'kursus sudah dihapus selama konversi; hasil tidak dicatat';

                    return;
                }

                $content = is_array($fresh->page_content) ? $fresh->page_content : [];
                $previous = $content[ProgramPoster::KEY] ?? null;
                $referenced = self::paths($previous);

                if (ProgramPoster::uploadPath($fresh) !== $posterPath || ProgramFlyer::signature($record['source']) !== $record['signature']) {
                    $stale = 'sampul berubah selama konversi; hasil tidak dicatat';

                    return;
                }

                $content[ProgramPoster::KEY] = $record;
                $fresh->forceFill(['page_content' => $content])->save();
            });
        } catch (\Throwable $e) {
            // Transaksi dibatalkan: salinan yang baru ditulis tidak dirujuk catatan mana pun.
            self::discard($course->getKey(), $record, $referenced);

            throw $e;
        }

        if ($stale !== null) {
            self::discard($course->getKey(), $record, $referenced);

            return $stale;
        }

        // Salinan lama hanya dihapus sesudah catatan baru tersimpan, dan hanya yang tidak dipakai catatan baru (nama berkas
        // deterministik dari nama berkas asli: dijalankan ulang menimpa berkas yang sama, bukan menambah).
        self::discard($course->getKey(), $previous, self::paths($record));

        return null;
    }

    /**
     * Hapus berkas salinan yang tercatat di $record, kecuali yang dirujuk $keep (catatan lain yang sah memakai berkas yang sama).
     *
     * @param  list<string>  $keep
     */
    private static function discard(int $courseId, mixed $record, array $keep): void
    {
        foreach (self::paths($record) as $path) {
            if (! in_array($path, $keep, true)) {
                ProgramUploads::delete($path, ProgramPoster::prefix($courseId));
            }
        }
    }

    /** @return list<string> jalur salinan (`storage/...`) yang tercatat di $record */
    private static function paths(mixed $record): array
    {
        $paths = [];

        foreach (ProgramPoster::VARIANTS as $variant) {
            $path = is_array($record) && is_array($record[$variant] ?? null) ? ($record[$variant]['path'] ?? null) : null;

            if (is_string($path)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }
}
