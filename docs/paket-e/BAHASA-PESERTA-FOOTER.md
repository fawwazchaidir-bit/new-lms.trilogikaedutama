# Menu area peserta dan footer beranda berbahasa Indonesia

Permintaan pemilik, 1 Januari 2027, lanjutan dari menu beranda yang diindonesiakan di L-20 dan dari daftar "masih Inggris" yang dilaporkan sesudahnya. Hanya teks yang berubah: kelas Tailwind, tautan, dan urutan elemen tidak disentuh, sehingga bundel Vite (`public/build`) tidak berubah.

## Yang diubah

| Tempat | Sebelum | Sesudah |
|---|---|---|
| Navbar peserta (`components/user/navbar`) | Home, Courses, About, Help | Beranda, Katalog Kelas, Tentang Kami, Bantuan |
| Dropdown akun peserta | Dashboard, Profile, Log out | Dasbor, Ubah Profil, Keluar |
| Sidebar peserta (`components/user/sidebar`) | Student, Dashboard, All Courses, Settings, Log Out | Peserta, Dasbor, Semua Kelas, Pengaturan, Keluar |
| Dropdown layout app | Profile, Log out | Ubah Profil, Keluar |
| Layout ruang kelas | Dashboard, Log Out, judul "Classroom" (tab dan header desktop) | Dasbor, Keluar, "Ruang Kelas" |
| Judul tab layout peserta | `... - Dashboard` | `... - Dasbor` |
| Footer beranda | Follow Us, About Us, Learning, Training, Get In Touch, Monday - Friday, 08 am - 05 pm, All rights reserved | Ikuti Kami, Informasi, Pembelajaran, Pelatihan, Hubungi Kami, Senin - Jumat, 08.00 - 17.00, Hak cipta dilindungi |
| Profil peserta | tanggal "Bergabung sejak" memakai nama bulan Inggris, placeholder "PT. Example" | nama bulan mengikuti bahasa aplikasi (mis. "05 Agt 2026"), placeholder "PT Contoh" |
| Dasbor peserta (keadaan kosong) | "Setelah enroll ... dashboard ini" | "Setelah mendaftar ... dasbor ini" |
| Halaman selesai kelas | tombol "Ke Dashboard" | "Ke Dasbor" |

Kolom footer "About Us" diberi judul "Informasi" (bukan "Tentang Kami") supaya tidak kembar dengan tautan pertamanya, "Tentang Kami".

Alamat resmi, email, telepon, dan tautan sosial di footer tidak berubah. Tes email L-8 yang menyalin teks footer web (`EmailL8KontakDanKonfigTest`) disesuaikan ke teks baru; jam layanan di web dan di email kini sama maknanya.

## Yang sengaja tidak diubah

- **Pemutar pelajaran** (`livewire/classroom/*`): Previous/Next Lesson, Zoom In/Out, Submit Quiz, Loading PDF. Panjang teksnya dikunci tes tata letak HP L-16 (bar navigasi pelajaran, kuis, viewer PDF) dan sudah dicatat sebagai keputusan terpisah (U4 di `INSTRUKSI-DEV-L16-MOBILE-ANDROID-IOS.md`). Bila diminta, dikerjakan sebagai PR sendiri dengan uji di layar 320 px.
- **Menu admin** (navbar dan sidebar admin): di luar permintaan.
- **"Dashboard siswa"** (judul kecil di atas sapaan dasbor peserta) dan `aria-label="Kembali ke dashboard"` di layout kelas: dikunci tes yang ada (`DashboardUrutanHpTest`, `KerangkaKelasHpTest`).
- **Halaman verifikasi email** (`auth/verify-email`): seluruhnya masih Inggris lewat `__()` tanpa terjemahan di `lang/id.json`, termasuk tombol "Log Out". Dilihat peserta yang belum memverifikasi email; layak dikerjakan sebagai paket sendiri.

## Catatan untuk pemilik

- Tautan **Pelatihan** dan **Webinar** di footer masih `href="#"` (belum menuju halaman mana pun).
- Navbar atas peserta memakai "Katalog Kelas" dan sidebar memakai "Semua Kelas" untuk tujuan yang sama (`/courses`); halaman profil dijangkau lewat "Ubah Profil" (dropdown) dan "Pengaturan" (sidebar). Pilihan ini disengaja: navbar seragam dengan menu beranda, sidebar seragam dengan judul halaman katalog. Mudah diseragamkan bila diinginkan.
- Dokumen yang sudah digabung sebelumnya (`L20-KEBIJAKAN-PRIVASI.md`, `ALAMAT-RESMI-WEB.md`) masih menyebut navbar peserta "tetap About" dan kolom footer "Get In Touch"; keterangan itu kini digantikan oleh dokumen ini.

## Pengujian

- `tests/Feature/MenuPesertaFooterBahasaIndonesiaTest.php`: label baru ada dan label Inggris lama tidak ada di navbar, sidebar, dasbor, dropdown, footer; alamat, email, telepon, dan tautan footer tidak berubah; bulan profil berbahasa Indonesia; pemutar pelajaran dan menu admin sengaja tidak diubah. Uji mutasi: mengembalikan enam tampilan ke keadaan sebelumnya menggagalkan tes ini.
- Disesuaikan: `TautanAboutNavbarTest` (navbar peserta kini "Tentang Kami"), `KerangkaKelasHpTest` (judul header desktop "Ruang Kelas"), `EmailL8KontakDanKonfigTest` (teks footer web), harness Chromium `docs/paket-e/harness-l16c/e2e.cjs` (A7, label per peran).
- Chromium: lebar 1440, 1280, 1024, 768, 390, 320 px tanpa luapan horizontal; navbar atas satu baris di lg; sidebar HP, dropdown akun, dan footer diperiksa dengan tangkapan layar.
