#!/usr/bin/env node
// Harness L-16b: tangkapan layar BUKTI SEBELUM/SESUDAH untuk dokumen dan PR (bukan pemeriksaan lulus/gagal; itu tugas e2e.cjs dan e2e-pdf.cjs).
// HANYA untuk server lokal dengan database uji (APP_ENV=local). Kata sandi uji dibaca dari SANDI_UJI; tidak ada kata sandi di berkas ini.
//
//   node docs/paket-e/harness-l16b/bukti.cjs <BASE_URL> --urls <urls-b.json> --urls-pdf <urls-pdf.json> --uploads <direktori> --app <direktori-aplikasi>
//        --awalan sebelum|sesudah --out <direktori> [--adegan pdf,teks,tugas,akhir]
//
// Jalankan dua kali: terhadap server SEBELUM (checkout dasar 15fe595) dengan --awalan sebelum dan terhadap server SESUDAH dengan --awalan sesudah, pada DB
// dan storage yang SAMA tetapi SERIAL (adegan tugas/akhir mengubah data; seed-l16b.php dipanggil di awal dan akhir untuk mengembalikan peserta uji).
// Keluaran: <out>/<awalan>/<adegan>.png (piksel CSS, 1x) dan <out>/<awalan>/catatan.json (angka yang diukur pada tiap adegan). Adegan yang hanya ada
// di SESUDAH (Layar penuh, cubit, ketuk dua kali, kartu berkas, bilah kemajuan nyata) dilewati bila --awalan sebelum.
// Perakitan gambar gabungan JPEG: rakit-bukti.py.
'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawnSync } = require('child_process');
const L = require('../harness-l16a/lib.cjs');

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const opt = L.parseArgs();
const BASE = String(opt._[0] || '').replace(/\/$/, '');
if (!BASE || !opt.urls || !opt['urls-pdf'] || !opt.uploads || !opt.app) {
  console.error('Pakai: node bukti.cjs <BASE_URL> --urls <urls-b.json> --urls-pdf <urls-pdf.json> --uploads <dir> --app <dir> --awalan sebelum|sesudah --out <dir> [--adegan pdf,teks,tugas,akhir]');
  process.exit(2);
}
const AWALAN = String(opt.awalan || 'sesudah');
const ADA = AWALAN === 'sesudah';
const APP = path.resolve(String(opt.app));
const UP = path.resolve(String(opt.uploads));
const URLS_B = String(opt.urls);
const HAL = { ...L.muatHalaman(URLS_B), ...L.muatHalaman(String(opt['urls-pdf'])) };
const OUT = path.join(path.resolve(String(opt.out || path.join(os.tmpdir(), 'l16b-bukti-gambar'))), AWALAN);
fs.mkdirSync(OUT, { recursive: true });
const ADEGAN = opt.adegan ? String(opt.adegan).split(',') : ['pdf', 'teks', 'tugas', 'akhir'];
const catatan = {};
const SEL_HARIAN = 'input[type=file][wire\\:model="taskFile"]';
const SEL_KIRIM_HARIAN = 'form[wire\\:submit\\.prevent="submitTask"] button[type=submit]';

const simpan = (page, nama) => page.screenshot({ path: path.join(OUT, `${nama}.png`), scale: 'css' });
const catat = (kunci, nilai) => { catatan[kunci] = nilai; console.log(`${kunci}: ${JSON.stringify(nilai)}`); };

function aturUlang() {
  const r = spawnSync('php', [path.join(__dirname, 'seed-l16b.php'), APP, `--urls=${URLS_B}`], { encoding: 'utf8', env: process.env });
  if (r.status !== 0) throw new Error(`seed ulang gagal: ${(r.stderr || r.stdout).slice(0, 300)}`);
}

