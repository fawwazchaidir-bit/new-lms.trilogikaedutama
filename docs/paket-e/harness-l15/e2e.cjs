// Uji end-to-end L-15 (admin tahu video mana yang tayang sebagai pratinjau di halaman program) di Chromium + Playwright. MANDIRI: hanya
// butuh `playwright`, server aplikasi uji yang sudah di-seed (seed.php), dan SANDI_UJI di lingkungan (tidak ada kata sandi di repo).
// Semua host luar dipalsukan atau diblokir lewat page.route (CDN Sortable/Trix = stub kosong, gambar YouTube = PNG 1x1, font diblokir).
//
//   SANDI_UJI='<sandi uji>' node e2e.cjs <BASE>       atau   BASE=... SANDI_UJI=... node e2e.cjs
//   PETA   jalur berkas peta kursus yang ditulis seed.php (bawaan: <tmp>/harness-l15-courses.json)
//   SHOTS  (opsional) direktori untuk menyimpan tangkapan layar bukti (kosong = tidak menyimpan)
// Keluar dengan kode 0 bila semua asersi lulus, 1 bila ada yang gagal, 2 bila skrip crash. Mencetak "RINGKASAN: N lulus, M gagal".
//
// Cakupan (bagian ADMIN dari L-15; bagian sampul, pemutar, dan tinggi flyer ditambahkan oleh tahap berikutnya):
//   K kotak keterangan di Kurikulum untuk lima kombinasi instruksi + kursus draf: teks, tautan, lencana, dan KESAMAAN dengan video yang
//     benar-benar tayang di halaman publik (dibaca dari tombol pemutar hero, tanpa login)
//   M modal pelajaran: peringatan kuning hanya saat saklar Pratinjau menyala, catatan abu-abu non-YouTube dan "pratinjau paling awal"
//   T pembaruan TANPA muat ulang halaman (penanda window.__sentinel dan hitungan navigasi) setelah simpan pelajaran
//   P status Video perkenalan di halaman isi program (terisi, kosong, tidak sah), teks bantu baru, simpan tanpa muat ulang
//   S skenario laporan pemilik (tabel instruksi bagian 1) langkah demi langkah lewat antarmuka, dibandingkan dengan halaman publik
//   W kewenangan L-13: instruktur pemilik (kotak tanpa tautan Ubah), instruktur lain (403), peserta (403), isi program khusus admin
const { chromium } = require('playwright');
const fs = require('fs');
const os = require('os');
const path = require('path');

const BASE = (process.argv[2] || process.env.BASE || 'http://127.0.0.1:8000').replace(/\/$/, '');
const SANDI = process.env.SANDI_UJI || '';
const PETA = process.env.PETA || path.join(os.tmpdir(), 'harness-l15-courses.json');
const SHOTS = process.env.SHOTS || '';

if (SANDI.length < 12) { console.error('SANDI_UJI kosong atau kurang dari 12 karakter (kata sandi uji dari seed.php).'); process.exit(2); }
if (!fs.existsSync(PETA)) { console.error(`peta kursus tidak ditemukan: ${PETA} (jalankan seed.php dulu)`); process.exit(2); }
const peta = JSON.parse(fs.readFileSync(PETA, 'utf8')).kursus;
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

/** Konteks baru (peran = admin|pemilik|lain|peserta) dengan host luar dipalsukan dan pencatat galat; sudah login. */
async function sesi(browser, peran, { w = 1440, h = 900 } = {}) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h } });
    const page = await ctx.newPage();
    const errors = [];
    const navigasi = [];
    page.on('pageerror', (e) => errors.push(String(e)));
    page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push(m.text()); });
    page.on('framenavigated', (f) => { if (f === page.mainFrame()) navigasi.push(f.url()); });
    await ctx.route(/^https?:\/\/(?!127\.0\.0\.1|localhost)/, (route) => {
        const u = route.request().url();
        if (/i\.ytimg\.com/.test(u)) return route.fulfill({ status: 200, contentType: 'image/png', body: PNG });
        if (/cdn\.jsdelivr\.net.*sortablejs/i.test(u)) return route.fulfill({ status: 200, contentType: 'application/javascript', body: 'window.Sortable=function(){return{destroy(){},option(){}}};window.Sortable.create=function(){return{destroy(){}}};' });
        if (/unpkg\.com.*trix/i.test(u)) return route.fulfill({ status: 200, contentType: /\.css/.test(u) ? 'text/css' : 'application/javascript', body: '/* stub trix */' });
        if (/googletagmanager|google-analytics|facebook\.net/.test(u)) return route.fulfill({ status: 200, contentType: 'application/javascript', body: '/* stub */' });
        return route.abort();
    });
    await page.goto(`${BASE}/login`, { waitUntil: 'load' });
    await page.fill('#email', `${peran}@l15.test`);
    await page.fill('#password', SANDI);
    await Promise.all([page.waitForURL((u) => !/\/login(\?|$)/.test(u.pathname + u.search), { timeout: 15000 }), page.click('form[action$="/login"] button[type="submit"]')]);
    return { ctx, page, errors, navigasi };
}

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

    await browser.close();
    console.log(`\nRINGKASAN: ${hasil.lulus} lulus, ${hasil.gagal} gagal`);
    process.exit(hasil.gagal === 0 ? 0 : 1);
})().catch((e) => { console.error(e); process.exit(2); });
