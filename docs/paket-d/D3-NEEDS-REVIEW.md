# D3 — Transaksi "perlu tinjauan" (needs_review): panduan untuk pemilik

Bahasa sederhana, untuk Anda sebagai pemilik. Tidak ada angka produksi di sini: yang belum diketahui (apakah ada pembayaran yang tidak tercatat) hanya bisa dijawab dari dasbor Midtrans dan perintah `transactions:reconcile` di bawah.

## Singkatnya

- Setiap kali peserta memasang atau melepas kode promo di halaman pembayaran, **nomor transaksinya berganti** (karena nominalnya berubah dan Midtrans butuh nomor baru). Sebelum perbaikan ini, kalau peserta kemudian membayar lewat **tab atau tombol bayar yang lama**, Midtrans mengabari LMS dengan nomor lama, LMS menjawab "tidak ditemukan", dan peserta **sudah membayar tetapi tidak mendapat akses**.
- Sekarang LMS menyimpan **semua nomor yang pernah dipakai** sebuah transaksi beserta nominalnya saat nomor itu dibuat. Pembayaran lewat nomor lama dikenali, dicocokkan dengan nominalnya, lalu diproses lewat jalur yang sama dengan pembayaran biasa (akses diberikan **sekali**, kuota promo dipakai **sekali**, email terkirim **sekali**, walau Midtrans mengirim kabar berkali-kali).
- Bila ada yang **janggal** (nominal tidak cocok, atau uang masuk dua kali), LMS **tidak memberi akses otomatis**; transaksi diberi tanda **"Perlu tinjauan"** supaya Anda yang memutuskan. Itulah arti `needs_review`.

## Kapan sebuah transaksi diberi tanda "Perlu tinjauan"

| Situasi | Contoh | Akses otomatis? | Yang Anda lihat |
|---|---|---|---|
| **Nominal tidak cocok.** Midtrans melaporkan nomor lama lunas dengan nominal yang **berbeda** dari nominal yang tercatat saat nomor itu dibuat | Nomor lama dibuat Rp 150.000, tetapi Midtrans mencatat lunas Rp 100.000 | **Tidak.** Status tetap Pending | Tanda merah di daftar Pembayaran + catatan di Detail |
| **Pembayaran ganda.** Transaksi sudah lunas lewat satu nomor, lalu nomor lain dari transaksi yang sama **juga** lunas di Midtrans | Peserta membayar lewat tab lama, lalu membayar lagi lewat tab baru | Akses sudah ada dari pembayaran pertama; **tidak ada akses, email, atau kuota promo ganda** | Tanda merah + catatan (uang masuk dua kali) |
| **Kuota promo terlampaui.** Peserta memasang lalu melepas promo (slot kuota dibebaskan), tetapi token berdiskonnya masih hidup; peserta lain mengambil slot terakhir; lalu token berdiskon itu dibayar | Promo `max_uses` = 1, sudah dipakai peserta lain, lalu nomor lama berdiskon milik peserta ini lunas Rp 135.000 | **Ya**, akses tetap diberikan (uang sudah masuk, pembayaran sah tidak ditolak); pemakaian promo tercatat apa adanya (jadi melebihi batas) | Tanda merah + catatan "Kuota promo ... terlampaui" |

Kasus langka ketiga: Midtrans melaporkan "lunas" untuk nomor lama yang dulunya **transaksi gratis** (promo 100%, nominal Rp 0). Midtrans tidak pernah menerbitkan pembayaran bernilai 0, jadi ini janggal dan diperlakukan seperti nominal tidak cocok (tanpa akses, ditinjau).

Yang **bukan** alasan tinjauan: kabar "kedaluwarsa", "dibatalkan", atau "ditolak" untuk nomor **lama**. Itu diabaikan (dicatat di log saja) dan **tidak mengubah** transaksinya, karena transaksi itu mungkin sudah dibayar lewat nomor baru atau masih menunggu nomor barunya. Nomor aktif yang kedaluwarsa tetap bekerja seperti biasa (tidak ada perubahan).

