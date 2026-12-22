# L-9: Perpanjangan peserta web di LMS dan teks masa akses yang benar

Lanjutan L-8 (`docs/paket-e/L8-AKSES-WEB-2-TAHUN.md`) dan E17 (`docs/paket-e/E17-MASA-AKSES.md`). Setelah L-8 menyala (`WEB_ENROLL_ACCESS_DAYS=730`), peserta dari web utama berbatas waktu. Dua pertanyaan pemilik: (A) apakah mereka bisa memperpanjang di LMS, dan (B) apakah semua teks yang menyebut lama akses benar untuk akses tanpa batas MAUPUN berbatas. Hal yang belum diputuskan ada di `docs/paket-e/USULAN-KEPUTUSAN-L9.md` (L9-U1 sampai L9-U9).

## 1. Ringkasan

1. **Jalur perpanjangan peserta web sudah benar** (bagian A, bukti di bagian 3). Peserta yang dibuat otomatis oleh `POST /api/v1/enroll` bisa mengatur kata sandi lewat tautan atur-password, masuk, melihat tawaran perpanjangan di dasbor, halaman kelas, dan halaman program, menerima pengingat 30 hari, membeli perpanjangan lewat checkout LMS, dan aksesnya diperpanjang dengan aturan E17. Tidak ditemukan cacat di jalur itu, jadi **`Enrollment.php`, `CheckoutService`, `Transaction`, `TransactionCode`, kode FMS, dan `EnrollmentApiController` tidak disentuh** (selisih terhadap `origin/main` kosong).
2. **Satu teks yang salah diperbaiki: email pendaftaran** (bagian B). Kalimat "Akses selamanya ke semua materi kursus" dikirim kepada setiap penerima. Sekarang: bila `expires_at` terisi, "Akses ke semua materi kursus sampai {tanggal}" (WIB); bila tanpa batas, kalimat lama **persis** (keluaran view lama dan baru identik byte-demi-byte). Ini memenuhi prasyarat keras U-6 dari L-8, **setelah kode L-9 dirilis**.
3. **Satu petunjuk admin diperjelas** (`course-edit.blade.php`, "Masa Akses"): "Kosong = akses tanpa batas waktu" menyesatkan karena satu pembelian pada kursus tanpa durasi mengubah peserta web berbatas menjadi tanpa batas.
4. **Celah nyata yang TIDAK diperbaiki** karena menyentuh kode uang, model, atau kebijakan yang belum diputuskan: kursus tanpa durasi (L9-U2), harga dan durasi perpanjangan (L9-U3), pembayaran ulang setelah habis (L9-U4), teks umum halaman program bagi peserta berbatas (L9-U5), pengingat belum dijadwalkan (L9-U6), kalimat usang di kontrak final (L9-U7), tombol "Perpanjang akses" mati untuk kursus tidak terbit (L9-U8), email konfirmasi perpanjangan (L9-U9). Dua teks yang kurang tepat bagi peserta web berbatas ditemukan peninjau dan dicatat (bukan diubah) di L9-U5: layar pembayaran perpanjangan ("12 bulan sejak pembelian") dan halaman program kursus tanpa durasi ("tanpa batas waktu").
5. Dokumen yang boleh disentuh sudah diperbarui (bagian 5.2). Kontrak final `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` **tidak diedit**; usulan kalimatnya ada di bagian 9.

Mode bawaan (`WEB_ENROLL_ACCESS_DAYS` kosong) tidak berubah untuk semua enrollment tanpa batas, termasuk teks email.

## 2. Aturan yang berlaku untuk peserta web (setelah L-8 dan L-9)

| Hal | Aturan | Sumber |
|---|---|---|
| Masa akses pendaftaran baru lewat `/enroll` | `WEB_ENROLL_ACCESS_DAYS` kosong: tanpa batas. Terisi 730: sekarang + 730 hari. Enrollment yang sudah ada tidak diubah | L-8, `EnrollmentApiController::grantAccess` |
| `/enroll` ulang | tidak memperpanjang, tidak memulihkan akses yang sudah habis (jejak operator: satu log `notice` berisi hanya `enrollment_id` dan `course_id`) | keputusan pemilik 2, U-2 |
| Jendela perpanjangan | 30 hari terakhir (`RENEWAL_WINDOW_DAYS`) sampai kapan pun sesudah habis | E17 |
| Tombol "Perpanjang akses" | dasbor, sidebar halaman kelas, halaman program (kartu, bar ponsel, penutup, banner) | E17 |
| Checkout perpanjangan | harga LMS (`courses.price`), dihitung dari tanggal habis (di dalam jendela) atau dari sekarang (sesudah habis); durasi = `access_duration_days` kursus (365), **bukan 730** | E17, L9-U3 |
| Kursus tanpa `access_duration_days` | pembelian mengubah peserta berbatas menjadi **tanpa batas** | `grantByPurchase`, L9-U2 |
| Pengingat 30 hari | peserta web berbatas ikut; yang tanpa batas tidak | `enrollments:remind-expiring` |
| Email pendaftaran | berbatas: tanggal habis (WIB); tanpa batas: kalimat lama | L-9 |
| Perpanjangan murni (status tidak berubah) | tidak mengirim email pendaftaran lagi | `wasRecentlyCreated || wasChanged('status')` |

## 3. Bukti ujung ke ujung (bagian A)

