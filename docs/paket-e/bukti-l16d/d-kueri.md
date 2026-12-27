# Jumlah kueri per komponen: SEBELUM (498df0c) vs SESUDAH (HEAD)

Alat: `d16-qcount.php` (pembantu di luar repo; memuat aplikasi di dalam proses, `DB::listen`), DB sama, `--repeat 3` (nilai putaran terakhir = cache Blade hangat). `GET` = halaman penuh lewat kernel HTTP sebagai peran itu (middleware, Gate, layout, sidebar ikut terhitung); `mount`, `cari`, `hal. 2` = `Livewire::actingAs(...)->test(Komponen)` (mount + render, lalu isi pencarian, lalu `gotoPage(2)`). Sel `a -> b` = beda; satu angka = sama.

## Lima komponen berkartu (butir 3)

| kasus | peran | GET | mount | cari | hal. 2 | HTML (B) | simpul DOM |
|---|---|---|---|---|---|---|---|
| transaksi | superadmin | 15 | 13 | 11 | 13 | 122546 -> 151802 | 1745 -> 1815 |
| pengguna | superadmin | 5 | 3 | 3 | 3 | 108751 -> 126492 | 1315 -> 1357 |
| enrollment | superadmin | 7 | 5 | 5 | 5 | 111804 -> 142481 | 1454 -> 1484 |
| tugas_harian_K1 | superadmin | 18 | 11 | 6 | 10 | 92317 -> 110740 | 1166 -> 1166 |
| tugas_akhir_K1 | superadmin | 15 | 8 | 8 | 6 | 111818 -> 133673 | 1432 -> 1432 |
| tugas_akhir_K1_standalone | superadmin | 10 | - | - | - | 108591 -> 129952 | 1383 -> 1383 |

## Peran lain pada komponen yang sama dan halaman lain yang disentuh L-16d

| kasus | peran | GET | mount | cari | hal. 2 | HTML (B) | simpul DOM |
|---|---|---|---|---|---|---|---|
| nilai_K1 | superadmin | 43 | 41 | 41 | 41 | 109826 -> 114131 | 1916 -> 1918 |
| kurikulum_K1 | superadmin | 6 | - | - | - | 212655 -> 224470 | 2035 -> 2035 |
| posttest_K1 | superadmin | 17 | - | - | - | 132706 -> 146112 | 1750 -> 1774 |
| pretest_K1 | superadmin | 7 | - | - | - | 93968 -> 100764 | 1213 -> 1213 |
| kursus | superadmin | 9 | - | - | - | 159755 -> 167820 | 1451 -> 1471 |
| dashboard | superadmin | 16 | - | - | - | 63149 -> 64224 | 780 -> 780 |
| promo | superadmin | 5 | - | - | - | 67216 -> 68077 | 790 -> 790 |
| bantuan_artikel | superadmin | 6 | - | - | - | 81830 -> 84979 | 943 -> 963 |
| fms | superadmin | 14 | - | - | - | 79311 -> 80483 | 1435 -> 1435 |
| inhouse | superadmin | 7 | - | - | - | 62478 -> 63650 | 871 -> 871 |
| tugas_harian_K1__admin | admin | 18 | 11 | 6 | 10 | 92335 -> 110758 | 1166 -> 1166 |
| tugas_harian_K1__instrA | instrA | 18 | 11 | 6 | 10 | 82468 -> 100891 | 1070 -> 1070 |
| tugas_akhir_K1__instrA | instrA | 15 | 8 | 8 | 6 | 101969 -> 123824 | 1336 -> 1336 |
| nilai_K1__instrA | instrA | 43 | 41 | 41 | 41 | 99977 -> 104282 | 1820 -> 1822 |
| transaksi__admin | admin | 15 | 13 | 11 | 13 | 122564 -> 151820 | 1745 -> 1815 |
| pengguna__admin | admin | 5 | 3 | 3 | 3 | 103351 -> 119667 | 1273 -> 1305 |

Jumlah sel kueri yang berbeda antara sebelum dan sesudah: **0**.
