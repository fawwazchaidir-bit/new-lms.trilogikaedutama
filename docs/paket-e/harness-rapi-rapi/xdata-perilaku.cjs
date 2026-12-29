#!/usr/bin/env node
// Rapi-rapi K1-K3: uji PERILAKU objek x-data akar Pre-Test dan Post-Test (jumlah terjawab, aria-pressed lokal, teks dialog kirim).
//
// Tes PHPUnit (RapiRapiTesAlpineTest) mengunci bunyi markup dan potongan JS; yang dijalankan di sini adalah JS-nya sendiri: objek x-data
// diambil dari berkas Blade apa adanya, lalu dipanggil dengan $wire dan elemen tiruan (tanpa DOM, tanpa peramban, tanpa basis data).
// Perilaku di peramban sungguhan (morph Livewire, jaringan lambat, pembaca layar) tetap perlu Chromium/HP nyata: unverified di sini.
//
// Pakai:  node docs/paket-e/harness-rapi-rapi/xdata-perilaku.cjs [--app <akar-repo>] [--mutan]
//   --mutan  juga menjalankan mutan JS kecil dan menampilkan mana yang TERDETEKSI oleh pemeriksaan perilaku (uji kepekaan harness).
// Kode keluar 0 bila semua pemeriksaan perilaku lulus (dan, dengan --mutan, semua mutan non-ekuivalen terdeteksi); 1 bila tidak.
const fs = require('fs');
const path = require('path');

const argumen = process.argv.slice(2);
const akar = path.resolve(argumen.includes('--app') ? argumen[argumen.indexOf('--app') + 1] : path.join(__dirname, '..', '..', '..'));
const BERKAS = {
  post: 'resources/views/livewire/classroom/post-test-player.blade.php',
  pre: 'resources/views/livewire/classroom/pre-test-player.blade.php',
};

function ambilXData(berkas, mutasi) {
  let sumber = fs.readFileSync(path.join(akar, berkas), 'utf8');
  if (mutasi) {
    if (!sumber.includes(mutasi[0])) throw new Error('mutasi tidak cocok: ' + mutasi[0]);
    sumber = sumber.replace(mutasi[0], mutasi[1]);
  }
  const awal = sumber.indexOf('x-data="{');
  const akhir = sumber.indexOf('}">', awal);
  if (awal < 0 || akhir < 0) throw new Error('x-data akar tidak ditemukan di ' + berkas);
  return sumber.slice(awal + 8, akhir + 1);
}

function bangun(objek, answers) {
  const $wire = { answers, $hook() { return () => {}; } };
  return new Function('$wire', 'return (' + objek + ')')($wire);
}

const el = (q, o) => ({ dataset: { q: String(q), o: String(o) } });
const T = {
  semua: 'Yakin ingin submit? PERINGATAN',
  kosong: ':n soal belum dijawab. Selama waktu masih ada, tes baru bisa dikirim setelah semua soal terjawab. PERINGATAN',
  habis: ':n soal belum dijawab. Waktu sudah habis: soal kosong tidak mendapat poin. Yakin ingin submit? PERINGATAN',
};
const tombol = { dataset: { konfirmasi: JSON.stringify(T) } };