Semua diukur dengan permintaan HTTP nyata di MariaDB dan MySQL 8, waktu dibekukan di 21 Des 2026 10.00 UTC (17.00 WIB), `WEB_ENROLL_ACCESS_DAYS=730`, kursus `price=299000` dan `access_duration_days=365`, Snap dipalsukan (`fakeSnap()`), lunas lewat `CheckoutService::applyGatewayStatus(settlement)`. Peserta dibuat dari `POST /api/v1/enroll`, kata sandi diatur lewat token reset nyata (`POST /reset-password`), lalu `POST /login`. Berkas tes: `tests/Feature/PesertaWebPerpanjanganLmsTest.php`.

| Skenario | Hasil terukur | Tes |
|---|---|---|
| **Akun** | respons `/enroll` tidak berubah bentuk (tanpa `expires_at`, usulan U-5 tidak dikerjakan); `users.created_via` NULL (bukan akun tamu, jadi `users:prune-guest` tidak menyentuhnya); atur sandi, masuk, 302 ke dasbor | `test_peserta_web_mendapat_akun_otomatis...` |
| **Hari ke-1** | dasbor dan kelas menulis "Akses berlaku s.d. 20 Desember 2028"; tanpa tombol perpanjang; `checkout.show` mengarahkan ke kelas dan tidak membuat transaksi (tidak bisa beli ganda) | `test_hari_1_...` |
| **Hari ke-701** (29 hari sebelum habis) | dasbor, kelas, dan halaman program menawarkan "Perpanjang akses" dengan tanggal 20 Desember 2028; banner halaman program memuat "tidak ada hari yang hilang" | `test_hari_701_dasbor_kelas_dan_program...` |
| Pengingat hari ke-701 | hari 100: tidak ada; dry-run hari 701: 1 penerima tanpa menulis penanda; nyata: tepat 1 pengingat, subjek "Masa akses kelas Anda segera berakhir - {judul}", "berakhir pada 20 Desember 2028 (29 hari lagi)", tombol ke `checkout.show`, tautan ke kelas, tanpa harga/"730"/"365"; notifikasi database menunjuk `/courses/{slug}`; idempoten; yang tanpa batas tidak diingatkan; sesudah perpanjangan tidak diingatkan lagi | `test_hari_701_pengingat_...` (2 tes) |
| Checkout dan pelunasan hari ke-701 | transaksi `pending` Rp299.000; lunas: `expires_at` **20 Des 2029 10.00** (= tanggal habis lama + 365, tanpa hari yang hilang), tetap satu enrollment, **tidak ada** email pendaftaran kedua, halaman sukses "Akses berlaku s.d. 20 Desember 2029" | `test_hari_701_checkout_perpanjangan...` |
| Layar pembayaran hari ke-701 | memuat "Akses 12 bulan sejak pembelian" (teks aturan pembelian yang sama untuk semua pembeli), padahal hasilnya dihitung dari tanggal habis lama (sekitar 13 bulan sejak pembelian). Teks hanya mengurangi janji, tidak merugikan pembeli. DIKUNCI apa adanya; L9-U5 | `test_hari_701_layar_pembayaran_perpanjangan_...` |
| `/enroll` ulang hari ke-701 dan sesudah perpanjangan | tidak mengubah apa pun | `test_hari_701_enroll_ulang...` |
| **Hari ke-731** (sudah habis) | kelas: 302 ke halaman program dengan pesan "Masa akses kelas berakhir pada 20 Desember 2028. Perpanjang akses untuk melanjutkan belajar."; dasbor: "Masa akses berakhir pada 20 Desember 2028" + "Perpanjang akses" dan kelasnya tetap tampil; halaman program: banner "berakhir pada 20 Desember 2028", "Nilai, progres, dan sertifikat Anda tetap tersimpan", tombol "Perpanjang Akses" | `test_hari_731_kelas_terkunci...` |
| **`/enroll` ulang sesudah habis (U-2)** | HTTP 200 `success=true`, `expires_at` tidak berubah (tidak dipulihkan), tanpa email baru, **tepat satu** log `notice` "Pendaftaran ulang dari web utama untuk enrollment yang masa aksesnya sudah habis: akses tidak dipulihkan." dengan konteks hanya `enrollment_id` dan `course_id`; tanpa nama, email, atau kunci API | `test_hari_731_enroll_ulang...` |
| Checkout dan pelunasan hari ke-731 | `expires_at` **21 Des 2029 10.00** (= sekarang + 365, hari sejak habis tidak diganti karena akses memang tertutup); akses pulih (`userHasAccess`, kelas 200); `/enroll` sesudahnya tidak mengubah | `test_hari_731_checkout_perpanjangan...` |
| Lupa kata sandi hari ke-731 | `QueuedResetPassword` terkirim; tautan masuk dengan tujuan `/checkout/{slug}` mengantar ke checkout dan transaksi dibuat | `test_hari_731_lupa_kata_sandi...` |
| **Batas jendela** | hari 699: di luar jendela, `checkout.show` ke kelas; hari 700 (tepat 30 hari): di dalam, transaksi dibuat; hari 729: di dalam; hari 730: tidak punya akses tetapi `canRenew()` benar | `test_batas_jendela...` |
| **Kursus gratis** (`price=0`, 365) dalam jendela | `expires_at` + 365 dari tanggal habis, tanpa transaksi, tanpa email pendaftaran kedua | `test_kursus_gratis_dalam_jendela...` |
| **Bundel** | A di jendela + B baru (180 hari): A +365 dari tanggal habis, B = sekarang + 180; A habis: A = sekarang + 365; A di LUAR jendela (hari 100) + B belum dimiliki: bundel boleh dibeli dan A ikut +365 dari tanggal habis (aturan E17 untuk semua pembeli); semua kursus dimiliki di luar jendela: ditolak | 3 tes bundel |
| **FMS** (kode tidak disentuh) | perpanjangan hari ke-701 menulis baris outbox dengan `access_start` = tanggal habis lama dan `access_end` = yang baru (dibaca per kunci, instan dibandingkan) | `test_perpanjangan_peserta_web_menulis_periode...` |
| **Kursus tanpa durasi** | peserta web tetap dapat 730 hari; satu pembelian di hari ke-701 membuat `expires_at` **NULL** (tanpa batas). Perilaku ini DIKUNCI apa adanya sampai ada keputusan (L9-U2) | `test_kursus_tanpa_durasi...` |

