#!/usr/bin/env node
// Harness Chromium L-16a: kerangka kelas, menu materi, bar navigasi, layar miring, putar layar, dan perbandingan desktop.
// HANYA untuk server lokal dengan database uji (lihat README.md). Tidak ada kata sandi di berkas ini: SANDI_UJI dari lingkungan.
//
//   SANDI_UJI=... node docs/paket-e/harness-l16a/e2e.cjs http://127.0.0.1:8000 [opsi]
//
// Opsi:
//   --suite kerangka,bar,menu,miring,putar,desktop   (bawaan: semuanya yang tidak memerlukan --banding)
//   --urls <berkas>        daftar alamat dari seed-l16a.php (bawaan: <dir sementara>/l16a-urls.json)
//   --out <dir>            tempat tangkapan layar dan hasil.json (bawaan: <dir sementara>/l16a-bukti); bukti repo: docs/paket-e/bukti-l16a
//   --app <dir>            direktori aplikasi, untuk mengatur ulang peserta yang diubah pengujian (butuh lingkungan DB yang sama dengan server)
//   --banding <URL>        server pembanding (kode SEBELUM perubahan) untuk suite desktop: selisih piksel dan rect harus 0
//   --izinkan k1,k2        kunci halaman yang boleh berbeda pada suite desktop (perubahan yang disengaja)
//   --sizes a,b            batasi ukuran (kunci di lib.cjs)
//   --halaman k1,k2        batasi halaman pada suite desktop
//   --shots                simpan tangkapan layar untuk semua halaman (bawaan: hanya beberapa yang ditandai)
//   --verbose              cetak juga pemeriksaan yang LULUS (bawaan: hanya yang gagal dan ringkasan per suite)
//
// Kode keluar 1 bila ada pemeriksaan yang GAGAL. Setiap pemeriksaan mencetak angka yang diukur, bukan hanya lulus/gagal.
'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const L = require('./lib.cjs');

