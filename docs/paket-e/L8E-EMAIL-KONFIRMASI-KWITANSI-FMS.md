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
| Tes | 217 tes baru (9 berkas di `tests/Feature/Fms/EmailL8*Test.php` dan pembantu `Concerns/MembuatDataEmailL8.php`; lulus semua di MariaDB 10.11 dan MySQL 8.0); satu tes LAMA bertabrakan dengan layout baru dan diatasi dengan satu angka di komit tersendiri (TSU-01), lihat bagian 8 |
| Harness | `docs/paket-e/harness-l8/` (lihat README di sana); gerbang lebar Chromium (`shots.cjs ... gerbang`, 400 kombinasi, bagian 7.1); bukti Chromium di `docs/paket-e/bukti-l8-email/` (5 JPEG email, 694.384 byte; seluruh folder termasuk tiga JPEG panel admin 883.679 byte; dibuat ulang dari kode akhir dan identik byte demi byte); bukti perilaku alur penuh (`e2e-alur.sh`, keluarannya `e2e-keluaran.txt`) |
| Aset build | `public/build` **tidak diubah** (diff 0 terhadap `9ad934c`), dan build segar dari `git archive HEAD` menghasilkan berkas identik dengan yang dikomit (bagian 7.2) |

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

Keputusan tinjauan ronde 2 (kode RE dan F = temuan tinjauan; detail ukur di bagian 7.1 dan 7.2):

| Kode | Keputusan |
|---|---|
| R2-1 (RE-2, RE-6) | Satu pernyataan `overflow-wrap:anywhere;word-break:break-word` inline pada tabel pembungkus `wadah`, diwariskan ke seluruh isi (email, judul satu kata, nama, metode, nomor kwitansi, masa akses, URL). Inline, bukan di `<style>`, karena sebagian klien membuang `<style>`. Nomor kwitansi di blok bantuan dibungkus SATU blok sebaris (`display:inline-block`, tanpa `nowrap` dan tanpa ambang panjang; putaran kedua R2E-1, bagian 7.3): selagi muat ia pindah utuh ke baris berikutnya, bila lebih lebar dari baris ia dipecah di tanda hubung. Sel label kartu rincian dan blok bantuan tidak dipecah di tengah kata (R2E-2) |
| R2-2 (RE-4, RE-5) | Nama lembaga di header boleh membungkus (tanpa `nowrap`). Lencana jenis email ("Konfirmasi", "Kwitansi") menjadi **peningkatan layar lebar**: tersembunyi bawaan (`display:none` inline) dan tampil lewat `@media screen and (min-width: 521px)` (semula 481 px; putaran kedua R2E-4: pada 481 sampai sekitar 505 px nama lembaga terbagi dua baris karena lencana). Akibat yang diterima (**pemilik**): klien yang membuang `<style>` tidak menampilkan lencana itu (jenis email tetap terbaca dari eyebrow hero dan judul); Outlook desktop (tanpa media query) mendapat salinan lewat komentar bersyarat `<!--[if mso]>`, jadi lencananya tetap ada di sana. Alasannya terukur: kolom lencana memaksa lebar minimum header sebesar dirinya sendiri dan tidak dapat menyusut tanpa media query |
| R2-3 (RE-5) | Tombol menjadi tabel `width:100%;max-width:260px` dengan tautan berupa blok (tampilan desktop piksel demi piksel sama; VML Outlook 260 px tidak berubah; putaran kedua R2E-3: tabel dibungkus tabel hantu 260 px di komentar bersyarat `mso`, karena mesin Word mengabaikan `max-width`, lihat bagian 7.3, perilaku di Outlook nyata unverified). Bentuk lama (`min-width:172px` ditambah padding) selalu 260 px dan, tanpa `<style>`, melebarkan email menjadi 494 px di layar 375 |
| R2-4 (RE-7) | Pemisah "|" footer berada DI DEPAN tautan berikutnya di dalam satu unit `nowrap`; di HP (<= 480 px) tautan menumpuk satu per baris dan pemisahnya disembunyikan. Pemisah di awal baris hanya terjadi di klien tanpa media query |
| R2-5 (RE-8, F9) | Footer memakai `route('help-center.index')` dan `route('help-center.index', ['article' => 'kebijakan-privasi-trilogika-edutama'])` (URL hasilnya sama dengan sebelumnya). **Tafsiran aturan 7 (pemilik menyetujui lewat PR):** "email baru hanya menaut `classroom.show`, `login`, `password.request`" berlaku untuk tautan ISI email (badan, tombol, kotak cara masuk, lampiran, bantuan). Header dan footer memakai kerangka yang sama dengan footer web: beranda (`url('/')`, pada logo), Pusat Bantuan, artikel Kebijakan Privasi, Tentang Kami (dan tautan sosial bila dinyalakan), tanpa `checkout.show` dan tanpa tautan token; daftar putihnya dikunci `EmailL8KeamananTest`. Catatan: artikel "Kebijakan Privasi" adalah data CMS (slug `kebijakan-privasi-trilogika-edutama` tidak ada di seeder), jadi pastikan artikelnya ada sebelum sakelar dinyalakan. Usul U-E11 (tidak dikerjakan): rute statis `route('privacy')` (`/kebijakan-privasi`) sudah ada dan tidak bergantung pada data CMS; beralih ke sana atau tidak adalah keputusan pemilik |
| R2-6 (RE-9) | Format tanggal pembayaran `d F Y` ("01 Januari 2027") **dipertahankan** agar sama dengan `accessLine()` yang dikunci tes lama. Diterima sebagai nit; mengubahnya ke `j F Y` hanya di `dibayarTeks()` butuh penyesuaian tes teks |
| R2-7 (F2) | Kata CSS yang kebetulan nama kelas utilitas Tailwind ditulis tanpa spasi (`outline:none`, `display:table-cell!important`) di berkas blade email; tes menjaganya (bagian 7.2) |

