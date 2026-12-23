# Instruksi Developer L-11 — Bank Soal Pre-Test, jumlah total Post-Test dibagi rata per UK, dan hak akses admin Pre-Test

Tanggal: 23 Des 2026 (§2.4 ditambahkan atas permintaan pemilik) · Basis: `main` @ `5c2bf71` · Pemberi tugas: pemilik (Fawwaz)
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

### 2.4 Post-Test: "Jumlah soal per percobaan" berlaku juga saat soal dipetakan ke UK (dibagi rata)

**Masalah (dilaporkan pemilik 23 Des, dengan tangkapan layar):** admin mengisi 40, tetapi karena soal sudah dipetakan ke UK, kolom itu diabaikan (`moduleQuotaPlan()` tidak membaca `random_questions_count`). Peserta malah menerima **95 dari 124 soal**, yaitu ±70% otomatis per UK ditambah semua soal yang belum dipetakan.

**Keputusan pemilik:** jumlah yang diisi admin adalah **jumlah total soal yang diterima peserta**, dibagi **rata** ke semua UK. Contoh: 125 soal dalam 12 UK, diisi 40, maka 40 : 12 = 3 sisa 4. Hasilnya 4 UK mendapat 4 soal dan 8 UK mendapat 3 soal.

**Aturan (ubah `PostTest::moduleQuotaPlan()`; `pickQuestionsPerModule()` dan snapshot tetap):**

1. **Bila `random_questions_count` = N terisi dan ada soal yang dipetakan ke UK**, mode **"total dibagi rata"** berlaku:
   - **Soal yang belum dipetakan (kelompok 0) tetap ikut semua**, dan **dihitung di dalam N**. Sisa untuk UK: `R = N − jumlah soal belum dipetakan`.
   - **Pembagian:** UK yang dihitung hanya yang punya ≥ 1 soal aktif; jumlahnya `U`.
     - Setiap UK mendapat `floor(R / U)`.
     - Sisa `R mod U` dibagikan +1 ke UK dengan **bank terbesar lebih dulu**; bila bank sama besar, ikuti **urutan modul di kursus**. Hasilnya harus deterministik (tidak acak), supaya tampilan admin sama dengan yang diterima peserta.
   - **Batas bank per UK:** kuota UK tidak boleh melebihi jumlah soal aktif UK itu. Kelebihannya **dibagikan ulang** dengan aturan yang sama ke UK lain yang masih punya soal, sampai R habis atau semua UK penuh.
   - **Kuota manual per UK diabaikan** dalam mode ini. Data di `post_test_module_quotas` **tidak dihapus**, supaya kembali berlaku bila N dikosongkan.
   - `manual` pada baris rencana bernilai `false`. Tambahkan penanda baru, misalnya `'mode' => 'total'`, supaya tampilan bisa membedakannya.
2. **Bila N kosong**, perilaku lama tidak berubah: kuota manual per UK, atau otomatis ±70%, ditambah semua soal belum dipetakan.
3. **Tanpa pemetaan UK sama sekali**, perilaku lama tidak berubah (`effectiveBankCount()`).

**Validasi di `PostTestManager::savePostTest()`**, saat ada soal yang dipetakan ke UK:
- `N ≥ jumlah soal belum dipetakan + U` (minimal 1 soal per UK). Pesan: "Minimal {X}: {U} UK masing-masing 1 soal, ditambah {k} soal yang belum dipetakan."
- `N ≤ jumlah soal aktif di bank`. Pesan: "Tidak boleh lebih dari jumlah soal di bank ({M})."
- Validasi lama "harus lebih kecil dari bank bila boleh mengulang" tetap berlaku untuk mode tanpa UK. Untuk mode UK: bila boleh mengulang dan **setiap** UK kuotanya sama dengan banknya (tidak ada variasi), tampilkan **peringatan**, bukan penolakan.
- Bila sesudah disimpan soal diarsipkan, dihapus, atau dipindah sehingga N tidak lagi memenuhi batas: **jangan gagal saat peserta memulai**.
  - N di bawah batas minimum: tetap 1 per UK ditambah semua soal belum dipetakan.
  - N di atas bank: ambil semua.
  - Admin melihat peringatan kuning di blok Bank Soal.

