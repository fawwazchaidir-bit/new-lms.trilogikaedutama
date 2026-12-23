# Usulan keputusan L-10 (hapus modul yang jelas, arsip soal Post-Test, sidebar)

Dokumen pendamping `docs/paket-e/L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md`. Keputusan pemilik 23 Des 2026 (fitur arsip soal, aturan penolakan hapus modul tidak berubah, Pre-Test tidak wajib) dipakai apa adanya dan tidak dibuka lagi di sini. Yang di bawah ini adalah hal yang belum diputuskan atau yang menyimpang dari kata instruksi. Untuk tiap butir tertulis pilihan bawaan yang SUDAH dipakai di kode (yang paling konservatif), alasannya, dan dampaknya bila diubah. Tidak ada yang menghalangi rilis kode; **K2 (urutan rilis) dan K6 (risiko hapus soal aktif) perlu diketahui pemilik sebelum rilis, dan rilis ini perlu `npm run build` karena dua kelas Tailwind baru (`left-4`, `sm:left-auto`; dokumen utama bagian 8).**

| ID | Judul | Perlu dijawab sebelum rilis? |
|---|---|---|
| K1 | Bentuk relasi soal: aktif saja atau semua | tidak |
| K2 | Penjaga skema untuk kode yang terpasang sebelum `migrate` | **diketahui** (mengubah cara rilis) |
| K3 | `archived_by`: FK atau kolom biasa | tidak |
| K4 | Indeks untuk `archived_at` | tidak |
| K5 | Memulihkan soal arsip yang modulnya sudah dihapus | tidak |
| K6 | Hapus soal arsip dan soal terkunci | **diketahui** (risiko lama pada soal aktif tetap) |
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
| K20 | Percobaan ulang transaksi arsip saat kebuntuan | tidak |
| K21 | Hapus soal arsip selama percobaan berjalan | tidak |
| K22 | Waktu CI dan jumlah `migrate:fresh` di tes migrasi | tidak |
| K23 | Temuan tinjauan yang sengaja tidak diperbaiki | tidak |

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
- **Bawaan yang dipakai:** pada kursus yang punya UK, pemulihan soal yatim **wajib memilih UK tujuan** (kotak "UK tujuan"); tanpa tujuan, `none`, atau UK kursus lain ditolak dengan toast; soal dipetakan dan dipulihkan dalam satu transaksi. Soal arsip yang modulnya masih ada kembali ke UK asalnya; kursus tanpa UK boleh langsung. **Pemulihan massal bersifat sebagian**: soal yang UK-nya masih ada dipulihkan, hanya soal tanpa UK yang ditolak (toast kedua menyebut jumlahnya) dan yang ditolak tetap terpilih, supaya admin cukup memilih UK tujuan lalu menekan Pulihkan lagi (dulu satu soal tanpa UK menolak seluruh batch dan mengosongkan pilihan). Soal yang **sejak awal belum dipetakan** (bukan yatim karena modulnya dihapus) juga ber-`course_module_id` NULL dan tidak bisa dibedakan dari yatim tanpa kolom tambahan, jadi memulihkannya di kursus ber-UK ikut aturan yatim: dipetakan ke UK tujuan, tidak kembali menjadi "belum dipetakan".
- **Alasan:** tanpa itu soal menjadi soal wajib semua peserta tanpa peringatan (jebakan utama; terukur pada tahap rancangan: 5 dari 5 soal ikut di setiap percobaan bila arsip ber-NULL dianggap "belum dipetakan").
- **Dampak bila diubah:** boleh tanpa tujuan plus peringatan: satu klik lebih ringan, tetapi risiko soal liar di semua percobaan. Mengembalikan soal yang sejak awal belum dipetakan ke keadaan semula menuntut kolom pembeda (mis. `archived_module_title`, K15) dan menambah migrasi.

## K6. Hapus soal arsip dan soal terkunci