Usul yang **tidak dikerjakan** (bawaan): U-E1 migrasi 11 view lama ke layout bermerek; U-E2 tautan unduh kwitansi di dasbor (PDF tidak boleh disimpan); U-E3 sunting identitas dari panel admin; U-E6 `Reply-To` support; U-E7 tes piksel; U-E9 logo terang khusus footer; U-E10 tautan WhatsApp berpesan. U-E4 (uji manual klien nyata) dan U-E5 (SPF/DKIM/DMARC) tetap disarankan sebelum sakelar dinyalakan. U-E8 (konfirmasi logo) = G-E12.

## 5. Konfigurasi

`config/email_brand.php`, semua dapat ditimpa lewat `.env` (daftar di `.env.example`): `EMAIL_BRAND_NAMA` (kosong jatuh ke "Trilogika Edutama"), `_TAGLINE`, `_DESKRIPSI`, `_BANTUAN`, `_JAM`, `_ALAMAT` (kosong menyembunyikan barisnya), `_SOSIAL`, `_ASET_URL`. Nilai bawaan disalin dari `components/frontend/footer.blade.php`, layout email lama, dan `tailwind.config.js` (diperiksa tes terhadap sumbernya). Tidak memakai `config('app.name')`. **Prasyarat produksi yang sudah ada:** `APP_URL=https://lms.trilogikaedutama.id`; `AppServiceProvider::forceCanonicalUrl()` membuat URL gambar benar juga dari cron/CLI (terukur: tanpa `localhost`).

## 6. Tes (217 tes baru)

