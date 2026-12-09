# Audit Final Gelombang 1 — Kesiapan Deploy

**Tanggal:** 3 Des 2026
**Yang diaudit:** branch developer `claude/gallant-ritchie-60jv3e` @ `cb2a0fe`

Sejak audit ulang C1 & C3, developer menambahkan dua commit:
- `b6398e1` — Bank Soal per Unit Kompetensi: pemetaan soal ke UK, kuota per UK, panel admin
- `cb2a0fe` — skor per UK (peserta + admin) dan tes tambahan

## Kesimpulan

**KODE SIAP DEPLOY.** Ada dua syarat operasional yang wajib dicek sebelum unggah:
1. **Document root domain.** Bila mengarah ke folder proyek, tambalan C4-R1 (AutoSSL) **belum** dipasang developer dan wajib ditambahkan dulu.
2. **Query peserta terdampak** kebijakan 2 percobaan.

| Item | Status |
|---|---|
| C1 upload tugas | Tertutup |
| C2 Post/Pre-Test | Tertutup |
| C3 kuis materi | Tertutup |
| C4 `.htaccess` | Tertutup. **C4-R1 masih terbuka** bila docroot = folder proyek |
| Kebijakan maksimal 2 percobaan | Sesuai keputusan Owner |
| Bank Soal per UK (spek `SPEK-BANK-SOAL-PER-UK.md`) | **Sesuai spek. Langkah sementara §5 juga sudah diterapkan.** |

## Hasil Uji

| Uji | Hasil |
|---|---|
| Seluruh test developer (MariaDB) | **202/202 lulus** (651 assertion) |
| Serangan auditor baru ke fitur per-UK | 6/6 aman (rincian di bawah) |
| Regresi serangan auditor C1–C3 | Konsisten dengan audit sebelumnya: semua serangan tertolak |
| Simulasi upgrade DB produksi (`main` → `cb2a0fe`) | 3 migrasi lancar; rollback 3 langkah lalu migrasi ulang juga lancar |

### Fitur per-UK — serangan dan uji auditor

- **Bank tidak rata** (pool UK 1/2/5/40 soal), 300 kali percobaan:
  - Setiap percobaan tepat 1+1+4+28 = 34 soal.
  - Setiap UK selalu terwakili.
  - Ke-48 soal pernah keluar, jadi pengacakannya sungguhan.
- **Campuran soal ber-UK dan belum dipetakan:** soal ber-UK diambil 70%; soal yang belum dipetakan selalu ikut semua.
- **Modul (UK) dihapus:** soalnya tidak hilang dan pindah ke "belum dipetakan"; kuota manualnya ikut terhapus.
- **Penggantian properti lewat browser** (`postTest` / `course` ke milik kursus lain): ditolak (`#[Locked]`).
- **Instruktur A mencoba kursus B:**
  - Halaman manajer Post-Test → 403. Siswa → 403.
  - Edit, hapus, atau ubah urutan soal B → tidak berubah.
  - Kuota UK B → ditolak.
  - Impor massal ke UK B → ditolak.
- **Skor per UK di tengah ujian:** tidak tampil. Properti `submitted` tidak bisa dipalsukan. Skor hanya muncul setelah attempt selesai, tanpa kunci jawaban.

### Simulasi data produksi

Kondisi awal: Post-Test 150 soal, Post-Test manual 20 soal, Pre-Test 10 soal. Peserta: satu gagal 2×, satu gagal 1×, satu sedang mengerjakan.

| Kondisi | Hasil |
|---|---|
| Post-Test lama, belum dipetakan ke UK | **150 soal penuh per percobaan** (semua UK pasti tercakup, langkah sementara §5) |
| Post-Test dengan bank manual 20 | Tetap 20 (setelan admin dihormati) |
| Peserta sudah gagal 2× | Tidak bisa ujian lagi (sisa 0) |
| Peserta gagal 1× | Sisa 1 percobaan |
| Peserta yang sedang mengerjakan saat deploy | Soal di percobaannya tidak berubah |
| Setelah 150 soal dipetakan ke 3 UK (50/50/50) | 35+35+35 = 105 soal per percobaan, setiap UK terwakili |

## Temuan Baru

**Low — tampilan:** dua kelas CSS baru (`md:w-80`, `text-[10px]`) tidak ada di file CSS hasil build (`public/build`).
- Dampaknya hanya kosmetik: dropdown UK sedikit lebih lebar di desktop, badge skor per UK sedikit lebih besar.
- Fungsi tidak terganggu.
- Perbaikannya: developer menjalankan `npm run build` lalu commit `public/build`. **Tidak menahan deploy.**

**Catatan positif:** `PostTestManager` kini menolak instruktur yang bukan pemilik kursus. Ini menutup sebagian H1 untuk halaman Post-Test. H1 di halaman lain tetap dijadwalkan di Gelombang 3.

## Sisa yang Sudah Diketahui (tidak berubah)

- **C4-R1:** tambahkan 1 baris AutoSSL di `.htaccess` root bila docroot = folder proyek. Lihat `AUDIT-VERIFIKASI-C4.md`.
- **`public/error_log` masih ikut di repository.** Jangan timpa file `error_log` server saat unggah.
- **Jangan unggah `tests/` dan `phpunit.xml` ke server.** `APP_KEY` produksi harus berbeda dari `APP_KEY` di `phpunit.xml`.
- **File yatim di `storage/app/public/submissions/`:** bersihkan manual setelah perintah `submissions:secure-legacy` dijalankan.

