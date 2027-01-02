<?php

namespace Tests\Feature\Kelas;

use Tests\TestCase;

/**
 * L-16b, instruksi 4.4 (tambahan dari audit #73, disetujui pemilik 26 Des 2026).
 *
 * Satuan `dvh` tidak dikenal iOS < 15.4 dan Chrome < 108. Deklarasi yang memakainya diabaikan peramban itu, sehingga aturan layar miring
 * L-16a (video dibatasi tinggi layar) tidak berlaku dan video kembali lebih tinggi dari layar. Setiap `dvh` di resources/css/app.css karena itu
 * harus didahului deklarasi `vh` dengan properti dan nilai yang sama (peramban lama memakai `vh`, peramban baru menimpanya dengan `dvh`), atau
 * berada di dalam `@supports (height: 100dvh)`.
 *
 * Tes ini juga memeriksa bahwa baris `vh` selamat sampai CSS TERKOMPILASI yang di-commit (hosting cPanel tanpa Node melayani public/build), dan
 * bahwa tombol Sebelumnya/Berikutnya viewer PDF punya nama aksesibel (S31 dari L-16c).
 */
class CadanganVhLayarMiringTest extends TestCase
{
    /**
     * Daftar pelanggaran aturan "setiap dvh didahului cadangan vh atau berada di dalam @supports (height: 100dvh)".
     *
     * @return list<string> satu entri per deklarasi dvh yang melanggar (kosong bila semua patuh)
     */
    private function pelanggaranDvh(string $css): array
    {
        // Komentar boleh menyebut dvh untuk menjelaskan aturannya; yang dinilai hanya deklarasi.
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);

        $pelanggaran = [];
        $tumpukan = [];          // pembuka blok yang sedang terbuka (teks selektor atau at-rule)
        $deklarasiSebelumnya = []; // per kedalaman blok: deklarasi terakhir (tanpa spasi berlebih)

        foreach (preg_split('/\R/', $css) ?: [] as $nomor => $baris) {
            $baris = trim($baris);
            if ($baris === '') {
                continue;
            }

            // Pembuka blok: "selektor {". Penutup: "}". (Berkas ini tidak menaruh dua blok dalam satu baris.)
            if (str_ends_with($baris, '{')) {
                $tumpukan[] = $baris;
                $deklarasiSebelumnya[count($tumpukan)] = null;
                continue;
            }
            if ($baris === '}') {
                unset($deklarasiSebelumnya[count($tumpukan)]);
                array_pop($tumpukan);
                continue;
            }

            if (! str_contains($baris, ':') || ! str_ends_with($baris, ';')) {
                continue;
            }

            $dalamSupports = false;
            foreach ($tumpukan as $pembuka) {
                if (preg_match('/^@supports\b[^{]*dvh/i', $pembuka) === 1) {
                    $dalamSupports = true;
                }
            }

            $kedalaman = count($tumpukan);
            $sebelumnya = $deklarasiSebelumnya[$kedalaman] ?? null;

            if (str_contains($baris, 'dvh') && ! $dalamSupports) {
                $diharapkan = str_replace('dvh', 'vh', $baris);
                if ($sebelumnya !== $diharapkan) {
                    $pelanggaran[] = 'baris '.($nomor + 1).': `'.$baris.'` tidak didahului `'.$diharapkan.'`';
                }
            }

            $deklarasiSebelumnya[$kedalaman] = $baris;
        }

