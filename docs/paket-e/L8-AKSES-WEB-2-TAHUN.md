# L-8 — Aturan akses 2 tahun untuk peserta web utama

Lanjutan E17 (`docs/paket-e/E17-MASA-AKSES.md`). Sebelum L-8, `POST /api/v1/enroll` memberi peserta dari web utama akses **tanpa batas** dan juga mereset enrollment berbatas menjadi tanpa batas. L-8 menambahkan aturan akses 2 tahun yang **hanya hidup bila env `WEB_ENROLL_ACCESS_DAYS` diisi**. Keputusan yang belum dijawab pemilik ada di `docs/paket-e/USULAN-KEPUTUSAN-L8.md` (U-1 sampai U-11). **Pembaruan L-9 (22 Des 2026):** U-6 (teks email "Akses selamanya"), U-7 (peserta web memperpanjang di LMS saja), dan U-11 (kursus tanpa durasi) sudah ditutup di kode oleh L-9 (`docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`), jadi **prasyarat 730 kini terpenuhi di kode**; yang tersisa hanya merilis kode L-9 ke produksi, mengisi `ADMIN_WHATSAPP`, dan menjawab U-2 (SOP). Teks lama bagian 3 dan 4 di bawah menggambarkan keadaan saat L-8 dikerjakan, kecuali yang ditandai L-9. Aslinya: jangan mengisi 730 di produksi sebelum U-6 selesai diganti dan dirilis (bagian 5, prasyarat).

## 1. Keputusan pemilik yang menjadi dasar

| # | Keputusan | Wujud di kode |
|---|---|---|
| 1 | Masa akses peserta web utama yang baru: **730 hari**. | `WEB_ENROLL_ACCESS_DAYS=730` di `.env` produksi. |
| 2 | Panggilan `/api/v1/enroll` ulang untuk email dan kursus yang sama **tidak memperpanjang** akses. | Baris yang sudah ada tidak ditulis sama sekali. |
| 3 | Enrollment lama dari web yang sudah tanpa batas **tidak diubah**. | `expires_at` NULL tetap NULL. |
| 4 | Cara rilis: **bawaan tanpa batas**; aturan 2 tahun hanya hidup bila env diisi. | `.env.example` KOSONG, kunci kosong = perilaku E17 persis seperti sebelum L-8. |

Akibat keputusan 4: tidak ada tes lama yang diubah (termasuk `EnrollmentAccessExpiryTest::test_pendaftaran_dari_api_web_utama_tanpa_batas_termasuk_yang_sebelumnya_terbatas`, yang tetap lulus apa adanya dengan konfigurasi bawaan).

## 2. Konfigurasi

| Berkas | Isi |
|---|---|
| `.env` | `WEB_ENROLL_ACCESS_DAYS=` (kosong di `.env.example`; pemilik mengisi `730` di `.env` produksi). |
| `config/services.php` | `services.lms.web_enroll_access_days` = nilai MENTAH env (tanpa cast). `env()` hanya dipanggil di berkas config, jadi aman untuk `config:cache`. |
| `app/Support/WebEnrollAccess.php` | Satu-satunya tempat penguraian ketat. `days()` dipakai controller; `parse()`, `problem()`, `isMisconfigured()` murni dan diuji sendiri. |
| `EnrollmentApiController::grantAccess()` | Satu-satunya tempat yang bercabang menurut `WebEnrollAccess::days()`. |

Penguraian: bilangan bulat **1 sampai 3650** (batas atas 10 tahun, usulan U-4), ditulis tanpa tanda, tanpa nol di depan, tanpa pecahan; spasi di tepi diabaikan. Hasilnya mode **aktif** (jumlah hari) atau mode **mati** (tanpa batas).

| Nilai env | Hasil | Log |
|---|---|---|
| tidak ada, kosong, hanya spasi | mode mati | tidak ada |
| `0` (dan `false`) | mode mati (sengaja dimatikan) | tidak ada |
| `730`, ` 730 `, `1`, `365`, `3650` | mode aktif, sekian hari | tidak ada |
| `3651`, `99999`, angka sangat besar | mode mati | peringatan, alasan `di_atas_batas` |
| `-5`, `7.5`, `730.5`, `7,5`, `1e3`, `+730`, `0730`, `"730 hari"` (hanya bila diberi tanda kutip, lihat di bawah), `abc`, `true` | mode mati | peringatan, alasan `bukan_bilangan_bulat_positif` |

**Tulis angka saja.** Nilai berspasi TANPA tanda kutip di `.env` (mis. `WEB_ENROLL_ACCESS_DAYS=730 hari`) membuat berkas `.env` gagal di-parse ("Encountered unexpected whitespace") dan **seluruh LMS menjadi 500**, bukan hanya aturan ini yang mati; kode L-8 tidak sempat berjalan, jadi bagian "nilai tidak valid" di atas tidak berlaku untuk kasus itu. Itu sebabnya langkah `validasi-env.php` di bagian 5 wajib. Hanya nilai berkutip (`"730 hari"`) yang sampai ke aplikasi.

