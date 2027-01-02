// Uji end-to-end L-16c (kerangka umum, gambar, formulir di HP) di Chromium + Playwright. MANDIRI: hanya butuh `playwright` dan server aplikasi
// uji yang sudah di-seed (lihat README.md). Semua host luar diblokir (font, CDN, YouTube, Midtrans, Google, Meta tidak dihubungi).
//
//   SANDI_UJI=... node e2e.cjs <BASE_URL>          atau   BASE=... SANDI_UJI=... node e2e.cjs
//   SANDI_UJI   kata sandi akun uji (student1@trilogika.id dan superadmin@trilogika.id); TIDAK ada di repo, hanya DB lokal uji.
//   CERT        (opsional) UUID sertifikat uji dari seed-l16.php ("CERT <uuid>"); bila ada, halaman validasi ikut diperiksa.
//   KELOMPOK    (opsional) huruf kelompok dipisah koma, mis. KELOMPOK=A,B. Bawaan: semua.
//   BASE_SEBELUM (opsional) URL server DASAR (9cdaef5) pada DB dan storage yang SAMA; mengaktifkan B4 (selisih piksel desktop).
//
// Keluar dengan kode 0 bila semua asersi lulus, 1 bila ada yang gagal, 2 bila skrip crash. Mencetak "RINGKASAN: N lulus, M gagal".
//
// KELOMPOK A (pelaksana kerangka, formulir, identitas):
//   A1 tinggi layar (dvh menang atas vh di tiga layout), A2 preloader tidak menahan halaman, A3 isian >= 16 px di bawah lg (desktop tetap 14 px),
//   A4 papan ketik dan autocomplete, A5 dashboard HP (kartu Program aktif di layar pertama; semua isi ada; md ke atas tak berubah),
//   A6 nama aksesibel dan target sentuh, A7 tautan About, A8 identitas (favicon, apple-touch-icon, theme-color).
// KELOMPOK B (gambar responsif dan validasi sertifikat): B1 HP nol gambar tersembunyi diunduh dan bobot < ambang, B2 srcset memilih kandidat yang benar
//   (desktop, tablet, HP), B3 lazy, B4 selisih piksel desktop (butuh BASE_SEBELUM=<server dasar 9cdaef5 pada DB+storage yang SAMA>), B5 validasi sertifikat
//   (PDF.js bundel, DPR 2/3, malas, galat ramah + Coba lagi, putar layar, formulir, nama aksesibel), B6 regresi viewer PDF kelas (chunk bersama).
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const BASE = (process.argv[2] || process.env.BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const SANDI = process.env.SANDI_UJI;
const CERT = process.env.CERT || '';
const KELOMPOK = (process.env.KELOMPOK || 'A,B').split(',').map((s) => s.trim().toUpperCase());
const AKUN = { student: 'student1@trilogika.id', admin: 'superadmin@trilogika.id' };
const REPO = path.resolve(__dirname, '..', '..', '..');
const MOBILE_UA = 'Mozilla/5.0 (Linux; Android 13; Pixel 5) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';

if (!SANDI) { console.error('SANDI_UJI belum diisi (kata sandi akun uji lokal; jangan ditaruh di repo).'); process.exit(2); }

const hasil = { lulus: 0, gagal: 0 };
const check = (nama, ok, detail = '') => {
    hasil[ok ? 'lulus' : 'gagal']++;
    console.log(`${ok ? 'LULUS' : 'GAGAL'}  ${nama}${detail !== '' ? '   ' + String(detail).slice(0, 260) : ''}`);
};

/** Konteks: <= 700 lebar atau <= 400 tinggi = ponsel (sentuh); selain itu desktop. Host luar diblokir. */
async function konteks(browser, w, h, { dpr = 1, rute = null, js = true } = {}) {
    const mobile = w <= 700 || h <= 400;
    const o = { viewport: { width: w, height: h }, deviceScaleFactor: dpr, isMobile: mobile, hasTouch: mobile, locale: 'id-ID', javaScriptEnabled: js };
    if (mobile) o.userAgent = MOBILE_UA;
    const ctx = await browser.newContext(o);
    await ctx.route((u) => !u.href.startsWith(BASE), (r) => r.abort());
    if (rute) await rute(ctx);
    return ctx;
}

const sesi = {};
/** Masuk lewat formulir sungguhan; simpan storageState per peran. */
async function masuk(browser, peran) {
    if (sesi[peran]) return sesi[peran];
    const ctx = await konteks(browser, 1440, 900);
    const page = await ctx.newPage();
    await page.goto(BASE + '/login', { waitUntil: 'load' });
    await page.fill('input[name=email]', AKUN[peran]);
    await page.fill('input[name=password]', SANDI);
    await page.press('input[name=password]', 'Enter');
    await page.waitForURL((u) => !u.pathname.includes('login'), { timeout: 20000 }).catch(() => {});
    sesi[peran] = await ctx.storageState();
    await ctx.close();
    return sesi[peran];
}

/** Halaman baru dengan ukuran tertentu dan (opsional) peran masuk. */
async function buka(browser, url, { w = 360, h = 640, peran = null, dpr = 1, rute = null, tunggu = 'load', jeda = 500 } = {}) {
    const ctx = await konteks(browser, w, h, { dpr, rute });
    if (peran) await ctx.addCookies((await masuk(browser, peran)).cookies);
    const page = await ctx.newPage();
    const galat = [];
    page.on('pageerror', (e) => galat.push(String(e.message)));
    const respons = await page.goto(BASE + url, { waitUntil: tunggu });
    if (jeda) await page.waitForTimeout(jeda);
    return { ctx, page, galat, status: respons ? respons.status() : 0 };
}

// ---- pengukur yang sama rumusnya dengan docs/paket-e/harness-l16/audit-hp.cjs (supaya angkanya sebanding) ----
const UKUR = () => {
    const W = document.documentElement.clientWidth;
    const vis = (e) => { const r = e.getBoundingClientRect(), s = getComputedStyle(e); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.opacity !== '0' && r.right > 0; };
    const nama = (e) => e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + (e.getAttribute('name') ? '[' + e.getAttribute('name') + ']' : '') + ' "' + (e.innerText || e.getAttribute('aria-label') || e.title || '').trim().replace(/\s+/g, ' ').slice(0, 28) + '"';
    const taps = [...document.querySelectorAll('a[href],button,input:not([type=hidden]),select,textarea,[role=button]')].filter(vis).filter((e) => e.getBoundingClientRect().left < W);
    // Tautan di <details> tertutup: innerText kosong karena content-visibility, bukan tanpa nama (positif palsu harness lama).
    const tertutup = (e) => { const d = e.closest('details'); return !!d && !d.open && !e.closest('summary'); };
    const noname = taps.filter((e) => /^(A|BUTTON)$/.test(e.tagName) && !tertutup(e) && !(e.innerText || '').trim() && !e.getAttribute('aria-label') && !e.title && !e.querySelector('img[alt]:not([alt=""]),.sr-only'));
    const inp = [...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]),select,textarea')].filter(vis).filter((e) => parseFloat(getComputedStyle(e).fontSize) < 16);
    return { docW: document.documentElement.scrollWidth, W, noname: noname.map(nama), inp: inp.map(nama), jumlahIsian: document.querySelectorAll('input:not([type=hidden]),select,textarea').length };
};

const TOKEN_AUTOCOMPLETE = ['name', 'given-name', 'family-name', 'email', 'username', 'new-password', 'current-password', 'tel', 'tel-national', 'street-address', 'address-level1', 'address-level2', 'postal-code', 'organization', 'off'];

