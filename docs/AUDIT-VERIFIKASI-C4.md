# Verifikasi Perbaikan C4 — `.htaccess`

Yang diaudit: branch `claude/gallant-ritchie-60jv3e`, versi terbaru `b1acdc4`. Commit C4 yang terkait:
- `53c85ce` — perbaikan C4
- `b1acdc4` — tindak lanjut untuk `storage/app/public/.htaccess`

Metode: aplikasi dijalankan di **Apache 2.4 + PHP 8.3** (mod_php), dengan `AllowOverride All` dan `SymLinksIfOwnerMatch` seperti cPanel. Ada dua skenario document root:
- **A:** docroot = folder proyek (`public_html/lms.trilogikaedutama.id`)
- **B:** docroot = `public/` (rekomendasi)

Ke dalam aplikasi ditanam file umpan berisi penanda rahasia:
- `.env`, `.git/config`, `storage/logs/laravel.log`
- `public/error_log`, `public/.user.ini`
- `.php`/`.phtml`/`.svg` di disk publik

Lalu 36 URL dicoba di tiap skenario.

**Status: TERTUTUP. Layak masuk Gelombang 1, dengan 1 tambahan baris (C4-R1).**

## Hasil Uji

| Yang diuji | Skenario A (docroot = proyek) | Skenario B (docroot = public/) |
|---|---|---|
| Halaman aplikasi (`/`, `/courses`, `/login`), aset `build/`, favicon | 200, normal | 200, normal |
| `.env`, `.env.example`, `.git/config` | 403 | 403 / 404 |
| `composer.json/lock`, `phpunit.xml`, `artisan`, `vendor/`, `config/`, `routes/`, `database/` | 404 (dialihkan ke Laravel) | 404 |
| `storage/logs/laravel.log` | 404 | 404 |
| `error_log`, `.user.ini`, `.htaccess` | 403 | 403 |
| Thumbnail di `/storage/...` | 200 | 200 |
| `/storage/shell.php`, `.phtml`, `.svg` | 403 (tidak dieksekusi) | 403 |
| Daftar isi folder (`/storage/`, `/build/`, `/img/`) | 403 | 403 |
| **Fail-closed:** mod_rewrite dimatikan | **Semua 403** | `.env` tetap 403; halaman Laravel 404 (wajar); tidak ada kebocoran |
| Typo lama `mod_rewrite,c` / `</IdModule>` & duplikat `htaccess` | Sudah diperbaiki / dihapus | — |

Tidak ada satu pun penanda rahasia yang muncul di respons.

---

## C4-R1 · Medium — Skenario A memblokir verifikasi SSL cPanel (AutoSSL)

**Bukti:** file verifikasi yang ditaruh cPanel di `docroot/.well-known/acme-challenge/` atau `pki-validation/` dijawab **403**.

**Penyebab:** semua request dialihkan ke `public/`. Folder `.well-known` di sana tidak ada, dan nama `.well-known` cocok dengan aturan "tolak dotfile".

**Risiko:** perpanjangan SSL otomatis bisa gagal, sehingga dalam ±90 hari situs menampilkan peringatan "tidak aman". Ini merusak kepercayaan calon peserta dan bisa mengganggu pembayaran.
- Bila nameserver domain berada di server cPanel yang sama, cPanel bisa memakai verifikasi DNS sebagai cadangan. Tapi jangan diandalkan.

**Perbaikan (sudah diuji, 1 baris):** di `.htaccess` root, tambahkan baris sebelum `RewriteRule ^(.*)$ public/$1 [L]`:
```apache
    # Verifikasi SSL cPanel (AutoSSL/DCV) dilayani langsung dari docroot
    RewriteRule ^\.well-known/(acme-challenge|pki-validation|cpanel-dcv)/[A-Za-z0-9_.-]+$ - [L]
```

Setelah tambalan, hasil uji ulangnya:
- token ACME dan PKI → **200**
- `/.well-known/acme-challenge/../../.env` → 403
- `/.env`, `/.git/config` → 403
- aplikasi dan thumbnail tetap normal

Di skenario B tidak perlu tambalan ini, karena cPanel menaruh file verifikasi di `public/.well-known/` dan file itu terlayani (200).

---

## Catatan Low

1. **File cadangan di `public/` masih bisa diunduh.** Jika seseorang menaruh `backup.sql`, `*.log`, atau `*.zip` di `public/`, file itu terunduh (200). `error_log` sudah diblokir. Saran: perluas blok di `public/.htaccess`:
   ```apache
   <FilesMatch "(?i)(^(error_log|\.user\.ini|php\.ini|\.env.*)$|\.(sql|log|bak|old|swp|zip|tar|gz|7z|rar)$)">
       Require all denied
   </FilesMatch>
   ```
   Aturan operasional: **jangan pernah menyimpan backup di folder web**.
2. **`public/error_log` ikut masuk repository** (249 baris). Isinya path server dan stack trace, tanpa password. Saran:
   - Hapus dari git (`git rm --cached public/error_log`).
   - Tambahkan `error_log` ke `.gitignore`.
   - Kosongkan file tersebut di server.
3. **LiteSpeed.** Banyak hosting cPanel memakai LiteSpeed, bukan Apache. Direktif yang dipakai (`Require`, `FilesMatch`, `RemoveHandler`, `IfModule`) didukung LiteSpeed, tapi tetap **wajib uji langsung di produksi** (daftar URL di bawah).

---

## Uji di Produksi Setelah Deploy (5 menit, dari browser)

Buka satu per satu. Hasil yang benar ada di kolom kanan.

| URL | Harus |
|---|---|
| `https://lms.trilogikaedutama.id/` dan halaman kursus | Tampil normal |
| `https://lms.trilogikaedutama.id/.env` | 403 / 404, **tidak** menampilkan isi |
| `https://lms.trilogikaedutama.id/.git/config` | 403 / 404 |
| `https://lms.trilogikaedutama.id/composer.json` | 404 |
| `https://lms.trilogikaedutama.id/storage/logs/laravel.log` | 404 |
| `https://lms.trilogikaedutama.id/error_log` | 403 / 404 |
| Gambar thumbnail kursus | Tampil |
| cPanel → **SSL/TLS Status** → *Run AutoSSL* | Domain berstatus valid, tanpa error DCV |

Jika `/` menjadi error 500 setelah unggah `.htaccess`, kembalikan file lama (simpan salinannya sebelum mengganti), lalu laporkan ke developer.

**Cek juga di cPanel → Domains:** document root `lms.trilogikaedutama.id` mengarah ke mana. Jika ke folder proyek (skenario A), C4-R1 wajib dipasang. Rekomendasi jangka panjang tetap: arahkan ke `.../public` (skenario B).
