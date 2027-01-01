# Alamat resmi di footer web dan halaman Tentang Kami

Disetujui pemilik pada 1 Januari 2027. Hanya teks di dua berkas tampilan yang berubah: **tanpa migrasi**, tanpa kelas Tailwind baru (`public/build` tidak berubah), tanpa perubahan tautan, email, atau nomor telepon.

## Alamat

| | Teks |
|---|---|
| Lama (salah) | `Jl. Kabupaten, Jambon 01/21, Trihanggo, Gamping, Sleman, Yogyakarta 55291` |
| Resmi | `Grha Trilogika, Jl. Ontoseno No. 47, Jambon 01/21, Trihanggo, Gamping, Sleman, Daerah Istimewa Yogyakarta 55291` |

Bentuk panjang "Daerah Istimewa Yogyakarta" dipakai karena begitulah pemilik menulisnya. Teks kebijakan privasi yang disetujui pemilik (PR 82, L-20) menulis "DI Yogyakarta 55291"; kata-kata teks itu tidak boleh diubah, jadi kedua bentuk akan sama-sama ada di situs sampai pemilik memutuskan menyamakannya.

## Apa yang diganti

| Berkas | Baris | Tempat tampil |
|---|---|---|
| `resources/views/components/frontend/footer.blade.php` | 103 | Footer frontend, kolom "Get In Touch". Footer ini dipasang oleh `layouts/symposium` sehingga tampil di beranda (`/`), `/about`, `/courses`, `/promos/{slug}`, `/help-center`, dan halaman validasi sertifikat. |
| `resources/views/about.blade.php` | 228 | Halaman Tentang Kami, bagian "Hubungi Kami", kartu "Lokasi". |

Markup sekitarnya dipertahankan persis (satu `<span>` di footer, satu `<p class="text-xs ...">` di kartu). Teks panjang membungkus biasa; di HP 360 px tidak ada geser samping (`scrollWidth` 360 = `clientWidth` 360 di beranda dan `/about`).

## Setiap kemunculan yang ditemukan, dan keputusannya

Pencarian memakai pola Kabupaten, Jambon, Trihanggo, Gamping, 55291, Ontoseno, Grha, ditambah Yogya/Jogja/Sleman/DIY, `Jl.`/`Jalan`, kode pos, serta penanda peta dan data terstruktur (`maps.google`, `goo.gl/maps`, `geo.`, `PostalAddress`, `streetAddress`, `ld+json`, `itemprop`). Lingkup: `app`, `config`, `routes`, `resources`, `database` (seeder dan migrasi), `lang`, `public` (termasuk `public/build`), `tests`, `docs`, `scripts`, `README.md`, `.env.example`.

| Kemunculan | Keputusan |
|---|---|
| `resources/views/components/frontend/footer.blade.php:103` (alamat lama) | **Diganti** |
| `resources/views/about.blade.php:228` (alamat lama) | **Diganti** |
| `resources/views/livewire/certificate/show.blade.php:126` dan `show-elearning.blade.php:133`: `Yogyakarta, {tanggal terbit}` | **Dibiarkan.** Ini tempat penerbitan sertifikat (nama kota), bukan alamat kantor. Tes `CertificatePdfTest` menjaga teks itu. |
| `docs/paket-e/harness-l16d/seed-l16d.php:126` dan `:311`: kota contoh "Yogyakarta" dan "Dinas Pendidikan Kabupaten Contoh" | **Dibiarkan.** Data contoh untuk harness dokumentasi, bukan alamat kantor, tidak dijalankan di produksi. |
| `tests/Feature/PaymentReceiptAndCompanyBillingTest.php` dan tes lain dengan `Jl. Merdeka No. 10` dan sejenisnya | **Dibiarkan.** Alamat perusahaan pembeli fiktif untuk fixture tes. |
| `tests/Feature/AlamatResmiTest.php` | Baru di PR ini; menyebut alamat lama hanya sebagai contoh yang harus ditolak pemindai. |
| `app/Models/User.php` dan `ProfileUpdateRequest.php` (`postal_code`) | **Dibiarkan.** Kolom kode pos profil peserta, bukan alamat kantor. |

Tidak ditemukan: seeder atau migrasi yang menulis alamat kantor ke data produksi; alamat di `config/`, `lang/`, `routes/`, `.env.example`, `README.md`; alamat di `docs/` (tidak ada dokumen sejarah yang memuat alamat lama); data terstruktur JSON-LD alamat (satu-satunya JSON-LD di aplikasi adalah `Course`/`FAQPage` di halaman program, tanpa alamat); tautan peta atau koordinat.

