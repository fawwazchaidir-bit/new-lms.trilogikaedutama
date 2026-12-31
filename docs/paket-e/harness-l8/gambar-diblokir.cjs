// Simulasi klien yang MEMBLOKIR gambar jarak jauh (Outlook desktop bawaan): semua permintaan PNG digagalkan. Hasil yang diharapkan: pita merek,
// nama lembaga (teks sungguhan), hero, dan tombol tetap terbaca; yang hilang hanya logo dan lencana dekoratif.
//   node docs/paket-e/harness-l8/gambar-diblokir.cjs <berkas-html> <png-keluaran>
'use strict';
const path = require('path');
const { chromium } = require('playwright');

if (!process.argv[2] || !process.argv[3]) { console.error('pakai: node gambar-diblokir.cjs <berkas-html> <png-keluaran>'); process.exit(2); }
(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 700, height: 1000 }, deviceScaleFactor: 1 });
  await ctx.route('**/*.png', (r) => r.abort());
  const page = await ctx.newPage();
  await page.goto('file://' + path.resolve(process.argv[2]));
  const teksHeader = await page.evaluate(() => document.body.innerText);
  const ok = /TRILOGIKA EDUTAMA|Trilogika Edutama/i.test(teksHeader) && /Pendaftaran Anda terkonfirmasi/.test(teksHeader);
  await page.screenshot({ path: path.resolve(process.argv[3]), clip: { x: 0, y: 0, width: 700, height: 760 } });
  await browser.close();
  console.log(ok ? 'LULUS nama lembaga dan judul tetap terbaca saat gambar diblokir' : 'GAGAL teks inti hilang saat gambar diblokir');
  process.exit(ok ? 0 : 1);
})().catch((e) => { console.error(e); process.exit(1); });
