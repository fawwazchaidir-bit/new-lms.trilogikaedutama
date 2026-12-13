# D9: bukti pembangun paket rilis dan skrip deploy

Dokumen ini mencatat apa yang **benar-benar dijalankan** di sandbox pengembang untuk `scripts/build-release.sh`,
`docs/deploy/backup-lms.sh`, `docs/deploy/validasi-env.php`, dan `docs/deploy/deploy-lms.sh`, dan apa yang **tidak** terbukti.
Tidak ada yang dijalankan terhadap produksi. Tidak ada kredensial, `.env`, atau jalur akun cPanel di sini; `<HOME>` menggantikan
folder tiruan.

- **Kode yang dirilis pada uji:** `main` = `b87a8ee` (yang berjalan di produksi sejak 10 Des 2026).
- **Lingkungan:** Linux, PHP 8.3.6 CLI, Composer 2.8.12, GNU bash 5.2, Info-ZIP zip 3.0 / unzip 6.00, GNU tar 1.35, MariaDB 10.11
  (klien `mysqldump` 10.19). Produksi memakai PHP 8.2 (ea-php82) dan cPanel; keduanya **tidak** ada di sandbox (bagian 6).

## 1. Ringkasan

| Bagian | Bukti | Hasil |
|---|---|---|
| `build-release.sh` pada `main` | build dari `b87a8ee`, tiga kali (worktree, klon git bersih dengan `env -i`, ulang) | 6 berkas rilis; `SHA256SUMS` identik pada ketiganya (bagian 2) |
| `build-release.sh --vendor-dari` | delta `72604ce` ke `b87a8ee` | tepat dua paket baru, sama dengan yang ditambahkan rilis 10 Des (bagian 2.3) |
| `build-release.sh` jalur galat | 8 kasus (tanpa argumen, commit tak ada, keluaran bercampur, disk kurang, dst.) | semua berhenti dengan pesan jelas; tidak ada sisa folder kerja (bagian 2.5) |
| `backup-lms.sh` | dijalankan sungguhan terhadap aplikasi tiruan dan MariaDB lokal | cadangan 600, kata sandi tidak tercetak, `umask` sesi tidak berubah (bagian 3) |
| `deploy-lms.sh`, folder tiruan | `docs/paket-d/harness-deploy/uji-deploy-tiruan.sh`, kasus A sampai P | **68 pernyataan lulus**, 0 gagal; versi skrip sebelum perbaikan tinjauan gagal pada 10 pernyataan baru (bagian 4.1) |
| `deploy-lms.sh`, artefak nyata | paket hasil `build-release.sh`, Laravel sungguhan, MariaDB, `php -S` | `--cek-saja` lulus; jalur sukses lulus; jalur gagal mereproduksi galat 10 Des dan **rollback otomatis memulihkan keadaan identik** (bagian 4.2) |
| `validasi-env.php` | tiga kasus pada `.env.baru` | nilai berspasi tanpa kutip ditolak (kode 1); dengan kutip dan gaya `KUNCI =nilai` lolos (bagian 4.3) |

## 2. `scripts/build-release.sh` pada `main`

```bash
scripts/build-release.sh b87a8ee          # hasil di build-rilis/b87a8ee/ (folder ini di-.gitignore)
```

### 2.1 `SHA256SUMS` (jalur normal: Composer memakai arsip dist)

```
15b8ffece5c3f8197c98c44cc32f18f7f9f5db59953dae059dbc2072a992f32d  1-app-kode.zip
459493c38d27cfcb28c656747acae71434ddd75e2c7b940b0a5fa587d689d838  2-vendor-baru.zip
f5f443e1eb54b6fa4a05f8689b6fe32902645a7db638f0aa9b7829368555c5af  3-public-aset.zip
eb0135539c5924b193f08ed1a6dfe525b9f192030746320c1a0d6f5aa6bf9506  4-htaccess-baru.txt
17e3e15c5cf24d5da9e8d7ddec7541b3fcdfe8bd34a1c57f557da51c771cf174  version.txt
```

