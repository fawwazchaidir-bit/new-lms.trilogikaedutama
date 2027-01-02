# Syarat program BNSP tampil sebagai poin-poin

Permintaan pemilik, 2 Januari 2027: syarat program BNSP di kartu **"Program terpisah · web utama"** (blok "E-Learning atau Sertifikasi BNSP?" di halaman kursus) tampil sebagai satu paragraf panjang dan sulit dibaca. Kini tampil sebagai poin-poin.

## Yang berubah

- **Tampilan** (`resources/views/components/program/compare.blade.php`): label **Syarat:** (tebal), lalu daftar bertitik. Bila syaratnya hanya satu, tetap satu baris "Syarat: ...". Kartu e-learning di sebelah kiri tidak berubah.
- **Pemecahan teks** (`ProgramClaims::requirementItems`): hanya penyajian; isi `courses.certification_requirements` di database **tidak diubah**, jadi syarat yang sudah diisi langsung tampil sebagai poin tanpa menyunting ulang. Urutan aturan:
  1. **Satu syarat per baris** (bentuk yang dianjurkan): tiap baris satu poin persis seperti ditulis; penanda awal baris (`-`, `*`, `•`, `1.`, `2)`) dibuang.
  2. Bila hanya satu baris: dipecah pada pemisah ` · ` atau `•` (bentuk contoh lama di form admin), lalu pada **batas kalimat** (titik, tanda tanya, atau seru, spasi, lalu huruf besar, angka, kurung buka, atau tanda kutip).
  3. **Singkatan yang lazim diikuti huruf besar atau angka dalam kalimat yang sama tidak memecah**: `min.`, `maks.`, `No.`, `Rp.`, `Dr.`, `Drs.`, `Ir.`, `Prof.`, `Jl.`, `hlm.`, `tgl.`, `s.d.`, dan `mis.` digabung kembali. Singkatan yang **sering mengakhiri kalimat** (`dll.`, `dsb.`, `th.`, `SD.`, gelar seperti `S.E.` atau `M.M.`, inisial satu huruf) sengaja **tidak** dilindungi, jadi kalimat sesudahnya tetap menjadi poin sendiri. Nomor urut sebaris ("1. ... 2. ... 3. ...") menjadi poin berurutan tanpa nomornya.
  4. Penanda daftar di awal poin dan awalan "Syarat:" dibuang (labelnya sudah ada di kartu). Poin tanpa huruf atau angka dibuang. Teks yang bukan UTF-8 sah tidak dipecah (satu poin, byte rusak diganti saat dicetak).
  - Dalam semua kasus **tidak ada kata yang hilang atau berubah** (diuji: gabungan poin sama dengan teks asli). Bila pemecahan otomatis kurang pas untuk satu kursus, tulis ulang syaratnya satu per baris di form admin.
- **Form admin** (Edit Kursus, bagian program BNSP): isian "Syarat program BNSP (singkat)" kini kotak teks beberapa baris dengan petunjuk "Tulis satu syarat per baris". Batas 500 karakter dan validasi tidak berubah.
- **CSS:** memakai kelas yang sudah ada di bundel (`list-disc`, `pl-5`, `space-y-1`, `mt-1`, `font-bold`); `public/build` **tidak berubah**, tidak perlu `npm run build`.

## Contoh (teks dari pemilik, tanpa diubah satu kata pun)

Teks satu paragraf "Warga Negara Indonesia (WNI). Berusia minimal 21 tahun. Pendidikan minimal Diploma III (D3) semua jurusan Atau lulusan SMA/sederajat dengan pengalaman kerja minimal 3 tahun. Memiliki pengalaman mengajar, melatih, membimbing, atau menjadi fasilitator minimal 2 tahun. Pengalaman dapat berasal dari berbagai bidang, seperti guru, dosen, trainer, mentor, instruktur, coach, atau fasilitator." tampil sebagai lima poin (satu per kalimat).

Untuk kontrol penuh (mis. memecah "... semua jurusan" dan "Atau lulusan SMA/sederajat ..." menjadi dua poin), tulis ulang di form admin satu syarat per baris:

```
Warga Negara Indonesia (WNI)
Berusia minimal 21 tahun
Pendidikan minimal Diploma III (D3) semua jurusan
Atau lulusan SMA/sederajat dengan pengalaman kerja minimal 3 tahun
Memiliki pengalaman mengajar, melatih, membimbing, atau menjadi fasilitator minimal 2 tahun
Pengalaman dapat berasal dari berbagai bidang, seperti guru, dosen, trainer, mentor, instruktur, coach, atau fasilitator
```

## Pengujian

- `tests/Unit/ProgramClaimsRequirementItemsTest.php`: teks pemilik menjadi lima poin dan gabungan poin sama dengan teks asli kata demi kata; pemisah baris, titik tengah, dan bullet; singkatan; awalan "Syarat:"; kasus kosong; tidak pernah ada poin kosong.
- `tests/Feature/ProgramSyaratBnspPoinTest.php`: kartu di halaman kursus (label, daftar lima poin, markup), satu syarat tetap satu baris, syarat per baris dipatuhi, tanpa syarat tidak ada label, **escape HTML** di dalam daftar, isi database tidak berubah, kelas Tailwind ada di CSS yang di-commit, field admin berupa kotak teks dan baris baru tersimpan.
- `tests/Feature/ProgramCompareBlockTest.php`: satu asersi lama ("Syarat: WNI min. 21 th") disesuaikan karena contoh berpemisah ` · ` kini dipecah.
- Tangkapan layar Chromium (1280, 390, 320 px): tanpa luapan horizontal, penanda daftar tampil.
