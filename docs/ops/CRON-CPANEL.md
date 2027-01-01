# Cron di cPanel: worker antrean email dan pengingat harian

Dokumen operasional untuk **pemilik** dan developer. Tidak memuat kredensial. Ganti `<APP>` dengan folder aplikasi
LMS di server (lihat Catatan Deploy LMS 10 Des 2026 yang dipegang pemilik, bagian 1; dokumen itu belum ada di `main`). Perintah di bawah dijalankan lewat
cPanel → Terminal (tidak ada SSH), memakai PHP 8.2 akun: `/usr/local/bin/ea-php82`.

## 1. Apa yang berjalan di produksi (per 12 Des 2026)

| Komponen | Keadaan |
|---|---|
| Antrean | `QUEUE_CONNECTION=database` (tabel `jobs`, `failed_jobs`). |
| Worker email | **Satu entri crontab** (bagian 2), dipasang pemilik 12 Des 2026 malam. |
| `schedule:run` untuk LMS | **Belum dipasang, sengaja.** Satu-satunya `schedule:run` di crontab akun milik **aplikasi lain** (`lsp.trilogikaedutama.id`), bukan LMS. Artinya `notifications:send-reminders` belum pernah berjalan di produksi. |
| Rekonsiliasi Midtrans per jam (L-17) | **Belum dipasang, sengaja**: dipasang ops saat rilis L-17 (bagian 14). Entri crontab tersendiri, **bukan** `schedule:run`. |

Akar masalah yang ditutup dokumen ini: dulu tidak ada worker, sehingga 1.612 job menumpuk sejak 7 Mei 2026 **tanpa tanda apa pun**.
Sekarang kegagalan seperti itu terlihat lewat `queue:summary` dan banner "Antrean email macet" di panel admin (bagian 4).

## 2. Isi crontab produksi (apa adanya)

```cron
* * * * * /usr/local/bin/ea-php82 <APP>/artisan queue:work --stop-when-empty --max-jobs=1 --max-time=50 --tries=3 >> ~/queue-cron.log 2>&1
```

Arti opsi: setiap menit cron menjalankan worker yang mengambil **paling banyak 1 job** (`--max-jobs=1`), berhenti bila antrean
kosong (`--stop-when-empty`), paling lama 50 detik (`--max-time=50`), dan mencoba ulang job yang gagal sampai 3 kali (`--tries=3`).
Keluaran ditambahkan ke `~/queue-cron.log`.

### Antrean `sales` (Paket E / E8): ubah crontab saat form In-House dinyalakan

Email permintaan In-House ke tim sales memakai antrean sendiri, `sales`, supaya form publik tidak bisa menunda email transaksi pembeli
(invoice, pendaftaran, sertifikat, atur kata sandi) di antrean `default` yang hanya diproses 1 job per menit. **Sebelum
`PROGRAM_INHOUSE_FORM=true`, ganti baris crontab menjadi:**

```cron
* * * * * /usr/local/bin/ea-php82 <APP>/artisan queue:work --queue=default,sales --stop-when-empty --max-jobs=1 --max-time=50 --tries=3 >> ~/queue-cron.log 2>&1
```

`--queue=default,sales` memproses `default` lebih dulu dan `sales` hanya bila `default` kosong, jadi banjir permintaan form tidak pernah
mendahului email pembeli. **Tetap satu baris crontab** (jangan menambah worker kedua). Bila lupa mengubahnya, email sales menumpuk di
`sales` tanpa terkirim: banner "Antrean email macet" di panel admin (dan `php artisan queue:summary`) menyala setelah 30 menit karena
kesehatan antrean menghitung semua antrean. Permintaannya sendiri tetap tersimpan di Admin → Permintaan In-House.

**Jangan menambah `queue:work` ke `routes/console.php` atau scheduler.** Worker sudah dijalankan crontab ini; menambah jadwal kedua
membuat dua worker berebut antrean yang sama. **Jangan** pula memasang entri `queue:work` kedua tanpa mengganti yang ini.

### Laju sebenarnya: bukan 60 email per jam

`--max-jobs=1` memproses **1 job per menit = 60 job per jam**. Satu notifikasi menjadi **satu job per kanal**
(`SendQueuedNotifications` dibuat per kanal oleh Laravel):

| Notifikasi | Kanal | Job | Email |
|---|---|---|---|
| Invoice, pendaftaran peserta, sertifikat, nilai tugas, pengingat belajar/tugas, tugas baru (instruktur) | mail + database | 2 | 1 |
| Pendaftaran untuk instruktur, pembayaran masuk untuk admin | database saja | 1 | 0 |
| Atur ulang kata sandi dari API web utama (hanya bila `API_RESET_MAIL_MODE=queue`) | mail saja | 1 | 1 |

Jadi laju email paling tinggi **±30 per jam** (bukan 60), dan notifikasi dalam-aplikasi (tanpa email) juga memakai jatah satu menit.
Hitungan ini terbukti dari payload nyata di tes `QueueSummaryCommandTest`.

## 3. Mengapa banner bisa muncul walau worker sehat

Banner "Antrean email macet" muncul bila **job tertua menunggu > 30 menit** atau **`failed_jobs` > 10**. "Menunggu" dihitung dari
`available_at` (kapan job boleh diproses), bukan `created_at`: job yang sengaja ditunda ke masa depan atau menunggu percobaan ulang
bukan macet. Karena worker hanya mengambil 1 job per menit, **lonjakan lebih dari ±30 job yang semuanya langsung siap** (mis. banyak
pembayaran sekaligus) menimbulkan banner sementara. Itu antrean yang lambat, bukan mati: periksa `queue:summary` dan
`~/queue-cron.log`; bila jumlah job turun tiap menit, worker hidup. Banner hilang sendiri (cache 60 detik) setelah antrean terkejar.

**Pengingat harian tidak boleh menjadi penyebab lonjakan itu.** Antrean database adalah **FIFO satu antrean (`default`)**: job diambil menurut
urutan masuk. Bila 50 pengingat (= 100 job) dimasukkan sekaligus, email transaksi yang masuk sesudahnya (**invoice, pendaftaran, sertifikat, nilai tugas,
atur ulang kata sandi lewat antrean**) harus menunggu sampai seluruh pengingat habis. Simulasi developer (data sintetis, 500 enrollment, worker 1 job/menit, tanpa jeda):
invoice terlambat ±97 menit dan banner menyala ±72 menit **setiap hari**, sampai admin terbiasa mengabaikan banner (kegagalan diam yang justru hendak dicegah).
Email atur ulang kata sandi (hanya bila `API_RESET_MAIL_MODE=queue`) lebih parah: `QueuedResetPassword::shouldSend` membuang email yang baru diproses setelah token kedaluwarsa (60 menit,
`auth.passwords.users.expire`) **tanpa `failed_jobs` dan tanpa log**.

Pengamannya: `notifications:send-reminders` memberi **jeda antar pengingat** (`REMINDER_SPACING_SECONDS`, bawaan **150 detik**; kedua kanal satu pengingat
memakai slot waktu yang sama). Job pengingat menjadi "tertunda" (bukan "menunggu"), sehingga tidak memicu banner, dan email transaksi yang masuk
sesudahnya diambil paling lambat setelah pengingat pertama (±2 menit). Bahan pertimbangan:

| Jeda | Hasil pada worker 1 job/menit (simulasi developer, data sintetis; belum pernah dicoba di produksi) |
|---|---|
| 0 atau 60 detik | Tetap ±97 menit: 60 detik sama dengan laju worker, jadi tidak ada ruang untuk job lain. **Jangan** menurunkan di bawah ±120 detik. |
| 150 detik (bawaan) | Email transaksi tertunda ±2 menit, banner 0 menit. 50 pengingat tersebar ±123 menit. |

Bila laju worker dinaikkan (`--max-jobs`, bagian 6), jeda boleh diperkecil seimbang; `--dry-run` mencetak sebaran waktunya.

## 4. Memantau

| Yang diperiksa | Perintah / tempat | Catatan |
|---|---|---|
| Ringkasan antrean | `/usr/local/bin/ea-php82 <APP>/artisan queue:summary` | Baca-saja. Job per kelas (kolom Mail = jumlah email), umur job tertua, job yang pernah dicoba (`attempts > 0`), `failed_jobs`. Kode keluar 1 bila macet. Tidak mencetak payload atau identitas. |
| Banner | Panel admin (hanya akun **admin**) | Dihitung dari angka yang sama dengan `queue:summary`, di-cache 60 detik. |
| Log worker | `tail -n 50 ~/queue-cron.log` | Dua baris per job: `RUNNING`, lalu `DONE` atau `FAIL`. Kosong berarti tidak ada job (bukan kerusakan). |
| Job gagal | `/usr/local/bin/ea-php82 <APP>/artisan queue:failed` | Menampilkan ID, kelas, dan waktu. Kolom `exception` di tabel `failed_jobs` bisa memuat potongan pesan server SMTP (kadang alamat penerima): jangan menempelnya ke chat/tiket. |
| Kegagalan invoice | `grep "Notifikasi transaksi gagal terkirim" <APP>/storage/logs/laravel*.log` | Satu baris `error` per job yang gagal permanen, berisi `transaction_code`, kelas notifikasi, dan kelas galat (tanpa email). Status transaksi tidak berubah. |
| Email ditolak (bounce) | cPanel → Email → **Track Delivery** | Satu-satunya tempat melihat apakah server tujuan menolak email. |

Catatan: Laravel sendiri juga mencatat galat worker (termasuk pesan SMTP) di `laravel.log`. Perlakukan log itu sebagai data pribadi.

## 5. Menangani `failed_jobs`

1. Lihat dulu: `queue:failed` dan `queue:summary`. Cari penyebab bersama (SMTP salah, `APP_URL` salah, kuota kirim terlewati).
2. Setelah penyebab diperbaiki: ulang satu job `queue:retry <ID>` atau semuanya `queue:retry all`.
3. Job yang memang tidak berguna lagi (mis. peserta atau sertifikat sudah terhapus, `ModelNotFoundException`): `queue:forget <ID>`.
4. **`queue:flush` (hapus semua) hanya atas izin pemilik.** Catat dulu jumlah dan kelasnya dari `queue:summary`.
5. Jangan menghapus baris `jobs` lewat phpMyAdmin tanpa mengekspor tabelnya dulu (cara itu dipakai pada 12 Des 2026 dan konfirmasi ekspornya tidak tercatat).

