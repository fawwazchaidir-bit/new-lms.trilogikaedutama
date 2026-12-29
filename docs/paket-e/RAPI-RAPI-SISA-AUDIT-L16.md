# Rapi-rapi: sisa audit PR #71 sampai #75 (butir K1-K6, A1-A6, B1)

Dokumen developer untuk PR "Rapi-rapi". Dasar: `aed5efe` (= `main` sesudah L-13, L-15, L-16a/b/c/d, L-17). Isinya: ringkasan, tabel butir (sumber audit -> perubahan -> tes -> angka terukur), keputusan, usulan, tes lama yang berubah, hal yang belum terverifikasi, checklist rilis, dan cara membalik tiap butir.

Sumber butir: bagian "Keputusan pemilik dan merge" di audit PR #71 (26 Des), #72/#73 (26 Des), #74 (27 Des), dan #75 (27 Des 2026). Pemilik memutuskan butir-butir itu dikumpulkan dalam satu PR rapi-rapi. Semua angka di bawah DIUKUR di Chromium + Playwright (MariaDB 10.11 dan MySQL 8.0.46 untuk tes PHP) pada server uji lokal, kecuali yang ditandai `unverified`. Bukti ada di `docs/paket-e/bukti-rapi-rapi/`; harness yang dapat diulang di `docs/paket-e/harness-rapi-rapi/`.

## 1. Ringkasan

- **Satu PR, 15 butir, tanpa migrasi.** Kelas (K1-K6): angka "n/N terjawab", `aria-pressed`, dan teks dialog kirim Pre/Post-Test kini ikut seketika di klien; berkas tugas harian lama dihapus saat kirim ulang; batas piksel viewer PDF 9 juta di layar sentuh; `<html lang="id">` di layout symposium. Panel admin (A1-A6): `min-w-0` polos dikembalikan, padding kontainer 16 px di HP, tombol hover tampak saat fokus papan ketik, tombol hapus gambar 44 px, form Nilai Tugas Harian membungkus kotak info, Hitung Ulang 44 px. Bundel (B1): SortableJS dan Trix dari bundel Vite lokal, bukan CDN.
- **Aturan server, penilaian, kewenangan L-13, uang, webhook, FMS, notifikasi tidak berubah.** `app/` hanya `app/Livewire/Classroom/Show.php` (K4). Diff 0 byte untuk `routes/`, `database/`, `config/`, `composer.*`, `phpunit.xml`, `.github`, `app/Support/` (termasuk `Kewenangan.php`), `app/Policies/`, `app/Providers/`, `PengelolaAkun.php`, kode uang D3, `Enrollment.php`, dan `resources/js/certificate-validate.js` (dicek `git diff --stat aed5efe...HEAD -- <jalur>` = kosong). `package.json`, `package-lock.json`, dan `vite.config.js` berubah hanya untuk B1 (dua paket, dua entri).
- **Desktop (>= 1024 px) tidak berubah** kecuali yang disengaja: A1 (mengembalikan perilaku asli), A3 (tombol tampak saat fokus papan ketik), B1 (sumber muat). Pembanding piksel SEBELUM vs SESUDAH pada 105 tangkapan layar desktop (35 halaman x 1440x900, 1280x800, 1024x768, per peran): hasil di bagian 7.
- **Tes baru 152 kasus** (7 berkas), lulus di MariaDB dan MySQL 8. **Tes lama berubah 4 metode di 3 berkas** (bagian 6), semuanya karena butirnya sendiri, tanpa dilonggarkan. Satu harness e2e lama (`harness-l16a/e2e.cjs`) dan dua dokumen (L16A, L16B) disesuaikan.
- **Tidak terverifikasi** (harus diuji di HP nyata sebelum rilis): Safari iOS, HP fisik, papan ketik virtual, VoiceOver/TalkBack, jaringan lambat nyata. S3 (tombol Simpan modal vs papan ketik) sengaja TIDAK dikerjakan. Daftar lengkap di bagian 9.

## 2. Tabel butir

Komit (awalan `Rapi-rapi:`): K1-K3 `3972e6c`, K4 `ad1916c`, K5 `48c8d0d`, K6 `59fbbad`, A1 `e992012`, A2 `9b3cb9c`, A3 `c9a3ac8`, A4 `39de458` (+ `676d91a`), A6 `028a15b`, A5 `0fb12fc`, B1 `3846b58` dan `da9891a`, build `32b55a5`. Kolom "Sebelum" = `aed5efe` (dijawab dari berkas npm bila menyangkut CDN), "Sesudah" = HEAD. "e2e" = `docs/paket-e/harness-rapi-rapi/e2e.cjs` (keluaran lengkap: `bukti-rapi-rapi/e2e-keluaran.txt`).

