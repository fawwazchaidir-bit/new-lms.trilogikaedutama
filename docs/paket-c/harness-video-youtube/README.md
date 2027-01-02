# Harness uji video YouTube (Paket C7)

**Hanya untuk developer**, tidak ikut deploy. YouTube tidak dihubungi: `iframe_api` dan isi iframe disubstitusi oleh stub
di `e2e.cjs` yang meniru kontrak IFrame API yang dipakai aplikasi (`YT.Player(el, {events})`, `YT.PlayerState.ENDED`, `onError`,
callback global `onYouTubeIframeAPIReady`). Stub membuktikan **logika aplikasi**; perilaku YouTube sungguhan tetap wajib
diuji manual (matriks 4 video di `docs/INSTRUKSI-DEV-PAKET-C.md` C7.7).

| Berkas | Fungsi |
|---|---|
| `seed.php` | siswa uji + 3 kursus (YouTube, Vimeo lama, MP4 unggahan) di DB uji `lms_c7` |
| `e2e.cjs` | 34 pemeriksaan Playwright: embed nocookie + origin, ENDED → "Tandai Selesai", Livewire re-render, `YT` ada tetapi `YT.Player` belum siap, kode error 100/101/150/153/lainnya, API diblokir, placeholder data lama, MP4 |

## Menjalankan (dari root repo, DB uji lokal, BUKAN produksi)

```bash
mysql -uroot -e "CREATE DATABASE lms_c7 CHARACTER SET utf8mb4; GRANT ALL ON lms_c7.* TO 'lms'@'127.0.0.1';"
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=lms_c7 DB_USERNAME=lms DB_PASSWORD=lms \
       SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync
php artisan migrate --force && php docs/paket-c/harness-video-youtube/seed.php
cd public && PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8002 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php &
cd ../docs/paket-c/harness-video-youtube && node e2e.cjs        # BASE=http://127.0.0.1:8002 secara bawaan
```

`e2e.cjs` mengosongkan `lesson_progress` di `lms_c7` sebelum tiap skenario (lewat klien `mysql`), jadi jangan diarahkan ke DB lain.
