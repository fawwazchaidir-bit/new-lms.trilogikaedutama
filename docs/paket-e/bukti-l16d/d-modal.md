# Modal panel admin: SEBELUM (498df0c) -> SESUDAH (HEAD), inventaris saat runtime

Alat: `d16-modals.cjs` (membuka tiap pembuka modal pada halaman segar; peran superadmin dan instruktur A; 41 kombinasi peran x halaman, sama dengan baseline). Panel = kartu putih terbesar di dalam lapisan `position: fixed`. `penuh` = panel selebar layar (tanpa margin kiri/kanan). `lebih tinggi` = tinggi panel > tinggi layar. `tak bisa digulir` = lebih tinggi dari layar tanpa wadah gulir tegak. `Simpan terlihat` = tombol utama (Simpan/Import/Kirim) di dalam layar TANPA menggulir; `menempel` = `position: sticky/fixed`. Simulasi papan ketik = viewport dipendekkan ke 60% (papan ketik virtual NYATA: unverified).

| ukuran | modal terbuka | selebar layar | lebih tinggi dari layar | tak bisa digulir | berombol utama | Simpan terlihat tanpa gulir | Simpan menempel | tertutup papan ketik tanpa jalan gulir (simulasi) | isian < 16 px |
|---|---|---|---|---|---|---|---|---|---|
| 360x640 | 41 | 0 -> 41 | 20 -> 12 | 2 -> 0 | 39 | 15 -> 39 | 0 -> 39 | 0 | 0 |
| 390x844 | 41 | 0 -> 41 | 9 | 0 | 39 | 30 -> 39 | 0 -> 39 | 2 -> 0 | 0 |
| 640x360 | 41 | 0 -> 41 | 28 -> 19 | 2 -> 0 | 39 -> 37 | 1 -> 37 | 0 -> 37 | 0 | 0 |
| 1440x900 | 41 | 0 | 7 | 0 | 39 | 32 | 0 | 0 | 39 |

Catatan pengukuran: (1) SEBELUM dan SESUDAH pada 360x640, 390x844, 640x360 diukur pada waktu yang sama dengan alat yang sama (`modals-tenang2.cjs` = salinan `d16-modals.cjs` dengan dua koreksi: penunjuk dipindah dari pembuka sebelum mengukur, dan tombol "+ Tambah ..." di dalam isian tidak dihitung sebagai tombol utama, karena sesudah bilah menempel alat memilih tombol terendah di dokumen dan salah memilih "+ Tambah" pada modal Kursus dan soal Post/Pre-Test); 1440x900 = putaran awal dengan alat asli. (2) Di 640x360 `berombol utama 39 -> 37`: alat gagal memilih panel pada dua modal Pengguna (Tambah dan Ubah) sesudah perubahan; diperiksa langsung: bilah `.modal-hp-foot` `sticky`, "Simpan Perubahan" 166x44 di y=300-344 pada layar setinggi 360, panel `left 0` selebar 640. (3) 2 modal tanpa tombol utama (Peserta Kursus dan Detail Transaksi) memang hanya berisi tombol tutup.

Di 1440x900 (desktop) tidak ada yang selebar layar dan tidak ada tombol menempel, sama dengan sebelum: modal desktop tidak berubah (tangkapan piksel: `d-desktop-piksel-modal.txt`).

## Modal yang masih lebih tinggi dari layar di HP (isi menggulir DI DALAM panel; Simpan menempel)

| ukuran | peran | halaman | pembuka | panel (lebar x tinggi) | menggulir di dalam | Simpan menempel |
|---|---|---|---|---|---|---|
| 360x640 | superadmin | acourses | create | 360x1303 | ya | ya |
| 360x640 | superadmin | acourses | edit | 360x1409 | ya | ya |
| 360x640 | superadmin | acourses | viewStudents | 360x736 | ya | - |
| 360x640 | superadmin | acurr | openLessonModal | 360x1455 | ya | ya |
| 360x640 | superadmin | aedit_curr | openLessonModal | 360x1455 | ya | ya |
| 360x640 | superadmin | apromo | create | 360x1170 | ya | ya |
| 360x640 | superadmin | apromo | edit | 360x1170 | ya | ya |
| 360x640 | superadmin | ahelpcat | create | 360x646 | ya | ya |
| 360x640 | superadmin | ahelpcat | edit | 360x646 | ya | ya |
| 360x640 | superadmin | ahelpart | create | 360x852 | ya | ya |
| 360x640 | superadmin | ahelpart | edit | 360x852 | ya | ya |
| 360x640 | instrA | acurr | openLessonModal | 360x1455 | ya | ya |
| 390x844 | superadmin | acourses | create | 390x1303 | ya | ya |
| 390x844 | superadmin | acourses | edit | 390x1409 | ya | ya |
| 390x844 | superadmin | acurr | openLessonModal | 390x1415 | ya | ya |
| 390x844 | superadmin | aedit_curr | openLessonModal | 390x1415 | ya | ya |
| 390x844 | superadmin | apromo | create | 390x1170 | ya | ya |
| 390x844 | superadmin | apromo | edit | 390x1170 | ya | ya |
| 390x844 | superadmin | ahelpart | create | 390x852 | ya | ya |
| 390x844 | superadmin | ahelpart | edit | 390x852 | ya | ya |
| 390x844 | instrA | acurr | openLessonModal | 390x1415 | ya | ya |
| 640x360 | superadmin | acourses | create | 640x1219 | ya | ya |
| 640x360 | superadmin | acourses | edit | 640x1307 | ya | ya |
| 640x360 | superadmin | acourses | viewStudents | 640x696 | ya | - |
| 640x360 | superadmin | acurr | openModuleModal | 640x382 | ya | ya |
| 640x360 | superadmin | acurr | openLessonModal | 640x1094 | ya | ya |
| 640x360 | superadmin | aedit_curr | openModuleModal | 640x382 | ya | ya |
| 640x360 | superadmin | aedit_curr | openLessonModal | 640x1094 | ya | ya |
| 640x360 | superadmin | ausers | create | 640x454 | ya | - |
| 640x360 | superadmin | ausers | edit | 640x454 | ya | - |
| 640x360 | superadmin | apromo | create | 640x1154 | ya | ya |
| 640x360 | superadmin | apromo | edit | 640x1154 | ya | ya |
| 640x360 | superadmin | acat | create | 640x410 | ya | ya |
| 640x360 | superadmin | acat | edit | 640x410 | ya | ya |
| 640x360 | superadmin | ahelpcat | create | 640x646 | ya | ya |
| 640x360 | superadmin | ahelpcat | edit | 640x646 | ya | ya |
| 640x360 | superadmin | ahelpart | create | 640x820 | ya | ya |
| 640x360 | superadmin | ahelpart | edit | 640x820 | ya | ya |
| 640x360 | instrA | acurr | openModuleModal | 640x382 | ya | ya |
| 640x360 | instrA | acurr | openLessonModal | 640x1094 | ya | ya |
