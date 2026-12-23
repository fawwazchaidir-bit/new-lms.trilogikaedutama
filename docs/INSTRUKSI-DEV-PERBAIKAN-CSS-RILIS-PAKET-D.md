# Instruksi Developer: Bangun Ulang CSS Sebelum Rilis Paket D

**Tanggal:** 14 Des 2026
**Prioritas:** Wajib sebelum rilis Paket D (langkah 1 checklist rilis). Kecil, ±15 menit.
**Basis:** `main` @ `d19eaa0` (setelah merge PR #14–#21)
**Ukuran:** hanya `public/build/` (1 berkas CSS berganti nama + `manifest.json`), ditambah 1 perbaikan kecil di workflow CI

## 1. Masalah

Hosting cPanel tidak punya Node, jadi server memakai `public/build` yang di-commit. PR #16 (D2) memakai dua kelas Tailwind baru di
`resources/views/livewire/certificate/validate.blade.php`, tetapi bundel CSS tidak dibangun ulang:

| Baris | Kelas | Akibat bila tidak ada di CSS |
|---|---|---|
| 248 | `sm:text-left` | Di layar ≥ 640 px, isi kartu hasil validasi tetap rata tengah |
| 251 | `break-words` | Nama pemegang sertifikat yang panjang tanpa spasi tidak terlipat dan bisa keluar dari kartu |

Fungsinya aman (hanya tampilan), tetapi halaman ini dibuka publik lewat QR di sertifikat BNSP, jadi harus rapi.

## 2. Bukti auditor

Build bersih dari `d19eaa0` (clone baru, `composer install`, `npm ci`, `npm run build`, Node 22, Vite 6, Tailwind 3) dibandingkan dengan bundel yang di-commit:

```
 D public/build/assets/app-CzynUgxe.css
 M public/build/manifest.json
?? public/build/assets/app-Cz4LxOc0.css

selisih aturan CSS (hanya penambahan):
> .break-words{overflow-wrap:break-word}
> .sm\:text-left{text-align:left}
```

Berkas JS (`app-CAiCLEjY.js`, `lesson-video-DNzjldIT.js`, `pdf-viewer-C4jLnPV1.js`, `pdf.worker.min-DRfK9UlP.js`) **tidak berubah**.

## 3. Langkah

Kerjakan di clone bersih atau worktree baru dari `origin/main`, bukan di folder kerja harian.

```bash
git fetch origin
git switch -c perbaikan/css-rilis-paket-d origin/main
composer install                 # WAJIB sebelum build, lihat catatan A
php artisan view:clear           # kosongkan storage/framework/views, lihat catatan B
npm ci
npm run build
git status --porcelain -- public/build
```

**Hasil yang benar:** persis tiga baris di atas (CSS lama `D`, `manifest.json` `M`, CSS baru `??`). Nama berkas CSS baru seharusnya
`app-Cz4LxOc0.css` (sama dengan build auditor). Bila nama berbeda tetapi selisihnya tetap hanya dua aturan di atas, itu masih benar.
Bila ada berkas JS yang ikut berubah, atau ada kelas yang **hilang** dari CSS, berhenti dan cek catatan A/B.

Verifikasi cepat:

```bash
grep -c 'break-words' public/build/assets/app-*.css      # harus 1
grep -c 'pagination' public/build/assets/app-*.css       # tidak penting angkanya; yang penting kelas paginasi lama tidak hilang (lihat A)
```

Lalu commit **hanya** `public/build`, buat PR ke `main`, dan kabari pemilik/auditor:

```bash
git add public/build
git commit -m "build: bangun ulang CSS untuk kelas baru halaman validasi sertifikat (D2)"
git push -u origin perbaikan/css-rilis-paket-d
```

Uji visual (opsional, 2 menit): buka `/certificate/validate`, cari nomor sertifikat dengan nama pemegang panjang. Di layar lebar isi kartu
rata kiri, dan nama terlipat di dalam kartu.

### Catatan A: `vendor/` harus terpasang sebelum build

`tailwind.config.js` memindai view paginasi di `vendor/laravel/framework/...` dan `vendor/livewire/livewire/...`. Tanpa
`composer install`, Tailwind tidak melihat view itu dan **diam-diam membuang** kelas paginasi (mis. `-ml-px`, `focus:z-10`,
`active:bg-gray-100`, `cursor-default`, `dark:text-gray-600`, dst.). Hasilnya: tombol paginasi di panel admin rusak tampilannya.

### Catatan B: `storage/framework/views` ikut dipindai

Tailwind juga memindai view hasil kompilasi di `storage/framework/views`. Folder lokal yang berisi view lama (dari branch lain)
bisa menambah kelas yang tidak dipakai lagi. `php artisan view:clear` sebelum build membuat hasilnya sama dengan build auditor.

## 4. Perbaikan kecil di CI (PR yang sama boleh, atau PR terpisah)

Job `build-check` di `.github/workflows/tests.yml` menjalankan `npm ci` dan `npm run build` **tanpa `composer install`**. Akibat
catatan A, job itu akan selalu melapor "Bundel tidak sinkron" walau bundel sudah benar, sehingga peringatannya tidak bisa dipercaya.
Tambahkan langkah berikut sebelum `npm ci` di job `build-check`:

```yaml
      - name: Pasang PHP (untuk view paginasi di vendor)
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.2'
          coverage: none
          tools: composer:v2

      - name: Pasang dependensi Composer (Tailwind memindai vendor/)
        run: |
          mkdir -p bootstrap/cache
          composer install --no-interaction --prefer-dist --no-progress --no-scripts
```

`--no-scripts` cukup karena build hanya butuh berkas view di `vendor/`, bukan `package:discover`.

## 5. Setelah PR di-merge

1. Auditor menjalankan CI lokal di `main` dan membangun paket rilis dengan `scripts/build-release.sh origin/main --vendor-dari b87a8ee`.
2. Bandingkan `SHA256SUMS` paket auditor dan paket developer untuk `1-app-kode.zip`, `3-public-aset.zip`, `4-htaccess-baru.txt`,
   dan `version.txt` (harus sama). `2-vendor-baru.zip` boleh berbeda bila salah satu build mengambil paket dari klon git (build-release
   mencetak peringatannya).
3. Versi rilis = hash commit merge PR ini. Paket `d19eaa0` yang sudah dikirim ke pemilik tidak dipakai lagi.