| Berkas | Byte | Isi |
|---|---:|---|
| `1-app-kode.zip` | 546.100 | `app`, `bootstrap`, `config`, `database`, `resources`, `routes`, `artisan`, `composer.*`, `.htaccess` root |
| `2-vendor-baru.zip` | 25.354.314 | seluruh vendor produksi (`--no-dev`, 86 paket, 6.865 berkas) **dengan** `vendor/autoload.php` dan `vendor/composer/` |
| `3-public-aset.zip` | 43.107.736 | `public/` tanpa `index.php` dan `.htaccess`, termasuk `public/build` |
| `4-htaccess-baru.txt` | 1.260 | `public/.htaccess` dari commit itu |
| `version.txt` | 8 | `b87a8ee` |
| `SHA256SUMS` | 413 | sidik jari kelima berkas di atas |

Verifikasi yang dijalankan skrip sendiri sebelum menyerahkan hasil (semuanya lulus): `unzip -t` ketiga zip; berkas wajib ada
(`artisan`, `routes/web.php`, `vendor/autoload.php`, `vendor/composer/{autoload_real.php,installed.json,ClassLoader.php}`,
`public/build/manifest.json`); tidak ada `.env`, `.git`, `node_modules`, `tests`, `docs`, `auth.json`, kunci pribadi di zip kode dan
public; `vendor/autoload.php` memanggil `ComposerAutoloaderInita992439e3864f1f29cf25c6e5b73c30c` dan kelas itu memang ada di
`vendor/composer/autoload_real.php` (pelajaran 1 Catatan Deploy); dan **boot uji tanpa `.env`** dengan vendor `--no-dev`:
`artisan --version` mencetak `Laravel Framework 11.47.0` dan `artisan route:list` menghasilkan 72 rute.

**Reproducible.** Tiga build berurutan dari commit yang sama menghasilkan `SHA256SUMS` identik: dari worktree kerja, dari klon
`git clone` yang bersih (tanpa `vendor`, `.env`, `node_modules`; lingkungan dikosongkan dengan `env -i`; `git status` klon bersih
sesudahnya), dan sekali lagi dari worktree. Zip dibuat dengan waktu berkas = waktu commit, urutan terurut, dan `zip -X`.
Catatan: waktu build ±1 menit di jaringan sandbox.

### 2.2 Bila Composer jatuh ke klon git: hasil berbeda, dan skrip memberi peringatan

Di sandbox, `github.com` kadang menolak unduhan arsip dist ("Could not authenticate against github.com"); Composer lalu mengkloning
dari git. Hasilnya berfungsi sama, tetapi isinya lain: 14.507 berkas (150 MB; folder `tests/` dan `docs/` paket ikut) dan
`2-vendor-baru.zip` 44.939.856 byte. Build dari commit yang sama dalam keadaan itu menghasilkan (terukur pada tiga build di hari
yang sama; berkas lain tetap sama):

```
b2e4b0b7f149d7a2fb8700fb1e69c7b3110fa34fdd61af63d1ae76684b7833de  2-vendor-baru.zip
```

Karena perbedaan ini diam-diam, skrip kini mencetak `PERINGATAN: N paket diambil dari klon git ...`. Pada komputer pemilik dengan
internet biasa, jalur dist-lah yang berlaku. **Selalu bandingkan `SHA256SUMS` hanya antara build yang sama-sama bebas peringatan.**
Peringatan itu diuji dengan Composer pembungkus yang mencetak baris fallback; jalur klon git nyata tidak diulang karena kehabisan disk
sandbox (kloning penuh riwayat paket).

### 2.3 Rilis susulan: `--vendor-dari`

```bash
scripts/build-release.sh b87a8ee --vendor-dari 72604ce
```

