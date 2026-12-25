# Spesifikasi: Bank Soal Acak per Unit Kompetensi (UK)

**Status:** keputusan Owner, 3 Des 2026. Siap dikerjakan developer.
**Basis kode:** branch `claude/gallant-ritchie-60jv3e` @ `c347142`.

## 1. Keputusan Owner

1. **Post-Test maksimal 2 percobaan.** Berlaku untuk semua Post-Test, termasuk yang sudah ada. Ini kebijakan final dan sesuai commit `3df46f3`.
2. **Bank soal diacak per Unit Kompetensi.** Setiap percobaan wajib memuat soal dari **setiap UK**. Unggah soal dilakukan **per UK**.

Alasannya: pengacakan ±70% dari seluruh bank (kode saat ini) bisa menghasilkan ujian yang tidak menyentuh satu UK sama sekali. Untuk asesmen berbasis kompetensi BNSP, hal itu tidak bisa dipertanggungjawabkan.

## 2. Kondisi Kode Saat Ini (hasil audit)

| Bagian | Kondisi |
|---|---|
| `post_test_questions` | Kolom: `post_test_id`, `question_text`, `order`, `point`. **Tidak ada kaitan ke UK.** |
| UK di struktur kursus | Sudah ada sebagai `course_modules` (judul "UK 1", "UK 2", ...). Relasinya `course_id`, `title`, `order`. |
| `PostTest::effectiveBankCount()` | Otomatis `min(pool-1, ceil(pool×0,7))` bila `allow_retry` dan pool ≥ 3 |
| `PostTest::generateQuestionsForAttempt()` | `$allQuestions->random($count)` dari seluruh bank, lalu snapshot ke `post_test_attempt_questions` |
| Penilaian | Dari snapshot (`getLockedQuestionsForAttempt`). **Ini bagus dan harus dipertahankan.** |
| `PostTestManager::processBulkImport()` | Impor teks (soal + opsi A–D, jawaban ditandai `*`/`[benar]`). Tidak ada pilihan UK. |

## 3. Desain

### 3.1 Database

**a. Kolom UK pada soal**
```php
Schema::table('post_test_questions', function (Blueprint $t) {
    $t->foreignId('course_module_id')->nullable()
      ->after('post_test_id')
      ->constrained('course_modules')->nullOnDelete();
    $t->index(['post_test_id', 'course_module_id'], 'ptq_test_module_idx');
});
```
- Kolom dibuat `nullable` agar soal lama tetap jalan. Soal tanpa UK masuk grup **"Belum dipetakan"** (lihat 3.4).
- Pakai `nullOnDelete`: jika modul dihapus, soalnya tidak ikut terhapus. Soal itu kembali ke grup "Belum dipetakan".

**b. Kuota per UK (opsional, untuk kisi-kisi asesor)**
```php
Schema::create('post_test_module_quotas', function (Blueprint $t) {
    $t->id();
    $t->foreignId('post_test_id')->constrained()->cascadeOnDelete();
    $t->foreignId('course_module_id')->constrained('course_modules')->cascadeOnDelete();
    $t->unsignedInteger('questions_count');
    $t->timestamps();
    $t->unique(['post_test_id', 'course_module_id'], 'ptmq_test_module_uniq');
});
```
UK tanpa baris kuota memakai **kuota otomatis** (3.2).

### 3.2 Aturan Kuota per UK

Untuk tiap UK dengan pool `n` soal:

| Kondisi | Kuota |
|---|---|
| Ada kuota manual `k` dan `1 ≤ k ≤ n` | `k` |
| `allow_retry` aktif dan `n ≥ 2` | `max(1, min(n-1, ceil(n × 0,7)))` |
| Selain itu (`n = 1`, atau tidak ada ulang) | `n` (semua soal) |

