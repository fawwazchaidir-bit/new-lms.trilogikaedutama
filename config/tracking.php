<?php

/**
 * Paket E (E2/E3): pengukuran iklan. SEMUA nilai dari .env dan kosong secara bawaan: kosong = tidak ada skrip, tidak ada
 * banner persetujuan, tidak ada permintaan ke Meta/Google (aman untuk lokal dan staging). Rahasia (token CAPI, API
 * secret) TIDAK boleh ada di repo.
 */
return [

    'meta' => [
        'pixel_id' => env('META_PIXEL_ID'),
        // Token Conversions API (server). Jangan pernah dikirim ke browser.
        'capi_token' => env('META_CAPI_TOKEN'),
        // Hanya untuk Events Manager > Test Events; kosongkan di produksi.
        'test_event_code' => env('META_TEST_EVENT_CODE'),
        'graph_version' => env('META_GRAPH_VERSION', 'v19.0'),
        'timeout' => 5,
        // Keputusan pemilik (E2-3, 17 Des 2026): pengunjung yang TIDAK menyetujui cookie tetap dihitung di Meta, tetapi tanpa
        // data pribadi apa pun (tanpa email, telepon, nama, fbp/fbc, IP, user agent): hanya kode transaksi yang di-hash
        // sebagai `external_id`. `false` = tanpa persetujuan tidak dikirim sama sekali (saklar bila Meta menolak bentuk ini).
        'send_without_consent' => (bool) env('META_CAPI_WITHOUT_CONSENT', true),
    ],

    'google' => [
        // GA4 (gtag.js). Event browser: view_item, begin_checkout, generate_lead, add_payment_info. `purchase` HANYA dari server.
        'ga4_measurement_id' => env('GA4_MEASUREMENT_ID'),
        // Secret Measurement Protocol (server). Jangan pernah dikirim ke browser.
        'ga4_api_secret' => env('GA4_API_SECRET'),
        // Google Ads: tag `config` untuk penautan GA4/remarketing. Konversi pembelian DIIMPOR dari GA4 (`purchase` ditandai
        // sebagai key event), bukan dikirim dari sini, supaya tidak ada dua sumber. Label disimpan bila pemilik kelak
        // memutuskan memakai label konversi langsung.
        'ads_id' => env('GOOGLE_ADS_ID'),
        'ads_purchase_label' => env('GOOGLE_ADS_PURCHASE_LABEL'),
        'timeout' => 5,
    ],

    // L-20: teks kebijakan privasi (disetujui pemilik) ada di BERKAS repo dan itulah sumber utama halaman /kebijakan-privasi.
    // Jalurnya sengaja tetap di kode (bukan .env): mengubah teks = mengubah berkas, meninjaunya lewat PR, lalu rilis. Hanya tes
    // yang menimpanya (jalur sementara atau jalur yang tidak ada).
    'privacy_policy_file' => resource_path('content/kebijakan-privasi.md'),

    // CADANGAN saja (PRIVACY_POLICY_TEXT di .env): dipakai hanya bila berkas di atas tidak ada, tidak terbaca, atau kosong. Ditampilkan
    // sebagai teks polos (tidak di-parse sebagai Markdown). Berkas ada dan terisi = nilai ini tidak dipakai. Berkas dan .env kosong =
    // halaman menampilkan pesan "sedang disiapkan".
    'privacy_policy' => env('PRIVACY_POLICY_TEXT'),

    'consent' => [
        // Cookie pihak pertama: "granted" atau "denied", berlaku 180 hari.
        'cookie' => 'te_consent',
        'days' => 180,
    ],

];
