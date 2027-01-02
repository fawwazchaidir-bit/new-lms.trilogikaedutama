# L-20: Kebijakan Privasi LMS tayang dari berkas di repo

Tanggal: 1 Jan 2027 · Basis: `main` @ `9ad934c` · Branch: `claude/l20-kebijakan-privasi` · Pemberi tugas: pemilik · Instruksi: "Instruksi Developer L-20" (bagian 2 dan 3).

**Tanpa migrasi.** `public/build` berubah SATU aturan CSS (`.max-w-[8rem]`, untuk memotong nama akun di navbar; bagian 6c dan 7): hash CSS `app-CQH6zvdH.css` menjadi `app-MR_u0S9K.css`, JS tidak berubah, dan build segar dari `HEAD` identik dengan yang di-commit. Pelacakan Meta/GA4, alur checkout dan pembayaran, kode uang, Kewenangan, dan Policies tidak disentuh. Teks kebijakan **tidak diubah kata-katanya**.

## 1. Yang berubah

| Butir | Hasil | Berkas |
|---|---|---|
| Berkas konten | Teks final disetujui pemilik, tanpa komentar HTML di baris pertama, `{{TANGGAL_BERLAKU}}` diisi "1 Januari 2027" (bagian 5, K1). | `resources/content/kebijakan-privasi.md` |
| Pemilih sumber dan renderer | Satu kelas, satu tanggung jawab: memilih sumber lalu merender Markdown dengan `html_input=strip`, `allow_unsafe_links=false`, ekstensi `ExternalLink`, dan `soft_break` menjadi `<br>`. | `app/Support/PrivacyPolicy.php` |
| Rute | `Route::view` diganti controller satu aksi; path `/kebijakan-privasi` dan nama `privacy` tetap (dipakai banner cookie, footer program, formulir in-house). | `app/Http/Controllers/PrivacyPolicyController.php`, `routes/web.php` |
| Halaman | Satu H1 (teks dari H1 di Markdown), daftar isi bertaut, badan `prose`, tombol "Atur preferensi cookie" tetap ada. `title`, `description`, `canonical`; tanpa `noindex`. | `resources/views/legal/privacy.blade.php` |
| Konfigurasi | `tracking.privacy_policy_file` (jalur di kode, bukan `.env`); `privacy_policy` (`PRIVACY_POLICY_TEXT`) kini hanya cadangan. | `config/tracking.php`, `.env.example` |
| Footer frontend | "Kebijakan Privasi" menuju `route('privacy')`, bukan lagi artikel Pusat Bantuan. Baris alamat tidak disentuh. | `components/frontend/footer.blade.php` |
| Footer lama | Satu butir tautan di footer komponen lama (layout `landing`, belum dipakai rute mana pun). | `components/footer.blade.php` |
| Baris persetujuan | "Dengan melanjutkan, Anda menyetujui Kebijakan Privasi." (tautan ke tab baru) di checkout data dan Daftar. Bukan centang, tanpa input baru. | `checkout/data.blade.php`, `auth/register.blade.php` |
| Navbar publik | Item "Kebijakan Privasi" sejajar dengan menu utama (beranda: sesudah Bantuan; layout program: sesudah Bantuan), di desktop dan menu HP. Menu beranda kini berbahasa Indonesia (Beranda, Katalog Kelas, Tentang Kami, Bantuan, Masuk, Daftar; menu pengguna Dasbor, Ubah Profil, Keluar). Permintaan pemilik 1 Jan 2027. Bagian 6c. | `components/frontend/navbar.blade.php`, `components/frontend/mobile-menu.blade.php`, `layouts/program.blade.php` |

## 2. Urutan sumber

1. **Berkas repo** (`config('tracking.privacy_policy_file')`, bawaan `resources/content/kebijakan-privasi.md`): ada, terbaca, UTF-8, isinya tidak kosong/hanya spasi, dan hasil render memuat teks. Dirender sebagai Markdown.
2. **Cadangan `PRIVACY_POLICY_TEXT`** (`config('tracking.privacy_policy')`): hanya bila (1) tidak dapat dipakai. Ditampilkan seperti dulu: teks polos di-escape, `whitespace-pre-line`, **tidak** di-parse sebagai Markdown.
3. **"Sedang disiapkan"**: bila keduanya kosong.

Berkas hilang, direktori, kosong, tanpa teks sesudah dirender, tidak terbaca, bukan UTF-8, atau gagal dirender **tidak pernah menjadi 500**: jatuh ke sumber berikutnya. Pembedaannya:

| Keadaan berkas | Hasil | Dicatat di log (`report()`) |
|---|---|---|
| Jalur tidak dikonfigurasi, berkas tidak ada, atau berupa direktori | jatuh ke cadangan | tidak (keadaan wajar) |
| Kosong atau hanya spasi | jatuh ke cadangan | tidak |
| Tidak kosong tetapi hasil render tanpa teks (hanya komentar HTML, `<script>`, `<img>`, atau hanya `# Judul`; keadaan setengah-sunting) | jatuh ke cadangan | tidak |
| Ada tetapi tidak terbaca (izin salah di server), gagal dibaca, bukan UTF-8, atau gagal dirender | jatuh ke cadangan | **ya**, supaya halaman wajib-hukum ini tidak diam-diam berubah menjadi cadangan tanpa jejak |