- **Belum diputuskan:** apakah soal arsip boleh dihapus, dan apa yang terjadi pada soal di snapshot percobaan yang sedang berjalan.
- **Bawaan yang dipakai:** soal yang belum pernah dikerjakan (aktif maupun arsip) boleh dihapus (lewat `allQuestions()`); soal yang tercatat pada percobaan selesai ditolak (`isUsedInCompletedAttempt` tidak berubah) dan UI menyarankan Arsipkan, tanpa tombol Hapus. **Tambahan khusus soal arsip (K21):** selama soal arsip masih ada di percobaan yang belum selesai, penghapusan ditolak.
- **Alasan:** sesuai instruksi 2.5 butir 2; tambahan K21 menutup jalur baru yang dibuka L-10 (Arsipkan lalu Hapus).
- **Risiko yang diketahui dan tidak diubah:** soal **aktif** di snapshot percobaan yang **sedang berjalan** tidak terkunci dan ikut terhapus lewat `ON DELETE CASCADE` pada snapshot, sama seperti aturan lama (`test_in_progress_attempt_does_not_lock_question` memastikannya dan tidak boleh diubah). Itu jalur lama, bukan jalur arsip. Mengarsipkan (bukan menghapus) tidak punya risiko ini.
- **Dampak bila diubah:** menolak hapus soal AKTIF yang ada di percobaan berjalan menuntut perubahan aturan lama dan tes lama; satu keputusan pemilik tersendiri.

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
- **Bawaan yang dipakai:** satu komponen `<x-admin.toast>` di layout admin, dipicu `$this->dispatch('toast', ...)`, untuk hapus modul, hapus pelajaran, dan **seluruh aksi `PostTestManager`** (simpan pengaturan dan bobot, kuota, pindah, impor, simpan, hapus, arsip, pulihkan). Putaran tindak lanjut tinjauan mengalihkan aksi lama itu juga (semula hanya arsip dan pulihkan) karena halaman yang sama tidak boleh memakai dua mekanisme: pesan flash di atas halaman jatuh di luar layar bila daftar soal sudah di-scroll (terukur: -1148 px dan -3445 px). Pesan flash aksi lain di halaman kurikulum, Pre-Test, dan halaman admin lain tidak diubah. Sukses 6 detik, galat 15 detik dengan tombol tutup; pesan yang sama tidak ditumpuk dan paling banyak tiga toast sekaligus.
- **Alasan:** terlihat tanpa scroll (terukur di Chromium); pesan di kartu modul terbukti jatuh di bawah tepi layar untuk modul urutan bawah (masalah yang sama dengan laporan); tidak ada tes lama yang membaca teks flash `PostTestManager` (diperiksa dengan `git grep`).
- **Dampak bila diubah:** kembali ke flash membuat halaman Post-Test memakai dua mekanisme. Pesan Pre-Test dan halaman admin lain tetap flash. Catatan: blok pesan flash di bagian atas view `post-test-manager` dibiarkan (tidak mengirim apa pun lagi dari komponen ini, tetapi tetap menampilkan flash dari redirect bila ada).

## K10. Klik hapus pada modul yang dipakai soal aktif

- **Belum diputuskan:** instruksi 2.1 menyebut "saat diklik konfirmasinya menjelaskan ... sertakan tautan". `wire:confirm`/`confirm()` bawaan browser tidak bisa memuat tautan.
- **Bawaan yang dipakai:** tombol hanya mengirim toast `error` dari klien (alasan, jumlah soal, tautan "Buka Post-Test") tanpa permintaan ke server dan tanpa dialog; server tetap menolak bila dipaksa lewat `$wire.deleteModule` dengan toast yang sama.
- **Alasan:** "OK" pada dialog yang berkata "tidak bisa dihapus" membingungkan dan dialog tidak bisa memuat tautan.
- **Penyimpangan dari kata "Selesai bila" butir 2:** butir itu menyebut "konfirmasi"; implementasi memakai toast tanpa dialog. Maksudnya (alasan beserta tautan ke Post-Test, modul tidak terhapus) terpenuhi dan terbukti di Chromium, kata "konfirmasi"-nya tidak. **Pemilik cukup mengakui penyimpangan ini sebelum rilis**; bila menginginkan dialog literal, tambahkan `wire:confirm` dan biarkan tautan di toast hasil.
- **Dampak bila diubah:** `wire:confirm` saja: satu permintaan ke server dan tanpa tautan di dialog (tautan bisa tetap ada di toast hasil). Catatan: tombol yang diblokir mengikuti hitungan saat halaman dimuat; bila admin lain baru mengosongkan modul itu, muat ulang halaman (server tetap menjadi penentu).

