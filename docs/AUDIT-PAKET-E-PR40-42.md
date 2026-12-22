# Audit Paket E — PR #40 (E10), #41 (E9), #42 (E18)

Tanggal: 18 Des 2026 · Auditor: Claude · Basis: `main` 320ab37

| PR | Head | CI lokal (penuh) | Putusan |
|---|---|---|---|
| #40 E10 pengingat checkout | `db091fd` | 2.051 lulus | **Tahan** (1 BLOKER, 1 MAYOR) |
| #41 E9 hitung mundur & sisa kursi | `bc5cb47` | 2.050 lulus | **Layak merge** (2 MINOR boleh menyusul) |
| #42 E18 jumlah soal kuis | `cb7fd75` | 2.055 lulus | **Layak merge** |
| Gabungan main + #40 + #41 + #42 | — | 2.062 lulus | tanpa konflik |

Ketiganya dibangun dari `main` terbaru. Hanya #41 yang menyentuh `public/build`, jadi urutan merge bebas.

## 1. #42 — E18 jumlah soal acak per percobaan

Semua butir "Selesai bila" di `docs/INSTRUKSI-DEV-E18-JUMLAH-SOAL-KUIS.md` terpenuhi:

- Pengundian terjadi di dalam transaksi `startQuiz()`, hasilnya dikunci di `question_order`. Penilaian, validasi submit, dan pembahasan tetap membaca dari himpunan yang terkunci (C3-R1 tidak diubah).
- Soal yang belum dilihat didahulukan. Bila frekuensinya sama, urutannya acak. Mode tanpa acak mengikuti urutan bank. Test membuktikan lima percobaan (bank 100, N = 20) tanpa soal berulang.
- N kosong atau N ≥ bank: perilaku lama. Attempt lama tanpa `question_order` memakai seluruh bank. Soal yang dihapus setelah terkunci dilewati tanpa diganti.
- Admin melihat isian, ukuran bank, label "N dari M soal", dan validasi berbahasa Indonesia. Layar mulai kuis menampilkan N.
- Post-Test BNSP tidak tersentuh, dan test lama tidak diubah.

Catatan kecil (tidak perlu tindakan): `render()` admin sekarang memuat `modules.lessons` + `withCount('questions')` sekali per render. Ini lebih hemat dibanding query per modul sebelumnya.

## 2. #41 — E9 urgensi nyata

Sesuai bagian 8.3. Semua angka berasal dari admin (`next_batch_at`, `seats_left`, `promo_codes.end_date`). Tidak ada angka acak atau angka yang di-reset. Elemen hilang di server setelah tenggat lewat, dan di browser dihapus oleh JS saat hitungan mencapai nol. Sisa kursi tidak tampil lagi setelah tanggal batch lewat. Peserta yang sudah terdaftar tidak melihat elemen ini.

MINOR (boleh di PR ini atau menyusul):
- **E9-1.** Bila `seats_left = 0`, halaman menampilkan "Sisa 0 kursi" sementara tombol beli tetap aktif. Pembeli membaca ini sebagai kontradiksi. Saran: saat 0 tampilkan "Kursi batch ini penuh — daftar untuk batch berikutnya", atau sembunyikan. Jangan memblokir pembelian e-learning.
- **E9-2.** Dengan `?promo=KODE`, hitung mundur promo yang sama bisa muncul dua kali (di kartu harga dan di kartu promo). Saran: lewati kartu promo yang kodenya sama dengan promo yang sedang diterapkan.

## 3. #40 — E10 pengingat checkout ditinggalkan

Yang sudah benar:
- Mengikuti pola D1: dry-run, batas per eksekusi, jeda, dan backpressure antrean.
- Penanda per tahap ditulis dalam transaksi yang sama dengan job (`beforeCommit`), sehingga idempoten.
- `shouldSend` memeriksa ulang status saat job dijalankan.
- Transaksi `needs_review_at` (D3) dan invoice perusahaan (E15) dikecualikan.
- Kode uang D3 tidak disentuh, dan cron tidak dijadwalkan di PR.

### E10-1 — BLOKER: tahap 24 jam tidak punya batas umur, sehingga run pertama di produksi mengirim email ke semua transaksi pending lama

Syarat tahap kedua hanya `created_at <= sekarang − 24 jam` dan `checkout_reminded_24h_at IS NULL`. Transaksi pending di LMS tidak pernah ditutup otomatis: baru ditandai `expired` bila pembeli checkout ulang atau admin menyinkronkan. Akibatnya semua transaksi pending sejak awal LMS memenuhi syarat. Begitu cron dipasang, email "Pembayaran untuk … belum selesai" akan terkirim ke seluruh riwayat itu (25 per eksekusi, sampai habis). Ini termasuk orang yang meninggalkan checkout berbulan-bulan lalu.

