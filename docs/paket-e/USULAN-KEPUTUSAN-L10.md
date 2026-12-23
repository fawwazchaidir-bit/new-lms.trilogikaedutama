# Usulan keputusan L-10 (hapus modul yang jelas, arsip soal Post-Test, sidebar)

Dokumen pendamping `docs/paket-e/L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md`. Keputusan pemilik 23 Des 2026 (fitur arsip soal, aturan penolakan hapus modul tidak berubah, Pre-Test tidak wajib) dipakai apa adanya dan tidak dibuka lagi di sini. Yang di bawah ini adalah hal yang belum diputuskan atau yang menyimpang dari kata instruksi. Untuk tiap butir tertulis pilihan bawaan yang SUDAH dipakai di kode (yang paling konservatif), alasannya, dan dampaknya bila diubah. Tidak ada yang menghalangi rilis kode; **K2 (urutan rilis) dan K6 (risiko hapus soal) perlu diketahui pemilik sebelum rilis.**

| ID | Judul | Perlu dijawab sebelum rilis? |
|---|---|---|
| K1 | Bentuk relasi soal: aktif saja atau semua | tidak |
| K2 | Penjaga skema untuk kode yang terpasang sebelum `migrate` | **diketahui** (mengubah cara rilis) |
| K3 | `archived_by`: FK atau kolom biasa | tidak |
| K4 | Indeks untuk `archived_at` | tidak |
| K5 | Memulihkan soal arsip yang modulnya sudah dihapus | tidak |
| K6 | Hapus soal arsip dan soal terkunci | **diketahui** (risiko lama yang naik) |
| K7 | Fallback percobaan tanpa snapshot | tidak |
| K8 | Mulai percobaan saat semua soal diarsipkan | tidak |
| K9 | Cara menampilkan pesan hasil | tidak |
| K10 | Klik hapus pada modul yang dipakai soal aktif | tidak |
| K11 | Kuota manual saat arsip dan pulihkan | tidak |
| K12 | Otorisasi `PostTestManager` pada tiap permintaan | tidak |
| K13 | Kotak centang daftar soal | tidak |
| K14 | Lokasi dokumen dan bukti UI yang dapat diulang | tidak |
| K15 | Menyimpan judul UK asal pada soal arsip | tidak |
| K16 | Sidebar: gaya aktif dan cabang lama | tidak |
| K17 | Pre-Test (instruksi 2.5 butir 7) | tidak |
| K18 | Soal mana yang boleh diarsipkan | tidak |
| K19 | Urutan baris skor per UK setelah sebuah UK dihapus | tidak |

## K1. Bentuk relasi soal: aktif saja atau semua

- **Belum diputuskan:** relasi `PostTest::questions()` berarti "soal aktif" (seperti disarankan instruksi), atau tetap "semua" dengan scope eksplisit `active()`.
- **Bawaan yang dipakai:** `questions()` hanya soal aktif (`whereNull('post_test_questions.archived_at')`, kolom dikualifikasi nama tabel) dan `allQuestions()` untuk daftar admin dan riwayat. Docblock pada relasi dan satu tes karakterisasi mengunci kontraknya (relasi, eager load, properti dinamis, `withCount`).
- **Alasan:** kegagalan terburuk yang dicegah adalah soal arsip *terundi* atau *terhitung* (merusak asesmen), bukan soal arsip *tidak terlihat*. Kode yang lupa memikirkan arsip tetap benar untuk pengundian.
- **Dampak bila diubah:** dengan scope eksplisit `active()` setiap pemanggil harus ingat menambahkannya; satu lupa berarti soal arsip masuk ujian. Risiko yang tetap ada pada bawaan: pembaca yang mengira `questions()` = semua. Dimitigasi dokumen dan tes, tetapi tidak bisa dicegah secara mekanis.

## K2. Penjaga skema untuk kode yang terpasang sebelum `migrate`

