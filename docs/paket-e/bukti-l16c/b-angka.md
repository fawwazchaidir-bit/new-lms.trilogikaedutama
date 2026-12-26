# L-16c bagian B: angka sebelum dan sesudah (gambar responsif dan validasi sertifikat)

Diukur di sandbox: Chromium + Playwright, PHP 8.3, MariaDB 10.11, data uji harness-l16 (41 halaman, akun `student1` dan `superadmin`). SEBELUM = `9cdaef5`
(salinan murni, port berbeda), SESUDAH = cabang ini pada DB dan storage yang SAMA. Angka bagian kerangka, formulir, dan identitas ada di `a-angka.md`.
**Tidak terverifikasi di sini (unverified):** Safari iOS, Chrome Android sungguhan, HP fisik, bobot dengan kompresi server dan `livewire.min.js` produksi, MIME `.webp`/`.ico` di cPanel, font produksi, "baru diminta saat didekati" untuk `loading="lazy"` di jaringan 4G nyata.

## Bobot halaman (byte badan respons asal sendiri, TANPA font dan pihak ketiga; `APP_DEBUG=true` memuat `livewire.js` 350 KB)

| Halaman | HP 360x640 sebelum -> sesudah | Ambang instruksi | Desktop 1440 DPR 1 (sesudah) | Desktop 1440 DPR 2 (sesudah) |
|---|---|---|---|---|
| beranda `/` | 3.427 -> **650 KB** | < 900 | 675 | 695 |
| tentang `/about` | 3.906 -> **729 KB** | < 900 | 768 | 796 |
| masuk `/login` | 776 -> **211 KB** | < 350 | 258 | 267 |
| daftar `/register` | 1.973 -> **211 KB** | < 350 | 253 | 281 |

Bobot sama di 360 dan 390 (DPR 3). Desktop sebelumnya sama dengan HP (3.427/3.906/776/1.973) karena tidak ada srcset. Di produksi `livewire.min.js` (149 KB) menggantikan 350 KB: ±200 KB lebih kecil di beranda dan tentang (perkiraan dari ukuran berkas, **belum diukur** sebagai respons).
Gambar yang diunduh di HP: beranda hanya `bg-hero-multisquare.png` 45 KB; tentang `bg-hero` 45 + `about1-640.webp` 33 + `contact-526.webp` 58; masuk dan daftar: tidak ada gambar.
Probe umum (14 halaman publik/peserta/admin, 360x640): `<img>` tersembunyi yang tetap diunduh **4 -> 0** (sebelum: `hero1.png` 2.781 KB, `hero2.png` 2.300, `hero22.png` 1.766, `hero3.jpeg` 569). Probe 41 halaman x 360x640 dan 1440x900: sama (0 sesudah).

## Pilihan srcset di Chromium (kandidat terkecil dengan lebar >= slot x DPR; kandidat terbesar bila tak ada yang cukup)

| Layar | beranda hero1 | tentang hero2 | masuk hero3 | daftar hero22 |
|---|---|---|---|---|
| 360/390 (DPR 3) | tidak diunduh | tidak diunduh | tidak diunduh | tidak diunduh |
| 1024x768 | 960 (25 KB) | 960 (39) | 960 (47) | 960 (43) |
| 1280x800 | 960 | 960 | 960 | 960 |
| 1440x900 DPR 1 | 960 | 960 | 960 | 960 |
| 1440x900 DPR 2 | 1440 (45) | 1440 (67) | 1024 (56; lebar asli) | 1440 (71) |
| 1920x1080 | 960 | 960 | 1024 | 1440 |

`about1` (di bawah lipatan, semua lebar): 640 di 360, 390 (DPR 3) dan 1440; 960 di 768 (DPR 2). Kotak tampil hero di 1440x900 tidak berubah: 900x672, 900x900, kolom masuk/daftar 672x852.

## Lighthouse seluler (13.9.1, throttling simulasi bawaan, 5 kali, median; font dan pihak ketiga diblokir; server `php -S` tanpa opcache)

