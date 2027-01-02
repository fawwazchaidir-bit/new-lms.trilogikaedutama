<?php

namespace Tests\Feature\Kelas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Kelas\Concerns\MembangunKelasHp;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-16b (4.1): viewer PDF kelas di HP.
 *
 * Tes ini mengunci STRUKTUR yang membuat perilaku HP terjadi (nilai piksel dan gestur diukur harness Chromium
 * docs/paket-e/harness-l16b/e2e.cjs): tinggi mengikuti dokumen di bawah lg (tanpa `h-[85vh]` polos), tidak ada leluhur `sticky` yang
 * overflow, bar kontrol menempel di atas bar navigasi pelajaran, Hand Tool disembunyikan pada pointer kasar, tombol >= 44 px, dan hal-hal
 * yang TIDAK boleh dilepas (wire:ignore, MAX_PIXELS, pembatalan render, objek PDF.js di closure, larangan klik kanan).
 */
class ViewerPdfHpStrukturTest extends TestCase
{
    use BuildsLmsFixtures;
    use MembangunKelasHp;
    use RefreshDatabase;

    /** Token yang TIDAK boleh ada tanpa awalan `lg:` pada viewer dan semua leluhur bar kontrolnya (kotak gulir/tinggi terkunci mematikan `sticky`). */
    private const TOKEN_TERKUNCI = ['h-full', 'h-screen', 'overflow-hidden', 'overflow-auto', 'overflow-y-auto', 'overflow-x-auto', 'overflow-scroll', 'overflow-y-scroll', 'overflow-clip'];

    private function halamanDokumen(): array
    {
        $k = $this->kursusKelasHp(['dokumen']);
        $html = $this->halamanKelas($k['siswa'], $k['course'], $k['pelajaran']['dokumen']->slug)->getContent();

        return [$html, $this->domKelas($html), $k];
    }

    /** Tag pembuka (teks mentah) elemen yang memuat penanda itu, supaya atribut Alpine (@click, :class, x-trap.noscroll) dapat diperiksa apa adanya. */
    private function tagPembuka(string $html, string $penanda): string
    {
        $this->assertSame(1, preg_match('/<[a-z]+\b[^<>]*'.preg_quote($penanda, '/').'[^<>]*>/s', $html, $m), "Elemen dengan `{$penanda}` tidak ditemukan.");

        return $m[0];
    }

    // ---------------------------------------------------------------- tinggi dan struktur

    public function test_tidak_ada_h_85vh_tanpa_awalan_lg_di_view_kelas(): void
    {
        $isi = file_get_contents(resource_path('views/livewire/classroom/show.blade.php'));
        preg_match_all('/(?<![:\w@-])class="([^"]*)"/', $isi, $atribut);

        $polos = $berawalan = 0;
        foreach ($atribut[1] as $nilai) {
            foreach (preg_split('/\s+/', trim($nilai)) ?: [] as $token) {
                $token === 'h-[85vh]' && $polos++;
                $token === 'lg:h-[85vh]' && $berawalan++;
            }
        }

        $this->assertSame(0, $polos, '`h-[85vh]` polos mengunci tinggi viewer di HP: pakai `lg:h-[85vh]`.');
        $this->assertSame(1, $berawalan, 'Viewer PDF harus memakai `lg:h-[85vh]` (desktop tetap 85vh) tepat satu kali.');
    }

    public function test_viewer_di_hp_tanpa_tinggi_tetap_dan_tanpa_overflow_di_viewer_maupun_leluhur_bar(): void
    {
        [, $xp] = $this->halamanDokumen();

        $viewer = $this->satu($xp, $this->berkelas('pdf-viewer', 'div'));
        $token = $this->tokenKelas($viewer);
        foreach (self::TOKEN_TERKUNCI as $terlarang) {
            $this->assertNotContains($terlarang, $token, "Viewer memasang `{$terlarang}` tanpa awalan lg:.");
        }
        $this->assertNotContains('h-[85vh]', $token);
        foreach (['lg:h-[85vh]', 'lg:overflow-hidden', 'lg:rounded-2xl', 'lg:shadow-sm', 'lg:border', 'relative', 'w-full'] as $t) {
            $this->assertContains($t, $token, "Viewer kehilangan `{$t}` (desktop harus tetap seperti semula).");
        }
        // Di HP: selebar layar (keluar dari padding 16 px kolom isi), seperti video.
        foreach (['max-lg:-mx-4', 'max-lg:w-[calc(100%+2rem)]', 'max-lg:max-w-none'] as $t) {
            $this->assertContains($t, $token);
        }

        // Semua leluhur bar kontrol sampai <html>: tanpa kotak gulir atau tinggi terkunci tanpa awalan lg:, kalau tidak `sticky` mati di HP.
        $bar = $this->satu($xp, $this->berkelas('pdf-bar', 'div'));
        $rantai = $this->leluhur($bar);
        $this->assertGreaterThan(6, count($rantai), 'Rantai leluhur terlalu pendek: struktur halaman berubah.');
        foreach ($rantai as $leluhur) {
            foreach (self::TOKEN_TERKUNCI as $terlarang) {
                $this->assertNotContains(
                    $terlarang,
                    $this->tokenKelas($leluhur),
                    "Leluhur <{$leluhur->nodeName} class=\"{$leluhur->getAttribute('class')}\"> memasang `{$terlarang}` tanpa lg: (bar PDF tidak lagi menempel di HP)."
                );
            }
        }
    }

