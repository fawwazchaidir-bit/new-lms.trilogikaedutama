# L-16c bagian A: angka sebelum dan sesudah (kerangka umum, formulir, identitas)

Diukur di sandbox: Chromium + Playwright, PHP 8.3, MariaDB 10.11, data uji harness-l16 (41 halaman, akun `student1` dan `superadmin`). SEBELUM = `9cdaef5`
(salinan murni), SESUDAH = cabang ini pada DB dan storage yang SAMA. Angka bagian gambar dan validasi sertifikat ada di dokumen utama PR.
**Tidak terverifikasi di sini (unverified):** Safari iOS, Chrome Android sungguhan, HP fisik, bilah alamat dinamis, zoom-saat-fokus iOS, font produksi.

## Harness audit (41 halaman; jumlah per ukuran layar; sebelum -> sesudah)

| Ukuran | `inp<16` | `noname` | `clip` | `<24` | `<44` | doc > layar | galat JS |
|---|---|---|---|---|---|---|---|
| 320x568 | 85 -> **0** | 92 -> 21 | 66 -> 79 (a) | 104 -> 88 | 347 -> 293 | 0 -> 0 | 1 -> 1 (b) |
| 360x640 | 85 -> **0** | 92 -> 21 | 25 -> 24 | 104 -> 88 | 349 -> 296 | 0 -> 0 | 1 -> 1 (b) |
| 390x844 | 85 -> **0** | 92 -> 21 | 12 -> 11 | 104 -> 88 | 352 -> 299 | 0 -> 0 | 1 -> 1 (b) |
| 640x360 | 85 -> **0** | 90 -> 19 | 4 -> 3 | 110 -> 94 | 377 -> 324 | 0 -> 0 | 1 -> 1 (b) |
| 1440x900 | 85 -> 85 (desktop tetap) | 63 -> 15 | 2 -> 2 | 178 -> 177 | 585 -> 567 | 0 -> 0 | 1 -> 1 (b) |

(a) hanya halaman admin yang MEMANG sudah terpotong (Edit Kursus 22 -> 35, Post-Test 13 -> 14): isian 16 px lebih lebar secara intrinsik di 320 px; di 360 px ke atas tidak bertambah. Perbaikan tata letaknya milik L-16d (baris `flex` tanpa `min-w-0`).
(b) `Sortable is not defined` di Kurikulum admin: CDN diblokir di sandbox; sama dengan sebelum.
`noname` sisa 21 di 360x640: kerangka kelas (12, L-16a), tombol bagikan validasi sertifikat (5, bagian B), empat tautan di `<details>` tertutup (positif palsu harness: `innerText` kosong karena `content-visibility`). `<44` turun terutama karena hamburger, lonceng, dan CTA 44 px; sisanya ikon sosial/logo 40 px (di atas minimum 24 px) dan kolom isian 38-42 px (bukan aksi).

## Butir 1: tinggi layar dan preloader

- Kaskade (Chromium, nilai `100dvh` -> 123 px dan `100vh` -> 456 px ditukar di CSS hasil build, lalu `getComputedStyle`): `h-screen supports-[height:100dvh]:h-[100dvh]` = **123 px (dvh menang)** di layout user, admin, dan app. Bentuk literal instruksi `h-screen h-[100dvh]` = 456 px (vh menang): gagal, karena Tailwind menerbitkan `.h-[100dvh]` SEBELUM `.h-screen`.
- Preloader (ms sejak navigasi, 360x640): normal 691-814 (dulu 704); semua gambar ditahan 5-6 dtk: **707-738** (dulu 5.663); satu gambar ditahan: 689-737 (dulu 5.668); `DOMContentLoaded` tertunda 4 dtk: 2.179 (= 1.500 + 600 + ±80, batas yang dijanjikan); JavaScript mati: `display: none` lewat `<noscript>` (sempat `flex` karena urutan CSS, diperbaiki dan dijaga tes).

## Butir 4: isian >= 16 px

`inp<16` 85 -> 0 di empat ukuran HP. Selektor sederhana di `@layer base` hanya menurunkannya ke 24 (utilitas `text-sm` mengalahkan `select`/`textarea`), maka selektor ditinggikan (`:is(...)` + `:not([hidden])`). Desktop: isian `text-sm` di Edit Kursus tetap **14 px** di 1024, 1280, 1440; di 1023 menjadi 16 px; kotak centang 16x16 tidak berubah.

## Butir 6: dashboard HP (posisi y kartu `#program-aktif` pada layar pertama)

| Layar | Sebelum | Sesudah |
|---|---|---|
| 360x640 | 763 (tak terlihat) | **323** (317 px kartu terlihat) |
| 390x844 | 709 | **301** (543 px terlihat) |
| 640x360 | 514 | **278** |

Tombol "Lanjutkan belajar" kursus pertama: 1527 -> 1091 (360x640), 1381 -> 977 (390x844): **tetap di bawah lipatan** (kartu kursus setinggi ±730 px di HP; memadatkannya menyentuh kotak thumbnail yang dikunci tes L-12; usul S7). Urutan Tab: 15 dari 25 (sama seperti sebelumnya, DOM tidak berubah). Desktop: header 105-391, angka 198-282, tombol 314-358, kartu 531-807, "Lanjutkan belajar" 749-785, Tab 17/27: **identik**.

## Desktop (>= 1024 px) tidak berubah

Selisih piksel (toleransi 0) SEBELUM vs SESUDAH, 41 halaman x 1440x900/1280x800/1024x768 = 123 tangkapan: **120 identik**; 3 beda = halaman pembayaran (hitung mundur "Sisa waktu" berjalan antar pengambilan). Dengan alat repo (`shoot.cjs` + `pixdiff.py`, 1440 dan 1024, 38 tangkapan): 34 identik; 4 beda = angka acak `+x%` Dashboard Admin (2) dan hitung mundur pembayaran (2).

## Tes dan harness

- Tes baru bagian A: `tests/Feature/Mobile/{IdentitasSitus,TinggiLayarDanPreloader,AturanIsianHp,PapanKetikDanAutocomplete,DashboardUrutanHp,TautanAboutNavbar,NamaAksesibelTombolIkon}Test.php` (40 metode); tiap berkas diuji dengan mutasi (melepas satu perubahan membuat tesnya gagal).
- `docs/paket-e/harness-l16c/e2e.cjs` kelompok A: 90 lulus, 0 gagal.
- Tes lama terarah (layout, navbar, dashboard, profil, daftar/masuk, favicon, kewenangan, sertifikat, manifest build): 1208 lulus di MariaDB dan MySQL 8 pada kedua DB. Satu kegagalan `LocaleIndonesiaTest::test_pagination_navigation_is_indonesian` muncul hanya bila tes itu dijalankan tepat sesudah folder `Kewenangan` dalam satu proses; **terbukti sama pada salinan `9cdaef5` tanpa perubahan** (kebocoran status antar tes yang sudah ada, tidak tampak dalam urutan suite penuh).

Tangkapan layar (kiri sebelum, kanan sesudah): `a-dashboard-hp-360x640-sebelum-sesudah.jpg`, `a-dashboard-hp-390x844-sebelum-sesudah.jpg`, `a-masuk-hp-390x844-sebelum-sesudah.jpg`, `a-profil-hp-390x844-sebelum-sesudah.jpg`. Gambar sampul kursus tampak rusak karena fixture memakai URL Unsplash yang diblokir sandbox.
