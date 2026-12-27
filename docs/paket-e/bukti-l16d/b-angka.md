# Audit HP bagian B: SEBELUM (498df0c) -> SESUDAH (cabang ini)

Alat: audit L-16 (rumus clip/hs/<24/<44/inp<16 dipertahankan), Chromium sentuh, data fixture seed-l16d.php, peran superadmin, admin, instruktur pemilik (instrA) dan instruktur kursus lain (instrB pada kursus miliknya). Kolom: nclip = elemen kasatmata terpotong di tepi kanan; hs = wadah yang bergulir mendatar; <24 dan <44 = target sentuh di bawah 24 dan 44 px; inp<16 = isian berhuruf < 16 px.
Sisa <44 setelah perubahan = isian teks (38-42 px; bukan aksi, usul S8), tombol akun navbar 32 px (usul S10), tombol paginasi vendor (38 px), dan Tambah User/filter yang tidak diubah.
hs 1 -> 1 pada Tugas Harian/Akhir (tab Edit Kursus) = bilah tab yang sengaja bergulir (bagian A).

## 320x568

| halaman (peran) | nclip | hs | <24 | <44 | inp<16 | scrollWidth/lebar |
|---|---|---|---|---|---|---|
| Transaksi (superadmin) | 0 | 1 -> 0 | 0 | 6 -> 5 | 0 | 320/320 |
| Transaksi (admin) | 0 | 1 -> 0 | 0 | 6 -> 5 | 0 | 320/320 |
| Pengguna (superadmin) | 0 | 1 -> 0 | 0 | 5 -> 4 | 0 | 320/320 |
| Pengguna (admin) | 0 | 1 -> 0 | 0 | 5 -> 4 | 0 | 320/320 |
| Pendaftaran Manual (superadmin) | 0 | 1 -> 0 | 0 | 7 -> 6 | 0 | 320/320 |
| Pendaftaran Manual (admin) | 0 | 1 -> 0 | 0 | 7 -> 6 | 0 | 320/320 |
| Tugas Harian (tab Edit Kursus) (superadmin) | 1 -> 0 | 1 -> 1 | 1 -> 0 | 5 -> 4 | 0 | 320/320 |
| Tugas Harian (tab Edit Kursus) (admin) | 1 -> 0 | 1 -> 1 | 1 -> 0 | 5 -> 4 | 0 | 320/320 |
| Tugas Harian (tab Edit Kursus) (instrA) | 1 -> 0 | 1 -> 1 | 1 -> 0 | 5 -> 4 | 0 | 320/320 |
| Tugas Harian (tab Edit Kursus) (instrB) | 1 -> 0 | 1 -> 1 | 1 -> 0 | 5 -> 4 | 0 | 320/320 |
| Tugas Akhir (tab Edit Kursus) (superadmin) | 1 -> 0 | 1 -> 1 | 10 -> 0 | 19 -> 3 | 0 | 320/320 |
| Tugas Akhir (tab Edit Kursus) (admin) | 1 -> 0 | 1 -> 1 | 10 -> 0 | 19 -> 3 | 0 | 320/320 |
| Tugas Akhir (tab Edit Kursus) (instrA) | 1 -> 0 | 1 -> 1 | 10 -> 0 | 19 -> 3 | 0 | 320/320 |
| Tugas Akhir (tab Edit Kursus) (instrB) | 1 -> 0 | 1 -> 1 | 6 -> 0 | 13 -> 3 | 0 | 320/320 |
| Tugas Akhir (rute mandiri) (superadmin) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 320/320 |
| Tugas Akhir (rute mandiri) (admin) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 320/320 |
| Tugas Akhir (rute mandiri) (instrA) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 320/320 |
| Tugas Akhir (rute mandiri) (instrB) | 0 | 1 -> 0 | 5 -> 0 | 12 -> 3 | 0 | 320/320 |
| Post-Test (superadmin) | 13 -> 0 | 0 -> 0 | 52 -> 0 | 67 -> 10 | 0 | 320/320 |
| Post-Test (admin) | 13 -> 0 | 0 -> 0 | 52 -> 0 | 67 -> 10 | 0 | 320/320 |
| Post-Test (instrA) | 13 -> 0 | 0 -> 0 | 52 -> 0 | 66 -> 9 | 0 | 320/320 |
| Post-Test (instrB) | 13 -> 0 | 0 -> 0 | 52 -> 0 | 72 -> 12 | 0 | 320/320 |
| Pre-Test (superadmin) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 320/320 |
| Pre-Test (admin) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 320/320 |
| Pre-Test (instrA) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 320/320 |
| Pre-Test (instrB) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 320/320 |

