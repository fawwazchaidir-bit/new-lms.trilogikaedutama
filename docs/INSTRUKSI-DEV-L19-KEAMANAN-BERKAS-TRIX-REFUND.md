# Instruksi Developer L-19 — Keamanan berkas, Trix, kunci penilaian, pembersih berkas, dan status Refunded

Tanggal: 29 Des 2026 · Basis: `main` @ `9ad934c` (produksi `f86ff86`) · Pemberi tugas: pemilik (Fawwaz)

Instruksi ini dibagi **dua PR**:
- **`L-19a`** (keamanan dan integritas data, bagian A dan B): prioritas, rilis lebih dulu.
- **`L-19b`** (status Refunded, bagian C): boleh menyusul.

Sumber butir: `docs/AUDIT-PR66.md` (N25, N30), `docs/paket-e/USULAN-KEPUTUSAN-L13.md` §N25/§N30, `docs/AUDIT-PR80.md` (M1, P1, U2, U5, kunci penilaian).

---

## A. Keamanan

### A1. N30 — Video unggahan tidak boleh bisa dibuka tanpa login
**Keadaan sekarang:**
- `CourseCurriculum` menyimpan video lewat `store('lesson_videos', 'public')`, dan `classroom/show.blade.php` memutarnya dari `Storage::url(...)`.
- Akibatnya, siapa pun yang tahu tautan `/storage/lesson_videos/...` bisa menonton materi berbayar **tanpa login dan tanpa membeli**.
- `LessonDocumentController` dan `LessonTaskDownloadController` juga masih punya **cadangan disk `public`** untuk berkas lama.

**Yang dibuat:**
1. **Unggahan baru** disimpan di disk privat `local` (`lesson_videos/`).
2. **Rute baru** `GET /lesson-video/{lesson}` (misalnya `lesson.video`) lewat controller ber-Gate. Aturannya **sama persis** dengan dokumen pelajaran (`LessonDocumentController`):
   - peserta terdaftar dengan akses aktif;
   - pelajaran pratinjau gratis untuk pengguna login;
   - staf yang berhak (Gate L-13).
   - Lainnya ditolak 403. Akun nonaktif sudah ditolak middleware.
3. **Streaming wajib mendukung `Range`/206**, supaya video bisa dimajukan dan diputar di Safari iOS. Pakai `response()->file()` / `BinaryFileResponse` dari Symfony, yang sudah menangani Range. **Jangan** membaca seluruh berkas ke memori (batas memori cPanel).
   - Header: `Content-Type` sesuai berkas, `Accept-Ranges: bytes`, `Cache-Control: private`, `X-Content-Type-Options: nosniff`, `Content-Disposition: inline`.
4. `show.blade.php` memakai `route('lesson.video', …)`, bukan lagi `Storage::url`. Tambahkan `controlsList="nodownload"` dan `oncontextmenu` pencegah klik kanan. Itu hanya penghalang ringan, bukan perlindungan; perlindungan sesungguhnya ada di butir 2.
5. **Migrasi berkas lama** lewat perintah artisan `pelajaran:pindahkan-video-privat`:
   - bawaan **dry-run**: daftar berkas, jumlah, dan total ukuran;
   - `--execute --yes`: menyalin ke disk `local`, memverifikasi ukuran dan sha256, baru menghapus salinan `public`;
   - idempoten dan bisa dilanjutkan bila terhenti;
   - kolom `lessons.content` tidak perlu berubah bila jalurnya relatif sama (`lesson_videos/...`). Sebutkan di PR.
6. **Masa transisi:** selama migrasi belum dijalankan, controller membaca disk `local` lebih dulu, lalu jatuh ke `public` (tetap lewat Gate). Sesudah migrasi produksi terkonfirmasi, cadangan `public` untuk **video, dokumen, dan berkas tugas** dihapus di PR berikutnya. Catat sebagai langkah pasca-rilis.

**Test:**
- tamu 403;
- peserta tanpa enrollment 403, kecuali pelajaran pratinjau;
- peserta terdaftar 200 dan permintaan Range mendapat 206;
- akses kedaluwarsa 403;
- instruktur lain 403, pemilik kursus dan admin 200;
- tautan `/storage/lesson_videos/...` untuk unggahan baru tidak ada lagi;
- perintah migrasi: dry-run tidak mengubah apa pun, `--execute` memindahkan dengan sha256 cocok, dan jalan kedua tidak berbuat apa-apa.

