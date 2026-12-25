# Audit PR #68 (L-14: video pratinjau di hero halaman program) dan review PR #69 (instruksi L-16: LMS nyaman di HP)

Tanggal: 26 Des 2026 · `main` @ `826df75`

## A. PR #68 — L-14 (head `418c4ad`, sudah memuat `main`)

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **6.320 lulus, 0 gagal** |
| CI GitHub PHP 8.2/8.3, bundel Vite | hijau |
| Migrasi / `app/` / `routes/` | tidak ada perubahan (hanya view, JS, build) |
| Test lama diubah | `ProgramFlyerViewTest`: 2 test yang memang mengunci "tombol pratinjau di bawah flyer" diganti dengan asersi setara atau lebih ketat. Dicatat di dokumen PR §4. Sah. |
| CSS/JS | build ulang identik dengan yang di-commit |

**Putusan: layak merge.**

### Yang terbukti
- **Desktop versi B:**
  - pemutar di hero (di bawah subjudul, di atas baris alumni);
  - flyer tetap di atas harga, dan tombol pratinjau kecil dihapus;
  - tanpa flyer, kartu dimulai dari harga.
- **HP:**
  - layar pertama 390×844 tidak berubah;
  - urutan tombol Beli → pemutar → flyer → promo.
- **Dua salinan pemutar** (desktop `hidden lg:block`, HP `lg:hidden`): salinan yang tersembunyi hanya memuat GIF data-URI, dan log jaringan menunjukkan tepat satu permintaan gambar sampul (D1, diizinkan instruksi bila disebutkan).
- **Kursus tanpa video:** tangkapan layar sebelum dan sesudah identik byte demi byte.
- **Pemutar facade:**
  - tidak ada iframe atau permintaan ke YouTube sebelum diklik;
  - ID divalidasi `^[A-Za-z0-9_-]{11}$` di server dan di JS;
  - iframe `youtube-nocookie` dengan `autoplay=1&rel=0&playsinline=1` dimuat di tempat;
  - klik ganda tidak membuat dua iframe;
  - tanpa `loading=lazy`, dan CLS ≤ 0,0002.
- **Pengukuran:** `video_start` (GA4) dan `PreviewPlay` (Meta) hanya bila persetujuan cookie ada. Tanpa data pribadi, tanpa CAPI, dan tidak galat bila Pixel/gtag tidak ada.
- **Hanya ID video yang sampai ke halaman.** `ProgramPage::preview` tidak berubah. Komponen `preview.blade.php` dihapus tanpa sisa rujukan.

### Catatan

1. **(MAJOR, tergantung konten) LCP ponsel memburuk bila gambar sampul unggahan admin berat.**
   - Contoh: sampul JPG 198 KB membuat LCP 1,58 s menjadi 2,85 s (skor 100 menjadi 96). Dengan sampul 58 KB, angkanya sama dengan sebelum L-14.
   - Perbaikan teknis (mengecilkan sampul saat diunggah, seperti `FlyerOptimizer`) ada di `app/`, yang di luar cakupan L-14.
2. **(S7)** Thumbnail YouTube (`i.ytimg.com`) dimuat **sebelum persetujuan cookie** di kursus yang tidak punya sampul unggahan. Alamat IP pengunjung ikut terkirim ke Google.
3. **(S4)** Judul yang ditimpakan di atas sampul **bertumpuk** dengan teks yang sudah ada di gambar sampul (terlihat di bukti `a2-desktop-1440-sesudah.jpg`).
4. **(S1)** Cadangan tinggi flyer (`flyerReserve`) masih menghitung tombol yang sudah dihapus (+58 px), sehingga flyer bisa sedikit lebih pendek di layar desktop pendek.
5. **(S13)** Teks bantu admin "Video perkenalan … menjadi video di kartu beli" sudah tidak sesuai. Ini sudah tercakup L-15 §2.3.
6. `video_start` juga terkirim ke tag Google Ads bila `GOOGLE_ADS_ID` diisi (sama seperti event lain). `course_id` dan `video_title` perlu didaftarkan sebagai dimensi kustom GA4 agar muncul di laporan.
7. Celah lama: regex `YouTube::id()` tanpa modifier `D` (ID berakhiran newline lolos). Tidak berbahaya (JS menolak), hanya catatan.

