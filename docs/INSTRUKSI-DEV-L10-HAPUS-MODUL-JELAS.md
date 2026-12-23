# Instruksi Developer: L-10 — Hapus Modul yang Jelas, dan Perbaikan Menu Settings di Sidebar

Tanggal: 23 Des 2026 · Disusun auditor dari laporan pemilik · Basis: `main` terbaru
Item kecil (±1–1,5 hari, termasuk fitur arsip soal di bagian 2.5). Satu PR dari `main` **terbaru**. Test lama tidak diubah, dan suite hijau di MySQL 8 dan CI GitHub.

## 1. Laporan dan temuan

Pemilik: "tidak bisa menghapus modul dan semua pelajarannya, tombolnya ada tetapi tidak berfungsi."

Auditor mereproduksi di versi produksi `4817885` (Chromium, admin):
- **Hapus modul dan hapus pelajaran sebenarnya bekerja.** Modul terhapus beserta pelajarannya, dan foreign key semuanya `cascade`.
- **Modul yang masih dipakai soal Bank Soal Post-Test sengaja ditolak** (`CourseCurriculum::deleteModule`). Modul = Unit Kompetensi, dan menghapusnya akan membuat soal kehilangan pemetaan UK.
- **Masalahnya ada di cara penolakan itu disampaikan.** Penolakan hanya berupa pesan merah (`session()->flash('error')`) **di atas daftar modul**. Untuk modul di urutan bawah, halaman tetap di posisi scroll sehingga pesan tidak terlihat, dan admin mengira tombolnya rusak.
- **Bug terpisah di sidebar:** `resources/views/components/admin/sidebar.blade.php` baris ±188–200 menulis kode PHP `request()->routeIs(...)` di dalam atribut Alpine (`:class`, `x-data`). Browser mencoba menjalankannya sebagai JavaScript dan gagal ("Alpine Expression Error: Unexpected token '>'"), sehingga penanda menu Settings/Bantuan yang aktif tidak berfungsi.

## 2. Perilaku yang diminta

1. **Tunjukkan sebelum diklik.** Di kartu modul yang dipakai Bank Soal Post-Test, tampilkan lencana kecil "Dipakai N soal Post-Test" (hitung sekali per render untuk semua modul, tanpa query per modul).
   - Tombol hapus tetap ada, tetapi saat diklik konfirmasinya menjelaskan: "Modul ini dipakai N soal Bank Soal Post-Test dan tidak bisa dihapus. Pindahkan atau hapus soalnya di menu Post-Test dulu."
   - Sertakan tautan ke halaman Post-Test kursus itu. Aturan penolakannya **tidak diubah**.
2. **Pesan hasil terlihat di tempat admin berada.** Hasil hapus (berhasil maupun ditolak) tampil sebagai notifikasi yang terlihat tanpa scroll (toast `fixed`, atau pesan di dalam kartu modul itu sendiri), bukan hanya di atas halaman.
3. **Konfirmasi gaya Livewire 3.** Ganti `onclick="confirm(...) || event.stopImmediatePropagation()"` dengan `wire:confirm="..."` pada tombol hapus modul dan pelajaran. Teks konfirmasi berbahasa Indonesia ("Hapus pelajaran ini?").
4. **Perbaiki sidebar.** Hitung `request()->routeIs(...)` di PHP lalu cetak hasilnya ke atribut, mis. `x-data="{ open: @js($settingsActive) }"` dan `@class([...])` di Blade, sehingga tidak ada kode PHP mentah di dalam atribut Alpine.

### 2.5 Arsipkan soal Post-Test (keputusan pemilik 23 Des 2026)

**Latar.** Pemilik ingin menghapus sebuah modul (UK) beserta soal Post-Test-nya. Masalahnya, soal yang sudah dikerjakan peserta dikunci (`PostTestQuestion::isUsedInCompletedAttempt`) dan tidak bisa dihapus. Satu-satunya pilihan yang ada sekarang, "Lepas pemetaan", justru membuat soal **ikut di setiap percobaan** (aturan bank soal: soal belum dipetakan selalu masuk semua). Jadi belum ada cara aman untuk berhenti memakai soal yang sudah dikerjakan.

**Fitur yang diminta:**

1. **Kolom aditif** `post_test_questions.archived_at` (timestamp, nullable) dan `archived_by` (nullable, id admin). Tanpa mengubah data lama.
2. **Tindakan admin di Post-Test:**
   - "Arsipkan" per soal, dan **massal** lewat kotak centang yang sudah ada, dengan `wire:confirm`;
   - "Pulihkan" untuk soal yang terarsip;
   - hanya admin/instruktur pemilik kursus (otorisasi sama dengan `PostTestManager`).
   - Soal yang belum pernah dikerjakan tetap bisa **dihapus** seperti sekarang. Soal terkunci tidak menampilkan tombol hapus, melainkan menyarankan "Arsipkan".