## 360x640

| halaman (peran) | nclip | hs | <24 | <44 | inp<16 | scrollWidth/lebar |
|---|---|---|---|---|---|---|
| Transaksi (superadmin) | 0 | 1 -> 0 | 0 | 7 -> 6 | 0 | 360/360 |
| Transaksi (admin) | 0 | 1 -> 0 | 0 | 7 -> 6 | 0 | 360/360 |
| Pengguna (superadmin) | 0 | 1 -> 0 | 0 | 5 -> 4 | 0 | 360/360 |
| Pengguna (admin) | 0 | 1 -> 0 | 0 | 5 -> 4 | 0 | 360/360 |
| Pendaftaran Manual (superadmin) | 0 | 1 -> 0 | 0 | 8 -> 7 | 0 | 360/360 |
| Pendaftaran Manual (admin) | 0 | 1 -> 0 | 0 | 8 -> 7 | 0 | 360/360 |
| Tugas Harian (tab Edit Kursus) (superadmin) | 1 -> 0 | 1 -> 1 | 1 -> 0 | 5 -> 4 | 0 | 360/360 |
| Tugas Harian (tab Edit Kursus) (admin) | 1 -> 0 | 1 -> 1 | 1 -> 0 | 5 -> 4 | 0 | 360/360 |
| Tugas Harian (tab Edit Kursus) (instrA) | 1 -> 0 | 1 -> 1 | 1 -> 0 | 5 -> 4 | 0 | 360/360 |
| Tugas Harian (tab Edit Kursus) (instrB) | 1 -> 0 | 1 -> 1 | 1 -> 0 | 5 -> 4 | 0 | 360/360 |
| Tugas Akhir (tab Edit Kursus) (superadmin) | 1 -> 0 | 1 -> 1 | 10 -> 0 | 19 -> 3 | 0 | 360/360 |
| Tugas Akhir (tab Edit Kursus) (admin) | 1 -> 0 | 1 -> 1 | 10 -> 0 | 19 -> 3 | 0 | 360/360 |
| Tugas Akhir (tab Edit Kursus) (instrA) | 1 -> 0 | 1 -> 1 | 10 -> 0 | 19 -> 3 | 0 | 360/360 |
| Tugas Akhir (tab Edit Kursus) (instrB) | 1 -> 0 | 1 -> 1 | 6 -> 0 | 13 -> 3 | 0 | 360/360 |
| Tugas Akhir (rute mandiri) (superadmin) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 360/360 |
| Tugas Akhir (rute mandiri) (admin) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 360/360 |
| Tugas Akhir (rute mandiri) (instrA) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 360/360 |
| Tugas Akhir (rute mandiri) (instrB) | 0 | 1 -> 0 | 5 -> 0 | 12 -> 3 | 0 | 360/360 |
| Post-Test (superadmin) | 0 | 0 -> 0 | 52 -> 0 | 67 -> 10 | 0 | 360/360 |
| Post-Test (admin) | 0 | 0 -> 0 | 52 -> 0 | 67 -> 10 | 0 | 360/360 |
| Post-Test (instrA) | 0 | 0 -> 0 | 52 -> 0 | 66 -> 9 | 0 | 360/360 |
| Post-Test (instrB) | 0 | 0 -> 0 | 52 -> 0 | 72 -> 12 | 0 | 360/360 |
| Pre-Test (superadmin) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 360/360 |
| Pre-Test (admin) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 360/360 |
| Pre-Test (instrA) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 360/360 |
| Pre-Test (instrB) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 360/360 |