## K11. Kuota manual saat arsip dan pulihkan

- **Belum diputuskan:** nasib kuota manual per UK yang melebihi pool aktif setelah arsip.
- **Bawaan yang dipakai:** `pruneStaleQuotas()` dipanggil setelah arsip sehingga kuota yang melebihi pool aktif dihapus (konsisten dengan hapus dan pindah soal); pulihkan tidak mengembalikan kuota yang sudah dihapus.
- **Alasan:** tampilan "manual/otomatis" tetap jujur; `moduleQuotaPlan()` sudah jatuh ke otomatis untuk kuota yang tidak valid.
- **Catatan (tinjauan B-5):** akibatnya Arsipkan lalu Pulihkan **tidak** bolak-balik utuh: kuota manual 8 pada UK berisi 14 soal hilang bila 7 soal diarsipkan, dan sesudah 7 soal dipulihkan kuotanya menjadi otomatis (10), bukan 8. Tidak ada riwayat nilai yang berubah. Dibiarkan karena konsisten dengan hapus dan pindah soal dan dengan `docs/SPEK-BANK-SOAL-PER-UK.md` bagian 7 butir 8; `moduleQuotaPlan()` sudah menjatuhkan kuota tak valid ke otomatis, jadi tidak memanggil `pruneStaleQuotas()` saat arsip juga aman dan membuat arsip-lalu-pulihkan tanpa kehilangan (usulan bila pemilik menginginkannya).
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
- **Bawaan yang dipakai:** `docs/paket-e/` (preseden L-8): `L10-HAPUS-MODUL-DAN-ARSIP-SOAL.md`, `USULAN-KEPUTUSAN-L10.md`, `L10-LATIHAN-MIGRASI.md`; bagian 7 ditambahkan ke `docs/SPEK-BANK-SOAL-PER-UK.md`; harness Playwright di `docs/paket-e/harness-l10/` (skrip dan data contoh; tanpa tangkapan layar). Skrip bernama `ui-l10.cjs`: `package.json` repo bertipe `module`, sehingga berkas `.js` dengan `require` gagal dengan `ReferenceError: require is not defined in ES module scope` (preseden harness lain di `docs/` memakai `.cjs`).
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

## K20. Percobaan ulang transaksi arsip saat kebuntuan

- **Belum diputuskan:** Arsipkan dan Pulihkan massal berjalan dalam satu transaksi (UPDATE banyak baris soal). Balapan nyata dua sampai tiga proses PHP (tinjauan data) menunjukkan transaksi itu bisa berpapasan dengan peserta yang sedang memulai percobaan (snapshot soal mengunci baris soal yang sama) dan basis data membatalkan salah satunya (SQLSTATE 40001/1213): pada beban jenuh buatan (aksi beruntun tanpa jeda) 12 sampai 62 kegagalan dalam 100 sampai 150 putaran, di MariaDB maupun MySQL 8. Peluang pada aksi admin yang nyata sangat kecil (jendela beberapa milidetik), tetapi gagalnya berarti 500 bagi admin atau peserta.
- **Bawaan yang dipakai:** `DB::transaction(..., 3)` pada Arsipkan dan Pulihkan. Transaksi yang dibatalkan kebuntuan dibatalkan utuh (diverifikasi: tidak ada percobaan tanpa snapshot, tidak ada soal terarsip separuh), jadi mengulang aman; setelah tiga kali gagal galatnya dilempar apa adanya.
- **Alasan:** satu parameter, tanpa kode baru, tanpa mengubah urutan kunci.
- **Tidak dikerjakan:** `PostTestPlayer::startAttempt` (sisi peserta) tidak diberi percobaan ulang yang sama; polanya sudah ada pada kode lama (UPDATE massal lain seperti pindah UK) dan di luar cakupan L-10. Tidak dibandingkan langsung dengan `main` (unverified).
- **Dampak bila diubah:** tanpa percobaan ulang, kebuntuan langka menjadi galat 500 yang bisa diulang admin dengan menekan tombol lagi.

## K21. Hapus soal arsip selama percobaan berjalan