    public function test_akar_dan_kontainer_tetap_wire_ignore_dengan_satu_pdf_viewer_dan_larangan_klik_kanan(): void
    {
        [$html, $xp, $k] = $this->halamanDokumen();

        $this->assertSame(1, substr_count($html, 'pdfViewer('), 'Tepat satu x-data="pdfViewer()" (MarkCompleteButtonTest mensyaratkan entri Vite ada bila dipakai).');
        $akar = $this->tagPembuka($html, 'x-data="pdfViewer()"');
        $this->assertStringContainsString('wire:ignore', $akar, 'Akar viewer harus wire:ignore: kanvas digambar JS, Livewire tidak boleh meresetnya.');
        $this->assertStringContainsString('@contextmenu.prevent', $akar, 'Larangan klik kanan tidak boleh dilepas.');
        $this->assertStringContainsString('data-src="'.route('lesson.document', ['lesson' => $k['pelajaran']['dokumen'], 'v' => substr(md5((string) $k['pelajaran']['dokumen']->content), 0, 10)]).'"', $akar);

        $kontainer = $this->tagPembuka($html, 'x-ref="container"');
        $this->assertStringContainsString('wire:ignore', $kontainer, 'Kontainer kanvas harus tetap wire:ignore.');
        $this->assertSame(1, $xp->query('//canvas[@id="pdf-canvas"]')->length);
        // Akar membungkus lapisan viewer, lapisan membungkus kontainer, bar, dan overlay (satu pohon, tanpa salinan kedua).
        $this->assertSame(1, $xp->query('//*[@x-data="pdfViewer()"]//*[contains(concat(" ", normalize-space(@class), " "), " pdf-viewer ")]//*[contains(concat(" ", normalize-space(@class), " "), " pdf-bar ")]')->length);
        $this->assertSame(1, $xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " pdf-viewer ")]//*[contains(concat(" ", normalize-space(@class), " "), " pdf-kontainer ")]//canvas')->length);
    }

    public function test_kontainer_memakai_padding_kecil_di_hp_dan_tinggi_tetap_hanya_dari_lg(): void
    {
        [, $xp] = $this->halamanDokumen();

        $kontainer = $this->tokenKelas($this->satu($xp, $this->berkelas('pdf-kontainer', 'div')));
        foreach (['overflow-auto', 'p-2', 'lg:p-4', 'lg:h-[calc(100%-60px)]', 'bg-gray-100', 'w-full'] as $t) {
            $this->assertContains($t, $kontainer, "Kontainer kehilangan `{$t}`.");
        }
        $this->assertNotContains('h-[calc(100%-60px)]', $kontainer, 'Tinggi kontainer bergantung pada tinggi viewer: hanya dari lg.');
        // Tempat sebuah halaman A4 dipesan sebelum berkas dimuat (tanpa tinggi tetap viewer, kanvas 150 px yang membesar menggeser seluruh halaman: CLS 0,38).
        // Kelas statis supaya berlaku sebelum Alpine siap; Alpine melepasnya sesudah render pertama atau saat galat.
        $this->assertContains('pdf-menunggu', $kontainer);
        $this->assertNotContains('p-4', $kontainer, 'Di HP padding 16 px total (p-2); p-4 hanya dari lg.');
    }

    // ---------------------------------------------------------------- bar kontrol

    public function test_bar_kontrol_menempel_di_atas_bar_pelajaran_di_hp_dan_absolute_di_dasar_viewer_di_desktop(): void
    {
        [, $xp] = $this->halamanDokumen();

        $bar = $this->tokenKelas($this->satu($xp, $this->berkelas('pdf-bar', 'div')));
        foreach (['max-lg:sticky', 'max-lg:bottom-[var(--pdf-bawah,65px)]', 'max-lg:z-10', 'lg:absolute', 'lg:bottom-0', 'lg:left-0', 'lg:right-0'] as $t) {
            $this->assertContains($t, $bar, "Bar PDF kehilangan `{$t}`.");
        }
        foreach (['absolute', 'fixed', 'sticky', 'bottom-0'] as $polos) {
            $this->assertNotContains($polos, $bar, "`{$polos}` tanpa awalan akan mengubah desktop atau mengikat bar di HP.");
        }

        // Bar pelajaran (L-16a) tetap SATU dan z-20: bar PDF (z-10) berada tepat di atasnya, bukan di bawahnya.
        $this->assertSame(1, $xp->query('//*[@data-bar-pelajaran]')->length);
        $this->assertContains('max-lg:z-20', $this->tokenKelas($this->satu($xp, '//*[@data-bar-pelajaran]')));
    }

    public function test_hand_tool_tetap_ada_untuk_mouse_dan_disembunyikan_pada_pointer_kasar(): void
    {
        [$html, $xp] = $this->halamanDokumen();

        $tombol = $this->satu($xp, '//button[@title="Alat Geser"]');
        $this->assertContains('[@media(pointer:coarse)]:hidden', $this->tokenKelas($tombol), 'Hand Tool harus disembunyikan pada pointer kasar (layar sentuh).');
        $this->assertStringContainsString('@click="toggleHandTool()"', $html);
        // Pemisah di sebelah Hand Tool ikut hilang supaya tidak tersisa garis yatim.
        $pemisah = $this->satu($xp, '//button[@title="Alat Geser"]/following-sibling::div[contains(concat(" ", normalize-space(@class), " "), " w-px ")]');
        $this->assertContains('[@media(pointer:coarse)]:hidden', $this->tokenKelas($pemisah));
        // Handler mouse Hand Tool pada kontainer tidak dilepas.
        $kontainer = $this->tagPembuka($html, 'x-ref="container"');
        foreach (['@mousedown="startDrag($event)"', '@mousemove="drag($event)"', '@mouseup="stopDrag()"', '@mouseleave="stopDrag()"'] as $handler) {
            $this->assertStringContainsString($handler, $kontainer);
        }
        // Bukan disembunyikan untuk semua lebar kecil: tombol tetap tampil di desktop (tidak ada `hidden` polos atau `max-lg:hidden`).
        $this->assertNotContains('hidden', $this->tokenKelas($tombol));
        $this->assertNotContains('max-lg:hidden', $this->tokenKelas($tombol));
    }

    public function test_tombol_bar_di_hp_minimal_44px_dan_previous_next_punya_nama_aksesibel(): void
    {
        [, $xp] = $this->halamanDokumen();

        $sebelumnya = $this->satu($xp, '//*[contains(concat(" ", normalize-space(@class), " "), " pdf-bar ")]//button[.//span[normalize-space(.)="Sebelumnya"]]');
        $berikutnya = $this->satu($xp, '//*[contains(concat(" ", normalize-space(@class), " "), " pdf-bar ")]//button[.//span[normalize-space(.)="Berikutnya"]]');
        foreach ([$sebelumnya, $berikutnya] as $tombol) {
            $token = $this->tokenKelas($tombol);
            // 44 px di bawah lg (HP DAN tablet potret 640-1023 px, temuan peninjau R3); lebar 44 px hanya di bawah sm (label sr-only).
            $this->assertContains('max-lg:min-h-[44px]', $token);
            $this->assertContains('max-sm:min-w-[44px]', $token);
            // Teks tombol tinggal untuk pembaca layar (sr-only), BUKAN display: none (hidden sm:inline) yang membuat tombol tanpa nama.
            $label = $this->satu($xp, './/span', $tombol);
            $this->assertContains('max-sm:sr-only', $this->tokenKelas($label));
            $this->assertNotContains('hidden', $this->tokenKelas($label));
        }
        $this->assertSame('Sebelumnya', trim($this->satu($xp, './/span', $sebelumnya)->textContent), 'Teks tombol halaman sebelumnya di viewer.');
        $this->assertSame('Berikutnya', trim($this->satu($xp, './/span', $berikutnya)->textContent));

        // Zoom +/-: 44x44 di bawah lg (tablet potret), lebar 36 px di bawah sm supaya lima kontrol muat di 320 px.
        foreach (['Perkecil', 'Perbesar'] as $judul) {
            $zoom = $this->tokenKelas($this->satu($xp, '//button[@title="'.$judul.'"]'));
            $this->assertContains('max-lg:min-h-[44px]', $zoom);
            $this->assertContains('max-lg:min-w-[44px]', $zoom);
            $this->assertContains('max-sm:min-w-[36px]', $zoom);
        }
    }

    public function test_overlay_loading_tidak_menelan_sentuhan_di_hp_dan_spinner_menempel(): void
    {
        [$html] = $this->halamanDokumen();

        $overlay = $this->tagPembuka($html, 'x-show="loading && !error"');
        $this->assertStringContainsString('max-lg:pointer-events-none', $overlay, 'Gestur harus bekerja saat render: overlay tidak boleh menelan sentuhan di HP.');
        $this->assertStringContainsString('lg:items-center', $overlay, 'Desktop: spinner tetap di tengah.');
        $this->assertStringContainsString('max-lg:sticky', $html, 'Spinner menempel supaya terlihat pada dokumen tinggi.');
    }

    // ---------------------------------------------------------------- sumber pdf-viewer.js: yang TIDAK boleh dilepas

    public function test_sumber_viewer_mempertahankan_batas_pembatalan_render_dan_closure_pdfjs(): void
    {
        $js = file_get_contents(resource_path('js/pdf-viewer.js'));

        $this->assertStringContainsString('const MAX_PIXELS = 16000000;', $js, 'Batas piksel kanvas (HP lama kehabisan memori) tidak boleh dilepas atau dinaikkan.');
        $this->assertStringContainsString('const ZOOM_STEPS = [0.75, 1, 1.25, 1.5, 2, 3];', $js);
        $this->assertStringContainsString('out = Math.sqrt(MAX_PIXELS / (cssW * cssH));', $js);
        // Syarat yang MENGAKTIFKAN batas itu juga dijaga (tanpa ini baris di atas tidak pernah jalan: 110 MP di 1000x700 dpr 3).
        $this->assertStringContainsString('if (cssW * cssH * out * out > MAX_PIXELS) {', $js);
        // Pembatalan render yang lama sebelum memakai kanvas yang sama.
        $this->assertStringContainsString('previous.cancel();', $js);
        $this->assertStringContainsString('const seq = ++renderSeq;', $js);
        $this->assertStringContainsString("error.name === 'RenderingCancelledException'", $js);

        // Objek PDF.js hidup di closure (let sebelum `return {`), BUKAN properti objek Alpine (Proxy merusak private member PDF.js).
        $posisiReturn = strpos($js, 'return {');
        $this->assertNotFalse($posisiReturn);
        foreach (['pdfDocument', 'loadingTask', 'renderTask'] as $nama) {
            $deklarasi = strpos($js, 'let '.$nama.' = null;');
            $this->assertNotFalse($deklarasi, "{$nama} harus dideklarasikan sebagai variabel closure.");
            $this->assertLessThan($posisiReturn, $deklarasi);
            $this->assertDoesNotMatchRegularExpression('/\bthis\.'.$nama.'\b/', $js, "{$nama} tidak boleh menjadi properti state Alpine.");
            $this->assertDoesNotMatchRegularExpression('/^\s{8}'.$nama.'\s*:/m', $js, "{$nama} tidak boleh menjadi properti objek yang dikembalikan.");
        }

        // Pendaftaran di dua jalur (alpine:init dan langsung) supaya x-data="pdfViewer()" tidak gagal di koneksi lambat.
        $this->assertStringContainsString("document.addEventListener('alpine:init', register);", $js);
        $this->assertMatchesRegularExpression('/\nregister\(\);\s*$/', $js);
        // Tetap PDF.js bundel Vite (tanpa CDN).
        $this->assertStringContainsString("from 'pdfjs-dist/legacy/build/pdf.mjs'", $js);
        $this->assertDoesNotMatchRegularExpression('#https?://#', $js);
    }

    public function test_sumber_viewer_mengukur_bar_pelajaran_dan_mematikan_hand_tool_pada_pointer_kasar(): void
    {
        $js = file_get_contents(resource_path('js/pdf-viewer.js'));

        // Tinggi bar navigasi pelajaran DIUKUR (bukan ditebak) dan ditulis ke --pdf-bawah pada akar.
        $this->assertStringContainsString("'[data-bar-pelajaran]'", $js);
        $this->assertStringContainsString("setProperty('--pdf-bawah'", $js);
        $this->assertStringContainsString('new ResizeObserver(ukur)', $js);
        $this->assertStringContainsString("getComputedStyle(bar).position === 'sticky'", $js, 'Pada HP miring bar pelajaran statis: --pdf-bawah harus 0.');
        $this->assertStringContainsString('px = Math.round(bar.getBoundingClientRect().height);', $js, 'Nilainya tinggi bar pelajaran yang diukur, bukan konstanta.');
        // Padding kontainer dibaca dari gaya terhitung (32 px desktop, 16 px HP), bukan konstanta 32.
        $this->assertStringContainsString('lebarTersedia(container)', $js);
        $this->assertStringNotContainsString('container.clientWidth - 32', $js);
        // Hand Tool tidak boleh tersangkut aktif ketika pointer menjadi kasar.
        $this->assertStringContainsString("matchMedia('(pointer: coarse)')", $js);
        $this->assertStringContainsString('this.isHandToolActive = false;', $js);
        // Viewer tidak memakai Fullscreen API (iPhone tidak mendukungnya untuk elemen selain video) dan tidak mengunci zoom.
        $this->assertDoesNotMatchRegularExpression('/requestFullscreen|webkitRequestFullscreen|user-scalable|maximum-scale/', $js);
    }

    // ---------------------------------------------------------------- gestur (Pointer Events + touch-action)

    public function test_kontainer_memakai_touch_action_dinamis_yang_tidak_mengunci_gulir_halaman(): void
    {
        [$html, $xp] = $this->halamanDokumen();

        // pan-y saat dokumen pas lebar (geser mendatar sampai ke JS, gulir vertikal tetap milik peramban); pan-x pan-y saat dokumen lebih lebar
        // (geser menggerakkan dokumen secara native). Hanya pan-y yang meloloskan geser mendatar tanpa pointercancel (diukur di Chromium).
        $kontainer = $this->tagPembuka($html, 'x-ref="container"');
        $this->assertStringContainsString(":style=\"{ touchAction: meluap ? 'pan-x pan-y' : 'pan-y' }\"", $kontainer);

        // touch-action: none mengunci gulir vertikal halaman (dilarang instruksi 4.1); touch-auto membuat peramban merebut geser mendatar.
        $viewer = $this->satu($xp, $this->berkelas('pdf-viewer', 'div'));
        $semua = array_merge(
            $this->tokenKelas($viewer),
            $this->tokenKelas($this->satu($xp, $this->berkelas('pdf-kontainer', 'div'))),
            $this->tokenKelas($this->satu($xp, '//canvas[@id="pdf-canvas"]'))
        );
        foreach (['touch-none', 'touch-auto', 'touch-pan-x', 'touch-pinch-zoom'] as $terlarang) {
            $this->assertNotContains($terlarang, $semua, "`{$terlarang}` pada viewer merusak gestur atau gulir halaman.");
        }
        $this->assertDoesNotMatchRegularExpression('/touch-action\s*:\s*none/i', $html);
        // Bar kontrol memakai touch-manipulation (ketuk tombol tanpa jeda dan tanpa zoom ketuk dua kali).
        $this->assertContains('touch-manipulation', $this->tokenKelas($this->satu($xp, $this->berkelas('pdf-bar', 'div'))));
    }

    public function test_sumber_viewer_memakai_pointer_events_hanya_sentuh_dan_pena_dengan_ambang_geser(): void
    {
        $js = file_get_contents(resource_path('js/pdf-viewer.js'));

        foreach (['pointerdown', 'pointermove', 'pointerup', 'pointercancel'] as $peristiwa) {
            $this->assertStringContainsString("'{$peristiwa}'", $js, "Pointer Event {$peristiwa} harus ditangani.");
        }
        // Mouse tetap memakai Hand Tool (handler mouse di Blade): Pointer Events hanya untuk sentuh dan pena.
        $this->assertStringContainsString("e.pointerType === 'mouse'", $js);
        // Ambang geser instruksi 4.1: +-60 px dan dominan mendatar.
        $this->assertStringContainsString('const GESER_MIN = 60;', $js);
        $this->assertStringContainsString('const GESER_DOMINAN = 1.5;', $js);
        $this->assertStringContainsString('Math.abs(dx) >= GESER_MIN && Math.abs(dx) > GESER_DOMINAN * Math.abs(dy)', $js);
        // Di atas 100% geser menggerakkan dokumen, bukan mengganti halaman: syaratnya "tidak ada yang bisa digeser".
        $this->assertStringContainsString('!meluap &&', $js);
        $this->assertStringContainsString('container.scrollWidth > container.clientWidth + 1', $js);
        // Cubit: transform CSS selama gestur, satu render tajam sesudahnya, dibulatkan ke ZOOM_STEPS terdekat (skala logaritma).
        $this->assertStringContainsString('langkahTerdekat(g.z0 * g.s)', $js);
        $this->assertStringContainsString('Math.abs(Math.log(b / z)) < Math.abs(Math.log(a / z))', $js);
        $this->assertStringContainsString("canvas.style.transform = ''", $js);
        // Ketuk dua kali: 100% <-> 200%.
        $this->assertStringContainsString('this.aturZoom(this.zoom <= 1 ? 2 : 1,', $js);
        // Jangkar zoom: titik dokumen di bawah jari tetap di tempatnya (tanpa ini titik melompat ratusan px pada cubit dan ketuk dua kali).
        $this->assertStringContainsString('if (opsi.jangkar) this.terapkanJangkar(opsi.jangkar);', $js);
        $this->assertStringContainsString('container.scrollLeft += dx;', $js);
        $this->assertStringContainsString('this.aturZoom(this.zoom <= 1 ? 2 : 1, this.jangkarDari(e.clientX, e.clientY));', $js);
        $this->assertStringContainsString('this.aturZoom(target, { fx: g.fx, fy: g.fy, sx: g.tx, sy: g.ty });', $js);
        // Sisa pointer yang tak pernah mengirim up/cancel dibuang saat jari utama baru menyentuh (kalau tidak jari berikutnya dikira jari kedua = cubit).
        $this->assertStringContainsString('if (e.isPrimary) self.resetGestur();', $js);
        $this->assertStringContainsString('pointers.clear();', $js);
        // Cubit di Safari iOS datang juga sebagai gestur WebKit: dicegah hanya di dalam viewer.
        $this->assertStringContainsString("'gesturestart'", $js);
        // Pembersih dipasang: pendengar dicabut di destroy().
        $this->assertStringContainsString('dibersihkan.forEach((f) => f());', $js);
        // State gestur di closure, bukan state Alpine (tidak boleh memicu render ulang Alpine).
        foreach (['pointers', 'gestur', 'ketukTerakhir'] as $nama) {
            $this->assertDoesNotMatchRegularExpression('/^\s{8}'.$nama.'\s*:/m', $js, "{$nama} tidak boleh menjadi state Alpine.");
        }
    }

    public function test_sumber_viewer_kembali_ke_atas_dokumen_dengan_gulir_halaman_instan(): void
    {
        $js = file_get_contents(resource_path('js/pdf-viewer.js'));

        // Pindah halaman (tombol, geser): kembali ke atas. Di HP yang bergulir halaman web, jadi scrollTop kontainer saja tidak cukup.
        $this->assertSame(2, substr_count($js, 'this.kembaliKeAtas();'), 'nextPage dan previousPage harus kembali ke atas dokumen.');
        $this->assertStringContainsString('c.scrollTop = 0;', $js);
        // Atas dokumen dibawa tepat di bawah header: halaman web digulir instan sebesar selisihnya (tanpa baris ini halaman tidak ikut kembali ke atas).
        $this->assertStringContainsString('const atas = c.getBoundingClientRect().top;', $js);
        $this->assertStringContainsString('if (atas < header) gulirInstan(atas - header);', $js);
        $this->assertStringContainsString("getPropertyValue('--kelas-header')", $js, 'Atas dokumen berhenti tepat di bawah header kelas yang menempel.');
        // html memakai scroll-behavior: smooth: gulir terprogram harus instan, dengan cadangan untuk peramban yang tidak mengenal `instant`.
        $this->assertStringContainsString("behavior: 'instant'", $js);
        $this->assertDoesNotMatchRegularExpression("/behavior:\s*'smooth'/", $js);
        $this->assertMatchesRegularExpression('/catch \(e\) \{ window\.scrollBy\(0, dy\); \}/', $js);
        // Desktop: tidak ada window.scrollBy di luar HP (kontainerlah yang bergulir di sana).
        $this->assertStringContainsString('!layarKecil()) return;', $js);
    }

    public function test_tempat_pdf_dipesan_sebelum_dimuat_dan_dilepas_sesudah_render_pertama(): void
    {
        [$html] = $this->halamanDokumen();
        $js = file_get_contents(resource_path('js/pdf-viewer.js'));
        $css = file_get_contents(resource_path('css/app.css'));

        // Lepas lewat Alpine: kunci kelas bergantung pada state, bukan konstanta.
        $kontainer = $this->tagPembuka($html, 'x-ref="container"');
        $this->assertStringContainsString("'pdf-menunggu': !pernahTampil && !error", $kontainer);
        $this->assertStringContainsString('pernahTampil: false,', $js);
        $this->assertStringContainsString('this.pernahTampil = true;', $js);

        // Hanya di bawah lg (desktop tetap kotak 85vh), memperkirakan A4 potret selebar kanvas (lebar layar - padding 16 px).
        $this->assertSame(1, preg_match('/@media \(max-width: 1023\.98px\) \{\s*\.pdf-menunggu \{(?<isi>[^}]*)\}.*?\.pdf-menunggu canvas \{(?<kanvas>[^}]*)\}\s*\}/s', $css, $m), 'Aturan .pdf-menunggu (dan kanvasnya) harus di dalam kueri media di bawah lg.');
        $this->assertStringContainsString('min-height: calc((100vw - 1rem) * 1.4143 + 1rem);', $m['isi']);
        // Kanvas kosong bawaan (300x150, di tengah) juga dipesan: kalau tidak kanvas itu sendiri yang bergeser saat membesar (CLS 0,04).
        $this->assertStringContainsString('width: calc(100vw - 1rem);', $m['kanvas']);
        $this->assertStringContainsString('height: calc((100vw - 1rem) * 1.4143);', $m['kanvas']);
        // Nisbah A4: 841,89 / 595,28.
        $this->assertEqualsWithDelta(841.89 / 595.28, 1.4143, 0.0002);
        // Lapisan penuh tidak boleh terkunci min-height perkiraan itu.
        $this->assertMatchesRegularExpression('/body \.pdf-layar-penuh \.pdf-kontainer \{[^}]*min-height: 0;/s', $css);
    }

    // ---------------------------------------------------------------- Layar penuh dan tombol kembali

    public function test_tombol_layar_penuh_hanya_di_hp_memakai_lapisan_fixed_bukan_fullscreen_api(): void
    {
        [$html, $xp] = $this->halamanDokumen();

        $tombol = $this->satu($xp, '//button[@aria-label="Layar penuh"]');
        $token = $this->tokenKelas($tombol);
        foreach (['lg:hidden', 'min-h-[44px]', 'min-w-[44px]'] as $t) {
            $this->assertContains($t, $token, "Tombol Layar penuh kehilangan `{$t}` (hanya HP, target sentuh 44 px).");
        }
        $this->assertSame('button', $tombol->getAttribute('type'));
        $this->assertStringContainsString('@click="bukaLayarPenuh()"', $this->tagPembuka($html, 'aria-label="Layar penuh"'));
        // Tombol berada di dalam bar kontrol (selalu terlihat, tanpa menggulir).
        $this->assertSame(1, $xp->query('//*[contains(concat(" ", normalize-space(@class), " "), " pdf-bar ")]//button[@aria-label="Layar penuh"]')->length);

        // Lapisan: elemen viewer yang SAMA mendapat kelas pdf-layar-penuh (kanvas tidak digandakan atau dipindah), kunci gulir latar + fokus + aria-hidden
        // lewat x-trap (plugin yang sama dengan menu materi L-16a), tinggi tempat semula dijaga di akar, Escape menutup.
        $lapisan = $this->tagPembuka($html, 'x-ref="lapisan"');
        $this->assertStringContainsString('x-trap.noscroll.inert="layarPenuh"', $lapisan);
        $this->assertStringContainsString(":class=\"layarPenuh ? 'pdf-layar-penuh' : ''\"", $lapisan);
        // Saat terbuka lapisan menjadi dialog modal berlabel (pembaca layar mengumumkannya); saat tertutup tanpa peran apa pun (tidak ada landmark baru).
        $this->assertStringContainsString(":role=\"layarPenuh ? 'dialog' : null\"", $lapisan);
        $this->assertStringContainsString(":aria-modal=\"layarPenuh ? 'true' : null\"", $lapisan);
        $this->assertStringContainsString(":aria-label=\"layarPenuh ? 'Dokumen PDF, layar penuh' : null\"", $lapisan);
        $this->assertStringNotContainsString(' role=', $lapisan, 'Peran dialog hanya saat lapisan terbuka.');
        $akar = $this->tagPembuka($html, 'x-data="pdfViewer()"');
        $this->assertStringContainsString(":style=\"layarPenuh ? { minHeight: tinggiAsal + 'px' } : null\"", $akar);
        $this->assertStringContainsString('@keydown.escape.window="tutupLayarPenuh()"', $akar);
        $this->assertSame(1, $xp->query('//canvas')->length - $xp->query('//canvas[not(@id="pdf-canvas")]')->length, 'Tepat satu kanvas viewer (lapisan penuh memakai kanvas yang sama).');
    }

    public function test_tombol_tutup_dan_petunjuk_putar_hp_ada_dan_berlabel(): void
    {
        [$html, $xp] = $this->halamanDokumen();

        $tutup = $this->satu($xp, '//button[@aria-label="Tutup layar penuh"]');
        $token = $this->tokenKelas($tutup);
        foreach (['h-11', 'w-11', 'z-30'] as $t) {
            $this->assertContains($t, $token);
        }
        // Menghormati poni/inset iPhone dan hanya tampil saat lapisan terbuka.
        $this->assertStringContainsString('env(safe-area-inset-top)', $tutup->getAttribute('class'));
        $this->assertStringContainsString('env(safe-area-inset-right)', $tutup->getAttribute('class'));
        $tag = $this->tagPembuka($html, 'aria-label="Tutup layar penuh"');
        $this->assertStringContainsString('x-show="layarPenuh"', $tag);
        $this->assertStringContainsString('@click="tutupLayarPenuh()"', $tag);

        // Petunjuk singkat: hanya di potret, tidak menelan sentuhan, role=status, muncul hanya saat lapisan terbuka.
        $petunjuk = $this->satu($xp, '//*[@role="status"][.//p[normalize-space(.)="Putar HP agar lebih besar"]]');
        $kelas = $this->tokenKelas($petunjuk);
        foreach (['portrait:flex', 'hidden', 'pointer-events-none'] as $t) {
            $this->assertContains($t, $kelas, "Petunjuk kehilangan `{$t}`.");
        }
        $this->assertStringContainsString('x-show="layarPenuh && petunjuk"', $this->tagPembuka($html, 'role="status"'));
    }

    public function test_sumber_viewer_menutup_lapisan_lewat_riwayat_dengan_penanda_unik_bukan_fullscreen_api(): void
    {
        $js = file_get_contents(resource_path('js/pdf-viewer.js'));

        // Tombol kembali Android menutup lapisan (popstate), bukan keluar dari kelas: satu entri riwayat per pembukaan.
        $this->assertStringContainsString('history.pushState({ ...(history.state || {}), pdfLayarPenuh: tokenRiwayat }', $js);
        $this->assertStringContainsString("window.addEventListener('popstate', popHandler);", $js);
        $this->assertStringContainsString("window.removeEventListener('popstate', popHandler);", $js, 'Pendengar popstate harus dicabut di destroy().');
        // Penanda UNIK per pembukaan: entri basi sesudah muat ulang tidak boleh menyangkutkan lapisan.
        $this->assertStringContainsString('tokenRiwayat = String(Date.now()) + Math.random().toString(36).slice(2, 8);', $js);
        $this->assertStringContainsString('history.state.pdfLayarPenuh === tokenRiwayat', $js);
        $this->assertStringContainsString('history.replaceState(', $js, 'Penanda basi dibuang saat init sesudah muat ulang.');
        // popstate menutup lapisan HANYA bila entri puncak bukan milik pembukaan ini (kita sudah mundur), lewat selesaiTutup() yang menurunkan layarPenuh
        // (inilah yang melepas x-trap dan kunci gulir latar).
        $this->assertMatchesRegularExpression('/popHandler = \(\) => \{\s*if \(this\.layarPenuh && !\(history\.state && history\.state\.pdfLayarPenuh === tokenRiwayat\)\) this\.selesaiTutup\(\);/', $js);
        $this->assertMatchesRegularExpression('/selesaiTutup\(\) \{\s*sedangMenutup = false;\s*clearTimeout\(timerTutup\);\s*this\.layarPenuh = false;\s*this\.petunjuk = false;/', $js);
        // Tombol X dan Escape memakai history.back() bila entri puncak milik kita, supaya tidak ada entri riwayat sisa.
        $this->assertStringContainsString('history.back();', $js);
        // Fullscreen API tidak dipakai (iPhone tidak mendukungnya untuk elemen selain video); zoom pengguna tidak dikunci.
        $this->assertDoesNotMatchRegularExpression('/requestFullscreen|webkitRequestFullscreen|fullscreenElement|user-scalable|maximum-scale/i', $js);
        // Fokus dipindah sesudah x-show menampilkan tombol (requestAnimationFrame), kalau tidak jatuh ke <body> saat ditutup lewat popstate.
        $this->assertStringContainsString("document.visibilityState === 'visible' ? requestAnimationFrame : setTimeout", $js);
        $this->assertStringContainsString('bingkai(() => { if (!destroyed) this.$refs[ref]?.focus({ preventScroll: true }); });', $js);
        // Di lapisan penuh halaman di belakang dikunci: tidak ada gulir halaman terprogram.
        $this->assertStringContainsString('else if (!this.layarPenuh) gulirInstan(dy);', $js);
        $this->assertStringContainsString('if (this.layarPenuh || !layarKecil()) return;', $js);
        $this->assertStringContainsString('!this.layarPenuh && layarKecil() && getComputedStyle(bar).position', $js);
    }

    public function test_tutup_layar_penuh_beruntun_hanya_mundur_satu_entri_riwayat(): void
    {
        $js = file_get_contents(resource_path('js/pdf-viewer.js'));

        // history.back() asinkron (layarPenuh baru false di popstate): klik dua kali atau Escape beruntun pada jeda itu sebelumnya memanggil
        // history.back() dua kali dan yang kedua KELUAR dari kelas (temuan peninjau R1, terukur di Chromium). Penanda closure menahannya.
        $this->assertStringContainsString('let sedangMenutup = false;', $js);
        $this->assertStringContainsString('if (!this.layarPenuh || sedangMenutup) return;', $js);
        $this->assertMatchesRegularExpression('/sedangMenutup = true;\s*history\.back\(\);/', $js, 'Penanda harus dipasang SEBELUM history.back().');
        // Hanya SATU panggilan history.back() di kode (komentar tidak dihitung): satu-satunya jalan mundur, dan dijaga penanda di atas.
        $this->assertSame(1, substr_count((string) preg_replace('#//[^\n]*#', '', $js), 'history.back()'));
        // Cadangan bila popstate tidak pernah tiba: lapisan tidak boleh tersangkut tanpa jalan tutup.
        $this->assertMatchesRegularExpression('/timerTutup = setTimeout\(\(\) => \{ if \(!destroyed && this\.layarPenuh\) this\.selesaiTutup\(\); \}, 1000\);/', $js);
        $this->assertStringContainsString('clearTimeout(timerTutup);', $js);
    }

    public function test_css_lapisan_penuh_menutupi_layar_di_atas_header_bar_dan_menu_materi(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertSame(1, preg_match('/\nbody \.pdf-layar-penuh \{(?<isi>.*?)\n\}\n/s', $css, $m), 'Aturan body .pdf-layar-penuh tidak ditemukan.');
        foreach (['position: fixed;', 'top: 0;', 'right: 0;', 'bottom: 0;', 'left: 0;', 'z-index: 60;', 'height: auto;', 'border-radius: 0;', 'env(safe-area-inset-left)', 'env(safe-area-inset-right)'] as $potongan) {
            $this->assertStringContainsString($potongan, $m['isi']);
        }
        // z-index di atas panel menu materi (z-50), latar (z-40), header (z-30) dan bar pelajaran (z-20).
        $layout = file_get_contents(resource_path('views/layouts/classroom.blade.php')).file_get_contents(resource_path('views/livewire/classroom/show.blade.php'));
        preg_match_all('/(?<![\w:-])z-(\d+)(?![\w-])/', $layout, $z);
        $this->assertLessThan(60, max(array_map('intval', $z[1])), 'Ada lapisan setinggi atau melebihi layar penuh (z-60).');

        // Bar di dalam lapisan tidak menempel (statis di dasar) dan kontainer mengisi sisa tinggi lalu menggulir sendiri.
        $this->assertMatchesRegularExpression('/body \.pdf-layar-penuh \.pdf-bar \{[^}]*position: static;/s', $css);
        $this->assertMatchesRegularExpression('/body \.pdf-layar-penuh \.pdf-kontainer \{[^}]*flex: 1 1 auto;[^}]*min-height: 0;/s', $css);
    }

    // ---------------------------------------------------------------- CSS

    public function test_css_hp_miring_viewer_memakai_kueri_berbeda_dan_tidak_membajak_blok_l16a(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        // Blok L-16b: --pdf-bawah 0, bar ramping, tombol >= 44 px. Penulisan kueri SENGAJA berbeda dari blok L-16a.
        $this->assertSame(1, preg_match('/@media \(max-width: 1023px\) and \(max-height: 500px\) and \(orientation: landscape\) \{(?<isi>.*?)\n\}\n/s', $css, $m), 'Blok HP miring viewer PDF tidak ditemukan.');
        foreach (['body .pdf-viewer {', '--pdf-bawah: 0px;', 'body .pdf-viewer .pdf-bar {', 'env(safe-area-inset-left)', 'env(safe-area-inset-right)', 'body .pdf-viewer .pdf-bar button {', 'min-height: 44px;', 'min-width: 44px;'] as $potongan) {
            $this->assertStringContainsString($potongan, $m['isi']);
        }

        // KerangkaKelasHpTest mengambil blok landscape TERAKHIR yang berbunyi persis seperti L-16a: harus tetap blok L-16a (bukan blok viewer).
        preg_match_all('/@media \(orientation: landscape\) and \(max-height: 500px\) and \(max-width: 1023px\) \{(?<isi>.*?)\n\}\n/s', $css, $semua);
        $terakhir = (string) end($semua['isi']);
        $this->assertStringContainsString('body .kelas-header', $terakhir);
        $this->assertStringNotContainsString('.pdf-viewer', $terakhir);
    }

    public function test_css_build_yang_dikomit_memuat_kelas_baru_viewer_pdf(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('public/build/manifest.json')), true);
        $css = (string) file_get_contents(base_path('public/build/'.$manifest['resources/css/app.css']['file']));

        // Kelas bervarian yang bukan dari keluarga lg:/max-lg: (tidak dicakup tes M35 L-16a) dan blok CSS kustom.
        foreach ([
            '.max-lg\\:bottom-\\[var\\(--pdf-bawah\\,65px\\)\\]{bottom:var(--pdf-bawah,65px)}',
            '.\\[\\@media\\(pointer\\:coarse\\)\\]\\:hidden{display:none}',
            '.max-sm\\:sr-only',
            '.lg\\:h-\\[85vh\\]',
            '.max-lg\\:pointer-events-none',
            'body .pdf-viewer{--pdf-bawah: 0px}',
            'body .pdf-viewer .pdf-bar button{min-height:44px;min-width:44px}',
            'body .pdf-layar-penuh{position:fixed;top:0;right:0;bottom:0;left:0;z-index:60;',
            '.portrait\\:flex',
        ] as $potongan) {
            $this->assertStringContainsString($potongan, $css, "CSS build tidak memuat `{$potongan}`: jalankan npm run build dan commit public/build.");
        }
    }
}
