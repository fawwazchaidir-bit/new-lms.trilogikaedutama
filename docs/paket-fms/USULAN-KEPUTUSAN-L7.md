# Usulan keputusan L-7: yang bertentangan atau belum diputuskan, dan pilihan sementara yang dipakai

Dokumen ini mencatat setiap titik di pekerjaan L-7 (sisa kontrak final bagian 3 dan 5, retensi K-U2, email ringkasan) yang **menyimpang** dari kontrak atau instruksi, atau yang **belum diputuskan** pemilik. Tiap butir memuat: apa yang bertentangan atau belum diputuskan; **pilihan bawaan** yang dipakai sementara (selalu yang paling konservatif atau aman); alasan; dan dampak bila pemilik memilih lain. Tidak ada butir di sini yang menghentikan pekerjaan: semuanya sudah dikerjakan dengan pilihan bawaannya dan dapat diubah kemudian. Butir U-31 sampai U-35 ditambahkan sesudah tinjauan dan audit mutasi; U-2, U-3, U-4, U-7, U-8, U-12, dan U-26 dikoreksi atau diperluas oleh temuan yang sama.

Rujukan: "kontrak" = `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` beserta kontrak final bagian 3, 5, 6, 7, 8; "instruksi 01" = instruksi developer LMS bagian 4 (L-7); "K-U2" = keputusan pemilik soal retensi; "0-B" = pertanyaan saluran email finance yang belum terjawab. Ringkasan perilaku ada di `docs/paket-fms/L1-L6-OUTBOX-FMS.md` bagian 12 sampai 15.

Dua aturan keras membentuk sebagian besar butir di bawah: (1) **tes yang sudah ada tidak boleh diubah atau dihapus** (hanya menambah berkas tes baru), dan (2) **kode uang D3 tidak disunting** (`CheckoutService::applyGatewayStatus`, `applyOldCodePayment`, `transaction_codes`, `needs_review_at`, `Transaction::booted()`).

## Ringkasan

| Id | Judul | Perlu keputusan? |
|---|---|---|
| U-1 | Lokasi tombol tindakan admin | Ya, bila ingin tombol di daftar (butuh mengubah tes lama) |
| U-2 | Aturan catatan admin dan nama yang tak terdeteksi | Disarankan |
| U-3 | 413 (dan 409 `LMS_TRANSACTION_CONFLICT`, sudah dikoreksi) | **Ya** untuk 413 (menyimpang dari kontrak) |
| U-4 | Tutup dari `menunggu` atau `gagal` | **Ya** untuk `gagal` yang tak terpulihkan |
| U-5 | Tindakan tidak mengirim langsung | Tidak (sesuai prinsip kontrak) |
| U-6 | Prune dan notify tidak di `routes/console.php` | Tidak |
| U-7 | Entri tinjauan uang kedua saat Lepas | Disarankan |
| U-8 | Penandaan setelah kirim hanya untuk `terkirim` | Bisa menunggu |
| U-9 | Nomor percobaan manual tanpa batas | Bisa menunggu |
| U-10 | Nama opsi backfill | Bisa menunggu |
| U-11 | Aturan periode backfill dan batasnya | **Ya** (finance) |
| U-12 | Bidang K-U2: `company.name` dipertahankan | Disarankan |
| U-13 | Data staging mode bayangan | Bisa menunggu |
| U-14 | Saluran email ringkasan | **Ya** (0-B) |
| U-15 | `FMS_NO_RECEIPT`: hanya Tutup | Bisa menunggu |
| U-16 | `ditutup` tidak masuk `FmsOutbox::STATUSES` | Tidak |
| U-17 | Cuplikan alasan yang disetujui saat Lepas | Disarankan |
| U-18 | Pembangunan ulang payload dan periode beku | **Ya** (finance) |
| U-19 | Baris backfill berperiode cadangan dibuat `perlu_ditinjau` | **Ya** (finance) |
| U-20 | Belum diuji terhadap FMS sungguhan | **Ya** (developer FMS) |
| U-21 | Jadwal retry sesudah Kirim ulang | Bisa menunggu |
| U-22 | "Selesai ditinjau" di D3 tidak menyentuh outbox | Tidak |
| U-23 | Kwitansi yang tiba selagi baris ditutup admin: `terkirim` menang | Tidak |
| U-24 | Payload bukan JSON saat retensi | Bisa menunggu |
| U-25 | Toleransi 90 detik pada jeda email ringkasan | Tidak |
| U-26 | Jeda email dibaca dari penanda terbaru | Bisa menunggu |
| U-27 | Tautan email tidak memfilter status | Bisa menunggu |
| U-28 | Galat ganda email lalu database: status gagal | Tidak |
| U-29 | Batas pengujian: MySQL 8, ALTER produksi, cron, SMTP | Informasi |
| U-30 | Penyimpanan penanda email tanpa mengubah `updated_at` | Tidak |
| U-31 | Tanda D3 sesudah semua baris penjualan ditutup tidak meninggalkan jejak di outbox | Disarankan |
| U-32 | Catatan tindakan admin tersimpan permanen (tanpa retensi) | Disarankan |
| U-33 | Tanpa lantai pada umur retensi (`--days`, `FMS_RETENTION_DAYS`) | Bisa menunggu |
| U-34 | Persetujuan alasan hanya untuk yang dilihat admin (sidik jari alasan) | Tidak |
| U-35 | `phpunit.xml` mengunci `APP_TIMEZONE=UTC` | Tidak |

