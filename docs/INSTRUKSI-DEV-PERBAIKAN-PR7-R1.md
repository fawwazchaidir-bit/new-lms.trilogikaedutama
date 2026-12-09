# Instruksi Developer: PR7-R1 — Jawaban Kuis Gagal Tersimpan Saat Koneksi Putus

**Tanggal:** 8 Des 2026
**Prioritas:** Sedang. Dikerjakan sebagai PR susulan setelah PR #7 di-merge.
**Basis:** `main` setelah PR #7 (`claude/perbaikan-submit-kuis` @ `c8b3c15`)
**Ukuran:** `QuizPlayer.php` (±10 baris), `quiz-player.blade.php` (±25 baris), 1 test
**Patch di bawah sudah diuji auditor** di browser dan pada suite lengkap.

## 1. Masalah

Koneksi peserta putus tepat saat memilih jawaban (misalnya soal 8). Akibatnya:
- **Di layar:** jawaban terlihat terpilih, hitungan 20/20 terjawab, tombol Submit aktif.
- **Di server:** hanya 19 jawaban tersimpan.
- **Saat Submit:** ditolak dengan pesan umum "Mohon jawab semua pertanyaan". Peserta tidak tahu soal mana yang bermasalah.
- **Refresh tidak menolong.** `init()` menimpa jawaban server dengan isi `localStorage`, jadi layar tetap 20/20.
- **Pesan penolakan memakai `session()->flash()`,** yang memicu render ulang. Render ulang ini me-reset navigasi Alpine (masalah yang sama dengan bug PR #7).

## 2. Solusi

Prinsipnya: **server (tabel `quiz_answers`) tetap satu-satunya sumber kebenaran**, sesuai desain C3. Client hanya membantu menyinkronkan.

| Bagian | Perubahan |
|---|---|
| A. `init()` di Blade | Jawaban di `localStorage` yang tidak sama dengan jawaban server dikirim ulang lewat `selectOption()`. Server tetap memvalidasi attempt, waktu, dan soal/opsi. Isi `localStorage` disamakan dengan hasil akhirnya. |
| B. `submitQuiz()` | Bila ada soal yang belum tersimpan: **tanpa render ulang** (`skipRender()`), kirim event `quiz-answers-missing` berisi ID soal yang kurang. |
| C. Alpine | Event diterima, lalu: soal tersebut ditandai belum terjawab, navigasi dibuka ke soal pertama yang kurang, dan muncul pesan merah "Jawaban soal nomor X belum tersimpan…". Pesan hilang begitu peserta memilih jawaban lagi. |

**Yang tidak berubah:**
- Penilaian tetap dari DB dan soal terkunci (`question_order`).
- `submitQuiz()` tetap menolak jawaban yang belum lengkap.
- Tidak ada method publik baru, tidak ada data jawaban yang diterima dari client saat submit.

## 3. Patch

```diff
diff --git a/app/Livewire/Classroom/QuizPlayer.php b/app/Livewire/Classroom/QuizPlayer.php
index 72d0897..319e538 100644
--- a/app/Livewire/Classroom/QuizPlayer.php
+++ b/app/Livewire/Classroom/QuizPlayer.php
@@ -365,11 +365,16 @@ public function submitQuiz($forceSubmit = false)
             $answers = QuizAnswer::where('attempt_id', $attempt->id)
                 ->pluck('selected_option_id', 'question_id')->toArray();
 
-            foreach ($this->lockedQuestionsFor($attempt) as $question) {
-                if (empty($answers[$question->id])) {
-                    session()->flash('error', 'Mohon jawab semua pertanyaan sebelum submit.');
-                    return;
-                }
+            $missing = $this->lockedQuestionsFor($attempt)
+                ->filter(fn ($q) => empty($answers[$q->id]))
+                ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
+
+            if ($missing) {
+                // Tanpa render ulang (render ulang me-reset navigasi Alpine). Browser diberi tahu soal mana
+                // yang belum tersimpan di server, lalu menandai dan membuka soal tersebut.
+                $this->skipRender();
+                $this->dispatch('quiz-answers-missing', ids: $missing);
+                return;
             }
         }
 
diff --git a/resources/views/livewire/classroom/quiz-player.blade.php b/resources/views/livewire/classroom/quiz-player.blade.php
index 1e6e579..0b280fb 100644
--- a/resources/views/livewire/classroom/quiz-player.blade.php
+++ b/resources/views/livewire/classroom/quiz-player.blade.php
@@ -215,22 +215,35 @@ class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo
                                 questionIds: @js($questions->pluck('id')->toArray()),
                                 storageKey: 'quiz_answers_{{ $lesson->id }}_{{ $currentAttempt?->id ?? 'new' }}',
 
+                                missingMessage: '',
+
                                 init() {
-                                    // Load saved answers from localStorage
-                                    const saved = localStorage.getItem(this.storageKey);
-                                    if (saved) {
-                                        try {
-                                            const savedAnswers = JSON.parse(saved);
-                                            // Merge with existing answers
-                                            this.answers = {...this.answers, ...savedAnswers};
-                                        } catch (e) {
-                                            console.error('Error loading saved answers:', e);
+                                    // Server (tabel quiz_answers) = sumber kebenaran. Jawaban di localStorage yang belum
+                                    // tersimpan di server (mis. koneksi putus saat memilih) dikirim ulang, bukan dianggap beres.
+                                    let saved = {};
+                                    try { saved = JSON.parse(localStorage.getItem(this.storageKey) || '{}') || {}; } catch (e) {}
+                                    for (const [qId, optId] of Object.entries(saved)) {
+                                        const id = Number(qId);
+                                        if (optId == null || !this.questionIds.includes(id)) continue;
+                                        if (this.answers[id] != optId) {
+                                            this.answers[id] = optId;
+                                            $wire.selectOption(id, optId);
                                         }
                                     }
+                                    localStorage.setItem(this.storageKey, JSON.stringify(this.answers));
+                                },
+
+                                markMissing(ids) {
+                                    ids.forEach(id => { this.answers[id] = null; });
+                                    localStorage.setItem(this.storageKey, JSON.stringify(this.answers));
+                                    const nums = ids.map(id => this.questionIds.indexOf(id) + 1).filter(n => n > 0).sort((a, b) => a - b);
+                                    this.missingMessage = 'Jawaban soal nomor ' + nums.join(', ') + ' belum tersimpan (koneksi sempat terputus). Silakan pilih ulang jawabannya, lalu klik Submit.';
+                                    if (nums.length) this.currentQuestion = nums[0] - 1;
                                 },
 
                                 selectAnswer(questionId, optionId) {
                                     this.answers[questionId] = optionId;
+                                    this.missingMessage = '';
                                     localStorage.setItem(this.storageKey, JSON.stringify(this.answers));
                                     $wire.selectOption(questionId, optionId);
                                 },
@@ -262,7 +275,7 @@ class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo
                                 clearSaved() {
                                     localStorage.removeItem(this.storageKey);
                                 }
-                            }" @quiz-submitted.window="clearSaved()">
+                            }" @quiz-submitted.window="clearSaved()" @quiz-answers-missing.window="markMissing($event.detail.ids)">
 
             <!-- Progress & Navigation Header -->
             <div class="mb-8 bg-gray-50 dark:bg-gray-700/50 rounded-xl p-4 border border-gray-100 dark:border-gray-700">
@@ -399,6 +412,8 @@ class="flex items-center gap-2 px-6 py-3 bg-emerald-600 text-white rounded-xl fo
                 </template>
             </div>
 
+            <p x-show="missingMessage" x-text="missingMessage" class="text-center text-sm text-red-600 font-medium mt-4"></p>
+
             <!-- Answered Status Hint -->
             <p x-show="answeredCount < totalQuestions" class="text-center text-sm text-amber-600 mt-4">
                 ⚠️ <span x-text="totalQuestions - answeredCount"></span> soal belum dijawab
diff --git a/tests/Feature/Security/QuizAnswerPolicyTest.php b/tests/Feature/Security/QuizAnswerPolicyTest.php
index 17202d5..2a126ef 100644
--- a/tests/Feature/Security/QuizAnswerPolicyTest.php
+++ b/tests/Feature/Security/QuizAnswerPolicyTest.php
@@ -158,4 +158,23 @@ public function test_submit_still_requires_every_answer_after_renderless_select_
         $this->assertTrue($tab->get('submitted'));
         $this->assertTrue($tab->get('passed'));
     }
+
+    public function test_incomplete_submit_reports_missing_questions_without_rerender(): void
+    {
+        $course = $this->makeCourse();
+        $student = $this->makeUser('student');
+        $this->enroll($student, $course);
+        $lesson = $this->makeQuizLesson($course, 3, ['quiz_complete_on' => 'submission']);
+        $questions = $lesson->questions()->with('options')->get();
+
+        $tab = Livewire::actingAs($student)->test(QuizPlayer::class, ['lesson' => $lesson])->call('startQuiz');
+        foreach ($questions->take(2) as $q) {
+            $tab->call('selectOption', $q->id, $this->quizCorrectOptionId($q));
+        }
+
+        $tab->call('submitQuiz');
+        $tab->assertDispatched('quiz-answers-missing', ids: [(int) $questions->last()->id]);
+        $this->assertArrayNotHasKey('html', $tab->effects, 'penolakan tidak boleh merender ulang (navigasi Alpine ter-reset)');
+        $this->assertFalse($tab->get('submitted'));
+    }
 }
```

## 4. Hasil Uji Auditor (patch di atas, Chromium + MariaDB, kuis 20 soal)

| Skenario | Hasil |
|---|---|
| Koneksi putus di soal 8, tanpa refresh, klik Submit | Ditolak **tanpa** reset navigasi. Layar pindah ke soal 8 dengan pesan "Jawaban soal nomor 8 belum tersimpan…". Peserta pilih ulang → Submit berhasil. DB: 20 jawaban, `completed_at` terisi. |
| Koneksi putus di soal 8, lalu refresh halaman | Jawaban soal 8 otomatis terkirim ulang. Submit berhasil pada klik pertama. DB: 20 jawaban. |
| Alur normal | Tersubmit, 20 jawaban |
| Pilih jawaban terakhir lalu langsung Submit | Tersubmit, 20 jawaban |
| Suite lengkap | **659/659 lulus**, ditambah 1 test baru lulus |

## 5. Uji Manual Sebelum Rilis

1. Mulai kuis. Di salah satu soal, buka DevTools → Network → **Offline**, pilih jawaban, lalu kembalikan ke **Online**.
2. Jawab sisa soal, klik Submit. Pastikan muncul pesan merah yang menyebut nomor soal tersebut dan layar langsung membuka soal itu.
3. Pilih ulang jawabannya, klik Submit. Kuis harus tersubmit.
4. Ulangi langkah 1, lalu **refresh** halaman sebelum Submit. Submit harus langsung berhasil.

## 6. Deploy

Sama seperti PR #7:
- 1 file PHP + 1 file Blade
- tanpa migrasi, tanpa build aset
- jalankan `view:clear` setelah unggah
