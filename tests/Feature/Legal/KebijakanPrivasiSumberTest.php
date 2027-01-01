<?php

namespace Tests\Feature\Legal;

use App\Support\PrivacyPolicy;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

/**
 * L-20: urutan sumber (berkas repo, cadangan PRIVACY_POLICY_TEXT, "sedang disiapkan") dan keamanan render Markdown.
 * Semua memakai berkas sementara lewat config('tracking.privacy_policy_file'); berkas repo sungguhan diuji di KebijakanPrivasiHalamanTest.
 * Tes di sini juga berfungsi sebagai "pembunuh mutan" untuk renderer: html_input, allow_unsafe_links, ExternalLink, urutan sumber,
 * soft_break, dan id judul masing-masing punya tes yang gagal bila opsinya diubah.
 */
class KebijakanPrivasiSumberTest extends TestCase
{
    /** @var list<string> */
    private array $sementara = [];

    protected function tearDown(): void
    {
        foreach ($this->sementara as $jalur) {
            @unlink($jalur);
        }

        parent::tearDown();
    }

    private function berkas(string $isi): string
    {
        $jalur = tempnam(sys_get_temp_dir(), 'kp-l20-');
        file_put_contents($jalur, $isi);
        $this->sementara[] = $jalur;
        config(['tracking.privacy_policy_file' => $jalur]);

        return $jalur;
    }

    private function tanpaBerkas(): void
    {
        config(['tracking.privacy_policy_file' => sys_get_temp_dir().'/kp-l20-tidak-ada-'.bin2hex(random_bytes(6)).'.md']);
    }

    private function halaman(): string
    {
        return $this->get('/kebijakan-privasi')->assertOk()->getContent();
    }

    private function badan(string $html): string
    {
        $this->assertSame(1, preg_match('#<article data-kebijakan-privasi[^>]*>(.*?)</article>#s', $html, $m), 'Badan kebijakan tidak ditemukan.');

        return $m[1];
    }

    // ------------------------------------------------------------ Urutan sumber

    public function test_berkas_menang_atas_cadangan_env(): void
    {
        $this->berkas("# Judul Berkas\n\nISI-BERKAS-UNIK.\n");
        config(['tracking.privacy_policy' => 'ISI-ENV-UNIK']);

        $html = $this->halaman();

        $this->assertStringContainsString('ISI-BERKAS-UNIK', $html);
        $this->assertStringNotContainsString('ISI-ENV-UNIK', $html);
        $this->assertStringNotContainsString('sedang disiapkan', $html);
        $this->assertSame(PrivacyPolicy::SUMBER_BERKAS, PrivacyPolicy::muat()->sumber);
    }

