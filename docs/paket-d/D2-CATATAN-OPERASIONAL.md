# D2 - Catatan operasional: pembatas laju sertifikat

Dokumen ini untuk pemilik/operator. Isinya: apa yang dibatasi, dan **satu pemeriksaan yang perlu dilakukan di
produksi sebelum bergantung pada pembatas per IP**.

## Apa yang dibatasi

| Jalur | Batas | Penghitung | Kunci |
|---|---|---|---|
| `GET /certificate/validate/{nomor atau UUID}` | 20 per menit | `certificate-validate` | alamat IP |
| `GET /certificate/{uuid}/pdf` dan `GET /certificate/{uuid}` | 20 per menit (dua rute berbagi satu penghitung) | `certificate-pdf` | alamat IP |
| Formulir pencarian di halaman verifikasi (`/livewire/update`) | 10 per menit | `certificate-search:<sha1 IP>` | alamat IP |

Semuanya berkunci **alamat IP saja**, tidak pernah akun. Pendaftaran peserta terbuka dan langsung login tanpa
verifikasi email, jadi kunci per akun (perilaku `throttle:20,1` biasa untuk pengguna yang login) membuat satu penyerang
yang mendaftar N akun mendapat N kali jatah. Dengan kunci IP, akun tambahan dari IP yang sama tidak menambah jatah.

Per IP, jalur URL (20/menit) dan formulir (10/menit) adalah dua penghitung terpisah: batas gabungan untuk memanen
nomor sertifikat dari satu IP adalah 30 per menit, bukan 20. Pembatas ini **memperlambat** pemanenan nomor berurutan
(`LMS-YYYY-NNNNN`), tidak menutupnya: penyerang dengan banyak IP tetap bisa. Yang dilindungi oleh keputusan pemilik
adalah isi hasilnya: pencarian lewat nomor hanya menampilkan nama tersamarkan, kursus, dan tanggal terbit.

## Wajib diperiksa di produksi: IP pengunjung yang dilihat Laravel

Pembatas memakai alamat koneksi sungguhan (`REMOTE_ADDR`). `trustProxies` **sengaja tidak diatur**, jadi header
`X-Forwarded-For`, `X-Real-IP`, `CF-Connecting-IP`, dan `Forwarded` dari klien diabaikan: tidak bisa dipalsukan untuk
menghindari batas atau untuk mengunci pengunjung lain. Konsekuensinya: **bila situs berada di belakang reverse proxy
atau CDN** (mis. Cloudflare, atau nginx di depan Apache tanpa `mod_remoteip`), semua pengunjung tampak berasal dari
satu IP (IP proxy). Lalu 20 permintaan/menit menjadi batas untuk SELURUH pengunjung, dan satu orang dapat membuat
verifikator (mis. BNSP) menerima "Terlalu banyak percobaan" atau HTTP 429. Dokumen deploy tidak menyebut apakah produksi
demikian; ini belum diverifikasi.

Pemeriksaan (cukup satu):

1. `curl -sI https://lms.trilogikaedutama.id | grep -i -E "cf-ray|^server|^via|x-forwarded"`. Adanya `cf-ray`, `via`,
   atau `server: cloudflare` berarti ada proxy/CDN di depan.
2. Bandingkan IP pada log akses cPanel (Raw Access) dengan IP sebenarnya dari beberapa perangkat/jaringan berbeda: bila
   semua baris memuat IP yang sama atau IP milik penyedia CDN, aplikasi dilayani lewat proxy.

Bila ada proxy: atur `bootstrap/app.php` dengan `$middleware->trustProxies(at: ['<IP atau CIDR proxy>'])`, **hanya**
alamat proxy yang dikenal. Jangan `'*'`: itu membuat `X-Forwarded-For` palsu dari siapa saja dipercaya dan pembatas
dapat dihindari (ada tes yang menjaga ini). Bila tidak ada proxy, tidak ada yang perlu diubah.

## Cache PDF dan log

- `certificate.pdf.store_failed` di `storage/logs/laravel.log`: PDF tidak bisa disimpan (kuota/izin/disk penuh pada
  `storage/app/private/certificate-pdf/`); unduhan tetap berhasil tanpa cache. Perbaiki kuota/izin.
- `certificate.pdf.lock_unavailable`: kunci cache rusak (mis. tabel `cache_locks` hilang pada `CACHE_STORE=database`);
  unduhan tetap berhasil, hanya PDF yang sama bisa dibuat dua kali bila diminta serentak. Satu baris per unduhan.
