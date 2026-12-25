# E13 — Halaman jembatan, kode alumni, "Kabari saya" (Paket E, Gelombang 2)

Spesifikasi: `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md` bagian 8.7.

## Data (aditif: dua tabel baru)

| Tabel | Isi |
|---|---|
| `alumni_codes` | `user_id`, `course_id`, `code` (unik), `percent`, `expires_at`, `redeemed_at`, `redeemed_ref`. Unik per (`user_id`, `course_id`). **Terpisah dari `promo_codes`** (kode ini dipakai di web utama, bukan di checkout LMS; kode promo yang diuji D3 tidak tersentuh). |
| `lead_requests` | `type` (`batch_notify`), `user_id`, `course_id`, `name`, `email`, `whatsapp`, `requested_at`, `notified_at`. Unik per (`type`, `user_id`, `course_id`). Bila kelak ada CRM, tabel ini sumber ekspornya. |

## Kode alumni

- **Dibuat sekali saat sertifikat terbit**, bukan saat halaman dibuka (kait `Certificate::booted` → `AlumniCodeService::issueFor`, dijalankan **sesudah commit** lewat `DB::afterCommit`: penerbitan sertifikat berjalan di dalam transaksi, dan deadlock/duplicate-key saat membuat kode akan membatalkan seluruh transaksi; gagal membuat kode hanya dicatat di log dan tidak menggagalkan sertifikat). Hanya bila `courses.alumni_discount_percent` 1-50 dan sertifikat `published`. Lulusan yang sertifikatnya terbit SEBELUM rilis ini tidak mendapat kode.
- Format `ALM-` + 8 karakter acak dari `random_int` (alfabet tanpa 0/O/1/I/L; ±8,5 x 10^11 kemungkinan). Masa berlaku `ALUMNI_CODE_VALID_DAYS` (bawaan 90) dihitung dari saat terbit.
- **Keputusan pemilik 18 Des 2026 (audit E13-1): kode tampil sejak sertifikat terbit, TIDAK menunggu saklar.** Masa berlakunya sudah berjalan sejak terbit, jadi menyembunyikannya membuat alumni tidak pernah melihat kodenya sebelum kedaluwarsa. Tempat tampilnya:
  1. **Halaman selesai** (blok jembatan): "Kode potongan alumni {x}% untuk program Pelatihan & Sertifikasi BNSP. Berlaku s.d. {tanggal}. Sebutkan kode ini ke admin saat mendaftar.", dengan tombol ke program BNSP di web utama (UTM tetap). Kode yang sudah dipakai atau kedaluwarsa hanya tampil statusnya (kodenya tidak dikirim lagi ke browser). Bila kursus tidak punya `related_certification_url`, kode tetap tampil (tanpa tombol dan tanpa "Kabari saya").
  2. **Email "Kursus selesai"** (`CourseCompletedNotification`, terkirim saat sertifikat terbit): kode, persen, masa berlaku, dan tombol ke program BNSP (`utm_medium=email`). Alumni jarang membuka lagi halaman selesai, tetapi email sertifikat pasti dibuka. Notifikasi ini `ShouldQueueAfterCommit`, jadi email disusun sesudah kode dibuat. Tidak tampil bila kursus tanpa potongan, atau kode sudah dipakai/kedaluwarsa.
  3. Penukaran manual oleh admin lewat **Admin → Cek Kode Alumni** sampai checkout web utama memanggil API.
- **Saklar `PROGRAM_ALUMNI_CODES_REDEEMABLE` kini HANYA mengatur janji di halaman program** ("Lulus e-learning? Dapatkan kode potongan {x}%...", `ProgramClaims::alumniDiscount`, dan blokir klaim itu di isian admin). Nyalakan setelah admin penanganan kode ditunjuk dan dilatih; kata "dapat potongan" di iklan baru boleh dipakai sesudah itu.

## API untuk web utama (server ke server)

Header `X-API-KEY` (middleware `api.key` yang sudah ada), dibatasi 60 permintaan per menit per IP (satu penghitung untuk kedua rute). Respons **tidak pernah** memuat nama, email, atau ID pengguna, dan `Cache-Control: no-store`.

```
POST /api/v1/alumni-codes/validate    {"code": "ALM-XXXXXXXX"}
  200 {"success": true, "valid": true, "status": "valid", "percent": 15, "expires_at": "2027-03-22T10:00:00+00:00", "program": "Professional Trainer"}
      status: valid | redeemed | expired | not_found   (valid=false untuk selain valid; kode tidak dikenal tetap 200)

POST /api/v1/alumni-codes/redeem      {"code": "ALM-XXXXXXXX", "reference": "<nomor pesanan web utama>"}
  200 status "redeemed"          (pertama kali, atau ulang dengan referensi yang SAMA: "repeated": true)
  409 status "already_redeemed"  (sudah dipakai referensi lain; tidak ada yang berubah)
  410 status "expired"
  404 status "not_found"
  422 masukan tidak sah (kode/referensi kosong, referensi < 3 atau > 120 karakter)
```

