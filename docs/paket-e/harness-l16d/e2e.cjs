// Uji end-to-end L-16d (panel admin dan instruktur nyaman di HP) di Chromium + Playwright. MANDIRI: hanya butuh `playwright` dan server aplikasi
// uji yang sudah di-seed (lihat README.md). Semua host luar diblokir (CDN, font, Midtrans tidak dihubungi). Hanya DB LOKAL uji.
//
//   SANDI_UJI=... node e2e.cjs <BASE_URL>          atau   BASE=... SANDI_UJI=... node e2e.cjs
//   SANDI_UJI    kata sandi akun uji (satu sandi untuk semua akun); TIDAK ada di repo.
//   AKUN_SUPERADMIN, AKUN_ADMIN, AKUN_INSTRUKTUR, AKUN_INSTRUKTUR_LAIN, AKUN_PESERTA   email akun uji (bawaan: superadmin@, admin@, instructor@, sarah@,
//                student1@trilogika.id; INSTRUKTUR = pemilik kursus yang diuji, INSTRUKTUR_LAIN = instruktur kursus lain).
//   SORTABLE     (opsional) jalur berkas Sortable.min.js 1.15.0 ASLI (mis. `npm pack sortablejs@1.15.0`); dijawabkan lewat page.route untuk permintaan
//                CDN jsdelivr yang tidak terjangkau dari sandbox. Tanpa ini perilaku SERET dilewati ("unverified"). Ini BUKAN CDN asli dan BUKAN perangkat nyata.
//   BASE_SEBELUM (opsional) URL server DASAR (498df0c) pada DB dan storage YANG SAMA; mengaktifkan A9 (selisih piksel desktop, butuh python3 + Pillow + numpy).
//   KELOMPOK     (opsional) mis. KELOMPOK=A atau KELOMPOK=A,B. Bawaan: A,B. (A = hover-none, kepala, tab, tabel bergulir, Sortable, modal; B = kartu pengganti
//                tabel dan kontrol Post/Pre-Test. B butuh data uji dari seed-l16d.php: transaksi, pengguna, pendaftaran, dan kiriman tugas pada kursus uji.)
//   KELUARAN     (opsional) direktori tangkapan layar bukti; bawaan docs/paket-e/bukti-l16d/.
//
// Keluar dengan kode 0 bila semua asersi lulus, 1 bila ada yang gagal, 2 bila skrip crash. Mencetak "RINGKASAN: N lulus, M gagal".
//
// KELOMPOK A (pelaksana A: hover-none, kepala halaman, tab, tabel bergulir, handle seret, modal):
//   A0 kewenangan tidak berubah (kode respons per peran), A1 T13 tombol hover tampak di sentuh dan tetap hover di desktop, A2 kepala halaman menumpuk,
//   A3 tab Edit Kursus bergulir dan tab aktif tampak, A4 tabel Nilai dapat digulir dan kolom Grade/Status/Aksi terjangkau, A5 kolom pertama tabel menempel,
//   A6 SortableJS (handle, gulir dari handle, seret setelah menahan), A7 modal selebar layar dengan Simpan di dasar, A8 audit halaman (lebar, clip, isian 16 px, galat JS),
//   A9 desktop identik piksel (opsional).
//
// KELOMPOK B (pelaksana B: kartu pengganti tabel Transaksi, Pengguna, Pendaftaran Manual, Tugas Harian, Tugas Akhir; kontrol Post/Pre-Test):
//   B0 kode respons per peran (termasuk peserta dan tamu) tidak berubah, B1 kartu di bawah 1024 px dan tabel dari 1024 px (display tr/thead/table),
//   B2 tanpa gulir mendatar, clip = 0, isian >= 16 px, tanpa galat JS di 320/360/390/640, B3 setiap kontrol di baris kartu >= 44 px dan terjangkau tanpa
//   menggulir mendatar, B4 ketukan sentuh nyata pada aksi kartu (modal dan konfirmasi; tanpa mengubah data), B5 per peran (tombol superadmin hanya untuk
//   superadmin, instruktur hanya melihat kiriman kursusnya, data tidak ada di HTML penolakan), B6 T15 Post/Pre-Test (nol kontrol < 24 px, aksi per soal
//   >= 44 px, modal soal tanpa gulir mendatar di 320, desktop tidak berubah), B7 desktop identik piksel (butuh BASE_SEBELUM), B8 kewenangan identik
//   dengan sebelum (kode respons, aksi Livewire, email, uang, id baris per halaman x peran; butuh BASE_SEBELUM).
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const { spawnSync } = require('child_process');

const BASE = (process.argv[2] || process.env.BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const SANDI = process.env.SANDI_UJI;
const KELOMPOK = (process.env.KELOMPOK || 'A,B').split(',').map((s) => s.trim().toUpperCase());
const AKUN = {
    superadmin: process.env.AKUN_SUPERADMIN || 'superadmin@trilogika.id',
    admin: process.env.AKUN_ADMIN || 'admin@trilogika.id',
    instruktur: process.env.AKUN_INSTRUKTUR || 'instructor@trilogika.id',
    lain: process.env.AKUN_INSTRUKTUR_LAIN || 'sarah@trilogika.id',
    peserta: process.env.AKUN_PESERTA || 'student1@trilogika.id',
};
const SORTABLE = process.env.SORTABLE || '';
const KELUARAN = path.resolve(process.env.KELUARAN || path.join(__dirname, '..', 'bukti-l16d'));
const MOBILE_UA = 'Mozilla/5.0 (Linux; Android 13; Pixel 5) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';

if (!SANDI) { console.error('SANDI_UJI belum diisi (kata sandi akun uji lokal; jangan ditaruh di repo).'); process.exit(2); }

const hasil = { lulus: 0, gagal: 0, dilewati: 0 };
const check = (nama, ok, detail = '') => {
    hasil[ok ? 'lulus' : 'gagal']++;
    console.log(`${ok ? 'LULUS' : 'GAGAL'}  ${nama}${detail !== '' ? '   ' + String(detail).slice(0, 300) : ''}`);
};
const lewati = (nama, alasan) => { hasil.dilewati++; console.log(`LEWAT  ${nama}   (unverified: ${alasan})`); };

/** Konteks: <= 700 lebar atau <= 400 tinggi = ponsel (isMobile + hasTouch); selain itu desktop (hover tersedia). Host luar diblokir; SortableJS opsional. */
async function konteks(browser, w, h, { dpr = 1, storageState = null } = {}) {
    const mobile = w <= 700 || h <= 400;
    const o = { viewport: { width: w, height: h }, deviceScaleFactor: dpr, isMobile: mobile, hasTouch: mobile, locale: 'id-ID' };
    if (mobile) o.userAgent = MOBILE_UA;
    if (storageState) o.storageState = storageState;
    const ctx = await browser.newContext(o);
    await ctx.route((u) => !u.href.startsWith(BASE) && !(process.env.BASE_SEBELUM && u.href.startsWith(process.env.BASE_SEBELUM)), (r) => {
        if (SORTABLE && /cdn\.jsdelivr\.net\/npm\/sortablejs@1\.15\.0\/Sortable\.min\.js/.test(r.request().url())) {
            return r.fulfill({ status: 200, contentType: 'application/javascript', body: fs.readFileSync(SORTABLE) });
        }
        return r.abort();
    });
    return ctx;
}

const sesi = {};
/** Masuk lewat FORM sungguhan; simpan storageState per peran. */
async function masuk(browser, peran, base = BASE) {
    const kunci = peran + '@' + base;
    if (sesi[kunci]) return sesi[kunci];
    const ctx = await konteks(browser, 1440, 900);
    const page = await ctx.newPage();
    await page.goto(base + '/login', { waitUntil: 'load' });
    await page.fill('input[name=email]', AKUN[peran]);
    await page.fill('input[name=password]', SANDI);
    await page.press('input[name=password]', 'Enter');
    await page.waitForURL((u) => !u.pathname.includes('login'), { timeout: 20000 }).catch(() => {});
    sesi[kunci] = await ctx.storageState();
    await ctx.close();
    return sesi[kunci];
}

/** Halaman baru: ukuran, peran, tunggu preloader hilang. Mengembalikan galat JS yang tertangkap. */
async function buka(browser, url, { w = 360, h = 640, peran = 'superadmin', dpr = 1, base = BASE, jeda = 600 } = {}) {
    const ctx = await konteks(browser, w, h, { dpr, storageState: await masuk(browser, peran, base) });
    const page = await ctx.newPage();
    const galat = [];
    page.on('pageerror', (e) => galat.push(String(e.message)));
    const respons = await page.goto(base + url, { waitUntil: 'load' });
    await page.waitForSelector('#preloader', { state: 'detached', timeout: 6000 }).catch(() => {});
    if (jeda) await page.waitForTimeout(jeda);
    return { ctx, page, galat, status: respons ? respons.status() : 0 };
}

/** Status HTTP tanpa mengikuti pengalihan (matriks kewenangan). */
async function status(browser, url, peran) {
    const ctx = await konteks(browser, 1440, 900, { storageState: peran ? await masuk(browser, peran) : null });
    const r = await ctx.request.get(BASE + url, { maxRedirects: 0 });
    const kode = r.status();
    await ctx.close();
    return kode;
}

/** Ketuk di tengah elemen (konteks sentuh) atau klik (desktop). */
async function ketuk(page, handle) {
    await handle.scrollIntoViewIfNeeded();
    const b = await handle.boundingBox();
    const sentuh = await page.evaluate(() => matchMedia('(hover: none)').matches);
    if (sentuh) await page.touchscreen.tap(b.x + b.width / 2, b.y + b.height / 2);
    else await page.mouse.click(b.x + b.width / 2, b.y + b.height / 2);
}

// ---- pengukur halaman; rumus mengikuti docs/paket-e/harness-l16/audit-hp.cjs (clip, inp<16) dengan SATU penyempurnaan yang dinyatakan: elemen yang
//      terpotong OLEH leluhurnya di dalam layar (elipsis `truncate`, overflow-hidden) bukan "terpotong di tepi layar" dan tidak dihitung. <main> admin
//      (overflow-x-hidden) tidak dianggap pemotong: dialah yang memotong diam-diam isi yang melebihi layar.
const UKUR = () => {
    const W = document.documentElement.clientWidth;
    const vis = (e) => { const r = e.getBoundingClientRect(), s = getComputedStyle(e); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.opacity !== '0' && r.right > 0; };
    const nama = (e) => e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + ' "' + (e.innerText || e.getAttribute('aria-label') || e.title || e.name || '').trim().replace(/\s+/g, ' ').slice(0, 28) + '"';
    const main = document.querySelector('main');
    const bisaGulirX = (e) => { for (let p = e.parentElement; p; p = p.parentElement) { const o = getComputedStyle(p).overflowX; if ((o === 'auto' || o === 'scroll') && p.scrollWidth > p.clientWidth + 1) return true; } return false; };
    const dipotongLeluhur = (e) => { for (let p = e.parentElement; p && p !== document.body && p !== main; p = p.parentElement) { const o = getComputedStyle(p).overflowX; if ((o === 'hidden' || o === 'clip' || o === 'auto' || o === 'scroll') && p.getBoundingClientRect().right <= W + 1) return true; } return false; };
    const semua = [...document.querySelectorAll('body *')].filter(vis);
    const clip = semua.filter((e) => { const r = e.getBoundingClientRect(); return r.right > W + 2 && r.left < W && !bisaGulirX(e) && !dipotongLeluhur(e) && !e.closest('svg') && !e.closest('[x-cloak]'); });
    const daun = clip.filter((e) => !clip.some((o) => o !== e && e.contains(o)));
    const inp = [...document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]),select,textarea')].filter(vis).filter((e) => parseFloat(getComputedStyle(e).fontSize) < 16);
    return { docW: document.documentElement.scrollWidth, W, clip: daun.map(nama), inp: inp.map(nama) };
};

// ------------------------------------------------------------------------------------------------ penemuan data

