# Usulan keputusan L-11 (hal baru yang belum diputuskan pemilik)

Dokumen ini hanya memuat **penyimpangan dan hal baru**. Keputusan L11-U1 sampai L11-U6 sudah **disetujui pemilik pada 23 Des 2026** (instruksi `docs/INSTRUKSI-DEV-L11-BANK-SOAL-PRE-TEST.md` bagian 7) dan tidak diulang di sini.

Pembagian nomor: **bagian A** (Pre-Test, instruksi 2.1 sampai 2.3, dokumen `L11-BANK-SOAL-PRE-TEST.md`) memakai **L11-U7 dan L11-U8** (U8 terdiri atas butir a sampai d). **Bagian B** (Post-Test bagi rata, instruksi 2.4, dokumen `L11-JUMLAH-TOTAL-POST-TEST-BAGI-RATA.md`) memakai **L11-U9 dan seterusnya** di bagian bawah berkas ini. Setiap usulan sudah dikerjakan dengan **pilihan bawaan yang paling konservatif**; pemilik cukup menjawab bila ingin pilihan lain.

---

## Bagian A: Pre-Test (2.1 sampai 2.3)

### L11-U7: `hydrate()` PreTestManager sedikit lebih ketat daripada `PostTestManager`

* **Belum diputuskan:** instruksi 2.3 meminta pola `PostTestManager`: lolos bila admin, atau `course->instructor_id` sama dengan pengguna. Dengan pola itu, pengguna yang **peran instrukturnya dicabut** (diturunkan menjadi siswa) tetapi masih tercatat sebagai `instructor_id` kursus tetap lolos di setiap permintaan lanjutan, padahal butir 7 instruksi meminta "pengguna yang perannya dicabut di tengah sesi mendapat 403 pada permintaan berikutnya".
* **Pilihan bawaan (dikerjakan):** pemilik kursus lolos hanya bila **masih berperan instruktur** (`hasRole('instructor')`); admin tetap lolos lewat peran admin. Selebihnya sama dengan `PostTestManager`.
* **Alasan:** hanya dengan syarat itu skenario "peran instruktur dicabut" benar-benar menghasilkan 403 (ada tesnya: `peran instruktur pemilik dicabut di tengah sesi`). Pengguna sah tidak terdampak: halaman ini hanya bisa dibuka lewat middleware `role:admin|instructor`, jadi pemilik yang sah selalu punya salah satu dari dua peran itu.
* **Dampak:** hanya pengguna yang peran instrukturnya dicabut dan bukan admin kehilangan akses di permintaan berikutnya (yang dimaksud). Tidak ada perubahan bagi admin dan instruktur aktif.
* **Terbuka untuk dipertimbangkan:** `PostTestManager` (hydrate dari L-10), `CourseCurriculum`, dan `CourseEdit` masih memakai pola lama. PR ini tidak menyentuh `PostTestManager` (aturan pekerjaan), jadi pengetatan serupa di sana adalah tugas terpisah bila pemilik menghendaki.

### L11-U8: rincian validasi dan tampilan Pre-Test yang tidak dirinci instruksi

Empat keputusan kecil, masing-masing dikerjakan dengan pilihan paling konservatif.

**L11-U8a: "jumlah soal di bank" = soal AKTIF (tanpa soal arsip L-10).**
* *Belum diputuskan:* instruksi menyebut "jumlah soal di bank" tanpa menyebut soal arsip yang baru ada sejak L-10.
* *Bawaan (dikerjakan):* bank = `PostTest::questions()`, yaitu soal aktif (`archived_at` kosong). Hitungan yang sama dipakai validasi, status, peringatan, `effectiveBankCount()`, `questionsPerAttempt()`, dan pengundian, sehingga angka yang dilihat admin selalu sama dengan yang diterima peserta.
* *Alasan:* mengikuti prinsip L-10 (relasi `questions()` aman secara bawaan; soal arsip tidak pernah diundi atau dihitung). Menghitung soal arsip membuat peringatan dan validasi tidak cocok dengan pengundian.
* *Dampak:* hari ini nol. `PreTestManager` belum punya tombol arsip (butir 7 L-10, bukan tugas ini); soal arsip di Pre-Test baru bisa muncul lewat basis data. Bila UI arsip Pre-Test kelak dibuat, validasi yang ada langsung benar.

