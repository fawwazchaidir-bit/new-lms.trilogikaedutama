# Audit PR #63 — L-11: Bank Soal Pre-Test, jumlah total Post-Test dibagi rata per UK, hak akses PreTestManager

Tanggal: 23 Des 2026 · Head: `6919aef` · Sudah memuat `main` @ `5c2bf71`

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **4.756 lulus, 0 gagal** |
| CI GitHub PHP 8.2/8.3, bundel Vite | hijau |
| Test lama diubah/dihapus | tidak ada (3 berkas test baru) |
| Migrasi | tidak ada |
| CSS | build ulang identik dengan yang di-commit |

**Putusan: layak merge.**

## 1. Yang terbukti benar

- **Bagi rata (`moduleQuotaPlan`, mode total):**
  - setiap UK mendapat `floor(R/U)`, dan sisanya +1 ke UK dengan bank terbesar lalu urutan modul (deterministik);
  - UK yang banknya kurang dialihkan ke UK lain (*water-filling*), dan perulangannya pasti berhenti;
  - total = min(N, bank);
  - soal belum dipetakan ikut semua dan dihitung dalam N;
  - N di bawah minimum menjadi 1 per UK; kuota manual diabaikan tetapi tidak dihapus;
  - hanya soal aktif (bukan arsip) yang dihitung.
- **Angka yang tampil di admin = jumlah soal di snapshot peserta.** Keduanya memakai `moduleQuotaPlan()` yang sama.
- **N kosong:** perilaku lama tidak berubah. Jalur tanpa pemetaan (`effectiveBankCount`) juga tidak berubah.
- **Pre-Test:**
  - jumlah soal per peserta tersimpan dan divalidasi (tidak lebih dari bank, sama dengan bank boleh);
  - tanpa jumlah otomatis 70%;
  - layar sebelum mulai dan sidebar kelas menampilkan N;
  - isi bank tidak dimuat sebelum mulai;
  - penilaian tidak berubah.
- **PreTestManager:** `hydrate()` memeriksa hak akses setiap permintaan, dan `course`/`preTest` diberi `#[Locked]` (K17 tertutup).
- **Kueri dampak U6** ada di deskripsi PR dan `docs/paket-e/L11-JUMLAH-TOTAL-POST-TEST-BAGI-RATA.md`.
- **Kode uang D3, Enrollment, arsip soal, pengundian, snapshot, dan penilaian tidak diubah.**

## 2. MINOR

1. Peringatan "tidak ada variasi" di admin Post-Test muncul juga bila boleh mengulang tetapi batas percobaan = 1. Hanya teks.
2. `PreTestManager::mount()` lebih longgar daripada `hydrate()`. Tidak berdampak, karena route sudah membatasi peran.
3. Kuota manual per UK masih bisa ditulis lewat permintaan palsu dalam mode total. Kuota itu tidak dipakai selama N terisi (U11).
4. Post-Test belum punya batas atas teknis untuk N, sementara Pre-Test sudah. Masalah ini sudah ada sebelum PR.

## 3. Keputusan tambahan (`docs/paket-e/USULAN-KEPUTUSAN-L11.md`)

| ID | Isi | Saran auditor |
|---|---|---|
| U7 | Hak akses Pre-Test lebih ketat: pemilik kursus harus masih berperan instruktur | Setujui |
| U8a–b | Bank = soal aktif; sidebar menampilkan jumlah per peserta | Setujui |
| **U8c** | Bila N tersimpan kini melebihi bank Pre-Test (soal dihapus), **simpan pengaturan Pre-Test ditolak** sampai N dibetulkan | Setujui. Mencegah angka salah tersimpan diam-diam |
| U8d | Batas teknis N Pre-Test 4.294.967.295 | Setujui |
| U9 | Pengalihan kuota UK yang kurang dilakukan merata (2/4/4, bukan 2/5/3) | Setujui |
| U10 | Peringatan berupa kotak kuning tetap, bukan toast | Setujui |
| **U11** | Server tidak memblokir simpan kuota per UK dalam mode total; kotaknya dinonaktifkan di tampilan | Setujui. Tidak berdampak selama N terisi |
| U12 | Penyesuaian teks admin | Setujui |

## 4. Sebelum rilis

Jalankan kueri dampak U6 di produksi (baca saja) dan tunjukkan daftarnya ke pemilik. Kursus yang tidak ingin berubah: kosongkan kolom jumlah setelah deploy.

## 5. Keputusan pemilik dan merge (23 Des 2026)

- Pemilik **menyetujui** U7, U8a–d, U9, U10, U11, dan U12, sesuai saran auditor.
- #63 di-merge (`3df8451`). Tree `main` identik dengan head yang diuji (MySQL 8: 4.756 lulus).
