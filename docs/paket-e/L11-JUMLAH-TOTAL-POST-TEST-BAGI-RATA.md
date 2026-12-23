# L-11 (bagian 2.4): "Jumlah soal per percobaan" Post-Test berlaku juga saat soal dipetakan ke UK, dibagi rata

Instruksi: `docs/INSTRUKSI-DEV-L11-BANK-SOAL-PRE-TEST.md` (bagian 2.4, bagian 4 butir 8 sampai 16, bagian 5, bagian 7); berkas itu baru ada di cabang auditor dan belum ada di `main`, jadi tautannya baru berfungsi setelah PR dokumen auditor digabung. Basis: `main` `5c2bf71` (sudah memuat #50 sampai #62, termasuk L-9 dan L-10).
Bagian Pre-Test paket yang sama (2.1 sampai 2.3): `docs/paket-e/L11-BANK-SOAL-PRE-TEST.md`. Hal baru yang belum diputuskan: `docs/paket-e/USULAN-KEPUTUSAN-L11.md` (bagian B: L11-U9 sampai L11-U9). **Tanpa migrasi, tanpa kelas Tailwind baru (tidak perlu `npm run build`), kode uang/Enrollment/FMS tidak disentuh.**

## 1. Masalah dan keputusan

**Laporan pemilik (23 Des, dengan tangkapan layar):** admin mengisi "jumlah soal per percobaan" 40, tetapi karena soal sudah dipetakan ke UK, kolom itu diabaikan dan peserta menerima ±95 dari 124 soal.

Terukur di `main` `5c2bf71` sebelum perubahan (probe sekali pakai, 125 soal di 12 UK: 5 UK x 11 soal dan 7 UK x 10 soal, boleh diulang, jumlah diisi 40):

| Keadaan | Soal per percobaan (sebelum) |
|---|---|
| Jumlah = 40, tanpa soal belum dipetakan | **89** (kuota otomatis ±70% per UK: 8,8,8,8,8,7,7,7,7,7,7,7; kolom jumlah tidak dibaca) |
| Jumlah = 40, ditambah 5 soal belum dipetakan | **94** (cocok dengan laporan pemilik, ±95) |
| Jumlah dikosongkan | 94 (tidak berubah) |

**Keputusan pemilik (instruksi bagian 2.4 dan 7, **disetujui pemilik 23 Des 2026**):** jumlah yang diisi admin adalah **jumlah total soal yang diterima peserta**, dibagi **rata** ke semua UK. Contoh: 125 soal di 12 UK, diisi 40: 40 : 12 = 3 sisa 4, jadi 4 UK mendapat 4 soal dan 8 UK mendapat 3 soal. Keputusan turunan yang sudah disetujui (label dari instruksi bagian 6; **bukan** penomoran `USULAN-KEPUTUSAN-L11.md`):

* soal yang belum dipetakan tetap ikut semua dan **dihitung di dalam N** (instruksi U3);
* sisa pembagian diberikan ke UK dengan **bank terbesar lebih dulu**, lalu urutan modul di kursus (instruksi U4);
* **kuota manual per UK diabaikan** selama N terisi dan tidak dihapus (instruksi U5);
* Post-Test yang **sudah** mengisi kolom jumlah dan memakai pemetaan UK **berubah jumlah soalnya** begitu rilis, contoh 95 menjadi 40 (instruksi U6; bagian 7 di bawah).

## 2. Aturan (`PostTest::moduleQuotaPlan()`)

| Keadaan | Hasil |
|---|---|
| `random_questions_count` (N) **terisi** dan ada soal **aktif** yang dipetakan ke UK | Mode **total dibagi rata** (bagian 3). Tiap baris rencana diberi `'mode' => 'total'` dan `'manual' => false`. |
| N **kosong** (null atau 0) | Perilaku lama **persis**: kuota manual per UK, atau otomatis ±70%, ditambah semua soal belum dipetakan. Baris tetap empat kunci (`module_id`, `pool`, `quota`, `manual`), **tanpa** kunci `mode`. |
| **Tanpa pemetaan UK** sama sekali | Perilaku lama persis (`effectiveBankCount()`); `moduleQuotaPlan()` hanya berisi baris "belum dipetakan" berempat kunci. |

Catatan di `docs/SPEK-BANK-SOAL-PER-UK.md` bagian 3.2 ("`random_questions_count` yang lama tidak dipakai lagi") diberi keterangan pembaruan yang menunjuk ke dokumen ini.

`moduleQuotaPlan()` dipakai bersama oleh pengundian (`pickQuestionsPerModule()`), `questionsPerAttempt()` (layar peserta dan sidebar), dan tampilan admin, jadi **angka di layar admin selalu sama dengan jumlah soal di snapshot peserta**. Yang **tidak** diubah: `effectiveBankCount()`, `retryDrawsDiffer()`, `generateQuestionsForAttempt()`, `pickQuestionsPerModule()` (pengundian dan prioritas soal yang belum pernah muncul), snapshot, penilaian, skor per UK, logika arsip L-10, `PostTestPlayer`, `saveQuota()`.

## 3. Algoritma pembagian

Dihitung oleh `PostTest::splitTotalAcrossModules($pools, $total)` (murni, tanpa acak, tanpa basis data), dipanggil dari `moduleQuotaPlan()`:

1. `k` = jumlah soal aktif yang belum dipetakan (kelompok 0). Mereka ikut semua dan dihitung di dalam N.
2. `U` = jumlah UK yang punya **≥ 1 soal aktif** (UK kosong, atau yang semua soalnya arsip, tidak dihitung dan tidak mendapat baris). Urutan UK = urutan modul di kursus (`order`, lalu `id`), lalu modul lain.
3. `R = max(N − k, U)`. Batas bawah `U` menjamin tiap UK minimal 1 soal.
4. **Pengisian air:** selama ada UK terbuka, `dasar = floor(sisa / jumlah UK terbuka)`. UK yang soalnya `≤ dasar` **dipenuhi** (kuota = semua soalnya), `sisa` berkurang sebesar soalnya, dan UK itu keluar dari yang terbuka. Ulangi sampai tidak ada UK yang terpenuhi lagi.
5. UK yang tersisa masing-masing mendapat `dasar`, dan **`sisa mod jumlah UK terbuka` diberikan +1 ke UK dengan bank terbesar lebih dulu**; bila sama besar, UK yang lebih awal di kursus. UK terbuka selalu punya soal lebih banyak dari `dasar`, jadi +1 selalu muat.
6. `N` di atas seluruh soal aktif: semua UK terpenuhi (ambil semua). `N` di bawah `U + k`: 1 soal per UK (bagian 5).

Sifat yang dikunci tes: total tepat N untuk setiap N sah (`U + k` sampai bank aktif), tak ada UK dengan 0 soal, tak ada UK melebihi banknya, UK yang belum penuh tidak pernah kalah lebih dari 1 soal dari UK mana pun (pembagian rata), dan hasilnya sama di tiap panggilan.

Contoh (semua dihitung oleh kode dan dikunci tes):

| Contoh | Bank per UK (urutan kursus) | N | Hasil per UK | Total |
|---|---|---|---|---|
| Laporan pemilik | 11, 11, 11, 11, 11, 10, 10, 10, 10, 10, 10, 10 (125) | 40 | 4, 4, 4, 4, 3, 3, 3, 3, 3, 3, 3, 3 (4 UK x 4, 8 UK x 3) | 40 |
| Sisa ke bank terbesar | 9, 12, 9, 12, 10, 9, 9, 9, 9, 9, 9, 9 | 40 | 4, 4, 3, 4, 4, 3, 3, 3, 3, 3, 3, 3 (UK2 dan UK4 berbank 12, UK5 berbank 10, lalu UK1 berbank 9 yang paling awal) | 40 |
| UK berbank kecil | 10, 10, 10, **2**, 10, 10, 10, 10, 10, 10, 10, 10 | 40 | 4, 4, 4, **2**, 4, 4, 3, 3, 3, 3, 3, 3 (UK4 penuh di 2; sisa 38 : 11 = 3 sisa 5) | 40 |
| Belum dipetakan | 12 UK x 10 + **5** belum dipetakan | 40 | 11 UK x 3, 1 UK (UK12) x 2, ditambah 5 belum dipetakan (35 : 12 = 2 sisa 11) | 40 |
| Batas bank | 2, 10, 10 | 10 | 2, 4, 4 | 10 |
| Bank kecil bersama | 1, 4, 4 | 9 | 1, 4, 4 | 9 |

**Mengapa "pengisian air" dan bukan putaran bertahap yang naif.** Cara naif (bagi rata, potong yang melebihi bank, bagikan ulang kelebihannya sambil memberi +1 per putaran) pada bank 2, 10, 10 dan N = 10 menghasilkan 2, 5, 3: dua UK berbank sama besar berbeda 2 soal padahal 2, 4, 4 mungkin. Pengisian air memberi pembagian rata yang sesungguhnya dengan batas bank. Pada contoh tanpa UK berbank kecil (125 soal di 12 UK; 5 belum dipetakan) hasilnya sama dengan cara naif; bedanya hanya muncul bila ada UK yang penuh di bank kecilnya, saat cara naif bisa memberi +1 ke UK yang sama dua kali (usulan L11-U9).

Kuota manual per UK (`post_test_module_quotas`) **tidak dibaca dan tidak dihapus** dalam mode total. Bila N dikosongkan, kuota manual yang tersimpan berlaku lagi dan rencana kembali sama persis dengan sebelum N diisi (dikunci tes). Catatan: kode lama yang membuang kuota manual yang melebihi bank UK (saat soal dipindah atau diarsipkan, `pruneStaleQuotas()`, usulan K11 L-10) tetap berjalan seperti sebelumnya; hanya kuota yang memang sudah tidak valid yang terbuang.

## 4. Validasi (`PostTestManager::savePostTest()`)

Berlaku **hanya bila ada soal aktif yang dipetakan ke UK** dan N diisi. Bank dibaca dari basis data pada saat menyimpan (`PostTest::bankBreakdown()`, satu kueri, soal arsip tidak dihitung), bukan dari properti publik yang bisa dipalsukan.

| Syarat | Pesan |
|---|---|
| `N < k + U` | `Minimal {X}: {U} UK masing-masing 1 soal, ditambah {k} soal yang belum dipetakan.` (X = `U + k`) |
| `N > M` (M = soal aktif di bank) | `Tidak boleh lebih dari jumlah soal di bank ({M}).` |
| `N = M` | Boleh (artinya semua soal). Bila boleh mengulang, **peringatan** "tidak ada variasi" di blok Bank Soal, bukan penolakan. |

Aturan lama "harus lebih kecil dari jumlah soal di bank agar tiap percobaan mendapat soal berbeda (bila boleh mengulang)" tetap berlaku untuk mode **tanpa UK**, tanpa perubahan. Penolakan tidak menyimpan apa pun (judul dan pengaturan lain ikut tidak tersimpan, seperti penolakan lama).

## 5. Ketahanan bila bank berubah sesudah N disimpan

Soal bisa diarsipkan, dihapus, atau dipindah sesudah N disimpan sehingga N tidak lagi memenuhi batas. **Peserta yang menekan Mulai tidak pernah gagal:**

| Keadaan | Yang diterima peserta | Yang dilihat admin |
|---|---|---|
| N di bawah `U + k` (mis. 7 soal dilepas dari UK sehingga `k` naik) | 1 soal per UK ditambah semua belum dipetakan (`U + k`) | kotak kuning "Jumlah tersimpan (N) kurang dari minimum X: ..., Peserta tetap mendapat X soal." |
| N di atas bank aktif (mis. banyak soal diarsipkan) | semua soal aktif | kotak kuning "Jumlah tersimpan (N) lebih besar dari jumlah soal di bank (M) ... Peserta mendapat semua M soal." |
| Tiap UK mengambil semua soalnya dan boleh mengulang | semua soal tiap kali | kotak kuning "Tiap UK mengambil semua soalnya, sehingga percobaan berikutnya berisi soal yang sama (tidak ada variasi)." |
| Semua soal diarsipkan | percobaan tidak dibuat (aturan L-10, tidak berubah) | peringatan L-10 yang sudah ada |

Ketiga kotak kuning memakai kelas Tailwind yang sudah ada di bundel (L11-U10).

## 6. Tampilan admin (`post-test-manager.blade.php`)

* Judul kolom: **"Jumlah soal per percobaan (total)"**. Tulisan "tidak dipakai" dihapus dari seluruh halaman, termasuk teks konfirmasi tombol "Pindahkan ke UK" (sebelumnya berbunyi bahwa jumlah soal acak manual tidak dipakai lagi; kalimat itu menjadi salah). Teks baru: "...jumlah soal per percobaan di Pengaturan (bila diisi) menjadi jumlah total yang dibagi rata ke semua UK, dan soal yang belum dipetakan akan selalu ikut semua." Awal kalimatnya tetap, dan tes lama yang membacanya tidak berubah.
* **Status hijau (mode total):** `Tiap percobaan mendapat {N} dari {M} soal, dibagi rata ke {U} UK ({a} UK × {x} soal, {b} UK × {x+1} soal), ditambah {k} soal belum dipetakan.` Semua angka dari `moduleQuotaPlan()` yang sama dengan pengundian (`PostTest::totalQuotaSummary()`). Sebaran ditulis menaik menurut soal per UK; bila ada UK berbank kecil bisa memuat lebih dari dua nilai (mis. `1 UK × 2 soal, 6 UK × 3 soal, 5 UK × 4 soal`), dan satu nilai bila semua UK sama (`3 UK × 3 soal`). Bagian ", ditambah k soal belum dipetakan" hanya muncul bila k > 0. Angka ditulis polos, tanpa huruf tebal (L11-U12).
* **Daftar Soal (mode total):** kotak kuota per UK dan tombol **Atur** dinonaktifkan (atribut `disabled`, tanpa `wire:model`/`wire:click`), dengan teks **"diatur dari jumlah total"**; label "Per percobaan: X **(bagi rata)**" tetap tampil (bukan lagi "manual"/"otomatis"). Peringatan "soal belum dipetakan" menambah "dan dihitung di dalam jumlah total".
* **N kosong:** tampilan lama tetap (kuota manual/otomatis, kotak kuota aktif), dengan kalimat penutup hijau baru **"Isi jumlah total di atas untuk membagi rata ke semua UK."** Kalimat lama "soal yang belum dipetakan selalu ikut semua pada tiap percobaan" tetap ada sebagai kalimat sendiri sebelum kalimat penutup.
* Server tidak memblokir `saveQuota()` pada mode total (di luar daftar yang boleh diubah paket ini); kuota manual yang dikirim paksa tetap tidak dipakai dan baru berlaku bila N dikosongkan (L11-U11).

## 7. Dampak pada Post-Test yang sudah ada (WAJIB dibaca sebelum rilis)

Setiap Post-Test yang **sudah** punya `random_questions_count` terisi **dan** soal aktif terpetakan ke UK akan **langsung berubah** jumlah soalnya saat kode ini dirilis, tanpa tindakan admin. Contoh kursus di laporan pemilik: dari 95 menjadi 40. Rinciannya:

* **Jumlah berubah** dari kuota otomatis/manual per UK (+ semua belum dipetakan) menjadi N. Bisa naik atau turun.
* **N di bawah `U + k`** (mis. N = 10 dengan 12 UK): peserta mendapat `U + k` (mis. 12), bukan N. Admin melihat kotak kuning; menyimpan ulang dengan angka itu ditolak sampai dikoreksi.
* **N di atas bank aktif:** peserta mendapat semua soal; admin melihat kotak kuning.
* **Percobaan yang sudah dibuat tidak terpengaruh** (snapshot `post_test_attempt_questions`; dikunci tes: percobaan lama berisi 94 soal tetap 94 dan soal yang sama sesudah N diisi dan soal diarsipkan). Nilai, hasil per UK, dan riwayat tidak berubah.
* Post-Test dengan N kosong, atau tanpa soal terpetakan, **tidak berubah sama sekali**.
* Untuk kursus yang **tidak ingin berubah**: admin mengosongkan kolom "Jumlah soal per percobaan (total)" **sesudah** deploy (kuota manual/otomatis lama berlaku lagi persis). Mengosongkannya sebelum deploy sama amannya, karena sebelum rilis kolom itu memang diabaikan pada kursus yang punya pemetaan.

### Kueri baca untuk ops (jalankan SEBELUM deploy)

Hanya membaca (`SELECT`). Dari instruksi 2.4, **persis**; sintaksnya diuji di MariaDB 10.11 dan MySQL 8.0 (`PostTestJumlahTotalBagiRataTest`, yang juga memastikan teks di dokumen ini sama dengan kueri instruksi dan hanya mengembalikan Post-Test yang terpengaruh: soal arsip tidak dihitung; Post-Test tanpa soal terpetakan, tanpa N, Pre-Test, dan Post-Test yang soal terpetakannya hanya soal arsip tidak muncul).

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

Bila migrasi arsip soal L-10 belum berjalan di server (kolom `archived_at` belum ada), kueri ini gagal dengan "Unknown column"; hapus ` AND q.archived_at IS NULL` (belum ada soal arsip). Pemilik memeriksa daftarnya.

### Kueri tambahan (opsional)

Bukan bagian instruksi; membantu pemilik menilai dampak per kursus. Menambahkan jumlah UK yang punya soal, soal belum dipetakan, batas bawah, dan **perkiraan soal per percobaan sesudah rilis** (`LEAST(bank, GREATEST(N, batas bawah))`, yang sama dengan hasil kode untuk semua N, dikunci tes). Perkiraan sebelum rilis tidak disertakan (bergantung pada kuota manual, boleh-mengulang, dan bank tiap UK); lihat angka itu di halaman Post-Test sebelum deploy.

```sql
SELECT pt.id, pt.course_id, pt.random_questions_count,
       COUNT(q.id) AS bank_aktif,
       COUNT(DISTINCT q.course_module_id) AS uk_bersoal,
       SUM(q.course_module_id IS NULL) AS belum_dipetakan,
       COUNT(DISTINCT q.course_module_id) + SUM(q.course_module_id IS NULL) AS minimum_soal,
       LEAST(COUNT(q.id), GREATEST(pt.random_questions_count, COUNT(DISTINCT q.course_module_id) + SUM(q.course_module_id IS NULL))) AS setelah_rilis
FROM post_tests pt
JOIN post_test_questions q ON q.post_test_id = pt.id AND q.archived_at IS NULL
WHERE pt.type = 'post_test' AND pt.random_questions_count IS NOT NULL
GROUP BY pt.id, pt.course_id, pt.random_questions_count
HAVING uk_bersoal > 0;
```

## 8. Tes lama yang diperbarui

**Tidak ada.** Tidak ada tes lama yang mengunci perilaku "kolom jumlah diabaikan saat ada pemetaan UK": semua tes lama yang mengisi `random_questions_count` memakai soal yang belum dipetakan (`BankSoalPerUkTest`, `BnspAttemptPolicyTest`, `ClassroomPerformanceTest`, `ArsipSoalPenutupTest`, `PreTestBankSoalTest`), dan tes lama yang membandingkan baris `moduleQuotaPlan()` persis (`ArsipSoalUndianTest`) memakai N kosong. Seluruh tes Post-Test, Bank Soal, dan Arsip yang ada lulus **tanpa diubah**; `git diff --name-status origin/main...HEAD -- tests` hanya memuat `A`.

## 9. Tes baru (`tests/Feature/PostTestJumlahTotalBagiRataTest.php`)

| Butir instruksi bagian 4 | Tes |
|---|---|
| 9. 125 soal, 12 UK, N = 40: 4 UK x 4 dan 8 UK x 3, UK bank terbesar lebih dulu, snapshot tepat 40 | `test_125_soal_12_uk_n40_empat_uk_empat_soal_dan_delapan_uk_tiga_soal`, `test_sisa_pembagian_diberikan_ke_uk_berbank_terbesar_lalu_urutan_modul` |
| 10. UK berbank 2 soal: redistribusi, total tetap 40 | `test_uk_berbank_dua_soal_mendapat_dua_dan_kelebihannya_dibagikan_ulang_total_tetap_40`, `test_pembagian_air_lebih_adil_daripada_putaran_naif` |
| 11. 5 belum dipetakan + 35 dibagi 12 UK (11 x 3 + 1 x 2) | `test_soal_belum_dipetakan_ikut_semua_dan_dihitung_di_dalam_n` |
| 12. Validasi: N = 10 dengan 12 UK ditolak; N > bank aktif ditolak | `test_validasi_minimal_satu_soal_per_uk_ditambah_soal_belum_dipetakan`, `test_validasi_minimal_menghitung_soal_belum_dipetakan`, `test_validasi_tidak_boleh_melebihi_jumlah_soal_aktif_di_bank`, `test_n_sama_dengan_bank_pada_mode_uk_hanya_diperingatkan_...`, `test_tanpa_pemetaan_uk_validasi_dan_rencana_lama_tidak_berubah` |
| 13. Kuota manual diabaikan, tidak terhapus, berlaku lagi | `test_kuota_manual_diabaikan_saat_n_terisi_tidak_terhapus_dan_berlaku_lagi_setelah_n_dikosongkan` |
| 14. N kosong = perilaku sebelum L-11 | `test_n_kosong_hasilnya_sama_persis_dengan_perilaku_sebelum_l11` (94 dan 130 diukur di `main` sebelum perubahan) |
| 15. Status hijau = snapshot; kotak kuota nonaktif | `test_status_hijau_menampilkan_angka_yang_sama_dengan_snapshot_dan_kotak_kuota_nonaktif`, `..._menyebut_soal_belum_dipetakan`, `..._satu_nilai_bila_semua_uk_mendapat_jumlah_sama`, `test_n_kosong_tampilan_lama_tetap_dengan_kalimat_penutup_baru`, `test_konfirmasi_pindah_uk_tidak_lagi_menyatakan_jumlah_tidak_dipakai` |
| 16. Arsip tidak dihitung di bank UK maupun M | `test_soal_arsip_tidak_dihitung_di_bank_uk_maupun_di_m_dan_pembagian_memakai_soal_aktif`, `test_uk_tanpa_soal_aktif_tidak_dihitung_dan_tidak_menerima_kuota` |
| Tambahan: determinisme, sifat pembagian, ketahanan, 100+ percobaan, snapshot lama, poin, prioritas soal baru, dampak | `test_rencana_deterministik_...`, `test_pembagian_selalu_tepat_n_adil_dan_tanpa_uk_kosong_...`, `test_n_di_luar_batas_diperlakukan_aman_oleh_pembagi`, `test_n_di_atas_bank_sesudah_soal_diarsipkan_...`, `test_n_di_bawah_minimum_sesudah_soal_dipindah_...`, `test_soal_dihapus_atau_dipindah_antar_uk_...`, `test_seratus_lebih_percobaan_selalu_tepat_n_...` (108 percobaan), `test_pengundian_memprioritaskan_soal_yang_belum_pernah_muncul_...`, `test_percobaan_lama_memakai_snapshot_...`, `test_poin_berbeda_antar_uk_skor_dihitung_dari_snapshot_...`, `test_pengaturan_baru_tidak_mengubah_post_test_lain`, `test_kueri_ops_...` (2 tes) |

32 tes baru dalam 1 berkas baru. Aman terhadap urutan kunci JSON MySQL 8 (tidak ada kolom JSON yang dibandingkan); waktu dibekukan dengan `Carbon::setTestNow` (`BuildsArsipSoalFixtures`) dan dikembalikan di `tearDown`; tidak ada permintaan HTTP. Uji mutasi (10 mutan terhadap `moduleQuotaPlan`, `splitTotalAcrossModules`, `bankBreakdown`, dan validasi, dijalankan di salinan repo di luar pohon kerja): ke-10 mutan terbunuh.

## 10. Verifikasi

Lihat laporan pelaksanaan untuk angka akhir (suite penuh MariaDB 10.11 dan MySQL 8.0). **SQLite: tidak dapat dijalankan, `unverified`**: migrasi proyek memakai `ALTER TABLE ... MODIFY COLUMN ... ENUM` (MySQL/MariaDB), sehingga seluruh suite gagal saat migrasi di `sqlite :memory:` (mis. `2026_01_08_125159_modify_lesson_type_enum_in_lessons_table`), bukan karena kode L-11. Kode baru tidak memakai fitur khusus MySQL.

## 11. Checklist rilis

* [ ] **Sebelum deploy:** jalankan kueri baca bagian 7 (dan, bila perlu, kueri tambahan) di basis data produksi; simpan hasilnya dan kirim ke pemilik. Tidak ada tulis ke basis data.
* [ ] Pemilik memeriksa daftar kursus yang akan berubah jumlah soalnya (contoh 95 menjadi 40). Untuk kursus yang **tidak ingin berubah**, catat untuk dikosongkan kolom jumlahnya oleh admin sesudah deploy.
* [ ] Tidak ada migrasi dan tidak ada `npm run build` (tidak ada kelas Tailwind baru; semua kelas dicocokkan dengan `public/build/assets/app-*.css`).
* [ ] Sesudah deploy: buka halaman Post-Test tiap kursus pada daftar; status hijau harus menyebut jumlah yang dimaksud (mis. "Tiap percobaan mendapat 40 dari 124 soal, dibagi rata ke 12 UK"); kotak kuota per UK nonaktif dengan "diatur dari jumlah total".
* [ ] Tindak lanjuti kotak kuning: "kurang dari minimum", "lebih besar dari jumlah soal di bank", dan "tidak ada variasi".
* [ ] Percobaan yang sudah dibuat (termasuk yang sedang berjalan) tetap memakai snapshot lamanya; tidak perlu tindakan.
* [ ] Pemulihan: mengembalikan PR ini cukup (tanpa migrasi; kuota manual per UK tidak pernah dihapus oleh kode ini, jadi perilaku lama kembali utuh).
* [ ] Target rilis sesudah 30 sampai 31 Des; **jangan masuk paket rilis `442630f`**.
