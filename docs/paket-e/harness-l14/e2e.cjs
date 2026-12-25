// Uji end-to-end L-14 (video pratinjau tayang di hero halaman program) di Chromium + Playwright. MANDIRI: hanya butuh `playwright`
// dan server aplikasi uji yang sudah di-seed (lihat README.md). YouTube, Google, dan Meta TIDAK dihubungi: semua host luar dipalsukan
// atau diblokir lewat page.route, dan setiap permintaan dicatat.
//
//   node e2e.cjs <BASE> [BASE_PLAIN]        atau   BASE=... BASE_PLAIN=... node e2e.cjs
//   BASE        server DENGAN konfigurasi pelacakan (META_PIXEL_ID dan GA4_MEASUREMENT_ID terisi): uji event dan banner persetujuan.
//               Bila BASE tidak punya konfigurasi pelacakan, kelompok F (event) dilewati dan hanya diuji bahwa pemutar tetap jalan tanpa tracking.js.
//   BASE_PLAIN  (opsional) server TANPA konfigurasi pelacakan: uji bahwa pemutar tetap jalan tanpa tracking.js, berdampingan dengan BASE
//   SLUG, SLUG_NOVIDEO   kursus dengan video pratinjau dan kursus tanpa video (bawaan: professional-trainer, kelas-tanpa-video)
// Keluar dengan kode 0 bila semua asersi lulus, 1 bila ada yang gagal. Mencetak "RINGKASAN: N lulus, M gagal".
const { chromium } = require('playwright');

const BASE = (process.argv[2] || process.env.BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const BASE_PLAIN = (process.argv[3] || process.env.BASE_PLAIN || '').replace(/\/$/, '');
const SLUG = process.env.SLUG || 'professional-trainer';
const SLUG_NOVIDEO = process.env.SLUG_NOVIDEO || 'kelas-tanpa-video';

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
// Host YouTube, Google (pemutar/pengukuran), dan Meta. Font Google (fonts.googleapis.com, fonts.gstatic.com) SENGAJA tidak termasuk:
// layout program memuatnya sejak sebelum L-14, tanpa kaitan dengan pemutar (dicatat di docs/paket-e/L14-VIDEO-PRATINJAU-HERO.md).
const EXTERNAL_PLAYER = /(^|\.)(youtube\.com|youtube-nocookie\.com|youtu\.be|googlevideo\.com|googletagmanager\.com|google-analytics\.com|googleadservices\.com|doubleclick\.net|google\.com|facebook\.(net|com))$/i;

const hasil = { lulus: 0, gagal: 0 };
const check = (nama, ok, detail = '') => {
    hasil[ok ? 'lulus' : 'gagal']++;
    console.log(`${ok ? 'LULUS' : 'GAGAL'}  ${nama}${detail ? '   ' + String(detail).slice(0, 260) : ''}`);
};

/** Halaman baru: viewport, cookie persetujuan (granted|denied|null), host luar dipalsukan, pencatat permintaan/galat/CLS, fbq perekam. */
async function buka(browser, { base = BASE, slug = SLUG, w = 1440, h = 900, consent = null, recordFbq = true } = {}) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h } });
    if (consent) await ctx.addCookies([{ name: 'te_consent', value: consent, url: base }]);
    const page = await ctx.newPage();
    const reqs = [];
    const errors = [];
    page.on('request', (r) => { if (!r.url().startsWith('data:')) reqs.push(r.url()); });
    page.on('pageerror', (e) => errors.push(String(e)));
    page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push(m.text()); });
    await page.addInitScript((rec) => {
        window.__cls = 0;
        try {
            new PerformanceObserver((list) => { for (const e of list.getEntries()) if (!e.hadRecentInput) window.__cls += e.value; }).observe({ type: 'layout-shift', buffered: true });
        } catch (e) { /* peramban tanpa layout-shift */ }
        // Pengganti fbq: fbevents.js tidak pernah diunduh dan semua panggilan terekam (tracking.js tidak memasang pixel bila window.fbq sudah ada).
        if (rec) { window.__fbq = []; window.fbq = function () { window.__fbq.push([...arguments]); }; }
    }, recordFbq);
    await page.route(/^https?:\/\/(?!127\.0\.0\.1|localhost)/, (route) => {
        const u = route.request().url();
        if (/i\.ytimg\.com/.test(u)) return route.fulfill({ status: 200, contentType: 'image/png', body: PNG });
        if (/youtube-nocookie\.com|youtube\.com/.test(u)) return route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><title>youtube palsu</title><body style="margin:0;background:#000;color:#fff">PEMUTAR PALSU</body>' });
        if (/googletagmanager|google-analytics|facebook\.net/.test(u)) return route.fulfill({ status: 200, contentType: 'application/javascript', body: '/* stub */' });
        return route.abort(); // font dan host luar lain
    });
    await page.goto(`${base}/courses/${slug}`, { waitUntil: 'load' });
    await page.waitForTimeout(400);
    return { ctx, page, reqs, errors };
}