        return $pelanggaran;
    }

    public function test_setiap_dvh_di_app_css_didahului_cadangan_vh_atau_berada_di_dalam_supports(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('dvh', $css, 'Tes ini sia-sia bila app.css tidak lagi memakai dvh sama sekali.');
        $this->assertSame([], $this->pelanggaranDvh($css), 'Setiap deklarasi dvh harus didahului deklarasi vh yang sama (cadangan iOS < 15.4 dan Chrome < 108).');
    }

    public function test_pemeriksa_menolak_dvh_tanpa_cadangan_dan_menerima_yang_berpasangan_atau_dalam_supports(): void
    {
        $tanpaCadangan = ".a {\n    max-height: 100dvh;\n}\n";
        $this->assertCount(1, $this->pelanggaranDvh($tanpaCadangan));

        // Cadangan harus PERSIS pasangannya: properti lain, nilai lain, atau urutan terbalik (dvh dulu, vh sesudahnya) tidak sah.
        $this->assertCount(1, $this->pelanggaranDvh(".a {\n    height: 100vh;\n    max-height: 100dvh;\n}\n"));
        $this->assertCount(1, $this->pelanggaranDvh(".a {\n    max-height: 90vh;\n    max-height: 100dvh;\n}\n"));
        $this->assertCount(1, $this->pelanggaranDvh(".a {\n    max-height: 100dvh;\n    max-height: 100vh;\n}\n"));

        // Cadangan hanya sah bila deklarasi TEPAT sebelumnya: deklarasi lain di antaranya memutus pasangan.
        $this->assertCount(1, $this->pelanggaranDvh(".a {\n    max-height: 100vh;\n    margin: 0;\n    max-height: 100dvh;\n}\n"));

        $berpasangan = ".a {\n    width: min(100%, calc(100vh * 16 / 9));\n    width: min(100%, calc(100dvh * 16 / 9));\n    max-height: 100vh;\n    max-height: 100dvh;\n}\n";
        $this->assertSame([], $this->pelanggaranDvh($berpasangan));

        $dalamSupports = "@supports (height: 100dvh) {\n    .a {\n        max-height: 100dvh;\n    }\n}\n";
        $this->assertSame([], $this->pelanggaranDvh($dalamSupports));

        // @supports yang menguji hal lain tidak membebaskan dvh.
        $supportsLain = "@supports (display: grid) {\n    .a {\n        max-height: 100dvh;\n    }\n}\n";
        $this->assertCount(1, $this->pelanggaranDvh($supportsLain));

        // Komentar yang menyebut dvh tidak dihitung.
        $this->assertSame([], $this->pelanggaranDvh("/* dvh: tinggi layar terlihat */\n.a {\n    margin: 0;\n}\n"));
    }

    public function test_aturan_video_layar_miring_memuat_empat_baris_dengan_vh_tepat_sebelum_dvh(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString(
            "    body .kelas-video {\n"
            ."        width: min(100%, calc(100vh * 16 / 9));\n"
            ."        width: min(100%, calc(100dvh * 16 / 9));\n"
            ."        max-width: none;\n"
            ."        max-height: 100vh;\n"
            ."        max-height: 100dvh;\n",
            $css
        );
    }

    public function test_cadangan_vh_selamat_di_css_hasil_build_yang_di_commit(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('public/build/manifest.json')), true);
        $berkas = base_path('public/build/'.$manifest['resources/css/app.css']['file']);
        $this->assertFileExists($berkas);
        $css = (string) file_get_contents($berkas);

        // Peminimalisasi CSS boleh membuang spasi, tetapi tidak boleh membuang baris vh yang mendahului dvh.
        $this->assertStringContainsString(
            'body .kelas-video{width:min(100%,calc(100vh * 16 / 9));width:min(100%,calc(100dvh * 16 / 9));max-width:none;max-height:100vh;max-height:100dvh;',
            $css,
            'Baris vh cadangan hilang dari CSS hasil build: jalankan npm run build dan commit public/build.'
        );
        $this->assertStringContainsString('.kelas-wadah{min-height:100vh;min-height:100dvh}', $css);

        // Di CSS hasil build pun setiap dvh didahului pasangan vh-nya (deklarasi bersebelahan dalam satu blok). Utilitas Tailwind
        // `supports-[height:100dvh]:h-[100dvh]` terbit di dalam @supports (height:100dvh) dan sah tanpa cadangan: dibuang dari pemeriksaan.
        $css = (string) preg_replace('/@supports\s*\(height:\s*100dvh\)\s*\{[^{}]*\{[^{}]*\}\s*\}/', '', $css);
        $this->assertStringNotContainsString('@supports (height:100dvh)', $css, 'Pola @supports bertingkat tidak lagi dikenali; perbarui tes ini.');
        preg_match_all('/([a-z-]+):([^;{}]*\d)dvh([^;{}]*)(?=[;}])/', $css, $semua, PREG_SET_ORDER);
        foreach ($semua as $cocok) {
            $this->assertStringContainsString(
                $cocok[1].':'.$cocok[2].'vh'.$cocok[3].';'.$cocok[1].':'.$cocok[2].'dvh'.$cocok[3],
                $css,
                "CSS build memakai `{$cocok[1]}:{$cocok[2]}dvh{$cocok[3]}` tanpa deklarasi vh tepat sebelumnya."
            );
        }
    }

    public function test_tombol_sebelumnya_dan_berikutnya_viewer_pdf_punya_aria_label_berbahasa_indonesia(): void
    {
        $blade = (string) file_get_contents(resource_path('views/livewire/classroom/show.blade.php'));

        // Tag pembuka tombol ditutup di `class="` (atribut :disabled memuat `>=`, jadi `[^>]*>` memotongnya di tengah).
        preg_match('/<button\s+@click="previousPage\(\)".*?class="/s', $blade, $sebelumnya);
        preg_match('/<button\s+@click="nextPage\(\)".*?class="/s', $blade, $berikutnya);

        $this->assertNotEmpty($sebelumnya, 'Tombol previousPage() tidak ditemukan.');
        $this->assertNotEmpty($berikutnya, 'Tombol nextPage() tidak ditemukan.');
        $this->assertStringContainsString('aria-label="Halaman sebelumnya"', $sebelumnya[0]);
        $this->assertStringContainsString('aria-label="Halaman berikutnya"', $berikutnya[0]);

        // Tulisan yang terlihat di desktop tidak berubah.
        $this->assertStringContainsString('>Sebelumnya</span>', $blade);
        $this->assertStringContainsString('>Berikutnya</span>', $blade);
    }
}
