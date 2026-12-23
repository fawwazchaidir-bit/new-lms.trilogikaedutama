# Usulan keputusan L-9: perpanjangan peserta web dan teks masa akses

Dokumen pendamping `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`. Lanjutan `docs/paket-e/USULAN-KEPUTUSAN-L8.md` (U-1 sampai U-11), yang keputusan pemiliknya (730 hari; panggilan ulang tidak memperpanjang; enrollment lama tidak diubah; bawaan tanpa batas) dipakai apa adanya dan tidak dibuka lagi. Keputusan pemilik 22 Des 2026 (U-7, instruksi resmi L-9): peserta web memperpanjang di LMS saja, dengan harga dan aturan masa akses LMS; web tidak menjual perpanjangan. Di bawah ini hal yang sudah ditutup oleh keputusan itu, yang masih terbuka, dan yang timbul saat melaksanakannya. Untuk tiap butir tertulis pilihan bawaan yang SUDAH dipakai (yang paling konservatif), alasannya, dan dampaknya bila diubah. Tidak ada yang menghalangi rilis kode L-9; satu butir (L9-U13) sebaiknya dikonfirmasi pemilik SEBELUM rilis karena mengubah perilaku pembeli LMS biasa pada kursus gratis berbatas.

Aturan L-9: tidak ada kode uang (`CheckoutService`, `Transaction`, `TransactionCode`), model `Enrollment`, kode FMS, kontrak final, migrasi, atau konfigurasi yang diubah. Butir yang membutuhkan salah satunya ditulis di sini, tidak dikerjakan.

| ID | Judul | Status | Perlu dijawab sebelum 730 diisi? |
|---|---|---|---|
| L9-U1 | Kalimat email pendaftaran untuk akses berbatas dan tanpa batas | **SELESAI** (kalimat ditetapkan instruksi resmi 3.3) | tidak |
| L9-U2 | Kursus tanpa durasi dan peserta web berbatas 730 hari (lanjutan U-11) | **SELESAI** (`Course::renewableInLms()`) | tidak lagi; SQL pemeriksaan tetap prasyarat ops |
| L9-U3 | Harga dan durasi perpanjangan peserta web | **DIPUTUSKAN pemilik** (U-7, 22 Des 2026) | tidak |
| L9-U4 | Peserta web yang membayar ulang sesudah akses habis (lanjutan U-2) | dipertahankan (di luar lingkup; SOP admin) | **ya** (SOP; jalur yang ada sudah cukup) |
| L9-U5 | Teks umum halaman program dan kalimat "sejak pembelian" bagi peserta berbatas | dipertahankan | tidak |
| L9-U6 | Pengingat 30 hari: jadwal cron dan pengingat "sudah habis" | dipertahankan (tugas ops) | tidak, tetapi **ada tenggat** (Nov 2027) |
| L9-U7 | Usulan penyesuaian kontrak final | dipertahankan | tidak |
| L9-U8 | Tombol "Perpanjang akses" mati untuk kursus yang tidak terbit | **SELESAI** | tidak |
| L9-U9 | Email konfirmasi tanggal baru setelah perpanjangan | dipertahankan | tidak |
| L9-U10 | Kalimat email pendaftaran untuk kursus yang tidak dapat diperpanjang di LMS | BARU (penyesuaian atas kalimat resmi) | tidak |
| L9-U11 | Transaksi perpanjangan yang sudah menunggu pembayaran sebelum durasi kursus dikosongkan | BARU (dijaga di halaman admin kursus; sisa risiko hanya di kode uang) | disarankan (SQL nomor 3 dokumen L-9 bagian 7) |
| L9-U12 | Kebijakan bundel yang memuat kursus yang tidak dapat diperpanjang | BARU | tidak |
| L9-U13 | Kursus gratis berbatas tidak lagi bisa memperpanjang atau bergabung ulang sendiri | BARU | **ya, sebelum rilis** (konfirmasi pemilik) |
| L9-U14 | `ADMIN_WHATSAPP` kosong membuat teks "hubungi admin" tanpa jalur kontak | BARU (tugas pemilik) | **ya** (isi nomor) |

## L9-U1. Kalimat email pendaftaran untuk akses berbatas dan tanpa batas