| Halaman | Skor | LCP (ms) | TBT (ms) | CLS | Bobot (KiB, run median) |
|---|---|---|---|---|---|
| beranda | 98 -> 98 | 2.045 -> 2.042 | 11 -> 44 | 0 -> 0 | 3.430 -> **654** |
| tentang | 100 -> 100 | 1.531 -> 1.531 | 28 -> 43 | 0 -> 0 | 3.910 -> **733** |
| masuk | 100 -> 100 | 1.380 -> 1.382 | 0 -> 5 | 0 -> 0 | 778 -> **214** |
| daftar | 100 -> 100 | 1.381 -> 1.380 | 0 -> 2 | 0 -> 0 | 1.975 -> **214** |

Pada rangkaian pertama (di atas) median skor dan LCP **tidak berubah**: yang berubah adalah kuota data (-81% beranda, -81% tentang, -72% masuk, -89% daftar). TBT naik beberapa ms pada sampel kecil (rentang lebar, beban mesin bersamaan; masih < 100 ms). Sumber CDN lain (Font Awesome di beranda dan tentang) tetap diblokir pada pengukuran. Angka mutlak bukan angka produksi.

**Koreksi sesudah tinjauan (rangkaian kedua, Lighthouse 13.9.1 seluler, 5 kali, SEBELUM dan SESUDAH dijalankan berselang-seling pada DB yang sama).** Kalimat "LCP tidak berubah" hanya benar untuk median pada satu rangkaian. Pada beranda, LCP simulasi SEBELUM bersifat dua mode: [10.069, 2.137, 10.376, 1.971, 10.293] ms (median 10.069; skor 73, 96, 70, 97, 73), sedangkan SESUDAH [2.503, 1.904, 1.899, 3.189, 3.183] ms (median 2.503; skor 92, 93, 97, 92, 92). Elemen LCP sama di kedua sisi (`bg-hero-multisquare.png`, 45 KB; LCP teramati ±350 ms). Dugaan: `hero1.png` tersembunyi 2,8 MB ikut diunduh dengan prioritas tinggi dan bersaing di model bandwidth simulasi, sehingga sebagian putaran SEBELUM melonjak ±10 dtk; sesudah perubahan permintaan itu hilang. Tentang, masuk, dan daftar: LCP tidak berubah (1.560 -> 1.533; 1.381 -> 1.387; 1.381 -> 1.410). Jadi manfaat LCP beranda lebih besar daripada yang dicatat semula, tetapi angka Lighthouse peka terhadap beban mesin (dua rangkaian berbeda); yang pasti dan dapat diulang adalah bobot (654 / 733 / 214 / 214 KiB) dan CLS 0 di semua halaman. Sesudah tinjauan latar hero diberi `fetchpriority="high"` dan `width`/`height` (D13); skor tidak diukur ulang.

## Desktop (>= 1024 px) tidak berubah (selisih piksel; 10 halaman x 1440x900, 1280x800, 1024x768; `pixdiff.py`, toleransi 16/255 per kanal)

Halaman tanpa gambar baru (katalog, bantuan, lupa sandi, program, dashboard, profil): **0 piksel beda** di ketiga ukuran. Halaman dengan gambar baru (galat pengodean WebP q85 dan penskalaan peramban pada daerah gambar; tata letak sama):

| Halaman | 1440x900 | 1280x800 | 1024x768 |
|---|---|---|---|
| beranda | 0,018% (MAD 0,093) | 0,021% (0,109) | 0,027% (0,139) |
| tentang | 0,096% (0,218) | 0,113% (0,256) | 0,084% (0,276) |
| masuk | 0,127% (0,621) | 0,135% (0,614) | 0,162% (0,654) |
| daftar | 0,044% (0,536) | 0,046% (0,524) | 0,074% (0,542) |

