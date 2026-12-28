const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch();
  for (const k of ['1-panduan-peserta', '2-panduan-instruktur', '3-panduan-admin', '4-panduan-superadmin']) {
    const p = await b.newPage();
    await p.goto('file://' + __dirname + '/' + k + '.html', { waitUntil: 'networkidle' });
    await p.pdf({ path: __dirname + '/pdf/' + k + '.pdf', format: 'A4', printBackground: true, displayHeaderFooter: true,
      headerTemplate: '<div></div>',
      footerTemplate: '<div style="font-family:Inter,sans-serif;font-size:8px;color:#9ca3af;width:100%;padding:0 15mm;display:flex;justify-content:space-between"><span>LMS Trilogika Edutama · ' + k.replace(/^\d-panduan-/, 'Panduan ') + '</span><span><span class="pageNumber"></span> / <span class="totalPages"></span></span></div>',
      margin: { top: '16mm', bottom: '18mm', left: '15mm', right: '15mm' } });
    await p.close();
  }
  await b.close();
})();
