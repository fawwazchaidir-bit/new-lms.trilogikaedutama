# SOP — Kompres PDF Materi E-Learning Tanpa Membuat Buram

- **Untuk:** instruktur, admin konten, dan developer yang menyiapkan materi PDF di LMS Trilogika Edutama.
- **Status:** perintah Ghostscript/qpdf **teruji pada 3 berkas sintetis** (7 Des 2026, Ghostscript 10.02.1, qpdf 11.9.0, poppler-utils; lihat bagian 6). **Belum diuji pada materi nyata pemilik** dan belum dilihat di viewer baru (menunggu Paket C4); lakukan keduanya sebelum SOP dibagikan ke instruktur. Koreksi hasil uji: untuk **hasil scan** pakai resep 200 dpi di bagian 3, bukan 150 dpi.
- **Batas upload LMS:** 10 MB per PDF.

## 1. Tiga aturan emas

1. **Teks dan garis harus tetap vektor** (font tertanam). Jangan pernah menjadikan seluruh halaman sebagai gambar (cetak-ke-gambar, "flatten", "rasterize", atau mengubah ke JPG lalu digabung jadi PDF). Teks vektor tajam di zoom berapa pun dan ukurannya kecil.
2. **Yang boleh diturunkan hanya resolusi gambar/foto**, ke sekitar **150 dpi** (cukup untuk layar HP dan laptop, termasuk layar 2×). Jangan di bawah 120 dpi untuk gambar yang berisi tulisan kecil.
3. **Selalu bandingkan dengan file asli** di layar sebelum diunggah. Bila hasil tidak lebih kecil secara berarti atau terlihat lebih lembut, **pakai file asli** (atau pecah per bab).

> Catatan penting: buramnya materi di layar sebagian besar disebabkan oleh *viewer*, bukan kompresi. Perbaikan viewer ada di Paket C4. SOP ini menjaga agar kompresi **tidak menambah** buram.

## 2. Membuat PDF yang sudah kecil sejak awal

Nama menu bisa berbeda antar versi aplikasi; prinsipnya yang penting.

| Sumber | Yang dilakukan |
|---|---|
| PowerPoint | Atur resolusi gambar bawaan ke **150 ppi** (File → Options → Advanced → Image Size and Quality). Saat *Save as PDF* pilih kualitas **Standard**; hindari **Minimum size** untuk slide dengan tulisan kecil atau diagram. |
| Word | *Save as PDF* kualitas **Standard**; tanam font (embed fonts) tetap aktif; kompres gambar ke 150 ppi sebelum diekspor. |
| Canva / Google Slides | Pakai unduhan PDF kualitas standar (bukan "cetak/print"); jangan memakai opsi yang meratakan halaman menjadi gambar; cek hasil dengan bagian 4. |
| Gambar & foto | Ubah ukuran foto ke lebar ±1600–2000 piksel **sebelum** dimasukkan ke dokumen; jangan menempelkan foto kamera 12 MP apa adanya. |
| Hasil scan | Pindai hitam-putih 300 dpi untuk teks (bukan warna 600 dpi). Scan murni gambar tidak punya teks vektor; usahakan sumber digital aslinya. |

## 3. Mengompres PDF yang sudah ada

**Opsi A — Ghostscript (dijalankan di laptop, bukan di server):**

```bash
gs -sDEVICE=pdfwrite -dCompatibilityLevel=1.6 -dPDFSETTINGS=/ebook \
   -dDownsampleColorImages=true -dColorImageResolution=150 -dColorImageDownsampleThreshold=1.1 \
   -dDownsampleGrayImages=true  -dGrayImageResolution=150  -dGrayImageDownsampleThreshold=1.1 \
   -dDownsampleMonoImages=true  -dMonoImageResolution=300 \
   -dNOPAUSE -dBATCH -dQUIET -sOutputFile=materi-kompres.pdf materi-asli.pdf
```

- `-dPDFSETTINGS=/ebook` ≈ 150 dpi (cocok). **Jangan pakai `/screen`** (≈72 dpi, hasilnya buram di layar 2×).
- `ColorImageDownsampleThreshold=1.1` membuat gambar yang sudah ≤ ±165 dpi tidak diolah ulang (mengurangi kehilangan mutu).
- Di Windows nama perintahnya `gswin64c`.
- Untuk materi yang isinya **diagram/screenshot bergaris tegas**, JPEG bisa membuat tepi tidak bersih dan, pada beberapa gambar, justru memperbesar ukuran. Uji varian lossless dengan menambahkan `-dAutoFilterColorImages=false -dColorImageFilter=/FlateEncode` dan bandingkan ukuran serta tampilannya.

