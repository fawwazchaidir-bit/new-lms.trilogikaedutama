# L-16c bagian B: angka sebelum dan sesudah (gambar responsif dan validasi sertifikat)

Diukur di sandbox: Chromium + Playwright, PHP 8.3, MariaDB 10.11, data uji harness-l16 (41 halaman, akun `student1` dan `superadmin`). SEBELUM = `9cdaef5`
(salinan murni, port berbeda), SESUDAH = cabang ini pada DB dan storage yang SAMA. Angka bagian kerangka, formulir, dan identitas ada di `a-angka.md`.
**Diukur ulang pada komit `1d9be47` (kode aplikasi sama dengan `72b77ca`), 2026-12-26**: bobot, audit, selisih piksel desktop, Lighthouse, dan validasi sertifikat; keluaran harness Chromium
lengkap di `e2e-keluaran.txt`, ringkasan audit di `audit-ringkas.json`.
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
Probe umum (audit 41 halaman, 360x640): `<img>` tersembunyi (> 1 KB) yang tetap diunduh **4 -> 0**, total 7.413 KB -> 0 (sebelum: `hero1.png` 2.780 KB, `hero2.png` 2.299, `hero22.png` 1.766, `hero3.jpeg` 568). Di 1440x900: 0 -> 0 (di desktop hero memang tampil). Sisa di kedua sisi hanya logo `TE.png` 499 B di sidebar yang berada di luar layar (17 halaman peserta dan admin; bukan gambar besar). Bobot per jenis (360x640, KB): beranda gambar 2.826 -> 45 (JS 385 dan CSS 164 -> 167 tetap); tentang 3.318 -> 137; masuk 569 -> 0; daftar 1.767 -> 0. Permintaan: beranda 7 -> 6, tentang 9 -> 8, masuk 5 -> 4, daftar 5 -> 4. Bobot DPR 2 dan DPR 3 di 360x640 dan 390x844: sama dengan DPR 1 (HP tidak memilih kandidat WebP karena hero tidak diunduh); desktop DPR 1 (1440x900): 675 / 768 / 258 / 253 KB; DPR 2: 695 / 796 / 267 / 281 KB.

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

**Rangkaian ketiga (build final `1d9be47`, berselang-seling SEBELUM/SESUDAH pada DB yang sama; Lighthouse 13.9.1 seluler, throttling simulasi; mesin dipakai bersamaan oleh proses lain).**

(3a) Empat halaman, 5 putaran per sisi, median [min-maks]:

| Halaman | Skor | LCP simulasi (ms) | TBT (ms) | CLS | Permintaan | Bobot (KiB, run median) |
|---|---|---|---|---|---|---|
| beranda | 98 [74-98] -> **93** [91-98] | 2.193 [2.041-10.140] -> **3.080** [1.966-3.349] | 18 -> 35 | 0 -> 0 | 15 -> 14 | 3.430 -> **654** |
| tentang | 100 [97-100] -> 100 [99-100] | 1.530 [1.530-2.126] -> 1.531 [1.530-1.560] | 12 -> 12 | 0 -> 0 | 12 -> 12 | 3.910 -> **733** |
| masuk | 100 -> 100 | 1.380 [1.380-1.382] -> 1.410 [1.380-1.410] | 2 -> 5 | 0 -> 0 | 7 -> 7 | 778 -> **214** |
| daftar | 100 -> 100 | 1.381 [1.380-1.410] -> 1.380 [1.380-1.410] | 0 -> 0 | 0 -> 0 | 7 -> 7 | 1.975 -> **214** |

(3b) Karena 3a menempatkan beranda SESUDAH lebih buruk pada median (3 dari 5 putaran di mode 3,1-3,3 dtk), beranda diulang 10 putaran per varian, tiga varian berselang-seling:
SEBELUM `9cdaef5`; SESUDAH `1d9be47`; dan eksperimen sementara di luar repo "SESUDAH tanpa D13" (salinan `1d9be47` yang latar hero-nya tanpa `fetchpriority="high"`, `width`, `height`; dihapus sesudah ukur).

| Varian | LCP simulasi tiap putaran (ms) | Median LCP | Skor tiap putaran | Median skor | LCP teramati (tak disimulasi), median |
|---|---|---|---|---|---|
| SEBELUM | 10.082, 10.065, 2.116, 2.115, 2.116, 2.042, 2.116, 2.117, 2.192, 2.191 | 2.117 | 74, 74, 98 x 8 | 98 | 150 ms |
| SESUDAH (final) | 1.966, 1.891, 1.968, 1.966, 1.965, 1.965, 1.966, 1.892, 3.196, 1.967 | **1.966** | 98, 99, 98, 98, 98, 98, 98, 99, 92, 98 | 98 | 140 ms |
| SESUDAH tanpa D13 | 1.971, 1.966, 3.260, 1.966, 1.966, 3.252, 1.969, 1.966, 3.236, 3.233 | 1.970 | 98 x 6, 92 x 4 | 98 | 156 ms |