## 6. Menaikkan laju

Ubah `--max-jobs=1` di crontab menjadi `--max-jobs=N` (N job per menit, dalam batas `--max-time=50`).

| `--max-jobs` | Job per jam (maks) | Email per jam (maks, kanal mail+database) |
|---|---|---|
| 1 (sekarang) | 60 | ±30 |
| 3 | 180 | ±90 |
| 5 | 300 | ±150 |

**Batas kirim email per jam dari hosting belum diketahui. Tanyakan ke penyedia hosting sebelum menaikkan**, lalu kecilkan sedikit di bawah batas itu.
SMTP yang menolak karena melewati kuota akan memunculkan `failed_jobs` (dan akhirnya banner). `MAIL_TIMEOUT` (bawaan 10 detik)
membatasi lamanya satu job menggantung.

## 7. Pengingat harian (`notifications:send-reminders`)

Perintah ini **belum pernah berjalan di produksi**. Pada hari pertama ia menyasar semua peserta yang memenuhi syarat sekaligus,
maka ada pengaman sebelum `schedule:run` dipasang:

| Pengaman | Perilaku |
|---|---|
| `--dry-run` | Hanya menghitung. **Tidak mengirim dan tidak mengubah data aplikasi** (tidak ada baris `notifications`, `jobs`, `failed_jobs`, dan tidak menulis log). Mencetak jumlah penerima per jenis, 5 contoh **ID** peserta (tanpa nama/email), perkiraan job, dan sebaran waktu. **Catatan jujur tentang tabel `cache`** (bila `CACHE_STORE=database`, nilai produksi): dry-run sendiri tidak mengisi cache, tetapi (1) setiap perintah artisan, termasuk `queue:work`, `queue:summary`, dan `artisan list`, mengisi cache pengaturan jam kirim lewat `routes/console.php` saat boot, dan (2) cache database menghapus entri yang sudah kedaluwarsa begitu entri itu dibaca. Keduanya hanya perawatan tabel `cache`, bukan data peserta. |
| `--limit=N` | Batas **total** pengingat per eksekusi, belajar dan tugas akhir digabung. Bawaan dari `REMINDER_MAX_PER_RUN` di `.env` (awal **50**). Sisanya terkirim pada eksekusi berikutnya. Nilai 0, negatif, kosong, atau bukan angka **ditolak** dengan kode keluar 1 (0 bukan "tanpa batas") dan **dicatat di `laravel.log`** beserta nilai aslinya (crontab membuang keluaran). |
| Jeda antar pengingat | `REMINDER_SPACING_SECONDS` (bawaan 150 detik): pengingat ke-*i* baru boleh diproses *i* × jeda detik setelah eksekusi. Mencegah pengingat menahan email transaksi (bagian 3). 0 = tanpa jeda; nilai bukan angka memakai bawaan (bukan 0) dan dicatat. |
| Idempoten | Peserta yang sudah diingatkan dalam `reminder_frequency_days` (bawaan 7, minimal 1) untuk kursus yang sama tidak diantrekan lagi, termasuk bila perintah dijalankan dua kali sebelum worker sempat memproses antrean. |
| Tidak menumpuk | **Selama masih ada job pengingat di antrean database, eksekusi nyata DILEWATI** (dicatat `warning` di `laravel.log`, kode keluar 0) dan dilanjutkan otomatis setelah antrean itu habis. Ini menjaga dua hal tanpa bergantung pada cache: (a) `cache:clear`/`optimize:clear` (langkah baku deploy) saat pengingat belum diproses worker **tidak** mengantrekan peserta yang sama dua kali; (b) bila worker mati, pengingat tidak menumpuk 100 job per hari dan tidak diulang pada hari ke-8. `--dry-run` menampilkan peringatan `DILEWATI` bila keadaan itu berlaku. |
| Galat | Pengingat yang gagal diantrekan: kode keluar **1**, dicatat di log (ID saja), dihitung sebagai "sisa", dan penandanya dilepas supaya dicoba lagi. Setelah **5 kegagalan beruntun** perintah berhenti (antrean atau email bermasalah, bukan satu peserta). Bila tabel `jobs` tidak terbaca, tidak ada yang dikirim dan kode keluar 1. |

**Urutan.** Jenis belajar dan tugas dipilih **selang-seling** agar salah satu tidak menghabiskan seluruh batas. Dalam tiap jenis: peserta yang belum
pernah diingatkan lebih dulu, lalu yang pengingat terakhirnya paling lama, lalu ID enrollment terkecil. Dengan begitu, bila penerima
lebih banyak daripada `limit × frequency_days`, peserta di belakang tidak terus-menerus terlewat.

**Kriteria penerima** (satu pengingat per pasangan peserta-kursus; pengaturan dari tabel `notification_settings`):

| Jenis | Syarat |
|---|---|
| Pengingat belajar (`notif_learning_reminder` = 1) | Enrollment berstatus `active` (bukan `completed`/`cancelled`); belum menamatkan semua lesson; tidak ada kemajuan belajar selama ≥ `reminder_inactive_days` hari (bawaan 3; tanpa kemajuan sama sekali dihitung sejak enrollment dibuat); belum diingatkan dalam `reminder_frequency_days` hari. |
| Pengingat tugas akhir (`notif_assignment_reminder` = 1) | Enrollment `active` di kursus yang `submission_enabled`; tenggat (global atau relatif sejak enrollment) belum lewat; belum mengumpulkan tugas, atau tugasnya berstatus `revision`; belum diingatkan dalam `reminder_frequency_days` hari. **Tidak ada syarat tidak-aktif**: peserta yang baru mendaftar pun termasuk. |
| Keduanya | Harus `reminder_enabled` = 1. Peserta tanpa enrollment memenuhi syarat tidak pernah dikirimi. |

**Hal yang perlu diputuskan pemilik sebelum memasang `schedule:run`** (perilaku asli dipertahankan; angka `--dry-run` hari pertama **sudah mencakup** kelompok ini, terbukti pada data sintetis):

1. **Peserta yang baru mendaftar** ikut diingatkan tugas akhir (tidak ada syarat tidak-aktif): peserta yang mendaftar 1 jam lalu di kursus bertugas langsung memenuhi syarat, dan bila kursus tidak punya tenggat ia diingatkan tiap `reminder_frequency_days` hari tanpa batas.
2. **Kursus berstatus `draft`** tetap memicu pengingat bagi enrollment aktifnya (status kursus tidak diperiksa).
3. **Kursus tanpa lesson** tetap memicu pengingat belajar "Lanjutkan Belajar" (0 lesson tidak dianggap selesai).

Usul bila pemilik setuju (perubahan kode kecil, belum dikerjakan): hanya kursus `published`, abaikan kursus tanpa lesson, dan pakai `reminder_inactive_days` juga untuk pengingat tugas akhir.

Catatan: halaman Pengaturan Notifikasi di panel admin **dinonaktifkan** di repo (rute dikomentari), jadi nilai-nilai di atas hanya bisa diubah
lewat database/tinker, dan `NotificationSetting` menyimpannya di cache 1 jam.
Mematikan pengingat dengan cepat: hapus entri cron `schedule:run` LMS (langkah 4 di bawah), atau
`/usr/local/bin/ea-php82 <APP>/artisan tinker --execute="App\Models\NotificationSetting::setValue('reminder_enabled', 0);"` (setValue juga membersihkan cache pengaturannya).

### Mengetahui jumlah penerima hari pertama

Tidak ada angka produksi di sandbox developer, jadi angkanya **hanya bisa dilihat pemilik**:

```bash
/usr/local/bin/ea-php82 <APP>/artisan notifications:send-reminders --dry-run
```

Contoh bentuk keluaran (angka hanya ilustrasi):

```
[DRY-RUN] Hanya menghitung: tidak ada yang dikirim dan tidak ada data aplikasi yang diubah (notifications, jobs, failed_jobs, log).
Batas per eksekusi (--limit): 50
Pengingat belajar     : memenuhi syarat 120 (90 peserta unik), dikirim pada eksekusi ini 25
  contoh ID peserta  : 3, 7, 9, 12, 15
Pengingat tugas akhir : memenuhi syarat 40 (38 peserta unik), dikirim pada eksekusi ini 25
  contoh ID peserta  : 3, 8, 9, 20, 31
Total memenuhi syarat 160, dikirim pada eksekusi ini 50, sisa 110 (hari-hari berikutnya).
Perkiraan job antrean         : 100 (2 per pengingat: kanal mail + database)
Jeda antar pengingat         : 150 detik; 50 pengingat dibagi selama ±123 menit (email transaksi tidak antre di belakangnya)
```

Baca: "memenuhi syarat" = jumlah pengingat menurut kriteria di atas (satu peserta di dua kursus = dua pengingat, maka ada hitungan "peserta unik"), "dikirim pada eksekusi ini" = bagian yang lolos batas.
Waktu menguras ≈ jumlah job ÷ `--max-jobs` menit (100 job pada `--max-jobs=1` ≈ 100 menit). Karena ada jeda antar pengingat, pengingat terakhir baru boleh diproses ±123 menit setelah eksekusi dan banner tidak menyala (bagian 3). Gelombang berikutnya baru diantrekan setelah gelombang ini habis (pengaman "Tidak menumpuk"): bila `limit` × jeda melebihi ±24 jam, eksekusi harian akan sebagian dilewati; turunkan `REMINDER_MAX_PER_RUN`.

### Memasang `schedule:run` LMS (urutan; keputusan ada pada pemilik)