async function kelompokA(browser) {
    // ---------------------------------------------------------------- A1 tinggi layar (T11)
    console.log('\n# A1 tinggi layar: h-screen supports-[height:100dvh]:h-[100dvh] (dvh harus menang)');
    {
        const manifest = JSON.parse(await (await fetch(BASE + '/build/manifest.json')).text());
        const cssUrl = '/build/' + manifest['resources/css/app.css'].file;
        // Tukar nilai di CSS hasil build: vh -> 456 px, dvh -> 123 px. Headless Chromium tidak punya bilah dinamis (vh = dvh), jadi hanya dengan cara
        // ini pemenang kaskade bisa dibaca lewat getComputedStyle. Selektor dibiarkan; hanya angkanya yang diganti.
        const tukar = async (ctx) => ctx.route((u) => u.pathname === cssUrl, async (route) => {
            const asli = await (await route.fetch()).text();
            route.fulfill({ status: 200, contentType: 'text/css', body: asli.replace(/height:100dvh/g, 'height:123px').replace(/height:100vh/g, 'height:456px') });
        });
        for (const [nama, url, peran] of [['layouts/user (dashboard peserta)', '/dashboard', 'student'], ['layouts/admin (dashboard admin)', '/admin/dashboard', 'admin']]) {
            const { ctx, page } = await buka(browser, url, { peran, rute: tukar });
            const r = await page.evaluate(() => { const e = document.querySelector('div.flex.h-screen'); return e ? { h: getComputedStyle(e).height, cls: e.className } : null; });
            check(`A1 ${nama}: dvh menang atas vh (tinggi = 123 px, bukan 456 px)`, !!r && r.h === '123px', r ? `${r.h}  ${r.cls}` : 'wadah h-screen tidak ada');
            check(`A1 ${nama}: peramban mendukung dvh`, await page.evaluate(() => CSS.supports('height', '100dvh')));
            await ctx.close();
        }
        // layouts/app: tidak ada halaman uji stabil; bukti memakai kelas persis dari berkas layout pada CSS hasil build.
        const kelasApp = (fs.readFileSync(path.join(REPO, 'resources/views/layouts/app.blade.php'), 'utf8').match(/<div class="(flex h-screen[^"]*)"/) || [])[1] || '';
        const { ctx, page } = await buka(browser, '/login', { rute: tukar });
        const h = await page.evaluate((k) => { const d = document.createElement('div'); d.className = k; document.body.appendChild(d); return getComputedStyle(d).height; }, kelasApp);
        check('A1 layouts/app: dvh menang atas vh dengan kelas persis dari berkas layout', h === '123px', `${h}  ${kelasApp}`);
        await ctx.close();
        // Tanpa penukaran nilai: tinggi wadah = tinggi layar (headless: vh = dvh).
        const u = await buka(browser, '/dashboard', { peran: 'student', h: 640 });
        const tinggi = await u.page.evaluate(() => Math.round(document.querySelector('div.flex.h-screen').getBoundingClientRect().height));
        check('A1 dashboard: wadah h-screen setinggi layar 640 px', tinggi === 640, tinggi);
        await u.ctx.close();
    }

    // ---------------------------------------------------------------- A2 preloader (T11)
    console.log('\n# A2 preloader: hilang pada DOMContentLoaded atau paling lama 1,5 detik, tidak menunggu semua gambar');
    {
        const INIT = () => {
            const m = (window.__pl = { added: null, fade: null, removed: null, pe: null, dcl: null, load: null });
            const now = () => Math.round(performance.now());
            const cek = () => {
                const el = document.getElementById('preloader');
                if (el) { if (m.added === null) m.added = now(); if (m.fade === null && el.style.opacity === '0') { m.fade = now(); m.pe = el.style.pointerEvents; } }
                else if (m.added !== null && m.removed === null) m.removed = now();
            };
            new MutationObserver(cek).observe(document, { childList: true, subtree: true, attributes: true, attributeFilter: ['style'] });
            document.addEventListener('DOMContentLoaded', () => { m.dcl = now(); cek(); });
            window.addEventListener('load', () => { m.load = now(); setTimeout(cek, 0); });
        };
        const ukurPreloader = async (url, peran, rute) => {
            const ctx = await konteks(browser, 360, 640, { rute });
            if (peran) await ctx.addCookies((await masuk(browser, peran)).cookies);
            const page = await ctx.newPage();
            await page.addInitScript(INIT);
            await page.goto(BASE + url, { waitUntil: 'commit' });
            await page.waitForFunction(() => window.__pl && window.__pl.removed !== null, null, { timeout: 12000 }).catch(() => {});
            const pl = await page.evaluate(() => window.__pl);
            await ctx.close();
            return pl;
        };
        const tahanGambar = (ms) => (ctx) => ctx.route((u) => u.href.startsWith(BASE), async (route) => {
            if (route.request().resourceType() === 'image') await new Promise((r) => setTimeout(r, ms));
            return route.continue();
        });
        const tahanJs = (ms) => (ctx) => ctx.route((u) => u.href.startsWith(BASE), async (route) => {
            if (/\/build\/assets\/app-.*\.js$/.test(new URL(route.request().url()).pathname)) await new Promise((r) => setTimeout(r, ms));
            return route.continue();
        });
        for (const [nama, url, peran] of [['dashboard peserta (layouts/user)', '/dashboard', 'student'], ['dashboard admin (layouts/admin)', '/admin/dashboard', 'admin']]) {
            const normal = await ukurPreloader(url, peran, null);
            check(`A2 ${nama}: normal, preloader hilang < 1,2 dtk`, normal.removed !== null && normal.removed < 1200, `hilang ${normal.removed} ms, DCL ${normal.dcl} ms`);
            check(`A2 ${nama}: saat memudar tidak menahan sentuhan (pointer-events: none)`, normal.pe === 'none', normal.pe);
            const gambar = await ukurPreloader(url, peran, tahanGambar(6000));
            check(`A2 ${nama}: semua gambar ditahan 6 dtk, preloader tetap hilang < 1,2 dtk (dulu menunggu load = 6,6 dtk)`, gambar.removed !== null && gambar.removed < 1200 && (gambar.load === null || gambar.removed < gambar.load), `hilang ${gambar.removed} ms, DCL ${gambar.dcl} ms, load ${gambar.load}`);
        }
        // DCL tertunda 4 dtk (skrip modul app.js ditahan): batas 1,5 dtk + transisi 0,6 dtk + sedikit kelonggaran. Di layout user DAN admin (survivor mutasi L5:
        // batas 1,5 dtk hanya diuji di layouts/user); layouts/app memakai skrip yang sama dan dijaga tes PHPUnit.
        for (const [nama, url, peran] of [['layouts/user', '/dashboard', 'student'], ['layouts/admin', '/admin/dashboard', 'admin']]) {
            const js = await ukurPreloader(url, peran, tahanJs(4000));
            check(`A2 ${nama}: DCL tertunda 4 dtk, preloader hilang paling lama 1,5 dtk + 0,6 dtk transisi (<= 2,6 dtk)`, js.removed !== null && js.removed >= 1500 && js.removed <= 2600, `hilang ${js.removed} ms, DCL ${js.dcl} ms`);
        }
        // Tanpa JavaScript preloader tidak akan pernah dihilangkan skrip; <noscript> menyembunyikannya (harus menang atas #preloader { display: flex }).
        {
            const ctx = await konteks(browser, 360, 640, { js: false });
            await ctx.addCookies((await masuk(browser, 'student')).cookies);
            const page = await ctx.newPage();
            await page.goto(BASE + '/dashboard', { waitUntil: 'load' });
            const d = await page.evaluate(() => { const e = document.getElementById('preloader'); return e ? getComputedStyle(e).display : 'tidak ada'; });
            check('A2 JavaScript mati: preloader disembunyikan oleh <noscript> (display: none)', d === 'none', d);
            await ctx.close();
        }
        const cadangan = await buka(browser, '/dashboard', { peran: 'student', jeda: 1200 });
        check('A2 elemen #preloader sudah dilepas dari DOM sesudah selesai', (await cadangan.page.evaluate(() => !document.getElementById('preloader'))));
        await cadangan.ctx.close();
    }

    // ---------------------------------------------------------------- A3 isian >= 16 px (T12)
    console.log('\n# A3 isian: input, select, textarea >= 16 px di bawah lg; desktop tetap');
    {
        const halaman = [['/courses', null], ['/login', null], ['/register', null], ['/forgot-password', null], ['/certificate/validate', null], ['/profile', 'student'], ['/admin/courses', 'admin'], ['/admin/courses/1/edit', 'admin'], ['/admin/courses/1/post-test', 'admin'], ['/admin/users', 'admin'], ['/admin/transactions', 'admin']];
        for (const [w, h] of [[320, 568], [360, 640], [390, 844], [640, 360]]) {
            let total = 0, isian = 0; const contoh = [];
            for (const [url, peran] of halaman) {
                const { ctx, page } = await buka(browser, url, { w, h, peran, jeda: 300 });
                const m = await page.evaluate(UKUR);
                total += m.inp.length; isian += m.jumlahIsian; contoh.push(...m.inp.slice(0, 2).map((x) => url + ' ' + x));
                await ctx.close();
            }
            check(`A3 ${w}x${h}: tidak ada isian < 16 px di ${halaman.length} halaman (${isian} isian)`, total === 0, contoh.join(' | '));
        }
        const ukuranHuruf = async (w, h) => {
            const { ctx, page } = await buka(browser, '/admin/courses/1/edit', { w, h, peran: 'admin', jeda: 300 });
            const f = await page.evaluate(() => [...document.querySelectorAll('input.text-sm:not([type=hidden]):not([type=checkbox]):not([type=radio]),select.text-sm,textarea.text-sm')].map((e) => parseFloat(getComputedStyle(e).fontSize)));
            await ctx.close();
            return f;
        };
        for (const [w, h] of [[1024, 768], [1280, 800], [1440, 900]]) {
            const f = await ukuranHuruf(w, h);
            check(`A3 ${w}x${h} (desktop): isian text-sm tetap 14 px (${f.length} isian di Edit Kursus)`, f.length > 10 && f.every((x) => x === 14), [...new Set(f)].join(','));
        }
        const tab = await ukuranHuruf(1023, 768);
        check('A3 1023x768 (tepat di bawah lg): isian text-sm menjadi 16 px', tab.length > 10 && tab.every((x) => x === 16), [...new Set(tab)].join(','));
        // Kotak centang dan radio tidak ikut berubah ukuran (pengecualian).
        const { ctx, page } = await buka(browser, '/login', { w: 360, h: 640 });
        const cb = await page.evaluate(() => { const e = document.querySelector('#remember_me'); const r = e.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; });
        check('A3 kotak centang "Ingat saya" tetap 16x16 (dikecualikan)', cb[0] === 16 && cb[1] === 16, cb.join('x'));
        await ctx.close();
    }

    // ---------------------------------------------------------------- A4 papan ketik dan autocomplete
    console.log('\n# A4 papan ketik dan autocomplete');
    {
        const p = await buka(browser, '/profile', { w: 390, h: 844, peran: 'student' });
        const a = (name) => p.page.evaluate((n) => { const e = document.querySelector(`[name="${n}"]`); return e ? { type: e.type, im: e.getAttribute('inputmode'), ac: e.getAttribute('autocomplete') } : null; }, name);
        const tel = await a('phone');
        check('A4 profil: telepon type=tel inputmode=tel autocomplete=tel', tel && tel.type === 'tel' && tel.im === 'tel' && tel.ac === 'tel', JSON.stringify(tel));
        for (const [n, ac] of [['name', 'name'], ['email', 'email'], ['current_password', 'current-password'], ['password', 'new-password'], ['password_confirmation', 'new-password']]) {
            const r = await a(n);
            check(`A4 profil: ${n} autocomplete=${ac}`, !!r && r.ac === ac, JSON.stringify(r));
        }
        await p.ctx.close();
        const d = await buka(browser, '/register', { w: 390, h: 844 });
        for (const [n, ac] of [['name', 'name'], ['email', 'email'], ['password', 'new-password'], ['password_confirmation', 'new-password']]) {
            const r = await d.page.evaluate((x) => { const e = document.querySelector(`[name="${x}"]`); return e ? e.getAttribute('autocomplete') : null; }, n);
            check(`A4 daftar: ${n} autocomplete=${ac}`, r === ac, r);
        }
        check('A4 daftar: tidak ada isian telepon (usul S1, tidak diubah di L-16c)', await d.page.evaluate(() => document.querySelectorAll('input[type=tel],input[name=phone]').length === 0));
        await d.ctx.close();
        // Semua nilai autocomplete di halaman-halaman formulir adalah token sah.
        let tidakSah = [];
        for (const [url, peran] of [['/login', null], ['/register', null], ['/forgot-password', null], ['/profile', 'student'], ['/courses', null]]) {
            const { ctx, page } = await buka(browser, url, { peran, jeda: 100 });
            const nilai = await page.evaluate(() => [...document.querySelectorAll('[autocomplete]')].map((e) => e.getAttribute('autocomplete')));
            tidakSah.push(...nilai.flatMap((v) => v.split(/\s+/)).filter((t) => !TOKEN_AUTOCOMPLETE.includes(t)).map((t) => url + ':' + t));
            await ctx.close();
        }
        check('A4 semua token autocomplete di halaman formulir sah', tidakSah.length === 0, tidakSah.join(','));
    }

    // ---------------------------------------------------------------- A5 dashboard HP
    console.log('\n# A5 dashboard peserta: kartu Program aktif di layar pertama HP, tidak ada isi yang hilang');
    {
        const ISI = ['Halo,', 'Dashboard siswa', 'Jam belajar', 'Progres rata-rata', 'Jelajahi program baru', 'Lihat program yang selesai', 'Buka pusat bantuan', 'Belajar sekarang', 'Tambah program', 'Langkah berikutnya', 'Aksi cepat', 'Riwayat belajar', 'Lanjutkan belajar'];
        // Kartu "Program aktif" kini DI BAWAH kartu ringkas "Kelas prioritas" (tinjauan butir 6), jadi cukup dimulai di dalam layar pertama portrait
        // (dulu y=763 di 360x640; awal HEAD-1: y=323). Tombol belajarnya sendiri dijamin oleh kartu ringkas (di bawah).
        for (const [w, h, maksY, minLihat] of [[360, 640, 600, 30], [390, 844, 600, 100], [640, 360, 520, -200]]) {
            const { ctx, page } = await buka(browser, '/dashboard', { w, h, peran: 'student' });
            const m = await page.evaluate(() => {
                const a = document.querySelector('#program-aktif');
                const r = a.getBoundingClientRect();
                const doc = document.scrollingElement;
                const main = document.querySelector('main');
                return { atas: Math.round(r.top), tinggiLayar: innerHeight, lebarDoc: doc.scrollWidth, lebar: innerWidth, teks: document.body.textContent.replace(/\s+/g, ' '), header: getComputedStyle(document.querySelector('main header')).display };
            });
            check(`A5 ${w}x${h}: #program-aktif dimulai di y <= ${maksY} px (dulu 763 px di 360x640)${minLihat > 0 ? ` dan minimal ${minLihat} px-nya terlihat di layar pertama` : ''}`, m.atas <= maksY && (minLihat <= 0 || m.atas <= m.tinggiLayar - minLihat), `y=${m.atas}, layar ${m.tinggiLayar}`);
            check(`A5 ${w}x${h}: <header> menjadi display: contents di HP`, m.header === 'contents', m.header);
            check(`A5 ${w}x${h}: tidak ada gulir mendatar`, m.lebarDoc <= m.lebar, `${m.lebarDoc}/${m.lebar}`);
            const hilang = ISI.filter((t) => !m.teks.includes(t));
            check(`A5 ${w}x${h}: seluruh isi dashboard masih ada`, hilang.length === 0, hilang.join(','));
            await ctx.close();
        }
        // Kartu ringkas "Kelas prioritas" (tinjauan butir 6): tombol belajar TERLIHAT PENUH di layar pertama HP portrait; hanya di bawah md.
        for (const [w, h] of [[320, 568], [360, 640], [390, 844]]) {
            const { ctx, page } = await buka(browser, '/dashboard', { w, h, peran: 'student' });
            const m = await page.evaluate(() => {
                const k = document.querySelector('[data-kelas-ringkas]'); const a = k && k.querySelector('a');
                if (!a) return null; const r = a.getBoundingClientRect(); const rk = k.getBoundingClientRect();
                return { atas: Math.round(r.top), bawah: Math.round(r.bottom), tinggi: Math.round(r.height), kartuAtas: Math.round(rk.top), teks: a.textContent.trim(), tinggiLayar: innerHeight, href: a.getAttribute('href') };
            });
            check(`A5 ${w}x${h}: tombol kartu "Kelas prioritas" terlihat PENUH di layar pertama (y ${m && m.atas}-${m && m.bawah} <= ${h})`, !!m && m.atas >= 0 && m.bawah <= h, JSON.stringify(m));
            check(`A5 ${w}x${h}: tombol kartu ringkas >= 44 px, teks "Lanjutkan kelas", menuju kelas`, !!m && m.tinggi >= 44 && m.teks === 'Lanjutkan kelas' && /\/courses\/[^/]+\/learn$/.test(m.href), JSON.stringify(m));
            await ctx.close();
        }
        for (const [w, h] of [[768, 1024], [1024, 768], [1440, 900]]) {
            const { ctx, page } = await buka(browser, '/dashboard', { w, h, peran: 'student' });
            const d = await page.evaluate(() => { const k = document.querySelector('[data-kelas-ringkas]'); return k ? getComputedStyle(k).display : 'tidak ada'; });
            check(`A5 ${w}x${h}: kartu ringkas disembunyikan dari md ke atas (display: none)`, d === 'none', d);
            await ctx.close();
        }
        // Urutan visual di HP: sapaan -> kartu ringkas -> Program aktif -> kotak angka -> tombol -> Program selesai.
        {
            const { ctx, page } = await buka(browser, '/dashboard', { w: 390, h: 844, peran: 'student' });
            const y = await page.evaluate(() => {
                const t = (s) => { const e = document.evaluate(s, document, null, 9, null).singleNodeValue; return e ? Math.round(e.getBoundingClientRect().top + scrollY) : null; };
                return { sapaan: t('//h1'), ringkas: t('//*[@data-kelas-ringkas]'), aktif: t('//*[@id="program-aktif"]'), angka: t('//p[normalize-space()="Jam belajar"]'), tombol: t('//a[normalize-space()="Jelajahi program baru"]'), selesai: t('//*[@id="program-selesai"]') };
            });
            check('A5 390x844: urutan visual sapaan < kartu ringkas < Program aktif < angka < tombol < Program selesai', y.sapaan < y.ringkas && y.ringkas < y.aktif && y.aktif < y.angka && y.angka < y.tombol && y.tombol < y.selesai, JSON.stringify(y));
            await ctx.close();
        }
        // md ke atas: tata letak lama (header bergaya kartu, di atas Program aktif; blok sederhana, bukan flex/contents).
        for (const [w, h] of [[768, 1024], [1024, 768], [1440, 900]]) {
            const { ctx, page } = await buka(browser, '/dashboard', { w, h, peran: 'student' });
            const m = await page.evaluate(() => {
                const hd = document.querySelector('main header'); const r = hd.getBoundingClientRect(); const a = document.querySelector('#program-aktif').getBoundingClientRect();
                const akar = hd.parentElement;
                return { display: getComputedStyle(hd).display, akar: getComputedStyle(akar).display, headerBawah: Math.round(r.bottom), aktifAtas: Math.round(a.top), kartu: getComputedStyle(hd).borderRadius };
            });
            check(`A5 ${w}x${h}: <header> kembali berupa kartu block di atas Program aktif`, m.display === 'block' && m.akar === 'block' && m.headerBawah <= m.aktifAtas && parseFloat(m.kartu) >= 20, JSON.stringify(m));
            await ctx.close();
        }
    }

    // ---------------------------------------------------------------- A6 nama aksesibel dan target sentuh
    console.log('\n# A6 nama aksesibel (aria-label) dan target sentuh');
    {
        const halaman = [['beranda', '/', null], ['katalog', '/courses', null], ['tentang', '/about', null], ['bantuan', '/help-center', null], ['masuk', '/login', null], ['dashboard', '/dashboard', 'student'], ['profil', '/profile', 'student'], ['admin', '/admin/dashboard', 'admin']];
        for (const [w, h] of [[360, 640], [1440, 900]]) {
            for (const [nama, url, peran] of halaman) {
                const { ctx, page } = await buka(browser, url, { w, h, peran, jeda: 300 });
                const m = await page.evaluate(UKUR);
                check(`A6 ${w}x${h} ${nama}: tombol/tautan ikon tanpa nama = 0`, m.noname.length === 0, m.noname.join(' | '));
                await ctx.close();
            }
        }
        // Tombol ikon utama >= 44 px di HP.
        const sh = await buka(browser, '/dashboard', { w: 360, h: 640, peran: 'student' });
        const u = await sh.page.evaluate(() => {
            const ukur = (s) => { const e = document.querySelector(s); if (!e) return null; const r = e.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; };
            const cta = [...document.querySelectorAll('#program-aktif a')].filter((a) => /Lanjutkan belajar|Tambah program/.test(a.innerText)).map((a) => Math.round(a.getBoundingClientRect().height));
            return { hamburger: ukur('button[aria-label="Buka menu navigasi"]'), lonceng: ukur('button[aria-label^="Notifikasi"]'), avatar: ukur('button[aria-label="Menu akun"]'), cta, tinggiBar: Math.round(document.querySelector('header').getBoundingClientRect().height) };
        });
        check('A6 360x640 hamburger dan lonceng 44x44 px', u.hamburger && u.lonceng && u.hamburger[0] >= 44 && u.hamburger[1] >= 44 && u.lonceng[0] >= 44 && u.lonceng[1] >= 44, JSON.stringify(u));
        check('A6 360x640 avatar >= 24 px', u.avatar && Math.min(...u.avatar) >= 24, JSON.stringify(u.avatar));
        check('A6 360x640 CTA "Lanjutkan belajar"/"Tambah program" >= 44 px', u.cta.length >= 2 && u.cta.every((x) => x >= 44), JSON.stringify(u.cta));
        await sh.page.click('button[aria-label="Buka menu navigasi"]');
        await sh.page.waitForTimeout(500);
        const tutup = await sh.page.evaluate(() => { const e = document.querySelector('button[aria-label="Tutup menu navigasi"]'); const r = e.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; });
        check('A6 360x640 sidebar terbuka: tombol "Tutup menu navigasi" 44x44 px', tutup[0] >= 44 && tutup[1] >= 44, tutup.join('x'));
        // Menu akun: aria-expanded mengikuti keadaan panel (pengganti aria-haspopup yang dibuang).
        await sh.page.click('button[aria-label="Tutup menu navigasi"]');
        await sh.page.waitForTimeout(400);
        const ex = [];
        ex.push(await sh.page.getAttribute('button[aria-label="Menu akun"]', 'aria-expanded'));
        await sh.page.click('button[aria-label="Menu akun"]');
        ex.push(await sh.page.getAttribute('button[aria-label="Menu akun"]', 'aria-expanded'));
        await sh.page.locator('div.fixed.inset-0.z-10[x-show="dropdownOpen"]').click({ position: { x: 20, y: 400 } });   // lapisan transparan layar penuh menutup panel
        await sh.page.waitForTimeout(400);
        ex.push(await sh.page.getAttribute('button[aria-label="Menu akun"]', 'aria-expanded'));
        check('A6 360x640 tombol Menu akun: aria-expanded false -> true -> false mengikuti panel', ex.join(',') === 'false,true,false', ex.join(','));
        await sh.ctx.close();
        // Sidebar ADMIN (survivor mutasi A3: sebelumnya hanya sidebar peserta yang diukur).
        {
            const ad = await buka(browser, '/admin/dashboard', { w: 360, h: 640, peran: 'admin' });
            await ad.page.click('button[aria-label="Buka menu navigasi"]');
            await ad.page.waitForTimeout(500);
            const t2 = await ad.page.evaluate(() => { const e = document.querySelector('aside button[aria-label="Tutup menu navigasi"], button[aria-label="Tutup menu navigasi"]'); const r = e.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; });
            check('A6 360x640 sidebar admin terbuka: tombol "Tutup menu navigasi" 44x44 px', t2[0] >= 44 && t2[1] >= 44, t2.join('x'));
            await ad.ctx.close();
        }
        // Desktop: bilah atas tidak bergeser oleh padding tambahan (tinggi bilah atas peserta di 1440).
        const dk = await buka(browser, '/dashboard', { w: 1440, h: 900, peran: 'student' });
        const hb = await dk.page.evaluate(() => Math.round(document.querySelector('header').getBoundingClientRect().height));
        check('A6 1440x900 tinggi bilah atas tetap 73 px (tidak bergeser)', hb === 73, hb);
        await dk.ctx.close();
        // Masuk: "Lupa Kata Sandi?" dan "Ingat saya" 44 px di HP tanpa menggeser baris.
        const ms = await buka(browser, '/login', { w: 360, h: 640 });
        const lp = await ms.page.evaluate(() => { const a = [...document.querySelectorAll('a')].find((x) => /Lupa Kata Sandi/.test(x.innerText)); const l = document.querySelector('label[for=remember_me]'); const ra = a.getBoundingClientRect(), rl = l.getBoundingClientRect(); return { lupa: Math.round(ra.height), ingat: Math.round(rl.height), baris: Math.round(a.parentElement.getBoundingClientRect().height) }; });
        check('A6 360x640 masuk: "Lupa Kata Sandi?" dan "Ingat saya" setinggi 44 px, tinggi baris tetap 28 px (20 + pt-2, margin negatif mengimbangi)', lp.lupa >= 44 && lp.ingat >= 44 && lp.baris === 28, JSON.stringify(lp));
        await ms.ctx.close();
    }

    // ---------------------------------------------------------------- A7 tautan About
    console.log('\n# A7 tautan About di navbar peserta dan admin');
    {
        for (const [nama, url, peran] of [['peserta', '/dashboard', 'student'], ['admin', '/admin/dashboard', 'admin']]) {
            const { ctx, page } = await buka(browser, url, { w: 1440, h: 900, peran });
            // Navbar peserta berlabel "Tentang Kami" sejak paket bahasa peserta; navbar admin tetap "About".
            const label = peran === 'student' ? 'Tentang Kami' : 'About';
            const href = await page.evaluate((lb) => { const a = [...document.querySelectorAll('header a')].find((x) => x.innerText.trim() === lb); return a ? a.getAttribute('href') : null; }, label);
            check(`A7 navbar ${nama}: ${label} menuju /about (bukan #)`, href === BASE + '/about' || href === '/about', href);
            await page.click(`header a:text-is("${label}")`);
            await page.waitForLoadState('load');
            check(`A7 navbar ${nama}: mengklik ${label} membuka halaman Tentang`, new URL(page.url()).pathname === '/about', page.url());
            await ctx.close();
        }
    }

    // ---------------------------------------------------------------- A8 identitas
    console.log('\n# A8 identitas situs: favicon.ico sah, apple-touch-icon 180 px, theme-color di semua layout');
    {
        const ico = await fetch(BASE + '/favicon.ico');
        const b = Buffer.from(await ico.arrayBuffer());
        const entri = b.length >= 6 ? b.readUInt16LE(4) : 0;
        check('A8 GET /favicon.ico: 200, tidak kosong, tipe ikon', ico.status === 200 && b.length > 0 && /icon/.test(ico.headers.get('content-type') || ''), `${ico.status} ${b.length} byte ${ico.headers.get('content-type')}`);
        check('A8 favicon.ico: kepala ICO sah dengan >= 2 entri PNG', b.readUInt16LE(0) === 0 && b.readUInt16LE(2) === 1 && entri >= 2 && b.indexOf(Buffer.from([0x89, 0x50, 0x4e, 0x47])) > 0, `entri ${entri}`);
        const ap = await fetch(BASE + '/apple-touch-icon.png');
        const pb = Buffer.from(await ap.arrayBuffer());
        check('A8 GET /apple-touch-icon.png: 200, PNG 180x180', ap.status === 200 && pb.readUInt32BE(16) === 180 && pb.readUInt32BE(20) === 180, `${ap.status} ${pb.length} byte ${pb.readUInt32BE(16)}x${pb.readUInt32BE(20)}`);
        const layout = [['layouts/symposium (beranda)', '/', null], ['layouts/symposium (katalog)', '/courses', null], ['layouts/program', '/courses/full-stack-web-dev-react-node', null], ['layouts/guest', '/forgot-password', null], ['auth/login', '/login', null], ['auth/register', '/register', null], ['layouts/user', '/dashboard', 'student'], ['layouts/admin', '/admin/dashboard', 'admin']];
        if (CERT) layout.push(['layouts/symposium (validasi sertifikat)', '/certificate/validate/' + CERT, null]);
        for (const [nama, url, peran] of layout) {
            const { ctx, page, status } = await buka(browser, url, { peran, jeda: 100 });
            const h = await page.evaluate(() => ({
                icon: [...document.querySelectorAll('link[rel="icon"],link[rel="shortcut icon"]')].map((l) => l.getAttribute('rel') + ' ' + l.getAttribute('href')),
                apple: document.querySelectorAll('link[rel="apple-touch-icon"]').length,
                tema: [...document.querySelectorAll('meta[name="theme-color"]')].map((m) => m.content),
            }));
            check(`A8 ${nama}: tepat satu ikon tab (favicon.ico), satu apple-touch-icon, theme-color #8C1C1C`, status === 200 && h.icon.length === 1 && /favicon\.ico/.test(h.icon[0]) && h.apple === 1 && h.tema.length === 1 && h.tema[0].toUpperCase() === '#8C1C1C', JSON.stringify(h));
            await ctx.close();
        }
    }
}