**Hasil scan (halaman yang seluruhnya gambar) — pakai 200 dpi, bukan 150.** Pada scan, tulisan itu sendiri adalah gambar, jadi menurunkannya ke 150 dpi membuat huruf tampak lebih lembut saat zoom 200 % (diukur dan dilihat langsung, lihat bagian 6). Resep yang lolos uji:

```bash
gs -sDEVICE=pdfwrite -dCompatibilityLevel=1.6 -dPDFSETTINGS=/ebook \
   -dDownsampleColorImages=true -dColorImageResolution=200 -dColorImageDownsampleThreshold=1.1 \
   -dNOPAUSE -dBATCH -dQUIET -sOutputFile=scan-kompres.pdf scan-asli.pdf
```

Catatan hasil uji untuk bagian ini:

- `/screen` memang merusak: gambar turun ke ±91×73 ppi. Jangan dipakai.
- Varian lossless (`-dAutoFilterColorImages=false -dColorImageFilter=/FlateEncode`) pada slide berisi **foto** menghasilkan berkas jauh lebih besar (22,5 MB dibanding 1,3 MB). Pakai hanya untuk diagram/screenshot bergaris tegas, dan selalu bandingkan ukurannya.
- `-dColorImageDownsampleThreshold=1.1` membuat gambar yang resolusi efektifnya sudah dekat target tidak diolah ulang. Pada slide uji, target 200 dpi nyaris tidak mengecilkan apa pun (15 MB → 12 MB) sedangkan target 150 dpi mengecilkannya ke 1,3 MB. Untuk slide dan dokumen digital tetap pakai 150 dpi.
- Hasil Ghostscript selalu dicek ulang dengan bagian 4; jangan mengunggah berkas yang belum dicek.

Setelah itu (opsional, mempercepat muat bertahap di viewer):

```bash
qpdf --linearize materi-kompres.pdf materi-final.pdf
```

**Opsi B — Adobe Acrobat:** *Save as Other → Reduced Size PDF* atau *Optimize PDF*. Atur: downsample gambar warna/abu-abu ke **150 ppi** (hanya untuk gambar di atas 225 ppi), kualitas JPEG **Medium–High**, **jangan** mencentang opsi yang membuang atau memampatkan font, dan jangan memakai opsi "flatten"/"rasterize".

**Opsi C — situs kompres PDF online: tidak direkomendasikan** untuk materi berbayar (materi diunggah ke pihak ketiga) dan sebagian situs meratakan halaman menjadi gambar tanpa memberi tahu.

## 4. Cek mutu sebelum diunggah (wajib, ±3 menit)

```bash
pdffonts materi-final.pdf        # semua baris harus 'emb yes' (font tertanam)
pdfimages -list materi-final.pdf # kolom x-ppi/y-ppi gambar badan ≈ 150; tidak ada yang < 100
pdftotext materi-final.pdf - | head   # harus keluar teks (kecuali dokumen scan)
```

Catatan membaca `pdffonts`: berkas dari Word/PowerPoint/Canva biasanya menanam semua font (`emb yes`). Font standar PDF (Helvetica, Times, Courier) yang berstatus `emb no` ditemukan pada berkas hasil skrip sederhana dan **tidak dibuang atau ditanam** oleh perintah Ghostscript di atas; viewer akan memakai font pengganti sehingga bentuk huruf bisa sedikit berbeda dari aslinya. Bila materi Anda menunjukkan `emb no`, ekspor ulang dari sumbernya dengan opsi *embed fonts*.

Lalu:

1. Bandingkan ukuran file asli vs hasil. Terima jika turun berarti (patokan: ≥ 40 %). Jika **tidak turun atau naik, pakai file asli**.
2. Buka hasil dan aslinya berdampingan di layar, zoom 100 % dan 200 %. Tulisan terkecil (catatan kaki) dan garis tipis tidak boleh terlihat lebih lembut dari aslinya.
3. Buka di LMS (akun uji) pada HP dan laptop, zoom 100 %.
4. Jika di atas 10 MB: **pecah per bab** (satu PDF = satu lesson). Ini juga membuat progres belajar siswa lebih akurat.

## 5. PDF contoh untuk uji developer

Skrip ini membuat PDF dengan teks 7–22 pt dan satu gambar raster 300 dpi, dipakai penyusun untuk membandingkan viewer lama vs baru. Jalankan di folder sementara (butuh `pip install reportlab pillow`):