Berkas ada dan terisi berarti `PRIVACY_POLICY_TEXT` tidak dipakai (boleh dikosongkan di `.env` produksi).

Satu H1 di semua kasus: untuk sumber berkas, teks H1 diambil dari `# ...` di Markdown (H1 tambahan di berkas diturunkan menjadi H2); untuk cadangan dan "sedang disiapkan" H1-nya "Kebijakan Privasi".

## 3. Cara memperbarui kebijakan

1. Sunting `resources/content/kebijakan-privasi.md` (Markdown). **Jangan memakai `.env` untuk teks panjang.**
2. Ganti tanggal di baris "Berlaku sejak: ... · Terakhir diperbarui: ..." (dua tanggal, tulis tanggal seperti "1 Januari 2027").
3. Bila teks memuat tanda bintang yang harus tampil (mis. nama tersamar `S**i R*****i`), tulis `\*` agar tidak terbaca sebagai cetak tebal. Judul bagian (`## ...`) menjadi jangkar daftar isi dan `id`-nya dibuat otomatis serta tidak pernah ganda (judul kembar menjadi `bagian-dua`, `bagian-dua-1`, ...; terukur dan dijaga tes), jadi judul tidak wajib unik. Tulislah judul yang berisi huruf atau angka: judul tanpa teks (`##` kosong) tidak dimasukkan ke daftar isi, dan judul yang hanya simbol atau emoji menghasilkan `id` polos `bagian-` (tetap berfungsi, tetapi jelek).
4. Jalankan `php artisan test --filter=KebijakanPrivasi` (tes kesetiaan membandingkan teks yang tampil dengan berkas kata demi kata).
5. Rilis seperti biasa dan jalankan `php artisan optimize:clear` (tidak ada cache khusus kebijakan; berkas dibaca tiap permintaan, terukur sekitar 4 ms).

### Riwayat pembaruan isi

| Tanggal | Perubahan | Penjaga tes |
|---|---|---|
| 1 Januari 2027 | Teks final pertama disetujui pemilik (L-20). | `KebijakanPrivasiHalamanTest`, `KebijakanPrivasiSumberTest` |
| 2 Januari 2027 | **Tahap 1 pilihan bahasa** (permintaan pemilik): paragraf "Pilihan bahasa (English)" di bagian 4, satu butir di bagian 1e, 5, dan 7, dan "Terakhir diperbarui: 2 Januari 2027". Menjelaskan layanan Google Translate yang hanya berjalan atas pilihan pengunjung (sakelar `TRANSLATE_SWITCHER_ENABLED` masih mati sampai Tahap 2). Rincian di `PILIHAN-BAHASA.md`. | `KebijakanPrivasiPilihanBahasaTest` (termasuk kesamaan masa berlaku cookie dengan kode skrip) |

## 4. Tes

Baru (`tests/Feature/Legal/`, 78 tes pada saat L-20; sejak 2 Januari 2027 ditambah `KebijakanPrivasiPilihanBahasaTest`, 5 tes, lihat riwayat di bagian 3): `KebijakanPrivasiHalamanTest` (17, berkas repo sungguhan), `KebijakanPrivasiSumberTest` (29, berkas sementara), `TautanKebijakanPrivasiTest` (12), `NavbarKebijakanPrivasiTest` (20, bagian 6c). Mencakup semua butir bagian 3 instruksi, ditambah: satu H1 di semua sumber; kesetiaan kata demi kata; contoh nama tersamar utuh; alamat dan kontak sebagai baris terpisah; daftar bersarang bagian 4; URL polos menjadi tautan; daftar isi (12 jangkar, semua punya sasaran, tanpa id ganda); HTML mentah, `javascript:`, `data:`, `vbscript:` dibuang; tautan eksternal memakai `target="_blank" rel="noopener noreferrer"`, sedangkan `mailto:`, internal, dan jangkar tidak; berkas BOM, bukan UTF-8, kosong, direktori; pembaruan berkas langsung terbaca; semua footer ber-`<footer>` di `resources/views` memuat `route('privacy')`; baris persetujuan tanpa isian baru; kelas CSS yang dipakai ada di `public/build`. Sesudah tinjauan ditambah: berkas hilang, direktori, kosong, dan tanpa teks sesudah render (hanya komentar HTML, `<script>`, `<img>`, atau hanya H1) jatuh ke cadangan **tanpa** `report()`; UTF-8 rusak dan berkas tidak terbaca dilaporkan tepat sekali (handler pengecualian palsu `Exceptions::fake()`); judul bagian kembar mendapat `id` unik; judul bagian kosong tidak menjadi tautan daftar isi; checkout tamu akun baru tetap diterima tanpa isian persetujuan.

