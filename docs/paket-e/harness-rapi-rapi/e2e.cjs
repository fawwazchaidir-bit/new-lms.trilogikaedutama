// Uji end-to-end "Rapi-rapi: sisa audit L-16" (butir K1-K6, A1-A6, B1) di Chromium + Playwright. MANDIRI: hanya butuh `playwright`, server aplikasi uji yang sudah
// di-seed (lihat README.md), dan Python 3 + Pillow + numpy untuk kelompok PX. Semua host luar diblokir (CDN, font, YouTube, Midtrans tidak dihubungi).
// HANYA DB LOKAL uji (APP_ENV=local); jangan pernah diarahkan ke produksi.
//
//   SANDI_UJI=... node e2e.cjs <BASE_URL>          atau   BASE=... SANDI_UJI=... node e2e.cjs
//   SANDI_UJI     kata sandi akun uji (satu sandi untuk semua akun); TIDAK ada di repo. Juga dibaca seed-l16a.php --reset yang dipanggil harness ini.
//   URLS          berkas alamat halaman keluaran `seed-l16a.php --urls=...` (bawaan /tmp/l16a-urls.json)
//   BASE_SEBELUM  (opsional) URL server DASAR (aed5efe, dari `git archive`) pada DB dan storage YANG SAMA. Mengaktifkan kolom "SEBELUM" (angka pembanding,
//                 hanya dicetak) dan kelompok PX (selisih piksel desktop). CDN lama (unpkg/jsdelivr) di server dasar dijawab dari berkas npm yang SAMA
//                 versinya (trix 2.0.8, sortablejs 1.15.0): ini BUKAN byte CDN asli (unverified).
//   BASE_BANNER   (opsional) URL server SESUDAH yang TANPA kunci Midtrans (banner galat konfigurasi tampil) untuk memeriksa kesejajaran banner (A2).
//   RR_APP        akar repo (bawaan: tiga tingkat di atas berkas ini). Dipakai untuk `seed-l16a.php --reset`, berkas npm, dan public/build.
//   STORAGE_UJI   (opsional) LARAVEL_STORAGE_PATH server uji: mengaktifkan K4 (hitung berkas di app/private/lesson_submissions).
//   SUITE         daftar kelompok dipisah koma, bawaan semua kecuali PX bila BASE_SEBELUM kosong: K6,K1,K2,K3,K4,K5,A1,A2,A3,A4,A5,A6,B1,PX
//   KELUARAN      direktori keluaran PX (tangkapan layar + json); bawaan: direktori sementara
//   PX_FILTER     (opsional) ekspresi reguler atas "<peran>-<halaman>" untuk mengulang sebagian PX, mis. 'tugas-harian-modal|kuis-awal'
//
// Keluar dengan kode 0 bila semua asersi lulus, 1 bila ada yang gagal, 2 bila skrip crash. Mencetak "RINGKASAN: N lulus, M gagal, K dilewati".
//
// Kelompok:
//   K6  <html lang="id"> pada semua dokumen publik yang diperiksa (symposium: /, /about, /courses, /help-center, validasi sertifikat), login, register, dan layout kelas/admin
//   K1  jumlah "n/N terjawab" (bar waktu dan bar kirim) berubah seketika di Pre/Post-Test dengan jaringan 3000 ms; kuis tidak berubah; hitungan monoton, tidak ganda,
//       kembali ke angka server bila server gagal, dan tidak mundur oleh balasan poll yang basi
//   K2  teks dialog kirim: saat berjalan, saat waktu habis (klien 0 detik), dan saat semua terjawab; peringatan "1 kali"/"tidak dapat diubah" ada di semua cabang
//   K3  aria-pressed mengikuti pilihan lokal seketika dan tetap benar sesudah balasan server
//   K4  kirim ulang tugas harian 3 kali -> tepat 1 berkas yang tersisa di disk privat (butuh STORAGE_UJI)
//   K5  batas piksel kanvas viewer PDF: <= 9 juta di layar sentuh, desktop tetap
//   A1  min-width pembungkus judul kursus; A2 lebar isi admin di HP (dan banner Midtrans bila BASE_BANNER); A3 tombol hover tampak saat fokus papan ketik (5 lokasi);
//   A4  tombol hapus gambar artikel 44 px di HP; A5 form Nilai Tugas Harian membungkus kotak info; A6 tombol Hitung Ulang 44 px
//   B1  SortableJS dan Trix dari bundel lokal: nol permintaan CDN, seret (mouse dan sentuh), Trix tampil dan tersimpan, tahan modul lambat 3 dtk
//   PX  selisih piksel desktop (1440x900, 1280x800, 1024x768) antara SEBELUM dan SESUDAH per peran (butuh BASE_SEBELUM). Asersi: tidak ada selisih > 1 tingkat per kanal;
//       angka pada toleransi 0 dicetak terpisah (selisih 1 tingkat pada beberapa piksel anti-alias adalah derau render Chromium yang tidak deterministik)
'use strict';
const fs = require('fs');
const os = require('os');
const path = require('path');
const zlib = require('zlib');
const { spawnSync } = require('child_process');
const lib = require('../harness-l16a/lib.cjs');

