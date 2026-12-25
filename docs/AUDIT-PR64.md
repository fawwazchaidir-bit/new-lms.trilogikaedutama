# Audit PR #64 — L-12: thumbnail kursus di dashboard peserta tampil utuh (persegi 1:1)

Tanggal: 23 Des 2026 · Head: `87f742b` · Sudah memuat `main` @ `3df8451`

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **4.763 lulus, 0 gagal** |
| CI GitHub PHP 8.2/8.3, bundel Vite | PHP 8.2: success · PHP 8.3: success · bundel: success |
| Test lama diubah/dihapus | tidak ada (1 berkas test baru) |
| Migrasi / PHP | tidak ada; hanya 2 view Blade + build CSS |
| CSS | build ulang identik dengan yang di-commit |

**Putusan: layak merge.**

## Yang terbukti benar

- **"Program aktif":**
  - kotak gambar `aspect-square` dan `self-start`, tidak lagi melar mengikuti tinggi kartu;
  - desktop: kolom 13rem berbentuk persegi;
  - ponsel: persegi kecil `w-36` di kiri atas, sehingga layar pertama tidak habis.
- **"Program selesai":** `h-36` diganti `aspect-square` + `shrink-0`.
- **Tangkapan layar 390/1440 px di PR** (`docs/paket-e/`): flyer persegi tampil utuh. Kursus tanpa thumbnail menampilkan blok gradien persegi. Gambar lanskap lama terpotong sisi panjangnya, sama seperti di katalog (sesuai spesifikasi).
- **Admin thumbnail:** teks bantu "Gunakan gambar persegi 1:1, misalnya 1080×1080 px…". Tidak ada validasi rasio baru.
- Flyer halaman program (E20), logika, dan data tidak tersentuh.

## Catatan kecil (tidak menghalangi)

- Di ponsel, teks "Lanjutkan materi terakhir untuk menambah progres" di samping tombol terlipat sempit. Ini sudah ada sebelum L-12. Bisa dirapikan kapan-kapan, misalnya tombol di baris sendiri.

## Merge (23 Des 2026)

#64 di-merge (`b71c335`). Tree `main` identik dengan head yang diuji (MySQL 8: 4.763 lulus). Paket rilis `b71c335` (L-11 + L-12) dibangun dari `--vendor-dari 442630f`.
