#!/usr/bin/env node
// Harness Chromium L-16a: kerangka kelas, menu materi, bar navigasi, layar miring, putar layar, dan perbandingan desktop.
// HANYA untuk server lokal dengan database uji (lihat README.md). Tidak ada kata sandi di berkas ini: SANDI_UJI dari lingkungan.
//
//   SANDI_UJI=... node docs/paket-e/harness-l16a/e2e.cjs http://127.0.0.1:8000 [opsi]
//
// Opsi:
//   --suite kerangka,bar,menu,miring,putar,tes,tes-miring,tes-desktop,visibilitas,aman,kunci,desktop   (bawaan: semuanya; desktop membandingkan hanya bila --banding)
//   --urls <berkas>        daftar alamat dari seed-l16a.php (bawaan: <dir sementara>/l16a-urls.json)
//   --out <dir>            tempat tangkapan layar dan hasil.json (bawaan: <dir sementara>/l16a-bukti); bukti repo: docs/paket-e/bukti-l16a
//   --app <dir>            direktori aplikasi, untuk mengatur ulang peserta yang diubah pengujian (butuh lingkungan DB yang sama dengan server)
//   --banding <URL>        server pembanding (kode SEBELUM perubahan) untuk suite desktop: selisih piksel dan rect harus 0
//   --izinkan k1,k2        kunci halaman yang boleh berbeda pada suite desktop (perubahan yang disengaja)
//   --sizes a,b            batasi ukuran (kunci di lib.cjs)
//   --halaman k1,k2        batasi halaman pada suite desktop
//   --kunci post,pre,kuis  target suite kunci (bawaan: ketiganya)
//   --detik 65             lama layar "terkunci" pada suite kunci (bawaan 65 detik NYATA)
//   --shots                simpan tangkapan layar untuk semua halaman (bawaan: hanya beberapa yang ditandai)
//   --verbose              cetak juga pemeriksaan yang LULUS (bawaan: hanya yang gagal dan ringkasan per suite)
//
// Kode keluar 1 bila ada pemeriksaan yang GAGAL. Setiap pemeriksaan mencetak angka yang diukur, bukan hanya lulus/gagal.
'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const L = require('./lib.cjs');