- Kuota `n-1` menjamin percobaan 1 dan 2 tidak identik.
- **Setiap UK minimal 1 soal per percobaan.** Ini aturan inti dan tidak boleh dilanggar oleh kode.
- `random_questions_count` (total) yang lama **tidak dipakai lagi** begitu Post-Test punya soal ber-UK. Kolom itu dipertahankan hanya untuk Post-Test lama yang belum dipetakan.
  - **Diperbarui oleh L-11 (23 Des 2026):** ketentuan di atas tidak berlaku lagi. Bila kolom itu terisi dan ada soal aktif yang dipetakan ke UK, angkanya adalah jumlah TOTAL soal per percobaan dan dibagi rata ke semua UK (soal belum dipetakan ikut semua dan dihitung di dalam angka itu; kuota manual per UK diabaikan tetapi tidak dihapus). Bila kolom kosong, tabel kuota di atas tetap berlaku. Rinciannya: `docs/paket-e/L11-JUMLAH-TOTAL-POST-TEST-BAGI-RATA.md`.

### 3.3 Pembuatan Soal per Percobaan

Ganti isi `PostTest::generateQuestionsForAttempt()`:

```php
$groups = $this->questions()->with('options')->get()
    ->groupBy(fn ($q) => $q->course_module_id ?? 0);   // 0 = belum dipetakan

$selected = collect();
foreach ($groups as $moduleId => $pool) {
    $quota = $this->quotaForModule($moduleId, $pool->count());
    $selected = $selected->merge(
        $quota < $pool->count() ? $pool->random($quota) : $pool
    );
}

$selected = $this->shuffle_questions
    ? $selected->shuffle()
    : $selected->sortBy(fn ($q) => [$this->moduleOrder($q), $q->order]);

// snapshot ke post_test_attempt_questions — TIDAK BERUBAH
```

**Wajib dipertahankan dari perbaikan C2/C3:**
- Pemilihan soal **hanya di server**, di dalam transaksi `startAttempt` yang sudah ada.
- Penilaian dan cek "semua terjawab" **tetap dari snapshot**.
- **Jangan** tambah method Livewire `public` yang menerima ID soal, ID modul, atau kuota dari peserta.

### 3.4 Panel Admin (`PostTestManager`)

**Unggah massal per UK**
- Modal impor massal mendapat dropdown **"Unit Kompetensi"**. Wajib diisi bila kursus punya modul. Isinya hanya modul dari kursus Post-Test tersebut.
- Semua soal dalam satu tempelan masuk ke UK yang dipilih.
- Validasi server: `course_module_id` **harus milik `$this->course`**. Ini mencegah soal dipasang ke modul kursus lain, sejalan dengan perbaikan H1/IDOR.

**Form satu soal:** field UK, aturan dan validasi sama dengan unggah massal.

**Daftar soal dikelompokkan per UK.** Setiap kelompok menampilkan:
- **jumlah soal** (pool)
- **kuota per percobaan**, otomatis atau manual (bisa diubah di sini)
- indikator:
  - 🔴 **0 soal:** UK tidak teruji
  - 🟠 **1 soal:** tidak ada variasi antarpercobaan
  - 🟢 **≥ 2 soal**

**Pemetaan soal lama:** pilih beberapa soal, lalu pilih "Pindahkan ke UK ...". Ini untuk soal yang sudah ada sebelum fitur ini.

**Peringatan sebelum publikasi** bila:
- ada UK berstatus 🔴, atau
- masih ada soal "Belum dipetakan" padahal kursus punya modul.

Peringatan ini tidak memblokir publikasi, hanya memberi tahu.

### 3.5 Hasil & Laporan

- **Skor per UK** dihitung dari snapshot + jawaban, tanpa kolom baru. Tampilkan di halaman hasil admin/instruktur: `UK 1: 8/10 (80%)`, dst.
  - Gunanya: bukti untuk asesor/LSP dan bahan umpan balik peserta.
  - Halaman peserta: cukup tampilkan skor per UK **setelah ujian selesai**, tanpa kunci jawaban, sesuai kebijakan `hide_until_pass`.
- **Opsi lanjutan (perlu konfirmasi LSP):** syarat lulus minimal X% di **setiap** UK, selain skor total. **Jangan dibuat sebelum ada keputusan.**

## 4. Uji Wajib (Feature Test)

