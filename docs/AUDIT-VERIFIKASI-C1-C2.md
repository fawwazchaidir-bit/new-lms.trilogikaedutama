# Verifikasi Perbaikan C1 & C2

Ini laporan audit atas perbaikan developer di branch `claude/gallant-ritchie-60jv3e`:
- C1: commit `4607f5d`
- C2: commit `849b115`

Metode: kode dibaca baris per baris, lalu **diuji dengan serangan sungguhan**. Pengujian memakai Livewire test, deteksi MIME asli, dan 2 proses paralel untuk race condition. Semuanya dijalankan pada salinan kode developer dengan database MariaDB berisi data simulasi. 25 test bawaan proyek tetap lulus, jadi tidak ada regresi.

| Item | Status | Sisa temuan |
|---|---|---|
| C1 — Upload tugas akhir (RCE/XSS) | **Tertutup** (vektor utama) | 1 Medium, 1 Medium (data lama), 2 Low |
| C2 — Post/Pre-Test dinilai ulang & bypass waktu | **Sebagian besar tertutup** | 1 Medium (race condition → attempt kedua) |

---

## C1 — Hasil Uji

| Serangan | Hasil |
|---|---|
| Upload `shell.php`, `shell.phtml`, `.htaccess` | Ditolak |
| PHP disamarkan jadi `shell.jpg` / `shell.pdf` (isi diawali `<?php`) | Ditolak (MIME terdeteksi `text/x-php`) |
| `x.html`, `x.svg` berisi `<script>` | Ditolak |
| Polyglot (PNG asli + kode PHP), teks + PHP bernama `.jpg`, HTML berheader `%PDF` | Lolos validasi, **tetapi** disimpan sebagai `uuid.png` / `uuid.jpg` / `uuid.pdf` di `storage/app/private`. Tidak bisa dieksekusi dan tidak bisa dibuka lewat URL publik, jadi **aman**. |
| Download oleh tamu | Diarahkan ke login |
| Download oleh siswa lain / instruktur kursus lain | 403 |
| Download oleh pemilik / instruktur kursus | 200. Header: `attachment`, `application/octet-stream`, `nosniff`, `private` |
| Submit dengan enrollment `cancelled` | 403 |

### Sisa temuan C1

**C1-R1 · Medium — File sementara Livewire masih memakai ekstensi asli dari browser**

Lokasi: `vendor/livewire/.../TemporaryUploadedFile.php:175-181` (perilaku bawaan Livewire 3.7). Proyek ini tidak punya `config/livewire.php`.

Risiko:
- Sebelum `submit()` divalidasi, Livewire sudah menyimpan file sementara bernama `xxxx-meta<base64>-.php` di disk **default** (`FILESYSTEM_DISK`) selama ±24 jam.
- Jika di produksi `FILESYSTEM_DISK=public`, file `.php` itu ada di `/storage/livewire-tmp/`, dan celah RCE C1 kembali terbuka.
- Hal yang sama terjadi jika masalah docroot C4 belum beres.

Perbaikan (tanpa SSH):
1. Buat file `config/livewire.php` dengan isi berikut:
   ```php
   <?php
   return [
       'temporary_file_upload' => [
           'disk' => 'local',          // selalu privat, apa pun FILESYSTEM_DISK
           'rules' => ['required', 'file', 'max:12288'],
           'directory' => 'livewire-tmp',
           'middleware' => 'throttle:20,1',
           'max_upload_time' => 5,
           'cleanup' => true,
       ],
   ];
   ```
2. Cek `.env` produksi lewat File Manager. Pastikan `FILESYSTEM_DISK=local`.
3. Hapus `bootstrap/cache/config.php` jika ada, supaya konfigurasi dibaca ulang.

---

**C1-R2 · Medium — File tugas lama (sebelum perbaikan) masih di disk publik**

Lokasi: `storage/app/public/submissions/*`.

Risiko:
- File tugas lama masih bisa diunduh siapa saja yang tahu URL-nya. Peluangnya kecil karena nama file acak 40 karakter.
- Yang lebih penting: jika dulu ada yang sempat mengunggah `.php`/`.html`, file itu **masih ada**. `.htaccess` baru memblokir eksekusinya, tapi file tersebut harus diperiksa dan dibersihkan.

