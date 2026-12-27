# L-16d bagian A: angka sebelum/sesudah

Sumber: Chromium Playwright (emulasi sentuh `isMobile` + `hasTouch` untuk lebar <= 700 atau tinggi <= 400), data uji lokal (MariaDB 10.11), SEBELUM = `498df0c`, SESUDAH = cabang ini (tanpa `public/build` yang di-commit pada saat ukur; CSS dibangun lokal). Catatan: alat ukur (`d16-audit`, `d16-shot`, `compare.py`) ada di luar repo; harness yang dapat diulang: `docs/paket-e/harness-l16d/e2e.cjs`.

## 1. Syarat lulus bagian 9 (audit L-16: 86 halaman x peran per ukuran; superadmin, admin, instruktur pemilik K1, instruktur pemilik K2)

| ukuran | halaman `clip>0` | elemen terpotong | `scrollWidth > lebar` | isian < 16 px | galat JS |
|---|---|---|---|---|---|
| 320x568 | 54 -> 10 | 408 -> 92 | 0 -> 0 | 0 -> 0 | hanya `Sortable is not defined` (CDN diblokir), 10 halaman Kurikulum, sama dengan sebelum |
| 360x640 | 42 -> 4 | 178 -> 20 | 0 -> 0 | 0 -> 0 | idem |
| 390x844 | 35 -> 3 | 125 -> 5 | 0 -> 0 | 0 -> 0 | idem |
| 640x360 | 16 -> **0** | 90 -> **0** | 0 -> 0 | 0 -> 0 | idem |

Sisa `clip` (seluruhnya di luar lingkup A): Dasbor (5 elemen di 320 dan 360, 1-3 di 390; POSITIF PALSU: judul kursus di `p.truncate` yang sengaja dipotong elipsis) dan Post-Test di 320 (12 tombol "Hapus" per soal: lingkup T15, Bagian B). Harness `e2e.cjs` mengecualikan elemen yang terpotong oleh leluhurnya di dalam layar (dinyatakan di kodenya), sehingga A8 lulus di keempat ukuran pada 22 halaman x peran (Kurikulum, Edit Kursus empat tab, Nilai, Kursus, Pengguna, Promo, Kategori, Artikel dan Kategori Bantuan, Outbox FMS, In-House, Kode Alumni, Dasbor).

Per halaman (elemen terpotong, sebelum -> sesudah): 360x640 Kurikulum 6 -> 0, Kurikulum K2 4 -> 0, Edit Kursus tab Kurikulum 7 -> 0, tab Tugas Akhir/Harian 1 -> 0, Edit Kursus tab Info 1 -> 0, Nilai 21 -> 0, Kode Alumni 1 -> 0, Kelola Pertanyaan 1 -> 0; 320x568 Kurikulum 16 -> 0, Edit Kursus tab Info (superadmin) 9 -> 0 dan (instruktur) 4 -> 0, tab Kurikulum 17 -> 0, Nilai 21 -> 0, Kursus 1 -> 0, Promo 1 -> 0.

## 2. T13 (opasitas tombol aksi pelajaran, Kurikulum K1 = 15 pelajaran x 3 tombol = 45)

| konteks | `(hover: none)` | tombol tampak SEBELUM | tombol tampak SESUDAH |
|---|---|---|---|
| sentuh 320x568, 360x640, 390x844, 640x360 (instruktur pemilik dan superadmin) | true | 0 dari 45 | **45 dari 45**, semuanya >= 44 x 44 px, di dalam layar |
| desktop 1440x900 (mouse) | false | opasitas 0, 1 saat baris di-hover | opasitas 0, 1 saat baris di-hover (tidak berubah) |

## 3. Sortable (SortableJS 1.15.0 ASLI dari npm lewat `page.route`; BUKAN CDN, BUKAN perangkat nyata) di 360x640

| skenario | sebelum | sesudah |
|---|---|---|
| A: geser vertikal langsung dari handle | gulir 0 px | gulir 135 px, urutan tetap |
| B: tahan 300 ms lalu seret | urutan berubah | urutan berubah |
| C: geser dari badan baris | gulir 135 px | gulir 135 px |
| handle | 32 x 32 px | 44 x 44 px (< lg); 32 px di desktop |

## 4. Modal (360x640, 320x568, 640x360; 16 pembuka)

SEBELUM (360x640, 41 kombinasi peran x halaman): 0 selebar layar, 20 lebih tinggi dari layar, tombol Simpan tak terlihat tanpa menggulir pada 24 dari 39, 2 modal Import Soal lebih tinggi dari layar dan tidak dapat digulir. SESUDAH: semua 16 pembuka x 3 ukuran: panel `left 0`, `width` = layar, `bottom <= innerHeight`, bilah Simpan `sticky` dan terlihat penuh tanpa menggulir, tanpa gulir mendatar.

## 5. Desktop (>= 1024 px) tidak berubah

| pembanding | berkas | identik | beda |
|---|---|---|---|
| halaman penuh 1440x900, 1280x800, 1024x768 (superadmin 30, admin 30, instruktur 13 halaman; toleransi 0; topeng derau lencana Dasbor) | 219 | 216 | 3: tabel Nilai di 1024x768 untuk ketiga peran (SENGAJA: kini di pembungkus gulir; 7.052 piksel, selisih maksimum 8 tingkat warna, hanya 27 piksel > 3 tingkat) |
| modal terbuka 1440x900 dan 1024x768 (toleransi 0) | 94 | 91 | 3 (97-123 piksel, selisih 1 tingkat warna di latar belakang modal) |
| e2e A9 (14 halaman x 3 ukuran, toleransi 8 tingkat per kanal) | 42 | 42 | 0 |

## 6. Tes

| rangkaian | MariaDB 10.11 | MySQL 8.0.46 |
|---|---|---|
| tes baru A (`PanelAdminSentuhModal*`, 2 berkas) | 79 lulus, 696 asersi | 79 lulus, 696 asersi |
| tes terarah (167 kelas yang menyangkut berkas yang diubah: Mobile, Kelas, Akun, Kewenangan, Fms, Kurikulum, Post/Pre-Test, Pengguna, Transaksi, ...) | 3.785 lulus + 1 tes baru milik sendiri yang gagal saat dijalankan karena kelas berubah di tengah run (sudah diperbaiki; lulus pada putaran ulang), 47.243 asersi | idem |
| e2e Chromium kelompok A | 132 lulus, 0 gagal (SORTABLE dan BASE_SEBELUM diisi) | (tidak bergantung DB) |

`git diff --name-status 498df0c...HEAD -- tests`: hanya `A` (tes lama tidak diubah).
