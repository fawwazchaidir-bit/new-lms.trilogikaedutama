# L-8 email: sisi email dari "Pendaftaran Anda terkonfirmasi" dan kwitansi susulan

Sisi **tampilan dan kontrak data** paket L-8 email (instruksi developer, 31 Des 2026): dua email baru, layout bermerek (logo, header, footer), aset, tes, dan harness pratinjau. Pemicu, pengirim (`fms:send-receipt-email`), tabel `fms_receipt_emails`, fallback email lama, panel admin, dan cron didokumentasikan di `docs/paket-fms/L8-EMAIL-KONFIRMASI-KWITANSI.md` (sisi backend). Dokumen ini hanya sisi email.

Awalan komit: `L-8 email:` (bukan `L-8:` milik paket akses web 2 tahun, `L8-AKSES-WEB-2-TAHUN.md`).

## 1. Hasil singkat

| Hal | Isi |
|---|---|
| Dua email | `PendaftaranTerkonfirmasiMail` (subjek `Pendaftaran terkonfirmasi – {judul}`, dengan atau tanpa lampiran PDF) dan `KwitansiSusulanMail` (subjek `Kwitansi {nomor} – {judul}`, PDF wajib) |
| Layout | `emails.layout.brand` (baru, berdampingan dengan `emails.layout.base`); partial `emails.brand.tombol` dan `emails.brand.bantuan`; empat templat `emails.fms.*` (HTML dan teks polos) |
| Merek | logo `trilogika.png` di cakram putih, marun `#8C1C1C` (hasil ukur logo, sama dengan `primary` di `tailwind.config.js`) dan navy `#102C46`; hero berlencana centang, kartu rincian, tombol "Mulai belajar", blok lampiran PDF, blok bantuan, footer |
| Aset | tiga PNG di `public/img/email/`: `logo-trilogika.png` 192x192 (5.513 byte), `centang-lunas.png` 112x112 (1.768 byte), `ikon-pdf.png` 88x88 (1.175 byte); total 8.456 byte |
| Email lain | **tidak berubah** (layout lama, komponen lama, 11 view lama, `invoice`, email Markdown pengingat checkout); dijaga `EmailL8TidakMengubahEmailLainTest` |
| Tes | 180 tes baru (9 berkas di `tests/Feature/Fms/EmailL8*Test.php` dan pembantu `Concerns/MembuatDataEmailL8.php`; diukur ulang pada komit terakhir, MariaDB); satu tes LAMA bertabrakan dengan layout baru, lihat bagian 8 |
| Harness | `docs/paket-e/harness-l8/` (lihat README di sana); bukti Chromium di `docs/paket-e/bukti-l8-email/` (4 JPEG email, 775.614 byte, dibuat ulang dari kode akhir dan identik byte demi byte); bukti perilaku alur penuh (`e2e-alur.sh`, keluarannya `e2e-keluaran.txt`) |

## 2. Kontrak untuk sisi backend (tanda tangan tidak berubah dari rancangan)

```php
namespace App\Services\Fms;

final class KonfirmasiPendaftaran            // objek ringan: tanpa Eloquent, tanpa DB, tanpa byte PDF
{
    public function __construct(
        string $nama, string $email, string $judul,
        public readonly bool $bundel,
        array $kelas,                         // list<array{judul: string, url: string, masaAkses: string}>, minimal satu
        public readonly string $mulaiUrl,     // URL absolut halaman kelas (kelas pertama bila paket)
        ?string $nomorKwitansi,               // persis dari FMS (tidak divalidasi pola); null = belum ada
        public readonly string $metode,       // PaymentInvoiceNotification::labelFor($transaction->payment_type)
        public readonly int $nominal,         // rupiah bulat
        public readonly \Carbon\CarbonInterface $dibayarPada,   // dirender WIB oleh DTO
        public readonly bool $akunBaru = false,
    ) {}
}
// App\Mail\PendaftaranTerkonfirmasiMail : __construct(KonfirmasiPendaftaran $konfirmasi, ?string $pdf = null)
// App\Mail\KwitansiSusulanMail          : __construct(KonfirmasiPendaftaran $konfirmasi, string $pdf)  // InvalidArgumentException bila nomor atau PDF kosong
```

