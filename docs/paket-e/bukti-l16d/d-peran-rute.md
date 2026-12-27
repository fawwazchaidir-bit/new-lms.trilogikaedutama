# Kewenangan per peran: matriks rute dan pemeriksaan kebocoran (SEBELUM 498df0c vs SESUDAH HEAD)

Alat: `d16-peran.cjs` (di luar repo). Kode respons TANPA mengikuti redirect (302 = ke /login). Pelaku: tamu; peserta (`student1`); akun peserta nonaktif (masuk ditolak); admin yang dinonaktifkan SESUDAH sesi hidup (sesi dibuat saat aktif, lalu akun dinonaktifkan lewat `PengelolaAkun`, lalu rute diminta lagi); instruktur A (pemilik kursus 1 dan 3); instruktur B (pemilik kursus 2 dan 4); admin; superadmin (admin + superadmin).

## Matriks rute (SESUDAH; sama persis dengan SEBELUM)

```
rute                              guest          student1       nonaktifS      nonaktifA_sesi instrA         instrB         admin          superadmin
dashboard admin                   302->/login    403            302->/login    302->/login    200            200            200            200
daftar kursus                     302->/login    403            302->/login    302->/login    200            200            200            200
K1 edit                           302->/login    403            302->/login    302->/login    200            403            200            200
K1 edit tab Tugas Harian          302->/login    403            302->/login    302->/login    200            403            200            200
K1 edit tab Tugas Akhir           302->/login    403            302->/login    302->/login    200            403            200            200
K1 kurikulum                      302->/login    403            302->/login    302->/login    200            403            200            200
K1 post-test                      302->/login    403            302->/login    302->/login    200            403            200            200
K1 pre-test                       302->/login    403            302->/login    302->/login    200            403            200            200
K1 nilai                          302->/login    403            302->/login    302->/login    200            403            200            200
K1 submissions                    302->/login    403            302->/login    302->/login    200            403            200            200
K2 edit                           302->/login    403            302->/login    302->/login    403            200            200            200
K2 kurikulum                      302->/login    403            302->/login    302->/login    403            200            200            200
K2 post-test                      302->/login    403            302->/login    302->/login    403            200            200            200
K2 nilai                          302->/login    403            302->/login    302->/login    403            200            200            200
K2 submissions                    302->/login    403            302->/login    302->/login    403            200            200            200
pelajaran kuis K1                 302->/login    403            302->/login    302->/login    200            403            200            200
pengguna                          302->/login    403            302->/login    302->/login    403            403            200            200
transaksi                         302->/login    403            302->/login    302->/login    403            403            200            200
ekspor transaksi                  302->/login    403            302->/login    302->/login    403            403            200            200
enrollment manual                 302->/login    403            302->/login    302->/login    403            403            200            200
kode promo                        302->/login    403            302->/login    302->/login    403            403            200            200
kategori                          302->/login    403            302->/login    302->/login    403            403            200            200
outbox FMS                        302->/login    403            302->/login    302->/login    403            403            200            200
outbox FMS detail                 302->/login    403            302->/login    302->/login    403            403            200            200
In-House                          302->/login    403            302->/login    302->/login    403            403            200            200
ekspor In-House                   302->/login    403            302->/login    302->/login    403            403            200            200
kode alumni                       302->/login    403            302->/login    302->/login    403            403            200            200
bantuan kategori                  302->/login    403            302->/login    302->/login    403            403            200            200
bantuan artikel                   302->/login    403            302->/login    302->/login    403            403            200            200
bundel (rute dinonaktifkan)       404            404            404            404            404            404            404            404
notifikasi (rute dinonaktifkan)   404            404            404            404            404            404            404            404
profil                            302->/login    200            302->/login    302->/login    200            200            200            200
```

Perbandingan berkas matriks SEBELUM vs SESUDAH: **identik** (`diff` kosong). Login: peserta, instruktur A dan B, admin, superadmin masuk; akun peserta nonaktif ditolak (Akun Anda dinonaktifkan. Hubungi admin untuk mengaktifkannya kembali.). Sesi admin yang dinonaktifkan sesudah masuk: dashboard 200 saat aktif, lalu 302 ke /login di SEMUA rute (kolom `nonaktifA_sesi`). Rute `/admin/bundles` dan `/admin/notification-settings` dinonaktifkan di `routes/web.php` (404 untuk semua peran; tidak berubah).

## Kebocoran data (HTML mentah, bukan teks tampak)

Tiap halaman panel yang dimuat oleh tiap peran (instruktur A 13, instruktur B 13, admin 30, superadmin 30 = 86 pemuatan) dicari terhadap 207 NILAI NYATA dari fixture (`canary.json`: peserta yang hanya ada di kursus 1 atau 2, judul kursus dan tugas, kode transaksi, kode promo, email dan telepon In-House, email penagihan, NPWP, nomor kwitansi, telepon dan email staf, email akun nonaktif, nama berkas, jumlah uang unik) yang TIDAK boleh muncul untuk peran itu. Data yang disembunyikan CSS tetap ada di DOM, jadi pemeriksaan memakai HTML mentah.

| | SEBELUM (498df0c) | SESUDAH (HEAD) |
|---|---|---|
| temuan kebocoran | 0 | 0 |
| kontrol positif benar (admin melihat kode transaksi, email akun nonaktif, In-House, nilai; instruktur melihat peserta dan tugas kursusnya sendiri) | 6/6 | 6/6 |

Kontrol positif membuktikan pemeriksaan itu sendiri bekerja (bila nilai yang SEHARUSNYA terlihat tidak ditemukan, pemeriksaan dianggap rusak). Kartu HP tidak membuka data baru: HTML halaman berkartu dibandingkan per peran di `d-matriks-peran.md` (kolom, aksi Livewire, jumlah email dan jumlah uang identik di 90 kombinasi).
