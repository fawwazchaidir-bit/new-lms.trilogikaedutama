#!/usr/bin/env node
// Harness L-16b bagian A: viewer PDF kelas di HP (Chromium + Playwright, emulasi sentuh). Lihat README-pdf.md.
// HANYA untuk server lokal dengan database uji (APP_ENV=local). Kata sandi uji dibaca dari SANDI_UJI; tidak ada kata sandi di berkas ini.
//
//   node docs/paket-e/harness-l16b/e2e-pdf.cjs <BASE_URL> --urls /tmp/l16b-pdf-urls.json [--suite pdf,layar-penuh,tablet,desktop,shots]
//        [--sizes 320x568,360x640] [--out <direktori>] [--verbose] [--cepat] [--tanpaTunda]
//
// Suite:
//   pdf          layar HP (320x568, 360x640, 390x844, 412x915, 640x360, 568x320): tinggi mengikuti dokumen, bar kontrol terlihat dan terjangkau
//                (elementFromPoint) TANPA menggulir dan tepat di atas bar pelajaran, tombol >= 44 px, Hand Tool tersembunyi, geser, cubit, ketuk dua kali,
//                kembali ke atas dokumen, 30 halaman hanya dengan geser (360x640), kanvas tidak tersentuh pembaruan Livewire, MAX_PIXELS
//   layar-penuh  360x640 (lalu diputar 640x360): lapisan fixed, tinggi tempat dijaga, kunci gulir, fokus, riwayat (history.back dan goBack),
//                tombol X dan Escape (juga klik dua kali dan Escape beruntun: tidak keluar dari kelas), muat ulang saat terbuka, pembaruan Livewire saat
//                terbuka, inset aman (CDP)
//   tablet       768x1024 (sentuh, di bawah lg): tata letak HP, semua tombol bar >= 44 x 44 px dan terjangkau
//   desktop      1440x900, 1280x800, 1024x768: tidak berubah (viewer 85vh, bar absolute di dasar viewer, Hand Tool ada dan bekerja, tanpa Layar penuh)
//   shots        tangkapan layar desktop 1440x900/1280x800/1024x768 (pdf30, pdf30_p2, pdf1) ke <out>/desktop/<ukuran>/<adegan>.png untuk dibandingkan
//                SEBELUM vs SESUDAH dengan harness-l16c/pixdiff.py (nol piksel beda dituntut)
//
// --cepat melewati pembacaan 30 halaman (29 geser maju + 29 mundur, sekitar 20 dtk). Kode keluar 1 bila ada pemeriksaan yang gagal. Angka diukur dan dicetak, bukan hanya lulus/gagal.
'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const L = require('../harness-l16a/lib.cjs');

const SEMUA_SUITE = ['pdf', 'layar-penuh', 'tablet', 'desktop'];
const UKURAN_HP = ['320x568', '360x640', '390x844', '412x915', '640x360', '568x320'];
const UKURAN_DESKTOP = ['1440x900', '1280x800', '1024x768'];
const ZOOM_STEPS = [0.75, 1, 1.25, 1.5, 2, 3];
const MAX_PIXELS = 16000000;
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

const opt = L.parseArgs();
const BASE = String(opt._[0] || '').replace(/\/$/, '');
if (!BASE) {
  console.error('Pakai: node e2e-pdf.cjs <BASE_URL> --urls <berkas-urls.json> [--suite ...] [--sizes ...] [--out <dir>] [--verbose]');
  process.exit(2);
}
const HALAMAN = L.muatHalaman(String(opt.urls || path.join(os.tmpdir(), 'l16b-pdf-urls.json')));
const OUT = path.resolve(String(opt.out || path.join(os.tmpdir(), 'l16b-pdf-bukti')));
fs.mkdirSync(OUT, { recursive: true });
const SUITE = opt.suite ? String(opt.suite).split(',') : SEMUA_SUITE;
const UKURAN_DIPILIH = opt.sizes ? String(opt.sizes).split(',') : null;

// ------------------------------------------------------------------------------------------------ pelapor
const hasil = [];
let gagal = 0;
function cek(suite, nama, lulus, info = '') {
  hasil.push({ suite, nama, lulus: !!lulus, info: String(info) });
  if (!lulus) gagal++;
  if (!lulus || opt.verbose) console.log(`${lulus ? 'LULUS' : 'GAGAL'} [${suite}] ${nama}${info ? '  | ' + info : ''}`);
}