---

## U-1. Lokasi tombol tindakan admin

- **Bertentangan atau belum diputuskan**: instruksi 01 menyebut "tiga tindakan admin di halaman Outbox FMS". Tes lama `FmsOutboxAdminPageTest::test_halaman_hanya_baca_tanpa_tombol_atau_aksi` mengunci komponen daftar: tanpa `wire:click`, `<form`, `<button`, dan tanpa metode publik baru. Tes lama tidak boleh diubah.
- **Pilihan bawaan**: tombol ada di halaman rincian per baris `/admin/fms-outbox/{id}` (komponen baru `FmsOutboxDetail`). Daftar tetap hanya baca dan hanya bertambah tampilan (kartu dan filter `ditutup`, lencana, tautan **Rincian**, banner migrasi).
- **Alasan**: memenuhi aturan "tidak mengubah tes lama" tanpa mengurangi fungsi; satu baris, satu catatan, satu riwayat per layar juga lebih aman untuk tindakan yang menyentuh uang.
- **Dampak bila diubah**: tombol di daftar mensyaratkan tes L-1 itu diganti oleh tes baru yang disetujui pemilik (perubahan tes lama dilarang tanpa keputusan). Layanan `FmsOutboxActions` tidak berubah; hanya tampilan.

## U-2. Aturan catatan admin dan nama yang tidak terdeteksi

- **Bertentangan atau belum diputuskan**: kontrak hanya menyebut catatan "wajib"; panjang dan isi yang boleh tidak diatur. Aturan keras privasi melarang nama, email, atau NPWP pembeli di catatan.
- **Pilihan bawaan**: 5 sampai 500 karakter setelah dibersihkan. Email diganti `[email]` (juga bentuk tersamar: spasi di sekitar `@` atau titik, `[at]`/`[dot]`, `(at)`, `@` lebar penuh), pola NPWP/NIK (15 atau 16 digit, dipisah titik, garis, garis miring, atau satu spasi) diganti `[npwp]`, dan nomor telepon (`0`, `62`, `+62`) diganti `[telepon]` (diperluas sesudah tinjauan SEC-3). **Nama orang tidak dapat dideteksi**, jadi form menulis peringatan "jangan menulis nama, email, atau NPWP pembeli". Catatan tidak pernah masuk log.
- **Alasan**: pembersihan otomatis hanya untuk pola yang pasti; menebak nama menghasilkan salah-hapus dan salah-lolos.
- **Dampak bila diubah**: batas panjang adalah satu konstanta. Pembersihan nama menuntut keputusan lain (daftar kata, atau melarang teks bebas dan memakai pilihan baku). **Risiko sisa yang diterima**: nama pembeli yang diketik admin akan tersimpan di riwayat tindakan.

## U-3. 413 menjadi `gagal` (dan 409 `LMS_TRANSACTION_CONFLICT`, dikoreksi sesudah tinjauan F1)

- **Bertentangan atau belum diputuskan**: kontrak bagian 3 meminta 409 `LMS_TRANSACTION_CONFLICT` dan 413 menjadi `perlu_ditinjau`. Pengirim L-2 mengklasifikasikan 413 sebagai `gagal`, dan **hanya 413 yang dikunci tes lama** (`FmsClientTest`: 413 `PAYLOAD_TOO_LARGE` menjadi `FAILED`). Versi pertama dokumen ini juga menulis bahwa 409 dikunci tes lama; itu **keliru**: tes lama hanya mengunci 409 dengan kode `IDEMPOTENCY_IN_PROGRESS` (dan 409 tanpa kode) sebagai retry, bukan 409 `LMS_TRANSACTION_CONFLICT` (terbukti: menambah satu cabang untuk kode itu tidak mematahkan satu pun tes lama).
- **Pilihan bawaan**:
  - **409 `LMS_TRANSACTION_CONFLICT` sudah sesuai kontrak** (tinjauan F1): `REJECTED`, `perlu_ditinjau` dengan alasan `LMS_TRANSACTION_CONFLICT`, tanpa jadwal, **hanya Tutup** (kwitansi sudah ada di FMS; finance mencocokkannya di Admin FMS). Lepas dan Kirim ulang ditolak `hanya_tutup`: isi lain dengan kunci lain hanya menghasilkan 409 lagi atau kwitansi ganda. 409 lain tetap retry.
  - **413 tetap `gagal`** (dapat dicoba lagi lewat **Coba lagi**, tetapi tetap 413 sampai payload berubah, dan tidak punya jalan keluar selain U-4).
- **Alasan**: mengubah 413 menuntut mengubah tes lama.
- **Dampak bila diubah**: 413 menjadi `perlu_ditinjau` butuh tahap tersendiri dengan tes pengganti yang disetujui pemilik. Sampai itu terjadi, baris 413 tidak pernah final, sehingga tidak pernah terkena retensi K-U2 (nama, email, NPWP tetap tersimpan) dan hanya berputar `gagal` → Coba lagi → `gagal`. Lihat U-4 untuk jalan keluar yang lebih kecil.

## U-4. Tutup dari `menunggu` atau `gagal`

