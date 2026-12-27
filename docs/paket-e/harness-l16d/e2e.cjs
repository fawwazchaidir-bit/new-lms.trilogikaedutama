// Uji end-to-end L-16d (panel admin dan instruktur nyaman di HP) di Chromium + Playwright. MANDIRI: hanya butuh `playwright` dan server aplikasi
// uji yang sudah di-seed (lihat README.md). Semua host luar diblokir (CDN, font, Midtrans tidak dihubungi). Hanya DB LOKAL uji.
//
//   SANDI_UJI=... node e2e.cjs <BASE_URL>          atau   BASE=... SANDI_UJI=... node e2e.cjs
//   SANDI_UJI    kata sandi akun uji (satu sandi untuk semua akun); TIDAK ada di repo.
//   AKUN_SUPERADMIN, AKUN_ADMIN, AKUN_INSTRUKTUR, AKUN_INSTRUKTUR_LAIN   email akun uji (bawaan: superadmin@, admin@, instructor@, sarah@trilogika.id;
//                INSTRUKTUR = pemilik kursus yang diuji, INSTRUKTUR_LAIN = instruktur kursus lain).
//   SORTABLE     (opsional) jalur berkas Sortable.min.js 1.15.0 ASLI (mis. `npm pack sortablejs@1.15.0`); dijawabkan lewat page.route untuk permintaan
//                CDN jsdelivr yang tidak terjangkau dari sandbox. Tanpa ini perilaku SERET dilewati ("unverified"). Ini BUKAN CDN asli dan BUKAN perangkat nyata.
//   BASE_SEBELUM (opsional) URL server DASAR (498df0c) pada DB dan storage YANG SAMA; mengaktifkan A9 (selisih piksel desktop, butuh python3 + Pillow + numpy).
//   KELOMPOK     (opsional) mis. KELOMPOK=A. Bawaan: semua kelompok yang ada. (Kelompok B = kartu pengganti tabel dan kontrol Post/Pre-Test.)
//   KELUARAN     (opsional) direktori tangkapan layar bukti; bawaan docs/paket-e/bukti-l16d/.
//
// Keluar dengan kode 0 bila semua asersi lulus, 1 bila ada yang gagal, 2 bila skrip crash. Mencetak "RINGKASAN: N lulus, M gagal".
//
// KELOMPOK A (pelaksana A: hover-none, kepala halaman, tab, tabel bergulir, handle seret, modal):
//   A0 kewenangan tidak berubah (kode respons per peran), A1 T13 tombol hover tampak di sentuh dan tetap hover di desktop, A2 kepala halaman menumpuk,
//   A3 tab Edit Kursus bergulir dan tab aktif tampak, A4 tabel Nilai dapat digulir dan kolom Grade/Status/Aksi terjangkau, A5 kolom pertama tabel menempel,
//   A6 SortableJS (handle, gulir dari handle, seret setelah menahan), A7 modal selebar layar dengan Simpan di dasar, A8 audit halaman (lebar, clip, isian 16 px, galat JS),
//   A9 desktop identik piksel (opsional).
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const { spawnSync } = require('child_process');

const BASE = (process.argv[2] || process.env.BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const SANDI = process.env.SANDI_UJI;
const KELOMPOK = (process.env.KELOMPOK || 'A').split(',').map((s) => s.trim().toUpperCase());
const AKUN = {
    superadmin: process.env.AKUN_SUPERADMIN || 'superadmin@trilogika.id',
    admin: process.env.AKUN_ADMIN || 'admin@trilogika.id',
    instruktur: process.env.AKUN_INSTRUKTUR || 'instructor@trilogika.id',
    lain: process.env.AKUN_INSTRUKTUR_LAIN || 'sarah@trilogika.id',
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
            return { pos, bisaGulir, scrollLeft: Math.round(wadah.scrollLeft), tdKiri: Math.round(td.getBoundingClientRect().left - L), thKiri: Math.round(th.getBoundingClientRect().left - L), lebarKolom: Math.round(td.getBoundingClientRect().width), lebarWadah: Math.round(wadah.clientWidth) };
        });
        if (r.tanpaData) { lewati(`A5 ${nama}`, 'tabel tanpa baris data'); await ctx.close(); continue; }
        check(`A5 ${nama} 360x640: td dan th kolom pertama sticky, tetap di tepi kiri setelah digulir ${r.scrollLeft} px, lebar kolom <= 60% wadah`, r.pos === 'sticky/sticky' && r.bisaGulir && r.scrollLeft > 0 && Math.abs(r.tdKiri) <= 2 && Math.abs(r.thKiri) <= 2 && r.lebarKolom <= r.lebarWadah * 0.6, JSON.stringify(r));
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
    const UKUR_MODAL = () => {
        const tampak = [...document.querySelectorAll('.modal-hp')].filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0; });
        const p = tampak[0]; if (!p) return null;
        const r = p.getBoundingClientRect(); const f = [...p.querySelectorAll('.modal-hp-foot')].concat([...document.querySelectorAll('.modal-hp-foot')]).find((e) => e.getBoundingClientRect().height > 0);
        const fr = f ? f.getBoundingClientRect() : null;
        return { n: tampak.length, kiri: Math.round(r.left), lebar: Math.round(r.width), atas: Math.round(r.top), bawah: Math.round(r.bottom), W: innerWidth, H: innerHeight, gulirY: p.scrollHeight > p.clientHeight + 1,
            gulirX: p.scrollWidth > p.clientWidth + 1, pos: f ? getComputedStyle(f).position : null, fAtas: fr && Math.round(fr.top), fBawah: fr && Math.round(fr.bottom), docX: document.documentElement.scrollWidth > innerWidth };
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
            check(`A7 ${nama} ${w}x${h}: panel selebar layar, tidak lebih tinggi dari layar, bilah aksi sticky dan terlihat tanpa menggulir, tanpa gulir mendatar`, selebar && muat && bilah && tanpaGulirX && !m.docX, JSON.stringify(m));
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

// ------------------------------------------------------------------------------------------------ jalankan

(async () => {
    fs.mkdirSync(KELUARAN, { recursive: true });
    const browser = await chromium.launch({ args: ['--no-sandbox'] });
    try {
        if (KELOMPOK.includes('A')) { await kelompokA(browser); await pikselDesktop(browser); }
        // KELOMPOK B (pelaksana B: kartu pengganti tabel, kontrol Post/Pre-Test >= 24 px) ditambahkan di sini: `if (KELOMPOK.includes('B')) await kelompokB(browser);`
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