/** Id kursus pertama yang punya pelajaran di daftar "Kursus" peran itu (admin: semua kursus; instruktur: miliknya). */
async function cariKursus(browser, peran) {
    const ctx = await konteks(browser, 1440, 900, { storageState: await masuk(browser, peran) });
    const html = await (await ctx.request.get(BASE + '/admin/courses')).text();
    const ids = [...new Set([...html.matchAll(/\/admin\/courses\/(\d+)\/curriculum/g)].map((m) => m[1]))];
    let pilih = null;
    for (const id of ids.slice(0, 8)) {
        const h = await (await ctx.request.get(`${BASE}/admin/courses/${id}/curriculum`)).text();
        if (/data-lesson-id=/.test(h)) { pilih = id; break; }
    }
    await ctx.close();
    return pilih;
}

// Urutan pelajaran asli yang HARUS pulih walau uji seret gagal di tengah jalan (dipulihkan di `finally` utama).
const PEMULIHAN = { kid: null, urutan: null };

/** Pulihkan urutan pelajaran (aksi Livewire yang sama dengan seret: updateLessonOrder; Livewire.find() sudah mengembalikan objek $wire) supaya data uji tidak berubah. */
async function pulihkan(page, urutan) {
    await page.evaluate((ids) => { const id = document.querySelector('[data-lesson-id]').closest('[wire\\:id]').getAttribute('wire:id'); return Livewire.find(id).updateLessonOrder(ids); }, urutan.split(','));
    await page.waitForTimeout(900);
}

// ------------------------------------------------------------------------------------------------ KELOMPOK A

const UKURAN_HP = [[320, 568], [360, 640], [390, 844], [640, 360]];

