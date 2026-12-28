# Instruksi Developer L-18 — Isi otomatis browser di halaman Users, hapus akun yang aman, dan foto fasilitator oleh instruktur

Tanggal: 28 Des 2026 · Basis: `main` @ `085cfcd` (produksi `aed5efe`) · Pemberi tugas: pemilik (Fawwaz)
**Prioritas:** bagian A adalah perbaikan kilat dan boleh dirilis lebih dulu sebagai PR tersendiri (`L-18a`). Bagian B dan C boleh satu PR (`L-18b`), atau digabung bila cepat.

## A. Isi otomatis browser di halaman Users (PERBAIKAN KILAT)

### A.1 Masalah
Laporan pemilik: di **Admin → Users**, setelah tombol pensil (Ubah) diklik, daftar tiba-tiba tersaring seolah mencari akun superadmin.

Auditor mereproduksi dengan kode produksi `aed5efe` di Chromium tanpa pengelola kata sandi (desktop 1440/1280/1024 dan iPhone 13): **filter peran tidak berubah**, dan server tidak menyentuh `roleFilter`. Penyebab yang paling mungkin adalah **isi otomatis pengelola kata sandi** (Chrome/Google Password Manager/ekstensi):
- Modal "Ubah Akun" (`resources/views/livewire/admin/user-manager.blade.php`, sekitar baris 286-330) memuat `<input type="email" wire:model="email">` dan dua `<input type="password">` **tanpa atribut `autocomplete`**.
- Kotak "Cari user…" (sekitar baris 19, `wire:model.live.debounce.300ms="search"`) juga tanpa `autocomplete`.
- Saat kolom password muncul, browser menganggap halaman sebagai formulir login, lalu mengisi email dan kata sandi pemilik yang tersimpan ke kolom teks terdekat. Bila yang terisi kotak pencarian, daftar langsung tersaring ke akun pemilik.

**Risiko yang lebih serius:** bila browser juga mengisi **Email** dan **Password di dalam modal**, menekan **Simpan Perubahan** akan **mengganti email dan kata sandi akun target** dengan milik admin yang sedang login.

### A.2 Yang dibuat
1. **Kotak pencarian di semua halaman admin** yang memakai `wire:model.live` untuk mencari (`user-manager`, `manual-enrollment` baris ±83 dan ±258, `transaction-manager` ±93, `inhouse-request-manager` ±38, dan lainnya; temukan semuanya):
   - `type="search"`, `autocomplete="off"`, `name` yang unik dan bukan `email`/`username` (misalnya `name="cari-pengguna"`);
   - `autocapitalize="none" spellcheck="false"` bila relevan.
2. **Modal Ubah/Tambah Akun:**
   - Email: `autocomplete="off"` dan `name="email-akun-target"`. Bila browser tetap mengisi, pakai `autocomplete="new-password"` pada kolom yang bukan password atau atribut abaikan dari pengelola kata sandi populer: `data-lpignore="true"`, `data-1p-ignore`, `data-bwignore`.
   - Password dan konfirmasi: `autocomplete="new-password"`, `name="password-baru-akun"` / `name="konfirmasi-password-baru-akun"`.
   - Kolom password **selalu dikosongkan** setiap kali modal dibuka (sudah di server; pastikan juga tidak ada nilai lama di DOM).
3. **Jaring pengaman di server** (`UserManager::store` / `PengelolaAkun`): bila admin mengubah akun **lain** dan isian email sama dengan email admin yang sedang login, **tolak** dengan pesan "Email ini milik akun Anda sendiri. Periksa kembali isian email." Tujuannya mencegah akun target tertimpa oleh isi otomatis.
4. **Periksa modal/formulir admin lain** yang memuat kolom password atau email untuk akun lain. Terapkan pola yang sama dan sebutkan di PR.

### A.3 Test
- Struktur view: kotak pencarian admin memakai `type="search"` dan `autocomplete="off"`; kolom password modal memakai `autocomplete="new-password"`; email modal memakai `autocomplete="off"` dan `name` yang bukan `email`.
- `store()` untuk akun lain dengan email = email pelaku ditolak, dan data target tidak berubah.
- Mengubah akun sendiri (bila diizinkan) dengan emailnya sendiri tetap boleh.

## B. Hapus akun kembali tersedia, tetapi aman

### B.1 Latar
L-13b (keputusan U4) mengganti hapus permanen dengan **Nonaktifkan**, karena hapus permanen ikut menghapus transaksi, enrollment, sertifikat, dan nilai (FK `cascade`); menghapus instruktur juga ikut menghapus kursus beserta seluruh penjualannya. **Pemilik kini meminta tombol Hapus kembali ada**, di samping Nonaktifkan.

### B.2 Aturan (default auditor, lihat keputusan U1–U4 di bagian D)
- **Hanya akun "kosong" yang bisa dihapus permanen.** Akun yang punya riwayat **ditolak** dengan pesan:
  > "Akun ini punya riwayat (transaksi, kelas, nilai, atau sertifikat), sehingga tidak dapat dihapus. Gunakan Nonaktifkan."
