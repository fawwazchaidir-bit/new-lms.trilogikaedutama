const { chromium, BASE, newPage, login, shot } = require('./lib.cjs');
const go = (p, u) => p.goto(BASE + u, { waitUntil: 'networkidle' });
const T = async (n, f) => { try { await f(); console.log('ok', n); } catch (e) { console.log('ERR', n, e.message.split('\n')[0]); } };
const W = ms => new Promise(r => setTimeout(r, ms));
async function section(page, file, text, h = 700, opts = {}) {
  const el = page.getByText(text, { exact: opts.exact ?? false }).first(); await el.scrollIntoViewIfNeeded(); await W(400);
  const bb = await el.boundingBox(); const y = Math.max(0, bb.y - (opts.pad ?? 40));
  await page.screenshot({ path: file, quality: 80, clip: { x: opts.x ?? 256, y, width: (opts.w ?? 1024), height: Math.min(h, 800 - y) } });
}
(async () => {
  const b = await chromium.launch(); const D = { dsf: 2 };
  // INSTRUKTUR
  let O = __dirname + '/shots/instruktur/'; let { page } = await newPage(b, D); await login(page, 'hendra@contoh.id');
  await T('i-dash', async () => { await go(page, '/admin/dashboard'); await shot(page, O + '01-dashboard.jpg'); });
  await T('i-courses', async () => { await go(page, '/admin/courses'); await shot(page, O + '02-kursus-saya.jpg'); });
  await T('i-edit', async () => { await go(page, '/admin/courses/1/edit'); await shot(page, O + '03-ubah-info.jpg'); });
  await T('i-curr', async () => { await go(page, '/admin/courses/1/curriculum'); await shot(page, O + '04-kurikulum.jpg'); });
  await T('i-lesson', async () => { await page.locator('[wire\\:click^=openLessonModal]').nth(1).click(); await W(900); await shot(page, O + '05-ubah-pelajaran.jpg'); });
  await T('i-subm', async () => { await go(page, '/admin/courses/1/submissions'); await shot(page, O + '06-tugas-akhir.jpg'); await page.locator('[wire\\:click^=openGradingModal]').first().click(); await W(800); await shot(page, O + '07-beri-nilai.jpg'); });
  await T('i-harian', async () => { await go(page, '/admin/courses/1/edit'); await page.getByText('Tugas Harian', { exact: false }).first().click(); await W(1000); await shot(page, O + '08-tugas-harian.jpg'); await page.locator('[wire\\:click^=openGradingModal]').first().click(); await W(800); await shot(page, O + '08b-nilai-tugas-harian.jpg'); });
  await T('i-grades', async () => { await go(page, '/admin/courses/1/grades'); await shot(page, O + '09-nilai-peserta.jpg'); });
  await T('i-foto', async () => { await go(page, '/profile'); await section(page, O + '10-foto-fasilitator.jpg', 'Foto profil fasilitator', 520); });
  await T('i-profil', async () => { await go(page, '/profile'); await shot(page, O + '11-profil.jpg', { full: true }); });
  // ADMIN
  O = __dirname + '/shots/admin/'; ({ page } = await newPage(b, D)); await login(page, 'dimas@contoh.id');
  await T('a-dash', async () => { await go(page, '/admin/dashboard'); await shot(page, O + '01-dashboard.jpg'); });
  await T('a-courses', async () => { await go(page, '/admin/courses'); await shot(page, O + '02-kursus.jpg'); await page.getByRole('button', { name: /Tambah Kursus/ }).click(); await W(900); await shot(page, O + '03-tambah-kursus.jpg'); });
  await T('a-edit', async () => { await go(page, '/admin/courses/1/edit'); await shot(page, O + '04-pengaturan.jpg', { full: true }); });
  await T('a-akses', async () => { await go(page, '/admin/courses/1/edit'); await section(page, O + '05-masa-akses.jpg', 'Masa Akses', 700); });
  await T('a-isi', async () => { await section(page, O + '06-isi-halaman.jpg', 'Isi halaman program', 760); });
  await T('a-fasil', async () => { await section(page, O + '07-fasilitator.jpg', 'Fasilitator di halaman program', 640); });
  await T('a-curr', async () => { await go(page, '/admin/courses/1/curriculum'); await shot(page, O + '08-kurikulum.jpg'); });
  await T('a-quiz', async () => { const l = page.locator('div', { hasText: /^Kuis Modul 1/ }); await page.locator('[wire\\:click^=openLessonModal]').nth(4).click(); await W(900); await shot(page, O + '09-pelajaran-kuis.jpg'); const m = page.locator('[role=dialog], .fixed.inset-0').last(); await page.mouse.wheel(0, 700); await W(500); await shot(page, O + '09b-pelajaran-kuis-2.jpg'); });
  await T('a-pre', async () => { await go(page, '/admin/courses/1/pre-test'); await shot(page, O + '10-pretest.jpg'); });
  await T('a-post', async () => { await go(page, '/admin/courses/1/post-test'); await shot(page, O + '11-posttest.jpg', { full: true }); });
  await T('a-cat', async () => { await go(page, '/admin/categories'); await shot(page, O + '12-kategori.jpg'); });
  await T('a-promo', async () => { await go(page, '/admin/promo-codes'); await shot(page, O + '13-promo.jpg'); await page.getByRole('button', { name: /Buat Promo/ }).click(); await W(900); await shot(page, O + '14-buat-promo.jpg'); });
  await T('a-tx', async () => { await go(page, '/admin/transactions'); await shot(page, O + '15-pembayaran.jpg', { full: true }); await page.locator('[title=Detail]').first().click(); await W(900); await shot(page, O + '16-detail-transaksi.jpg'); });
  await T('a-inh', async () => { await go(page, '/admin/inhouse-requests'); await shot(page, O + '17-inhouse.jpg'); });
  await T('a-fms', async () => { await go(page, '/admin/fms-outbox'); await shot(page, O + '18-outbox-fms.jpg'); });
  await T('a-enr', async () => { await go(page, '/admin/enrollments'); await shot(page, O + '19-enrollment.jpg', { full: true }); });
  await T('a-alm', async () => { await go(page, '/admin/alumni-codes'); await page.fill('input', 'ALM-PP-7K2Q'); await page.getByRole('button', { name: /Periksa/ }).click(); await W(1200); await shot(page, O + '20-kode-alumni.jpg'); });
  await T('a-users', async () => { await go(page, '/admin/users'); await shot(page, O + '21-users.jpg'); await page.locator('[wire\\:click=create]').first().click(); await W(900); await shot(page, O + '22-tambah-user.jpg'); });
  await T('a-nonaktif', async () => { await go(page, '/admin/users'); await page.locator('[title=Nonaktifkan]').nth(1).click(); await W(900); await shot(page, O + '23-nonaktifkan.jpg'); });
  await T('a-hapus', async () => { await go(page, '/admin/users'); await page.locator('[wire\\:click^=konfirmasiHapus]').first().click(); await W(900); await page.locator('input[type=text]:visible, input[type=email]:visible').last().fill('joko@contoh.id'); await W(500); await shot(page, O + '24-hapus-akun.jpg'); });
  await T('a-hapus-tolak', async () => { await go(page, '/admin/users'); await page.locator('[wire\\:click^=konfirmasiHapus]').nth(2).click(); await W(900); await page.locator('input[type=text]:visible, input[type=email]:visible').last().fill('fajar@contoh.id'); const btn = page.getByRole('button', { name: /Hapus permanen/ }); await btn.click(); await W(1200); await shot(page, O + '25-hapus-ditolak.jpg'); });
  await T('a-help', async () => { await go(page, '/admin/help-center/articles'); await shot(page, O + '26-artikel-bantuan.jpg'); });
  // SUPERADMIN
  O = __dirname + '/shots/superadmin/'; ({ page } = await newPage(b, D)); await login(page, 'rina@contoh.id');
  await T('s-users', async () => { await go(page, '/admin/users'); await page.selectOption('select[wire\\:model\\.live=roleFilter]', 'admin'); await W(1200); await shot(page, O + '01-daftar-admin.jpg'); });
  await T('s-tambah', async () => { await go(page, '/admin/users'); await page.locator('[wire\\:click=create]').first().click(); await W(900); await shot(page, O + '02-tambah-admin.jpg'); });
  await T('s-ubah', async () => { await go(page, '/admin/users'); await page.selectOption('select[wire\\:model\\.live=roleFilter]', 'admin'); await W(1200); await page.locator('[title=Ubah]').first().click(); await W(900); await shot(page, O + '03-ubah-admin.jpg'); });
  await T('s-jadikan', async () => { await go(page, '/admin/users'); await page.selectOption('select[wire\\:model\\.live=roleFilter]', 'admin'); await W(1200); const j = page.locator('[title="Jadikan superadmin"]').first(); await j.hover(); await W(400); await shot(page, O + '04-jadikan-superadmin.jpg'); await j.click(); await W(900); await shot(page, O + '05-konfirmasi-superadmin.jpg'); });
  await T('s-dash', async () => { await go(page, '/admin/dashboard'); await shot(page, O + '00-dashboard.jpg'); });
  await b.close();
})();