## Jawaban untuk "apa yang terjadi bila nominal tidak cocok?"

1. Webhook dijawab sukses ke Midtrans (supaya tidak diulang-ulang), **tanpa akses**, tanpa email, tanpa pemakaian promo.
2. Transaksi diberi tanda dan catatan (nomor lama, nominal yang dibayar, nominal yang seharusnya); log `critical` ditulis dengan **nomor transaksi saja** (tanpa nama/email).
3. Transaksi **tetap Pending dan tidak dibuang**: tidak ikut kedaluwarsa otomatis setelah 24 jam (juga tidak diubah oleh kabar kedaluwarsa/batal dari Midtrans), tidak bisa dihapus lewat panel admin, tidak bisa diubah promonya, dan peserta **tidak bisa membuat transaksi baru** untuk kursus yang sama maupun membayar ulang (halaman pembayarannya menampilkan "sedang ditinjau"). Ini mencegah pembayaran dobel.
4. Anda memutuskan (tabel di bawah).

## Cara melihatnya

- **Panel admin → Pembayaran:** bila ada, muncul **banner merah** "N transaksi perlu tinjauan" (klik untuk menyaring), lencana **"Perlu tinjauan"** di baris, dan pilihan filter **"Perlu tinjauan"**. Klik ikon mata (Detail) untuk melihat **catatan** dan **Riwayat kode** (semua nomor/order ID yang pernah dipakai transaksi itu, nominalnya, mana yang aktif, mana yang melunasi). **Kotak pencarian juga mencari nomor lama**: tempel order ID dari dasbor Midtrans (aktif maupun yang sudah diganti promo) dan transaksinya muncul.
- **Perintah (dijalankan Anda, dry-run dulu):** `php artisan transactions:reconcile` (lihat bagian terakhir).
- **Tombol "Sync Midtrans" di baris transaksi:** menanyakan nomor aktif ke Midtrans, lalu juga nomor lama yang belum diproses. Bila nomor aktif belum dikenal Midtrans (umum sesudah promo dipasang), **nomor lama diperiksa lebih dulu** sebelum transaksi dianggap kedaluwarsa: nomor lama yang lunas melunasi transaksi (atau menandainya "Perlu tinjauan" bila nominal beda/ganda), dan bila Midtrans tidak menjawab dengan jelas untuk nomor lama (galat, timeout, batas laju) **atau** menjawab dengan status yang bukan "tidak dibayar" (pengembalian dana/refund, chargeback, authorize, atau status yang tidak dikenal; uang bisa saja pernah masuk, jadi statusnya dianggap **tidak pasti**) transaksi **tidak** dikedaluwarsakan dan muncul peringatan "tidak bisa memastikan, coba lagi atau periksa dasbor Midtrans". Hanya bila semua nomor lama terkonfirmasi tidak pernah dibayar (tidak dikenal Midtrans, atau berstatus expire/cancel/deny/failure/pending), transaksi pending ditandai expired seperti biasa; perubahan itu hanya berlaku bila transaksi masih pending dan tidak bertanda tinjauan saat disimpan, jadi pelunasan dari webhook yang masuk bersamaan tidak tertimpa.

## Yang perlu Anda putuskan

| Situasi | Pertanyaan | Keputusan yang masuk akal |
|---|---|---|
| Nominal tidak cocok | Berapa yang benar-benar masuk (cek dasbor Midtrans, cari order ID di catatan)? Apakah pembeli berhak atas akses? | **Beri akses** bila nominalnya wajar dan Anda menerimanya; **atau kembalikan dana** lewat dasbor Midtrans bila tidak |
| Pembayaran ganda | Pembayaran mana yang dikembalikan? | **Kembalikan dana pembayaran kedua** di dasbor Midtrans (LMS tidak mengembalikan dana) |
| Kuota promo terlampaui | Apakah pelampauan itu dapat diterima? | Biasanya **terima**: peserta sudah membayar sah. Bila tidak ingin kuota terlampaui lagi, naikkan batas promo atau nonaktifkannya; lalu **"Tandai selesai ditinjau"** |

