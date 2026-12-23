# L-9: Perpanjangan peserta web di LMS dan teks masa akses yang benar

Lanjutan L-8 (`docs/paket-e/L8-AKSES-WEB-2-TAHUN.md`) dan E17 (`docs/paket-e/E17-MASA-AKSES.md`). Setelah L-8 menyala (`WEB_ENROLL_ACCESS_DAYS=730`), peserta dari web utama berbatas waktu. Instruksi resmi (auditor, 22 Des 2026) memutuskan dua hal, dan dokumen ini melaporkan kenyataan akhirnya: (A) peserta web yang aksesnya hampir habis atau sudah habis **memperpanjang di LMS saja**, dan (B) semua teks yang menyebut lama akses benar untuk akses tanpa batas MAUPUN berbatas. Hal yang belum diputuskan ada di `docs/paket-e/USULAN-KEPUTUSAN-L9.md` (L9-U1 sampai L9-U14).

Dokumen ini menggambarkan kode sebagaimana adanya sekarang. Versi awal pekerjaan ini dibuat sebelum instruksi resmi tiba (hanya kalimat email berbatas, tes ujung ke ujung, dan usulan keputusan); sesudah instruksi resmi dilaksanakan seutuhnya dan versi awal disesuaikan. Riwayat singkatnya ada di bagian 13.

## 1. Ringkasan

1. **Keputusan pemilik (U-7, 22 Des 2026):** peserta web yang aksesnya hampir habis atau sudah habis memperpanjang di LMS saja: tombol "Perpanjang Akses", checkout LMS, **harga LMS** (`courses.price`), **aturan masa akses LMS** (`courses.access_duration_days`, saat ini 365 hari; dari tanggal habis bila akses masih berlaku, dari tanggal bayar bila sudah habis; E17). **Web utama tidak menjual perpanjangan.** Perpanjangan adalah penjualan checkout LMS biasa, jadi masuk outbox FMS lewat `lms-sales` seperti penjualan LMS lain (kontrak §1 butir 8, K-U1; terbukti oleh tes, bagian 3).
2. **Satu syarat "dapat diperpanjang di LMS"**: `Course::renewableInLms()` = kursus terbit DAN `price` > 0 DAN `access_duration_days` > 0. Tiga syarat itu dulu tersebar atau tidak diperiksa; sekarang satu tempat, dipakai oleh SEMUA tempat yang menampilkan atau memproses perpanjangan (bagian 4): halaman program (kartu beli, bar ponsel, penutup, blok perbandingan, banner), halaman kelas (sidebar, blok pratinjau, penolakan aksi, halaman selesai), dasbor, `CheckoutController::show` dan `showBundle`, dan email pengingat. Pembantu `App\Support\AccessRenewal` menggandengkannya dengan `Enrollment::canRenew()` yang sudah ada (kapan boleh): `Enrollment` tidak disentuh.
3. **Bila syarat tidak terpenuhi** (kursus draf, gratis, atau tanpa lama akses NULL/0) bagi peserta berbatas yang aksesnya tinggal <= 30 hari atau sudah habis: tidak ada tombol beli atau perpanjangan; gantinya teks "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." dengan tautan WhatsApp admin (`ProgramContent::whatsappUrl`; tersembunyi bila `ADMIN_WHATSAPP` kosong; pesan terisi hanya memuat judul kursus); checkout lewat URL mengarah kembali ke kelas dengan pesan yang sama (302, **bukan 404**, nol transaksi, `expires_at` tidak berubah, Snap tidak dipanggil, **tidak pernah akses gratis atau tanpa batas**); email pengingat tetap terkirim dengan teks dan tautan admin, bukan tombol checkout; bundel yang akan memperpanjang atau melepas batas kursus seperti itu ditolak dengan pesan yang sama.
4. **Email pendaftaran dengan kalimat resmi** (melunasi U-6): `expires_at` terisi: "Akses ke semua materi kursus sampai {tanggal, WIB}. Perpanjangan tersedia di LMS menjelang masa akses berakhir."; `expires_at` kosong: "Akses ke semua materi kursus tanpa batas waktu."; kursus yang tidak dapat diperpanjang di LMS: "... sampai {tanggal}. Hubungi admin untuk perpanjangan." (penyesuaian, L9-U10). Kalimat "Akses selamanya" tidak ada lagi di `resources/`. Email invoice dan pembayaran tidak memuat klaim akses; halaman berhasil bayar sudah menulis tanggal nyata (bagian 5).
5. **Kode uang tidak disentuh:** `CheckoutService`, `Transaction`, `TransactionCode`, `Enrollment`, kode FMS, `EnrollmentApiController`, migrasi, `phpunit.xml`, `.github`, `composer.*`, dan kontrak final tidak berubah (selisih terhadap `origin/main` kosong; bagian 4.5). Sisa risiko transaksi perpanjangan yang sudah dibuat ditutup di komponen admin `CourseEdit` (bukan di kode uang): pengosongan "Lama akses" ditolak selama transaksi seperti itu masih hidup (**L9-U11**, bagian 4.4).
6. Tabel "Selesai bila" (instruksi bagian 5) ke tes ada di bagian 3.4.

Mode bawaan (`WEB_ENROLL_ACCESS_DAYS` kosong) tidak berubah untuk semua enrollment tanpa batas, kecuali kalimat email ("tanpa batas waktu").

## 2. Aturan yang berlaku untuk peserta web (setelah L-8 dan L-9)

| Hal | Aturan | Sumber |
|---|---|---|
| Masa akses pendaftaran baru lewat `/enroll` | `WEB_ENROLL_ACCESS_DAYS` kosong: tanpa batas. Terisi 730: sekarang + 730 hari. Enrollment yang sudah ada tidak diubah | L-8, `EnrollmentApiController::grantAccess` |
| `/enroll` ulang | tidak memperpanjang, tidak memulihkan akses yang sudah habis (jejak operator: satu log `notice` berisi hanya `enrollment_id` dan `course_id`) | keputusan pemilik 2, U-2 (di luar lingkup L-9: L9-U4) |
| Jendela perpanjangan | 30 hari terakhir (`RENEWAL_WINDOW_DAYS`) sampai kapan pun sesudah habis | E17 |
| Perpanjangan peserta web | **dilakukan di LMS; web tidak menjual perpanjangan.** Tombol "Perpanjang Akses" di dasbor, sidebar kelas, halaman program (kartu, bar ponsel, penutup, perbandingan, banner), dan email pengingat | keputusan pemilik U-7, instruksi resmi L-9 |
| Syarat "dapat diperpanjang di LMS" | `Course::renewableInLms()`: terbit, `price` > 0, `access_duration_days` > 0. Selain itu: tanpa tombol; teks + tautan admin | instruksi resmi L-9 3.1 dan 3.2 |
| Checkout perpanjangan | harga LMS (`courses.price`), dihitung dari tanggal habis (di dalam jendela) atau dari sekarang (sesudah habis); durasi = `access_duration_days` kursus (365), **bukan 730** | E17, L9-U3 (diputuskan) |
| Checkout pada kursus yang tidak dapat diperpanjang | peserta berbatas di jendela atau sesudah habis: 302 ke kelas dengan pesan "hubungi admin"; tanpa transaksi, tanpa akses gratis atau tanpa batas | L-9 |
| Pembeli baru, pendaftar ulang yang dibatalkan, peserta tanpa batas, peserta di luar jendela | tidak berubah (alur lama; dikunci tes kontrol) | E17 |
| Penjualan perpanjangan di FMS | baris outbox `kind=sale`, payload `source=lms_checkout`, periode akses = tanggal habis lama sampai baru (di jendela) atau tanggal bayar sampai baru (sesudah habis); bukan `ACCESS_PERIOD_MISSING` | kontrak FMS, K-U1 |
| Pengingat 30 hari | peserta web berbatas ikut; yang tanpa batas tidak. Kursus yang dapat diperpanjang: tombol checkout; yang tidak: teks + tautan admin | `enrollments:remind-expiring` |
| Email pendaftaran | tiga kalimat resmi (bagian 4.2) | instruksi resmi L-9 3.3 |
| Perpanjangan murni (status tidak berubah) | tidak mengirim email pendaftaran lagi | `wasRecentlyCreated || wasChanged('status')` |

## 3. Bukti

Semua diukur dengan permintaan HTTP nyata di MariaDB dan MySQL 8, waktu dibekukan di 21 Des 2026 10.00 UTC (17.00 WIB), `WEB_ENROLL_ACCESS_DAYS=730`, kursus `price=299000` dan `access_duration_days=365`, Snap dipalsukan (`fakeSnap()`), lunas lewat `CheckoutService::applyGatewayStatus(settlement)`. Peserta dibuat dari `POST /api/v1/enroll`.

### 3.1 Jalur kursus yang dapat diperpanjang (`tests/Feature/PesertaWebPerpanjanganLmsTest.php`)