- **Bertentangan atau belum diputuskan**: kontrak menyebut tiga tindakan dengan asal tertentu; tidak jelas apakah admin boleh menutup baris `menunggu` atau `gagal`.
- **Pilihan bawaan**: **Tutup** hanya dari `perlu_ditinjau`; **Coba lagi** hanya dari `gagal`; `menunggu` tidak punya tindakan (tidak ada tombol "hentikan").
- **Alasan**: menutup baris yang sedang diantre dapat bertabrakan dengan pengiriman yang berjalan; baris yang harus dihentikan lebih dulu ditahan lewat tanda D3.
- **Dampak bila diubah**: menambah asal ke tabel `FmsOutboxTransitions` (satu tempat) dan tes. Baris `gagal` yang tidak terpulihkan (mis. 413) saat ini tetap `gagal` sampai ada keputusan.
- **Usulan keputusan (tinjauan F2, F-4)**: izinkan **Tutup tanpa kwitansi dari `gagal`** sebagai jalan keluar tanpa mengubah tes lama (satu baris asal di tabel transisi dan satu tes baru). Tidak dikerjakan sekarang karena menutup baris `gagal` berarti penjualan yang sungguh terjadi (konfigurasi salah, atau 413) selesai **tanpa kwitansi**, keputusan akuntansi yang bukan wewenang pengembang; diusulkan dikerjakan bersama perubahan klasifikasi 413 (U-3). Sampai diputuskan, retensi K-U2 tidak menjangkau baris seperti itu (hanya `terkirim` dan `ditutup`).

## U-5. Tindakan tidak mengirim langsung

- **Bertentangan atau belum diputuskan**: kontrak tidak menyebut apakah Lepas, Coba lagi, dan Kirim ulang langsung mengirim.
- **Pilihan bawaan**: tindakan hanya mengubah status dan menjadwalkan (`next_attempt_at` = sekarang). Yang mengirim tetap cron `fms:send-outbox`.
- **Alasan**: menjaga "mati = nol permintaan keluar" dan permintaan admin tidak menggantung pada FMS.
- **Dampak bila diubah**: pengiriman langsung menambah jaringan di permintaan admin dan melanggar prinsip kontrak.

## U-6. Prune dan notify tidak didaftarkan di `routes/console.php`

- **Bertentangan atau belum diputuskan**: instruksi meminta cron tersendiri yang tidak bergantung pada `schedule:run` (belum terpasang di produksi). Menambah `Schedule::command` juga akan mematahkan tes lama `ProgramFlyerDocsAccuracyTest::test_cron_cpanel_bagian_7_...` (bagian 7 dokumen cron menyebut semua entri scheduler).
- **Pilihan bawaan**: `fms:outbox-prune` dan `fms:notify-review` hanya entri crontab (`docs/ops/CRON-CPANEL.md` bagian 13a dan 13b); tidak ada yang didaftarkan di `routes/console.php`.
- **Alasan**: mengikuti `fms:send-outbox`.
- **Dampak bila diubah**: pendaftaran scheduler butuh memperbarui bagian 7 dokumen cron dan keputusan pemilik soal memasang `schedule:run`.

## U-7. Entri tinjauan untuk uang kedua saat Lepas

- **Bertentangan atau belum diputuskan**: kontrak hanya membuat entri tinjauan `dup:<kode>` bila penjualan sudah **terkirim**. Bila baris `DUPLICATE_PAYMENT` yang belum terkirim dilepas, uang kedua tidak punya jejak di outbox dan refund bisa terlupa.
- **Pilihan bawaan**: Lepas pada baris `DUPLICATE_PAYMENT` memastikan entri `review` `dup:<kode>` ada (idempoten, tidak pernah dikirim). **Diperluas sesudah tinjauan SEC-1**: Lepas pada baris yang ditahan tanda D3 (`NEEDS_REVIEW`) juga membuat entri `review:<sha1 baris>` per baris catatan D3 sisa (mis. kode lama dibayar dengan nominal berbeda, hasil D3 `mismatch`: uang kedua yang bukan pembayaran ganda), dengan kunci yang sama seperti bila kejadian itu tiba sesudah terkirim. Alasannya: pengirim mengosongkan `alasan_catatan` begitu baris terkirim, jadi tanpa entri ini uang kedua hanya terlihat di D3. Konsekuensi: baris D3 lain yang bukan uang (mis. kuota promo terlampaui) juga menghasilkan satu entri tinjauan yang harus ditutup finance; dipilih karena menyaring mana yang uang tidak dapat dilakukan tanpa menyunting kode D3.
- **Alasan**: pembayaran ganda berarti ada uang yang harus dikembalikan; kehilangan jejaknya lebih berbahaya daripada satu entri tambahan.
- **Dampak bila diubah**: bila dihapus, finance hanya mengandalkan daftar tinjauan D3.

## U-8. Penandaan setelah kirim hanya untuk `terkirim`

- **Bertentangan atau belum diputuskan**: kontrak menyebut "baris terkirim"; perlakuan baris `ditutup` dan baris yang ditolak FMS tidak disebut.
- **Pilihan bawaan**: hanya baris `terkirim` yang diberi `ditandai_setelah_kirim_at` dan catatan. Baris `ditutup` dilewati (tanpa tanda dan tanpa entri tinjauan: final). Baris yang ditolak FMS (`perlu_ditinjau`, `attempts` > 0) tidak ditandai.
- **Alasan**: baris final tidak butuh tinjauan baru; baris yang ditolak sudah menunggu keputusan.
- **Dampak bila diubah**: perubahan kecil di `FmsOutboxWriter::onReviewFlagged`. Akibat yang diketahui: lihat U-31 (tanda D3 sesudah semua baris ditutup).

