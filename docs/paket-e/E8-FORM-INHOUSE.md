# E8 — Form permintaan In-House (Paket E, Gelombang 3a)

Spesifikasi: `docs/INSTRUKSI-DEV-KONVERSI-HALAMAN-PROGRAM.md` bagian 8.2. Form ini menggantikan tautan WhatsApp "Minta penawaran in-house" di kartu beli halaman program (Gelombang 1).

## Bawaan MATI

`PROGRAM_INHOUSE_FORM=false` (bawaan). Selama mati: halaman program tetap memakai tautan WhatsApp Gelombang 1 (`ADMIN_WHATSAPP`, event `Contact`), rute form menjawab 404, dan tidak ada yang berubah bagi pengunjung. Nyalakan di `.env` pada keputusan rilis akhir, bersama `PROGRAM_CERTIFICATE_TWO_PAGES`, `PROGRAM_ALUMNI_CODES_REDEEMABLE`, dan `MIDTRANS_CARRY_METHOD`. Menu admin dan daftar permintaan selalu ada (tidak bergantung bendera).

## Alur pengunjung

1. Kartu beli: "Untuk tim perusahaan? **Minta penawaran in-house**" membuka `GET /penawaran-inhouse/{slug}` (tanpa nomor WhatsApp admin pun tautan tampil).
2. Form: nama, instansi/perusahaan, perkiraan jumlah peserta (1 sampai 100.000), WhatsApp (dinormalkan ke `62...`), email, catatan (opsional, maksimal 1.000 karakter). Tamu boleh mengisi; tidak ada akun yang dibuat.
3. Kirim (`POST`): permintaan disimpan di `inhouse_requests`, lalu halaman yang sama menampilkan konfirmasi "Permintaan Anda sudah terkirim" (pola kirim-lalu-alihkan; muat ulang tidak mengirim ulang). Bila `ADMIN_WHATSAPP` terisi, konfirmasi menawarkan "Ingin lebih cepat? Chat admin" (event `Contact`).
4. Tidak ada janji waktu respons di halaman (tidak ada SLA yang dikarang).

## Perlindungan

- **Honeypot + penanda waktu** (`App\Support\FormGuard`, kini satu-satunya implementasi dan dipakai juga oleh form tamu E1): isian `website` terisi, atau penanda waktu hilang/rusak/kurang dari 2 detik, ditolak **diam-diam** (kembali ke form kosong, tanpa pesan). Penanda yang **lebih tua dari 2 jam** (audit E8-1: dulu satu penanda bisa dipakai ulang tanpa batas umur) bukan bot melainkan form yang dibiarkan terbuka: kembali ke form dengan isian utuh, pesan ramah, dan penanda baru.
- **Batas 5/menit dan 10/jam per IP** (pembatas `inhouse-request` di `AppServiceProvider`, dua batas sekaligus) dan **3/jam per email** (`EmailThrottle`, dihitung hanya setelah validasi lolos). Keduanya tampil sebagai pesan ramah dengan isian utuh, bukan halaman 429.
- **Klik ganda / muat ulang**: email + instansi yang sama dalam 10 menit tidak membuat permintaan baru, email kedua, atau event Lead kedua (konfirmasi tetap tampil). Tombol kirim juga dikunci di browser.
- Isian dibersihkan: nama dan instansi satu baris (baris baru dan karakter kontrol dibuang, jadi tidak ada penyisipan header email); catatan boleh multibaris tanpa karakter kontrol. Isi email dan sel CSV di-escape (CSV: awalan apostrof untuk sel berawalan `= + - @`).

## Data

Tabel baru `inhouse_requests` (aditif; migrasi `2026_12_23_100000`): `course_id` (nullable, `nullOnDelete`) + `course_title` (salinan judul saat diminta; permintaan tidak hilang bila kursus dihapus), nama, instansi, jumlah peserta, `phone` (62...), email, catatan, `attribution` (UTM/fbclid/gclid dari sesi, `App\Support\Attribution`), `sales_notified_at` (penanda atomik email ke sales), `contacted_at` (diisi admin).

## Email ke tim sales

- Alamat dari `.env` **`SALES_EMAIL`** (`config('program_pages.sales_email')`; kunci yang sama dipakai E13). **Diserahkan langsung ke orang yang mengubah `.env` produksi, bukan lewat chat, PR, atau dokumen.**
- Dikirim **lewat antrean `sales`** (`InhouseRequestNotification implements ShouldQueue`, `onQueue('sales')`); pengunjung tidak menunggunya. Antrean terpisah supaya banjir permintaan form tidak menunda email transaksi pembeli di antrean `default` (worker produksi hanya memproses 1 job per menit). **Crontab harus diubah menjadi `--queue=default,sales` sebelum form dinyalakan** (`default` didahulukan; lihat `docs/ops/CRON-CPANEL.md`). Berisi program, nama, instansi, jumlah peserta, WhatsApp (tombol `wa.me`), email, catatan, dan sumber iklan; **reply-to = email pengirim** supaya sales bisa langsung membalas.
- Permintaan **selalu disimpan lebih dulu**; email hanya pemberitahuan. `SALES_EMAIL` kosong atau tidak sah = permintaan tetap tersimpan dan terlihat di admin, tidak ada email (dicatat di log `inhouse.sales_email_not_configured`), dan admin melihat peringatan.
- `sales_notified_at` dipasang secara atomik sebelum pengiriman (dua proses serentak: satu yang mengantrekan). Pengantrean gagal, atau job antrean gagal permanen (`failed()`), melepas penanda, jadi tombol **Kirim ulang** di admin bisa mengirimnya. Galat tidak pernah sampai ke pengunjung.