## 4. Yang diubah di kode

| Berkas | Perubahan |
|---|---|
| `app/Notifications/NewEnrollmentNotification.php` | argumen view `accessLine` dan metode statis `accessLine(?CarbonInterface): ?string`. Tanpa properti, konstruktor, `implements`, atau `via()` baru |
| `resources/views/emails/new-enrollment.blade.php` | hanya satu baris: `{{ $accessLine ?? 'Akses selamanya ke semua materi kursus' }}` |
| `resources/views/livewire/admin/course-edit.blade.php` | dua kalimat petunjuk di blok "Masa Akses" |

Kalimat email:

| Keadaan `expires_at` | Kalimat |
|---|---|
| NULL (tanpa batas) | `Akses selamanya ke semua materi kursus` (lama, persis) |
| 2028-12-20 10:00 UTC | `Akses ke semua materi kursus sampai 20 Desember 2028` |
| sudah lewat saat dikirim (admin memilih tanggal lampau) | tanggal itu, apa adanya |

Tanggal: hari kalender WIB tanpa jam (`translatedFormat('d F Y')` pada zona `Enrollment::REPORT_TIMEZONE`), pola yang sama dengan email pengingat, halaman kelas, dasbor, dan halaman program. 16:59:59 UTC tampil 20 Desember, 17:00:00 UTC tampil 21 Desember. Bulan berbahasa Indonesia ("01 Mei 2029", "17 Agustus 2029"). Format `d` memberi nol di depan, sama dengan pola repo.

Yang TIDAK berubah dan dikunci tes: kapan email dikirim (`wasRecentlyCreated || wasChanged('status')`), siapa penerimanya, `ShouldQueue`, `via()` = mail + database, `toArray()`, subjek, tombol, `CheckoutService` (selisih nol).

**Model dimuat ulang saat antrean jalan.** `Notification` memakai `SerializesModels`: bila email diantrekan (`API_RESET_MAIL_MODE=queue`, pembelian di checkout, pendaftaran manual), enrollment dibaca ulang dari basis data saat worker memprosesnya, jadi email menampilkan batas akses yang berlaku PADA SAAT dikirim, bukan snapshot saat diantrekan (terbukti dengan antrean `database` dan `queue:work --once`). Pada mode `after_response` (bawaan `/enroll`) model berasal dari memori proses yang sama. Baris enrollment yang dihapus sebelum job jalan membuat job gagal `ModelNotFoundException`: perilaku lama, tidak berubah.

### Komentar kode

Komentar yang menyatakan "web utama = tanpa batas" sudah diperbarui oleh L-8 (`Enrollment.php`, `EnrollmentApiController.php`, `WebEnrollAccess.php`, `config/checkout.php`, `config/services.php`, `RemindExpiringEnrollments.php`); L-9 menambah komentar di `NewEnrollmentNotification`. Satu komentar yang masih berbunyi lama ada di kode FMS (`app/Services/Fms/AccessPeriodCalculator.php`: "tanpa batas, mis. peserta web utama") dan **sengaja tidak disentuh** (kode FMS dilarang). Komentar itu benar selama mode mati, dan tetap benar untuk enrollment lama.

## 5. Peta teks masa akses

Pencarian: `git grep -n -i 'selamanya\|seumur hidup\|lifetime\|tanpa batas\|akses.*tahun\|akses.*bulan\|masa akses'` atas `app`, `resources`, `config`, `lang`, `routes`. `lang/id.json` tidak memuat klaim akses. Kelas: **B** benar; **S** salah atau menyesatkan bagi peserta web berbatas; **K** hanya komentar; **N** bukan klaim masa akses.

### 5.1 Kode