// ----------------------------------------------------------------------------------------------------------------------------
// Probe di dalam halaman (hanya MEMBACA tata letak; gulir memakai behavior "instant" karena app.css memasang scroll-behavior: smooth)
// ----------------------------------------------------------------------------------------------------------------------------
const PROBE = `(() => {
  const r1 = (n) => Math.round(n * 10) / 10;
  const R = (e) => { const b = e.getBoundingClientRect(); return { x: r1(b.left), y: r1(b.top), w: r1(b.width), h: r1(b.height), b: r1(b.bottom), r: r1(b.right) }; };
  const cs = (e) => getComputedStyle(e);
  const W = () => document.documentElement.clientWidth;
  const H = () => window.innerHeight;
  const root = () => document.scrollingElement || document.documentElement;
  const desc = (e) => (e.tagName || '?').toLowerCase() + (e.id ? '#' + e.id : '') + '.' + String(e.className || '').trim().split(/\\s+/).slice(0, 3).join('.');
  const teks = (e) => (e.innerText || e.textContent || '').replace(/\\s+/g, ' ').trim();
  const terlihat = (e) => { const b = e.getBoundingClientRect(), s = cs(e); return b.width > 0 && b.height > 0 && s.visibility !== 'hidden' && s.display !== 'none'; };
  const gulir = (y) => window.scrollTo({ top: y, left: 0, behavior: 'instant' });
  const bisaGulirDokumen = () => {
    const h = cs(document.documentElement).overflowY, b = cs(document.body).overflowY;
    return !/(hidden|clip)/.test(h) && !/(hidden|clip)/.test(b) && root().scrollHeight > H() + 1;
  };
  const P = { R, W, H };

  P.gulir = (y) => { gulir(y === 'akhir' ? root().scrollHeight : y); return root().scrollTop; };
  P.scrollY = () => root().scrollTop;

  // Kerangka: tinggi dokumen, overflow html/body, area gulir vertikal, leluhur tombol selesai yang ber-overflow, header.
  P.kerangka = () => {
    const tombol = document.querySelector('button[wire\\\\:click^="toggleComplete"]');
    const leluhur = [];
    for (let p = tombol && tombol.parentElement; p; p = p.parentElement) {
      const s = cs(p);
      if (/(hidden|auto|scroll|clip)/.test(s.overflowX + ' ' + s.overflowY)) leluhur.push(desc(p));
    }
    const kotak = [];
    for (const e of document.querySelectorAll('body *')) {
      if (e.closest('aside') || e.tagName === 'TEXTAREA' || e.tagName === 'SELECT') continue;
      const s = cs(e);
      if (!/(auto|scroll)/.test(s.overflowY) || e.scrollHeight <= e.clientHeight + 1) continue;
      const b = e.getBoundingClientRect();
      if (b.width < 100 || b.height < 40 || !terlihat(e) || b.bottom <= 0 || b.top >= H()) continue;
      kotak.push({ el: desc(e), w: r1(b.width), h: r1(b.height), scrollH: e.scrollHeight });
    }
    const hdr = document.querySelector('header');
    const meta = document.querySelector('meta[name=viewport]');
    return {
      W: W(), H: H(), docW: root().scrollWidth, docH: root().scrollHeight,
      htmlOv: cs(document.documentElement).overflowY, bodyOv: cs(document.body).overflowY,
      dokumenBisaDigulir: bisaGulirDokumen(), kotakBersarang: kotak,
      areaGulir: (bisaGulirDokumen() ? 1 : 0) + kotak.length,
      leluhurOverflow: leluhur, adaTombolSelesai: !!tombol,
      header: hdr ? { pos: cs(hdr).position, ...R(hdr) } : null,
      meta: meta ? meta.content : null,
    };
  };

  P.headerSetelahGulir = (y) => { gulir(y); const h = document.querySelector('header'); return { scrollY: root().scrollTop, ...R(h), pos: cs(h).position }; };

  P.targetSentuh = () => {
    const ambil = (e) => (e && terlihat(e)) ? { w: R(e).w, h: R(e).h } : null;
    return {
      kembali: ambil(document.querySelector('header a[aria-label="Kembali ke dashboard"]')),
      materi: ambil(document.querySelector('#tombol-materi')),
      akun: ambil(document.querySelector('header button[aria-haspopup="menu"]')),
    };
  };

  P.video = () => {
    const kotak = document.querySelector('.kelas-video');
    if (!kotak) return null;
    const b = R(kotak);
    const iframe = kotak.querySelector('iframe#youtube-player');
    const vid = kotak.querySelector('video');
    return {
      ...b, ratio: r1(b.w / b.h), maxH: cs(kotak).maxHeight, margin: cs(kotak).marginLeft + '/' + cs(kotak).marginRight,
      iframe: !!iframe, allowFullscreen: iframe ? iframe.hasAttribute('allowfullscreen') : null, mp4: !!vid,
      terlihatPersen: Math.round(Math.max(0, Math.min(b.b, H()) - Math.max(b.y, 0)) / b.h * 100),
    };
  };
  P.gulirKeVideo = () => {
    const kotak = document.querySelector('.kelas-video');
    if (!kotak) return null;
    const hdr = document.querySelector('header');
    const atas = (hdr && cs(hdr).position === 'sticky') ? hdr.getBoundingClientRect().bottom : 0;
    gulir(root().scrollTop + kotak.getBoundingClientRect().top - atas);
    return P.video();
  };

  // Bar navigasi pelajaran: satu bar, tiga kontrol (elemen yang sama dengan desktop), menempel di dasar.
  P.bar = () => {
    const bar = document.querySelector('[data-bar-pelajaran]');
    const tombolSelesai = [...document.querySelectorAll('button[wire\\\\:click^="toggleComplete"]')];
    const hitung = (re, sel) => [...document.querySelectorAll(sel)].filter((e) => re.test(teks(e)) && !e.closest('aside')).length;
    const out = {
      adaBar: !!bar,
      jumlah: {
        selesai: tombolSelesai.length,
        sebelumnya: hitung(/Previous Lesson/, 'a,button'),
        berikutnya: hitung(/Next Lesson/, 'a,button'),
      },
    };
    if (!bar) return out;
    const b = R(bar);
    const kontrol = [...bar.querySelectorAll('a,button')].filter(terlihat).map((e) => ({ nama: teks(e) || e.getAttribute('aria-label') || '', ...R(e), tag: e.tagName.toLowerCase() }));
    const sebelum = bar.previousElementSibling;
    out.bar = { pos: cs(bar).position, ...b, pbBawah: cs(bar).paddingBottom };
    out.kontrol = kontrol;
    out.minTinggiKontrol = kontrol.length ? Math.min(...kontrol.map((k) => k.h)) : 0;
    out.kontenSebelumnya = sebelum ? R(sebelum) : null;
    return out;
  };

  // Menu materi
  P.menu = () => {
    const aside = document.querySelector('#menu-materi');
    const tm = document.querySelector('#tombol-materi');
    const daftar = aside && aside.querySelector('[x-ref="daftarMateri"]');
    const aktif = aside && aside.querySelector('[aria-current="page"]');
    const a = document.activeElement;
    const o = {
      panel: aside ? { ...R(aside), pos: cs(aside).position, inert: aside.inert, role: aside.getAttribute('role'), modal: aside.getAttribute('aria-modal'), label: aside.getAttribute('aria-label') } : null,
      htmlOverflow: document.documentElement.style.overflow || cs(document.documentElement).overflowY,
      tombol: tm ? { terlihat: terlihat(tm), expanded: tm.getAttribute('aria-expanded'), ...R(tm) } : null,
      fokus: a ? { desc: desc(a), dalamPanel: !!a.closest('#menu-materi'), label: a.getAttribute('aria-label'), adalahTombolMateri: a.id === 'tombol-materi' } : null,
      scrollY: root().scrollTop,
      jumlahAktif: aside ? aside.querySelectorAll('[aria-current="page"]').length : 0,
    };
    if (daftar && aktif) {
      const d = R(daftar), ak = R(aktif);
      o.aktif = { selisihDariTengah: r1((ak.y + ak.h / 2) - (d.y + d.h / 2)), terlihat: ak.y >= d.y - 1 && ak.b <= d.b + 1, scrollTop: daftar.scrollTop, bisaGulir: daftar.scrollHeight > daftar.clientHeight + 1, teks: teks(aktif).slice(0, 50) };
    }
    const x = aside && aside.querySelector('button[aria-label="Tutup menu materi"]');
    if (x) o.tombolX = { ...R(x), type: x.type };
    return o;
  };
  P.teksPanel = () => { const a = document.querySelector('#menu-materi'); return a ? (a.textContent || '').replace(/\\s+/g, ' ').trim() : ''; };

  // Jumlah kemunculan teks tertentu pada <body> (mis. memastikan "Menu Materi" tidak ada).
  P.ada = (re) => new RegExp(re).test(document.body.innerText);

  // Putar layar: tandai simpul, pantau mutasi anak pembungkus video.
  P.tandai = () => {
    const kotak = document.querySelector('.kelas-video');
    window.__tanda = { kotak, iframe: kotak && kotak.querySelector('iframe'), video: kotak && kotak.querySelector('video'), mutasi: 0 };
    window.__pengamat = new MutationObserver((m) => { window.__tanda.mutasi += m.length; });
    window.__pengamat.observe(kotak, { childList: true, subtree: true });
    return { iframe: !!window.__tanda.iframe, video: !!window.__tanda.video };
  };
  P.periksaTanda = () => {
    const kotak = document.querySelector('.kelas-video');
    const t = window.__tanda;
    return { kotakSama: kotak === t.kotak, iframeSama: !t.iframe || kotak.querySelector('iframe') === t.iframe, videoSama: !t.video || kotak.querySelector('video') === t.video, mutasi: t.mutasi };
  };

  // Rect elemen kunci untuk perbandingan desktop sebelum/sesudah.
  P.rectKunci = () => {
    const per = (sel) => { const e = document.querySelector(sel); return e && terlihat(e) ? R(e) : null; };
    const dariTeks = (re) => { const e = [...document.querySelectorAll('a,button')].filter(terlihat).find((x) => re.test(teks(x)) && !x.closest('aside')); return e ? R(e) : null; };
    return {
      header: per('header'), aside: per('aside'), main: per('main'),
      video: per('.aspect-video'), iframe: per('iframe#youtube-player'), prose: per('article.prose'), pdf: per('[x-data="pdfViewer()"]'),
      sebelumnya: dariTeks(/Previous Lesson/), selesai: dariTeks(/Mark Complete|Watch to Complete|Completed/), berikutnya: dariTeks(/Next Lesson|Lanjut ke Post-Test/),
      opsi1: per('[wire\\\\:click^="selectOption"]'),
      doc: { w: root().scrollWidth, h: root().scrollHeight },
    };
  };

  window.__l16 = P;
})();`;

