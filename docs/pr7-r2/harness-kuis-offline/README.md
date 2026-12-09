# Harness uji browser kuis offline (PR7-R2)

Hanya untuk developer, bukan bagian aplikasi dan tidak ikut deploy. Semua data **sintetis**; tidak memakai kredensial
atau kunci nyata. Jalankan hanya terhadap DB sandbox lokal.

**Pengaman DB.** Harness MENGHAPUS isi `quiz_answers`, `quiz_attempts`, dan `lesson_progress` di antara skenario. Karena itu
`db.cjs` menolak berjalan (sebelum query apa pun) bila: `DB_DATABASE`, `DB_USERNAME`, atau `DB_PASSWORD` tidak diisi
eksplisit (tidak ada nilai default), nama DB tidak diawali `lms_br_` atau tidak mengandung `sandbox`, atau `DB_HOST` bukan
host lokal. `seed.php` menerapkan aturan nama DB yang sama dan menolak `APP_ENV` selain `local`/`testing`.

Dua skrip: `e2e.cjs` (Playwright, perilaku di browser) dan `race.cjs` (balapan paralel ke `/livewire/update`, lihat bawah).

`e2e.cjs` menjalankan 23 skenario uji (S1-S21, S4 dipecah a/b/c) dan 1 diagnostik (D1) terhadap `QuizPlayer` dan mencetak tabel **LULUS/GAGAL** per skenario.
Dijalankan pada kode R1 (PR #8), skenario yang menyentuh celah R2 akan GAGAL; pada kode R2 semuanya LULUS.

**Harness ini satu-satunya jaring pengaman logika klien (Alpine) kuis.** PHPUnit (`php artisan test`) hanya memeriksa server dan
bentuk markup; ratusan baris JS di `quiz-player.blade.php` (pembukuan pending, kirim ulang, hook commit, timer) tidak terjangkau
PHPUnit dan harness tidak ikut CI. Jalankan `e2e.cjs` (dan `race.cjs` bila `QuizPlayer.php` berubah) SEBELUM menggabungkan
perubahan apa pun pada `quiz-player.blade.php` atau `QuizPlayer.php`.

## Prasyarat

- PHP + MariaDB/MySQL lokal, dan DB sandbox kosong (nama diawali `lms_br_` atau mengandung `sandbox`, mis. `lms_sandbox`).
- Node dengan paket `playwright` dan Chromium terpasang (`NODE_PATH` menunjuk ke `node_modules` global).
- `public/build` sudah ada (tidak perlu build ulang).

## Cara menjalankan

Dari akar repo:

```bash
# 1. Env sandbox (isi DB_DATABASE/DB_USERNAME/DB_PASSWORD secara eksplisit; SESSION_DRIVER=file agar login browser stabil)
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=<user> DB_PASSWORD=<sandbox> DB_DATABASE=lms_sandbox
export APP_ENV=local SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync MAIL_MAILER=array APP_URL=http://127.0.0.1:8031

# 2. Skema + data sintetis (idempotent): siswa@example.test, kuis 20/3/1 soal dan kuis berbatas waktu 10 menit
php artisan migrate --force
php docs/pr7-r2/harness-kuis-offline/seed.php

# 3. Server dev. Jangan pakai `php artisan serve` (variabel env tidak diteruskan ke worker).
(cd public && PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8031 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &)

# 4. Uji
node docs/pr7-r2/harness-kuis-offline/e2e.cjs                   # semua skenario, tabel LULUS/GAGAL
node docs/pr7-r2/harness-kuis-offline/e2e.cjs --only S3,S4b     # sebagian
node docs/pr7-r2/harness-kuis-offline/e2e.cjs --json            # keluaran JSON
node docs/pr7-r2/harness-kuis-offline/race.cjs                  # balapan paralel (server saja, tanpa browser); --n=60 --k=4
```

Variabel opsional: `BASE_URL` (default `http://127.0.0.1:8031`), `DB_HOST`/`DB_PORT` (default lokal), `SEED_JSON` (lewati seed).
`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` WAJIB (dipakai juga oleh klien `mysql` untuk memeriksa/mereset tabel `quiz_attempts`,
`quiz_answers`, `lesson_progress` di antara skenario).
Kode keluar 1 bila ada skenario GAGAL. Matikan server dev setelah selesai.

## Skenario

| ID | Yang diuji |
|---|---|
| D1 | Diagnostik: promise `$wire.selectOption()` saat jaringan putus **menggantung** (tidak resolve/reject); hasil request hanya terbaca lewat hook `commit` Livewire |
| S1 | Alur normal 20 soal, hasil tampil tanpa reload, tanpa error JS |
| S2 | Putus saat memilih soal 8, lanjut, Submit: dikirim ulang otomatis lalu dinilai |
| S3 | A lalu B, B gagal tersimpan, Submit: yang dinilai B (DB), bukan A |
| S4a | Opsi terakhir lalu Submit dengan server lambat 800 ms: hasil tampil tanpa reload |
| S4b | Request gabungan `[selectOption, submitQuiz]` (klien tanpa pra-kirim): hasil tetap dirender |
| S4c | Request gabungan `[submitQuiz, selectOption]`: hasil tetap dirender |
| S5 | Offline saat Submit dengan jawaban pending: tidak dinilai, pesan jelas; setelah online Submit berhasil |
| S6 | Reload setelah gagal memilih: pending dikirim ulang di `init()` |
| S7 | Kuis berbatas waktu yang sudah lewat: kirim-ulang ditolak server, tidak berulang tanpa akhir, dinilai dari DB |
| S8 | `localStorage` melempar error: kuis tetap jalan, tanpa uncaught error / Alpine Expression Error (juga memanggil `clearSaved()` langsung: event `quiz-submitted` tiba sesudah elemen kuis dilepas morph, jadi handler-nya tidak terjangkau lewat alur Submit biasa) |
| S9 | Klik ganda Submit: satu panggilan `submitQuiz`, satu penilaian |
| S10 | Dua tab, attempt sama: tab usang tidak menimpa jawaban yang lebih baru setelah reload |
| S11 | Gagal-A tidak menimpa jawaban B yang sukses |
| S12 | Jaring pengaman server (`quiz-answers-missing`) tetap bekerja bila jawaban hilang di DB |
| S13 | Pembukuan pending (A/B/A, gagal-A, sukses-A belakangan) tanpa jaringan |
| S14 | Format lama R1 (peta penuh di `localStorage`) tetap terbaca aman |
| S15 | Jaringan putus tepat saat `submitQuiz`: pesan netral ("hasil penilaian belum diterima"), tombol aktif lagi, Submit ulang berhasil |
| S16 | Render penuh (`$refresh`) di tengah kuis dengan jawaban pending: Submit tetap bekerja dan navigasi tidak ter-reset (x-data konstan) |
| S17 | Tab usang di-resync ke attempt baru (dimulai di tab lain): layar bersih (objek data dan teks layar sama), jawab ulang, Submit berhasil |
| S18 | Balasan `submitQuiz` hilang SETELAH server menilai (gagal): pesan netral; Submit ulang menampilkan hasil percobaan (bukan layar mulai) |
| S19 | Balasan HTTP 200 non-JSON (portal captive) mengunci antrean Livewire: pesan menyebut muat ulang halaman; reload memulihkan |
| S20 | Waktu habis saat offline: `timeExpired` diulang tiap 5 detik; setelah online hasil tampil tanpa reload |
| S21 | Dua tab di browser yang sama: jawaban pending tab A (`localStorage` bersama) ikut terkirim saat Submit dari tab B |

### Balapan paralel (`race.cjs`)

PHPUnit tidak bisa memicu balapan sungguhan (semua tes berbagi satu koneksi DB), jadi balapan diuji lewat HTTP nyata ke
`/livewire/update` dengan banyak request paralel dari snapshot yang sama:

| ID | Yang diuji |
|---|---|
| B1 | `selectOption` (jawaban salah) paralel dengan `submitQuiz`: jawaban TIDAK boleh berubah setelah dinilai (`is_correct` dan skor selalu cocok dengan jawaban tersimpan) |
| B2 | `selectOption` paralel untuk soal yang sama pada attempt baru: tepat satu baris `quiz_answers` per soal |

Tanpa penguncian baris attempt di `selectOption()` keduanya GAGAL (sekitar 10-15% putaran B1 dan sebagian besar putaran B2);
dengan penguncian (PR7-R2) keduanya LULUS.

Catatan: urutan soal diacak server (kuis wajib-lulus selalu diacak), jadi nomor di layar tidak sama dengan teks
"Soal N" di DB. Harness memakai id soal menurut posisi di layar.

## Cara kerja perbaikan R2 (ringkas)

- **Server** (`QuizPlayer`): setiap request yang di dalamnya terjadi penilaian atau `resyncFromDb()` pasti dirender,
  apa pun urutan call `#[Renderless]` (`selectOption`) di request yang sama. Request hanya-`selectOption` dan jalur
  "submit tidak lengkap" tetap tanpa render.
- **Server, konkurensi**: `selectOption()` berjalan dalam transaksi dengan baris attempt terkunci (`FOR UPDATE`), sama seperti
  penilaian, sehingga jawaban tidak bisa berubah setelah dinilai dan tidak ada baris `quiz_answers` ganda (diuji `race.cjs`).
  `startQuiz()`/`retryQuiz()` selalu dirender; tab yang attempt-nya sudah dinilai di tempat lain menampilkan hasil percobaan itu.
- **Klien**: atribut `x-data` elemen kuis KONSTAN (nilai server lewat `data-*`) dan `wire:key` per attempt. Bila `x-data` berubah
  antar-render, Alpine membuat objek data baru sementara tombol yang sudah terinisialisasi tetap terikat ke objek lama (Submit macet).
- **Klien** (Alpine): `localStorage` hanya menyimpan jawaban *pending* (belum dikonfirmasi server). Tombol Submit
  mengirim ulang semua pending lewat `selectOption` yang sama, menunggu balasan server, baru memanggil `submitQuiz()`.
  Bila masih gagal: tidak ada penilaian dan muncul pesan jelas. Hasil request dibaca dari hook `commit` Livewire.

## Risiko sisa yang diterima

- **Dua perangkat berbeda mengerjakan attempt yang sama** (bukan hanya dua tab di browser yang sama): `localStorage`
  tidak dibagi antar perangkat, jadi pending di satu perangkat yang baru terkirim belakangan dapat menimpa jawaban
  yang sudah diganti di perangkat lain. Server tetap satu-satunya sumber kebenaran (jawaban terakhir yang sampai menang).
- Jawaban pending saat **waktu kuis habis** (timer `timeExpired`) tidak dikirim ulang otomatis; server menilai dari
  jawaban yang sudah tersimpan (toleransi 15 detik hanya berlaku untuk request yang sempat sampai). Panggilan `timeExpired`
  sendiri diulang tiap 5 detik sampai server membalas.
- Satu balasan HTTP 200 non-JSON (mis. halaman portal captive) mengunci antrean request Livewire komponen itu sampai halaman
  dimuat ulang (keterbatasan Livewire); pesan di layar menyuruh memuat ulang, dan jawaban pending dikirim ulang dari `localStorage`.
- Bila peserta menutup tab saat masih ada pending dan `localStorage` tidak bisa dipakai (mode privat/penuh), pending itu
  hilang; jaring pengaman server (`quiz-answers-missing`) tetap menolak submit bila ada soal kosong, tetapi jawaban
  yang sudah terisi (A) tetap dinilai sebagai A.