1. `queue:summary`: antrean sehat dan `failed_jobs` rendah.
2. `notifications:send-reminders --dry-run`: angka wajar? Bila terlalu banyak, turunkan `REMINDER_MAX_PER_RUN` (atau pasang dengan `--limit` kecil dulu).
3. Pastikan `APP_URL` benar (bagian 8) dan `APP_TIMEZONE` sesuai. Jam kirim (`reminder_send_time`, bawaan `08:00`) dibaca dalam zona waktu aplikasi; `.env.example` memakai `UTC`, sehingga 08:00 UTC = 15:00 WIB.
4. Tambahkan **satu** entri crontab (selain worker di bagian 2):
   ```cron
   * * * * * /usr/local/bin/ea-php82 <APP>/artisan schedule:run >> /dev/null 2>&1
   ```
   Scheduler LMS menjadwalkan `notifications:send-reminders` (harian pada `reminder_send_time`) dan `program:flyers` (pukul 03:30; salinan WebP flyer halaman program, idempoten). Entri `program:flyers` **tidak diandalkan** dan bukan alasan memasang scheduler: perintahnya dijalankan manual, lihat `docs/paket-e/E20-FLYER-HALAMAN-PROGRAM.md`. Memasang `schedule:run` berarti kedua entri itu ikut berjalan; `php artisan schedule:list` menampilkan keduanya. Ia **tidak** menjalankan `queue:work`.
5. Hari pertama: pantau `queue:summary`, `~/queue-cron.log`, dan Track Delivery. Perubahan `.env` ikuti SOP aman (salin `.env`, validasi sintaks, baru timpa; lihat Catatan Deploy LMS 10 Des 2026 bagian 5).
6. **`optimize:clear` (langkah baku deploy) juga memanggil `cache:clear`** (terlihat di keluarannya: baris `cache ... DONE`). Penanda "sudah diantrekan" memang disimpan di cache, tetapi selama job pengingat masih menunggu di antrean eksekusi nyata dilewati (pengaman "Tidak menumpuk"), jadi pengosongan cache di sela tidak lagi menggandakan pengingat. Pengingat yang sudah diproses worker tercatat di tabel `notifications`.

## 8. Peringatan: `APP_URL`

Tautan di email yang dikirim worker (tombol "Lihat kursus", invoice, atur ulang kata sandi, dst.) dibuat dari `config('app.url')`, **bukan** dari
alamat yang dibuka pengunjung (worker berjalan di CLI, tanpa request). Di produksi `APP_URL` **harus** `https://lms.trilogikaedutama.id`.
Bila salah (mis. `http://localhost`), semua tautan di email salah dan **tidak ada galat** yang muncul. Setelah mengubah `.env`, kosongkan cache konfigurasi
bila ada (`artisan config:clear`), dan ubah lewat SOP aman `.env` (bagian 7, langkah 5).

## 9. Rotasi `~/queue-cron.log`

Worker menambahkan satu atau beberapa baris per job ke `~/queue-cron.log` dengan `>>`, sehingga berkas terus tumbuh (kuota disk cPanel).
Tanpa akses root, pakai cron akun. Pangkas ke 1.000 baris terakhir setiap Minggu dini hari; `>>` memakai mode tambah, jadi memangkas di tempat tidak merusak worker yang sedang menulis (paling banyak beberapa baris log pada detik itu hilang):

```cron
0 3 * * 0 tail -n 1000 "$HOME/queue-cron.log" > "$HOME/queue-cron.log.tmp" && cat "$HOME/queue-cron.log.tmp" > "$HOME/queue-cron.log" && rm -f "$HOME/queue-cron.log.tmp"
```

Cara manual (mengosongkan): `: > ~/queue-cron.log`. Jangan merotasi dengan `mv`: worker yang sedang berjalan akan terus menulis ke berkas lama yang sudah dilepas. Bila hosting menyediakan `logrotate` pengguna, pakai `copytruncate`.
`laravel.log` dirotasi oleh Laravel hanya bila `LOG_STACK=daily`; nilai di `.env.example` saat ini `single` (tidak dirotasi), dan pemilik yang mengubah `.env` produksi.

## 10. Email permintaan invoice ke tim finance (`finance:send-pending`)

Pembeli yang mencentang "Dibayar oleh perusahaan" (E7) membuat LMS mengirim **satu** email permintaan invoice ke alamat `FINANCE_EMAIL` setelah transaksinya lunas.
Email itu lewat antrean yang sama (bagian 1-3), tanpa cron tambahan. LMS tidak menerbitkan invoice; tim finance yang menerbitkan.

Email terkirim otomatis pada tiga saat: transaksi lunas, admin menekan **Tandai selesai ditinjau** pada transaksi bertanda tinjauan, dan `finance:send-pending`.
Yang **tidak** terkirim otomatis dan perlu `finance:send-pending` (jalankan manual; tidak dijadwalkan):

- `FINANCE_EMAIL` baru diisi sesudah transaksinya lunas (sebelum itu transaksi tidak ditandai, jadi masih layak kirim);
- job email gagal permanen (percobaan `--tries` habis): penandanya dilepas otomatis, jadi transaksinya muncul lagi di sini.

```
/usr/local/bin/ea-php82 <APP>/artisan finance:send-pending --dry-run   # hanya daftar kode transaksi, tidak mengirim
/usr/local/bin/ea-php82 <APP>/artisan finance:send-pending             # kirim (maks. 50 per eksekusi; --limit=N)
```

Hanya transaksi yang layak yang diproses: invoice diminta, lunas, nominal di atas Rp 0, tidak bertanda tinjauan, belum pernah terkirim. Aman dijalankan berulang (penanda atomik, satu email per transaksi).
Tanpa `FINANCE_EMAIL` yang sah perintah ini berhenti dengan galat, dan bagian "Dibayar oleh perusahaan" tidak ditampilkan di checkout.
Status "Email invoice terkirim ke finance" di ekspor CSV berarti email sudah diantrekan dan belum gagal; kegagalan permanen mengembalikannya ke "Diminta, email belum terkirim".

## 11. Pengingat masa akses 30 hari (`enrollments:remind-expiring`)

Kursus yang `courses.access_duration_days`-nya terisi (365 = 12 bulan) memberi peserta `enrollments.expires_at`; peserta baru dari web utama juga berbatas (730 hari) bila `WEB_ENROLL_ACCESS_DAYS` diisi (L-8). Perintah ini mengantrekan satu email + satu notifikasi
"Masa akses kelas Anda segera berakhir" untuk peserta yang aksesnya berakhir dalam 30 hari ke depan. **Belum dijadwalkan di kode**: `schedule:run` LMS belum dipasang di produksi,
jadi jalankan manual (bagian 7 menjelaskan syarat memasang scheduler). Pola sama dengan `notifications:send-reminders`.

```
/usr/local/bin/ea-php82 <APP>/artisan enrollments:remind-expiring --dry-run   # hanya hitung; tidak mengirim, tidak menulis apa pun
/usr/local/bin/ea-php82 <APP>/artisan enrollments:remind-expiring              # kirim (batas REMINDER_MAX_PER_RUN, jeda REMINDER_SPACING_SECONDS)
```

- Idempoten per enrollment per masa akses (`enrollments.expiry_reminded_for`): perintah boleh dijalankan berulang; perpanjangan mengubah `expires_at`, jadi masa akses berikutnya diingatkan lagi.
- Yang tidak diingatkan: akses tanpa batas (`expires_at` kosong, termasuk semua enrollment lama dan peserta dari web utama selama `WEB_ENROLL_ACCESS_DAYS` kosong), yang sudah habis, dan yang dibatalkan. Peserta web BARU yang berbatas (`WEB_ENROLL_ACCESS_DAYS=730`) IKUT diingatkan 30 hari sebelum habis; isinya (tanggal habis, tombol ke checkout LMS) sudah dicek benar untuk mereka (L-9, `docs/paket-e/L9-PERPANJANGAN-PESERTA-WEB-DAN-TEKS-AKSES.md`). Untuk kursus yang tidak dapat diperpanjang di LMS (draf, gratis, atau tanpa lama akses) email tetap terkirim tetapi berisi teks dan tautan WhatsApp admin, bukan tombol checkout.
- **Baris cron yang disarankan (belum dipasang).** Perintah ini tidak ada di `routes/console.php`, jadi `schedule:run` pun tidak menjalankannya: tanpa tindakan pemilik tidak ada pengingat yang pernah terkirim. Jalankan `--dry-run` dulu; tanpa `flock` karena perintah punya pengaman sendiri (dilewati bila job pengingat sebelumnya masih di antrean, dan klaim atomik per enrollment):

  ```
  41 3 * * * /usr/local/bin/ea-php82 <APP>/artisan enrollments:remind-expiring >> ~/remind-expiring.log 2>&1
  ```

  Pasang paling lambat Nov 2027 (pembeli LMS sejak Jan 2027 mulai habis sekitar Des 2027; perkiraan dari aturan, bukan data produksi) dan pasti sebelum 20 Nov 2028 (peserta web yang mendaftar Des 2026). Tidak ada pengingat "akses sudah habis" (`docs/paket-e/USULAN-KEPUTUSAN-L9.md`, L9-U6).
- Bila masih ada job pengingat akses di antrean, eksekusi nyata dilewati (antrean tidak menumpuk). Opsi: `--limit=N`, `--days=N` (bawaan = `RENEWAL_WINDOW_DAYS`, 30).
- Hari pertama setelah `access_duration_days` diisi (atau `WEB_ENROLL_ACCESS_DAYS` diisi), hanya pembeli atau peserta web BARU yang punya `expires_at`; pengingat pertama baru ada 11 bulan kemudian (pembeli LMS 365 hari) atau 23 bulan kemudian (peserta web 730 hari). Tidak ada lonjakan email saat deploy.

## 12. Ringkasan larangan