| # | Letak | Teks | Kelas | Tindakan |
|---|---|---|---|---|
| K1 | `resources/views/emails/new-enrollment.blade.php` | "Akses selamanya ke semua materi kursus" (setiap penerima) | S (benar hanya untuk NULL) | **DIUBAH** (bagian 4) |
| K2 | `livewire/admin/course-edit.blade.php` | "Kosong = akses tanpa batas waktu." | S (menyesatkan, lihat L9-U2) | **DIUBAH** |
| K3 | idem, kalimat di atasnya | "peserta yang sudah terdaftar dan peserta dari web utama tidak berubah" | B tetapi tidak lengkap | **DIPERJELAS** |
| K4 | `app/Support/ProgramClaims.php` (`accessDuration`, `accessBenefit`) | "tanpa batas waktu" bila durasi NULL/<=0; "Akses materi 12 bulan" | B untuk calon pembeli; **S bagi peserta web berbatas pada kursus tanpa durasi**: terukur oleh peninjau, sejak hari ke-1 halaman program menulis "Akses tanpa batas waktu" dan FAQ "tanpa batas waktu setelah pembelian", dan di jendela perpanjangan banner "berlaku sampai {tanggal}" tampil BERSAMAAN dengan klaim itu. Klaim keliru bagi peserta itu; satu-satunya mitigasi sekarang adalah syarat operasional SQL nomor 1 (bagian 7) sebelum 730 diisi | tidak diubah (menyentuh `ProgramPage`, `CourseController`, dan tiga view serta banyak tes tampilan); L9-U2 dan L9-U5 |
| K5 | `app/Support/ProgramPage.php` (`accessSentence`, FAQ `{akses}` lewat `config/program_pages.php`) | "Masa akses kelas 12 bulan sejak pembelian" / "tanpa batas waktu setelah pembelian" | sama dengan K4 (kalimat tentang PEMBELIAN) | tidak diubah; L9-U5 |
| K6 | `ProgramClaims::accessRule` dan pemakainya (kartu beli, ringkasan checkout, syarat pembelian, layar pembayaran) | "Akses 12 bulan sejak pembelian" | B bagi pembeli baru dan pembeli sesudah habis (hanya bila durasi > 0). **Kurang tepat bagi perpanjangan di dalam jendela**: layar pembayaran (ringkasan pesanan dan syarat pembelian) yang dilihat peserta yang memperpanjang menulis "12 bulan sejak pembelian", padahal dihitung dari tanggal habis (hari ke-701: sekitar 13 bulan sejak pembelian). Teks hanya mengurangi janji. Kartu beli di halaman program memang disembunyikan bagi yang sudah punya akses, tetapi layar pembayaran tidak | tidak diubah (dikunci tes); L9-U5 |
| K7 | `checkout/success.blade.php` | "Tuntaskan N modul dalam masa akses {12 bulan / tanpa batas waktu}" dan baris "Akses berlaku s.d. {tanggal}" | B (tanggal nyata dari `expires_at`) | tidak diubah |
| K8 | `courses/show.blade.php`, `livewire/classroom/show.blade.php`, `Classroom/Show.php`, `Course/Completion.php`, `livewire/user/dashboard.blade.php`, `Hooks/EnforceCourseAccess.php` | tanggal nyata dari `expires_at` (WIB, `d F Y`) | B (terukur untuk peserta web) | tidak diubah |
| K9 | `emails/expiring-access-reminder.blade.php`, `ExpiringAccessReminderNotification` | "berakhir pada {tanggal} ({n} hari lagi)", "tidak ada hari yang hilang" | B untuk peserta web (terukur) | tidak diubah |
| K10 | `admin/manual-enrollment.blade.php`, `ManualEnrollment.php` | "tanpa batas" untuk pendaftaran manual, kolom "Akses s.d." | B | tidak diubah |
| K11 | `config/program_pages.php` (`access_text_default` '12 bulan') | cadangan bila kolom belum ada | B (730 hari tetap >= 12 bulan); komentarnya usang tetapi tidak salah | tidak diubah |
| K12 | `config/program_pages.php` (frasa terlarang `seumur hidup`) | daftar frasa yang dilarang | B | tidak diubah |
| K13 | komentar di `Enrollment.php`, `RemindExpiringEnrollments.php`, `config/checkout.php`, `EnrollmentApiController.php`, `config/services.php` | NULL = tanpa batas, web tanpa batas "selama env kosong" | K, benar (L-8) | tidak diubah |
| K14 | `app/Services/Fms/AccessPeriod*.php`, `FmsOutbox` | "tanpa batas" | K/N, kode FMS | tidak disentuh |
| T18 | `promo-code-manager.blade.php` "Selamanya"; `promos/show.blade.php` "Berlaku Selamanya" | masa berlaku KODE PROMO | N | tidak diubah |
| T19 | komentar JS di `quiz-player.blade.php`, `payment/show.blade.php` | "selamanya" (tombol macet) | K | tidak diubah |
| T20 | `config/session.php` | "Session Lifetime" | N | tidak diubah |
| T21 | `course-curriculum`, `post-test-manager`, `quiz-player`, `completion-not-passed`, `post-test-player` | "tanpa batas" = batas waktu/percobaan kuis | N | tidak diubah |
| T22 | `how-it-works`, `compare`, `about`, `hero-section` | "kapan saja", "tanpa batasan usia" | N (jam belajar, bukan durasi akses) | tidak diubah |
| T23 | data basis data: `course_faqs.answer`, kolom konten `courses` | isian admin; bisa memuat "selamanya"/"seumur hidup" | **unverified** (tidak terlihat dari repo) | SQL pemeriksaan di bagian 7 |

`tests/Feature/TeksMasaAksesPenjagaTest.php` memindai kata `selamanya|seumur hidup|lifetime` di `app`, `resources`, `config`, `lang`, dan `routes` dan membandingkannya dengan daftar berkas yang sudah ditinjau di atas. Bila kata itu muncul di tempat baru, tes gagal dan pengembang diminta meninjau apakah itu klaim masa akses yang benar untuk peserta berbatas sebelum menambah daftar. Penjaga ini hanya **jaring pengaman tiga kata**, bukan bukti bahwa semua klaim durasi benar: frasa lain ("tanpa batas", "12 bulan", "masa akses") ditinjau manual di tabel ini. Komentar kode PHP di `app`, `config`, dan `routes` tidak dihitung (bukan teks yang dibaca peserta, jadi komentar tak terkait seperti "token lifetime" tidak memerahkan CI); view, `lang`, dan string kode dihitung utuh, termasuk salinan view lama yang tertinggal di `resources`.

### 5.2 Dokumen

