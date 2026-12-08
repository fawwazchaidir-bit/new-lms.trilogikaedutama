# Instruksi Developer: Perbaikan Tombol Submit Kuis Materi

**Tanggal:** 8 Des 2026
**Prioritas:** Tinggi. Peserta tidak bisa menyelesaikan kuis materi, sehingga progres kursus dan sertifikat tertahan.
**Ukuran perubahan:** 2 baris kode + 1 test.
**Basis kode:** `main` @ `eb19a15`

---

## 1. Gejala

Terjadi di semua kuis materi (`QuizPlayer`), berapa pun jumlah soalnya:

1. Peserta menjawab soal 1 sampai N-1 dan pindah ke soal terakhir. Tombol **Submit Quiz** tampil (masih nonaktif karena soal terakhir belum dijawab).
2. Peserta memilih jawaban soal terakhir.
3. Tombol **Submit Quiz hilang**, diganti tombol **Selanjutnya** yang tidak berbuat apa-apa. Tombol **Sebelumnya** ikut nonaktif.
4. Kartu soal terakhir tetap tampil. Peserta terjebak dan tidak bisa submit.

Post-Test dan Pre-Test **tidak terdampak** karena tampilannya tidak memakai paginasi Alpine.

Bug ini **sudah ada sebelum perbaikan keamanan C3** (diuji juga pada kode lama `8713c89`). Jadi ini bukan regresi Gelombang 1.

## 2. Bukti Reproduksi (browser sungguhan)

Pengujian: aplikasi `main` dijalankan dengan MariaDB, kuis 20 soal, akun siswa, Chromium (Playwright).

Isi area tombol navigasi (`div.flex.items-center.justify-between.mt-8`):

| Saat | Isi area tombol |
|---|---|
| Di soal 20, sebelum menjawab | `Sebelumnya`, `<template x-if>`, `<template x-if>`, **`Submit Quiz` (nonaktif)** |
| Sesudah menjawab soal 20 | `Sebelumnya` **(nonaktif)**, `<template x-if>`, **`Selanjutnya`**, `<template x-if>` |
| Klik "Selanjutnya" | Tidak berubah. Peserta terjebak. |

## 3. Akar Masalah

File: `app/Livewire/Classroom/QuizPlayer.php` → `selectOption()`, bersama `resources/views/livewire/classroom/quiz-player.blade.php`.

1. Navigasi soal di sisi browser dikelola Alpine (`x-data` berisi `currentQuestion`, `answers`, `answeredCount`). Tombol Selanjutnya/Submit dirender lewat `<template x-if>`.
2. Setiap klik jawaban memanggil `$wire.selectOption(...)`. Secara default, Livewire **merender ulang seluruh komponen** sesudahnya dan melakukan *morph* DOM terhadap HTML dari server.
3. HTML dari server hanya berisi `<template x-if>` kosong, tanpa tombol hasil render Alpine. *Morph* menimpa tombol yang disisipkan Alpine, lalu blok navigasi dievaluasi ulang dengan state awal (`currentQuestion = 0`). Hasilnya:
   - `Sebelumnya` → nonaktif (`currentQuestion === 0`)
   - yang tampil `Selanjutnya`, bukan `Submit Quiz`
   - kartu soal (`x-show`) tidak ikut berubah, jadi soal terakhir tetap terlihat
4. Di soal tengah efeknya tidak terasa karena tombol "Selanjutnya" memang tombol yang benar. Di soal terakhir efeknya fatal.

Render ulang ini sebenarnya **tidak diperlukan**. Tampilan kuis sepenuhnya dikendalikan Alpine, dan `selectOption()` hanya bertugas menyimpan jawaban ke tabel `quiz_answers`.

## 4. Perbaikan

### 4.1 Wajib — `app/Livewire/Classroom/QuizPlayer.php`

```php
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;   // tambah
```