async function kelompokA(browser) {
    const K = { instruktur: await cariKursus(browser, 'instruktur'), superadmin: await cariKursus(browser, 'superadmin') };
    console.log(`kursus uji: instruktur pemilik = ${K.instruktur}, superadmin = ${K.superadmin}`);
    if (!K.instruktur || !K.superadmin) { check('A0 data uji: kursus dengan pelajaran ditemukan', false, JSON.stringify(K)); return; }
    const kid = K.instruktur;

    // ---------------------------------------------------------------- A0 kewenangan tidak berubah (kode respons per peran)
    console.log('\n# A0 kewenangan per peran tidak berubah (kode respons rute panel)');
    {
        const matriks = [
            // [url, peran, kode yang diharapkan]
            [`/admin/courses/${kid}/curriculum`, 'instruktur', 200], [`/admin/courses/${kid}/curriculum`, 'lain', 403], [`/admin/courses/${kid}/curriculum`, 'admin', 200],
            [`/admin/courses/${kid}/curriculum`, 'superadmin', 200], [`/admin/courses/${kid}/curriculum`, null, 302],
            [`/admin/courses/${kid}/grades`, 'instruktur', 200], [`/admin/courses/${kid}/grades`, 'lain', 403],
            [`/admin/courses/${kid}/edit?tab=lesson-submissions`, 'instruktur', 200], [`/admin/courses/${kid}/edit?tab=lesson-submissions`, 'lain', 403],
            ['/admin/users', 'instruktur', 403], ['/admin/users', 'admin', 200], ['/admin/users', 'superadmin', 200],
            ['/admin/transactions', 'instruktur', 403], ['/admin/promo-codes', 'instruktur', 403], ['/admin/promo-codes', 'admin', 200],
            ['/admin/help-center/articles', 'instruktur', 403], ['/admin/help-center/articles', 'admin', 200],
        ];
        const salah = [];
        for (const [url, peran, kode] of matriks) {
            const k = await status(browser, url, peran);
            if (k !== kode) salah.push(`${peran || 'tamu'} ${url} = ${k} (harus ${kode})`);
        }
        check(`A0 ${matriks.length} kombinasi peran x rute memberi kode respons yang sama dengan sebelum perubahan`, salah.length === 0, salah.join(' | '));
    }

    // ---------------------------------------------------------------- A1 T13: tombol hover-saja
    console.log('\n# A1 T13: Pratinjau/Ubah/Hapus pelajaran tampak di layar sentuh, tetap hover di desktop');
    for (const [peran, id] of [['instruktur', K.instruktur], ['superadmin', K.superadmin]]) {
        for (const [w, h] of UKURAN_HP) {
            const { ctx, page } = await buka(browser, `/admin/courses/${id}/curriculum`, { w, h, peran });
            const r = await page.evaluate(() => {
                const baris = [...document.querySelectorAll('[data-lesson-id]')];
                const tombol = baris.flatMap((b) => ['a[title="Preview Lesson"]', 'button[title="Edit Lesson"]', 'button[title="Delete Lesson"]'].map((s) => b.querySelector(s)).filter(Boolean));
                return {
                    hoverNone: matchMedia('(hover: none)').matches, baris: baris.length, tombol: tombol.length,
                    kurang1: tombol.filter((t) => parseFloat(getComputedStyle(t).opacity) < 1).length,
                    kecil: tombol.filter((t) => { const b = t.getBoundingClientRect(); return b.width < 43.5 || b.height < 43.5; }).length,
                    diLuar: tombol.filter((t) => { const b = t.getBoundingClientRect(); return b.right > document.documentElement.clientWidth + 1 || b.left < -1; }).length,
                };
            });
            check(`A1 ${peran} ${w}x${h}: (hover: none) benar, ${r.tombol} tombol aksi pelajaran semuanya opasitas 1, >= 44 px, di dalam layar`, r.hoverNone && r.baris > 0 && r.tombol === r.baris * 3 && r.kurang1 === 0 && r.kecil === 0 && r.diLuar === 0, JSON.stringify(r));
            await ctx.close();
        }
    }
    {   // ketukan sentuh nyata: Ubah membuka modal pelajaran, Pratinjau punya tujuan, Hapus meminta konfirmasi (tanpa menghapus)
        const { ctx, page } = await buka(browser, `/admin/courses/${kid}/curriculum`, { w: 360, h: 640, peran: 'instruktur' });
        const sebelum = await page.locator('[data-lesson-id]').count();
        const pratinjau = await page.locator('[data-lesson-id] a[title="Preview Lesson"]').first().evaluate((a) => ({ href: a.getAttribute('href'), target: a.target }));
        check('A1 Pratinjau: tautan ke kelas (Mode Preview) di tab baru', /\/classroom|\/kelas|\/learn|\//.test(pratinjau.href || '') && pratinjau.target === '_blank', JSON.stringify(pratinjau));
        let pesan = null;
        page.once('dialog', async (d) => { pesan = d.message(); await d.dismiss(); });
        await ketuk(page, page.locator('[data-lesson-id] button[title="Delete Lesson"]').first());
        await page.waitForTimeout(700);
        check('A1 Hapus pelajaran: ketukan sentuh memicu konfirmasi (wire:confirm utuh) dan pelajaran TIDAK terhapus saat dibatalkan', !!pesan && /Hapus pelajaran ini/.test(pesan) && (await page.locator('[data-lesson-id]').count()) === sebelum, pesan || 'tanpa dialog');
        await ketuk(page, page.locator('[data-lesson-id] button[title="Edit Lesson"]').first());
        await page.waitForSelector('.modal-hp', { timeout: 8000 }).catch(() => {});
        check('A1 Ubah pelajaran: ketukan sentuh membuka modal pelajaran', (await page.locator('.modal-hp:visible').count()) >= 1);
        await ctx.close();
    }
    for (const peran of ['instruktur', 'superadmin']) {   // desktop: tetap hover
        const { ctx, page } = await buka(browser, `/admin/courses/${peran === 'instruktur' ? K.instruktur : K.superadmin}/curriculum`, { w: 1440, h: 900, peran });
        const hover = await page.evaluate(() => matchMedia('(hover: none)').matches);
        const sel = '[data-lesson-id] button[title="Edit Lesson"]';
        const sebelum = await page.locator(sel).first().evaluate((e) => getComputedStyle(e).opacity);
        await page.locator('[data-lesson-id]').first().hover();
        await page.waitForTimeout(500);
        const sesudah = await page.locator(sel).first().evaluate((e) => getComputedStyle(e).opacity);
        check(`A1 ${peran} 1440x900 (mouse): (hover: none) salah, tombol tersembunyi (opasitas 0) lalu tampak (1) saat baris di-hover`, hover === false && sebelum === '0' && sesudah === '1', `hoverNone=${hover} sebelum=${sebelum} sesudah=${sesudah}`);
        await ctx.close();
    }

    // ---------------------------------------------------------------- A2 kepala halaman menumpuk
    console.log('\n# A2 T14: kepala halaman menumpuk di bawah lg dan baris dari lg');
    for (const [nama, url] of [['Kurikulum', `/admin/courses/${kid}/curriculum`], ['Edit Kursus', `/admin/courses/${kid}/edit`], ['Nilai Peserta', `/admin/courses/${kid}/grades`]]) {
        for (const [w, h, harapan] of [[360, 640, 'column'], [640, 360, 'column'], [1024, 768, 'row'], [1440, 900, 'row']]) {
            const { ctx, page } = await buka(browser, url, { w, h, peran: 'instruktur' });
            const r = await page.evaluate(() => {
                // kepala = leluhur terdekat judul (h1/h2) yang flex dan berisi >= 2 anak (judul + tombol)
                const judul = document.querySelector('main h1, main h2'); let kepala = null;
                for (let e = judul && judul.parentElement; e && e.tagName !== 'MAIN'; e = e.parentElement) { if (getComputedStyle(e).display === 'flex' && e.children.length >= 2) { kepala = e; break; } }
                const W = document.documentElement.clientWidth;
                const lewat = [...document.querySelectorAll('main a, main button')].filter((e) => { const b = e.getBoundingClientRect(); return b.width > 0 && b.right > W + 2 && b.left < W && !e.closest('nav.-mb-px'); }).map((e) => (e.innerText || '').trim().slice(0, 20));
                return { dir: kepala ? getComputedStyle(kepala).flexDirection : null, clip: lewat };
            });
            const ok = r.dir === harapan && (w >= 1024 || r.clip.length === 0);
            check(`A2 ${nama} ${w}x${h}: kepala flex-${harapan}${w < 1024 ? ' dan tidak ada tombol melewati layar' : ''}`, ok, JSON.stringify(r));
            await ctx.close();
        }
    }

    // ---------------------------------------------------------------- A3 tab Edit Kursus
    console.log('\n# A3 T14: tab Edit Kursus dapat digulir, tab aktif tampak, desktop tidak menggulir');
    for (const tab of ['', '?tab=curriculum', '?tab=submissions', '?tab=lesson-submissions']) {
        for (const [w, h] of [[320, 568], [360, 640], [640, 360]]) {
            const { ctx, page } = await buka(browser, `/admin/courses/${kid}/edit${tab}`, { w, h, peran: 'instruktur' });
            const r = await page.evaluate(() => {
                const nav = document.querySelector('nav.-mb-px'); const aktif = nav.querySelectorAll('[aria-current=page]'); const n = nav.getBoundingClientRect();
                const a = aktif[0] ? aktif[0].getBoundingClientRect() : null;
                return { overflowX: getComputedStyle(nav).overflowX, bisaGulir: nav.scrollWidth > nav.clientWidth + 1, scrollLeft: Math.round(nav.scrollLeft), nAktif: aktif.length, aktif: aktif[0] ? aktif[0].innerText.trim().replace(/\s+/g, ' ') : null,
                    aktifTampak: !!a && a.left >= n.left - 1 && a.right <= n.right + 1, mainTop: document.querySelector('main').scrollTop, tautanMenyusut: [...nav.children].filter((c) => c.getBoundingClientRect().height > 60).length };
            });
            const ok = r.overflowX === 'auto' && r.nAktif === 1 && r.aktifTampak && r.mainTop === 0 && r.tautanMenyusut === 0 && (w >= 640 ? true : r.bisaGulir);
            check(`A3 Edit Kursus ${tab || 'info'} ${w}x${h}: nav bergulir, tepat satu aria-current, tab aktif tampak penuh, <main> tidak ikut tergulir`, ok, JSON.stringify(r));
            await ctx.close();
        }
    }
    {   // ketukan sentuh pada tab ke-4 berpindah halaman; desktop: nav tidak bergulir
        const { ctx, page } = await buka(browser, `/admin/courses/${kid}/edit`, { w: 360, h: 640, peran: 'instruktur' });
        const tab = page.locator('nav.-mb-px a', { hasText: 'Tugas Harian' });
        await tab.evaluate((e) => e.scrollIntoView({ inline: 'end', block: 'nearest' }));
        await ketuk(page, tab);
        await page.waitForURL(/tab=lesson-submissions/, { timeout: 8000 }).catch(() => {});
        check('A3 ketukan sentuh pada tab "Tugas Harian" (di luar layar sebelum digulir) berpindah halaman', /tab=lesson-submissions/.test(page.url()), page.url());
        await ctx.close();
        const d = await buka(browser, `/admin/courses/${kid}/edit?tab=submissions`, { w: 1440, h: 900, peran: 'instruktur' });
        const r = await d.page.evaluate(() => { const n = document.querySelector('nav.-mb-px'); return { bisaGulir: n.scrollWidth > n.clientWidth + 1, overflowX: getComputedStyle(n).overflowX }; });
        check('A3 desktop 1440: nav tab tidak bergulir dan tanpa overflow (perilaku lama)', !r.bisaGulir && r.overflowX === 'visible', JSON.stringify(r));
        await d.ctx.close();
    }

    // ---------------------------------------------------------------- A4 tabel Nilai
    console.log('\n# A4 T14: tabel Nilai Peserta dapat digulir; Grade, Status, Aksi terjangkau');
    for (const [w, h] of [[320, 568], [360, 640], [640, 360]]) {
        const { ctx, page } = await buka(browser, `/admin/courses/${kid}/grades`, { w, h, peran: 'instruktur' });
        const ada = await page.locator('tbody tr td[colspan]').count();
        if (ada > 0) { lewati(`A4 Nilai ${w}x${h}`, 'tidak ada data nilai pada kursus uji'); await ctx.close(); continue; }
        const r = await page.evaluate(async () => {
            const tabel = document.querySelector('main table'); const wadah = tabel.closest('.overflow-x-auto');
            const awal = { bisaGulir: !!wadah && wadah.scrollWidth > wadah.clientWidth + 1, overflowX: wadah && getComputedStyle(wadah).overflowX };
            wadah.scrollLeft = wadah.scrollWidth;
            await new Promise((r) => setTimeout(r, 200));
            const w = wadah.getBoundingClientRect(); const th = [...tabel.querySelectorAll('thead th')];
            const cari = (t) => th.find((x) => x.innerText.trim().toLowerCase() === t);
            const dalam = (e) => { const b = e.getBoundingClientRect(); return b.left >= w.left - 1 && b.right <= w.right + 1; };
            return { ...awal, grade: dalam(cari('grade')), status: dalam(cari('status')), aksi: dalam(cari('aksi')), tombol: !!tabel.querySelector('tbody button') && dalam(tabel.querySelector('tbody tr:first-child button')) };
        });
        check(`A4 Nilai ${w}x${h}: tabel di wadah overflow-x-auto, bisa digulir, Grade/Status/Aksi dan tombol Hitung Ulang masuk layar setelah digulir`, r.bisaGulir && r.overflowX === 'auto' && r.grade && r.status && r.aksi && r.tombol, JSON.stringify(r));
        await ctx.close();
    }

    // ---------------------------------------------------------------- A5 kolom pertama menempel
    console.log('\n# A5 kolom pertama tabel panel menempel saat digulir (bawah lg); tidak menempel di desktop');
    const TABEL = [['Nilai', `/admin/courses/${kid}/grades`, 'instruktur'], ['Kursus', '/admin/courses', 'superadmin'], ['Promo', '/admin/promo-codes', 'superadmin'], ['Outbox FMS', '/admin/fms-outbox', 'superadmin'],
        ['In-House', '/admin/inhouse-requests', 'superadmin'], ['Artikel Bantuan', '/admin/help-center/articles', 'superadmin'], ['Dasbor (kursus teratas)', '/admin/dashboard', 'superadmin']];
    for (const [nama, url, peran] of TABEL) {
        const { ctx, page } = await buka(browser, url, { w: 360, h: 640, peran });
        const r = await page.evaluate(async () => {
            const tabel = [...document.querySelectorAll('main table')].find((t) => t.querySelector('tbody tr td:not([colspan])')); if (!tabel) return { tanpaData: true };
            const wadah = tabel.closest('.overflow-x-auto'); const td = tabel.querySelector('tbody tr td:first-child'); const th = tabel.querySelector('thead th:first-child');
            const pos = getComputedStyle(td).position + '/' + getComputedStyle(th).position;
            const bisaGulir = wadah.scrollWidth > wadah.clientWidth + 1;
            wadah.scrollLeft = Math.min(240, wadah.scrollWidth - wadah.clientWidth);
            await new Promise((r) => setTimeout(r, 200));
            const L = wadah.getBoundingClientRect().left;
            // judul/nama/email di kolom pertama: tidak lagi diringkas jadi satu baris berelipsis (tinjauan F4); membungkus (dua baris) atau terbaca utuh
            const tunggal = [...tabel.querySelectorAll('tbody tr td:first-child *')].filter((e) => { const c = getComputedStyle(e); return e.children.length === 0 && c.textOverflow === 'ellipsis' && c.whiteSpace === 'nowrap' && e.scrollWidth > e.clientWidth + 1; }).length;
            return { pos, bisaGulir, scrollLeft: Math.round(wadah.scrollLeft), tdKiri: Math.round(td.getBoundingClientRect().left - L), thKiri: Math.round(th.getBoundingClientRect().left - L), lebarKolom: Math.round(td.getBoundingClientRect().width), lebarWadah: Math.round(wadah.clientWidth), tunggal };
        });
        if (r.tanpaData) { lewati(`A5 ${nama}`, 'tabel tanpa baris data'); await ctx.close(); continue; }
        check(`A5 ${nama} 360x640: td dan th kolom pertama sticky, tetap di tepi kiri setelah digulir ${r.scrollLeft} px, lebar kolom <= 60% wadah`, r.pos === 'sticky/sticky' && r.bisaGulir && r.scrollLeft > 0 && Math.abs(r.tdKiri) <= 2 && Math.abs(r.thKiri) <= 2 && r.lebarKolom <= r.lebarWadah * 0.6, JSON.stringify(r));
        if (['Nilai', 'Kursus', 'Artikel Bantuan', 'Dasbor (kursus teratas)'].includes(nama)) check(`A5 ${nama} 360x640: judul/nama/email kolom pertama membungkus, bukan elipsis satu baris`, r.tunggal === 0, `elemen berelipsis satu baris: ${r.tunggal}`);
        await ctx.close();
        const d = await buka(browser, url, { w: 1440, h: 900, peran });
        const pd = await d.page.evaluate(() => { const t = [...document.querySelectorAll('main table')].find((x) => x.querySelector('tbody tr td:not([colspan])')); return getComputedStyle(t.querySelector('tbody tr td:first-child')).position; });
        check(`A5 ${nama} 1440x900: kolom pertama TIDAK menempel (position static)`, pd === 'static', pd);
        await d.ctx.close();
    }

    // ---------------------------------------------------------------- A6 SortableJS
    console.log('\n# A6 SortableJS di Kurikulum (SortableJS ASLI dari berkas SORTABLE, bukan CDN dan bukan perangkat nyata)');
    if (!SORTABLE) {
        lewati('A6 seret Sortable (gulir dari handle, seret setelah menahan, desktop mouse)', 'SORTABLE=<Sortable.min.js 1.15.0> belum diisi; CDN jsdelivr tidak terjangkau dari sandbox');
    } else {
        const { ctx, page, galat } = await buka(browser, `/admin/courses/${kid}/curriculum`, { w: 360, h: 640, peran: 'instruktur', dpr: 2 });
        const cdp = await ctx.newCDPSession(page);
        const urutan = () => page.evaluate(() => [...document.querySelectorAll('[data-lesson-id]')].slice(0, 6).map((e) => e.dataset.lessonId).join(','));
        const gulir = () => page.evaluate(() => document.querySelector('main').scrollTop);
        const sentuh = (type, x, y) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: type === 'touchEnd' ? [] : [{ x, y, id: 1 }] });
        const geser = async (x, y0, y1, tahan, langkah = 12, jeda = 16) => {
            await sentuh('touchStart', x, y0); if (tahan) await page.waitForTimeout(tahan);
            for (let i = 1; i <= langkah; i++) { await sentuh('touchMove', x, y0 + ((y1 - y0) * i) / langkah); await page.waitForTimeout(jeda); }
            await page.waitForTimeout(80); await sentuh('touchEnd', x, y1); await page.waitForTimeout(900);
        };
        const siap = async () => {
            await page.evaluate(() => { const e = document.querySelector('[data-lesson-id]'); const m = document.querySelector('main'); m.scrollTop = e.getBoundingClientRect().top + m.scrollTop - 220; });
            await page.waitForTimeout(300);
            return page.evaluate(() => { const b = [...document.querySelectorAll('[data-lesson-id]')].slice(0, 2); const hd = b[0].querySelector('.drag-handle').getBoundingClientRect(); const r0 = b[0].getBoundingClientRect(); const r1 = b[1].getBoundingClientRect();
                const judul = b[0].querySelector('h4').getBoundingClientRect(); return { hx: hd.left + hd.width / 2, hy: hd.top + hd.height / 2, hw: hd.width, hh: hd.height, r1y: r1.top + r1.height / 2, bx: judul.left + 20, by: judul.top + judul.height / 2 }; });
        };
        const muat = async () => { await page.goto(`${BASE}/admin/courses/${kid}/curriculum`, { waitUntil: 'load' }); await page.waitForTimeout(900); };
        const awal = await urutan();
        PEMULIHAN.kid = kid; PEMULIHAN.urutan = awal;
        const opsi = await page.evaluate(() => { const s = window.Sortable && window.Sortable.get(document.querySelector('[data-lesson-id]').parentElement); return s ? { delay: s.options.delay, delayOnTouchOnly: s.options.delayOnTouchOnly, touchStartThreshold: s.options.touchStartThreshold, handle: s.options.handle } : null; });
        check('A6 opsi Sortable terpasang: handle .drag-handle, delay 150, delayOnTouchOnly, touchStartThreshold 5', !!opsi && opsi.handle === '.drag-handle' && opsi.delay === 150 && !!opsi.delayOnTouchOnly && opsi.touchStartThreshold === 5, JSON.stringify(opsi));
        let g = await siap();
        check('A6 handle seret >= 44 x 44 px di 360x640', g.hw >= 43.5 && g.hh >= 43.5, `${Math.round(g.hw)}x${Math.round(g.hh)}`);
        let s0 = await gulir(); await geser(g.hx, g.hy, g.hy - 150, 0, 10, 12);
        let r = { urutan: await urutan(), delta: (await gulir()) - s0 };
        check('A6 (A) geser langsung dari handle = menggulir halaman (>= 50 px) dan urutan TIDAK berubah', r.delta >= 50 && r.urutan === awal, JSON.stringify(r));
        await muat(); g = await siap(); s0 = await gulir(); await geser(g.bx, g.by, g.by - 150, 0, 10, 12);
        r = { urutan: await urutan(), delta: (await gulir()) - s0 };
        check('A6 (C) geser dari badan baris = menggulir halaman dan urutan tidak berubah', r.delta >= 50 && r.urutan === awal, JSON.stringify(r));
        await muat(); g = await siap(); await geser(g.hx, g.hy, g.r1y + 20, 300, 14, 20);
        const sesudah = await urutan();
        check('A6 (B) menahan 300 ms lalu menyeret dari handle MENGUBAH urutan', sesudah !== awal, `${awal} -> ${sesudah}`);
        // pemulihan urutan lewat aksi Livewire yang sama dengan seret (updateLessonOrder), supaya data uji tidak berubah
        await pulihkan(page, awal);
        await page.waitForTimeout(900); await muat();
        check('A6 urutan awal dipulihkan', (await urutan()) === awal, await urutan());
        await ctx.close();
        const d = await buka(browser, `/admin/courses/${kid}/curriculum`, { w: 1440, h: 900, peran: 'instruktur' });
        const hd = await d.page.evaluate(() => { const h = [...document.querySelectorAll('.drag-handle')].slice(0, 2).map((e) => e.getBoundingClientRect()); return h.map((b) => ({ x: b.left + b.width / 2, y: b.top + b.height / 2, w: Math.round(b.width) })); });
        const a0 = await d.page.evaluate(() => [...document.querySelectorAll('[data-lesson-id]')].slice(0, 6).map((e) => e.dataset.lessonId).join(','));
        await d.page.mouse.move(hd[0].x, hd[0].y); await d.page.mouse.down(); await d.page.mouse.move(hd[1].x, hd[1].y + 30, { steps: 12 }); await d.page.mouse.up(); await d.page.waitForTimeout(900);
        const a1 = await d.page.evaluate(() => [...document.querySelectorAll('[data-lesson-id]')].slice(0, 6).map((e) => e.dataset.lessonId).join(','));
        check('A6 desktop 1440 (mouse): handle tetap 32 px dan seret langsung mengubah urutan tanpa penundaan', hd[0].w === 32 && a1 !== a0, `${a0} -> ${a1}, handle ${hd[0].w}px`);
        await pulihkan(d.page, a0);
        await d.page.waitForTimeout(900);
        check('A6 tanpa galat JS pada Kurikulum dengan SortableJS tersedia', galat.length === 0 && d.galat.length === 0, [...galat, ...d.galat].join(' | '));
        await d.ctx.close();
    }

    // ---------------------------------------------------------------- A7 modal
    console.log('\n# A7 modal: selebar layar, tidak lebih tinggi dari layar, isi menggulir di dalam, Simpan di dasar (tanpa menggulir); desktop tidak berubah');
    const MODAL = [
        ['Kurikulum: modul', `/admin/courses/${kid}/curriculum`, 'instruktur', 'button:has-text("Tambah Modul")'],
        ['Kurikulum: pelajaran', `/admin/courses/${kid}/curriculum`, 'instruktur', '[data-lesson-id] button[title="Edit Lesson"]'],
        ['Tugas Akhir: nilai', `/admin/courses/${kid}/edit?tab=submissions`, 'instruktur', '[wire\\:click^="openGradingModal"]'],
        ['Tugas Harian: nilai', `/admin/courses/${kid}/edit?tab=lesson-submissions`, 'instruktur', '[wire\\:click^="openGradingModal"]'],
        ['Post-Test: soal', `/admin/courses/${kid}/post-test`, 'instruktur', 'button[wire\\:click="openQuestionModal"]'],
        ['Post-Test: impor', `/admin/courses/${kid}/post-test`, 'instruktur', 'button[wire\\:click="openBulkModal"]'],
        ['Pre-Test: soal', `/admin/courses/${kid}/pre-test`, 'instruktur', 'button[wire\\:click="openQuestionModal"]'],
        ['Pre-Test: impor', `/admin/courses/${kid}/pre-test`, 'instruktur', 'button[wire\\:click="openBulkModal"]'],
        ['Pengguna: tambah', '/admin/users', 'superadmin', 'button[wire\\:click="create"]'],
        ['Transaksi: detail', '/admin/transactions', 'superadmin', '[wire\\:click^="viewDetail"]'],
        ['Transaksi: ubah status', '/admin/transactions', 'superadmin', '[wire\\:click^="openStatusModal"]'],
        ['Promo: buat', '/admin/promo-codes', 'superadmin', 'button[wire\\:click="create()"]'],
        ['Kursus: buat', '/admin/courses', 'superadmin', 'button[wire\\:click="create()"]'],
        ['Kategori: tambah', '/admin/categories', 'superadmin', 'button[wire\\:click="create()"]'],
        ['Kategori Bantuan: tambah', '/admin/help-center/categories', 'superadmin', 'button[wire\\:click="create()"]'],
        ['Artikel Bantuan: tambah', '/admin/help-center/articles', 'superadmin', 'button[wire\\:click="create()"]'],
    ];
    MODAL.push(['Tugas Akhir (rute mandiri): nilai', `/admin/courses/${kid}/submissions`, 'instruktur', '[wire\\:click^="openGradingModal"]']);
    {   // Kelola Pertanyaan (kuis pelajaran): URL ditemukan dari baris pelajaran di Kurikulum (pelajaran bertipe kuis); bila tidak ada, dilewati.
        const { ctx, page } = await buka(browser, `/admin/courses/${kid}/curriculum`, { w: 1440, h: 900, peran: 'instruktur', jeda: 300 });
        const ids = await page.evaluate(() => [...document.querySelectorAll('[data-lesson-id]')].map((e) => e.dataset.lessonId));
        await ctx.close();
        let urlSoal = null;
        for (const id of ids) {
            const k = await status(browser, `/admin/lessons/${id}/questions`, 'instruktur');
            if (k === 200) { urlSoal = `/admin/lessons/${id}/questions`; break; }
        }
        if (urlSoal) {
            MODAL.push(['Kelola Pertanyaan: soal', urlSoal, 'instruktur', 'button[wire\\:click="openModal"]']);
            MODAL.push(['Kelola Pertanyaan: impor', urlSoal, 'instruktur', 'button[wire\\:click="openBulkModal"]']);
        } else { lewati('A7 Kelola Pertanyaan', 'tidak ada pelajaran kuis yang dapat dibuka pada data uji'); }
    }
    const UKUR_MODAL = () => {
        const tampak = [...document.querySelectorAll('.modal-hp')].filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0; });
        const p = tampak[0]; if (!p) return null;
        const r = p.getBoundingClientRect(); const f = [...p.querySelectorAll('.modal-hp-foot')].concat([...document.querySelectorAll('.modal-hp-foot')]).find((e) => e.getBoundingClientRect().height > 0);
        const fr = f ? f.getBoundingClientRect() : null;
        return { n: tampak.length, kiri: Math.round(r.left), lebar: Math.round(r.width), atas: Math.round(r.top), bawah: Math.round(r.bottom), W: innerWidth, H: innerHeight, gulirY: p.scrollHeight > p.clientHeight + 1,
            gulirX: p.scrollWidth > p.clientWidth + 1, pos: f ? getComputedStyle(f).position : null, fAtas: fr && Math.round(fr.top), fBawah: fr && Math.round(fr.bottom), docX: document.documentElement.scrollWidth > innerWidth,
            // tombol di bilah aksi (Simpan/Batal/Tutup): tinggi terkecil, harus >= 44 px (tinjauan: sebelumnya 36-40 px di Nilai Tugas, Ubah Status, Detail Transaksi, Kelola Pertanyaan)
            tombolMin: f ? (() => { const t = [...f.querySelectorAll('button')].map((b) => b.getBoundingClientRect().height).filter((x) => x > 0); return t.length ? Math.round(Math.min(...t) * 10) / 10 : null; })() : null };
    };
    for (const [w, h] of [[360, 640], [320, 568], [640, 360]]) {
        for (const [nama, url, peran, pembuka] of MODAL) {
            const { ctx, page } = await buka(browser, url, { w, h, peran, jeda: 400 });
            const el = page.locator(pembuka).first();
            if ((await el.count()) === 0) { lewati(`A7 ${nama} ${w}x${h}`, 'pembuka tidak ada (data uji kosong)'); await ctx.close(); continue; }
            await ketuk(page, el);
            await page.waitForSelector('.modal-hp', { timeout: 9000 }).catch(() => {});
            await page.waitForTimeout(500);
            const m = await page.evaluate(UKUR_MODAL);
            if (!m) { check(`A7 ${nama} ${w}x${h}: modal terbuka`, false, 'tidak ada .modal-hp tampak'); await ctx.close(); continue; }
            const selebar = Math.abs(m.kiri) <= 1 && Math.abs(m.lebar - m.W) <= 1;
            const muat = m.atas >= -1 && m.bawah <= m.H + 1;
            const bilah = m.fBawah === null || (m.fAtas >= -1 && m.fBawah <= m.H + 1 && m.pos === 'sticky');
            const tanpaGulirX = !m.gulirX || /openQuestionModal/.test(pembuka);   // baris opsi soal diperbaiki di T15 (kelompok B)
            const tombol44 = m.tombolMin === null || m.tombolMin >= 43.5;
            check(`A7 ${nama} ${w}x${h}: panel selebar layar, tidak lebih tinggi dari layar, bilah aksi sticky dan terlihat tanpa menggulir, tanpa gulir mendatar, tombol bilah >= 44 px`, selebar && muat && bilah && tanpaGulirX && !m.docX && tombol44, JSON.stringify(m));
            await ctx.close();
        }
    }
    for (const [nama, url, peran, pembuka] of MODAL.filter((m) => !/Kategori:|pelajaran|modul/.test(m[0]))) {
        const { ctx, page } = await buka(browser, url, { w: 1440, h: 900, peran, jeda: 400 });
        const el = page.locator(pembuka).first();
        if ((await el.count()) === 0) { await ctx.close(); continue; }
        await el.click(); await page.waitForSelector('.modal-hp', { timeout: 9000 }).catch(() => {}); await page.waitForTimeout(500);
        const m = await page.evaluate(UKUR_MODAL);
        check(`A7 ${nama} 1440x900: desktop tidak berubah (panel TIDAK selebar layar, bilah aksi tidak sticky)`, !!m && m.lebar < 1000 && m.kiri > 100 && m.pos !== 'sticky', JSON.stringify(m));
        await ctx.close();
    }

    // ---------------------------------------------------------------- A8 audit halaman
    console.log('\n# A8 audit halaman panel: scrollWidth <= lebar, clip = 0, isian >= 16 px, tanpa galat JS baru');
    const HALAMAN = [
        ['Kurikulum', `/admin/courses/${kid}/curriculum`, ['instruktur', 'superadmin']], ['Edit Kursus: info', `/admin/courses/${kid}/edit`, ['instruktur', 'superadmin']],
        ['Edit Kursus: kurikulum', `/admin/courses/${kid}/edit?tab=curriculum`, ['instruktur']], ['Edit Kursus: Tugas Akhir', `/admin/courses/${kid}/edit?tab=submissions`, ['instruktur']],
        ['Edit Kursus: Tugas Harian', `/admin/courses/${kid}/edit?tab=lesson-submissions`, ['instruktur']], ['Nilai Peserta', `/admin/courses/${kid}/grades`, ['instruktur', 'superadmin']],
        ['Kursus', '/admin/courses', ['instruktur', 'superadmin']], ['Pengguna', '/admin/users', ['admin', 'superadmin']], ['Promo', '/admin/promo-codes', ['superadmin']], ['Kategori', '/admin/categories', ['superadmin']],
        ['Artikel Bantuan', '/admin/help-center/articles', ['superadmin']], ['Kategori Bantuan', '/admin/help-center/categories', ['superadmin']], ['Outbox FMS', '/admin/fms-outbox', ['superadmin']],
        ['In-House', '/admin/inhouse-requests', ['superadmin']], ['Kode Alumni', '/admin/alumni-codes', ['superadmin']], ['Dasbor', '/admin/dashboard', ['superadmin', 'instruktur']],
    ];
    const galatBaru = [];
    for (const [w, h] of UKURAN_HP) {
        const bermasalah = [];
        let n = 0;
        for (const [nama, url, perans] of HALAMAN) {
            for (const peran of perans) {
                const { ctx, page, galat, status: st } = await buka(browser, url, { w, h, peran, jeda: 500 });
                const m = await page.evaluate(UKUR);
                n++;
                if (st !== 200 || m.docW > m.W || m.clip.length > 0 || m.inp.length > 0) bermasalah.push(`${peran} ${nama}: st=${st} docW=${m.docW}/${m.W} clip=${JSON.stringify(m.clip.slice(0, 3))} inp<16=${m.inp.length}`);
                for (const g of galat) if (!/Sortable is not defined/.test(g) || SORTABLE) galatBaru.push(`${peran} ${nama}: ${g}`);
                await ctx.close();
            }
        }
        check(`A8 ${w}x${h}: ${n} halaman x peran: status 200, scrollWidth <= lebar, clip = 0, isian < 16 px = 0`, bermasalah.length === 0, bermasalah.join(' | '));
    }
    check('A8 tanpa galat JS baru (selain "Sortable is not defined" bila CDN diblokir dan SORTABLE tidak diisi)', galatBaru.length === 0, [...new Set(galatBaru)].slice(0, 4).join(' | '));
}

