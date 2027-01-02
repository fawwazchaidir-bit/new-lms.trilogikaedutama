# Audit PR #85 — UI: inisial avatar utuh, judul berbahasa Indonesia, tanpa tawaran terjemahan peramban di beranda

Tanggal: 1 Jan 2027 · head `66c324f` (memuat `main` `9f65c42`)

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** | **8.368 lulus, 0 gagal** (1 dilewati karena butuh non-root) |
| CI GitHub PHP 8.2, bundel Vite | hijau |
| Build | identik (tidak ada kelas CSS baru) |
| `app/`, routes, DB, config | tidak tersentuh |
| Test lama diubah | 1 (`RapiRapiLangDokumenTest`: literal `<html lang="id">` menjadi `<html lang="id" translate="no">`; maksud test tetap) |

**Isi** (diperiksa auditor baris per baris):
- `substr` menjadi `mb_substr` (dan `mb_strtoupper`) di 15 tempat, supaya inisial nama beraksen atau non-Latin tidak rusak; untuk nama ASCII hasilnya sama persis;
- "Edit Profile" menjadi "Ubah Profil"; "Semua Course"/"Lihat Semua Course" menjadi "Kelas";
- `layouts/symposium` (beranda, Tentang Kami, katalog, Pusat Bantuan, promo) mendapat `translate="no"` dan `<meta name="google" content="notranslate">`.

**Dampak untuk pemilik:** pengunjung berperamban bahasa asing tidak lagi ditawari terjemahan otomatis di halaman-halaman tersebut. Hilangnya ikon terjemahan baru bisa dipastikan di Chrome asli setelah rilis.

**Putusan: layak merge.**

## Merge (2 Jan 2027)

Pemilik menyetujui; di-merge `d095312`. Kode `main` identik dengan head `66c324f` yang diuji.
