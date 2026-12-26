// L-16c: tangkapan layar SET halaman untuk membandingkan SEBELUM dan SESUDAH (pixdiff.py). Hanya untuk server uji lokal.
//
//   SANDI_UJI=... node shoot.cjs <BASE_URL> <KELUARAN> [ukuran,ukuran,...] [halaman,halaman,...]
//   ukuran bawaan 1440x900,1280x800,1024x768; halaman bawaan semua (home, about, courses, help, login, register, forgot, dash, profile, adash, ...).
//   CERT=<uuid> menambah halaman validasi sertifikat. Berkas: <KELUARAN>/<ukuran>/<halaman>.png (halaman penuh).
//
// Dibuat deterministik: animasi dimatikan, caret disembunyikan, tunggu preloader hilang, semua <img> selesai. Halaman DIGULIR sampai bawah lalu
// kembali ke atas sebelum dipotret, supaya gambar loading="lazy" di bawah lipatan ikut termuat (tanpa ini selisih palsu 3-4% pada halaman bergambar).
// Host luar diblokir (font Google tidak termuat; sama di sebelum dan sesudah, jadi tetap sebanding).
// Pembanding: python3 pixdiff.py <KELUARAN-sebelum> <KELUARAN-sesudah> [--tol N] [--diff-dir D]
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const BASE = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OUT = path.resolve(process.argv[3] || 'tangkapan');
const SIZES = (process.argv[4] || '1440x900,1280x800,1024x768').split(',');
const ONLY = process.argv[5] ? process.argv[5].split(',') : null;
const SANDI = process.env.SANDI_UJI;
const CERT = process.env.CERT || '';
const AKUN = { student: 'student1@trilogika.id', admin: 'superadmin@trilogika.id' };
if (!SANDI) { console.error('SANDI_UJI belum diisi.'); process.exit(2); }

const HALAMAN = [
    ['home', '/', null], ['about', '/about', null], ['courses', '/courses', null], ['help', '/help-center', null], ['login', '/login', null], ['register', '/register', null],
    ['forgot', '/forgot-password', null], ['certform', '/certificate/validate', null], ['program', '/courses/full-stack-web-dev-react-node', null], ['checkout', '/checkout/graphic-design-masterclass', null],
    ['dash', '/dashboard', 'student'], ['profile', '/profile', 'student'], ['payment', '/payment/TRX-UJI1', 'student'],
    ['adash', '/admin/dashboard', 'admin'], ['acourses', '/admin/courses', 'admin'], ['aedit', '/admin/courses/1/edit', 'admin'], ['ausers', '/admin/users', 'admin'], ['atrx', '/admin/transactions', 'admin'],
];
if (CERT) HALAMAN.push(['certval', '/certificate/validate/' + CERT, null]);

(async () => {
    const browser = await chromium.launch();
    const sesi = {};
    const masuk = async (peran) => {
        if (sesi[peran]) return sesi[peran];
        const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
        const page = await ctx.newPage();
        await page.goto(BASE + '/login', { waitUntil: 'load' });
        await page.fill('input[name=email]', AKUN[peran]);
        await page.fill('input[name=password]', SANDI);
        await page.press('input[name=password]', 'Enter');
        await page.waitForURL((u) => !u.pathname.includes('login'), { timeout: 20000 }).catch(() => {});
        sesi[peran] = await ctx.storageState();
        await ctx.close();
        return sesi[peran];
    };
    let n = 0, galat = 0;
    for (const ukuran of SIZES) {
        const [w, h] = ukuran.split('x').map(Number);
        fs.mkdirSync(path.join(OUT, ukuran), { recursive: true });
        for (const [nama, url, peran] of HALAMAN) {
            if (ONLY && !ONLY.includes(nama)) continue;
            const mobile = w <= 700 || h <= 400;
            const ctx = await browser.newContext({ viewport: { width: w, height: h }, isMobile: mobile, hasTouch: mobile, reducedMotion: 'reduce', locale: 'id-ID' });
            await ctx.route((u) => !u.href.startsWith(BASE), (r) => r.abort());
            if (peran) await ctx.addCookies((await masuk(peran)).cookies);
            const page = await ctx.newPage();
            try {
                const r = await page.goto(BASE + url, { waitUntil: 'load', timeout: 25000 });
                await page.evaluate(async () => {
                    for (let y = 0; y < document.documentElement.scrollHeight; y += 400) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 60)); }
                    window.scrollTo(0, 0);
                    await Promise.all([...document.images].filter((i) => !i.complete).map((i) => new Promise((res) => { i.addEventListener('load', res); i.addEventListener('error', res); setTimeout(res, 4000); })));
                });
                await page.waitForSelector('#preloader', { state: 'detached', timeout: 6000 }).catch(() => {});
                await page.waitForTimeout(500);
                await page.screenshot({ path: path.join(OUT, ukuran, nama + '.png'), fullPage: true, animations: 'disabled', caret: 'hide' });
                if (r.status() !== 200) { galat++; console.log('  bukan 200:', ukuran, nama, r.status()); }
                n++;
            } catch (e) { galat++; console.log('  GALAT', ukuran, nama, String(e.message).slice(0, 80)); }
            await ctx.close();
        }
    }
    await browser.close();
    console.log(`${n} tangkapan layar di ${OUT}; galat: ${galat}`);
})().catch((e) => { console.error(e); process.exit(2); });
