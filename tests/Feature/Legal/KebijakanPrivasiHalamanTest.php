<?php

namespace Tests\Feature\Legal;

use Tests\TestCase;

/**
 * L-20: halaman /kebijakan-privasi dengan berkas repo SUNGGUHAN (resources/content/kebijakan-privasi.md), tanpa menimpa config.
 * Teks kebijakan disetujui pemilik dan tidak boleh diubah developer; tes "kesetiaan" membuktikan render tidak mengubah satu kata pun.
 */
class KebijakanPrivasiHalamanTest extends TestCase
{
    private const BERKAS = 'resources/content/kebijakan-privasi.md';

    private const JUDUL_BAGIAN = [
        '1. Data yang Kami Kumpulkan',
        '2. Dasar Hukum dan Tujuan Penggunaan',
        '3. Verifikasi Sertifikat',
        '4. Pihak yang Menerima Data',
        '5. Cookie dan Pilihan Anda',
        '6. Keamanan Data',
        '7. Jangka Waktu Penyimpanan',
        '8. Hak Anda',
        '9. Cara Mengajukan Permintaan',
        '10. Data Anak',
        '11. Perubahan Kebijakan',
        '12. Kontak',
    ];

    private function halaman(): string
    {
        return $this->get('/kebijakan-privasi')->assertOk()->getContent();
    }

    /** Isi <article> (badan kebijakan) dari halaman. */
    private function badan(string $html): string
    {
        $this->assertSame(1, preg_match('#<article data-kebijakan-privasi[^>]*>(.*?)</article>#s', $html, $m), 'Badan kebijakan tidak ditemukan.');

        return $m[1];
    }

    /** @return list<string> kata-kata berurutan dari HTML (tag dibuang, entitas diterjemahkan, pembatas blok dan <br> jadi spasi). */
    private function kataDariHtml(string $html): array
    {
        $html = preg_replace('#<(?:br|/p|/li|/h[1-6]|/ul|/ol|/summary)\b[^>]*>#i', ' ', $html);
        $teks = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_split('/\s+/u', trim($teks)) ?: [];
    }

    /** @return list<string> kata-kata berurutan dari sumber Markdown dengan SINTAKS dibuang (penanda judul, daftar, cetak tebal, escape). */
    private function kataDariSumber(string $markdown): array
    {
        $markdown = str_replace('\\*', "\x01", $markdown); // tanda bintang yang di-escape adalah TEKS (contoh nama tersamar)
        $markdown = preg_replace(['/^#{1,6}\s+/m', '/^\s*-\s+/m', '/\*\*/'], '', $markdown);
        $markdown = str_replace("\x01", '*', (string) $markdown);

        return preg_split('/\s+/u', trim($markdown)) ?: [];
    }

    public function test_halaman_200_memuat_judul_dua_belas_bagian_dan_butir_wajib(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('Kebijakan Privasi LMS Trilogika Edutama', $html);
        foreach (self::JUDUL_BAGIAN as $judul) {
            $this->assertMatchesRegularExpression('#<h2 id="[^"]+">'.preg_quote($judul, '#').'</h2>#', $html, $judul);
        }
        foreach (['Midtrans', 'Meta', '180 hari', '10 (sepuluh) tahun', 'info@trilogikaedutama.id'] as $butir) {
            $this->assertStringContainsString($butir, $html, $butir);
        }
        $this->assertStringContainsString('data-consent-open', $html);
        $this->assertStringContainsString('Atur preferensi cookie', $html);
    }

    public function test_tepat_dua_belas_h2_dan_tepat_satu_h1(): void
    {
        $html = $this->halaman();

        $this->assertSame(12, preg_match_all('#<h2[\s>]#', $html));
        $this->assertSame(1, preg_match_all('#<h1[\s>]#', $html), 'Halaman harus punya tepat satu H1.');
        $this->assertMatchesRegularExpression('#<h1[^>]*>Kebijakan Privasi LMS Trilogika Edutama</h1>#', $html);
    }

    public function test_tidak_ada_sedang_disiapkan_bila_berkas_ada(): void
    {
        $this->assertStringNotContainsString('sedang disiapkan', $this->halaman());
    }

    public function test_berkas_repo_ada_tanpa_placeholder_dan_tanpa_komentar_html(): void
    {
        $jalur = base_path(self::BERKAS);
        $this->assertFileExists($jalur);
        $isi = (string) file_get_contents($jalur);

        $this->assertStringNotContainsString('TANGGAL_BERLAKU', $isi);
        $this->assertStringNotContainsString('{{', $isi);
        $this->assertStringNotContainsString('<!--', $isi, 'Komentar HTML di baris pertama sudah dibuang.');
        $this->assertStringStartsWith('# Kebijakan Privasi LMS Trilogika Edutama', $isi);
    }

