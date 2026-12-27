# Harness L-16b, bagian A: viewer PDF di HP

Harness Chromium (Playwright, emulasi sentuh) untuk butir 4.1 L-16b. Mengukur angka sungguhan dan mencetaknya, bukan hanya lulus/gagal.
**Hanya untuk mesin lokal dengan database khusus uji (`APP_ENV=local`).** Jangan dijalankan terhadap produksi atau staging.

Batas yang jujur: ini Chromium, bukan Safari iOS dan bukan HP fisik. Sentuhan dikirim lewat CDP (`Input.dispatchTouchEvent`, dua titik untuk cubit),
jadi cubit dua jari nyata, kecepatan gestur nyata, tombol Kembali fisik Android (di sini `history.back()` dan `page.goBack()`), bilah alamat yang naik-turun,
dan inset poni iPhone sungguhan **tidak terbukti** (inset hanya dibuktikan PEMAKAIAN `env()`-nya lewat `Emulation.setSafeAreaInsetsOverride`). Font, YouTube, Google,
dan Meta diblokir. Pengujian di perangkat nyata tetap wajib (instruksi L-16, bagian 9).

## Berkas

| Berkas | Fungsi |
|---|---|
| `make-pdf.php` | Pembuat PDF uji (PHP murni, tanpa pustaka): A4, nomor halaman raksasa, teks 12/9/7/5,5/4 pt, garis rambut 0,25 pt, bagan resolusi. PDF hasil tidak dikomit |
| `seed-pdf.php` | Data uji: kursus `kursus-uji-l16b-pdf` (PDF 30 halaman dan PDF 1 halaman) dan dua peserta; menulis `--urls` |
| `e2e-pdf.cjs` | Suite `pdf`, `layar-penuh`, `tablet`, `desktop`, `shots`. Memakai `../harness-l16a/lib.cjs` (login, konteks, pemblokiran jaringan luar) |

## Persiapan dan menjalankan

```bash
export SANDI_UJI="$(openssl rand -hex 12)"        # acak, tidak disimpan di repo; kata sandi kedua akun uji
export SEED_USER_PASSWORD="$SANDI_UJI"
php artisan migrate && php artisan db:seed         # database lokal kosong
php docs/paket-e/harness-l16b/seed-pdf.php . --urls=/tmp/l16b-pdf-urls.json
PHP_CLI_SERVER_WORKERS=6 php artisan serve --port=8000 &

node docs/paket-e/harness-l16b/e2e-pdf.cjs http://127.0.0.1:8000 --urls /tmp/l16b-pdf-urls.json                      # semua suite (sekitar 2 menit)
node docs/paket-e/harness-l16b/e2e-pdf.cjs http://127.0.0.1:8000 --urls /tmp/l16b-pdf-urls.json --suite pdf --sizes 360x640 --verbose
node docs/paket-e/harness-l16b/e2e-pdf.cjs http://127.0.0.1:8000 --urls /tmp/l16b-pdf-urls.json --suite shots --out /tmp/sesudah   # desktop untuk pixdiff
```

`--cepat` melewati pembacaan 30 halaman (sekitar 20 detik). Permintaan PERTAMA berkas PDF ditahan 1,5 detik (seperti jaringan seluler) supaya keadaan "kanvas kosong sebelum PDF selesai digambar" benar-benar tampil dan pergeseran tata letak (CLS) terukur; `--tanpaTunda` mematikannya. Playwright harus dapat di-`require` (mis. `NODE_PATH` ke pemasangan global). Aplikasi harus memakai bundel Vite (`public/build`). Kode keluar 1 bila ada
pemeriksaan gagal; `hasil.json` dan tangkapan layar ditulis ke `--out`.

## Apa yang diperiksa

