<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * L-14: penjaga sumber JS pemutar pratinjau (pola TrackingAuditFixesTest: membaca berkas, tanpa peramban). Yang dijaga: facade
 * (iframe baru dibuat saat klik, ID divalidasi ulang, tanpa modal), pelacakan lewat pengubah klik TUNGGAL di tracking.js (program-page.js
 * tidak memancarkan event), event hanya lewat guard persetujuan (metaLoaded/googleLoaded), tanpa data e-commerce dan tanpa CAPI.
 * Perilaku di peramban dibuktikan harness docs/paket-e/harness-l14/e2e.cjs.
 */
class ProgramPreviewScriptTest extends TestCase
{
    private function js(string $name): string
    {
        return (string) file_get_contents(base_path('resources/js/'.$name));
    }

    // ------------------------------------------------------------ program-page.js (facade)

    public function test_program_page_js_memutar_di_tempat_dengan_validasi_id_dan_tanpa_modal(): void
    {
        $js = $this->js('program-page.js');

        // ID divalidasi ulang di JS (server sudah memvalidasi) karena ID itu yang membentuk URL iframe; hanya youtube-nocookie.
        $this->assertStringContainsString('/^[A-Za-z0-9_-]{11}$/', $js);
        $this->assertStringContainsString('`https://www.youtube-nocookie.com/embed/${id}?autoplay=1&rel=0&playsinline=1`', $js);
        $this->assertSame(1, substr_count($js, 'youtube-nocookie.com'), 'satu-satunya host video');
        $this->assertStringNotContainsString('youtube.com/embed', $js);
        // Iframe memakai title dan allow yang sama dengan modal lama, plus allowfullscreen.
        $this->assertStringContainsString("frame.title = 'Pratinjau kelas'", $js);
        $this->assertStringContainsString("frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen'", $js);
        $this->assertStringContainsString('frame.allowFullscreen = true', $js);
        // Di tempat: iframe menggantikan isi kotak 16:9 yang sama; fokus pindah ke pemutar.
        $this->assertStringContainsString("closest('[data-preview-box]')", $js);
        $this->assertStringContainsString('box.replaceChildren(frame)', $js);
        $this->assertStringContainsString('frame.focus()', $js);
        // ID tidak sah: tidak memutar dan menghentikan event sebelum pengubah klik tracking.js (tanpa 'preview_play').
        $this->assertStringContainsString('event.stopPropagation()', $js);
        $this->assertStringContainsString("button.addEventListener('click'", $js);
        // Satu pemutar aktif: melewati batas lg mengembalikan sampul salinan yang tersembunyi dan membuang iframe-nya.
        $this->assertStringContainsString("matchMedia('(min-width: 1024px)')", $js);
        $this->assertStringContainsString('query.addListener(reset)', $js);
    }

    public function test_program_page_js_tanpa_modal_dan_tanpa_pemancar_event_dan_tetap_memuat_fungsi_lain(): void
    {
        $js = $this->js('program-page.js');

        foreach (['showModal', 'data-preview-dialog', 'data-preview-stage', 'data-preview-close', '<dialog', 'dialog.'] as $modal) {
            $this->assertStringNotContainsString($modal, $js, 'sisa modal: '.$modal);
        }
        // Pelacakan hanya lewat pengubah klik tunggal di tracking.js (TrackingAuditFixesTest): tidak ada event ganda.
        $this->assertStringNotContainsString("new CustomEvent('program:track'", $js);
        $this->assertStringNotContainsString("closest?.('[data-track]')", $js);
        // Tidak ada permintaan jaringan dari skrip ini selain iframe yang dibuat saat klik.
        foreach (['fetch(', 'XMLHttpRequest', 'sendBeacon', 'new Image'] as $jaringan) {
            $this->assertStringNotContainsString($jaringan, $js);
        }
        // Fungsi halaman lain tidak tersentuh.
        foreach (['initDeadlines();', 'initBuyBar();', 'initPreview();', 'initCopy();', '[data-copy]', 'navigator.clipboard.writeText', 'data-buy-bar'] as $tetap) {
            $this->assertStringContainsString($tetap, $js);
        }
    }

    // ------------------------------------------------------------ tracking.js (U4)

