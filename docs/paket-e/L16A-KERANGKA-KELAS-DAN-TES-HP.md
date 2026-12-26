# L-16a: kerangka kelas dan tes nyaman di HP (Android dan iOS)

Basis: `main` @ `826df75`. Cabang kerja: L-16a (satu PR, judul diawali `L-16a:`). Sumber tugas: instruksi L-16 bagian 3 ("L-16a"), aturan umum bagian 2,
daftar fitur bagian 8, pengujian bagian 9, keputusan bagian 11. **Tanpa migrasi, tanpa perubahan PHP (`app/` 0 byte), tanpa JS baru
(`resources/js` 0 byte), tanpa perubahan aturan nilai, akses, harga, atau pembayaran. Tidak ada tes lama yang berubah. Tidak di-deploy.**

## 1. Ringkasan

Ruang kelas dan tes memakai kerangka desktop yang dikecilkan: halaman terkunci setinggi layar (`h-full overflow-hidden`), area gulir di dalam
kartu, header 64 px, baris "Menu Materi" terpisah, padding ganda. Saat tes berjalan di layar 360x640 ruang baca soal tinggal 315 px.

Perubahan (semuanya di bawah `lg` = 1024 px; dari `lg` ke atas kerangka lama dipertahankan):

1. **Kerangka (3.1).** Di HP dokumen yang bergulir, bukan kotak di dalam kartu. Header satu baris 52 px `sticky top-0` (kembali, judul pelajaran
   + modul, tombol **Materi**, akun). Video selebar layar. Kartu isi tanpa bingkai, sudut, dan padding ganda. `viewport-fit=cover` dan
   `env(safe-area-inset-*)` untuk iPhone berponi.
2. **Menu Materi (3.2).** Tetap panel geser dari kiri; di HP menjadi dialog: fokus masuk dan terjebak di panel, gulir latar dikunci, gulir otomatis ke
   pelajaran aktif, tutup lewat latar, tombol X 44 px ber-`aria-label`, dan Escape. Isinya utuh.
3. **Bar navigasi pelajaran (3.3).** Sebelumnya, Mark Complete, Berikutnya menempel di bawah layar (48 px). ELEMEN YANG SAMA, hanya diatur ulang CSS.
4. **Layar miring (3.4).** Header dan bar bawah tidak menempel; video dibatasi tinggi layar dengan rasio 16:9 terjaga dan terlihat utuh setelah
   digulir ke video. Hanya CSS; iframe tidak dirender ulang saat layar diputar.
5. **Pre-Test, Post-Test, Kuis (3.5).** Bulatan tidak gepeng (juga di desktop), daftar pilihan tidak menjorok, pilihan 48 px dan 16 px, sentuhan
   langsung tampak terpilih, bar waktu satu baris tepat di bawah header (sisa waktu + jumlah terjawab), bar kirim menempel di dasar tanpa celah,
   gulir ke soal 1 setelah "Mulai" (bukan saat dimuat ulang), konfirmasi kirim menyebut jumlah soal kosong, perbandingan hasil satu kolom di layar
   sempit, timer kuis menjadi bar (tidak lagi menutupi menu akun), dan judul layar awal kuis tidak lagi "0 pertanyaan".

Hasil utama di 360x640 (diukur, Chromium dengan emulasi sentuh): ruang baca soal **315 -> 467 px** (target >= 440), lebar pilihan jawaban
**228 -> 302 px**, lebar video **294 -> 360 px**, header **64 px statis -> 52 px sticky**, kotak gulir di dalam kartu **1 -> 0**, status terpilih
**1568 ms -> 2 ms** pada jaringan yang ditunda 1500 ms, tes 12 soal selesai dengan sentuhan saja (12/12 terjawab, 0 sentuhan tertutup bar), dan layar
terkunci 65 detik NYATA: sisa waktu benar (selisih 0 sampai 1 detik) dan jawaban utuh. Desktop (1024, 1280, 1440): 66 dari 84 tangkapan identik 0 piksel;
18 sisanya adalah enam halaman dengan perbaikan yang disengaja (bagian 6).

Satu hal yang tidak sama dengan bunyi instruksi: "pengiriman tetap diizinkan seperti sekarang" pada soal kosong. Server MENOLAK kirim bila ada soal kosong dan waktu masih ada (dan tes lama mengunci perilaku itu), jadi perilaku server TIDAK diubah; yang dikerjakan hanya konfirmasi yang menyebut jumlah soal kosong dan syarat sebenarnya ("9 soal belum dijawab. Selama waktu masih ada, tes baru bisa dikirim setelah semua soal terjawab.", bukan lagi ajakan "Yakin ingin submit?" untuk pengiriman yang pasti ditolak) dan pesan penolakan yang terlihat (usul S2, S5, dan S14, bagian 5).

Sesudah tinjauan dan audit mutasi (bagian 15): kuis berjalan di 320x568 tidak lagi melebarkan halaman 16 px; perbandingan hasil satu kolom sampai 479 px; fokus papan ketik dan gulir otomatis tidak berhenti di balik bar yang menempel; peran dialog menu materi pada elemen yang sah; semua kontrol panel >= 44 px; tiga mutan yang lolos dari tes PHPUnit dan delapan yang lolos dari harness kini punya penjaga.

## 2. Kriteria "Selesai bila" (sebelum -> sesudah)

Semua angka diukur di Chromium (Playwright, `isMobile` + `hasTouch`) pada data uji lokal. "Sebelum" = `826df75`; "sesudah" = cabang ini. Skrip dan
cara mengulang: `docs/paket-e/harness-l16a/README.md`.

| Kriteria instruksi | Ukuran | Sebelum | Sesudah | Target |
|---|---|---|---|---|
| Ruang baca soal (atas bar kirim - bawah bar waktu, kedua bar menempel) | 360x640 | **315 px** | **467 px** | >= 440 px |
| | 320x568 | 219 px | 395 px | |
| | 390x844 | 519 px | 671 px | |
| | 640x360 (miring) | 16 px | 320 px | |
| Hanya SATU area gulir vertikal | 360x640 (pelajaran dan tes) | dokumen terkunci; 1 kotak gulir di dalam kartu (484 px) | dokumen = 1; kotak bersarang = **0** | satu |
| Leluhur tombol selesai yang `overflow` hidden/auto (membuat `sticky` mati) | 360x640 | 6 | **0** | 0 |
| Tes 30 menit dikerjakan satu tangan sampai terkirim | 360x640 | soal 1 tertutup bar waktu setelah Mulai | Post-Test 12 soal: **12/12 terjawab hanya dengan sentuhan, 0 dari 13 sentuhan tertutup bar**, kirim berhasil, hasil tampil | bisa |
| Layar terkunci 65 detik NYATA lalu dibuka: sisa waktu benar | 360x640 | benar (selisih 0 dtk; lihat D9) | Post-Test tampil 28:45 seharusnya 28:44 (selisih **1 dtk**); Pre-Test 28:44 vs 28:44 (**0 dtk**); kuis 08:43 vs 08:43 (**0 dtk**) (lari akhir; lari sebelum tindak lanjut: 0, 1, 0 dtk) | benar |
| ... jawaban utuh | 360x640 | utuh | 3/12 -> 3/12 (Post dan Pre), 3/5 -> 3/5 (kuis); sesudah muat ulang tetap 3 (tersimpan di server) | utuh |
| Desktop (>= 1024) tidak berubah | 1440x900, 1280x800, 1024x768 | - | 66/84 tangkapan identik 0 piksel; 18 beda = 6 halaman, semuanya perbaikan yang disengaja; semua rect kunci identik | tidak berubah |

Angka pendukung (360x640, kecuali disebut lain):

