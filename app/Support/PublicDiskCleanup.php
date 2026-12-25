<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Keamanan: pembersihan berkas di disk publik oleh komponen admin (thumbnail kursus, gambar bundle, gambar promo).
 *
 * Aturan yang dijaga kelas ini dan pemanggilnya:
 *  1. Jalur berkas yang dihapus HANYA berasal dari kolom baris database yang sudah lolos otorisasi. Properti publik
 *     Livewire dan isi permintaan datang dari klien dan tidak pernah menentukan berkas mana yang dihapus.
 *  2. Berkas lama dihapus SESUDAH penggantinya tersimpan dan barisnya diperbarui, bukan sebelumnya.
 *  3. Penyimpanan gagal: unggahan baru dibuang dan berkas lama dibiarkan.
 *  4. Pembersihan adalah usaha terbaik: galat saat menghapus tidak pernah menggagalkan penyimpanan yang sudah sukses.
 *
 * Bentuk jalur tetap dicek sebagai lapis terakhir: data lama (seeder atau impor) bisa berisi URL penuh sebagai "thumbnail",
 * dan itu bukan berkas di disk kita.
 */
final class PublicDiskCleanup
{
    /**
     * Apakah $path tampak seperti berkas lokal relatif di disk publik: tidak kosong, bukan URL atau skema apa pun
     * (http://, https://, file:, data:, //host/...), tanpa "..", tanpa karakter kontrol (NUL, newline, tab, DEL, karakter
     * lebar nol, dan Unicode kategori C lain) dan berupa UTF-8 yang sah.
     *
     * Sengaja TIDAK membatasi awalan folder (thumbnails/, bundle_thumbnails/, promos/): data lama dari seeder atau
     * versi sebelumnya bisa memakai folder lain, dan jalur itu tetap terkurung di akar disk publik oleh Flysystem.
     */
    public static function isLocalRelative(mixed $path): bool
    {
        if (! is_string($path) || trim($path) === '') {
            return false;
        }

        if (str_contains($path, '..') || str_starts_with($path, '//')) {
            return false;
        }

        // Sama dengan penjaga Flysystem (WhitespacePathNormalizer): jalur dengan karakter kategori C melempar
        // CorruptedPathDetected, galat yang tidak ditelan Laravel. preg_match mengembalikan false untuk UTF-8 rusak.
        if (preg_match('/\p{C}/u', $path) !== 0) {
            return false;
        }

        // Skema URL: "http:", "https:", "file:", "data:", "s3:", wrapper berskema bertitik atau berplus ("compress.zlib:",
        // "git+ssh:"), dan huruf drive "C:". Konservatif: nama telanjang tanpa folder berformat "kata:sisa" (mis.
        // "jam-10:30.jpg") tidak bisa dibedakan dari skema, jadi dianggap bukan berkas lokal dan dibiarkan yatim.
        return ! preg_match('#^[a-z][a-z0-9+.\-]*:#i', $path);
    }

    /**
     * Hapus berkas lama yang baru saja digantikan. Panggil SESUDAH penggantinya tersimpan dan barisnya diperbarui, dengan
     * $old dibaca dari baris database sebelum diperbarui (bukan dari properti atau permintaan klien).
     */
    public static function deleteReplaced(?string $old, ?string $new): void
    {
        if ($new === null || $new === '' || $old === $new || ! self::isLocalRelative($old)) {
            return;
        }

        self::deleteQuietly($old);
    }

    /**
     * Hapus berkas milik baris yang baru saja dihapus (mis. thumbnail kursus). Panggil SESUDAH baris dikomit, dengan $path
     * dibaca dari baris database sebelum dihapus. Usaha terbaik, jalur non-lokal (URL penuh dari data lama) dibiarkan.
     */
    public static function deleteRemoved(?string $path): void
    {
        if (! self::isLocalRelative($path)) {
            return;
        }

        self::deleteQuietly($path);
    }

    /**
     * Penyimpanan gagal: buang unggahan baru supaya tidak menjadi berkas yatim, kecuali bila ternyata sudah ada baris
     * yang menunjuknya (galat muncul sesudah UPDATE, mis. dari pendengar event atau sync relasi). Berkas yatim lebih
     * murah daripada tautan yang putus, jadi bila pengecekan itu sendiri gagal, berkas dibiarkan.
     *
     * @param  \Closure():bool  $isReferenced  true bila ada baris database yang menyimpan jalur baru ini
     */
    public static function discardUnreferenced(?string $new, \Closure $isReferenced): void
    {
        if ($new === null || ! self::isLocalRelative($new)) {
            return;
        }

        try {
            if ($isReferenced()) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        self::deleteQuietly($new);
    }

    /**
     * Pembersihan adalah usaha terbaik: dipanggil SESUDAH baris dikomit (deleteReplaced) atau dari blok catch yang akan
     * melempar ulang galat aslinya (discardUnreferenced), jadi kegagalan di sini tidak boleh membatalkan penyimpanan yang
     * sudah sukses atau menutupi galat asli. Berkas yang gagal dihapus dibiarkan yatim dan dicatat di log.
     */
    private static function deleteQuietly(string $path): void
    {
        try {
            Storage::disk('public')->delete($path);
        } catch (\Throwable $e) {
            Log::warning('Pembersihan berkas di disk publik gagal, berkas dibiarkan.', ['path' => $path, 'galat' => $e->getMessage()]);
        }
    }
}