Kode dinormalkan (huruf besar, tanpa spasi). `redeem` memakai kunci baris dan idempoten.

**Pekerjaan di repo web utama** (memanggil API ini di checkout) adalah tugas terpisah. Sampai siap, admin memeriksa dan menandai kode di **Admin → Kode Alumni** (`/admin/alumni-codes`): periksa kode (status, persen, program, pemilik), lalu "Tandai dipakai" dengan referensi pesanan. **Yang ditukar selalu kode hasil pemeriksaan yang terkunci** (bukan isian yang masih bisa diedit; audit E13-2) dan hanya bila statusnya `valid`; pesan hasilnya menyebut kodenya.

**Jejak audit penukaran:** kolom `alumni_codes.redeemed_by` (aditif) berisi `api` atau `admin:{id pengguna}`, dan setiap percobaan (juga yang ditolak) dicatat di log `alumni_code.redeem` dengan id kode, referensi pesanan, pelaku, dan hasilnya (tanpa kode itu sendiri dan tanpa data pribadi).

## Halaman selesai (`/courses/{slug}/completed`)

Tombol **Unduh Sertifikat (PDF)**; blok "Langkah berikutnya" (hanya bila kursus punya program BNSP): tombol ke `related_certification_url` dengan UTM `utm_source=lms&utm_medium=completion&utm_campaign=<slug>`, kode alumni (sesuai aturan di atas), dan **Kabari saya**.

### Satu ajakan BNSP (E19)

Halaman selesai hanya punya **satu** ajakan BNSP: blok jembatan di atas. Kartu kuning lama ("Tingkatkan Kompetensi Anda! Anda memenuhi syarat untuk mengikuti Sertifikasi Kompetensi BNSP", "Diakui Nasional", ...) dihapus: LMS tidak memverifikasi kelayakan sertifikasi (syarat uji kompetensi ditetapkan LSP), dan tautannya tidak ber-UTM.

- Tautan utama `related_certification_url` (web utama), seperti sebelumnya; "Kabari saya" aktif.
- Bila kosong, kolom lama `bnsp_certification_link` jadi **cadangan** dengan syarat kelayakan lama: kursus tanpa tugas akhir langsung tampil; kursus dengan tugas akhir hanya setelah tugas akhir peserta disetujui (`submissions.status = graded`; kolom itu hanya mengenal `pending`/`graded`/`revision`, jadi nilai `approved` yang dicek kode lama tidak pernah bisa tersimpan). Tautan cadangan hanya http/https, tidak divalidasi sebagai domain web utama (bisa domain LSP), mendapat UTM yang sama lewat `ProgramClaims::withUtm()`, memakai teks tanpa "web utama", dan **tanpa** "Kabari saya".
- Kode alumni tidak berubah. Setelah rilis, admin mengecek kursus yang mengisi "Link Sertifikasi BNSP": bila tautannya ke program BNSP di web utama, pindahkan ke "Tautan program BNSP di web utama" supaya "Kabari saya" aktif.

## "Kabari saya"

Satu permintaan per pengguna per kursus (kunci unik di database; klik ganda/serentak tidak menggandakan). Hanya lulusan yang bersertifikat, dan hanya untuk kursus yang punya program BNSP (selain itu 403/404 di server). Permintaan **baru** mengirim email ke `SALES_EMAIL` lewat antrean dan memicu event **Lead** di Meta Conversions API (server): dengan persetujuan cookie membawa email/telepon/nama ter-hash, tanpa persetujuan hanya `external_id` buram (kebijakan E2-3). `SALES_EMAIL` kosong = permintaan tetap tersimpan, tidak ada email (dicatat di log).

Catatan: halaman selesai memakai layout pengguna yang tidak memuat Pixel/GA, jadi event Lead hanya dari server (Meta). Event GA4 `generate_lead` tidak dikirim untuk aksi ini.

## Langkah rilis

1. Migrasi (aditif).
2. `.env`: isi `SALES_EMAIL` (diserahkan langsung ke orang yang mengubah `.env` produksi); `ALUMNI_CODE_VALID_DAYS` opsional.
3. Isi `alumni_discount_percent` per kursus (Edit kursus). Kode baru hanya untuk sertifikat yang terbit sesudahnya.
4. Tunjuk satu admin untuk menangani kode (butuh akun admin LMS untuk membuka "Cek Kode Alumni"). Kode sudah tampil di halaman selesai dan di email sejak rilis, tanpa menunggu saklar.
5. Nyalakan `PROGRAM_ALUMNI_CODES_REDEEMABLE=true` (janji "dapatkan kode potongan" di halaman program dan iklan) setelah admin penanganan kode siap melayani.