## U-9. Nomor percobaan manual tanpa batas

- **Bertentangan atau belum diputuskan**: kontrak tidak membatasi `n` pada `lms-tx:<id>:r<n>`.
- **Pilihan bawaan**: tanpa batas atas; `attempts` tidak direset (jejak total percobaan).
- **Alasan**: tiap percobaan manual adalah keputusan admin yang tercatat di riwayat.
- **Dampak bila diubah**: satu kondisi di layanan tindakan.

## U-10. Nama dan perilaku opsi backfill

- **Bertentangan atau belum diputuskan**: instruksi: "bawaan hanya melaporkan" dan opsi `--dry-run`; opsi untuk menulis tidak disebut namanya.
- **Pilihan bawaan**: bawaan dan `--dry-run` hanya melaporkan (sinonim); `--apply` menulis; `--apply` bersama `--dry-run` ditolak (status gagal).
- **Alasan**: backfill menulis uang ke antrean kirim; menulis tidak boleh terjadi karena salah ketik.
- **Dampak bila diubah**: hanya nama opsi (mis. `--execute`).

## U-11. Aturan periode backfill dan batasnya

- **Bertentangan atau belum diputuskan**: kontrak L-1h dan bagian 7: periode dari `enrollments.expires_at` dan `courses.access_duration_days` bila enrollment belum berubah sejak pembelian; selain itu tanggal bayar sampai tanggal bayar + 365 hari dengan persetujuan finance. "Belum berubah sejak pembelian" tidak punya jejak di tabel.
- **Pilihan bawaan**: cabang 1 bila semuanya berlaku: durasi kursus > 0; enrollment tidak `cancelled` dengan `expires_at` terisi; transaksi ini pembelian lunas **terakhir** untuk (pengguna, kursus); dan `access_start` hasil turunan berada dalam jendela 1 hari di sekitar tanggal bayar (sampai durasi + 1 hari). Cabang 2 untuk selain itu, dengan 365 hari literal (bukan durasi kursus). Hasil cabang 1 pun dicatat di `catatan_backfill` dan tampil di halaman admin.
- **Alasan**: aturan deterministik dan konservatif; kasus ragu jatuh ke cabang 2 yang butuh persetujuan finance.
- **Dampak bila diubah**: aturan lebih ketat (mis. membandingkan `updated_at` enrollment) memperbanyak baris cabang 2; jendela dan syarat "pembelian terakhir" dapat disetel di `PostPurchasePeriodResolver`. **Risiko sisa yang diterima**: penyuntingan manual `enrollments.expires_at` oleh admin sesudah pembelian tidak terdeteksi.

## U-12. Bidang yang dikosongkan K-U2

- **Bertentangan atau belum diputuskan**: K-U2: kosongkan "nama, email, NPWP pembeli". Tidak jelas apakah nama perusahaan (`company.name`) ikut.
- **Pilihan bawaan**: tepat tiga bidang: `buyer.name`, `buyer.email`, `company.npwp`, bernilai `null`. `company.name` dipertahankan (badan usaha, bukan orang). Pembeli perorangan (`company` null) hanya dua bidang.
- **Alasan**: instruksi dan tes wajib menyebut "tepat tiga kolom pribadi"; interpretasi paling sempit yang sesuai kata-kata keputusan.
- **Dampak bila diubah**: menambah `company.name` adalah satu konstanta (`FmsOutboxPruner::PII_PATHS`).
- **Risiko privasi yang perlu keputusan (tinjauan SEC-7)**: untuk pelaku usaha perorangan, nama usaha sering sama dengan nama pribadi, jadi `company.name` yang dipertahankan dapat memuat nama orang. Begitu pula kunci tambahan di luar tiga bidang (mis. `buyer.phone` bila kelak ada) tidak disentuh; bentuk `buyer` atau `company` yang bukan objek dilaporkan dan tidak ditandai dibersihkan (tinjauan SEC-2). Mohon konfirmasi pemilik atau konsultan pajak apakah `company.name` ikut dikosongkan.

## U-13. Data staging mode bayangan

- **Bertentangan atau belum diputuskan**: kontrak C2 meminta data staging dihapus sesudah mode bayangan. Itu di luar butir a sampai g.
- **Pilihan bawaan**: tidak otomatis; prosedur penghapusan manual dijelaskan di dokumen. Retensi K-U2 berlaku per baris menurut umur tanpa memandang target.
- **Alasan**: penghapusan di sisi FMS staging bukan wewenang LMS.
- **Dampak bila diubah**: opsi `--target` pada prune, bila diminta.

## U-14. Saluran email ringkasan

- **Bertentangan atau belum diputuskan**: pertanyaan 0-B (saluran pemberitahuan ke finance) belum terjawab.
- **Pilihan bawaan**: env baru `FMS_REVIEW_NOTIFY_EMAIL` (**kosong = mati**), **bukan** `FINANCE_EMAIL`; dikirim sinkron dari perintah cron per jam; jeda minimal 60 menit; isi hanya hitungan.
- **Alasan**: tidak membebani kotak masuk permintaan invoice tanpa persetujuan; tidak ada pengiriman email di observer atau transaksi; mati bawaan berarti tidak ada perilaku baru sebelum pemilik memutuskan.
- **Dampak bila diubah**: bila finance memilih saluran lain (Slack, daftar distribusi), hanya `FmsReviewNotifier` yang berubah.