const luar = (reqs) => reqs.filter((u) => EXTERNAL_PLAYER.test(new URL(u).hostname));
// Hanya permintaan ke YouTube (bukan Google Tag/Meta, yang sah dimuat sesudah persetujuan cookie).
const youtube = (reqs) => reqs.filter((u) => /(^|\.)(youtube\.com|youtube-nocookie\.com|youtu\.be|googlevideo\.com)$/i.test(new URL(u).hostname));
const luarDanSampul = (reqs) => reqs.filter((u) => EXTERNAL_PLAYER.test(new URL(u).hostname) || /ytimg/.test(new URL(u).hostname));
const terlihat = (page, sel) => page.evaluate((s) => [...document.querySelectorAll(s)].filter((e) => e.offsetParent !== null).length, sel);
const rect = (page, sel) => page.evaluate((s) => { const e = [...document.querySelectorAll(s)].find((x) => x.offsetParent !== null); if (!e) return null; const r = e.getBoundingClientRect(); return { x: r.x, y: r.y, w: r.width, h: r.height, b: r.bottom }; }, sel);
const rekam = (page) => page.evaluate(() => ({
    fbq: (window.__fbq || []).filter((c) => c[0] === 'trackCustom'),
    gtag: (window.dataLayer || []).map((a) => [...a]).filter((a) => a[0] === 'event' && a[1] === 'video_start'),
    semuaFbq: (window.__fbq || []).map((c) => c[0] + ':' + c[1]),
}));
const iframeInfo = (page) => page.evaluate(() => {
    const f = document.querySelector('iframe');
    if (!f) return null;
    const r = f.getBoundingClientRect();
    return {
        src: f.getAttribute('src'), title: f.title, allow: f.allow, fullscreen: f.allowFullscreen, aktif: document.activeElement === f,
        dalamKotak: !!f.closest('[data-preview-box]'), dalamHero: !!f.closest('[data-preview-hero]'), dalamKartu: !!f.closest('[data-preview-card]'),
        w: Math.round(r.width), h: Math.round(r.height), jumlah: document.querySelectorAll('iframe').length, dialog: document.querySelectorAll('dialog').length,
        tombolSisa: f.closest('[data-preview-box]') ? f.closest('[data-preview-box]').querySelectorAll('[data-preview-open]').length : -1,
    };
});
const SRC = /^https:\/\/www\.youtube-nocookie\.com\/embed\/[A-Za-z0-9_-]{11}\?autoplay=1&rel=0&playsinline=1$/;