| Butir | Sumber audit | Perubahan | Berkas | Tes PHPUnit | Angka terukur (e2e) |
|---|---|---|---|---|---|
| **K1** | #71 MINOR 1 | Jumlah "n/N terjawab" (bar waktu) dan "x/y soal dijawab" (bar kirim) dihitung di Alpine: jawaban yang sudah dikonfirmasi server (`$wire.answers`) digabung pilihan lokal yang belum dibalas (`p`), sebagai himpunan id soal. Isi dari server tetap sebagai isi awal. `selectOption`, penilaian, simpan otomatis, pewaktu, penguncian tidak diubah. `quiz-player` tidak perlu diubah (sudah lokal) | `post-test-player`, `pre-test-player` | `RapiRapiTesAlpineTest` (32) | jaringan 3000 ms: angka berubah setelah **3147 ms (Post) / 3135 ms (Pre)** -> **56 / 55 ms**; kuis 52 ms (tetap). Dua ketukan soal berbeda: tidak pernah turun; ganti jawaban soal sama: dihitung sekali; server 500: 3 -> 4 -> kembali 3; ketukan saat poll tertahan: tidak mundur |
| **K2** | #71 MINOR 2 | Teks dialog kirim: tiga templat (semua, kosong, habis) ditulis sekali di Blade; klien memilih menurut jumlah kosong sekarang dan waktu klien (`habis` = pewaktu 0). Saat waktu habis dialog tidak lagi menyebut "Selama waktu masih ada". Peringatan lama kembali di semua cabang: Pre "Pre-Test hanya bisa dikerjakan 1 kali.", Post "Jawaban tidak dapat diubah setelah submit." Tombol kirim `wire:ignore` + `x-effect` yang mengisi `wire:confirm`. Aturan server tidak berubah (S2 pemilik) | idem | idem | dialog saat klien 0 detik, SEBELUM: `9 soal belum dijawab. Selama waktu masih ada, tes baru bisa dikirim ...` (tanpa peringatan); SESUDAH: `9 soal belum dijawab. Waktu sudah habis: soal kosong tidak mendapat poin. Yakin ingin submit? Jawaban tidak dapat diubah setelah submit.` Semua terjawab: `Yakin ingin submit? <peringatan>` (tidak berubah). Pada 300 ms sesudah ketukan dialog menyebut jumlah kosong yang BENAR (SEBELUM: lebih satu) |
| **K3** | #71 MINOR 4 | `:aria-pressed="dipilih($el)"` di samping atribut statis dari server: pilihan lokal mendahului jawaban server | idem | idem | `aria-pressed="true"` setelah **3147 / 3135 ms -> 56 / 55 ms**; 48 pilihan semuanya `true`/`false`; jumlah `true` = jumlah terjawab |
| **K4** | #74 S29 | Berkas tugas harian LAMA dihapus SESUDAH baris menunjuk berkas baru (pola Tugas Akhir). Penjaga: hanya di bawah `lesson_submissions/` tanpa `..`, hanya bila beda dengan jalur baru, hanya bila tidak dirujuk baris lain, per disk tempat berkas ada (`local`, `public` untuk data lama). DB gagal: berkas BARU dibuang, lama utuh. Hapus gagal: hanya dicatat. Metode penghapus `protected` (bukan aksi Livewire). Tugas `graded` tetap tidak bisa diganti | `app/Livewire/Classroom/Show.php` | `RapiRapiTugasHarianBerkasLamaTest` (19, `Storage::fake`) | kirim 3 kali lewat peramban: berkas di disk privat **3 -> 1** (1 baris); berkas peserta lain tidak tersentuh |
| **K5** | #74 S32 | Penjepit KEDUA khusus `(pointer: coarse)` (deteksi yang sama dengan Hand Tool L-16b): 9 juta piksel x 4 B = 36 MB (dari 64 MB). Blok desktop 16 juta tidak disentuh | `resources/js/pdf-viewer.js` (+ build) | `RapiRapiViewerPdfSentuhTest` (5) | 390x844 DPR 3 zoom 300%: kanvas **15,99 -> 9,00 juta piksel**; zoom 100/200%: 1,78/7,12 (tetap); 360x640 DPR 2: 0,67/2,68/6,02 (tetap); desktop 1440 zoom 300%: 12,05 (tetap) |
| **K6** | #72/#73 S27 | `<html lang="id">` pada `layouts/symposium` (beranda, `/about`, `/courses`, promo, Pusat Bantuan, validasi sertifikat). Sapuan 16 dokumen HTML: hanya ini yang salah | `layouts/symposium.blade.php` | `RapiRapiLangDokumenTest` (12) | 5 halaman symposium `en` -> `id`; login, register, layout user dan admin sudah `id` |
| **A1** | #75 MINOR 1 | Pembungkus judul kursus kembali `min-w-0` polos (`min-w-0 max-lg:max-w-[8rem]`). Sapuan `git diff e9436b9..aed5efe` view admin: hanya kasus ini yang dulu polos lalu menjadi `max-lg:` | `course-manager.blade.php` | `RapiRapiPanelAdminStrukturTest`, tes CSS build | `min-width` terhitung 1440/1280/1024: **`auto` -> `0px`**; 360: `0px` (tetap). Piksel 1440/1280/1024: 0 beda (cacat laten) |
| **A2** | #75 S4 | `max-lg:!px-4` pada kontainer isi DAN banner galat Midtrans (agar sejajar) | `layouts/admin`, `components/admin/midtrans-config-alert` | idem | lebar isi 360: **304 -> 328**; 320: 264 -> 288; 390: 334 -> 358; 1440 (1128) dan 1024 (712) tetap; banner sejajar (kiri 16 = 16 di 360, 284 = 284 di 1440) |
| **A3** | #75 S6 | `group-focus-within:opacity-100` pada 5 lokasi (3 tombol baris pelajaran, hapus gambar Kurikulum, hapus gambar Artikel Bantuan), DITARUH tepat sebelum `opacity-0` supaya tes L-16d tidak berubah | `course-curriculum`, `article-manager` | idem + per peran | Tab sungguhan, 1440 dan 1024: opasitas Pratinjau/Ubah/Hapus **0,0,0 -> 1,1,1**, blur kembali 0; tombol hapus gambar: hanya yang fokus (1,0,0) |
| **A4** | #75 S15 | Tombol hapus gambar `max-lg:-top-5 max-lg:-right-5 max-lg:w-11 max-lg:h-11 max-lg:z-[1]`; baris gambar `max-lg:pt-3` | idem | idem + per peran | **24x24 -> 44x44** di 320/360/390/640x360; menutup **9%** gambar 80 px (SEBELUM 4%); 100% titik lingkaran terjangkau; tanpa irisan dengan label; tanpa gulir mendatar; di irisan dengan bilah Simpan/Batal ketukan tetap milik bilah (6/6); desktop tetap 24 |
| **A5** | #75 MINOR 4, S16 | `<form wire:submit.prevent="saveGrading" class="p-6 space-y-6">` membungkus kotak info, isian, dan bilah; `max-lg:contents` dihapus; bilah `!mt-4`; tombol "Unduh Hasil Tugas" `type="button"` | `lesson-submission-manager` | idem + per peran | jarak kotak info -> isian di HP **0 -> 24 px** (= desktop); isian -> isian 16; isian -> bilah 16; `display: contents` -> `block`; klik Unduh hanya `downloadFile` (tidak ikut `saveGrading`); 360x640, 640x360, 320x568, 1440 |
| **A6** | #75 S17 | `max-lg:min-h-11 max-lg:px-3` pada tombol Hitung Ulang per baris | `course-grade-viewer` | idem + per peran | 360 dan 320: **37x32 -> 61x44**; 1440: 74x16 (tetap) |
| **B1** | #75 S11 | `sortablejs@1.15.0` dan `trix@2.0.8` (PERSIS versi CDN) lewat dua entri Vite (`admin-editor.js`, `admin-editor.css`); tiga tag CDN dihapus; hanya `layouts/admin` yang memuatnya; `window.Sortable`/`window.Trix` dipasang | `package.json`, `package-lock.json`, `vite.config.js`, `resources/js/admin-editor.js`, `resources/css/admin-editor.css`, `layouts/admin` | `RapiRapiBundelEditorTest` (28) | permintaan CDN **3 (2 origin luar) -> 0**; bundel 208.550 B js (53.276 B gzip) + 17.885 B css (4.034 B gzip) = **57.310 B gzip** vs CDN 59.543 B gzip; modul ditahan 3000 ms: Sortable terpasang 4/4, nol galat; seret mouse (urutan berubah, tersimpan), seret sentuh (geser dari handle menggulir 135 px; tahan 300 ms lalu seret mengubah urutan); Trix tampil (14 tombol), mengetik, disimpan (pelajaran dan artikel); situs publik dan kelas tidak memuat bundel |

