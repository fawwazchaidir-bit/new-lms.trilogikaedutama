<?php

namespace App\Support;

use App\Models\Course;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Paket E (E20): salinan WebP ringan untuk `courses.thumbnail` yang dipakai sebagai flyer halaman program. Satu tempat untuk dua
 * pemakai: perintah `php artisan program:flyers` (semua kursus terbit, dijalankan MANUAL) dan hook penyimpanan kursus di admin
 * (satu kursus, tiap kali thumbnail disimpan), supaya halaman tidak kembali memakai berkas asli yang bisa 1 MB.
 *
 *  - `sync()`    memproses SATU kursus dan mengembalikan hasil berstruktur (perintah yang mencetaknya). Boleh melempar galat tak
 *                terduga: pemanggil (perintah) yang menangkapnya per kursus.
 *  - `refresh()` satu pintu aman untuk admin: TIDAK PERNAH melempar. Menyimpan kursus tidak boleh gagal atau berubah perilakunya
 *                karena salinan; galat apa pun ditelan dan dicatat singkat (hanya id kursus dan nama kelas galat).
 *
 * Pencatatan hasil di `page_content.flyer_thumb` memakai transaksi + baca-ulang terkunci dan HANYA mengubah kunci itu: konversi
 * memakan waktu, dan simpanan admin (atau hook di proses lain) di antara baca dan tulis tidak boleh tertimpa. Hasil konversi yang
 * sudah basi (kursus dihapus, thumbnail diganti, atau berkasnya ditimpa selama konversi) TIDAK dicatat: salinan yatim yang baru
 * ditulis dihapus dan kursus dihitung "dilewati". Salinan lama dihapus SESUDAH pencatatan berhasil.
 *
 * Yang ditulis atau dihapus hanya `program/{id}/flyer/` (ProgramUploads::delete menolak jalur lain). Berkas thumbnail asli tidak
 * pernah diubah atau dihapus oleh kelas ini.
 */
final class ProgramFlyerCopies
{
    public const CREATED = 'dibuat';

    public const ORIGINAL_ENOUGH = 'asli_cukup';

    public const SKIPPED = 'dilewati';

    public const FAILED = 'gagal';

    /**
     * Buat (atau lewati) salinan WebP untuk satu kursus dan catat hasilnya. `$write` false = hanya hitung (--dry-run): tidak ada
     * berkas ditulis dan tidak ada data diubah.
     *
     * @return array{status: 'dibuat'|'asli_cukup'|'dilewati'|'gagal', reason?: string, source_bytes?: int, source_width?: int,
     *               source_height?: int, bytes?: int, width?: int, height?: int}
     */
    public static function sync(Course $course, bool $write = true, ?FlyerOptimizer $optimizer = null): array
    {
        $optimizer ??= app(FlyerOptimizer::class);
        $content = is_array($course->page_content) ? $course->page_content : [];

        // Flyer unggahan admin yang berkasnya ada mengalahkan thumbnail: tidak ada yang perlu dibuat.
        if (ProgramContent::image($content['flyer'] ?? null) !== null) {
            return self::skipped('sudah punya flyer unggahan admin');
        }

        $thumb = ProgramFlyer::thumbnailPath($course);

        if ($thumb === null) {
            return self::skipped('thumbnail bukan berkas lokal (URL luar atau jalur tidak aman)');
        }

        $signature = ProgramFlyer::signature($thumb);

        if ($signature === null) {
            return self::skipped('berkas thumbnail tidak ada di disk (atau bukan berkas)');
        }

        $record = $content['flyer_thumb'] ?? null;

        if (ProgramFlyer::recordIsCurrent($record, $thumb)) {
            $web = is_array($record['web'] ?? null) ? ($record['web']['path'] ?? null) : null;

            // Catatan masih berlaku bila asli dicatat cukup ringan, atau berkas salinannya masih ada.
            if ($web === null || ProgramContent::image($web) !== null) {
                return self::skipped('sudah ada salinan');
            }
        }

        $name = 'thumb-'.substr(sha1($thumb.'|'.$signature), 0, 12);
        $result = $optimizer->make($thumb, ProgramFlyer::directory($course->id), $name, $write);
        $info = array_intersect_key($result, array_flip(['source_bytes', 'source_width', 'source_height', 'bytes', 'width', 'height']));

        if ($result['status'] === 'failed') {
            return ['status' => self::FAILED, 'reason' => (string) ($result['reason'] ?? '')] + $info;
        }

        $copy = $result['status'] === 'copy';
        $web = $copy ? ['path' => 'storage/'.$result['path'], 'width' => $result['width'], 'height' => $result['height']] : null;
        $size = [(int) ($result['source_width'] ?? 0), (int) ($result['source_height'] ?? 0)];

        $stale = self::record($course, $thumb, $signature, $size, $web, $write);

        if ($stale !== null) {
            return self::skipped($stale) + $info;
        }

        return ['status' => $copy ? self::CREATED : self::ORIGINAL_ENOUGH] + $info;
    }