| Berkas | Tes | Menjaga |
|---|---|---|
| `EmailL8AsetTest` | 7 | tiga PNG ada, PNG sah, dimensi tepat, < 20 KB, URL https tanpa localhost, `aset_url` menimpa |
| `EmailL8LintStatisTest` | 87 | aturan lint pada empat bentuk surat (konfirmasi, tanpa lampiran, susulan, paket 40 kelas): HTML < 100 KB, tanpa flex/grid/position/float/script/SVG/font web, `img` beralt+lebar+tinggi, tabel `role=presentation`, semua tautan https atau mailto, `lang=id`, tanpa kata nama kerangka dan kata klaim masa akses, alamat email hanya support dan penerima, huruf >= 12 px (paragraf badan >= 14 px), peningkatan wajib (responsif, mode gelap, VML tombol, pre-header), gaya inline untuk setiap kelas semantik dan padanan mode gelap termasuk Outlook.com, teks polos tanpa tag, 25 pasangan kontras WCAG AA (terendah 5,57:1 pada pasangan yang dihitung ulang di luar tes). **Ronde 2 (+21):** pembungkus kata diwariskan dari tabel pembungkus, data panjang (email 48 karakter, judul 108 huruf, nomor 80 karakter) tidak berada di elemen `nowrap` dan tanpa `min-width` inline, nomor kwitansi satu blok sebaris tanpa `nowrap` dan tanpa ambang panjang, nama header tanpa `nowrap`, lencana tersembunyi bawaan dengan salinan Outlook, tombol fluid 100% sampai 260 px, pemisah footer di depan tautan (dan di tautan sosial), gaya HP `kaki-blok` dan `kaki-sep`, footer memakai `route()` bukan `url()` literal, dan penulisan `outline:none` dan `display:table-cell!important` tanpa spasi beserta bundel CSS yang dikomit bebas aturan turunan email. **Putaran kedua (+15):** nomor kwitansi lima panjang (18, 19, 20, 22, dan 80 karakter) di email konfirmasi dan susulan memakai pembungkus yang sama dan sel nomor kartu tanpa `break-all` (5), semua sel label (`lbl`, `bt-lbl`) memakai pembungkusan normal dan jarak kanan 8 px (4), tabel hantu 260 px untuk tombol (3), sel logo header berpembungkusan normal (4); ambang lencana 521 px menggantikan 481 px di tes yang sudah ada |
| `EmailL8TeksTest` | 39 | kalimat persis (pembuka, lampiran, tanpa lampiran, subjek, susulan), label dan urutan tabel, nominal dan tanggal WIB (lima zona, lintas tengah malam, zona default PHP dan waktu beku tidak berpengaruh), tiga kalimat `accessLine()`, pre-header, paket, nomor `null`, akun lama dan baru, tanpa kata promosi |
| `EmailL8MailableTest` | 31 | lampiran persis (byte, nama, MIME), 10 kasus nama berkas, tanpa PDF nol lampiran, multipart teks+HTML, `Mail::fake` + `hasAttachment`, bukan `ShouldQueue`, `queue()`/`later()`/`serialize()` melempar, tabel `jobs` dan `failed_jobs` kosong, PDF tidak tertulis ke storage maupun temp, properti tidak publik, data view tanpa byte PDF, render nol kueri |
| `EmailL8KeamananTest` | 17 | XSS nama dan judul (HTML, `<title>`, daftar kelas paket), markdown tidak dirender, CRLF dan `Bcc:` tidak menjadi header, `&` apa adanya di teks polos, nama berkas aman, pengatur arah dan UTF-8 tidak sah, tautan hanya dari daftar yang diizinkan (tanpa checkout, tanpa token), tidak ada token reset dan notifikasi reset |
| `EmailL8KontakDanKonfigTest` | 20 | `ADMIN_WHATSAPP` kosong dan terisi (HTML dan teks), format nomor, sosial mati bawaan, nilai kosong menyembunyikan baris, nama dari config bukan `app.name`, bawaan config sama dengan sumbernya di repo |
| `EmailL8TidakMengubahEmailLainTest` | 7 | tanpa `resources/views/vendor`, tanpa kunci `markdown`, view email lama tidak merujuk merek baru, hanya dua templat memakai layout baru, email Markdown pengingat checkout tampil dengan tema bawaan |
| `EmailL8HarnessTest` | 3 | `render-l8.php` jalan (kode keluar 0, 4 surat x HTML/teks/eml), mode `--varian` membuat 16 surat uji tekanan (termasuk nomor 19, 20, dan 22 karakter), dan harness bebas jalur mesin (tes ini memindai SEMUA berkas di `docs/paket-e/harness-l8/`: jangan menulis jalur mesin atau kata scratch di sana) |
| `EmailL8MutasiTest` | 6 | tes pembunuh mutan untuk isi dua email (lencana lunas di hero, judul halaman, nomor di hero susulan, teks pengganti ikon PDF, tautan masuk dan nama berkas di versi teks, format ukuran lampiran): bagian yang lolos dari audit mutasi tahap berikutnya dan sebelumnya tidak dikunci tes mana pun |

Ronde 2: delapan mutasi tangan (memulihkan `word-break` pada tabel pembungkus, `nowrap` pada nama header, `outline: none` dengan spasi, lencana tanpa `display:none`, pemisah footer di belakang tautan, `url('/help-center')` literal, `min-width` pada tombol, dan `nowrap` pada nomor panjang) semuanya menggagalkan tes yang relevan (1 sampai 5 tes per mutasi); layout dan templat dipulihkan dan suite terarah hijau lagi. Putaran kedua: tujuh mutasi tangan (nomor kembali `nowrap`, pembungkusan normal dibuang dari sel label kartu, dari label bantuan, dan dari sel logo, tabel hantu tombol dibuang, ambang lencana kembali 481 px, `break-all` kembali di sel nomor) menggagalkan 7, 3, 4, 4, 3, 4, dan 5 tes; semuanya dipulihkan dan 87 tes lint hijau. Tes statis tidak mengukur lebar sungguhan: itu tugas gerbang Chromium (bagian 7.1).

Tes diperiksa dengan mutasi tangan pada 26 titik (layout, Mailable, DTO, templat, config, aset): satu mutan awal lolos (penggantian satu `[data-ogsc]` tidak tertangkap karena entri lain masih memuat kata itu), lalu ditutup dengan pemeriksaan per kelas semantik; seluruhnya tertangkap sesudahnya. Audit mutasi tahap berikutnya (kode produksi L-8 satu per satu) menemukan enam bagian isi email yang tidak terkunci; ditutup `EmailL8MutasiTest`.

