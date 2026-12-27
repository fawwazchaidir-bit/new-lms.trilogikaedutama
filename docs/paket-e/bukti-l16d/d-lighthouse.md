Lighthouse 13.9.1 (pengaturan seluler bawaan Lighthouse), median 3 run per halaman, cookie sesi dari login form, font/CDN/pelacak diblokir.

| halaman | kinerja | aksesibilitas | praktik terbaik | LCP (ms) | TBT (ms) | CLS | audit aksesibilitas gagal (sesudah) | audit praktik terbaik gagal (sesudah) |
|---|---|---|---|---|---|---|---|---|
| Transaksi (superadmin) | 97 -> 96 | 91 | 100 | 1980 -> 2130 | 104 -> 102 | 0 | color-contrast(5), select-name(1) | - |
| Pengguna (superadmin) | 97 | 96 -> 100 | 100 | 1980 -> 1981 | 39 -> 53 | 0 | - | - |
| Pendaftaran Manual (superadmin) | 97 -> 96 | 90 | 100 | 1982 -> 2132 | 72 -> 58 | 0 | color-contrast(2), label(1) | - |
| Tugas Harian, tab Edit Kursus (superadmin) | 98 -> 97 | 95 | 100 | 1830 -> 1981 | 58 -> 52 | 0 | select-name(2) | - |
| Kurikulum (instruktur A) | 94 | 93 | 96 | 2430 -> 2431 | 48 -> 54 | 0 | color-contrast(4), heading-order(1) | errors-in-console(3) |
| Post-Test (instruktur A) | 97 -> 96 | 94 | 100 | 1982 -> 2130 | 104 -> 98 | 0 | label(5) | - |
| Nilai Peserta (instruktur A) | 98 -> 97 | 91 -> 95 | 100 | 1830 -> 1981 | 55 -> 56 | 0 | select-name(1) | - |
