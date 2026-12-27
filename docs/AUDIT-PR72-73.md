# Audit PR #72 (L-17: notifikasi Midtrans, rekonsiliasi per jam, indikator) dan PR #73 (L-16c: kerangka umum, gambar, formulir di HP)

Tanggal: 26 Des 2026 · `main` @ `f24b4c5` · Kedua PR sudah memuat `main` dan **tidak menyentuh berkas yang sama**

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8**, gabungan `main` + #72 + #73 | **6.953 lulus, 0 gagal** |
| CI GitHub (masing-masing PR) | hijau |
| Migrasi | tidak ada |
| Test lama diubah | tidak ada (semua test baru) |
| Build | build ulang gabungan identik dengan yang di-commit |

**Putusan: keduanya layak merge.**

## A. #72 — L-17 (head `e3e8497`)

### Yang terbukti
- **Tanda tangan tetap diperiksa pertama** (403 untuk tanda tangan salah, apa pun `order_id`-nya).
- **Bukan kode LMS → 200 "Ignored"**, tanpa kueri DB dan tanpa panggilan ke Midtrans.
- **Kode LMS yang tidak ditemukan tetap 404.** Jalur kode lama (`transaction_codes`), 503, dan 500 tidak berubah.
- **Pola kode `^(?:TRX|BDL)-[A-Z0-9][A-Z0-9-]{0,45}\z`:**
  - berjangkar, dengan `\z` (tidak bisa dilewati newline), peka huruf besar-kecil, dan maksimal 50 karakter (batas Midtrans);
  - **auditor memeriksa seluruh riwayat repo:** semua format kode yang pernah dibuat LMS cocok. Ini mencakup `TRX-/BDL-{waktu}-{acak}`, akhiran promo lama `-P{waktu}`, dan ULID sekarang. **Tidak ada pembayaran LMS yang bisa terabaikan.**
- **Log "diabaikan":** tanpa `order_id` mentah dan tanpa IP, maksimal sekali per jam per `order_id`, dan kegagalan cache tetap menjawab 200.
- **Indikator kesehatan:**
  - disimpan sebagai berkas (`storage/app/private/midtrans/webhook-terakhir.txt`), bukan cache, sehingga tidak hilang oleh `optimize:clear`;
  - dicatat hanya untuk notifikasi sah dengan transaksi ditemukan;
  - hanya terlihat oleh pemegang Gate `keuangan.lihat`;
  - kueri tambahan hanya bila notifikasi terakhir lebih dari 7 hari.
- **Rekonsiliasi:**
  - tanpa `--ringkas`, keluaran identik dengan sebelumnya;
  - `--execute` tetap hanya meluluskan `lunas-cocok` lewat `applyGatewayStatus`;
  - peringatan (log + email) hanya pada jalur cron (`--ringkas --execute --yes`), ke `RECONCILE_NOTIFY_EMAIL` atau `FMS_REVIEW_NOTIFY_EMAIL`, maksimal sekali per kode/kategori/hari, dan email yang gagal tidak menghentikan rekonsiliasi.
- **Dokumen:**
  - `docs/ops/CRON-CPANEL.md` §14 memuat baris cron dengan `flock` (belum dipasang);
  - `docs/ops/MIDTRANS-DASHBOARD.md` memuat isian dua alamat beserta checklist rilis;
  - `.env.example` memuat `RECONCILE_NOTIFY_EMAIL`.
- **Kode uang D3 tidak tersentuh.** `isLmsCode` tidak menyentuh `Transaction::booted`.

### MINOR
1. Kombinasi `--ringkas` dengan `--after-id` membingungkan (urutan menurun). Cron tidak memakai `--after-id`.
2. Log "signature mismatch" (kode lama) mencatat `order_id` dan IP tanpa batas per jam. Tidak terjadi untuk website utama selama memakai Server Key yang sama (akun Midtrans sama).
3. Peringatan "diluluskan rekonsiliasi" bisa palsu bila cron jalan beberapa detik sebelum webhook tiba. Tidak berbahaya.
4. Email dikirim sinkron; SMTP yang macet bisa menahan satu kali jalan cron (tidak tumpang tindih karena `flock`).

### Untuk pemilik dan ops sebelum rilis
- Jalankan **dua kueri SELECT** di `docs/ops/MIDTRANS-DASHBOARD.md` §7. Kueri bagian 9 (kode yang tidak cocok pola) **harus kosong**.
- Isi **`RECONCILE_NOTIFY_EMAIL`** (atau pastikan `FMS_REVIEW_NOTIFY_EMAIL`) sebelum memasang cron.
- Pastikan `CACHE_STORE` produksi `database` atau `file`, dan `storage/app/private` bisa ditulis.
- Setelah rilis: klik **Test notification URL** di dashboard Midtrans; alamat LMS harus berhasil.
- Minta developer website utama menjawab 200 "diabaikan" untuk kode `TRX-`/`BDL-`.

## B. #73 — L-16c (head `d83968e`)

