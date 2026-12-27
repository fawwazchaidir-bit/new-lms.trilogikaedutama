#!/usr/bin/env node
// Harness L-16b bagian B: materi teks dan tugas (harian dan Tugas Akhir) di HP (Chromium + Playwright, emulasi sentuh). Lihat README.md.
// HANYA untuk server lokal dengan database uji (APP_ENV=local). Kata sandi uji dibaca dari SANDI_UJI; tidak ada kata sandi di berkas ini.
//
//   node docs/paket-e/harness-l16b/e2e.cjs <BASE_URL> --urls /tmp/l16b-urls.json --uploads /tmp/l16b-uploads --app <direktori-aplikasi>
//        [--suite teks,tugas,akhir,instruktur,desktop,shots] [--sizes 320x568,360x640] [--adegan tugas,akhir] [--out <direktori>] [--verbose]
//
// Suite:
//   teks        320x568, 360x640, 390x844, 640x360: halaman TIDAK bergeser ke samping (scrollWidth dokumen = lebar layar), pembungkus luar tidak
//               menggulir, tabel menggulir DI DALAM div.tabel-gulir (dapat difokus dan berlabel, geser jari menggulirkannya tanpa menggeser halaman),
//               tautan dan kata panjang tidak melebihi lebar, blok kode dapat difokus, contoh kode "<table>" tidak dibungkus, gambar <= lebar,
//               prose 16 px/28 px. 1440x900, 1280x800, 1024x768: pembungkus display: contents, tanpa tabindex, prose 18 px/32 px.
//   struktur    kursus kedua `kursus-uji-l16b-struktur`: tabel di samping h2/h3/h4/hr, tabel pertama/terakhir artikel (margin desktop = seperti sebelum ada
//               pembungkus) dan tabel di dalam blockquote/butir daftar di HP (sel tidak mewarisi overflow-wrap: anywhere; tabel menggulir, tidak menyusut)
//   tugas       tugas harian di HP: zona unggah >= 48 px dan terbuka lewat sentuhan, accept memuat foto JPG/PNG dan tanpa capture, teks bantu persis,
//               pratinjau foto + nama + ukuran, pemeriksaan DI BROWSER (11 MB, 10 MB + 1 byte, HEIC, SVG/GIF/HTML/PHP ditolak tanpa permintaan
//               unggah; 10 MB pas lolos), bilah kemajuan nyata (jaringan dibatasi), Batalkan, berkas menyamar lolos browser tetapi ditolak server,
//               JPG dan PNG tersimpan di disk privat, unggah ulang, tugas dinilai terkunci, target sentuh 44 px
//   akhir       Tugas Akhir memakai komponen yang sama: 11 MB ditolak di browser, JPG dengan pratinjau, seret-lepas SVG ditolak, PDF 4 MB terkirim,
//               PowerPoint tetap diterima (aturan servernya tidak berubah)
//   instruktur  instruktur pemilik kursus mengunduh foto dengan nama aslinya; instruktur lain ditolak; admin dapat mengunduh
//   desktop     1440x900, 1280x800, 1024x768: struktur halaman tugas dan Tugas Akhir tidak berubah (zona, tombol, tanpa kartu saat idle)
//   bukti       tangkapan layar JPEG kecil (390x844 dan 1440x900) untuk dokumen dan PR: --awalan sebelum|sesudah -> <out>/bukti/<awalan>-<adegan>.jpg
//   shots       tangkapan layar desktop (teks, teks_struktur, tugas, tugas_dipilih, tugas_foto_dipilih, tugas_pending, tugas_pending_form, tugas_graded, akhir,
//               akhir_form, akhir_dipilih, akhir_pending, akhir_graded)
//               ke <out>/desktop/<ukuran>/<adegan>.png untuk dibandingkan SEBELUM vs SESUDAH dengan ../harness-l16c/pixdiff.py (nol piksel beda
//               dituntut, kecuali teks bantu unggah baru pada tugas kosong dan pada akordeon unggah ulang)
//
// Adegan yang mengubah data didahului dan diakhiri `php seed-l16b.php <app>` (lingkungan DB dan SANDI_UJI diwarisi dari pemanggil), yang
// mengembalikan peserta uji ke keadaan awal. Butuh juga klien `mysql` untuk membaca hasil (DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD, DB_DATABASE).
// Angka diukur dan dicetak, bukan hanya lulus/gagal. Kode keluar 1 bila ada pemeriksaan gagal.
'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync, spawnSync } = require('child_process');
const L = require('../harness-l16a/lib.cjs');

const SEMUA_SUITE = ['teks', 'struktur', 'tugas', 'akhir', 'instruktur', 'desktop'];
const UKURAN_HP = ['320x568', '360x640', '390x844', '640x360'];
const UKURAN_DESKTOP = ['1440x900', '1280x800', '1024x768'];
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

const opt = L.parseArgs();
const BASE = String(opt._[0] || '').replace(/\/$/, '');
if (!BASE) {
  console.error('Pakai: node e2e.cjs <BASE_URL> --urls <urls.json> --uploads <direktori> --app <direktori-aplikasi> [--suite ...] [--sizes ...] [--out <dir>] [--verbose]');
  process.exit(2);
}
const URLS_BERKAS = String(opt.urls || path.join(os.tmpdir(), 'l16b-urls.json'));
const HALAMAN = L.muatHalaman(URLS_BERKAS);
const META = JSON.parse(fs.readFileSync(URLS_BERKAS, 'utf8'));
const UP = path.resolve(String(opt.uploads || path.join(os.tmpdir(), 'l16b-uploads')));
const APP = opt.app ? path.resolve(String(opt.app)) : null;
const OUT = path.resolve(String(opt.out || path.join(os.tmpdir(), 'l16b-bukti-b')));
fs.mkdirSync(OUT, { recursive: true });
const SUITE = opt.suite ? String(opt.suite).split(',') : SEMUA_SUITE;
const UKURAN_DIPILIH = opt.sizes ? String(opt.sizes).split(',') : null;
const PEMILIK = META.akun.owner;
const LAIN = META.akun.other;
const ADMIN = process.env.L16B_ADMIN || 'superadmin@trilogika.id';

// ------------------------------------------------------------------------------------------------ pelapor
const hasil = [];
let gagal = 0;
function cek(suite, nama, lulus, info = '') {
  hasil.push({ suite, nama, lulus: !!lulus, info: String(info) });
  if (!lulus) gagal++;
  if (!lulus || opt.verbose) console.log(`${lulus ? 'LULUS' : 'GAGAL'} [${suite}] ${nama}${info ? '  | ' + info : ''}`);
}

// ------------------------------------------------------------------------------------------------ data (mysql CLI) dan berkas
function sql(q) {
  const env = process.env;
  const args = ['-N', '-B', `-h${env.DB_HOST || '127.0.0.1'}`, `-P${env.DB_PORT || '3306'}`, `-u${env.DB_USERNAME || 'lms'}`, env.DB_DATABASE || ''];
  const r = spawnSync('mysql', args, { input: q, encoding: 'utf8', env: { ...env, MYSQL_PWD: env.DB_PASSWORD || '' } });
  if (r.status !== 0) throw new Error(`mysql gagal: ${(r.stderr || '').slice(0, 200)}`);
  return r.stdout.trim();
}
const idPeserta = (kunci) => sql(`select id from users where email='uji-b16-${kunci}@trilogika.id'`);
const barisHarian = (kunci) => sql(`select concat_ws('|', file_path, file_name, file_type, file_size, status) from lesson_task_submissions where user_id=${idPeserta(kunci)}`);
const jumlahHarian = (kunci) => Number(sql(`select count(*) from lesson_task_submissions where user_id=${idPeserta(kunci)}`));
const barisAkhir = (kunci) => sql(`select concat_ws('|', file_path, file_name, file_type, file_size, status) from submissions where user_id=${idPeserta(kunci)}`);
const jumlahAkhir = (kunci) => Number(sql(`select count(*) from submissions where user_id=${idPeserta(kunci)}`));
const rootPrivat = () => path.join(process.env.LARAVEL_STORAGE_PATH || (APP ? path.join(APP, 'storage') : os.tmpdir()), 'app', 'private');
const adaDiPrivat = (jalur) => fs.existsSync(path.join(rootPrivat(), jalur));
const adaDiPublik = (jalur) => fs.existsSync(path.join(path.dirname(rootPrivat()), 'public', jalur));
const berkasUji = (nama) => path.join(UP, nama);

/** Kembalikan peserta uji ke keadaan awal (jalankan ulang seed-l16b.php; mewarisi lingkungan DB dan SANDI_UJI). */
function aturUlang() {
  if (!APP) throw new Error('--app (direktori aplikasi) wajib untuk suite yang mengubah data.');
  const r = spawnSync('php', [path.join(__dirname, 'seed-l16b.php'), APP, `--urls=${URLS_BERKAS}`], { encoding: 'utf8', env: process.env });
  if (r.status !== 0) throw new Error(`seed ulang gagal: ${(r.stderr || r.stdout).slice(0, 300)}`);
}

// ------------------------------------------------------------------------------------------------ pembantu halaman
async function buka(browser, kunci, kunciUkuran, ekstra = {}) {
  const def = HALAMAN[kunci];
  if (!def) throw new Error(`halaman tak dikenal: ${kunci}`);
  const ctx = await L.konteksPengguna(browser, BASE, kunciUkuran, def.siapa, ekstra);
  const page = await ctx.newPage();
  const galat = [];
  const permintaanUnggah = [];
  page.on('pageerror', (e) => galat.push(String(e.message).slice(0, 160)));
  page.on('console', (m) => { if (m.type() === 'error') galat.push(`console: ${m.text().slice(0, 160)}`); });
  page.on('request', (r) => { if (/livewire.*upload-file/.test(r.url())) permintaanUnggah.push(r.url()); });
  await page.goto(BASE + def.path, { waitUntil: 'load', timeout: 30000 });
  if (page.url().includes('/login')) throw new Error(`Diarahkan ke /login untuk ${def.siapa}: sesi tersimpan kedaluwarsa atau SANDI_UJI salah (hapus ${L.STATE_DIR}).`);
  await L.tunggu(page);
  return { ctx, page, galat, permintaanUnggah, def };
}

/** Catat event unggah Livewire di halaman (start, progress, finish, error, cancel) dan nilai kemajuan yang tampil di bilah. */
const pasangPencatat = (page) => page.evaluate(() => {
  window.__ev = [];
  window.__pr = [];
  ['start', 'progress', 'finish', 'error', 'cancel'].forEach((n) => document.addEventListener('livewire-upload-' + n, () => window.__ev.push(n)));
  new MutationObserver(() => {
    const bar = document.querySelector('[role=progressbar]');
    if (bar && bar.offsetParent) window.__pr.push(Number(bar.getAttribute('aria-valuenow')));
  }).observe(document.body, { attributes: true, subtree: true, attributeFilter: ['aria-valuenow'] });
});

