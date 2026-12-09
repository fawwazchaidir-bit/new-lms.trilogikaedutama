// Harness uji browser PR7-R2 (hanya untuk developer; data sintetis; tanpa kredensial nyata).
// Pakai: node docs/pr7-r2/harness-kuis-offline/e2e.cjs [--only S1,S3] [--json]
// Prasyarat dan cara menjalankan: lihat README.md di folder ini.
//
// Tiap skenario mencetak LULUS/GAGAL menurut perilaku yang DIHARAPKAN setelah R2. Dijalankan pada kode R1,
// skenario yang menyentuh celah R2 akan GAGAL (itu memang tujuannya: bukti "R1 gagal / R2 lulus").
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');

const BASE = process.env.BASE_URL || 'http://127.0.0.1:8031';
const REPO = path.resolve(__dirname, '../../..');
const EMAIL = 'siswa@example.test';
const PASSWORD = 'rahasia-uji-123'; // akun sintetis dari seed.php (bukan kredensial nyata)
const args = process.argv.slice(2);
const only = (args.find(a => a.startsWith('--only=')) || (args.includes('--only') ? '--only=' + args[args.indexOf('--only') + 1] : '')).replace('--only=', '').split(',').filter(Boolean);
const asJson = args.includes('--json');

// ---------------------------------------------------------------- DB (sandbox) lewat CLI mysql
// db.cjs menolak berjalan bila DB_* tidak eksplisit atau nama DB bukan sandbox (harness menghapus data kuis).
const { sql, resetDb } = require('./db.cjs');
const LAST = '(SELECT MAX(id) FROM quiz_attempts)';
const dbAttempt = () => {
  const r = sql(`SELECT CONCAT(IFNULL(completed_at,'NULL'),'|',IFNULL(score,'NULL')) FROM quiz_attempts WHERE id=${LAST}`).split('|');
  return { selesai: r[0] !== 'NULL' && r[0] !== '', score: r[1] === 'NULL' ? null : Number(r[1]) };
};
const dbCount = () => Number(sql(`SELECT COUNT(*) FROM quiz_answers WHERE attempt_id=${LAST}`));
// Urutan soal diacak server (kuis wajib-lulus selalu diacak), jadi nomor di layar != teks "Soal N".
// Semua pencarian memakai id soal menurut POSISI di layar (dari state Alpine).
const dbAnswerQ = (qid) => sql(`SELECT o.option_text FROM quiz_answers qa JOIN question_options o ON o.id=qa.selected_option_id WHERE qa.attempt_id=${LAST} AND qa.question_id=${qid}`) || '(kosong)';
const optId = (qid, opt) => Number(sql(`SELECT id FROM question_options WHERE question_id=${qid} AND option_text='Opsi ${opt}'`));
const sleep = (ms) => new Promise(r => setTimeout(r, ms));
/** Tunggu sampai fungsi bernilai true (polling), maks `ms`. Mengembalikan nilai terakhir. */
async function until(fn, ms = 4000) { const t0 = Date.now(); let v = fn(); while (!v && Date.now() - t0 < ms) { await sleep(150); v = fn(); } return v; }

// ---------------------------------------------------------------- seed
const seed = process.env.SEED_JSON ? JSON.parse(process.env.SEED_JSON)
  : JSON.parse(execFileSync('php', [path.join(__dirname, 'seed.php')], { cwd: REPO }).toString().trim().split('\n').pop());
const K = (key) => ({ course: seed[key][0], lesson: seed[key][1] });

// ---------------------------------------------------------------- helper browser
const offline = (page) => page.route('**/livewire/update', r => r.abort('connectionfailed'));
const online = (page) => page.unroute('**/livewire/update');

const openContexts = [];
async function newSession(browser, { storageThrows = false } = {}) {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  openContexts.push(ctx);
  if (storageThrows) {
    await ctx.addInitScript(() => { // simulasi mode privat / kuota penuh: hanya kunci jawaban kuis
      const o = { g: Storage.prototype.getItem, s: Storage.prototype.setItem, r: Storage.prototype.removeItem };
      const bad = (k) => String(k).startsWith('quiz_answers_');
      Storage.prototype.getItem = function (k) { if (bad(k)) throw new DOMException('simulasi', 'SecurityError'); return o.g.call(this, k); };
      Storage.prototype.setItem = function (k, v) { if (bad(k)) throw new DOMException('simulasi', 'QuotaExceededError'); return o.s.call(this, k, v); };
      Storage.prototype.removeItem = function (k) { if (bad(k)) throw new DOMException('simulasi', 'SecurityError'); return o.r.call(this, k); };
    });
  }
  await ctx.route('**/fonts.bunny.net/**', r => r.abort());
  return ctx;
}

async function newPage(ctx) {
  const page = await ctx.newPage();
  const info = { errors: [], reqs: [] };
  page.on('pageerror', e => info.errors.push(String(e).slice(0, 140)));
  page.on('console', m => {
    if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) info.errors.push('console: ' + m.text().slice(0, 120));
    // Alpine menelan error handler/ekspresi: hanya dicatat sebagai warning (lalu dilempar ulang secara asinkron)
    if (m.type() === 'warning' && /Alpine Expression Error/.test(m.text())) info.errors.push('alpine: ' + m.text().slice(0, 120));
  });
  page.on('request', r => {
    if (!r.url().includes('/livewire/update')) return;
    try {
      const j = JSON.parse(r.postData());
      info.reqs.push(j.components.flatMap(c => (c.calls || []).map(x => x.method + (x.method === 'selectOption' ? `(${x.params.join(',')})` : ''))).join('+'));
    } catch (e) { info.reqs.push('?'); }
  });
  page.info = info;
  return page;
}

