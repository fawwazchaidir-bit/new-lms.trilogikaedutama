# Pemutar pelajaran berbahasa Indonesia

Permintaan pemilik, 2 Januari 2027 ("kerjakan keduanya"): teks pemutar pelajaran yang masih Inggris. Ini menutup butir **U4** di `INSTRUKSI-DEV-L16-MOBILE-ANDROID-IOS.md` ("Seragamkan teks kelas ke bahasa Indonesia?") yang semula ditunda karena panjang teks di bar sempit HP dikunci tes tata letak L-16. Inventaris dibuat oleh pembaca independen yang membaca seluruh `show.blade.php`, pemutar kuis dan tes, formulir tugas, halaman selesai kelas, JavaScript viewer, dan pesan PHP; panjang teks baru **diukur di Chromium** (320, 360, 390, 412, 640, 740, 844 px), bukan diperkirakan.

## Yang diubah

| Tempat | Sebelum | Sesudah |
|---|---|---|
| Bar pelajaran (HP), tombol tengah | Mark Complete / Watch to Complete / Completed | **Tandai Selesai** / **Tonton sampai Selesai** / **Selesai** |
| Bar pelajaran, kiri dan kanan | Previous Lesson / Next Lesson | **Materi Sebelumnya** / **Materi Berikutnya** (teks hanya tampil dari 640 px; di bawahnya ikon dan teks pembaca layar) |
| Toolbar viewer PDF | Previous / Page / Next, tooltip Zoom In, Zoom Out, Hand Tool (Pan), overlay "Loading PDF..." | **Sebelumnya** / **Halaman** / **Berikutnya**, tooltip **Perbesar**, **Perkecil**, **Alat Geser**, overlay **Memuat PDF...** |
| Panel Materi | "6 of 12 lessons completed (50%)", "30 min", butir "Final Assignment" | "6 dari 12 materi selesai (50%)", "30 menit", "Tugas Akhir" |
| Kaki pelajaran | "Module: ..." (dua tempat) | "Modul: ..." |
| Keadaan kosong | "Select a lesson to start learning" | "Pilih materi untuk mulai belajar" |
| Header Post-Test | "Passing: 60%" | "Nilai min: 60%" |
| Kartu Tugas Akhir | subjudul "Final Assignment" di bawah judul "Tugas Akhir"; blok "Submission Terakhir" | subjudul dihapus (kembar dengan judul di atasnya); "Pengumpulan Terakhir" |
| Tanggal di kartu tugas (batas waktu, dikumpulkan, dikirim pada) | `format()`: Mei, Agustus, Oktober, Desember tampil May, Aug, Oct, Dec | `translatedFormat()`: mengikuti bahasa aplikasi (mis. "05 Mei 2027"), sama dengan email |
| Kalimat Pre-Test dan Post-Test, dan 7 pesan di `Show.php` | "course ini" | "kursus ini" (sama dengan `Completion.php`) |
| Banner Mode Preview dan pesannya | "lesson ini ... Progress tidak akan dicatat", "progress tidak dicatat" | "materi ini ... Progres tidak akan dicatat", "progres tidak dicatat" (judul "Mode Preview" tetap) |
| Video unggahan, konten cadangan | "Your browser does not support the video tag." | "Peramban Anda tidak mendukung pemutar video." |
| Tombol beli di bar untuk pengunjung | "Beli Full Course" | "Beli Kursus" |
| Tombol kembali header kelas (nama aksesibel) | "Kembali ke dashboard" | "Kembali ke dasbor" |
| Respons berkas dokumen hilang | "Document not found." | "Dokumen tidak ditemukan." |
| Kategori kosong di kartu kursus (katalog, beranda, modal selesai) | "Uncategorized" | "Tanpa Kategori" |

## Keputusan desain

- **"Materi Sebelumnya/Berikutnya" di bar, "Sebelumnya/Berikutnya" di toolbar PDF.** Memakai kata yang sama di keduanya membuat tes yang menghitung tombol per halaman (mis. satu tautan "Sebelumnya" per halaman) menghitung dua, dan menyulitkan pembaca layar membedakan pindah materi dari pindah halaman PDF. Bar lebar 640 px ke atas memuat "Materi Sebelumnya" (195 px) dan "Materi Berikutnya" (182 px) bersama tombol tengah tanpa sesak.
- **"Nilai min:" bukan "Nilai minimum:"** di header Post-Test: "Nilai minimum: 60%" membuat ketiga butir header membungkus dua baris di 320 px (terukur: tinggi 40 px), sedangkan "Nilai min: 60%" tetap satu baris (20 px) seperti sebelumnya. Singkatan "Min" sudah dipakai di panel ("3 soal • Min: 70%").
- **Istilah serapan yang lazim dalam kalimat Indonesia sengaja dibiarkan**: Quiz (Mulai Quiz, Submit Quiz), Submit, Upload, Feedback, Review Jawaban, Pre-Test, Post-Test, Mode Preview, "drag & drop". "Submit Quiz" juga dikunci tes tata letak (tombol satu baris di 320 px).
- **Predikat sertifikat** ("Very Good", "Good", "Sufficient") adalah nilai data yang tersimpan dan tercetak di PDF sertifikat dwibahasa (keputusan E12); mengubahnya butuh migrasi data dan perubahan sertifikat, bukan PR bahasa.

