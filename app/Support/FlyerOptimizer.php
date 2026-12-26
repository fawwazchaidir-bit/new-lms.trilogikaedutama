<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Paket E (E20): salinan WebP ringan untuk flyer di halaman program. Flyer asli (thumbnail kursus atau unggahan admin) bisa
 * 1 MB lebih, padahal halaman program menjadi tujuan iklan; halaman memakai salinan ini (lebar maks 800 px), tautan klik tetap
 * ke berkas asli.
 *
 * Aturan:
 *  - Bekerja di disk publik: berkas sumber dibaca dari jalur relatif disk (mis. `thumbnails/a.jpg`), salinan ditulis ke
 *    `$directory/$name.webp`. Tidak pernah mengubah atau menghapus berkas sumber.
 *  - GAGAL TIDAK PERNAH MELEMPAR: GD tanpa WebP, berkas rusak/ukuran 0, jenis tidak didukung, atau gambar terlalu besar untuk
 *    memori => hasil `failed` + Log::warning (tanpa data pribadi: hanya jalur berkas dan alasan). Pemanggil lalu memakai
 *    berkas asli; halaman tidak error.
 *  - Memori dijaga: piksel dibaca dari header SEBELUM dekode, dan gambar yang perkiraan memorinya melebihi batas tidak didekode.
 *  - Salinan tidak pernah lebih besar dari aslinya: bila hasil WebP tidak lebih kecil dari berkas asli, hasilnya `original`
 *    (tidak ada berkas ditulis; pakai asli).
 *  - Transparansi PNG dijaga (kanal alfa), termasuk PNG 8-bit berpalet (disalin ke kanvas truecolor; WebP tidak menerima palet).
 *  - Orientasi EXIF JPEG (foto ponsel) diterapkan pada salinan: browser memutar berkas asli sesuai EXIF, jadi salinan yang tidak
 *    diputar akan tampil miring dibanding gambar yang terbuka saat flyer diklik. `source_width`/`source_height` adalah ukuran
 *    SEBAGAIMANA TAMPIL (ditukar untuk orientasi 5-8), yang dipakai atribut width/height saat berkas asli yang tampil.
 *
 * Kelas ini sengaja tidak final: tes mengganti seam `webpAvailable()`, `decode()`, `encode()`, `maxPixels()`, `memoryLimit()`,
 * dan `maxBytes()` (mis. mensimulasikan GD tanpa WebP) lewat `$this->app->instance(FlyerOptimizer::class, ...)`.
 */
class FlyerOptimizer
{
    public const MAX_WIDTH = 800;

    public const QUALITY = 80;

    /** Batas mutlak piksel yang boleh didekode, berapa pun memori yang tersedia. */
    public const MAX_PIXELS = 24_000_000;

    /** Berkas sumber yang lebih besar dari ini tidak dibaca ke memori. Unggahan program dan thumbnail dibatasi 1-2 MB. */
    public const MAX_BYTES = 8 * 1024 * 1024;

    /** Banyak byte awal JPEG yang dipindai untuk tag orientasi EXIF (segmen APP1 selalu di awal berkas). */
    public const EXIF_SCAN_BYTES = 262144;

    /**
     * Buat salinan WebP dari berkas sumber.
     *
     * @param  string  $source  jalur relatif di disk publik, mis. "thumbnails/a.jpg"
     * @param  string  $directory  folder tujuan di disk publik, mis. "program/12/flyer"
     * @param  string  $name  nama berkas tujuan tanpa ekstensi (".webp" ditambahkan)
     * @param  bool  $write  false = hanya hitung (perkiraan untuk --dry-run): tidak menulis berkas dan tidak mencatat log
     * @return array{status: 'copy'|'original'|'failed', path?: string, width?: int, height?: int, bytes?: int,
     *               source_width?: int, source_height?: int, source_bytes?: int, reason?: string}
     *         `path` = jalur relatif di disk publik (tanpa awalan "storage/"); `source_*` = ukuran berkas asli sebagaimana tampil, sesudah
     *         orientasi EXIF (bila terbaca)
     */
    public function make(string $source, string $directory, string $name, bool $write = true): array
    {
        return $this->makeScaled($source, $directory, $name, self::MAX_WIDTH, $write);
    }