- **Belum diputuskan:** apakah kode L-10 harus tetap berfungsi bila terpasang sebelum migrasinya dijalankan.
- **Bawaan yang dipakai:** ya. `App\Support\PostTestArchiveSchema::ready()` (pola `FmsOutboxSchema`; hasil positif diingat per proses, hasil negatif tidak) dipakai oleh `PostTest::questions()`, `PostTestManager`, `CourseCurriculum`, dan `PostTest::hasOnlyArchivedQuestions()`. Tanpa kolom: perilaku persis seperti sebelum L-10, tombol arsip tersembunyi, aksi arsip ditolak dengan pesan jelas.
- **Alasan:** `docs/SOP-RILIS-CPANEL.md` memasang kode tanpa migrasi, menguji manual (membuka kursus peserta), baru migrasi. Tanpa penjaga halaman kelas yang punya Pre/Post-Test 500 selama jendela itu dan gate `deploy-lms.sh` (hanya `/`, `/login`, `/build/manifest.json`) tidak mendeteksinya. Biaya: satu kueri `information_schema` per proses.
- **Dampak bila diubah:** tanpa penjaga kode lebih sederhana (menghapus dua jalur kode yang mudah membusuk), tetapi SOP harus mewajibkan `migrate` bersamaan dengan kode dan jendela 500 harus diterima. **Perlindungan "soal arsip tidak diundi" baru aktif sesudah `migrate`; jangan umumkan fitur ke admin sebelum itu.**

## K3. `archived_by`: FK atau kolom biasa

- **Belum diputuskan:** apakah `archived_by` berupa foreign key ke `users`.
- **Bawaan yang dipakai:** FK `ptq_archived_by_fk` ke `users.id` dengan `ON DELETE SET NULL`. `up()` bertahap dan idempoten (kolom, kolom, lalu FK; masing-masing hanya bila belum ada); `down()` melepas FK (nama dibaca dari skema) lalu kolom.
- **Alasan:** mengikuti preseden `graded_by`, `created_by`, dan `course_module_id`; menghapus akun staf tidak menahan atau menghapus soal.
- **Dampak bila diubah:** kolom biasa tanpa FK: `down()` lebih sederhana, tetapi id yatim bila akun dihapus. Bila pemilik ingin jejak audit permanen (siapa mengarsipkan) walau akun dihapus, kolom biasa atau salinan nama lebih tepat. Pada bawaan, identitas pengarsip hilang bersama akunnya (diuji).

## K4. Indeks untuk `archived_at`

- **Belum diputuskan:** apakah perlu indeks baru.
- **Bawaan yang dipakai:** tidak ada indeks baru.
- **Alasan:** setiap kueri soal aktif memfilter `post_test_id` yang sudah terindeks (`ptq_posttest_order_idx`, `ptq_test_module_idx`) lalu `archived_at IS NULL` pada ratusan baris.
- **Dampak bila diubah:** indeks `(post_test_id, archived_at)` menambah satu `ALTER` di produksi tanpa manfaat terukur.

## K5. Memulihkan soal arsip yang modulnya sudah dihapus

- **Belum diputuskan:** soal arsip yang modulnya dihapus punya `course_module_id = NULL`. Pada kursus yang punya UK, soal "belum dipetakan" selalu ikut di semua percobaan. Apakah memulihkannya boleh tanpa memilih UK.
- **Bawaan yang dipakai:** pada kursus yang punya UK, pemulihan soal yatim **wajib memilih UK tujuan** (kotak "UK tujuan"); tanpa tujuan, `none`, atau UK kursus lain ditolak dengan toast; soal dipetakan dan dipulihkan dalam satu transaksi. Soal arsip yang modulnya masih ada kembali ke UK asalnya; kursus tanpa UK boleh langsung.
- **Alasan:** tanpa itu soal menjadi soal wajib semua peserta tanpa peringatan (jebakan utama; terukur pada tahap rancangan: 5 dari 5 soal ikut di setiap percobaan bila arsip ber-NULL dianggap "belum dipetakan").
- **Dampak bila diubah:** boleh tanpa tujuan plus peringatan: satu klik lebih ringan, tetapi risiko soal liar di semua percobaan.

## K6. Hapus soal arsip dan soal terkunci

