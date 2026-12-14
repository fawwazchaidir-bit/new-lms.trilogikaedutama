# D7 — Langkah untuk pemilik: mematikan `GET /api/v1/auth`

Dokumen ini untuk **pemilik** (bukan developer). Tidak ada kredensial di sini, dan jangan menempelkan kata sandi atau baris log yang memuatnya ke chat, tiket, atau commit.

## Latar singkat

Alamat lama `GET /api/v1/auth` menerima email dan kata sandi **di dalam URL** (`...?email=...&password=...`). URL seperti itu tercatat di log akses server, jadi kata sandi admin bisa tertulis polos di berkas log. Alamat pengganti `POST /api/v1/auth` sudah ada dan tidak berubah. Rencananya: ukur dulu apakah masih ada yang memakai alamat lama, lalu matikan.

## Yang berubah setelah PR ini di-deploy

| Hal | Perilaku |
|---|---|
| `POST /api/v1/auth` | Tidak berubah sama sekali. |
| `GET /api/v1/auth` (bawaan, `API_AUTH_ALLOW_GET=true`) | Tetap berfungsi seperti sebelumnya, tetapi tiap pemakaian dicatat satu baris `api.auth.get_used` di `storage/logs/laravel.log` (hanya IP dan user agent, **tanpa email, kata sandi, atau URL**) dan responsnya diberi header `Deprecation: true`. |
| `GET /api/v1/auth` dengan `API_AUTH_ALLOW_GET=false` | Dijawab `405` dengan pesan `Gunakan POST`. Kredensial di URL **pada permintaan GET** tidak diproses sama sekali. Bisa dibalik kapan saja dengan mengembalikan ke `true`. |

**Batas yang perlu diketahui:** flag ini hanya menjaga metode `GET`. `POST /api/v1/auth` yang masih membawa `?email=...&password=...` **di URL** (bukan di badan JSON) tetap diterima dan menghasilkan token, baik flag `true` maupun `false`, dan **tidak** ditulis sebagai `api.auth.get_used` (baris itu hanya untuk `GET` dan `HEAD`). Perilaku `POST` memang tidak diubah PR ini, sama seperti sebelumnya. Akibatnya, pemanggil yang "sudah pindah ke POST" tetapi masih menaruh kata sandi di query string tidak terlihat oleh pengukur aplikasi; kata sandinya tetap tertulis di log akses server. Satu-satunya pendeteksinya adalah perintah nomor 2 di bagian A (pola `password=` pada log akses, **semua metode**). Jalankan perintah itu lagi sesudah pemanggil beralih (bagian F), bukan hanya sebelum deploy. Menolak atau mencatat `POST` yang membawa `password` di query string bisa dikerjakan sebagai PR lanjutan terpisah bila ternyata ditemukan.

Tidak ada migrasi. Tidak ada yang perlu dijalankan saat deploy selain pemasangan kode biasa.

## Linimasa

| Kapan | Siapa | Apa |
|---|---|---|
| Sekarang (sebelum atau segera sesudah deploy) | Pemilik | Langkah A (periksa log akses) dan, bila perlu, B. |
| Hari 0 sampai hari 7 sesudah deploy | Pemilik | Langkah C (pantau baris `api.auth.get_used`). Biarkan flag `true`. |
| Hari 7, bila bersih | Pemilik | Langkah D: ubah `API_AUTH_ALLOW_GET=false` di `.env` produksi. |
| Beberapa hari sesudahnya, bila tidak ada keluhan | Developer | PR lanjutan: hapus rute `GET`, penjaganya, dan flag. |

## A. Periksa log akses cPanel (30 hari terakhir)

1. Di cPanel buka **Metrics, lalu Raw Access Logs**. Pastikan opsi arsip log (*Archive log files in your home directory at the end of each stat processing run*) aktif bila tersedia, supaya log lama tersimpan. Unduh berkas log yang HTTPS (SSL) dan yang HTTP, **untuk `lms.trilogikaedutama.id` dan juga untuk domain utama `trilogikaedutama.id`**: folder LMS berada di dalam `public_html` domain utama (lihat `docs/CATATAN-DEPLOY-LMS-20261210.md` bagian 4 nomor 1 dan bagian 6, butir "Struktur hosting yang perlu diketahui auditor"), sehingga pemanggil yang lewat domain utama (alamat berawalan `/lms.trilogikaedutama.id/api/v1/auth`) tercatat di log domain utama, bukan di log `lms.`.
2. Di **Terminal** cPanel, masuk ke folder tempat berkas log berada (biasanya `~/logs`, kadang `~/access-logs`; lokasi tergantung pengaturan hosting, jadi sesuaikan). Jalankan perintah di bawah. Semuanya **hanya menghitung** dan tidak mencetak kata sandi. Tanda `*trilogikaedutama.id*` mencakup log `lms.trilogikaedutama.id`, domain utama, dan subdomain lain (mis. `lsp.`); nama berkas di depan tiap angka menunjukkan asalnya. Abaikan berkas bernama `...bytes_log` (hanya pencacah trafik, selalu 0) dan hasil untuk subdomain yang bukan LMS:

```bash
# 1) Berapa permintaan GET/HEAD ke /api/v1/auth per berkas, lewat jalur apa pun (POST ke alamat itu NORMAL dan tidak dihitung)
zgrep -ciE '"(GET|HEAD) [^ "]*/api/v1/auth([?/ ]|")' *trilogikaedutama.id*

# 2) Berapa baris yang membawa password= di URL, di alamat dan metode apa pun (termasuk POST)
zgrep -ciE '[?&]password=' *trilogikaedutama.id*
```

`zgrep` membaca berkas `.gz` maupun berkas biasa. Pola nomor 1 sengaja tidak mengikat awal alamat (agar jalur lewat domain utama ikut terhitung) dan tidak ikut menghitung alamat lain yang kebetulan berawalan sama, seperti `/api/v1/authors`. Angka `0` di semua berkas LMS berarti bersih. Bila berkas tidak ditemukan, gunakan berkas hasil unduhan Raw Access Logs dan cari lewat editor teks di komputer Anda (cari `/api/v1/auth` dan `password=`), tanpa membagikan hasilnya.

**Urutan penting:** jalankan bagian A **sebelum** uji hidup di bagian C. Uji itu sendiri meninggalkan satu baris `GET /api/v1/auth` di log akses (terhitung oleh perintah nomor 1); bila Anda sudah mengujinya, kurangi satu per uji dari angka di atas. Uji itu tidak membawa `password=`, jadi perintah nomor 2 tidak terpengaruh.

3. Bila ada angka lebih dari 0, lihat **siapa dan kapan** tanpa membuka kata sandinya. Perintah ini menyamarkan **seluruh query string** (semua yang ada sesudah tanda `?`), jadi kata sandi yang mengandung karakter `&` pun tidak bocor sebagian:

```bash
zgrep -hiE '[?&]password=' *trilogikaedutama.id* | sed -E 's/\?[^"]*"/?***"/' | awk '{print $1, $4, $6, $7, $8}'
```

Keluarannya berisi alamat IP, waktu, metode, alamat yang dipanggil (tanpa query), dan kode jawaban. IP itu dipakai untuk mencari tahu pemanggilnya (mis. server web utama, atau seseorang yang membuka alamat itu di peramban). Baris yang `password=`-nya hanya ada di kolom *Referer* (bukan di alamat yang dipanggil) tampil tanpa kode jawaban; itu normal.

4. **Hasil ukur yang sudah ada (12 Des 2026):** tidak ada permintaan ke `/api/v1/auth` dan tidak ada `password=` di log bulan Desember. Langkah ini mengulangi pemeriksaan itu untuk rentang yang lebih panjang (lihat bagian E).

## B. Bila ada `password=` di log

1. Tentukan **admin mana** yang terlibat (dari email di URL; buka berkasnya di komputer sendiri, jangan di tempat bersama).
2. **Ganti kata sandi admin itu sekarang** (menu profil atau Lupa Kata Sandi). Bila kata sandi yang sama dipakai di layanan lain, ganti juga di sana.
3. Token API yang pernah dibuat lewat `GET` tetap ada di tabel `personal_access_tokens` dan **tidak otomatis mati** saat kata sandi diganti. Saat ini tidak ada rute LMS yang memakai token itu, jadi risikonya rendah, tetapi sebaiknya dihapus: minta developer menyiapkan perintah SQL-nya untuk dijalankan di phpMyAdmin setelah backup.
4. Bila pemanggilnya ternyata sistem milik sendiri (mis. web utama), minta pemiliknya mengganti ke `POST` terlebih dahulu (lihat bagian F) sebelum langkah D.
5. Berkas log lama yang memuat kata sandi tetap sensitif: jangan dikirim ke siapa pun. Setelah kata sandi diganti, isinya tidak lagi berbahaya bagi akun itu.

