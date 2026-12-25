# Instruksi Developer L-15 — Admin tahu video mana yang tayang sebagai pratinjau di halaman program

Tanggal: 25 Des 2026 · Basis: `main` @ `826df75` · Pemberi tugas: pemilik (Fawwaz)
Ukuran: kecil. Utamanya tampilan admin; §2.5 menambah pengecilan gambar sampul saat diunggah. Tanpa migrasi, dan **tanpa mengubah aturan pemilihan video**.
**L-14 sudah di `main` (#68, `7f62569`)**: kerjakan L-15 di atas `main` terbaru. **Kerjakan L-15 sebelum L-16d** (keduanya mengubah `course-curriculum.blade.php`).

## 1. Masalah (laporan pemilik)

Pemilik menyalakan pratinjau pelajaran, lalu video muncul di halaman program. Saat pratinjau pelajaran **dimatikan**, video di halaman program **tidak ikut hilang**. Saat pratinjau **diganti**, videonya **tidak ikut berganti**.

**Hasil reproduksi auditor** (MySQL 8, lewat `CourseCurriculum` sebagai admin, kode `main`):

| Langkah | Video di halaman program |
|---|---|
| Pratinjau pelajaran A dinyalakan | A |
| Pratinjau A dimatikan | tidak ada |
| Pratinjau dipindah ke B | B |
| Tautan video B diganti | video baru |
| **`intro_video_url` (Video perkenalan) diisi** | video perkenalan |
| Pratinjau B dimatikan, Video perkenalan masih terisi | **tetap video perkenalan** |

Halaman program tidak di-cache (header `no-cache, private`; tidak ada cache aplikasi di `ProgramPage`/`CourseController`).

**Penyebab:** `ProgramPage::resolvePreview()` (`app/Support/ProgramPage.php`, sekitar baris 167-200) **mengutamakan Video perkenalan** (`courses.intro_video_url`, diisi di Admin → Edit kursus → isi halaman program). Baru setelah itu ia memakai pelajaran **video YouTube** bertanda Pratinjau yang paling awal di silabus.
- Aturan ini benar dan **tetap dipakai**.
- Masalahnya, **admin tidak diberi tahu.** Tombol "Izinkan Pratinjau Gratis" di modal pelajaran (`resources/views/livewire/admin/course-curriculum.blade.php`, sekitar baris 1035-1048) tidak menyebut bahwa Video perkenalan sedang menggantikannya, dan tidak ada tempat yang menunjukkan video mana yang sedang tayang di halaman depan.

## 2. Yang dibuat

### 2.1 Satu sumber kebenaran untuk "video yang tayang"
- Tambahkan metode baca di `ProgramPage` (atau kelas kecil terpisah), misalnya `sumberPratinjau(Course $course): ?array`. Ia mengembalikan:
  - `sumber`: `'perkenalan'` atau `'pelajaran'`;
  - `video_id`;
  - `judul`;
  - `lesson_id` (bila dari pelajaran).
- **Wajib memakai logika yang sama persis** dengan `resolvePreview()`. Ekstrak satu fungsi bersama; jangan menyalin aturan, supaya tampilan admin tidak bisa berbeda dari halaman depan.
- Tanpa kueri berlebih: cukup satu kali per render halaman admin.

### 2.2 Halaman Kurikulum (`CourseCurriculum`)
1. **Kotak keterangan di atas daftar modul** (bila kursus punya pratinjau):
   - "Video pratinjau di halaman program: **{judul}** (dari **Video perkenalan** / dari pelajaran **{judul pelajaran}**)", dengan tautan **"Lihat halaman program"** (tab baru) dan tautan **"Ubah Video perkenalan"** ke halaman isi program;
   - bila tidak ada: "Belum ada video pratinjau di halaman program. Tandai satu pelajaran **video YouTube** sebagai Pratinjau, atau isi Video perkenalan."
2. **Modal pelajaran, di bawah tombol "Izinkan Pratinjau Gratis":**
   - bila `intro_video_url` terisi dan sah: teks peringatan kuning **"Video perkenalan sedang terisi, sehingga halaman program menampilkan video perkenalan, bukan pratinjau pelajaran ini. Pelajaran ini tetap bisa dibuka gratis oleh pengguna yang login."**;
   - bila pelajaran bukan tipe video YouTube (PDF, teks, kuis, unggahan video): teks abu-abu **"Pelajaran ini bisa dibuka gratis, tetapi tidak tampil sebagai video di halaman program (hanya video YouTube yang bisa)."**;
   - bila ada pelajaran Pratinjau lain yang **lebih awal** di silabus dan bertipe video YouTube: teks abu-abu **"Halaman program menampilkan pratinjau paling awal: {judul pelajaran lain}."**
3. **Lencana di daftar pelajaran:** pelajaran yang **sedang tayang** di halaman program diberi lencana tambahan **"Tayang di halaman program"**, di samping lencana Pratinjau yang sudah ada (sekitar baris 261).

### 2.3 Halaman isi program (`CourseProgramContent`)
- Di bawah kolom **"Video perkenalan (tautan YouTube)"** (`course-program-content.blade.php`, sekitar baris 210-214), tampilkan status:
  - bila kolom terisi: "**Sedang tayang** di halaman program. Pratinjau pelajaran di Kurikulum tidak ditampilkan selama kolom ini terisi. Kosongkan untuk memakai pratinjau pelajaran: **{judul pelajaran pratinjau, bila ada}**.";
  - bila kosong: "Kosong. Halaman program memakai pratinjau pelajaran: **{judul}**" (atau "belum ada").
- Perbaiki teks bantu lama ("menjadi video di kartu beli") supaya sesuai dengan L-14 bila L-14 sudah masuk, misalnya "menjadi video pratinjau di halaman program".

### 2.4 Setelah simpan
- Setelah menyimpan pelajaran (`saveLesson`) atau isi program, kotak keterangan dan lencana langsung diperbarui tanpa muat ulang halaman.

### 2.5 Tindak lanjut audit L-14 (#68), disetujui pemilik 26 Des 2026

1. **Sampul pratinjau dikecilkan otomatis saat diunggah (Z1).**
   - Masalah: gambar sampul unggahan admin (`preview_poster` di isi program) disajikan apa adanya. Sampul JPG 198 KB membuat LCP ponsel memburuk dari 1,58 s menjadi 2,85 s (bukti `docs/paket-e/bukti-l14/lighthouse-sebelum-sesudah.txt`).
   - Saat sampul disimpan, buat salinan **WebP lebar 1280 px** (kualitas ±80, dengan pola yang sama seperti `FlyerOptimizer` untuk flyer), lalu sajikan salinan itu. Berkas asli tetap disimpan.
   - Sampul yang sudah ada sebelumnya dibuatkan salinannya lewat perintah sekali jalan (boleh memperluas `program:flyers` atau membuat perintah serupa yang dijalankan manual).
   - Target: sampul yang disajikan ≤ 100 KB untuk gambar 1280×720 biasa, dan LCP ponsel halaman program dengan sampul setara dengan tanpa sampul.
2. **Judul video tidak ditimpakan di atas sampul (S4).** Di `components/program/preview-player.blade.php`, hapus judul yang ditempel di bagian atas gambar, karena bertumpuk dengan teks yang sudah ada di sampul. Judul cukup ada di label tombol bawah: "Putar: {judul}" (dipotong rapi; di ponsel boleh "Putar pratinjau kelas" saja). `aria-label` tetap memuat judul.
3. **Cadangan tinggi flyer (S1).** `flyerReserve` di `buy-card.blade.php` masih menambah ±58 px untuk tombol pratinjau yang sudah dihapus L-14. Hilangkan tambahan itu bila pemutar ada di hero.
4. **Teks bantu admin (S13).** Sudah tercakup §2.3: "Video perkenalan" menjadi video pratinjau di halaman program, bukan "di kartu beli".
5. **Aturan konten (untuk admin):** di bawah kolom unggah sampul, tampilkan teks bantu "Disarankan 1280×720 (16:9). Gambar dikecilkan otomatis." Unggah sampul sendiri untuk setiap kursus berbayar, supaya halaman tidak memuat thumbnail YouTube sebelum persetujuan cookie (S7).

Test tambahan:
- sampul yang diunggah menghasilkan salinan WebP ≤ 1280 px, dan halaman program memakai salinan itu;
- perintah sekali jalan membuat salinan untuk sampul lama (dengan `--dry-run`);
- pemutar tidak lagi memuat judul di atas gambar, dan label bawah memuat judul;
- `flyerReserve` tanpa +58 saat pemutar ada di hero.

## 3. Batasan

- **Aturan pemilihan video tidak berubah** (Video perkenalan > pelajaran video YouTube Pratinjau paling awal).
- Halaman publik tidak berubah, kecuali butir §2.5 (sampul lebih ringan, judul pindah ke label bawah, tinggi flyer).
- Hanya Livewire admin `CourseCurriculum`, `CourseProgramContent`, view-nya, `ProgramPage` (ekstrak fungsi bersama), serta untuk §2.5: penyimpanan dan pengecilan sampul, `preview-player`, dan `buy-card`.
- Hormati kewenangan L-13: instruktur pemilik melihat kotak keterangan di Kurikulum kursusnya. Halaman isi program tetap khusus admin (N3).
- **Jangan mengubah test lama.** Tidak menyentuh kode uang D3.
- Build ulang `public/build` bila ada kelas Tailwind baru.

## 4. Test

1. `sumberPratinjau` sama dengan `ProgramPage::preview` untuk kombinasi berikut:
   - perkenalan kosong + 1 pelajaran;
   - perkenalan terisi + pelajaran;
   - 2 pelajaran Pratinjau, dan yang paling awal tampil;
   - pelajaran Pratinjau bertipe PDF tidak dihitung;
   - URL perkenalan tidak sah, sehingga pelajaran yang tampil.
2. Kurikulum: kotak keterangan menyebut sumber yang benar untuk setiap kombinasi di atas, dan lencana "Tayang di halaman program" hanya ada di pelajaran yang benar.
3. Modal pelajaran: peringatan kuning muncul bila Video perkenalan terisi; teks abu-abu muncul untuk pelajaran non-YouTube dan bila ada pratinjau lebih awal.
4. Isi program: status di bawah kolom Video perkenalan benar, baik saat terisi maupun kosong.
5. Skenario laporan pemilik (Video perkenalan terisi → matikan Pratinjau pelajaran): Kurikulum menunjukkan sumbernya Video perkenalan, sehingga admin tahu harus mengubah di mana.
6. Seluruh suite lulus di MySQL 8, dan GitHub CI hijau. Lampirkan tangkapan layar Kurikulum (kotak keterangan + modal) dan halaman isi program.

## 5. Selesai bila

- [ ] Admin selalu bisa melihat **video mana yang tayang** di halaman program dan **dari mana sumbernya**, di Kurikulum dan di isi program.
- [ ] Modal pelajaran memberi tahu bila pratinjau pelajaran tidak akan tampil di halaman program, beserta alasannya.
- [ ] Aturan pemilihan video tidak berubah; halaman publik hanya berubah sesuai §2.5.
- [ ] Tindak lanjut L-14 (§2.5) selesai: sampul dikecilkan otomatis, judul tidak bertumpuk, cadangan tinggi flyer benar.
- [ ] Satu PR, judul diawali `L-15:`.

## 6. Catatan untuk admin (sambil menunggu L-15)

Bila video di halaman program tidak berubah setelah pratinjau pelajaran dimatikan atau diganti, cek **Admin → Courses → Edit → isi halaman program → "Video perkenalan (tautan YouTube)"**. Selama kolom itu terisi, video itulah yang tayang.
- Kosongkan kolom itu untuk memakai pratinjau pelajaran.
- Atau ganti videonya langsung di kolom itu.
