# L-16c bagian A: angka sebelum dan sesudah (kerangka umum, formulir, identitas)

Diukur di sandbox: Chromium + Playwright, PHP 8.3, MariaDB 10.11, data uji harness-l16 (41 halaman, akun `student1` dan `superadmin`). SEBELUM = `9cdaef5`
(salinan murni), SESUDAH = cabang ini pada DB dan storage yang SAMA. **Semua angka di berkas ini diukur ulang pada komit `1d9be47` (kode aplikasi sama dengan
`72b77ca`, build terakhir; komit sesudahnya hanya harness dan dokumen), 2026-12-26, SEBELUM dan SESUDAH dijalankan berurutan pada data yang sama.** Angka gambar dan
validasi sertifikat ada di `b-angka.md`; keluaran harness Chromium di `e2e-keluaran.txt`; ringkasan audit di `audit-ringkas.json`.
**Tidak terverifikasi di sini (unverified):** Safari iOS, Chrome Android sungguhan, HP fisik, bilah alamat dinamis, zoom-saat-fokus iOS, font produksi.

## Harness audit (41 halaman; jumlah per ukuran layar; sebelum -> sesudah)

| Ukuran | `inp<16` | `noname` | `clip` | `<24` | `<44` | doc > layar | galat JS |
|---|---|---|---|---|---|---|---|
| 320x568 | 85 -> **0** | 92 -> 16 | 66 -> 52 (a) | 104 -> 88 | 347 -> 293 | 0 -> 0 | 1 -> 1 (b) |
| 360x640 | 85 -> **0** | 92 -> 16 | 25 -> 18 | 104 -> 88 | 349 -> 296 | 0 -> 0 | 1 -> 1 (b) |
| 390x844 | 85 -> **0** | 92 -> 16 | 12 -> 10 | 104 -> 88 | 352 -> 299 | 0 -> 0 | 1 -> 1 (b) |
| 640x360 | 85 -> **0** | 90 -> 14 | 4 -> 3 | 110 -> 94 | 377 -> 324 | 0 -> 0 | 1 -> 1 (b) |
| 1440x900 | 85 -> 85 (desktop tetap) | 63 -> 10 | 2 -> 2 | 178 -> 177 | 585 -> 584 (c) | 0 -> 0 | 1 -> 1 (b) |

(Angka sesudah = audit ulang 41 halaman x 5 ukuran pada `1d9be47`; satu-satunya selisih dengan putaran sebelumnya: `<44` di 320x568 293, bukan 294. Rincian per halaman: `audit-ringkas.json`.)
(a) Putaran pertama menemukan `clip` 66 -> 79 di 320 px: isian 16 px lebih lebar secara intrinsik dan mendorong formulir admin (Edit Kursus tab Program, Post-Test) melewati tepi kanan. Dibetulkan sesudah tinjauan (reset `fieldset { min-width: 0 }` di bawah lg, `grid-cols-1`, `min-w-0`/`max-w-full` pada dua kontrol): kini 52, di BAWAH keadaan sebelum L-16c (66), dan isian yang melewati layar di 320 dan 360 px = 0. Penataan ulang halaman admin selebihnya tetap milik L-16d.
(b) `Sortable is not defined` di Kurikulum admin: CDN diblokir di sandbox; sama dengan sebelum.
(c) Sebelumnya 567: lonceng notifikasi melebar 40 -> 44 px di desktop (padding tanpa awalan breakpoint, menggeser lencana 2 px bila ada notifikasi belum dibaca). Dikembalikan ke 40 px di desktop; 44 px hanya di bawah lg.
`noname` sisa 16 di 360x640: kerangka kelas (10, L-16a), empat tautan di `<details>` tertutup (positif palsu harness: `innerText` kosong karena `content-visibility`), dan dua tombol ikon Previous/Next viewer PDF di bawah `sm` yang nyata tanpa `aria-label` (milik L-16b, usul S31). `<44` turun terutama karena hamburger, lonceng, dan CTA 44 px; sisanya ikon sosial/logo 40 px (di atas minimum 24 px), tombol "Menu akun" 32 px (usul S21) dan kolom isian 38-42 px (bukan aksi).

## Butir 1: tinggi layar dan preloader

- Kaskade (Chromium, nilai `100dvh` -> 123 px dan `100vh` -> 456 px ditukar di CSS hasil build, lalu `getComputedStyle`): `h-screen supports-[height:100dvh]:h-[100dvh]` = **123 px (dvh menang)** di layout user, admin, dan app. Bentuk literal instruksi `h-screen h-[100dvh]` = 456 px (vh menang): gagal, karena Tailwind menerbitkan `.h-[100dvh]` SEBELUM `.h-screen`.
- Preloader (ms sejak navigasi, 360x640; empat halaman: dashboard peserta, profil, dashboard admin, Edit Kursus admin; `preloader.cjs`): normal **712-748** (dulu 762-869); **semua** gambar ditahan 5 dtk: **702-751** (dulu 5.681-5.716); **satu** gambar ditahan: **693-754** (dulu 5.678-5.707). DCL 92-153 ms; `load` baru terjadi sesudah gambar tertahan datang, preloader sudah hilang jauh sebelumnya. Harness e2e A2 (gambar ditahan 6 dtk): hilang 725 ms (layout user) dan 736 ms (layout admin); `DOMContentLoaded` tertunda 4 dtk: hilang 2.193 ms (user) dan 2.210 ms (admin) = batas 1.500 + 600 ms transisi + ±100 ms; JavaScript mati: `display: none` lewat `<noscript>`.

## Butir 4: isian >= 16 px

