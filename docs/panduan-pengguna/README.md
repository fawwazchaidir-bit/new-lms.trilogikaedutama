# Buku Panduan Pengguna LMS Trilogika Edutama

Empat buku PDF, satu per peran, dengan tangkapan layar asli aplikasi (versi `f86ff86`) memakai **data contoh samaran**:

| Berkas | Untuk | Halaman |
|---|---|---|
| `1-panduan-peserta.pdf` | Peserta | 21 |
| `2-panduan-instruktur.pdf` | Instruktur | 15 |
| `3-panduan-admin.pdf` | Admin | 21 |
| `4-panduan-superadmin.pdf` | Superadmin | 8 |

## Memperbarui buku setelah rilis baru (`sumber/`)
1. Jalankan salinan lokal LMS (MySQL + `php artisan migrate --seed`), lalu `php sumber/demo-data.php` dari folder aplikasi untuk mengisi data contoh fiktif (kata sandi semua akun contoh: lihat skrip).
2. `php artisan serve --port=8099`, lalu ambil tangkapan layar: `node shoot-peserta.cjs` dan `node shoot-staff.cjs` (Playwright).
3. Perkecil gambar ke folder `img/`, ubah teks di `content.py`, lalu `python3 build.py && node pdf.cjs`.

Tidak ada data peserta asli di gambar maupun skrip.
