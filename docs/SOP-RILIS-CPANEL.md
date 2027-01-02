# SOP Rilis LMS ke cPanel (tanpa SSH)

- **Berlaku untuk:** LMS Trilogika Edutama di cPanel (PHP 8.2 lewat ea-php82), dipasang lewat **cPanel Terminal + File Manager**.
- **Dasar:** deploy `b87a8ee` pada 10 Des 2026 (catatan fakta ada di dokumen pemilik, lihat bagian 9) dan skrip di folder [`docs/deploy/`](deploy/).
- **Penulisan jalur:** `<APP>` = folder aplikasi LMS di server (docroot domain LMS, berisi `artisan`). Dokumen ini tidak memuat kredensial dan tidak menyebut nama akun cPanel.
- **Status uji:** skrip di dokumen ini diuji di sandbox pengembang terhadap folder tiruan dan terhadap paket hasil `scripts/build-release.sh` (lihat `docs/paket-d/D9-BUKTI-RILIS.md`). **Belum pernah dijalankan di cPanel sungguhan**; jalankan `--cek-saja` dulu pada rilis pertama.

## 1. Prinsip (harga yang sudah dibayar pada 10 Des)

| # | Pelajaran | Cara SOP ini mencegahnya |
|---|---|---|
| 1 | `vendor/autoload.php` tidak ikut paket, padahal `vendor/composer/` baru memakai kelas `ComposerAutoloaderInit<hash baru>`. Hasilnya 500 dan tidak ada jejak di `laravel.log`. | `2-vendor-baru.zip` **selalu** memuat `vendor/autoload.php` bersama `vendor/composer/`; `build-release.sh` memeriksa keduanya cocok sebelum zip diserahkan. |
| 2 | Sesi terminal tertinggal `umask 077` sesudah backup, sehingga hasil ekstrak 600/700 dan web server tidak bisa membaca `public/` (500). | `backup-lms.sh` memakai `umask 077` hanya di dalam skrip. `deploy-lms.sh` memaksa `umask 022` dan menormalkan izin ke 775/664 (`storage/app` dan `.env` tidak disentuh). Tetap awali sesi dengan `umask 022`. |
| 3 | Fungsi bash multi-baris yang ditempel ke terminal dieksekusi baris demi baris dan kacau. | Semua logika ada di **berkas** (`bash nama-skrip.sh`). Jangan menempel fungsi atau skrip panjang. |
| 4 | Penyuntingan `.env` dengan nilai berspasi tanpa tanda kutip membuat `.env` gagal di-parse dan LMS 500. | Sunting **salinan** `.env.baru`, validasi dengan `validasi-env.php`, baru timpa; simpan `.env` asli. |
| 5 | Diagnosis dilakukan di situs hidup. | Diagnosis di **salinan uji** (`~/stg-<versi>`); situs hidup hanya disentuh setelah gate lolos, dengan rollback otomatis. |
| 6 | Cadangan memuat data pribadi dan salinan `.env`. | Berizin 600, dihapus ±7 hari setelah rilis stabil (bagian 8). |

Aturan tambahan: kode dipasang **tanpa migrasi** lebih dulu, lalu diuji, baru migrasi. Database **tidak pernah** di-rollback otomatis.
Jangan menempel `.env`, kunci API, atau kata sandi ke chat, tiket, atau terminal yang direkam.

## 2. Gambaran urutan baku