### A2. N25 — Snapshot Livewire harus terikat pengguna
**Keadaan sekarang (terukur di audit #65/#66):**
- Peserta S2 yang memegang snapshot halaman milik S1 bisa memanggil `Classroom\Show::downloadSubmission` dan mendapat **berkas tugas S1**.
- `SubmissionForm::toggleForm` menampilkan nilai, umpan balik, dan nama berkas tugas akhir S1.
- Non-staf tanpa enrollment yang memegang snapshot staf masih bisa memulai kuis, Pre-Test, atau Post-Test.

**Yang dibuat:**
1. Di **setiap aksi yang mengembalikan data atau berkas milik peserta** (`downloadSubmission`, `SubmissionForm` dan aksi-aksinya, serta aksi sejenis yang ditemukan), **muat ulang data dari `auth()->id()`**. Jangan percaya properti di snapshot. Bila id pemilik tidak cocok: 403.
2. **Komponen pemain tes** (`QuizPlayer`, `PreTestPlayer`, `PostTestPlayer`, `SubmissionForm`): tambahkan hook `hydrate` (atau trait bersama) yang mewajibkan salah satu dari:
   - enrollment aktif di kursus itu;
   - staf yang lolos Gate pratinjau kursus;
   - pelajaran pratinjau gratis (kuis pratinjau).
   - Bila tidak memenuhi: 403. Simpan id pengguna pemuat sebagai `#[Locked]`; bila berbeda dengan `auth()->id()`, langsung 403.
3. Sapu seluruh `app/Livewire` untuk properti yang menyimpan id/model milik pengguna lain dan tidak dicek ulang. Laporkan daftarnya di PR.

**Test:** replay snapshot S1 oleh S2 (sesama peserta di kursus yang sama) pada `downloadSubmission`, `SubmissionForm`, dan ketiga pemain tes harus 403, tanpa baris percobaan baru (`quiz_attempts`/`post_test_attempts` tetap). Jalur sah (S1 sendiri, staf berhak, pratinjau) tetap 200.

### A3. Trix ≥ 2.1.18 dan matikan lampiran berkas
**Keadaan sekarang:** sejak #80, Trix **2.0.8** dibundel lokal (`admin-editor`). Versi ini punya **9 celah XSS yang sudah diketahui** (tempel/seret konten, tautan `javascript:`, lampiran, atribut terserialisasi), semuanya diperbaiki di **2.1.18**.

**Yang dibuat:**
1. Naikkan `trix` ke rilis **2.1.x terbaru**, lalu `npm ci` + `npm run build`, dan commit `public/build`.
2. **Matikan lampiran:** tolak event `trix-file-accept` (`preventDefault`) dan sembunyikan tombol lampiran di toolbar. Repo tidak punya kode unggah lampiran, jadi lampiran yang diseret hanya membuat konten rusak.
3. Pastikan sanitasi `RichText` di sisi server **tetap** menyaring konten (tanpa `javascript:`, `on*=`, `<script>`, `data:` selain gambar yang diizinkan). Tambahkan test untuk payload tersebut.
4. Uji manual: editor pelajaran dan artikel bantuan masih bisa mengetik, memformat, menyisipkan gambar lewat tombol "Upload & Insert" yang sudah ada, dan menyimpan.

**Test:**
- versi di `package-lock.json` ≥ 2.1.18 (test mengunci batas bawah);
- `trix-file-accept` ditolak (test struktur JS);
- payload XSS tersimpan dalam keadaan tersaring.

---

## B. Integritas data tugas

### B1. Kunci penilaian vs kirim ulang tugas harian
**Celah:** di `Classroom\Show::submitTask`, pemeriksaan "sudah dinilai" dan `updateOrCreate` tidak dikunci. Bila instruktur menilai tepat di antara keduanya, nilai dan umpan baliknya terhapus, dan sejak K4 (#80) **berkas yang sudah dinilai ikut terhapus**.

**Yang dibuat:**
1. `submitTask`: bungkus baca, cek "sudah dinilai", lalu `updateOrCreate` dalam **transaksi DB** dengan `lockForUpdate` pada baris `lesson_task_submissions` milik peserta. Cek status dinilai **di dalam kunci**. Hapus berkas lama hanya **setelah commit** (K4 tetap).
2. `LessonSubmissionManager::saveGrading` (dan `SubmissionManager::saveGrading` untuk Tugas Akhir): kunci baris yang sama, lalu tolak bila `file_path`/`updated_at` berubah sejak modal dibuka. Pesannya: "Peserta baru saja mengirim ulang tugas. Muat ulang untuk menilai versi terbaru." Simpan penanda versi sebagai `#[Locked]`.
3. **P1:** bila `store()` mengembalikan `false`, hentikan dengan pesan galat. Jangan menyimpan `file_path = false`.

**Test:** urutan "dinilai lalu kirim ulang" ditolak, sehingga nilai dan berkas utuh. Urutan "kirim ulang lalu menilai dengan modal lama" ditolak dengan pesan di atas. `store()` palsu yang gagal tidak menulis baris.

### B2. Pembersih berkas tugas harian yatim (U2)
Perintah `tugas:bersihkan-berkas-yatim`:
- **bawaan dry-run**: mendaftar berkas di bawah `lesson_submissions/` (disk `local` dan `public`) yang **tidak dirujuk** baris `lesson_task_submissions` mana pun dan **berumur lebih dari 24 jam** (melindungi unggahan yang sedang berjalan);
- laporan berisi jumlah, total ukuran, dan 20 contoh jalur;
- `--execute --yes` menghapus dan mencatat ringkasan di log;
- **tidak** menyentuh `submissions/` (Tugas Akhir), `lesson_documents/`, maupun `lesson_videos/`.

**Test:** berkas yatim lama terhapus. Berkas yang dirujuk, berkas di bawah 24 jam, dan berkas di folder lain tidak tersentuh. Dry-run tidak menghapus apa pun.

---

## C. Status "Refunded" (PR `L-19b`)

### C1. Latar
Sesuai kontrak LMS–FMS butir C4, refund dikerjakan **finance** (lewat refund Midtrans atau transfer bank), dan nota kredit dibuat di FMS. LMS **tidak mengirim apa pun ke FMS** saat refund (tetap berlaku). Masalahnya, transaksi yang sudah direfund **tetap berstatus Paid** di LMS. Akibatnya "Total Pemasukan" di Dashboard dan Pembayaran terlalu besar, dan akses peserta harus dicabut terpisah.

### C2. Yang dibuat
1. **Migrasi aditif:**
   - tambah nilai status `refunded` pada `transactions.status` (periksa definisi kolom terkini, karena awalnya enum);
   - kolom baru nullable: `refunded_at`, `refund_amount` (desimal), `refund_fee` (desimal, biaya transfer yang ditanggung lembaga, hanya catatan), `refund_method` (`midtrans`/`transfer_bank`/`lainnya`), `refund_reference`, `refund_note`, `refunded_by` (FK `users`, `nullOnDelete`).
   - **Daftarkan `refunded_by` di `HapusAkunAman`** sebagai penghalang (test `information_schema` L-18b akan menagihnya).
2. **Aksi "Tandai refund"** di **Admin → Pembayaran**, hanya untuk transaksi Paid. Modal berisi:
   - Tanggal refund;
   - **Nominal dikembalikan ke peserta** (bawaan = nominal dibayar, tidak boleh lebih);
   - **Biaya transfer ditanggung lembaga** (opsional; contoh Rp2.500 BI-FAST, **tidak** ditambahkan ke nominal refund);
   - Metode;
   - Nomor referensi/kwitansi FMS;
   - Catatan;
   - centang **"Cabut akses peserta ke kursus ini"** (bawaan aktif);
   - konfirmasi dengan mengetik kode transaksi.
3. **Cabut akses** dengan mengisi `enrollments.expires_at = now()` pada enrollment kursus tersebut. **Jangan menghapus enrollment**, supaya progres dan riwayat tetap ada, dan **jangan mengubah `Enrollment.php`**. Untuk bundel, cabut semua kursus dalam bundel itu (sebutkan di PR bila ada kasus khusus).
4. **Angka pendapatan:**
   - `Dashboard` dan `TransactionManager` menghitung **Pendapatan bersih = jumlah Paid − jumlah `refund_amount`** (atau mengecualikan `refunded` dan menampilkan baris "Refund" terpisah; pilih yang paling jelas dan sebutkan di PR);
   - tambah kartu/saringan **Refunded**;
   - Ekspor CSV memuat kolom refund.
5. **Aman terhadap webhook (wajib dibuktikan):** notifikasi Midtrans susulan (`settlement`, `capture`, `refund`, dll.) **tidak boleh** mengubah transaksi `refunded` kembali menjadi Paid, atau mendaftarkan ulang peserta.
   - **Jangan mengubah kode uang D3** (`CheckoutService::applyGatewayStatus`, `applyOldCodePayment`, `flagDuplicatePayment`, `Transaction::booted`).
   - Buktikan dengan test bahwa jalur yang ada sudah aman. **Bila ternyata perlu menyentuh D3, berhenti dan laporkan dulu ke auditor/pemilik.**
6. **Kewenangan:**
   - Gate baru `keuangan.refund`: admin aktif dan superadmin (setara dengan kewenangan mengubah status ke Lunas yang sudah ada); instruktur dan peserta 403.
   - Log `transaction.refunded` berisi id transaksi, id pelaku, nominal, dan metode (tanpa data pribadi).
7. **Tanpa pengiriman ke FMS:** baris `fms_outbox` yang sudah ada **tidak diubah**. Modal menampilkan pengingat: "Catat nota kredit di FMS, merujuk nomor kwitansi penjualan asli."
8. **Tampilan peserta:** halaman pembayaran berhasil dan dasbor tidak lagi menawarkan "Mulai Belajar" untuk transaksi `refunded`. Peserta yang ingin kembali bisa membeli lagi seperti biasa.

### C3. Test
- refund penuh dan sebagian tersimpan; nominal > dibayar ditolak; `refund_fee` tidak mengubah `refund_amount`;
- akses dicabut (`expires_at`) dan progres utuh;
- tanpa centang, akses tetap;
- pendapatan Dashboard dan Pembayaran berkurang sesuai `refund_amount`;
- webhook `settlement`/`refund` susulan tidak membalik status dan tidak membuat enrollment;
- instruktur dan peserta 403; payload Livewire palsu tetap lewat Gate;
- `fms_outbox` tidak berubah;
- `HapusAkunAman` menolak menghapus akun pelaku refund.

---

## D. Batasan umum

- **Kode uang D3, `Enrollment.php`, dan pengiriman FMS tidak disentuh.** Bila tidak bisa dihindari: berhenti dan laporkan.
- Migrasi hanya aditif (C2.1), dengan `down()` yang aman.
- Hormati Gate/Policy L-13; jangan menambah `hasRole` baru.
- Jangan mengubah test lama, kecuali yang memang mengunci perilaku yang diperbaiki. Sebutkan satu per satu beserta alasannya.
- `public/build` dibangun ulang dan di-commit bila JS/CSS berubah.
- CI GitHub hijau. Sertakan langkah rilis: urutan migrasi, perintah migrasi video (dry-run dulu), dan perintah pembersih berkas (dry-run dulu).

## E. Keputusan pemilik (default, untuk dikonfirmasi)

| ID | Isi | Default |
|---|---|---|
| U1 | Video pratinjau gratis tetap bisa ditonton pengguna login tanpa membeli (sama dengan dokumen) | **Ya** |
| U2 | Cadangan disk `public` dihapus pada PR berikutnya, setelah migrasi video produksi terkonfirmasi | **Ya** |
| U3 | Lampiran berkas di editor Trix dimatikan (gambar tetap lewat tombol Upload & Insert) | **Ya** |
| U4 | Yang boleh menandai refund: admin aktif dan superadmin | **Ya** |
| U5 | Refund sebagian diperbolehkan (misalnya dipotong biaya administrasi sesuai S&K) | **Ya** |
| U6 | Biaya transfer refund hanya dicatat (beban lembaga), tidak menambah nominal refund | **Ya** |
| U7 | Akses dicabut dengan mengakhiri masa akses, tanpa menghapus enrollment | **Ya** |

## F. Keputusan pemilik (29 Des 2026)

Pemilik **menyetujui U1–U7 sesuai default**. Developer tidak perlu menulis usulan untuk butir-butir ini; ajukan hanya penyimpangan baru.
