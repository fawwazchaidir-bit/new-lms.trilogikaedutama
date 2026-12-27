# Aturan unggah tugas harian dan Tugas Akhir: jenis x ukuran x hasil, SEBELUM dan SESUDAH

Diukur `upload-probe.cjs` (alat ukur tahap baseline; Chromium 390x844 sentuh; peserta kosong; tiap kasus: pilih berkas, tekan Kirim, catat hasil, DB, dan disk; data dikembalikan sesudah kasus yang diterima). SEBELUM = salinan dasar `15fe595` (port 8259), SESUDAH = HEAD d5ec82d (port 8258), DB MariaDB sementara dan storage sementara yang SAMA; `upload_max_filesize=12M`, `post_max_size=16M`.
Kolom SEBELUM identik dengan pengukuran tahap baseline (`before/upload`, DB fixture lain, kode sama). "tanpa unggah" = tidak ada permintaan `livewire/upload-file` (ditolak di browser). Berkas "samaran" (PHP/HTML bernama .jpg/.png) lolos pemeriksaan nama di browser dan ditolak server dari ISI yang dikenali. HEIC iPhone ASLI tidak diuji (hanya berkas sintetis): unverified.

| Berkas | Ukuran | Tugas harian SEBELUM | Tugas harian SESUDAH | Tugas Akhir SEBELUM | Tugas Akhir SESUDAH |
|---|---|---|---|---|---|
| `foto-kecil.jpg` | 129 KB (131.807 B) | ditolak server (jenis) | diterima | diterima | diterima |
| `foto-kamera.jpg` | 6,6 MB (6.954.332 B) | ditolak server (jenis) | diterima | diterima | diterima |
| `foto.png` | 15 KB (15.049 B) | ditolak server (jenis) | diterima | diterima | diterima |
| `foto-lebar.png` | 11,0 MB (11.484.556 B) | ditolak server (jenis) | ditolak di browser (ukuran > 10 MB), tanpa unggah | ditolak server (ukuran > 10 MB) | ditolak di browser (ukuran > 10 MB), tanpa unggah |
| `pdf-4mb.pdf` | 4,0 MB (4.200.899 B) | diterima | diterima | diterima | diterima |
| `pdf-6mb.pdf` | 6,0 MB (6.298.051 B) | ditolak server (ukuran > 5 MB) | diterima | diterima | diterima |
| `foto-10mb-pas.jpg` | 10,0 MB (10.485.760 B) | ditolak server (jenis) | diterima | diterima | diterima |
| `foto-10mb-lebih1.jpg` | 10,0 MB (10.485.761 B) | ditolak server (jenis) | ditolak di browser (ukuran > 10 MB), tanpa unggah | ditolak server (ukuran > 10 MB) | ditolak di browser (ukuran > 10 MB), tanpa unggah |
| `foto-11mb.jpg` | 11,0 MB (11.534.336 B) | ditolak server (jenis) | ditolak di browser (ukuran > 10 MB), tanpa unggah | ditolak server (ukuran > 10 MB) | ditolak di browser (ukuran > 10 MB), tanpa unggah |
| `foto-13mb.jpg` | 13,0 MB (13.631.488 B) | unggahan sementara gagal 422 (> 12 MB): pesan mentah | ditolak di browser (ukuran > 10 MB), tanpa unggah | unggahan sementara gagal 422 (> 12 MB): pesan mentah | ditolak di browser (ukuran > 10 MB), tanpa unggah |
| `jawaban.zip` | 135 B (135 B) | diterima | diterima | diterima | diterima |
| `gambar.svg` | 124 B (124 B) | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah |
| `animasi.gif` | 67 B (67 B) | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah |
| `halaman.html` | 51 B (51 B) | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah |
| `shell.php` | 21 B (21 B) | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah | ditolak server (jenis) | ditolak di browser (jenis), tanpa unggah |
| `shell-samaran.jpg` | 21 B (21 B) | ditolak server (jenis) | ditolak server (jenis) | ditolak server (jenis) | ditolak server (jenis) |
| `html-samaran.png` | 38 B (38 B) | ditolak server (jenis) | ditolak server (jenis) | ditolak server (jenis) | ditolak server (jenis) |
| `polyglot.jpg` | 7 KB (7.012 B) | ditolak server (jenis) | diterima | diterima | diterima |
| `foto-sintetis.heic` | 224 B (224 B) | ditolak server (jenis) | ditolak di browser (HEIC), tanpa unggah | ditolak server (jenis) | ditolak di browser (HEIC), tanpa unggah |

## Pesan galat persis

**SEBELUM, tugas harian:**
- "Berkas tugas harus berupa berkas dengan tipe: pdf, doc, docx, xls, xlsx, zip, rar." (15 berkas)
- "Berkas tugas tidak boleh berukuran lebih dari 5120 kilobita." (1 berkas)
- "taskFile gagal diunggah." (1 berkas)
- "Berkas tugas wajib diisi." (1 berkas)

**SEBELUM, Tugas Akhir:**
- "Ukuran file maksimal 10MB." (3 berkas)
- "file gagal diunggah." (1 berkas)
- "File tugas wajib diupload." (1 berkas)
- "Tipe file tidak diizinkan. Gunakan PDF, Word, Excel, PowerPoint, ZIP/RAR, atau gambar (JPG/PNG)." (7 berkas)

