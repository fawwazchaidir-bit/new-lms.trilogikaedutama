# Panduan: Rilis aabe91d, lalu sambungkan Meta Pixel dan Google

Disusun 2 Jan 2027 · produksi sekarang `f86ff86` → rilis `aabe91d` (main; kode identik dengan yang lulus CI MySQL 8: 8.409 test)

Urutan **wajib**:
1. **Deploy rilis** (memuat halaman Kebijakan Privasi).
2. **Aktifkan Meta**.
3. **Sambungkan Google**.

Jangan menyalakan pixel sebelum langkah 1 selesai: banner cookie menautkan ke halaman Kebijakan Privasi.

**Aturan rahasia:** token Meta CAPI dan API secret GA4 **hanya** diketik langsung di `.env` server. Jangan ditempel ke chat, WhatsApp, atau dokumen.

---

## Bagian 1 — Deploy rilis aabe91d (±30 menit, di luar jam ramai)

> ✅ **SUDAH SELESAI (dicek auditor 2 Jan 2027):** produksi melayani `5e2a4ac`, yang kodenya identik dengan `aabe91d` (selisihnya hanya skrip deploy), dan `/kebijakan-privasi` sudah tayang lengkap. Bagian ini disimpan sebagai arsip; lanjut ke Bagian 2.

**Isi rilis** (sejak `f86ff86`):
- #80 rapi-rapi (tes di HP, berkas tugas lama, editor tanpa CDN);
- #81 email kwitansi FMS (saklar **mati**);
- #82 **Kebijakan Privasi**;
- #83 alamat resmi;
- #85–#89 bahasa Indonesia di tampilan;
- #90 pilihan bahasa (saklar **mati**).

**Teknis:** 1 migrasi aditif (tabel `receipt_emails`); 2 kunci `.env` baru yang keduanya bawaan `false` dan boleh tidak ditulis; vendor tidak berubah; `.htaccess` tidak berubah.

1. **Unggah** ke `~/rilis-aabe91d/` lewat File Manager cPanel. Isi folder: `0-migrasi-dulu.zip`, `1-app-kode.zip`, `2-vendor-baru.zip`, `3-public-aset.zip`, `4-htaccess-baru.txt`, `version.txt`, `SHA256SUMS`, `jalankan-rilis.sh`, `deploy-lms.sh`, `backup-lms.sh`, `validasi-env.php`.
2. **Terminal cPanel**, periksa sidik jari (semua baris harus `OK`):
   ```bash
   cd ~/rilis-aabe91d && sha256sum -c SHA256SUMS
   ```
3. **Jalankan rilis** dengan satu perintah. Skrip membuat cadangan, menjalankan migrasi, lalu memasang kode; ketik `ya` saat diminta. Bila ada pemeriksaan gagal, skrip berhenti sendiri dan kode lama dikembalikan.
   ```bash
   PHP_BIN=/usr/local/bin/ea-php82 bash ~/rilis-aabe91d/jalankan-rilis.sh aabe91d
   ```
   **Jangan** pakai `--hapus-aset-lama` di rilis ini. Aset build lama baru dihapus seminggu kemudian.
4. **Cek cepat:**
   - https://lms.trilogikaedutama.id/version.txt → `aabe91d`;
   - https://lms.trilogikaedutama.id/kebijakan-privasi → teks 12 bagian tampil (bukan "sedang disiapkan");
   - beranda, katalog, halaman program, login peserta, dan checkout sampai jendela Midtrans (jangan bayar);
   - panel admin → Pembayaran dan Users terbuka normal.

---

## Bagian 2 — Aktifkan Meta Pixel dan Conversions API (±20 menit)

Persiapan Meta sudah selesai: dataset `758391903238163`, token CAPI, domain terverifikasi, dan izin lalu lintas.

1. Buka https://business.facebook.com/events_manager2 → dataset **Trilogika Edutama Web** → tab **Uji peristiwa** → salin kode `TEST…`.
2. File Manager → `public_html/lms.trilogikaedutama.id/.env` → Edit. Isi baris berikut (baris lain jangan diubah):
   ```
   META_PIXEL_ID=758391903238163
   META_CAPI_TOKEN=<token yang sudah disimpan>
   META_TEST_EVENT_CODE=<kode TEST dari langkah 1>
   ```
3. Muat ulang konfigurasi:
   ```bash
   cd ~/public_html/lms.trilogikaedutama.id && /usr/local/bin/ea-php82 artisan config:clear
   ```