`72604ce` adalah commit terakhir sebelum Paket C (sebelum `symfony/html-sanitizer`); `vendor/autoload.php` paket lama memanggil
`ComposerAutoloaderInit41936c...`, persis awalan hash pada galat 10 Des. Hasil: `2-vendor-baru.zip` hanya memuat paket yang berubah menurut
`composer.lock`, ditambah `vendor/autoload.php` dan `vendor/composer/`:

```
Paket vendor yang berubah atau baru: 2
  - masterminds/html5
  - symfony/html-sanitizer
```

Itu sama dengan isi paket vendor rilis 10 Des (Catatan Deploy bagian 3). Ukuran `2-vendor-baru.zip` delta: 268.604 byte
(jalur dist). `SHA256SUMS` delta (berkas lain sama dengan 2.1):

```
05f44dfe6954db0366be4d055cba3aa1cca3d2eeb7f90fa2691887f9b567f42a  2-vendor-baru.zip
```

### 2.4 Perbandingan dengan rilis 10 Des (Catatan Deploy bagian 3, dokumen pemilik)

| Berkas | 10 Des (byte) | Skrip ini (byte) | Catatan |
|---|---:|---:|---|
| `1-app-kode.zip` | 605.166 | 546.100 | zip 10 Des tidak ada di repositori, jadi selisih ±59 KB tidak bisa dirinci; skrip ini sengaja daftar-tolak (bukan daftar-izin) dan melarang `.env`, `docs`, `tests`, `scripts`, `README.md`, dst. |
| `2-vendor-baru.zip` | 3.548.657 | 268.604 (delta) / 25.354.314 (penuh) | 10 Des: dua paket baru + `vendor/composer`; isi rinci zip 10 Des tidak diketahui |
| `2b-vendor-autoload.zip` | 636 | (tidak ada) | `vendor/autoload.php` kini selalu di dalam `2-vendor-baru.zip` |
| `3-public-aset.zip` | 43.117.408 | 43.107.736 | selisih 9.672 byte; `public/error_log` dan `public/hot` sengaja tidak ikut |
| `4-htaccess-baru.txt` | 1.260 | 1.260 | ukuran sama |

### 2.5 Jalur galat (`build-release.sh`)

| Kasus | Kode keluar | Pesan |
|---|---:|---|
| tanpa argumen | 2 | `<commit> wajib diisi` |
| opsi tak dikenal (`--x`) | 2 | `opsi tidak dikenal: --x` |
| dua commit | 2 | `hanya satu <commit> yang diterima` |
| commit tidak ada | 1 | `commit tidak ditemukan: ... (sudah git fetch?)` |
| `--vendor-dari` tidak ada | 1 | `commit --vendor-dari tidak ditemukan` |
| `--keluaran` sudah berisi rilis | 1 | `... sudah ada. Hapus folder itu atau pilih --keluaran lain (rilis tidak boleh bercampur)` |
| disk kurang (`BUILD_MIN_FREE_MB` terlalu besar) | 1 | `ruang disk bebas N MB < M MB` |
| `COMPOSER_BIN` tidak ada | 1 | `alat '...' tidak ditemukan di PATH` |

Pada kasus yang gagal setelah folder kerja dibuat (disk kurang, composer gagal), folder kerja dihapus dan tidak ada berkas rilis yang
ditulis. Satu kegagalan nyata teramati: Composer kehabisan disk saat mengkloning; skrip mencetak 25 baris terakhir log Composer lalu
`GALAT: composer install gagal (jaringan? ruang disk? ...)`.

## 3. `docs/deploy/backup-lms.sh` (dijalankan sungguhan)

Dijalankan terhadap aplikasi tiruan (kode `72604ce` dipasang dari paket hasil `build-release.sh`, database MariaDB lokal yang dimigrasi
sampai `2026_12_05_100000_freeze_module_and_point_in_attempt_snapshot`, yaitu keadaan produksi sebelum 10 Des):

