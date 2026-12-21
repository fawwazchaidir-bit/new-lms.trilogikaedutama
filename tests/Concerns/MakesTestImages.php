<?php

namespace Tests\Concerns;

/**
 * Gambar uji buatan GD untuk tes flyer (E20). Tanpa jaringan dan tanpa berkas dari luar repo. Isi diacak dengan benih tetap
 * (mt_srand) supaya ukuran berkas stabil dan tes bisa membandingkan "salinan lebih ringan dari asli".
 */
trait MakesTestImages
{
    /** Gambar truecolor berisi gradasi + $shapes elips acak (semakin banyak, semakin berat dikompres). */
    protected function gdImage(int $width, int $height, int $shapes = 2500): \GdImage
    {
        mt_srand(20201221);
        $image = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y += 2) {
            imagefilledrectangle($image, 0, $y, $width, $y + 2, imagecolorallocate($image, 140 + ($y % 100), 30 + ($y % 60), 40));
        }

        for ($i = 0; $i < $shapes; $i++) {
            $color = imagecolorallocatealpha($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255), mt_rand(40, 100));
            imagefilledellipse($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(8, 60), mt_rand(8, 60), $color);
        }

        return $image;
    }

    protected function jpegBytes(int $width, int $height, int $quality = 92, int $shapes = 2500): string
    {
        ob_start();
        imagejpeg($this->gdImage($width, $height, $shapes), null, $quality);

        return (string) ob_get_clean();
    }

    protected function pngBytes(int $width, int $height, int $shapes = 0): string
    {
        ob_start();
        imagepng($this->gdImage($width, $height, $shapes));

        return (string) ob_get_clean();
    }

    protected function webpBytes(int $width, int $height, int $quality = 80, int $shapes = 400): string
    {
        ob_start();
        imagewebp($this->gdImage($width, $height, $shapes), null, $quality);

        return (string) ob_get_clean();
    }

    /** PNG truecolor: separuh kiri transparan penuh, separuh kanan merah pekat. */
    protected function transparentPngBytes(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, imagecolorallocatealpha($image, 200, 20, 20, 0));

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * PNG 8-bit BERPALET dengan warna transparan: separuh kiri transparan, separuh kanan gambar ber-dither (berat untuk PNG,
     * ringan untuk WebP, jadi salinan WebP-nya dipakai).
     */
    protected function palettePngBytes(int $width, int $height): string
    {
        $image = $this->gdImage($width, $height, 1500);
        imagetruecolortopalette($image, true, 254);

        $transparent = imagecolorallocate($image, 255, 255, 254);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height, $transparent);
        imagecolortransparent($image, $transparent);

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** Alfa (0 = pekat, 127 = transparan penuh) piksel pada gambar hasil dekode. */
    protected function alphaAt(string $imageBytes, int $x, int $y): int
    {
        $image = imagecreatefromstring($imageBytes);
        imagealphablending($image, false);

        return (imagecolorat($image, $x, $y) >> 24) & 0x7F;
    }

    /**
     * PNG yang HANYA berisi header IHDR dengan ukuran yang diklaim (tanpa data piksel): getimagesize membacanya, tetapi tidak
     * ada yang bisa didekode. Dipakai untuk membuktikan gambar raksasa tidak pernah didekode (tanpa memakai memori tes).
     */
    protected function hugePngHeader(int $width = 20000, int $height = 20000): string
    {
        $ihdr = pack('NN', $width, $height)."\x08\x06\x00\x00\x00";

        return "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));
    }

    /**
     * Sisipkan segmen EXIF APP1 berisi tag Orientation (0x0112) tepat sesudah SOI JPEG. $littleEndian memilih header TIFF "II"
     * (Intel) atau "MM" (Motorola).
     */
    protected function withExifOrientation(string $jpeg, int $orientation, bool $littleEndian = false): string
    {
        $tiff = $littleEndian
            ? 'II'.pack('v', 42).pack('V', 8).pack('v', 1).pack('v', 0x0112).pack('v', 3).pack('V', 1).pack('v', $orientation).pack('v', 0).pack('V', 0)
            : 'MM'.pack('n', 42).pack('N', 8).pack('n', 1).pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientation).pack('n', 0).pack('N', 0);
        $payload = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
    }

    /**
     * JPEG empat kuadran berwarna rata (kiri-atas merah, kanan-atas hijau, kiri-bawah kuning, kanan-bawah biru), kualitas 100:
     * dipakai untuk memeriksa ke mana tiap kuadran pindah sesudah orientasi EXIF diterapkan.
     */
    protected function quadrantJpegBytes(int $width = 800, int $height = 400): string
    {
        $image = imagecreatetruecolor($width, $height);
        $halfW = intdiv($width, 2);
        $halfH = intdiv($height, 2);

        imagefilledrectangle($image, 0, 0, $halfW - 1, $halfH - 1, imagecolorallocate($image, 220, 30, 30));
        imagefilledrectangle($image, $halfW, 0, $width - 1, $halfH - 1, imagecolorallocate($image, 30, 200, 30));
        imagefilledrectangle($image, 0, $halfH, $halfW - 1, $height - 1, imagecolorallocate($image, 230, 220, 30));
        imagefilledrectangle($image, $halfW, $halfH, $width - 1, $height - 1, imagecolorallocate($image, 30, 30, 220));

        ob_start();
        imagejpeg($image, null, 100);

        return (string) ob_get_clean();
    }

    /**
     * Nama warna (R/G/Y/B) di empat kuadran gambar hasil dekode: kiri-atas, kanan-atas, kiri-bawah, kanan-bawah. Warna terdekat
     * dari empat warna murni di quadrantJpegBytes (tahan terhadap kompresi lossy).
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    protected function quadrantColors(string $imageBytes): array
    {
        $image = imagecreatefromstring($imageBytes);
        $width = imagesx($image);
        $height = imagesy($image);
        $palette = ['R' => [220, 30, 30], 'G' => [30, 200, 30], 'Y' => [230, 220, 30], 'B' => [30, 30, 220]];
        $names = [];

        foreach ([[1, 1], [3, 1], [1, 3], [3, 3]] as [$qx, $qy]) {
            $rgb = imagecolorat($image, intdiv($width * $qx, 4), intdiv($height * $qy, 4));
            $pixel = [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
            $best = null;
            $bestDistance = PHP_INT_MAX;

            foreach ($palette as $name => $color) {
                $distance = ($pixel[0] - $color[0]) ** 2 + ($pixel[1] - $color[1]) ** 2 + ($pixel[2] - $color[2]) ** 2;

                if ($distance < $bestDistance) {
                    $bestDistance = $distance;
                    $best = $name;
                }
            }

            $names[] = $best;
        }

        return $names;
    }
}