Tes "berkas tidak terbaca" memakai `chmod 0000` dan **dilewati (skipped) bila dijalankan sebagai root**, karena root melewati izin berkas. Terukur lulus sebagai pengguna non-root (`setpriv` ke `nobody`); CI GitHub (`ubuntu-24.04`, pengguna `runner`) menjalankannya.

Tes dilonggarkan ke perilaku (bukan kata): tes tidak lagi mengunci alamat atau nomor telepon, kalimat sub-butir Meta, teks subjudul "a." sampai "f.", indeks paragraf pembuka, daftar URL, maupun himpunan lengkap isian checkout dan Daftar. Yang dijaga: sub-butir bersarang, subjudul berhuruf diikuti daftar, baris bagian 12 dipisah `<br>`, URL dan email dari berkas itu sendiri menjadi tautan, dan tidak ada isian persetujuan kebijakan yang baru. Teks yang disunting pemilik (alamat, nomor, URL, kata sub-butir) tidak mematahkan tes (diukur dengan menyunting berkas sementara); mutan renderer tetap menggagalkannya.

Tes lama yang disesuaikan (satu): `MetaTrackingTest::test_halaman_kebijakan_privasi_ada_dan_menampilkan_teks_pemilik_bila_diisi` mengandaikan config saja, padahal berkas kini ada. Ditambah satu baris yang menimpa `tracking.privacy_policy_file` ke jalur yang tidak ada; asersi tidak berubah. Tes validasi lama checkout dan Daftar tidak disentuh dan lulus.

**Pembunuh mutan** (mutasi tangan pada `PrivacyPolicy`, tiap mutan membuat tes perilaku gagal): `html_input` jadi `allow` (2 tes gagal), `allow_unsafe_links` jadi `true` (2), `ExternalLink` dihapus (4), `open_in_new_window` mati (3), `soft_break` bawaan (2), `apply_id_to_heading` mati (5), urutan sumber dibalik (1), pemeriksaan berkas kosong dihapus (1), dan tanda bintang contoh nama tidak di-escape di berkas (2). Sesudah tinjauan: `report($e)` dihapus (2 tes gagal), `! is_file` dihapus (1), `is_readable` dihapus (1), pemeriksaan teks kosong hasil render dihapus (1), dan penyaringan judul bagian kosong dihapus (1); tidak ada mutan yang selamat.

Angka tes terarah (tes baru, lama terkait, dan pemindai struktur/bahasa): lihat bagian 8.

## 5. Keputusan

- **K1 Tanggal berlaku = "1 Januari 2027" (keputusan pemilik yang masih terbuka).** Itu tanggal persetujuan pemilik, karena tanggal rilis produksi belum ada. **Pemilik mengganti dua tanggal di berkas saat rilis.** Tes membaca bentuk tanggal (bukan nilainya), jadi mengganti tanggal tidak mematahkan tes.
- **K2 Penulisan ulang sintaks satu-satunya:** `S**i R*****i` menjadi `S\*\*i R\*\*\*\*\*i`. Tanpa itu CommonMark membacanya `S<strong>i R</strong>***i` (terukur). Teks yang tampil sama persis; tes kesetiaan gagal bila escape dihapus.
- **K3 `soft_break` = `<br>`.** Alamat dan kontak di bagian 12 ditulis pada baris berurutan tanpa baris kosong; tanpa opsi ini tampil menyambung satu baris. Berlaku ke seluruh berkas: tiap baris baru tunggal dalam satu paragraf tampil sebagai baris baru (memang yang diharapkan penyunting non-teknis). Satu-satunya paragraf bergaris ganda di teks sekarang ada di bagian 12.
- **K4 Daftar isi: dikerjakan.** 12 tautan dalam `<details>` tertutup (tanpa JavaScript, tidak memanjangkan halaman di HP), jangkar `id` dibuat `HeadingPermalinkExtension` dengan `insert=none` (tanpa tanda pilin yang menambah teks). HTML daftar isi disusun di Blade (`{{ }}`), tidak ada `{!! !!}` untuk teks judul. Muncul hanya bila ada 2 judul bagian atau lebih. Tanpa `scroll-margin`: header program tidak menempel (`position` biasa), jadi judul sasaran tidak tertutup (terukur: sesudah klik "12. Kontak", judul berada 98 px dari atas layar).
- **K5 H1 dicetak Blade, teksnya dari Markdown.** Supaya memakai kelas judul lama (30 px di HP, 40 px di desktop) tanpa kelas Tailwind baru. Hasilnya tetap satu H1 dan judul tetap milik berkas; H1 di badan dibuang.
- **K6 Warna `prose` lewat variabel typography** (`--tw-prose-body/headings/links/bold/counters/bullets` di atribut `style`), bukan kelas modifikator (`prose-a:text-primary` dan kawan-kawan tidak ada di build). Hasil: teks `body`, judul `ink`, tautan `primary` bergaris bawah, `public/build` tidak berubah.
- **K7 Tanpa cache.** Render terukur median 3,9 ms (30 kali, PHP CLI 8.3), di bawah ambang 10 ms; panggilan pertama 16 ms termasuk pemuatan kelas.
- **K8 Baris persetujuan.** Di checkout data diletakkan di atas tombol kirim (di HP tombol menempel di dasar layar dan baris ini tepat di atasnya saat halaman digulir ke bawah; terukur 360 px: baris 589 sampai 628, tombol mulai 672, tidak ada geser ke samping). Layar 2 (email sudah terdaftar) tidak punya tombol kirim checkout, jadi tidak diberi baris itu. Tautan memakai `whitespace-nowrap` supaya frasa "Kebijakan Privasi" tidak terbelah antar baris. Checkout layar 3 untuk pengguna yang sudah masuk (`checkout/show`) tidak diubah (di luar instruksi).
- **K8b Tinggi tautan di baris persetujuan dibiarkan.** Terukur 16 px (Daftar, teks 12 px) dan sekitar 20 px (checkout data, teks 13 px). Tautan berada di dalam kalimat, yang dikecualikan dari batas 24 px WCAG 2.5.8 (target inline), dan baris itu tidak tumpang tindih dengan tombol (jarak ke tombol kirim 44 px pada 360 px). Konvensi `min-h-[44px]` repo berlaku untuk tombol dan tautan mandiri; memaksakannya pada tautan inline berarti menambah padding ke kalimat dan kelas baru di `public/build`. Bila pemilik menginginkannya, dikerjakan terpisah.
- **K9 Subjudul "a." sampai "f." di bagian 1** adalah paragraf biasa di teks final (bukan judul), jadi tampil sebagai teks biasa di atas daftar butirnya. Bila pemilik ingin tampil tebal, cukup menambah `**` di berkas (tidak mengubah kata).