## 7. Bukti tampilan (Chromium 158, Playwright 1.63, Linux)

Dirender dari **kode repo** (`render-l8.php`) lalu diambil `shots.cjs`: 4 surat x 3 tampilan (desktop 700, HP 375, mode gelap) = 12 tampilan, semuanya `scrollWidth` = lebar layar (tanpa luapan mendatar) dan keempat gambar termuat. Dilihat sendiri (PNG dibaca satu per satu): header berlogo rapi, hero dengan lencana centang atau ikon PDF, kartu rincian (di HP label menumpuk di atas nilai), tombol penuh lebar di HP, blok lampiran, blok bantuan, footer; mode gelap tidak menghilangkan logo (cakram putih) maupun ikon PDF (ubin putih). Gambar diblokir: pita marun, nama lembaga, judul, dan tombol tetap terbaca; logo dan lencana tampil sebagai kotak alt. Lembar bukti: `docs/paket-e/bukti-l8-email/` (`konfirmasi-hp-desktop-gelap.jpg` 200.758 byte, `kwitansi-susulan-hp-desktop-gelap.jpg` 132.355, `varian-tanpa-lampiran-dan-paket.jpg` 132.920, `data-panjang-dan-tanpa-style-hp.jpg` 206.266 (baru di ronde 2), `gambar-diblokir.jpg` 22.085; jumlah 694.384 byte, dibuat ulang pada ronde 2 dengan skala 80 persen dan kualitas 42 supaya delapan JPEG folder itu (lima lembar email ditambah tiga JPEG panel admin) tetap kecil; lima lembar email diulang dan dibandingkan dengan `cmp`: identik byte demi byte. Tiga JPEG panel admin dibuat ulang lagi sesudahnya karena label panel berubah (F6, dokumen backend bagian 6), sehingga delapan JPEG itu berjumlah 884.693 byte. Putaran kedua tinjauan ronde 2 mengubah sedikit tampilan kartu rincian (jarak label, pil status), jadi empat dari lima lembar email dibuat ulang lagi (lembar susulan tetap identik byte demi byte; rantai render, tangkapan, dan rakit terbukti deterministik karena kode ronde sebelumnya menghasilkan kelima lembar identik dengan yang dikomit), dan delapan JPEG kini berjumlah 883.679 byte).

Pembanding terhadap mockup rancangan (selisih piksel per tampilan, ambang selisih warna 24 dari 255): kwitansi susulan **identik piksel** di ketiga tampilan; konfirmasi dan konfirmasi tanpa lampiran berbeda hanya 0,12 sampai 0,17 persen piksel, seluruhnya di satu kotak (kotak "Cara masuk ke kelas": kata "Lupa Password?" dan "halaman masuk" kini tautan tebal bergaris bawah, selebihnya tidak bergeser); varian paket berbeda 44 px tinggi karena data contoh repo (kelas ketiga berjudul panjang untuk menguji pembungkusan) tidak sama dengan data mockup.

**Dari pengiriman nyata, bukan data contoh.** Email konfirmasi dengan lampiran, konfirmasi tanpa lampiran, dan kwitansi susulan yang dikirim `e2e-alur.sh` (data dari transaksi sungguhan di DB uji lewat `KonfirmasiPendaftaranBuilder`, dikirim lewat SMTP ke penangkap lokal) dirender ulang di Chromium dan dilihat: tata letaknya sama dengan pratinjau; yang berbeda hanya isi (kelas "Dasar Akuntansi Pajak", `Rp 150.000`, tautan kelas dan alamat pembeli dari data uji, "Dokumen PDF · 1 KB" karena PDF tiruan 817 byte). Keluaran jalan ada di `docs/paket-e/bukti-l8-email/e2e-keluaran.txt`.

**Catatan visual yang diketahui (kosmetik):**