Nilai tidak valid yang SAMPAI ke aplikasi **bukan galat**: pendaftaran peserta yang sudah membayar tidak boleh terputus karena salah ketik di `.env` (keputusan pemilik: tidak valid = tanpa batas, usulan U-3). Harganya: kegagalan ini **diam** dari sisi peserta. Karena itu selalu verifikasi sesudah mengubah nilai (bagian 5) dan baca log bila ragu. Peringatan di log aplikasi (`storage/logs/laravel.log`, atau `laravel-YYYY-MM-DD.log` bila `LOG_STACK=daily`) berbunyi `WEB_ENROLL_ACCESS_DAYS terisi tetapi tidak valid; aturan akses web utama tidak aktif ...` dengan konteks `alasan` saja. **Nilai env, nama, dan email peserta tidak pernah dicatat.** Peringatan muncul pada setiap permintaan `/enroll` selama nilainya salah, bukan saat boot. **Penulisan log itu sendiri juga gagal-terbuka** (`WebEnrollAccess::catat()`): bila saluran log tidak bisa ditulis (mis. `storage/logs` tidak bisa ditulis atau disk penuh), peringatan dan catatan lain dari aturan ini dibuang tanpa galat dan pendaftaran tetap berjalan (diuji dengan saluran log yang sengaja dirusak). Harganya: pada kombinasi salah isi dan log rusak peringatannya hilang tanpa jejak, jadi verifikasi `config:show` (bagian 5) tetap penjaga utama.

Hitungan tanggal sama dengan pembelian lewat checkout LMS (`Enrollment::grantByPurchase`): `sekarang + N hari kalender` (Carbon `addDays`, jam dinding sama; di UTC dan WIB identik dengan N x 24 jam karena tanpa DST), disimpan dalam zona waktu aplikasi (`APP_TIMEZONE`, dikunci tes dengan zona non-UTC), bukan akhir hari WIB dan bukan "tanggal yang sama dua tahun lagi" (usulan U-9). Contoh: pendaftaran 21 Des 2026 10.00 berakhir 20 Des 2028 10.00 (730 hari melewati 29 Feb 2028, jadi satu hari kurang dari 2 tahun kalender).

## 3. Perilaku per kasus

Keadaan baris `enrollments` untuk (peserta, kursus) SEBELUM `/enroll`. "Email" = `NewEnrollmentNotification`, dikirim hanya bila `wasRecentlyCreated || wasChanged('status')` (tidak berubah oleh L-8). N = `WEB_ENROLL_ACCESS_DAYS` yang valid.

| # | Keadaan sebelum | Mode MATI (bawaan, = E17) | Mode AKTIF (N) | Email |
|---|---|---|---|---|
| 1 | belum ada | dibuat `active`, `expires_at` NULL | dibuat `active`, `expires_at` = sekarang + N, **dalam INSERT yang sama** | ya (kedua mode) |
| 2 | `active`, `expires_at` NULL (enrollment lama web) | tidak berubah | **tidak berubah, tanpa tulis** (keputusan 3) | tidak |
| 3 | `active`, berbatas, masih berlaku (mis. hasil pembelian LMS) | di-RESET menjadi NULL | **tidak berubah**: tidak direset, tidak diperpanjang (keputusan 2) | tidak |
| 4 | `active`, sudah lewat | di-RESET menjadi NULL (akses pulih) | **tidak berubah**: tetap habis (risiko U-2); satu catatan log `notice` | tidak |
| 5 | `completed` (NULL, berbatas, atau lewat) | berbatas menjadi NULL, status tetap `completed` | **tidak berubah sama sekali** (yang sudah lewat: satu catatan log `notice`, seperti kasus 4) | tidak |
| 6 | `cancelled`, `expires_at` NULL | `active`, NULL | `active`, `expires_at` = sekarang + N (usulan U-1) | ya |
| 7 | `cancelled`, `expires_at` terisi (sisa pendaftaran lama) | `active`, di-reset NULL | `active`, `expires_at` = sekarang + N, menimpa nilai lama (U-1) | ya |
| 8 | panggilan ulang berurutan (retry web, hari ke-0, ke-10, ke-800) | tanpa efek | tanpa efek, `expires_at` tidak bergeser | tidak |
| 9 | dua panggilan serentak, baris belum ada | satu baris, satu email | satu baris, `expires_at` milik pemenang, satu email | satu |
| 10 | dua panggilan serentak, baris `cancelled` | satu pemenang yang mengaktifkan | hanya pemenang memanggil `setExpiry`; yang kalah tidak menulis | satu |
| 11 | baris dibuat jalur lain di sela waktu (admin manual, pembelian LMS) | berbatas di-reset NULL (bahaya lama E17) | tidak disentuh | tidak |