// ------------------------------------------------------------------------------------------------ pembantu halaman
/** Sentuhan nyata lewat CDP (Input.dispatchTouchEvent): pointerType 'touch', pointer: coarse = true. Koordinat = piksel CSS. */
async function sentuhan(ctx, page) {
  const cdp = await ctx.newCDPSession(page);
  const kirim = (type, titik) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: titik });
  const t = (id, x, y) => ({ x: Math.round(x * 100) / 100, y: Math.round(y * 100) / 100, id, radiusX: 2, radiusY: 2, force: 0.5 });
  return {
    cdp,
    async ketuk(x, y, tahan = 30) { await kirim('touchStart', [t(0, x, y)]); await dormir(tahan); await kirim('touchEnd', []); },
    async ketukDua(x, y, jeda = 90) { await this.ketuk(x, y); await dormir(jeda); await this.ketuk(x, y); },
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

const keadaan = (page) => page.evaluate(() => {
  const akar = document.querySelector('[x-data="pdfViewer()"]');
  const d = window.Alpine.$data(akar);
  const ct = akar.querySelector('[x-ref=container]');
  const cv = document.getElementById('pdf-canvas');
  return {
    hal: d.currentPage, total: d.totalPages, zoom: d.zoom, memuat: d.loading, meluap: d.meluap, layar: d.layarPenuh,
    cssW: parseFloat(cv.style.width), cssH: parseFloat(cv.style.height), bmpW: cv.width, bmpH: cv.height,
    sy: Math.round(scrollY), sl: Math.round(ct.scrollLeft), st: Math.round(ct.scrollTop), ta: getComputedStyle(ct).touchAction,
    atas: Math.round(ct.getBoundingClientRect().top * 10) / 10, vv: window.visualViewport.scale,
  };
});

async function diam(page, ms = 6000) {
  const batas = Date.now() + ms;
  let k = await keadaan(page);
  while (k.memuat && Date.now() < batas) { await dormir(40); k = await keadaan(page); }
  await dormir(60);
  return keadaan(page);
}

async function bukaPdf(browser, kunciUkuran, kunci = 'pdf30', ekstra = {}) {
  const def = HALAMAN[kunci];
  if (!def) throw new Error(`halaman tak dikenal: ${kunci}`);
  const ctx = await L.konteksPengguna(browser, BASE, kunciUkuran, def.siapa, ekstra);
  // Pergeseran tata letak (CLS) dikumpulkan sejak dokumen mulai dimuat: tanpa tempat yang dipesan, kanvas yang membesar saat PDF selesai digambar
  // menggeser seluruh halaman (Lighthouse seluler: CLS 0,38 sebelum perbaikan; kotak 85vh lama selalu 0).
  await ctx.addInitScript(() => {
    window.__cls = 0;
    try { new PerformanceObserver((l) => { for (const e of l.getEntries()) if (!e.hadRecentInput) window.__cls += e.value; }).observe({ type: 'layout-shift', buffered: true }); } catch (e) { /* peramban tanpa layout-shift */ }
  });
  // Di loopback PDF tiba dalam milidetik, jadi keadaan "kanvas kosong sebelum PDF.js selesai" tidak pernah sempat dicat dan CLS terlihat 0 walau tempatnya
  // tidak dipesan. Permintaan PERTAMA berkas PDF ditahan 1,5 dtk (seperti jaringan seluler) supaya keadaan itu benar-benar tampil dan teruji.
  let tunda = !opt.tanpaTunda;
  await ctx.route(/\/lesson-document\//, async (rute) => { if (tunda) { tunda = false; await dormir(1500); } await rute.continue(); });
  const page = await ctx.newPage();
  const galat = [];
  page.on('pageerror', (e) => galat.push(String(e.message).slice(0, 160)));
  page.on('console', (m) => { if (m.type() === 'error') galat.push(`console: ${m.text().slice(0, 160)}`); });
  await page.goto(BASE + def.path, { waitUntil: 'load', timeout: 30000 });
  if (page.url().includes('/login')) throw new Error(`Diarahkan ke /login untuk ${def.siapa}: sesi tersimpan kedaluwarsa atau SANDI_UJI salah (hapus ${L.STATE_DIR}).`);
  await L.tunggu(page);
  await page.waitForFunction(() => { const c = document.getElementById('pdf-canvas'); return c && c.width > 100; }, null, { timeout: 25000 });
  await dormir(500);
  await diam(page);
  return { ctx, page, galat, def };
}

/** Daerah dokumen yang terlihat di layar (di bawah header yang menempel, di atas bar kontrol): titik aman untuk gestur. */
const zona = (page) => page.evaluate(() => {
  const r = document.getElementById('pdf-canvas').getBoundingClientRect();
  const bar = document.querySelector('.pdf-bar').getBoundingClientRect();
  const hdr = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--kelas-header')) || 0;
  const atas = Math.max(r.top, hdr);
  const bawah = Math.min(r.bottom, bar.top, innerHeight);
  // Pada zoom > 100% kanvas lebih lebar dari layar: titik tengah horizontal diambil dari bagian kanvas yang terlihat.
  const kiri = Math.max(r.left, 0);
  const kanan = Math.min(r.right, innerWidth);
  return { x: (kiri + kanan) / 2, y: bawah > atas + 30 ? (atas + bawah) / 2 : atas + 15, lebar: r.width, atas, bawah };
});

const gulirKe = (page, y) => page.evaluate((v) => { window.scrollTo({ top: v, behavior: 'instant' }); }, y).then(() => dormir(200));

const dapatDigulir = (page) => page.evaluate(() => document.documentElement.scrollHeight - innerHeight);

// ------------------------------------------------------------------------------------------------ suite pdf
async function suitePdf(browser) {
  const ukuranList = (UKURAN_DIPILIH || UKURAN_HP).filter((k) => !/^(1440|1280|1024)x/.test(k));
  for (const kunciUkuran of ukuranList) {
    const u = L.ukuran(kunciUkuran);
    const miring = u.w > u.h;
    const S = `pdf ${kunciUkuran}`;
    const { ctx, page, galat } = await bukaPdf(browser, kunciUkuran);
    const sentuh = await sentuhan(ctx, page);

    // --- struktur dan bar kontrol
    const g = await page.evaluate(() => {
      const v = document.querySelector('.pdf-viewer');
      const ct = document.querySelector('.pdf-kontainer');
      const bar = document.querySelector('.pdf-bar');
      const pel = document.querySelector('[data-bar-pelajaran]');
      const rc = (e) => { const r = e.getBoundingClientRect(); return { y: r.top, b: r.bottom, h: r.height, w: r.width, x: r.left }; };
      // gulir bertingkat: elemen overflow auto/scroll yang isinya melebihi kotaknya (vertikal) di dalam atau sekitar viewer
      // (hanya yang melingkupi atau berada di dalam viewer: panel menu materi yang tertutup di luar layar bukan gulir bertingkat milik viewer)
      const bertingkat = [...document.querySelectorAll('*')].filter((e) => /(auto|scroll)/.test(getComputedStyle(e).overflowY) && e.scrollHeight > e.clientHeight + 2 && e !== document.documentElement && e !== document.body && (e.contains(v) || v.contains(e))).map((e) => e.className.toString().slice(0, 40));
      const leluhurOverflow = [];
      for (let n = bar.parentElement; n && n !== document.documentElement; n = n.parentElement) {
        const cs = getComputedStyle(n);
        if (cs.overflowX !== 'visible' || cs.overflowY !== 'visible') leluhurOverflow.push(`${n.tagName}.${String(n.className).slice(0, 30)}:${cs.overflowX}/${cs.overflowY}`);
      }
      const tombol = [...bar.querySelectorAll('button')].filter((b) => getComputedStyle(b).display !== 'none').map((b) => {
        const r = b.getBoundingClientRect();
        const el = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
        return { nama: b.getAttribute('aria-label') || b.getAttribute('title') || (b.textContent || '').trim(), w: Math.round(r.width), h: Math.round(r.height), terjangkau: !!el && (el === b || b.contains(el)), dalam: r.top >= 0 && r.bottom <= innerHeight, adaNama: !!((b.getAttribute('aria-label') || b.getAttribute('title') || b.textContent || '').trim()) };
      });
      const hand = [...bar.querySelectorAll('button')].find((b) => b.title === 'Alat Geser');
      const sr = [...bar.querySelectorAll('.max-sm\\:sr-only')].map((e) => ({ t: e.textContent.trim(), lebar: e.getBoundingClientRect().width }));
      return {
        viewer: rc(v), kontainer: { sh: ct.scrollHeight, ch: ct.clientHeight, cw: ct.clientWidth, pad: (parseFloat(getComputedStyle(ct).paddingLeft) || 0) + (parseFloat(getComputedStyle(ct).paddingRight) || 0) },
        overlayPE: getComputedStyle(document.querySelector('[x-show="loading && !error"]')).pointerEvents, bar: rc(bar), pel: pel ? rc(pel) : null, pelPos: pel ? getComputedStyle(pel).position : null,
        bertingkat, leluhurOverflow, tombol, hand: hand ? getComputedStyle(hand).display : 'tidak ada', coarse: matchMedia('(pointer: coarse)').matches,
        docW: document.documentElement.scrollWidth, W: innerWidth, H: innerHeight, sy: scrollY, vOverflow: getComputedStyle(v).overflow, vH: getComputedStyle(v).position,
        pdfBawah: document.querySelector('[x-data="pdfViewer()"]').style.getPropertyValue('--pdf-bawah'), sr,
      };
    });
    cek(S, 'pointer: coarse = true (emulasi sentuh)', g.coarse);
    const cls = await page.evaluate(() => window.__cls);
    cek(S, 'halaman tidak bergeser saat PDF selesai dimuat: CLS <= 0,02 (tempat A4 dipesan; tanpa itu 0,38)', cls <= 0.02, `CLS ${cls.toFixed(4)}`);
    cek(S, 'tinggi mengikuti dokumen: tidak ada gulir bertingkat di dalam kartu', g.kontainer.sh <= g.kontainer.ch + 1 && g.bertingkat.length === 0, `kontainer ${g.kontainer.sh}/${g.kontainer.ch}, area gulir vertikal: ${JSON.stringify(g.bertingkat)}`);
    const isi = g.kontainer.ch + g.bar.h + 2; // kontainer + bar + bingkai atas/bawah (1 px)
    cek(S, 'viewer tidak punya tinggi tetap: tinggi viewer = isi (kontainer + bar + bingkai)', Math.abs(g.viewer.h - isi) <= 1.5, `viewer ${g.viewer.h.toFixed(1)} px, isi ${isi.toFixed(1)} px (85vh akan ${(0.85 * u.h).toFixed(1)} px)`);
    cek(S, 'viewer tanpa overflow dan tanpa leluhur bar yang overflow (sticky hidup)', g.vOverflow === 'visible' && g.leluhurOverflow.length === 0, `viewer overflow=${g.vOverflow}; leluhur overflow: ${JSON.stringify(g.leluhurOverflow)}`);
    cek(S, 'bar kontrol terlihat di layar tanpa menggulir', g.sy === 0 && g.bar.y >= 0 && g.bar.b <= g.H + 0.5, `scrollY=${g.sy} bar y=${g.bar.y.toFixed(1)}..${g.bar.b.toFixed(1)} dari ${g.H}`);
    const dapat = g.tombol.filter((t) => t.terjangkau && t.dalam).length;
    cek(S, `semua tombol bar terjangkau sentuhan (elementFromPoint): ${g.tombol.length} tombol`, g.tombol.length === 5 && dapat === 5, `${dapat}/${g.tombol.length}: ${g.tombol.map((t) => `${t.nama}${t.terjangkau ? '' : '!'}`).join(', ')}`);
    if (g.pel && g.pelPos === 'sticky') {
      const celah = g.pel.y - g.bar.b;
      const menempel = g.viewer.b >= g.pel.y - 1; // viewer sampai ke bar pelajaran: bar PDF tertahan sticky tepat di atasnya
      cek(S, 'bar PDF tidak menyentuh bar pelajaran dan, bila viewer melewati layar, tepat di atasnya', celah >= -1 && (!menempel || Math.abs(celah) <= 1), `selisih bar PDF -> bar pelajaran = ${celah.toFixed(1)} px (viewer sampai ${g.viewer.b.toFixed(1)}, bar pelajaran ${g.pel.y.toFixed(1)}), --pdf-bawah=${g.pdfBawah}`);
    } else if (miring) {
      cek(S, 'HP miring: bar pelajaran tidak menempel, bar PDF menempel di dasar layar', g.pelPos === 'static' && Math.abs(g.bar.b - g.H) <= 1 && g.pdfBawah === '0px', `bar bawah=${g.bar.b.toFixed(1)} dari ${g.H}, bar pelajaran ${g.pelPos}, --pdf-bawah=${g.pdfBawah}`);
    }
    const kecil = g.tombol.filter((t) => t.h < 44);
    cek(S, 'semua tombol bar >= 44 px tinggi; Sebelumnya/Berikutnya/Layar penuh >= 44x44; zoom >= 36 lebar (44 di HP miring)', kecil.length === 0 && g.tombol.filter((t) => /Sebelumnya|Berikutnya|Layar penuh/.test(t.nama) ? t.w < 44 : t.w < (miring ? 44 : 36)).length === 0, g.tombol.map((t) => `${t.nama}:${t.w}x${t.h}`).join(' '));
    cek(S, 'Sebelumnya/Berikutnya punya nama aksesibel di layar sempit', g.tombol.every((t) => t.adaNama) && (u.w >= 640 || g.sr.length === 2), JSON.stringify(g.sr));
    cek(S, 'Hand Tool disembunyikan pada pointer: coarse', g.hand === 'none', `display=${g.hand}`);
    cek(S, 'overlay Loading tidak menelan sentuhan di HP (pointer-events: none)', g.overlayPE === 'none', `pointer-events=${g.overlayPE}`);
    cek(S, 'dokumen tidak bergeser ke samping', g.docW <= g.W, `scrollWidth ${g.docW} <= ${g.W}`);

    // --- ketajaman dan MAX_PIXELS pada zoom 100%
    const k0 = await keadaan(page);
    const rasio = k0.bmpW / k0.cssW;
    cek(S, 'kanvas tajam: bitmap/CSS = min(DPR, 3)', Math.abs(rasio - Math.min(u.dpr, 3)) <= 0.06, `rasio ${rasio.toFixed(2)} (DPR ${u.dpr}), kanvas CSS ${k0.cssW}x${k0.cssH}`);
    cek(S, 'kanvas selebar isi kontainer; padding kontainer 16 px di HP (bukan 32 px desktop)', g.kontainer.pad === 16 && Math.abs(k0.cssW - (g.kontainer.cw - g.kontainer.pad)) <= 1.5, `kanvas ${k0.cssW} px, kontainer ${g.kontainer.cw} px, padding ${g.kontainer.pad} px`);

    // --- gestur
    let z = await zona(page);
    const x0 = z.x + 60;
    await sentuh.geser(x0, z.y, x0 - 120, z.y); let k = await diam(page);
    cek(S, 'geser kiri 120 px -> halaman 2', k.hal === 2, `hal=${k.hal}`);
    z = await zona(page);
    await sentuh.geser(z.x - 60, z.y, z.x + 60, z.y); k = await diam(page);
    cek(S, 'geser kanan 120 px -> halaman 1', k.hal === 1, `hal=${k.hal}`);
    z = await zona(page);
    await sentuh.geser(z.x + 20, z.y, z.x - 20, z.y); k = await diam(page);
    cek(S, 'geser 40 px (di bawah ambang 60) tidak mengganti halaman', k.hal === 1, `hal=${k.hal}`);
    z = await zona(page);
    await sentuh.geser(z.x + 45, z.y + 35, z.x - 45, z.y - 35); k = await diam(page);
    cek(S, 'geser diagonal (-90, -70) tidak mengganti halaman', k.hal === 1, `hal=${k.hal}`);

    const sisa = await dapatDigulir(page);
    if (sisa > 120) {
      await gulirKe(page, 0); z = await zona(page);
      await sentuh.geser(z.x, Math.min(z.y + 100, u.h - 140), z.x, Math.max(z.y - 100, 60), 10, 200); await dormir(250); k = await keadaan(page);
      cek(S, 'geser vertikal menggulir HALAMAN web (tidak terkunci) dan tidak mengganti halaman', k.sy > 60 && k.hal === 1, `scrollY=${k.sy} hal=${k.hal}`);
      // pindah halaman dari posisi tergulir: atas dokumen kembali tepat di bawah header yang menempel
      await gulirKe(page, Math.min(sisa, 140)); z = await zona(page);
      const sebelum = await keadaan(page);
      await sentuh.geser(z.x + 60, z.y, z.x - 60, z.y); k = await diam(page);
      const header = await page.evaluate(() => parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--kelas-header')) || 0);
      cek(S, 'sesudah pindah halaman dari posisi tergulir: atas dokumen tepat di bawah header', k.hal === 2 && k.atas >= header - 1.5 && k.atas <= header + 17, `scrollY ${sebelum.sy} -> ${k.sy}; atas kontainer y=${k.atas} (header ${header})`);
      await sentuh.geser(z.x - 60, z.y, z.x + 60, z.y); await diam(page);
      await gulirKe(page, 0);
    } else {
      cek(S, 'halaman web tidak perlu bergulir (dokumen muat di layar), gulir vertikal tidak dapat diuji di ukuran ini', true, `sisa gulir ${sisa} px`);
    }

    // cubit: perbesar
    z = await zona(page);
    await sentuh.cubit(z.x, z.y, 60, 102); k = await diam(page); // skala 1,7: BUKAN langkah zoom; terdekat (skala logaritma) = 150%
    cek(S, 'cubit skala 1,7 dibulatkan ke langkah terdekat 150% (salah satu ZOOM_STEPS) dan dirender ulang tajam', ZOOM_STEPS.includes(k.zoom) && k.zoom === 1.5, `zoom=${k.zoom}, halaman web diperbesar? visualViewport.scale=${k.vv}`);
    const tajam = k.bmpW / k.cssW; const piksel = k.bmpW * k.bmpH;
    cek(S, 'setelah cubit: bitmap/CSS = min(DPR, 3) atau dibatasi MAX_PIXELS, dan kanvas <= MAX_PIXELS', (Math.abs(tajam - Math.min(u.dpr, 3)) <= 0.06 || piksel >= MAX_PIXELS * 0.97) && piksel <= MAX_PIXELS, `rasio ${tajam.toFixed(2)}, ${(piksel / 1e6).toFixed(2)} MP`);
    cek(S, 'di atas 100%: touch-action pan-x pan-y dan dokumen lebih lebar dari kontainer', k.meluap && k.ta === 'pan-x pan-y', `meluap=${k.meluap} touch-action=${k.ta}`);
    const hal0 = k.hal;
    z = await zona(page);
    await sentuh.geser(z.x + 60, z.y, z.x - 60, z.y); k = await diam(page);
    cek(S, 'di atas 100%: geser mendatar menggerakkan dokumen, BUKAN mengganti halaman', k.hal === hal0 && k.sl > 0, `hal=${k.hal} scrollLeft=${k.sl}`);
    z = await zona(page);
    await sentuh.cubit(z.x, z.y, 200, 70); k = await diam(page);
    cek(S, 'cubit memperkecil: zoom turun ke langkah yang lebih kecil', k.zoom < 2, `zoom=${k.zoom}`);
    // Tempat A4 yang dipesan sebelum dimuat sudah dilepas: pada zoom kecil kontainer menyusut mengikuti kanvas (tanpa ruang kosong di bawah dokumen)
    if (k.zoom < 1) {
      const t = await page.evaluate(() => { const c = document.querySelector('.pdf-kontainer'); const cv = document.getElementById('pdf-canvas'); return { ch: c.clientHeight, cv: cv.getBoundingClientRect().height, menunggu: c.classList.contains('pdf-menunggu') }; });
      cek(S, 'zoom kecil: tempat yang dipesan dilepas, kontainer = kanvas + padding 16 px', !t.menunggu && Math.abs(t.ch - (t.cv + 16)) <= 1.5, `kontainer ${t.ch} px, kanvas ${t.cv.toFixed(1)} px, kelas pdf-menunggu=${t.menunggu}`);
    }

    // ketuk dua kali 100% <-> 200%
    for (let i = 0; i < 6 && (await keadaan(page)).zoom !== 1; i++) { z = await zona(page); await sentuh.ketukDua(z.x, z.y); await diam(page); }
    k = await keadaan(page);
    if (k.zoom !== 1) { await page.evaluate(() => { const d = window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')); d.aturZoom(1); }); await diam(page); }
    await gulirKe(page, 0); z = await zona(page);
    await sentuh.ketukDua(z.x, z.y); k = await diam(page);
    cek(S, 'ketuk dua kali pada 100% -> 200%', k.zoom === 2, `zoom=${k.zoom}`);
    z = await zona(page);
    await sentuh.ketukDua(z.x, z.y); k = await diam(page);
    cek(S, 'ketuk dua kali pada 200% -> 100%', k.zoom === 1, `zoom=${k.zoom}`);
    z = await zona(page);
    await sentuh.ketuk(z.x, z.y); await dormir(600); await sentuh.ketuk(z.x, z.y); k = await diam(page);
    cek(S, 'dua ketukan terpisah > 350 ms BUKAN ketuk dua kali', k.zoom === 1, `zoom=${k.zoom}`);

    // Jangkar zoom (uji mutasi V23): titik dokumen di bawah jari TETAP di bawah jari sesudah ketuk dua kali dan sesudah cubit. Tanpa jangkar titik di tepi
    // kanan melompat ratusan piksel (terukur 282 x 223 px pada ketuk dua kali di 360x640).
    if (!miring) {
      const px = Math.round(u.w * 0.8); const py = Math.round(u.h * 0.47);
      const rectKanvas = () => page.evaluate(() => { const r = document.getElementById('pdf-canvas').getBoundingClientRect(); return { l: r.left, t: r.top, w: r.width, h: r.height }; });
      for (const jenis of ['ketuk dua kali', 'cubit']) {
        await page.evaluate(() => { window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).aturZoom(1); }); await diam(page);
        await gulirKe(page, 0);
        const a = await rectKanvas(); const fx = (px - a.l) / a.w; const fy = (py - a.t) / a.h;
        if (jenis === 'cubit') await sentuh.cubit(px, py, 60, 102); else await sentuh.ketukDua(px, py);
        k = await diam(page); const b = await rectKanvas();
        const dx = Math.round(b.l + fx * b.w - px); const dy = Math.round(b.t + fy * b.h - py);
        cek(S, `jangkar zoom: titik dokumen di bawah jari tetap di tempatnya sesudah ${jenis} (selisih <= 6 px)`, k.zoom > 1 && Math.abs(dx) <= 6 && Math.abs(dy) <= 6, `zoom=${k.zoom} selisih=(${dx}, ${dy}) px di (${px}, ${py})`);
      }
      await page.evaluate(() => { window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).aturZoom(1); }); await diam(page);
      await gulirKe(page, 0);
    }
    const dicegah = await page.evaluate(() => { const e = new MouseEvent('contextmenu', { bubbles: true, cancelable: true }); document.getElementById('pdf-canvas').dispatchEvent(e); return e.defaultPrevented; });
    cek(S, 'klik kanan (contextmenu) pada dokumen dicegah (larangan lama tetap)', dicegah === true);

    // tombol +/-
    await page.click('[title="Perbesar"]'); k = await diam(page);
    const naik = k.zoom;
    await page.click('[title="Perkecil"]'); k = await diam(page);
    cek(S, 'tombol Perbesar lalu Perkecil kembali ke 100%', naik === 1.25 && k.zoom === 1, `${naik} -> ${k.zoom}`);

    // --- pembaruan Livewire tidak menyentuh kanvas
    await page.evaluate(() => { window.__kv = document.getElementById('pdf-canvas'); window.__akar = document.querySelector('[x-data="pdfViewer()"]'); });
    await page.evaluate(() => window.Livewire.all()[0].$wire.$refresh()); await dormir(900);
    const sama = await page.evaluate(() => ({ kanvas: window.__kv === document.getElementById('pdf-canvas'), akar: window.__akar === document.querySelector('[x-data="pdfViewer()"]') }));
    k = await keadaan(page);
    cek(S, 'pembaruan Livewire: simpul akar dan kanvas sama, halaman dan zoom tetap', sama.kanvas && sama.akar && !k.memuat && k.zoom === 1, JSON.stringify({ ...sama, hal: k.hal, zoom: k.zoom }));
    // Identitas simpul saja tidak cukup (uji mutasi X3: tanpa wire:ignore simpul tetap sama tetapi atributnya direset: kanvas jadi 300x150 dan kosong).
    const isiKanvas = await page.evaluate(() => { const c = document.getElementById('pdf-canvas'); const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data; let gelap = 0; for (let i = 0; i < d.length; i += 4 * 97) if (d[i] < 200 || d[i + 1] < 200 || d[i + 2] < 200) gelap++; return { w: c.width, h: c.height, cssW: c.style.width, gelap }; });
    cek(S, 'sesudah pembaruan Livewire kanvas tidak direset: bitmap tetap besar (> 300 px), gaya inline utuh, dan masih berisi tulisan', isiKanvas.w > 300 && /px$/.test(isiKanvas.cssW) && isiKanvas.gelap > 20, JSON.stringify(isiKanvas));

    // --- MAX_PIXELS pada zoom 300%
    await page.evaluate(() => { window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).aturZoom(3); });
    k = await diam(page, 12000);
    cek(S, 'zoom 300%: kanvas <= MAX_PIXELS (16 MP) dan zoom benar-benar 300%', k.zoom === 3 && k.bmpW * k.bmpH <= MAX_PIXELS, `${(k.bmpW * k.bmpH / 1e6).toFixed(2)} MP, rasio ${(k.bmpW / k.cssW).toFixed(2)}`);
    await page.evaluate(() => { window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).aturZoom(1); }); await diam(page);

    // --- baca 30 halaman hanya dengan geser (satu ukuran)
    if (kunciUkuran === '360x640' && !opt.cepat) {
      await gulirKe(page, 0);
      let galatBaca = null; const t0 = Date.now();
      for (let i = 1; i < 30; i++) {
        z = await zona(page);
        await sentuh.geser(z.x + 60, z.y, z.x - 60, z.y, 6, 110); k = await diam(page, 8000);
        if (k.hal !== i + 1) { galatBaca = `geser ke-${i}: halaman ${k.hal}, seharusnya ${i + 1}`; break; }
      }
      k = await keadaan(page);
      cek(S, '30 halaman terbaca hanya dengan geser kiri (29 geser)', !galatBaca && k.hal === 30, `${galatBaca || 'halaman ' + k.hal} dalam ${((Date.now() - t0) / 1000).toFixed(1)} dtk`);
      z = await zona(page);
      await sentuh.geser(z.x + 60, z.y, z.x - 60, z.y); k = await diam(page);
      cek(S, 'geser kiri di halaman terakhir tidak melewati batas', k.hal === 30, `hal=${k.hal}`);
      for (let i = 30; i > 1; i--) { z = await zona(page); await sentuh.geser(z.x - 60, z.y, z.x + 60, z.y, 6, 110); k = await diam(page, 8000); if (k.hal !== i - 1) break; }
      k = await keadaan(page);
      cek(S, 'geser kanan 29 kali kembali ke halaman 1', k.hal === 1, `hal=${k.hal}`);
    }

    cek(S, 'tanpa galat JS baru', L.galatBaru(galat).length === 0, L.galatBaru(galat).join(' | '));
    if (opt.shots !== false) await page.screenshot({ path: path.join(OUT, `pdf-${kunciUkuran}.png`) });
    await ctx.close();
  }

  // PDF 1 halaman: viewer menyusut, bar tetap di atas bar pelajaran, geser di halaman tunggal tidak merusak
  for (const kunciUkuran of (UKURAN_DIPILIH || ['360x640']).filter((x) => !/^(1440|1280|1024)x/.test(x)).slice(0, 1)) {
    const S = `pdf1 ${kunciUkuran}`;
    const { ctx, page, galat } = await bukaPdf(browser, kunciUkuran, 'pdf1');
    const sentuh = await sentuhan(ctx, page);
    const z = await zona(page);
    await sentuh.geser(z.x + 60, z.y, z.x - 60, z.y); const k = await diam(page);
    const bar = await page.evaluate(() => { const b = document.querySelector('.pdf-bar').getBoundingClientRect(); const p = document.querySelector('[data-bar-pelajaran]').getBoundingClientRect(); return { b: b.bottom, pel: p.top }; });
    cek(S, 'dokumen 1 halaman: geser tidak melewati batas; bar PDF tidak menyentuh bar pelajaran', k.hal === 1 && k.total === 1 && bar.b <= bar.pel + 1, `hal=${k.hal}/${k.total}, bar PDF bawah ${bar.b.toFixed(1)} <= bar pelajaran ${bar.pel.toFixed(1)}`);
    cek(S, 'tanpa galat JS baru', L.galatBaru(galat).length === 0, L.galatBaru(galat).join(' | '));
    await ctx.close();
  }
}

// ------------------------------------------------------------------------------------------------ suite layar-penuh
async function suiteLayarPenuh(browser) {
  const S = 'layar-penuh 360x640';
  const { ctx, page, galat } = await bukaPdf(browser, '360x640');
  const sentuh = await sentuhan(ctx, page);
  await gulirKe(page, 80);
  await page.evaluate(() => { window.__penanda = 'sama'; window.__len0 = history.length; window.__kv = document.getElementById('pdf-canvas'); });
  const a0 = await page.evaluate(() => ({ h: document.querySelector('[x-data="pdfViewer()"]').getBoundingClientRect().height, sy: scrollY }));
  const tombol = await page.evaluate(() => { const r = document.querySelector('[aria-label="Layar penuh"]').getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; });
  await sentuh.ketuk(tombol[0], tombol[1]); await dormir(600);
  let k = await diam(page);
  const f = await page.evaluate(() => {
    const v = document.querySelector('.pdf-viewer'); const cs = getComputedStyle(v); const r = v.getBoundingClientRect(); const pet = document.querySelector('[role=status]');
    return {
      pos: cs.position, z: cs.zIndex, rect: [r.x, r.y, r.width, r.height], akarH: document.querySelector('[x-data="pdfViewer()"]').getBoundingClientRect().height,
      htmlOv: getComputedStyle(document.documentElement).overflow, hist: history.length, state: history.state,
      fokus: document.activeElement && (document.activeElement.getAttribute('aria-label') || document.activeElement.tagName),
      petunjuk: pet ? getComputedStyle(pet).display : null, barB: document.querySelector('.pdf-bar').getBoundingClientRect().bottom,
      ariaHidden: document.querySelectorAll('header[aria-hidden=true],aside[aria-hidden=true]').length, kanvasSama: window.__kv === document.getElementById('pdf-canvas'),
      tombolLayar: getComputedStyle(document.querySelector('[x-ref=tombolLayarPenuh]')).display, bawahBar: getComputedStyle(document.querySelector('.pdf-bar')).position,
    };
  });
  const len0 = await page.evaluate(() => window.__len0);
  cek(S, 'lapisan fixed menutupi seluruh layar dengan z-index 60', f.pos === 'fixed' && f.z === '60' && f.rect.join() === '0,0,360,640', `${f.pos} z=${f.z} ${f.rect.join('x')}`);
  cek(S, 'tinggi tempat semula dijaga (halaman di belakang tidak melompat)', Math.abs(f.akarH - a0.h) < 2, `${f.akarH} vs ${a0.h}`);
  cek(S, 'kanvas SAMA (tidak dipindah atau dimuat ulang) dan halaman/zoom tetap', f.kanvasSama && k.hal === 1 && k.zoom === 1, `hal=${k.hal} zoom=${k.zoom}`);
  cek(S, 'gulir latar dikunci, header dan menu aria-hidden, fokus ke tombol Tutup', f.htmlOv === 'hidden' && f.ariaHidden >= 2 && /Tutup/.test(f.fokus), `html overflow=${f.htmlOv}, aria-hidden=${f.ariaHidden}, fokus=${f.fokus}`);
  const dlg = await page.evaluate(() => { const v = document.querySelector('.pdf-viewer'); return [v.getAttribute('role'), v.getAttribute('aria-modal'), v.getAttribute('aria-label')]; });
  cek(S, 'lapisan terbuka menjadi dialog modal berlabel', dlg.join('|') === 'dialog|true|Dokumen PDF, layar penuh', dlg.join('|'));
  cek(S, 'riwayat bertambah SATU entri berpenanda; petunjuk tampil di potret; bar di dasar tidak menempel; tombol Layar penuh tersembunyi', f.hist === len0 + 1 && f.state && f.state.pdfLayarPenuh && f.petunjuk === 'flex' && Math.round(f.barB) === 640 && f.bawahBar === 'static' && f.tombolLayar === 'none', `riwayat ${len0} -> ${f.hist}, petunjuk ${f.petunjuk}, bar bawah ${f.barB}, posisi bar ${f.bawahBar}`);
  // geser dan zoom di dalam lapisan; halaman di belakang tidak bergulir
  await sentuh.geser(250, 300, 100, 300); k = await diam(page);
  cek(S, 'geser kiri di lapisan penuh -> halaman 2; halaman di belakang tidak bergulir', k.hal === 2 && k.sy === a0.sy, `hal=${k.hal} scrollY ${a0.sy} -> ${k.sy}`);
  await sentuh.ketukDua(180, 300); k = await diam(page);
  cek(S, 'ketuk dua kali di lapisan penuh -> 200%; halaman di belakang tetap', k.zoom === 2 && k.sy === a0.sy, `zoom=${k.zoom} scrollY=${k.sy}`);
  await sentuh.ketukDua(180, 300); await diam(page);

  // tombol kembali
  await page.evaluate(() => history.back()); await dormir(450);
  let s = await page.evaluate(() => ({ penanda: window.__penanda, url: location.pathname, sy: scrollY, htmlOv: getComputedStyle(document.documentElement).overflow, aria: document.querySelectorAll('header[aria-hidden=true],aside[aria-hidden=true]').length, fokus: document.activeElement && document.activeElement.getAttribute('aria-label'), kanvasSama: window.__kv === document.getElementById('pdf-canvas'), pos: getComputedStyle(document.querySelector('.pdf-viewer')).position, layar: window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).layarPenuh }));
  cek(S, 'history.back() menutup lapisan TANPA keluar dari kelas (dokumen, URL, kanvas sama; kunci gulir dan aria-hidden lepas)', !s.layar && s.penanda === 'sama' && /uji-b16a-pdf-30/.test(s.url) && s.htmlOv !== 'hidden' && s.aria === 0 && s.kanvasSama && s.pos !== 'fixed', JSON.stringify(s));
  cek(S, 'posisi gulir halaman kembali seperti saat dibuka; fokus kembali ke tombol Layar penuh', Math.abs(s.sy - a0.sy) < 3 && s.fokus === 'Layar penuh', `scrollY ${a0.sy} -> ${s.sy}, fokus=${s.fokus}`);
  const tutup = await page.evaluate(() => { const v = document.querySelector('.pdf-viewer'); return [v.hasAttribute('role'), v.hasAttribute('aria-modal'), v.hasAttribute('aria-label')]; });
  cek(S, 'sesudah ditutup lapisan tidak lagi berperan dialog (tanpa landmark baru)', tutup.join() === 'false,false,false', tutup.join());

  // Maju (Forward) ke entri yang masih membawa penanda pembukaan LAMA, buka lagi, lalu kembali: harus tetap menutup. Dengan penanda yang sama
  // di semua pembukaan, entri lama itu dikira milik lapisan baru dan tombol kembali tidak menutupnya.
  await page.goForward(); await dormir(450);
  s = await page.evaluate(() => ({ layar: window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).layarPenuh, state: history.state }));
  cek(S, 'tombol Maju ke entri lama tidak membuka lapisan sendiri', !s.layar, JSON.stringify(s));
  await page.click('[aria-label="Layar penuh"]'); await dormir(400);
  await page.goBack(); await dormir(500);
  s = await page.evaluate(() => window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).layarPenuh);
  cek(S, 'maju, buka lagi, lalu kembali: lapisan baru tetap tertutup oleh tombol kembali (penanda unik per pembukaan)', s === false, `layarPenuh=${s}`);
  await page.click('[aria-label="Layar penuh"]'); await dormir(400);
  await page.goBack(); await dormir(500);
  s = await page.evaluate(() => ({ penanda: window.__penanda, layar: window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).layarPenuh }));
  cek(S, 'tombol kembali peramban sungguhan (page.goBack) menutup lapisan dan tetap di halaman kelas', !s.layar && s.penanda === 'sama' && /uji-b16a-pdf-30/.test(page.url()), page.url());

  const panjang0 = await page.evaluate(() => history.length);
  for (let i = 0; i < 3; i++) { await page.click('[aria-label="Layar penuh"]'); await dormir(300); await page.click('[aria-label="Tutup layar penuh"]'); await dormir(450); }
  const panjang1 = await page.evaluate(() => history.length);
  cek(S, 'tiga kali buka lalu tutup dengan tombol X tidak menumpuk entri riwayat', panjang1 === panjang0, `${panjang0} -> ${panjang1}`);
  await page.click('[aria-label="Layar penuh"]'); await dormir(300); await page.keyboard.press('Escape'); await dormir(450);
  s = await page.evaluate(() => ({ layar: window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).layarPenuh, fokus: document.activeElement && document.activeElement.getAttribute('aria-label') }));
  cek(S, 'Escape menutup lapisan dan fokus kembali ke tombol Layar penuh', !s.layar && s.fokus === 'Layar penuh', JSON.stringify(s));

  // Tutup beruntun (temuan peninjau R1): history.back() asinkron, jadi klik dua kali pada X atau Escape beruntun SEBELUM popstate dulu mundur dua entri
  // dan KELUAR dari kelas. Riwayat dibuat berlapis: /dashboard lalu halaman kelas.
  const jalurKelas = new URL(page.url()).pathname;
  await page.goto(BASE + '/dashboard', { waitUntil: 'load' });
  await page.goto(BASE + jalurKelas, { waitUntil: 'load' });
  await page.waitForFunction(() => { const c = document.getElementById('pdf-canvas'); return c && c.width > 100; }, null, { timeout: 20000 }); await dormir(600);
  for (const [nama, aksi] of [
    ['klik dua kali pada tombol Tutup', async () => { await page.click('[aria-label="Tutup layar penuh"]', { clickCount: 2, delay: 0 }); }],
    ['tiga Escape sinkron', async () => { await page.evaluate(() => { for (let i = 0; i < 3; i++) window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true })); }); }],
    ['tiga klik X sinkron lewat DOM', async () => { await page.evaluate(() => { const t = document.querySelector('[aria-label="Tutup layar penuh"]'); for (let i = 0; i < 3; i++) t.click(); }); }],
  ]) {
    await page.click('[aria-label="Layar penuh"]'); await dormir(350);
    await aksi(); await dormir(1500);
    const ada = await page.evaluate(() => ({ url: location.pathname, layar: window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).layarPenuh, penanda: history.state && history.state.pdfLayarPenuh ? 'masih' : 'bersih' })).catch(() => null);
    cek(S, `${nama}: lapisan tertutup dan TETAP di halaman kelas (tidak mundur dua entri riwayat sampai /dashboard)`, !!ada && ada.url === jalurKelas && ada.layar === false && ada.penanda === 'bersih', JSON.stringify(ada) + ' | url ' + page.url());
    if (!ada || ada.url !== jalurKelas) { await page.goto(BASE + jalurKelas, { waitUntil: 'load' }); await page.waitForFunction(() => { const c = document.getElementById('pdf-canvas'); return c && c.width > 100; }, null, { timeout: 20000 }); await dormir(600); }
  }

  // putar layar saat terbuka
  await page.click('[aria-label="Layar penuh"]'); await dormir(300);
  const bmp0 = (await keadaan(page)).bmpW;
  await page.setViewportSize({ width: 640, height: 360 }); await dormir(900); k = await diam(page);
  const rot = await page.evaluate(() => { const ct = document.querySelector('.pdf-kontainer'); const pet = document.querySelector('[role=status]'); return { sh: ct.scrollHeight, ch: ct.clientHeight, barB: document.querySelector('.pdf-bar').getBoundingClientRect().bottom, petunjuk: getComputedStyle(pet).display }; });
  cek(S, 'diputar ke miring saat terbuka: render ulang lebih lebar, kontainer menggulir sendiri, bar di dasar, petunjuk hilang', k.bmpW > bmp0 && rot.sh > rot.ch && Math.round(rot.barB) === 360 && rot.petunjuk === 'none', `bitmap ${bmp0} -> ${k.bmpW}; kontainer ${rot.sh}/${rot.ch}; bar bawah ${rot.barB}; petunjuk ${rot.petunjuk}`);
  await page.setViewportSize({ width: 360, height: 640 }); await dormir(700);
  await page.keyboard.press('Escape'); await dormir(450);

  // inset aman (poni/bilah Home): PEMAKAIAN env() terbukti lewat CDP; perilaku iPhone sungguhan tidak
  const cdp = await ctx.newCDPSession(page);
  const aman = await cdp.send('Emulation.setSafeAreaInsetsOverride', { insets: { top: 47, bottom: 34, left: 0, right: 0 } }).then(() => true).catch(() => false);
  if (aman) {
    await page.click('[aria-label="Layar penuh"]'); await dormir(400);
    const a = await page.evaluate(() => ({ barPad: parseFloat(getComputedStyle(document.querySelector('.pdf-bar')).paddingBottom), tutupTop: document.querySelector('[aria-label="Tutup layar penuh"]').getBoundingClientRect().top, kontPad: parseFloat(getComputedStyle(document.querySelector('.pdf-kontainer')).paddingTop) }));
    cek(S, 'inset aman: padding bawah bar >= 34 px, tombol Tutup dan atas dokumen di bawah poni (>= 47 px)', a.barPad >= 34 && a.tutupTop >= 47 && a.kontPad >= 47, JSON.stringify(a));
    await page.keyboard.press('Escape'); await dormir(400);
    await cdp.send('Emulation.setSafeAreaInsetsOverride', { insets: { top: 0, bottom: 0, left: 0, right: 0 } }).catch(() => {});
  } else cek(S, 'inset aman (CDP) tidak didukung Chromium ini: dilewati', true, 'LEWAT');

  // muat ulang saat terbuka: penanda basi dibuang, lapisan tertutup, buka-tutup berikutnya normal
  await page.click('[aria-label="Layar penuh"]'); await dormir(300);
  await page.reload({ waitUntil: 'load' });
  await page.waitForFunction(() => { const c = document.getElementById('pdf-canvas'); return c && c.width > 100; }, null, { timeout: 20000 }); await dormir(500);
  s = await page.evaluate(() => ({ state: history.state, layar: window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).layarPenuh }));
  cek(S, 'muat ulang saat terbuka: lapisan tertutup dan penanda riwayat basi dibuang', !s.layar && !(s.state && s.state.pdfLayarPenuh), JSON.stringify(s));
  await page.click('[aria-label="Layar penuh"]'); await dormir(300); await page.click('[aria-label="Tutup layar penuh"]'); await dormir(450);
  s = await page.evaluate(() => window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).layarPenuh);
  cek(S, 'sesudah muat ulang: buka lalu tutup X bekerja normal', s === false);

  // pembaruan Livewire saat terbuka
  await page.click('[aria-label="Layar penuh"]'); await dormir(300);
  await page.evaluate(() => { window.__kv2 = document.getElementById('pdf-canvas'); });
  await page.evaluate(() => window.Livewire.all()[0].$wire.$refresh()); await dormir(900);
  s = await page.evaluate(() => ({ layar: window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).layarPenuh, sama: window.__kv2 === document.getElementById('pdf-canvas'), pos: getComputedStyle(document.querySelector('.pdf-viewer')).position, minTinggi: document.querySelector('[x-data="pdfViewer()"]').style.minHeight }));
  cek(S, 'pembaruan Livewire saat lapisan terbuka: kanvas sama, lapisan tetap fixed di DOM, tinggi tempat tetap dijaga', s.layar && s.sama && s.pos === 'fixed' && /px$/.test(s.minTinggi), JSON.stringify(s));
  cek(S, 'tanpa galat JS baru', L.galatBaru(galat).length === 0, L.galatBaru(galat).join(' | '));
  if (opt.shots !== false) { await page.screenshot({ path: path.join(OUT, 'layar-penuh-360x640.png') }); }
  await ctx.close();
}