- Pemisah "|" footer yang menggantung di HP (RE-7) **sudah diperbaiki di ronde 2** (bagian 7.1).
- Tanggal memakai hari dua angka: "01 Januari 2027, 06:27 WIB" dan, pada kalimat masa akses, "sampai 01 Januari 2028". Kalimat masa akses berasal dari `accessLine()` yang sudah ada dan terkunci tes lama (`EmailPendaftaranMasaAksesTest`), jadi tidak diubah; format tanggal pembayaran (`d F Y`) sengaja dipertahankan agar konsisten (keputusan R2-6, nit RE-9 diterima).
- Tautan cadangan di bawah tombol (URL panjang) terpotong di tengah kata di HP (`.../le` lalu `arn`); wajar untuk URL tanpa spasi, tidak meluap mendatar.
- Gambar diblokir: logo tampil sebagai teks alt tiga baris di sebelah nama lembaga dan lencana centang sebagai kotak gambar rusak (hero tetap terbaca); sudah tercatat sebagai kelemahan D-E4.
- Tanpa blok `<style>` (Gmail aplikasi untuk akun non-Google) tidak ada media query, jadi kartu rincian tetap dua kolom dan kolom nilai menyempit. Terukur pada putaran kedua (R2-02, R2E-2): sebelum perbaikan, kata label ikut patah di 320 sampai 375 px ("kepesertaa / n", "pembayara / n"); klaim lama "di 375 px tata letaknya normal" keliru. Sesudah perbaikan sel label tidak dipecah (kolom label melebar ke kata terpanjangnya) dan di 360 dan 375 px satu-satunya kata yang terputus antarbaris adalah nomor kwitansi di tanda hubung ("KW-LMS-2027-" lalu "000123", memang titik putus). Di 320 px masih terputus: kata "Terkonfirmasi" di pil status, nominal "Rp 1.250.00 / 0", nomor di tanda hubung, dan judul kelas paket yang sangat panjang: kolom nilai hanya sekitar 84 px, tidak meluap, tetap terbaca. Pemisah "|" footer tampil di awal baris di klien tanpa media query (RE-7). Klien semacam itu di layar selebar 320 px jarang.

Berat HTML terukur dari kode repo (putaran kedua ronde 2; `render-l8.php --varian --aset=https://lms.trilogikaedutama.id/img/email`, KB = 1.000 byte): konfirmasi 30,9 KB, tanpa lampiran 30,9 KB, paket 3 kelas 33,8 KB, susulan 21,3 KB, paket 40 kelas 58,6 KB (batas Gmail 102 KB; sebelum putaran kedua 30,2 / 30,2 / 33,1 / 21,1 / 57,9 KB dengan cara ukur yang sama).

### 7.1 Ronde 2: muat di layar sempit (RE-2, RE-4 sampai RE-8)

Tinjauan ronde 1 mengukur bahwa klaim "scrollWidth = lebar layar pada 12 tampilan" hanya berlaku untuk data contoh yang pendek. Gerbangnya kini ada di harness: `render-l8.php --varian` membuat 16 surat uji tekanan (email 48 dan 90 karakter, judul dan nama 108 huruf tanpa spasi, nomor kwitansi 19, 20, 22, dan 80 karakter, URL kelas panjang, paket 40 kelas, gabungan ekstrem; semua data rekaan, domain `contoh.test`) dan `shots.cjs ... gerbang` mengukur `document.documentElement.scrollWidth` setiap surat pada 320, 360, 375, 414, dan 700 px dalam empat keadaan klien (normal, blok `<style>` dibuang, mode gelap, gambar diblokir): 20 surat x 5 lebar x 4 keadaan = **400 kombinasi** (tabel di bawah: pengukuran ronde 2 pertama pada 320 kombinasi dengan 16 surat). Putaran kedua menambah dua pemeriksaan di gerbang (R2E-5): tepi elemen tidak boleh keluar dari tabel pembungkus `wadah` (scrollWidth hanya melihat lebar dokumen), dan nol kata pendek (<= 24 karakter, dipecah juga di tanda hubung dan garis miring) boleh terputus antarbaris pada keadaan normal, gelap, dan gambar diblokir; pada keadaan tanpa `<style>` yang wajib nol hanya kata di sel label, kata lain (email panjang di kolom nilai) dilaporkan sebagai INFO.

| | Sebelum (kode ronde 1, `12532c2`) | Sesudah |
|---|---|---|
| Kombinasi yang meluap | **230 dari 320** (maksimum 1.115 px) | **0 dari 400** (scrollWidth = lebar layar di semua; tanpa elemen di luar wadah dan tanpa kata pendek terputus, lihat 7.3) |
| Email 34 sampai 48 karakter di 375 px (RE-2) | 380 sampai 496 px | 375 px; alamat pecah di `@` atau di ujung baris |
| Layar 320 px, surat contoh (RE-4) | 331 (susulan) dan 341 (konfirmasi) | 320 |
| Tanpa blok `<style>`, 375 dan 320 px (RE-5) | 494 (konfirmasi) dan 477 (susulan) | 375 dan 320 |
| Judul 108 huruf di 700 px, nomor kwitansi 80 karakter (RE-6) | 1.115 dan 850 px | 700 |
| Footer di HP (RE-7) | "|" di ujung baris pertama | tiga tautan menumpuk, tanpa pemisah; tanpa media query pemisah di depan tautan |