## U-15. `FMS_NO_RECEIPT`: hanya Tutup

- **Bertentangan atau belum diputuskan**: baris dengan jawaban FMS tanpa nomor kwitansi: kontrak tidak menyebut tindakannya.
- **Pilihan bawaan**: hanya **Tutup tanpa kwitansi** (setelah finance mencocokkan di Admin FMS). Tidak ada tombol "tandai terkirim manual" dan tidak ada isian nomor kwitansi.
- **Alasan**: tanpa nomor kwitansi tidak ada yang dicocokkan; mengarang nomor berbahaya.
- **Dampak bila diubah**: tindakan "isi nomor kwitansi" butuh keputusan dan tes.

## U-16. `ditutup` tidak masuk `FmsOutbox::STATUSES`

- **Bertentangan atau belum diputuskan**: `FmsOutboxModelTest::test_konstanta_status_dan_alasan` mengunci `STATUSES` pada empat nilai.
- **Pilihan bawaan**: konstanta baru `STATUS_CLOSED`, `ALL_STATUSES` (lima), dan `FINAL_STATUSES`; `STATUSES` tidak diubah.
- **Alasan**: tes lama tidak boleh diubah.
- **Dampak bila diubah**: menyatukan daftar menuntut mengubah tes lama.

## U-17. Cuplikan alasan yang disetujui saat Lepas

- **Bertentangan atau belum diputuskan**: pemeriksaan ulang sebelum kirim menahan lagi alasan keadaan yang permanen (pembayaran ganda, manual, di atas batas). Tanpa penanganan, Lepas menjadi putaran sia-sia tiap menit dan skenario instruksi 8 dan 9 tidak pernah terkirim. Kontrak diam.
- **Pilihan bawaan**: Lepas menyimpan `dilepas_at` dan `alasan_disetujui` (alasan keadaan yang berlaku saat itu); pemeriksaan ulang tidak menahan alasan yang sudah disetujui. Kejadian D3 **baru** menahan lagi dan menggugurkan persetujuan. "Transaksi tidak lagi lunas" dan integritas payload tidak pernah ditutup cuplikan.
- **Alasan**: persetujuan admin bermakna hanya bila berlaku sampai ada kejadian baru; pertahanan berlapis tetap utuh.
- **Dampak bila diubah**: alternatif melewati pemeriksaan ulang sepenuhnya untuk baris yang dilepas menghilangkan pertahanan berlapis.

## U-18. Pembangunan ulang payload dan periode beku

- **Bertentangan atau belum diputuskan**: kontrak mengizinkan payload dibangun ulang pada kirim ulang manual. Skenario 10 menuntut baris `PRODUCT_CODE_MISSING` dapat dilepas setelah kode diisi. Periode yang dihitung ulang sesudah akses diberikan salah bila memakai `AccessPeriodCalculator` (ia mengasumsikan keadaan sebelum pemberian akses dan menghasilkan perpanjangan setahun ke depan).
- **Pilihan bawaan**: Lepas membangun ulang hanya bila payload tidak lengkap **dan** `attempts = 0` (FMS belum pernah melihat kuncinya); Kirim ulang manual selalu. **Periode beku menang** (pendapatan yang benar tidak boleh bergeser); `PostPurchasePeriodResolver` hanya mengisi yang kosong. Periode cadangan (tanggal bayar + 365 hari) wajib disetujui eksplisit (kotak centang). Identitas (kode dibayar, nominal, id Midtrans) dan komposisi bundle dijaga. Konsekuensinya: **koreksi periode setelah `ACCESS_PERIOD_INVALID` tidak didukung**; itu keputusan finance di FMS atau input manual.
- **Alasan**: kunci yang sama dengan isi berbeda ditolak FMS (`IDEMPOTENCY_KEY_REUSED`); periode pendapatan tidak boleh berubah diam-diam.
- **Dampak bila diubah**: mengabaikan persetujuan periode melanggar kontrak bagian 7; membiarkan periode segar menang dapat mengubah periode pendapatan yang sudah benar.

## U-19. Baris backfill berperiode cadangan dibuat `perlu_ditinjau`

- **Bertentangan atau belum diputuskan**: kontrak bagian 7: periode cadangan hanya "dengan persetujuan finance". Tidak jelas apakah persetujuan per baris atau sekali untuk semua.
- **Pilihan bawaan**: baris cabang 2 selalu dibuat `perlu_ditinjau` (`ACCESS_PERIOD_MISSING`) dengan `catatan_backfill` "perlu persetujuan finance"; tidak terkirim sebelum admin memakai Lepas dengan persetujuan periode.
- **Alasan**: baris `menunggu` akan terkirim otomatis tanpa persetujuan.
- **Dampak bila diubah**: bila finance menyetujui sekali untuk semua, baris itu dapat dibuat `menunggu` dengan catatan.

## U-20. Belum diuji terhadap FMS sungguhan