- Dikirim **sinkron**: `Mail::to($email)->send(new ...)`. Bukan `ShouldQueue`; `queue()`, `later()`, dan `serialize()` melempar `LogicException` (PDF tidak boleh masuk tabel `jobs`). Perhatian: `Mail::fake()` mencatat panggilan `Mail::to()->queue()` tanpa memanggil `Mailable::queue()`, jadi tes backend yang ingin membuktikan "tidak diantrekan" memakai `Mail::assertNothingQueued()` bersama pemeriksaan tabel `jobs`, bukan mengandalkan pengecualian.
- Lampiran: `Attachment::fromData(fn () => $pdf, 'Kwitansi-{nomor-aman}.pdf')->withMime('application/pdf')`. Nama berkas dari nomor kwitansi saja (`[^A-Za-z0-9._-]+` menjadi `-`, ujung `-` dan `.` dipangkas, maksimal 80 karakter; nomor kosong menjadi `Kwitansi.pdf`); tidak pernah nama pembeli dan tidak memakai `fileName` dari FMS. Terukur: `../../etc/passwd; KW 1/2` menjadi `Kwitansi-etc-passwd-KW-1-2.pdf`.
- Properti Mailable `protected` (properti publik otomatis ikut ke data view).
- Pembersihan di DTO (`KonfirmasiPendaftaran::bersih`): byte UTF-8 tidak sah diganti (`mb_scrub`; tanpa ini `preg_replace` mengembalikan `null` dan nama menjadi kosong diam-diam), spasi dan karakter kontrol (termasuk CR/LF) dilipat menjadi satu spasi, pengatur arah tulisan (U+202A sampai U+202E, U+2066 sampai U+2069) dibuang; nama kosong menjadi `Peserta`; nomor kosong menjadi `null`.
- Sumber nilai (untuk pembangun di backend): `metode` = `PaymentInvoiceNotification::labelFor()`; `masaAkses` per kelas = `NewEnrollmentNotification::accessLine()` dipanggil apa adanya (tiga kalimatnya terkunci `EmailPendaftaranMasaAksesTest`); `nominal` = rupiah bulat yang ditagih (sama dengan PDF); `dibayarPada` = `Transaction::paidMoment()`.
- Paket (bundel): satu email per transaksi; `judul` = judul paket; baris "Paket" dan "Kelas dalam paket" (tiap kelas: tautan dan kalimat masa akses masing-masing), tanpa baris "Masa akses" tunggal.
- Nomor kwitansi `null` (konfirmasi tanpa lampiran saat FMS belum menjawab): baris tetap tampil "Menyusul, tertera pada kwitansi resmi"; kalimat "Sebutkan nomor kwitansi ..." dihilangkan; kartu lampiran menjadi "Kwitansi resmi / Menyusul".

## 3. Teks

Cetak tebal = persis instruksi pemilik. Semua teks akhir tetap disetujui pemilik lewat PR sebelum sakelar dinyalakan; butir bertanda (T) adalah tambahan perancang (G-E11).

