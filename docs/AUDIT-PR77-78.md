# Audit PR #77 (L-18a: cegah isi otomatis browser) dan PR #78 (L-18b: hapus akun kosong + foto fasilitator oleh instruktur)

Tanggal: 28 Des 2026 · `main` @ `085cfcd` (produksi `aed5efe`) · #78 **dibangun di atas** #77 (merge #77 dulu)

| Uji | #77 | #78 (memuat #77) |
|---|---|---|
| CI lokal **MySQL 8** | **7.285 lulus, 0 gagal** | **7.348 lulus, 0 gagal** |
| CI GitHub PHP 8.2/8.3, bundel Vite | hijau | hijau |
| Migrasi | tidak ada | tidak ada |
| Test lama diubah | tidak ada | 3 (`HapusPermanenDihilangkanTest`, `PenjagaStrukturAkunTest`, `UserPolicyTest`): sesuai keputusan pemilik yang menggantikan U4 L-13; `DELETE /profile` tetap 403 untuk semua peran |
| Build | identik dengan yang di-commit | identik dengan yang di-commit |

**Putusan: keduanya layak merge** (#77 lalu #78).

## A. #77 — L-18a
- **15 kotak pencarian admin** diberi `type="search"`, `autocomplete="off"`, nama unik `cari-*`, `autocapitalize="none"`, dan `spellcheck="false"`. Tiga kotak pencarian pengguna juga diberi atribut abaikan untuk LastPass/1Password/Bitwarden.
- **Modal akun:**
  - email `name="email-akun-target"` + `autocomplete="off"` + atribut abaikan;
  - password `autocomplete="new-password"`;
  - `wire:key` per akun, sehingga nilai lama tidak terbawa.
- **Penjaga server dua lapis** (`UserManager::tolakEmailPelaku` dan `PengelolaAkun::perbarui`): mengubah akun **lain** dengan email milik pelaku **ditolak**. Perbandingan mengabaikan huruf besar-kecil dan spasi. Mengubah akun sendiri tidak terpengaruh.
- Tidak ada formulir admin lain yang memuat email/password.
- MINOR: kotak pencarian Outbox FMS sengaja tidak diubah (aturan "jangan sentuh FMS"). Halaman itu tanpa kolom password, jadi risikonya rendah.

## B. #78 — L-18b
- **`HapusAkunAman`:**
  - **seluruh kolom yang merujuk akun** diperiksa auditor satu per satu terhadap semua migrasi:
    - menghalangi hapus: transaksi, enrollment (status apa pun), sertifikat, kursus milik instruktur, nilai, pengumpulan tugas, percobaan kuis/tes, progres, poin, kode alumni (termasuk `redeemed_by`), lead, pemakaian promo, `promo_codes.created_by`, `graded_by`, `archived_by`, `deactivated_by`, dan `fms_tindakan_admin`;
    - ikut terhapus (teknis): profil fasilitator beserta fotonya, tautan masuk, token, notifikasi, reset kata sandi, sesi, dan peran;
  - **test membandingkan daftar ini dengan `information_schema`**, sehingga FK baru ke `users` di masa depan akan memecahkan test sampai diklasifikasikan;
  - transaksi DB dengan kunci baris pelaku dan target; Gate diperiksa ulang di dalam kunci;
  - email ketikan dicocokkan di server;
  - log `user.deleted` hanya berisi id dan peran; berkas foto dihapus setelah commit.
- **Kewenangan:** admin → peserta/instruktur; superadmin → juga admin. Akun superadmin tidak pernah bisa menjadi target, dan tidak ada yang bisa menghapus diri sendiri. `hapusId` `#[Locked]`.
- **Foto fasilitator oleh instruktur:**
  - hanya instruktur aktif; pemilik selalu akun yang login (tanpa id dari input);
  - hanya foto (gelar dan bio tidak bisa diubah);
  - `IMAGE_RULES` memeriksa isi berkas, ≤ 1 MB, menolak SVG dan PHP yang menyamar;
  - berkas lama dihapus setelah commit;
  - tampil di halaman program;
  - admin tetap bisa mengubahnya lewat Edit Kursus. Bonus: bug lama "form admin basi menghapus foto yang lebih baru" ikut diperbaiki.
- **Kode uang D3, `Enrollment.php`, dan FMS tidak tersentuh.**

### MINOR #78
1. Checkout untuk akun yang tepat sedang dihapus (dalam hitungan milidetik) mendapat galat 500, bukan pesan ramah. Sangat jarang.
2. Dua unggahan foto pertama pada detik yang sama bisa menghasilkan galat 500 (tanpa berkas yatim).
3. Pesan "Akun tidak ditemukan" untuk kasus kosong yang tidak lazim (kosmetik).

## Untuk dikonfirmasi pemilik

| Butir | Saran auditor |
|---|---|
| Admin yang bukan instruktur tidak mengunggah foto lewat Pengaturan Profil (tetap bisa lewat Edit Kursus) | Setujui |
| Tanpa salinan WebP 600 px untuk foto (cukup batas 1 MB) | Setujui |
| Tombol Hapus tampil untuk semua akun yang boleh dihapus pelaku; alasan penolakan (akun berriwayat) muncul saat ditekan, sehingga daftar tidak menambah kueri | Setujui |
| Penghalang hapus lebih banyak dari daftar instruksi (lead, pemakaian promo, kolom "oleh") | Setujui (lebih aman) |
| Kotak pencarian Outbox FMS tidak diubah | Setujui |

**Sesudah rilis:** cek manual dengan Google Password Manager yang aktif, yaitu buka Users → pensil. Kotak pencarian dan kolom modal harus tetap kosong.

## Keputusan pemilik dan merge (28 Des 2026)

- Pemilik **menyetujui** semua butir di atas sesuai saran auditor.
- #77 di-merge (`c546a1d`), lalu #78 di-merge (`f86ff86`). Kode `main` identik dengan head #78 yang diuji (MySQL 8: 7.348 lulus).
