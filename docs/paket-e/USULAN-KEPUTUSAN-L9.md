# Usulan keputusan L-9: perpanjangan peserta web dan teks masa akses

Dokumen pendamping `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`. Lanjutan `docs/paket-e/USULAN-KEPUTUSAN-L8.md` (U-1 sampai U-11), yang keputusan pemiliknya (730 hari; panggilan ulang tidak memperpanjang; enrollment lama tidak diubah; bawaan tanpa batas) dipakai apa adanya dan tidak dibuka lagi. Di bawah ini hal yang belum diputuskan atau yang timbul saat mengerjakan L-9. Untuk tiap butir tertulis pilihan bawaan yang SUDAH dipakai (yang paling konservatif), alasannya, dan dampaknya bila diubah. Tidak ada yang menghalangi rilis kode L-9.

Aturan L-9: tidak ada kode uang (`CheckoutService`, `Transaction`, `TransactionCode`), model `Enrollment`, kode FMS, kontrak final, migrasi, atau konfigurasi yang diubah. Butir yang membutuhkan salah satunya ditulis di sini, tidak dikerjakan.

| ID | Judul | Perlu dijawab sebelum 730 diisi? |
|---|---|---|
| L9-U1 | Kalimat email pendaftaran untuk akses berbatas dan tanpa batas | tidak (sudah dikerjakan; bisa disesuaikan) |
| L9-U2 | Kursus tanpa durasi dan peserta web berbatas 730 hari (lanjutan U-11) | **ya** (syarat operasional: isi durasi semua kursus web) |
| L9-U3 | Harga dan durasi perpanjangan peserta web | disarankan |
| L9-U4 | Peserta web yang membayar ulang sesudah akses habis (lanjutan U-2) | **ya** (SOP; jalur yang ada sudah cukup) |
| L9-U5 | Teks umum halaman program bagi peserta yang sudah berbatas | tidak |
| L9-U6 | Pengingat 30 hari: jadwal cron dan pengingat "sudah habis" | tidak, tetapi **ada tenggat** (akhir Okt 2027) |
| L9-U7 | Usulan penyesuaian kontrak final | tidak |
| L9-U8 | Tombol "Perpanjang akses" mati untuk kursus yang tidak terbit | tidak |
| L9-U9 | Email konfirmasi tanggal baru setelah perpanjangan | tidak |

## L9-U1. Kalimat email pendaftaran untuk akses berbatas dan tanpa batas

- **Belum diputuskan:** kalimat persis di email pendaftaran setelah "Akses selamanya" diganti (menutup prasyarat keras U-6 dari L-8).
- **Bawaan yang dipakai:** bila `expires_at` terisi: "Akses ke semua materi kursus sampai {d F Y}" (hari kalender WIB tanpa jam, pola yang sama dengan email pengingat, halaman kelas, dan dasbor). Bila `expires_at` kosong: kalimat lama "Akses selamanya ke semua materi kursus" persis, byte-demi-byte.
- **Alasan:** menghilangkan klaim keliru kepada peserta berbatas (peserta web 730 hari, pembeli LMS 365 hari, admin yang memilih tanggal) tanpa mengubah mode bawaan, tes lama, pengiriman, atau antrean. Tanggal tanpa jam konsisten dengan semua teks tanggal lain di LMS. Tanggal diambil dari enrollment yang dimuat ulang saat email dibuat, jadi sama dengan yang dilihat peserta di kelas.
- **Terukur (peninjau):** akses habis pada INSTAN `expires_at`, bukan akhir hari, sedangkan email hanya memuat tanggalnya. Contoh: `expires_at` 2028-12-20 17:00 UTC (21 Des 00.00 WIB) tampil "sampai 21 Desember 2028", padahal peserta tidak punya satu menit pun akses pada tanggal itu; peserta web yang mendaftar 09.00 WIB mendapat "sampai 20 Desember 2028" tetapi akses berakhir 09.00 hari itu (selisih paling banyak satu hari, konsisten dengan teks tanggal lain di LMS). Kata kerjanya juga berbeda dari email pengingat ("berakhir pada {tanggal}") dan dasbor ("s.d."). Bulan Indonesia mengikuti locale aplikasi yang DIKUNCI `id` di `config/app.php` (tanpa penyematan locale lagi di notifikasi: konsisten dengan semua teks tanggal lain). Karena 730 hari bukan dua tahun kalender, pendaftaran 21 Des 2026 tampil "sampai 20 Desember 2028" (2028 kabisat): mengubah ke `addYears(2)` adalah keputusan L-8, bukan L-9; samakan kalimat di situs web utama.
- **Dampak bila diubah:** (a) kalimat netral tanpa tanggal ("selama masa akses Anda"): lebih aman bila tanggal bisa berubah antara pengiriman dan pembacaan, tetapi kurang informatif; (b) menambah jam ("sampai 21 Desember 2028 pukul 01.00 WIB"): lebih tepat, karena akses berakhir pada instan `expires_at` dan "sampai 21 Desember" bisa dibaca sepanjang hari itu (selisih paling banyak satu hari, konsisten dengan teks lain di LMS); (c) mengganti kalimat tanpa batas ("selamanya") dengan "tanpa batas waktu": tidak ada tes lama yang memuat kalimat itu, tetapi keluaran akses tanpa batas bukan lagi byte-identik dan `EmailPendaftaranMasaAksesTest` serta `TeksMasaAksesPenjagaTest` ikut diubah. Semuanya perubahan kecil di `NewEnrollmentNotification::accessLine` dan view.