| Bagian | Teks |
|---|---|
| Subjek | **`Pendaftaran terkonfirmasi – {judul kelas}`** (paket: judul paket; dipotong 90 karakter dengan `...`); susulan: **`Kwitansi {nomor} – {judul kelas}`** |
| Hero | eyebrow (T) "Pembayaran lunas"; **H1 "Pendaftaran Anda terkonfirmasi"**; judul kelas |
| Pembuka | **"Yth. {nama}, terima kasih. Pembayaran Anda sudah kami terima dan Anda resmi terdaftar di kelas {judul kelas}."**; paket (T): "... resmi terdaftar di 3 kelas ({judul paket})." |
| Kartu | (T) "Rincian pendaftaran"; **Kelas**, **Status kepesertaan** = **Terkonfirmasi – lunas**, **Masa akses** (`accessLine()`), **Nomor kwitansi**, **Metode pembayaran**, **Nominal** ("Rp 1.250.000"), **Tanggal pembayaran** ("12 Januari 2027, 09:41 WIB") |
| Tombol | **Mulai belajar**; (T) "Tombol tidak berfungsi? Salin tautan ini ke peramban Anda:" |
| Cara masuk (T) | akun lama: "Masuk ke LMS dengan email {email} dan kata sandi Anda. Lupa kata sandi? Pilih "Lupa Password?" di halaman masuk." Akun baru: "Akun LMS Anda dibuat otomatis saat pendaftaran dengan email {email}. Buat kata sandi lewat tautan di email "Atur Kata Sandi Akun Baru" yang kami kirim sebelumnya (periksa juga folder spam). Tautannya sudah tidak berlaku? Pilih "Lupa Password?" di halaman masuk." ("Lupa Password?" dan "halaman masuk" menaut `password.request` dan `login`; tidak ada tautan token) |
| Lampiran | **"Kwitansi resmi terlampir dalam format PDF. Mohon simpan sebagai bukti pembayaran."**; tanpa lampiran: **"Kwitansi resmi akan kami kirim dalam email terpisah."** |
| Susulan | H1 (T) "Kwitansi Anda sudah terbit"; satu paragraf (T): "Yth. {nama}, kwitansi resmi untuk pembayaran Anda di kelas {judul} sudah terbit dan terlampir dalam format PDF pada email ini. Mohon simpan sebagai bukti pembayaran." |
| Bantuan (kontak yang sudah ada) | "Butuh bantuan? Tim kami siap membantu. Sebutkan nomor kwitansi {nomor} saat menghubungi kami." Email `support@trilogikaedutama.id`; WhatsApp dari `ADMIN_WHATSAPP` (hilang bila kosong); Jam layanan "Senin sampai Jumat, 08.00 sampai 17.00" (footer web) |
| Penutup | "Salam, Tim Trilogika Edutama"; tanpa promosi atau diskon (dijaga tes) |
| Footer (T) | kalimat lembaga, Pusat Bantuan, Kebijakan Privasi, Tentang Kami, alamat, email bantuan, alasan kirim, catatan keamanan (tidak pernah meminta kata sandi, OTP, atau data kartu), hak cipta |

## 4. Keputusan dan celah instruksi

Pilihan bawaan selalu yang paling konservatif; yang bertanda **pemilik** perlu disetujui lewat PR.

