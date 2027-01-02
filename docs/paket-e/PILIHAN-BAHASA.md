# Pilihan bahasa Indonesia / English di navbar beranda

Permintaan pemilik, 2 Januari 2027: "opsi halaman translate seperti di samping tombol Bantuan" (contoh: oss.go.id, dropdown "ID" dengan "Bahasa Indonesia" dan "English"). Pemilik memilih **dropdown ID/EN dengan Google Translate** (terjemahan mesin) dibanding teks Inggris tulisan sendiri.

## Koreksi atas PR 85

Permintaan awal ("bisa tidak beri gambar globe untuk translate ke bahasa Inggris di beranda?") saya artikan sebagai "hilangkan ikon terjemahan" dan PR 85 memasang `translate="no"` dan `<meta name="google" content="notranslate">` di layout publik. Itu **kebalikan** dari yang dimaksud. Paket ini mencabut kedua blokir itu dari `layouts/symposium` (peramban boleh menawarkan terjemahan lagi) dan menggantinya dengan pilihan bahasa milik situs sendiri.

## Cara kerja

- **Tampilan.** Desktop (lg ke atas): tombol ikon terjemahan + "ID" + panah di sebelah kiri Masuk/Daftar; klik membuka "Bahasa Indonesia ✓" dan "English". HP dan tablet (di bawah lg): blok "Bahasa / Language" di dasar panel menu dengan dua tombol 44 px (header HP terlalu sempit untuk pilihan tambahan di 320 px). Komponen: `components/frontend/pilihan-bahasa.blade.php`. Pola aksesibilitas: *disclosure* sederhana (tombol `aria-expanded` + `aria-controls`, nama aksesibel memuat "ID"/"EN", bahasa terpilih `aria-current`, tombol English `lang="en"`); Escape mengembalikan fokus ke tombol dan Tab keluar dari dropdown menutupnya. Sengaja bukan `role="menu"` (tidak menjanjikan navigasi panah).
- **Lebar navbar.** Dropdown menambah sekitar 83 px, padahal navbar 1024 px sudah tipis (L-20). Saat sakelar hidup, jarak antartautan menu 24 px (`gap-6`, bukan `space-x-8`), nama akun pengguna masuk dipotong 5,5 rem di 1024-1279 px (8 rem dari 1280 px), dan grup kanan memakai `gap-4` (elemen `display:none` di HP tidak menambah margin). Saat sakelar mati navbar persis seperti sebelumnya. Dua kelas Tailwind baru (`max-w-[5.5rem]`, `xl:max-w-[8rem]`) membuat `public/build` dibangun ulang: hanya berkas CSS dan `manifest.json` yang berubah (JS identik; tiga selektor ditambah, tidak ada yang dihapus).
- **Perilaku.** `components/frontend/pilihan-bahasa-skrip.blade.php` (disertakan sekali oleh navbar): memilih English menulis cookie `lms_bahasa=en` dan `googtrans=/id/en` lalu memuat ulang halaman. **Hanya bila `lms_bahasa=en`** skrip Google Translate (`translate.google.com/translate_a/element.js`) disisipkan, dengan `pageLanguage: id`, `includedLanguages: en`, `autoDisplay: false`. Memilih Indonesia menghapus kedua cookie (semua bentuk domain) dan memuat ulang. Selama pengunjung memakai Bahasa Indonesia **tidak ada permintaan ke layanan terjemahan Google** (font Google Fonts di layout dan, dengan persetujuan cookie, GA4/Ads tetap seperti sebelum fitur ini). Bila skrip Google gagal dimuat (pemblokir iklan, jaringan kantor), halaman dikembalikan ke Indonesia, kedua cookie dihapus, dan pilihan bahasa menampilkan "Terjemahan tidak dapat dimuat".
- **Antarmuka bawaan Google disembunyikan** (bilah atas, balon, sorotan) supaya hanya pilihan kita yang tampil; di panel tertulis "English: diterjemahkan otomatis oleh Google".
- **Tidak diterjemahkan** (`translate="no"`): label pilihan bahasa, nama "LMS Trilogika" dan "Trilogika Edutama", alamat, email, dan telepon di footer, serta tombol akun (inisial dan nama pengguna) di navbar.
- **Cakupan.** Layout publik `symposium`: beranda, Tentang Kami, katalog kelas, Pusat Bantuan, **verifikasi sertifikat** (`/certificate/validate`), dan halaman promo. Tidak ada di halaman program (`layouts/program`, termasuk Kebijakan Privasi), checkout, dasbor peserta, atau ruang kelas. Pusat Bantuan dan verifikasi sertifikat adalah komponen Livewire yang merender ulang hasil: lihat batasan.

## Sakelar: bawaan MATI (dan dikunci mati di `phpunit.xml`)