`inp<16` 85 -> 0 di empat ukuran HP. Selektor sederhana di `@layer base` hanya menurunkannya ke 24 (utilitas `text-sm` mengalahkan `select`/`textarea`), maka selektor ditinggikan (`:is(...)` + `:not([hidden])`). Desktop: isian `text-sm` di Edit Kursus tetap **14 px** di 1024, 1280, 1440; di 1023 menjadi 16 px; kotak centang 16x16 tidak berubah.

## Butir 6: dashboard HP (layar pertama)

Putaran pertama hanya memakai `order` (kartu "Program aktif" naik ke y=323), tetapi tombol "Lanjutkan belajar" kursus pertama tetap di y=1091 (layar 640): kartu kursus setinggi ±730 px karena thumbnail persegi dikunci `DashboardThumbnailPersegiTest` (L-12). Tinjauan menilai butir 6 belum terpenuhi. Perbaikan: kartu ringkas "Kelas prioritas" khusus HP tepat sesudah sapaan (judul kelas, progres, tombol "Lanjutkan kelas" 44 px; `$nextCourse` yang sama dengan "Langkah berikutnya"; isi lama tidak dihapus).

| Layar | Tombol belajar, sebelum (`9cdaef5`) | Tombol "Lanjutkan kelas" sesudah (y atas-bawah) | Terlihat penuh? | `#program-aktif` sebelum -> sesudah |
|---|---|---|---|---|
| 320x568 | 1583 (tak terlihat) | 499-543 | ya | 799 -> 591 |
| 360x640 | 1527 | **463-507** | **ya** | 763 -> 555 |
| 390x844 | 1381 | 441-485 | ya | 709 -> 533 |
| 640x360 (lanskap) | 994 | 388-432 | tidak (layar hanya 360 px tinggi) | 514 -> 480 |

Tombol "Lanjutkan belajar" per kursus (di kartu "Program aktif") tidak berubah: tetap di bawah lipatan, tetap tepat satu per kursus (dijaga `EnrollmentRenewalWindowTest`). Teks tombol kartu ringkas SENGAJA "Lanjutkan kelas", bukan "Lanjutkan belajar", karena tes lama menghitung frasa itu. Urutan DOM = urutan visual untuk sapaan dan kartu ringkas; tombol aksi dan kotak angka tetap di DOM sebelum "Program aktif" tetapi tampil sesudahnya di HP (dampak urutan Tab: lihat D8 di dokumen utama; tautan "Lewati ke daftar program aktif" tetap pertama). Desktop: kartu ringkas `display: none` (md:hidden); tata letak identik (0 piksel beda di 1440/1280/1024).

## Desktop (>= 1024 px) tidak berubah

Selisih piksel (toleransi 0) SEBELUM vs SESUDAH, 41 halaman x 1440x900/1280x800/1024x768 = 123 tangkapan: **120 identik**; 3 beda = halaman pembayaran (hitung mundur "Sisa waktu" berjalan antar pengambilan). Dengan alat repo (`shoot.cjs` + `pixdiff.py`, 1440 dan 1024, 38 tangkapan): 34 identik; 4 beda = angka acak `+x%` Dashboard Admin (2) dan hitung mundur pembayaran (2).

## Tes dan harness

- Tes baru bagian A: `tests/Feature/Mobile/{IdentitasSitus,TinggiLayarDanPreloader,AturanIsianHp,PapanKetikDanAutocomplete,DashboardUrutanHp,TautanAboutNavbar,NamaAksesibelTombolIkon}Test.php` (47 metode sesudah tinjauan); tiap berkas diuji dengan mutasi (melepas satu perubahan membuat tesnya gagal).
- `docs/paket-e/harness-l16c/e2e.cjs` kelompok A: 102 lulus, 0 gagal (90 sebelum tinjauan; ditambah kartu ringkas, `aria-expanded`, sidebar admin, batas preloader di layout admin).
- Tes lama terarah (layout, navbar, dashboard, profil, daftar/masuk, favicon, kewenangan, sertifikat, manifest build): 1208 lulus di MariaDB dan MySQL 8 pada kedua DB. Satu kegagalan `LocaleIndonesiaTest::test_pagination_navigation_is_indonesian` muncul hanya bila tes itu dijalankan tepat sesudah folder `Kewenangan` dalam satu proses; **terbukti sama pada salinan `9cdaef5` tanpa perubahan** (kebocoran status antar tes yang sudah ada, tidak tampak dalam urutan suite penuh).

Tangkapan layar (kiri sebelum, kanan sesudah; JPEG, tiap berkas <= 150 kB; dibuat dari komit `1d9be47`): dashboard `a-dashboard-hp-360x640-sebelum-sesudah.jpg`, `a-dashboard-hp-390x844-sebelum-sesudah.jpg`, `a-dashboard-desktop-1440x900-sebelum-sesudah.jpg`; Profil `a-profil-hp-390x844-sebelum-sesudah.jpg`, `a-profil-desktop-1440x900-sebelum-sesudah.jpg`; ukuran isian `a-katalog-hp-390x844-sebelum-sesudah.jpg` (14 -> 16 px), `a-validasi-formulir-hp-390x844-sebelum-sesudah.jpg` (12 -> 16 px), `a-admin-edit-kursus-hp-390x844-sebelum-sesudah.jpg` (36 isian 14 -> 16 px). Halaman Masuk ada di `b-login-*`. Isian Profil sudah 16 px sebelum L-16c (usul S30 di dokumen utama): yang berubah di Profil hanya `type="tel"`/`inputmode`/`autocomplete`, yang tidak tampak di tangkapan layar. Gambar sampul kursus tampak rusak karena fixture memakai URL Unsplash yang diblokir sandbox. Kartu "Kelas prioritas" pada data uji menampilkan kursus berprogres 100% (kursus aktif berprogres tertinggi; pemilihan `$nextCourse` yang sama dengan kartu "Langkah berikutnya", bukan logika baru).
