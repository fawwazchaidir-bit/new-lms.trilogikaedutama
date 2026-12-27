# Audit HP akhir: SEBELUM (498df0c) -> SESUDAH (HEAD), 5 ukuran x 4 peran x halaman panel

Alat: `d16-audit.cjs` (rumus `clip`, `hs`, `<24`, `<44`, `inp<16` dari harness L-16, dipertahankan), Chromium Playwright, konteks sentuh `isMobile` + `hasTouch` di bawah 1024 px, fixture `seed-l16d.php`, DB sama untuk kedua sisi. SEBELUM = server `498df0c` (2026-12-27T13:47:13.439Z), SESUDAH = HEAD (2026-12-27T13:45:15.640Z). 4 peran: superadmin, admin, instrA (instruktur pemilik kursus 1 dan 3), instrB (instruktur pemilik kursus 2 dan 4).

Kolom: `docW/W` scrollWidth dokumen vs lebar layar; `clip` elemen kasatmata terpotong di tepi kanan tanpa wadah gulir; `hs` wadah yang bergulir mendatar; `<24`/`<44` target sentuh lebih kecil dari 24/44 px; `inp<16` isian berhuruf < 16 px. Sel tabel per halaman = NILAI TERBURUK antar peran yang melihat halaman itu (`a -> b` = sebelum -> sesudah; satu angka = sama). Nilai per peran ada di `d-audit-ringkas.json`.

## 1. Syarat lulus (instruksi L-16 bagian 9 butir 2)

| ukuran | pemuatan | bukan 200 | `docW > W` | halaman `clip > 0` | elemen terpotong | halaman `inp<16 > 0` | galat JS |
|---|---|---|---|---|---|---|---|
| 320x568 | 86 | 0 | 0 | 54 -> 4 | 408 -> 20 | 0 | sama: {'Sortable is not defined': 10} |
| 360x640 | 86 | 0 | 0 | 42 -> 4 | 178 -> 20 | 0 | sama: {'Sortable is not defined': 10} |
| 390x844 | 86 | 0 | 0 | 35 -> 3 | 125 -> 5 | 0 | sama: {'Sortable is not defined': 10} |
| 640x360 | 86 | 0 | 0 | 16 -> 0 | 90 -> 0 | 0 | sama: {'Sortable is not defined': 10} |
| 1440x900 | 86 | 0 | 0 | 0 | 0 | 60 | sama: {'Sortable is not defined': 10} |

Di 1440x900 (di atas `lg`) `inp<16` tidak berlaku (aturan instruksi: `inp<16 = 0` di bawah `lg`); angkanya sama sebelum dan sesudah (60 halaman). Satu-satunya jenis galat JS adalah `Sortable is not defined` pada 10 halaman Kurikulum (CDN jsdelivr diblokir di sandbox), sama persis sebelum dan sesudah: tidak ada galat JS baru.

### Sisa `clip > 0` sesudah (di bawah lg)

| ukuran | peran | halaman | elemen | contoh |
|---|---|---|---|---|
| 320x568 | superadmin | Dasbor | 5 | span "Digital Marketing Fundamenta", span "Python for Data Science Boot" |
| 320x568 | admin | Dasbor | 5 | span "Digital Marketing Fundamenta", span "Python for Data Science Boot" |
| 320x568 | instrA | Dasbor | 5 | span "Digital Marketing Fundamenta", span "Full Stack Web Development w" |
| 320x568 | instrB | Dasbor | 5 | span "Python for Data Science Boot", span "Python for Data Science Boot" |
| 360x640 | superadmin | Dasbor | 5 | span "Digital Marketing Fundamenta", span "Python for Data Science Boot" |
| 360x640 | admin | Dasbor | 5 | span "Digital Marketing Fundamenta", span "Python for Data Science Boot" |
| 360x640 | instrA | Dasbor | 5 | span "Digital Marketing Fundamenta", span "Full Stack Web Development w" |
| 360x640 | instrB | Dasbor | 5 | span "Python for Data Science Boot", span "Python for Data Science Boot" |
| 390x844 | superadmin | Dasbor | 1 | span "Full Stack Web Development w" |
| 390x844 | admin | Dasbor | 1 | span "Full Stack Web Development w" |
| 390x844 | instrA | Dasbor | 3 | span "Full Stack Web Development w", span "Full Stack Web Development w" |