4. **Uji** di jendela Incognito, sambil membuka tab Uji peristiwa:
   1. buka halaman program → banner cookie muncul → klik **Setuju** → harus tampil **PageView** dan **ViewContent**;
   2. klik **Beli Kelas Sekarang** → harus tampil **InitiateCheckout**; lanjut ke Pembayaran, klik **Bayar**, jendela Midtrans terbuka → harus tampil **AddPaymentInfo**;
   3. pembelian nyata bernominal kecil oleh staf (misalnya dengan kode promo) → setelah lunas, **Purchase** tampil di tab **Server**;
   4. jendela Incognito baru → klik **Tolak** → DevTools → Network: tidak boleh ada permintaan ke `facebook.net`.
5. **Setelah lulus:** kosongkan `META_TEST_EVENT_CODE=` lalu jalankan lagi `config:clear`. Kalau tidak dikosongkan, event produksi hanya masuk ke mode uji.
6. **Rapikan di Meta:**
   - Setelan Bisnis → Domain → `trilogikaedutama.id` → **Hubungkan aset** → dataset Trilogika Edutama Web;
   - setelah Purchase pertama dari LMS masuk: Events Manager → **Konversi Khusus** → "Purchase LMS E-Learning" (event Purchase, URL berisi `lms.trilogikaedutama.id`).

---

## Bagian 3 — Google

### 3a. Google Search Console (agar LMS ditemukan di Google)
1. Buka https://search.google.com/search-console → **Tambahkan properti** → pilih **Domain** → isi `trilogikaedutama.id`.
   - Bila domain ini sudah ada (dipakai website utama), lewati ke langkah 3. Properti Domain otomatis mencakup `lms.trilogikaedutama.id`.
2. Salin kode **TXT** → cPanel → **Zone Editor** → Add Record → TXT → tempel → simpan → kembali ke Search Console → **Verifikasi**. DNS bisa butuh beberapa menit sampai beberapa jam.
3. **Inspeksi URL** → tempel `https://lms.trilogikaedutama.id/` → **Minta pengindeksan**. Ulangi untuk halaman program terpenting (Google membatasi sekitar 10 permintaan per hari).
4. **Sitemap:** LMS **belum** punya `sitemap.xml`; pekerjaan developer ada di Bagian 4. Setelah tersedia, kirim `https://lms.trilogikaedutama.id/sitemap.xml` di menu **Sitemap**.

### 3b. Google Analytics 4 (pengukuran kunjungan dan penjualan)
1. Buka https://analytics.google.com → **Admin**.
   - Pilih properti Trilogika yang sudah ada (bila website utama memakai GA4), atau **Buat properti** baru "Trilogika Edutama" (zona waktu Indonesia, mata uang IDR).
2. **Aliran data** → **Tambahkan aliran** → **Web** → URL `lms.trilogikaedutama.id`, nama "LMS" → buat → salin **ID Pengukuran** (`G-…`).
3. Di aliran yang sama: **Rahasia API Measurement Protocol** → **Buat** → beri nama "LMS server" → salin nilainya. Nilai ini **rahasia**.
4. `.env` LMS:
   ```
   GA4_MEASUREMENT_ID=G-XXXXXXXXXX
   GA4_API_SECRET=<rahasia dari langkah 3>
   ```
   Lalu jalankan `config:clear` seperti di Bagian 2.
5. **Uji:** buka halaman program di jendela Incognito → klik **Setuju** pada banner cookie → di GA4 buka **Laporan → Realtime**, kunjungan Anda harus muncul. Skrip Google juga hanya dimuat setelah "Setuju".
6. Setelah event `purchase` pertama muncul: Admin → **Peristiwa** → tandai `purchase` sebagai **peristiwa utama** (*key event*).
7. **Google Ads (opsional):** konversi Ads cukup **diimpor dari GA4** (Ads → Sasaran → Konversi → Impor → GA4 → `purchase`). `GOOGLE_ADS_ID` dan `GOOGLE_ADS_PURCHASE_LABEL` boleh dibiarkan kosong.

---

## Bagian 4 — Pekerjaan developer berikutnya untuk SEO (L-21, usulan)

- `sitemap.xml` dinamis (beranda, katalog, halaman program terbit, Tentang Kami, Pusat Bantuan, Kebijakan Privasi) dan baris `Sitemap:` di `robots.txt`;
- `og:image` per halaman program (thumbnail atau flyer) dan gambar bawaan merek, supaya tautan yang dibagikan di WhatsApp, Facebook, dan LinkedIn tampil dengan gambar;
- meta description untuk beranda dan katalog.

## Setelah semuanya aktif (pantau 2–3 hari)
- Meta: Events Manager → Ringkasan → domain `lms.trilogikaedutama.id` mulai muncul; EMQ event LMS sebaiknya di atas 6,1.
- GA4: Realtime dan laporan Akuisisi mulai terisi.
- H+7: hapus aset build lama (`app-CMawkduA.css`, `pdf-viewer-CHNONlNl.js`, dan dari rilis sebelumnya bila masih ada).
