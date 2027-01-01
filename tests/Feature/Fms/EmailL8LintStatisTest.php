<?php

namespace Tests\Feature\Fms;

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use Illuminate\Mail\Mailable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fms\Concerns\MembuatDataEmailL8;
use Tests\TestCase;

/**
 * L-8 email: lint statis HTML dan teks kedua email L-8 (konfirmasi pendaftaran, kwitansi susulan). Aturan yang membuat email tahan di klien
 * nyata (Gmail, Outlook desktop, Apple Mail) dijaga sebagai tes, bukan hanya pemeriksaan visual satu kali:
 *  - HTML < 100 KB (Gmail memotong di 102 KB), tanpa tata letak modern yang tidak didukung (flex, grid, position, float);
 *  - tanpa script, link CSS, @import, SVG, font web, iframe, form; semua tabel role=presentation; semua gambar beralt, berlebar, bertinggi;
 *  - semua tautan dan gambar https absolut (atau mailto), tanpa localhost; lang=id; tanpa kata nama kerangka;
 *  - ukuran huruf terbaca (>= 12 px, paragraf badan >= 14 px); kontras warna WCAG AA;
 *  - peningkatan wajib ada (responsif, mode gelap, VML tombol, pre-header) dan setiap kelas semantik punya padanan gaya inline.
 * Dijalankan pada empat bentuk surat, termasuk paket 40 kelas (HTML terbesar).
 */