## L9-U2. Kursus tanpa durasi dan peserta web berbatas 730 hari (lanjutan U-11)

- **Belum diputuskan:** apakah kursus yang tidak punya `access_duration_days` (NULL atau 0) tetap membatasi peserta web 730 hari, dan apa yang terjadi saat peserta itu membeli perpanjangan.
- **Bawaan yang dipakai:** tidak ada perubahan kode. Syarat operasional: semua kursus terbit yang dijual lewat web punya `access_duration_days` (365) sebelum `WEB_ENROLL_ACCESS_DAYS` diisi; SQL pemeriksaannya ada di dokumen L-9 bagian 7. Tes `PesertaWebPerpanjanganLmsTest::test_kursus_tanpa_durasi_...` mengunci perilaku sekarang. Petunjuk admin di `course-edit` diperjelas.
- **Alasan:** memperbaiki akarnya (`EnrollmentApiController::grantAccess` membaca durasi kursus) menyimpang dari keputusan pemilik 1 ("730 untuk semua peserta web"); memperbaiki dari sisi pembelian berarti mengubah `Enrollment::grantByPurchase`, yang dilarang di L-9 (model dan kode uang).
- **Terukur:** peserta web pada kursus tanpa durasi mendapat 730 hari (lebih sedikit daripada pembeli LMS, yang tanpa batas); satu pembelian perpanjangan di jendela mengubah `expires_at` menjadi NULL (tanpa batas); halaman program kursus itu bagi peserta berbatas memuat banner "berlaku sampai {tanggal}" BERSAMAAN dengan butir "Akses tanpa batas waktu" (kontradiksi di halaman yang sama).
- **Klaim keliru bagi peserta itu (temuan peninjau):** bagi peserta web berbatas pada kursus tanpa durasi, halaman program menulis "Akses tanpa batas waktu" (butir manfaat, dan FAQ "tanpa batas waktu setelah pembelian") sejak hari ke-1, padahal akses mereka berakhir pada hari ke-730. Perbaikan teksnya tidak menyentuh kode uang atau model, tetapi menyentuh `ProgramPage`, `CourseController`, dan tiga view beserta tes tampilannya, jadi tidak dikerjakan di L-9 (lihat L9-U5). **Satu-satunya mitigasi sekarang adalah syarat operasional: SQL nomor 1 (dokumen L-9 bagian 7) harus kosong sebelum 730 diisi.** Keparahannya minor selama syarat itu dipenuhi.
- **Dampak bila diubah:** (a) kursus tanpa durasi = tanpa batas bagi web juga: `grantAccess` membaca `courses.access_duration_days`, kode kecil dan tes baru, tes `WebEnrollAccessModeOnTest` ditinjau, tanpa migrasi; (b) tetap seperti sekarang dengan syarat operasional di atas; (c) biarkan. Bila tidak dijawab, (b) berlaku.

## L9-U3. Harga dan durasi perpanjangan peserta web