**Jejak untuk risiko U-2 (kasus 4, dan kasus 5 yang sudah lewat).** Respons `/enroll` untuk baris yang sudah habis tetap `success: true` dan tidak ada email, jadi admin web mengira pembeli sudah terdaftar padahal aksesnya tidak pulih. Satu-satunya sinyal bagi operator LMS adalah satu catatan log level `notice` pada mode aktif: `Pendaftaran ulang dari web utama untuk enrollment yang masa aksesnya sudah habis: akses tidak dipulihkan.` dengan konteks `enrollment_id` dan `course_id` SAJA (tanpa nama, email, atau nilai env; tanpa tulis database; respons dan email tidak berubah). Cari dengan `grep -h "masa aksesnya sudah habis" storage/logs/laravel*.log`. Mode mati tidak mencatat apa pun (akses habis dipulihkan).

Kasus 3 dan 4 pada mode mati adalah bahaya yang SUDAH ada: `/enroll` dari web memutihkan batas hasil pembelian LMS. Mode aktif menutupnya; itu bagian dari manfaat L-8.

Mengapa atomik:

- Keputusan "baru atau sudah ada" diambil dari HASIL `Enrollment::grant()` (`firstOrCreate` dijaga indeks unik `enr_user_course_uniq`), bukan dari SELECT terpisah. Yang menang INSERT melahirkan baris dengan `expires_at` terisi (satu pernyataan `insert`, tanpa `update` susulan). Yang kalah membaca baris pemenang lewat pembacaan terkunci dan tidak menulis apa pun.
- Hanya reaktivasi `cancelled` memakai dua pernyataan (UPDATE status oleh `grant()`, lalu `setExpiry`). Keduanya berada dalam transaksi controller yang sama, jadi pembaca lain tidak pernah melihat "aktif dengan batas lama". Bila `setExpiry` gagal, seluruh transaksi dibatalkan dan status kembali `cancelled` (diuji). Bagian ini bergantung pada transaksi di `store()`; jangan melepasnya.
- Berkas model `Enrollment` TIDAK diubah perilakunya (hanya satu komentar). Jam dinding `expires_at` ditulis dengan zona waktu aplikasi di `Enrollment::grant`, bukan UTC terpaku (dikunci tes dengan `app.timezone` = Asia/Jakarta). Kontrak `grant()` yang dipakai (`expiresAt` hanya untuk baris baru; reaktivasi tidak menyentuh `expires_at`) dikunci oleh tes.

Yang TIDAK berubah: bentuk respons JSON (tidak ada `expires_at`; usulan U-5), syarat pengiriman email `NewEnrollmentNotification` (kalimat masa aksesnya diubah di L-9, usulan U-6; syarat pengirimannya tidak), tautan atur-password, kode status (200/401/422/500), pesan galat, jalur checkout LMS (`grantByPurchase`), pendaftaran manual admin, outbox FMS, dan kode uang D3.

## 4. Dampak ke fitur lain (mode aktif)

Tidak ada kode fitur lain yang diubah. Peserta web yang berbatas diperlakukan persis seperti pembeli LMS 365 hari.