Build: `public/build` dibangun ulang dari pohon bersih (`npm ci` dari lock, `storage/framework/views` kosong, `vendor` ada karena Tailwind memindai view paginasi vendor). Perubahan terhadap `aed5efe`: `app-*.css` (kelas A1-A6), `pdf-viewer-*.js` (K5), dua berkas `admin-editor-*` baru (B1); `app-*.js`, `certificate-validate`, `lesson-video`, `program-page`, `tracking`, dan chunk PDF.js tidak berubah (nama berhash sama).

## 3. Keputusan (D*)

Keputusan yang diambil dalam pengerjaan (pemilik sudah menyetujui butirnya; yang di bawah adalah pilihan rancangan di dalam butir). Bawaan paling konservatif.

| # | Keputusan | Alasan |
|---|---|---|
| D1 | K1: hitungan di Alpine dari `$wire.answers` UNION `p` sebagai himpunan id soal; teks dari server dipertahankan sebagai isi awal | ganti jawaban tidak dihitung dua kali; server gagal -> angka server; tanpa JS tetap benar; tes `assertSee` lama tetap lulus |
| D2 | K2: cabang `habis` memuat kembali "Yakin ingin submit?" dan kalimat "Waktu sudah habis: soal kosong tidak mendapat poin." | saat tenggat lewat server MENERIMA kirim (S2 pemilik: terkirim otomatis), jadi dialog bukan lagi ajakan untuk sesuatu yang pasti ditolak (alasan L-16a D19 menghapusnya) |
| D3 | K2: peringatan Post-Test = "Jawaban tidak dapat diubah setelah submit." (bukan "1 kali") | riwayat git (`git log -S`): Post-Test tidak pernah memuat "hanya bisa dikerjakan 1 kali" (boleh diulang); Pre-Test memuatnya sejak `7d2785d` |
| D4 | K2: tombol kirim `wire:ignore` + `x-effect="$el.setAttribute('wire:confirm', ...)"` | Livewire 3.7.3 membaca `wire:confirm` sekali dan menginisialisasi ulang hanya bila atribut BERUBAH lewat `setAttribute`; morph server menimpa atribut dengan teks basi (terukur) kecuali tombol di-`wire:ignore` |
| D5 | K4: berkas lama dibaca dari `$existing` (pembacaan awal permintaan); penghapus `protected`; hanya `lesson_submissions/`; tidak menghapus jalur yang masih dirujuk baris lain | balapan dua tab paling buruk meninggalkan satu berkas yatim, tidak pernah menghapus berkas yang masih dirujuk; `public` = pertahanan data lama |
| D6 | K5: `(pointer: coarse)` (bukan `any-pointer`), 9.000.000 piksel, dievaluasi tiap render | konsisten dengan Hand Tool L-16b; laptop layar sentuh berpointer mouse tidak ikut terjepit; 9 juta = usul auditor (8-10 juta) |
| D7 | K6: hanya `layouts/symposium` diubah (nilai tetap `id`) | sapuan 16 dokumen: login/register/email/program sudah `id`; tujuh layout lain mengikuti locale `id` yang dikunci di `config/app.php` |
| D8 | A2: banner Midtrans ikut `max-lg:!px-4`; kelas ditaruh di AKHIR daftar kelas | agar banner tidak meleset 12 px dari isi; `MidtransConfigCheckTest` mengunci awalan `container mx-auto px-6 py-8` |
| D9 | A3: `group-focus-within` (bukan `group-has-[:focus-visible]`), diletakkan tepat sebelum `opacity-0` | butir meminta `focus-within`; penempatan itu menjaga dua tes L-16d yang mencocokkan urutan kelas. Efek samping dicatat: tombol juga tampak setelah KLIK mouse selama fokus masih di baris |
| D10 | A4: `max-lg:z-[1]` (bukan `z-10`) dan `max-lg:pt-3` pada baris gambar | `z-10` menimpa bilah Simpan/Batal yang menempel dan mencegat ketukannya (ditemukan peninjau, terukur); `z-[1]` setara bilah dan bilah menang karena lebih akhir di DOM; `pt-3` membebaskan label "Gambar dalam Artikel" dari lingkaran yang menjorok 20 px |
| D11 | A5: `<form>` membungkus kotak info + isian + bilah; bilah `!mt-4`; Unduh `type="button"` | `display: contents` menghilangkan margin dan semantik formulir; tanpa `type` tombol Unduh menjadi submit implisit (terukur: satu klik memanggil `downloadFile` DAN `saveGrading`); `!mt-4` menjaga jarak isian -> bilah 16 px |
| D12 | B1: CSS Trix lewat entri CSS TERSENDIRI (bukan `import` dari JS); paket di `dependencies`, versi persis tanpa `^` | entri JS yang mengimpor CSS membuat tes manifest `ProgramPreviewScriptTest` gagal (CSS tidak menjadi `file` entri) dan tidak perlu mengubah tes itu; konsisten dengan `pdfjs-dist` |
| D13 | B1: bundel dimuat di SEMUA halaman admin, tidak di situs publik/kelas | paritas dengan CDN sekarang (juga dimuat di semua halaman admin); impor dinamis per halaman = usul U6 |
| D14 | Harness: "admin biasa" = akun demo `mike@trilogika.id` yang dijadikan admin lewat `PengelolaAkun`; TIDAK menjalankan `seed-l16d.php` pada DB harness | `SeedGuard` (tanpa jalan pintas) menolak `seed-l16a.php --reset` bila ada akun yang bukan akun demo; akun `admin@` baru akan dihitung sebagai bukan demo |