## Catatan untuk pemilik

1. **Tautan peta atau koordinat: tidak ada** di repo ini, jadi tidak ada yang menunjuk alamat lama. Bila nanti ingin ada tombol "Lihat di peta", alamat resmi di atas perlu dipetakan ke titik yang benar lebih dulu.
2. **Isi yang tersimpan di basis data produksi tidak bisa diperiksa dari repo.** Artikel Pusat Bantuan, teks kebijakan privasi cadangan (`PRIVACY_POLICY_TEXT` di `.env`), dan isian teks lain yang diketik admin lewat panel mungkin masih memuat alamat lama. Mohon dicari dengan kata "Kabupaten" atau "Jambon" di panel admin.
3. **Email (L-8) dan `config/email_brand.php`** ada di PR 81 dan bukan bagian PR ini. Cabang PR 81 sudah memuat alamat resmi yang sama di `config/email_brand.php` (bukan di `resources/views`), jadi pemindai di sini tidak bertabrakan dengannya.
4. Di layar desktop 1280 px, "No." dan "47" bisa jatuh di baris berbeda (teks membungkus di kolom sempit). Tidak diubah supaya teks alamat tetap persis seperti yang disetujui.
5. Di halaman Tentang Kami layar lebar, kartu "Lokasi" sempit (tiga kartu berdampingan di separuh lebar halaman) sehingga alamat membungkus menjadi tujuh baris kecil. Tata letak kartu itu tidak diubah di PR ini.
6. PR 82 (L-20) menyentuh berkas footer yang sama (tautan "Kebijakan Privasi") di baris lain, dan teks kebijakannya (`resources/content/kebijakan-privasi.md`, di luar `resources/views`) memuat alamat yang sama dalam bentuk "DI Yogyakarta". Tidak konflik: `git merge-tree` bersih terhadap cabang PR 82 (`6951754`), cabang PR 81, dan `main`; pemindai hanya menyisir `resources/views`, jadi teks kebijakan tidak disentuh.

## Tes

`tests/Feature/AlamatResmiTest.php` (7 tes, 32 asersi):

- footer beranda memuat alamat resmi persis satu kali dan tidak memuat "Kabupaten";
- footer yang sama di `/about`, `/courses`, `/help-center`;
- kartu "Lokasi" di Tentang Kami memuat alamat resmi persis;
- email dan telepon footer tidak ikut berubah;
- **pemindai statis** menyisir SELURUH `resources/views` (bukan `docs`): setelah alamat resmi utuh dibuang dari isi berkas, tidak boleh tersisa `Jl. Kabupaten`, `Jalan Kabupaten`, `Jambon`, `Trihanggo`, `Ontoseno`, `Grha Trilogika`, atau `55291`. Jadi alamat lama atau potongan alamat yang bukan alamat resmi utuh tidak bisa muncul lagi di view mana pun tanpa tes merah;
- pemindai diuji sendiri pada teks contoh (alamat lama, terpecah baris, terpotong, alamat resmi utuh) agar tidak lolos diam-diam.

Terbukti gagal sebelum perbaikan: dengan dua berkas tampilan dikembalikan ke keadaan `main`, 5 dari 7 tes merah.

## Bukti tampilan

Chromium (Playwright), server lokal, basis data kosong. JPEG kecil dikomit di `docs/bukti-alamat/`; PNG penuh (deviceScaleFactor 2) tidak dikomit. Bilah navigasi tetap disembunyikan saat mengambil gambar elemen agar tidak menimpa gambar. Ikon Font Awesome di halaman Tentang Kami tampak kosong karena CDN-nya diblokir di sandbox tanpa internet; di produksi ikon itu tampil.

| Tampilan | Gambar |
|---|---|
| Footer beranda, desktop 1280 px | [footer-beranda-desktop.jpg](../bukti-alamat/footer-beranda-desktop.jpg) |
| Footer beranda, HP 360 px | [footer-beranda-hp360.jpg](../bukti-alamat/footer-beranda-hp360.jpg) |
| Tentang Kami, "Hubungi Kami", desktop 1280 px | [about-lokasi-desktop.jpg](../bukti-alamat/about-lokasi-desktop.jpg) |
| Tentang Kami, "Hubungi Kami", HP 360 px | [about-lokasi-hp360.jpg](../bukti-alamat/about-lokasi-hp360.jpg) |