async function buka(browser, kunci, ukuran, ekstra = {}) {
  const def = HAL[kunci];
  if (!def) throw new Error(`halaman tak dikenal: ${kunci}`);
  const ctx = await L.konteksPengguna(browser, BASE, ukuran, def.siapa, { reducedMotion: 'reduce', ...ekstra });
  const page = await ctx.newPage();
  await page.goto(BASE + def.path, { waitUntil: 'load', timeout: 30000 });
  if (page.url().includes('/login')) throw new Error(`Diarahkan ke /login untuk ${def.siapa}: hapus ${L.STATE_DIR}.`);
  await L.tunggu(page);
  return { ctx, page };
}

/** Sentuhan nyata lewat CDP (Input.dispatchTouchEvent). Koordinat = piksel CSS. */
async function sentuhan(ctx, page) {
  const cdp = await ctx.newCDPSession(page);
  const kirim = (type, titik) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: titik });
  const t = (id, x, y) => ({ x: Math.round(x * 100) / 100, y: Math.round(y * 100) / 100, id, radiusX: 2, radiusY: 2, force: 0.5 });
  return {
    async ketuk(x, y) { await kirim('touchStart', [t(0, x, y)]); await dormir(30); await kirim('touchEnd', []); },
    async ketukDua(x, y) { await this.ketuk(x, y); await dormir(90); await this.ketuk(x, y); },
    async geser(x1, y1, x2, y2, langkah = 8, ms = 160) {
      await kirim('touchStart', [t(0, x1, y1)]);
      for (let i = 1; i <= langkah; i++) { await dormir(ms / langkah); await kirim('touchMove', [t(0, x1 + (x2 - x1) * i / langkah, y1 + (y2 - y1) * i / langkah)]); }
      await kirim('touchEnd', []);
    },
    async cubit(cx, cy, d0, d1, langkah = 10, ms = 220) {
      const titik = (d) => [t(0, cx - d / 2, cy), t(1, cx + d / 2, cy)];
      await kirim('touchStart', titik(d0));
      for (let i = 1; i <= langkah; i++) { await dormir(ms / langkah); await kirim('touchMove', titik(d0 + (d1 - d0) * i / langkah)); }
      await kirim('touchEnd', []);
    },
  };
}

// ------------------------------------------------------------------------------------------------ PDF
const keadaanPdf = (page) => page.evaluate(() => {
  const akar = document.querySelector('[x-data="pdfViewer()"]');
  const d = window.Alpine.$data(akar);
  const cv = document.getElementById('pdf-canvas');
  // SESUDAH: div.pdf-bar; SEBELUM: div.absolute.bottom-0 (bar kontrol lama)
  const bar = akar.querySelector('.pdf-bar') || akar.querySelector('div.absolute.bottom-0');
  const br = bar ? bar.getBoundingClientRect() : null;
  // tombol bar yang tampak dan TERJANGKAU sentuhan: elementFromPoint di tengah tombol harus tombol itu sendiri (atau isinya), bukan bar lain yang menutupinya
  const tombol = bar ? [...bar.querySelectorAll('button')].filter((b) => b.getClientRects().length > 0) : [];
  const terjangkau = tombol.filter((b) => {
    const r = b.getBoundingClientRect();
    const x = r.left + r.width / 2, y = r.top + r.height / 2;
    if (x < 0 || y < 0 || x > innerWidth || y > innerHeight) return false;
    const e = document.elementFromPoint(x, y);
    return !!e && (b === e || b.contains(e));
  }).length;
  return { hal: d.currentPage, total: d.totalPages, zoom: d.zoom, memuat: d.loading, layar: !!d.layarPenuh, cssW: Math.round(parseFloat(cv.style.width)), barAtas: br ? Math.round(br.top) : null, barBawah: br ? Math.round(br.bottom) : null, tombolBar: tombol.length, tombolTerjangkau: terjangkau, scrollY: Math.round(scrollY), H: innerHeight };
});
async function diam(page, ms = 8000) {
  const batas = Date.now() + ms;
  let k = await keadaanPdf(page);
  while (k.memuat && Date.now() < batas) { await dormir(50); k = await keadaanPdf(page); }
  await dormir(250);
  return keadaanPdf(page);
}
async function bukaPdf(browser, ukuran, kunci = 'pdf30') {
  const s = await buka(browser, kunci, ukuran);
  await s.page.waitForFunction(() => { const c = document.getElementById('pdf-canvas'); return c && c.width > 100; }, null, { timeout: 25000 });
  await dormir(500);
  s.sentuh = await sentuhan(s.ctx, s.page);
  s.k = await diam(s.page);
  return s;
}
const titikAman = (page) => page.evaluate(() => {
  const r = document.getElementById('pdf-canvas').getBoundingClientRect();
  const atas = Math.max(r.top, 60);
  return { x: Math.max(r.left, 0) + Math.min(r.width, innerWidth) / 2, y: Math.min(atas + 220, innerHeight - 180) };
});
const gulirKe = (page, y) => page.evaluate((v) => window.scrollTo({ top: v, behavior: 'instant' }), y).then(() => dormir(250));