Terbukti dengan test reproduksi: transaksi pending berumur 200 hari langsung menerima pengingat.

Perbaikan:
- Batasi tahap kedua ke jendela tertutup, misalnya `created_at` antara 24 dan 48 jam lalu (konstanta, satu sumber).
- Tambahkan test: transaksi berumur 3 hari dan 200 hari tidak menerima pengingat, baik lewat perintah maupun lewat `shouldSend`.

### E10-2 — MAYOR: pengingat terkirim ke orang yang sudah membeli kursus/bundle yang sama

Kandidat tidak memeriksa apakah pembeli sudah punya akses atau transaksi lain untuk produk yang sama. Kasus nyata:
- pembeli membayar lewat transaksi yang lebih baru;
- didaftarkan manual oleh admin;
- membeli lewat web utama atau kode alumni.

Transaksi pending lamanya tetap ada, lalu ia menerima email "pembayaran belum selesai". Email semacam ini memicu chat komplain dan bisa berujung pada pembayaran ganda.

Terbukti dengan test reproduksi: pengguna dengan transaksi lunas yang lebih baru dan enrollment aktif tetap menerima pengingat.

Perbaikan (di query kandidat **dan** di `shouldSend`):
- lewati bila pengguna punya enrollment aktif untuk kursus itu. Untuk bundle: transaksi bundle yang lunas;
- lewati bila ada transaksi lain milik pengguna untuk kursus/bundle yang sama yang dibuat lebih baru (status apa pun), sehingga hanya transaksi terakhir yang diingatkan;
- tambahkan test untuk ketiga kasus di atas.

Setelah perbaikan, jalankan `checkout:remind-abandoned --dry-run` di produksi sebelum memasang cron. Angka yang wajar adalah puluhan, bukan ratusan.

## 4. Urutan yang disarankan

1. Merge #42 dan #41 sekarang. E9-1/E9-2 boleh menyusul di PR kecil sebelum rilis gabungan.
2. Developer memperbaiki E10-1 dan E10-2 di #40, lalu auditor mengaudit ulang.
3. Checklist rilis gabungan ditambah:
   - migrasi `lessons.quiz_questions_per_attempt` dan `transactions.checkout_reminded_*`;
   - dry-run E10 di produksi;
   - cron `checkout:remind-abandoned` dipasang pemilik setiap 15–30 menit.

## 5. Audit ulang (19 Des 2026)

| PR | Head baru | CI lokal | Putusan |
|---|---|---|---|
| #40 E10 | `d6dd3c1` | 2.055 lulus | **Layak merge** |
| #41 E9 | `458a1d6` | 2.051 lulus | **Layak merge** |
| #42 E18 | `cb7fd75` (tidak berubah) | 2.055 lulus | **Layak merge** |
| Gabungan main + ketiganya | — | 2.067 lulus | tanpa konflik |

- **E10-1 SELESAI.** Aturan kelayakan dipindah ke `App\Support\CheckoutReminderEligibility`, satu sumber yang dipakai perintah dan `shouldSend`. Tahap 1 berlaku untuk transaksi berumur 1–24 jam, tahap 2 untuk 24–48 jam. Test reproduksi auditor membuktikan transaksi berumur 72 jam dan 200 hari tidak menerima email.
- **E10-2 SELESAI.** Pengingat dilewati bila:
  - pembeli punya enrollment yang masih memberi akses (`grantsAccess`), atau
  - ada transaksi bundle lunas, atau
  - ada transaksi lebih baru untuk produk yang sama, berstatus apa pun.

  Hanya transaksi terakhir yang diingatkan. `shouldSend` memeriksa ulang saat job berjalan, sehingga enrollment yang terbentuk setelah job masuk antrean ikut membatalkan pengiriman. Kelima skenario ini dibuktikan dengan test reproduksi auditor (tidak di-commit).
- **E9-1 SELESAI.** Bila `seats_left = 0`, angka kursi disembunyikan dan tombol beli tetap aktif (ada test).
- **E9-2 SELESAI.** Test membuktikan promo yang sedang diterapkan hanya punya satu hitung mundur, karena kartu promo dengan kode yang sama tidak tampil.

Catatan rilis: sebelum memasang cron `checkout:remind-abandoned`, jalankan dulu `--dry-run` di produksi. Dengan jendela 1–48 jam, angkanya seharusnya kecil (kira-kira jumlah checkout yang ditinggalkan dalam dua hari terakhir).
