#!/usr/bin/env node
// Harness Chromium: pilihan bahasa Indonesia/English di navbar beranda (Google Translate dimuat malas).
// HANYA untuk server lokal dengan TRANSLATE_SWITCHER_ENABLED=true (cara menjalankan: docs/paket-e/PILIHAN-BAHASA.md). Tidak ada kata sandi atau akun di berkas ini.
//
//   node docs/paket-e/harness-bahasa/e2e.cjs http://127.0.0.1:8000 [--out <dir>] [--masuk email1,email2] [--verbose]
//   --masuk: akun uji (kata sandi dari lingkungan SANDI_UJI) untuk mengukur navbar pengguna masuk; tanpa opsi ini hanya tamu.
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
const masuk = process.argv.includes('--masuk') ? process.argv[process.argv.indexOf('--masuk') + 1].split(',') : [];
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
      cek(`desktop ${url}: dropdown ada dan bertanda ID`, (await page.locator('[data-pilihan-bahasa] button[aria-controls="panel-bahasa"]').innerText()).trim() === 'ID');
    }
    cek('privasi: nol permintaan ke Google selama Bahasa Indonesia (4 halaman)', google.length === 0, JSON.stringify(google));

    await page.goto(base + '/', { waitUntil: 'load' });
    const tombol = page.locator('[data-pilihan-bahasa] button[aria-controls="panel-bahasa"]');
    const panel = page.locator('#panel-bahasa');
    cek('panel tertutup di awal', !(await panel.isVisible()));
    await tombol.click();
    cek('klik membuka panel', await nampak(panel, true));
    cek('panel: Bahasa Indonesia bertanda aria-current, English tidak', (await panel.locator('[aria-current=true]').innerText()).includes('Bahasa Indonesia') && (await panel.locator('button[lang=en]').getAttribute('aria-current')) === null);
    cek('aria-expanded=true saat terbuka dan nama aksesibel memuat "ID"', (await tombol.getAttribute('aria-expanded')) === 'true' && /^ID:/.test(await tombol.getAttribute('aria-label')), await tombol.getAttribute('aria-label'));
    if (out) await page.screenshot({ path: path.join(out, 'dropdown-desktop-id.png'), clip: { x: 640, y: 0, width: 640, height: 320 } });
    await page.keyboard.press('Escape');
    cek('Escape menutup panel', await nampak(panel, false));
    await tombol.click(); await nampak(panel, true); await page.mouse.click(5, 5);
    cek('klik di luar menutup panel', await nampak(panel, false));
    // papan ketik: Enter membuka, Escape menutup dan mengembalikan fokus ke tombol, Tab keluar dari wadah menutup panel
    await tombol.focus(); await page.keyboard.press('Enter');
    cek('Enter membuka panel', await nampak(panel, true));
    await page.keyboard.press('Escape');
    cek('Escape menutup panel dan fokus kembali ke tombol', (await nampak(panel, false)) && (await page.evaluate(() => document.activeElement && document.activeElement.getAttribute('aria-controls') === 'panel-bahasa')));
    await tombol.focus(); await page.keyboard.press('Enter'); await nampak(panel, true);
    for (let i = 0; i < 3; i++) await page.keyboard.press('Tab');
    cek('Tab keluar dari dropdown menutup panel', await nampak(panel, false));
    // antarmuka bawaan Google (contoh elemen yang biasa disisipkan) harus tersembunyi dan tidak menggeser layout
    const gaya = await page.evaluate(() => {
      document.body.insertAdjacentHTML('afterbegin', '<iframe class="goog-te-banner-frame skiptranslate" id="uji-banner" style="display:block;height:40px"></iframe><div class="skiptranslate" id="uji-wadah" style="display:block"></div><div id="goog-gt-tt" style="display:block"></div>');
      document.body.style.top = '40px';
      const d = (id) => getComputedStyle(document.getElementById(id)).display;
      const hasil = { banner: d('uji-banner'), wadah: d('uji-wadah'), tip: d('goog-gt-tt'), top: getComputedStyle(document.body).top };
      ['uji-banner', 'uji-wadah', 'goog-gt-tt'].forEach((id) => document.getElementById(id).remove()); document.body.style.top = '';
      return hasil;
    });
    cek('CSS penyembunyi: bilah, wadah, dan balon Google tersembunyi; body top 0 walau Google menulis 40px', gaya.banner === 'none' && gaya.wadah === 'none' && gaya.tip === 'none' && gaya.top === '0px', JSON.stringify(gaya));
    const geometri = await page.evaluate(() => { const h = document.querySelector('#header nav'); const d = document.querySelector('[data-pilihan-bahasa]'); const b = d.getBoundingClientRect(); const nav = h.getBoundingClientRect(); return { dropdownKiriNav: b.left > nav.right - 1, tinggiBaris: Math.round(b.height), luap: document.documentElement.scrollWidth > innerWidth }; });
    cek('navbar: dropdown di kanan menu, satu baris, tanpa luapan', geometri.dropdownKiriNav && geometri.tinggiBaris <= 28 && !geometri.luap, JSON.stringify(geometri));

    // pilih English
    await tombol.click(); await nampak(panel, true);
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), panel.getByRole('button', { name: /English/ }).click()]);
    let k = await kuki(ctx);
    cek('kuki lms_bahasa=en dan googtrans=/id/en setelah memilih English', k.lms_bahasa === 'en' && (k.googtrans === '/id/en' || k.googtrans === '%2Fid%2Fen'), JSON.stringify(k));
    await page.waitForFunction(() => window.__tiruan && window.__tiruan.panggilan.length > 0, null, { timeout: 5000 }).catch(() => {});
    cek('skrip element.js diminta setelah memilih English (tepat satu kali)', google.length === 1 && /translate_a\/element\.js\?cb=lmsTerjemahanSiap/.test(google[0]), JSON.stringify(google));
    const p = await page.evaluate(() => window.__tiruan && window.__tiruan.panggilan[0]);
    cek('TranslateElement: pageLanguage id, includedLanguages en, autoDisplay false, wadah ada', !!p && p.opsi.pageLanguage === 'id' && p.opsi.includedLanguages === 'en' && p.opsi.autoDisplay === false && p.adaWadah && p.id === 'google_translate_element', JSON.stringify(p));
    cek('tombol kini bertanda EN', (await tombol.innerText()).trim() === 'EN');
    await tombol.click(); await nampak(panel, true);
    cek('English terpilih di panel (aria-current) dan nama aksesibel berawalan EN', (await panel.locator('[aria-current=true]').innerText()).includes('English') && /^EN:/.test(await tombol.getAttribute('aria-label')));
    if (out) await page.screenshot({ path: path.join(out, 'dropdown-desktop-en.png'), clip: { x: 640, y: 0, width: 640, height: 320 } });
    await page.keyboard.press('Escape');

    // kunjungan berikutnya tetap English (memuat Google lagi), halaman lain juga
    google.length = 0;
    await page.goto(base + '/about', { waitUntil: 'load' });
    await page.waitForTimeout(500);
    cek('halaman lain: pilihan English bertahan, Google dimuat', google.length === 1 && (await tombol.innerText()).trim() === 'EN', JSON.stringify(google));

    // kembali ke Indonesia
    await tombol.click(); await nampak(panel, true);
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), panel.getByRole('button', { name: /Bahasa Indonesia/ }).click()]);
    k = await kuki(ctx);
    cek('kuki dihapus setelah kembali ke Indonesia', !('lms_bahasa' in k) && !('googtrans' in k), JSON.stringify(k));
    google.length = 0;
    await page.goto(base + '/', { waitUntil: 'load' });
    await page.waitForTimeout(400);
    cek('setelah kembali ke Indonesia: nol permintaan ke Google dan tombol ID', google.length === 0 && (await tombol.innerText()).trim() === 'ID', JSON.stringify(google));
    await ctx.close();
  }

  // ---------------------------------------------------------------- Google gagal dimuat (pemblokir iklan, jaringan kantor)
  {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await ctx.newPage();
    await page.route(GOOGLE, (route) => route.abort());
    await page.goto(base + '/', { waitUntil: 'load' });
    const tombol = page.locator('[data-pilihan-bahasa] button[aria-controls="panel-bahasa"]');
    const panel = page.locator('#panel-bahasa');
    await tombol.click(); await nampak(panel, true);
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), panel.getByRole('button', { name: /English/ }).click()]);
    const catatan = page.locator('[data-pilihan-bahasa] p[role=status]');
    const tampil = await nampak(catatan, true);
    const k2 = await kuki(ctx);
    cek('Google gagal dimuat: catatan "tidak dapat dimuat" tampil, tombol kembali ke ID', tampil && (await tombol.innerText()).trim() === 'ID');
    cek('Google gagal dimuat: cookie lms_bahasa dan googtrans dihapus (tidak macet di English)', !('lms_bahasa' in k2) && !('googtrans' in k2), JSON.stringify(Object.keys(k2)));
    await ctx.close();
  }

  // ---------------------------------------------------------------- lebar navbar desktop (menu tidak boleh patah baris)
  {
    const akun = [['tamu', null], ...masuk.map((e) => [e, e])];
    for (const [nama, email] of akun) {
      for (const lebar of [1024, 1100, 1280]) {
        const { ctx, page } = await konteks(browser, lebar, 800, false);
        if (email) {
          await page.goto(base + '/login', { waitUntil: 'domcontentloaded' });
          await page.fill('input[name=email]', email); await page.fill('input[name=password]', process.env.SANDI_UJI || '');
          await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => {}), page.click('button[type=submit]')]);
        }
        await page.goto(base + '/', { waitUntil: 'load' });
        const u = await page.evaluate(() => ({
          patah: [...document.querySelectorAll('#header nav a')].filter((a) => a.getBoundingClientRect().height > 26).map((a) => a.innerText.trim()),
          luap: document.documentElement.scrollWidth > innerWidth,
        }));
        cek(`navbar ${nama} ${lebar}px: tautan menu satu baris dan tanpa luapan`, u.patah.length === 0 && !u.luap, JSON.stringify(u));
        await ctx.close();
      }
    }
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
