# Audit PR #71 — L-16a: kerangka kelas dan tes nyaman di HP (Android dan iOS)

Tanggal: 26 Des 2026 · Head: `c2ffee5` · Sudah memuat `main` @ `df51886` · Spesifikasi: `docs/INSTRUKSI-DEV-L16-MOBILE-ANDROID-IOS.md` §3

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **6.653 lulus, 0 gagal** |
| CI GitHub PHP 8.2/8.3, bundel Vite | hijau |
| Perubahan | hanya view kelas/tes, `resources/css/app.css`, dan build. **Tanpa** `app/`, rute, konfigurasi, atau migrasi |
| Test lama diubah | tidak ada (semua test baru) |
| CSS | build ulang identik dengan yang di-commit |
| Pratinjau visual untuk pemilik | https://claude.ai/artifact/MvYJj8LKr4m6S9bEmw6jrj (27 tangkapan sebelum/sesudah) |

**Putusan: layak merge.** **Wajib uji di HP nyata (iPhone Safari + Android Chrome) sebelum rilis** (spesifikasi §9.3).

## Yang terbukti
- **Desktop (≥ 1024 px) tidak berubah:** setiap kelas dasar yang dihapus kembali sebagai kelas `lg:`. Tangkapan 1440 px sebelum dan sesudah identik.
- **HP:**
  - dokumen bergulir biasa (kunci tinggi hanya di `lg`), tanpa `overflow` pada leluhur elemen sticky;
  - safe-area untuk iPhone berponi;
  - `viewport-fit=cover` hanya di layout kelas;
  - tidak ada `user-scalable=no`/`maximum-scale`.
- **Bar navigasi pelajaran:** elemen yang sama disusun ulang dengan CSS. Tetap ada tepat satu tombol `toggleComplete` dan satu `lessonVideo`. Bar tidak tampil di halaman tes.
- **Menu Materi:**
  - bergulir otomatis ke pelajaran aktif;
  - mengunci gulir latar dan memindahkan fokus ke panel;
  - bisa ditutup lewat latar, X (44 px, ber-label), atau Escape;
  - seluruh isi tetap ada.
- **Layar miring:** header tidak sticky dan video 16:9. Pemutar YouTube tetap `wire:ignore`, tanpa `x-if`/teleport, sehingga tidak dimuat ulang saat HP diputar.
- **Tes dan kuis:**
  - bulatan pilihan tidak gepeng; pilihan selebar layar dan setinggi ≥ 48 px dengan huruf 16 px;
  - pilihan langsung tampak terpilih saat disentuh (hanya tampilan; `selectOption` tidak berubah);
  - bar waktu memuat sisa waktu dan jumlah terjawab; timer kuis pindah ke bar;
  - setelah "Mulai", halaman bergulir ke soal 1 (tidak saat dimuat ulang di tengah tes);
  - perbaikan "0 pertanyaan" dan hasil satu kolom di layar sempit.
- **Logika penilaian, timer server (`wire:poll`), simpan otomatis, jawaban tertunda saat luring, dan penguncian percobaan tidak berubah.**
- Teks `Mark Complete`/`Watch to Complete` tetap dalam bahasa Inggris (dijaga test).

## MINOR
1. **Jumlah terjawab tertinggal sesaat.** Pilihan langsung tampak terpilih, tetapi angka "n/N terjawab" dan teks konfirmasi kirim baru berubah setelah server menjawab. Di jaringan lambat, dialog bisa sesaat menyebut "1 soal belum dijawab" padahal sudah terjawab. Tidak merusak apa pun.
2. **Teks dialog kirim saat waktu habis** (sebelum server mengirim otomatis) masih "Selama waktu masih ada…", dan peringatan lama "hanya bisa dikerjakan 1 kali" hilang. Rapikan di PR berikutnya.
3. **Aturan layar miring tanpa cadangan `vh`** untuk browser lama tanpa dukungan `dvh` (iOS < 15.4, Chrome < 108): video bisa lebih tinggi dari layar saat HP miring. Tambahkan baris `vh` sebelum `dvh`. **Masuk ke L-16c**, yang memang menangani tinggi layar.
4. `aria-pressed` pada pilihan mengikuti server, jadi pembaca layar sesaat membaca nilai lama.

## Untuk diputuskan pemilik (`docs/paket-e/L16A-KERANGKA-KELAS-DAN-TES-HP.md` §5, §9, §11)

| ID | Isi | Saran auditor |
|---|---|---|
| **S2** | Instruksi menyebut "kirim dengan soal kosong tetap diizinkan", tetapi **server sekarang menolak kirim selama waktu masih ada dan ada soal kosong** (aturan produksi saat ini). Developer mempertahankan aturan server dan hanya menyesuaikan teks dialog | **Pertahankan aturan server** (semua soal wajib dijawab selama waktu masih ada; saat waktu habis, terkirim otomatis). Ini tidak mengubah penilaian |
| S6 | Saat HP miring, bar navigasi dan bar kirim tidak menempel (menyimpang dari instruksi, agar ruang layar yang pendek tidak habis) | Setujui sementara; nilai ulang saat uji HP nyata |
| S15 | Hasil menjadi satu kolom di bawah 480 px (instruksi: 400 px) | Setujui |
| S1 | Timer kuis di desktop tetap mengambang seperti sebelumnya | Setujui (desktop tidak berubah) |
| S4 | Tombol Sebelumnya/Berikutnya hanya berupa ikon di bawah 640 px | Setujui |
| S8 | Materi teks yang lebar bisa digulir ke samping | Setujui (dirapikan lagi di L-16b) |
| S13 | Judul pelajaran lengkap diulang di atas bar di HP | Setujui |
| S9 | Tes tanpa batas waktu tidak punya simpan otomatis sebelum kirim (perilaku lama, tidak diubah) | Catat untuk nanti |

## Wajib sebelum rilis
- **Uji perangkat nyata** (spesifikasi §9.3): satu iPhone (Safari, iOS ≥ 16.4) dan satu Android kelas menengah (Chrome). Alurnya: masuk → video (termasuk diputar miring dan layar penuh) → menu materi → Pre-Test dan Post-Test berbatas waktu, dengan layar dikunci 1 menit di tengah tes → kirim.
- Bila developer tidak punya perangkatnya, pemilik atau tim yang menguji sebelum rilis gabungan.
- **Rilis:** timpa berkas build tanpa menghapus aset lama, dan rilis di luar jam ramai.

## Keputusan pemilik dan merge (26 Des 2026)

- Pemilik **menyetujui** S2 (aturan server dipertahankan: semua soal wajib dijawab selama waktu masih ada; saat waktu habis, terkirim otomatis), S6 (sementara, dinilai ulang saat uji HP nyata), S15, S1, S4, S8, dan S13. S9 dicatat untuk nanti.
- MINOR 3 (cadangan `vh` untuk browser tanpa `dvh`) dimasukkan ke L-16c. MINOR 1, 2, dan 4 dikumpulkan untuk PR rapi-rapi.
- #71 di-merge (`f24b4c5`). Tree `main` identik dengan head yang diuji (MySQL 8: 6.653 lulus).
- **Uji HP nyata tetap wajib sebelum rilis gabungan.**