/** Keadaan kartu berkas komponen unggah (yang tampak di layar). */
const kartu = (page) => page.evaluate(() => {
  const w = document.querySelector('[data-unggah-berkas]');
  const tampak = (e) => !!e && e.offsetParent !== null;
  const img = w.querySelector('img');
  const bilah = w.querySelector('[role=progressbar]');
  const batal = [...w.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Batalkan');
  const input = w.querySelector('input[type=file]');
  const form = w.closest('form');
  const kirim = form && form.querySelector('button[type=submit]');
  return {
    nama: (w.querySelector('p.truncate') || {}).textContent || '',
    info: [...(w.querySelector(':scope > div.mt-3') || document.createElement('div')).querySelectorAll('p.text-xs')].filter(tampak).map((x) => x.innerText.replace(/\s+/g, ' ').trim()).join(' / '),
    kartuTampak: tampak(w.querySelector('.rounded-xl.border')),
    pratinjau: img && tampak(img) ? { nw: img.naturalWidth, nh: img.naturalHeight, w: Math.round(img.getBoundingClientRect().width) } : null,
    galat: [...w.querySelectorAll('p[role=alert]')].filter(tampak).map((x) => x.innerText.trim()),
    bilahTampak: tampak(bilah), batalTampak: tampak(batal), batalTinggi: batal ? Math.round(batal.getBoundingClientRect().height) : 0,
    nilai: bilah ? Number(bilah.getAttribute('aria-valuenow')) : null,
    kirimNonaktif: kirim ? kirim.disabled : null,
    nilaiInput: input.value, jumlahBerkas: input.files.length,
    ev: (window.__ev || []).join(','),
  };
});

/** Pilih berkas lewat input lalu tunggu event selesai/ditolak. */
async function pilih(page, selektor, berkas, tunggu = 1200) {
  await page.setInputFiles(selektor, berkas);
  await dormir(tunggu);
}
const galatServer = (page) => page.evaluate(() => [...document.querySelectorAll('p.text-red-500')].filter((x) => x.offsetParent !== null).map((x) => x.textContent.trim()));
const SEL_HARIAN = 'input[type=file][wire\\:model="taskFile"]';
const SEL_KIRIM_HARIAN = 'form[wire\\:submit\\.prevent="submitTask"] button[type=submit]';

/** Sentuhan nyata lewat CDP (Input.dispatchTouchEvent): pointerType 'touch'. Koordinat = piksel CSS. */
async function sentuhan(ctx, page) {
  const cdp = await ctx.newCDPSession(page);
  const kirim = (type, titik) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: titik });
  const t = (x, y) => ({ x: Math.round(x * 100) / 100, y: Math.round(y * 100) / 100, id: 0, radiusX: 2, radiusY: 2, force: 0.5 });
  return {
    cdp,
    async geser(x1, y1, x2, y2, langkah = 8, ms = 160) {
      await kirim('touchStart', [t(x1, y1)]);
      for (let i = 1; i <= langkah; i++) { await dormir(ms / langkah); await kirim('touchMove', [t(x1 + (x2 - x1) * i / langkah, y1 + (y2 - y1) * i / langkah)]); }
      await kirim('touchEnd', []);
    },
  };
}

// ------------------------------------------------------------------------------------------------ SUITE teks
async function suiteTeks(browser) {
  const ukuran = UKURAN_DIPILIH ? UKURAN_DIPILIH.filter((u) => UKURAN_HP.includes(u)) : UKURAN_HP;
  for (const u of ukuran) {
    const { ctx, page, galat } = await buka(browser, 'teks', u);
    const T = (n) => `[teks ${u}] ${n}`;
    await dormir(400);
    const m = await page.evaluate(() => {
      const W = innerWidth;
      const art = document.querySelector('article.materi-teks');
      const luar = art.closest('[aria-label^="Isi materi"]');
      const kotak = (e) => e.getBoundingClientRect();
      const kanan = [];
      for (const e of art.querySelectorAll('*')) {
        if (e.closest('.tabel-gulir') || e.closest('pre')) continue;
        const r = kotak(e);
        if (r.width > 0 && r.right > W + 1) kanan.push(`${e.tagName.toLowerCase()}:${Math.round(r.right)}`);
      }
      const paragrafUrl = [...art.querySelectorAll('p')].filter((p) => /Tautan polos|Kata panjang/.test(p.textContent));
      const kodeTag = [...art.querySelectorAll('pre')].find((p) => /&lt;|<table>/.test(p.textContent) && p.textContent.includes('<table>'));
      return {
        W, docW: document.documentElement.scrollWidth, bodyW: document.body.scrollWidth,
        luar: luar ? { sw: luar.scrollWidth, cw: luar.clientWidth, ti: luar.getAttribute('tabindex') } : null,
        fs: getComputedStyle(art).fontSize, lh: getComputedStyle(art).lineHeight, kelas: art.className.split(/\s+/).filter((c) => /^(prose|lg:prose|materi)/.test(c)),
        nTable: art.querySelectorAll('table').length,
        tabel: [...art.querySelectorAll('.tabel-gulir')].map((w) => ({
          sw: w.scrollWidth, cw: w.clientWidth, ov: getComputedStyle(w).overflowX, disp: getComputedStyle(w).display, ti: w.getAttribute('tabindex'), role: w.getAttribute('role'),
          label: w.getAttribute('aria-label'), tw: Math.round(w.querySelector('table').getBoundingClientRect().width), kanan: Math.round(kotak(w).right),
        })),
        pre: [...art.querySelectorAll('pre')].map((p) => ({ sw: p.scrollWidth, cw: p.clientWidth, ti: p.getAttribute('tabindex'), role: p.getAttribute('role'), kanan: Math.round(kotak(p).right), dibungkus: !!p.closest('.tabel-gulir'), teksTag: p.textContent.includes('<table>') })),
        kodeTagDibungkus: kodeTag ? !!kodeTag.closest('.tabel-gulir') : null,
        tautan: [...art.querySelectorAll('a')].map((a) => ({ sw: a.scrollWidth, cw: a.clientWidth, kanan: Math.round(kotak(a).right), ow: getComputedStyle(a).overflowWrap })),
        paragraf: paragrafUrl.map((p) => ({ sw: p.scrollWidth, cw: p.clientWidth, ow: getComputedStyle(p).overflowWrap })),
        gambar: [...art.querySelectorAll('img')].map((i) => ({ w: Math.round(kotak(i).width), kanan: Math.round(kotak(i).right) })),
        iframe: art.querySelectorAll('iframe').length, melewatiKanan: kanan,
        sel: [...art.querySelectorAll('td')].map((td) => getComputedStyle(td).overflowWrap).filter((v, i, a) => a.indexOf(v) === i),
        bar: !!document.querySelector('[data-bar-pelajaran]'),
      };
    });
    cek('teks', T('halaman tidak bergeser ke samping: scrollWidth dokumen = lebar layar'), m.docW <= m.W && m.bodyW <= m.W, `doc=${m.docW} body=${m.bodyW} layar=${m.W}`);
    await page.evaluate(() => window.scrollTo({ left: 300, top: 0, behavior: 'instant' }));
    cek('teks', T('halaman tidak dapat digeser ke samping (scrollX tetap 0)'), (await page.evaluate(() => Math.round(window.scrollX))) === 0);
    cek('teks', T('pembungkus luar L-16a tidak menggulir (isi lebar sudah ditangani di dalam artikel)'), m.luar && m.luar.sw <= m.luar.cw, JSON.stringify(m.luar));
    cek('teks', T('prose 16 px / 28 px di HP (bukan prose-lg 18 px)'), m.fs === '16px' && m.lh === '28px', `${m.fs}/${m.lh} kelas=${m.kelas.join(',')}`);
    cek('teks', T('tiap <table> dibungkus tepat satu div.tabel-gulir'), m.nTable >= 1 && m.tabel.length === m.nTable, `tabel=${m.nTable} pembungkus=${m.tabel.length}`);
    const t0 = m.tabel[0] || {};
    cek('teks', T('tabel lebih lebar daripada wadahnya dan menggulir DI DALAM wadah (overflow-x: auto)'), t0.ov === 'auto' && t0.tw > t0.cw && t0.sw > t0.cw && t0.kanan <= m.W, JSON.stringify(t0));
    cek('teks', T('wadah tabel dapat difokus papan ketik, berperan region, dan berlabel'), t0.ti === '0' && t0.role === 'region' && /Tabel, dapat digulir ke samping/.test(t0.label || ''), `tabindex=${t0.ti} role=${t0.role} label=${t0.label}`);
    cek('teks', T('tautan panjang dipatahkan (overflow-wrap: anywhere) dan tidak melebihi lebarnya'), m.tautan.length >= 1 && m.tautan.every((a) => a.sw <= a.cw + 1 && a.kanan <= m.W + 1 && a.ow === 'anywhere'), JSON.stringify(m.tautan));
    cek('teks', T('tautan polos dan kata 140 huruf tanpa spasi tidak meluap'), m.paragraf.length === 2 && m.paragraf.every((p) => p.sw <= p.cw + 1 && p.ow === 'anywhere'), JSON.stringify(m.paragraf));
    cek('teks', T('sel tabel tidak memakai overflow-wrap: anywhere (tabel menggulir, bukan memotong kata)'), m.sel.every((v) => v === 'normal'), m.sel.join(','));
    const pre0 = m.pre.find((p) => !p.teksTag) || {};
    cek('teks', T('blok kode lebar menggulir sendiri, dapat difokus, dan tidak melebihi layar'), pre0.sw > pre0.cw && pre0.ti === '0' && pre0.role === 'region' && pre0.kanan <= m.W, JSON.stringify(pre0));
    cek('teks', T('contoh kode yang berisi teks "<table>" tidak dibungkus sebagai tabel'), m.kodeTagDibungkus === false && m.pre.every((p) => !p.dibungkus), `dibungkus=${m.kodeTagDibungkus}`);
    cek('teks', T('gambar 1600 px mengikuti lebar kolom'), m.gambar.length === 1 && m.gambar[0].kanan <= m.W && m.gambar[0].w < 1600, JSON.stringify(m.gambar));
    cek('teks', T('tidak ada elemen di luar wadah gulir yang melewati tepi kanan layar'), m.melewatiKanan.length === 0, m.melewatiKanan.join(' '));
    cek('teks', T('iframe tidak ada di keluaran (dibuang RichText) dan bar navigasi pelajaran tetap ada'), m.iframe === 0 && m.bar, `iframe=${m.iframe} bar=${m.bar}`);

    // Geser jari DI atas tabel menggulirkan tabel (bukan halaman) dan tidak menggeser halaman ke samping.
    const s = await sentuhan(ctx, page);
    await page.evaluate(() => { const w = document.querySelector('.tabel-gulir'); w.scrollIntoView({ block: 'start', behavior: 'instant' }); window.scrollBy({ top: -120, behavior: 'instant' }); w.scrollLeft = 0; });
    await dormir(250);
    // Titik sentuh = tengah bagian tabel yang benar-benar terlihat (di bawah header yang menempel, di atas bar bawah). Tabel setinggi ~1000 px di HP.
    const kotakTabel = await page.evaluate(() => {
      const r = document.querySelector('.tabel-gulir').getBoundingClientRect();
      const atas = Math.max(r.top, 60); const bawah = Math.min(r.bottom, innerHeight - 90);
      return { x: r.left + r.width / 2, y: (atas + bawah) / 2, dalam: document.elementFromPoint(r.left + r.width / 2, (atas + bawah) / 2).closest('.tabel-gulir') !== null };
    });
    cek('teks', T('titik sentuh berada di atas tabel (bukan tertutup bar atau header)'), kotakTabel.dalam, JSON.stringify(kotakTabel));
    await s.geser(kotakTabel.x + 100, kotakTabel.y, kotakTabel.x - 100, kotakTabel.y);
    await dormir(450);
    const sesudah = await page.evaluate(() => ({ sl: Math.round(document.querySelector('.tabel-gulir').scrollLeft), sx: Math.round(scrollX), doc: document.documentElement.scrollWidth, luar: document.querySelector('article.materi-teks').closest('[aria-label^="Isi materi"]').scrollLeft }));
    cek('teks', T('geser jari di atas tabel menggulirkan tabel; halaman dan pembungkus luar tidak bergeser'), sesudah.sl > 20 && sesudah.sx === 0 && sesudah.luar === 0 && sesudah.doc <= m.W, JSON.stringify(sesudah));
    // Fokus papan ketik masuk ke wadah.
    await page.evaluate(() => document.querySelector('.tabel-gulir').focus());
    cek('teks', T('wadah tabel menerima fokus'), await page.evaluate(() => document.activeElement === document.querySelector('.tabel-gulir')));
    const baru = L.galatBaru(galat);
    cek('teks', T('tanpa galat JS baru'), baru.length === 0, baru.join(' | '));
    await page.screenshot({ path: path.join(OUT, `teks-${u}.png`), fullPage: false });
    await ctx.close();
  }

  // Desktop: pembungkus tidak membentuk kotak, tanpa perhentian Tab baru, prose-lg 18 px.
  const desk = UKURAN_DIPILIH ? UKURAN_DIPILIH.filter((u) => UKURAN_DESKTOP.includes(u)) : UKURAN_DESKTOP;
  for (const u of desk) {
    const { ctx, page, galat } = await buka(browser, 'teks', u);
    const m = await page.evaluate(() => {
      const art = document.querySelector('article.materi-teks');
      const luar = art.closest('[aria-label^="Isi materi"], .max-w-3xl');
      return {
        fs: getComputedStyle(art).fontSize, lh: getComputedStyle(art).lineHeight,
        tabel: [...art.querySelectorAll('.tabel-gulir')].map((w) => ({ disp: getComputedStyle(w).display, ti: w.getAttribute('tabindex'), role: w.getAttribute('role'), label: w.getAttribute('aria-label') })),
        pre: [...art.querySelectorAll('pre')].map((p) => ({ ti: p.getAttribute('tabindex'), role: p.getAttribute('role') })),
        luarTi: luar ? luar.getAttribute('tabindex') : 'tidak-ada', docW: document.documentElement.scrollWidth, W: innerWidth,
      };
    });
    cek('teks', `[teks ${u}] desktop: prose-lg 18 px / 32 px seperti semula`, m.fs === '18px' && m.lh === '32px', `${m.fs}/${m.lh}`);
    cek('teks', `[teks ${u}] desktop: pembungkus tabel display: contents (tidak membentuk kotak)`, m.tabel.length >= 1 && m.tabel.every((t) => t.disp === 'contents'), JSON.stringify(m.tabel[0]));
    cek('teks', `[teks ${u}] desktop: tanpa tabindex/role/label (tidak ada perhentian Tab atau landmark baru)`, m.tabel.every((t) => t.ti === null && t.role === null && t.label === null) && m.pre.every((p) => p.ti === null && p.role === null) && m.luarTi === null, JSON.stringify({ t: m.tabel[0], p: m.pre[0], luar: m.luarTi }));
    const baru = L.galatBaru(galat);
    cek('teks', `[teks ${u}] desktop: tanpa galat JS baru`, baru.length === 0, baru.join(' | '));
    await ctx.close();
  }
}