## Cara memberi akses manual (panel admin yang sudah ada)

1. **Pembayaran** → cari transaksinya → ikon **pensil** ("Ubah Status").
2. Pilih **"Lunas (akan otomatis enroll user)"**. Isi **Catatan** dengan fakta singkat (mis. "Bukti Midtrans: order ID …, dibayar Rp 100.000, diterima"). Simpan.
3. Sistem mendaftarkan peserta, mengirim email invoice/pendaftaran, dan mencatat pemakaian promo **sekali**, lewat jalur yang sama dengan pembayaran biasa. Catatan: nominal yang tercatat di transaksi adalah nominal tagihan saat ini, bukan nominal yang benar-benar dibayar; sebutkan nominal sebenarnya di Catatan.
4. Buka **Detail** → **"Tandai selesai ditinjau"** (tanda dilepas, catatan tetap tersimpan). Mengubah status saja **tidak** melepas tanda; ini disengaja supaya tidak ada yang terlewat.

Bila memutuskan **tidak memberi akses**: kembalikan dana di Midtrans, ubah status ke **Dibatalkan** (atau biarkan), lalu **"Tandai selesai ditinjau"**. Setelah ditandai selesai, transaksi pending lama mengikuti aturan biasa (kedaluwarsa setelah 24 jam, bisa dihapus).

## Memakai `transactions:reconcile` (membantu menjawab "apakah 33 transaksi pending benar-benar belum dibayar?")

Perintah ini **dijalankan oleh Anda**, **dry-run dulu** (bawaan; hanya membaca, tidak mengubah apa pun, tidak mencetak nama/email):

```bash
php artisan transactions:reconcile
```

Ia menanyakan ke Midtrans (sumber yang benar) tiap transaksi **pending** berumur ≤ 60 hari (nominal > 0) **beserta kode lama yang tercatat dan belum diproses** (baris bertanda `(lama)`; token lama masih bisa dibayar), lalu mencetak tabel: kode transaksi, nominal LMS (yang ditagih Snap, rupiah bulat), status Midtrans, nominal Midtrans, selisih, dan hasil. Baris header menyebut mode (**PRODUCTION** atau **SANDBOX**); pastikan sesuai. Hasil per baris:

| Hasil | Artinya | Tindakan |
|---|---|---|
| `lunas-cocok` | Midtrans: lunas, nominal **sama** | Aman diterapkan otomatis (lihat `--execute` di bawah) |
| `lunas-selisih` | Midtrans: lunas, nominal **beda** | **Tinjau manual.** Tidak pernah diterapkan otomatis |
| `lunas-ganda` | Lebih dari satu kode dari transaksi yang sama lunas | **Tinjau manual** (uang masuk dua kali) |
| `masih-pending` | Order ada di Midtrans (mis. nomor VA dibuat) tetapi belum dibayar | Tunggu; tidak ada tindakan |
| `ditutup` | Kedaluwarsa/dibatalkan/ditolak di Midtrans | Tidak ada tindakan |
| `tidak-ditemukan` | Midtrans **tidak mengenal kode ini**: tidak ada pembayaran untuk kode ini (biasanya peserta tidak pernah memilih cara bayar). Ini **bukan** bukti bahwa transaksinya tidak pernah dibayar: lihat keterbatasan 1 dan 2 | Bila transaksi itu pernah memakai promo sebelum rilis, cek dasbor Midtrans |
| `galat` | Gagal bertanya (jaringan, kunci salah, dsb.) | Ulangi nanti; periksa kunci server dan mode |

Di akhir ada ringkasan jumlah per hasil dan total nominalnya, jumlah transaksi gratis yang dilewati, dan **Catatan** keterbatasan (kode yang diganti sebelum rilis tidak bisa ditanyakan).

Contoh keluaran (**data sintetis** dan Midtrans palsu; bukan data produksi):