**L11-U8b: sidebar kelas ikut menampilkan jumlah per peserta.**
* *Belum diputuskan:* instruksi 2.2 hanya menyebut dua tempat di `pre-test-player.blade.php` (header dan kartu). Ada tempat ketiga yang membocorkan jumlah bank: sidebar kelas (`show.blade.php`, "N soal • 1x percobaan") memakai `$coursePreTest->questions()->count()`.
* *Bawaan (dikerjakan):* satu baris di `show.blade.php` memakai `questionsPerAttempt()`, sama seperti sidebar Post-Test di berkas yang sama.
* *Alasan:* tanpa ini peserta tetap melihat "10 soal" di sidebar sementara layar utama menulis "4 Soal", dan tujuan instruksi (peserta tidak melihat seluruh bank) tidak tercapai.
* *Dampak:* hanya teks sidebar. Untuk Pre-Test tanpa nilai terisi, angkanya tetap jumlah bank (perilaku lama). Ada tesnya.

**L11-U8c: menyimpan Pre-Test ditolak bila nilai tersimpan kini lebih besar dari bank, sampai admin mengoreksinya.**
* *Belum diputuskan:* instruksi meminta penolakan nilai di atas bank dan peringatan bila **nilai tersimpan** ≥ bank (misalnya soal dihapus sesudahnya). Instruksi tidak menyebut apa yang terjadi bila admin lalu menyimpan pengaturan **lain** (judul, durasi) dengan kolom yang masih berisi nilai lama itu.
* *Bawaan (dikerjakan):* penyimpanan ditolak dengan pesan "Tidak boleh lebih dari jumlah soal di bank ({N})." dan **tidak ada yang tersimpan** (tidak ada penyimpanan sebagian). Admin mengosongkan kolom atau menurunkannya, lalu menyimpan.
* *Alasan:* paling konservatif dan paling mudah dijelaskan: aturan validasi sama untuk semua simpanan, dan peringatan di form sudah memberi tahu penyebabnya. Peserta tidak terdampak (pengundian memakai semua soal bila nilai ≥ bank).
* *Alternatif:* izinkan menyimpan pengaturan lain selama angka di kolom tidak diubah, dan hanya peringatkan. Lebih lunak, tetapi membuat dua jalur validasi.
* *Dampak:* hanya admin yang memuat Pre-Test dengan nilai tersimpan yang sudah melebihi bank; satu langkah tambahan (koreksi kolom).

**L11-U8d: batas atas teknis jumlah per peserta = batas kolom (4294967295).**
* *Belum diputuskan:* aturan instruksi `nullable|integer|min:1` tidak punya batas atas. Kolom `random_questions_count` bertipe `unsigned integer`; angka di atas 4294967295 yang lolos validasi (mungkin bila bank masih kosong dan tidak ada pembanding) menjadi galat basis data (HTTP 500).
* *Bawaan (dikerjakan):* tambahkan `max:4294967295` pada aturan, sehingga angka raksasa menjadi galat validasi biasa. Nilai di bawah itu tidak dibatasi (batas yang bermakna tetap jumlah bank).
* *Alasan:* pagar teknis murni, tidak mengubah perilaku untuk nilai yang masuk akal. (Versi awal memakai 65535; diselaraskan dengan kolom agar tidak menolak nilai yang sebenarnya muat.)
* *Dampak:* nol bagi pemakaian normal.

---

## Bagian B: Post-Test bagi rata (2.4)

Rancangan lengkap dan contoh angkanya ada di `docs/paket-e/L11-JUMLAH-TOTAL-POST-TEST-BAGI-RATA.md`. Aturan inti (N total, soal belum dipetakan dihitung di dalam N, sisa ke bank terbesar lalu urutan modul, kuota manual diabaikan tanpa dihapus, dampak pada Post-Test yang sudah ada) adalah keputusan pemilik yang **sudah disetujui** (instruksi U3 sampai U6) dan tidak diusulkan ulang. Empat hal di bawah belum disebut instruksi.

### L11-U9: batas bank per UK dibagi dengan "pengisian air", bukan putaran naif