- Jangan menambah `queue:work` ke scheduler atau memasang worker kedua.
- Jangan memasang `schedule:run` LMS sebelum `--dry-run` dibaca dan keputusan pemilik di bagian 7 (peserta baru, kursus draft, kursus tanpa lesson) diambil.
- Jangan mengubah `REMINDER_SPACING_SECONDS` menjadi 0 atau di bawah ±120 detik pada worker 1 job/menit: email transaksi dan atur ulang kata sandi akan antre di belakang pengingat (bagian 3).
- `optimize:clear` dan `cache:clear` aman bagi pengingat selama pengaman "Tidak menumpuk" aktif (bagian 7), tetapi tetap hindari bila tidak perlu.
- Jangan `queue:flush` tanpa izin pemilik; ekspor `jobs` sebelum menghapus baris apa pun.
- Jangan menempelkan `.env`, kunci, isi `failed_jobs.exception`, atau alamat peserta ke chat/tiket/commit.
- Jangan memasang cron `fms:send-outbox` (bagian 13) sebelum `FMS_SYNC_ENABLED` dan kredensial target diputuskan pemilik; jangan memasukkannya ke `schedule:run` atau `routes/console.php`, dan jangan menempelkan Key ID, rahasia, atau isi payload FMS ke chat/tiket/commit.
- Jangan menyalakan `FMS_SYNC_ENABLED=true` sebelum `php artisan migrate` menjalankan migrasi L-7b (kolom `sidik_kredensial`): tanpa kolom itu kredensial yang salah menghanguskan satu baris per menit (bagian 13).
- Rekonsiliasi Midtrans (bagian 14): entri crontab tersendiri, **bukan** `schedule:run` dan **bukan** `routes/console.php`; jangan memasangnya sebelum kodenya terpasang dan `--ringkas` dicoba tanpa `--execute`; jangan menambah `queue:work` untuknya; jangan menempelkan isi `~/lms-reconcile.log` yang memuat kode transaksi ke chat/tiket/commit tanpa perlu.
- Cron L-7 (bagian 13a sampai 13c): `fms:outbox-prune` dan `fms:notify-review` juga entri crontab tersendiri, **bukan** `schedule:run` dan **bukan** `routes/console.php` (itu sebabnya bagian 7 tidak berubah). Jangan memasang `fms:notify-review` sebelum pemilik mengisi `FMS_REVIEW_NOTIFY_EMAIL` (kosong = mati); jangan menjalankan `fms:outbox-backfill --apply` sebelum membaca laporannya dan sebelum pengiriman dinyalakan (bagian 13c); jangan menempelkan keluaran atau isi payload outbox ke chat/tiket/commit.
- Cron L-8 email (bagian 13d): `fms:send-receipt-email` juga entri crontab tersendiri, **bukan** `schedule:run` dan **bukan** `routes/console.php`, dan sengaja **tanpa** `flock` (kunci yang dipegang proses macet memadamkan semua eksekusi berikutnya tanpa suara; klaim baris dan kunci cache 55 detik yang kedaluwarsa sendiri sudah mencegah tumpang tindih). Urutan mengaktifkan: `php artisan migrate`, pasang cron ini, baru nyalakan `FMS_RECEIPT_EMAIL_ENABLED=true` (sakelar menyala tanpa cron = pembeli yang layak tanpa email apa pun, dan tidak ada alarm otomatis: periksa tiap hari kerja, bagian 13d). Mailer wajib `smtp` atau `sendmail` (mailer `log` menulis PDF dan alamat pembeli ke `laravel.log`); jangan menempelkan alamat pembeli atau isi PDF kwitansi ke chat/tiket/commit.

## 13. Pengirim outbox FMS (`fms:send-outbox`)

Integrasi penjualan LMS ke FMS (tugas L-1 s.d. L-6; ringkasannya di `docs/paket-fms/L1-L6-OUTBOX-FMS.md`) mencatat penjualan lunas ke tabel `fms_outbox` dan mengirimnya lewat perintah ini. Pengiriman **tidak** lewat antrean email (bagian 1-3) dan **tidak** lewat `schedule:run` (bagian 7): satu entri crontab tersendiri, supaya tidak berebut jatah 1 job per menit milik email dan tidak bergantung pada scheduler yang belum dipasang.

Entri crontab (**tambahkan sebagai baris baru; jangan mengubah baris worker di bagian 2**). Baris pengirim ini **tidak berubah** dari yang sudah ada sejak L-2:

```cron
* * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:send-outbox --limit=25 >> ~/fms-outbox.log 2>&1
```

**`flock -n` hanya untuk dua baris cron BARU L-7** (`fms:outbox-prune`, bagian 13a, dan `fms:notify-review`, bagian 13b), sesuai permintaan pemilik; baris pengirim di atas **sengaja tidak diberi awalan** (U-42). Tumpang tindih pada pengirim sudah aman (klaim baris `locked_until`), dan klaim itu **kedaluwarsa sendiri**, sedangkan kunci `flock` yang dipegang proses macet tidak (lihat di bawah). Bila pemilik kelak ingin `flock` juga di pengirim (FMS lambat: 25 baris x 12 detik lebih dari 60 detik), tambahkan awalan yang sama seperti pada dua baris lain **sesudah** `command -v flock` terverifikasi di cPanel, dengan berkas kunci sendiri (`$HOME/.fms-send-outbox.lock`).

**Tentang `flock` (belum diverifikasi di cPanel produksi, tidak ada akses).** Berkas kunci ada di `$HOME` (bukan `/tmp` bersama) dan **berbeda per entri** (kunci bersama membuat satu perintah menghalangi yang lain). Sebelum memasang, jalankan `command -v flock` di terminal cPanel dan ganti `/usr/bin/flock` bila jalurnya berbeda. Bila `flock` tidak ada, pasang baris yang sama **tanpa** awalan `/usr/bin/flock -n "..."`: aman, karena prune dan notify idempoten dan klaim baris tetap mencegah dobel. `-n` = tidak menunggu: `flock` keluar dengan kode 1 tanpa keluaran bila kunci dipegang eksekusi sebelumnya. Kunci dilepas sistem operasi saat proses selesai **atau mati**. **Proses yang MACET (masih hidup tetapi menggantung, mis. menunggu kunci database atau soket tanpa batas) tidak melepas kunci**: `flock -n` lalu melewati semua eksekusi berikutnya **tanpa suara** (tidak ada keluaran ke log). Tandanya: `~/fms-prune.log` atau `~/fms-notify.log` berhenti bertambah padahal semestinya ada baris, atau baris `perlu_ditinjau` baru tidak pernah dilaporkan lewat email. Pemulihan: di terminal cPanel cari proses yang menggantung (`ps -u "$USER" -o pid,etime,args | grep artisan`) dan hentikan dengan `kill <pid>` (kunci lepas seketika). Tanpa terminal: hapus awalan `flock` dari baris itu **sementara** (aman, lihat di atas), tunggu eksekusi berikutnya, lalu pasang kembali. Bila `timeout` tersedia (`command -v timeout`), awalan `timeout 300` di depan `artisan` membuat proses macet berakhir sendiri; itu **tidak** dipasang di baris contoh karena belum diverifikasi di cPanel.

| Hal | Perilaku |
|---|---|
| Bawaan aman | `FMS_SYNC_ENABLED=false` (bawaan): outbox terisi, **tidak ada permintaan keluar**; perintah hanya mencetak satu baris "mati" per eksekusi. Pasang cron ini hanya ketika saklar akan dinyalakan. |
| Syarat kirim | Saklar menyala **dan** target ada di `FMS_SYNC_SEND_TARGETS` (bawaan = `FMS_SYNC_TARGETS`) **dan** URL, Key ID, rahasia target terisi. Target yang kredensialnya belum lengkap dilaporkan di keluaran dan di halaman Outbox FMS, bukan galat. |
| Tumpang tindih | Aman: tiap baris diklaim dengan kunci baris (`locked_until`), jadi dua eksekusi tidak mengirim baris yang sama. Klaim dari proses yang mati atau macet lepas sendiri setelah batas waktu permintaan + 60 detik. Tidak ada `flock` pada baris pengirim (U-42). Bila dua eksekusi yang tumpang tindih sama-sama ditolak FMS, tiap eksekusi dapat menulis satu baris penanda; satu klik **Coba lagi** mengembalikan semuanya (bagian L1-L6 16). |
| Laju | `--limit=25` baris per eksekusi (bawaan `FMS_SEND_BATCH`). Menguras ribuan baris (backfill Januari) dengan `--limit` lebih besar bila perlu; batas waktu tiap permintaan `FMS_HTTP_TIMEOUT` (bawaan 12 detik). FMS yang mati menghentikan target itu setelah 3 gangguan beruntun, jadi eksekusi tidak menumpuk. |
| Kredensial ditolak FMS (L-7b) dan URL salah (L-7c) | 401 `AUTH_FAILED` (atau 401 tanpa kode) dan 403 **menahan target**: baris pertama yang ditolak menjadi `gagal` (baris penanda), sisanya tetap `menunggu`, dan tidak ada permintaan ke target itu sampai URL, Key ID, atau rahasia di `.env` berubah (otomatis; `config:clear` bila konfigurasi di-cache) atau admin memilih **Coba lagi** pada baris penanda di Admin → Outbox FMS. Bukan lagi satu baris hangus per menit. **Sesudah `.env` diperbaiki pengirim mengembalikan baris penanda yang basi ke antrean sendiri** (isi dan kunci Idempotency sama), jadi tidak ada penjualan yang tertinggal `gagal` diam-diam. Perbaikan di sisi FMS (tanpa perubahan `.env`): **Coba lagi** pada baris penanda, atau nyalakan **probe opsional** `FMS_HOLD_PROBE_MINUTES` (bawaan 0 = mati; 5 sampai 1440 menit): tiap sekian menit HANYA baris penanda dicoba ulang dengan satu permintaan, jadi 403 sesaat (mis. WAF) tidak menghentikan aliran selamanya. Keluaran: `Target staging DITAHAN: FMS menolak kredensial (HTTP 401 AUTH_FAILED), penolakan terakhir ...; N baris menunggu tidak dikirim.` (sekali tiap 15 menit, atau selalu dengan `-v` dan `--dry-run`, supaya `~/fms-outbox.log` tidak memuat 1.440 baris per hari). **Jalankan `php artisan migrate` (migrasi L-7b) sebelum menyalakan saklar**; tanpa kolomnya perilakunya seperti sebelum L-7b. 401 `TIMESTAMP_SKEW` dan `NONCE_REPLAYED` bukan kredensial salah dan tetap dicoba lagi. **URL salah (L-7c, U-38 = YA)**: FMS yang menjawab 404, 405, atau 3xx (redirect tidak diikuti) juga **menahan target**, dengan mekanisme yang sama: satu baris penanda `gagal`, sisa batch tidak dicoba, lepas otomatis saat URL, Key ID, atau rahasia di `.env` berubah, atau **Coba lagi/Tutup**, atau probe. Keluaran: `Target staging DITAHAN: URL target tidak ditemukan atau ditolak FMS (HTTP 404), penolakan terakhir ...; N baris menunggu tidak dikirim. Periksa URL target di .env: ...` (teks tetap buatan LMS: tanpa URL, host, atau kode galat dari FMS). **Karena 404, 3xx, dan 403 yang sementara (deploy FMS, halaman pemeliharaan, WAF) kini menahan target, disarankan menyalakan `FMS_HOLD_PROBE_MINUTES=30`** bersama email ringkasan (bagian 13b) dan pemeriksaan harian halaman Outbox FMS (docs/paket-fms/L1-L6-OUTBOX-FMS.md bagian 7, 16, dan 17; U-57). Tanpa migrasi L-7b, 404/405/3xx hanya menghentikan sisa baris eksekusi itu (satu baris hangus per eksekusi). |
| Keluaran | Hanya hitungan dan nama target; **tidak pernah** URL, Key ID, rahasia, sidik jari, id baris, isi payload, atau data pembeli. Eksekusi sehat tanpa pekerjaan tidak mencetak apa pun (`-v` untuk melihat ringkasannya). |
| Memeriksa tanpa mengirim | `/usr/local/bin/ea-php82 <APP>/artisan fms:send-outbox --dry-run` (tidak ada permintaan, tidak ada baris berubah). `--target=staging` membatasi ke satu target. |
| Pemantauan | Admin → **Outbox FMS**: hitungan per status dan target, "Percobaan kirim terakhir", status **Ditahan** dan banner merah per target yang ditahan (L-7b), dan peringatan bila ada baris menunggu yang lewat jadwal lebih dari 15 menit (tanda cron tidak berjalan; target yang ditahan tidak dihitung). `tail -n 50 ~/fms-outbox.log` untuk keluaran cron. |
| Rotasi log | `~/fms-outbox.log` tumbuh dengan `>>`; pangkas seperti bagian 9: `0 3 * * 0 tail -n 1000 "$HOME/fms-outbox.log" > "$HOME/fms-outbox.log.tmp" && cat "$HOME/fms-outbox.log.tmp" > "$HOME/fms-outbox.log" && rm -f "$HOME/fms-outbox.log.tmp"` |
| Mematikan cepat | Ubah `FMS_SYNC_ENABLED=false` di `.env` (SOP aman `.env`, bagian 7 langkah 5) lalu `config:clear` bila konfigurasi di-cache; atau hapus entri cron. Pelunasan dan checkout tidak terpengaruh dua-duanya. |