### Untuk diputuskan pemilik

| ID | Isi | Saran auditor |
|---|---|---|
| Z1 | LCP memburuk bila sampul berat | **Terima**, dengan aturan konten: **sampul 1280×720, ≤ 100 KB (WebP/JPG)**. Pengecilan otomatis saat unggah ditambahkan ke **L-15** |
| S7 | Thumbnail YouTube dimuat sebelum persetujuan cookie | **Terima sementara.** Unggah sampul sendiri untuk setiap kursus berbayar, sehingga `i.ytimg.com` tidak dipakai |
| S4 | Judul bertumpuk di atas sampul yang sudah bergambar teks | **Perbaiki di L-15:** judul cukup di label bawah ("Putar: {judul}"), tidak ditimpakan di atas gambar |
| S5 | Pemutar juga tampil untuk peserta yang sudah terdaftar | Terima |
| S1 | Sisa +58 px di cadangan tinggi flyer | Perbaiki di L-15 (satu baris) |
| D1 | Dua salinan pemutar yang dirender server, bukan satu elemen yang dipindah | Terima (tidak ada permintaan ganda) |

## B. PR #69 — dokumen instruksi L-16 (review)

- **Isinya hanya dokumen** (instruksi, tangkapan layar audit HP, harness), tanpa kode. Aman di-merge.
- PR dibuka dari branch lama `claude/lucid-pasteur-wjmdav`, yang membawa riwayat commit 10–12 Des. Isinya sama dengan `main` (sudah masuk lewat #62), jadi merge hanya menambah 11 berkas L-16. Branch terhapus otomatis setelah merge.
- **Kualitas instruksi baik:**
  - temuan terukur (T1–T17) dengan lokasi berkas;
  - prinsip "desktop tidak berubah, fungsi tidak hilang" dan daftar fitur wajib di §8;
  - uji perangkat nyata;
  - dipecah per PR (L-16a sampai L-16e).
- **Catatan auditor untuk ditambahkan saat diserahkan ke developer (tidak menghalangi merge):**
  1. **L-16d (panel admin) wajib mengikuti kewenangan L-13** (`App\Support\Kewenangan`/Gate): kartu atau tabel admin di HP tidak boleh memperlihatkan menu atau data yang tidak boleh dilihat instruktur.
  2. **Urutan berkas yang sama:** L-15 dan L-16d sama-sama mengubah `livewire/admin/course-curriculum.blade.php`, jadi **kerjakan L-15 lebih dulu**. L-14 (#68) dan L-16a menyentuh halaman berbeda; bentrok hanya di `public/build` (build ulang).
  3. **Prioritas yang disarankan:** L-16a (kelas dan tes, dampak terbesar bagi peserta) → L-16c → L-16b → L-16d. L-16e tidak dikerjakan dulu (U2 bawaan).
  4. **U1 (tugas harian boleh foto 10 MB)** memerlukan setelan PHP cPanel (`upload_max_filesize` ≥ 12M, `post_max_size` ≥ 16M) sebelum rilis. Masukkan ke checklist rilis L-16b.
  5. Estimasi ±34 jam: rilis bertahap per PR.

**Saran: merge #69.**

## C. Keputusan pemilik dan merge (26 Des 2026)

- Pemilik **menyetujui** Z1, S7, S4, S5, S1, dan D1 sesuai saran auditor. Tindak lanjut (pengecilan sampul, judul tidak bertumpuk, cadangan tinggi flyer, teks bantu) ditambahkan ke **instruksi L-15 §2.5**.
- Aturan konten admin: **sampul pratinjau 1280×720, ≤ 100 KB**. Unggah sampul sendiri untuk setiap kursus berbayar.
- #68 di-merge (`7f62569`). Kode `main` identik dengan head yang diuji (MySQL 8: 6.320 lulus).
- #69 di-merge (`9cdaef5`), hanya dokumen. Catatan B.1–B.5 disampaikan ke developer bersama instruksi L-16.
