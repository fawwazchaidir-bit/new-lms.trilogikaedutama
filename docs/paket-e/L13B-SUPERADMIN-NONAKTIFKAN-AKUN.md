# L-13b: superadmin, nonaktifkan akun, dan instruktur nonaktif

Instruksi resmi: berkas `INSTRUKSI-DEV-L13-PERAN-DAN-KEWENANGAN.md` disimpan di cabang kerangka L-13 dan **belum ada di branch ini** (jangan mencarinya di `docs/`); keputusan pemilik U1 sampai U8 sudah disetujui dan tidak diulang di sini. Paket ini adalah **bagian kedua** dari L-13: peran Superadmin (3.2), akun dinonaktifkan bukan dihapus (3.3), dan instruktur nonaktif (3.7), beserta test minimal butir 5 dan langkah rilis butir 6. Bagian pertama (Gate/Policy, kursus, kategori, sidebar) ada di `docs/paket-e/L13A-GATE-KURSUS-KATEGORI-SIDEBAR.md`. Hal baru yang belum diputuskan ada di `docs/paket-e/USULAN-KEPUTUSAN-L13.md` (N11 sampai N22; N23 sampai N27 untuk tambahan PR #66 di bagian 19).

> **Rilis bersama L-13a.** Branch L-13b dibuat dari ujung branch L-13a (`7cc1558`). L-13a sudah digabung ke `main` (merge PR #65, `3b9b455`), jadi PR ini hanya memuat komit L-13b. Namun `main` kini memuat L-13a **tanpa** L-13b: ketiga jalur hapus permanen berantai (admin menghapus instruktur, admin menghapus peserta, peserta menghapus akunnya sendiri) baru tertutup di server setelah L-13b digabung. **Jangan men-deploy `main` ke produksi sebelum L-13b ikut digabung**; instruksi bagian 4 mewajibkan keduanya menutup "BAHAYA" bagian 1 sebelum dirilis. Usulan N8 (penjaga sementara) ditutup tanpa perlu dibuat. **Rilis ini membawa dua migrasi dan satu perintah artisan: ikuti bagian 14, jangan memakai langkah rilis L-13a.**

> **Tambahan atas permintaan pemilik sesudah audit PR #66** (di PR dan branch yang sama, supaya L-13a dan L-13b dirilis satu paket): **N5** (instruktur hanya melihat kelas kursus miliknya atau yang sudah tayang), **N6** (kategori yang masih dipakai kursus tidak bisa dihapus), dan batas waktu CI job tes 40 menit. Ketiganya ada di **bagian 19**. Langkah rilis (bagian 14) **tidak berubah**: tanpa migrasi, tanpa variabel env baru, tanpa perintah baru, tanpa kelas Tailwind baru.

## 1. Ringkasan

1. **Superadmin = dua peran yang benar-benar tersimpan** (`admin` + `superadmin`), bukan "implisit" (usulan N11). Alasan terukur: lebih dari 30 pemeriksaan `admin` berdiri sendiri (`role:admin`, `hasRole('admin')`, `User::role('admin')`), sebagian di berkas uang/FMS yang dilarang disentuh. Satu penulis peran (`App\Services\PengelolaAkun`) menjaga invarian; tes struktur menjaga daftar putih penulis peran.
2. **Satu sumber kewenangan, diperluas**: `Kewenangan` (peran `superadmin`, tingkat akun, `superadmin()`, Gate `admin.kelola`, `superadmin.kelola`) + `UserPolicy` (Gate `akun.*`) + layanan `PengelolaAkun` (aturan bisnis dengan pesan Indonesia). `hasAnyRole` tetap hanya dipanggil di satu fungsi.
3. **Akun dinonaktifkan, bukan dihapus (U4)**: kolom `users.deactivated_at` dan `deactivated_by`; tombol Hapus diganti Nonaktifkan dan Aktifkan kembali. Akun nonaktif tidak bisa masuk lewat kata sandi, tautan masuk, API, maupun token; sesi yang berjalan diputus pada permintaan berikutnya (termasuk `/livewire/update`); sesi, tautan, token API, dan token ingat-saya dicabut. Data tetap utuh; sertifikat tetap terverifikasi.
4. **Hapus permanen hilang di server**: `UserManager::delete` menjadi penolak tanpa efek, `DELETE /profile` 403 untuk semua peran, `Admin\UserController` (kode mati) dan view yatimnya dihapus.
5. **Eskalasi hak ditutup di server dan di setiap permintaan Livewire**: admin tidak bisa menyentuh akun admin/superadmin (403 pada edit, simpan, nonaktifkan, aktifkan, ubah peran, ganti kata sandi), tidak bisa menjadikan siapa pun admin atau superadmin (payload palsu = galat validasi), dan tidak bisa menyentuh dirinya.
6. **Superadmin pertama lewat perintah artisan** `php artisan pengguna:jadikan-superadmin <email>`; tanpa UI; tidak ada superadmin otomatis bagi siapa pun (seeder hanya membuat perannya). Perintah menolak akun yang **bukan admin** kecuali ada opsi eksplisit `--izinkan-bukan-admin` (bagian 9, usulan N14).
7. **Instruktur nonaktif**: kursus tetap tayang, peserta tetap belajar; admin melihat penanda dan memindahkan kursus lewat kolom instruktur yang sudah ada.
8. **Migrasi hanya aditif** (dua kolom, satu FK `ON DELETE SET NULL`, satu baris data peran), dilatih naik/turun/idempoten di MariaDB 10.11.14 dan MySQL 8.0.46 dengan data contoh. FK cascade lama tidak diubah (U6).
9. **Tes**: 912 tes baru (semua berkas baru di `tests/Feature/Akun`), 6 tes lama diubah sesuai aturan 2 (bagian 12), seluruh suite lulus di MariaDB dan MySQL 8 (bagian 16).
10. **Tambahan PR #66 (bagian 19)**: Gate `kursus.lihat-kelas` + `App\Support\AksesKelas` menutup kelas draf lintas instruktur di semua jalur isi kelas (N5; 403 bagi instruktur lain, peserta dan admin tidak berubah); `App\Support\HapusKategoriAman` menolak hapus kategori yang masih dipakai kursus (N6); `timeout-minutes` job tes CI 20 menjadi 40. 191 tes baru (181 dari tambahan itu, 10 dari tindak lanjut tinjauan di bagian 19.9), 2 tes lama lagi diubah (bagian 19.5).

## 2. Masalah terukur sebelum perubahan (ujung L-13a, MariaDB dan MySQL 8 identik)

Diukur pada tahap perancangan di salinan kode L-13a (`7cc1558`), probe sekali pakai di luar repo:

| Skenario | Hasil |
|---|---|
| Admin menghapus **instruktur** pemilik kursus berpeserta (1 enrollment, 1 transaksi `paid`, 1 sertifikat, 1 progres) | users 5 menjadi 4; **kursus 2 menjadi 0; enrollment, transaksi, kode transaksi, sertifikat, progres, modul, pelajaran semuanya 1 menjadi 0** |
| Admin menghapus **peserta** (1 enrollment, 1 transaksi `paid`, 1 sertifikat) | enrollment, transaksi, kode transaksi, sertifikat 1 menjadi 0 |
| Peserta menekan `DELETE /profile` | sama dengan baris di atas |
| Admin menghapus **admin lain** | berhasil |
| Admin menghapus **dirinya sendiri** dengan id berupa teks (`"5"`) | **berhasil** (penjaga `$id === auth()->id()` membandingkan teks dengan int) |
| Admin membuat admin baru, menjadikan peserta admin, mengganti kata sandi admin lain, menurunkan dirinya | semuanya berhasil |
| `delete` dengan id tidak ada | `Error` (null->delete), HTTP 500 |

Setelah L-13b semua baris di atas ditolak atau tanpa efek (dikunci tes, bagian 13).

## 3. Matriks akun yang diterapkan

Ya = boleh. Superadmin selalu juga memegang peran admin, jadi di semua baris non-akun superadmin = admin (dibuktikan: tujuh kelas tes L-13a dijalankan ulang dengan aktor admin = superadmin, bagian 13).

| Baris matriks (instruksi bagian 2) | Superadmin | Admin | Instruktur | Peserta | Gate / penjaga |
|---|---|---|---|---|---|
| Menu dan rute "Users" | ya | ya | tidak (403) | tidak (403) | `pengguna.kelola` (`can:` di rute, `@can` di menu, `MewajibkanGate` di komponen) |
| Akun peserta dan instruktur: buat | ya | ya | tidak | tidak | `akun.buat` (`student`, `instructor`) |
| Akun peserta dan instruktur: ubah nama, email, kata sandi | ya | ya | tidak | tidak | `akun.lihat`, `akun.ubah` |
| Akun peserta dan instruktur: nonaktifkan, aktifkan kembali | ya | ya | tidak | tidak | `akun.nonaktifkan`, `akun.aktifkan` |
| Mengubah peran peserta dan instruktur (U7) | ya | ya | tidak | tidak | `akun.tetapkan-peran` |
| **Akun admin**: buat, ubah, nonaktifkan, aktifkan, jadikan/turunkan admin | ya | **tidak (403)** | tidak | tidak | `akun.*` atas target tingkat admin; `admin.kelola` |
| Akun superadmin: jadikan superadmin (hanya atas akun admin aktif) | ya | tidak | tidak | tidak | `akun.jadikan-superadmin`; `superadmin.kelola` |
| Akun superadmin: cabut superadmin (admin tetap) | ya (bukan diri sendiri, bukan superadmin terakhir) | tidak | tidak | tidak | `akun.cabut-superadmin` |
| Akun superadmin lain: nonaktifkan, aktifkan | ya (bukan diri sendiri, bukan superadmin terakhir) | tidak | tidak | tidak | `akun.nonaktifkan`, `akun.aktifkan` |
| Hapus permanen akun | tidak ada di aplikasi | tidak ada | tidak ada | tidak ada | `UserManager::delete` penolak; `DELETE /profile` 403; tidak ada Gate hapus |

Kemampuan atas akun lain menurut `UserPolicy` (tabel ini ditulis tangan di `UserPolicyTest::MATRIKS` dan diuji untuk semua aktor x target; Y = boleh; kolom "peran" = menetapkan peran itu):

| Aktor, target | lihat, ubah | nonaktifkan, aktifkan | peran student | peran instructor | peran admin | jadikan superadmin | cabut superadmin |
|---|---|---|---|---|---|---|---|
| admin, peserta / tanpa peran / instruktur | Y | Y | Y | Y | - | - | - |
| admin, admin | - | - | - | - | - | - | - |
| admin, superadmin | - | - | - | - | - | - | - |
| superadmin, peserta / tanpa peran / instruktur | Y | Y | Y | Y | Y | - | - |
| superadmin, admin | Y | Y | Y | Y | Y | Y | - |
| superadmin, superadmin (termasuk diri sendiri di tingkat kebijakan) | - | Y | - | - | - | - | Y |

`akun.buat`: admin membuat student dan instructor; superadmin ditambah admin; `superadmin` tidak pernah dibuat langsung. Tamu, peserta, instruktur, dan **admin atau superadmin yang sudah nonaktif**: semua `-` (termasuk `pengguna.kelola`). Yang diputuskan layanan, bukan kebijakan: **diri sendiri** (usulan N13) dan **superadmin terakhir**, dengan pesan Indonesia dan tanpa efek samping, sesudah otorisasi lolos.

## 4. Nama Gate dan Policy

Konvensi L-13a tetap: Bahasa Indonesia, huruf kecil, `{objek}.{kata-kerja}`; satu logika dua pintu (`Gate::allows('akun.ubah', $u)` dan `$user->can('update', $u)` memberi jawaban yang sama, dikunci tes).

| Gate | Metode `UserPolicy` | Argumen | Aturan |
|---|---|---|---|
| `pengguna.kelola` | (di `Kewenangan`) | tidak ada | admin aktif (superadmin ikut); menu, rute, dan penjaga `UserManager` |
| `admin.kelola`, `superadmin.kelola` | (di `Kewenangan`, `GATE_KHUSUS_SUPERADMIN`) | tidak ada | `Kewenangan::superadmin()`; tersedia bagi tampilan dan penjaga komponen untuk bagian khusus superadmin (aksi per akun memakai `akun.*`) |
| `akun.lihat`, `akun.ubah` | `view`, `update` | `User $target` | aktor admin; target sampai tingkat instruktur (admin) atau tingkat admin (superadmin); **akun superadmin tidak termasuk** (usulan N14) |
| `akun.buat` | `create` | `string $peran` | student/instructor: admin; admin: superadmin; selain itu tidak pernah |
| `akun.tetapkan-peran` | `assignRole` | `User $target`, `string $peranBaru` | boleh mengubah data target **dan** boleh membuat peran itu |
| `akun.nonaktifkan`, `akun.aktifkan` | `deactivate`, `reactivate` | `User $target` | aktor admin; target sampai instruktur (admin) atau superadmin (superadmin) |
| `akun.jadikan-superadmin` | `grantSuperadmin` | `User $target` | superadmin; target **tingkat admin** |
| `akun.cabut-superadmin` | `revokeSuperadmin` | `User $target` | superadmin; target tingkat superadmin |

`Kewenangan::daftarGate()` memuat semuanya (`GATE_STAF_PANEL + GATE_KHUSUS_ADMIN + GATE_KHUSUS_SUPERADMIN + CoursePolicy::BARIS_MATRIKS + UserPolicy::BARIS_MATRIKS`); `PenjagaStrukturKewenanganTest` L-13a (tidak diubah) dan `PenjagaStrukturAkunTest` mewajibkan setiap Gate terdaftar dan punya baris matriks. **Tabel permission Spatie tetap kosong**; tidak ada Permission bernama sama dengan Gate. Gate `akun.hapus-sendiri` (usulan N4) dihapus.

`Kewenangan::tingkatAkun()` (tertinggi menang; tanpa peran = peserta) **mengabaikan status nonaktif**, supaya akun admin atau superadmin yang dinonaktifkan tetap bertingkat admin atau superadmin di mata kebijakan (admin biasa tidak bisa mengaktifkan atau menyentuhnya). Sebaliknya `Kewenangan::punyaPeran()` mengembalikan **false bagi aktor nonaktif**: pertahanan berlapis untuk sesi yang sudah hidup, pekerja antrean, dan pemanggilan Gate langsung (instruktur nonaktif juga bukan pemilik kursus, jadi `CoursePolicy` mengikuti tanpa diubah).

## 5. Peran superadmin (usulan N11 dan N15)

- Dua peran tersimpan: `admin` dan `superadmin`. `Kewenangan::superadmin()` = memegang **keduanya**; data menyimpang (peran `superadmin` tanpa `admin`) membuat orang itu bukan superadmin dan bukan admin sampai diperbaiki (gagal-tutup). Perintah artisan memperbaikinya; kueri pemeriksaan ada di bagian 14.
- **Satu penulis peran**: `PengelolaAkun::pasangPeran` (assign/sync), `removeRole` hanya untuk mencabut superadmin. Penulis lain yang sah hanya `GuestAccountService` (student), seeder demo, dan state factory `superadmin()`; `PenjagaStrukturAkunTest::test_penulis_peran_hanya_dari_daftar_putih` memindai `app/` dan `database/` dan gagal bila ada penulis baru, atau entri daftar putih yang sudah basi.
- Mencabut superadmin **tidak** mencabut `admin`. Menurunkan akun lewat formulir menyetel **satu** peran (superadmin diturunkan dulu lewat Cabut superadmin).
- Peran dibuat oleh migrasi **bersyarat** (`2026_12_29_100100_create_superadmin_role`): hanya bila tabel `roles` sudah berisi (produksi), karena tes lama `PenjagaSeedProduksiTest` mengunci nol peran pada basis data kosong dan tepat tiga peran sesudah seeder (terukur patah bila migrasi tanpa syarat; N15). Instalasi baru: `DatabaseSeeder` menambah peran (tanpa akun), atau `PengelolaAkun`/perintah artisan memakai `findOrCreate`. `RoleMigrationSeeder` dan `users.json` tidak diubah; akun demo bernama "Super Admin" tetap hanya `admin` (namanya menyesatkan).
- **Tidak ada superadmin otomatis** (dikunci tes): factory default, registrasi, `GuestAccountService`, `DatabaseSeeder`, dan seluruh `users.json` tidak memberi peran itu kepada siapa pun. **Email superadmin pemilik tidak ada di repo, seeder, atau dokumen** (placeholder `<email pemilik>`); diberikan pemilik langsung kepada ops saat deploy (U8).

## 6. `PengelolaAkun`: satu-satunya penulis akun

`App\Services\PengelolaAkun` (dipanggil `UserManager` dan perintah artisan). Pelaku `null` = konsol (saluran tepercaya, tanpa Gate). Setiap operasi: (1) satu transaksi DB; (2) operasi peran/status lebih dulu mengunci baris peran `superadmin` sebagai **mutex tunggal**; (3) pelaku dan target **dimuat ulang** dari basis data dengan kunci baris (urut id) dan relasi peran segar, lalu **Gate dievaluasi ulang untuk pelaku segar atas target segar** (pelaku yang perannya baru dicabut atau yang baru dinonaktifkan langsung 403; target yang baru dipromosikan tidak lolos dengan keputusan kedaluwarsa); (4) aturan bisnis (`AturanAkunDilanggar`, pesan Indonesia, tanpa efek samping); (5) tulis; (6) log **sesudah** transaksi berhasil.

| Metode | Efek | Aturan bisnis |
|---|---|---|
| `buat` | `User::create` + satu peran biasa; `user.created` | `akun.buat` untuk peran itu |
| `perbarui(..., $peranBaru)` | nama, email, kata sandi, dan (opsional) peran dalam SATU transaksi; ganti email memutus akses alamat lama dan mencatat `admin.user_email_changed` (nama dan konteks lama dipertahankan, dikunci tes lama) | `akun.ubah`; `akun.tetapkan-peran`; bukan diri sendiri |
| `tetapkanPeran` | `syncRoles([peran])` hanya student/instructor/admin; `user.role_changed` | `akun.tetapkan-peran`; bukan diri sendiri; tanpa peran dianggap student |
| `jadikanSuperadmin` | pasang `admin` + `superadmin` tanpa melepas peran lain; `user.superadmin_granted` (bila superadmin ada tetapi `admin` hilang: diperbaiki, dicatat `user.role_changed`) | `akun.jadikan-superadmin` (pelaku bukan konsol); target aktif ("Akun nonaktif tidak dapat dijadikan superadmin"); sudah lengkap = tanpa efek dan tanpa log |
| `cabutSuperadmin` | `removeRole('superadmin')`, `admin` tetap; `user.superadmin_revoked` | `akun.cabut-superadmin`; "Anda tidak dapat mencabut peran superadmin Anda sendiri"; "Superadmin terakhir tidak dapat dicabut" |
| `nonaktifkan` | `forceFill(deactivated_at, deactivated_by)` (BUKAN massal; `$fillable` tidak berubah) + `putusAkses`; `user.deactivated` | `akun.nonaktifkan`; kolom harus ada; "Akun Anda sendiri tidak dapat dinonaktifkan"; "Superadmin terakhir tidak dapat dinonaktifkan"; sudah nonaktif = tanpa efek dan tidak menimpa `deactivated_by` |
| `aktifkan` | kedua kolom NULL; `user.reactivated` | `akun.aktifkan`; sudah aktif = tanpa efek |
| `putusAkses` | hapus `login_links`, `password_reset_tokens` (email lama), baris `sessions`, token API (saat nonaktif), putar `remember_token` | tanpa pelaku |

**Log** (kanal bawaan, konteks hanya id; tidak pernah email, nama, atau token; dikunci tes): `user.created`, `user.role_changed`, `user.superadmin_granted`, `user.superadmin_revoked`, `user.deactivated`, `user.reactivated`, `admin.user_email_changed`. Kunci: `pelaku` (id, atau teks `console`), `target`, `peran_lama`, `peran_baru` (teks gabungan koma yang terurut). Retensi mengikuti `LOG_DAILY_DAYS` (bawaan 14 hari; usulan N17).

**Superadmin terakhir dijaga dua lapis.** (1) Struktural: hanya superadmin **aktif** yang lolos kebijakan atas akun superadmin, dan tidak pernah atas dirinya (pesan), sehingga pelaku selalu menjadi satu superadmin aktif lain; dua superadmin yang saling menonaktifkan berurutan hanya satu yang berhasil (pelaku dimuat ulang di dalam transaksi: yang kedua sudah nonaktif, 403). (2) Eksplisit di layanan (`adaSuperadminAktifLain`, dalam transaksi yang memegang mutex): diuji dengan kebijakan sengaja dilonggarkan (`Gate::before`) bahwa layanan tetap menolak menonaktifkan atau mencabut superadmin tunggal. Tombol Nonaktifkan/Cabut tidak disembunyikan berdasarkan hitungan, karena penolakan sebenarnya ada di layanan.

## 7. `UserManager` dan tampilannya

- **Penjaga kelas** `MewajibkanGate('pengguna.kelola')` di **setiap permintaan Livewire** (menggantikan `RequiresAdmin`; satu nama Gate dipakai rute, menu, dan komponen). `userId` `#[Locked]`. Setiap aksi atas akun lain memuat ulang akun dari basis data (id klien hanya kunci pencarian; larik, teks sampah, `0`, desimal, dan nilai kosong dianggap tidak ada dan menghasilkan toast "Akun tidak ditemukan", bukan 500) dan memanggil `Gate::authorize` atas **target** sebelum apa pun.
- **Peran yang bisa dipilih dihitung dari kewenangan pelaku** (Gate `akun.buat` per peran): admin melihat Peserta dan Instruktur; superadmin ditambah Admin; `superadmin` tidak pernah ada di formulir. Payload palsu `role=admin/superadmin` oleh admin = galat validasi (`Rule::in`) tanpa efek, dan layanan memeriksa ulang (403).
- Aksi: `nonaktifkan`, `aktifkan`, `jadikanSuperadmin`, `cabutSuperadmin` (tombol terpisah dengan konfirmasi `wire:confirm` berbahasa Indonesia; konfirmasi nonaktifkan instruktur menyebut jumlah kursus yang tetap tayang), `delete` = penolak (bagian 10).
- **Daftar**: lencana Superadmin (indigo), Admin (ungu), Instruktur (biru), Peserta (hijau); lencana **Nonaktif** (abu-abu) dan baris diredupkan; penyaring peran (ditambah Superadmin; "Admin" = admin biasa) dan penyaring status (hanya bila kolom ada); baris sendiri berlabel "Anda" tanpa tombol (usulan N13); aksi per baris lewat `@can`; notifikasi lewat toast `fixed` di layout admin (bukan banner di atas halaman), teks Indonesia.
- **Kelas Tailwind: tidak ada yang baru.** Semua kelas yang dipakai dan dilampirkan diperiksa terhadap `public/build/assets/app-BGFfTOuf.css` (ada: `bg-indigo-100 text-indigo-700`, `bg-gray-100 text-gray-500`, `opacity-60`, `hover:text-amber-600 hover:bg-amber-50`, `hover:text-emerald-600 hover:bg-emerald-50`, `w-40`, `whitespace-nowrap`, dan seterusnya). **`npm run build` tidak perlu dijalankan.**

## 8. Migrasi dan latihan (MariaDB 10.11.14 dan MySQL 8.0.46)

Dua berkas, keduanya aditif, idempoten, dengan `down()` yang aman:

**`2026_12_29_100000_add_deactivation_columns_to_users_table`**: `users.deactivated_at` (`timestamp NULL`), `users.deactivated_by` (`bigint unsigned NULL`), FK `users_deactivated_by_fk` ke `users.id` `ON DELETE SET NULL` (preseden `archived_by`). Tanpa `after()`, tanpa indeks selain indeks FK. `up()` bertahap (kolom, kolom, FK; masing-masing hanya bila belum ada); `down()` membaca nama FK dari skema lalu membuang kolom hanya bila ada.

**`2026_12_29_100100_create_superadmin_role`** (data): `Role::firstOrCreate(superadmin, web)` hanya bila tabel `roles` sudah berisi (N15); tidak memberi peran kepada siapa pun. `down()` melepas peran dari semua pemegang (mereka tetap `admin`) lalu menghapus baris peran.

Latihan lengkap dengan data contoh (4 pengguna berperan, 1 kursus, 1 enrollment, 1 sesi) memakai kode final dan kedua DB; hasilnya identik (selain lebar kolom `bigint`):

| Langkah | Hasil di MariaDB dan MySQL 8 |
|---|---|
| 1. `migrate:fresh` (instalasi baru) | roles = 0 (migrasi peran dilewati: tabel kosong) |
| 2. `migrate:rollback --step=2` pada skema bersih | kedua `down()` berjalan; kolom dan peran superadmin tidak ada |
| 3. isi 4 pengguna berperan, 1 kursus, 1 enrollment, 1 sesi, lalu `migrate` | `deactivated_at timestamp NULL`, `deactivated_by bigint unsigned NULL`, `CONSTRAINT users_deactivated_by_fk ... ON DELETE SET NULL`, peran `superadmin` (guard web) ada; hitungan users 4, courses 1, enrollments 1, model_has_roles 4, sessions 1 **tidak berubah** (roles 3 menjadi 4) |
| 4. pasang superadmin dan nonaktifkan satu akun, lalu `rollback --step=2` | kolom hilang, peran superadmin hilang, **semua pemegang tetap `admin`**, semua hitungan baris sama |
| 5. `migrate` lagi | naik kembali tanpa galat; semua akun aktif (status nonaktif tidak bertahan lewat turun) |
| 6. keadaan separuh: FK dilepas, atau hanya `deactivated_at` ada, lalu `migrate` | dilengkapi (kolom kedua dan FK); `migrate:status` semua `Ran` |
| 7. hapus pengguna yang menonaktifkan | `deactivated_by` menjadi NULL, `deactivated_at` tetap |

Tes yang mengunci semuanya: `MigrasiAkunNonaktifTest` (bentuk kolom, FK `set null`, tanpa indeks tambahan, FK cascade lain tidak berubah, naik/turun/idempoten/separuh, `migrate --pretend`, migrasi peran bersyarat dan `down()`), lulus di kedua DB.

**`migrate --pretend`** (kode final, diukur di MariaDB): dua `alter table`, satu `add constraint ... on delete set null`, dan `select exists(select * from roles)`. `grep -ciE 'drop|truncate|delete'` (kebiasaan SOP) menghasilkan **2 hasil palsu**: keduanya bukan penghapusan (kata `on delete set null` dan kolom metadata `rc.delete_rule` pada kueri skema). Penulisan peran **tidak tampil** di `--pretend` (kueri `exists` mengembalikan false pada mode pretend), jadi jangan menyimpulkan peran tidak akan dibuat.

**Rollback dan peringatannya**: `migrate:rollback --step=2` membuang status nonaktif (akun yang sedang dinonaktifkan bisa masuk lagi di kode lama yang tidak mengenal kolom itu) dan peran superadmin (pemegangnya tetap admin). Lihat bagian 14 untuk langkah pengamanan.

## 9. Perintah artisan `pengguna:jadikan-superadmin`

```
php artisan pengguna:jadikan-superadmin <email pemilik>          # konfirmasi interaktif, bawaan "tidak"
php artisan pengguna:jadikan-superadmin <email pemilik> --force  # tanpa konfirmasi (non-interaktif)
```

- Menolak (keluar 1, pesan Indonesia): migrasi belum berjalan ("Jalankan php artisan migrate lebih dulu"), email tidak ada (perintah **tidak membuat akun**), akun nonaktif (aktifkan dulu lewat panel), konfirmasi dijawab tidak atau tanpa terminal interaktif dan tanpa `--force` ("Dibatalkan", tidak ada perubahan).
- Akun yang **bukan admin** (peserta, instruktur, tanpa peran) **ditolak secara bawaan, juga dengan `--force`** (keluar 1, tanpa perubahan, sebelum pertanyaan konfirmasi): salah ketik email yang kebetulan milik peserta tidak boleh memberi superadmin (temuan tinjauan, usulan N14). Ops yang memang yakin menambahkan `--izinkan-bukan-admin`: ringkasan tetap menampilkan peran sekarang dan peringatan "akun ini bukan admin", dan tanpa `--force` konfirmasi tetap ditanyakan. Akun yang sudah memegang `superadmin` tanpa `admin` (data menyimpang) boleh diperbaiki tanpa opsi. **Langkah rilis**: akun pemilik di produksi diharapkan sudah admin; bila perintah menolaknya dengan alasan "bukan admin", periksa dulu bahwa email yang diketik benar, baru ulangi dengan `--izinkan-bukan-admin`.
- Memasang `admin` dan `superadmin` **tanpa melepas peran lain**; peran `superadmin` dibuat bila belum ada; **idempoten** (sudah superadmin dan admin: "Tidak ada yang diubah", tanpa log kedua; juga bila proses lain mendahului di antara pemeriksaan dan penulisan: layanan mengembalikan false dan perintah tidak mencetak "Selesai"); superadmin tanpa `admin` diperbaiki.
- Log `user.superadmin_granted` dengan `pelaku` = `console` dan `target` = id (email tidak dicatat).
- Email dinormalisasi (huruf kecil, tanpa spasi).

## 10. Hapus permanen dihilangkan (U4, U5)

| Jalur | Sebelum | Sesudah |
|---|---|---|
| `UserManager::delete` (aksi Livewire yang bisa dipanggil klien) | hapus permanen berantai | **penolak**: toast "Akun tidak dapat dihapus. Gunakan Nonaktifkan...", tidak menyentuh baris apa pun untuk id apa pun (usulan N20: dipertahankan agar tab lama tidak 500) |
| `DELETE /profile` | peserta dan akun tanpa peran bisa menghapus akunnya | **403 untuk semua peran**, sebelum validasi kata sandi, tanpa efek samping (usulan N12); halaman profil: kartu penjelasan + tautan Pusat Bantuan (penanda `data-profil-akun-staf` dan kalimat L-13a dipertahankan) |
| `Admin\UserController` (kode mati, tanpa rute) | `destroy` memanggil `$user->delete()` | **dihapus**, beserta `resources/views/admin/users/{index,create,edit}.blade.php` dan `profile/partials/delete-user-form.blade.php` |
| `users:prune-guest` (konsol) | menghapus akun tamu yang tak pernah dipakai (dry-run bawaan, butuh `--force` dan konfirmasi); **tidak menyaring peran maupun kursus**: akun tamu yang kemudian dijadikan instruktur (perubahan peran tidak mengubah `updated_at`) ikut terhapus beserta kursus, enrollment, dan transaksinya lewat FK cascade (terbukti di tinjauan, temuan E-1) | **dijaga** (usulan N20): kandidat hanya akun yang murni peserta (tanpa peran atau hanya `student`), tanpa kursus (`courses.instructor_id`), dan belum dinonaktifkan; semua syarat dievaluasi ULANG saat menghapus (sesudah konfirmasi). Tetap satu-satunya penghapus baris users yang tersisa, dijaga tes pemindai `app/` dan `routes/` dengan daftar putih satu berkas |

Penghapusan data pribadi atas permintaan pengguna adalah prosedur terpisah oleh superadmin/ops (U5), di luar L-13.

## 11. Jalur login dan sesi yang dicakup

Framework: Breeze (bukan Fortify), satu guard `web`, Sanctum untuk token. Akun nonaktif ditolak di satu titik bersama per lapis (semua membaca **atribut** model, tanpa SQL ke kolom baru, sehingga kode yang terpasang sebelum migrasi tidak pernah membuat login 500; usulan N16):

| Jalur | Titik penolakan |
|---|---|
| Kata sandi (+ ingat-saya) | `LoginRequest` memakai `Auth::attemptWhen`: ditolak SEBELUM sesi dibuat, baris pengguna tidak disentuh. Pesan khusus "Akun Anda dinonaktifkan. Hubungi admin untuk mengaktifkannya kembali." hanya bila kata sandi benar (selalu satu pemeriksaan kata sandi); selain itu pesan umum yang sama dengan kata sandi salah (usulan N18) |
| Tautan masuk (magic link) | `MagicLinkService::eligible` menolak akun nonaktif; `send`, `show`, `consume` memanggilnya, jadi tautan yang diterbitkan **sebelum** dinonaktifkan pun tidak berlaku; respons permintaan tetap seragam |
| Login API | `Api\AuthController` memakai `Kewenangan::admin` (false bagi nonaktif); satu pesan generik 401 |
| Token Sanctum | `Sanctum::authenticateAccessTokensUsing` menolak token milik akun nonaktif; token juga **dicabut** saat dinonaktifkan |
| Sesi yang sedang berjalan | middleware `TolakAkunNonaktif` di grup `web` (`bootstrap/app.php`), menjangkau semua permintaan web termasuk `/livewire/update` dan unggahan Livewire, apa pun driver sesinya, **pada permintaan pertama dari sesi itu sesudah akunnya dinonaktifkan** (lihat catatan driver di bawah). Permintaan Livewire dijawab jawaban Livewire berisi efek `redirect` ke halaman masuk (snapshot klien dikembalikan apa adanya; peramban pindah sekali dan pesan tampil; N18); web biasa dialihkan; klien JSON lain dan unggahan 401. Tanpa kueri tambahan |
| Cookie ingat-saya lama | `remember_token` diputar saat dinonaktifkan; bila tidak sempat diputar, middleware yang menolak (keduanya diuji) |
| Registrasi, checkout tamu, reset kata sandi, verifikasi email | tidak ada sesi baru bagi akun nonaktif: registrasi dengan email yang sama ditolak (unik), checkout tamu menampilkan "sudah punya akun" tanpa login; reset kata sandi **tidak diblokir** (tidak memberi sesi) |
| `api.key` (server ke server), impersonasi | bukan identitas pengguna / tidak ada |

Pencabutan saat dinonaktifkan: baris `sessions` (efektif hanya untuk driver `database`), `login_links`, token API, dan putaran `remember_token`. Driver sesi produksi tidak diketahui; bawaan proyek (`config/session.php` dan `.env.example`) adalah `database`. Perilaku per driver (terukur di Chromium dan `php -S`, temuan tinjauan E-2 dan R1; usulan N22):

| Driver | Tab/sesi lama sesudah akun dinonaktifkan | Bila akun diaktifkan kembali |
|---|---|---|
| `database` (bawaan) | baris `sessions` sudah dihapus, jadi permintaan berikutnya adalah tamu: halaman biasa dialihkan ke halaman masuk **tanpa** pesan khusus, sedangkan permintaan Livewire dari tab lama dijawab 419 dan Livewire menampilkan dialog bawaannya dalam bahasa Inggris ("This page has expired..."); sesudah memuat ulang mereka berada di halaman masuk. Akses tetap terputus | sesi lama **tidak** hidup lagi (barisnya sudah hilang) |
| `file`, `redis`, `cookie` (bukan `database`) | tidak ada baris yang bisa dihapus; `TolakAkunNonaktif` memutus sesi pada permintaan **pertama** dari sesi itu sesudah dinonaktifkan: pesan "Akun Anda dinonaktifkan" tampil, tanpa galat konsol | **jendela sempit**: bila akun diaktifkan kembali sebelum pemiliknya membuat satu permintaan pun, sesi lama masih sah dan hidup lagi (cookie ingat-saya tetap mati karena `remember_token` diputar). Terukur dengan `SESSION_DRIVER=file` |

Konsekuensi: sebelum rilis, **pastikan `SESSION_DRIVER=database` di `.env` produksi** (lihat bagian 14). Bila bukan, jaminan "sesi diputus" berlaku penuh selama akun tetap nonaktif, tetapi aktifkan kembali dengan cepat dapat menghidupkan sesi lama; tutup dengan beralih ke driver `database` atau, bila perlu, tugas terpisah (penanda versi sesi per akun). Dialog bahasa Inggris pada driver `database` adalah perilaku bawaan Livewire untuk sesi yang hilang (berlaku juga bagi sesi yang kedaluwarsa biasa); penangan 419 berbahasa Indonesia di semua layout adalah tugas terpisah. Klaim Chromium 29 dari 29 di bagian 16 diukur dengan `SESSION_DRIVER=file`; jalur `database` diukur terpisah (temuan R1) dan hanya dicatat di sini.

## 12. Tes lama yang SENGAJA berubah (aturan 2), satu per satu

Hanya **2 berkas, 6 tes**; semuanya mengunci perilaku "hapus akun mandiri" yang sengaja diubah (U4, N12). Perubahan minimal, asersi pengganti **lebih ketat** (tidak bergantung pada kata sandi), dan tanpa tes yang dilewati atau dihapus:

| Berkas::tes | Alasan | Perubahan |
|---|---|---|
| `ProfileTest::test_user_can_delete_their_account` | mengunci hapus permanen akun mandiri | `DELETE /profile` dengan kata sandi benar: **403, pengguna tetap ada dan tetap login**; nama menjadi `test_user_cannot_delete_their_account` |
| `ProfileTest::test_correct_password_must_be_provided_to_delete_account` | mengunci "kata sandi wajib benar untuk hapus akun" (galat validasi `userDeletion`) | kata sandi salah: **403 (bukan galat validasi), tanpa galat sesi, pengguna tetap ada**; menjadi `test_wrong_password_cannot_delete_account_either` |
| `HapusAkunMandiriStafTest::test_peserta_tetap_bisa_menghapus_akunnya_sendiri_sampai_l13b` | menyatakan peserta masih bisa | peserta berdata (enrollment, transaksi `paid`, sertifikat): 403, **hitungan baris semua tabel identik**; menjadi `test_peserta_ditolak_menghapus_akunnya_sendiri` |
| `HapusAkunMandiriStafTest::test_pengguna_tanpa_peran_tetap_bisa_dan_kata_sandi_salah_tetap_galat_validasi` | idem untuk akun tanpa peran | 403 untuk kata sandi salah maupun benar; baris tetap; menjadi `test_pengguna_tanpa_peran_ditolak_untuk_kata_sandi_salah_maupun_benar` |
| `HapusAkunMandiriStafTest::test_peserta_bukan_pemilik_kursus_dan_peserta_yang_pernah_membeli_tidak_terpengaruh` | idem untuk peserta ber-enrollment | 403; kursus dan enrollment utuh; menjadi `test_peserta_bukan_pemilik_kursus_dan_peserta_yang_pernah_membeli_juga_ditolak` |
| `HapusAkunMandiriStafTest::test_halaman_profil_peserta_dan_pengguna_tanpa_peran_tetap_menampilkan_tombol_hapus_akun` | mengunci tombol/modal "Hapus Akun Saya" di profil peserta | asersi dibalik: **tidak ada** tombol, modal, "Zona Bahaya", atau `showDeleteModal`; penanda `data-profil-akun-staf`, kalimat penjelasan, dan tautan Pusat Bantuan **ada**; menjadi `test_halaman_profil_peserta_dan_pengguna_tanpa_peran_tidak_menampilkan_tombol_hapus_akun` (+ docblock berkas diperbarui) |

Empat tes lain di `HapusAkunMandiriStafTest` (instruktur pemilik, instruktur tanpa kursus dan admin, mantan instruktur, penolakan sebelum validasi) dan tes profil staf **lulus tanpa diubah**. `git diff --name-status 7cc1558...HEAD -- tests` hanya memuat `A` kecuali kedua berkas itu (`M`). **Tambahan PR #66 (bagian 19.5) mengubah dua tes lama lagi** (`KategoriAdminSajaTest`, `FmsL7cDocsTest`), masing-masing satu metode, dengan alasan dan asersi pengganti di sana.

**Tes lama yang berisiko tetapi dirancang tidak berubah (terbukti lulus di suite penuh)**: `PenjagaSeedProduksiTest` (migrasi peran bersyarat; terukur patah bila tanpa syarat), `GuestCheckoutTest`/`GuestCheckoutAuditFixesTest` (`UserManager` atas pengguna tanpa peran: log `admin.user_email_changed` dan pencabutan sesi/tautan/token/remember dipertahankan persis), `InstructorAuthorizationTest`/`PesertaTanpaAksesAdminTest`/`PeranBerubahDiTengahSesiTest` (penjaga kelas `UserManager` kini `MewajibkanGate`, sama-sama berjalan per permintaan), `ApiAuthLoginTest`/`ApiAuthGetDeprecationTest`, tes tautan masuk, `tests/Feature/Auth/*`, `LocaleIndonesiaTest`. Catatan: `LocaleIndonesiaTest::test_pagination_navigation_is_indonesian` bergantung urutan bila subset dijalankan dengan urutan tertentu (pra-ada di HEAD murni, bukan regresi L-13b); jangan memakai subset berurutan sebagai bukti hijau, pakai suite penuh.

## 13. Tes baru (912, semua berkas baru di `tests/Feature/Akun`)

| Berkas | Tes | Isi |
|---|---|---|
| `UserPolicyTest` | 102 | matriks berdata aktor (tamu, peserta, instruktur, admin, superadmin, admin nonaktif, superadmin nonaktif) x target (peserta, tanpa peran, instruktur, admin, superadmin, diri sendiri) x sepuluh kemampuan, ditulis tangan dari instruksi; metode kebijakan = Gate; tingkat akun; `superadmin()` gagal-tutup; `punyaPeran` false bagi nonaktif |
| `MatriksAkunLivewireTest` | 290 | aksi **nyata** lewat `UserManager` x aktor x target (edit, simpan nama, simpan peran, nonaktifkan, aktifkan, jadikan/cabut superadmin, membuat akun per peran): diizinkan = efek, ditolak = 403 dan **nol efek samping** (baris semua tabel dan sidik akun identik); pemegang snapshot ditolak di SETIAP aksi; replay `/livewire/update` HTTP nyata |
| `EskalasiHakTest` | 34 | payload peran palsu (admin, superadmin, larik, huruf besar, spasi), `userId` terkunci, target dipromosikan di antara membuka modal dan menyimpan, urutan ubah-peran-lalu-simpan, kata sandi admin lain, U7, mass assignment (`deactivated_*`, peran; juga `PATCH /profile`), id tidak sah, id teks diri sendiri |
| `NonaktifkanAkunTest` | 19 | siapa menonaktifkan siapa, pelaku tercatat, idempoten, diri sendiri, superadmin terakhir (dua lapis), dua superadmin saling menonaktifkan, pelaku dimuat ulang, data utuh dan sertifikat tetap terverifikasi di halaman publik, `deactivated_by` NULL bila pelaku dihapus, log tanpa data pribadi, daftar dan penyaring |
| `SuperadminPeranTest`, `SeedTanpaSuperadminTest` | 11, 1 | dua peran terpasang, cabut hanya `superadmin`, dua langkah, target nonaktif, log lama dan baru, tidak ada superadmin otomatis (factory, registrasi, akun tamu, seeder, `users.json`), superadmin lolos rute `role:admin`, `TransactionPolicy`, login API, `User::role('admin')` |
| `JadikanSuperadminCommandTest` | 15 | konfirmasi ya/tidak, `--force`, non-interaktif, email tak ada atau nonaktif, peserta/instruktur/tanpa peran **ditolak walau dengan `--force`** dan sebelum konfirmasi, `--izinkan-bukan-admin` (peringatan, konfirmasi, peran lain tidak dilepas, tidak melonggarkan penolakan nonaktif/tak ada), nilai kembali false dari layanan tidak dicetak "Selesai", idempoten, perbaikan, peran dibuat bila belum ada, log konsol tanpa email |
| `AkunNonaktifLoginTest` | 22 | kata sandi, tautan masuk (diterbitkan sebelum dinonaktifkan), API, token Sanctum (dicabut dan ditolak callback), sesi berjalan, `/livewire/update` (efek redirect, 302, 401), cookie ingat-saya, pencabutan akses, registrasi, reset kata sandi, checkout tamu |
| `InstrukturNonaktifTest` | 13 | kursus tetap tayang, halaman program memuat fasilitator, peserta membuka kelas/kuis/Pre/Post-Test, sertifikat terverifikasi, penanda, pilihan instruktur (aktif + saat ini berlabel), validasi, pemindahan, notifikasi |
| `HapusPermanenDihilangkanTest` | 19 | `delete` tidak menghapus apa pun (Livewire dan HTTP nyata), `DELETE /profile` 403 untuk semua peran, profil tanpa tombol, kode mati hilang, **tidak ada rute HTTP penghapus baris users** (satu-satunya DELETE terkait akun adalah `/profile`; rute pengguna lama tidak menghapus lewat DELETE/POST/PUT/PATCH), pemindai `app/` **dan `routes/`** |
| `PangkasAkunTamuStafTest` | 6 | `users:prune-guest` (temuan E-1): tamu murni tetap kandidat; tamu yang dijadikan instruktur pemilik kursus, admin, atau superadmin, pemegang kursus tanpa peran instruktur, dan tamu nonaktif **tidak** terpangkas dan baris semua tabel identik; syarat dievaluasi ulang saat menghapus (perubahan disisipkan antara laporan dan penghapusan) |
| `PerbaikanTinjauanAkunTest` | 11 | tes penguat mutan yang selamat dan celah tinjauan: otorisasi ulang `PengelolaAkun::perbarui` tanpa peran, semua peristiwa akun berlevel `info`, mutex peran `superadmin` dikunci sebelum baris pengguna (enam operasi), superadmin tanpa admin tidak layak tautan masuk, `$refresh`/render `UserManager` ditolak bagi pemegang komponen yang kewenangannya dicabut atau yang dinonaktifkan |
| `MigrasiAkunNonaktifTest` | 9 | lihat bagian 8; termasuk perilaku kode yang terpasang SEBELUM migrasi |
| `PenjagaStrukturAkunTest` | 10 | Gate terdaftar dengan baris matriks, `UserManager` memakai `MewajibkanGate`, rute `can:`, berkas L-13b tanpa `hasRole`, daftar putih penulis peran, middleware di grup `web` |
| Kolom Superadmin matriks: tujuh subkelas (`MatriksKewenanganSuperadminTest` 178, `CoursePolicySuperadminTest` 90, `HapusKursusSuperadminTest` 33, `PerbaikanTinjauanSuperadminTest` 13, `KategoriSuperadminTest` 13, `SidebarSuperadminTest` 12, `PenguatanMutasiSuperadminTest` 11) | 350 | seluruh tes L-13a (tidak diubah, tidak disalin) dijalankan ulang dengan aktor `admin` = superadmin lewat trait `AdminSebagaiSuperadmin` |

Pemetaan ke instruksi bagian 5: butir 1 (matriks berdata): `UserPolicyTest`, `MatriksAkunLivewireTest`, tujuh subkelas; butir 3 (kategori): `KategoriSuperadminTest` (+ L-13a); butir 4 (akun): `MatriksAkunLivewireTest`, `EskalasiHakTest`, `NonaktifkanAkunTest`, `AkunNonaktifLoginTest`; butir 5 (superadmin): `JadikanSuperadminCommandTest`, `SuperadminPeranTest`, `NonaktifkanAkunTest`; butir 6 (tidak ada hapus permanen): `HapusPermanenDihilangkanTest`, `PangkasAkunTamuStafTest`; butir 7 (instruktur nonaktif): `InstrukturNonaktifTest`; butir 8: bagian 16. Semua tes baru lulus di MariaDB **dan** MySQL 8, tanpa kolom JSON (urutan kunci MySQL 8 tidak berpengaruh), tanpa HTTP luar, tanpa pembekuan waktu.

## 14. Langkah rilis dan rollback (cPanel tanpa SSH)

**Urutan resmi (instruksi 6):** migrasi (kolom nonaktif + peran superadmin) -> kode -> `php artisan pengguna:jadikan-superadmin <email pemilik>` -> `php artisan permission:cache-reset`.

Sebelum deploy:
- Tentukan email superadmin pertama (akun pemilik). **Jangan** menuliskannya di repo, PR, atau dokumen; berikan langsung kepada ops. Akun itu diharapkan sudah **admin**: perintah menolak akun yang bukan admin (bagian 9); bila ditolak, periksa ketikan email, baru pakai `--izinkan-bukan-admin`.
- Periksa `SESSION_DRIVER` di `.env` produksi. Dianjurkan `database` (bawaan proyek): pada driver lain sesi lama bisa hidup lagi bila akun yang dinonaktifkan diaktifkan kembali sangat cepat (bagian 11, usulan N22).
- `bash ~/backup-lms.sh <VERSI> --db-saja` (argumen `<VERSI>` wajib, persis `docs/SOP-RILIS-CPANEL.md`), lalu `php artisan migrate --pretend` (bandingkan dengan bagian 8: dua `alter table`, satu `add constraint ... on delete set null`; abaikan 2 hasil palsu pada grep `delete`; penulisan peran tidak tampil di `--pretend`).

Deploy:
1. `php artisan migrate --force` (dua migrasi). Catatan: **SOP baku memasang kode lebih dulu lalu migrasi**; kedua urutan aman (usulan N16): kode yang terpasang sebelum migrasi tidak merusak login dan menolak fitur nonaktif dengan pesan, dan hapus permanen sudah tertutup sejak kode terpasang.
2. Pasang kode (branch ini memuat L-13a dan L-13b). Kosongkan cache tampilan (`storage/framework/views`) karena Blade pengguna, profil, dan kursus berubah. `public/build` **tidak perlu** dibangun ulang (tanpa kelas Tailwind baru).
3. `php artisan pengguna:jadikan-superadmin <email pemilik>` (konfirmasi interaktif, atau `--force` bila lewat panel cPanel yang tidak interaktif).
4. `php artisan permission:cache-reset`.

Sesudah deploy:
- Masuk sebagai superadmin, buka **Users**: periksa daftar akun admin yang ada; **admin yang tidak lagi aktif dinonaktifkan oleh superadmin**; periksa instruktur dan kursusnya (kursus yang dulu mereka buat tetap milik mereka).
- Uji login akun nonaktif (pesan khusus), uji akun admin biasa (tidak ada tombol pada akun admin/superadmin).
- **Beri tahu admin**: tombol Hapus berganti Nonaktifkan; admin tidak lagi mengelola akun admin lain (hanya superadmin); **muat ulang tab Users yang terbuka** (tab lama yang menekan Hapus mendapat pesan, bukan galat).
- Kueri pemeriksaan (tanpa email): superadmin tanpa admin (data menyimpang; perintah artisan memperbaikinya) dan akun nonaktif:

```sql
SELECT u.id FROM users u
JOIN model_has_roles m ON m.model_id = u.id AND m.model_type = 'App\\Models\\User'
JOIN roles r ON r.id = m.role_id AND r.name = 'superadmin'
WHERE NOT EXISTS (SELECT 1 FROM model_has_roles m2 JOIN roles r2 ON r2.id = m2.role_id AND r2.name = 'admin'
                  WHERE m2.model_id = u.id AND m2.model_type = 'App\\Models\\User');

SELECT id FROM users WHERE deactivated_at IS NOT NULL;
```

**Rollback**: (1) kode: deploy ulang commit sebelumnya (SOP bagian 9) hanya bila perlu. **Sebelum itu**, catat `SELECT id FROM users WHERE deactivated_at IS NOT NULL;` dan kunci akun-akun itu (kata sandi acak, hapus sesi), karena kode lama tidak mengenal kolom nonaktif dan mereka akan bisa masuk lagi. (2) skema: `php artisan migrate:rollback --step=2` membuang status nonaktif dan peran superadmin (pemegangnya tetap admin); data lain utuh. **Roll-forward lebih disukai** daripada rollback. Tidak ada data akun, transaksi, atau sertifikat yang hilang oleh rilis ini.

## 15. Sisa `hasRole` / `@role` / `role:` (tidak diubah L-13b)

`hasRole` dipanggil **hanya** di `Kewenangan::periksaPeran` untuk kewenangan; berkas yang disentuh L-13b tidak memuat pemeriksaan peran langsung (dijaga `PenjagaStrukturAkunTest`). Sisa (perilakunya sesuai matriks; superadmin lolos semuanya karena memegang `admin`; akun nonaktif tidak sampai ke sini karena sesinya diputus oleh middleware):

| Tempat | Pemeriksaan | Catatan |
|---|---|---|
| `routes/web.php` grup `role:admin` | enrollment, kode alumni, promo, pusat bantuan, transaksi, outbox FMS, In-House (rute pengguna sudah `can:pengguna.kelola`) | sisa |
| ~~`Livewire/Classroom/Show.php:89,164`, `Hooks/EnforceCourseAccess.php:37`, `LessonDocumentController.php:17`, `LessonTaskDownloadController.php:17`~~ | admin atau instruktur mana pun = pratinjau | **SELESAI di PR #66 (N5)**: Gate `kursus.lihat-kelas` lewat `AksesKelas` (bagian 19) |
| ~~`SubmissionDownloadController.php`~~; `TransactionExportController.php:28`, `InhouseRequestExportController.php:25` | admin / instruktur pemilik | `SubmissionDownloadController` **selesai** (Gate `kursus.nilai-peserta`, N26); dua ekspor admin-saja sisa |
| `Admin/FmsOutboxDetail.php:164`, `Services/Fms/FmsOutboxActions.php:63`, `Policies/TransactionPolicy.php:17`, `Services/CheckoutService.php:1188` (`User::role('admin')`) | admin | sisa; **kode uang/FMS tidak disunting** |
| `Livewire/HelpCenter/Index.php` (4 tempat), `Livewire/Admin/Dashboard.php:61` (`User::role('student')->count()`, angka agregat) | admin / hitungan | sisa |
| `components/admin/queue-alert`, `midtrans-config-alert` | banner admin | sisa |
| ~~`components/frontend/navbar`, `mobile-menu`, `layouts/classroom` (2), `layouts/program`, `livewire/classroom/show.blade.php:260`, `AuthenticatedSessionController:32`~~ | tautan "ke panel", kunci Post-Test untuk staf | **SELESAI di PR #66 (N5, N26)**: Gate `panel.masuk`, `Kewenangan::stafPanel`, dan `$isPreviewMode` |
| `sidebar.blade.php:183` (`@role('admin')` di dalam komentar Blade) | komentar mati | sisa |

Selesai di L-13b dan keluar dari daftar sisa L-13a: `MagicLinkService`, `Api\AuthController`, `UserManager` dan tampilannya, `profile/edit.blade.php`, `Admin\UserController` (dihapus).

**Sesudah tambahan PR #66:** `hasRole`/`hasAnyRole` di `app`, `resources`, dan `routes` turun dari 25 menjadi **11** pemanggilan (pusat bantuan 4, `FmsOutboxDetail`, `FmsOutboxActions`, `TransactionExportController`, `InhouseRequestExportController`, `TransactionPolicy`, `queue-alert`, `midtrans-config-alert`; semuanya admin-saja di domain lain, dan dua di antaranya di kode FMS yang tidak boleh disentuh), dan pasangan `['admin', 'instructor']` turun dari **12 menjadi 0**. Nol itu dijaga tes struktur secara global (`PenjagaStrukturKelasTest`, tanpa daftar pengecualian).

## 16. Hasil verifikasi

> Angka bagian ini adalah untuk ujung `795199f` (sebelum tambahan PR #66). Hasil sesudah tambahan ada di bagian 19.8.

Basis: ujung L-13a `7cc1558`, 5170 tes, 0 gagal di MariaDB dan MySQL 8. Hasil sah: 0 gagal di kedua DB; lulus = 5170 + 912 tes baru = **6082** (enam tes lama yang diubah tidak mengubah jumlah). 890 tes baru berasal dari tahap implementasi dan 22 dari tahap perbaikan sesudah tinjauan (bagian 18). `git diff --name-status 7cc1558...HEAD -- tests` hanya memuat `A` kecuali dua berkas tes lama yang sengaja berubah (bagian 12); diff kode uang D3, `Enrollment.php`, FMS, `config`, `phpunit.xml`, `.github`, dan `composer.*` terhadap `7cc1558` kosong (0 byte).

| DB | Lulus | Gagal | Durasi | Catatan |
|---|---|---|---|---|
| MariaDB 10.11.14 | **6082** | **0** | 662.94 dtk | suite penuh (`php artisan test`), `env -i`, DB dan storage sendiri; kode komit `0dfac38` (komit sesudahnya hanya dokumen). Jalan pertama (kode `6c04d5d` ditambah perubahan komentar yang kemudian dikomit): 6082 lulus, 0 gagal, 682.55 dtk |
| MySQL 8.0.46 (port 3307) | **6082** | **0** | 886.99 dtk | suite penuh, `env -i`, DB dan storage sendiri; kode komit `0dfac38` |

Angka sebelum tahap perbaikan (tahap implementasi, kode `f2bd765`): 6060 lulus, 0 gagal di kedua DB.

**Uji mutan** (penjaga dirusak sementara satu per satu di MariaDB, tes terarah harus gagal, lalu dikembalikan lewat `git checkout`): **19 dari 19 mutan terbunuh.** Mutan: admin boleh menyentuh admin; layanan tidak menolak diri sendiri; validasi peran menerima admin/superadmin; `userId` tidak terkunci; middleware sesi nonaktif lepas dari grup `web`; `attemptWhen` diganti `attempt`; `UserManager::delete` menghapus; `DELETE /profile` menghapus lagi; hitungan superadmin lain selalu benar; `punyaPeran` mengabaikan status nonaktif; `eligible` tanpa cek nonaktif; callback Sanctum dihapus; pelaku tidak dimuat ulang; `akun.ubah` dihapus dari simpan; token ingat-saya tidak diputar; instruktur nonaktif boleh dipilih baru; jadikan superadmin atas peserta lolos; `superadmin()` tanpa syarat admin; pencabutan superadmin ikut melepas admin.

**Audit mutasi independen** (45 mutan pada logika produksi L-13b di salinan di luar repo, 1720 tes terarah per mutan): 41 terbunuh, 4 selamat (skor 91,1%): H02 (rute DELETE di `routes/web.php` tak terlihat pemindai), S15 (mutex baris peran), L03 (tautan masuk bagi superadmin tanpa admin), G03 (log peristiwa diturunkan ke `debug`). Keempatnya bukan mutan setara; kini **semuanya terbunuh oleh tes tambahan** (bagian 18), dan tiap tes dibuktikan gagal pada mutannya di tahap perbaikan (juga RT-1 dan U05).

**Chromium (1366x768, MariaDB sementara, aset CDN luar dipalsukan, server `php -S` dengan router Laravel, `SESSION_DRIVER=file`): 29 dari 29 pemeriksaan lulus, 0 galat dan 0 peringatan konsol.** Mencakup: lencana peran dan Nonaktif, baris sendiri berlabel Anda, tombol per peran, pilihan peran modal (superadmin: Peserta, Instruktur, Admin; admin: Peserta, Instruktur), dialog konfirmasi menyebut kursus yang tetap tayang, toast sukses, penyaring status, penanda "Instruktur nonaktif" dan pilihan instruktur berlabel di daftar kursus, sesi admin yang dinonaktifkan dialihkan ke halaman masuk pada permintaan Livewire berikutnya dengan pesan tampil, login akun nonaktif (pesan khusus dan pesan umum), profil peserta (kartu penjelasan tanpa tombol hapus), peserta tetap membuka kelas dan halaman publik kursus milik instruktur nonaktif. Pengukuran ini memakai driver sesi `file`; jalur driver `database` (dialog kedaluwarsa bawaan Livewire) dibahas di bagian 11 dan usulan N22. Sesudah tinjauan, tampilan 390 px daftar kursus diukur ulang di Chromium: chip "Instruktur nonaktif" tidak keluar dari paragrafnya dan halaman tidak meluber (`scrollWidth` = `clientWidth` = 390). Satu temuan Chromium diperbaiki sebelum selesai: jawaban 302 untuk permintaan Livewire menghabiskan pesan galat dan menimbulkan galat konsol, diganti jawaban efek `redirect` (usulan N18).

## 17. Belum terverifikasi (jujur)

- **Konkurensi nyata** mutex baris peran `superadmin` (dua proses serentak) tidak diukur; kueri `lockForUpdate` valid di kedua DB dan urutan berurutan diuji. Jaminan "superadmin terakhir" tidak bergantung padanya (bagian 6: struktural + pemeriksaan eksplisit).
- **PHP 8.2 sungguhan** tidak tersedia di sandbox (8.3.6); kode dan tes dipindai agar tidak memakai fitur 8.3.
- **GitHub CI** tidak dijalankan; replika lokal MySQL 8.0.46 dipakai.
- **Driver sesi produksi** tidak diketahui. Diuji: `array` (tes), `file` dan `database` (`php -S` + curl: aktifkan-kembali dan permintaan Livewire dari tab lama; Chromium hanya `file`), dan pencabutan baris `sessions` (tes); `redis` tidak dijalankan. Perilaku per driver dan batasnya ada di bagian 11 (usulan N22).
- **Beban/kinerja** middleware pada setiap permintaan web dan waktu respons login tidak diukur (desain: tanpa kueri tambahan; sesi memuat pengguna sekali).
- **Bundel Tailwind produksi** tidak diperiksa (hanya bundel di repo); tanpa kelas baru.
- **Tampilan** 1366 px dan mode terang; 390 px hanya daftar kursus yang diukur ulang (chip), sedangkan tabel Users di 390 px menggulir ke samping di dalam kartunya (pola `overflow-x-auto` yang sudah ada sebelum L-13b; lencana Nonaktif dan tombol Aksi dijangkau dengan menggulir) dan tidak diubah.
- **Perubahan tampilan email/notifikasi** tidak ada; notifikasi ke instruktur nonaktif hanya diuji lewat `via()` dan `notify()`.
- **Akun nonaktif masih bisa membeli lewat API enroll web utama atau menerima email pengingat konsol, dan reset kata sandi tetap mengirim email** (N18, N19): disengaja karena berada di kode uang/FMS dan perintah massal di luar cakupan.
- **Retensi log 14 hari** (N17): perubahan peran lebih tua tidak terlacak selain kolom `deactivated_*`.
- **Rollback kode sesudah ada akun nonaktif** mengaktifkan mereka secara efektif (kode lama tidak mengenal kolom): hanya dimitigasi prosedur di bagian 14.
- Superadmin dapat menonaktifkan superadmin lain tanpa persetujuan (hanya "bukan terakhir" yang dijaga), sesuai instruksi 3.3.

## 18. Tindak lanjut tinjauan dan audit mutasi

Tinjauan independen (matriks, eskalasi hak, migrasi dan tampilan) melaporkan 15 temuan, ditambah audit mutasi (bagian 16). Setiap temuan direproduksi lebih dulu; yang terbukti diperbaiki dengan tes yang **gagal dulu lalu lulus** di MariaDB dan MySQL 8. Tidak ada tes lama (`origin/main` atau L-13a) yang diubah oleh tahap ini. Dua berkas tes milik L-13b sendiri diperluas (`HapusPermanenDihilangkanTest`, `JadikanSuperadminCommandTest`), dan satu tes L-13b ("peserta diizinkan" pada perintah superadmin) diganti karena perilaku yang dikuncinya sengaja dibalik (N14).

| ID | Temuan | Hasil |
|---|---|---|
| **E-1** (major) | `users:prune-guest --force` menghapus akun tamu yang sudah dijadikan instruktur, dan FK cascade ikut menghapus kursus, enrollment, serta transaksinya | **Diperbaiki** (terbukti dengan reproduksi): kandidat hanya akun yang murni peserta, tanpa kursus, dan belum nonaktif; syarat dievaluasi ulang saat menghapus; `PangkasAkunTamuStafTest` (6). Bagian 10 dan N20 dikoreksi (teks awal "tidak diubah" keliru) |
| **E-2** (minor) | Driver sesi non-`database`: sesi lama hidup lagi bila akun diaktifkan kembali sebelum permintaan pertama pemiliknya | **Terbukti** (`php -S`: `file` 200, `database` 302). Tidak ada kode tambahan; didokumentasikan (bagian 11 dan 14, N22) dengan anjuran `SESSION_DRIVER=database` |
| **R1** (minor) | Driver `database`: tab lama mendapat dialog kedaluwarsa Livewire berbahasa Inggris dan halaman masuk tanpa pesan | **Terbukti** (419 pada `/livewire/update`; teks dialog ada di `livewire.js`). Pilihan (a): diterima dan didokumentasikan (N22); mempertahankan penghapusan baris `sessions` karena itulah yang membuat aktifkan-kembali tidak menghidupkan sesi lama pada `database`; klaim Chromium dikoreksi menyebut driver `file` |
| **RT-2, E-3, R3** (nit) | Perintah `pengguna:jadikan-superadmin --force` menerima peserta/instruktur sehingga salah ketik email memberi superadmin | **Diperbaiki**: akun bukan admin ditolak (juga dengan `--force`, sebelum konfirmasi) kecuali `--izinkan-bukan-admin`; bagian 9 dan N14 diperbarui; 5 tes baru |
| **R2** (nit) | Perintah mencetak "Selesai" walau layanan mengembalikan false (balapan) | **Diperbaiki**: nilai kembali dipakai; tes dengan layanan yang ditiru |
| **RT-1** (nit, mutan selamat) | Penjaga ulang `akun.ubah` di `PengelolaAkun::perbarui()` tanpa peran tidak dikunci tes | **Diperbaiki**: tes tingkat layanan (tujuh pasangan pelaku/target tak berwenang, nol efek); terbukti membunuh mutan |
| **H02, S15, L03, G03** (mutan selamat) | rute DELETE di `routes/web.php`; mutex peran; tautan masuk superadmin tanpa admin; log diturunkan ke `debug` | **Diperbaiki dengan tes**: tes rute HTTP + pemindai `routes/`; tes `DB::listen` untuk enam operasi; kasus data menyimpang; semua peristiwa akun berlevel `info`. Tiap tes terbukti gagal pada mutannya |
| **U05** (catatan audit) | Render/`$refresh` `UserManager` tidak terjaga tes L-13b bila penjaga hanya di `mount` | **Diperbaiki dengan tes** (dua tes: peran dicabut, akun dinonaktifkan; terbukti membunuh mutan). Catatan: tes snapshot HTTP lama sudah memuat `$refresh`, tetapi tidak gagal pada mutan itu (terukur); dugaan: middleware rute `can:pengguna.kelola` yang dipersistenkan Livewire menolaknya lebih dulu (tidak diperiksa lebih jauh) |
| **R4** (nit) | `backup-lms.sh --db-saja` tanpa argumen versi | **Diperbaiki** (bagian 14, sesuai `docs/SOP-RILIS-CPANEL.md`) |
| **R5** (nit) | 390 px: chip "Instruktur nonaktif" menempel ke tepi kartu; tabel Users melebar | **Sebagian**: baris instruktur kini `flex-wrap` (kelas sudah ada di bundel; diukur di Chromium). Tabel Users tidak diubah (pola `overflow-x-auto` yang sudah ada; dapat dijangkau dengan menggulir) |
| **RT-3** (nit) | Superadmin lebih sempit dari bunyi harfiah matriks (tak bisa menjadikan peserta/instruktur superadmin sekali jalan, tak bisa mengubah data superadmin lain) | **Tidak diubah, disengaja** (N14); kalimat peringatan untuk pemilik ditambahkan di N14 |
| **RT-4** (nit, di luar lingkup) | Rujukan ke `docs/INSTRUKSI-DEV-L13-PERAN-DAN-KEWENANGAN.md` yang tidak ada di repo | Rujukan **di dokumen ini** diperjelas (berkas ada di cabang kerangka L-13, bukan di branch ini); dokumen L13A milik L-13a tidak disentuh |
| **E-4** (nit) | Menimpa properti `#[Locked]` `userId` dijawab HTTP 500, bukan 403 | **Tidak diubah**: perilaku bawaan Livewire (`CannotUpdateLockedPropertyException`), tanpa perubahan data; hanya menambah derau log. Perlu diketahui bila kelak ada pemantauan galat 500 |
| **RT-5, R6** (nit, di luar lingkup) | `git archive` membuang `.github` (`export-ignore`) sehingga `FmsL7cDocsTest` gagal palsu di salinan arsip | **Artefak alat, bukan cacat repo**; tidak ada perubahan. Salin `.github` atau pakai `git worktree` bila membangun salinan peninjau |

## 19. Tambahan PR #66 sesudah audit: N5, N6, dan batas waktu CI

### 19.1 Latar

Audit PR #66 (`docs/AUDIT-PR66.md` di cabang `claude/brave-fermi-b9gfdv`) menyatakan kode L-13b aman dan lulus 6.082 tes di MySQL 8, tetapi PR belum bisa digabung: instruksi L-13 bagian 9 ("Tambahan untuk L-13b") menambahkan N5 dan N6 sesudah pengembang mulai, dan CI GitHub dibatalkan di menit ke-20 oleh batas waktu. Pemilik meminta tiga butir ditambahkan **ke PR dan branch yang sama** supaya L-13a dan L-13b dirilis satu paket: (A) N5, (B) N6, (C) `timeout-minutes` job tes menjadi 40. Keputusan N1 sampai N4, N7, N9, dan N10 disetujui sesuai saran auditor. Hal baru yang belum diputuskan ada di `docs/paket-e/USULAN-KEPUTUSAN-L13.md` (N23 sampai N31), dengan pilihan bawaan paling konservatif.

### 19.2 N5: instruktur hanya melihat kelas kursus miliknya atau yang sudah tayang

**Terukur sebelum perubahan** (probe sekali pakai di luar repo, HTTP dan `/livewire/update` nyata, MariaDB 10.11): instruktur B (bukan pemilik) membuka SEMUA bagian kelas DRAF milik A (beranda, pelajaran, kuis, tugas, Pre-Test, Post-Test, tugas akhir), mengunduh dokumen dan berkas tugasnya, dan lewat `/livewire/update` memulai kuis, Pre-Test, dan Post-Test (baris percobaan terbentuk). Selain empat lokasi yang disebut audit, dua jalur lain ternyata tertinggal: `Show::hydrate` tidak memeriksa ulang pratinjau staf, dan `SubmissionForm` tidak tercakup hook `EnforceCourseAccess`.

**Aturan sesudah perubahan:**

| Aktor | Kursus draf milik A | Kursus published milik A |
|---|---|---|
| Tamu, akun nonaktif | alih ke halaman masuk | idem |
| Peserta tak terdaftar, kedaluwarsa, mantan pemilik (peran dicabut) | aturan peserta lama, tidak berubah (alih ke halaman program atau dasbor; dokumen 403; pelajaran pratinjau terbuka, usulan N23) | idem |
| Peserta terdaftar | belajar seperti biasa, tidak berubah | idem |
| Instruktur pemilik | pratinjau staf (tanpa progres), tidak berubah | idem |
| **Instruktur LAIN** | **403 di semua jalur isi kelas** (halaman kelas, replay `/livewire/update`, dokumen, berkas tugas); tanpa efek samping | pratinjau staf tanpa progres, tidak berubah |
| Instruktur lain yang TERDAFTAR sebagai peserta | belajar sebagai peserta (usulan N24) | pratinjau staf, tidak berubah |
| Admin (juga superadmin) | semua, tidak berubah | semua, tidak berubah |

**Yang dibangun** (rincian dan alasan di usulan N5, N23 sampai N26):

- Gate `kursus.lihat-kelas` (`CoursePolicy::viewClassroom`): admin, pemilik yang MASIH berperan instruktur (N2), atau instruktur untuk kursus `published`; perbandingan ketat, jadi status lain apa pun menutup. Terdaftar di `GATE` dan `BARIS_MATRIKS`, jadi lolos tes struktur Gate L-13a tanpa mengubahnya. Tanpa Permission Spatie senama. Gate ini BUKAN izin belajar.
- `App\Support\AksesKelas::untuk()` menjawab `STAF`, `PESERTA`, atau `DITOLAK`. Satu kueri `exists` hanya untuk staf yang ditolak Gate; nol kueri tambahan bagi peserta dan staf yang lolos (diukur).
- Dipakai: `Classroom\Show::mount`, `Show::hydrate` (pratinjau diperiksa ulang di SETIAP permintaan), `EnforceCourseAccess` (kuis, Pre-Test, Post-Test, dan kini `SubmissionForm` untuk cabang staf), `LessonDocumentController`, dan `LessonTaskDownloadController` (403 sebelum tipe dan jalur berkas diperiksa, supaya tidak ada beda 403 dan 404 yang memetakan isi kursus draf).
- N26: `SubmissionDownloadController` memakai Gate `kursus.nilai-peserta`; tautan layout, navbar, menu seluler, dan alihan login memakai `panel.masuk` atau `Kewenangan::stafPanel`; `$canAccessPostTest` memakai `$isPreviewMode`.
- Id dari klien: kursus dan pelajaran dicari lewat slug yang diikat ke kursus (`$this->course->lessons()->where('slug', ...)->firstOrFail()`), `{lesson}` pada controller dipakai hanya sebagai kunci dan kursusnya diturunkan dari barisnya, dan properti `Show` yang menentukan mode (`course`, `isPreviewMode`, `isEnrolled`) berstatus `#[Locked]` (sudah demikian).

**Jalur isi kelas yang disapu** (hasil sapuan `route:list`, seluruh `app/Livewire`, `app/Http/Controllers`, dan `grep` peran): halaman kelas (`classroom.show`, termasuk 7 bentuk URL: beranda, pelajaran biasa, pelajaran pratinjau, kuis, tugas, Pre-Test, Post-Test, tugas akhir); komponen `QuizPlayer`, `PreTestPlayer`, `PostTestPlayer`, `SubmissionForm`; `lesson.document`; `lesson.task.download`; `submission.download` (sudah membatasi instruktur lain, kini lewat Gate). Tidak diubah karena tidak membuka isi kelas bagi staf: `course.completed` (hanya enrollment), halaman program publik dan `/api/v1/courses*` (hanya `published`), sertifikat (UUID publik), dan rute admin (`can:` per kursus + penjaga komponen L-13a; terukur 403 bagi instruktur lain). Tidak ada rute penyaji `storage/`; berkas lama di disk `public` yang dapat dijangkau lewat tautan simbolik di luar kendali aplikasi tidak diukur (di luar lingkup).

### 19.3 N6: kategori yang masih dipakai kursus tidak bisa dihapus

`CategoryManager::delete` kini lewat `App\Support\HapusKategoriAman`: transaksi, baris kategori dikunci (`FOR UPDATE`), lalu kursus berstatus APA PUN dihitung. Bila ada, ditolak dengan toast galat berpesan persis **"Kategori ini masih dipakai {n} kursus. Pindahkan kursusnya ke kategori lain dulu."** dan tanpa efek samping (kategori, kursus, dan cache utuh). Kategori kosong terhapus; id tak ada tetap 404; id klien yang bukan bilangan bulat positif juga 404. Non-admin tetap 403 SEBELUM apa pun dihitung (penjaga `MewajibkanGate`), jadi jumlah kursus tidak bocor lewat pesan galat. Balapan dengan kursus yang baru masuk diukur dengan dua proses di MariaDB 10.11 dan MySQL 8.0.46 (hasil identik): tanpa kunci, kursus di sela menjadi tanpa kategori diam-diam; dengan kunci, sisi yang kalah mendapat galat FK atau penghapusan ditolak. Tes PHPUnit hanya dapat mengunci urutan kueri (kunci sebelum hitung, di dalam transaksi) karena `RefreshDatabase` membungkus satu transaksi.

### 19.4 Batas waktu CI

`.github/workflows/tests.yml`: `timeout-minutes` job `tests` 20 menjadi **40** (komentar penjelasnya ditambah); job `build-check` tetap 10. Satu-satunya perubahan di `.github`. `docs/paket-d/D8-BUKTI-CI.md` mencatat "40 sejak L-13b". Durasi sesungguhnya di runner GitHub tidak dapat diukur dari sini (bagian 19.8).

### 19.5 Tes lama yang SENGAJA berubah (aturan 2), satu per satu

Hanya dua metode di dua berkas, masing-masing mengunci perilaku yang sengaja diubah; perubahan minimal, asersi pengganti setara atau lebih ketat, tanpa tes yang dilewati atau dihapus. Selebihnya `git diff --name-status 795199f...HEAD -- tests` hanya memuat `A`.

| Berkas::tes | Alasan | Perubahan |
|---|---|---|
| `tests/Feature/Kewenangan/KategoriAdminSajaTest::test_kursus_yang_kategorinya_dihapus_tetap_ada_dengan_kategori_kosong` (diwarisi `Akun\KategoriSuperadminTest`, jadi berjalan dua kali) | mengunci perilaku L-13a (usulan N6 lama): hapus kategori yang dipakai BERHASIL dan kursus menjadi tanpa kategori. N6 sengaja membalikkannya. Terukur gagal pada `assertNull(category_id)` | menjadi `test_kursus_yang_kategorinya_dipakai_menolak_hapus_dan_kursus_tetap_berkategori`. Asersi pengganti LEBIH KETAT: toast galat dengan pesan persis berisi jumlah, tanpa pesan sukses, kursus tetap ada **dan** `category_id` tidak berubah, kategori utuh, `hitungBaris()` sebelum = sesudah |
| `tests/Feature/Fms/FmsL7cDocsTest::test_batas_waktu_job_tes_ci_dua_puluh_menit_dan_job_build_check_tetap_sepuluh` | mengunci `timeout-minutes` job tests = 20. Terukur gagal (`Failed asserting that 40 is identical to 20`) bila workflow 40 | menjadi `..._empat_puluh_menit_dan_job_build_check_tetap_sepuluh`; `assertSame(40, ...)` dengan pesan baru; asersi build-check = 10 dan regex kedua job tidak diubah. Asersi bagian U-59 dokumen usulan L-7 (baris 112) bersifat sejarah dan TIDAK diubah |

Tes lama yang diukur berisiko tetapi lulus tanpa diubah: seluruh `tests/Feature/Kewenangan`, `tests/Feature/Akun`, dan `tests/Feature/Security`, tes kelas, kuis, Pre/Post-Test, unduhan dokumen dan berkas tugas, `BladeViewsCompileTest`, dan pemindai teks lain (110 berkas kandidat, 3.063 tes pada prototipe; semua tes lama memakai kursus `published` atau pemilik/admin, jadi tidak satu pun mengunci "instruktur lain membuka kelas DRAF").

### 19.6 Tes baru (191)

| Berkas | Tes | Isi |
|---|---|---|
| `Kewenangan/BangunDataKelas` (trait pembantu) | - | dunia 11 aktor dan 4 kursus lengkap isi; `resetKeadaanLivewire()` (abort di tengah mount Livewire meninggalkan keadaan statis yang membuat permintaan berikutnya DALAM PROSES TES YANG SAMA 500; artefak tes, bukan produksi) |
| `Kewenangan/KelasLintasInstrukturTest` | 27 | peta HTTP nyata jalur (13) x aktor x status kursus; instruktur B membuka kelas draf dan mengunduh dokumen kursus draf milik A = 403 (tes eksplisit); 403 sebelum tipe berkas; isi berkas yang diunduh pemilik dan admin; instruktur lain pada kursus tayang tetap pratinjau tanpa progres; pemilik; instruktur lain terdaftar; nonaktif; nol baris berubah |
| `Kewenangan/KelasLivewireStafTest` | 24 | replay `/livewire/update` nyata (Show, QuizPlayer, PreTestPlayer, PostTestPlayer, SubmissionForm) x aktor x status; percobaan +0 bagi yang ditolak; tengah sesi: tayang menjadi draf lalu tayang lagi, kepemilikan pindah, peran dicabut, akun dinonaktifkan, kursus dihapus (404); peserta memutar snapshot staf = 403 |
| `Kewenangan/CoursePolicyLihatKelasTest` | 34 | tabel kebenaran Gate, metode policy, dan metode Inggris; status `archived`, `NULL`, kosong, huruf besar; `instructor_id` NULL; peran dicabut dan dipulihkan; Gate terdaftar tanpa Permission senama |
| `Kewenangan/AksesKelasTest` | 33 | tiga arah untuk semua aktor; enrollment `cancelled` tidak menyelamatkan, `completed` dan kedaluwarsa jatuh ke jalur peserta; enrollment di kursus lain; biaya kueri enrollment |
| `Kewenangan/PenjagaStrukturKelasTest` | 11 | jalur kelas bebas `hasRole` (token PHP, Blade tanpa komentar); GLOBAL tidak ada pasangan admin dan instruktur di `app` dan `resources` (pemindai dibuktikan menangkap idiom lama); setiap komponen `Classroom` tercakup; rute menunjuk ke penangan yang memeriksa akses |
| `Kewenangan/TautanPanelGateTest` | 3 | alihan login staf dan peserta; tautan Dasbor di layout kelas, program, dan navbar |
| `Kewenangan/HapusKategoriDipakaiTest` | 25 | N6: satu, dua, tiga campuran, dua belas kursus; kategori kosong dan cache; penolakan tidak menyentuh cache; kursus yang sudah dipindah; hitungan di server saat tampilan usang; 404; id klien yang bukan bilangan bulat; id berakhiran newline (bagian 19.9); non-admin 403 sebelum menghitung; replay snapshot nyata; urutan kunci sebelum hitung; cache dilupakan sesudah commit; skema (satu-satunya FK ke `categories`, `Course` tanpa `SoftDeletes`) |
| `Akun/HapusKategoriDipakaiSuperadminTest` | 26 | seluruh tes di atas dengan aktor admin = superadmin (trait `AdminSebagaiSuperadmin`) |
| `Kewenangan/PenguatanMutasiKelasTest` | 8 | penguat dari audit mutasi (bagian 19.9): staf pratinjau yang juga terdaftar tidak mencatat progres, tidak mengunggah tugas, dan tidak memicu sertifikat; slug pelajaran kursus lain 404; peserta satu kursus tidak mengunduh dokumen dan berkas tugas kursus lain; admin berenrollment dibatalkan tetap lolos hook; 403 sebelum tipe pelajaran; tautan Post-Test di sidebar |

Semua lulus di MariaDB dan MySQL 8 (tanpa kolom JSON, jadi urutan kunci MySQL 8 tidak berpengaruh; tanpa pembekuan waktu; tanpa HTTP luar). Tes diuji dengan **mutasi**: tanpa perubahan kode N5 (`git stash`), tes peta HTTP gagal 6 dari 27 dan peta Livewire 12 dari 24; idiom `hasRole` lama yang disisipkan kembali di navbar memutus 3 tes struktur; pada layanan kategori, mutan tanpa `lockForUpdate`, hanya kursus published dihitung, cache tidak dilupakan sesudah commit, tanpa validasi id, dan pesan berbeda semuanya dibunuh.

### 19.7 Yang tidak diubah

Kode uang D3 (`CheckoutService`, `Transaction`, `TransactionCode`), `Enrollment.php`, kode FMS (`app/Services/Fms`, `app/Observers`), migrasi (tidak ada yang baru), `phpunit.xml`, `composer.*`, `config`, dan `routes/web.php`: diff nol byte. Di `.github` hanya nilai `timeout-minutes` job `tests` dan komentarnya. Tanpa gambar baru dan tanpa kelas Tailwind baru (`npm run build` tidak diperlukan).

### 19.8 Hasil verifikasi dan yang belum terverifikasi

Basis: ujung `795199f`, 6.082 tes, 0 gagal di MariaDB dan MySQL 8. Hasil sah: 0 gagal di kedua DB; lulus = 6.082 + 181 tes baru = **6.263** (dua tes lama yang diubah tidak mengubah jumlah). Itu angka tahap ini; angka akhir sesudah tindak lanjut tinjauan (191 tes baru, **6.273**) ada di bagian 19.9. Tahap ini menjalankan seluruh 285 berkas tes dalam DUA proses terpisah per DB (berkas kandidat yang menyentuh kelas, unduhan, kategori, kewenangan, akun, dan keamanan; lalu sisa berkas), dengan `env -i` dan DB serta storage sendiri; satu proses `php artisan test` penuh dilakukan di tahap verifikasi akhir.

| DB | Kandidat (118 berkas) | Sisa (168 berkas) | Jumlah lulus | Gagal |
|---|---|---|---|---|
| MariaDB 10.11 | 3.244 lulus, 36.499 asersi (318 dtk) | 3.019 lulus, 26.453 asersi (197 dtk) | **6.263** | **0** |
| MySQL 8.0.46 (port 3307) | 3.244 lulus, 36.499 asersi (372 dtk) | 3.019 lulus, 26.453 asersi (299 dtk) | **6.263** | **0** |

`git diff --name-status 795199f...HEAD -- tests` hanya memuat `A` kecuali dua berkas tes lama yang sengaja berubah (bagian 19.5). Diff terhadap `795199f` untuk kode uang D3, `Enrollment.php`, FMS, migrasi, `config`, `phpunit.xml`, `composer.*`, dan `routes` kosong; di `.github` hanya `tests.yml`.

**Belum terverifikasi (jujur):**

- **PHP 8.2 sungguhan** tidak tersedia di sandbox (8.3.6); kode dan tes tidak memakai fitur 8.3.
- **CI GitHub**: durasi sesungguhnya di runner (dan apakah 40 menit cukup) tidak dapat diukur dari sini; 22 menit adalah angka lokal MySQL 8 pada ujung `795199f`; 181 tes baru menambah kira-kira setengah menit (jumlah durasi berkas barunya sekitar 25 detik).
- **Balapan hapus kategori lewat aplikasi nyata** (dua proses HTTP) tidak diukur; yang diukur dua proses PDO pada tabel mini di kedua DB, dan tes PHPUnit hanya mengunci urutan kueri.
- **Tampilan Chromium** (halaman 403 bagi instruktur lain, banner "Mode Preview", toast penolakan kategori) tidak diukur oleh pelaksana; peninjau Chromium mengukurnya sesudahnya (bagian 19.9): halaman 403 tampil, toast penolakan tampil di 1366 dan 390 px, banner "Mode Preview" tampil. Temuan tampilannya dicatat di N31, bukan diperbaiki.
- **Berkas lama di disk `public`** (cadangan kedua controller unduhan) yang dapat dijangkau lewat tautan simbolik `public/storage` di luar kendali aplikasi tidak diukur.
- **N23** (membatasi pelajaran pratinjau kursus draf bagi non-staf) tidak dikerjakan; dampaknya pada tes lama belum diukur. Peninjau menegaskan lewat akun peserta kedua bahwa N5 hanya menutup jalur STAF (bagian 19.9 dan N23).
- **Replay snapshot peserta lain** (N25) pra-ada dan tidak diperbaiki di PR ini.

**Langkah rilis tidak berubah** (bagian 14). Catatan untuk ops dan admin setelah deploy: instruktur tidak lagi melihat kelas DRAF milik instruktur lain (403), kecuali ia pemilik, admin, atau terdaftar sebagai peserta; admin tidak bisa menghapus kategori yang masih dipakai kursus (pindahkan kursusnya dulu); periksa run CI pertama sesudah merge (batas 40 menit).

### 19.9 Tindak lanjut tinjauan, audit mutasi, dan peninjau Chromium atas butir A sampai C

Tiga lensa tinjauan (celah N5, disiplin N6 dan CI, peramban Chromium) menghasilkan 14 temuan, dan audit mutasi merusak penjaga N5 dan N6 satu per satu (49 mutan: 35 formal dan 14 probe; hasil identik di MariaDB 10.11 dan MySQL 8.0). Kode N5 dan N6 dinyatakan aman: tidak ada mutan yang melonggarkan hak instruktur lain pada kursus draf yang bertahan, dan seluruh N6 (ambang, status, pesan, kunci, transaksi, cache, validasi id, Gate) terbunuh oleh tes perilaku.

**Disposisi temuan tinjauan** (terbukti, dikerjakan atau dicatat; tanpa perubahan di luar tiga butir):

| Temuan | Tingkat | Disposisi |
|---|---|---|
| F1 (lensa N6/CI): id `"<id>\n"` lolos validasi `HapusKategoriAman` (`$` tanpa D cocok sebelum newline terakhir) sehingga kategori kosong terhapus | nit | **DIPERBAIKI**: `\z` menggantikan `$`; tes baru `test_id_teks_berakhiran_newline_dijawab_404_dan_tidak_menghapus_kategori` (juga diwarisi varian superadmin) gagal sebelum perbaikan (`Failed asserting that 200 is identical to 404`) dan lulus sesudahnya; lima bentuk id diuji (`\n`, `\n\n`, `\r\n`, awalan newline, spasi lalu newline) plus pemanggilan layanan langsung |
| F2 (lensa N6/CI): dua baris L13A bagian 12 (`SubmissionDownloadController`, tautan navbar dan sejenisnya) masih menyebut `hasRole` sebagai sisa tanpa anotasi | nit | **DIPERBAIKI** (dokumen): kedua baris dan satu baris daftar tes L13A (`KategoriAdminSajaTest`) dianotasi "DITUTUP di L-13b"; teks aslinya dipertahankan sebagai sejarah |
| RT-N5-03 dan F1 (peninjau Chromium): `/courses/{slug}/completed` dan halaman kelas mantan pemilik dialihkan (lalu 404), bukan 403 | nit dan minor | **Dicatat, tidak diubah**: usulan N28 (bawaan: tidak diubah, tanpa kebocoran isi; cara membalik ditulis) |
| RT-N5-05 (instruktur terdaftar di kursus draf orang lain kini belajar sebagai peserta) dan F2 (modal 403 mentah pada tab pratinjau lama) | nit | **Dicatat**: tambahan terukur di N24 dan butir 5 N31; tidak ada tindakan |
| RT-N5-01 (di luar lingkup): pelajaran dan dokumen `is_preview` kursus draf tetap terbuka bagi akun peserta biasa; bila KUIS bertanda pratinjau, akun peserta kedua memulai kuis dan membaca soal draf | minor | **Dicatat, tidak diubah**: bukti diperluas di N23 (bawaan: tidak diubah karena perilaku peserta tidak boleh berubah di PR ini). **Penting bagi pemilik:** N5 menutup jalur STAF, bukan membuat kelas draf tertutup bagi semua orang; keputusan N23 menentukan itu |
| RT-N5-02 (di luar lingkup): pengguna tanpa enrollment yang memegang snapshot staf masih dapat memulai kuis, Pre-Test, dan Post-Test | minor | **Dicatat**: bukti diperluas di N25 (pra-ada, tugas terpisah, tidak memblokir merge) |
| RT-N5-04 (di luar lingkup): 403 pada slug kursus draf menjadi penanda keberadaan kursus draf | nit | **Dicatat**: N29 (keluarga N9; akibat langsung permintaan "403, bukan 404") |
| RT-N5-06 (di luar lingkup): video unggahan dan cadangan berkas lama di disk `public` dilayani tanpa Gate | minor | **Dicatat**: N30 (pembacaan kode; tidak terverifikasi di produksi) |
| F3 sampai F6 (peninjau Chromium, di luar lingkup): halaman 403 Inggris dan kontras rendah, banner sukses hapus kategori Inggris, "Mark Complete" pratinjau tanpa umpan balik, laci sidebar 390 px sesaat terbuka | nit | **Dicatat**: N31 (butir 1 sampai 4), tidak diubah |

**Audit mutasi**: 49 mutan dieksekusi; delapan bertahan dan non-setara (M17, M18, M23, PR04, PR07, PR12, PR13, PR14; PR05 hanya terbunuh rapuh oleh asersi teks), dua setara (M21 dan PR06: setelah `abort_if($akses === DITOLAK, 403)` nilai `$akses` hanya STAF atau PESERTA, jadi `=== PESERTA` dan `!== STAF` selalu sama). Semuanya celah TES, bukan celah kode (kode produksi sudah benar); keterbatasannya: aktor uji staf hanya yang tanpa enrollment (cek enrollment di bawahnya menutupi penjaga `isPreviewMode`), dunia uji memberi peserta terdaftar enrollment di SEMUA kursus, tidak ada slug pelajaran lintas kursus, dan tidak ada admin dengan enrollment dibatalkan di hook.

**Tes penguat** `tests/Feature/Kewenangan/PenguatanMutasiKelasTest.php` (8 tes, file baru; tidak ada tes lama yang diubah):

| Tes | Mutan yang dibunuh |
|---|---|
| `test_pratinjau_staf_yang_juga_terdaftar_tidak_mencatat_progres` | M17 (penjaga `isPreviewMode` di `toggleComplete`) |
| `test_slug_pelajaran_milik_kursus_lain_dijawab_404_dan_isinya_tidak_bocor` | M18 (pencarian pelajaran tanpa cakupan kursus dari URL) |
| `test_peserta_terdaftar_di_satu_kursus_tidak_mengunduh_berkas_dan_dokumen_kursus_lain` | M23 dan PR12 (enrollment tanpa `course_id` di dua controller unduhan) |
| `test_staf_pratinjau_yang_juga_terdaftar_tidak_dapat_mengunggah_tugas_pelajaran` | PR13 (penjaga di `submitTask`) |
| `test_staf_pratinjau_yang_juga_terdaftar_tidak_memicu_penerbitan_sertifikat` | PR14 (penjaga di `checkCourseCompletion`) |
| `test_admin_dengan_enrollment_dibatalkan_tetap_lolos_hook_pemain_kuis` | PR04 (jalan pintas STAF di hook `EnforceCourseAccess`) |
| `test_403_untuk_instruktur_lain_dijawab_sebelum_tipe_pelajaran_diperiksa` | PR07 (urutan 403 sebelum tipe; dokumen dan berkas tugas) |
| `test_tautan_post_test_di_sidebar_terkunci_bagi_peserta_yang_belum_selesai_dan_terbuka_bagi_staf` | PR05 dan M19 (kunci Post-Test di tampilan) |

Pembuktian: sepuluh mutan (M17, M18, M23, PR04, PR05, PR07 untuk dokumen dan untuk berkas tugas, PR12, PR13, PR14) diterapkan satu per satu di salinan di luar repo dan subset tes dijalankan: **semuanya terbunuh di MariaDB dan MySQL 8**, masing-masing oleh `PenguatanMutasiKelasTest`; M21 tetap bertahan karena setara. Tes lulus pada kode asli di kedua DB (8 tes, 39 asersi). Tes baru tidak mengubah perilaku apa pun.

**Tidak berubah**: kode N5 dan N6 selain satu regex di `HapusKategoriAman`; tidak ada tes lama yang diubah (`git diff --name-status 795199f...HEAD -- tests` tetap hanya `A` kecuali dua berkas di bagian 19.5); `.github`, kode uang D3, `Enrollment.php`, FMS, migrasi, `config`, `phpunit.xml`, dan `composer.*` tetap nol byte.

**Hasil verifikasi tahap ini** (satu proses `php artisan test` penuh per DB, `env -i`, DB dan storage sendiri; dijalankan satu per satu): basis 6.082 tes + 191 tes baru = **6.273**.

| DB | Lulus | Asersi | Gagal | Durasi |
|---|---|---|---|---|
| MariaDB 10.11 | **6.273** | 63.009 | **0** | 664 dtk |
| MySQL 8.0.46 (port 3307) | **6.273** | 63.009 | **0** | 803 dtk |

Diukur ulang SENDIRI oleh pengawas pada ujung `b0b1409` (shell bersih `env -i`, DB dan storage baru, kedua DB bersamaan, satu proses penuh per DB): MariaDB 10.11 **6.273 lulus, 63.009 asersi, 0 gagal, 675,56 dtk**; MySQL 8.0.46 **6.273 lulus, 63.009 asersi, 0 gagal, 819,30 dtk**; tanpa skipped, risky, atau peringatan.

Durasi di atas diukur pada mesin sandbox saat ini dan tidak sebanding langsung dengan angka bagian 19.8 maupun dengan runner GitHub (yang tidak dapat diukur dari sini: **unverified**); batas 40 menit dari butir C tidak diubah. PHP 8.2 sungguhan tetap tidak tersedia (sandbox 8.3.6).