## 6. Audit footer dan layout (butir 5b)

| Layout / komponen | Status | Alasan |
|---|---|---|
| `layouts/program` | sudah ada | footer memuat `route('privacy')` (tautan "Kebijakan privasi"). Footer dimatikan (`with-footer=false`) di checkout berlangkah: itu sengaja; baris persetujuan hanya menggantikannya di langkah 1 (lihat bagian 6b untuk layar lain). |
| `layouts/program-livewire` | dilewati | pembungkus `x-program-layout` checkout langkah 2 dengan `with-footer=false`; tanpa footer memang disengaja. |
| `layouts/symposium` (`x-symposium-layout`) + `components/frontend/footer` | **diubah** | tautan diarahkan ke `route('privacy')`. |
| `components/footer` (dipakai `layouts/landing`) | **diubah** | satu butir tautan (kelas yang sama). `layouts/landing` tidak dipakai rute mana pun. |
| `layouts/guest`, `layouts/blank` (halaman sertifikat), `layouts/app`, `layouts/user`, `layouts/admin`, `layouts/classroom` | dilewati | tanpa footer (formulir masuk, halaman sertifikat, area peserta dan panel); tidak ditambah footer baru. |
| `components/symposium-layout`, `components/cleopatra-layout` | dilewati | berkas rintisan (hanya komentar), bukan layout. |
| `auth/register` | baris persetujuan | halaman mandiri tanpa layout. |

Penjaga: `TautanKebijakanPrivasiTest::test_setiap_berkas_blade_dengan_footer_memuat_tautan_route_privacy` gagal bila ada `<footer` baru tanpa `route('privacy')`.

### 6b. Layar tanpa tautan Kebijakan Privasi (keputusan sadar, untuk dikonfirmasi pemilik)

Instruksi 2.6 meminta semua layout publik dan checkout memuat tautan. Terukur (grep Blade dan permintaan nyata): tautan ada di `/`, `/about`, `/courses`, halaman program, `/help-center`, `/certificate/validate`, `/kebijakan-privasi`, checkout langkah 1 (baris persetujuan), dan Daftar. **Tidak ada** di layar berikut, yang semuanya memakai `x-program-layout` dengan `with-footer="false"` atau layout tamu tanpa footer:

| Layar | Berkas | Alasan dibiarkan |
|---|---|---|
| Checkout langkah 2, pembayaran (Livewire `Payment\Show`) dan menunggu pembayaran | `layouts/program-livewire`, `checkout/waiting` | footer sengaja dimatikan agar pembeli tidak keluar dari alur bayar; persetujuan sudah tampil di langkah 1 |
| Checkout langkah 3, berhasil | `checkout/success` | sama; pembayaran sudah selesai |
| Konfirmasi tautan masuk | `auth/login-link-confirm` | satu tombol "masuk" tanpa footer |
| `/login` dan `/forgot-password` | `layouts/guest` | formulir masuk tanpa footer; tidak mengumpulkan data baru |

Banner cookie (memuat tautan yang sama) ikut tampil di semua layar `x-program-layout`, termasuk yang tanpa footer, selama Meta/GA4 aktif dan pengunjung belum memilih; sesudah memilih, tautannya hilang bersama banner. Instruksi yang sama melarang mengubah alur checkout dan hanya meminta satu baris persetujuan di checkout data dan Daftar, jadi layar di atas tidak diubah. Bila pemilik ingin tautan juga di langkah 2, cukup satu baris kecil yang sama di atas tombol bayar (tanpa mengubah alur); itu keputusan terpisah.