// ------------------------------------------------------------------------------------------------ suite tablet
/** Tablet potret 768x1024 (layar sentuh di bawah lg): tata letak HP, jadi target sentuh bar kontrol juga >= 44 px (temuan peninjau R3). */
async function suiteTablet(browser) {
  const S = 'tablet 768x1024';
  const { ctx, page, galat } = await bukaPdf(browser, '768x1024');
  const g = await page.evaluate(() => {
    const bar = document.querySelector('.pdf-bar');
    const tombol = [...bar.querySelectorAll('button')].filter((b) => getComputedStyle(b).display !== 'none').map((b) => {
      const r = b.getBoundingClientRect(); const el = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
      return { nama: b.getAttribute('aria-label') || b.getAttribute('title') || (b.textContent || '').trim(), w: Math.round(r.width), h: Math.round(r.height), terjangkau: !!el && (el === b || b.contains(el)) };
    });
    return { tombol, sticky: getComputedStyle(bar).position, hand: getComputedStyle([...bar.querySelectorAll('button')].find((b) => b.title === 'Alat Geser')).display, coarse: matchMedia('(pointer: coarse)').matches, docW: document.documentElement.scrollWidth, W: innerWidth };
  });
  cek(S, 'layar sentuh (pointer: coarse), bar kontrol menempel (tata letak HP) dan Hand Tool disembunyikan', g.coarse && g.sticky === 'sticky' && g.hand === 'none', `coarse=${g.coarse} bar=${g.sticky} hand=${g.hand}`);
  cek(S, 'lima tombol bar terjangkau dan SEMUA >= 44 x 44 px (Sebelumnya, Berikutnya, Perkecil, Perbesar, Layar penuh)', g.tombol.length === 5 && g.tombol.every((t) => t.w >= 44 && t.h >= 44 && t.terjangkau), g.tombol.map((t) => `${t.nama}:${t.w}x${t.h}${t.terjangkau ? '' : '!'}`).join(' '));
  cek(S, 'dokumen tidak bergeser ke samping', g.docW <= g.W, `scrollWidth ${g.docW} <= ${g.W}`);
  cek(S, 'tanpa galat JS baru', L.galatBaru(galat).length === 0, L.galatBaru(galat).join(' | '));
  await ctx.close();
}