## 4. Usulan (U*, tidak dikerjakan)

| # | Usulan | Catatan |
|---|---|---|
| U1 | `certificate-validate.js` juga dijepit 9 juta piksel di layar sentuh | dilarang butir (file tidak boleh diubah); punya `MAX_PIXELS` sendiri (16 juta). Tindak lanjut bila uji HP nyata menunjukkan masalah memori |
| U2 | Perintah artisan (dry-run) pembersih berkas yatim `storage/app/private/lesson_submissions/` | K4 hanya mencegah yatim BARU; kirim ulang sebelum perbaikan meninggalkan berkas yang memakan kuota cPanel. Bandingkan jalur berkas dengan `lesson_task_submissions.file_path` |
| U3 | A3 dengan `group-has-[:focus-visible]` (hanya fokus papan ketik, bukan klik) | Tailwind terkunci 3.4.19 mendukungnya; bawaan mengikuti butir (`focus-within`) |
| U4 | K5: jepit ke `max(9 juta, ukuran CSS)` agar rasio piksel kanvas tidak < 1,0 di tablet/layar sentuh besar | terukur di dokumen L16B: tablet 768 DPR 2 zoom 300%: 1,12; layar 1440 DPR 1 berpenunjuk sentuh zoom 300%: 0,86 (kembali tajam di 100%). Kompromi diterima karena 9 juta = usul audit |
| U5 | Matikan lampiran berkas Trix (`trix-file-accept` -> `preventDefault`) | lampiran tanpa URL tersimpan di HTML sebelum disaring `RichText`; tidak ada kode unggah lampiran Trix di repo (`trix-attachment-add` tidak dipakai), jadi B1 tidak mengubah apa pun di sini |
| U6 | Muat Trix/Sortable hanya di halaman yang memerlukan (impor dinamis) | bundel kini dimuat di semua halaman admin (paritas dengan CDN) |
| U7 | Area sentuh transparan 44 px dengan ikon 24 px untuk tombol hapus gambar (tanpa menjorok keluar) | alternatif A4 yang tidak mengubah tata letak gambar; mengubah markup tombol |
| U8 | Di luar daftar: kartu pengganti tabel Kursus (S1), S3 (tombol Simpan modal vs papan ketik virtual), label WhatsApp (S7), #71 S6 (bar tidak menempel saat layar miring) | perlu HP nyata atau keputusan produk; sengaja tidak dikerjakan |
| U9 | Uji otomatis `x-data` Pre/Post-Test (`xdata-perilaku.cjs`) dijalankan di CI | CI tidak memasang Node untuk job tes; dijalankan manual |

