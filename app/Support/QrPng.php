<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use RuntimeException;

/**
 * Paket D2: QR berformat PNG, digambar dengan GD (bukan imagick).
 *
 * Mengapa bukan SVG dan bukan format raster bawaan simple-qrcode:
 * - format raster simple-qrcode memakai backend ekstensi imagick; ekstensi itu belum tentu aktif di cPanel
 *   dan tanpanya PDF sertifikat gagal 500.
 * - Html2Pdf 5.3.3 tidak bisa menyematkan `<img src="data:image/svg+xml;base64,...">` (galat
 *   "Unable to get the size of the image"), jadi SVG hanya dipakai untuk halaman web.
 *
 * Matriks QR dihitung oleh bacon/bacon-qr-code (dependensi simple-qrcode); di sini hanya digambar ke PNG
 * dua warna: tiap modul = kotak `$scale` x `$scale` piksel, dikelilingi zona tenang putih.
 */
final class QrPng
{
    /** Warna modul gelap (sama dengan QR di halaman web: slate-800). */
    private const DARK = [30, 41, 59];

    /**
     * @return array{png: string, size: int, modules: int, scale: int, quiet: int}
     */
    public static function make(string $text, int $scale = 6, int $quiet = 2): array
    {
        if (! function_exists('imagecreate')) {
            throw new RuntimeException('Ekstensi GD dibutuhkan untuk membuat QR PDF.');
        }

        $matrix = Encoder::encode($text, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $modules = $matrix->getWidth();
        $size = ($modules + 2 * $quiet) * $scale;

        $img = imagecreate($size, $size);
        $putih = imagecolorallocate($img, 255, 255, 255);
        $gelap = imagecolorallocate($img, ...self::DARK);
        imagefilledrectangle($img, 0, 0, $size - 1, $size - 1, $putih);

        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $px = ($x + $quiet) * $scale;
                    $py = ($y + $quiet) * $scale;
                    imagefilledrectangle($img, $px, $py, $px + $scale - 1, $py + $scale - 1, $gelap);
                }
            }
        }

        ob_start();
        imagepng($img, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return ['png' => $png, 'size' => $size, 'modules' => $modules, 'scale' => $scale, 'quiet' => $quiet];
    }

    public static function dataUri(string $text, int $scale = 6, int $quiet = 2): string
    {
        return 'data:image/png;base64,' . base64_encode(self::make($text, $scale, $quiet)['png']);
    }
}