// ----------------------------------------------------------------------------------------------------------------------------
// Kerangka pelaporan
// ----------------------------------------------------------------------------------------------------------------------------
class Laporan {
  constructor(cerewet) { this.hasil = []; this.cerewet = cerewet; }
  cek(suite, nama, lulus, detail = '') {
    this.hasil.push({ suite, nama, lulus: !!lulus, detail });
    if (!lulus || this.cerewet) console.log(`${lulus ? 'LULUS' : 'GAGAL'}  [${suite}] ${nama}${detail ? '  ::  ' + detail : ''}`);
    return !!lulus;
  }
  get gagal() { return this.hasil.filter((h) => !h.lulus); }
}

async function ctxDenganProbe(browser, base, ukuran, email, ekstra = {}) {
  const ctx = await L.konteksPengguna(browser, base, ukuran, email, ekstra);
  await ctx.addInitScript({ content: PROBE });
  return ctx;
}

async function buka(env, ukuran, kunci) {
  const def = env.halaman[kunci];
  if (!def) throw new Error(`halaman tak dikenal: ${kunci}`);
  const ctx = await ctxDenganProbe(env.browser, env.base, ukuran, def.siapa);
  const page = await ctx.newPage();
  const galat = [];
  page.on('pageerror', (e) => galat.push(String(e.message).slice(0, 160)));
  page.on('console', (m) => { if (m.type() === 'error') galat.push(`console: ${m.text().slice(0, 160)}`); });
  await page.goto(env.base + def.path, { waitUntil: 'load', timeout: 30000 });
  if (page.url().includes('/login') && def.siapa) {
    try { fs.unlinkSync(L.berkasSesi(env.base, def.siapa)); } catch (e) { /* abaikan */ }
    throw new Error(`Sesi ${def.siapa} tidak berlaku (dialihkan ke /login). Sesi tersimpan sudah dihapus; ulangi perintahnya.`);
  }
  await L.tunggu(page);
  return { ctx, page, galat, def };
}

const P = (page, fn, ...arg) => page.evaluate(([f, a]) => window.__l16[f](...a), [fn, arg]);

