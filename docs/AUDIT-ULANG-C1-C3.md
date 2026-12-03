# Audit Ulang C1 & C3 — Versi `c347142`

Yang diaudit: branch `claude/gallant-ritchie-60jv3e` sampai commit `c347142`. Isinya:
- tindak lanjut C1 (`660917f`, `b1acdc4`)
- tambalan C3-R1 (`c347142`)
- kebijakan Post-Test BNSP (`3df46f3`)

**Metode**
- **Simulasi upgrade produksi:** database dibuat dari `main` (kondisi produksi) dan diisi data lama. Data lama mencakup tugas di disk publik termasuk file `.php`, kuis bersetelan `show`, dan siswa yang sudah gagal Post-Test 2×. Setelah itu kode di-upgrade ke `c347142` lalu `migrate` dijalankan.
- **Test suite developer:** seluruh suite keamanan dijalankan.
- **Serangan independen auditor:** uji C1 dan C3, plus deteksi MIME asli.

## Status

| Item | Status |
|---|---|
| **C1** upload tugas akhir | **TERTUTUP — siap Gelombang 1** |
| **C3** kuis per materi | **TERTUTUP — siap Gelombang 1** (C3-R1 terbukti ditambal) |
| Migrasi baru (2 file) | Berjalan mulus di data simulasi produksi |
| Kebijakan BNSP baru | Benar secara teknis, tapi **butuh keputusan Owner sebelum deploy** (lihat bawah) |

## C1 — Hasil

| Uji | Hasil |
|---|---|
| Seluruh test keamanan developer (termasuk `SubmissionUploadSecurityTest`, `LegacySubmissionMigrationTest`) | Lulus (bagian dari 160/160) |
| `.php`, `.phtml`, `.htaccess`, `.html`, `.svg`, PHP disamarkan `.jpg`/`.pdf` (deteksi MIME asli) | Ditolak |
| Polyglot / file campuran | Disimpan `uuid.png/.jpg/.pdf` di disk privat, aman |
| Unduhan: siswa lain & instruktur kursus lain → 403; pemilik → `attachment` + `nosniff` + `private` | Sesuai |
| Enrollment `cancelled`, kursus dengan pengumpulan dinonaktifkan, tugas yang sudah dinilai | Ditolak |
| C1-R1 file sementara Livewire | `config/livewire.php` → disk `local` (privat) |
| C1-R3 `Options` di `.htaccess` storage | Dihapus |
| C1-R4 urutan hapus file lama | Hapus setelah DB sukses; file baru dibuang bila DB gagal |
| Penilaian tugas di panel admin | Dibatasi pada kursus yang dibuka, properti dikunci |

**Perintah `submissions:secure-legacy` (C1-R2):** diuji dengan 1 PDF lama, 1 `.php` berbahaya, dan 1 file yatim.
- `--dry-run` hanya melapor dan tidak mengubah apa pun.
- PDF lama dipindah ke disk privat, dan unduhannya tetap jalan.
- `.php` **dilaporkan, tidak dipindah atau dihapus**, untuk diperiksa manual. Exit code 1.
- Aman dijalankan berulang.

**Sisa (Low):**
1. **File yatim tidak ikut dipindah atau dilaporkan.** File di `storage/app/public/submissions/` yang tidak tercatat di database tetap di disk publik. Namanya acak, jadi risikonya rendah. Setelah perintah dijalankan, operator mengosongkan sisa folder `storage/app/public/submissions/` lewat File Manager, setelah memastikan isinya.
2. **H1 masih terbuka (dijadwalkan Gelombang 3).** Instruktur masih bisa membuka halaman penilaian tugas kursus milik instruktur lain lewat URL. Batasannya ada di tingkat route, bukan di C1.

## C3 — Hasil

