// Tangkapan layar Chromium untuk pratinjau email L-8 (HANYA membaca HTML hasil render-l8.php). Pakai:
//   node docs/paket-e/harness-l8/shots.cjs <direktori-html> <direktori-png> [jpeg]
// Tiga tampilan per email: desktop 700x1000, HP 375x812 (DPR 2), mode gelap (prefers-color-scheme: dark) 700x1000.
// Gagal (kode keluar 1) bila ada tampilan yang meluap mendatar (scrollWidth melebihi lebar layar) atau gambar yang tidak termuat
// (logo, centang, ikon PDF). Chromium memakai font cadangan Linux; font klien email nyata unverified.
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

if (!process.argv[2] || !process.argv[3]) { console.error('pakai: node shots.cjs <direktori-html> <direktori-png> [jpeg]'); process.exit(2); }
const dir = path.resolve(process.argv[2]);
const out = path.resolve(process.argv[3]);
const jpeg = process.argv[4] === 'jpeg';
fs.mkdirSync(out, { recursive: true });

const tampilan = [
  { nama: 'desktop', opsi: { viewport: { width: 700, height: 1000 }, deviceScaleFactor: 1, colorScheme: 'light' } },
  { nama: 'mobile', opsi: { viewport: { width: 375, height: 812 }, deviceScaleFactor: 2, colorScheme: 'light', isMobile: true } },
  { nama: 'gelap', opsi: { viewport: { width: 700, height: 1000 }, deviceScaleFactor: 1, colorScheme: 'dark' } },
];

let gagal = 0;
(async () => {
  const browser = await chromium.launch();
  const berkas = fs.readdirSync(dir).filter((f) => f.endsWith('.html')).sort();
  for (const f of berkas) {
    for (const t of tampilan) {
      const ctx = await browser.newContext(t.opsi);
      const page = await ctx.newPage();
      await page.goto('file://' + path.join(dir, f), { waitUntil: 'load' });
      const nama = `${f.replace(/\.html$/, '')}-${t.nama}.${jpeg ? 'jpg' : 'png'}`;
      await page.screenshot({ path: path.join(out, nama), fullPage: true, ...(jpeg ? { type: 'jpeg', quality: 78 } : {}) });
      const lebar = await page.evaluate(() => document.documentElement.scrollWidth);
      const gambar = await page.evaluate(() => Array.from(document.images).map((i) => ({ src: i.getAttribute('src'), ok: i.complete && i.naturalWidth > 0 })));
      const rusak = gambar.filter((g) => !g.ok).map((g) => g.src);
      const okLebar = lebar <= t.opsi.viewport.width;
      const okGambar = gambar.length >= 2 && rusak.length === 0;
      if (!okLebar || !okGambar) gagal++;
      console.log(okLebar && okGambar ? 'LULUS' : 'GAGAL', nama, 'scrollWidth', lebar, 'viewport', t.opsi.viewport.width, 'gambar', gambar.length, rusak.length ? 'RUSAK: ' + rusak.join(',') : 'semua termuat');
      await ctx.close();
    }
  }
  await browser.close();
  if (gagal > 0) { console.error(gagal + ' tampilan meluap mendatar atau gambarnya tidak termuat'); process.exit(1); }
})().catch((e) => { console.error(e); process.exit(1); });