| Tempat | Dampak | Catatan |
|---|---|---|
| Akses materi, kuis, tugas, unduhan (`scopeGrantsAccess`, `hasAccess`) | habis pada `expires_at`; kelas terkunci dengan pesan tanggal | tes: akses ada pada hari ke-729, habis tepat hari ke-730 |
| Halaman kelas (`Classroom/Show`) | "Akses berlaku s.d. {tanggal}" tampil untuk peserta web berbatas | dibaca dari kode, tampilan visual tidak dicoba |
| Dasbor (`User/Dashboard`) | kelas habis tetap tampil di "kelas saya" dengan "Perpanjang akses" | |
| Sertifikat (`Course/Completion`) | sertifikat yang sudah terbit tetap bisa dibuka; peserta web yang BELUM selesai saat akses habis tidak bisa menerbitkan sertifikat baru | dampak bisnis, lihat U-7 |
| Jendela perpanjangan (`inRenewalWindow`, `canRenew`, `CheckoutController`, `CourseController`) | peserta web berbatas melihat "Perpanjang Akses" pada 30 hari terakhir dan boleh checkout (harga LMS); perpanjangan dihitung dari tanggal habis | **U-7 DIPUTUSKAN pemilik (22 Des 2026):** peserta web memperpanjang di LMS saja, dengan harga LMS dan aturan masa akses LMS; web tidak menjual perpanjangan. Hanya untuk kursus yang `Course::renewableInLms()` (terbit, berbayar, punya lama akses); selain itu teks "hubungi admin" + tautan WhatsApp (L-9, `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`) |
| Pengingat 30 hari (`enrollments:remind-expiring`) | peserta web berbatas ikut diingatkan 30 hari sebelum habis (untuk yang mendaftar Des 2026: sekitar **20 Nov 2028**); yang tanpa batas tidak diingatkan | **perintah ini belum dijadwalkan** (`docs/ops/CRON-CPANEL.md` bagian 11, yang kini memuat baris cron yang disarankan; belum dipasang): jadwalkan atau jalankan manual sebelum tanggal itu. L-9 membuktikan isi dan tautan pengingat benar untuk peserta web |
| Pengingat belajar dan tugas akhir (D1, `SendReminderNotifications`) | peserta web yang akses habis berhenti diingatkan belajar | |
| Pendaftaran manual admin (`ManualEnrollment`) | tetap menolak "sudah terdaftar" untuk baris aktif dan menunjuk kolom "Akses s.d."; admin memulihkan lewat mengubah "Akses s.d." (diuji) | ini jalur pemulihan U-2 |
| FMS (`AccessPeriodCalculator`, kode FMS tidak disentuh) | enrollment lama NULL tetap `ENROLLMENT_TANPA_BATAS`; peserta web baru yang kelak membeli di LMS kini punya periode yang bisa dihitung | efek samping baik; tidak diubah |
| Halaman program (`ProgramClaims`, `config/program_pages.php`) | membaca `courses.access_duration_days` untuk PEMBELIAN LMS, bukan enrollment web: tidak terpengaruh | kalimat masa akses di situs web utama (di luar repo) harus disamakan dengan 730 hari. Untuk kursus TANPA `access_duration_days` halaman program menulis "tanpa batas waktu" (`ProgramPage::accessSentence`); kalimat itu menyangkut pembelian LMS dan **tidak benar bagi peserta web berbatas 730 hari** yang sedang login. Pastikan semua kursus yang dijual lewat web punya `access_duration_days` (prasyarat A5 kontrak: 365) |
| Email pendaftaran (`resources/views/emails/new-enrollment.blade.php`) | menulis "Akses selamanya ke semua materi kursus" kepada setiap penerima, termasuk peserta berbatas | **DIKERJAKAN di L-9 (U-6 selesai):** bila `expires_at` terisi, "Akses ke semua materi kursus sampai {tanggal}. Perpanjangan tersedia di LMS menjelang masa akses berakhir." (WIB); bila tanpa batas, "Akses ke semua materi kursus tanpa batas waktu."; untuk kursus yang tidak dapat diperpanjang di LMS "... sampai {tanggal}. Hubungi admin untuk perpanjangan." (`docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`, L9-U10). Prasyarat keras U-6 terpenuhi di kode; tinggal dirilis sebelum 730 diisi. Teks asli L-8: "tidak diubah (aturan isi email tetap)" |
| Kursus tanpa durasi (`access_duration_days` NULL atau 0) | peserta web tetap dibatasi 730 hari (L-8 tidak membaca durasi kursus). Pada 30 hari terakhir mereka boleh checkout perpanjangan, dan `Enrollment::grantByPurchase` mengembalikan `expires_at` menjadi **NULL** (tanpa batas) karena durasi kursus <= 0: peserta web mendapat LEBIH SEDIKIT daripada pembeli LMS, lalu satu pembelian mengembalikannya ke tanpa batas (dibuktikan probe peninjauan) | tidak diubah di L-8 (aturan pemilik: 730 untuk web); keputusan U-11. **DISELESAIKAN di L-9** (L9-U2, `docs/paket-e/USULAN-KEPUTUSAN-L9.md`): peserta web tetap 730 hari, tetapi kursus tanpa durasi tidak dapat diperpanjang di LMS (`Course::renewableInLms()`): tanpa tombol, teks + tautan admin, checkout dialihkan ke kelas, jadi satu pembelian TIDAK PERNAH lagi menjadikan peserta berbatas tanpa batas. Syarat operasional yang tersisa: `access_duration_days` = 365 untuk semua kursus yang dijual (SQL pemeriksaan di dokumen L-9 bagian 7) |
| Admin edit kursus (`course-edit.blade.php`) | "peserta dari web utama tidak berubah" tetap benar (durasi kursus tidak memengaruhi baris web) | |

## 5. Langkah menyalakan dan mematikan (cPanel Terminal, tanpa SSH)

Mengikuti SOP baku: `docs/SOP-RILIS-CPANEL.md` (bagian 3 untuk cek, bagian 7 blok `.env`) dan `docs/ops/CRON-CPANEL.md`. `<APP>` = folder aplikasi LMS di server (berisi `artisan`). Periksa dulu `php -v | head -1` (harus 8.2.x); bila bukan, pakai `/usr/local/bin/ea-php82` sebagai pengganti `php` di semua perintah di bawah. Jangan menempelkan isi `.env` ke mana pun.

**Prasyarat KERAS (jangan isi 730 sebelum ketiganya terpenuhi):**