    /**
     * L-15: sama dengan make() tetapi dengan lebar maksimum yang ditentukan pemanggil (sampul pratinjau 1280 px dan 640 px). make()
     * TIDAK berubah perilaku: ia memanggil ini dengan MAX_WIDTH (800). Tanda tangan make() sengaja tidak diubah: belasan tes mewarisi
     * kelas ini dan menimpa make() dengan tanda tangan itu (menambah parameter membuat mereka tidak kompatibel).
     *
     * @param  string  $label  awalan pesan log bila gagal ("Flyer program" bawaan; "Sampul pratinjau" untuk sampul)
     */
    public function makeScaled(string $source, string $directory, string $name, int $maxWidth, bool $write = true, string $label = 'Flyer program'): array
    {
        $info = [];

        try {
            $disk = Storage::disk('public');

            if (! $disk->exists($source)) {
                return $this->failed('berkas sumber tidak ada', $source, $write, $info, $label);
            }

            $size = (int) $disk->size($source);
            $info['source_bytes'] = $size;

            if ($size <= 0) {
                return $this->failed('berkas sumber kosong (ukuran 0)', $source, $write, $info, $label);
            }

            if ($size > $this->maxBytes()) {
                return $this->failed('berkas sumber terlalu besar untuk diproses', $source, $write, $info, $label);
            }

            $bytes = (string) $disk->get($source);
            $dimensions = @getimagesizefromstring($bytes);

            if ($dimensions === false || ($dimensions[0] ?? 0) < 1 || ($dimensions[1] ?? 0) < 1) {
                return $this->failed('bukan gambar yang sah atau ukuran gambar 0', $source, $write, $info, $label);
            }

            [$width, $height, $type] = $dimensions;
            $orientation = $type === IMAGETYPE_JPEG ? self::orientation($bytes) : 1;
            $info['source_width'] = (int) ($orientation >= 5 ? $height : $width);
            $info['source_height'] = (int) ($orientation >= 5 ? $width : $height);

            if (! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                return $this->failed('jenis gambar tidak didukung (hanya jpg, png, webp)', $source, $write, $info, $label);
            }

            if (! $this->webpAvailable()) {
                return $this->failed('GD di server ini tanpa dukungan WebP', $source, $write, $info, $label);
            }

            if ($width * $height > $this->maxPixels()) {
                return $this->failed('gambar terlalu besar untuk memori (tidak didekode)', $source, $write, $info, $label);
            }

            $image = $this->decode($bytes);
            unset($bytes);

            if ($image === false || $image === null) {
                return $this->failed('gambar rusak (gagal dibaca)', $source, $write, $info, $label);
            }

            $image = $this->orient($image, $orientation);
            $webp = $this->resizeToWebp($image, $targetWidth, $targetHeight, $maxWidth);
            unset($image);

            if ($webp === null || $webp === '') {
                return $this->failed('konversi ke WebP gagal', $source, $write, $info, $label);
            }

            // Salinan hanya dipakai bila benar-benar lebih ringan dari aslinya.
            if (strlen($webp) >= $size) {
                return ['status' => 'original', 'bytes' => strlen($webp), 'width' => $targetWidth, 'height' => $targetHeight] + $info;
            }

            $path = trim($directory, '/').'/'.$name.'.webp';

            if ($write && ! $disk->put($path, $webp)) {
                return $this->failed('salinan tidak bisa ditulis ke disk', $source, $write, $info, $label);
            }

            return ['status' => 'copy', 'path' => $path, 'width' => $targetWidth, 'height' => $targetHeight, 'bytes' => strlen($webp)] + $info;
        } catch (Throwable $e) {
            return $this->failed('galat tak terduga ('.class_basename($e).')', $source, $write, $info, $label);
        }
    }

    /** Apakah GD di server ini bisa menulis WebP? */
    public function webpAvailable(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatefromstring')
            && ! empty(gd_info()['WebP Support']);
    }

    /** Batas piksel yang boleh didekode: MAX_PIXELS, dan paling banyak separuh memori yang masih bebas dibagi ~5 byte per piksel. */
    public function maxPixels(): int
    {
        $limit = $this->memoryLimit();

        if ($limit <= 0) {
            return self::MAX_PIXELS;
        }

        $free = max(0, $limit - memory_get_usage(true));

        return min(self::MAX_PIXELS, intdiv((int) ($free * 0.5), 5));
    }