/** Struktur di sekitar tabel (kursus kedua `kursus-uji-l16b-struktur`): margin desktop dan sel yang mewarisi overflow-wrap di HP. */
async function suiteStruktur(browser) {
  const desk = UKURAN_DIPILIH ? UKURAN_DIPILIH.filter((u) => UKURAN_DESKTOP.includes(u)) : UKURAN_DESKTOP;
  for (const u of desk) {
    const { ctx, page, galat } = await buka(browser, 'teks_struktur', u);
    const T = (n) => `[struktur ${u}] ${n}`;
    const m = await page.evaluate(() => {
      const art = document.querySelector('article.materi-teks');
      return [...art.querySelectorAll(':scope > .tabel-gulir')].map((w) => {
        const t = w.querySelector('table');
        const sblm = w.previousElementSibling;
        const cs = getComputedStyle(t);
        return {
          sebelum: sblm ? sblm.tagName.toLowerCase() : null, mt: cs.marginTop, mb: cs.marginBottom, disp: getComputedStyle(w).display,
          jarak: sblm ? Math.round((t.getBoundingClientRect().top - sblm.getBoundingClientRect().bottom) * 10) / 10 : null,
          mbSebelum: sblm ? parseFloat(getComputedStyle(sblm).marginBottom) : null,
          pertama: art.firstElementChild === w, terakhir: art.lastElementChild === w,
        };
      });
    });
    cek('struktur', T('semua tabel tingkat atas dibungkus .tabel-gulir display: contents (tidak membentuk kotak)'), m.length === 7 && m.every((x) => x.disp === 'contents'), `${m.length} tabel; ${[...new Set(m.map((x) => x.disp))].join(',')}`);
    const sesudahJudul = m.filter((x) => ['h2', 'h3', 'h4', 'hr'].includes(x.sebelum));
    cek('struktur', T('tabel sesudah h2/h3/h4/hr: margin-top 0 seperti sebelum pembungkus ada (aturan `h3 + *` typography), jarak = margin-bawah judul'),
      sesudahJudul.length === 4 && sesudahJudul.every((x) => x.mt === '0px' && Math.abs(x.jarak - x.mbSebelum) <= 1), JSON.stringify(sesudahJudul.map((x) => [x.sebelum, x.mt, x.jarak, x.mbSebelum])));
    const sesudahP = m.filter((x) => x.sebelum === 'p');
    cek('struktur', T('tabel sesudah paragraf tetap bermargin atas (> 0)'), sesudahP.length === 2 && sesudahP.every((x) => x.mt !== '0px'), JSON.stringify(sesudahP.map((x) => [x.mt, x.jarak])));
    const pertama = m.find((x) => x.pertama); const terakhir = m.find((x) => x.terakhir);
    cek('struktur', T('tabel anak pertama artikel: margin-atas 0; anak terakhir: margin-bawah 0 (aturan `> :first-child` dan `> :last-child`)'), pertama && pertama.mt === '0px' && terakhir && terakhir.mb === '0px', JSON.stringify({ pertama: pertama && pertama.mt, terakhir: terakhir && terakhir.mb }));
    const baru = L.galatBaru(galat);
    cek('struktur', T('tanpa galat JS baru'), baru.length === 0, baru.join(' | '));
    await page.screenshot({ path: path.join(OUT, `struktur-${u}.png`), fullPage: true });
    await ctx.close();
  }

  for (const u of ['320x568', '360x640']) {
    const { ctx, page, galat } = await buka(browser, 'teks_struktur', u);
    const T = (n) => `[struktur ${u}] ${n}`;
    const m = await page.evaluate(() => {
      const art = document.querySelector('article.materi-teks');
      const hasil = [];
      for (const dalam of art.querySelectorAll('blockquote, li')) {
        const w = dalam.querySelector('.tabel-gulir');
        if (!w) continue;
        const t = w.querySelector('table');
        const td = t.querySelector('td');
        hasil.push({ dalam: dalam.tagName.toLowerCase(), sw: w.scrollWidth, cw: w.clientWidth, tw: Math.round(t.getBoundingClientRect().width), tdW: Math.round(td.getBoundingClientRect().width), ow: getComputedStyle(td).overflowWrap, owLeluhur: getComputedStyle(dalam).overflowWrap });
      }
      return { hasil, docW: document.documentElement.scrollWidth, W: innerWidth };
    });
    cek('struktur', T('tabel 8 kolom di dalam blockquote dan butir daftar: sel TIDAK mewarisi overflow-wrap: anywhere (leluhur memakainya)'), m.hasil.length === 2 && m.hasil.every((x) => x.ow === 'normal' && x.owLeluhur === 'anywhere'), JSON.stringify(m.hasil));
    cek('struktur', T('...sehingga tabel tidak menyusut: lebih lebar daripada wadah, menggulir di dalamnya, dan sel tidak terpecah per huruf (>= 60 px)'), m.hasil.every((x) => x.tw > x.cw && x.sw > x.cw && x.tdW >= 60), JSON.stringify(m.hasil.map((x) => [x.dalam, x.tw, x.cw, x.tdW])));
    cek('struktur', T('halaman tidak bergeser ke samping'), m.docW <= m.W, `doc=${m.docW} layar=${m.W}`);
    const baru = L.galatBaru(galat);
    cek('struktur', T('tanpa galat JS baru'), baru.length === 0, baru.join(' | '));
    await ctx.close();
  }
}

// ------------------------------------------------------------------------------------------------ SUITE tugas
const ACCEPT_HARIAN = '.pdf,.doc,.docx,.xls,.xlsx,.zip,.rar,.jpg,.jpeg,.png,image/jpeg,image/png';
const TEKS_JENIS = 'PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG (maksimal 10 MB)';
const TEKS_HALAMAN = 'Lebih dari satu halaman? Gabungkan menjadi PDF atau ZIP.';