Digabung (3a + 3b, 15 putaran per sisi untuk SEBELUM dan SESUDAH): SEBELUM median LCP 2.117 ms, rata-rata skor 93,2, **3 putaran di ±10 dtk** (skor 74); SESUDAH median 1.966 ms, rata-rata skor 96,5, **0 putaran di ±10 dtk** tetapi **4 putaran di 3,1-3,3 dtk** (skor 91-93). LCP simulasi beranda bersifat dua mode pada SEBELUM maupun SESUDAH, jadi 5 putaran tidak cukup untuk menyimpulkan arah; 15 putaran menunjukkan SESUDAH tidak lebih lambat pada median dan tanpa ekor 10 dtk. Pada eksperimen 3b, D13 (`fetchpriority="high"` + dimensi pada latar hero) tampak menurunkan frekuensi mode 3,2 dtk (1 dari 10 dibanding 4 dari 10), tetapi 10 putaran per varian belum cukup untuk pasti. LCP yang TERAMATI (bukan simulasi) praktis sama di semua varian (140-156 ms di localhost). Kesimpulan jujur: yang pasti dan dapat diulang adalah **bobot (-81% sampai -89%), jumlah permintaan, dan CLS 0**; skor dan LCP Lighthouse beranda bergantung pada mode simulasi dan beban mesin, bukan jaminan peningkatan.

## Desktop (>= 1024 px) tidak berubah (selisih piksel; 10 halaman x 1440x900, 1280x800, 1024x768; `pixdiff.py`, toleransi 16/255 per kanal)

Halaman tanpa gambar baru (katalog, bantuan, lupa sandi, program, dashboard, profil): **0 piksel beda** di ketiga ukuran. Halaman dengan gambar baru (galat pengodean WebP q85 dan penskalaan peramban pada daerah gambar; tata letak sama):

| Halaman | 1440x900 | 1280x800 | 1024x768 |
|---|---|---|---|
| beranda | 0,018% (MAD 0,093) | 0,021% (0,109) | 0,027% (0,139) |
| tentang | 0,096% (0,218) | 0,113% (0,256) | 0,084% (0,276) |
| masuk | 0,127% (0,621) | 0,135% (0,614) | 0,162% (0,654) |
| daftar | 0,044% (0,536) | 0,046% (0,524) | 0,074% (0,542) |

Toleransi yang didokumentasikan: piksel > 16/255 beda <= 0,2% dan MAD (rata-rata selisih kanal RGB) <= 1. Tangkapan menggulir halaman dulu agar gambar lazy ikut termuat (tanpa itu selisih palsu 3-4% pada tentang). Kualitas WebP q85: SSIM >= 0,972 (foto) dan >= 0,982 (ilustrasi/potongan) terhadap rujukan Lanczos-terkali-alfa.
Audit 41 halaman x 3 ukuran (123 tangkapan; alat `shots.cjs` yang menggulir halaman dulu; topeng derau `+x%` Dashboard Admin dan hitung mundur pembayaran; toleransi 0): **104 identik**, 19 beda = 12 (beranda, tentang, masuk, daftar x 3 ukuran: piksel gambar WebP vs PNG/JPEG; pada toleransi 16/255 hanya 0,018-0,162%, sama dengan tabel di atas), 3 (validasi sertifikat: pratinjau PDF hanya tampil di sisi sesudah), 3 (pembayaran: digit hitung mundur "Sisa waktu" yang tidak tertutup topeng; 30-46 piksel) dan 1 (`pretest` 1024x768: 29 piksel pada ikon radio daftar kelas pada satu putaran paralel; **tiga kali ulang terpisah di kedua sisi: 0 piksel beda**, jadi bingkai animasi sesaat, bukan regresi). Tanpa topeng, `adash` ikut beda 412-740 piksel (angka acak `+x%` di view). Dashboard, profil, katalog, program, kelas, tes, admin lain: 0 piksel.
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

## Harness audit (41 halaman x 5 ukuran; sebelum -> sesudah; diukur ulang pada `1d9be47`)

| Ukuran | `inp<16` | `noname` | `clip` | `<24` | `<44` | doc > layar | galat JS |
|---|---|---|---|---|---|---|---|
| 320x568 | 85 -> **0** | 92 -> **16** | 66 -> 52 (a) | 104 -> 88 | 347 -> 293 | 0 -> 0 | 1 -> 1 (b) |
| 360x640 | 85 -> **0** | 92 -> **16** | 25 -> 18 | 104 -> 88 | 349 -> 296 | 0 -> 0 | 1 -> 1 (b) |
| 390x844 | 85 -> **0** | 92 -> **16** | 12 -> 10 | 104 -> 88 | 352 -> 299 | 0 -> 0 | 1 -> 1 (b) |
| 640x360 | 85 -> **0** | 90 -> **14** | 4 -> 3 | 110 -> 94 | 377 -> 324 | 0 -> 0 | 1 -> 1 (b) |
| 1440x900 | 85 -> 85 (desktop tetap) | 63 -> 10 | 2 -> 2 | 178 -> 177 | 585 -> 584 | 0 -> 0 | 1 -> 1 (b) |

