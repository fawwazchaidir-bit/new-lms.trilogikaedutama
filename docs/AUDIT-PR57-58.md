# Audit PR #57 (revisi kontrak LMS→FMS v1.1) dan #58 (L-7c)

Tanggal: 23 Des 2026 · Basis: `main` @ `c6300d5`. Keduanya sudah memuat `main` terbaru.

| PR | Uji | Putusan |
|---|---|---|
| #58 L-7c: URL FMS salah menahan target (U-38) | CI lokal **MySQL 8: 4.200 lulus, 0 gagal**. GitHub PHP 8.2/8.3 hijau | **Layak merge** |
| #57 Kontrak v1.1 (dokumen, berstatus USULAN) | GitHub hijau (dokumen saja) | **Butuh persetujuan pemilik.** Isinya mengubah keputusan pemilik K-U3 |

## #58 — L-7c

Sesuai `docs/INSTRUKSI-DEV-L7C-TAHAN-TARGET-URL-SALAH.md`:
- **Predikat baru** `isTargetConfigProblem()` hanya untuk status FAILED 404, 405, dan 300–399. `isAuthProblem()` dan klasifikasi `FmsClient` tidak berubah. 400/410/413 tetap `gagal` biasa; 408/409/429/5xx tetap retry; 422 tetap ditolak.
- **Penahanan:**
  - satu baris penanda `gagal`, sisanya `menunggu` (diuji dengan 60 dan 108 baris);
  - berlaku per target;
  - lepas otomatis saat URL atau kredensial berubah (sidik HMAC), dengan Idempotency-Key yang sama.
- **Tanpa kebocoran:** untuk sebab URL, reason dari FMS tidak disimpan dan tidak dicatat. Catatan, halaman, keluaran perintah, dan email hanya berisi teks tetap buatan LMS + status HTTP + nama target. Semua keluaran di-escape.
- **Jejak pelepasan otomatis** (`lepas_otomatis`, aktor "Sistem", `user_id` null): ditulis sekali per pelepasan nyata, tidak per menit, tanpa data pribadi. Catatan penolakan sebelumnya dipertahankan.
- **Email ringkasan** menyebut target yang ditahan dan sebabnya, sekali per penanda baru, tanpa kunci `.env` baru.
- **Test lama yang diubah (2) sah:**
  - `FmsAuthHoldTest`: 404 dihapus dari daftar "tidak menahan", karena itulah yang dibalik oleh U-38. Penggantinya lebih ketat di `FmsUrlHoldTest`.
  - `FmsHoldFollowUpTest`: dari "0 baris jejak" menjadi "0 tindakan admin + tepat 1 baris `lepas_otomatis`", sehingga lebih ketat.
- Tanpa migrasi. Kode uang D3 tidak tersentuh. `FMS_SYNC_ENABLED` tetap mati.

MINOR:
- Peringatan sebelum "Tutup" dari `gagal` muncul untuk **setiap** baris dengan `attempts > 1`, bukan hanya yang percobaan sebelumnya timeout/5xx. Sisi aman: bisa muncul peringatan palsu untuk baris yang ditolak 404 dua kali. Boleh dipersempit nanti.
- Batas waktu job CI GitHub dinaikkan dari 10 ke 20 menit (U-59). Wajar karena suite sudah lebih dari 4.000 test.

## #57 — revisi kontrak v1.1 (USULAN)

Kontrak final sudah dikunci 22 Des. Revisi ini menyelaraskannya dengan keputusan FMS **#125, #132, #133, #136**, dan menyatakan bahwa **"kode pengirim LMS tidak berubah"**. Pernyataan itu benar: diff hanya pada dokumen, dan perilaku outbox sekarang sudah menahan baris di atas Rp 5 juta dan pelunasan manual di `perlu_ditinjau`.

Perubahan yang perlu disetujui pemilik:

1. **Go-live pengiriman ke FMS produksi digeser** ke *setelah tutup buku akrual Januari 2027 selesai* (perkiraan awal Maret). Sebelumnya rencananya awal Feb, dengan tutup buku Januari ≥ 20 Feb (keputusan pemilik **K-U3**). K-U3, tanggal 1 Feb, dan aturan mundur ke 1 Mar **dicabut**.
2. **Transaksi LMS bertanggal Januari dicatat Finance secara manual di FMS**, bukan dikirim atau di-backfill. Februari dan seterusnya tetap otomatis.
   - **Dampak:** beban kerja manual finance sebanding jumlah penjualan e-learning Januari.
   - Baris outbox Januari di LMS perlu ditutup ("Tutup tanpa kwitansi") setelah dicatat manual. Bila jumlahnya besar, perlu alat tutup massal (L7-3, sudah disebut di §8 butir 12).
3. Pesanan di atas Rp 5 juta dan pelunasan manual **ditolak FMS** (`422`) bila dilepas ke antrean. LMS memang sudah menahannya, jadi praktis keduanya dicatat manual oleh finance.
4. Pelanggan di FMS = **pembeli per email**. Nama perusahaan dan NPWP hanya menjadi catatan invoice.
5. Semua penolakan 422 masuk kotak Pengecualian FMS. Nama kode `reason` final ditambahkan.
6. **Klausul tata kelola baru:** "bila teks kontrak bertentangan dengan keputusan FMS, keputusan FMS yang berlaku" (#133). Ini mengubah sifat kontrak dua sisi. Pemilik perlu menyetujui secara sadar.

**Saran auditor:**
- butir 1, 3, 4, 5: setujui (teknis, dan kode LMS sudah sesuai);
- butir 2: setujui **dengan syarat** finance mengukur volume Januari di minggu pertama dan alat tutup massal L7-3 disiapkan bila volumenya besar;
- butir 6: setujui terbatas, yaitu keputusan FMS berlaku untuk hal-hal di sisi FMS (akuntansi, penomoran, penerimaan). Perubahan yang menyentuh perilaku LMS tetap harus dicatat di §10 dan diaudit.

Setelah disetujui, kontrak v1.1 harus disalin identik ke repo FMS, sama seperti v1.

## Keputusan pemilik dan merge (23 Des 2026)

- **Pemilik MENYETUJUI kontrak v1.1** dengan dua syarat dari saran auditor:
  1. **Transaksi Januari:** finance mengukur volume penjualan LMS bertanggal Januari pada minggu pertama Januari. Bila besar, alat tutup massal outbox (L7-3) dibuat sebelum go-live.
  2. **Klausul #133:** keputusan FMS berlaku untuk urusan sisi FMS (akuntansi, penomoran, penerimaan). Perubahan yang menyentuh perilaku LMS tetap dicatat di §10 kontrak dan diaudit.
- Di-merge: #58 (`06d39d9`) dan #57 (`9910be5`). Kode di `main` sama dengan head #58 yang diuji (MySQL 8: 4.200 lulus). Selisihnya hanya berkas kontrak.
- **Tindak lanjut penyusun kontrak:**
  - ubah status kepala berkas dari "USULAN" menjadi "DISETUJUI pemilik 23 Des 2026";
  - tambahkan kedua syarat di atas ke baris §10 "Revisi v1.1" dan §8 butir 12;
  - salin berkas final itu identik ke `docs/` repo FMS.
  - SHA-256 berkas di `main` saat ini diawali `d6f3fb895b019646`; akan berubah setelah tindak lanjut ini.

- **#59** (`6a2cfe8`): status kontrak v1.1 menjadi DISETUJUI dengan dua syarat. SHA-256 kontrak di `main` sekarang diawali `f08e5e988befeaae`; salinan di repo FMS harus sama.
