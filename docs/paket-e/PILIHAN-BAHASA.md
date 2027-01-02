# Pilihan bahasa Indonesia / English di navbar beranda

Permintaan pemilik, 2 Januari 2027: "opsi halaman translate seperti di samping tombol Bantuan" (contoh: oss.go.id, dropdown "ID" dengan "Bahasa Indonesia" dan "English"). Pemilik memilih **dropdown ID/EN dengan Google Translate** (terjemahan mesin) dibanding teks Inggris tulisan sendiri.

## Koreksi atas PR 85

Permintaan awal ("bisa tidak beri gambar globe untuk translate ke bahasa Inggris di beranda?") saya artikan sebagai "hilangkan ikon terjemahan" dan PR 85 memasang `translate="no"` dan `<meta name="google" content="notranslate">` di layout publik. Itu **kebalikan** dari yang dimaksud. Paket ini mencabut kedua blokir itu dari `layouts/symposium` (peramban boleh menawarkan terjemahan lagi) dan menggantinya dengan pilihan bahasa milik situs sendiri.

## Cara kerja

- **Tampilan.** Desktop (lg ke atas): tombol ikon terjemahan + "ID" + panah di sebelah kiri Masuk/Daftar; klik membuka "Bahasa Indonesia ✓" dan "English". HP dan tablet (di bawah lg): blok "Bahasa / Language" di dasar panel menu dengan dua tombol 44 px (header HP terlalu sempit untuk pilihan tambahan di 320 px). Komponen: `components/frontend/pilihan-bahasa.blade.php`.
- **Perilaku.** `components/frontend/pilihan-bahasa-skrip.blade.php` (disertakan sekali oleh navbar): memilih English menulis cookie `lms_bahasa=en` dan `googtrans=/id/en` lalu memuat ulang halaman. **Hanya bila `lms_bahasa=en`** skrip Google Translate (`translate.google.com/translate_a/element.js`) disisipkan, dengan `pageLanguage: id`, `includedLanguages: en`, `autoDisplay: false`. Memilih Indonesia menghapus kedua cookie (semua bentuk domain) dan memuat ulang. Selama pengunjung memakai Bahasa Indonesia **tidak ada satu pun permintaan ke Google**.
- **Antarmuka bawaan Google disembunyikan** (bilah atas, balon, sorotan) supaya hanya pilihan kita yang tampil; di panel tertulis "English: diterjemahkan otomatis oleh Google".
- **Tidak diterjemahkan** (`translate="no"`): label pilihan bahasa, nama "LMS Trilogika" dan "Trilogika Edutama", alamat, email, dan telepon di footer.
- **Cakupan.** Layout publik `symposium`: beranda, Tentang Kami, katalog kelas, Pusat Bantuan, dan halaman promo. Tidak ada di halaman program (`layouts/program`, termasuk Kebijakan Privasi), checkout, dasbor peserta, atau ruang kelas.

## Sakelar: bawaan MATI

`TRANSLATE_SWITCHER_ENABLED=false` di `.env.example` dan `config/terjemahan.php`. Alasan: memilih English membuat peramban pengunjung menghubungi Google dan menyimpan cookie `googtrans`, sedangkan Kebijakan Privasi yang disetujui belum menyebut layanan ini (bagian 5 menyatakan tidak ada permintaan ke Google tanpa persetujuan cookie untuk pengukuran iklan; layanan ini berbeda: dijalankan atas pilihan pengunjung sendiri). **Teks kebijakan tidak saya ubah**; itu keputusan pemilik.

### Urutan mengaktifkan

1. Setujui (atau ubah) kalimat usulan di bawah dan tambahkan ke `resources/content/kebijakan-privasi.md` (bagian pihak ketiga dan bagian cookie).
2. Di `.env` produksi: `TRANSLATE_SWITCHER_ENABLED=true`, lalu `php artisan config:clear` (atau `optimize:clear`, bagian deploy baku).
3. Uji di Chrome: pilih English di beranda; cek bahwa judul, menu, dan tombol berbahasa Inggris, dan bahwa merek dan kontak tidak berubah; pilih Bahasa Indonesia untuk kembali.
4. Mematikan: `TRANSLATE_SWITCHER_ENABLED=false` + `config:clear`. Pengunjung yang masih memegang cookie tidak memuat Google lagi (skrip tidak ada di halaman) dan cookie habis sendiri.

