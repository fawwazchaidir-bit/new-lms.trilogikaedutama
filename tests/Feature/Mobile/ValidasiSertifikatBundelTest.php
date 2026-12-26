<?php

namespace Tests\Feature\Mobile;

use App\Livewire\Certificate\Validate;
use App\Models\Certificate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use Tests\Feature\Certificates\MakesCertificates;
use Tests\TestCase;

/**
 * L-16c (butir 10): halaman validasi sertifikat dibuka verifikator lewat kode QR, hampir selalu di HP. Pratinjau PDF-nya dulu memuat PDF.js 3.11 dari
 * CDN (cdnjs) dan merender TANPA devicePixelRatio (buram di layar 2x/3x; macet di jaringan yang memblokir CDN). Kini memakai PDF.js bundel Vite:
 * entri kecil `resources/js/certificate-validate.js` memuat pustaka MALAS dari chunk yang dibagi dengan `pdf-viewer.js` (yang tidak diubah PR ini).
 *
 * Aturan isi yang dijaga lama (CertificateValidationTest): mode nomor tidak boleh memuat `pdfjsLib`, UUID, atau `whatsapp`.
 *
 * Tes yang membaca `public/build` memakai manifest/`Vite::asset`, bukan nama berhash, jadi tetap benar sesudah build ulang.
 */
class ValidasiSertifikatBundelTest extends TestCase
{
    use MakesCertificates;
    use RefreshDatabase;

    private const ENTRI = 'resources/js/certificate-validate.js';

    private const PDFJS = 'node_modules/pdfjs-dist/legacy/build/pdf.mjs';

    private const WORKER = 'node_modules/pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';

    private function manifest(): array
    {
        $jalur = public_path('build/manifest.json');
        $this->assertFileExists($jalur, 'public/build/manifest.json harus ada (build di-commit karena produksi tanpa Node).');

        return json_decode(file_get_contents($jalur), true, flags: JSON_THROW_ON_ERROR);
    }

    private function halamanUuid(): string
    {
        $c = $this->makeCertificate();

        return $this->get('/certificate/validate/'.$c->uuid)->assertOk()->getContent();
    }

    public function test_html_mode_uuid_tidak_lagi_memuat_cdn_atau_pdfjslib_global(): void
    {
        $html = $this->halamanUuid();

        $this->assertStringNotContainsString('cdnjs', $html, 'PDF.js tidak boleh dimuat dari CDN (T9 sisi validasi: jaringan yang memblokir CDN, privasi).');
        $this->assertStringNotContainsString('pdf.min.js', $html);
        $this->assertStringNotContainsString('pdf.worker.min.js', $html);
        $this->assertStringNotContainsString('pdfjsLib', $html, 'objek PDF.js tidak lagi global; ia hidup di closure modul.');
        $this->assertStringNotContainsString('createElement(\'script\')', $html, 'tidak ada penyisipan skrip dinamis dari halaman.');
    }

    public function test_html_mode_uuid_memuat_komponen_data_src_dan_entri_vite(): void
    {
        $c = $this->makeCertificate();
        $html = $this->get('/certificate/validate/'.$c->uuid)->assertOk()->getContent();

        $this->assertStringContainsString('certificatePdf()', $html);
        $this->assertStringContainsString('data-src="'.route('certificate.pdf', $c->uuid).'"', $html, 'URL PDF lewat data-src (bukan string dalam x-data).');
        $this->assertStringContainsString(Vite::asset(self::ENTRI), $html, 'entri Vite kecil harus dimuat di halaman.');
        // Bila entri gagal dimuat (jaringan putus), x-data tidak boleh membuat spinner abadi: cadangan menampilkan pesan.
        $this->assertStringContainsString("typeof certificatePdf === 'function'", html_entity_decode($html, ENT_QUOTES));
        $this->assertStringContainsString('Coba lagi', $html, 'jalur galat menyediakan tombol Coba lagi.');
    }