- **Belum diputuskan:** `isUsedInCompletedAttempt` hanya melihat percobaan SELESAI (aturan lama, tidak boleh berubah), sehingga soal arsip yang hanya ada di snapshot percobaan yang sedang berjalan bisa dihapus dan barisnya hilang dari snapshot itu (cascade): soal dan total poin percobaan berjalan berubah di tengah ujian. Jalur Arsipkan lalu Hapus adalah tambahan L-10.
- **Bawaan yang dipakai:** `PostTestQuestion::usedInRunningAttempts()` (snapshot atau jawaban pada percobaan yang `completed_at`-nya NULL) menolak `deleteQuestion` untuk soal **arsip** dengan toast, dan tab Arsip menampilkan "Sedang dikerjakan" sebagai ganti tombol Hapus. Soal aktif tidak berubah (K6). `isUsedInCompletedAttempt` tidak disentuh.
- **Alasan:** percobaan yang sedang berjalan tidak boleh berubah (instruksi 2.5 butir 4) dan penolakan hanya mengenai jalur baru. Soal arsip tidak diundi lagi, jadi tidak ada percobaan baru yang memuatnya antara cek dan hapus.
- **Batasan:** percobaan yang ditinggalkan peserta tanpa pernah dikirim (tanpa batas waktu) menahan hapus soalnya selamanya; soalnya tetap aman di arsip dan tidak diundi, hanya tidak bisa dihapus.
- **Dampak bila diubah:** tanpa penolakan, admin bisa tanpa sengaja mengubah ujian yang sedang berjalan lewat Hapus.

## K22. Waktu CI dan jumlah `migrate:fresh` di tes migrasi

- **Belum diputuskan:** `ArsipSoalMigrasiTest` memuat lima tes ber-DDL yang memulihkan skema dengan `migrate:fresh` (sekitar 64 detik di MySQL 8 sandbox di bawah beban). `docs/paket-d/D8-BUKTI-CI.md` mencatat job tes sudah 9m48s dari batas 10 menit pada `c6300d5`.
- **Bawaan yang dipakai:** jumlah `migrate:fresh` tidak ditambah (skenario baru dilipat ke tes yang sudah ada) dan tidak dikurangi. `origin/main` terbaru sudah menaikkan batas menjadi 20 menit (#58) dan CI PR memakai berkas workflow dari hasil gabungan dengan `main`; aman bila PR dibuat atau digabung terhadap `main` terbaru. `ArsipSoalKebuntuanTest` tidak memakai `migrate:fresh` (membersihkan tabelnya sendiri).
- **Alasan:** pemulihan skema dengan `migrate:fresh` adalah pola yang sudah ada (tes FMS) dan paling sulit salah; pemulihan yang lebih murah (`up()` ditambah mengosongkan tabel) mudah meninggalkan data basi bagi tes berikutnya.
- **Dampak bila diubah:** tes migrasi lebih cepat sekitar setengah menit, dengan risiko pencemaran antar-tes.

## K23. Temuan tinjauan yang sengaja tidak diperbaiki

| Temuan | Alasan |
|---|---|
| R3 (konfirmasi vs toast) | K10: penyimpangan sudah dicatat dan terbukti berfungsi; menunggu pengakuan pemilik |
| R8 (`PreTestManager` tanpa `hydrate()`) | pra-ada dan di luar L-10; dicatat di K12 dan K17 sebagai tindak lanjut bersama Arsipkan Pre-Test |
| R9 (soal aktif di percobaan berjalan ikut terhapus bila dihapus) | aturan lama yang dikunci tes lama (K6) |
| B-5 (kuota manual tidak kembali) | K11: perilaku sesuai spesifikasi; opsi alternatif dicatat |
| B-7 (skrip mutasi peninjau lain menimpa salinan kerja) | masalah proses orkestrasi, bukan kode L-10 |
| UI-8 sebagian (saran Arsipkan pada soal terkunci hanya di atribut `title`; kontras "Terkunci") | tombol Arsipkan tampil di sebelah ikon terkunci dan teks kontras rendah "Terkunci" pra-ada; bagian yang kecil dan jelas (aria-pressed, nama kotak centang, kontras hitungan arsip) sudah diperbaiki |
| UI-10 (label Inggris tersisa di kartu modul), UI-11 (Sortable dari CDN) | pra-ada, bukan L-10; tindak lanjut terpisah |