```python
from reportlab.lib.pagesizes import A4
from reportlab.pdfgen import canvas
from PIL import Image, ImageDraw
im = Image.new("RGB", (2400, 1200), "white"); d = ImageDraw.Draw(im)
for i in range(0, 2400, 40): d.line([(i, 0), (2400 - i, 1200)], fill=(30, 60, 160), width=2)
d.rectangle([100, 100, 2300, 1100], outline=(200, 30, 30), width=4); im.save("fig300.png")
c = canvas.Canvas("sample.pdf", pagesize=A4); W, H = A4
c.setFont("Helvetica-Bold", 22); c.drawString(50, H - 70, "Modul 3 - Pelayanan Prima")
c.setFont("Helvetica", 10.5); y = H - 110
for i in range(22):
    c.drawString(50, y, f"{i+1}. Teks isi materi ukuran kecil: pelanggan, standar layanan, SOP, komunikasi efektif 0123456789."); y -= 15
c.setFont("Helvetica", 7); c.drawString(50, y - 5, "Catatan kaki 7pt: teks kecil harus tetap tajam saat dibaca di layar.")
c.drawImage("fig300.png", 50, 120, width=495, height=247); c.showPage(); c.save()
```

Hasil pengamatan penyusun pada contoh ini (Chromium headless, layar 2×): PDF dengan teks vektor + gambar diturunkan ke 150 dpi tampil setajam aslinya; PDF yang seluruh halamannya dijadikan gambar 100 dpi terlihat lebih lembut. **Ukuran file pada contoh sintetis ini tidak representatif**: gambar garis datar justru lebih kecil sebagai PNG daripada JPEG 150 dpi. Ukur selalu pada materi nyata.

## 6. Hasil uji developer (tugas C3)

**Cara uji.** Tiga berkas **sintetis** dibuat di sandbox (bukan materi nyata pemilik, tidak masuk repo): (a) 6 slide A4 landscape dengan foto 3200×1800 JPEG q92 sebagai latar plus judul 24 pt, teks 12 pt, dan catatan kaki 7 pt (reportlab); (b) dokumen teks 30 paragraf + tabel 40 baris, diekspor LibreOffice ke PDF (font tertanam seperti ekspor Word); (c) 4 halaman scan A4 300 dpi berwarna JPEG q90 tanpa teks vektor. Tiap berkas diproses dengan perintah bagian 3 lalu `qpdf --linearize`, dicek dengan bagian 4, dan halaman 1 dirender dengan `pdftoppm -r 384` (zoom 200 % di layar 2×); bagian tulisan kecil dipotong dan dibandingkan dengan aslinya secara visual dan dengan `compare -metric RMSE` (0 = identik; nilai 0,06 adalah derau JPEG saat sekadar dikodekan ulang pada resolusi yang sama).

| Berkas (jenis) | Ukuran asli | Ukuran hasil | Font tertanam? | x-ppi gambar badan | Teks lebih lembut di zoom 200 %? | Perintah yang dipakai / koreksi |
|---|---|---|---|---|---|---|
| (a) Slide penuh gambar | 14,3 MB | 1,24 MB (−91 %) | Helvetica standar `emb no` sebelum dan sesudah (artefak skrip reportlab; tidak berubah oleh Ghostscript) | 274 → 188 (y: 218 → 150) | **Tidak.** Catatan kaki 7 pt identik dengan aslinya (RMSE 0) | Perintah bagian 3 apa adanya. `/screen` ditolak (91×73 ppi); Flate pada foto memperbesar berkas jadi 22,5 MB |
| (b) Dokumen teks + tabel | 96 KB | 27 KB (−72 %) | **Ya** (semua `emb yes`, subset), teks `pdftotext` utuh | tanpa gambar | **Tidak** terlihat (RMSE 0,035, hanya beda anti-aliasing; judul 22 pt sama persis secara visual) | Perintah bagian 3 apa adanya. Berkas sekecil ini tak perlu dikompres; pakai asli |
| (c) Hasil scan | 9,3 MB | 150 dpi: 1,23 MB (−87 %) → **200 dpi: 1,90 MB (−79 %)** | tidak ada font (gambar murni), `pdftotext` kosong seperti yang diharapkan | 300 → 150 (perintah lama) / 200 (resep baru) | **Ya pada 150 dpi** (RMSE 0,106 dan terlihat lebih lembut). **Tidak pada 200 dpi** (RMSE 0,061 = derau kodekan ulang; visual setara aslinya) | **Dikoreksi:** scan memakai `-dColorImageResolution=200` (bagian 3). Abu-abu 300 dpi: 3,3 MB; 300 dpi warna: 7,4 MB |

`qpdf --linearize` menambah ±170 byte, dan `qpdf --check` serta `--check-linearization` tidak menemukan galat pada ketiga hasil.

**Yang belum dilakukan (wajib sebelum SOP dibagikan):**

1. Ulangi pada **3 PDF materi nyata** pemilik/instruktur (terutama hasil Canva dan PowerPoint, yang pola fontnya berbeda dari berkas sintetis di atas).
2. Buka hasil di **viewer baru** (setelah Paket C4) pada layar 2× dan perangkat nyata, zoom 100 % dan 200 %.
3. Setelah keduanya selesai, ubah status di bagian atas menjadi "teruji pada materi nyata" dan catat tanggalnya.