    public function test_entri_dimuat_tak_bersyarat_tetapi_pustaka_pdfjs_tidak_diunduh_oleh_halaman(): void
    {
        $manifest = $this->manifest();
        $chunkPdf = $manifest[self::PDFJS]['file'];

        // Halaman tanpa hasil, hasil nomor, dan hasil UUID: SEMUA memuat entri kecil (hasil pencarian bisa muncul sesudah muat lewat Livewire,
        // dan @push tidak ikut dirender ulang), tetapi TIDAK ada yang memuat chunk PDF.js (458 KB) di HTML: ia diunduh malas oleh entri.
        $this->makeCertificate();
        $halaman = [
            'formulir kosong' => $this->get('/certificate/validate')->assertOk()->getContent(),
            'hasil nomor' => $this->get('/certificate/validate/'.self::KODE)->assertOk()->getContent(),
            'hasil uuid' => $this->get('/certificate/validate/'.self::UUID)->assertOk()->getContent(),
        ];
        foreach ($halaman as $nama => $html) {
            $this->assertStringContainsString(Vite::asset(self::ENTRI), $html, "$nama: entri wajib ada (pencarian lewat formulir bisa memunculkan pratinjau).");
            $this->assertStringNotContainsString($chunkPdf, $html, "$nama: chunk PDF.js tidak boleh dimuat/dipreload oleh HTML (malas).");
        }
    }

    public function test_html_mode_nomor_tetap_tanpa_pratinjau_uuid_dan_pdfjs(): void
    {
        $this->makeCertificate();

        // Halaman penuh: tanpa pratinjau, tanpa UUID (rantai yang sama dengan CertificateValidationTest, tetapi dengan layout dan entri Vite).
        $halaman = html_entity_decode($this->get('/certificate/validate/'.self::KODE)->assertOk()->getContent(), ENT_QUOTES);
        $this->assertStringNotContainsString('certificatePdf()', $halaman, 'mode nomor tersamarkan: tanpa pratinjau PDF (memuat nama penuh).');
        $this->assertStringNotContainsString('pdfjsLib', $halaman);
        $this->assertStringNotContainsString(self::UUID, $halaman);

        // Komponen saja (footer situs memuat tautan WhatsApp sendiri): tidak ada tombol bagikan yang membawa UUID.
        $komponen = html_entity_decode(Livewire::test(Validate::class)->set('searchQuery', self::KODE)->call('search')->html(), ENT_QUOTES);
        $this->assertStringNotContainsString('whatsapp', strtolower($komponen));
        $this->assertStringNotContainsString('Bagikan', $komponen, 'tombol bagikan memuat UUID: hanya pada jalur UUID.');
        $this->assertStringNotContainsString('certificatePdf', $komponen);
    }

    public function test_manifest_entri_memuat_pdfjs_malas_dan_berbagi_satu_chunk_dengan_pdf_viewer(): void
    {
        $manifest = $this->manifest();

        $this->assertArrayHasKey(self::ENTRI, $manifest, 'entri certificate-validate harus terdaftar di vite.config.js dan terbangun.');
        $entri = $manifest[self::ENTRI];
        $this->assertTrue($entri['isEntry']);
        $this->assertContains(self::PDFJS, $entri['dynamicImports'] ?? [], 'PDF.js diimpor DINAMIS (malas).');
        $this->assertContains(self::WORKER, $entri['dynamicImports'] ?? [], 'worker diimpor dinamis lewat ?url.');
        $this->assertArrayNotHasKey('imports', $entri, 'entri tidak mengimpor PDF.js secara statis (akan ikut diunduh di halaman tanpa pratinjau).');

        // pdf-viewer.js (kelas) mengimpor modul PDF.js YANG SAMA secara statis: satu salinan di chunk bersama, bukan dua.
        $this->assertArrayHasKey('resources/js/pdf-viewer.js', $manifest);
        $viewer = $manifest['resources/js/pdf-viewer.js'];
        $this->assertContains(self::PDFJS, $viewer['imports'] ?? [], 'pdf-viewer mengimpor PDF.js dari chunk bersama.');

        $besar = array_filter(glob(public_path('build/assets/pdf-*.js')), fn ($f) => filesize($f) > 400 * 1024);
        $this->assertCount(1, $besar, 'tepat SATU berkas PDF.js (>400 KB) di public/build/assets; dua berarti pustaka digandakan.');
        $this->assertSame(basename($manifest[self::PDFJS]['file']), basename(array_values($besar)[0]));
        $this->assertFileExists(public_path('build/'.$entri['file']));
    }