3. **Soal terarsip tidak pernah diundi lagi** dan tidak dihitung di mana pun untuk percobaan baru:
   - pengundian dan penghitungan pool, termasuk `generateQuestionsForAttempt`, `moduleQuotaPlan`, `effectiveBankCount`, `usesModuleBank`, `questionsPerAttempt`, `getTotalPointsAttribute`;
   - hitungan pool dan kuota di `PostTestManager`;
   - peringatan "soal belum dipetakan".
   - Cara yang disarankan: relasi `PostTest::questions()` hanya mengembalikan soal aktif (`whereNull('archived_at')`), ditambah relasi baru `allQuestions()` untuk daftar admin. Periksa setiap pemakaian `questions()` (lihat `git grep "->questions()" app/`) dan putuskan secara sadar mana yang harus menyertakan arsip.
4. **Riwayat tetap utuh:**
   - review dan nilai percobaan lama tetap menampilkan soal yang terarsip. `getLockedQuestionsForAttempt` berdasarkan snapshot harus membaca **termasuk arsip**;
   - percobaan lama tanpa snapshot memakai seluruh soal termasuk arsip;
   - percobaan yang **sedang berjalan** saat soal diarsipkan tetap memakai soal yang sudah terkunci di snapshot-nya.
5. **Hapus modul:** pemeriksaan di `CourseCurriculum::deleteModule` (dan lencana butir 2.1) hanya menghitung soal **aktif**. Modul yang semua soalnya terarsip boleh dihapus.
   - Soal arsip menjadi `course_module_id = null` (foreign key `nullOnDelete` sudah ada), dan karena terarsip tidak ikut diundi.
   - Pesan konfirmasi menyebutkan: "N soal arsip dari UK ini tetap tersimpan untuk riwayat nilai."
6. **Daftar soal admin:** filter "Aktif / Arsip". Soal arsip ditandai jelas dan tidak bisa dipindah UK atau diubah, kecuali dipulihkan dulu.
7. Pre-Test memakai pola kunci yang sama (`PreTestManager`). **Tidak wajib** di PR ini; cukup dicatat bila belum dikerjakan.

## 3. Selesai bila

- [ ] Modul tanpa soal Post-Test: terhapus beserta pelajarannya, dan notifikasi berhasil terlihat di layar walaupun modul ada di urutan bawah.
- [ ] Modul dengan soal Post-Test: lencana "Dipakai N soal Post-Test" terlihat, konfirmasi menjelaskan alasan beserta tautan ke Post-Test, modul tidak terhapus, dan pesan penolakan terlihat tanpa scroll.
- [ ] Hapus pelajaran tetap berfungsi dengan `wire:confirm`. Batal konfirmasi tidak menghapus apa pun.
- [ ] Halaman admin mana pun tidak lagi memunculkan "Alpine Expression Error" di console, dan menu Settings/Bantuan tersorot saat aktif.
- [ ] **Arsip:** soal yang sudah dikerjakan bisa diarsipkan, satu per satu maupun massal. Setelah diarsipkan, soal tidak muncul di percobaan baru (diuji dengan banyak percobaan, termasuk Bank Soal per UK dan kuota), dan pool/kuota di admin tidak menghitungnya.
- [ ] Review dan nilai percobaan lama tetap menampilkan soal yang terarsip dengan nilai yang sama persis. Percobaan yang sedang berjalan tidak berubah.
- [ ] Modul yang semua soalnya terarsip bisa dihapus. Soal arsipnya tetap ada dan nilai lama tetap utuh.
- [ ] "Pulihkan" mengembalikan soal ke pengundian.
- [ ] Migrasi aditif, diuji di MySQL 8.
- [ ] Test baru untuk semua butir. Test lama tidak diubah.

## 4. Sementara menunggu perbaikan (untuk admin)

Setelah klik hapus modul, **scroll ke atas** halaman Kurikulum.
- Bila tertulis "masih dipakai N soal Bank Soal Post-Test", buka tombol **Post-Test** di halaman yang sama, lalu pindahkan soal UK itu ke modul lain atau hapus soalnya. Setelah itu hapus modulnya.
- Bila pesan itu tidak ada dan modul tetap tidak terhapus, kirim nama kursus dan modulnya ke auditor untuk diperiksa lebih lanjut.