(async () => {
    const browser = await chromium.launch();
    const trackingAda = await (async () => {
        const { ctx, page } = await buka(browser, { recordFbq: false });
        const ada = (await page.locator('#tracking-config').count()) > 0;
        await ctx.close();
        return ada;
    })();
    console.log(`BASE=${BASE} pelacakan ${trackingAda ? 'ADA' : 'TIDAK ada'}${BASE_PLAIN ? `; BASE_PLAIN=${BASE_PLAIN}` : ''}\n`);

    // ------------------------------------------------------------------ A. desktop 1440x900, sebelum klik
    {
        const { ctx, page, reqs, errors } = await buka(browser);
        check('A1 desktop: nol permintaan ke YouTube/Google/Meta sebelum klik', luar(reqs).length === 0, JSON.stringify(luar(reqs)));
        check('A2 tanpa iframe dan tanpa <dialog> sebelum klik', (await page.locator('iframe').count()) === 0 && (await page.locator('dialog').count()) === 0);
        check('A3 tepat satu tombol putar terlihat (salinan hero)', (await terlihat(page, '[data-preview-open]')) === 1 && (await page.locator('[data-preview-hero] [data-preview-open]').isVisible()));
        const btn = page.locator('[data-preview-hero] [data-preview-open]');
        check('A4 tombol sungguhan dengan aria-label', (await btn.evaluate((e) => e.tagName)) === 'BUTTON' && (await btn.getAttribute('aria-label')) === 'Putar pratinjau kelas');
        const box = await rect(page, '[data-preview-hero] [data-preview-box]');
        check('A5 target klik >= 44 px dan kotak 16:9 maksimal 680 px', box.w <= 680.5 && box.w >= 500 && Math.abs(box.w / box.h - 16 / 9) < 0.02, `${box.w}x${box.h}`);
        const gaya = await page.evaluate(() => { const s = getComputedStyle(document.querySelector('[data-preview-hero] [data-preview-box]')); return { r: s.borderTopLeftRadius, sh: s.boxShadow }; });
        check('A6 sudut 18 px dan bayangan lembut', gaya.r === '18px' && gaya.sh !== 'none', JSON.stringify(gaya));
        const urut = await page.evaluate(() => {
            const p = document.querySelector('h1').parentElement.querySelector('p'); const hero = document.querySelector('[data-preview-hero]'); const alumni = document.querySelector('[data-alumni-network]');
            const r = (e) => e && e.getBoundingClientRect();
            return { subjudulAtas: r(p).bottom, heroAtas: r(hero).top, heroBawah: r(hero).bottom, alumniAtas: alumni ? r(alumni).top : null };
        });
        check('A7 pemutar di bawah subjudul (jarak atas ~28 px)', Math.abs(urut.heroAtas - urut.subjudulAtas - 28) <= 2, JSON.stringify(urut));
        check('A8 baris alumni di bawah pemutar (jarak ~22 px)', urut.alumniAtas === null || Math.abs(urut.alumniAtas - urut.heroBawah - 22) <= 2, JSON.stringify(urut));
        const kartu = await page.evaluate(() => {
            const aside = document.querySelector('aside[aria-label="Harga dan pembelian"]');
            const r = (s) => { const e = document.querySelector(s); return e ? e.getBoundingClientRect() : null; };
            return { sticky: getComputedStyle(aside).position, harga: r('[data-price]').bottom, beli: r('[data-buy-hero]').bottom, flyer: r('[data-flyer]') && r('[data-flyer]').top, hargaAtas: r('[data-price]').top, teks: aside.innerText };
        });
        check('A9 harga dan tombol Beli terlihat tanpa scroll di 1440x900', kartu.harga <= 900 && kartu.beli <= 900, `harga bawah=${kartu.harga} beli bawah=${kartu.beli}`);
        check('A10 kartu tetap sticky; flyer di atas harga; tanpa tombol "Pratinjau Kelas"', kartu.sticky === 'sticky' && (kartu.flyer === null || kartu.flyer < kartu.hargaAtas) && !/Pratinjau Kelas/.test(kartu.teks), JSON.stringify({ s: kartu.sticky, f: kartu.flyer }));
        check('A11 CLS 0 (tanpa pergeseran tata letak)', (await page.evaluate(() => window.__cls)) < 0.001, await page.evaluate(() => window.__cls));
        check('A12 tanpa galat konsol aplikasi', errors.length === 0, JSON.stringify(errors));
        await ctx.close();
    }

    // ------------------------------------------------------------------ B. satu sampul per viewport
    for (const [w, h] of [[1440, 900], [1024, 768], [1023, 768], [390, 844]]) {
        const { ctx, page, reqs } = await buka(browser, { w, h });
        const info = await page.evaluate(() => ({
            poster: new URL(document.querySelector('[data-preview-hero] source').getAttribute('srcset'), location.href).href,
            salinan: [...document.querySelectorAll('[data-preview-hero],[data-preview-card]')].map((e) => ({
                jenis: e.hasAttribute('data-preview-hero') ? 'hero' : 'kartu', tampil: e.offsetParent !== null, src: e.querySelector('img').currentSrc,
            })),
        }));
        const diminta = reqs.filter((u) => u === info.poster).length;
        const tampil = info.salinan.filter((s) => s.tampil);
        const tersembunyi = info.salinan.filter((s) => !s.tampil);
        check(`B ${w}x${h}: tepat satu salinan tampil (${w >= 1024 ? 'hero' : 'kartu'}) dengan sampul nyata`, tampil.length === 1 && tampil[0].jenis === (w >= 1024 ? 'hero' : 'kartu') && tampil[0].src === info.poster, JSON.stringify(info.salinan.map((s) => [s.jenis, s.tampil, s.src.slice(0, 40)])));
        check(`B ${w}x${h}: salinan tersembunyi hanya GIF data URI (tanpa gambar)`, tersembunyi.length === 1 && tersembunyi[0].src.startsWith('data:image/gif'), tersembunyi.map((s) => s.src.slice(0, 30)).join());
        check(`B ${w}x${h}: tepat satu permintaan sampul, nol ke YouTube/Google/Meta`, diminta === 1 && luar(reqs).length === 0, `sampul=${diminta} luar=${JSON.stringify(luar(reqs))}`);
        await ctx.close();
    }

    // ------------------------------------------------------------------ C. klik, Enter, Spasi: iframe di tempat, tanpa modal
    for (const cara of ['klik', 'Enter', 'Spasi']) {
        const { ctx, page, reqs, errors } = await buka(browser);
        const sebelum = await rect(page, '[data-preview-hero] [data-preview-box]');
        const t0 = luar(reqs).length;
        const btn = page.locator('[data-preview-hero] [data-preview-open]');
        if (cara === 'klik') await btn.click();
        else { await btn.focus(); await page.keyboard.press(cara === 'Enter' ? 'Enter' : 'Space'); }
        await page.waitForTimeout(400);
        const f = await iframeInfo(page);
        check(`C ${cara}: iframe youtube-nocookie di kotak hero yang sama`, f && SRC.test(f.src) && f.dalamKotak && f.dalamHero && f.jumlah === 1, JSON.stringify(f));
        check(`C ${cara}: title, allow, allowfullscreen`, f && f.title === 'Pratinjau kelas' && f.allow === 'autoplay; encrypted-media; picture-in-picture; fullscreen' && f.fullscreen === true);
        check(`C ${cara}: ukuran kotak sama (tanpa lonjakan tata letak) dan tanpa modal`, f && Math.abs(f.w - Math.round(sebelum.w)) <= 1 && Math.abs(f.h - Math.round(sebelum.h)) <= 1 && f.dialog === 0 && f.tombolSisa === 0, `${f && f.w}x${f && f.h} vs ${sebelum.w}x${sebelum.h}`);
        check(`C ${cara}: fokus pindah ke iframe`, f && f.aktif);
        const baru = luar(reqs).slice(t0);
        check(`C ${cara}: permintaan YouTube baru muncul SETELAH aksi, hanya ke embed nocookie`, baru.length >= 1 && baru.every((u) => /^https:\/\/www\.youtube-nocookie\.com\/embed\//.test(u)), JSON.stringify(baru));
        check(`C ${cara}: tanpa galat konsol aplikasi`, errors.length === 0, JSON.stringify(errors));
        await ctx.close();
    }

    // ------------------------------------------------------------------ D. fokus keyboard terlihat
    {
        const { ctx, page } = await buka(browser);
        let sampai = false;
        for (let i = 0; i < 40 && !sampai; i++) {
            await page.keyboard.press('Tab');
            sampai = await page.evaluate(() => document.activeElement && document.activeElement.matches('[data-preview-open]'));
        }
        const ring = await page.evaluate(() => { const e = document.activeElement; const s = e && e.querySelector('span.ring-4'); if (!s) return null; const c = getComputedStyle(s); return { opacity: c.opacity, shadow: c.boxShadow }; });
        check('D1 Tab mencapai tombol putar dan cincin fokus terlihat (opacity 1, ring putih)', sampai && ring && ring.opacity === '1' && /rgb\(255, 255, 255\)/.test(ring.shadow), JSON.stringify(ring));
        const diam = await page.evaluate(() => getComputedStyle(document.querySelector('[data-preview-card] span.ring-4')).opacity);
        check('D2 cincin fokus tidak tampil tanpa fokus', diam === '0', diam);
        await ctx.close();
    }

    // ------------------------------------------------------------------ E. ponsel 390x844
    {
        const { ctx, page, reqs, errors } = await buka(browser, { w: 390, h: 844 });
        check('E1 ponsel: nol permintaan ke YouTube/Google/Meta sebelum klik', luar(reqs).length === 0);
        const layar = await page.evaluate(() => {
            const r = (s) => { const e = document.querySelector(s); return e ? e.getBoundingClientRect() : null; };
            const kartu = [...document.querySelectorAll('[data-preview-card]')].find((e) => e.offsetParent !== null);
            return { h1: r('h1').bottom, harga: r('[data-price]').bottom, beli: r('[data-buy-hero]').bottom, beliAtas: r('[data-buy-hero]').top, player: kartu ? kartu.getBoundingClientRect() : null,
                flyer: r('[data-flyer-block]') && r('[data-flyer-block]').top, hero: document.querySelectorAll('[data-preview-hero]').length };
        });
        check('E2 layar pertama 390x844 tidak berubah: judul, harga, dan tombol Beli terlihat', layar.h1 <= 844 && layar.harga <= 844 && layar.beli <= 844, JSON.stringify(layar));
        check('E3 urutan ponsel: tombol Beli, lalu pemutar selebar kartu, lalu flyer', layar.player && layar.player.top > layar.beli && (layar.flyer === null || layar.flyer > layar.player.bottom) && layar.player.width >= 300, JSON.stringify(layar));
        check('E4 ponsel: kotak 16:9', layar.player && Math.abs(layar.player.width / layar.player.height - 16 / 9) < 0.02);
        await page.locator('[data-preview-card] [data-preview-open]').scrollIntoViewIfNeeded();
        await page.locator('[data-preview-card] [data-preview-open]').dblclick();
        await page.waitForTimeout(400);
        const f = await iframeInfo(page);
        check('E5 ponsel: klik ganda = tepat satu iframe, di salinan kartu, tanpa modal', f && f.jumlah === 1 && f.dalamKartu && SRC.test(f.src) && f.dialog === 0, JSON.stringify(f));
        check('E6 ponsel: tanpa galat konsol aplikasi', errors.length === 0, JSON.stringify(errors));
        await ctx.close();
    }

    // ------------------------------------------------------------------ F. event pelacakan (U4): hanya dengan persetujuan
    if (trackingAda) {
        for (const [label, consent, harusKirim] of [['belum memilih', null, false], ['ditolak', 'denied', false], ['disetujui (cookie)', 'granted', true]]) {
            const { ctx, page } = await buka(browser, { consent });
            const judul = await page.locator('[data-preview-hero] [data-preview-open]').getAttribute('data-track-title');
            await page.locator('[data-preview-hero] [data-preview-open]').click();
            await page.waitForTimeout(400);
            const t = await rekam(page);
            if (harusKirim) {
                const fb = t.fbq[0] || [null, null, {}]; const gt = t.gtag[0] || [null, null, {}];
                check(`F ${label}: PreviewPlay tepat sekali dengan content_ids = [id kursus] saja`, t.fbq.length === 1 && fb[1] === 'PreviewPlay' && Array.isArray(fb[2].content_ids) && fb[2].content_ids.length === 1 && Object.keys(fb[2]).join() === 'content_ids', JSON.stringify(t.fbq));
                check(`F ${label}: video_start tepat sekali (video_title, course_id) tanpa currency/value/items`, t.gtag.length === 1 && gt[2].video_title === judul.slice(0, 100) && gt[2].course_id === (fb[2].content_ids || [])[0] && Object.keys(gt[2]).sort().join() === 'course_id,video_title', JSON.stringify(t.gtag));
            } else {
                check(`F ${label}: nol event PreviewPlay dan nol video_start`, t.fbq.length === 0 && t.gtag.length === 0, JSON.stringify(t));
            }
            await ctx.close();
        }
        {
            // Jalur nyata: tanpa perekam fbq, snippet pixel di tracking.js memasang window.fbq sendiri (fbevents.js palsu = kosong), sehingga
            // panggilan masuk ke antrean fbq.queue. Membuktikan guard metaLoaded dan bentuk panggilan pada kode produksi.
            const { ctx, page } = await buka(browser, { consent: 'granted', recordFbq: false });
            await page.locator('[data-preview-hero] [data-preview-open]').click();
            await page.waitForTimeout(400);
            const antre = await page.evaluate(() => (window.fbq && window.fbq.queue ? [...window.fbq.queue].map((a) => [...a]) : null));
            const custom = (antre || []).filter((c) => c[0] === 'trackCustom');
            check('F pixel nyata (tanpa perekam): antrean fbq memuat trackCustom PreviewPlay sekali', custom.length === 1 && custom[0][1] === 'PreviewPlay' && Object.keys(custom[0][2]).join() === 'content_ids', JSON.stringify(antre));
            await ctx.close();
        }
        {
            const { ctx, page } = await buka(browser);
            await page.locator('#consent-banner [data-consent="granted"]').click();
            await page.locator('[data-preview-hero] [data-preview-open]').click();
            await page.waitForTimeout(400);
            const t = await rekam(page);
            check('F banner Setuju lalu putar: kedua event terkirim sekali', t.fbq.length === 1 && t.gtag.length === 1, JSON.stringify(t));
            await ctx.close();
        }
        {
            const { ctx, page } = await buka(browser, { consent: 'granted' });
            await page.locator('[data-preview-hero] [data-preview-open]').dblclick();
            await page.waitForTimeout(400);
            const t = await rekam(page);
            check('F klik ganda cepat: satu iframe dan satu event', (await page.locator('iframe').count()) === 1 && t.fbq.length === 1 && t.gtag.length === 1, JSON.stringify(t));
            await ctx.close();
        }
        {
            const { ctx, page } = await buka(browser, { consent: 'granted' });
            await page.evaluate(() => document.querySelectorAll('[data-preview-open]').forEach((b) => b.setAttribute('data-video-id', 'bukan-id!')));
            await page.locator('[data-preview-hero] [data-preview-open]').click();
            await page.waitForTimeout(300);
            const t = await rekam(page);
            check('F ID video tidak sah: tanpa iframe dan tanpa event', (await page.locator('iframe').count()) === 0 && t.fbq.length === 0 && t.gtag.length === 0, JSON.stringify(t));
            await ctx.close();
        }
        {
            // Judul video panjang: GA4 membatasi nilai parameter 100 karakter, tracking.js memotongnya (audit mutasi M35).
            const { ctx, page } = await buka(browser, { consent: 'granted' });
            await page.evaluate(() => document.querySelectorAll('[data-preview-open]').forEach((b) => b.setAttribute('data-track-title', 'A'.repeat(100) + 'B'.repeat(50))));
            await page.locator('[data-preview-hero] [data-preview-open]').click();
            await page.waitForTimeout(300);
            const t = await rekam(page);
            check('F judul video 150 karakter: video_title dipotong tepat 100 karakter', t.gtag.length === 1 && t.gtag[0][2].video_title === 'A'.repeat(100), JSON.stringify(t.gtag));
            await ctx.close();
        }
    } else {
        console.log('LEWAT  F event pelacakan (BASE tanpa konfigurasi pelacakan)');
    }
    const basePlain = trackingAda ? BASE_PLAIN : BASE;
    if (basePlain) {
        const { ctx, page, errors } = await buka(browser, { base: basePlain, recordFbq: false });
        check('F tanpa konfigurasi pelacakan: tidak ada tracking-config dan banner', (await page.locator('#tracking-config').count()) === 0 && (await page.locator('#consent-banner').count()) === 0);
        await page.locator('[data-preview-hero] [data-preview-open]').click();
        await page.waitForTimeout(300);
        check('F tanpa konfigurasi pelacakan: pemutar tetap jalan tanpa galat', (await page.locator('iframe').count()) === 1 && errors.length === 0, JSON.stringify(errors));
        await ctx.close();
    } else {
        console.log('LEWAT  F tanpa konfigurasi pelacakan (BASE_PLAIN tidak diberikan)');
    }

    // ------------------------------------------------------------------ G. ubah ukuran jendela: satu pemutar aktif
    {
        const { ctx, page, reqs } = await buka(browser, { w: 390, h: 844 });
        await page.locator('[data-preview-card] [data-preview-open]').click();
        await page.waitForTimeout(300);
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.waitForTimeout(400);
        const a = await page.evaluate(() => ({ iframe: document.querySelectorAll('iframe').length, tombol: [...document.querySelectorAll('[data-preview-open]')].filter((b) => b.offsetParent !== null).length, hero: !!document.querySelector('[data-preview-hero] [data-preview-open]') }));
        check('G1 390 -> 1440 setelah diputar: iframe tersembunyi dibuang, sampul hero tampil', a.iframe === 0 && a.tombol === 1 && a.hero, JSON.stringify(a));
        await page.setViewportSize({ width: 390, height: 844 });
        await page.waitForTimeout(400);
        const b = await page.evaluate(() => ({ iframe: document.querySelectorAll('iframe').length, tombol: [...document.querySelectorAll('[data-preview-open]')].filter((x) => x.offsetParent !== null).length }));
        check('G2 kembali ke 390: sampul kartu tampil dan tanpa iframe', b.iframe === 0 && b.tombol === 1, JSON.stringify(b));
        await page.locator('[data-preview-card] [data-preview-open]').click();
        await page.waitForTimeout(300);
        check('G3 putar ulang sesudah reset berhasil (satu iframe)', (await page.locator('iframe').count()) === 1);
        const poster = await page.evaluate(() => new URL(document.querySelector('[data-preview-hero] source').getAttribute('srcset'), location.href).href);
        check('G4 melewati batas lg tidak mengunduh ulang sampul (tetap satu permintaan)', reqs.filter((u) => u === poster).length === 1, `permintaan=${reqs.filter((u) => u === poster).length}`);
        await ctx.close();
    }

    // ------------------------------------------------------------------ G5-G6. batas lg tepat 1024 px, bukan sembarang lebar (audit mutasi M31)
    {
        const { ctx, page } = await buka(browser, { w: 900, h: 800 });
        await page.locator('[data-preview-card] [data-preview-open]').click();
        await page.waitForTimeout(300);
        await page.setViewportSize({ width: 1100, height: 800 });
        await page.waitForTimeout(400);
        const a = await page.evaluate(() => ({ iframe: document.querySelectorAll('iframe').length, tombol: [...document.querySelectorAll('[data-preview-open]')].filter((x) => x.offsetParent !== null).length, hero: !!document.querySelector('[data-preview-hero] [data-preview-open]') }));
        check('G5 900 -> 1100 (tanpa melewati 768) setelah diputar: iframe tersembunyi dibuang, sampul hero tampil', a.iframe === 0 && a.tombol === 1 && a.hero, JSON.stringify(a));
        await page.locator('[data-preview-hero] [data-preview-open]').click();
        await page.waitForTimeout(300);
        await page.setViewportSize({ width: 900, height: 800 });
        await page.waitForTimeout(400);
        const b = await page.evaluate(() => ({ iframe: document.querySelectorAll('iframe').length, tombol: [...document.querySelectorAll('[data-preview-open]')].filter((x) => x.offsetParent !== null).length }));
        check('G6 1100 -> 900 setelah diputar di hero: iframe dibuang, sampul kartu tampil', b.iframe === 0 && b.tombol === 1, JSON.stringify(b));
        await ctx.close();
    }

    // ------------------------------------------------------------------ I. bentuk ID yang salah ditolak JS (audit mutasi M25)
    // 'bukan-id!' (di F) pendek dan berisi karakter terlarang, jadi regex tanpa jangkar ^/$ tetap menolaknya. Bentuk di bawah memuat 11
    // karakter sah di dalamnya atau terlalu panjang/pendek: hanya regex berjangkar dan tepat 11 karakter yang menolak semuanya.
    for (const salah of ['AbCdEfGhIjK!!', 'AbCdEfGhIjKX', 'AbCdEfGhIj', 'AbCdEfGhIjK&x=1', '../AbCdEfGhIjK', 'AbCdEfGhIjK/../x']) {
        const { ctx, page, reqs } = await buka(browser, { consent: 'granted' });
        await page.evaluate((id) => document.querySelectorAll('[data-preview-open]').forEach((b) => b.setAttribute('data-video-id', id)), salah);
        await page.locator('[data-preview-hero] [data-preview-open]').click();
        await page.waitForTimeout(250);
        const t = await rekam(page);
        check(`I ID "${salah}" tidak sah: tanpa iframe, tanpa permintaan YouTube, tanpa event`, (await page.locator('iframe').count()) === 0 && youtube(reqs).length === 0 && t.fbq.length === 0 && t.gtag.length === 0, JSON.stringify({ youtube: youtube(reqs), t }));
        await ctx.close();
    }

    // ------------------------------------------------------------------ H. kursus tanpa video: tidak berubah
    for (const [w, h] of [[1440, 900], [390, 844]]) {
        const { ctx, page, reqs, errors } = await buka(browser, { slug: SLUG_NOVIDEO, w, h });
        const n = await page.evaluate(() => ({ pemutar: document.querySelectorAll('[data-preview-hero],[data-preview-card],[data-preview-open],[data-preview-box],picture,source,iframe,dialog').length, flyer: document.querySelectorAll('[data-flyer-block] > a[data-flyer-link]').length, flyerAnak: document.querySelectorAll('[data-flyer-block] > *').length }));
        check(`H ${w}x${h}: tanpa video: tidak ada pemutar, picture, source, iframe, dialog`, n.pemutar === 0, JSON.stringify(n));
        check(`H ${w}x${h}: tanpa video: blok flyer hanya berisi tautan flyer`, n.flyer === n.flyerAnak, JSON.stringify(n));
        check(`H ${w}x${h}: tanpa video: nol permintaan ke ytimg/YouTube/Google/Meta, tanpa galat`, luarDanSampul(reqs).length === 0 && errors.length === 0, JSON.stringify({ luar: luarDanSampul(reqs), errors }));
        await ctx.close();
    }

    console.log(`\nRINGKASAN: ${hasil.lulus} lulus, ${hasil.gagal} gagal`);
    await browser.close();
    process.exit(hasil.gagal ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