// ------------------------------------------------------------------------------------------------ suite desktop
async function suiteDesktop(browser) {
  for (const kunciUkuran of (UKURAN_DIPILIH || UKURAN_DESKTOP).filter((x) => /^(1440|1280|1024)x/.test(x))) {
    const u = L.ukuran(kunciUkuran);
    const S = `desktop ${kunciUkuran}`;
    const { page, ctx, galat } = await bukaPdf(browser, kunciUkuran);
    const g = await page.evaluate(() => {
      const v = document.querySelector('.pdf-viewer'); const ct = document.querySelector('.pdf-kontainer'); const bar = document.querySelector('.pdf-bar');
      const vr = v.getBoundingClientRect(); const br = bar.getBoundingClientRect();
      const hand = [...bar.querySelectorAll('button')].find((b) => b.title === 'Alat Geser');
      const layar = document.querySelector('[x-ref=tombolLayarPenuh]');
      return { vy: vr.top, vh: vr.height, vb: vr.bottom, H: innerHeight, barPos: getComputedStyle(bar).position, barB: br.bottom, barH: br.height, sh: ct.scrollHeight, ch: ct.clientHeight, ct: ct.getBoundingClientRect().height,
        overlayPE: getComputedStyle(document.querySelector('[x-show="loading && !error"]')).pointerEvents, cw: ct.clientWidth, cssW: parseFloat(document.getElementById('pdf-canvas').style.width),
        hand: getComputedStyle(hand).display, layar: layar ? getComputedStyle(layar).display : 'tidak ada', kelas: v.className, coarse: matchMedia('(pointer: coarse)').matches, sy: scrollY, padL: parseFloat(getComputedStyle(ct).paddingLeft), ta: getComputedStyle(ct).touchAction };
    });
    const cls = await page.evaluate(() => window.__cls);
    // Desktop TIDAK diubah (aturan 2.1). Pergeseran kanvas bawaan 300x150 -> lebar penuh sudah ada di kode dasar (diukur: 1440x900 = 0,1287; 1024x768 = 0,0563),
    // jadi di sini hanya dijaga agar tidak memburuk. Memesan ukuran kanvas juga di desktop = usul S23 (tidak dikerjakan).
    cek(S, 'pergeseran tata letak saat dimuat tidak memburuk dibanding kode dasar (<= 0,14; pra-ada, tidak diubah)', cls <= 0.14, `CLS ${cls.toFixed(4)}`);
    cek(S, 'tinggi viewer tetap 85vh', Math.abs(g.vh - 0.85 * u.h) <= 1.5, `${g.vh.toFixed(1)} px dari ${(0.85 * u.h).toFixed(1)} (85% x ${u.h})`);
    cek(S, 'kontainer menggulir sendiri (kotak 85vh seperti semula)', g.sh > g.ch + 5 && Math.abs(g.ct - (g.vh - 62)) <= 1.5, `isi ${g.sh} > kotak ${g.ct.toFixed(1)} (viewer ${g.vh.toFixed(1)} - bingkai 2 - bar 60)`);
    cek(S, 'bar kontrol absolute di dasar viewer (60 px)', g.barPos === 'absolute' && Math.abs(g.barB - g.vb) <= 1.5 && g.barH > 40, `${g.barPos}, bar bawah ${g.barB.toFixed(1)} = viewer bawah ${g.vb.toFixed(1)}, tinggi ${g.barH.toFixed(1)}`);
    cek(S, 'Hand Tool tetap ada; tombol Layar penuh tidak tampil; tanpa kelas lapisan penuh', g.hand !== 'none' && g.layar === 'none' && !/pdf-layar-penuh/.test(g.kelas), `hand=${g.hand} layar=${g.layar}`);
    cek(S, 'padding kontainer 16 px per sisi (p-4) seperti semula; kanvas selebar kontainer - 32 px', g.padL === 16 && Math.abs(g.cssW - (g.cw - 32)) <= 1.5, `padding ${g.padL} px, kanvas ${g.cssW} px, kontainer ${g.cw} px`);
    cek(S, 'overlay Loading seperti semula (pointer-events: auto)', g.overlayPE === 'auto', g.overlayPE);
    // Mouse tidak boleh memicu gestur sentuh: seret mendatar 120 px pada 100% (tanpa Hand Tool) tidak mengganti halaman
    const kt0 = await page.evaluate(() => { const r = document.querySelector('.pdf-kontainer').getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 3 }; });
    await page.evaluate(() => { window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).aturZoom(1); }); await diam(page);
    await page.mouse.move(kt0.x + 60, kt0.y); await page.mouse.down(); await page.mouse.move(kt0.x - 60, kt0.y, { steps: 8 }); await page.mouse.up(); await dormir(300);
    const km = await diam(page);
    cek(S, 'seret mouse 120 px pada 100% tidak mengganti halaman (mouse bukan gestur sentuh)', km.hal === 1, `hal=${km.hal}`);
    // Hand Tool: seret dengan mouse pada zoom 300% menggeser dokumen
    await page.evaluate(() => { window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).aturZoom(3); });
    await diam(page, 12000);
    await page.click('[title="Alat Geser"]');
    const kt = await page.evaluate(() => { const r = document.querySelector('.pdf-kontainer').getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 3 }; });
    const sebelum = await page.evaluate(() => { const c = document.querySelector('.pdf-kontainer'); return [c.scrollLeft, c.scrollTop]; });
    await page.mouse.move(kt.x, kt.y); await page.mouse.down(); await page.mouse.move(kt.x - 100, kt.y - 100, { steps: 8 }); await page.mouse.up();
    const sesudah = await page.evaluate(() => { const c = document.querySelector('.pdf-kontainer'); return [c.scrollLeft, c.scrollTop]; });
    cek(S, 'Hand Tool dengan mouse: seret (-100, -100) menggeser dokumen (+100, +100)', Math.abs(sesudah[0] - sebelum[0] - 100) <= 2 && Math.abs(sesudah[1] - sebelum[1] - 100) <= 2, `${sebelum} -> ${sesudah}`);
    await page.click('[title="Alat Geser"]');
    await page.evaluate(() => { window.Alpine.$data(document.querySelector('[x-data="pdfViewer()"]')).aturZoom(1); }); await diam(page);
    // pindah halaman: kontainer kembali ke atas; window tidak bergulir
    await page.evaluate(() => { document.querySelector('.pdf-kontainer').scrollTop = 300; });
    await page.click('.pdf-bar button:has-text("Berikutnya")'); const k = await diam(page);
    cek(S, 'Berikutnya: halaman 2, kontainer kembali ke atas, window tidak bergulir', k.hal === 2 && k.st === 0 && k.sy === 0, `hal=${k.hal} scrollTop=${k.st} scrollY=${k.sy}`);
    cek(S, 'tanpa galat JS baru', L.galatBaru(galat).length === 0, L.galatBaru(galat).join(' | '));
    await ctx.close();
  }
}