// ------------------------------------------------------------------------------------------------ A9 selisih piksel desktop

async function pikselDesktop(browser) {
    console.log('\n# A9 desktop (>= 1024 px) tidak berubah: selisih piksel sebelum/sesudah (butuh BASE_SEBELUM pada DB dan storage yang SAMA)');
    if (!process.env.BASE_SEBELUM) { lewati('A9 selisih piksel desktop', 'isi BASE_SEBELUM=http://127.0.0.1:<port> (server dasar 498df0c pada DB dan storage yang sama)'); return; }
    const kid = await cariKursus(browser, 'instruktur');
    const HAL = [['kurikulum', `/admin/courses/${kid}/curriculum`, 'instruktur'], ['edit', `/admin/courses/${kid}/edit`, 'instruktur'], ['edit-kurikulum', `/admin/courses/${kid}/edit?tab=curriculum`, 'superadmin'],
        ['nilai', `/admin/courses/${kid}/grades`, 'instruktur'], ['kursus', '/admin/courses', 'superadmin'], ['promo', '/admin/promo-codes', 'superadmin'], ['kategori', '/admin/categories', 'superadmin'],
        ['artikel', '/admin/help-center/articles', 'superadmin'], ['kategori-bantuan', '/admin/help-center/categories', 'superadmin'], ['fms', '/admin/fms-outbox', 'superadmin'], ['inhouse', '/admin/inhouse-requests', 'superadmin'],
        ['pengguna', '/admin/users', 'superadmin'], ['posttest', `/admin/courses/${kid}/post-test`, 'instruktur'], ['pretest', `/admin/courses/${kid}/pre-test`, 'instruktur']];
    const tmp = fs.mkdtempSync(path.join(require('os').tmpdir(), 'l16d-piksel-'));
    for (const [nama, base] of [['sebelum', process.env.BASE_SEBELUM], ['sesudah', BASE]]) {
        for (const [w, h] of [[1440, 900], [1280, 800], [1024, 768]]) {
            for (const [hal, url, peran] of HAL) {
                const ctx = await konteks(browser, w, h, { storageState: await masuk(browser, peran, base) });
                await ctx.addInitScript(() => { const s = document.createElement('style'); s.textContent = '*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important}'; document.addEventListener('DOMContentLoaded', () => document.head.appendChild(s)); });
                const page = await ctx.newPage();
                await page.goto(base + url, { waitUntil: 'load' });
                await page.waitForSelector('#preloader', { state: 'detached', timeout: 6000 }).catch(() => {});
                await page.waitForTimeout(600);
                // layout admin mengunci tinggi (h-screen, hanya <main> bergulir): perbesar viewport sampai isi muat, baru potret
                const perlu = await page.evaluate(() => { const m = document.querySelector('main'); return Math.ceil(m.getBoundingClientRect().top + m.scrollHeight); });
                await page.setViewportSize({ width: w, height: Math.min(9000, Math.max(h, perlu)) });
                await page.waitForTimeout(400);
                const d = path.join(tmp, nama, `${w}x${h}`); fs.mkdirSync(d, { recursive: true });
                await page.screenshot({ path: path.join(d, `${peran}__${hal}.png`), animations: 'disabled', caret: 'hide' });
                await ctx.close();
            }
        }
    }
    const j = path.join(tmp, 'pixdiff.json');
    const r = spawnSync('python3', [path.join(__dirname, '..', 'harness-l16c', 'pixdiff.py'), path.join(tmp, 'sebelum'), path.join(tmp, 'sesudah'), '--tol', '8', '--common', '--json', j], { encoding: 'utf8' });
    const ringkas = (r.stdout || '').split('\n').filter((x) => /BEDA|UKURAN|RINGKASAN/.test(x));
    ringkas.forEach((x) => console.log('  ' + x));
    let beda = [];
    try { beda = JSON.parse(fs.readFileSync(j, 'utf8')).files.filter((x) => x.status !== 'SAMA').map((x) => `${x.file} ${x.status} ${x.diff_px || ''}px`); } catch (e) { beda = ['pixdiff gagal: ' + String(r.stderr || e.message).slice(0, 160)]; }
    check('A9 desktop 1440/1280/1024: tangkapan layar sebelum dan sesudah sama (toleransi 8 tingkat per kanal, menyerap derau antialias)', beda.length === 0, beda.join(' | '));
    console.log('  tangkapan: ' + tmp);
}