## 390x844

| halaman (peran) | nclip | hs | <24 | <44 | inp<16 | scrollWidth/lebar |
|---|---|---|---|---|---|---|
| Transaksi (superadmin) | 0 | 1 -> 0 | 0 | 7 -> 6 | 0 | 390/390 |
| Transaksi (admin) | 0 | 1 -> 0 | 0 | 7 -> 6 | 0 | 390/390 |
| Pengguna (superadmin) | 0 | 1 -> 0 | 0 | 6 -> 5 | 0 | 390/390 |
| Pengguna (admin) | 0 | 1 -> 0 | 0 | 6 -> 5 | 0 | 390/390 |
| Pendaftaran Manual (superadmin) | 0 | 1 -> 0 | 0 | 8 -> 7 | 0 | 390/390 |
| Pendaftaran Manual (admin) | 0 | 1 -> 0 | 0 | 8 -> 7 | 0 | 390/390 |
| Tugas Harian (tab Edit Kursus) (superadmin) | 1 -> 0 | 1 -> 1 | 7 -> 0 | 16 -> 5 | 0 | 390/390 |
| Tugas Harian (tab Edit Kursus) (admin) | 1 -> 0 | 1 -> 1 | 7 -> 0 | 16 -> 5 | 0 | 390/390 |
| Tugas Harian (tab Edit Kursus) (instrA) | 1 -> 0 | 1 -> 1 | 7 -> 0 | 16 -> 5 | 0 | 390/390 |
| Tugas Harian (tab Edit Kursus) (instrB) | 1 -> 0 | 1 -> 1 | 5 -> 0 | 12 -> 4 | 0 | 390/390 |
| Tugas Akhir (tab Edit Kursus) (superadmin) | 1 -> 0 | 1 -> 1 | 10 -> 0 | 19 -> 3 | 0 | 390/390 |
| Tugas Akhir (tab Edit Kursus) (admin) | 1 -> 0 | 1 -> 1 | 10 -> 0 | 19 -> 3 | 0 | 390/390 |
| Tugas Akhir (tab Edit Kursus) (instrA) | 1 -> 0 | 1 -> 1 | 10 -> 0 | 19 -> 3 | 0 | 390/390 |
| Tugas Akhir (tab Edit Kursus) (instrB) | 1 -> 0 | 1 -> 1 | 6 -> 0 | 13 -> 3 | 0 | 390/390 |
| Tugas Akhir (rute mandiri) (superadmin) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 390/390 |
| Tugas Akhir (rute mandiri) (admin) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 390/390 |
| Tugas Akhir (rute mandiri) (instrA) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 390/390 |
| Tugas Akhir (rute mandiri) (instrB) | 0 | 1 -> 0 | 5 -> 0 | 12 -> 3 | 0 | 390/390 |
| Post-Test (superadmin) | 0 | 0 -> 0 | 52 -> 0 | 67 -> 10 | 0 | 390/390 |
| Post-Test (admin) | 0 | 0 -> 0 | 52 -> 0 | 67 -> 10 | 0 | 390/390 |
| Post-Test (instrA) | 0 | 0 -> 0 | 52 -> 0 | 66 -> 9 | 0 | 390/390 |
| Post-Test (instrB) | 0 | 0 -> 0 | 52 -> 0 | 72 -> 12 | 0 | 390/390 |
| Pre-Test (superadmin) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 390/390 |
| Pre-Test (admin) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 390/390 |
| Pre-Test (instrA) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 390/390 |
| Pre-Test (instrB) | 0 | 0 -> 0 | 27 -> 0 | 34 -> 5 | 0 | 390/390 |

