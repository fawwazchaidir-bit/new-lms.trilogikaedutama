# Harness L-16b, bagian B: materi teks dan tugas di HP

Harness Chromium (Playwright, emulasi sentuh) untuk butir 4.2 (materi teks) dan 4.3 (tugas harian dan Tugas Akhir) L-16b. Mengukur angka sungguhan dan mencetaknya, bukan hanya lulus/gagal.
Bagian A (viewer PDF) punya harness sendiri: lihat `README-pdf.md` dan `e2e-pdf.cjs` di folder yang sama.
**Hanya untuk mesin lokal dengan database khusus uji (`APP_ENV=local`).** Jangan dijalankan terhadap produksi atau staging.

Batas yang jujur: ini Chromium, bukan Safari iOS dan bukan HP fisik. Yang **tidak terbukti** di sini: pemilih berkas iPhone/Android sungguhan (menawarkan kamera atau galeri,
dan apakah Safari mengirim JPEG atau HEIC untuk foto iPhone), kecepatan unggah dan jaringan seluler nyata (hanya `Network.emulateNetworkConditions`), geser jari nyata (hanya
`Input.dispatchTouchEvent`), dan `php.ini` produksi. HEIC di sini **sintetis** (kepala `ftypheic` saja), bukan foto iPhone asli. Font, YouTube, Google, dan Meta diblokir.
Pengujian di perangkat nyata tetap wajib (instruksi L-16, bagian 9).

## Berkas

| Berkas | Fungsi |
|---|---|
| `seed-l16b.php` | Data uji: kursus `kursus-uji-l16b` (materi teks lebar + tugas harian + Tugas Akhir aktif), kursus kedua `kursus-uji-l16b-struktur` (satu materi teks berisi tabel yang bersebelahan dengan h2/h3/h4/hr, tabel pertama dan terakhir artikel, serta tabel di dalam blockquote dan butir daftar), dan delapan peserta `uji-b16-*@trilogika.id` dengan progres dan pengumpulan yang pas. Menjalankannya ulang MENGEMBALIKAN semua peserta ke keadaan awal |
| `make-pdf.php` | Pembuat PDF uji (PHP murni; dari bagian A). Dipakai `seed-l16b.php` untuk soal dan contoh jawaban |
| `make-uploads.py` | Pembuat berkas unggah uji: foto JPG/PNG di sekitar batas 10 MB (6 MB, 10 MB pas, 10 MB + 1 byte, 11 MB, 13 MB), PDF 4/6 MB, ZIP, dan berkas yang HARUS ditolak (SVG, GIF, HTML, PHP, PHP bernama `.jpg`, HEIC sintetis). Butuh Pillow dan numpy. Hasil (puluhan MB) tidak dikomit |
| `e2e.cjs` | Suite `teks`, `struktur`, `tugas`, `akhir`, `instruktur`, `desktop`, `shots`, `bukti`. Memakai `../harness-l16a/lib.cjs` (login, konteks, pemblokiran jaringan luar) |
| `bukti.cjs` | Tangkapan layar BUKTI sebelum/sesudah untuk dokumen dan PR (bukan pemeriksaan lulus/gagal): PDF 30 halaman (awal, setelah geser, 29 geser sampai halaman 30 dan kembali, ketuk dua kali, geser pada zoom, cubit, Layar penuh, diputar miring, tombol Kembali), materi teks (tabel, tabel digulir, tautan panjang, ukuran pembungkus luar), tugas harian (zona, foto dipilih, galat jenis dan ukuran, kemajuan), Tugas Akhir. `--awalan sebelum` dipakai terhadap server kode dasar (adegan yang hanya ada sesudahnya dilewati); `--adegan pdf,teks,tugas,akhir`. Keluaran: PNG 1x dan `catatan.json` (angka yang diukur) |
| `rakit-bukti.py` | Merakit PNG `bukti.cjs` (dan tangkapan `shots` desktop) menjadi gambar gabungan JPEG berjudul merah (sebelum) dan hijau (sesudah), tiap berkas <= 150 kB. Butuh Pillow |
| `ringkas-audit.py` | Meringkas dua `audit.json` (audit HP L-16: sebelum dan sesudah) menjadi `audit-ringkas.json` dan menghitung syarat lulus instruksi bagian 9 butir 2 (`docW` <= lebar layar, `clip` = 0, `inp<16` = 0 di bawah 1024 px, tanpa galat JS) |

## Persiapan dan menjalankan