    public function test_sumber_entri_merender_dengan_devicepixelratio_batas_piksel_dan_jalur_galat(): void
    {
        $js = file_get_contents(base_path('resources/js/certificate-validate.js'));

        // Diperiksa pada KODE (bukan komentar): bitmap = ukuran CSS x devicePixelRatio (tajam di 2x/3x), dibatasi MAX_DPR dan MAX_PIXELS.
        $this->assertMatchesRegularExpression('~let out = Math\.min\(window\.devicePixelRatio \|\| 1, MAX_DPR\);~', $js, 'bitmap = ukuran CSS x devicePixelRatio supaya tajam di layar 2x/3x.');
        $this->assertMatchesRegularExpression('~const MAX_PIXELS = 16000000;~', $js, 'batas piksel canvas untuk HP lama (iOS) sama dengan pdf-viewer.js.');
        $this->assertMatchesRegularExpression('~if \(cssW \* cssH \* out \* out > MAX_PIXELS\) out = Math\.sqrt\(MAX_PIXELS / \(cssW \* cssH\)\);~', $js, 'bila melebihi batas, skala diturunkan (bukan gagal).');
        $this->assertMatchesRegularExpression('~const MAX_DPR = 3;~', $js);
        $this->assertMatchesRegularExpression('~canvas\.width = Math\.floor\(viewport\.width\);~', $js, 'lebar bitmap = viewport yang sudah dikali DPR.');
        $this->assertMatchesRegularExpression('~canvas\.style\.width = Math\.floor\(cssW\) \+ \'px\';~', $js, 'ukuran tampil tetap ukuran CSS (bitmap lebih rapat, bukan lebih besar).');
        $this->assertStringContainsString('retry', $js, 'jalur galat: Coba lagi.');
        $this->assertStringContainsString('renderTask?.cancel()', $js, 'render beruntun saling membatalkan.');
        $this->assertStringContainsString('ResizeObserver', $js, 'putar layar HP: render ulang tajam.');
        $this->assertStringNotContainsString('cdnjs', $js);
        $this->assertDoesNotMatchRegularExpression('~https?://~', $js, 'tidak ada URL luar di entri.');
        $this->assertStringNotContainsString('this.error = e.message', $js, 'pesan galat mentah PDF.js tidak ditampilkan ke verifikator.');

        // `$el` di dalam metode yang dipanggil dari handler anak (@click="retry()" pada tombol) menunjuk tombol itu, bukan akar x-data: url PDF
        // hilang ("getDocument - no url parameter") dan lebar salah. Akar diambil SEKALI di init() ke closure (terukur di Chromium pada jalur Coba lagi).
        $kode = preg_replace('~//[^\n]*~', '', $js);
        $this->assertSame(1, substr_count($kode, '$el'), '`$el` hanya boleh dibaca satu kali: root = this.$el di init().');
        $this->assertStringContainsString('root = this.$el;', $kode);
        $this->assertStringContainsString('root.dataset.src', $kode);

        // Objek PDF.js di closure, BUKAN state Alpine (Proxy Alpine merusak private member PDF.js).
        $this->assertMatchesRegularExpression('~let loadingTask = null;~', $js);
        $this->assertMatchesRegularExpression('~let pdfPage = null;~', $js);
        $this->assertDoesNotMatchRegularExpression('~return \{[^}]*\b(pdfPage|loadingTask|renderTask)\s*:~s', $js);

        // Modul dapat berjalan sebelum atau sesudah Alpine: terdaftar di dua jalur (pola yang sama dengan pdf-viewer.js).
        $this->assertStringContainsString("document.addEventListener('alpine:init', register)", $js);

        // vite.config.js mendaftarkannya, dan pdf-viewer.js tidak disentuh (milik L-16b): ia tetap mengimpor modul yang sama.
        $this->assertStringContainsString("'resources/js/certificate-validate.js'", file_get_contents(base_path('vite.config.js')));
        $viewer = file_get_contents(base_path('resources/js/pdf-viewer.js'));
        $this->assertStringContainsString("from 'pdfjs-dist/legacy/build/pdf.mjs'", $viewer);
    }