| Hal | Sebelum | Sesudah |
|---|---|---|
| Lebar pilihan jawaban | 228 px (320: 188, 390: 258) | 302 px (320: 262, 390: 332) |
| Tinggi pilihan / teks pilihan | 66-86 px / 14 px | >= 48 px (diukur 86 px untuk 3 baris) / 16 px |
| Bulatan pilihan | 10,4 x 20 (gepeng) | 20 x 20 |
| Panjang gulir 12 soal (Post-Test / Pre-Test) | 8041 / 8031 px | 7375 / 7395 px (naik dari tinggi 48 px dan teks 16 px yang wajib) |
| Bar waktu | 56 px, tidak memuat jumlah terjawab | 40 px, menempel TEPAT di bawah header (atas bar = bawah header = 52), memuat "28:58 3/12 terjawab" |
| Bar kirim: celah di bawahnya | 33 px | **0** (bawah bar = 640 = dasar layar) |
| Setelah "Mulai" | soal 1 tertutup bar waktu (kartu y=137, bar 155-211, gulir area bersarang 192-198) | kartu soal 1 di y=108, di bawah bar waktu (bawah 92), `scrollY` 98 (Post) / 118 (Pre) |
| Muat ulang di tengah tes | - | `scrollY` tetap 0 (tidak dipaksa ke soal 1); setelah digulir 1800 lalu dimuat ulang tetap 1800 |
| Status terpilih setelah disentuh (jaringan ditunda 1500 ms) | 1568 ms | 2 ms (Post) dan 3 ms (Pre) |
| Dialog konfirmasi kirim | "Yakin ingin submit? ..." | "9 soal belum dijawab. Selama waktu masih ada, tes baru bisa dikirim setelah semua soal terjawab." (jumlah dari server; semua terjawab: kalimat lama utuh) |
| Perbandingan hasil (3 kotak) | 3 kolom, 70,7 px per kotak | 1 kolom, 278 px per kotak (< 480 px); 3 kolom dari 480 px (di 412 px dengan 3 kolom tiap kotak 99 px dan angka "41.7%" 87 px meluber dari kotaknya) |
| Kuis berjalan, lebar dokumen (instruksi 9.2: tidak melebihi layar) | 320 (tombol terpotong di kotak gulir bersarang) | 320 di kelima soal di 320x568, 360x640, 390x844 (sempat 336 pada kode L-16a sebelum tinjauan: Sebelumnya 162 + Selanjutnya 157 = 319 px dalam 288 px) |
| Fokus papan ketik pada pilihan (Tab maju dan mundur, 30 pilihan) | tertutup bar kirim 8 dari 30 di 360x640 (kontrol: gulir-margin dimatikan = 8 maju, 14 mundur) | 0 dari 60 perhentian tertutup, juga saat pesan galat penolakan membuat bar kirim 109 px |
| Kotak nomor kuis aktif sesudah "Selanjutnya" | y -2..42 di balik header 52 px dan bar waktu (92 px) | y 106..150, di bawah kedua bar |
| Kontrol di panel Menu Materi di bawah 44 px (360x640) | 4 (Perpanjang Akses 105x15, tiga header modul 36 px) | 0 dari 21-25 kontrol |
| Timer kuis | `fixed top-4 right-4`, menutupi menu akun | bar 40 px menempel di bawah header, tidak menutupi apa pun; desktop tetap kartu melayang |
| Judul layar awal kuis | "0 pertanyaan" (isi: "5 pertanyaan") | "5 pertanyaan" di judul dan isi |
| Header | 64 px, statis | 52 px, `sticky`; tetap di y=0 setelah halaman digulir |
| Bar navigasi pelajaran | tidak ada ("Next Lesson" terpotong di dasar kartu) | `[0, 575, 360, 65]`, bawah = 640 di awal, tengah, dan akhir gulir; tombol 48 px |
| Tombol X menu | 28 x 28 px tanpa label | 44 x 44 px, `aria-label="Tutup menu materi"` |
| Menu terbuka: pelajaran aktif | tidak terlihat | di tengah daftar (selisih -0,5 px dari tengah), fokus masuk ke panel, 48 kali Tab tidak ada yang keluar, gulir latar terkunci |
| Layar miring 640x360: video | 574 x 323, terlihat 63% | 608 x 342 (rasio 1,778), terlihat **100%** setelah digulir ke video; 568x320: 536 x 301,5, 100% |
| Putar layar 360x640 <-> 640x360 empat kali | - | simpul iframe dan video sama, 0 mutasi anak pembungkus, 0 permintaan Livewire, 0 navigasi bingkai |

Tangkapan layar sebelum dan sesudah (kiri = `826df75`, kanan = cabang ini): `docs/paket-e/bukti-l16a/`.

| Berkas | Isi |
|---|---|
| `pelajaran-video-360-sebelum-sesudah.jpg`, `pelajaran-390-...`, `pelajaran-1440-...` | halaman video di 360, 390, dan 1440 px (1440 identik) |
| `pelajaran-bar-360-...` | materi teks digulir: header dan bar navigasi menempel |
| `menu-materi-360-...` | menu materi terbuka: pelajaran aktif di tengah daftar, tombol X 44 px |
| `video-miring-640x360-...` | layar miring |
| `tes-berjalan-360-...` | tes berjalan digulir ke tengah: header, bar waktu, bar kirim |
| `tes-setelah-mulai-360-...` | sesudah menekan "Mulai": soal 1 terlihat, tidak tertutup bar waktu |
| `tes-miring-640x360-...` | tes di layar miring |
| `tes-berjalan-1440-...` | tes berjalan di desktop (bulatan pilihan kini bundar) |
| `kuis-awal-360-...`, `kuis-berjalan-360-...` | "0 pertanyaan" -> "5 pertanyaan"; timer kuis menjadi bar |
| `hasil-perbandingan-360-...` | perbandingan hasil satu kolom |
| `kuis-navigasi-320-sesudah.jpg` | (hanya sesudah, tindak lanjut) kuis berjalan di 320x568: Sebelumnya dan Selanjutnya di dalam layar (sebelumnya melebar 16 px) |
| `menu-materi-lengkap-360-sesudah.jpg` | (hanya sesudah) panel menu dengan "Perpanjang Akses" 44 px dan header modul 44 px |
| `hasil-perbandingan-412-sesudah.jpg` | (hanya sesudah) perbandingan hasil satu kolom di 412 px; angka tidak meluber |

## 3. Perubahan per berkas

| Berkas | Isi |
|---|---|
| `resources/views/layouts/classroom.blade.php` | pola `lg:`, `viewport-fit=cover`, header 52 px sticky, tombol Materi, nama pengguna `sr-only` di HP, pesan flash `fixed` di bawah `lg` |
| `resources/views/livewire/classroom/show.blade.php` | rantai pembungkus, panel menu (dialog), judul header lewat `@section`, video selebar layar, bar navigasi, safe area |
| `resources/views/livewire/classroom/{pre-test,post-test,quiz}-player.blade.php` | bagian 3.5 |
| `resources/css/app.css` | `--kelas-header`, `.kelas-wadah`, aturan layar miring (`body .kelas-header/.kelas-bar-bawah/.kelas-video`), `.opsi-dipilih/.opsi-lain` |
| `public/build/` | dibangun ulang (hanya CSS dan manifest) |
| `tests/Feature/Kelas/*` | 5 berkas tes baru + 1 konsern (bagian 8) |
| `docs/paket-e/harness-l16a/`, `docs/paket-e/bukti-l16a/` | harness Chromium dan bukti |

Perubahan tindak lanjut tinjauan (bagian 15) menyentuh berkas yang sama: `quiz-player` (baris navigasi, scroll-margin), `pre-test-player` dan `post-test-player` (teks konfirmasi, scroll-margin, grid hasil), `show.blade.php` (peran dialog, target sentuh panel, wilayah gulir materi teks), `layouts/classroom.blade.php` (`aria-haspopup`).

Tidak diubah: `app/**`, `resources/js/**`, `routes/`, `config/`, `database/`, `composer.*`, `phpunit.xml`, `.github`, `layouts/{app,user,admin}`,
`submission-form.blade.php`, kode uang D3, `Enrollment.php`, FMS, semua tes lama.

## 4. Keputusan (D1-D23) dan buktinya

(A) = pelaksana A, (B) = pelaksana B, (T) = tindak lanjut tinjauan dan audit mutasi (bagian 15).

