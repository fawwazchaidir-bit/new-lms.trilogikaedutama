/*
 * L-10: bukti UI Chromium (Playwright). Jalankan terhadap server uji dengan data dari seed-ui-l10.php:
 *   BASE=http://127.0.0.1:8112 node docs/paket-e/harness-l10/ui-l10.cjs
 * Ekstensi .cjs wajib: package.json repo bertipe "module", sehingga berkas .js dibaca sebagai ES module dan `require` gagal.
 * Opsional: EXTRA_CSS=<berkas .css> menyuntikkan CSS tambahan ke tiap halaman, untuk menjalankan harness terhadap public/build yang
 * BELUM dibangun ulang sesudah L-10 (kelas Tailwind baru left-4 dan sm:left-auto pada toast belum ada di build lama).
 * Memeriksa: konsol (error DAN warning; Alpine memakai level warning), sidebar, kurikulum (lencana, toast fixed terlihat tanpa
 * scroll, wire:confirm batal/terima), dan halaman Post-Test (arsip, pulihkan, filter). Keluar dengan kode 1 bila ada pemeriksaan gagal.
 * Aset CDN luar (sortablejs, font) diganti stub supaya konsol bersih dari galat jaringan sandbox.
 */
const { chromium } = require('playwright');
const fs = require('fs');

const BASE = process.env.BASE || 'http://127.0.0.1:8112';
const cek = [];
const periksa = (nama, benar, rincian = '') => { cek.push(!!benar); console.log(`${benar ? 'OK   ' : 'GAGAL'} ${nama}${rincian !== '' ? ' | ' + rincian : ''}`); };
const diViewport = (el) => el.evaluate(e => { const r = e.getBoundingClientRect(); return r.top >= 0 && r.bottom <= innerHeight && r.right <= innerWidth; });
const bersih = (t) => t.replace(/\s+/g, ' ').trim();