```
Rekonsiliasi transaksi pending LMS dengan Midtrans
Mode Midtrans : SANDBOX (api.sandbox.midtrans.com)
Mode jalankan : DRY-RUN (hanya membaca; tidak ada perubahan data)
Cakupan       : pending dibuat <= 60 hari terakhir, nominal > 0, maksimal 100 transaksi per jalankan
Kode lama     : IKUT diperiksa (kode yang pernah dipakai transaksi dan belum diproses; ditandai "(lama)")

+--------------------------------+-------------+-----------------------------+------------------+---------+-----------------+
| Kode transaksi                 | Nominal LMS | Status Midtrans             | Nominal Midtrans | Selisih | Hasil           |
+--------------------------------+-------------+-----------------------------+------------------+---------+-----------------+
| TRX-01M9QFGGZMQ66BDX609B070YD1 | 150.000     | settlement                  | 150.000          | 0       | lunas-cocok     |
| TRX-01M9QFGGZNX99NK6H3DJPG07BB | 135.000     | pending                     | 135.000          | 0       | masih-pending   |
| TRX-01M9QFGGZNX99NK6H3DJPG07BC | 150.000     | tidak ditemukan di Midtrans | -                | -       | tidak-ditemukan |
| BDL-01M9QFGGZPA7WPHPE9F8Q91D4R | 250.000     | settlement                  | 200.000          | -50.000 | lunas-selisih   |
+--------------------------------+-------------+-----------------------------+------------------+---------+-----------------+

Ringkasan
  Diperiksa       : 4 (dari 4 transaksi pending)
  lunas-cocok     : 1 transaksi, Rp 150.000  (lunas di Midtrans, nominal sama)
  lunas-selisih   : 1 transaksi, Rp 250.000  (lunas di Midtrans, nominal BEDA: tinjau manual)
  masih-pending   : 1 transaksi, Rp 135.000  (order ada, belum dibayar)
  tidak-ditemukan : 1 transaksi, Rp 150.000  (Midtrans tidak mengenal kode ini: tidak ada pembayaran untuk kode ini)
  Dilewati        : 1 transaksi gratis (nominal 0: tidak ada order di Midtrans)

Catatan
  - Kode yang sudah diganti (pasang/lepas promo) SEBELUM migrasi transaction_codes tidak tersimpan di mana pun, jadi tidak bisa ditanyakan di sini. Untuk transaksi pending yang pernah memakai promo, periksa juga dasbor Midtrans (Transactions, saring Settlement) bila hasilnya `tidak-ditemukan`.

Ada transaksi yang lunas di Midtrans dengan nominal sama. Setelah tabel di atas diperiksa, terapkan HANYA baris itu dengan: php artisan transactions:reconcile --execute --yes
```

Setelah tabel diperiksa dan Anda setuju, **hanya** baris `lunas-cocok` dapat diterapkan:

```bash
php artisan transactions:reconcile --execute --yes
```

Kedua opsi **wajib** (tanpa `--yes`, perintah menolak dan tidak mengubah apa pun). Penerapan memakai jalur pembayaran yang sama (akses, kuota promo, email sekali; aman diulang). Selain `lunas-cocok`, perintah **hanya melaporkan**. Opsi lain: `--limit=100` (batas transaksi per jalankan; bila masih ada sisa, dicetak `--after-id=…` untuk lanjutannya), `--days=60`, `--delay-ms=250` (jeda antar panggilan agar tidak kena batas laju Midtrans), `--active-only` (HANYA kode aktif; nomor lama tidak ditanyakan dan keluaran menyebut berapa yang dilewati; lihat keterbatasan). Bila Midtrans membatasi laju (HTTP 429) atau gagal berturut-turut, perintah berhenti dengan rapi dan mencetak cara melanjutkan.

## Keterbatasan yang jujur