// ================================================================ KELOMPOK B (gambar responsif; validasi sertifikat bundel PDF.js)
// B1 HP: nol permintaan gambar hero (tak tampil di HP) dan bobot halaman di bawah ambang instruksi; B2 desktop: srcset memilih kandidat yang benar di
// 1024/1280/1440/1920 (DPR 1 dan 2) dan HP (about1); B3 lazy: gambar bawah lipatan baru diminta saat didekati; B4 selisih piksel desktop (butuh BASE_SEBELUM);
// B5 validasi sertifikat: PDF.js dari bundel lokal (tanpa CDN), tajam di DPR 2 dan 3, malas, galat ramah + Coba lagi, putar layar, formulir.
const HERO = /\/images\/hero\/(hero1|hero2|hero22|hero3)(-\d+)?\.(png|jpe?g|webp)/;
const KB = (n) => Math.round(n / 1024);

/** Pantau respons asal sendiri (nama jalur, tipe, byte badan) dan permintaan ke host luar. */
function pantau(page) {
    const rs = []; const tunda = []; const luar = [];
    page.on('request', (r) => { if (!r.url().startsWith(BASE)) luar.push(r.url()); });
    page.on('response', (r) => {
        if (!r.url().startsWith(BASE)) return;
        // body() menggantung bila peramban membatalkan aliran (mis. PDF.js memotong respons PDF kelas yang diminta bertahap): batasi 4 dtk, pakai content-length.
        const ukuran = Promise.race([r.body().then((b) => b.length), new Promise((res) => setTimeout(() => res(Number(r.headers()['content-length'] || 0)), 4000))]).catch(() => 0);
        tunda.push(ukuran.then((byte) => rs.push({ jalur: new URL(r.url()).pathname, tipe: r.headers()['content-type'] || '', byte, status: r.status() })));
    });
    return { rs, luar, selesai: () => Promise.all(tunda) };
}
const guliran = (page) => page.evaluate(async () => { for (let y = 0; y < document.documentElement.scrollHeight; y += 400) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 40)); } window.scrollTo(0, 0); });

