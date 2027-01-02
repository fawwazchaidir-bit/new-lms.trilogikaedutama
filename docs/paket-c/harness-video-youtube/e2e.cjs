// Uji end-to-end C7 di aplikasi sungguhan (DB uji lms_c7). YouTube TIDAK dihubungi: iframe_api dan iframe disubstitusi.
// Stub meniru kontrak IFrame API yang dipakai aplikasi: YT.Player(el, {events}), YT.PlayerState.ENDED, onError(data),
// serta callback global window.onYouTubeIframeAPIReady. Jalankan: node e2e.cjs  (BASE default http://127.0.0.1:8002)
const { chromium } = require('playwright');
const BASE = process.env.BASE || 'http://127.0.0.1:8002';
const { execFileSync } = require('child_process');
// Tiap skenario mulai dari progres kosong (tombol "Tandai Selesai" hanya muncul bila lesson belum selesai).
const resetProgress = () => execFileSync('mysql', ['-ulms', '-plms', '-h127.0.0.1', 'lms_c7', '-e', 'DELETE FROM lesson_progress']);
const out = [];
const check = (n, ok, d = '') => out.push({ test: n, ok: ok ? 'LULUS' : 'GAGAL', detail: String(d).slice(0, 220) });

// Skrip pengganti https://www.youtube.com/iframe_api. `delay` meniru jaringan lambat.
const stubApi = (delay = 0) => `
(function () {
  window.__yt = { instances: [], destroyed: 0 };
  function Player(el, opts) { this.el = el; this.events = (opts && opts.events) || {}; window.__yt.instances.push(this); }
  Player.prototype.destroy = function () { window.__yt.destroyed++; };
  setTimeout(function () {
    window.YT = window.YT || {};
    window.YT.Player = Player;
    window.YT.PlayerState = { ENDED: 0, PLAYING: 1, PAUSED: 2 };
    if (typeof window.onYouTubeIframeAPIReady === 'function') window.onYouTubeIframeAPIReady();
  }, ${delay});
})();`;

async function newPage(b, { api = 'ok', delay = 0, preYT = false } = {}) {
  resetProgress();
  const ctx = await b.newContext({ viewport: { width: 1300, height: 900 } });
  const p = await ctx.newPage();
  p.errs = []; p.warns = []; p.reqs = [];
  p.on('pageerror', (e) => p.errs.push(String(e)));
  p.on('console', (m) => { if (m.type() === 'error') p.errs.push(m.text()); if (m.type() === 'warning') p.warns.push(m.text()); });
  p.on('request', (r) => p.reqs.push(r.url()));
  await p.route('**/fonts.bunny.net/**', (r) => r.abort());
  await p.route('**/www.youtube.com/iframe_api', (r) =>
    api === 'blocked' ? r.abort() : r.fulfill({ contentType: 'application/javascript', body: stubApi(delay) }));
  await p.route('**/www.youtube-nocookie.com/embed/**', (r) =>
    r.fulfill({ contentType: 'text/html', body: '<!doctype html><title>stub</title><body style="background:#123">stub</body>' }));
  // YT sudah ada tetapi YT.Player belum siap (kondisi yang membuat kode lama melempar error).
  if (preYT) await p.addInitScript(() => { window.YT = { loaded: 0 }; });
  await p.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
  await p.fill('input[name=email]', 'siswa@example.test'); await p.fill('input[name=password]', 'password123');
  await Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded' }), p.click('button[type=submit]')]);
  return { ctx, p };
}
const open = (p, slug, lesson) => p.goto(`${BASE}/courses/${slug}/learn/${lesson}`, { waitUntil: 'load' });
const btnText = (p) => p.locator('button[wire\\:click^="toggleComplete"]').innerText();
const btnDisabled = (p) => p.locator('button[wire\\:click^="toggleComplete"]').isDisabled();
const emit = (p, fn) => p.evaluate(fn);