- **Akun kosong** = tidak ada baris yang merujuk akun itu di tabel mana pun yang menyimpan riwayat. Developer **wajib mendaftar semua FK ke `users`** dari migrasi. Hasil pemindaian auditor, minimal: `transactions`, `transaction_codes` (lewat transaksi), `enrollments`, `certificates`, `course_grades`, `submissions`, `lesson_task_submissions`, `quiz_attempts`, `post_test_attempts`, `lesson_progress`, `alumni_codes`, `user_points`, `fms_outbox`/`fms_tindakan_admin` (bila merujuk pelaku), `promo_codes.created_by`, kolom `graded_by`/`archived_by`/`deactivated_by`, serta `courses.instructor_id` (instruktur yang masih memiliki kursus **tidak boleh** dihapus).
  - Tabel teknis yang boleh ikut terhapus: `sessions`, `login_links`, token Sanctum, `model_has_roles`, `instructor_profiles` (beserta berkas fotonya), `legacy_password_resets`, notifikasi milik akun itu.
  - Buat satu kelas `App\Support\HapusAkunAman` (pola sama dengan `HapusKursusAman` dan `HapusKategoriAman`): pemeriksaan **di server**, di dalam transaksi DB dengan `lockForUpdate` pada baris `users`, dan berkas dihapus **setelah commit**.
- **Siapa boleh menghapus** (lewat Gate/Policy L-13, misalnya `akun.hapus`):
  - **Admin:** akun peserta dan instruktur yang kosong.
  - **Superadmin:** juga akun admin yang kosong.
  - **Tidak ada** yang bisa menghapus dirinya sendiri, superadmin mana pun, atau superadmin terakhir.
- **Konfirmasi:** modal konfirmasi yang meminta admin **mengetik email akun target** sebelum tombol "Hapus permanen" aktif, disertai teks "Tindakan ini tidak bisa dibatalkan."
- **Log:** `user.deleted` berisi id pelaku, id target, dan peran target (tanpa email/nama).
- **Hapus akun mandiri dari halaman profil tetap TIDAK ada** (L-13b), karena permintaan pemilik hanya untuk panel admin.
- Perintah ops `users:prune-guest` tidak diubah (sudah memakai kriteria akun kosong). Boleh memakai `HapusAkunAman` bila memudahkan.

### B.3 Tampilan
- Di **Admin → Users** (tabel dan kartu HP L-16d), tombol **Hapus** muncul di samping Nonaktifkan untuk akun yang boleh dihapus oleh pelaku.
  - Untuk akun yang punya riwayat, tombol boleh tetap tampil tetapi menjelaskan alasannya (tooltip atau pesan saat ditekan). Pilih salah satu dan sebutkan di PR.
- Pemeriksaan "kosong" untuk tampilan **tanpa N+1**: satu kueri gabungan per halaman daftar, atau cukup diperiksa saat tombol ditekan.

### B.4 Test
- Admin menghapus peserta kosong: berhasil; baris `users`, sesi, dan peran terhapus.
- Admin menghapus peserta yang punya **satu transaksi `expired`** (atau satu enrollment/sertifikat/nilai/progres): ditolak, dan semua data utuh.
- Admin menghapus instruktur yang masih memiliki kursus: ditolak.
- Admin mencoba menghapus akun admin: 403. Superadmin menghapus admin kosong: berhasil.
- Siapa pun mencoba menghapus dirinya sendiri atau superadmin: ditolak.
- Konfirmasi email salah: tidak terhapus (diperiksa di server, bukan hanya tombol nonaktif).
- Payload Livewire palsu (id akun lain) tetap melewati Gate dan pemeriksaan kosong.

## C. Instruktur mengunggah foto profil fasilitatornya sendiri

