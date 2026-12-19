# Audit PR #44 — E19 satu ajakan BNSP di halaman selesai

Tanggal: 19 Des 2026 · Basis: `main` @ `b108d0d` · Head: `98d3f6c` · Spesifikasi: `docs/INSTRUKSI-DEV-E19-SATU-AJAKAN-BNSP.md`

**Putusan: layak merge.** CI lokal penuh lulus 2.208 test. Hanya ada satu berkas test baru (`CompletionSingleBnspCtaTest`, 17 test), dan test lama tidak diubah.

| Butir "Selesai bila" | Hasil |
|---|---|
| Kedua kolom terisi: satu `data-bridge`, tautan web utama + UTM, tanpa klaim lama | Ada test |
| Hanya tautan lama, tanpa tugas akhir: blok jembatan + UTM + teks cadangan, tanpa "Kabari saya" | Ada test. `notifyMe` juga ditolak di server |
| Tautan lama + tugas akhir: tampil hanya setelah tugas akhir disetujui | Ada test, termasuk tugas milik orang lain |
| Tanpa kedua kolom: tidak ada blok (kecuali kode alumni) | Ada test |
| Query/fragmen tautan lama utuh, UTM lewat satu helper `ProgramClaims::withUtm()` | Ada test (data provider) |
| Teks "memenuhi syarat untuk mengikuti Sertifikasi" hilang dari `resources/` | Dicek: 0 |
| Teks bantuan admin di edit dan manajer kursus | Ada test |
| Tanpa migrasi, `public/build` dibangun ulang | Ya |

Temuan developer yang diterima auditor:
- Kode lama memeriksa status tugas akhir `approved`, yang tidak ada di enum `submissions.status` (`pending`/`graded`/`revision`). Akibatnya kartu lama tidak pernah tampil untuk kursus bertugas akhir.
- E19 memakai `graded`. Di admin (`SubmissionManager`), penilai memilih `graded` (diterima) atau `revision` (diminta memperbaiki), jadi `graded` setara dengan "disetujui". Penafsiran ini benar.
- Konsekuensinya: setelah rilis, peserta kursus bertugas akhir yang tugasnya sudah dinilai akan **mulai** melihat tombol ke program BNSP. Sebelumnya tombol itu tidak pernah muncul. Ini sesuai maksud fitur.

Pertahanan tambahan yang sudah ada:
- tautan lama non-http(s) diabaikan walaupun lolos ke database;
- `legacyLink` dikunci (`#[Locked]`) sehingga tidak bisa diubah dari browser.

Catatan rilis: tidak ada migrasi atau `.env` baru. Admin memindahkan "Link Sertifikasi BNSP" yang mengarah ke web utama ke kolom "Tautan program BNSP di web utama" (instruksi bagian 5).
