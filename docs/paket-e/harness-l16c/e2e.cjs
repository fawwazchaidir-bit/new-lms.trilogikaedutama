// Uji end-to-end L-16c (kerangka umum, gambar, formulir di HP) di Chromium + Playwright. MANDIRI: hanya butuh `playwright` dan server aplikasi
// uji yang sudah di-seed (lihat README.md). Semua host luar diblokir (font, CDN, YouTube, Midtrans, Google, Meta tidak dihubungi).
//
//   SANDI_UJI=... node e2e.cjs <BASE_URL>          atau   BASE=... SANDI_UJI=... node e2e.cjs
//   SANDI_UJI   kata sandi akun uji (student1@trilogika.id dan superadmin@trilogika.id); TIDAK ada di repo, hanya DB lokal uji.
//   CERT        (opsional) UUID sertifikat uji dari seed-l16.php ("CERT <uuid>"); bila ada, halaman validasi ikut diperiksa.
//   KELOMPOK    (opsional) huruf kelompok dipisah koma, mis. KELOMPOK=A,B. Bawaan: semua.
//
// Keluar dengan kode 0 bila semua asersi lulus, 1 bila ada yang gagal, 2 bila skrip crash. Mencetak "RINGKASAN: N lulus, M gagal".
//
// KELOMPOK A (pelaksana kerangka, formulir, identitas):
//   A1 tinggi layar (dvh menang atas vh di tiga layout), A2 preloader tidak menahan halaman, A3 isian >= 16 px di bawah lg (desktop tetap 14 px),
//   A4 papan ketik dan autocomplete, A5 dashboard HP (kartu Program aktif di layar pertama; semua isi ada; md ke atas tak berubah),
//   A6 nama aksesibel dan target sentuh, A7 tautan About, A8 identitas (favicon, apple-touch-icon, theme-color).
// KELOMPOK B (gambar responsif dan validasi sertifikat) ditambahkan di bawah penanda "KELOMPOK B" oleh bagian PR yang mengerjakannya.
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
        const js = await ukurPreloader('/dashboard', 'student', tahanJs(4000));
        // DCL tertunda 4 dtk (skrip modul app.js ditahan): batas 1,5 dtk + transisi 0,6 dtk + sedikit kelonggaran.
        check('A2 DCL tertunda 4 dtk: preloader hilang paling lama 1,5 dtk + 0,6 dtk transisi (<= 2,6 dtk)', js.removed !== null && js.removed >= 1500 && js.removed <= 2600, `hilang ${js.removed} ms, DCL ${js.dcl} ms`);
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
        for (const [w, h, maksY, minLihat] of [[360, 640, 340, 100], [390, 844, 340, 100], [640, 360, 300, 40]]) {
            const { ctx, page } = await buka(browser, '/dashboard', { w, h, peran: 'student' });
            const m = await page.evaluate(() => {
                const a = document.querySelector('#program-aktif');
                const r = a.getBoundingClientRect();
                const doc = document.scrollingElement;
                const main = document.querySelector('main');
                return { atas: Math.round(r.top), tinggiLayar: innerHeight, lebarDoc: doc.scrollWidth, lebar: innerWidth, teks: document.body.textContent.replace(/\s+/g, ' '), header: getComputedStyle(document.querySelector('main header')).display };
            });
            check(`A5 ${w}x${h}: #program-aktif dimulai di y <= ${maksY} px dan minimal ${minLihat} px-nya terlihat di layar pertama (dulu 763 px di 360x640)`, m.atas <= maksY && m.atas <= m.tinggiLayar - minLihat, `y=${m.atas}, layar ${m.tinggiLayar}`);
            check(`A5 ${w}x${h}: <header> menjadi display: contents di HP`, m.header === 'contents', m.header);
            check(`A5 ${w}x${h}: tidak ada gulir mendatar`, m.lebarDoc <= m.lebar, `${m.lebarDoc}/${m.lebar}`);
            const hilang = ISI.filter((t) => !m.teks.includes(t));
            check(`A5 ${w}x${h}: seluruh isi dashboard masih ada`, hilang.length === 0, hilang.join(','));
            await ctx.close();
        }
        // Urutan visual di HP: sapaan -> Program aktif -> kotak angka -> tombol -> Program selesai.
        {
            const { ctx, page } = await buka(browser, '/dashboard', { w: 390, h: 844, peran: 'student' });
            const y = await page.evaluate(() => {
                const t = (s) => { const e = document.evaluate(s, document, null, 9, null).singleNodeValue; return e ? Math.round(e.getBoundingClientRect().top + scrollY) : null; };
                return { sapaan: t('//h1'), aktif: t('//*[@id="program-aktif"]'), angka: t('//p[normalize-space()="Jam belajar"]'), tombol: t('//a[normalize-space()="Jelajahi program baru"]'), selesai: t('//*[@id="program-selesai"]') };
            });
            check('A5 390x844: urutan visual sapaan < Program aktif < angka < tombol < Program selesai', y.sapaan < y.aktif && y.aktif < y.angka && y.angka < y.tombol && y.tombol < y.selesai, JSON.stringify(y));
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
        await sh.ctx.close();
        // Desktop: bilah atas tidak bergeser oleh padding tambahan (tinggi bilah atas peserta di 1440).
        const dk = await buka(browser, '/dashboard', { w: 1440, h: 900, peran: 'student' });
        const hb = await dk.page.evaluate(() => Math.round(document.querySelector('header').getBoundingClientRect().height));
        check('A6 1440x900 tinggi bilah atas tetap 73 px (tidak bergeser)', hb === 73, hb);
        await dk.ctx.close();
        // Masuk: "Lupa Password?" dan "Ingat saya" 44 px di HP tanpa menggeser baris.
        const ms = await buka(browser, '/login', { w: 360, h: 640 });
        const lp = await ms.page.evaluate(() => { const a = [...document.querySelectorAll('a')].find((x) => /Lupa Password/.test(x.innerText)); const l = document.querySelector('label[for=remember_me]'); const ra = a.getBoundingClientRect(), rl = l.getBoundingClientRect(); return { lupa: Math.round(ra.height), ingat: Math.round(rl.height), baris: Math.round(a.parentElement.getBoundingClientRect().height) }; });
        check('A6 360x640 masuk: "Lupa Password?" dan "Ingat saya" setinggi 44 px, tinggi baris tetap 28 px (20 + pt-2, margin negatif mengimbangi)', lp.lupa >= 44 && lp.ingat >= 44 && lp.baris === 28, JSON.stringify(lp));
        await ms.ctx.close();
    }

    // ---------------------------------------------------------------- A7 tautan About
    console.log('\n# A7 tautan About di navbar peserta dan admin');
    {
        for (const [nama, url, peran] of [['peserta', '/dashboard', 'student'], ['admin', '/admin/dashboard', 'admin']]) {
            const { ctx, page } = await buka(browser, url, { w: 1440, h: 900, peran });
            const href = await page.evaluate(() => { const a = [...document.querySelectorAll('header a')].find((x) => x.innerText.trim() === 'About'); return a ? a.getAttribute('href') : null; });
            check(`A7 navbar ${nama}: About menuju /about (bukan #)`, href === BASE + '/about' || href === '/about', href);
            await page.click('header a:text-is("About")');
            await page.waitForLoadState('load');
            check(`A7 navbar ${nama}: mengklik About membuka halaman Tentang`, new URL(page.url()).pathname === '/about', page.url());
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
// Ditambahkan oleh bagian PR yang mengerjakan gambar dan validasi sertifikat. Bentuk: async function kelompokB(browser) { ... } lalu daftarkan di utama().
async function kelompokB(browser) {
    void browser;
}

(async () => {
    const browser = await chromium.launch();
    try {
        if (KELOMPOK.includes('A')) await kelompokA(browser);
        if (KELOMPOK.includes('B')) await kelompokB(browser);
    } finally {
        await browser.close();
    }
    console.log(`\nRINGKASAN: ${hasil.lulus} lulus, ${hasil.gagal} gagal`);
    process.exit(hasil.gagal === 0 ? 0 : 1);
})().catch((e) => { console.error(e); process.exit(2); });