async function adegansPdf(browser) {
  for (const u of ['360x640', '390x844', '320x568', '640x360']) {
    const s = await bukaPdf(browser, u);
    await simpan(s.page, `pdf-${u}-awal`);
    catat(`pdf-${u}-awal`, s.k);
    if (u === '360x640' || u === '390x844') {
      const p = await titikAman(s.page);
      await s.sentuh.geser(p.x + 100, p.y, p.x - 100, p.y);
      const k = await diam(s.page);
      await simpan(s.page, `pdf-${u}-geser`);
      catat(`pdf-${u}-setelah-geser-kiri-120px`, { halaman: k.hal, scrollY: k.scrollY });
    }
    if (u === '360x640' && ADA) {
      // geser berturut-turut sampai halaman terakhir, lalu kembali: PDF 30 halaman terbaca TANPA tombol
      let k = await diam(s.page);
      let n = k.hal - 1;   // geser awal ('geser') sudah memindahkan ke halaman 2: hitungan dimulai dari sana
      for (let i = 0; i < 40 && k.hal < k.total; i++) { const p = await titikAman(s.page); await s.sentuh.geser(p.x + 100, p.y, p.x - 100, p.y, 6, 80); k = await diam(s.page); n++; }
      await simpan(s.page, `pdf-${u}-halaman-terakhir`);
      catat('pdf-360x640-geser-kiri-sampai-akhir', { geser: n, halaman: k.hal, total: k.total });
      let m = 0;
      for (let i = 0; i < 40 && k.hal > 1; i++) { const p = await titikAman(s.page); await s.sentuh.geser(p.x - 100, p.y, p.x + 100, p.y, 6, 80); k = await diam(s.page); m++; }
      catat('pdf-360x640-geser-kanan-sampai-awal', { geser: m, halaman: k.hal });
    } else if (u === '360x640') {
      // SEBELUM: 29 geser kiri tidak mengganti halaman sama sekali
      let k = await diam(s.page);
      for (let i = 0; i < 29; i++) { const p = await titikAman(s.page); await s.sentuh.geser(p.x + 100, p.y, p.x - 100, p.y, 6, 80); }
      k = await diam(s.page);
      catat('pdf-360x640-29-geser-kiri', { halaman: k.hal, total: k.total });
    }
    await s.ctx.close();
  }
  if (!ADA) return;
  // gestur lain dan Layar penuh (hanya SESUDAH)
  let s = await bukaPdf(browser, '360x640');
  let p = await titikAman(s.page);
  await s.sentuh.ketukDua(p.x, p.y);
  let k = await diam(s.page);
  await simpan(s.page, 'pdf-360x640-ketuk-dua');
  catat('pdf-360x640-ketuk-dua', { zoom: k.zoom, halaman: k.hal });
  p = await titikAman(s.page);
  await s.sentuh.geser(p.x + 100, p.y, p.x - 100, p.y);
  k = await diam(s.page);
  await simpan(s.page, 'pdf-360x640-zoom-geser');
  catat('pdf-360x640-geser-saat-zoom-200', { zoom: k.zoom, halaman: k.hal });
  await s.sentuh.ketukDua(p.x, p.y);
  await diam(s.page);
  await s.sentuh.cubit(p.x, p.y, 70, 150);
  k = await diam(s.page);
  await simpan(s.page, 'pdf-360x640-cubit');
  catat('pdf-360x640-cubit-70-ke-150', { zoom: k.zoom, halaman: k.hal });
  await s.ctx.close();

  s = await bukaPdf(browser, '360x640');
  await gulirKe(s.page, 80);
  await s.page.locator('[aria-label="Layar penuh"]').first().tap();
  await dormir(700);
  k = await diam(s.page);
  await simpan(s.page, 'pdf-360x640-layar-penuh');
  catat('pdf-360x640-layar-penuh', { layar: k.layar, halaman: k.hal, riwayat: await s.page.evaluate(() => history.length) });
  // diputar miring saat terbuka
  await s.page.setViewportSize({ width: 640, height: 360 });
  await dormir(900);
  k = await diam(s.page);
  await simpan(s.page, 'pdf-640x360-layar-penuh');
  catat('pdf-640x360-layar-penuh', { layar: k.layar, barBawah: k.barBawah, H: k.H });
  await s.page.setViewportSize({ width: 360, height: 640 });
  await dormir(700);
  await s.page.evaluate(() => history.back());
  await dormir(700);
  k = await diam(s.page);
  catat('tombol-kembali-menutup-layar-penuh', { layar: k.layar, url: await s.page.evaluate(() => location.pathname) });
  await s.ctx.close();
}

