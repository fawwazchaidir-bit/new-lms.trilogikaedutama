# Audit PR #7 — Perbaikan Tombol Submit Kuis Materi

**Tanggal:** 8 Des 2026
**Yang diaudit:** branch `claude/perbaikan-submit-kuis` @ `c8b3c15` → `main` (basis: `main` terbaru)
**Instruksi acuan:** `docs/INSTRUKSI-DEV-PERBAIKAN-SUBMIT-KUIS.md`

## Kesimpulan

**LAYAK MERGE DAN DEPLOY.**
- Perbaikan sesuai instruksi dan terbukti menutup bug.
- Tidak ada perubahan di luar lingkup.
- Pengaman C3 tetap utuh.

Ada satu temuan sisa (**PR7-R1, Low–Medium**) yang sudah ada sebelum PR ini. Temuan itu tidak menahan merge dan bisa dikerjakan sebagai perbaikan susulan.

## Isi PR

| File | Perubahan | Sesuai instruksi |
|---|---|---|
| `app/Livewire/Classroom/QuizPlayer.php` | `#[Renderless]` pada `selectOption()`. Isi method, `submitQuiz()` dan `#[Locked]` tidak berubah. | Ya (§4.1) |
| `resources/views/livewire/classroom/quiz-player.blade.php` | `wire:target="submitQuiz"` pada tombol Submit dan span loading | Ya (§4.2) |
| `tests/Feature/Security/QuizAnswerPolicyTest.php` | 3 test: atribut Renderless, respons tanpa HTML tapi jawaban tersimpan, submit tetap menolak jawaban belum lengkap | Ya (§5), melebihi permintaan |

## Hasil Uji Auditor

| Uji | Hasil |
|---|---|
| Suite lengkap pada `c8b3c15` | **659/659 lulus** (3.097 assertion) |
| Test baru mendeteksi bug: `#[Renderless]` dicabut | 2 dari 3 test baru **merah**, jadi test-nya bekerja |
| Browser (Chromium), kuis 20 soal, alur normal | Submit tampil dan aktif; tersubmit; DB: `completed_at` terisi, 20 jawaban tercatat |
| Browser, pilih jawaban terakhir lalu langsung Submit | Tersubmit; 20 jawaban tercatat; semua request Livewire 200 |
| Navigasi setelah menjawab soal terakhir | `Sebelumnya` tetap aktif; `Submit Quiz` tetap ada; mundur-maju normal |
| Tombol Submit saat memilih jawaban | Tidak lagi berkedip "Memproses..." |

Koreksi dari developer diterima: kuis **1 soal** memang tidak terdampak bug ini. Di kuis 1 soal, soal pertama sekaligus soal terakhir, sehingga reset navigasi tidak mengubah tombol. Kalimat "berapa pun jumlah soalnya" di dokumen instruksi kurang tepat untuk N=1.

## PR7-R1 · Low–Medium — Jawaban yang gagal terkirim terlihat "terjawab", submit ditolak terus

**Masalah ini sudah ada sebelum PR #7. Bukan regresi.**

**Skenario (diuji di browser):**
1. Koneksi peserta putus tepat saat memilih jawaban soal 8. Jawaban tampil terpilih di layar, tapi tidak tersimpan di server.
2. Hasilnya:
   - layar: 20 terjawab, tombol Submit aktif
   - server: hanya 19 jawaban tersimpan
3. Submit → ditolak "Mohon jawab semua pertanyaan sebelum submit."
4. Peserta **tidak tahu soal mana** yang belum tersimpan.
5. **Refresh tidak menolong:** layar tetap menunjukkan 20 terjawab. Penyebabnya, `init()` menggabungkan jawaban dari `localStorage` di atas jawaban server (`this.answers = {...this.answers, ...savedAnswers}`).

**Risiko:** peserta di koneksi HP tidak stabil terjebak dan mengira LMS rusak. Akibatnya beban admin bertambah dan kepercayaan peserta turun.

Peserta sebenarnya bisa keluar dari kondisi ini dengan mengklik ulang jawaban di soal yang bermasalah, tapi tidak ada petunjuk soal mana.

**Perbaikan yang disarankan (kecil, sisi tampilan saja):**

1. **Sinkronkan ulang saat halaman dimuat.** Di `init()` blok kuis (`quiz-player.blade.php`): untuk setiap jawaban di `localStorage` yang tidak ada di jawaban server, kirim ulang. Jawaban server diambil dari `@js($answers)`, yang bersumber dari tabel `quiz_answers`.
   ```js
   init() {
       const server = { ...this.answers };
       const saved = JSON.parse(localStorage.getItem(this.storageKey) || '{}');
       for (const [qId, optId] of Object.entries(saved)) {
           if (optId != null && server[qId] == null && this.questionIds.includes(Number(qId))) {
               this.answers[qId] = optId;
               $wire.selectOption(Number(qId), optId);   // server tetap memvalidasi soal/opsi
           }
       }
   },
   ```
2. **Pesan penolakan menyebut nomor soal.** Di `submitQuiz()`, kumpulkan nomor soal yang belum tersimpan (urutan `question_order`), lalu tampilkan, misalnya: "Soal nomor 8 belum tersimpan. Silakan pilih ulang jawabannya."
3. **Opsional:** tandai soal yang request simpannya gagal, misalnya dengan menangkap error `$wire.selectOption(...)` lalu memberi warna merah pada nomor soalnya.

**Uji penerimaan:** putuskan koneksi saat memilih satu jawaban (DevTools → Offline), sambungkan lagi, refresh halaman. Lalu cek:
- jawaban otomatis tersimpan ulang dan Submit berhasil; **atau**
- pesan menyebut nomor soal yang perlu dipilih ulang.

## Catatan Deploy

- **Isi deploy:** 1 file PHP + 1 file Blade. Tanpa migrasi, tanpa build aset. Setelah unggah, jalankan `view:clear` (atau kosongkan `storage/framework/views/`).
- **Branch `claude/gallant-ritchie-60jv3e` belum memuat perbaikan ini.** Setelah PR #7 masuk `main`, bawa `main` ke branch tersebut agar tidak hilang saat paket berikutnya di-merge.
