# Cron di cPanel: worker antrean email dan pengingat harian

Dokumen operasional untuk **pemilik** dan developer. Tidak memuat kredensial. Ganti `<APP>` dengan folder aplikasi
LMS di server (lihat `docs/CATATAN-DEPLOY-LMS-20261210.md`, bagian 1). Perintah di bawah dijalankan lewat
cPanel → Terminal (tidak ada SSH), memakai PHP 8.2 akun: `/usr/local/bin/ea-php82`.

## 1. Apa yang berjalan di produksi (per 12 Des 2026)

| Komponen | Keadaan |
|---|---|
| Antrean | `QUEUE_CONNECTION=database` (tabel `jobs`, `failed_jobs`). |
| Worker email | **Satu entri crontab** (bagian 2), dipasang pemilik 12 Des 2026 malam. |
| `schedule:run` untuk LMS | **Belum dipasang, sengaja.** Satu-satunya `schedule:run` di crontab akun milik **aplikasi lain** (`lsp.trilogikaedutama.id`), bukan LMS. Artinya `notifications:send-reminders` belum pernah berjalan di produksi. |

Akar masalah yang ditutup dokumen ini: dulu tidak ada worker, sehingga 1.612 job menumpuk sejak 7 Mei 2026 **tanpa tanda apa pun**.
Sekarang kegagalan seperti itu terlihat lewat `queue:summary` dan banner "Antrean email macet" di panel admin (bagian 4).

## 2. Isi crontab produksi (apa adanya)

```cron
* * * * * /usr/local/bin/ea-php82 <APP>/artisan queue:work --stop-when-empty --max-jobs=1 --max-time=50 --tries=3 >> ~/queue-cron.log 2>&1
```

Arti opsi: setiap menit cron menjalankan worker yang mengambil **paling banyak 1 job** (`--max-jobs=1`), berhenti bila antrean
kosong (`--stop-when-empty`), paling lama 50 detik (`--max-time=50`), dan mencoba ulang job yang gagal sampai 3 kali (`--tries=3`).
Keluaran ditambahkan ke `~/queue-cron.log`.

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
bukan macet. Karena worker hanya mengambil 1 job per menit, **lonjakan lebih dari ±30 job akan menimbulkan banner sementara**
(mis. 50 pengingat = 100 job = ±100 menit untuk habis). Itu antrean yang lambat, bukan mati: periksa `queue:summary` dan
`~/queue-cron.log`; bila jumlah job turun tiap menit, worker hidup. Banner hilang sendiri (cache 60 detik) setelah antrean terkejar.
Untuk mengurangi alarm itu, naikkan laju (bagian 6) atau turunkan `REMINDER_MAX_PER_RUN` (bagian 7).

## 4. Memantau

| Yang diperiksa | Perintah / tempat | Catatan |
|---|---|---|
| Ringkasan antrean | `/usr/local/bin/ea-php82 <APP>/artisan queue:summary` | Baca-saja. Job per kelas (kolom Mail = jumlah email), umur job tertua, job yang pernah dicoba (`attempts > 0`), `failed_jobs`. Kode keluar 1 bila macet. Tidak mencetak payload atau identitas. |
| Banner | Panel admin (hanya akun **admin**) | Dihitung dari angka yang sama dengan `queue:summary`, di-cache 60 detik. |
| Log worker | `tail -n 50 ~/queue-cron.log` | Satu baris `RUNNING`/`DONE`/`FAIL` per job. Kosong berarti tidak ada job (bukan kerusakan). |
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
maka ada tiga pengaman sebelum `schedule:run` dipasang:

| Pengaman | Perilaku |
|---|---|
| `--dry-run` | Hanya menghitung. Tidak mengirim, tidak menulis apa pun (tidak ada baris `notifications`, `jobs`, `failed_jobs`; cache juga tidak diisi). Mencetak jumlah penerima per jenis dan 5 contoh **ID** peserta (tanpa nama/email). |
| `--limit=N` | Batas **total** pengingat per eksekusi, belajar dan tugas akhir digabung. Bawaan dari `REMINDER_MAX_PER_RUN` di `.env` (awal **50**). Sisanya terkirim pada eksekusi berikutnya. Nilai 0, negatif, atau bukan angka **ditolak** (0 bukan "tanpa batas"). |
| Idempoten | Peserta yang sudah diingatkan dalam `reminder_frequency_days` (bawaan 7, minimal 1) untuk kursus yang sama tidak diantrekan lagi, termasuk bila perintah dijalankan dua kali sebelum worker sempat memproses antrean. |

