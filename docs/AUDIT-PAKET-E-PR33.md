# Audit PR #33 (E16) — Layar "Menunggu pembayaran" Virtual Account

**Tanggal:** 17 Des 2026
**Head:** `fe0b06c` (tertinggal 10 commit dari `main` `83380d0`). Spesifikasi: `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md` bagian 8.11.

**Cara audit:** CI lokal pada gabungan `main` + #33 (konflik diselesaikan dengan mempertahankan keduanya, `public/build` dibangun ulang), plus tinjauan kode baris per baris.

## 1. Ringkasan

| Hal | Hasil |
|---|---|
| CI lokal (main + #33) | **1.904 lulus, 0 gagal** |
| Logika uang D3 | Tidak berubah. Hanya ada fungsi baru `fetchMidtransStatusCached`. Pelunasan tetap lewat `handlePaymentSuccess` → `applyGatewayStatus` |
| Test lama | Tidak ada yang diubah (21 test baru) |
| Keamanan data | Hanya pemilik/admin. JSON status tidak memuat nomor VA atau nominal. Nilai dari Midtrans disaring (hanya angka/huruf) |
| Beban API Midtrans | Cache 60 detik per transaksi, dipakai bersama polling dan muat ulang. Kondisi normal sekitar 1 panggilan/menit per transaksi |
| Pembayaran QRIS, kartu, gerai, paylater | Tidak memakai layar ini, dan alurnya tidak berubah |
| **Putusan** | **Merge setelah 2 perbaikan MAJOR** + gabung `main` |

## 2. Temuan yang wajib diperbaiki

**E16-1 MAJOR — Endpoint status bisa melunasi transaksi Rp 0 tanpa centang "e-learning mandiri".**
- `GET /checkout/menunggu/{kode}/status?check=1` memanggil `handlePaymentSuccess()` langsung (`WaitingPaymentController.php:91,129`). Untuk transaksi Rp 0 (promo 100%), fungsi itu melunasi transaksi tanpa bertanya ke Midtrans.
- Penjaga persetujuan dari audit E1-3 hanya ada di `CheckoutController::success()`, sehingga celah yang sudah ditutup terbuka lagi lewat jalur baru ini.
- **Perbaikan:**
  - di `show()` dan `status()`, transaksi dengan nominal ≤ 0 diarahkan ke halaman pembayaran dan **tidak pernah** memanggil `handlePaymentSuccess`;
  - tambah test.

**E16-2 MAJOR — Midtrans lambat/putus menyebabkan error 500 dan memperberat beban.**
- `fetchMidtransStatusCached()` tidak menangkap galat koneksi dan memakai timeout bawaan 30 detik.
- Saat Midtrans gangguan:
  - halaman menunggu bayar dan polling menampilkan error 500;
  - tidak ada yang di-cache, jadi setiap polling dari setiap tab memanggil Midtrans lagi;
  - setiap panggilan menahan worker PHP hingga 30 detik.
- **Perbaikan:**
  - tangkap `\Throwable` hanya di fungsi pembungkus ini, catat log, simpan penanda "gagal" sebentar, dan kembalikan null (tampilan ramah);
  - pakai timeout pendek (5–10 detik) untuk pembungkus ini saja, supaya jalur D3 tidak berubah;
  - tambah test dengan `ConnectionException`.

## 3. Disarankan (boleh di PR yang sama)

- **Tautan dengan kode lama** (pembeli membayar dari tab lama setelah promo diganti) menampilkan VA kode terbaru atau "tagihan belum terbentuk", dan tombol "Cek Status" tidak memeriksa kode lama. Uang tetap aman, karena pelunasan lewat webhook kode lama (D3). Arahkan ke halaman pembayaran dengan penjelasan.
- **Polling tidak melaporkan "berakhir"** bila hanya Midtrans yang tahu VA sudah kedaluwarsa (webhook kedaluwarsa terlewat).
- **Batas laju rute status** memakai penghitung yang sama dengan unduhan bukti pembayaran (E7). Beri prefix tersendiri, mis. `throttle:60,1,waiting-status`.
- **Bila `expiry_time` dari Midtrans kosong**, batas waktu dihitung dari waktu order dibuat + 24 jam dan bisa keliru. Sebaiknya hitung mundur disembunyikan.
- **Simpan ke cache hanya respons Midtrans yang memuat `transaction_status`.**

## 4. Konflik dengan `main`

#33 tertinggal 10 commit. Developer perlu `git merge origin/main`, lalu:
- **`.env.example`:** pertahankan `FINANCE_EMAIL` (E7) dan `CHECKOUT_VA_EMAIL_INSTRUCTION` (E16);
- **`routes/web.php`:** pertahankan rute `checkout.receipt` (E7) dan dua rute `checkout.waiting` (E16) dalam grup `auth` yang sama;
- **`public/build`:** bangun ulang (`composer install`, `php artisan view:clear`, `npm ci`, `npm run build`), jangan digabung manual.

Penggabungan ini sudah dicoba auditor: tidak ada bentrok makna dengan E7, dan penangan `onPending` E16 tetap utuh di halaman pembayaran.

## 5. Catatan rilis

- **`CHECKOUT_VA_EMAIL_INSTRUCTION=false` (bawaan)** sudah benar. Nyalakan hanya setelah E10 benar-benar mengirim instruksi VA lewat email.
- **E16 tidak butuh migrasi.**

---

## 6. Audit ulang setelah perbaikan (17 Des 2026)

**Head:** `84d6b41` (perbaikan `e3376f6`, lalu `main` `83380d0` digabung dan `public/build` dibangun ulang). **CI lokal: 1.919 lulus, 0 gagal.**

| Temuan | Status |
|---|---|
| E16-1 Rp 0 tanpa centang | **Diperbaiki.** Transaksi Rp 0 yang belum lunas diarahkan ke halaman pembayaran sebelum ada panggilan ke Midtrans atau `handlePaymentSuccess`. Ada test |
| E16-2 Midtrans lambat/putus | **Diperbaiki.** Timeout 8 detik dan penanganan galat hanya di pembungkus. Gangguan di-cache 30 detik, "tidak ditemukan" 15 detik. Jalur D3 identik dengan `main`. Ada test |
| Tautan kode lama | **Diperbaiki.** Diarahkan ke halaman pembayaran dengan penjelasan |
| Polling "berakhir" | **Diperbaiki.** VA yang kedaluwarsa menurut Midtrans dilaporkan berakhir walau database masih pending |
| Batas laju bersama | **Diperbaiki.** Prefix `waiting-status` tersendiri |
| `expiry_time` kosong | **Diperbaiki.** Catatan umum, tanpa hitung mundur palsu |
| Cache hanya respons valid | **Diperbaiki** |
| Status tak dikenal (mis. refund) masih menampilkan VA | Belum, NIT. Kecil kemungkinannya untuk VA |

Penggabungan `main` benar:
- `FINANCE_EMAIL` dan `CHECKOUT_VA_EMAIL_INSTRUCTION` keduanya ada;
- rute `checkout.receipt` dan `checkout.waiting(.status)` ada di grup `auth`;
- tidak ada isi E5/E7 yang hilang.

Test lama tidak diubah (hanya 2 berkas test baru).

**Putusan: siap merge.**
