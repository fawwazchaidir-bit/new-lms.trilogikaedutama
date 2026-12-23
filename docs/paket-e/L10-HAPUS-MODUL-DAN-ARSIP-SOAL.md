# L-10: hapus modul yang jelas, arsip soal Post-Test, dan perbaikan menu Settings di sidebar

Instruksi: `docs/INSTRUKSI-DEV-L10-HAPUS-MODUL-JELAS.md` (bagian 1 temuan, bagian 2 dan 2.5 perilaku, bagian 3 "Selesai bila"); berkas itu baru ada di cabang auditor dan belum ada di `main`, jadi tautannya baru berfungsi setelah PR dokumen auditor digabung. Basis: `main` `c6300d5` (sudah memuat #50 sampai #56).
Hal yang belum diputuskan atau menyimpang dari kata instruksi ada di `docs/paket-e/USULAN-KEPUTUSAN-L10.md` (kode K1 sampai K23). Migrasi dan latihannya: `docs/paket-e/L10-LATIHAN-MIGRASI.md`. Aturan bank soal: `docs/SPEK-BANK-SOAL-PER-UK.md` bagian 7.

## 1. Ringkasan

| Bagian | Hasil |
|---|---|
| Laporan pemilik "tombol hapus modul tidak berfungsi" | Hapus modul dan pelajaran sebenarnya bekerja. Modul yang dipakai soal Bank Soal Post-Test **sengaja ditolak** (aturan tidak diubah), tetapi pesannya hanya flash di atas halaman. Terukur di Chromium (admin, 1366x768, modul UK 6 dari 8): pesan ada di DOM pada `y = -2373` px dan `scrollTop` elemen `<main>` tidak berubah sesudah klik, jadi pesan tidak terlihat. |
| Cara penyampaian | Lencana "Dipakai N soal Post-Test" sebelum diklik, notifikasi `fixed` (toast) yang terlihat tanpa scroll, tautan ke halaman Post-Test, dan `wire:confirm` Livewire 3 pada hapus modul dan hapus pelajaran. |
| Sidebar | `request()->routeIs(...)` dihitung di PHP lalu dicetak lewat `@js` dan `@class`. Sebelumnya 4 peringatan "Alpine Expression Error" per halaman admin dan menu Settings/Help Center tidak pernah tersorot. |
| Arsip soal Post-Test | Dua kolom aditif (`archived_at`, `archived_by`), tombol Arsipkan (satu per satu dan massal) dan Pulihkan, filter Aktif/Arsip. Soal arsip tidak pernah diundi dan tidak dihitung di mana pun untuk percobaan baru; nilai dan ulasan percobaan lama tetap sama persis. Modul yang semua soalnya arsip boleh dihapus. |
| Tes baru | 84 tes di 8 berkas baru (bagian 6 dan 6.1). Tidak ada tes lama yang diubah atau dihapus. |
| Bukti UI | Chromium: 37 dari 37 pemeriksaan lulus (bagian 7). Harness yang dapat diulang ada di `docs/paket-e/harness-l10/` (`ui-l10.cjs`). |

## 2. Hapus modul dan pelajaran (instruksi 2.1 sampai 2.3)

* **Lencana.** Di kartu modul yang dipakai soal Post-Test aktif: "Dipakai N soal Post-Test", bertaut ke halaman Post-Test kursus itu. Hitungannya dari **satu kueri agregat per render** (`CourseCurriculum::moduleQuestionCounts()`, `COUNT(CASE WHEN archived_at IS NULL ...)` per `course_module_id`), tanpa kueri per modul; dikunci tes (jumlah kueri halaman sama untuk 2 dan 8 modul).
* **Modul dipakai soal aktif.** Tombol hapus tetap ada. Kliknya mengirim toast `fixed` berisi alasan, jumlah soal, dan tautan "Buka Post-Test", **tanpa permintaan ke server**. Dialog `confirm()` bawaan browser tidak bisa memuat tautan dan "OK" pada dialog "tidak bisa dihapus" membingungkan (usulan K10). Bila klien memaksa lewat `$wire.deleteModule`, server tetap menolak dengan toast yang sama (aturan penolakan tidak diubah dan dibaca ulang di server).
* **Modul tidak dipakai soal aktif.** `wire:click` + `wire:confirm`: `Hapus modul "UK 8" beserta 3 pelajarannya? Tindakan ini tidak dapat dibatalkan.` Batal = nol permintaan ke server dan modul tetap (terukur di Chromium). Bila modul punya soal arsip, konfirmasi menambah: `N soal arsip dari UK ini tetap tersimpan untuk riwayat nilai.`
* **Hasil.** `deleteModule` dan `deleteLesson` (berhasil maupun ditolak) memakai toast `fixed` (`resources/views/components/admin/toast.blade.php`, satu baris `<x-admin.toast />` di `layouts/admin`), dipicu `$this->dispatch('toast', ...)`. Sukses 6 detik, galat 15 detik, ada tombol tutup. Pesan flash aksi lain di halaman kurikulum (simpan modul, simpan pelajaran, unggah gambar) tidak diubah. Di halaman Post-Test seluruh aksi (simpan, hapus, pindah, impor, kuota, arsip, pulihkan) kini memakai toast yang sama (usulan K9), sebab pesan flash di atas halaman tidak terlihat bila daftar soal sudah di-scroll. Pesan sukses berbahasa Inggris untuk hapus diganti Bahasa Indonesia.
* **Hapus pelajaran.** `wire:confirm`: `Hapus pelajaran ini? "Pelajaran 1.1" akan dihapus.` `onclick="confirm(...) || event.stopImmediatePropagation()"` dihapus di kedua tombol (dijaga tes).

## 3. Sidebar (instruksi 2.4)

* `sidebar.blade.php`: `@php` menghitung `$helpActive` dan `$settingsActive`; `x-data="{ open: @js($settingsActive) }"`, `x-data="{ openHelp: @js($helpActive) }"`, dan `@class([...])` pada tombol, ikon, dan label. Tidak ada lagi kode PHP mentah di atribut Alpine. Hanya sidebar admin yang punya pola itu (dipindai seluruh `resources/views`).
* Dua penyesuaian visual yang disengaja (usulan K16): `text-gray-600` statis pada ikon dan label dibuang agar sorotan terbaca (label abu-abu di atas `bg-secondary` tidak terbaca); label abu-abu hanya dipasang saat grup tidak aktif.
* Catatan untuk tes konsol: Alpine melaporkan galat ekspresi dengan level **warning**, bukan error. Pemeriksaan konsol harus memeriksa keduanya (harness melakukannya).
* Cabang lama perbaikan sidebar admin (commit `3d1dac6`, 8 Des 2026, belum di `main`) berisi perbaikan setara dan `AdminSidebarTest`. Tidak digabung (kodenya usang dan akan bentrok); tes baru bernama `AdminSidebarAlpineTest` supaya tidak ada konflik add/add bila cabang itu suatu hari digabung.

## 4. Arsip soal Post-Test (instruksi 2.5)

### 4.1 Skema

`post_test_questions.archived_at` (`TIMESTAMP NULL`, `NULL` = aktif) dan `archived_by` (`BIGINT UNSIGNED NULL`, FK `users`, `ON DELETE SET NULL`). Aditif, tanpa mengubah data lama, tanpa indeks baru, `up()` bertahap dan idempoten, `down()` aman diulang. Kedua kolom **tidak** ada di `$fillable` (tidak bisa terisi dari formulir). Rinciannya di `docs/paket-e/L10-LATIHAN-MIGRASI.md`.

### 4.2 Relasi dan pemakaian `questions()`

`PostTest::questions()` kini mengembalikan **soal aktif saja** (`whereNull('post_test_questions.archived_at')`, kolom dikualifikasi nama tabel); `PostTest::allQuestions()` mengembalikan semuanya. Kegagalan terburuk yang dicegah adalah soal arsip ikut diundi atau terhitung (merusak asesmen), bukan soal arsip yang tidak terlihat, sehingga yang aman adalah bawaannya (usulan K1). Pemakaian di kode (`git grep -n -F 'questions()' -- app resources routes database tests`) dan keputusannya:

| Tempat | Memakai | Alasan |
|---|---|---|
| `PostTest`: `getTotalPointsAttribute`, `effectiveBankCount`, `usesModuleBank`, `moduleQuotaPlan`, `questionsPerAttempt`, `generateQuestionsForAttempt`, `pickQuestionsPerModule` | `questions()` (aktif) | pool, kuota, dan undian untuk percobaan baru |
| `PostTest::getLockedQuestionsForAttempt`, cabang snapshot | `PostTestQuestion` langsung (tanpa perubahan) | ulasan dan nilai lama membaca soal dari snapshot, termasuk arsip |
| `PostTest::getLockedQuestionsForAttempt`, fallback tanpa snapshot | `allQuestions()` **hanya bila percobaan punya riwayat** (selesai, atau sudah ada jawaban); selain itu `questions()` | percobaan lama tanpa snapshot memakai seluruh soal; percobaan BARU yang undiannya kosong tidak boleh membuka soal arsip (usulan K7) |
| `PostTestAttempt::moduleScoresFor`, `usedInCompletedAttempts`, `isUsedInCompletedAttempt` | tanpa perubahan | join langsung ke tabel snapshot dan soal; aturan "terkunci" sama untuk soal aktif dan arsip |
| `PostTestManager`: `savePostTest`, `saveQuota`, `pruneStaleQuotas`, `moveSelectedQuestions`, `openQuestionModal`, `saveQuestion` (soal yang diedit), `updateQuestionOrder` | `questions()` | hanya soal aktif yang boleh diedit, dipindah, diurut, atau dihitung kuotanya |
| `PostTestManager`: `render` (daftar), `deleteQuestion`, nomor urut soal baru (`saveQuestion`, `processBulkImport`) | `allQuestions()` | daftar admin memuat semuanya lalu dipartisi aktif/arsip; soal arsip yang belum dikerjakan boleh dihapus; nomor urut tidak boleh bentrok dengan soal arsip yang kelak dipulihkan |
| `PostTestPlayer` (pratinjau sebelum mulai, `generateQuestionsForAttempt`) | `questions()` | percobaan baru |
| `classroom/show.blade.php` (`questionsPerAttempt()`), `post-test-player.blade.php` | `questions()` lewat model | jumlah soal per percobaan |
| `CourseCurriculum` (bukan lewat relasi: `PostTestQuestion::where('course_module_id', ...)`) | kueri agregat dengan filter arsip | lencana dan penolakan hapus modul hanya menghitung soal aktif |
| `PreTestManager`, `PreTestPlayer` | `questions()` (tanpa perubahan) | tidak ada jalur yang mengarsipkan soal Pre-Test, jadi hasilnya identik |

Kontrak ini dikunci tes karakterisasi (`ArsipSoalUndianTest::test_relasi_questions_aktif_dan_allquestions_semua_termasuk_eager_load_dan_properti`): `questions()`, eager load `with('questions')`, properti `$test->questions`, dan `withCount('questions')` aktif saja; `allQuestions()` dan `withCount('allQuestions')` semua.

### 4.3 Perilaku

* **Arsipkan** (per soal dan massal lewat kotak centang yang sama, `wire:confirm`): satu `UPDATE` atomik atas soal aktif milik Post-Test itu, diisi `archived_at = now()` dan `archived_by = id staf`. Soal yang sudah dikerjakan (terkunci) maupun belum boleh diarsipkan (usulan K18); soal terkunci tetap tidak bisa dihapus dan tidak menampilkan tombol Hapus, melainkan saran "Gunakan Arsipkan". Kuota manual yang melebihi pool aktif dibuang (usulan K11).
* **Pulihkan** (satu dan massal, `wire:confirm`): `archived_at` dan `archived_by` dikosongkan; soal kembali ke pengundian dan ditaruh di nomor urut paling akhir (di atas semua soal aktif dan arsip), sehingga tidak pernah kembar dengan soal aktif yang sudah diurut ulang selama ia diarsipkan. Jebakan: soal arsip yang modulnya sudah dihapus punya `course_module_id = NULL`; pada kursus yang punya UK, soal "belum dipetakan" selalu ikut di semua percobaan, jadi memulihkan soal yatim **wajib memilih UK tujuan** (kotak "UK tujuan"; tanpa tujuan, `none`, atau UK kursus lain ditolak; soal dipetakan dan dipulihkan dalam satu transaksi). Kursus tanpa UK boleh langsung (usulan K5). Pada pemulihan **massal**, soal yang UK-nya masih ada tetap dipulihkan dan hanya soal tanpa UK yang ditolak; yang ditolak tetap terpilih sehingga admin cukup memilih UK tujuan lalu menekan Pulihkan lagi.
* **Filter Aktif/Arsip.** Tab Arsip: kartu ditandai (latar abu-abu, garis putus-putus, lencana "Arsip · tanggal"), hanya ada Pulihkan (dan Hapus bila belum pernah dikerjakan), tanpa Edit, tanpa pindah UK, tanpa kontrol kuota dan peringatan pool. Hitungan "N soal aktif, M arsip". Peringatan merah "Semua soal diarsipkan" bila aktif = 0 dan arsip > 0, juga pada kursus tanpa UK (kotak peringatan berada di luar cabang daftar soal). Kotak "UK tujuan" menampilkan placeholder, bukan UK pertama, selama belum ada pilihan.
* **Hapus soal arsip.** Soal arsip yang belum pernah dikerjakan boleh dihapus, **kecuali** selama ia masih ada di percobaan peserta yang belum selesai: tombol diganti "Sedang dikerjakan" dan server menolak (`PostTestQuestion::usedInRunningAttempts`). Tanpa itu baris snapshot percobaan berjalan ikut terhapus (cascade) dan soal serta total poinnya berubah di tengah ujian. Aturan hapus soal **aktif** tidak berubah (usulan K6).
* **Kebuntuan basis data.** Transaksi Arsipkan dan Pulihkan massal diulang otomatis sampai tiga kali bila basis data membatalkannya karena kebuntuan (deadlock) dengan peserta yang sedang memulai percobaan; transaksi dibatalkan utuh sehingga mengulang aman (usulan K20).
* **Percobaan baru** tidak dimulai bila semua soal diarsipkan (`PostTest::hasOnlyArchivedQuestions()`): "Post-Test ini belum memiliki soal aktif." Percobaan kosong bernilai 0 dan menghabiskan satu dari dua kesempatan peserta. Post-Test yang memang belum punya soal sama sekali berperilaku seperti sebelumnya (usulan K8).
* **Percobaan yang sedang berjalan** saat soalnya diarsipkan tetap memakai snapshot-nya dan dinilai utuh. Arsip adalah satu `UPDATE` atomik; pengundian yang sudah membaca daftar soal sebelum arsip commit memakainya (sama dengan "percobaan berjalan"), yang sesudahnya tidak. Diuji dengan kait di tengah undian.
* **Hapus modul.** Hanya soal **aktif** yang menghalangi (aturan penolakan untuk soal aktif tidak diubah). Modul yang semua soalnya arsip boleh dihapus; soal arsipnya menjadi `course_module_id = NULL` lewat `nullOnDelete` dan tetap tersimpan, tidak diundi.
* **Otorisasi.** Admin atau instruktur pemilik kursus, sama dengan `PostTestManager`. `PostTestManager` kini punya `hydrate()` yang membaca ulang kepemilikan di **setiap** permintaan Livewire (pola `CourseCurriculum`; pelajaran PR #49), sehingga instruktur yang kepemilikannya dicabut di tengah sesi dijawab 403 pada aksi apa pun, juga aksi lama. Semua id dari klien (`selectedQuestionIds`, argumen aksi) dicocokkan ulang ke soal Post-Test itu; id soal Pre-Test, kursus lain, dan id ngawur diabaikan. `$postTest` dan `$course` tetap `#[Locked]`. `statusFilter` yang dipalsukan dibersihkan. Tidak ada data peserta di log baru; `archived_by` hanya memuat id staf dan nama pengarsip tidak ditampilkan.

### 4.4 Nilai dan ulasan lama tetap sama persis

Skor adalah kolom tersimpan di `post_test_attempts` dan penilaian memakai snapshot (`post_test_attempt_questions`: soal, urutan, UK, judul UK, poin dibekukan saat percobaan dibuat). Mengarsipkan tidak menyentuh keduanya. `ArsipSoalRiwayatTest::test_nilai_dan_rincian_percobaan_lama_identik_sebelum_dan_sesudah_arsip` mengarsipkan **semua** soal yang dipakai sebuah percobaan beserta seluruh UK-nya lalu menghapus UK itu, dan membuktikan identik: skor, lulus, waktu selesai, seluruh baris snapshot, skor per UK, jawaban, nilai terbaik, soal terkunci, dan nilai akhir kursus (dihitung ulang).

Satu catatan jujur (usulan K19): urutan **baris** ringkasan skor per UK bergantung pada tabel `course_modules`, sehingga UK yang sudah dihapus dicantumkan paling akhir. Ini perilaku yang sudah ada sebelum L-10 (menghapus modul apa pun); judul, poin diperoleh, dan total tidak berubah (dibekukan di snapshot). Tidak diubah.

## 5. Urutan rilis

SOP cPanel (`docs/SOP-RILIS-CPANEL.md`) memasang kode **tanpa migrasi** lebih dulu, menguji manual, baru menjalankan migrasi. Jadi ada jendela berisi kode baru dan skema lama, dan uji manual SOP justru membuka kursus peserta. Tanpa pengaman, `PostTest::questions()` akan menyebut kolom yang belum ada (`Unknown column`) dan halaman kelas peserta yang punya Pre/Post-Test menjadi 500; gate `deploy-lms.sh` hanya memeriksa `/`, `/login`, dan `/build/manifest.json`, jadi tidak akan memicu rollback otomatis.

`App\Support\PostTestArchiveSchema::ready()` (pola `FmsOutboxSchema`) membuat kode berperilaku **persis seperti sebelum L-10** selama kolom belum ada: relasi tanpa filter arsip, tombol arsip dan filter tersembunyi, lencana menghitung semua soal (aturan lama), aksi arsip ditolak dengan pesan "migrasi database belum dijalankan", `startAttempt` tidak menyentuh kolom. Hanya hasil positif yang diingat (satu kueri skema per proses); hasil negatif tidak, sehingga `migrate` berlaku seketika. Diuji dengan menjatuhkan kolom sungguhan lalu memulihkan skema (`ArsipSoalMigrasiTest`). Biayanya satu kueri `information_schema` per proses setelah migrasi, dan beberapa kueri tambahan per halaman hanya selama jendela sebelum migrasi (menit).

**Perlindungan "soal arsip tidak diundi" baru aktif sesudah `php artisan migrate`.** Sebelum itu tombol Arsipkan tidak tampil. **Jangan mengumumkan fitur arsip ke admin sebelum migrasi dijalankan.** Urutan yang dianjurkan: pasang kode (SOP langkah 4), uji manual (langkah 5; halaman kelas dan admin harus tetap terbuka), cadangan DB, `migrate` (langkah 6), buka halaman Post-Test dan pastikan tombol Arsipkan muncul. Migrasi satu `ALTER` per kolom pada tabel kecil (ratusan baris); durasi di produksi **tidak diukur**; jalankan di luar jam ujian.

Rollback: `migrate:rollback --step=N` membatalkan N migrasi **terbaru apa pun**; baca `migrate:status` dulu. Hanya L-10 (bila ia migrasi terbaru): `--step=1`. Sesudah rollback, soal yang sempat diarsipkan kembali menjadi aktif (kolom hilang) dan ikut diundi lagi; pulihkan dengan menjalankan migrasi ulang lalu mengarsipkan ulang.

**Mundur KODE ke versi sebelum L-10 (bukan hanya migrasi).** SOP cPanel dan `deploy-lms.sh` memulihkan kode lama (otomatis maupun manual) dan **tidak pernah mundurkan basis data**. Kode pra-L-10 memuat `PostTest::questions()` tanpa filter arsip. Jadi bila kode dimundurkan sementara kolom arsip masih ada (migrasi L-10 sudah dijalankan), **semua soal arsip diundi lagi tanpa pemberitahuan**. Pilih salah satu: (a) mundurkan juga migrasinya (`migrate:rollback --step=1`, lihat di atas; soal arsip menjadi aktif, sama akibatnya) atau (b) tetap di kode L-10 dan perbaiki masalahnya ke depan. Jangan membiarkan kode lama berjalan di atas basis data yang sudah berisi soal arsip bila arsip itu sudah dipakai admin.

## 6. Pemetaan "Selesai bila" (instruksi bagian 3) ke tes

Semua tes ada di berkas **baru** dan lulus di MariaDB 10.11 dan MySQL 8.0.46. Waktu dibekukan dengan `Carbon::setTestNow` dan dikembalikan di `tearDown`. Fixture bersama: `tests/Feature/Concerns/BuildsArsipSoalFixtures.php`.

| # | Butir | Tes |
|---|---|---|
| 1 | Modul tanpa soal terhapus beserta pelajarannya; notifikasi sukses terlihat | `KurikulumHapusModulTest::test_modul_tanpa_soal_terhapus_beserta_pelajarannya_dan_toast_sukses_dikirim`, `::test_layout_admin_memuat_wadah_toast`; Chromium: "UK 8: diterima = terhapus + toast sukses terlihat di viewport" |
| 2 | Lencana, konfirmasi beralasan dengan tautan, modul tidak terhapus, pesan terlihat tanpa scroll | `KurikulumHapusModulTest::test_modul_dipakai_soal_aktif_ditolak_dengan_toast_alasan_dan_tautan_post_test`, `::test_lencana_dipakai_n_soal_hanya_menghitung_soal_aktif_dan_menaut_ke_post_test`, `::test_lencana_memakai_satu_kueri_agregat_tidak_tumbuh_dengan_jumlah_modul`, `::test_tombol_modul_terpakai_mengirim_toast_klien_tanpa_wire_click`; Chromium: "UK 6: toast penolakan terlihat di viewport tanpa scroll" |
| 3 | Hapus pelajaran dengan `wire:confirm`; batal tidak menghapus | `KurikulumHapusModulTest::test_tombol_hapus_memakai_wire_confirm_dinamis_tanpa_onclick_confirm`, `::test_hapus_pelajaran_memakai_wire_confirm_dan_toast_dan_menolak_pelajaran_kursus_lain`; Chromium: "pelajaran: dialog wire:confirm, BATAL = tidak menghapus" |
| 4 | Tanpa "Alpine Expression Error"; Settings/Bantuan tersorot | `AdminSidebarAlpineTest` (5 tes, termasuk pemindai statis seluruh view); Chromium: konsol error dan warning nol di 6 halaman admin |
| 5 | Arsip satu per satu dan massal; tidak muncul di percobaan baru (banyak percobaan, Bank Soal per UK, kuota); pool dan kuota admin tidak menghitungnya | `ArsipSoalManagerTest::test_arsipkan_satu_soal_...`, `::test_arsipkan_massal_lewat_kotak_centang`, `::test_soal_terkunci_bisa_diarsipkan_tetapi_tidak_bisa_dihapus`, `::test_hitungan_pool_kuota_dan_peringatan_di_manager_tidak_menghitung_arsip`; `ArsipSoalUndianTest::test_soal_arsip_tidak_pernah_diundi_pada_banyak_percobaan_per_uk` (120 percobaan), `::test_pool_dan_kuota_per_uk_hanya_menghitung_soal_aktif`, `::test_kuota_manual_di_atas_pool_aktif_jatuh_ke_otomatis`, `::test_uk_tanpa_soal_aktif_tidak_masuk_rencana_dan_tidak_mengganggu_uk_lain`, `::test_kursus_tanpa_uk_bank_otomatis_memakai_pool_aktif`, `::test_soal_arsip_bermodul_tidak_menyalakan_mode_per_uk`, `::test_total_poin_hanya_soal_aktif`, `::test_dua_percobaan_peserta_yang_sama_tetap_berbeda_setelah_arsip`, `::test_arsip_di_tengah_undian_...` |
| 6 | Review dan nilai percobaan lama sama persis; percobaan berjalan tidak berubah | `ArsipSoalRiwayatTest` (8 tes): identik sebelum dan sesudah arsip, ulasan peserta lulus, percobaan berjalan tetap dan dinilai utuh, tanpa snapshot, undian kosong tidak membuka arsip, tolak mulai bila semua arsip, skor per UK lama, soal arsip terkerja tetap tak bisa dihapus |
| 7 | Modul yang semua soalnya arsip bisa dihapus; soal arsip tetap; nilai lama utuh | `KurikulumHapusModulTest::test_modul_semua_soalnya_arsip_bisa_dihapus_soal_arsip_tetap_dan_nilai_lama_utuh`; `ArsipSoalUndianTest::test_soal_arsip_tanpa_uk_setelah_modul_dihapus_tidak_ikut_sebagai_belum_dipetakan`; `ArsipSoalRiwayatTest::test_skor_per_uk_lama_tetap_setelah_modul_dihapus_dan_soal_diarsipkan`; Chromium: UK 3 (semua arsip) |
| 8 | Pulihkan mengembalikan soal ke pengundian | `ArsipSoalUndianTest::test_pulihkan_mengembalikan_soal_ke_pengundian`; `ArsipSoalManagerTest::test_pulihkan_satu_dan_massal_mengosongkan_penanda_arsip`, `::test_pulihkan_soal_yatim_wajib_uk_tujuan_milik_kursus_sendiri`, `::test_pulihkan_soal_arsip_yang_modulnya_masih_ada_...` |
| 9 | Migrasi aditif, diuji MySQL 8 | `ArsipSoalMigrasiTest` (7 tes) di MariaDB dan MySQL 8; `docs/paket-e/L10-LATIHAN-MIGRASI.md` (`migrate:fresh`, `rollback --step=1`, migrate ulang di MySQL 8 dan MariaDB) |
| 10 | Tes baru untuk semua butir; tes lama tidak diubah | seluruh berkas di atas; `git diff --name-status origin/main...HEAD -- tests` hanya berisi `A` |

Tes keamanan dan otorisasi: `ArsipSoalManagerTest::test_otorisasi_instruktur_lain_siswa_ditolak_dan_pencabutan_kepemilikan_dibaca_ulang_di_tiap_aksi`, `::test_id_dari_klien_diverifikasi_soal_pre_test_kursus_lain_dan_id_ngawur_diabaikan`, `::test_properti_publik_yang_dipalsukan_tidak_membuka_soal_lain`. Pre-Test: `::test_pre_test_manager_tidak_punya_aksi_arsip`.

### 6.1 Tindak lanjut tinjauan dan audit mutasi

Tinjauan (kepatuhan, data, UI) dan audit mutasi (100 mutan, 88 terbunuh, 12 selamat, 11 di antaranya bukan setara) menghasilkan dua berkas tes baru dan beberapa perluasan tes milik cabang ini. Kode dalam tanda kurung: temuan tinjauan (R, B, UI) atau mutan (M, E). Setiap tes baru ditulis lebih dulu dan terbukti gagal pada kode sebelum perbaikan (tes penutup mutan lulus pada kode asli dan gagal pada mutannya).

| Tes | Menutup |
|---|---|
| `ArsipSoalPenutupTest` (20 tes) | M16 (kolom arsip tidak di `$fillable`), M27 dan R2 (`saveQuestion` dengan `editingQuestionId` arsip yang dipalsukan, seluruh isian sah), M33 (id sampah), M39 (mode per UK hanya dari soal aktif), M46 (pratinjau pemutar), E03 (validasi jumlah acak terhadap pool aktif), E04 (nomor urut di atas arsip tertinggi dari form), E09 (pilihan dikosongkan), E21 (peringatan tidak muncul tanpa soal), M59 (`x-text`, bukan `x-html`); R4 dan B-3 (peringatan kursus tanpa UK), B-4 (pulihkan massal sebagian), R5 (nomor urut pulihan), B-2 (hapus soal arsip selama percobaan berjalan), UI-2 (placeholder UK tujuan), UI-7 (bulan Indonesia), UI-8 (`aria-pressed`, nama kotak centang, kontras), UI-3/4/6 (markup toast), UI-5 (satu mekanisme toast), UI-9 (pesan hapus modul) |
| `ArsipSoalKebuntuanTest` (3 tes) | B-1: Arsipkan dan Pulihkan diulang otomatis saat kebuntuan; kebuntuan terus menerus dilempar setelah tiga percobaan dan tidak ada soal setengah diarsipkan. Berjalan pada tingkat transaksi 0 dan membersihkan datanya sendiri (alasan di docblock kelas) |
| `ArsipSoalMigrasiTest::test_kode_baru_sebelum_migrate_tetap_berjalan` (diperluas) | E06 (Post-Test tanpa soal sebelum migrate tetap bisa dimulai) dan UI-9 (pesan hapus modul tanpa kata "arsipkan" sebelum migrate) |
| `ArsipSoalManagerTest::test_soal_arsip_tidak_bisa_diedit_dipindah_atau_diurut` (satu asersi dialihkan dari teks flash ke toast) | UI-5 |

E23 (penjaga `hasTable` di `down()`) setara dalam praktik dan tidak diuji. R1 dan UI-1 (harness `.js` tidak bisa dijalankan): berkas diganti nama `ui-l10.cjs`.

## 7. Bukti UI nyata (Chromium)

Harness: `docs/paket-e/harness-l10/` (`seed-ui-l10.php` mengisi DB **sementara** dengan data contoh; `ui-l10.cjs` menjalankan Playwright; ekstensi `.cjs` wajib karena `package.json` repo bertipe `module`). Hasil pada kode akhir: **37 dari 37 pemeriksaan lulus**, antara lain:

* Konsol (error **dan** warning) nol di `/admin/dashboard`, `/admin/courses`, kedua rute help, kurikulum, dan Post-Test; sebelumnya 4 peringatan Alpine per halaman (terukur pada tahap rancangan).
* Settings dan Help Center tersorot (`bg-secondary`, label bukan abu-abu) dan submenu terbuka di rute help; tidak tersorot di rute lain; klik Settings dua kali tanpa galat.
* Lencana hanya untuk modul berisi soal aktif; UK dengan semua soal arsip tanpa lencana.
* UK 6 (urutan bawah): klik hapus menampilkan toast `fixed` di viewport tanpa scroll, dengan tautan Post-Test, tanpa permintaan Livewire, modul tetap; dipaksa lewat `$wire` server menolak dengan toast dan tautan.
* UK 8: dialog `wire:confirm`, batal = nol permintaan dan modul tetap; diterima = terhapus dengan toast sukses terlihat. UK 3 (semua arsip): dialog menyebut "3 soal arsip dari UK ini tetap tersimpan untuk riwayat nilai." dan modul terhapus.
* Pelajaran: batal = tidak menghapus; diterima = terhapus dan toast.
* Toast: klik berulang pada tombol hapus yang diblokir tidak menumpuk (satu toast, paling banyak tiga); judul modul 180 huruf tanpa spasi dibungkus dan tautan serta tombol tutup tetap di dalam layar; pada layar 390 px kotak toast utuh (kiri 16, kanan 374).
* Kotak "UK tujuan" menampilkan placeholder (nilai kosong) di tab Aktif dan Arsip; tanggal arsip berbahasa Indonesia.
* Post-Test: soal terkunci tanpa tombol Hapus tetapi ada Arsipkan; batal = nol permintaan; arsip satu dan massal dengan toast terlihat dan hitungan diperbarui; tab Arsip (kartu ditandai, Pulihkan, tanpa Edit); pulihkan massal; pulihkan soal yatim ditolak tanpa UK tujuan dan berhasil dengan UK tujuan (kembali aktif di UK itu, bukan "belum dipetakan").

CDN luar (sortablejs, font) tidak terjangkau di sandbox dan diganti stub oleh skrip. Tidak ada tangkapan layar baru di repo. Pemeriksaan layar 390 px butuh `public/build` yang **sudah dibangun ulang** sesudah L-10 (kelas `left-4` dan `sm:left-auto` pada toast, bagian 8); pada build lama jalankan dengan `EXTRA_CSS=<berkas css kecil berisi dua kelas itu>` (lihat README harness). Pada putaran ini seluruh 37 pemeriksaan dijalankan dengan `EXTRA_CSS`, jadi pemeriksaan itu **belum** dibuktikan terhadap build hasil `npm run build` sungguhan (unverified).

## 8. Kelas Tailwind

**Dua kelas Tailwind BARU** (belum ada di `public/build/assets/app-*.css` yang sudah dibangun): `left-4` dan `sm:left-auto`, keduanya pada wadah toast (`resources/views/components/admin/toast.blade.php`) agar kotak toast mengikuti lebar layar di bawah 640 px (sebelumnya `w-full max-w-sm` membuatnya 384 px tetap dan terpotong 10 px di kiri pada layar 390 px). **`public/build` harus dibangun ulang** (`npm run build`) sebelum rilis; tanpa itu pada layar sempit kotak toast hanya selebar isinya di kanan atas (tetap terbaca, tidak terpotong), dan di layar lebar tidak ada perbedaan. Semua kelas lain sudah ada di build: `min-w-0`, `break-words`, `sm:w-full`, `sm:max-w-sm`, `whitespace-nowrap`, `text-gray-500`, `top-4`, `right-4`, `z-50`. Kelas yang dipakai ulang dari view lain: toast `fixed ... z-50` (kuis), `bg-emerald-50 border-emerald-200 text-emerald-800` dan `bg-red-50 border-red-200 text-red-800` (kurikulum), lencana `bg-amber-100 text-amber-700` (jenis pelajaran), tombol filter `bg-indigo-600 text-white` dan `bg-gray-100 text-gray-700`.

## 9. Pre-Test: belum dikerjakan (instruksi 2.5 butir 7)

`PreTestManager` memakai pola kunci yang sama tetapi **tidak dikerjakan** di PR ini (tidak wajib) dan **perilaku Pre-Test tidak berubah**: tidak ada jalur yang mengarsipkan soal Pre-Test, sehingga relasi `questions()` yang kini menyaring `archived_at` memberi hasil identik untuk Pre-Test (kolom selalu NULL). `PostTest::allQuestions()` sudah ada di model bersama, jadi PR lanjutan murah: tambah aksi arsip/pulihkan di `PreTestManager` dengan pola yang sama (usulan K17). Catatan terkait: `PreTestManager` tidak punya `hydrate()` dan membaca otorisasi hanya di `mount()` (celah yang sama dengan `PostTestManager` sebelum L-10); **tidak diperbaiki di sini** dan dicatat sebagai tindak lanjut.

## 10. Yang tidak diverifikasi

* Durasi `ALTER` pada tabel produksi (dua kolom, satu FK) dan perilaku penguncian metadata; jalankan di luar jam ujian.
* PHP 8.2 secara lokal: sandbox memakai PHP 8.3.6; CI memakai 8.2. Kode tidak memakai fitur khusus 8.3.
* Dua koneksi paralel sungguhan: urutan arsip, undian, dan hapus modul disimulasikan dengan kait di satu proses (arsip di tengah undian). Celah sempit "memulihkan soal arsip bermodul M tepat saat M dihapus" menjadikan soal itu aktif dan "belum dipetakan"; tidak ditutup (mengunci baris modul tidak menolong karena pemulihan tidak menyentuh baris modul) dan dicatat.
* MySQL 8 produksi sungguhan; yang dipakai adalah replika CI (MySQL 8.0.46).
* Soal **aktif** di snapshot percobaan **berjalan** yang kemudian **dihapus** (bukan diarsipkan) ikut terhapus lewat `ON DELETE CASCADE` pada snapshot: perilaku lama, tidak diubah (usulan K6). Untuk soal **arsip** penghapusan kini ditolak selama percobaan itu berjalan.
* Kebuntuan sungguhan antara Arsipkan massal dan peserta yang memulai percobaan: percobaan ulang diuji dengan kebuntuan **yang disimulasikan** (pendengar kueri melempar SQLSTATE 40001 pada tingkat transaksi 0), bukan dengan dua koneksi paralel; peluang kebuntuan sungguhan dan efek percobaan ulang pada beban nyata tidak diukur. `startAttempt` peserta sendiri tidak diberi percobaan ulang (di luar cakupan L-10).
* Waktu CI: `ArsipSoalMigrasiTest` memuat lima tes ber-DDL yang memulihkan skema dengan `migrate:fresh` (pola yang sudah ada pada tes FMS). Cabang ini berdasar `c6300d5` (batas waktu job 10 menit); `origin/main` terbaru sudah menaikkannya menjadi 20 menit (#58) dan CI PR memakai berkas workflow dari hasil gabungan dengan `main`, jadi aman bila PR dibuat atau digabung terhadap `main` terbaru. Tidak diubah (usulan K22).
* Bobot render `PostTestManager` untuk bank ribuan soal tidak diukur (render memuat semua soal beserta opsi, seperti sebelumnya; arsip menambah baris yang dimuat).

## 11. Untuk admin

* Hapus modul: bila modul berlencana "Dipakai N soal Post-Test", buka Post-Test lewat tautan di lencana atau di pesan, lalu pindahkan soalnya ke UK lain, **Arsipkan**, atau hapus (hanya soal yang belum dikerjakan). Sesudah itu hapus modulnya.
* Berhenti memakai soal yang sudah dikerjakan: **Arsipkan** (soal tidak lagi muncul pada percobaan baru; nilai dan ulasan lama tetap utuh). Soal arsip ada di tab **Arsip**; **Pulihkan** mengembalikannya ke pengundian. Soal arsip yang UK-nya sudah dihapus perlu dipilihkan UK tujuan saat dipulihkan.
* Bila semua soal diarsipkan, peserta tidak bisa memulai Post-Test sampai ada soal aktif.
* Jangan memakai "Lepas pemetaan" untuk berhenti memakai soal: soal yang belum dipetakan **ikut di setiap percobaan**.
* Soal arsip yang masih ada di percobaan peserta yang **sedang berjalan** belum bisa dihapus (tombolnya berganti "Sedang dikerjakan"); biarkan tetap diarsipkan dan hapus setelah percobaan itu selesai.
* Memulihkan beberapa soal sekaligus: soal yang UK-nya masih ada langsung dipulihkan; soal yang UK-nya sudah dihapus tetap terpilih sampai Anda memilih "UK tujuan" dan menekan Pulihkan lagi. Soal yang dipulihkan muncul di urutan paling akhir.