async function suiteTugas(browser) {
  const ukuran = UKURAN_DIPILIH ? UKURAN_DIPILIH.filter((u) => ['320x568', '360x640', '390x844'].includes(u)) : ['390x844', '360x640', '320x568'];
  aturUlang();

  // ---- struktur dan target sentuh di tiap ukuran HP
  for (const u of ukuran) {
    const T = (n) => `[tugas ${u}] ${n}`;
    const { ctx, page, galat } = await buka(browser, 'tugas', u);
    const m = await page.evaluate(() => {
      const input = document.querySelector('input[type=file][wire\\:model="taskFile"]');
      const zona = input.parentElement;
      const r = zona.getBoundingClientRect();
      const ri = input.getBoundingClientRect();
      const kirim = document.querySelector('form[wire\\:submit\\.prevent="submitTask"] button[type=submit]');
      return {
        accept: input.getAttribute('accept'), capture: input.hasAttribute('capture'), zonaTinggi: Math.round(r.height), zonaLebar: Math.round(r.width), inputTinggi: Math.round(ri.height), inputLebar: Math.round(ri.width),
        teks: [...zona.querySelectorAll('p')].map((p) => p.textContent.trim()), kirimTinggi: Math.round(kirim.getBoundingClientRect().height),
        docW: document.documentElement.scrollWidth, W: innerWidth, jumlahInput: document.querySelectorAll('input[type=file]').length,
        form: !!document.querySelector('form[wire\\:submit\\.prevent="submitTask"]'),
      };
    });
    cek('tugas', T('area unggah >= 48 px (input transparan seluas zona)'), m.zonaTinggi >= 48 && m.inputTinggi >= 48 && m.inputLebar >= 200, `zona ${m.zonaLebar}x${m.zonaTinggi}, input ${m.inputLebar}x${m.inputTinggi}`);
    cek('tugas', T('accept memuat foto JPG/PNG (ekstensi dan tipe MIME) dan TANPA capture'), m.accept === ACCEPT_HARIAN && m.capture === false, `accept=${m.accept} capture=${m.capture}`);
    cek('tugas', T('teks bantu persis dan batas 5 MB hilang'), m.teks.includes(TEKS_JENIS) && m.teks.includes(TEKS_HALAMAN) && !m.teks.some((x) => /5\s*MB/i.test(x)), m.teks.join(' / '));
    cek('tugas', T('tombol Kirim >= 44 px dan halaman tidak bergeser ke samping'), m.kirimTinggi >= 44 && m.docW <= m.W && m.jumlahInput === 1, `kirim=${m.kirimTinggi} doc=${m.docW}/${m.W}`);
    // Sentuhan pada zona membuka pemilih berkas (kamera/galeri bergantung peramban nyata: unverified).
    const posisi = await page.evaluate(() => { const r = document.querySelector('input[type=file][wire\\:model="taskFile"]').getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; });
    await page.evaluate((y) => window.scrollTo({ top: Math.max(0, y - innerHeight / 2), behavior: 'instant' }), posisi.y + (await page.evaluate(() => scrollY)));
    await dormir(250);
    const p2 = await page.evaluate(() => { const r = document.querySelector('input[type=file][wire\\:model="taskFile"]').getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; });
    const [pemilih] = await Promise.all([page.waitForEvent('filechooser', { timeout: 5000 }).catch(() => null), page.touchscreen.tap(p2.x, p2.y)]);
    cek('tugas', T('mengetuk zona membuka pemilih berkas'), !!pemilih, pemilih ? `multiple=${pemilih.isMultiple()}` : 'tidak ada filechooser');
    cek('tugas', T('pemilih hanya satu berkas (satu berkas per pengumpulan)'), pemilih ? pemilih.isMultiple() === false : false);
    const baru = L.galatBaru(galat);
    cek('tugas', T('tanpa galat JS baru'), baru.length === 0, baru.join(' | '));
    await ctx.close();
  }

  // ---- perilaku unggah di 390x844 (data berubah: reset sebelum dan sesudah)
  const U = '390x844';
  const T = (n) => `[tugas ${U}] ${n}`;
  aturUlang();
  let s = await buka(browser, 'tugas', U);
  let { ctx, page, galat, permintaanUnggah } = s;
  await pasangPencatat(page);
  await pilih(page, SEL_HARIAN, berkasUji('foto-kecil.jpg'), 1500);
  let k = await kartu(page);
  const ukuranFoto = fs.statSync(berkasUji('foto-kecil.jpg')).size;
  cek('tugas', T('JPG: kartu menampilkan nama dan ukuran, pratinjau foto (naturalWidth 1200), "siap dikirim", tombol Kirim aktif'),
    k.nama === 'foto-kecil.jpg' && /^129 KB/.test(k.info) && k.pratinjau && k.pratinjau.nw === 1200 && /siap dikirim/.test(k.info) && k.kirimNonaktif === false && permintaanUnggah.length >= 1, `${JSON.stringify(k)} (berkas ${ukuranFoto} B)`);
  cek('tugas', T('pratinjau foto tampil kecil (<= 96 px) dan tidak melebihi layar'), k.pratinjau && k.pratinjau.w <= 96 && k.pratinjau.w >= 32, JSON.stringify(k.pratinjau));
  await page.click(SEL_KIRIM_HARIAN);
  await dormir(2000);
  let b = barisHarian('tugas').split('|');
  cek('tugas', T('foto JPG tersimpan: lesson_submissions/<hash>.jpg, image/jpeg, nama asli, status pending'), /^lesson_submissions\/[A-Za-z0-9]+\.jpg$/.test(b[0]) && b[1] === 'foto-kecil.jpg' && b[2] === 'image/jpeg' && Number(b[3]) === ukuranFoto && b[4] === 'pending', b.join('|'));
  cek('tugas', T('berkas ada di disk privat (local) dan TIDAK di disk publik'), adaDiPrivat(b[0]) && !adaDiPublik(b[0]), b[0]);
  cek('tugas', T('halaman sesudah kirim memuat nama berkas dan "Menunggu Penilaian"'), await page.evaluate(() => /foto-kecil\.jpg/.test(document.body.innerText) && /Menunggu Penilaian/.test(document.body.innerText)));
  const unduh = await page.evaluate(() => { const t = [...document.querySelectorAll('button')].find((x) => x.textContent.trim() === 'Unduh Berkas'); const r = t.getBoundingClientRect(); return { w: Math.round(r.width), h: Math.round(r.height) }; });
  cek('tugas', T('"Unduh Berkas" menjadi target sentuh >= 44 px tinggi (dasar: 82 x 16)'), unduh.h >= 44 && unduh.w >= 44, JSON.stringify(unduh));
  const dl = await Promise.all([page.waitForEvent('download', { timeout: 15000 }).catch(() => null), page.locator('button', { hasText: /^Unduh Berkas$/ }).click()]);
  cek('tugas', T('peserta mengunduh fotonya kembali dengan nama aslinya'), !!dl[0] && dl[0].suggestedFilename() === 'foto-kecil.jpg', dl[0] ? dl[0].suggestedFilename() : 'tidak ada unduhan');
  let baru = L.galatBaru(galat);
  cek('tugas', T('tanpa galat JS baru (alur JPG)'), baru.length === 0, baru.join(' | '));
  await ctx.close();

  // PNG diterima dan tersimpan
  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat, permintaanUnggah } = s);
  await pasangPencatat(page);
  await pilih(page, SEL_HARIAN, berkasUji('foto.png'), 1300);
  k = await kartu(page);
  cek('tugas', T('PNG: pratinjau tampil dan siap dikirim'), k.nama === 'foto.png' && k.pratinjau && k.pratinjau.nw === 800 && /siap dikirim/.test(k.info), JSON.stringify(k));
  await page.click(SEL_KIRIM_HARIAN); await dormir(1800);
  b = barisHarian('tugas').split('|');
  cek('tugas', T('PNG tersimpan sebagai lesson_submissions/<hash>.png, image/png'), /^lesson_submissions\/[A-Za-z0-9]+\.png$/.test(b[0]) && b[2] === 'image/png' && b[1] === 'foto.png', b.join('|'));
  await ctx.close();

  // Batas ukuran dan jenis DI BROWSER
  const kasusTolak = [
    ['foto-11mb.jpg', /melebihi batas 10 MB/, 'foto 11 MB'],
    ['foto-10mb-lebih1.jpg', /10\.241 KB, melebihi batas 10 MB/, '10 MB + 1 byte (ukuran tampil dalam KB, bukan "10,0 MB, melebihi batas 10 MB")'],
    ['foto-13mb.jpg', /melebihi batas 10 MB/, 'foto 13 MB (di atas batas unggah sementara 12 MB)'],
    ['pdf-6mb.pdf', null, 'PDF 6 MB (aturan lama menolak; sekarang lolos)'],
    ['gambar.svg', /jenisnya tidak didukung/, 'SVG'],
    ['animasi.gif', /jenisnya tidak didukung/, 'GIF'],
    ['halaman.html', /jenisnya tidak didukung/, 'HTML'],
    ['shell.php', /jenisnya tidak didukung/, 'PHP'],
    ['foto-sintetis.heic', /HEIC/, 'HEIC (foto iPhone)'],
  ];
  for (const [nama, galatRe, ket] of kasusTolak) {
    aturUlang();
    s = await buka(browser, 'tugas', U); ({ ctx, page, galat, permintaanUnggah } = s);
    await pasangPencatat(page);
    await pilih(page, SEL_HARIAN, berkasUji(nama), 1300);
    k = await kartu(page);
    if (galatRe) {
      cek('tugas', T(`${ket}: ditolak DI BROWSER dengan pesan Indonesia, tanpa permintaan unggah`), !k.ev.includes('start') && permintaanUnggah.length === 0 && k.nilaiInput === '' && k.galat.length === 1 && galatRe.test(k.galat[0]) && k.galat[0].includes(nama), `${k.galat[0] || '(tanpa pesan)'} | permintaan=${permintaanUnggah.length}`);
    } else {
      cek('tugas', T(`${ket}`), k.ev.includes('start') && k.nama === nama && permintaanUnggah.length >= 1, JSON.stringify({ ev: k.ev, nama: k.nama }));
    }
    await ctx.close();
  }
  // 10 MB persis lolos browser dan server
  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat, permintaanUnggah } = s);
  await pasangPencatat(page);
  await pilih(page, SEL_HARIAN, berkasUji('foto-10mb-pas.jpg'), 4000);
  k = await kartu(page);
  cek('tugas', T('foto tepat 10 MB lolos pemeriksaan browser dan unggahan sementara, ukuran tampil "10,0 MB"'), k.ev.includes('finish') && k.nama === 'foto-10mb-pas.jpg' && /10,0 MB/.test(k.info) && k.galat.length === 0, JSON.stringify({ ev: k.ev, info: k.info }));
  await page.click(SEL_KIRIM_HARIAN); await dormir(3000);
  b = barisHarian('tugas').split('|');
  cek('tugas', T('server menerima foto 10 MB persis (max:10240) dan menyimpannya'), /\.jpg$/.test(b[0]) && Number(b[3]) === 10485760 && b[4] === 'pending', b.join('|'));
  await ctx.close();

  // Nama tanpa ekstensi tetapi tipe MIME foto JPEG: diterima browser (server tetap memeriksa isi); tipe tak dikenal ditolak
  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat, permintaanUnggah } = s);
  await pasangPencatat(page);
  await page.setInputFiles(SEL_HARIAN, { name: 'foto-awan', mimeType: 'image/jpeg', buffer: fs.readFileSync(berkasUji('foto-kecil.jpg')) });
  await dormir(1500);
  k = await kartu(page);
  cek('tugas', T('nama tanpa ekstensi tetapi bertipe image/jpeg diterima browser (berkas dari penyimpanan awan)'), k.nama === 'foto-awan' && k.ev.includes('finish') && k.galat.length === 0, JSON.stringify({ ev: k.ev, nama: k.nama, galat: k.galat }));
  await page.setInputFiles(SEL_HARIAN, { name: 'misteri', mimeType: 'application/octet-stream', buffer: Buffer.from('xxxx') });
  await dormir(600);
  k = await kartu(page);
  cek('tugas', T('nama tanpa ekstensi dan tipe tak dikenal ditolak; kartu berkas valid sebelumnya tetap'), k.galat.length === 1 && /jenisnya tidak didukung/.test(k.galat[0]) && k.nama === 'foto-awan', JSON.stringify({ galat: k.galat, nama: k.nama }));
  await page.click(SEL_KIRIM_HARIAN); await dormir(2000);
  b = barisHarian('tugas').split('|');
  cek('tugas', T('...dan yang terkirim adalah berkas valid (JPEG dari isi, bukan dari nama): disimpan .jpg'), /^lesson_submissions\/[A-Za-z0-9]+\.jpg$/.test(b[0]) && b[2] === 'image/jpeg' && b[1] === 'foto-awan', b.join('|'));
  await ctx.close();

  // Berkas menyamar: lolos pemeriksaan nama di browser, DITOLAK server dari ISI, tidak tersimpan
  for (const nama of ['shell-samaran.jpg', 'html-samaran.png', 'foto-sintetis.heic.jpg']) {
    aturUlang();
    s = await buka(browser, 'tugas', U); ({ ctx, page, galat, permintaanUnggah } = s);
    const sumber = nama === 'foto-sintetis.heic.jpg' ? Buffer.from(fs.readFileSync(berkasUji('foto-sintetis.heic'))) : null;
    if (sumber) await page.setInputFiles(SEL_HARIAN, { name: 'IMG_0001.jpg', mimeType: 'image/jpeg', buffer: sumber });
    else await page.setInputFiles(SEL_HARIAN, berkasUji(nama));
    await dormir(1400);
    await page.click(SEL_KIRIM_HARIAN); await dormir(1800);
    const g = await galatServer(page);
    cek('tugas', T(`${sumber ? 'HEIC bernama .jpg' : nama}: lolos pemeriksaan nama, DITOLAK server dari isi dengan pesan Indonesia, tidak tersimpan`),
      g.some((x) => /Jenis berkas tidak didukung/.test(x)) && (!sumber || g.some((x) => /HEIC/.test(x))) && jumlahHarian('tugas') === 0, `${g.join(' || ')} | tersimpan=${jumlahHarian('tugas')}`);
    // Temuan peninjau RI-6/R3: kartu tidak boleh tetap hijau "siap dikirim" dengan ikon gambar rusak di samping galat server.
    const kk = await kartu(page);
    cek('tugas', T(`${sumber ? 'HEIC bernama .jpg' : nama}: sesudah ditolak server kartu menyatakan ditolak (bukan "siap dikirim") dan tanpa pratinjau rusak`),
      /ditolak, pilih berkas lain/.test(kk.info) && !/siap dikirim/.test(kk.info) && kk.pratinjau === null, JSON.stringify({ info: kk.info, pratinjau: kk.pratinjau }));
    await ctx.close();
  }
  cek('tugas', T('tidak ada berkas hasil penolakan di lesson_submissions'), (() => { try { return fs.readdirSync(path.join(rootPrivat(), 'lesson_submissions')).filter((f) => !/^uji-b16/.test(f)).length === 0; } catch (e) { return true; } })());

  // A valid lalu B ditolak: A tetap terpilih dan terkirim
  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat } = s);
  await pasangPencatat(page);
  await pilih(page, SEL_HARIAN, berkasUji('foto-kecil.jpg'), 1200);
  await pilih(page, SEL_HARIAN, berkasUji('gambar.svg'), 600);
  k = await kartu(page);
  cek('tugas', T('berkas A valid lalu B ditolak: kartu A tetap, pesan galat menyebut B, input dikosongkan'), k.nama === 'foto-kecil.jpg' && k.galat.length === 1 && /gambar\.svg/.test(k.galat[0]), JSON.stringify({ nama: k.nama, galat: k.galat }));
  await page.click(SEL_KIRIM_HARIAN); await dormir(1800);
  cek('tugas', T('...dan yang terkirim adalah A'), barisHarian('tugas').split('|')[1] === 'foto-kecil.jpg');
  await ctx.close();

  // Mengganti berkas selagi unggahan sebelumnya berjalan (temuan peninjau RI-1): ditolak dengan pesan; yang terkirim tetap berkas pertama
  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat, permintaanUnggah } = s);
  await pasangPencatat(page);
  const cdp3 = await ctx.newCDPSession(page);
  await cdp3.send('Network.enable');
  await cdp3.send('Network.emulateNetworkConditions', { offline: false, latency: 100, downloadThroughput: 400000, uploadThroughput: 400000 });
  await page.setInputFiles(SEL_HARIAN, berkasUji('pdf-4mb.pdf'));
  await dormir(2000);
  await page.setInputFiles(SEL_HARIAN, berkasUji('foto-6mb.jpg'));
  await dormir(600);
  k = await kartu(page);
  cek('tugas', T('mengganti berkas saat unggahan berjalan: kartu tetap berkas pertama, pesan "masih berjalan", tanpa unggahan kedua, input dikosongkan, Kirim nonaktif'),
    k.nama === 'pdf-4mb.pdf' && k.galat.some((x) => /masih berjalan/.test(x) && /Batalkan/.test(x)) && permintaanUnggah.length === 1 && k.nilaiInput === '' && k.kirimNonaktif === true && !/siap dikirim/.test(k.info), JSON.stringify({ nama: k.nama, galat: k.galat, unggah: permintaanUnggah.length, info: k.info }));
  await page.waitForFunction(() => window.__ev.includes('finish'), null, { timeout: 60000 }).catch(() => {});
  await dormir(500);
  k = await kartu(page);
  cek('tugas', T('...setelah selesai: "siap dikirim" untuk berkas pertama, pesan tertunda padam, Kirim aktif'), k.nama === 'pdf-4mb.pdf' && /siap dikirim/.test(k.info) && !k.galat.some((x) => /masih berjalan/.test(x)) && k.kirimNonaktif === false, JSON.stringify({ nama: k.nama, galat: k.galat, info: k.info }));
  await page.click(SEL_KIRIM_HARIAN); await dormir(2500);
  b = barisHarian('tugas').split('|');
  cek('tugas', T('...dan yang tersimpan adalah berkas PERTAMA (pdf-4mb.pdf), bukan foto yang dipilih saat unggahan berjalan'), b[1] === 'pdf-4mb.pdf' && b[2] === 'application/pdf' && jumlahHarian('tugas') === 1, b.join('|'));
  await ctx.close();

  // Jaringan putus di tengah unggahan (temuan peninjau RI-2): XHR Livewire tidak memicu livewire-upload-error; pengawas menampilkan petunjuk
  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat, permintaanUnggah } = s);
  await pasangPencatat(page);
  await ctx.route(/livewire\/upload-file/, (r) => r.abort('connectionreset'));
  await page.setInputFiles(SEL_HARIAN, berkasUji('foto-kecil.jpg'));
  await dormir(3000);
  k = await kartu(page);
  cek('tugas', T('putus koneksi: pada 3 detik pertama belum ada pesan macet (tanpa alarm palsu), bilah dan Batalkan tampil'), k.bilahTampak && k.batalTampak && !k.galat.some((x) => /macet/.test(x)), JSON.stringify({ galat: k.galat, ev: k.ev }));
  await dormir(24500);
  k = await kartu(page);
  cek('tugas', T('putus koneksi: sesudah 25 detik tanpa kemajuan tampil pesan "tampak macet" (role=alert) dan Batalkan masih ada'), k.galat.some((x) => /tampak macet/.test(x) && /Batalkan/.test(x)) && k.batalTampak && !/finish|error/.test(k.ev), JSON.stringify({ galat: k.galat, ev: k.ev }));
  await page.getByRole('button', { name: 'Batalkan' }).click();
  await dormir(700);
  k = await kartu(page);
  cek('tugas', T('...Batalkan membersihkan kartu dan pesan macet; tombol Kirim aktif lagi'), (!k.kartuTampak || k.nama === '') && !k.galat.some((x) => /macet/.test(x)) && k.kirimNonaktif === false, JSON.stringify({ tampak: k.kartuTampak, galat: k.galat, nonaktif: k.kirimNonaktif }));
  await ctx.close();

  // HEIC yang namanya sudah .jpg tetapi bertipe image/heic (uji mutasi X1): pesan HEIC yang jelas di browser, tanpa permintaan unggah
  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat, permintaanUnggah } = s);
  await pasangPencatat(page);
  await page.setInputFiles(SEL_HARIAN, { name: 'IMG_0001.jpg', mimeType: 'image/heic', buffer: fs.readFileSync(berkasUji('foto-sintetis.heic')) });
  await dormir(1200);
  k = await kartu(page);
  cek('tugas', T('IMG_0001.jpg bertipe image/heic: ditolak DI BROWSER dengan pesan HEIC, tanpa permintaan unggah'), k.galat.length === 1 && /HEIC/.test(k.galat[0]) && permintaanUnggah.length === 0 && k.nilaiInput === '', JSON.stringify({ galat: k.galat, unggah: permintaanUnggah.length }));
  await ctx.close();

  // Nama berkas panjang (temuan peninjau RI-8): unggahan sementara Livewire gagal diam-diam di atas ~160 byte; ditolak di browser dengan pesan jelas
  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat, permintaanUnggah } = s);
  await pasangPencatat(page);
  const fotoKecil = fs.readFileSync(berkasUji('foto-kecil.jpg'));
  await page.setInputFiles(SEL_HARIAN, { name: 'd'.repeat(170) + '.jpg', mimeType: 'image/jpeg', buffer: fotoKecil });
  await dormir(900);
  k = await kartu(page);
  cek('tugas', T('nama 174 karakter: ditolak di browser ("terlalu panjang"), tanpa permintaan unggah, input kosong'), k.galat.length === 1 && /terlalu panjang/.test(k.galat[0]) && permintaanUnggah.length === 0 && k.nilaiInput === '', JSON.stringify({ galat: k.galat, unggah: permintaanUnggah.length }));
  await page.setInputFiles(SEL_HARIAN, { name: '\u00e9'.repeat(100) + '.jpg', mimeType: 'image/jpeg', buffer: fotoKecil });
  await dormir(900);
  k = await kartu(page);
  cek('tugas', T('100 huruf beraksen (204 byte): ditolak karena dihitung dalam BYTE, bukan jumlah huruf'), k.galat.length === 1 && /terlalu panjang/.test(k.galat[0]) && permintaanUnggah.length === 0, JSON.stringify({ galat: k.galat, unggah: permintaanUnggah.length }));
  await page.setInputFiles(SEL_HARIAN, { name: 'd'.repeat(140) + '.jpg', mimeType: 'image/jpeg', buffer: fotoKecil });
  await dormir(1800);
  k = await kartu(page);
  cek('tugas', T('nama 144 karakter masih lolos dan tersimpan sampai "siap dikirim"'), k.ev.includes('finish') && /siap dikirim/.test(k.info) && k.galat.length === 0, JSON.stringify({ ev: k.ev, info: k.info, galat: k.galat }));
  await page.click(SEL_KIRIM_HARIAN); await dormir(2000);
  cek('tugas', T('...dan terkirim tanpa galat server (satu baris)'), jumlahHarian('tugas') === 1, barisHarian('tugas').slice(0, 80));
  await ctx.close();

  // Pratinjau dicabut saat berkas diganti (uji mutasi G08) dan nama aksesibel + cincin fokus zona unggah (temuan peninjau R4)
  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat } = s);
  await pasangPencatat(page);
  await page.evaluate(() => { window.__cabut = 0; const asli = URL.revokeObjectURL; URL.revokeObjectURL = function (u) { window.__cabut++; return asli.call(URL, u); }; });
  await pilih(page, SEL_HARIAN, berkasUji('foto-kecil.jpg'), 1500);
  await pilih(page, SEL_HARIAN, berkasUji('foto.png'), 1500);
  k = await kartu(page);
  const cabut = await page.evaluate(() => window.__cabut);
  cek('tugas', T('memilih berkas lain sesudah selesai mengganti kartu dan MENCABUT URL pratinjau lama (revokeObjectURL >= 1)'), k.nama === 'foto.png' && cabut >= 1, `nama=${k.nama} dicabut=${cabut}`);
  await page.getByRole('button', { name: 'Batalkan' }).count();
  const a11y = await page.evaluate(() => {
    const input = document.querySelector('input[type=file][wire\\:model="taskFile"]');
    input.focus();
    const zona = input.parentElement;
    return { nama: input.getAttribute('aria-label'), ring: getComputedStyle(zona).boxShadow, fokus: document.activeElement === input };
  });
  cek('tugas', T('input unggah bernama aksesibel "Pilih berkas tugas" dan zona menampilkan cincin fokus saat input difokus'), a11y.fokus && a11y.nama === 'Pilih berkas tugas' && a11y.ring !== 'none' && /rgb/.test(a11y.ring), JSON.stringify(a11y));
  await ctx.close();

  // Bilah kemajuan nyata (jaringan dibatasi) dan Batalkan
  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat } = s);
  await pasangPencatat(page);
  const cdp = await ctx.newCDPSession(page);
  await cdp.send('Network.enable');
  await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 100, downloadThroughput: 500000, uploadThroughput: 700000 });
  await page.setInputFiles(SEL_HARIAN, berkasUji('pdf-4mb.pdf'));
  await dormir(1600);
  k = await kartu(page);
  cek('tugas', T('saat mengunggah: persentase tampil, bilah berperan progressbar, tombol Kirim nonaktif, tombol Batalkan >= 44 px'), /mengunggah \d+%/.test(k.info) && k.bilahTampak && k.kirimNonaktif === true && k.batalTampak && k.batalTinggi >= 44, JSON.stringify(k));
  await page.waitForFunction(() => window.__ev.includes('finish'), null, { timeout: 40000 }).catch(() => {});
  await dormir(300);
  const nilai = await page.evaluate(() => window.__pr);
  const unik = [...new Set(nilai)];
  cek('tugas', T('event livewire-upload-progress menggerakkan bilah: >= 4 nilai berbeda, naik monoton sampai 100'), unik.length >= 4 && unik[unik.length - 1] === 100 && unik.every((v, i) => i === 0 || v >= unik[i - 1]), `${unik.length} nilai: ${unik.slice(0, 12).join(',')}${unik.length > 12 ? ',...' : ''}`);
  k = await kartu(page);
  cek('tugas', T('selesai: "siap dikirim", bilah hilang, tombol Kirim aktif lagi'), /siap dikirim/.test(k.info) && !k.bilahTampak && k.kirimNonaktif === false, k.info);
  await ctx.close();

  aturUlang();
  s = await buka(browser, 'tugas', U); ({ ctx, page, galat } = s);
  await pasangPencatat(page);
  const cdp2 = await ctx.newCDPSession(page);
  await cdp2.send('Network.enable');
  await cdp2.send('Network.emulateNetworkConditions', { offline: false, latency: 200, downloadThroughput: 200000, uploadThroughput: 300000 });
  await page.setInputFiles(SEL_HARIAN, berkasUji('foto-6mb.jpg'));
  await dormir(1800);
  await page.getByRole('button', { name: 'Batalkan' }).click();
  await dormir(900);
  k = await kartu(page);
  cek('tugas', T('Batalkan: kartu hilang, input kosong, event cancel, tombol Kirim aktif lagi'), (!k.kartuTampak || k.nama === '') && k.nilaiInput === '' && /cancel/.test(k.ev) && k.kirimNonaktif === false, JSON.stringify({ tampak: k.kartuTampak, nama: k.nama, ev: k.ev, nonaktif: k.kirimNonaktif }));
  await cdp2.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  cek('tugas', T('...dan tidak ada yang tersimpan'), jumlahHarian('tugas') === 0);
  await ctx.close();

  // Unggah ulang (menunggu penilaian) dengan foto: komponen yang sama di akordeon; satu baris per peserta
  aturUlang();
  s = await buka(browser, 'tugas_pending', U); ({ ctx, page, galat } = s);
  await pasangPencatat(page);
  await page.getByText('Unggah Ulang / Perbarui Jawaban Tugas?').click();
  await dormir(500);
  const m2 = await page.evaluate(() => {
    const input = document.querySelector('input[type=file][wire\\:model="taskFile"]');
    const zona = input.parentElement;
    return { accept: input.getAttribute('accept'), capture: input.hasAttribute('capture'), zona: Math.round(zona.getBoundingClientRect().height), teks: [...zona.querySelectorAll('p')].map((p) => p.textContent.trim()), simpan: Math.round([...document.querySelectorAll('button[type=submit]')].find((x) => /Simpan Perubahan/.test(x.textContent)).getBoundingClientRect().height) };
  });
  cek('tugas', T('unggah ulang: accept, teks bantu dan zona sama dengan form segar; tombol Simpan >= 48 px'), m2.accept === ACCEPT_HARIAN && !m2.capture && m2.zona >= 48 && m2.teks.includes(TEKS_JENIS) && m2.teks.includes(TEKS_HALAMAN) && m2.simpan >= 48, JSON.stringify(m2));
  await pilih(page, SEL_HARIAN, berkasUji('foto-kecil.jpg'), 1500);
  k = await kartu(page);
  cek('tugas', T('unggah ulang: kartu dengan pratinjau foto tampil'), k.nama === 'foto-kecil.jpg' && k.pratinjau && k.pratinjau.nw === 1200, JSON.stringify(k.pratinjau));
  await page.getByRole('button', { name: /Simpan Perubahan/ }).click();
  await dormir(2000);
  b = barisHarian('tugas-pending').split('|');
  cek('tugas', T('unggah ulang dengan foto: baris yang sama diperbarui (satu per peserta), foto-kecil.jpg, status pending'), jumlahHarian('tugas-pending') === 1 && b[1] === 'foto-kecil.jpg' && b[2] === 'image/jpeg' && b[4] === 'pending', b.join('|'));
  const sisa = await page.evaluate(() => { const w = document.querySelector('[data-unggah-berkas]'); return { ada: !!w, nama: w ? (w.querySelector('p.truncate') || {}).textContent : null, tampak: w ? !!w.querySelector('.rounded-xl.border') && w.querySelector('.rounded-xl.border').offsetParent !== null : false, detail: /foto-kecil\.jpg/.test(document.body.innerText) }; });
  cek('tugas', T('sesudah unggah ulang kartu lama tidak tersisa dan detail menampilkan berkas baru'), (!sisa.ada || !sisa.tampak || !sisa.nama) && sisa.detail, JSON.stringify(sisa));
  baru = L.galatBaru(galat);
  cek('tugas', T('tanpa galat JS baru (unggah ulang)'), baru.length === 0, baru.join(' | '));
  await ctx.close();

  // Sudah dinilai: tidak ada formulir unggah
  s = await buka(browser, 'tugas_graded', U); ({ ctx, page, galat } = s);
  const g = await page.evaluate(() => ({ input: document.querySelectorAll('input[type=file]').length, skor: /85\s*\/100|85/.test(document.body.innerText), dinilai: /Sudah Dinilai/.test(document.body.innerText), unduh: Math.round([...document.querySelectorAll('button')].find((x) => x.textContent.trim() === 'Unduh Berkas').getBoundingClientRect().height) }));
  cek('tugas', T('tugas yang sudah dinilai: tanpa formulir unggah, nilai dan status tampil, Unduh Berkas 44 px'), g.input === 0 && g.dinilai && g.skor && g.unduh >= 44, JSON.stringify(g));
  await ctx.close();

  // Layar sempit 320: kartu tidak melebarkan halaman
  aturUlang();
  s = await buka(browser, 'tugas', '320x568'); ({ ctx, page, galat } = s);
  await pilih(page, SEL_HARIAN, { name: 'nama-berkas-yang-sangat-panjang-sekali-untuk-menguji-pemotongan-teks-di-layar-320-piksel-IMG_20261220_100000.jpg', mimeType: 'image/jpeg', buffer: fs.readFileSync(berkasUji('foto-kecil.jpg')) }, 1500);
  const w320 = await page.evaluate(() => ({ doc: document.documentElement.scrollWidth, W: innerWidth, kartu: Math.round(document.querySelector('[data-unggah-berkas] .rounded-xl.border').getBoundingClientRect().right), nama: getComputedStyle(document.querySelector('[data-unggah-berkas] p.truncate')).textOverflow }));
  cek('tugas', '[tugas 320x568] nama berkas yang panjang dipotong (ellipsis) dan halaman tidak melebar', w320.doc <= w320.W && w320.kartu <= w320.W && w320.nama === 'ellipsis', JSON.stringify(w320));
  await page.screenshot({ path: path.join(OUT, 'tugas-foto-dipilih-320x568.png'), fullPage: false });
  await ctx.close();
  aturUlang();
}

