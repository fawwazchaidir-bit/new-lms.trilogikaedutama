# Audit PR #70 — L-15: admin tahu video mana yang tayang sebagai pratinjau; sampul dikecilkan otomatis

Tanggal: 26 Des 2026 · Head: `c5a711c` · Sudah memuat `main` @ `9cdaef5`

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **6.561 lulus, 0 gagal** |
| CI GitHub PHP 8.2/8.3, bundel Vite | hijau |
| Migrasi | tidak ada |
| Test lama diubah | 8 test di `ProgramFlyerReserveTest` dan `ProgramPreviewPlayerTest`, sesuai butir instruksi §2.5 (judul pindah ke label, tanpa +58). Dicatat satu per satu di dokumen PR §5; asersi setara atau lebih ketat. |
| CSS | build ulang identik dengan yang di-commit |
| Pratinjau visual untuk pemilik | https://claude.ai/artifact/R3AysRFcuv5Grn57F6gmRV (24 tangkapan bukti developer) |

**Putusan: layak merge.**

## Yang terbukti
- **Satu sumber kebenaran:** aturan lama `resolvePreview` dipindah apa adanya ke `ProgramPreviewSource::pilih`, dan dipakai halaman publik maupun admin. Aturan pemilihan tidak berubah: Video perkenalan yang sah lebih dulu, lalu pelajaran Pratinjau video YouTube paling awal; unggahan video, PDF, dan kuis dilewati.
  - Kurikulum: 0 kueri tambahan. Isi program: 2 kueri.
- **Admin:**
  - kotak keterangan dan lencana "Tayang di halaman program" di Kurikulum;
  - peringatan di modal (Video perkenalan terisi; pratinjau lebih awal; bukan video YouTube);
  - status "Sedang tayang" di isi program;
  - tautan "Ubah Video perkenalan" khusus admin (`@can`); instruktur pemilik melihat kotak tanpa tautan.
- **Sampul:**
  - salinan WebP 1280 dan 640 px dibuat saat simpan, dan berkas asli disimpan;
  - salinan hanya disajikan bila tanda tangannya masih cocok dengan berkas sekarang (bila tidak, berkas asli);
  - salinan lama dihapus setelah commit;
  - nama berkas diturunkan dan aman dari path traversal; kegagalan jatuh ke berkas asli;
  - batas piksel dan memori GD dipakai ulang.
  - Perintah `program:posters` memakai `--dry-run`, idempoten, dan tidak dijadwalkan.
- **`FlyerOptimizer`:** `make()` kini memanggil `makeScaled(800)`, sehingga perilaku flyer identik.
- **Pemutar:** judul tidak lagi ditimpakan di atas sampul; label "Putar: {judul}" dipotong rapi; `aria-label` memuat judul; `flyerReserve` tanpa +58.
- **Kewenangan L-13 dihormati;** tidak ada metode Livewire publik baru. Kode uang D3, `routes/console.php`, dan migrasi tidak tersentuh.

## MINOR (tidak menghalangi)
1. **Urutan pelajaran/modul yang nilai `order`-nya sama** tidak diberi pemecah seri (`orderBy('id')`). Di MySQL, kueri admin dan publik bisa memilih pelajaran berbeda bila dua pelajaran Pratinjau punya `order` sama. Ini sudah ada sebelumnya. Perbaiki di PR berikutnya: tambah `->orderBy('id')` di relasi.
2. Salinan sampul bisa tertinggal sebagai berkas yatim bila simpan gagal di tengah, atau bila dua admin menyimpan bersamaan. Dampaknya kecil.
3. Admin yang memalsukan payload bisa merusak sampulnya sendiri (jatuh ke thumbnail YouTube). Hanya admin, dan pemeriksaannya sudah ada sebelumnya.
4. **Kosmetik:** di kotak Kurikulum, judul tertulis dua kali, misalnya "Video perkenalan (dari Video perkenalan)" (S22).

## Untuk dikonfirmasi pemilik (`docs/paket-e/L15-SUMBER-VIDEO-PRATINJAU-JELAS.md` §4, §8)

| ID | Isi | Saran auditor |
|---|---|---|
| S20 | Salinan sampul kedua 640 px untuk kartu HP (di luar instruksi; bisa dibatalkan sebagai satu commit) | Setujui (HP lebih ringan) |
| S21 | Catatan di modal hanya muncul saat tombol Pratinjau menyala | Setujui |
| S22 | Judul tertulis dua kali di kotak Kurikulum | Rapikan di PR berikutnya (kosmetik) |
| S23 | Kursus draf: tautan "Lihat halaman program" diganti catatan | Setujui |
| S24/S25 | Tautan perkenalan tidak sah disebut; status isi program memakai data tersimpan + penanda "belum disimpan" | Setujui |
| S26 | Perintah terpisah `program:posters` (bukan memperluas `program:flyers`) | Setujui; masuk checklist rilis (jalankan sekali) |
| S28 | Perintah memproses kursus semua status | Setujui |
| S40 | Non-admin melihat "Video perkenalan hanya dapat diubah oleh admin." | Setujui |
| Risiko | Ruang di bawah tombol Beli pada layar pendek tinggal 7–29 px; salinan 1280 untuk gambar "ramai" bisa ±108 KB (sedikit di atas 100 KB); target LCP dirumuskan ulang menjadi "setara halaman tanpa video" | Terima |
| Tidak diambil | S36 (perintah keluar 0 walau ada kursus gagal), S38 (byte NUL di path sampul → 500, sudah ada sebelumnya), S35 (kalimat "+58" usang di dokumen E20) | Kumpulkan untuk PR rapi-rapi berikutnya |

**Langkah rilis tambahan:** setelah deploy, jalankan `php artisan program:posters --dry-run`, lalu `php artisan program:posters`, untuk membuat salinan sampul yang sudah ada.

## Keputusan pemilik dan merge (26 Des 2026)

- Pemilik **menyetujui** S20, S21, S23, S24/S25, S26, S28, S40, dan risiko yang tercantum, sesuai saran auditor.
- S22 (judul ganda), pemecah seri urutan (`orderBy('id')`), S35, S36, dan S38 dikumpulkan untuk PR rapi-rapi berikutnya.
- #70 di-merge (`df51886`). Tree `main` identik dengan head yang diuji (MySQL 8: 6.561 lulus).
- Checklist rilis gabungan: jalankan `program:posters --dry-run` lalu `program:posters` setelah deploy.