| # | Berkas, letak | Tindakan |
|---|---|---|
| D1 | `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` §9.5 butir "Masa akses." | **diubah** (kalimat usulan L-8 bagian 8) dan ditambah butir "Email pendaftaran." |
| D2 | idem §9.5 butir "Sudah punya akses." | **ditambah** satu kalimat (peserta web baru yang berbatas ikut jendela perpanjangan) |
| D3 | idem §13.1 tabel, jalur B | **diubah** (730 hari bila menyala, selain itu tanpa batas) |
| D4 | `docs/ops/CRON-CPANEL.md` bagian 11 | **diubah**: peserta web berbatas ikut diingatkan; perintah belum dijadwalkan; baris cron yang disarankan (tidak dipasang). Hanya bagian 11 |
| D5 | `docs/paket-e/E17-MASA-AKSES.md` | **ditambah**: email pendaftaran berbatas, peserta web berbatas ikut pengingat, baris tabel audit |
| D6 | `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` bagian 4, 5, 6, 8 | **ditandai** dikerjakan di L-9 atau tidak dikerjakan |
| D7 | `docs/paket-e/USULAN-KEPUTUSAN-L8.md` U-6, U-7, U-11 | satu baris status per butir |
| D8 | `docs/integrasi-web-utama/README.md` bagian 4, baris "Masa akses" | **ditambah** satu kalimat |
| D9 | `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` | **DILARANG disunting** (final, dikunci dengan hash). Usulan kalimat di bagian 9 |

## 6. Pengingat 30 hari dan penjadwalan

- Peserta web berbatas **ikut diingatkan** (terbukti, bagian 3): tanggal WIB, "(n hari lagi)" menurut kalender WIB, "tidak ada hari yang hilang" (benar: perpanjangan dihitung dari tanggal habis), tombol ke `checkout.show`, tautan ke kelas. Email tidak menyebut harga atau lama perpanjangan, jadi tidak menjanjikan hal yang belum diputuskan (L9-U3). Tamu yang belum masuk dan menekan tombol dibawa ke formulir checkout tamu (`GuestCheckoutController::form` menyimpan tujuan checkout; diukur pada tahap rancangan, tanpa tes khusus); tautan masuk dengan tujuan checkout mengantar kembali ke checkout (terukur dan dikunci tes).
- **Perintah belum dijadwalkan di mana pun.** `routes/console.php` hanya memuat `notifications:send-reminders` dan `program:flyers`, dan `schedule:run` LMS belum dipasang di produksi, jadi tanpa tindakan pemilik tidak ada pengingat yang pernah terkirim. L-9 sengaja **tidak** menambah entri scheduler di kode: itu mengubah perilaku saat `schedule:run` dipasang dan menyentuh bagian 7 `CRON-CPANEL.md` yang dikunci tes (`ProgramFlyerDocsAccuracyTest`). Sebagai gantinya `docs/ops/CRON-CPANEL.md` bagian 11 memuat baris cron tersendiri (pola `fms:*`, bukan `schedule:run`), **tidak dipasang oleh kode atau PR ini**:

  `41 3 * * * /usr/local/bin/ea-php82 <APP>/artisan enrollments:remind-expiring >> ~/remind-expiring.log 2>&1`

  Tanpa `flock`: perintah punya pengaman sendiri (dilewati bila job pengingat sebelumnya masih di antrean, dan klaim atomik per enrollment). Jalankan `--dry-run` dulu. Pasang paling lambat akhir Okt 2027 (pembeli LMS berdurasi 365 hari paling awal Des 2026 setelah admin mengisi durasi, jadi pengingat pertamanya sekitar Nov 2027; perkiraan dari aturan, bukan data produksi) dan pasti sebelum 20 Nov 2028 untuk peserta web yang mendaftar Des 2026.
- Belum ada pengingat "akses sudah habis" (L9-U6).
- **Batasan pra-ada (E17), tidak diubah di L-9:** `ExpiringAccessReminderNotification` memuat ulang enrollment saat worker menjalankannya. Bila `expires_at` menjadi NULL atau enrollment diperpanjang setelah pengingat diantrekan dan sebelum worker jalan (jendela sebesar jeda antrean: spasi `REMINDER_SPACING_SECONDS` per email, worker cPanel 1 job per menit), job gagal dengan galat (tanpa email; tercatat di `failed_jobs`) atau emailnya menyebut tanggal yang sudah berubah. Terukur oleh peninjau dengan antrean `database`. Jarang, dan tidak khusus peserta web; perbaikannya (lewati bila `expires_at` kosong atau di luar jendela) ada di kode E17, di luar L-9.

## 7. Pemeriksaan data di produksi (SQL read-only untuk phpMyAdmin, tanpa kode)

Sintaksnya sudah dicoba di MariaDB 10.11 dan MySQL 8.0 (hasil kosong pada data uji). Jalankan sebelum mengisi 730, dan jangan menempelkan isi `.env` atau hasil yang memuat data pribadi ke tempat lain.

```sql
-- 1. Kursus terbit tanpa durasi akses. HARUS kosong sebelum 730 diisi (L9-U2).
SELECT id, title FROM courses
WHERE status = 'published' AND (access_duration_days IS NULL OR access_duration_days <= 0);

-- 2. Jawaban FAQ yang menyebut akses selamanya / seumur hidup / tanpa batas (isian admin).
SELECT id, course_id FROM course_faqs WHERE answer REGEXP 'selamanya|seumur hidup|tanpa batas';

-- 3. Isian kursus lain dengan kata yang sama (judul, deskripsi, poin "Yang Anda dapatkan", isi halaman).
SELECT id, title FROM courses
WHERE CONCAT_WS(' ', title, headline, price_note, description, long_description,
                CAST(key_takeaways AS CHAR), CAST(includes AS CHAR), CAST(page_content AS CHAR))
      REGEXP 'selamanya|seumur hidup|lifetime|tanpa batas';
```