| Kode | Keputusan |
|---|---|
| D-E1 | Layout baru berdampingan; email lain tidak dimigrasi (usul U-E1 tidak dikerjakan) |
| D-E2 | HTML tabel kustom, bukan Markdown. Alasan: header/footer Markdown ada di namespace `mail` global, jadi menimpanya mengubah email pengingat checkout (satu-satunya email Markdown bawaan); nama pembeli dan judul kelas bebas diisi (repo sudah menolak markdown untuk alasan itu, `QueuedResetPassword`); tombol VML dan mode gelap bertingkat tidak dapat dikendalikan lewat tema Markdown. Nama templat `emails.fms.pendaftaran-terkonfirmasi` dipertahankan (G-E5, G-B24) |
| D-E4 | Gambar lewat URL absolut `asset('img/email/...')`, bukan CID. Kelemahan yang diterima: klien yang memblokir gambar jarak jauh tidak menampilkan logo; nama lembaga, pita, hero, dan tombol tetap terbaca (terukur di Chromium dengan semua PNG diblokir) |
| G-E1 | Email "Selamat Bergabung" tidak memuat petunjuk masuk sama sekali, padahal instruksi menyebutnya sebagai acuan. Dipakai teks tetap dua varian (akun lama dan baru) tanpa tautan token (membuat token baru menghapus token lama pembeli) |
| G-E3 | Nomor kwitansi belum ada pada email tanpa lampiran: "Menyusul, tertera pada kwitansi resmi" |
| G-E4 | "Tanggal pembayaran (WIB)": label tanpa zona, nilai "12 Januari 2027, 09:41 WIB" |
| G-E6 | Kontak: `support@trilogikaedutama.id` (kontak email lama), WhatsApp hanya bila `ADMIN_WHATSAPP` terisi, jam layanan dari footer web; tanpa `info@` |
| G-E7 (**pemilik**) | Tautan sosial di footer MATI bawaan (`EMAIL_BRAND_SOSIAL=true` menyalakan) agar email transaksional tanpa ajakan promosi |
| G-E9 (**pemilik**) | Nama pengirim, SPF, DKIM, `Reply-To` tidak diubah di kode. `MAIL_FROM_NAME="${APP_NAME}"` bawaannya "Laravel": produksi perlu nama lembaga. Catatan ops (juga di `.env.example`) |
| G-E10 | Definisi akun baru untuk pembangun: `created_via = 'guest_checkout'` dan transaksi ini pembelian lunas pertama pengguna itu; bila ragu, varian akun lama (netral) |
| G-E11 (**pemilik**) | Teks tambahan perancang bertanda (T) di bagian 3 dipakai dan disetujui pemilik lewat PR |
| G-E12 (**pemilik**) | Logo `trilogika.png` (marun, logo sertifikat) di cakram putih, bukan `TE.png` |

Usul yang **tidak dikerjakan** (bawaan): U-E1 migrasi 11 view lama ke layout bermerek; U-E2 tautan unduh kwitansi di dasbor (PDF tidak boleh disimpan); U-E3 sunting identitas dari panel admin; U-E6 `Reply-To` support; U-E7 tes piksel; U-E9 logo terang khusus footer; U-E10 tautan WhatsApp berpesan. U-E4 (uji manual klien nyata) dan U-E5 (SPF/DKIM/DMARC) tetap disarankan sebelum sakelar dinyalakan. U-E8 (konfirmasi logo) = G-E12.

## 5. Konfigurasi

`config/email_brand.php`, semua dapat ditimpa lewat `.env` (daftar di `.env.example`): `EMAIL_BRAND_NAMA` (kosong jatuh ke "Trilogika Edutama"), `_TAGLINE`, `_DESKRIPSI`, `_BANTUAN`, `_JAM`, `_ALAMAT` (kosong menyembunyikan barisnya), `_SOSIAL`, `_ASET_URL`. Nilai bawaan disalin dari `components/frontend/footer.blade.php`, layout email lama, dan `tailwind.config.js` (diperiksa tes terhadap sumbernya). Tidak memakai `config('app.name')`. **Prasyarat produksi yang sudah ada:** `APP_URL=https://lms.trilogikaedutama.id`; `AppServiceProvider::forceCanonicalUrl()` membuat URL gambar benar juga dari cron/CLI (terukur: tanpa `localhost`).

## 6. Tes (180 tes baru)

