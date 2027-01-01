// Tangkapan layar dan gerbang lebar Chromium untuk pratinjau email L-8 (HANYA membaca HTML hasil render-l8.php). Pakai:
//   node docs/paket-e/harness-l8/shots.cjs <direktori-html> <direktori-png> [jpeg]
//   node docs/paket-e/harness-l8/shots.cjs <direktori-html> <direktori-png> gerbang
//   node docs/paket-e/harness-l8/shots.cjs <direktori-html> <direktori-png> tanpa-style
//
// Mode bawaan: tiga tampilan per email (desktop 700x1000, HP 375x812 DPR 2, mode gelap prefers-color-scheme: dark 700x1000) disimpan sebagai
// PNG (atau JPEG). Gagal (kode keluar 1) bila ada tampilan yang meluap mendatar (scrollWidth melebihi lebar layar) atau gambar yang tidak
// termuat (logo, centang, ikon PDF).
//
// Mode `gerbang` (tinjauan RE-2, RE-4, RE-5, RE-6): TANPA tangkapan layar; setiap berkas .html di direktori (termasuk surat uji tekanan `v-*`
// dari `render-l8.php --varian`) diukur pada lima lebar layar (320, 360, 375, 414, 700 px) dalam empat keadaan klien:
//   normal          : apa adanya;
//   tanpa-style     : blok <style> dibuang (Gmail aplikasi untuk akun non-Google dan gerbang surel korporat), jadi tanpa media query;
//   gelap           : prefers-color-scheme: dark;
//   gambar-diblokir : semua PNG digagalkan (Outlook desktop bawaan).
// Lulus bila document.documentElement.scrollWidth sama dengan atau kurang dari lebar layar pada SEMUA kombinasi. Keluaran memuat elemen
// penyebab (tag, kelas, awal teks) untuk setiap kombinasi yang meluap, supaya perbaikan tidak perlu menebak. Chromium memakai font cadangan
// Linux; font klien email nyata unverified.
//
// Mode `tanpa-style`: dua tangkapan per email (`<nama>-tanpa-style-320.png` dan `-375.png`, HP DPR 2, blok <style> dibuang) untuk bukti visual klien
// yang membuang <style>; gagal bila meluap.
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

if (!process.argv[2] || !process.argv[3]) { console.error('pakai: node shots.cjs <direktori-html> <direktori-png> [jpeg|gerbang]'); process.exit(2); }
const dir = path.resolve(process.argv[2]);
const out = path.resolve(process.argv[3]);
const opsiBaris = process.argv.slice(4);
const jpeg = opsiBaris.includes('jpeg');
const gerbang = opsiBaris.includes('gerbang');
const tanpaStyle = opsiBaris.includes('tanpa-style');
fs.mkdirSync(out, { recursive: true });

const tampilan = [
  { nama: 'desktop', opsi: { viewport: { width: 700, height: 1000 }, deviceScaleFactor: 1, colorScheme: 'light' } },
  { nama: 'mobile', opsi: { viewport: { width: 375, height: 812 }, deviceScaleFactor: 2, colorScheme: 'light', isMobile: true } },
  { nama: 'gelap', opsi: { viewport: { width: 700, height: 1000 }, deviceScaleFactor: 1, colorScheme: 'dark' } },
];

async function bawaan() {
  let gagal = 0;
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
}

async function tanpaStyleHP() {
  let gagal = 0;
  const browser = await chromium.launch();
  const berkas = fs.readdirSync(dir).filter((f) => f.endsWith('.html')).sort();
  for (const f of berkas) {
    for (const w of [320, 375]) {
      const ctx = await browser.newContext({ viewport: { width: w, height: 700 }, deviceScaleFactor: 2, isMobile: true, colorScheme: 'light' });
      const page = await ctx.newPage();
      await page.goto('file://' + path.join(dir, f), { waitUntil: 'load' });
      await page.evaluate(() => document.querySelectorAll('style').forEach((st) => st.remove()));
      const lebar = await page.evaluate(() => document.documentElement.scrollWidth);
      const nama = `${f.replace(/\.html$/, '')}-tanpa-style-${w}.png`;
      await page.screenshot({ path: path.join(out, nama), fullPage: true });
      if (lebar > w) gagal++;
      console.log(lebar <= w ? 'LULUS' : 'GAGAL', nama, 'scrollWidth', lebar);
      await ctx.close();
    }
  }
  await browser.close();
  if (gagal > 0) { console.error(gagal + ' tampilan tanpa <style> meluap mendatar'); process.exit(1); }
}

