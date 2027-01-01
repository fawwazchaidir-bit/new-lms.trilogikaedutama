# Instruksi Developer L-20 — Menayangkan Kebijakan Privasi LMS

Tanggal: 1 Jan 2027 · Basis: `main` @ `9ad934c` · Pemberi tugas: pemilik (Fawwaz)
**Prioritas tinggi:** halaman ini wajib tayang sebelum Meta Pixel, GA4, dan iklan diaktifkan. Pekerjaannya kecil dan **tanpa migrasi**, jadi boleh satu PR tersendiri (`L-20`) atau dikerjakan paralel dengan L-19.

## 1. Latar
- Halaman `/kebijakan-privasi` (`resources/views/legal/privacy.blade.php`) sekarang menampilkan "sedang disiapkan", karena isinya diambil dari `.env` (`PRIVACY_POLICY_TEXT` lewat `config('tracking.privacy_policy')`).
- Banner cookie (`components/tracking/scripts.blade.php`) menautkan ke halaman ini. Kebijakan iklan Meta dan Google serta UU PDP mensyaratkan halaman ini berisi.
- **Teks final sudah disetujui pemilik:** `docs/KONTEN-KEBIJAKAN-PRIVASI-LMS.md` (Markdown, 12 bagian).
- Teks sepanjang ini **tidak boleh** ditaruh di `.env`, karena baris baru dan tanda kutip mudah merusak seluruh `.env`.

## 2. Yang dibuat
1. **Berkas konten di repo:** salin isi `docs/KONTEN-KEBIJAKAN-PRIVASI-LMS.md` ke `resources/content/kebijakan-privasi.md`, **tanpa mengubah kata-kata**. Komentar HTML di baris pertama dibuang. `{{TANGGAL_BERLAKU}}` diisi tanggal rilis produksi; auditor akan mengingatkan saat membangun paket rilis.
2. **Render Markdown dengan aman:**
   - pakai `Str::markdown($isi, ['html_input' => 'strip', 'allow_unsafe_links' => false])` (CommonMark bawaan Laravel);
   - tautan eksternal diberi `target="_blank" rel="noopener noreferrer"`, lewat ekstensi/pascaproses yang aman;
   - konten dibaca dari berkas repo (bukan input pengguna), tetapi tetap **tanpa** `{!! !!}` atas HTML mentah selain hasil `Str::markdown` dengan opsi di atas.
3. **Urutan sumber:**
   - berkas repo adalah **sumber utama**;
   - `PRIVACY_POLICY_TEXT` hanya cadangan bila berkas tidak ada;
   - teks "sedang disiapkan" hanya bila keduanya kosong.
   - Catat perubahan ini di komentar `.env.example`.
4. **Tampilan halaman:**
   - pakai `prose` (plugin `@tailwindcss/typography` sudah terpasang) dengan gaya yang serasi dengan `layouts/program`;
   - judul H1 hanya satu (judul di Markdown dipakai sebagai H1; hapus H1 tetap di Blade agar tidak ganda);
   - tombol **"Atur preferensi cookie"** tetap ada;
   - lebar baca maksimal ±760 px; nyaman di HP 360 px tanpa geser ke samping;
   - bagian 1–12 boleh diberi daftar isi bertaut (jangkar `id` per H2). Opsional; sebutkan di PR.
5. **SEO halaman:**
   - `title` = "Kebijakan Privasi — LMS Trilogika";
   - meta description ringkas dari kalimat pembuka;
   - canonical ke `route('privacy')`;
   - halaman **boleh diindeks** (tanpa `noindex`).
6. **Tautan ke halaman ini (konsisten):**
   - `components/frontend/footer.blade.php` sekarang menautkan "Kebijakan Privasi" ke artikel Pusat Bantuan (`/help-center?article=kebijakan-privasi-trilogika-edutama`). **Ganti ke `route('privacy')`.**
   - Pastikan semua layout publik dan checkout punya tautan ini di footer (program, symposium/landing, frontend).
   - **Checkout data peserta** (`checkout/data.blade.php`) dan **Daftar** (`auth/register.blade.php`): tambahkan satu baris kecil di dekat tombol kirim: "Dengan melanjutkan, Anda menyetujui [Kebijakan Privasi]." Tautannya membuka halaman di tab baru. **Bukan** centang wajib baru, dan jangan mengubah validasi atau alur checkout.
7. **Build:** bangun ulang `public/build` bila ada kelas baru, lalu commit.

## 3. Test
- `/kebijakan-privasi` 200 dan memuat: judul, ke-12 judul bagian ("1. Data yang Kami Kumpulkan" … "12. Kontak"), "Midtrans", "Meta", "180 hari", "10 (sepuluh) tahun", "info@trilogikaedutama.id", serta tombol `data-consent-open`.
- Tidak ada "sedang disiapkan" saat berkas ada. Bila berkas dihilangkan (test memakai jalur sementara), `PRIVACY_POLICY_TEXT` dipakai; bila keduanya kosong, teks "sedang disiapkan".
- HTML mentah di berkas (misalnya `<script>`) tidak ikut tampil (strip), dan tautan `javascript:` dibuang.
- Tautan eksternal memakai `rel="noopener noreferrer"`.
- Footer frontend menautkan ke `route('privacy')`. Halaman checkout data dan daftar memuat tautan Kebijakan Privasi, tanpa perubahan aturan validasi.
- Canonical ada, `noindex` tidak ada.
- Tidak ada `{{TANGGAL_BERLAKU}}` mentah yang tampil; test memastikan placeholder sudah terisi tanggal.

## 4. Batasan
- **Kata-kata kebijakan tidak diubah** developer. Bila menemukan hal yang tidak sesuai perilaku aplikasi (misalnya data yang disebut padahal tidak dikumpulkan, atau sebaliknya), **laporkan di PR**, jangan mengubah teks sendiri.
- Tidak menyentuh pelacakan (Meta/GA4), alur checkout/pembayaran, kode uang D3, maupun Kewenangan.
- Tanpa migrasi.
- CI GitHub hijau. Sertakan tangkapan layar halaman di desktop 1280 px dan HP 360 px.

## 5. Catatan di luar repo ini (untuk pemilik)
- **Website utama** (`web-trilogika-utama`) sebaiknya ikut memperbarui kebijakan privasinya: tambahkan Meta Pixel (sudah dipakai di sana), cookie pengukuran, dan Midtrans. Sekarang Meta hanya disebut sebagai penyedia WhatsApp.
- Setelah L-20 tayang, aktifkan Meta Pixel/CAPI dan GA4 lewat `.env` produksi sesuai panduan yang sudah diberikan auditor.
