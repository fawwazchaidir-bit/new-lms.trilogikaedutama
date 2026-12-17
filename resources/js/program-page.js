// Halaman program (Paket E, E4 + E6): tanpa Livewire/Alpine supaya halaman iklan tetap ringan.
//  1. Bar beli ponsel: muncul setelah tombol beli hero keluar layar, disembunyikan saat footer terlihat.
//  2. Modal pratinjau: iframe YouTube baru dibuat saat tombol diklik (tidak ada permintaan ke YouTube sebelumnya).
//  3. Pelacakan: tombol bertanda [data-track] memicu window.dispatchEvent(CustomEvent 'program:track'); E2/E3 yang
//     mendengarkan (Pixel/GA4). Tanpa pendengar, tidak ada yang terjadi.

function initBuyBar() {
    const bar = document.querySelector('[data-buy-bar]');
    const hero = document.querySelector('[data-buy-hero]');
    const footer = document.querySelector('[data-program-footer]');
    if (!bar || !hero || !('IntersectionObserver' in window)) return;

    let heroOut = false;
    let footerIn = false;
    const render = () => bar.setAttribute('data-visible', heroOut && !footerIn ? 'true' : 'false');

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

function initTracking() {
    document.addEventListener('click', (event) => {
        const el = event.target.closest?.('[data-track]');
        if (!el) return;

        window.dispatchEvent(new CustomEvent('program:track', {
            detail: { event: el.getAttribute('data-track'), source: el.getAttribute('data-track-source') || null },
        }));
    });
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

initBuyBar();
initPreview();
initTracking();
initCopy();