- **Status:** SELESAI. Kalimat persisnya ditetapkan instruksi resmi L-9 bagian 3.3 dan dikerjakan di `NewEnrollmentNotification::accessLine`.
- **Belum diputuskan:** (ditutup) kalimat persis di email pendaftaran setelah "Akses selamanya" diganti (menutup prasyarat keras U-6 dari L-8). Sisa yang masih bisa disesuaikan: tanggal tanpa jam, dan 730 hari bukan dua tahun kalender (di bawah).
- **Bawaan yang dipakai:** `expires_at` terisi dan kursus dapat diperpanjang di LMS: "Akses ke semua materi kursus sampai {d F Y}. Perpanjangan tersedia di LMS menjelang masa akses berakhir." (hari kalender WIB tanpa jam). `expires_at` kosong: "Akses ke semua materi kursus tanpa batas waktu." Kursus yang tidak dapat diperpanjang: lihat L9-U10. Jaminan "byte-identik dengan view lama" untuk akses tanpa batas dari tahap 1 dilepas, karena instruksi resmi mengganti kalimat itu.
- **Alasan:** menghilangkan klaim keliru kepada peserta berbatas (peserta web 730 hari, pembeli LMS 365 hari, admin yang memilih tanggal) dan kalimat "selamanya" bagi yang tanpa batas. Tanggal tanpa jam konsisten dengan semua teks tanggal lain di LMS. Tanggal diambil dari enrollment yang dimuat ulang saat email dibuat, jadi sama dengan yang dilihat peserta di kelas.
- **Terukur (peninjau tahap 1):** akses habis pada INSTAN `expires_at`, bukan akhir hari, sedangkan email hanya memuat tanggalnya. Contoh: `expires_at` 2028-12-20 17:00 UTC (21 Des 00.00 WIB) tampil "sampai 21 Desember 2028", padahal peserta tidak punya satu menit pun akses pada tanggal itu (selisih paling banyak satu hari, konsisten dengan teks tanggal lain di LMS). Karena 730 hari bukan dua tahun kalender, pendaftaran 21 Des 2026 tampil "sampai 20 Desember 2028" (2028 kabisat): mengubah ke `addYears(2)` adalah keputusan L-8, bukan L-9; samakan kalimat di situs web utama.
- **Dampak bila diubah:** menambah jam ("sampai 21 Desember 2028 pukul 01.00 WIB") lebih tepat tetapi mengubah `accessLine` dan tes kalimatnya (`EmailPendaftaranMasaAksesTest`, `TanggalMasaAksesHariWibTest`); perubahan kecil.

## L9-U2. Kursus tanpa durasi dan peserta web berbatas 730 hari (lanjutan U-11)

- **Status:** SELESAI. Diselesaikan oleh `Course::renewableInLms()` (instruksi resmi L-9 3.1 dan 2.2); U-11 dari L-8 ikut tertutup.
- **Belum diputuskan:** (ditutup) apakah kursus yang tidak punya `access_duration_days` (NULL atau 0) bisa menjadikan peserta web berbatas tanpa batas lewat pembelian "perpanjangan".
- **Bawaan yang dipakai:** tidak pernah. Kursus tanpa durasi tidak dapat diperpanjang di LMS: tanpa tombol, teks "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." + tautan WhatsApp admin, checkout lewat URL dialihkan ke kelas dengan pesan yang sama (302, bukan 404, nol transaksi, `expires_at` tidak berubah), dan bundel yang akan melepas batas ditolak (L9-U12). Peserta web tetap mendapat 730 hari walau kursusnya tanpa durasi (keputusan pemilik 1 tidak membedakan kursus; `EnrollmentApiController` tidak dibaca ulang). SQL pemeriksaan (dokumen L-9 bagian 7, nomor 1) tetap prasyarat operasional: kursus yang dijual lewat web seharusnya `access_duration_days` = 365 (instruksi bagian 6; prasyarat kontrak FMS L-4).
- **Alasan:** akar masalahnya ada di `Enrollment::grantByPurchase` (`extendedExpiry` mengembalikan NULL bila durasi <= 0), yang dilarang disentuh; dicegah di sisi controller dan view sehingga checkout tidak lagi dapat dicapai oleh peserta berbatas pada kursus seperti itu.
- **Sisa:** teks UMUM halaman program kursus tanpa durasi ("Akses tanpa batas waktu", FAQ "tanpa batas waktu setelah pembelian") tetap tampil bagi peserta berbatas pada kursus itu; itu diteruskan ke L9-U5. Transaksi yang sudah menunggu pembayaran: L9-U11.
- **Dampak bila diubah:** (a) kursus tanpa durasi = tanpa batas bagi web juga (`grantAccess` membaca `courses.access_duration_days`): kode kecil dan tes baru, tanpa migrasi; (b) tetap seperti sekarang (bawaan).