    /**
     * Pintu admin: dipanggil SESUDAH kursus tersimpan. Menjaga salinan WebP thumbnail tetap sesuai tanpa menunggu perintah manual.
     * TIDAK PERNAH melempar (galat ditelan; log peringatan hanya berisi id kursus dan nama kelas galat). Murah bila catatan masih
     * berlaku (hanya memeriksa tanda tangan berkas), dan tidak melakukan apa-apa bila kursus bukan 'published', GD tanpa WebP,
     * atau kursus punya flyer unggahan admin yang berkasnya ada. "Murah" hanya berlaku bila catatan sudah berlaku: konversi yang GAGAL tidak
     * dicatat, jadi dicoba lagi (dan dilog) pada pemanggilan berikutnya.
     *
     *  - thumbnail diganti ke berkas lain  : salinan baru dibuat, salinan lama dihapus (di dalam sync)
     *  - thumbnail dikosongkan / URL luar / jalur tidak aman : salinan lama dihapus dan kunci `flyer_thumb` dibersihkan
     */
    public static function refresh(Course $course): void
    {
        try {
            $fresh = Course::query()->find($course->getKey());

            if ($fresh === null || $fresh->status !== 'published') {
                return;
            }

            if (ProgramFlyer::thumbnailPath($fresh) === null) {
                self::clear($fresh);

                return;
            }

            $optimizer = app(FlyerOptimizer::class);

            if (! $optimizer->webpAvailable()) {
                return;
            }

            self::sync($fresh, true, $optimizer);
        } catch (Throwable $e) {
            Log::warning('Flyer program: salinan thumbnail tidak diperbarui saat kursus disimpan (galat tak terduga).', ['kursus' => $course->getKey(), 'galat' => class_basename($e)]);
        }
    }

    /** @return array{status: 'dilewati', reason: string} */
    private static function skipped(string $reason): array
    {
        return ['status' => self::SKIPPED, 'reason' => $reason];
    }

    /**
     * Catat hasil di `page_content.flyer_thumb` (tidak dilakukan pada --dry-run). Transaksi + baca-ulang terkunci, hanya kunci
     * `flyer_thumb` yang diubah. Mengembalikan alasan bila hasil basi (TIDAK dicatat dan salinan baru dihapus), null bila tercatat.
     *
     * @param  array{0: int, 1: int}  $size
     * @param  array{path: string, width: int, height: int}|null  $web
     */
    private static function record(Course $course, string $thumb, string $signature, array $size, ?array $web, bool $write): ?string
    {
        if (! $write) {
            return null;
        }

        $record = ['source' => $thumb, 'signature' => $signature, 'width' => $size[0], 'height' => $size[1], 'web' => $web];
        $stale = null;
        $previousPath = null;
        $freshPath = null;

        try {
            DB::transaction(function () use ($course, $thumb, $signature, $record, &$stale, &$previousPath, &$freshPath) {
                $fresh = Course::query()->whereKey($course->getKey())->lockForUpdate()->first();

                if ($fresh === null) {
                    $stale = 'kursus sudah dihapus selama konversi; hasil tidak dicatat';

                    return;
                }

                $content = is_array($fresh->page_content) ? $fresh->page_content : [];
                $previous = $content['flyer_thumb'] ?? null;
                $freshPath = self::copyPath($previous);

                if (ProgramFlyer::thumbnailPath($fresh) !== $thumb || ProgramFlyer::signature($thumb) !== $signature) {
                    $stale = 'thumbnail berubah selama konversi; hasil tidak dicatat';

                    return;
                }

                if ($previous == $record) {
                    return; // proses lain sudah mencatat hasil yang sama
                }

                $previousPath = $freshPath;
                $content['flyer_thumb'] = $record;
                $fresh->forceFill(['page_content' => $content])->save();
            });
        } catch (Throwable $e) {
            // Transaksi dibatalkan: salinan yang baru ditulis tidak dirujuk catatan mana pun.
            self::discard($course, $web, null);

            throw $e;
        }

        if ($stale !== null) {
            self::discard($course, $web, $freshPath);

            return $stale;
        }

        // Salinan lama (thumbnail yang sudah diganti) dihapus hanya SESUDAH catatan baru tersimpan.
        if ($previousPath !== null && $previousPath !== ($web['path'] ?? null)) {
            ProgramUploads::delete($previousPath, ProgramFlyer::prefix($course->getKey()));
        }

        return null;
    }

    /** Buang catatan salinan thumbnail yang tidak lagi punya thumbnail berkas lokal, beserta berkas salinannya. */
    private static function clear(Course $course): void
    {
        $oldPath = null;

        DB::transaction(function () use ($course, &$oldPath) {
            $fresh = Course::query()->whereKey($course->getKey())->lockForUpdate()->first();

            // Thumbnail sah lagi di jendela itu: bukan urusan pembersihan.
            if ($fresh === null || ProgramFlyer::thumbnailPath($fresh) !== null) {
                return;
            }

            $content = is_array($fresh->page_content) ? $fresh->page_content : [];

            if (! array_key_exists('flyer_thumb', $content)) {
                return;
            }

            $oldPath = self::copyPath($content['flyer_thumb']);
            unset($content['flyer_thumb']);
            $fresh->forceFill(['page_content' => $content === [] ? null : $content])->save();
        });

        if ($oldPath !== null) {
            ProgramUploads::delete($oldPath, ProgramFlyer::prefix($course->getKey()));
        }
    }

    /**
     * Hapus salinan yang baru ditulis tetapi tidak dicatat (yatim), kecuali bila catatan yang sudah ada merujuk berkas yang sama
     * (nama salinan deterministik dari jalur + tanda tangan). Hanya di bawah `program/{id}/flyer/`.
     *
     * @param  array{path: string, width: int, height: int}|null  $web
     */
    private static function discard(Course $course, ?array $web, ?string $referencedPath): void
    {
        if ($web !== null && $web['path'] !== $referencedPath) {
            ProgramUploads::delete($web['path'], ProgramFlyer::prefix($course->getKey()));
        }
    }

    /** Jalur salinan WebP (`storage/...`) pada catatan `flyer_thumb`, atau null. */
    private static function copyPath(mixed $record): ?string
    {
        $path = is_array($record) && is_array($record['web'] ?? null) ? ($record['web']['path'] ?? null) : null;

        return is_string($path) ? $path : null;
    }
}