| # | Keputusan | Alasan dan bukti |
|---|---|---|
| D1 | Pola `lg:h-full lg:overflow-hidden` MENGGANTIKAN `h-full overflow-hidden` pada `html`, `body`, pembungkus, `main`, akar komponen, dan rantai pembungkus. Tinggi minimum pembungkus di bawah `lg` memakai SATU kelas CSS `kelas-wadah` (`min-height: 100vh` lalu `100dvh`), bukan dua utilitas. | Di bawah `lg` dokumen harus bergulir agar header dan bar bawah bisa `sticky`. Di CSS hasil build `min-h-screen` terbit SESUDAH `min-h-[100dvh]`, jadi `vh` menang bila keduanya dipasang; dijaga tes (`test_pembungkus_tidak_memasang_min_h_screen_bersama_min_h_dvh`). Terukur: leluhur tombol selesai yang overflow 6 -> 0; `html` dan `body` `overflow: visible` di 360 px. |
| D2 | Header HP 52 px `sticky top-0 z-30`: kembali (44 px), judul pelajaran + modul (dua baris, dipotong rapi), tombol Materi (>= 44 px), akun (inisial; nama `sr-only`). Judul dikirim dari komponen lewat `@section('judul-kelas')` dan `@section('subjudul-kelas')`; baris "Menu Materi" dihapus. | Livewire meneruskan `@section` komponen ke layout, jadi tanpa PHP. `@section` berisi `null` membuka penyangga keluaran Blade yang tidak pernah ditutup, jadi nilainya dipaksa string. `judul_panjang` tetap satu baris 52 px. |
| D3 | Menu Materi: panel geser tetap; di HP dialog (`role`, `aria-modal`, `aria-label`) dengan `x-trap.noscroll.inert` dari plugin Focus bawaan Livewire 3.7.3 (Alpine 3.15.3), `:inert` saat tertutup, `aria-current="page"` pada tautan aktif, `gulirKeAktif()` menghitung selisih rect lalu menyetel `scrollTop` daftar (bukan `scrollIntoView`, yang ikut menggulir halaman), Escape, X 44 px, fokus dikembalikan eksplisit ke `#tombol-materi`. | iOS tidak memfokuskan tombol saat disentuh, jadi `x-trap` saja tidak cukup untuk mengembalikan fokus. Terukur di 320, 360, 390 px: selisih pelajaran aktif dari tengah -0,5 px; kunci latar (`scrollY` 60 -> 60 setelah roda); 48 penekanan Tab, 0 keluar panel; Escape, latar, dan X menutup; diperbesar ke 1100 px saat terbuka melepas kunci. |
| D4 | Bar navigasi: `[data-bar-pelajaran]` (anak langsung kolom pelajaran) menjadi bar `sticky bottom-0` di bawah `lg`. Pembungkus perantara (baris judul, kolom kanan, baris navigasi) `display: contents`; tiga kontrol diurutkan dengan `order`. Elemennya SAMA, tanpa salinan. | `sticky` hanya bekerja relatif terhadap leluhur langsungnya; ketiga kontrol ada di dua pembungkus berbeda. `display: contents` menjadikan bar kotak penampung tanpa memindah DOM, sehingga regex tag `MarkCompleteButtonTest` dan komponen `lessonVideo` tidak terpecah. Mark Complete, Sebelumnya, Berikutnya masing-masing tepat 1 elemen pada 7 jenis halaman x 3 ukuran; tidak ada bar di halaman tes. |
| D5 | HP miring (`orientation: landscape`, `max-height: 500px`, `max-width: 1023px`): header dan bar bawah `position: static`, video `width: min(100%, calc(100dvh * 16 / 9))`, `max-height: 100dvh`, di tengah. Aturan di AKHIR `app.css`, di luar `@layer`, dengan awalan `body`. | `max-height` pada elemen ber-`aspect-ratio` yang lebarnya tetap 100% merusak rasio, jadi rasio dijaga lewat lebar. Utilitas bervarian (`max-lg:sticky`) terbit sesudah CSS biasa di berkas hasil build, jadi urutan saja tidak cukup; awalan `body` menaikkan spesifisitas (diukur: tanpa awalan, bar tetap sticky di 640x360). Bar 65 px menutupi 18% layar 360 px dan tepi bawah video, jadi ikut tidak sticky (S6). |
| D6 | Status terpilih seketika lewat state Alpine KONSTAN di akar pemutar (`p: {soalId: opsiId}`); tombol memakai `data-q`, `data-o`, `@click`, `:class="kelas($el)"`; hook `$wire.$hook('commit')` membuang entri saat `selectOption` DIBALAS server (berhasil atau gagal). `wire:click`, `$answers` di server, dan simpan otomatis tidak berubah. | `wire:loading` ditolak: ia baru menyala saat komit DIKIRIM dan Livewire menunda komit baru selama komit lain berjalan, sehingga pada jaringan lambat saat poll `saveAnswers` 5 detik berjalan statusnya tertunda 1,8-2,2 detik (diukur pada rancangan). Terukur: 1568 ms -> 2 ms; ganti jawaban: pilihan lama langsung netral; tanpa kedipan saat peralihan dari kelas optimistis ke kelas dari server (pemantau mutasi pada dua pilihan). Pre/Post-Test tidak punya antrean luring (hanya kuis), jadi tidak ada yang terganggu. |
| D7 | Bar waktu satu baris 40 px, `sticky top-[var(--kelas-header)]`, pada ELEMEN BAR YANG SAMA (tetap membawa `wire:poll.30s` dan `wire:poll.5s` dan `x-data` pewaktu berisi nilai server). Memuat "n/total terjawab" dari `$answers` server. Tes tanpa batas waktu tetap tanpa bar waktu. Bar kirim `sticky bottom-0 z-20`, `-mx-4 -mb-4`, padding area aman. | `x-data` pewaktu berisi nilai server dan berubah tiap poll 30 detik: itu sinkronisasi server yang TIDAK boleh diubah dan tidak diubah. Teks "x/y soal dijawab" di bar kirim dijaga `PreTestBankSoalTest`. Terukur: bar `[0,52,360,40]`, bar kirim `[0,559,360,81]` (bawah 640). |
| D8 | Gulir ke soal 1 setelah "Mulai" TANPA PHP: akar membawa `mulai: false`, tombol Mulai menambah `@click="mulai = true"`, daftar soal aktif diberi `wire:key="soal-aktif"` dan `x-init` yang menggulir hanya bila `mulai` dan `window.innerWidth < 1024`. Jarak gulir `scroll-mt` memperhitungkan ada tidaknya bar waktu. | `wire:key` membuat daftar selalu elemen BARU saat muncul lewat morph, jadi `x-init` hanya berjalan pada transisi itu; muat ulang di tengah tes membuat akar baru dengan `mulai` false (tidak ada gulir paksa). `dispatch` dari PHP datang sebelum morph dan menyentuh komponen yang dikunci tes; ditolak. |
| D9 | Timer Pre/Post-Test dan kuis TIDAK diubah: tidak ada perbaikan klien untuk layar terkunci. | Sudah berbasis tenggat absolut (`deadline = Date.now() + sisa`, `tick` dari `deadline`, `visibilitychange`) dan nilai server meresinkron tiap poll 30 detik. Kriteria instruksi ("layar terkunci 1 menit lalu dibuka: sisa waktu benar dan jawaban utuh") dibuktikan dengan membekukan SELURUH JS 65 detik NYATA (CDP `Debugger.pause`, jam dinding dan jam server jalan), lalu `visibilitychange`: selisih 1, 0, dan 0 detik untuk Post-Test, Pre-Test, kuis pada lari akhir (0, 1, 0 pada lari sebelum tindak lanjut; selisih <= 1 detik adalah pembulatan `ceil` pada pembacaan); detak selama kunci 2 (hitung-mundur naif akan salah 63 detik). Sama pada kode sebelumnya (28:46 -> 27:41, selisih 0). |
| D10 | Timer kuis: SATU elemen, dua tampilan. Dipindah ke blok kuis aktif (agar membaca `answeredCount` dan `totalQuestions`). Di bawah `lg` bar 40 px sticky berisi waktu dan "n/N terjawab"; dari `lg` kartu melayang lama. Hanya bila kuis berbatas waktu. Kartu kuis di HP tanpa bingkai, sudut, bayangan, latar, dan padding ganda. | `fixed top-4 right-4` menutupi menu akun di HP (T5). Hitung mundur dan antrean luring tidak diubah; elemen ini hanya membaca `remainingTime` dan `formatTime` dari akar. `tabular-nums` dibatasi `max-lg:` karena mengubah lebar kartu desktop 3 px. |
| D11 | "0 pertanyaan": satu variabel `$jumlahSoal` (`count($questions)` bila ada, selain itu `quizQuestionCount()` seperti baris layar awal) dipakai di judul dan isi. | `$questions` baru dimuat sesudah kuis dimulai. Saat percobaan berjalan memakai jumlah terkunci tanpa kueri tambahan pada tiap pilihan; `ClassroomPerformanceTest` lulus. |
| D12 | Safe area: `viewport-fit=cover` TANPA `user-scalable` atau `maximum-scale`; padding `env(safe-area-inset-left/right)` pada header, kolom utama, dan panel; `env(safe-area-inset-bottom)` pada bar pelajaran, bar kirim, dan panel. | Instruksi 3.1 dan aturan main 6. Nilai `env()` selalu 0 di Chromium biasa: hanya struktur yang terbukti (lihat bagian 9). |
| D13 | Tanpa PHP, tanpa komponen Livewire baru, tanpa JS baru. Alpine inline di Blade. | `PenjagaStrukturKelasTest` mengunci daftar komponen kelas. Logika menu di bundel JS membuat panel gagal total bila aset tidak termuat. Hash `app-*.js` tidak berubah pada build. |
| D14 (B) | Jarak gulir ke soal 1 bergantung pada bar waktu: `scroll-mt-[calc(var(--kelas-header)+3.5rem)]` bila ada, `+1rem` bila tidak. | Tes tanpa batas waktu tidak punya bar waktu; jarak tetap 3,5 rem akan menyisakan ruang kosong. Dijaga tes. |
| D15 (B) | Kartu kuis di HP juga tanpa latar putih (`lg:bg-white`). | Dengan latar putih tersisa jalur putih 16 px di kiri-kanan di atas latar kotak isi (terlihat di tangkapan layar). |
| D16 (B) | `public/build`: berkas CSS lama ikut hilang dari repo (Vite mengosongkan `outDir`), seperti build L-10 dan L-12. | CI `build-check` membandingkan `git status public/build` sesudah build; build kedua dari keadaan bersih tidak mengubah apa pun. Instruksi bagian 10 ("aset lama jangan dihapus pada rilis yang sama") berlaku untuk SERVER cPanel saat rilis, bukan repo: timpa berkas, jangan hapus yang lama. |
| D17 (T) | Baris navigasi kuis: di bawah `sm` tombol `px-3`, `gap-1`, `min-w-0` (baris `gap-2`); di bawah 360 px `px-2` dan baris `gap-1`; ikon `flex-shrink-0`. Tombol Submit Quiz ikut. Dari `sm` ke atas tidak berubah. | Kartu kuis kini `p-0` di HP (D10/D15), jadi baris 288 px di 320 px tidak lagi diredam padding 32 px: Sebelumnya 162 + Selanjutnya 157 = 319 px dan dokumen melebar menjadi 336 px (temuan peninjau, instruksi 9.2). Diukur (Inter 16 px, 320x568): Sebelumnya 134 + Selanjutnya 129 (soal 1-4), Sebelumnya 134 + Submit 139 (soal 5, satu baris 48 px; sebelumnya 72 px karena teks membungkus); `scrollWidth` 320 di kelima soal di 320, 360, 390. |
| D18 (T) | Ambang tiga kolom perbandingan hasil: `min-[400px]` menjadi `min-[480px]`. | Di 412 px (lebar Pixel/Galaxy yang paling umum) tiap kotak 99 px (padding 16 px) sedangkan angka "41.7%", "91.7%", "+50.0" selebar 87 px dan meluber dari kotaknya; di 480 px kotak 122 px muat. Harness memeriksa 320, 360, 390, 412, 480, 640: kolom dan nol angka meluber. Desktop (>= 1024) tetap tiga kolom. |
| D19 (T) | `wire:confirm` kirim dengan soal kosong: "N soal belum dijawab. Selama waktu masih ada, tes baru bisa dikirim setelah semua soal terjawab." (tes tanpa batas waktu: "Tes baru bisa dikirim setelah semua soal terjawab."); semua terjawab: kalimat lama utuh. | Server menolak kirim selama ada soal kosong dan waktu masih ada (D-S2), jadi "Yakin ingin submit?" mengajak peserta menyetujui sesuatu yang pasti ditolak. Peserta tetap boleh menekan Kirim; teks hanya jujur. Perilaku server tidak diubah. Alternatif ditolak: melepas `wire:confirm` (instruksi 3.5 meminta konfirmasi menyebut jumlah). |
| D20 (T) | `scroll-margin` untuk fokus dan gulir otomatis: pilihan Pre/Post-Test `max-lg:scroll-mt-[calc(var(--kelas-header)+3.5rem)]` (bar waktu ada) atau `+1rem` (tidak), `max-lg:scroll-mb-36`; kotak nomor dan pilihan kuis `max-lg:scroll-mt-[calc(var(--kelas-header)+3.5rem)]`. | Tab dan `scrollIntoView({block:'nearest'})` menggulir elemen ke tepi layar, tepat di bawah bar yang menempel. Dipasang pada elemen (bukan `scroll-padding` pada `html`) karena `scroll-padding` akan MENUMPUK dengan `scroll-mt` kartu soal 1 (D8/D14) dan menggeser gulir setelah "Mulai". `scroll-mb-36` (144 px) bukan 96 px: bar kirim menjadi 109 px bila pesan galat penolakan tampil di dalamnya (terukur: dengan `scroll-mb-24` bar 109 px masih menutup 13 px). |
| D21 (T) | Peran dialog menu materi pindah dari `<aside>` ke `<div>` kartu di dalamnya; `x-trap`, `inert`, `:inert` tetap pada `<aside>`. | `role="dialog"` tidak diizinkan pada `<aside>` (axe `aria-allowed-role`). Terukur ulang 320/360/390: fokus masuk ke X, 48 Tab tidak keluar, Escape/latar/X menutup, fokus kembali ke tombol Materi, axe: nol pelanggaran pada menu terbuka. |
| D22 (T) | "Perpanjang Akses", "Hubungi Admin", dan header modul di panel `max-lg:min-h-[44px]` (dua yang pertama `max-lg:inline-flex max-lg:items-center`). Tombol akun `aria-haspopup="true"`. Wilayah gulir materi teks (S8) `:tabindex="isMobile ? '0' : null"`, `role="region"`, `aria-label` lewat Alpine. | Aturan keras 4 (aksi utama >= 44 px); "Perpanjang Akses" 105x15 px sebelumnya. Dropdown akun bukan `role=menu`. Wilayah gulir horizontal harus dapat difokus (axe `scrollable-region-focusable`); lewat Alpine supaya desktop tidak mendapat perhentian Tab baru (diukur: HP `tabindex=0`, desktop tanpa atribut). |
| D23 (T) | Tes penjaga untuk mutan yang lolos (M26, M31, M35) dan asersi harness untuk delapan lainnya (bagian 15). | Audit mutasi. |