## C. Pantau setelah deploy (selama 7 hari)

**Uji dulu bahwa pengukurnya hidup (sekali, pada hari deploy).** Hasil "0" hanya berarti bersih bila pencatatnya memang bekerja. Baris `api.auth.get_used` ditulis pada tingkat `warning`, jadi **tidak akan tertulis** bila `LOG_LEVEL` di `.env` produksi diatur `error` atau lebih tinggi (`debug`, `info`, `notice`, `warning` aman). Ujinya dengan permintaan `GET` **polos, tanpa email dan tanpa kata sandi sama sekali** (pencatat bekerja sebelum validasi, jadi permintaan kosong pun terukur):

```bash
curl -s -o /dev/null -w '%{http_code}\n' -H 'Accept: application/json' https://lms.trilogikaedutama.id/api/v1/auth
cd ~/public_html/lms.trilogikaedutama.id && grep -h "api.auth.get_used" storage/logs/laravel*.log | tail -1
```

Perintah `curl` harus mencetak `422` (data kosong ditolak validasi; tidak ada kredensial yang diproses). Bila mencetak `405`, flag sudah `false` dan pengukurnya memang tidak aktif. Baris terakhir dari `grep` harus menampilkan waktu barusan dan IP/user agent `curl` Anda. Bila tidak muncul, periksa `LOG_LEVEL` sebelum lanjut.

Uji ini tidak menaruh `password=` di log akses server, tetapi meninggalkan dua jejak milik Anda sendiri: satu baris `GET /api/v1/auth` di log akses (terhitung perintah nomor 1 bagian A) dan satu baris `api.auth.get_used` di `laravel.log`. Itulah **angka dasar** yang dipakai di bawah: jangan dihitung sebagai pemakaian orang lain, dan jangan mengulang uji ini tanpa mencatat bahwa angka dasarnya naik satu.

Folder aplikasi: `~/public_html/lms.trilogikaedutama.id`. Perintah di bawah aman dijalankan kapan saja karena baris `api.auth.get_used` memang tidak memuat kredensial:

```bash
cd ~/public_html/lms.trilogikaedutama.id

# Jumlah pemakaian GET di semua berkas log yang ada. Sekali, segera sesudah uji hidup di atas, CATAT angkanya
# (biasanya 1) sebagai angka dasar. Hari-hari berikutnya angka ini harus tetap sama.
cat storage/logs/laravel*.log | grep -c "api.auth.get_used"

# Jumlah per hari
grep -h "api.auth.get_used" storage/logs/laravel*.log | cut -c2-11 | sort | uniq -c

# 5 pemakaian terakhir (tanggal, IP, user agent)
grep -h "api.auth.get_used" storage/logs/laravel*.log | tail -5
```

Catatan membaca hasilnya:
- Tanda `laravel*.log` mencakup `laravel.log` sekarang dan `laravel-TANGGAL.log` bila nanti log dibuat harian (D10). Perintah hitung memakai `cat ... | grep -c` supaya hasilnya selalu **satu angka**; dengan `grep -c` langsung pada banyak berkas, keluarannya berupa satu baris per berkas. Pesan `No such file` disertai angka `0` berarti belum ada berkas log sama sekali: periksa uji hidup di atas.
- Bila log harian dipakai (D10), berkas lama dihapus otomatis sesudah sekitar 14 hari. Karena itu catat angka dasar dan hitungan harian sepanjang 7 hari, jangan hanya mengandalkan angka di hari terakhir.
- Satu IP paling banyak tercatat 5 kali per menit karena pembatasan laju (`throttle`) berjalan lebih dulu. Cukup membedakan **nol** dari **bukan nol**.
- Baris yang muncul berarti ada pemanggil yang masih memakai alamat lama. Catat IP-nya, cari tahu pemiliknya, dan minta ganti ke `POST`. Hitungan 7 hari mulai dari nol lagi sesudah pemanggil terakhir diganti.

## D. Kriteria dan cara mematikan

**Syarat:** 7 hari berturut-turut sesudah deploy tanpa baris `api.auth.get_used` baru di luar uji hidup Anda sendiri (perintah pertama di bagian C tetap menghasilkan **angka dasar** yang dicatat, tidak bertambah), dan pemeriksaan log akses cPanel (bagian A, diulang pada hari ke-7) juga bersih, dengan memperhitungkan satu baris `GET /api/v1/auth` dari uji hidup Anda sendiri.