- **Belum diputuskan:** apakah peserta web berbatas membayar harga dan mendapat durasi yang sama dengan pembeli LMS saat memperpanjang.
- **Bawaan yang dipakai:** perpanjangan memakai harga LMS (`courses.price`) dan durasi kursus (365), dihitung dari tanggal habis (di dalam jendela) atau dari sekarang (sesudah habis). Tanpa potongan loyalitas dan bukan 730 hari. Email pengingat tidak menyebut harga atau lama perpanjangan.
- **Alasan:** tidak ada kolom asal enrollment (tanpa migrasi), jadi peserta web tidak bisa dibedakan dari pembeli LMS; harga atau durasi khusus butuh `CheckoutService` atau `Enrollment::grantByPurchase` (kode uang dan model), dilarang di L-9. Admin dapat memberi potongan lewat kode promo yang sudah ada, tanpa kode.
- **Dampak bila diubah:** potongan atau durasi khusus (mis. perpanjangan 730 hari, atau harga khusus peserta web) membutuhkan penanda asal enrollment (migrasi) dan perubahan di `CheckoutService`/`grantByPurchase` beserta tes D3; di luar L-9.

## L9-U4. Peserta web yang membayar ulang sesudah akses habis (lanjutan U-2)

- **Belum diputuskan:** SOP bagi pembeli di web utama yang membayar lagi setelah aksesnya habis dan admin web memanggil `/enroll` lagi.
- **Bawaan yang dipakai:** `/enroll` ulang sesudah habis tetap tidak memulihkan akses (keputusan pemilik 2), mengembalikan sukses, dan menulis satu log `notice` "masa aksesnya sudah habis" (hanya `enrollment_id` dan `course_id`). SOP: arahkan pembeli ke checkout LMS (jalur sah; terukur: sekarang + 365 hari dan akses pulih), atau admin mengubah "Akses s.d." lewat Admin, Manual Enrollment. Operator menemukan kasusnya dengan mencari log tersebut.
- **Alasan:** tanpa `payment_ref` yang tersimpan, `/enroll` tidak bisa membedakan retry dari pembelian baru. Bila penjualan e-learning web beralih ke checkout LMS (K-U1), `/enroll` tinggal jalur manual, sehingga risikonya mengecil.
- **Dampak bila diubah:** (a) env `WEB_ENROLL_RESTART_EXPIRED` yang memulihkan akses pada `/enroll` ulang: risiko akses dobel pada retry; (b) menyimpan `payment_ref` untuk membedakan pembayaran baru: butuh migrasi dan perubahan kontrak respons.

## L9-U5. Teks umum halaman program bagi peserta yang sudah berbatas

- **Belum diputuskan:** apakah halaman program menyesuaikan butir akses ketika pengunjungnya peserta berbatas.
- **Bawaan yang dipakai:** tidak diubah. Kartu dan FAQ menyebut aturan PEMBELIAN ("Akses materi 12 bulan", "Masa akses kelas 12 bulan sejak pembelian", atau "tanpa batas waktu" untuk kursus tanpa durasi); batas peserta sendiri ditampilkan di dasbor, halaman kelas, dan banner halaman program.
- **Alasan:** perubahan menyentuh `ProgramPage`, `CourseController`, dan tiga view serta banyak tes tampilan; kalimat itu benar bagi calon pembeli. Tes baru mengunci teks calon pembeli.
- **Terukur:** bagi peserta web ada ketidakcocokan ("12 bulan" padahal batas peserta ini 24 bulan; kontradiksi pada kursus tanpa durasi, lihat L9-U2).
- **Layar pembayaran perpanjangan (temuan peninjau, dikunci tes):** peserta web (atau pembeli LMS mana pun) yang memperpanjang di dalam jendela melihat "Akses 12 bulan sejak pembelian" di ringkasan pesanan dan syarat pembelian layar pembayaran, padahal masa akses baru dihitung dari tanggal habis lama (beli hari ke-701, habis hari ke-730, hasilnya 20 Des 2029: sekitar 13 bulan sejak pembelian). Teks hanya mengurangi janji (tidak merugikan pembeli), tetapi halaman program pada alur yang sama berjanji "tidak ada hari yang hilang". Alasan "kartu beli disembunyikan bagi yang sudah punya akses" hanya berlaku untuk kartu di halaman program, bukan untuk layar pembayaran. Opsi kecil: untuk pembeli yang enrollment-nya masuk jendela, `ProgramClaims::accessRule` memakai kalimat netral (mis. "Akses diperpanjang 12 bulan dari tanggal habis"); perubahan view dan tes tampilan saja, tanpa menyentuh kode uang.
- **Dampak bila diubah:** butir akses bagi peserta berbatas menjadi "Akses kelas Anda berlaku sampai {tanggal}" dan kalimat layar pembayaran perpanjangan menjadi netral (perkiraan 1 hari kerja ditambah tes tampilan; tes yang mengunci keadaan sekarang ada di `PesertaWebPerpanjanganLmsTest`).