const BASE = (process.argv[2] || process.env.BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const SEBELUM = (process.env.BASE_SEBELUM || '').replace(/\/$/, '');
const BANNER = (process.env.BASE_BANNER || '').replace(/\/$/, '');
const APP = path.resolve(process.env.RR_APP || path.join(__dirname, '..', '..', '..'));
const STORAGE = process.env.STORAGE_UJI || '';
const URLS = process.env.URLS || '/tmp/l16a-urls.json';
const KELUARAN = path.resolve(process.env.KELUARAN || path.join(os.tmpdir(), 'rapi-rapi-e2e'));
const SEMUA = ['K6', 'K1', 'K2', 'K3', 'K4', 'K5', 'A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'B1', 'PX'];
const SUITE = (process.env.SUITE || SEMUA.filter((k) => k !== 'PX' || SEBELUM).join(',')).split(',').map((s) => s.trim().toUpperCase()).filter(Boolean);
const NM = path.join(APP, 'node_modules');
const tidur = (ms) => new Promise((r) => setTimeout(r, ms));
// data dari seed-rapi-rapi.php (id berbeda per DB, jadi dicari lewat judul)
const JUDUL_PELAJARAN_RR = 'RR: Materi Teks dengan Tiga Gambar';
const JUDUL_ARTIKEL_RR = 'RR: Artikel dengan Tiga Gambar';
const bukaModalPelajaranRR = async (page) => {
  const id = await page.evaluate((judul) => { const e = [...document.querySelectorAll('[data-lesson-id]')].find((x) => x.textContent.includes(judul)); return e ? e.dataset.lessonId : null; }, JUDUL_PELAJARAN_RR);
  if (!id) throw new Error('pelajaran RR tidak ada: jalankan seed-rapi-rapi.php');
  await page.locator(`[data-lesson-id="${id}"] button[wire\\:click^="openLessonModal"]`).first().click();
};
const bukaModalArtikelRR = async (page) => { await page.locator(`tr:has-text("${JUDUL_ARTIKEL_RR}") button[wire\\:click^="edit("]`).first().click(); };

if (!process.env.SANDI_UJI) { console.error('SANDI_UJI belum diisi (kata sandi akun uji lokal; jangan ditaruh di repo).'); process.exit(2); }

const AKUN = {
  superadmin: process.env.AKUN_SUPERADMIN || 'superadmin@trilogika.id',
  admin: process.env.AKUN_ADMIN || 'mike@trilogika.id',          // admin biasa: akun demo yang dijadikan admin oleh seed-rapi-rapi.php
  instrA: process.env.AKUN_INSTRUKTUR || 'instructor@trilogika.id',   // pemilik kursus 1 dan 3
  instrB: process.env.AKUN_INSTRUKTUR_LAIN || 'sarah@trilogika.id',    // pemilik kursus 2 dan 4
};

const hasil = { lulus: 0, gagal: 0, dilewati: 0 };
const check = (nama, ok, detail = '') => {
  hasil[ok ? 'lulus' : 'gagal']++;
  console.log(`${ok ? 'LULUS' : 'GAGAL'}  ${nama}${detail !== '' ? '   ' + String(detail).slice(0, 420) : ''}`);
};
const info = (nama, detail) => console.log(`INFO   ${nama}   ${String(detail).slice(0, 420)}`);
const lewati = (nama, alasan) => { hasil.dilewati++; console.log(`LEWAT  ${nama}   (unverified: ${alasan})`); };
const j = (o) => JSON.stringify(o);

let browser;
let urls;

/** Jawab permintaan CDN lama (server SEBELUM) dari berkas npm yang sama versinya. Bukan byte CDN asli (unverified). */
async function pasangCdnLama(ctx) {
  const f = (rel) => fs.readFileSync(path.join(NM, rel));
  await ctx.route(/cdn\.jsdelivr\.net\/npm\/sortablejs@1\.15\.0\/Sortable\.min\.js/, (r) => r.fulfill({ status: 200, contentType: 'text/javascript', body: f('sortablejs/Sortable.min.js') }));
  await ctx.route(/unpkg\.com\/trix@2\.0\.8\/dist\/trix\.css/, (r) => r.fulfill({ status: 200, contentType: 'text/css', body: f('trix/dist/trix.css') }));
  await ctx.route(/unpkg\.com\/trix@2\.0\.8\/dist\/trix\.umd\.min\.js/, (r) => r.fulfill({ status: 200, contentType: 'text/javascript', body: f('trix/dist/trix.umd.min.js') }));
}

/** Konteks pengguna pada satu server. base == SEBELUM: CDN lama dijawab dari npm. email kosong = tamu. */
async function konteks(base, ukuran, email, ekstra = {}) {
  const ctx = email ? await lib.konteksPengguna(browser, base, ukuran, email, ekstra) : await lib.buatKonteks(browser, base, ukuran, ekstra);
  if (SEBELUM && base === SEBELUM) await pasangCdnLama(ctx);
  return ctx;
}

async function halaman(ctx, jalur, base = BASE, tungguMs = 700) {
  const page = await ctx.newPage();
  const galat = [];
  page.on('pageerror', (e) => galat.push('pageerror: ' + String(e.message).slice(0, 160)));
  page.on('console', (m) => { if (m.type() === 'error') galat.push('console: ' + m.text().slice(0, 160)); });
  await page.goto(base + jalur, { waitUntil: 'load', timeout: 40000 });
  await lib.tunggu(page, tungguMs);
  return { page, galat };
}

function aturUlang(email) { return lib.aturUlangPeserta(APP, email); }

// ======================================================================================================================================
// K6: <html lang="id">
// ======================================================================================================================================
async function k6() {
  const sert = urls.sertifikat && urls.sertifikat.path;
  const publik = [['/', 'welcome'], ['/about', 'about'], ['/courses', 'courses/index'], ['/help-center', 'Pusat Bantuan'], [sert, 'validasi sertifikat'], ['/login', 'login'], ['/register', 'register']];
  const ctx = await konteks(BASE, '1440x900', null);
  for (const [jalur, nama] of publik) {
    if (!jalur) continue;
    const r = await ctx.request.get(BASE + jalur);
    const html = await r.text();
    const tag = (html.match(/<html[^>]*>/i) || [''])[0];
    check(`K6 ${nama} (${jalur}): status 200 dan ${'<html lang="id">'}`, r.status() === 200 && /\blang="id"/.test(tag), `${r.status()} ${tag}`);
    if (SEBELUM) {
      const s = await ctx.request.get(SEBELUM + jalur);
      info(`K6 SEBELUM ${nama}`, (((await s.text()).match(/<html[^>]*>/i)) || [''])[0]);
    }
  }
  await ctx.close();
  // layout kelas dan admin (nilai berasal dari app()->getLocale())
  for (const [email, jalur, nama] of [[urls.dashboard.siapa, '/dashboard', 'dasbor peserta (layout user)'], [AKUN.superadmin, '/admin/dashboard', 'dasbor admin (layout admin)']]) {
    const c = await konteks(BASE, '1440x900', email);
    const r = await c.request.get(BASE + jalur);
    const tag = (((await r.text()).match(/<html[^>]*>/i)) || [''])[0];
    check(`K6 ${nama}: lang="id"`, r.status() === 200 && /\blang="id"/.test(tag), `${r.status()} ${tag}`);
    await c.close();
  }
}

// ======================================================================================================================================
// K1/K3: tes di jaringan lambat
// ======================================================================================================================================
const TES = {
  post: { email: 'david@trilogika.id', kunci: 'posttest_jalan', submit: 'submitPostTest', nama: 'Post-Test', peringatan: 'Jawaban tidak dapat diubah setelah submit.' },
  pre: { email: 'eve@trilogika.id', kunci: 'pretest_jalan', submit: 'submitPreTest', nama: 'Pre-Test', peringatan: 'Pre-Test hanya bisa dikerjakan 1 kali.' },
};

async function bukaTes(base, jenis) {
  const t = TES[jenis];
  aturUlang(t.email);
  const ctx = await konteks(base, '360x640', t.email, {});
  const { page, galat } = await halaman(ctx, urls[t.kunci].path, base, 900);
  return { ctx, page, galat, t };
}

const bacaTes = (page) => page.evaluate(() => {
  const q = (s) => document.querySelector(s);
  const kirim = q('.kelas-bar-bawah button[wire\\:click^="submit"]');
  const terjawab = q('[data-terjawab]');
  const bar = q('.kelas-bar-bawah .text-sm');
  const dipilih = [...document.querySelectorAll('button[data-q][aria-pressed="true"]')].map((b) => b.dataset.q + ':' + b.dataset.o);
  return { terjawab: terjawab ? terjawab.textContent.trim().replace(/\s+/g, ' ') : null, bar: bar ? bar.textContent.trim().replace(/\s+/g, ' ') : null, konfirmasi: kirim ? kirim.getAttribute('wire:confirm') : null, dipilih };
});
const angka = (s) => Number(((s || '').match(/(\d+)\//) || [])[1]);
const jumlahSoal = (s) => Number(((s || '').match(/\/(\d+)/) || [])[1]);
const soalBelum = (page, n = 1) => page.evaluate((n) => {
  const per = {};
  document.querySelectorAll('button[data-q][data-o]').forEach((b) => { (per[b.dataset.q] ||= []).push(b.dataset.o); });
  const out = [];
  for (const [q, os_] of Object.entries(per)) {
    if (!document.querySelector(`button[data-q="${q}"][aria-pressed="true"]`)) out.push([q, os_]);
  }
  return out.slice(0, n);
}, n);
const selOpsi = (q, o) => `button[data-q="${q}"][data-o="${o}"]`;
async function tahanLivewire(page, ms, status) {
  await page.route('**/livewire/update', async (r) => {
    await tidur(ms);
    try { status ? await r.fulfill({ status, body: 'x' }) : await r.continue(); } catch (e) { /* konteks ditutup */ }
  });
}

/** Ketuk satu pilihan dengan /livewire/update ditahan `delay` ms; ukur kapan tiap tampilan berubah. */
async function ukurKetukan(base, jenis, delay) {
  const { ctx, page, galat, t } = await bukaTes(base, jenis);
  await tahanLivewire(page, delay);
  const [[q, opsi]] = await soalBelum(page, 1);
  const sel = selOpsi(q, opsi[0]);
  await page.locator(sel).scrollIntoViewIfNeeded();
  await tidur(300);
  const awal = await bacaTes(page);
  const dialogs = [];
  page.on('dialog', async (d) => { dialogs.push(d.message()); await d.dismiss(); });
  const t0 = Date.now();
  await page.locator(sel).tap();
  const jejak = [];
  let dialog300 = null;
  for (let i = 0; i < Math.ceil((delay + 2500) / 25); i++) {
    const [k, aria, kls] = await Promise.all([bacaTes(page), page.getAttribute(sel, 'aria-pressed'), page.getAttribute(sel, 'class')]);
    jejak.push({ t: Date.now() - t0, ...k, aria, kelasDipilih: /opsi-dipilih/.test(kls || '') });
    if (i === 12 && dialog300 === null) {   // ~300 ms sesudah ketukan, sebelum server menjawab: tekan Kirim dan baca teks dialog yang SEBENARNYA
      await page.locator('.kelas-bar-bawah button[wire\\:click^="submit"]').dispatchEvent('click');
      await tidur(80);
      dialog300 = dialogs[dialogs.length - 1] || '';
    }
    await tidur(25);
  }
  const pertama = (f) => { const x = jejak.find(f); return x ? x.t : null; };
  const o = {
    jenis, delay, t, awal, dialog300, akhir: jejak[jejak.length - 1], total: jumlahSoal(awal.terjawab),
    msKelas: pertama((x) => x.kelasDipilih),
    msTerjawab: pertama((x) => x.terjawab !== awal.terjawab),
    msBar: pertama((x) => x.bar !== awal.bar),
    msAria: pertama((x) => x.aria === 'true'),
    msKonfirmasi: pertama((x) => x.konfirmasi !== awal.konfirmasi),
    galat: lib.galatBaru(galat),
  };
  await ctx.close();
  return o;
}

async function k1k3() {
  const AMBANG = 200;
  for (const jenis of ['post', 'pre']) {
    const T = TES[jenis];
    const m = await ukurKetukan(BASE, jenis, 3000);
    const aw = angka(m.awal.terjawab);
    const baris = `${T.nama} (jaringan 3000 ms; awal ${m.awal.terjawab})`;
    check(`K1 ${baris}: "n/N terjawab" (bar waktu) berubah <= ${AMBANG} ms`, m.msTerjawab !== null && m.msTerjawab <= AMBANG && angka(m.akhir.terjawab) === aw + 1, `${m.msTerjawab} ms; akhir ${m.akhir.terjawab}`);
    check(`K1 ${baris}: "x/y soal dijawab" (bar kirim) berubah <= ${AMBANG} ms`, m.msBar !== null && m.msBar <= AMBANG, `${m.msBar} ms; akhir ${m.akhir.bar}`);
    check(`K3 ${baris}: aria-pressed menjadi true <= ${AMBANG} ms`, m.msAria !== null && m.msAria <= AMBANG && m.akhir.aria === 'true', `${m.msAria} ms; akhir ${m.akhir.aria}`);
    check(`K1 ${baris}: kelas pilihan lokal (L-16a) tetap seketika <= ${AMBANG} ms`, m.msKelas !== null && m.msKelas <= AMBANG, `${m.msKelas} ms`);
    const kosongBenar = m.total - (aw + 1);
    check(`K1/K2 ${baris}: dialog kirim 300 ms sesudah ketukan menyebut jumlah kosong yang BENAR (${kosongBenar})`, !!m.dialog300 && m.dialog300.startsWith(`${kosongBenar} soal belum dijawab.`), m.dialog300);
    check(`K1 ${baris}: sesudah server menjawab, angka = angka server (tanpa galat JS baru)`, angka(m.akhir.terjawab) === aw + 1 && m.akhir.dipilih.length === aw + 1 && m.galat.length === 0, `${m.akhir.terjawab}; dipilih ${m.akhir.dipilih.length}; galat ${j(m.galat)}`);
    if (SEBELUM) {
      const s = await ukurKetukan(SEBELUM, jenis, 3000);
      info(`${T.nama} SEBELUM (aed5efe), jaringan 3000 ms`, `terjawab ${s.msTerjawab} ms; bar ${s.msBar} ms; aria ${s.msAria} ms; kelas ${s.msKelas} ms; dialog 300 ms: "${(s.dialog300 || '').slice(0, 40)}" (benar: ${s.total - (angka(s.awal.terjawab) + 1)} soal kosong)`);
    }
  }
  await k1Stres();
  await k1Kuis();
}

/** S1-S3 dan S5 dari desain: hitungan monoton, tidak ganda, rekonsiliasi saat gagal, dan tahan balasan poll yang basi. */
async function k1Stres() {
  for (const jenis of ['post', 'pre']) {
    const T = TES[jenis];
    // S1: dua ketukan soal berbeda
    {
      const { ctx, page } = await bukaTes(BASE, jenis);
      await tahanLivewire(page, 3000);
      const [a, b] = await soalBelum(page, 2);
      const awal = angka((await bacaTes(page)).terjawab);
      await page.locator(selOpsi(a[0], a[1][0])).scrollIntoViewIfNeeded();
      await page.locator(selOpsi(a[0], a[1][0])).tap();
      const seri = [];
      const t0 = Date.now();
      let kedua = false;
      while (Date.now() - t0 < 9000) {
        seri.push(angka((await bacaTes(page)).terjawab));
        if (!kedua && Date.now() - t0 > 1500) { kedua = true; await page.locator(selOpsi(b[0], b[1][1])).scrollIntoViewIfNeeded(); await page.locator(selOpsi(b[0], b[1][1])).tap(); }
        await tidur(25);
      }
      const mundur = seri.some((v, i) => i > 0 && v < seri[i - 1]);
      check(`K1 ${T.nama} S1: dua ketukan soal berbeda; hitungan tidak pernah turun dan berakhir ${awal + 2}`, !mundur && seri[seri.length - 1] === awal + 2, `awal ${awal}; nilai berbeda ${j([...new Set(seri)])}`);
      await ctx.close();
    }
    // S2: ganti jawaban pada soal yang sama
    {
      const { ctx, page } = await bukaTes(BASE, jenis);
      await tahanLivewire(page, 2500);
      const [[q, os_]] = await soalBelum(page, 1);
      await page.locator(selOpsi(q, os_[0])).scrollIntoViewIfNeeded();
      const awal = angka((await bacaTes(page)).terjawab);
      await page.locator(selOpsi(q, os_[0])).tap();
      await tidur(100);
      await page.locator(selOpsi(q, os_[1])).tap();
      await tidur(150);
      const sesudah = angka((await bacaTes(page)).terjawab);
      const aria = await page.evaluate((q) => [...document.querySelectorAll(`button[data-q="${q}"]`)].map((b) => b.dataset.o + '=' + b.getAttribute('aria-pressed')), q);
      check(`K1/K3 ${T.nama} S2: ganti jawaban soal yang sama dihitung SEKALI dan aria-pressed pindah seketika`, sesudah === awal + 1 && aria.filter((x) => x.endsWith('=true')).length === 1 && aria.includes(os_[1] + '=true'), `awal ${awal}; sesudah dua ketukan ${sesudah}; ${j(aria)}`);
      await ctx.close();
    }
    // S3: server gagal (500): kembali ke angka server, tanpa galat JS
    {
      const { ctx, page, galat } = await bukaTes(BASE, jenis);
      await tahanLivewire(page, 800, 500);
      const [[q, os_]] = await soalBelum(page, 1);
      await page.locator(selOpsi(q, os_[0])).scrollIntoViewIfNeeded();
      const awal = angka((await bacaTes(page)).terjawab);
      await page.locator(selOpsi(q, os_[0])).tap();
      await tidur(150);
      const sementara = angka((await bacaTes(page)).terjawab);
      await tidur(2600);
      const setelah = await bacaTes(page);
      check(`K1 ${T.nama} S3: server membalas 500 -> hitungan sementara ${awal + 1}, lalu kembali ke angka server ${awal}`, sementara === awal + 1 && angka(setelah.terjawab) === awal && setelah.dipilih.length === awal, `${awal} -> ${sementara} -> ${setelah.terjawab}; galat ${j(lib.galatBaru(galat).filter((e) => !/500|Failed to load/.test(e)))}`);
      await ctx.close();
    }
  }
  // S5 (Post-Test): ketuk TEPAT saat poll saveAnswers tertahan; balasan poll yang basi tiba lebih dulu
  {
    const { ctx, page } = await bukaTes(BASE, 'post');
    let pollTertahan = false;
    await page.route('**/livewire/update', async (r) => {
      const body = r.request().postData() || '';
      if (/saveAnswers/.test(body) && !/selectOption/.test(body)) { pollTertahan = true; await tidur(3500); } else { await tidur(4500); }
      try { await r.continue(); } catch (e) { /* ditutup */ }
    });
    const t0 = Date.now();
    while (!pollTertahan && Date.now() - t0 < 12000) await tidur(20);
    const [[q, os_]] = await soalBelum(page, 1);
    await page.locator(selOpsi(q, os_[0])).scrollIntoViewIfNeeded();
    const awal = angka((await bacaTes(page)).terjawab);
    await page.locator(selOpsi(q, os_[0])).tap();
    const seri = []; const dialogs = [];
    const tt = Date.now();
    while (Date.now() - tt < 6500) { const b = await bacaTes(page); seri.push({ t: angka(b.terjawab), bar: angka(b.bar), p: b.dipilih.length, k: (b.konfirmasi || '').slice(0, 2) }); await tidur(25); }
    const mundur = seri.some((v, i) => i > 0 && (v.t < seri[i - 1].t || v.bar < seri[i - 1].bar || v.p < seri[i - 1].p));
    const kosongSekarang = jumlahSoal((await bacaTes(page)).terjawab) - (awal + 1);
    const akhir = await bacaTes(page);
    check('K1/K2/K3 Post-Test S5: balasan poll yang basi tidak memundurkan hitungan, aria-pressed, maupun teks dialog', !mundur && angka(akhir.terjawab) === awal + 1 && (akhir.konfirmasi || '').startsWith(`${kosongSekarang} soal`), `awal ${awal}; akhir ${akhir.terjawab}; dialog "${(akhir.konfirmasi || '').slice(0, 30)}"`);
    await ctx.close();
  }
}

/** Kuis (sudah lokal sebelum rapi-rapi): tidak boleh mundur. */
async function k1Kuis() {
  aturUlang('alice@trilogika.id');
  const ctx = await konteks(BASE, '360x640', 'alice@trilogika.id', {});
  const { page, galat } = await halaman(ctx, urls.kuis_awal.path, BASE, 900);
  await page.locator('button[wire\\:click="startQuiz"]').click();
  await page.waitForSelector('[data-terjawab-kuis]', { timeout: 15000 });
  await tidur(800);
  await tahanLivewire(page, 3000);
  const teks = () => page.evaluate(() => document.querySelector('[data-terjawab-kuis]').textContent.trim().replace(/\s+/g, ' '));
  const awal = await teks();
  const t0 = Date.now();
  await page.locator('button[\\@click^="selectAnswer"]:visible').first().tap();
  let ms = null;
  for (let i = 0; i < 100; i++) { if ((await teks()) !== awal) { ms = Date.now() - t0; break; } await tidur(25); }
  check('K1 kuis (tidak diubah): "terjawab" berubah <= 200 ms dengan jaringan 3000 ms', ms !== null && ms <= 200, `${awal} -> ${await teks()} dalam ${ms} ms; galat ${j(lib.galatBaru(galat))}`);
  await ctx.close();
}

// ======================================================================================================================================
// K2: teks dialog kirim
// ======================================================================================================================================
async function k2() {
  for (const jenis of ['post', 'pre']) {
    const T = TES[jenis];
    const { ctx, page } = await bukaTes(BASE, jenis);
    await tahanLivewire(page, 4000);   // supaya kirim otomatis (saat 0 detik) tidak membalas lebih dulu
    const dialogs = [];
    page.on('dialog', async (d) => { dialogs.push(d.message()); await d.dismiss(); });
    const klik = async () => { const n = dialogs.length; await page.locator('.kelas-bar-bawah button[wire\\:click^="submit"]').dispatchEvent('click'); await tidur(120); return dialogs.length > n ? dialogs[dialogs.length - 1] : null; };
    const total = jumlahSoal((await bacaTes(page)).terjawab);
    const terjawab = angka((await bacaTes(page)).terjawab);
    const kosong = total - terjawab;

    const berjalan = await klik();
    check(`K2 ${T.nama}: dialog saat waktu masih ada memuat jumlah kosong, "Selama waktu masih ada", dan peringatan`, !!berjalan && berjalan.startsWith(`${kosong} soal belum dijawab.`) && berjalan.includes('Selama waktu masih ada') && berjalan.endsWith(T.peringatan), berjalan);

    await page.evaluate(() => { const sp = document.querySelector('[x-text="formatTime(seconds)"]'); window.Alpine.$data(sp).seconds = 0; });
    await tidur(250);
    const habis = await klik();
    check(`K2 ${T.nama}: saat klien 0 detik dialog TIDAK menyebut "Selama waktu masih ada", menyebut waktu habis, dan memuat peringatan`, !!habis && !habis.includes('Selama waktu masih ada') && habis.includes('Waktu sudah habis') && habis.startsWith(`${kosong} soal belum dijawab.`) && habis.endsWith(T.peringatan), habis);
    await ctx.close();
    if (SEBELUM) {
      const s = await bukaTes(SEBELUM, jenis);
      await tahanLivewire(s.page, 4000);
      const dl = [];
      s.page.on('dialog', async (d) => { dl.push(d.message()); await d.dismiss(); });
      await s.page.evaluate(() => { const sp = document.querySelector('[x-text="formatTime(seconds)"]'); window.Alpine.$data(sp).seconds = 0; });
      await tidur(250);
      await s.page.locator('.kelas-bar-bawah button[wire\\:click^="submit"]').dispatchEvent('click');
      await tidur(120);
      info(`K2 ${T.nama} SEBELUM (aed5efe), klien 0 detik`, dl[0]);
      await s.ctx.close();
    }
    // semua terjawab (jaringan biasa)
    const c2 = await bukaTes(BASE, jenis);
    const dl2 = [];
    c2.page.on('dialog', async (d) => { dl2.push(d.message()); await d.dismiss(); });
    for (const [q, os_] of await soalBelum(c2.page, 99)) { await c2.page.locator(selOpsi(q, os_[0])).dispatchEvent('click'); await tidur(60); }
    await tidur(1500);   // biarkan balasan server (konfirmasi tetap benar sesudah rekonsiliasi)
    await c2.page.locator('.kelas-bar-bawah button[wire\\:click^="submit"]').dispatchEvent('click');
    await tidur(150);
    check(`K2 ${T.nama}: semua terjawab -> "Yakin ingin submit? ${T.peringatan}"`, dl2[0] === `Yakin ingin submit? ${T.peringatan}`, dl2[0]);
    await c2.ctx.close();
  }
}

// ======================================================================================================================================
// K3: aria-pressed (kontrol tambahan: nilai statis dari server tetap ada dan benar sebelum interaksi)
// ======================================================================================================================================
async function k3() {
  for (const jenis of ['post', 'pre']) {
    const { ctx, page } = await bukaTes(BASE, jenis);
    const r = await page.evaluate(() => {
      const semua = [...document.querySelectorAll('button[data-q][data-o]')];
      return { n: semua.length, tanpaAria: semua.filter((b) => !['true', 'false'].includes(b.getAttribute('aria-pressed'))).length, benar: semua.filter((b) => b.getAttribute('aria-pressed') === 'true').length, bind: semua.filter((b) => b.hasAttribute(':aria-pressed')).length };
    });
    const t = angka((await bacaTes(page)).terjawab);
    check(`K3 ${TES[jenis].nama}: setiap pilihan punya aria-pressed true/false dan jumlah true = jumlah terjawab (${t})`, r.n > 0 && r.tanpaAria === 0 && r.benar === t, j(r));
    await ctx.close();
  }
}

// ======================================================================================================================================
// K4: berkas tugas harian lama dihapus saat kirim ulang
// ======================================================================================================================================
const berkasTugas = () => { const d = path.join(STORAGE, 'app', 'private', 'lesson_submissions'); return fs.existsSync(d) ? fs.readdirSync(d).sort() : []; };
function pngUnik(n) {
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');
  const f = path.join(os.tmpdir(), `rr-k4-${process.pid}-${n}.png`);
  fs.writeFileSync(f, Buffer.concat([png, Buffer.from(`rapi-rapi-k4-${n}`)]));
  return f;
}
async function k4() {
  if (!STORAGE) return lewati('K4 kirim ulang tugas harian', 'STORAGE_UJI tidak diisi');
  for (const [base, nama] of SEBELUM ? [[BASE, 'SESUDAH'], [SEBELUM, 'SEBELUM']] : [[BASE, 'SESUDAH']]) {
    aturUlang('student1@trilogika.id');
    const awal = new Set(berkasTugas());
    const ctx = await konteks(base, '390x844', 'student1@trilogika.id', {});
    const { page, galat } = await halaman(ctx, urls.tugas.path, base, 900);
    const kirim = async (f, tombol) => {
      await page.locator('form[wire\\:submit\\.prevent="submitTask"] input[type=file]').first().setInputFiles(f);
      await tidur(1800);
      await page.locator('form[wire\\:submit\\.prevent="submitTask"] button[type=submit]').filter({ hasText: tombol }).first().click();
      await tidur(2500);
    };
    await kirim(pngUnik(1), 'Kirim Tugas');
    const setelah1 = berkasTugas().filter((x) => !awal.has(x));
    for (const n of [2, 3]) {
      // akordeon "Unggah Ulang": buka hanya bila form belum tampak (keadaan Alpine bisa bertahan lewat render ulang)
      if (!(await page.locator('form[wire\\:submit\\.prevent="submitTask"]').first().isVisible())) {
        await page.locator('text=Unggah Ulang / Perbarui Jawaban Tugas?').click();
        await tidur(300);
      }
      await kirim(pngUnik(n), 'Simpan Perubahan');
    }
    const baru = berkasTugas().filter((x) => !awal.has(x));
    const hilang = [...awal].filter((x) => !berkasTugas().includes(x));
    if (base === BASE) {
      check('K4 kirim ulang tugas harian 3 kali: tepat 1 berkas baru tersisa dan berkas peserta lain tidak tersentuh', setelah1.length === 1 && baru.length === 1 && hilang.length === 0 && lib.galatBaru(galat).length === 0, `sesudah kirim 1: ${setelah1.length}; sesudah kirim 3: ${baru.length}; berkas awal hilang: ${hilang.length}; galat ${j(lib.galatBaru(galat))}`);
    } else {
      info('K4 SEBELUM (aed5efe): berkas tersisa sesudah 3 kali kirim', `${baru.length} berkas baru (berkas lama tidak dihapus)`);
    }
    await ctx.close();
    aturUlang('student1@trilogika.id');
    // buang berkas uji supaya disk bersih: berkas yang lahir dari uji ini (bukan milik data uji lain)
    for (const f of berkasTugas().filter((x) => !awal.has(x))) fs.unlinkSync(path.join(STORAGE, 'app', 'private', 'lesson_submissions', f));
  }
}

// ======================================================================================================================================
// K5: batas piksel kanvas viewer PDF
// ======================================================================================================================================
async function ukurPdf(base, ukuran) {
  const ctx = await konteks(base, ukuran, urls.pdf.siapa, {});
  const { page } = await halaman(ctx, urls.pdf.path, base, 500);
  await page.waitForSelector('canvas', { timeout: 25000 });
  await tidur(2500);
  const o = { dpr: await page.evaluate(() => devicePixelRatio), kasar: await page.evaluate(() => matchMedia('(pointer: coarse)').matches), zoom: {} };
  for (const z of [1, 2, 3]) {
    await page.evaluate((z) => { const el = document.querySelector('[x-data*="pdfViewer"]'); return window.Alpine.$data(el).aturZoom(z); }, z);
    await tidur(2500);
    o.zoom[z] = await page.evaluate(() => { const c = document.querySelector('canvas'); return { w: c.width, h: c.height, mp: Math.round(c.width * c.height / 1e4) / 100 }; });
  }
  await ctx.close();
  return o;
}
async function k5() {
  const sesudah = {}; const sebelum = {};
  for (const u of ['390x844', '360x640', '1440x900']) {
    sesudah[u] = await ukurPdf(BASE, u);
    if (SEBELUM) sebelum[u] = await ukurPdf(SEBELUM, u);
  }
  const mp = (o, z) => o.zoom[z].mp;
  const ringkas = (o) => `DPR ${o.dpr}, pointer:coarse=${o.kasar}: zoom 1/2/3 = ${mp(o, 1)}/${mp(o, 2)}/${mp(o, 3)} MP`;
  const s = sesudah['390x844'];
  check('K5 layar sentuh 390x844 DPR 3, zoom 300%: kanvas <= 9,0 juta piksel dan > 8,0 juta (dijepit, tidak runtuh)', s.kasar && mp(s, 3) <= 9.0 && mp(s, 3) > 8.0, ringkas(s));
  check('K5 layar sentuh 390x844: zoom 100% dan 200% tidak dijepit (<= 9 juta, sama dengan SEBELUM)', mp(s, 1) <= 9 && mp(s, 2) <= 9 && (!SEBELUM || (mp(sebelum['390x844'], 1) === mp(s, 1) && mp(sebelum['390x844'], 2) === mp(s, 2))), ringkas(s));
  const d = sesudah['1440x900'];
  check('K5 desktop 1440x900 (pointer halus): zoom 300% tetap > 9 juta piksel (tidak dijepit) dan sama dengan SEBELUM', !d.kasar && mp(d, 3) > 9 && mp(d, 3) <= 16 && (!SEBELUM || mp(sebelum['1440x900'], 3) === mp(d, 3)), ringkas(d));
  const k = sesudah['360x640'];
  check('K5 layar sentuh 360x640 DPR 2: semua zoom <= 9 juta dan sama dengan SEBELUM (tidak berubah)', k.kasar && mp(k, 3) <= 9 && (!SEBELUM || [1, 2, 3].every((z) => mp(sebelum['360x640'], z) === mp(k, z))), ringkas(k));
  if (SEBELUM) info('K5 SEBELUM (aed5efe) 390x844 DPR 3', ringkas(sebelum['390x844']));
}

// ======================================================================================================================================
// Admin: pembantu
// ======================================================================================================================================
async function admin(email, ukuran, jalur, base = BASE, ekstra = {}) {
  const ctx = await konteks(base, ukuran, email, ekstra);
  const { page, galat } = await halaman(ctx, jalur, base, 800);
  return { ctx, page, galat };
}
const UKURAN_HP = ['320x568', '360x640', '390x844'];

async function a1() {
  const baca = (page) => page.evaluate(() => {
    const b = document.querySelector('button[wire\\:click^="edit("]');
    const pembungkus = b ? b.parentElement : null;
    return pembungkus ? { minWidth: getComputedStyle(pembungkus).minWidth, kelas: pembungkus.className } : null;
  });
  for (const u of ['1440x900', '1280x800', '1024x768', '360x640']) {
    const { ctx, page } = await admin(AKUN.superadmin, u, '/admin/courses');
    const r = await baca(page);
    check(`A1 Kursus ${u}: pembungkus judul kursus min-width 0px (flex item dapat menyusut, seperti sebelum L-16d)`, !!r && r.minWidth === '0px', j(r));
    await ctx.close();
    if (SEBELUM && u === '1440x900') {
      const s = await admin(AKUN.superadmin, u, '/admin/courses', SEBELUM);
      info('A1 SEBELUM (aed5efe) 1440x900', j(await baca(s.page)));
      await s.ctx.close();
    }
  }
}

async function a2() {
  const baca = (page) => page.evaluate(() => {
    const c = document.querySelector('main > .container.py-8') || document.querySelector('main .container:not([data-midtrans-config-alert])');
    const cs = getComputedStyle(c); const r = c.getBoundingClientRect();
    return { padKiri: cs.paddingLeft, padKanan: cs.paddingRight, lebarIsi: Math.round(r.width - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight)), kiriIsi: Math.round(r.left + parseFloat(cs.paddingLeft)) };
  });
  const harap = { '360x640': 328, '320x568': 288, '390x844': 358, '1440x900': 1128, '1024x768': 712 };
  for (const [u, lebar] of Object.entries(harap)) {
    const { ctx, page } = await admin(AKUN.superadmin, u, '/admin/courses');
    const r = await baca(page);
    const hp = parseInt(u, 10) < 1024;
    let sbl = '';
    if (SEBELUM) { const s = await admin(AKUN.superadmin, u, '/admin/courses', SEBELUM); const b = await baca(s.page); sbl = `; SEBELUM lebar isi ${b.lebarIsi} px, padding ${b.padKiri}`; await s.ctx.close(); }
    check(`A2 admin ${u}: lebar isi ${lebar} px, padding ${hp ? '16' : '28'} px`, r.lebarIsi === lebar && r.padKiri === (hp ? '16px' : '28px'), `${j(r)}${sbl}`);
    await ctx.close();
  }
  if (!BANNER) return lewati('A2 banner Midtrans sejajar dengan isi', 'BASE_BANNER (server tanpa kunci Midtrans) tidak diisi');
  for (const u of ['360x640', '1440x900']) {
    const { ctx, page } = await admin(AKUN.superadmin, u, '/admin/courses', BANNER);
    const r = await page.evaluate(() => {
      const b = document.querySelector('[data-midtrans-config-alert]'); const c = document.querySelector('main > .container.py-8');
      if (!b) return null;
      const pad = (e) => parseFloat(getComputedStyle(e).paddingLeft);
      return { kiriBanner: Math.round(b.getBoundingClientRect().left + pad(b)), kiriIsi: Math.round(c.getBoundingClientRect().left + pad(c)) };
    });
    check(`A2 banner Midtrans ${u}: tepi kiri banner sejajar dengan tepi kiri isi`, !!r && r.kiriBanner === r.kiriIsi, j(r));
    await ctx.close();
  }
}

// ---- A3: fokus papan ketik menampakkan tombol hover (5 lokasi)
async function tabSampai(page, cocok, maks = 400) {
  for (let i = 0; i < maks; i++) {
    await page.keyboard.press('Tab');
    if (await page.evaluate(cocok)) return i + 1;
  }
  return -1;
}
async function a3() {
  const opasitas = (page, sel) => page.evaluate((s) => [...document.querySelectorAll(s)].map((e) => Number(getComputedStyle(e).opacity)), sel);
  const BARIS = '[data-lesson-id="1"] button[wire\\:click^="openLessonModal"], [data-lesson-id="1"] a[target="_blank"], [data-lesson-id="1"] button[wire\\:click^="deleteLesson"]';
  for (const [base, nama] of SEBELUM ? [[BASE, 'SESUDAH'], [SEBELUM, 'SEBELUM']] : [[BASE, 'SESUDAH']]) {
    for (const u of ['1440x900', '1024x768']) {
      const { ctx, page } = await admin(AKUN.superadmin, u, '/admin/courses/1/curriculum', base);
      const tanpa = await opasitas(page, BARIS);
      await page.mouse.move(2, 2);
      const n = await tabSampai(page, () => !!(document.activeElement && document.activeElement.closest('[data-lesson-id="1"]')));
      await tidur(450);
      const fokus = await opasitas(page, BARIS);
      const aktif = await page.evaluate(() => document.activeElement && (document.activeElement.getAttribute('wire:click') || document.activeElement.tagName));
      await page.evaluate(() => document.activeElement.blur());
      await tidur(450);
      const blur = await opasitas(page, BARIS);
      if (base === BASE) check(`A3 Kurikulum ${u}: Tab ke baris pelajaran (${aktif}, ${n} Tab) menampakkan Pratinjau/Ubah/Hapus (opasitas 1,1,1); tanpa fokus dan setelah blur 0`, tanpa.length === 3 && tanpa.every((v) => v === 0) && fokus.length === 3 && fokus.every((v) => v === 1) && blur.every((v) => v === 0), `tanpa ${j(tanpa)}; fokus ${j(fokus)}; blur ${j(blur)}`);
      else info(`A3 SEBELUM (aed5efe) Kurikulum ${u}`, `tanpa ${j(tanpa)}; saat fokus papan ketik ${j(fokus)}`);
      await ctx.close();
    }
  }
  // gambar artikel: modal pelajaran RR (Kurikulum) dan modal artikel (Artikel Bantuan)
  const lokasi = [
    ['Kurikulum (modal pelajaran)', '/admin/courses/1/curriculum', bukaModalPelajaranRR],
    ['Artikel Bantuan (modal artikel)', '/admin/help-center/articles', bukaModalArtikelRR],
  ];
  for (const [nama, jalur, buka] of lokasi) {
    const { ctx, page } = await admin(AKUN.superadmin, '1440x900', jalur);
    await buka(page);
    await page.waitForSelector('button[wire\\:click^="removeArticleImage"]', { timeout: 10000 });
    await tidur(900);
    const tombol = 'button[wire\\:click^="removeArticleImage"]';
    const tanpa = await opasitas(page, tombol);
    await page.locator('trix-editor').click();           // fokus di dalam editor (bukan di tombol)
    await page.mouse.move(2, 2);
    // mulai dari kolom judul/isian sebelum daftar gambar, lalu Tab sampai tombol hapus gambar fokus
    await page.evaluate(() => { const i = document.querySelector('.modal-hp input, input[wire\\:model]'); if (i) i.focus(); });
    const n = await tabSampai(page, () => !!(document.activeElement && (document.activeElement.getAttribute('wire:click') || '').startsWith('removeArticleImage')), 60);
    await tidur(450);
    const fokus = await opasitas(page, tombol);
    check(`A3 ${nama} 1440x900: Tab ke tombol hapus gambar (${n} Tab) menampakkannya (1) dan tombol gambar lain tetap 0; tanpa fokus semua 0`, n > 0 && tanpa.every((v) => v === 0) && fokus.filter((v) => v === 1).length === 1 && fokus.filter((v) => v === 0).length === fokus.length - 1, `tanpa ${j(tanpa)}; fokus ${j(fokus)}`);
    await ctx.close();
  }
}

// ---- A4: tombol hapus gambar artikel
const UKUR_A4 = (page) => page.evaluate(() => {
  const tombol = [...document.querySelectorAll('button[wire\\:click^="removeArticleImage"]')];
  const panel = [...document.querySelectorAll('.modal-hp')].pop();
  const bilah = panel ? panel.querySelector('.modal-hp-foot') : null;
  const label = [...document.querySelectorAll('p')].find((p) => /Gambar dalam Artikel/.test(p.textContent));
  const kot = (e) => e.getBoundingClientRect();
  const hasil = tombol.map((b) => {
    // bawa tombol ke tengah area bebas panel (di atas bilah Simpan/Batal yang menempel); lingkaran menjorok 20 px ke atas gambar
    if (panel && bilah && panel.scrollHeight > panel.clientHeight) {
      const atas = kot(panel).top; const bawah = kot(bilah).top;
      const r0 = kot(b);
      panel.scrollTop += (r0.top + r0.height / 2) - (atas + (bawah - atas) / 2);
    } else { b.scrollIntoView({ block: 'center' }); }
    const r = kot(b); const img = kot(b.parentElement.querySelector('img'));
    const x0 = Math.max(r.left, img.left), x1 = Math.min(r.right, img.right), y0 = Math.max(r.top, img.top), y1 = Math.min(r.bottom, img.bottom);
    const cx = r.left + r.width / 2, cy = r.top + r.height / 2, rad = Math.min(r.width, r.height) / 2;
    let dalam = 0, kena = 0;
    for (let gx = -10; gx <= 10; gx++) for (let gy = -10; gy <= 10; gy++) {
      const x = cx + gx * (rad - 1) / 10, y = cy + gy * (rad - 1) / 10;
      if (Math.hypot(x - cx, y - cy) > rad - 1) continue;
      dalam++; const e = document.elementFromPoint(x, y); if (e && (e === b || b.contains(e))) kena++;
    }
    const lb = label ? kot(label) : null;
    const beririsanLabel = lb ? !(r.right <= lb.left || r.left >= lb.right || r.bottom <= lb.top || r.top >= lb.bottom) : false;
    return { w: Math.round(r.width), h: Math.round(r.height), tutupGambarPersen: Math.round(Math.max(0, x1 - x0) * Math.max(0, y1 - y0) / (img.width * img.height) * 1000) / 10, titik: `${kena}/${dalam}`, penuh: kena === dalam, melewatiKanan: Math.round(r.right - innerWidth), beririsanLabel };
  });
  return { n: tombol.length, hasil, panelGulirMendatar: panel ? panel.scrollWidth - panel.clientWidth : null, dokGulirMendatar: document.documentElement.scrollWidth - innerWidth };
});
async function a4() {
  const lokasi = [
    ['Kurikulum', '/admin/courses/1/curriculum', bukaModalPelajaranRR],
    ['Artikel Bantuan', '/admin/help-center/articles', bukaModalArtikelRR],
  ];
  for (const [nama, jalur, buka] of lokasi) {
    for (const u of [...UKURAN_HP, '640x360', '1440x900']) {
      const hp = parseInt(u, 10) < 1024;
      const { ctx, page } = await admin(AKUN.superadmin, u, jalur);
      await buka(page);
      await page.waitForSelector('button[wire\\:click^="removeArticleImage"]', { timeout: 10000 });
      await tidur(900);
      const n = await page.locator('button[wire\\:click^="removeArticleImage"]').count();
      let r;
      r = await UKUR_A4(page);
      if (hp) {
        const gagal = r.hasil.findIndex((x) => !(x.w >= 44 && x.h >= 44 && x.tutupGambarPersen <= 10 && x.penuh && x.melewatiKanan <= 0 && !x.beririsanLabel));
        const ok = r.n === 3 && r.hasil.every((x) => x.w >= 44 && x.h >= 44 && x.tutupGambarPersen <= 10 && x.penuh && x.melewatiKanan <= 0 && !x.beririsanLabel) && r.panelGulirMendatar <= 0 && r.dokGulirMendatar <= 0;
        check(`A4 ${nama} ${u}: tombol hapus gambar >= 44x44, menutup <= 10% gambar, 100% titik lingkaran terjangkau, tanpa irisan label, tanpa gulir mendatar`, ok, `${r.n} tombol; ${j(r.hasil[gagal >= 0 ? gagal : 0])}${gagal >= 0 ? ' (tombol ke-' + (gagal + 1) + ' gagal)' : ''}; panel ${r.panelGulirMendatar}, dok ${r.dokGulirMendatar}`);
      } else {
        check(`A4 ${nama} ${u}: desktop tetap 24x24`, r.n === 3 && r.hasil.every((x) => x.w === 24 && x.h === 24), `${r.n} tombol; ${j(r.hasil[0])}`);
      }
      await ctx.close();
    }
  }
  // tombol hapus gambar tidak mencegat ketukan bilah Simpan/Batal (tinjauan): di bagian bawah panel yang tergulir, titik pusat bilah tetap milik bilah
  {
    const { ctx, page } = await admin(AKUN.superadmin, '360x640', '/admin/courses/1/curriculum');
    await bukaModalPelajaranRR(page);
    await page.waitForSelector('button[wire\\:click^="removeArticleImage"]', { timeout: 10000 });
    await tidur(900);
    const r = await page.evaluate(() => {
      const panel = [...document.querySelectorAll('.modal-hp')].pop(); const bilah = panel.querySelector('.modal-hp-foot');
      const t = panel.querySelector('button[wire\\:click^="removeArticleImage"]');
      // gulir sehingga lingkaran melewati belakang bilah
      const hasil = []; const b = bilah.getBoundingClientRect();
      for (let y = 0; y < panel.scrollHeight; y += 20) {
        panel.scrollTop = y;
        const r = t.getBoundingClientRect(); const ir = { l: Math.max(r.left, b.left), r: Math.min(r.right, b.right), t: Math.max(r.top, b.top), b: Math.min(r.bottom, b.bottom) };
        if (ir.r > ir.l && ir.b > ir.t) { const e = document.elementFromPoint((ir.l + ir.r) / 2, (ir.t + ir.b) / 2); hasil.push(!!(e && bilah.contains(e))); }
      }
      return { irisanDiuji: hasil.length, bilahMenang: hasil.filter(Boolean).length };
    });
    check('A4 Kurikulum 360x640: saat lingkaran hapus-gambar melewati bilah Simpan/Batal, ketukan di irisan tetap milik bilah', r.irisanDiuji > 0 && r.bilahMenang === r.irisanDiuji, j(r));
    await ctx.close();
  }
}

// ---- A5: form Nilai Tugas Harian
async function a5() {
  const ukur = (page) => page.evaluate(() => {
    const panel = document.querySelector('.modal-hp') || document.querySelector('.max-w-xl');
    panel.scrollTop = panel.scrollHeight;   // bilah Simpan menempel: jarak "isian -> bilah" hanya bermakna di posisi alaminya (dasar panel)
    const f = panel.querySelector('form[wire\\:submit\\.prevent="saveGrading"]');
    const info_ = panel.querySelector('.bg-indigo-50\\/50');
    const medan = [...f.querySelectorAll('label')].map((l) => l.parentElement);
    const foot = f.querySelector('.modal-hp-foot');
    const r = (e) => e.getBoundingClientRect();
    const bilah = r(foot);
    return {
      display: getComputedStyle(f).display, formMemuatKotakInfo: !!(info_ && f.contains(info_)), tinggiForm: Math.round(r(f).height),
      jarakInfoKeIsian: info_ ? Math.round(r(medan[0]).top - r(info_).bottom) : null, jarakIsian: Math.round(r(medan[1]).top - r(medan[0]).bottom),
      jarakIsianKeBilah: Math.round(bilah.top - r(medan[1]).bottom), bilahTerlihat: bilah.top >= 0 && bilah.bottom <= innerHeight + 1,
      tombolTanpaType: [...f.querySelectorAll('button')].filter((b) => !b.hasAttribute('type')).length,
    };
  });
  for (const u of ['360x640', '640x360', '320x568', '1440x900']) {
    const hp = parseInt(u, 10) < 1024;
    const { ctx, page } = await admin(AKUN.superadmin, u, '/admin/courses/1/edit?tab=lesson-submissions');
    await page.locator('[wire\\:click^="openGradingModal"]').first().click();
    await tidur(900);
    const r = await ukur(page);
    check(`A5 Nilai Tugas Harian ${u}: <form> membungkus kotak info, display block, jarak info->isian 24, isian->isian 16, isian->bilah 16, bilah terlihat, semua tombol bertipe`, r.formMemuatKotakInfo && r.display === 'block' && r.jarakInfoKeIsian === 24 && r.jarakIsian === 16 && r.jarakIsianKeBilah === 16 && r.bilahTerlihat && r.tombolTanpaType === 0, j(r));
    if (SEBELUM && hp && u === '360x640') {
      const s = await admin(AKUN.superadmin, u, '/admin/courses/1/edit?tab=lesson-submissions', SEBELUM);
      await s.page.locator('[wire\\:click^="openGradingModal"]').first().click(); await tidur(900);
      const b = await s.page.evaluate(() => { const panel = document.querySelector('.modal-hp'); const f = panel.querySelector('form[wire\\:submit\\.prevent="saveGrading"]'); const i = panel.querySelector('.bg-indigo-50\\/50'); const m = [...f.querySelectorAll('label')].map((l) => l.parentElement); return { display: getComputedStyle(f).display, jarakInfoKeIsian: Math.round(m[0].getBoundingClientRect().top - i.getBoundingClientRect().bottom), formMemuatKotakInfo: f.contains(i) }; });
      info(`A5 SEBELUM (aed5efe) ${u}`, j(b));
      await s.ctx.close();
    }
    // klik "Unduh Hasil Tugas": hanya downloadFile, tidak ikut menyimpan nilai (saveGrading)
    if (u === '360x640') {
      const metode = [];
      page.on('request', (rq) => { if (/livewire\/update/.test(rq.url())) metode.push(...((rq.postData() || '').match(/"method":"(\w+)"/g) || [])); });
      const dl = page.waitForEvent('download', { timeout: 5000 }).catch(() => null);
      await page.locator('.modal-hp button[wire\\:click^="downloadFile"]').first().click();
      await tidur(1800);
      await dl;
      check('A5 klik "Unduh Hasil Tugas" hanya memanggil downloadFile (tidak ikut saveGrading)', metode.some((x) => /downloadFile/.test(x)) && !metode.some((x) => /saveGrading/.test(x)), j(metode));
    }
    await ctx.close();
  }
  // per peran: instruktur pemilik, admin, dan superadmin masih menilai; instruktur lain ditolak (kewenangan L-13 tidak berubah)
  for (const [email, harapStatus, nama] of [[AKUN.instrA, 200, 'instruktur pemilik'], [AKUN.admin, 200, 'admin'], [AKUN.instrB, 403, 'instruktur lain']]) {
    const ctx = await konteks(BASE, '1440x900', email);
    const r = await ctx.request.get(BASE + '/admin/courses/1/edit?tab=lesson-submissions');
    const html = await r.text();
    check(`A5 ${nama}: halaman Tugas Harian kursus 1 -> ${harapStatus}${harapStatus === 200 ? ' dan tombol penilaian ada' : ' tanpa data peserta'}`, r.status() === harapStatus && (harapStatus === 200 ? /openGradingModal/.test(html) : !/openGradingModal/.test(html)), `status ${r.status()}`);
    await ctx.close();
  }
}

// ---- A6: Hitung Ulang
async function a6() {
  const ukur = (page) => page.locator('button[wire\\:click^="recalculateOne"]').first().evaluate((b) => { const r = b.getBoundingClientRect(); return { w: Math.round(r.width), h: Math.round(r.height), tinggiBaris: Math.round(b.closest('tr').getBoundingClientRect().height) }; });
  for (const u of ['360x640', '320x568', '1440x900']) {
    const hp = parseInt(u, 10) < 1024;
    const { ctx, page } = await admin(AKUN.superadmin, u, '/admin/courses/3/grades');
    const r = await ukur(page);
    check(`A6 Nilai ${u}: tombol Hitung Ulang ${hp ? '>= 44 px tinggi dan >= 44 px lebar' : '74x16 (desktop tidak berubah)'}`, hp ? r.h >= 44 && r.w >= 44 : r.w === 74 && r.h === 16, j(r));
    if (SEBELUM && u === '360x640') { const s = await admin(AKUN.superadmin, u, '/admin/courses/3/grades', SEBELUM); info('A6 SEBELUM (aed5efe) 360x640', j(await ukur(s.page))); await s.ctx.close(); }
    await ctx.close();
  }
  const ctx = await konteks(BASE, '1440x900', AKUN.instrA);
  const r = await ctx.request.get(BASE + '/admin/courses/3/grades');
  check('A6 instruktur pemilik kursus 3 masih melihat tombol Hitung Ulang (kewenangan tidak berubah)', r.status() === 200 && /recalculateOne/.test(await r.text()), `status ${r.status()}`);
  await ctx.close();
}

// ======================================================================================================================================
// B1: SortableJS dan Trix dari bundel lokal
// ======================================================================================================================================
const urutanPelajaran = (page) => page.evaluate(() => [...document.querySelectorAll('[data-lesson-id]')].slice(0, 4).map((e) => e.dataset.lessonId).join(','));
const pulihkanUrutan = async (page, awal) => { await page.evaluate((a) => { const c = window.Livewire.all().find((x) => /curriculum/.test(x.name)); return c.$wire.updateLessonOrder(a.split(',')); }, awal); await tidur(900); };

async function b1() {
  // 1. nol permintaan CDN; dua aset admin-editor dari origin sendiri; Sortable/Trix tersedia; Sortable terpasang di semua daftar
  {
    const ctx = await konteks(BASE, '1440x900', AKUN.superadmin);
    const page = await ctx.newPage(); const galat = []; const req = [];
    page.on('pageerror', (e) => galat.push(String(e.message).slice(0, 140)));
    page.on('request', (rq) => req.push(rq.url()));
    await page.goto(BASE + '/admin/courses/1/curriculum', { waitUntil: 'load' });
    await lib.tunggu(page, 900);
    const cdn = req.filter((u) => /unpkg\.com|cdn\.jsdelivr\.net/.test(u));
    const aset = req.filter((u) => /\/build\/assets\/admin-editor-/.test(u)).map((u) => u.replace(BASE, ''));
    const g = await page.evaluate(() => {
      const daftar = [...new Set([...document.querySelectorAll('[data-lesson-id]')].map((e) => e.parentElement))];
      return { Sortable: typeof window.Sortable, Trix: typeof window.Trix, trixEditor: !!customElements.get('trix-editor'), daftar: daftar.length, terpasang: daftar.filter((el) => window.Sortable && window.Sortable.get(el)).length };
    });
    check('B1 Kurikulum: nol permintaan ke unpkg.com/cdn.jsdelivr.net dan dua aset admin-editor (js, css) dari origin sendiri', cdn.length === 0 && aset.length === 2 && aset.some((a) => /\.js$/.test(a)) && aset.some((a) => /\.css$/.test(a)), `CDN ${cdn.length}; aset ${j(aset)}`);
    check('B1 Kurikulum: window.Sortable fungsi, window.Trix objek, <trix-editor> didefinisikan, Sortable terpasang di SEMUA daftar pelajaran, tanpa galat JS', g.Sortable === 'function' && g.Trix === 'object' && g.trixEditor && g.daftar > 0 && g.terpasang === g.daftar && galat.length === 0, `${j(g)}; galat ${j(galat)}`);
    await ctx.close();
    if (SEBELUM) {
      const s = await konteks(SEBELUM, '1440x900', AKUN.superadmin);
      const p = await s.newPage(); const rq = [];
      p.on('request', (r) => rq.push(r.url()));
      await p.goto(SEBELUM + '/admin/courses/1/curriculum', { waitUntil: 'load' });
      info('B1 SEBELUM (aed5efe): permintaan CDN (dijawab dari npm di harness)', `${rq.filter((u) => /unpkg\.com|cdn\.jsdelivr\.net/.test(u)).map((u) => u.replace(/^https:\/\//, '')).join(' | ')}`);
      await s.close();
    }
  }
  // 2. situs publik, kelas, dan layout lain TIDAK memuat admin-editor
  {
    for (const [email, jalur, nama] of [[null, '/', 'beranda'], [null, '/courses', 'katalog'], [urls.pdf.siapa, urls.pdf.path, 'kelas (PDF)'], [urls.dashboard.siapa, '/dashboard', 'dasbor peserta']]) {
      const ctx = await konteks(BASE, '1440x900', email);
      const r = await ctx.request.get(BASE + jalur);
      const html = await r.text();
      check(`B1 ${nama}: tidak memuat admin-editor, Trix, atau Sortable`, r.status() === 200 && !/admin-editor|trix|sortable/i.test(html), `status ${r.status()}`);
      await ctx.close();
    }
  }
  // 3. seret mouse (desktop) dan sentuh (CDP): urutan berubah; geser dari handle menggulir; pulihkan urutan
  {
    const ctx = await konteks(BASE, '1440x900', AKUN.superadmin);
    const page = await ctx.newPage(); const galat = [];
    page.on('pageerror', (e) => galat.push(String(e.message).slice(0, 140)));
    await page.goto(BASE + '/admin/courses/1/curriculum', { waitUntil: 'load' });
    await lib.tunggu(page, 900);
    const awal = await urutanPelajaran(page);
    const hd = await page.evaluate(() => [...document.querySelectorAll('.drag-handle')].slice(0, 2).map((e) => { const b = e.getBoundingClientRect(); return { x: b.left + b.width / 2, y: b.top + b.height / 2, w: b.width }; }));
    try {
      await page.mouse.move(hd[0].x, hd[0].y); await page.mouse.down(); await page.mouse.move(hd[1].x, hd[1].y + 30, { steps: 12 }); await page.mouse.up();
      await tidur(1100);
      const sesudah = await urutanPelajaran(page);
      const sesudahMuat = await (async () => { await page.reload({ waitUntil: 'load' }); await lib.tunggu(page, 800); return urutanPelajaran(page); })();
      check('B1 seret mouse (desktop 1440): urutan pelajaran berubah dan TERSIMPAN (muat ulang), handle 32 px', sesudah !== awal && sesudahMuat === sesudah && Math.round(hd[0].w) === 32 && galat.length === 0, `${awal} -> ${sesudah}; sesudah muat ulang ${sesudahMuat}; handle ${Math.round(hd[0].w)} px; galat ${j(galat)}`);
    } finally { await pulihkanUrutan(page, awal); }
    check('B1 urutan pelajaran dipulihkan sesudah uji seret', (await urutanPelajaran(page)) === awal, awal);
    await ctx.close();
  }
  {
    const ctx = await konteks(BASE, '360x640', AKUN.superadmin);
    const page = await ctx.newPage(); const galat = [];
    page.on('pageerror', (e) => galat.push(String(e.message).slice(0, 140)));
    const cdp = await ctx.newCDPSession(page);
    const sentuh = (type, x, y) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: type === 'touchEnd' ? [] : [{ x, y, id: 1 }] });
    const geser = async (x, y0, y1, tahan, langkah = 12, jeda = 16) => { await sentuh('touchStart', x, y0); if (tahan) await tidur(tahan); for (let i = 1; i <= langkah; i++) { await sentuh('touchMove', x, y0 + ((y1 - y0) * i) / langkah); await tidur(jeda); } await tidur(80); await sentuh('touchEnd', x, y1); await tidur(900); };
    const muat = async () => { await page.goto(BASE + '/admin/courses/1/curriculum', { waitUntil: 'load' }); await lib.tunggu(page, 900); };
    const siap = async () => { await page.evaluate(() => { const e = document.querySelector('[data-lesson-id]'); const m = document.querySelector('main'); m.scrollTop = e.getBoundingClientRect().top + m.scrollTop - 220; }); await tidur(300); return page.evaluate(() => { const b = [...document.querySelectorAll('[data-lesson-id]')].slice(0, 2); const hd = b[0].querySelector('.drag-handle').getBoundingClientRect(); const r1 = b[1].getBoundingClientRect(); return { hx: hd.left + hd.width / 2, hy: hd.top + hd.height / 2, hw: hd.width, hh: hd.height, r1y: r1.top + r1.height / 2 }; }); };
    const gulir = () => page.evaluate(() => document.querySelector('main').scrollTop);
    await muat();
    const awal = await urutanPelajaran(page);
    try {
      let g = await siap(); const s0 = await gulir();
      await geser(g.hx, g.hy, g.hy - 150, 0, 10, 12);
      const langsung = { urutan: await urutanPelajaran(page), delta: (await gulir()) - s0, handle: `${Math.round(g.hw)}x${Math.round(g.hh)}` };
      check('B1 sentuh 360x640: geser LANGSUNG dari handle (tanpa menahan) menggulir halaman >= 50 px dan tidak mengubah urutan; handle 44x44', langsung.urutan === awal && langsung.delta >= 50 && langsung.handle === '44x44', j(langsung));
      await muat(); g = await siap();
      await geser(g.hx, g.hy, g.r1y + 20, 300, 14, 20);
      const tahan = await urutanPelajaran(page);
      check('B1 sentuh 360x640: tahan 300 ms lalu seret mengubah urutan pelajaran (Sortable asli dari bundel lokal)', tahan !== awal && galat.length === 0, `${awal} -> ${tahan}; galat ${j(galat)}`);
    } finally { await pulihkanUrutan(page, awal); }
    await ctx.close();
  }
  // 4. modul dimuat lambat (3 dtk): Sortable dan Trix tetap siap SEBELUM kode inline Blade memakainya
  {
    const ctx = await konteks(BASE, '1440x900', AKUN.superadmin);
    await ctx.route(/\/build\/assets\/admin-editor-.*\.js/, async (r) => { await tidur(3000); try { await r.continue(); } catch (e) { /* ditutup */ } });
    const page = await ctx.newPage(); const galat = [];
    page.on('pageerror', (e) => galat.push(String(e.message).slice(0, 140)));
    const t0 = Date.now();
    await page.goto(BASE + '/admin/courses/1/curriculum', { waitUntil: 'load', timeout: 40000 });
    await lib.tunggu(page, 900);
    const muat = Date.now() - t0;
    const g = await page.evaluate(() => { const daftar = [...new Set([...document.querySelectorAll('[data-lesson-id]')].map((e) => e.parentElement))]; return { Sortable: typeof window.Sortable, daftar: daftar.length, terpasang: daftar.filter((el) => window.Sortable && window.Sortable.get(el)).length }; });
    check(`B1 aset admin-editor sengaja ditahan 3000 ms (halaman termuat ${muat} ms): Sortable terpasang di semua daftar, tanpa "Sortable is not defined"`, muat >= 3000 && g.Sortable === 'function' && g.daftar > 0 && g.terpasang === g.daftar && !galat.some((e) => /Sortable/.test(e)), `${j(g)}; galat ${j(galat)}`);
    await bukaModalPelajaranRR(page);
    await page.waitForSelector('trix-editor', { timeout: 10000 });
    await tidur(900);
    const tr = await page.evaluate(() => { const ed = document.querySelector('trix-editor'); return { editor: !!ed.editor, toolbar: !!document.querySelector('trix-toolbar'), tombol: document.querySelectorAll('trix-toolbar button').length }; });
    check('B1 modul lambat: editor Trix tetap terinisialisasi (toolbar dan objek editor)', tr.editor && tr.toolbar && tr.tombol >= 10, j(tr));
    await ctx.close();
  }
  // 5. Trix: tampil, ketik, SIMPAN (pelajaran dan artikel), lalu pulihkan isi
  await trixSimpan('Kurikulum (pelajaran Teks)', '/admin/courses/1/curriculum', bukaModalPelajaranRR, 'lessonContent', async (page) => page.evaluate(() => window.Livewire.all().find((c) => /curriculum/.test(c.name)).$wire.lessonContent));
  await trixSimpan('Artikel Bantuan', '/admin/help-center/articles', bukaModalArtikelRR, 'content', async (page) => page.evaluate(() => window.Livewire.all().find((c) => /article/.test(c.name)).$wire.content));
  // 6. bobot aset (informasi)
  const dir = path.join(APP, 'public', 'build', 'assets');
  const berkas = fs.readdirSync(dir).filter((f) => /^admin-editor-/.test(f));
  const ukuran = berkas.map((f) => { const b = fs.readFileSync(path.join(dir, f)); return `${f}: ${b.length} B, gzip ${zlib.gzipSync(b, { level: 9 }).length} B`; });
  info('B1 bobot bundel admin-editor (CDN sebelumnya: 174.099+19.972+44.136 B = 238.207 B mentah, 59.543 B gzip, 3 permintaan ke 2 origin luar)', ukuran.join(' | '));
}

async function trixSimpan(nama, jalur, buka, medan, bacaMedan) {
  const ctx = await konteks(BASE, '1440x900', AKUN.superadmin);
  const { page, galat } = await (async () => { const p = await ctx.newPage(); const g = []; p.on('pageerror', (e) => g.push(String(e.message).slice(0, 140))); await p.goto(BASE + jalur, { waitUntil: 'load' }); await lib.tunggu(p, 800); return { page: p, galat: g }; })();
  await buka(page);
  await page.waitForSelector('trix-editor', { timeout: 10000 });
  await tidur(1000);
  const awal = await bacaMedan(page);
  const tanda = `RAPI-RAPI-UJI-${Date.now()}`;
  const tampil = await page.evaluate(() => { const ed = document.querySelector('trix-editor'); const bar = document.querySelector('trix-toolbar'); const r = ed.getBoundingClientRect(); return { editor: !!ed.editor, tombol: bar ? bar.querySelectorAll('button').length : 0, tinggi: Math.round(r.height), isiAwal: ed.editor ? ed.editor.getDocument().toString().length : -1 }; });
  check(`B1 Trix ${nama}: editor tampil (toolbar >= 10 tombol, tinggi > 100 px) dan memuat isi pelajaran/artikel`, tampil.editor && tampil.tombol >= 10 && tampil.tinggi > 100 && tampil.isiAwal > 5, j(tampil));
  await page.locator('trix-editor').click();
  await page.keyboard.press('Control+End');
  await page.keyboard.type(' ' + tanda, { delay: 8 });
  await tidur(600);
  const liveKomponen = await bacaMedan(page);
  check(`B1 Trix ${nama}: mengetik -> nilai Livewire (${medan}) ikut berubah`, String(liveKomponen).includes(tanda), `panjang ${String(liveKomponen).length}`);
  await page.locator('.modal-hp button[type="submit"], form button[type="submit"]').filter({ hasText: /Simpan|Update|Save/i }).last().click();
  await tidur(2200);
  await page.reload({ waitUntil: 'load' });
  await lib.tunggu(page, 800);
  await buka(page);
  await page.waitForSelector('trix-editor', { timeout: 10000 });
  await tidur(1000);
  const tersimpan = await bacaMedan(page);
  check(`B1 Trix ${nama}: sesudah Simpan dan muat ulang, isi tersimpan di basis data`, String(tersimpan).includes(tanda), `panjang ${String(tersimpan).length}; galat ${j(galat)}`);
  // pulihkan isi awal lewat editor yang sama
  await page.evaluate((a) => { document.querySelector('trix-editor').editor.loadHTML(a); }, awal);
  await tidur(600);
  await page.locator('.modal-hp button[type="submit"], form button[type="submit"]').filter({ hasText: /Simpan|Update|Save/i }).last().click();
  await tidur(2200);
  await ctx.close();
}

// ======================================================================================================================================
// PX: selisih piksel desktop
// ======================================================================================================================================
// [peran, kunci halaman, jalur, tindakan-opsional, siapa]
const PX_HALAMAN = [
  ['superadmin', 'kursus', '/admin/courses'],
  ['superadmin', 'kurikulum', '/admin/courses/1/curriculum'],
  ['superadmin', 'kurikulum-modal-teks', '/admin/courses/1/curriculum', 'modalPelajaran'],
  ['superadmin', 'nilai', '/admin/courses/3/grades'],
  ['superadmin', 'tugas-harian', '/admin/courses/1/edit?tab=lesson-submissions'],
  ['superadmin', 'tugas-harian-modal', '/admin/courses/1/edit?tab=lesson-submissions', 'modalNilai'],
  ['superadmin', 'artikel-bantuan', '/admin/help-center/articles'],
  ['superadmin', 'artikel-modal', '/admin/help-center/articles', 'modalArtikel'],
  ['superadmin', 'post-test-admin', '/admin/courses/1/post-test'],
  ['superadmin', 'pengguna', '/admin/users'],
  ['admin', 'kursus', '/admin/courses'],
  ['admin', 'kurikulum', '/admin/courses/1/curriculum'],
  ['admin', 'kurikulum-modal-teks', '/admin/courses/1/curriculum', 'modalPelajaran'],
  ['admin', 'nilai', '/admin/courses/3/grades'],
  ['admin', 'tugas-harian-modal', '/admin/courses/1/edit?tab=lesson-submissions', 'modalNilai'],
  ['admin', 'artikel-modal', '/admin/help-center/articles', 'modalArtikel'],
  ['instrA', 'kursus', '/admin/courses'],
  ['instrA', 'kurikulum', '/admin/courses/1/curriculum'],
  ['instrA', 'kurikulum-modal-teks', '/admin/courses/1/curriculum', 'modalPelajaran'],
  ['instrA', 'nilai', '/admin/courses/3/grades'],
  ['instrA', 'tugas-harian-modal', '/admin/courses/1/edit?tab=lesson-submissions', 'modalNilai'],
  ['instrB', 'kursus', '/admin/courses'],
  ['instrB', 'kurikulum', '/admin/courses/2/curriculum'],
  ['instrB', 'tugas-harian', '/admin/courses/2/edit?tab=lesson-submissions'],
  ['publik', 'beranda', '/'],
  ['publik', 'tentang', '/about'],
  ['publik', 'katalog', '/courses'],
  ['kelas', 'posttest-awal', null, null, 'posttest_awal'],
  ['kelas', 'posttest-berjalan', null, 'sembunyikanWaktu', 'posttest_jalan'],
  ['kelas', 'posttest-hasil', null, null, 'posttest_gagal'],
  ['kelas', 'pretest-awal', null, null, 'pretest_awal'],
  ['kelas', 'pretest-berjalan', null, 'sembunyikanWaktu', 'pretest_jalan'],
  ['kelas', 'pretest-hasil', null, null, 'pretest_hasil'],
  ['kelas', 'pdf-viewer', null, 'tungguPdf', 'pdf'],
  ['kelas', 'kuis-awal', null, null, 'kuis_awal'],
];
const PX_UKURAN = ['1440x900', '1280x800', '1024x768'];
const PX_FILTER = process.env.PX_FILTER ? new RegExp(process.env.PX_FILTER) : null;   // mis. PX_FILTER='tugas-harian-modal|kuis-awal' untuk mengulang sebagian
const pxDaftar = () => PX_HALAMAN.filter(([peran, nama]) => !PX_FILTER || PX_FILTER.test(`${peran}-${nama}`));

async function pxAmbil(base, dir) {
  fs.mkdirSync(dir, { recursive: true });
  const sesi = {};
  for (const u of PX_UKURAN) {
    const [w, h] = u.split('x').map(Number);
    for (const [peran, nama, jalurLangsung, aksi, kunciUrl] of pxDaftar()) {
      let jalur = jalurLangsung; let email = AKUN[peran] || null;
      if (kunciUrl) { jalur = urls[kunciUrl].path; email = urls[kunciUrl].siapa; }
      if (peran === 'publik') email = null;
      if (aksi === 'sembunyikanWaktu' || kunciUrl === 'kuis_awal') aturUlang(email);   // tes/kuis yang sedang berjalan berubah keadaan saat dibuka: atur ulang tiap tangkapan
      const kunciSesi = `${peran}|${email}`;
      const ctx = await konteks(base, u, email);
      const page = await ctx.newPage();
      await page.goto(base + jalur, { waitUntil: 'load', timeout: 40000 });
      await lib.tunggu(page, 900);
      if (aksi === 'tungguPdf') { await page.waitForSelector('canvas', { timeout: 25000 }); await tidur(2500); }
      if (aksi === 'sembunyikanWaktu') await page.addStyleTag({ content: '[x-text="formatTime(seconds)"]{visibility:hidden!important}' });
      if (aksi === 'modalPelajaran') { await bukaModalPelajaranRR(page); await page.waitForSelector('trix-editor', { timeout: 10000 }); await tidur(1200); }
      if (aksi === 'modalNilai') { await page.locator('[wire\\:click^="openGradingModal"]').first().click(); await tidur(1000); }
      if (aksi === 'modalArtikel') { await bukaModalArtikelRR(page); await page.waitForSelector('trix-editor', { timeout: 10000 }); await tidur(1200); }
      await page.mouse.move(2, 2);
      await tidur(300);
      // layout admin mengunci tinggi dokumen: perbesar viewport sampai tinggi <main> muat, supaya seluruh isi tertangkap
      const tinggi = await page.evaluate(() => { const m = document.querySelector('main'); const d = document.documentElement; return m && getComputedStyle(m).overflowY !== 'visible' ? Math.max(innerHeight, m.scrollHeight + (m.getBoundingClientRect().top)) : Math.max(innerHeight, d.scrollHeight); });
      await page.setViewportSize({ width: w, height: Math.min(Math.ceil(tinggi), 6000) });
      await tidur(250);
      await page.screenshot({ path: path.join(dir, u, `${peran}-${nama}.png`.replace(/[^\w.-]/g, '_')), fullPage: true, animations: 'disabled' }).catch(async () => { fs.mkdirSync(path.join(dir, u), { recursive: true }); await page.screenshot({ path: path.join(dir, u, `${peran}-${nama}.png`.replace(/[^\w.-]/g, '_')), fullPage: true, animations: 'disabled' }); });
      await ctx.close();
    }
  }
}
async function px() {
  if (!SEBELUM) return lewati('PX selisih piksel desktop', 'BASE_SEBELUM tidak diisi');
  const dir = path.join(KELUARAN, 'px');
  fs.rmSync(dir, { recursive: true, force: true });
  await pxAmbil(SEBELUM, path.join(dir, 'sebelum'));
  await pxAmbil(BASE, path.join(dir, 'sesudah'));
  const jalankan = (tol, nama) => {
    const keluar = path.join(dir, nama);
    const r = spawnSync('python3', [path.join(__dirname, '..', 'harness-l16c', 'pixdiff.py'), path.join(dir, 'sebelum'), path.join(dir, 'sesudah'), '--tol', String(tol), '--common', '--json', keluar, '--diff-dir', path.join(dir, 'selisih-tol' + tol)], { encoding: 'utf8' });
    try { return JSON.parse(fs.readFileSync(keluar, 'utf8')).files; } catch (e) { check('PX pixdiff.py berjalan', false, String(r.stderr || e.message).slice(0, 300)); return null; }
  };
  const berkas = jalankan(0, 'pixdiff-tol0.json');
  if (!berkas) return;
  fs.writeFileSync(path.join(dir, 'ringkasan.txt'), berkas.map((x) => `${x.status.padEnd(6)} ${String(x.diff_px || 0).padStart(8)} px  ${x.file}${x.bbox ? '  bbox ' + x.bbox.join(',') : ''}`).join('\n') + '\n');
  const harapJumlah = pxDaftar().length * PX_UKURAN.length;
  const beda0 = berkas.filter((x) => x.status !== 'SAMA');
  const piksel0 = berkas.reduce((n, x) => n + (x.diff_px || 0), 0);
  info(`PX toleransi 0: ${berkas.length - beda0.length} dari ${berkas.length} tangkapan identik; ${piksel0} piksel beda seluruhnya`, beda0.map((x) => `${x.file} ${x.status} ${x.diff_px || ''}px bbox ${x.bbox || ''}`).join('; ') || 'tidak ada');
  // Chromium kadang menyisakan selisih 1 tingkat (dari 255) pada beberapa piksel anti-alias teks di bawah lapisan gelap modal; tidak deterministik
  // (pengulangan yang sama menghasilkan nol selisih). Asersi memakai toleransi 1 tingkat per kanal; selisih > 1 tingkat TIDAK dimaafkan.
  const berkas1 = beda0.length ? jalankan(1, 'pixdiff-tol1.json') : berkas;
  if (!berkas1) return;
  const beda1 = berkas1.filter((x) => x.status !== 'SAMA');
  check(`PX desktop 1440x900/1280x800/1024x768: ${berkas1.length} tangkapan layar SEBELUM vs SESUDAH, selisih > 1 tingkat per kanal: ${beda1.length} (toleransi 0: ${beda0.length} berkas, ${piksel0} piksel)`, beda1.length === 0 && berkas1.length === harapJumlah, beda1.slice(0, 8).map((x) => `${x.file} ${x.status} ${x.diff_px || ''}px`).join('; ') || `${berkas1.length} berkas`);
  info('PX keluaran', dir);
}

// ======================================================================================================================================
const KELOMPOK = { K6: k6, K1: k1k3, K2: k2, K3: k3, K4: k4, K5: k5, A1: a1, A2: a2, A3: a3, A4: a4, A5: a5, A6: a6, B1: b1, PX: px };

(async () => {
  urls = lib.muatHalaman(URLS);
  browser = await lib.bukaBrowser();
  let crash = false;
  for (const k of SUITE) {
    if (!KELOMPOK[k]) { console.log(`LEWAT  kelompok tak dikenal: ${k}`); continue; }
    console.log(`\n=== ${k} ===`);
    const t0 = Date.now();
    try { await KELOMPOK[k](); } catch (e) { crash = true; check(`${k} crash`, false, e.stack ? e.stack.split('\n').slice(0, 3).join(' | ') : e); }
    console.log(`(${k}: ${((Date.now() - t0) / 1000).toFixed(1)} dtk)`);
  }
  await browser.close();
  console.log(`\nRINGKASAN: ${hasil.lulus} lulus, ${hasil.gagal} gagal, ${hasil.dilewati} dilewati`);
  process.exit(crash ? 2 : hasil.gagal ? 1 : 0);
})().catch((e) => { console.error('CRASH', e); process.exit(2); });
