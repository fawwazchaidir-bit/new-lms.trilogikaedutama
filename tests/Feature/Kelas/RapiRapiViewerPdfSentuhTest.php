<?php

namespace Tests\Feature\Kelas;

use Tests\TestCase;

/**
 * Rapi-rapi K5 (sisa audit PR #74, S32): batas piksel kanvas viewer PDF lebih ketat KHUSUS layar sentuh.
 *
 * 16 juta piksel x 4 byte = 64 MB per kanvas terlalu besar untuk HP RAM kecil. Layar sentuh (pointer: coarse, deteksi yang sama dengan Hand Tool
 * L-16b) kini dijepit ke 9 juta piksel (36 MB) sebagai penjepit KEDUA; penjepit desktop (16 juta) tidak diubah satu byte, jadi desktop dan
 * tiga asersi lama ViewerPdfHpStrukturTest tetap berlaku. Ukuran kanvas yang dihasilkan diukur terpisah di Chromium sentuh (390x844, DPR 3,
 * zoom 300%: 15,99 juta menjadi 9,00 juta piksel); di sini yang dikunci adalah konstanta, syarat, dan urutannya. Tanpa basis data.
 */
class RapiRapiViewerPdfSentuhTest extends TestCase
{
    private function js(string $berkas): string
    {
        return (string) file_get_contents(resource_path('js/'.$berkas));
    }

    public function test_batas_desktop_16_juta_piksel_dan_penjepit_lamanya_tidak_berubah(): void
    {
        $js = $this->js('pdf-viewer.js');

        $this->assertSame(1, substr_count($js, 'const MAX_PIXELS = 16000000;'));
        $this->assertSame(1, substr_count($js, "if (cssW * cssH * out * out > MAX_PIXELS) {\n                    out = Math.sqrt(MAX_PIXELS / (cssW * cssH));\n                }"));
        $this->assertSame(1, substr_count($js, 'let out = Math.min(window.devicePixelRatio || 1, 3);'), 'Kerapatan dasar (maksimum 3) tidak berubah.');
    }

    public function test_batas_sentuh_9_juta_piksel_lebih_ketat_dari_desktop_dan_di_rentang_usulan_audit(): void
    {
        $js = $this->js('pdf-viewer.js');

        $this->assertSame(1, preg_match('/const MAX_PIXELS_SENTUH = (\d+);/', $js, $m), 'Konstanta batas sentuh harus ada tepat satu kali.');
        $sentuh = (int) $m[1];
        $this->assertSame(9000000, $sentuh);
        $this->assertGreaterThanOrEqual(8000000, $sentuh, 'Usulan audit: 8 sampai 10 juta piksel.');
        $this->assertLessThanOrEqual(10000000, $sentuh);
        $this->assertSame(1, preg_match('/const MAX_PIXELS = (\d+);/', $js, $d));
        $this->assertLessThan((int) $d[1], $sentuh);
    }

    public function test_penjepit_sentuh_hanya_berlaku_pada_pointer_kasar_dan_dipasang_sesudah_penjepit_desktop(): void
    {
        $js = $this->js('pdf-viewer.js');

        // Deteksi sama dengan Hand Tool (pasangHandTool memakai matchMedia('(pointer: coarse)')), bukan any-pointer.
        $this->assertSame(1, substr_count($js, "const layarSentuh = () => window.matchMedia('(pointer: coarse)').matches;"));
        $this->assertStringNotContainsString("matchMedia('(any-pointer", $js, 'any-pointer menjepit laptop layar sentuh yang dipakai dengan mouse.');
        $this->assertStringContainsString("const mq = window.matchMedia('(pointer: coarse)');", $js, 'Deteksi Hand Tool (L-16b) tetap sama.');

        $baris = "if (layarSentuh() && cssW * cssH * out * out > MAX_PIXELS_SENTUH) {\n                    out = Math.sqrt(MAX_PIXELS_SENTUH / (cssW * cssH));\n                }";
        $this->assertSame(1, substr_count($js, $baris));
        $this->assertGreaterThan(
            strpos($js, 'out = Math.sqrt(MAX_PIXELS / (cssW * cssH));'),
            strpos($js, $baris),
            'Penjepit sentuh dipasang SESUDAH penjepit desktop: yang lebih ketat yang berlaku.'
        );
        $this->assertLessThan(strpos($js, 'canvas.width = Math.floor(viewport.width);'), strpos($js, $baris), 'Penjepit harus berlaku sebelum kanvas dibuat.');
        // Konstanta sentuh hanya dipakai di penjepit itu.
        $this->assertSame(3, substr_count($js, 'MAX_PIXELS_SENTUH'), 'Deklarasi + dua pemakaian pada penjepit.');
    }

    public function test_validasi_sertifikat_tidak_disentuh(): void
    {
        // certificate-validate.js punya batas sendiri (16 juta) dan DILARANG diubah di PR ini; usulan tindak lanjut dicatat di dokumen rapi-rapi.
        $js = $this->js('certificate-validate.js');

        $this->assertStringContainsString('const MAX_PIXELS = 16000000;', $js);
        $this->assertStringContainsString('if (cssW * cssH * out * out > MAX_PIXELS) out = Math.sqrt(MAX_PIXELS / (cssW * cssH));', $js);
        $this->assertStringNotContainsString('MAX_PIXELS_SENTUH', $js);
        $this->assertStringNotContainsString('pointer: coarse', $js);
    }
}