// ------------------------------------------------------------------------------------------------ SUITE akhir
async function suiteAkhir(browser) {
  const ukuran = UKURAN_DIPILIH ? UKURAN_DIPILIH.filter((u) => ['390x844', '1440x900'].includes(u)) : ['390x844', '1440x900'];
  for (const u of ukuran) {
    const T = (n) => `[akhir ${u}] ${n}`;
    aturUlang();
    const { ctx, page, galat, permintaanUnggah } = await buka(browser, 'akhir', u);
    await page.getByRole('button', { name: /Kumpulkan Tugas Akhir/ }).click();
    await page.locator('#file-upload').waitFor({ state: 'attached' });
    await dormir(500);
    await pasangPencatat(page);
    const m = await page.evaluate(() => {
      const input = document.getElementById('file-upload');
      return { accept: input.getAttribute('accept'), capture: input.hasAttribute('capture'), teks: /Maksimal 10MB\. Format: PDF, Word, Excel, PowerPoint, ZIP\/RAR, JPG\/PNG\./.test(document.body.innerText), kartuHijau: !!document.querySelector('.bg-green-50'), komponen: document.querySelectorAll('[data-unggah-berkas]').length };
    });
    cek('akhir', T('tampilan idle Tugas Akhir tidak berubah: accept lama, teks bantu lama, tanpa capture, satu komponen unggah'), m.accept === '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,.rar,.jpg,.jpeg,.png' && !m.capture && m.teks && m.komponen === 1, JSON.stringify(m));
    await pilih(page, '#file-upload', berkasUji('foto-11mb.jpg'), 800);
    let k = await kartu(page);
    cek('akhir', T('11 MB ditolak DI BROWSER (tanpa permintaan unggah)'), !k.ev.includes('start') && permintaanUnggah.length === 0 && k.galat.length === 1 && /melebihi batas 10 MB/.test(k.galat[0]), JSON.stringify({ galat: k.galat, req: permintaanUnggah.length }));
    await pilih(page, '#file-upload', berkasUji('foto-kecil.jpg'), 1500);
    k = await kartu(page);
    cek('akhir', T('JPG: kartu nama + ukuran + pratinjau (naturalWidth 1200) + siap dikirim'), k.nama === 'foto-kecil.jpg' && k.pratinjau && k.pratinjau.nw === 1200 && /siap dikirim/.test(k.info) && k.ev.includes('finish'), JSON.stringify(k));
    // jalur seret-lepas milik form: dispatchEvent(new Event('change')) tanpa bubble tetap tertangkap fase tangkap
    await page.evaluate(() => {
      const dz = document.querySelector('[data-unggah-berkas] > div');
      const dt = new DataTransfer();
      dt.items.add(new File([new Uint8Array(2048)], 'catatan.svg', { type: 'image/svg+xml' }));
      dz.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt }));
    });
    await dormir(700);
    k = await kartu(page);
    cek('akhir', T('seret-lepas SVG ditolak oleh pemeriksaan yang sama; kartu JPG sebelumnya tetap'), k.galat.length === 1 && /catatan\.svg/.test(k.galat[0]) && k.nama === 'foto-kecil.jpg', JSON.stringify({ galat: k.galat, nama: k.nama }));
    // seret-lepas berkas valid: dikirim lewat jalur Livewire seperti biasa
    await page.evaluate(async () => {
      const dz = document.querySelector('[data-unggah-berkas] > div');
      const dt = new DataTransfer();
      dt.items.add(new File([new Uint8Array(4096)], 'slide.pptx', { type: 'application/vnd.openxmlformats-officedocument.presentationml.presentation' }));
      dz.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt }));
    });
    await dormir(1500);
    k = await kartu(page);
    cek('akhir', T('PowerPoint tetap diterima oleh Tugas Akhir (izin sama dengan aturan servernya): kartu berganti ke slide.pptx'), k.nama === 'slide.pptx' && k.galat.length === 0 && k.pratinjau === null && k.ev.includes('finish'), JSON.stringify(k));
    await pilih(page, '#file-upload', berkasUji('pdf-4mb.pdf'), 1800);
    await page.locator('form:has(#file-upload) button[type=submit]').click();
    await dormir(2500);
    const b = barisAkhir('akhir').split('|');
    cek('akhir', T('PDF 4 MB terkirim (aturan lama Tugas Akhir tetap): submissions/<kursus>/<uuid>.pdf, pending'), /^submissions\/\d+\/[0-9a-f-]+\.pdf$/.test(b[0]) && b[1] === 'pdf-4mb.pdf' && b[2] === 'application/pdf' && b[4] === 'pending' && adaDiPrivat(b[0]), b.join('|'));
    const baru = L.galatBaru(galat);
    cek('akhir', T('tanpa galat JS baru'), baru.length === 0, baru.join(' | '));
    await ctx.close();
  }

  // Foto lewat Tugas Akhir dan berkas yang dinilai
  aturUlang();
  let s = await buka(browser, 'akhir', '390x844');
  await s.page.getByRole('button', { name: /Kumpulkan Tugas Akhir/ }).click();
  await s.page.locator('#file-upload').waitFor({ state: 'attached' });
  await pilih(s.page, '#file-upload', berkasUji('foto-kecil.jpg'), 1500);
  await s.page.locator('form:has(#file-upload) button[type=submit]').click();
  await dormir(2500);
  const b = barisAkhir('akhir').split('|');
  cek('akhir', '[akhir 390x844] foto JPG terkirim sebagai Tugas Akhir dan tersimpan privat', /\.jpg$/.test(b[0]) && b[2] === 'image/jpeg' && adaDiPrivat(b[0]) && !adaDiPublik(b[0]), b.join('|'));
  const tautan = await s.page.evaluate(() => { const a = [...document.querySelectorAll('a')].find((x) => /foto-kecil\.jpg/.test(x.textContent)); const r = a && a.getBoundingClientRect(); return r ? { w: Math.round(r.width), h: Math.round(r.height) } : null; });
  cek('akhir', '[akhir 390x844] tautan berkas terakhir menjadi target sentuh >= 44 px tinggi (dasar: 40)', tautan && tautan.h >= 44, JSON.stringify(tautan));
  await s.ctx.close();
  aturUlang();
}

