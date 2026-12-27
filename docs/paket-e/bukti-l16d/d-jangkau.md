# Keterjangkauan kontrol di baris data tanpa gulir mendatar (360x640, sentuh), diukur ulang pada HEAD

Alat: tiap baris data tabel; tombol dan tautan yang rect-nya SELURUHNYA di dalam lebar layar dihitung terjangkau. SEBELUM = server `498df0c` (port 8260), SESUDAH = HEAD (port 8268); DB dan data sama (fixture `seed-l16d.php`); Transaksi, Pengguna, dan Tugas dengan superadmin atau instruktur pemilik kursus 1, Pendaftaran Manual dengan admin.

```
SEBELUM    Transaksi            {"baris":15,"kontrolBaris":35,"terjangkauTanpaGulirMendatar":0}
SEBELUM    Pengguna             {"baris":10,"kontrolBaris":21,"terjangkauTanpaGulirMendatar":0}
SEBELUM    Pendaftaran Manual   {"baris":15,"kontrolBaris":30,"terjangkauTanpaGulirMendatar":0}
SEBELUM    Tugas Harian         {"baris":10,"kontrolBaris":20,"terjangkauTanpaGulirMendatar":0}
SEBELUM    Tugas Akhir          {"baris":14,"kontrolBaris":28,"terjangkauTanpaGulirMendatar":4}
SESUDAH    Transaksi            {"baris":15,"kontrolBaris":35,"terjangkauTanpaGulirMendatar":35}
SESUDAH    Pengguna             {"baris":10,"kontrolBaris":21,"terjangkauTanpaGulirMendatar":21}
SESUDAH    Pendaftaran Manual   {"baris":15,"kontrolBaris":30,"terjangkauTanpaGulirMendatar":30}
SESUDAH    Tugas Harian         {"baris":10,"kontrolBaris":20,"terjangkauTanpaGulirMendatar":20}
SESUDAH    Tugas Akhir          {"baris":14,"kontrolBaris":28,"terjangkauTanpaGulirMendatar":28}
```

Jumlah: SEBELUM **4 dari 134** kontrol baris terjangkau (4 = tautan unduh di kolom pertama Tugas Akhir); SESUDAH **134 dari 134**. Hasil sama dengan `b-jangkau.md` (Bagian B).