// ------------------------------------------------------------------------------------------------ KELOMPOK B

/** Kartu/tabel pada halaman: gaya terhitung baris data, thead, table; ukuran dan keterjangkauan kontrol di baris. Dijalankan di dalam halaman. */
const UKUR_KARTU = () => {
    const W = document.documentElement.clientWidth;
    const tabel = [...document.querySelectorAll('main table')].find((t) => t.querySelector('tbody tr td:not([colspan])'));
    if (!tabel) return null;
    const baris = [...tabel.querySelectorAll('tbody tr')].filter((r) => !r.querySelector('td[colspan]'));
    const tampak = (e) => { const b = e.getBoundingClientRect(); return b.width > 0 && b.height > 0; };
    const kontrol = baris.flatMap((r) => [...r.querySelectorAll('button, a[href]')]).filter(tampak);
    const ukuran = (e) => { const b = e.getBoundingClientRect(); return `${(e.innerText || e.getAttribute('aria-label') || e.title || '').trim().replace(/\s+/g, ' ').slice(0, 24)} ${Math.round(b.width)}x${Math.round(b.height)}`; };
    return {
        n: baris.length, W,
        tr: getComputedStyle(baris[0]).display, thead: getComputedStyle(tabel.querySelector('thead')).display, tabel: getComputedStyle(tabel).display,
        selDisembunyikan: baris.flatMap((r) => [...r.children]).filter((td) => getComputedStyle(td).display === 'none').length,
        kartuLebar: Math.round(baris[0].getBoundingClientRect().width), kartuKanan: Math.round(Math.max(...baris.map((r) => r.getBoundingClientRect().right))),
        // tepi kanan ISI kartu (semua keturunan tampak): teks tanpa spasi yang tidak dipecah meluber keluar dari kartu tanpa melebarkan kartu itu sendiri
        // (mutan M15: email 65 huruf tanpa break-all -> kanan teks 492 px di layar 360 px, `main.scrollWidth` 492 padahal kartu tetap 332 px)
        isiKanan: Math.round(Math.max(...baris.flatMap((r) => [...r.querySelectorAll('*')]).filter(tampak).map((e) => e.getBoundingClientRect().right))),
        mainSW: document.querySelector('main').scrollWidth,
        kontrol: kontrol.length,
        kecil: kontrol.filter((e) => { const b = e.getBoundingClientRect(); return b.width < 43.5 || b.height < 43.5; }).map(ukuran),
        luar: kontrol.filter((e) => { const b = e.getBoundingClientRect(); return b.right > W + 1 || b.left < -1; }).map(ukuran),
        dupId: (() => { const ids = [...document.querySelectorAll('[id]')].map((e) => e.id); return ids.length - new Set(ids).size; })(),
        dupKey: (() => { const k = [...document.querySelectorAll('[wire\\:key]')].map((e) => e.getAttribute('wire:key')); return k.length - new Set(k).size; })(),
        // satu filter = satu isian (tidak ada tampilan kedua yang menggandakan kotak pencarian)
        cari: [...document.querySelectorAll('main input[wire\\:model\\.live\\.debounce\\.300ms="search"]')].filter(tampak).length,
    };
};

/** Kontrol sentuh < 24 px di halaman (rumus mirip audit L-16: label yang membungkus kotak centang dihitung dari label). Dijalankan di dalam halaman. */
const UKUR_KECIL = () => {
    const tampak = (e) => { const r = e.getBoundingClientRect(), s = getComputedStyle(e); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'contents'; };
    const sasaran = [...document.querySelectorAll('main button, main a[href], main [role=button], main input[type=checkbox], main input[type=radio]')].filter(tampak);
    const ukur = (e) => { const l = (e.matches('input') && e.closest('label')) || e; const b = (getComputedStyle(l).display === 'contents' ? e : l).getBoundingClientRect(); return { w: Math.round(b.width), h: Math.round(b.height), t: `${e.tagName.toLowerCase()} ${(e.innerText || e.getAttribute('aria-label') || '').trim().replace(/\s+/g, ' ').slice(0, 24)}` }; };
    const k = sasaran.map(ukur);
    return { n: k.length, kecil24: k.filter((x) => x.w < 24 || x.h < 24).map((x) => `${x.t} ${x.w}x${x.h}`) };
};

const HALAMAN_KARTU = (kid) => [
    ['Transaksi', '/admin/transactions', ['superadmin', 'admin']],
    ['Pengguna', '/admin/users', ['superadmin', 'admin']],
    ['Pendaftaran Manual', '/admin/enrollments', ['superadmin', 'admin']],
    ['Tugas Harian', `/admin/courses/${kid}/edit?tab=lesson-submissions`, ['instruktur', 'admin']],
    ['Tugas Akhir', `/admin/courses/${kid}/submissions`, ['instruktur', 'superadmin']],
];

