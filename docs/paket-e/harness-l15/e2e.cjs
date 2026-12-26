// Uji end-to-end L-15 (admin tahu video mana yang tayang sebagai pratinjau di halaman program) di Chromium + Playwright. MANDIRI: hanya
// butuh `playwright`, server aplikasi uji yang sudah di-seed (seed.php), dan SANDI_UJI di lingkungan (tidak ada kata sandi di repo).
// Semua host luar dipalsukan atau diblokir lewat page.route (CDN Sortable/Trix = stub kosong, gambar YouTube = PNG 1x1, font diblokir).
//
//   SANDI_UJI='<sandi uji>' node e2e.cjs <BASE>       atau   BASE=... SANDI_UJI=... node e2e.cjs
//   PETA   jalur berkas peta kursus yang ditulis seed.php (bawaan: <tmp>/harness-l15-courses.json)
//   SHOTS  (opsional) direktori untuk menyimpan tangkapan layar bukti (kosong = tidak menyimpan)
// Keluar dengan kode 0 bila semua asersi lulus, 1 bila ada yang gagal, 2 bila skrip crash. Mencetak "RINGKASAN: N lulus, M gagal".
//
//   REPO   (opsional) root repo untuk menjalankan `php artisan program:posters` (bawaan: tiga tingkat di atas berkas ini); lingkungan DB_* sama
//          dengan yang dipakai server dan seed.php
// Cakupan: bagian ADMIN (K, M, T, P, S, W) dan bagian PUBLIK sampul/pemutar/flyer (C, U, F, G) dari L-15:
//   K kotak keterangan di Kurikulum untuk lima kombinasi instruksi + kursus draf: teks, tautan, lencana, dan KESAMAAN dengan video yang
//     benar-benar tayang di halaman publik (dibaca dari tombol pemutar hero, tanpa login)
//   M modal pelajaran: peringatan kuning hanya saat saklar Pratinjau menyala, catatan abu-abu non-YouTube dan "pratinjau paling awal"
//   T pembaruan TANPA muat ulang halaman (penanda window.__sentinel dan hitungan navigasi) setelah simpan pelajaran
//   P status Video perkenalan di halaman isi program (terisi, kosong, tidak sah), teks bantu baru, simpan tanpa muat ulang
//   S skenario laporan pemilik (tabel instruksi bagian 1) langkah demi langkah lewat antarmuka, dibandingkan dengan halaman publik
//   W kewenangan L-13: instruktur pemilik (kotak tanpa tautan Ubah), instruktur lain (403), peserta (403), isi program khusus admin
//   R perbaikan temuan tinjauan (Chromium): R1 baris lencana di 390 px (lencana "Tayang di halaman program" satu baris dan di dalam kartu), R2 nama
//     aksesibel saklar Pratinjau dan peringatan role=alert, R3 judul 170 karakter tanpa spasi tidak keluar dari kotak keterangan, R4 tautan
//     "Ubah Video perkenalan" mendarat dengan label kolom terlihat di dalam area gulir (<main>), R5 pemilik diberi tahu "hanya dapat diubah oleh admin"
//   C perintah sekali jalan program:posters untuk sampul LAMA (kursus KP): --dry-run tidak mengubah halaman, perintah nyata membuat salinan
//     yang disajikan halaman (1280 px hero, 640 px kartu ponsel), dijalankan ulang = salinan baru 0
//   U unggah sampul berat (1280x720, +-200 KB) lewat formulir admin (KS): teks bantu, salinan WebP dibuat, halaman menyajikan salinan
//     (tepat SATU permintaan sampul per viewport: -w1280 di 1440 px, -w640 di 390 px), sampul yang disajikan <= 100 KB, berkas asli tetap ada
//   F pemutar publik di 1440 dan 390 px: tanpa judul di atas gambar, label bawah hero "Putar: {judul}" (judul 150 karakter dipotong CSS tanpa
//     meluap), aria-label = teks terlihat, tinggi >= 44 px, klik dan Enter memutar (iframe youtube-nocookie dibuat)
//   G tinggi flyer: dengan dan tanpa pemutar di hero (KR, KQ) --flyer-reserve dan tinggi flyer SAMA (tanpa +58), harga dan tombol Beli
//     terlihat tanpa scroll di 1440x900 dan 1366x768
const { chromium } = require('playwright');
const fs = require('fs');
const os = require('os');
const path = require('path');

const { execFileSync } = require('child_process');

const BASE = (process.argv[2] || process.env.BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const SANDI = process.env.SANDI_UJI || '';
const PETA = process.env.PETA || path.join(os.tmpdir(), 'harness-l15-courses.json');
const SHOTS = process.env.SHOTS || '';

if (SANDI.length < 12) { console.error('SANDI_UJI kosong atau kurang dari 12 karakter (kata sandi uji dari seed.php).'); process.exit(2); }
if (!fs.existsSync(PETA)) { console.error(`peta kursus tidak ditemukan: ${PETA} (jalankan seed.php dulu)`); process.exit(2); }
const petaPenuh = JSON.parse(fs.readFileSync(PETA, 'utf8'));
const peta = petaPenuh.kursus;
const BERKAS_SAMPUL = (petaPenuh.berkas || {}).sampul || '';
const REPO = process.env.REPO || path.resolve(__dirname, '..', '..', '..');
if (SHOTS) fs.mkdirSync(SHOTS, { recursive: true });

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const hasil = { lulus: 0, gagal: 0 };
const check = (nama, ok, detail = '') => {
    hasil[ok ? 'lulus' : 'gagal']++;
    console.log(`${ok ? 'LULUS' : 'GAGAL'}  ${nama}${detail ? '   ' + String(detail).slice(0, 300) : ''}`);
};
const rapat = (t) => String(t || '').replace(/\s+/g, ' ').trim();

const urlKurikulum = (k) => `${BASE}/admin/courses/${peta[k].id}/curriculum`;
const urlIsiProgram = (k) => `${BASE}/admin/courses/${peta[k].id}/edit`;
const yt = (id) => `https://www.youtube.com/watch?v=${id}`;

/** Semua host luar dipalsukan atau diblokir: tidak ada permintaan ke YouTube, CDN, Google, atau Meta. */
async function blokirLuar(ctx) {
    await ctx.route(/^https?:\/\/(?!127\.0\.0\.1|localhost)/, (route) => {
        const u = route.request().url();
        if (/i\.ytimg\.com/.test(u)) return route.fulfill({ status: 200, contentType: 'image/png', body: PNG });
        if (/cdn\.jsdelivr\.net.*sortablejs/i.test(u)) return route.fulfill({ status: 200, contentType: 'application/javascript', body: 'window.Sortable=function(){return{destroy(){},option(){}}};window.Sortable.create=function(){return{destroy(){}}};' });
        if (/unpkg\.com.*trix/i.test(u)) return route.fulfill({ status: 200, contentType: /\.css/.test(u) ? 'text/css' : 'application/javascript', body: '/* stub trix */' });
        if (/googletagmanager|google-analytics|facebook\.net/.test(u)) return route.fulfill({ status: 200, contentType: 'application/javascript', body: '/* stub */' });
        return route.abort();
    });
}

/** Konteks baru (peran = admin|pemilik|lain|peserta) dengan host luar dipalsukan dan pencatat galat; sudah login. */
async function sesi(browser, peran, { w = 1440, h = 900 } = {}) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h } });
    const page = await ctx.newPage();
    const errors = [];
    const navigasi = [];
    page.on('pageerror', (e) => errors.push(String(e)));
    page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push(m.text()); });
    page.on('framenavigated', (f) => { if (f === page.mainFrame()) navigasi.push(f.url()); });
    await blokirLuar(ctx);
    await page.goto(`${BASE}/login`, { waitUntil: 'load' });
    await page.fill('#email', `${peran}@l15.test`);
    await page.fill('#password', SANDI);
    await Promise.all([page.waitForURL((u) => !/\/login(\?|$)/.test(u.pathname + u.search), { timeout: 15000 }), page.click('form[action$="/login"] button[type="submit"]')]);
    return { ctx, page, errors, navigasi };
}

