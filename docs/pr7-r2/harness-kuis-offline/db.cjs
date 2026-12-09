// Akses DB sandbox + pengaman untuk harness (hanya developer; data sintetis).
// Harness MENGHAPUS isi quiz_answers, quiz_attempts, dan lesson_progress di antara skenario, jadi:
//   - DB_DATABASE, DB_USERNAME, DB_PASSWORD wajib diisi eksplisit lewat env (tidak ada default yang bisa nyasar ke DB lain);
//   - nama DB harus diawali "lms_br_" atau mengandung "sandbox" (penanda DB sandbox);
//   - host DB harus lokal.
// Bila salah satu tidak terpenuhi, harness berhenti SEBELUM menjalankan query apa pun.
const { execFileSync } = require('child_process');

function berhenti(pesan) {
  console.error('ERROR harness (pengaman DB): ' + pesan);
  process.exit(2);
}

for (const nama of ['DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD']) {
  if (!(nama in process.env)) berhenti(`env ${nama} wajib diisi eksplisit (lihat README). Tidak ada nilai default.`);
}
const DB = process.env.DB_DATABASE;
const HOST = process.env.DB_HOST || '127.0.0.1';
const PORT = process.env.DB_PORT || '3306';

if (!/^lms_br_/i.test(DB) && !/sandbox/i.test(DB)) {
  berhenti(`nama DB "${DB}" bukan DB sandbox (harus diawali "lms_br_" atau mengandung "sandbox"). Harness menghapus data kuis; tidak dijalankan.`);
}
if (!['127.0.0.1', 'localhost', '::1'].includes(HOST)) {
  berhenti(`DB_HOST "${HOST}" bukan host lokal. Harness hanya boleh menyentuh DB sandbox di mesin developer.`);
}

const sql = (q) => execFileSync('mysql', ['-h', HOST, '-P', PORT, '-u', process.env.DB_USERNAME, DB, '-N', '-e', q],
  { env: { ...process.env, MYSQL_PWD: process.env.DB_PASSWORD }, stdio: ['ignore', 'pipe', 'ignore'] }).toString().trim();

const resetDb = () => sql('SET FOREIGN_KEY_CHECKS=0; DELETE FROM quiz_answers; DELETE FROM quiz_attempts; DELETE FROM lesson_progress; SET FOREIGN_KEY_CHECKS=1;');

module.exports = { sql, resetDb, DB };
