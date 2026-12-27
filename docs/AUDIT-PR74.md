# Audit PR #74 — L-16b: PDF, materi teks, dan tugas nyaman di HP (Android/iOS)

Tanggal: 27 Des 2026 · Head: `1b58292` · Sudah memuat `main` @ `498df0c` · Spesifikasi: instruksi L-16 §4 (termasuk §4.4 dari audit #73)

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **7.053 lulus, 0 gagal** (42 menit di mesin auditor) |
| CI GitHub PHP 8.2/8.3, bundel Vite | hijau (job test terlama ±25 menit dari batas 40) |
| Migrasi | tidak ada |
| `app/` | hanya `Classroom/Show.php` (aturan unggah tugas harian, keputusan U1) |
| Test lama diubah | tidak ada (6 berkas test baru) |
| Build | build ulang identik dengan yang di-commit |
| Pratinjau visual untuk pemilik | https://claude.ai/artifact/KGNKvUZEMG34ZGpnHGS2jD |

**Putusan: layak merge.** Uji HP nyata tetap wajib sebelum rilis gabungan.

## Yang terbukti
- **Unggah tugas harian (U1):**
  - aturan `required|file|mimes:pdf,doc,docx,xls,xlsx,zip,rar,jpg,jpeg,png|max:10240`, plus penolakan berkas 0 byte di server;
  - jenis dibaca dari **isi** berkas, sehingga PHP/HTML/SVG/GIF/HEIC yang diberi nama `.jpg` ditolak, dan nama berakhiran `.php` diblok Livewire;
  - PPT/PPTX tidak diterima, tanpa atribut `capture`, satu berkas;
  - pesan galat berbahasa Indonesia;
  - **penyimpanan tetap** di disk privat `local`, folder `lesson_submissions`, dengan nama acak;
  - tugas yang sudah dinilai tetap tidak bisa diganti; jalur unduh dan pemeriksaan akses (N5) tidak berubah;
  - batas unggah sementara Livewire 12 MB memuat 10 MB.
- **Unggah di HP:** kartu berkas (nama, ukuran, pratinjau foto), bilah kemajuan dengan Batalkan, dan pemeriksaan ukuran/jenis di browser (hanya kenyamanan; server tetap memvalidasi).
- **Viewer PDF:**
  - di HP tinggi mengikuti dokumen, bar kontrol selalu terlihat; desktop tetap `lg:h-[85vh]`;
  - geser untuk ganti halaman, cubit dibulatkan ke `ZOOM_STEPS` lalu dirender sekali, ketuk dua kali 100↔200%;
  - `touch-action` tidak mengunci gulir vertikal; Hand Tool hanya disembunyikan di layar sentuh;
  - layar penuh berupa lapisan `fixed` (bukan Fullscreen API), dan tombol kembali Android menutup lapisan tanpa keluar dari kelas;
  - `wire:ignore`, objek PDF.js di closure, pembatalan render, `MAX_PIXELS`, dan larangan klik kanan/Ctrl+S tetap ada;
  - semua listener dilepas di `destroy()`.
- **Materi teks:** HTML tetap dibersihkan `RichText::clean()`. Pembungkus tabel/`pre` disisipkan saat tampil (data di database tidak diubah). Kata panjang dipatahkan hanya di HP.
- **§4.4 dikerjakan:** cadangan `vh` sebelum setiap `dvh` di aturan layar miring (ada di CSS hasil build, dikunci `CadanganVhLayarMiringTest`), dan label tombol PDF.
- **Penilaian, progres, gate, Mark Complete, dan kode YouTube tidak berubah.**

## MINOR
1. **Berkas tugas harian lama tidak dihapus saat dikirim ulang** (S29): `updateOrCreate` mengganti `file_path` tanpa menghapus berkas lama. Masalah ini sudah ada sebelumnya; batas 10 MB memperbesarnya. Seorang peserta bisa memenuhi disk dengan mengunggah ulang berkali-kali (dibatasi throttle Livewire 20 unggahan per menit). **Perbaiki di PR rapi-rapi:** hapus berkas lama setelah berhasil diganti, seperti di Tugas Akhir.
2. Kait (`$watch`/`$hook`) widget unggah tidak dilepas saat widget hilang. Kebocorannya kecil, karena setiap pelajaran dimuat sebagai halaman penuh.
3. Nama berkas yang sangat panjang (> ±160 byte) yang lolos pemeriksaan browser menghasilkan galat 500 dari Livewire, bukan pesan validasi. Bukan masalah keamanan.
4. Geser untuk ganti halaman juga aktif pada zoom di bawah 100% (instruksi: hanya 100%). Tidak berbahaya.
5. **Memori HP RAM kecil** (S32): viewer kini selebar layar, sehingga zoom 300% pada layar DPR 3 bisa mencapai ±16 MP (±64 MB kanvas). HP 2–3 GB bisa kehabisan memori pada zoom maksimal.

## Untuk diputuskan pemilik (`docs/paket-e/L16B-PDF-MATERI-TUGAS-HP.md`)

| ID | Isi | Saran auditor |
|---|---|---|
| — | Kartu berkas baru (nama, ukuran, pratinjau) juga tampil di desktop (satu-satunya perbedaan desktop yang disengaja) | Setujui (berguna juga di desktop) |
| HEIC | Foto HEIC iPhone ditolak dengan petunjuk mengubah kamera ke "Paling Kompatibel", tanpa konversi otomatis | Setujui; cek di iPhone nyata apakah Safari mengirim JPG |
| S32 | Batas `MAX_PIXELS` 16 MP untuk HP | **Turunkan ke ±8–10 MP khusus layar sentuh** di PR rapi-rapi, atau terima bila uji HP nyata aman |
| S29 | Berkas lama tidak dihapus | Perbaiki di PR rapi-rapi (MINOR 1) |

## Wajib sebelum rilis
- **cPanel → MultiPHP INI Editor:** `upload_max_filesize` ≥ **12M** dan `post_max_size` ≥ **16M**. Tanpa ini, foto 6–10 MB gagal di tahap unggah sementara.
- **Uji HP nyata:**
  - PDF 30 halaman: geser, cubit, layar penuh, dan tombol kembali Android;
  - unggah foto dari kamera dan galeri, termasuk foto HEIC di iPhone.
- **Catatan CI:** suite kini ±25 menit di GitHub dari batas 40. Pantau; bila mendekati 35 menit, naikkan batas atau pecah suite.

## Keputusan pemilik dan merge (27 Des 2026)

- Pemilik **menyetujui** kartu berkas di desktop dan penanganan HEIC (ditolak dengan petunjuk; cek di iPhone nyata).
- S29 (hapus berkas tugas harian lama saat kirim ulang) dan S32 (turunkan `MAX_PIXELS` untuk layar sentuh) masuk **PR rapi-rapi**.
- #74 di-merge (`e9436b9`). Tree `main` identik dengan head yang diuji (MySQL 8: 7.053 lulus).
- Sebelum rilis: batas unggah PHP cPanel (12M/16M) dan uji HP nyata.