Kata "tanpa batas" di FAQ atau isian bisa sah (mis. batas percobaan kuis); periksa maknanya satu per satu, jangan diganti otomatis. Jawaban (1) dan (3) menentukan apakah peserta web berbatas akan membaca klaim yang bertentangan dengan tanggal habis mereka.

## 8. Tugas pemilik

Sebelum mengisi `WEB_ENROLL_ACCESS_DAYS=730` (urutan):

1. Rilis kode L-9 lewat rilis baku (`docs/SOP-RILIS-CPANEL.md`). Dengan itu prasyarat keras U-6 (email "Akses selamanya") terpenuhi. Rilis cPanel tanpa SSH bisa gagal diam-diam (cache bootstrap), jadi buktikan di langkah 4: email pendaftaran uji harus berbunyi "sampai {tanggal}".
2. Jalankan SQL bagian 7. Isi `access_duration_days` (365) untuk semua kursus terbit yang dijual lewat web (L9-U2). Perbaiki isian FAQ/kursus yang menyebut "selamanya" atau "seumur hidup".
3. Jawab L9-U2 (kursus tanpa durasi), L9-U3 (harga dan durasi perpanjangan), dan L9-U4 (SOP peserta web yang membayar ulang setelah habis; jalur yang ada: checkout LMS, atau admin mengubah "Akses s.d." di Manual Enrollment).
4. Isi 730 mengikuti `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` bagian 5, termasuk langkah uji (langkah 5): selain kolom "Akses s.d.", buka email pendaftaran uji dan pastikan baris akses berbunyi "Akses ke semua materi kursus sampai {tanggal}", bukan "selamanya". Bila masih "selamanya", kosongkan lagi `WEB_ENROLL_ACCESS_DAYS` dan periksa rilisnya.

Setelah itu (tidak menghalangi 730 tetapi tidak boleh terlupa): pasang cron `enrollments:remind-expiring` (bagian 6) paling lambat akhir Okt 2027; samakan kalimat masa akses di situs web utama (di luar repo) dengan 730 hari; putuskan L9-U5 sampai L9-U9.

## 9. Usulan penyesuaian kontrak, butuh keputusan pemilik

`docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` adalah dokumen final yang dikunci dengan hash dan **tidak diedit di L-9** (sha256 saat L-9 dikerjakan: `07e5f756d15831d9a990cf924c0d5038914010739212d03164ebf243d89f9455`; gerbang: `git diff origin/main -- docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` kosong). Empat kalimatnya kini usang. Dampak praktis bagi feed `lms-sales` nol (peserta web tidak masuk feed). Bila pemilik setuju, terbitkan versi kontrak baru (hash baru) dengan kalimat berikut:

| Letak (bagian, awal kalimat) | Kalimat sekarang | Usulan penggantinya |
|---|---|---|
| §2 Ruang lingkup v1, butir "Penjualan web utama **lewat `lms-sales`**" (baris 29) | "Peserta dari web utama (akses tanpa batas) tidak masuk feed `lms-sales`." | "Peserta dari web utama (akses tanpa batas, atau 730 hari bila `WEB_ENROLL_ACCESS_DAYS` diisi) tidak masuk feed `lms-sales`." |
| §5 Tugas LMS, paragraf "**Tugas terpisah, bukan prasyarat integrasi:**" (baris 177) | "aturan akses web utama sekarang tanpa batas (E17 di `EnrollmentApiController`). Untuk menerapkan 2 tahun, bagian itu diubah supaya hanya enrollment baru yang berbatas, dan panggilan ulang tidak memperpanjangnya." | "**Selesai (L-8, L-9):** aturan akses web utama 2 tahun ada di `EnrollmentApiController::grantAccess` dan hanya hidup bila env `WEB_ENROLL_ACCESS_DAYS` diisi (bawaan kosong = tanpa batas). Hanya enrollment baru yang berbatas dan panggilan ulang tidak memperpanjangnya. Perpanjangan peserta web berjalan lewat checkout LMS (E17). Lihat `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` dan `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`." |
| §7 Jadwal, paragraf "**L-7 (PR lanjutan LMS dari `main`, ...**" (baris 207) | "Aturan akses web utama 2 tahun (§8 butir 4) bukan bagian L-7 dan tidak dikerjakan sebelum pemilik menjawab aturannya." | "Aturan akses web utama 2 tahun (§8 butir 4) bukan bagian L-7; dikerjakan sebagai L-8 dan L-9 (`docs/paket-e/L8-AKSES-WEB-2-TAHUN.md`, `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`)." |
| §8 Masih terbuka, butir 4 (baris 236) | "Aturan akses web utama (2 tahun) sebagai tugas terpisah di LMS." | Coret dari daftar "Masih terbuka", atau ubah menjadi "L-8 dan L-9 selesai di kode; tinggal menyalakan `WEB_ENROLL_ACCESS_DAYS=730` di produksi, dengan prasyarat di `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` bagian 5." |

## 10. Tes

