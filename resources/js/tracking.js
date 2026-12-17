// Paket E (E2 + E3): persetujuan cookie, Meta Pixel, dan Google Tag (GA4 + Google Ads) di browser.
// Semua skrip pihak ketiga BARU dimuat setelah "Setuju"; sebelum itu dan bila "Tolak", tidak ada skrip atau permintaan ke
// Meta/Google. Pembelian TIDAK PERNAH dikirim dari browser: hanya dari server (Meta CAPI dan GA4 Measurement Protocol).

const raw = document.getElementById('tracking-config');
const cfg = raw ? JSON.parse(raw.textContent || 'null') : null;
const metaId = cfg && cfg.meta ? cfg.meta.pixelId : '';
const ga4Id = cfg && cfg.google ? cfg.google.ga4Id : '';
const adsId = cfg && cfg.google ? cfg.google.adsId : '';

if (cfg && (metaId || ga4Id || adsId)) {
    const COOKIE = cfg.consent.cookie;
    const readConsent = () => (document.cookie.split('; ').find((c) => c.startsWith(COOKIE + '=')) || '').split('=')[1] || null;
    const writeConsent = (value) => {
        const maxAge = cfg.consent.days * 86400;
        document.cookie = `${COOKIE}=${value}; max-age=${maxAge}; path=/; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
    };
    const banner = document.getElementById('consent-banner');
    let metaLoaded = false;
    let googleLoaded = false;

    const productParams = (extra = {}) => cfg.product
        ? { content_ids: cfg.product.ids, content_name: cfg.product.name, content_type: 'product', value: cfg.product.value, currency: 'IDR', ...extra }
        : extra;

    // ---------------------------------------------------------------- Meta Pixel
    const metaTrack = (name, params = {}, eventId = null) => {
        if (!metaLoaded || typeof window.fbq !== 'function') return;
        eventId ? window.fbq('track', name, params, { eventID: eventId }) : window.fbq('track', name, params);
    };

    const loadMeta = () => {
        if (!metaId || metaLoaded) return;
        metaLoaded = true;
        /* eslint-disable */
        !function (f, b, e, v, n, t, s) {
            if (f.fbq) return; n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
            if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = [];
            t = b.createElement(e); t.async = !0; t.src = v; s = b.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t, s);
        }(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
        /* eslint-enable */
        window.fbq('init', metaId);
        window.fbq('track', 'PageView');
        (cfg.events || []).forEach((e) => metaTrack(e.name, e.params));
        if (cfg.lead) metaTrack('Lead', productParams({ value: cfg.lead.value }), cfg.lead.event_id); // event_id sama dengan CAPI
    };

    // ---------------------------------------------------------------- Google Tag (GA4 + Ads)
    const items = () => (cfg.product ? [{ item_id: cfg.product.ids[0], item_name: cfg.product.name, price: cfg.product.value, quantity: 1 }] : []);
    const gtagEvent = (name, extra = {}) => {
        if (!googleLoaded || typeof window.gtag !== 'function') return;
        window.gtag('event', name, { currency: 'IDR', value: cfg.product ? cfg.product.value : 0, items: items(), ...extra });
    };

    const loadGoogle = () => {
        if ((!ga4Id && !adsId) || googleLoaded) return;
        googleLoaded = true;
        const script = document.createElement('script');
        script.async = true;
        script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(ga4Id || adsId);
        document.head.appendChild(script);
        window.dataLayer = window.dataLayer || [];
        window.gtag = function () { window.dataLayer.push(arguments); };
        window.gtag('js', new Date());
        if (ga4Id) window.gtag('config', ga4Id);
        if (adsId) window.gtag('config', adsId); // penautan Ads/remarketing; konversi pembelian diimpor dari GA4
        if ((cfg.events || []).some((e) => e.name === 'ViewContent')) gtagEvent('view_item');
        if (cfg.lead) gtagEvent('generate_lead', { value: cfg.lead.value, items: undefined });
    };

    // ---------------------------------------------------------------- Persetujuan
    const loadAll = () => { loadMeta(); loadGoogle(); };
    const showBanner = () => { if (banner) banner.hidden = false; };
    const hideBanner = () => { if (banner) banner.hidden = true; };
    const decide = (value) => {
        writeConsent(value);
        hideBanner();
        if (value === 'granted') loadAll();
    };

    banner?.querySelectorAll('[data-consent]').forEach((btn) => btn.addEventListener('click', () => decide(btn.getAttribute('data-consent'))));
    document.querySelectorAll('[data-consent-open]').forEach((el) => el.addEventListener('click', showBanner));

    // Tombol halaman (program-page.js) memancarkan 'program:track'; di sini dipetakan ke event Pixel dan GA4.
    window.addEventListener('program:track', (event) => {
        const kind = event.detail && event.detail.event;
        if (kind === 'initiate_checkout') { metaTrack('InitiateCheckout', productParams()); gtagEvent('begin_checkout'); }
        else if (kind === 'contact') metaTrack('Contact');
        else if (kind === 'add_payment_info') { metaTrack('AddPaymentInfo', productParams()); gtagEvent('add_payment_info'); }
    });

    const current = readConsent();
    if (current === 'granted') loadAll();
    else if (current !== 'denied') showBanner();
}