/** Konteks TANPA login untuk halaman publik; mencatat setiap gambar program yang diminta (jalur, status, byte), kecuali flyer. */
async function publik(browser, { w, h }) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: w < 500 ? 2 : 1 });
    const page = await ctx.newPage();
    const errors = [];
    const sampul = [];
    page.on('pageerror', (e) => errors.push(String(e)));
    page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push(m.text()); });
    page.on('response', async (r) => {
        const u = new URL(r.url());
        if (u.origin === new URL(BASE).origin && /\/storage\/program\//.test(u.pathname) && !/\/flyer\//.test(u.pathname)) {
            try { sampul.push({ path: u.pathname, status: r.status(), bytes: (await r.body()).length }); } catch { /* sumber ditutup sebelum selesai */ }
        }
    });
    await blokirLuar(ctx);
    return { ctx, page, errors, sampul };
}

const bukaPublik = async (browser, kode, ukuran) => {
    const sesiPublik = await publik(browser, ukuran);
    await sesiPublik.page.goto(`${BASE}/courses/${peta[kode].slug}`, { waitUntil: 'networkidle' });
    await sesiPublik.page.waitForTimeout(400);

    return sesiPublik;
};

/** Video yang tayang di halaman publik (ID dari tombol pemutar hero), tanpa login; null bila tidak ada pemutar. */
async function videoPublik(slug) {
    const res = await fetch(`${BASE}/courses/${slug}`, { redirect: 'follow' });
    if (res.status !== 200) return `HTTP ${res.status}`;
    const m = (await res.text()).match(/data-preview-open data-video-id="([^"]+)"/);
    return m ? m[1] : null;
}

const buka = async (page, url) => { await page.goto(url, { waitUntil: 'load' }); await page.waitForTimeout(300); };
const kotak = (page) => page.locator('[data-sumber-pratinjau]');
const sumber = async (page) => (await page.locator('[data-sumber-pratinjau] p[data-sumber]').first().getAttribute('data-sumber'));
const teksKotak = async (page) => rapat(await page.locator('[data-sumber-pratinjau] p[data-sumber]').first().innerText());
const jumlah = (page, sel) => page.locator(sel).count();
const barisPelajaran = (page, judul) => page.locator('h4', { hasText: judul }).first().locator('xpath=ancestor::div[contains(@class,"group")][1]');
const lencanaDi = (page, judul) => barisPelajaran(page, judul).locator('[data-tayang-di-program]').count();
const bukaModal = async (page, judul) => {
    const baris = barisPelajaran(page, judul);
    await baris.hover();
    await baris.locator('button[title="Edit Lesson"]').first().click();
    await page.waitForSelector('form[wire\\:submit\\.prevent="saveLesson()"]', { timeout: 15000 });
    await page.waitForTimeout(250);
};
const saklar = (page) => page.locator('label:has(input[wire\\:model="lessonIsPreview"])');
const simpanPelajaran = async (page) => {
    await page.locator('form[wire\\:submit\\.prevent="saveLesson()"] button[type="submit"]').click();
    await page.waitForSelector('form[wire\\:submit\\.prevent="saveLesson()"]', { state: 'detached', timeout: 15000 });
    await page.waitForTimeout(400);
};
const tangkap = async (page, nama) => { if (SHOTS) await page.screenshot({ path: path.join(SHOTS, `${nama}.png`) }); };