async function login(page) {
  await page.goto(BASE + '/login');
  await page.fill('input[name=email]', EMAIL);
  await page.fill('input[name=password]', PASSWORD);
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
}
async function openLesson(page, key) {
  const { course, lesson } = K(key);
  await page.goto(`${BASE}/courses/${course}/learn/${lesson}`);
}
async function startQuiz(page, key) {
  await login(page);
  await openLesson(page, key);
  await page.waitForSelector('button:has-text("Mulai Quiz")', { timeout: 15000 });
  await page.click('button:has-text("Mulai Quiz")');
  await page.waitForSelector('text=Pertanyaan 1', { timeout: 15000 });
}
const st = (page) => page.evaluate(() => {
  const e = [...document.querySelectorAll('[x-data]')].find(e => e._x_dataStack && 'currentQuestion' in e._x_dataStack[0]);
  if (!e) return null;
  const d = e._x_dataStack[0];
  return {
    soal: d.currentQuestion + 1,
    terjawab: d.answeredCount,
    pesan: d.missingMessage || '',
    pending: d.pending ? Object.keys(d.pending).length : null, // null = kode R1 (belum ada pending)
    ids: d.questionIds.slice(),
    jawab: { ...d.answers },
  };
});
const qidAt = async (page, pos) => (await st(page)).ids[pos - 1];
const pick = (page, opt) => page.locator(`button:has-text("Opsi ${opt}"):visible`).first().click();
const next = async (page) => { await page.click('button:has-text("Selanjutnya")'); await page.waitForTimeout(100); };
async function toLast(page, N) { for (let i = 0; i < N + 2; i++) { if ((await st(page)).soal >= N) break; await next(page); } }
async function toFirst(page) { for (let i = 0; i < 40; i++) { if ((await st(page)).soal <= 1) break; await page.click('button:has-text("Sebelumnya")'); await page.waitForTimeout(60); } }
const hasil = async (page) => {
  const t = (await page.locator('body').innerText()).replace(/\s+/g, ' ');
  return /Selamat! Anda Lulus/.test(t) ? 'LULUS' : /Belum Lulus/.test(t) ? 'BELUM_LULUS' : null;
};
async function waitHasil(page, ms = 8000) {
  const t0 = Date.now();
  while (Date.now() - t0 < ms) { const h = await hasil(page); if (h) return h; await sleep(200); }
  return null;
}
const submitBtn = (page) => page.locator('button:has-text("Submit Quiz")');
const submitCalls = (page) => page.info.reqs.join(' | ').split('submitQuiz').length - 1;

// ---------------------------------------------------------------- skenario
const S = [];
const add = (id, nama, run) => S.push({ id, nama, run });
const putus = async (page, fn) => { await offline(page); await fn(); await page.waitForTimeout(500); await online(page); };
/** Jawab posisi [from..to] dengan opsi `opt` (Opsi 0 = benar); `skip[pos]` mengganti aksi pada posisi itu. */
async function answer(page, from, to, { opt = 0, wait = 250, skip = {} } = {}) {
  for (let i = from; i <= to; i++) {
    if (skip[i]) await skip[i](); else { await pick(page, opt); await page.waitForTimeout(wait); }
    if (i < to) await next(page);
  }
}
const dbTersimpan = (n) => until(() => dbCount() >= n, 5000);

add('D1', 'Diagnostik: perilaku promise $wire.selectOption saat jaringan putus (informasi)', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  const q = await qidAt(page, 1);
  await offline(page);
  const res = await page.evaluate(async ({ q, o }) => {
    const w = Livewire.getByName('classroom.quiz-player')[0];
    const log = [];
    const un = w.$hook('commit', ({ commit, succeed, fail }) => {
      if (commit.calls.some(c => c.method === 'selectOption')) { succeed(() => log.push('succeed')); fail(() => log.push('fail')); }
    });
    let janji = 'menggantung';
    w.selectOption(q, o).then(() => { janji = 'resolve'; }, () => { janji = 'reject'; });
    await new Promise(r => setTimeout(r, 3000));
    un();
    return { janji, log };
  }, { q, o: optId(q, 0) });
  await online(page);
  return { info: true, detail: `promise setelah 3 detik putus=${res.janji}; hook commit: ${res.log.join(',') || '(tidak ada)'}` };
});

add('S1', 'Alur normal 20 soal: Submit menampilkan hasil tanpa reload', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '20');
  await answer(page, 1, 20);
  await dbTersimpan(20);
  await submitBtn(page).click();
  const h = await waitHasil(page);
  const a = dbAttempt();
  return { ok: h === 'LULUS' && a.selesai && a.score === 100 && dbCount() === 20 && page.info.errors.length === 0, detail: `hasil=${h} selesai=${a.selesai} skor=${a.score} jawabanDB=${dbCount()} error JS=${page.info.errors.length}` };
});

