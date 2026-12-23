# Usulan keputusan L-8 (aturan akses 2 tahun peserta web utama)

Dokumen pendamping `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md`. Empat keputusan pemilik (730 hari; panggilan ulang tidak memperpanjang; enrollment lama tidak diubah; bawaan tanpa batas dan aturan hidup hanya bila env diisi) dipakai apa adanya dan tidak dibuka lagi di sini. Yang di bawah ini adalah hal yang belum diputuskan atau yang timbul saat mengerjakannya. Untuk tiap butir tertulis pilihan bawaan yang SUDAH dipakai di kode (yang paling konservatif), alasannya, dan dampaknya bila diubah. Tidak ada yang menghalangi rilis kode; **U-6 adalah prasyarat keras (teks email harus sudah diganti dan dirilis) dan U-2 serta U-11 perlu dijawab sebelum `WEB_ENROLL_ACCESS_DAYS=730` diisi di produksi.**

| ID | Judul | Perlu dijawab sebelum 730 diisi? |
|---|---|---|
| U-1 | Enrollment `cancelled` yang didaftarkan lagi lewat `/enroll` | tidak (bawaan aman) |
| U-2 | Peserta web yang aksesnya sudah habis lalu `/enroll` lagi (pembelian ulang) | **ya** (jejak log sudah ada, SOP belum) |
| U-3 | Nilai env tidak valid | tidak |
| U-4 | Batas atas dan bawah nilai hari | tidak |
| U-5 | Apakah respons `/enroll` memuat `expires_at` | tidak |
| U-6 | Email pendaftaran menulis "Akses selamanya ke semua materi kursus" | **SELESAI di kode L-9** (tinggal dirilis; dulu prasyarat keras) |
| U-7 | Peserta web ikut jendela perpanjangan, pengingat, dan tombol "Perpanjang Akses" | **DIPUTUSKAN pemilik, 22 Des 2026** (memperpanjang di LMS saja; L-9) |
| U-8 | Menyematkan `WEB_ENROLL_ACCESS_DAYS` kosong di `phpunit.xml` | tidak |
| U-9 | Konvensi hitungan tanggal | tidak |
| U-10 | Berkas yang ikut PR terbuka (#50, #51, #52) | tidak |
| U-11 | Kursus tanpa durasi (`access_duration_days` NULL atau 0) dan batas 730 hari peserta web | **DISELESAIKAN di kode L-9** (`Course::renewableInLms()`) |

## U-1. Enrollment `cancelled` yang didaftarkan lagi lewat `/enroll`

- **Belum diputuskan:** nasib masa akses saat `/enroll` mengaktifkan kembali baris `cancelled` pada mode aktif. Keputusan pemilik hanya menyebut baris aktif (tidak diperpanjang) dan baris lama tanpa batas (tidak diubah).
- **Bawaan yang dipakai:** diaktifkan kembali seperti sekarang (E17 juga mengaktifkannya) dan `expires_at` = sekarang + N hari, menimpa nilai lama, ditulis dalam transaksi yang sama dengan perubahan status. Email pendaftaran dikirim sekali.
- **Alasan:** `/enroll` dipanggil admin web saat ada penjualan baru, jadi akses diberikan lagi sebagai penjualan baru, sama dengan `restart` di `Enrollment::grantByPurchase`. Tidak membuka akses tanpa batas baru.
- **Dampak bila diubah:** (a) pertahankan nilai lama: nilai itu bisa sudah lewat sehingga pembeli membayar tetapi tetap terkunci; (b) tidak mengaktifkan kembali: mengubah perilaku E17 dan menuntut perubahan tes lama; (c) ambil yang lebih panjang antara sisa lama dan N: lebih rumit dan membuka perdebatan "memperpanjang". Saat ini tidak ada kode aplikasi yang mengisi `cancelled` (hanya lewat phpMyAdmin atau fitur refund kelak), jadi dampak praktisnya kecil.

## U-2. Peserta web yang aksesnya SUDAH habis lalu `/enroll` lagi (pembelian ulang)

- **Belum diputuskan:** bagaimana pembeli web yang membeli ulang setelah 730 hari mendapat akses baru. Aturan 2 pemilik (panggilan ulang tidak memperpanjang) berlaku juga untuk baris yang sudah lewat, sehingga `/enroll` tidak memulihkannya (pada mode mati, `/enroll` memulihkannya dengan mereset ke tanpa batas).
- **Bawaan yang dipakai:** baris `active` yang sudah lewat TIDAK diubah sama sekali (tanpa tulis, tanpa email). Jalur akses baru yang ada: checkout perpanjangan di LMS (harga LMS), atau admin mengubah kolom "Akses s.d." di Admin, Manual Enrollment (diuji).
- **Alasan:** tanpa kolom atau `payment_ref` yang disimpan (tanpa migrasi; `payment_ref` hanya divalidasi, tidak disimpan), `/enroll` tidak bisa membedakan retry dari pembelian baru. Menganggap setiap panggilan ulang sebagai pembelian baru berarti memperpanjang, yang ditolak keputusan 2.
- **Risiko nyata:** pembeli web yang sudah membayar lagi tetap terkunci dan admin web mengira sudah mendaftarkannya (respons `/enroll` tetap `success: true`). Kemungkinan keluhan pertama sekitar Des 2028.
- **Jejak yang sudah ada (tanpa mengubah respons):** pada mode aktif setiap panggilan untuk baris `active` atau `completed` yang sudah habis menulis satu catatan log `notice` berisi hanya `enrollment_id` dan `course_id` (tanpa nama, email, atau nilai env; tanpa tulis database). Operator bisa mencarinya dengan `grep -h "masa aksesnya sudah habis" storage/logs/laravel*.log` dan memulihkan lewat Admin, Manual Enrollment. Catatan ini hanya sinyal; SOP admin tetap harus ditulis pemilik.
- **Dampak bila diubah:** opsi (a) env terpisah mis. `WEB_ENROLL_RESTART_EXPIRED` yang memulai ulang hanya baris yang sudah lewat (kode kecil, tetap tanpa migrasi, tetapi risiko pemberian akses dobel pada retry setelah habis); (b) simpan `payment_ref` untuk idempotensi sejati (butuh migrasi, di luar lingkup L-8); (c) SOP: web memberi tahu admin LMS dan admin mengubah "Akses s.d." (tanpa kode). Bila tidak dijawab, SOP (c) berlaku apa adanya.

## U-3. Nilai env `WEB_ENROLL_ACCESS_DAYS` tidak valid

- **Belum diputuskan:** apa yang terjadi bila isinya salah ketik. Pemilik menyebut tidak valid = tanpa batas; bentuk pemberitahuannya belum.
- **Bawaan yang dipakai:** dianggap tanpa batas (mode mati), bukan galat, dengan satu `Log::warning` per permintaan `/enroll` yang memuat hanya kode alasan (`bukan_bilangan_bulat_positif` atau `di_atas_batas`), tanpa nilai, nama, atau email. Kosong dan `0` diam (sengaja dimatikan); `false` diperlakukan sama (Laravel mengubah teks "false" di `.env` menjadi boolean false); `true` dianggap salah isi.
- **Alasan:** tidak memutus penjualan; sesuai keputusan pemilik; tidak mencatat data pribadi atau nilai yang bisa salah tempel rahasia.
- **Risiko:** gagal-terbuka yang diam. Salah ketik, cache konfigurasi basi, atau `.env` yang belum tertimpa membuat peserta baru tetap tanpa batas tanpa tanda apa pun bagi peserta. Mitigasi: verifikasi `config:show services.lms.web_enroll_access_days` per kunci (L8, bagian 5), uji `/enroll` dengan data baru, dan baca log.
- **Penulisan log juga gagal-terbuka:** bila saluran log tidak bisa ditulis (mis. `storage/logs` tidak bisa ditulis), peringatan itu dibuang tanpa galat (`WebEnrollAccess::catat()`), supaya kombinasi salah ketik dan log rusak tidak memutus pendaftaran peserta yang sudah membayar (sebelumnya melempar `UnexpectedValueException`, ditemukan peninjauan F-2). Harganya: pada kombinasi itu peringatannya hilang tanpa jejak; verifikasi `config:show` per kunci tetap penjaga utama. Catatan: nilai berspasi TANPA kutip (`730 hari`) tidak sampai ke kode ini sama sekali, karena `.env` gagal di-parse dan seluruh LMS 500 (dicegah langkah `validasi-env.php` di L8 bagian 5).
- **Dampak bila diubah:** gagal-tertutup (paksa 730 bila tidak valid) bertentangan dengan keputusan pemilik; menolak `/enroll` dengan 500 merusak penjualan; peringatan yang lebih keras (mis. email ke admin) butuh kode tambahan.

## U-4. Batas atas dan bawah nilai hari

- **Belum diputuskan:** rentang wajar.
- **Bawaan yang dipakai:** 1 sampai 3650 hari (10 tahun); selain itu mode mati dengan peringatan. Format: 1 sampai 4 digit tanpa nol di depan dan tanpa tanda, sehingga angka raksasa dan notasi ilmiah tidak lolos.
- **Alasan:** usulan dari instruksi L-8; menahan salah ketik (mis. `73000`) dan overflow tanpa membatasi keputusan 730 hari.
- **Dampak bila diubah:** menaikkan batas hanya mengubah satu konstanta (`WebEnrollAccess::MAX_DAYS`) dan tes batasnya; menurunkannya di bawah 730 menyalakan mode mati secara tidak sengaja.

## U-5. Apakah respons `/enroll` memuat `expires_at`

- **Belum diputuskan:** apakah web utama perlu mengetahui batas akses untuk ditampilkan.
- **Bawaan yang dipakai:** respons JSON TIDAK berubah (tidak ada `expires_at`).
- **Alasan:** kontrak API dengan web utama dan batasan lingkup L-8 (bentuk respons dan isi email tidak berubah).
- **Dampak bila diubah:** menambah `data.expires_at` secara aditif (null untuk tanpa batas) tidak merusak klien lama dan memungkinkan web menampilkan batas, tetapi butuh pembaruan kontrak di dokumen PR #51 dan #52 serta tes baru.

## U-6. Email pendaftaran menulis "Akses selamanya ke semua materi kursus"

- **Status (L-9): SELESAI di kode** (kalimat resmi instruksi L-9; tinggal rilis). `NewEnrollmentNotification::accessLine` menulis tiga kalimat: berbatas dan kursus dapat diperpanjang di LMS "Akses ke semua materi kursus sampai {tanggal}. Perpanjangan tersedia di LMS menjelang masa akses berakhir."; tanpa batas "Akses ke semua materi kursus tanpa batas waktu."; berbatas pada kursus yang tidak dapat diperpanjang "... sampai {tanggal}. Hubungi admin untuk perpanjangan." (L9-U10). Kalimat "Akses selamanya" tidak ada lagi di `resources/`. Prasyarat keras terpenuhi begitu kode L-9 dirilis. Lihat `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md` dan L9-U1. Teks "Bawaan yang dipakai" di bawah adalah keadaan saat L-8 dikerjakan.
- **Belum diputuskan:** apakah teks email diperbaiki sebelum aturan 730 hari dinyalakan.
- **Bawaan yang dipakai:** TIDAK diubah (isi email tetap di L-8). Teks ada di `resources/views/emails/new-enrollment.blade.php` (baris 81 saat L-8 dikerjakan) dan dikirim kepada setiap penerima `NewEnrollmentNotification`.
- **Alasan:** di luar lingkup L-8 dan dilarang oleh batasan "isi email tidak berubah". Teks itu sudah tidak benar sejak E17 untuk pembeli LMS 365 hari dan untuk admin yang memilih tanggal; L-8 memperbanyak penerimanya (setiap peserta web baru).
- **Risiko:** klaim tidak benar kepada konsumen (peserta mengira akses seumur hidup, lalu terkunci pada hari ke-730). Ini temuan yang paling layak ditinjau pemilik sebelum rilis. **Ditetapkan sebagai prasyarat keras menyalakan 730** (peninjauan R1 dan RT-1): selama kalimat ini belum diganti dan dirilis, `WEB_ENROLL_ACCESS_DAYS=730` tidak boleh diisi. Mode mati (bawaan) tidak menambah penerima baru, jadi kode L-8 aman dirilis lebih dulu.
- **Dampak bila diubah:** tugas kecil terpisah SEBELUM 730 diisi: ganti dengan kalimat netral ("Akses ke semua materi kursus selama masa akses Anda") atau tampilkan tanggal bila `expires_at` terisi. Menyentuh tampilan email dan tes bahasa Indonesia email (`EmailBahasaIndonesiaTest`) serta pemindai klaim.

## U-7. Peserta web ikut jendela perpanjangan, pengingat 30 hari, dan tombol "Perpanjang Akses"

- **Status (L-9): DIPUTUSKAN pemilik, 22 Des 2026:** peserta yang didaftarkan web dan masa aksesnya hampir habis atau sudah habis **memperpanjang di LMS saja** (tombol "Perpanjang Akses" dan checkout LMS), dengan **harga LMS** dan **aturan masa akses LMS** (`courses.access_duration_days`, saat ini 365 hari; dari tanggal habis bila masih berlaku, dari tanggal bayar bila sudah habis; E17). Web utama tidak menjual perpanjangan; penjualannya masuk outbox FMS lewat `lms-sales` seperti penjualan LMS lain. Dibuktikan ujung ke ujung di L-9 (hari 1, 701, 731; dasbor, kelas, program, pengingat, checkout, pelunasan, outbox, `/enroll` ulang) tanpa mengubah kode uang atau model. Perpanjangan hanya untuk kursus yang `Course::renewableInLms()` (terbit, berbayar, punya lama akses); selain itu teks "hubungi admin" + tautan WhatsApp (L9-U3, L9-U8, L9-U13, L9-U14). Jadwal pengingat: L9-U6.
- **Belum diputuskan:** apakah peserta web berbatas diperlakukan sama dengan pembeli LMS untuk perpanjangan.
- **Bawaan yang dipakai:** ikut tanpa pembedaan. Pada 30 hari terakhir mereka melihat "Perpanjang Akses", boleh checkout di LMS dengan harga LMS, diingatkan oleh `enrollments:remind-expiring`, dan setelah habis tidak bisa menerbitkan sertifikat baru (yang sudah terbit tetap ada).
- **Alasan:** tidak ada kolom asal enrollment (tanpa migrasi), jadi peserta web tidak bisa dibedakan dari pembeli LMS; konsisten dengan E17.
- **Perlu dilakukan pemilik:** pengingat belum dijadwalkan (`docs/ops/CRON-CPANEL.md` bagian 11). Untuk pendaftaran Des 2026, pengingat pertama jatuh sekitar 20 Nov 2028.
- **Dampak bila diubah:** membedakan asal enrollment butuh penanda baru (migrasi), di luar L-8.

## U-8. Menyematkan `WEB_ENROLL_ACCESS_DAYS` kosong di `phpunit.xml`

- **Belum diputuskan:** apakah `.env` pengembang yang berisi 730 boleh mematahkan tes.
- **Bawaan yang dipakai:** `phpunit.xml` TIDAK disentuh (di luar daftar berkas yang diizinkan untuk L-8). Penjaga: `.env.example` wajib kosong (diperiksa tes), tes `konfigurasi_bawaan_suite_adalah_mode_mati`, dan suite dijalankan dari shell bersih (`env -i`).
- **Alasan:** batasan lingkup. Konsekuensinya penjaga ini bersifat mendeteksi, bukan mencegah: suite yang dijalankan dengan `WEB_ENROLL_ACCESS_DAYS=730` di lingkungannya mematahkan tes lama `test_pendaftaran_dari_api_web_utama_tanpa_batas_...` dan satu tes baru.
- **Dampak bila diubah:** menambah `<env name="WEB_ENROLL_ACCESS_DAYS" value="" force="true"/>` di `phpunit.xml` (preseden: `API_AUTH_ALLOW_GET`) menutup risiko itu dengan satu baris; tes mode aktif sudah mengatur config sendiri sehingga tidak terpengaruh.
- **Status setelah peninjauan (F-4, RT-4):** peninjau mengusulkan baris itu SETELAH pemilik menyetujui, jadi belum dikerjakan dan butir ini tetap terbuka. Yang sudah diperbaiki di dalam lingkup L-8: asersi "cache lama" yang hampa (`parse(null)` selalu null) diganti pengujian nyata, yaitu cache yang kuncinya dibuang lalu aplikasi dimuat dengan cache itu.

## U-9. Konvensi hitungan tanggal

- **Belum diputuskan:** "2 tahun" dihitung bagaimana.
- **Bawaan yang dipakai:** sekarang + 730 hari kalender dari saat panggilan (Carbon `addDays`, sama dengan `Enrollment::grantByPurchase`; di UTC dan WIB sama dengan 730 x 24 jam karena tanpa DST), disimpan dalam jam dinding zona waktu aplikasi. Pendaftaran 21 Des 2026 10.00 berakhir 20 Des 2028 10.00: satu hari kurang dari 2 tahun kalender karena melewati 29 Feb 2028.
- **Alasan:** konsistensi dengan jalur pembelian LMS dan kontrak FMS (365 hari, bukan tanggal yang sama tahun depan).
- **Dampak bila diubah:** akhir hari WIB (seperti pendaftaran manual admin) atau 2 tahun kalender berbeda sampai 1 hari; perlu pembaruan tes tanggal dan dokumen.

## U-10. Berkas yang ikut PR terbuka (#50, #51, #52)

- **Belum diputuskan:** kapan kalimat usang di dokumen yang sedang di PR terbuka disesuaikan.
- **Bawaan yang dipakai:** `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` (#51), `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` (#52), dan `docs/ops/CRON-CPANEL.md` (#50) TIDAK disunting. Kalimat usangnya dan usulan penggantinya ada di L8, bagian 8 ("Penyesuaian setelah #51 dan #52 merge"). `.env.example` (disentuh #50 di blok FMS, sekitar baris 120) diedit di blok E17 (sekitar baris 173), jauh dari hunk PR #50.
- **Alasan:** menghindari konflik merge.
- **Dampak bila diubah:** bila ternyata `.env.example` berkonflik dengan #50, pindahkan blok L-8 ke sisi lain berkas. Bila penyesuaian dokumen dilupakan, kontrak dan konfirmasi untuk web utama tetap menyebut "tanpa batas" untuk jalur `/enroll` setelah L-8 dinyalakan.

## U-11. Kursus tanpa durasi (`access_duration_days` NULL atau 0) dan batas 730 hari peserta web

- **Status (L-9): DISELESAIKAN** oleh syarat `Course::renewableInLms()` (L9-U2, `docs/paket-e/USULAN-KEPUTUSAN-L9.md`): peserta web tetap dibatasi 730 hari pada kursus tanpa durasi, tetapi kursus seperti itu tidak dapat diperpanjang di LMS (tanpa tombol, teks + tautan admin, checkout dialihkan), sehingga satu pembelian tidak pernah lagi menjadikan peserta berbatas tanpa batas. Syarat operasional dan SQL pemeriksaan ada di `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md` bagian 7; sisa risikonya (transaksi perpanjangan yang sudah menunggu pembayaran saat durasi dikosongkan) dijaga di halaman admin kursus dan dicatat sebagai L9-U11.
- **Belum diputuskan:** apakah peserta web pada kursus yang oleh LMS dianggap tanpa batas (`access_duration_days` kosong atau 0) tetap dibatasi 730 hari.
- **Bawaan yang dipakai:** semua peserta web baru dibatasi 730 hari tanpa melihat durasi kursus (keputusan pemilik 1 tidak membedakan kursus). `EnrollmentApiController` tidak membaca `Course`.
- **Alasan:** konsisten dengan keputusan pemilik dan menjaga L-8 kecil; kursus yang dijual lewat web seharusnya punya `access_duration_days` 365 (prasyarat A5 kontrak), jadi kasusnya sebagian besar teoretis.
- **Akibat bila kursus memang tanpa durasi (dibuktikan probe peninjauan RT-3, kursus `access_duration_days` NULL, mode 730):** peserta web mendapat 730 hari, LEBIH SEDIKIT daripada pembeli LMS yang tanpa batas. Pada 30 hari terakhir ia masuk jendela perpanjangan dan boleh checkout; `Enrollment::grantByPurchase` lalu menghasilkan `expires_at` NULL (durasi <= 0), jadi satu pembelian mengembalikannya ke tanpa batas. Halaman program kursus itu tetap menulis "tanpa batas waktu" (peninjauan R4), yang tidak benar bagi peserta web berbatas.
- **Dampak bila diubah:** (a) kecualikan kursus tanpa durasi dari 730 (tanpa batas seperti pembeli LMS): `grantAccess` perlu membaca `courses.access_duration_days` dan tes baru, tanpa migrasi, tetapi menyimpang dari "730 untuk semua peserta web"; (b) SOP/operasional: pastikan semua kursus yang dijual lewat web punya `access_duration_days` sebelum 730 diisi (tanpa kode); (c) biarkan apa adanya. Bila tidak dijawab, (b) berlaku sebagai syarat tertulis di L8 bagian 6.