/** Kandidat srcset yang seharusnya dipilih: terkecil dengan lebar >= (lebar slot x DPR), selain itu terbesar.
 *  Hero di <picture>: slot = sisi terpanjang kotak TAMPIL (900x672 beranda, 900x900 tentang, kolom 672x852 masuk/daftar: object-cover menutup sisi terpanjang),
 *  diukur dari geometri, BUKAN dari naturalWidth: naturalWidth diturunkan dari `sizes` yang justru diuji, sehingga nilai `sizes` yang salah akan
 *  selalu "konsisten" (sirkular; survivor mutasi G8). Gambar lain (about1, contact): slot = naturalWidth (sourceSize terevaluasi). */
const KANDIDAT = (dpr) => {
    const hasil = [];
    for (const img of document.images) {
        if (!/symposium/.test(img.currentSrc || '')) continue;
        // srcset ada di <img> (about1) atau di <source> yang menghasilkan currentSrc (hero di <picture>).
        const sumber = img.parentElement && img.parentElement.tagName === 'PICTURE' ? [...img.parentElement.querySelectorAll('source')].find((x) => (x.getAttribute('srcset') || '').includes(img.currentSrc.split('/').pop())) : null;
        const ss = sumber ? sumber.getAttribute('srcset') : img.getAttribute('srcset');
        if (!ss || !/\s\d+w/.test(ss)) continue;
        const cand = ss.split(',').map((x) => x.trim().split(/\s+/)).map(([u, w]) => [u, parseInt(w, 10)]).sort((a, b) => a[1] - b[1]);
        const kotak = img.getBoundingClientRect();
        const slot = sumber ? Math.round(Math.max(kotak.width, kotak.height)) : img.naturalWidth;
        const perlu = slot * dpr;
        const harus = (cand.find((c) => c[1] >= perlu - 1) || cand[cand.length - 1])[0];
        const nama = (u) => new URL(u, location.href).pathname.split('/').pop();
        hasil.push({ img: nama(img.currentSrc), harus: nama(harus), slot, perlu: Math.round(perlu) });
    }
    return hasil;
};

