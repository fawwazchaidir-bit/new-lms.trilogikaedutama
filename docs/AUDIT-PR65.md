# Audit PR #65 — L-13a: satu sumber kewenangan (Gate/Policy), instruktur tidak membuat/menghapus kursus, kategori khusus admin, sidebar per peran

Tanggal: 24 Des 2026 · Head: `7cc1558` · Sudah memuat `main` @ `b71c335` · Spesifikasi: `docs/INSTRUKSI-DEV-L13-PERAN-DAN-KEWENANGAN.md` (branch `claude/kerangka-l13-peran-kewenangan`)

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **5.170 lulus, 0 gagal** |
| CI GitHub PHP 8.2/8.3, bundel Vite | hijau |
| Migrasi | tidak ada |
| Test lama diubah | 3 (`tests/Feature/Security/AdminStaleSnapshotTest`, `AdminThumbnailTamperTest`, `AdminUploadGuardsTest`): pelaku diganti admin karena keputusan U2 (instruktur tidak membuat kursus). Tidak ada asersi yang dilemahkan; dicatat di dokumen PR §10. |
| CSS | build ulang identik dengan yang di-commit |

Catatan proses: run pertama auditor rusak karena skrip tunggu auditor menghapus container DB sebelum test selesai. Run ulang bersih.

**Putusan: layak merge. JANGAN dirilis sendirian**, rilis bersama L-13b (lihat §2).

## 1. Yang terbukti benar

- **Satu sumber kewenangan:** `app/Support/Kewenangan.php` + `CoursePolicy`, sesuai matriks §2.
  - Tidak ada `Gate::before` buatan sendiri, dan tidak ada izin yang lolos secara bawaan. Test struktur memastikan tabel permission Spatie tidak dipakai.
  - Pemilik kursus harus masih berperan instruktur.
- **Diperiksa di setiap request Livewire:** `RequiresAdmin`, `MewajibkanGate`, dan `MengotorisasiKursus`, dengan id kursus `#[Locked]`. Middleware `can:` juga berlaku di `/livewire/update`.
- **Instruktur:**
  - `create()`/`store()` kursus baru ditolak 403 sebelum validasi dan sebelum berkas apa pun ditulis;
  - menghapus kursus ditolak 403;
  - kursus miliknya tetap bisa diedit;
  - kursus instruktur lain tidak bisa disentuh lewat id palsu.
- **Hapus kursus oleh admin** (`HapusKursusAman`):
  - di dalam transaksi DB dengan `lockForUpdate`;
  - ditolak bila ada transaksi (status apa pun), enrollment, sertifikat, nilai, tugas, promo, bundle, kode alumni, atau lead;
  - berkas dibersihkan setelah commit.
- **Kategori** khusus admin di setiap request, dan rutenya pindah ke grup admin.
- **Sidebar instruktur** hanya menampilkan menu yang berhak. Peserta mendapat 403 di semua rute dan komponen admin.
- **Kode lama** `Admin\CourseController` (`destroy`/`store`/`update`) dihapus, dan `edit` dijaga. Tidak ada rute baru yang terbuka.
- **Hapus akun mandiri** ditolak (403) untuk admin, instruktur, dan pemilik kursus.
- **Kode uang D3, `Enrollment.php`, dan FMS tidak tersentuh.**

## 2. Syarat rilis (BLOCKER rilis, bukan merge)

Bahaya §1 instruksi L-13 **masih terbuka sebagian** sampai L-13b. Developer sendiri mencatatnya (N8):
1. **Admin menghapus permanen akun instruktur** (`UserManager::delete`) ikut menghapus semua kursusnya beserta transaksi, enrollment, dan sertifikat, sehingga melewati `HapusKursusAman`.
2. **Admin menghapus permanen akun peserta** ikut menghapus transaksi dan sertifikatnya.
3. **Peserta menghapus akunnya sendiri** lewat halaman profil (`ProfileController::destroy`) ikut menghapus transaksi, enrollment, sertifikat, dan nilainya. Baris outbox FMS juga kehilangan transaksinya.

**Keputusan auditor:** #65 boleh di-merge ke `main`, tetapi **paket rilis berikutnya baru dibangun setelah L-13b masuk**. L-13b wajib menutup ketiga jalur di atas, **termasuk butir 3 (hapus akun mandiri peserta)**. Butir 3 sudah ditambahkan ke instruksi L-13 §3.3.

## 3. MINOR

- Penghapusan kursus yang aman tetap menghapus jejak percobaan kuis/Post-Test dan progres pelajaran milik akun staf atau peserta yang enrollment-nya sudah dicabut manual (N1, disengaja).
- `CourseEdit::$course` tidak `#[Locked]`. Tetap aman, karena Livewire menolak penulisan properti model dan otorisasi diulang di setiap request.
- Rute admin-only masih memakai `role:admin`, sementara menu memakai Gate (dua sumber, terdokumentasi).
- `PruneGuestUsers` (perintah ops dengan konfirmasi) menghapus akun tamu yang transaksinya pending/expired/cancelled. Ini masalah lama dan hanya catatan.

## 4. Keputusan pemilik (`docs/paket-e/USULAN-KEPUTUSAN-L13.md`)

| ID | Isi | Saran auditor |
|---|---|---|
| N1 | Syarat "aman dihapus" diperluas dari 3 tabel menjadi 10 | Setujui |
| N2 | Pemilik kursus harus masih berperan instruktur | Setujui |
| **N3** | Isi halaman program (pemasaran) tetap khusus admin, padahal matriks mengizinkan instruktur | **Setujui**: materi pemasaran dan klaim dikendalikan admin |
| N4 | Hapus akun mandiri staf diblokir; peserta menunggu L-13b | Setujui, **dengan syarat §2** |
| **N5** | Instruktur bisa membuka **kelas draf milik instruktur lain** dan mengunduh dokumennya (celah lama: `EnforceCourseAccess`, `LessonDocumentController`, dan lain-lain meloloskan semua instruktur) | **Tutup di L-13b**: instruktur hanya melihat kelas kursus miliknya, atau kursus yang sudah tayang |
| **N6** | Admin bisa menghapus kategori yang masih dipakai, sehingga kategori kursus menjadi kosong | **Tolak hapus bila masih dipakai** (tambahkan di L-13b) |
| N7 | Hapus kursus ikut membersihkan berkas `program/{id}/` | Setujui |
| **N8** | Jangan rilis L-13a sendirian | **Setujui** (§2) |
| N9 | Beda 403/404 hanya membocorkan ada-tidaknya id kursus draf | Setujui |
| N10 | Halaman 403 berbahasa Indonesia belum ada | Setujui, nanti |

## 5. Keputusan pemilik dan merge (24 Des 2026)

- Pemilik **menyetujui** semua butir §4 sesuai saran auditor. N5 dan N6 ditambahkan ke L-13b (instruksi L-13 §9, commit `f73db4a` di branch `claude/kerangka-l13-peran-kewenangan`).
- #65 di-merge (`3b9b455`). Tree `main` identik dengan head yang diuji (MySQL 8: 5.170 lulus).
- **Paket rilis berikutnya menunggu L-13b** (N8).