async function foto(env, page, nama) {
  fs.mkdirSync(env.out, { recursive: true });
  const f = path.join(env.out, `${nama}.png`);
  await page.screenshot({ path: f }).catch(() => {});
  return f;
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: kerangka (3.1)
// ----------------------------------------------------------------------------------------------------------------------------
const HALAMAN_KERANGKA = ['video_yt_terkunci', 'video_yt_selesai', 'video_mp4', 'teks_tabel', 'teks_panjang', 'pdf', 'tugas', 'kuis_tanpa_batas', 'judul_panjang', 'bonus', 'admin_preview'];

async function suiteKerangka(env, lap) {
  for (const uk of env.ukuranHp) {
    const u = L.ukuran(uk);
    if (u.w > u.h) continue; // layar miring: suite miring
    for (const kunci of HALAMAN_KERANGKA) {
      const { ctx, page, galat } = await buka(env, uk, kunci);
      const k = await P(page, 'kerangka');
      const id = `${uk} ${kunci}`;
      lap.cek('kerangka', `${id}: hanya satu area gulir vertikal (dokumen), tanpa kotak gulir dalam kartu`, k.areaGulir <= 1 && k.kotakBersarang.length === 0, `areaGulir=${k.areaGulir} kotakBersarang=${JSON.stringify(k.kotakBersarang)}`);
      lap.cek('kerangka', `${id}: html dan body overflow visible di HP`, k.htmlOv === 'visible' && k.bodyOv === 'visible', `html=${k.htmlOv} body=${k.bodyOv}`);
      lap.cek('kerangka', `${id}: tidak ada leluhur tombol selesai yang overflow hidden/auto`, !k.adaTombolSelesai || k.leluhurOverflow.length === 0, `leluhur=${JSON.stringify(k.leluhurOverflow)}`);
      lap.cek('kerangka', `${id}: dokumen tidak melebihi lebar layar`, k.docW <= k.W, `docW=${k.docW} W=${k.W}`);
      lap.cek('kerangka', `${id}: header satu baris 52 px sticky`, k.header && k.header.pos === 'sticky' && Math.abs(k.header.h - 52) <= 1, `pos=${k.header && k.header.pos} h=${k.header && k.header.h}`);
      lap.cek('kerangka', `${id}: viewport-fit=cover tanpa user-scalable/maximum-scale`, /viewport-fit=cover/.test(k.meta) && !/user-scalable|maximum-scale/.test(k.meta), k.meta);
      const t = await P(page, 'targetSentuh');
      lap.cek('kerangka', `${id}: kembali, Materi, akun >= 44 px`, [t.kembali, t.materi, t.akun].every((x) => x && x.w >= 44 && x.h >= 44), JSON.stringify(t));
      lap.cek('kerangka', `${id}: baris "Menu Materi" terpisah sudah hilang`, !(await P(page, 'ada', 'Menu Materi')));
      if (k.docH > k.H + 100) {
        const g = await P(page, 'headerSetelahGulir', Math.floor((k.docH - k.H) / 2));
        lap.cek('kerangka', `${id}: header tetap menempel di y=0 setelah halaman digulir ke tengah (sticky hidup)`, g.scrollY > 0 && g.pos === 'sticky' && Math.abs(g.y) <= 0.5, `scrollY=${g.scrollY} atasHeader=${g.y}`);
      }
      const v = await P(page, 'video');
      if (v) lap.cek('kerangka', `${id}: video selebar layar, tepi ke tepi`, Math.abs(v.w - k.W) <= 1 && Math.abs(v.x) <= 0.5, `x=${v.x} w=${v.w} W=${k.W}`);
      if (kunci === 'judul_panjang') lap.cek('kerangka', `${id}: judul sangat panjang tetap satu baris di header (52 px)`, k.header.h <= 53);
      const g = L.galatBaru(galat);
      lap.cek('kerangka', `${id}: tanpa galat JS baru`, g.length === 0, g.join(' | '));
      if (env.shots || (uk === '360x640' && ['video_yt_terkunci', 'teks_tabel', 'judul_panjang'].includes(kunci))) await foto(env, page, `kerangka-${kunci}-${uk}`);
      await ctx.close();
    }
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: bar navigasi (3.3)
// ----------------------------------------------------------------------------------------------------------------------------
const HALAMAN_BAR = [
  ['video_yt_terkunci', { selesai: 1, sebelumnya: 0, berikutnya: 1 }],
  ['video_mp4', { selesai: 1, sebelumnya: 1, berikutnya: 1 }],
  ['teks_panjang', { selesai: 1, sebelumnya: 1, berikutnya: 1 }],
  ['pdf', { selesai: 1, sebelumnya: 1, berikutnya: 1 }],
  ['tugas', { selesai: 0, sebelumnya: 1, berikutnya: 1 }],
  ['kuis_tanpa_batas', { selesai: 0, sebelumnya: 1, berikutnya: 1 }],
  ['judul_panjang', { selesai: 1, sebelumnya: 1, berikutnya: 0 }],
];

async function suiteBar(env, lap) {
  for (const uk of env.ukuranHp) {
    const u = L.ukuran(uk);
    if (u.w > u.h) continue;
    for (const [kunci, jumlah] of HALAMAN_BAR) {
      const { ctx, page } = await buka(env, uk, kunci);
      const id = `${uk} ${kunci}`;
      const b0 = await P(page, 'bar');
      lap.cek('bar', `${id}: Mark Complete, Sebelumnya, Berikutnya masing-masing tepat satu elemen (tanpa salinan kedua)`,
        b0.jumlah.selesai === jumlah.selesai && b0.jumlah.sebelumnya === jumlah.sebelumnya && b0.jumlah.berikutnya === jumlah.berikutnya, JSON.stringify(b0.jumlah));
      const k = await P(page, 'kerangka');
      const posisi = [['awal', 0], ['tengah', Math.max(0, Math.floor((k.docH - k.H) / 2))], ['akhir', 'akhir']];
      for (const [nama, y] of posisi) {
        await P(page, 'gulir', y);
        await page.waitForTimeout(80);
        const b = await P(page, 'bar');
        lap.cek('bar', `${id}: bar menempel di dasar layar (${nama})`, b.adaBar && b.bar.pos === 'sticky' && Math.abs(b.bar.b - k.H) <= 1, `bawah=${b.bar && b.bar.b} H=${k.H} pos=${b.bar && b.bar.pos}`);
        if (nama === 'awal') {
          lap.cek('bar', `${id}: semua kontrol tinggi >= 48 px`, b.minTinggiKontrol >= 48, `min=${b.minTinggiKontrol} kontrol=${b.kontrol.map((c) => c.nama.slice(0, 14) + ':' + c.h).join(', ')}`);
          // Urutan DOM: Mark Complete lebih dulu, lalu Sebelumnya/Berikutnya; urutan TAMPIL diatur CSS (order), jadi dinilai dari posisi x.
          const xDari = (re) => { const c = b.kontrol.find((k) => re.test(k.nama)); return c ? c.x : null; };
          const xp = xDari(/Previous Lesson/), xs = xDari(/Mark Complete|Watch to Complete|Completed|Quiz|Tugas/), xn = xDari(/Next Lesson|Lanjut ke Post-Test|Post-Test/);
          const ada = [xp, xs, xn].filter((v) => v !== null);
          lap.cek('bar', `${id}: urutan tampil kiri ke kanan: Sebelumnya, Mark Complete, Berikutnya`, ada.length >= 2 && ada.every((v, i) => i === 0 || v > ada[i - 1]), `x(sebelumnya,selesai,berikutnya)=${xp},${xs},${xn}`);
          lap.cek('bar', `${id}: bar memakai padding bawah safe-area (struktur; nilai env() tidak terukur di Chromium)`, /safe-area|px/.test(b.bar.pbBawah), b.bar.pbBawah);
        }
        if (nama === 'akhir' && b.kontenSebelumnya) {
          lap.cek('bar', `${id}: isi terakhir tidak tertutup bar di akhir gulir`, b.kontenSebelumnya.b <= b.bar.y + 0.5, `bawahIsi=${b.kontenSebelumnya.b} atasBar=${b.bar.y}`);
        }
      }
      await ctx.close();
    }
  }

  // Bar tidak ada di halaman tes dan tugas akhir (tes punya bar sendiri).
  for (const kunci of ['pretest_awal', 'posttest_awal', 'tugas_akhir']) {
    const { ctx, page } = await buka(env, '360x640', kunci);
    const b = await P(page, 'bar');
    lap.cek('bar', `360x640 ${kunci}: tidak ada bar navigasi pelajaran`, !b.adaBar);
    await ctx.close();
  }

  // Perilaku: tombol selesai tetap bekerja lewat Livewire, bar dan menu tetap sehat sesudah pembaruan.
  if (!env.app) {
    console.log('LEWAT  [bar] uji klik Mark Complete memerlukan --app (mengubah data peserta lalu mengaturnya ulang)');
    return;
  }
  const siapa = env.halaman.teks_tabel.siapa;
  try {
    const { ctx, page, galat } = await buka(env, '360x640', 'teks_tabel');
    lap.cek('bar', 'teks_tabel: awalnya "Mark Complete" aktif', await page.locator('button[wire\\:click^="toggleComplete"]').innerText().then((t) => /Mark Complete/.test(t)));
    await page.locator('button[wire\\:click^="toggleComplete"]').tap();
    await page.waitForFunction(() => /Completed/.test(document.querySelector('button[wire\\:click^="toggleComplete"]')?.innerText || ''), null, { timeout: 15000 });
    await page.waitForTimeout(500);
    const sesudah = await P(page, 'bar');
    lap.cek('bar', 'teks_tabel: sesudah klik menjadi "Completed" dan tetap satu tombol, satu bar sticky di dasar', sesudah.jumlah.selesai === 1 && sesudah.bar.pos === 'sticky' && Math.abs(sesudah.bar.b - 640) <= 1, JSON.stringify(sesudah.jumlah));
    lap.cek('bar', 'teks_tabel: sesudah Livewire memperbarui halaman, tombol Berikutnya aktif (bukan disabled)', await page.evaluate(() => { const a = [...document.querySelectorAll('[data-bar-pelajaran] a')].find((e) => /Next Lesson/.test(e.innerText)); return !!a; }));
    // menu tetap hidup setelah morph
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(700);
    const m = await P(page, 'menu');
    lap.cek('bar', 'teks_tabel: menu materi masih bisa dibuka setelah pembaruan Livewire (atribut Alpine selamat dari morph)', m.panel.x === 0 && m.fokus.dalamPanel && m.panel.role === 'dialog' && m.panel.modal === 'true' && m.panel.inert === false && m.jumlahAktif === 1, JSON.stringify({ x: m.panel.x, role: m.panel.role, inert: m.panel.inert, aktif: m.jumlahAktif }));
    await page.keyboard.press('Escape');
    await page.waitForTimeout(500);
    const t = await P(page, 'menu');
    lap.cek('bar', 'teks_tabel: sesudah ditutup panel inert lagi dan di luar layar', t.panel.inert === true && t.panel.x < 0, JSON.stringify({ x: t.panel.x, inert: t.panel.inert }));
    const g = L.galatBaru(galat);
    lap.cek('bar', 'teks_tabel: tanpa galat JS baru selama interaksi', g.length === 0, g.join(' | '));
    await ctx.close();
  } finally {
    L.aturUlangPeserta(env.app, siapa);
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: menu materi (3.2)
// ----------------------------------------------------------------------------------------------------------------------------
async function suiteMenu(env, lap) {
  for (const uk of env.ukuranHp) {
    const u = L.ukuran(uk);
    if (u.w > u.h) continue;
    const id = uk;
    const { ctx, page, galat } = await buka(env, uk, 'menu_c1_tengah');
    await P(page, 'gulir', 60);
    const y0 = await P(page, 'scrollY');
    const tertutup = await P(page, 'menu');
    lap.cek('menu', `${id}: tertutup = di luar layar dan inert`, tertutup.panel.x < 0 && tertutup.panel.inert === true, JSON.stringify({ x: tertutup.panel.x, inert: tertutup.panel.inert }));

    // Buka lewat tombol Materi.
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(700);
    const m = await P(page, 'menu');
    lap.cek('menu', `${id}: terbuka dari kiri (x=0), lebar tidak menutup seluruh layar`, m.panel.x === 0 && m.panel.w <= u.w - 36, `x=${m.panel.x} w=${m.panel.w}`);
    lap.cek('menu', `${id}: dialog modal berlabel`, m.panel.role === 'dialog' && m.panel.modal === 'true' && m.panel.label === 'Menu materi', JSON.stringify({ role: m.panel.role, modal: m.panel.modal, label: m.panel.label }));
    lap.cek('menu', `${id}: fokus masuk ke panel (tombol X)`, m.fokus.dalamPanel && m.fokus.label === 'Tutup menu materi', JSON.stringify(m.fokus));
    lap.cek('menu', `${id}: gulir latar dikunci (html overflow hidden)`, m.htmlOverflow === 'hidden', m.htmlOverflow);
    lap.cek('menu', `${id}: aria-expanded tombol Materi = true`, m.tombol.expanded === 'true', m.tombol.expanded);
    lap.cek('menu', `${id}: tombol X 44x44 dengan aria-label`, m.tombolX && m.tombolX.w >= 44 && m.tombolX.h >= 44 && m.tombolX.type === 'button', JSON.stringify(m.tombolX));
    lap.cek('menu', `${id}: tepat satu pelajaran aktif (aria-current) dan terlihat di tengah daftar (selisih <= 2 px)`, m.jumlahAktif === 1 && m.aktif && m.aktif.terlihat && m.aktif.bisaGulir && Math.abs(m.aktif.selisihDariTengah) <= 2, JSON.stringify(m.aktif));
    await page.mouse.move(u.w - 8, 300);
    await page.mouse.wheel(0, 500);
    await page.waitForTimeout(300);
    lap.cek('menu', `${id}: roda di atas latar tidak menggeser halaman`, (await P(page, 'scrollY')) === y0, `scrollY ${y0} -> ${await P(page, 'scrollY')}`);

    // Jebakan fokus: 45 kali Tab dan 3 kali Shift+Tab tidak keluar panel.
    let keluar = 0;
    for (let i = 0; i < 45; i++) {
      await page.keyboard.press('Tab');
      if (!(await page.evaluate(() => !!document.activeElement.closest('#menu-materi')))) keluar++;
    }
    for (let i = 0; i < 3; i++) {
      await page.keyboard.press('Shift+Tab');
      if (!(await page.evaluate(() => !!document.activeElement.closest('#menu-materi')))) keluar++;
    }
    lap.cek('menu', `${id}: fokus terjebak di panel (48 penekanan Tab, 0 keluar)`, keluar === 0, `keluar=${keluar}`);

    // Tutup: Escape (fokus kembali ke tombol Materi, kunci dilepas).
    await page.keyboard.press('Escape');
    await page.waitForTimeout(600);
    const e = await P(page, 'menu');
    lap.cek('menu', `${id}: Escape menutup, fokus kembali ke tombol Materi, kunci gulir dilepas`, e.panel.x < 0 && e.panel.inert === true && e.fokus.adalahTombolMateri && e.htmlOverflow !== 'hidden' && e.tombol.expanded === 'false', JSON.stringify({ x: e.panel.x, fokus: e.fokus.desc, ov: e.htmlOverflow, exp: e.tombol.expanded }));

    // Tutup: latar.
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(600);
    await page.touchscreen.tap(u.w - 8, 300);
    await page.waitForTimeout(600);
    const l = await P(page, 'menu');
    lap.cek('menu', `${id}: sentuhan di latar menutup panel`, l.panel.x < 0 && l.htmlOverflow !== 'hidden', JSON.stringify({ x: l.panel.x, ov: l.htmlOverflow }));

    // Tutup: tombol X.
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(600);
    await page.locator('#menu-materi button[aria-label="Tutup menu materi"]').tap();
    await page.waitForTimeout(600);
    const x = await P(page, 'menu');
    lap.cek('menu', `${id}: tombol X menutup panel`, x.panel.x < 0 && x.fokus.adalahTombolMateri, JSON.stringify({ x: x.panel.x, fokus: x.fokus.desc }));

    // Memperbesar layar ke >= lg saat terbuka: kunci dilepas, panel menjadi kolom statis.
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(600);
    await page.setViewportSize({ width: 1100, height: 800 });
    await page.waitForTimeout(700);
    const r = await P(page, 'menu');
    lap.cek('menu', `${id}: diperbesar ke 1100 px saat terbuka: kunci gulir lepas, panel statis, tombol Materi hilang`, r.htmlOverflow !== 'hidden' && r.panel.pos === 'static' && r.panel.x >= 0 && !r.tombol.terlihat, JSON.stringify({ ov: r.htmlOverflow, pos: r.panel.pos, tombol: r.tombol.terlihat }));
    const g = L.galatBaru(galat);
    lap.cek('menu', `${id}: tanpa galat JS baru`, g.length === 0, g.join(' | '));
    if (uk === '360x640') { await page.setViewportSize({ width: u.w, height: u.h }); await page.waitForTimeout(500); await page.locator('#tombol-materi').tap(); await page.waitForTimeout(700); await foto(env, page, `menu-terbuka-${uk}`); }
    await ctx.close();
  }

  // Isi panel tidak ada yang hilang (kursus lengkap).
  const { ctx, page } = await buka(env, '360x640', 'menu_lengkap');
  await page.locator('#tombol-materi').tap();
  await page.waitForTimeout(700);
  const teks = await P(page, 'teksPanel');
  const wajib = ['lessons completed', 'Akses berlaku s.d.', 'Perpanjang Akses', 'Pre-Test', 'Post-Test', 'Tugas Akhir', 'Syarat Kelulusan'];
  const hilang = wajib.filter((s) => !teks.includes(s));
  lap.cek('menu', 'menu_lengkap: progres, masa akses, Perpanjang, Pre-Test, Post-Test, Tugas Akhir, Syarat Kelulusan tetap ada', hilang.length === 0, `hilang=${JSON.stringify(hilang)}`);
  lap.cek('menu', 'menu_lengkap: tombol sertifikat tetap ada', /Sertifikat/.test(teks));
  await ctx.close();
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: layar miring (3.4)
// ----------------------------------------------------------------------------------------------------------------------------
async function suiteMiring(env, lap) {
  for (const uk of ['640x360', '568x320']) {
    if (env.ukuranDipilih && !env.ukuranDipilih.includes(uk)) continue;
    const u = L.ukuran(uk);
    for (const kunci of ['video_yt_selesai', 'video_yt_terkunci', 'judul_panjang', 'video_mp4']) {
      const { ctx, page } = await buka(env, uk, kunci);
      const id = `${uk} ${kunci}`;
      const k = await P(page, 'kerangka');
      lap.cek('miring', `${id}: header tidak sticky`, k.header.pos === 'static', k.header.pos);
      const b = await P(page, 'bar');
      lap.cek('miring', `${id}: bar navigasi tidak sticky (tidak menutupi seperlima layar maupun tepi bawah video)`, b.adaBar && b.bar.pos === 'static', b.bar && b.bar.pos);
      const v = await P(page, 'video');
      const lebarMaks = Math.min(u.w, u.h * 16 / 9);
      lap.cek('miring', `${id}: video 16:9 terjaga dan tidak lebih tinggi dari layar`, Math.abs(v.ratio - 1.8) <= 0.05 && v.h <= u.h && v.w <= lebarMaks + 1, `w=${v.w} h=${v.h} rasio=${v.ratio} maks=${r1(lebarMaks)}`);
      lap.cek('miring', `${id}: video di tengah`, Math.abs((v.x) - (u.w - v.r) ) <= 1, `x=${v.x} r=${v.r} W=${u.w}`);
      const sesudah = await P(page, 'gulirKeVideo');
      lap.cek('miring', `${id}: video terlihat 100% setelah digulir ke video`, sesudah.terlihatPersen === 100, `terlihat=${sesudah.terlihatPersen}% y=${sesudah.y} b=${sesudah.b} H=${u.h}`);
      if (kunci !== 'video_mp4') lap.cek('miring', `${id}: layar penuh YouTube tetap (allowfullscreen)`, v.allowFullscreen === true);
      if (env.shots || (uk === '640x360' && kunci === 'video_yt_selesai')) { await P(page, 'gulir', 0); await foto(env, page, `miring-awal-${uk}`); await P(page, 'gulirKeVideo'); await foto(env, page, `miring-video-${uk}`); }
      await ctx.close();
    }
  }
}
const r1 = (n) => Math.round(n * 10) / 10;

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: putar layar (aturan main 5: iframe/video tidak boleh dirender ulang)
// ----------------------------------------------------------------------------------------------------------------------------
async function suitePutar(env, lap) {
  for (const kunci of ['video_yt_selesai', 'video_mp4']) {
    const { ctx, page } = await buka(env, '360x640', kunci);
    const permintaan = [];
    const navigasi = [];
    page.on('request', (r) => { if (/\/livewire/.test(r.url()) && r.method() === 'POST') permintaan.push(r.url()); });
    page.on('framenavigated', (f) => navigasi.push(f.url().slice(0, 60)));
    const tanda = await P(page, 'tandai');
    navigasi.length = 0;
    for (const [w, h] of [[640, 360], [360, 640], [640, 360], [360, 640]]) {
      await page.setViewportSize({ width: w, height: h });
      await page.waitForTimeout(700);
    }
    const t = await P(page, 'periksaTanda');
    const id = `putar ${kunci}`;
    lap.cek('putar', `${id}: simpul pembungkus, iframe, dan video sama setelah 4 kali putar`, t.kotakSama && t.iframeSama && t.videoSama, JSON.stringify({ ...t, tanda }));
    lap.cek('putar', `${id}: nol mutasi anak pembungkus video`, t.mutasi === 0, `mutasi=${t.mutasi}`);
    lap.cek('putar', `${id}: nol permintaan Livewire`, permintaan.length === 0, `permintaan=${permintaan.length}`);
    lap.cek('putar', `${id}: nol navigasi bingkai (iframe tidak dimuat ulang)`, navigasi.length === 0, `navigasi=${JSON.stringify(navigasi)}`);
    await ctx.close();
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: desktop (>= lg tidak berubah)
// ----------------------------------------------------------------------------------------------------------------------------
const HALAMAN_DESKTOP = ['video_yt_terkunci', 'video_yt_selesai', 'video_mp4', 'teks_tabel', 'teks_panjang', 'pdf', 'tugas', 'tugas_terkirim', 'bonus', 'judul_panjang', 'admin_preview', 'instruktur_preview', 'kuis_tanpa_batas', 'tugas_akhir', 'tugas_akhir_dinilai', 'menu_lengkap', 'menu_c1_tengah', 'dashboard'];
const UKURAN_DESKTOP = ['1440x900', '1280x800', '1024x768'];
const BEKUKAN = '*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important;scroll-behavior:auto!important} iframe,video{visibility:hidden!important}';

async function pikselBeda(browser, a, b) {
  const page = await browser.newPage();
  try {
    return await page.evaluate(async ([pa, pb]) => {
      const muat = (s) => new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = 'data:image/png;base64,' + s; });
      const [ia, ib] = await Promise.all([muat(pa), muat(pb)]);
      if (ia.width !== ib.width || ia.height !== ib.height) return { beda: -1, dimensi: `${ia.width}x${ia.height} vs ${ib.width}x${ib.height}` };
      const data = (i) => { const c = document.createElement('canvas'); c.width = i.width; c.height = i.height; const x = c.getContext('2d'); x.drawImage(i, 0, 0); return x.getImageData(0, 0, i.width, i.height).data; };
      const da = data(ia), db = data(ib);
      let n = 0;
      for (let k = 0; k < da.length; k += 4) if (da[k] !== db[k] || da[k + 1] !== db[k + 1] || da[k + 2] !== db[k + 2] || da[k + 3] !== db[k + 3]) n++;
      return { beda: n };
    }, [a.toString('base64'), b.toString('base64')]);
  } finally {
    await page.close();
  }
}

async function ambilDesktop(env, base, uk, kunci) {
  const def = env.halaman[kunci];
  const ctx = await ctxDenganProbe(env.browser, base, uk, def.siapa);
  const page = await ctx.newPage();
  await page.goto(base + def.path, { waitUntil: 'load', timeout: 30000 });
  await L.tunggu(page, 900);
  await page.addStyleTag({ content: BEKUKAN });
  await page.waitForTimeout(150);
  const png = await page.screenshot();
  const rect = await P(page, 'rectKunci');
  const k = await P(page, 'kerangka');
  await ctx.close();
  return { png, rect, k };
}

function bedaRect(a, b, toleransi = 0.5) {
  const hasil = [];
  for (const kunci of Object.keys({ ...a, ...b })) {
    const x = a[kunci], y = b[kunci];
    if (!x && !y) continue;
    if (!x || !y) { hasil.push(`${kunci}: hanya di ${x ? 'A' : 'B'}`); continue; }
    if (kunci === 'doc') { if (Math.abs(x.w - y.w) > toleransi || Math.abs(x.h - y.h) > toleransi) hasil.push(`doc ${x.w}x${x.h} vs ${y.w}x${y.h}`); continue; }
    for (const f of ['x', 'y', 'w', 'h']) if (Math.abs(x[f] - y[f]) > toleransi) hasil.push(`${kunci}.${f} ${x[f]} vs ${y[f]}`);
  }
  return hasil;
}

async function suiteDesktop(env, lap) {
  // Mutlak (tanpa pembanding): kerangka lama utuh dari lg ke atas.
  for (const uk of env.ukuranDesktop) {
    const { ctx, page } = await buka(env, uk, 'video_yt_selesai');
    const k = await P(page, 'kerangka');
    const m = await P(page, 'menu');
    const b = await P(page, 'bar');
    const id = `${uk} video_yt_selesai`;
    lap.cek('desktop', `${id}: header 64 px tidak sticky`, k.header.pos === 'static' && Math.abs(k.header.h - 64) <= 0.5, `pos=${k.header.pos} h=${k.header.h}`);
    lap.cek('desktop', `${id}: body overflow hidden (kerangka terkunci seperti semula), html visible`, k.bodyOv === 'hidden', `html=${k.htmlOv} body=${k.bodyOv}`);
    lap.cek('desktop', `${id}: tombol Materi disembunyikan, panel menjadi kolom statis di kiri`, !m.tombol.terlihat && m.panel.pos === 'static' && m.panel.x >= 0 && m.panel.inert === false && !m.panel.role, JSON.stringify({ tombol: m.tombol.terlihat, pos: m.panel.pos, x: m.panel.x, role: m.panel.role }));
    lap.cek('desktop', `${id}: bar pelajaran tidak sticky (baris bawah biasa)`, b.adaBar && b.bar.pos === 'static', b.bar && b.bar.pos);
    const v = await P(page, 'video');
    if (uk === '1440x900') lap.cek('desktop', `${id}: video 1022x575 di y=121 (angka audit pemilik)`, Math.abs(v.w - 1022) <= 1 && Math.abs(v.h - 575) <= 1 && Math.abs(v.y - 121) <= 1, `w=${v.w} h=${v.h} y=${v.y}`);
    await ctx.close();
  }

  if (!env.banding) {
    console.log('LEWAT  [desktop] perbandingan piksel/rect memerlukan --banding <URL server kode SEBELUM perubahan>');
    return;
  }
  const izin = new Set(env.izinkan);
  for (const uk of env.ukuranDesktop) {
    for (const kunci of HALAMAN_DESKTOP) {
      if (kunci === 'dashboard' && !env.halaman.dashboard) continue;
      if (env.halamanDipilih && !env.halamanDipilih.includes(kunci)) continue;
      // Pengambilan diulang (sampai 3 kali) bila berbeda: tepi bulat beranti-alias kadang beda beberapa piksel antar pengambilan yang sama.
      let A, B, px, rect, sama = false;
      for (let coba = 0; coba < 3 && !sama; coba++) {
        A = await ambilDesktop(env, env.banding, uk, kunci);
        B = await ambilDesktop(env, env.base, uk, kunci);
        px = await pikselBeda(env.browser, A.png, B.png);
        rect = bedaRect(A.rect, B.rect);
        sama = px.beda === 0 && rect.length === 0;
      }
      if (!sama && izin.has(kunci)) {
        lap.cek('desktop', `${uk} ${kunci}: berbeda tetapi DIIZINKAN (--izinkan)`, true, `piksel=${px.beda} ${px.dimensi || ''} rect=${rect.slice(0, 3).join('; ')}`);
      } else {
        lap.cek('desktop', `${uk} ${kunci}: identik dengan SEBELUM (piksel dan rect)`, sama, `piksel=${px.beda}${px.dimensi ? ' ' + px.dimensi : ''}${rect.length ? ' rect: ' + rect.slice(0, 4).join('; ') : ''}`);
        if (!sama) { fs.mkdirSync(env.out, { recursive: true }); fs.writeFileSync(path.join(env.out, `desktop-${kunci}-${uk}-sebelum.png`), A.png); fs.writeFileSync(path.join(env.out, `desktop-${kunci}-${uk}-sesudah.png`), B.png); }
      }
    }
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// === Suite tes (L-16a bagian 3.5: Pre-Test, Post-Test, kuis) ditambahkan di bawah garis ini oleh pelaksana B. ===
// ----------------------------------------------------------------------------------------------------------------------------

const SUITES = {
  kerangka: suiteKerangka,
  bar: suiteBar,
  menu: suiteMenu,
  miring: suiteMiring,
  putar: suitePutar,
  desktop: suiteDesktop,
};

(async () => {
  const a = L.parseArgs();
  const base = (a._[0] || '').replace(/\/$/, '');
  if (!/^https?:\/\//.test(base)) {
    console.error('Pakai: SANDI_UJI=... node e2e.cjs <BASE_URL> [--suite ...] [--urls berkas] [--out dir] [--app dir] [--banding URL] [--izinkan k1,k2]');
    process.exit(2);
  }
  if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(base)) {
    console.error('Ditolak: harness ini hanya untuk server lokal (127.0.0.1 atau localhost) dengan database uji.');
    process.exit(2);
  }
  L.sandi();
  const urls = a.urls || path.join(os.tmpdir(), 'l16a-urls.json');
  const pilihan = a.suite ? String(a.suite).split(',') : Object.keys(SUITES);
  const ukuranDipilih = a.sizes ? String(a.sizes).split(',') : null;
  const semuaHp = ['320x568', '360x640', '390x844'];
  const env = {
    base,
    halaman: L.muatHalaman(urls),
    out: a.out || path.join(os.tmpdir(), 'l16a-bukti'),
    app: a.app || null,
    banding: a.banding ? String(a.banding).replace(/\/$/, '') : null,
    izinkan: a.izinkan ? String(a.izinkan).split(',') : [],
    shots: !!a.shots,
    halamanDipilih: a.halaman ? String(a.halaman).split(',') : null,
    ukuranDipilih,
    ukuranHp: (ukuranDipilih || semuaHp).filter((u) => semuaHp.includes(u)),
    ukuranDesktop: (ukuranDipilih || UKURAN_DESKTOP).filter((u) => UKURAN_DESKTOP.includes(u)),
  };
  env.browser = await L.bukaBrowser();
  const lap = new Laporan(!!a.verbose);
  try {
    for (const nama of pilihan) {
      if (!SUITES[nama]) throw new Error(`suite tak dikenal: ${nama} (pilih: ${Object.keys(SUITES).join(', ')})`);
      console.log(`\n=== suite ${nama} ===`);
      const awal = lap.hasil.length;
      await SUITES[nama](env, lap);
      const sub = lap.hasil.slice(awal);
      console.log(`--- ${nama}: ${sub.filter((h) => h.lulus).length}/${sub.length} lulus`);
    }
  } finally {
    await env.browser.close();
  }
  fs.mkdirSync(env.out, { recursive: true });
  fs.writeFileSync(path.join(env.out, 'hasil.json'), JSON.stringify({ base, waktu: new Date().toISOString(), hasil: lap.hasil }, null, 1));
  const gagal = lap.gagal;
  console.log(`\nRINGKASAN: ${lap.hasil.length - gagal.length}/${lap.hasil.length} pemeriksaan lulus. Hasil: ${path.join(env.out, 'hasil.json')}`);
  if (gagal.length) {
    console.log('GAGAL:');
    for (const g of gagal) console.log(`  [${g.suite}] ${g.nama} :: ${g.detail}`);
    process.exit(1);
  }
})().catch((e) => { console.error('e2e GAGAL:', e.stack || e.message); process.exit(1); });