## L9-U3. Harga dan durasi perpanjangan peserta web

- **Status:** DIPUTUSKAN pemilik, U-7, 22 Des 2026.
- **Belum diputuskan:** (ditutup) apakah peserta web berbatas membayar harga dan mendapat durasi yang sama dengan pembeli LMS saat memperpanjang.
- **Bawaan yang dipakai:** (= keputusan pemilik) perpanjangan memakai harga LMS (`courses.price`) dan aturan masa akses LMS (`courses.access_duration_days`, saat ini 365 hari), dihitung dari tanggal habis (di dalam jendela) atau dari tanggal bayar (sesudah habis; E17). Bukan 730 hari. Web utama tidak menjual perpanjangan; pertanyaan perpanjangan diarahkan ke halaman kursus LMS (`docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` §9.5). Tanpa potongan khusus; admin dapat memberi potongan lewat kode promo yang sudah ada.
- **Alasan:** keputusan pemilik. Penjualannya adalah penjualan checkout LMS biasa, jadi masuk outbox FMS lewat `lms-sales` (`kind=sale`, `source=lms_checkout`; dikunci tes).
- **Dampak bila diubah:** potongan atau durasi khusus (mis. perpanjangan 730 hari, atau harga khusus peserta web) membutuhkan penanda asal enrollment (migrasi) dan perubahan di `CheckoutService`/`grantByPurchase` beserta tes D3; di luar L-9 (instruksi bagian 4).

## L9-U4. Peserta web yang membayar ulang sesudah akses habis (lanjutan U-2)

- **Status:** dipertahankan; di luar lingkup L-9 (instruksi bagian 4: SOP admin, perbaikan sistem sebelum 2028).
- **Belum diputuskan:** SOP bagi pembeli di web utama yang membayar lagi setelah aksesnya habis dan admin web memanggil `/enroll` lagi.
- **Bawaan yang dipakai:** `/enroll` ulang sesudah habis tetap tidak memulihkan akses (keputusan pemilik 2), mengembalikan sukses, dan menulis satu log `notice` "masa aksesnya sudah habis" (hanya `enrollment_id` dan `course_id`). SOP: arahkan pembeli ke checkout LMS (jalur sah; terukur: sekarang + 365 hari dan akses pulih), atau admin mengubah "Akses s.d." lewat Admin, Manual Enrollment. Operator menemukan kasusnya dengan mencari log tersebut. Sejak keputusan U-7, pertanyaan perpanjangan peserta web memang diarahkan ke LMS, jadi `/enroll` tinggal jalur pendaftaran awal.
- **Alasan:** tanpa `payment_ref` yang tersimpan, `/enroll` tidak bisa membedakan retry dari pembelian baru.
- **Dampak bila diubah:** (a) env `WEB_ENROLL_RESTART_EXPIRED` yang memulihkan akses pada `/enroll` ulang: risiko akses dobel pada retry; (b) menyimpan `payment_ref` untuk membedakan pembayaran baru: butuh migrasi dan perubahan kontrak respons.

## L9-U5. Teks umum halaman program dan kalimat "sejak pembelian" bagi peserta berbatas