```
$ bash backup-lms.sh b87a8ee --tag 20261213-1200 --app <APP>
== Cadangan kode -> backup-pra-b87a8ee-20261213-1200.tar.gz
== Cadangan database -> backup-db-pra-b87a8ee-20261213-1200.sql.gz
== Selesai
  81380023  backup-pra-b87a8ee-20261213-1200.tar.gz
      7520  backup-db-pra-b87a8ee-20261213-1200.sql.gz
tag: 20261213-1200 (ditulis ke ~/rilis-tag.txt)
```

Diperiksa: kedua berkas berizin **600**; `umask` sesi tetap `0022` sesudah skrip (pelajaran 2: skrip memakai `umask 077` hanya di
dalam dirinya); dump berakhir `-- Dump completed`; keluaran skrip tidak memuat kata sandi dan tidak ada `DB_PASSWORD` di dalamnya
(kata sandi dibaca dari `.env` lewat phpdotenv ke berkas opsi sementara 600). Mode `--db-saja` menghasilkan
`backup-db-pra-migrasi-<tag>.sql.gz` (7.523 byte) dan tidak menyentuh `~/rilis-tag.txt`.

## 4. `docs/deploy/deploy-lms.sh`

### 4.1 Harness folder tiruan (pola 10 Des)

```bash
bash docs/paket-d/harness-deploy/uji-deploy-tiruan.sh <folder-kerja-yang-belum-ada>
```

`artisan` dan `curl` adalah tiruan; yang diuji adalah logika skrip: gate, `down`, ekstrak, izin, rollback, trap. Zip rilis sengaja dibuat
dengan `umask 077` (berkas 600, insiden 10 Des) dan skrip dijalankan di bawah `umask 077`.

| Kasus | Skenario | Hasil yang dipastikan |
|---|---|---|
| A | sukses, 2 migrasi pending dibaca di salinan uji | kode baru dan `vendor/autoload.php` baru terpasang; `storage/app` dan log lama selamat; mode pemeliharaan dicabut; semua berkas 664 dan folder 775 di luar `storage/app` dan `.env`; `.env` tetap 600; cache bootstrap lama dihapus |
| B | `vendor/autoload.php` tak cocok, boot gagal | kode keluar 1, `ROLLBACK`, kode lama pulih, tidak tertinggal di mode pemeliharaan, `.env` tetap 600 |
| C | HTTP 500 pada `/login` | rollback, kode lama pulih |
| D | `unzip` gagal di zip ketiga setelah dua zip terlanjur diekstrak | rollback, kode lama pulih |
| E | situs sekarang tidak sehat | `BERHENTI` sebelum menyentuh apa pun |
| F | jumlah migrasi pending tidak sesuai `--pending` | `BERHENTI`, tidak ada yang diubah |
| G | cadangan kode hilang / zip hilang / zip terpotong | `BERHENTI` sebelum `down` |
| H | skrip dihentikan (SIGTERM) di tengah pemasangan | kode keluar 143, rollback otomatis lewat trap |
| I | `/.env` menjawab 200 sesudah pasang | `BAHAYA`, rollback |
| J | `--cek-saja` | semua gate jalan, tidak ada yang diubah |
| K | argumen salah (tanpa versi, `../x`, `--pending abc`, `--zip ../../etc/passwd`) | kode keluar 2 untuk keempatnya |
| L | `php artisan down` gagal | `BERHENTI`, tidak ada yang diubah |
| M | cadangan kode gzip sah tetapi bukan tar | `BERHENTI` (gate memakai `tar -tzf`, bukan hanya `gzip -t`) |
| N | `tar xzf` gagal saat rollback | `ROLLBACK GAGAL` tercetak dan "rollback selesai" **tidak** tercetak; situs tidak tertinggal dalam mode pemeliharaan |
| O | **jalur relatif** (`--app public_html/...`, `--rilis`, `--uji`) dari folder HOME | normalisasi izin benar-benar berjalan (pesan tercetak, semua berkas 664/775), tanpa galat `cd:` |
| O2 | jalur relatif + HTTP 500 pada `/login` | **rollback berhasil** (dulu `tar: ... Cannot open` lalu `ROLLBACK GAGAL`), kode lama pulih, izin dinormalkan |
| O3 | jalur relatif ke folder yang tidak ada | `BERHENTI: folder aplikasi tidak ada: <jalur mutlak>`, tidak ada yang diubah |
| P | HTTP 502, 503, dan koneksi gagal (000) pada `/login` | rollback otomatis untuk ketiganya (skrip memeriksa `5??` dan `000`, bukan hanya 500) |
| G (tambahan) | cadangan database hilang, dan cadangan database bukan gzip | `BERHENTI` sebelum menyentuh apa pun |
| K (tambahan) | `--zip ''`, `--zip '*'`, dan `--zip ''` sesudah zip yang sah | kode keluar 2 sebelum gate (dulu `--zip ''` memasang nol zip lalu mencetak SELESAI) |
| B (tambahan) | setelah rollback otomatis | cache bootstrap kosong dan semua berkas 664/775 (cadangan memulihkan berkas 600/700 di bawah `umask 077` bila normalisasi dilewati) |