| Langkah | Apa | Alat | Menyentuh situs hidup? |
|---|---|---|---|
| 0 | Bangun paket rilis dan periksa sidik jari | `scripts/build-release.sh` (komputer pengembang) | Tidak |
| 1 | Cek (read-only) | perintah di bagian 3 | Tidak |
| 2 | Cadangan kode dan database | `backup-lms.sh` | Tidak (baca saja) |
| 3 | Salinan uji dan gate | perintah di bagian 5 + `deploy-lms.sh --cek-saja` | Tidak |
| 4 | Pasang kode **tanpa migrasi** | `deploy-lms.sh` | **Ya** (mode pemeliharaan beberapa detik) |
| 5 | Uji manual | daftar di bagian 6 | Baca saja |
| 6 | Migrasi (hanya bila rilis memilikinya) | `backup-lms.sh --db-saja`, `migrate --pretend`, `migrate --force` | **Ya** |
| 7 | `.htaccess` baru (dan `public/index.php` bila `build-release.sh` memperingatkan) | `cp` + uji HTTP | **Ya** |
| 8 | `.env` (hanya bila rilis meminta kunci baru) | `.env.baru` + `validasi-env.php` | **Ya** |
| 9 | `version.txt` | `cp` | Ya (penanda selesai) |
| 10 | Pantau dan bersihkan | bagian 8 | Baca saja |

## 3. Persiapan dan cek (langkah 0 dan 1)

**Di komputer pengembang** (butuh PHP 8.2+, Composer, `zip`, `git`, dan jaringan untuk Composer):

```bash
git fetch origin
scripts/build-release.sh origin/main                         # atau commit/tag lain
# Rilis susulan: kecilkan 2-vendor-baru.zip dengan hanya menyertakan paket yang berubah sejak versi di server
scripts/build-release.sh origin/main --vendor-dari <isi public/version.txt di server>
cd build-rilis/<hash> && sha256sum -c SHA256SUMS            # semua harus OK
```

Bila build mencetak `PERINGATAN: ... paket diambil dari klon git`, arsip dist gagal diunduh (jaringan): hasilnya tetap berfungsi tetapi
vendor lebih besar dan `SHA256SUMS` tidak sama dengan build normal; ulangi di jaringan lain bila ingin membandingkan sidik jari.

Dengan `--vendor-dari`, `build-release.sh` juga **memperingatkan** bila `public/index.php` berbeda antara versi di server dan versi baru, dan
mendaftar berkas yang dihapus dari repo (lihat "Berkas yang tidak ikut paket" di bagian 7). Baca peringatan itu sebelum mengunggah.

Hasil di `build-rilis/<hash>/` (folder di-.gitignore): `1-app-kode.zip`, `2-vendor-baru.zip`, `3-public-aset.zip`,
`4-htaccess-baru.txt`, `version.txt`, `SHA256SUMS`. Catat hash di `version.txt` sebagai `<VERSI>`.

**Unggah lewat File Manager** ke `~/rilis-<VERSI>/`: keenam berkas di atas. Unggah juga tiga skrip dari `docs/deploy/` ke `~/`
(`deploy-lms.sh`, `backup-lms.sh`, `validasi-env.php`). Lalu di cPanel Terminal:

```bash
umask 022
cd ~/rilis-<VERSI> && sha256sum -c SHA256SUMS       # harus OK di server juga (unggahan bisa terpotong)
```

**Cek read-only** (catat hasilnya):

```bash
cd <APP>
cat public/version.txt                               # versi yang sedang berjalan
php -v | head -1                                     # harus 8.2.x; bila bukan: gunakan PHP_BIN=/usr/local/bin/ea-php82 di semua perintah php/skrip
php artisan --version
php artisan migrate:status | grep -c Pending          # harus 0 sebelum rilis
df -h ~ | tail -1                                     # ruang bebas minimal ±500 MB (kuota akun, bukan hanya disk)
curl -s -o /dev/null -w '%{http_code}\n' https://<domain-lms>/          # harus 200
ls -t storage/logs/laravel*.log | head -1             # berkas log terbaru (bernama laravel-YYYY-MM-DD.log bila LOG_STACK=daily)
```

Jangan mulai bila situs sekarang tidak sehat, ada migrasi pending yang tidak dikenal, atau disk hampir penuh.

## 4. Cadangan (langkah 2)

```bash
bash ~/backup-lms.sh <VERSI>
```

