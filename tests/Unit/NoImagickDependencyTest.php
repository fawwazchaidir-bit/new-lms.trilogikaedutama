<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Paket D2: kode aplikasi tidak boleh bergantung pada ekstensi imagick (belum tentu aktif di cPanel).
 * simple-qrcode hanya butuh imagick untuk format raster (png/eps via Imagick); format svg tidak.
 */
class NoImagickDependencyTest extends TestCase
{
    public function test_application_code_never_asks_for_a_raster_qr_or_imagick(): void
    {
        $akar = dirname(__DIR__, 2);
        $dilarang = [
            '~\bImagick(Pixel)?\b~' => 'kelas Imagick',
            '~extension_loaded\(\s*[\'"]imagick~i' => 'pengecekan ekstensi imagick',
            '~QrCode::format\(\s*[\'"](png|eps|jpg|jpeg|gif)[\'"]\s*\)~i' => 'QrCode::format raster',
            '~->format\(\s*[\'"]png[\'"]\s*\)->(size|generate|merge)~i' => 'rantai QR format png',
        ];
        $temuan = [];

        foreach (['app', 'resources', 'routes', 'config', 'bootstrap'] as $dir) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$akar/$dir", RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($it as $berkas) {
                if (! $berkas->isFile() || ! preg_match('~\.(php|js)$~', $berkas->getFilename()) || str_contains($berkas->getPathname(), '/cache/')) {
                    continue;
                }
                $isi = file_get_contents($berkas->getPathname());
                foreach ($dilarang as $pola => $arti) {
                    if (preg_match($pola, $isi)) {
                        $temuan[] = substr($berkas->getPathname(), strlen($akar) + 1) . " ($arti)";
                    }
                }
            }
        }

        $this->assertSame([], $temuan, 'ketergantungan imagick ditemukan');
    }

    public function test_composer_does_not_require_the_imagick_extension(): void
    {
        $composer = json_decode(file_get_contents(dirname(__DIR__, 2) . '/composer.json'), true);

        $this->assertArrayNotHasKey('ext-imagick', $composer['require'] ?? []);
    }
}