Semuanya judul kursus di `p.truncate` pada Dasbor yang SENGAJA dipotong dengan elipsis (positif palsu rumus asli harness yang menghitung `span` di dalam `truncate`; Bagian A.7).

## 2. `clip`: elemen terpotong di tepi kanan, per halaman

| halaman | 320x568 | 360x640 | 390x844 | 640x360 | 1440x900 |
|---|---|---|---|---|---|
| Dasbor | 5 | 5 | 3 | 0 | 0 |
| Kursus (daftar) | 1 -> 0 | 0 | 0 | 0 | 0 |
| Edit Kursus, tab Info | 9 -> 0 | 1 -> 0 | 1 -> 0 | 0 | 0 |
| Edit Kursus, tab Kurikulum | 17 -> 0 | 7 -> 0 | 3 -> 0 | 1 -> 0 | 0 |
| Edit Kursus, tab Tugas Akhir | 1 -> 0 | 1 -> 0 | 1 -> 0 | 0 | 0 |
| Edit Kursus, tab Tugas Harian | 1 -> 0 | 1 -> 0 | 1 -> 0 | 0 | 0 |
| Kurikulum | 16 -> 0 | 6 -> 0 | 2 -> 0 | 1 -> 0 | 0 |
| Post-Test | 13 -> 0 | 0 | 0 | 0 | 0 |
| Pre-Test | 0 | 0 | 0 | 0 | 0 |
| Nilai Peserta | 21 -> 0 | 21 -> 0 | 21 -> 0 | 21 -> 0 | 0 |
| Tugas Akhir (rute mandiri) | 0 | 0 | 0 | 0 | 0 |
| Kelola Pertanyaan (kuis) | 1 -> 0 | 1 -> 0 | 0 | 0 | 0 |
| Edit Kursus 2, tab Info | 9 -> 0 | 1 -> 0 | 1 -> 0 | 0 | 0 |
| Kurikulum 2 | 16 -> 0 | 4 -> 0 | 2 -> 0 | 1 -> 0 | 0 |
| Post-Test 2 | 13 -> 0 | 0 | 0 | 0 | 0 |
| Pre-Test 2 | 0 | 0 | 0 | 0 | 0 |
| Edit Kursus 2, Tugas Harian | 1 -> 0 | 1 -> 0 | 1 -> 0 | 0 | 0 |
| Edit Kursus 2, Tugas Akhir | 1 -> 0 | 1 -> 0 | 1 -> 0 | 0 | 0 |
| Pengguna | 0 | 0 | 0 | 1 -> 0 | 0 |
| Transaksi | 0 | 0 | 0 | 0 | 0 |
| Pendaftaran Manual | 0 | 0 | 0 | 0 | 0 |
| Kode Promo | 1 -> 0 | 0 | 0 | 0 | 0 |
| Kategori | 0 | 0 | 0 | 0 | 0 |
| Outbox FMS | 0 | 0 | 0 | 0 | 0 |
| Outbox FMS (detail) | 0 | 0 | 0 | 0 | 0 |
| Permintaan In-House | 0 | 0 | 0 | 0 | 0 |
| Kode Alumni | 1 -> 0 | 1 -> 0 | 0 | 0 | 0 |
| Pusat Bantuan: Kategori | 0 | 0 | 0 | 0 | 0 |
| Pusat Bantuan: Artikel | 0 | 0 | 0 | 0 | 0 |
| Profil | 0 | 0 | 0 | 0 | 0 |