    public function test_jalur_berkas_bawaan_ada_di_kode_bukan_di_env(): void
    {
        $this->assertSame(resource_path('content/kebijakan-privasi.md'), config('tracking.privacy_policy_file'));
        $this->assertStringNotContainsString('PRIVACY_POLICY_FILE', (string) file_get_contents(base_path('config/tracking.php')), 'Tanpa kunci env baru.');
    }

    public function test_tanggal_berlaku_tampil_sebagai_tanggal_nyata_bukan_placeholder(): void
    {
        $html = $this->halaman();

        $this->assertStringNotContainsString('TANGGAL_BERLAKU', $html);
        $bulan = '(?:Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)';
        $tanggal = '\d{1,2} '.$bulan.' \d{4}';
        $this->assertMatchesRegularExpression('#Berlaku sejak: '.$tanggal.' · Terakhir diperbarui: '.$tanggal.'#u', $html);
    }

    public function test_kesetiaan_teks_tampil_sama_dengan_sumber_kata_demi_kata(): void
    {
        $html = $this->halaman();
        preg_match('#<h1[^>]*>(.*?)</h1>#s', $html, $h1);

        $tampil = $this->kataDariHtml($h1[1].' '.$this->badan($html));
        $sumber = $this->kataDariSumber((string) file_get_contents(base_path(self::BERKAS)));

        $this->assertNotEmpty($sumber);
        $this->assertSame($sumber, $tampil, 'Render mengubah, menghilangkan, atau menyisipkan kata dibanding teks final.');
    }

    public function test_contoh_nama_tersamar_tampil_utuh_dengan_tanda_bintang(): void
    {
        $badan = $this->badan($this->halaman());

        $this->assertStringContainsString('(contoh: S**i R*****i)', $badan);
        $this->assertStringNotContainsString('S<strong>', $badan, 'Tanda bintang tidak boleh terbaca sebagai cetak tebal.');
        $this->assertStringNotContainsString('<em>', $badan);
    }

    public function test_alamat_dan_kontak_bagian_12_tampil_sebagai_baris_terpisah(): void
    {
        $badan = $this->badan($this->halaman());

        $this->assertStringContainsString(
            "Trilogika Edutama Training Institute<br>\nGrha Trilogika, Jl. Ontoseno No. 47, Jambon 01/21, Trihanggo, Gamping, Sleman, DI Yogyakarta 55291<br>\nEmail: ",
            $badan,
        );
        $this->assertMatchesRegularExpression('#Email: <a href="mailto:info@trilogikaedutama\.id">info@trilogikaedutama\.id</a> · Telepon/WhatsApp: \+62 857-0124-6319 · Website: <a [^>]*href="https://trilogikaedutama\.id">https://trilogikaedutama\.id</a>#u', $badan);
    }

    public function test_daftar_bersarang_bagian_4_dan_daftar_huruf_bagian_1_tampil_benar(): void
    {
        $badan = $this->badan($this->halaman());

        // Bagian 4: tiga butir Meta bersarang DI DALAM butir "Meta Platforms" (<ul> di dalam <li>).
        $this->assertMatchesRegularExpression('#<li><strong>Meta Platforms</strong>.*?hanya untuk pengukuran iklan:\s*<ul>\s*<li>bila Anda <strong>menyetujui</strong>.*?</li>\s*<li>bila Anda <strong>menolak</strong>.*?</li>\s*<li>Kebijakan Meta: <a .*?</a></li>\s*</ul>\s*</li>#s', $badan);
        // Bagian 1: setiap "a. ..." sampai "f. ..." diikuti daftar butirnya.
        foreach (['a. Data akun dan pendaftaran', 'b. Data penagihan perusahaan', 'c. Data transaksi', 'd. Data belajar', 'e. Data teknis dan cookie', 'f. Data permintaan penawaran in-house'] as $subjudul) {
            $this->assertMatchesRegularExpression('#<p>'.preg_quote($subjudul, '#').'[^<]*(?:&quot;[^<]*)?</p>\s*<ul>#u', $badan, $subjudul);
        }
    }