- **Bertentangan atau belum diputuskan**: kontrak bagian 8 butir 7: developer FMS belum mengonfirmasi (a) kunci `lms-tx:<id>:r<n>` untuk `lms_transaction_id` yang sama, (b) jawaban 200 dengan nomor kwitansi yang sama untuk kunci baru dan isi sama, (c) 409 `LMS_TRANSACTION_CONFLICT` untuk isi berbeda.
- **Pilihan bawaan**: seluruh perilaku diuji dengan FMS tiruan (`Http::fake`, berstate: kwitansi unik per `lms_transaction_id`) yang mengikuti kontrak. Tidak ada klaim terverifikasi terhadap FMS sungguhan.
- **Alasan**: staging belum ada.
- **Dampak bila diubah**: perilaku FMS sungguhan dapat berbeda; **diuji di staging (I-1) sebelum Kirim ulang manual dipakai di produksi**. Bila FMS menggandakan kwitansi untuk kunci `:r<n>`, Kirim ulang manual harus dinonaktifkan.

## U-21. Jadwal retry sesudah Kirim ulang

- **Bertentangan atau belum diputuskan**: kontrak tidak mengatur jadwal retry sesudah percobaan manual.
- **Pilihan bawaan**: melanjutkan jenjang `attempts` kumulatif (tidak direset).
- **Alasan**: menjaga jejak total percobaan.
- **Dampak bila diubah**: reset `attempts` mengacaukan jejak.

## U-22. "Selesai ditinjau" di D3 tidak menyentuh outbox

- **Bertentangan atau belum diputuskan**: kontrak bagian 3: menekan "Selesai ditinjau" tidak melepas atau menutup baris outbox.
- **Pilihan bawaan**: dipatuhi (dijaga tes lama). Halaman rincian memberi petunjuk bahwa admin menindak keduanya.
- **Alasan**: dan kode D3 tidak boleh disunting.
- **Dampak bila diubah**: otomatisasi menuntut menyunting D3 (dilarang).

## U-23. Kwitansi yang tiba selagi baris ditutup admin: `terkirim` menang

- **Bertentangan atau belum diputuskan**: celah balapan: kejadian D3 yang jatuh selagi permintaan berjalan mengosongkan klaim baris, sehingga baris yang sedang dikirim dapat menjadi `perlu_ditinjau` lalu ditutup admin sebelum jawaban FMS tiba. Kwitansi sudah ada di FMS.
- **Pilihan bawaan**: `FmsOutboxSender::record` menerima `ditutup` sebagai asal yang boleh menjadi `terkirim` ("kwitansi sudah ada di FMS: terkirim menang"), mencatat nomor dan alasan di `alasan_catatan`, dan mempertahankan `ditutup_at`.
- **Alasan**: baris tanpa catatan kwitansi yang sebenarnya ada di FMS lebih berbahaya daripada status yang berubah dari `ditutup`.
- **Dampak bila diubah**: baris `ditutup` tidak pernah berubah, dengan risiko kwitansi yatim di FMS.

## U-24. Payload bukan JSON saat retensi

- **Bertentangan atau belum diputuskan**: payload yang rusak (bukan JSON) tidak dapat dikosongkan per bidang.
- **Pilihan bawaan**: dilaporkan (`tidak terbaca`) tiap eksekusi dan **dibiarkan apa adanya, tidak ditandai** sebagai dibersihkan.
- **Alasan**: menandai baris yang datanya masih ada akan menyembunyikan kebocoran retensi.
- **Dampak bila diubah**: bila pemilik ingin payload rusak dikosongkan seluruhnya, itu perubahan kecil di `FmsOutboxPruner` dengan kehilangan data yang disengaja.

## U-25. Toleransi 90 detik pada jeda email ringkasan

- **Bertentangan atau belum diputuskan**: rancangan menulis "tunda bila penanda terbaru lebih baru dari sekarang dikurangi jeda". Dengan cron tiap jam (`5 * * * *`) dan jeda 60 menit, cron yang bergeser beberapa detik dari eksekusi sebelumnya menunda email satu jam penuh.
- **Pilihan bawaan**: jeda dikurangi toleransi 90 detik (`FmsReviewNotifier::GRACE_SECONDS`); dibuktikan tes (cron berikutnya satu detik kurang dari 60 menit tetap mengirim; 58 menit masih menunda).
- **Alasan**: tanpa toleransi, latensi email efektif dua kali lipat separuh waktu.
- **Dampak bila diubah**: menghapus toleransi mengembalikan penundaan satu putaran penuh.

## U-26. Jeda email dibaca dari penanda terbaru

- **Bertentangan atau belum diputuskan**: jeda dihitung dari `MAX(finance_notified_at)` di tabel. Tindakan admin (Lepas, Coba lagi, Kirim ulang) mengosongkan penanda baris yang baru diberi tahu, sehingga jeda dapat tampak lebih pendek dari yang dikonfigurasi.
- **Pilihan bawaan**: mengikuti rancangan (tanpa penyimpanan jeda terpisah).
- **Alasan**: tidak menambah kolom atau tabel; cron per jam sudah membatasi paling sering satu email per jam; banjir mensyaratkan banyak baris baru berturut-turut ditindak admin.
- **Dampak bila diubah**: menyimpan cap kirim terakhir di cache atau tabel kecil; tidak dilakukan karena penyimpanan cache produksi belum diketahui.
- **Dibuktikan oleh tinjauan (SEC-5)**: email pertama T+0, admin melepas baris yang baru diberi tahu, baris baru semenit kemudian, lalu `fms:notify-review` mengirim email **kedua** padahal jeda 60 menit; tanpa tindakan admin, T+2 menit tetap tertunda. Tidak diperbaiki karena alternatifnya (cap kirim terpisah di cache atau tabel, atau tidak mengosongkan penanda pada tindakan admin sehingga pengirim harus mengosongkannya saat baris kembali ke `perlu_ditinjau`) menambah ketergantungan atau menyentuh jalur pengirim. Dampak praktis kecil: tidak ada jalur HTTP atau pengguna biasa yang memicu email, penerima hanya dari env yang divalidasi, dan cron per jam membatasi laju.