Perbaikan (File Manager cPanel):
1. Buka `storage/app/public/submissions/`. Cari file dengan ekstensi **selain** pdf, doc(x), xls(x), ppt(x), zip, rar, jpg, jpeg, png. Jika ada, catat nama dan tanggalnya, unduh sebagai bukti, lalu hapus.
2. Pindahkan seluruh folder `storage/app/public/submissions` ke `storage/app/private/submissions`. Path di database tidak perlu diubah karena controller sudah mencari di disk `local` lebih dulu.

---

**C1-R3 · Low — `.htaccess` di `storage/app/public`**

- Baris `Options -Indexes -ExecCGI` memicu error 500 di hosting yang tidak mengizinkan override `Options`. Akibatnya semua thumbnail kursus ikut rusak.
  - Setelah deploy, buka satu URL thumbnail. Jika 500, hapus baris `Options`. Blok `FilesMatch` sudah cukup untuk mencegah eksekusi.
- File ini hanya melindungi jika `public/storage` berupa **symlink**. Jika folder disalin manual ke `public_html/storage`, salin juga `.htaccess`-nya (file tersembunyi).

---

**C1-R4 · Low — File lama dihapus sebelum database di-update**

Lokasi: `SubmissionForm.php:86-89`.

Jika `updateOrCreate` gagal, record di database menunjuk file yang sudah terhapus. Perbaikan: simpan path lama ke variabel dan hapus file **setelah** `updateOrCreate` berhasil.

---

**Catatan (bagian dari H1, bukan C1)**

`Admin/SubmissionManager.php:43,70`: `openGradingModal` dan `saveGrading` masih memakai `Submission::find($id)` tanpa filter kursus. Akibatnya instruktur bisa menilai tugas kursus lain. Perbaikan:

```php
Submission::where('course_id', $this->course->id)->findOrFail($id)
```

---

## C2 — Hasil Uji

| Serangan | Hasil |
|---|---|
| `$wire.set('submitted' / 'score' / 'passed' / 'questions' / 'currentAttempt' / 'remainingSeconds')` | Ditolak (`CannotUpdateLockedPropertyException`) |
| Submit ulang dengan jawaban benar setelah dinilai | Skor tetap; tidak ada attempt baru |
| `retryPostTest` / `startAttempt` saat `allow_retry = false` | Tidak membuat attempt baru |
| Ganti jawaban lalu submit setelah waktu habis | Diabaikan; hanya jawaban yang tersimpan sebelum deadline yang dinilai |
| Mengirim ID opsi benar milik soal lain | Dibuang; skor 0 |
| Kunci jawaban (`is_correct`) di payload/HTML saat mengerjakan | Tidak ada |
| Reload halaman di tengah ujian | Timer berlanjut, tidak reset |

### Sisa temuan C2

**C2-R1 · Medium — Race condition `startAttempt` → siswa mendapat attempt kedua**

Lokasi:
- `PostTestPlayer.php:140-185`
- `PreTestPlayer.php` (`startAttempt`, pola yang sama)

Bukti: dua request "Mulai" dikirim bersamaan dari 2 tab/skrip. Hasilnya **7 dari 10 percobaan menghasilkan 2 attempt terbuka**.

Alur serangan:
1. Siswa menyelesaikan attempt pertama.
2. Halaman Review menunjukkan soal mana yang salah.
3. Siswa me-reload halaman. Attempt kedua otomatis dimuat, dikerjakan ulang, dan **dinilai**. Di pengujian, skor naik dari 0 menjadi 100, padahal `allow_retry = false` atau Pre-Test hanya boleh 1×.

Penyebab: pengecekan "sudah pernah/masih ada attempt?" dan `PostTestAttempt::create()` tidak berjalan di dalam lock.

Perbaikan (dua lapis):

