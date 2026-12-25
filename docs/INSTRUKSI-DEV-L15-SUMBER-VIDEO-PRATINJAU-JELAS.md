# Instruksi Developer L-15 — Admin tahu video mana yang tayang sebagai pratinjau di halaman program

Tanggal: 25 Des 2026 · Basis: `main` @ `826df75` · Pemberi tugas: pemilik (Fawwaz)
Ukuran: kecil, **hanya tampilan admin**. Tanpa migrasi, dan **tanpa mengubah aturan pemilihan video**.
Boleh dikerjakan sebelum, sesudah, atau bersamaan dengan L-14. Bila bersamaan, sebutkan di PR.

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

## 3. Batasan

- **Aturan pemilihan video tidak berubah** (Video perkenalan > pelajaran video YouTube Pratinjau paling awal).
- Halaman publik tidak berubah.
- Hanya Livewire admin `CourseCurriculum`, `CourseProgramContent`, view-nya, dan `ProgramPage` (ekstrak fungsi bersama).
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
- [ ] Aturan pemilihan video dan halaman publik tidak berubah.
- [ ] Satu PR, judul diawali `L-15:`.

## 6. Catatan untuk admin (sambil menunggu L-15)

Bila video di halaman program tidak berubah setelah pratinjau pelajaran dimatikan atau diganti, cek **Admin → Courses → Edit → isi halaman program → "Video perkenalan (tautan YouTube)"**. Selama kolom itu terisi, video itulah yang tayang.
- Kosongkan kolom itu untuk memakai pratinjau pelajaran.
- Atau ganti videonya langsung di kolom itu.