- **Status:** dipertahankan.
- **Belum diputuskan:** apakah halaman program dan layar pembayaran menyesuaikan butir akses ketika pengunjungnya peserta berbatas.
- **Bawaan yang dipakai:** tidak diubah. Kartu dan FAQ menyebut aturan PEMBELIAN ("Akses materi 12 bulan", "Masa akses kelas 12 bulan sejak pembelian", atau "tanpa batas waktu" untuk kursus tanpa durasi); batas peserta sendiri ditampilkan di dasbor, halaman kelas, dan banner halaman program. Untuk peserta yang hanya melihat tautan admin (kursus tidak dapat diperpanjang), kartu promo, tenggat, aturan "12 bulan sejak pembelian", dan catatan beli di kartu disembunyikan.
- **Alasan:** perubahan menyentuh `ProgramPage`, `ProgramClaims`, tiga view, dan banyak tes tampilan; kalimat itu benar bagi calon pembeli. Tes mengunci teks calon pembeli.
- **Terukur:** bagi peserta web ada ketidakcocokan ("12 bulan" padahal batas peserta ini 24 bulan; "tanpa batas waktu" pada kursus tanpa durasi, lihat L9-U2). Layar pembayaran perpanjangan di dalam jendela menulis "Akses 12 bulan sejak pembelian", padahal masa akses baru dihitung dari tanggal habis lama (beli hari ke-701, hasilnya 20 Des 2029: sekitar 13 bulan sejak pembelian). Teks hanya mengurangi janji (tidak merugikan pembeli).
- **Dampak bila diubah:** butir akses bagi peserta berbatas menjadi "Akses kelas Anda berlaku sampai {tanggal}" dan kalimat layar pembayaran perpanjangan menjadi netral (mis. "Akses diperpanjang 12 bulan dari tanggal habis"); perkiraan 1 hari kerja ditambah tes tampilan; tes yang mengunci keadaan sekarang ada di `PesertaWebPerpanjanganLmsTest` dan `TeksMasaAksesPenjagaTest`.

## L9-U6. Pengingat 30 hari: jadwal cron dan pengingat "sudah habis"

- **Status:** dipertahankan; menjadwalkan cron adalah tugas ops (instruksi bagian 4 dan 6).
- **Belum diputuskan:** apakah dan kapan `enrollments:remind-expiring` dijadwalkan, dan apakah ada pengingat setelah akses habis.
- **Bawaan yang dipakai:** peserta web berbatas ikut diingatkan; kursus yang tidak dapat diperpanjang mendapat email berisi tautan admin, bukan tombol checkout. Perintah **TIDAK dijadwalkan di kode** (tidak ada di `routes/console.php`); `docs/ops/CRON-CPANEL.md` bagian 11 memuat baris cron yang disarankan (`41 3 * * *`, tanpa `flock`) yang tidak dipasang oleh PR ini. Pasang paling lambat **Nov 2027** (pembeli LMS sejak Jan 2027 mulai habis sekitar Des 2027) dengan `--dry-run` dulu, dan pasti sebelum 20 Nov 2028 (peserta web yang mendaftar Des 2026). Tidak ada pengingat "sudah habis".
- **Alasan:** `schedule:run` LMS belum dipasang; menambah entri scheduler mengubah perilaku saat dipasang dan menyentuh bagian 7 dokumen cron yang dikunci tes (`ProgramFlyerDocsAccuracyTest`).
- **Batasan pra-ada yang ikut terbawa (E17, tidak diubah):** `ExpiringAccessReminderNotification` memuat ulang enrollment saat worker jalan. Bila `expires_at` menjadi NULL atau enrollment diperpanjang di antara klaim cron dan eksekusi worker, job gagal tanpa email atau emailnya menyebut tanggal yang sudah berubah. Perbaikannya: lewati bila `expires_at` kosong atau di luar jendela, di kode E17.
- **Dampak bila diubah:** tambah ke `routes/console.php` beserta pembaruan bagian 7 dan tes dokumen; pengingat "sudah habis" butuh notifikasi baru dan penanda idempotensi (kolom baru, migrasi).

## L9-U7. Usulan penyesuaian kontrak final

- **Status:** dipertahankan.
- **Belum diputuskan:** apakah empat kalimat usang di `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` diganti lewat versi kontrak baru.
- **Bawaan yang dipakai:** kontrak TIDAK diedit (final, dikunci dengan hash). Empat kalimat (kontrak v1.1: baris 31 "akses tanpa batas", 179 "tugas terpisah", 208 "tidak dikerjakan sebelum ...", 240 "Masih terbuka butir 4") dan kalimat penggantinya ditulis di dokumen L-9 bagian 9; usulan kalimat baris 31 dan 179 sudah memuat keputusan perpanjangan di LMS.
- **Alasan:** larangan keras. Dampak praktis bagi feed `lms-sales` nol (peserta web tidak masuk feed lewat `/enroll`; perpanjangannya masuk seperti penjualan LMS lain).
- **Dampak bila diubah:** bila pemilik setuju, terbitkan versi kontrak baru dengan hash baru; kalimatnya siap pakai.