### Usulan kalimat untuk Kebijakan Privasi (belum dimasukkan)

> **Pilihan bahasa (English).** Bila Anda memilih "English" di menu bahasa, peramban Anda memuat layanan **Google Translate** untuk menerjemahkan halaman yang sedang Anda buka. Google menerima teks halaman tersebut dan alamat IP Anda, dan peramban Anda menyimpan cookie `googtrans` dan `lms_bahasa` (pilihan bahasa, berlaku hingga 1 tahun atau sampai Anda kembali ke Bahasa Indonesia). Layanan ini tidak dimuat selama Anda memakai Bahasa Indonesia dan hanya berjalan atas pilihan Anda sendiri; terjemahannya otomatis (mesin) sehingga dapat keliru, dan teks Indonesia tetap yang berlaku. Kebijakan Google: policies.google.com/privacy.

## Batasan yang jujur

- **Terjemahan mesin.** Istilah kompetensi, nama skema sertifikasi, dan gaya merek dapat diterjemahkan kurang tepat. Bagian yang wajib tetap dapat diberi `translate="no"`; yang menjadi tanggung jawab teks Indonesia tetap versi Indonesia.
- **Isi dinamis** (judul kelas, artikel Pusat Bantuan dari database) ikut diterjemahkan Google, bukan disimpan dalam bahasa Inggris.
- **Google mengubah DOM halaman** (membungkus teks dengan `<font>`). Halaman publik sebagian besar statis; pada komponen Livewire yang memperbarui teks, dan pada bagian Alpine yang menulis teks lewat `x-text`, ada risiko tampilan kembali ke Indonesia atau galat DOM di peramban yang diterjemahkan. Hanya di halaman dengan pilihan English.
- **Terjemahan sungguhan tidak dapat saya buktikan dari lingkungan kerja** (tanpa akses ke Google). Yang dibuktikan di Chromium dengan skrip Google tiruan: kontrak pemuatan malas, cookie, status dropdown, argumen yang diberikan ke Google, dan tampilan HP. Hasil terjemahan dan perilaku cookie dengan skrip asli perlu diuji pemilik di staging atau produksi setelah sakelar hidup (langkah 3).
- **Tidak berlaku bagi pengunjung tanpa JavaScript**, dan tidak mengubah atribut `lang="id"`, judul tab, atau indeks mesin pencari (terjemahan terjadi di peramban).

## Pengujian

- `tests/Feature/PilihanBahasaTest.php` (7 tes): sakelar mati tidak meninggalkan jejak (markup, `lmsBahasa`, `translate.google`, `googtrans`) di empat halaman publik; sakelar hidup menampilkan dropdown desktop (`hidden lg:block`) dan blok HP dengan `translate="no"`; tidak ada tag `<script>`, `<link>`, atau `<iframe>` statis ke Google dan alamat `element.js` hanya satu kali (di fungsi pemuat malas) di bawah penjaga cookie; `<html lang="id">` tanpa `translate="no"` dan tanpa meta `notranslate` (sakelar mati dan hidup), dan merek serta kontak `translate="no"`; halaman program dan Kebijakan Privasi tidak memuat pilihan; kelas Tailwind komponen sudah ada di CSS yang di-commit (tanpa build ulang); sakelar tercatat di `.env.example` dan config bawaan mati.
- `UiBahasaIndonesiaTest` dan `RapiRapiLangDokumenTest` diubah: tidak lagi mengunci `translate="no"` (kini mengunci ketiadaannya).
- `docs/paket-e/harness-bahasa/e2e.cjs` (Chromium, 39 pemeriksaan): nol permintaan ke Google di empat halaman selama Indonesia; dropdown membuka, menutup (Escape dan klik luar), status dan centang; satu baris dan tanpa luapan di navbar desktop; memilih English menulis kedua cookie, memuat `element.js` tepat sekali dengan argumen yang benar, bertahan di halaman lain; kembali ke Indonesia menghapus cookie dan tidak memuat Google; HP 320, 360, 390 px: dropdown desktop tersembunyi, dua tombol >= 44 px, tanpa luapan.