## U-27. Tautan email tidak memfilter status

- **Bertentangan atau belum diputuskan**: rancangan menulis tautan ke halaman Outbox FMS dengan petunjuk "pilih filter Status: perlu ditinjau". Komponen daftar tidak mengikat filter ke URL, dan menambah properti publik atau atribut `#[Url]` melanggar kontrak tes lama (tanpa metode atau properti publik baru).
- **Pilihan bawaan**: tautan polos ke halaman daftar; email memuat petunjuk memilih filter.
- **Alasan**: tes lama tidak boleh diubah.
- **Dampak bila diubah**: satu atribut `#[Url]` bila tes lama diperbarui.

## U-28. Galat ganda email lalu database: status gagal

- **Bertentangan atau belum diputuskan**: rancangan: kegagalan email selalu `SUCCESS`. Bila email gagal **dan** penanda tidak dapat dilepas (galat database), baris itu tidak akan diberi tahu lagi tanpa ada yang tahu.
- **Pilihan bawaan**: hanya dalam kasus galat ganda itu perintah berstatus gagal dan mencetak pesan jelas serta mencatat `fms.notify_release_failed` (kelas galat saja).
- **Alasan**: kehilangan pemberitahuan diam-diam lebih buruk daripada satu galat cron.
- **Dampak bila diubah**: selalu `SUCCESS` menyembunyikan kasus itu.

## U-29. Batas pengujian

- **Bertentangan atau belum diputuskan**: sandbox hanya punya MariaDB 10.11 dan PHP 8.3; produksi MySQL 8 dan PHP 8.2; tanpa SMTP, cPanel, dan FMS sungguhan.
- **Pilihan bawaan**: dilaporkan apa adanya di dokumen (bagian 10 `L1-L6-OUTBOX-FMS.md`): latihan migrasi **belum dilatih di MySQL 8**; `migrate --pretend` tidak memperlihatkan `ALTER` pada migrasi bersyarat; lama `ALTER` pada tabel produksi tidak diukur; email hanya diuji dengan `Mail::fake` dan transport tiruan; cron cPanel belum dicoba; `npm run build` tidak dijalankan (L-7 tidak menambah aset).
- **Alasan**: tidak ada yang diklaim hijau tanpa dijalankan.
- **Dampak bila diubah**: lakukan latihan di MySQL 8 dan satu pengiriman email uji ke alamat finance sebelum cron dipasang.

## U-30. Penyimpanan penanda email tanpa mengubah `updated_at`

- **Bertentangan atau belum diputuskan**: menandai baris "sudah diberi tahu" lewat model Eloquent akan memperbarui `updated_at`, yang dipakai sebagai cadangan umur retensi dan terbaca sebagai perubahan isi baris.
- **Pilihan bawaan**: klaim memakai query builder polos (`UPDATE ... SET finance_notified_at`), `updated_at` tidak disentuh (dijaga tes).
- **Alasan**: penanda adalah metadata, bukan perubahan baris.
- **Dampak bila diubah**: tidak ada dampak fungsional selain jejak `updated_at`.

## U-31. Tanda D3 sesudah SEMUA baris penjualan ditutup tidak meninggalkan jejak di outbox

- **Bertentangan atau belum diputuskan**: kontrak mewajibkan catatan dan entri tinjauan untuk tanda D3 yang jatuh sesudah baris `terkirim` (butir c), tetapi diam untuk baris `ditutup`. `FmsOutboxWriter::onReviewFlagged` melewati baris `ditutup` (U-8), jadi bila **semua** baris penjualan sebuah transaksi sudah ditutup, uang yang masuk sesudahnya (mis. pembayaran kedua) hanya terlihat di D3 (`needs_review_at`), bukan di halaman Outbox maupun email ringkasan (tinjauan RV-D3-2: jumlah baris 2 sebelum dan sesudah tanda).
- **Pilihan bawaan**: tidak diubah (baris `ditutup` final dan dilewati); keterbatasannya ditulis di `L1-L6-OUTBOX-FMS.md` bagian 9.
- **Alasan**: membuka jejak untuk baris ditutup berarti menambah entri tinjauan internal untuk transaksi yang finance anggap selesai (mis. sudah direfund); itu keputusan proses finance.
- **Dampak bila diubah**: pilihan konservatif adalah memperlakukan baris `ditutup` seperti `terkirim` **hanya untuk jejak** (entri tinjauan internal), tanpa membuka kembali barisnya: perubahan kecil di `onReviewFlagged` (cabang `ditutup`) dengan tes baru.

## U-32. Catatan tindakan admin tersimpan permanen (tanpa retensi)