- **Belum diputuskan:** apakah soal arsip boleh dihapus, dan apa yang terjadi pada soal di snapshot percobaan yang sedang berjalan.
- **Bawaan yang dipakai:** soal yang belum pernah dikerjakan (aktif maupun arsip) boleh dihapus (lewat `allQuestions()`); soal yang tercatat pada percobaan selesai ditolak (`isUsedInCompletedAttempt` tidak berubah) dan UI menyarankan Arsipkan, tanpa tombol Hapus.
- **Alasan:** sesuai instruksi 2.5 butir 2.
- **Risiko yang diketahui dan tidak diubah:** soal yang ada di snapshot percobaan yang **sedang berjalan** (belum selesai) tidak terkunci dan ikut terhapus lewat `ON DELETE CASCADE` pada snapshot, sama seperti aturan lama (`test_in_progress_attempt_does_not_lock_question`). Karena soal arsip lebih sering dihapus, risiko ini naik sedikit. Mengarsipkan (bukan menghapus) tidak punya risiko ini.
- **Dampak bila diubah:** "hanya Pulihkan lalu Hapus": satu langkah lagi bagi admin; menolak hapus bila ada percobaan berjalan yang memuatnya menuntut kueri tambahan dan mengubah aturan lama.

## K7. Fallback percobaan tanpa snapshot

- **Belum diputuskan:** instruksi menulis "percobaan lama tanpa snapshot memakai seluruh soal termasuk arsip". Bagaimana dengan percobaan BARU yang undiannya kosong (semua soal diarsipkan) sehingga tanpa snapshot.
- **Bawaan yang dipakai:** `getLockedQuestionsForAttempt` memakai `allQuestions()` hanya bila percobaan punya riwayat (`completed_at` terisi atau ada baris `post_test_answers`); selain itu `questions()` (aktif).
- **Alasan:** mempertahankan kalimat instruksi untuk percobaan lama yang sah dan menutup jebakan: tanpa syarat itu percobaan baru yang kosong akan melihat dan dinilai terhadap seluruh soal arsip (terukur pada tahap rancangan: 8 soal arsip terbuka).
- **Dampak bila diubah:** `allQuestions()` mentah sesuai kata instruksi: percobaan baru yang kosong melihat semua soal arsip.

## K8. Mulai percobaan saat semua soal diarsipkan

- **Belum diputuskan:** apa yang terjadi bila peserta menekan Mulai padahal tidak ada soal aktif.
- **Bawaan yang dipakai:** ditolak dengan pesan "Post-Test ini belum memiliki soal aktif. Silakan hubungi instruktur atau admin." hanya bila aktif = 0 **dan** arsip > 0 (`PostTest::hasOnlyArchivedQuestions()`); Post-Test yang memang belum punya soal berperilaku seperti sebelumnya. Peringatan merah di manager. Biaya: satu kueri `exists` tambahan di `startAttempt`.
- **Alasan:** percobaan kosong bernilai 0 dan menghabiskan satu dari dua kesempatan peserta. Hanya aktif bila ada arsip sehingga perilaku lama tidak berubah.
- **Dampak bila diubah:** bila dihapus, peserta kehilangan satu percobaan tanpa soal.

## K9. Cara menampilkan pesan hasil

- **Belum diputuskan:** toast `fixed` atau pesan di dalam kartu modul (kedua bentuk diizinkan instruksi 2.2); dan apakah semua aksi `PostTestManager` dialihkan ke toast.
- **Bawaan yang dipakai:** satu komponen `<x-admin.toast>` di layout admin, dipicu `$this->dispatch('toast', ...)`, untuk hapus modul, hapus pelajaran, dan aksi arsip/pulihkan. Pesan flash aksi lain tidak diubah. Sukses 6 detik, galat 15 detik dengan tombol tutup. Toast tampil di kanan atas dan menimpa navbar sementara.
- **Alasan:** terlihat tanpa scroll (terukur di Chromium); pesan di kartu modul terbukti jatuh di bawah tepi layar untuk modul urutan bawah (masalah yang sama dengan laporan); tidak mengubah tes lama.
- **Dampak bila diubah:** mengalihkan semua aksi `PostTestManager` ke toast lebih konsisten tetapi memperluas diff dan risiko tes lama. Pesan Pre-Test dan halaman admin lain tetap flash.