## 3. `hs`: wadah yang bergulir mendatar, per halaman

Naik/turun BUKAN cacat: sebelum, tabel panel yang melebihi layar bergulir sebagai wadah (`hs`); sesudah, lima halaman berkartu tidak lagi bergulir (tanpa wadah), tab Edit Kursus kini bergulir (`hs` +1, disengaja), dan tabel Nilai kini bergulir (sebelumnya terpotong tanpa gulir).

| halaman | 320x568 | 360x640 | 390x844 | 640x360 | 1440x900 |
|---|---|---|---|---|---|
| Dasbor | 1 | 1 | 1 | 1 -> 0 | 0 |
| Kursus (daftar) | 1 | 1 | 1 | 1 | 1 |
| Edit Kursus, tab Info | 0 -> 1 | 0 -> 1 | 0 -> 1 | 0 | 0 |
| Edit Kursus, tab Kurikulum | 0 -> 1 | 0 -> 1 | 0 -> 1 | 0 | 0 |
| Edit Kursus, tab Tugas Akhir | 1 | 1 | 1 | 1 -> 0 | 0 |
| Edit Kursus, tab Tugas Harian | 1 | 1 | 1 | 1 -> 0 | 0 |
| Kurikulum | 0 | 0 | 0 | 0 | 0 |
| Post-Test | 0 | 0 | 0 | 0 | 0 |
| Pre-Test | 0 | 0 | 0 | 0 | 0 |
| Nilai Peserta | 0 -> 1 | 0 -> 1 | 0 -> 1 | 0 -> 1 | 0 |
| Tugas Akhir (rute mandiri) | 1 -> 0 | 1 -> 0 | 1 -> 0 | 1 -> 0 | 0 |
| Kelola Pertanyaan (kuis) | 0 | 0 | 0 | 0 | 0 |
| Edit Kursus 2, tab Info | 0 -> 1 | 0 -> 1 | 0 -> 1 | 0 | 0 |
| Kurikulum 2 | 0 | 0 | 0 | 0 | 0 |
| Post-Test 2 | 0 | 0 | 0 | 0 | 0 |
| Pre-Test 2 | 0 | 0 | 0 | 0 | 0 |
| Edit Kursus 2, Tugas Harian | 1 | 1 | 1 | 1 -> 0 | 0 |
| Edit Kursus 2, Tugas Akhir | 1 | 1 | 1 | 1 -> 0 | 0 |
| Pengguna | 1 -> 0 | 1 -> 0 | 1 -> 0 | 1 -> 0 | 0 |
| Transaksi | 1 -> 0 | 1 -> 0 | 1 -> 0 | 1 -> 0 | 0 |
| Pendaftaran Manual | 1 -> 0 | 1 -> 0 | 1 -> 0 | 1 -> 0 | 0 |
| Kode Promo | 1 | 1 | 1 | 1 | 0 |
| Kategori | 1 | 1 | 1 | 1 | 0 |
| Outbox FMS | 1 | 1 | 1 | 1 | 0 |
| Outbox FMS (detail) | 0 | 0 | 0 | 0 | 0 |
| Permintaan In-House | 1 | 1 | 1 | 1 | 0 |
| Kode Alumni | 0 | 0 | 0 | 0 | 0 |
| Pusat Bantuan: Kategori | 1 | 1 | 1 | 1 | 0 |
| Pusat Bantuan: Artikel | 1 | 1 | 1 | 1 | 0 |
| Profil | 0 | 0 | 0 | 0 | 0 |

## 4. Target sentuh < 24 px, per halaman

Sisa sesudah: tautan/tombol kecil di Kurikulum, Kelola Pertanyaan, Edit Kursus (flyer), Dasbor ("Lihat Semua") yang di luar T15 (usul S21, Bagian C.5).