| Skenario | Hasil terukur | Tes |
|---|---|---|
| **Akun** | respons `/enroll` tidak berubah bentuk (tanpa `expires_at`, usulan U-5 tidak dikerjakan); `users.created_via` NULL (bukan akun tamu, jadi `users:prune-guest` tidak menyentuhnya); atur sandi, masuk, 302 ke dasbor | `test_peserta_web_mendapat_akun_otomatis...` |
| **Hari ke-1** | dasbor dan kelas menulis "Akses berlaku s.d. 20 Desember 2028"; tanpa tombol perpanjang; `checkout.show` mengarahkan ke kelas dan tidak membuat transaksi (tidak bisa beli ganda) | `test_hari_1_...` |
| **Hari ke-701** (29 hari sebelum habis) | dasbor, kelas, dan halaman program menawarkan "Perpanjang akses" dengan tanggal 20 Desember 2028; banner halaman program memuat "tidak ada hari yang hilang" | `test_hari_701_dasbor_kelas_dan_program...` |
| Pengingat hari ke-701 | hari 100: tidak ada; dry-run hari 701: 1 penerima tanpa menulis penanda; nyata: tepat 1 pengingat, subjek "Masa akses kelas Anda segera berakhir - {judul}", "berakhir pada 20 Desember 2028 (29 hari lagi)", tombol ke `checkout.show`, tautan ke kelas, tanpa harga/"730"/"365"; notifikasi database menunjuk `/courses/{slug}`; idempoten; yang tanpa batas tidak diingatkan; sesudah perpanjangan tidak diingatkan lagi | `test_hari_701_pengingat_...` (2 tes) |
| Checkout dan pelunasan hari ke-701 | transaksi `pending` Rp299.000 (harga LMS); lunas: `expires_at` **20 Des 2029 10.00** (= tanggal habis lama + 365, tanpa hari yang hilang), tetap satu enrollment, **tidak ada** email pendaftaran kedua, halaman sukses "Akses berlaku s.d. 20 Desember 2029" | `test_hari_701_checkout_perpanjangan...` |
| Layar pembayaran hari ke-701 | memuat "Akses 12 bulan sejak pembelian" (teks aturan pembelian yang sama untuk semua pembeli), padahal hasilnya dihitung dari tanggal habis lama (sekitar 13 bulan sejak pembelian). Teks hanya mengurangi janji. DIKUNCI apa adanya; L9-U5 | `test_hari_701_layar_pembayaran_perpanjangan_...` |
| `/enroll` ulang hari ke-701 dan sesudah perpanjangan | tidak mengubah apa pun | `test_hari_701_enroll_ulang...` |
| **Hari ke-731** (sudah habis) | kelas: 302 ke halaman program dengan pesan "Masa akses kelas berakhir pada 20 Desember 2028. Perpanjang akses untuk melanjutkan belajar."; dasbor: "Masa akses berakhir pada 20 Desember 2028" + "Perpanjang akses"; halaman program: banner "berakhir pada 20 Desember 2028", tombol "Perpanjang Akses" | `test_hari_731_kelas_terkunci...` |
| **`/enroll` ulang sesudah habis (U-2)** | HTTP 200 `success=true`, `expires_at` tidak berubah (tidak dipulihkan), tanpa email baru, **tepat satu** log `notice` dengan konteks hanya `enrollment_id` dan `course_id`; tanpa nama, email, atau kunci API | `test_hari_731_enroll_ulang...` |
| Checkout dan pelunasan hari ke-731 | harga LMS Rp299.000; `expires_at` **21 Des 2029 10.00** (= sekarang + 365); akses pulih (`userHasAccess`, kelas 200); `/enroll` sesudahnya tidak mengubah | `test_hari_731_checkout_perpanjangan...` |
| Lupa kata sandi hari ke-731 | `QueuedResetPassword` terkirim; tautan masuk dengan tujuan `/checkout/{slug}` mengantar ke checkout dan transaksi dibuat | `test_hari_731_lupa_kata_sandi...` |
| **Batas jendela** | hari 699: di luar jendela, `checkout.show` ke kelas; hari 700 (tepat 30 hari): di dalam, transaksi dibuat; hari 729: di dalam; hari 730: tidak punya akses tetapi `canRenew()` benar | `test_batas_jendela...` |
| **Penjualan masuk outbox FMS sebagai `lms-sales` biasa** | perpanjangan hari ke-701: semua baris `kind=sale`, payload `event=sale.paid` dan `source=lms_checkout`, `gross_amount` 299000, bukan `ACCESS_PERIOD_MISSING`; `access_start` = tanggal habis lama, `access_end` = yang baru. Perpanjangan hari ke-731: `access_start` = tanggal bayar, `access_end` = tanggal bayar + 365. `/enroll` dan perpanjangan yang ditolak (gratis) tidak menulis baris outbox. Dibaca per kunci dan dibandingkan sebagai instan (urutan kunci objek json tidak dijamin MySQL 8) | 3 tes FMS |
| **Bundel** | A di jendela + B baru (180 hari): A +365 dari tanggal habis, B = sekarang + 180; A habis: A = sekarang + 365; A di LUAR jendela (hari 100) + B belum dimiliki: bundel boleh dibeli dan A ikut +365 dari tanggal habis (aturan E17 untuk semua pembeli); semua kursus dimiliki di luar jendela: ditolak | 3 tes bundel |
| **Kursus gratis** (`price=0`, 365), hari ke-701 dan 731 | **berubah dari versi awal:** TIDAK diperpanjang gratis; 302 ke kelas dengan "Masa akses Anda berakhir 20 Desember 2028. Hubungi admin untuk perpanjangan."; `expires_at` tetap, nol transaksi, tidak ada panggilan Snap, tidak ada email pendaftaran kedua. Berlaku bagi SEMUA peserta kursus gratis berbatas (L9-U13) | `test_kursus_gratis_peserta_web_tidak_diperpanjang_gratis...` |
| **Kursus tanpa durasi**, hari ke-701 dan 731 | **berubah dari versi awal:** peserta web tetap dapat 730 hari, tetapi tanpa tombol; halaman program dan dasbor memuat kalimat resmi + tautan WhatsApp; checkout 302 ke kelas dengan pesan; `expires_at` tetap 730 hari (**tidak pernah NULL**), nol transaksi | `test_kursus_tanpa_durasi_tidak_pernah_menjadikan...` |

### 3.2 Kursus yang tidak dapat diperpanjang (`tests/Feature/PerpanjanganKursusTakDapatDiperpanjangTest.php`)

Matriks: {kursus draf, gratis, durasi NULL, durasi 0} x {hari 701 (jendela), hari 731 (habis)} x {`ADMIN_WHATSAPP` ada, kosong}.

| Permukaan | Hasil terukur |
|---|---|
| Checkout lewat URL | 302 ke `classroom.show`, flash `error` kalimat resmi; **bukan 404**; 0 transaksi; `expires_at` mentah sama; jumlah enrollment sama; `snapCalls` kosong; 0 baris outbox; status `completed` diperlakukan sama; `?promo=` dan klik berulang tidak mengubah apa pun |
| Rantai pengalihan | jendela: kelas 200 (sidebar memuat kalimat). Habis, kursus terbit: kelas 302 ke halaman program 200 (banner). Habis, kursus draf: kelas 302 ke **dasbor** 200 (halaman program draf 404 tidak dipakai). Tidak ada rantai yang berujung 404 |
| Dasbor | `data-access-admin` + kalimat resmi; tanpa `data-renew-access`, tanpa "Perpanjang akses", tanpa tautan `/checkout/{slug}`; tautan WhatsApp hanya bila nomor ada (satu tautan; pesan terisi = "Halo Admin, saya ingin memperpanjang akses kelas {judul}", tanpa nama atau email peserta); di jendela "Lanjutkan belajar" tetap ada |
| Halaman kelas | di jendela: sidebar memuat kalimat + "Hubungi Admin"; sesudah habis: 302 ke halaman program (terbit) atau dasbor (draf) dengan flash kalimat resmi. Pelajaran pratinjau bagi peserta yang habis: paragraf admin menggantikan blok "Beli Full Course". Aksi dari tab yang masih terbuka: 403 "Masa akses kelas ini sudah berakhir. Hubungi admin untuk perpanjangan." (kursus yang dapat diperpanjang tetap "Muat ulang halaman untuk memperpanjang akses.") |
| Halaman selesai (sertifikat) | peserta yang habis tanpa sertifikat: 302 ke tujuan yang hidup dengan flash kalimat resmi |
| Halaman program (terbit) | banner `data-access-admin` sekali (blok galat merah ditahan supaya pesan tidak dobel; dikunci juga DENGAN pesan yang di-flash dan lewat rantai checkout, bukan hanya pada halaman tanpa flash); tanpa tombol beli di kartu, bar ponsel, penutup, dan perbandingan, tanpa kartu promo, tanpa aturan "12 bulan sejak pembelian"; sesudah habis tombol "Hubungi Admin" di tiap posisi (hilang bila nomor kosong); di jendela "Lanjutkan Belajar" tetap. Halaman program kursus draf: 404 (pra-ada, benar) |
| Kontrol | kursus yang dapat diperpanjang pada keadaan peserta yang sama: tombol dan tautan checkout tetap, tanpa teks admin, checkout membuat transaksi; peserta tanpa batas dan peserta di luar jendela: tanpa teks admin, checkout ke kelas tanpa pesan; pembeli baru kursus tanpa durasi tetap bisa membeli, kursus draf 404; pembeli baru dan pendaftar ulang `cancelled` pada kursus gratis bergabung seperti dulu; log: tidak ada log baru (privasi) |

### 3.3 Pengingat dan bundel