## 5. Usulan (S1-S15): bawaan konservatif dipakai

| # | Usul | Bawaan | Cara membalik |
|---|---|---|---|
| S1 | Timer kuis di desktop | kartu melayang tetap (`lg:fixed lg:top-4 lg:right-4`), jadi di desktop masih menutupi nama akun seperti sebelumnya | hapus awalan `lg:` pada elemen `[data-timer-kuis]` supaya bar yang sama dipakai di semua ukuran |
| S2 | Kirim Pre/Post-Test dengan soal kosong. Instruksi menyebut "pengiriman tetap diizinkan seperti sekarang", padahal server MENOLAK bila ada soal kosong dan waktu masih ada (`PostTestPlayer::submitPostTest`, `PreTestPlayer`), dan `PreTestBankSoalTest` mengunci perilaku itu | perilaku server TIDAK diubah; konfirmasi menyebut jumlah soal kosong dan syarat sebenarnya (S14); pesan penolakan juga muncul di bar kirim (S5) | mengizinkan kirim = mengubah logika penilaian/gate dan tes lama; butuh keputusan pemilik |
| S3 | Isi baris kedua header | modul (pelajaran) atau judul kursus (tes, tugas akhir) | ubah `$subjudulHeader` di satu `@php` di `show.blade.php` |
| S4 | Sebelumnya/Berikutnya hanya ikon di bawah 640 px (teks tetap ada, `sr-only`); "Lanjut ke" pada tautan Post-Test juga `sr-only` | ya | hapus `max-sm:sr-only` |
| S5 | Salin pesan galat server (soal kosong) ke bar kirim | ya, hanya HP (`lg:hidden`), `role="alert"`. Pesan asli di atas komponen hilang dari layar saat daftar digulir; tanpa ini peserta mengira tombol Kirim mati | hapus satu `@if (session()->has('error'))` di bar kirim |
| S6 | Bar bawah (pelajaran dan kirim) tidak sticky di HP miring | ya (`kelas-bar-bawah`, `position: static` pada aturan miring). Instruksi 3.3/3.5 hanya meminta header tidak menempel di layar miring; bar 65-81 px memakan 18-22% layar setinggi 360 px dan menutup tepi bawah video. Tinjauan (F5) mencatat ini sebagai penyimpangan sadar, bukan kesalahan; bar waktu tes tetap menempel di y=0 dan memuat "n/12 terjawab" | hapus `.kelas-bar-bawah` dari aturan miring (video tidak lagi bisa terlihat utuh di 640x360). Putuskan setelah uji perangkat nyata (bagian 11 butir 3) |
| S7 | Gulir otomatis ke pelajaran aktif juga pada daftar desktop | tidak | panggil `gulirKeAktif()` di `init()` |
| S8 | Kontainmen minimum materi teks: satu kelas `max-lg:overflow-x-auto` pada pembungkus `article` | ya. Tanpa kotak gulir kartu, tabel lebar akan melebarkan HALAMAN (734 > 326 px). Penyimpangan kecil dari "jangan sentuh materi teks"; perapian tabel dan tautan tetap L-16b. Wilayah gulir ini kini dapat difokus papan ketik dan berlabel (D22); blok `<pre>` di dalam prose (kode) juga wilayah gulir yang tidak dapat difokus, sama seperti pada `826df75`, dan dibiarkan untuk L-16b | hapus kelas itu (dan atribut Alpine D22) |
| S9 | Simpan otomatis tes TANPA batas waktu: `wire:poll.5s="saveAnswers"` hanya ada pada tes berbatas waktu, dan `selectOption` hanya mengubah state Livewire; jawaban baru tersimpan saat kirim | TIDAK diubah (logika simpan otomatis); dilaporkan sebagai temuan | tambahkan `wire:poll.5s="saveAnswers"` pada elemen yang tidak bergantung pada timer (perubahan perilaku) |
| S10 | Panel menu tampak sekilas terbuka sebelum Alpine siap | DIUBAH menjadi "ya" oleh pelaksana A: posisi awal di luar layar statis (`max-lg:-translate-x-full`, terbuka `max-lg:!translate-x-0`). Terukur: dengan Alpine ditunda panel tadinya x=0, kini x=-320 | hapus dua kelas itu |
| S11 | Tombol kembali Android menutup panel | tidak (perlu `history.pushState`; belum diminta) | - |
| S12 | `text-[16px]` eksplisit untuk pilihan jawaban | ya: `tailwind.config.js` menimpa skala font sehingga `text-base` = 18 px | - |
| S13 | Judul lengkap dan modul tetap terbaca di HP lewat blok `lg:hidden` (`data-judul-pelajaran`) sebelum bar | ya: judul di header terpotong dan blok judul di kaki desktop disembunyikan di HP. Memakai `<p>`, bukan `<h1>`. Tampak berulang dengan header di layar >= 640 px (tablet) | hapus blok itu |
| S14 | Teks dialog kirim dengan soal kosong (tinjauan F3) | ya: jujur (D19) dan tetap dialog yang menyebut jumlah. Pilihan lain yang tidak diambil: melepas `wire:confirm` pada kondisi itu supaya hanya pesan di bar kirim (S5) yang berbicara | kembalikan `Yakin ingin submit?` di dua `wire:confirm` (kalimat lama ada di D19) |
| S15 | Ambang tiga kolom perbandingan hasil (tinjauan F2) | 480 px (D18); instruksi menyebut "satu kolom atau angka diperkecil di < 400 px" | ganti `min-[480px]` menjadi `min-[400px]` (angka meluber di 400-479 px) |