Berkas BARU (tidak ada tes lama yang diubah atau dihapus; `git diff --name-status origin/main...HEAD -- tests` hanya berisi `A`). Semua lulus di MariaDB dan MySQL 8; tidak ada `assertSame` berurutan atas array asosiatif dari kolom json; tes yang melewati checkout memalsukan Snap dengan `ConfiguresMidtransForTests::fakeSnap()`; waktu dibekukan dengan `Carbon::setTestNow` dan dikembalikan di `tearDown`; zona waktu PHP yang diubah tes dikembalikan.

| Berkas | Isi |
|---|---|
| `tests/Feature/EmailPendaftaranMasaAksesTest.php` | kalimat lama persis untuk akses tanpa batas (blok HTML utuh; sama dengan view tanpa variabel), tanggal benar untuk berbatas (batas hari WIB, bulan Indonesia, `app.timezone` WIB), tanpa teks Inggris dan frasa terlarang, jalur penerima nyata (web 730, web mode mati, reaktivasi, gratis, berbayar, kursus tanpa durasi, manual admin), pengiriman tidak berubah, antrean (model dimuat ulang; worker `database` nyata) |
| `tests/Feature/PesertaWebPerpanjanganLmsTest.php` | skenario bagian 3 (19 tes) |
| `tests/Feature/TeksMasaAksesPenjagaTest.php` | penjaga kata klaim masa akses (komentar kode PHP tidak dihitung), petunjuk admin, teks calon pembeli tidak berubah, dokumen L-9 (8 tes) |
| `tests/Feature/TanggalMasaAksesHariWibTest.php` | tanggal masa akses di tampilan peserta adalah hari kalender WIB pada batas yang jatuh pada hari UTC berbeda (11 Januari 2027 00.30 WIB = 10 Januari 2027 17.30 UTC): dasbor, halaman kelas, pesan kelas terkunci, halaman program, notifikasi pengingat, kemurnian `accessLine` (10 tes). Ditambahkan setelah audit mutasi: tes lain memakai 10.00 UTC sehingga zona waktu yang salah tidak terlihat |

Hasil suite penuh (cabang L-9 berdasar `main` 7a47e80, pada kode yang sama dengan komit tindak lanjut tinjauan; sesudahnya hanya dokumen yang berubah dan tes dokumennya dijalankan ulang; `php artisan test` dari shell bersih `env -i`, DB dan storage milik sendiri; jumlah tes dasar 3734):

| Basis data | Tes | Lulus | Gagal | Nama kegagalan dibanding baseline `main` 7a47e80 |
|---|---|---|---|---|
| MariaDB 10.11 | 3796 | 3792 | 4 | identik: 4 tes yang melewati checkout tanpa Snap palsu (Midtrans tak terjangkau di sandbox), pra-ada |
| MySQL 8.0.46 | 3796 | 3782 | 14 | identik: 4 tes Midtrans yang sama + 10 tes lama yang membandingkan urutan kunci JSON, pra-ada |