// ----------------------------------------------------------------------------------------------------------------------------
// Probe di dalam halaman (hanya MEMBACA tata letak; gulir memakai behavior "instant" karena app.css memasang scroll-behavior: smooth)
// ----------------------------------------------------------------------------------------------------------------------------
const PROBE = `(() => {
  const r1 = (n) => Math.round(n * 10) / 10;
  const R = (e) => { const b = e.getBoundingClientRect(); return { x: r1(b.left), y: r1(b.top), w: r1(b.width), h: r1(b.height), b: r1(b.bottom), r: r1(b.right) }; };
  const cs = (e) => getComputedStyle(e);
  const W = () => document.documentElement.clientWidth;
  const H = () => window.innerHeight;
  const root = () => document.scrollingElement || document.documentElement;
  const desc = (e) => (e.tagName || '?').toLowerCase() + (e.id ? '#' + e.id : '') + '.' + String(e.className || '').trim().split(/\\s+/).slice(0, 3).join('.');
  const teks = (e) => (e.innerText || e.textContent || '').replace(/\\s+/g, ' ').trim();
  const terlihat = (e) => { const b = e.getBoundingClientRect(), s = cs(e); return b.width > 0 && b.height > 0 && s.visibility !== 'hidden' && s.display !== 'none'; };
  const gulir = (y) => window.scrollTo({ top: y, left: 0, behavior: 'instant' });
  const bisaGulirDokumen = () => {
    const h = cs(document.documentElement).overflowY, b = cs(document.body).overflowY;
    return !/(hidden|clip)/.test(h) && !/(hidden|clip)/.test(b) && root().scrollHeight > H() + 1;
  };
  const P = { R, W, H };

  P.gulir = (y) => { gulir(y === 'akhir' ? root().scrollHeight : y); return root().scrollTop; };
  P.scrollY = () => root().scrollTop;

  // Kerangka: tinggi dokumen, overflow html/body, area gulir vertikal, leluhur tombol selesai yang ber-overflow, header.
  P.kerangka = () => {
    const tombol = document.querySelector('button[wire\\\\:click^="toggleComplete"]');
    const leluhur = [];
    for (let p = tombol && tombol.parentElement; p; p = p.parentElement) {
      const s = cs(p);
      if (/(hidden|auto|scroll|clip)/.test(s.overflowX + ' ' + s.overflowY)) leluhur.push(desc(p));
    }
    const kotak = [];
    for (const e of document.querySelectorAll('body *')) {
      if (e.closest('aside') || e.tagName === 'TEXTAREA' || e.tagName === 'SELECT') continue;
      const s = cs(e);
      if (!/(auto|scroll)/.test(s.overflowY) || e.scrollHeight <= e.clientHeight + 1) continue;
      const b = e.getBoundingClientRect();
      if (b.width < 100 || b.height < 40 || !terlihat(e) || b.bottom <= 0 || b.top >= H()) continue;
      kotak.push({ el: desc(e), w: r1(b.width), h: r1(b.height), scrollH: e.scrollHeight });
    }
    const hdr = document.querySelector('header');
    const meta = document.querySelector('meta[name=viewport]');
    return {
      W: W(), H: H(), docW: root().scrollWidth, docH: root().scrollHeight,
      htmlOv: cs(document.documentElement).overflowY, bodyOv: cs(document.body).overflowY,
      dokumenBisaDigulir: bisaGulirDokumen(), kotakBersarang: kotak,
      areaGulir: (bisaGulirDokumen() ? 1 : 0) + kotak.length,
      leluhurOverflow: leluhur, adaTombolSelesai: !!tombol,
      header: hdr ? { pos: cs(hdr).position, ...R(hdr) } : null,
      meta: meta ? meta.content : null,
    };
  };

  P.headerSetelahGulir = (y) => { gulir(y); const h = document.querySelector('header'); return { scrollY: root().scrollTop, ...R(h), pos: cs(h).position }; };

  P.targetSentuh = () => {
    const ambil = (e) => (e && terlihat(e)) ? { w: R(e).w, h: R(e).h } : null;
    return {
      kembali: ambil(document.querySelector('header a[aria-label="Kembali ke dasbor"]')),
      materi: ambil(document.querySelector('#tombol-materi')),
      akun: ambil(document.querySelector('header button[aria-haspopup]:not(#tombol-materi)')),
    };
  };

  P.video = () => {
    const kotak = document.querySelector('.kelas-video');
    if (!kotak) return null;
    const b = R(kotak);
    const iframe = kotak.querySelector('iframe#youtube-player');
    const vid = kotak.querySelector('video');
    return {
      ...b, ratio: r1(b.w / b.h), maxH: cs(kotak).maxHeight, margin: cs(kotak).marginLeft + '/' + cs(kotak).marginRight,
      iframe: !!iframe, allowFullscreen: iframe ? iframe.hasAttribute('allowfullscreen') : null, mp4: !!vid,
      terlihatPersen: Math.round(Math.max(0, Math.min(b.b, H()) - Math.max(b.y, 0)) / b.h * 100),
    };
  };
  P.gulirKeVideo = () => {
    const kotak = document.querySelector('.kelas-video');
    if (!kotak) return null;
    const hdr = document.querySelector('header');
    const atas = (hdr && cs(hdr).position === 'sticky') ? hdr.getBoundingClientRect().bottom : 0;
    gulir(root().scrollTop + kotak.getBoundingClientRect().top - atas);
    return P.video();
  };

  // Bar navigasi pelajaran: satu bar, tiga kontrol (elemen yang sama dengan desktop), menempel di dasar.
  P.bar = () => {
    const bar = document.querySelector('[data-bar-pelajaran]');
    const tombolSelesai = [...document.querySelectorAll('button[wire\\\\:click^="toggleComplete"]')];
    const hitung = (re, sel) => [...document.querySelectorAll(sel)].filter((e) => re.test(teks(e)) && !e.closest('aside')).length;
    const out = {
      adaBar: !!bar,
      jumlah: {
        selesai: tombolSelesai.length,
        sebelumnya: hitung(/Materi Sebelumnya/, 'a,button'),
        berikutnya: hitung(/Materi Berikutnya/, 'a,button'),
      },
    };
    if (!bar) return out;
    const b = R(bar);
    const kontrol = [...bar.querySelectorAll('a,button')].filter(terlihat).map((e) => ({ nama: teks(e) || e.getAttribute('aria-label') || '', ...R(e), tag: e.tagName.toLowerCase() }));
    const sebelum = bar.previousElementSibling;
    out.bar = { pos: cs(bar).position, ...b, pbBawah: cs(bar).paddingBottom };
    out.kontrol = kontrol;
    out.minTinggiKontrol = kontrol.length ? Math.min(...kontrol.map((k) => k.h)) : 0;
    out.kontenSebelumnya = sebelum ? R(sebelum) : null;
    return out;
  };

  // Menu materi
  P.menu = () => {
    const aside = document.querySelector('#menu-materi');
    const tm = document.querySelector('#tombol-materi');
    const daftar = aside && aside.querySelector('[x-ref="daftarMateri"]');
    const aktif = aside && aside.querySelector('[aria-current="page"]');
    const a = document.activeElement;
    // Peran dialog dipasang pada <div> di dalam <aside> (role="dialog" tidak diizinkan pada <aside>); <aside> sendiri tanpa role.
    const dlg = aside && aside.firstElementChild;
    const o = {
      panel: aside ? { ...R(aside), pos: cs(aside).position, inert: aside.inert, asideRole: aside.getAttribute('role'), role: dlg.getAttribute('role'), modal: dlg.getAttribute('aria-modal'), label: dlg.getAttribute('aria-label') } : null,
      htmlOverflow: document.documentElement.style.overflow || cs(document.documentElement).overflowY,
      tombol: tm ? { terlihat: terlihat(tm), expanded: tm.getAttribute('aria-expanded'), ...R(tm) } : null,
      fokus: a ? { desc: desc(a), dalamPanel: !!a.closest('#menu-materi'), label: a.getAttribute('aria-label'), adalahTombolMateri: a.id === 'tombol-materi' } : null,
      scrollY: root().scrollTop,
      jumlahAktif: aside ? aside.querySelectorAll('[aria-current="page"]').length : 0,
    };
    if (daftar && aktif) {
      const d = R(daftar), ak = R(aktif);
      o.aktif = { selisihDariTengah: r1((ak.y + ak.h / 2) - (d.y + d.h / 2)), terlihat: ak.y >= d.y - 1 && ak.b <= d.b + 1, scrollTop: daftar.scrollTop, bisaGulir: daftar.scrollHeight > daftar.clientHeight + 1, teks: teks(aktif).slice(0, 50) };
    }
    const x = aside && aside.querySelector('button[aria-label="Tutup menu materi"]');
    if (x) o.tombolX = { ...R(x), type: x.type };
    return o;
  };
  P.teksPanel = () => { const a = document.querySelector('#menu-materi'); return a ? (a.textContent || '').replace(/\\s+/g, ' ').trim() : ''; };

  // Jumlah kemunculan teks tertentu pada <body> (mis. memastikan "Menu Materi" tidak ada).
  P.ada = (re) => new RegExp(re).test(document.body.innerText);

  // Putar layar: tandai simpul, pantau mutasi anak pembungkus video.
  P.tandai = () => {
    const kotak = document.querySelector('.kelas-video');
    window.__tanda = { kotak, iframe: kotak && kotak.querySelector('iframe'), video: kotak && kotak.querySelector('video'), mutasi: 0 };
    window.__pengamat = new MutationObserver((m) => { window.__tanda.mutasi += m.length; });
    window.__pengamat.observe(kotak, { childList: true, subtree: true });
    return { iframe: !!window.__tanda.iframe, video: !!window.__tanda.video };
  };
  P.periksaTanda = () => {
    const kotak = document.querySelector('.kelas-video');
    const t = window.__tanda;
    return { kotakSama: kotak === t.kotak, iframeSama: !t.iframe || kotak.querySelector('iframe') === t.iframe, videoSama: !t.video || kotak.querySelector('video') === t.video, mutasi: t.mutasi };
  };

  // Rect elemen kunci untuk perbandingan desktop sebelum/sesudah.
  P.rectKunci = () => {
    const per = (sel) => { const e = document.querySelector(sel); return e && terlihat(e) ? R(e) : null; };
    const dariTeks = (re) => { const e = [...document.querySelectorAll('a,button')].filter(terlihat).find((x) => re.test(teks(x)) && !x.closest('aside')); return e ? R(e) : null; };
    return {
      header: per('header'), aside: per('aside'), main: per('main'),
      video: per('.aspect-video'), iframe: per('iframe#youtube-player'), prose: per('article.prose'), pdf: per('[x-data="pdfViewer()"]'),
      sebelumnya: dariTeks(/Materi Sebelumnya/), selesai: dariTeks(/Tandai Selesai|Tonton sampai Selesai|Selesai/), berikutnya: dariTeks(/Materi Berikutnya|Lanjut ke Post-Test/),
      opsi1: per('[wire\\\\:click^="selectOption"]'),
      doc: { w: root().scrollWidth, h: root().scrollHeight },
    };
  };

  // ---- Tes (3.5): pemutar Pre-Test/Post-Test dan kuis ----
  const SEL_KIRIM = 'button[wire\\\\:click^="submitPostTest"], button[wire\\\\:click^="submitPreTest"]';
  const SEL_OPSI = 'button[wire\\\\:click^="selectOption"]';
  const SEL_WAKTU = '[wire\\\\:poll\\\\.30s]';
  const wr = (e) => (e && terlihat(e)) ? { pos: cs(e).position, ...R(e) } : null;

  // Ukuran tes berjalan. ruangBaca = atas(bar kirim) - bawah(bar waktu), bermakna bila kedua bar sedang menempel (gulir ke tengah daftar).
  P.tes = () => {
    const kirim = document.querySelector(SEL_KIRIM);
    const barKirim = kirim && kirim.closest('.kelas-bar-bawah');
    const waktu = document.querySelector(SEL_WAKTU);
    const opsi = [...document.querySelectorAll(SEL_OPSI)];
    const o1 = opsi[0];
    const bulat = document.querySelector('.opsi-bulat');
    const nomor = document.querySelector('span.rounded-full.bg-indigo-500.text-white');
    const daftar = document.querySelector('[wire\\\\:key="soal-aktif"]');
    const kartu1 = daftar && daftar.firstElementChild;
    const hdr = document.querySelector('header');
    const bk = wr(barKirim), bw = wr(waktu);
    return {
      W: W(), H: H(), docH: root().scrollHeight, scrollY: root().scrollTop,
      header: wr(hdr), barWaktu: bw, barKirim: bk, kartu1: kartu1 ? R(kartu1) : null,
      ruangBaca: bk && bw ? r1(bk.y - bw.b) : (bk ? r1(bk.y - (hdr && cs(hdr).position === 'sticky' ? R(hdr).b : 0)) : null),
      adaBarWaktu: !!waktu,
      teksBarWaktu: waktu ? teks(waktu) : null,
      jumlahOpsi: opsi.length,
      opsi1: o1 ? { ...R(o1), fontSize: cs(o1).fontSize, minH: cs(o1).minHeight } : null,
      tinggiOpsiMin: opsi.length ? Math.min(...opsi.map((o) => R(o).h)) : null,
      bulat: bulat ? { w: R(bulat).w, h: R(bulat).h } : null,
      nomor: nomor ? { w: R(nomor).w, h: R(nomor).h } : null,
      teksKirim: barKirim ? teks(barKirim) : null,
      konfirmasi: kirim ? kirim.getAttribute('wire:confirm') : null,
      galatKirim: (() => { const e = document.querySelector('[data-galat-kirim]'); return e && terlihat(e) ? { teks: teks(e), ...R(e) } : null; })(),
      terjawabDiBar: (() => { const e = document.querySelector('[data-terjawab]'); return e && terlihat(e) ? teks(e) : null; })(),
      dipilihServer: document.querySelectorAll(SEL_OPSI.replace(']', '][aria-pressed="true"]')).length,
      mulai: (() => { const e = document.querySelector('[x-data*="mulai:"]'); try { return e ? window.Alpine.$data(e).mulai : null; } catch (x) { return null; } })(),
    };
  };
  // Gulir sampai pilihan ke-n berada di tinggi tertentu layar (pecahan dari tinggi), lalu kembalikan pusatnya dan elemen yang benar-benar tersentuh di sana.
  P.siapkanSentuh = (sel, n, pecahan) => {
    const e = document.querySelectorAll(sel)[n];
    if (!e) return null;
    const b = e.getBoundingClientRect();
    gulir(root().scrollTop + b.top + b.height / 2 - H() * pecahan);
    const c = e.getBoundingClientRect();
    const cx = c.left + c.width / 2, cy = c.top + c.height / 2;
    const atas = document.elementFromPoint(cx, cy);
    return { cx: r1(cx), cy: r1(cy), tepat: !!atas && (atas === e || e.contains(atas)), penutup: atas && atas !== e && !e.contains(atas) ? desc(atas) : null };
  };
  // Keadaan visual satu pilihan (warna latar yang dihitung, kelas, aria-pressed): dipakai uji "terpilih seketika".
  P.keadaanOpsi = (sel, n) => {
    const e = document.querySelectorAll(sel)[n];
    const bl = e && e.querySelector('.opsi-bulat');
    return e ? { bg: cs(e).backgroundColor, bulatBg: bl ? cs(bl).backgroundColor : null, kelasOpsi: /opsi-dipilih/.test(e.className) ? 'dipilih' : (/opsi-lain/.test(e.className) ? 'lain' : ''), pressed: e.getAttribute('aria-pressed') } : null;
  };
  // Pantau satu pilihan (indeks n): catat (waktu, warna latar yang dihitung, aria-pressed) pada tiap perubahan atribut kelas/aria-pressed,
  // dan waktu sentuhan terakhir (pointerdown). Dipakai untuk mengukur "terpilih seketika" dan mendeteksi kedipan.
  P.pantauOpsi = (sel, n) => {
    const e = document.querySelectorAll(sel)[n];
    if (!window.__pantau) {
      window.__pantau = { tSentuh: null, per: {} };
      document.addEventListener('pointerdown', () => { window.__pantau.tSentuh = performance.now(); }, { capture: true });
    }
    const catatan = (window.__pantau.per[n] = []);
    new MutationObserver(() => { catatan.push({ t: r1(performance.now()), bg: cs(e).backgroundColor, pressed: e.getAttribute('aria-pressed') }); }).observe(e, { attributes: true, attributeFilter: ['class', 'aria-pressed'] });
    return true;
  };
  P.hasilPantau = (n) => ({ tSentuh: window.__pantau.tSentuh, catatan: window.__pantau.per[n] || [] });
  // Indeks pilihan pertama pada soal pertama yang BELUM terjawab (-1 bila semua terjawab).
  P.indeksOpsiSoalKosong = () => {
    const daftar = document.querySelector('[wire\\\\:key="soal-aktif"]');
    const semua = [...document.querySelectorAll(SEL_OPSI)];
    if (!daftar) return -1;
    for (const k of daftar.children) {
      const o = [...k.querySelectorAll(SEL_OPSI)];
      if (o.length && !o.some((b) => b.getAttribute('aria-pressed') === 'true')) return semua.indexOf(o[0]);
    }
    return -1;
  };
  // Indeks pilihan pertama tiap kartu soal (untuk menjawab satu pilihan per soal).
  P.indeksOpsiPertama = () => {
    const daftar = document.querySelector('[wire\\\\:key="soal-aktif"]');
    const semua = [...document.querySelectorAll(SEL_OPSI)];
    return daftar ? [...daftar.children].map((k) => semua.indexOf(k.querySelector(SEL_OPSI))).filter((i) => i >= 0) : [];
  };

  // Kuis aktif: elemen pewaktu (satu elemen, dua tampilan) dan semua elemen fixed yang terlihat.
  P.kuis = () => {
    const t = document.querySelector('[data-timer-kuis]');
    const tetap = [...document.querySelectorAll('body *')].filter((e) => cs(e).position === 'fixed' && terlihat(e)).map((e) => ({ el: desc(e), ...R(e) }));
    const akun = document.querySelector('header button[aria-haspopup]:not(#tombol-materi)');
    const bt = t && terlihat(t) ? { pos: cs(t).position, ...R(t), teks: teks(t) } : null;
    const jdl = [...document.querySelectorAll('h2')].map((e) => e.parentElement && teks(e.parentElement)).find((x) => /pertanyaan/.test(x || ''));
    const body = document.body.innerText;
    return {
      timer: bt, fixedTerlihat: tetap, menutupiAkun: !!(akun && bt && bt.pos === 'fixed' && !(bt.x > R(akun).r || bt.b < R(akun).y || bt.r < R(akun).x || bt.y > R(akun).b)),
      judulJumlah: jdl ? (/(\\d+)\\s+pertanyaan/.exec(jdl) || [])[1] || null : null,
      nolPertanyaan: /(^|\\D)0 pertanyaan/.test(body),
      layarAwalJumlah: (() => { const m = /📋\\s*(\\d+)\\s+pertanyaan/.exec(body); return m ? m[1] : null; })(),
      docH: root().scrollHeight, W: W(), H: H(),
    };
  };
  // Grid perbandingan hasil (Post-Test): jumlah kolom yang dihitung.
  P.gridHasil = () => {
    const h = [...document.querySelectorAll('h4')].find((e) => /Perbandingan Hasil Belajar/.test(teks(e)));
    const g = h && h.parentElement.querySelector('.grid');
    if (!g) return null;
    // meluber = lebar isi (angka besar) lebih lebar dari area isi kotak (lebar kotak - padding kiri/kanan)
    const meluber = [...g.children].flatMap((c) => { const pd = parseFloat(cs(c).paddingLeft) + parseFloat(cs(c).paddingRight); return [...c.querySelectorAll('p')].filter((p) => p.scrollWidth > c.clientWidth - pd + 0.5).map((p) => teks(p).slice(0, 12) + ':' + p.scrollWidth + '>' + r1(c.clientWidth - pd)); });
    return { kolom: cs(g).gridTemplateColumns.split(' ').length, anak: [...g.children].map((c) => r1(R(c).w)), meluber, W: W(), docW: root().scrollWidth };
  };

  // ---- Tindak lanjut tinjauan dan audit mutasi (L-16a) ----
  // Target sentuh semua kontrol yang terlihat di panel menu (aturan: aksi utama >= 44 px).
  P.targetPanel = () => {
    const a = document.querySelector('#menu-materi');
    const semua = [...a.querySelectorAll('a, button')].filter(terlihat).map((e) => ({ t: (e.getAttribute('aria-label') || teks(e)).slice(0, 24), w: r1(R(e).w), h: r1(R(e).h) }));
    return { n: semua.length, kecil: semua.filter((x) => x.h < 44 || x.w < 44) };
  };
  // Wilayah gulir ke samping pada materi teks (S8): dapat difokus papan ketik dan berlabel di HP, tanpa perhentian Tab baru di desktop.
  P.wilayahTeks = () => {
    const art = document.querySelector('article.prose');
    const w = art && art.parentElement && art.parentElement.parentElement;
    if (!w) return null;
    return { overflowX: cs(w).overflowX, tabindex: w.getAttribute('tabindex'), role: w.getAttribute('role'), label: w.getAttribute('aria-label'), sw: w.scrollWidth, cw: w.clientWidth };
  };
  // Kuis berjalan: lebar dokumen terhadap lebar layar NOMINAL (innerWidth ikut melebar bila ada luber) dan geometri tombol navigasi.
  P.kuisNav = () => {
    const tb = (re) => [...document.querySelectorAll('button')].find((b) => re.test(b.textContent) && terlihat(b));
    const rc = (b) => (b ? R(b) : null);
    return { docW: root().scrollWidth, W: W(), sebelumnya: rc(tb(/Sebelumnya/)), selanjutnya: rc(tb(/Selanjutnya/)), kirim: rc(tb(/Submit Quiz/)) };
  };
  // Kotak nomor kuis yang aktif terhadap header dan bar waktu yang menempel (tidak boleh tertutup setelah pindah soal).
  P.nomorKuis = () => {
    const a = document.querySelector('.active-nav-item');
    const t = document.querySelector('[data-timer-kuis]');
    const h = document.querySelector('header');
    const atas = Math.max(h && cs(h).position === 'sticky' ? R(h).b : 0, t && terlihat(t) && cs(t).position === 'sticky' ? R(t).b : 0);
    return a ? { ...R(a), atas, scrollY: root().scrollTop } : null;
  };
  // Pilihan yang sedang fokus: tertutup bila beririsan dengan RECT NYATA header, bar waktu, atau bar kirim yang sticky (bar waktu yang belum
  // menempel berada di aliran dokumen dan tidak menutupi pilihan di bawahnya). Bar kirim bisa memuat pesan galat penolakan (109 px, bukan 81 px).
  P.fokusOpsi = () => {
    const a = document.activeElement;
    if (!a || !a.matches(SEL_OPSI)) return null;
    const b = R(a);
    const oleh = [['header', document.querySelector('header')], ['barWaktu', document.querySelector(SEL_WAKTU)], ['barKirim', document.querySelector('.kelas-bar-bawah')]]
      .filter(([, e]) => e && terlihat(e) && cs(e).position === 'sticky')
      .map(([n, e]) => [n, R(e)])
      .filter(([, r]) => b.y < r.b - 0.5 && b.b > r.y + 0.5)
      .map(([n]) => n);
    return { y: b.y, b: b.b, tertutup: oleh.length > 0, oleh };
  };
  // M15: pilihan SATU baris (teks pendek) tetap >= 48 px (semua pilihan fixture berteks panjang sehingga min-h tidak teruji).
  P.opsiPendek = () => {
    const b = document.querySelector(SEL_OPSI);
    [...b.childNodes].forEach((n) => { if (n.nodeType === 3 && n.textContent.trim()) n.textContent = ' Ya '; });
    return { h: R(b).h, minH: cs(b).minHeight };
  };
  // M12: teks soal berisi token panjang tanpa spasi (URL, kode): nomor soal dan bulatan tidak boleh menyusut.
  P.nomorPanjang = () => {
    const kartu = document.querySelector('[wire\\\\:key="soal-aktif"]').firstElementChild;
    kartu.querySelector('p').textContent = 'https://contoh.example/' + 'a'.repeat(120);
    const n = kartu.querySelector('span.rounded-full.bg-indigo-500');
    return { w: R(n).w, h: R(n).h };
  };
  // M36: pantau SEMUA mutasi (anak dan atribut) pada pembungkus video; simpul iframe dan pembungkusnya harus tetap yang sama.
  P.pantauVideo = () => {
    const k = document.querySelector('.kelas-video');
    window.__pv = { k, f: k.querySelector('iframe'), m: 0 };
    new MutationObserver((m) => { window.__pv.m += m.length; }).observe(k, { childList: true, subtree: true, attributes: true });
    return !!window.__pv.f;
  };
  P.hasilPantauVideo = () => { const k = document.querySelector('.kelas-video'); return { kotakSama: k === window.__pv.k, iframeSama: k.querySelector('iframe') === window.__pv.f, mutasi: window.__pv.m }; };
  // M09: padding yang memakai env(safe-area-inset-*) (nilai nyata bila Chromium memberi inset lewat CDP).
  P.padding = (sel) => { const e = document.querySelector(sel); if (!e) return null; const c = cs(e); return { atas: parseFloat(c.paddingTop), kanan: parseFloat(c.paddingRight), bawah: parseFloat(c.paddingBottom), kiri: parseFloat(c.paddingLeft) }; };

  window.__l16 = P;
})();`;

// ----------------------------------------------------------------------------------------------------------------------------
// Kerangka pelaporan
// ----------------------------------------------------------------------------------------------------------------------------
class Laporan {
  constructor(cerewet) { this.hasil = []; this.cerewet = cerewet; }
  cek(suite, nama, lulus, detail = '') {
    this.hasil.push({ suite, nama, lulus: !!lulus, detail });
    if (!lulus || this.cerewet) console.log(`${lulus ? 'LULUS' : 'GAGAL'}  [${suite}] ${nama}${detail ? '  ::  ' + detail : ''}`);
    return !!lulus;
  }
  get gagal() { return this.hasil.filter((h) => !h.lulus); }
}

async function ctxDenganProbe(browser, base, ukuran, email, ekstra = {}) {
  const ctx = await L.konteksPengguna(browser, base, ukuran, email, ekstra);
  await ctx.addInitScript({ content: PROBE });
  return ctx;
}