add('S2', 'Koneksi putus saat memilih soal 8, lanjut, lalu Submit (R2: kirim ulang otomatis lalu sukses)', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '20');
  await answer(page, 1, 20, { skip: { 8: () => putus(page, () => pick(page, 0)) } });
  await dbTersimpan(19);
  const sebelum = { layar: (await st(page)).terjawab, db: dbCount() };
  await submitBtn(page).click();
  const h = await waitHasil(page);
  const a = dbAttempt();
  const s = await st(page);
  return { ok: h === 'LULUS' && a.selesai && dbCount() === 20 && a.score === 100 && page.info.errors.length === 0, detail: `sebelum Submit: layar=${sebelum.layar}/20 DB=${sebelum.db}; sesudah: hasil=${h} selesai=${a.selesai} skor=${a.score} jawabanDB=${dbCount()} pesan="${(s && s.pesan || '').slice(0, 60)}" error JS=${page.info.errors.length}` };
});

add('S3', 'Jawaban A lalu B: B gagal tersimpan, Submit -> yang dinilai harus B (DB)', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  const q1 = await qidAt(page, 1);
  await pick(page, 0);                                                                    // soal 1 = A (Opsi 0, benar)
  await until(() => dbAnswerQ(q1) === 'Opsi 0');
  const awal = dbAnswerQ(q1);
  await putus(page, () => pick(page, 1));                                                 // ganti ke B (Opsi 1) saat putus
  const dbSetelahGagal = dbAnswerQ(q1);
  await next(page); await pick(page, 0); await page.waitForTimeout(300);
  await next(page); await pick(page, 0);
  await dbTersimpan(3);
  await submitBtn(page).click();
  const h = await waitHasil(page);
  const a = dbAttempt();
  const akhir = dbAnswerQ(q1);
  return { ok: akhir === 'Opsi 1' && a.selesai && a.score === 67 && h === 'BELUM_LULUS', detail: `DB awal=${awal}; DB setelah B gagal=${dbSetelahGagal}; layar menunjukkan B (Opsi 1); DB saat dinilai=${akhir}; skor=${a.score} (B salah => 67, A benar => 100); hasil=${h}` };
});

add('S4a', 'Permintaan gabungan lewat UI: opsi terakhir dipilih lalu Submit dengan server lambat (800 ms)', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '20');
  await answer(page, 1, 18);
  await next(page);
  await dbTersimpan(18);
  await page.route('**/livewire/update', async r => { await sleep(800); await r.continue(); });
  await pick(page, 0);               // soal 19: request berjalan (lambat)
  await next(page);
  await pick(page, 0);               // soal 20: antre di belakangnya
  await submitBtn(page).click({ timeout: 3000 }); // Submit langsung
  const h = await waitHasil(page, 15000);
  await page.unroute('**/livewire/update');
  const a = dbAttempt();
  const gabungan = page.info.reqs.filter(r => r.includes('submitQuiz')).join(' | ');
  return { ok: h === 'LULUS' && a.selesai, detail: `hasil di layar=${h}; DB selesai=${a.selesai} skor=${a.score}; request berisi submitQuiz: ${gabungan}` };
});

add('S4b', 'Request gabungan [selectOption, submitQuiz] dikirim langsung lewat $wire (klien tanpa pra-kirim R2)', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '20');
  await answer(page, 1, 19);
  await next(page);
  await dbTersimpan(19);
  const q = await qidAt(page, 20);
  await page.evaluate(({ q, o }) => { const w = Livewire.getByName('classroom.quiz-player')[0]; w.selectOption(q, o); w.submitQuiz(); }, { q, o: optId(q, 0) });
  const h = await waitHasil(page, 8000);
  const a = dbAttempt();
  return { ok: h === 'LULUS' && a.selesai, detail: `request: ${page.info.reqs.filter(r => r.includes('submitQuiz')).join(' | ')}; hasil di layar=${h}; DB selesai=${a.selesai} skor=${a.score}` };
});

add('S4c', 'Request gabungan [submitQuiz, selectOption] (call Renderless datang SETELAH penilaian)', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '20');
  await answer(page, 1, 20);
  await dbTersimpan(20);
  const q = await qidAt(page, 20);
  await page.evaluate(({ q, o }) => { const w = Livewire.getByName('classroom.quiz-player')[0]; w.submitQuiz(); w.selectOption(q, o); }, { q, o: optId(q, 0) });
  const h = await waitHasil(page, 8000);
  const a = dbAttempt();
  return { ok: h === 'LULUS' && a.selesai, detail: `request: ${page.info.reqs.filter(r => r.includes('submitQuiz')).join(' | ')}; hasil di layar=${h}; DB selesai=${a.selesai} skor=${a.score}` };
});

add('S5', 'Offline saat Submit dengan jawaban pending: tidak dinilai + pesan jelas; setelah online Submit sukses', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '20');
  await answer(page, 1, 20, { skip: { 8: () => putus(page, () => pick(page, 0)) } });
  await dbTersimpan(19);
  await offline(page);                 // putus lagi tepat saat Submit
  await submitBtn(page).click();
  await page.waitForTimeout(2500);
  const s1 = await st(page);
  const a1 = dbAttempt();
  const pesanJelas = /belum tersimpan|koneksi/i.test(s1 ? s1.pesan : '');
  await online(page);
  await page.waitForTimeout(300);
  await submitBtn(page).click().catch(() => {});
  const h = await waitHasil(page, 10000);
  const a2 = dbAttempt();
  const ok = !a1.selesai && pesanJelas && h === 'LULUS' && a2.selesai && dbCount() === 20 && page.info.errors.length === 0;
  return { ok, detail: `saat offline: dinilai=${a1.selesai} pesan="${(s1 && s1.pesan || '').slice(0, 70)}"; setelah online: hasil=${h} selesai=${a2.selesai} jawabanDB=${dbCount()}` };
});

