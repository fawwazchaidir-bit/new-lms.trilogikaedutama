// Uji Chromium panel admin L-8 email: kotak "Email konfirmasi dan kwitansi" + tombol "Kirim ulang email" di halaman rincian outbox FMS.
// MANDIRI: hanya butuh `playwright`, server aplikasi uji yang sudah di-seed (siapkan-panel-admin.php; FMS_RECEIPT_EMAIL_ENABLED=true di lingkungan
// server) dan SANDI_UJI di lingkungan (tidak ada kata sandi di repo). Semua host luar diblokir lewat page.route (font dan CDN), jadi harness tidak
// menghubungi pihak luar; tombol hanya MENJADWALKAN (tidak ada email dan tidak ada permintaan ke FMS).
//
//   SANDI_UJI='<sandi uji>' node panel-admin.cjs <BASE>       atau   BASE=... SANDI_UJI=... node panel-admin.cjs
//   PETA   jalur peta yang ditulis siapkan-panel-admin.php (bawaan: <tmp>/harness-l8-panel.json)
//   SHOTS  (opsional) direktori untuk menyimpan tangkapan layar bukti (JPEG)
// Keluar dengan kode 0 bila semua asersi lulus, 1 bila ada yang gagal, 2 bila skrip crash. Mencetak "RINGKASAN: N lulus, M gagal".
//
// Cakupan: (1) admin: kotak tampil di baris terkirim, gagal, dan dilewati, tidak tampil di baris tanpa baris email; tombol hanya di baris yang
// sah; (2) tanpa data pembeli: nama dan email pembeli tidak ada di halaman maupun di permintaan Livewire; (3) alur klik: catatan wajib, dialog
// konfirmasi, hasil, status berubah, riwayat di kotak dan di tabel riwayat induk memakai label "Kirim ulang email"; (4) instruktur dan peserta
// mendapat 403 dan tidak melihat tombol, tamu dialihkan ke halaman masuk; (5) tampilan HP 390 px tanpa luapan mendatar.
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const os = require('os');
const path = require('path');

const BASE = (process.argv[2] || process.env.BASE || 'http://127.0.0.1:8282').replace(/\/$/, '');
const SANDI = process.env.SANDI_UJI || '';
const PETA = process.env.PETA || path.join(os.tmpdir(), 'harness-l8-panel.json');
const SHOTS = process.env.SHOTS || '';

if (SANDI.length < 12) { console.error('SANDI_UJI kosong atau kurang dari 12 karakter (kata sandi uji dari siapkan-panel-admin.php).'); process.exit(2); }
if (!fs.existsSync(PETA)) { console.error(`peta tidak ditemukan: ${PETA} (jalankan siapkan-panel-admin.php dulu)`); process.exit(2); }
const peta = JSON.parse(fs.readFileSync(PETA, 'utf8'));
if (SHOTS) fs.mkdirSync(SHOTS, { recursive: true });

let lulus = 0;
let gagal = 0;
function cek(kondisi, nama, rincian = '') {
  if (kondisi) { lulus++; console.log(`  ok   ${nama}`); } else { gagal++; console.log(`  GAGAL ${nama}${rincian ? ' :: ' + rincian : ''}`); }
}

async function konteks(browser, opsi = {}) {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'id-ID', ...opsi });
  // Hanya host aplikasi uji yang boleh dihubungi: font, CDN, dan host luar lain diblokir.
  await ctx.route((url) => url.origin !== new URL(BASE).origin, (route) => route.abort());
  return ctx;
}

async function masuk(page, email) {
  await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
  await page.fill('#email', email);
  await page.fill('#password', SANDI);
  await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 }), page.click('button[type=submit]')]);
}

const rincian = (id) => `${BASE}/admin/fms-outbox/${id}`;

async function foto(elemenAtauPage, nama, opsi = {}) {
  if (!SHOTS) return;
  await elemenAtauPage.screenshot({ path: path.join(SHOTS, nama), type: 'jpeg', quality: 72, ...opsi });
}