**Cara (pemilik):**
1. Ubah di `.env` produksi menjadi `API_AUTH_ALLOW_GET=false`. Pakai prosedur aman yang dipakai pada 10 Des (lihat `docs/CATATAN-DEPLOY-LMS-20261210.md` bagian 5 nomor 5): edit salinan, periksa sintaks, simpan cadangan `.env` asli, baru timpa. Tulis tanpa spasi dan tanpa tanda kutip.
2. Bila Anda pernah menjalankan `php artisan config:cache`, jalankan juga `/usr/local/bin/ea-php82 artisan config:clear` dari folder aplikasi (bila tidak pernah, tidak perlu).
3. Periksa tanpa kredensial apa pun:

```bash
curl -s -i https://lms.trilogikaedutama.id/api/v1/auth | head -n 12
```

Hasil yang benar: `HTTP/... 405`, `Allow: POST`, dan isi `{"status":"error","message":"Gunakan POST"}`.
4. **Pembalikan:** bila ternyata ada sistem yang rusak karena ini, kembalikan menjadi `API_AUTH_ALLOW_GET=true` (dan `config:clear` bila perlu). Perubahan ini tidak menyentuh data.
5. Sesudah dimatikan, GET tidak lagi ditulis ke `laravel.log`. Untuk melihat apakah masih ada yang mencoba, pakai log akses cPanel:

```bash
zgrep -ciE '"(GET|HEAD) [^ "]*/api/v1/auth([?/][^ "]*)? HTTP/[0-9.]+" 405 ' *trilogikaedutama.id*
```

**PR lanjutan (developer):** menghapus rute `GET /api/v1/auth`, penjaga `DeprecatedApiAuthGet`, flag `API_AUTH_ALLOW_GET` (config, `.env.example`, `bootstrap/app.php`), dan tes khusus GET. Sebaiknya baru di-merge setelah flag `false` berjalan beberapa hari tanpa keluhan, karena mengembalikan flag ke `true` cepat dan murah, sedangkan penghapusan butuh deploy. Setelah itu `GET` dijawab `405` bawaan Laravel.

## E. Catatan: rentang ukur baru 12 hari

Pengukuran awal pemilik mencakup HTTPS 30 Nov sampai 12 Des 2026 (20.670 baris) dan HTTP 1 sampai 12 Des 2026 (941 baris), jadi **12 hari, bukan 30**. Pemakaian yang jarang (mis. sebulan sekali, seperti laporan bulanan atau pekerjaan terjadwal di web utama) belum bisa disingkirkan oleh 12 hari itu, dan 7 hari tambahan di bagian C pun tidak menutupnya. Karena itu:
- Jalankan langkah A pada semua log lama yang masih ada (arsip bulanan di `~/logs` bila tersedia).
- Tanyakan ke pengelola web utama dan integrasi lain: apakah ada pekerjaan berkala yang memanggil `/api/v1/auth` dengan `GET`?
- Bila ada pekerjaan bulanan yang mungkin memakainya, tahan langkah D sampai satu siklus penuh terlewati, atau matikan lalu pantau 405 seperti di D nomor 5 dan balikkan bila ada yang rusak.

Yang **tidak** terlihat oleh baris `api.auth.get_used`: permintaan `POST` (termasuk yang membawa kata sandi di query string), permintaan yang ditolak throttle (kode 429) sebelum sampai ke aplikasi, dan permintaan sesudah flag dimatikan. Semuanya tetap terlihat di log akses cPanel.

## F. Cara pemanggil beralih ke `POST`

Isi permintaan sama, hanya pindah dari URL ke badan JSON:

```
POST https://lms.trilogikaedutama.id/api/v1/auth
Content-Type: application/json
Accept: application/json

{"email": "<email admin>", "password": "<kata sandi>"}
```

Jawaban sukses sama (`status: success` dan `token`). Batas laju tetap 5 percobaan per menit per IP, dibagi bersama dengan `GET`.

**Kredensial harus di badan JSON, bukan di alamat.** `POST https://lms.trilogikaedutama.id/api/v1/auth?email=...&password=...` masih diterima aplikasi (lihat "Batas yang perlu diketahui" di atas) dan kata sandinya tetap tertulis di log akses server. Sesudah pemanggil beralih, ulangi perintah nomor 2 bagian A dan pastikan tidak ada `password=` baru.