add('S6', 'Reload setelah gagal memilih: pending dikirim ulang di init, Submit sukses', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '20');
  await answer(page, 1, 20, { skip: { 8: () => putus(page, () => pick(page, 0)) } });
  await dbTersimpan(19);
  const sebelum = dbCount();
  await page.reload();
  await page.waitForSelector('text=Pertanyaan 1', { timeout: 15000 });
  await dbTersimpan(20);
  const setelah = dbCount();
  await toLast(page, 20);
  await submitBtn(page).click();
  const h = await waitHasil(page);
  const a = dbAttempt();
  return { ok: sebelum === 19 && setelah === 20 && h === 'LULUS' && a.selesai, detail: `DB sebelum reload=${sebelum}; DB sesudah reload=${setelah}; hasil=${h} skor=${a.score}` };
});

add('S7', 'Kuis berbatas waktu yang sudah lewat: kirim-ulang ditolak server, Submit menilai dari DB', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, 'waktu');
  await answer(page, 1, 5, { skip: { 3: () => putus(page, () => pick(page, 0)) } });
  await dbTersimpan(4);
  const q3 = await qidAt(page, 3);
  sql(`UPDATE quiz_attempts SET started_at = NOW() - INTERVAL 12 MINUTE WHERE id=${LAST}`); // lewat 10 menit + toleransi
  const n0 = page.info.reqs.length;
  await submitBtn(page).click();
  const h = await waitHasil(page, 10000);
  await page.waitForTimeout(1500);
  const a = dbAttempt();
  const kirimUlang = page.info.reqs.slice(n0).join('|').split('selectOption').length - 1;
  const ok = h !== null && a.selesai && dbAnswerQ(q3) === '(kosong)' && a.score === 80 && kirimUlang <= 3;
  return { ok, detail: `hasil=${h} selesai=${a.selesai} skor=${a.score} (4/5 benar => 80); jawaban soal 3 di DB=${dbAnswerQ(q3)} (kirim-ulang ditolak server); selectOption terkirim sesudah Submit=${kirimUlang} (tidak berulang tanpa akhir)` };
});

add('S8', 'localStorage melempar error (mode privat/penuh): kuis tetap jalan, tanpa uncaught error', async (b) => {
  const page = await newPage(await newSession(b, { storageThrows: true }));
  await startQuiz(page, '3');
  await answer(page, 1, 3);
  await dbTersimpan(3);
  const tersimpan = dbCount();
  // clearSaved() hanya terpanggil lewat event quiz-submitted yang tiba SESUDAH elemen kuis dilepas morph, jadi tidak pernah
  // teruji lewat alur Submit biasa. Panggil langsung di sini: tidak boleh melempar walau localStorage melempar.
  const clearSaved = await page.evaluate(() => {
    const e = [...document.querySelectorAll('[x-data]')].find(e => e._x_dataStack && 'currentQuestion' in e._x_dataStack[0]);
    try { e._x_dataStack[0].clearSaved(); return 'ok'; } catch (err) { return 'melempar: ' + String(err).slice(0, 80); }
  });
  await submitBtn(page).click();
  const h = await waitHasil(page);
  await sleep(1500); // error asinkron Alpine (dilempar ulang lewat setTimeout) baru terlihat sesudah ini
  const a = dbAttempt();
  return { ok: tersimpan === 3 && clearSaved === 'ok' && h === 'LULUS' && a.selesai && page.info.errors.length === 0, detail: `jawaban tersimpan di DB sebelum Submit=${tersimpan}/3; clearSaved()=${clearSaved}; hasil=${h}; uncaught/Alpine error=${page.info.errors.length} ${page.info.errors.slice(0, 1).join('')}` };
});

add('S9', 'Klik ganda Submit: tepat satu penilaian dan satu panggilan submitQuiz', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  await answer(page, 1, 3);
  await dbTersimpan(3);
  await page.evaluate(() => { const t = [...document.querySelectorAll('button')].find(x => x.textContent.includes('Submit Quiz')); t.click(); t.click(); });
  const h = await waitHasil(page);
  await page.waitForTimeout(1200);
  const selesai = Number(sql('SELECT COUNT(*) FROM quiz_attempts WHERE completed_at IS NOT NULL'));
  const n = submitCalls(page);
  return { ok: h === 'LULUS' && selesai === 1 && n === 1, detail: `hasil=${h}; attempt selesai=${selesai}; panggilan submitQuiz dari klien=${n} (server tetap menilai sekali walau klien mengirim 2)` };
});

