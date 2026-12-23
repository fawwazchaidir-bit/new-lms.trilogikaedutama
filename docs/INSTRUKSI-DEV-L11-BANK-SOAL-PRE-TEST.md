# Instruksi Developer L-11 — Bank Soal untuk Pre-Test, dan pemeriksaan hak akses di admin Pre-Test

Tanggal: 23 Des 2026 · Basis: `main` @ `5c2bf71` · Pemberi tugas: pemilik (Fawwaz)
Target: rilis sesudah 30–31 Des. **Jangan masuk paket rilis `442630f`.**

## 1. Latar belakang

Pemilik ingin menyiapkan **bank soal** untuk Pre-Test, misalnya 40 soal, lalu peserta hanya menerima **sejumlah soal yang ditentukan**, misalnya 20. Peserta tidak melihat seluruh bank. Post-Test sudah bisa melakukan ini; Pre-Test belum.

Hasil pemeriksaan auditor di `main`:

- **Mesin pengundian sudah dipakai bersama.** `PreTestPlayer::startAttempt()` memanggil `PostTest::generateQuestionsForAttempt()` (`PreTestPlayer.php:161`). Jalur tanpa pemetaan UK memakai `effectiveBankCount()`, yang menghormati `random_questions_count` bila `0 < N < jumlah bank` (`PostTest.php:237-244`).
- **Kolom `post_tests.random_questions_count` sudah ada** (migrasi `2026_03_03_100002`). **Tidak perlu migrasi.**
- **Penilaian sudah benar untuk sebagian soal.** Skor Pre-Test dihitung dari soal yang terkunci di snapshot percobaan saja (`PreTestPlayer.php:245-260`), jadi 20 dari 40 soal tetap menghasilkan skor 0–100.
- **Yang kurang ada tiga:**
  1. `PreTestManager` tidak punya properti, validasi, penyimpanan, maupun kolom form untuk `random_questions_count`. Akibatnya nilainya selalu `null`, dan peserta selalu menerima semua soal. Jumlah otomatis ±70% tidak berlaku untuk Pre-Test, karena `retryDrawsDiffer()` selalu `false` untuk Pre-Test.
  2. Layar sebelum mulai di `pre-test-player.blade.php` (baris ±15 dan ±161) menampilkan `{{ $questions->count() }}`. Sebelum percobaan dibuat, `loadQuestions()` memuat **seluruh bank** (`PreTestPlayer.php:42-56`), jadi peserta melihat jumlah bank, misalnya "40 Soal", bukan jumlah yang akan dikerjakan.
  3. **Celah keamanan lama (temuan K17, audit #61).** `PreTestManager` hanya memeriksa hak akses di `mount()`. Tidak ada `hydrate()` yang memeriksa ulang di setiap permintaan Livewire, dan `$course` serta `$preTest` tidak diberi `#[Locked]`. `PostTestManager` sudah benar (`PostTestManager.php:90-94`).

## 2. Yang harus dibuat

### 2.1 Pengaturan "Jumlah soal per peserta" di admin Pre-Test

- **Properti di `PreTestManager`:**
  - Tambahkan `public $random_questions_count = null;`.
  - Isi dari `$this->preTest->random_questions_count` di `loadPreTest()`.
- **Validasi di `savePreTest()`:**
  - Aturan: `'random_questions_count' => 'nullable|integer|min:1'`.
  - Kosong berarti **semua soal** (perilaku sekarang).
  - Bila diisi **lebih besar dari jumlah soal di bank**, tolak dengan pesan: "Tidak boleh lebih dari jumlah soal di bank ({N})."
  - Nilai **sama dengan** jumlah bank boleh disimpan, dan artinya semua soal.
  - Kalau Pre-Test belum punya soal, nilai boleh disimpan tanpa pembandingan (bank masih kosong).
- **Penyimpanan:** ikutkan `random_questions_count` di `updateOrCreate`. Ubah string kosong menjadi `null`.
- **Form admin**, di blok "Pengaturan Pre-Test":
  - Kolom angka berlabel **"Jumlah soal per peserta"**.
  - Teks bantu: "Kosongkan untuk menampilkan semua soal. Isi lebih kecil dari jumlah soal di bank agar tiap peserta mendapat soal acak dari bank."
  - Tampilkan status di bawahnya, mengikuti gaya Post-Test:
    - bila `effectiveBankCount()` tidak null: "Bank Soal aktif: tiap peserta mendapat {N} dari {jumlah bank} soal.";
    - bila tidak: "Semua {jumlah bank} soal ditampilkan.".
  - **Peringatan** bila nilai tersimpan ≥ jumlah bank (misalnya karena soal dihapus sesudahnya): "Jumlah soal per peserta ({N}) tidak lebih kecil dari jumlah soal di bank ({M}); semua soal akan ditampilkan."
- **Jangan ubah** `effectiveBankCount()`, `retryDrawsDiffer()`, maupun `generateQuestionsForAttempt()`. Perilaku Post-Test tidak boleh berubah. Pre-Test tetap tanpa jumlah otomatis 70%: hanya angka yang diisi admin yang berlaku.

### 2.2 Layar sebelum mulai menampilkan jumlah yang benar

- Sebelum percobaan dibuat, jumlah soal yang ditampilkan (header ±baris 15 dan kartu "… soal pilihan ganda" ±baris 161) memakai **`$preTest->questionsPerAttempt()`**, bukan `$questions->count()`.
- Setelah percobaan dibuat, `$questions->count()` (jumlah snapshot) tetap dipakai, termasuk di penghitung "x/y soal dijawab".
- **Mode pratinjau tanpa percobaan:** `loadQuestions()` tidak perlu lagi memuat seluruh bank beserta opsinya untuk peserta. Cukup hitungannya, atau kosongkan `$questions`. Pastikan tampilan sebelum mulai tidak bergantung pada isi bank.
  - Kalau ada pemakaian lain (misalnya pratinjau admin), pertahankan perilakunya dan beri komentar.

### 2.3 Hak akses diperiksa di setiap permintaan (menutup K17)

- Tambahkan di `PreTestManager` pola yang sama dengan `PostTestManager.php:90-94`:

  ```php
  public function hydrate(): void
  {
      $user = auth()->user();
      abort_unless($user && ($user->hasRole('admin') || $this->course->instructor_id === $user->id), 403, 'Unauthorized action.');
  }
  ```

- Beri `#[Locked]` pada `public Course $course` dan `public ?PostTest $preTest`.
  - Cek ulang setiap tempat yang mengisi `$this->preTest`, misalnya `savePreTest()` dan `loadPreTest()`. Pengisian dari server tetap boleh untuk properti `#[Locked]`.
- Semua aksi soal (`openQuestionModal`, `saveQuestion`, `deleteQuestion`, `updateQuestionOrder`, impor massal) sudah dibatasi ke `$this->preTest->questions()`. **Pertahankan pembatasan itu.**

## 3. Batasan

- **Tanpa migrasi.** Tidak menyentuh kode uang (D3), `Enrollment.php`, maupun logika Post-Test.
- **Pemetaan soal Pre-Test ke UK/modul tidak termasuk tugas ini.** Pre-Test tetap satu bank tanpa kuota per UK.
- **Pre-Test yang sudah berjalan:** percobaan yang sudah dibuat tetap memakai snapshot lamanya (semua soal). Pengaturan baru hanya berlaku untuk percobaan yang **dimulai sesudah** disimpan.
- **Jangan mengubah test lama.**

## 4. Test yang diharapkan (MySQL 8 dan SQLite)

1. Admin menyimpan Pre-Test dengan bank 10 soal dan "Jumlah soal per peserta" = 4. Peserta yang memulai mendapat tepat 4 soal di snapshot. Setiap soal berasal dari bank Pre-Test itu, tanpa duplikat.
2. Skor dihitung dari 4 soal itu saja: 4 benar = 100, 2 benar dengan poin sama = 50.
3. Kolom kosong: peserta mendapat semua 10 soal (perilaku lama).
4. Nilai lebih besar dari bank ditolak dengan pesan. Nilai sama dengan bank boleh disimpan, dan peserta mendapat semua soal.
5. Layar sebelum mulai menampilkan "4 Soal", bukan "10 Soal", dan tidak memuat teks soal mana pun dari bank.
6. Nilai tersimpan 8, lalu bank dikurangi menjadi 6: admin melihat peringatan, dan peserta mendapat 6 soal.
7. **Hak akses:**
   - instruktur kursus lain yang memanggil aksi Livewire `PreTestManager` (misalnya `deleteQuestion`, `savePreTest`) dengan snapshot curian mendapat 403;
   - pengguna yang perannya dicabut di tengah sesi mendapat 403 pada permintaan berikutnya;
   - mengubah `course`/`preTest` dari klien ditolak (`#[Locked]`).
8. **Regresi Post-Test:** test Post-Test/Bank Soal yang ada tetap lulus tanpa diubah.

## 5. Selesai bila

- [ ] Kolom "Jumlah soal per peserta" ada di admin Pre-Test dan tersimpan ke `random_questions_count`, dengan validasi dan peringatan sesuai §2.1.
- [ ] Peserta Pre-Test menerima tepat N soal acak dari bank, dan skornya 0–100 dari N soal itu.
- [ ] Layar sebelum mulai menampilkan N, bukan jumlah bank.
- [ ] `PreTestManager` memeriksa hak akses di `hydrate()`, dan `course`/`preTest` diberi `#[Locked]`.
- [ ] Semua test baru di §4 lulus. Seluruh suite lulus di MySQL 8 dan GitHub CI hijau.
- [ ] Bundel CSS di-build ulang bila ada kelas Tailwind baru (`npm run build`, kosongkan `storage/framework/views` dulu).
- [ ] Satu PR, judul diawali `L-11:`.

## 6. Untuk dikonfirmasi pemilik (tulis di `docs/paket-e/USULAN-KEPUTUSAN-L11.md` bila ada penyimpangan)

- **L11-U1:** Pre-Test tanpa jumlah otomatis. Hanya angka yang diisi admin yang berlaku (berbeda dari Post-Test yang otomatis ±70% saat boleh mengulang). Saran auditor: **ya**, karena Pre-Test hanya satu kali percobaan.
- **L11-U2:** Pre-Test dan Post-Test tetap memakai **bank terpisah**. Bila pemilik ingin Pre-Test mengambil dari bank Post-Test, itu tugas terpisah.