1. Kode L-8 sudah di produksi lewat rilis baku (`deploy-lms.sh` menghapus `bootstrap/cache/*.php` dan menjalankan `optimize:clear`).
2. **U-6 terpenuhi di kode L-9 dan tinggal DIRILIS ke produksi (kodenya sudah ada di repo, tetapi belum dirilis saat dokumen ini ditulis):** kalimat "Akses selamanya ke semua materi kursus" di `resources/views/emails/new-enrollment.blade.php` harus sudah diganti di server produksi, bukan hanya di repo. Kalimat itu dikirim ke SETIAP peserta web baru; begitu 730 diisi, ia salah untuk semuanya. L-8 sengaja tidak mengubah email (aturan isi email tetap), jadi ini PR kecil terpisah yang harus lebih dulu.
3. **U-11 terpenuhi di kode L-9** (kursus tanpa durasi tidak dapat diperpanjang di LMS, jadi tidak pernah menjadi tanpa batas lewat pembelian; tinggal dirilis) dan pemilik sudah menjawab **U-2** (SOP pembeli web yang membeli ulang setelah habis: Manual Enrollment, "Akses s.d.", atau checkout LMS; L9-U4). Isi juga `ADMIN_WHATSAPP` (L9-U14) supaya peserta pada kursus yang tidak dapat diperpanjang punya jalur kontak. Dengan itu **prasyarat 730 kini terpenuhi di kode** (instruksi resmi L-9 bagian 6): tinggal rilis, lalu ikuti langkah di bawah.

**Menyalakan**

1. **Pastikan hanya ada SATU baris `WEB_ENROLL_ACCESS_DAYS` di `.env`.** `.env` produksi yang dibuat dari `.env.example` sesudah L-8 sudah punya baris kosong: UBAH baris itu, jangan menambah baris kedua. Bila ada dua baris, yang TERAKHIR menang: baris kosong di bawah baris `730` mematikan aturan tanpa peringatan apa pun. Hitung barisnya tanpa mencetak nilai: `grep -c '^WEB_ENROLL_ACCESS_DAYS' .env` (harus `1`).
2. Ubah `.env` mengikuti blok `.env` SOP (bagian 7), termasuk langkah penutupnya:

   ```bash
   cd <APP>
   umask 022
   cp .env ~/env-lms-asli-<tag>                          # cadangan untuk rollback; hapus setelah stabil
   cp .env .env.baru
   # sunting .env.baru lewat File Manager: tulis  WEB_ENROLL_ACCESS_DAYS=730   (ANGKA SAJA)
   php ~/validasi-env.php .env.baru && mv .env.baru .env  # hanya menimpa bila sintaks lolos
   php artisan optimize:clear
   curl -s -o /dev/null -w '%{http_code}\n' https://<domain-lms>/    # harus 200
   ```

   Nilai berspasi TANPA tanda kutip (`730 hari`) membuat `.env` tidak terbaca dan seluruh LMS 500; `validasi-env.php` menangkapnya sebelum `mv` (bagian 2). Tulis `730` saja.
3. **Cache konfigurasi.** Bila konfigurasi pernah di-cache (ada `bootstrap/cache/config.php`), nilai baru TIDAK berlaku sampai cache dibersihkan. `php artisan optimize:clear` di akhir blok SOP di atas sudah membersihkannya (ikut mengosongkan cache lain; aman, lihat `docs/ops/CRON-CPANEL.md` bagian 7 butir 6). Bila Anda tidak menjalankan langkah itu, jalankan `php artisan config:clear` (lebih sempit) atau hapus `bootstrap/cache/config.php` lewat File Manager (aman: berkas itu hanya dibuat ulang oleh `config:cache`). Bila Terminal tidak tersedia, pola cron sekali jalan dari `docs/INSTRUKSI-DEV-PAKET-A.md` bagian Deploy dapat dipakai (hapus cron-nya setelah 1 sampai 2 menit); itu jalur cadangan, bukan jalur utama.
4. **Verifikasi nilai per kunci:**

   ```bash
   php artisan config:show services.lms.web_enroll_access_days
   ```

   Hasil yang benar: `services.lms.web_enroll_access_days ........ 730`. Nilai `null` atau kosong berarti aturan MATI (cache lama, salah ketik, atau `.env` belum tertimpa). **JANGAN** menjalankan `config:show services.lms` (tanpa kunci): perintah itu mencetak `LMS_API_KEY`.