add('S10', 'Dua tab, attempt sama: tab usang tidak menimpa jawaban yang lebih baru setelah reload', async (b) => {
  const ctx = await newSession(b);
  const t1 = await newPage(ctx);
  await startQuiz(t1, '3');
  const q1 = await qidAt(t1, 1);
  await pick(t1, 0); await until(() => dbAnswerQ(q1) === 'Opsi 0');   // tab 1: soal 1 = A
  const t2 = await newPage(ctx);                                       // tab 2 dibuka (melihat A), lalu menjadi usang
  await openLesson(t2, '3');
  await t2.waitForSelector('text=Pertanyaan 1', { timeout: 15000 });
  await t1.bringToFront();
  await pick(t1, 1); await until(() => dbAnswerQ(q1) === 'Opsi 1');   // tab 1: ganti ke B (tersimpan di server)
  const dbB = dbAnswerQ(q1);
  await t2.bringToFront();
  await next(t2); await pick(t2, 0); await t2.waitForTimeout(1000);    // tab 2 (usang) menjawab soal lain
  await t1.bringToFront();
  await t1.reload();
  await t1.waitForSelector('text=Pertanyaan 1', { timeout: 15000 });
  await t1.waitForTimeout(2500);
  const akhir = dbAnswerQ(q1);
  const idB = optId(q1, 1);
  const layar = (await st(t1)).jawab[q1];
  return { ok: dbB === 'Opsi 1' && akhir === 'Opsi 1' && Number(layar) === idB, detail: `DB sesudah tab1 pilih B=${dbB}; DB sesudah tab usang aktif + reload tab1=${akhir}; layar tab1 menunjukkan ${Number(layar) === idB ? 'B' : 'bukan B'}` };
});

add('S11', 'Gagal-A tidak menimpa jawaban B yang sukses (urutan hasil campur)', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  const q1 = await qidAt(page, 1);
  await putus(page, () => pick(page, 0));                                    // A gagal
  await pick(page, 1); await until(() => dbAnswerQ(q1) === 'Opsi 1');         // B sukses
  const dbSetelah = dbAnswerQ(q1);
  const p = (await st(page)).pending;
  await next(page); await pick(page, 0); await next(page); await pick(page, 0); await dbTersimpan(3);
  const n0 = page.info.reqs.length;
  await submitBtn(page).click();
  const h = await waitHasil(page);
  const a = dbAttempt();
  const kirimUlang = page.info.reqs.slice(n0).filter(r => r.includes('selectOption')).length;
  return { ok: dbSetelah === 'Opsi 1' && h === 'BELUM_LULUS' && a.score === 67 && kirimUlang === 0 && (p === null || p === 0), detail: `DB sesudah A gagal lalu B sukses=${dbSetelah}; pending=${p}; skor=${a.score}; kirim-ulang saat Submit=${kirimUlang}` };
});


add('S12', 'Jaring pengaman server: jawaban hilang di DB -> pesan + pindah ke soal itu, pilih ulang, Submit sukses', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  await answer(page, 1, 3);
  await dbTersimpan(3);
  const q2 = await qidAt(page, 2);
  sql(`DELETE FROM quiz_answers WHERE attempt_id=${LAST} AND question_id=${q2}`); // mis. data hilang / perangkat lain
  await submitBtn(page).click();
  const t0 = Date.now(); let s1 = await st(page);
  while (!s1.pesan && Date.now() - t0 < 6000) { await sleep(200); s1 = await st(page); }
  const a1 = dbAttempt();
  await pick(page, 0); await dbTersimpan(3);
  await toLast(page, 3);
  await submitBtn(page).click();
  const h = await waitHasil(page);
  const ok = !a1.selesai && /nomor 2 belum tersimpan/.test(s1.pesan) && s1.soal === 2 && h === 'LULUS' && dbCount() === 3 && page.info.errors.length === 0;
  return { ok, detail: `pesan="${s1.pesan.slice(0, 45)}" layar pindah ke soal ${s1.soal}; dinilai sebelum pilih ulang=${a1.selesai}; sesudah pilih ulang: hasil=${h} jawabanDB=${dbCount()} error JS=${page.info.errors.length}` };
});

