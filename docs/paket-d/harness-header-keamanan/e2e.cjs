// Uji D6 di aplikasi sungguhan (DB uji lokal, BUKAN produksi). Tidak ada internet: YouTube dan Midtrans DIGANTI stub.
// Yang dibuktikan: header di respons nyata (halaman, Livewire, PDF), Referer ke embed = origin saja,
// tidak ada pelanggaran Permissions-Policy / pemblokiran frame di konsol, skrip + iframe pihak ketiga
// (stub Snap) tetap berjalan di halaman bayar. Yang TIDAK dibuktikan: perilaku YouTube/Midtrans sungguhan.
const { chromium } = require('playwright');
const BASE = process.env.BASE || 'http://127.0.0.1:8121';
const ORIGIN = new URL(BASE).origin;
const out = [];
const check = (n, ok, d = '') => out.push({ test: n, ok: ok ? 'LULUS' : 'GAGAL', detail: String(d).slice(0, 260) });
const WANT = {
  'referrer-policy': 'strict-origin-when-cross-origin',
  'x-content-type-options': 'nosniff',
  'x-frame-options': 'SAMEORIGIN',
  'permissions-policy': 'camera=(), microphone=(), geolocation=()',
};
const hasAll = (h) => Object.entries(WANT).every(([k, v]) => h[k] === v);
const missing = (h) => Object.entries(WANT).filter(([k, v]) => h[k] !== v).map(([k]) => `${k}=${h[k]}`).join(', ');