## K10. Klik hapus pada modul yang dipakai soal aktif

- **Belum diputuskan:** instruksi 2.1 menyebut "saat diklik konfirmasinya menjelaskan ... sertakan tautan". `wire:confirm`/`confirm()` bawaan browser tidak bisa memuat tautan.
- **Bawaan yang dipakai:** tombol hanya mengirim toast `error` dari klien (alasan, jumlah soal, tautan "Buka Post-Test") tanpa permintaan ke server dan tanpa dialog; server tetap menolak bila dipaksa lewat `$wire.deleteModule` dengan toast yang sama.
- **Alasan:** "OK" pada dialog yang berkata "tidak bisa dihapus" membingungkan dan dialog tidak bisa memuat tautan.
- **Dampak bila diubah:** `wire:confirm` saja: satu permintaan ke server dan tanpa tautan di dialog (tautan bisa tetap ada di toast hasil). Catatan: tombol yang diblokir mengikuti hitungan saat halaman dimuat; bila admin lain baru mengosongkan modul itu, muat ulang halaman (server tetap menjadi penentu).

## K11. Kuota manual saat arsip dan pulihkan

- **Belum diputuskan:** nasib kuota manual per UK yang melebihi pool aktif setelah arsip.
- **Bawaan yang dipakai:** `pruneStaleQuotas()` dipanggil setelah arsip sehingga kuota yang melebihi pool aktif dihapus (konsisten dengan hapus dan pindah soal); pulihkan tidak mengembalikan kuota yang sudah dihapus.
- **Alasan:** tampilan "manual/otomatis" tetap jujur; `moduleQuotaPlan()` sudah jatuh ke otomatis untuk kuota yang tidak valid.
- **Dampak bila diubah:** kuota dipertahankan: baris basi di DB dan input menampilkan angka yang tidak berlaku.

## K12. Otorisasi `PostTestManager` pada tiap permintaan