## Pelacakan

Setelah permintaan **baru** terkirim, halaman konfirmasi memicu event **`Lead`** (Meta Pixel, `eventID` `inhouse-{id}`) dan **`generate_lead`** (GA4), nilai 0, lewat mekanisme `TrackingContext::lead` yang sama dengan checkout; tanpa persetujuan cookie tidak ada skrip. **Tidak ada `Purchase`.** Klik tautan tidak lagi memicu `Contact` (event itu kini hanya untuk WhatsApp).

### Lead sisi server (Meta Conversions API)

Permintaan baru juga mengirim `Lead` dari server (`MetaCapi::inhouseLeadEvent`, dipicu `ConversionTracker::inhouseLead` lewat `defer`, yaitu SETELAH respons terkirim, timeout 5 detik, tanpa percobaan ulang yang memblokir). Aktif hanya bila `META_PIXEL_ID` dan `META_CAPI_TOKEN` terisi.

- **Deduplikasi:** `event_id` = `inhouse-{id}`, sama dengan `eventID` Pixel di halaman konfirmasi. Dengan persetujuan cookie keduanya terkirim dan Meta menghitungnya sekali; tanpa persetujuan (atau dengan pemblokir iklan) hanya event server yang ada, jadi Lead tidak hilang.
- **Kebijakan E2-3** (sama dengan transaksi dan "Kabari saya"): **dengan persetujuan** `em`, `ph`, `fn`, `ln` di-hash (SHA-256, huruf kecil, nomor `62...`; nilai kosong dilewati) plus `fbp`, `fbc` (dirakit dari `fbclid` bila cookie belum ada), IP, dan user agent permintaan; `action_source = website`. **Tanpa persetujuan** hanya `external_id` buram (hash dari `event_id`), tanpa data pribadi apa pun; `action_source = other`. Saklar `META_CAPI_WITHOUT_CONSENT=false` menghentikan pengiriman tanpa persetujuan.
- **Tidak pernah dikirim ke Meta:** nama instansi, jumlah peserta, catatan, email/nomor mentah, dan token CAPI (hanya di URL permintaan).
- `custom_data`: `value` 0, `currency` IDR, `content_ids` = id program, `content_type` product, `content_category` `inhouse_request`. `event_source_url` = halaman form.
- Hanya untuk permintaan **baru**: klik ganda/duplikat, bot, isian tidak sah, dan permintaan yang ditolak batas laju tidak mengirim event. Gagal atau timeout dari Meta tidak pernah sampai ke pengunjung; hanya satu baris log `meta.capi_failed` (kode `inhouse-{id}` + kelas galat, tanpa data pribadi).

## Admin

**Admin → Permintaan In-House** (`/admin/inhouse-requests`, hanya admin; instruktur dan siswa 403, termasuk aksi Livewire lanjutan):

- daftar terbaru dulu, 20 per halaman: tanggal (WIB), kontak (email, tautan WhatsApp), instansi, jumlah peserta, program dan catatan, status email sales, status hubungi;
- filter: pencarian (nama, instansi, email, WhatsApp, program), status (belum/sudah dihubungi), rentang tanggal (menurut WIB);
- **Tandai sudah dihubungi** / Batalkan; **Kirim ulang** untuk email yang belum terkirim;
- **Ekspor CSV** (`/admin/inhouse-requests/export`, mengikuti filter): ID, tanggal WIB, program, nama, instansi, jumlah peserta, WhatsApp (teks "62 812 3456 7890", tanpa awalan "+" dan tanpa apostrof), email, catatan, status hubungi, status email, UTM. BOM UTF-8 untuk Excel. Kata pencarian lebih dari 100 karakter dipotong (kolom cari di admin dibatasi 100), bukan galat. Berisi data pribadi: simpan dan bagikan dengan hati-hati.

## Yang tidak disentuh

Kode uang D3 (`applyGatewayStatus`, buku kode `transaction_codes`, penguncian baris, `needs_review_at`), Midtrans, enum `transactions.status`, checkout, dan test lama. Ada tes yang memastikan layanan, notifikasi, dan controller E8 tidak menyebut kode uang.

## Langkah rilis

1. Migrasi lebih dulu (tabel baru; tidak mengubah perilaku apa pun selama bendera mati).
2. `.env` produksi: isi `SALES_EMAIL` (diserahkan langsung ke orang yang mengubah `.env`). **Ubah crontab worker menjadi `queue:work --queue=default,sales ...`** (satu baris, jangan menambah worker kedua; `docs/ops/CRON-CPANEL.md`). Tanpa itu email sales menumpuk di antrean `sales` dan banner "Antrean email macet" menyala setelah 30 menit; permintaan tetap ada di admin.
3. QA di staging dengan `PROGRAM_INHOUSE_FORM=true`: kirim satu permintaan, cek email sales (reply-to), baris di admin, ekspor CSV, dan (dengan Pixel/GA4 dan persetujuan cookie) event `Lead` di Events Manager Test Events / GA4 DebugView.
4. Nyalakan `PROGRAM_INHOUSE_FORM=true` pada keputusan rilis akhir.