## 5. Rincian teknis yang perlu diketahui pemeliharaan

- **K1-K3 memakai API publik Livewire** `$wire.answers` (reaktif) dan perilaku `MutationObserver` Alpine untuk `wire:confirm` (versi terkunci Livewire 3.7.3 / Alpine 3.15.3). Bila versi naik dan perilaku itu berubah, dampak terburuk: dialog kembali ke teks dari server (aman, tidak merusak). `x-data` akar tetap KONSTAN (tanpa `{{`), sama antara Pre dan Post (dijaga tes), karena bila berubah antar-render Alpine membuat objek data baru.
- **Pewaktu**: hitung mundur, `$watch`, `tick`, `visibilitychange`, dan `$wire.submitXxx()` tidak diubah; hanya `x-effect="habis = seconds <= 0"` ditambahkan.
- **K4**: baris `store('lesson_submissions', 'local')` dan aturan validasi tidak diformat ulang (dikunci `UnggahTugasHarianTest`).
- **B1 urutan muat**: modul Vite defer berjalan sesudah dokumen diurai tetapi sebelum `DOMContentLoaded`; Livewire memulai Alpine pada `DOMContentLoaded`, jadi `window.Sortable` dan elemen `<trix-editor>` sudah ada sebelum `x-init` Blade mana pun. Terbukti dengan aset ditahan 3000 ms.
- **Build**: pohon bersih `aed5efe` yang dibangun dengan `npm ci` yang sama menghasilkan `public/build` identik byte dengan yang di-commit di `aed5efe`; jadi selisih build PR ini murni dari sumber. Tailwind memindai `vendor` (view paginasi): bangun tanpa `vendor` menghasilkan CSS berbeda.

## 6. Tes

### 6.1 Tes baru (152 kasus; MariaDB dan MySQL 8: 152 lulus keduanya)

| Berkas | Kasus | Butir |
|---|---|---|
| `tests/Feature/Kelas/RapiRapiTesAlpineTest.php` | 32 | K1, K2, K3 (+ aturan server tidak berubah, waktu dibekukan `Carbon::setTestNow`) |
| `tests/Feature/Kelas/RapiRapiTugasHarianBerkasLamaTest.php` | 19 | K4 (`Storage::fake`; penjaga penghapus dipanggil langsung lewat refleksi) |
| `tests/Feature/Kelas/RapiRapiViewerPdfSentuhTest.php` | 5 | K5 (sumber dan `public/build`) |
| `tests/Feature/Mobile/RapiRapiLangDokumenTest.php` | 12 | K6 (sapuan 16 dokumen + HTML nyata) |
| `tests/Feature/Mobile/RapiRapiPanelAdminStrukturTest.php` | 15 | A1-A6 (kelas persis, CSS build) |
| `tests/Feature/Mobile/RapiRapiPanelAdminPerPeranTest.php` | 41 | A1-A6 per peran (superadmin, admin, instruktur pemilik, instruktur lain, peserta, nonaktif): kewenangan dan data tidak berubah |
| `tests/Feature/Mobile/RapiRapiBundelEditorTest.php` | 28 | B1 (versi pasti, lock, entri Vite, manifest, layout, respons HTTP per peran) |

Tes ini juga diperkuat oleh audit mutasi atas 207 mutan kode produksi (komit `7d819fa`, `2f46e64`, `ef0f0e6`): penyintas bermakna kini punya tes pembunuh.

### 6.2 Tes lama yang berubah (satu per satu; perubahan minimal, tidak ada asersi yang dilemahkan, dihapus, atau di-skip)

`git diff --name-status aed5efe...HEAD -- tests` = 7 `A` dan 3 `M`:

| Berkas::metode | Butir | Mengapa | Perubahan |
|---|---|---|---|
| `tests/Feature/Kelas/TesHpStrukturTest::test_konfirmasi_kirim_menyebut_jumlah_soal_kosong_dan_jujur_bahwa_server_menolak` | K2 | tes itu mengunci teks dialog yang justru diganti butirnya | harapan cabang soal kosong kini `"{kosong} soal belum dijawab. {syarat} {peringatan}"`; variabel `$peringatan` (kalimat yang sudah dipakai cabang "semua terjawab" pada tes yang sama) dihitung lebih awal; asersi `assertStringNotContainsString('Yakin ingin submit', ...)` tetap |
| `tests/Feature/Mobile/KartuAdminStrukturTest::test_utilitas_penyelamat_hp_di_kursus_dan_tugas_akhir_berawalan_max_lg` | A1 | tes itu mengunci cacatnya sendiri (`max-lg:min-w-0`) | dua asersi bentuk lama dan baru DITUKAR (wajib `<div class="min-w-0 max-lg:max-w-[8rem]">`, dilarang `<div class="max-lg:min-w-0 max-lg:max-w-[8rem]">`); asersi `max-lg:min-w-0 flex-1` dan Tugas Akhir di metode itu utuh |
| `tests/Feature/Mobile/PanelAdminSentuhModalStrukturTest::test_sortable_kurikulum_memakai_handle_delay_dan_hanya_sentuh` | B1 | asersi terakhir mengunci string CDN jsdelivr di layout | diganti dua asersi setara: layout memuat `'resources/js/admin-editor.js'` dan `admin-editor.js` memuat `window.Sortable = Sortable;` (versi dikunci tes baru); asersi opsi Sortable dan handle utuh |
| `tests/Feature/Mobile/PanelAdminSentuhModalStrukturTest::test_isi_modal_tidak_melebar_dan_bilah_simpan_tidak_terjebak_di_form_yang_mulai_di_bawah_layar` | A5 | asersi terakhir mengunci `<form ... class="space-y-4 max-lg:contents">` | diganti: wajib `<form wire:submit.prevent="saveGrading" class="p-6 space-y-6">` dan DILARANG `max-lg:contents` (lebih ketat); asersi modal Kursus di atasnya utuh |

