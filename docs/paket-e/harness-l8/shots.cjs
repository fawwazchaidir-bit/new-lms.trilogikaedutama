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
// Lulus bila SEMUA kombinasi memenuhi tiga pemeriksaan (ronde 2 menambah dua yang terakhir, tinjauan R2E-5):
//   1. document.documentElement.scrollWidth sama dengan atau kurang dari lebar layar;
//   2. tidak ada elemen yang tepi kanannya (atau kirinya) keluar dari tabel pembungkus `.wadah`: scrollWidth hanya melihat lebar dokumen, jadi
//      isi yang menembus kartu tetapi masih muat di layar lebar (mis. 700 px) lolos dari pemeriksaan 1;
//   3. tidak ada kata pendek (<= 24 karakter, dipecah juga di tanda hubung) yang terputus di tengah antarbaris. Pada keadaan `normal`, `gelap`,
//      dan `gambar-diblokir` jumlahnya harus NOL; pada `tanpa-style` (tanpa media query, kolom label sempit) yang wajib nol hanya kata di sel
//      label (`td.lbl`, `td.bt-lbl`), sedangkan kata lain (email panjang di kolom nilai) hanya dilaporkan sebagai INFO karena tak terhindarkan.
// Keluaran memuat elemen penyebab (tag, kelas, awal teks) untuk setiap kombinasi yang gagal, supaya perbaikan tidak perlu menebak. Chromium
// memakai font cadangan Linux; font klien email nyata unverified.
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

// Dijalankan DI DALAM halaman (page.evaluate). Mengembalikan elemen terdalam yang keluar dari `.wadah` dan kata pendek yang terputus antarbaris.
function ukurKualitas() {
  const wadah = document.querySelector('.wadah');
  const wr = wadah.getBoundingClientRect();
  const hasil = { luarWadah: [], kataPutus: [], kataPutusLabel: [] };
  for (const el of wadah.querySelectorAll('*')) {
    if (getComputedStyle(el).display === 'none') continue;
    const r = el.getBoundingClientRect();
    if (r.width === 0 && r.height === 0) continue;
    if (r.right <= wr.right + 0.5 && r.left >= wr.left - 0.5) continue;
    if (Array.from(el.children).some((c) => { const cr = c.getBoundingClientRect(); return cr.right > wr.right + 0.5 || cr.left < wr.left - 0.5; })) continue;
    hasil.luarWadah.push(`${el.tagName.toLowerCase()}${el.className ? '.' + String(el.className).trim().split(/\s+/).join('.') : ''} kiri=${Math.round(r.left)} kanan=${Math.round(r.right)} "${(el.textContent || '').trim().slice(0, 30)}"`);
  }
  const walker = document.createTreeWalker(wadah, NodeFilter.SHOW_TEXT);
  let n;
  while ((n = walker.nextNode())) {
    const txt = n.textContent;
    const induk = n.parentElement;
    if (!txt.trim() || !induk || getComputedStyle(induk).display === 'none') continue;
    if (induk.closest('div[style*="max-height:0"]')) continue; // pre-header tersembunyi
    const sel = induk.closest('td');
    const sellabel = !!sel && (sel.classList.contains('lbl') || sel.classList.contains('bt-lbl'));
    // tautan cadangan (URL) sengaja boleh pecah di mana saja (word-break:break-all)
    if (getComputedStyle(induk).wordBreak === 'break-all') continue;
    // kata = potongan tanpa spasi, tanda hubung, atau garis miring (ketiganya titik putus yang sah)
    const re = /[^\s\-–\/]+/g;
    let m;
    while ((m = re.exec(txt))) {
      if (m[0].length > 24) continue;
      const rg = document.createRange();
      rg.setStart(n, m.index);
      rg.setEnd(n, m.index + m[0].length);
      const rs = Array.from(rg.getClientRects()).filter((r) => r.width > 0);
      if (rs.length > 1 && new Set(rs.map((r) => Math.round(r.top / 4))).size > 1) {
        (sellabel ? hasil.kataPutusLabel : hasil.kataPutus).push(m[0]);
      }
    }
  }
  return hasil;
}

async function gerbangLebar() {
  const berkas = fs.readdirSync(dir).filter((f) => f.endsWith('.html')).sort();
  if (berkas.length === 0) { console.error('tidak ada .html di ' + dir); process.exit(2); }
  const browser = await chromium.launch();
  let kombinasi = 0;
  let luap = 0;
  let luarWadah = 0;
  let kataPutus = 0;
  let info = 0;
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
        const mutu = await page.evaluate(ukurKualitas);
        kombinasi++;
        const kunci = `${k.nama}@${w}`;
        terburuk[kunci] = Math.max(terburuk[kunci] || 0, lebar);
        if (lebar > w) {
          luap++;
          const sebab = await page.evaluate(penyebab, w);
          console.log(`LUAP  ${f.padEnd(34)} ${k.nama.padEnd(16)} ${String(w).padStart(3)} px  scrollWidth ${lebar}  ${sebab.join(' | ')}`);
        }
        if (mutu.luarWadah.length) {
          luarWadah++;
          console.log(`LUAR-WADAH ${f.padEnd(30)} ${k.nama.padEnd(16)} ${String(w).padStart(3)} px  ${mutu.luarWadah.slice(0, 2).join(' | ')}`);
        }
        // Kata pendek terputus: wajib nol pada keadaan berstyle; pada tanpa-style hanya kata di sel label yang wajib nol.
        const wajib = k.tanpaStyle ? mutu.kataPutusLabel : mutu.kataPutus.concat(mutu.kataPutusLabel);
        if (wajib.length) {
          kataPutus++;
          console.log(`KATA-PUTUS ${f.padEnd(30)} ${k.nama.padEnd(16)} ${String(w).padStart(3)} px  ${[...new Set(wajib)].slice(0, 6).join(', ')}`);
        } else if (k.tanpaStyle && mutu.kataPutus.length) {
          info++;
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
  console.log(`INFO ${info} kombinasi tanpa-style memuat kata non-label yang terputus (email/nilai lebih panjang dari kolomnya; tak terhindarkan tanpa media query)`);
  const gagal = luap + luarWadah + kataPutus;
  console.log(gagal === 0
    ? `LULUS ${kombinasi} kombinasi: tanpa luapan mendatar, tanpa elemen di luar wadah, tanpa kata pendek terputus`
    : `GAGAL ${kombinasi} kombinasi: luapan mendatar ${luap}, elemen di luar wadah ${luarWadah}, kata pendek terputus ${kataPutus}`);
  if (gagal > 0) process.exit(1);
}

(gerbang ? gerbangLebar() : tanpaStyle ? tanpaStyleHP() : bawaan()).catch((e) => { console.error(e); process.exit(1); });