### 13a. Retensi data pembeli di outbox (`fms:outbox-prune`, L-7, keputusan pemilik K-U2)

Baris outbox yang sudah `terkirim` atau `ditutup` dan berumur **lebih dari 90 hari** (`FMS_RETENTION_DAYS`) kehilangan empat bidang pribadi di `payload_json`: nama pembeli, email pembeli, **nama perusahaan**, dan NPWP perusahaan (L-7b, keputusan pemilik 22 Des 2026; pembeli perorangan tanpa perusahaan: dua bidang). Identitas penjualan (id transaksi, `order_id`, nominal, kode produk, periode akses, nomor kwitansi) tetap. Baris `menunggu`, `gagal`, dan `perlu_ditinjau` tidak disentuh. Rincian: `docs/paket-fms/L1-L6-OUTBOX-FMS.md` bagian 13.

Entri crontab tersendiri, sekali sehari (**tambahkan sebagai baris baru; jangan mengubah baris worker di bagian 2**; `flock -n` dengan berkas kunci sendiri, lihat bagian 13 untuk catatan `flock` dan proses macet):

```cron
17 2 * * * /usr/bin/flock -n "$HOME/.fms-outbox-prune.lock" /usr/local/bin/ea-php82 <APP>/artisan fms:outbox-prune >> ~/fms-prune.log 2>&1
```

| Hal | Perilaku |
|---|---|
| Bukan `schedule:run` | Sama dengan bagian 13: `schedule:run` LMS **belum dipasang** di produksi (bagian 7) dan perintah ini **tidak** didaftarkan di `routes/console.php`. Tanpa entri cron di atas, retensi tidak berjalan. |
| Tidak bergantung pada saklar | Berjalan walau `FMS_SYNC_ENABLED=false`: retensi bukan pengiriman. Perintah ini **tidak pernah** memakai jaringan. |
| Batas per eksekusi | `--limit` (bawaan 1000 baris). Backlog pertama kali dikerjakan beberapa hari berturut-turut; tidak ada eksekusi yang berjalan lama. |
| Aman diulang | Idempoten: baris yang sudah dibersihkan (`pii_purged_at` terisi) dilewati. Tumpang tindih aman (kunci baris per baris). |
| Memeriksa tanpa menulis | `/usr/local/bin/ea-php82 <APP>/artisan fms:outbox-prune --dry-run` (hanya hitungan). `--days=N` menimpa `FMS_RETENTION_DAYS` sekali jalan (di bawah 60 hari: lihat "Batas aman" di bawah). |
| Keluaran | Hanya hitungan; tidak pernah id baris, payload, atau data pembeli. Eksekusi tanpa pekerjaan tidak mencetak apa pun (`-v` untuk ringkasan). Payload yang bukan JSON atau berbentuk tak terduga (bagian pembeli bukan objek) dilaporkan tiap eksekusi dan **tidak** ditandai dibersihkan: periksa manual. |
| Urutan | Pasang sesudah `php artisan migrate` (migrasi L-7). Sebelum migrasi perintah hanya mencetak satu baris petunjuk dan selesai sukses. |
| Batas aman 60 hari (L-7b, U-33) | Pembersihan tidak dapat dibatalkan dan finance membutuhkan datanya untuk rekonsiliasi (tutup buku Januari paling cepat 20 Feb 2027), jadi umur di bawah **60 hari** dibatasi. **`FMS_RETENTION_DAYS` 1 sampai 59 tidak berlaku**: dipakai bawaan 90 dan keluaran perintah memuat `PERINGATAN: FMS_RETENTION_DAYS=N di bawah batas aman 60 hari dan tidak berlaku; dipakai bawaan 90 hari.` **setiap** eksekusi (juga yang tanpa pekerjaan), plus satu log aplikasi; kode keluar tetap 0 (cron harian tidak gagal start karena salah ketik). **Batas atas 3650 hari (tinjauan R4)**: nilai yang lebih besar (termasuk yang meluap, mis. `9223372036854775807`) juga **tidak berlaku** (dipakai 90, peringatan `... di atas batas atas 3650 hari ...` tanpa mencetak nilainya), karena nilai yang meluap membuat batas umur melompat ke masa depan dan membersihkan SEMUA baris, termasuk yang baru terkirim. **`--days=N` di bawah 60 tanpa `--force`**: galat, kode keluar 1, tidak ada yang dibaca atau ditulis; `--dry-run` boleh melapor (dengan peringatan); `--days=N --force` berjalan sekali dengan peringatan (periksa dulu dengan `--dry-run`). `--force` tanpa `--days` galat. Biarkan 90. |
| Menjalankan sekali jalan dengan `--force` | Selalu laporan dulu, lalu yang nyata (contoh umur 30 hari; ganti `<APP>`):<br>`/usr/local/bin/ea-php82 <APP>/artisan fms:outbox-prune --days=30 --dry-run`<br>`/usr/local/bin/ea-php82 <APP>/artisan fms:outbox-prune --days=30 --force`<br>Cara menjalankan: terminal cPanel; bila tidak tersedia, entri cron sementara yang berjalan sekali lalu **segera dihapus** (lihat "Tanpa SSH" di bagian 13c; jangan dibiarkan terjadwal). Perintah ini tidak dapat dibatalkan. |
| Tidak dapat dibatalkan | Nama, email, nama perusahaan, dan NPWP yang dikosongkan tidak dapat dipulihkan dari LMS (itu tujuannya). Baris yang sudah dibersihkan final: tidak dapat lagi dilepas atau dikirim ulang dari halaman admin. |
| Rotasi log | `~/fms-prune.log` hanya berisi baris saat ada pekerjaan, **kecuali** bila `FMS_RETENTION_DAYS` bernilai 1 sampai 59 atau di atas 3650: peringatan dicetak tiap eksekusi (satu baris per hari). Pangkas seperti bagian 9: `0 3 * * 0 tail -n 1000 "$HOME/fms-prune.log" > "$HOME/fms-prune.log.tmp" && cat "$HOME/fms-prune.log.tmp" > "$HOME/fms-prune.log" && rm -f "$HOME/fms-prune.log.tmp"` |

### 13b. Email ringkasan "perlu ditinjau" ke finance (`fms:notify-review`, L-7)

Satu email berisi **hitungan** (per alasan dan per target, tanggal baris tertua, tautan ke Admin → Outbox FMS) bila ada baris outbox `perlu_ditinjau` yang baru. **(L-7c)** Email juga menyebut **target yang sedang ditahan** (kredensial ditolak atau URL salah): hanya nama target dan kode sebab (`KREDENSIAL_DITOLAK` atau `URL_TARGET_SALAH`), sekali per kejadian penahanan, dan boleh terkirim hanya karena penahanan. Tanpa nama, email, NPWP, kode transaksi, atau nominal. Rincian: `docs/paket-fms/L1-L6-OUTBOX-FMS.md` bagian 15 dan 17.

Entri crontab tersendiri, tiap jam (**baris baru; jangan mengubah baris worker di bagian 2**; `flock -n` dengan berkas kunci sendiri, lihat bagian 13 untuk catatan `flock`):

```cron
5 * * * * /usr/bin/flock -n "$HOME/.fms-notify-review.lock" /usr/local/bin/ea-php82 <APP>/artisan fms:notify-review >> ~/fms-notify.log 2>&1
```