**SESUDAH, tugas harian:**
- "Berkas "foto-lebar.png" berukuran 11,0 MB, melebihi batas 10 MB. Perkecil berkas, atau kirim sebagai PDF/ZIP." (1 berkas)
- "Pilih berkas jawaban terlebih dahulu." (9 berkas)
- "Berkas "foto-10mb-lebih1.jpg" berukuran 10.241 KB, melebihi batas 10 MB. Perkecil berkas, atau kirim sebagai PDF/ZIP." (1 berkas)
- "Berkas "foto-11mb.jpg" berukuran 11,0 MB, melebihi batas 10 MB. Perkecil berkas, atau kirim sebagai PDF/ZIP." (1 berkas)
- "Berkas "foto-13mb.jpg" berukuran 13,0 MB, melebihi batas 10 MB. Perkecil berkas, atau kirim sebagai PDF/ZIP." (1 berkas)
- "Berkas "gambar.svg" tidak bisa dikirim karena jenisnya tidak didukung. Gunakan PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG." (1 berkas)
- "Berkas "animasi.gif" tidak bisa dikirim karena jenisnya tidak didukung. Gunakan PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG." (1 berkas)
- "Berkas "halaman.html" tidak bisa dikirim karena jenisnya tidak didukung. Gunakan PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG." (1 berkas)
- "Berkas "shell.php" tidak bisa dikirim karena jenisnya tidak didukung. Gunakan PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG." (1 berkas)
- "Jenis berkas tidak didukung. Gunakan PDF, Word, Excel, ZIP, RAR, atau foto JPG/PNG (foto HEIC dari iPhone: ubah ke JPG dulu)." (2 berkas)
- "Berkas "foto-sintetis.heic" berformat HEIC (foto iPhone) dan belum didukung. Ubah ke JPG atau PNG dulu: di iPhone buka Pengaturan > Kamera > Format > Paling Kompatibel, lalu foto ulang." (1 berkas)

**SESUDAH, Tugas Akhir:**
- "Berkas "foto-lebar.png" berukuran 11,0 MB, melebihi batas 10 MB. Perkecil berkas, atau kirim sebagai PDF/ZIP." (1 berkas)
- "File tugas wajib diupload." (9 berkas)
- "Berkas "foto-10mb-lebih1.jpg" berukuran 10.241 KB, melebihi batas 10 MB. Perkecil berkas, atau kirim sebagai PDF/ZIP." (1 berkas)
- "Berkas "foto-11mb.jpg" berukuran 11,0 MB, melebihi batas 10 MB. Perkecil berkas, atau kirim sebagai PDF/ZIP." (1 berkas)
- "Berkas "foto-13mb.jpg" berukuran 13,0 MB, melebihi batas 10 MB. Perkecil berkas, atau kirim sebagai PDF/ZIP." (1 berkas)
- "Berkas "gambar.svg" tidak bisa dikirim karena jenisnya tidak didukung. Gunakan PDF, Word, Excel, PowerPoint, ZIP/RAR, atau gambar (JPG/PNG)." (1 berkas)
- "Berkas "animasi.gif" tidak bisa dikirim karena jenisnya tidak didukung. Gunakan PDF, Word, Excel, PowerPoint, ZIP/RAR, atau gambar (JPG/PNG)." (1 berkas)
- "Berkas "halaman.html" tidak bisa dikirim karena jenisnya tidak didukung. Gunakan PDF, Word, Excel, PowerPoint, ZIP/RAR, atau gambar (JPG/PNG)." (1 berkas)
- "Berkas "shell.php" tidak bisa dikirim karena jenisnya tidak didukung. Gunakan PDF, Word, Excel, PowerPoint, ZIP/RAR, atau gambar (JPG/PNG)." (1 berkas)
- "Tipe file tidak diizinkan. Gunakan PDF, Word, Excel, PowerPoint, ZIP/RAR, atau gambar (JPG/PNG)." (2 berkas)
- "Berkas "foto-sintetis.heic" berformat HEIC (foto iPhone) dan belum didukung. Ubah ke JPG atau PNG dulu: di iPhone buka Pengaturan > Kamera > Format > Paling Kompatibel, lalu foto ulang." (1 berkas)

## Bilah kemajuan (unggahan dilambatkan lewat CDP; event `livewire-upload-progress`)

| Form | Berkas | Kecepatan | Durasi | Event | Persen awal -> akhir | Sampel DOM beda |
|---|---|---|---|---|---|---|
| tugas | pdf-4mb.pdf | 600 KB/s | 7.3 dtk | 69 progress dari 70 | 2 -> 100 | 10 dari 10 |
| akhir | foto-kamera.jpg | 900 KB/s | 7.9 dtk | 75 progress dari 76 | 1 -> 100 | 11 dari 11 |

Sebelum (baseline): bilah tak-tentu tanpa angka; event yang sama terkirim (68-76) tetapi tidak ditampilkan. Persen tampil di kartu ("4,0 MB - mengunggah 46%"; terbaca `aria-valuenow` 34, 35, 37, ..., 46 pada `bukti.cjs`); pendeteksi teks persen milik probe ini tidak membaca kartu baru, jadi kolom "adaTeksPersen" probe tidak dipakai.