## 6. Desktop (>= 1024 px) tidak berubah

Pembanding: server kode `826df75` dan server cabang ini pada DATABASE yang sama, animasi dimatikan, iframe dan video disembunyikan, teks hitung mundur
disembunyikan.

| Alat | Hasil |
|---|---|
| `docs/paket-e/harness-l16a/e2e.cjs --suite desktop --banding` | 25 halaman x 3 ukuran: piksel dan rect kunci identik, kecuali 4 halaman yang diizinkan (di bawah); 13 pemeriksaan mutlak (header 64 px statis, `body overflow: hidden`, panel statis, tanpa tombol Materi, video 1022x575 di y=121) lulus |
| `desktopdiff.cjs` milik orkestrator (viewport, viewport digulir ke dasar, seluruh halaman; selisih rect) | 66 dari 84 lulus 0 piksel; 18 beda = 6 halaman x 3 ukuran |

Diukur ulang SESUDAH tindak lanjut tinjauan (komit `41f54de`, build `app--htEnIiC.css`, server `826df75` dan cabang pada DB yang sama): harness `--suite desktop,tes-desktop --banding` 106/106 (88 desktop: 63 identik 0 piksel, 12 berbeda yang diizinkan, 13 mutlak; 18 `tes-desktop`); `desktopdiff.cjs` 66 dari 84 dengan 18 beda yang SAMA persis (enam halaman, selisih piksel sama dengan angka di tabel berikut: 240, 122, 1206, 30303 di bawah, 14232/14203, dst.). Tidak ada halaman desktop baru yang berbeda: semua kelas tindak lanjut berawalan `max-lg:`/`max-sm:`/`max-[359px]:` atau `min-[480px]` (3 kolom tetap di >= 1024), atribut Alpine ARIA hanya aktif bila `isMobile`, dan `scroll-margin` tidak terlihat.

Enam halaman yang berbeda, SEMUANYA disengaja dan semua rect kunci tetap identik:

| Halaman | Beda | Penyebab |
|---|---|---|
| `kuis_awal` (240 px), `kuis_tanpa_batas` (122 px), `menu_lengkap` (1206 px; pelajaran terakhir adalah kuis) | satu baris di judul kuis | "0 pertanyaan" menjadi "5 pertanyaan" (D11) |
| `posttest_jalan`, `pretest_jalan` (1440: 14,2 rb px; 1024: 7,3 rb px) | bulatan pilihan dan teks pilihan | bulatan tidak lagi gepeng 10-14 px melainkan 20x20 sehingga awal teks bergeser; geometri kartu, pilihan, bar identik (pilihan 1 `x 537, w 347, h 66`, ruang baca 585, bar kirim `[472,762,800,81]` sebelum dan sesudah). Instruksi 3.5 meminta perbaikan ini berlaku juga di desktop |
| `posttest_lulus` (hanya setelah digulir ke dasar: 30 rb px di 1440) | daftar "Review Jawaban" | bulatan dan nomor pada tinjauan jawaban tidak lagi gepeng (diperiksa pada gambar selisih: hanya baris pilihan di tinjauan) |

Di 1440x900 setelah "Mulai" halaman TIDAK digulir (`scrollY` 0, kartu soal 1 di y=275), sama dengan sebelumnya: gulir otomatis dibatasi di bawah `lg`.

## 7. Tes lama

**Tidak ada tes lama yang berubah.** `git diff --name-status 826df75...HEAD -- tests` hanya memuat `A` (tambahan).

Tes lama yang mengunci markup yang disentuh, dan mengapa tetap lulus (dijalankan di MariaDB dan MySQL 8, tanpa perubahan):

| Tes | Yang dikunci | Cara dijaga |
|---|---|---|
| `MarkCompleteButtonTest` | tag `<button wire:click="toggleComplete(...)">` (atribut PERTAMA), `x-text` literal "Mark Complete"/"Watch to Complete", `:disabled`, `:class`, `x-data` `canComplete`/`lessonVideo`, `Completed` | hanya isi atribut `class` yang berubah; `class` pembungkus ditaruh SEBELUM `@if x-data`; label dan ikon tidak dibungkus |
| `YoutubeLessonTest` | `id="youtube-player"`, `lessonVideo({ videoId: '...' })` | iframe dan `x-data` tidak diubah |
| `Kewenangan/PenjagaStrukturKelasTest` | `panel.masuk` di layout, `$canAccessPostTest = $allLessonsCompleted \|\| $isPreviewMode;` di show, tanpa `hasRole`/`@role`, daftar komponen `app/Livewire/Classroom/*` | tidak menambah komponen Livewire; dua baris itu tidak disentuh |
| `TeksMasaAksesPenjagaTest` | jumlah kata terlarang di `resources/` dan tautan `checkout.show` di show | tidak menulis kata itu; tautan checkout tidak ditambah/dikurangi |
| `PreTestBankSoalTest` | "0/4 soal dijawab", "1/4 soal dijawab", "Masih ada 3 soal yang belum dijawab.", "10 Soal" | teks bar kirim dipertahankan; pesan server tidak diubah |
| `ClassroomPerformanceTest` | anggaran kueri halaman kelas | kueri hitung kuis hanya bila `$questions` kosong |
| `KelasLivewireStafTest`, `*PlayerSecurityTest`, `QuizRenderAfterGradingTest`, `BladeViewsCompileTest` | perilaku, otorisasi, kompilasi | tidak ada perubahan PHP |

## 8. Tes baru dan harness

Tes (`tests/Feature/Kelas/`, nama dan komentar Bahasa Indonesia, lulus di MariaDB dan MySQL 8):

| Berkas | Tes | Cakupan |
|---|---|---|
| `KerangkaKelasHpTest` | 22 (pelaksana A) + 3 (tindak lanjut: target sentuh panel, `aria-haspopup`, wilayah gulir materi teks) | pola `lg:`, rantai leluhur tombol selesai tanpa overflow, `viewport-fit=cover` tanpa `user-scalable`, header 52 px, panel dialog (4 jenis halaman), isi panel lengkap, safe area, CSS miring, banner preview |
| `BarNavigasiPelajaranHpTest` | 12 (A) | satu elemen per kontrol di 7 jenis pelajaran, bar sticky 48 px dengan safe area, tidak ada di halaman tes |
| `TesHpStrukturTest` | 36 (B; Pre dan Post-Test lewat data provider) + 2 (tindak lanjut: scroll-margin pilihan) | bulatan dan nomor `flex-shrink-0` (juga tinjauan), `ml-0 lg:ml-8`, pilihan 48 px dan 16 px, bar waktu dan `wire:poll` tetap, tes tanpa batas tanpa bar, bar kirim sticky tanpa celah, konfirmasi untuk 0/1/3 soal kosong, penolakan server tetap dan pesan di bar kirim, simpan otomatis dan penilaian tidak berubah, grid hasil, x-data akar konstan dan identik antar render dan antar kedua pemutar, `data-q`/`data-o`/`aria-pressed`, flag `mulai` dan `wire:key`, muat ulang dengan flag false, aturan `.opsi-*` di luar `@layer` |
| `KuisHpStrukturTest` | 9 (B) + 2 (tindak lanjut) | "0 pertanyaan" hilang dan jumlah sama di judul dan isi, pewaktu satu elemen sticky tanpa `fixed` polos, hanya pada kuis berbatas waktu, hitung mundur tidak berubah, kartu tanpa bingkai ganda; baris navigasi muat di 320 px (tiga tombol); kotak nomor dan pilihan tidak berhenti di balik bar |
| `PenyintasMutasiKelasHpTest` | 6 (tindak lanjut) | penjaga untuk M26 (`bukaMateri()` memanggil `gulirKeAktif()`), M31 (tombol kirim tidak pernah `disabled`, 4 data), M35 (setiap kelas bervarian responsif pada view kelas ada di CSS `public/build` yang di-commit) |

