// Pustaka harness L-16a (Playwright). HANYA untuk server lokal dengan database uji (APP_ENV=local). Lihat README.md.
// Tidak ada kata sandi di berkas ini: kata sandi uji dibaca dari variabel lingkungan SANDI_UJI.
'use strict';

const { chromium } = require('playwright');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawnSync } = require('child_process');

const UA_ANDROID = 'Mozilla/5.0 (Linux; Android 13; Pixel 5) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';
const UA_DESKTOP = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

// Ukuran wajib (instruksi L-16, bagian 9). dpr = kerapatan piksel emulasi; lebar > tinggi = layar miring (640x360 dan 568x320 tepat 16:9;
// 740x360, 812x375, dan 844x390 lebih lebar dari 16:9 seperti HP nyata). 412x915 dan 480x854 menjaga ambang perbandingan hasil (480 px).
const UKURAN = {
  '320x568': { w: 320, h: 568, dpr: 2, hp: true },
  '360x640': { w: 360, h: 640, dpr: 2, hp: true },
  '390x844': { w: 390, h: 844, dpr: 3, hp: true },
  '412x915': { w: 412, h: 915, dpr: 2.625, hp: true },   // Pixel/Galaxy: lebar HP Android yang paling umum
  '480x854': { w: 480, h: 854, dpr: 2, hp: true },
  '568x320': { w: 568, h: 320, dpr: 2, hp: true },
  '640x360': { w: 640, h: 360, dpr: 2, hp: true },
  '740x360': { w: 740, h: 360, dpr: 2, hp: true },       // layar miring lebih lebar dari 16:9 (HP Android 20:9)
  '812x375': { w: 812, h: 375, dpr: 3, hp: true },       // iPhone X/11 Pro miring
  '844x390': { w: 844, h: 390, dpr: 3, hp: true },       // iPhone 12/13/14 miring
  '768x1024': { w: 768, h: 1024, dpr: 2, hp: true },
  '1024x768': { w: 1024, h: 768, dpr: 1, hp: false },
  '1280x800': { w: 1280, h: 800, dpr: 1, hp: false },
  '1440x900': { w: 1440, h: 900, dpr: 1, hp: false },
};

const STATE_DIR = path.join(os.tmpdir(), 'l16a-harness-state');
fs.mkdirSync(STATE_DIR, { recursive: true });

function sandi() {
  const s = (process.env.SANDI_UJI || '').trim();
  if (s.length < 12) {
    throw new Error('SANDI_UJI wajib diisi (minimal 12 karakter), sama dengan yang dipakai seed-l16a.php. Jangan menaruhnya di repo.');
  }
  return s;
}

function parseArgs(argv = process.argv.slice(2)) {
  const a = { _: [] };
  for (let i = 0; i < argv.length; i++) {
    const t = argv[i];
    if (t.startsWith('--')) {
      const k = t.slice(2);
      const nxt = argv[i + 1];
      if (nxt === undefined || nxt.startsWith('--')) a[k] = true;
      else { a[k] = nxt; i++; }
    } else a._.push(t);
  }
  return a;
}

function ukuran(kunci) {
  const u = UKURAN[kunci];
  if (!u) throw new Error(`ukuran tak dikenal: ${kunci} (pilih: ${Object.keys(UKURAN).join(', ')})`);
  return u;
}

/** Peta halaman dari seed-l16a.php (--urls). Kunci -> { siapa, path, ket }. */
function muatHalaman(berkas) {
  if (!fs.existsSync(berkas)) {
    throw new Error(`Berkas alamat halaman tidak ada: ${berkas}. Jalankan dulu: php docs/paket-e/harness-l16a/seed-l16a.php --urls=${berkas}`);
  }
  return JSON.parse(fs.readFileSync(berkas, 'utf8')).halaman;
}

async function bukaBrowser() {
  return chromium.launch();
}

/**
 * Konteks untuk satu ukuran. Semua permintaan ke luar BASE diblokir (font, CDN, analitik); iframe YouTube dijawab halaman hitam,
 * jadi video tampak hitam. Ini juga yang membuat `Sortable is not defined` dan galat jaringan sejenis muncul: galat sandbox yang dikenal.
 */
async function buatKonteks(browser, base, kunciUkuran, ekstra = {}) {
  const u = ukuran(kunciUkuran);
  const ctx = await browser.newContext({
    viewport: { width: u.w, height: u.h },
    deviceScaleFactor: u.dpr,
    isMobile: u.hp,
    hasTouch: u.hp,
    userAgent: u.hp ? UA_ANDROID : UA_DESKTOP,
    ...ekstra,
  });
  const origin = new URL(base).origin;
  await ctx.route((url) => !url.href.startsWith(origin) && !/^(data|blob|about):/.test(url.href), (r) => {
    const req = r.request();
    if (/youtube(-nocookie)?\.com|youtu\.be/.test(req.url()) && req.resourceType() === 'document') {
      return r.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><body style="margin:0;background:#000"></body>' });
    }
    return r.abort();
  });
  return ctx;
}

