const { chromium, BASE, newPage, login, shot } = require('./lib.cjs');
const O = __dirname + '/shots/peserta/'; const C = '/courses/training-of-trainers-skkni/learn/';
const go = (p, u) => p.goto(BASE + u, { waitUntil: 'networkidle' });
const T = async (n, f) => { try { await f(); console.log('ok', n); } catch (e) { console.log('ERR', n, e.message.split('\n')[0]); } };
(async () => {
  const b = await chromium.launch(); const D = { dsf: 2 };
  let { page } = await newPage(b, D);
  await T('silabus', async () => { await go(page, '/courses/training-of-trainers-skkni'); const h = page.getByRole('heading', { name: 'Silabus Kelas' }); await h.scrollIntoViewIfNeeded(); const s = h.locator('xpath=ancestor::div[.//button][1]'); await s.locator('button').first().click(); await page.waitForTimeout(500); const bb = await h.boundingBox(); await page.screenshot({ path: O + '03-silabus.jpg', quality: 80, clip: { x: 0, y: bb.y - 30, width: 1280, height: 560 } }); });
  await T('validate', async () => { await go(page, '/certificate/validate'); await page.getByPlaceholder(/Cert ID/).fill('TE/PP/2026/0012'); await page.locator('button', { hasText: 'Periksa' }).click(); await page.waitForTimeout(1500); await shot(page, O + '19-verifikasi.jpg'); });
  ({ page } = await newPage(b, D)); await login(page, 'dedi@contoh.id');
  await T('quiz', async () => { await go(page, C + 'kuis-modul-1-4'); await page.getByRole('button', { name: /Mulai Quiz/ }).click(); await page.waitForTimeout(800); await page.locator('[wire\\:click^=selectOption]').first().click(); await page.waitForTimeout(800); await page.getByText('Submit Quiz', { exact: false }).last().click(); await page.waitForTimeout(800); const y = page.getByRole('button', { name: /^(Ya|Kirim|Submit)/ }); if (await y.count()) await y.last().click().catch(() => {}); await page.waitForTimeout(2000); await shot(page, O + '15-kuis-hasil.jpg'); });
  await b.close();
})();