Selisih lulus terhadap baseline = **+62** = jumlah tes baru (25 + 19 + 8 + 10). Tidak ada nama kegagalan baru di kedua basis data. Kegagalan pra-ada itu diperbaiki di PR terpisah (#54) dan tidak disentuh di sini.

Selama pekerjaan `origin/main` maju ke 3229f89 (PR #54 dan #55 merge) dan kemudian ke c6300d5 (PR #56, hanya dokumen; selisih kode dan tes terhadap 3229f89 kosong). Cabang L-9 tidak di-rebase; `git merge-tree --write-tree HEAD origin/main` keluar 0 (tanpa konflik, termasuk `docs/ops/CRON-CPANEL.md`, karena L-9 hanya menyunting bagian 11). Pada pohon hasil merge itu, berkas tes baru, tes dokumen cron PR #55 (`FmsCronFlockDocsTest`), dan tes lama terkait masa akses dijalankan lagi: hasilnya di bagian 11.

## 11. Yang belum diverifikasi

Sudah diverifikasi pada pohon hasil `git merge-tree --write-tree HEAD origin/main` (L-9 + `main` c6300d5), di MariaDB dan MySQL 8, dengan `php artisan test` per berkas dari salinan pohon itu (DB dan storage milik sendiri): `EmailPendaftaranMasaAksesTest` (25), `PesertaWebPerpanjanganLmsTest` (19), `TeksMasaAksesPenjagaTest` (8), `TanggalMasaAksesHariWibTest` (10), `EnrollmentAccessExpiryTest` (43), `EnrollmentRenewalWindowTest` (18), `WebEnrollAccessModeOnTest` (35), `WebEnrollAccessModeOffTest`, `Fms/FmsCronFlockDocsTest` (9, tes dokumen cron PR #55), `ProgramFlyerDocsAccuracyTest`, `ElearningClaimsScanTest`, `EmailBahasaIndonesiaTest`, dan `ApiContractL3L4Test`: semuanya lulus di kedua basis data (386 tes, 0 gagal di masing-masing; empat kegagalan Midtrans pra-ada di `EnrollmentAccessExpiryTest` dan `EnrollmentRenewalWindowTest` hilang di pohon ini karena perbaikan PR #54). Suite penuh pohon hasil merge dijalankan oleh peninjau pada `main` 3229f89 (kode sama dengan c6300d5) dan lulus: MariaDB 3990 lulus 0 gagal, MySQL 8 3990 lulus 0 gagal, yaitu sebelum 12 tes tindak lanjut ditambahkan; setelah itu hanya berkas di atas yang dijalankan ulang pada pohon hasil merge (bukan suite penuh), sedangkan suite penuh cabang L-9 ada di bagian 10.

Belum diverifikasi:

- PHP 8.2 (produksi): sandbox PHP 8.3.6; kode baru tidak memakai fitur 8.3.
- SMTP dan antrean produksi (worker cron 1 job per menit): diuji dengan antrean `database` dan transport `array`, bukan SMTP nyata. Tampilan visual email (klien email, mode gelap) tidak diperiksa; hanya teks.
- Midtrans sungguhan: Snap dipalsukan; pelunasan lewat `applyGatewayStatus`.
- Data produksi: jumlah peserta web, apakah semua kursus punya durasi, isi FAQ dan konten (SQL bagian 7 disediakan, tidak dijalankan di produksi).
- Layar "email sudah terdaftar" pada checkout tamu (milik E1): yang terukur hanya tautan masuk dengan tujuan checkout.
- Zona waktu aplikasi (sebagian terverifikasi): `Classroom/Show` mengubah `expires_at` ke UTC sebelum menyimpannya (`accessUntil`, `accessExpiredAt`) dan view membacanya sebagai UTC, jadi tanggal di kelas benar untuk `APP_TIMEZONE` berapa pun (diukur peninjau dengan UTC, Asia/Jakarta, dan America/New_York). Email pendaftaran memakai objek tanggal dengan zonanya sendiri (diukur di enam zona). Tes memakai `app.timezone` UTC kecuali yang sengaja mengubahnya; nilai `.env` produksi tidak diperiksa.
- Pengingat 30 hari tidak pernah berjalan di produksi; hanya perintah dan notifikasinya yang diuji.
- Satu kursus per skenario; kombinasi dengan sertifikat terbit atau kuis berjalan saat akses habis mengandalkan tes E17 yang sudah ada.

## 12. Tindak lanjut tinjauan dan audit mutasi

Tiga peninjau (kepatuhan, klaim, ketahanan) dan satu audit mutasi (40 mutan; 31 terbunuh, 8 selamat, 1 setara) memeriksa komit sebelum tindak lanjut ini. Tidak ada temuan yang menuntut perubahan kode aplikasi, kode uang, atau model; seluruh tindak lanjut berupa tes dan dokumen.

| Temuan | Tindakan |
|---|---|
| Tujuh mutan zona waktu selamat (dasbor, halaman program, halaman kelas, pesan kelas terkunci, notifikasi database pengingat; sertifikat di dasbor) karena semua tes memakai 10.00 UTC | **Dikerjakan:** `TanggalMasaAksesHariWibTest` (10 tes) memakai batas yang jatuh pada hari UTC berbeda. Tiap mutan (hapus konversi WIB di titiknya) diperiksa dibunuh tes baru ini |
| Mutan `accessLine` yang mengubah zona waktu objek argumen (hampir setara di produksi) | **Dikerjakan:** tes kemurnian di berkas yang sama |
| Mutan `whereNotNull('expires_at')` dibuang pada pengingat | Setara (di SQL `NULL > now()` bukan benar, himpunan penerima sama); tidak ada tindakan |
| Penjaga kata klaim rapuh terhadap komentar kode dan jumlah kemunculan; larangan `@` di bagian 11 cron terlalu ketat | **Dikerjakan:** komentar kode PHP tidak dihitung (terbukti: versi lama merah oleh satu komentar "token lifetime" di `app/`, versi baru hijau); larangan `@` diganti pola alamat email; docblok dan bagian 5.1 menyebut penjaga ini hanya jaring pengaman tiga kata. Salinan view lama yang tertinggal di `resources/` tetap merahkan penjaga (disengaja: itu klaim lama yang masih terkirim) |
| Layar pembayaran perpanjangan menulis "12 bulan sejak pembelian" | **Dicatat dan dikunci tes** (K6 diklasifikasi ulang; L9-U5) |
| Halaman program kursus tanpa durasi menulis "tanpa batas waktu" bagi peserta web berbatas | **Dicatat** (K4; L9-U2 dan L9-U5 dipertegas: mitigasi = SQL nomor 1 sebelum 730 diisi). Perbaikan menyentuh `ProgramPage`, `CourseController`, dan tiga view, jadi ditunda |
| Kalimat email hanya tanggal, akses habis pada instan; 730 hari bukan dua tahun kalender | **Dicatat** (L9-U1); tanpa perubahan kode. Locale bulan sudah dikunci `id` di `config/app.php` |
| Dokumen L-8 baris "isi dan syarat pengiriman email tidak berubah" dan butir prasyarat 2 yang saling bertentangan; langkah uji pemilik tidak memeriksa email nyata | **Dikerjakan:** dua kalimat diluruskan, langkah uji ditambah pemeriksaan email (L-8 bagian 5 langkah 5 dan bagian 8 dokumen ini) |
| Bagian 11 cron menyebut "belum dijadwalkan" dua kali; bagian 11 dokumen ini menyebut asumsi UTC yang ternyata sudah dinormalkan kode; suite penuh pohon hasil merge disebut belum dijalankan | **Dikerjakan:** rumusan digabung, butir zona waktu diperbarui, hasil suite penuh peninjau dicatat (bagian 11) |
| Pra-ada, di luar L-9: pengingat gagal atau menyesatkan bila enrollment berubah antara klaim cron dan eksekusi worker; log pendaftaran manual admin memuat nama; enrollment dihapus sebelum antrean jalan; Pint menandai `NewEnrollmentNotification.php` (sudah demikian di base; CI tidak menjalankan Pint) | **Tidak diubah.** Yang pertama dicatat di bagian 6 dan L9-U6 karena menyangkut pengingat peserta web; sisanya tugas terpisah (kode E17, `ManualEnrollment`) |