// ------------------------------------------------------------------------------------------------ SUITE instruktur
async function suiteInstruktur(browser) {
  aturUlang();
  // Peserta mengirim foto lewat UI, lalu instruktur mengunduhnya.
  let s = await buka(browser, 'tugas', '390x844');
  await pilih(s.page, SEL_HARIAN, berkasUji('foto-kecil.jpg'), 1500);
  await s.page.click(SEL_KIRIM_HARIAN);
  await dormir(2000);
  await s.ctx.close();
  const b = barisHarian('tugas').split('|');
  cek('instruktur', 'peserta mengirim foto (prasyarat)', b[1] === 'foto-kecil.jpg' && b[2] === 'image/jpeg', b.join('|'));

  const ukuranAsli = fs.statSync(berkasUji('foto-kecil.jpg')).size;
  async function unduhSebagai(email, ket, bolehMengunduh) {
    let ctx = await L.konteksPengguna(browser, BASE, '1440x900', email);
    let page = await ctx.newPage();
    let resp = await page.goto(BASE + HALAMAN.owner_tugas.path, { waitUntil: 'load', timeout: 30000 });
    if (page.url().includes('/login')) {
      // Sesi tersimpan basi (mis. server yang sama dipakai untuk database lain): hapus, masuk ulang, coba sekali lagi.
      try { fs.unlinkSync(L.berkasSesi(BASE, email)); } catch (e) { /* abaikan */ }
      await ctx.close();
      ctx = await L.konteksPengguna(browser, BASE, '1440x900', email);
      page = await ctx.newPage();
      resp = await page.goto(BASE + HALAMAN.owner_tugas.path, { waitUntil: 'load', timeout: 30000 });
    }
    await L.tunggu(page, 900);
    const status = page.url().includes('/login') ? 302 : (resp ? resp.status() : 0);   // /login berstatus 200: jangan dikira halaman tugas masuk terbuka
    if (!bolehMengunduh) {
      cek('instruktur', `${ket}: halaman tugas masuk ditolak (403)`, status === 403, `status=${status}`);
      await ctx.close();
      return;
    }
    cek('instruktur', `${ket}: halaman tugas masuk terbuka (bukan /login)`, status === 200 && page.url().includes('/admin/courses/'), `status=${status} url=${new URL(page.url()).pathname}`);
    const tombol = page.locator('button[wire\\:click^="downloadFile("]').first();
    const [dl] = await Promise.all([page.waitForEvent('download', { timeout: 15000 }).catch(() => null), tombol.click({ timeout: 8000 }).catch(() => null)]);
    let ukuran = -1;
    if (dl) { const p = await dl.path(); ukuran = p ? fs.statSync(p).size : -1; }
    cek('instruktur', `${ket}: mengunduh foto dengan nama aslinya dan isi utuh`, !!dl && dl.suggestedFilename() === 'foto-kecil.jpg' && ukuran === ukuranAsli, dl ? `${dl.suggestedFilename()} ${ukuran} B (asli ${ukuranAsli})` : 'tidak ada unduhan');
    await ctx.close();
  }
  await unduhSebagai(PEMILIK, 'instruktur pemilik kursus', true);
  await unduhSebagai(LAIN, 'instruktur kursus lain', false);
  await unduhSebagai(ADMIN, 'admin', true);
  aturUlang();
}