Toleransi yang didokumentasikan: piksel > 16/255 beda <= 0,2% dan MAD (rata-rata selisih kanal RGB) <= 1. Tangkapan menggulir halaman dulu agar gambar lazy ikut termuat (tanpa itu selisih palsu 3-4% pada tentang). Kualitas WebP q85: SSIM >= 0,972 (foto) dan >= 0,982 (ilustrasi/potongan) terhadap rujukan Lanczos-terkali-alfa.
Halaman validasi sertifikat tidak dapat dibandingkan secara adil di sandbox: sebelum, pratinjau tidak pernah tampil (CDN diblokir) sehingga tinggi halaman berbeda; bagian di atas kartu pratinjau identik (bbox selisih mulai y=762 di 1024 dan 1280). **unverified**: pembanding desktop dengan pratinjau berhasil pada kedua sisi.

## Validasi sertifikat (butir 10)

| Ukuran / DPR | Bitmap kanvas | Kotak CSS | Rasio | Catatan |
|---|---|---|---|---|
| 390x844 DPR 3 | 713x504 | 238x168 | **3,00** | sebelum: 1,00 (bitmap = ukuran CSS) |
| 390x844 DPR 2 | 475x336 | 238x168 | **2,00** | |
| 360x640 DPR 1 | 208x147 | 208x147 | 1,00 | |
| 1440x900 DPR 1 | 744x526 | 744x526 | 1,00 | |
| 390x844 DPR 3 diputar ke 844x390 | dirender ulang | 238 -> 692 px | 3,00 | `ResizeObserver` |

- Permintaan ke `cdnjs`/`jsdelivr`/`unpkg`: **0** (sebelum: PDF.js 3.11 dari cdnjs; di sandbox diblokir sehingga pratinjau tidak pernah tampil).
- PDF.js (`pdf-*.js` 468 KB, gz 141 KB) dan worker (1.092 KB) datang dari `/build/assets`, **hanya** saat blok pratinjau muncul: formulir kosong dan hasil nomor mengunduh hanya entri 3 KB. Bobot halaman validasi dengan pratinjau di HP: 590 KB (sebelum; pratinjau gagal di sandbox) -> 2.376 KB (sesudah; berisi PDF.js 468 + worker 1.092 + PDF 266). Di produksi sebelum perubahan, pustaka CDN (`pdf.min.js` 3.11 + worker serupa) + PDF berbobot setara; bedanya kini dari asal sendiri, ber-cache panjang (nama berhash), dan tidak bergantung pada cdnjs.
- Jalur galat: PDF gagal dimuat -> "Pratinjau sertifikat tidak dapat dimuat. Periksa koneksi lalu coba lagi." + tombol "Coba lagi" 44 px; sesudah pemblokiran dicabut, Coba lagi menampilkan pratinjau (713x504). Entri Vite gagal dimuat -> pesan "Muat ulang halaman" (bukan spinner abadi).
- **Bug ditemukan harness dan diperbaiki:** `this.$el` di dalam metode yang dipanggil dari handler anak menunjuk tombol, bukan akar komponen; "Coba lagi" selalu gagal ("getDocument - no url parameter provided"). Akar kini diambil sekali di `init()`.
- Nama aksesibel: `noname` 11 -> 0 di halaman validasi (5 tautan bagikan + 4 sosial footer + hamburger + kembali ke atas; tombol salin sudah ber-`title`); enam tombol bagikan 44x44 (sebelumnya 33x44 gepeng di 360 px) di 320, 360, 390 px; halaman tidak melebar.

## Harness audit (41 halaman x 5 ukuran; sebelum -> sesudah; gabungan bagian A dan B pada build final)

