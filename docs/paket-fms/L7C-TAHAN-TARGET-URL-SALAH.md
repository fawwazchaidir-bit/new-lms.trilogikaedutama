# L-7c: URL FMS salah menahan target (U-38 = YA)

Tanggal 22 Des 2026. Lanjutan L-7b (PR #55). Dasar: keputusan pemilik **U-38 = YA** dan instruksi auditor `docs/INSTRUKSI-DEV-L7C-TAHAN-TARGET-URL-SALAH.md`. Satu PR dari `main` @ `3229f89`. **Wajib selesai sebelum `FMS_SYNC_ENABLED=true`**; `FMS_SYNC_ENABLED` tetap bawaan mati. Ringkasan perilaku ada di `docs/paket-fms/L1-L6-OUTBOX-FMS.md` bagian 17; deviasi dan hal yang belum diputuskan di `docs/paket-fms/USULAN-KEPUTUSAN-L7.md` (U-48 sampai U-59). Tidak memuat rahasia, Key ID, URL, atau data pembeli.

## 1. Yang berubah

| Butir | Perilaku | Berkas utama |
|---|---|---|
| Predikat | `FmsSendResult::isTargetConfigProblem()`: HTTP 404, 405, dan 300 sampai 399 pada jenis `FAILED` (U-48). `isAuthProblem()`, `FmsClient`, dan `FmsClientTest` **tidak diubah**. Pemicu penahanan = `isAuthProblem() \|\| isTargetConfigProblem()` di tiga titik pengirim. | `FmsSendResult.php`, `FmsOutboxSender.php` |
| Penahanan | Mekanisme **sama persis** dengan L-7b: satu baris penanda `gagal` dengan sidik konfigurasi (HMAC `APP_KEY` atas target, URL, Key ID, rahasia), sisa batch ditunda tanpa dicoba, target ditahan pada eksekusi berikutnya, lepas otomatis saat URL/Key ID/rahasia berubah (penanda basi kembali ke antrean dan terkirim dengan Idempotency-Key dan isi yang sama), Coba lagi/Tutup, probe `FMS_HOLD_PROBE_MINUTES`, per target. | `FmsTargetHold.php`, `FmsOutboxSender.php` |
| Sebab | Diturunkan dari `last_http_status` baris penanda: 404, 405, 3xx = `url`; selain itu `kredensial` (penanda L-7b lama dibaca kredensial). **Tanpa migrasi** (lihat bagian 3). Catatan baris penanda membedakan sebabnya: `URL target tidak ditemukan atau ditolak FMS (HTTP 404)` vs `FMS menolak permintaan (HTTP 401, AUTH_FAILED; kredensial ditolak)`. | `FmsTargetHold::causeFor/causeOf`, `FmsTargetHoldInfo.php` |
| Tampilan | Halaman daftar (banner, status target), rincian (kotak penanda aktif, basi, dan baris biasa di target ditahan), keluaran `fms:send-outbox` (`DITAHAN`, `dihentikan`), dan pesan hasil Coba lagi/Tutup menyebut sebab dengan teks tetap buatan LMS. Daftar tetap hanya baca. | `SendFmsOutbox.php`, `FmsOutbox.php`, `FmsOutboxDetail.php`, `FmsOutboxActions.php`, view `fms-outbox*.blade.php` |
| Email (U-39 sebagian) | `fms:notify-review` menyebut target yang ditahan: hanya nama target dan kode sebab (`KREDENSIAL_DITOLAK`, `URL_TARGET_SALAH`); boleh terkirim hanya karena penahanan; sekali per kejadian. Hanya bila saklar menyala. | `FmsReviewNotifier.php`, `FmsReviewSummaryMail.php`, `NotifyFmsReview.php`, view email |
| Peringatan Tutup (#55) | Tutup dari `gagal` dengan `attempts` > 1 menampilkan "Periksa Admin FMS dulu" (blok dan konfirmasi peramban). Layanan tidak menuntut konfirmasi. | `FmsOutboxDetail.php`, `fms-outbox-detail.blade.php` |
| Jejak otomatis (#55) | Pelepasan otomatis `gagal` -> `menunggu` menulis jejak aktor sistem di `fms_tindakan_admin` (`lepas_otomatis`, `user_id` NULL) dan menyimpan catatan penolakan sebelumnya. | `FmsSystemTrail.php`, `FmsOutboxSender.php`, `FmsTindakanAdmin.php` |

Tidak berubah: kode uang D3 (`CheckoutService`, `Transaction`, `TransactionCode`), `FmsOutboxWriter`, `TransactionFmsObserver`, `FmsClient`, `config/fms.php`, `.env.example` (tanpa kunci `.env` baru), kontrak (`docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md`, terkunci), dan migrasi.

## 2. Terukur sebelum dan sesudah

Simulasi `Http::fake`, `FMS_SEND_BATCH` 25, satu eksekusi per menit, saklar menyala.

| Skenario | Sebelum L-7c | Sesudah L-7c |
|---|---|---|
| 60 baris, URL salah (404, 405, 301, 302) | 25 + 25 + 10 permintaan: **60 dari 60 baris hangus** dalam 3 menit | **1 permintaan**, 1 baris `gagal`, 59 `menunggu` (`attempts` 0), eksekusi berikutnya nol permintaan |
| 108 baris, URL salah | 108 permintaan: **108 dari 108 hangus** dalam 5 menit (angka lama U-38 "107 dari 108" sedikit meleset: baris pertama pun hangus) | **1 permintaan** (juga dengan `--limit=7` selama 7 eksekusi), 1 `gagal`, 107 `menunggu` |
| 401 `AUTH_FAILED`, 403 | 1 baris hangus, lalu nol permintaan (L-7b) | tidak berubah (teks sebab kredensial tidak berubah satu byte) |
| 401 `TIMESTAMP_SKEW`/`NONCE_REPLAYED`, 400, 409, 410, 413, 422, 429, 5xx, timeout | tidak menahan | tidak berubah (dikunci tes) |

Redirect tidak diikuti (`FmsClient::pending()` memakai `withoutRedirecting()`): dikunci tes lama `FmsClientTest` (302) dan `FmsSenderEdgeCasesTest`, dan tes baru memastikan tidak ada permintaan ke host tujuan redirect.

## 3. Mengapa tanpa migrasi

Sebab penahanan dapat diturunkan dari kolom yang sudah ada: `record()` menulis `last_http_status` bersamaan dengan sidik pada percobaan yang sama, dan tidak ada kode yang mengubah status HTTP sebuah baris `gagal` bersidik sesudahnya (kolom itu hanya ditimpa percobaan berikutnya, yang juga menentukan ulang sidiknya). Penanda L-7b yang sudah ada semuanya lahir dari 401/403, jadi dibaca `kredensial` tanpa backfill. Tanda "sudah diumumkan" untuk email memakai `finance_notified_at` yang sudah ada, jejak sistem memakai tabel `fms_tindakan_admin` (kolom `user_id` sudah nullable), dan peringatan Tutup memakai `attempts`. Alternatif (kolom `sebab_tahan`) menuntut migrasi, latihan migrasi, dan cabang skema sebagian tanpa menambah informasi (U-49).

## 4. Tes lama yang diubah (dua, minimal, tidak melemah)

Aturan: tes yang sudah ada di `origin/main` tidak diubah kecuali yang mengunci perilaku yang diganti keputusan ini. `FmsClientTest` dan semua yang menyangkut `isAuthProblem()` tidak disentuh. Percobaan "peretas" predikat di salinan (seluruh tes ber-nama Fms: 1.089 tes) menemukan satu kegagalan; satu lagi ditemukan dari pembacaan semua pemakai `FmsTindakanAdmin::count()`.

| Tes | Mengapa berubah | Pengganti |
|---|---|---|
| `tests/Feature/Fms/FmsAuthHoldTest.php::test_kegagalan_selain_kredensial_tidak_membuat_penanda_dan_tidak_menahan`, data set `'404 tidak ditemukan' => ['http', 404, 'NOT_FOUND']` di `nonMarkerResponses()` | Mengunci bahwa 404 **tidak** membuat penanda dan **tidak** menahan target (asersi sidik 0 dan tanpa penahanan). Itu perilaku yang diganti U-38. Hanya satu data set; sepuluh data set lain di tes yang sama (401 skew, nonce, 400, 413, 422, 409, 429, 500, 503, timeout) tetap utuh. | Satu baris data set dihapus (dengan komentar penunjuk). Pengganti **lebih ketat** di `FmsUrlHoldTest`: data set 404 (`NOT_FOUND` dan tanpa isi), 405, 301, 302, 307, 308 menegaskan kebalikannya (tepat satu penanda bersidik cocok konfigurasi, satu permintaan, penahanan sebab `url`, 59 baris tetap `menunggu` dengan `attempts` 0, eksekusi berikutnya nol permintaan), ditambah batas 299/300/399/400. |
| `tests/Feature/Fms/FmsHoldFollowUpTest.php::test_penanda_basi_otomatis_kembali_ke_antrean_dan_terkirim_saat_kredensial_diperbaiki`, asersi `assertSame(0, FmsTindakanAdmin::count(), 'pemulihan otomatis bukan tindakan admin')` | Mengunci bahwa pemulihan otomatis tidak menulis riwayat apa pun. Catatan audit #55 mewajibkan jejak (aktor sistem) pada pelepasan otomatis `gagal` -> `menunggu`. Tidak terdeteksi percobaan "peretas" (jejaknya belum ada di sana); ketahuan dari pembacaan semua pemakai `FmsTindakanAdmin::count()`. | Satu asersi diganti dua yang setara atau lebih ketat: `assertSame(0, FmsTindakanAdmin::whereIn('aksi', FmsTindakanAdmin::AKSI)->count(), ...)` (tetap bukan tindakan admin) dan `assertSame(1, FmsTindakanAdmin::where('aksi', 'lepas_otomatis')->whereNull('user_id')->count(), ...)` (tepat satu jejak sistem). Asersi lain di tes itu tidak diubah. |

Dikunci dan sengaja tidak diubah: kalimat sebab kredensial (`FmsAuthHoldCommandTest`, `FmsAuthHoldPageTest`, `FmsHoldFollowUpPageTest`), daftar metode publik komponen Livewire (`FmsOutboxAdminPageTest`, `FmsOutboxActionsPageTest`), `FmsTindakanAdmin::AKSI` (aksi sistem di luar daftar itu), subjek email lama, dan tes dokumen (`FmsFollowUpDocsTest`, `FmsCronFlockDocsTest`: tepat tiga baris cron FMS, string "Gerbang sebelum `FMS_SYNC_ENABLED=true`" tetap ada).

## 5. Tes baru (semuanya berkas baru; Http::fake, tanpa jaringan; MariaDB 10.11 dan MySQL 8.0.46)

| Berkas | Isi |
|---|---|
| `tests/Unit/Fms/FmsTargetConfigProblemTest.php` | Tabel kebenaran predikat (404, 405, 300 sampai 399 benar; 2xx, 400, 401, 403, 408, 409, 410, 413, 421, 422, 429, 451, 5xx, timeout salah), saling lepas dengan `isAuthProblem()`, klasifikasi `FmsClient` tidak berubah, penurunan sebab, teks tetap. |
| `tests/Feature/Fms/FmsUrlHoldTest.php` | Satu baris per target dari 60 dan 108 baris (404, 405, 301, 302, 307, 308), lepas otomatis dengan Idempotency-Key dan isi yang sama, perubahan URL/Key ID/rahasia, Coba lagi/Tutup, target lain tetap terkirim, dua sebab pada satu target, 401/403 tetap L-7b, jawaban yang tidak menahan, batas 299/300/399/400, probe, skema lama, saklar mati (nol permintaan dan nol kueri), dry-run, log, privasi, redirect tidak diikuti. |
| `tests/Feature/Fms/FmsUrlHoldCommandTest.php`, `FmsUrlHoldPageTest.php` | Keluaran perintah dan halaman daftar/rincian per sebab (teks persis), penanda campuran, daftar tetap hanya baca, tanpa URL/host/Location/Key ID/rahasia/sidik/data pembeli. |
| `tests/Feature/Fms/FmsHoldNotifyEmailTest.php` | Email hanya karena penahanan, hanya nama target dan kode sebab, tidak berulang (juga untuk ulangan probe), diumumkan lagi sesudah Coba lagi/penanda baru/sebab berganti, subjek, saklar mati, alamat kosong, dry-run, email gagal, jeda anti-banjir. |
| `tests/Feature/Fms/FmsCloseWarningTest.php` | Peringatan Tutup (`attempts` > 1, hanya baris `gagal` penjualan), konfirmasi peramban, alur nyata timeout lalu 401, layanan tidak berubah, tanpa metode atau properti publik baru. |
| `tests/Feature/Fms/FmsAutoReleaseTrailTest.php` | Jejak sistem untuk penanda basi, probe, dan saudara; idempoten; dry-run dan saklar mati tidak menulis; catatan penolakan tersimpan di riwayat dan baris; tahan galat; tanpa tabel riwayat; aksi sistem bukan tombol; tampilan "Sistem (otomatis)". |
| `tests/Feature/Fms/FmsL7cFollowUpTest.php` | Tindak lanjut tinjauan dan audit mutasi (bagian 8): kode reason berbentuk host pada 401/403 tidak disimpan atau disalin ke riwayat, kalimat pengembalian penanda basi netral terhadap sebab, penanda lama tidak diklaim ulang email, urutan baris penahanan di email, pecundang balapan penanda saudara tidak menulis jejak, skema tanpa `finance_notified_at`, batas sebab URL pada seluruh rentang status HTTP, 410 tetap gagal biasa, catatan lama dibersihkan dan dipotong 400. |
| `tests/Feature/Fms/FmsL7cDocsTest.php` | Keputusan U-38 dan U-39 di dokumen usulan, butir U-48 sampai U-59, dokumen ini mendaftar tes lama yang diubah, tanpa kunci `.env` baru dan tanpa migrasi baru. |

## 6. Hal yang tidak terverifikasi dan batas

- **Belum dicoba terhadap FMS, proksi, atau WAF sungguhan**: cara mereka menjawab URL yang salah (404, 405, 301/302) hanya disimulasikan dengan `Http::fake`.
- Email penahanan hanya diuji dengan `Mail::fake` dan transport tiruan, bukan SMTP sungguhan. Cron cPanel belum dicoba. `wire:confirm` pada tombol Tutup hanya diuji sebagai HTML, bukan di peramban.
- **Risiko yang diterima (U-48)**: 404 tingkat baris dari FMS sungguhan menahan semua baris target; 404, 3xx, dan 403 yang sementara menahan target sampai Coba lagi atau probe. Mitigasi: `FMS_HOLD_PROBE_MINUTES=30`, email ringkasan, dan pemeriksaan harian halaman Outbox (U-57).
- **Peringatan Tutup (U-55)** memakai `attempts` > 1 karena status HTTP, kode, dan galat percobaan sebelumnya tertimpa tiap percobaan; himpunannya sedikit lebih luas dari "timeout/5xx".
- Konfigurasi diubah lalu dikembalikan persis (sidik sama lagi) tidak dianggap penahanan baru oleh email; tidak ada pengingat berulang (U-53).
- Penulisan jejak sistem berada di jalur pengirim; kegagalannya ditangkap dan tidak menghalangi pengembalian baris, tetapi bagian ini yang paling perlu ditinjau auditor.
- `fms:send-outbox` belum memakai `flock` (U-42); tidak diubah.
- **Diketahui dan sengaja tidak diubah (tinjauan)**: (a) jawaban URL salah yang bukan 404/405/3xx tetap menghanguskan batch: 200 tanpa kwitansi, 400, 410, 415, 421 (U-58; perlu keputusan sebelum saklar menyala). (b) Pada eksekusi pertama sesudah penolakan, baris menunggu target yang ditahan memakai jatah batch (id lebih kecil), jadi target lain yang benar baru terkirim pada eksekusi berikutnya (tertunda satu menit; lebih baik dari `main`, tempat target lain tidak pernah terkirim selama baris target salah masih berurutan). (c) Dua eksekusi pengirim yang tumpang tindih tepat saat probe jatuh tempo dapat menghasilkan penanda kedua dengan sebab campuran (pengirim tanpa `flock`, U-42); tidak ada baris yang hilang dan Coba lagi mengembalikan keduanya (U-50). (d) Sebab yang berganti-ganti pada jawaban probe mengumumkan penahanan lagi, paling banyak satu email per jeda (U-53). (e) Email untuk target dengan dua sebab hanya memuat kode sebab penanda tertua (U-54). (f) Peringatan Tutup tetap `attempts` > 1, juga untuk penanda URL yang hanya diprobe (U-55).

## 7. Langkah operasi sebelum `FMS_SYNC_ENABLED=true`

1. `php artisan migrate` (tanpa migrasi baru di L-7c; migrasi L-7b harus sudah jalan, U-44).
2. Keputusan pemilik atas U-57: nyalakan `FMS_HOLD_PROBE_MINUTES=30`, isi `FMS_REVIEW_NOTIFY_EMAIL` dan pasang cron `fms:notify-review` (`docs/ops/CRON-CPANEL.md` bagian 13b), dan jadwalkan pemeriksaan harian Admin -> Outbox FMS.
3. Mode bayangan ke staging dulu: bila URL staging salah, hasilnya satu baris penanda dan banner "URL target tidak ditemukan atau ditolak FMS", bukan batch yang hangus.

## 8. Tindak lanjut tinjauan dan audit mutasi (satu PR yang sama)

Tinjauan dan audit mutasi (83 mutan, 76 terbunuh, 7 selamat) atas komit L-7c menghasilkan perubahan kecil berikut. Tes baru semuanya di berkas baru `tests/Feature/Fms/FmsL7cFollowUpTest.php` (18 tes; tes yang sudah ada tidak diubah lagi, daftar dua tes lama yang diubah di bagian 4 tetap dua).

| Temuan | Perubahan | Tes |
|---|---|---|
| F1 (CI): job `tests` sudah 9m28s sampai 9m48s dari batas 10 menit di `main` | `timeout-minutes` job `tests` 10 menjadi 20 (U-59). Dokumen CI `docs/paket-d/D8-BUKTI-CI.md` disesuaikan. Durasi CI sungguhan belum diverifikasi. | Tidak ada (berkas workflow) |
| F2, R-3, F4 (privasi): kode reason berbentuk host dari 401/403 tersimpan di baris, tampil di banner, dan tersalin ke riwayat permanen | `FmsTargetHold::safeReason()` (token ber-titik tidak disimpan untuk 401/403), `FmsTargetHold::withoutHostLikeCode()` (dipakai `FmsSystemTrail::previousSentence()` untuk catatan lama). Kode FMS sah (`AUTH_FAILED`) tidak berubah (U-51). | `test_kode_reason_berbentuk_host_pada_sebab_kredensial_...` (401, 403), `test_kode_fms_yang_sah_...`, `test_catatan_lama_berkode_host_...` |
| F3, R-2: kalimat pengembalian penanda basi menyebut "kredensial" untuk sebab URL | `SendFmsOutbox`: "(URL, Key ID, atau rahasia target berubah sejak ditolak FMS)" untuk kedua sebab, nyata dan dry-run. Tes lama hanya mengunci awalan kalimat. | `test_kalimat_pengembalian_penanda_basi_netral_...` (404, 302, 401, 403) |
| Mutan N02, X07, X11, X13, Y05, Y16, Y18 (selamat) | Hanya tes baru, tanpa perubahan kode. | `test_penanda_yang_sudah_diumumkan_...`, `test_email_gagal_tidak_melepas_...`, `test_baris_target_ditahan_di_email_urut_...`, `test_penanda_saudara_yang_kalah_balapan_...`, `test_url_salah_pada_skema_tanpa_kolom_finance_notified_at_...`, `test_sebab_url_hanya_untuk_404_405_dan_3xx_...`, `test_410_tetap_gagal_biasa_...`, `test_catatan_baris_yang_kembali_dibersihkan_...` |
| R-1 dan simulasi F1: 200 tanpa kwitansi, 400, 410, 415, 421 tetap menghanguskan batch | Tidak diubah (di luar lingkup); dicatat sebagai U-58 untuk keputusan sebelum saklar menyala. | - |
| F4 (kepatuhan), simulasi F2, F5, F6, R-4: peringatan Tutup, email dua sebab, jendela probe, sebab berganti | Tidak diubah; dijelaskan di U-50, U-53, U-54, U-55 dan bagian 6. | - |
| R-5: cabang tertinggal satu merge `main` (PR #56, hanya dokumen) | Tidak diubah; penggabungan bersih tanpa konflik (`git merge-tree`), keputusan pembuatan PR di tangan orkestrator. | - |