    public function test_tracking_js_memetakan_preview_play_ke_previewplay_dan_video_start_tanpa_data_ecommerce(): void
    {
        $js = $this->js('tracking.js');

        foreach (["'preview_play'", "'PreviewPlay'", "'video_start'", 'video_title', 'course_id', 'data-track-title', 'trackCustom'] as $perlu) {
            $this->assertStringContainsString($perlu, $js);
        }

        // Blok pemetaan: id kursus dan judul saja, tanpa currency/value/items/content_name/e-mail.
        $this->assertSame(1, preg_match("/kind === 'preview_play'\\) \\{(.*?)\\n        \\}/s", $js, $blok), 'blok pemetaan preview_play tidak ditemukan');
        $kode = preg_replace('#//[^\n]*#', '', $blok[1]);
        $this->assertStringContainsString("metaTrackCustom('PreviewPlay', { content_ids: ids })", $kode);
        $this->assertStringContainsString("gtagPlain('video_start', { video_title:", $kode);
        $this->assertStringContainsString('.slice(0, 100)', $kode, 'nilai parameter GA4 dibatasi 100 karakter');
        foreach (['currency', 'value', 'items', 'content_name', 'email', 'user_id', 'productParams', 'gtagEvent(', 'metaTrack('] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $kode, 'pemetaan preview_play tidak boleh memuat '.$terlarang);
        }

        // Pemetaan hidup DI DALAM blok yang hanya jalan bila ada konfigurasi pelacakan, dan memakai guard persetujuan.
        $this->assertGreaterThan(strpos($js, 'if (cfg && (metaId || ga4Id || adsId)) {'), strpos($js, "kind === 'preview_play'"));
        $this->assertSame(1, preg_match("/const metaTrackCustom = \\(name, params = \\{\\}\\) => \\{\\s*if \\(!metaLoaded \\|\\| typeof window\\.fbq !== 'function'\\) return;\\s*window\\.fbq\\('trackCustom', name, params\\);\\s*\\};/", $js), 'metaTrackCustom harus berguard metaLoaded');
        $this->assertSame(1, preg_match("/const gtagPlain = \\(name, params = \\{\\}\\) => \\{\\s*if \\(!googleLoaded \\|\\| typeof window\\.gtag !== 'function'\\) return;\\s*window\\.gtag\\('event', name, params\\);\\s*\\};/", $js), 'gtagPlain harus berguard googleLoaded');
        // trackCustom dan gtag('event') polos hanya di dua pembantu itu.
        $this->assertSame(1, substr_count($js, 'trackCustom'));
        $this->assertSame(1, substr_count($js, "window.gtag('event', name, params)"));
    }

    public function test_tracking_js_pengubah_klik_tetap_satu_dan_hanya_menambah_judul_dan_tanpa_jaringan_baru(): void
    {
        $js = $this->js('tracking.js');

        $this->assertSame(1, substr_count($js, "new CustomEvent('program:track'"));
        $this->assertStringContainsString("title: el.getAttribute('data-track-title') || null", $js);
        // Pemuatan skrip pihak ketiga tetap hanya lewat loadAll() sesudah persetujuan; tidak ada pengiriman dari browser.
        $this->assertStringContainsString('const loadAll = () => { loadMeta(); loadGoogle(); };', $js);
        $this->assertStringContainsString("if (current === 'granted') loadAll();", $js);
        foreach (['fetch(', 'XMLHttpRequest', 'sendBeacon', 'new Image'] as $jaringan) {
            $this->assertStringNotContainsString($jaringan, $js);
        }
        $this->assertSame(1, substr_count($js, 'googletagmanager.com'));
        $this->assertSame(1, substr_count($js, 'connect.facebook.net'));
    }

    public function test_server_tidak_mengirim_previewplay_atau_video_start_tanpa_capi(): void
    {
        // U4: tanpa CAPI dan tanpa Measurement Protocol; kedua event hanya ada di tracking.js (browser, dengan persetujuan).
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            $this->assertStringNotContainsString('PreviewPlay', $source, $file->getPathname());
            $this->assertStringNotContainsString('video_start', $source, $file->getPathname());
        }
    }
}