Hasilnya `~/backup-pra-<VERSI>-<tag>.tar.gz` (kode tanpa `storage/app` dan `storage/logs`) dan
`~/backup-db-pra-<VERSI>-<tag>.sql.gz` (diperiksa utuh dan berakhir `Dump completed`), serta menulis `<tag>` ke `~/rilis-tag.txt`.
Kata sandi database dibaca dari `.env`, tidak dicetak, dan tidak masuk baris perintah. Cadangan berizin 600.

Cadangan inilah yang dipakai rollback otomatis. Salin juga cadangan ke komputer pemilik bila perubahan besar.

## 5. Salinan uji dan gate (langkah 3)

Salinan uji = kode lama + paket baru, di luar `public_html`, dipakai hanya untuk membuktikan paket baru bisa boot dan
untuk membaca migrasi pending. Ia memakai `.env` dan **database yang sama** dengan situs hidup, jadi hanya dua perintah
yang boleh dijalankan di sana: `php artisan --version` dan `php artisan migrate:status`. **Jangan** menjalankan `migrate`,
`queue:work`, `schedule:run`, `notifications:*`, atau perintah lain yang mengubah data atau mengirim email dari salinan uji.

```bash
umask 022
STG=~/stg-<VERSI>
rm -rf "$STG" && mkdir "$STG"
tar -C <APP> --exclude=./storage/app --exclude=./storage/logs -cf - . | tar -C "$STG" -xf -
for z in 1-app-kode 2-vendor-baru 3-public-aset; do unzip -oq ~/rilis-<VERSI>/$z.zip -d "$STG"; done
mkdir -p "$STG"/bootstrap/cache "$STG"/storage/framework/{cache,sessions,views} "$STG"/storage/logs
rm -f "$STG"/bootstrap/cache/*.php
cd "$STG" && php artisan --version && php artisan migrate:status | grep -c Pending
```

`artisan --version` harus mencetak versi Laravel; jumlah `Pending` harus sama dengan jumlah migrasi baru di rilis ini
(0 bila rilis tanpa migrasi; angka itu diberikan ke `--pending` di bawah). Bila ada galat, **berhenti dan diagnosis di salinan uji**.

Jalankan semua gate tanpa mengubah apa pun:

```bash
bash ~/deploy-lms.sh <VERSI> --pending <N> --cek-saja
```

Gate memeriksa: cadangan kode (`tar -tzf`) dan database (`gzip -t`) ada dan utuh, ketiga zip ada dan utuh, situs hidup menjawab 200/301/302,
salinan uji boot, dan jumlah migrasi pending di salinan uji sama dengan `<N>`.

## 6. Pasang kode tanpa migrasi (langkah 4) dan uji (langkah 5)

```bash
bash ~/deploy-lms.sh <VERSI> --pending <N>
```

Urutan di dalam skrip: gate yang sama, `php artisan down`, ekstrak ketiga zip, buat folder `bootstrap/cache` dan `storage/framework/*`,
hapus cache bootstrap, normalisasi izin (folder 775, berkas 664, kecuali `storage/app` dan `.env`), `artisan --version` dan `migrate:status` di
situs hidup, `optimize:clear`, `php artisan up`, lalu uji HTTP `/`, `/login`, `/build/manifest.json`, dan `/.env`.

**Rollback otomatis** terjadi (kode dipulihkan dari `~/backup-pra-...tar.gz`, cache dihapus, izin dinormalkan, `artisan up`) bila:
ekstrak zip gagal, `artisan --version` atau `migrate:status` gagal, `/`, `/login`, atau `/build/manifest.json` menjawab 5xx atau tidak
menjawab, `/.env` menjawab 200, atau skrip terputus (Ctrl-C, sesi terminal putus) selagi situs dalam mode pemeliharaan.
Bila `php artisan down` sendiri gagal, skrip berhenti sebelum mengubah apa pun. Bila rollback otomatis juga gagal (mis. `tar` tidak bisa
mengekstrak), skrip mencetak `ROLLBACK GAGAL` dan **tidak** berpura-pura selesai: pulihkan manual lewat bagian 9 sebelum melakukan hal lain.
Migrasi **tidak** dijalankan oleh skrip ini.

