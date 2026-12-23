# Audit PR #54 (CI hijau MySQL 8) dan #55 (L-7b tindak lanjut audit FMS)

Tanggal: 22 Des 2026 · `main` @ `7a47e80`. Kedua PR dibuat dari `main` lama (#54 dari `d9f0810`, #55 dari `0128fb4`), jadi keduanya **diuji sesudah digabung dengan `main` terbaru**, dengan MySQL 8.0 seperti produksi.

| Gabungan | CI lokal MySQL 8.0.46 | CI GitHub |
|---|---|---|
| `main` + #54 | **3.734 lulus, 0 gagal** | #54: PHP 8.2 dan 8.3 **hijau** |
| `main` + #55 | 3.930 lulus, 10 gagal. Kesepuluhnya kegagalan JSON bawaan yang diperbaiki #54 | #55: 14 gagal, identik dengan bawaan `main` (8.3 dibatalkan fail-fast) |
| `main` + #54 + #55 | **3.940 lulus, 0 gagal** | — |

**Putusan: keduanya layak merge, urutannya #54 lalu #55.** Karena keduanya dibuat dari `main` lama, auditor menguji gabungannya. Tidak ada konflik.

## #54 — test hijau di MySQL 8

- Pembanding JSON baru (`ComparesJsonColumns::assertSameJsonColumn`) hanya mengabaikan **urutan kunci objek**. Nilai, tipe, jumlah kunci, dan urutan elemen daftar tetap dibandingkan ketat dengan `assertSame`. Tidak ada assertion yang dilemahkan.
- Empat test perpanjangan memalsukan Snap lewat helper yang sudah ada (`ConfiguresMidtransForTests::fakeSnap`). Pembuatan transaksi, aturan jendela perpanjangan, dan redirect tetap memakai kode asli.
- Hanya `tests/` yang berubah.
- MINOR: `Http::preventStrayRequests()` di `TestCase` (butir 2 instruksi) belum dipasang, sehingga test baru yang lupa memalsukan jaringan masih bisa lolos di satu lingkungan dan gagal di lingkungan lain. Boleh menyusul.

## #55 — L-7b

- **L7-1 SELESAI:**
  - 401 `AUTH_FAILED`/403 kini hanya menjadikan **satu** baris penanda `gagal`, lalu **target ditahan**. Baris lain tetap `menunggu` dan tidak diambil.
  - Penahanan lepas otomatis saat kredensial/URL target berubah (sidik konfigurasi: HMAC-SHA256 dengan APP_KEY, 16 hex, tidak bisa dibalik, tidak tampil, tidak dicatat), atau lewat "Coba lagi"/"Tutup".
  - Penahanan berlaku per target. Probe opsional mati bawaan dan hanya mengirim ulang baris penanda dengan kunci idempotensi yang sama.
  - Migrasi aditif (satu kolom nullable).
- **L7-2 SELESAI:** `company.name` ikut dikosongkan (empat bidang), sesuai keputusan pemilik dan kontrak §5.
- **MINOR SELESAI:**
  - umur retensi < 60 hari ditolak tanpa `--force` (konfigurasi di luar 60–3650 jatuh ke 90 dengan peringatan);
  - "Tutup" dari status `gagal` (admin saja, catatan wajib, jejak tindakan);
  - `flock -n` di baris cron prune/notify yang baru.
- **Test lama yang diubah (7 berkas) semuanya sah:**
  - harapan baru karena `company.name` dikosongkan dan transisi `gagal` → `ditutup` (keduanya sudah direncanakan di kontrak);
  - batas 60 hari (nilai uji 30 → 75, rentang 1–59 diuji di berkas baru);
  - test "401/403 menjadikan baris `gagal`" tetap utuh;
  - tidak ada assertion yang dilemahkan.
- Kode uang D3 tidak tersentuh. `FMS_SYNC_ENABLED` bawaan mati. Tidak bergantung pada `schedule:run`. Tidak ada data pribadi atau rahasia di log maupun keluaran.

MINOR #55 (boleh menyusul, sebelum saklar FMS dinyalakan):
- **"Tutup" dari `gagal` belum memperingatkan** bila baris pernah dicoba lebih dari sekali dengan percobaan sebelumnya timeout/5xx. FMS mungkin sudah membuat kwitansi. Tambahkan peringatan "cek Admin FMS dulu" bila `attempts > 1`.
- **Pelepasan otomatis tidak tercatat:** `gagal` → `menunggu` dari pelepasan otomatis tidak menulis jejak di `fms_tindakan_admin`, hanya log. Catatan penolakan lama tertimpa.
- **Baris `gagal` lama tidak punya pemulihan massal:** baris `gagal` dari sebelum PR ini (tanpa sidik) tetap dipulihkan satu per satu. Ini aman **hanya karena saklar FMS belum pernah menyala di produksi**.
- **URL salah (404/405/3xx) masih menghanguskan sampai 25 baris per eksekusi**, tanpa email peringatan. Dicatat developer sebagai usulan U-38/U-39 untuk diputuskan pemilik sebelum saklar menyala. Saran auditor: perlakukan seperti 401/403 (tahan target).

## Merge (22 Des 2026)

- #54 (`f17d52b`) lalu #55 (`3229f89`) di-merge.
- Tree `main` sama persis dengan gabungan yang diuji (MySQL 8: 3.940 lulus, 0 gagal).

## Keputusan pemilik (22 Des 2026)

- **U-38: YA.** URL FMS salah (404/405/3xx) menahan target seperti kredensial salah.
- Instruksi: `docs/INSTRUKSI-DEV-L7C-TAHAN-TARGET-URL-SALAH.md`, wajib sebelum `FMS_SYNC_ENABLED=true`.