| Skenario | Hasil terukur | Berkas tes |
|---|---|---|
| Pengingat untuk kursus yang tidak dapat diperpanjang | `enrollments:remind-expiring` nyata TETAP mengantrekan satu pengingat (dry-run menghitung 1; idempoten; penanda ditulis); email berisi "berakhir pada 20 Desember 2028 (29 hari lagi)", kalimat resmi, tombol "Hubungi Admin" dengan tautan `wa.me` (pesan hanya judul kursus), TANPA tautan checkout dan tanpa "Perpanjang Akses"; tanpa nomor admin: tanpa tombol dan tanpa `wa.me`; tautan "lanjutkan belajar" tetap. Notifikasi database: subjek, pesan, tipe tidak berubah; `url` = `/courses/{slug}` bila terbit, `/dashboard` bila draf. Syarat dihitung saat worker membangun email (kursus diubah menjadi gratis sebelum worker jalan: email berisi tautan admin). Worker antrean database nyata mengirim email yang sama. Tanpa teks Inggris dan frasa terlarang | `PengingatKursusTakDapatDiperpanjangTest` |
| Pengingat untuk kursus yang dapat diperpanjang | tidak berubah: tombol checkout, "tidak ada hari yang hilang", tanpa teks admin | idem (kontrol) |
| Bundel (matriks L9-U12) | peserta web 730 hari pada kursus A dalam bundel {A, B}: A gratis: hari 100 boleh (A +365 dari tanggal habis), hari 701 dan 731 ditolak; A draf: sama; A tanpa durasi atau durasi 0: ditolak di hari 100, 701, 731 (bila lunas A akan menjadi NULL); A dapat diperpanjang: boleh di ketiganya (tidak berubah). Ditolak = 302 ke kelas A dengan kalimat resmi, 0 transaksi, `expires_at` tetap, B tidak terdaftar, rantai berujung 200. Pembeli baru dan peserta tanpa batas tidak diblokir | `BundelKursusTakDapatDiperpanjangTest` |

### 3.4 Instruksi resmi bagian 5 ("Selesai bila") ke tes

| Butir | Isi | Tes yang membuktikan |
|---|---|---|
| 1 | Peserta web berbatas di kursus layak: dalam 30 hari terakhir dan sesudah habis melihat "Perpanjang Akses"; harga LMS; `expires_at` = lama + durasi atau bayar + durasi; penjualan masuk outbox sebagai `lms-sales` biasa | `PesertaWebPerpanjanganLmsTest` (hari 701, 731, batas jendela, 3 tes FMS), `PerpanjanganKursusTakDapatDiperpanjangTest::test_kursus_yang_dapat_diperpanjang_...` (kontrol) |
| 2 | Kursus draf, gratis, tanpa durasi: tanpa tombol, ada teks + tautan admin, checkout tidak 404 dan tidak pernah memberi akses tanpa batas | `PerpanjanganKursusTakDapatDiperpanjangTest` (matriks 16 keadaan x 7 permukaan), `BundelKursusTakDapatDiperpanjangTest`, `KursusDapatDiperpanjangDiLmsTest` (syarat dan tawaran), `PesertaWebPerpanjanganLmsTest` (gratis dan tanpa durasi) |
| 3 | Email pengingat untuk kursus tak layak berisi tautan admin, bukan checkout | `PengingatKursusTakDapatDiperpanjangTest` |
| 4 | "Akses selamanya" tidak ada di `resources/`; email pendaftaran menampilkan tanggal bila berbatas | `EmailPendaftaranMasaAksesTest`, `TeksMasaAksesPenjagaTest` (penjaga "selamanya", penjaga tautan checkout) |
| 5 | Pembeli LMS biasa dan peserta tanpa batas tidak berubah (tes lama hijau tanpa diubah) | seluruh tes lama (`git diff --name-status origin/main...HEAD -- tests` hanya `A`), kontrol di `PerpanjanganKursusTakDapatDiperpanjangTest` |
| 6 | Suite penuh hijau di MySQL 8 dan MariaDB | bagian 10 |

### 3.5 Pengosongan lama akses dijaga (`tests/Feature/KosongkanLamaAksesKursusTest.php`)

| Skenario | Hasil terukur |
|---|---|
| Peserta web hari 701 membuka checkout (transaksi `pending`), admin mengosongkan "Lama akses" | ditolak dengan galat di isian; `courses.access_duration_days` tetap 365; sesudah dilunasi `expires_at` = tanggal habis lama + 365 (bukan NULL). Tidak ada kolom lain yang tersimpan; pesan tanpa nama atau email peserta |
| Transaksi bundel `pending` yang memuat kursus | menahan pengosongan kursus tempat peserta berbatas; kursus lain dalam bundel yang peserta itu belum punya tidak tertahan |
| Tetap boleh | tanpa transaksi pending; sesudah lunas; status `cancelled`, `expired`, `failed`; pending lebih dari 24 jam (batas 23 jam 59 menit tertahan, 24 jam 1 menit lolos); pembeli baru, peserta tanpa batas, pendaftar `cancelled`; kursus lain; ganti angka (90) dan simpan judul; kursus yang sudah tanpa durasi; instruktur; isi kosong -> 365 -> kosong seperti tes lama E17 |
| Bertanda perlu tinjauan | tetap menahan walau lebih dari 24 jam (aturan `discardIfStale`) |
| Kunci kenyataan | pelunasan pada durasi yang dikosongkan lewat SQL langsung menghasilkan `expires_at` NULL (alasan penjaga ada di penulisnya dan SQL nomor 3 bagian 7 dipertahankan) |

Sembilan mutan pada penjaga (tanpa `enrolled()`, tanpa `expires_at` terisi, tanpa cabang bundel, tanpa status `pending`, tanpa batas 24 jam, tanpa `needs_review_at`, tanpa pemeriksaan admin, tanpa syarat "nilai tersimpan > 0", dan tanpa syarat "isian kosong") semuanya terbunuh tes.

## 4. Yang diubah di kode

### 4.1 Berkas

| Berkas | Perubahan |
|---|---|
| `app/Models/Course.php` | `renewableInLms()`: satu syarat; murni, membaca tiga atribut yang sudah dimuat (tanpa kueri) |
| `app/Support/AccessRenewal.php` (baru) | `offer(?Enrollment, Course)`: `null`, `renew`, atau `admin` (= `canRenew()` yang sudah ada DAN syarat kursus); `adminMessage()`; `adminUrl()`; `landingUrl()` (halaman program bila terbit, dasbor bila draf) |
| `app/Http/Controllers/CheckoutController.php` | `show`: peserta berbatas di jendela atau habis pada kursus yang tidak dapat diperpanjang dialihkan ke kelas dengan pesan; `showBundle`: bagian 4.3 |
| `app/Http/Controllers/CourseController.php`, `app/Support/ProgramPage.php` | mengisi `accessAdminAt` (kursus tidak dapat diperpanjang) selain `accessExpiredAt` dan `accessExpiresAt`; `ProgramPage::contactAdmin()` |
| `app/Livewire/Classroom/Show.php`, `app/Livewire/Course/Completion.php` | pesan penolakan menurut syarat; alihan ke `AccessRenewal::landingUrl()` (kursus draf yang aksesnya habis ke dasbor, bukan halaman program yang 404) |
| `app/Notifications/ExpiringAccessReminderNotification.php` | `renewUrl` hanya bila dapat diperpanjang; teks dan tautan admin dihitung hanya pada cabang tidak dapat diperpanjang; `toArray['url']` ke `/dashboard` bila kursus tidak terbit |
| `app/Notifications/NewEnrollmentNotification.php` | `accessLine(?CarbonInterface, bool): string` (bagian 4.2) |
| `resources/views/components/program/buy-button.blade.php`, `buy-card`, `buy-bar`, `compare`, `courses/show.blade.php` | prop `contactAdmin`; "Hubungi Admin" menggantikan tombol beli; kartu promo, tenggat, aturan akses, dan catatan beli disembunyikan bila `contactAdmin()`; banner `data-access-admin` |
| `resources/views/livewire/classroom/show.blade.php`, `livewire/user/dashboard.blade.php` | teks + tautan admin menggantikan tombol perpanjang (sidebar, blok "Beli Full Course", dasbor) |
| `resources/views/emails/expiring-access-reminder.blade.php`, `emails/new-enrollment.blade.php` | cabang kursus tidak dapat diperpanjang; baris akses `{{ $accessLine }}` tanpa kalimat cadangan |
| `app/Livewire/Admin/CourseEdit.php` | `clearsAccessDurationWithLiveRenewals()`: menolak pengosongan "Lama akses" selama ada transaksi perpanjangan yang masih hidup (bagian 4.4); satu-satunya penulis `courses.access_duration_days` |
| `resources/views/livewire/admin/course-edit.blade.php` | petunjuk "Masa Akses" diperbarui: kalimat versi awal yang menyebut satu pembelian mengubah peserta berbatas menjadi tanpa batas sudah tidak benar; "gratis" tidak lagi disebut sebagai jalur perpanjangan (L9-U13); "berlama akses" diganti "punya lama akses"; peringatan pengosongan (bagian 4.4) |

Kelas Tailwind BARU: **nihil** (setiap kelas pada blok tambahan disalin dari blok yang sudah ada: banner amber halaman program, tautan "Hubungi Admin" FAQ, baris tanggal dasbor, baris akses kelas, dan kelas tombol beli yang sudah ada; email memakai gaya inline). `public/build` tidak perlu dibangun ulang karena tidak ada kelas baru, tetapi pembangunan ulang di akhir (instruksi) tidak merugikan.

