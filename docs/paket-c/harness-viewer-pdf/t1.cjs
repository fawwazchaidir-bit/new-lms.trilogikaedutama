const { chromium } = require('playwright');
const ready = () => { const r = document.querySelector('[x-data]'); const d = window.Alpine && r && r._x_dataStack && r._x_dataStack[0]; return d && d.loading === false && document.querySelector('#pdf-canvas').width > 300; };
(async () => {
  const b = await chromium.launch();
  const rows = [];
  for (const dpr of [1, 2, 3]) {
    for (const ver of ['old', 'new']) {
      const ctx = await b.newContext({ viewport: { width: 1300, height: 900 }, deviceScaleFactor: dpr });
      const p = await ctx.newPage(); const errs = [];
      p.on('console', m => { if (m.type() === 'error') errs.push(m.text()); }); p.on('pageerror', e => errs.push(String(e)));
      await p.goto(`http://127.0.0.1:8765/${ver}.html?pdf=/sample.pdf`);
      await p.waitForFunction(ready, null, { timeout: 15000 });
      if (ver === 'old') { // 4x zoom-in agar ukuran CSS mendekati "pas lebar" versi baru
        for (let i = 0; i < 4; i++) { await p.click('button[title="Perbesar"]'); await p.waitForTimeout(400); }
      }
      await p.waitForTimeout(500);
      const m = await p.evaluate(() => { const c = document.querySelector('#pdf-canvas'); return { bitmapW: c.width, bitmapH: c.height, cssW: c.clientWidth, cssH: c.clientHeight, dpr: devicePixelRatio, label: document.querySelector('[x-text*="%"]')?.textContent }; });
      await p.evaluate(() => { const c = document.querySelector('#pdf-canvas'); const k = document.querySelector('[x-ref="container"]'); k.scrollTop = c.offsetTop + 0.5285 * c.clientHeight - 150; k.scrollLeft = 0; });
      await p.waitForTimeout(200);
      const box = await p.locator('#pdf-canvas').boundingBox();
      // potong area catatan kaki 7pt (x=50pt, y=445pt dari atas pada halaman 595x842pt)
      const clip = { x: box.x + (50 / 595) * box.width - 8, y: Math.max(0, box.y + (445 / 842) * box.height - 14), width: 360, height: 40 };
      await p.screenshot({ path: `shot-${ver}-dpr${dpr}.png`, clip });
      rows.push({ ver, dpr, ...m, bitmapPerDevicePx: +(m.bitmapW / (m.cssW * dpr)).toFixed(2), errs: errs.length });
      await ctx.close();
    }
  }
  console.table(rows); await b.close();
})();
