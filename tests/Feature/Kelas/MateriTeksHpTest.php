<?php

namespace Tests\Feature\Kelas;

use App\Models\Lesson;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Kelas\Concerns\MembangunKelasHp;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16b (4.2): materi teks di HP.
 *
 * Tabel dan blok kode dirapikan SAAT TAMPIL di view (bukan di database, bukan di aturan RichText): tabel dibungkus `div.tabel-gulir`, `pre` menjadi wilayah gulir
 * yang dapat difokus di HP, `prose` 16 px di HP dan `prose-lg` dari lg. Tes ini mengunci struktur dan memastikan pembungkusan tidak pernah menyentuh teks
 * "<table" yang hanya contoh kode (regex bekerja di atas HTML yang sudah disanitasi). Nilai piksel (lebar dokumen 320 px, tabel menggulir di dalam wadahnya,
 * 16 px vs 18 px, 0 piksel beda di desktop) diukur harness Chromium docs/paket-e/harness-l16b/e2e.cjs.
 */
class MateriTeksHpTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembangunKelasHp;
    use RefreshDatabase;

    private const TABEL = '<table><thead><tr><th>Kode</th><th>Keterangan</th></tr></thead><tbody><tr><td>A-1</td><td>Satu</td></tr></tbody></table>';

    /** Kursus uji dengan satu pelajaran teks berisi $isi (disimpan apa adanya, seperti data lama sebelum sanitasi saat simpan). @return array{0: string, 1: \DOMXPath, 2: array, 3: Lesson} */
    private function halamanTeks(string $isi): array
    {
        $k = $this->kursusKelasHp(['teks']);
        $teks = $k['pelajaran']['teks'];
        $teks->forceFill(['content' => $isi])->save();

        $html = $this->halamanKelas($k['siswa'], $k['course'], $teks->slug)->getContent();

        return [$html, $this->domKelas($html), $k, $teks];
    }

    /** Isi mentah di antara <article class="materi-teks ..."> dan </article>. */
    private function isiArtikel(string $html): string
    {
        $this->assertSame(1, preg_match('/<article class="materi-teks[^>]*>\s*(?<isi>.*?)\s*<\/article>/s', $html, $m), 'Artikel materi teks tidak ditemukan.');

        return $m['isi'];
    }

    // ---------------------------------------------------------------- tabel

    public function test_setiap_tabel_dibungkus_div_tabel_gulir_termasuk_tabel_bersarang(): void
    {
        $isi = '<p>Awal</p>'.self::TABEL.'<p>Tengah</p><table><tbody><tr><td>luar</td><td><table><tbody><tr><td>dalam</td></tr></tbody></table></td></tr></tbody></table><p>Akhir</p>';
        [$html, $xp] = $this->halamanTeks($isi);
        $artikel = $this->isiArtikel($html);

        $jumlahTabel = substr_count($artikel, '<table');
        $this->assertSame(3, $jumlahTabel);
        $this->assertSame($jumlahTabel, substr_count($artikel, '<div class="tabel-gulir"'), 'Setiap <table> (juga yang bersarang) harus dibungkus tepat satu div.tabel-gulir.');
        $this->assertSame($jumlahTabel, substr_count($artikel, '</table></div>'), 'Setiap pembungkus harus ditutup tepat sesudah </table>.');

        // Pembungkus tepat di atas tabelnya, di dalam artikel (bukan di luar kartu).
        $this->assertSame(3, $xp->query('//article//div[contains(concat(" ", normalize-space(@class), " "), " tabel-gulir ")]/table')->length);
        $this->assertSame(0, $xp->query('//table[not(parent::div[contains(concat(" ", normalize-space(@class), " "), " tabel-gulir ")]) and not(ancestor::td)]')->length);
        // Tabel bersarang berada di dalam sel tabel luar, dan juga dibungkus.
        $this->assertSame(1, $xp->query('//article//table//td/div[contains(concat(" ", normalize-space(@class), " "), " tabel-gulir ")]/table')->length);
    }

    public function test_pembungkus_tabel_dan_pre_dapat_difokus_dan_berlabel_hanya_di_hp(): void
    {
        [$html] = $this->halamanTeks(self::TABEL.'<pre><code>x = 1</code></pre>');
        $artikel = $this->isiArtikel($html);

        $this->assertSame(1, preg_match('/<div class="tabel-gulir"([^>]*)><table>/', $artikel, $tabel), 'Pembungkus tabel tidak ditemukan.');
        $this->assertSame(1, preg_match('/<pre ([^>]*)><code>/', $artikel, $pre), 'Blok kode tidak ditemukan.');
        foreach ([$tabel[1], $pre[1]] as $atribut) {
            $this->assertStringContainsString(':tabindex="isMobile ? \'0\' : null"', $atribut);
            $this->assertStringContainsString(':role="isMobile ? \'region\' : null"', $atribut);
            $this->assertMatchesRegularExpression('/:aria-label="isMobile \? \'[^\']+\' : null"/', $atribut);
            // tabindex statis menambah perhentian Tab di desktop (wadah tidak menggulir di sana).
            $this->assertStringNotContainsString(' tabindex=', ' '.$atribut);
            $this->assertStringNotContainsString(' role=', ' '.$atribut);
        }
        $this->assertStringContainsString('Tabel, dapat digulir ke samping', $tabel[1]);
        $this->assertStringContainsString('Blok kode, dapat digulir ke samping', $pre[1]);
    }

    public function test_teks_contoh_kode_yang_memuat_table_atau_pre_tidak_dibungkus(): void
    {
        // Instruktur menulis contoh HTML sebagai TEKS: sanitizer menyimpannya sebagai &lt;table&gt;; regex pembungkus tidak boleh menyentuhnya.
        $isi = '<pre><code>&lt;table&gt;&lt;tr&gt;&lt;td&gt;x&lt;/td&gt;&lt;/tr&gt;&lt;/table&gt; dan &lt;pre&gt;</code></pre>'
            .'<p>Tulis &lt;table&gt; lalu &lt;/table&gt;.</p>'
            .'<img src="https://contoh.test/a.png" alt="gambar <table> dan <pre x">'
            .'<a href="https://contoh.test/?q=<table>" title="<pre>">tautan</a>';
        [$html] = $this->halamanTeks($isi);
        $artikel = $this->isiArtikel($html);

        $this->assertSame(0, substr_count($artikel, '<table'), 'Tidak ada tabel sungguhan di isi ini.');
        $this->assertSame(0, substr_count($artikel, 'tabel-gulir'), 'Teks "<table" dalam contoh kode atau nilai atribut tidak boleh dibungkus.');
        $this->assertSame(1, substr_count($artikel, '<pre '), 'Hanya satu <pre> sungguhan.');
        $this->assertStringContainsString('&lt;table&gt;', $artikel);
        // Tidak ada sisipan atribut Alpine di dalam teks atau nilai atribut.
        $this->assertSame(1, substr_count($artikel, ':tabindex='));
    }

    public function test_tabel_ber_huruf_besar_dan_atribut_sel_tetap_utuh(): void
    {
        $isi = '<TABLE><TR><TH colspan="2">Judul</TH></TR><TR><TD rowspan="1">A</TD><TD>B</TD></TR></TABLE>';
        [$html] = $this->halamanTeks($isi);
        $artikel = $this->isiArtikel($html);

        $this->assertSame(1, substr_count($artikel, '<div class="tabel-gulir"'));
        $this->assertStringContainsString('colspan="2"', $artikel);
        $this->assertStringContainsString('rowspan="1"', $artikel);
    }

    public function test_tanpa_tabel_dan_pre_keluaran_sama_persis_dengan_richtext_clean(): void
    {
        $isi = '<h1>Judul</h1><p>Paragraf <strong>tebal</strong> dengan <a href="https://contoh.test/sangat/panjang/sekali">tautan</a>.</p><ul><li>satu</li><li>dua</li></ul><blockquote>kutipan</blockquote>';
        [$html] = $this->halamanTeks($isi);

        $this->assertSame(RichText::clean($isi), $this->isiArtikel($html), 'Tanpa tabel dan pre, keluaran harus identik dengan RichText::clean().');
    }

    public function test_isi_tabel_sama_persis_dengan_richtext_clean_selain_pembungkus_yang_disisipkan(): void
    {
        $isi = '<p>a</p>'.self::TABEL.'<pre>kode</pre><p>b</p>';
        [$html] = $this->halamanTeks($isi);

        // Membuang pembungkus dan atribut yang disisipkan harus menghasilkan kembali keluaran RichText::clean() persis (tidak ada isi yang berubah).
        $dibuang = preg_replace(
            ['/<div class="tabel-gulir"[^>]*>(?=<table)/', '/<\/table><\/div>/', '/<pre [^>]*(?=>)/'],
            ['', '</table>', '<pre'],
            $this->isiArtikel($html)
        );
        $this->assertSame(RichText::clean($isi), $dibuang);
    }

    public function test_isi_di_database_dan_aturan_richtext_tidak_berubah(): void
    {
        $isi = self::TABEL.'<pre>kode</pre>';
        [, , , $teks] = $this->halamanTeks($isi);

        $this->assertSame($isi, $teks->fresh()->content, 'Menampilkan materi tidak boleh menulis ke database.');
        $bersih = RichText::clean($isi);
        $this->assertStringNotContainsString('tabel-gulir', $bersih, 'RichText::clean() tidak boleh tahu soal pembungkus: ia dipakai juga saat simpan dan di Pusat Bantuan.');
        $this->assertStringNotContainsString('isMobile', $bersih);
        $this->assertSame(1, substr_count(self::TABEL, '<table'));
        $this->assertSame(self::TABEL, RichText::clean(self::TABEL));
    }

    public function test_materi_teks_kosong_tidak_galat(): void
    {
        [$html] = $this->halamanTeks('');

        $this->assertSame('', $this->isiArtikel($html));
    }

    // ---------------------------------------------------------------- prose, tautan, gambar

    public function test_artikel_memakai_prose_16px_di_hp_dan_prose_lg_dari_lg(): void
    {
        [, $xp] = $this->halamanTeks('<p>Isi</p>');

        $token = $this->tokenKelas($this->satu($xp, '//article[contains(concat(" ", normalize-space(@class), " "), " materi-teks ")]'));
        foreach (['materi-teks', 'prose', 'lg:prose-lg', 'prose-indigo', 'max-w-none'] as $t) {
            $this->assertContains($t, $token, "Artikel kehilangan `{$t}`.");
        }
        $this->assertNotContains('prose-lg', $token, '`prose-lg` polos membuat teks 18 px juga di HP; pakai `lg:prose-lg`.');
        $this->assertNotContains('prose-xl', $token);
    }

    public function test_pembungkus_luar_l16a_tetap_utuh_dan_tabel_hanya_menambah_pembungkus_di_dalam_artikel(): void
    {
        [$html, $xp] = $this->halamanTeks(self::TABEL);

        // Regex yang sama dengan tes L-16a: pembungkus luar tidak diubah (pengaman terakhir untuk isi yang lebar).
        $this->assertSame(1, preg_match('/<div class="w-full max-w-3xl mx-auto max-lg:overflow-x-auto"([^>]*)>/s', $html, $m));
        $this->assertStringContainsString(":tabindex=\"isMobile ? '0' : null\"", $m[1]);
        $this->assertStringContainsString("Isi materi, dapat digulir ke samping", $m[1]);
        // Pembungkus tabel ada DI DALAM artikel, bukan menggantikan pembungkus luar.
        $this->assertSame(1, $xp->query('//div[contains(@class, "max-lg:overflow-x-auto")]//article//div[contains(concat(" ", normalize-space(@class), " "), " tabel-gulir ")]')->length);
    }

    public function test_view_hanya_memanggil_richtext_clean_satu_kali_di_cabang_teks_dan_tidak_memakai_js(): void
    {
        $sumber = file_get_contents(resource_path('views/livewire/classroom/show.blade.php'));
        $mulai = strpos($sumber, "@elseif(\$activeLesson->type === 'text')");
        $selesai = strpos($sumber, "@elseif(\$activeLesson->type === 'quiz')");
        $this->assertNotFalse($mulai);
        $this->assertGreaterThan($mulai, $selesai);
        $cabang = substr($sumber, $mulai, $selesai - $mulai);

        $this->assertSame(1, substr_count($cabang, '= \\App\\Support\\RichText::clean('), 'Isi dibersihkan sekali, baru dibungkus.');
        $this->assertStringContainsString('{!! $isiMateri !!}', $cabang);
        $this->assertStringNotContainsString('{!! \App\Support\RichText::clean(', $cabang, 'Keluaran RichText tidak boleh lagi dicetak langsung: pembungkus tabel dipasang lebih dulu.');
        // Pembungkus dipasang di server: tidak ada pembungkus lewat JS (entri Vite baru) atau CSS `display:block` pada <table>.
        $this->assertFileDoesNotExist(resource_path('js/materi-teks.js'));
        $this->assertStringNotContainsString('materi-teks.js', file_get_contents(base_path('vite.config.js')));
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertDoesNotMatchRegularExpression('/(?<![\w-])table\s*\{[^}]*display:\s*block/s', $css, '`display: block` pada <table> merusak semantik tabel di Safari/VoiceOver.');
    }

    // ---------------------------------------------------------------- CSS sumber (nilai hasil build dijaga CssBuildL16bTest)

    public function test_css_sumber_membungkus_tabel_menggulir_di_hp_dan_display_contents_dari_lg(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression('/\.tabel-gulir\s*\{[^}]*max-width:\s*100%;[^}]*overflow-x:\s*auto;[^}]*\}/s', $css);
        // Dari lg: pembungkus tidak membentuk kotak, DAN margin tabel yang dulu diatur selektor struktur typography dikembalikan (temuan peninjau R1).
        $this->assertSame(1, preg_match('/@media \(min-width: 1024px\) \{\s*\.tabel-gulir \{\s*display: contents;\s*\}(?<sisa>.*?)\n\}\n/s', $css, $lg), 'Dari lg wadah tidak boleh membentuk kotak (desktop 0 piksel beda).');
        // `h2 + *`, `h3 + *`, `h4 + *`, `hr + *` (margin-top 0) dan `> :first-child` / `> :last-child` milik typography tidak lagi mengenai <table> yang kini
        // anak pembungkus: tanpa aturan ini tabel sesudah <h3> turun 16 px, sesudah <h4> 24 px, dan tabel pertama/terakhir artikel mendapat margin 2em.
        $sisa = preg_replace('/\s+/', ' ', (string) preg_replace('#/\*.*?\*/#s', '', $lg['sisa']));
        $this->assertStringContainsString('.materi-teks :is(h2, h3, h4, hr) + .tabel-gulir > table { margin-top: 0; }', $sisa);
        $this->assertStringContainsString('.materi-teks > .tabel-gulir:first-child > table { margin-top: 0; }', $sisa);
        $this->assertStringContainsString('.materi-teks > .tabel-gulir:last-child > table { margin-bottom: 0; }', $sisa);

        preg_match('/@media \(max-width: 1023\.98px\) \{\s*\.materi-teks :is\((?<teks>[^)]*)\) \{\s*overflow-wrap: anywhere;\s*\}\s*(?:\/\*.*?\*\/\s*)?\.materi-teks :is\(td, th\) \{\s*overflow-wrap: normal;\s*\}\s*\.materi-teks :is\((?<blok>[^)]*)\) \{\s*max-width: 100%;\s*\}\s*\}/s', $css, $m);
        $this->assertNotEmpty($m, 'Aturan HP untuk materi teks tidak ditemukan (termasuk `overflow-wrap: normal` untuk td/th).');
        $teks = array_map('trim', explode(',', $m['teks']));
        foreach (['p', 'li', 'a', 'h1', 'h2', 'blockquote', 'figcaption'] as $tag) {
            $this->assertContains($tag, $teks, "`overflow-wrap: anywhere` harus berlaku untuk <{$tag}> (tautan panjang).");
        }
        // Sel tabel sengaja dikecualikan: `anywhere` memperkecil lebar minimum sehingga tabel memotong kata alih-alih menggulir. `overflow-wrap` DIWARISI,
        // jadi sel di dalam blockquote/li yang `anywhere` ikut terpecah per huruf kecuali sel diberi `normal` (temuan peninjau R2).
        $this->assertNotContains('td', $teks);
        $this->assertNotContains('th', $teks);
        $this->assertNotContains('table', $teks);
        $blok = array_map('trim', explode(',', $m['blok']));
        foreach (['pre', 'img', 'iframe', 'video', 'figure'] as $tag) {
            $this->assertContains($tag, $blok, "<{$tag}> harus `max-width: 100%` di HP.");
        }
    }
}