### 4.2 Kalimat email pendaftaran

| Keadaan | Kalimat |
|---|---|
| `expires_at` kosong | `Akses ke semua materi kursus tanpa batas waktu.` |
| terisi, kursus dapat diperpanjang di LMS | `Akses ke semua materi kursus sampai {d F Y}. Perpanjangan tersedia di LMS menjelang masa akses berakhir.` |
| terisi, kursus tidak dapat diperpanjang (draf, gratis, tanpa lama akses) | `Akses ke semua materi kursus sampai {d F Y}. Hubungi admin untuk perpanjangan.` (penyesuaian, L9-U10) |

Tanggal: hari kalender WIB tanpa jam (`translatedFormat('d F Y')` pada zona `Enrollment::REPORT_TIMEZONE`), pola yang sama dengan email pengingat, halaman kelas, dan dasbor. 16:59:59 UTC tampil 20 Desember, 17:00:00 UTC tampil 21 Desember. Bulan berbahasa Indonesia; format `d` memberi nol di depan ("01 Mei 2029"), sama dengan pola repo.

View tidak punya kalimat cadangan: pemakai view yang lupa mengirim `accessLine` gagal keras (tes), bukan mengirim klaim akses secara diam-diam. Satu-satunya pemakai view adalah `NewEnrollmentNotification`.

Yang TIDAK berubah dan dikunci tes: kapan email dikirim (`wasRecentlyCreated || wasChanged('status')`), siapa penerimanya, `ShouldQueue`, `via()` = mail + database, `toArray()`, subjek, tombol, `CheckoutService` (selisih nol).

**Model dimuat ulang saat antrean jalan.** `Notification` memakai `SerializesModels`: bila email diantrekan (`API_RESET_MAIL_MODE=queue`, pembelian di checkout, pendaftaran manual), enrollment dan kursus dibaca ulang dari basis data saat worker memprosesnya, jadi email menampilkan batas akses dan syarat kursus yang berlaku PADA SAAT dikirim, bukan snapshot saat diantrekan (terbukti dengan antrean `database` dan `queue:work --once`). Baris enrollment yang dihapus sebelum job jalan membuat job gagal `ModelNotFoundException`: perilaku lama, tidak berubah.

### 4.3 Checkout dan bundel

**`CheckoutController::show`** (peserta login). "Peserta berbatas" = enrollment berstatus `active` atau `completed` (bukan `cancelled`) dengan `expires_at` terisi yang `canRenew()`. Urutan: (1) `AccessRenewal::offer()` bernilai `admin` -> 302 ke kelas + flash `error` kalimat resmi; (2) selain itu alur lama persis: akses berlaku di luar jendela atau tanpa batas -> kelas tanpa pesan; kursus draf tanpa enrollment -> 404; kursus gratis -> `handleFreeEnrollment`; sisanya transaksi. Pembeli baru, `cancelled`, tanpa batas, di luar jendela, dan kursus yang dapat diperpanjang tidak masuk cabang baru (dikunci tes lama dan tes kontrol).

**`CheckoutController::showBundle`.** Pembelian bundel memanggil `grantByPurchase` untuk SETIAP kursus bundel, jadi bahayanya sama (kursus tanpa durasi mengosongkan batas peserta berbatas, di luar jendela pun). Aturan (usulan L9-U12): bundel ditolak (302 ke kelas kursus penghalang + kalimat resmi, 0 transaksi) bila peserta berbatas pada kursus bundel yang tidak dapat diperpanjang akan DIPERPANJANG (di jendela atau habis) atau DILEPAS batasnya (lama akses <= 0, juga di luar jendela). Di luar jendela dengan lama akses > 0 bundel tetap boleh: itu aturan E17 untuk semua pembeli (masa akses yang DIBAYAR lewat harga bundel; dikunci tes lama bundel).

### 4.4 Transaksi perpanjangan yang sudah dibuat, lalu lama akses dikosongkan (L9-U11)

`/payment/{kode}` dan webhook Midtrans melunasi transaksi yang SUDAH dibuat tanpa memeriksa kursusnya lagi (`CheckoutService`, kode uang: dilarang disentuh), dan `Enrollment::grantByPurchase` membaca `courses.access_duration_days` SAAT pelunasan. Terukur (MariaDB dan MySQL 8; dikunci tes): peserta web di jendela membuka checkout (transaksi `pending`), admin mengosongkan lama akses kursus, transaksi dilunasi -> `expires_at` **NULL** (tanpa batas). Itu satu-satunya jalur yang melanggar "tidak pernah akses tanpa batas".

Versi awal dokumen ini menyatakan risiko itu tidak dapat dijaga di luar kode uang. Itu keliru: yang perlu dijaga bukan pelunasan, melainkan penulisnya. Satu-satunya kode yang menulis `courses.access_duration_days` adalah komponen admin `App\Livewire\Admin\CourseEdit` (bukan kode uang), jadi penjaganya di sana:

- **Ditolak:** menyimpan kursus dengan "Lama akses" dikosongkan (nilai tersimpan > 0 menjadi kosong) selama ada transaksi `pending` yang masih hidup milik **peserta berbatas** pada kursus itu (enrollment `active`/`completed` dengan `expires_at` terisi), langsung (`course_id`) atau lewat bundel yang memuat kursus itu. "Masih hidup" memakai aturan `CheckoutService::discardIfStale`: dibuat paling lama 24 jam lalu, atau bertanda perlu tinjauan (tidak dibuang otomatis). Galat tampil di bawah isian "Lama akses" dan tidak ada kolom kursus yang tersimpan; jalan keluarnya: tunggu transaksi lunas atau kedaluwarsa (24 jam), atau isi angka hari.
- **Tetap boleh:** mengganti angka (tetap berbatas), mengisi dari kosong, menyimpan kolom lain, kursus yang memang sudah tanpa lama akses, pembeli baru dan peserta tanpa batas (pembelian baru pada isian kosong memang tanpa batas waktu), pendaftar `cancelled` (pelunasan memulainya dari awal sebagai pembeli baru), transaksi yang sudah lunas, dibatalkan, gagal, atau kedaluwarsa, transaksi kursus lain, dan instruktur (tidak melihat isian ini).
- **Sisa risiko yang tetap ada:** (a) transaksi `expired` yang dilunasi webhook susulan lebih dari 24 jam sesudah dibuat (gateway Midtrans umumnya sudah menutup pembayaran pada saat itu); (b) durasi dikosongkan lewat jalur selain `CourseEdit` (SQL langsung, impor, kode lain). Dua-duanya hanya dapat ditutup di `CheckoutService` atau `Enrollment::grantByPurchase` (dilarang); SQL pemeriksaan nomor 3 di bagian 7 tetap berlaku untuk keduanya. Tes `test_tanpa_penjaga_bahaya_nyata_dikunci...` mengunci kenyataan di balik penjaga itu (pelunasan pada durasi kosong menghasilkan `expires_at` NULL). Bila `grantByPurchase` kelak melindungi baris berbatas (usulan di L9-U11), penjaga ini tetap tidak merugikan.
- Bukti: `tests/Feature/KosongkanLamaAksesKursusTest.php` (bagian 3.5).

### 4.5 Gerbang yang tidak boleh berubah

`git diff origin/main -- app/Services/CheckoutService.php app/Models/Transaction.php app/Models/TransactionCode.php app/Models/Enrollment.php app/Services/Fms app/Observers app/Models/FmsOutbox.php app/Http/Controllers/Api database phpunit.xml .github composer.json composer.lock .env.example config docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` kosong; `git diff --name-status origin/main...HEAD -- tests` hanya `A`.

Komentar kode FMS (`app/Services/Fms/AccessPeriodCalculator.php`: "tanpa batas, mis. peserta web utama") sengaja tidak disentuh (kode FMS dilarang); komentar itu benar selama mode mati dan untuk enrollment lama.

## 5. Peta teks masa akses

Pencarian: `git grep -n -i 'selamanya\|seumur hidup\|lifetime\|tanpa batas\|akses.*tahun\|akses.*bulan\|masa akses'` atas `app`, `resources`, `config`, `lang`, `routes`. `lang/id.json` tidak memuat klaim akses. Kelas: **B** benar; **S** salah atau menyesatkan bagi peserta web berbatas; **K** hanya komentar; **N** bukan klaim masa akses.

`grep -rn "selamanya" resources/views` sekarang hanya menyisakan konteks yang benar: "Selamanya" / "Berlaku Selamanya" pada masa berlaku KODE PROMO (`promo-code-manager`, `promos/show`) dan dua komentar JavaScript tentang tombol yang tidak boleh macet "selamanya" (`quiz-player`, `payment/show`). Kalimat "Akses selamanya ke semua materi kursus" tidak ada lagi di `resources/` (dikunci tes).

### 5.1 Kode