| Uji | Hasil |
|---|---|
| Serangan C3-R1: `$wire.loadQuestions([1 soal])` lalu submit | **Ditolak** (`MethodNotFoundException`, method kini `protected`) |
| Penilaian & cek "semua soal terjawab" | Selalu dari soal terkunci di attempt (`question_order`), bukan dari state komponen |
| Loader di `PostTestPlayer`/`PreTestPlayer` | Ikut dijadikan `protected` |
| Kunci jawaban di payload saat mengerjakan | Tidak ada |
| Test kebijakan jawaban kuis (`QuizAnswerPolicyTest`) + regresi | Lulus |
| Migrasi kebijakan kuis pada data lama | 10/10 kuis syarat-lulus: `show` → `hide_until_pass`, acak soal aktif; default kolom ikut berubah |

---

## Keputusan Owner Sebelum Deploy (commit `3df46f3`)

Commit ini menyebut dirinya "keputusan Owner". Mohon dikonfirmasi, karena dampaknya langsung terasa oleh peserta begitu migrasi dijalankan.

**1. Post-Test maksimal 2 percobaan — berlaku untuk SEMUA Post-Test yang sudah ada.**
- Peserta yang **sudah gagal 2× atau lebih** langsung **tidak bisa ujian lagi** dan tidak bisa mendapat sertifikat. Di simulasi: siswa yang sudah gagal 2× → `boleh ulang = false`.
- Admin bisa mengubah batas per Post-Test (1–5). Tidak ada pengecualian per peserta.
- Jalankan query ini **sebelum deploy** untuk melihat siapa yang terdampak:
  ```sql
  SELECT p.title, u.name, u.email, COUNT(*) AS percobaan
  FROM post_test_attempts a
  JOIN post_tests p ON p.id = a.post_test_id
  JOIN users u ON u.id = a.user_id
  WHERE p.type = 'post_test' AND p.allow_retry = 1 AND a.completed_at IS NOT NULL
  GROUP BY a.user_id, a.post_test_id, p.title, u.name, u.email
  HAVING SUM(a.passed) = 0 AND COUNT(*) >= 2;
  ```
  Jika ada peserta aktif, putuskan dulu sebelum deploy: naikkan sementara batas Post-Test itu, atau komunikasikan kebijakan barunya ke peserta.

**2. Bank Soal otomatis ±70% untuk Post-Test yang boleh diulang.**
- Contoh di simulasi: bank 150 soal → tiap percobaan mendapat 105 soal acak.
- Pemilihan acak **tidak menjamin setiap Unit Kompetensi terwakili**.
- Konfirmasikan ke asesor/LSP apakah ujian harus mencakup semua UK. Jika ya, perlu fitur lanjutan "acak per UK"; sampai fitur itu ada, matikan opsi ulang pada Post-Test tersebut.

---

## Langkah Deploy Tambahan (cPanel, tanpa SSH)

Gelombang 1 kini membawa **2 migrasi database** dan **1 perintah pemindahan file**. Jalankan lewat **Cron Job sekali jalan** (hapus cron setelah berjalan). Path PHP & folder disesuaikan dengan server:

1. **Backup database dulu** (phpMyAdmin → Export).
2. Migrasi:
   ```
   /opt/alt/php82/usr/bin/php /home/trij1168/public_html/lms.trilogikaedutama.id/artisan migrate --force >> /home/trij1168/public_html/lms.trilogikaedutama.id/storage/logs/deploy.log 2>&1
   ```
3. Laporan file lama (tanpa mengubah apa pun):
   ```
   /opt/alt/php82/usr/bin/php /home/trij1168/public_html/lms.trilogikaedutama.id/artisan submissions:secure-legacy --dry-run >> /home/trij1168/public_html/lms.trilogikaedutama.id/storage/logs/deploy.log 2>&1
   ```
4. Baca `storage/logs/deploy.log`. Jika ada **FILE MENCURIGAKAN**, ikuti prosedur eskalasi di checklist. Jika bersih, ulangi langkah 3 **tanpa** `--dry-run`.
5. Hapus semua cron sekali-jalan tadi, lalu jalankan uji pasca-deploy.