Suite penuh (`php artisan test`) pada komit `41f54de` (kode, tes, build, dan harness sudah final; satu-satunya selisih dengan komit yang memuat baris ini adalah dokumen ini): **MariaDB 10.11 dan MySQL 8.0.46 masing-masing
6365 lulus (64370 asersi), 0 gagal.** Dasar `826df75`: 6273 lulus (63009 asersi); selisih = 92 tes baru (34 pelaksana A + 45 pelaksana B + 13 tindak lanjut tinjauan dan audit mutasi) dan 1361 asersi. Lama lari: 1004 detik (MariaDB), 1235 detik (MySQL 8), keduanya bersamaan
(sebelum tindak lanjut: 6352 lulus, 64165 asersi pada komit `9387d6f`). Tes baru dijalankan sendiri (`tests/Feature/Kelas`, 92 tes, 1361 asersi) di kedua DB sebelum suite penuh.

Pada kode sebelumnya (`826df75`) 35 dari 45 tes B gagal; 10 yang lulus memang penjaga perilaku yang tidak boleh berubah (hitung mundur, penilaian,
simpan otomatis, konfirmasi tanpa soal kosong, jawaban kuis).

Harness Chromium `docs/paket-e/harness-l16a/` (`README.md`, `lib.cjs`, `e2e.cjs`, `seed-l16a.php`). Hanya untuk DB lokal (`APP_ENV=local`). Hasil lari
penuh pada kode ini (satu proses, berurutan):

| Suite | Pemeriksaan |
|---|---|
| `kerangka` | 333/333 |
| `bar` | 178/178 |
| `menu` | 51/51 |
| `miring` (640x360, 568x320, 740x360, 812x375, 844x390) | 127/127 |
| `putar` | 8/8 |
| `tes` | 234/234 |
| `tes-miring` | 5/5 |
| `tes-desktop` | 18/18 |
| `visibilitas` (jam digeser 60 detik, interval dibekukan) | 2/2 |
| `aman` (inset area aman nyata lewat CDP) | 7/7 |
| `kunci` (65 detik NYATA; Post-Test, Pre-Test, kuis) | 18/18 (Post-Test 6, Pre-Test 6, kuis 6) |
| `desktop` (`--banding`, 4 halaman diizinkan; lari terpisah dengan server `826df75` di port lain) | 88/88 (63 identik 0 piksel, 12 berbeda yang diizinkan, 13 pemeriksaan mutlak) |

Jumlah pemeriksaan: 1069 (981 tanpa banding + 88 `desktop`); sebelum tindak lanjut 927. Sembilan suite pertama dan `kunci` dijalankan berurutan dalam satu proses pada kode akhir (981/981); `desktop` dan `tes-desktop` dengan `--banding`
terhadap server `826df75` pada DB yang sama (106/106). Catatan jujur: pada satu lari penuh sebelumnya 1 pemeriksaan `desktop` gagal (`pretest_hasil` di 1280x800, 11 piksel); tiga pengulangan
terpisah halaman itu dan lari suite `desktop` penuh berikutnya memberi 0 piksel (tidak ada perubahan kode di antaranya), jadi dicatat sebagai variasi pengambilan
(anti-alias), bukan perubahan. Pada lari tindak lanjut tidak ada pemeriksaan yang berfluktuasi.

Galat JS: tidak ada galat baru. `Sortable is not defined` dan `net::ERR_*` hanya galat sandbox yang dikenal (CDN dan font diblokir).

## 9. Yang TIDAK dapat diverifikasi di sandbox (`unverified`)

Emulasi Chromium tidak menggantikan perangkat nyata.

1. **Safari iOS dan semua perangkat fisik** (iPhone, Android): tidak diuji. Khususnya: `sticky` pada leluhur `display: contents` (bar navigasi), `x-trap.noscroll`
   dan `inert` pada Safari iOS 16.4 ke atas, kunci gulir latar `html { overflow: hidden }` (di iOS lama tidak selalu menahan gulir latar; sentuhan fisik belum diuji,
   hanya roda mouse), fokus tombol (iOS tidak memfokuskan tombol saat disentuh).
2. **Nilai `env(safe-area-inset-*)`**: 0 di Chromium biasa. Pemakaian `env()` kini terbukti dengan inset nyata lewat CDP (`Emulation.setSafeAreaInsetsOverride`,
   suite harness `aman`): padding bawah >= 34 px pada bar navigasi pelajaran, bar kirim, dan kartu panel (390x844, bawah 34 px), dan padding kiri/kanan >= 47 px pada header,
   kolom utama, dan panel (812x375 miring, kiri/kanan 47 px). Perilaku poni dan garis Home iPhone SUNGGUHAN (Safari iOS, bilah browser) tetap **unverified**; `viewport-fit=cover`
   terbukti ada di markup, dampaknya pada iPhone berponi belum terbukti.
3. **`100dvh`** terhadap bilah alamat yang naik-turun di iOS Safari dan Chrome Android: hanya struktur (`.kelas-wadah` memakai `vh` lalu `dvh`).
4. **YouTube nyata**: layar penuh, rotasi dengan pemutar sungguhan, dan syarat tonton `lessonVideo` (iframe diganti halaman hitam di sandbox). Terbukti hanya:
   simpul iframe/video sama, 0 mutasi, 0 permintaan Livewire, 0 navigasi bingkai setelah empat kali memutar; `allowfullscreen` tetap ada.
5. **VoiceOver dan TalkBack** pada dialog menu materi, bar navigasi, pilihan jawaban (`aria-pressed`), dan pesan galat (`role="alert"`): tidak diuji.
   Aksesibilitas hanya dari atribut ARIA, fokus, dan jebakan Tab di Chromium.
6. **Layar terkunci nyata oleh OS.** Disimulasikan dengan menghentikan seluruh JS halaman 65 detik (jam dinding dan jam server berjalan). iOS bisa membuang tab dan
   memuat ulang saat dibuka; itu jalur lain (jawaban dipulihkan dari server). **Risiko sisa (tidak diubah, logika simpan otomatis):** jawaban yang dipilih
   kurang dari 5 detik sebelum layar terkunci baru ada di state halaman; bila OS membuang tab, jawaban itu hilang (S9 untuk tes tanpa batas waktu: tidak ada
   penyimpanan sebelum kirim).
7. **Jaringan seluler nyata** (disimulasikan dengan penundaan 1500 ms) dan sentuhan fisik (disimulasikan dengan `touchscreen.tap` dan pemeriksaan `elementFromPoint`).
8. **Font Inter** (bunny.net), CDN, Midtrans, dan SortableJS dari CDN diblokir di sandbox.
9. **Pemutaran video unggahan** (`<video controls>`): hanya tata letak (selebar layar) yang diperiksa.

## 10. Daftar fitur yang wajib tetap berfungsi (instruksi bagian 8)

Status "V" = diverifikasi di Chromium (harness dan/atau tes PHP); "TS" = tidak disentuh dan dijaga tes lama yang lulus; "TV" = tidak dapat diverifikasi di sandbox.

| Fitur | 390 px | 1440 px | Catatan |
|---|---|---|---|
| Video YouTube: putar, layar penuh, tombol selesai terkunci, pesan galat | tombol terkunci ("Watch to Complete" disabled) V; `allowfullscreen` V; putar dan layar penuh TV | V (tidak berubah) | iframe, `allow`, `wire:ignore`, `lessonVideo` tidak diubah |
| Video unggahan | tampil selebar layar V; putar TV | V | |
| PDF | TS (L-16b) | TS | viewer tidak disentuh; efek samping: bar kontrol PDF terlihat tanpa gulir di HP (sebelumnya y=649 pada layar 640) |
| Materi teks, gambar, blok kode | V (S8: tidak melebarkan halaman) | V | |
| Tugas harian dan Tugas Akhir | TS: tampil di kerangka baru; unggah, kirim ulang, umpan balik tidak diuji di browser | TS | `submission-form.blade.php` tidak diubah |
| Pre-Test, Post-Test, Kuis: mulai, timer, simpan otomatis, kirim, hasil, tinjau jawaban | V (bagian 2 dan 8) | V | acak soal, jawaban tertunda luring (kuis), percobaan ulang, Bank Soal per UK: TS (tes lama lulus) |
| Kunci urutan materi, pelajaran bonus, Mode Preview admin dan instruktur | V (harness `kerangka`, `bar`; tes struktur) | V | |
| Syarat Kelulusan, sertifikat | V (isi panel lengkap) | V | modal selesai (`fixed inset-0`, tidak diubah): tampilan tidak diuji ulang; validasi QR di luar layout kelas |
| Masa akses, Perpanjang Akses, Hubungi Admin | V (ada di panel) | V | |
| Notifikasi, Profil, Pusat Bantuan, Dashboard | TS | TS | `layouts/{app,user,admin}` diff 0 byte |
| Beli tamu, kode promo, Midtrans, bukti bayar, banner cookie, pelacakan | TS | TS | checkout dan kode uang D3 diff 0 byte; jumlah event pelacakan tidak berubah |
| Admin dan instruktur: menu sesuai peran | TS | TS | panel admin tidak disentuh (L-16d); mode preview di kelas V |

## 11. Uji perangkat nyata untuk pemilik (khusus L-16a)