| Hal | Perilaku |
|---|---|
| **Mati bila alamat kosong** | `FMS_REVIEW_NOTIFY_EMAIL` kosong atau bukan alamat email yang sah = tidak ada email dan tidak ada yang ditulis ke database; perintah hanya mencetak satu baris "mati". Saluran belum dikonfirmasi pemilik (pertanyaan 0-B), jadi **pasang cron ini hanya sesudah pemilik mengisi alamat**. Sengaja bukan `FINANCE_EMAIL` (kotak masuk permintaan invoice, bagian 10). |
| Bukan antrean email | Dikirim sinkron dari perintah (seperti email tautan masuk), **tidak** lewat worker 1 job per menit (bagian 1-3), jadi tidak berebut jatah email transaksi. Pelunasan dan observer tidak pernah mengirim email. |
| Bukan `schedule:run` | Sama dengan bagian 13: tidak didaftarkan di `routes/console.php`. |
| Tidak bergantung pada saklar | Berjalan walau `FMS_SYNC_ENABLED=false` (antrean internal terisi walau pengiriman mati). Tidak memakai jaringan ke FMS. **(L-7c, koreksi)** Kredensial target dibaca hanya untuk menghitung sidik konfigurasi (HMAC) saat saklar menyala, tanpa mencetak atau menyimpannya; **bagian penahanan hanya dihitung bila saklar menyala** (saklar mati = nol kueri penahanan, email `perlu_ditinjau` tetap seperti biasa). |
| Anti-banjir | Paling sering satu email per `FMS_REVIEW_NOTIFY_INTERVAL` menit (bawaan 60). Baris yang datang dalam jeda masuk email berikutnya. Maksimal 5000 baris per eksekusi. |
| Aman diulang | Tiap baris ditandai (`finance_notified_at`) saat diklaim, jadi satu baris masuk satu email; eksekusi tumpang tindih aman. Baris yang ditahan lagi atau dilepas lalu ditahan lagi diberi tahu lagi. **(L-7c)** Baris penanda penahanan ditandai dengan cara yang sama: satu kejadian penahanan diumumkan sekali (ulangan probe yang ditolak lagi tidak mengirim ulang; Coba lagi atau penanda baru dengan konfigurasi berbeda diumumkan lagi), **tanpa pengingat berulang** (U-53). |
| Gagal kirim | Perintah tidak gagal: penanda dilepas dan baris dicoba lagi jam berikutnya. Log aplikasi mencatat `fms.notify_failed` dengan kelas galat saja. Hanya bila email gagal **dan** penanda tidak dapat dilepas perintah berstatus gagal; periksa log aplikasi. |
| Memeriksa tanpa mengirim | `/usr/local/bin/ea-php82 <APP>/artisan fms:notify-review --dry-run` (hitungan saja; tidak mengirim, tidak menandai). |
| Urutan | Pasang sesudah `php artisan migrate` (migrasi L-7); sebelum itu perintah mencetak satu baris petunjuk. |
| Rotasi log | `~/fms-notify.log` tumbuh bila ada baris baru; pangkas seperti bagian 9: `0 3 * * 0 tail -n 1000 "$HOME/fms-notify.log" > "$HOME/fms-notify.log.tmp" && cat "$HOME/fms-notify.log.tmp" > "$HOME/fms-notify.log" && rm -f "$HOME/fms-notify.log.tmp"` |

### 13c. Backfill outbox (`fms:outbox-backfill`, L-7): sekali jalan, BUKAN cron

Untuk penjualan yang sudah lunas pada atau sesudah `FMS_SYNC_START_AT` tetapi belum punya baris outbox (mis. kode outbox terpasang terlambat, atau jeda antara deploy dan migrasi). **Jangan dijadwalkan.** Dijalankan manual, sekali, dengan urutan:

```
/usr/local/bin/ea-php82 <APP>/artisan fms:outbox-backfill                # bawaan: HANYA melaporkan (tidak menulis apa pun); baca hasilnya
/usr/local/bin/ea-php82 <APP>/artisan fms:outbox-backfill --apply        # menulis baris untuk transaksi yang belum punya
```

| Hal | Perilaku |
|---|---|
| Bawaan aman | Tanpa `--apply` perintah **hanya melaporkan** (`--dry-run` sinonimnya); `--apply` bersama `--dry-run` ditolak. `--from=YYYY-MM-DD` hanya dapat memajukan batas `FMS_SYNC_START_AT`. |
| Sebelum pengiriman dinyalakan | Jalankan **sebelum** `FMS_SYNC_ENABLED=true`: baris yang dibuat berstatus `menunggu` akan langsung dikirim begitu saklar menyala. Perintah mencetak peringatan bila saklar sudah menyala. |
| Idempoten | Dijalankan kedua kali tidak membuat baris baru. Transaksi yang sudah punya baris tidak diubah. |
| Periode akses | Bila enrollment belum berubah sejak pembelian, periode diturunkan dari `enrollments.expires_at` (baris `menunggu`). Selain itu dipakai tanggal bayar sampai tanggal bayar + 365 hari dengan catatan "perlu persetujuan finance", dan barisnya dibuat **`perlu_ditinjau`**: tidak dikirim sebelum admin menyetujuinya di halaman rincian. Bacalah hitungan "sumber periode" di laporan bersama finance sebelum `--apply`. |
| Tanpa jaringan | Tidak memakai jaringan dan tidak membaca kredensial FMS. Keluaran hanya hitungan (tanpa id transaksi atau data pembeli). |
| Kode keluar | `0` bila selesai (mode lapor maupun `--apply`); `1` bila ada galat database pada sebagian transaksi (jalankan lagi: idempoten), dan `1` bila `--apply` dijalankan **sebelum migrasi L-7** (tidak ada yang ditulis; jalankan `php artisan migrate` lebih dulu). Mode lapor sebelum migrasi tetap `0` dengan satu baris petunjuk. |
| Tanpa SSH | Produksi cPanel tanpa SSH: jalankan lewat terminal cPanel bila tersedia, atau entri cron sementara yang berjalan sekali lalu **segera dihapus** (jangan dibiarkan terjadwal). Cara mana yang dipakai belum diputuskan; LMS tidak mengubah crontab. Berlaku juga untuk perintah sekali jalan lain (mis. `fms:outbox-prune --days=N --force`, bagian 13a). |

### 13d. Email konfirmasi + kwitansi FMS (`fms:send-receipt-email`, L-8 email)

Pembeli yang membayar lunas menerima **satu** email "Pendaftaran terkonfirmasi" yang membawa akses kelas dan kwitansi resmi FMS sebagai PDF terlampir, sebagai pengganti dua email lama (Selamat Bergabung dan Bukti Pembayaran) untuk transaksi yang layak. Perintah ini yang mengirimnya: ia mengambil PDF dari FMS (`GET .../lms-sales/{id}/pdf`) untuk penjualan yang sudah `terkirim` di outbox, lalu mengirim email **sinkron** dengan PDF dari memori. Bila PDF belum didapat 15 menit sesudah lunas, email konfirmasi keluar **tanpa lampiran** dan kwitansi menyusul dalam email kedua. Rincian lengkap (kelayakan, mesin status, kode galat, urutan mengaktifkan, rollback, prasyarat sisi FMS): `docs/paket-fms/L8-EMAIL-KONFIRMASI-KWITANSI.md`.

Entri crontab tersendiri, tiap menit. Entri ditulis di dalam **sel tabel** di bawah (bukan sebagai blok `cron` seperti bagian 13 sampai 13b) supaya tiga tes dokumen lama yang menghitung persis tiga baris cron `fms:` tidak berubah (keputusan G-B12; perlu disetujui pemilik lewat PR); **tambahkan sebagai baris baru di crontab cPanel, jangan mengubah baris worker di bagian 2 maupun tiga baris `fms:` yang sudah ada**:

| Hal | Perilaku |
|---|---|
| Entri crontab | `* * * * * /usr/local/bin/ea-php82 <APP>/artisan fms:send-receipt-email --limit=10 >> ~/fms-kwitansi.log 2>&1` |
| **Tanpa `flock`** (disengaja) | Berbeda dari baris `fms:outbox-prune` (13a) dan `fms:notify-review` (13b), baris ini sengaja **tanpa** `flock`, seperti pengirim outbox (U-42). Tumpang tindih sudah aman oleh klaim baris (`locked_until`, sewa 180 detik), penanda kirim yang diisi sebelum email dikirim, dan kunci cache 55 detik yang kedaluwarsa sendiri. Kunci `flock` yang dipegang proses macet memadamkan **semua** eksekusi berikutnya tanpa suara, dan di sini artinya batas 15 menit email konfirmasi terlewati diam-diam; kunci cache tidak punya risiko itu. |
| Bukan `schedule:run` | Sama dengan bagian 13: `schedule:run` LMS belum dipasang di produksi (bagian 7) dan perintah ini **tidak** didaftarkan di `routes/console.php`. Tanpa entri cron di atas tidak ada email L-8 yang terkirim. |
| Bukan antrean email | Email dikirim **sinkron** dari perintah ini (`Mail::send`), tidak lewat tabel `jobs` dan worker 1 job per menit (bagian 1 sampai 3). Itu bukan hanya soal laju: PDF kwitansi **tidak pernah ditulis ke disk, database, tabel `jobs`, atau log**; ia hidup di memori selama satu pengiriman lalu dibuang. |
| Bawaan aman | `FMS_RECEIPT_EMAIL_ENABLED=false` (bawaan di semua tempat): tidak ada email baru, tidak ada permintaan ke FMS, dan baris yang kebetulan masih berjalan dikuras **sekali** ke dua email lama (tanpa jaringan). Selama sakelar mati perintah ini aman dipasang lebih dulu (tidak melakukan apa pun); **pasang cron SEBELUM menyalakan sakelar**: dengan sakelar menyala dan cron belum ada, pembeli yang layak tidak menerima email apa pun sampai cron berjalan (dua email lama dilewati, email baru belum dikirim). |
| Syarat jalan | Sakelar `FMS_RECEIPT_EMAIL_ENABLED=true`, `FMS_SYNC_ENABLED=true`, **mailer nyata** (`MAIL_MAILER=smtp` atau `sendmail`; bawaan `log` dan `array` ditolak dengan `MAILER_TIDAK_NYATA` karena `log` menulis PDF dan alamat pembeli ke `laravel.log`), kredensial target kwitansi lengkap, dan target kwitansi jelas: `produksi` bila `produksi` ada di `FMS_SYNC_SEND_TARGETS`; `staging` hanya di server staging LMS (`FMS_SYNC_TARGETS=staging` dan `FMS_SYNC_SEND_TARGETS=staging`); **mode bayangan** (`FMS_SYNC_SEND_TARGETS=staging` sementara `produksi` ikut dikumpulkan) = belum go-live, pembeli tetap menerima email lama. Nomor kwitansi staging dan produksi berbeda, jadi email tidak pernah memakai nomor target yang salah. |
| Urutan memasang | (1) `php artisan migrate` (tabel `fms_receipt_emails`; sebelum itu perintah hanya mencetak petunjuk migrasi dan selesai sukses); (2) FMS menyediakan endpoint PDF dan memberi kunci HMAC LMS izin `lms-sales:read` selain `lms-sales:write`; (3) uji di staging (skrip di dokumen L-8); (4) pasang entri cron di atas (aman dipasang lebih dulu: selama sakelar mati ia tidak melakukan apa pun); (5) nyalakan `FMS_RECEIPT_EMAIL_ENABLED=true` di `.env` produksi lalu `config:clear` bila konfigurasi di-cache. Tidak perlu `queue:restart`. |
| Laju dan batas | `--limit=10` baris per eksekusi (satu GET dan satu email per baris, sekitar 1 sampai 5 detik; berhenti memulai baris baru sesudah 45 detik). Tiga kegagalan transport atau izin beruntun (kode `FMS_401_AUTH`, `FMS_403_IZIN`, `FMS_TIMEOUT`, `FMS_KONEKSI`, `FMS_5XX`) menghentikan sisa baris eksekusi itu. `--detik=900` (bawaan, 60 sampai 7200) adalah batas tunggu PDF sebelum email konfirmasi tanpa lampiran: "menit ke-15" berarti eksekusi pertama sesudah 900 detik, jadi paling lambat menit ke-16. Kuota email per jam di hosting cPanel **tidak diketahui**; satu penjualan layak kini menghasilkan satu email (sebelumnya dua). |
| Jadwal ulang | Gagal diambil atau dikirim: dicoba lagi sesudah 1 menit, 5 menit, 30 menit, 2 jam, 12 jam, lalu baris menjadi `gagal` (enam percobaan, sekitar 14,6 jam). Sebelum email konfirmasi terkirim jadwal dijepit ke batas 15 menit. 404 (kwitansi belum terbit) adalah keadaan normal beberapa menit pertama. Hitungan percobaan email mulai dari satu pada gagal kirim pertama sesudah fase PDF, jadi gangguan SMTP sesaat di tenggat menunda satu menit, bukan jeda percobaan PDF. Endpoint PDF yang habis waktu pada satu eksekusi tidak membuat baris lain yang sudah lewat tenggat menunggu timeout 20 detik lagi: konfirmasi tanpa lampiran keluar dan kwitansi menyusul. **Pengecualian (hasil tidak pasti)**: bila koneksi SMTP putus atau habis waktu SESUDAH isi pesan terkirim ke server (server mungkin sudah menerimanya), baris **tidak** diulang supaya pembeli tidak menerima salinan ganda: status maju dan `last_error` = `KIRIM_TIDAK_PASTI` (masuk email ringkasan finance; periksa kotak masuk uji atau minta admin menekan "Kirim ulang email" bila pembeli melapor tidak menerima). Baris `gagal` masuk email ringkasan finance (13b) dan dapat dikirim ulang admin (Admin → Outbox FMS → rincian baris → "Kirim ulang email"). |
| Keluaran | Hanya hitungan; **tidak pernah** nama, email, id, nomor kwitansi, URL, atau isi PDF. Eksekusi sehat tanpa pekerjaan tidak mencetak apa pun. `last_error` di tabel dan log aplikasi hanya berisi kode dari daftar tertutup (mis. `FMS_404_BELUM_ADA`, `NOMOR_TIDAK_COCOK`, `PDF_TERLALU_BESAR`, `SMTP_GAGAL`). |
| Memeriksa tanpa mengirim | `/usr/local/bin/ea-php82 <APP>/artisan fms:send-receipt-email --dry-run` (hanya hitungan: tidak ada kunci, permintaan, email, atau perubahan baris). Dasar memeriksa di produksi sebelum cron dipasang. |
| Pemantauan | Admin → **Outbox FMS** → rincian baris penjualan: kotak "Email konfirmasi dan kwitansi" (status, percobaan, jadwal, kode galat). `tail -n 50 ~/fms-kwitansi.log` untuk keluaran cron. Baris `menunggu` yang lama berdiam dengan outbox `terkirim` menandakan cron ini tidak berjalan, dan **tidak ada alarm otomatis** untuk itu: periksa tiap hari kerja dengan satu kueri `SELECT` hanya-baca dan `--dry-run` (bagian 9 dokumen L-8, "Pemeriksaan harian"). |
| Rotasi log | `~/fms-kwitansi.log` tumbuh bila ada pekerjaan; pangkas seperti bagian 9: `0 3 * * 0 tail -n 1000 "$HOME/fms-kwitansi.log" > "$HOME/fms-kwitansi.log.tmp" && cat "$HOME/fms-kwitansi.log.tmp" > "$HOME/fms-kwitansi.log" && rm -f "$HOME/fms-kwitansi.log.tmp"` |
| Mematikan cepat | Ubah `FMS_RECEIPT_EMAIL_ENABLED=false` di `.env` lalu `config:clear` bila konfigurasi di-cache. Pada eksekusi berikutnya baris yang masih berjalan dikuras **sekali** ke dua email lama (Bukti Pembayaran dan Selamat Bergabung), tanpa jaringan, sehingga tidak ada pembeli yang tertinggal tanpa email. Pelunasan dan checkout tidak terpengaruh. Menghapus entri cron saja **tidak** cukup: baris yang sedang berjalan menunggu tanpa email sampai cron menyala lagi. |

## 14. Rekonsiliasi Midtrans per jam (`transactions:reconcile --ringkas`, L-17)

Akun Midtrans dipakai bersama website utama, dan webhook LMS pernah mati tanpa tanda (kolom Payment notification URL kosong: pembayaran baru lunas hanya setelah admin menekan **Sync Midtrans**). **Webhook adalah jalur utama.** Entri crontab ini hanya **jaring pengaman**: tiap jam ia menanyakan ke Midtrans transaksi `pending` 3 hari terakhir dan melunasi yang SUDAH lunas di Midtrans dengan nominal sama, lewat jalur idempoten yang sama dengan webhook (`CheckoutService::applyGatewayStatus`: transaksi yang webhook-nya sudah masuk tidak diproses dua kali). Selain itu perintah hanya melaporkan.

**Status: BELUM dipasang.** Dipasang ops saat rilis L-17 (langkah 3 daftar periksa rilis; pengaturan dashboard Midtrans ada di `docs/ops/MIDTRANS-DASHBOARD.md`). LMS tidak mengubah crontab. **Bukan** `schedule:run` (bagian 1 dan 7: produksi sengaja belum memasangnya) dan **bukan** `queue:work`.

Entri crontab tersendiri (**tambahkan sebagai baris baru; jangan mengubah baris worker di bagian 2**; `flock -n` dengan berkas kunci sendiri, lihat bagian 13 untuk catatan `flock`):

```cron
23 * * * * /usr/bin/flock -n "$HOME/.lms-reconcile.lock" /usr/local/bin/ea-php82 <APP>/artisan transactions:reconcile --execute --yes --days=3 --limit=100 --ringkas >> ~/lms-reconcile.log 2>&1
```

Arti opsi: `--execute --yes` menerapkan hanya baris `lunas-cocok` (keduanya wajib, sama seperti dijalankan manual); `--days=3` hanya transaksi dibuat 3 hari terakhir; `--limit=100` paling banyak 100 transaksi per putaran (maksimum yang diterima perintah 500); `--ringkas` mencetak **satu baris** ke log, bukan tabel.

Cara memeriksa **tanpa menulis** (jalankan dulu sebelum memasang baris di atas, dan kapan pun ingin melihat keadaannya): buang `--execute --yes`. Tidak ada perubahan data, tidak ada email, dan barisnya diakhiri `mode=dry-run`:

```
/usr/local/bin/ea-php82 <APP>/artisan transactions:reconcile --days=3 --limit=100 --ringkas    # satu baris, dry-run
/usr/local/bin/ea-php82 <APP>/artisan transactions:reconcile --days=3                           # tabel lengkap, dry-run (tanpa data pembeli)
```