async function kelompokB(browser) {
    // ---------------------------------------------------------------- B1 HP: nol gambar hero, bobot halaman
    console.log('\n# B1 HP: gambar khusus desktop TIDAK diunduh (T9) dan bobot halaman di bawah ambang (T10)');
    const AMBANG = { '/': 900, '/about': 900, '/login': 350, '/register': 350 };
    for (const [w, h] of [[360, 640], [390, 844]]) {
        for (const [url, batas] of Object.entries(AMBANG)) {
            const c = await konteks(browser, w, h, { dpr: 3 });
            const p = await c.newPage();
            const m = pantau(p);
            await p.goto(BASE + url, { waitUntil: 'load' });
            await guliran(p);
            await p.waitForTimeout(600);
            await m.selesai();
            const hero = m.rs.filter((r) => HERO.test(r.jalur));
            const total = m.rs.reduce((a, r) => a + r.byte, 0);
            check(`B1 ${w}x${h} ${url}: nol permintaan hero1/hero2/hero22/hero3 (png, jpeg, webp)`, hero.length === 0, hero.map((r) => r.jalur).join(', '));
            check(`B1 ${w}x${h} ${url}: bobot ${KB(total)} KB < ${batas} KB (byte badan asal sendiri, tanpa font/pihak ketiga; APP_DEBUG=true: livewire.js 350 KB)`, total < batas * 1024, `${KB(total)} KB`);
            const gambarBesar = m.rs.filter((r) => /\.(png|jpe?g)$/i.test(r.jalur) && r.byte > 150 * 1024);
            check(`B1 ${w}x${h} ${url}: tidak ada PNG/JPEG > 150 KB yang diunduh`, gambarBesar.length === 0, gambarBesar.map((r) => `${r.jalur} ${KB(r.byte)} KB`).join(', '));
            if (url === '/about') {
                const wp = m.rs.filter((r) => /about1-\d+\.webp|contact-526\.webp/.test(r.jalur));
                check(`B1 ${w}x${h} /about: gambar bawah lipatan berupa WebP (about1, contact) dan asli JPEG tidak diminta`, wp.length === 2 && !m.rs.some((r) => /about1\.jpeg|contact\.jpg/.test(r.jalur)), wp.map((r) => r.jalur.split('/').pop()).join(', '));
            }
            await c.close();
        }
    }

    {
        // Probe umum: gambar yang TIDAK dirender (tersembunyi) tetapi diminta. Sebelum L-16c: hero1 (beranda), hero2 (tentang), hero3 (masuk), hero22 (daftar).
        const HALAMAN = [['beranda', '/', null], ['katalog', '/courses', null], ['tentang', '/about', null], ['bantuan', '/help-center', null], ['masuk', '/login', null], ['daftar', '/register', null],
            ['lupa sandi', '/forgot-password', null], ['privasi', '/kebijakan-privasi', null], ['program', '/courses/full-stack-web-dev-react-node', null], ['checkout', '/checkout/graphic-design-masterclass', null],
            ['dashboard', '/dashboard', 'student'], ['profil', '/profile', 'student'], ['admin dashboard', '/admin/dashboard', 'admin']];
        if (CERT) HALAMAN.push(['validasi sertifikat', '/certificate/validate/' + CERT, null]);
        const bocor = [];
        for (const [nama, url, peran] of HALAMAN) {
            const ctx = await konteks(browser, 360, 640, { dpr: 1 });
            if (peran) await ctx.addCookies((await masuk(browser, peran)).cookies);
            const page = await ctx.newPage();
            const m = pantau(page);
            await page.goto(BASE + url, { waitUntil: 'load' });
            await page.waitForTimeout(400);
            await m.selesai();
            const tersembunyi = await page.evaluate(() => [...document.images].filter((i) => { const r = i.getBoundingClientRect(); return (r.width === 0 || r.height === 0 || getComputedStyle(i).display === 'none' || (!i.offsetParent && getComputedStyle(i).position !== 'fixed')) && i.currentSrc && !/^data:/.test(i.currentSrc); }).map((i) => new URL(i.currentSrc).pathname));
            for (const t of tersembunyi) if (m.rs.some((r) => r.jalur === t)) bocor.push(`${nama}: ${t}`);
            await ctx.close();
        }
        check(`B1 360x640: tidak ada <img> tersembunyi yang tetap diunduh di ${HALAMAN.length} halaman (publik, peserta, admin)`, bocor.length === 0, bocor.join(' | '));
    }

    // ---------------------------------------------------------------- B2 desktop: srcset memilih kandidat yang benar, bentuk WebP
    console.log('\n# B2 desktop dan tablet: <picture> memakai WebP, srcset/sizes memilih kandidat yang benar');
    const LAYAR = [[1024, 768, 1], [1280, 800, 1], [1440, 900, 1], [1440, 900, 2], [1920, 1080, 1]];
    for (const [w, h, dpr] of LAYAR) {
        for (const [url, asli] of [['/', 'hero1'], ['/about', 'hero2'], ['/login', 'hero3'], ['/register', 'hero22']]) {
            const c = await konteks(browser, w, h, { dpr });
            const p = await c.newPage();
            const m = pantau(p);
            await p.goto(BASE + url, { waitUntil: 'load' });
            await p.waitForTimeout(300);
            await m.selesai();
            const k = await p.evaluate(KANDIDAT, dpr);
            const hero = k.find((x) => x.img.startsWith(asli + '-')) || null;
            const wp = m.rs.filter((r) => HERO.test(r.jalur));
            check(`B2 ${w}x${h}@${dpr} ${url}: ${asli} tampil sebagai WebP dan hanya SATU kandidat yang diunduh`, !!hero && /\.webp$/.test(hero.img) && wp.length === 1 && /\.webp$/.test(wp[0].jalur) && /image\/webp/.test(wp[0].tipe), `${hero ? hero.img : 'tidak ada'} (${wp.map((r) => r.jalur.split('/').pop() + ' ' + KB(r.byte) + ' KB ' + r.tipe).join(', ')})`);
            check(`B2 ${w}x${h}@${dpr} ${url}: kandidat terpilih sesuai sizes (slot ${hero ? hero.slot : '?'} px x ${dpr} = ${hero ? hero.perlu : '?'} px)`, !!hero && hero.img === hero.harus, hero ? `${hero.img} (seharusnya ${hero.harus})` : '');
            check(`B2 ${w}x${h}@${dpr} ${url}: berkas asli (PNG/JPEG) tidak diunduh di peramban yang mendukung WebP`, !m.rs.some((r) => HERO.test(r.jalur) && !/\.webp$/.test(r.jalur)));
            await c.close();
        }
    }
    {
        // Kotak tampil hero tidak berubah akibat <picture> (tata letak desktop sama): ukuran img = 900x672 (hero1), 900x900 (hero2), kolom kanan 672x852 di 1440x900.
        const ukur = async (url, sel, w = 1440, h = 900) => { const c = await konteks(browser, w, h); const p = await c.newPage(); await p.goto(BASE + url, { waitUntil: 'load' }); const r = await p.evaluate((s) => { const e = document.querySelector(s); const b = e.getBoundingClientRect(); return [Math.round(b.width), Math.round(b.height)]; }, sel); await c.close(); return r; };
        const a = await ukur('/', 'picture img[src^="https"], picture img');
        check('B2 1440x900 beranda: kotak hero1 900x672 (sama dengan sebelum <picture>)', a[0] === 900 && a[1] === 672, a.join('x'));
        const b = await ukur('/about', 'picture img');
        check('B2 1440x900 tentang: kotak hero2 900x900', b[0] === 900 && b[1] === 900, b.join('x'));
        const l = await ukur('/login', 'picture img');
        check('B2 1440x900 masuk: kolom gambar 672x852 (object-cover mengisi)', l[0] === 672 && l[1] === 852, l.join('x'));
        const g = await ukur('/register', 'picture img');
        check('B2 1440x900 daftar: kolom gambar 672x852', g[0] === 672 && g[1] === 852, g.join('x'));
    }
    {
        // HP: gambar bawah lipatan tentang (srcset tanpa picture): kandidat sesuai slot dan DPR.
        for (const [w, h, dpr] of [[360, 640, 3], [390, 844, 3], [768, 1024, 2], [1440, 900, 1]]) {
            const c = await konteks(browser, w, h, { dpr });
            const p = await c.newPage();
            await p.goto(BASE + '/about', { waitUntil: 'load' });
            await guliran(p);
            await p.waitForTimeout(400);
            const k = (await p.evaluate(KANDIDAT, dpr)).find((x) => x.img.startsWith('about1-'));
            check(`B2 ${w}x${h}@${dpr} /about: about1 memilih kandidat sesuai slot (${k ? k.slot : '?'} px x ${dpr})`, !!k && k.img === k.harus, k ? `${k.img} (seharusnya ${k.harus})` : 'tidak termuat');
            await c.close();
        }
    }

    // ---------------------------------------------------------------- B3 lazy
    console.log('\n# B3 gambar bawah lipatan: loading=lazy (baru diminta saat didekati), hero tidak lazy');
    {
        const c = await konteks(browser, 360, 640, { dpr: 3 });
        const p = await c.newPage();
        const m = pantau(p);
        await p.goto(BASE + '/about', { waitUntil: 'load' });
        await p.waitForTimeout(500);
        await m.selesai();
        const awal = m.rs.filter((r) => /about1-|contact-526/.test(r.jalur)).length;
        const atribut = await p.evaluate(() => [...document.querySelectorAll('img')].filter((i) => /about1-|contact-526/.test(i.getAttribute('src') || '')).map((i) => [i.getAttribute('loading'), i.getAttribute('width') && i.getAttribute('height') ? 'ukuran' : 'tanpa ukuran']));
        check('B3 /about 360x640: about1 dan contact bertanda loading=lazy dan punya width/height', atribut.length === 2 && atribut.every((a) => a[0] === 'lazy' && a[1] === 'ukuran'), JSON.stringify(atribut));
        // Chromium tanpa informasi jenis jaringan memakai ambang lazy 3000 px, jadi gambar di y=3046 dan 3202 sudah diminta saat muat (bukan galat).
        // "Baru diminta saat didekati" pada jaringan 4G (ambang 1250 px) tidak dapat dibuktikan di sini: unverified. Yang dibuktikan: atribut + properti DOM.
        const prop = await p.evaluate(() => [...document.querySelectorAll('img')].filter((i) => /about1-|contact-526/.test(i.getAttribute('src') || '')).map((i) => i.loading));
        check('B3 /about 360x640: properti DOM img.loading = lazy untuk about1 dan contact', prop.length === 2 && prop.every((x) => x === 'lazy'), `${JSON.stringify(prop)}; diminta saat muat: ${awal} (ambang lazy Chromium tanpa info jaringan 3000 px)`);
        await guliran(p);
        await p.waitForTimeout(500);
        await m.selesai();
        check('B3 /about 360x640: setelah digulir ke bawah kedua gambar diminta (tidak rusak)', m.rs.filter((r) => /about1-|contact-526/.test(r.jalur)).length === 2);
        const rusak = await p.evaluate(() => [...document.images].filter((i) => i.complete && i.naturalWidth === 0 && /symposium/.test(i.currentSrc)).map((i) => i.currentSrc));
        check('B3 /about 360x640: tidak ada gambar simposium yang gagal dimuat', rusak.length === 0, rusak.join(', '));
        await c.close();
        const d = await konteks(browser, 1440, 900);
        const q = await d.newPage();
        await q.goto(BASE + '/', { waitUntil: 'load' });
        const heroLazy = await q.evaluate(() => [...document.querySelectorAll('picture img')].map((i) => i.getAttribute('loading')));
        check('B3 beranda 1440: gambar hero tidak lazy', heroLazy.length >= 1 && heroLazy.every((x) => x !== 'lazy'), JSON.stringify(heroLazy));
        await d.close();
    }

    // ---------------------------------------------------------------- B4 selisih piksel desktop (opsional: BASE_SEBELUM = server dasar pada DB+storage yang sama)
    console.log('\n# B4 desktop tidak berubah: selisih piksel sebelum/sesudah (butuh BASE_SEBELUM)');
    if (process.env.BASE_SEBELUM) {
        const { spawnSync } = require('child_process');
        const tmp = fs.mkdtempSync(path.join(require('os').tmpdir(), 'l16c-px-'));
        const halaman = 'home,about,login,register,courses,help,forgot,program,dash,profile';
        for (const [nama, base] of [['sebelum', process.env.BASE_SEBELUM], ['sesudah', BASE]]) {
            const r = spawnSync(process.execPath, [path.join(__dirname, 'shoot.cjs'), base, path.join(tmp, nama), '1440x900,1280x800,1024x768', halaman], { env: process.env, encoding: 'utf8' });
            check(`B4 tangkapan ${nama} selesai tanpa galat`, r.status === 0 && /galat: 0/.test(r.stdout), (r.stdout || r.stderr).trim().split('\n').pop());
        }
        const j = path.join(tmp, 'hasil.json');
        spawnSync('python3', [path.join(__dirname, 'pixdiff.py'), path.join(tmp, 'sebelum'), path.join(tmp, 'sesudah'), '--tol', '16', '--common', '--json', j], { encoding: 'utf8' });
        const hasilPx = JSON.parse(fs.readFileSync(j, 'utf8')).files;
        const bergambar = /^(home|about|login|register)\.png$/;
        for (const f of hasilPx) {
            const [ukuran, nama] = f.file.split('/');
            if (bergambar.test(nama)) check(`B4 ${ukuran} ${nama}: halaman bergambar baru: piksel > 16/255 beda <= 0,2% (galat pengodean WebP, MAD <= 1)`, f.pct <= 0.2 && f.mad <= 1, `${f.pct}% MAD ${f.mad}`);
            else check(`B4 ${ukuran} ${nama}: halaman tanpa gambar baru: 0 piksel beda`, f.diff_px === 0 && f.status === 'SAMA', `${f.diff_px} px (${f.status})`);
        }
    } else {
        console.log('  (dilewati: isi BASE_SEBELUM=http://127.0.0.1:<port> untuk membandingkan dengan server dasar pada DB dan storage yang SAMA)');
    }

    // ---------------------------------------------------------------- B5 validasi sertifikat
    if (!CERT) { console.log('\n# B5 validasi sertifikat dilewati (isi CERT=<uuid>)'); return; }
    console.log('\n# B5 validasi sertifikat: PDF.js bundel Vite, tajam di layar 2x/3x, malas, galat ramah');
    const VAL = '/certificate/validate/' + CERT;
    const canvasInfo = (page) => page.evaluate(() => {
        const cv = document.querySelector('canvas');
        if (!cv) return null;
        const b = cv.getBoundingClientRect();
        const ctx = cv.getContext('2d');
        const px = ctx.getImageData(0, 0, cv.width, cv.height).data;
        let gelap = 0; for (let i = 0; i < px.length; i += 4 * 97) { if (px[i] + px[i + 1] + px[i + 2] < 600 && px[i + 3] > 0) gelap++; }
        return { attrW: cv.width, attrH: cv.height, cssW: b.width, cssH: b.height, tampil: b.width > 0 && getComputedStyle(cv).display !== 'none', gelap };
    });
    for (const [w, h, dpr] of [[390, 844, 3], [390, 844, 2], [360, 640, 1], [1440, 900, 1]]) {
        const c = await konteks(browser, w, h, { dpr });
        const p = await c.newPage();
        const m = pantau(p);
        const galat = []; p.on('pageerror', (e) => galat.push(e.message));
        await p.goto(BASE + VAL, { waitUntil: 'load' });
        await p.waitForSelector('canvas:visible', { timeout: 20000 }).catch(() => {});
        await p.waitForTimeout(300);
        await m.selesai();
        const k = await canvasInfo(p);
        const rasio = k ? k.attrW / k.cssW : 0;
        const harus = Math.min(dpr, 3);
        check(`B5 ${w}x${h}@${dpr}: kanvas pratinjau tampil dan berisi gambar (bukan kosong)`, !!k && k.tampil && k.gelap > 10, k ? `${k.attrW}x${k.attrH} piksel, berisi ${k.gelap} sampel non-latar` : 'tidak ada kanvas');
        check(`B5 ${w}x${h}@${dpr}: bitmap = ukuran CSS x min(DPR,3) (rasio ${harus})`, !!k && Math.abs(rasio - harus) < 0.03, k ? `${k.attrW}px / ${k.cssW.toFixed(1)} CSS px = ${rasio.toFixed(2)}` : '');
        check(`B5 ${w}x${h}@${dpr}: nol permintaan ke CDN (cdnjs) dan nol host luar untuk PDF.js`, !m.luar.some((u) => /cdnjs|jsdelivr|unpkg/.test(u)), m.luar.filter((u) => /cdnjs|jsdelivr|unpkg/.test(u)).join(', '));
        const bundel = m.rs.filter((r) => /\/build\/assets\/(pdf-|pdf\.worker|certificate-validate)/.test(r.jalur));
        check(`B5 ${w}x${h}@${dpr}: PDF.js, worker, dan entri datang dari /build/assets (asal sendiri) dan PDF dari rute sertifikat (200)`, bundel.length >= 3 && m.rs.some((r) => /\/certificate\/[0-9a-f-]+\/pdf$/.test(r.jalur) && r.status === 200 && /pdf/.test(r.tipe)), bundel.map((r) => r.jalur.split('/').pop()).join(', '));
        check(`B5 ${w}x${h}@${dpr}: tanpa galat JS`, galat.length === 0, galat.join(' | '));
        if (w === 390 && dpr === 3) {
            // Putar layar: lebar berubah, kanvas dirender ulang dengan rasio yang sama (ResizeObserver).
            await p.setViewportSize({ width: 844, height: 390 });
            await p.waitForTimeout(900);
            const k2 = await canvasInfo(p);
            check('B5 390x844@3 diputar ke 844x390: kanvas dirender ulang sesuai lebar baru dengan rasio 3', !!k2 && k2.cssW > k.cssW + 20 && Math.abs(k2.attrW / k2.cssW - 3) < 0.03 && k2.gelap > 10, k2 ? `${k.cssW.toFixed(0)} -> ${k2.cssW.toFixed(0)} CSS px; rasio ${(k2.attrW / k2.cssW).toFixed(2)}` : 'tidak ada kanvas');
            const dok = await p.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);
            check('B5 sesudah diputar: halaman tidak melebar ke samping', dok);
        }
        await c.close();
    }
    {
        // Malas: halaman tanpa pratinjau memuat entri kecil saja; chunk PDF.js (458 KB) tidak diunduh.
        for (const [nama, url] of [['formulir kosong', '/certificate/validate'], ['hasil nomor (tersamarkan)', '/certificate/validate/LMS-2026-00001']]) {
            const c = await konteks(browser, 390, 844, { dpr: 3 });
            const p = await c.newPage();
            const m = pantau(p);
            await p.goto(BASE + url, { waitUntil: 'load' });
            await p.waitForTimeout(700);
            await m.selesai();
            const pdfjs = m.rs.filter((r) => /\/build\/assets\/pdf(-|\.worker)/.test(r.jalur));
            const entri = m.rs.filter((r) => /\/build\/assets\/certificate-validate-/.test(r.jalur));
            check(`B5 ${nama}: entri kecil dimuat tetapi PDF.js dan worker TIDAK diunduh`, entri.length === 1 && entri[0].byte < 8 * 1024 && pdfjs.length === 0, `entri ${entri.map((r) => KB(r.byte) + ' KB').join(',')}; pdf ${pdfjs.map((r) => r.jalur.split('/').pop()).join(',') || '-'}`);
            await c.close();
        }
    }
    {
        // Jalur formulir: ketik UUID dan periksa; hasil muncul lewat Livewire (bukan muat awal), entri sudah ada karena @push tak bersyarat.
        const c = await konteks(browser, 390, 844, { dpr: 3 });
        const p = await c.newPage();
        await p.goto(BASE + '/certificate/validate', { waitUntil: 'load' });
        await p.fill('input[type=text]', CERT);
        await p.click('button:has-text("Periksa Sertifikat")');
        await p.waitForSelector('canvas:visible', { timeout: 20000 }).catch(() => {});
        const k = await canvasInfo(p);
        check('B5 lewat formulir (UUID diketik): pratinjau muncul sesudah hasil dimuat Livewire, rasio 3', !!k && k.tampil && k.gelap > 10 && Math.abs(k.attrW / k.cssW - 3) < 0.03, k ? `${k.attrW}/${k.cssW.toFixed(1)}` : 'tidak ada kanvas');
        await c.close();
    }
    {
        // Jalur galat: PDF gagal dimuat -> pesan ramah (bukan pesan mentah PDF.js) + Coba lagi (>= 44 px); cabut pemblokiran -> klik berhasil.
        let blok = true;
        const c = await konteks(browser, 390, 844, { dpr: 3, rute: async (cx) => cx.route(/\/certificate\/[0-9a-f-]+\/pdf$/, (r) => (blok ? r.fulfill({ status: 500, body: 'galat uji' }) : r.continue())) });
        const p = await c.newPage();
        await p.goto(BASE + VAL, { waitUntil: 'load' });
        await p.waitForSelector('text=Coba lagi', { state: 'visible', timeout: 20000 }).catch(() => {});
        const g = await p.evaluate(() => { const b = [...document.querySelectorAll('button')].find((x) => x.innerText.trim() === 'Coba lagi'); const e = [...document.querySelectorAll('p')].find((x) => /tidak dapat dimuat/.test(x.innerText)); return { tombol: b ? Math.round(b.getBoundingClientRect().height) : 0, pesan: e ? e.innerText : '', spinner: [...document.querySelectorAll('p')].some((x) => /Memuat Dokumen/.test(x.innerText) && x.offsetParent !== null) }; });
        check('B5 PDF gagal dimuat: pesan ramah, tombol Coba lagi >= 44 px, spinner berhenti', /Periksa koneksi lalu coba lagi/.test(g.pesan) && g.tombol >= 44 && !g.spinner && !/Unexpected|Missing PDF|HTTP/i.test(g.pesan), JSON.stringify(g));
        blok = false;
        await p.click('button:has-text("Coba lagi")');
        await p.waitForSelector('canvas:visible', { timeout: 20000 }).catch(() => {});
        const k = await canvasInfo(p);
        check('B5 sesudah pemblokiran dicabut, Coba lagi menampilkan pratinjau', !!k && k.tampil && k.gelap > 10 && k.attrW > 300, k ? `${k.attrW}x${k.attrH}` : 'tidak ada kanvas');
        await c.close();
    }
    {
        // Entri Vite sendiri gagal dimuat (jaringan putus): tidak boleh ada spinner abadi.
        const c = await konteks(browser, 390, 844, { rute: async (cx) => cx.route(/\/build\/assets\/certificate-validate-/, (r) => r.abort()) });
        const p = await c.newPage();
        await p.goto(BASE + VAL, { waitUntil: 'load' });
        await p.waitForTimeout(1200);
        const g = await p.evaluate(() => ({ spinner: [...document.querySelectorAll('p')].some((x) => /Memuat Dokumen/.test(x.innerText) && x.offsetParent !== null), pesan: [...document.querySelectorAll('p')].some((x) => /Muat ulang halaman/.test(x.innerText) && x.offsetParent !== null) }));
        check('B5 entri gagal dimuat: pesan "Muat ulang halaman" tampil dan spinner tidak abadi', !g.spinner && g.pesan, JSON.stringify(g));
        await c.close();
    }
    {
        // Nama aksesibel, target sentuh, dan tidak melebar di layar sempit.
        for (const [w, h] of [[320, 568], [360, 640], [390, 844]]) {
            const { ctx, page } = await buka(browser, '/certificate/validate/' + CERT, { w, h });
            await page.waitForSelector('canvas:visible', { timeout: 20000 }).catch(() => {});
            const r = await page.evaluate(UKUR);
            const bagikan = await page.evaluate(() => [...document.querySelectorAll('a[aria-label^="Bagikan"],a[aria-label^="Kirim"],button[aria-label="Salin tautan"]')].map((e) => { const b = e.getBoundingClientRect(); return [Math.round(b.width), Math.round(b.height)]; }));
            check(`B5 ${w}x${h}: tanpa tombol/tautan ikon tanpa nama (noname 0)`, r.noname.length === 0, r.noname.join(' | '));
            check(`B5 ${w}x${h}: enam tombol bagikan 44x44 (tidak gepeng) dan halaman tidak melebar`, bagikan.length === 6 && bagikan.every((x) => x[0] === 44 && x[1] === 44) && r.docW <= r.W, `${JSON.stringify(bagikan)} docW ${r.docW}/${r.W}`);
            await ctx.close();
        }
    }
}

