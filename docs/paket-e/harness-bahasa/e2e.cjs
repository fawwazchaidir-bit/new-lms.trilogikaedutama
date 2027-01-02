#!/usr/bin/env node
// Harness Chromium: pilihan bahasa Indonesia/English di navbar beranda (Google Translate dimuat malas).
// HANYA untuk server lokal dengan TRANSLATE_SWITCHER_ENABLED=true (lihat README.md). Tidak ada kata sandi atau akun di berkas ini.
//
//   node docs/paket-e/harness-bahasa/e2e.cjs http://127.0.0.1:8000 [--out <dir>]
//
// Skrip Google DIGANTI tiruan lewat page.route (sandbox tanpa internet dan agar hasilnya deterministik): tiruan itu memanggil callback
// lmsTerjemahanSiap seperti element.js asli dan mencatat argumen TranslateElement. Yang dibuktikan: kontrak pemuatan malas (nol permintaan
// ke Google sebelum English dipilih), kuki, status dropdown, panel HP, dan argumen yang diberikan ke Google. Terjemahan sungguhan oleh
// Google TIDAK dapat dibuktikan di sini: uji di staging atau produksi setelah sakelar dihidupkan.
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const base = (process.argv[2] || 'http://127.0.0.1:8000').replace(/\/$/, '');
const out = process.argv.includes('--out') ? process.argv[process.argv.indexOf('--out') + 1] : null;
if (out) fs.mkdirSync(out, { recursive: true });
const GOOGLE = /translate\.(google|googleapis)\.com|gstatic\.com\/_\/translate/;
const TIRUAN = `window.__tiruan = { panggilan: [] };
window.google = { translate: { TranslateElement: function (opsi, id) { window.__tiruan.panggilan.push({ opsi: opsi, id: id, adaWadah: !!document.getElementById(id) }); document.documentElement.classList.add('translated-ltr'); } } };
if (window.lmsTerjemahanSiap) { window.lmsTerjemahanSiap(); }`;

let gagal = 0, lulus = 0;
function cek(nama, ok, rinci) {
  if (ok) { lulus++; if (process.argv.includes('--verbose')) console.log('LULUS ', nama, rinci !== undefined ? '| ' + rinci : ''); }
  else { gagal++; console.log('GAGAL ', nama, '|', rinci); }
}

async function konteks(browser, lebar, tinggi, hp) {
  const ctx = await browser.newContext({ viewport: { width: lebar, height: tinggi }, deviceScaleFactor: 2, hasTouch: !!hp, isMobile: !!hp });
  const page = await ctx.newPage();
  const google = [];
  await page.route(GOOGLE, async (route) => { google.push(route.request().url()); await route.fulfill({ status: 200, contentType: 'text/javascript', body: TIRUAN }); });
  return { ctx, page, google };
}
// Tunggu (sampai 2 dtk) panel mencapai keadaan yang diminta; transisi Alpine tidak instan.
const nampak = (loc, ya) => loc.waitFor({ state: ya ? 'visible' : 'hidden', timeout: 2000 }).then(() => true).catch(() => false);
const kuki = async (ctx) => Object.fromEntries((await ctx.cookies()).map((c) => [c.name, c.value]));