Hasil akhir: **68 lulus, 0 gagal** (berkas harness tidak memakai jaringan, database, atau produksi).

**Perbaikan setelah tinjauan independen** (harness diperluas dari 42 ke 68 pernyataan; skrip lama gagal pada 10 pernyataan baru):

- **Jalur relatif (R1).** `deploy-lms.sh` pindah ke `<APP>` (`cd`) lalu masih memakai `$APP`, `$RILIS`, dan `$STG` apa adanya. Dengan `--app public_html/...`
  `fixperm` diam-diam dilewati (pesan "izin dinormalkan" tidak tercetak, skrip tetap SELESAI) dan, pada jalur gagal, rollback mencetak
  `tar: ...: Cannot open` lalu `ROLLBACK GAGAL` (situs tertinggal di kode baru yang rusak). Sekarang `--app`, `--rilis`, `--uji`, `TMPDIR`, dan `PHP_BIN`
  yang relatif dijadikan mutlak (terhadap folder tempat skrip dijalankan) sebelum gate dan sebelum `cd`.
- **`--zip ''` dan glob (R2).** Nilai kosong menghasilkan daftar zip kosong: skrip melakukan `down`, `up`, uji HTTP, lalu mencetak SELESAI dengan versi tetap lama.
  `--zip '*'` mengembang ke nama berkas di folder kerja. Sekarang tiap nilai `--zip` divalidasi saat argumen dibaca (tidak boleh kosong, hanya huruf, angka, titik,
  garis bawah, tanda hubung) sehingga `$ZIPS` tidak pernah memuat nilai kosong atau karakter glob.
- **`public/index.php` dan berkas terhapus (R4).** `3-public-aset.zip` sengaja tanpa `public/index.php`. `build-release.sh --vendor-dari` kini mencetak
  `PERINGATAN` bila `public/index.php` berbeda antara dua commit dan mendaftar berkas yang dihapus dari repo (tertinggal di server karena `unzip` hanya
  menambah dan menimpa); SOP bagian 7 memuat langkahnya. Diuji pada repo tiruan kecil (dua commit, `index.php` berbeda, satu berkas terhapus):
  kedua peringatan tercetak; pada dua commit yang sama tidak ada peringatan. Pembangunan penuh dengan Composer tidak diulang untuk perubahan ini.
- **Rollback manual mengembalikan `.env` dan `.htaccess` (R5).** Dicatat di SOP bagian 9 dan di komentar `rollback()`; rollback manual kini diawali menyimpan salinan keduanya.

**Bukti bahwa kasus baru mendeteksi cacat (uji mutan).** Harness menerima `DEPLOY_LMS=<jalur skrip lain>`. Kasus L, M, N ditulis setelah
menemukan tiga celah pada versi pertama skrip, dan `.env` 600 setelah menemukan normalisasi izin yang melonggarkannya jadi 664.
Pada versi skrip sebelum perbaikan: 5 pernyataan gagal untuk L/M/N (35 lulus, 5 gagal) dan 2 pernyataan gagal untuk `.env` (40 lulus,
2 gagal); pada skrip final semuanya lulus.

