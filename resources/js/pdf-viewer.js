// Viewer PDF kelas (Paket C4/C5). PDF.js dibundel Vite (tanpa CDN) dan hanya dimuat pada halaman lesson dokumen.
// Memakai build `legacy` agar HP Android/iOS lama tetap didukung.
// L-16b (4.1): viewer nyaman di HP. Di bawah lg tidak ada kotak 85vh: halaman web yang bergulir, dan bar kontrol menempel di bawah
// DI ATAS bar navigasi pelajaran (L-16a) sehingga selalu terlihat dan terjangkau. Hand Tool tidak dipakai di layar sentuh.
import * as pdfjsLib from 'pdfjs-dist/legacy/build/pdf.mjs';
import workerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';

pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;

function pdfViewer() {
    // Objek PDF.js dan penanda render disimpan di closure, BUKAN di state reaktif Alpine:
    // Proxy Alpine merusak private member PDF.js ("Cannot read private member #d").
    let pdfDocument = null;
    let loadingTask = null;
    let renderTask = null;
    let renderSeq = 0;
    let renderedPage = 0;
    let resizeObserver = null;
    let resizeTimer = null;
    let lastWidth = 0;
    let keyHandler = null;
    let destroyed = false;

    // L-16b: pembantu tampilan HP juga di closure (bukan state Alpine): tidak perlu reaktif dan tidak boleh memicu render ulang Alpine.
    let akar = null;              // elemen akar x-data, disimpan SEKALI di init(): this.$el di metode yang dipanggil dari elemen anak menunjuk anak itu
    let pengamatBar = null;
    let resizeBarHandler = null;
    let mqSentuh = null;
    let mqSentuhHandler = null;

    const ZOOM_STEPS = [0.75, 1, 1.25, 1.5, 2, 3];
    const MAX_PIXELS = 16000000; // batas aman canvas di HP (Safari iOS ketat)
    const LOAD_ERROR = 'Dokumen tidak dapat dimuat. Muat ulang halaman atau hubungi admin.';

    // Sama dengan batas lg Tailwind (1024px): di bawahnya yang bergulir adalah HALAMAN web, bukan kontainer viewer.
    const layarKecil = () => window.matchMedia('(max-width: 1023.98px)').matches;

    return {
        currentPage: 1,
        totalPages: 0,
        zoom: 1, // 1 = pas lebar kontainer
        loading: true,
        error: null,
        isHandToolActive: false,
        isDragging: false,
        startX: 0,
        startY: 0,
        scrollLeft: 0,
        scrollTop: 0,

        get canZoomIn() { return this.zoom < ZOOM_STEPS[ZOOM_STEPS.length - 1]; },
        get canZoomOut() { return this.zoom > ZOOM_STEPS[0]; },

        toggleHandTool() {
            this.isHandToolActive = !this.isHandToolActive;
            this.isDragging = false;
        },

        startDrag(e) {
            if (!this.isHandToolActive) return;
            this.isDragging = true;
            this.startX = e.pageX - this.$refs.container.offsetLeft;
            this.startY = e.pageY - this.$refs.container.offsetTop;
            this.scrollLeft = this.$refs.container.scrollLeft;
            this.scrollTop = this.$refs.container.scrollTop;
        },

        drag(e) {
            if (!this.isDragging || !this.isHandToolActive) return;
            e.preventDefault();
            const x = e.pageX - this.$refs.container.offsetLeft;
            const y = e.pageY - this.$refs.container.offsetTop;
            const walkX = (x - this.startX);
            const walkY = (y - this.startY);
            this.$refs.container.scrollLeft = this.scrollLeft - walkX;
            this.$refs.container.scrollTop = this.scrollTop - walkY;
        },

        stopDrag() {
            this.isDragging = false;
        },

        // Alpine memanggil init() otomatis satu kali.
        init() {
            const url = this.$el.dataset.src;
            akar = this.$el;
            if (!url) {
                console.error('Invalid PDF URL:', url);
                this.fail(LOAD_ERROR);
                return;
            }

            // Pintasan Ctrl+S / Ctrl+P diblok hanya demi kenyamanan, BUKAN proteksi berkas.
            keyHandler = (e) => {
                if ((e.ctrlKey || e.metaKey) && (e.key === 'p' || e.key === 's')) {
                    e.preventDefault();
                }
            };
            document.addEventListener('keydown', keyHandler);

            this.pasangHandTool();
            this.pasangBar();
            this.load(url);
        },

        destroy() {
            destroyed = true;
            clearTimeout(resizeTimer);
            resizeObserver?.disconnect();
            pengamatBar?.disconnect();
            if (keyHandler) document.removeEventListener('keydown', keyHandler);
            if (resizeBarHandler) window.removeEventListener('resize', resizeBarHandler);
            if (mqSentuh && mqSentuhHandler) mqSentuh.removeEventListener('change', mqSentuhHandler);
            renderTask?.cancel();
            loadingTask?.destroy();
            pdfDocument = null;
        },

        fail(message) {
            this.error = message;
            this.loading = false;
        },

        async load(url) {
            try {
                // Muat via url (bukan fetch -> ArrayBuffer) agar PDF.js memakai Range request
                // dan halaman pertama tampil sebelum seluruh berkas selesai diunduh.
                loadingTask = pdfjsLib.getDocument({ url: url, isEvalSupported: false });
                const pdf = await loadingTask.promise;
                if (destroyed) return;

                pdfDocument = pdf;
                this.totalPages = pdf.numPages;
                lastWidth = Math.round(this.$refs.container.clientWidth);
                this.observeResize();
                await this.renderPage(1);
            } catch (error) {
                if (destroyed) return;
                console.error('Error loading PDF:', url, error);
                this.fail(LOAD_ERROR);
            }
        },

        // Render ulang saat lebar kontainer berubah (rotasi HP, ubah ukuran jendela).
        observeResize() {
            if (!('ResizeObserver' in window)) return;
            resizeObserver = new ResizeObserver(() => {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(() => {
                    if (destroyed || !pdfDocument) return;
                    const width = Math.round(this.$refs.container.clientWidth);
                    if (width === 0 || width === lastWidth) return;
                    lastWidth = width;
                    this.renderPage(this.currentPage);
                }, 150);
            });
            resizeObserver.observe(this.$refs.container);
        },

        // Lebar kanvas yang tersedia = lebar isi kontainer (tanpa padding). Padding dibaca dari gaya terhitung: 32px di desktop (p-4), 16px di HP (p-2).
        lebarTersedia(container) {
            const cs = getComputedStyle(container);
            const pad = (parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.paddingRight) || 0);
            return Math.max(container.clientWidth - pad, 200);
        },

        async renderPage(num) {
            if (!pdfDocument) return;
            const seq = ++renderSeq;
            this.loading = true;

            try {
                // Klik zoom/halaman cepat: batalkan render lama sebelum memakai canvas yang sama.
                const previous = renderTask;
                renderTask = null;
                if (previous) {
                    previous.cancel();
                    try { await previous.promise; } catch (e) { /* dibatalkan */ }
                }
                if (seq !== renderSeq) return;

                const page = await pdfDocument.getPage(num);
                if (seq !== renderSeq) return;

                const canvas = this.$refs.canvas;
                const container = this.$refs.container;

                // Ukuran CSS: pas lebar kontainer x zoom. Ukuran bitmap: ukuran CSS x devicePixelRatio,
                // supaya tidak diperbesar oleh browser (penyebab utama tulisan buram di layar 2x/3x).
                const avail = this.lebarTersedia(container);
                const base = page.getViewport({ scale: 1 });
                const cssScale = (avail / base.width) * this.zoom;
                const cssW = base.width * cssScale;
                const cssH = base.height * cssScale;

                let out = Math.min(window.devicePixelRatio || 1, 3);
                if (cssW * cssH * out * out > MAX_PIXELS) {
                    out = Math.sqrt(MAX_PIXELS / (cssW * cssH));
                }

                // Simpan posisi gulir relatif agar zoom/rotasi pada halaman yang sama tidak melompat ke atas.
                const samePage = renderedPage === num;
                const ratioX = container.scrollWidth ? container.scrollLeft / container.scrollWidth : 0;
                const ratioY = container.scrollHeight ? container.scrollTop / container.scrollHeight : 0;

                const viewport = page.getViewport({ scale: cssScale * out });
                canvas.width = Math.floor(viewport.width);
                canvas.height = Math.floor(viewport.height);
                canvas.style.width = Math.floor(cssW) + 'px';
                canvas.style.height = Math.floor(cssH) + 'px';

                const task = page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport });
                renderTask = task;
                await task.promise;
                if (seq !== renderSeq) return;

                renderedPage = num;
                this.loading = false;
                if (samePage) {
                    container.scrollLeft = ratioX * container.scrollWidth;
                    container.scrollTop = ratioY * container.scrollHeight;
                } else {
                    container.scrollLeft = 0;
                    container.scrollTop = 0;
                }
            } catch (error) {
                if (error && error.name === 'RenderingCancelledException') return;
                if (destroyed) return;
                console.error('Error rendering PDF page:', error);
                this.fail(LOAD_ERROR);
            }
        },

        // ------------------------------------------------------------------------------------------------ Hand Tool, bar kontrol
        // Hand Tool tidak ada di layar sentuh utama (pointer: coarse; disembunyikan di Blade): geser jari sudah menggantikannya. Bila pointer berubah
        // menjadi kasar saat alat itu aktif (mis. tablet dilepas dari mouse), matikan: keadaan aktif tidak boleh tersangkut tanpa tombolnya.
        pasangHandTool() {
            mqSentuh = window.matchMedia('(pointer: coarse)');
            mqSentuhHandler = () => {
                if (mqSentuh.matches) {
                    this.isHandToolActive = false;
                    this.isDragging = false;
                }
            };
            mqSentuh.addEventListener('change', mqSentuhHandler);
            mqSentuhHandler();
        },

        // Bar kontrol PDF menempel di bawah layar DI ATAS bar navigasi pelajaran (L-16a, juga menempel). Tingginya diukur (bukan ditebak): bergantung
        // pada safe-area, isi bar, dan HP miring (di sana bar pelajaran tidak menempel, jadi 0).
        pasangBar() {
            const ukur = () => this.ukurBawah();
            const bar = document.querySelector('[data-bar-pelajaran]');
            if (bar && 'ResizeObserver' in window) {
                pengamatBar = new ResizeObserver(ukur);
                pengamatBar.observe(bar);
            }
            resizeBarHandler = ukur;
            window.addEventListener('resize', resizeBarHandler);
            ukur();
        },

        ukurBawah() {
            let px = 0;
            const bar = document.querySelector('[data-bar-pelajaran]');
            if (bar && layarKecil() && getComputedStyle(bar).position === 'sticky') px = Math.round(bar.getBoundingClientRect().height);
            akar?.style.setProperty('--pdf-bawah', px + 'px');
        },

        // ------------------------------------------------------------------------------------------------ halaman
        nextPage() {
            if (this.currentPage < this.totalPages) {
                this.currentPage++;
                this.renderPage(this.currentPage);
            }
        },

        previousPage() {
            if (this.currentPage > 1) {
                this.currentPage--;
                this.renderPage(this.currentPage);
            }
        },

        zoomIn() {
            const next = ZOOM_STEPS.find((z) => z > this.zoom + 1e-6);
            if (next) {
                this.zoom = next;
                this.renderPage(this.currentPage);
            }
        },

        zoomOut() {
            const previous = [...ZOOM_STEPS].reverse().find((z) => z < this.zoom - 1e-6);
            if (previous) {
                this.zoom = previous;
                this.renderPage(this.currentPage);
            }
        }
    }
}

// Modul ES berjalan SETELAH atau SEBELUM Alpine/Livewire siap, tergantung kecepatan jaringan. Daftarkan di dua jalur:
// langsung bila Alpine sudah ada, dan lewat 'alpine:init' bila belum. Tanpa ini x-data="pdfViewer()" gagal
// dengan "pdfViewer is not defined" pada koneksi lambat.
let registered = false;
const register = () => {
    if (registered || !window.Alpine) return;
    registered = true;
    window.Alpine.data('pdfViewer', pdfViewer);
};

document.addEventListener('alpine:init', register);
register();