(Tabel ini menggantikan versi sebelum tinjauan yang tadinya ada di berkas ini: `clip` 66 -> 79 dan `<44` 585 -> 567 sudah tidak berlaku sesudah perbaikan D12 dan D9.)
(a) halaman admin yang memang sudah terpotong (Edit Kursus 22 -> 9, Post-Test 13 -> 13, Kurikulum 20 -> 20, Dashboard Admin 5 -> 5, Nilai 2 -> 2, Kursus 1 -> 1, Promo 1 -> 1): tidak bertambah dan Edit Kursus malah berkurang sesudah D12. Penataan admin = L-16d.
(b) `Sortable is not defined` di Kurikulum admin: CDN diblokir di sandbox; sama dengan sebelum.
`clip` di luar halaman admin: hanya satu `div` dekoratif di dashboard peserta (selain hiasan, syarat instruksi 9.2 terpenuhi di lingkup L-16c). `docW <= lebar layar` di 41 halaman x 5 ukuran. `hs` (wadah gulir mendatar) tidak berubah: `text` (tabel lebar, L-16b) dan tabel admin (L-16d).
`noname` sisa 16 di 360x640: 10 di kerangka kelas (`layouts/classroom.blade.php`: tautan kembali di 9 halaman kelas dan tutup toast di halaman "completed"; milik L-16a) dan 6 positif palsu harness (tautan di `<details>` tertutup pada `program` 2, `privasi` 2, `pdf` 2: `innerText` kosong karena `content-visibility`; versi ketat `nonameKetat` = 10).
Bobot per halaman (KB, 360x640): beranda 3.427 -> 650, tentang 3.906 -> 729, masuk 776 -> 211, daftar 1.973 -> 211; halaman lain +2-4 KB (CSS app 164 -> 167 KB: kelas L-16c); validasi sertifikat 590 -> 2.377 (lihat di atas).

## Berkas biner dan build

- 15 WebP: 631,2 KB (batas rancangan <= ~3 MB). `favicon.ico` 1.081 B, `apple-touch-icon.png` 766 B. Gambar bukti (`a-*.jpg`, `b-*.jpg`, 20 berkas, masing-masing <= 150 kB): ±1,4 MB. Riwayat Git bertambah ±2,6 MB biner (15 WebP + ikon + gambar bukti, sebelum pemadatan Git).
- `public/build/assets`: 1.776.984 B -> 1.783.848 B (+6,9 KB). `app-*.css` berhash baru (170,9 KB; gz 25,2 KB); `certificate-validate-*.js` 3,06 KB; `pdf-*.js` 468,56 KB (chunk bersama); `pdf-viewer-*.js` 471 KB -> 3,73 KB; worker tidak berubah (hash sama); `app-*.js`, `lesson-video`, `program-page`, `tracking` tidak berubah. Manifest 10 entri = 10 berkas; build kedua dari `storage/framework/views` kosong tidak mengubah `git status public/build`.

## Tes dan harness

- Tes baru bagian B: `tests/Feature/Mobile/GambarResponsifTest.php` (10 metode sesudah tinjauan) dan `ValidasiSertifikatBundelTest.php` (11 metode). Keduanya diuji dengan mutasi (melepas satu perubahan membuat tesnya gagal): 18 mutasi pada view, JS, `vite.config.js`, dan manifest; 2 mutasi (hapus `devicePixelRatio`, ganti `MAX_PIXELS`) lolos pada percobaan pertama karena kata itu juga ada di komentar, sehingga asersinya diperketat memeriksa KODE.
- `docs/paket-e/harness-l16c/e2e.cjs` kelompok B: lihat angka di dokumen utama.
- Yang TIDAK bisa dibuktikan di sandbox: tabel di awal berkas ini.

Tangkapan layar (kiri sebelum, kanan sesudah; JPEG kualitas ±78, dibuat dari komit `1d9be47`): `b-home-*`, `b-about-*` (atas dan bawah), `b-login-*`, `b-register-*`, `b-sertifikat-*` di 390x844 dan 1440x900, dan `b-sertifikat-kanvas-dpr3-lama-baru.jpg` (perilaku lama disimulasikan dengan kode baru yang DPR-nya dipaksa 1, karena pustaka CDN lama tidak terjangkau dari sandbox: bitmap = ukuran CSS, ditampilkan di layar 3x). Gambar sampul kursus tampak rusak di semua tangkapan karena fixture memakai URL Unsplash yang diblokir sandbox.
