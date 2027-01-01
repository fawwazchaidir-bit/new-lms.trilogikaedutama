<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Midtrans Payment Gateway
    |--------------------------------------------------------------------------
    */
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => env('MIDTRANS_IS_PRODUCTION', false),
        // Paket D (D3): batalkan order Midtrans lama (usaha terbaik, hanya bila masih pending) setelah promo
        // dipasang/dilepas. Matikan dengan MIDTRANS_CANCEL_SUPERSEDED=false bila perilaku Midtrans mengganggu.
        'cancel_superseded' => env('MIDTRANS_CANCEL_SUPERSEDED', true),
        // L-17: penerima email peringatan rekonsiliasi per jam (transactions:reconcile --ringkas --execute --yes). Kosong atau
        // tidak sah = pakai FMS_REVIEW_NOTIFY_EMAIL; keduanya kosong = tanpa email (peringatan log tetap tertulis).
        // Di sini, bukan di config/fms.php: kunci itu hanya untuk integrasi FMS (dikunci FmsL7cDocsTest).
        'reconcile_notify_email' => (string) env('RECONCILE_NOTIFY_EMAIL', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | L-8 email: email "Pendaftaran terkonfirmasi" + kwitansi resmi FMS
    |--------------------------------------------------------------------------
    | Sakelar BAWAAN MATI. Mati = perilaku persis seperti sebelum L-8 email: pembeli yang lunas menerima dua email lama
    | ("Selamat Bergabung" dan Bukti Pembayaran), tidak ada kueri atau permintaan ke FMS tambahan. Nyalakan hanya setelah migrasi
    | dijalankan, uji staging lulus, dan kredensial FMS punya izin baca (lms-sales:read). Dibaca lewat FmsConfig::receiptEmailEnabled().
    | Di sini, bukan di config/fms.php: himpunan kunci env('FMS_*') di berkas itu dikunci FmsL7cDocsTest (preseden: reconcile_notify_email).
    */
    'fms_receipt_email' => [
        'enabled' => filter_var(env('FMS_RECEIPT_EMAIL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trilogika Main Website API
    |--------------------------------------------------------------------------
    | Used for certificate integration with main website.
    */
    'trilogika' => [
        'api_url' => env('TRILOGIKA_API_URL', 'http://trilogikaedutama.test/api'),
        'api_key' => env('TRILOGIKA_API_KEY', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Kunci API inbound (website utama -> LMS)
    |--------------------------------------------------------------------------
    | Dikirim lewat header X-API-KEY. Berbeda dengan trilogika.api_key (outbound).
    */
    'lms' => [
        'api_key' => env('LMS_API_KEY'),

        // L-8: masa akses (hari) peserta yang didaftarkan website utama lewat POST /api/v1/enroll. Nilai MENTAH dari .env, sengaja tanpa
        // cast: penguraian ketatnya hanya ada di App\Support\WebEnrollAccess. KOSONG/tidak ada (bawaan) = tanpa batas (perilaku E17);
        // pemilik mengisi 730 di .env produksi untuk menyalakan aturan 2 tahun. Nilai tidak valid = tanpa batas, bukan galat.
        'web_enroll_access_days' => env('WEB_ENROLL_ACCESS_DAYS'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rute lama GET /api/v1/auth (email dan kata sandi di URL) — Paket D (D7)
    |--------------------------------------------------------------------------
    | allow_get : true (bawaan) = rute GET masih jalan, tetapi tiap pemakaian dicatat (api.auth.get_used) dan diberi
    |             header Deprecation. false = GET dijawab 405 "Gunakan POST" tanpa memproses kredensial. POST tidak terpengaruh.
    | Dibaca lewat config() supaya tetap jalan setelah `php artisan config:cache`. filter_var memastikan nilai "false",
    | "0", "off", kosong, atau salah ketik terbaca false (gagal-tertutup); hanya true/1/on/yes yang terbaca true.
    */
    'api_auth' => [
        'allow_get' => filter_var(env('API_AUTH_ALLOW_GET', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook kursus LMS -> website utama (ditandatangani HMAC-SHA256)
    |--------------------------------------------------------------------------
    | webhook_url    : alamat lengkap, mis. https://<domain-web-utama>/api/webhooks/lms/course-update
    | webhook_secret : HARUS sama dengan LMS_WEBHOOK_SECRET di .env web utama. Tidak ada nilai bawaan.
    | Nama lama (MAIN_WEB_WEBHOOK_URL, LMS_WEBHOOK_SECRET) tetap dibaca supaya .env produksi yang sudah ada
    | tidak perlu diubah. Dibaca lewat config() agar tetap jalan setelah `php artisan config:cache`.
    */
    'web_utama' => [
        'webhook_url' => env('WEB_UTAMA_WEBHOOK_URL') ?: env('MAIN_WEB_WEBHOOK_URL'),
        'webhook_secret' => env('WEB_UTAMA_WEBHOOK_SECRET') ?: env('LMS_WEBHOOK_SECRET'),
    ],

    // Cara email tautan atur/reset password dari API (/api/v1/enroll, /api/v1/reset-password) dikirim:
    //  - after_response (bawaan): dikirim di proses yang sama SETELAH respons API terkirim ke web utama. Tidak butuh worker.
    //  - queue: diantrekan di tabel jobs; HANYA pakai bila `queue:work` benar-benar jalan di server (cron), kalau tidak
    //    email tidak pernah terkirim.
    'api_reset_mail' => [
        'mode' => env('API_RESET_MAIL_MODE', 'after_response'),
    ],

];