### Yang terbukti
- **Desktop (≥ 1024 px) tidak berubah:** aturan isian 16 px dan aturan HP lain ada di dalam `@media (max-width:1023.98px)`.
- **Tinggi layar:** `h-screen` + `supports-[height:100dvh]:h-[100dvh]` (dvh menang bila didukung). Preloader hilang saat `DOMContentLoaded` atau paling lambat 1,5 detik, dan tidak galat bila elemennya tidak ada.
- **Gambar:**
  - `<picture>` desktop-saja dengan cadangan GIF 1×1 di halaman masuk, daftar, dan hero beranda/tentang;
  - WebP 15–72 KB dengan `width`/`height`;
  - hero tidak lazy (`fetchpriority=high`), gambar di bawah lipatan lazy;
  - berkas asli tidak dihapus, dan alt tetap ada.
- **Formulir:** telepon `type=tel inputmode=tel autocomplete=tel`; daftar `new-password`; masuk tetap `current-password`. Validasi server tidak berubah.
- **Dashboard HP:** urutan diatur ulang; tidak ada isi yang hilang dan tidak ada komponen Livewire ganda.
- **Navbar:** "About" menuju `route('about')`. Label aksesibilitas ditambahkan.
- **Identitas:** `favicon.ico` sah (48×48), `apple-touch-icon` 180 px, `theme-color` lewat satu partial di semua 11 dokumen HTML.
- **Validasi sertifikat:**
  - PDF.js kini dibundel (versi tetap 5.4.149) dan CDN 3.11 hilang;
  - worker sama; render tajam (`devicePixelRatio` ≤ 3); batas `MAX_PIXELS`;
  - URL lewat `data-src` yang di-escape (lebih aman dari sebelumnya).
- **Viewer PDF kelas:** hanya pembagian chunk yang berubah, kodenya sama.
- **Tidak ada perubahan `app/`.**

### Temuan
1. **(MAJOR, mudah) Cadangan `vh` untuk aturan layar miring L-16a belum ditambahkan** (`resources/css/app.css` sekitar baris 418-420): `width: min(100%, calc(100dvh * 16 / 9))` dan `max-height: 100dvh` tanpa baris `vh` sebelumnya.
   - Di iOS < 15.4 atau Chrome < 108, saat HP dimiringkan, video kembali lebih tinggi dari layar.
   - Permintaan ini memang belum tertulis di instruksi (hanya dititipkan lewat pemilik). **Diputuskan masuk L-16b**, karena L-16b mengubah kelas dan membangun ulang CSS. Perbaikannya: `width: min(100%, calc(100vh * 16 / 9)); max-height: 100vh;` tepat sebelum dua baris dvh.
2. (MINOR) Urutan baca layar pembaca di dashboard HP tidak sama dengan urutan tampil (CSS `order`). Ada juga satu kartu khusus HP "Kelas prioritas" yang ditambahkan (D8/S7).
3. (MINOR) Aturan isian 16 px cukup kuat, sehingga akan mengecilkan isian HP yang kelak sengaja dibuat lebih besar. Saat ini tidak ada.
4. (MINOR) Gambar desktop retina sedikit kurang tajam (WebP terbesar 1440 px untuk kotak 900 px pada DPR 2) (S22).
5. L-16b akan bentrok di `public/build` dan `pdf-viewer.js`, sehingga perlu build ulang setelah menggabungkan `main`.

### Untuk diputuskan pemilik (`docs/paket-e/L16C-*.md`)

| ID | Isi | Saran auditor |
|---|---|---|
| S20 | Preloader berbenturan dengan `x-cloak`, sehingga layar bisa kosong sesaat bila JS lambat | Terima (maksimal 1,5 detik) |
| **S29** | Di HP, tombol "Jelajahi program baru" dan lainnya di dashboard turun ±4,6 layar, karena kartu "Lanjutkan belajar" didahulukan | **Terima untuk peserta aktif.** Nilai ulang dengan data GA4 setelah rilis; bisa ditambah tautan kecil "Jelajahi program" di atas |
| S1 | Tidak menambah isian telepon di halaman Daftar | Setujui |
| S3/S4 | Ikon "TE" merah marun baru untuk favicon/ikon layar utama; satu `theme-color` untuk semua layout | Setujui |
| S21 | Tombol menu avatar 32 px | Setujui (aksi sekunder) |
| S27 | `lang="en"` di halaman berbahasa Indonesia | Ubah ke `lang="id"` di PR rapi-rapi (SEO dan pembaca layar) |
| S9, S11–S13, S22–S28, S31 | Ditunda / sebagian ke L-16b | Setujui |

**Uji perangkat nyata** (iPhone + Android) tetap wajib sebelum rilis gabungan.

## C. Keputusan pemilik dan merge (26 Des 2026)

- Pemilik **menyetujui** semua butir A dan B sesuai saran auditor.
- Cadangan `vh` untuk aturan layar miring dan label tombol viewer PDF dimasukkan ke **instruksi L-16 §4.4 (L-16b)**.
- `lang="id"` (S27) dikumpulkan untuk PR rapi-rapi.
- #72 di-merge (`109cbea`) dan #73 di-merge (`498df0c`). Tree `main` identik dengan gabungan yang diuji (MySQL 8: 6.953 lulus).
