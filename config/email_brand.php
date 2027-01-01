<?php

/**
 * L-8 email (konfirmasi pendaftaran dan kwitansi): identitas lembaga untuk layout email BARU `emails.layout.brand`
 * (docs/paket-e/L8E-EMAIL-KONFIRMASI-KWITANSI-FMS.md). Email lain tetap memakai emails.layout.base dan tidak membaca berkas ini.
 *
 * Semua nilai bawaan DISALIN dari yang sudah ada di repo (tidak ada yang dikarang):
 *  - jam layanan, tautan sosial, kalimat singkat lembaga (nomor WhatsApp tidak digandakan: memakai ADMIN_WHATSAPP): resources/views/components/frontend/footer.blade.php;
 *  - alamat: alamat resmi dari pemilik (1 Januari 2027), Grha Trilogika, Jl. Ontoseno No. 47, kode pos 55291 (bukan dari footer web);
 *  - alamat bantuan email: resources/views/emails/layout/base.blade.php (support@trilogikaedutama.id);
 *  - warna: tailwind.config.js (primary #8C1C1C = warna logo hasil ukur, secondary #102C46).
 * Semua boleh ditimpa lewat .env tanpa mengubah kode; nilai kosong menyembunyikan barisnya (tidak diganti nilai tiruan).
 * Tidak memakai config('app.name'): di server nilainya bisa berupa nama bawaan kerangka, dan nama lembaga tidak boleh bergantung padanya.
 */
return [
    // Nama lembaga wajib ada: nilai .env yang kosong jatuh ke bawaan (header, footer, alt logo, dan hak cipta memakainya).
    'nama' => env('EMAIL_BRAND_NAMA') ?: 'Trilogika Edutama',
    'tagline' => env('EMAIL_BRAND_TAGLINE', 'Pembelajaran dan pengembangan kompetensi SDM'),
    'deskripsi' => env('EMAIL_BRAND_DESKRIPSI', 'Platform pembelajaran dan pengembangan kompetensi SDM berbasis kebutuhan industri.'),

    // Bantuan: email sudah dipakai layout email lama; WhatsApp (tautan DAN nomor tampil) memakai ADMIN_WHATSAPP yang sudah ada (config program_pages.admin_whatsapp).
    'email_bantuan' => env('EMAIL_BRAND_BANTUAN', 'support@trilogikaedutama.id'),
    'jam_layanan' => env('EMAIL_BRAND_JAM', 'Senin sampai Jumat, 08.00 sampai 17.00'),
    'alamat' => env('EMAIL_BRAND_ALAMAT', 'Grha Trilogika, Jl. Ontoseno No. 47, Jambon 01/21, Trihanggo, Gamping, Sleman, Daerah Istimewa Yogyakarta 55291'),

    // Tautan sosial dari footer web. BAWAAN TIDAK TAMPIL (email transaksional tanpa ajakan promosi); EMAIL_BRAND_SOSIAL=true menampilkannya.
    'sosial_tampil' => filter_var(env('EMAIL_BRAND_SOSIAL', false), FILTER_VALIDATE_BOOLEAN),
    'sosial' => [
        'Instagram' => 'https://www.instagram.com/trilogikaedutama',
        'Facebook' => 'https://www.facebook.com/trilogikaedutama?locale=id_ID',
        'TikTok' => 'https://www.tiktok.com/@trilogikaedutama',
    ],

    // Basis URL gambar email. Kosong = asset('img/email') (APP_URL). Harness pratinjau menimpanya dengan jalur relatif.
    'aset_url' => env('EMAIL_BRAND_ASET_URL'),

    // Warna merek (hasil ukur logo dan tailwind.config.js). Dipakai langsung di layout; ubah di sini bila merek berganti.
    'warna' => [
        'merek' => '#8C1C1C',
        'merek_gelap' => '#6E1414',
        'navy' => '#102C46',
    ],
];