**Urutan.** Jenis belajar dan tugas dipilih **selang-seling** agar salah satu tidak menghabiskan seluruh batas. Dalam tiap jenis: peserta yang belum
pernah diingatkan lebih dulu, lalu yang pengingat terakhirnya paling lama, lalu ID enrollment terkecil. Dengan begitu, bila penerima
lebih banyak daripada `limit × frequency_days`, peserta di belakang tidak terus-menerus terlewat.

**Kriteria penerima** (satu pengingat per pasangan peserta-kursus; pengaturan dari tabel `notification_settings`):

| Jenis | Syarat |
|---|---|
| Pengingat belajar (`notif_learning_reminder` = 1) | Enrollment berstatus `active` (bukan `completed`/`cancelled`); belum menamatkan semua lesson; tidak ada kemajuan belajar selama ≥ `reminder_inactive_days` hari (bawaan 3; tanpa kemajuan sama sekali dihitung sejak enrollment dibuat); belum diingatkan dalam `reminder_frequency_days` hari. |
| Pengingat tugas akhir (`notif_assignment_reminder` = 1) | Enrollment `active` di kursus yang `submission_enabled`; tenggat (global atau relatif sejak enrollment) belum lewat; belum mengumpulkan tugas, atau tugasnya berstatus `revision`; belum diingatkan dalam `reminder_frequency_days` hari. **Tidak ada syarat tidak-aktif**: peserta yang baru mendaftar pun termasuk. |
| Keduanya | Harus `reminder_enabled` = 1. Peserta tanpa enrollment memenuhi syarat tidak pernah dikirimi. |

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
[DRY-RUN] Hanya menghitung: tidak ada yang dikirim dan tidak ada yang ditulis.
Batas per eksekusi (--limit): 50
Pengingat belajar     : memenuhi syarat 120 (90 peserta unik), dikirim pada eksekusi ini 25
  contoh ID peserta  : 3, 7, 9, 12, 15
Pengingat tugas akhir : memenuhi syarat 40 (38 peserta unik), dikirim pada eksekusi ini 25
  contoh ID peserta  : 3, 8, 9, 20, 31
Total memenuhi syarat 160, dikirim pada eksekusi ini 50, sisa 110 (hari-hari berikutnya).
Perkiraan job antrean         : 100 (2 per pengingat: kanal mail + database)
```

Baca: "memenuhi syarat" = jumlah pengingat menurut kriteria di atas (satu peserta di dua kursus = dua pengingat, maka ada hitungan "peserta unik"), "dikirim pada eksekusi ini" = bagian yang lolos batas.
Waktu menguras ≈ jumlah job ÷ `--max-jobs` menit (100 job pada `--max-jobs=1` ≈ 100 menit, dan selama itu banner dapat muncul; lihat bagian 3).

### Memasang `schedule:run` LMS (urutan; keputusan ada pada pemilik)

1. `queue:summary`: antrean sehat dan `failed_jobs` rendah.
2. `notifications:send-reminders --dry-run`: angka wajar? Bila terlalu banyak, turunkan `REMINDER_MAX_PER_RUN` (atau pasang dengan `--limit` kecil dulu).
3. Pastikan `APP_URL` benar (bagian 8) dan `APP_TIMEZONE` sesuai. Jam kirim (`reminder_send_time`, bawaan `08:00`) dibaca dalam zona waktu aplikasi; `.env.example` memakai `UTC`, sehingga 08:00 UTC = 15:00 WIB.
4. Tambahkan **satu** entri crontab (selain worker di bagian 2):
   ```cron
   * * * * * /usr/local/bin/ea-php82 <APP>/artisan schedule:run >> /dev/null 2>&1
   ```
   Scheduler LMS hanya menjadwalkan `notifications:send-reminders` (harian pada `reminder_send_time`). Ia **tidak** menjalankan `queue:work`.
5. Hari pertama: pantau `queue:summary`, `~/queue-cron.log`, dan Track Delivery. Perubahan `.env` ikuti SOP aman (salin `.env`, validasi sintaks, baru timpa; lihat `CATATAN-DEPLOY-LMS-20261210.md` bagian 5).
6. Jangan menjalankan `cache:clear` selama antrean pengingat belum habis: penanda "sudah diantrekan" disimpan di cache. (Pengingat yang sudah diproses worker tetap aman karena tercatat di tabel `notifications`.)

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
`laravel.log` dirotasi oleh Laravel bila `LOG_STACK=daily` (lihat `.env.example`; pemilik yang mengubah `.env` produksi).

## 10. Ringkasan larangan

- Jangan menambah `queue:work` ke scheduler atau memasang worker kedua.
- Jangan memasang `schedule:run` LMS sebelum `--dry-run` dibaca.
- Jangan `queue:flush` tanpa izin pemilik; ekspor `jobs` sebelum menghapus baris apa pun.
- Jangan menempelkan `.env`, kunci, isi `failed_jobs.exception`, atau alamat peserta ke chat/tiket/commit.