### C.1 Latar
Foto fasilitator (`instructor_profiles.photo_path`) tampil **publik** di halaman program, di blok fasilitator (`ProgramPage`). Sekarang hanya admin yang bisa mengubahnya, lewat `Livewire\Admin\CourseInstructorProfile` (di dalam Edit Kursus, `use RequiresAdmin`).
- Keputusan N3 (audit #65) menetapkan isi halaman program khusus admin.
- **Pemilik kini meminta instruktur boleh mengunggah foto profilnya sendiri.** Ini pengecualian N3 **khusus foto**. Gelar dan bio tetap diatur admin, kecuali pemilik memutuskan lain (U6).

### C.2 Yang dibuat
1. **Bagian "Foto profil fasilitator"** di halaman **Pengaturan Profil** (`profile/edit.blade.php`), **hanya untuk akun berperan instruktur** (Gate baru, misalnya `profil.ubah-foto-fasilitator`: instruktur aktif; admin juga boleh untuk dirinya sendiri):
   - pratinjau foto sekarang;
   - unggah (jpg/png/webp, **maksimal 1 MB**, aturan yang sama dengan `ProgramUploads::IMAGE_RULES`; SVG ditolak);
   - tombol **Hapus foto**;
   - teks bantu: "Foto ini tampil di halaman program kursus yang Anda ampu. Gunakan foto wajah yang jelas, rasio persegi, minimal 400×400 px."
2. **Penyimpanan:** pakai `ProgramUploads::store`/`delete` ke folder yang sama (`program/instructors`), simpan ke `instructor_profiles.photo_path` milik **akun yang login** (`user_id` dari sesi, **bukan dari input**). Buat profil bila belum ada. Berkas lama dihapus setelah berhasil diganti.
3. **Salinan ringan:** bila sudah ada pola pengecilan gambar (`FlyerOptimizer::makeScaled`, L-15), buat salinan WebP persegi ±600 px untuk ditampilkan. Bila memperumit, cukup batas 1 MB, dan sebutkan di PR.
4. **Admin tetap bisa** mengubah atau menghapus foto lewat `CourseInstructorProfile` seperti sekarang. Bila admin dan instruktur mengubah bersamaan, simpanan terakhir yang berlaku; tidak perlu penguncian khusus, cukup jangan sampai berkas yatim.
5. **Akun instruktur yang dinonaktifkan** tidak bisa login, jadi tidak bisa mengubah foto (sudah otomatis lewat `TolakAkunNonaktif`).

### C.3 Test
- Instruktur mengunggah foto: tersimpan di `instructor_profiles` miliknya, dan tampil di halaman program kursusnya.
- Instruktur tidak bisa mengubah foto instruktur lain (tidak ada parameter id; payload palsu tidak berpengaruh).
- Peserta tidak melihat bagian foto fasilitator, dan aksinya ditolak 403 bila dipaksa.
- SVG, berkas > 1 MB, dan PHP yang diberi nama `.jpg` ditolak.
- Mengganti foto menghapus berkas lama; menghapus foto mengosongkan `photo_path` dan menghapus berkasnya.
- Admin tetap bisa mengubah foto lewat Edit Kursus.

## D. Batasan dan keputusan

**Batasan:**
- Tidak menyentuh kode uang D3, `Enrollment.php`, maupun FMS.
- **Tanpa migrasi**, kecuali benar-benar perlu (sebutkan).
- Hormati Gate/Policy L-13. Jangan menambah `hasRole` baru.
- **Jangan mengubah test lama**, kecuali test L-13b yang memang mengunci "tidak ada hapus akun di panel admin". Sebutkan satu per satu di PR beserta alasannya.
- Desktop dan tampilan HP (L-16d) tetap konsisten; build ulang `public/build` bila ada kelas baru.

**Untuk dikonfirmasi pemilik (default dalam kurung):**

| ID | Isi | Default |
|---|---|---|
| U1 | Hapus permanen **hanya untuk akun kosong** (tanpa riwayat apa pun); akun berriwayat cukup dinonaktifkan | **Ya** |
| U2 | Admin menghapus peserta/instruktur kosong; superadmin juga admin kosong; tidak ada yang menghapus diri sendiri atau superadmin | **Ya** |
| U3 | Konfirmasi dengan mengetik email akun target | **Ya** |
| U4 | Hapus akun mandiri dari halaman profil tetap tidak ada | **Ya** |
| U5 | Instruktur hanya mengubah **foto**; gelar dan bio tetap oleh admin | **Ya** |
| U6 | Foto dari instruktur langsung tayang publik tanpa persetujuan admin | **Ya** (admin bisa mengganti/menghapus kapan saja) |

**Rilis:** `L-18a` (bagian A) sebaiknya dirilis secepatnya sebagai perbaikan kecil, karena tanpa migrasi dan hanya view + satu pemeriksaan server. `L-18b` (bagian B + C) mengikuti.

## E. Keputusan pemilik (28 Des 2026)

Pemilik **menyetujui U1–U6 sesuai default**:
- **U1:** hapus permanen hanya untuk akun kosong; akun yang punya riwayat cukup dinonaktifkan.
- **U2:** admin menghapus peserta/instruktur kosong; superadmin juga admin kosong; tidak ada yang menghapus diri sendiri atau superadmin.
- **U3:** konfirmasi dengan mengetik email akun target, diperiksa di server.
- **U4:** hapus akun mandiri dari halaman profil tetap tidak ada.
- **U5:** instruktur hanya mengubah foto fasilitatornya; gelar dan bio tetap oleh admin.
- **U6:** foto dari instruktur langsung tayang; admin bisa mengganti/menghapus kapan saja.

Keputusan ini **menggantikan** U4 L-13 (hapus akun di panel admin kembali ada, terbatas pada akun kosong) dan N3 L-13a khusus untuk foto fasilitator. Developer **tidak perlu** menulis usulan keputusan untuk butir-butir ini; ajukan hanya penyimpangan baru.
