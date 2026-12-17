// Paket E (E2): persetujuan cookie + Meta Pixel (browser). Pixel BARU dimuat setelah "Setuju"; sebelum itu dan bila
// "Tolak", tidak ada skrip atau permintaan ke Meta. `Purchase` TIDAK PERNAH dikirim dari browser (hanya server, CAPI).

const raw = document.getElementById('tracking-config');
const cfg = raw ? JSON.parse(raw.textContent || 'null') : null;

// Audit E2-1: tombol bertanda [data-track] memancarkan 'program:track'. Dulu pengubah klik ini ada di program-page.js yang hanya
// dimuat di halaman program, jadi tombol di layar data/pembayaran tidak pernah menghasilkan event. Sekarang di sini (dimuat di
// semua halaman yang memuat banner persetujuan), satu-satunya tempat, supaya tidak ada event ganda.
document.addEventListener('click', (event) => {
    const el = event.target.closest?.('[data-track]');
    if (!el) return;

    window.dispatchEvent(new CustomEvent('program:track', {
        detail: { event: el.getAttribute('data-track'), source: el.getAttribute('data-track-source') || null },
    }));
});

// Audit E2-2: banner persetujuan duduk DI ATAS bar tombol utama yang menempel di bawah layar (bar beli program, tombol
// "Lanjut ke Pembayaran", tombol "Bayar"). Tinggi bar diukur dari elemen [data-sticky-cta] di SEMUA halaman, bukan hanya
// halaman program, dan disalurkan ke CSS lewat --buy-bar-offset (lihat .consent-banner di app.css).
const syncStickyOffset = () => {
    let offset = 0;
    document.querySelectorAll('[data-sticky-cta]').forEach((el) => {
        if (el.getAttribute('data-visible') === 'false') return;
        const style = getComputedStyle(el);
        if (style.position !== 'fixed' || style.display === 'none' || style.visibility === 'hidden') return;
        offset = Math.max(offset, el.offsetHeight + (parseFloat(style.bottom) || 0));
    });
    document.documentElement.style.setProperty('--buy-bar-offset', offset > 0 ? `${Math.round(offset)}px` : '0px');
};
syncStickyOffset();
window.addEventListener('resize', syncStickyOffset);
window.addEventListener('orientationchange', syncStickyOffset);
window.addEventListener('load', syncStickyOffset);
if ('MutationObserver' in window) {
    const observer = new MutationObserver(syncStickyOffset);
    document.querySelectorAll('[data-sticky-cta]').forEach((el) => observer.observe(el, { attributes: true, attributeFilter: ['data-visible', 'class', 'style', 'hidden'] }));
}
if ('ResizeObserver' in window) {
    const ro = new ResizeObserver(syncStickyOffset);
    document.querySelectorAll('[data-sticky-cta]').forEach((el) => ro.observe(el));
}

if (cfg && cfg.meta && cfg.meta.pixelId) {
    const COOKIE = cfg.consent.cookie;
    const readConsent = () => (document.cookie.split('; ').find((c) => c.startsWith(COOKIE + '=')) || '').split('=')[1] || null;
    const writeConsent = (value) => {
        const maxAge = cfg.consent.days * 86400;
        document.cookie = `${COOKIE}=${value}; max-age=${maxAge}; path=/; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
    };
    const banner = document.getElementById('consent-banner');
    let loaded = false;

    const track = (name, params = {}, eventId = null) => {
        if (!loaded || typeof window.fbq !== 'function') return;
        eventId ? window.fbq('track', name, params, { eventID: eventId }) : window.fbq('track', name, params);
    };

    const productParams = (extra = {}) => cfg.product
        ? { content_ids: cfg.product.ids, content_name: cfg.product.name, content_type: 'product', value: cfg.product.value, currency: 'IDR', ...extra }
        : extra;

    const loadPixel = () => {
        if (loaded) return;
        loaded = true;
        /* eslint-disable */
        !function (f, b, e, v, n, t, s) {
            if (f.fbq) return; n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
            if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = [];
            t = b.createElement(e); t.async = !0; t.src = v; s = b.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t, s);
        }(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
        /* eslint-enable */
        window.fbq('init', cfg.meta.pixelId);
        window.fbq('track', 'PageView');
        (cfg.events || []).forEach((e) => track(e.name, e.params));
        if (cfg.lead) track('Lead', productParams({ value: cfg.lead.value }), cfg.lead.event_id); // event_id sama dengan CAPI
    };

    const showBanner = () => { if (banner) banner.hidden = false; };
    const hideBanner = () => { if (banner) banner.hidden = true; };

    const decide = (value) => {
        writeConsent(value);
        hideBanner();
        if (value === 'granted') loadPixel();
    };

    banner?.querySelectorAll('[data-consent]').forEach((btn) => btn.addEventListener('click', () => decide(btn.getAttribute('data-consent'))));
    document.querySelectorAll('[data-consent-open]').forEach((el) => el.addEventListener('click', showBanner));

    // Tombol halaman (program-page.js) memancarkan 'program:track'; di sini dipetakan ke event Pixel.
    window.addEventListener('program:track', (event) => {
        const kind = event.detail && event.detail.event;
        if (kind === 'initiate_checkout') track('InitiateCheckout', productParams());
        else if (kind === 'contact') track('Contact');
        else if (kind === 'add_payment_info') track('AddPaymentInfo', productParams());
    });

    const current = readConsent();
    if (current === 'granted') loadPixel();
    else if (current !== 'denied') showBanner();
}