## Yang dikerjakan paket lain atau sengaja ditunda

- **Layout ruang kelas** (`layouts/classroom`): judul tab dan header desktop "Classroom", menu akun "Dashboard" dan "Log Out" diindonesiakan di PR paket menu peserta dan footer (PR 86: "Ruang Kelas", "Dasbor", "Keluar"). PR ini hanya mengubah `aria-label` tombol kembali di baris yang berbeda, sehingga kedua PR digabung tanpa konflik.
- **Kata "course" di katalog dan beranda** ("Cari course...", "Course Populer", "Jelajahi Course", "Belum ada course tersedia"): istilah "course" sudah lazim, sedangkan menu memakai "Kelas" dan pesan memakai "kursus". Memilih satu istilah (kelas, kursus, atau course) adalah keputusan pemilik; di luar PR ini.
- **Keseragaman istilah tes dan kuis** ("Post Test" tanpa tanda hubung di daftar syarat dan halaman selesai, "Kuis" di halaman tidak lulus, "Selanjutnya" di kuis vs "Berikutnya", "Nilai minimum" vs "Nilai min" vs "Min:", "File" vs "berkas"): kebiasaan lama, tidak memecahkan tes; dapat diseragamkan di paket istilah bila diinginkan.

## Pengukuran di Chromium

Harness L-16a dan L-16b dijalankan pada kode baru (database lokal khusus uji):

- L-16a `kerangka`, `bar`, `menu` (320x568, 360x640, 390x844 dan ukuran lain di harness): **562 dari 562 lulus**.
- L-16b `pdf`, `layar-penuh`, `tablet`, `desktop`: **289 dari 289 lulus** (toolbar PDF tanpa luapan di 640, 740, 844 px; tombol 149x44, 44x44, 137x44 px).
- Probe tambahan: "Tonton sampai Selesai" (21 huruf) **tetap satu baris** di tombol tengah pada 320 px (lebar 240 px), begitu juga di 360, 390, 412, 640, dan 844 px; "Tandai Selesai" satu baris pada 320 dan 360 px; tidak ada luapan horizontal halaman.

## Pengujian

- `tests/Feature/Kelas/PemutarPelajaranBahasaIndonesiaTest.php` (10 tes): bar dan panel, label selesai/tunggu video, toolbar PDF dan pembedaan dari bar, header kelas dan video cadangan, keadaan kosong dan pesan PHP, kalimat Pre/Post-Test, subjudul Tugas Akhir dan kategori kosong, pemindai teks Inggris yang dikenal di tujuh berkas pemutar, dan penjaga istilah serapan. Uji mutasi (diukur pada sembilan tes pertama): mengembalikan sembilan berkas view dan PHP ke keadaan `main` menggagalkan delapan dari sembilan (yang kesembilan adalah penjaga istilah serapan). Tes kesepuluh (format tanggal) bersifat pemindai statis.
- Tes lama yang mengunci teks Inggris diperbarui: `BarNavigasiPelajaranHpTest`, `ViewerPdfHpStrukturTest`, `CadanganVhLayarMiringTest`, `KerangkaKelasHpTest`, `MarkCompleteButtonTest`, `YoutubeLessonTest`, `ClassroomPerformanceTest`, `TeksMasaAksesPenjagaTest`, `PerpanjanganKursusTakDapatDiperpanjangTest` (asersi "tidak ada Beli Full Course" kini mengarah ke teks baru supaya tidak lulus sia-sia).
- Harness Chromium yang memakai teks lama diperbarui dan dicek sintaksnya: L-16a (`e2e.cjs`, `seed-l16a.php`, README), L-16b (`e2e-pdf.cjs`), paket-c (`harness-viewer-pdf`, `harness-video-youtube`), paket-d (`harness-header-keamanan`). Yang **tidak** dijalankan ulang: harness paket-c video YouTube dan paket-d header keamanan (butuh peramban yang dapat memuat YouTube atau peniruan khusus), dan suite `kunci` L-16a (layar terkunci 65 detik nyata).
