<?php

/*
| Pilihan bahasa (Indonesia / English) di navbar dan menu HP halaman publik (layout symposium: beranda, Tentang Kami, katalog, Pusat
| Bantuan, promo). English = terjemahan mesin Google Translate (Website Translator) yang DIMUAT HANYA setelah pengunjung memilih English.
|
| BAWAAN MATI. Hidupkan dengan TRANSLATE_SWITCHER_ENABLED=true di .env hanya SETELAH teks Kebijakan Privasi memuat kalimat tentang
| layanan ini (usulan kalimat ada di docs/paket-e/PILIHAN-BAHASA.md): memilih English membuat peramban pengunjung menghubungi Google
| dan menyimpan cookie "googtrans". Setelah mengubah .env di produksi, jalankan php artisan config:clear (atau optimize:clear).
*/

return [
    'aktif' => filter_var(env('TRANSLATE_SWITCHER_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
];