    public function test_url_polos_menjadi_tautan_eksternal_dan_email_menjadi_mailto(): void
    {
        $badan = $this->badan($this->halaman());

        foreach (['https://trilogikaedutama.id/privacy-policy', 'https://midtrans.com/id/privacy-notice', 'https://www.facebook.com/privacy/policy', 'https://policies.google.com/privacy', 'https://trilogikaedutama.id'] as $url) {
            $this->assertMatchesRegularExpression('#<a rel="noopener noreferrer" target="_blank" href="'.preg_quote($url, '#').'">'.preg_quote($url, '#').'</a>#', $badan, $url);
        }
        // mailto: tetap tautan biasa (tanpa target dan rel).
        $this->assertSame(2, preg_match_all('#<a href="mailto:info@trilogikaedutama\.id">info@trilogikaedutama\.id</a>#', $badan));
        $this->assertSame(0, preg_match('#<a [^>]*mailto:[^>]*(?:target|rel)=#', $badan));
    }

    public function test_setiap_tautan_di_badan_yang_keluar_dari_situs_memakai_target_blank_dan_rel_aman(): void
    {
        $badan = $this->badan($this->halaman());

        preg_match_all('#<a ([^>]*)>#', $badan, $tautan);
        $this->assertNotEmpty($tautan[1]);
        foreach ($tautan[1] as $atribut) {
            if (str_contains($atribut, 'href="mailto:')) {
                continue;
            }
            $this->assertStringContainsString('target="_blank"', $atribut);
            $this->assertStringContainsString('rel="noopener noreferrer"', $atribut);
        }
    }

    public function test_seo_judul_deskripsi_canonical_dan_tanpa_noindex(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('<title>Kebijakan Privasi — LMS Trilogika</title>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('privacy').'">', $html);
        $this->assertStringNotContainsString('noindex', $html);

        $this->assertSame(1, preg_match('#<meta name="description" content="([^"]*)">#', $html, $m));
        $deskripsi = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringStartsWith('Kebijakan Privasi ini menjelaskan bagaimana Trilogika Edutama Training Institute', $deskripsi);
        $this->assertStringNotContainsString('Berlaku sejak', $deskripsi);
        $this->assertLessThanOrEqual(160, mb_strlen($deskripsi));
        $this->assertStringEndsWith('…', $deskripsi);
        $this->assertStringContainsString('<meta property="og:description" content="'.$m[1].'">', $html);

        // Dipotong di batas kata: potongan adalah awalan paragraf pembuka dan karakter sesudahnya adalah spasi.
        $sumber = (string) file_get_contents(base_path(self::BERKAS));
        $pembuka = preg_split('/\R\R/', $sumber)[2];
        $pembuka = str_replace(['**', '\\*'], ['', '*'], $pembuka);
        $potongan = mb_substr($deskripsi, 0, -1);
        $this->assertStringStartsWith($potongan, $pembuka);
        $this->assertSame(' ', mb_substr($pembuka, mb_strlen($potongan), 1));
    }

    public function test_daftar_isi_dua_belas_bagian_semua_jangkar_punya_sasaran_dan_id_tidak_ganda(): void
    {
        $html = $this->halaman();

        $this->assertSame(1, preg_match('#<nav aria-label="Daftar isi"[^>]*>(.*?)</nav>#s', $html, $nav));
        preg_match_all('#<a href="\#([^"]+)"[^>]*>(.*?)</a>#s', $nav[1], $tautan, PREG_SET_ORDER);
        $this->assertCount(12, $tautan);
        foreach ($tautan as $i => [, $id, $teks]) {
            $this->assertSame(self::JUDUL_BAGIAN[$i], trim(strip_tags($teks)));
            $this->assertSame(1, substr_count($html, 'id="'.$id.'"'), "Jangkar #$id harus punya tepat satu sasaran.");
        }

        preg_match_all('#\sid="([^"]+)"#', $nav[1].$this->badan($html), $semuaId);
        $this->assertSame($semuaId[1], array_values(array_unique($semuaId[1])), 'Ada id ganda.');
    }

    public function test_daftar_isi_tidak_memuat_teks_ke_dalam_badan_dan_tetap_tertutup_tanpa_js(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('<details>', $html);
        $this->assertStringNotContainsString('<details open', $html);
        $this->assertStringNotContainsString('¶', $html, 'Tanda pilin judul akan menambah teks pada kebijakan.');
    }

    public function test_tombol_preferensi_cookie_ada_di_bawah_badan_kebijakan(): void
    {
        $html = $this->halaman();

        $this->assertLessThan(strpos($html, 'data-consent-open class="min-h-[44px]'), strpos($html, '</article>'));
        $this->assertStringContainsString('class="min-h-[44px] text-primary font-bold underline">Atur preferensi cookie</button>', $html);
    }

    public function test_banner_cookie_dan_footer_program_tetap_menautkan_halaman_yang_sama(): void
    {
        $html = $this->halaman();

        $this->assertStringContainsString('<a href="'.route('privacy').'" class="underline hover:text-primary">Kebijakan privasi</a>', $html);
    }
}
