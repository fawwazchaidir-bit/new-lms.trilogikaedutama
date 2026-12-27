# Keterjangkauan kontrol di baris data tanpa gulir mendatar (360x640, sentuh)

Alat: baris data tabel, tombol dan tautan yang rect-nya seluruhnya di dalam lebar layar. SEBELUM = arsip git 498df0c, SESUDAH = cabang ini; DB dan data sama (fixture seed-l16d.php).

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

Jumlah: SEBELUM 4 dari 134 kontrol baris terjangkau (4 = tautan unduh kolom pertama Tugas Akhir); SESUDAH 134 dari 134.