| halaman | 320x568 | 360x640 | 390x844 | 640x360 | 1440x900 |
|---|---|---|---|---|---|
| Dasbor | 1 | 1 | 1 | 1 | 5 |
| Kursus (daftar) | 0 | 0 | 0 | 0 | 4 |
| Edit Kursus, tab Info | 6 -> 5 | 6 -> 5 | 6 -> 5 | 6 -> 5 | 10 |
| Edit Kursus, tab Kurikulum | 4 -> 5 | 4 -> 5 | 5 | 6 -> 5 | 10 |
| Edit Kursus, tab Tugas Akhir | 10 -> 0 | 10 -> 0 | 10 -> 0 | 10 -> 0 | 20 |
| Edit Kursus, tab Tugas Harian | 1 -> 0 | 1 -> 0 | 7 -> 0 | 7 -> 0 | 11 |
| Kurikulum | 3 -> 5 | 3 -> 5 | 4 -> 5 | 5 | 9 |
| Post-Test | 52 -> 0 | 52 -> 0 | 52 -> 0 | 52 -> 0 | 56 |
| Pre-Test | 27 -> 0 | 27 -> 0 | 27 -> 0 | 27 -> 0 | 31 |
| Nilai Peserta | 0 | 0 | 0 | 0 | 24 |
| Tugas Akhir (rute mandiri) | 9 -> 0 | 9 -> 0 | 9 -> 0 | 9 -> 0 | 19 |
| Kelola Pertanyaan (kuis) | 2 | 2 | 2 | 2 | 6 |
| Edit Kursus 2, tab Info | 6 -> 5 | 6 -> 5 | 6 -> 5 | 6 -> 5 | 10 |
| Kurikulum 2 | 2 -> 5 | 2 -> 5 | 3 -> 5 | 5 | 9 |
| Post-Test 2 | 52 -> 0 | 52 -> 0 | 52 -> 0 | 52 -> 0 | 56 |
| Pre-Test 2 | 27 -> 0 | 27 -> 0 | 27 -> 0 | 27 -> 0 | 31 |
| Edit Kursus 2, Tugas Harian | 1 -> 0 | 1 -> 0 | 5 -> 0 | 5 -> 0 | 9 |
| Edit Kursus 2, Tugas Akhir | 6 -> 0 | 6 -> 0 | 6 -> 0 | 6 -> 0 | 14 |
| Pengguna | 0 | 0 | 0 | 0 | 4 |
| Transaksi | 0 | 0 | 0 | 0 | 4 |
| Pendaftaran Manual | 0 | 0 | 0 | 0 | 19 |
| Kode Promo | 0 | 0 | 0 | 0 | 4 |
| Kategori | 0 | 0 | 0 | 0 | 4 |
| Outbox FMS | 0 | 0 | 0 | 0 | 4 |
| Outbox FMS (detail) | 0 | 0 | 0 | 0 | 4 |
| Permintaan In-House | 0 | 0 | 0 | 0 | 16 |
| Kode Alumni | 0 | 0 | 0 | 0 | 4 |
| Pusat Bantuan: Kategori | 0 | 0 | 0 | 0 | 4 |
| Pusat Bantuan: Artikel | 0 | 0 | 0 | 0 | 4 |
| Profil | 0 | 0 | 0 | 0 | 5 |

## 5. Target sentuh < 44 px, per halaman

Sisa sesudah: isian teks 38-42 px (usul S8), tombol akun navbar 32 px (usul S10), paginasi vendor (usul S19), dan kontrol yang tidak termasuk lingkup (Kursus, Promo, Kategori, dst.). Kontrol aksi di lima halaman berkartu dan Post/Pre-Test sudah >= 44 px.