`TRANSLATE_SWITCHER_ENABLED=false` di `.env.example` dan `config/terjemahan.php`. Alasan: memilih English membuat peramban pengunjung menghubungi Google dan menyimpan cookie `googtrans`, sedangkan Kebijakan Privasi yang disetujui belum menyebut layanan ini (bagian 5 menyatakan tidak ada permintaan ke Google tanpa persetujuan cookie untuk pengukuran iklan; layanan ini berbeda: dijalankan atas pilihan pengunjung sendiri). **Tahap 1 (2 Januari 2027): pemilik menyetujui paragraf di bawah dan memintanya dimasukkan** lewat PR terpisah (`resources/content/kebijakan-privasi.md`, dijaga `tests/Feature/Legal/KebijakanPrivasiPilihanBahasaTest.php`). Sakelar tetap mati sampai Tahap 2.

### Urutan mengaktifkan

1. **Tahap 1:** paragraf Kebijakan Privasi (teks di bawah) sudah digabung dan **dirilis** ke produksi (berkas ikut deploy; cek di `/kebijakan-privasi` bahwa "Terakhir diperbarui: 2 Januari 2027" dan butir "Pilihan bahasa (English)" tampil di bagian 4).
2. **Tahap 2:** di `.env` produksi: `TRANSLATE_SWITCHER_ENABLED=true`, lalu `php artisan config:clear` (atau `optimize:clear`, bagian deploy baku).
3. Uji di Chrome: pilih English di beranda; cek bahwa judul, menu, dan tombol berbahasa Inggris, dan bahwa merek dan kontak tidak berubah; pilih Bahasa Indonesia untuk kembali.
4. Mematikan: `TRANSLATE_SWITCHER_ENABLED=false` + `config:clear`. Pengunjung yang masih memegang cookie tidak memuat Google lagi (skrip tidak ada di halaman) dan cookie habis sendiri.

### Teks di Kebijakan Privasi (Tahap 1; bagian 4, Pihak yang Menerima Data)

> **Pilihan bahasa (English).** Bila Anda memilih "English" di menu bahasa, peramban Anda memuat layanan **Google Translate** untuk menerjemahkan halaman yang sedang Anda buka, pada kunjungan itu dan pada kunjungan berikutnya sampai Anda kembali ke Bahasa Indonesia. Google menerima teks halaman yang sedang dibuka (termasuk nama pemegang tersamarkan dan judul kelas pada halaman verifikasi sertifikat dan katalog) dan alamat IP Anda. Peramban Anda menyimpan cookie `lms_bahasa` (pilihan bahasa, berlaku 1 tahun) dan `googtrans` (perintah terjemahan bagi Google, hilang saat peramban ditutup atau bila Anda memilih Bahasa Indonesia lagi). Layanan ini tidak dimuat selama Anda memakai Bahasa Indonesia dan hanya berjalan atas pilihan Anda sendiri; terjemahannya otomatis (mesin) sehingga dapat keliru, dan teks Indonesia tetap yang berlaku. Kebijakan Google: https://policies.google.com/privacy

Tiga baris pendukung dan tanggal ikut berubah: bagian 1e (satu butir cookie pilihan bahasa, merujuk bagian 4), bagian 5 (satu butir yang menyatakan pilihan bahasa terpisah dari banner cookie, karena butir "Tolak" di bagian itu hanya menyangkut pengukuran iklan dan tetap benar), bagian 7 (masa simpan `lms_bahasa` 1 tahun dan `googtrans` sesi), serta "Terakhir diperbarui: 2 Januari 2027" ("Berlaku sejak" tetap 1 Januari 2027). Masa berlaku cookie di kebijakan dijaga terhadap kode skrip oleh `KebijakanPrivasiPilihanBahasaTest` (365 hari dan cookie sesi): bila umur cookie diubah di kode, tes gagal sampai kebijakan disesuaikan.

**Belum terbukti dengan skrip Google asli:** bahwa `googtrans` benar-benar berupa cookie sesi dan tidak ditulis ulang Google dengan umur lain; periksa di DevTools (Application, Cookies) saat menguji Tahap 2 dan, bila umurnya ternyata berbeda, ubah kalimat di bagian 4 dan 7.

## Batasan yang jujur