### 6c. Tautan di navbar publik (permintaan pemilik 1 Jan 2027)

Permintaan: tombol Kebijakan Privasi yang lebih menonjol di beranda, "sejajar dengan katalog kelas dan bantuan". Semua navbar di `resources/views` yang memuat menu Bantuan diperiksa (grep, lalu render nyata):

| Navbar | Berkas | Status | Alasan |
|---|---|---|---|
| Beranda dan halaman layout symposium (Tentang, katalog, promo, Pusat Bantuan): desktop | `components/frontend/navbar` | **diubah** | item baru tepat sesudah "Bantuan" (label kini Indonesia) |
| Layout symposium: menu HP (panel geser) | `components/frontend/mobile-menu` | **diubah** | sama, sesudah "Bantuan", sebelum Masuk |
| Layout program (halaman program, kebijakan, in-house): navbar ringkas dan menu HP `<details>` | `layouts/program` | **diubah** | sesudah "Katalog Kelas" dan "Bantuan", sebelum Masuk atau Dasbor |
| Header checkout (langkah berurutan) | `layouts/program`, cabang `$step` | dilewati | sengaja tanpa menu supaya pembeli tidak keluar dari alur; dijaga tes |
| Navbar peserta dan navbar admin (Home, Courses, About, Help) | `components/user/navbar`, `components/admin/navbar` | dilewati | area masuk (dasbor dan panel), bukan navbar publik; permintaan pemilik tentang beranda. Bila ingin, satu baris per berkas (pengguna masuk sudah melihat tautan di beranda dan footer) |
| Navbar lama "Training Center" | `components/navbar` (layout `landing`) | dilewati | tidak dipakai rute mana pun; isinya tautan `#` |
| `layouts/guest`, `blank`, `app`, `user`, `admin`, `classroom` | (tanpa navbar publik) | dilewati | formulir masuk, sertifikat, dan area masuk |

Tautan footer yang sudah ada tidak dihapus (dijaga tes). Keputusan:

- **N1 Label beranda diindonesiakan (permintaan pemilik 1 Januari 2027, sesudah PR dibuka).** Navbar beranda semula berlabel Inggris ("Home", "Courses", "About", "Help", "Sign In", "Sign Up"). Kini: Beranda, Katalog Kelas, Tentang Kami, Bantuan, Kebijakan Privasi, Masuk, Daftar, di navbar desktop dan menu HP (`components/frontend/navbar` dan `mobile-menu`); menu pengguna yang masuk: Dasbor, Ubah Profil, Keluar. Urutan harfiah Katalog Kelas, Bantuan, Kebijakan Privasi kini sama di beranda dan di layout program. Satu tes lama ikut disesuaikan: `TautanAboutNavbarTest` (L-16c) mengunci label "About" di navbar publik; untuk navbar `frontend` kini "Tentang Kami" (dua navbar lain, peserta dan admin, tetap "About" dan tidak diubah). Footer web ("Follow Us", "About Us", "Learning", "Get In Touch") dan halaman lain tidak termasuk permintaan dan tetap seperti semula.
- **N2 Item baru tanpa kelas baru; satu kelas baru untuk nama akun.** Item baru menyalin persis kelas tetangganya. Navbar beranda memakai `font-sm`, yang bukan kelas Tailwind dan tidak berpengaruh; disalin apa adanya supaya gaya sama. Tes menjaga kelas item baru identik dengan tetangga dan ada di build. Yang BARU adalah pemotongan nama akun: label Indonesia lebih panjang, dan terukur batas nama yang masih muat satu baris di lebar 1024 px turun dari sekitar 38 menjadi 20 karakter (1100 px: 48 menjadi 28; 1280 px: 56 menjadi 42), sehingga nama lengkap orang Indonesia membuat menu patah dua baris. Nama kini memakai `truncate max-w-[8rem]` dengan nama lengkap di atribut `title` (ter-escape); `truncate` sudah ada di build, `max-w-[8rem]` baru, jadi `public/build` dibangun ulang (satu aturan CSS baru). Terukur di Chromium setelah perbaikan: nama 48 karakter tetap satu baris di 1024 px (celah ke tombol 19 px), dan di 1040, 1100, 1280 px.
- **N3 Tanpa penanda halaman aktif.** Tidak ada item di kedua navbar yang memakai `aria-current` atau gaya "aktif", jadi item baru pun tidak; satu tes menjaganya sehingga bila penanda ditambah kelak, item baru ikut diingatkan.
- **N4 Target sentuh mengikuti tetangga.** Menu HP program: 44 px (`min-h-[44px]`), item baru 44 px. Panel HP beranda: semua item 24 px tingginya sejak sebelum L-20 (tanpa `min-h`), item baru sama. Tidak dibesarkan supaya gaya tetap sama dan tanpa kelas baru; memperbesar seluruh panel adalah pekerjaan terpisah.
- **N5 Tanpa penyesuaian responsif.** Semua item dan tombol muat di semua lebar yang diukur (tabel berikut), jadi tidak ada item yang disembunyikan di lebar tertentu. Satu batas yang diukur: pengguna **masuk** dengan nama akun sangat panjang. Di navbar beranda pada 1024 px nama sampai 40 karakter muat (celah 4 px ke menu); nama 42 karakter atau lebih membuat tautan baru patah dua baris (tidak meluap ke samping dan tetap dapat ditekan); dari 1060 px semua muat. Sebelum L-20 batasnya sekitar 60 karakter. Tamu dan nama biasa tidak terpengaruh. Tidak diperbaiki: butuh pemotongan nama dengan kelas baru di bagian menu pengguna, di luar permintaan.

