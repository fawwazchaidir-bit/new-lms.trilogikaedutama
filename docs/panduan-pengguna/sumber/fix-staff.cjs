const { chromium, BASE, newPage, login, shot } = require('./lib.cjs');
const go = (p, u) => p.goto(BASE + u, { waitUntil: 'networkidle' });
const T = async (n, f) => { try { await f(); console.log('ok', n); } catch (e) { console.log('ERR', n, e.message.split('\n')[0]); } };
const W = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const b = await chromium.launch(); const O = __dirname + '/shots/admin/';
  const { page } = await newPage(b, { dsf: 2 }); await login(page, 'dimas@contoh.id');

  await T('tolak', async () => { await go(page, '/admin/users'); const row = page.locator('tr', { hasText: 'fajar@contoh.id' }); await row.locator('[wire\\:click^=konfirmasiHapus]').click(); await W(900); await page.locator('input:visible').last().fill('fajar@contoh.id'); await page.locator('button:visible', { hasText: 'Hapus permanen' }).last().click(); await W(1500); await shot(page, O + '25-hapus-ditolak.jpg'); });
  await b.close();
})();