(async () => {
  const browser = await chromium.launch();

  // ---------------------------------------------------------------- desktop
  {
    const { ctx, page, google } = await konteks(browser, 1280, 800, false);
    for (const url of ['/', '/about', '/courses', '/help-center']) {
      await page.goto(base + url, { waitUntil: 'load' });
      cek(`desktop ${url}: dropdown ada dan bertanda ID`, (await page.locator('[data-pilihan-bahasa] button[aria-haspopup]').innerText()).trim() === 'ID');
    }
    cek('privasi: nol permintaan ke Google selama Bahasa Indonesia (4 halaman)', google.length === 0, JSON.stringify(google));

    await page.goto(base + '/', { waitUntil: 'load' });
    const tombol = page.locator('[data-pilihan-bahasa] button[aria-haspopup]');
    const panel = page.locator('[data-pilihan-bahasa] [role=menu]');
    cek('panel tertutup di awal', !(await panel.isVisible()));
    await tombol.click();
    cek('klik membuka panel', await nampak(panel, true));
    cek('panel: Bahasa Indonesia terpilih, English tidak', (await panel.locator('[aria-checked=true]').innerText()).includes('Bahasa Indonesia') && (await panel.locator('[aria-checked=false]').innerText()).includes('English'));
    cek('aria-expanded=true saat terbuka', (await tombol.getAttribute('aria-expanded')) === 'true');
    if (out) await page.screenshot({ path: path.join(out, 'dropdown-desktop-id.png'), clip: { x: 640, y: 0, width: 640, height: 320 } });
    await page.keyboard.press('Escape');
    cek('Escape menutup panel', await nampak(panel, false));
    await tombol.click(); await nampak(panel, true); await page.mouse.click(5, 5);
    cek('klik di luar menutup panel', await nampak(panel, false));
    const geometri = await page.evaluate(() => { const h = document.querySelector('#header nav'); const d = document.querySelector('[data-pilihan-bahasa]'); const b = d.getBoundingClientRect(); const nav = h.getBoundingClientRect(); return { dropdownKiriNav: b.left > nav.right - 1, tinggiBaris: Math.round(b.height), luap: document.documentElement.scrollWidth > innerWidth }; });
    cek('navbar: dropdown di kanan menu, satu baris, tanpa luapan', geometri.dropdownKiriNav && geometri.tinggiBaris <= 28 && !geometri.luap, JSON.stringify(geometri));

    // pilih English
    await tombol.click(); await nampak(panel, true);
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), panel.getByRole('menuitemradio', { name: /English/ }).click()]);
    let k = await kuki(ctx);
    cek('kuki lms_bahasa=en dan googtrans=/id/en setelah memilih English', k.lms_bahasa === 'en' && (k.googtrans === '/id/en' || k.googtrans === '%2Fid%2Fen'), JSON.stringify(k));
    await page.waitForFunction(() => window.__tiruan && window.__tiruan.panggilan.length > 0, null, { timeout: 5000 }).catch(() => {});
    cek('skrip element.js diminta setelah memilih English (tepat satu kali)', google.length === 1 && /translate_a\/element\.js\?cb=lmsTerjemahanSiap/.test(google[0]), JSON.stringify(google));
    const p = await page.evaluate(() => window.__tiruan && window.__tiruan.panggilan[0]);
    cek('TranslateElement: pageLanguage id, includedLanguages en, autoDisplay false, wadah ada', !!p && p.opsi.pageLanguage === 'id' && p.opsi.includedLanguages === 'en' && p.opsi.autoDisplay === false && p.adaWadah && p.id === 'google_translate_element', JSON.stringify(p));
    cek('tombol kini bertanda EN', (await tombol.innerText()).trim() === 'EN');
    await tombol.click(); await nampak(panel, true);
    cek('English terpilih di panel', (await panel.locator('[aria-checked=true]').innerText()).includes('English'));
    if (out) await page.screenshot({ path: path.join(out, 'dropdown-desktop-en.png'), clip: { x: 640, y: 0, width: 640, height: 320 } });
    await page.keyboard.press('Escape');

    // kunjungan berikutnya tetap English (memuat Google lagi), halaman lain juga
    google.length = 0;
    await page.goto(base + '/about', { waitUntil: 'load' });
    await page.waitForTimeout(500);
    cek('halaman lain: pilihan English bertahan, Google dimuat', google.length === 1 && (await tombol.innerText()).trim() === 'EN', JSON.stringify(google));
    const gayaSembunyi = await page.evaluate(() => getComputedStyle(document.body).top);
    cek('body top tetap 0 (bilah Google tidak menggeser layout)', gayaSembunyi === '0px' || gayaSembunyi === 'auto', gayaSembunyi);

    // kembali ke Indonesia
    await tombol.click(); await nampak(panel, true);
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), panel.getByRole('menuitemradio', { name: /Bahasa Indonesia/ }).click()]);
    k = await kuki(ctx);
    cek('kuki dihapus setelah kembali ke Indonesia', !('lms_bahasa' in k) && !('googtrans' in k), JSON.stringify(k));
    google.length = 0;
    await page.goto(base + '/', { waitUntil: 'load' });
    await page.waitForTimeout(400);
    cek('setelah kembali ke Indonesia: nol permintaan ke Google dan tombol ID', google.length === 0 && (await tombol.innerText()).trim() === 'ID', JSON.stringify(google));
    await ctx.close();
  }

  // ---------------------------------------------------------------- HP
  for (const [lebar, tinggi] of [[320, 568], [360, 640], [390, 844]]) {
    const { ctx, page, google } = await konteks(browser, lebar, tinggi, true);
    await page.goto(base + '/', { waitUntil: 'load' });
    cek(`HP ${lebar}: dropdown desktop tidak tampil di header`, !(await page.locator('[data-pilihan-bahasa]').isVisible()));
    cek(`HP ${lebar}: tanpa luapan mendatar`, !(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)));
    await page.locator('button[aria-label="Buka menu"]').tap();
    const blok = page.locator('[data-pilihan-bahasa-hp]');
    await blok.scrollIntoViewIfNeeded();
    cek(`HP ${lebar}: blok pilihan bahasa tampil di panel menu`, await blok.isVisible());
    const ukuran = await blok.locator('button').evaluateAll((bs) => bs.map((b) => ({ t: b.innerText.trim(), h: Math.round(b.getBoundingClientRect().height), w: Math.round(b.getBoundingClientRect().width), p: b.getAttribute('aria-pressed') })));
    cek(`HP ${lebar}: dua tombol >= 44 px, Indonesia terpilih`, ukuran.length === 2 && ukuran.every((u) => u.h >= 44 && u.w >= 44) && ukuran[0].p === 'true' && ukuran[1].p === 'false', JSON.stringify(ukuran));
    if (out && lebar === 360) await page.screenshot({ path: path.join(out, 'panel-hp-360.png') });
    cek(`HP ${lebar}: nol permintaan ke Google sebelum memilih`, google.length === 0);
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), blok.getByRole('button', { name: 'English' }).tap()]);
    await page.waitForTimeout(400);
    cek(`HP ${lebar}: setelah memilih English, Google dimuat satu kali`, google.length === 1, JSON.stringify(google));
    await ctx.close();
  }

  await browser.close();
  console.log(`\nRINGKASAN: ${lulus} lulus, ${gagal} gagal`);
  process.exit(gagal ? 1 : 0);
})().catch((e) => { console.error('harness galat:', e.message); process.exit(2); });
