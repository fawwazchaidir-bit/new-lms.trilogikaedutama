// Tangkapan layar SEBELUM (aed5efe) dan SESUDAH (HEAD) untuk bukti "Rapi-rapi: sisa audit L-16". HANYA server uji LOKAL (lihat README.md).
//
//   SANDI_UJI=... BASE_SEBELUM=http://127.0.0.1:8270 node bukti.cjs <BASE_SESUDAH> <direktori-keluaran-png>
//   lalu: python3 rakit-bukti.py <direktori-keluaran-png> <direktori-jpeg>        (menyandingkan SEBELUM | SESUDAH, JPEG kecil)
//
// Adegan (HP 390x844 DPR 2 kecuali dinyatakan lain; desktop 1440x900 DPR 1):
//   k1-posttest-jaringan-lambat  Post-Test, /livewire/update ditahan 3000 ms, 700 ms sesudah mengetuk satu pilihan ("n/N terjawab" dan aria-pressed)
//   a2-admin-360                 Kursus di 360x640 (padding isi 28 -> 16 px)
//   a4-hapus-gambar              modal pelajaran Teks: tombol hapus gambar 24 -> 44 px
//   a5-nilai-tugas               modal Nilai Tugas Harian: form membungkus kotak info (jarak 0 -> 24 px)
//   a6-hitung-ulang              tabel Nilai digulir ke kolom Aksi: tombol Hitung Ulang 37x32 -> 61x44
//   b1-kurikulum-seret           Kurikulum, tahan 300 ms pada handle lalu seret (sentuh); SortableJS dari bundel lokal
//   a3-fokus-papan-ketik-1440    desktop: Tab ke baris pelajaran menampakkan tombol aksi
//   b1-modal-trix-1440           desktop: modal pelajaran dengan editor Trix (harus tampak sama)
// Dialog confirm() asli TIDAK tertangkap tangkapan layar (headless): teksnya dicatat di dialog-k2.json.
// SEBELUM memakai CDN lama yang dijawab dari berkas npm versi sama (trix 2.0.8, sortablejs 1.15.0); byte CDN asli unverified.
'use strict';
const fs = require('fs');
const path = require('path');
const lib = require('../harness-l16a/lib.cjs');

const SESUDAH = (process.argv[2] || '').replace(/\/$/, '');
const OUT = path.resolve(process.argv[3] || '');
const SEBELUM = (process.env.BASE_SEBELUM || '').replace(/\/$/, '');
const APP = path.resolve(process.env.RR_APP || path.join(__dirname, '..', '..', '..'));
const NM = path.join(APP, 'node_modules');
const URLS = process.env.URLS || '/tmp/l16a-urls.json';
const tidur = (ms) => new Promise((r) => setTimeout(r, ms));
if (!SESUDAH || !SEBELUM || !process.argv[3] || !process.env.SANDI_UJI) { console.error('pakai: SANDI_UJI=... BASE_SEBELUM=... node bukti.cjs <BASE_SESUDAH> <dir-keluaran>'); process.exit(2); }
const JUDUL_PELAJARAN_RR = 'RR: Materi Teks dengan Tiga Gambar';

let browser; let urls;
const dialogK2 = {};

async function ctxUntuk(base, ukuran, email, dpr) {
  const ctx = await lib.konteksPengguna(browser, base, ukuran, email, dpr ? { deviceScaleFactor: dpr } : {});
  if (base === SEBELUM) {
    const f = (rel) => fs.readFileSync(path.join(NM, rel));
    await ctx.route(/cdn\.jsdelivr\.net\/npm\/sortablejs@1\.15\.0\/Sortable\.min\.js/, (r) => r.fulfill({ status: 200, contentType: 'text/javascript', body: f('sortablejs/Sortable.min.js') }));
    await ctx.route(/unpkg\.com\/trix@2\.0\.8\/dist\/trix\.css/, (r) => r.fulfill({ status: 200, contentType: 'text/css', body: f('trix/dist/trix.css') }));
    await ctx.route(/unpkg\.com\/trix@2\.0\.8\/dist\/trix\.umd\.min\.js/, (r) => r.fulfill({ status: 200, contentType: 'text/javascript', body: f('trix/dist/trix.umd.min.js') }));
  }
  return ctx;
}
async function buka(ctx, base, jalur, ms = 900) {
  const page = await ctx.newPage();
  await page.goto(base + jalur, { waitUntil: 'load', timeout: 40000 });
  await lib.tunggu(page, ms);
  return page;
}
const bukaPelajaranRR = async (page) => {
  const id = await page.evaluate((judul) => { const e = [...document.querySelectorAll('[data-lesson-id]')].find((x) => x.textContent.includes(judul)); return e ? e.dataset.lessonId : null; }, JUDUL_PELAJARAN_RR);
  await page.locator(`[data-lesson-id="${id}"] button[wire\\:click^="openLessonModal"]`).first().click();
};