// ---------------------------------------------------------------- B6 regresi: viewer PDF kelas (pdf-viewer.js tidak diubah, tetapi PDF.js-nya kini di chunk bersama)
// Fungsi sendiri supaya bisa dijalankan sendirian (KELOMPOK=B6) dan tidak ikut terhenti bila CERT tidak diisi.
async function kelompokB6(browser) {
    console.log('\n# B6 viewer PDF kelas tetap bekerja sesudah PDF.js pindah ke chunk bersama (pdf-viewer.js tidak diubah)');
    {
        const URL_PDF = '/courses/full-stack-web-dev-react-node/learn/materi-pdf-uji';
        for (const [w, h, dpr] of [[390, 844, 3], [1440, 900, 1]]) {
            const { ctx, page, galat } = await buka(browser, URL_PDF, { w, h, dpr, peran: 'student', jeda: 0 });
            const m = pantau(page);
            await page.reload({ waitUntil: 'load' });
            const siap = await page.waitForFunction(() => { const c = document.getElementById('pdf-canvas'); return c && c.width > 300 && !document.body.innerText.includes('Memuat'); }, null, { timeout: 25000 }).then(() => true).catch(() => false);
            await page.waitForTimeout(500);
            await m.selesai();
            const k = await page.evaluate(() => { const c = document.getElementById('pdf-canvas'); const b = c.getBoundingClientRect(); const px = c.getContext('2d').getImageData(0, 0, c.width, c.height).data; let tinta = 0; for (let i = 0; i < px.length; i += 4 * 97) if (px[i] + px[i + 1] + px[i + 2] < 600) tinta++; return { w: c.width, cssW: b.width, tinta }; });
            check(`B6 ${w}x${h}@${dpr}: halaman 1 PDF kelas dirender dengan bitmap = CSS x min(DPR,3) dan berisi teks`, siap && k.tinta > 10 && Math.abs(k.w / k.cssW - Math.min(dpr, 3)) < 0.05, `${k.w} px / ${k.cssW.toFixed(1)} CSS = ${(k.w / k.cssW).toFixed(2)}; sampel berisi ${k.tinta}`);
            const bundel = m.rs.filter((r) => /\/build\/assets\/(pdf-viewer|pdf-[A-Za-z0-9_-]{8}\.js|pdf\.worker)/.test(r.jalur));
            check(`B6 ${w}x${h}@${dpr}: pdf-viewer, chunk PDF.js bersama, dan worker dimuat dari /build/assets tanpa CDN`, bundel.length >= 3 && !m.luar.some((u) => /cdnjs|jsdelivr|unpkg/.test(u)), bundel.map((r) => r.jalur.split('/').pop()).join(', '));
            const halamanAwal = await page.evaluate(() => Number(document.querySelector('[x-text="currentPage"]').innerText));
            await page.click('button[\\@click="nextPage()"]').catch(async () => { await page.getByRole('button', { name: /Next|Berikutnya/i }).first().click(); });
            await page.waitForFunction((a) => Number(document.querySelector('[x-text="currentPage"]').innerText) === a + 1, halamanAwal, { timeout: 15000 }).catch(() => {});
            const halamanKini = await page.evaluate(() => Number(document.querySelector('[x-text="currentPage"]').innerText));
            check(`B6 ${w}x${h}@${dpr}: tombol Berikutnya pindah halaman (${halamanAwal} -> ${halamanKini}) dan tanpa galat JS`, halamanKini === halamanAwal + 1 && galat.length === 0, galat.join(' | '));
            await ctx.close();
        }
    }
}

(async () => {
    const browser = await chromium.launch();
    try {
        if (KELOMPOK.includes('A')) await kelompokA(browser);
        if (KELOMPOK.includes('B')) await kelompokB(browser);
        if (KELOMPOK.includes('B') || KELOMPOK.includes('B6')) await kelompokB6(browser);
    } finally {
        await browser.close();
    }
    console.log(`\nRINGKASAN: ${hasil.lulus} lulus, ${hasil.gagal} gagal`);
    process.exit(hasil.gagal === 0 ? 0 : 1);
})().catch((e) => { console.error(e); process.exit(2); });