```php
// a) startAttempt(): serialisasi per siswa
public function startAttempt()
{
    DB::transaction(function () {
        \App\Models\User::whereKey(Auth::id())->lockForUpdate()->first(); // request kedua menunggu di sini

        $inProgress = PostTestAttempt::where('user_id', Auth::id())
            ->where('post_test_id', $this->postTest->id)
            ->whereNull('completed_at')->latest()->first();
        if ($inProgress && !$inProgress->isExpired()) {
            $this->currentAttempt = $inProgress;
            $this->remainingSeconds = $inProgress->getRemainingSeconds();
            $this->loadAnswersFromAttempt($inProgress);
            return;
        }
        if (!$this->postTest->canUserRetry(Auth::id())) {
            session()->flash('error', 'Anda tidak dapat mengulang Post-Test ini.');
            return;
        }
        // ... create attempt + generateQuestionsForAttempt seperti sekarang
    });
}

// b) processSubmission(): sabuk pengaman, di dalam transaksi setelah openAttempt(lock: true)
$sudahAda = PostTestAttempt::where('user_id', Auth::id())
    ->where('post_test_id', $this->postTest->id)
    ->whereNotNull('completed_at')
    ->where('id', '!=', $attempt->id)
    ->exists();
if ($sudahAda && ($this->postTest->isPreTest() || !$this->postTest->allow_retry)) {
    return false; // attempt duplikat hasil race tidak dinilai
}
```

Terapkan hal yang sama di `PreTestPlayer` (ganti `$this->postTest` dengan `$this->preTest`).

---

## Kesimpulan

- **C1 aman untuk production** setelah dua langkah berikut, yang bisa dikerjakan lewat File Manager dalam ±15 menit:
  - C1-R1: buat `config/livewire.php` dan cek `FILESYSTEM_DISK`.
  - C1-R2: bersihkan dan pindahkan file tugas lama.
- **C2 bisa di-deploy sekarang**. Ini sudah jauh lebih aman daripada sebelumnya karena celah utama (regrade tanpa batas, bypass timer, manipulasi skor) tertutup total. C2-R1 dijadwalkan sebagai perbaikan berikutnya sebelum ujian Post-Test BNSP berikutnya dibuka.

---

## Audit Ulang C2 — Versi Terbaru (`b1acdc4`)

Commit yang diaudit:
- `660917f` — tindak lanjut verifikasi C1–C2
- `b1acdc4` — tindak lanjut review C1–C3

**Status: C2 TERTUTUP. Layak masuk Gelombang 1.**

| Uji | Hasil |
|---|---|
| 61 test keamanan developer (Post-Test, Pre-Test, regresi review) di MariaDB | 61/61 lulus |
| 7 uji serangan independen auditor (properti terkunci, regrade, bypass waktu, opsi asing, attempt duplikat, kebocoran kunci jawaban, timer) | 7/7 lulus |
| **Race nyata:** 2 proses menekan "Mulai" bersamaan, 10× Post-Test + 10× Pre-Test | 0/20 menghasilkan attempt ganda; kedua tab mendapat attempt yang sama |
| **Race nyata:** 2 proses menekan "Submit" bersamaan, 8× | Dinilai 1×; poin diberikan 1×; tab kedua menampilkan nilai asli |

C2-R1 (race `startAttempt`) **tertutup**. Penyebabnya diatasi dua lapis:
- Lock per siswa di `serializedForUser()`.
- Sabuk pengaman `isDuplicateAttempt()` saat penilaian.

**Koreksi atas audit sebelumnya:** `autoSubmitAttempt()` pada versi `849b115` masih `public` dan menerima model binding. Akibatnya siswa bisa memanggilnya dengan ID attempt orang lain dan melihat jawaban siswa tersebut. Celah ini terlewat di verifikasi pertama, ditemukan oleh review developer, dan sudah ditutup (`protected`) di `b1acdc4`.

### Catatan tersisa (bukan celah C2)

- **Kebijakan ujian (Owner):** Post-Test dengan `allow_retry = 1` boleh diulang tanpa batas, dan halaman Review menunjukkan soal mana yang salah. Dengan soal yang sama setiap kali, peserta bisa lulus dengan cara coba-coba.
  - Untuk ujian BNSP, aktifkan **Bank Soal** (`random_questions_count` < jumlah soal) atau matikan retry.
  - Batas jumlah percobaan bisa dijadikan fitur berikutnya.
- **Deploy:** jangan unggah `tests/` dan `phpunit.xml` ke server produksi. `phpunit.xml` berisi `APP_KEY` dan kredensial khusus testing. Pastikan `APP_KEY` di `.env` produksi **berbeda** dari yang ada di `phpunit.xml`.
- **Checklist operasional:** setelah versi ini live, langkah 15–16 (cek attempt ganda manual) tidak lagi rutin. Cukup jalankan sekali setelah deploy untuk membersihkan sisa data lama.