## Langkah Deploy (cPanel, tanpa SSH)

1. **Cek cPanel → Domains → document root.** Jika mengarah ke folder proyek, pastikan baris C4-R1 sudah ada di `.htaccess` root.
2. **Jalankan query peserta terdampak** (di `AUDIT-ULANG-C1-C3.md`). Putuskan tindak lanjutnya, lalu kirim pemberitahuan ke peserta.
3. **Backup database dan folder aplikasi.**
4. **Unggah kode `cb2a0fe`**, tanpa `tests/`, `phpunit.xml`, `.env`, dan `public/error_log`.
5. **Cron sekali jalan — migrasi.** Sekarang **3 migrasi**:
   ```
   /opt/alt/php82/usr/bin/php /home/trij1168/public_html/lms.trilogikaedutama.id/artisan migrate --force >> /home/trij1168/public_html/lms.trilogikaedutama.id/storage/logs/deploy.log 2>&1
   ```
6. **Cron sekali jalan — `submissions:secure-legacy`.** Jalankan `--dry-run` dulu, baca `deploy.log`; bila bersih, jalankan tanpa `--dry-run`.
7. **Hapus cron sekali-jalan**, lalu lakukan uji pasca-deploy: daftar URL C4, Run AutoSSL, satu kali uji Post-Test.
8. **Pemetaan soal ke UK (tim akademik).** Lakukan sebelum batch Post-Test berikutnya dibuka:
   - Buka **Admin → Kursus → Post-Test**.
   - Pilih soal → **Pindahkan ke UK**.
   - Pastikan tidak ada UK berstatus kosong.

   Selama soal belum dipetakan, peserta mendapat semua soal. Ini aman, hanya belum bervariasi antarpercobaan.

---

## Pembaruan: Audit Commit Susulan (`4ccb1d5` → `224ddad`)

Setelah `cb2a0fe`, developer menambah 4 commit:
- `4ccb1d5` — tindak lanjut review per-UK + perbaikan tampilan kurikulum
- `a0d9cb3` — tolak hapus soal yang sudah punya percobaan selesai
- `e8996f6` — kunci opsi soal yang sudah dikerjakan
- `224ddad` — kunci poin soal yang sudah dikerjakan

**Hasil uji**
- **Suite lengkap 235/235 lulus**, termasuk 6 uji serangan per-UK dari auditor.
- Simulasi upgrade produksi: migrasi ke-4 (`freeze_module_and_point_in_attempt_snapshot`) berjalan lancar.

**Perbaikan yang baik**
- **Kunci jawaban Post-Test tersembunyi sampai lulus.** Peserta yang gagal hanya melihat skor per UK.
- **Halaman nilai kursus (`CourseGradeViewer`) kini menolak instruktur kursus lain.** Hitung ulang nilai hanya untuk peserta terdaftar. Ini menutup sebagian H1.
- **Soal, opsi, dan poin yang sudah dikerjakan peserta tidak bisa dihapus atau diubah.** Bukti asesmen BNSP terlindungi.
- **Modul (UK) yang masih dipakai bank soal tidak bisa dihapus.**
- **UK dan poin dibekukan di snapshot tiap percobaan**, sehingga skor per UK tidak berubah surut.
- **Percobaan ke-2 memprioritaskan soal yang belum pernah muncul.**

### G1-R1 · Medium — Bank otomatis 70% aktif lagi untuk Post-Test yang belum dipetakan ke UK

`4ccb1d5` mengembalikan cabang otomatis di `PostTest::effectiveBankCount()` (lewat `retryDrawsDiffer()`). Ini membatalkan langkah sementara §5 di `SPEK-BANK-SOAL-PER-UK.md`, yang sudah diterapkan di `b6398e1`.

**Dampak.** Saat deploy, seluruh Post-Test lama belum dipetakan ke UK. Akibatnya:
- Peserta langsung mendapat ±70% soal acak dari seluruh bank, tanpa jaminan setiap UK terwakili.
- Ini bertentangan dengan keputusan Owner: acak **per UK**.

**Bukti simulasi:**
- Bank 150 soal (kursus 3 UK, belum dipetakan) → 105 soal per percobaan.
- Bank 30 soal dengan satu UK berisi 3 soal → dalam 1.000 percobaan, **UK itu tidak muncul sama sekali 23 kali (2,3%)**.

**Perbaikan yang disarankan (kecil).** Bank otomatis tanpa pemetaan hanya untuk kursus yang **tidak punya modul/UK**:

```php
if ($this->retryDrawsDiffer() && $pool >= self::MIN_POOL_FOR_BANK
    && !CourseModule::where('course_id', $this->course_id)->exists()) {
    return min($pool - 1, (int) ceil($pool * 0.7));
}
```

Setelah diperbaiki:
- Kursus ber-UK yang belum dipetakan → semua soal tampil, semua UK tercakup.
- Kursus yang sudah dipetakan → acak per UK.
- `BnspAttemptPolicyTest` perlu disesuaikan.

**Alternatif tanpa perubahan kode:** jangan buka Post-Test untuk peserta sampai soalnya selesai dipetakan ke UK (langkah 19 checklist).

### Perubahan langkah deploy

- Migrasi kini **4 file**. Yang baru: `2026_12_05_100000_freeze_module_and_point_in_attempt_snapshot`.
- Versi yang dirilis: commit terbaru setelah G1-R1 diperbaiki (saat audit: `224ddad`).
