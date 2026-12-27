| halaman | kode | byte sebelum | byte sesudah | hasil |
|---|---|---|---|---|
| Beranda (tamu) (/) | 200 | 37341 | 37341 | identik (sesudah normalisasi) |
| Daftar kursus (tamu) (/courses) | 200 | 29405 | 29405 | identik (sesudah normalisasi) |
| Halaman program (tamu) (/courses/full-stack-web-dev-react-node) | 200 | 24003 | 24003 | identik (sesudah normalisasi) |
| Pusat Bantuan (tamu) (/help-center) | 200 | 21984 | 21984 | identik (sesudah normalisasi) |
| Dasbor peserta (/dashboard) | 200 | 31652 | 31652 | identik (sesudah normalisasi) |
| Profil peserta (/profile) | 200 | 24253 | 24253 | identik (sesudah normalisasi) |
| Kelas: video (pelajaran 1) (/courses/full-stack-web-dev-react-node/learn/what-is-full-stack-development-1-mnrjx) | 200 | 33668 | 33668 | identik (sesudah normalisasi) |
| Kelas: teks (pelajaran 2) (/courses/full-stack-web-dev-react-node/learn/setting-up-the-environment-1-vycsw) | 200 | 22946 | 22946 | identik (sesudah normalisasi) |
| Kelas: kuis (pelajaran 4) (/courses/full-stack-web-dev-react-node/learn/intro-quiz-1-o8loc) | 200 | 22946 | 22946 | identik (sesudah normalisasi) |
| Kelas: PDF (pelajaran 110) (/courses/full-stack-web-dev-react-node/learn/materi-pdf-uji) | 200 | 22946 | 22946 | identik (sesudah normalisasi) |
| Kelas: tugas (pelajaran 111) (/courses/full-stack-web-dev-react-node/learn/tugas-praktik-uji) | 200 | 22946 | 22946 | identik (sesudah normalisasi) |
| Kelas (pratinjau staf, superadmin): video (/courses/full-stack-web-dev-react-node/learn/what-is-full-stack-development-1-mnrjx) | 200 | 37837 | 37837 | identik (sesudah normalisasi) |
| Kelas (pratinjau staf, superadmin): teks (/courses/full-stack-web-dev-react-node/learn/setting-up-the-environment-1-vycsw) | 200 | 38753 | 38753 | identik (sesudah normalisasi) |
| Kelas (pratinjau staf, superadmin): kuis (/courses/full-stack-web-dev-react-node/learn/intro-quiz-1-o8loc) | 200 | 40533 | 40533 | identik (sesudah normalisasi) |
| Kelas (pratinjau staf, superadmin): PDF (/courses/full-stack-web-dev-react-node/learn/materi-pdf-uji) | 200 | 42280 | 42280 | identik (sesudah normalisasi) |
| Kelas (pratinjau staf, superadmin): tugas (/courses/full-stack-web-dev-react-node/learn/tugas-praktik-uji) | 200 | 41330 | 41330 | identik (sesudah normalisasi) |
| Kelas (pratinjau staf, superadmin): Post-Test (/courses/full-stack-web-dev-react-node/learn/post-test) | 200 | 36670 | 36670 | identik (sesudah normalisasi) |
| Kelas (pratinjau staf, superadmin): Pre-Test (/courses/full-stack-web-dev-react-node/learn/pre-test) | 200 | 36799 | 36799 | identik (sesudah normalisasi) |
| Kelas (pratinjau staf, superadmin): Tugas Akhir (/courses/full-stack-web-dev-react-node/learn/final-assignment) | 200 | 35020 | 35020 | identik (sesudah normalisasi) |

Halaman berbeda: 0 dari 19.

Catatan: HTML mentah diambil dari kedua server (DB yang sama) lalu dinormalkan (token CSRF, `wire:id`/`wire:snapshot`/`wire:effects`, nama berkas CSS berhash `app-XXXXXXXX.css`, alamat dan port server, atribut Alpine `_x_*`, spasi). Setiap halaman diambil tiga kali (sebelum, sesudah, sebelum) untuk mendeteksi halaman yang berubah oleh kunjungan itu sendiri; tidak ada yang berubah. BARIS PESERTA pelajaran 2, 4, 110, 111 (`student1`) menghasilkan halaman program yang sama (peserta uji belum membuka pelajaran 1 sehingga pelajaran berikutnya terkunci oleh kunci urutan dan dialihkan): baris itu hanya membuktikan pengalihan yang sama; halaman pelajaran NYATA diuji lewat baris "pratinjau staf" (superadmin, mode preview tanpa kunci urutan) untuk video, teks, kuis, PDF, tugas, Post-Test, Pre-Test, dan Tugas Akhir. Satu-satunya selisih mentah adalah nama berkas CSS berhash (build baru) dan port server.