- **Belum diputuskan:** `PostTestManager` mengotorisasi hanya di `mount()`.
- **Bawaan yang dipakai:** menambah `hydrate()` yang membaca ulang kepemilikan (admin atau instruktur pemilik) di setiap permintaan Livewire (pola `CourseCurriculum`, pelajaran PR #49); id dari klien dicocokkan ulang ke soal Post-Test itu. Ini juga menutup celah yang sama untuk aksi lama (hapus, pindah, simpan, urut).
- **Alasan:** aksi arsip lebih sensitif (mengubah asesmen); properti publik dan snapshot tidak tepercaya.
- **Dampak bila diubah:** hanya pemeriksaan per aksi baru: aksi lama tetap berlubang. **`PreTestManager` punya celah yang sama dan tidak disentuh** (di luar cakupan; tindak lanjut).

## K13. Kotak centang daftar soal

- **Belum diputuskan:** kotak centang sebelumnya hanya tampil bila kursus punya UK.
- **Bawaan yang dipakai:** selalu tampil. Bar aksi: "Pindahkan ke UK" (hanya bila ada UK dan di tab Aktif), "Arsipkan terpilih" (tab Aktif), "Pulihkan terpilih" (tab Arsip). `wire:confirm` bulk memakai teks statis (jumlah dipilih disebut di toast hasil, karena `wire:model` tertunda membuat hitungan di halaman basi sampai ada aksi).
- **Alasan:** arsip massal harus tersedia di semua kursus.
- **Dampak bila diubah:** hanya kursus ber-UK: arsip massal tidak ada di kursus tanpa UK.

## K14. Lokasi dokumen dan bukti UI yang dapat diulang

- **Belum diputuskan:** folder dokumen dan apakah harness UI ikut dikomit.
- **Bawaan yang dipakai:** `docs/paket-e/` (preseden L-8): `L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md`, `USULAN-KEPUTUSAN-L10.md`, `L10-LATIHAN-MIGRASI.md`; bagian 7 ditambahkan ke `docs/SPEK-BANK-SOAL-PER-UK.md`; harness Playwright di `docs/paket-e/harness-l10/` (skrip dan data contoh; tanpa tangkapan layar).
- **Alasan:** mengikuti struktur dokumen yang ada dan membuat bukti UI dapat diulang.
- **Dampak bila diubah:** tanpa harness, bukti UI hanya ada di laporan.

## K15. Menyimpan judul UK asal pada soal arsip

- **Belum diputuskan:** apakah soal arsip menyimpan judul UK asalnya (untuk soal yang modulnya dihapus).
- **Bawaan yang dipakai:** tidak; hanya dua kolom yang diminta. Soal arsip yatim tampil di grup "Tanpa UK (belum dipetakan atau modulnya dihapus)". Riwayat nilai sudah menyimpan judul UK di snapshot.
- **Alasan:** migrasi seminimal mungkin.
- **Dampak bila diubah:** kolom `archived_module_title` membuat tab Arsip menampilkan asal soal, dengan satu kolom lagi di migrasi produksi.

## K16. Sidebar: gaya aktif dan cabang lama

- **Belum diputuskan:** apakah `text-gray-600` statis dipertahankan dan apa nasib cabang lama perbaikan sidebar admin (commit `3d1dac6`).
- **Bawaan yang dipakai:** `@js` untuk `x-data`, `@class` untuk kelas; `text-gray-600` statis pada ikon dan label dibuang (abu-abu hanya saat tidak aktif); cabang lama tidak digabung; tes baru bernama `AdminSidebarAlpineTest`.
- **Alasan:** label abu-abu di atas `bg-secondary` tidak terbaca; menghindari konflik add/add dengan `AdminSidebarTest` di cabang lama yang sudah usang.
- **Dampak bila diubah:** mempertahankan `text-gray-600`: sorotan ada tetapi kontras label buruk.

## K17. Pre-Test (instruksi 2.5 butir 7)

- **Belum diputuskan:** apakah Pre-Test ikut diberi Arsipkan/Pulihkan.
- **Bawaan yang dipakai:** tidak dikerjakan di PR ini dan dicatat; `PreTestManager` dan perilaku Pre-Test tidak berubah. `allQuestions()` sudah ada di model bersama sehingga PR lanjutan murah.
- **Alasan:** tidak wajib dan menghindari menyentuh tes lama Pre-Test.
- **Dampak bila diubah:** melebar ke `PreTestManager`, view, dan tes; sekalian perbaiki `hydrate()` (K12).

## K18. Soal mana yang boleh diarsipkan

- **Belum diputuskan:** apakah hanya soal yang sudah dikerjakan (terkunci) yang boleh diarsipkan.
- **Bawaan yang dipakai:** semua soal aktif, sudah dikerjakan maupun belum; soal terkunci tetap tidak bisa dihapus.
- **Alasan:** aturan sederhana dan tidak memaksa admin menghapus soal yang belum punya riwayat.
- **Dampak bila diubah:** hanya soal terkunci: soal belum dikerjakan harus dihapus.

## K19. Urutan baris skor per UK setelah sebuah UK dihapus

- **Belum diputuskan:** `PostTestAttempt::moduleScoresFor()` mengurutkan baris ringkasan skor per UK menurut tabel `course_modules`; UK yang sudah dihapus dicantumkan paling akhir. Ini perilaku yang sudah ada sebelum L-10 (berlaku untuk menghapus modul apa pun), tetapi fitur ini membuat penghapusan modul lebih sering. Ditemukan saat menulis tes riwayat.
- **Bawaan yang dipakai:** tidak diubah. Judul, poin diperoleh, dan total tetap sama persis (dibekukan di snapshot); hanya urutan baris yang bergeser. Tes membandingkan per id UK.
- **Alasan:** mengurutkan menurut urutan tampil snapshot akan mengacak urutan UK pada Post-Test yang soalnya diacak (`shuffle_questions`); menyimpan urutan UK di snapshot butuh kolom baru. Keduanya di luar cakupan dan tidak mengubah nilai.
- **Dampak bila diubah:** menambah kolom urutan UK di `post_test_attempt_questions` (migrasi tambahan) dan mengubah `moduleScoresFor()`.