Penyebab yang diukur (bisect per baris tabel dan per elemen): kata tanpa spasi menentukan lebar minimum kolom tabel; nama lembaga dan lencana header `nowrap` (331 px); tombol `min-width:172px` ditambah padding 44 px (260 px) memaksa 494 px tanpa `<style>`; nomor kwitansi `nowrap` di blok bantuan (850 px). Perbaikannya di keputusan R2-1 sampai R2-5. Perbandingan piksel terhadap kode ronde 1: keempat surat contoh di **desktop 700 px (terang dan gelap) identik piksel**; HP berbeda hanya pada footer (tautan menumpuk, +24 px tinggi). Tangkapan yang dilihat satu per satu: HP 375 terang dan gelap, email 48 karakter 375, gabungan ekstrem 320, tanpa `<style>` 320 dan 375, gambar diblokir. Hasil PNG untuk pemilik (di luar repo): `pendaftaran-terkonfirmasi-desktop.png`, `-mobile.png`, `-gelap.png`, `pendaftaran-terkonfirmasi-mobile-email-panjang.png`, `kwitansi-susulan-desktop.png`.

### 7.2 Ronde 2: `public/build` tetap byte-identik (F2)

`tailwind.config.js` memindai semua `resources/views/**/*.blade.php`. Tulisan `outline: none;` di layout email dipungut sebagai kelas utilitas: build segar dari `12532c2` menghasilkan `app-CMwcQkE0.css` (196.522 B, satu aturan mati `.outline`) dan bukan `app-CQH6zvdH.css` (196.493 B) yang dikomit. Perbaikan di ronde 2 menulisnya `outline:none;` dan memeriksa semua kata CSS lain di blade email: perbaikan lencana sempat memunculkan `.table-cell` dari `display: table-cell` (ditulis `display:table-cell!important` sejak awal; perbandingan awal pada salinan kerja sempat berbeda satu aturan itu, terukur, lalu hilang). Bukti dari komit: `git archive HEAD` ke direktori bersih, `cp -al` vendor dan `node_modules` (hasil `npm ci` repo), `storage/framework/views` kosong, `npm run build`, `diff -rq public/build` terhadap isi repo: **identik** (`app-CQH6zvdH.css`). Kontrol negatif pada `12532c2`: berbeda (`app-CMwcQkE0.css`, `manifest.json`). `public/build` tidak dikomit. Tes menjaga penulisannya (bagian 6), dan komentar layout menjelaskan jebakannya tanpa menulis kata yang dipungut pemindai.

### 7.3 Putaran kedua tinjauan ronde 2 (R2E-1 sampai R2E-5, R2-01, R2-02, R2-05, R2-06)

Semua klaim tinjauan diukur ulang dulu pada `aea4895` (ujung cabang sebelum putaran ini) dengan gerbang yang sudah diperluas (bagian 7.1), lalu diperbaiki.