// ------------------------------------------------------------------------------------------------ SUITE desktop (struktur) dan shots (piksel)
async function suiteDesktop(browser) {
  const ukuran = UKURAN_DIPILIH ? UKURAN_DIPILIH.filter((u) => UKURAN_DESKTOP.includes(u)) : UKURAN_DESKTOP;
  for (const u of ukuran) {
    const T = (n) => `[desktop ${u}] ${n}`;
    aturUlang();
    let s = await buka(browser, 'tugas', u);
    const m = await page_m(s.page);
    cek('desktop', T('tugas kosong: zona unggah desktop (p-8), accept, teks bantu baru, tanpa kartu saat idle, tanpa galat'), m.zonaTinggi >= 140 && m.accept === ACCEPT_HARIAN && m.teks.includes(TEKS_JENIS) && m.teks.includes(TEKS_HALAMAN) && !m.kartuTampak && m.docW <= m.W, JSON.stringify(m));
    cek('desktop', T('tugas kosong: tombol Kirim tidak lebih lebar dari sm:w-auto (bukan penuh) dan aktif'), m.kirimLebar < m.formLebar && m.kirimNonaktif === false, `${m.kirimLebar}/${m.formLebar}`);
    await pilih(s.page, SEL_HARIAN, berkasUji('foto-kecil.jpg'), 1500);
    const k = await kartu(s.page);
    cek('desktop', T('tugas kosong: foto dipilih -> kartu dan pratinjau tampil di desktop juga'), k.nama === 'foto-kecil.jpg' && k.pratinjau && k.pratinjau.nw === 1200, JSON.stringify(k.pratinjau));
    const baru = L.galatBaru(s.galat);
    cek('desktop', T('tanpa galat JS baru'), baru.length === 0, baru.join(' | '));
    await s.ctx.close();
    s = await buka(browser, 'akhir', u);
    await s.page.getByRole('button', { name: /Kumpulkan Tugas Akhir/ }).click();
    await s.page.locator('#file-upload').waitFor({ state: 'attached' });
    await dormir(500);
    const a = await s.page.evaluate(() => ({ zona: Math.round(document.querySelector('[data-unggah-berkas] > div').getBoundingClientRect().height), accept: document.getElementById('file-upload').getAttribute('accept'), hijau: !!document.querySelector('.bg-green-50'), kartu: !![...document.querySelectorAll('[data-unggah-berkas] .rounded-xl.border')].find((e) => e.offsetParent !== null) }));
    cek('desktop', T('Tugas Akhir: zona, accept lama; tanpa kartu saat idle'), a.zona > 100 && a.accept === '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,.rar,.jpg,.jpeg,.png' && !a.kartu, JSON.stringify(a));
    await s.ctx.close();
  }
  aturUlang();
}
async function page_m(page) {
  return page.evaluate(() => {
    const input = document.querySelector('input[type=file][wire\\:model="taskFile"]');
    const zona = input.parentElement;
    const kirim = document.querySelector('form[wire\\:submit\\.prevent="submitTask"] button[type=submit]');
    const form = kirim.closest('form');
    const kartuEl = [...document.querySelectorAll('[data-unggah-berkas] .rounded-xl.border')].find((e) => e.offsetParent !== null);
    return {
      zonaTinggi: Math.round(zona.getBoundingClientRect().height), accept: input.getAttribute('accept'), teks: [...zona.querySelectorAll('p')].map((p) => p.textContent.trim()),
      kartuTampak: !!kartuEl, docW: document.documentElement.scrollWidth, W: innerWidth,
      kirimLebar: Math.round(kirim.getBoundingClientRect().width), formLebar: Math.round(form.getBoundingClientRect().width), kirimNonaktif: kirim.disabled,
    };
  });
}