| Hal | Perilaku |
|---|---|
| Mengapa per jam | Webhook jalur utama: pembeli lunas dalam hitungan detik. Bila webhook gagal (alamat notifikasi salah, LMS mati sesaat, Midtrans tidak sampai), cron ini melunasinya paling lama sekitar satu jam kemudian, bukan menunggu admin sadar dan menekan Sync. Per jam cukup karena hanya jaring pengaman; lebih sering menambah panggilan ke Midtrans (rate limit) tanpa manfaat. Menit 23 sengaja bukan :00 (menghindari lonjakan cron lain di akun yang sama) dan bukan :05 (`fms:notify-review`, bagian 13b). |
| Cakupan | Transaksi `pending`, nominal di atas Rp 0, dibuat 3 hari terakhir, paling banyak 100 per putaran, urut **terbaru dulu** (id turun; hanya pada `--ringkas`, keluaran bawaan tanpa `--ringkas` tetap id naik). Alasannya: keranjang yang ditinggalkan tidak dikenal Midtrans dan tetap `pending` 3 hari penuh, jadi dengan urut id naik 100 yang tertua menghabiskan jatah dan pembayaran BARU tidak pernah diperiksa. Bila pending 3 hari melebihi 100, **yang TERTUA (bukan yang terbaru) tidak diperiksa** putaran itu: baris memuat `terpotong=ya`, dan cron memperingatkan sekali sehari (lihat "Peringatan dan email"). Jeda 250 ms per panggilan ke Midtrans: 100 kode sekitar 25 detik ditambah waktu jawab Midtrans. Kode LAMA (token Snap yang sudah diganti pasang/lepas promo) yang tercatat di `transaction_codes` dan belum diproses ikut ditanyakan. **Yang lebih tua dari 3 hari tidak diperiksa cron**: untuk itu jalankan manual dry-run `--days=60` (atau **Sync Midtrans** per transaksi). |
| Membaca baris | `2026-12-26 10:23 WIB reconcile: diperiksa=5 lunas-cocok-diterapkan=0 lunas-selisih=0 lunas-ganda=0 pending=0 ditutup=1 tidak-ditemukan=4 galat=0`. Waktu WIB. `diperiksa` = jumlah **baris kode** yang ditanyakan (satu transaksi dengan kode lama bisa dua baris), dan semua hitungan setelahnya berjumlah `diperiksa`. `lunas-cocok-diterapkan` = dilunasi cron (artinya **webhook tidak bekerja** untuk transaksi itu); `lunas-selisih` dan `lunas-ganda` = lunas di Midtrans tetapi nominalnya beda atau uang masuk dua kali: **tidak diterapkan otomatis**, putuskan manual; `pending` = order ada, belum dibayar; `ditutup` = expire, cancel, atau deny di Midtrans; `tidak-ditemukan` = Midtrans tidak mengenal kode itu (tidak ada pembayaran untuk kode itu); `galat` = gagal ditanyakan, dicoba lagi putaran berikut. Keadaan normal: semua hitungan selain `diperiksa`, `pending`, `ditutup`, `tidak-ditemukan` bernilai 0. |
| Token tambahan | Hanya muncul bila perlu: `lunas-cocok-sudah-lunas=N` (webhook mendahului; wajar), `lunas-perlu-tinjauan=N` (lunas dan cocok, tetapi transaksinya ditandai perlu tinjauan saat diterapkan), `lunas-cocok-belum-diterapkan=N` (dry-run, atau penerapan gagal), `lainnya=N` (refund, chargeback, dll.), `terpotong=ya` (masih ada pending di luar `--limit`: pada `--ringkas` yang TERTUA tidak diperiksa putaran ini; naikkan `--limit` pada baris cron, paling banyak 500, atau periksa manual), `dihentikan=rate-limit` atau `dihentikan=galat-beruntun` (pemeriksaan berhenti di tengah; kode keluar 1), `mode=dry-run`. |
| Kode keluar | `0` normal, termasuk bila ada `galat` terpisah. `1` bila pemeriksaan dihentikan (Midtrans membatasi permintaan atau 5 panggilan gagal berturut-turut, biasanya `MIDTRANS_SERVER_KEY` atau jaringan), atau `MIDTRANS_SERVER_KEY` kosong, atau `--execute` tanpa `--yes`. Pesan galat validasi tetap tercetak walau `--ringkas`. Baris `flock` yang melewati putaran (kunci dipegang) tidak mencetak apa pun. |
| Peringatan dan email | Hanya pada baris cron di atas (`--ringkas` bersama `--execute --yes`); dry-run dan `--execute --yes` manual tanpa `--ringkas` tidak mengirim apa pun. Yang diperingatkan: `lunas-cocok-diterapkan`, `lunas-selisih`, `lunas-ganda`, `lunas-perlu-tinjauan`, dan `terpotong` (pemeriksaan melewati `--limit`, "kode"-nya `--limit=100`: bukan transaksi, melainkan tanda bahwa yang tertua tidak diperiksa). Dua tempat: `Log::warning` di log aplikasi (`storage/logs/`, hanya kode transaksi dan kategori) dan **satu email ringkas** per putaran bila ada kode baru. **Paling banyak satu peringatan per kode per kategori per hari (WIB)**, dengan penahan log dan penahan email yang terpisah: `lunas-selisih` dan `lunas-ganda` tetap `pending`, jadi tanpa batas ini muncul lagi tiap jam selama 3 hari. Isi email hanya kode transaksi, kategori, dan tautan ke Admin → Pembayaran: **tanpa nama, email, user_id, atau nominal pembeli**. |
| Penerima email | `RECONCILE_NOTIFY_EMAIL` bila terisi dan sah; bila kosong, `FMS_REVIEW_NOTIFY_EMAIL` (alamat peninjauan yang sama dengan FMS, bagian 13b); keduanya kosong atau tidak sah = **tanpa email** (peringatan di log tetap tertulis). `RECONCILE_NOTIFY_EMAIL` hanya mendukung **SATU alamat**: dua alamat dipisah koma bukan alamat sah, sehingga email jatuh ke `FMS_REVIEW_NOTIFY_EMAIL` atau mati; nilai yang terisi tetapi tidak sah dicatat sekali sehari di log aplikasi sebagai `midtrans.reconcile.penerima_tidak_sah` (tanpa nilainya). Putaran tanpa penerima **tidak menghabiskan jatah email hari itu**: alamat yang diisi sesudah cron berjalan langsung dipakai pada putaran berikut untuk `lunas-selisih`/`lunas-ganda` yang masih `pending`. Ubah lewat SOP aman `.env` (bagian 7, langkah 5) lalu `config:clear` bila konfigurasi di-cache. Email dikirim sinkron (bukan antrean 1 job per menit, bagian 1-3). |
| Email gagal | Tidak menggagalkan apa pun: rekonsiliasi, baris ringkasan, dan kode keluar tetap. Log aplikasi mencatat `midtrans.reconcile.email_gagal` dengan kelas galat saja. Putaran berikut mencoba lagi (penahan email dilepas; baris log yang sama tidak ditulis dua kali), kecuali untuk `lunas-cocok-diterapkan`: transaksinya sudah lunas sehingga tidak muncul lagi. Untuk itu log aplikasi mencatat satu baris **level ERROR** `midtrans.reconcile.email_gagal_tidak_diulang` berisi kode transaksi dan kategori. Langkah manual: cari baris itu (atau `midtrans.reconcile.perlu_perhatian` dengan kategori `lunas-cocok-diterapkan`) di `<APP>/storage/logs/`, lalu buka Admin → Pembayaran, cari kodenya, dan periksa transaksinya; penyebabnya webhook yang tidak sampai (`docs/ops/MIDTRANS-DASHBOARD.md` bagian 4). Hal yang sama berlaku bila `lunas-cocok-diterapkan` terjadi saat **belum ada penerima**: isi alamat **sebelum** memasang cron (urutan di bawah). |
| Penahan satu per hari | Disimpan di cache. `optimize:clear` atau `cache:clear` pada langkah rilis menghapusnya: akibatnya paling banyak **satu** email dan satu baris log ekstra untuk kode yang masih `lunas-selisih`/`lunas-ganda` pada hari rilis, tanpa efek ke uang atau akses. **`CACHE_STORE` harus persisten antar proses: `database` (bawaan `.env.example`) atau `file`.** Dengan `array` tiap putaran cron punya cache kosong (penahan tidak bekerja: email dan baris log berulang tiap jam untuk kode yang sama); dengan `null` penahan dianggap tidak ada dan kode dianggap baru setiap putaran (berlebih, tetapi tidak pernah senyap). Periksa nilai produksi saat langkah rilis (`.env` tidak dibaca dari repo; belum diverifikasi). |
| Bila baris menunjukkan sesuatu | `lunas-cocok-diterapkan` > 0: webhook gagal; periksa Payment notification URL di dashboard Midtrans dan riwayat notifikasinya (`docs/ops/MIDTRANS-DASHBOARD.md`); transaksinya sudah lunas dan akses terbuka. `lunas-selisih` atau `lunas-ganda`: buka Admin → Pembayaran, cari kode transaksinya, dan putuskan pengembalian atau penyesuaian (jangan diterapkan paksa). `terpotong=ya` (atau email "pemeriksaan per jam terpotong"): pending 3 hari melebihi `--limit`, jadi transaksi TERTUA tidak diperiksa; naikkan `--limit` (paling banyak 500) pada baris cron, dan periksa yang tertua dengan dry-run `--days=3 --limit=500`. `galat` terus-menerus atau `dihentikan=...`: periksa kunci server Midtrans dan koneksi server. |
| Rotasi log | `~/lms-reconcile.log` tumbuh satu baris per jam dengan `>>`; pangkas seperti bagian 9 (`>>` memakai mode tambah, jadi memangkas di tempat aman; jangan dengan `mv`): `0 3 * * 0 tail -n 1000 "$HOME/lms-reconcile.log" > "$HOME/lms-reconcile.log.tmp" && cat "$HOME/lms-reconcile.log.tmp" > "$HOME/lms-reconcile.log" && rm -f "$HOME/lms-reconcile.log.tmp"` |
| `flock` dan jalur PHP | **Belum diverifikasi di cPanel produksi** (tidak ada akses): jalankan `command -v flock` dan ganti `/usr/bin/flock` bila jalurnya berbeda; jalur `/usr/local/bin/ea-php82` sama dengan baris lain di dokumen ini. Bila `flock` tidak ada, pasang baris yang sama **tanpa** awalan `/usr/bin/flock -n "..."`: aman, karena `applyGatewayStatus` memakai kunci baris transaksi dan idempoten (putaran yang tumpang tindih tidak melunasi dua kali). Catatan proses macet yang memegang kunci: bagian 13. |

Urutan memasang saat rilis (jangan dibalik): (1) kode L-17 terpasang dan `optimize:clear` dijalankan seperti biasa; (2) jalankan **sekali tanpa `--execute`** (perintah dry-run di atas) dan pastikan keluarannya satu baris yang masuk akal, bukan galat; (3) putuskan dan isi `RECONCILE_NOTIFY_EMAIL` (satu alamat) bila ingin email (atau pastikan `FMS_REVIEW_NOTIFY_EMAIL`) **sebelum** memasang cron: peringatan `lunas-cocok-diterapkan` terjadi sekali per transaksi dan tidak diulang bila belum ada penerima saat itu; (4) pasang baris cron di atas; (5) pasang baris rotasi. Setelah jam pertama, `tail -n 3 ~/lms-reconcile.log` harus menunjukkan baris `... WIB reconcile: diperiksa=...` bertanggal jam itu; bila tidak ada, periksa `flock` dan jalur (tabel di atas).

Batas yang diketahui: kode yang sudah diganti (pasang/lepas promo) SEBELUM migrasi `transaction_codes` tidak tersimpan di mana pun, jadi tidak bisa ditanyakan; bila `tidak-ditemukan` dicurigai, cek dasbor Midtrans (Transactions, saring Settlement). Cron hanya memeriksa 3 hari. Pembayaran Rp 0 tidak melewati Midtrans dan tidak diperiksa.