5. **Uji dengan data baru.** Minta satu `/enroll` untuk email uji dan kursus uji yang BELUM pernah terdaftar (baris yang sudah ada tidak berubah sama sekali, jadi uji pada peserta lama tidak membuktikan apa pun). Lalu buka Admin, Manual Enrollment, dan baca kolom "Akses s.d.": harus terisi sekitar 730 hari dari sekarang. Buka juga email pendaftaran uji itu dan pastikan baris akses berbunyi "Akses ke semua materi kursus sampai {tanggal}. Perpanjangan tersedia di LMS menjelang masa akses berakhir." (bukan "selamanya"): itu satu-satunya bukti bahwa kode L-9 benar-benar aktif di server (rilis cPanel tanpa SSH bisa gagal diam-diam karena cache bootstrap). Bila masih "selamanya", kosongkan lagi `WEB_ENROLL_ACCESS_DAYS` (bagian "Mematikan kembali") dan periksa rilisnya sebelum ada pendaftaran sungguhan. Hapus enrollment ujinya sesudahnya.
6. **Cari peringatan** (seharusnya kosong): `grep -h "WEB_ENROLL_ACCESS_DAYS terisi" storage/logs/laravel*.log`. Pola `laravel*.log` cocok untuk `laravel.log` (`LOG_STACK=single`) maupun `laravel-YYYY-MM-DD.log` (`LOG_STACK=daily`). Setelah berjalan, periksa juga jejak U-2: `grep -h "masa aksesnya sudah habis" storage/logs/laravel*.log` (hanya berisi id enrollment dan kursus).

**Mematikan kembali**

1. Kosongkan nilainya (tetap SATU baris; jangan menghapus baris lalu menambah yang lain di tempat berbeda) lewat langkah 2 di atas, bersihkan cache konfigurasi (langkah 3), dan verifikasi dengan `config:show` per kunci (hasil `null` atau kosong).
2. **Yang TIDAK dibatalkan saat dimatikan:**
   - Enrollment yang sudah dibuat berbatas **tetap berbatas** dan tetap habis pada tanggalnya. Tidak ada penghapusan massal batas.
   - Pada mode mati, `/enroll` kembali mereset enrollment berbatas menjadi tanpa batas SETIAP kali dipanggil untuk pasangan peserta-kursus itu (perilaku E17), termasuk yang dibuat saat mode aktif **dan yang hasil pembelian LMS**. Jadi mematikan lalu ada panggilan ulang dari web akan memutihkan batasnya. Bila hanya ingin menjeda, ketahui bahwa jendela mode mati memiliki efek ini (diuji).
   - Enrollment yang di-reset menjadi tanpa batas tidak kembali berbatas bila aturan dinyalakan lagi (keputusan 3: yang sudah tanpa batas tidak diubah).
   - Cache konfigurasi yang dibuat sebelum rilis L-8 tidak memuat kuncinya: `config()` mengembalikan null dan aturan MATI, tanpa galat (diuji dengan cache yang kuncinya sengaja dibuang). Bila nilai sudah diisi tetapi tidak berlaku, curigai cache.

## 6. Tugas pemilik

1. Pastikan **U-6** (teks email "Akses selamanya"; diganti di kode oleh L-9, tinggal dirilis) dan **U-11** (kursus tanpa durasi; diselesaikan di kode oleh L-9) sudah dirilis, dan jawab **U-2** (pembeli web yang membeli ulang setelah habis; SOP admin) sebelum mengisi 730. U-6 adalah prasyarat keras, bukan saran. Periksa juga bahwa semua kursus yang dijual punya `access_duration_days` = 365 dan `ADMIN_WHATSAPP` terisi.
2. Isi `WEB_ENROLL_ACCESS_DAYS=730` di `.env` produksi mengikuti bagian 5 (rahasia tidak terlibat; nilai ini bukan rahasia).
3. Jadwalkan `enrollments:remind-expiring` atau jalankan manual sebelum sekitar 20 Nov 2028 (untuk pendaftaran Des 2026).
4. Samakan kalimat masa akses di situs web utama (di luar repo ini) dengan 730 hari, dan beri tahu developer web utama bahwa `/enroll` ulang tidak lagi memperpanjang dan tidak lagi memulihkan akses yang sudah habis.
5. Tentukan SOP admin untuk peserta web yang membeli ulang setelah habis: ubah "Akses s.d." lewat Admin, Manual Enrollment (jalur pemulihan yang ada). Operator dapat menemukan kasusnya lewat catatan log `notice` (bagian 3), bukan hanya lewat keluhan.
6. Pastikan semua kursus yang dijual lewat web punya `access_duration_days` (U-11); kursus tanpa durasi menjadikan peserta web berbatas 730 hari tetapi pembeli LMS tanpa batas.

## 7. Tes