## L9-U8. Tombol "Perpanjang akses" mati untuk kursus yang tidak terbit

- **Status:** SELESAI (instruksi resmi L-9 2.1 dan 3.2).
- **Belum diputuskan:** (ditutup) nasib peserta berbatas pada kursus yang ditarik admin (draf) lalu aksesnya hampir habis atau sudah habis.
- **Bawaan yang dipakai:** tombol diganti teks "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." + tautan WhatsApp admin (tersembunyi bila `ADMIN_WHATSAPP` kosong). Checkout lewat URL: 302 ke kelas dengan pesan (bukan 404). Peserta yang aksesnya sudah habis pada kursus draf diantar ke dasbor (kartu kelasnya memuat teks dan tautan), bukan ke halaman program yang 404. Terukur sebelum perubahan: dasbor menampilkan "Perpanjang akses" menuju `/checkout/{slug}` yang 404 dan kelas dialihkan ke halaman program yang juga 404.
- **Alasan:** instruksi resmi; perilaku lama berujung 404.
- **Dampak bila diubah:** kebijakan kursus yang ditarik (misalnya mengaktifkan kembali penjualan perpanjangan) cukup mengubah `Course::renewableInLms()` (satu tempat).

## L9-U9. Email konfirmasi tanggal baru setelah perpanjangan

- **Status:** dipertahankan.
- **Belum diputuskan:** apakah peserta menerima email "akses diperpanjang sampai {tanggal}" setelah membeli perpanjangan.
- **Bawaan yang dipakai:** tidak ada email baru. Halaman sukses ("Akses berlaku s.d.") dan email invoice cukup; perpanjangan murni tidak mengirim email pendaftaran (status tidak berubah; dikunci tes).
- **Alasan:** email konfirmasi harus lewat `CheckoutService::notifyEnrollment` (kode uang), dilarang di L-9.
- **Dampak bila diubah:** kirim notifikasi baru pada jalur pembelian; memerlukan perubahan `CheckoutService` dan tes D3.

## L9-U10. Kalimat email pendaftaran untuk kursus yang tidak dapat diperpanjang di LMS

- **Status:** BARU. Penyesuaian atas kalimat resmi, dengan bukti.
- **Belum diputuskan:** kalimat resmi berakhir "Perpanjangan tersedia di LMS menjelang masa akses berakhir." Untuk kursus draf, gratis, atau tanpa lama akses kalimat itu tidak benar: tidak ada tombol perpanjangan dan checkout dialihkan ke admin.
- **Bawaan yang dipakai:** "Akses ke semua materi kursus sampai {d F Y}. Hubungi admin untuk perpanjangan." untuk enrollment berbatas pada kursus yang bukan `renewableInLms()`; kalimat resmi persis untuk kursus yang memenuhi syarat dan untuk akses tanpa batas ("tanpa batas waktu."). Pilihan paling konservatif: tidak menjanjikan fitur yang tidak ada.
- **Alasan:** instruksi resmi memperbolehkan penyesuaian dengan bukti (checkout peserta berbatas pada kursus seperti itu 302 ke kelas dengan pesan admin; terukur dan dikunci tes) dan mewajibkan pencatatannya sebagai usulan.
- **Dampak bila diubah:** satu cabang di `NewEnrollmentNotification::accessLine` dan satu kasus tes (`EmailPendaftaranMasaAksesTest`).

## L9-U11. Transaksi perpanjangan yang sudah menunggu pembayaran sebelum durasi kursus dikosongkan