    public function test_berkas_hilang_memakai_env_sebagai_teks_polos_yang_di_escape(): void
    {
        $this->tanpaBerkas();
        config(['tracking.privacy_policy' => "Kebijakan kami.\nBaris dua <script>alert(1)</script> **bukan tebal**"]);

        $html = $this->halaman();

        $this->assertStringContainsString('Kebijakan kami.', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('**bukan tebal**', $html, 'Cadangan env TIDAK di-parse sebagai Markdown (perilaku lama).');
        $this->assertStringContainsString('whitespace-pre-line', $html);
        $this->assertStringNotContainsString('sedang disiapkan', $html);
        $this->assertSame(PrivacyPolicy::SUMBER_ENV, PrivacyPolicy::muat()->sumber);
    }

    public function test_berkas_dan_env_kosong_menampilkan_sedang_disiapkan(): void
    {
        $this->tanpaBerkas();
        config(['tracking.privacy_policy' => null]);

        $this->assertStringContainsString('sedang disiapkan', $this->halaman());

        config(['tracking.privacy_policy' => "  \n\t "]);
        $this->assertStringContainsString('sedang disiapkan', $this->halaman());
        $this->assertSame(PrivacyPolicy::SUMBER_KOSONG, PrivacyPolicy::muat()->sumber);
    }

    public function test_berkas_kosong_atau_hanya_spasi_jatuh_ke_env_dan_bila_env_kosong_ke_sedang_disiapkan(): void
    {
        config(['tracking.privacy_policy' => 'ISI-ENV-UNIK']);

        foreach (['', "  \n\r\n\t  ", "\xEF\xBB\xBF \n"] as $isi) {
            $this->berkas($isi);
            $html = $this->halaman();
            $this->assertStringContainsString('ISI-ENV-UNIK', $html);
            $this->assertStringNotContainsString('data-kebijakan-privasi', $html);
        }

        config(['tracking.privacy_policy' => null]);
        $this->assertStringContainsString('sedang disiapkan', $this->halaman());
    }

    public function test_jalur_berupa_direktori_atau_kosong_tidak_menyebabkan_500_dan_jatuh_ke_env(): void
    {
        config(['tracking.privacy_policy' => 'ISI-ENV-UNIK']);

        foreach ([sys_get_temp_dir(), '', null] as $jalur) {
            config(['tracking.privacy_policy_file' => $jalur]);
            $this->assertStringContainsString('ISI-ENV-UNIK', $this->halaman());
        }
    }

    public function test_berkas_bukan_utf8_tidak_menyebabkan_500_dan_jatuh_ke_env(): void
    {
        $this->berkas("# Judul\n\nIsi rusak \xC3\x28 \xFF\xFE.\n");
        config(['tracking.privacy_policy' => 'ISI-ENV-UNIK']);

        $this->assertStringContainsString('ISI-ENV-UNIK', $this->halaman());
    }

    public function test_perubahan_berkas_langsung_terbaca_tanpa_cache_basi(): void
    {
        $jalur = $this->berkas("# Judul\n\nVERSI-SATU.\n");
        $this->assertStringContainsString('VERSI-SATU', $this->halaman());

        file_put_contents($jalur, "# Judul\n\nVERSI-DUA.\n");
        clearstatcache();

        $html = $this->halaman();
        $this->assertStringContainsString('VERSI-DUA', $html);
        $this->assertStringNotContainsString('VERSI-SATU', $html);
    }

    public function test_berkas_dengan_bom_utf8_tetap_terbaca_dan_judulnya_dikenali(): void
    {
        $this->berkas("\xEF\xBB\xBF# Judul Dengan BOM\n\nIsi.\n");

        $html = $this->halaman();

        $this->assertMatchesRegularExpression('#<h1[^>]*>Judul Dengan BOM</h1>#', $html);
        $this->assertStringNotContainsString("\xEF\xBB\xBF", $this->badan($html));
    }

    // ------------------------------------------------------------ Judul: tepat satu H1 di semua kasus

    public function test_tepat_satu_h1_pada_sumber_berkas_env_dan_sedang_disiapkan(): void
    {
        $this->berkas("# Judul Uji\n\nIsi.\n");
        $this->assertSame(1, preg_match_all('#<h1[\s>]#', $this->halaman()));

        $this->tanpaBerkas();
        config(['tracking.privacy_policy' => 'Teks cadangan.']);
        $html = $this->halaman();
        $this->assertSame(1, preg_match_all('#<h1[\s>]#', $html));
        $this->assertMatchesRegularExpression('#<h1[^>]*>Kebijakan Privasi</h1>#', $html);

        config(['tracking.privacy_policy' => null]);
        $html = $this->halaman();
        $this->assertSame(1, preg_match_all('#<h1[\s>]#', $html));
        $this->assertMatchesRegularExpression('#<h1[^>]*>Kebijakan Privasi</h1>#', $html);
    }

    public function test_h1_tambahan_di_berkas_diturunkan_menjadi_h2_supaya_tetap_satu_h1(): void
    {
        $this->berkas("# Judul Pertama\n\nPembuka.\n\n# Judul Kedua\n\nIsi.\n\n## Bagian\n\nIsi.\n");

        $html = $this->halaman();

        $this->assertSame(1, preg_match_all('#<h1[\s>]#', $html));
        $this->assertMatchesRegularExpression('#<h1[^>]*>Judul Pertama</h1>#', $html);
        $this->assertMatchesRegularExpression('#<h2 id="[^"]+">Judul Kedua</h2>#', $html);
    }

    public function test_berkas_tanpa_h1_memakai_judul_bawaan_dan_tetap_menampilkan_badan(): void
    {
        $this->berkas("Paragraf saja tanpa judul.\n\n## Bagian Satu\n\nIsi.\n");

        $html = $this->halaman();

        $this->assertSame(1, preg_match_all('#<h1[\s>]#', $html));
        $this->assertMatchesRegularExpression('#<h1[^>]*>Kebijakan Privasi</h1>#', $html);
        $this->assertStringContainsString('Paragraf saja tanpa judul.', $this->badan($html));
    }

    public function test_judul_berisi_markup_atau_html_hanya_tampil_sebagai_teks_aman(): void
    {
        $this->berkas("# Judul **tebal** <b>mentah</b> & \"kutip\"\n\nIsi.\n");

        $html = $this->halaman();

        $this->assertMatchesRegularExpression('#<h1[^>]*>Judul tebal mentah &amp; &quot;kutip&quot;</h1>#', $html);
        $this->assertStringNotContainsString('<b>mentah</b>', $html);
    }

    // ------------------------------------------------------------ Keamanan Markdown (pembunuh mutan html_input dan allow_unsafe_links)

    public function test_html_mentah_di_berkas_tidak_tampil(): void
    {
        $this->berkas(<<<'MD'
        # Judul Uji

        <script>alert('xss-blok')</script>

        Paragraf dengan <img src=x onerror="alert('xss-img')"> sisipan, <iframe src="https://evil.example/x"></iframe> dan <b onclick="x()">tebal</b>.

        <div onclick="x()">blok mentah</div>

        <style>body{display:none}</style>
        MD);

        $badan = $this->badan($this->halaman());

        foreach (['<script', '<img', '<iframe', '<style', 'onerror', 'onclick', '<div', '<b ', '<b>', 'xss-blok'] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $badan, $terlarang);
        }
        $this->assertStringContainsString('Paragraf dengan', $badan);
    }