(async () => {
    const browser = await chromium.launch();
    console.log(`BASE=${BASE}  PETA=${PETA}\n`);

    // ============================================================ K. kotak keterangan di Kurikulum (admin) dan kesamaannya dengan halaman publik
    {
        const { ctx, page, errors } = await sesi(browser, 'admin');
        const kasus = [
            // kode, sumber, judul yang tayang, lencana di pelajaran, video publik
            ['K1', 'pelajaran', 'Pratinjau K1', 'Pratinjau K1', 'K1PreviewVd'],
            ['K2', 'perkenalan', 'Video perkenalan', null, 'K2IntroVid1'],
            ['K3', 'pelajaran', 'Pratinjau pertama K3', 'Pratinjau pertama K3', 'K3PreviewA1'],
            ['K4', 'kosong', null, null, null],
            ['K5', 'pelajaran', 'Pratinjau K5 (tayang karena perkenalan tak sah)', 'Pratinjau K5 (tayang karena perkenalan tak sah)', 'K5PreviewVd'],
        ];
        for (const [kode, src, judul, berlencana, videoId] of kasus) {
            await buka(page, urlKurikulum(kode));
            check(`K ${kode}: tepat satu kotak keterangan, data-sumber=${src}`, (await jumlah(page, '[data-sumber-pratinjau]')) === 1 && (await sumber(page)) === src, await sumber(page));
            const teks = await teksKotak(page);
            const harapan = src === 'perkenalan' ? 'Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)'
                : src === 'pelajaran' ? `Video pratinjau di halaman program: ${judul} (dari pelajaran ${judul})`
                    : 'Belum ada video pratinjau di halaman program. Tandai satu pelajaran video YouTube sebagai Pratinjau, atau isi Video perkenalan.';
            check(`K ${kode}: teks kotak persis menurut instruksi`, teks === harapan, teks);
            check(`K ${kode}: lencana "Tayang di halaman program" ${berlencana ? 'hanya di ' + berlencana : 'tidak ada'}`,
                (await jumlah(page, '[data-tayang-di-program]')) === (berlencana ? 1 : 0) && (!berlencana || (await lencanaDi(page, berlencana)) === 1));
            const publik = await videoPublik(peta[kode].slug);
            check(`K ${kode}: kotak SAMA dengan video yang tayang di halaman publik (${videoId ?? 'tidak ada'})`, publik === videoId, `publik=${publik}`);
            if (kode === 'K5') check('K K5: catatan "terisi tetapi bukan tautan YouTube yang sah, jadi diabaikan"', rapat(await page.locator('[data-intro-tidak-sah]').innerText()) === 'Video perkenalan terisi tetapi bukan tautan YouTube yang sah, jadi diabaikan.');
            if (kode === 'K1') {
                const lihat = page.locator('[data-sumber-pratinjau] a[data-lihat-halaman-program]');
                check('K K1: "Lihat halaman program" ke halaman publik, tab baru, rel noopener',
                    (await lihat.getAttribute('href')) === `${BASE}/courses/${peta.K1.slug}` && (await lihat.getAttribute('target')) === '_blank' && /noopener/.test((await lihat.getAttribute('rel')) || ''));
                const ubah = page.locator('[data-sumber-pratinjau] a[data-ubah-video-perkenalan]');
                check('K K1: "Ubah Video perkenalan" ke halaman isi program, jangkar #pc-video', (await ubah.getAttribute('href')) === `${BASE}/admin/courses/${peta.K1.id}/edit#pc-video`);
                await tangkap(page, 'kurikulum-k1-pelajaran');
            }
            if (kode === 'K2') await tangkap(page, 'kurikulum-k2-perkenalan');
            if (kode === 'K4') await tangkap(page, 'kurikulum-k4-kosong');
        }

        // Tautan "Ubah Video perkenalan" benar-benar membuka kolom itu.
        await buka(page, urlKurikulum('K2'));
        await Promise.all([page.waitForURL(/\/edit#pc-video$/), page.locator('a[data-ubah-video-perkenalan]').click()]);
        await page.waitForSelector('#pc-video', { timeout: 15000 });
        check('K K2: tautan "Ubah Video perkenalan" membuka halaman isi program dan kolom Video perkenalan ada', (await page.locator('#pc-video').inputValue()) === yt('K2IntroVid1'));

        // Kursus draf: halaman publik 404, jadi tautan diganti catatan.
        await buka(page, urlKurikulum('KD'));
        check('K KD (draf): tanpa tautan "Lihat halaman program", ada catatan draf, kotak sumber tetap tampil',
            (await jumlah(page, 'a[data-lihat-halaman-program]')) === 0 && rapat(await page.locator('[data-kursus-draf]').innerText()) === 'Kursus masih draf: halaman program belum bisa dibuka publik.' && (await sumber(page)) === 'pelajaran');
        check('K tanpa galat JavaScript di halaman Kurikulum', errors.length === 0, errors.join(' | '));
        await ctx.close();
    }

    // ============================================================ M. modal pelajaran
    {
        const { ctx, page, errors } = await sesi(browser, 'admin');
        const kuning = page.locator('[data-pratinjau-peringatan="perkenalan"]');

        await buka(page, urlKurikulum('K2'));
        await bukaModal(page, 'Pratinjau K2');
        check('M K2: saklar Pratinjau menyala, peringatan kuning terlihat dengan teks persis',
            (await kuning.isVisible()) && rapat(await kuning.innerText()) === 'Video perkenalan sedang terisi, sehingga halaman program menampilkan video perkenalan, bukan pratinjau pelajaran ini. Pelajaran ini tetap bisa dibuka gratis oleh pengguna yang login.');
        check('M K2: peringatan berlatar kuning (amber)', /rgb\(255, 251, 235\)/.test(await kuning.evaluate((e) => getComputedStyle(e).backgroundColor)), await kuning.evaluate((e) => getComputedStyle(e).backgroundColor));
        await kuning.scrollIntoViewIfNeeded();   // gulir isi modal supaya peringatan ikut tertangkap
        await tangkap(page, 'modal-k2-kuning');
        await saklar(page).click();   // dimatikan
        await page.waitForTimeout(200);
        check('M K2: saklar dimatikan -> peringatan tersembunyi', !(await kuning.isVisible()));
        await saklar(page).click();   // dinyalakan lagi
        await page.waitForTimeout(200);
        check('M K2: saklar dinyalakan lagi -> peringatan terlihat lagi', await kuning.isVisible());

        await buka(page, urlKurikulum('K1'));
        await bukaModal(page, 'Pratinjau K1');
        check('M K1: tanpa Video perkenalan dan pelajaran ini yang tayang: tidak ada peringatan maupun catatan abu-abu',
            (await jumlah(page, '[data-pratinjau-peringatan]')) === 0 && (await jumlah(page, '[data-pratinjau-catatan]')) === 0);

        await buka(page, urlKurikulum('K3'));
        await bukaModal(page, 'Pratinjau kedua K3');
        const lebihAwal = page.locator('[data-pratinjau-catatan="lebih-awal"]');
        check('M K3: pelajaran kedua -> catatan abu-abu "pratinjau paling awal: Pratinjau pertama K3."',
            (await lebihAwal.isVisible()) && rapat(await lebihAwal.innerText()) === 'Halaman program menampilkan pratinjau paling awal: Pratinjau pertama K3.');
        await lebihAwal.scrollIntoViewIfNeeded();
        await tangkap(page, 'modal-k3-lebih-awal');
        await page.locator('button[wire\\:click="closeLessonModal()"]').first().click();
        await page.waitForTimeout(300);
        await bukaModal(page, 'Pratinjau pertama K3');
        check('M K3: pelajaran yang sedang tayang sendiri -> tanpa catatan "lebih awal"', (await jumlah(page, '[data-pratinjau-catatan="lebih-awal"]')) === 0);

        await buka(page, urlKurikulum('K4'));
        await bukaModal(page, 'Panduan PDF K4');
        const bukanYt = page.locator('[data-pratinjau-catatan="bukan-youtube"]');
        check('M K4: pelajaran PDF -> catatan abu-abu "tidak tampil sebagai video di halaman program (hanya video YouTube yang bisa)"',
            (await bukanYt.isVisible()) && rapat(await bukanYt.innerText()) === 'Pelajaran ini bisa dibuka gratis, tetapi tidak tampil sebagai video di halaman program (hanya video YouTube yang bisa).');
        await bukanYt.scrollIntoViewIfNeeded();
        await tangkap(page, 'modal-k4-pdf');

        await buka(page, urlKurikulum('K5'));
        await bukaModal(page, 'Pratinjau K5');
        check('M K5: URL perkenalan tidak sah -> TIDAK ada peringatan kuning', (await jumlah(page, '[data-pratinjau-peringatan]')) === 0);
        check('M tanpa galat JavaScript di modal', errors.length === 0, errors.join(' | '));
        await ctx.close();
    }

    // ============================================================ T. pembaruan tanpa muat ulang halaman
    {
        const { ctx, page, navigasi } = await sesi(browser, 'admin');
        await buka(page, urlKurikulum('K1'));
        await page.evaluate(() => { window.__sentinel = 'tetap'; });
        const navAwal = navigasi.length;

        await bukaModal(page, 'Pratinjau K1');
        await saklar(page).click();            // matikan Pratinjau
        await simpanPelajaran(page);
        check('T K1: pratinjau dimatikan dan disimpan -> kotak langsung "Belum ada video pratinjau", lencana hilang',
            (await sumber(page)) === 'kosong' && (await jumlah(page, '[data-tayang-di-program]')) === 0);
        check('T K1: tanpa muat ulang halaman (penanda window tetap, tanpa navigasi baru)',
            (await page.evaluate(() => window.__sentinel)) === 'tetap' && navigasi.length === navAwal, `navigasi=${navigasi.length - navAwal}`);
        check('T K1: halaman publik ikut tidak menayangkan video (cocok dengan kotak)', (await videoPublik(peta.K1.slug)) === null);

        await bukaModal(page, 'Pratinjau K1');
        await saklar(page).click();            // nyalakan lagi
        await simpanPelajaran(page);
        check('T K1: pratinjau dinyalakan lagi -> kotak pelajaran, lencana kembali di pelajaran itu, penanda window tetap',
            (await sumber(page)) === 'pelajaran' && (await lencanaDi(page, 'Pratinjau K1')) === 1 && (await page.evaluate(() => window.__sentinel)) === 'tetap');
        check('T K1: halaman publik kembali menayangkan K1PreviewVd', (await videoPublik(peta.K1.slug)) === 'K1PreviewVd');
        await ctx.close();
    }

    // ============================================================ P. status di halaman isi program
    {
        const { ctx, page, errors } = await sesi(browser, 'admin');
        const status = (kode) => `[data-status-video-perkenalan] [data-status="${kode}"]`;
        const kasus = [
            ['K1', 'kosong', 'Kosong. Halaman program memakai pratinjau pelajaran: Pratinjau K1.'],
            ['K2', 'terisi', 'Sedang tayang di halaman program. Pratinjau pelajaran di Kurikulum tidak ditampilkan selama kolom ini terisi. Kosongkan untuk memakai pratinjau pelajaran: Pratinjau K2 (kalah dari perkenalan).'],
            ['K4', 'kosong', 'Kosong. Halaman program memakai pratinjau pelajaran: belum ada.'],
            ['K5', 'tidak-sah', 'Terisi tetapi bukan tautan YouTube yang sah, jadi diabaikan. Halaman program memakai pratinjau pelajaran: Pratinjau K5 (tayang karena perkenalan tak sah).'],
        ];
        for (const [kode, st, kalimat] of kasus) {
            await buka(page, urlIsiProgram(kode));
            check(`P ${kode}: status "${st}" dengan kalimat persis`, (await jumlah(page, status(st))) === 1 && rapat(await page.locator(status(st)).innerText()) === kalimat, rapat(await page.locator('[data-status-video-perkenalan]').innerText()));
            if (kode === 'K2') {
                check('P teks bantu kolom Video perkenalan memakai "video pratinjau di halaman program", bukan "kartu beli"',
                    (await page.locator('body').innerText()).includes('Bila diisi, menjadi video pratinjau di halaman program') && !(await page.locator('body').innerText()).includes('menjadi video di kartu beli'));
                await page.locator('#pc-video').scrollIntoViewIfNeeded();
                await tangkap(page, 'isi-program-k2-terisi');
            }
        }

        // Simpan di komponen yang sama: status berubah tanpa muat ulang.
        await buka(page, urlIsiProgram('K1'));
        await page.evaluate(() => { window.__sentinel = 'tetap'; });
        await page.fill('#pc-video', yt('K1IntroTest'));
        await page.locator('button:has-text("Simpan isi halaman")').click();
        await page.waitForSelector(status('terisi'), { timeout: 15000 });
        check('P K1: kolom diisi lalu disimpan -> status "Sedang tayang" tanpa muat ulang halaman', (await page.evaluate(() => window.__sentinel)) === 'tetap' && (await jumlah(page, '[data-status-belum-disimpan]')) === 0);
        check('P K1: halaman publik menayangkan video perkenalan itu', (await videoPublik(peta.K1.slug)) === 'K1IntroTest');
        await page.fill('#pc-video', '');
        await page.locator('button:has-text("Simpan isi halaman")').click();
        await page.waitForSelector(status('kosong'), { timeout: 15000 });
        check('P K1: dikosongkan lalu disimpan -> kembali "Kosong. Halaman program memakai pratinjau pelajaran: Pratinjau K1."',
            rapat(await page.locator(status('kosong')).innerText()) === 'Kosong. Halaman program memakai pratinjau pelajaran: Pratinjau K1.' && (await videoPublik(peta.K1.slug)) === 'K1PreviewVd');
        check('P tanpa galat JavaScript di halaman isi program', errors.length === 0, errors.join(' | '));
        await ctx.close();
    }

    // ============================================================ S. skenario laporan pemilik (tabel instruksi bagian 1), kursus RP
    {
        const { ctx, page } = await sesi(browser, 'admin');
        const slug = peta.RP.slug;
        const aturPratinjau = async (judul, nyala, tautan = null) => {
            await bukaModal(page, judul);
            const sekarang = await page.locator('input[wire\\:model="lessonIsPreview"]').isChecked();
            if (sekarang !== nyala) await saklar(page).click();
            if (tautan) {
                await page.fill('input[wire\\:model\\.blur="lessonContent"]', tautan);
                await page.locator('input[wire\\:model\\.blur="lessonContent"]').blur();   // wire:model.blur: sinkron saat kehilangan fokus
                await page.waitForTimeout(500);
            }
            await simpanPelajaran(page);
        };
        await buka(page, urlKurikulum('RP'));
        await page.evaluate(() => { window.__sentinel = 'tetap'; });

        await aturPratinjau('Pelajaran A', true);
        check('S 1 pratinjau A dinyalakan: kotak = pelajaran A, publik = A', (await teksKotak(page)).includes('Pelajaran A') && (await videoPublik(slug)) === 'RPvideoA001');
        await aturPratinjau('Pelajaran A', false);
        check('S 2 pratinjau A dimatikan: kotak = belum ada, publik = tidak ada', (await sumber(page)) === 'kosong' && (await videoPublik(slug)) === null);
        await aturPratinjau('Pelajaran B', true);
        check('S 3 dipindah ke B: kotak = pelajaran B, publik = B', (await teksKotak(page)).includes('Pelajaran B') && (await videoPublik(slug)) === 'RPvideoB002');
        await aturPratinjau('Pelajaran B', true, yt('RPvideoB003'));
        check('S 4 tautan video B diganti: publik = video baru, kotak tetap pelajaran B', (await videoPublik(slug)) === 'RPvideoB003' && (await sumber(page)) === 'pelajaran');
        check('S tanpa muat ulang halaman sepanjang langkah 1-4', (await page.evaluate(() => window.__sentinel)) === 'tetap');

        // 5. Video perkenalan diisi di halaman isi program (halaman lain).
        await buka(page, urlIsiProgram('RP'));
        await page.fill('#pc-video', yt('RPintroVid1'));
        await page.locator('button:has-text("Simpan isi halaman")').click();
        await page.waitForSelector('[data-status="terisi"]', { timeout: 15000 });
        await buka(page, urlKurikulum('RP'));
        check('S 5 Video perkenalan diisi: publik = perkenalan, Kurikulum menyebut sumbernya Video perkenalan, tanpa lencana',
            (await videoPublik(slug)) === 'RPintroVid1' && (await sumber(page)) === 'perkenalan' && (await jumlah(page, '[data-tayang-di-program]')) === 0);
        await page.evaluate(() => { window.__sentinel = 'tetap'; });

        // 6. Pratinjau B dimatikan, Video perkenalan masih terisi: inti laporan pemilik.
        await aturPratinjau('Pelajaran B', false);
        check('S 6 pratinjau B dimatikan, perkenalan masih terisi: publik TETAP perkenalan dan kotak sekarang MENYEBUTNYA (admin tahu mengubah di mana)',
            (await videoPublik(slug)) === 'RPintroVid1' && (await teksKotak(page)) === 'Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)' && (await jumlah(page, 'a[data-ubah-video-perkenalan]')) === 1);
        await tangkap(page, 'laporan-pemilik-langkah-6');
        check('S tanpa muat ulang halaman pada langkah 6', (await page.evaluate(() => window.__sentinel)) === 'tetap');

        // 7. Video perkenalan dikosongkan: tidak ada pratinjau (B sudah dimatikan).
        await buka(page, urlIsiProgram('RP'));
        await page.fill('#pc-video', '');
        await page.locator('button:has-text("Simpan isi halaman")').click();
        await page.waitForSelector('[data-status="kosong"]', { timeout: 15000 });
        await buka(page, urlKurikulum('RP'));
        check('S 7 Video perkenalan dikosongkan: publik = tidak ada, kotak = belum ada', (await videoPublik(slug)) === null && (await sumber(page)) === 'kosong');
        await ctx.close();
    }

    // ============================================================ W. kewenangan L-13
    {
        const pemilik = await sesi(browser, 'pemilik');
        await buka(pemilik.page, urlKurikulum('K2'));
        check('W pemilik: Kurikulum kursusnya terbuka dan menampilkan kotak keterangan', (await jumlah(pemilik.page, '[data-sumber-pratinjau]')) === 1 && (await sumber(pemilik.page)) === 'perkenalan');
        check('W pemilik: tautan "Lihat halaman program" ada, "Ubah Video perkenalan" TIDAK ada (isi program khusus admin)',
            (await jumlah(pemilik.page, 'a[data-lihat-halaman-program]')) === 1 && (await jumlah(pemilik.page, 'a[data-ubah-video-perkenalan]')) === 0);
        await tangkap(pemilik.page, 'kurikulum-k2-pemilik');
        await buka(pemilik.page, urlIsiProgram('K2'));
        check('W pemilik: halaman edit kursus tidak memuat bagian isi program (kolom Video perkenalan tidak ada)', (await jumlah(pemilik.page, '#pc-video')) === 0 && (await jumlah(pemilik.page, '[data-status-video-perkenalan]')) === 0);
        const kx = await pemilik.page.goto(urlKurikulum('KX'));
        check('W pemilik: Kurikulum kursus instruktur lain = 403', kx.status() === 403, `HTTP ${kx.status()}`);
        await pemilik.ctx.close();

        const lain = await sesi(browser, 'lain');
        const k1 = await lain.page.goto(urlKurikulum('K1'));
        check('W instruktur lain: Kurikulum kursus pemilik lain = 403, tanpa kotak keterangan', k1.status() === 403 && (await jumlah(lain.page, '[data-sumber-pratinjau]')) === 0, `HTTP ${k1.status()}`);
        const kxLain = await lain.page.goto(urlKurikulum('KX'));
        check('W instruktur lain: Kurikulum kursusnya sendiri terbuka dengan kotak, tanpa tautan Ubah', kxLain.status() === 200 && (await jumlah(lain.page, '[data-sumber-pratinjau]')) === 1 && (await jumlah(lain.page, 'a[data-ubah-video-perkenalan]')) === 0, `HTTP ${kxLain.status()}`);
        await lain.ctx.close();

        const peserta = await sesi(browser, 'peserta');
        const kp = await peserta.page.goto(urlKurikulum('K1'));
        check('W peserta: Kurikulum = 403', kp.status() === 403, `HTTP ${kp.status()}`);
        await peserta.ctx.close();
    }


    // ============================================================ R. perbaikan temuan tinjauan: lencana, aksesibilitas, judul panjang, jangkar, catatan pemilik
    {
        // R1: lencana di ponsel 390 px. Baris lencana membungkus; lencana baru satu baris dan seluruhnya di dalam kartu pelajaran.
        const m = await sesi(browser, 'admin', { w: 390, h: 844 });
        await buka(m.page, urlKurikulum('K1'));
        const r1 = await m.page.evaluate(() => {
            const l = document.querySelector('[data-tayang-di-program]');
            if (!l) return null;
            const kartu = l.closest('.group').getBoundingClientRect();
            const b = l.getBoundingClientRect();
            const baris = l.parentElement.getBoundingClientRect();

            return { kiri: b.left, kanan: b.right, tinggi: b.height, kartuKanan: kartu.right, barisKanan: baris.right, lebarLayar: innerWidth, dokumen: document.documentElement.scrollWidth };
        });
        check('R1 K1 390 px: lencana "Tayang di halaman program" satu baris (tinggi <= 28 px)', r1 !== null && r1.tinggi <= 28, JSON.stringify(r1));
        check('R1 K1 390 px: lencana seluruhnya di dalam kartu pelajaran dan di dalam layar', r1 !== null && r1.kiri >= 0 && r1.kanan <= r1.kartuKanan + 0.5 && r1.kanan <= r1.lebarLayar, JSON.stringify(r1));
        check('R1 K1 390 px: tanpa luapan horizontal halaman', r1 !== null && r1.dokumen <= r1.lebarLayar);
        await tangkap(m.page, 'r1-lencana-390');

        // R3: judul 170 karakter tanpa spasi (mis. URL) pada pelajaran yang tayang (K3, pelajaran pertama). Diubah lewat formulir lalu dikembalikan.
        const panjang = 'https://contoh.example/' + 'A'.repeat(147);
        const judulAsli = 'Pratinjau pertama K3';
        const ubahJudul = async (dari, ke) => {
            await bukaModal(m.page, dari);
            await m.page.fill('input[wire\\:model="lessonTitle"]', ke);
            await simpanPelajaran(m.page);
        };
        await buka(m.page, urlKurikulum('K3'));
        await ubahJudul(judulAsli, panjang);
        const r3 = await m.page.evaluate(() => {
            const k = document.querySelector('[data-sumber-pratinjau]');
            return { scroll: k.scrollWidth, klien: k.clientWidth, dokumen: document.documentElement.scrollWidth, layar: innerWidth };
        });
        check('R3 K3 390 px: judul 170 karakter tanpa spasi tidak keluar dari kotak keterangan', r3.scroll <= r3.klien + 1, JSON.stringify(r3));
        await tangkap(m.page, 'r3-judul-panjang-390');
        await bukaModal(m.page, panjang.slice(0, 20));
        await saklar(m.page).evaluate((el) => { const i = el.querySelector('input'); if (!i.checked) i.click(); });
        await m.page.waitForTimeout(200);
        const r3b = await m.page.evaluate(() => { const c = document.querySelector('[data-catatan-pratinjau]'); return { scroll: c.scrollWidth, klien: c.clientWidth }; });
        check('R3 modal K3: catatan modal tidak keluar dari pembungkusnya', r3b.scroll <= r3b.klien + 1, JSON.stringify(r3b));
        await m.page.locator('form[wire\\:submit\\.prevent="saveLesson()"] button:has-text("Cancel")').click();
        await m.page.waitForSelector('form[wire\\:submit\\.prevent="saveLesson()"]', { state: 'detached', timeout: 15000 });
        await ubahJudul(panjang.slice(0, 20), judulAsli);
        check('R3 K3: judul dikembalikan', (await m.page.locator('h4', { hasText: judulAsli }).count()) >= 1);
        await m.ctx.close();

        // R2: nama aksesibel saklar dan peringatan role=alert (K2: perkenalan terisi + pelajaran bertanda Pratinjau).
        const a = await sesi(browser, 'admin');
        await buka(a.page, urlKurikulum('K2'));
        await bukaModal(a.page, 'Pratinjau K2');
        const input = a.page.locator('input[wire\\:model="lessonIsPreview"]');
        const nama = await input.getAttribute('aria-label');
        const deskripsi = await input.getAttribute('aria-describedby');
        check('R2 K2: saklar Pratinjau punya nama aksesibel = teks yang terlihat', nama === 'Izinkan Pratinjau Gratis' && (await a.page.locator('form[wire\\:submit\\.prevent="saveLesson()"]').innerText()).includes('Izinkan Pratinjau Gratis'), nama);
        check('R2 K2: saklar menunjuk catatannya lewat aria-describedby (id ada tepat satu)', !!deskripsi && (await a.page.locator(`[id="${deskripsi}"]`).count()) === 1, deskripsi);
        check('R2 K2: peringatan kuning ber-role=alert', (await a.page.locator('[data-pratinjau-peringatan="perkenalan"]').getAttribute('role')) === 'alert');
        const snap = await a.page.locator('form[wire\\:submit\\.prevent="saveLesson()"]').ariaSnapshot();
        check('R2 K2: pohon aksesibilitas memuat checkbox bernama "Izinkan Pratinjau Gratis"', /checkbox "Izinkan Pratinjau Gratis"/.test(snap), snap.split('\n').filter((x) => /checkbox/.test(x)).join(' | '));
        await a.ctx.close();

        // R4: klik "Ubah Video perkenalan" di Kurikulum K2 (admin): label kolom terlihat di dalam area gulir <main> (390 dan 1440 px).
        for (const [w, h] of [[1440, 900], [390, 844]]) {
            const s4 = await sesi(browser, 'admin', { w, h });
            await buka(s4.page, urlKurikulum('K2'));
            await Promise.all([s4.page.waitForURL(/\/edit#pc-video$/), s4.page.locator('a[data-ubah-video-perkenalan]').click()]);
            await s4.page.waitForSelector('#pc-video', { timeout: 15000 });
            await s4.page.waitForTimeout(600);
            const r4 = await s4.page.evaluate(() => {
                const label = document.querySelector('label[for="pc-video"]').getBoundingClientRect();
                const kolom = document.querySelector('#pc-video').getBoundingClientRect();
                // Area gulir halaman admin adalah <main> (di bawah header); label harus berada di dalam area itu.
                const header = document.querySelector('main').getBoundingClientRect().top;
                return { labelAtas: label.top, kolomAtas: kolom.top, header };
            });
            check(`R4 ${w}x${h}: label "Video perkenalan" terlihat di dalam area gulir (label ${Math.round(r4.labelAtas)} >= atas area ${Math.round(r4.header)})`, r4.labelAtas >= r4.header - 0.5 && r4.kolomAtas > r4.labelAtas, JSON.stringify(r4));
            await tangkap(s4.page, `r4-jangkar-${w}`);
            await s4.ctx.close();
        }

        // R5: instruktur pemilik diberi tahu siapa yang bisa mengubah Video perkenalan; admin tidak melihat catatan itu.
        const pemilik = await sesi(browser, 'pemilik');
        await buka(pemilik.page, urlKurikulum('K2'));
        check('R5 pemilik K2: catatan "Video perkenalan hanya dapat diubah oleh admin." terlihat, tanpa tautan Ubah',
            (await jumlah(pemilik.page, '[data-video-perkenalan-hanya-admin]')) === 1 && rapat(await pemilik.page.locator('[data-video-perkenalan-hanya-admin]').innerText()) === 'Video perkenalan hanya dapat diubah oleh admin.' && (await jumlah(pemilik.page, 'a[data-ubah-video-perkenalan]')) === 0);
        await pemilik.ctx.close();
        const admin5 = await sesi(browser, 'admin');
        await buka(admin5.page, urlKurikulum('K2'));
        check('R5 admin K2: tanpa catatan "hanya admin", dengan tautan Ubah', (await jumlah(admin5.page, '[data-video-perkenalan-hanya-admin]')) === 0 && (await jumlah(admin5.page, 'a[data-ubah-video-perkenalan]')) === 1);
        await admin5.ctx.close();
    }


    // ============================================================ C. perintah sekali jalan program:posters untuk sampul LAMA (KP)
    {
        const artisan = (...args) => execFileSync('php', ['artisan', 'program:posters', ...args], { cwd: REPO, env: process.env, encoding: 'utf8' });
        const posterKP = async (ukuran) => {
            const p = await bukaPublik(browser, 'KP', ukuran);
            const sampul = p.sampul.slice();
            await p.ctx.close();

            return sampul;
        };
        const sebelum = await posterKP({ w: 1440, h: 900 });
        check('C sebelum perintah: halaman menyajikan berkas ASLI yang berat (bukan WebP)', sebelum.length === 1 && /\.jpg$/.test(sebelum[0].path) && sebelum[0].bytes > 150 * 1024, JSON.stringify(sebelum));

        const kering = artisan('--dry-run');
        check('C --dry-run: melaporkan "akan dibuat 1" dengan perkiraan ukuran', /\[DRY-RUN\]/.test(kering) && /akan dibuat 1\b/.test(kering) && /h15-kp-sampul-lama/.test(kering) && /\(perkiraan\)/.test(kering), rapat(kering).slice(0, 220));
        const sesudahKering = await posterKP({ w: 1440, h: 900 });
        check('C --dry-run tidak mengubah apa pun: halaman TETAP menyajikan berkas asli', sesudahKering.length === 1 && /\.jpg$/.test(sesudahKering[0].path), JSON.stringify(sesudahKering));

        const nyata = artisan();
        check('C perintah nyata: "salinan baru 1", tanpa gagal', /salinan baru 1\b/.test(nyata) && /gagal 0\b/.test(nyata), rapat(nyata).slice(0, 260));
        const hero = await posterKP({ w: 1440, h: 900 });
        const kartu = await posterKP({ w: 390, h: 844 });
        check('C sesudah perintah: hero 1440 px menyajikan salinan -w1280.webp <= 100 KB', hero.length === 1 && /-w1280\.webp$/.test(hero[0].path) && hero[0].bytes <= 100 * 1024, JSON.stringify(hero));
        check('C sesudah perintah: kartu ponsel 390 px menyajikan salinan -w640.webp yang lebih ringan', kartu.length === 1 && /-w640\.webp$/.test(kartu[0].path) && kartu[0].bytes < hero[0].bytes, JSON.stringify(kartu));
        const asli = await fetch(`${BASE}${sebelum[0].path}`);
        check('C berkas asli TETAP ada dan tidak berubah ukuran', asli.status === 200 && (await asli.arrayBuffer()).byteLength === sebelum[0].bytes);
        const ulang = artisan();
        check('C dijalankan ulang: "salinan baru 0" (idempoten)', /salinan baru 0\b/.test(ulang) && /dilewati 1\b/.test(ulang), rapat(ulang).slice(0, 200));
    }

    // ============================================================ U. unggah sampul berat lewat formulir admin (KS)
    {
        check('U berkas sampul uji tersedia (1280x720, >= 150 KB)', BERKAS_SAMPUL !== '' && fs.existsSync(BERKAS_SAMPUL) && fs.statSync(BERKAS_SAMPUL).size >= 150 * 1024, BERKAS_SAMPUL);
        const { ctx, page, errors } = await sesi(browser, 'admin');
        await buka(page, urlIsiProgram('KS'));
        const bantuan = rapat(await page.locator('[data-sampul-bantuan]').innerText());
        check('U teks bantu di bawah kolom unggah sampul', bantuan === 'Disarankan 1280x720 (16:9). Gambar dikecilkan otomatis.', bantuan);
        await page.locator('input[type="file"][wire\\:model="uploads.preview_poster"]').setInputFiles(BERKAS_SAMPUL);
        await page.waitForTimeout(1500);   // unggahan sementara Livewire
        await page.locator('button:has-text("Simpan isi halaman")').click();
        await page.waitForSelector('text=Isi halaman program disimpan', { timeout: 30000 });
        const asliUrl = await page.locator('img.h-16.w-28').last().getAttribute('src');
        check('U sesudah simpan: pratinjau sampul di formulir = berkas asli (.jpg) yang bisa dibuka', /\.jpg$/.test(asliUrl || '') && (await fetch(asliUrl)).status === 200, asliUrl);
        const asliBytes = (await (await fetch(asliUrl)).arrayBuffer()).byteLength;
        check('U tanpa galat JavaScript di formulir', errors.length === 0, errors.join(' | '));
        await ctx.close();

        const hero = await bukaPublik(browser, 'KS', { w: 1440, h: 900 });
        const kartu = await bukaPublik(browser, 'KS', { w: 390, h: 844 });
        check('U hero 1440 px: TEPAT SATU permintaan sampul, salinan -w1280.webp', hero.sampul.length === 1 && /-w1280\.webp$/.test(hero.sampul[0].path), JSON.stringify(hero.sampul));
        check('U kartu ponsel 390 px: TEPAT SATU permintaan sampul, salinan -w640.webp', kartu.sampul.length === 1 && /-w640\.webp$/.test(kartu.sampul[0].path), JSON.stringify(kartu.sampul));
        check('U sampul yang disajikan <= 100 KB (1280x720 biasa) dan jauh lebih ringan dari asli', hero.sampul[0].bytes <= 100 * 1024 && hero.sampul[0].bytes < asliBytes / 2, `${hero.sampul[0].bytes} B vs asli ${asliBytes} B`);
        check('U tidak ada galat JavaScript di halaman publik', hero.errors.length === 0 && kartu.errors.length === 0, [...hero.errors, ...kartu.errors].join(' | '));
        await hero.ctx.close();
        await kartu.ctx.close();
    }

    // ============================================================ F. pemutar publik: tanpa judul bertumpuk, label bawah, aria-label, 44 px, klik memutar
    {
        const ukur = (hero) => async (page) => page.evaluate((varian) => {
            const wadah = document.querySelector(varian === 'hero' ? '[data-preview-hero]' : '[data-preview-card]');
            const kotak = wadah.querySelector('[data-preview-box]');
            const tombol = kotak.querySelector('button[data-preview-open]');
            const kapsul = tombol.querySelector('span.min-h-\\[44px\\]');
            const label = kapsul.querySelector('span.truncate');
            const rk = kotak.getBoundingClientRect();
            const rc = kapsul.getBoundingClientRect();
            return {
                aria: tombol.getAttribute('aria-label'),
                teks: tombol.textContent.replace(/\s+/g, ' ').trim(),
                tampil: label.textContent.trim(),
                terpotong: label.scrollWidth > label.clientWidth,
                tinggiKapsul: rc.height,
                tinggiTombol: tombol.getBoundingClientRect().height,
                kapsulDiDalamKotak: rc.left >= rk.left - 0.5 && rc.right <= rk.right + 0.5,
                anakSelainTombol: [...kotak.children].filter((e) => e.tagName !== 'BUTTON').length,
                teksDiLuarTombol: [...kotak.querySelectorAll('*')].filter((e) => !tombol.contains(e) && e.textContent.trim() !== '').length,
                data: tombol.getAttribute('data-track-title'),
            };
        }, hero ? 'hero' : 'card');

        // Audit mutasi (H3, H4): hero dan kartu ponsel dua salinan pemutar; pada tiap viewport tepat SATU yang terlihat (display:none pada yang lain).
        const pemutarTerlihat = (page) => page.evaluate(() => [...document.querySelectorAll('button[data-preview-open]')].filter((b) => {
            const r = b.getBoundingClientRect();
            return r.width > 0 && r.height > 0 && getComputedStyle(b).visibility !== 'hidden' && b.getClientRects().length > 0;
        }).length);

        // Judul pendek (KS): label lengkap, tidak terpotong. Judul 150 karakter (KL): terpotong CSS, tetap di dalam kotak, teks DOM = aria-label.
        for (const [kode, terpotong] of [['KS', false], ['KL', true]]) {
            const p = await bukaPublik(browser, kode, { w: 1440, h: 900 });
            const judul = peta[kode].pelajaran[0].judul;
            const r = await ukur(true)(p.page);
            check(`F ${kode} hero 1440: tidak ada elemen/teks di atas gambar selain tombol (judul tidak bertumpuk)`, r.anakSelainTombol === 0 && r.teksDiLuarTombol === 0, JSON.stringify(r));
            check(`F ${kode} 1440: TEPAT SATU pemutar terlihat (hero; salinan kartu ponsel tersembunyi)`, (await pemutarTerlihat(p.page)) === 1);
            check(`F ${kode} hero: label bawah = "Putar: {judul}" dan aria-label SAMA PERSIS`, r.tampil === `Putar: ${judul}` && r.aria === r.tampil && r.teks === r.tampil, `${r.aria} | ${r.tampil}`);
            check(`F ${kode} hero: judul ${terpotong ? 'panjang dipotong CSS (elipsis) tetapi tetap di dalam kotak' : 'pendek tidak terpotong'}`, r.terpotong === terpotong && r.kapsulDiDalamKotak, `terpotong=${r.terpotong}`);
            check(`F ${kode} hero: target >= 44 px (kapsul ${r.tinggiKapsul}, tombol ${r.tinggiTombol})`, r.tinggiKapsul >= 44 && r.tinggiTombol >= 44);
            check(`F ${kode} hero: data-track-title tetap judul asli (pelacakan tidak berubah)`, r.data === judul, r.data);
            if (kode === 'KL') {
                check('F KL hero: judul 150 karakter (uji memang panjang)', judul.length >= 140, String(judul.length));
                await tangkap(p.page, 'pemutar-hero-judul-panjang-1440');
            } else {
                await tangkap(p.page, 'pemutar-hero-1440');
            }
            const tombol = p.page.locator('[data-preview-hero] button[data-preview-open]');
            await tombol.click();
            await p.page.waitForSelector('[data-preview-hero] [data-preview-box] iframe', { timeout: 5000 });
            const src = await p.page.locator('[data-preview-hero] [data-preview-box] iframe').getAttribute('src');
            check(`F ${kode} hero: klik memutar (iframe youtube-nocookie untuk video pratinjau ini)`, new RegExp(`^https://www\\.youtube-nocookie\\.com/embed/${kode}PreviewVd\\?`).test(src || ''), src);
            check(`F ${kode}: tanpa galat JavaScript`, p.errors.length === 0, p.errors.join(' | '));
            await p.ctx.close();
        }

        // Enter pada tombol yang difokus juga memutar (tombol sungguhan).
        {
            const p = await bukaPublik(browser, 'KS', { w: 1440, h: 900 });
            await p.page.focus('[data-preview-hero] button[data-preview-open]');
            await p.page.keyboard.press('Enter');
            await p.page.waitForSelector('[data-preview-hero] [data-preview-box] iframe', { timeout: 5000 });
            check('F KS hero: Enter pada tombol yang difokus memutar', (await p.page.locator('[data-preview-hero] [data-preview-box] iframe').count()) === 1);
            await p.ctx.close();
        }

        // Kartu ponsel: label umum, tanpa judul, tombol dan kapsul >= 44 px.
        for (const kode of ['KS', 'KL']) {
            const p = await bukaPublik(browser, kode, { w: 390, h: 844 });
            const r = await ukur(false)(p.page);
            check(`F ${kode} 390: TEPAT SATU pemutar terlihat (kartu ponsel; hero desktop tersembunyi)`, (await pemutarTerlihat(p.page)) === 1);
            check(`F ${kode} kartu 390: label dan aria-label "Putar pratinjau kelas" (tanpa judul)`, r.tampil === 'Putar pratinjau kelas' && r.aria === 'Putar pratinjau kelas' && r.teks === 'Putar pratinjau kelas', `${r.aria} | ${r.tampil}`);
            check(`F ${kode} kartu 390: tidak ada elemen/teks di atas gambar selain tombol; kapsul ${r.tinggiKapsul} px, tombol ${r.tinggiTombol} px`, r.anakSelainTombol === 0 && r.teksDiLuarTombol === 0 && r.tinggiKapsul >= 44 && r.tinggiTombol >= 44);
            check(`F ${kode} kartu 390: tidak ada luapan horizontal halaman`, !(await p.page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth)));
            if (kode === 'KL') {
                await p.page.locator('[data-preview-card]').scrollIntoViewIfNeeded();
                await tangkap(p.page, 'pemutar-kartu-ponsel-390');
            }
            await p.ctx.close();
        }
    }

    // ============================================================ G. tinggi flyer tanpa +58: dengan dan tanpa pemutar di hero
    {
        for (const [w, h] of [[1440, 900], [1366, 768]]) {
            const ukur = async (kode) => {
                const p = await bukaPublik(browser, kode, { w, h });
                const r = await p.page.evaluate(() => {
                    const kotak = (sel) => { const e = document.querySelector(sel); if (!e) return null; const b = e.getBoundingClientRect(); return { top: b.top, bottom: b.bottom, height: b.height }; };
                    const flyer = document.querySelector('[data-flyer]');

                    return {
                        harga: kotak('[data-price]'), beli: kotak('[data-buy-hero]'), flyer: kotak('[data-flyer]'), tinggiLayar: innerHeight,
                        reserve: flyer ? flyer.style.getPropertyValue('--flyer-reserve').trim() : null, pemutarHero: document.querySelectorAll('[data-preview-hero]').length,
                    };
                });
                await tangkap(p.page, `kartu-${kode}-${w}x${h}`);
                await p.ctx.close();

                return r;
            };
            const dengan = await ukur('KR');
            const tanpa = await ukur('KQ');
            check(`G ${w}x${h}: KR punya pemutar di hero, KQ tidak`, dengan.pemutarHero === 1 && tanpa.pemutarHero === 0);
            check(`G ${w}x${h}: --flyer-reserve SAMA dengan dan tanpa pemutar (tanpa +58): ${dengan.reserve} vs ${tanpa.reserve}`, dengan.reserve !== '' && dengan.reserve === tanpa.reserve);
            check(`G ${w}x${h}: tinggi flyer SAMA dengan dan tanpa pemutar: ${dengan.flyer.height} vs ${tanpa.flyer.height}`, Math.abs(dengan.flyer.height - tanpa.flyer.height) < 0.5);
            check(`G ${w}x${h}: harga dan tombol Beli terlihat tanpa scroll (bawah Beli ${Math.round(dengan.beli.bottom)} <= ${dengan.tinggiLayar})`,
                dengan.harga.bottom <= dengan.tinggiLayar && dengan.beli.bottom <= dengan.tinggiLayar && dengan.harga.top >= 0 && dengan.beli.top >= 0);
        }
    }

    await browser.close();
    console.log(`\nRINGKASAN: ${hasil.lulus} lulus, ${hasil.gagal} gagal`);
    process.exit(hasil.gagal === 0 ? 0 : 1);
})().catch((e) => { console.error(e); process.exit(2); });
