# Verifikasi Perbaikan C3 — Kuis Lesson

Yang diaudit: branch `claude/gallant-ritchie-60jv3e`, versi terbaru `b1acdc4`. Commit C3 yang terkait:
- `c197c74` — perbaikan C3
- `b1acdc4` — tindak lanjut review

Metode: kode dibaca, lalu diserang langsung lewat Livewire test dan dua proses paralel. Database yang dipakai MariaDB.

**Status: SEBAGIAN TERTUTUP — masih ada 1 celah Critical (C3-R1) yang harus ditambal.**

| Uji | Hasil |
|---|---|
| 48 test keamanan kuis milik developer | 48/48 lulus |
| Semua state penting dikunci (`canRetry`, `showAnswers`, `submitted`, `score`, aturan kuis di model lesson, dll.) | Aman |
| Batas percobaan dihitung dari DB; `$forceSubmit` dari client diabaikan; waktu ditentukan jam server | Aman |
| Kunci jawaban (`is_correct`) di payload/HTML selama mengerjakan | Tidak ada |
| **Race nyata:** "Mulai" bersamaan dari 2 proses, 8× | 0/8 attempt ganda |
| **Race nyata:** "Submit" bersamaan dari 2 proses, 8× | Dinilai 1×; poin 1× |
| **Serangan baru: memperkecil himpunan soal** | **BOBOL** — lihat C3-R1 |

---

## C3-R1 · Critical — Lulus kuis dengan menjawab 1 soal saja

**Lokasi**
- `app/Livewire/Classroom/QuizPlayer.php:129` — `public function loadQuestions($savedOrder = null)`
- `QuizPlayer.php` — `gradeAttempt()` dan `submitQuiz()` memakai `$this->questions` sebagai himpunan soal yang dinilai

**Bukti (diuji):** kuis 10 soal, batas 1 percobaan, nilai lulus 70.
1. Siswa mulai kuis dan menjawab benar **1 soal** saja.
2. Dari console browser, siswa menjalankan `$wire.loadQuestions([id_soal_itu])`.
3. Siswa menekan Submit.

Hasilnya:
- **Skor 100, lulus.**
- Materi tercatat selesai, sehingga materi berikutnya terbuka.
- Poin diberikan.

**Penyebab:**
- Semua method `public` di komponen Livewire bisa dipanggil dari browser, lengkap dengan parameternya.
- `loadQuestions()` menerima daftar ID soal dari client dan mengganti `$this->questions`. Properti itu memang `#[Locked]`, tapi Locked hanya mencegah `$wire.set`, bukan perubahan yang dilakukan method server.
- Penilaian lalu menghitung skor dari himpunan soal yang sudah dikecilkan itu, bukan dari soal yang terkunci di attempt (`question_order`).

**Perbaikan (dua lapis):**
```php
// 1) Semua loader jadi protected (tidak dipanggil dari view; view hanya memakai
//    startQuiz, retryQuiz, submitQuiz, selectOption, timeExpired)
protected function loadQuestions($savedOrder = null) { ... }
protected function loadSavedAnswers() { ... }
protected function loadLastAttempt() { ... }
protected function loadActiveAttempt() { ... }
protected function loadCanRetry() { ... }

// 2) Penilaian & cek "semua soal terjawab" SELALU dari soal yang terkunci di attempt (DB),
//    bukan dari $this->questions
protected function lockedQuestionsFor(QuizAttempt $attempt)
{
    $ids = (array) $attempt->question_order;
    return $this->lesson->questions()->with('options')->whereIn('id', $ids)->get();
}
// di gradeAttempt():  $questions = $this->lockedQuestionsFor($locked);
//                     $totalQuestions = $questions->count();  (iterasi pakai $questions)
// di submitQuiz():    cek unanswered terhadap $this->lockedQuestionsFor($attempt)
```

Tambahkan test regresi: "memanggil `loadQuestions` dengan subset soal tidak mengubah skor".

**Pelajaran untuk seluruh kode:** setiap method `public` di komponen Livewire adalah endpoint API. Method yang tidak dipanggil dari view sebaiknya `protected`. Komponen lain sudah diperiksa:
- `PostTestPlayer::loadQuestions()` dan `PreTestPlayer::loadQuestions()` juga `public`, tapi tanpa parameter dan selalu memuat snapshot attempt dari DB, jadi aman. Tetap disarankan dijadikan `protected`.
- `getShuffledOptions($question)` dan `Show::isLessonAccessible(...)` adalah fungsi murni tanpa efek samping, jadi aman.

---

## Catatan kebijakan (Owner / admin kursus)

- Bawaan `quiz_show_answers = 'show'` menampilkan **jawaban benar setelah gagal**. Jika kuis boleh diulang, peserta tinggal menyalin jawaban di percobaan berikutnya.
  - Untuk kuis yang menjadi syarat kelulusan, gunakan **`hide_until_pass`** (jawaban tampil setelah lulus) dan aktifkan acak soal.
- Hal yang sama berlaku untuk Post-Test (lihat `AUDIT-VERIFIKASI-C1-C2.md`): aktifkan Bank Soal untuk ujian BNSP.

## Rekomendasi deploy

- **Ideal:** developer menambal C3-R1 dulu (kurang dari 1 jam + 1 test regresi), lalu C3 ikut Gelombang 1 bersama C1, C2, C4.
- **Jika Gelombang 1 tidak bisa menunggu:** deploy C3 versi sekarang **tetap lebih baik** daripada kode lama. Kode lama bisa dibobol dengan banyak cara (retry tanpa batas, kunci jawaban tampil, timer diabaikan, submit ulang). Versi sekarang tinggal punya satu celah. Jadi tetap deploy, lalu kirim tambalan C3-R1 secepatnya sebagai hotfix.