Terukur (Chromium, server lokal, tamu): tidak ada geser ke samping (`scrollWidth` sama dengan lebar layar) pada 1280, 1024, 768, 414, 375, 360, dan 320 px untuk beranda, katalog, halaman kebijakan, dan halaman program, serta checkout data.

| Lebar | Navbar beranda (symposium) | Navbar program |
|---|---|---|
| 1280 px | satu baris: logo, Beranda, Katalog Kelas, Tentang Kami, Bantuan, Kebijakan Privasi, Masuk, Daftar; celah ke tombol 128 px (tamu), 40 px di 1024 px | satu baris: logo, Katalog Kelas, Bantuan, Kebijakan Privasi, Masuk; celah 8 px |
| 1024 px | satu baris, rentang 28 sampai 996 px, celah terkecil 16 px, tidak ada yang tumpang tindih | satu baris, rentang 24 sampai 1000 px, celah 8 px |
| 768, 414, 375, 360, 320 px | menu HP dibuka dengan tombol hamburger: item baru di dalam layar, satu baris, terbukti dapat ditekan (`elementFromPoint` di tengah item adalah tautannya), klik menuju `/kebijakan-privasi` | menu `<details>` dibuka: item baru tinggi 44 px, di dalam layar (lebar 190 px), satu baris, dapat ditekan, klik menuju `/kebijakan-privasi` |

Header checkout tidak memuat menu maupun tautan baru (diukur dan dijaga tes).

**Tes** (`NavbarKebijakanPrivasiTest`, 20; label Indonesia tamu dan pengguna masuk, nama akun dipotong dan aman di `title`, kelas pemotong ada di build, panel HP dapat digulir, item tidak disembunyikan): urutan dan kedekatan item pada HTML hasil render (DOM) untuk beranda, halaman symposium lain, menu HP, layout program, tamu dan pengguna masuk; kelas sama dengan tetangga dan tanpa kelas baru di build; header checkout tanpa menu; tautan footer tetap ada; tanpa `aria-current`; satu penjaga memindai semua Blade yang memuat menu Help atau Bantuan (navbar publik wajib memuat `route('privacy')`, navbar peserta dan admin dikecualikan secara eksplisit). **Pembunuh mutan** (12 mutasi tangan, semuanya membuat minimal satu tes gagal): item dihapus dari masing-masing dari empat tempatnya, urutan dibalik di kedua navbar, href salah di menu HP, item masuk ke header checkout, kelas berbeda dari tetangga, kelas yang tidak ada di build, tautan footer dialihkan, dan `route('privacy')` masuk ke navbar peserta; tidak ada yang selamat.

## 7. Build

`public/build` **berubah satu aturan CSS** sejak pemotongan nama akun: `.max-w-[8rem]{max-width:8rem}` ditambahkan (31 byte); berkas CSS menjadi `app-MR_u0S9K.css`, `manifest.json` menunjuk ke berkas itu, JS tidak berubah, dan tidak ada aturan yang hilang (dibandingkan aturan per aturan). Sebelum itu (bagian ini ditulis untuk tautan navbar) tidak ada perubahan: semua kelas sudah ada di `app-CQH6zvdH.css`. Bukti: `git archive HEAD` ke direktori kosong, `vendor` ditautkan (`cp -al`), `npm ci`, `storage/framework/views` dikosongkan, `npm run build`, lalu `diff -rq public/build` dengan yang di-commit: **kosong (identik)**. Diulang sesudah tautan navbar (item baru memakai kelas tetangganya): pada `d9f44a5`, `git diff --stat` untuk `public/build` dari `6951754` kosong dan build segar identik. **Keadaan HEAD sekarang berbeda:** sejak `23725ad` (nama akun dipotong) `public/build` berbeda dari `6951754` pada tiga berkas (`app-CQH6zvdH.css` dihapus, `app-MR_u0S9K.css` baru, `manifest.json` satu baris), dan build segar dari `485b8e9` (`git archive`, `npm ci`, `npm run build`) identik dengan yang di-commit.

## 8. Hasil tes terarah

Sandbox PHP 8.3.6, MariaDB 10.11 (MA) dan MySQL 8.0 (M8).

