// Uji bundel Vite hasil build: (1) kompatibilitas "HP 2022/23" (API baru dihapus), (2) halaman non-dokumen tidak memuat chunk PDF.js
const { chromium } = require('playwright');
const MID = `(function(){const del=(o,k)=>{try{delete o[k]}catch(e){}};
del(Promise,'withResolvers');del(Promise,'try');del(Array,'fromAsync');del(Uint8Array,'fromBase64');del(Uint8Array.prototype,'toHex');del(Uint8Array.prototype,'toBase64');del(Uint8Array,'fromHex');
del(Set.prototype,'union');del(Set.prototype,'intersection');del(Set.prototype,'difference');del(Map.prototype,'getOrInsertComputed');del(Map.prototype,'getOrInsert');del(Math,'sumPrecise');del(Math,'f16round');del(globalThis,'Float16Array');
del(Object,'groupBy');del(Map,'groupBy');del(URL,'parse');del(globalThis,'Iterator');del(Error,'isError');})();`;
const ready = () => { const r = document.querySelector('[x-data*="pdfViewer"]'); const d = window.Alpine && r && r._x_dataStack && r._x_dataStack[0]; return d && d.loading === false && !d.error && document.querySelector('#pdf-canvas').width > 300; };
(async () => {
  const b = await chromium.launch(); const res = [];
  for (const mode of ['normal', 'HP-2022/23']) {
    const ctx = await b.newContext({ viewport: { width: 1300, height: 900 } }); const p = await ctx.newPage(); const errs = [];
    p.on('pageerror', e => errs.push(String(e).slice(0, 160)));
    await p.route('**/fonts.bunny.net/**', r => r.abort());
    if (mode !== 'normal') {
      await p.addInitScript(MID);
      await p.route(/build\/assets\/(pdf-viewer|pdf\.worker)[^/]*\.js$/, async r => { const rr = await r.fetch(); r.fulfill({ response: rr, body: MID + '\n' + (await rr.text()) }); });
    }
    await p.goto('http://127.0.0.1:8001/login'); await p.fill('input[name=email]', 'siswa@example.test'); await p.fill('input[name=password]', 'password123');
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
    await p.goto('http://127.0.0.1:8001/courses/kursus-uji/learn/dokumen-sample');
    let hasil = 'OK';
    try { await p.waitForFunction(ready, null, { timeout: 30000 }); } catch (e) { hasil = 'GAGAL'; }
    res.push({ mode, hasil, errs: errs.join(' | ') }); await ctx.close();
  }
  // non-dokumen: dashboard & halaman lain tidak boleh memuat chunk pdf
  const ctx = await b.newContext(); const p = await ctx.newPage(); const pdfReq = [];
  p.on('request', r => { if (/pdf-viewer|pdf\.worker/.test(r.url())) pdfReq.push(r.url()); });
  await p.route('**/fonts.bunny.net/**', r => r.abort());
  await p.goto('http://127.0.0.1:8001/login'); await p.fill('input[name=email]', 'siswa@example.test'); await p.fill('input[name=password]', 'password123');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  const urls = ['/dashboard', '/courses', '/courses/kursus-uji'];
  for (const u of urls) { await p.goto('http://127.0.0.1:8001' + u, { waitUntil: 'networkidle' }).catch(() => {}); }
  res.push({ mode: 'halaman non-dokumen ' + urls.join(' '), hasil: pdfReq.length === 0 ? 'OK (0 permintaan chunk PDF)' : 'GAGAL ' + pdfReq.join(',') });
  console.table(res); await b.close();
})();
