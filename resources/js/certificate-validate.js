// Pratinjau PDF sertifikat pada halaman validasi (L-16c). PDF.js dibundel Vite (bukan CDN) dan dimuat MALAS: entri ini kecil,
// pustaka besarnya baru diunduh saat blok pratinjau benar-benar muncul (hasil pencarian UUID/QR). Verifikator memakai HP lewat QR.
// Objek PDF.js disimpan di closure, BUKAN di state Alpine (Proxy Alpine merusak private member PDF.js), seperti pdf-viewer.js.

const MAX_PIXELS = 16000000; // batas aman canvas di HP (iOS: ±16,7 juta piksel per canvas)
const MAX_DPR = 3;
const LOAD_ERROR = 'Pratinjau sertifikat tidak dapat dimuat. Periksa koneksi lalu coba lagi.';

let libPromise = null;
function loadPdfjs() {
    // Impor dinamis: Vite memisah pustaka ke chunk yang DIBAGI dengan pdf-viewer.js (modul yang sama, tidak digandakan).
    libPromise ??= Promise.all([
        import('pdfjs-dist/legacy/build/pdf.mjs'),
        import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url'),
    ]).then(([lib, worker]) => {
        lib.GlobalWorkerOptions.workerSrc = worker.default;
        return lib;
    }).catch((e) => { libPromise = null; throw e; });
    return libPromise;
}

function certificatePdf() {
    let loadingTask = null;
    let renderTask = null;
    let pdfPage = null;
    let seq = 0;
    let destroyed = false;
    let observer = null;
    let timer = null;
    let lastWidth = 0;
    // Elemen akar x-data, diambil SEKALI di init(). `this.$el` TIDAK dapat dipakai di tempat lain: di dalam metode yang dipanggil dari
    // handler anak (mis. @click="retry()" pada tombol) `$el` menunjuk tombol itu, bukan akarnya (url PDF hilang, lebar salah).
    let root = null;

    return {
        loading: true,
        error: null,

        init() {
            root = this.$el;
            this.load();
            if ('ResizeObserver' in window) {
                observer = new ResizeObserver(() => {
                    clearTimeout(timer);
                    timer = setTimeout(() => {
                        const w = Math.round(root.clientWidth);
                        if (destroyed || !pdfPage || w === 0 || w === lastWidth) return;
                        this.draw();
                    }, 150);
                });
                observer.observe(root);
            }
        },

        destroy() {
            destroyed = true;
            clearTimeout(timer);
            observer?.disconnect();
            renderTask?.cancel();
            loadingTask?.destroy();
            pdfPage = null;
        },

        retry() {
            this.error = null;
            this.loading = true;
            this.load();
        },

        async load() {
            try {
                const lib = await loadPdfjs();
                if (destroyed) return;
                loadingTask?.destroy();
                loadingTask = lib.getDocument({ url: root.dataset.src, isEvalSupported: false });
                const pdf = await loadingTask.promise;
                pdfPage = await pdf.getPage(1);
                if (destroyed) return;
                await this.draw();
            } catch (e) {
                if (destroyed) return;
                console.error('PDF sertifikat gagal dimuat:', e);
                this.error = LOAD_ERROR;
                this.loading = false;
            }
        },

        async draw() {
            const mySeq = ++seq;
            try {
                renderTask?.cancel();
                const canvas = this.$refs.canvas;
                const base = pdfPage.getViewport({ scale: 1 });
                lastWidth = Math.round(root.clientWidth);
                const avail = Math.max(root.clientWidth - 48, 120); // p-6 kiri-kanan
                const cssW = Math.min(avail, base.width * 2);
                const cssH = cssW * base.height / base.width;
                // Bitmap = ukuran CSS x devicePixelRatio (tidak lagi diperbesar browser = tidak buram di layar 2x/3x), dibatasi area canvas.
                let out = Math.min(window.devicePixelRatio || 1, MAX_DPR);
                if (cssW * cssH * out * out > MAX_PIXELS) out = Math.sqrt(MAX_PIXELS / (cssW * cssH));
                const viewport = pdfPage.getViewport({ scale: (cssW / base.width) * out });
                canvas.width = Math.floor(viewport.width);
                canvas.height = Math.floor(viewport.height);
                canvas.style.width = Math.floor(cssW) + 'px';
                canvas.style.height = Math.floor(cssH) + 'px';
                renderTask = pdfPage.render({ canvasContext: canvas.getContext('2d'), viewport });
                await renderTask.promise;
                if (mySeq === seq) this.loading = false;
            } catch (e) {
                if (e?.name === 'RenderingCancelledException' || destroyed) return;
                console.error('PDF sertifikat gagal dirender:', e);
                this.error = LOAD_ERROR;
                this.loading = false;
            }
        },
    };
}

// Modul ES bisa berjalan sebelum atau sesudah Alpine/Livewire siap: daftarkan di dua jalur (pola yang sama dengan pdf-viewer.js).
let registered = false;
const register = () => {
    if (registered || !window.Alpine) return;
    registered = true;
    window.Alpine.data('certificatePdf', certificatePdf);
};
document.addEventListener('alpine:init', register);
register();
