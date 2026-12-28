const { chromium, devices } = require('playwright');
const BASE = 'http://127.0.0.1:8099';
const THUMB = '/tmp/claude-0/-home-user-new-lms-trilogikaedutama/e82507c1-f33e-5c0b-a46f-6ca13f18b047/scratchpad/ci/wt-rel/storage/app/public/demo/tot.jpg';
const VIDEO_HTML = `<html><body style="margin:0;background:#0f172a;display:flex;align-items:center;justify-content:center;height:100vh;font-family:sans-serif">
<div style="position:absolute;inset:0;background:linear-gradient(135deg,#1e3a8a,#0f172a)"></div>
<div style="position:relative;text-align:center;color:#fff"><div style="width:84px;height:60px;border-radius:14px;background:#ef4444;margin:0 auto 14px;display:flex;align-items:center;justify-content:center"><div style="width:0;height:0;border-left:24px solid #fff;border-top:14px solid transparent;border-bottom:14px solid transparent;margin-left:6px"></div></div><div style="font-size:15px;opacity:.85">Video materi</div></div></body></html>`;
async function newPage(browser, opts = {}) {
  const ctx = await browser.newContext(opts.device ? { ...devices[opts.device] } : { viewport: opts.viewport || { width: 1280, height: 800 }, deviceScaleFactor: opts.dsf || 1, locale: 'id-ID' });
  await ctx.route(/^(?!http:\/\/127\.0\.0\.1).*/, r => r.abort());
  await ctx.route(/youtube(-nocookie)?\.com|ytimg\.com|googlevideo/, r => {
    const t = r.request().resourceType();
    if (t === 'document') return r.fulfill({ status: 200, contentType: 'text/html', body: VIDEO_HTML });
    if (t === 'image') return r.fulfill({ status: 200, contentType: 'image/jpeg', body: require('fs').readFileSync(THUMB) });
    return r.fulfill({ status: 204, body: '' });
  });
  const page = await ctx.newPage();
  return { ctx, page };
}
async function login(page, email) {
  await page.goto(BASE + '/login');
  await page.fill('input[type=email], input[name=email]', email);
  await page.fill('input[type=password]', 'Panduan123!');
  await Promise.all([page.waitForLoadState('networkidle'), page.click('button[type=submit]')]);
}
async function shot(page, file, opts = {}) {
  await page.waitForTimeout(opts.wait || 600);
  await page.screenshot({ path: file, fullPage: !!opts.full, type: file.endsWith('.png') ? 'png' : 'jpeg', ...(file.endsWith('.png') ? {} : { quality: 82 }), ...(opts.clip ? { clip: opts.clip } : {}) });
}
module.exports = { chromium, BASE, newPage, login, shot };