| Berkas | Tes | Menjaga |
|---|---|---|
| `EmailL8AsetTest` | 7 | tiga PNG ada, PNG sah, dimensi tepat, < 20 KB, URL https tanpa localhost, `aset_url` menimpa |
| `EmailL8LintStatisTest` | 51 | aturan lint pada empat bentuk surat (konfirmasi, tanpa lampiran, susulan, paket 40 kelas): HTML < 100 KB, tanpa flex/grid/position/float/script/SVG/font web, `img` beralt+lebar+tinggi, tabel `role=presentation`, semua tautan https atau mailto, `lang=id`, tanpa kata nama kerangka dan kata klaim masa akses, alamat email hanya support dan penerima, huruf >= 12 px (paragraf badan >= 14 px), peningkatan wajib (responsif, mode gelap, VML tombol, pre-header), gaya inline untuk setiap kelas semantik dan padanan mode gelap termasuk Outlook.com, teks polos tanpa tag, 25 pasangan kontras WCAG AA (terendah 5,57:1 pada pasangan yang dihitung ulang di luar tes) |
| `EmailL8TeksTest` | 39 | kalimat persis (pembuka, lampiran, tanpa lampiran, subjek, susulan), label dan urutan tabel, nominal dan tanggal WIB (lima zona, lintas tengah malam, zona default PHP dan waktu beku tidak berpengaruh), tiga kalimat `accessLine()`, pre-header, paket, nomor `null`, akun lama dan baru, tanpa kata promosi |
| `EmailL8MailableTest` | 31 | lampiran persis (byte, nama, MIME), 10 kasus nama berkas, tanpa PDF nol lampiran, multipart teks+HTML, `Mail::fake` + `hasAttachment`, bukan `ShouldQueue`, `queue()`/`later()`/`serialize()` melempar, tabel `jobs` dan `failed_jobs` kosong, PDF tidak tertulis ke storage maupun temp, properti tidak publik, data view tanpa byte PDF, render nol kueri |
| `EmailL8KeamananTest` | 17 | XSS nama dan judul (HTML, `<title>`, daftar kelas paket), markdown tidak dirender, CRLF dan `Bcc:` tidak menjadi header, `&` apa adanya di teks polos, nama berkas aman, pengatur arah dan UTF-8 tidak sah, tautan hanya dari daftar yang diizinkan (tanpa checkout, tanpa token), tidak ada token reset dan notifikasi reset |
| `EmailL8KontakDanKonfigTest` | 20 | `ADMIN_WHATSAPP` kosong dan terisi (HTML dan teks), format nomor, sosial mati bawaan, nilai kosong menyembunyikan baris, nama dari config bukan `app.name`, bawaan config sama dengan sumbernya di repo |
| `EmailL8TidakMengubahEmailLainTest` | 7 | tanpa `resources/views/vendor`, tanpa kunci `markdown`, view email lama tidak merujuk merek baru, hanya dua templat memakai layout baru, email Markdown pengingat checkout tampil dengan tema bawaan |
| `EmailL8HarnessTest` | 2 | `render-l8.php` jalan (kode keluar 0, 4 surat x HTML/teks/eml) dan harness bebas jalur mesin (tes ini memindai SEMUA berkas di `docs/paket-e/harness-l8/`: jangan menulis jalur mesin atau kata scratch di sana) |
| `EmailL8MutasiTest` | 6 | tes pembunuh mutan untuk isi dua email (lencana lunas di hero, judul halaman, nomor di hero susulan, teks pengganti ikon PDF, tautan masuk dan nama berkas di versi teks, format ukuran lampiran): bagian yang lolos dari audit mutasi tahap berikutnya dan sebelumnya tidak dikunci tes mana pun |

Tes diperiksa dengan mutasi tangan pada 26 titik (layout, Mailable, DTO, templat, config, aset): satu mutan awal lolos (penggantian satu `[data-ogsc]` tidak tertangkap karena entri lain masih memuat kata itu), lalu ditutup dengan pemeriksaan per kelas semantik; seluruhnya tertangkap sesudahnya. Audit mutasi tahap berikutnya (kode produksi L-8 satu per satu) menemukan enam bagian isi email yang tidak terkunci; ditutup `EmailL8MutasiTest`.

## 7. Bukti tampilan (Chromium 158, Playwright 1.63, Linux)