// ------------------------------------------------------------------------------------------------ materi teks
async function adegansTeks(browser) {
  for (const u of ['320x568', '390x844']) {
    const { ctx, page } = await buka(browser, 'teks', u);
    await dormir(400);
    const gulirTabel = async (offset) => {
      await page.evaluate((o) => { const e = document.querySelector('article table'); e.scrollIntoView({ block: 'start', behavior: 'instant' }); window.scrollBy({ top: -o, behavior: 'instant' }); }, offset);
      await dormir(300);
    };
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    await gulirTabel(130);
    await simpan(page, `teks-${u}-tabel`);
    // yang menggulir ke samping: wadah terdekat di atas tabel yang lebih lebar daripada kotaknya (SESUDAH: div.tabel-gulir; SEBELUM: pembungkus luar L-16a)
    const m = await page.evaluate(() => {
      let e = document.querySelector('article table');
      while (e && !(e.scrollWidth > e.clientWidth + 1 && /(auto|scroll)/.test(getComputedStyle(e).overflowX))) e = e.parentElement;
      const awal = e ? e.scrollLeft : null;
      if (e) e.scrollTo({ left: 330, behavior: 'instant' });
      return {
        pembungkus: e ? (e.className || e.tagName).toString().slice(0, 60) : null, sw: e ? e.scrollWidth : null, cw: e ? e.clientWidth : null, awal, akhir: e ? e.scrollLeft : null,
        luar: (() => { const l = document.querySelector('[aria-label^="Isi materi"]'); return l ? { sw: l.scrollWidth, cw: l.clientWidth } : null; })(),
        docW: document.documentElement.scrollWidth, W: innerWidth, scrollX: Math.round(scrollX),
        judulKiri: Math.round(document.querySelector('article h1, article h2').getBoundingClientRect().left),
      };
    });
    await dormir(300);
    await simpan(page, `teks-${u}-tabel-digulir`);
    catat(`teks-${u}-tabel-digulir`, m);
    await page.evaluate(() => {
      let e = document.querySelector('article table');
      while (e && !(e.scrollWidth > e.clientWidth + 1 && /(auto|scroll)/.test(getComputedStyle(e).overflowX))) e = e.parentElement;
      if (e) e.scrollTo({ left: 0, behavior: 'instant' });
    });
    const t = await page.evaluate(() => {
      const a = [...document.querySelectorAll('article a')].sort((x, y) => y.textContent.length - x.textContent.length)[0];
      a.scrollIntoView({ block: 'center', behavior: 'instant' });
      const r = a.getBoundingClientRect();
      return { panjang: a.textContent.length, kanan: Math.round(r.right), W: innerWidth, ow: getComputedStyle(a).overflowWrap };
    });
    await dormir(300);
    await simpan(page, `teks-${u}-tautan`);
    catat(`teks-${u}-tautan-panjang`, t);
    await ctx.close();
  }
}