1. **Nomor lama yang sudah terlanjur diganti SEBELUM rilis ini tidak tersimpan di mana pun.** Buku kode baru hanya mengenal nomor aktif pada saat migrasi dan semua nomor sesudahnya. Pembayaran lewat nomor lama yang terbit **sebelum** rilis hanya bisa dilacak lewat **dasbor Midtrans**: buka Transactions, saring **Settlement**, lalu cari order ID yang **tidak ada** di tabel `transactions` LMS. Jejak kedua yang mungkin ada: bila Payment Notification URL Midtrans benar, setiap kabar untuk nomor tak dikenal dicatat di `storage/logs/laravel.log` dengan teks `Midtrans webhook: transaksi tidak ditemukan` beserta `order_id`-nya (`grep "transaksi tidak ditemukan" storage/logs/laravel.log`); **tidak adanya** baris itu tidak membuktikan tidak ada pembayaran (bisa saja kabarnya memang tidak pernah sampai). Kolom `raw_response` tidak membantu karena kabar nomor lama dulu ditolak sebelum disimpan.
2. **`transactions:reconcile` memeriksa nomor aktif dan nomor lama yang tercatat sesudah rilis** (bawaan; `--active-only` mematikannya). Nomor lama sebelum rilis tidak bisa diperiksa (butir 1), jadi `tidak-ditemukan` tidak membuktikan transaksi itu tidak pernah dibayar bila ia pernah memakai promo sebelum rilis.
3. **Cara kerja pembatalan order lama (usaha terbaik):** setelah promo dipasang/dilepas, LMS menanyakan ke Midtrans status order lama dan **hanya bila statusnya persis `pending`** (mis. nomor VA sudah dibuat tetapi belum dibayar) memintanya dibatalkan. Order yang tidak dikenal Midtrans atau berstatus lain (settlement, capture) **tidak disentuh**, supaya pembayaran yang sedang berlangsung tidak hilang. Kegagalan pembatalan tidak menggagalkan promo. Perilaku API pembatalan Midtrans **belum diuji pada Midtrans nyata**; bila mengganggu, matikan dengan `MIDTRANS_CANCEL_SUPERSEDED=false` di `.env` (pembayaran lewat nomor lama tetap dikenali).
4. Tab/popup Snap **lama yang masih terbuka** di browser peserta tidak bisa diblokir oleh LMS; bila peserta membayar lewat itu setelah transaksinya ditandai, pembayaran itu dikenali sebagai ganda (atau tidak cocok) dan ikut ditandai, bukan hilang.
5. Pencocokan nominal dilakukan dalam sen (bukan perbandingan teks; "150000", "150000.0", dan "150000.00" sama) terhadap nominal yang **ditagih Snap untuk kode itu**. Snap hanya menerima rupiah bulat dan LMS mengirim `(int) amount`, jadi harga kursus pecahan (mis. 99999,50) ditagih 99999 dan itulah yang dicocokkan; selisih sekecil Rp 0,01 pada nominal Midtrans tetap dianggap tidak cocok.
6. **Kuota promo** dihitung dari pemakaian yang tercatat + transaksi pending yang membawa promo itu. Peserta yang melepas promo membebaskan slotnya walau token berdiskonnya masih hidup, jadi pembayaran lewat token itu bisa melampaui batas: sengaja **tidak ditolak** (uang sudah masuk), tetapi ditandai "Perlu tinjauan" (lihat tabel di atas).

## Mengapa tanda ini bukan "status needs_review" di kolom status

Dokumen instruksi menyebut status `needs_review`. Kolom `transactions.status` adalah daftar tetap (`pending`, `paid`, `failed`, `cancelled`, `expired`, `success`); menambah nilai berarti mengubah kolom lama dan berisiko merusak alur yang memeriksa `pending` (mencegah transaksi ganda per peserta dan kursus, kedaluwarsa 24 jam, filter admin). Karena itu transaksi bertanda **tetap `pending`** dan tandanya disimpan di dua kolom baru (`needs_review_at`, `needs_review_note`). Dampak yang terlihat sama: tidak ada akses otomatis, tidak ikut dibuang, dan tampil jelas di panel admin.
