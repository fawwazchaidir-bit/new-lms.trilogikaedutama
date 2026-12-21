# Audit PR #47 (E20 flyer, audit ulang) dan #49 (keamanan thumbnail admin)

Tanggal: 21 Des 2026 · Basis: `main` @ `b7f65b4` (#46 + #48 sudah masuk)

| PR | Head | CI lokal | Putusan |
|---|---|---|---|
| #47 E20 flyer | `b4aca1f` | 2.829 lulus | **Layak merge** (E20-1 selesai) |
| #49 Keamanan: kunci properti thumbnail admin | `96e5133` | 2.782 lulus | **Layak merge** |
| Gabungan main + #47 + #49 | — | **2.990 lulus, 0 gagal** | merge otomatis tanpa konflik, `public/build` sinkron dengan build ulang |

Tidak ada test dari `main` yang diubah atau dihapus di kedua PR (`--diff-filter=MD`).

## #47 — audit ulang

- **E20-1 SELESAI.**
  - Dokumen dan `routes/console.php` kini menegaskan: **jangan menyalakan `schedule:run`** demi fitur ini.
  - `program:flyers` dijalankan manual: sekali setelah deploy, dan bila thumbnail diganti di luar admin.
  - Saran audit juga dikerjakan: thumbnail yang disimpan lewat admin (CourseManager/CourseEdit) otomatis mendapat salinan WebP (`ProgramFlyerCopies::refresh`). Proses ini berjalan **sesudah** data tersimpan, membaca baris database (bukan properti klien), tidak pernah melempar galat, memakai batas memori yang sama, dan hanya menghapus berkas di bawah `program/{id}/flyer/`.
- **E20-2 SELESAI:** formulir basi tidak lagi menimpa teks alt (`flyerAltBase` terkunci).
- **E20-3 SELESAI:** perintah dan admin mengunci baris lalu membaca ulang, dan hanya mengubah `flyer_thumb`. Hasil basi dibuang.
- **Sisa MINOR:**
  - `ProgramFlyerCopies` memeriksa flyer unggahan tanpa cek prefiks (hanya berpengaruh pada data rusak);
  - konversi yang gagal dicoba lagi di setiap simpan;
  - salinan WebP tertinggal saat kursus dihapus.

## #49 — keamanan berkas di admin

**Masalah yang ditutup:** sebelumnya admin/instruktur bisa mengubah properti Livewire (`existingThumbnail`, `courseId`, dst.) dari browser, sehingga server menghapus berkas lain di disk publik atau menimpa thumbnail kursus orang lain. Selain itu, `removeArticleImage` menghapus berkas gambar artikel apa pun di `article-images/` hanya berdasarkan URL kiriman klien, termasuk gambar milik instruktur lain dan Help Center.

Yang terbukti benar:
- **Jalur berkas lama selalu dari baris database** (`courseUnderEdit` / `bundleUnderEdit` / `promoUnderEdit` dengan `findOrFail` + id bilangan bulat). Properti id dan jalur lama `#[Locked]`, dan tidak ada view yang mengikatnya.
- **Urutan simpan:** unggahan baru disimpan, baris diperbarui, baru berkas lama dihapus (`PublicDiskCleanup::deleteReplaced`). Simpan yang gagal membuang unggahan baru, dan galat hapus hanya dicatat di log.
- **Otorisasi diulang di setiap permintaan:** `hydrate` di CourseManager/CourseEdit, `RequiresAdmin` di Bundle/Promo. Instruktur tidak bisa mengganti `instructor_id`.
- **`removeArticleImage`** tidak lagi menghapus berkas fisik.
- **Baris lama** dengan thumbnail berupa URL tidak membuat simpan gagal.

**Interaksi dengan #47 aman:**
- `ProgramFlyerCopies::refresh` di gabungan berjalan sesudah `update()`/`create()` dan membaca baris baru.
- Di CourseManager urutannya: simpan → salinan flyer → hapus thumbnail lama.
- Salinan flyer mencatat sidik thumbnail, bukan jalur lama, jadi penghapusan berkas lama tidak meninggalkan rujukan basi.

MINOR #49 (boleh menyusul):
- `PublicDiskCleanup` tidak membatasi ke folder yang diharapkan (`thumbnails/`, `bundle_thumbnails/`, `promos/`). Belum bisa dieksploitasi karena kolom hanya ditulis server lewat `->store()`, tetapi sebaiknya ditambahkan sebagai pertahanan berlapis.
- Belum ada cek apakah baris lain masih memakai berkas yang sama sebelum dihapus. Saat ini tidak ada kode yang menyalin thumbnail antar baris.
- Metode `delete()` di CourseManager/BundleManager/PromoCodeManager belum lewat helper, dan menghapus berkas sebelum baris. Jalurnya tetap dari database, jadi bukan celah.
- Gambar artikel yang dihapus dari editor kini tertinggal di disk. Kecil, perlu tiket pembersihan.

## Urutan merge yang disarankan

#47 lalu #49 (atau sebaliknya). Keduanya bersih terhadap `main` dan terhadap satu sama lain. Setelah merge, `main` siap dijadikan paket rilis sebelum 31 Des, berisi #46 + #47 + #48 + #49.

## Merge (21 Des 2026)

#47 (`6e294e0`) dan #49 (`d9f0810`) di-merge. Tree `main` sama dengan gabungan yang diuji (2.990 lulus).
