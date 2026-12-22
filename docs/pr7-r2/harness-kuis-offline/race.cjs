// Uji balapan (konkurensi) sungguhan terhadap /livewire/update (hanya developer; data sintetis; DB sandbox).
// PHPUnit tidak bisa memicu balapan karena semua tes berbagi satu koneksi DB, jadi balapan diuji di sini.
// Pakai: node docs/pr7-r2/harness-kuis-offline/race.cjs [--n=60] [--k=4]   (prasyarat/env: lihat README.md)
//
//  B1  selectOption(SALAH) paralel dengan submitQuiz: jawaban tidak boleh berubah SETELAH dinilai
//      (is_correct dan skor harus selalu cocok dengan jawaban yang tersimpan).
//  B2  selectOption paralel untuk soal yang sama pada attempt baru: tepat satu baris quiz_answers per soal.
const { request } = require('playwright');
const path = require('path');
const { execFileSync } = require('child_process');
const { sql, resetDb } = require('./db.cjs'); // pengaman DB sandbox (menolak DB selain sandbox)

const BASE = process.env.BASE_URL || 'http://127.0.0.1:8031';
const REPO = path.resolve(__dirname, '../../..');
const args = process.argv.slice(2);
const num = (nama, def) => Number((args.find(a => a.startsWith(`--${nama}=`)) || '').split('=')[1] || def);
const N = num('n', 60), K = num('k', 4);

const seed = process.env.SEED_JSON ? JSON.parse(process.env.SEED_JSON)
  : JSON.parse(execFileSync('php', [path.join(__dirname, 'seed.php')], { cwd: REPO }).toString().trim().split('\n').pop());
const [COURSE, LESSON] = seed['3'];
const call = (method, params = []) => ({ path: '', method, params });

async function masuk() {
  const ctx = await request.newContext({ baseURL: BASE });
  const html = await (await ctx.get('/login')).text();
  const token = html.match(/name="_token" value="([^"]+)"/)[1];
  await ctx.post('/login', { form: { _token: token, email: 'siswa@example.test', password: 'rahasia-uji-123' }, maxRedirects: 0 }).catch(() => {});
  const page = await (await ctx.get(`/courses/${COURSE}/learn/${LESSON}`)).text();
  const csrf = (page.match(/<meta name="csrf-token" content="([^"]+)"/) || [])[1];
  const dec = (v) => v.replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
  let snapshot = null, m;
  const re = /wire:snapshot="([^"]+)"/g;
  while ((m = re.exec(page))) { const raw = dec(m[1]); if (raw.includes('quiz-player')) { snapshot = raw; break; } }
  if (!csrf || !snapshot) throw new Error('gagal login / menemukan komponen quiz-player (sudah menjalankan seed.php?)');
  return { ctx, csrf, snapshot };
}

// paralel=true: kegagalan request (mis. 500 karena deadlock) ditoleransi dan hasilnya tetap diukur lewat DB;
// request penyiapan (paralel=false) yang gagal menghentikan harness dengan pesan jelas.
async function lw(s, snapshot, calls, paralel = false) {
  const r = await s.ctx.post('/livewire/update', {
    headers: { 'X-CSRF-TOKEN': s.csrf, 'X-Livewire': '1', 'Content-Type': 'application/json', Accept: 'application/json' },
    data: { _token: s.csrf, components: [{ snapshot, updates: {}, calls }] },
  });
  const teks = await r.text();
  let j = null;
  try { j = JSON.parse(teks); } catch (e) { /* bukan JSON */ }
  const c = j && j.components && j.components[0];
  if (!c && !paralel) throw new Error(`request penyiapan /livewire/update gagal (status ${r.status()}): ${teks.slice(0, 120).replace(/\s+/g, ' ')}`);
  return c ? { snapshot: c.snapshot } : { snapshot: null };
}

const LAST = '(SELECT MAX(id) FROM quiz_attempts)';
const soalAttempt = () => JSON.parse(sql(`SELECT question_order FROM quiz_attempts WHERE id=${LAST}`));
const opsi = (q, benar) => Number(sql(`SELECT id FROM question_options WHERE question_id=${q} AND is_correct=${benar ? 1 : 0} LIMIT 1`));

(async () => {
  const s = await masuk();
  const hasil = [];

  // ---- B1
  let berubah = 0, dinilai = 0;
  for (let i = 0; i < N; i++) {
    resetDb();
    const r0 = await lw(s, s.snapshot, [call('startQuiz')]);
    const qs = soalAttempt();
    const r1 = await lw(s, r0.snapshot, qs.map(q => call('selectOption', [q, opsi(q, true)])));
    const salah = opsi(qs[0], false);
    await Promise.all([
      lw(s, r1.snapshot, [call('submitQuiz')], true),
      ...Array.from({ length: K }, () => lw(s, r1.snapshot, [call('selectOption', [qs[0], salah])], true)),
    ]);
    if (sql(`SELECT completed_at IS NOT NULL FROM quiz_attempts WHERE id=${LAST}`) !== '1') continue;
    dinilai++;
    // is_correct tersimpan (hasil penilaian) harus cocok dengan kebenaran opsi yang kini tersimpan
    const rows = sql(`SELECT CONCAT(qa.is_correct,'|',o.is_correct) FROM quiz_answers qa JOIN question_options o ON o.id=qa.selected_option_id WHERE qa.attempt_id=${LAST}`).split('\n');
    if (rows.some(x => x.split('|')[0] !== x.split('|')[1])) berubah++;
  }
  hasil.push({ id: 'B1', nama: `selectOption paralel dengan submitQuiz (${N}x, ${K} selectOption per putaran)`, ok: berubah === 0 && dinilai > 0, detail: `attempt dinilai=${dinilai}; jawaban berubah SETELAH dinilai=${berubah} (harus 0)` });

  // ---- B2
  let ganda = 0;
  for (let i = 0; i < N; i++) {
    resetDb();
    const r0 = await lw(s, s.snapshot, [call('startQuiz')]);
    const q = soalAttempt()[0];
    const ops = sql(`SELECT id FROM question_options WHERE question_id=${q}`).split('\n').map(Number);
    await Promise.all(Array.from({ length: K + 2 }, (_, k) => lw(s, r0.snapshot, [call('selectOption', [q, ops[k % ops.length]])], true)));
    if (Number(sql(`SELECT COUNT(*) FROM quiz_answers WHERE attempt_id=${LAST} AND question_id=${q}`)) !== 1) ganda++;
  }
  hasil.push({ id: 'B2', nama: `selectOption paralel untuk soal yang sama (${N}x, ${K + 2} request per putaran)`, ok: ganda === 0, detail: `putaran dengan baris ganda atau tanpa baris=${ganda} (harus 0)` });

  resetDb();
  console.log('| ID | Skenario | Hasil | Rincian |\n|---|---|---|---|');
  hasil.forEach(r => console.log(`| ${r.id} | ${r.nama} | ${r.ok ? 'LULUS' : 'GAGAL'} | ${r.detail} |`));
  process.exit(hasil.every(r => r.ok) ? 0 : 1);
})().catch(e => { console.error('ERROR harness:', e.message); process.exit(2); });