// ------------------------------------------------------------------------------------------------ suite shots (desktop, untuk perbandingan piksel)
async function suiteShots(browser) {
  for (const kunciUkuran of UKURAN_DESKTOP) {
    const dir = path.join(OUT, 'desktop', kunciUkuran);
    fs.mkdirSync(dir, { recursive: true });
    for (const [adegan, kunci, halaman2] of [['pdf30', 'pdf30', false], ['pdf30_p2', 'pdf30', true], ['pdf1', 'pdf1', false]]) {
      const { ctx, page } = await bukaPdf(browser, kunciUkuran, kunci);
      // selector tanpa kelas baru L-16b, supaya suite ini juga jalan terhadap server kode SEBELUM
      if (halaman2) { await page.click('[x-data="pdfViewer()"] button:has-text("Berikutnya")'); await diam(page); }
      await page.addStyleTag({ content: '*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important}' });
      await dormir(250);
      await page.screenshot({ path: path.join(dir, `${adegan}.png`) });
      await ctx.close();
    }
  }
  console.log(`Tangkapan desktop di ${path.join(OUT, 'desktop')} (bandingkan dengan docs/paket-e/harness-l16c/pixdiff.py)`);
}

// ------------------------------------------------------------------------------------------------ jalan
(async () => {
  const browser = await L.bukaBrowser();
  const peta = { pdf: suitePdf, 'layar-penuh': suiteLayarPenuh, tablet: suiteTablet, desktop: suiteDesktop, shots: suiteShots };
  for (const nama of SUITE) {
    if (!peta[nama]) { console.error(`Suite tak dikenal: ${nama} (pilih: ${Object.keys(peta).join(', ')})`); process.exit(2); }
    const t0 = Date.now();
    const sebelum = hasil.length;
    try { await peta[nama](browser); } catch (e) { cek(nama, 'suite berjalan tanpa pengecualian', false, String(e && e.stack || e).slice(0, 400)); }
    const baris = hasil.slice(sebelum);
    console.log(`== ${nama}: ${baris.filter((h) => h.lulus).length}/${baris.length} lulus (${((Date.now() - t0) / 1000).toFixed(1)} dtk)`);
  }
  await browser.close();
  fs.writeFileSync(path.join(OUT, 'hasil.json'), JSON.stringify({ base: BASE, waktu: new Date().toISOString(), lulus: hasil.length - gagal, gagal, hasil }, null, 1));
  console.log(`\nTOTAL: ${hasil.length - gagal}/${hasil.length} lulus, ${gagal} gagal. Bukti: ${OUT}`);
  process.exit(gagal ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
