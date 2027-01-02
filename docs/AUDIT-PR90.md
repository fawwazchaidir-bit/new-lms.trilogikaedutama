# Audit PR #90 — Pilihan bahasa Indonesia/English di navbar beranda (Google Translate, dimuat malas, bawaan mati)

Tanggal: 2 Jan 2027 · head `3e5c8cb` (memuat `main` `06b9265`) · pemilik: "langsung merge saja jika tidak ada temuan"

| Uji | Hasil |
|---|---|
| CI lokal **MySQL 8** (lingkungan disiapkan ulang) | **8.409 lulus, 0 gagal** (1 dilewati karena butuh non-root) |
| CI GitHub PHP 8.2, bundel Vite | hijau |
| Build (`npm ci` + build dari awal) | identik dengan yang di-commit |
| Migrasi / app / routes | tidak ada / tidak berubah (hanya config baru `terjemahan.php`) |
| Test lama diubah | 2: `UiBahasaIndonesiaTest` dan `RapiRapiLangDokumenTest`, dibalik karena `translate="no"` dari #85 dicabut sesuai maksud pemilik |

**Diperiksa:**
- saklar `TRANSLATE_SWITCHER_ENABLED` bawaan **mati** (dikunci mati juga di `phpunit.xml`); saat mati, navbar persis seperti sebelumnya;
- skrip Google Translate hanya disisipkan bila cookie `lms_bahasa=en` ada; ada cadangan bila Google tidak terjangkau (kembali ke Indonesia);
- tidak ada CSP yang bisa memblokir;
- merek, alamat, kontak, dan nama akun diberi `translate="no"`; pola aksesibilitas disclosure.

**Perubahan yang langsung berlaku walau saklar mati:** `translate="no"` dan meta `notranslate` (dari #85) dicabut dari layout beranda, sehingga peramban kembali menawarkan terjemahan otomatis. Ini sesuai maksud pemilik: #85 keliru menafsirkan permintaan "globe translate".

**Sebelum saklar dinyalakan (untuk pemilik):**
1. Tambahkan kalimat Google Translate (usulan di `docs/paket-e/PILIHAN-BAHASA.md`) ke `resources/content/kebijakan-privasi.md`, termasuk cookie `lms_bahasa` (1 tahun) dan `googtrans` (sesi). Ini perubahan teks kebijakan, perlu persetujuan pemilik.
2. Uji di staging/produksi: kualitas terjemahan, serta Pusat Bantuan dan verifikasi sertifikat (komponen Livewire bisa bermasalah saat teks diterjemahkan Google).
3. Skrip Website Translator Google (`element.js`) adalah layanan lama yang tidak didukung resmi dan bisa berubah atau berhenti sewaktu-waktu. Bila skrip gagal dimuat, situs otomatis kembali ke Indonesia.

**Putusan: tidak ada temuan yang menghalangi; di-merge.**