**Tampilan admin (`post-test-manager.blade.php` ±baris 88-120):**
- Judul kolom menjadi **"Jumlah soal per percobaan (total)"**. Kolom ini **tidak lagi bertuliskan "tidak dipakai"**.
- **Status hijau** dalam mode total: "Tiap percobaan mendapat **N** dari **M** soal, dibagi rata ke **U** UK ({a} UK × {x} soal, {b} UK × {x+1} soal){, ditambah k soal belum dipetakan}." Angka harus berasal dari `moduleQuotaPlan()` yang sama dengan yang dipakai saat pengundian.
- **Di bagian "Daftar Soal"**, dalam mode total:
  - kotak kuota per UK dan tombol **Atur** **dinonaktifkan**, dengan teks "diatur dari jumlah total";
  - label "Per percobaan: X" tetap tampil dengan keterangan "(bagi rata)".
- **Bila N kosong**, tampilan lama tetap. Ganti kalimat penutup hijau menjadi: "Isi jumlah total di atas untuk membagi rata ke semua UK."

**Dampak pada Post-Test yang sudah ada (WAJIB dicantumkan di PR dan checklist rilis):**
- Setiap Post-Test yang **sudah** punya `random_questions_count` terisi **dan** soal terpetakan ke UK akan **langsung berubah** jumlah soalnya saat kode ini dirilis. Contohnya kursus di laporan pemilik: dari 95 menjadi 40.
- Percobaan yang sudah dibuat tidak terpengaruh, karena memakai snapshot.
- Sertakan kueri baca untuk dijalankan ops **sebelum** deploy:

  ```sql
  SELECT pt.id, pt.course_id, pt.type, pt.random_questions_count,
         COUNT(q.id) AS bank_aktif,
         SUM(q.course_module_id IS NOT NULL) AS terpetakan
  FROM post_tests pt
  JOIN post_test_questions q ON q.post_test_id = pt.id AND q.archived_at IS NULL
  WHERE pt.type = 'post_test' AND pt.random_questions_count IS NOT NULL
  GROUP BY pt.id, pt.course_id, pt.type, pt.random_questions_count
  HAVING terpetakan > 0;
  ```

- Pemilik memeriksa daftarnya. Untuk kursus yang tidak ingin berubah, admin mengosongkan kolom itu sesudah deploy.

## 3. Batasan

- **Tanpa migrasi.** Tidak menyentuh kode uang (D3), `Enrollment.php`, maupun logika Post-Test.
- **Pemetaan soal Pre-Test ke UK/modul tidak termasuk tugas ini.** Pre-Test tetap satu bank tanpa kuota per UK.
- §2.4 hanya mengubah **perhitungan kuota** (`moduleQuotaPlan()`), validasi, dan tampilan admin. Pengundian (`pickQuestionsPerModule`, prioritas soal yang belum pernah muncul), snapshot, penilaian, skor per UK, dan arsip soal **tidak diubah**.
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
8. **Regresi Post-Test:** test Post-Test/Bank Soal yang ada tetap lulus tanpa diubah. Test yang secara sengaja mengunci perilaku lama "kolom jumlah diabaikan saat ada pemetaan UK", bila ada, **boleh diperbarui khusus untuk butir itu**, dan disebutkan satu per satu di deskripsi PR beserta alasannya.
9. **Bagi rata (§2.4):** 125 soal di 12 UK (masing-masing ≥ 4 soal), N = 40, tanpa soal belum dipetakan:
   - rencana 4 UK × 4 soal dan 8 UK × 3 soal (total 40); UK yang mendapat 4 adalah yang banknya terbesar, lalu urutan modul;
   - snapshot peserta berisi tepat 40 soal dengan jumlah per UK sesuai rencana.
10. **Batas bank UK:** satu UK hanya punya 2 soal, N = 40, 12 UK. UK itu mendapat 2, sisanya dibagikan ulang ke UK lain, dan total tetap 40.
11. **Soal belum dipetakan:** 5 soal belum dipetakan, N = 40, 12 UK. Peserta mendapat 5 soal belum dipetakan + 35 dibagi ke 12 UK (35 : 12 = 2 sisa 11, jadi 11 UK × 3 dan 1 UK × 2), total 40.
12. **Validasi:** N = 10 dengan 12 UK ditolak (minimal 12). N lebih besar dari bank aktif ditolak.
13. **Kuota manual tersimpan:** kuota manual per UK yang sudah ada diabaikan saat N terisi, tidak terhapus, dan berlaku kembali setelah N dikosongkan.
14. **N kosong:** hasilnya sama persis dengan perilaku sebelum L-11 (kuota manual/otomatis).
15. **Tampilan:** status hijau menampilkan angka yang sama dengan jumlah soal di snapshot peserta; kotak kuota per UK nonaktif dalam mode total.
16. **Arsip:** soal arsip tidak dihitung di bank UK maupun di M, dan pembagian memakai soal aktif saja.

