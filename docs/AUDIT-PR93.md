# Merge PR #93 — Kebijakan Privasi: layanan pilihan bahasa (Google Translate), Tahap 1

Tanggal: 2 Jan 2027 · pemilik meminta "merge 93" · merge `6f6eeac`

**Pemeriksaan sebelum merge (ringkas):**
- Perubahan isi hanya di `resources/content/kebijakan-privasi.md`:
  - tanggal "Terakhir diperbarui" menjadi 2 Januari 2027;
  - butir cookie pilihan bahasa di bagian 1e, 5, dan 7;
  - paragraf "Pilihan bahasa (English)" dari pemilik di bagian 4.
- `config/terjemahan.php` dan `.env.example`: hanya komentar; saklar tetap bawaan mati.
- Tidak ada perubahan `app/`, route, database, atau `public/build`.
- Test baru 5 kasus, tanpa test lama diubah. CI GitHub PHP 8.2 hijau; developer: MariaDB 8.415 lulus.
- CI lokal MySQL 8 tidak dijalankan, karena perubahannya hanya teks kebijakan.

**Untuk pemilik (dari PR):**
- Tanggal 2 Januari 2027 dikunci test. Bila rilis di hari lain, tanggal diubah.
- Pertanyaan cakupan ("halaman yang sedang Anda buka" lebih luas dari kenyataan, aman), tujuan terjemahan di bagian 2, serta Google Fonts yang belum tercantum di bagian 4 (celah lama). Disarankan dicek penasihat hukum sebelum Tahap 2 (menyalakan saklar).
- Halaman baru tayang di produksi setelah rilis berikutnya.