function periksa(objek) {
  const gagal = [];
  const cek = (ket, ok) => { if (!ok) gagal.push(ket); };

  // K1: jumlah terjawab = jawaban server yang bukan null digabung pilihan lokal yang belum dibalas, tanpa hitung ganda.
  let d = bangun(objek, { 1: 5, 2: null, 3: 7 });
  cek('K1 server saja = 2 (null tidak dihitung)', d.terjawab() === 2);
  d.p = { 2: 9 }; cek('K1 pilihan lokal menambah soal 2 = 3', d.terjawab() === 3);
  d.p = { 1: 6 }; cek('K1 pilihan lokal pada soal yang sudah terjawab server tidak dihitung ganda = 2', d.terjawab() === 2);
  d.p = { 4: 1 }; cek('K1 pilihan lokal pada soal baru = 3', d.terjawab() === 3);
  cek('K1 tanpa jawaban = 0', bangun(objek, {}).terjawab() === 0);
  cek('K1 answers belum ada = 0 (tanpa galat)', bangun(objek, undefined).terjawab() === 0);

  // K3: aria-pressed: pilihan lokal (belum dibalas) mengalahkan nilai lama dari server.
  d = bangun(objek, { 1: 5 });
  cek('K3 server: opsi 5 pada soal 1 = true', d.dipilih(el(1, 5)) === true);
  cek('K3 server: opsi 6 pada soal 1 = false', d.dipilih(el(1, 6)) === false);
  d.p = { 1: 6 };
  cek('K3 lokal menang: opsi 6 = true', d.dipilih(el(1, 6)) === true);
  cek('K3 lokal menang: opsi 5 = false (nilai lama server tidak dibaca)', d.dipilih(el(1, 5)) === false);
  cek('K3 soal lain tetap dari server', bangun(objek, { 2: 8 }).dipilih(el(2, 8)) === true);

  // K2: teks dialog kirim menurut jumlah soal kosong SEKARANG dan waktu klien.
  d = bangun(objek, { 1: 5, 2: 6 });
  cek('K2 1 soal kosong, waktu ada = templat kosong', d.konfirmasi(tombol, 3) === T.kosong.replace(':n', 1));
  d.habis = true;
  cek('K2 waktu habis = templat habis', d.konfirmasi(tombol, 3) === T.habis.replace(':n', 1));
  cek('K2 waktu habis tidak menyebut "Selama waktu masih ada"', !d.konfirmasi(tombol, 3).includes('Selama waktu masih ada'));
  d.p = { 3: 1 };
  cek('K2 semua terjawab (lokal), waktu habis = templat semua', d.konfirmasi(tombol, 3) === T.semua);
  d.habis = false;
  cek('K2 semua terjawab, waktu ada = templat semua', d.konfirmasi(tombol, 3) === T.semua);
  d = bangun(objek, { 1: 5 });
  cek('K2 dua soal kosong menyebut angka 2', d.konfirmasi(tombol, 3).startsWith('2 soal belum dijawab'));
  return gagal;
}

// [nama, lama, baru, ekuivalen]. Ekuivalen = tidak mengubah perilaku, jadi TIDAK boleh terdeteksi.
const MUTAN = [
  ['K1 pilihan lokal dihitung ganda', "for (const q in this.p) s.add(q);", "for (const q in this.p) s.add('p' + q);", false],
  ['K1 jawaban null ikut dihitung', "if (a[q] !== null && a[q] !== undefined) s.add(q);", "s.add(q);", false],
  ['K1 abaikan jawaban server', "const a = $wire.answers || {};", "const a = {};", false],
  ['K1 abaikan pilihan lokal', "for (const q in this.p) s.add(q);", "", false],
  ['K1 tanpa cadangan answers (for-in atas undefined tidak melempar)', "const a = $wire.answers || {};", "const a = $wire.answers;", true],
  ['K3 pilihan lokal dibandingkan sebagai string', "el.dataset.o : s === Number(el.dataset.o);", "el.dataset.o : s === el.dataset.o;", false],
  ['K3 abaikan pilihan lokal', "return s === undefined ? ($wire.answers || {})[el.dataset.q] == el.dataset.o : s === Number(el.dataset.o);", "return ($wire.answers || {})[el.dataset.q] == el.dataset.o;", false],
  ['K3 jawaban server dibandingkan ketat (string vs angka)', "[el.dataset.q] == el.dataset.o : s", "[el.dataset.q] === el.dataset.o : s", false],
  ['K2 abaikan waktu habis', "(this.habis ? t.habis : t.kosong)", "t.kosong", false],
  ['K2 semua terjawab memakai < 0', "if (kosong <= 0) return t.semua;", "if (kosong < 0) return t.semua;", false],
  ['K2 :n tidak diganti', ".replace(':n', kosong)", "", false],
  ['K2 jumlah kosong = total', "const kosong = total - this.terjawab();", "const kosong = total;", false],
];

let kode = 0;
for (const [jenis, berkas] of Object.entries(BERKAS)) {
  const gagal = periksa(ambilXData(berkas));
  console.log(`${gagal.length ? 'GAGAL' : 'LULUS'}  ${jenis}: perilaku x-data` + (gagal.length ? '\n  - ' + gagal.join('\n  - ') : ''));
  if (gagal.length) kode = 1;
}
if (argumen.includes('--mutan')) {
  for (const [jenis, berkas] of Object.entries(BERKAS)) {
    for (const [nama, lama, baru, ekuivalen] of MUTAN) {
      let terdeteksi;
      try { terdeteksi = periksa(ambilXData(berkas, [lama, baru])).length > 0; } catch (e) { terdeteksi = true; }
      const baik = ekuivalen ? !terdeteksi : terdeteksi;
      console.log(`${baik ? 'ok   ' : 'GAGAL'}  ${jenis} mutan [${nama}]: ${terdeteksi ? 'terdeteksi' : 'lolos'}${ekuivalen ? ' (ekuivalen: memang tidak berubah perilaku)' : ''}`);
      if (!baik) kode = 1;
    }
  }
}
process.exit(kode);