```php
    #[Renderless]                          // tambah
    public function selectOption($questionId, $optionId)
    {
        // isi method TIDAK diubah
```

**Jangan diubah:**
- Isi `selectOption()`: validasi attempt terbuka, cek waktu, cek soal/opsi milik kuis, `QuizAnswer::updateOrCreate`.
- `submitQuiz()`: tetap memeriksa kelengkapan jawaban dari tabel `quiz_answers` dan soal terkunci (`question_order`). Ini perbaikan keamanan C3 dan C3-R1.
- Properti `#[Locked]`. `#[Renderless]` hanya melewati render; state dan snapshot komponen tetap diperbarui.

### 4.2 Disarankan — `resources/views/livewire/classroom/quiz-player.blade.php`

Pada tombol Submit, batasi indikator loading ke aksi submit saja. Dengan begitu tombol tidak berkedip "Memproses..." setiap kali peserta memilih jawaban:

```blade
<button wire:click="submitQuiz" wire:loading.attr="disabled" wire:target="submitQuiz"
        :disabled="answeredCount < totalQuestions" ...>
    ...
    <span wire:loading.remove wire:target="submitQuiz">Submit Quiz</span>
    <span wire:loading wire:target="submitQuiz">Memproses...</span>
```

Ikon `<span wire:loading.remove>` di tombol yang sama juga diberi `wire:target="submitQuiz"`.

## 5. Test Regresi

Tambahkan di `tests/Feature/Security/QuizAnswerPolicyTest.php` atau file test kuis yang sudah ada:

```php
public function test_select_option_is_renderless_so_alpine_navigation_is_not_reset(): void
{
    $method = new \ReflectionMethod(\App\Livewire\Classroom\QuizPlayer::class, 'selectOption');

    $this->assertNotEmpty(
        $method->getAttributes(\Livewire\Attributes\Renderless::class),
        'selectOption harus #[Renderless]: render ulang menimpa tombol Submit di soal terakhir'
    );
}
```

Seluruh suite harus tetap lulus. Hasil audit terakhir pada `main` adalah 656/656.

## 6. Uji Manual Sebelum Rilis (5 menit, akun siswa uji)

| # | Langkah | Hasil yang benar |
|---|---|---|
| 1 | Mulai kuis materi yang soalnya ≥ 10. Jawab semua soal sampai soal terakhir. | Setelah jawaban soal terakhir dipilih, tombol **Submit Quiz** tetap tampil dan aktif; **Sebelumnya** tetap aktif. |
| 2 | Klik **Submit Quiz**. | Nilai keluar; baris `quiz_attempts` terisi `completed_at` dan `score`. |
| 3 | Ulangi: pilih jawaban terakhir lalu **langsung** klik Submit secepat mungkin. | Tetap tersubmit tanpa pesan "Mohon jawab semua pertanyaan". |
| 4 | Di tengah kuis, refresh halaman. | Jawaban tersimpan tetap terpilih; kuis bisa dilanjutkan dan disubmit. |
| 5 | Kuis dengan batas waktu: biarkan waktu habis. | Kuis otomatis tertutup dan dinilai (perilaku lama tidak berubah). |

Uji 1–3 sudah dijalankan auditor di Chromium dengan perbaikan 4.1. Hasilnya:
- Normal: tersubmit.
- Submit cepat: tersubmit dengan 20/20 jawaban tercatat.
- Semua request Livewire berstatus 200.

## 7. Deploy

- Hanya mengubah 1 file PHP dan 1 file Blade. **Tidak ada migrasi, tidak perlu build aset.**
- Setelah unggah, bersihkan cache view: hapus isi `storage/framework/views/`, atau cron sekali jalan `artisan view:clear`.

**Untuk peserta yang terjebak sebelum perbaikan live:**
1. Refresh halaman kuis.
2. Buka soal terakhir lewat nomor soal.
3. Klik **Submit Quiz**.

Jawaban mereka sudah tersimpan di server, jadi tidak perlu mengulang.