class EmailL8LintStatisTest extends TestCase
{
    use MembuatDataEmailL8;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pasangLingkunganEmail();
    }

    protected function tearDown(): void
    {
        $this->lepasLingkunganEmail();

        parent::tearDown();
    }

    #[DataProvider('bentukSurat')]
    public function test_html_di_bawah_100_kb(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        $this->assertLessThan(100 * 1024, strlen($html), "$bentuk: HTML terlalu besar (".strlen($html).' byte); Gmail memotong email di 102 KB.');
    }

    #[DataProvider('bentukSurat')]
    public function test_tanpa_tata_letak_modern_dan_elemen_terlarang(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        $this->assertDoesNotMatchRegularExpression('/display\s*:\s*(flex|grid)|position\s*:|float\s*:/i', $html, 'flex, grid, position, float tidak didukung Outlook desktop.');
        $this->assertDoesNotMatchRegularExpression('/<script|<link\b|@import|<svg|@font-face|<iframe|<form|<object|<embed/i', $html, 'Elemen yang dibuang atau diblokir klien email.');
        $this->assertDoesNotMatchRegularExpression('/box-shadow|backdrop-filter|\bcalc\(|\bvar\(--/i', $html, 'Properti yang tidak aman di klien email.');
    }

    #[DataProvider('bentukSurat')]
    public function test_semua_img_beralt_berlebar_dan_bertinggi(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        preg_match_all('/<img\b[^>]*>/i', $html, $img);
        $this->assertGreaterThanOrEqual(2, count($img[0]), "$bentuk: logo header dan logo footer minimal.");

        foreach ($img[0] as $tag) {
            $this->assertMatchesRegularExpression('/\balt="[^"]*"/', $tag, "Tanpa alt: $tag");
            $this->assertMatchesRegularExpression('/\bwidth="\d+"/', $tag, "Tanpa width: $tag");
            $this->assertMatchesRegularExpression('/\bheight="\d+"/', $tag, "Tanpa height: $tag");
            $this->assertMatchesRegularExpression('/display\s*:\s*block/', $tag, "Gambar harus display:block (celah garis di Outlook): $tag");
        }
    }

    #[DataProvider('bentukSurat')]
    public function test_semua_tabel_role_presentation(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        preg_match_all('/<table\b[^>]*>/i', $html, $tabel);
        $this->assertNotEmpty($tabel[0]);

        foreach ($tabel[0] as $tag) {
            $this->assertStringContainsString('role="presentation"', $tag, "Tabel tata letak harus role=presentation: $tag");
        }
    }

    #[DataProvider('bentukSurat')]
    public function test_semua_href_dan_src_https_absolut_atau_mailto_dan_tanpa_localhost(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        preg_match_all('/\b(?:href|src)="([^"]+)"/i', $html, $url);
        $this->assertNotEmpty($url[1]);

        foreach ($url[1] as $alamat) {
            $this->assertTrue(str_starts_with($alamat, 'https://') || str_starts_with($alamat, 'mailto:'), "Bukan https absolut atau mailto: $alamat");
        }

        $tanpaXmlns = (string) preg_replace('/\sxmlns(?::\w+)?="[^"]*"/', '', $html);
        $this->assertDoesNotMatchRegularExpression('#localhost|http://|127\.0\.0\.1#i', $tanpaXmlns, 'Tautan atau gambar jatuh ke localhost.');
        $this->assertDoesNotMatchRegularExpression('#javascript:|data:text/html#i', $html);
    }

    #[DataProvider('bentukSurat')]
    public function test_bahasa_indonesia_tanpa_kata_kerangka_dan_tanpa_kata_klaim_masa_akses(string $bentuk): void
    {
        $mail = $this->suratContoh($bentuk);
        $html = $this->htmlSurat($mail);
        $teks = $this->teksPolos($mail);

        $this->assertStringContainsString('<html lang="id"', $html);
        $this->assertDoesNotMatchRegularExpression('/laravel/i', $html.$teks, 'Nama kerangka tidak boleh tampil ke pembeli.');
        // TeksMasaAksesPenjagaTest menjaga ketiga kata ini di app, resources, config, lang, routes; email yang sudah terkirim ikut dijaga di sini.
        // Pola dirangkai dari potongan supaya berkas tes ini sendiri tidak memuat kata-kata itu (aturan: tidak ada di berkas baru mana pun).
        $this->assertDoesNotMatchRegularExpression('/selama'.'nya|seumur'.' hidup|life'.'time/i', $html.$teks);
        $this->assertDoesNotMatchRegularExpression('/\bFree\b|\bDownload\b|\bCertificate\b|\bReady\b|Dear |Thank you/', $html.$teks, 'Sisa teks Inggris.');
    }

    #[DataProvider('bentukSurat')]
    public function test_alamat_email_yang_muncul_hanya_support_dan_penerima(string $bentuk): void
    {
        $mail = $this->suratContoh($bentuk);
        $penerima = $bentuk === 'konfirmasi-tanpa-lampiran' ? 'bagas.pratama@contoh.test'
            : ($bentuk === 'konfirmasi-paket-40' ? 'siti.nurhaliza@contoh.test' : 'rina.kusumawardani@contoh.test');

        foreach ([strip_tags($this->htmlSurat($mail)), $this->teksPolos($mail)] as $isi) {
            preg_match_all('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', $isi, $cocok);
            $asing = array_values(array_diff(array_unique($cocok[0]), ['support@trilogikaedutama.id', $penerima]));

            $this->assertSame([], $asing, "$bentuk: alamat email lain muncul di email pembeli.");
        }
    }

    #[DataProvider('bentukSurat')]
    public function test_ukuran_huruf_terbaca(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));
        // Pre-header tersembunyi (font-size:1px, display:none) bukan teks yang dibaca.
        $terlihat = (string) preg_replace('#<div style="display:none;[^>]*>.*?</div>#s', '', $html);

        preg_match_all('/font-size\s*:\s*(\d+(?:\.\d+)?)px/i', $terlihat, $ukuran);
        $this->assertNotEmpty($ukuran[1]);
        $this->assertGreaterThanOrEqual(12.0, (float) min($ukuran[1]), "$bentuk: ada teks di bawah 12 px.");

        // Paragraf badan (<p class="t-isi">) minimal 14 px; teks bantu (<p class="t-redup">, 13 px) hanya dijamin >= 12 px di atas.
        preg_match_all('/<p\b[^>]*class="t-isi"[^>]*font-size\s*:\s*(\d+(?:\.\d+)?)px/i', $terlihat, $paragraf);
        $this->assertNotEmpty($paragraf[1]);
        $this->assertGreaterThanOrEqual(14.0, (float) min($paragraf[1]), "$bentuk: paragraf badan di bawah 14 px.");
    }

    #[DataProvider('bentukSurat')]
    public function test_peningkatan_wajib_ada(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        $this->assertStringContainsString('@media screen and (max-width: 480px)', $html, 'Responsif HP.');
        $this->assertStringContainsString('@media (prefers-color-scheme: dark)', $html, 'Mode gelap Apple Mail dan iOS.');
        $this->assertStringContainsString('[data-ogsc]', $html, 'Mode gelap Outlook.com dan aplikasinya (teks).');
        $this->assertStringContainsString('[data-ogsb]', $html, 'Mode gelap Outlook.com dan aplikasinya (latar).');
        $this->assertStringContainsString('<meta name="color-scheme" content="light dark">', $html);
        $this->assertStringContainsString('<meta name="viewport" content="width=device-width, initial-scale=1">', $html);
        $this->assertStringContainsString('<!--[if mso]>', $html, 'Pembungkus 600 px untuk Outlook desktop.');
        $this->assertMatchesRegularExpression('#<div style="display:none;[^>]*max-height:0[^>]*mso-hide:all;">\s*\S#', $html, 'Pre-header tersembunyi berisi ringkasan.');
        $this->assertMatchesRegularExpression('/<title>\S[^<]*<\/title>/', $html, 'Judul dokumen terisi.');
    }

    public function test_tombol_bulletproof_vml_untuk_outlook_dan_tinggi_ketuk_minimal_44_px(): void
    {
        $html = $this->htmlSurat($this->suratContoh('konfirmasi-lampiran'));

        $this->assertStringContainsString('<v:roundrect', $html, 'Outlook desktop (mesin Word) butuh VML.');
        $this->assertStringContainsString('<![endif]-->', $html);
        $this->assertMatchesRegularExpression('/<a href="https:[^"]+" class="tombol-penuh" style="[^"]*display:block;padding:16px 12px;font-size:17px;line-height:20px;/', $html);
        // 16 + 20 + 16 = 52 px (di atas 44 px) ditambah garis bawah 3 px.
        $this->assertStringContainsString('border-bottom:3px solid #6E1414', $html);
        $this->assertStringContainsString('height:54px', $html, 'Tinggi VML 54 px.');
    }

    #[DataProvider('bentukSurat')]
    public function test_setiap_kelas_latar_dan_teks_punya_gaya_inline_karena_style_dibuang_sebagian_klien(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        preg_match_all('/<(\w+)\b([^>]*\bclass="([^"]*)"[^>]*)>/', $html, $tag, PREG_SET_ORDER);
        $this->assertNotEmpty($tag);

        foreach ($tag as [$utuh, , $atribut, $kelas]) {
            $daftar = preg_split('/\s+/', trim($kelas)) ?: [];
            $perluLatar = array_filter($daftar, fn (string $k): bool => str_starts_with($k, 'bg-') && $k !== 'bg-hero');
            $perluTeks = array_filter($daftar, fn (string $k): bool => str_starts_with($k, 't-'));

            if ($perluLatar !== []) {
                $this->assertMatchesRegularExpression('/background(-color)?\s*:\s*#[0-9A-Fa-f]{6}|bgcolor="#/', $atribut, "Latar hanya dari <style>: $utuh");
            }
            if ($perluTeks !== []) {
                $this->assertMatchesRegularExpression('/[^-]color\s*:\s*#[0-9A-Fa-f]{6}/', ' '.$atribut, "Warna teks hanya dari <style>: $utuh");
            }
        }
    }

    #[DataProvider('bentukSurat')]
    public function test_kelas_semantik_dan_responsif_yang_dipakai_terdefinisi_di_blok_gaya(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        $this->assertSame(1, preg_match('/<style>(.*?)<\/style>/s', $html, $gaya));
        $this->assertSame(1, preg_match('/@media \(prefers-color-scheme: dark\) \{(.*?)\n        \}/s', $gaya[1], $gelap));
        $this->assertSame(1, preg_match('/@media screen and \(max-width: 480px\) \{(.*?)\n        \}/s', $gaya[1], $hp));

        preg_match_all('/\bclass="([^"]*)"/', $html, $semua);
        $dipakai = array_unique(array_merge(...array_map(fn (string $k): array => preg_split('/\s+/', trim($k)) ?: [], $semua[1])));

        foreach ($dipakai as $kelas) {
            if (preg_match('/^(bg-|t-)/', $kelas) === 1 || in_array($kelas, ['gr', 'bd-aksen'], true)) {
                $this->assertStringContainsString('.'.$kelas.' ', $gelap[1], "Kelas .$kelas tidak punya padanan di mode gelap.");
            }
            // Outlook.com dan aplikasinya membalik warna lewat atribut data-ogsc (teks) dan data-ogsb (latar). Ubin putih ikon PDF sengaja tetap
            // putih (ikon marun harus di atas pelat terang), jadi bg-ubin tidak punya padanan data-ogsb.
            if (str_starts_with($kelas, 't-')) {
                $this->assertMatchesRegularExpression('/^\s*\[data-ogsc\][^{]*\.'.preg_quote($kelas, '/').'\b[^{]*\{/m', $gaya[1], "Kelas .$kelas tidak punya padanan [data-ogsc] (Outlook.com mode gelap).");
            }
            if (str_starts_with($kelas, 'bg-') && $kelas !== 'bg-ubin') {
                $this->assertMatchesRegularExpression('/^\s*\[data-ogsb\][^{]*\.'.preg_quote($kelas, '/').'\b[^{]*\{/m', $gaya[1], "Kelas .$kelas tidak punya padanan [data-ogsb] (Outlook.com mode gelap).");
            }
            if (in_array($kelas, ['wadah', 'px', 'judul', 'tumpuk', 'lbl', 'bt-lbl', 'kaki-blok', 'kaki-sep', 'tbl-penuh', 'tombol-penuh', 'rata-hp'], true)) {
                $this->assertStringContainsString('.'.$kelas.' ', $hp[1], "Kelas .$kelas tidak punya padanan responsif.");
            }
            // Lencana header adalah peningkatan layar LEBAR (tersembunyi bawaan): tampil lewat media query min-width, bukan max-width.
            if ($kelas === 'lencana-lebar') {
                $this->assertMatchesRegularExpression('/@media screen and \(min-width: 481px\) \{\s*\.lencana-lebar \{ display:table-cell!important; \}/', $gaya[1]);
            }
        }
    }

    // ------------------------------------------------------------------ ronde 2: muat di layar sempit (RE-2, RE-4, RE-5, RE-6, RE-7, RE-8, F2)

    private const EMAIL_PANJANG = 'muhammad.fadhlurrahman.nugroho@kementerian.go.id';

    /** @return array<string, array{string}> */
    public static function suratUjiTekanan(): array
    {
        return ['email 48 karakter' => ['email-48'], 'judul 108 huruf tanpa spasi' => ['judul-108'], 'nomor kwitansi 80 karakter' => ['nomor-80'], 'susulan nomor 80 karakter' => ['susulan-nomor-80']];
    }

    private function suratTekanan(string $jenis): Mailable
    {
        $huruf = str_repeat('Pelatihan', 12);
        $nomor = 'KW-LMS-2027-'.str_repeat('0123456789', 6).'01234567';

        return match ($jenis) {
            'email-48' => new PendaftaranTerkonfirmasiMail(self::kelasTunggal(['email' => self::EMAIL_PANJANG]), self::pdfContoh(100)),
            'judul-108' => new PendaftaranTerkonfirmasiMail(self::kelasTunggal(['judul' => $huruf, 'nama' => $huruf, 'metode' => $huruf]), self::pdfContoh(100)),
            'nomor-80' => new PendaftaranTerkonfirmasiMail(self::kelasTunggal(['nomor' => $nomor]), self::pdfContoh(100)),
            'susulan-nomor-80' => new KwitansiSusulanMail(self::kelasTunggal(['nomor' => $nomor]), self::pdfContoh(100)),
        };
    }

    #[DataProvider('bentukSurat')]
    public function test_tabel_pembungkus_membawa_pembungkusan_kata_yang_diwariskan_ke_seluruh_isi(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        // RE-2 dan RE-6: satu pernyataan inline pada tabel pembungkus (bukan <style>, karena sebagian klien membuangnya). word-break:break-word mengecilkan
        // lebar minimum isi pada tata letak tabel; overflow-wrap:anywhere melakukan hal yang sama pada mesin yang mendukungnya.
        $this->assertMatchesRegularExpression('/<table role="presentation" class="wadah"[^>]*style="[^"]*overflow-wrap:anywhere;[^"]*"/', $html);
        $this->assertMatchesRegularExpression('/<table role="presentation" class="wadah"[^>]*style="[^"]*word-break:break-word;[^"]*"/', $html);
    }

    #[DataProvider('suratUjiTekanan')]
    public function test_data_panjang_tidak_pernah_ditahan_oleh_nowrap_atau_lebar_minimum(string $jenis): void
    {
        $html = $this->htmlSurat($this->suratTekanan($jenis));

        foreach ([self::EMAIL_PANJANG, str_repeat('Pelatihan', 12), '0123456789012345678901234567890123456789'] as $data) {
            $this->assertDoesNotMatchRegularExpression('/<[^>]*white-space:\s*nowrap[^>]*>[^<]*'.preg_quote($data, '/').'/', $html, "$jenis: data panjang di dalam elemen nowrap ($data).");
        }
        // Lebar minimum dalam piksel memaksa email melebar di layar 320 px (tombol dulu memakai min-width:172px).
        $tanpaStyle = (string) preg_replace('#<style>.*?</style>#s', '', $html);
        $this->assertDoesNotMatchRegularExpression('/[^-]min-width\s*:\s*[1-9]/', $tanpaStyle, "$jenis: min-width inline memaksa lebar minimum.");
    }

    public function test_nomor_kwitansi_pendek_tidak_dipenggal_baris_tetapi_nomor_panjang_dibungkus(): void
    {
        $pendek = $this->htmlSurat($this->suratContoh('konfirmasi-lampiran'));
        $panjang = $this->htmlSurat($this->suratTekanan('nomor-80'));

        $this->assertStringContainsString('<strong style="white-space:nowrap;">KW-LMS-2027-000123</strong>', $pendek);
        $this->assertStringNotContainsString('white-space:nowrap;">KW-LMS-2027-0123', $panjang);
        $this->assertStringContainsString('<strong>KW-LMS-2027-0123456789', $panjang);
    }

    public function test_header_tidak_memaksa_lebar_minimum_nama_boleh_membungkus_dan_lencana_hanya_di_layar_lebar(): void
    {
        foreach (['konfirmasi-lampiran', 'kwitansi-susulan'] as $bentuk) {
            $html = $this->htmlSurat($this->suratContoh($bentuk));

            // RE-4: nama lembaga di header boleh membungkus (nowrap dulu membuat header 331 px lebarnya).
            $this->assertMatchesRegularExpression('/<div class="t-merek" style="(?![^"]*nowrap)[^"]*">Trilogika Edutama<\/div>/', $html);
            // RE-5: lencana jenis email tersembunyi bawaan (tanpa <style> ia tidak melebarkan header) dan baru tampil oleh media query layar lebar.
            $this->assertMatchesRegularExpression('/<td class="lencana-lebar" align="right" valign="middle" style="display:none;mso-hide:all;/', $html);
            // Outlook desktop tidak mengenal media query: ia mendapat salinan lewat komentar bersyarat, supaya lencana tidak hilang di sana.
            $this->assertMatchesRegularExpression('/<!--\[if mso\]><td align="right" valign="middle"[^>]*>.*?<\/td><!\[endif\]-->/s', $html);
        }
    }

    public function test_tombol_fluid_muat_di_320_px_tanpa_style(): void
    {
        $html = $this->htmlSurat($this->suratContoh('konfirmasi-lampiran'));

        $this->assertMatchesRegularExpression('/<table role="presentation" class="tbl-penuh" width="260"[^>]*style="width:100%;max-width:260px;margin:0 auto;"/', $html);
        $this->assertSame(1, preg_match('/<a href="https:[^"]+" class="tombol-penuh" style="([^"]*)"/', $html, $a));
        $this->assertStringNotContainsString('min-width', $a[1]);
        $this->assertStringNotContainsString('inline-block', $a[1]);
    }

    #[DataProvider('bentukSurat')]
    public function test_pemisah_footer_tidak_menggantung_di_ujung_baris(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        // RE-7: pemisah berada DI DEPAN tautan berikutnya di dalam satu unit nowrap (tidak pernah di ujung unit), dan tautan pertama tanpa pemisah.
        $this->assertSame(2, substr_count($html, 'class="kaki-sep"'));
        $this->assertSame(0, preg_match('/<\/a>\s*<span[^>]*>(&nbsp;)*\|(&nbsp;)*<\/span>\s*<a/', $html), 'Pemisah berdiri sendiri di antara dua tautan.');
        $this->assertSame(2, preg_match_all('/<span class="kaki-blok" style="white-space:nowrap;"><span class="kaki-sep"[^>]*>&nbsp;&nbsp;\|&nbsp;&nbsp;&nbsp;<\/span><a href="[^"]+"[^>]*>[^<]+<\/a><\/span>/', $html));
        $this->assertMatchesRegularExpression('/<span class="kaki-blok" style="white-space:nowrap;"><a href="[^"]+"[^>]*>Pusat Bantuan<\/a><\/span>/', $html);
        // Di HP tautan menumpuk satu per baris dan pemisahnya disembunyikan.
        $this->assertSame(1, preg_match('/@media screen and \(max-width: 480px\) \{(.*?)\n        \}/s', $html, $hp));
        $this->assertStringContainsString('.kaki-blok { display: block !important; }', $hp[1]);
        $this->assertStringContainsString('.kaki-sep { display: none !important; }', $hp[1]);
    }

    public function test_pemisah_tautan_sosial_juga_di_depan_dan_tidak_ada_sebelum_yang_pertama(): void
    {
        config(['email_brand.sosial_tampil' => true]);
        $html = $this->htmlSurat($this->suratContoh('konfirmasi-lampiran'));

        $this->assertSame(1, preg_match('/Ikuti kami:.*?<\/td>/s', $html, $sosial));
        $this->assertSame(3, preg_match_all('/<span style="white-space:nowrap;">(?:<span[^>]*>&nbsp;\|&nbsp;&nbsp;&nbsp;<\/span>)?<a href="https:[^"]+"[^>]*>(Instagram|Facebook|TikTok)<\/a><\/span>/', $sosial[0]));
        $this->assertStringNotContainsString('white-space:nowrap;"><span style="color:#6F8AA3;">&nbsp;|&nbsp;&nbsp;&nbsp;</span><a href="https://www.instagram', $sosial[0], 'Tautan sosial pertama tidak didahului pemisah.');
    }

    #[DataProvider('bentukSurat')]
    public function test_footer_memakai_route_bernama_bukan_url_literal(string $bentuk): void
    {
        $html = $this->htmlSurat($this->suratContoh($bentuk));

        $this->assertStringContainsString('href="'.route('help-center.index').'"', $html);
        $this->assertStringContainsString('href="'.route('help-center.index', ['article' => 'kebijakan-privasi-trilogika-edutama']).'"', $html);
        $this->assertStringContainsString('href="'.route('about').'"', $html);
        $this->assertStringNotContainsString("url('/help-center", (string) file_get_contents(resource_path('views/emails/layout/brand.blade.php')), 'RE-8: gunakan route(), bukan url() literal.');
    }

    /**
     * F2 (tinjauan ronde 2): tailwind.config.js memindai semua berkas blade di resources/views. Dua tulisan di layout email (nilai garis tepi fokus dan
     * tampilan sel tabel dengan spasi) dipungut sebagai kelas utilitas dan membuat build segar berbeda dari public/build yang dikomit. Tulis tanpa spasi.
     */
    public function test_layout_tidak_menulis_nilai_css_yang_dipungut_pemindai_tailwind(): void
    {
        $sumber = '';
        foreach (['layout/brand', 'brand/tombol', 'brand/bantuan', 'fms/pendaftaran-terkonfirmasi', 'fms/kwitansi-susulan', 'fms/pendaftaran-terkonfirmasi-teks', 'fms/kwitansi-susulan-teks'] as $tampilan) {
            $sumber .= (string) file_get_contents(resource_path("views/emails/$tampilan.blade.php"));
        }

        $this->assertStringContainsString('outline:none;', $sumber);
        $this->assertStringContainsString('display:table-cell!important;', $sumber);
        $this->assertDoesNotMatchRegularExpression('/outline\s*:\s+none|display\s*:\s+table-cell|\boutline\b(?!:)/i', $sumber, 'Tulis tanpa spasi atau hindari kata itu (lihat komentar di layout).');

        // Jaring pengaman kedua: bundel CSS yang dikomit tidak boleh memuat aturan turunan dari email.
        $css = '';
        foreach (glob(public_path('build/assets/app-*.css')) ?: [] as $berkas) {
            $css .= (string) file_get_contents($berkas);
        }
        $this->assertNotSame('', $css);
        $this->assertStringNotContainsString('.outline{outline-style:solid}', $css);
        $this->assertStringNotContainsString('.table-cell{display:table-cell}', $css);
    }

    #[DataProvider('bentukSurat')]
    public function test_teks_polos_tanpa_tag_html_dan_entitas(string $bentuk): void
    {
        $teks = $this->teksPolos($this->suratContoh($bentuk));

        $this->assertNotSame('', trim($teks));
        $this->assertDoesNotMatchRegularExpression('/<[a-z\/][^>]*>|&amp;|&quot;|&#|&lt;|&gt;|&nbsp;/i', $teks, 'Teks polos memuat tag atau entitas HTML.');
        $this->assertDoesNotMatchRegularExpression('/\r|\t/', $teks);
        $this->assertStringContainsString('Salam,', $teks);
        $this->assertStringContainsString('support@trilogikaedutama.id', $teks);
    }

    /**
     * Kontras WCAG 2.x (AA 4,5:1) untuk setiap pasangan teks dan latar. Kedua warna dipastikan benar-benar dipakai di HTML (bukan sekadar daftar
     * di tes), pasangan mode gelap di blok gaya.
     */
    public function test_kontras_warna_memenuhi_wcag_aa_dan_warnanya_memang_dipakai(): void
    {
        $html = $this->htmlSurat($this->suratContoh('konfirmasi-tanpa-lampiran')).$this->htmlSurat($this->suratContoh('konfirmasi-lampiran'));
        $terang = [
            'isi di putih' => ['#263347', '#FFFFFF'], 'judul di putih' => ['#0F1A2B', '#FFFFFF'], 'redup di putih' => ['#596474', '#FFFFFF'],
            'redup di kartu' => ['#596474', '#F6F8FA'], 'merek di putih' => ['#8C1C1C', '#FFFFFF'], 'tautan di kartu' => ['#8C1C1C', '#F6F8FA'],
            'tombol' => ['#FFFFFF', '#8C1C1C'], 'lencana status' => ['#14673A', '#E6F5EC'], 'lencana menyusul' => ['#6B4400', '#FFF1CC'],
            'hero judul' => ['#FFFFFF', '#102C46'], 'hero sub di ujung gelap' => ['#C9D6E4', '#0D2339'], 'hero sub di ujung terang' => ['#C9D6E4', '#17405F'],
            'hero eyebrow' => ['#8FE3B0', '#17405F'], 'footer isi' => ['#B9C7D6', '#102C46'], 'footer kecil' => ['#8FA4BA', '#102C46'],
            'footer tautan' => ['#FFFFFF', '#102C46'], 'footer alasan' => ['#9FB2C6', '#102C46'],
        ];
        $gelap = [
            'isi' => ['#CBD5E1', '#101B2D'], 'utama' => ['#E9EEF4', '#101B2D'], 'redup' => ['#9FB0C4', '#16243A'], 'merek' => ['#F2A9A9', '#101B2D'],
            'tautan' => ['#F2A9A9', '#16243A'], 'tombol' => ['#FFFFFF', '#B02A2E'], 'lencana' => ['#86E0AA', '#12301F'], 'footer' => ['#9FB0C4', '#070E19'],
        ];

        foreach ($terang as $nama => [$depan, $latar]) {
            $this->assertGreaterThanOrEqual(4.5, $this->rasioKontras($depan, $latar), "Terang, $nama: $depan di $latar");
            $this->assertStringContainsStringIgnoringCase($depan, $html, "$depan tidak dipakai di HTML.");
            $this->assertStringContainsStringIgnoringCase($latar, $html, "$latar tidak dipakai di HTML.");
        }

        foreach ($gelap as $nama => [$depan, $latar]) {
            $this->assertGreaterThanOrEqual(4.5, $this->rasioKontras($depan, $latar), "Gelap, $nama: $depan di $latar");
            $this->assertStringContainsStringIgnoringCase($depan, $html, "$depan (mode gelap) tidak ada di blok gaya.");
            $this->assertStringContainsStringIgnoringCase($latar, $html, "$latar (mode gelap) tidak ada di blok gaya.");
        }
    }

    public function test_pembantu_kontras_mengenali_pasangan_buruk(): void
    {
        $this->assertEqualsWithDelta(21.0, $this->rasioKontras('#000000', '#FFFFFF'), 0.01);
        $this->assertEqualsWithDelta(1.0, $this->rasioKontras('#777777', '#777777'), 0.001);
        $this->assertLessThan(4.5, $this->rasioKontras('#8C1C1C', '#102C46'), 'Marun di atas navy memang tidak terbaca; itu sebabnya logo di cakram putih.');
    }

    private function rasioKontras(string $a, string $b): float
    {
        $luminans = static function (string $hex): float {
            $c = array_map(static fn (string $v): float => hexdec($v) / 255, str_split(ltrim($hex, '#'), 2));
            $c = array_map(static fn (float $v): float => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$x, $y] = [$luminans($a), $luminans($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