| # | Letak | Teks | Kelas | Tindakan |
|---|---|---|---|---|
| K1 | `resources/views/emails/new-enrollment.blade.php` | dulu "Akses selamanya ke semua materi kursus" (setiap penerima) | S | **DIUBAH**: `{{ $accessLine }}` dengan tiga kalimat resmi (bagian 4.2) |
| K2 | `livewire/admin/course-edit.blade.php` | "Kosong = akses tanpa batas waktu." (versi awal: "...satu pembelian juga mengubah peserta berbatas menjadi tanpa batas") | S | **DIUBAH**: pembelian baru tanpa batas; peserta berbatas tidak bisa memperpanjang lewat checkout (diarahkan ke admin); jangan kosongkan untuk kursus yang dijual (L9-U11) |
| K3 | idem, kalimat di atasnya | "peserta yang sudah terdaftar dan peserta dari web utama tidak berubah" | B tetapi tidak lengkap | **DIPERJELAS** (versi awal) |
| K4 | `app/Support/ProgramClaims.php` (`accessDuration`, `accessBenefit`) | "tanpa batas waktu" bila durasi NULL/<=0; "Akses materi 12 bulan" | B untuk calon pembeli; kurang tepat bagi peserta web berbatas pada kursus tanpa durasi (sejak hari ke-1 halaman program menulis "Akses tanpa batas waktu" padahal batas mereka 730 hari). Setelah L-9 peserta itu tidak lagi bisa menjadi tanpa batas lewat pembelian, tetapi teks umum halamannya tetap sama | tidak diubah (menyentuh `ProgramPage`, `CourseController`, dan tiga view serta banyak tes tampilan); L9-U5. Mitigasi: SQL nomor 1 (bagian 7) |
| K5 | `app/Support/ProgramPage.php` (`accessSentence`, FAQ `{akses}` lewat `config/program_pages.php`) | "Masa akses kelas 12 bulan sejak pembelian" / "tanpa batas waktu setelah pembelian" | sama dengan K4 (kalimat tentang PEMBELIAN) | tidak diubah; L9-U5 |
| K6 | `ProgramClaims::accessRule` dan pemakainya (kartu beli, ringkasan checkout, syarat pembelian, layar pembayaran) | "Akses 12 bulan sejak pembelian" | B bagi pembeli baru dan pembeli sesudah habis. Kurang tepat bagi perpanjangan di dalam jendela (layar pembayaran: hari ke-701 sekitar 13 bulan sejak pembelian; hanya mengurangi janji). Kartu beli kini juga disembunyikan bagi peserta yang hanya melihat tautan admin | tidak diubah (dikunci tes); L9-U5 |
| K7 | `checkout/success.blade.php` | "Tuntaskan N modul dalam masa akses {12 bulan / tanpa batas waktu}" dan baris "Akses berlaku s.d. {tanggal}" hanya bila `expires_at` terisi | B (tanggal nyata dari `expires_at`; "tanpa batas waktu" hanya bila kursus tanpa durasi) | tidak diubah; tiga keadaannya dikunci tes baru (`TeksMasaAksesPenjagaTest`) |
| K8 | `courses/show.blade.php`, `livewire/classroom/show.blade.php`, `Classroom/Show.php`, `Course/Completion.php`, `livewire/user/dashboard.blade.php`, `Hooks/EnforceCourseAccess.php` | tanggal nyata dari `expires_at` (WIB, `d F Y`) | B | pesan "hubungi admin" ditambahkan untuk kursus yang tidak dapat diperpanjang (bagian 4); `EnforceCourseAccess` (403 netral) sengaja tidak diubah |
| K9 | `emails/expiring-access-reminder.blade.php`, `ExpiringAccessReminderNotification` | "berakhir pada {tanggal} ({n} hari lagi)", "tidak ada hari yang hilang" | B untuk kursus yang dapat diperpanjang; kursus yang tidak dapat diperpanjang berisi kalimat admin | **DIUBAH** (bagian 4.1) |
| K10 | `admin/manual-enrollment.blade.php`, `ManualEnrollment.php` | "tanpa batas" untuk pendaftaran manual, kolom "Akses s.d." | B (SOP admin) | tidak diubah |
| K11 | `config/program_pages.php` (`access_text_default` '12 bulan') | cadangan bila kolom belum ada | B (730 hari tetap >= 12 bulan) | tidak diubah |
| K12 | `config/program_pages.php` (frasa terlarang `seumur hidup`) | daftar frasa yang dilarang | B | tidak diubah |
| K13 | komentar di `Enrollment.php`, `RemindExpiringEnrollments.php`, `config/checkout.php`, `EnrollmentApiController.php`, `config/services.php` | NULL = tanpa batas, web tanpa batas "selama env kosong" | K, benar (L-8) | tidak diubah |
| K14 | `app/Services/Fms/AccessPeriod*.php`, `FmsOutbox` | "tanpa batas" | K/N, kode FMS | tidak disentuh |
| K15 | `emails/invoice.blade.php`, `PaymentInvoiceNotification`, `AdminPaymentReceivedNotification`, `FinanceInvoiceRequestNotification` | tidak ada kata akses, bulan, tahun, atau 365 (diperiksa) | N | tidak diubah; tes baru mengunci "tanpa selamanya" dan tanpa klaim akses |
| T18 | `promo-code-manager.blade.php` "Selamanya"; `promos/show.blade.php` "Berlaku Selamanya" | masa berlaku KODE PROMO | N | tidak diubah |
| T19 | komentar JS di `quiz-player.blade.php`, `payment/show.blade.php` | "selamanya" (tombol macet) | K | tidak diubah |
| T20 | `config/session.php` | "Session Lifetime" | N | tidak diubah |
| T21 | `course-curriculum`, `post-test-manager`, `quiz-player`, `completion-not-passed`, `post-test-player` | "tanpa batas" = batas waktu/percobaan kuis | N | tidak diubah |
| T22 | `how-it-works`, `compare`, `about`, `hero-section` | "kapan saja", "tanpa batasan usia" | N (jam belajar, bukan durasi akses) | tidak diubah |
| T23 | data basis data: `course_faqs.answer`, kolom konten `courses` | isian admin; bisa memuat "selamanya"/"seumur hidup" | **unverified** (tidak terlihat dari repo) | SQL pemeriksaan di bagian 7 |

`tests/Feature/TeksMasaAksesPenjagaTest.php` memindai kata `selamanya|seumur hidup|lifetime` di `app`, `resources`, `config`, `lang`, dan `routes` dan membandingkannya dengan daftar berkas yang sudah ditinjau di atas (new-enrollment sudah tidak ada di daftar itu). Bila kata itu muncul di tempat baru, tes gagal dan pengembang diminta meninjau apakah itu klaim masa akses yang benar untuk peserta berbatas. Penjaga ini hanya **jaring pengaman tiga kata**, bukan bukti bahwa semua klaim durasi benar. Komentar kode PHP di `app`, `config`, dan `routes` tidak dihitung; view, `lang`, dan string kode dihitung utuh. Penjaga kedua (baru) menghitung setiap `route('checkout.show'` di `app` dan `resources` per berkas dan mengharuskan tempat yang menawarkan perpanjangan memeriksa syarat kursus (`renewableInLms()`, `AccessRenewal::offer`, atau cabang `contactAdmin`); tautan baru memaksa peninjauan.

### 5.2 Dokumen

| # | Berkas, letak | Tindakan |
|---|---|---|
| D1 | `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` §9.5 butir "Masa akses.", "Email pendaftaran.", "Sudah punya akses.", dan butir BARU "Perpanjangan peserta web." | **diubah**: kalimat resmi untuk web ("perpanjangan peserta web dilakukan di LMS; web tidak menjual perpanjangan; arahkan pertanyaan perpanjangan ke halaman kursus LMS") |
| D2 | idem §13.1 tabel, jalur B | **diubah** (730 hari bila menyala, selain itu tanpa batas) |
| D3 | `docs/ops/CRON-CPANEL.md` bagian 11 | **diubah**: peserta web berbatas ikut diingatkan; kursus yang tidak dapat diperpanjang mendapat tautan admin; baris cron yang disarankan (tidak dipasang). Hanya bagian 11 |
| D4 | `docs/paket-e/E17-MASA-AKSES.md` | **diubah**: email pendaftaran tiga kalimat, jendela perpanjangan memakai `renewableInLms`, baris tabel audit |
| D5 | `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` bagian 4, 5, 6, 8 | **diubah**: prasyarat 730 (U-6, U-11) terpenuhi di kode, tinggal rilis |
| D6 | `docs/paket-e/USULAN-KEPUTUSAN-L8.md` U-6, U-7, U-11 | **diubah**: U-6 selesai, U-7 diputuskan (perpanjang di LMS), U-11 diselesaikan oleh `renewableInLms` |
| D7 | `docs/integrasi-web-utama/README.md` bagian 4, baris "Masa akses" | **diubah**: kalimat email dan perpanjangan di LMS |
| D8 | `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` | **DILARANG disunting** (final, dikunci dengan hash). Usulan kalimat di bagian 9 |

## 6. Pengingat 30 hari dan penjadwalan