async function buka(env, ukuran, kunci) {
  const def = env.halaman[kunci];
  if (!def) throw new Error(`halaman tak dikenal: ${kunci}`);
  const ctx = await ctxDenganProbe(env.browser, env.base, ukuran, def.siapa);
  const page = await ctx.newPage();
  const galat = [];
  page.on('pageerror', (e) => galat.push(String(e.message).slice(0, 160)));
  page.on('console', (m) => { if (m.type() === 'error') galat.push(`console: ${m.text().slice(0, 160)}`); });
  await page.goto(env.base + def.path, { waitUntil: 'load', timeout: 30000 });
  if (page.url().includes('/login') && def.siapa) {
    try { fs.unlinkSync(L.berkasSesi(env.base, def.siapa)); } catch (e) { /* abaikan */ }
    throw new Error(`Sesi ${def.siapa} tidak berlaku (dialihkan ke /login). Sesi tersimpan sudah dihapus; ulangi perintahnya.`);
  }
  await L.tunggu(page);
  return { ctx, page, galat, def };
}

const P = (page, fn, ...arg) => page.evaluate(([f, a]) => window.__l16[f](...a), [fn, arg]);

async function foto(env, page, nama) {
  fs.mkdirSync(env.out, { recursive: true });
  const f = path.join(env.out, `${nama}.png`);
  await page.screenshot({ path: f }).catch(() => {});
  return f;
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: kerangka (3.1)
// ----------------------------------------------------------------------------------------------------------------------------
const HALAMAN_KERANGKA = ['video_yt_terkunci', 'video_yt_selesai', 'video_mp4', 'teks_tabel', 'teks_panjang', 'pdf', 'tugas', 'kuis_tanpa_batas', 'judul_panjang', 'bonus', 'admin_preview'];

async function suiteKerangka(env, lap) {
  for (const uk of env.ukuranHp) {
    const u = L.ukuran(uk);
    if (u.w > u.h) continue; // layar miring: suite miring
    for (const kunci of HALAMAN_KERANGKA) {
      const { ctx, page, galat } = await buka(env, uk, kunci);
      const k = await P(page, 'kerangka');
      const id = `${uk} ${kunci}`;
      lap.cek('kerangka', `${id}: hanya satu area gulir vertikal (dokumen), tanpa kotak gulir dalam kartu`, k.areaGulir <= 1 && k.kotakBersarang.length === 0, `areaGulir=${k.areaGulir} kotakBersarang=${JSON.stringify(k.kotakBersarang)}`);
      lap.cek('kerangka', `${id}: html dan body overflow visible di HP`, k.htmlOv === 'visible' && k.bodyOv === 'visible', `html=${k.htmlOv} body=${k.bodyOv}`);
      lap.cek('kerangka', `${id}: tidak ada leluhur tombol selesai yang overflow hidden/auto`, !k.adaTombolSelesai || k.leluhurOverflow.length === 0, `leluhur=${JSON.stringify(k.leluhurOverflow)}`);
      lap.cek('kerangka', `${id}: dokumen tidak melebihi lebar layar`, k.docW <= k.W, `docW=${k.docW} W=${k.W}`);
      lap.cek('kerangka', `${id}: header satu baris 52 px sticky`, k.header && k.header.pos === 'sticky' && Math.abs(k.header.h - 52) <= 1, `pos=${k.header && k.header.pos} h=${k.header && k.header.h}`);
      lap.cek('kerangka', `${id}: viewport-fit=cover tanpa user-scalable/maximum-scale`, /viewport-fit=cover/.test(k.meta) && !/user-scalable|maximum-scale/.test(k.meta), k.meta);
      const t = await P(page, 'targetSentuh');
      lap.cek('kerangka', `${id}: kembali, Materi, akun >= 44 px`, [t.kembali, t.materi, t.akun].every((x) => x && x.w >= 44 && x.h >= 44), JSON.stringify(t));
      lap.cek('kerangka', `${id}: baris "Menu Materi" terpisah sudah hilang`, !(await P(page, 'ada', 'Menu Materi')));
      if (k.docH > k.H + 100) {
        const g = await P(page, 'headerSetelahGulir', Math.floor((k.docH - k.H) / 2));
        lap.cek('kerangka', `${id}: header tetap menempel di y=0 setelah halaman digulir ke tengah (sticky hidup)`, g.scrollY > 0 && g.pos === 'sticky' && Math.abs(g.y) <= 0.5, `scrollY=${g.scrollY} atasHeader=${g.y}`);
      }
      const v = await P(page, 'video');
      if (v) lap.cek('kerangka', `${id}: video selebar layar, tepi ke tepi`, Math.abs(v.w - k.W) <= 1 && Math.abs(v.x) <= 0.5, `x=${v.x} w=${v.w} W=${k.W}`);
      if (kunci === 'judul_panjang') lap.cek('kerangka', `${id}: judul sangat panjang tetap satu baris di header (52 px)`, k.header.h <= 53);
      if (kunci === 'teks_tabel' || kunci === 'teks_panjang') {
        const w = await P(page, 'wilayahTeks');
        lap.cek('kerangka', `${id}: wilayah gulir ke samping materi teks dapat difokus papan ketik dan berlabel (tabindex=0, role=region)`, w && w.overflowX === 'auto' && w.tabindex === '0' && w.role === 'region' && /dapat digulir/.test(w.label || ''), JSON.stringify(w));
      }
      const g = L.galatBaru(galat);
      lap.cek('kerangka', `${id}: tanpa galat JS baru`, g.length === 0, g.join(' | '));
      if (env.shots || (uk === '360x640' && ['video_yt_terkunci', 'teks_tabel', 'judul_panjang'].includes(kunci))) await foto(env, page, `kerangka-${kunci}-${uk}`);
      await ctx.close();
    }
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: bar navigasi (3.3)
// ----------------------------------------------------------------------------------------------------------------------------
const HALAMAN_BAR = [
  ['video_yt_terkunci', { selesai: 1, sebelumnya: 0, berikutnya: 1 }],
  ['video_mp4', { selesai: 1, sebelumnya: 1, berikutnya: 1 }],
  ['teks_panjang', { selesai: 1, sebelumnya: 1, berikutnya: 1 }],
  ['pdf', { selesai: 1, sebelumnya: 1, berikutnya: 1 }],
  ['tugas', { selesai: 0, sebelumnya: 1, berikutnya: 1 }],
  ['kuis_tanpa_batas', { selesai: 0, sebelumnya: 1, berikutnya: 1 }],
  ['judul_panjang', { selesai: 1, sebelumnya: 1, berikutnya: 0 }],
];

async function suiteBar(env, lap) {
  for (const uk of env.ukuranHp) {
    const u = L.ukuran(uk);
    if (u.w > u.h) continue;
    for (const [kunci, jumlah] of HALAMAN_BAR) {
      const { ctx, page } = await buka(env, uk, kunci);
      const id = `${uk} ${kunci}`;
      const b0 = await P(page, 'bar');
      lap.cek('bar', `${id}: Tandai Selesai, Sebelumnya, Berikutnya masing-masing tepat satu elemen (tanpa salinan kedua)`,
        b0.jumlah.selesai === jumlah.selesai && b0.jumlah.sebelumnya === jumlah.sebelumnya && b0.jumlah.berikutnya === jumlah.berikutnya, JSON.stringify(b0.jumlah));
      const k = await P(page, 'kerangka');
      const posisi = [['awal', 0], ['tengah', Math.max(0, Math.floor((k.docH - k.H) / 2))], ['akhir', 'akhir']];
      for (const [nama, y] of posisi) {
        await P(page, 'gulir', y);
        await page.waitForTimeout(80);
        const b = await P(page, 'bar');
        lap.cek('bar', `${id}: bar menempel di dasar layar (${nama})`, b.adaBar && b.bar.pos === 'sticky' && Math.abs(b.bar.b - k.H) <= 1, `bawah=${b.bar && b.bar.b} H=${k.H} pos=${b.bar && b.bar.pos}`);
        if (nama === 'awal') {
          lap.cek('bar', `${id}: semua kontrol tinggi >= 48 px`, b.minTinggiKontrol >= 48, `min=${b.minTinggiKontrol} kontrol=${b.kontrol.map((c) => c.nama.slice(0, 14) + ':' + c.h).join(', ')}`);
          // Urutan DOM: Tandai Selesai lebih dulu, lalu Sebelumnya/Berikutnya; urutan TAMPIL diatur CSS (order), jadi dinilai dari posisi x.
          const xDari = (re) => { const c = b.kontrol.find((k) => re.test(k.nama)); return c ? c.x : null; };
          const xp = xDari(/Materi Sebelumnya/), xs = xDari(/Tandai Selesai|Tonton sampai Selesai|Selesai|Quiz|Tugas/), xn = xDari(/Materi Berikutnya|Lanjut ke Post-Test|Post-Test/);
          const ada = [xp, xs, xn].filter((v) => v !== null);
          lap.cek('bar', `${id}: urutan tampil kiri ke kanan: Sebelumnya, Tandai Selesai, Berikutnya`, ada.length >= 2 && ada.every((v, i) => i === 0 || v > ada[i - 1]), `x(sebelumnya,selesai,berikutnya)=${xp},${xs},${xn}`);
          lap.cek('bar', `${id}: bar memakai padding bawah safe-area (struktur; nilai env() tidak terukur di Chromium)`, /safe-area|px/.test(b.bar.pbBawah), b.bar.pbBawah);
        }
        if (nama === 'akhir' && b.kontenSebelumnya) {
          lap.cek('bar', `${id}: isi terakhir tidak tertutup bar di akhir gulir`, b.kontenSebelumnya.b <= b.bar.y + 0.5, `bawahIsi=${b.kontenSebelumnya.b} atasBar=${b.bar.y}`);
        }
      }
      await ctx.close();
    }
  }

  // Bar tidak ada di halaman tes dan tugas akhir (tes punya bar sendiri).
  for (const kunci of ['pretest_awal', 'posttest_awal', 'tugas_akhir']) {
    const { ctx, page } = await buka(env, '360x640', kunci);
    const b = await P(page, 'bar');
    lap.cek('bar', `360x640 ${kunci}: tidak ada bar navigasi pelajaran`, !b.adaBar);
    await ctx.close();
  }

  // Perilaku: tombol selesai tetap bekerja lewat Livewire, bar dan menu tetap sehat sesudah pembaruan.
  if (!env.app) {
    console.log('LEWAT  [bar] uji klik Tandai Selesai memerlukan --app (mengubah data peserta lalu mengaturnya ulang)');
    return;
  }
  // Pembaruan Livewire (Tandai Selesai) tidak boleh menyentuh pembungkus video: iframe tetap simpul yang sama dan nol mutasi (wire:ignore).
  // Suite putar hanya memutar layar (tanpa permintaan Livewire), jadi wire:ignore baru teruji di sini.
  {
    const emailV = env.halaman.video_yt_selesai.siapa;
    try {
      const { ctx, page } = await buka(env, '360x640', 'video_yt_selesai');
      const ada = await P(page, 'pantauVideo');
      await page.locator('button[wire\\:click^="toggleComplete"]').evaluate((e) => e.click());
      await page.waitForResponse((r) => /\/livewire\/update/.test(r.url()), { timeout: 15000 }).catch(() => {});
      await page.waitForTimeout(1500);
      const v = await P(page, 'hasilPantauVideo');
      lap.cek('bar', 'video_yt_selesai: sesudah pembaruan Livewire (Tandai Selesai) iframe dan pembungkus video simpul yang sama, 0 mutasi (wire:ignore)', ada && v.kotakSama && v.iframeSama && v.mutasi === 0, JSON.stringify(v));
      await ctx.close();
    } finally {
      L.aturUlangPeserta(env.app, emailV);
    }
  }
  const siapa = env.halaman.teks_tabel.siapa;
  try {
    const { ctx, page, galat } = await buka(env, '360x640', 'teks_tabel');
    lap.cek('bar', 'teks_tabel: awalnya "Tandai Selesai" aktif', await page.locator('button[wire\\:click^="toggleComplete"]').innerText().then((t) => /Tandai Selesai/.test(t)));
    await page.locator('button[wire\\:click^="toggleComplete"]').tap();
    await page.waitForFunction(() => /^\s*Selesai\s*$/.test(document.querySelector('button[wire\\:click^="toggleComplete"]')?.innerText || ''), null, { timeout: 15000 });
    await page.waitForTimeout(500);
    const sesudah = await P(page, 'bar');
    lap.cek('bar', 'teks_tabel: sesudah klik menjadi "Selesai" dan tetap satu tombol, satu bar sticky di dasar', sesudah.jumlah.selesai === 1 && sesudah.bar.pos === 'sticky' && Math.abs(sesudah.bar.b - 640) <= 1, JSON.stringify(sesudah.jumlah));
    lap.cek('bar', 'teks_tabel: sesudah Livewire memperbarui halaman, tombol Berikutnya aktif (bukan disabled)', await page.evaluate(() => { const a = [...document.querySelectorAll('[data-bar-pelajaran] a')].find((e) => /Materi Berikutnya/.test(e.innerText)); return !!a; }));
    // menu tetap hidup setelah morph
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(700);
    const m = await P(page, 'menu');
    lap.cek('bar', 'teks_tabel: menu materi masih bisa dibuka setelah pembaruan Livewire (atribut Alpine selamat dari morph)', m.panel.x === 0 && m.fokus.dalamPanel && m.panel.role === 'dialog' && m.panel.modal === 'true' && m.panel.inert === false && m.jumlahAktif === 1, JSON.stringify({ x: m.panel.x, role: m.panel.role, inert: m.panel.inert, aktif: m.jumlahAktif }));
    await page.keyboard.press('Escape');
    await page.waitForTimeout(500);
    const t = await P(page, 'menu');
    lap.cek('bar', 'teks_tabel: sesudah ditutup panel inert lagi dan di luar layar', t.panel.inert === true && t.panel.x < 0, JSON.stringify({ x: t.panel.x, inert: t.panel.inert }));
    const g = L.galatBaru(galat);
    lap.cek('bar', 'teks_tabel: tanpa galat JS baru selama interaksi', g.length === 0, g.join(' | '));
    await ctx.close();
  } finally {
    L.aturUlangPeserta(env.app, siapa);
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: menu materi (3.2)
// ----------------------------------------------------------------------------------------------------------------------------
async function suiteMenu(env, lap) {
  for (const uk of env.ukuranHp) {
    const u = L.ukuran(uk);
    if (u.w > u.h) continue;
    const id = uk;
    const { ctx, page, galat } = await buka(env, uk, 'menu_c1_tengah');
    await P(page, 'gulir', 60);
    const y0 = await P(page, 'scrollY');
    const tertutup = await P(page, 'menu');
    lap.cek('menu', `${id}: tertutup = di luar layar dan inert`, tertutup.panel.x < 0 && tertutup.panel.inert === true, JSON.stringify({ x: tertutup.panel.x, inert: tertutup.panel.inert }));

    // Buka lewat tombol Materi.
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(700);
    const m = await P(page, 'menu');
    lap.cek('menu', `${id}: terbuka dari kiri (x=0), lebar tidak menutup seluruh layar`, m.panel.x === 0 && m.panel.w <= u.w - 36, `x=${m.panel.x} w=${m.panel.w}`);
    lap.cek('menu', `${id}: dialog modal berlabel (peran dialog pada <div> di dalam <aside>, <aside> tanpa role)`, m.panel.role === 'dialog' && m.panel.modal === 'true' && m.panel.label === 'Menu materi' && m.panel.asideRole === null, JSON.stringify({ aside: m.panel.asideRole, role: m.panel.role, modal: m.panel.modal, label: m.panel.label }));
    lap.cek('menu', `${id}: fokus masuk ke panel (tombol X)`, m.fokus.dalamPanel && m.fokus.label === 'Tutup menu materi', JSON.stringify(m.fokus));
    lap.cek('menu', `${id}: gulir latar dikunci (html overflow hidden)`, m.htmlOverflow === 'hidden', m.htmlOverflow);
    lap.cek('menu', `${id}: aria-expanded tombol Materi = true`, m.tombol.expanded === 'true', m.tombol.expanded);
    lap.cek('menu', `${id}: tombol X 44x44 dengan aria-label`, m.tombolX && m.tombolX.w >= 44 && m.tombolX.h >= 44 && m.tombolX.type === 'button', JSON.stringify(m.tombolX));
    lap.cek('menu', `${id}: tepat satu pelajaran aktif (aria-current) dan terlihat di tengah daftar (selisih <= 2 px)`, m.jumlahAktif === 1 && m.aktif && m.aktif.terlihat && m.aktif.bisaGulir && Math.abs(m.aktif.selisihDariTengah) <= 2, JSON.stringify(m.aktif));
    await page.mouse.move(u.w - 8, 300);
    await page.mouse.wheel(0, 500);
    await page.waitForTimeout(300);
    lap.cek('menu', `${id}: roda di atas latar tidak menggeser halaman`, (await P(page, 'scrollY')) === y0, `scrollY ${y0} -> ${await P(page, 'scrollY')}`);

    // Jebakan fokus: 45 kali Tab dan 3 kali Shift+Tab tidak keluar panel.
    let keluar = 0;
    for (let i = 0; i < 45; i++) {
      await page.keyboard.press('Tab');
      if (!(await page.evaluate(() => !!document.activeElement.closest('#menu-materi')))) keluar++;
    }
    for (let i = 0; i < 3; i++) {
      await page.keyboard.press('Shift+Tab');
      if (!(await page.evaluate(() => !!document.activeElement.closest('#menu-materi')))) keluar++;
    }
    lap.cek('menu', `${id}: fokus terjebak di panel (48 penekanan Tab, 0 keluar)`, keluar === 0, `keluar=${keluar}`);

    // Tutup: Escape (fokus kembali ke tombol Materi, kunci dilepas).
    await page.keyboard.press('Escape');
    await page.waitForTimeout(600);
    const e = await P(page, 'menu');
    lap.cek('menu', `${id}: Escape menutup, fokus kembali ke tombol Materi, kunci gulir dilepas`, e.panel.x < 0 && e.panel.inert === true && e.fokus.adalahTombolMateri && e.htmlOverflow !== 'hidden' && e.tombol.expanded === 'false', JSON.stringify({ x: e.panel.x, fokus: e.fokus.desc, ov: e.htmlOverflow, exp: e.tombol.expanded }));

    // Escape setelah sentuhan di bagian panel yang tidak dapat difokus (fokus jatuh ke BODY): penutupan tidak boleh bergantung pada fokus di dalam panel.
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(700);
    await page.locator('#menu-materi h2').click();
    await page.waitForTimeout(200);
    const fokusBody = await page.evaluate(() => document.activeElement.tagName);
    await page.keyboard.press('Escape');
    await page.waitForTimeout(600);
    const eb = await P(page, 'menu');
    lap.cek('menu', `${id}: Escape tetap menutup saat fokus jatuh ke ${fokusBody} (sentuhan di bagian panel yang tidak dapat difokus)`, eb.panel.x < 0 && eb.fokus.adalahTombolMateri, JSON.stringify({ fokus: fokusBody, x: eb.panel.x, kembali: eb.fokus.adalahTombolMateri }));
    if (eb.panel.x >= 0) { await page.locator('#menu-materi button[aria-label="Tutup menu materi"]').tap(); await page.waitForTimeout(600); }   // pemeriksaan gagal: tutup lewat X supaya sisa suite tetap berjalan

    // Tutup: latar.
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(600);
    await page.touchscreen.tap(u.w - 8, 300);
    await page.waitForTimeout(600);
    const l = await P(page, 'menu');
    lap.cek('menu', `${id}: sentuhan di latar menutup panel`, l.panel.x < 0 && l.htmlOverflow !== 'hidden', JSON.stringify({ x: l.panel.x, ov: l.htmlOverflow }));

    // Tutup: tombol X.
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(600);
    await page.locator('#menu-materi button[aria-label="Tutup menu materi"]').tap();
    await page.waitForTimeout(600);
    const x = await P(page, 'menu');
    lap.cek('menu', `${id}: tombol X menutup panel`, x.panel.x < 0 && x.fokus.adalahTombolMateri, JSON.stringify({ x: x.panel.x, fokus: x.fokus.desc }));

    // Memperbesar layar ke >= lg saat terbuka: kunci dilepas, panel menjadi kolom statis.
    await page.locator('#tombol-materi').tap();
    await page.waitForTimeout(600);
    await page.setViewportSize({ width: 1100, height: 800 });
    await page.waitForTimeout(700);
    const r = await P(page, 'menu');
    lap.cek('menu', `${id}: diperbesar ke 1100 px saat terbuka: kunci gulir lepas, panel statis, tombol Materi hilang`, r.htmlOverflow !== 'hidden' && r.panel.pos === 'static' && r.panel.x >= 0 && !r.tombol.terlihat, JSON.stringify({ ov: r.htmlOverflow, pos: r.panel.pos, tombol: r.tombol.terlihat }));
    const g = L.galatBaru(galat);
    lap.cek('menu', `${id}: tanpa galat JS baru`, g.length === 0, g.join(' | '));
    if (uk === '360x640') { await page.setViewportSize({ width: u.w, height: u.h }); await page.waitForTimeout(500); await page.locator('#tombol-materi').tap(); await page.waitForTimeout(700); await foto(env, page, `menu-terbuka-${uk}`); }
    await ctx.close();
  }

  // Isi panel tidak ada yang hilang (kursus lengkap).
  const { ctx, page } = await buka(env, '360x640', 'menu_lengkap');
  await page.locator('#tombol-materi').tap();
  await page.waitForTimeout(700);
  const teks = await P(page, 'teksPanel');
  const wajib = ['materi selesai', 'Akses berlaku s.d.', 'Perpanjang Akses', 'Pre-Test', 'Post-Test', 'Tugas Akhir', 'Syarat Kelulusan'];
  const hilang = wajib.filter((s) => !teks.includes(s));
  lap.cek('menu', 'menu_lengkap: progres, masa akses, Perpanjang, Pre-Test, Post-Test, Tugas Akhir, Syarat Kelulusan tetap ada', hilang.length === 0, `hilang=${JSON.stringify(hilang)}`);
  lap.cek('menu', 'menu_lengkap: tombol sertifikat tetap ada', /Sertifikat/.test(teks));
  const tp = await P(page, 'targetPanel');
  lap.cek('menu', `menu_lengkap: semua ${tp.n} kontrol di panel (Perpanjang Akses, header modul, tautan, X) >= 44 px`, tp.n >= 15 && tp.kecil.length === 0, JSON.stringify(tp.kecil));
  await ctx.close();
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: layar miring (3.4)
// ----------------------------------------------------------------------------------------------------------------------------
async function suiteMiring(env, lap) {
  // 640x360 dan 568x320 tepat 16:9; 740x360, 812x375, dan 844x390 lebih lebar (HP nyata): di situ lebar video dibatasi tinggi layar, bukan lebar layar.
  for (const uk of ['640x360', '568x320', '740x360', '812x375', '844x390']) {
    if (env.ukuranDipilih && !env.ukuranDipilih.includes(uk)) continue;
    const u = L.ukuran(uk);
    for (const kunci of ['video_yt_selesai', 'video_yt_terkunci', 'judul_panjang', 'video_mp4']) {
      const { ctx, page } = await buka(env, uk, kunci);
      const id = `${uk} ${kunci}`;
      const k = await P(page, 'kerangka');
      lap.cek('miring', `${id}: header tidak sticky`, k.header.pos === 'static', k.header.pos);
      const b = await P(page, 'bar');
      lap.cek('miring', `${id}: bar navigasi tidak sticky (tidak menutupi seperlima layar maupun tepi bawah video)`, b.adaBar && b.bar.pos === 'static', b.bar && b.bar.pos);
      const v = await P(page, 'video');
      const lebarMaks = Math.min(u.w, u.h * 16 / 9);
      lap.cek('miring', `${id}: video 16:9 terjaga dan tidak lebih tinggi dari layar`, Math.abs(v.ratio - 1.8) <= 0.05 && v.h <= u.h && v.w <= lebarMaks + 1, `w=${v.w} h=${v.h} rasio=${v.ratio} maks=${r1(lebarMaks)}`);
      lap.cek('miring', `${id}: video di tengah`, Math.abs((v.x) - (u.w - v.r) ) <= 1, `x=${v.x} r=${v.r} W=${u.w}`);
      if (u.w > u.h * 16 / 9 + 2) lap.cek('miring', `${id}: layar lebih lebar dari 16:9: lebar video mengikuti TINGGI layar (bukan lebar layar)`, Math.abs(v.w - u.h * 16 / 9) <= 1 && v.w < u.w - 10, `w=${v.w} seharusnya=${r1(u.h * 16 / 9)} W=${u.w}`);
      const sesudah = await P(page, 'gulirKeVideo');
      lap.cek('miring', `${id}: video terlihat 100% setelah digulir ke video`, sesudah.terlihatPersen === 100, `terlihat=${sesudah.terlihatPersen}% y=${sesudah.y} b=${sesudah.b} H=${u.h}`);
      if (kunci !== 'video_mp4') lap.cek('miring', `${id}: layar penuh YouTube tetap (allowfullscreen)`, v.allowFullscreen === true);
      if (env.shots || (uk === '640x360' && kunci === 'video_yt_selesai')) { await P(page, 'gulir', 0); await foto(env, page, `miring-awal-${uk}`); await P(page, 'gulirKeVideo'); await foto(env, page, `miring-video-${uk}`); }
      await ctx.close();
    }
  }
}
const r1 = (n) => Math.round(n * 10) / 10;

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: putar layar (aturan main 5: iframe/video tidak boleh dirender ulang)
// ----------------------------------------------------------------------------------------------------------------------------
async function suitePutar(env, lap) {
  for (const kunci of ['video_yt_selesai', 'video_mp4']) {
    const { ctx, page } = await buka(env, '360x640', kunci);
    const permintaan = [];
    const navigasi = [];
    page.on('request', (r) => { if (/\/livewire/.test(r.url()) && r.method() === 'POST') permintaan.push(r.url()); });
    page.on('framenavigated', (f) => navigasi.push(f.url().slice(0, 60)));
    const tanda = await P(page, 'tandai');
    navigasi.length = 0;
    for (const [w, h] of [[640, 360], [360, 640], [640, 360], [360, 640]]) {
      await page.setViewportSize({ width: w, height: h });
      await page.waitForTimeout(700);
    }
    const t = await P(page, 'periksaTanda');
    const id = `putar ${kunci}`;
    lap.cek('putar', `${id}: simpul pembungkus, iframe, dan video sama setelah 4 kali putar`, t.kotakSama && t.iframeSama && t.videoSama, JSON.stringify({ ...t, tanda }));
    lap.cek('putar', `${id}: nol mutasi anak pembungkus video`, t.mutasi === 0, `mutasi=${t.mutasi}`);
    lap.cek('putar', `${id}: nol permintaan Livewire`, permintaan.length === 0, `permintaan=${permintaan.length}`);
    lap.cek('putar', `${id}: nol navigasi bingkai (iframe tidak dimuat ulang)`, navigasi.length === 0, `navigasi=${JSON.stringify(navigasi)}`);
    await ctx.close();
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: desktop (>= lg tidak berubah)
// ----------------------------------------------------------------------------------------------------------------------------
const HALAMAN_DESKTOP = ['video_yt_terkunci', 'video_yt_selesai', 'video_mp4', 'teks_tabel', 'teks_panjang', 'pdf', 'tugas', 'tugas_terkirim', 'bonus', 'judul_panjang', 'admin_preview', 'instruktur_preview', 'kuis_tanpa_batas', 'tugas_akhir', 'tugas_akhir_dinilai', 'menu_lengkap', 'menu_c1_tengah', 'dashboard', 'pretest_awal', 'pretest_hasil', 'posttest_awal', 'posttest_gagal', 'posttest_lulus', 'posttest_jalan', 'pretest_jalan'];
const UKURAN_DESKTOP = ['1440x900', '1280x800', '1024x768'];
const BEKUKAN = '*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important;scroll-behavior:auto!important} iframe,video{visibility:hidden!important} [x-text*="formatTime"]{visibility:hidden!important}';

async function pikselBeda(browser, a, b) {
  const page = await browser.newPage();
  try {
    return await page.evaluate(async ([pa, pb]) => {
      const muat = (s) => new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = 'data:image/png;base64,' + s; });
      const [ia, ib] = await Promise.all([muat(pa), muat(pb)]);
      if (ia.width !== ib.width || ia.height !== ib.height) return { beda: -1, dimensi: `${ia.width}x${ia.height} vs ${ib.width}x${ib.height}` };
      const data = (i) => { const c = document.createElement('canvas'); c.width = i.width; c.height = i.height; const x = c.getContext('2d'); x.drawImage(i, 0, 0); return x.getImageData(0, 0, i.width, i.height).data; };
      const da = data(ia), db = data(ib);
      let n = 0;
      for (let k = 0; k < da.length; k += 4) if (da[k] !== db[k] || da[k + 1] !== db[k + 1] || da[k + 2] !== db[k + 2] || da[k + 3] !== db[k + 3]) n++;
      return { beda: n };
    }, [a.toString('base64'), b.toString('base64')]);
  } finally {
    await page.close();
  }
}

async function ambilDesktop(env, base, uk, kunci) {
  const def = env.halaman[kunci];
  const ctx = await ctxDenganProbe(env.browser, base, uk, def.siapa);
  const page = await ctx.newPage();
  await page.goto(base + def.path, { waitUntil: 'load', timeout: 30000 });
  await L.tunggu(page, 900);
  await page.addStyleTag({ content: BEKUKAN });
  await page.waitForTimeout(150);
  const png = await page.screenshot();
  const rect = await P(page, 'rectKunci');
  const k = await P(page, 'kerangka');
  await ctx.close();
  return { png, rect, k };
}

function bedaRect(a, b, toleransi = 0.5) {
  const hasil = [];
  for (const kunci of Object.keys({ ...a, ...b })) {
    const x = a[kunci], y = b[kunci];
    if (!x && !y) continue;
    if (!x || !y) { hasil.push(`${kunci}: hanya di ${x ? 'A' : 'B'}`); continue; }
    if (kunci === 'doc') { if (Math.abs(x.w - y.w) > toleransi || Math.abs(x.h - y.h) > toleransi) hasil.push(`doc ${x.w}x${x.h} vs ${y.w}x${y.h}`); continue; }
    for (const f of ['x', 'y', 'w', 'h']) if (Math.abs(x[f] - y[f]) > toleransi) hasil.push(`${kunci}.${f} ${x[f]} vs ${y[f]}`);
  }
  return hasil;
}

async function suiteDesktop(env, lap) {
  // Mutlak (tanpa pembanding): kerangka lama utuh dari lg ke atas.
  for (const uk of env.ukuranDesktop) {
    const { ctx, page } = await buka(env, uk, 'video_yt_selesai');
    const k = await P(page, 'kerangka');
    const m = await P(page, 'menu');
    const b = await P(page, 'bar');
    const id = `${uk} video_yt_selesai`;
    lap.cek('desktop', `${id}: header 64 px tidak sticky`, k.header.pos === 'static' && Math.abs(k.header.h - 64) <= 0.5, `pos=${k.header.pos} h=${k.header.h}`);
    lap.cek('desktop', `${id}: body overflow hidden (kerangka terkunci seperti semula), html visible`, k.bodyOv === 'hidden', `html=${k.htmlOv} body=${k.bodyOv}`);
    lap.cek('desktop', `${id}: tombol Materi disembunyikan, panel menjadi kolom statis di kiri`, !m.tombol.terlihat && m.panel.pos === 'static' && m.panel.x >= 0 && m.panel.inert === false && !m.panel.role, JSON.stringify({ tombol: m.tombol.terlihat, pos: m.panel.pos, x: m.panel.x, role: m.panel.role }));
    lap.cek('desktop', `${id}: bar pelajaran tidak sticky (baris bawah biasa)`, b.adaBar && b.bar.pos === 'static', b.bar && b.bar.pos);
    const v = await P(page, 'video');
    if (uk === '1440x900') lap.cek('desktop', `${id}: video 1022x575 di y=121 (angka audit pemilik)`, Math.abs(v.w - 1022) <= 1 && Math.abs(v.h - 575) <= 1 && Math.abs(v.y - 121) <= 1, `w=${v.w} h=${v.h} y=${v.y}`);
    await ctx.close();
  }

  if (!env.banding) {
    console.log('LEWAT  [desktop] perbandingan piksel/rect memerlukan --banding <URL server kode SEBELUM perubahan>');
    return;
  }
  const izin = new Set(env.izinkan);
  // Tes "sedang berjalan" dibuat 1 menit sebelum diatur ulang (batas 30 menit): atur ulang tepat sebelum dibandingkan.
  aturUlang(env, 'david@trilogika.id');
  aturUlang(env, 'eve@trilogika.id');
  for (const uk of env.ukuranDesktop) {
    for (const kunci of HALAMAN_DESKTOP) {
      if (kunci === 'dashboard' && !env.halaman.dashboard) continue;
      if (env.halamanDipilih && !env.halamanDipilih.includes(kunci)) continue;
      // Pengambilan diulang (sampai 3 kali) bila berbeda: tepi bulat beranti-alias kadang beda beberapa piksel antar pengambilan yang sama.
      let A, B, px, rect, sama = false;
      for (let coba = 0; coba < 3 && !sama; coba++) {
        A = await ambilDesktop(env, env.banding, uk, kunci);
        B = await ambilDesktop(env, env.base, uk, kunci);
        px = await pikselBeda(env.browser, A.png, B.png);
        rect = bedaRect(A.rect, B.rect);
        sama = px.beda === 0 && rect.length === 0;
      }
      if (!sama && izin.has(kunci)) {
        lap.cek('desktop', `${uk} ${kunci}: berbeda tetapi DIIZINKAN (--izinkan)`, true, `piksel=${px.beda} ${px.dimensi || ''} rect=${rect.slice(0, 3).join('; ')}`);
      } else {
        lap.cek('desktop', `${uk} ${kunci}: identik dengan SEBELUM (piksel dan rect)`, sama, `piksel=${px.beda}${px.dimensi ? ' ' + px.dimensi : ''}${rect.length ? ' rect: ' + rect.slice(0, 4).join('; ') : ''}`);
        if (!sama) { fs.mkdirSync(env.out, { recursive: true }); fs.writeFileSync(path.join(env.out, `desktop-${kunci}-${uk}-sebelum.png`), A.png); fs.writeFileSync(path.join(env.out, `desktop-${kunci}-${uk}-sesudah.png`), B.png); }
      }
    }
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: tes (L-16a bagian 3.5: Pre-Test, Post-Test, kuis)
// ----------------------------------------------------------------------------------------------------------------------------
const SEL_OPSI = 'button[wire\\:click^="selectOption"]';
const SEL_KIRIM = 'button[wire\\:click^="submitPostTest"], button[wire\\:click^="submitPreTest"]';
const jeda = (ms) => new Promise((r) => setTimeout(r, ms));
// Batas minimum per ukuran layar (instruksi: >= 440 px di 360x640; ukuran lain = batas yang diukur pada rancangan, dengan sedikit kelonggaran).
const MIN_BACA = { '320x568': 380, '360x640': 440, '390x844': 640 };
const MIN_LEBAR_OPSI = { '320x568': 262, '360x640': 302, '390x844': 332 };

/** Atur ulang peserta bila --app diberikan; tanpa --app keadaan dipakai apa adanya (percobaan david/eve berumur 30 menit sejak di-seed). */
function aturUlang(env, email) {
  if (!env.app) return false;
  L.aturUlangPeserta(env.app, email);
  return true;
}

async function suiteTes(env, lap) {
  if (!env.app) console.log('CATATAN [tes] tanpa --app peserta tidak diatur ulang: percobaan "sedang berjalan" bisa sudah kedaluwarsa (30 menit sejak seeder) dan skenario yang mengubah data dilewati.');

  // ---------- A. Tes berjalan: ukuran, bar waktu/kirim, bulatan, pilihan ----------
  for (const uk of env.ukuranHp) {
    const u = L.ukuran(uk);
    for (const [kunci, email, nama] of [['posttest_jalan', 'david@trilogika.id', 'Post-Test'], ['pretest_jalan', 'eve@trilogika.id', 'Pre-Test']]) {
      aturUlang(env, email);
      const { ctx, page, galat } = await buka(env, uk, kunci);
      const id = `${uk} ${kunci}`;
      const k = await P(page, 'kerangka');
      lap.cek('tes', `${id}: hanya satu area gulir vertikal (dokumen), tanpa kotak gulir dalam kartu`, k.areaGulir <= 1 && k.kotakBersarang.length === 0, `areaGulir=${k.areaGulir} kotak=${JSON.stringify(k.kotakBersarang)}`);
      lap.cek('tes', `${id}: dokumen tidak melebihi lebar layar`, k.docW <= k.W, `docW=${k.docW} W=${k.W}`);
      const awal = await P(page, 'tes');
      lap.cek('tes', `${id}: dimuat di tengah tes TIDAK memaksa gulir (scrollY=0, mulai=false)`, awal.scrollY === 0 && awal.mulai === false, `scrollY=${awal.scrollY} mulai=${awal.mulai}`);
      await P(page, 'gulir', Math.max(0, Math.floor((awal.docH - awal.H) / 2)));
      await page.waitForTimeout(150);
      const t = await P(page, 'tes');
      const minBaca = MIN_BACA[uk];
      lap.cek('tes', `${id}: ruang baca soal >= ${minBaca} px (sebelum: 315 px di 360x640)`, t.ruangBaca >= minBaca, `ruangBaca=${t.ruangBaca} atasBarKirim=${t.barKirim && t.barKirim.y} bawahBarWaktu=${t.barWaktu && t.barWaktu.b}`);
      lap.cek('tes', `${id}: header 52 px sticky di atas`, t.header.pos === 'sticky' && Math.abs(t.header.h - 52) <= 1 && Math.abs(t.header.y) <= 0.5, JSON.stringify(t.header));
      lap.cek('tes', `${id}: bar waktu satu baris ~40 px, sticky, menempel TEPAT di bawah header`, t.barWaktu && t.barWaktu.pos === 'sticky' && Math.abs(t.barWaktu.h - 40) <= 2 && Math.abs(t.barWaktu.y - t.header.b) <= 0.5, JSON.stringify(t.barWaktu));
      lap.cek('tes', `${id}: bar waktu memuat sisa waktu dan jumlah terjawab`, /Waktu Tersisa:\s*\d+:\d\d/.test(t.teksBarWaktu || '') && /\d+\/12 terjawab/.test(t.teksBarWaktu || ''), t.teksBarWaktu);
      lap.cek('tes', `${id}: bar kirim menempel di dasar layar TANPA celah`, t.barKirim && t.barKirim.pos === 'sticky' && Math.abs(t.barKirim.b - t.H) <= 0.5, `bawahBar=${t.barKirim && t.barKirim.b} H=${t.H}`);
      lap.cek('tes', `${id}: bar kirim tetap memuat "x/12 soal dijawab"`, /\d+\/12 soal dijawab/.test(t.teksKirim || ''), t.teksKirim);
      const minLebar = MIN_LEBAR_OPSI[uk];
      lap.cek('tes', `${id}: lebar pilihan jawaban >= ${minLebar} px (sebelum: ${u.w - 132} px)`, t.opsi1 && t.opsi1.w >= minLebar, `lebar=${t.opsi1 && t.opsi1.w}`);
      lap.cek('tes', `${id}: tinggi setiap pilihan >= 48 px dan teks 16 px`, t.tinggiOpsiMin >= 48 && t.opsi1.fontSize === '16px', `min=${t.tinggiOpsiMin} font=${t.opsi1 && t.opsi1.fontSize}`);
      lap.cek('tes', `${id}: bulatan pilihan bundar 20x20 dan nomor soal 24x24 (tidak gepeng)`, t.bulat && t.bulat.w === 20 && t.bulat.h === 20 && t.nomor && t.nomor.w === 24 && t.nomor.h === 24, `bulat=${JSON.stringify(t.bulat)} nomor=${JSON.stringify(t.nomor)}`);
      lap.cek('tes', `${id}: konfirmasi kirim menyebut jumlah soal kosong dan syarat sebenarnya (server menolak selama waktu masih ada), tanpa "Yakin ingin submit?"`, /^\d+ soal belum dijawab\. Selama waktu masih ada, tes baru bisa dikirim setelah semua soal terjawab\. (Jawaban tidak dapat diubah setelah submit|Pre-Test hanya bisa dikerjakan 1 kali)\.$/.test(t.konfirmasi || ''), t.konfirmasi);

      // Konfirmasi yang BENAR-BENAR muncul saat Kirim disentuh (lalu dibatalkan: tidak ada yang terkirim).
      let pesan = null;
      page.once('dialog', async (d) => { pesan = d.message(); await d.dismiss(); });
      const sk = await P(page, 'siapkanSentuh', SEL_KIRIM, 0, 0.9);
      lap.cek('tes', `${id}: tombol Kirim tidak tertutup apa pun`, sk && sk.tepat, JSON.stringify(sk));
      await page.touchscreen.tap(sk.cx, sk.cy);
      await page.waitForTimeout(400);
      const sisa = 12 - parseInt((/(\d+)\/12 soal dijawab/.exec(t.teksKirim || '') || [0, 0])[1], 10);
      lap.cek('tes', `${id}: dialog konfirmasi menyebut "${sisa} soal belum dijawab"`, pesan !== null && pesan.startsWith(`${sisa} soal belum dijawab.`), `pesan=${JSON.stringify(pesan)}`);

      // Jawab satu soal lagi: teks dialog harus ikut diperbarui sesudah render ulang (wire:confirm dibaca ulang), bukan tertinggal di nilai awal.
      const idx = await P(page, 'indeksOpsiSoalKosong');
      const so = await P(page, 'siapkanSentuh', SEL_OPSI, idx, 0.5);
      await page.touchscreen.tap(so.cx, so.cy);
      await page.waitForFunction((n) => new RegExp(`${n}/12 soal dijawab`).test(document.body.innerText), 12 - sisa + 1, { timeout: 15000 }).catch(() => {});
      await P(page, 'siapkanSentuh', SEL_KIRIM, 0, 0.9);
      let pesan2 = null;
      page.once('dialog', async (d) => { pesan2 = d.message(); await d.dismiss(); });
      await page.touchscreen.tap(sk.cx, sk.cy);
      await page.waitForTimeout(400);
      const sisa2 = sisa - 1;
      lap.cek('tes', `${id}: sesudah menjawab satu soal lagi dialog menyebut "${sisa2} soal belum dijawab" (teks ikut diperbarui)`, pesan2 !== null && pesan2.startsWith(`${sisa2} soal belum dijawab.`), `pesan=${JSON.stringify(pesan2)}`);

      // Kirim dengan soal kosong: server menolak (perilaku lama, tidak diubah); pesannya tampil di bar kirim (HP) supaya terlihat.
      page.once('dialog', (d) => d.accept());
      await page.touchscreen.tap(sk.cx, sk.cy);
      await page.waitForFunction(() => !!document.querySelector('[data-galat-kirim]'), null, { timeout: 8000 }).catch(() => {});
      const g = await P(page, 'tes');
      lap.cek('tes', `${id}: server tetap menolak kirim dengan soal kosong dan pesannya tampil di bar kirim (terlihat di layar)`,
        g.galatKirim && g.galatKirim.teks === `Masih ada ${sisa2} soal yang belum dijawab.` && g.galatKirim.y >= 0 && g.galatKirim.b <= g.H, JSON.stringify(g.galatKirim));
      const masihAktif = await page.evaluate(() => !!document.querySelector('button[wire\\:click^="selectOption"]'));
      lap.cek('tes', `${id}: percobaan tetap berjalan (tidak terkirim)`, masihAktif);
      const ge = L.galatBaru(galat);
      lap.cek('tes', `${id}: tanpa galat JS baru`, ge.length === 0, ge.join(' | '));
      if (uk === '360x640') { await P(page, 'gulir', 1500); await page.waitForTimeout(200); await foto(env, page, `tes-${nama.toLowerCase()}-jalan-${uk}`); }

      // Fokus papan ketik (Tab) tidak boleh mendarat di balik header + bar waktu atau bar kirim yang menempel (scroll-margin pada pilihan).
      // Gulir halus dimatikan supaya posisi dibaca sesudah gulir selesai.
      await page.evaluate(() => { document.documentElement.style.scrollBehavior = 'auto'; });
      await P(page, 'gulir', 0);
      await page.focus(SEL_OPSI);
      let fokusTotal = 0; const fokusTertutup = [];
      for (const tombol of ['Tab', 'Shift+Tab']) {
        for (let i = 0; i < 30; i++) {
          await page.keyboard.press(tombol);
          await page.waitForTimeout(40);
          const f = await P(page, 'fokusOpsi');
          if (!f) continue;
          fokusTotal++;
          if (f.tertutup) fokusTertutup.push(f);
        }
      }
      lap.cek('tes', `${id}: fokus papan ketik (${fokusTotal} perhentian Tab) tidak mendarat di balik header, bar waktu, atau bar kirim (sebelum perbaikan 8 dari 30 pilihan di 360x640)`, fokusTotal >= 50 && fokusTertutup.length === 0, `perhentian=${fokusTotal} tertutup=${JSON.stringify(fokusTertutup.slice(0, 2))}`);

      // M15: pilihan SATU baris tetap >= 48 px (pilihan fixture berteks panjang, jadi min-h baru teruji dengan teks pendek).
      const pendek = await P(page, 'opsiPendek');
      lap.cek('tes', `${id}: pilihan satu baris (teks pendek) tetap >= 48 px: ${pendek.h} px`, pendek.h >= 48, JSON.stringify(pendek));
      // M12: token panjang tanpa spasi di teks soal tidak menyusutkan nomor soal.
      const nomorP = await P(page, 'nomorPanjang');
      lap.cek('tes', `${id}: teks soal berisi token panjang tanpa spasi: nomor soal tetap 24x24 (flex-shrink-0)`, nomorP.w === 24 && nomorP.h === 24, JSON.stringify(nomorP));
      await ctx.close();
    }
  }

  // ---------- B. Mulai: gulir ke soal 1; sentuhan langsung tampak terpilih; ganti jawaban ----------
  if (!env.app) {
    console.log('LEWAT  [tes] skenario Mulai, status terpilih, satu tangan, dan kunci layar memerlukan --app (mengubah data peserta lalu mengaturnya ulang)');
  } else {
    for (const [kunci, email, tombol] of [['posttest_awal', 'student1@trilogika.id', /Mulai Post-Test/], ['pretest_awal', 'student2@trilogika.id', /Mulai Pre-Test/]]) {
      for (const uk of env.ukuranHp) {
        const u = L.ukuran(uk);
        aturUlang(env, email);
        const { ctx, page, galat } = await buka(env, uk, kunci);
        const id = `${uk} ${kunci}`;
        lap.cek('tes', `${id}: layar awal tidak memuat daftar soal dan tidak ada bar waktu`, (await P(page, 'tes')).jumlahOpsi === 0);
        // Geser dulu sedikit supaya posisi gulir sebelum Mulai tidak nol (seperti peserta yang membaca aturan).
        await P(page, 'gulir', 40);
        await page.getByRole('button', { name: tombol }).first().tap();
        await page.waitForFunction(() => document.querySelectorAll('button[wire\\:click^="selectOption"]').length > 0, null, { timeout: 20000 });
        await page.waitForTimeout(900);
        const t = await P(page, 'tes');
        const hdrB = t.header.pos === 'sticky' ? t.header.b : 0;
        const atasBebas = t.barWaktu ? t.barWaktu.b : hdrB;
        lap.cek('tes', `${id}: setelah Mulai halaman tergulir ke soal 1 (kartu soal 1 terlihat penuh di bawah bar waktu, tidak tertutup)`,
          t.kartu1 && t.kartu1.y >= atasBebas - 0.5 && t.kartu1.y < t.H * 0.5 && t.scrollY > 0, `kartu1.y=${t.kartu1 && t.kartu1.y} bawahBar=${atasBebas} scrollY=${t.scrollY} mulai=${t.mulai}`);
        lap.cek('tes', `${id}: bendera mulai kembali false (gulir hanya sekali)`, t.mulai === false, `mulai=${t.mulai}`);

        // Status terpilih seketika: jaringan Livewire ditunda 1500 ms, sentuhan harus tampak terpilih < 100 ms, tanpa kedip menjadi netral.
        const tunda = 1500;
        await page.route(/\/livewire\/update/, async (r) => { await jeda(tunda); await r.continue(); });
        await P(page, 'pantauOpsi', SEL_OPSI, 0);
        await P(page, 'pantauOpsi', SEL_OPSI, 1);
        const s0 = await P(page, 'siapkanSentuh', SEL_OPSI, 0, 0.5);
        const bg0 = (await P(page, 'keadaanOpsi', SEL_OPSI, 0)).bg;
        await page.touchscreen.tap(s0.cx, s0.cy);
        await page.waitForTimeout(80);
        const segera = await P(page, 'keadaanOpsi', SEL_OPSI, 0);
        const pj = await P(page, 'hasilPantau', 0);
        const dtTampak = pj.catatan.length ? pj.catatan[0].t - pj.tSentuh : null;
        lap.cek('tes', `${id}: sentuhan langsung tampak terpilih (jaringan ditunda ${tunda} ms): ${dtTampak === null ? '-' : Math.round(dtTampak)} ms`, segera.kelasOpsi === 'dipilih' && segera.bg !== bg0 && dtTampak !== null && dtTampak < 100, `dt=${dtTampak} segera=${JSON.stringify(segera)} bgAwal=${bg0}`);
        // Ganti jawaban pada soal yang sama: pilihan baru terpilih dan pilihan lama langsung netral.
        const s1 = await P(page, 'siapkanSentuh', SEL_OPSI, 1, 0.5);
        await page.touchscreen.tap(s1.cx, s1.cy);
        await page.waitForTimeout(300); // lebih dari transisi warna 150 ms (transition-colors); yang diukur di atas adalah saat kelas berganti
        const a = await P(page, 'keadaanOpsi', SEL_OPSI, 0), b = await P(page, 'keadaanOpsi', SEL_OPSI, 1);
        lap.cek('tes', `${id}: ganti jawaban: pilihan baru terpilih dan yang lama langsung netral (tanpa menunggu server)`, b.kelasOpsi === 'dipilih' && a.kelasOpsi === 'lain' && a.bg === bg0, `lama=${JSON.stringify(a)} baru=${JSON.stringify(b)}`);
        // M33: bulatan pilihan lama juga netral (bukan hanya latar tombol); bulatan pilihan baru terisi. Dua pilihan tidak boleh tampak terpilih sekaligus.
        lap.cek('tes', `${id}: ganti jawaban: bulatan pilihan lama netral (transparan) dan bulatan pilihan baru terisi (indigo)`, a.bulatBg === 'rgba(0, 0, 0, 0)' && b.bulatBg === 'rgb(99, 102, 241)', `lama=${a.bulatBg} baru=${b.bulatBg}`);
        // Sesudah server membalas: kelas dari server berlaku, pilihan terakhir tetap terpilih, tanpa pernah kembali netral di tengah jalan.
        // Rapi-rapi K3: aria-pressed kini mengikuti pilihan LOKAL seketika, jadi aria-pressed="true" bukan lagi tanda server sudah membalas. Tanda yang benar:
        // kelas lokal (opsi-dipilih / opsi-lain) sudah hilang dari kedua pilihan, artinya tampilan sudah kembali ke kelas dari server.
        await page.waitForFunction(() => { const o = document.querySelectorAll('button[wire\\:click^="selectOption"]'); return o[1].getAttribute('aria-pressed') === 'true' && !/opsi-(dipilih|lain)/.test(o[0].className + ' ' + o[1].className); }, null, { timeout: 15000 });
        await page.waitForTimeout(600);
        const fin = await P(page, 'tes');
        const akhir0 = await P(page, 'keadaanOpsi', SEL_OPSI, 0), akhir1 = await P(page, 'keadaanOpsi', SEL_OPSI, 1);
        const lama = (await P(page, 'hasilPantau', 0)).catatan, baru = (await P(page, 'hasilPantau', 1)).catatan;
        const nilai = (c) => c.bg;
        // Kedipan = kembali ke tampilan sebelumnya sesudah peralihan: pilihan lama (0) sesudah menjadi netral tidak boleh tampak terpilih lagi;
        // pilihan baru (1) sesudah tampak terpilih tidak boleh tampak netral lagi.
        const iNetral = lama.findIndex((c, i) => i > 0 && c.bg === bg0);
        const iPilih = baru.findIndex((c) => c.bg !== bg0);
        const kedip = (iNetral >= 0 && lama.slice(iNetral).some((c) => c.bg !== bg0)) || (iPilih >= 0 && baru.slice(iPilih).some((c) => c.bg === bg0));
        lap.cek('tes', `${id}: sesudah server membalas pilihan terakhir tetap terpilih (aria-pressed dari server) dan pilihan lama tetap netral`, akhir1.pressed === 'true' && akhir1.kelasOpsi === '' && akhir0.pressed === 'false' && nilai(akhir1) !== bg0 && nilai(akhir0) === bg0, `akhir0=${JSON.stringify(akhir0)} akhir1=${JSON.stringify(akhir1)}`);
        lap.cek('tes', `${id}: tidak ada kedipan netral pada pilihan pertama saat peralihan optimistis -> server`, !kedip, JSON.stringify({ lama, baru }));
        lap.cek('tes', `${id}: hitungan terjawab di bar kirim mengikuti server (1/12)`, /1\/12 soal dijawab/.test(fin.teksKirim || ''), fin.teksKirim);
        // M33: pilihan yang SUDAH dikonfirmasi server (bulatan indigo dari kelas server) lalu ditinggalkan: kelas opsi-lain dipasang Alpine dan
        // bulatannya harus langsung netral (aturan .opsi-lain .opsi-bulat). Pada pilihan yang baru disentuh (belum dikonfirmasi) bulatan netral
        // dengan sendirinya, jadi hanya skenario ini yang membedakan aturan itu ada atau tidak. Jaringan masih ditunda 1500 ms.
        const s2 = await P(page, 'siapkanSentuh', SEL_OPSI, 0, 0.5);
        await page.touchscreen.tap(s2.cx, s2.cy);
        await page.waitForTimeout(80);
        const lama2 = await P(page, 'keadaanOpsi', SEL_OPSI, 1), baru2 = await P(page, 'keadaanOpsi', SEL_OPSI, 0);
        lap.cek('tes', `${id}: pilihan yang sudah dikonfirmasi server lalu ditinggalkan: bulatannya langsung netral (transparan) dan bulatan pilihan baru terisi, tanpa menunggu server`,
          lama2.kelasOpsi === 'lain' && lama2.bulatBg === 'rgba(0, 0, 0, 0)' && baru2.bulatBg === 'rgb(99, 102, 241)', `lama=${JSON.stringify(lama2)} baru=${JSON.stringify(baru2)}`);
        // Rapi-rapi K3: tunggu server benar-benar membalas (kelas lokal hilang), bukan aria-pressed yang kini ikut keadaan lokal; baru lepas penundaan jaringan.
        await page.waitForFunction(() => { const o = document.querySelectorAll('button[wire\\:click^="selectOption"]'); return o[0].getAttribute('aria-pressed') === 'true' && !/opsi-(dipilih|lain)/.test(o[0].className + ' ' + o[1].className); }, null, { timeout: 15000 });
        await page.unroute(/\/livewire\/update/);
        const ge = L.galatBaru(galat);
        lap.cek('tes', `${id}: tanpa galat JS baru`, ge.length === 0, ge.join(' | '));
        if (uk === '360x640') await foto(env, page, `tes-setelah-mulai-${kunci}-${uk}`);
        await ctx.close();
        aturUlang(env, email);
      }
    }

    // ---------- C. Dimuat ulang di tengah tes TIDAK memaksa gulir ----------
    {
      aturUlang(env, 'student1@trilogika.id');
      const { ctx, page } = await buka(env, '360x640', 'posttest_awal');
      await page.getByRole('button', { name: /Mulai Post-Test/ }).first().tap();
      await page.waitForFunction(() => document.querySelectorAll('button[wire\\:click^="selectOption"]').length > 0, null, { timeout: 20000 });
      await page.waitForTimeout(900);
      await P(page, 'gulir', 1800);
      await page.waitForTimeout(200);
      await page.reload({ waitUntil: 'load' });
      await L.tunggu(page, 900);
      const r = await P(page, 'tes');
      lap.cek('tes', `360x640 posttest muat ulang di tengah tes: tidak ada gulir paksa ke soal 1 (scrollY=${r.scrollY}, bukan posisi soal 1)`, r.mulai === false && (r.scrollY === 0 || r.scrollY >= 1500), `scrollY=${r.scrollY} mulai=${r.mulai} kartu1.y=${r.kartu1 && r.kartu1.y}`);
      await ctx.close();
      aturUlang(env, 'student1@trilogika.id');
    }

    // ---------- D. Tes 30 menit dikerjakan SATU TANGAN sampai terkirim ----------
    {
      const email = 'student1@trilogika.id';
      aturUlang(env, email);
      const { ctx, page, galat } = await buka(env, '360x640', 'posttest_awal');
      const tertutup = [];
      await page.getByRole('button', { name: /Mulai Post-Test/ }).first().tap();
      await page.waitForFunction(() => document.querySelectorAll('button[wire\\:click^="selectOption"]').length > 0, null, { timeout: 20000 });
      await page.waitForTimeout(800);
      const pertama = await P(page, 'indeksOpsiPertama');
      let terjawab = 0;
      for (let q = 0; q < pertama.length; q++) {
        // Ibu jari: pilihan dibawa ke ~tengah ruang baca, disentuh, lalu halaman digeser ke soal berikutnya.
        const s = await P(page, 'siapkanSentuh', SEL_OPSI, pertama[q], 0.5);
        if (!s || !s.tepat) { tertutup.push({ soal: q + 1, ...s }); continue; }
        await page.touchscreen.tap(s.cx, s.cy);
        terjawab++;
        await page.waitForTimeout(250);
      }
      await page.waitForFunction(() => /12\/12 soal dijawab/.test(document.body.innerText), null, { timeout: 20000 }).catch(() => {});
      const t = await P(page, 'tes');
      lap.cek('tes', `360x640 satu tangan: 12 dari 12 soal terjawab hanya dengan sentuhan, 0 sentuhan tertutup bar (${terjawab}/12, tertutup=${tertutup.length})`, pertama.length === 12 && terjawab === 12 && tertutup.length === 0 && /12\/12 soal dijawab/.test(t.teksKirim || ''), `terjawab=${terjawab} tertutup=${JSON.stringify(tertutup)} kirim=${t.teksKirim}`);
      lap.cek('tes', '360x640 satu tangan: setelah semua terjawab konfirmasi tidak lagi menyebut soal kosong', /^Yakin ingin submit\?/.test(t.konfirmasi || ''), t.konfirmasi);
      await P(page, 'gulir', 'akhir');
      await page.waitForTimeout(200);
      const sk = await P(page, 'siapkanSentuh', SEL_KIRIM, 0, 0.9);
      lap.cek('tes', '360x640 satu tangan: tombol Kirim tersentuh tanpa tertutup', sk && sk.tepat, JSON.stringify(sk));
      page.once('dialog', (d) => d.accept());
      await page.touchscreen.tap(sk.cx, sk.cy);
      await page.waitForFunction(() => /Selamat, Anda Lulus|Belum Lulus/.test(document.body.innerText), null, { timeout: 25000 }).catch(() => {});
      const hasil = await page.evaluate(() => (document.body.innerText.match(/Selamat, Anda Lulus!|Belum Lulus/) || [null])[0]);
      lap.cek('tes', '360x640 satu tangan: tes terkirim dan layar hasil tampil', hasil !== null, `hasil=${hasil}`);
      await foto(env, page, 'tes-hasil-posttest-360x640');
      const ge = L.galatBaru(galat);
      lap.cek('tes', '360x640 satu tangan: tanpa galat JS baru', ge.length === 0, ge.join(' | '));
      await ctx.close();
      aturUlang(env, email);
    }
  }

  // ---------- E. Perbandingan hasil: satu kolom di bawah 480 px (di 412 px kotak 99 px terlalu sempit untuk angka 87 px) ----------
  for (const uk of ['320x568', '360x640', '390x844', '412x915', '480x854', '640x360']) {
    if (env.ukuranDipilih && !env.ukuranDipilih.includes(uk)) continue;
    const { ctx, page } = await buka(env, uk, 'posttest_lulus');
    const g = await P(page, 'gridHasil');
    const u = L.ukuran(uk);
    const harap = u.w < 480 ? 1 : 3;
    lap.cek('tes', `${uk} posttest_lulus: perbandingan hasil ${harap} kolom (lebar layar ${u.w} px), angka tidak meluber dari kotaknya`, g && g.kolom === harap && g.docW <= g.W && g.meluber.length === 0, JSON.stringify(g));
    await ctx.close();
  }

  // ---------- F. Kuis ----------
  for (const uk of env.app ? env.ukuranHp : []) {
    aturUlang(env, 'alice@trilogika.id');
    const { ctx, page, galat } = await buka(env, uk, 'kuis_awal');
    const id = `${uk} kuis_awal`;
    const awal = await P(page, 'kuis');
    lap.cek('tes', `${id}: layar awal menyebut jumlah soal yang sama di judul dan isi, tanpa "0 pertanyaan"`, !awal.nolPertanyaan && awal.judulJumlah !== null && awal.judulJumlah === awal.layarAwalJumlah, JSON.stringify({ judul: awal.judulJumlah, isi: awal.layarAwalJumlah, nol: awal.nolPertanyaan }));
    await page.getByRole('button', { name: /Mulai Quiz/ }).first().tap();
    await page.waitForSelector('[data-timer-kuis]', { timeout: 20000 });
    await page.waitForTimeout(900);
    const k = await P(page, 'kuis');
    lap.cek('tes', `${id}: timer kuis = bar satu baris ~40 px, menempel di bawah header (bukan kartu melayang), memuat "n/5 terjawab"`, k.timer && k.timer.pos === 'sticky' && Math.abs(k.timer.h - 40) <= 2 && /\d+:\d\d/.test(k.timer.teks) && /0\/5 terjawab/.test(k.timer.teks), JSON.stringify(k.timer));
    lap.cek('tes', `${id}: tidak ada elemen fixed yang terlihat (timer tidak lagi menutupi menu akun)`, k.fixedTerlihat.filter((e) => !/aside|backdrop/.test(e.el)).length === 0 && !k.menutupiAkun, JSON.stringify(k.fixedTerlihat));
    await P(page, 'gulir', Math.min(300, Math.max(0, k.docH - k.H)));
    await page.waitForTimeout(150);
    const k2 = await P(page, 'kuis');
    const hdr = (await P(page, 'tes')).header;
    lap.cek('tes', `${id}: bar timer tetap menempel tepat di bawah header setelah halaman digulir`, k2.timer && Math.abs(k2.timer.y - hdr.b) <= 0.5, `atasBar=${k2.timer && k2.timer.y} bawahHeader=${hdr.b}`);
    // Kuis berjalan: dokumen tidak melebihi lebar layar NOMINAL di setiap soal (di 320 px baris Sebelumnya + Selanjutnya sempat 16 px terlalu lebar),
    // Submit Quiz tidak membungkus teks, dan kotak nomor aktif tidak tertutup header + bar waktu setelah pindah soal.
    const u = L.ukuran(uk);
    const lebar = [], nomorTertutup = [];
    let kirimTinggi = null;
    for (let q = 0; q < 5; q++) {
      const nv = await P(page, 'kuisNav');
      lebar.push(nv.docW);
      if (nv.kirim) kirimTinggi = nv.kirim.h;
      await page.evaluate(() => { const b = [...document.querySelectorAll('button[\\@click^="selectAnswer"]')].find((x) => x.getBoundingClientRect().height > 0); b && b.click(); });
      await page.waitForTimeout(150);
      if (q < 4) {
        await P(page, 'gulir', 400);
        await page.waitForTimeout(150);
        await page.evaluate(() => [...document.querySelectorAll('button')].find((x) => /Selanjutnya/.test(x.textContent) && x.getBoundingClientRect().height > 0).click());
        await page.waitForTimeout(900);
        const n = await P(page, 'nomorKuis');
        if (!n || n.y < n.atas - 0.5) nomorTertutup.push({ soal: q + 2, ...n });
      }
    }
    lap.cek('tes', `${id}: kuis berjalan: dokumen tidak melebihi lebar layar nominal (${u.w} px) di kelima soal`, lebar.every((w) => w <= u.w), JSON.stringify(lebar));
    lap.cek('tes', `${id}: Submit Quiz tidak membungkus teks (tinggi ${kirimTinggi} px, <= 56)`, kirimTinggi !== null && kirimTinggi <= 56, `tinggi=${kirimTinggi}`);
    lap.cek('tes', `${id}: sesudah Selanjutnya kotak nomor aktif tidak tertutup header dan bar waktu`, nomorTertutup.length === 0, JSON.stringify(nomorTertutup));
    const ge = L.galatBaru(galat);
    lap.cek('tes', `${id}: tanpa galat JS baru`, ge.length === 0, ge.join(' | '));
    if (uk === '360x640') await foto(env, page, `kuis-berjalan-${uk}`);
    await ctx.close();
    aturUlang(env, 'alice@trilogika.id');
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: layar terkunci tanpa menunggu interval (M28). Jam digeser 60 detik dan interval 1 detik DIBEKUKAN (tidak pernah berdetak); hanya
// visibilitychange yang boleh memperbarui sisa waktu. Suite kunci (65 detik NYATA) tidak membedakan ini: sesudah dilepas interval 1 detik
// memperbaiki tampilan dalam <= 1 detik walau pendengar visibilitychange hilang.
// ----------------------------------------------------------------------------------------------------------------------------
async function suiteVisibilitas(env, lap) {
  if (!env.app) {
    console.log('LEWAT  [visibilitas] memerlukan --app (mengatur ulang peserta)');
    return;
  }
  for (const [kunci, email] of [['posttest_jalan', 'david@trilogika.id'], ['pretest_jalan', 'eve@trilogika.id']]) {
    aturUlang(env, email);
    const def = env.halaman[kunci];
    const ctx = await ctxDenganProbe(env.browser, env.base, '360x640', def.siapa);
    await ctx.addInitScript(() => {
      window.__off = 0;
      const nyata = Date.now.bind(Date);
      Date.now = () => nyata() + window.__off;
      const si = window.setInterval.bind(window);
      window.setInterval = (f, ms, ...a) => (ms === 1000 ? 0 : si(f, ms, ...a));
    });
    const page = await ctx.newPage();
    await page.goto(env.base + def.path, { waitUntil: 'load', timeout: 30000 });
    await L.tunggu(page);
    const baca = () => page.evaluate(() => { const e = document.querySelector('[x-text="formatTime(seconds)"]'); return e ? e.textContent.trim() : null; });
    const sebelum = await baca();
    await page.evaluate(() => { window.__off = 60000; document.dispatchEvent(new Event('visibilitychange')); });
    await page.waitForTimeout(150);
    const sesudah = await baca();
    const d = detik(sebelum) - detik(sesudah);
    lap.cek('visibilitas', `${kunci}: dibuka sesudah 60 detik, sisa waktu langsung turun 60 detik lewat visibilitychange (${sebelum} -> ${sesudah})`, Number.isFinite(d) && Math.abs(d - 60) <= 2, `selisih=${d} detik`);
    await ctx.close();
    aturUlang(env, email);
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: safe area (M09). Chromium biasa memberi env(safe-area-inset-*) = 0, jadi penghapusan env() tidak terdeteksi; CDP
// Emulation.setSafeAreaInsetsOverride memberi inset nyata (iPhone berponi: bawah 34, kiri/kanan 47 saat miring).
// ----------------------------------------------------------------------------------------------------------------------------
async function suiteAman(env, lap) {
  const buatSesi = async (uk, kunci, insets) => {
    const def = env.halaman[kunci];
    const ctx = await ctxDenganProbe(env.browser, env.base, uk, def.siapa);
    const page = await ctx.newPage();
    const cdp = await ctx.newCDPSession(page);
    try { await cdp.send('Emulation.setSafeAreaInsetsOverride', { insets }); } catch (e) { await ctx.close(); return null; }
    await page.goto(env.base + def.path, { waitUntil: 'load', timeout: 30000 });
    await L.tunggu(page);
    return { ctx, page };
  };
  const potret = { top: 47, left: 0, bottom: 34, right: 0 };
  const miring = { top: 0, left: 47, bottom: 21, right: 47 };

  let sesi = await buatSesi('390x844', 'video_yt_selesai', potret);
  if (!sesi) { console.log('LEWAT  [aman] Chromium ini tidak mendukung Emulation.setSafeAreaInsetsOverride'); return; }
  let { ctx, page } = sesi;
  let pad = await P(page, 'padding', '[data-bar-pelajaran]');
  lap.cek('aman', '390x844 (bawah 34): bar navigasi pelajaran memakai padding bawah area aman (>= 34 px)', pad && pad.bawah >= 34, JSON.stringify(pad));
  await page.locator('#tombol-materi').tap();
  await page.waitForTimeout(700);
  pad = await P(page, 'padding', '#menu-materi > div');
  lap.cek('aman', '390x844 (bawah 34): kartu panel menu memakai padding bawah area aman (>= 34 px)', pad && pad.bawah >= 34, JSON.stringify(pad));
  await ctx.close();

  for (const [kunci, email] of env.app ? [['posttest_jalan', 'david@trilogika.id'], ['pretest_jalan', 'eve@trilogika.id']] : []) {
    aturUlang(env, email);
    sesi = await buatSesi('390x844', kunci, potret);
    ({ ctx, page } = sesi);
    pad = await P(page, 'padding', '.kelas-bar-bawah');
    await P(page, 'gulir', 600);
    await page.waitForTimeout(150);
    const t2 = await P(page, 'tes');
    lap.cek('aman', `390x844 (bawah 34): bar kirim ${kunci} memakai padding bawah area aman (>= 34 px) dan tetap menempel di dasar`, pad && pad.bawah >= 34 && t2.barKirim && Math.abs(t2.barKirim.b - t2.H) <= 0.5, JSON.stringify({ pad, bawahBar: t2.barKirim && t2.barKirim.b, H: t2.H }));
    await ctx.close();
    aturUlang(env, email);
  }

  sesi = await buatSesi('812x375', 'video_yt_selesai', miring);
  ({ ctx, page } = sesi);
  pad = await P(page, 'padding', 'header');
  lap.cek('aman', '812x375 miring (kiri/kanan 47): header memberi ruang poni (padding kiri dan kanan >= 47 px)', pad && pad.kiri >= 47 && pad.kanan >= 47, JSON.stringify(pad));
  pad = await page.evaluate(() => { const e = document.querySelector('main [class*="pl-[env(safe-area-inset-left)]"]'); if (!e) return null; const c = getComputedStyle(e); return { kiri: parseFloat(c.paddingLeft), kanan: parseFloat(c.paddingRight) }; });
  lap.cek('aman', '812x375 miring (kiri/kanan 47): kolom utama memberi ruang poni (padding kiri dan kanan >= 47 px)', pad && pad.kiri >= 47 && pad.kanan >= 47, JSON.stringify(pad));
  await page.locator('#tombol-materi').tap();
  await page.waitForTimeout(700);
  pad = await P(page, 'padding', '#menu-materi > div');
  lap.cek('aman', '812x375 miring (kiri 47): kartu panel menu memberi ruang poni (padding kiri >= 47 px)', pad && pad.kiri >= 47, JSON.stringify(pad));
  await ctx.close();
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: tes di layar miring (640x360): header tidak menempel, bar waktu di top: 0, bar kirim tidak menempel
// ----------------------------------------------------------------------------------------------------------------------------
async function suiteTesMiring(env, lap) {
  for (const uk of ['640x360']) {
    if (env.ukuranDipilih && !env.ukuranDipilih.includes(uk)) continue;
    aturUlang(env, 'david@trilogika.id');
    const { ctx, page, galat } = await buka(env, uk, 'posttest_jalan');
    const id = `${uk} posttest_jalan`;
    const k = await P(page, 'kerangka');
    lap.cek('tes-miring', `${id}: header tidak sticky, dokumen bisa digulir, satu area gulir`, k.header.pos === 'static' && k.areaGulir <= 1 && k.kotakBersarang.length === 0, `header=${k.header.pos} areaGulir=${k.areaGulir}`);
    await P(page, 'gulir', 600);
    await page.waitForTimeout(150);
    const t = await P(page, 'tes');
    lap.cek('tes-miring', `${id}: bar waktu menempel di y=0 (header tidak memakan tinggi)`, t.barWaktu && t.barWaktu.pos === 'sticky' && Math.abs(t.barWaktu.y) <= 0.5, JSON.stringify(t.barWaktu));
    lap.cek('tes-miring', `${id}: bar kirim tidak menempel (tidak menutupi seperlima layar)`, t.barKirim && t.barKirim.pos === 'static', JSON.stringify(t.barKirim));
    const sk = await P(page, 'siapkanSentuh', SEL_OPSI, 4, 0.5);
    lap.cek('tes-miring', `${id}: pilihan dapat disentuh tanpa tertutup`, sk && sk.tepat, JSON.stringify(sk));
    const ge = L.galatBaru(galat);
    lap.cek('tes-miring', `${id}: tanpa galat JS baru`, ge.length === 0, ge.join(' | '));
    if (env.shots) await foto(env, page, `tes-miring-${uk}`);
    await ctx.close();
  }
}

// ----------------------------------------------------------------------------------------------------------------------------
// Suite: kunci (layar HP terkunci 1 menit lalu dibuka: sisa waktu benar, jawaban utuh). Seluruh JS halaman dihentikan lewat CDP
// Debugger.pause selama --secs detik NYATA (jam dinding dan jam server terus berjalan), setara HP terkunci yang membekukan tab.
// ----------------------------------------------------------------------------------------------------------------------------
const TARGET_KUNCI = {
  post: { kunci: 'posttest_awal', email: 'student1@trilogika.id', mulai: /Mulai Post-Test/, sel: '[x-text="formatTime(seconds)"]', nama: 'Post-Test' },
  pre: { kunci: 'pretest_awal', email: 'student2@trilogika.id', mulai: /Mulai Pre-Test/, sel: '[x-text="formatTime(seconds)"]', nama: 'Pre-Test' },
  kuis: { kunci: 'kuis_awal', email: 'alice@trilogika.id', mulai: /Mulai Quiz/, sel: '[x-text="formatTime(remainingTime)"]', nama: 'Kuis' },
};
const detik = (s) => { const m = /(\d+):(\d\d)/.exec(s || ''); return m ? +m[1] * 60 + +m[2] : null; };

async function bacaKunci(page, sel, kuis) {
  return page.evaluate(([s, kuis]) => {
    const t = document.querySelector(s);
    const teks = document.body.innerText;
    const cnt = kuis ? /(\d+)\s*\/\s*(\d+)\s*terjawab/.exec(teks) : /(\d+)\s*\/\s*(\d+)\s*soal dijawab/.exec(teks);
    const dipilih = kuis ? document.querySelectorAll('button[\\@click^="selectAnswer"].ring-indigo-600').length
      : document.querySelectorAll('button[wire\\:click^="selectOption"][aria-pressed="true"]').length;
    return { jam: t ? t.textContent.trim() : null, hitung: cnt ? `${cnt[1]}/${cnt[2]}` : null, dipilih };
  }, [sel, !!kuis]);
}

async function suiteKunci(env, lap) {
  if (!env.app) { console.log('LEWAT  [kunci] memerlukan --app (mengubah data peserta lalu mengaturnya ulang)'); return; }
  const detikKunci = env.detikKunci;
  for (const nama of env.targetKunci) {
    const T = TARGET_KUNCI[nama];
    const kuis = nama === 'kuis';
    const id = `360x640 ${T.nama} layar terkunci ${detikKunci} dtk`;
    aturUlang(env, T.email);
    const { ctx, page, galat } = await buka(env, '360x640', T.kunci);
    try {
      await page.getByRole('button', { name: T.mulai }).first().tap();
      await page.waitForSelector(T.sel, { timeout: 20000 });
      await page.waitForTimeout(1200);
      // Jawab 3 soal. Tes: tiga soal pertama; kuis: satu soal per layar, lalu Selanjutnya.
      for (let q = 0; q < 3; q++) {
        if (kuis) {
          await page.locator('button[\\@click^="selectAnswer"]').filter({ visible: true }).first().tap();
          await page.waitForTimeout(400);
          if (q < 2) await page.getByRole('button', { name: /Selanjutnya/ }).first().tap();
          await page.waitForTimeout(400);
        } else {
          const s = await P(page, 'siapkanSentuh', SEL_OPSI, q * 4, 0.5);
          await page.touchscreen.tap(s.cx, s.cy);
          await page.waitForTimeout(500);
        }
      }
      await page.waitForTimeout(6500); // simpan otomatis (poll 5 dtk) dan balasan server
      const sebelum = await bacaKunci(page, T.sel, kuis);
      const t0 = Date.now();
      await page.evaluate((s0) => { window.__naif = s0; window.__detak = 0; setInterval(() => { window.__naif--; window.__detak++; }, 1000); }, detik(sebelum.jam));
      const cdp = await ctx.newCDPSession(page);
      await cdp.send('Debugger.enable');
      await cdp.send('Debugger.pause');
      await jeda(detikKunci * 1000);
      await cdp.send('Debugger.resume');
      await cdp.send('Debugger.disable');
      await page.evaluate(() => { document.dispatchEvent(new Event('visibilitychange')); window.dispatchEvent(new Event('pageshow')); window.dispatchEvent(new Event('focus')); });
      await page.waitForTimeout(1200);
      const buka1 = await bacaKunci(page, T.sel, kuis);
      const lewat = Math.round((Date.now() - t0) / 1000);
      const naif = await page.evaluate(() => ({ naif: window.__naif, detak: window.__detak }));
      const seharusnya = detik(sebelum.jam) - lewat;
      const selisih = detik(buka1.jam) - seharusnya;
      lap.cek('kunci', `${id}: JS benar-benar beku selama kunci (detak ${naif.detak}, hitung-mundur naif akan menampilkan ${naif.naif})`, naif.detak <= Math.max(2, Math.round(detikKunci * 0.1)), JSON.stringify(naif));
      lap.cek('kunci', `${id}: sisa waktu benar saat dibuka (tampil ${buka1.jam}, seharusnya ${Math.floor(seharusnya / 60)}:${String(seharusnya % 60).padStart(2, '0')}, selisih ${selisih} dtk)`, Math.abs(selisih) <= 2, `tampil=${buka1.jam} seharusnya=${seharusnya}dtk selisih=${selisih}dtk (waktu dinding ${lewat} dtk)`);
      lap.cek('kunci', `${id}: jawaban utuh di layar (${sebelum.hitung} -> ${buka1.hitung}, terpilih ${sebelum.dipilih} -> ${buka1.dipilih})`, sebelum.hitung === buka1.hitung && sebelum.dipilih === buka1.dipilih && sebelum.dipilih >= 1, JSON.stringify({ sebelum, sesudah: buka1 }));
      await page.waitForTimeout(7000); // satu siklus simpan otomatis/poll sesudah dibuka
      const poll = await bacaKunci(page, T.sel, kuis);
      lap.cek('kunci', `${id}: sesudah satu siklus poll waktu dan jawaban tetap benar (${poll.jam}, ${poll.hitung})`, poll.hitung === sebelum.hitung && Math.abs(detik(poll.jam) - (detik(sebelum.jam) - Math.round((Date.now() - t0) / 1000))) <= 3, JSON.stringify(poll));
      // Jawaban di server utuh: muat ulang dan baca keadaan dari server.
      await page.reload({ waitUntil: 'load' });
      await L.tunggu(page, 1200);
      const server = await bacaKunci(page, T.sel, kuis);
      lap.cek('kunci', `${id}: jawaban tersimpan di server (muat ulang: ${server.hitung}, terpilih ${server.dipilih})`, server.hitung === sebelum.hitung, JSON.stringify(server));
      const ge = L.galatBaru(galat);
      lap.cek('kunci', `${id}: tanpa galat JS baru`, ge.length === 0, ge.join(' | '));
    } finally {
      await ctx.close();
      aturUlang(env, T.email);
    }
  }
}


// ----------------------------------------------------------------------------------------------------------------------------
// Suite: tes di desktop (>= lg): ukuran lama utuh, kecuali bulatan yang tidak lagi gepeng (T2, berlaku di semua ukuran)
// ----------------------------------------------------------------------------------------------------------------------------
async function suiteTesDesktop(env, lap) {
  for (const uk of env.ukuranDesktop) {
    aturUlang(env, 'david@trilogika.id');
    const { ctx, page, galat } = await buka(env, uk, 'posttest_jalan');
    const id = `${uk} posttest_jalan`;
    const t = await P(page, 'tes');
    lap.cek('tes-desktop', `${id}: bulatan pilihan 20x20 dan nomor soal 24x24 (bug gepeng yang sama diperbaiki juga di desktop)`, t.bulat && t.bulat.w === 20 && t.bulat.h === 20 && t.nomor && t.nomor.w === 24 && t.nomor.h === 24, JSON.stringify({ bulat: t.bulat, nomor: t.nomor }));
    lap.cek('tes-desktop', `${id}: pilihan tetap 14 px (text-sm) dan tanpa tinggi minimum HP`, t.opsi1.fontSize === '14px' && t.opsi1.minH !== '48px', JSON.stringify(t.opsi1));
    lap.cek('tes-desktop', `${id}: bar waktu bentuk lama (kotak bersudut, > 44 px) dan tanpa "terjawab" di bar waktu`, t.barWaktu && t.barWaktu.pos === 'sticky' && t.barWaktu.h > 44 && !/terjawab/.test(t.teksBarWaktu || '') && t.terjawabDiBar === null, JSON.stringify({ bar: t.barWaktu, teks: t.teksBarWaktu }));
    lap.cek('tes-desktop', `${id}: header tetap 64 px tidak sticky`, t.header.pos === 'static' && Math.abs(t.header.h - 64) <= 0.5, JSON.stringify(t.header));
    const ge = L.galatBaru(galat);
    lap.cek('tes-desktop', `${id}: tanpa galat JS baru`, ge.length === 0, ge.join(' | '));
    await ctx.close();
  }
  if (!env.app) return;
  for (const uk of env.ukuranDesktop) {
    aturUlang(env, 'alice@trilogika.id');
    const { ctx, page } = await buka(env, uk, 'kuis_awal');
    await page.getByRole('button', { name: /Mulai Quiz/ }).first().click();
    await page.waitForSelector('[data-timer-kuis]', { timeout: 20000 });
    await page.waitForTimeout(900);
    const k = await P(page, 'kuis');
    lap.cek('tes-desktop', `${uk} kuis_awal: timer kuis tetap kartu melayang di kanan atas (fixed, 16 px dari atas dan kanan)`, k.timer && k.timer.pos === 'fixed' && Math.abs(k.timer.y - 16) <= 0.5 && Math.abs((k.W - k.timer.r) - 16) <= 1.5, JSON.stringify({ timer: k.timer, W: k.W }));
    await ctx.close();
    aturUlang(env, 'alice@trilogika.id');
  }
}

const SUITES = {
  kerangka: suiteKerangka,
  bar: suiteBar,
  menu: suiteMenu,
  miring: suiteMiring,
  putar: suitePutar,
  tes: suiteTes,
  'tes-miring': suiteTesMiring,
  'tes-desktop': suiteTesDesktop,
  visibilitas: suiteVisibilitas,
  aman: suiteAman,
  kunci: suiteKunci,
  desktop: suiteDesktop,
};

(async () => {
  const a = L.parseArgs();
  const base = (a._[0] || '').replace(/\/$/, '');
  if (!/^https?:\/\//.test(base)) {
    console.error('Pakai: SANDI_UJI=... node e2e.cjs <BASE_URL> [--suite ...] [--urls berkas] [--out dir] [--app dir] [--banding URL] [--izinkan k1,k2]');
    process.exit(2);
  }
  if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(base)) {
    console.error('Ditolak: harness ini hanya untuk server lokal (127.0.0.1 atau localhost) dengan database uji.');
    process.exit(2);
  }
  L.sandi();
  const urls = a.urls || path.join(os.tmpdir(), 'l16a-urls.json');
  const pilihan = a.suite ? String(a.suite).split(',') : Object.keys(SUITES);
  const ukuranDipilih = a.sizes ? String(a.sizes).split(',') : null;
  const semuaHp = ['320x568', '360x640', '390x844'];
  const env = {
    base,
    halaman: L.muatHalaman(urls),
    out: a.out || path.join(os.tmpdir(), 'l16a-bukti'),
    app: a.app || null,
    banding: a.banding ? String(a.banding).replace(/\/$/, '') : null,
    izinkan: a.izinkan ? String(a.izinkan).split(',') : [],
    shots: !!a.shots,
    halamanDipilih: a.halaman ? String(a.halaman).split(',') : null,
    ukuranDipilih,
    ukuranHp: (ukuranDipilih || semuaHp).filter((u) => semuaHp.includes(u)),
    ukuranDesktop: (ukuranDipilih || UKURAN_DESKTOP).filter((u) => UKURAN_DESKTOP.includes(u)),
    detikKunci: a.detik ? parseInt(a.detik, 10) : 65,
    targetKunci: a.kunci ? String(a.kunci).split(',') : ['post', 'pre', 'kuis'],
  };
  env.browser = await L.bukaBrowser();
  const lap = new Laporan(!!a.verbose);
  try {
    for (const nama of pilihan) {
      if (!SUITES[nama]) throw new Error(`suite tak dikenal: ${nama} (pilih: ${Object.keys(SUITES).join(', ')})`);
      console.log(`\n=== suite ${nama} ===`);
      const awal = lap.hasil.length;
      await SUITES[nama](env, lap);
      const sub = lap.hasil.slice(awal);
      console.log(`--- ${nama}: ${sub.filter((h) => h.lulus).length}/${sub.length} lulus`);
    }
  } finally {
    await env.browser.close();
  }
  fs.mkdirSync(env.out, { recursive: true });
  fs.writeFileSync(path.join(env.out, 'hasil.json'), JSON.stringify({ base, waktu: new Date().toISOString(), hasil: lap.hasil }, null, 1));
  const gagal = lap.gagal;
  console.log(`\nRINGKASAN: ${lap.hasil.length - gagal.length}/${lap.hasil.length} pemeriksaan lulus. Hasil: ${path.join(env.out, 'hasil.json')}`);
  if (gagal.length) {
    console.log('GAGAL:');
    for (const g of gagal) console.log(`  [${g.suite}] ${g.nama} :: ${g.detail}`);
    process.exit(1);
  }
})().catch((e) => { console.error('e2e GAGAL:', e.stack || e.message); process.exit(1); });