Dijalankan sesudahnya: tiga berkas itu, 119 tes (1.597 asersi), lulus di MariaDB dan MySQL 8. Tes lama yang SENGAJA dijaga agar tidak berubah lewat rancangan (urutan kelas A3, entri CSS terpisah B1, awalan kelas A2, tiga asersi `MAX_PIXELS` desktop K5): `PanelAdminSentuhModalPerPeranTest`, `ProgramPreviewScriptTest`, `ViewerPdfHpStrukturTest`, `ValidasiSertifikatBundelTest`, `MidtransConfigCheckTest`, `UnggahTugasHarianTest`.

Selain tes PHPUnit: `docs/paket-e/harness-l16a/e2e.cjs` (bukan tes CI) disesuaikan dua tempat: regex teks dialog menerima kedua peringatan, dan syarat tunggu "server sudah membalas" tidak lagi memakai `aria-pressed` (kini lokal seketika) melainkan hilangnya kelas lokal; pemeriksaan sesudahnya tidak dilonggarkan (hasil 77/81 -> 81/81). Dokumen `L16A-KERANGKA-KELAS-DAN-TES-HP.md` dan `L16B-PDF-MATERI-TUGAS-HP.md` diberi catatan bahwa teks dialog lama dan batas piksel PDF sudah diganti.

### 6.3 Suite penuh

Hasil suite penuh pada kepala cabang sebelum digabung dengan `main` terbaru (dasar `aed5efe`; 26 komit): **7.428 lulus, 0 gagal, 83.266 asersi di MariaDB 10.11 (1.131 dtk) dan di MySQL 8.0.46 (1.335 dtk)**; baseline 7.276 tes dan 80.578 asersi, jadi naik 152 tes dan 2.688 asersi (termasuk dua asersi tambahan di tes lama). Hasil suite penuh pada pohon HASIL GABUNGAN dengan `main` (PR 76 sampai 79) dicatat di badan PR, bukan di dokumen ini. Tahap bukti menjalankan berkas yang disebut di 6.1 dan 6.2 (hasil di atas) dan, sebagai pelengkap, seluruh `tests/Feature/Mobile`, `tests/Feature/Kelas`, `tests/Feature/Kewenangan`, `MidtransConfigCheckTest`, dan `ProgramPreviewScriptTest`: **1.261 tes (14.146 asersi, 53 berkas), lulus di MariaDB dan MySQL 8** (`bukti-rapi-rapi/tes-keluaran.txt`). Build ulang dari keadaan bersih (`storage/framework/views` dikosongkan, `npm run build`) tidak mengubah `git status public/build` (kosong).

## 7. Bukti (`docs/paket-e/bukti-rapi-rapi/`)

| Berkas | Isi |
|---|---|
| `e2e-keluaran.txt` | keluaran penuh `e2e.cjs` putaran akhir (semua kelompok, PX, banner, K4) terhadap SESUDAH dengan SEBELUM sebagai pembanding: **99 lulus, 0 gagal, 0 dilewati** (ringkasan di bagian 7.1) |
| `e2e-keluaran-putaran1.txt` | putaran penuh sebelumnya (98 lulus, 1 gagal: PX pada toleransi 0 murni, lihat bagian 8); disimpan supaya riwayat kriteria PX terlihat |
| `tes-keluaran.txt` | ringkasan PHPUnit tahap bukti: 7 berkas baru (152), 3 berkas lama yang berubah (119), direktori Mobile/Kelas/Kewenangan (1.261), MariaDB dan MySQL 8 |
| `piksel-desktop.txt` | daftar 105 tangkapan layar desktop (peran, halaman, ukuran) dengan jumlah piksel beda (toleransi 0) |
| `xdata-perilaku-keluaran.txt` | keluaran `xdata-perilaku.cjs --mutan` (uji perilaku objek `x-data` tanpa peramban; 11 dari 12 mutan terdeteksi, satu ekuivalen) |
| `dialog-k2.json` | teks dialog kirim (`confirm()` asli ditangkap; dialog asli tidak tampak di tangkapan layar headless) SEBELUM vs SESUDAH |
| `*-sebelum-sesudah.jpg` (8 berkas, total sekitar 450 KiB) | HP 390x844 DPR 2 (A2 di 360x640; desktop 1440x900): pemutar tes di jaringan lambat, admin 360 (padding), hapus gambar artikel, form Nilai Tugas Harian, Hitung Ulang (bingkai merah = kotak sentuh), seret Kurikulum, fokus papan ketik, modal Trix |

Cara mengulang: `docs/paket-e/harness-rapi-rapi/README.md` (DB uji sementara, dua server SEBELUM/SESUDAH pada DB dan storage yang sama, `node e2e.cjs`, `node bukti.cjs`).

### 7.1 Ringkasan angka e2e

Lihat `e2e-keluaran.txt` untuk baris per pemeriksaan. Penting:

- **Kelas (K1-K6)**: angka berubah **56 ms (Post) dan 55 ms (Pre)** pada jaringan 3000 ms, SEBELUM 3147 dan 3135 ms; dialog 300 ms sesudah ketukan: SEBELUM menyebut satu soal kosong terlalu banyak; K4 3 -> 1 berkas; K5 15,99 -> 9,00 juta piksel (hanya sentuh DPR 3 zoom 300%).
- **Admin (A1-A6)**: sesuai tabel bagian 2, di 320x568, 360x640, 390x844, 640x360, dan 1440x900/1280x800/1024x768 untuk desktop.
- **B1**: nol permintaan CDN, Sortable 4/4, seret mouse dan sentuh, Trix tersimpan.
- **PX** (selisih piksel desktop, toleransi 0): 35 halaman x 3 ukuran = 105 tangkapan layar SEBELUM vs SESUDAH. Cakupan per peran: superadmin (10 halaman: Kursus, Kurikulum, modal pelajaran dengan Trix, Nilai, Tugas Harian, modal Nilai Tugas Harian, Artikel Bantuan, modal artikel, Post-Test admin, Pengguna), admin biasa (6), instruktur pemilik (5), instruktur lain (3), publik (beranda, `/about`, katalog), peserta (Post-Test awal/berjalan/hasil, Pre-Test awal/berjalan/hasil, viewer PDF, kuis awal). Hasil: **103 dari 105 identik pada toleransi 0 dan 105 dari 105 pada toleransi 1 tingkat per kanal** (dua selisih sebesar 2 piksel dan 1 tingkat, derau render, bagian 8). Tidak ada halaman desktop yang berubah, termasuk Kursus (A1), Kurikulum dengan modal Trix (B1), modal Nilai Tugas Harian (A5), dan viewer PDF (K5); A3 hanya berbeda saat fokus papan ketik (bukan di tangkapan statis).

## 8. Catatan pembuatan bukti (jujur)

- **Selisih piksel pada toleransi 0: derau render 1 tingkat, bukan perubahan desktop.** Modal Nilai Tugas Harian (3 peran x 3 ukuran = 9 tangkapan per pengambilan) memberi hasil berbeda untuk berkas yang sama pada empat pengambilan PX: (1) PX tersendiri pertama: 3 dari 9 berbeda (1440 superadmin, 1440 instruktur pemilik, 1280 superadmin); (2) ulang khusus modal dan kuis (12 tangkapan): 0 berbeda; (3) putaran e2e penuh pertama (`e2e-keluaran-putaran1.txt`): 1 berbeda (1280 instruktur pemilik); (4) putaran akhir: 2 berbeda (1440 admin dan superadmin). Setiap selisih = **2 piksel, 1 tingkat dari 255 pada satu kanal**, pada anti-alias teks badge "Pending" di tabel yang berada di bawah lapisan `bg-black/60` modal; berpindah-pindah antar-pengambilan, jadi tidak deterministik (penyebab pastinya tidak dicari). Karena itu asersi PX memakai toleransi 1 tingkat per kanal (105 dari 105 identik), dan angka toleransi 0 (103 dari 105 identik, 4 piksel seluruhnya) dicetak terpisah sebagai INFO; selisih > 1 tingkat tidak dimaafkan. Putaran e2e penuh pertama (98 lulus, 1 gagal) masih memakai toleransi 0 sebagai asersi; kriteria diubah SESUDAH terlihat bahwa selisihnya derau, dan perubahan itu dinyatakan di sini.
- **Satu artefak harness ditemukan dan diperbaiki**: `kelas-kuis-awal` di pengambilan PX pertama berbeda 166.950 piksel. Peserta kuis (`alice`) masih punya percobaan yang dimulai uji K1 sebelumnya; pemuatan pertama (SEBELUM) mengirim otomatis percobaan yang kedaluwarsa sehingga pemuatan kedua (SESUDAH) melihat layar hasil. Harness kini mengatur ulang peserta itu sebelum tiap tangkapan.
- **Harness lama L16a tidak bisa dipakai bersama `seed-l16d.php`** pada DB yang sama (lihat D14): ini keterbatasan alat uji, bukan produk. `SeedGuard` sengaja tanpa jalan pintas dan tidak diubah.
- **SEBELUM memakai CDN yang dijawab dari berkas npm versi sama** (sandbox tidak menjangkau unpkg/jsdelivr). Selisih byte dengan CDN asli `unverified`; `Sortable.min.js` dari npm sha256-nya sama dengan yang tercatat di dokumen L16D.
- **Lighthouse tidak dijalankan.** Perubahan B1 menyangkut CDN yang tidak terjangkau dari sandbox, jadi perbandingan waktu muat SEBELUM/SESUDAH tidak sah di sini; yang diukur adalah bobot berkas (gzip 59.543 -> 57.310 B) dan jumlah permintaan luar (3 -> 0).
- Tidak ditemukan cacat produk baru selama pembuatan bukti. Satu cacat produk ditemukan peninjau SEBELUM tahap ini dan sudah diperbaiki: `max-lg:z-10` pada tombol hapus gambar menimpa bilah Simpan/Batal (`676d91a`, D10); e2e membuktikan 6 dari 6 titik irisan kini milik bilah.

## 9. Tidak terverifikasi (`unverified`)