- Peserta web berbatas **ikut diingatkan** (terbukti, bagian 3): tanggal WIB, "(n hari lagi)" menurut kalender WIB. Kursus yang dapat diperpanjang: "tidak ada hari yang hilang" (benar: perpanjangan dihitung dari tanggal habis) dan tombol ke `checkout.show`. Kursus yang TIDAK dapat diperpanjang: email tetap terkirim, berisi "Masa akses Anda berakhir {tanggal}. Hubungi admin untuk perpanjangan." dan tombol "Hubungi Admin" (tanpa tombol bila `ADMIN_WHATSAPP` kosong), bukan tombol checkout. Email tidak menyebut harga atau lama perpanjangan. Tamu yang belum masuk dan menekan tombol dibawa ke formulir checkout tamu (`GuestCheckoutController::form` menyimpan tujuan checkout); tautan masuk dengan tujuan checkout mengantar kembali ke checkout (terukur dan dikunci tes).
- **Perintah belum dijadwalkan di mana pun.** `routes/console.php` hanya memuat `notifications:send-reminders` dan `program:flyers`, dan `schedule:run` LMS belum dipasang di produksi, jadi tanpa tindakan pemilik tidak ada pengingat yang pernah terkirim. Menjadwalkannya di luar lingkup L-9 (instruksi bagian 4 dan 6: tugas ops). Sebagai gantinya `docs/ops/CRON-CPANEL.md` bagian 11 memuat baris cron tersendiri (pola `fms:*`, bukan `schedule:run`), **tidak dipasang oleh kode atau PR ini**:

  `41 3 * * * /usr/local/bin/ea-php82 <APP>/artisan enrollments:remind-expiring >> ~/remind-expiring.log 2>&1`

  Tanpa `flock`: perintah punya pengaman sendiri (dilewati bila job pengingat sebelumnya masih di antrean, dan klaim atomik per enrollment). Jalankan `--dry-run` dulu. Pasang paling lambat **Nov 2027** (pembeli LMS sejak Jan 2027 mulai habis sekitar Des 2027; instruksi bagian 6) dan pasti sebelum 20 Nov 2028 untuk peserta web yang mendaftar Des 2026.
- Belum ada pengingat "akses sudah habis" (L9-U6).
- **Batasan pra-ada (E17), tidak diubah di L-9:** `ExpiringAccessReminderNotification` memuat ulang enrollment saat worker menjalankannya. Bila `expires_at` menjadi NULL atau enrollment diperpanjang setelah pengingat diantrekan dan sebelum worker jalan, job gagal dengan galat (tanpa email; tercatat di `failed_jobs`) atau emailnya menyebut tanggal yang sudah berubah. Jarang, dan tidak khusus peserta web; perbaikannya ada di kode E17, di luar L-9.

## 7. Pemeriksaan data di produksi (SQL read-only untuk phpMyAdmin, tanpa kode)

Sintaksnya sudah dicoba di MariaDB 10.11 dan MySQL 8.0 (hasil kosong pada data uji). Jalankan sebelum mengisi 730, dan jangan menempelkan isi `.env` atau hasil yang memuat data pribadi ke tempat lain.

```sql
-- 1. Kursus terbit tanpa durasi akses: TIDAK DAPAT diperpanjang di LMS (peserta berbatasnya diarahkan ke admin). HARUS kosong
--    untuk kursus yang dijual lewat web (isi 365) sebelum 730 diisi (L9-U2, L9-U11).
SELECT id, title FROM courses
WHERE status = 'published' AND (access_duration_days IS NULL OR access_duration_days <= 0);

-- 2. Kursus terbit yang gratis: peserta berbatasnya tidak bisa memperpanjang sendiri (L9-U13).
SELECT id, title FROM courses WHERE status = 'published' AND (price IS NULL OR price <= 0);

-- 3. Transaksi kursus yang masih menunggu pembayaran padahal kursusnya tanpa durasi: bila dilunasi, peserta berbatas menjadi
--    TANPA BATAS (L9-U11). Batalkan atau pastikan durasi terisi sebelum dilunasi. Halaman admin kursus kini menolak pengosongan
--    selama ada transaksi seperti itu; SQL ini tetap perlu untuk durasi yang dikosongkan lewat jalur lain (SQL langsung, impor).
SELECT t.id, t.code, t.course_id FROM transactions t JOIN courses c ON c.id = t.course_id
WHERE t.status = 'pending' AND (c.access_duration_days IS NULL OR c.access_duration_days <= 0);

-- 4. Bundel aktif yang memuat kursus yang tidak dapat diperpanjang: peserta berbatas pada kursus itu ditolak membeli bundel (L9-U12).
SELECT b.id, b.title, c.id AS course_id, c.title AS course_title
FROM bundles b JOIN bundle_course bc ON bc.bundle_id = b.id JOIN courses c ON c.id = bc.course_id
WHERE b.is_active = 1 AND (c.status <> 'published' OR c.price IS NULL OR c.price <= 0 OR c.access_duration_days IS NULL OR c.access_duration_days <= 0);

-- 5. Jawaban FAQ yang menyebut akses selamanya / seumur hidup / tanpa batas (isian admin).
SELECT id, course_id FROM course_faqs WHERE answer REGEXP 'selamanya|seumur hidup|tanpa batas';

-- 6. Isian kursus lain dengan kata yang sama (judul, deskripsi, poin "Yang Anda dapatkan", isi halaman).
SELECT id, title FROM courses
WHERE CONCAT_WS(' ', title, headline, price_note, description, long_description,
                CAST(key_takeaways AS CHAR), CAST(includes AS CHAR), CAST(page_content AS CHAR))
      REGEXP 'selamanya|seumur hidup|lifetime|tanpa batas';
```

Kata "tanpa batas" di FAQ atau isian bisa sah (mis. batas percobaan kuis); periksa maknanya satu per satu, jangan diganti otomatis. Jawaban (5) dan (6) menentukan apakah peserta web berbatas akan membaca klaim yang bertentangan dengan tanggal habis mereka.

## 8. Tugas pemilik

Sebelum mengisi `WEB_ENROLL_ACCESS_DAYS=730` (urutan):

1. Rilis kode L-9 lewat rilis baku (`docs/SOP-RILIS-CPANEL.md`). Dengan itu prasyarat keras U-6 (email "Akses selamanya") dan U-11 (kursus tanpa durasi) terpenuhi di kode, dan pengosongan lama akses kursus dijaga di halaman admin (bagian 4.4). Rilis cPanel tanpa SSH bisa gagal diam-diam (cache bootstrap), jadi buktikan di langkah 4: email pendaftaran uji harus berbunyi "sampai {tanggal}. Perpanjangan tersedia di LMS ...".
2. Jalankan SQL bagian 7. Pastikan `access_duration_days` = 365 untuk semua kursus terbit yang dijual (instruksi bagian 6; juga prasyarat kontrak FMS L-4). Perbaiki isian FAQ/kursus yang menyebut "selamanya" atau "seumur hidup".
3. **Isi `ADMIN_WHATSAPP`** (nomor WhatsApp admin) di `.env` produksi, **berawalan kode negara** (`62812...`, bukan `0812...`: `wa.me` menolak nomor berawalan 0; `ProgramContent::whatsappUrl` hanya mengambil angka dan tidak menormalkan). Tanpa nomor, peserta pada kursus yang tidak dapat diperpanjang hanya melihat teks "Hubungi admin untuk perpanjangan" tanpa jalur kontak (L9-U14), dan kini tautan itu satu-satunya jalur kontak mereka; email tetap punya alamat dukungan di footer.
3a. **Jawab L9-U13 sebelum rilis:** kursus GRATIS berbatas tidak lagi bisa memperpanjang atau bergabung ulang sendiri (berlaku untuk semua peserta berbatas, bukan hanya peserta web; sesuai instruksi 2.3 dan 3.2). Bila pemilik ingin kursus gratis tetap memperpanjang sendiri, perubahannya satu cabang di `Course::renewableInLms()` ditambah matriks tes. SQL nomor 2 bagian 7 menunjukkan kursus terbit yang gratis.
4. Isi 730 mengikuti `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` bagian 5, termasuk langkah uji: selain kolom "Akses s.d.", buka email pendaftaran uji dan pastikan baris akses berbunyi "Akses ke semua materi kursus sampai {tanggal}. Perpanjangan tersedia di LMS menjelang masa akses berakhir.", bukan "selamanya". Bila masih "selamanya", kosongkan lagi `WEB_ENROLL_ACCESS_DAYS` dan periksa rilisnya.

Setelah itu (tidak menghalangi 730 tetapi tidak boleh terlupa): pasang cron `enrollments:remind-expiring` (bagian 6) paling lambat Nov 2027 dengan `--dry-run` dulu; sampaikan ke tim web utama kalimat di `docs/KONFIRMASI-LMS-UNTUK-WEB-UTAMA.md` §9.5 ("perpanjangan peserta web dilakukan di LMS; web tidak menjual perpanjangan; arahkan pertanyaan perpanjangan ke halaman kursus LMS") dan samakan kalimat masa akses di situs web utama (di luar repo) dengan 730 hari; SOP admin untuk peserta web yang membayar ulang sesudah akses habis (Manual Enrollment, "Akses s.d."; L9-U4); putuskan L9-U5 sampai L9-U14.

## 9. Usulan penyesuaian kontrak, butuh keputusan pemilik

`docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` adalah dokumen final yang dikunci dengan hash dan **tidak diedit di L-9** (sha256 versi v1.1 yang disetujui pemilik 23 Des 2026, dicatat saat L-9 dirapikan: `f08e5e988befeaae117571a056cc890071e2226091e6c4f75547d15e2f60a4fa`; versi v1.0 yang dikerjakan semula berhash `07e5f756d15831d9a990cf924c0d5038914010739212d03164ebf243d89f9455`; gerbang: `git diff origin/main -- docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` kosong). Empat kalimatnya kini usang. Dampak praktis bagi feed `lms-sales` nol: peserta web tidak masuk feed lewat `/enroll`, dan perpanjangannya adalah penjualan checkout LMS biasa yang masuk feed seperti penjualan LMS lain (keputusan pemilik U-7). Bila pemilik setuju, terbitkan versi kontrak baru (hash baru) dengan kalimat berikut:

| Letak (bagian, awal kalimat) | Kalimat sekarang | Usulan penggantinya |
|---|---|---|
| §2 Ruang lingkup v1, butir "Penjualan web utama **lewat `lms-sales`**" (baris 31) | "Peserta dari web utama (akses tanpa batas) tidak masuk feed `lms-sales`." | "Peserta dari web utama (akses tanpa batas, atau 730 hari bila `WEB_ENROLL_ACCESS_DAYS` diisi) tidak masuk feed `lms-sales` lewat pendaftaran. Perpanjangan peserta web dilakukan di LMS lewat checkout LMS dan masuk feed `lms-sales` seperti penjualan LMS lain." |
| §5 Tugas LMS, paragraf "**Tugas terpisah, bukan prasyarat integrasi:**" (baris 179) | "aturan akses web utama sekarang tanpa batas (E17 di `EnrollmentApiController`). Untuk menerapkan 2 tahun, bagian itu diubah supaya hanya enrollment baru yang berbatas, dan panggilan ulang tidak memperpanjangnya." | "**Selesai (L-8, L-9):** aturan akses web utama 2 tahun ada di `EnrollmentApiController::grantAccess` dan hanya hidup bila env `WEB_ENROLL_ACCESS_DAYS` diisi (bawaan kosong = tanpa batas). Hanya enrollment baru yang berbatas dan panggilan ulang tidak memperpanjangnya. Perpanjangan peserta web berjalan lewat checkout LMS (E17) dengan harga dan aturan masa akses LMS; web utama tidak menjual perpanjangan. Lihat `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` dan `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`." |
| §7 Jadwal, paragraf "**L-7 (PR lanjutan LMS dari `main`, ...**" (baris 208) | "Aturan akses web utama 2 tahun (§8 butir 4) bukan bagian L-7 dan tidak dikerjakan sebelum pemilik menjawab aturannya." | "Aturan akses web utama 2 tahun (§8 butir 4) bukan bagian L-7; dikerjakan sebagai L-8 dan L-9 (`docs/paket-e/L8-AKSES-WEB-2-TAHUN.md`, `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`)." |
| §8 Masih terbuka, butir 4 (baris 240) | "Aturan akses web utama (2 tahun) sebagai tugas terpisah di LMS." | Coret dari daftar "Masih terbuka", atau ubah menjadi "L-8 dan L-9 selesai di kode; tinggal menyalakan `WEB_ENROLL_ACCESS_DAYS=730` di produksi, dengan prasyarat di `docs/paket-e/L8-AKSES-WEB-2-TAHUN.md` bagian 5." |

## 10. Tes

Berkas BARU atau milik PR ini; tidak ada tes lama dari `origin/main` yang diubah atau dihapus (`git diff --name-status origin/main...HEAD -- tests` hanya berisi `A`). Semua lulus di MariaDB dan MySQL 8; tidak ada `assertSame` berurutan atas array asosiatif dari kolom json (payload FMS dibaca per kunci); tes yang melewati checkout memalsukan Snap dengan `ConfiguresMidtransForTests::fakeSnap()`; waktu dibekukan dengan `Carbon::setTestNow` dan dikembalikan di `tearDown`; zona waktu PHP yang diubah tes dikembalikan; data uji `@contoh.test`.

| Berkas | Isi |
|---|---|
| `tests/Feature/KursusDapatDiperpanjangDiLmsTest.php` (baru) | matriks `Course::renewableInLms()` (status x harga x durasi), `AccessRenewal::offer()` (tanpa enrollment, cancelled, tanpa batas, di luar jendela, di jendela, tepat batas, habis, completed) untuk kursus yang dapat dan tidak dapat diperpanjang, kalimat resmi menurut hari WIB, tautan WhatsApp (judul saja, tersembunyi bila nomor kosong), tujuan pendaftaran |
| `tests/Feature/PerpanjanganKursusTakDapatDiperpanjangTest.php` (baru) | bagian 3.2: 16 keadaan x checkout, rantai pengalihan, dasbor, kelas, halaman program; blok pratinjau, tab terbuka, halaman selesai, `completed`, kontrol |
| `tests/Feature/PengingatKursusTakDapatDiperpanjangTest.php` (baru) | bagian 3.3: pengingat tetap terkirim dan idempoten, isi, `toArray`, kontrol, syarat dihitung saat worker, worker nyata, bahasa |
| `tests/Feature/BundelKursusTakDapatDiperpanjangTest.php` (baru) | matriks bundel (L9-U12), pembeli baru, peserta tanpa batas, katalog |
| `tests/Feature/KosongkanLamaAksesKursusTest.php` (baru) | bagian 3.5: penjaga pengosongan lama akses di `CourseEdit` (L9-U11): bahaya terbukti dulu, lalu ditolak; bundel; yang tetap boleh; batas 24 jam; bertanda tinjauan; sembilan mutan terbunuh |
| `tests/Feature/EmailPendaftaranMasaAksesTest.php` (versi awal, disesuaikan) | tiga kalimat resmi persis (blok HTML utuh, view tanpa variabel melempar), tanggal benar untuk berbatas (batas hari WIB, bulan Indonesia, `app.timezone` WIB), kursus draf, gratis, dan tanpa durasi menulis "Hubungi admin", tanpa teks Inggris dan frasa terlarang, jalur penerima nyata, pengiriman tidak berubah, antrean (model dimuat ulang; worker `database` nyata) |
| `tests/Feature/PesertaWebPerpanjanganLmsTest.php` (versi awal, disesuaikan) | bagian 3.1; tes kursus gratis dan tanpa durasi diganti menurut keputusan pemilik; tes outbox ditambah `kind`, `source`, bukan `ACCESS_PERIOD_MISSING`, dan periode sesudah habis |
| `tests/Feature/TeksMasaAksesPenjagaTest.php` (versi awal, diperluas) | penjaga kata klaim masa akses (komentar kode PHP tidak dihitung), "selamanya" hilang dari `resources`, penjaga tautan `checkout.show`, halaman berhasil bayar tiga keadaan dan email invoice tanpa klaim akses, petunjuk admin, teks calon pembeli tidak berubah, dokumen L-9 dan usulan |
| `tests/Feature/TanggalMasaAksesHariWibTest.php` (versi awal, disesuaikan) | tanggal masa akses di tampilan peserta adalah hari kalender WIB pada batas yang jatuh pada hari UTC berbeda (11 Januari 2027 00.30 WIB = 10 Januari 2027 17.30 UTC); kemurnian `accessLine` |

Jumlah tes per berkas (sama di kedua basis data): `KursusDapatDiperpanjangDiLmsTest` 140, `PerpanjanganKursusTakDapatDiperpanjangTest` 120, `PengingatKursusTakDapatDiperpanjangTest` 28, `BundelKursusTakDapatDiperpanjangTest` 23, `KosongkanLamaAksesKursusTest` 19, `EmailPendaftaranMasaAksesTest` 32, `PesertaWebPerpanjanganLmsTest` 21, `TeksMasaAksesPenjagaTest` 15, `TanggalMasaAksesHariWibTest` 10: total **408** (versi awal saja: 62).

Hasil suite penuh pohon akhir (`php artisan test` dari shell bersih `env -i`, DB dan storage milik sendiri per suite; kedua suite dijalankan bersamaan; dasar `origin/main` c6300d5 = 3940 tes, 0 gagal, CI GitHub hijau di MySQL 8):

| Basis data | Tes | Lulus | Gagal | Durasi |
|---|---|---|---|---|
| MariaDB 10.11 | 4348 | 4348 | 0 | 572 d |
| MySQL 8.0.46 | 4348 | 4348 | 0 | 699 d |

Selisih lulus terhadap baseline = **+408** = jumlah tes di sembilan berkas di atas. Tidak ada tes lama yang gagal di kedua basis data (3940 tes lama, 0 gagal).

Bukti bahwa tes baru benar-benar menangkap kerusakan (uji mutasi pada salinan kerja, lalu dikembalikan): syarat dibuat selalu benar (121 gagal), blok checkout dimatikan (41 gagal), blok bundel dimatikan (14 gagal), email pengingat selalu memakai tombol checkout (10 gagal), dasbor tanpa penjaga tawaran admin (8 gagal), halaman program tanpa cabang admin (12 gagal), email pendaftaran selalu menjanjikan perpanjangan di LMS (3 gagal), dan alihan kelas yang habis kembali ke halaman program (2 gagal). Gerbang bukan-tes: `git diff origin/main` pada berkas terlarang (bagian 4.5) kosong; `git diff --name-status origin/main...HEAD -- tests` hanya `A`; `git merge-tree --write-tree HEAD origin/main` keluar 0 (tanpa konflik).

## 11. Yang belum diverifikasi

