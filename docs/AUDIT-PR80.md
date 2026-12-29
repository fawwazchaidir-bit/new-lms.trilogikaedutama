# Audit PR #80 — Rapi-rapi sisa audit PR 71–75 (K1–K6, A1–A6, B1)

Tanggal: 29 Des 2026 · head `b3d2858` (sudah memuat `main` `ae16527`) · produksi `f86ff86`

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **7.500 lulus, 0 gagal** (83.865 asersi), sama dengan angka developer |
| CI GitHub PHP 8.2/8.3, bundel Vite | hijau |
| Build | `npm ci` dari lock + `npm run build`: identik dengan yang di-commit |
| Migrasi / composer / routes / config | tidak ada / tidak berubah |
| Kode uang D3, Kewenangan, FMS, webhook | tidak tersentuh |
| Test lama diubah | 4 metode di 3 berkas, semuanya karena butirnya sendiri dan tidak ada yang dilemahkan |

Catatan proses: run CI pertama auditor batal karena skrip tunggu menghapus container DB di tengah tes (gagal palsu). Run ulang di DB baru: lulus semua.

**Putusan: layak merge.**

## Diperiksa
- **K4 (paling berisiko, penghapusan berkas)**, diperiksa auditor sendiri dan reviewer:
  - berkas lama dihapus **setelah** baris DB menunjuk berkas baru;
  - bila simpan DB gagal, hanya berkas baru yang dibuang;
  - hanya jalur di bawah `lesson_submissions/`, tanpa `..`, bukan jalur yang sama, dan tidak dirujuk baris lain;
  - metodenya `protected` (tidak bisa dipanggil dari browser);
  - tugas yang sudah dinilai tetap tidak bisa diganti;
  - berkas Tugas Akhir (`submissions/`) dan milik peserta lain tidak tersentuh;
  - dua kirim ulang bersamaan paling buruk hanya meninggalkan berkas yatim.
- **K1–K3:**
  - teks konfirmasi lewat `x-effect` ke `wire:confirm` bekerja: Livewire mendaftar ulang saat atribut berubah, dan e2e memeriksa teks dialog asli;
  - kirim otomatis saat waktu habis tidak lewat dialog;
  - aturan server (S2) tidak berubah;
  - hitungan jawaban gabungan server dan pilihan lokal tidak bisa tertinggal salah;
  - tidak ada XSS.
- **B1:**
  - bundel modul Vite selesai sebelum Alpine berjalan, jadi `window.Sortable` siap untuk `x-init` kurikulum;
  - editor Trix ada di modal yang dirender belakangan;
  - tidak ada lagi tag CDN;
  - hash lock `trix`/`sortablejs` cocok dengan registry npm.
- **A1–A6 dan K6:** perubahan kelas hanya di bawah `lg` (A1 mengembalikan perilaku desktop asli), tanpa form bersarang (A5).

## Temuan
| # | Tingkat | Isi |
|---|---|---|
| M1 | MINOR (bukan regresi) | **Trix 2.0.8 punya 9 celah XSS yang sudah diketahui** (tempel/seret konten, tautan `javascript:`, lampiran). Versinya sama dengan CDN lama, tetapi kini tercatat di lockfile. Konten disaring `RichText` sebelum tampil ke pembaca; risiko tersisa ada di peramban admin/instruktur saat menempel konten. Diperbaiki di Trix **≥ 2.1.18**. |
| M2 | MINOR | Tombol hapus gambar 44 px (A4) sedikit menutupi pojok gambar sebelahnya di HP. Dampak kecil (perubahan belum disimpan, bisa dibatalkan). Usulan U7 membereskannya. |
| M3 | MINOR | A3: tombol aksi pelajaran tetap tampak setelah diklik mouse (kosmetik, sudah dicatat developer). |
| P1 | Lama | `submitTask`: bila `store()` gagal (`false`), baris tersimpan dengan `file_path=false`. K4 tidak menghapus apa pun dalam kasus ini. Tambah `if (!$path)`. |

## Usulan tindak lanjut (saran auditor)
1. **Naikkan Trix ke ≥ 2.1.18** dan **matikan lampiran berkas Trix (U5)**. Keduanya kecil dan menutup M1.
2. **U2**: perintah dry-run pembersih berkas tugas harian yatim lama. Jalankan sekali setelah rilis.
3. U7 (area sentuh hapus gambar) dan P1 (`if (!$path)`).
4. Sisanya (U1, U3, U9) boleh menyusul; U4 dan U6 tidak perlu.

**Sesudah rilis:** uji di HP nyata sesuai "Panduan uji perangkat nyata" di deskripsi PR. Jangan hapus aset build lama (`app-CMawkduA.css`, `pdf-viewer-CHNONlNl.js`) di hari rilis.

## Keputusan pemilik dan merge (29 Des 2026)

- Pemilik menyetujui; #80 di-merge (`9ad934c`). Kode `main` identik dengan head `b3d2858` yang diuji (MySQL 8: 7.500 lulus).
- Tindak lanjut M1, P1, U2, U5, dan kunci penilaian masuk instruksi L-19.