| Berkas | Isi |
|---|---|
| `tests/Unit/WebEnrollAccessParseTest.php` | penguraian ketat (semua baris tabel bagian 2) |
| `tests/Feature/WebEnrollAccessConfigTest.php` | bawaan suite = mode mati; `.env.example` kosong; `config/services.php` dimuat di proses terpisah; `config:cache`, `config:show` per kunci, dan cache LAMA tanpa kunci (dibuat dengan membuang kunci dari berkas cache, lalu aplikasi dimuat dengan cache itu); peringatan log tanpa nilai dan tanpa data pribadi; saluran log yang rusak tidak menggagalkan pendaftaran |
| `tests/Feature/WebEnrollAccessModeOffTest.php` | matriks kasus 1 sampai 8 di bawah semua konfigurasi mati, identik dengan blok E17 lama (pembanding diferensial); baris baru = SATU INSERT tanpa tanggal dan tanpa UPDATE susulan; tanpa catatan log |
| `tests/Feature/WebEnrollAccessModeOnTest.php` | 730 hari tepat dengan waktu dibekukan (juga dengan zona waktu aplikasi Asia/Jakarta), atomik, baris yang ada tidak disentuh, panggilan ulang, cancelled, rollback, catatan log `notice` untuk baris habis (isi, ketiadaan data pribadi, kapan tidak muncul, log rusak), dampak lintas fitur |
| `tests/Feature/Security/WebEnrollAccessRaceTest.php` | dua koneksi nyata (simulasi urutan, bukan proses paralel) |
| `tests/Feature/Security/PostsWebEnroll.php` | bantuan bersama |

Penjaga suite: bila env proses tes memuat `WEB_ENROLL_ACCESS_DAYS` terisi (mis. salinan `.env` produksi), tes `konfigurasi_bawaan_suite_adalah_mode_mati` dan satu tes lama E17 akan gagal. Penjaga ini hanya MENDETEKSI. `phpunit.xml` sengaja tidak disentuh (U-8: menyematkan `WEB_ENROLL_ACCESS_DAYS` kosong di sana menunggu persetujuan pemilik karena berkas itu di luar daftar berkas L-8). Jalankan suite dari shell bersih: `env -i PATH="$PATH" HOME="$HOME" DB_DATABASE=<db> php artisan test`.

## 8. Penyesuaian setelah #51 dan #52 merge (dan #50 untuk `CRON-CPANEL.md`)

Berkas berikut berada di PR terbuka saat L-8 dikerjakan, jadi **tidak disunting** di sini supaya tidak konflik. Setelah PR-nya merge, sesuaikan kalimat berikut. Letak ditulis dengan **nomor bagian dan awal kalimat**, bukan nomor baris, karena #51 dan #52 masih berubah (nomor baris pada cabangnya sudah bergeser sekali). Logika masa akses di `EnrollmentApiController` kini ada di fungsi `grantAccess()`; rujukan "baris 80-84" ke berkas itu sudah usang.

**Status setelah #50, #51, #52 merge (dikerjakan di L-9, `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`):**

| Baris di tabel | Status |
|---|---|
| `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` §9.5 "Masa akses." | **DIKERJAKAN di L-9** (kalimat penggantinya dipakai; ditambah butir "Email pendaftaran.") |
| `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` §9.5 "Sudah punya akses." | **DIKERJAKAN di L-9** (kalimat tambahan dipakai) |
| `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` §13.1 jalur B | **DIKERJAKAN di L-9** |
| `docs/ops/CRON-CPANEL.md` §11 "Yang tidak diingatkan:" | **DIKERJAKAN di L-9** (ditambah butir "belum dijadwalkan" dan baris cron yang disarankan, tidak dipasang) |
| `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` empat baris (§2, §5, §7, §8) | **TIDAK dikerjakan**: kontrak final dikunci dengan hash. Kalimat penggantinya (diperbarui untuk keadaan setelah L-9, termasuk keputusan perpanjangan di LMS) ada di dokumen L-9 bagian 9 dan menunggu keputusan pemilik (L9-U7) |

Tabel di bawah dipertahankan apa adanya sebagai catatan asal.