async function kelompokB(browser) {
    const kid = await cariKursus(browser, 'instruktur');
    const kidLain = await cariKursus(browser, 'lain');
    console.log(`kursus uji B: instruktur pemilik = ${kid}, instruktur lain = ${kidLain}`);
    if (!kid) { check('B0 data uji: kursus milik instruktur ditemukan', false); return; }
    const HAL = HALAMAN_KARTU(kid);

    // ---------------------------------------------------------------- B0 kewenangan tidak berubah
    console.log('\n# B0 kewenangan per peran tidak berubah (kode respons rute halaman berkartu)');
    {
        const adminSaja = ['/admin/transactions', '/admin/users', '/admin/enrollments'];
        const kursus = [`/admin/courses/${kid}/edit?tab=lesson-submissions`, `/admin/courses/${kid}/edit?tab=submissions`, `/admin/courses/${kid}/submissions`];
        const salah = []; let n = 0;
        for (const url of adminSaja) for (const [peran, kode] of [['superadmin', 200], ['admin', 200], ['instruktur', 403], ['lain', 403], ['peserta', 403], [null, 302]]) { n++; const k = await status(browser, url, peran); if (k !== kode) salah.push(`${peran || 'tamu'} ${url} = ${k} (harus ${kode})`); }
        for (const url of kursus) for (const [peran, kode] of [['superadmin', 200], ['admin', 200], ['instruktur', 200], ['lain', 403], ['peserta', 403], [null, 302]]) { n++; const k = await status(browser, url, peran); if (k !== kode) salah.push(`${peran || 'tamu'} ${url} = ${k} (harus ${kode})`); }
        check(`B0 ${n} kombinasi peran x rute berkartu memberi kode respons yang sama dengan sebelum perubahan`, salah.length === 0, salah.join(' | '));
    }

    // ---------------------------------------------------------------- B1 kartu di bawah lg, tabel dari lg
    console.log('\n# B1 kartu di bawah 1024 px (tr grid, thead disembunyikan) dan tabel dari 1024 px (tr table-row, thead tampak); tidak ada sel yang disembunyikan');
    for (const [nama, url, perans] of HAL) {
        for (const peran of perans) {
            for (const [w, h] of [...UKURAN_HP, [1024, 768], [1440, 900]]) {
                const { ctx, page } = await buka(browser, url, { w, h, peran, jeda: 400 });
                const r = await page.evaluate(UKUR_KARTU);
                if (!r) { lewati(`B1 ${nama} ${peran} ${w}x${h}`, 'tabel tanpa baris data pada data uji'); await ctx.close(); continue; }
                const hp = w < 1024;
                const ok = hp ? (r.tr === 'grid' && r.thead === 'none' && r.tabel === 'block' && r.selDisembunyikan === 0 && r.kartuKanan <= r.W + 1 && r.isiKanan <= r.W + 1 && r.mainSW <= r.W + 1)
                    : (r.tr === 'table-row' && r.thead === 'table-header-group' && r.tabel === 'table' && r.selDisembunyikan === 0);
                check(`B1 ${nama} (${peran}) ${w}x${h}: ${hp ? 'kartu (tr grid, thead none, table block), semua sel tampak, di dalam layar' : 'tabel (tr table-row, thead tampak, table table)'}; ${r.n} baris; satu kotak pencarian`, ok && r.dupId === 0 && r.dupKey === 0 && r.cari === 1, JSON.stringify({ tr: r.tr, thead: r.thead, tabel: r.tabel, sembunyi: r.selDisembunyikan, kanan: r.kartuKanan, W: r.W, dupId: r.dupId, dupKey: r.dupKey, cari: r.cari }));
                await ctx.close();
            }
        }
    }

    // ---------------------------------------------------------------- B2 audit halaman
    console.log('\n# B2 halaman berkartu: scrollWidth <= lebar, clip = 0, isian >= 16 px, tanpa galat JS baru (4 ukuran HP)');
    const galatBaru = [];
    for (const [w, h] of UKURAN_HP) {
        const bermasalah = []; let n = 0;
        for (const [nama, url, perans] of HAL) {
            for (const peran of perans) {
                const { ctx, page, galat, status: st } = await buka(browser, url, { w, h, peran, jeda: 500 });
                const m = await page.evaluate(UKUR); n++;
                if (st !== 200 || m.docW > m.W || m.clip.length > 0 || m.inp.length > 0) bermasalah.push(`${peran} ${nama}: st=${st} docW=${m.docW}/${m.W} clip=${JSON.stringify(m.clip.slice(0, 3))} inp<16=${m.inp.length}`);
                for (const g of galat) if (!/Sortable is not defined/.test(g)) galatBaru.push(`${peran} ${nama}: ${g}`);
                await ctx.close();
            }
        }
        check(`B2 ${w}x${h}: ${n} halaman x peran berkartu: status 200, scrollWidth <= lebar, clip = 0, isian < 16 px = 0`, bermasalah.length === 0, bermasalah.join(' | '));
    }
    check('B2 tanpa galat JS pada halaman berkartu', galatBaru.length === 0, [...new Set(galatBaru)].slice(0, 4).join(' | '));

    // ---------------------------------------------------------------- B2b nama dan email sangat panjang tanpa spasi
    // Dua akun uji (id 52 dan 53 pada seed-l16d) beremail 65 huruf dan bernama 60+ huruf; mereka jatuh di halaman 2+ daftar Pengguna sehingga B2 (halaman pertama)
    // tidak pernah mengukurnya (mutan M15: tanpa `max-lg:break-all` kartu meluber ke x=492 di layar 360). Dicari lewat kotak pencarian yang sama.
    console.log('\n# B2b kartu dengan nama dan email sangat panjang tanpa spasi (dicari lewat kotak pencarian): di dalam layar, tanpa gulir mendatar');
    for (const [w, h] of UKURAN_HP) {
        const bermasalah = []; let n = 0;
        for (const [nama, url] of [['Pengguna', '/admin/users'], ['Pendaftaran Manual', '/admin/enrollments'], ['Transaksi', '/admin/transactions']]) {
            for (const kata of ['wulandari', 'abdurrahman']) {
                const { ctx, page } = await buka(browser, url, { w, h, peran: 'superadmin', jeda: 400 });
                await page.fill('main input[wire\\:model\\.live\\.debounce\\.300ms="search"]', kata);
                await page.waitForTimeout(1200);
                const r = await page.evaluate(UKUR_KARTU); const m = await page.evaluate(UKUR); n++;
                if (!r || r.n < 1) bermasalah.push(`${nama} "${kata}": tidak ada baris data pada data uji`);
                else if (r.kartuKanan > r.W + 1 || r.isiKanan > r.W + 1 || r.mainSW > r.W + 1 || m.docW > m.W || m.clip.length > 0 || r.luar.length > 0 || r.kecil.length > 0) bermasalah.push(`${nama} "${kata}": kanan=${r.kartuKanan}/${r.W} isiKanan=${r.isiKanan} mainSW=${r.mainSW} docW=${m.docW} clip=${m.clip.length} luar=${r.luar.length} kecil=${r.kecil.length}`);
                await ctx.close();
            }
        }
        check(`B2b ${w}x${h}: ${n} pencarian akun bernama/beremail sangat panjang: kartu di dalam layar, tanpa gulir mendatar, kontrol >= 44 px`, bermasalah.length === 0, bermasalah.join(' | '));
    }

    // ---------------------------------------------------------------- B3 kontrol di kartu 44 px dan terjangkau tanpa menggulir mendatar
    console.log('\n# B3 setiap tombol/tautan di baris kartu >= 44 x 44 px dan di dalam layar (tanpa menggulir mendatar)');
    let totalKontrol = 0;
    for (const [nama, url, perans] of HAL) {
        for (const peran of perans) {
            for (const [w, h] of UKURAN_HP) {
                const { ctx, page } = await buka(browser, url, { w, h, peran, jeda: 400 });
                const r = await page.evaluate(UKUR_KARTU);
                await ctx.close();
                if (!r) { lewati(`B3 ${nama} ${peran} ${w}x${h}`, 'tabel tanpa baris data'); continue; }
                totalKontrol += r.kontrol;
                check(`B3 ${nama} (${peran}) ${w}x${h}: ${r.kontrol} kontrol di ${r.n} kartu, semuanya >= 44 px dan di dalam layar`, r.kontrol > 0 && r.kecil.length === 0 && r.luar.length === 0, JSON.stringify({ kecil: r.kecil.slice(0, 3), luar: r.luar.slice(0, 3) }));
            }
        }
    }
    console.log(`  total kontrol baris diukur: ${totalKontrol}`);

    // ---------------------------------------------------------------- B4 ketukan sentuh nyata (tanpa mengubah data)
    console.log('\n# B4 ketukan sentuh nyata pada aksi di kartu (360x640): modal terbuka selebar layar, konfirmasi hapus dibatalkan, tanpa mengubah data');
    {
        const modalTampak = (page) => page.evaluate(() => { const m = [...document.querySelectorAll('.modal-hp')].find((e) => e.getBoundingClientRect().width > 0); if (!m) return null; const r = m.getBoundingClientRect(); return { lebar: Math.round(r.width), W: innerWidth, atas: Math.round(r.top), bawah: Math.round(r.bottom), H: innerHeight, teks: m.innerText.slice(0, 400) }; });
        const tutupModal = async (page, sel) => { await ketuk(page, page.locator(sel).first()); await page.waitForTimeout(700); return (await modalTampak(page)) === null; };
        const batalkanKonfirmasi = async (page, tombol) => { let pesan = null; page.once('dialog', async (d) => { pesan = d.message(); await d.dismiss(); }); await ketuk(page, tombol); await page.waitForTimeout(800); return pesan; };
        const jumlahBaris = (page) => page.locator('main table tbody tr:not(:has(td[colspan]))').count();

        { // Transaksi
            const { ctx, page } = await buka(browser, '/admin/transactions', { w: 360, h: 640, peran: 'superadmin', jeda: 500 });
            const n0 = await jumlahBaris(page);
            await ketuk(page, page.locator('main table tbody button[title="Detail"]').first()); await page.waitForSelector('.modal-hp', { timeout: 8000 }).catch(() => {});
            let m = await modalTampak(page);
            check('B4 Transaksi: ketukan Detail membuka modal Detail Transaksi selebar layar', !!m && /Detail Transaksi/.test(m.teks) && Math.abs(m.lebar - m.W) <= 1 && m.bawah <= m.H + 1, JSON.stringify(m && { ...m, teks: m.teks.slice(0, 40) }));
            check('B4 Transaksi: modal Detail ditutup dengan Tutup', await tutupModal(page, '.modal-hp button:has-text("Tutup")'));
            await ketuk(page, page.locator('main table tbody button[title="Ubah Status"]').first()); await page.waitForSelector('.modal-hp', { timeout: 8000 }).catch(() => {});
            m = await modalTampak(page);
            check('B4 Transaksi: ketukan Ubah status membuka modal Ubah Status', !!m && /Ubah Status/i.test(m.teks) && Math.abs(m.lebar - m.W) <= 1, JSON.stringify(m && { ...m, teks: m.teks.slice(0, 40) }));
            check('B4 Transaksi: modal Ubah Status ditutup dengan Batal', await tutupModal(page, '.modal-hp button:has-text("Batal")'));
            const hapus = page.locator('main table tbody button[title="Hapus"]');
            if (await hapus.count()) { const pesan = await batalkanKonfirmasi(page, hapus.first()); check('B4 Transaksi: ketukan Hapus meminta konfirmasi (wire:confirm utuh) dan baris TIDAK terhapus saat dibatalkan', /menghapus transaksi/.test(pesan || '') && (await jumlahBaris(page)) === n0, pesan || 'tanpa dialog'); }
            else lewati('B4 Transaksi Hapus', 'semua transaksi di halaman pertama sudah lunas');
            const sinkron = await page.locator('main table tbody button[title="Sync Midtrans"]').count();
            check('B4 Transaksi: tombol Sinkron hanya ada pada transaksi pending (tidak diketuk: memanggil Midtrans)', sinkron <= (await page.locator('main table tbody tr:has-text("Pending")').count()), `sinkron=${sinkron}`);
            await ctx.close();
        }
        { // Pengguna
            const { ctx, page } = await buka(browser, '/admin/users', { w: 360, h: 640, peran: 'superadmin', jeda: 500 });
            const n0 = await jumlahBaris(page);
            await ketuk(page, page.locator('main table tbody button[aria-label^="Ubah akun"]').first()); await page.waitForSelector('.modal-hp', { timeout: 8000 }).catch(() => {});
            const m = await modalTampak(page);
            check('B4 Pengguna: ketukan Ubah membuka modal Ubah Akun selebar layar', !!m && /Ubah Akun|Edit/i.test(m.teks) && Math.abs(m.lebar - m.W) <= 1, JSON.stringify(m && { ...m, teks: m.teks.slice(0, 40) }));
            check('B4 Pengguna: modal ditutup dengan Batal', await tutupModal(page, '.modal-hp button:has-text("Batal")'));
            const non = page.locator('main table tbody button[aria-label^="Nonaktifkan akun"]');
            const nonSebelum = await page.locator('main table tbody [data-status-akun="nonaktif"]').count();
            const pesan = await batalkanKonfirmasi(page, non.first());
            check('B4 Pengguna: ketukan Nonaktifkan meminta konfirmasi dan tidak mengubah akun saat dibatalkan', /Nonaktifkan akun/.test(pesan || '') && (await jumlahBaris(page)) === n0 && (await page.locator('main table tbody [data-status-akun="nonaktif"]').count()) === nonSebelum, pesan || 'tanpa dialog');
            await ctx.close();
        }
        { // Pendaftaran Manual
            const { ctx, page } = await buka(browser, '/admin/enrollments', { w: 360, h: 640, peran: 'superadmin', jeda: 500 });
            const n0 = await jumlahBaris(page);
            await ketuk(page, page.locator('main table tbody td[data-enrollment-expiry] button:has-text("Ubah")').first()); await page.waitForTimeout(900);
            const editor = await page.evaluate(() => ({ isian: document.querySelectorAll('input[wire\\:model="editingExpiryDate"]').length, simpan: document.querySelectorAll('[wire\\:click="saveExpiry"]').length, batal: document.querySelectorAll('[wire\\:click="cancelEditExpiry"]').length, tinggi: Math.round(document.querySelector('[wire\\:click="saveExpiry"]')?.getBoundingClientRect().height || 0) }));
            check('B4 Pendaftaran Manual: ketukan Ubah membuka editor akses SEBARIS (tepat satu isian, satu Simpan, satu Batal; tombol >= 44 px)', editor.isian === 1 && editor.simpan === 1 && editor.batal === 1 && editor.tinggi >= 43.5, JSON.stringify(editor));
            await ketuk(page, page.locator('[wire\\:click="cancelEditExpiry"]').first()); await page.waitForTimeout(800);
            check('B4 Pendaftaran Manual: Batal menutup editor tanpa menyimpan', (await page.locator('input[wire\\:model="editingExpiryDate"]').count()) === 0);
            const pesan = await batalkanKonfirmasi(page, page.locator('main table tbody button[title="Hapus Enrollment"]').first());
            check('B4 Pendaftaran Manual: ketukan Hapus meminta konfirmasi dan pendaftaran TIDAK terhapus saat dibatalkan', /menghapus enrollment/.test(pesan || '') && (await jumlahBaris(page)) === n0, pesan || 'tanpa dialog');
            await ctx.close();
        }
        for (const [nama, url, peran, tombol, judul] of [['Tugas Harian', `/admin/courses/${kid}/edit?tab=lesson-submissions`, 'instruktur', 'button:has-text("Nilai Tugas")', /Beri Nilai Tugas Harian/], ['Tugas Akhir', `/admin/courses/${kid}/submissions`, 'instruktur', 'button:has-text("Beri Nilai")', /Nilai|Penilaian|Grade/i]]) {
            const { ctx, page } = await buka(browser, url, { w: 360, h: 640, peran, jeda: 500 });
            if ((await page.locator(`main table tbody ${tombol}`).count()) === 0) { lewati(`B4 ${nama}`, 'tidak ada kiriman pada kursus uji'); await ctx.close(); continue; }
            await ketuk(page, page.locator(`main table tbody ${tombol}`).first()); await page.waitForSelector('.modal-hp', { timeout: 8000 }).catch(() => {});
            const m = await modalTampak(page);
            check(`B4 ${nama}: ketukan tombol nilai membuka modal penilaian selebar layar`, !!m && judul.test(m.teks) && Math.abs(m.lebar - m.W) <= 1 && m.bawah <= m.H + 1, JSON.stringify(m && { ...m, teks: m.teks.slice(0, 40) }));
            check(`B4 ${nama}: modal ditutup`, await tutupModal(page, '.modal-hp [wire\\:click="closeGradingModal"]'));
            await ctx.close();
        }
    }

    // ---------------------------------------------------------------- B5 per peran
    console.log('\n# B5 per peran: tombol superadmin hanya untuk superadmin; instruktur hanya melihat kiriman kursusnya; HTML penolakan tidak memuat data');
    {
        const hitungAksi = (page, nama) => page.evaluate((n) => document.querySelectorAll(`[wire\\:click^="${n}("]`).length, nama);
        const adm = await buka(browser, '/admin/users', { w: 360, h: 640, peran: 'admin', jeda: 400 });
        const sup = await buka(browser, '/admin/users', { w: 360, h: 640, peran: 'superadmin', jeda: 400 });
        const a = { jadikan: await hitungAksi(adm.page, 'jadikanSuperadmin'), cabut: await hitungAksi(adm.page, 'cabutSuperadmin'), baris: await adm.page.locator('tr[data-akun-baris]').count() };
        const s = { jadikan: await hitungAksi(sup.page, 'jadikanSuperadmin'), labelJadikan: await sup.page.locator('main table tbody button:has-text("Jadikan superadmin")').count() };
        // Baris diri sendiri bisa ada di halaman 2 (10 akun per halaman): cari dengan email sendiri (pencarian memakai substring, jadi akun lain bisa ikut tampil),
        // lalu periksa kartu bertanda "Anda" (tepat satu, tanpa tombol).
        const diri = async (pg, email) => { await pg.fill('input[placeholder="Cari user..."]', email); await pg.waitForTimeout(1200); return pg.evaluate(() => { const tr = document.querySelector('tr[data-akun-baris]:has([data-akun-anda])'); return { baris: document.querySelectorAll('tr[data-akun-baris]').length, anda: document.querySelectorAll('[data-akun-anda]').length, tombol: tr ? tr.querySelectorAll('button').length : -1 }; }); };
        const dA = await diri(adm.page, AKUN.admin), dS = await diri(sup.page, AKUN.superadmin);
        check('B5 Pengguna: admin biasa TIDAK punya tombol Jadikan/Cabut superadmin di kartu mana pun; kartu diri sendiri bertanda "Anda" tanpa tombol', a.jadikan === 0 && a.cabut === 0 && a.baris >= 1 && dA.baris >= 1 && dA.anda === 1 && dA.tombol === 0, JSON.stringify({ a, dA }));
        check('B5 Pengguna: superadmin punya tombol Jadikan superadmin (dengan label teks di HP); kartu diri sendiri bertanda "Anda" tanpa tombol', s.jadikan >= 1 && s.labelJadikan === s.jadikan && dS.baris >= 1 && dS.anda === 1 && dS.tombol === 0, JSON.stringify({ s, dS }));
        await adm.page.fill('input[placeholder="Cari user..."]', ''); await adm.page.waitForTimeout(1200);
        const aksiAdminPadaAkunAdmin = await adm.page.evaluate(() => { const hasil = []; for (const tr of document.querySelectorAll('tr[data-akun-baris]')) { const peran = tr.querySelector('[data-peran]')?.dataset.peran; if (peran === 'admin' || peran === 'superadmin') hasil.push(tr.querySelectorAll('button').length); } return hasil; });
        check('B5 Pengguna: admin biasa tidak punya satu pun tombol pada kartu akun admin/superadmin', aksiAdminPadaAkunAdmin.length > 0 && aksiAdminPadaAkunAdmin.every((x) => x === 0), JSON.stringify(aksiAdminPadaAkunAdmin));
        await adm.ctx.close(); await sup.ctx.close();

        // Instruktur: hanya kiriman kursusnya. Nama siswa kursus lain (yang TIDAK mengirim di kursus ini) tidak ada di HTML.
        const namaDi = async (peran, url) => { const c = await konteks(browser, 1440, 900, { storageState: await masuk(browser, peran) }); const h = await (await c.request.get(BASE + url)).text(); await c.close(); return h; };
        if (kidLain) {
            const htmlA = await namaDi('instruktur', `/admin/courses/${kid}/edit?tab=lesson-submissions`);
            const htmlB = await namaDi('lain', `/admin/courses/${kidLain}/edit?tab=lesson-submissions`);
            const ambil = (h) => new Set([...h.matchAll(/<td[^>]*>\s*<span class="text-sm font-medium text-gray-900 block">([^<]+)<\/span>/g)].map((m) => m[1].trim()));
            const A = ambil(htmlA), B = ambil(htmlB);
            const hanyaB = [...B].filter((n) => !A.has(n)); const hanyaA = [...A].filter((n) => !B.has(n));
            check(`B5 Tugas Harian: instruktur pemilik melihat ${A.size} siswa kursusnya dan ${hanyaB.length} nama siswa kursus instruktur lain TIDAK ada di HTML (bukan sekadar disembunyikan CSS)`, A.size > 0 && B.size > 0 && hanyaB.length > 0 && hanyaB.every((n) => !htmlA.includes(n)) && hanyaA.every((n) => !htmlB.includes(n)), `A=${A.size} B=${B.size} hanyaB=${hanyaB.slice(0, 2)}`);
        } else lewati('B5 Tugas Harian lintas instruktur', 'instruktur lain tidak punya kursus uji');
        const tolak = [];
        for (const [peran, url] of [['instruktur', '/admin/transactions'], ['instruktur', '/admin/users'], ['instruktur', '/admin/enrollments'], ['peserta', '/admin/transactions'], ['peserta', '/admin/users'], ['lain', `/admin/courses/${kid}/edit?tab=lesson-submissions`], ['peserta', `/admin/courses/${kid}/submissions`]]) {
            const c = await konteks(browser, 1440, 900, { storageState: await masuk(browser, peran) });
            const r = await c.request.get(BASE + url, { maxRedirects: 0 }); const t = await r.text(); await c.close();
            if (r.status() !== 403 || /peserta\d\d\.[a-z]+@trilogika\.id|TRX-D16|data-akun-baris|max-lg:grid/.test(t)) tolak.push(`${peran} ${url} = ${r.status()}`);
        }
        check('B5 peran tanpa hak mendapat 403 dan HTML penolakan tidak memuat data (email peserta, kode transaksi, baris kartu)', tolak.length === 0, tolak.join(' | '));
    }

    // ---------------------------------------------------------------- B6 T15 Post-Test dan Pre-Test
    console.log('\n# B6 T15: Post-Test dan Pre-Test: nol kontrol < 24 px, aksi per soal >= 44 px, modal soal tanpa gulir mendatar; desktop tidak berubah');
    for (const [nama, sub] of [['Post-Test', 'post-test'], ['Pre-Test', 'pre-test']]) {
        for (const peran of ['instruktur', 'superadmin']) {
            const bermasalah = [];
            for (const [w, h] of UKURAN_HP) {
                const { ctx, page, galat } = await buka(browser, `/admin/courses/${kid}/${sub}`, { w, h, peran, jeda: 500 });
                const k = await page.evaluate(UKUR_KECIL);
                const m = await page.evaluate(UKUR);
                const aksi = await page.evaluate(() => [...document.querySelectorAll('main button')].filter((b) => /^(Edit|Hapus|Arsipkan|Pulihkan)$/.test(b.innerText.trim())).map((b) => { const r = b.getBoundingClientRect(); return Math.round(Math.min(r.width, r.height)); }));
                if (k.kecil24.length > 0 || m.docW > m.W || m.clip.length > 0 || m.inp.length > 0 || aksi.length === 0 || aksi.some((x) => x < 44) || galat.some((g) => !/Sortable/.test(g))) bermasalah.push(`${w}x${h}: <24=${JSON.stringify(k.kecil24.slice(0, 3))} docW=${m.docW}/${m.W} clip=${m.clip.length} inp<16=${m.inp.length} aksi=${aksi.length}(min ${Math.min(...aksi)}) galat=${galat.length}`);
                await ctx.close();
            }
            check(`B6 ${nama} (${peran}) di 4 ukuran HP: kontrol < 24 px = 0, tombol Edit/Hapus/Arsipkan/Pulihkan per soal >= 44 px, tanpa gulir mendatar, clip = 0, isian >= 16 px`, bermasalah.length === 0, bermasalah.join(' | '));
        }
        for (const [w, h] of [[320, 568], [360, 640], [640, 360]]) {
            const { ctx, page } = await buka(browser, `/admin/courses/${kid}/${sub}`, { w, h, peran: 'instruktur', jeda: 400 });
            await ketuk(page, page.locator('main button:has-text("+ Tambah Soal")').first()); await page.waitForSelector('.modal-hp', { timeout: 9000 }).catch(() => {}); await page.waitForTimeout(500);
            const m = await page.evaluate(() => { const p = [...document.querySelectorAll('.modal-hp')].find((e) => e.getBoundingClientRect().width > 0); if (!p) return null; const r = p.getBoundingClientRect(); const bulat = [...p.querySelectorAll('button')].filter((b) => /^[A-D]$/.test(b.innerText.trim())).map((b) => { const x = b.getBoundingClientRect(); return `${Math.round(x.width)}x${Math.round(x.height)}`; }); return { lebar: Math.round(r.width), W: innerWidth, gulirX: p.scrollWidth > p.clientWidth + 1, docX: document.documentElement.scrollWidth > innerWidth, bulat: [...new Set(bulat)] }; });
            check(`B6 ${nama} ${w}x${h}: modal Tambah Soal selebar layar tanpa gulir mendatar, bulatan huruf bulat (tidak gepeng) dan 44 px`, !!m && !m.gulirX && !m.docX && Math.abs(m.lebar - m.W) <= 1 && m.bulat.length === 1 && m.bulat[0] === '44x44', JSON.stringify(m));
            await ctx.close();
        }
        const d = await buka(browser, `/admin/courses/${kid}/${sub}`, { w: 1440, h: 900, peran: 'instruktur', jeda: 400 });
        const tinggiEdit = await d.page.evaluate(() => { const b = [...document.querySelectorAll('main button')].find((x) => x.innerText.trim() === 'Edit'); return b ? Math.round(b.getBoundingClientRect().height) : null; });
        check(`B6 ${nama} 1440x900: tombol Edit per soal tetap kecil seperti semula (desktop tidak berubah; ${tinggiEdit} px)`, tinggiEdit !== null && tinggiEdit < 30, String(tinggiEdit));
        await d.ctx.close();
    }
}