* **Belum diputuskan:** instruksi menulis "kuota UK tidak boleh melebihi jumlah soal aktif UK itu; kelebihannya dibagikan ulang dengan aturan yang sama ke UK lain yang masih punya soal, sampai R habis atau semua UK penuh". Tidak disebut apakah +1 dari sisa pembagian diberikan **sebelum** atau **sesudah** UK yang penuh dikeluarkan.
* **Pilihan bawaan (dikerjakan):** UK yang penuh dikeluarkan lebih dulu (berulang sampai tidak ada lagi), baru sisanya dibagi `floor` dan +1 ke bank terbesar lebih dulu (pengisian air). Hasilnya pembagian rata yang sesungguhnya dengan batas bank.
* **Alasan:** cara naif pada bank 2, 10, 10 dan N = 10 menghasilkan 2, 5, 3 (dua UK berbank sama besar beda 2 soal); pengisian air menghasilkan 2, 4, 4. Pada contoh instruksi dengan satu UK berbank 2 (12 UK, N = 40) hasilnya UK itu 2, lima UK lain 4, enam UK lain 3, total 40.
* **Dampak:** identik dengan cara naif bila tidak ada UK yang penuh di bank kecilnya (contoh instruksi 9 dan 11). Selebihnya hanya soal siapa yang mendapat +1.
* **Alternatif:** putaran naif (lebih sederhana, kurang adil).

### L11-U10: peringatan berupa kotak kuning tetap di blok Bank Soal, bukan toast

* **Belum diputuskan:** instruksi meminta "peringatan, bukan penolakan" (N sama dengan bank pada mode UK bila boleh mengulang) dan "peringatan kuning di blok Bank Soal" (N tidak lagi memenuhi batas karena bank berubah). Komponen toast L-10 hanya punya gaya sukses dan galat.
* **Pilihan bawaan (dikerjakan):** tiga kotak kuning di blok Bank Soal ("kurang dari minimum", "lebih besar dari jumlah soal di bank", "tidak ada variasi"), tampil selama keadaannya ada, termasuk langsung sesudah menyimpan. Semua kelas Tailwind sudah ada di bundel.
* **Alasan:** toast hilang dalam 6 detik dan tidak terlihat bila admin membuka halaman sebulan kemudian setelah soal diarsipkan; toast bertipe peringatan menuntut gaya baru (kelas Tailwind baru dan build ulang CSS).
* **Dampak:** hanya tampilan.
* **Alternatif:** tambah tipe `warning` pada komponen toast.

### L11-U11: `saveQuota()` tidak diblokir di server pada mode total

* **Belum diputuskan:** instruksi hanya meminta kotak kuota dan tombol Atur **dinonaktifkan** di tampilan. Panggilan Livewire yang dipalsukan ke `saveQuota` pada mode total tetap menyimpan kuota manual.
* **Pilihan bawaan (dikerjakan):** tidak diubah, karena `saveQuota()` di luar daftar yang boleh disentuh paket ini. Kuota itu tidak dipakai di mode total (hanya berlaku bila N dikosongkan), dan hanya pengguna yang berhak mengelola Post-Test itu (`hydrate()`) yang bisa memanggilnya.
* **Dampak:** nol bagi peserta. Yang mungkin hanya data kuota manual tersimpan di balik layar.
* **Alternatif:** tolak di server dengan pesan "diatur dari jumlah total".

### L11-U12: penulisan status hijau, sebaran, dan kalimat lama

* **Belum diputuskan:** (a) instruksi menulis angka status hijau tebal; (b) sebaran "{a} UK × {x} soal, {b} UK × {x+1} soal" mengandaikan dua nilai, padahal UK berbank kecil bisa menghasilkan lebih dari dua nilai; (c) kalimat penutup hijau lama (bila N kosong) memuat dua hal: "tidak dipakai" dan "soal yang belum dipetakan selalu ikut semua"; (d) teks konfirmasi tombol "Pindahkan ke UK" masih berkata jumlah manual "tidak dipakai lagi".
* **Pilihan bawaan (dikerjakan):** (a) angka polos, seperti status hijau lama; (b) sebaran ditulis sebanyak nilai yang ada, menaik menurut soal per UK; (c) hanya klausa "tidak dipakai" diganti; "soal yang belum dipetakan selalu ikut semua" tetap sebagai kalimat sendiri, lalu "Isi jumlah total di atas untuk membagi rata ke semua UK."; (d) konfirmasi diperbarui (awal kalimat tetap).
* **Dampak:** teks saja. Tulisan "tidak dipakai" tidak muncul lagi di mana pun di halaman.