Dirender dari **kode repo** (`render-l8.php`) lalu diambil `shots.cjs`: 4 surat x 3 tampilan (desktop 700, HP 375, mode gelap) = 12 tampilan, semuanya `scrollWidth` = lebar layar (tanpa luapan mendatar) dan keempat gambar termuat. Dilihat sendiri (PNG dibaca satu per satu): header berlogo rapi, hero dengan lencana centang atau ikon PDF, kartu rincian (di HP label menumpuk di atas nilai), tombol penuh lebar di HP, blok lampiran, blok bantuan, footer; mode gelap tidak menghilangkan logo (cakram putih) maupun ikon PDF (ubin putih). Gambar diblokir: pita marun, nama lembaga, judul, dan tombol tetap terbaca; logo dan lencana tampil sebagai kotak alt. Lembar bukti: `docs/paket-e/bukti-l8-email/` (`konfirmasi-hp-desktop-gelap.jpg`, `kwitansi-susulan-hp-desktop-gelap.jpg`, `varian-tanpa-lampiran-dan-paket.jpg`, `gambar-diblokir.jpg`; 775.614 byte).

Pembanding terhadap mockup rancangan (selisih piksel per tampilan, ambang selisih warna 24 dari 255): kwitansi susulan **identik piksel** di ketiga tampilan; konfirmasi dan konfirmasi tanpa lampiran berbeda hanya 0,12 sampai 0,17 persen piksel, seluruhnya di satu kotak (kotak "Cara masuk ke kelas": kata "Lupa Password?" dan "halaman masuk" kini tautan tebal bergaris bawah, selebihnya tidak bergeser); varian paket berbeda 44 px tinggi karena data contoh repo (kelas ketiga berjudul panjang untuk menguji pembungkusan) tidak sama dengan data mockup.

**Dari pengiriman nyata, bukan data contoh.** Email konfirmasi dengan lampiran, konfirmasi tanpa lampiran, dan kwitansi susulan yang dikirim `e2e-alur.sh` (data dari transaksi sungguhan di DB uji lewat `KonfirmasiPendaftaranBuilder`, dikirim lewat SMTP ke penangkap lokal) dirender ulang di Chromium dan dilihat: tata letaknya sama dengan pratinjau; yang berbeda hanya isi (kelas "Dasar Akuntansi Pajak", `Rp 150.000`, tautan kelas dan alamat pembeli dari data uji, "Dokumen PDF · 1 KB" karena PDF tiruan 817 byte). Keluaran jalan ada di `docs/paket-e/bukti-l8-email/e2e-keluaran.txt`.

**Catatan visual yang diketahui (kosmetik; kode TIDAK diubah pada tahap bukti, keputusan pemilik):**

- Footer di HP (375 px): bila "Tentang Kami" turun ke baris kedua, pemisah "|" tertinggal di ujung baris pertama (setelah "Kebijakan Privasi"). Terlihat di semua surat pada layar sempit.
- Tanggal memakai hari dua angka: "01 Januari 2027, 06:27 WIB" dan, pada kalimat masa akses, "sampai 01 Januari 2028". Kalimat masa akses berasal dari `accessLine()` yang sudah ada dan terkunci tes lama (`EmailPendaftaranMasaAksesTest`), jadi tidak diubah; format tanggal pembayaran (`d F Y`) dapat diganti ke `j F Y` bila pemilik menginginkan "1 Januari".
- Tautan cadangan di bawah tombol (URL panjang) terpotong di tengah kata di HP (`.../le` lalu `arn`); wajar untuk URL tanpa spasi, tidak meluap mendatar.
- Gambar diblokir: logo tampil sebagai teks alt tiga baris di sebelah nama lembaga dan lencana centang sebagai kotak gambar rusak (hero tetap terbaca); sudah tercatat sebagai kelemahan D-E4.

Berat HTML terukur dari kode repo: konfirmasi 29,3 KB, tanpa lampiran 29,3 KB, paket 3 kelas 32,0 KB, susulan 20,2 KB, paket 40 kelas 55,7 KB (batas Gmail 102 KB).

## 8. Hasil suite dan satu tes lama yang bertabrakan