add('S13', 'Pembukuan pending (tanpa jaringan): urutan hasil A/B/A, gagal-A, sukses-A belakangan', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  const q = await qidAt(page, 1);
  const o = [optId(q, 0), optId(q, 1)]; // A, B
  const r = await page.evaluate(({ q, A, B }) => {
    const e = [...document.querySelectorAll('[x-data]')].find(e => e._x_dataStack && 'currentQuestion' in e._x_dataStack[0]);
    const d = e._x_dataStack[0];
    if (typeof d.selesaiKirim !== 'function') return { tersedia: false };
    d.kirim = (qq) => { d.inflight[qq] = (d.inflight[qq] || 0) + 1; }; // tanpa jaringan: hanya pembukuan
    const call = (opt) => [{ method: 'selectOption', params: [q, opt] }];
    const cek = [];
    const pend = () => (d.pending[q] === undefined ? 'kosong' : (d.pending[q] === A ? 'A' : 'B'));
    // 1) A lalu B; A sukses, B sukses
    d.selectAnswer(q, A); d.selectAnswer(q, B);
    d.selesaiKirim(call(A), true); cek.push(['A,B: A sukses -> pending tetap B', pend() === 'B']);
    d.selesaiKirim(call(B), true); cek.push(['A,B: B sukses -> pending kosong', pend() === 'kosong']);
    // 2) A lalu B; A GAGAL, B sukses (gagal-A tidak boleh menghapus/menimpa B)
    d.selectAnswer(q, A); d.selectAnswer(q, B);
    d.selesaiKirim(call(A), false); cek.push(['A gagal -> pending tetap B, layar tetap B', pend() === 'B' && d.answers[q] === B]);
    d.selesaiKirim(call(B), true); cek.push(['lalu B sukses -> pending kosong, layar B', pend() === 'kosong' && d.answers[q] === B]);
    // 3) A, B, A; B gagal; A terakhir gagal -> tetap pending A
    d.selectAnswer(q, A); d.selectAnswer(q, B); d.selectAnswer(q, A);
    d.selesaiKirim(call(A), true); d.selesaiKirim(call(B), false);
    cek.push(['A,B,A: masih ada kiriman jalan -> pending A tidak dihapus', pend() === 'A']);
    d.selesaiKirim(call(A), false); cek.push(['A,B,A: kiriman terakhir gagal -> tetap pending A', pend() === 'A' && d.inflight[q] === 0]);
    // 4) kirim ulang A sukses -> bersih
    d.kirim(q, A); d.selesaiKirim(call(A), true); cek.push(['kirim ulang sukses -> pending kosong', pend() === 'kosong']);
    return { tersedia: true, cek };
  }, { q, A: o[0], B: o[1] });
  if (!r.tersedia) return { ok: false, detail: 'pembukuan pending tidak ada pada kode ini (kode R1)' };
  const gagal = r.cek.filter(c => !c[1]).map(c => c[0]);
  return { ok: gagal.length === 0 && page.info.errors.length === 0, detail: `${r.cek.length - gagal.length}/${r.cek.length} pemeriksaan lulus${gagal.length ? '; GAGAL: ' + gagal.join(' | ') : ''}` };
});

add('S14', 'Format lama R1 (peta penuh di localStorage) tetap terbaca aman: hanya yang berbeda dari server dikirim ulang', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  const ids = [await qidAt(page, 1), await qidAt(page, 2), await qidAt(page, 3)];
  await pick(page, 0); await next(page); await pick(page, 0);          // soal 1 dan 2 tersimpan di server
  await dbTersimpan(2);
  const key = await page.evaluate(() => { const e = [...document.querySelectorAll('[x-data]')].find(e => e._x_dataStack && 'currentQuestion' in e._x_dataStack[0]); return e._x_dataStack[0].storageKey; });
  const full = { [ids[0]]: optId(ids[0], 0), [ids[1]]: optId(ids[1], 0), [ids[2]]: optId(ids[2], 0), '999999': 5 }; // peta penuh gaya R1 + soal asing
  await page.evaluate(({ key, full }) => localStorage.setItem(key, JSON.stringify(full)), { key, full });
  const n0 = page.info.reqs.length;
  await page.reload();
  await page.waitForSelector('text=Pertanyaan 1', { timeout: 15000 });
  await dbTersimpan(3);
  await page.waitForTimeout(800);
  const kirim = page.info.reqs.slice(n0).filter(r => r.includes('selectOption'));
  const sisa = await page.evaluate((key) => localStorage.getItem(key), key);
  return { ok: dbCount() === 3 && kirim.length === 1 && page.info.errors.length === 0, detail: `jawaban di DB=${dbCount()}/3; selectOption terkirim sesudah reload=${kirim.length} (hanya soal yang belum ada di server); localStorage sesudahnya=${sisa}; error JS=${page.info.errors.length}` };
});

add('S15', 'Jaringan putus tepat saat submitQuiz (semua jawaban sudah terkonfirmasi): pesan jelas, tombol aktif lagi, Submit ulang sukses', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  await answer(page, 1, 3);
  await dbTersimpan(3);
  await offline(page);
  await submitBtn(page).click();
  await page.waitForTimeout(2000);
  const s1 = await st(page);
  const a1 = dbAttempt();
  const aktifLagi = await submitBtn(page).isEnabled().catch(() => false);
  await online(page);
  await submitBtn(page).click().catch(() => {});
  const h = await waitHasil(page);
  const a2 = dbAttempt();
  const ok = !a1.selesai && /belum diterima/.test(s1 ? s1.pesan : '') && !/belum dinilai/.test(s1 ? s1.pesan : '') && aktifLagi && h === 'LULUS' && a2.selesai;
  return { ok, detail: `saat putus: dinilai=${a1.selesai} pesan="${(s1 && s1.pesan || '').slice(0, 55)}" tombol aktif lagi=${aktifLagi}; setelah online: hasil=${h} selesai=${a2.selesai}` };
});

// ---- PR7-R2 putaran 2 (temuan peninjau independen) ----

const tombolSelesai = (page) => page.locator('span[x-text="answeredCount"]').first().innerText().then(t => Number(t.trim())).catch(() => null);

add('S16', 'Render penuh ($refresh) saat kuis berjalan dan ada jawaban pending: Submit tetap bekerja dan navigasi tidak di-reset', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  await answer(page, 1, 3, { skip: { 3: () => putus(page, () => pick(page, 0)) } }); // soal 3 gagal terkirim (pending), tetap di soal 3
  await dbTersimpan(2);
  const sebelum = await st(page);
  await page.evaluate(() => Livewire.all().find(c => c.name === 'classroom.quiz-player').$wire.$refresh()); // render penuh + morph
  await sleep(1200);
  const sesudah = await st(page);
  await submitBtn(page).click({ timeout: 5000 });
  const h = await waitHasil(page, 10000);
  const a = dbAttempt();
  const ok = sebelum.pending === 1 && sesudah.soal === sebelum.soal && h === 'LULUS' && a.selesai && dbCount() === 3 && page.info.errors.length === 0;
  return { ok, detail: `pending sebelum=${sebelum.pending}; soal sebelum/sesudah render=${sebelum.soal}/${sesudah.soal}; hasil=${h} selesai=${a.selesai} jawabanDB=${dbCount()}; request: ${page.info.reqs.join(' | ')}` };
});