(async () => {
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1300, height: 900 } });
  const p = await ctx.newPage();
  const resp = []; const reqs = []; const consoleMsgs = []; const pageErrs = [];
  p.on('response', async (r) => { if (r.url().startsWith(ORIGIN)) resp.push({ url: r.url().replace(ORIGIN, ''), status: r.status(), h: await r.allHeaders().catch(() => ({})) }); });
  p.on('request', async (r) => reqs.push({ url: r.url(), ref: r.headers()['referer'], type: r.resourceType() }));
  p.on('console', (m) => consoleMsgs.push(`${m.type()}: ${m.text()}`));
  p.on('pageerror', (e) => pageErrs.push(String(e)));
  await p.route('**/fonts.bunny.net/**', (r) => r.abort());

  // ---- Stub YouTube (iframe_api dan embed) ----
  await p.route('**/www.youtube.com/iframe_api', (r) => r.fulfill({ contentType: 'application/javascript', body: `
    (function(){ window.__yt={instances:[]}; function Player(el,o){this.el=el;this.events=(o&&o.events)||{};window.__yt.instances.push(this);} Player.prototype.destroy=function(){};
    setTimeout(function(){ window.YT=window.YT||{}; window.YT.Player=Player; window.YT.PlayerState={ENDED:0,PLAYING:1,PAUSED:2}; if(typeof window.onYouTubeIframeAPIReady==='function') window.onYouTubeIframeAPIReady(); },50); })();` }));
  await p.route('**/www.youtube-nocookie.com/embed/**', (r) => r.fulfill({ contentType: 'text/html', body: '<!doctype html><title>stub</title><body>stub youtube embed</body>' }));

  // ---- Stub Midtrans Snap (skrip + iframe popup di domain lain) ----
  await p.route(/app(\.sandbox)?\.midtrans\.com\/snap\/snap\.js/, (r) => r.fulfill({ contentType: 'application/javascript', body: `
    window.snap = { pay: function (token, cb) {
      window.__snapToken = token;
      var f = document.createElement('iframe'); f.id = 'snap-stub-frame';
      f.src = 'https://app.sandbox.midtrans.com/snap/v4/redirection/' + token;
      f.style.cssText = 'position:fixed;inset:5% 20%;width:60%;height:90%;z-index:99999;background:#fff';
      document.body.appendChild(f);
    } };` }));
  await p.route('**/app.sandbox.midtrans.com/snap/v4/redirection/**', (r) => r.fulfill({ contentType: 'text/html', body: '<!doctype html><title>stub snap</title><body>stub midtrans snap popup</body>' }));
  await p.route('**/app.midtrans.com/snap/v4/redirection/**', (r) => r.fulfill({ contentType: 'text/html', body: '<!doctype html><title>stub snap</title><body>stub midtrans snap popup</body>' }));

  // ---- 1. Halaman publik ----
  for (const u of ['/', '/login', '/certificate/validate']) {
    const r = await p.goto(BASE + u, { waitUntil: 'domcontentloaded' });
    const h = await r.allHeaders();
    check(`1 ${u}: empat header ada dan bernilai benar`, hasAll(h), missing(h));
  }
  // URL yang tidak cocok rute, /up, dan 419 CSRF (POST tanpa token) juga wajib membawa header; api/* tidak.
  { const r = await p.goto(BASE + '/tidak-ada-halaman-ini', { waitUntil: 'domcontentloaded' }); const h = await r.allHeaders();
    check('1b 404 untuk URL tak dikenal membawa empat header', r.status() === 404 && hasAll(h), `status=${r.status()} ${missing(h)}`); }
  { const r = await ctx.request.get(BASE + '/up');
    check('1c /up membawa empat header', r.status() === 200 && hasAll(r.headers()), `status=${r.status()} ${missing(r.headers())}`); }
  { const r = await ctx.request.post(BASE + '/login', { form: { email: 'a@contoh.test', password: 'x' }, maxRedirects: 0 });
    check('1d POST /login tanpa token CSRF (419) membawa empat header', r.status() === 419 && hasAll(r.headers()), `status=${r.status()} ${missing(r.headers())}`); }
  { const r = await ctx.request.get(BASE + '/api/v1/courses', { headers: { Accept: 'application/json' } });
    const any = Object.keys(WANT).some((k) => r.headers()[k] !== undefined);
    check('1e api/* TIDAK mendapat header web (keputusan D6)', !any, `status=${r.status()}`); }

  // ---- 2. Login siswa ----
  await p.goto(BASE + '/login', { waitUntil: 'domcontentloaded' });
  await p.fill('input[name=email]', 'siswa@example.test'); await p.fill('input[name=password]', 'password123');
  const [loginNav] = await Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded' }), p.click('button[type=submit]')]);
  const postLogin = resp.find((x) => x.url === '/login' && x.status >= 300 && x.status < 400);
  check('2 POST /login (redirect 302) membawa header', !!postLogin && hasAll(postLogin.h), postLogin ? missing(postLogin.h) : 'tidak ada respons redirect terekam');

  // ---- 3. Halaman kelas dengan YouTube: pemutar terpasang, Referer ke embed = origin saja ----
  const mark = reqs.length;
  const cls = await p.goto(`${BASE}/courses/kursus-yt/learn/video-yt`, { waitUntil: 'load' });
  check('3a halaman kelas YouTube membawa empat header', hasAll(await cls.allHeaders()), missing(await cls.allHeaders()));
  const src = await p.getAttribute('#youtube-player', 'src');
  const u = new URL(src);
  check('3b iframe youtube-nocookie terpasang, origin = host yang dibuka', u.host === 'www.youtube-nocookie.com' && u.searchParams.get('origin') === ORIGIN, src);
  await p.waitForFunction(() => window.__yt && window.__yt.instances.length === 1, null, { timeout: 5000 });
  check('3c YT.Player dibuat pada iframe halaman (IFrame API tetap bekerja)', await p.evaluate(() => window.__yt.instances[0].el === document.getElementById('youtube-player')));
  const embedReq = reqs.slice(mark).find((r) => r.url.includes('youtube-nocookie.com/embed/'));
  check('3d Referer ke embed = origin saja (tanpa path/query), bukan kosong', !!embedReq && embedReq.ref === ORIGIN + '/', JSON.stringify(embedReq && embedReq.ref));
  const frame = p.frames().find((f) => f.url().includes('youtube-nocookie.com/embed/'));
  check('3e iframe dimuat (tidak diblokir X-Frame-Options/Permissions-Policy)', !!frame && (await frame.locator('body').innerText()).includes('stub youtube embed'));
  await p.evaluate(() => window.__yt.instances[0].events.onStateChange({ data: 0 }));
  await p.waitForFunction(() => document.querySelector('button[wire\\:click^="toggleComplete"]').innerText.includes('Tandai Selesai'), null, { timeout: 3000 });

  // ---- 4. Respons Livewire (/livewire/update) setelah Tandai Selesai ----
  const lwMark = resp.length;
  await p.locator('button[wire\\:click^="toggleComplete"]').click();
  await p.waitForFunction(() => document.querySelector('button[wire\\:click^="toggleComplete"]').innerText.trim() === 'Selesai', null, { timeout: 8000 });
  const lw = resp.slice(lwMark).find((x) => x.url.startsWith('/livewire/update'));
  check('4 /livewire/update (POST nyata) membawa empat header', !!lw && hasAll(lw.h), lw ? `status=${lw.status} ${missing(lw.h)}` : 'tidak ada');
  const lwJs = resp.find((x) => x.url.startsWith('/livewire/livewire') || x.url.includes('livewire.js'));
  check('4b /livewire/livewire.js (aset JS) membawa empat header', !!lwJs && hasAll(lwJs.h), lwJs ? `status=${lwJs.status} ${missing(lwJs.h)}` : 'tidak diminta (aset di-inject/bundel)');

  // ---- 5. PDF materi lewat halaman kelas (viewer pdf.js mengambil /lesson-document) ----
  const pdfMark = resp.length;
  const pdfPage = await p.goto(`${BASE}/courses/kursus-pdf/learn/materi-pdf`, { waitUntil: 'load' });
  await p.waitForTimeout(2500);
  check('5a halaman kelas PDF membawa empat header', hasAll(await pdfPage.allHeaders()), missing(await pdfPage.allHeaders()));
  const pdfResp = resp.slice(pdfMark).find((x) => x.url.startsWith('/lesson-document/'));
  check('5b /lesson-document (PDF): empat header, nosniff tidak ganda, content-type pdf', !!pdfResp && hasAll(pdfResp.h) && pdfResp.h['content-type'] === 'application/pdf' && !String(pdfResp.h['x-content-type-options']).includes(','), pdfResp ? `${pdfResp.status} ${pdfResp.h['x-content-type-options']} ${pdfResp.h['content-type']}` : 'tidak ada permintaan');
  // Respons mentah lewat konteks permintaan (tanpa viewer) untuk memastikan header ganda tidak muncul di kabel.
  const raw = await ctx.request.get(`${BASE}/lesson-document/${pdfResp ? pdfResp.url.split('/')[2].split('?')[0] : 1}`);
  const rawH = raw.headersArray().filter((x) => x.name.toLowerCase() === 'x-content-type-options');
  check('5c di kabel: tepat satu baris X-Content-Type-Options', rawH.length === 1, JSON.stringify(rawH));
  const cert = await ctx.request.get(`${BASE}/certificate/11111111-2222-4333-8444-555555555555/pdf`);
  check('5d endpoint PDF sertifikat membawa empat header', hasAll(cert.headers()), `status=${cert.status()} ${missing(cert.headers())}`);

  // ---- 6. Midtrans Snap (STUB): skrip dan iframe pihak ketiga tidak terganggu ----
  const payMark = consoleMsgs.length;
  const pay = await p.goto(`${BASE}/payment/TRX-D6-0001`, { waitUntil: 'load' });
  check('6a halaman bayar membawa empat header', hasAll(await pay.allHeaders()), missing(await pay.allHeaders()));
  const snapScript = reqs.find((r) => /midtrans\.com\/snap\/snap\.js/.test(r.url));
  check('6b skrip snap.js diminta ke domain Midtrans (bukan diblokir halaman)', !!snapScript, snapScript && snapScript.url);
  await p.waitForFunction(() => typeof window.snap !== 'undefined', null, { timeout: 5000 });
  const snapMark = reqs.length;
  await p.click('#pay-button');
  await p.waitForSelector('#snap-stub-frame', { timeout: 5000 });
  await p.waitForTimeout(800);
  const snapReq = reqs.slice(snapMark).find((r) => r.url.includes('/snap/v4/redirection/'));
  const sframe = p.frames().find((f) => f.url().includes('/snap/v4/redirection/'));
  check('6c snap.pay(token) dipanggil dengan token transaksi', (await p.evaluate(() => window.__snapToken)) === 'stub-token-d6');
  check('6d iframe domain Midtrans (stub) termuat di dalam halaman LMS', !!sframe && (await sframe.locator('body').innerText()).includes('stub midtrans snap popup'), sframe ? sframe.url() : 'frame tidak ada');
  check('6e Referer ke popup Midtrans = origin saja', !!snapReq && snapReq.ref === ORIGIN + '/', JSON.stringify(snapReq && snapReq.ref));

  // ---- 7. Konsol: tidak ada pelanggaran kebijakan akibat header ----
  const bad = consoleMsgs.filter((m) => /permissions[- ]policy|refused to (display|frame)|x-frame-options|violat|blocked by/i.test(m));
  check('7 konsol: tanpa pelanggaran Permissions-Policy / frame diblokir / X-Frame-Options', bad.length === 0, JSON.stringify(bad));
  check('7b pageerror JS: tidak ada (selain pdf.js pada PDF contoh yang bukan PDF utuh)', pageErrs.filter((e) => !/pdf/i.test(e)).length === 0, JSON.stringify(pageErrs));

  console.table(out);
  console.log('DEBUG console (non-error disaring):', JSON.stringify(consoleMsgs.filter((m) => /^(error|warning)/.test(m)).slice(0, 12)));
  await b.close();
  process.exit(out.some((r) => r.ok === 'GAGAL') ? 1 : 0);
})();