| Suite | Ukuran | Pemeriksaan (angka diukur) |
|---|---|---|
| `pdf` | 320x568, 360x640, 390x844, 412x915, 640x360, 568x320 | halaman tidak bergeser saat PDF selesai dimuat (CLS <= 0,02; kode dasar 0, tanpa tempat yang dipesan 0,38); tidak ada gulir vertikal bertingkat di dalam kartu; viewer dan semua leluhur bar tanpa overflow (sticky hidup); bar kontrol terlihat di layar pada `scrollY = 0`; **5 dari 5 tombol terjangkau** (`elementFromPoint`); bar PDF tepat di atas bar pelajaran (selisih <= 1 px) dan tidak menyentuhnya; HP miring: bar menempel di dasar layar; tombol >= 44 px tinggi (Previous/Next/Layar penuh >= 44x44, zoom >= 36 lebar); Previous/Next bernama aksesibel; Hand Tool `display: none` pada `pointer: coarse`; dokumen tidak bergeser ke samping; kanvas tajam (bitmap/CSS = min(DPR, 3)); geser kiri/kanan 120 px mengganti halaman, 40 px dan diagonal tidak; geser vertikal menggulir halaman (tidak terkunci) dan tidak mengganti halaman; pindah halaman dari posisi tergulir mengembalikan atas dokumen tepat di bawah header 52 px; cubit (dua titik) ke salah satu `ZOOM_STEPS` dengan render tajam dan kanvas <= `MAX_PIXELS`; di atas 100% `touch-action: pan-x pan-y` dan geser menggeser dokumen tanpa ganti halaman; cubit memperkecil; ketuk dua kali 100% <-> 200% dan dua ketukan terpisah > 350 ms bukan ketuk dua kali; tombol +/-; **jangkar zoom: titik dokumen di bawah jari tetap di tempatnya (selisih <= 6 px) sesudah ketuk dua kali dan sesudah cubit**; klik kanan pada dokumen dicegah; pembaruan Livewire tidak menyentuh akar dan kanvas (bitmap tidak direset ke 300x150 dan masih berisi tulisan); zoom 300% <= 16 MP; 360x640: 30 halaman terbaca hanya dengan 29 geser dan kembali dengan 29 geser; PDF 1 halaman; tanpa galat JS baru |
| `layar-penuh` | 360x640 (lalu 640x360) | lapisan `fixed` 0,0,360,640 z-index 60; tinggi tempat semula dijaga; kanvas sama; gulir latar dikunci, header/menu `aria-hidden`, fokus ke Tutup; tepat satu entri riwayat berpenanda; geser dan ketuk dua kali bekerja di lapisan dan halaman di belakang tidak bergulir; `history.back()` dan `page.goBack()` menutup tanpa keluar dari kelas (dokumen, URL, kanvas sama); posisi gulir dan fokus kembali; tiga kali buka-tutup X tidak menumpuk riwayat; Escape; **tutup beruntun (klik dua kali pada X, tiga Escape sinkron, tiga klik X sinkron) menutup lapisan dan TETAP di halaman kelas tanpa mundur sampai halaman sebelumnya**; diputar ke miring saat terbuka (render ulang, kontainer menggulir sendiri, bar di dasar, petunjuk hilang); inset aman (CDP); muat ulang saat terbuka (penanda basi dibuang); pembaruan Livewire saat terbuka |
| `tablet` | 768x1024 | layar sentuh di bawah lg memakai tata letak HP: bar kontrol menempel, Hand Tool disembunyikan, lima tombol bar terjangkau dan SEMUA >= 44 x 44 px (di bawah 640 px tombol zoom tetap 36 px lebar), dokumen tidak bergeser ke samping |
| `desktop` | 1440x900, 1280x800, 1024x768 | tidak berubah: viewer 85vh, kontainer menggulir sendiri, bar `absolute` di dasar viewer, padding 16 px, Hand Tool ada dan menggeser dokumen dengan mouse, tanpa tombol Layar penuh, Next mengembalikan kontainer ke atas dan window tidak bergulir |
| `shots` | 1440x900, 1280x800, 1024x768 | tangkapan desktop `pdf30`, `pdf30_p2`, `pdf1` ke `<out>/desktop/<ukuran>/<adegan>.png` |

### Desktop sebelum vs sesudah (nol piksel)

Jalankan suite `shots` terhadap server SEBELUM (checkout dasar `15fe595`, DB yang sama) dan SESUDAH, lalu bandingkan dengan `docs/paket-e/harness-l16c/pixdiff.py`
(toleransi 0). Hasil yang diharapkan: 9 dari 9 tangkapan identik.