add('S17', 'Tab usang di-resync ke attempt baru: layar bersih (state tidak terbelah), jawab ulang, Submit berhasil', async (b) => {
  const ctx = await newSession(b);
  const p1 = await newPage(ctx);
  await startQuiz(p1, '3');
  await answer(p1, 1, 3, { opt: 1 });                         // tab 1: semua jawaban salah, TIDAK disubmit (attempt 1)
  await dbTersimpan(3);
  const p2 = await newPage(ctx);                               // tab 2 melanjutkan attempt 1, menilai, lalu mengulang
  await openLesson(p2, '3');
  await p2.waitForSelector('text=Pertanyaan 1', { timeout: 15000 });
  await toLast(p2, 3);
  await submitBtn(p2).click();
  const h2 = await waitHasil(p2);
  await p2.click('button:has-text("Coba Lagi")');
  await p2.waitForSelector('text=Pertanyaan 1', { timeout: 15000 });
  const attempt2 = Number(sql(`SELECT ${LAST}`));
  await submitBtn(p1).click();                                 // tab 1 (usang): Submit -> server me-resync ke attempt 2
  await sleep(2500);
  const s = await st(p1);
  const teks = await tombolSelesai(p1);
  const bersih = s && s.soal === 1 && s.terjawab === 0 && teks === 0;   // objek data DAN teks di layar sama-sama attempt 2
  await answer(p1, 1, 3, { opt: 0 });                          // jawab ulang semua soal attempt 2
  await dbTersimpan(3);
  await toLast(p1, 3);
  const aktif = await submitBtn(p1).isEnabled().catch(() => false);
  await submitBtn(p1).click({ timeout: 5000 }).catch(() => {});
  const h1 = await waitHasil(p1, 10000);
  const a = dbAttempt();
  const ok = h2 === 'BELUM_LULUS' && bersih && aktif && h1 === 'LULUS' && a.selesai && a.score === 100;
  return { ok, detail: `tab2 menilai attempt 1=${h2}, attempt 2=${attempt2}; tab1 setelah resync: soal=${s && s.soal} terjawab(objek)=${s && s.terjawab} terjawab(layar)=${teks}; Submit aktif=${aktif}; hasil attempt 2=${h1} skor=${a.score}` };
});

add('S18', 'Balasan submitQuiz hilang SETELAH server menilai (gagal): pesan netral, Submit ulang menampilkan hasil percobaan', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  await answer(page, 1, 3, { opt: 1 });                        // semua salah -> Belum Lulus, masih boleh mengulang
  await dbTersimpan(3);
  await page.route('**/livewire/update', async r => {
    if ((r.request().postData() || '').includes('submitQuiz')) { await r.fetch(); await r.abort('connectionfailed'); } // server menilai, balasan hilang
    else await r.continue();
  });
  await submitBtn(page).click();
  await until(() => dbAttempt().selesai, 6000);
  await sleep(1000);
  const s1 = await st(page);
  const dinilai = dbAttempt();
  await page.unroute('**/livewire/update');
  await submitBtn(page).click().catch(() => {});
  const h = await waitHasil(page, 10000);
  const teks = (await page.locator('body').innerText()).replace(/\s+/g, ' ');
  const adaCobaLagi = /Coba Lagi/.test(teks);
  const mulai = /Siap Mengerjakan Quiz/.test(teks);
  const attempts = Number(sql('SELECT COUNT(*) FROM quiz_attempts'));
  const pesan = s1 ? s1.pesan : '';
  const ok = dinilai.selesai && /belum diterima/.test(pesan) && !/belum dinilai/.test(pesan) && h === 'BELUM_LULUS' && adaCobaLagi && !mulai && attempts === 1;
  return { ok, detail: `server sudah menilai=${dinilai.selesai} skor=${dinilai.score}; pesan="${pesan.slice(0, 60)}"; setelah Submit ulang: hasil=${h} CobaLagi=${adaCobaLagi} layarMulai=${mulai} attempt=${attempts}` };
});