Wajib sebelum rilis (instruksi bagian 9 butir 3). Satu iPhone (Safari, iOS 16.4 ke atas) dan satu Android kelas menengah (Chrome). Pakai kursus uji dengan
Pre-Test/Post-Test 30 menit dan kuis berbatas waktu. Tiap langkah: tulis LULUS atau GAGAL; lampirkan rekaman layar <= 3 menit per perangkat.

1. **Kerangka.** Masuk, buka pelajaran video. Header satu baris tetap di atas saat halaman digulir; video selebar layar; tombol Sebelumnya / Mark Complete / Berikutnya
   menempel di dasar dan tidak tertutup bilah alamat browser; tidak ada gulir di dalam kartu. iPhone berponi: putar miring, isi tidak masuk ke area poni/bilah.
2. **Menu Materi.** Ketuk **Materi**: panel dari kiri, daftar langsung menampilkan pelajaran aktif; halaman di belakang TIDAK ikut bergulir saat jari menggeser di luar
   panel (iPhone: periksa khusus); ketuk latar, **X**, dan (Android) tombol keyboard Escape bila ada: panel menutup. Papan ketik/pembaca layar (VoiceOver/TalkBack):
   fokus masuk ke panel, label "Tutup menu materi" terbaca.
3. **Layar miring.** Putar HP saat video diputar: video TIDAK mulai dari awal. Gulir ke video: terlihat utuh. Tombol layar penuh YouTube bekerja.
4. **Pre-Test atau Post-Test 30 menit, satu tangan.** Mulai tes. Soal 1 terlihat di bawah bar waktu (tidak tertutup). Jawab beberapa soal hanya dengan satu ibu jari: tiap
   sentuhan langsung tampak terpilih; bulatan pilihan bulat; teks pilihan tidak membuat iPhone memperbesar halaman. Bar waktu menempel di bawah header memuat sisa waktu
   dan "n/12 terjawab"; bar kirim menempel di dasar tanpa celah (iPhone: di atas garis Home).
5. **Layar dikunci di tengah tes.** Jawab 3 soal, tunggu 6 detik, KUNCI layar 1 menit penuh, buka kunci. Sisa waktu benar (berkurang sekitar 1 menit, bukan membeku), 3
   jawaban masih terpilih; muat ulang halaman: 3 jawaban tetap ada. Ulangi sekali dengan layar dikunci TEPAT setelah menjawab (kurang dari 5 detik) dan catat apakah jawaban
   terakhir hilang (risiko sisa, bagian 9 butir 6).
6. **Kirim dengan soal kosong.** Ketuk Kirim: dialog menyebut "N soal belum dijawab. Selama waktu masih ada, tes baru bisa dikirim setelah semua soal terjawab." (tanpa "Yakin ingin submit?").
   Setujui: pesan "Masih ada N soal yang belum dijawab." tampil di bar kirim, tes tetap berjalan. Jawab semua lalu kirim: dialog "Yakin ingin submit? ...", hasil tampil.
   Perbandingan hasil satu kolom di layar sempit (sampai 479 px, termasuk 412 px) dan angka tidak meluber.
7. **Kuis berbatas waktu.** Layar awal: judul menyebut jumlah soal yang benar (bukan 0). Mulai: bar waktu satu baris di bawah header, tidak menutupi menu akun.
8. **Muat ulang di tengah tes.** Gulir ke soal 8, muat ulang: halaman TIDAK melompat ke soal 1.

## 12. Cara membalik

Tiap bagian terpisah dalam komit sendiri (revert tanpa konflik bila urutannya dari belakang):

| Bagian | Komit | Pembalikan cepat |
|---|---|---|
| Build | `d332153`, `64a4a49` | bangun ulang setelah membalik bagian lain |
| Harness | `3c24d95`, `c2e6049`, `c3a0655`, `41f54de` | hanya dokumentasi dan alat |
| Tes baru | `b1c2416`, `c675b4d`, `c3ea0d6` | ikut dibalik bila bagiannya dibalik |
| Tindak lanjut tinjauan: kuis 320, grid 480, dialog kirim, scroll-margin (D17-D20) | `647b5ec` | `git revert 647b5ec` (tes struktur di komit yang sama ikut kembali); bangun ulang build |
| Tindak lanjut tinjauan: dialog, target sentuh, wilayah gulir, haspopup (D21-D22) | `3416ab7` | `git revert 3416ab7`; bangun ulang build |
| Pre/Post-Test (3.5) | `7078e06` | `git revert 7078e06` (pemutar kembali ke bentuk lama; `.opsi-*` di app.css ikut hilang) |
| Kuis (3.5) | `def05df` | `git revert def05df` |
| Bar navigasi + layar miring (3.3, 3.4) | `84f9fc4` | `git revert 84f9fc4` |
| Menu materi (3.2) | `e37580e` | `git revert e37580e` |
| Kerangka (3.1) | `8ebb813` | `git revert 8ebb813` |

Tanpa komit: kembalikan `lg:h-full lg:overflow-hidden` menjadi `h-full overflow-hidden` pada `html`, `body`, pembungkus, `main`, akar, dan M1/M3/M4 untuk mematikan kerangka baru;
hapus kelas `max-lg:` yang disebut pada tiap usul (bagian 5) untuk membalik satu butir. Tidak ada data yang berubah (tanpa migrasi), jadi pembatalan rilis = pasang kembali paket sebelumnya.

## 13. Catatan rilis

1. Gabungkan `main` terbaru lebih dulu lalu BANGUN ULANG `public/build` (L-14/L-15 juga menyentuh berkas build; jangan menyelesaikan konflik berkas build dengan tangan):
   kosongkan `storage/framework/views/*.php`, pastikan `vendor/` ada (Tailwind memindai view paginasi di sana), `npm run build`, komit `public/build`.
2. Di cPanel timpa berkas build; JANGAN hapus aset lama di `public/build/assets` pada rilis yang sama, dan rilis di luar jam ramai (peserta yang sedang mengerjakan tes
   memuat aset lama).
3. Tidak ada migrasi, tidak ada perubahan `.env`, tidak ada tugas terjadwal baru.
4. Urutan yang disarankan pemilik: L-15 sebelum L-16d (keduanya mengubah halaman Kurikulum), L-16a lebih dulu daripada L-16b/c/d. L-16a tidak menyentuh `public/build`
   selain CSS dan manifest.

## 14. Temuan di luar lingkup (tidak diubah)

Dari audit awal pelaksana:

1. Server menolak kirim Pre/Post-Test dengan soal kosong (S2) dan tidak menyimpan jawaban tes tanpa batas waktu sebelum kirim (S9).
2. Jawaban yang dipilih < 5 detik sebelum layar terkunci hanya ada di state halaman (bagian 9 butir 6).
3. Timer kuis di desktop masih menutupi nama akun (S1; perilaku lama dipertahankan agar desktop tidak berubah).
4. `show.blade.php` memuat dua cabang `@elseif($activeLesson->type === 'quiz')`; yang kedua (di bagian kaki, sesudah cabang tugas) tidak pernah tercapai (kode mati, tidak diubah).
5. `text-base` di repo ini 18 px (skala font ditimpa di `tailwind.config.js`), bukan 16 px: relevan untuk L-16c (teks isian dan semua `text-base`).
6. Pelajaran bertipe kuis memakai kartu kuis yang kini tanpa bingkai di HP; layar awal kuis (`py-12`) masih boros tinggi di 320x568 (tidak diubah).

Dari tinjauan dan audit mutasi (bagian 15), tidak diperbaiki di PR ini:

7. **Modal selesai kursus** (`fixed inset-0`, kartu `max-h-[90vh] overflow-hidden` di `show.blade.php`): di 390x844 isi 1122 px dalam kotak 760 px dan di 360x640 1154 px dalam 576 px, jadi
   rekomendasi dan tombol "Tutup" terpotong dan tidak bisa digulir jari (tombol Tutup di y=1108 dan y=1130). IDENTIK sebelum dan sesudah L-16a; modal tetap bisa ditutup dengan mengetuk
   latar dan tautan "Lihat Sertifikat" terlihat. Usul untuk L-16b/L-16c: `overflow-y-auto` pada kartu (confetti tetap `overflow-hidden`) dengan tombol Tutup menempel di bawah.
8. **Pewaktu tes tidak diumumkan ke pembaca layar** (tanpa `role="timer"` atau live region; sama pada `826df75`), dan kontras teks abu-abu 12 px (`text-gray-400`, 2,53:1 pada "1 poin";
   `text-amber-600`, 3,12:1). Usul: `role="timer"` plus pengumuman sopan pada ambang 5 menit dan 1 menit, dan perbaikan kontras, di paket aksesibilitas berikutnya.
9. **Teks dialog kirim dirender server** (`wire:confirm`): status terpilih optimistis hanya mengubah kelas, jadi bila Kirim ditekan sebelum balasan `selectOption` terakhir tiba, dialog masih
   menyebut 1 soal kosong padahal layar sudah menampilkan terjawab (dibaca dari kode, tidak direproduksi). Server memakai jawaban terakhir, jadi tidak berdampak pada penilaian.