| Temuan | Terukur sebelum | Perbaikan | Terukur sesudah |
|---|---|---|---|
| R2E-1 nomor 19 sampai 22 karakter meluap tanpa `<style>` di 320 px | `scrollWidth` **321** (19 karakter), **330** (20), **348** (22), di email konfirmasi dan susulan; nomor 18 dan 80 karakter muat | Nomor di blok bantuan dibungkus satu blok sebaris (`display:inline-block`), tanpa `nowrap` dan tanpa ambang panjang: selagi muat ia pindah utuh ke baris berikutnya, bila lebih lebar ia dipecah di tanda hubung. Sel nomor kartu rincian kehilangan `word-break:break-all` supaya tanda hubung dipakai lebih dulu | 320 px pada semua varian nomor (18, 19, 20, 22, 80 karakter); nomor tampil "KW-LMS-2027-" lalu "0000123456" di baris berikutnya |
| R2E-2 dan R2-02 kata label patah tanpa `<style>` | "kepesertaa / n" dan "pembayara / n" di 320, 360, dan 375 px pada semua surat berkartu (45 kombinasi gagal pada gerbang baru); klaim L8E "di 375 px normal" keliru | Sel label (kartu rincian dan blok bantuan) memakai `overflow-wrap:normal;word-break:normal` dan jarak kanan 8 px (tanpa jarak, label menempel ke nilai: "pembayaranBank"); pil status memakai `border-radius:14px` dan padding 10 px (sama dengan pil satu baris di desktop, tetapi tidak menjadi elips bila membungkus) | label utuh di semua lebar; di 360 dan 375 px tanpa `<style>` hanya nomor di tanda hubung yang terputus. Di 320 px tetap terputus: pil "Terkonfirmasi", nominal "Rp 1.250.00 / 0", dan kata sangat panjang di kolom nilai sekitar 84 px (diterima, bagian 7 catatan visual). Desktop 700 px: selisih piksel hanya di kotak pil status (2 px lebih sempit) |
| R2E-3 dan R2-01 tabel tombol `width:100%;max-width:260px` di Outlook desktop | tidak dapat diukur di sandbox (tidak ada Outlook): mesin Word mengabaikan `max-width`, sehingga latar marun di belakang VML 260 px berpotensi selebar sel | Tabel hantu 260 px dalam komentar bersyarat `mso` (`<!--[if mso]><table ... width="260"><tr><td><![endif]-->` dan penutupnya) membungkus tabel tombol; klien lain tidak melihatnya (tes menjaga urutannya) | struktur terkunci tes; perilaku di Outlook nyata **unverified** dan masuk uji klien nyata U-E4 |
| R2E-4 teks alt logo patah dan lencana terbagi dua baris 481 sampai 505 px | alt dengan gambar diblokir tampil "Logo / Trilogi / ka / Edutama"; nama lembaga dua baris pada 481 sampai sekitar 505 px (Chromium di sandbox ini: 485 dan 490 px) | Sel logo `overflow-wrap:normal;word-break:normal`; ambang lencana `min-width: 521px` (dulu 481) | alt "Logo / Trilogika / Edutama" (dilihat di tangkapan 375 dan 700 px); nama satu baris di semua lebar 470 sampai 560 px (diukur tiap 5 px, dua surat); lencana tidak tampil sampai 520 px dan tampil dari 521 px |
| R2E-5 gerbang tidak mengukur cukup | hanya `scrollWidth` dokumen; tanpa varian nomor 19 sampai 22 karakter | `shots.cjs ... gerbang`: tambah (a) elemen di luar `wadah`, (b) kata <= 24 karakter terputus antarbaris; `render-l8.php --varian`: tambah `v-nomor-19`, `v-nomor-20`, `v-nomor-22`, `v-susulan-nomor-22` (16 surat uji tekanan, 20 berkas dengan empat contoh) | **400 kombinasi lulus**; pada `aea4895` gerbang yang sama GAGAL: 4 luapan mendatar (321, 330, 348, 348 px) dan 45 kombinasi dengan kata label terputus. Pengukur independen peninjau (`ukur.cjs`): nol luapan, nol elemen di luar wadah, nol sel dengan teks menembus sel |
| R2-05 angka README harness | 883.316 byte (basi) | angka total dihitung ulang dari hasil akhir | 883.679 byte (delapan JPEG), dicocokkan dengan `wc -c` |
| R2-06 domain `kementerian.go.id` di data uji | domain pemerintah sungguhan, di luar daftar putih aturan 3 | diganti `dinas.contoh.test` (panjang karakter sama: 48 dan 90) di `render-l8.php`, `EmailL8LintStatisTest`, dan `EmailL8HarnessTest` | `git grep kementerian` kosong |

Yang **tidak** diubah dan alasannya: nominal `nowrap` (usul R2E-2) diukur meluap di 320 px tanpa `<style>` (nominal 22 px sekitar 106 px di kolom nilai 84 px; kolom label tidak dapat menyusut di bawah kata "Nominal"), jadi nominal tetap boleh membungkus di sana; ukuran huruf nominal tidak diturunkan demi satu kasus tepi. Pemisah footer di awal baris tanpa media query sudah diakui (RE-7). Temuan R2-03 (draf badan PR) dan R2-04 (teks RE-1 dan F1 tidak ada pada berkas temuan; F1 paling mungkin TSU-01, komit `b7be784`) tidak menyangkut isi repo: draf badan PR ditulis ulang dari angka terukur final di luar repo.

## 8. Hasil suite dan satu tes lama yang bertabrakan

Angka suite penuh (`php artisan test`, `env -i`, DB dan storage sendiri) bergerak tiap kali tes ditambah, jadi **angka final di MariaDB dan MySQL 8 tidak dikunci di dokumen ini: angka terukur ada di badan PR**. Yang stabil: dasar `9ad934c` = 7.500 tes lulus. Tes baru paket ini (sisi email 217 tes dalam 9 berkas; sisi backend ada di dokumen backend, bagian 13) terukur lulus semua di MariaDB 10.11.14 dan MySQL 8.0.46.