## 640x360

| halaman (peran) | nclip | hs | <24 | <44 | inp<16 | scrollWidth/lebar |
|---|---|---|---|---|---|---|
| Transaksi (superadmin) | 0 | 1 -> 0 | 0 | 9 -> 8 | 0 | 640/640 |
| Transaksi (admin) | 0 | 1 -> 0 | 0 | 9 -> 8 | 0 | 640/640 |
| Pengguna (superadmin) | 1 -> 0 | 1 -> 0 | 0 | 8 -> 10 | 0 | 640/640 |
| Pengguna (admin) | 1 -> 0 | 1 -> 0 | 0 | 8 -> 10 | 0 | 640/640 |
| Pendaftaran Manual (superadmin) | 0 | 1 -> 0 | 0 | 13 -> 12 | 0 | 640/640 |
| Pendaftaran Manual (admin) | 0 | 1 -> 0 | 0 | 13 -> 12 | 0 | 640/640 |
| Tugas Harian (tab Edit Kursus) (superadmin) | 0 | 1 -> 0 | 7 -> 0 | 17 -> 6 | 0 | 640/640 |
| Tugas Harian (tab Edit Kursus) (admin) | 0 | 1 -> 0 | 7 -> 0 | 17 -> 6 | 0 | 640/640 |
| Tugas Harian (tab Edit Kursus) (instrA) | 0 | 1 -> 0 | 7 -> 0 | 17 -> 6 | 0 | 640/640 |
| Tugas Harian (tab Edit Kursus) (instrB) | 0 | 1 -> 0 | 5 -> 0 | 12 -> 4 | 0 | 640/640 |
| Tugas Akhir (tab Edit Kursus) (superadmin) | 0 | 1 -> 0 | 10 -> 0 | 19 -> 3 | 0 | 640/640 |
| Tugas Akhir (tab Edit Kursus) (admin) | 0 | 1 -> 0 | 10 -> 0 | 19 -> 3 | 0 | 640/640 |
| Tugas Akhir (tab Edit Kursus) (instrA) | 0 | 1 -> 0 | 10 -> 0 | 19 -> 3 | 0 | 640/640 |
| Tugas Akhir (tab Edit Kursus) (instrB) | 0 | 1 -> 0 | 6 -> 0 | 13 -> 3 | 0 | 640/640 |
| Tugas Akhir (rute mandiri) (superadmin) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 640/640 |
| Tugas Akhir (rute mandiri) (admin) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 640/640 |
| Tugas Akhir (rute mandiri) (instrA) | 0 | 1 -> 0 | 9 -> 0 | 18 -> 3 | 0 | 640/640 |
| Tugas Akhir (rute mandiri) (instrB) | 0 | 1 -> 0 | 5 -> 0 | 12 -> 3 | 0 | 640/640 |
| Post-Test (superadmin) | 0 | 0 -> 0 | 52 -> 0 | 71 -> 10 | 0 | 640/640 |
| Post-Test (admin) | 0 | 0 -> 0 | 52 -> 0 | 71 -> 10 | 0 | 640/640 |
| Post-Test (instrA) | 0 | 0 -> 0 | 52 -> 0 | 70 -> 9 | 0 | 640/640 |
| Post-Test (instrB) | 0 | 0 -> 0 | 52 -> 0 | 76 -> 12 | 0 | 640/640 |
| Pre-Test (superadmin) | 0 | 0 -> 0 | 27 -> 0 | 36 -> 5 | 0 | 640/640 |
| Pre-Test (admin) | 0 | 0 -> 0 | 27 -> 0 | 36 -> 5 | 0 | 640/640 |
| Pre-Test (instrA) | 0 | 0 -> 0 | 27 -> 0 | 36 -> 5 | 0 | 640/640 |
| Pre-Test (instrB) | 0 | 0 -> 0 | 27 -> 0 | 36 -> 5 | 0 | 640/640 |
