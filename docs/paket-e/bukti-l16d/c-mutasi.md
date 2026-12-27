# L-16d tindak lanjut: audit mutasi pada tes baru

27 mutasi diterapkan satu per satu pada BERKAS KERJA (Blade, app/ untuk M05, atau CSS), lalu `php artisan test` atas lima berkas `tests/Feature/Mobile/*`
(MariaDB), lalu berkas dipulihkan byte demi byte (`git status` hanya menampilkan perubahan yang sah sesudahnya). "DIBUNUH" = minimal satu tes gagal.
Skrip: `mut.py` dan `mut.json` (di luar repo). Sampel nama tes yang gagal dipotong oleh PHPUnit; jumlah gagal tepat.

| # | Mutasi | Hasil | Tes yang gagal (nama awal) |
|---|---|---|---|
| 1 | R1 sinkron | DIBUNUH 4 failed, 218 passed | aria label tombol k; nama aksesibel aksi; nama aksesibel tomb |
| 2 | R1 jadikan superadmin | DIBUNUH 3 failed, 219 passed | aria label tombol k; nama aksesibel aksi; nama aksesibel tomb |
| 3 | R1 unduh harian | DIBUNUH 5 failed, 217 passed | aria label tombol k; nama aksesibel aksi; nama aksesibel tomb |
| 4 | R1 unduh akhir | DIBUNUH 4 failed, 218 passed | aria label tombol k; nama aksesibel tomb |
| 5 | M04 telepon/kota di kartu harian | DIBUNUH 3 failed, 219 passed | kartu tidak memuat |
| 6 | M04 telepon di kartu transaksi | DIBUNUH 2 failed, 220 passed | kartu tidak memuat |
| 7 | M05 kueri harian tanpa scope | DIBUNUH 1 failed, 221 passed | aksi pada id kirima |
| 8 | M05 kueri akhir tanpa scope | DIBUNUH 1 failed, 221 passed | aksi pada id kirima |
| 9 | M10 pencarian ganda | DIBUNUH 1 failed, 221 passed | pencarian terikat k |
| 10 | M13 item transaksi hilang | DIBUNUH 1 failed, 221 passed | transaksi kartu mem |
| 11 | M13 tanggal transaksi hilang | DIBUNUH 1 failed, 221 passed | transaksi kartu mem |
| 12 | M14 email pengguna hilang | DIBUNUH 3 failed, 219 passed | email kode dan nama; pengguna kartu memu |
| 13 | M15 break-all email pengguna dibuang | DIBUNUH 1 failed, 221 passed | email kode dan nama |
| 14 | M21 bayangan th dashboard dibuang | DIBUNUH 1 failed, 221 passed | kolom pe |
| 15 | M24 tautan post-test tanpa 44 px | DIBUNUH 1 failed, 221 passed | setiap tautan di ha |
| 16 | F3 label gray-400 kembali | DIBUNUH 3 failed, 219 passed | kelas bervarian pad; kelas ta; label kartu memakai |
| 17 | F3 nonaktif dipudarkan kembali | DIBUNUH 3 failed, 219 passed | kartu akun nonaktif |
| 18 | F4 truncate kembali di dasbor | DIBUNUH 2 failed, 220 passed | kelas ta; kolom pe |
| 19 | F7 tautan kurikulum tampak di desktop | DIBUNUH 2 failed, 220 passed | daftar k; daftar kursus tauta |
| 20 | F2 CSS build tanpa cadangan vh | DIBUNUH 1 failed, 221 passed | css buil |
| 21 | F2 CSS build tanpa margin:0 | DIBUNUH 1 failed, 221 passed | css buil |
| 22 | F1 CSS build tanpa 44 px bilah | DIBUNUH 1 failed, 221 passed | css buil |
| 23 | F1 app.css tanpa 44 px bilah | DIBUNUH 1 failed, 221 passed | tombol b |
| 24 | F5 min-w-0 kursus tanpa awalan | DIBUNUH 1 failed, 221 passed | utilitas penyelamat |
| 25 | F5 justify-center akhir tanpa awalan | DIBUNUH 1 failed, 221 passed | utilitas penyelamat |
| 26 | F5 min-w-0 opsi soal tanpa awalan | DIBUNUH 1 failed, 221 passed | modal soal bulatan |
| 27 | F Kelola Pertanyaan: `max-lg:min-w-0` pada isian opsi dibuang | DIBUNUH 1 failed, 53 passed (hanya `KartuAdminStrukturTest`) | modal kelola pertan |

Ringkasan: 27 dari 27 dibunuh, 0 selamat, 0 tidak ditemukan (mutasi 1-26 atas lima berkas `tests/Feature/Mobile/*`; mutasi 27 atas `KartuAdminStrukturTest`).

## Mutasi pada harness Chromium (bukan PHPUnit)

| Mutasi | Ukuran | Tanpa mutasi | Dengan mutasi | Hasil |
|---|---|---|---|---|
| M15: `max-lg:break-all` dibuang dari email Pengguna (akun id 52, email 65 huruf, 360x640, pencarian "wulandari") | tepi kanan ISI kartu / `main.scrollWidth` | 315 px / 360 px | **492 px / 492 px** | terdeteksi oleh `isiKanan` dan `mainSW` (B1 dan B2b); `kartuKanan` (tepi `<tr>`) tetap 332 px dan `docW` tetap 360 px, jadi ukuran lama TIDAK mendeteksinya |
| Kelola Pertanyaan: `min-w-0` belum ada (keadaan sebelum perbaikan, bukan mutasi buatan) | A7 `scrollWidth` panel 320x568 | 320 | 324 | A7 GAGAL sebelum perbaikan, lulus sesudahnya |