- **Status:** BARU. Ditutup sebagian di kode (penjaga pengosongan di `CourseEdit`); sisa risiko hanya dapat ditutup di kode uang.
- **Belum diputuskan:** apa yang terjadi bila peserta berbatas membuat transaksi perpanjangan (kursus saat itu dapat diperpanjang), admin lalu mengosongkan `access_duration_days` kursus, dan transaksi baru dilunasi. Sisa yang masih terbuka: transaksi `expired` yang dilunasi webhook susulan, dan durasi yang dikosongkan lewat jalur selain halaman admin kursus (SQL langsung, impor).
- **Bawaan yang dipakai:** `/payment/{kode}` dan webhook melunasi transaksi yang sudah ada tanpa memeriksa kursusnya lagi, jadi `grantByPurchase` mengosongkan `expires_at` (terukur di MariaDB dan MySQL 8; dikunci tes). Karena satu-satunya penulis `courses.access_duration_days` adalah komponen admin `CourseEdit` (bukan kode uang), penjaganya di sana: menyimpan kursus dengan "Lama akses" dikosongkan DITOLAK selama ada transaksi `pending` yang masih hidup (dibuat paling lama 24 jam lalu, atau bertanda perlu tinjauan; aturan `CheckoutService::discardIfStale`) milik peserta berbatas pada kursus itu, langsung atau lewat bundel. Pembeli baru, peserta tanpa batas, `cancelled`, transaksi yang sudah lunas atau kedaluwarsa, mengganti angka, dan menyimpan kolom lain tidak terpengaruh. Petunjuk admin di `course-edit` menjelaskannya, dan SQL pemeriksaan transaksi `pending` pada kursus tanpa durasi tetap ada di dokumen L-9 bagian 7 (nomor 3).
- **Alasan:** versi awal usulan ini menyatakan "tidak dapat ditutup tanpa `CheckoutService` atau `Enrollment::grantByPurchase`". Itu hanya benar untuk menjaga di sisi pelunasan; di sisi penulis durasi penjaga bisa dipasang tanpa menyentuh kode uang, dan tinjauan ketahanan membuktikannya (peserta web hari 701, transaksi `pending`, durasi dikosongkan, lunas: `expires_at` NULL). Batas 24 jam sama dengan pembuangan transaksi basi di checkout, supaya baris `pending` lama yang tidak pernah dibuka lagi tidak menahan admin selamanya.
- **Dampak bila diubah:** (a) menutup sisa risiko: penjaga di `grantByPurchase` (durasi <= 0 pada baris yang berbatas = pertahankan batas lama atau tolak) beserta tes D3; di luar L-9; (b) bila admin kerap terhalang oleh transaksi basi, perpanjang atau persempit definisi "masih hidup" di `CourseEdit::clearsAccessDurationWithLiveRenewals()` (satu kueri) dan tes `KosongkanLamaAksesKursusTest`.

## L9-U12. Kebijakan bundel yang memuat kursus yang tidak dapat diperpanjang

- **Status:** BARU.
- **Belum diputuskan:** bundel memanggil `grantByPurchase` untuk setiap kursus, jadi bundel adalah jalur lain menuju perpanjangan (atau, pada kursus tanpa durasi, menuju akses tanpa batas). Instruksi resmi menyebut "bundel yang relevan" tanpa merinci.
- **Bawaan yang dipakai:** `CheckoutController::showBundle` menolak bundel (302 ke kelas kursus penghalang dengan "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan.", nol transaksi, `expires_at` tidak berubah) bila peserta berbatas pada salah satu kursus bundel yang bukan `renewableInLms()` akan DIPERPANJANG (di jendela perpanjangan atau sudah habis) atau DILEPAS batasnya (lama akses <= 0, juga di luar jendela). Di luar jendela dengan lama akses > 0 bundel tetap boleh (aturan E17 untuk semua pembeli, dibayar lewat harga bundel). Pembeli baru dan peserta tanpa batas tidak terpengaruh. Matriks terukur di MariaDB dan MySQL 8 (dokumen L-9 bagian 3.3).
- **Alasan:** konservatif terhadap akses tanpa batas atau gratis dan terhadap "memproses perpanjangan" pada kursus yang syaratnya tidak terpenuhi, tanpa menyentuh `CheckoutService`.
- **Dampak bila diubah:** (a) blokir hanya lama akses <= 0 (kursus draf dan gratis boleh diperpanjang lewat bundel yang dibayar): ubah satu kondisi di `showBundle` dan matriks tes; (b) tidak memblokir sama sekali: kursus tanpa durasi dapat menjadi tanpa batas lewat bundel. Dua kerugian bawaan: peserta yang hanya ingin membeli kursus lain lewat bundel melihat pesan "hubungi admin" tanpa penjelasan bahwa bundelnya penyebab (membeli kursus tunggal tetap bisa), dan pada kursus tanpa durasi di luar jendela pesannya berbunyi "Masa akses Anda berakhir {tanggal}" walau akses baru habis berbulan-bulan lagi (kalimat yang sama dipakai di semua tempat; pesan khusus untuk kasus itu satu cabang di `showBundle` bila pemilik menginginkannya).
- **Berlaku bagi semua pembeli berbatas, bukan hanya peserta web:** penolakan bundel mengenai pembeli LMS biasa yang punya enrollment berbatas pada kursus gratis atau draf di dalam bundel, walau bundelnya memuat kursus berbayar yang sah dibeli. Dipertahankan sesuai bacaan literal instruksi 2.3 dan 3.2 ("jalur bundel bila relevan"); konfirmasi pemilik sebelum rilis dengan L9-U13.