Angka suite penuh (`php artisan test`, `env -i`, DB dan storage sendiri) bergerak tiap kali tes ditambah, jadi angka final di MariaDB dan MySQL 8 dilaporkan di deskripsi PR oleh yang memverifikasi, bukan dikunci di dokumen ini. Yang terukur dan tidak berubah: dasar `9ad934c` = 7.500 tes lulus; tes baru paket ini pada komit terakhir = **709** (180 sisi email, 529 sisi backend; dihitung dengan menjalankan semua berkas baru, 0 gagal di MariaDB 10.11.14). Pada tahap awal (komit sisi email, 174 tes email dan belum ada backend) suite penuh terukur 7.673 lulus dan 1 gagal di MariaDB dan MySQL 8; satu kegagalan itu tetap satu-satunya yang berasal dari paket ini.

**`Tests\Feature\Mobile\RapiRapiLangDokumenTest::test_semua_dokumen_html_punya_lang_id_atau_mengikuti_locale_dan_tidak_ada_yang_en`** (`assertCount(16, ...)`, baris 60), **terukur ulang pada komit terakhir: masih gagal** (12 tes, 1 gagal, 11 lulus). Tes itu menghitung berkas Blade di `resources/views` yang memuat tag `<html` dan mengunci jumlahnya 16 "supaya dokumen HTML BARU ikut diperiksa (tes ini gagal bila ada layout baru: tambahkan ke daftar sesudah memeriksa lang-nya)". Layout bermerek `emails/layout/brand.blade.php` adalah dokumen HTML lengkap ke-17 (dasar `9ad934c`: tepat 16 berkas; kini 17). Risiko ini **tidak terukur** pada rancangan (tidak ada di daftar tes lama berisiko). Layout baru memenuhi isi pemeriksaannya (`<html lang="id"`, dijaga `EmailL8LintStatisTest`); yang gagal hanya hitungan.

Jalan keluar yang tersedia (**keputusan pemilik atau orkestrator sebelum PR dibuka**): (a) naikkan angka 16 menjadi 17 di tes itu (sesuai petunjuk pada pesan galatnya; **terukur**: dengan perubahan satu angka itu, seluruh `RapiRapiLangDokumenTest` lulus, 12 tes, 245 asersi (terukur ulang pada komit terakhir dengan salinan berkas tes di luar repo)); (b) menyamarkan tag `<html` di layout supaya tidak terhitung, yang **tidak dipilih** karena meniadakan pagar yang memang dirancang menangkap dokumen baru. Karena aturan keras melarang mengubah tes lama, perubahan (a) TIDAK dikomit; tambalannya ada sebagai berkas terpisah di luar repo dan dilaporkan sebagai penyimpangan. Sampai diputuskan, suite penuh merah satu tes (CI akan merah pada satu tes lama).

## 9. Tidak terverifikasi (unverified)

- Gmail (web, Android, iOS), Outlook desktop (mesin Word, VML tombol), Outlook.com (`data-ogsc`/`data-ogsb`), Apple Mail terang dan gelap, dan pembalikan warna paksa klien: tidak ada akses klien nyata dan tidak ada Litmus/Email on Acid. Pembungkusan baris klien nyata bisa sedikit berbeda dari Chromium (font cadangan Linux). Disarankan uji manual di akun uji staging sebelum sakelar dinyalakan (U-E4).
- SPF, DKIM, DMARC, nama pengirim produksi, dan pengiriman SMTP produksi.
- PHP 8.2 nyata: sandbox hanya PHP 8.3.6. Kode tidak memakai fitur 8.3 (diperiksa dengan `grep`: tanpa konstanta kelas bertipe, `#[\Override]`, `json_validate`, `Randomizer`, `mb_str_pad`), tetapi tidak dijalankan di 8.2.
- Kwitansi PDF sungguhan dari FMS: semua PDF di tes email dan di `e2e-alur.sh` adalah tiruan (PDF kecil sah buatan FMS tiruan harness).
- Pengiriman nyata hanya terbukti ke penangkap SMTP lokal (`e2e-alur.sh`): transport SMTP Symfony sungguhan, bukan Exim cPanel, bukan kotak masuk Gmail, Outlook, atau Apple Mail.