// ------------------------------------------------------------------------------------------------ tugas harian
const gulirZona = (page, selektor, offset = 100) => page.evaluate(([s, o]) => {
  const e = document.querySelector(s);
  e.closest('label, div').scrollIntoView({ block: 'start', behavior: 'instant' });
  window.scrollBy({ top: -o, behavior: 'instant' });
}, [selektor, offset]).then(() => dormir(350));

async function adegansTugas(browser) {
  const u = '390x844';
  const berkas = (n) => path.join(UP, n);
  // zona kosong
  let s = await buka(browser, 'tugas', u);
  await gulirZona(s.page, SEL_HARIAN);
  await simpan(s.page, `tugas-${u}-kosong`);
  const z = await s.page.evaluate((sel) => { const i = document.querySelector(sel); const r = i.closest('label, div').getBoundingClientRect(); return { zonaTinggi: Math.round(r.height), zonaLebar: Math.round(r.width), accept: i.getAttribute('accept'), capture: i.hasAttribute('capture') }; }, SEL_HARIAN);
  catat('tugas-390x844-zona', z);
  // foto dipilih (SEBELUM: tanpa umpan balik apa pun; SESUDAH: kartu nama, ukuran, pratinjau)
  await s.page.setInputFiles(SEL_HARIAN, berkas('foto-kecil.jpg'));
  await dormir(1800);
  await gulirZona(s.page, SEL_HARIAN);
  await simpan(s.page, `tugas-${u}-foto-dipilih`);
  if (!ADA) {
    // SEBELUM: baru saat Kirim ditekan berkas ditolak server (JPG bukan jenis yang diterima)
    await s.page.locator(SEL_KIRIM_HARIAN).click();
    await dormir(2000);
    await gulirZona(s.page, SEL_HARIAN);
    await simpan(s.page, `tugas-${u}-foto-kirim`);
    catat('tugas-390x844-foto-kirim', await s.page.evaluate(() => [...document.querySelectorAll('p.text-red-500')].filter((x) => x.offsetParent).map((x) => x.textContent.trim())));
  }
  await s.ctx.close();
  aturUlang();
  // galat jenis dan ukuran
  const galat = [['svg', 'gambar.svg'], ['heic', 'foto-sintetis.heic'], ['11mb', 'foto-11mb.jpg'], ['13mb', 'foto-13mb.jpg']];
  for (const [kode, nama] of galat) {
    s = await buka(browser, 'tugas', u);
    const t0 = Date.now();
    await s.page.setInputFiles(SEL_HARIAN, berkas(nama));
    if (ADA) await dormir(900);
    else {
      // SEBELUM: berkas dikirim utuh ke server; pesan baru muncul sesudah Kirim ditekan
      await dormir(nama.includes('13mb') ? 12000 : 4000);
      const kirim = s.page.locator(SEL_KIRIM_HARIAN);
      if (await kirim.isEnabled().catch(() => false)) { await kirim.click(); await dormir(2500); }
    }
    await gulirZona(s.page, SEL_HARIAN);
    await simpan(s.page, `tugas-${u}-galat-${kode}`);
    catat(`tugas-390x844-galat-${kode}`, { berkas: nama, galat: await s.page.evaluate(() => [...document.querySelectorAll('p[role=alert], p.text-red-500, p.text-red-600')].filter((x) => x.offsetParent).map((x) => x.innerText.trim())), ms: Date.now() - t0 });
    await s.ctx.close();
    aturUlang();
  }
  // kemajuan: PDF 4 MB dengan jaringan dibatasi 700 KB/s
  s = await buka(browser, 'tugas', u);
  await s.page.evaluate(() => {
    window.__pr = [];
    new MutationObserver(() => { const b = document.querySelector('[role=progressbar]'); if (b && b.offsetParent) window.__pr.push(Number(b.getAttribute('aria-valuenow'))); }).observe(document.body, { attributes: true, subtree: true, attributeFilter: ['aria-valuenow'] });
  });
  const cdp = await s.ctx.newCDPSession(s.page);
  await cdp.send('Network.enable');
  await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 100, downloadThroughput: 500000, uploadThroughput: 700000 });
  await s.page.setInputFiles(SEL_HARIAN, berkas('pdf-4mb.pdf'));
  if (ADA) await s.page.waitForFunction(() => (window.__pr || []).some((v) => v >= 40), null, { timeout: 30000 }).catch(() => {});
  else await dormir(2500);
  await gulirZona(s.page, SEL_HARIAN);
  await simpan(s.page, `tugas-${u}-kemajuan`);
  catat('tugas-390x844-kemajuan', { nilaiTerbaca: (await s.page.evaluate(() => window.__pr)).slice(-8), bilahTampak: await s.page.evaluate(() => { const b = document.querySelector('[role=progressbar]'); return !!(b && b.offsetParent); }) });
  await s.ctx.close();
  aturUlang();
}

