# Instruksi Developer: E18 — Jumlah Soal Acak per Percobaan untuk Kuis Modul

**Tanggal:** 17 Des 2026
**Pemilik:** CEO Trilogika Edutama
**Posisi:** item kecil tersendiri di **Gelombang 2** Paket E, ikut rilis gabungan. Satu PR, dibuat dari `main` terbaru.
**Estimasi:** 1–1,5 hari, termasuk test.
**Aturan umum:** sama dengan bagian 0 `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md`:
- migrasi hanya aditif;
- logika uang D3 tidak disentuh;
- test lama tidak diubah;
- `php artisan test` penuh harus hijau;
- auditor menjalankan CI lokal sebelum merge.

## 1. Kebutuhan

Admin menyiapkan bank soal besar untuk satu kuis modul (mis. 100 soal), tetapi peserta hanya mengerjakan sebagian yang diambil acak (mis. 20 soal) di setiap percobaan.

## 2. Keadaan sekarang (dicek di `main`)

| Bagian | Kondisi |
|---|---|
| **Post-Test** | Sudah punya fitur ini: `post_tests.random_questions_count`, pengundian per UK, dan `PostTest::drawPreferringUnseen()` |
| **Kuis modul** (`lessons` bertipe `quiz`, `App\Livewire\Classroom\QuizPlayer`) | **Selalu menampilkan semua soal** di `Lesson::questions()`, paling jauh diacak urutannya (`quiz_shuffle_questions` / `shouldShuffleQuestions()`) |
| Penguncian soal per percobaan | **Sudah ada.** `QuizPlayer::startQuiz()` menyimpan `quiz_attempts.question_order`, dan penilaian memakai `lockedQuestionsFor($attempt)` (prinsip C3: server adalah sumber kebenaran). Pengundian cukup memilih soal sebelum dikunci |
| Pengaturan kuis di admin | `App\Livewire\Admin\CourseCurriculum` (`quizPassingScore`, `quizRetryPolicy`, `quizMaxAttempts`, `quizTimeLimit`, `quizCompleteOn`, `quizShuffleQuestions`, `quizShowAnswers`) |

## 3. Perilaku yang diminta

1. **Kolom aditif** `lessons.quiz_questions_per_attempt` (unsigned int, nullable).
   - `null` = **semua soal**, sama dengan perilaku sekarang. Kuis yang sudah ada tidak berubah sama sekali.
2. **Isian admin** di pengaturan kuis `CourseCurriculum`: "Jumlah soal yang tampil per percobaan".
   - Kosongkan untuk menampilkan semua soal.
   - Validasi: bilangan bulat ≥ 1.
   - Keterangan di bawahnya: "Bank soal saat ini: {M} soal. Peserta mengerjakan {N} soal acak setiap percobaan."
   - Bila N ≥ M, simpan tetap boleh, tetapi tampilkan catatan "semua soal akan tampil" (bank bisa bertambah belakangan).
3. **Saat percobaan baru dimulai** (`startQuiz()`, di dalam transaksi DB yang sudah ada):
   - Bila `quiz_questions_per_attempt` terisi dan lebih kecil dari jumlah soal di bank, pilih **N soal acak** lalu kunci ID-nya di `question_order`.
   - Bila kosong atau ≥ jumlah bank, pakai semua soal seperti sekarang.
   - Urutan soal tetap mengikuti aturan acak yang ada (`shouldShuffleQuestions()`). Kalau pengacakan urutan mati, N soal terpilih ditampilkan sesuai urutan `order` di bank.
4. **Percobaan ulang mendahulukan soal yang belum pernah dilihat** peserta itu di kuis ini.
   - "Sudah dilihat" diambil dari gabungan `question_order` semua percobaan peserta sebelumnya.
   - Ambil dulu dari soal yang belum pernah dilihat, lalu cukupi kekurangannya secara acak dari sisanya.
   - Ikuti pola `PostTest::drawPreferringUnseen()`. Boleh dipindah ke satu helper bersama asalkan perilaku Post-Test tidak berubah dan test Post-Test tetap hijau tanpa diubah.
5. **Penilaian hanya dari N soal terkunci.** Ini sudah begitu lewat `lockedQuestionsFor()`. Pastikan tidak ada tempat lain yang menghitung dari seluruh bank, misalnya:
   - persentase nilai;
   - "x dari y terjawab";
   - validasi "semua soal wajib dijawab" saat submit;
   - tampilan pembahasan jawaban;
   - batas lulus (`quiz_complete_on`/nilai minimal).
6. **Tampilan peserta:**
   - Sebelum mulai, halaman kuis menampilkan jumlah soal yang **akan dikerjakan** (N), bukan jumlah bank.
   - Selama dan sesudah percobaan, jumlah diambil dari `question_order` percobaan itu.
7. **Percobaan lama dan yang sedang berjalan tidak terpengaruh:**
   - Percobaan yang sudah punya `question_order` tetap memakai daftarnya.
   - Percobaan lama tanpa `question_order` tetap memakai semua soal (perilaku sekarang).
   - Mengubah N di admin hanya berlaku untuk percobaan **baru**.
8. **Soal dihapus dari bank** setelah terkunci di sebuah percobaan: perilakunya sama dengan sekarang (soal yang sudah tidak ada dilewati di tampilan dan penilaian). Jangan sampai error 500. Tambah test bila belum ada.
9. **Ringkasan di admin:** daftar materi kurikulum menampilkan "N dari M soal" untuk kuis yang memakai fitur ini.

## 4. Di luar lingkup

- Pengundian per Unit Kompetensi untuk kuis. Satu kuis modul sudah otomatis satu UK.
- Perubahan Post-Test dan Pre-Test.
- Impor soal massal (topik terpisah bila dibutuhkan).

## 5. Selesai bila

- [ ] Kuis dengan bank 100 soal dan N = 20: setiap percobaan baru berisi tepat 20 soal, tersimpan di `question_order`.
- [ ] Nilai, jumlah terjawab, validasi submit, pembahasan, dan status lulus dihitung dari 20 soal itu saja.
- [ ] Percobaan ke-2 dan ke-3: soal yang belum pernah dilihat didahulukan. Dengan bank 100 dan N = 20, lima percobaan pertama tidak mengulang soal.
- [ ] Bank lebih kecil dari N, atau N kosong: semua soal tampil (perilaku lama).
- [ ] Mengubah N saat ada percobaan berjalan tidak mengubah percobaan itu.
- [ ] Halaman kuis menampilkan N sebelum mulai, dan admin melihat "N dari M soal".
- [ ] Test Post-Test, kuis, dan D3/D11 yang ada tetap hijau **tanpa diubah**. Test baru mencakup semua butir di atas, termasuk soal dihapus setelah terkunci.
- [ ] `public/build` dibangun ulang bila view berubah (`composer install`, `php artisan view:clear`, `npm ci`, `npm run build`).

## 6. Rilis

- Satu migrasi aditif (`lessons.quiz_questions_per_attempt`), dijalankan sebelum kode seperti biasa.
- Tidak ada variabel `.env` baru.
- Setelah rilis, tim akademik mengisi N per kuis lewat admin. Kuis yang tidak diisi tetap menampilkan semua soal.