(async () => {
  const browser = await chromium.launch();
  const permintaanLivewire = [];

  // ---------------------------------------------------------------------------------------------------- admin
  const ctx = await konteks(browser);
  const page = await ctx.newPage();
  page.on('request', (r) => { if (r.url().includes('/livewire')) permintaanLivewire.push(r.postData() || ''); });
  page.on('dialog', (d) => d.accept());
  await masuk(page, peta.admin.email);

  console.log('[1] baris terkirim: kotak dan tombol tampil');
  await page.goto(rincian(peta.outbox.terkirim), { waitUntil: 'networkidle' });
  const panel = page.locator('[data-fms-receipt-email-panel] [data-section="receipt-email"]');
  cek(await panel.count() === 1, 'kotak "Email konfirmasi dan kwitansi" tampil sekali');
  cek((await panel.locator('h2').innerText()).includes('Email konfirmasi dan kwitansi'), 'judul kotak');
  cek(await panel.locator('[data-receipt-email-status="terkirim"]').count() === 1, 'lencana status terkirim');
  cek((await panel.locator('[data-receipt-email-field="receipt-number"]').innerText()).trim() === 'KW-LMS-2027-000101', 'nomor kwitansi pada email tampil');
  const tombol = panel.locator('button[data-action="kirim_ulang_email"]');
  cek(await tombol.count() === 1 && (await tombol.innerText()).trim() === 'Kirim ulang email', 'tombol "Kirim ulang email" tampil untuk admin');
  cek(await panel.locator('label[for="fms-email-catatan"]').count() === 1 && await panel.locator('#fms-email-catatan').count() === 1, 'kolom catatan berlabel');
  // F6: kiriman gabungan = SATU email bersama PDF (dua cap waktu sama); label tidak boleh mengaku "tanpa lampiran".
  cek((await panel.locator('[data-receipt-email-label="confirmation-sent"]').innerText()).trim().toLowerCase() === 'email konfirmasi terkirim (satu email bersama pdf)', 'kiriman gabungan: label "Email konfirmasi terkirim (satu email bersama PDF)"');
  cek(!(await panel.innerText()).toLowerCase().includes('tanpa lampiran'), 'kiriman gabungan: panel tidak menyebut "tanpa lampiran"');
  cek((await panel.locator('[data-receipt-email-field="receipt-sent"]').innerText()).includes('email yang sama dengan konfirmasi'), 'kiriman gabungan: kolom PDF menyebut email yang sama');

  console.log('[2] tanpa data pembeli');
  const isiHalaman = await page.content();
  const teksPanel = await panel.innerText();
  for (const jarum of [peta.pembeli.nama, 'Zulkarnain', peta.pembeli.email, 'zulkarnain-rahasia', 'JVBERi0', '%PDF', 'pdfBase64']) {
    cek(!isiHalaman.includes(jarum), `halaman tidak memuat "${jarum}"`);
  }
  cek(!/@/.test(teksPanel), 'teks kotak tidak memuat alamat email apa pun');
  await foto(panel, 'panel-admin-desktop-terkirim.jpg');

  console.log('[3] baris dilewati dan tanpa baris email');
  await page.goto(rincian(peta.outbox.dilewati), { waitUntil: 'networkidle' });
  const panelDilewati = page.locator('[data-fms-receipt-email-panel] [data-section="receipt-email"]');
  cek(await panelDilewati.count() === 1 && await panelDilewati.locator('[data-receipt-email-status="dilewati"]').count() === 1, 'baris dilewati: kotak tampil dengan status dilewati');
  cek((await panelDilewati.innerText()).includes('DILEWATI_OUTBOX_OVER_LIMIT'), 'kode alasan dilewati tampil');
  cek(await panelDilewati.locator('button[data-action="kirim_ulang_email"]').count() === 0, 'baris dilewati: tanpa tombol');
  cek(await panelDilewati.locator('[data-receipt-email-no-resend]').count() === 1, 'baris dilewati: alasan tanpa tombol tampil');
  await page.goto(rincian(peta.outbox.tanpa_baris), { waitUntil: 'networkidle' });
  cek(await page.locator('[data-fms-receipt-email-panel] [data-section="receipt-email"]').count() === 0, 'baris tanpa baris email: kotak tidak tampil');
  cek(!(await page.content()).includes('Kirim ulang email'), 'baris tanpa baris email: tidak ada kata "Kirim ulang email"');

  console.log('[4] baris gagal: alur klik');
  await page.goto(rincian(peta.outbox.gagal), { waitUntil: 'networkidle' });
  const panelGagal = page.locator('[data-fms-receipt-email-panel] [data-section="receipt-email"]');
  cek((await panelGagal.innerText()).includes('FMS_403_IZIN'), 'kode galat FMS_403_IZIN tampil');
  cek(await panelGagal.locator('[data-receipt-email-status="gagal"]').count() === 1, 'status gagal');
  // catatan kosong: ditolak dengan pesan, status tetap
  await panelGagal.locator('button[data-action="kirim_ulang_email"]').click();
  await page.waitForSelector('[data-fms-receipt-email-panel] [data-error="catatan"]', { timeout: 15000 });
  cek((await page.locator('[data-fms-receipt-email-panel] [data-error="catatan"]').innerText()).includes('Catatan wajib diisi'), 'catatan kosong ditolak dengan pesan');
  cek(await page.locator('[data-fms-receipt-email-panel] [data-receipt-email-status="gagal"]').count() === 1, 'status tetap gagal sesudah penolakan');
  // catatan sah
  await page.fill('#fms-email-catatan', 'Pembeli melapor email tidak masuk, izin baca FMS sudah diperbaiki.');
  await page.locator('[data-fms-receipt-email-panel] button[data-action="kirim_ulang_email"]').click();
  await page.waitForSelector('[data-receipt-email-result="ok"]', { timeout: 15000 });
  const hasil = await page.locator('[data-receipt-email-result="ok"]').innerText();
  cek(hasil.includes('dijadwalkan'), 'hasil: email dijadwalkan', hasil);
  cek(await page.locator('[data-fms-receipt-email-panel] [data-receipt-email-status="menunggu"]').count() === 1, 'status menjadi menunggu (konfirmasi belum pernah terkirim: email gabungan)');
  cek(await page.locator('[data-receipt-email-history-item]').count() === 1, 'riwayat di kotak: satu entri');
  cek((await page.locator('[data-receipt-email-history]').innerText()).includes('gagal') && (await page.locator('[data-receipt-email-history]').innerText()).includes('Admin Uji L8'), 'riwayat memuat status dari-ke dan nama admin');
  cek(await page.locator('[data-fms-receipt-email-panel] button[data-action="kirim_ulang_email"]').count() === 0, 'sesudah dijadwalkan (status menunggu) tombol tidak ditawarkan lagi');
  await foto(page.locator('[data-fms-receipt-email-panel] [data-section="receipt-email"]'), 'panel-admin-sesudah-klik.jpg');

  // riwayat induk memuat ulang dari server dan memakai label "Kirim ulang email"
  await page.goto(rincian(peta.outbox.gagal), { waitUntil: 'networkidle' });
  const baris = page.locator('[data-section="history"] [data-history-action="kirim_ulang_email"]');
  cek(await baris.count() === 1, 'riwayat tindakan induk memuat satu baris kirim_ulang_email');
  cek((await baris.innerText()).includes('Kirim ulang email') && !(await baris.innerText()).includes('kirim_ulang_email'), 'label "Kirim ulang email" (bukan kode mentah)');
  cek((await baris.innerText()).includes('Pembeli melapor email tidak masuk'), 'catatan admin tercatat');
  cek(!(await page.content()).includes(peta.pembeli.email) && !(await page.content()).includes(peta.pembeli.nama), 'halaman setelah klik tetap tanpa data pembeli');

  console.log('[5] permintaan Livewire tidak membawa data pembeli');
  const semuaPermintaan = permintaanLivewire.join('\n');
  cek(permintaanLivewire.length > 0, 'ada permintaan Livewire yang direkam');
  cek(!semuaPermintaan.includes(peta.pembeli.email) && !semuaPermintaan.includes('Zulkarnain'), 'permintaan Livewire tanpa nama atau email pembeli');

  console.log('[6] tampilan HP 390 px');
  const hp = await konteks(browser, { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true });
  const halamanHp = await hp.newPage();
  await masuk(halamanHp, peta.admin.email);
  await halamanHp.goto(rincian(peta.outbox.terkirim), { waitUntil: 'networkidle' });
  const luapan = await halamanHp.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  cek(luapan <= 1, 'tanpa luapan mendatar di 390 px', `selisih ${luapan}px`);
  const kotakHp = halamanHp.locator('[data-fms-receipt-email-panel] [data-section="receipt-email"]');
  const lebarKotak = (await kotakHp.boundingBox()).width;
  cek(lebarKotak <= 390, 'kotak muat di layar HP', `${lebarKotak}px`);
  const kotakTombol = await halamanHp.locator('[data-fms-receipt-email-panel] button[data-action="kirim_ulang_email"]').boundingBox();
  cek(kotakTombol !== null && kotakTombol.width >= 100 && kotakTombol.height >= 36, 'tombol terlihat dan cukup besar', JSON.stringify(kotakTombol));
  await foto(kotakHp, 'panel-admin-hp.jpg');
  await hp.close();

  // ---------------------------------------------------------------------------------------------------- bukan admin
  console.log('[7] instruktur, peserta, dan tamu');
  for (const [peran, email] of [['instruktur', peta.instruktur.email], ['peserta', peta.peserta.email]]) {
    const c = await konteks(browser);
    const p = await c.newPage();
    await masuk(p, email);
    const respons = await p.goto(rincian(peta.outbox.terkirim), { waitUntil: 'domcontentloaded' });
    cek(respons.status() === 403, `${peran}: halaman rincian 403`, `status ${respons.status()}`);
    const isi = await p.content();
    cek(!isi.includes('Kirim ulang email') && !isi.includes('data-fms-receipt-email-panel') && !isi.includes('KW-LMS-2027-000101'), `${peran}: tanpa tombol, kotak, atau nomor kwitansi`);
    await c.close();
  }
  const tamu = await konteks(browser);
  const halamanTamu = await tamu.newPage();
  await halamanTamu.goto(rincian(peta.outbox.terkirim), { waitUntil: 'domcontentloaded' });
  cek(new URL(halamanTamu.url()).pathname.startsWith('/login'), 'tamu dialihkan ke halaman masuk', halamanTamu.url());
  await tamu.close();

  await ctx.close();
  await browser.close();
  console.log(`RINGKASAN: ${lulus} lulus, ${gagal} gagal`);
  process.exit(gagal === 0 ? 0 : 1);
})().catch((e) => { console.error(e); process.exit(2); });