function berkasSesi(base, email) {
  return path.join(STATE_DIR, `${new URL(base).port || '80'}-${email.replace(/[^a-z0-9]/gi, '_')}.json`);
}

/** Masuk lewat formulir login dan simpan sesi (supaya tidak menembus batas laju login). Mengembalikan jalur storageState. */
async function masuk(browser, base, email) {
  const f = berkasSesi(base, email);
  if (fs.existsSync(f) && Date.now() - fs.statSync(f).mtimeMs < 30 * 60 * 1000) return f;
  const ctx = await buatKonteks(browser, base, '1440x900');
  const p = await ctx.newPage();
  await p.goto(`${base}/login`, { waitUntil: 'load' });
  await p.fill('input[name=email]', email);
  await p.fill('input[name=password]', sandi());
  await Promise.all([
    p.waitForURL((u) => !u.pathname.includes('/login'), { timeout: 20000 }).catch(() => {}),
    p.press('input[name=password]', 'Enter'),
  ]);
  const ok = !p.url().includes('/login');
  if (ok) await ctx.storageState({ path: f });
  await ctx.close();
  if (!ok) throw new Error(`LOGIN GAGAL untuk ${email}. Periksa SANDI_UJI dan bahwa seed-l16a.php sudah dijalankan pada DB yang sama.`);
  return f;
}

async function konteksPengguna(browser, base, kunciUkuran, email, ekstra = {}) {
  if (!email) return buatKonteks(browser, base, kunciUkuran, ekstra);
  const st = await masuk(browser, base, email);
  return buatKonteks(browser, base, kunciUkuran, { storageState: st, ...ekstra });
}

/** Tunggu Alpine dan Livewire siap, lalu beri jeda singkat agar tata letak mapan. */
async function tunggu(page, ms = 700) {
  await page.waitForFunction(() => (window.Alpine && window.Livewire) || !document.querySelector('[wire\\:id]'), null, { timeout: 15000 }).catch(() => {});
  await page.waitForLoadState('load').catch(() => {});
  await page.waitForTimeout(ms);
}

/** Buka halaman bernama (kunci di berkas alamat). Mengembalikan { ctx, page, galat, def }. */
async function bukaHalaman(browser, base, halaman, kunciUkuran, kunci, ekstra = {}) {
  const def = halaman[kunci];
  if (!def) throw new Error(`halaman tak dikenal: ${kunci}`);
  let ctx = await konteksPengguna(browser, base, kunciUkuran, def.siapa, ekstra);
  let page = await ctx.newPage();
  const galat = [];
  const pasang = (p) => {
    p.on('pageerror', (e) => galat.push(String(e.message).slice(0, 160)));
    p.on('console', (m) => { if (m.type() === 'error') galat.push(`console: ${m.text().slice(0, 160)}`); });
  };
  pasang(page);
  await page.goto(base + def.path, { waitUntil: 'load', timeout: 30000 });
  if (page.url().includes('/login') && def.siapa) {
    // sesi tersimpan kedaluwarsa: hapus lalu ulangi sekali
    try { fs.unlinkSync(berkasSesi(base, def.siapa)); } catch (e) { /* abaikan */ }
    await ctx.close();
    ctx = await konteksPengguna(browser, base, kunciUkuran, def.siapa, ekstra);
    page = await ctx.newPage();
    pasang(page);
    await page.goto(base + def.path, { waitUntil: 'load', timeout: 30000 });
  }
  await tunggu(page);
  return { ctx, page, galat, def };
}

/** Galat sandbox yang dikenal (CDN, font, YouTube diblokir): tidak dihitung. */
const GALAT_DIABAIKAN = /Failed to load resource|Sortable is not defined|net::ERR/;

function galatBaru(galat) {
  return [...new Set(galat.filter((e) => !GALAT_DIABAIKAN.test(e)))];
}

/**
 * Atur ulang SATU peserta ke keadaan awal (seed-l16a.php --reset). Butuh --app (direktori aplikasi) dan lingkungan basis data yang SAMA
 * dengan server (DB_*, APP_ENV=local); proses ini mewarisi lingkungan pemanggil.
 */
function aturUlangPeserta(app, email) {
  const skrip = path.join(__dirname, 'seed-l16a.php');
  const r = spawnSync('php', [skrip, app, `--reset=${email}`], { encoding: 'utf8', env: process.env });
  if (r.status !== 0) throw new Error(`reset gagal untuk ${email}: ${(r.stderr || r.stdout).slice(0, 300)}`);
  return r.stdout.trim();
}

module.exports = {
  chromium, UKURAN, STATE_DIR, sandi, parseArgs, ukuran, muatHalaman, bukaBrowser, buatKonteks, konteksPengguna, masuk, tunggu,
  bukaHalaman, galatBaru, aturUlangPeserta, berkasSesi, UA_ANDROID, UA_DESKTOP,
};