// ------------------------------------------------------------------------------------------------ B7 selisih piksel desktop (halaman kartu, Post/Pre-Test, dan modalnya)

async function pikselDesktopB(browser) {
    console.log('\n# B7 desktop (>= 1024 px) tidak berubah: halaman berkartu, Post/Pre-Test, dan modal (butuh BASE_SEBELUM pada DB dan storage yang SAMA)');
    if (!process.env.BASE_SEBELUM) { lewati('B7 selisih piksel desktop (kartu, Post/Pre-Test, modal)', 'isi BASE_SEBELUM=http://127.0.0.1:<port> (server dasar 498df0c pada DB dan storage yang sama)'); return; }
    const kid = await cariKursus(browser, 'instruktur');
    // [nama, url, peran, pembuka modal (opsional)]
    const HAL = [
        ['transaksi', '/admin/transactions', 'superadmin'], ['transaksi', '/admin/transactions', 'admin'],
        ['pengguna', '/admin/users', 'superadmin'], ['pengguna', '/admin/users', 'admin'],
        ['pendaftaran', '/admin/enrollments', 'superadmin'], ['pendaftaran', '/admin/enrollments', 'admin'],
        ['tugas-harian', `/admin/courses/${kid}/edit?tab=lesson-submissions`, 'instruktur'], ['tugas-harian', `/admin/courses/${kid}/edit?tab=lesson-submissions`, 'admin'],
        ['tugas-akhir', `/admin/courses/${kid}/submissions`, 'instruktur'], ['tugas-akhir', `/admin/courses/${kid}/edit?tab=submissions`, 'superadmin'],
        ['posttest', `/admin/courses/${kid}/post-test`, 'instruktur'], ['posttest', `/admin/courses/${kid}/post-test`, 'superadmin'],
        ['pretest', `/admin/courses/${kid}/pre-test`, 'instruktur'], ['pretest', `/admin/courses/${kid}/pre-test`, 'superadmin'],
        ['m-trx-detail', '/admin/transactions', 'superadmin', 'main table tbody button[title="Detail"]'], ['m-trx-status', '/admin/transactions', 'superadmin', 'main table tbody button[title="Ubah Status"]'],
        ['m-user-ubah', '/admin/users', 'superadmin', 'main table tbody button[aria-label^="Ubah akun"]'], ['m-user-tambah', '/admin/users', 'superadmin', 'button:has-text("Tambah User")'],
        ['m-harian', `/admin/courses/${kid}/edit?tab=lesson-submissions`, 'instruktur', 'main table tbody button:has-text("Nilai Tugas")'], ['m-akhir', `/admin/courses/${kid}/submissions`, 'instruktur', 'main table tbody button:has-text("Beri Nilai")'],
        ['m-post-tambah', `/admin/courses/${kid}/post-test`, 'instruktur', 'main button:has-text("+ Tambah Soal")'], ['m-post-impor', `/admin/courses/${kid}/post-test`, 'instruktur', 'main button:has-text("Import Massal")'],
        ['m-post-edit', `/admin/courses/${kid}/post-test`, 'instruktur', 'main button:text-is("Edit")'], ['m-pre-tambah', `/admin/courses/${kid}/pre-test`, 'instruktur', 'main button:has-text("+ Tambah Soal")'],
        ['m-pre-impor', `/admin/courses/${kid}/pre-test`, 'instruktur', 'main button:has-text("Import Massal")'], ['m-pre-edit', `/admin/courses/${kid}/pre-test`, 'instruktur', 'main button:text-is("Edit")'],
    ];
    const tmp = fs.mkdtempSync(path.join(require('os').tmpdir(), 'l16d-piksel-b-'));
    for (const [nama, base] of [['sebelum', process.env.BASE_SEBELUM], ['sesudah', BASE]]) {
        for (const [w, h] of [[1440, 900], [1280, 800], [1024, 768]]) {
            for (const [hal, url, peran, pembuka] of HAL) {
                const ctx = await konteks(browser, w, h, { storageState: await masuk(browser, peran, base) });
                await ctx.addInitScript(() => { const s = document.createElement('style'); s.textContent = '*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important}'; document.addEventListener('DOMContentLoaded', () => document.head.appendChild(s)); });
                const page = await ctx.newPage();
                await page.goto(base + url, { waitUntil: 'load' });
                await page.waitForSelector('#preloader', { state: 'detached', timeout: 6000 }).catch(() => {});
                await page.waitForTimeout(600);
                if (pembuka) {
                    const el = page.locator(pembuka).first();
                    if ((await el.count()) === 0) { await ctx.close(); continue; }
                    await el.click(); await page.waitForSelector('.modal-hp', { timeout: 9000 }).catch(() => {}); await page.waitForTimeout(700);
                } else {
                    const perlu = await page.evaluate(() => { const m = document.querySelector('main'); return Math.ceil(m.getBoundingClientRect().top + m.scrollHeight); });
                    await page.setViewportSize({ width: w, height: Math.min(9000, Math.max(h, perlu)) });
                    await page.waitForTimeout(400);
                }
                const d = path.join(tmp, nama, `${w}x${h}`); fs.mkdirSync(d, { recursive: true });
                await page.screenshot({ path: path.join(d, `${peran}__${hal}.png`), animations: 'disabled', caret: 'hide' });
                await ctx.close();
            }
        }
    }
    // Derau yang diketahui: titik "Pending" berdenyut dan lencana tren acak ditutup oleh animasi dimatikan; modal berlatar halaman (selisih 1 tingkat warna pada gradasi latar)
    // ditoleransi lewat --tol 8 (menyerap antialias), sama dengan A9.
    const j = path.join(tmp, 'pixdiff.json');
    const r = spawnSync('python3', [path.join(__dirname, '..', 'harness-l16c', 'pixdiff.py'), path.join(tmp, 'sebelum'), path.join(tmp, 'sesudah'), '--tol', '8', '--common', '--json', j], { encoding: 'utf8' });
    const ringkas = (r.stdout || '').split('\n').filter((x) => /BEDA|UKURAN|RINGKASAN/.test(x));
    ringkas.forEach((x) => console.log('  ' + x));
    let beda = [], total = 0;
    try { const f = JSON.parse(fs.readFileSync(j, 'utf8')).files; total = f.length; beda = f.filter((x) => x.status !== 'SAMA').map((x) => `${x.file} ${x.status} ${x.diff_px || ''}px`); } catch (e) { beda = ['pixdiff gagal: ' + String(r.stderr || e.message).slice(0, 160)]; }
    check(`B7 desktop 1440/1280/1024: ${total} tangkapan (halaman berkartu, Post/Pre-Test, 12 modal) sebelum dan sesudah sama (toleransi 8 tingkat per kanal)`, beda.length === 0 && total > 0, beda.join(' | '));
    console.log('  tangkapan: ' + tmp);
}