Uji manual sesudah skrip selesai (peserta dan admin; sesuaikan dengan catatan rilis):

- Login peserta, buka kursus, materi teks, PDF (ketajaman), video, Mark Complete.
- Login admin, dashboard, daftar kursus.
- Halaman checkout terbuka (jangan membayar), `/certificate/validate`.
- `storage/logs`: tidak ada galat baru sejak waktu deploy.

## 7. Migrasi, `.htaccess`, `.env`, `version.txt` (langkah 6 sampai 9)

Hanya setelah uji manual lulus. Jalankan di `<APP>`.

**Migrasi (hanya bila rilis memilikinya).** Baca catatan rilis lebih dulu: ada migrasi yang butuh pemeriksaan data sebelumnya
(10 Des: duplikat sebelum `UNIQUE` pada `enrollments` dan `promo_code_usage`, hasilnya harus kosong).

```bash
bash ~/backup-lms.sh <VERSI> --db-saja                # ~/backup-db-pra-migrasi-<tag>.sql.gz
cd <APP>
php artisan migrate --pretend --force > ~/migrate-pretend.txt   # --force hanya melewati pertanyaan produksi yang tak terlihat; tetap simulasi
grep -ciE 'drop|truncate|delete' ~/migrate-pretend.txt   # tinjau: rilis aditif tidak boleh menghapus apa pun
php artisan migrate --force
php artisan migrate:status | grep -c Pending          # harus 0
```

**`.htaccess` baru** (kesalahan di sini membuat seluruh situs 500, jadi cadangkan dan uji seketika):

```bash
cp public/.htaccess ~/htaccess-public-lama-<tag>
cp ~/rilis-<VERSI>/4-htaccess-baru.txt public/.htaccess
for p in "" login build/manifest.json .env error_log; do printf '/%s -> ' "$p"; curl -s -o /dev/null -w '%{http_code}\n' "https://<domain-lms>/$p"; done
# harapan: 200, 200, 200, 403, 403. Bila ada yang salah: cp ~/htaccess-public-lama-<tag> public/.htaccess
```

**Berkas yang tidak ikut paket.** Dua hal yang tidak dibawa paket mana pun, dan paket tidak bisa memperbaikinya sendiri:

- `public/index.php` sengaja **tidak ada** di `3-public-aset.zip` (sama dengan rilis 10 Des; `.htaccess` punya langkah sendiri di atas). Pada rilis
  biasa isinya tidak berubah. Bila `build-release.sh --vendor-dari` mencetak `PERINGATAN: public/index.php BERBEDA` (mis. peningkatan Laravel), salin
  manual. Di komputer pengembang: `git show <commit-baru>:public/index.php > index.php`, unggah ke `~/rilis-<VERSI>/`, lalu di server:
  `cp public/index.php ~/index-php-lama-<tag>; cp ~/rilis-<VERSI>/index.php public/index.php`, dan uji seketika `curl -s -o /dev/null -w '%{http_code}\n' https://<domain-lms>/`
  (harus 200; bila tidak: `cp ~/index-php-lama-<tag> public/index.php`). Lakukan bersama langkah `.htaccess`, kecuali catatan rilis menyebut harus lebih awal.
- Berkas yang **dihapus** dari repo tetap tertinggal di server, karena `unzip` hanya menambah dan menimpa. Biasanya tidak berbahaya, tetapi berkas
  usang (mis. migrasi, rute, atau komponen lama) bisa ikut termuat. `build-release.sh --vendor-dari` mendaftarkannya; tinjau lalu hapus manual yang
  memang usang, dan jangan menghapus apa pun yang tidak Anda yakini.