- **Tampilan visual** (browser nyata, ponsel, mode gelap, klien email): hanya teks, HTML, dan kelas CSS yang ada yang diperiksa. Bar ponsel bagi peserta habis tanpa nomor admin menampilkan harga tanpa tombol; kartu beli menampilkan harga ("Gratis") di samping "Hubungi Admin", yang bisa membingungkan; tidak diubah.
- PHP 8.2 (produksi): sandbox PHP 8.3.6; kode baru tidak memakai fitur 8.3.
- SMTP dan antrean produksi (worker cron 1 job per menit): diuji dengan antrean `database` dan transport `array`, bukan SMTP nyata.
- Midtrans sungguhan: Snap dipalsukan; pelunasan lewat `applyGatewayStatus`.
- Data produksi: jumlah peserta web, apakah semua kursus punya durasi, apakah ada bundel yang memuat kursus tak layak, apakah `ADMIN_WHATSAPP` terisi, isi FAQ dan konten (SQL bagian 7 disediakan, tidak dijalankan di produksi).
- Layar "email sudah terdaftar" pada checkout tamu (milik E1): yang terukur hanya tautan masuk dengan tujuan checkout.
- Zona waktu aplikasi: tes memakai `app.timezone` UTC kecuali yang sengaja mengubahnya; nilai `.env` produksi tidak diperiksa.
- Pengingat 30 hari tidak pernah berjalan di produksi; hanya perintah dan notifikasinya yang diuji.
- Transaksi perpanjangan yang sudah `pending` sebelum durasi kursus dikosongkan: dijaga di `CourseEdit` (bagian 4.4). Sisa risiko (transaksi `expired` yang dilunasi webhook susulan; durasi dikosongkan lewat SQL langsung) tetap menjadikan peserta tanpa batas saat dilunasi dan hanya dapat ditutup di kode uang (L9-U11): terukur, tidak dikerjakan.
- Pesan flash yang sama muncul dua kali di halaman kelas bagi peserta di jendela (toast sementara di layout kelas dan teks sidebar); kosmetik, tidak diubah. Kalimat resmi "Masa akses Anda berakhir {tanggal}" juga dipakai bagi akses yang BELUM berakhir (di jendela 30 hari): redaksi persis dari instruksi, tidak diubah.
- Satu kursus per skenario; kombinasi dengan sertifikat terbit atau kuis berjalan saat akses habis mengandalkan tes E17 yang sudah ada.
- `public/build` tidak dibangun ulang oleh pekerjaan ini (tidak ada kelas Tailwind baru; orkestrator membangun di akhir).

## 12. Tindak lanjut tinjauan dan audit mutasi

### 12.1 Versi awal

Tiga peninjau (kepatuhan, klaim, ketahanan) dan satu audit mutasi (40 mutan; 31 terbunuh, 8 selamat, 1 setara) memeriksa versi awal. Seluruh tindak lanjut berupa tes dan dokumen.

| Temuan | Tindakan |
|---|---|
| Tujuh mutan zona waktu selamat karena semua tes memakai 10.00 UTC | **Dikerjakan:** `TanggalMasaAksesHariWibTest` memakai batas yang jatuh pada hari UTC berbeda |
| Mutan `accessLine` yang mengubah zona waktu objek argumen | **Dikerjakan:** tes kemurnian di berkas yang sama |
| Mutan `whereNotNull('expires_at')` dibuang pada pengingat | Setara (di SQL `NULL > now()` bukan benar); tidak ada tindakan |
| Penjaga kata klaim rapuh terhadap komentar kode | **Dikerjakan:** komentar kode PHP tidak dihitung; larangan `@` di bagian 11 cron diganti pola alamat email |
| Layar pembayaran perpanjangan menulis "12 bulan sejak pembelian" | **Dicatat dan dikunci tes** (K6; L9-U5) |
| Halaman program kursus tanpa durasi menulis "tanpa batas waktu" bagi peserta web berbatas | **Dicatat** (K4; L9-U5); mitigasi SQL nomor 1 |
| Kalimat email hanya tanggal, akses habis pada instan; 730 hari bukan dua tahun kalender | **Dicatat** (L9-U1) |
| Pra-ada, di luar L-9: pengingat gagal atau menyesatkan bila enrollment berubah antara klaim cron dan eksekusi worker; log pendaftaran manual admin memuat nama; enrollment dihapus sebelum antrean jalan | **Tidak diubah** (bagian 6; kode E17 dan `ManualEnrollment`) |

### 12.2 Versi akhir (tiga peninjau dan audit mutasi 35 mutan)

Audit mutasi: 35 mutan pada logika produksi L-9; 34 terbunuh, 1 selamat (M23), 0 setara. Peninjau: kepatuhan, alur, dan ketahanan.

| Temuan | Tindakan |
|---|---|
| M23 (mutan selamat): pesan galat yang di-flash tampil dua kali di halaman program karena tidak ada tes yang memuat halaman DENGAN flash dan banner admin sekaligus | **Dikerjakan:** dua tes baru (sembilan kasus) di `PerpanjanganKursusTakDapatDiperpanjangTest`: flash langsung ke halaman program (tiga kursus x hari 701 dan 731) dan rantai checkout sampai halaman program (tiga kursus); kesembilannya gagal bila `&& ! $page->accessAdminAt` dibuang (terbukti) |
| RC-1: L9-U11 dinyatakan "tidak dapat ditutup", padahal satu-satunya penulis `courses.access_duration_days` adalah `CourseEdit` (bukan kode uang) | **Dikerjakan:** penjaga pengosongan di `CourseEdit` + `KosongkanLamaAksesKursusTest` (bagian 3.5, 4.4); klaim "tidak dapat ditutup" diturunkan menjadi sisa risiko di jalur lain |
| RC-2: petunjuk admin masih menyebut "gratis" sebagai jalur perpanjangan; penolakan bundel dan kursus gratis berlaku untuk semua pembeli berbatas | Petunjuk admin **diperbaiki** (bagian 4.1). Kebijakannya (L9-U12 dan L9-U13) **dipertahankan** sesuai bacaan literal instruksi 2.3, 3.1, 3.2, 5.2 dan menjadi tugas pemilik sebelum rilis (bagian 8 butir 3a) |
| F1 (alur): tabel `USULAN-KEPUTUSAN-L8` dan kalimat pembuka `L8-AKSES-WEB-2-TAHUN` belum mengikuti keputusan | **Dikerjakan** (bagian 5.2, D5 dan D6) |
| F4 (alur): jargon proses dan penomoran D yang hilang di dokumen ini | **Dikerjakan** (bagian 5.2, 12, 13) |
| F5 (alur): "berlama akses" di petunjuk admin | **Dikerjakan** (petunjuk dipecah menjadi dua paragraf) |
| RC-3: `ADMIN_WHATSAPP` berawalan 0 menghasilkan tautan `wa.me` yang tidak valid | Hanya dokumen (bagian 8 butir 3): `ProgramContent::whatsappUrl` pra-ada, sengaja dipakai apa adanya |
| Kepatuhan F1 dan F2, F3 (bundel di luar jendela pada kursus tanpa durasi memakai kalimat "berakhir" meski akses masih panjang), F4 dan F6 (nomor kosong), F5 (teks layar pembayaran) | Sudah tercatat sebagai L9-U12, U13, U14, U5; tidak ada perubahan kode |
| Alur F3 dan RC-4: kalimat "berakhir {tanggal}" dipakai juga di jendela; pesan flash ganda di kelas (toast dan sidebar) | Kalimat persis dari instruksi; kosmetik; dicatat di bagian 11 |
| Kepatuhan F2 (U11 sisa) | Diganti oleh RC-1 di atas |

## 13. Riwayat: apa yang berubah sesudah instruksi resmi tiba

Versi awal dikerjakan tanpa instruksi resmi dan menyimpulkan "tidak ada cacat di jalur perpanjangan; kursus tanpa durasi dan kursus tidak terbit dicatat, tidak diperbaiki". Instruksi resmi justru meminta keduanya ditutup. Rekonsiliasinya:

| Hal | Versi awal | Versi akhir |
|---|---|---|
| Kursus tanpa durasi | satu pembelian menjadikan peserta web tanpa batas; dikunci tes; usulan L9-U2 | tidak pernah: tanpa tombol, teks + tautan admin, checkout dialihkan (`renewableInLms`); L9-U2 selesai |
| Kursus gratis berbatas | checkout memperpanjang +365 gratis; dikunci tes | tidak diperpanjang gratis; teks + tautan admin (instruksi 2.3 dan 3.2); usulan L9-U13 |
| Kursus draf, peserta berbatas | tombol "Perpanjang akses" menuju 404 (L9-U8) | teks + tautan admin; kelas yang habis diantar ke dasbor; L9-U8 selesai |
| Harga dan durasi perpanjangan | usulan L9-U3 (belum diputuskan) | diputuskan pemilik (U-7): harga LMS, aturan LMS, web tidak menjual perpanjangan |
| Kalimat email | tanggal saja; "selamanya" untuk NULL (byte-identik dengan view lama) | tiga kalimat resmi; view tanpa kalimat cadangan |
| Pengingat | selalu tombol checkout | tombol checkout hanya bila dapat diperpanjang; selain itu tautan admin |
| Bundel | tidak diperiksa | kursus yang tidak dapat diperpanjang tidak diperpanjang atau dilepas batasnya lewat bundel (L9-U12) |
| Pengosongan lama akses | tidak dijaga | ditolak selama ada transaksi perpanjangan yang masih hidup (bagian 4.4; L9-U11) |
| Tes dari versi awal | 62 tes, mengunci perilaku lama | 26 tes diubah menurut perilaku baru, ditambah tes baru (bagian 10); tes lama dari `origin/main` tidak diubah |
| Dokumen | "tidak ada perubahan kode" | ditulis ulang menurut kenyataan akhir |
