const { chromium } = require('playwright');
const fs = require('fs');
const BASE = process.env.BASE || 'http://127.0.0.1:8001';
const LABEL = process.argv[2] || 'baru';
const ready = () => { const r = document.querySelector('[x-data*="pdfViewer"]'); const d = window.Alpine && r && r._x_dataStack && r._x_dataStack[0]; return d && d.loading === false && !d.error && document.querySelector('#pdf-canvas').width > 300; };
const out = [];
const check = (n, ok, d = '') => out.push({ test: n, ok: ok ? 'LULUS' : 'GAGAL', detail: d });
async function session(b, dpr, lesson) {
  const ctx = await b.newContext({ viewport: { width: 1300, height: 900 }, deviceScaleFactor: dpr });
  const p = await ctx.newPage(); p.errs = []; p.resp = [];
  p.failedUrls = []; p.on('requestfailed', r => p.failedUrls.push(r.url())); p.on('console', m => { if (m.type() === 'error') p.errs.push(m.text()); }); p.on('pageerror', e => p.errs.push(String(e)));
  p.on('response', r => { if (r.url().includes('/lesson-document/')) p.resp.push({ status: r.status(), h: r.headers(), req: r.request().headers()['range'] || null }); });
  await p.route('**/fonts.bunny.net/**', r => r.abort());
  await p.route('**/cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js', r => r.fulfill({ path: 'node_modules/pdfjs-dist/build/pdf.min.js', contentType: 'application/javascript' }));
  await p.route('**/cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js', r => r.fulfill({ path: 'node_modules/pdfjs-dist/build/pdf.worker.min.js', contentType: 'application/javascript' }));
  await p.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
  await p.fill('input[name=email]', 'siswa@example.test'); await p.fill('input[name=password]', 'password123');
  await Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded' }), p.click('button[type=submit]')]);
  await p.goto(`${BASE}/courses/kursus-uji/learn/${lesson}`, { waitUntil: 'domcontentloaded' });
  return { ctx, p };
}
const nonBlank = () => { const c = document.querySelector('#pdf-canvas'); const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data; let n = 0; for (let i = 0; i < d.length; i += 4 * 97) if (d[i] < 200 || d[i + 1] < 200 || d[i + 2] < 200) n++; return n; };
(async () => {
  const b = await chromium.launch();
  for (const dpr of [1, 2, 3]) {
    const { ctx, p } = await session(b, dpr, 'dokumen-sample');
    await p.waitForFunction(ready, null, { timeout: 30000 }); await p.waitForTimeout(600);
    const m = await p.evaluate(() => { const c = document.querySelector('#pdf-canvas'); return { bitmapW: c.width, cssW: c.clientWidth, dpr: devicePixelRatio, label: document.querySelector('[x-text*="%"]')?.textContent }; });
    const ratio = m.bitmapW / (m.cssW * m.dpr);
    check(`E1 DPR${dpr} [${LABEL}]: bitmap / piksel layar`, true, `${ratio.toFixed(2)} (bitmap ${m.bitmapW}px, CSS ${m.cssW}px, zoom ${m.label})`);
    if (dpr === 2) {
      await p.evaluate(() => { const c = document.querySelector('#pdf-canvas'); const k = document.querySelector('[x-ref="container"]'); k.scrollTop = c.offsetTop + 0.5285 * c.clientHeight - 150; });
      await p.waitForTimeout(200); const box = await p.locator('#pdf-canvas').boundingBox();
      await p.screenshot({ path: `e2e-${LABEL}-dpr2.png`, clip: { x: box.x + (50 / 595) * box.width - 8, y: Math.max(0, box.y + (445 / 842) * box.height - 14), width: 360, height: 40 } });
      const before = await p.evaluate(nonBlank);
      // Livewire me-render ulang komponen (mis. setelah aksi seperti "Tandai Selesai")
      await p.evaluate(() => Livewire.all()[0].$wire.$refresh()); await p.waitForTimeout(1500);
      const after = await p.evaluate(() => { const c = document.querySelector('#pdf-canvas'); return { w: c.width, h: c.height, styleW: c.style.width }; });
      const blank = await p.evaluate(nonBlank);
      check(`E2 [${LABEL}]: kanvas bertahan setelah Livewire me-render ulang`, after.w > 300 && blank > 0, `lebar bitmap sesudah=${after.w}, style.width='${after.styleW}', piksel gelap ${before} -> ${blank}`);
      const real = p.errs.filter(e => !e.startsWith('Failed to load resource')); const unexpected = p.failedUrls.filter(u => !u.includes('fonts.bunny.net'));
      check(`E3 [${LABEL}]: tanpa error konsol & tanpa permintaan gagal selain font yang sengaja diblok`, real.length === 0 && unexpected.length === 0, `error=${JSON.stringify(real)} gagal=${JSON.stringify(unexpected)}`);
      const r = p.resp[0];
      check(`E4 [${LABEL}]: header endpoint PDF`, r && r.h['cache-control']?.includes('private') && !r.h['cache-control'].includes('public') && !r.h['access-control-allow-origin'] && r.h['content-type'] === 'application/pdf' && r.h['x-content-type-options'] === 'nosniff', JSON.stringify({ status: r?.status, cc: r?.h['cache-control'], acao: r?.h['access-control-allow-origin'] || null, ct: r?.h['content-type'], nosniff: r?.h['x-content-type-options'], ar: r?.h['accept-ranges'] }));
    }
    await ctx.close();
  }
  // PDF besar lewat server Laravel sungguhan
  { const { ctx, p } = await session(b, 2, 'dokumen-big'); const t0 = Date.now();
    await p.waitForFunction(ready, null, { timeout: 60000 }); const ms = Date.now() - t0;
    const st = p.resp.map(r => `${r.status}${r.req ? '(' + r.req + ')' : ''} len=${r.h['content-length']}`).slice(0, 5).join(', ');
    check(`E5 [${LABEL}]: PDF 66 MB lewat Laravel: halaman 1 tampil`, true, `${ms} ms; ${p.resp.length} permintaan: ${st}`);
    await ctx.close(); }
  console.table(out); await b.close();
})();
