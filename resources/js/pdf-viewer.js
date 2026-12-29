// Viewer PDF kelas (Paket C4/C5). PDF.js dibundel Vite (tanpa CDN) dan hanya dimuat pada halaman lesson dokumen.
// Memakai build `legacy` agar HP Android/iOS lama tetap didukung.
// L-16b (4.1): viewer nyaman di HP. Di bawah lg tidak ada kotak 85vh: halaman web yang bergulir, dan bar kontrol menempel di bawah
// DI ATAS bar navigasi pelajaran (L-16a) sehingga selalu terlihat dan terjangkau. Hand Tool tidak dipakai di layar sentuh; geser kiri/kanan
// mengganti halaman, cubit dan ketuk dua kali memperbesar dokumen (Pointer Events), dan setelah pindah halaman tampilan kembali ke atas dokumen.
// Tombol "Layar penuh" memakai lapisan fixed inset-0 (BUKAN Fullscreen API: iPhone tidak mendukungnya untuk elemen selain video) dan tombol kembali
// Android menutup lapisan itu lewat history.pushState/popstate, bukan keluar dari kelas.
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
    let cabutSentuh = null;       // pencabut pendengar perubahan (pointer: coarse)
    const pointers = new Map();   // pointerId -> { x0, y0, x, y, t0 } (hanya sentuh dan pena; mouse tetap memakai Hand Tool)
    let gestur = null;            // null | { jenis: 'satu' } | { jenis: 'cubit', ... } | { jenis: 'selesai' }
    let ketukTerakhir = null;
    let dibersihkan = [];         // fungsi pencabut pendengar yang dipasang pasangGestur()
    let popHandler = null;
    let timerPetunjuk = null;
    let tokenRiwayat = null;      // penanda entri riwayat milik pembukaan lapisan INI (entri basi sesudah muat ulang tidak boleh dianggap milik kita)
    let sedangMenutup = false;    // history.back() sudah dipanggil tetapi popstate-nya belum tiba (asinkron): panggilan tutup berikutnya TIDAK boleh mundur lagi
    let timerTutup = null;        // cadangan bila popstate tidak pernah tiba (riwayat dibersihkan peramban): tutup langsung

    const ZOOM_STEPS = [0.75, 1, 1.25, 1.5, 2, 3];
    const MAX_PIXELS = 16000000; // batas aman canvas di HP (Safari iOS ketat)
    // Rapi-rapi K5: layar sentuh (HP RAM kecil) dijepit LEBIH ketat: 9 juta piksel x 4 byte = 36 MB per kanvas (turun dari 64 MB pada 16 juta).
    // Pada HP 360-412 px (DPR 2,6-3) hanya zoom 300% yang terjepit (~15 juta menjadi 9 juta piksel, ketajaman 78%); zoom sampai 200% dan desktop
    // tidak berubah. Batas desktop di atas TIDAK diubah.
    const MAX_PIXELS_SENTUH = 9000000;
    const LOAD_ERROR = 'Dokumen tidak dapat dimuat. Muat ulang halaman atau hubungi admin.';

    // Ambang gestur (L-16b). Diukur di Chromium emulasi sentuh; nilai akhir di perangkat nyata: unverified.
    const GESER_MIN = 60;         // px mendatar minimum untuk ganti halaman
    const GESER_DOMINAN = 1.5;    // |dx| harus > 1,5 x |dy|: gulir vertikal yang miring sedikit tidak boleh dianggap geser
    const KETUK_JARAK = 12;       // px: gerakan lebih kecil dari ini = ketukan, bukan geser
    const KETUK_WAKTU = 300;      // ms: sentuhan lebih lama dari ini bukan ketukan
    const KETUK_JEDA = 350;       // ms antara dua ketukan
    const KETUK_ANTAR = 40;       // px jarak antara dua ketukan

    // Sama dengan batas lg Tailwind (1024px): di bawahnya yang bergulir adalah HALAMAN web, bukan kontainer viewer.
    const layarKecil = () => window.matchMedia('(max-width: 1023.98px)').matches;

    // Layar sentuh = pointer utama kasar: SAMA dengan deteksi Hand Tool (pasangHandTool, L-16b), bukan any-pointer (laptop layar sentuh yang
    // dipakai dengan mouse tidak perlu dijepit). Dibaca tiap render: tablet yang dicolok atau dilepas mouse-nya berubah tanpa memuat ulang.
    const layarSentuh = () => window.matchMedia('(pointer: coarse)').matches;

    // html memakai scroll-behavior: smooth (app.css): gulir terprogram dari viewer harus instan, kalau tidak titik jangkar zoom "melayang" dan
    // pengukuran sesudah render salah. `instant` tidak dikenal peramban lama (melempar TypeError): cadangannya gulir biasa.
    const gulirInstan = (dy) => {
        try { window.scrollBy({ top: dy, left: 0, behavior: 'instant' }); } catch (e) { window.scrollBy(0, dy); }
    };
    // Safari <= 13 belum punya MediaQueryList.addEventListener (hanya addListener): tanpa ini init() melempar galat dan viewer tidak pernah memuat PDF.
    const pantauMedia = (mq, fn) => {
        if (mq.addEventListener) { mq.addEventListener('change', fn); return () => mq.removeEventListener('change', fn); }
        if (mq.addListener) { mq.addListener(fn); return () => mq.removeListener(fn); }
        return () => {};
    };
    const langkahTerdekat = (z) => ZOOM_STEPS.reduce((a, b) => (Math.abs(Math.log(b / z)) < Math.abs(Math.log(a / z)) ? b : a));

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
        meluap: false, // dokumen lebih lebar daripada kontainer (zoom > pas lebar): geser menggerakkan dokumen, bukan mengganti halaman
        layarPenuh: false,
        tinggiAsal: 0, // tinggi akar sebelum lapisan menjadi fixed: dijaga supaya halaman di belakang tidak melompat
        petunjuk: false,
        pernahTampil: false, // render pertama selesai: tempat yang dipesan CSS (.pdf-menunggu) dilepas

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
            this.pasangGestur();
            this.pasangBar();
            this.load(url);
        },

        destroy() {
            destroyed = true;
            clearTimeout(resizeTimer);
            clearTimeout(timerPetunjuk);
            clearTimeout(timerTutup);
            resizeObserver?.disconnect();
            pengamatBar?.disconnect();
            if (keyHandler) document.removeEventListener('keydown', keyHandler);
            if (resizeBarHandler) window.removeEventListener('resize', resizeBarHandler);
            if (popHandler) window.removeEventListener('popstate', popHandler);
            cabutSentuh?.();
            dibersihkan.forEach((f) => f());
            dibersihkan = [];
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

        // opsi.jangkar = { fx, fy, sx, sy }: titik dokumen (pecahan fx, fy dari kanvas) yang harus tetap di posisi layar (sx, sy) sesudah ukuran berubah.
        async renderPage(num, opsi = {}) {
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
                // Rapi-rapi K5: penjepit kedua khusus layar sentuh (sesudah penjepit desktop, jadi yang lebih ketat yang berlaku).
                if (layarSentuh() && cssW * cssH * out * out > MAX_PIXELS_SENTUH) {
                    out = Math.sqrt(MAX_PIXELS_SENTUH / (cssW * cssH));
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

                // Zoom lewat gestur/tombol di HP menjaga titik di bawah jari (atau tengah layar) tetap di tempatnya. Tata letak sudah berubah
                // (ukuran CSS kanvas baru), jadi gulirnya dapat langsung dihitung, sebelum PDF.js selesai menggambar.
                if (opsi.jangkar) this.terapkanJangkar(opsi.jangkar);

                const task = page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport });
                renderTask = task;
                await task.promise;
                if (seq !== renderSeq) return;

                renderedPage = num;
                this.loading = false;
                this.pernahTampil = true;
                this.meluap = container.scrollWidth > container.clientWidth + 1;
                if (opsi.jangkar) {
                    // gulir sudah diatur lewat terapkanJangkar() di atas
                } else if (samePage) {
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

        // ------------------------------------------------------------------------------------------------ Hand Tool, bar kontrol, lapisan penuh
        // Hand Tool tidak ada di layar sentuh utama (pointer: coarse; disembunyikan di Blade): geser jari sudah menggantikannya. Bila pointer berubah
        // menjadi kasar saat alat itu aktif (mis. tablet dilepas dari mouse), matikan: keadaan aktif tidak boleh tersangkut tanpa tombolnya.
        pasangHandTool() {
            const mq = window.matchMedia('(pointer: coarse)');
            const matikan = () => {
                if (mq.matches) {
                    this.isHandToolActive = false;
                    this.isDragging = false;
                }
            };
            cabutSentuh = pantauMedia(mq, matikan);
            matikan();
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

            // Tombol kembali Android / gestur kembali iOS: tutup lapisan penuh, JANGAN keluar dari kelas.
            popHandler = () => {
                if (this.layarPenuh && !(history.state && history.state.pdfLayarPenuh === tokenRiwayat)) this.selesaiTutup();
            };
            window.addEventListener('popstate', popHandler);
            // Sesudah muat ulang saat lapisan terbuka, entri riwayat berpenanda masih ada: buang penandanya supaya tidak dikira milik pembukaan berikutnya.
            if (history.state && history.state.pdfLayarPenuh) {
                const { pdfLayarPenuh, ...sisa } = history.state;
                try { history.replaceState(Object.keys(sisa).length ? sisa : null, ''); } catch (e) { /* abaikan */ }
            }
            ukur();
        },

        ukurBawah() {
            let px = 0;
            const bar = document.querySelector('[data-bar-pelajaran]');
            if (bar && !this.layarPenuh && layarKecil() && getComputedStyle(bar).position === 'sticky') px = Math.round(bar.getBoundingClientRect().height);
            akar?.style.setProperty('--pdf-bawah', px + 'px');
        },

        // Lapisan penuh: elemen YANG SAMA (kanvas tidak dipindah atau dimuat ulang; wire:ignore dan objek PDF.js utuh) berganti kelas menjadi
        // fixed inset-0. Akar menahan tinggi lewat min-height, jadi halaman di belakang tidak melompat. Kunci gulir latar, fokus, dan aria-hidden
        // pada sisa halaman dipasang x-trap.noscroll.inert di Blade.
        bukaLayarPenuh() {
            if (this.layarPenuh) return;
            this.tinggiAsal = Math.round(akar.getBoundingClientRect().height);
            this.layarPenuh = true;
            this.petunjuk = true;
            clearTimeout(timerPetunjuk);
            timerPetunjuk = setTimeout(() => { this.petunjuk = false; }, 6000);
            // Penanda unik per pembukaan: entri basi (mis. sesudah muat ulang) tidak boleh dianggap milik lapisan ini.
            tokenRiwayat = String(Date.now()) + Math.random().toString(36).slice(2, 8);
            try {
                history.pushState({ ...(history.state || {}), pdfLayarPenuh: tokenRiwayat }, '');
            } catch (e) {
                tokenRiwayat = null; // peramban tanpa History API: lapisan tetap dapat ditutup dengan tombol
            }
            this.fokusKe('tombolTutup');
        },

        // Tombol tutup dan Escape: bila entri riwayat kita ada di puncak, history.back() yang menutup (lewat popstate), jadi tidak ada entri
        // riwayat sisa. Tanpa entri itu (mis. riwayat dibersihkan), tutup langsung.
        // history.back() asinkron: layarPenuh baru menjadi false di popstate. Klik dua kali atau Escape beruntun pada jeda itu sebelumnya memanggil
        // history.back() dua kali, dan yang kedua KELUAR dari kelas (terukur di Chromium). Penanda sedangMenutup menahan panggilan berikutnya.
        tutupLayarPenuh() {
            if (!this.layarPenuh || sedangMenutup) return;
            if (tokenRiwayat && history.state && history.state.pdfLayarPenuh === tokenRiwayat) {
                sedangMenutup = true;
                history.back();
                // Bila popstate tidak tiba (peramban membuang entri riwayat), lapisan tidak boleh tersangkut: tutup langsung dan izinkan tutup lagi.
                clearTimeout(timerTutup);
                timerTutup = setTimeout(() => { if (!destroyed && this.layarPenuh) this.selesaiTutup(); }, 1000);
            } else this.selesaiTutup();
        },

        selesaiTutup() {
            sedangMenutup = false;
            clearTimeout(timerTutup);
            this.layarPenuh = false;
            this.petunjuk = false;
            clearTimeout(timerPetunjuk);
            this.fokusKe('tombolLayarPenuh');
        },

        // Fokus dipindah SESUDAH Alpine selesai menampilkan tombol tujuan. x-show menampilkan elemen di requestAnimationFrame berikutnya (setTimeout bila
        // tab tersembunyi), dan focus() pada elemen yang masih display: none diam-diam diabaikan (terukur: fokus jatuh ke <body> bila tutup lewat popstate).
        // Callback yang didaftarkan SESUDAH efek x-show dijalankan sesudahnya dalam bingkai yang sama.
        fokusKe(ref) {
            this.$nextTick(() => {
                this.ukurBawah();
                const bingkai = document.visibilityState === 'visible' ? requestAnimationFrame : setTimeout;
                bingkai(() => { if (!destroyed) this.$refs[ref]?.focus({ preventScroll: true }); });
            });
        },

        // ------------------------------------------------------------------------------------------------ halaman
        nextPage() {
            if (this.currentPage < this.totalPages) {
                this.currentPage++;
                this.kembaliKeAtas();
                this.renderPage(this.currentPage);
            }
        },

        previousPage() {
            if (this.currentPage > 1) {
                this.currentPage--;
                this.kembaliKeAtas();
                this.renderPage(this.currentPage);
            }
        },

        // Setelah pindah halaman tampilan kembali ke atas dokumen. Di HP yang bergulir adalah HALAMAN WEB (bukan kontainer), jadi scrollTop
        // kontainer saja tidak cukup: bawa atas dokumen tepat di bawah header kelas yang menempel (--kelas-header: 52px di HP, 0 di layar miring).
        // Desktop tidak tersentuh: di sana yang bergulir adalah kontainer (scrollTop = 0) dan window tidak bergulir.
        kembaliKeAtas() {
            const c = this.$refs.container;
            c.scrollLeft = 0;
            c.scrollTop = 0;
            if (this.layarPenuh || !layarKecil()) return; // di lapisan penuh kontainerlah yang bergulir; halaman di belakang dikunci
            const header = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--kelas-header')) || 0;
            const atas = c.getBoundingClientRect().top;
            if (atas < header) gulirInstan(atas - header);
        },

        // ------------------------------------------------------------------------------------------------ zoom
        zoomIn() {
            const next = ZOOM_STEPS.find((z) => z > this.zoom + 1e-6);
            if (next) this.aturZoom(next, this.jangkarTombol());
        },

        zoomOut() {
            const previous = [...ZOOM_STEPS].reverse().find((z) => z < this.zoom - 1e-6);
            if (previous) this.aturZoom(previous, this.jangkarTombol());
        },

        aturZoom(nilai, jangkar = null) {
            this.zoom = nilai;
            this.renderPage(this.currentPage, jangkar ? { jangkar } : {});
        },

        // Tombol +/-: di desktop dan di lapisan penuh kontainerlah yang bergulir (aturan lama: rasio gulir tetap, tanpa jangkar). Di HP halaman yang bergulir,
        // jadi titik tengah bagian dokumen yang terlihat dijaga.
        jangkarTombol() {
            if (this.layarPenuh || !layarKecil()) return null;
            const c = this.$refs.container.getBoundingClientRect();
            const header = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--kelas-header')) || 0;
            const atas = Math.max(c.top, header);
            const bawah = Math.min(c.bottom, window.innerHeight);
            return this.jangkarDari(c.left + c.width / 2, bawah > atas ? (atas + bawah) / 2 : c.top);
        },

        jangkarDari(sx, sy) {
            const r = this.$refs.canvas.getBoundingClientRect();
            return { fx: r.width ? (sx - r.left) / r.width : 0.5, fy: r.height ? (sy - r.top) / r.height : 0, sx, sy };
        },

        terapkanJangkar(j) {
            const canvas = this.$refs.canvas;
            const container = this.$refs.container;
            const r = canvas.getBoundingClientRect();
            const dx = r.left + j.fx * r.width - j.sx;
            const dy = r.top + j.fy * r.height - j.sy;
            container.scrollLeft += dx;
            if (container.scrollHeight > container.clientHeight + 1) container.scrollTop += dy; // kontainer yang bergulir (desktop, lapisan penuh)
            else if (!this.layarPenuh) gulirInstan(dy);                                         // HP: halaman web yang bergulir (dikunci di lapisan penuh)
        },

        // ------------------------------------------------------------------------------------------------ gestur
        // touch-action: pan-y di zoom pas lebar (gulir vertikal bebas; geser mendatar sampai ke kita), pan-x pan-y bila dokumen lebih lebar
        // (geser menggerakkan dokumen secara native dan tidak pernah mengganti halaman). Diukur di Chromium (CDP): pan-y membiarkan geser mendatar
        // utuh (down + move + up) dan gulir vertikal tetap milik peramban (pointercancel); `auto` dan `pan-x pan-y` membuat geser mendatar di-cancel
        // peramban; `none` mengunci gulir halaman (dilarang). Pinch-zoom peramban tidak diizinkan di wilayah ini, tetapi tetap bekerja di luar
        // viewer (zoom halaman oleh pengguna tidak dikunci).
        pasangGestur() {
            const self = this;
            const container = this.$refs.container;

            const daftar = (target, jenis, fn, opsi) => {
                target.addEventListener(jenis, fn, opsi);
                dibersihkan.push(() => target.removeEventListener(jenis, fn, opsi));
            };

            daftar(container, 'pointerdown', (e) => {
                if (e.pointerType === 'mouse') return; // mouse = Hand Tool (handler mouse di Blade), tidak berubah
                // Pointer utama = jari pertama tanpa jari lain yang aktif. Sisa pointer yang tidak pernah mengirim up/cancel (mis. layar dikunci atau tab
                // dialihkan di tengah gestur) dibuang di sini; kalau tidak, jari berikutnya dikira jari kedua dan memulai cubit.
                if (e.isPrimary) self.resetGestur();
                pointers.set(e.pointerId, { x0: e.clientX, y0: e.clientY, x: e.clientX, y: e.clientY, t0: performance.now() });
                if (pointers.size === 1) gestur = { jenis: 'satu' };
                else if (pointers.size === 2 && gestur?.jenis !== 'cubit') self.mulaiCubit();
            }, { passive: true });

            daftar(container, 'pointermove', (e) => {
                const p = pointers.get(e.pointerId);
                if (!p) return;
                p.x = e.clientX;
                p.y = e.clientY;
                if (gestur?.jenis === 'cubit' && pointers.size >= 2) self.gerakCubit();
            }, { passive: true });

            const akhiri = (e) => {
                const p = pointers.get(e.pointerId);
                if (!p) return;
                p.x = e.clientX;
                p.y = e.clientY;
                pointers.delete(e.pointerId);
                if (gestur?.jenis === 'cubit') {
                    if (pointers.size < 2) self.selesaiCubit();
                } else if (gestur?.jenis === 'satu' && pointers.size === 0 && e.type === 'pointerup') {
                    self.selesaiSatuJari(p, e);
                }
                if (pointers.size === 0) gestur = null;
                else if (gestur?.jenis === 'satu') gestur = { jenis: 'selesai' };
            };
            daftar(container, 'pointerup', akhiri, { passive: true });
            daftar(container, 'pointercancel', akhiri, { passive: true });

            // Safari iOS: cubit di dalam viewer juga dikirim sebagai gestur WebKit (bukan hanya Pointer Events). Cegah zoom halaman di dalam viewer saja.
            daftar(container, 'gesturestart', (e) => e.preventDefault(), { passive: false });
        },

        resetGestur() {
            pointers.clear();
            gestur = null;
            const canvas = this.$refs.canvas;
            canvas.style.transform = '';
            canvas.style.transformOrigin = '';
            canvas.style.willChange = '';
        },

        mulaiCubit() {
            const [a, b] = [...pointers.values()];
            const canvas = this.$refs.canvas;
            const r = canvas.getBoundingClientRect();
            const tx = (a.x + b.x) / 2;
            const ty = (a.y + b.y) / 2;
            gestur = { jenis: 'cubit', d0: Math.hypot(a.x - b.x, a.y - b.y) || 1, z0: this.zoom, s: 1, tx0: tx, ty0: ty, tx, ty, fx: r.width ? (tx - r.left) / r.width : 0.5, fy: r.height ? (ty - r.top) / r.height : 0 };
            canvas.style.transformOrigin = `${tx - r.left}px ${ty - r.top}px`;
            canvas.style.willChange = 'transform';
        },

        // Selama cubit hanya transform CSS (mulus, tanpa render ulang); render tajam SEKALI saat jari diangkat, dibulatkan ke ZOOM_STEPS.
        gerakCubit() {
            const [a, b] = [...pointers.values()];
            const g = gestur;
            g.tx = (a.x + b.x) / 2;
            g.ty = (a.y + b.y) / 2;
            const s = Math.hypot(a.x - b.x, a.y - b.y) / g.d0;
            g.s = Math.min(Math.max(s, (ZOOM_STEPS[0] * 0.9) / g.z0), (ZOOM_STEPS[ZOOM_STEPS.length - 1] * 1.1) / g.z0);
            this.$refs.canvas.style.transform = `translate(${g.tx - g.tx0}px, ${g.ty - g.ty0}px) scale(${g.s})`;
        },

        selesaiCubit() {
            const g = gestur;
            const canvas = this.$refs.canvas;
            canvas.style.transform = '';
            canvas.style.transformOrigin = '';
            canvas.style.willChange = '';
            const target = langkahTerdekat(g.z0 * g.s);
            gestur = { jenis: 'selesai' };
            if (Math.abs(target - this.zoom) > 1e-6) {
                // titik kanvas di bawah jari (fx, fy dihitung dari kanvas SEBELUM cubit) dibawa ke posisi layar tengah kedua jari sekarang
                this.aturZoom(target, { fx: g.fx, fy: g.fy, sx: g.tx, sy: g.ty });
            }
        },

        selesaiSatuJari(p, e) {
            const dx = e.clientX - p.x0;
            const dy = e.clientY - p.y0;
            const dt = performance.now() - p.t0;
            const container = this.$refs.container;
            const meluap = container.scrollWidth > container.clientWidth + 1;

            // Geser mendatar: hanya bila dokumen pas lebar (tidak ada yang bisa digeser). Di atas 100% geser menggerakkan dokumen secara native.
            if (!meluap && Math.abs(dx) >= GESER_MIN && Math.abs(dx) > GESER_DOMINAN * Math.abs(dy)) {
                ketukTerakhir = null;
                if (dx < 0) this.nextPage(); else this.previousPage();
                return;
            }

            // Ketuk dua kali: 100% <-> 200% (zoom di bawah atau sama dengan 100% menjadi 200%, selain itu kembali 100%).
            if (Math.hypot(dx, dy) <= KETUK_JARAK && dt <= KETUK_WAKTU) {
                const sekarang = performance.now();
                if (ketukTerakhir && sekarang - ketukTerakhir.t <= KETUK_JEDA && Math.hypot(e.clientX - ketukTerakhir.x, e.clientY - ketukTerakhir.y) <= KETUK_ANTAR) {
                    ketukTerakhir = null;
                    this.aturZoom(this.zoom <= 1 ? 2 : 1, this.jangkarDari(e.clientX, e.clientY));
                } else {
                    ketukTerakhir = { t: sekarang, x: e.clientX, y: e.clientY };
                }
            }
        },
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
