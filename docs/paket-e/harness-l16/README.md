# Harness audit HP (L-16)

Hanya untuk mesin lokal (`APP_ENV=local`, database kosong khusus uji). Jangan pernah dijalankan terhadap produksi.

```bash
export SANDI_UJI="$(openssl rand -hex 12)"        # tidak disimpan di repo
php artisan migrate && php artisan db:seed
php docs/paket-e/harness-l16/seed-l16.php         # mencetak "CERT <uuid>"
PHP_CLI_SERVER_WORKERS=6 php artisan serve &
OUT=/tmp/l16 node docs/paket-e/harness-l16/audit-hp.cjs <uuid>
```

Keluaran: tangkapan layar 360x640 tiap halaman dan `audit.json`. Arti kolom: `clip` = elemen yang terpotong di tepi kanan,
`hs` = wadah yang bergulir mendatar, `<24`/`<44` = target sentuh lebih kecil dari 24/44 px, `inp<16` = kolom isian berhuruf < 16 px
(membuat iPhone memperbesar halaman), `noname` = tombol/tautan ikon tanpa nama aksesibel.
Permintaan ke luar `BASE` diblokir, jadi video YouTube tampak hitam.