## L9-U6. Pengingat 30 hari: jadwal cron dan pengingat "sudah habis"

- **Belum diputuskan:** apakah dan kapan `enrollments:remind-expiring` dijadwalkan, dan apakah ada pengingat setelah akses habis.
- **Bawaan yang dipakai:** peserta web berbatas ikut diingatkan (terbukti: isi, tanggal WIB, tautan checkout). Perintah **TIDAK dijadwalkan di kode** (tidak ada di `routes/console.php`); `docs/ops/CRON-CPANEL.md` bagian 11 memuat baris cron yang disarankan (`41 3 * * *`, tanpa `flock`) yang tidak dipasang oleh PR ini. Pasang paling lambat akhir Okt 2027 (pengingat pertama pembeli LMS berdurasi) dan pasti sebelum 20 Nov 2028 (peserta web yang mendaftar Des 2026). Tidak ada pengingat "sudah habis".
- **Alasan:** `schedule:run` LMS belum dipasang; menambah entri scheduler mengubah perilaku saat dipasang dan menyentuh bagian 7 dokumen cron yang dikunci tes (`ProgramFlyerDocsAccuracyTest`).
- **Batasan pra-ada yang ikut terbawa (E17, tidak diubah):** `ExpiringAccessReminderNotification` memuat ulang enrollment saat worker jalan. Bila `expires_at` menjadi NULL atau enrollment diperpanjang di antara klaim cron dan eksekusi worker, job gagal tanpa email atau emailnya menyebut tanggal yang sudah berubah (rincian di dokumen L-9 bagian 6). Perbaikannya: lewati bila `expires_at` kosong atau di luar jendela, di kode E17.
- **Dampak bila diubah:** tambah ke `routes/console.php` beserta pembaruan bagian 7 dan tes dokumen; pengingat "sudah habis" butuh notifikasi baru dan penanda idempotensi (kolom baru, migrasi).

## L9-U7. Usulan penyesuaian kontrak final

- **Belum diputuskan:** apakah empat kalimat usang di `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` diganti lewat versi kontrak baru.
- **Bawaan yang dipakai:** kontrak TIDAK diedit (final, dikunci dengan hash). Empat kalimat (baris 29 "akses tanpa batas", 177 "tugas terpisah", 207 "tidak dikerjakan sebelum ...", 236 "Masih terbuka butir 4") dan kalimat penggantinya ditulis di dokumen L-9 bagian 9.
- **Alasan:** larangan keras. Dampak praktis bagi feed `lms-sales` nol (peserta web tidak masuk feed).
- **Dampak bila diubah:** bila pemilik setuju, terbitkan versi kontrak baru dengan hash baru; kalimatnya siap pakai.

## L9-U8. Tombol "Perpanjang akses" mati untuk kursus yang tidak terbit

- **Belum diputuskan:** nasib peserta berbatas pada kursus yang ditarik admin (draf/tidak terbit) lalu aksesnya habis.
- **Bawaan yang dipakai:** tidak diubah, dicatat. Terukur: dasbor tetap menampilkan "Perpanjang akses" menuju `/checkout/{slug}` yang 404, dan kelas dialihkan ke halaman program yang juga 404.
- **Alasan:** pra-ada sejak E17 tetapi makin mungkin dalam horizon 730 hari; kebijakan kursus yang ditarik belum ada.
- **Dampak bila diubah:** view-only (sembunyikan tombol atau tampilkan "hubungi admin"), berlaku untuk semua peserta berbatas.

## L9-U9. Email konfirmasi tanggal baru setelah perpanjangan

- **Belum diputuskan:** apakah peserta menerima email "akses diperpanjang sampai {tanggal}" setelah membeli perpanjangan.
- **Bawaan yang dipakai:** tidak ada email baru. Halaman sukses ("Akses berlaku s.d.") dan email invoice cukup; perpanjangan murni tidak mengirim email pendaftaran (status tidak berubah; dikunci tes).
- **Alasan:** email konfirmasi harus lewat `CheckoutService::notifyEnrollment` (kode uang), dilarang di L-9.
- **Dampak bila diubah:** kirim notifikasi baru pada jalur pembelian; memerlukan perubahan `CheckoutService` dan tes D3.