async function adegan(base, tag) {
  const dir = path.join(OUT, tag);
  fs.mkdirSync(dir, { recursive: true });
  const simpan = (page, nama, opsi = {}) => page.screenshot({ path: path.join(dir, nama + '.png'), animations: 'disabled', ...opsi });
  const sembunyikanWaktu = (page) => page.addStyleTag({ content: '[x-text="formatTime(seconds)"]{visibility:hidden!important}' });

  // --- K1/K3/K2: Post-Test di jaringan lambat
  {
    lib.aturUlangPeserta(APP, 'david@trilogika.id');
    const ctx = await ctxUntuk(base, '390x844', 'david@trilogika.id', 2);
    const page = await buka(ctx, base, urls.posttest_jalan.path);
    await sembunyikanWaktu(page);
    await page.route('**/livewire/update', async (r) => { await tidur(3000); try { await r.continue(); } catch (e) { /* ditutup */ } });
    const [q, o] = await page.evaluate(() => { for (const b of document.querySelectorAll('button[data-q][data-o]')) { if (!document.querySelector(`button[data-q="${b.dataset.q}"][aria-pressed="true"]`)) return [b.dataset.q, b.dataset.o]; } return null; });
    const sel = `button[data-q="${q}"][data-o="${o}"]`;
    await page.locator(sel).evaluate((e) => e.scrollIntoView({ block: 'center' }));
    await tidur(400);
    const dialogs = [];
    page.on('dialog', async (d) => { dialogs.push(d.message()); await d.dismiss(); });
    await page.locator(sel).tap();
    await tidur(700);
    await simpan(page, 'k1-posttest-jaringan-lambat');
    await page.locator('.kelas-bar-bawah button[wire\\:click^="submit"]').dispatchEvent('click');
    await tidur(150);
    dialogK2[tag] = { dialog700msSesudahKetukan: dialogs[0] || null };
    // waktu klien dipaksa 0 detik
    await page.evaluate(() => { const sp = document.querySelector('[x-text="formatTime(seconds)"]'); window.Alpine.$data(sp).seconds = 0; });
    await tidur(250);
    await page.locator('.kelas-bar-bawah button[wire\\:click^="submit"]').dispatchEvent('click');
    await tidur(150);
    dialogK2[tag].dialogSaatWaktuHabis = dialogs[1] || null;
    await ctx.close();
    lib.aturUlangPeserta(APP, 'david@trilogika.id');
  }
  // --- A2: Kursus di 360x640
  {
    const ctx = await ctxUntuk(base, '360x640', 'superadmin@trilogika.id', 2);
    const page = await buka(ctx, base, '/admin/courses');
    await page.evaluate(() => { const m = document.querySelector('main'); if (m) m.scrollTop = 0; });
    await simpan(page, 'a2-admin-360');
    await ctx.close();
  }
  // --- A4: modal pelajaran Teks, bagian "Gambar dalam Artikel"
  {
    const ctx = await ctxUntuk(base, '390x844', 'superadmin@trilogika.id', 2);
    const page = await buka(ctx, base, '/admin/courses/1/curriculum');
    await bukaPelajaranRR(page);
    await page.waitForSelector('button[wire\\:click^="removeArticleImage"]', { timeout: 10000 });
    await tidur(900);
    await page.evaluate(() => {
      const panel = [...document.querySelectorAll('.modal-hp')].pop(); const t = document.querySelector('button[wire\\:click^="removeArticleImage"]');
      const r = t.parentElement.getBoundingClientRect(); const p = panel.getBoundingClientRect();
      panel.scrollTop += r.top + r.height / 2 - (p.top + (p.height - 90) / 2);
    });
    await tidur(300);
    await simpan(page, 'a4-hapus-gambar');
    await ctx.close();
  }
  // --- A5: modal Nilai Tugas Harian
  {
    const ctx = await ctxUntuk(base, '390x844', 'superadmin@trilogika.id', 2);
    const page = await buka(ctx, base, '/admin/courses/1/edit?tab=lesson-submissions');
    await page.locator('[wire\\:click^="openGradingModal"]').first().click();
    await tidur(1000);
    await simpan(page, 'a5-nilai-tugas');
    await ctx.close();
  }
  // --- A6: tabel Nilai digulir ke kolom Aksi
  {
    const ctx = await ctxUntuk(base, '390x844', 'superadmin@trilogika.id', 2);
    const page = await buka(ctx, base, '/admin/courses/3/grades');
    // bingkai merah (hanya di tangkapan layar) memperlihatkan kotak sentuh tombol Hitung Ulang
    await page.addStyleTag({ content: 'button[wire\\:click^="recalculateOne"]{outline:2px solid #e11d48;outline-offset:0}' });
    await page.evaluate(() => { const w = document.querySelector('.overflow-x-auto'); if (w) w.scrollLeft = w.scrollWidth; document.querySelector('button[wire\\:click^="recalculateOne"]').scrollIntoView({ block: 'center' }); });
    await tidur(400);
    await simpan(page, 'a6-hitung-ulang');
    await ctx.close();
  }
  // --- B1: seret Kurikulum (sentuh): tahan 300 ms pada handle, seret ke bawah, tangkap di tengah seretan, lalu kembalikan ke tempat semula
  {
    const ctx = await ctxUntuk(base, '390x844', 'superadmin@trilogika.id', 2);
    const page = await buka(ctx, base, '/admin/courses/1/curriculum');
    const cdp = await ctx.newCDPSession(page);
    const sentuh = (type, x, y) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: type === 'touchEnd' ? [] : [{ x, y, id: 1 }] });
    await page.evaluate(() => { const e = document.querySelector('[data-lesson-id]'); const m = document.querySelector('main'); m.scrollTop = e.getBoundingClientRect().top + m.scrollTop - 260; });
    await tidur(400);
    const g = await page.evaluate(() => { const b = [...document.querySelectorAll('[data-lesson-id]')].slice(0, 2); const hd = b[0].querySelector('.drag-handle').getBoundingClientRect(); const r1 = b[1].getBoundingClientRect(); return { hx: hd.left + hd.width / 2, hy: hd.top + hd.height / 2, ty: r1.top + r1.height / 2 + 20 }; });
    await sentuh('touchStart', g.hx, g.hy);
    await tidur(350);
    for (let i = 1; i <= 8; i++) { await sentuh('touchMove', g.hx, g.hy + ((g.ty - g.hy) * i) / 8); await tidur(30); }
    await tidur(250);
    await simpan(page, 'b1-kurikulum-seret');
    for (let i = 7; i >= 0; i--) { await sentuh('touchMove', g.hx, g.hy + ((g.ty - g.hy) * i) / 8); await tidur(30); }
    await sentuh('touchEnd', g.hx, g.hy);
    await tidur(800);
    await ctx.close();
  }
  // --- A3 desktop: Tab ke baris pelajaran
  {
    const ctx = await ctxUntuk(base, '1440x900', 'superadmin@trilogika.id');
    const page = await buka(ctx, base, '/admin/courses/1/curriculum');
    await page.mouse.move(2, 2);
    for (let i = 0; i < 400; i++) { await page.keyboard.press('Tab'); if (await page.evaluate(() => !!(document.activeElement && document.activeElement.closest('[data-lesson-id="1"]')))) break; }
    await tidur(500);
    await page.evaluate(() => { const e = document.querySelector('[data-lesson-id="1"]'); const m = document.querySelector('main'); m.scrollTop = e.getBoundingClientRect().top + m.scrollTop - 220; });
    await tidur(300);
    await simpan(page, 'a3-fokus-papan-ketik-1440');
    await ctx.close();
  }
  // --- B1 desktop: modal pelajaran dengan Trix
  {
    const ctx = await ctxUntuk(base, '1440x900', 'superadmin@trilogika.id');
    const page = await buka(ctx, base, '/admin/courses/1/curriculum');
    await bukaPelajaranRR(page);
    await page.waitForSelector('trix-editor', { timeout: 10000 });
    await tidur(1200);
    await page.mouse.move(2, 2);
    await simpan(page, 'b1-modal-trix-1440');
    await ctx.close();
  }
}

(async () => {
  urls = lib.muatHalaman(URLS);
  browser = await lib.bukaBrowser();
  for (const [base, tag] of [[SEBELUM, 'sebelum'], [SESUDAH, 'sesudah']]) { console.log('adegan', tag); await adegan(base, tag); }
  fs.writeFileSync(path.join(OUT, 'dialog-k2.json'), JSON.stringify(dialogK2, null, 2));
  await browser.close();
  console.log('selesai:', OUT);
})().catch((e) => { console.error('GALAT', e); process.exit(1); });