    /**
     * Survivor mutasi C4 dan C5: jalur galat harus mengisi pesan ramah DAN menghentikan spinner di KEDUA catch (load dan draw); ResizeObserver harus
     * benar-benar dipasang (render ulang tajam saat layar diputar), bukan hanya disebut. (Harness e2e B5 membunuhnya, tetapi CI hanya menjalankan PHPUnit.)
     */
    public function test_entri_mengisi_pesan_galat_di_kedua_catch_dan_memasang_resizeobserver(): void
    {
        $js = file_get_contents(base_path('resources/js/certificate-validate.js'));

        $this->assertSame(2, preg_match_all('~console\.error\([^)]*\);\s*this\.error = LOAD_ERROR;\s*this\.loading = false;~', $js), 'load() dan draw(): catch harus mengisi pesan ramah dan menghentikan spinner.');
        $this->assertSame(1, preg_match("~if \('ResizeObserver' in window\) \{\s*observer = new ResizeObserver\(~", $js), 'ResizeObserver harus dipasang bila tersedia.');
        $this->assertStringContainsString('observer.observe(root);', $js);
    }

    /** Survivor mutasi C6: tombol "Coba lagi" adalah aksi utama jalur galat: >= 44 px. */
    public function test_tombol_coba_lagi_minimal_44px(): void
    {
        $this->assertMatchesRegularExpression('~<button[^>]*@click="retry\(\)"\s+class="[^"]*\bmin-h-\[44px\]~', $this->halamanUuid(), 'Coba lagi harus min-h-[44px].');
    }

    public function test_entri_kecil_dan_tidak_membawa_pustaka_pdfjs(): void
    {
        $manifest = $this->manifest();
        $ukuran = filesize(public_path('build/'.$manifest[self::ENTRI]['file']));

        $this->assertLessThan(8 * 1024, $ukuran, 'entri harus kecil: PDF.js (458 KB) hanya diunduh saat pratinjau benar-benar muncul.');
        $this->assertGreaterThan(1024, $ukuran);
    }

    public function test_tombol_bagikan_di_hp_punya_nama_tidak_menyusut_dan_boleh_turun_baris(): void
    {
        $c = $this->makeCertificate();
        $html = $this->get('/certificate/validate/'.$c->uuid)->assertOk()->getContent();

        foreach (['Bagikan ke Facebook', 'Bagikan ke X (Twitter)', 'Bagikan ke LinkedIn', 'Bagikan lewat WhatsApp', 'Kirim lewat email', 'Salin tautan'] as $label) {
            $this->assertStringContainsString('aria-label="'.$label.'"', $html, "tombol ikon \"$label\" wajib punya nama aksesibel (T16).");
        }

        // Enam tombol 44 px + jarak = 324 px tidak muat di 256 px: tanpa flex-wrap tombol menyusut menjadi 33x44 (gepeng) di 360 px.
        $this->assertSame(6, preg_match_all('~class="shrink-0 w-11 h-11 ~', $html), 'enam tombol bulat tidak boleh menyusut.');
        $this->assertStringContainsString('flex flex-wrap items-center justify-center gap-3', $html);
        // Tautan keluar tidak membawa window.opener.
        preg_match_all('~<a href="https://(?:www\.facebook\.com|twitter\.com|x\.com|www\.linkedin\.com|wa\.me|api\.whatsapp\.com)[^>]*>~', $html, $keluar);
        $this->assertNotEmpty($keluar[0]);
        foreach ($keluar[0] as $a) {
            $this->assertStringContainsString('rel="noopener"', $a);
        }
    }

    public function test_pratinjau_tetap_dilindungi_klik_kanan_dan_tanpa_pdf_untuk_sertifikat_belum_terbit(): void
    {
        $dicabut = $this->makeCertificate(
            ['status' => 'revoked', 'uuid' => '9a1b2c3d-4e5f-4a6b-8c7d-0e1f2a3b4c5d', 'certificate_code' => 'LMS-2026-00009'],
            ['email' => 'pemegang.lain@contoh.test'],
        );
        $this->assertInstanceOf(Certificate::class, $dicabut);
        $html = $this->get('/certificate/validate/'.$dicabut->uuid)->assertOk()->getContent();
        $this->assertStringNotContainsString('certificatePdf()', $html, 'sertifikat yang tidak berstatus terbit tidak punya pratinjau.');

        $aktif = $this->halamanUuid();
        $this->assertStringContainsString('@contextmenu.prevent', $aktif, 'larangan klik kanan pada pratinjau dipertahankan.');
    }
}