- **Terjemahan mesin.** Istilah kompetensi, nama skema sertifikasi, dan gaya merek dapat diterjemahkan kurang tepat. Bagian yang wajib tetap dapat diberi `translate="no"`; yang menjadi tanggung jawab teks Indonesia tetap versi Indonesia.
- **Isi dinamis** (judul kelas, artikel Pusat Bantuan, hasil verifikasi sertifikat dari database) ikut diterjemahkan Google, bukan disimpan dalam bahasa Inggris, dan teksnya ikut terkirim ke Google.
- **Google mengubah DOM halaman** (membungkus teks dengan `<font>`). Beranda, Tentang Kami, katalog, dan promo sebagian besar statis. Pusat Bantuan (pencarian, paginasi, ekspansi) dan verifikasi sertifikat (formulir dan hasil dirender ulang Livewire, pesan galat lewat `x-text`) menulis teks dinamis: setelah Livewire merender ulang, teks baru bisa tampil Indonesia atau ada galat DOM di peramban yang diterjemahkan. Hanya terjadi di halaman dengan pilihan English; uji kedua halaman itu di staging. Bila tidak diinginkan, verifikasi sertifikat dapat dikecualikan di layoutnya.
- **Antarmuka bawaan Google** (bilah atas, balon, spinner) disembunyikan dengan CSS yang dibuktikan di Chromium hanya terhadap elemen contoh dengan nama kelas yang saya tulis; nama kelas widget Google sesungguhnya berganti dari waktu ke waktu (versi sekarang memakai awalan `VIpgJd-`, sudah ikut dicakup tetapi belum diuji dengan skrip asli). Akibat terburuk yang diharapkan kosmetik (bilah atau spinner sesaat).
- **Terjemahan sungguhan tidak dapat saya buktikan dari lingkungan kerja** (tanpa akses ke Google). Yang dibuktikan di Chromium dengan skrip Google tiruan: kontrak pemuatan malas, cookie, status dropdown, argumen yang diberikan ke Google, dan tampilan HP. Hasil terjemahan dan perilaku cookie dengan skrip asli perlu diuji pemilik di staging atau produksi setelah sakelar hidup (langkah 3).
- **Cookie pada domain induk.** Memilih Bahasa Indonesia menghapus `googtrans` pada host LMS dan pada domain induknya (skrip Google menulis cookie itu di kedua tempat). Bila situs saudara di domain induk yang sama (mis. situs utama) memakai Google Translate dengan cookie domain, pilihan bahasanya ikut kembali ke Indonesia.
- **Tidak berlaku bagi pengunjung tanpa JavaScript.** HTML dari server tidak berubah (`lang="id"`, judul, dan indeks mesin pencari tetap Indonesia); di DOM peramban yang diterjemahkan, widget Google biasanya ikut mengubah teks judul tab dan menambah kelas pada `<html>`.

## Pengujian

- `tests/Feature/PilihanBahasaTest.php` (8 tes): sakelar mati tidak meninggalkan jejak (markup, `lmsBahasa`, `translate.google`, `googtrans`) di lima halaman publik (termasuk verifikasi sertifikat); sakelar hidup menampilkan dropdown desktop (`hidden lg:block`) dan blok HP dengan `translate="no"`, pola disclosure (tanpa `role="menu"`/`aria-haspopup`), nama aksesibel, `aria-current`/`aria-pressed`, `lang="en"`; navbar bersyarat (gap-6, nama akun 5,5 rem, tombol akun `translate="no"`; sakelar mati tidak berubah); tidak ada tag `<script>`, `<link>`, atau `<iframe>` statis ke Google dan alamat `element.js` hanya satu kali (di fungsi pemuat malas) di bawah penjaga cookie; `<html lang="id">` tanpa `translate="no"` dan tanpa meta `notranslate` (sakelar mati dan hidup), dan merek serta kontak `translate="no"`; halaman program dan Kebijakan Privasi tidak memuat pilihan; kelas Tailwind komponen sudah ada di CSS yang di-commit (tanpa build ulang); sakelar tercatat di `.env.example` dan config bawaan mati.
- `UiBahasaIndonesiaTest` dan `RapiRapiLangDokumenTest` diubah: tidak lagi mengunci `translate="no"` (kini mengunci ketiadaannya).
- `docs/paket-e/harness-bahasa/e2e.cjs` (Chromium, 53 pemeriksaan): nol permintaan ke Google di empat halaman selama Indonesia; dropdown membuka, menutup (Escape mengembalikan fokus, klik luar, Tab keluar), status dan `aria-current`; CSS penyembunyi terhadap elemen contoh dan `body top` 0; memilih English menulis kedua cookie, memuat `element.js` tepat sekali dengan argumen yang benar, bertahan di halaman lain; kembali ke Indonesia menghapus cookie dan tidak memuat Google; **Google gagal dimuat** mengembalikan ke Indonesia, menghapus cookie, dan menampilkan catatan; **navbar 1024, 1100, 1280 px** untuk tamu dan dua akun uji (nama pendek dan nama 8 kata): tidak ada tautan menu patah baris dan tanpa luapan; HP 320, 360, 390 px: dropdown desktop tersembunyi, dua tombol >= 44 px, tanpa luapan.

### Menjalankan harness

```bash
# server lokal dengan database uji dan sakelar hidup (contoh; DB_* dan APP_KEY sesuai lingkungan lokal):
TRANSLATE_SWITCHER_ENABLED=true PHP_CLI_SERVER_WORKERS=4 php artisan serve --port=8350 &
SANDI_UJI=... node docs/paket-e/harness-bahasa/e2e.cjs http://127.0.0.1:8350 --out /tmp/bukti-bahasa --masuk akun-pendek@contoh.test,akun-panjang@contoh.test
```

`--masuk` bersifat opsional (akun uji dengan kata sandi dari `SANDI_UJI`); tanpa itu hanya tamu yang diukur. Playwright dan Chromium harus dapat di-`require` dari Node.