```bash
export SANDI_UJI="$(openssl rand -hex 12)"        # acak, tidak disimpan di repo; kata sandi semua akun uji
export SEED_USER_PASSWORD="$SANDI_UJI"
# lingkungan database uji LOKAL (mis. DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=<db sementara> APP_ENV=local ...). Klien `mysql` harus ada (e2e membaca hasil dari DB).
php artisan migrate && php artisan db:seed         # database lokal kosong
php docs/paket-e/harness-l16b/seed-l16b.php . --urls=/tmp/l16b-urls.json
python3 docs/paket-e/harness-l16b/make-uploads.py /tmp/l16b-uploads
php artisan storage:link                            # gambar lebar materi teks disajikan dari /storage/uji-l16b/
# server uji dengan batas unggah seperti produksi (artisan serve tidak meneruskan opsi -d; ini perintah yang sama dengan yang dijalankannya):
(cd public && PHP_CLI_SERVER_WORKERS=6 php -d variables_order=EGPCS -d upload_max_filesize=12M -d post_max_size=16M -d memory_limit=512M -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) &

node docs/paket-e/harness-l16b/e2e.cjs http://127.0.0.1:8000 --urls /tmp/l16b-urls.json --uploads /tmp/l16b-uploads --app . --out /tmp/l16b-bukti          # semua suite pemeriksaan (sekitar 5 menit)
node docs/paket-e/harness-l16b/e2e.cjs http://127.0.0.1:8000 --urls /tmp/l16b-urls.json --uploads /tmp/l16b-uploads --app . --suite teks --verbose
```

Penting: server uji harus memakai `upload_max_filesize` >= 12M dan `post_max_size` >= 16M (sama dengan syarat produksi); batas bawaan `php -S` (2M/8M) membuat foto 10 MB gagal pada tahap unggahan sementara.
Playwright harus dapat di-`require` (mis. `NODE_PATH` ke pemasangan global). Aplikasi harus memakai bundel Vite (`public/build`). Kode keluar 1 bila ada pemeriksaan gagal; `hasil.json` dan tangkapan layar ditulis ke `--out`.
Suite yang mengubah data memanggil `seed-l16b.php` (butuh `--app`, `SANDI_UJI`, dan lingkungan DB yang sama dengan server) di antara adegan.

## Apa yang diperiksa