(async () => {
  const b = await chromium.launch();

  // ---- E1: alur normal (loader lambat 600 ms) ----
  { const { ctx, p } = await newPage(b, { delay: 600 });
    await open(p, 'kursus-yt', 'video-yt');
    const src = await p.getAttribute('#youtube-player', 'src');
    const u = new URL(src);
    check('E1a iframe memakai youtube-nocookie + enablejsapi', u.host === 'www.youtube-nocookie.com' && u.pathname === '/embed/dQw4w9WgXcQ' && u.searchParams.get('enablejsapi') === '1', src);
    check('E1b origin = host yang dibuka siswa (bukan APP_URL)', u.searchParams.get('origin') === BASE, `origin=${u.searchParams.get('origin')} BASE=${BASE}`);
    check('E1c URL mentah/parameter pelacak tidak bocor ke halaman', !(await p.content()).includes('si=abcDEF123') && !(await p.content()).includes('youtu.be/'));
    check('E1d atribut keamanan iframe', (await p.getAttribute('#youtube-player', 'referrerpolicy')) === 'strict-origin-when-cross-origin' && (await p.getAttribute('#youtube-player', 'sandbox')) === null);
    check('E1e tombol terkunci sebelum video selesai', (await btnDisabled(p)) && (await btnText(p)).includes('Tonton sampai Selesai'));
    await p.waitForFunction(() => window.__yt && window.__yt.instances.length === 1, null, { timeout: 5000 });
    check('E1f tepat satu YT.Player, terpasang pada iframe halaman', await p.evaluate(() => window.__yt.instances.length === 1 && window.__yt.instances[0].el === document.getElementById('youtube-player')));
    await p.evaluate(() => document.getElementById('youtube-player').setAttribute('data-marker', 'asli'));
    await p.evaluate(() => { const i = window.__yt.instances[0]; i.events.onStateChange({ data: 2 }); });
    check('E1g PAUSED tidak membuka tombol', await btnDisabled(p));
    await p.evaluate(() => { const i = window.__yt.instances[0]; i.events.onStateChange({ data: 0 }); });
    await p.waitForFunction(() => document.querySelector('button[wire\\:click^="toggleComplete"]').innerText.includes('Tandai Selesai'), null, { timeout: 3000 });
    check('E1h ENDED membuka tombol "Tandai Selesai"', !(await btnDisabled(p)));
    await p.locator('button[wire\\:click^="toggleComplete"]').click();
    await p.waitForFunction(() => document.querySelector('button[wire\\:click^="toggleComplete"]').innerText.trim() === 'Selesai', null, { timeout: 8000 });
    check('E1i Livewire me-render ulang: iframe asli bertahan & pemutar tidak dihancurkan', await p.evaluate(() => document.getElementById('youtube-player')?.getAttribute('data-marker') === 'asli' && window.__yt.destroyed === 0));
    const embeds = p.reqs.filter((u) => u.includes('youtube.com/embed'));
    check('E1j tidak ada permintaan ke www.youtube.com/embed (hanya nocookie)', embeds.length === 0, JSON.stringify(embeds));
    check('E1k tanpa error konsol/pageerror', p.errs.filter((e) => !e.startsWith('Failed to load resource')).length === 0, JSON.stringify(p.errs));
    await p.screenshot({ path: 'c7-e1.png' });
    await ctx.close(); }

  // ---- E2: window.YT sudah ada tetapi YT.Player belum siap (bug kode lama) ----
  { const { ctx, p } = await newPage(b, { delay: 900, preYT: true });
    await open(p, 'kursus-yt', 'video-yt');
    await p.waitForFunction(() => window.__yt && window.__yt.instances.length === 1, null, { timeout: 8000 });
    check('E2 YT ada tapi YT.Player belum siap: tidak ada error, pemutar dibuat setelah siap', p.errs.filter((e) => !e.startsWith('Failed to load resource')).length === 0, JSON.stringify(p.errs));
    await emit(p, () => window.__yt.instances[0].events.onStateChange({ data: 0 }));
    await p.waitForFunction(() => document.querySelector('button[wire\\:click^="toggleComplete"]').innerText.includes('Tandai Selesai'), null, { timeout: 3000 });
    check('E2b ENDED tetap membuka tombol', !(await btnDisabled(p)));
    await ctx.close(); }

  // ---- E3: kode error YouTube -> pesan Indonesia di atas pemutar + console.warn ----
  { const expected = {
      100: 'Video tidak ditemukan atau berstatus Pribadi',
      101: 'Pemilik video menonaktifkan penyematan',
      150: 'Pemilik video menonaktifkan penyematan',
      153: 'memverifikasi sumber halaman',
      5: 'Video sedang bermasalah. Hubungi admin.',
    };
    for (const [code, text] of Object.entries(expected)) {
      const { ctx, p } = await newPage(b);
      await open(p, 'kursus-yt', 'video-yt');
      await p.waitForFunction(() => window.__yt && window.__yt.instances.length === 1, null, { timeout: 5000 });
      check(`E3 kode ${code}: overlay tersembunyi sebelum error`, !(await p.locator('[role=alert]').isVisible()));
      await p.evaluate((c) => window.__yt.instances[0].events.onError({ data: Number(c) }), code);
      await p.waitForSelector('[role=alert]', { state: 'visible', timeout: 3000 });
      const msg = await p.locator('[role=alert]').innerText();
      check(`E3 kode ${code}: pesan Indonesia tampil`, msg.includes(text), msg);
      check(`E3 kode ${code}: dicatat ke console.warn`, p.warns.some((w) => w.includes('YouTube error code') && w.includes(String(code))), JSON.stringify(p.warns));
      if (code === '153') await p.screenshot({ path: 'c7-error-153.png' });
      await ctx.close();
    } }

  // ---- E4: iframe_api diblokir (pemblokir iklan / jaringan) ----
  { const { ctx, p } = await newPage(b, { api: 'blocked' });
    await open(p, 'kursus-yt', 'video-yt');
    await p.waitForTimeout(1500);
    const real = p.errs.filter((e) => !e.startsWith('Failed to load resource'));
    check('E4 API diblokir: tanpa pageerror, tombol tetap terkunci, sebab tercatat', real.length === 0 && (await btnDisabled(p)) && p.warns.some((w) => w.includes('[lesson-video]')), JSON.stringify({ real, warns: p.warns }));
    await ctx.close(); }

  // ---- E5: data lama non-YouTube -> placeholder, tanpa iframe, tanpa memuat API ----
  { const { ctx, p } = await newPage(b);
    await open(p, 'kursus-legacy', 'video-legacy');
    const html = await p.content();
    check('E5a placeholder tampil', (await p.locator('text=Video belum dapat ditampilkan. Silakan hubungi instruktur.').count()) === 1);
    check('E5b tanpa <iframe>, URL lama tidak muncul', !html.includes('<iframe') && !html.includes('vimeo.com'));
    check('E5c tombol langsung aktif (tidak ada yang dipantau)', !(await btnDisabled(p)));
    check('E5d tidak memuat iframe_api maupun lesson-video.js', !p.reqs.some((u) => u.includes('iframe_api') || u.includes('lesson-video')), JSON.stringify(p.reqs.filter((u) => u.includes('youtube') || u.includes('lesson-video'))));
    await p.screenshot({ path: 'c7-placeholder.png' });
    await ctx.close(); }

  // ---- E6: video unggahan (MP4) tidak berubah ----
  { const { ctx, p } = await newPage(b);
    await open(p, 'kursus-mp4', 'video-mp4');
    check('E6 MP4: tag <video>, tanpa iframe, tombol aktif, tanpa iframe_api', (await p.locator('video').count()) === 1 && (await p.locator('iframe').count()) === 0 && !(await btnDisabled(p)) && !p.reqs.some((u) => u.includes('iframe_api')));
    await ctx.close(); }

  console.table(out);
  await b.close();
  process.exit(out.some((r) => r.ok === 'GAGAL') ? 1 : 0);
})();