add('S19', 'Balasan HTTP 200 non-JSON (portal captive) mengunci antrean: pesan menyebut muat ulang; reload memulihkan', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, '3');
  const q2 = await qidAt(page, 2);
  let n = 0;
  await page.route('**/livewire/update', r => {
    let calls = [];
    try { calls = JSON.parse(r.request().postData()).components.flatMap(c => c.calls || []); } catch (e) {}
    if (calls.some(c => c.method === 'selectOption' && Number(c.params[0]) === q2) && n++ < 1) return r.fulfill({ status: 200, contentType: 'text/html', body: '<html><body>Portal WiFi</body></html>' });
    return r.continue();
  });
  await answer(page, 1, 3);
  await sleep(1000);
  await submitBtn(page).click();
  const t0 = Date.now(); let s1 = await st(page);
  while (!/muat ulang/.test(s1.pesan) && Date.now() - t0 < 25000) { await sleep(500); s1 = await st(page); }
  const a1 = dbAttempt();
  await page.unroute('**/livewire/update');
  await page.reload();
  await page.waitForSelector('text=Pertanyaan 1', { timeout: 15000 });
  await dbTersimpan(3);
  await toLast(page, 3);
  await submitBtn(page).click();
  const h = await waitHasil(page, 10000);
  const ok = !a1.selesai && /muat ulang/.test(s1.pesan) && dbCount() === 3 && h === 'LULUS';
  return { ok, detail: `sebelum reload: dinilai=${a1.selesai} pesan="${s1.pesan.slice(0, 120)}"; sesudah reload: jawabanDB=${dbCount()} hasil=${h}` };
});

add('S20', 'Waktu habis saat offline: timeExpired diulang setelah online, hasil tampil tanpa reload (soal belum lengkap)', async (b) => {
  const page = await newPage(await newSession(b));
  await startQuiz(page, 'waktu');
  sql(`UPDATE quiz_attempts SET started_at = NOW() - INTERVAL 586 SECOND WHERE id=${LAST}`); // sisa ~14 detik dari 10 menit
  await page.reload();
  await page.waitForSelector('text=Pertanyaan 1', { timeout: 15000 });
  await pick(page, 0);
  await dbTersimpan(1);
  await offline(page);
  await sleep(20000);                                          // timer habis saat jaringan putus (percobaan timeExpired gagal)
  const gagalSelama = page.info.reqs.filter(r => r.includes('timeExpired')).length;
  const a1 = dbAttempt();
  await online(page);
  const h = await waitHasil(page, 12000);                      // retry tiap 5 detik -> server menutup attempt
  const a2 = dbAttempt();
  const ok = !a1.selesai && gagalSelama >= 2 && h !== null && a2.selesai && a2.score === 20;
  return { ok, detail: `saat offline: dinilai=${a1.selesai}, percobaan timeExpired=${gagalSelama}; setelah online: hasil=${h} selesai=${a2.selesai} skor=${a2.score} (1/5 benar => 20)` };
});

add('S21', 'Dua tab di browser yang sama: jawaban pending tab A ikut terkirim saat Submit dari tab B', async (b) => {
  const ctx = await newSession(b);
  const A = await newPage(ctx);
  await startQuiz(A, '3');
  await answer(A, 1, 3, { opt: 0 });                           // semua benar, tersimpan di server
  await dbTersimpan(3);
  const q1 = await qidAt(A, 1);
  const B = await newPage(ctx);
  await openLesson(B, '3');
  await B.waitForSelector('text=Pertanyaan 1', { timeout: 15000 });
  await toFirst(A);
  await putus(A, () => pick(A, 1));                            // tab A: ganti soal 1 ke Opsi 1 saat offline -> pending di localStorage bersama
  const dbSebelum = dbAnswerQ(q1);
  await B.bringToFront();
  await toLast(B, 3);
  await submitBtn(B).click();
  const h = await waitHasil(B, 10000);
  const a = dbAttempt();
  const akhir = dbAnswerQ(q1);
  const ok = dbSebelum === 'Opsi 0' && akhir === 'Opsi 1' && a.selesai && a.score === 67 && h === 'BELUM_LULUS';
  return { ok, detail: `DB soal 1 sebelum Submit tab B=${dbSebelum}; saat dinilai=${akhir} (pilihan terakhir tab A); skor=${a.score} (Opsi 1 salah => 67); hasil=${h}` };
});

// ---------------------------------------------------------------- runner
(async () => {
  const browser = await chromium.launch();
  const rows = [];
  for (const sc of S) {
    if (only.length && !only.includes(sc.id)) continue;
    resetDb();
    let r;
    try { r = await sc.run(browser); } catch (e) { r = { ok: false, detail: 'ERROR skrip: ' + String(e.message).split('\n')[0] }; }
    for (const c of openContexts.splice(0)) await c.close().catch(() => {}); // tutup sisa tab agar tidak mengganggu skenario berikut
    rows.push({ id: sc.id, nama: sc.nama, hasil: r.info ? 'INFO' : (r.ok ? 'LULUS' : 'GAGAL'), detail: r.detail });
    if (!asJson) console.error(`[${rows[rows.length - 1].hasil}] ${sc.id} ${sc.nama}`);
  }
  await browser.close();
  if (!args.includes('--keep')) resetDb(); // --keep: biarkan data skenario terakhir untuk diperiksa manual
  if (asJson) console.log(JSON.stringify(rows, null, 1));
  else {
    console.log('\n| ID | Skenario | Hasil | Rincian |\n|---|---|---|---|');
    rows.forEach(r => console.log(`| ${r.id} | ${r.nama} | ${r.hasil} | ${r.detail} |`));
    const gagal = rows.filter(r => r.hasil === 'GAGAL').length;
    console.log(`\nRingkasan: ${rows.filter(r => r.hasil === 'LULUS').length} LULUS, ${gagal} GAGAL`);
  }
  process.exit(rows.some(r => r.hasil === 'GAGAL') ? 1 : 0);
})().catch(e => { console.error('ERROR harness:', e.message); process.exit(2); });
