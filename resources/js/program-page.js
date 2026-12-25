// Halaman program (Paket E, E4 + E6): tanpa Livewire/Alpine supaya halaman iklan tetap ringan.
//  1. Bar beli ponsel: muncul setelah tombol beli hero keluar layar, disembunyikan saat footer terlihat.
//  2. Modal pratinjau: iframe YouTube baru dibuat saat tombol diklik (tidak ada permintaan ke YouTube sebelumnya).
//  3. Pelacakan: pengubah klik [data-track] -> CustomEvent 'program:track' dan offset banner persetujuan kini ada di
//     resources/js/tracking.js (audit E2-1/E2-2), supaya berlaku di semua halaman, bukan hanya halaman program.

function initBuyBar() {
    const bar = document.querySelector('[data-buy-bar]');
    const hero = document.querySelector('[data-buy-hero]');
    const footer = document.querySelector('[data-program-footer]');
    if (!bar || !hero || !('IntersectionObserver' in window)) return;

    let heroOut = false;
    let footerIn = false;
    const render = () => {
        const visible = heroOut && !footerIn;
        // tracking.js memantau atribut ini dan menaikkan banner persetujuan di atas bar saat terlihat.
        bar.setAttribute('data-visible', visible ? 'true' : 'false');
    };

    new IntersectionObserver(([entry]) => {
        // "Keluar layar" = sudah digulir lewat (bukan masih di bawah layar saat halaman baru dibuka).
        heroOut = !entry.isIntersecting && entry.boundingClientRect.top < 0;
        render();
    }).observe(hero);

    if (footer) {
        new IntersectionObserver(([entry]) => {
            footerIn = entry.isIntersecting;
            render();
        }).observe(footer);
    }
}

function initPreview() {
    const trigger = document.querySelector('[data-preview-open]');
    const dialog = document.querySelector('[data-preview-dialog]');
    if (!trigger || !dialog || typeof dialog.showModal !== 'function') return;

    const stage = dialog.querySelector('[data-preview-stage]');

    const close = () => {
        stage.replaceChildren(); // buang iframe: video berhenti dan koneksi ditutup
        if (dialog.open) dialog.close();
    };

    trigger.addEventListener('click', () => {
        const id = trigger.getAttribute('data-video-id');
        if (!id || !/^[A-Za-z0-9_-]{11}$/.test(id)) return;

        const frame = document.createElement('iframe');
        frame.src = `https://www.youtube-nocookie.com/embed/${id}?autoplay=1&rel=0&playsinline=1`;
        frame.title = 'Pratinjau kelas';
        frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        frame.allowFullscreen = true;
        frame.className = 'absolute inset-0 w-full h-full';
        stage.replaceChildren(frame);
        dialog.showModal();
    });

    dialog.querySelector('[data-preview-close]')?.addEventListener('click', close);
    dialog.addEventListener('close', () => stage.replaceChildren());
    // Klik di luar kotak (pada latar gelap) menutup.
    dialog.addEventListener('click', (event) => { if (event.target === dialog) close(); });
}

function initCopy() {
    document.addEventListener('click', async (event) => {
        const button = event.target.closest?.('[data-copy]');
        if (!button) return;

        const code = button.getAttribute('data-copy');
        const original = button.textContent;
        try {
            await navigator.clipboard.writeText(code);
            button.textContent = 'Tersalin';
        } catch (e) {
            // Peramban tanpa izin papan klip: pilih teks kode agar bisa disalin manual.
            const target = button.parentElement?.querySelector('[data-promo-code]');
            if (target) { const range = document.createRange(); range.selectNodeContents(target); const sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(range); }
            button.textContent = 'Pilih & salin';
        }
        setTimeout(() => { button.textContent = original; }, 1800);
    });
}

function initDeadlines() {
    const deadlines = [...document.querySelectorAll('[data-countdown-until]')];
    if (deadlines.length === 0) return;

    const format = new Intl.NumberFormat('id-ID', { minimumIntegerDigits: 2 });
    const update = () => {
        const now = Date.now();

        for (const deadline of deadlines) {
            const seconds = Math.ceil((Number(deadline.dataset.countdownUntil) - now) / 1000);
            if (seconds <= 0) {
                deadline.remove();
                continue;
            }

            const days = Math.floor(seconds / 86400);
            const hours = format.format(Math.floor(seconds / 3600) % 24);
            const minutes = format.format(Math.floor(seconds / 60) % 60);
            const time = format.format(seconds % 60);
            const countdown = deadline.querySelector('[data-countdown-value]');
            countdown.textContent = `${days ? `${days} hari ` : ''}${hours}:${minutes}:${time}`;
        }

        return deadlines.some(deadline => deadline.isConnected);
    };

    if (!update()) return;

    const timer = setInterval(() => {
        if (!update()) clearInterval(timer);
    }, 1000);
}

initDeadlines();
initBuyBar();
initPreview();
initCopy();