| Himpunan | MA | M8 |
|---|---|---|
| Tes baru (`tests/Feature/Legal`, termasuk 14 tes navbar) | 71 lulus, 1 dilewati (tes "tidak terbaca" dilewati sebagai root), 483 asersi | 71 lulus, 1 dilewati |
| Tes baru, dijalankan sebagai pengguna non-root (`setpriv` ke `nobody`) | 58 lulus (387 asersi), 0 dilewati; diukur sebelum 14 tes navbar ditambah (tes navbar tidak bergantung izin berkas) | tidak diukur (unverified di M8; tes tidak memakai fitur khusus basis data) |
| Terkait: `Legal`, `Mobile`, `Kewenangan`, `Auth`, `Notifications`, `Unit`, tracking (Meta, Google, audit), checkout tamu, footer/program, pemindai (Blade, klaim e-learning, teks masa akses, struktur akun, CSS build), in-house, dll. | 2269 lulus, 1 dilewati, 0 gagal (26650 asersi) | 2269 lulus, 1 dilewati, 0 gagal |
| Tambahan: `Kelas`, `Akun`, `Security`, `Fms`, `Certificates`, sertifikat, akses, pratinjau, dll. | 3714 lulus, 0 gagal (31484 asersi) | 3714 lulus, 0 gagal |

Angka di atas diukur ulang sesudah perbaikan tinjauan (sebelumnya: 50 tes baru, 2262 terkait).

Tautan navbar (peran B, diukur pada `e27937d`; komit sesudahnya hanya dokumen dan gambar): himpunan terarah 96 berkas tes (semua yang menyebut navbar, menu, Katalog Kelas, Bantuan, layout program atau symposium, beranda, Blade, atau CSS build, ditambah seluruh `Legal` dan `Mobile`): **2.549 lulus, 1 dilewati, 0 gagal (22.802 asersi)** di MariaDB dan di MySQL 8. Tidak ada tes lama yang diubah. Satu tes L-20 sendiri (tautan di layout symposium) dipersempit agar memeriksa tautan di dalam `<footer>`, karena navbar kini ikut memuat tautan yang sama.

Suite penuh pada `485b8e9` (kode yang sama dengan HEAD sebelum komit dokumen ini; sudah termasuk menu beranda berbahasa Indonesia, pemotongan nama akun, dan panel menu HP yang dapat digulir), dua proses bersamaan, basis data terpisah: MariaDB (1.379 detik) dan MySQL 8 (1.625 detik) masing-masing **7.577 lulus, 1 dilewati** (tes "tidak terbaca" sebagai root; 7.578 tes), **0 gagal, 84.435 asersi** (dari junit). Dasar sebelum tautan navbar, pada `d2888f8`: 7.557 lulus, 1 dilewati, 84.265 asersi; selisih +20 tes dan +170 asersi tepat sama dengan `NavbarKebijakanPrivasiTest` (20 tes, 170 asersi). Angka lengkap ada di badan PR. `vendor/bin/pint --test` lulus untuk semua berkas PHP baru (`PrivacyPolicy`, controller, `config/tracking.php`, `tests/Feature/Legal`). **`routes/web.php` dan `tests/Feature/MetaTrackingTest.php` gagal pint sejak sebelum L-20** (terukur pada `9ad934c`: `concat_space`, `no_extra_blank_lines`, `blank_line_before_statement`, `ordered_traits`, dan sejenisnya); tidak dirapikan supaya diff tetap kecil.

## 9. Isi kebijakan yang tidak sesuai perilaku aplikasi (untuk diputuskan pemilik; teks tidak diubah)

Diperiksa terhadap kode pada `9ad934c`. Yang **sesuai** (tidak perlu tindakan): data profil opsional (`User::$fillable`), data penagihan perusahaan, formulir in-house (nama, instansi, jumlah peserta, WhatsApp, email, catatan), nama tersamar (`MaskName`, contoh `S**i R*****i` sesuai aturannya), Meta Pixel dan GA4 hanya dimuat sesudah "Setuju" (`resources/js/tracking.js`), tanpa persetujuan hanya `external_id` hash kode transaksi ke Meta, persetujuan 180 hari, perintah `users:prune-guest` untuk akun tamu tak terpakai 30 hari.

