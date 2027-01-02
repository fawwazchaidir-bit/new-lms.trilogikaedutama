# Halaman verifikasi email, email verifikasi, dan halaman galat berbahasa Indonesia

Permintaan pemilik, 2 Januari 2027 ("kerjakan keduanya"): halaman verifikasi email yang masih Inggris. Inventaris baca-saja atas seluruh halaman auth dan tamu menunjukkan bahwa hampir semua halaman auth sudah Indonesia; sisanya diselesaikan lewat `lang/id.json` (teks bawaan framework) tanpa menyentuh tata letak dan tanpa menerbitkan `views/vendor`.

## Koreksi atas catatan sebelumnya

Dokumen dan badan PR paket menu peserta dan footer (PR 86, `docs/paket-e/BAHASA-PESERTA-FOOTER.md` di cabangnya) menyebut halaman verifikasi email "dilihat peserta yang belum memverifikasi email". **Itu keliru.** `App\Models\User` tidak mengimplementasikan `MustVerifyEmail` (deklarasinya dikomentari di `app/Models/User.php`), sehingga middleware `verified` tidak pernah mengalihkan ke halaman itu dan pendaftaran tidak mengirim email verifikasi. Halaman `/verify-email` hanya terbuka bila diketik manual, dan email verifikasi hanya terkirim bila tombol "Kirim Ulang Verifikasi" di halaman itu ditekan. Terjemahannya tetap berguna (halaman ada, dapat dibuka, dan siap bila verifikasi email kelak diaktifkan), tetapi dampaknya ke peserta saat ini kecil.

## Yang diubah

| Tempat | Sebelum | Sesudah |
|---|---|---|
| Halaman `/verify-email` | paragraf pembuka, pesan "link sent", tombol "Resend Verification Email", tombol "Log Out" (tanpa terjemahan) | "Terima kasih sudah mendaftar! ...", "Tautan verifikasi baru sudah dikirim ...", "Kirim Ulang Verifikasi" (lebih pendek dari aslinya), "Keluar" |
| Email verifikasi bawaan Laravel (`VerifyEmail`) | subjek/tombol "Verify Email Address", "Please click the button below ...", "If you did not create an account ..." | "Verifikasi Alamat Email", "Silakan klik tombol di bawah ini untuk memverifikasi alamat email Anda.", "Jika Anda tidak merasa membuat akun, abaikan saja email ini." |
| Halaman galat framework (tidak ada `resources/views/errors`) | 401 Unauthorized, 402 Payment Required, 403 Forbidden (dan "This action is unauthorized."), 404 Not Found, 419 Page Expired, 429 Too Many Requests, 500 Server Error, 503 Service Unavailable | Tidak Diizinkan, Pembayaran Diperlukan, Akses Ditolak (dan "Anda tidak berwenang melakukan tindakan ini."), Halaman Tidak Ditemukan, Halaman Kedaluwarsa, Terlalu Banyak Permintaan, Terjadi Gangguan pada Server, Layanan Sedang Tidak Tersedia |
| Tautan verifikasi kedaluwarsa atau dirusak (403) | "Invalid signature." | "Tautan tidak valid atau sudah kedaluwarsa." |
| Instruktur membuka rute khusus admin, atau sesi habis (403, pesan Spatie) | "User does not have the right roles." dan tiga pesan sejenis | "Anda tidak memiliki peran yang diperlukan untuk membuka halaman ini." dan padanannya |
| Judul tab | "Login - ...", "Register - ..." | "Masuk - ...", "Daftar - ..." |
| Gambar latar login dan daftar | `alt="Background"` | `alt=""` (dekoratif) |

Halaman galat paling terlihat oleh tamu: 404 untuk tautan salah, 419 bila formulir masuk atau daftar dibiarkan terbuka sampai sesi habis, 429 dari pembatas laju, 503 saat pemeliharaan.

## Sengaja tidak diubah (keputusan pemilik)

- **"Password" vs "Kata Sandi".** Halaman masuk, daftar, profil, dan beberapa email memakai "Password" (mis. tautan "Lupa Password?"), sedangkan `lang/id.json`, pesan galat, email reset, dan checkout memakai "kata sandi". Penyeragaman ke "Kata Sandi" disarankan (istilah dominan di bahasa, pesan galat, dan tes), tetapi label "Lupa Password?" dikutip persis di tiga berkas email (`emails/reset-password`, `emails/fms/pendaftaran-terkonfirmasi` HTML dan teks) yang baru digabung di L-8 dan punya catatan bandingan piksel, jadi label masuk dan email harus berubah **bersamaan**. Tes yang ikut berubah: `NamaAksesibelTombolIkonTest` (dua tempat), `EmailL8TeksTest:321`, harness L-16c (A6), lalu ukur ulang di 320 dan 360 px. Menunggu persetujuan pemilik.
- **Panel admin** ("Change Password", "Profile", "Log out" di navbar admin; "Password" di formulir ubah akun): di luar permintaan, bisa ikut paket admin.
- Berkas mati yang tidak dirujuk di mana pun dan berisi Inggris: `layouts/navigation.blade.php`, `profile/partials/update-password-form.blade.php`, `update-profile-information-form.blade.php`. Tidak tampak bagi siapa pun; pertimbangkan dihapus di PR pembersihan.
- `layouts/guest.blade.php` tidak punya judul per halaman (hanya nama aplikasi): butuh perubahan komponen, bukan sekadar teks. Pastikan `APP_NAME` produksi terisi.
- "Checkout" (`__('Checkout')` di checkout/show) dibiarkan: menambah entri `lang/id.json` yang nilainya sama dengan kunci melanggar aturan `LocaleIndonesiaTest`.

## Pengujian

- `tests/Feature/Auth/HalamanAuthBahasaIndonesiaTest.php` (8 tes): kunci baru diterjemahkan (`__()` pada locale `id`), halaman `/verify-email`, email `VerifyEmail` (dirender dari objek notifikasi), halaman 404, 403 (peserta membuka dasbor admin), dan 419 (CSRF dinyalakan lagi seperti di `SecurityHeadersTest`), judul tab dan alt gambar, serta penjaga bahwa istilah "Password" sengaja belum diubah. Uji mutasi: mengembalikan `lang/id.json` dan dua berkas auth ke keadaan `main` menggagalkan tujuh dari delapan tes.
- Chromium di 320, 360, 390, dan 1280 px: tombol "Kirim Ulang Verifikasi" (209 px) dan "Keluar" (42 px) tetap satu baris dan muat di kartu, tanpa luapan horizontal; halaman 404 menampilkan "404 Halaman Tidak Ditemukan".