// ------------------------------------------------------------------------------------------------ Tugas Akhir
async function adegansAkhir(browser) {
  for (const u of ['390x844', '1440x900']) {
    const hp = u === '390x844';
    for (const [kode, nama] of [['foto-dipilih', 'foto-kecil.jpg'], ['galat-13mb', 'foto-13mb.jpg'], ['galat-svg', 'gambar.svg']]) {
      if (!hp && kode !== 'foto-dipilih') continue;
      const s = await buka(browser, 'akhir', u);
      await s.page.getByRole('button', { name: /Kumpulkan Tugas Akhir/ }).click();
      await s.page.locator('#file-upload').waitFor({ state: 'attached' });
      if (kode === 'foto-dipilih' && hp) { await gulirZona(s.page, '#file-upload', 110); await simpan(s.page, `akhir-${u}-form`); }
      await s.page.setInputFiles('#file-upload', path.join(UP, nama));
      if (ADA) await dormir(1500);
      else {
        await dormir(kode === 'galat-13mb' ? 12000 : 3500);
        const kirim = s.page.locator('form:has(#file-upload) button[type=submit]');
        if (kode !== 'foto-dipilih' && await kirim.isEnabled().catch(() => false)) { await kirim.click(); await dormir(2500); }
      }
      if (hp) await gulirZona(s.page, '#file-upload', 110);
      await simpan(s.page, `akhir-${u}-${kode}`);
      catat(`akhir-${u}-${kode}`, { berkas: nama, galat: await s.page.evaluate(() => [...document.querySelectorAll('p[role=alert], p.text-red-500, p.text-red-600, .text-red-500')].filter((x) => x.offsetParent).map((x) => x.innerText.trim()).slice(0, 3)) });
      await s.ctx.close();
      aturUlang();
    }
  }
}

(async () => {
  const browser = await L.bukaBrowser();
  const mengubahData = ADEGAN.includes('tugas') || ADEGAN.includes('akhir');
  if (mengubahData) aturUlang();
  try {
    if (ADEGAN.includes('pdf')) await adegansPdf(browser);
    if (ADEGAN.includes('teks')) await adegansTeks(browser);
    if (ADEGAN.includes('tugas')) await adegansTugas(browser);
    if (ADEGAN.includes('akhir')) await adegansAkhir(browser);
  } finally {
    await browser.close();
    try { if (mengubahData) aturUlang(); } catch (e) { /* abaikan */ }
  }
  fs.writeFileSync(path.join(OUT, 'catatan.json'), JSON.stringify({ dasar: BASE, awalan: AWALAN, catatan }, null, 1));
  console.log(`tangkapan ditulis ke ${OUT}`);
})().catch((e) => { console.error(e); process.exit(1); });
