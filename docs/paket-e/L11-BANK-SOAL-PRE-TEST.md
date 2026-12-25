# L-11 (bagian A): Bank Soal untuk Pre-Test dan pemeriksaan hak akses di admin Pre-Test

Instruksi: `docs/INSTRUKSI-DEV-L11-BANK-SOAL-PRE-TEST.md` (versi 2: bagian 1 latar, 2.1 sampai 2.3 dokumen ini, 4 tes butir 1 sampai 8, 5 "Selesai bila", 7 keputusan pemilik). Berkas instruksi itu ada di cabang auditor dan baru ada di `main` setelah PR dokumen auditor digabung, jadi tautannya baru berfungsi sesudahnya. Basis: `main` `5c2bf71` (sudah memuat #50 sampai #62, termasuk L-9 dan L-10).

**Bagian 2.4 (Post-Test: jumlah total dibagi rata ke UK) didokumentasikan terpisah oleh pelaksana B di `docs/paket-e/L11-JUMLAH-TOTAL-POST-TEST-BAGI-RATA.md`** (termasuk dampak pada Post-Test yang sudah ada, kueri baca ops, dan catatan checklist rilis). Dokumen ini **tidak** membahasnya.

**Keputusan pemilik** (instruksi bagian 7, **disetujui pemilik 23 Des 2026**): L11-U1 (Pre-Test tanpa jumlah otomatis ±70%; hanya angka yang diisi admin yang berlaku) dan L11-U2 (bank Pre-Test dan Post-Test tetap terpisah) berlaku untuk bagian ini; L11-U3 sampai L11-U6 untuk 2.4. Hal **baru** yang belum diputuskan ada di `docs/paket-e/USULAN-KEPUTUSAN-L11.md` (bagian A: L11-U7 dan L11-U8a dengan butir a sampai d) dan dirujuk di bawah.

**Tanpa migrasi, tanpa kelas Tailwind baru (tidak perlu `npm run build`), tanpa perubahan `PostTest.php`, `PostTestManager`, `PostTestPlayer`, kode uang (D3), `Enrollment.php`, dan FMS dari bagian ini.**

## 1. Apa yang berubah

| Bagian | Hasil |
|---|---|
| Admin Pre-Test | Kolom **"Jumlah soal per peserta"** di blok "Pengaturan Pre-Test", tersimpan ke `post_tests.random_questions_count` (kolom lama). Kosong = semua soal. Ada teks bantu, status ("Bank Soal aktif: tiap peserta mendapat N dari M soal." atau "Semua M soal ditampilkan.") dan peringatan bila nilai tersimpan >= jumlah bank. |
| Peserta | Menerima tepat N soal acak dari bank Pre-Test itu, tanpa duplikat. Skor 0 sampai 100 dihitung dari soal di snapshot percobaan saja. |
| Layar sebelum mulai | Menampilkan N ("4 Soal", "4 soal pilihan ganda"), bukan jumlah bank. Komponen tidak lagi memuat seluruh bank beserta opsinya sebelum ada percobaan (juga tidak id-nya di payload Livewire). Sidebar kelas ("N soal • 1x percobaan") ikut memakai N (L11-U8b). |
| Hak akses (K17) | `PreTestManager` memeriksa ulang hak akses di **setiap** permintaan Livewire (`hydrate()`), dan `course`/`preTest` dikunci `#[Locked]`. Sebelumnya hanya di `mount()`. |

Berkas: `app/Livewire/Admin/PreTestManager.php`, `app/Livewire/Classroom/PreTestPlayer.php`, `resources/views/livewire/admin/pre-test-manager.blade.php`, `resources/views/livewire/classroom/pre-test-player.blade.php`, `resources/views/livewire/classroom/show.blade.php` (satu baris sidebar).

## 2. Cara kerja

Mesin pengundian **tidak diubah**: `PreTestPlayer::startAttempt()` memanggil `PostTest::generateQuestionsForAttempt()`, yang untuk Pre-Test memakai `effectiveBankCount()`: `random_questions_count` dipakai bila `0 < N < jumlah bank`, selain itu semua soal. `retryDrawsDiffer()` selalu `false` untuk Pre-Test, jadi **tidak ada jumlah otomatis ±70%**; hanya angka yang diisi admin yang berlaku (L11-U1, disetujui). Hasil undian dikunci di `post_test_attempt_questions`; penilaian, penghitung "x/y soal dijawab", dan layar hasil membaca snapshot itu. **Percobaan yang sudah dibuat tetap memakai snapshot lamanya; pengaturan baru berlaku untuk percobaan yang dimulai sesudah disimpan.**

**"Jumlah soal di bank" = soal AKTIF** (`PostTest::questions()`, tanpa soal arsip L-10; keputusan sadar, L11-U8a). Hitungan yang sama dipakai validasi, status, peringatan, `effectiveBankCount()`, `questionsPerAttempt()`, dan pengundian, sehingga angka yang dilihat admin selalu sama dengan yang diterima peserta. Pre-Test tetap satu bank tanpa kuota per UK dan tanpa pemetaan soal ke UK, dan terpisah dari bank Post-Test (L11-U2, disetujui).

**Layar peserta sebelum mulai.** `loadQuestions()` hanya memuat soal bila ada percobaan (snapshot terkunci); tanpa percobaan koleksi soal kosong. View memakai `$preTest->questionsPerAttempt()` untuk header dan kartu "soal pilihan ganda"; sesudah percobaan dibuat (atau selesai) memakai `$questions->count()` (jumlah snapshot), termasuk di "x/y soal dijawab". Layar sebelum mulai satu-satunya tampilan tanpa percobaan (juga bagi admin/instruktur yang membuka kelas), dan hanya butuh jumlahnya, jadi tidak ada perilaku lain yang perlu dipertahankan. Catatan teknis: Livewire tidak menaruh isi model di snapshot, melainkan kelas dan id-nya; sebelum L-11 payload halaman peserta memuat **id seluruh bank**, kini kosong sampai percobaan dibuat.

## 3. Validasi (`savePreTest`)

* Aturan: `nullable|integer|min:1`, ditambah `max:4294967295` (batas kolom `unsigned integer`, pagar teknis supaya angka raksasa menjadi galat validasi, bukan 500; L11-U8d). Nama pada pesan: "Jumlah soal per peserta".
* Lebih besar dari jumlah bank (bank > 0): ditolak dengan **"Tidak boleh lebih dari jumlah soal di bank ({N})."**, tidak ada yang tersimpan (judul dan pengaturan lain ikut tidak tersimpan; L11-U8c). Bank dibaca ulang dari basis data, bukan dari properti yang bisa basi.
* Sama dengan bank: boleh (artinya semua soal). Bank kosong: boleh tanpa pembanding.
* String kosong atau spasi saja disimpan `null`. Sesudah simpan, kolom form dicerminkan dari nilai yang tersimpan.
* Properti `random_questions_count` publik (bisa dipalsukan klien), jadi selalu divalidasi ulang di server.

## 4. Perilaku per kasus

| Kasus | Admin melihat | Peserta mendapat |
|---|---|---|
| Kolom kosong | "Semua M soal ditampilkan." | semua M soal (perilaku lama) |
| `0 < N < M` | "Bank Soal aktif: tiap peserta mendapat N dari M soal." | tepat N, acak, tanpa duplikat |
| `N = M` | boleh disimpan; "Semua M soal ditampilkan." dan peringatan (`>=`, sesuai instruksi) | semua M |
| `N > M` saat simpan | ditolak dengan pesan di atas | tidak berubah |
| Nilai tersimpan 8, bank dikurangi menjadi 6 | peringatan "Jumlah soal per peserta (8) tidak lebih kecil dari jumlah soal di bank (6); semua soal akan ditampilkan."; menyimpan ulang dengan kolom masih 8 ditolak sampai dikoreksi (L11-U8c) | semua 6 |
| Bank kosong | "Bank masih kosong. Jumlah soal per peserta berlaku setelah soal ditambahkan.", tanpa peringatan | (belum ada soal) |
| Soal arsip (L-10) | tidak dihitung sebagai bank | tidak pernah diundi |
| 0, negatif, desimal, bukan angka, larik, di atas 4294967295 | ditolak (pesan Bahasa Indonesia), tidak ada yang tersimpan | tidak berubah |
| Percobaan sedang berjalan saat N diubah | | tetap snapshot lamanya dan dinilai darinya |

## 5. Hak akses (K17)

* `hydrate()` memanggil `abort_unless(...)` 403 di tiap permintaan lanjutan: admin, atau instruktur yang **masih berperan instruktur** dan masih pemilik kursus. Satu syarat lebih ketat daripada `PostTestManager` (`hasRole('instructor')`; usulan **L11-U7**), supaya skenario "peran dicabut" benar-benar 403 untuk pemilik kursus. Pengguna sah tidak terdampak: halaman hanya bisa dibuka lewat middleware `role:admin|instructor`.
* Yang ditolak (403, tanpa efek), untuk keenam aksi (`deleteQuestion`, `savePreTest`, `saveQuestion`, `updateQuestionOrder`, `processBulkImport`, `openQuestionModal`) dan untuk `set()` properti: instruktur kursus lain atau siswa yang memegang snapshot curian, pengguna tanpa peran, tamu, admin yang perannya dicabut, instruktur yang perannya dicabut walau masih tercatat pemilik, dan kepemilikan kursus yang dipindah di tengah sesi.
* **Terukur sebelum perbaikan** (probe sekali pakai di salinan luar repo, `PreTestManager` asli `main`): instruktur lain dengan snapshot curian memanggil `deleteQuestion` dan **soal terhapus** (4 menjadi 3). Sesudah perbaikan: 403 dan soal tetap 4.
* `#[Locked]` pada `course` dan `preTest`; pengisian dari server (`loadPreTest`, `savePreTest`) tetap jalan. Semua aksi soal tetap dibatasi ke `$this->preTest->questions()` dan id dari klien diverifikasi (diuji dengan id soal Post-Test dan soal kursus lain).
* Tidak ada data peserta di log baru.

## 6. Tes (32 tes baru di 2 berkas; tidak ada tes lama yang diubah)

| Butir instruksi | Tes |
|---|---|
| 1. Bank 10, N=4: tepat 4 di snapshot, dari bank itu, tanpa duplikat | `PreTestBankSoalTest::test_admin_menyimpan_jumlah_per_peserta...` (8 peserta berulang; pengecoh bank Post-Test dan Pre-Test kursus lain) |
| 2. Skor dari 4 soal: 4 benar = 100, 2 benar = 50 | `test_skor_dihitung_dari_soal_di_snapshot_saja`, `test_penghitung_soal_belum_dijawab...` |
| 3. Kolom kosong: semua 10 | `test_kolom_kosong_berarti_semua_soal...`, `test_pre_test_lama_tanpa_nilai...` |
| 4. > bank ditolak dengan pesan, = bank boleh | `test_nilai_lebih_besar_dari_bank_ditolak...`, `test_nilai_bukan_bilangan_bulat_positif...` (non-angka, 0, negatif, desimal, larik), `test_bank_kosong_menerima_nilai...` (termasuk batas kolom 4294967295) |
| 5. Layar awal "4 Soal", tanpa teks soal/opsi (termasuk payload Livewire) | `test_layar_sebelum_mulai_menampilkan_n...`, `test_halaman_kelas_dan_payload_livewire_sebelum_mulai_tidak_membawa_bank_soal` (HTTP nyata, snapshot render awal dan permintaan lanjutan), `..._tanpa_nilai_...`, `test_layar_awal_untuk_bank_kosong...`, `test_sidebar_kelas...` |
| 6. Tersimpan 8, bank menjadi 6 | `test_nilai_tersimpan_8_lalu_bank_dikurangi_menjadi_6...`, `test_status_di_form_admin_mengikuti_pengundian` |
| 7. Hak akses | `Security\PreTestManagerAccessTest` (13 tes: 7 skenario x 6 aksi, `set()`, halaman, pemilik/admin tetap bisa di permintaan lanjutan = mount tidak rusak, `#[Locked]`, id soal tes lain, validasi dari klien) |
| 8. Regresi Post-Test | seluruh tes Post-Test/Bank Soal/Arsip/Pre-Test lama lulus tanpa diubah (20 berkas, 349 tes); `test_pre_test_tanpa_jumlah_otomatis...` dan `test_bank_pre_test_dan_post_test_terpisah...`. Tes lama yang secara sengaja mengunci "kolom jumlah diabaikan saat ada pemetaan UK" adalah urusan 2.4 (dokumen pelaksana B); komit bagian A **tidak mengubah tes lama mana pun** (`git diff --name-status origin/main -- tests` pada komit A: hanya `A`). |
| Tambahan | `test_percobaan_yang_sedang_berjalan_tidak_berubah...`, `test_soal_arsip_tidak_dihitung_sebagai_bank...` |

Bukti tes menangkap regresi (uji mutasi di salinan luar repo, memakai berkas asli `main`): `PreTestPlayer` asli (memuat bank) menggagalkan 3 tes; view pemain asli (`$questions->count()`) menggagalkan 6; menghapus penolakan N > bank menggagalkan 3; `PreTestManager` asli menggagalkan 12 dari 13 tes akses.

## 7. Verifikasi

* **MariaDB 10.11 dan MySQL 8.0.46:** 32 tes baru lulus di keduanya (572 assertion). Bersama 349 tes lama terkait (Arsip Soal, Bank Soal per UK, Post/Pre-Test player, sertifikat, performa kelas, dan seterusnya) di salinan bersih `main` + komit bagian A: **381 lulus, 0 gagal** di kedua basis data. Suite penuh dijalankan pada tahap verifikasi akhir (orkestrator).
* **SQLite: `unverified`.** `DB_CONNECTION=sqlite DB_DATABASE=:memory:` gagal sebelum tes pertama berjalan: migrasi proyek memakai `ALTER TABLE lessons MODIFY COLUMN ... ENUM` (MySQL/MariaDB), sehingga **seluruh** suite (bukan hanya tes ini) tidak bisa jalan di SQLite (sudah dicatat di `phpunit.xml`). Kode baru tidak memakai fitur khusus MySQL. Tes baru tidak membandingkan kolom JSON, jadi aman terhadap urutan kunci JSON MySQL 8; waktu dibekukan (`Carbon::setTestNow`) dan dikembalikan di `tearDown`; tanpa permintaan HTTP keluar.
* **Chromium (Playwright), 35 dari 35 pemeriksaan lulus** pada basis data sementara: kolom, teks bantu, dan status tampil; 11, 0, dan 2.5 ditolak dengan pesan persis tanpa menyimpan apa pun; 8 tersimpan dan terisi lagi sesudah muat ulang; peringatan tampil sesudah 4 soal dihapus lewat tombol Hapus; peserta melihat "4 Soal", "4 soal pilihan ganda", sidebar "4 soal • 1x percobaan", tidak ada teks soal/opsi dan snapshot komponennya kosong sebelum mulai; sesudah mulai tepat 4 soal unik dari bank (snapshot di basis data 4 baris), dijawab semua, hasil 100.0%; instruktur lain mendapat 403 di halaman; **pemilik yang kepemilikannya dipindah saat halaman terbuka** mendapat 403 pada permintaan Livewire berikutnya dan judul tidak berubah; admin (bukan pemilik) tetap bisa menyimpan; konsol bersih (error dan warning). Satu catatan lingkungan: host font eksternal (`fonts.bunny.net`, juga CDN lain) diganti stub karena sandbox tanpa internet. Skrip dan basis data sementara tidak disertakan di repo.
* **Kelas Tailwind:** tidak ada yang baru. Seluruh 28 kelas pada baris yang ditambahkan (mis. `bg-amber-50`, `border-amber-200`, `md:w-48`, `focus:ring-amber-500`, `text-emerald-700`, `text-red-700`) dicocokkan satu per satu dengan `public/build/assets/app-*.css`; semuanya sudah ada.

## 8. Catatan rilis

* Tanpa migrasi dan tanpa `npm run build`.
* Pre-Test yang ada tetap berperilaku lama (kolom kosong = semua soal) sampai admin mengisi kolom. Pre-Test yang nilainya pernah diisi lewat basis data sudah berlaku sejak dulu; kini nilainya terlihat di form, dan bila lebih besar dari bank admin melihat peringatan (menyimpan memerlukan koreksi, L11-U8c).
* Tidak bergantung pada migrasi L-10: `questions()` memakai penjaga skema yang sudah ada (`PostTestArchiveSchema::ready()`).
* Satu perubahan perilaku bagi pengguna: instruktur yang **peran instrukturnya dicabut** tetapi masih tercatat pemilik kursus kehilangan akses ke admin Pre-Test di permintaan berikutnya (L11-U7).
* Target rilis sesudah 30 sampai 31 Des; **jangan masuk paket rilis `442630f`**.

## 9. Yang tidak dikerjakan

* Pemetaan soal Pre-Test ke UK dan jumlah otomatis ±70% (L11-U1 dan L11-U2, disetujui).
* UI arsip soal Pre-Test (butir 7 L-10) dan penjagaan "semua soal arsip" di `PreTestPlayer` (percobaan baru ditolak bila hanya ada soal arsip, seperti di Post-Test): tidak terjangkau hari ini karena `PreTestManager` belum punya aksi arsip, dan tes lama `pre test manager tidak punya aksi arsip` mengunci hal itu.
* Pengetatan `hydrate()` yang sama di `PostTestManager`, `CourseCurriculum`, dan `CourseEdit` (aturan PR ini: `PostTestManager` tidak diubah; lihat L11-U7).