1. Pool 3 UK × 10 soal, `allow_retry` → setiap percobaan memuat ≥ 1 soal dari **setiap** UK; total = 7+7+7 = 21.
2. UK dengan 1 soal → soal itu selalu muncul.
3. Kuota manual 5 untuk UK 2 → tepat 5 soal UK 2.
4. Dua percobaan peserta yang sama: himpunan soal berbeda (di UK dengan pool ≥ 2), dari 50 kali percobaan.
5. Soal lama tanpa UK (`course_module_id = null`) → tetap tampil dan bisa dinilai (grup 0).
6. Penilaian memakai snapshot; mengubah UK/kuota **setelah** percobaan dimulai tidak mengubah soal percobaan itu.
7. Impor massal dengan `course_module_id` milik kursus lain → ditolak.
8. Seluruh suite keamanan C1–C4 (160 test) tetap lulus.

## 5. Langkah Sementara Sampai Fitur Ini Live

**Masalahnya:** di kode Gelombang 1 sekarang, bank otomatis 70% langsung aktif untuk semua Post-Test yang boleh diulang. Ini berlaku sejak migrasi dijalankan, dan cakupan UK belum terjamin.

**Mematikan "boleh ulang" bukan solusi.** Peserta jadi hanya punya 1 kesempatan, bertentangan dengan kebijakan 2 percobaan.

**Rekomendasi (1 perubahan kecil, aman masuk Gelombang 1):** matikan cabang otomatis di `effectiveBankCount()`. Bank hanya aktif bila admin mengisi `random_questions_count` secara manual.

```php
public function effectiveBankCount(): ?int
{
    $pool = $this->questions()->count();
    $configured = (int) $this->random_questions_count;
    return ($configured > 0 && $configured < $pool) ? $configured : null;
}
```

**Akibatnya:**
- Tiap percobaan memuat **semua soal**, sehingga semua UK pasti tercakup. Urutan soal dan opsi tetap diacak.
- Pembatas kecurangan tetap ada: maksimal 2 percobaan + kunci jawaban disembunyikan sampai lulus.
- Test bank otomatis di `tests/Feature/Security/BnspAttemptPolicyTest.php` perlu disesuaikan.

## 6. Urutan Rilis

| Tahap | Isi |
|---|---|
| Gelombang 1 (keamanan) | C1–C4 + perubahan sementara §5 + C4-R1 bila docroot = folder proyek |
| Rilis fitur (setelah Gelombang 1 stabil) | §3 + §4. Lalu tim akademik memetakan soal lama ke UK lewat panel admin sebelum Post-Test batch berikutnya dibuka. |
| Gelombang 2–4 | Sesuai rencana (H1–H8) |

Fitur ini **tidak menahan** Gelombang 1.

## 7. Arsip soal (L-10)

**Status:** keputusan Owner, 23 Des 2026; dikerjakan di L-10 (`docs/paket-e/L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md`). Bagian 1 sampai 6 di atas tetap berlaku; bagian ini hanya menambah aturan untuk **soal arsip**.

**Latar.** Soal yang sudah dikerjakan peserta dikunci dan tidak bisa dihapus (bukti asesmen). "Lepas pemetaan" bukan jalan keluar: soal yang belum dipetakan (`course_module_id` NULL) **selalu ikut di setiap percobaan** (bagian 3.2 dan 3.4). Arsip adalah cara berhenti memakai soal tanpa menghapusnya.

**Skema.** `post_test_questions.archived_at` (timestamp, NULL = aktif) dan `archived_by` (id staf, FK `users` `ON DELETE SET NULL`). Aditif; soal lama otomatis aktif.

**Aturan.**

