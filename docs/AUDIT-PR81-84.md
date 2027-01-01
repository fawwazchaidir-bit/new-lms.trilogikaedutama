# Audit PR #81–#84

Tanggal: 1 Jan 2027 · `main` awal `9ad934c` · produksi `f86ff86` · pemilik meminta: "audit, kalau oke langsung merge".

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** atas **gabungan keempat PR** | **8.359 lulus, 0 gagal**. 1 test dilewati karena butuh non-root (izin berkas); test itu tetap berjalan di CI GitHub |
| Build gabungan (dibangun ulang dari awal) | identik dengan yang di-commit |
| CI GitHub tiap PR | hijau |
| Konflik antar PR | tidak ada |

## #81 — L-8 email: "Pendaftaran terkonfirmasi" dengan kwitansi FMS (merge `2462297`)
- **Perilaku produksi setelah deploy: tidak berubah.** Saklar `FMS_RECEIPT_EMAIL_ENABLED` bawaan **mati**. Saat mati, planner langsung kembali tanpa kueri, dan kedua email lama (Bukti Pembayaran dan Pendaftaran) terkirim persis seperti sekarang.
- **Tabel baru:**
  - `receipt_emails` (migrasi aditif, tanpa FK; `HapusAkunAman` tidak terpengaruh);
  - panel admin baru kosong; cron belum dipasang.
- **Kode uang D3 tidak berubah.** `CheckoutService` hanya diubah di `notifyEnrollment` dan `sendPaymentNotifications`, yang dipanggil **setelah** transaksi DB commit.
- **Diverifikasi:**
  - tidak ada email ganda (unik per transaksi, lease, kunci);
  - unduhan PDF FMS aman (URL dari config, tanpa redirect, batas 2 MiB, wajib `%PDF-`, nomor kwitansi dicocokkan, tanpa log data pribadi);
  - panel admin hanya untuk admin; `#[Locked]`.

**Wajib sebelum saklar dinyalakan (MAJOR, bukan penghalang merge):**
1. **Celah pembeli tanpa email.** Baris yang gagal permanen sebelum konfirmasi terkirim (misalnya `KELAS_HILANG`, atau 6 kali gagal kirim) tidak jatuh ke email lama. Perbaikan: panggil `FmsReceiptEmailLegacyFallback` bila `confirmation_sent_at` kosong.
2. **Saklar menyala tanpa cron berarti pembeli tidak menerima email**, dan tidak ada alarm. Pasang cron lebih dulu, plus pemantauan.
3. **Endpoint PDF FMS** (`GET /api/integration/v1/lms-sales/{id}/pdf`, scope `lms-sales:read`) **belum ada di kontrak LMS–FMS v1**. Perlu amandemen kontrak, dan FMS harus menyediakan endpoint itu.

MINOR: test dokumen lama "diakali" (baris cron di dalam tabel, nama migrasi tanpa "fms", saklar di `config/services.php`); email bergantung pada `APP_URL` https. Perlu disetujui pemilik.

## #82 — L-20 Kebijakan Privasi
- Teks **identik kata per kata** dengan teks yang disetujui. Bedanya hanya komentar dibuang, tanggal diisi, dan `S**i R*****i` di-escape supaya tidak menjadi huruf tebal.
- Render aman (`Str::markdown`: `html_input=strip`, `allow_unsafe_links=false`; tautan luar `noopener`). Urutan sumber: berkas, lalu env, lalu "sedang disiapkan". Rute dan nama `privacy` tetap, canonical ada, tanpa noindex.
- Checkout dan Daftar: satu baris persetujuan, tanpa perubahan validasi. Footer frontend kini mengarah ke `route('privacy')`.
- **Di luar spesifikasi (menurut PR, permintaan pemilik):** menu "Kebijakan Privasi" di navbar, label menu beranda diterjemahkan ke bahasa Indonesia, dan nama akun dipotong. Hanya label yang berubah; semua href tetap.
- **Pemilik:** tanggal di berkas tertulis "1 Januari 2027". Ubah ke tanggal rilis produksi bila berbeda.
- Commit tambahan `e20fc73` (setelah audit awal): `mb_substr` untuk inisial avatar. Diperiksa, aman.

## #83 — Alamat resmi (merge `87ce5b4`)
- Hanya `about.blade.php` dan footer frontend, menjadi "Grha Trilogika, Jl. Ontoseno No. 47, … Daerah Istimewa Yogyakarta 55291". Alamat lama sudah tidak ada lagi di views.

## #84 — CI hemat kuota (merge `513b81a`)
- PR hanya diuji di PHP 8.2; PHP 8.3 berjalan di push `main` dan run manual. YAML valid.
- `main` tidak punya branch protection, jadi tidak ada check wajib yang tertahan. Bila kelak diproteksi, wajibkan hanya `Tes (PHP 8.2)`.

## Merge (1 Jan 2027)

Sesuai permintaan pemilik ("kalau oke langsung merge"): #84 `513b81a`, #83 `87ce5b4`, #81 `2462297`, #82 `9f65c42`. #82 di-merge terakhir setelah commit tambahan `e20fc73` diperiksa dan CI GitHub-nya hijau. Kode `main` `9f65c42` identik dengan gabungan lokal yang diuji auditor.