| Suite | Ukuran | Pemeriksaan (angka diukur) |
|---|---|---|
| `teks` | 320x568, 360x640, 390x844, 640x360 (+ 1440x900, 1280x800, 1024x768) | halaman tidak bergeser ke samping (`scrollWidth` dokumen = lebar layar, `scrollX` tetap 0); pembungkus luar L-16a tidak menggulir; prose 16 px / 28 px; tiap `<table>` dibungkus tepat satu `div.tabel-gulir` yang menggulir di dalam (overflow-x: auto), dapat difokus, berperan region, dan berlabel; geser jari DI atas tabel menggulirkan tabel (halaman tidak bergeser); tautan dan kata panjang tidak meluap (`overflow-wrap: anywhere`) dan sel tabel TIDAK memakainya; blok kode menggulir sendiri dan dapat difokus; contoh kode berisi teks `<table>` tidak dibungkus; gambar 1600 px mengikuti kolom; tidak ada elemen di luar wadah gulir yang melewati tepi kanan; tanpa galat JS baru. Desktop: wadah `display: contents`, tanpa `tabindex`/`role`/`aria-label`, prose 18 px / 32 px |
| `struktur` | 1440x900, 1280x800, 1024x768 (margin) dan 360x640, 320x568 (sel) | Kursus kedua. Desktop: tabel sesudah h2/h3/h4/hr bermargin atas 0 dan jaraknya = margin bawah judul (aturan `h3 + *` typography tetap berlaku walau tabel kini anak pembungkus); tabel sesudah paragraf tetap bermargin atas; tabel anak pertama artikel margin atas 0 dan anak terakhir margin bawah 0; pembungkus `display: contents`. HP: tabel 8 kolom di dalam blockquote dan butir daftar TIDAK mewarisi `overflow-wrap: anywhere` dari leluhur (sel `normal`, >= 60 px), jadi tabel lebih lebar daripada wadahnya dan menggulir alih-alih menyusut |
| `tugas` | 390x844, 360x640, 320x568 | zona unggah >= 48 px dan terbuka lewat ketukan (pemilih satu berkas); `accept` memuat `.jpg,.jpeg,.png,image/jpeg,image/png`, tanpa `capture`; teks bantu persis; JPG: kartu nama + ukuran + pratinjau (naturalWidth 1200) + "siap dikirim", tersimpan `lesson_submissions/<hash>.jpg` (`image/jpeg`, disk privat, bukan publik) dan dapat diunduh peserta; PNG; foto 11 MB, 10 MB + 1 byte, 13 MB, SVG, GIF, HTML, PHP, HEIC ditolak DI BROWSER tanpa permintaan unggah; PDF 6 MB dan foto tepat 10 MB lolos browser dan server; nama tanpa ekstensi tetapi bertipe JPEG diterima; berkas menyamar lolos pemeriksaan nama lalu ditolak server dari isinya dan tidak tersimpan; A valid lalu B ditolak: A tetap dan terkirim; berkas menyamar yang ditolak server: kartu menyatakan "ditolak" (bukan "siap dikirim") dan tanpa pratinjau rusak; **berkas lain dipilih saat unggahan berjalan ditolak dengan pesan** (kartu tetap berkas pertama, satu permintaan unggah, yang tersimpan berkas pertama); **putus koneksi di tengah unggahan**: tanpa alarm palsu pada 3 detik pertama, pesan "tampak macet" sesudah 25 detik tanpa kemajuan, Batalkan membersihkannya; **HEIC yang namanya sudah `.jpg` tetapi bertipe `image/heic`** ditolak di browser; **nama berkas 174 karakter dan 100 huruf beraksen (204 byte) ditolak di browser** (nama 144 karakter lolos); pratinjau dicabut (`revokeObjectURL`) saat berkas diganti; input unggah bernama aksesibel "Pilih berkas tugas" dan zona berbingkai fokus; bilah kemajuan nyata (jaringan dibatasi): >= 4 nilai, naik monoton ke 100, tombol Kirim nonaktif selama unggah, Batalkan >= 44 px; Batalkan mengosongkan kartu; unggah ulang dengan foto; tugas dinilai tanpa formulir; "Unduh Berkas" 44 px; nama berkas panjang dipotong di 320 px |
| `akhir` | 390x844, 1440x900 | tampilan idle Tugas Akhir tidak berubah (accept, teks bantu, tanpa `capture`); 11 MB ditolak di browser; JPG dengan pratinjau; seret-lepas SVG ditolak oleh pemeriksaan yang sama; PowerPoint tetap diterima; PDF 4 MB dan foto JPG terkirim dan tersimpan privat; tautan berkas terakhir >= 44 px |
| `instruktur` | 1440x900 | peserta mengirim foto; instruktur pemilik kursus mengunduh dengan nama aslinya dan isi utuh; instruktur kursus lain mendapat 403; admin dapat mengunduh |
| `desktop` | 1440x900, 1280x800, 1024x768 | zona unggah desktop, accept, teks bantu baru, tombol Kirim tidak selebar form, kartu dan pratinjau tampil juga di desktop; Tugas Akhir: zona dan accept lama, tanpa kartu saat idle |
| `shots` | 1440x900, 1280x800, 1024x768 | tangkapan `teks`, `teks_struktur` (kursus kedua: tabel di samping h2/h3/h4/hr), `tugas`, `tugas_dipilih`, `tugas_foto_dipilih`, `akhir_dipilih` (berkas dipilih, sebelum kirim: kartu berkas baru, selisih disengaja), `tugas_pending`, `tugas_pending_form`, `tugas_graded`, `akhir`, `akhir_form`, `akhir_pending`, `akhir_graded` ke `<out>/desktop/<ukuran>/<adegan>.png`, masing-masing dalam dua varian: layar biasa dan **layar sangat tinggi** (`.tinggi.png`, 3400 px; dari 1024 px halaman kelas terkunci dan isinya menggulir di dalam kolom, jadi tangkapan halaman penuh biasa hanya memuat layar pertama) |
| `bukti` | 390x844, 1440x900 | JPEG kecil untuk dokumen/PR: `--awalan sebelum|sesudah` |

### Desktop sebelum vs sesudah (nol piksel kecuali yang disengaja)

Jalankan suite `shots` terhadap server SEBELUM (checkout dasar `15fe595`, DB dan storage yang sama; mis. `git archive 15fe595` ke direktori lain dengan `vendor` dan `node_modules`) dan SESUDAH,
lalu bandingkan dengan `docs/paket-e/harness-l16c/pixdiff.py` (toleransi 0). Pada L-16b hasilnya: seluruh adegan identik kecuali `tugas` (tugas kosong) dan `tugas_pending_form`
(akordeon unggah ulang), karena teks bantu unggah baru menambah satu baris. Satu selisih kecil (142 piksel, selisih maksimum 7 dari 765) pada `tugas_pending.tinggi.png` 1024x768 adalah derau antarlari:
dua tangkapan SEBELUM dari kode yang sama juga berbeda di kotak yang sama.

## Bukti sebelum dan sesudah (gambar gabungan)

`bukti.cjs` dijalankan DUA kali, SERIAL (adegan tugas dan akhir mengubah data; skrip memanggil `seed-l16b.php` di awal dan akhir): terhadap server SEBELUM (`git archive 15fe595` + `vendor` + `node_modules`, DB dan storage yang SAMA) dengan `--awalan sebelum`, lalu terhadap server SESUDAH dengan `--awalan sesudah`. Contoh dan perintah lengkapnya ada di dokumen `L16B-PDF-MATERI-TUGAS-HP.md`, bagian 12.4. Hasilnya dirakit `rakit-bukti.py` menjadi JPEG di `docs/paket-e/bukti-l16b/`.
Batas yang jujur: Chromium dengan sentuhan sintetis, bukan HP fisik; adegan "tabel digulir" menggulir wadah lewat JavaScript, bukan geser jari.