**`.env`** (hanya bila rilis meminta kunci baru; jangan menempelkan isi `.env` ke mana pun):

```bash
cp .env ~/env-lms-asli-<tag>                          # untuk rollback; hapus setelah rilis stabil
cp .env .env.baru
# sunting .env.baru lewat File Manager. Nilai berspasi atau berisi # atau $ WAJIB diberi tanda kutip: MAIL_FROM_NAME="Trilogika Edutama"
php ~/validasi-env.php .env.baru && mv .env.baru .env  # hanya menimpa bila sintaks lolos
php artisan optimize:clear
curl -s -o /dev/null -w '%{http_code}\n' https://<domain-lms>/    # harus 200
```

`validasi-env.php` memakai parser yang sama dengan aplikasi dan tidak mencetak nilai apa pun. Spasi sebelum `=`
(`KUNCI =nilai`) terbaca normal; spasi di dalam nilai tanpa tanda kutip tidak.

**`version.txt`** (penanda selesai, langkah terakhir):

```bash
cp ~/rilis-<VERSI>/version.txt public/version.txt
curl -s https://<domain-lms>/version.txt              # harus <VERSI>
```

## 8. Pantau dan bersihkan (langkah 10)

- **24 jam pertama**, pagi dan sore: `ls -t <APP>/storage/logs/laravel*.log | head -1`, lalu hitung baris `.ERROR` hari ini.
  Dengan `LOG_STACK=daily` (rekomendasi `.env.example`, Paket D10) berkas log harian bernama `laravel-YYYY-MM-DD.log`; perintah lama
  yang membaca `laravel.log` tidak akan melihat galat baru. `laravel.log` lama tidak dihapus otomatis: arsipkan atau hapus sendiri.
- **Segera setelah rilis stabil:** `rm -rf ~/stg-<VERSI>` (salinan uji memuat `.env`), `rm -f <APP>/.env.baru ~/migrate-pretend.txt`.
- **±7 hari kemudian:** unduh lalu hapus `~/backup-db-pra-*`, `~/backup-pra-*`, `~/env-lms-asli-*`, dan `~/rilis-*` (cadangan memuat data pribadi
  peserta dan salinan `.env`).
- Hasil Paket D yang masih menunggu keputusan pemilik (antrean email, `schedule:run`) tidak diubah oleh rilis; lihat dokumen pemilik di bagian 9.
- **Rilis L-17 (notifikasi Midtrans, tanpa migrasi):** sesudah kode terpasang, ikuti daftar periksa di `docs/ops/MIDTRANS-DASHBOARD.md` bagian 6
  (dua alamat di Payment notification URL dan **Test notification URL** hijau untuk alamat LMS, rekonsiliasi dicoba sekali tanpa `--execute`, lalu baris cron
  `docs/ops/CRON-CPANEL.md` bagian 14, `RECONCILE_NOTIFY_EMAIL`). **Sebelum** merilis, jalankan dua kueri SELECT di bagian 7 dokumen itu. Setelah
  `optimize:clear`, kotak kuning "LMS belum menerima notifikasi Midtrans" di Admin → Pembayaran wajar sampai notifikasi LMS pertama masuk; indikatornya
  berkas di `storage/app/private/midtrans/`, jadi **tidak** hilang oleh `optimize:clear` pada rilis berikutnya.

## 9. Rollback manual dan dokumen terkait

Rollback **otomatis** hanya menangani kode. Bila perlu manual:

| Yang dipulihkan | Perintah |
|---|---|
| Kode | **Pertama simpan salinan** `.env` dan `.htaccess` sekarang: `cp <APP>/.env ~/env-lms-sebelum-rollback-<tag>; cp <APP>/public/.htaccess ~/htaccess-sebelum-rollback-<tag>` (alasannya di bawah tabel). Lalu `umask 022; cd <APP>; php artisan down; tar xzf ~/backup-pra-<VERSI>-<tag>.tar.gz -C .; rm -f bootstrap/cache/*.php; php artisan up`, lalu normalkan izin (folder 775, berkas 664, kecuali `storage/app` dan `.env`). Berkas yang baru ditambahkan rilis tidak terhapus (aman, tidak dipakai kode lama). |
| `.htaccess` | `cp ~/htaccess-public-lama-<tag> <APP>/public/.htaccess` (kembali ke versi sebelum rilis), atau `cp ~/htaccess-sebelum-rollback-<tag> <APP>/public/.htaccess` (kembali ke versi tepat sebelum rollback kode) |
| `.env` | Baris "Kode" di atas **sudah menimpa** `.env` ke keadaan saat cadangan. Bila perubahan `.env` sesudah cadangan masih dikehendaki: `cp ~/env-lms-sebelum-rollback-<tag> <APP>/.env`; bila ingin keadaan sebelum rilis: `cp ~/env-lms-asli-<tag> <APP>/.env`. Lalu `php artisan optimize:clear` dan uji `/`. |
| Migrasi | `php artisan migrate:rollback --step=<jumlah migrasi rilis>`; cadangan terakhir: impor `~/backup-db-pra-migrasi-<tag>.sql.gz` lewat phpMyAdmin |

**Mengapa salinan `.env` disimpan dulu:** cadangan kode (`backup-lms.sh`) memuat `.env` dan `public/.htaccess` apa adanya SAAT cadangan dibuat, dan
`tar xzf` mengembalikan keduanya ke keadaan itu. Dalam urutan baku di atas, `.env` dan `.htaccess` diubah **sesudah** `deploy-lms.sh`, jadi rollback
**otomatis** (yang hanya terjadi di dalam `deploy-lms.sh`) tidak membatalkan apa pun. Tetapi rollback **manual** yang dijalankan setelah langkah 7 atau 8
diam-diam membatalkan perubahan itu (mis. kunci SMTP atau `APP_ENV` yang baru ditambahkan): email berhenti terkirim atau `APP_ENV` kembali ke nilai lama
tanpa pesan galat. Karena itu salin dulu, lalu bandingkan dan kembalikan seperlunya.

**Dokumen pemilik yang belum ada di `main`** (saat ini di branch `claude/lucid-pasteur-wjmdav`; baca dengan
`git show origin/claude/lucid-pasteur-wjmdav:<jalur>`): `docs/CATATAN-DEPLOY-LMS-20261210.md` (catatan fakta deploy 10 Des, termasuk
bagian 5 masalah dan pelajaran, bagian 8 yang belum terverifikasi, bagian 10 antrean email), `docs/INSTRUKSI-DEV-PAKET-D.md`, dan
`docs/deploy/deploy-lms-b87a8ee.sh` (skrip asal `deploy-lms.sh`). `docs/ops/CRON-CPANEL.md` (crontab produksi) sudah ada di repositori ini (masuk lewat PR #14).

## 10. Beda `deploy-lms.sh` dengan skrip 10 Des

Perilaku inti sama (gate, `down`, ekstrak, normalisasi izin, uji boot, `up`, uji HTTP, rollback). Yang berubah: versi, jalur, nama zip, dan
jumlah migrasi pending yang diharapkan datang dari argumen; tidak ada `2b-vendor-autoload.zip` lagi; rollback juga berlaku bila skrip
terputus, bila `/.env` menjawab 200, dan untuk semua 5xx (bukan hanya 500); cadangan kode dan database diperiksa utuh sebelum apa pun disentuh; `artisan down` yang gagal dan rollback yang gagal dilaporkan terang-terangan; log dibaca dari
`laravel*.log`; ada `--cek-saja`; jalur relatif pada `--app`/`--rilis`/`--uji` dijadikan mutlak dan `--zip` kosong ditolak. Rincian di kepala skrip: `bash ~/deploy-lms.sh --help`.