**`Tests\Feature\Mobile\RapiRapiLangDokumenTest::test_semua_dokumen_html_punya_lang_id_atau_mengikuti_locale_dan_tidak_ada_yang_en`** (`assertCount(16, ...)`) menghitung berkas Blade di `resources/views` yang memuat tag `<html` dan mengunci jumlahnya 16 "supaya dokumen HTML BARU ikut diperiksa (tes ini gagal bila ada layout baru: tambahkan ke daftar sesudah memeriksa lang-nya)". Layout bermerek `emails/layout/brand.blade.php` adalah dokumen HTML lengkap ke-17 (dasar `9ad934c`: tepat 16 berkas; kini 17), sehingga tes itu gagal satu tes. Risiko ini **tidak terukur** pada rancangan (tidak ada di daftar tes lama berisiko). Layout baru memenuhi isi pemeriksaannya (`<html lang="id"`, dijaga `EmailL8LintStatisTest`); yang gagal hanya hitungan.

**Keputusan (TSU-01): diterapkan sebagai komit TERSENDIRI.** Satu angka diubah, `assertCount(16)` menjadi `assertCount(17)`, sesuai petunjuk pada pesan galat tes itu sendiri; asersi lain tidak disentuh. Terukur: seluruh `RapiRapiLangDokumenTest` lulus, 12 tes, 245 asersi, di MariaDB dan MySQL 8.

- Ini **SATU-SATUNYA perubahan pada tes lama** di PR ini (`git diff --name-status 9ad934c...HEAD -- tests` berstatus `A` untuk semua berkas kecuali satu berkas itu, `M`).
- Ini **deviasi atas aturan "tes lama tidak diubah"**; dicatat di badan PR dan di dokumen backend (bagian 11) agar pemilik menyetujuinya.
- **Dapat dibuang dengan `git revert`** atas komit itu bila pemilik menolak. Akibatnya tes itu kembali merah satu tes (CI merah) sampai ada jalan lain.
- Jalan lain yang **tidak dipilih**: menyamarkan tag `<html` di layout supaya tidak terhitung, karena meniadakan pagar yang memang dirancang menangkap dokumen HTML baru.

**Catatan yang diterima (ronde 2):** keterbatasan TSU-08 ("Kirim ulang email" hanya mengirim kwitansi sesudah `KIRIM_TIDAK_PASTI` pada email gabungan) sengaja dibiarkan dan didokumentasikan di dokumen backend (bagian 6 dan 11); tautan footer dan header adalah tafsiran aturan 7 (keputusan R2-5); format tanggal `d F Y` nit yang diterima (R2-6).

## 9. Tidak terverifikasi (unverified)

- Gmail (web, Android, iOS), Outlook desktop (mesin Word, VML tombol), Outlook.com (`data-ogsc`/`data-ogsb`), Apple Mail terang dan gelap, dan pembalikan warna paksa klien: tidak ada akses klien nyata dan tidak ada Litmus/Email on Acid. Pembungkusan baris klien nyata bisa sedikit berbeda dari Chromium (font cadangan Linux). Disarankan uji manual di akun uji staging sebelum sakelar dinyalakan (U-E4).
- SPF, DKIM, DMARC, nama pengirim produksi, dan pengiriman SMTP produksi.
- PHP 8.2 nyata: sandbox hanya PHP 8.3.6. Kode tidak memakai fitur 8.3 (diperiksa dengan `grep`: tanpa konstanta kelas bertipe, `#[\Override]`, `json_validate`, `Randomizer`, `mb_str_pad`), tetapi tidak dijalankan di 8.2.
- Kwitansi PDF sungguhan dari FMS: semua PDF di tes email dan di `e2e-alur.sh` adalah tiruan (PDF kecil sah buatan FMS tiruan harness).
- Perilaku klien nyata untuk perbaikan ronde 2: gerbang lebar hanya di Chromium. `overflow-wrap:anywhere`, `word-break:break-word`, `display:none` yang ditimpa media query `min-width: 521px`, tabel tombol `max-width:260px`, dan `display:inline-block` pada nomor kwitansi belum dicoba di Gmail (web dan aplikasi, termasuk akun non-Google yang membuang `<style>`), Outlook (salinan lencana lewat komentar bersyarat `[if mso]`), atau Apple Mail; Outlook desktop mengabaikan `word-break`, jadi teks tanpa spasi yang sangat panjang dapat tetap melebarkan kolom di sana.
- Tombol di Outlook desktop (mesin Word): tabel hantu 260 px dalam komentar bersyarat `mso` (putaran kedua R2E-3) hanya terkunci strukturnya oleh tes; apakah latar marun di belakang VML kini tepat 260 px **unverified** (tidak ada Outlook atau Litmus di sandbox). Begitu pula `display:inline-block` pada nomor kwitansi (Outlook mengabaikannya dan memperlakukannya sebagai teks biasa).
- Pengiriman nyata hanya terbukti ke penangkap SMTP lokal (`e2e-alur.sh`): transport SMTP Symfony sungguhan, bukan Exim cPanel, bukan kotak masuk Gmail, Outlook, atau Apple Mail.
