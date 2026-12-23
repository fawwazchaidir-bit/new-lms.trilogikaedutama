# Instruksi Developer: L-10 — Hapus Modul yang Jelas, dan Perbaikan Menu Settings di Sidebar

Tanggal: 23 Des 2026 · Disusun auditor dari laporan pemilik · Basis: `main` terbaru
Item kecil (±½ hari). Satu PR dari `main` **terbaru**. Test lama tidak diubah, dan suite hijau di MySQL 8 dan CI GitHub.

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

## 3. Selesai bila

- [ ] Modul tanpa soal Post-Test: terhapus beserta pelajarannya, dan notifikasi berhasil terlihat di layar walaupun modul ada di urutan bawah.
- [ ] Modul dengan soal Post-Test: lencana "Dipakai N soal Post-Test" terlihat, konfirmasi menjelaskan alasan beserta tautan ke Post-Test, modul tidak terhapus, dan pesan penolakan terlihat tanpa scroll.
- [ ] Hapus pelajaran tetap berfungsi dengan `wire:confirm`. Batal konfirmasi tidak menghapus apa pun.
- [ ] Halaman admin mana pun tidak lagi memunculkan "Alpine Expression Error" di console, dan menu Settings/Bantuan tersorot saat aktif.
- [ ] Test baru untuk semua butir. Test lama tidak diubah.

## 4. Sementara menunggu perbaikan (untuk admin)

Setelah klik hapus modul, **scroll ke atas** halaman Kurikulum.
- Bila tertulis "masih dipakai N soal Bank Soal Post-Test", buka tombol **Post-Test** di halaman yang sama, lalu pindahkan soal UK itu ke modul lain atau hapus soalnya. Setelah itu hapus modulnya.
- Bila pesan itu tidak ada dan modul tetap tidak terhapus, kirim nama kursus dan modulnya ke auditor untuk diperiksa lebih lanjut.