const lebarLayar = [320, 360, 375, 414, 700];
const keadaan = [
  { nama: 'normal' },
  { nama: 'tanpa-style', tanpaStyle: true },
  { nama: 'gelap', colorScheme: 'dark' },
  { nama: 'gambar-diblokir', blokirGambar: true },
];

// Penyebab luapan: elemen terdalam yang tepi kanannya melewati lebar layar (maksimal tiga, dengan awal teksnya).
function penyebab(lebarLayarPx) {
  const hasil = [];
  for (const el of document.body.querySelectorAll('*')) {
    const r = el.getBoundingClientRect();
    if (r.width === 0 || r.right <= lebarLayarPx + 0.5) continue;
    if (Array.from(el.children).some((c) => c.getBoundingClientRect().right > lebarLayarPx + 0.5)) continue;
    hasil.push(`${el.tagName.toLowerCase()}${el.className ? '.' + String(el.className).trim().split(/\s+/).join('.') : ''} kanan=${Math.round(r.right)} "${(el.textContent || '').trim().slice(0, 40)}"`);
    if (hasil.length >= 3) break;
  }
  return hasil;
}

async function gerbangLebar() {
  const berkas = fs.readdirSync(dir).filter((f) => f.endsWith('.html')).sort();
  if (berkas.length === 0) { console.error('tidak ada .html di ' + dir); process.exit(2); }
  const browser = await chromium.launch();
  let kombinasi = 0;
  let luap = 0;
  const terburuk = {};
  for (const k of keadaan) {
    for (const w of lebarLayar) {
      const ctx = await browser.newContext({
        viewport: { width: w, height: 900 },
        deviceScaleFactor: 1,
        colorScheme: k.colorScheme || 'light',
        isMobile: w <= 480,
      });
      if (k.blokirGambar) await ctx.route('**/*.png', (r) => r.abort());
      const page = await ctx.newPage();
      for (const f of berkas) {
        await page.goto('file://' + path.join(dir, f), { waitUntil: 'load' });
        if (k.tanpaStyle) await page.evaluate(() => document.querySelectorAll('style').forEach((s) => s.remove()));
        const lebar = await page.evaluate(() => document.documentElement.scrollWidth);
        kombinasi++;
        const kunci = `${k.nama}@${w}`;
        terburuk[kunci] = Math.max(terburuk[kunci] || 0, lebar);
        if (lebar > w) {
          luap++;
          const sebab = await page.evaluate(penyebab, w);
          console.log(`LUAP  ${f.padEnd(34)} ${k.nama.padEnd(16)} ${String(w).padStart(3)} px  scrollWidth ${lebar}  ${sebab.join(' | ')}`);
        }
      }
      await ctx.close();
    }
  }
  await browser.close();
  console.log('\nscrollWidth terbesar per keadaan dan lebar layar (berkas ' + berkas.length + '):');
  for (const k of keadaan) {
    console.log('  ' + k.nama.padEnd(16) + lebarLayar.map((w) => `${w}:${terburuk[k.nama + '@' + w]}`).join('  '));
  }
  console.log(luap === 0 ? `LULUS ${kombinasi} kombinasi tanpa luapan mendatar` : `GAGAL ${luap} dari ${kombinasi} kombinasi meluap mendatar`);
  if (luap > 0) process.exit(1);
}

(gerbang ? gerbangLebar() : tanpaStyle ? tanpaStyleHP() : bawaan()).catch((e) => { console.error(e); process.exit(1); });
