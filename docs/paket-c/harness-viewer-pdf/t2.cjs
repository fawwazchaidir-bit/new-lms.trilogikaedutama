const { chromium } = require('playwright');
const ready = () => { const r = document.querySelector('[x-data]'); const d = window.Alpine && r && r._x_dataStack && r._x_dataStack[0]; return d && d.loading === false && document.querySelector('#pdf-canvas').width > 300; };
const state = () => { const r = document.querySelector('[x-data]'); const d = r._x_dataStack[0]; const c = document.querySelector('#pdf-canvas'); const k = document.querySelector('[x-ref="container"]'); return { page: d.currentPage, zoom: d.zoom, loading: d.loading, error: d.error, bitmapW: c.width, cssW: c.clientWidth, containerW: k.clientWidth, dpr: devicePixelRatio, label: document.querySelector('[x-text*="%"]').textContent }; };
const results = [];
const check = (name, ok, detail = '') => { results.push({ test: name, ok: ok ? 'LULUS' : 'GAGAL', detail }); };
async function open(b, { dpr = 2, w = 1300, h = 900, pdf = '/sample.pdf' } = {}) {
  const ctx = await b.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: dpr });
  const p = await ctx.newPage(); p.errs = []; p.dialogs = 0;
  p.on('console', m => { if (m.type() === 'error') p.errs.push(m.text()); }); p.on('pageerror', e => p.errs.push(String(e))); p.on('dialog', d => { p.dialogs++; d.dismiss(); });
  await p.addInitScript(() => { window.__renders = 0; const o = HTMLCanvasElement.prototype.getContext; HTMLCanvasElement.prototype.getContext = function (...a) { if (this.id === 'pdf-canvas') window.__renders++; return o.apply(this, a); }; });
  await p.goto(`http://127.0.0.1:8765/new.html?pdf=${pdf}`);
  return { ctx, p };
}
(async () => {
  const b = await chromium.launch();

  // T2: klik zoom cepat
  { const { ctx, p } = await open(b); await p.waitForFunction(ready);
    await p.evaluate(() => { const zi = document.querySelector('button[title="Perbesar"]'), zo = document.querySelector('button[title="Perkecil"]'); for (let i = 0; i < 5; i++) zi.click(); for (let i = 0; i < 6; i++) zo.click(); for (let i = 0; i < 6; i++) zi.click(); });
    await p.waitForFunction(ready, null, { timeout: 15000 }); await p.waitForTimeout(500);
    const s = await p.evaluate(state);
    const expectCss = (s.containerW - 32) * s.zoom;
    check('T2 klik zoom cepat: tanpa error konsol', p.errs.length === 0, p.errs.join(' | '));
    check('T2 zoom akhir 300% & ukuran sesuai', s.label === '300%' && Math.abs(s.cssW - expectCss) <= 2, JSON.stringify(s));
    check('T2 tombol zoom-in nonaktif di 300%', await p.evaluate(() => document.querySelector('button[title="Perbesar"]').disabled));
    for (let i = 0; i < 5; i++) await p.click('button[title="Perkecil"]'); await p.waitForTimeout(600);
    const s2 = await p.evaluate(state);
    check('T2 zoom-out ke 75% & tombol nonaktif', s2.label === '75%' && await p.evaluate(() => document.querySelector('button[title="Perkecil"]').disabled), s2.label);
    await ctx.close(); }

  // T3: pindah halaman cepat pada 60 halaman
  { const { ctx, p } = await open(b, { pdf: '/multi.pdf' }); await p.waitForFunction(ready);
    const heap0 = await p.evaluate(() => performance.memory?.usedJSHeapSize || 0);
    await p.evaluate(() => { const n = [...document.querySelectorAll('button')].find(x => x.textContent.includes('Berikutnya')); for (let i = 0; i < 30; i++) n.click(); });
    await p.waitForFunction(ready, null, { timeout: 20000 }); await p.waitForTimeout(500);
    const s = await p.evaluate(state);
    check('T3 klik Berikutnya 30x cepat: halaman akhir 31, tanpa error', s.page === 31 && p.errs.length === 0, `page=${s.page} errs=${p.errs.join('|')}`);
    for (let i = 0; i < 59; i++) { await p.evaluate(() => [...document.querySelectorAll('button')].find(x => x.textContent.includes('Berikutnya')).click()); if (i % 10 === 0) await p.waitForTimeout(50); }
    await p.waitForFunction(ready, null, { timeout: 30000 }); await p.waitForTimeout(500);
    const s3 = await p.evaluate(state); const heap1 = await p.evaluate(() => performance.memory?.usedJSHeapSize || 0);
    check('T3 sampai halaman 60 (tombol Berikutnya nonaktif)', s3.page === 60, `page=${s3.page}`);
    check('T3 heap JS wajar setelah 60 halaman', heap1 < 200 * 1024 * 1024, `${(heap0 / 1048576).toFixed(0)} MB -> ${(heap1 / 1048576).toFixed(0)} MB`);
    await ctx.close(); }

  // T4: ubah ukuran / rotasi (DPR 3, ponsel)
  { const { ctx, p } = await open(b, { dpr: 3, w: 1300, h: 900 }); await p.waitForFunction(ready);
    for (const [w, h, name] of [[700, 900, 'tablet'], [390, 800, 'ponsel potret'], [800, 390, 'ponsel lanskap'], [1300, 900, 'laptop']]) {
      await p.setViewportSize({ width: w, height: h }); await p.waitForTimeout(900);
      const s = await p.evaluate(state);
      const wantCss = Math.max(s.containerW - 32, 200);
      const wantOut = Math.min(s.dpr, 3), gotOut = s.bitmapW / s.cssW;
      check(`T4 ${name} (${w}x${h}): pas lebar & bitmap ~ CSS x DPR`, Math.abs(s.cssW - wantCss) <= 2 && gotOut >= wantOut * 0.9 && gotOut <= wantOut * 1.02, `css=${s.cssW}/${wantCss} bitmap=${s.bitmapW} (${gotOut.toFixed(2)}x dari target ${wantOut}x)`);
    }
    const r0 = await p.evaluate(() => window.__renders); await p.waitForTimeout(1500); const r1 = await p.evaluate(() => window.__renders);
    check('T4 tidak ada loop render saat lebar stabil', r0 === r1 && r0 >= 5, `render total ${r0} -> ${r1} (>=5 membuktikan penghitung aktif)`);
    check('T4 tanpa error konsol', p.errs.length === 0, p.errs.join('|'));
    await ctx.close(); }

  // T5: galat muat -> pesan inline, bukan alert()
  { const { ctx, p } = await open(b, { pdf: '/tidak-ada.pdf' });
    await p.waitForFunction(() => { const d = document.querySelector('[x-data]')._x_dataStack?.[0]; return d && d.error; }, null, { timeout: 15000 }); await p.waitForTimeout(300);
    const txt = await p.evaluate(() => [...document.querySelectorAll('[role=alert]')].map(e => e.offsetParent !== null ? e.textContent.trim() : '').join(''));
    const loadingVisible = await p.evaluate(() => [...document.querySelectorAll('[x-show]')].some(e => e.textContent.includes('Memuat PDF') && e.offsetParent !== null));
    check('T5 galat: pesan Indonesia inline, tanpa alert, spinner hilang', txt.includes('Dokumen tidak dapat dimuat') && p.dialogs === 0 && !loadingVisible, `pesan="${txt}" dialogs=${p.dialogs} spinner=${loadingVisible}`);
    await ctx.close(); }

  // T6: listener keydown sekali + dilepas saat dihancurkan
  { const { ctx, p } = await open(b); await p.waitForFunction(ready);
    const kd = await p.evaluate(() => ({ ...window.__kd }));
    const prevented = await p.evaluate(() => { const e = new KeyboardEvent('keydown', { key: 's', ctrlKey: true, cancelable: true, bubbles: true }); document.dispatchEvent(e); return e.defaultPrevented; });
    const other = await p.evaluate(() => { const e = new KeyboardEvent('keydown', { key: 'a', ctrlKey: false, cancelable: true, bubbles: true }); document.dispatchEvent(e); return e.defaultPrevented; });
    check('T6 keydown didaftarkan tepat sekali', kd.add === 1, JSON.stringify(kd));
    check('T6 Ctrl+S diblok, tombol lain tidak', prevented && !other, `ctrl+s=${prevented} a=${other}`);
    await p.evaluate(() => document.querySelector('[x-data]').remove()); await p.waitForTimeout(300);
    const kd2 = await p.evaluate(() => ({ ...window.__kd }));
    check('T6 listener dilepas saat komponen dihancurkan (destroy)', kd2.remove === 1, JSON.stringify(kd2));
    check('T6 tanpa error konsol saat dihancurkan', p.errs.length === 0, p.errs.join('|'));
    await ctx.close(); }

  // T7: Range request pada PDF besar (server uji mendukung Range)
  for (const f of ['/big.pdf', '/big-lin.pdf']) {
    await fetch('http://127.0.0.1:8765/__reset');
    const { ctx, p } = await open(b, { pdf: f }); const t0 = Date.now(); await p.waitForFunction(ready, null, { timeout: 30000 }); const ms = Date.now() - t0;
    const log = await (await fetch('http://127.0.0.1:8765/__log')).json();
    const ranged = log.filter(l => l.range).length;
    check(`T7 ${f}: halaman 1 tampil, tanpa error`, p.errs.length === 0, `${ms} ms; ${log.length} permintaan (${ranged} ber-Range): ${log.slice(0, 4).map(l => l.range || 'penuh').join(', ')}`);
    await ctx.close();
  }

  console.table(results); await b.close();
  if (results.some(r => r.ok === 'GAGAL')) process.exitCode = 1;
})();
