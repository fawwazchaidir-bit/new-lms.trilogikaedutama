# L-16d Bagian C: verifikasi tindak lanjut tinjauan (Chromium sentuh, MariaDB, fixture seed-l16d)

Probe sekali pakai (di luar repo: `verif.cjs`, `km.cjs`, `km-desk.cjs`), dijalankan terhadap DUA server pada DB dan storage yang SAMA: SEBELUM = arsip git `498df0c` (port 8269), SESUDAH = cabang ini (port 8261).
Akun: `superadmin@trilogika.id` dan instruktur pemilik kursus 1 (`@trilogika.id`); kata sandi dari lingkungan (tidak di repo). Konteks sentuh `isMobile` + `hasTouch`, `deviceScaleFactor` 2.

## 1. Label dalam nama (WCAG 2.5.3) dan kontras (axe-core `color-contrast`, 360x640)

Label dalam nama: untuk tiap tombol/tautan `aria-label` yang tampak di `<main>` pada 390x844, teks yang tampak HARUS ada di dalam nama aksesibel. Daftar = ketidakcocokan.
(SEBELUM = `498df0c` belum punya aria-label baru, jadi daftarnya kosong; ketidakcocokan HEAD sebelum tindak lanjut diukur peninjau: "Sinkron", "Jadikan superadmin", nama berkas.)

| Halaman | Ketidakcocokan SESUDAH | `color-contrast` SEBELUM | `color-contrast` SESUDAH |
|---|---|---|---|
| Transaksi | 0 | 2 (kartu statistik `text-yellow-500`, 1,91:1; di luar L-16d) | 2 (sama) |
| Pengguna (halaman 1 memuat dua akun nonaktif) | 0 | 0 | 0 |
| Pendaftaran Manual | 0 | 2 (kartu statistik `text-emerald-500`, 2,53:1; di luar L-16d) | 2 (sama) |
| Edit Kursus: Tugas Harian (instruktur) | 0 | 0 | 0 |
| Edit Kursus: Tugas Akhir (instruktur) | 0 | 0 | 0 |

Label kartu 11 px (`::before` dari `data-label`) tidak terlihat oleh axe (pseudo-elemen); dihitung manual: gray-400 #9ca3af di atas putih 2,54:1 -> gray-500 #6b7280 4,83:1 (di atas gray-50 4,55:1).

## 2. Instruktur masuk ke Kurikulum dari daftar Kursus (390x844, instruktur A)

| | SEBELUM | SESUDAH |
|---|---|---|
| tautan Kurikulum di kolom pertama | tidak ada (tautan hanya di kolom Aksi: x=717 px, 36x36 px, harus menggulir tabel 828 px dalam wadah 332 px) | ada: x=41, 69x44 px, di dalam layar, tanpa gulir (`scrollWidth` dokumen 390) |
| ketukan sentuh nyata | - | membuka `/admin/courses/1/curriculum` |

## 3. Judul/nama/email kolom pertama menempel (390x844, superadmin)

`n` = elemen daun di kolom pertama; `elipsis 1 baris` = berelipsis satu baris (`nowrap` + `ellipsis` + terpotong); `terpotong 2 baris` = ber-`line-clamp` yang masih terpotong di baris ke-3 (judul/slug sangat panjang; judul penuh ada di modal Ubah).

| Tabel | SEBELUM n / elipsis 1 baris | SESUDAH n / elipsis 1 baris / terpotong 2 baris |
|---|---|---|
| Nilai Peserta | 60 / 0 (diukur peninjau: 33 dari 40 nama/email terpotong di HEAD sebelum tindak lanjut) | 60 / 0 / 0 |
| Kursus | 10 / 3 | 20 / 0 / 9 (n naik: tautan Kurikulum dan keterangan instruktur ikut dihitung) |
| Artikel Bantuan | 20 / 0 (di `498df0c` kolom tidak dibatasi lebarnya, jadi tidak diringkas; HEAD sebelum tindak lanjut: 20 dari 20 diringkas, ukuran peninjau) | 20 / 0 / 18 (termasuk slug panjang) |
| Dasbor | 5 / 0 | 5 / 0 / 0 |

## 4. Modal Kelola Pertanyaan (temuan tambahan)

Probe 320x568 sebagai instruktur, modal "Tambah Pertanyaan": sebelum perbaikan panel `scrollWidth` 324 (4 isian opsi melewati tepi kanan 323-324 px); sesudah 320 (tanpa gulir mendatar).
Desktop: tangkapan layar 1440x900 dan 1024x768 (halaman, modal soal, modal impor) SEBELUM (`498df0c`) vs SESUDAH: **0 piksel beda** di keenam pasang.