- **Safari iOS dan Chrome Android nyata**: dialog `confirm()` asli (hanya teksnya yang dibaca di Chromium), sentuh dan seret SortableJS, perilaku `aria-pressed` pada VoiceOver/TalkBack. Chromium + emulasi sentuh (`isMobile`, `hasTouch`) bukan pengganti.
- **HP fisik dan memori nyata** HP RAM 2-3 GB (K5 diukur sebagai ukuran kanvas, bukan memori proses).
- **Papan ketik virtual**: tombol Simpan modal yang tertutup papan ketik (S3) sengaja TIDAK dikerjakan; Trix diketik di HP nyata belum dicoba.
- **VoiceOver/TalkBack** pada `<form>` Nilai Tugas Harian: yang dibuktikan hanya bahwa form kini `display: block` dan membungkus isian.
- **Jaringan lambat nyata**: di sini `page.route` menahan balasan `/livewire/update` 3000 ms; perilaku di 3G nyata, paket hilang, dan tab berpindah belum diuji.
- **Byte CDN asli** (lihat bagian 8) dan **`env(safe-area-inset-*)`** / `dvh` dinamis (tidak ada `dvh` baru di PR ini).
- Efek reset `habis` pada pewaktu bila resinkron server membawa `seconds > 0` tidak diuji terpisah (dampak terburuk: dialog menyebut "waktu habis" sampai balasan berikutnya).

## 10. Checklist rilis

1. **Unggah seluruh `public/build/`** (termasuk `manifest.json` dan dua berkas `admin-editor-*`). Hosting cPanel tidak punya Node; yang berjalan adalah build yang di-commit.
2. **Jangan menghapus aset lama di `public/build/assets/` pada rilis yang sama.** Halaman yang masih terbuka di peramban peserta memuat nama berhash lama (`app-CMawkduA.css`, `pdf-viewer-CHNONlNl.js`); hapus sesudah beberapa hari.
3. **Rilis di luar jam ramai** (peserta sedang mengerjakan Pre/Post-Test): tidak ada perubahan server pada tes, tetapi halaman tes yang sudah terbuka tetap memakai JS lama sampai dimuat ulang (aman, tanpa perubahan kontrak).
4. **Tanpa migrasi, tanpa `composer install`, tanpa perintah artisan.** View Blade dikompilasi ulang otomatis; bila cache view dipakai, hapus `storage/framework/views/*.php`.
5. **Uji HP nyata (wajib, lihat bagian 9)** pada iPhone (Safari) dan Android (Chrome): Pre/Post-Test di jaringan lambat (angka terjawab dan pilihan seketika; dialog kirim, termasuk saat waktu habis), viewer PDF zoom 300% di HP RAM kecil (tidak macet), admin di 360 px (padding, hapus gambar artikel, form Nilai Tugas Harian, Hitung Ulang), seret urutan pelajaran di sentuh, dan mengetik di editor Trix.
6. **Sesudah rilis**: periksa Kurikulum (seret) dan satu modal Trix di panel admin; di tab Network tidak boleh ada permintaan ke `unpkg.com` atau `cdn.jsdelivr.net`.
7. **Berkas tugas harian yatim** dari kirim ulang SEBELUM rilis ini tidak dibersihkan (usulan U2).
8. Batas unggah PHP cPanel (12M/16M) dan uji HP nyata tetap berlaku dari catatan rilis L-16.

## 11. Rollback per butir

Setiap butir satu komit khusus (bagian 2); `git revert <komit>` tanpa konflik antarbutir kecuali `public/build`. Kolom "Bangun ulang" menyatakan apakah `public/build` harus dibangun ulang (Node, di mesin developer) agar balik penuh; mengunggah hasil revert tanpa bangun ulang tetap aman bila ditandai "tidak".

| Butir | Komit | Bangun ulang? | Catatan |
|---|---|---|---|
| K1-K3 | `3972e6c` | tidak | dua berkas Blade; tes lama `TesHpStrukturTest` dan harness L16a perlu dikembalikan bersamanya |
| K4 | `ad1916c` | tidak | satu berkas PHP; berkas yang sudah dihapus tidak dapat dipulihkan (tidak ada migrasi data) |
| K5 | `48c8d0d` | **ya** | `pdf-viewer-*.js` ada di build; tanpa bangun ulang batas 9 juta tetap berlaku |
| K6 | `59fbbad` | tidak | ganti satu kata |
| A1 | `e992012` | tidak | kelas `max-lg:min-w-0` dan `min-w-0` sama-sama ada di CSS build |
| A2, A3, A4, A5, A6 | `9b3cb9c`, `c9a3ac8`, `39de458` + `676d91a`, `0fb12fc`, `028a15b` | tidak | hanya Blade; kelas yang tak terpakai di CSS build tidak berbahaya. Revert A5 mengembalikan tes `PanelAdminSentuhModalStrukturTest` lama |
| B1 | `da9891a` (layout) lalu `3846b58` | tidak untuk layout, **ya** untuk membuang paket | revert layout saja mengembalikan tiga tag CDN dan aman (aset `admin-editor-*` di build tidak terpakai); membuang paket dan entri Vite menuntut bangun ulang dan penyesuaian lock |
| Build | `32b55a5` | - | bangun ulang dari sumber hasil revert (`npm ci`, `storage/framework/views` kosong, `vendor` ada, `npm run build`) |

## 12. Hubungan dengan dokumen lain

L16A (K1-K3 mengganti teks dialog dan `aria-pressed`), L16B (K5, K4), L16D (A1-A6, B1: bagian usulan S4, S6, S11, S15, S16, S17). Dokumen kewenangan L-13 tidak disentuh.