| Ukuran | `inp<16` | `noname` | `clip` | `<24` | `<44` | doc > layar | galat JS |
|---|---|---|---|---|---|---|---|
| 320x568 | 85 -> **0** | 92 -> **16** | 66 -> 79 (a) | 104 -> 88 | 347 -> 293 | 0 -> 0 | 1 -> 1 (b) |
| 360x640 | 85 -> **0** | 92 -> **16** | 25 -> 24 | 104 -> 88 | 349 -> 296 | 0 -> 0 | 1 -> 1 (b) |
| 390x844 | 85 -> **0** | 92 -> **16** | 12 -> 11 | 104 -> 88 | 352 -> 299 | 0 -> 0 | 1 -> 1 (b) |
| 640x360 | 85 -> **0** | 90 -> **14** | 4 -> 3 | 110 -> 94 | 377 -> 324 | 0 -> 0 | 1 -> 1 (b) |
| 1440x900 | 85 -> 85 (desktop tetap) | 63 -> 10 | 2 -> 2 | 178 -> 177 | 585 -> 567 | 0 -> 0 | 1 -> 1 (b) |

(a) hanya halaman admin yang memang sudah terpotong (Edit Kursus 22 -> 35, Post-Test 13 -> 14): isian 16 px lebih lebar secara intrinsik di 320 px; di 360 px ke atas tidak bertambah. Milik L-16d.
(b) `Sortable is not defined` di Kurikulum admin: CDN diblokir di sandbox; sama dengan sebelum.
`noname` sisa 16 di 360x640: 10 di kerangka kelas (`layouts/classroom.blade.php`: tautan kembali di 9 halaman kelas dan tutup toast di halaman "completed"; milik L-16a) dan 6 positif palsu harness (tautan di `<details>` tertutup pada `program` 2, `privasi` 2, `pdf` 2: `innerText` kosong karena `content-visibility`).
Bobot per halaman (KB, 360x640): beranda 3.427 -> 650, tentang 3.906 -> 729, masuk 776 -> 211, daftar 1.973 -> 211; halaman lain +2-4 KB (CSS app +6 KB: kelas L-16c); validasi sertifikat 590 -> 2.376 (lihat di atas).

## Berkas biner dan build

- 15 WebP: 631,2 KB (batas rancangan <= ~3 MB). `favicon.ico` 1.081 B, `apple-touch-icon.png` 766 B. Gambar bukti (`a-*.jpg`, `b-*.jpg`): ±0,9 MB. Riwayat Git bertambah ±1,6 MB biner.
- `public/build/assets`: 1.776.984 B -> 1.783.848 B (+6,9 KB). `app-*.css` berhash baru (170,9 KB; gz 25,2 KB); `certificate-validate-*.js` 3,06 KB; `pdf-*.js` 468,56 KB (chunk bersama); `pdf-viewer-*.js` 471 KB -> 3,73 KB; worker tidak berubah (hash sama); `app-*.js`, `lesson-video`, `program-page`, `tracking` tidak berubah. Manifest 10 entri = 10 berkas; build kedua dari `storage/framework/views` kosong tidak mengubah `git status public/build`.

## Tes dan harness

- Tes baru bagian B: `tests/Feature/Mobile/GambarResponsifTest.php` (8 metode) dan `ValidasiSertifikatBundelTest.php` (9 metode). Keduanya diuji dengan mutasi (melepas satu perubahan membuat tesnya gagal): 18 mutasi pada view, JS, `vite.config.js`, dan manifest; 2 mutasi (hapus `devicePixelRatio`, ganti `MAX_PIXELS`) lolos pada percobaan pertama karena kata itu juga ada di komentar, sehingga asersinya diperketat memeriksa KODE.
- `docs/paket-e/harness-l16c/e2e.cjs` kelompok B: lihat angka di dokumen utama.
- Yang TIDAK bisa dibuktikan di sandbox: tabel di awal berkas ini.

Tangkapan layar (kiri sebelum, kanan sesudah): `b-home-*`, `b-about-*` (atas dan bawah), `b-login-*`, `b-register-*` di 390x844 dan 1440x900, `b-sertifikat-hp-390x844-sebelum-sesudah.jpg`, dan `b-sertifikat-kanvas-dpr3-lama-baru.jpg` (perilaku lama disimulasikan dengan kode baru yang DPR-nya dipaksa 1, karena pustaka CDN lama tidak terjangkau dari sandbox: bitmap = ukuran CSS, ditampilkan di layar 3x).