1. **Soal arsip tidak pernah masuk pool.** `PostTest::questions()` hanya mengembalikan soal **aktif**; `PostTest::allQuestions()` mengembalikan semuanya (daftar admin dan riwayat). Pengundian, jumlah soal per UK (pool), kuota otomatis dan manual, `usesModuleBank()`, `effectiveBankCount()`, `questionsPerAttempt()`, total poin, dan peringatan "belum dipetakan" memakai soal aktif saja. Rumus kuota (bagian 3.2) tidak berubah; yang berubah hanya `n`, yaitu jumlah soal **aktif** di UK itu. UK yang semua soalnya arsip tidak masuk rencana (tidak diuji), sama seperti UK tanpa soal, dan peringatan "UK belum punya soal" muncul.
2. **Soal arsip yang modulnya dihapus** menjadi `course_module_id` NULL (`nullOnDelete`) tetapi **bukan** "belum dipetakan": ia tetap arsip dan tidak diundi. Memulihkannya di kursus yang punya UK wajib memilih UK tujuan. Pada pemulihan massal, soal yang UK-nya masih ada tetap dipulihkan dan hanya soal tanpa UK yang ditolak (tetap terpilih). Soal yang dipulihkan ditaruh di nomor urut paling akhir.
3. **Riwayat utuh.** Nilai, ulasan, dan skor per UK percobaan lama dibaca dari snapshot (bagian 3.5) dan tidak berubah. Percobaan lama tanpa snapshot memakai seluruh soal termasuk arsip, **hanya bila** percobaan itu punya riwayat (selesai atau ada jawaban); percobaan baru yang undiannya kosong tidak membuka soal arsip. Percobaan yang sedang berjalan tetap memakai snapshot-nya dan dinilai utuh.
4. **Percobaan baru tidak dimulai** bila ada soal arsip tetapi tidak ada satu pun soal aktif ("Post-Test ini belum memiliki soal aktif").
5. **Hapus modul** (`CourseCurriculum::deleteModule`): hanya soal **aktif** yang menghalangi. Modul yang semua soalnya arsip boleh dihapus; soal arsipnya tetap tersimpan untuk riwayat nilai. Aturan penolakan untuk soal aktif tidak berubah.
6. **Soal terkunci** (tercatat pada percobaan peserta yang selesai) bisa diarsipkan tetapi tetap tidak bisa dihapus; soal yang belum pernah dikerjakan (aktif maupun arsip) bisa dihapus. Pengecualian khusus soal **arsip**: selama ia masih ada di snapshot percobaan peserta yang **belum selesai**, penghapusan ditolak (baris snapshot ikut terhapus lewat cascade dan mengubah soal serta total poin ujian yang sedang berjalan); hapus setelah percobaan itu selesai. Aturan hapus soal aktif tidak berubah.
7. **Panel admin.** Arsipkan (per soal dan massal, `wire:confirm`), Pulihkan, dan filter Aktif/Arsip. Soal arsip ditandai, tidak bisa diubah, dipindah UK, atau diurut sebelum dipulihkan. Hanya admin atau instruktur pemilik kursus, dibaca ulang di server pada setiap aksi.
8. **Kuota manual** yang melebihi pool aktif dibuang saat soal diarsipkan (konsisten dengan hapus dan pindah soal); Pulihkan tidak mengembalikannya.

**Catatan penting untuk pemakai `questions()`.** Relasi itu kini berarti "soal aktif". Kode yang butuh semua soal harus memakai `allQuestions()` atau membaca snapshot percobaan, dan memilihnya secara sadar. Kontraknya dikunci `tests/Feature/ArsipSoalUndianTest.php`.

**Pre-Test** memakai pola kunci yang sama (`PreTestManager`) tetapi **belum diberi** Arsipkan/Pulihkan; perilakunya tidak berubah (dicatat di `docs/paket-e/L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md` bagian 9).

**Urutan rilis.** Kode boleh terpasang sebelum `php artisan migrate` (SOP cPanel); sampai migrasi dijalankan kode berperilaku seperti sebelum L-10 dan tombol arsip tidak tampil. Perlindungan "soal arsip tidak diundi" baru aktif sesudah `migrate`.

**Uji (tambahan bagian 4).** 9. Soal arsip tidak muncul pada 120 percobaan per UK dengan kuota; 10. pool dan kuota admin tidak menghitung arsip; 11. nilai dan ulasan percobaan lama identik sebelum dan sesudah arsip; 12. modul yang semua soalnya arsip bisa dihapus dan nilai lama utuh; 13. Pulihkan mengembalikan soal ke pengundian. Pemetaan ke tes ada di dokumen L-10 bagian 6.