(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 768 } });
  await ctx.route(/unpkg\.com|cdn\.jsdelivr\.net|fonts\.(googleapis|gstatic)\.com/, r => /sortable/i.test(r.request().url())
    ? r.fulfill({ contentType: 'application/javascript', body: 'window.Sortable=function(){return {}};' })
    : r.fulfill({ contentType: /css|fonts/.test(r.request().url()) ? 'text/css' : 'application/javascript', body: '' }));
  const page = await ctx.newPage();
  if (process.env.EXTRA_CSS) { const css = fs.readFileSync(process.env.EXTRA_CSS, 'utf8'); page.on('domcontentloaded', async () => { await page.addStyleTag({ content: css }).catch(() => {}); }); }
  const konsol = []; let permintaanLivewire = 0;
  page.on('console', m => { if (['error', 'warning'].includes(m.type())) konsol.push(`[${m.type()}] ${m.text().slice(0, 200)}`); });
  page.on('pageerror', e => konsol.push('[pageerror] ' + e.message.slice(0, 200)));
  page.on('request', r => { if (r.url().includes('/livewire/update')) permintaanLivewire++; });

  await page.goto(BASE + '/login');
  await page.fill('input[name=email]', 'admin@example.test'); await page.fill('input[name=password]', 'password');
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);

  // ---- 1. Konsol bersih di halaman admin (error DAN warning) + sorotan sidebar
  for (const [path, aktif] of [['/admin/dashboard', false], ['/admin/courses', false], ['/admin/help-center/articles', true], ['/admin/help-center/categories', true], ['/admin/courses/1/curriculum', false], ['/admin/courses/1/post-test', false]]) {
    konsol.length = 0;
    await page.goto(BASE + path, { waitUntil: 'networkidle' }); await page.waitForTimeout(400);
    const tombol = await page.locator('button:has-text("Settings")').first().getAttribute('class');
    const label = await page.locator('span:text-is("Settings")').first().getAttribute('class');
    const submenu = await page.locator('a:has-text("Articles")').first().isVisible().catch(() => false);
    periksa(`konsol bersih + sidebar ${path}`, konsol.length === 0 && /bg-secondary/.test(tombol) === aktif && submenu === aktif && (aktif ? !/text-gray-600/.test(label) : /text-gray-600/.test(label)),
      `galat/peringatan=${konsol.length} tersorot=${/bg-secondary/.test(tombol)} submenu terbuka=${submenu}${konsol.length ? ' ' + konsol[0] : ''}`);
  }
  konsol.length = 0;
  await page.goto(BASE + '/admin/help-center/articles', { waitUntil: 'networkidle' });
  await page.locator('button:has-text("Settings")').first().click(); await page.waitForTimeout(200);
  await page.locator('button:has-text("Settings")').first().click(); await page.waitForTimeout(200);
  periksa('klik Settings dua kali: tanpa galat', konsol.length === 0, `galat=${konsol.length}`);

  // ---- 2. Kurikulum
  konsol.length = 0;
  await page.goto(BASE + '/admin/courses/1/curriculum', { waitUntil: 'networkidle' });
  const kartu = page.locator('[wire\\:key^="module-"]');
  const lencana = await page.locator('[data-modul-dipakai]').allInnerTexts();
  periksa('lencana hanya untuk modul berisi soal aktif', JSON.stringify(lencana.map(bersih)) === JSON.stringify(['Dipakai 2 soal Post-Test', 'Dipakai 4 soal Post-Test', 'Dipakai 5 soal Post-Test']), JSON.stringify(lencana.map(bersih)));
  periksa('UK 3 (semua soal arsip) tanpa lencana', await kartu.filter({ hasText: 'UK 3 Contoh' }).first().locator('[data-modul-dipakai]').count() === 0);

  // modul dipakai (UK 6, urutan bawah): klik hapus -> toast fixed terlihat tanpa scroll, tanpa permintaan server
  const uk6 = kartu.filter({ hasText: 'UK 6 Contoh' }).first();
  await uk6.scrollIntoViewIfNeeded();
  const sebelum = permintaanLivewire;
  await uk6.locator('button[title="Hapus Modul"]').click(); await page.waitForTimeout(500);
  const tolak = page.locator('[data-toast][data-toast-type="error"]').last();
  periksa('UK 6: toast penolakan terlihat di viewport tanpa scroll', await tolak.isVisible() && await diViewport(tolak) && (await page.locator('[data-toast-host]').evaluate(e => getComputedStyle(e).position)) === 'fixed',
    bersih(await tolak.innerText()));
  periksa('UK 6: tautan ke Post-Test + tanpa permintaan ke server + modul tetap', (await tolak.locator('a').getAttribute('href')).endsWith('/admin/courses/1/post-test') && permintaanLivewire === sebelum && await kartu.filter({ hasText: 'UK 6 Contoh' }).count() === 1);
  // dipaksa lewat $wire (klien jahat): server tetap menolak
  const idUk6 = await uk6.evaluate(el => el.getAttribute('wire:key').replace('module-', ''));
  await page.evaluate(id => { const el = document.querySelector('[wire\\:key^="module-"]').closest('[wire\\:id]'); window.Livewire.find(el.getAttribute('wire:id')).call('deleteModule', Number(id)); }, idUk6);
  await page.waitForTimeout(900);
  const tolakServer = page.locator('[data-toast][data-toast-type="error"]').last();
  periksa('dipaksa lewat $wire: server menolak dengan toast + tautan', /dipakai 5 soal Bank Soal Post-Test dan tidak bisa dihapus/.test(await tolakServer.innerText()) && await tolakServer.locator('a').count() === 1 && await kartu.filter({ hasText: 'UK 6 Contoh' }).count() === 1);

  // klik berulang pada tombol hapus yang diblokir: pesan sama tidak ditumpuk (dulu menutupi tombol di kartu), paling banyak 3 toast
  for (let i = 0; i < 6; i++) await uk6.locator('button[title="Hapus Modul"]').dispatchEvent('click');
  await page.waitForTimeout(300);
  periksa('klik berulang tombol hapus yang diblokir: satu toast, tidak menumpuk',
    await page.locator('[data-toast]', { hasText: 'UK 6 Contoh' }).count() === 1 && await page.locator('[data-toast]').count() <= 3,
    `toast UK 6=${await page.locator('[data-toast]', { hasText: 'UK 6 Contoh' }).count()} total=${await page.locator('[data-toast]').count()}`);

  // judul panjang tanpa spasi: pesan dibungkus, tautan dan tombol tutup tetap di dalam layar
  await page.evaluate(() => window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: 'Modul "Panjang' + 'A'.repeat(180) + '" dipakai 1 soal.', url: '/admin/courses/1/post-test', urlLabel: 'Buka Post-Test' } })));
  await page.waitForTimeout(200);
  const panjang = page.locator('[data-toast]').last();
  const ukuranPanjang = await panjang.evaluate(e => ({ lebar: e.scrollWidth <= e.clientWidth + 1, tautan: e.querySelector('a').getBoundingClientRect().right <= innerWidth, tutup: e.querySelector('button').getBoundingClientRect().right <= innerWidth }));
  periksa('toast berjudul panjang tanpa spasi: tidak meluap, tautan dan tombol tutup terlihat', ukuranPanjang.lebar && ukuranPanjang.tautan && ukuranPanjang.tutup, JSON.stringify(ukuranPanjang));

  // layar ponsel: kotak toast utuh di dalam viewport (dulu terpotong 10 px di kiri pada 390 px)
  await page.setViewportSize({ width: 390, height: 844 });
  await page.evaluate(() => window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: 'Pesan di layar ponsel yang cukup panjang untuk membungkus lebih dari satu baris di kotak notifikasi.', url: '/admin/courses/1/post-test', urlLabel: 'Buka Post-Test' } })));
  await page.waitForTimeout(200);
  const ponsel = await page.locator('[data-toast]').last().evaluate(e => { const r = e.getBoundingClientRect(); return { kiri: Math.round(r.left), kanan: Math.round(r.right), lebarLayar: innerWidth }; });
  periksa('toast di layar 390 px: tidak terpotong di tepi mana pun', ponsel.kiri >= 0 && ponsel.kanan <= ponsel.lebarLayar, JSON.stringify(ponsel));
  await page.setViewportSize({ width: 1366, height: 768 });

  // modul tanpa soal di urutan bawah (UK 8): batal = tidak ada permintaan; terima = terhapus + toast terlihat
  const uk8 = kartu.filter({ hasText: 'UK 8 Contoh' }).first();
  await uk8.scrollIntoViewIfNeeded();
  let pesan = null; page.once('dialog', d => { pesan = d.message(); d.dismiss(); });
  let b = permintaanLivewire;
  await uk8.locator('button[title="Hapus Modul"]').click(); await page.waitForTimeout(600);
  periksa('UK 8: dialog wire:confirm, BATAL = 0 permintaan dan modul tetap', /Hapus modul "UK 8 Contoh" beserta 3 pelajarannya\?/.test(pesan || '') && permintaanLivewire === b && await kartu.filter({ hasText: 'UK 8 Contoh' }).count() === 1, JSON.stringify(pesan));
  page.once('dialog', d => d.accept());
  await uk8.locator('button[title="Hapus Modul"]').click(); await page.waitForTimeout(1000);
  const sukses = page.locator('[data-toast][data-toast-type="success"]').last();
  periksa('UK 8: diterima = terhapus + toast sukses terlihat di viewport', await kartu.filter({ hasText: 'UK 8 Contoh' }).count() === 0 && await diViewport(sukses), bersih(await sukses.innerText()));

  // modul yang semua soalnya arsip (UK 3): dialog menyebut soal arsip; terhapus; soal arsip tetap ada
  const uk3 = kartu.filter({ hasText: 'UK 3 Contoh' }).first();
  await uk3.scrollIntoViewIfNeeded();
  pesan = null; page.once('dialog', d => { pesan = d.message(); d.accept(); });
  await uk3.locator('button[title="Hapus Modul"]').click(); await page.waitForTimeout(1000);
  periksa('UK 3 (semua arsip): dialog menyebut soal arsip, modul terhapus', /3 soal arsip dari UK ini tetap tersimpan untuk riwayat nilai\./.test(pesan || '') && await kartu.filter({ hasText: 'UK 3 Contoh' }).count() === 0, bersih(await page.locator('[data-toast][data-toast-type="success"]').last().innerText()));

  // hapus pelajaran: batal lalu terima
  const pelajaran = page.locator('[data-lesson-id]').first();
  await pelajaran.hover();
  const jumlah = await page.locator('[data-lesson-id]').count();
  pesan = null; page.once('dialog', d => { pesan = d.message(); d.dismiss(); });
  b = permintaanLivewire;
  await pelajaran.locator('button[title="Delete Lesson"]').click(); await page.waitForTimeout(600);
  periksa('pelajaran: dialog wire:confirm, BATAL = tidak menghapus', /^Hapus pelajaran ini\? "Pelajaran 1\.1" akan dihapus\.$/.test(pesan || '') && permintaanLivewire === b && await page.locator('[data-lesson-id]').count() === jumlah, JSON.stringify(pesan));
  page.once('dialog', d => d.accept());
  await pelajaran.locator('button[title="Delete Lesson"]').click(); await page.waitForTimeout(1000);
  periksa('pelajaran: diterima = terhapus + toast', await page.locator('[data-lesson-id]').count() === jumlah - 1 && /dihapus/.test(await page.locator('[data-toast]').last().innerText()));
  periksa('kurikulum: konsol bersih sepanjang pengujian', konsol.length === 0, `galat/peringatan=${konsol.length}${konsol.length ? ' ' + konsol[0] : ''}`);

  // ---- 3. Halaman Post-Test
  konsol.length = 0;
  await page.goto(BASE + '/admin/courses/1/post-test', { waitUntil: 'networkidle' });
  periksa('Post-Test: filter, kotak centang, tombol Arsipkan', await page.locator('[data-filter-aktif]').count() === 1 && await page.locator('input[type=checkbox][wire\\:model="selectedQuestionIds"]').count() > 0 && await page.locator('button:text-is("Arsipkan")').count() > 0);
  periksa('Post-Test: kotak "UK tujuan" menampilkan placeholder (nilai kosong), bukan UK pertama', await page.locator('select[aria-label="UK tujuan"]').evaluate(e => e.value === '' && /Pilih UK tujuan/.test(e.options[e.selectedIndex].text)));
  const terkunci = page.locator('[wire\\:key^="q-"]', { hasText: 'Terkunci' }).first();
  periksa('soal terkunci: tanpa tombol Hapus, ada Arsipkan', await terkunci.locator('button:text-is("Hapus")').count() === 0 && await terkunci.locator('button:text-is("Arsipkan")').count() === 1);
  await terkunci.scrollIntoViewIfNeeded();
  pesan = null; page.once('dialog', d => { pesan = d.message(); d.dismiss(); });
  b = permintaanLivewire;
  await terkunci.locator('button:text-is("Arsipkan")').click(); await page.waitForTimeout(500);
  periksa('Arsipkan: dialog wire:confirm, BATAL = 0 permintaan', /^Arsipkan soal ini\?/.test(pesan || '') && permintaanLivewire === b, JSON.stringify(pesan));
  page.once('dialog', d => d.accept());
  await terkunci.locator('button:text-is("Arsipkan")').click(); await page.waitForTimeout(1200);
  const tArsip = page.locator('[data-toast]').last();
  periksa('Arsipkan diterima: toast terlihat di viewport', /1 soal diarsipkan/.test(await tArsip.innerText()) && await diViewport(tArsip), bersih(await tArsip.innerText()));
  periksa('hitungan "N soal aktif, M arsip" diperbarui', /soal aktif, \d+ arsip/.test(await page.locator('[data-hitungan-soal]').innerText()), bersih(await page.locator('[data-hitungan-soal]').innerText()));
  const kotak = page.locator('input[type=checkbox][wire\\:model="selectedQuestionIds"]');
  await kotak.nth(0).check(); await kotak.nth(1).check();
  pesan = null; page.once('dialog', d => { pesan = d.message(); d.accept(); });
  await page.locator('[data-arsipkan-terpilih]').click(); await page.waitForTimeout(1200);
  periksa('arsip massal: dialog + toast', /Arsipkan soal yang dipilih\?/.test(pesan || '') && /2 soal diarsipkan/.test(await page.locator('[data-toast]').last().innerText()), bersih(await page.locator('[data-toast]').last().innerText()));
  await page.locator('[data-filter-arsip]').click(); await page.waitForTimeout(800);
  const arsip = await page.locator('[data-soal-arsip]').count();
  periksa('tab Arsip: kartu ditandai, ada Pulihkan, tanpa Edit', arsip >= 3 && await page.locator('[data-soal-arsip] button:text-is("Pulihkan")').count() === arsip && await page.locator('[data-soal-arsip] button:text-is("Edit")').count() === 0, `kartu arsip=${arsip}`);
  await kotak.first().check();
  page.once('dialog', d => d.accept());
  await page.locator('[data-pulihkan-terpilih]').click(); await page.waitForTimeout(1200);
  periksa('Pulihkan terpilih: toast + arsip berkurang', /dipulihkan/.test(await page.locator('[data-toast]').last().innerText()) && await page.locator('[data-soal-arsip]').count() === arsip - 1, bersih(await page.locator('[data-toast]').last().innerText()));
  periksa('tab Arsip: kotak "UK tujuan" menampilkan placeholder, bukan UK pertama', await page.locator('select[aria-label="UK tujuan"]').evaluate(e => e.value === '' && /UK tujuan \(untuk soal/.test(e.options[e.selectedIndex].text)));
  periksa('tab Arsip: tanggal arsip berbahasa Indonesia', /Arsip · \d{2} (Jan|Feb|Mar|Apr|Mei|Jun|Jul|Agt|Sep|Okt|Nov|Des) \d{4}/.test(await page.locator('[data-soal-arsip]').first().innerText()));
  // soal arsip yatim (UK 3 sudah dihapus di atas): memulihkannya WAJIB memilih UK tujuan, kalau tidak ia menjadi soal liar yang ikut di semua percobaan
  const yatim = page.locator('[data-soal-arsip]', { hasText: 'Soal UK3 nomor 1' }).first();
  periksa('arsip yatim tampil di grup "Tanpa UK"', await yatim.count() === 1 && /Tanpa UK/.test(await page.locator('h4:has-text("Tanpa UK")').first().innerText()));
  page.once('dialog', d => d.accept());
  await yatim.locator('button:text-is("Pulihkan")').click(); await page.waitForTimeout(1000);
  const tolakPulih = page.locator('[data-toast][data-toast-type="error"]').last();
  periksa('pulihkan soal yatim tanpa UK tujuan: ditolak dengan toast', /UK tujuan/.test(await tolakPulih.innerText()) && await diViewport(tolakPulih) && await page.locator('[data-soal-arsip]', { hasText: 'Soal UK3 nomor 1' }).count() === 1, bersih(await tolakPulih.innerText()));
  await page.selectOption('select[aria-label="UK tujuan"]', { label: 'UK 1 Contoh' });
  await page.waitForTimeout(300);
  page.once('dialog', d => d.accept());
  await yatim.locator('button:text-is("Pulihkan")').click(); await page.waitForTimeout(1000);
  periksa('pulihkan soal yatim dengan UK tujuan: dipulihkan', await page.locator('[data-soal-arsip]', { hasText: 'Soal UK3 nomor 1' }).count() === 0, bersih(await page.locator('[data-toast]').last().innerText()));
  await page.locator('[data-filter-aktif]').click(); await page.waitForTimeout(800);
  periksa('soal itu kini aktif di bawah UK 1 (bukan "belum dipetakan")', await page.locator('h4:has-text("UK 1 Contoh")').count() === 1 && await page.locator('p:has-text("Soal UK3 nomor 1")').count() === 1 && await page.locator('h4:has-text("Belum dipetakan")').count() === 0);
  periksa('Post-Test: konsol bersih', konsol.length === 0, `galat/peringatan=${konsol.length}${konsol.length ? ' ' + konsol[0] : ''}`);

  await browser.close();
  console.log(`\nRINGKASAN: ${cek.filter(Boolean).length} dari ${cek.length} pemeriksaan lulus`);
  process.exit(cek.every(Boolean) ? 0 : 1);
})().catch(e => { console.error('GAGAL', e.message.slice(0, 600)); process.exit(1); });
