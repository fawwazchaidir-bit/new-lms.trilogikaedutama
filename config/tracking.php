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
    ],

    // Teks kebijakan privasi (disediakan pemilik, disarankan dicek legal). Kosong = halaman menampilkan pesan "sedang disiapkan".
    'privacy_policy' => env('PRIVACY_POLICY_TEXT'),

    'consent' => [
        // Cookie pihak pertama: "granted" atau "denied", berlaku 180 hari.
        'cookie' => 'te_consent',
        'days' => 180,
    ],

];