## 5. Selesai bila

- [ ] Kolom "Jumlah soal per peserta" ada di admin Pre-Test dan tersimpan ke `random_questions_count`, dengan validasi dan peringatan sesuai §2.1.
- [ ] Peserta Pre-Test menerima tepat N soal acak dari bank, dan skornya 0–100 dari N soal itu.
- [ ] Layar sebelum mulai menampilkan N, bukan jumlah bank.
- [ ] `PreTestManager` memeriksa hak akses di `hydrate()`, dan `course`/`preTest` diberi `#[Locked]`.
- [ ] Post-Test dengan soal terpetakan ke UK: jumlah total N dibagi rata ke UK sesuai §2.4. Tampilan admin menunjukkan angka yang sama dengan yang diterima peserta, dan kotak kuota per UK nonaktif dalam mode total.
- [ ] Kueri dampak §2.4 dicantumkan di deskripsi PR.
- [ ] Semua test baru di §4 lulus. Seluruh suite lulus di MySQL 8 dan GitHub CI hijau.
- [ ] Bundel CSS di-build ulang bila ada kelas Tailwind baru (`npm run build`, kosongkan `storage/framework/views` dulu).
- [ ] Satu PR, judul diawali `L-11:`.

## 6. Untuk dikonfirmasi pemilik (tulis di `docs/paket-e/USULAN-KEPUTUSAN-L11.md` bila ada penyimpangan)

- **L11-U1:** Pre-Test tanpa jumlah otomatis. Hanya angka yang diisi admin yang berlaku (berbeda dari Post-Test yang otomatis ±70% saat boleh mengulang). Saran auditor: **ya**, karena Pre-Test hanya satu kali percobaan.
- **L11-U3:** dalam mode total, **soal yang belum dipetakan tetap ikut semua dan dihitung di dalam N**, sehingga angka yang diisi admin selalu sama dengan jumlah yang diterima peserta. Saran auditor: **ya**. Alternatifnya, petakan atau arsipkan semua soal yang belum dipetakan.
- **L11-U4:** sisa pembagian (+1 soal) diberikan ke UK dengan **bank terbesar lebih dulu**, lalu urutan modul. Alternatif lain adalah urutan modul saja.
- **L11-U5:** dalam mode total, **kuota manual per UK diabaikan** (tidak bisa dicampur). Bila suatu saat perlu bobot berbeda per UK, kosongkan N dan atur kuota per UK seperti sekarang.
- **L11-U6:** Post-Test yang **sudah** mengisi kolom jumlah dan memakai pemetaan UK akan **berubah jumlah soalnya** begitu rilis (contoh 95 menjadi 40). Daftar kursusnya diambil dengan kueri §2.4 sebelum deploy.
- **L11-U2:** Pre-Test dan Post-Test tetap memakai **bank terpisah**. Bila pemilik ingin Pre-Test mengambil dari bank Post-Test, itu tugas terpisah.

## 7. Keputusan pemilik (23 Des 2026)

Pemilik **menyetujui** semua butir §6 sesuai saran auditor:
- **L11-U1:** Pre-Test tanpa jumlah otomatis.
- **L11-U2:** bank Pre-Test dan Post-Test tetap terpisah.
- **L11-U3:** soal yang belum dipetakan ikut semua dan dihitung di dalam N.
- **L11-U4:** sisa pembagian ke UK dengan bank terbesar lebih dulu, lalu urutan modul.
- **L11-U5:** kuota manual per UK diabaikan (tidak dihapus) selama N terisi.
- **L11-U6:** perubahan jumlah soal pada Post-Test yang sudah ada diterima; daftarnya diperiksa dengan kueri §2.4 sebelum deploy.

Developer **tidak perlu** menulis `USULAN-KEPUTUSAN-L11.md` untuk butir-butir ini. File itu hanya untuk penyimpangan baru.
