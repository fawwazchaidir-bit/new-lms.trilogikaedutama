# Skenario laporan pemilik: SEBELUM (9cdaef5) vs SESUDAH (HEAD L-15)

Dua tahap yang sama dijalankan lewat antarmuka sungguhan (Chromium, login admin, klik pada Kurikulum dan isi program), 11 langkah: kursus RP (tabel instruksi bagian 1) dan K2 (skenario pemilik). Setelah tiap langkah dicatat (1) video yang tayang di halaman publik (pengunjung tanpa login, permintaan baru) dan (2) apa yang dibaca admin di halaman Kurikulum.
Alat: `repro-laporan.cjs` (di luar repo).

**Video yang tayang IDENTIK sebelum dan sesudah di semua 11 langkah** (aturan pemilihan tidak berubah). Yang berubah hanya apa yang dibaca admin.

| Kursus | Langkah admin | Video yang tayang di halaman program | SEBELUM: yang dilihat admin di Kurikulum | SESUDAH: yang dilihat admin di Kurikulum |
|---|---|---|---|---|
| RP | 0. keadaan awal (tanpa Pratinjau, tanpa Video perkenalan) | (tidak ada) | tidak ada petunjuk sumber video | "Belum ada video pratinjau di halaman program. Tandai satu pelajaran video YouTube sebagai Pratinjau, atau isi Video perkenalan."; tanpa lencana |
| RP | 1. Pratinjau pelajaran A dinyalakan | `RPvideoA001` (Pelajaran A (video)) | tidak ada petunjuk sumber video | "Video pratinjau di halaman program: Pelajaran A (video) (dari pelajaran Pelajaran A (video))"; lencana "Tayang di halaman program" pada: Pelajaran A (video) |
| RP | 2. Pratinjau A dimatikan | (tidak ada) | tidak ada petunjuk sumber video | "Belum ada video pratinjau di halaman program. Tandai satu pelajaran video YouTube sebagai Pratinjau, atau isi Video perkenalan."; tanpa lencana |
| RP | 3. Pratinjau dipindah ke B | `RPvideoB002` (Pelajaran B (video)) | tidak ada petunjuk sumber video | "Video pratinjau di halaman program: Pelajaran B (video) (dari pelajaran Pelajaran B (video))"; lencana "Tayang di halaman program" pada: Pelajaran B (video) |
| RP | 4. Tautan video B diganti | `RPvideoB003` (Pelajaran B (video)) | tidak ada petunjuk sumber video | "Video pratinjau di halaman program: Pelajaran B (video) (dari pelajaran Pelajaran B (video))"; lencana "Tayang di halaman program" pada: Pelajaran B (video) |
| RP | 5. Video perkenalan (intro_video_url) diisi | `RPintroVid1` (Video perkenalan) | tidak ada petunjuk sumber video | "Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)"; tanpa lencana |
| RP | 6. Pratinjau B dimatikan, Video perkenalan masih terisi | `RPintroVid1` (Video perkenalan) | tidak ada petunjuk sumber video | "Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)"; tanpa lencana |
| K2 | 0. keadaan awal: Video perkenalan terisi + pelajaran Pratinjau menyala | `K2IntroVid1` (Video perkenalan) | tidak ada petunjuk sumber video | "Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)"; tanpa lencana |
| K2 | 1. Pratinjau pelajaran DIMATIKAN (laporan pemilik) | `K2IntroVid1` (Video perkenalan) | tidak ada petunjuk sumber video | "Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)"; tanpa lencana |
| K2 | 2. tautan pelajaran diganti (pratinjau masih mati) | `K2IntroVid1` (Video perkenalan) | tidak ada petunjuk sumber video | "Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)"; tanpa lencana |
| K2 | 3. dikembalikan: Pratinjau menyala lagi dengan tautan asli | `K2IntroVid1` (Video perkenalan) | tidak ada petunjuk sumber video | "Video pratinjau di halaman program: Video perkenalan (dari Video perkenalan)"; tanpa lencana |

Intinya, langkah K2.1 dan RP.6 (laporan pemilik): pratinjau pelajaran dimatikan atau diganti, video di halaman program tetap Video perkenalan. SEBELUM: tidak ada petunjuk di layar mana pun. SESUDAH: kotak di atas daftar modul menyebut "Video perkenalan (dari Video perkenalan)" dengan tautan "Ubah Video perkenalan"; di modal pelajaran yang Pratinjau-nya dinyalakan muncul peringatan kuning (lihat `sesudah-modal-k2-pratinjau-1440x900.jpg`); halaman isi program menyebut "Sedang tayang ..." (lihat `sesudah-isi-program-k2-1440x900.jpg`).

Catatan jujur: pada sumber pelajaran judul tertulis dua kali ("Video pratinjau di halaman program: X (dari pelajaran X)"); itu teks template instruksi apa adanya (usulan S22, tidak diambil).
