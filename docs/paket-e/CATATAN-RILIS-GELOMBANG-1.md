# Catatan rilis Gelombang 1 (Paket E): E0, E11, E6, E1, E2, E3

Dokumen ini untuk orang yang men-deploy ke produksi. Isinya hanya hal yang perlu diketahui sebelum dan sesudah rilis; rincian
tiap item ada di deskripsi PR masing-masing (#24 s.d. #29) dan di `docs/AUDIT-PAKET-E-GELOMBANG-1.md`.

## 1. Urutan merge dan batas rilis

1. #30 (perbaikan tautan email `/classroom/{slug}` 404): berdiri sendiri, boleh lebih dulu.
2. #24 (E0) dan #25 (E11) ke `main`.
3. #26 (E6) → #27 (E1) → #28 (E2) → #29 (E3), berurutan, tiap lapis `npm run build` sudah di-commit (`public/build`).

**E6 dan E1 harus dirilis bersama.** Halaman program (E6) berkata "Tanpa perlu daftar akun dulu"; kalimat itu hanya benar bila
checkout tamu (E1) sudah aktif. Jangan deploy E6 tanpa E1. Hal yang sama untuk banner persetujuan (E2) bila `META_PIXEL_ID`
atau `GA4_MEASUREMENT_ID` diisi: isi ID hanya setelah lapis terkait terpasang.

## 2. Migrasi (semuanya ADITIF; ENUM `transactions.status` tidak diubah)

| Migrasi | Isi |
|---|---|
| `2026_12_17_100000_create_course_slug_redirects_table` | tabel pengalihan slug lama (E0) |
| `2026_12_17_110000_add_certification_fields_to_courses_table` | kolom tautan/harga sertifikasi BNSP (E11) |
| `2026_12_17_120000_add_is_bonus_to_lessons_table` | penanda pelajaran bonus (E6) |
| `2026_12_17_130000_add_guest_checkout_columns` | asal akun, persetujuan e-learning, atribusi, metode pilihan (E1) |
| `2026_12_17_130100_create_login_links_table` | tautan masuk email (hash token saja) (E1) |
| `2026_12_17_130200_add_ack_required_to_transactions` | penanda transaksi baru yang wajib persetujuan e-learning (audit E1-3) |
| `2026_12_17_140000_add_tracking_columns_to_transactions` | persetujuan cookie, penanda CAPI (E2) |
| `2026_12_17_150000_add_paid_at_to_transactions` | waktu lunas untuk `event_time` Purchase (audit E2) |
| `2026_12_17_150100_add_ga4_markers_to_transactions` | penanda kirim `purchase` GA4 (audit E3) |

Kode uang D3 (`applyGatewayStatus`, `applyOldCodePayment`, buku kode `transaction_codes`, penguncian baris, `needs_review_at`)
tidak diubah oleh satu pun perbaikan audit; tes D3/D11 tetap hijau tanpa diubah.

## 3. `.env` produksi

Nilai di bawah **diserahkan langsung kepada orang yang mengubah `.env` produksi**, bukan lewat chat, PR, atau dokumen.

| Kunci | Catatan |
|---|---|
| `APP_URL` | **Wajib `https://<domain-lms>`.** Sejak audit E1-1 semua URL absolut memakai nilai ini (bukan Host header). Salah isi = tautan masuk/atur kata sandi menuju domain yang salah. |
| `MIDTRANS_CARRY_METHOD` | Biarkan `false` sampai spike `enabled_payments` lolos (lihat `E1-SPIKE-ENABLED-PAYMENTS.md`). |
| `API_RESET_MAIL_MODE` | Tidak berpengaruh pada checkout tamu: email atur kata sandi tamu selalu jalur langsung (token berlaku 60 menit). |
| `META_PIXEL_ID`, `META_CAPI_TOKEN` | Kosong = tanpa banner, tanpa skrip, tanpa CAPI. |
| `META_CAPI_WITHOUT_CONSENT` | Bawaan `true` (keputusan pemilik E2-3). `false` = tanpa persetujuan tidak dikirim sama sekali. |
| `GA4_MEASUREMENT_ID`, `GA4_API_SECRET`, `GOOGLE_ADS_ID` | Kosong = tanpa Google Tag dan tanpa `purchase` server. |
| `PRIVACY_POLICY_TEXT` | Teks kebijakan privasi dari pemilik (disarankan dicek legal). Sejak L-20 teks ada di `resources/content/kebijakan-privasi.md`; nilai ini hanya cadangan dan boleh kosong. |

Setelah mengubah `.env`: `php artisan config:clear`.

## 4. Perubahan perilaku yang terlihat

- **Tautan masuk email** (`/login/link/{token}`): membuka tautan hanya menampilkan "Masuk sebagai {email}?"; masuk terjadi setelah
  tombol ditekan. Pemindai tautan email tidak lagi menghanguskan tautan.
- **Batas percobaan** checkout tamu/tautan masuk: tampil sebagai pesan di halaman (isian tetap), bukan halaman 429.
- **Persetujuan e-learning** ditegakkan di server untuk transaksi baru (login, bundle, Rp 0); baris lama tidak terpengaruh.
- **`users:prune-guest`** kini hanya melapor (dry-run) kecuali `--force` dan konfirmasi; tidak menghapus akun yang punya transaksi
  bernilai bukti uang. Tidak dijadwalkan otomatis.
- **Banner persetujuan** selalu di atas tombol utama (Lanjut/Bayar/Beli) di ponsel.
- **`purchase` GA4** membawa `session_id`, `engagement_time_msec`, `timestamp_micros`.

## 5. Perintah baru

```bash
php artisan meta:capi-resend --dry-run     # E2: kirim ulang Purchase Meta yang gagal
php artisan ga4:purchase-resend --dry-run  # E3 (audit): kirim ulang purchase GA4 yang gagal (hanya yang punya persetujuan)
php artisan users:prune-guest              # E1: laporan akun tamu tak terpakai (tambahkan --force untuk menghapus)
```

## 6. Belum diputuskan / belum diverifikasi

- **E2-3 (CAPI untuk pengunjung tanpa persetujuan): diputuskan pemilik 17 Des 2026: dikirim tanpa data pribadi.** Tanpa persetujuan
  cookie, Purchase dan Lead tetap dikirim ke Meta dengan `user_data` hanya `external_id` (SHA-256 kode transaksi; tanpa email,
  telepon, nama, fbp/fbc, IP, user agent) dan `action_source` `other`. Dengan persetujuan perilakunya tidak berubah.
  **Belum diverifikasi di Meta** (host Meta tidak terjangkau dari sesi pengembangan): bentuk ini mengikuti dokumentasi Meta
  (event web wajib `client_user_agent`, yang tidak boleh dikirim tanpa persetujuan, sehingga sumbernya `other`). Saat rilis,
  uji dulu di Events Manager > Test Events (isi `META_TEST_EVENT_CODE` sementara). Bila Meta menolak, set
  `META_CAPI_WITHOUT_CONSENT=false`: tanpa persetujuan lalu tidak dikirim sama sekali dan ditandai dilewati, bukan gagal.
  Konsekuensi yang perlu dipahami: pembelian tanpa persetujuan hanya masuk hitungan agregat, tidak diatribusikan ke iklan.
- **`enabled_payments`**: terverifikasi di sandbox (lihat `E1-SPIKE-ENABLED-PAYMENTS.md` bagian 5). Fitur tetap mati
  (`MIDTRANS_CARRY_METHOD=false`) sampai pemilik memutuskan kanal aktif di akun produksi dan nasib kanal yang belum terpetakan
  (kanal VA lain, DANA, gerai, dan paylater sudah diberi pilihan sendiri di layar 3; tinggal mencocokkan kanal dan batas nominal dengan akun produksi). Temuan penting: membuat token baru untuk `order_id` yang sama mematikan token lama.
- **Uji produksi saat rilis:** waktu jawab webhook Midtrans saat Meta/Google lambat (bergantung `fastcgi_finish_request` /
  `litespeed_finish_request` di server); `purchase` pertama lewat Events Manager (Test Events) dan GA4 DebugView.

## 7. Tes yang disesuaikan oleh audit

Tes D3/D11 tidak diubah. Tes milik Gelombang 1 sendiri yang perilakunya sengaja berubah karena temuan audit:

- `GuestCheckoutTest`: prune (dry-run bawaan + konfirmasi), batas percobaan (pesan ramah, bukan 429), tautan masuk GET→POST.
- `MetaTrackingTest`: letak offset banner (kini `tracking.js`); tiga tes yang mengunci `user_data` kosong tanpa persetujuan (keputusan
  pemilik E2-3: kini hanya `external_id` anonim).
- `ProgramPageAuditFixesTest`/`ElearningClaimsScanTest`: E6, satu asersi silabus kosong.
