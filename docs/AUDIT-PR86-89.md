# Merge PR #86–#89 (bahasa Indonesia di tampilan)

Tanggal: 2 Jan 2027 · pemilik meminta "merge PR terbuka" · `main` awal `d095312`

| PR | Isi | Merge |
|---|---|---|
| #86 | Menu area peserta dan footer beranda berbahasa Indonesia | `4695d17` |
| #87 | Halaman verifikasi email, email verifikasi, dan halaman galat berbahasa Indonesia (`lang/id.json`) | `08528fe` |
| #88 | Teks pemutar pelajaran berbahasa Indonesia (menutup U4 L-16); pesan galat di `Classroom\Show` dan `LessonDocumentController` diterjemahkan, tanpa perubahan logika | `50d4167` |
| #89 | Istilah "Kata Sandi" seragam di halaman masuk, daftar, profil, form admin, dan email | `06b9265` |

**Pemeriksaan sebelum merge (ringkas, atas permintaan merge langsung):**
- keempatnya hanya mengubah teks/label;
- tanpa migrasi, tanpa perubahan route, config, composer, atau package;
- perubahan di `app/` (#88) diperiksa baris per baris: hanya string pesan;
- test lama yang diubah (#86: 3, #87: 1, #88: 9, #89: 2) mengunci label lama berbahasa Inggris;
- gabungan berurutan keempatnya bersih tanpa konflik;
- CI GitHub (PHP 8.2, suite penuh) hijau di tiap head;
- kode `main` `06b9265` identik dengan gabungan lokal.

**Tidak dijalankan kali ini:** CI lokal MySQL 8, karena lingkungan auditor baru diganti. Akan dijalankan atas `main` saat membangun paket rilis berikutnya, sebelum deploy.