### 4.2 Uji dengan artefak nyata

Tujuan: membuktikan skrip bekerja dengan paket hasil `build-release.sh`, Laravel sungguhan, dan database sungguhan, bukan tiruan.

Persiapan (di sandbox, semua di bawah `<HOME>`, dengan `HOME` diarahkan ke folder tiruan):

1. **Keadaan lama** = paket `72604ce` hasil `build-release.sh`, dipasang di `<HOME>/public_html/lms.trilogikaedutama.id` (ditambah
   `public/index.php` dan `public/.htaccess` dari commit itu), `.env` lokal (`APP_ENV=production`, `APP_DEBUG=false`,
   `LOG_STACK=daily`, database MariaDB lokal), database dimigrasi dengan **kode lama** (2 migrasi `b87a8ee` belum jalan).
   Dengan itu keadaan awal meniru produksi sebelum 10 Des: delta ke `b87a8ee` memang `masterminds/html5` dan `symfony/html-sanitizer`,
   dan `vendor/autoload.php` lama memanggil `ComposerAutoloaderInit41936cebc...`.
2. **Salinan uji** `~/stg-b87a8ee` dibuat dengan perintah persis dari SOP bagian 5 (`tar --exclude=./storage/app ...`, ekstrak tiga zip baru).
3. **Cadangan** dibuat dengan `backup-lms.sh` sungguhan (bagian 3).
4. **Server**: `php -S 127.0.0.1:8331` dengan router bawaan Laravel (bukan `artisan serve`); `--url http://127.0.0.1:8331`.
5. **Rilis** = paket delta (`--vendor-dari 72604ce`, bagian 2.3) dan, untuk jalur gagal, salinannya dengan
   `vendor/autoload.php` **dihapus dari `2-vendor-baru.zip`** (kesalahan 10 Des).

**a. `--cek-saja`** (tidak mengubah apa pun):

```
situs sekarang: / -> 200
== Gate: salinan uji harus sehat
migrasi pending di uji: 2 (harus 2)
== --cek-saja: semua gate lulus. Tidak ada yang diubah.
```

**b. Jalur gagal: paket vendor tanpa `vendor/autoload.php`** (skrip dijalankan di bawah `umask 077`, seperti sesi yang tertinggal):

```
== Pasang
   INFO  Application is now in maintenance mode.
ok 1-app-kode
ok 2-vendor-baru
ok 3-public-aset
izin dinormalkan (775/664)
== Uji boot di situs hidup
PHP Fatal error:  Uncaught Error: Class "ComposerAutoloaderInit41936cebc1b4ae163da3d49cd18a416c" not found in <APP>/vendor/autoload.php:22
>>> ROLLBACK ke versi lama
   INFO  Application is now live.
>>> rollback selesai
kode keluar skrip: 1
```

Itu **galat yang sama** dengan 10 Des (Catatan Deploy bagian 5, masalah 1). Sidik jari lima berkas kunci (`composer.lock`,
`vendor/autoload.php`, `vendor/composer/autoload_real.php`, satu pengontrol, `public/build/manifest.json`) **identik** sebelum deploy
dan sesudah rollback; `/`, `/login`, dan `/build/manifest.json` kembali 200; `storage/framework/down` tidak ada; `.env` tetap 600.

**c. Jalur sukses** (paket delta yang benar), juga di bawah `umask 077`:

```
== Pasang
ok 1-app-kode
ok 2-vendor-baru
ok 3-public-aset
izin dinormalkan (775/664)
== Uji boot di situs hidup
Laravel Framework 11.47.0
migrasi pending di situs hidup: 2 (migrasi BELUM dijalankan oleh skrip ini)
== HTTP
/ -> 200
/login -> 200
/build/manifest.json -> 200
/.env -> 404
== SELESAI: kode baru terpasang, migrasi BELUM dijalankan
kode keluar skrip: 0
```

