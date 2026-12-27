# Ukuran render komponen (kueri, HTML, simpul DOM): SEBELUM (498df0c) vs SESUDAH

Alat: Livewire::test() sebagai peran yang berhak, fixture seed-l16d.php, MariaDB, 3 percobaan (kueri/byte/simpul tetap; waktu ms median kasar). Tidak ada PHP produksi yang berubah, jadi kueri, aksi (wire:click), dan wire:key identik.

| Komponen (peran) | kueri | HTML byte (gzip) | simpul DOM | wire:click | wire:key |
|---|---|---|---|---|---|
| TransactionManager (admin) | 13 -> 13 | 89.877 (6.789) -> 119.127 (7.966) | 509 -> 544 | 40 -> 40 | 18 -> 18 |
| UserManager (admin) | 3 -> 3 | 70.669 (4.943) -> 86.909 (5.525) | 314 -> 330 | 24 -> 24 | 6 -> 6 |
| ManualEnrollment (admin) | 5 -> 5 | 79.137 (5.551) -> 109.814 (6.330) | 452 -> 467 | 38 -> 38 | 21 -> 21 |
| LessonSubmissionManager (pemilik, kursus 1) | 10 -> 10 | 56.380 (4.393) -> 74.095 (4.993) | 315 -> 315 | 23 -> 23 | 2 -> 2 |
| SubmissionManager (pemilik, kursus 1) | 7 -> 7 | 75.899 (4.157) -> 96.813 (5.051) | 425 -> 425 | 14 -> 14 | 0 -> 0 |
| PostTestManager (pemilik, kursus 1) | 12 -> 12 | 99.971 (5.943) -> 113.377 (6.440) | 407 -> 419 | 44 -> 44 | 16 -> 16 |
| PreTestManager (pemilik, kursus 1) | 3 -> 3 | 61.283 (3.560) -> 68.079 (3.759) | 298 -> 298 | 27 -> 27 | 0 -> 0 |

Kenaikan HTML 7-31 KB mentah per halaman (gzip +0,2 s.d. +1,2 KB) berasal dari kelas utilitas max-lg: dan label teks tombol; simpul DOM naik 0-35 (hanya label teks tombol dan pembungkus label kotak centang).