- **Bertentangan atau belum diputuskan**: `fms_tindakan_admin.catatan` adalah jejak audit siapa-kapan-mengapa dan tidak tersentuh `fms:outbox-prune` (K-U2 menyebut payload). Pembersih catatan (U-2) hanya menyamarkan email, NPWP/NIK, dan telepon; **nama** yang diketik admin tidak terdeteksi dan akan tersimpan selamanya, tampil di halaman rincian (hanya admin).
- **Pilihan bawaan**: tidak ada retensi atas catatan; form memberi peringatan "jangan menulis nama pembeli".
- **Alasan**: riwayat tindakan adalah bukti audit keuangan; menghapus isinya diam-diam melemahkan jejak itu tanpa keputusan pemilik.
- **Dampak bila diubah**: prune dapat mengganti `catatan` riwayat baris yang sudah dibersihkan menjadi penanda tetap (mis. "[dibersihkan K-U2]") atau menghapus riwayat sesudah N hari; perubahan kecil di `FmsOutboxPruner` dengan kehilangan jejak yang disengaja.

## U-33. Tanpa lantai pada umur retensi

- **Bertentangan atau belum diputuskan**: `--days` menerima bilangan bulat positif apa pun dan `FMS_RETENTION_DAYS` menerima nilai >= 1. Salah ketik (`--days=1`) membersihkan baris yang baru terkirim, padahal finance membutuhkan datanya untuk rekonsiliasi (tutup buku Januari paling cepat 20 Feb 2027), dan pembersihan tidak dapat dibatalkan (tinjauan SEC-6).
- **Pilihan bawaan**: tidak ada lantai; peringatan ditulis di `docs/ops/CRON-CPANEL.md` 13a (jalankan `--dry-run` dulu, biarkan 90).
- **Alasan**: tes L-7 sengaja mencoba nilai kecil (10 dan 30 hari) untuk membuktikan batas; lantai adalah kebijakan, bukan perbaikan bug.
- **Dampak bila diubah**: lantai (mis. 30 hari) atau meminta `--force` di bawahnya: satu kondisi di `FmsConfig::retentionDays()` dan `PruneFmsOutbox`, plus penyesuaian tes retensi yang memakai nilai kecil.

## U-34. Persetujuan alasan hanya untuk yang dilihat admin

- **Bertentangan atau belum diputuskan**: kontrak diam tentang tanda D3 yang muncul di antara admin membuka halaman dan menekan tombol. Tanpa penjagaan, Lepas dan Kirim ulang menyetujui **semua** alasan keadaan saat tombol ditekan, termasuk yang belum pernah dilihat admin (tinjauan F-1).
- **Pilihan bawaan**: halaman menyimpan sidik jari alasan (hash status, alasan, catatan, dan alasan keadaan yang dapat disetujui; properti terkunci) dan layanan menolaknya `alasan_berubah` bila beda dari baris yang dikunci; sidik jari diperbarui sesudah tiap tindakan sehingga klik berikutnya sesudah membaca alasan baru diterima. Hanya Lepas dan Kirim ulang (yang menyetujui alasan); Tutup dan Coba lagi tidak. Pemanggil layanan tanpa token (mis. skrip) tidak dibatasi.
- **Alasan**: persetujuan yang tidak dilihat bukan persetujuan; biayanya satu klik tambahan pada kejadian yang jarang.
- **Dampak bila diubah**: menghapus parameter token dari pemanggilan halaman mengembalikan perilaku lama. Tidak ada perubahan skema.

## U-35. `phpunit.xml` mengunci `APP_TIMEZONE=UTC`

- **Bertentangan atau belum diputuskan**: tinjauan F-3 membuktikan 128 tes FMS (L-1 sampai L-7) hanya hijau pada zona UTC, karena tes membekukan waktu dengan `Carbon::parse('... 03:00:00', 'UTC')`. Perubahan ini menyentuh `phpunit.xml` (di luar `tests/`).
- **Pilihan bawaan**: `<env name="APP_TIMEZONE" value="UTC" force="true"/>` seperti `API_AUTH_ALLOW_GET`; dijaga `FmsTestTimezoneTest`. Variabel lingkungan **shell** tetap mengalahkan berkas `.env` (jangan mengekspor `APP_TIMEZONE` saat menjalankan tes).
- **Alasan**: developer dengan `.env` berzona `Asia/Jakarta` menerima ratusan kegagalan palsu yang dapat menutupi regresi nyata; CI dan `.env.example` sudah UTC, jadi tidak ada perubahan di sana.
- **Dampak bila diubah**: tanpa kunci, `.env` Jakarta kembali menggagalkan tes FMS; alternatifnya mengubah semua `Carbon::parse(..., 'UTC')` di tes menjadi mengikuti zona aplikasi.

---

## Pertanyaan terbuka dari kontrak yang tidak dijawab L-7

1. **0-B**: saluran dan penerima pemberitahuan finance (U-14).
2. **K§8 butir 7**: konfirmasi developer FMS atas kunci `:r<n>` dan jawaban 200/409 (U-20).
3. Kebijakan retensi data **staging** sesudah mode bayangan (U-13).
4. Cara menjalankan perintah manual sekali jalan di cPanel tanpa SSH (backfill; dokumen cron menyebut terminal cPanel atau cron sementara yang segera dihapus, tanpa memutuskan).