## L9-U13. Kursus gratis berbatas tidak lagi bisa memperpanjang atau bergabung ulang sendiri

- **Status:** BARU. Akibat langsung instruksi resmi 2.3 dan 3.2.
- **Belum diputuskan:** sebelum L-9, checkout kursus gratis (`price` <= 0) bagi peserta berbatas di jendela atau sesudah habis memanggil `handleFreeEnrollment` yang memperpanjang +365 hari tanpa bayar (terukur). Instruksi resmi menyatakan kursus gratis tidak dapat diperpanjang di LMS dan checkout tidak memberi akses gratis. Pembeli LMS biasa pada kursus gratis berbatas ikut terkena (instruksi bagian 5 butir 5 meminta pembeli LMS biasa tidak berubah): **minta konfirmasi pemilik sebelum rilis** bahwa dampak ini dikehendaki.
- **Bawaan yang dipakai:** sesuai instruksi: tanpa tombol, teks + tautan admin, checkout dialihkan ke kelas dengan pesan. Berlaku untuk SEMUA peserta berbatas pada kursus gratis, bukan hanya peserta web (terkunci tes `test_pembeli_lms_biasa_berbatas_pada_kursus_gratis_...`). Enrollment `cancelled` tetap bisa bergabung ulang (bukan peserta); pembeli baru tetap bergabung. SOP admin: Manual Enrollment, kolom "Akses s.d.".
- **Alasan:** bacaan literal instruksi; perpanjangan gratis berulang pada kursus gratis dianggap akses gratis yang tidak diinginkan.
- **Dampak bila diubah:** bila pemilik ingin kursus gratis tetap memperpanjang sendiri, `Course::renewableInLms()` perlu dua varian atau satu cabang untuk `price` <= 0 (satu baris), ditambah matriks tes.

## L9-U14. `ADMIN_WHATSAPP` kosong membuat teks "hubungi admin" tanpa jalur kontak

- **Status:** BARU. Tugas pemilik, bukan keputusan kode.
- **Belum diputuskan:** nomor WhatsApp admin (`ADMIN_WHATSAPP` / `program_pages.admin_whatsapp`) belum tentu terisi di produksi.
- **Bawaan yang dipakai:** tautan WhatsApp tersembunyi bila nomor kosong (instruksi 3.2; tidak diganti nomor tiruan). Peserta pada kursus yang tidak dapat diperpanjang hanya melihat teks "Hubungi admin untuk perpanjangan." tanpa tombol; email pengingat dan email pendaftaran tetap punya alamat dukungan di footer. Tugas pemilik: isi `ADMIN_WHATSAPP` SEBELUM `WEB_ENROLL_ACCESS_DAYS=730` dinyalakan, berawalan kode negara (`62812...`; `wa.me` menolak nomor berawalan 0 dan `ProgramContent::whatsappUrl` tidak menormalkan) (dokumen L-9 bagian 8). Dengan nomor kosong kartu dan bar ponsel pada kursus yang tidak dapat diperpanjang menampilkan harga tanpa tombol apa pun, hanya banner teks.
- **Alasan:** tanpa nomor tidak ada jalur kontak yang aman untuk dipakai; menambah nomor bawaan di kode akan menampilkan nomor yang keliru.
- **Dampak bila diubah:** jalur kontak lain (mis. alamat email dukungan sebagai tautan `mailto:`) cukup satu cabang di `AccessRenewal::adminUrl` dan di view; tidak dikerjakan karena instruksi menyebut WhatsApp.
