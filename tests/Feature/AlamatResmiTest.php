<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use FilesystemIterator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Alamat resmi di situs publik (disetujui pemilik, 1 Januari 2027). Footer frontend dan halaman Tentang Kami dulu menulis
 * "Jl. Kabupaten, Jambon 01/21, Trihanggo, Gamping, Sleman, Yogyakarta 55291" (salah). Yang benar memuat nama gedung dan nama
 * jalan. Tes ini memastikan (1) kedua tempat memuat alamat resmi persis, dan (2) pemindai statis atas `resources/views`
 * (bukan docs) tidak menemukan lagi alamat lama atau potongan alamat yang bukan alamat resmi utuh di view mana pun.
 */
class AlamatResmiTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT_RESMI = 'Grha Trilogika, Jl. Ontoseno No. 47, Jambon 01/21, Trihanggo, Gamping, Sleman, Daerah Istimewa Yogyakarta 55291';

    private function dom(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /** @return list<string> Teks (spasi dirapatkan) tiap elemen yang cocok dengan XPath. */
    private function teks(string $html, string $xpath): array
    {
        $hasil = [];
        foreach ($this->dom($html)->query($xpath) as $node) {
            $hasil[] = trim(preg_replace('/\s+/u', ' ', $node->textContent));
        }

        return $hasil;
    }

    /**
     * Potongan alamat yang tersisa SETELAH alamat resmi utuh dibuang dari isi berkas (spasi dirapatkan, jadi alamat yang
     * terpecah beberapa baris tetap dikenali). Kosong berarti berkas bersih.
     *
     * @return list<string>
     */
    private function sisaAlamat(string $isi): array
    {
        // Tag sederhana dibuang dan entitas diterjemahkan dulu, supaya "Jl.&nbsp;Kabupaten" dan "Jl. <b>Kabupaten</b>" ikut tertangkap.
        $isi = html_entity_decode((string) preg_replace('#</?[a-z][^>]*>#i', '', $isi), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $isi = str_replace(self::ALAMAT_RESMI, '', (string) preg_replace('/\s+/u', ' ', $isi));
        preg_match_all('/(?:Jln?|Jalan)\.?\s*Kabupaten|Jambon|Trihanggo|Ontoseno|Grha Trilogika|55291/iu', $isi, $cocok);

        return $cocok[0];
    }

    /** @return array<string, string> jalur relatif => isi, untuk SEMUA berkas di resources/views (bukan hanya .blade.php). */
    private function isiSemuaView(): array
    {
        $dasar = resource_path('views');
        $hasil = [];
        $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dasar, FilesystemIterator::SKIP_DOTS));
        foreach ($iter as $berkas) {
            if ($berkas->isFile()) {
                $hasil[ltrim(str_replace($dasar, '', str_replace('\\', '/', $berkas->getPathname())), '/')] = file_get_contents($berkas->getPathname());
            }
        }
        ksort($hasil);

        return $hasil;
    }

    public function test_footer_beranda_memuat_alamat_resmi_persis(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(
            [self::ALAMAT_RESMI],
            $this->teks($html, '//footer//span[contains(normalize-space(.), "Jambon")]'),
            'Footer beranda harus memuat alamat resmi persis satu kali.'
        );
        $this->assertStringNotContainsString('Kabupaten', implode(' ', $this->teks($html, '//footer')), 'Footer tidak memuat alamat lama.');
    }

    public function test_footer_terpasang_juga_di_halaman_frontend_lain_dengan_alamat_yang_sama(): void
    {
        foreach (['/about', '/courses', '/help-center'] as $jalur) {
            $html = $this->get($jalur)->assertOk()->getContent();

            $this->assertSame(
                [self::ALAMAT_RESMI],
                $this->teks($html, '//footer//span[contains(normalize-space(.), "Jambon")]'),
                "Footer di $jalur harus memuat alamat resmi persis.",
            );
            $this->assertStringNotContainsString('Jl. Kabupaten', $html, "$jalur masih memuat alamat lama.");
        }
    }

    public function test_halaman_tentang_kami_memuat_alamat_resmi_persis_di_kartu_lokasi(): void
    {
        $html = $this->get(route('about'))->assertOk()->getContent();

        $this->assertSame(
            [self::ALAMAT_RESMI],
            $this->teks($html, '//section[@id="section-contact"]//p[contains(normalize-space(.), "Jambon")]'),
            'Kartu Lokasi di Tentang Kami harus memuat alamat resmi persis.'
        );
        $this->assertSame(['Lokasi'], $this->teks($html, '//section[@id="section-contact"]//h3[normalize-space(.)="Lokasi"]'));
        $this->assertStringNotContainsString('Kabupaten', implode(' ', $this->teks($html, '//section[@id="section-contact"]')), 'Bagian kontak tidak memuat alamat lama.');
    }

    public function test_email_dan_telepon_di_footer_tidak_ikut_berubah(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(['info@trilogikaedutama.id'], $this->teks($html, '//footer//a[@href="mailto:info@trilogikaedutama.id"]'));
        $this->assertSame(['+62 857 0124 6319'], $this->teks($html, '//footer//a[@href="tel:+6285701246319"]'));
    }

    public function test_pemindai_statis_tidak_menemukan_alamat_lama_di_view_mana_pun(): void
    {
        $sisa = [];
        foreach ($this->isiSemuaView() as $jalur => $isi) {
            if ($this->sisaAlamat($isi) !== []) {
                $sisa[$jalur] = $this->sisaAlamat($isi);
            }
        }

        $this->assertSame([], $sisa, "Alamat lama atau potongan alamat yang bukan alamat resmi utuh ditemukan di view:\n".json_encode($sisa, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function test_pemindai_memang_memuat_alamat_resmi_di_dua_tempat_yang_dikenal(): void
    {
        $isi = $this->isiSemuaView();

        foreach (['components/frontend/footer.blade.php', 'about.blade.php'] as $berkas) {
            $this->assertArrayHasKey($berkas, $isi);
            $this->assertSame(1, substr_count(preg_replace('/\s+/u', ' ', $isi[$berkas]), self::ALAMAT_RESMI), "$berkas harus memuat alamat resmi tepat satu kali.");
        }
    }

    public function test_pemindai_mengenali_alamat_lama_dan_potongannya(): void
    {
        $lama = 'Jl. Kabupaten, Jambon 01/21, Trihanggo, Gamping, Sleman, Yogyakarta 55291';

        $this->assertNotSame([], $this->sisaAlamat($lama), 'Alamat lama harus tertangkap.');
        $this->assertNotSame([], $this->sisaAlamat("Jl.\n   Kabupaten"), 'Alamat lama yang terpecah baris harus tertangkap.');
        $this->assertNotSame([], $this->sisaAlamat('Jalan Kabupaten km 5'), 'Penulisan "Jalan Kabupaten" harus tertangkap.');
        $this->assertNotSame([], $this->sisaAlamat('<p>Jln. Kabupaten 5, Sleman</p>'), 'Penulisan "Jln. Kabupaten" harus tertangkap.');
        $this->assertNotSame([], $this->sisaAlamat('<p>Jl.&nbsp;Kabupaten 5</p>'), 'Spasi tak-terputus (entitas) harus tertangkap.');
        $this->assertNotSame([], $this->sisaAlamat('<p>Jl. <b>Kabupaten</b> 5</p>'), 'Kata yang dibelah tag harus tertangkap.');
        $this->assertNotSame([], $this->sisaAlamat('Hubungi kami di Jambon 01/21'), 'Potongan alamat tanpa alamat utuh harus tertangkap.');
        $this->assertNotSame([], $this->sisaAlamat('Grha Trilogika, Jl. Ontoseno No. 47 Yogyakarta'), 'Alamat resmi yang terpotong harus tertangkap.');
        $this->assertSame([], $this->sisaAlamat('<span>'.self::ALAMAT_RESMI.'</span>'), 'Alamat resmi utuh harus lolos.');
        $this->assertSame([], $this->sisaAlamat("<span>\n   Grha Trilogika, Jl. Ontoseno No. 47, Jambon 01/21, Trihanggo,\n   Gamping, Sleman, Daerah Istimewa Yogyakarta 55291\n</span>"), 'Alamat resmi utuh yang terpecah baris harus lolos.');
    }
}
