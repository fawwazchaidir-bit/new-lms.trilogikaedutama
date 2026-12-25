# Instruksi Developer: L-7c — URL FMS Salah Menahan Target (U-38)

Tanggal: 22 Des 2026 · Disusun auditor · Basis: `main` @ `3229f89` (#54 dan #55 sudah masuk)
Item kecil (±½–1 hari). Satu PR dari `main` **terbaru**.

Aturan kerja:
- test lama tidak diubah, kecuali yang mengunci perilaku yang memang diganti oleh keputusan ini (sebutkan di PR);
- suite penuh hijau di **MySQL 8** dan CI GitHub hijau;
- kode uang D3 tidak disentuh;
- `FMS_SYNC_ENABLED` tetap bawaan mati.

**Wajib selesai sebelum `FMS_SYNC_ENABLED=true`** (sebelum mode bayangan 27 Jan 2027).

## 1. Keputusan pemilik (22 Des 2026)

**U-38 diputuskan: YA.** Jawaban FMS yang menandakan **konfigurasi target salah** (URL salah) diperlakukan sama dengan kredensial salah (L-7b): satu baris penanda menjadi `gagal`, **target ditahan**, dan baris lain tetap `menunggu`.

Latar (`docs/paket-fms/USULAN-KEPUTUSAN-L7.md` U-38): kini 404/405/3xx menghanguskan **seluruh batch** (sampai 25 baris) per eksekusi. Simulasi developer: 107 dari 108 baris terbuang dalam sekitar 5 menit.

## 2. Perilaku yang diminta

1. **Predikat baru**, mis. `FmsSendResult::isTargetConfigProblem()`, benar untuk HTTP **404**, **405**, dan **3xx** (redirect tidak diikuti).
   - `isAuthProblem()` dan `FmsClientTest` **tidak diubah**.
   - Pemicu penahanan memakai `isAuthProblem() || isTargetConfigProblem()`.
2. **Mekanisme penahanan sama dengan L-7b:**
   - sidik konfigurasi target (HMAC dengan APP_KEY atas target, URL, key id, dan rahasia) disimpan di baris penanda;
   - penahanan lepas otomatis begitu URL/kredensial target berubah, atau lewat "Coba lagi"/"Tutup";
   - berlaku per target;
   - probe opsional mengikuti pengaturan yang sama.
   - Catatan pada baris penanda membedakan sebabnya ("URL target tidak ditemukan/ditolak (HTTP 404)" vs "kredensial ditolak"), tanpa menampilkan URL lengkap atau rahasia.
3. **Halaman Outbox dan keluaran perintah** menampilkan sebab penahanan per target (kredensial atau URL) dengan teks tetap buatan kita, bukan teks dari FMS.
4. **Disarankan, boleh di PR yang sama (U-39 sebagian):** bila `FMS_REVIEW_NOTIFY_EMAIL` terisi, email ringkasan `fms:notify-review` ikut menyebut **target yang sedang ditahan** dan sebabnya (hanya nama target dan kode sebab, tanpa data pembeli). Tidak menambah saluran atau kunci `.env` baru.
5. **Catatan audit #55 yang terkait** (boleh di PR yang sama):
   - "Tutup" dari `gagal` menampilkan peringatan "periksa Admin FMS dulu, kwitansi mungkin sudah terbit" bila `attempts > 1` dan percobaan sebelumnya timeout/5xx;
   - pelepasan otomatis `gagal` → `menunggu` menulis jejak di `fms_tindakan_admin` (aktor: sistem; tanpa data pribadi) dan menyimpan catatan penolakan sebelumnya alih-alih menimpanya.

## 3. Di luar lingkup

- Saluran pemberitahuan baru (WhatsApp, dsb.).
- Pemulihan massal baris `gagal` lama (aman karena saklar FMS belum pernah menyala di produksi).
- Perubahan jadwal retry untuk 409/429/5xx/timeout.

## 4. Selesai bila

- [ ] Simulasi URL salah (404, 405, 301/302) dengan batch berisi lebih dari 25 baris: hanya **satu** baris `gagal` per target, sisanya `menunggu`, dan target ditahan pada eksekusi berikutnya.
- [ ] Setelah URL di `.env` diperbaiki (sidik berubah), penahanan lepas sendiri dan baris terkirim dengan Idempotency-Key yang sama.
- [ ] Target lain yang konfigurasinya benar tetap terkirim selama satu target ditahan.
- [ ] 401 `AUTH_FAILED`/403 tetap berperilaku seperti L-7b. 401 `TIMESTAMP_SKEW`/`NONCE_REPLAYED` dan 400/422 tidak berubah.
- [ ] Tidak ada URL lengkap, rahasia, atau data pembeli di log, keluaran perintah, halaman, maupun email.
- [ ] Test baru untuk semua butir di atas. Suite penuh hijau di MySQL 8 dan CI GitHub.
- [ ] `docs/paket-fms/USULAN-KEPUTUSAN-L7.md` U-38 ditandai DIPUTUSKAN (22 Des 2026), dan `docs/paket-fms/L1-L6-OUTBOX-FMS.md` diperbarui.
