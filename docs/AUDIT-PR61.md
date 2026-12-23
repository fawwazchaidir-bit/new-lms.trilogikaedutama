# Audit PR #61 — L-10: hapus modul yang jelas, Arsipkan soal Post-Test, perbaikan sidebar

Tanggal: 23 Des 2026 · Head: `5426b21` · Dibuat dari `6a2cfe8` (sebelum #60), jadi **diuji sesudah digabung dengan `main` @ `3a4ce20`** (merge bersih).

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8**, gabungan `main` + #61 | **4.692 lulus, 0 gagal** |
| CI GitHub (head #61) | PHP 8.2/8.3 dan bundel hijau |
| Test lama diubah/dihapus | tidak ada (9 berkas test baru) |
| Migrasi | 1, aditif: `post_test_questions.archived_at`, `archived_by` (nullable, FK `nullOnDelete`), bisa di-rollback |
| CSS | bundel #61 memuat semua kelas yang dibutuhkan gabungan (+47 aturan berlebih dari cache view halaman galat developer; tidak berbahaya) |

Catatan proses: dua run pertama gagal massal (`Unknown database`). Penyebabnya skrip CI auditor: `CREATE DATABASE` terkirim saat container MySQL sedang restart inisialisasi. Skrip sudah diperbaiki (menunggu server siap dan memverifikasi database), dan run ulang bersih.

**Putusan: layak merge**, dengan konfirmasi pemilik atas bagian 3.

## 1. Yang terbukti benar

- **Arsip soal:**
  - `PostTest::questions()` kini hanya soal aktif, dan `allQuestions()` dipakai untuk daftar admin. Setiap pemakaian sudah diperiksa: pengundian, kuota per UK, pool, jumlah soal per percobaan, dan peringatan "belum dipetakan" hanya memakai soal aktif.
  - **Riwayat utuh:**
    - review percobaan lama (jalur snapshot dan jalur lama tanpa snapshot) tetap memuat soal arsip;
    - penilaian saat submit memakai soal terkunci percobaan itu;
    - nilai tersimpan tidak pernah dihitung ulang;
    - skor per UK memakai data snapshot, sehingga penghapusan modul tidak mengubah riwayat.
  - Admin bisa arsipkan, pulihkan, dan arsipkan massal, dengan `wire:confirm`. Soal arsip tidak bisa diubah atau dipindah sebelum dipulihkan.
  - Memulihkan soal yang UK-nya sudah dihapus **wajib memilih UK baru**, supaya soal itu tidak diam-diam jadi "belum dipetakan" yang ikut di setiap percobaan.
  - Otorisasi dicek ulang di setiap permintaan.
- **Hapus modul:**
  - hanya dihalangi soal **aktif**;
  - lencana "Dipakai N soal Post-Test" dihitung dengan satu query;
  - soal arsip menjadi `course_module_id = null` dan tetap arsip;
  - pesan menyebut jumlah soal arsip.
- **Notifikasi (toast)** tampil tanpa scroll. Pesan dirender dengan `x-text` (aman dari injeksi), dan tautan hanya berasal dari route server.
- Hapus modul dan pelajaran memakai `wire:confirm` berbahasa Indonesia.
- **Sidebar:** tidak ada lagi kode PHP di dalam atribut Alpine (`@js`/`@class`), sehingga galat konsol hilang.
- **Tidak ada tumpang tindih berkas dengan #60.** Kode uang D3 tidak tersentuh. Pre-Test tidak berubah perilakunya.

## 2. MINOR

1. **Celah waktu sangat sempit** (`PostTestPlayer.php:177`): bila admin mengarsipkan soal aktif terakhir tepat saat peserta memulai, percobaan bisa kosong dan bernilai 0. Perbaiki: batalkan pembuatan percobaan bila hasil undian kosong.
2. **Query tambahan:** `PostTestArchiveSchema::ready()` menjalankan satu query `information_schema` per request setelah migrasi, dan lebih banyak sebelum migrasi. Hanya biaya performa.
3. **Kuota per UK hilang:** mengarsipkan lalu memulihkan soal menghapus kuota UK manual (K11). Admin perlu mengisi ulang kuota itu.
4. **Modul yang terhalang** dijelaskan lewat toast + tautan, bukan dialog konfirmasi (K10). Berfungsi baik; hanya beda bentuk dari spesifikasi.

## 3. Untuk dikonfirmasi pemilik (`docs/paket-e/USULAN-KEPUTUSAN-L10.md`)

| ID | Isi | Saran auditor |
|---|---|---|
| **K2** | Kode aman terpasang sebelum migrasi, tetapi "soal arsip tidak diundi" baru berlaku **setelah** migrasi | Setujui. Di checklist rilis, migrasi tetap dijalankan sebelum kode |
| **K6** | Menghapus soal **aktif** yang sedang dipakai percobaan berjalan tetap mengeluarkannya dari snapshot percobaan itu (aturan lama, dikunci test lama) | Setujui. SOP admin: selama ada batch berjalan, **pakai Arsipkan, jangan Hapus** |
| K10 | Toast, bukan dialog, untuk modul yang terhalang | Setujui |
| K11 | Kuota UK manual tidak kembali setelah arsip → pulihkan | Setujui. Admin mengisi ulang kuota |
| **K17** | Arsip untuk Pre-Test ditunda. **`PreTestManager` belum memeriksa ulang otorisasi di setiap permintaan** (`hydrate`), tidak seperti `PostTestManager` | Arsip Pre-Test boleh ditunda. **Pemeriksaan otorisasi `PreTestManager` sebaiknya dibuat sebagai PR kecil terpisah**, karena ini celah keamanan lama |
| K20 | Arsip/pulihkan dicoba ulang 3× bila deadlock; jalur peserta memulai percobaan tidak | Setujui |
| K22 | Test migrasi menambah waktu CI (batas 20 menit dari #58) | Setujui |

## 4. Keputusan pemilik dan merge (23 Des 2026)

- Pemilik **menyetujui** K2, K6, K10, K11, dan penundaan arsip Pre-Test (K17), sesuai saran auditor.
- SOP admin: selama ada batch Post-Test berjalan, **pakai Arsipkan, jangan Hapus**. Kuota UK manual diisi ulang setelah arsip → pulihkan.
- #61 di-merge (`442630f`). Tree `main` sama dengan gabungan yang diuji (MySQL 8: 4.692 lulus).
- Tindak lanjut: PR kecil terpisah untuk pemeriksaan otorisasi per permintaan di `PreTestManager` (K17, celah lama).