(`/.env` 404 karena `php -S` mengambil `public/` sebagai docroot; di cPanel yang diharapkan adalah 403 lewat `.htaccess`.)
Sesudahnya, di luar `storage/app` dan `.env`, hanya berkas yang dibuat server saat melayani permintaan (cache, `views`, `sessions`,
`bootstrap/cache`) yang tidak 664/775; `.env` tetap 600.

**d. Langkah SOP sesudahnya**, dijalankan dengan perintah persis dari dokumen:
`backup-lms.sh b87a8ee --db-saja` (7.523 byte, 600); `php artisan migrate --pretend` (7 baris, `grep -ciE 'drop|truncate|delete'` = 0);
`php artisan migrate --force` (dua migrasi `DONE`: `2026_12_07_100000_add_integrity_unique_keys`, `2026_12_08_120000_create_legacy_password_resets_table`);
`migrate:status | grep -c Pending` = 0; `4-htaccess-baru.txt` dan `version.txt` disalin (`cmp` sama; `GET /version.txt` = `b87a8ee`).

### 4.3 `docs/deploy/validasi-env.php`

Dijalankan dengan `vlucas/phpdotenv` v5.6.3 (versi yang sama dengan produksi):

| `.env.baru` | Hasil | Kode keluar |
|---|---|---:|
| ditambah `MAIL_FROM_NAME=Trilogika Edutama` (spasi, tanpa kutip; kasus 10 Des) | `GALAT SINTAKS (Dotenv\Exception\InvalidFileException)`, tanpa mencetak baris yang salah | 1 |
| ditambah `MAIL_FROM_NAME="Trilogika Edutama"` dan `MIDTRANS_CLIENT_KEY =abc` (spasi sebelum `=`, seperti `.env` produksi) | `APP_ENV=production APP_DEBUG=false` / `Sintaks .env.baru OK.`; nilai terbaca benar | 0 |
| jalur berisi `/` (`../.env`) | pesan pemakaian | 2 |

## 5. CI (D8) tidak dibahas di sini

Lihat `docs/paket-d/D8-BUKTI-CI.md`.

## 6. Yang TIDAK terbukti

- **cPanel sungguhan**: Apache dan `.htaccess` (uji HTTP memakai `php -S`, jadi `/.env` 403 dan `error_log` 403 tidak teruji), `ea-php82`,
  cPanel Terminal, kuota akun, `mysqldump` MySQL milik hosting (sandbox: klien MariaDB 10.19).
- **PHP 8.2**: sandbox PHP 8.3.6. `composer.lock` mensyaratkan `^8.2`, tetapi vendor `--no-dev` belum di-boot pada 8.2.
- **Pemilik berkas dan izin**: sandbox berjalan sebagai root; bila akun cPanel memiliki pola izin atau pemilik lain (mis. PHP berjalan sebagai
  pengguna berbeda dari yang mengekstrak), normalisasi 775/664 belum teruji.
- **Uji deploy nyata memakai paket dari build bila Composer jatuh ke klon git** (vendor 14.507 berkas, bagian 2.2). Build dist (6.865 berkas)
  di-boot dan dilayani (`php -S`, enam URL publik 200: `/`, `/login`, `/courses`, `/certificate/validate`, `/help-center`,
  `/build/manifest.json`) tetapi tidak dijalankan lewat `deploy-lms.sh`. Skrip memperlakukan zip sebagai kotak hitam sehingga selisih ini
  tidak mengubah logikanya.
- **Windows dan macOS**: `build-release.sh` butuh GNU `find`, `touch -d @epoch`, `sha256sum` (Linux atau WSL).
- **Unggah lewat File Manager**: bagian SOP tentang unggahan dan `sha256sum -c` di server belum pernah dijalankan di cPanel.
- Zip rilis 10 Des tidak ada di repositori, jadi kesetaraan isi dengan zip itu hanya dibandingkan lewat ukuran dan daftar paket (2.4).