| Berkas (PR) | Letak (bagian, awal kalimat) | Kalimat sekarang | Usulan penggantinya |
|---|---|---|---|
| `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` (#51) | §2 Ruang lingkup v1, butir "Penjualan web utama **lewat `lms-sales`**" | "Peserta dari web utama (akses tanpa batas) tidak masuk feed `lms-sales`." | "Peserta dari web utama (akses tanpa batas, atau 730 hari bila `WEB_ENROLL_ACCESS_DAYS` diisi) tidak masuk feed `lms-sales`." |
| `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` (#51) | §5 Tugas LMS, paragraf "**Tugas terpisah, bukan prasyarat integrasi:**" | "**Tugas terpisah, bukan prasyarat integrasi:** aturan akses web utama sekarang tanpa batas (E17 di `EnrollmentApiController`). Untuk menerapkan 2 tahun, bagian itu diubah supaya hanya enrollment baru yang berbatas, dan panggilan ulang tidak memperpanjangnya." | "**Selesai (L-8):** aturan akses web utama 2 tahun dikerjakan di `EnrollmentApiController::grantAccess` dan hanya hidup bila env `WEB_ENROLL_ACCESS_DAYS` diisi (bawaan kosong = tanpa batas). Hanya enrollment baru yang berbatas dan panggilan ulang tidak memperpanjangnya. Lihat `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md`." |
| `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` (#51) | §7 Jadwal, paragraf "**L-7 (PR lanjutan LMS dari `main`, ...**", kalimat "Aturan akses web utama 2 tahun (§8 butir 4) ..." | "Aturan akses web utama 2 tahun (§8 butir 4) bukan bagian L-7 dan tidak dikerjakan sebelum pemilik menjawab aturannya." | "Aturan akses web utama 2 tahun (§8 butir 4) bukan bagian L-7; dikerjakan sebagai L-8 setelah pemilik menjawab aturannya (`docs/paket-e/L8-AKSES-WEB-2-TAHUN.md`)." |
| `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` (#51) | §8 Masih terbuka, butir 4 | "Aturan akses web utama (2 tahun) sebagai tugas terpisah di LMS." | Coret dari daftar "Masih terbuka" atau ubah menjadi "L-8 selesai di kode; tinggal menyalakan `WEB_ENROLL_ACCESS_DAYS=730` di produksi, dengan prasyarat di `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` bagian 5." |
| `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` (#52) | §9.5 Perbedaan yang dialami pembeli, butir "**Masa akses.**", kalimat "Peserta yang didaftarkan web lewat `POST /api/v1/enroll` ..." | "Peserta yang didaftarkan web lewat `POST /api/v1/enroll` mendapat akses **tanpa batas** (`EnrollmentApiController.php` baris 80-84). Aturan akses 2 tahun untuk web (L-8) belum dikerjakan dan menunggu jawaban pemilik atas tiga aturan usulan." | "Peserta yang didaftarkan web lewat `POST /api/v1/enroll` mendapat akses **730 hari** bila `WEB_ENROLL_ACCESS_DAYS=730` sudah dinyalakan di produksi, selain itu tanpa batas (`EnrollmentApiController::grantAccess`). Hanya enrollment baru yang berbatas; panggilan ulang tidak memperpanjang dan tidak memulihkan akses yang sudah habis; enrollment lama tidak diubah." |
| `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` (#52) | §9.5, butir "**Sudah punya akses.**" | "Akses tanpa batas tidak pernah masuk jendela itu (...): pembeli web lama yang aksesnya tanpa batas tidak bisa membeli ulang kursus yang sama di LMS." | Tambahkan: "Peserta web BARU yang berbatas (L-8) masuk jendela itu pada 30 hari terakhir dan bisa memperpanjang lewat checkout LMS dengan harga LMS." |
| `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` (#52) | §13.1 Tiga jalur, tabel, baris jalur B "`/enroll` dari web", kolom masa akses | "**Tanpa batas** (`EnrollmentApiController.php` baris 80-84)" | "**730 hari** untuk enrollment baru bila `WEB_ENROLL_ACCESS_DAYS=730` menyala, selain itu tanpa batas (`EnrollmentApiController::grantAccess`)" |
| `docs/ops/CRON-CPANEL.md` (#50) | §11 Pengingat masa akses 30 hari, butir "Yang tidak diingatkan:" | "Yang tidak diingatkan: akses tanpa batas (`expires_at` kosong, termasuk semua enrollment lama dan peserta dari web utama), yang sudah habis, dan yang dibatalkan." | "... akses tanpa batas (`expires_at` kosong, termasuk semua enrollment lama dan peserta web utama selama `WEB_ENROLL_ACCESS_DAYS` kosong; peserta web BARU yang berbatas ikut diingatkan) ..." |

Dokumen yang SUDAH diperbarui di L-8 (tidak berada di PR terbuka): `docs/paket-e/E17-MASA-AKSES.md` (catatan menunjuk ke sini) dan `docs/integrasi-web-utama/README.md` (catatan masa akses di bagian 4).

## 9. Yang belum diverifikasi

- PHP 8.2 produksi: kode menghindari fitur 8.3 (tanpa konstanta bertipe), tetapi suite hanya dijalankan di PHP 8.3.
- Perilaku `config:cache` dan `config:show` per kunci di cPanel nyata (diuji di sandbox lewat berkas cache sementara), dan apakah produksi memakai `config:cache`.
- Balapan sungguhan: tes balapan memakai dua koneksi berurutan, bukan dua proses paralel; deadlock atau gap-lock pada beban nyata tidak teruji.
- Isi produksi: jumlah enrollment web yang sudah ada dan tampilan visual halaman kelas untuk peserta web berbatas (hanya kodenya yang dibaca).
- Log nyata di cPanel: kegagalan penulisan log hanya disimulasikan dengan jalur yang tidak bisa dibuat (`/proc/...`) di sandbox; catatan `notice` dan peringatan dibuktikan lewat event `MessageLogged`, bukan dengan membaca berkas log produksi.
- Pengaturan zona waktu produksi: tes memakai `app.timezone` = UTC (bawaan) dan Asia/Jakarta; zona dengan DST tidak diuji (hitungan hari kalender dapat berbeda 1 jam dari N x 24 jam di zona seperti itu; produksi UTC atau WIB tidak terpengaruh).