| halaman | 320x568 | 360x640 | 390x844 | 640x360 | 1440x900 |
|---|---|---|---|---|---|
| Dasbor | 2 | 2 | 2 | 2 | 7 |
| Kursus (daftar) | 11 -> 1 | 11 -> 5 | 12 | 13 -> 23 | 78 |
| Edit Kursus, tab Info | 35 -> 34 | 36 -> 35 | 37 -> 36 | 37 -> 36 | 42 |
| Edit Kursus, tab Kurikulum | 13 | 14 -> 13 | 14 -> 13 | 14 -> 13 | 20 |
| Edit Kursus, tab Tugas Akhir | 19 -> 3 | 19 -> 3 | 19 -> 3 | 19 -> 3 | 38 |
| Edit Kursus, tab Tugas Harian | 5 -> 4 | 5 -> 4 | 16 -> 5 | 17 -> 6 | 32 |
| Kurikulum | 12 -> 13 | 13 | 13 | 13 | 19 |
| Post-Test | 72 -> 12 | 72 -> 12 | 72 -> 12 | 76 -> 12 | 81 |
| Pre-Test | 34 -> 5 | 34 -> 5 | 34 -> 5 | 36 -> 5 | 41 |
| Nilai Peserta | 5 -> 6 | 5 -> 6 | 5 -> 6 | 6 -> 7 | 32 |
| Tugas Akhir (rute mandiri) | 18 -> 3 | 18 -> 3 | 18 -> 3 | 18 -> 3 | 37 |
| Kelola Pertanyaan (kuis) | 4 | 4 | 4 | 6 | 11 |
| Edit Kursus 2, tab Info | 35 -> 34 | 36 -> 35 | 37 -> 36 | 37 -> 36 | 42 |
| Kurikulum 2 | 11 -> 13 | 13 | 13 | 13 | 19 |
| Post-Test 2 | 73 -> 13 | 73 -> 13 | 73 -> 13 | 77 -> 13 | 82 |
| Pre-Test 2 | 34 -> 5 | 34 -> 5 | 34 -> 5 | 36 -> 5 | 41 |
| Edit Kursus 2, Tugas Harian | 5 -> 4 | 5 -> 4 | 12 -> 4 | 12 -> 4 | 24 |
| Edit Kursus 2, Tugas Akhir | 13 -> 3 | 13 -> 3 | 13 -> 3 | 13 -> 3 | 26 |
| Pengguna | 5 -> 4 | 5 -> 4 | 6 -> 5 | 8 -> 10 | 37 |
| Transaksi | 6 -> 5 | 7 -> 6 | 7 -> 6 | 9 -> 8 | 49 |
| Pendaftaran Manual | 7 -> 6 | 8 -> 7 | 8 -> 7 | 13 -> 12 | 48 |
| Kode Promo | 1 | 1 | 1 | 1 | 24 |
| Kategori | 1 | 1 | 1 | 1 | 22 |
| Outbox FMS | 5 | 5 | 5 | 5 | 10 |
| Outbox FMS (detail) | 1 | 1 | 1 | 1 | 6 |
| Permintaan In-House | 6 | 6 | 6 | 6 | 23 |
| Kode Alumni | 3 | 3 | 3 | 3 | 8 |
| Pusat Bantuan: Kategori | 1 | 1 | 1 | 1 | 16 |
| Pusat Bantuan: Artikel | 1 | 1 | 2 | 23 | 30 |
| Profil | 15 | 15 | 15 | 15 | 24 |

## 6. `scrollWidth` dokumen dan isian < 16 px

| ukuran | halaman dengan `docW > W` sebelum -> sesudah | halaman dengan `inp<16 > 0` sebelum -> sesudah | lebar maksimum `docW` sesudah |
|---|---|---|---|
| 320x568 | 0 | 0 | 320 (lebar layar 320) |
| 360x640 | 0 | 0 | 360 (lebar layar 360) |
| 390x844 | 0 | 0 | 390 (lebar layar 390) |
| 640x360 | 0 | 0 | 640 (lebar layar 640) |
| 1440x900 | 0 | 60 | 1440 (lebar layar 1440) |