// ------------------------------------------------------------------------------------------------ B8 kewenangan identik dengan sebelum (HTML per peran)

async function kewenanganIdentik(browser) {
    console.log('\n# B8 kewenangan identik dengan sebelum perubahan: untuk tiap halaman berkartu x peran, kode respons, aksi Livewire, email, jumlah uang, dan id baris sama dengan server dasar (butuh BASE_SEBELUM)');
    if (!process.env.BASE_SEBELUM) { lewati('B8 kewenangan identik dengan sebelum (HTML per peran)', 'isi BASE_SEBELUM=http://127.0.0.1:<port>'); return; }
    const kid = await cariKursus(browser, 'instruktur');
    const kidLain = await cariKursus(browser, 'lain');
    const HAL = [['Transaksi', '/admin/transactions'], ['Pengguna', '/admin/users'], ['Pendaftaran Manual', '/admin/enrollments'],
        ['Tugas Harian', `/admin/courses/${kid}/edit?tab=lesson-submissions`], ['Tugas Akhir', `/admin/courses/${kid}/submissions`], ['Tugas Harian (kursus instruktur lain)', `/admin/courses/${kidLain || kid}/edit?tab=lesson-submissions`],
        ['Post-Test', `/admin/courses/${kid}/post-test`], ['Pre-Test', `/admin/courses/${kid}/pre-test`]];
    const PERAN = ['superadmin', 'admin', 'instruktur', 'lain', 'peserta', null];
    const ambil = async (base, peran, url) => {
        const c = await konteks(browser, 1440, 900, { storageState: peran ? await masuk(browser, peran, base) : null });
        const r = await c.request.get(base + url, { maxRedirects: 0 }); const t = r.status() === 200 ? await r.text() : '';
        await c.close();
        const uniq = (re, g = 0) => [...new Set([...t.matchAll(re)].map((m) => m[g]))].sort();
        return {
            kode: r.status(),
            aksi: [...t.matchAll(/wire:click="([^"]+)"/g)].map((m) => m[1]).sort().join('|'),
            email: uniq(/[A-Za-z0-9._-]+@[A-Za-z0-9.-]+\.[a-z]{2,}/g).join(','),
            uang: uniq(/Rp [\d.]+/g).join(','),
            baris: uniq(/data-akun-baris="(\d+)"|wire:key="((?:txn|enroll)-\d+)"/g).join(','),
        };
    };
    const beda = []; let n = 0, ada = 0;
    for (const [nama, url] of HAL) {
        for (const peran of PERAN) {
            const a = await ambil(process.env.BASE_SEBELUM, peran, url), b = await ambil(BASE, peran, url); n++;
            if (b.kode === 200) ada++;
            for (const k of ['kode', 'aksi', 'email', 'uang', 'baris']) if (a[k] !== b[k]) beda.push(`${nama} ${peran || 'tamu'}: ${k} berbeda`);
        }
    }
    check(`B8 ${n} kombinasi halaman x peran (${ada} dengan isi): kode respons, aksi Livewire, email, jumlah uang, dan id baris IDENTIK dengan server dasar`, beda.length === 0 && ada > 0, beda.slice(0, 6).join(' | '));
}

// ------------------------------------------------------------------------------------------------ jalankan

(async () => {
    fs.mkdirSync(KELUARAN, { recursive: true });
    const browser = await chromium.launch({ args: ['--no-sandbox'] });
    try {
        if (KELOMPOK.includes('A')) { await kelompokA(browser); await pikselDesktop(browser); }
        if (KELOMPOK.includes('B')) { await kelompokB(browser); await pikselDesktopB(browser); await kewenanganIdentik(browser); }
    } finally {
        if (PEMULIHAN.urutan) {   // jaring pengaman: urutan pelajaran uji kembali seperti semula walau uji seret gagal
            const { ctx, page } = await buka(browser, `/admin/courses/${PEMULIHAN.kid}/curriculum`, { w: 1440, h: 900, peran: 'instruktur', jeda: 300 });
            const kini = await page.evaluate(() => [...document.querySelectorAll('[data-lesson-id]')].slice(0, 6).map((e) => e.dataset.lessonId).join(','));
            if (kini !== PEMULIHAN.urutan) { await pulihkan(page, PEMULIHAN.urutan); console.log(`urutan pelajaran dipulihkan: ${kini} -> ${PEMULIHAN.urutan}`); }
            await ctx.close();
        }
        await browser.close();
    }
    console.log(`\nRINGKASAN: ${hasil.lulus} lulus, ${hasil.gagal} gagal${hasil.dilewati ? `, ${hasil.dilewati} dilewati (unverified)` : ''}`);
    process.exit(hasil.gagal ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
