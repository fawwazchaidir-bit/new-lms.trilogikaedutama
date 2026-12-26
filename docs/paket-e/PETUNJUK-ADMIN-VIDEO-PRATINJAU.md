# Petunjuk Admin: Video Pratinjau di Halaman Program

Berlaku setelah **L-14 (PR #68)** dan **L-15 (PR #70)** dirilis. Hanya **admin** yang bisa mengubah isi halaman program (termasuk Video perkenalan dan sampul). Instruktur pemilik kursus hanya bisa menandai pelajaran sebagai pratinjau dan melihat keterangan di Kurikulum (lihat Pilihan B).

> Perubahan dari versi sebelumnya (setelah L-15): sampul kini **1280 × 720** dan otomatis dikecilkan oleh sistem; judul video **tidak lagi ditimpakan di atas sampul**; Kurikulum dan halaman isi program kini **memberi tahu video mana yang sedang tayang dan dari mana sumbernya**.

## 1. Apa yang tampil di halaman publik

- **Desktop:** pemutar 16:9 di kolom kiri hero (marun), di bawah subjudul dan di atas baris "Jejaring alumni". Flyer tetap di atas harga pada kartu kanan.
- **Ponsel:** pemutar muncul setelah tombol **Beli Kelas Sekarang**, lalu flyer, lalu kartu promo.
- Yang terlihat awalnya hanya **sampul + tombol play + label di kiri bawah**. Label di desktop berbunyi **"Putar: {judul video}"** (dipotong rapi bila panjang); di ponsel **"Putar pratinjau kelas"**. Video YouTube baru dimuat saat pengunjung mengklik, dan langsung diputar di tempat (tanpa pop-up).
- **Kursus tanpa video pratinjau:** tidak ada pemutar sama sekali, tampilan halaman tidak berubah.

Kursus hanya menampilkan pemutar setelah salah satu pilihan di bawah diisi.

## 2. Pilih sumber videonya

| | **Pilihan A: Video perkenalan** (disarankan) | **Pilihan B: Pelajaran bertanda pratinjau** |
|---|---|---|
| Cara | Tempel tautan YouTube di isian "Video perkenalan" | Di Kurikulum, nyalakan "Izinkan Pratinjau Gratis" pada satu pelajaran video YouTube |
| Judul di label pemutar (desktop) | "Putar: Video perkenalan" | "Putar: {judul pelajaran itu}" |
| Isi kelas ikut terbuka? | **Tidak.** Hanya ID video yang sampai ke halaman | **Ya.** Pelajaran itu bisa dibuka gratis oleh orang yang belum daftar |
| Cocok untuk | Video pemasaran khusus halaman jual | Mencicipi satu pelajaran sungguhan |

Aturan prioritas (tidak berubah): bila **dua-duanya ada, Video perkenalan yang dipakai.** Pelajaran pratinjau harus bertipe **video YouTube** (pelajaran unggahan mp4 atau PDF tidak bisa jadi pemutar halaman program). Bila ada beberapa pelajaran bertanda pratinjau, yang dipakai adalah yang paling awal (modul paling awal lebih dulu).

**Ini penyebab paling sering "pratinjau sudah dimatikan tapi videonya tidak berubah":** Video perkenalan masih terisi, sehingga ia yang menang. Sekarang Kurikulum menunjukkannya langsung (bagian 3).

## 3. Cara membaca keterangan di Kurikulum (baru di L-15)

Buka **Kurikulum** kursus. Di atas daftar modul ada kotak keterangan:

- **"Video pratinjau di halaman program: {judul} (dari Video perkenalan)"**: yang tayang adalah Video perkenalan. Pratinjau pelajaran apa pun tidak ditampilkan selama kolom itu terisi.
- **"Video pratinjau di halaman program: {judul} (dari pelajaran {judul})"**: yang tayang adalah pelajaran bertanda pratinjau paling awal.
- **"Belum ada video pratinjau di halaman program. Tandai satu pelajaran video YouTube sebagai Pratinjau, atau isi Video perkenalan."**: halaman program tidak menampilkan pemutar.
- Baris kecil kuning bila **Video perkenalan terisi tetapi bukan tautan YouTube yang sah**, sehingga diabaikan.
- Tautan **"Lihat halaman program"** (tab baru; untuk kursus yang sudah terbit) dan **"Ubah Video perkenalan"** (hanya admin). Instruktur pemilik melihat kotak yang sama tetapi tanpa tautan ubah, dengan catatan "Video perkenalan hanya dapat diubah oleh admin."

Pada daftar pelajaran, pelajaran yang sedang tayang di halaman program diberi lencana **"Tayang di halaman program"** di samping lencana Preview.

Di jendela edit pelajaran, di bawah saklar **"Izinkan Pratinjau Gratis"**, muncul catatan bila relevan:
- **kuning:** Video perkenalan terisi dan sah, jadi pelajaran ini tidak akan tampil sebagai pemutar walau pratinjaunya menyala;
- **abu-abu:** pelajaran ini bukan video YouTube, jadi tidak bisa jadi pemutar;
- **abu-abu:** ada pelajaran pratinjau yang lebih awal, jadi yang itu yang dipakai.

Semua keterangan ini langsung diperbarui setelah menyimpan, tanpa perlu memuat ulang halaman.

## 4. Langkah: isi Video perkenalan (Pilihan A)

1. Buka **Edit kursus** (akun admin), gulir **ke bawah melewati tombol "Update Course"** sampai bagian **"Isi halaman program (E-Learning Mandiri)"**.
2. Di bagian **"Harga, video, dan jadwal"**, isi **"Video perkenalan (tautan YouTube)"**.
3. Klik **"Simpan isi halaman"** (tombol di bagian bawah bagian itu).

Tautan yang diterima: `youtube.com/watch?v=...`, `youtu.be/...`, `youtube.com/embed/...`, `/shorts/...`, `/live/...`. Tautan non-YouTube ditolak saat disimpan (muncul pesan merah).

Di bawah isian itu kini ada **status**:
- **"Sedang tayang di halaman program ..."**: Video perkenalan dipakai. Status juga menyebut pelajaran mana yang akan dipakai bila isian ini dikosongkan.
- **"Kosong. Halaman program memakai pratinjau pelajaran: {judul}"** (atau "belum ada").
- **"Terisi tetapi bukan tautan YouTube yang sah, jadi diabaikan."**

Catatan:
- Atur video di YouTube sebagai **Publik** atau **Tidak publik (Unlisted)**, dan pastikan **"Izinkan penyematan"** aktif. Video Privat tidak bisa diputar. Unlisted bukan proteksi: siapa pun yang tahu tautannya bisa menonton.
- Teks bantu kecil di bawah isian kini berbunyi "menjadi video pratinjau di halaman program" (teks lama "kartu beli" sudah diganti).

## 5. Langkah: pasang sampul (poster)

Di bagian yang sama, kotak **"Poster video pratinjau"**, klik pilih berkas lalu **Simpan isi halaman**. Kosong = sistem memakai gambar mini (thumbnail) YouTube otomatis, dan itu cukup baik.

**Spesifikasi yang disarankan:**

| Hal | Anjuran |
|---|---|
| Rasio dan ukuran | 16:9, **1280 × 720 px** (teks bantu di formulir: "Disarankan 1280x720 (16:9). Gambar dikecilkan otomatis.") |
| Format | JPG, PNG, atau WebP |
| Ukuran berkas unggahan | Batas sistem **maks 1 MB** (SVG ditolak). Tidak perlu repot mengompres sampai kecil: sistem membuatkan salinan ringan sendiri |

**Apa yang terjadi saat disimpan:** sistem membuat dua salinan WebP, **1280 px** (untuk desktop) dan **640 px** (untuk ponsel), lalu halaman memakai salinan itu. Berkas asli tetap disimpan dan tidak berubah. Foto biasa 1280 × 720 biasanya menjadi sekitar 25-100 KB, jadi halaman tetap ringan di ponsel. Gambar yang sangat berderau atau sangat detail bisa tetap sedikit di atas 100 KB; itu wajar. Bila pembuatan salinan gagal, halaman otomatis memakai berkas asli dan tetap berfungsi.

**Mengapa ukuran penting?** Sampul adalah gambar pertama yang dimuat di ponsel. Dalam uji perbandingan di lingkungan percobaan, sampul asli ±200 KB membuat waktu muat elemen terbesar di ponsel ±2,5-2,9 detik, sedangkan dengan salinan otomatis menjadi ±1,2-1,4 detik. Angkanya relatif (simulasi, bukan angka produksi).

**Tata letak desain sampul:**
- **Judul video tidak lagi ditimpakan di atas sampul.** Judul ada di label kiri bawah saja. Jadi sampul **boleh** memuat tulisan sendiri di bagian atas, tidak perlu mengosongkan pita atas seperti anjuran lama.
- **Jangan taruh teks di tengah.** Tombol play merah besar ada di tengah.
- **Kiri bawah** tertutup label "Putar: ..." (desktop) atau "Putar pratinjau kelas" (ponsel). Jangan taruh teks penting di situ.
- Tepi atas dan bawah sampul otomatis digelapkan sedikit.
- Taruh subjek (wajah instruktur, produk) di **sisi kanan atau tengah-kanan**.

Menghapus sampul: klik **"Hapus gambar"** lalu **Simpan isi halaman**. Salinan otomatisnya ikut terhapus.

**Sampul yang sudah terunggah sebelum L-15** belum punya salinan otomatis. Halaman tetap menampilkannya (memakai berkas asli). Bila ingin dibuatkan salinannya, minta pengelola server menjalankan perintah sekali jalan (selalu `--dry-run` dahulu, lalu yang nyata, lalu ulang untuk memastikan hasilnya "salinan baru 0"):

```
php artisan program:posters --dry-run
php artisan program:posters
php artisan program:posters
```

Cara lain tanpa perintah: **unggah ulang** gambar sampulnya lewat Edit kursus, lalu **Simpan isi halaman**. (Menyimpan tanpa memilih berkas baru tidak membuat salinan.)

## 6. Langkah: pilih pelajaran pratinjau (Pilihan B)

1. Buka **Kurikulum** kursus, edit pelajarannya.
2. Jenis konten: **Video**, tempel tautan YouTube.
3. Nyalakan **"Izinkan Pratinjau Gratis"**, simpan.
4. Periksa kotak keterangan di atas daftar modul: pelajaran itu harus muncul sebagai sumber, dan pelajarannya berlencana **"Tayang di halaman program"**. Bila muncul catatan kuning/abu-abu di jendela edit pelajaran, baca alasannya (bagian 3).

Ingat: seluruh pelajaran ini jadi bisa dibuka gratis oleh orang yang belum daftar. Bila yang ingin Bapak/Ibu tampilkan hanyalah video promosi, pakai Pilihan A.

## 7. Daftar periksa setelah menyimpan

Buka halaman kursus di **jendela penyamaran (incognito)** supaya cache lama tidak ikut:

- [ ] Kotak keterangan di Kurikulum menyebut video yang Bapak/Ibu maksud, dan sumbernya benar.
- [ ] Desktop: pemutar ada di kiri bawah subjudul, flyer masih di atas harga, tombol Beli terlihat tanpa scroll.
- [ ] Ponsel: urutannya Beli, lalu pemutar, lalu flyer.
- [ ] Klik tombol play (atau tekan Enter/Spasi): video main **di tempat**, tidak ada pop-up.
- [ ] Sampul tidak terpotong aneh; tidak ada judul bertumpuk di atas sampul; label kiri bawah terbaca.
- [ ] Kursus lain yang tidak punya video: tampilannya tidak berubah.

Sampul yang baru diunggah tidak langsung terlihat? Pastikan sudah klik **"Simpan isi halaman"**, lalu muat ulang paksa (Ctrl+F5 / tarik layar ke bawah di ponsel).

## 8. Masalah yang sering muncul

| Gejala | Penyebab | Solusi |
|---|---|---|
| Pratinjau pelajaran dimatikan/diganti tetapi video di halaman tidak berubah | **Video perkenalan masih terisi**, dan selalu menang | Lihat kotak keterangan di Kurikulum; kosongkan Video perkenalan lewat Edit kursus bila ingin memakai pratinjau pelajaran |
| Pemutar tidak muncul | Tidak ada Video perkenalan yang sah, dan tidak ada pelajaran **video YouTube** bertanda pratinjau | Isi salah satu (bagian 4 atau 6). Cek tautannya benar-benar YouTube |
| Pesan merah saat menyimpan tautan | Bukan tautan video YouTube yang sah | Salin ulang dari tombol "Bagikan" di YouTube |
| Video "tidak tersedia" saat diklik | Video Privat, atau penyematan dimatikan | Ubah ke Publik/Unlisted, aktifkan "Izinkan penyematan" |
| Pesan kuning "Berkas gambar belum ada di server" | Berkas sampul hilang dari server | Unggah ulang sampul |
| Halaman terasa lambat di ponsel | Sampul lama tanpa salinan otomatis, atau gambar sangat berat | Unggah ulang sampul (atau minta perintah `program:posters` dijalankan) |
| Kotak keterangan di Kurikulum tidak muncul | Akun bukan admin atau bukan pemilik kursus | Gunakan akun admin atau akun instruktur pemilik kursus itu |

## 9. Untuk tim pemasaran: membaca datanya

Pemutaran pratinjau dicatat **hanya bila pengunjung menyetujui cookie** (jadi angkanya pasti lebih kecil dari pemutaran sebenarnya, tetapi tren dan perbandingan antarkursus tetap berguna):

- **Google Analytics 4:** event `video_start` dengan parameter `video_title` dan `course_id`.
- **Meta Pixel:** event kustom `PreviewPlay` (berisi id kursus). Bisa dipakai membuat **audiens retargeting**: "menonton pratinjau tapi belum membeli".

Ukuran yang layak dipantau: pemutaran dibagi kunjungan halaman, lalu bandingkan konversi pembelian antara yang menonton dan yang tidak.

**Saran isi video** (bukan aturan sistem): 60 sampai 120 detik, tampilkan hasil yang didapat peserta dalam 5 detik pertama, perkenalkan instruktur, akhiri dengan ajakan jelas ("Klik Beli Kelas Sekarang").