const fixDates = (page) => page.evaluate(() => {
  const re = /\d{1,2} [A-Z][a-z]{2} \d{4}[ ,]+\d{2}:\d{2}/g;
  const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  let n; const hit = [];
  while ((n = w.nextNode())) if (re.test(n.nodeValue)) { re.lastIndex = 0; hit.push(n); }
  for (const t of hit) t.nodeValue = t.nodeValue.replace(re, '20 Dec 2026 10:00');
  return hit.length;
});

async function suiteShots(browser) {
  const ukuran = UKURAN_DIPILIH ? UKURAN_DIPILIH.filter((u) => UKURAN_DESKTOP.includes(u)) : UKURAN_DESKTOP;
  const ADEGAN = {
    teks: { kunci: 'teks' },
    teks_struktur: { kunci: 'teks_struktur' },
    tugas: { kunci: 'tugas' },
    tugas_pending: { kunci: 'tugas_pending' },
    tugas_pending_form: { kunci: 'tugas_pending', aksi: async (p) => { await p.getByText('Unggah Ulang / Perbarui Jawaban Tugas?').click(); await dormir(600); } },
    tugas_graded: { kunci: 'tugas_graded' },
    akhir: { kunci: 'akhir' },
    akhir_form: { kunci: 'akhir', aksi: async (p) => { await p.getByRole('button', { name: /Kumpulkan Tugas Akhir/ }).click(); await p.locator('#file-upload').waitFor({ state: 'attached' }); await dormir(600); } },
    akhir_pending: { kunci: 'akhir_pending' },
    akhir_graded: { kunci: 'akhir_graded' },
    // Keadaan "berkas dipilih" (sebelum dikirim): di SESUDAH kartu berkas (nama, ukuran, pratinjau) menggantikan ketiadaan apa-apa (harian) atau kotak hijau
    // lama (Tugas Akhir): selisih yang DISENGAJA (S12), dicatat supaya klaim "desktop tidak berubah" jujur.
    tugas_dipilih: { kunci: 'tugas', aksi: async (p) => { await p.setInputFiles(SEL_HARIAN, berkasUji('pdf-kecil.pdf')); await dormir(1500); } },
    tugas_foto_dipilih: { kunci: 'tugas', aksi: async (p) => { await p.setInputFiles(SEL_HARIAN, berkasUji('foto-kecil.jpg')); await dormir(1500); } },
    akhir_dipilih: { kunci: 'akhir', aksi: async (p) => { await p.getByRole('button', { name: /Kumpulkan Tugas Akhir/ }).click(); await p.locator('#file-upload').waitFor({ state: 'attached' }); await p.setInputFiles('#file-upload', berkasUji('foto-kecil.jpg')); await dormir(1500); } },
  };
  aturUlang();
  for (const u of ukuran) {
    const dir = path.join(OUT, 'desktop', u);
    fs.mkdirSync(dir, { recursive: true });
    for (const [nama, a] of Object.entries(ADEGAN)) {
      if (opt.adegan && !String(opt.adegan).split(',').includes(nama)) continue;
      // Dua tangkapan per adegan: layar biasa (apa yang terlihat) dan layar SANGAT TINGGI (.tinggi.png). Dari 1024 px halaman kelas terkunci
      // (html/body h-full overflow-hidden, isi menggulir di dalam kolom), jadi tangkapan halaman penuh hanya memuat layar pertama; layar tinggi
      // membuat seluruh isi (tabel, tautan, blok kode, gambar, daftar, akordeon) ikut terbandingkan.
      for (const varian of ['', 'tinggi']) {
        const w = L.ukuran(u).w;
        const ekstra = { reducedMotion: 'reduce', ...(varian ? { viewport: { width: w, height: 3400 } } : {}) };
        const { ctx, page } = await buka(browser, a.kunci, u, ekstra);
        await page.evaluate(async () => { if (document.fonts && document.fonts.ready) await document.fonts.ready; await Promise.all([...document.images].filter((i) => !i.complete).map((i) => new Promise((res) => { i.addEventListener('load', res); i.addEventListener('error', res); setTimeout(res, 4000); }))); });
        await dormir(500);
        if (a.aksi) await a.aksi(page);
        await fixDates(page);
        await dormir(300);
        await page.screenshot({ path: path.join(dir, `${nama}${varian ? '.' + varian : ''}.png`), fullPage: true, animations: 'disabled', caret: 'hide' });
        await ctx.close();
      }
    }
  }
  console.log(`tangkapan desktop ditulis ke ${path.join(OUT, 'desktop')}`);
}

// ------------------------------------------------------------------------------------------------ SUITE bukti (tangkapan layar JPEG kecil untuk PR)
// --awalan sebelum|sesudah. Pada server SEBELUM (dasar 15fe595) hanya adegan yang ada di kedua versi yang bermakna (teks, tugas, tugas_pending).
async function suiteBukti(browser) {
  const awalan = String(opt.awalan || 'sesudah');
  const dir = path.join(OUT, 'bukti');
  fs.mkdirSync(dir, { recursive: true });
  const simpan = (page, nama) => page.screenshot({ path: path.join(dir, `${awalan}-${nama}.jpg`), type: 'jpeg', quality: 62, scale: 'css' });
  const gulirKe = (page, sel, offset = 70) => page.evaluate(([s, o]) => { const e = document.querySelector(s); e.scrollIntoView({ block: 'start', behavior: 'instant' }); window.scrollBy({ top: -o, behavior: 'instant' }); }, [sel, offset]).then(() => dormir(350));
  const keBawah = (page) => page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' })).then(() => dormir(350));
  const ada = awalan === 'sesudah';
  aturUlang();
  for (const u of ['390x844', '1440x900']) {
    const hp = u === '390x844';
    let s = await buka(browser, 'teks', u, { reducedMotion: 'reduce' });
    await simpan(s.page, `teks-${u}-atas`);
    if (hp) {
      await gulirKe(s.page, 'article table', 120);
      await simpan(s.page, `teks-${u}-tabel`);
      if (ada) {
        await s.page.evaluate(() => { document.querySelector('.tabel-gulir').scrollLeft = 330; }); await dormir(250);
        await simpan(s.page, `teks-${u}-tabel-digulir`);
      }
    }
    await s.ctx.close();
    s = await buka(browser, 'tugas', u, { reducedMotion: 'reduce' });
    await pasangPencatat(s.page);
    await simpan(s.page, `tugas-${u}`);
    if (ada) {
      await pilih(s.page, SEL_HARIAN, berkasUji('foto-kecil.jpg'), 1500);
      if (hp) await keBawah(s.page);
      await simpan(s.page, `tugas-${u}-foto-dipilih`);
      await pilih(s.page, SEL_HARIAN, berkasUji('foto-11mb.jpg'), 800);
      if (hp) await keBawah(s.page);
      await simpan(s.page, `tugas-${u}-ditolak-11mb`);
    }
    await s.ctx.close();
    if (ada) {
      s = await buka(browser, 'tugas', u, { reducedMotion: 'reduce' });
      await pasangPencatat(s.page);
      const cdp = await s.ctx.newCDPSession(s.page);
      await cdp.send('Network.enable');
      await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 100, downloadThroughput: 500000, uploadThroughput: 700000 });
      await s.page.setInputFiles(SEL_HARIAN, berkasUji('pdf-4mb.pdf'));
      await s.page.waitForFunction(() => (window.__pr || []).some((v) => v >= 35), null, { timeout: 30000 }).catch(() => {});
      if (hp) await keBawah(s.page);
      await simpan(s.page, `tugas-${u}-kemajuan`);
      await s.ctx.close();
      s = await buka(browser, 'akhir', u, { reducedMotion: 'reduce' });
      await s.page.getByRole('button', { name: /Kumpulkan Tugas Akhir/ }).click();
      await s.page.locator('#file-upload').waitFor({ state: 'attached' });
      await pilih(s.page, '#file-upload', berkasUji('foto-kecil.jpg'), 1500);
      if (hp) await keBawah(s.page);
      await simpan(s.page, `akhir-${u}-foto-dipilih`);
      await s.ctx.close();
    }
  }
  aturUlang();
  console.log(`bukti ditulis ke ${dir}`);
}

// ------------------------------------------------------------------------------------------------ utama
(async () => {
  const browser = await L.bukaBrowser();
  const t0 = Date.now();
  try {
    if (SUITE.includes('teks')) await suiteTeks(browser);
    if (SUITE.includes('struktur')) await suiteStruktur(browser);
    if (SUITE.includes('tugas')) await suiteTugas(browser);
    if (SUITE.includes('akhir')) await suiteAkhir(browser);
    if (SUITE.includes('instruktur')) await suiteInstruktur(browser);
    if (SUITE.includes('desktop')) await suiteDesktop(browser);
    if (SUITE.includes('shots')) await suiteShots(browser);
    if (SUITE.includes('bukti')) await suiteBukti(browser);
  } finally {
    await browser.close();
  }
  fs.writeFileSync(path.join(OUT, 'hasil.json'), JSON.stringify({ dasar: BASE, suite: SUITE, durasiDetik: Math.round((Date.now() - t0) / 1000), jumlah: hasil.length, gagal, hasil }, null, 1));
  const perSuite = {};
  for (const h of hasil) { perSuite[h.suite] = perSuite[h.suite] || { lulus: 0, gagal: 0 }; perSuite[h.suite][h.lulus ? 'lulus' : 'gagal']++; }
  console.log(`\nRingkasan (${Math.round((Date.now() - t0) / 1000)} dtk): ${hasil.length - gagal} lulus, ${gagal} gagal`);
  for (const [s, v] of Object.entries(perSuite)) console.log(`  ${s}: ${v.lulus} lulus, ${v.gagal} gagal`);
  console.log(`hasil.json di ${OUT}`);
  process.exit(gagal ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