10. **`public/build` di `main` memuat 21 kelas yatim** (mis. `mr-4`, `w-3/4`, `border-green-400` dan 13 varian `dark:`) yang tidak dipakai view mana pun: build komitan `main` dibangun dari
    `storage/framework/views` yang basi. Build bersih L-16a membuangnya (bukan regresi). Tetap bangun ulang `public/build` dari keadaan bersih setelah menggabung `main`/L-15.
11. **Peninjau yang menyalin dengan `git archive`** kehilangan `.github/` (`.gitattributes` memuat `/.github export-ignore`), sehingga `FmsL7cDocsTest` gagal palsu
    ("batas waktu job tes ci empat puluh menit..."). Bukan regresi cabang (`git diff` `.github` = 0 baris): salin `.github` dari repo kerja atau pakai `git worktree`/`git clone`.
12. **Blok `<pre>` (kode) di dalam materi teks** tetap wilayah gulir yang tidak dapat difokus papan ketik (axe `scrollable-region-focusable`), sama seperti pada `826df75`; tabel dan blok kode adalah L-16b.

## 15. Tindak lanjut tinjauan dan audit mutasi

Setelah implementasi, tiga peninjau (regresi desktop, perilaku HP, kode/tes/aksesibilitas) memberi 17 temuan, dan audit mutasi menjalankan 37 mutan pada salinan kode. Semua temuan TERBUKTI yang masuk
lingkup diperbaiki dengan tes yang GAGAL tanpa perbaikan (tes struktur: 16 gagal sebelum perbaikan, semua lulus sesudahnya; angka browser di bagian 2); sisanya dicatat di bagian 14 atau sebagai usul (S14, S15).
Label: RD = peninjau regresi desktop, PH = peninjau perilaku HP, KA = peninjau kode/tes/aksesibilitas. Temuan RD-H1, PH-F1, dan KA-F1 adalah satu masalah yang sama.

### 15.1 Temuan tinjauan

| Temuan | Tingkat | Penanganan |
|---|---|---|
| RD-H1 = PH-F1 = KA-F1: kuis berjalan di 320x568 meluber mendatar 16 px (`scrollWidth` 336 > 320) | minor/major | DIPERBAIKI (D17). Terukur ulang di 320, 360, 390: `scrollWidth` = lebar layar di kelima soal; Submit Quiz satu baris. Tes struktur + pemeriksaan harness kuis berjalan |
| RD-H2: modal selesai kursus terpotong di HP | minor, di luar lingkup | DICATAT (bagian 14 butir 7). Identik sebelum dan sesudah; sasaran L-16b/c |
| RD-H3: `git archive` kehilangan `.github` (gagal palsu `FmsL7cDocsTest`) | nit, di luar lingkup | DICATAT (bagian 14 butir 11): bukan regresi cabang |
| PH-F2: perbandingan hasil 3 kolom dari 400 px, angka meluber di 400-440 px | minor | DIPERBAIKI (D18, S15): ambang 480 px; harness memeriksa 320, 360, 390, 412, 480, 640 |
| PH-F3 = KA-F6 (bagian pertama): dialog "Yakin ingin submit?" untuk pengiriman yang pasti ditolak server | minor | DIPERBAIKI TANPA MENGUBAH SERVER (D19, S14): dialog menyebut jumlah dan syarat sebenarnya. Perilaku server (S2) tetap keputusan pemilik |
| PH-F4: fokus papan ketik dan gulir kotak nomor kuis mendarat di balik bar yang menempel | nit | DIPERBAIKI (D20). Kontrol: dengan `scroll-margin` dimatikan 22 dari 60 perhentian Tab tertutup dan kotak nomor di y -2..42; dengan perbaikan 0 dari 60 dan y 106..150 |
| PH-F5: bar bawah tidak sticky di HP miring (S6) | nit | DITERIMA sebagai penyimpangan sadar (S6 dilengkapi alasan dan cara membalik); putusan setelah uji perangkat nyata |
| KA-F2: `role="dialog"` pada `<aside>` (axe `aria-allowed-role`) | minor | DIPERBAIKI (D21). axe pada menu terbuka: nol pelanggaran |
| KA-F3: wilayah gulir materi teks (S8) tidak dapat difokus (axe `scrollable-region-focusable`) | minor | DIPERBAIKI (D22) untuk pembungkus; blok `<pre>` bawaan prose tetap (bagian 14 butir 12) |
| KA-F4: target sentuh panel: "Perpanjang Akses" 105x15, header modul 36 px | minor | DIPERBAIKI (D22): 0 dari 21-25 kontrol di bawah 44 px (diukur 360x640) |
| KA-F5: `aria-haspopup="menu"` pada dropdown akun yang bukan `role=menu` | nit | DIPERBAIKI (D22): `aria-haspopup="true"` |
| KA-F6 (bagian kedua): teks `wire:confirm` dirender server, bisa tertinggal dari tampilan optimistis | nit | DICATAT (bagian 14 butir 9) |
| KA-F7: dokumen menyebut nama cabang berawalan nama keluarga model AI | nit | DIPERBAIKI: baris 3 dokumen ini tidak lagi memuat nama cabang; `git grep` pada seluruh berkas yang diubah cabang ini: nol kemunculan |
| KA-F8: `public/build` di `main` memuat 21 kelas yatim | nit | DICATAT (bagian 14 butir 10): bukan regresi; build bersih membuangnya |
| KA-F9: pewaktu tes tanpa `role="timer"`, kontras teks abu-abu, tes bersifat struktural | nit, di luar lingkup | DICATAT (bagian 14 butir 8). Keterbatasan tes struktural dijawab dengan harness Chromium (bagian 8) |

### 15.2 Audit mutasi

37 mutan dijalankan pada salinan (kerangka, safe area, viewport, bulatan/nomor, pilihan, timer kuis, grid hasil, X menu, Mark Complete, Escape/x-trap, gulir otomatis, timer, konfirmasi, status terpilih,
CSS layar miring, `wire:ignore`, `wire:key`, dan build basi). Semuanya TERBUNUH oleh minimal satu lapisan; tidak ada yang setara. PHPUnit baru membunuh 34, harness 29 (+M37 lewat galat keras); tes lama (217
tes terkait) membunuh 0 (tidak ada tes lama yang menjaga markup ini; tidak ada yang berubah). Penyintas satu lapisan dan penjaga yang ditambahkan:

| Mutan | Lolos dari | Penjaga baru | Bukti |
|---|---|---|---|
| M26 panggilan `gulirKeAktif()` dihapus dari `bukaMateri()` | PHPUnit | `PenyintasMutasiKelasHpTest`: tubuh `bukaMateri()` dan satu panggilan | gagal pada mutan, lulus pada asli (MariaDB dan MySQL 8) |
| M31 tombol kirim `disabled` bila ada soal kosong | PHPUnit | idem, 4 data (Pre/Post x 0 dan 1 jawaban) | idem |
| M35 `public/build` basi | PHPUnit | idem: kelas bervarian responsif pada view kelas harus ada di CSS yang di-commit | idem (CSS lama diganti: 1 gagal) |
| M09 `env(safe-area-inset-bottom)` dihapus dari bar | harness | suite `aman` (CDP inset nyata) | mutan: padding bawah 0 < 34 px, gagal |
| M12 `flex-shrink-0` nomor soal dihapus | harness | token panjang di teks soal: nomor 24x24 | mutan: 5 x 24 px, gagal |
| M15 `min-h` pilihan 48 px menjadi 40 px | harness | pilihan satu baris >= 48 px | mutan: 46 px, gagal |
| M23 `@keydown.escape` tanpa `.window` | harness | Escape saat fokus jatuh ke `BODY` | mutan: panel tetap terbuka (x=0), gagal |
| M28 pendengar `visibilitychange` timer dihapus | harness | suite `visibilitas` (jam digeser 60 detik, interval dibekukan) | mutan: 28:58 -> 28:58, gagal |
| M33 aturan `.opsi-lain .opsi-bulat` dihapus | harness | bulatan pilihan yang sudah dikonfirmasi server lalu ditinggalkan langsung netral | mutan: bulatan tetap indigo, gagal (dua halaman) |
| M34 video miring tidak dibatasi 16:9 dari tinggi layar | harness | `miring` di 740x360, 812x375, 844x390 | mutan: 708x360 (rasio 2,0) di 740x360, gagal |
| M36 `wire:ignore` pembungkus video dihapus | harness | sesudah Mark Complete: iframe dan pembungkus simpul sama, nol mutasi | mutan: mutasi > 0, gagal |

Cara membuktikan: tiap penjaga dijalankan pada kode asli (lulus) dan pada mutan (gagal) satu per satu, lalu berkas dipulihkan dengan `git checkout`. Catatan metodologi: Blade memakai waktu ubah berkas dalam detik untuk
membuang cache, jadi mutasi dan pemulihan yang berselang < 1 detik bisa memberi hasil basi (satu "lolos" palsu pada M23 teramati dan hilang setelah jeda 1,5 detik).
