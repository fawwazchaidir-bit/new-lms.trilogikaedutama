# Usulan keputusan L-7: yang bertentangan atau belum diputuskan, dan pilihan sementara yang dipakai

Dokumen ini mencatat setiap titik di pekerjaan L-7 (sisa kontrak final bagian 3 dan 5, retensi K-U2, email ringkasan) yang **menyimpang** dari kontrak atau instruksi, atau yang **belum diputuskan** pemilik. Tiap butir memuat: apa yang bertentangan atau belum diputuskan; **pilihan bawaan** yang dipakai sementara (selalu yang paling konservatif atau aman); alasan; dan dampak bila pemilik memilih lain. Tidak ada butir di sini yang menghentikan pekerjaan: semuanya sudah dikerjakan dengan pilihan bawaannya dan dapat diubah kemudian. Butir U-31 sampai U-35 ditambahkan sesudah tinjauan dan audit mutasi; U-2, U-3, U-4, U-7, U-8, U-12, dan U-26 dikoreksi atau diperluas oleh temuan yang sama. **L-7b (lanjutan audit #50 sampai #52, 22 Des 2026)**: **U-4, U-12, dan U-33 DIPUTUSKAN pemilik pada 22 Des 2026 dan ditutup** (Tutup dari `gagal`; `company.name` ikut dikosongkan; batas aman retensi 60 hari), dan butir **U-36 sampai U-44** ditambahkan untuk penahanan target (L7-1), semantik batas 60 hari, akibat Tutup dari `gagal`, `flock -n`, dan hal yang dicatat tetapi tidak dikerjakan. **Tindak lanjut tinjauan L-7b** menambah **U-45 sampai U-47** (pemulihan otomatis penanda basi, beberapa penanda aktif, batas atas retensi) dan mengubah U-37, U-38, U-39, U-40, dan U-42. **L-7c (22 Des 2026)**: **U-38 DIPUTUSKAN pemilik: YA** (URL FMS salah menahan target seperti kredensial salah) dan dikerjakan; **U-39 tercakup sebagian** (email ringkasan menyebut target yang ditahan; saluran 0-B tetap terbuka); U-37 diberi catatan bahwa probe makin penting; dan butir **U-48 sampai U-57** ditambahkan untuk cakupan predikat, penurunan sebab tanpa migrasi, penanda campuran, teks sebab, skema lama, email penahanan, peringatan Tutup, jejak pelepasan otomatis, dan keterlihatan sebelum saklar menyala. Rincian pekerjaan: `docs/paket-fms/L7C-TAHAN-TARGET-URL-SALAH.md`.

Rujukan: "kontrak" = `docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md` beserta kontrak final bagian 3, 5, 6, 7, 8; "instruksi 01" = instruksi developer LMS bagian 4 (L-7); "K-U2" = keputusan pemilik soal retensi; "0-B" = pertanyaan saluran email finance yang belum terjawab. Ringkasan perilaku ada di `docs/paket-fms/L1-L6-OUTBOX-FMS.md` bagian 12 sampai 16 (bagian 16 = L-7b).

Dua aturan keras membentuk sebagian besar butir di bawah: (1) **tes yang sudah ada tidak boleh diubah atau dihapus** (hanya menambah berkas tes baru; pada L-7b hanya tes yang ditambahkan PR #50 yang disesuaikan minimal karena tiga keputusan pemilik 22 Des 2026, dan tidak satu pun tes `origin/main`), dan (2) **kode uang D3 tidak disunting** (`CheckoutService::applyGatewayStatus`, `applyOldCodePayment`, `transaction_codes`, `needs_review_at`, `Transaction::booted()`).

## Ringkasan

| Id | Judul | Perlu keputusan? |
|---|---|---|
| U-1 | Lokasi tombol tindakan admin | Ya, bila ingin tombol di daftar (butuh mengubah tes lama) |
| U-2 | Aturan catatan admin dan nama yang tak terdeteksi | Disarankan |
| U-3 | 413 (dan 409 `LMS_TRANSACTION_CONFLICT`, sudah dikoreksi) | **Ya** untuk 413 (menyimpang dari kontrak) |
| U-4 | Tutup dari `menunggu` atau `gagal` | **DIPUTUSKAN pemilik 22 Des 2026** (Tutup dari `gagal` sah) |
| U-5 | Tindakan tidak mengirim langsung | Tidak (sesuai prinsip kontrak) |
| U-6 | Prune dan notify tidak di `routes/console.php` | Tidak |
| U-7 | Entri tinjauan uang kedua saat Lepas | Disarankan |
| U-8 | Penandaan setelah kirim hanya untuk `terkirim` | Bisa menunggu |
| U-9 | Nomor percobaan manual tanpa batas | Bisa menunggu |
| U-10 | Nama opsi backfill | Bisa menunggu |
| U-11 | Aturan periode backfill dan batasnya | **Ya** (finance) |
| U-12 | Bidang K-U2: `company.name` ikut dikosongkan | **DIPUTUSKAN pemilik 22 Des 2026** (ikut dikosongkan) |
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
| U-33 | Lantai pada umur retensi (`--days`, `FMS_RETENTION_DAYS`) | **DIPUTUSKAN pemilik 22 Des 2026** (batas aman 60 hari, `--force`) |
| U-34 | Persetujuan alasan hanya untuk yang dilihat admin (sidik jari alasan) | Tidak |
| U-35 | `phpunit.xml` mengunci `APP_TIMEZONE=UTC` | Tidak |
| U-36 | 401/403: hibrida baris penanda, bukan "semua baris tetap menunggu" | **Ya** (menyimpang dari kata audit) |
| U-37 | Cara melepas penahanan target; probe opsional `FMS_HOLD_PROBE_MINUTES` (bawaan mati) | Disarankan: nyalakan `30` bersama pemeriksaan harian halaman Outbox (makin penting sejak L-7c: U-57) |
| U-38 | Cakupan penahanan: 404/405/3xx (URL salah) menahan target | **DIPUTUSKAN pemilik 22 Des 2026** (YA; dikerjakan L-7c) |
| U-39 | Pemberitahuan aktif saat target ditahan | **Tercakup sebagian oleh L-7c** (email ringkasan menyebut target ditahan); saluran 0-B tetap **ya, sebelum `FMS_SYNC_ENABLED=true`** |
| U-40 | Semantik batas retensi: env di bawah 60 atau di atas 3650 tidak berlaku; `--force` hanya bersama `--days` | Bisa menunggu |
| U-41 | Akibat akuntansi Tutup dari `gagal` | Informasi |
| U-42 | `flock -n` hanya pada baris baru (prune, notify); `fms:send-outbox` tetap seperti di main | Bisa menunggu (butuh verifikasi cPanel bila ingin diperluas) |
| U-43 | Dicatat, tidak dikerjakan (lima hal) | Keputusan terpisah |
| U-44 | Perlindungan L7-1 butuh migrasi L-7b sebelum saklar menyala | Tidak (urutan deploy) |
| U-45 | Penanda basi dikembalikan ke antrean otomatis oleh pengirim | Disarankan |
| U-46 | Beberapa penanda aktif: Coba lagi melepas semuanya, Tutup hanya satu | Tidak |
| U-47 | Batas atas retensi 3650 hari dan pemotongan umur di pembersih | Disarankan |
| U-48 | Cakupan predikat `isTargetConfigProblem()` (L-7c) | Bisa menunggu |
| U-49 | Sebab penahanan diturunkan dari `last_http_status` baris penanda, tanpa migrasi (L-7c) | Tidak |
| U-50 | Penanda kredensial dan URL pada satu target (L-7c) | Tidak |
| U-51 | Teks sebab tetap buatan LMS; kode reason dari URL yang salah tidak disimpan atau ditampilkan (L-7c) | Bisa menunggu |
| U-52 | Skema lama (migrasi L-7b belum jalan): 404/405/3xx menghentikan sisa baris eksekusi itu (L-7c) | Tidak (urutan deploy) |
| U-53 | Email ringkasan boleh terkirim hanya karena target ditahan (L-7c) | Disarankan |
| U-54 | Isi email penahanan: hanya nama target dan kode sebab (L-7c) | Bisa menunggu |
| U-55 | Peringatan Tutup dari `gagal` memakai `attempts > 1` (L-7c) | Bisa menunggu |
| U-56 | Jejak pelepasan otomatis di `fms_tindakan_admin` (L-7c) | Bisa menunggu |
| U-57 | Probe penahanan dan keterlihatan sebelum `FMS_SYNC_ENABLED=true` (L-7c) | **Ya** (nyalakan `FMS_HOLD_PROBE_MINUTES=30` dan email ringkasan) |
| U-58 | Konfigurasi salah lain yang tetap menghanguskan batch: 200 tanpa kwitansi, 400, 410, 415, 421 (L-7c, tinjauan) | **Disarankan** sebelum `FMS_SYNC_ENABLED=true` |
| U-59 | Batas waktu job CI `tests` dinaikkan dari 10 ke 20 menit (L-7c, tinjauan) | Bisa menunggu |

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
  - **413 tetap `gagal`** (dapat dicoba lagi lewat **Coba lagi**, tetapi tetap 413 sampai payload berubah, dan jalan keluarnya Tutup dari `gagal`, sah sejak L-7b: U-4).
- **Alasan**: mengubah 413 menuntut mengubah tes lama.
- **Dampak bila diubah**: 413 menjadi `perlu_ditinjau` butuh tahap tersendiri dengan tes pengganti yang disetujui pemilik. Sampai itu terjadi, baris 413 tetap `gagal`; sejak L-7b admin dapat menutupnya (U-4, diputuskan pemilik 22 Des 2026) sehingga baris itu final dan ikut retensi K-U2; yang tidak pernah ditutup tetap tidak final dan tidak dibersihkan (U-41).

## U-4. Tutup dari `menunggu` atau `gagal` (DITUTUP: diputuskan pemilik 22 Des 2026)

- **Bertentangan atau belum diputuskan** (semula): kontrak menyebut tiga tindakan dengan asal tertentu; tidak jelas apakah admin boleh menutup baris `menunggu` atau `gagal`. Baris `gagal` yang tidak terpulihkan (mis. 413) hanya berputar `gagal` → Coba lagi → `gagal`, tidak pernah final, dan tidak pernah terkena retensi K-U2 (tinjauan F2, F-4).
- **Keputusan pemilik (22 Des 2026, audit #50 sampai #52)**: **Tutup tanpa kwitansi sah dari `gagal`**. Dikerjakan di L-7b (lihat U-41 untuk akibat akuntansinya).
- **Yang dipakai**: Tutup dari `perlu_ditinjau` **dan `gagal`** (hanya `sale`; entri `review` tidak pernah `gagal`); Coba lagi hanya dari `gagal`; `menunggu` tetap tanpa tindakan (tidak ada tombol "hentikan": menutup baris yang sedang diantre dapat bertabrakan dengan pengiriman yang berjalan). Satu perubahan di tabel `FmsOutboxTransitions` (sumber tunggal); layanan tindakan, riwayat, dan retensi (umur dari `ditutup_at`) tidak berubah perilakunya. Catatan wajib seperti tindakan lain.
- **Dampak**: baris `gagal` yang ditutup final dan ikut retensi K-U2; yang tidak pernah ditutup tetap tidak disentuh.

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

## U-12. Bidang yang dikosongkan K-U2 (DITUTUP: diputuskan pemilik 22 Des 2026)

- **Bertentangan atau belum diputuskan** (semula): K-U2 meminta kosongkan "nama, email, NPWP pembeli"; tidak jelas apakah nama perusahaan (`company.name`) ikut. Untuk pelaku usaha perorangan nama usaha sering sama dengan nama pribadi (tinjauan SEC-7).
- **Keputusan pemilik (22 Des 2026, audit #50 sampai #52)**: **`company.name` ikut dikosongkan** 90 hari sesudah `terkirim` atau `ditutup`, bersama `buyer.name`, `buyer.email`, dan `company.npwp`. Dikerjakan di L-7b.
- **Yang dipakai**: `FmsOutboxPruner::PII_PATHS` memuat empat bidang; pembeli perorangan (`company` null) tetap dua bidang. `payload_sha256` tetap (risiko dicatat: sesudah prune hash itu hanya bukti isi yang dulu dikirim, tidak lagi dapat dicocokkan dengan `payload_json` tersimpan; tidak diubah). Tes PR #50 yang mengunci "nama perusahaan dipertahankan" disesuaikan minimal.
- **Sisa risiko**: kunci tambahan di luar empat bidang (mis. `buyer.phone` bila kelak ada) tidak disentuh; bentuk `buyer` atau `company` yang bukan objek dilaporkan dan tidak ditandai dibersihkan (tinjauan SEC-2).
- **Baris yang sudah dibersihkan sebelum L-7b (tinjauan RT-KEP-7)**: pembersih melewati baris ber-`pii_purged_at`, jadi baris yang dibersihkan dengan aturan tiga bidang tidak dibersihkan ulang dan `company.name` di payload-nya tetap ada. Dampak produksi praktis nol (pengiriman mulai 1 Jan 2027; pembersihan pertama paling cepat akhir April 2027), tetapi DB staging atau baris yang dibersihkan dengan `--days` kecil sebelum L-7b dapat masih memuatnya. Tidak ada perintah penyusul; mengosongkannya sekali jalan adalah keputusan terpisah.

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

## U-33. Lantai pada umur retensi (DITUTUP: diputuskan pemilik 22 Des 2026)

- **Bertentangan atau belum diputuskan** (semula): `--days` menerima bilangan bulat positif apa pun dan `FMS_RETENTION_DAYS` menerima nilai >= 1. Salah ketik (`--days=1`) membersihkan baris yang baru terkirim, padahal finance membutuhkan datanya untuk rekonsiliasi (tutup buku Januari paling cepat 20 Feb 2027), dan pembersihan tidak dapat dibatalkan (tinjauan SEC-6).
- **Keputusan pemilik (22 Des 2026, audit #50 sampai #52)**: `FMS_RETENTION_DAYS` dan `--days` di bawah **60** ditolak tanpa `--force`. Semantik rinci: U-40.
- **Yang dipakai**: `FmsConfig::RETENTION_FLOOR_DAYS = 60`, satu titik baca `FmsConfig::retentionDays()` yang aman, kebijakan `--days`/`--force` di `PruneFmsOutbox`. Tes PR #50 yang memakai nilai kecil (30 hari) disesuaikan minimal.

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

## U-36. 401/403: hibrida baris penanda, bukan "semua baris tetap menunggu"

- **Bertentangan atau belum diputuskan**: audit #50 (L7-1) meminta kredensial salah tidak menghanguskan satu baris per menit dan menyebut "baris tetap `menunggu`". Tes lama `origin/main` (`FmsOutboxSenderTest::test_400_401_403_menjadi_gagal_dan_berhenti`, `test_401_menghentikan_sisa_baris_target_itu_tetapi_target_lain_jalan_terus`, `FmsSenderEdgeCasesTest::test_401_kredensial_salah_tetap_gagal_menurut_kontrak`) dan kontrak bagian 3 mengunci bahwa baris yang menerima 401/403 menjadi `gagal`.
- **Pilihan bawaan**: baris **pertama** yang kena 401 `AUTH_FAILED`/401 tanpa kode/403 tetap `gagal` dan menyimpan sidik jari konfigurasi target (kolom `sidik_kredensial`, 16 heksa HMAC); target **ditahan** selama ada baris `gagal` bersidik sama dengan konfigurasi sekarang (nol permintaan, baris lain tetap `menunggu`, target lain jalan terus). Kerugian turun dari satu baris per menit menjadi satu baris per kejadian.
- **Alasan**: (a) murni (semua baris tetap `menunggu`) mematahkan tiga tes lama dan kontrak, dan tes lama tidak boleh diubah; (b) perintah/tindakan massal `fms:requeue` tidak mencegah kerugian (baris tetap hangus, lalu dipulihkan), butuh halaman massal baru padahal daftar admin dikunci hanya-baca, dan terminal cPanel belum tentu ada. Hibrida: lepas **otomatis** saat `.env` diperbaiki, satu klik bila perbaikan di sisi FMS.
- **Dampak bila diubah**: "menunggu-murni" menuntut mengubah tiga tes lama dan kontrak bagian 3 (keputusan pemilik); tabel penahan terpisah atau cache ditolak (cache hilang saat `optimize:clear` deploy; tabel butuh siklus hidup sendiri).

## U-37. Cara melepas penahanan target; probe opsional

- **Bertentangan atau belum diputuskan**: jalan keluar bila perbaikan ada di sisi FMS tanpa perubahan konfigurasi LMS; dan apakah perlu probe otomatis berkala. Tinjauan **R1 (major)**: tanpa kedaluwarsa dan tanpa probe, satu respons 403 sesaat (mis. HTML dari WAF) menghentikan seluruh aliran ke FMS tanpa suara sampai admin membuka halaman Outbox (simulasi 600 menit: 1 permintaan, 139 baris menunggu, 0 terkirim).
- **Pilihan bawaan**: otomatis saat sidik konfigurasi berubah (URL, Key ID, rahasia; penanda basi sekarang kembali ke antrean sendiri, U-45); manual lewat **Coba lagi** pada baris penanda (satu klik, satu catatan, baris itu sekaligus menjadi percobaan) atau **Tutup**. **Probe berkala ada tetapi MATI bawaan**: `FMS_HOLD_PROBE_MINUTES` (0 = mati; 5 sampai 1440 menit). Bila diisi, tiap N menit HANYA baris penanda dicoba ulang dengan satu permintaan lewat jalur pengiriman biasa; diterima/ditolak karena isi/gangguan = penahanan lepas (penanda aktif lain ikut kembali), ditolak kredensial lagi = tetap ditahan. Tidak ada baris lain yang dikorbankan; saklar mati, dry-run, dan target yang tidak diminta tidak pernah diprobe.
- **Alasan probe mati bawaan**: tes lama (`origin/main`) menegaskan "tiga hari kemudian tidak ada permintaan baru" untuk 401, dan tes lama tidak boleh diubah; kontrak menyebut "berhenti sampai diperbaiki". Probe aktif bawaan akan mematahkan keduanya. Karena itu risiko R1 dikurangi, tidak dihilangkan: **pemilik memutuskan** apakah `FMS_HOLD_PROBE_MINUTES` dinyalakan (disarankan `30` sebelum saklar menyala) dan apakah pemeriksaan harian halaman Outbox masuk SOP go-live (sudah ditulis di `docs/paket-fms/L1-L6-OUTBOX-FMS.md` bagian 7).
- **Dampak bila diubah**: menyalakan probe tidak butuh perubahan kode (satu variabel `.env`). Risiko yang tersisa tanpa probe: satu baris yang selalu 401/403 (mis. diblokir WAF) menahan seluruh target; jalan keluarnya Coba lagi atau Tutup pada baris penanda.
- **Catatan L-7c (22 Des 2026)**: sejak U-38 diputuskan YA, 404, 405, dan 3xx sementara (deploy FMS, halaman pemeliharaan, WAF) juga menahan target. Probe menjadi lebih penting, bukan kurang: lihat U-57.

## U-38. Cakupan penahanan: 404/405/3xx (URL salah) menahan target (DIPUTUSKAN: pemilik 22 Des 2026, YA)

- **Bertentangan atau belum diputuskan** (semula): temuan di luar permintaan. Probe membuktikan bahwa 404 (URL target salah) menghanguskan **seluruh batch** (sampai 25 baris) dalam **satu** eksekusi, lalu 25 lagi menit berikutnya, karena `isAuthProblem()` salah dan tidak ada pemutus untuk kegagalan non-auth; lebih buruk daripada 401 (satu baris per eksekusi). Terukur ulang di L-7c: 60 baris habis dalam 3 eksekusi (60 permintaan), 108 baris dalam 5 eksekusi (108 permintaan; angka lama "107 dari 108" sedikit meleset karena baris pertama pun hangus).
- **Keputusan pemilik (22 Des 2026): YA.** Jawaban FMS yang menandakan konfigurasi target salah (URL salah: HTTP 404, 405, dan 3xx; redirect tidak diikuti) diperlakukan sama dengan kredensial salah (L-7b): satu baris penanda menjadi `gagal`, **target ditahan**, baris lain tetap `menunggu`; sidik konfigurasi, lepas otomatis, Coba lagi/Tutup, dan probe sama.
- **Yang dipakai (L-7c)**: predikat baru `FmsSendResult::isTargetConfigProblem()`; `isAuthProblem()` dan `FmsClientTest` tidak berubah; pemicu penahanan = `isAuthProblem() || isTargetConfigProblem()`. Cakupan dan alasan: U-48; sebab tanpa migrasi: U-49; teks: U-51. Wajib selesai sebelum `FMS_SYNC_ENABLED=true`: **sudah dikerjakan di L-7c**; yang tersisa sebelum saklar menyala adalah U-57 dan 0-B (U-39).
- **Alasan**: menahan target tidak menghilangkan penjualan, sedangkan menghanguskan batch menghilangkannya dari antrean sampai dipulihkan satu per satu.
- **Dampak bila diubah**: mengembalikan 404/405/3xx ke perilaku lama berarti menghapus `isTargetConfigProblem()` dari pemicu di tiga titik `FmsOutboxSender` (`process()`, `record()` dua tempat); tes `FmsUrlHoldTest` dan kawan-kawannya milik L-7c ikut dihapus.

## U-39. Pemberitahuan aktif saat target ditahan (TERCAKUP SEBAGIAN oleh L-7c)

- **Catatan L-7c (22 Des 2026)**: **tercakup sebagian**. Email ringkasan `fms:notify-review` (bila `FMS_REVIEW_NOTIFY_EMAIL` terisi) kini ikut menyebut target yang ditahan, hanya nama target dan kode sebab, tanpa saluran atau kunci `.env` baru (U-53, U-54). **Yang tetap terbuka**: saluran pemberitahuan sendiri (pertanyaan 0-B), karena email hanya terkirim bila pemilik mengisi alamatnya; bila kosong, keterlihatan kembali ke yang di bawah.
- **Bertentangan atau belum diputuskan** (semula): penahanan hanya terlihat bila admin membuka halaman Outbox atau membaca `~/fms-outbox.log`; tidak ada email.
- **Pilihan bawaan**: tanpa email. `fms:notify-review` mati bila `FMS_REVIEW_NOTIFY_EMAIL` kosong (0-B belum dijawab) dan hanya menghitung `perlu_ditinjau`.
- **Alasan**: saluran pemberitahuan belum diputuskan (U-14).
- **Dampak bila diubah**: tambahkan hitungan "target ditahan" ke email ringkasan setelah 0-B dijawab. Risiko selama itu: penahanan tidak terlihat bila admin tidak membuka halaman, dan penjualan tertunda diam-diam. **Mitigasi sementara (tinjauan R1)**: pemeriksaan harian halaman Outbox di SOP go-live (`docs/paket-fms/L1-L6-OUTBOX-FMS.md` bagian 7), probe opsional (U-37), dan penanda basi yang kembali ke antrean otomatis (U-45).

## U-40. Semantik batas retensi: env di bawah 60 tidak berlaku; `--force` hanya bersama `--days`

- **Bertentangan atau belum diputuskan**: pemilik meminta "`FMS_RETENTION_DAYS`/`--days` di bawah 60 ditolak tanpa `--force`". Env tidak punya `--force`, dan cron harian tidak boleh gagal start karena salah ketik.
- **Pilihan bawaan**: `FMS_RETENTION_DAYS` 1 sampai 59 **tidak berlaku** (dipakai 90) dengan peringatan di keluaran setiap eksekusi dan satu log (nilai di atas 3650 juga tidak berlaku: U-47); `--days` di bawah 60 tanpa `--force`: galat kode 1 tanpa kueri; `--dry-run` boleh melapor; `--force` hanya bersama `--days` (tanpa `--days`: galat).
- **Alasan**: peringatan tanpa data pribadi lebih aman daripada cron yang gagal diam-diam; salah ketik terlihat di `~/fms-prune.log`.
- **Dampak bila diubah**: alternatif menolak start (tidak aman untuk cron harian) atau lantai berbeda (satu konstanta `FmsConfig::RETENTION_FLOOR_DAYS`).

## U-41. Akibat akuntansi Tutup dari `gagal`

- **Bertentangan atau belum diputuskan**: menutup baris `gagal` berarti penjualan yang sungguh terjadi selesai **tanpa kwitansi** di FMS; itu keputusan finance (sudah diambil pemilik pada 22 Des 2026, U-4).
- **Pilihan bawaan**: final; catatan wajib dan tercatat di riwayat; payload dibersihkan 90 hari sejak `ditutup_at`; halaman rincian menjelaskan akibatnya sebelum admin menekan. Baris `gagal` yang tidak pernah ditutup tetap tidak disentuh retensi.
- **Alasan**: keputusan pemilik; tidak ada batas umur otomatis untuk baris `gagal` lama.
- **Dampak bila diubah**: batas umur otomatis untuk baris `gagal` lama (mis. ditutup otomatis sesudah N hari) tidak dikerjakan.

## U-42. `flock -n` hanya pada baris cron baru; `fms:send-outbox` tidak diberi awalan

- **Bertentangan atau belum diputuskan**: pemilik meminta `flock -n` pada baris cron **BARU** (prune dan notify). L-7b semula juga memasangnya di baris `fms:send-outbox` yang sudah ada di `origin/main` (alasan: pengirim paling berisiko menumpuk saat FMS lambat, 25 baris x 12 detik lebih dari 60 detik). Tinjauan (RT-KEP-4, R-03) menilainya melampaui permintaan: jalur `flock` di cPanel belum terverifikasi (jalur salah = cron PENGIRIM berhenti diam-diam, `flock` keluar 127 ke `~/fms-outbox.log`), dan kunci yang dipegang proses **macet** tidak kedaluwarsa, sedangkan klaim baris `locked_until` kedaluwarsa sendiri.
- **Pilihan bawaan (dikoreksi)**: `flock -n "$HOME/.<nama>.lock"` hanya pada `fms:outbox-prune` dan `fms:notify-review`; baris `fms:send-outbox` **kembali persis seperti di `origin/main`**. Dokumen cron kini menjelaskan bahwa proses yang macet tidak melepas kunci (eksekusi berikutnya dilewati tanpa suara), tandanya, dan pemulihannya tanpa SSH. **Belum diverifikasi di cPanel** (jalur `flock`, dan `$HOME` di antarmuka cron): pasang sesudah `command -v flock`; tanpa `flock` pakai baris tanpa awalan.
- **Alasan**: mengikuti permintaan pemilik; tumpang tindih pada pengirim sudah aman (klaim baris), dan dua penanda yang muncul dari eksekusi tumpang tindih kini dilepas satu klik (U-46).
- **Dampak bila diubah**: bila pemilik menginginkan `flock` juga di pengirim, tambahkan awalan yang sama dengan berkas kunci `$HOME/.fms-send-outbox.lock` sesudah `flock` terverifikasi; tidak ada perubahan kode. Bila FMS lambat dan eksekusi menumpuk, pertimbangkan itu atau `--limit` lebih kecil.

## U-43. Dicatat, tidak dikerjakan

- **Bertentangan atau belum diputuskan**: lima hal yang diminta pemilik hanya dicatat: (1) `payload_sha256` tetap sesudah prune; (2) nama pembeli di catatan admin tidak disamarkan (U-2); (3) peringatan `fms:outbox-backfill --apply` saat saklar menyala; (4) `APP_TIMEZONE` produksi; (5) kunci `FMS_REVIEW_NOTIFY_EMAIL` (0-B belum dijawab).
- **Pilihan bawaan**: tidak ada perubahan kode atau kontrak (dokumen kontrak PR #51 tidak disentuh).
- **Alasan**: diminta hanya dicatat.
- **Dampak bila diubah**: keputusan terpisah per butir.

## U-44. Perlindungan L7-1 butuh migrasi L-7b sebelum saklar menyala

- **Bertentangan atau belum diputuskan**: urutan deploy cPanel (kode dulu, migrasi menyusul) tidak boleh membuat checkout atau pelunasan gagal.
- **Pilihan bawaan**: tanpa kolom `sidik_kredensial` pengirim berperilaku persis seperti PR #50 (tidak pernah menyebut kolomnya); dokumen menegaskan: **`php artisan migrate` dulu, baru `FMS_SYNC_ENABLED=true`**. Dijaga tes (skema lama) dan dokumen cron.
- **Alasan**: mati = nol permintaan dan pembeli tidak terdampak; perlindungan baru aktif begitu kolomnya ada.
- **Dampak bila diubah**: tidak ada.

## U-45. Penanda basi dikembalikan ke antrean otomatis oleh pengirim

- **Bertentangan atau belum diputuskan**: rancangan U-36 membiarkan penanda lama tetap `gagal` sesudah `.env` diperbaiki ("menunggu Coba lagi atau Tutup"). Tinjauan (RT-KEP-2, R6) membuktikan akibatnya: banner penahanan hilang begitu sidik berubah dan tidak ada email, jadi satu penjualan per insiden tertinggal `gagal` tanpa seorang pun tahu, padahal tujuan L7-1 adalah mengurangi pemulihan manual.
- **Pilihan bawaan**: tiap eksekusi pengirim (bukan dry-run, saklar menyala, target siap) mengembalikan baris `sale` `gagal` bersidik yang BERBEDA dari konfigurasi target sekarang ke `menunggu` (isi dan kunci Idempotency sama; sidik dikosongkan; catatan diganti satu kalimat). FMS belum pernah memproses baris itu (ditolak di tahap tanda tangan), jadi aman. Bila kredensial baru juga salah, baris yang SAMA ditolak lagi dan menjadi penanda bersidik baru. Dry-run hanya menghitung; saklar mati tidak mengubah apa pun. Satu log `fms.stale_markers_requeued` (target dan jumlah). Bukan tindakan admin, jadi tidak ada baris riwayat.
- **Alasan**: tidak ada penjualan yang diam-diam tertinggal; tidak menambah baris yang hangus.
- **Dampak bila diubah**: hapus pemanggilan `requeueStaleMarkers` di `FmsOutboxSender::run()` untuk kembali ke perilaku U-36 (penanda basi menunggu Coba lagi atau Tutup). Tes L-7b milik berkas baru yang mengunci perilaku lama disesuaikan.

## U-46. Beberapa penanda aktif: Coba lagi melepas semuanya; Tutup hanya satu

- **Bertentangan atau belum diputuskan**: dua eksekusi yang tumpang tindih (cron tanpa `flock` pada pengirim, atau perintah manual saat cron jalan) dapat sama-sama ditolak FMS sebelum penahanan terbaca, sehingga ada dua baris penanda aktif (tinjauan RT-KEP-3, R3, X03). Satu klik Coba lagi tidak melepas penahanan (penanda kedua masih menahan) sementara pesan hasilnya mengaku baris "dikembalikan ke antrean".
- **Pilihan bawaan**: **Coba lagi** pada penanda aktif mengembalikan SEMUA penanda aktif target dan sidik yang sama dalam satu transaksi (satu catatan admin, satu baris riwayat per baris yang berubah); **Tutup** hanya menutup baris itu, dan pesan hasilnya menyebut bila target masih ditahan oleh penanda lain. Penanda **tertua** menjadi acuan banner dan tautan; banner dan rincian menyebut jumlah penanda aktif. Pesan Coba lagi pada baris biasa di target yang ditahan menyebut bahwa baris itu tidak dikirim sampai penahanan lepas (tinjauan R-02), dan rincian baris biasa menampilkan kotak penjelasannya.
- **Alasan**: satu klik harus melepas penahanan; menutup sebuah baris adalah keputusan finance atas penjualan itu saja, jadi tidak boleh mengembalikan baris lain diam-diam.
- **Dampak bila diubah**: tanpa pelepasan bersama, admin menindak tiap penanda satu per satu (satu catatan masing-masing).

## U-47. Batas atas retensi 3650 hari dan pemotongan umur di pembersih

- **Bertentangan atau belum diputuskan**: permintaan pemilik hanya menolak umur di bawah 60 hari. Tinjauan (R4) membuktikan bahwa `FMS_RETENTION_DAYS` yang meluap (`9223372036854775807`, `1e19`) membuat batas umur melompat ke masa depan dan membersihkan SEMUA baris terkirim atau ditutup, termasuk yang baru terkirim; pembersihan tidak dapat dibatalkan.
- **Pilihan bawaan**: `FMS_RETENTION_DAYS` di atas **3650 hari** (sekitar 10 tahun) tidak berlaku (dipakai 90) dengan peringatan di keluaran setiap eksekusi dan satu log (nilainya tidak dicetak); `FmsOutboxPruner::run()` memotong umur di atas 36.500 hari sebelum menghitung batas (sabuk pengaman kedua). `--days` tetap paling banyak lima digit (99999 hari jatuh di tahun 1753, aman).
- **Alasan**: kegagalan yang tidak dapat dibatalkan pantas dijaga di kedua sisi.
- **Dampak bila diubah**: satu konstanta `FmsConfig::RETENTION_CEILING_DAYS` (dan `FmsOutboxPruner::MAX_DAYS`).

## U-48. Cakupan predikat `isTargetConfigProblem()` (L-7c)

- **Bertentangan atau belum diputuskan**: permintaan pemilik menyebut "404, 405, dan 3xx" tanpa merinci batas kode 3xx dan perlakuan 404 yang membawa kode galat JSON dari FMS.
- **Pilihan bawaan**: HTTP **404, 405, dan 300 sampai 399**, hanya untuk jenis `FAILED` (yang sudah menjadi klasifikasi `FmsClient`). **Bukan** 400, 410, 421, 451, dan 4xx lain. 404 yang membawa kode galat JSON FMS tetap dihitung. `isAuthProblem()`, `FmsClient`, dan `FmsClientTest` tidak diubah.
- **Alasan**: persis permintaan pemilik; menahan target tidak menghilangkan penjualan, sedangkan menghanguskan batch menghilangkannya dari antrean.
- **Dampak bila diubah**: pengecualian 404 ber-kode (bila FMS kelak memakai 404 tingkat baris untuk satu produk) berarti satu cabang tambahan di predikat. **Risiko yang diterima**: 404 tingkat baris dari FMS sungguhan menahan SEMUA baris target, bukan satu; kontrak tidak mendefinisikan 404, jadi diasumsikan tidak ada.

## U-49. Sebab penahanan diturunkan dari `last_http_status` baris penanda, tanpa migrasi (L-7c)

- **Bertentangan atau belum diputuskan**: instruksi meminta catatan baris penanda membedakan sebab (kredensial atau URL); apakah itu butuh kolom baru.
- **Pilihan bawaan**: `FmsTargetHold::causeFor(status)`: 404, 405, dan 300 sampai 399 = `url`; selain itu (401, 403, kosong) = `kredensial`. Penanda L-7b yang sudah ada (semuanya lahir dari 401/403) dibaca `kredensial` tanpa backfill. Tanpa migrasi.
- **Alasan**: status HTTP ditulis bersamaan dengan sidik pada percobaan yang sama dan tidak berubah selama baris masih penanda; tidak ada informasi yang hilang tanpa kolom baru.
- **Dampak bila diubah**: kolom aditif nullable `sebab_tahan` menuntut migrasi, latihan migrasi (`L7C-LATIHAN-MIGRASI.md`), dan cabang skema sebagian.

## U-50. Penanda kredensial dan URL pada satu target (L-7c)

- **Bertentangan atau belum diputuskan**: dua eksekusi yang tumpang tindih dapat mendapat jawaban berbeda (401 dan 404), atau probe mengganti jawaban pada baris penanda yang sama, sehingga satu target punya penanda dengan sebab berbeda.
- **Pilihan bawaan**: sebab penanda **tertua** yang tampil ditambah satu kalimat tetap bahwa ada penanda dengan sebab lain. **Coba lagi** melepas semua penanda aktif bersidik sama (U-46); **Tutup** hanya satu, lalu sebab penanda yang tersisa yang tampil. Lepas otomatis serentak karena sidiknya sama. Probe yang dijawab berbeda mengganti sebab pada baris yang sama.
- **Alasan**: satu klik harus melepas penahanan; menutup adalah keputusan finance atas satu penjualan.
- **Dampak bila diubah**: tampilan dan pelepasan per sebab lebih rumit tanpa manfaat nyata.

## U-51. Teks sebab tetap buatan LMS; kode reason dari URL yang salah tidak disimpan atau ditampilkan (L-7c)

- **Bertentangan atau belum diputuskan**: instruksi meminta teks tetap buatan kita, bukan teks dari FMS. Jawaban dari URL yang salah paling mungkin bukan dari FMS (proksi, halaman lain), dan kode galat yang lolos penyaringan token (`[A-Za-z0-9_.:-]`) dapat berbentuk host.
- **Pilihan bawaan**: sebab URL menampilkan status HTTP dan kalimat tetap saja (halaman, perintah, email); `last_reason` baris **tidak disimpan** (NULL) dan tidak dicatat di log (`fms.target_held` memuat `cause` dan `reason` null). Teks sebab kredensial L-7b yang ditampilkan (banner, status target, baris `DITAHAN`, `dihentikan`, pesan tindakan) tidak berubah satu byte (tes lama mengunci kalimatnya) dan tetap menyimpan kode reason FMS yang sah (`AUTH_FAILED`, `FORBIDDEN`). **Tinjauan (F2, R-3, F4)**: token yang mengandung titik (berbentuk host, mis. dari server lain di balik URL yang salah yang menjawab 401/403 dengan JSON) **tidak disimpan** untuk sebab kredensial juga (`FmsTargetHold::safeReason()`: `last_reason` NULL, banner dan baris `DITAHAN` hanya `HTTP 403`, log `fms.send_not_accepted` dan `fms.target_held` tanpa kode itu), dan catatan penolakan lama berkode berbentuk host tidak disalin ke riwayat permanen (`FmsTargetHold::withoutHostLikeCode()`). Kode FMS sah tidak mengandung titik, jadi perilaku L-7b untuk `AUTH_FAILED` tidak berubah. Penolakan selain 401/403/404/405/3xx (mis. 400 dengan kode ber-titik) tetap seperti L-7b. **Satu-satunya tambahan**: catatan baris penanda sebab kredensial kini menyebut `; kredensial ditolak` (mis. `FMS menolak permintaan (HTTP 401, AUTH_FAILED; kredensial ditolak). ...`) supaya dapat dibedakan dari catatan sebab URL, sesuai instruksi bahwa catatan penanda membedakan sebabnya; catatan gagal biasa (400, 413, ...) dan catatan skema lama tidak berubah.
- **Alasan**: tidak ada teks pihak luar di halaman, log, atau email; tidak ada host yang menyelinap lewat kode galat. Rancangan awal membiarkan token tersaring tersimpan di kolom; ditutup karena kode berbentuk host lolos penyaringan.
- **Dampak bila diubah**: menyimpan atau menampilkan reason pada sebab URL memberi petunjuk debug tambahan tetapi membuka teks pihak luar.

## U-52. Skema lama (migrasi L-7b belum dijalankan): 404/405/3xx ikut menghentikan sisa baris eksekusi itu (L-7c)

- **Bertentangan atau belum diputuskan**: tanpa kolom `sidik_kredensial` tidak ada penanda. Apakah 404/405/3xx tetap menghanguskan seluruh batch seperti sebelum L-7b, atau berhenti seperti 401.
- **Pilihan bawaan**: pemicu gabungan tetap menghentikan sisa baris target pada eksekusi itu: satu baris hangus per eksekusi (bukan satu batch), tanpa penanda, tanpa menyebut kolom.
- **Alasan**: hanya mengubah kasus 404/405/3xx pada skema lama, tidak ada tes lama yang bertentangan (tes skema lama memakai 401), dan lebih melindungi uang. Tetap dikunci: **jalankan `php artisan migrate` sebelum `FMS_SYNC_ENABLED=true`** (U-44).
- **Dampak bila diubah**: cabang tambahan agar skema lama persis seperti sebelumnya (satu batch hangus per eksekusi).

## U-53. Email ringkasan boleh terkirim hanya karena target ditahan (L-7c)

- **Bertentangan atau belum diputuskan**: sebelum L-7c `fms:notify-review` berhenti bila tidak ada baris `perlu_ditinjau` baru, padahal penahanan karena URL salah tidak menghasilkan satu pun baris `perlu_ditinjau`. Kapan penahanan dianggap "baru" dan bagaimana mencegah email tiap jam.
- **Pilihan bawaan**: pemicu = baris `perlu_ditinjau` baru ATAU penanda aktif yang belum diumumkan; hanya bila `FMS_SYNC_ENABLED` menyala **dan** kolom L-7b ada (saklar mati = nol kueri penahanan; email lama untuk `perlu_ditinjau` tidak berubah). Tanda "sudah diumumkan" = `finance_notified_at` pada baris penanda sendiri (kolom yang sudah ada). Pengirim mengosongkannya hanya saat penanda **baru** terbentuk (sidik berbeda dari yang dibawa baris) atau sebabnya berganti pada baris yang sama; **bukan** pada ulangan probe, jadi tidak ada email tiap interval probe untuk keadaan yang sama. Coba lagi sudah mengosongkannya. Satu email per kejadian penahanan, **tanpa pengingat berulang**. Kesiapan target dinilai dari sidik konfigurasi (kredensial lengkap), tanpa memanggil `FmsClient`. Tanpa saluran atau kunci `.env` baru; tetap mati bila `FMS_REVIEW_NOTIFY_EMAIL` kosong.
- **Alasan**: tanpa kolom atau tabel baru; riwayat, banner, dan probe tetap menjadi pengaman keterlihatan. Jeda anti-banjir dibagi dengan ringkasan lama (`MAX(finance_notified_at)`).
- **Dampak bila diubah**: pengingat harian atau kolom khusus butuh migrasi. **Risiko yang diterima**: konfigurasi diubah lalu dikembalikan persis (sidik sama lagi) tidak dianggap penahanan baru; email yang tidak terbaca tidak diulang. **Terukur di tinjauan (R-4)**: "sebab berganti" dibandingkan dengan sebab yang diturunkan dari status HTTP percobaan SEBELUMNYA pada baris itu, dan status 5xx/timeout dari probe dibaca "kredensial"; jadi jawaban probe yang berganti-ganti antara 404, 401, 403, 302, dan 405 mengumumkan penahanan lagi pada tiap ganti sebab (simulasi 5 hari dengan probe 5 menit: 55 email, tidak pernah lebih dari satu per `FMS_REVIEW_NOTIFY_INTERVAL`), sedangkan sebab yang stabil menghasilkan satu email. Dibiarkan: jawaban yang berganti-ganti berarti ada yang berubah di sisi FMS atau proksi, dan batas satu email per jeda tetap berlaku.

## U-54. Isi email penahanan: hanya nama target dan kode sebab (L-7c)

- **Bertentangan atau belum diputuskan**: instruksi: "hanya nama target dan kode sebab, tanpa data pembeli". Apakah jumlah baris menunggu dan status HTTP boleh ikut.
- **Pilihan bawaan**: bagian "Target ditahan" memuat nama target, kode sebab (`KREDENSIAL_DITOLAK` atau `URL_TARGET_SALAH`), dan label tetap buatan LMS; tanpa status HTTP, jumlah baris, URL, host, Key ID, sidik, atau data pembeli. Daftar memuat SEMUA target yang sedang ditahan (ringkasan keadaan), walau pemicunya hanya satu penanda baru. Subjek tanpa penahanan persis seperti sebelumnya (`Outbox FMS: N baris perlu ditinjau`); hanya penahanan: `Outbox FMS: M target ditahan`; keduanya: gabungan.
- **Alasan**: sesuai instruksi; subjek lama dikunci tes.
- **Dampak bila diubah**: menambah jumlah baris atau status HTTP memberi konteks tanpa melanggar privasi, tetapi melampaui instruksi.
- **Batas yang diketahui (tinjauan F5)**: target dengan dua penanda berbeda sebab (dua eksekusi tumpang tindih yang mendapat 401 dan 404; U-50) memuat di email hanya kode sebab penanda **tertua**; halaman dan keluaran perintah menampilkan kalimat tambahan "ada penanda lain dengan sebab berbeda". Dibiarkan karena langka dan Coba lagi melepas semuanya; mengirim semua kode menuntut `FmsNotifyReport::holds` menjadi daftar (tes yang mengunci bentuk `target => kode` ikut berubah).

## U-55. Peringatan Tutup dari `gagal` memakai `attempts > 1` (L-7c)

- **Bertentangan atau belum diputuskan**: catatan audit #55 meminta peringatan "periksa Admin FMS dulu, kwitansi mungkin sudah terbit" bila `attempts > 1` dan percobaan sebelumnya timeout/5xx. Status HTTP, kode, dan galat percobaan sebelumnya **tertimpa** tiap percobaan (terbukti: timeout lalu 404 meninggalkan `last_error = HTTP 404`), jadi "percobaan sebelumnya timeout/5xx" tidak dapat diturunkan tanpa kolom baru.
- **Pilihan bawaan**: peringatan (blok `data-close-warning` dan konfirmasi peramban pada tombol Tutup) bila baris penjualan `gagal` dan `attempts > 1`; himpunan yang sedikit lebih luas (ikut Coba lagi, probe, dan 409/429). Layanan **tidak** menuntut konfirmasi (pemanggil layanan lama dan tes lama tidak dibatasi). Tanpa kolom baru; teks memuat hanya jumlah percobaan dan kunci Idempotency.
- **Alasan**: kelebihan peringatan tidak berbahaya, kekurangan berbahaya; baris yang gagal di percobaan pertama (`attempts` 1) tidak pernah diproses FMS.
- **Dampak bila diubah**: kolom aditif (mis. `tak_pasti_at`) untuk presisi timeout/5xx butuh migrasi; parameter wajib `acknowledge` di layanan mengubah pemanggil.
- **Catatan tinjauan (F4, simulasi F2)**: baris penanda sebab URL yang hanya diprobe berulang dengan 404 (probe 30 menit; `attempts` 3 sesudah dua probe) juga memicu peringatan, padahal permintaannya tidak pernah sampai ke aplikasi FMS. Peringatan **tidak** disembunyikan untuk penanda sebab URL: percobaan pertama baris itu bisa saja timeout (kwitansi mungkin sudah terbit) dan hanya percobaan terakhir yang menghasilkan 404, dan status percobaan sebelumnya tidak tersimpan. Kelebihan peringatan tidak berbahaya; menyembunyikannya salah bisa berbahaya. Presisi menunggu kolom aditif di atas.

## U-56. Jejak pelepasan otomatis di `fms_tindakan_admin` (L-7c)

- **Bertentangan atau belum diputuskan**: catatan audit #55: pelepasan otomatis `gagal` -> `menunggu` hanya tercatat di log dan catatan penolakan lama tertimpa. Siapa pelakunya dan kapan jejak ditulis.
- **Pilihan bawaan**: aksi `lepas_otomatis` dengan `user_id` NULL (sistem), **di luar** `FmsTindakanAdmin::AKSI`; tabel dan kolom yang sudah ada, tanpa migrasi. Ditulis hanya untuk perpindahan nyata dari `gagal` (penanda basi kembali ke antrean, baris penanda yang diprobe sesudah penahanan berakhir, penanda saudara yang ikut dikembalikan), di dalam transaksi pendek yang sama dengan UPDATE bersyarat (idempoten: pengirim yang kalah balapan tidak menulis). Probe yang ditolak lagi tidak meninggalkan jejak. Catatan penolakan sebelumnya disimpan di riwayat dan di `alasan_catatan` baris yang kembali (tanpa kalimat penahanan, dibersihkan dan dipotong). Penulisan jejak ditangkap galatnya (hanya kelas galat di log `fms.system_trail_failed`): kegagalan jejak tidak menghalangi pengembalian baris. Halaman rincian menampilkan "Sistem (otomatis)".
- **Alasan**: memasukkan aksi sistem ke `AKSI` akan menyalakan tombol admin (`actionsFor`) dan mengubah banyak tes; jejak per probe menghasilkan puluhan baris per hari per penanda (probe 30 menit) tanpa informasi baru.
- **Dampak bila diubah**: jejak per probe, atau menambah aksi ke `AKSI` dengan penjaga di transisi. **Dua tes lama diubah karena ini** (daftar di `docs/paket-fms/L7C-TAHAN-TARGET-URL-SALAH.md`).

## U-57. Probe penahanan dan keterlihatan sebelum `FMS_SYNC_ENABLED=true` (L-7c)

- **Bertentangan atau belum diputuskan**: sejak U-38, 404, 3xx, dan 403 sementara (deploy FMS, WAF, halaman pemeliharaan) menahan target sampai Coba lagi atau probe. Apakah probe dinyalakan.
- **Pilihan bawaan**: **rekomendasi kepada pemilik (keputusan pemilik)**: nyalakan `FMS_HOLD_PROBE_MINUTES=30` bersama email ringkasan (`FMS_REVIEW_NOTIFY_EMAIL` terisi dan cron `fms:notify-review` terpasang) dan pemeriksaan harian halaman Outbox. **Bawaan kode tetap 0 (mati)**: tes lama dan kontrak mengunci "berhenti sampai diperbaiki". Gerbang sebelum `FMS_SYNC_ENABLED=true` bergeser dari U-38 (selesai) ke butir ini, U-39 (saluran 0-B), dan urutan `php artisan migrate` (U-44).
- **Alasan**: probe membuat pemulihan otomatis tanpa mengorbankan baris lain: satu permintaan ke baris penanda tiap N menit, ditolak lagi = tetap ditahan.
- **Dampak bila diubah**: tanpa probe tetap aman (tidak ada baris hangus), tetapi butuh satu klik admin tiap kali.

## U-58. Konfigurasi salah lain yang tetap menghanguskan batch: 200 tanpa kwitansi, 400, 410, 415, 421 (L-7c, tinjauan)

- **Bertentangan atau belum diputuskan**: tujuan U-38 adalah konfigurasi target yang salah tidak boleh menghanguskan batch. U-48 membatasi pemicu pada 404, 405, dan 3xx (permintaan pemilik), dan kriteria L-7c mengunci bahwa 400/422 tidak berubah. Tinjauan membuktikan masih ada jawaban akibat URL atau host yang salah yang menghanguskan batch per eksekusi tanpa penahanan: (1) **200/201 tanpa nomor kwitansi** (mis. URL menunjuk halaman lain yang menjawab 200 HTML, "Parked domain"): jenis `UNCONFIRMED`, 25 baris per eksekusi menjadi `perlu_ditinjau` (`FMS_NO_RECEIPT`) dalam satu eksekusi, tanpa penahanan, dan catatannya menyebut "penjualan kemungkinan sudah tercatat di FMS" (menyesatkan bagi finance); (2) **400** (termasuk 400 `IDEMPOTENCY_KEY_*`, yang di kontrak digolongkan konfigurasi), **410**, **415**, dan **421** (host salah di hosting bersama): 40 baris menunggu menjadi 40 baris `gagal` dalam dua eksekusi. Pada pembandingan `main` dan cabang ini hasilnya identik: bukan regresi L-7c, hanya sisa pola yang sama.
- **Pilihan bawaan**: **tidak diubah di L-7c** (di luar lingkup: kriteria selesai mengunci 400/422 tidak berubah, dan U-48 sengaja membatasi cakupan). Tidak ada penahanan baru untuk jenis ini.
- **Alasan**: perubahan ini menyentuh klasifikasi `FmsClient` atau pemutus per eksekusi dan butuh keputusan pemilik: apakah 200 tanpa kwitansi dan 400/410/415/421 termasuk "URL salah", dan berapa baris boleh terbakar sebelum berhenti.
- **Dampak bila diubah**: dua pilihan kecil. (a) Pemutus beruntun per target: begitu ada jawaban `UNCONFIRMED` (atau jenis `FAILED` non-penahanan) pertama, hentikan sisa baris target itu pada eksekusi yang sama, seperti pemutus gangguan beruntun yang sudah ada (paling kecil, tanpa penanda baru). (b) Jadikan `UNCONFIRMED` dan 421 pemicu penahanan (`isTargetConfigProblem()` diperluas; tes `FmsTargetConfigProblemTest` dan `FmsUrlHoldTest` ikut diperluas). **Disarankan diputuskan sebelum `FMS_SYNC_ENABLED=true`**; selama belum, mode bayangan ke staging dulu (L1-L6 bagian 7) dan pemeriksaan harian halaman Outbox menjadi pengaman.

## U-59. Batas waktu job CI `tests` dinaikkan dari 10 ke 20 menit (L-7c, tinjauan)

- **Bertentangan atau belum diputuskan**: `.github/workflows/tests.yml` menetapkan `timeout-minutes: 10` untuk job "Tes (PHP 8.2/8.3)" (tanpa `--parallel`). Pada kode `main` yang sama (3.940 tes) job sudah 9m28s (PHP 8.2) dan 9m48s (PHP 8.3); langkah "Jalankan tes" 5m46s sampai 9m06s. Selisih sisa terhadap batas hanya 12 sampai 32 detik, sedangkan L-7c menambah sekitar 260 tes (di mesin kosong MySQL 8: 35 detik; di mesin berbeban tinggi sampai sekitar 150 detik, sebagian besar dari tes yang memulihkan skema dengan `migrate:fresh`). Tanpa perubahan, PR yang hanya menambah tes bisa dibatalkan oleh batas waktu, bukan oleh tes.
- **Pilihan bawaan**: `timeout-minutes: 20` untuk job `tests` saja (satu baris, dengan komentar); job `build-check` tetap 10. Empat tes DDL milik L-7c (tiga dari tes asal, satu dari tindak lanjut) tetap memakai `migrate:fresh` seperti `FmsL7PartialSchemaTest` dan kawan-kawannya (pola repo; pemulihan sebagian membiarkan data yang ter-commit oleh DDL bocor ke tes lain).
- **Alasan**: batas waktu hanya pagar terhadap run menggantung; menaikkannya tidak melemahkan tes apa pun dan tidak menambah biaya bila tes cepat.
- **Dampak bila diubah**: mengembalikan ke 10 menit berisiko membatalkan run yang sehat; `--parallel` butuh dependensi baru (paratest) dan di luar lingkup. **Belum diverifikasi**: durasi CI sungguhan (CI GitHub belum dijalankan untuk cabang ini; durasi nyata dilihat pada run PR).

---

## Pertanyaan terbuka dari kontrak yang tidak dijawab L-7

1. **0-B**: saluran dan penerima pemberitahuan finance (U-14).
2. **K§8 butir 7**: konfirmasi developer FMS atas kunci `:r<n>` dan jawaban 200/409 (U-20).
3. Kebijakan retensi data **staging** sesudah mode bayangan (U-13).
4. Cara menjalankan perintah manual sekali jalan di cPanel tanpa SSH (backfill; dokumen cron menyebut terminal cPanel atau cron sementara yang segera dihapus, tanpa memutuskan).
