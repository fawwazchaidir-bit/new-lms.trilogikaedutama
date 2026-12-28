# Audit PR #75 — L-16d: panel admin dan instruktur nyaman di HP (Android dan iOS)

Tanggal: 27 Des 2026 · Head: `f1b2af7` · Sudah memuat `main` @ `e9436b9` · Spesifikasi: instruksi L-16 §6

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **7.276 lulus, 0 gagal** |
| CI GitHub PHP 8.2/8.3, bundel Vite | hijau (±26 menit dari batas 40) |
| Perubahan | hanya view admin, `resources/css/app.css`, dan build. **Tanpa** `app/`, rute, konfigurasi, migrasi, atau JS |
| Test lama diubah | tidak ada (5 berkas test baru) |
| Build | build ulang identik dengan yang di-commit |
| Pratinjau visual untuk pemilik | https://claude.ai/artifact/QnQ3aga7motkRY6tif4pG5 |

**Putusan: layak merge.** Ini pekerjaan developer terakhir sebelum rilis gabungan. Uji HP nyata tetap wajib.

## Yang terbukti
- **Kartu di HP** (Transaksi, Pengguna, Pendaftaran Manual, Tugas Harian, Tugas Akhir) memakai **satu loop data dan satu DOM** yang ditata ulang dengan kelas `max-lg:`. Akibatnya:
  - tidak ada `wire:key`, `id`, atau `wire:model` ganda;
  - **semua pemeriksaan kewenangan (`@can`/`@if`) sama persis dengan tabel desktop** (kewenangan L-13 utuh). Contohnya tombol per pengguna, penjaga akun sendiri, Sinkron hanya untuk pending, dan Hapus hanya untuk yang belum lunas;
  - tidak ada data pribadi tambahan; atribut `wire:*` tidak berubah.
- **Tombol yang hanya muncul saat hover** kini terlihat di layar sentuh (`@media (hover:none)`) di 5 tempat. Hover desktop tetap ada, dan `wire:confirm` di setiap tombol hapus tetap ada.
- **Urutkan pelajaran (SortableJS):** lewat pegangan 44 px, `delay:150`, `delayOnTouchOnly`, sehingga tidak terurut tak sengaja saat menggulir. `updateLessonOrder` tidak berubah.
- **Modal di HP:** selebar layar, tinggi `100vh` → `100dvh`, dan tombol Simpan menempel di bawah dengan safe-area.
- **Kepala halaman dan tab** bisa membungkus/digulir; tabel Nilai bisa digulir ke samping; kolom pertama menempel; target sentuh 44 px.
- **Desktop:** pemeriksaan otomatis atas kelas yang dihapus hanya menemukan `md:`→`lg:` (berdampak di 768–1023 px), gaya inline yang diganti kelas setara, dan dua butir MINOR di bawah.

## MINOR
1. `course-manager.blade.php:100`: kelas `min-w-0` yang sudah ada di `main` kini hanya berlaku di bawah `lg`. Perbandingan piksel developer di 1024/1280/1440 tidak menunjukkan perbedaan. Kembalikan `min-w-0` polos di PR rapi-rapi.
2. **Tabel Nilai di desktop 1024 px berubah sedikit**: kini bisa digulir ke samping. Sebelumnya tabel terpotong diam-diam. Ini perbaikan yang disengaja, tetapi menyimpang dari aturan "desktop tidak berubah".
3. **Tombol Simpan modal belum bereaksi terhadap papan ketik layar** (S3). Tombol menempel di bawah panel, tetapi belum ada penanganan `visualViewport`. Perlu dicek di HP nyata.
4. Formulir nilai Tugas Harian memakai `max-lg:contents`. Kirim tetap berfungsi, tetapi jarak antar-isian di HP sedikit berubah dan pembaca layar mungkin tidak mengenalinya sebagai formulir (S16).
5. Test jumlah kueri (`KartuAdminKueriTest`) memeriksa `≤` baseline. Ini cukup, walaupun data "9 baris" sebenarnya terpotong batas 10 per halaman.
6. Kartu pengguna aktif yang baru disentuh bisa sesaat berwarna abu-abu seperti yang nonaktif. Lencana "Nonaktif" tetap membedakan.

## Untuk diputuskan pemilik (`docs/paket-e/L16D-PANEL-ADMIN-HP.md`)

| ID | Isi | Saran auditor |
|---|---|---|
| — | Tabel Nilai di desktop 1024 px kini bisa digulir ke samping (sebelumnya terpotong) | **Setujui** (perbaikan) |
| S3 | Tombol Simpan modal belum bereaksi terhadap papan ketik | Terima sementara; cek di HP nyata; perbaiki di PR rapi-rapi bila tertutup |
| S11 | SortableJS dan Trix dimuat dari CDN tanpa cadangan | Catat; bundel lewat Vite di PR rapi-rapi |
| S4, S6, S15, S16, S17 | Jarak admin di HP, tombol hover saat fokus keyboard, tombol 24 px, jarak formulir nilai, tombol "Hitung Ulang" < 44 px | Kumpulkan untuk PR rapi-rapi |
| S14 | Nama di kolom pertama dipotong rapi (…) di HP | Setujui |

## Wajib sebelum rilis gabungan
**Uji HP nyata** (panduan D.12 di dokumen PR):
- seret urutan pelajaran;
- modal dengan papan ketik terbuka;
- kartu Transaksi/Pengguna sebagai admin biasa **dan** sebagai superadmin;
- tabel Nilai sebagai instruktur.

## Keputusan pemilik dan merge (27 Des 2026)

- Pemilik **menyetujui**: tabel Nilai di desktop 1024 px bisa digulir (perbaikan), S3 diterima sementara (cek saat uji HP nyata), dan S14.
- MINOR 1, S4, S6, S11, S15, S16, dan S17 masuk **PR rapi-rapi** (dibuat setelah semua pekerjaan selesai).
- #75 di-merge (`aed5efe`). Tree `main` identik dengan head yang diuji (MySQL 8: 7.276 lulus).
- **Semua pekerjaan developer untuk rilis gabungan (L-13a sampai L-17) sudah di `main`.**