    public function test_tautan_javascript_data_dan_vbscript_dibuang(): void
    {
        $this->berkas(<<<'MD'
        # Judul Uji

        [klik satu](javascript:alert(1)) dan [klik dua](JaVaScRiPt:alert(2)) dan [klik tiga](data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==) dan [klik empat](vbscript:msgbox(1)) dan [klik lima](  javascript:alert(5))

        <javascript:alert(6)>

        [aman](https://example.org/aman)
        MD);

        $badan = $this->badan($this->halaman());

        // Tujuan berbahaya dibuang: tautannya menjadi <a> tanpa href, teksnya tetap tampil (teks polos tidak dapat dijalankan).
        $this->assertSame(0, preg_match('#href="\s*(?:javascript|vbscript|data|file):#i', $badan), 'Tidak boleh ada href berskema berbahaya.');
        preg_match_all('#href="([^"]*)"#', $badan, $href);
        $this->assertSame(['https://example.org/aman'], $href[1], 'Satu-satunya href yang lolos adalah tautan aman.');
        $this->assertStringContainsString('<a>klik satu</a>', $badan);
        $this->assertStringContainsString('<a>klik tiga</a>', $badan);
    }

    // ------------------------------------------------------------ Tautan eksternal (pembunuh mutan ExternalLink)

    public function test_tautan_eksternal_target_blank_rel_aman_internal_mailto_dan_jangkar_tanpa_target(): void
    {
        config(['app.url' => 'https://lms.example.test']);
        $this->berkas(<<<'MD'
        # Judul Uji

        [luar](https://example.org/luar) [lms](https://lms.example.test/help-center) [surel](mailto:halo@example.test) [jangkar](#bagian-x) [relatif](/about)

        https://polos.example.org/jalur
        MD);

        $badan = $this->badan($this->halaman());

        $this->assertMatchesRegularExpression('#<a rel="noopener noreferrer" target="_blank" href="https://example.org/luar">luar</a>#', $badan);
        $this->assertMatchesRegularExpression('#<a rel="noopener noreferrer" target="_blank" href="https://polos.example.org/jalur">#', $badan);
        $this->assertStringContainsString('<a href="https://lms.example.test/help-center">lms</a>', $badan);
        $this->assertStringContainsString('<a href="mailto:halo@example.test">surel</a>', $badan);
        $this->assertStringContainsString('<a href="#bagian-x">jangkar</a>', $badan);
        $this->assertStringContainsString('<a href="/about">relatif</a>', $badan);
    }

    // ------------------------------------------------------------ Hasil render tanpa teks (berkas setengah-sunting)

    public function test_berkas_tidak_kosong_tetapi_tanpa_teks_sesudah_render_jatuh_ke_env_lalu_sedang_disiapkan(): void
    {
        $penangkap = Exceptions::fake();

        foreach ([
            'hanya komentar HTML' => "<!-- hanya komentar -->\n",
            'hanya script' => "<script>alert(1)</script>\n",
            'hanya img' => "<img src=x>\n",
            'hanya H1' => "# Hanya Judul\n",
            'H1 dan komentar' => "# Hanya Judul\n\n<!-- TODO: isi dari pemilik -->\n",
        ] as $nama => $isi) {
            $this->berkas($isi);

            config(['tracking.privacy_policy' => 'ISI-ENV-UNIK']);
            $html = $this->halaman();
            $this->assertStringContainsString('ISI-ENV-UNIK', $html, $nama);
            $this->assertStringNotContainsString('data-kebijakan-privasi', $html, $nama);
            $this->assertSame(PrivacyPolicy::SUMBER_ENV, PrivacyPolicy::muat()->sumber, $nama);

            config(['tracking.privacy_policy' => null]);
            $this->assertStringContainsString('sedang disiapkan', $this->halaman(), $nama);
            $this->assertSame(PrivacyPolicy::SUMBER_KOSONG, PrivacyPolicy::muat()->sumber, $nama);
        }

        // Keadaan setengah-sunting itu wajar (bukan kegagalan): tidak dicatat sebagai galat.
        $penangkap->assertNothingReported();
    }

    public function test_komentar_html_di_baris_pertama_dibuang_dan_sisa_teks_tetap_tampil(): void
    {
        $this->berkas("<!-- catatan penyusun -->\n# Judul Uji\n\nISI-BERKAS-UNIK.\n");
        config(['tracking.privacy_policy' => 'ISI-ENV-UNIK']);

        $html = $this->halaman();

        $this->assertStringContainsString('ISI-BERKAS-UNIK', $html);
        $this->assertStringNotContainsString('catatan penyusun', $html);
        $this->assertStringNotContainsString('ISI-ENV-UNIK', $html);
        $this->assertSame(PrivacyPolicy::SUMBER_BERKAS, PrivacyPolicy::muat()->sumber);
    }

    // ------------------------------------------------------------ Pelaporan: hilang senyap, rusak dan tidak terbaca dicatat

    public function test_berkas_tidak_dikonfigurasi_hilang_direktori_atau_kosong_jatuh_ke_env_tanpa_dilaporkan(): void
    {
        $penangkap = Exceptions::fake();
        config(['tracking.privacy_policy' => 'ISI-ENV-UNIK']);

        foreach ([null, '', sys_get_temp_dir()] as $jalur) {
            config(['tracking.privacy_policy_file' => $jalur]);
            $this->assertSame(PrivacyPolicy::SUMBER_ENV, PrivacyPolicy::muat()->sumber);
        }
        $this->tanpaBerkas();
        $this->assertSame(PrivacyPolicy::SUMBER_ENV, PrivacyPolicy::muat()->sumber);
        foreach (['', "  \n\t ", "\xEF\xBB\xBF"] as $isi) {
            $this->berkas($isi);
            $this->assertSame(PrivacyPolicy::SUMBER_ENV, PrivacyPolicy::muat()->sumber);
        }

        $penangkap->assertNothingReported();
    }

    public function test_berkas_bukan_utf8_dilaporkan_sekali_lalu_jatuh_ke_env_tanpa_500(): void
    {
        $penangkap = Exceptions::fake();
        $this->berkas("# Judul\n\nIsi rusak \xC3\x28 \xFF\xFE.\n");
        config(['tracking.privacy_policy' => 'ISI-ENV-UNIK']);

        $this->assertStringContainsString('ISI-ENV-UNIK', $this->halaman());

        $penangkap->assertReportedCount(1);
        $penangkap->assertReported(\UnexpectedValueException::class);
    }

    public function test_berkas_ada_tetapi_tidak_terbaca_dilaporkan_sekali_lalu_jatuh_ke_env_tanpa_500(): void
    {
        // root melewati izin berkas, jadi chmod tidak dapat meniru berkas tak terbaca; CI (non-root) menjalankannya.
        if (! function_exists('posix_geteuid') || posix_geteuid() === 0) {
            $this->markTestSkipped('Butuh pengguna non-root: root membaca berkas berizin 0000.');
        }

        $penangkap = Exceptions::fake();
        $jalur = $this->berkas("# Judul\n\nISI-BERKAS-UNIK.\n");
        config(['tracking.privacy_policy' => 'ISI-ENV-UNIK']);
        chmod($jalur, 0000);
        clearstatcache();

        try {
            $html = $this->halaman();
        } finally {
            chmod($jalur, 0600);
        }

        $this->assertStringContainsString('ISI-ENV-UNIK', $html);
        $this->assertStringNotContainsString('ISI-BERKAS-UNIK', $html);
        $penangkap->assertReportedCount(1);
        $penangkap->assertReported(fn (\RuntimeException $e) => str_contains($e->getMessage(), 'tidak terbaca'));
    }

    // ------------------------------------------------------------ Baris baru tunggal dan daftar isi

    public function test_baris_baru_tunggal_dalam_paragraf_tampil_sebagai_baris_terpisah(): void
    {
        $this->berkas("# Judul Uji\n\nBaris satu\nBaris dua\nBaris tiga\n");

        $this->assertStringContainsString("Baris satu<br>\nBaris dua<br>\nBaris tiga", $this->badan($this->halaman()));
    }

    public function test_daftar_isi_dibuat_dari_h2_dan_tidak_muncul_bila_bagian_kurang_dari_dua(): void
    {
        $this->berkas("# Judul Uji\n\nPembuka.\n\n## Satu\n\nIsi.\n\n## Dua & <i>tiga</i>\n\nIsi.\n");
        $html = $this->halaman();

        $this->assertStringContainsString('<nav aria-label="Daftar isi"', $html);
        $this->assertMatchesRegularExpression('#<a href="\#bagian-satu"[^>]*>Satu</a>#', $html);
        $this->assertMatchesRegularExpression('#<a href="\#(bagian-[^"]+)"[^>]*>Dua &amp; tiga</a>#', $html, 'Teks judul di daftar isi polos dan di-escape.');
        preg_match('#<a href="\#(bagian-[^"]+)"[^>]*>Dua &amp; tiga</a>#', $html, $m);
        $this->assertSame(1, substr_count($html, 'id="'.$m[1].'"'));

        $this->berkas("# Judul Uji\n\nPembuka.\n\n## Hanya Satu\n\nIsi.\n");
        $this->assertStringNotContainsString('<nav aria-label="Daftar isi"', $this->halaman());
    }

    public function test_judul_bagian_kembar_mendapat_id_unik_dan_tiap_tautan_daftar_isi_punya_tepat_satu_sasaran(): void
    {
        $this->berkas("# Judul Uji\n\nPembuka.\n\n## Bagian Dua\n\nA.\n\n## Bagian Dua\n\nB.\n\n## Bagian Dua\n\nC.\n\n## Bagian Dua 1\n\nD.\n");

        $html = $this->halaman();
        $ids = array_column(PrivacyPolicy::muat()->daftarIsi, 'id');

        $this->assertCount(4, $ids);
        $this->assertSame($ids, array_values(array_unique($ids)), 'Judul kembar tetap mendapat id berbeda.');
        foreach ($ids as $id) {
            $this->assertSame(1, substr_count($html, 'id="'.$id.'"'), "id $id harus tepat satu");
            $this->assertStringContainsString('href="#'.$id.'"', $html);
        }
    }

    public function test_judul_bagian_tanpa_teks_tidak_menjadi_tautan_daftar_isi_kosong(): void
    {
        $this->berkas("# Judul Uji\n\nPembuka.\n\n## Satu\n\nA.\n\n##\n\nB.\n\n## Dua\n\nC.\n");

        $this->assertSame(['Satu', 'Dua'], array_column(PrivacyPolicy::muat()->daftarIsi, 'judul'));

        $html = $this->halaman();
        $this->assertSame(1, preg_match('#<nav aria-label="Daftar isi"[^>]*>(.*?)</nav>#s', $html, $nav));
        preg_match_all('#<a href="\#[^"]+"[^>]*>(.*?)</a>#s', $nav[1], $tautan);
        $this->assertSame(['Satu', 'Dua'], array_map('trim', $tautan[1]), 'Tidak ada tautan daftar isi tanpa teks.');
    }

    // ------------------------------------------------------------ Deskripsi

    public function test_deskripsi_dari_paragraf_pembuka_bukan_baris_berlaku_sejak_dan_dipotong_di_batas_kata(): void
    {
        $panjang = str_repeat('kalimat pembuka yang cukup panjang ', 12);
        $this->berkas("# Judul Uji\n\nBerlaku sejak: 1 Januari 2027\n\n{$panjang}\n\n## Bagian\n\nIsi.\n");

        $deskripsi = PrivacyPolicy::muat()->deskripsi;

        $this->assertStringStartsWith('kalimat pembuka yang cukup panjang', $deskripsi);
        $this->assertLessThanOrEqual(160, mb_strlen($deskripsi));
        $this->assertStringEndsWith('…', $deskripsi);
        $this->assertMatchesRegularExpression('/ (?:kalimat|pembuka|yang|cukup|panjang)…$/u', $deskripsi, 'Dipotong di batas kata utuh.');
    }

    public function test_deskripsi_pendek_tidak_dipotong_dan_cadangan_memakai_deskripsi_bawaan(): void
    {
        $this->berkas("# Judul Uji\n\nSatu kalimat pendek.\n");
        $this->assertSame('Satu kalimat pendek.', PrivacyPolicy::muat()->deskripsi);

        $this->tanpaBerkas();
        $this->assertSame(PrivacyPolicy::DESKRIPSI_BAWAAN, PrivacyPolicy::muat()->deskripsi);
    }

    // ------------------------------------------------------------ Struktur

    public function test_view_hanya_mencetak_mentah_hasil_render_policy_html(): void
    {
        $blade = (string) file_get_contents(resource_path('views/legal/privacy.blade.php'));
        $tanpaKomentar = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $blade);

        $this->assertSame(1, substr_count($tanpaKomentar, '{!!'), 'Cetak mentah hanya satu: hasil render Markdown aman.');
        $this->assertStringContainsString('{!! $policy->html !!}', $tanpaKomentar);
        $this->assertStringNotContainsString('config(\'tracking.privacy_policy\')', $tanpaKomentar, 'View tidak membaca config langsung; semua lewat App\Support\PrivacyPolicy.');
    }

    public function test_renderer_memakai_opsi_aman_dan_ekstensi_external_link(): void
    {
        $kode = (string) file_get_contents(app_path('Support/PrivacyPolicy.php'));

        $this->assertStringContainsString("'html_input' => 'strip'", $kode);
        $this->assertStringContainsString("'allow_unsafe_links' => false", $kode);
        $this->assertStringContainsString('new ExternalLinkExtension', $kode);
    }

    public function test_dua_tautan_kembar_antar_sumber_tidak_bocor_antar_permintaan(): void
    {
        $this->berkas("# Judul A\n\nISI-A.\n");
        $this->assertStringContainsString('ISI-A', $this->halaman());

        $this->tanpaBerkas();
        config(['tracking.privacy_policy' => 'ISI-ENV']);
        $html = $this->halaman();
        $this->assertStringContainsString('ISI-ENV', $html);
        $this->assertStringNotContainsString('ISI-A', $html);
    }
}
