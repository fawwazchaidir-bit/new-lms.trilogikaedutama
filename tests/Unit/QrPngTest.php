<?php

namespace Tests\Unit;

use App\Support\QrPng;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use PHPUnit\Framework\TestCase;

/**
 * Paket D2: QR untuk PDF dibuat dengan GD (bukan imagick) dan harus memuat matriks QR yang benar.
 */
class QrPngTest extends TestCase
{
    private const URL = 'https://lms.trilogikaedutama.id/certificate/validate/3f1d9a52-7c1e-4b0a-9a6f-1b2c3d4e5f60';

    public function test_output_is_a_png_with_the_reported_size(): void
    {
        $qr = QrPng::make(self::URL);

        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $qr['png']);
        [$w, $h, $tipe] = getimagesizefromstring($qr['png']);
        $this->assertSame($qr['size'], $w);
        $this->assertSame($qr['size'], $h);
        $this->assertSame(IMAGETYPE_PNG, $tipe);
        $this->assertSame($qr['size'], ($qr['modules'] + 2 * $qr['quiet']) * $qr['scale']);
    }

    public function test_pixels_match_the_encoded_qr_matrix_and_quiet_zone_is_white(): void
    {
        $qr = QrPng::make(self::URL);
        $matrix = Encoder::encode(self::URL, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $img = imagecreatefromstring($qr['png']);
        imagepalettetotruecolor($img); // PNG berpalet: imagecolorat() mengembalikan indeks, bukan RGB
        $this->assertSame($matrix->getWidth(), $qr['modules']);

        $gelap = static function ($img, int $x, int $y): bool {
            $rgb = imagecolorat($img, $x, $y);

            return (($rgb >> 16) & 0xFF) < 128 && (($rgb >> 8) & 0xFF) < 128 && ($rgb & 0xFF) < 128;
        };

        $salah = 0;
        for ($y = 0; $y < $qr['modules']; $y++) {
            for ($x = 0; $x < $qr['modules']; $x++) {
                $px = ($x + $qr['quiet']) * $qr['scale'] + intdiv($qr['scale'], 2);
                $py = ($y + $qr['quiet']) * $qr['scale'] + intdiv($qr['scale'], 2);
                if ($gelap($img, $px, $py) !== ($matrix->get($x, $y) === 1)) {
                    $salah++;
                }
            }
        }
        $this->assertSame(0, $salah, 'setiap modul di PNG sama dengan matriks QR');

        // zona tenang: seluruh tepi putih
        for ($i = 0; $i < $qr['size']; $i++) {
            foreach ([[$i, 0], [$i, $qr['size'] - 1], [0, $i], [$qr['size'] - 1, $i]] as [$x, $y]) {
                $this->assertFalse($gelap($img, $x, $y), "tepi ($x,$y) harus putih");
            }
        }
    }

    public function test_data_uri_wraps_the_same_png(): void
    {
        $uri = QrPng::dataUri(self::URL);

        $this->assertStringStartsWith('data:image/png;base64,', $uri);
        $this->assertSame(QrPng::make(self::URL)['png'], base64_decode(substr($uri, strlen('data:image/png;base64,')), true));
    }

    public function test_it_does_not_need_imagick(): void
    {
        // Pembuat QR memakai GD saja; tes ini lulus apa pun status ekstensi imagick di mesin.
        $this->assertTrue(extension_loaded('gd'));
        $this->assertNotEmpty(QrPng::make('x')['png']);
    }
}