    /** memory_limit dalam byte; -1 (tanpa batas) atau tidak terbaca dikembalikan sebagai 0. */
    protected function memoryLimit(): int
    {
        $raw = trim((string) ini_get('memory_limit'));

        if ($raw === '' || $raw === '-1') {
            return 0;
        }

        $number = (int) $raw;

        return match (strtolower(substr($raw, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    protected function maxBytes(): int
    {
        return self::MAX_BYTES;
    }

    /** @return \GdImage|false|null */
    protected function decode(string $bytes): mixed
    {
        return @imagecreatefromstring($bytes);
    }

    protected function encode(\GdImage $image): string|false
    {
        ob_start();
        $ok = @imagewebp($image, null, self::QUALITY);
        $data = (string) ob_get_clean();

        return $ok ? $data : false;
    }

    /**
     * Orientasi EXIF (1-8) dari byte JPEG; 1 (tanpa perubahan) bila tidak ada, bukan JPEG, atau tidak terbaca. Dibaca langsung
     * dari segmen APP1, jadi tidak bergantung pada ekstensi exif PHP (yang bisa tidak ada di hosting).
     */
    public static function orientation(string $bytes): int
    {
        $length = strlen($bytes);

        if ($length < 4 || ! str_starts_with($bytes, "\xFF\xD8")) {
            return 1;
        }

        $pos = 2;

        while ($pos + 4 <= $length) {
            if ($bytes[$pos] !== "\xFF") {
                return 1;
            }

            $marker = ord($bytes[$pos + 1]);

            if ($marker === 0xFF) { // byte pengisi
                $pos++;

                continue;
            }

            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) { // penanda tanpa isi
                $pos += 2;

                continue;
            }

            if ($marker === 0xDA || $marker === 0xD9) { // data gambar / akhir: tidak ada metadata lagi
                return 1;
            }

            $size = (int) (unpack('n', substr($bytes, $pos + 2, 2))[1] ?? 0);

            if ($size < 2) {
                return 1;
            }

            if ($marker === 0xE1 && $size > 8 && substr($bytes, $pos + 4, 6) === "Exif\0\0") {
                return self::tiffOrientation(substr($bytes, $pos + 10, $size - 8));
            }

            $pos += 2 + $size;
        }

        return 1;
    }

    /** Tag Orientation (0x0112) di IFD pertama blok TIFF; 1 bila tidak ada atau tidak sah. */
    private static function tiffOrientation(string $tiff): int
    {
        $length = strlen($tiff);

        if ($length < 14 || ! in_array(substr($tiff, 0, 2), ['II', 'MM'], true)) {
            return 1;
        }

        [$short, $long] = $tiff[0] === 'I' ? ['v', 'V'] : ['n', 'N'];

        if (unpack($short, substr($tiff, 2, 2))[1] !== 42) {
            return 1;
        }

        $offset = unpack($long, substr($tiff, 4, 4))[1];

        if ($offset + 2 > $length) {
            return 1;
        }

        $count = unpack($short, substr($tiff, $offset, 2))[1];

        for ($i = 0; $i < $count; $i++) {
            $entry = $offset + 2 + 12 * $i;

            if ($entry + 12 > $length) {
                return 1;
            }

            if (unpack($short, substr($tiff, $entry, 2))[1] === 0x0112) {
                $value = unpack($short, substr($tiff, $entry + 8, 2))[1];

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    /**
     * Putar/balik gambar sesuai orientasi EXIF supaya tampil tegak seperti berkas asli di browser. 2 = cermin kiri-kanan, 3 = 180,
     * 4 = cermin atas-bawah, 5 = transposisi, 6 = putar 90 searah jarum jam, 7 = transversal, 8 = putar 90 berlawanan. Null/false
     * dikembalikan apa adanya (pemanggil menggagalkan salinan).
     *
     * @return \GdImage|false|null
     */
    private function orient(mixed $image, int $orientation): mixed
    {
        if (! $image instanceof \GdImage || $orientation <= 1 || $orientation > 8) {
            return $image;
        }

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        if ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90, // imagerotate memutar BERLAWANAN jarum jam
            6, 7 => -90,
            default => 0,
        };

        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }

    /** Skala ke lebar maks (tanpa memperbesar), pertahankan alfa, lalu kodekan WebP. Ukuran sumber = ukuran gambar yang sudah diputar. */
    private function resizeToWebp(mixed $image, ?int &$targetWidth, ?int &$targetHeight, int $maxWidth): ?string
    {
        if (! $image instanceof \GdImage) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $targetWidth = min($width, $maxWidth);
        $targetHeight = max(1, (int) round($height * $targetWidth / $width));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($canvas === false) {
            return null;
        }

        // Kanvas truecolor transparan + tanpa pencampuran alfa: kanal alfa sumber disalin apa adanya (PNG transparan terjaga) dan
        // gambar berpalet (PNG 8-bit) otomatis menjadi truecolor, yang diwajibkan WebP.
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 255, 255, 255, 127));

        if (! imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height)) {
            return null;
        }

        $data = $this->encode($canvas);

        return $data === false ? null : $data;
    }

    /** @return array{status: 'failed', reason: string} */
    private function failed(string $reason, string $source, bool $log, array $info, string $label = 'Flyer program'): array
    {
        if ($log) {
            // Hanya jalur berkas (nama acak) dan alasan: tanpa data pembeli atau pengguna.
            Log::warning($label.': salinan WebP tidak dibuat, memakai berkas asli.', ['berkas' => $source, 'alasan' => $reason]);
        }

        return ['status' => 'failed', 'reason' => $reason] + $info;
    }
}