1. **Bagian 4 (Meta): "dikirim dalam bentuk hash: ... alamat IP, dan jenis peramban" tidak akurat.** `MetaCapi` mengirim `client_ip_address` dan `client_user_agent` **tidak di-hash** (Meta mewajibkannya dalam bentuk asli) bersama `fbp` dan `fbc` bila ada. Yang di-hash: email, telepon, nama depan, **dan nama belakang** (`ln`, tidak disebut teks). Perlu diputuskan: ubah teks (hash untuk email, telepon, nama depan dan belakang; IP dan jenis peramban dikirim apa adanya untuk pencocokan iklan) atau ubah perilaku.
2. **Permintaan ke Google tanpa persetujuan cookie.** Layout program (halaman ini sendiri, program, checkout) memuat font dari `fonts.googleapis.com`/`fonts.gstatic.com` sejak pemuatan halaman; layout symposium memuat font Google; beberapa layout lain memuat font dari `fonts.bunny.net`; video YouTube bila ada. Bagian 5 menulis "tidak ada permintaan ke Meta maupun Google **untuk pengukuran iklan**", yang benar, tetapi bagian 4 tidak menyebut Google Fonts, bunny.net, atau YouTube sebagai penerima alamat IP pengunjung. Perlu diputuskan: cantumkan di teks atau host font sendiri.
3. **Bagian 8: "menonaktifkan akun dan menghapus data yang tidak wajib disimpan".** Aplikasi hanya menonaktifkan akun (`deactivated_at`); tidak ada fitur yang menghapus data tidak wajib. Penghapusan data pribadi saat ini prosedur manual admin terpisah (teks di Pengaturan Profil: "prosedur terpisah"). Perlu prosedur tertulis yang benar-benar dijalankan.
4. **Bagian 7: akun checkout tak terpakai "dapat dihapus setelah 30 hari".** Perintahnya ada (`users:prune-guest`) tetapi **tidak dijadwalkan** dan harus dijalankan manual dengan `--force`; produksi belum memasang `schedule:run`. Kata "dapat" membuat teks tetap benar, tetapi tidak ada penghapusan otomatis.
5. **Alamat.** Bagian 12 menyebut Jl. Ontoseno No. 47; baris alamat di footer frontend masih alamat lama. Sengaja tidak diubah di L-20 (pemilik memutuskan terpisah); selama belum diubah dua halaman memuat alamat berbeda. Tes L-20 tidak lagi mengunci teks alamat footer, jadi koreksi alamat tidak menuntut sunting tes.
6. **Artikel lama di Pusat Bantuan** (`kebijakan-privasi-trilogika-edutama`, ada di basis data produksi, tidak di repo) masih bisa dibuka lewat Pusat Bantuan dan mungkin berbeda dari teks resmi. Tidak lagi ditautkan dari footer. Pemilik memutuskan apakah dinonaktifkan atau diganti tautan ke halaman resmi.
7. **Klaim operasional yang tidak dapat diperiksa dari kode (belum terverifikasi):** HTTPS di produksi, pencadangan data berkala, dan "pencatatan aktivitas penting" (tidak ditemukan log aktivitas umum; hanya kolom audit di beberapa model). Klaim berkas tugas hanya dapat diunduh pihak berhak sesuai `SubmissionDownloadController` (pemilik, admin, instruktur kelas).

## 10. Keterbatasan

- Font Plus Jakarta Sans dimuat dari Google Fonts dan diblokir di sandbox, jadi tangkapan layar memakai font cadangan sistem (lebar teks di produksi sedikit berbeda).
- Banner cookie tidak tampil di tangkapan layar karena ID Meta/GA4 kosong di lingkungan uji (memang begitu sampai diaktifkan).
- Hanya Chromium yang diuji (tanpa Safari iOS/Firefox); `<details>` dan `overflow-wrap` didukung luas.
- Layout `landing` dan komponen `footer` lama tidak dirender oleh rute mana pun; perubahannya diuji lewat `Blade::render`.

## 11. Bukti tampilan

`docs/paket-e/bukti-l20/` (JPEG kecil, total sekitar 800 kB, 210 kB di antaranya empat berkas `-navbar`; PNG resolusi penuh ada di luar repo). Chromium, `deviceScaleFactor` 2, server lokal dengan DB terpisah:

| Berkas | Isi |
|---|---|
| `kebijakan-desktop-1280-atas.jpg` | desktop 1280 px, layar pertama (H1 tunggal, daftar isi, awal teks) |
| `kebijakan-desktop-1280-halaman-penuh-ringkas.jpg` | desktop 1280 px, halaman penuh (diperkecil untuk tata letak) |
| `kebijakan-hp-360-halaman-penuh.jpg` | HP 360 px, halaman penuh (1x) |
| `checkout-data-hp-360-bawah.jpg` | HP 360 px, bagian bawah checkout data: baris persetujuan di atas tombol |
| `daftar-hp-360-bawah.jpg` | HP 360 px, bagian bawah Daftar: baris persetujuan di bawah tombol |
| `beranda-desktop-1280-atas-navbar.jpg` | desktop 1280 px, navbar beranda: Beranda, Katalog Kelas, Tentang Kami, Bantuan, Kebijakan Privasi, Masuk, Daftar |
| `beranda-hp-360-menu-terbuka-navbar.jpg` | HP 360 px, beranda dengan menu hamburger terbuka: Kebijakan Privasi sesudah Bantuan, lalu Masuk dan Daftar |
| `kebijakan-desktop-1280-atas-navbar.jpg` | desktop 1280 px, halaman kebijakan: Katalog Kelas, Bantuan, Kebijakan Privasi, Masuk |
| `kebijakan-hp-360-menu-terbuka-navbar.jpg` | HP 360 px, halaman kebijakan dengan menu `<details>` terbuka (bagian atas saja) |

Terukur: tanpa geser ke samping pada 1280, 360, dan 320 px (`scrollWidth` = `clientWidth`); satu H1; H1 40 px desktop dan 30 px HP; tautan `rgb(140,28,28)` bergaris bawah; badan `rgb(38,51,71)`; lebar badan 712 px di desktop (maksimum 760 px dengan padding).
