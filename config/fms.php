<?php

/**
 * Integrasi penjualan LMS ke FMS (kontrak docs/KONTRAK-INTEGRASI-LMS-FMS-v1.md, tugas L-1 s.d. L-6).
 *
 * Semua nilai dibaca lewat config('fms.*'), bukan env() di kode aplikasi. Rahasia HMAC hanya dari .env server
 * (tidak pernah di repo, tes, atau dokumen). Ringkasan cara kerja dan urutan deploy: docs/paket-fms/L1-L6-OUTBOX-FMS.md.
 */

// Daftar csv -> daftar nama target: huruf kecil, hanya [a-z0-9_-], tanpa duplikat dan entri kosong. Hanya variabel lokal
// berkas ini (aman untuk config:cache karena yang disimpan adalah hasilnya).
$daftar = fn (string $csv): array => array_values(array_unique(array_filter(array_map(
    fn (string $nama): string => (string) preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($nama))),
    explode(',', $csv)
))));

$bawaanTarget = 'staging,produksi';
// Daftar yang kosong sesudah dirapikan (mis. hanya koma) jatuh ke bawaan: salah ketik tidak boleh membuat penjualan tidak tercatat.
$targets = $daftar((string) env('FMS_SYNC_TARGETS')) ?: $daftar($bawaanTarget);

return [

    /*
    | Saklar induk PENGIRIMAN. BAWAAN MATI: outbox tetap terisi (baris dibuat saat transaksi lunas), tetapi tidak ada satu pun
    | permintaan HTTP keluar. Hanya nilai yang jelas benar (true/1/on/yes) yang menyalakan; salah ketik = mati.
    */
    'sync_enabled' => filter_var(env('FMS_SYNC_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | Target yang barisnya DIBUAT (csv). Termasuk yang belum dinyalakan, supaya produksi dapat dikuras kemudian dari
    | baris yang sudah terkumpul sejak 1 Jan 2027.
    */
    'targets' => $targets,

    /*
    | Target yang benar-benar DIKIRIMI bila saklar induk menyala (csv; bawaan = FMS_SYNC_TARGETS). Mode bayangan:
    | FMS_SYNC_SEND_TARGETS=staging (produksi tetap terkumpul di outbox, belum dikirim).
    */
    'send_targets' => $daftar((string) env('FMS_SYNC_SEND_TARGETS')) ?: $targets,

    /*
    | Observer HANYA membuat baris untuk transaksi yang lunas pada saat ini atau sesudahnya (kontrak bagian 2: berlaku
    | untuk transaksi lunas 1 Jan 2027 00.00 WIB). Format ISO 8601 dengan zona waktu.
    */
    'start_at' => (string) (env('FMS_SYNC_START_AT') ?: '2027-01-01T00:00:00+07:00'),

    /*
    | Batas nominal pesanan (rupiah, e-meterai). Di atas ini baris dibuat perlu_ditinjau (OVER_LIMIT); pembeli TIDAK ditolak.
    */
    'order_limit' => (int) (env('FMS_ORDER_LIMIT') ?: 5000000),

    /*
    | Kredensial per target: URL dasar endpoint penjualan (.../api/integration/v1/lms-sales), Key ID, dan rahasia HMAC dari
    | halaman Integrasi di FMS. Kredensial staging dan produksi TERPISAH. Target tanpa ketiganya tidak dikirimi (dilaporkan di
    | halaman admin dan perintah artisan, bukan galat fatal).
    */
    'connections' => [
        'staging' => [
            'url' => env('FMS_STAGING_URL'),
            'key_id' => env('FMS_STAGING_KEY_ID'),
            'secret' => env('FMS_STAGING_SECRET'),
        ],
        'produksi' => [
            'url' => env('FMS_PRODUKSI_URL'),
            'key_id' => env('FMS_PRODUKSI_KEY_ID'),
            'secret' => env('FMS_PRODUKSI_SECRET'),
        ],
    ],

    /*
    | Pengirim (perintah fms:send-outbox): batas waktu tiap permintaan (detik) dan jumlah baris maksimal per eksekusi.
    */
    'http_timeout' => (int) (env('FMS_HTTP_TIMEOUT') ?: 12),
    'batch_size' => (int) (env('FMS_SEND_BATCH') ?: 25),

    /*
    | L-7 (K-U2): umur (hari) baris terkirim atau ditutup sebelum nama pembeli, email pembeli, nama perusahaan, dan NPWP di payload_json
    | dikosongkan oleh fms:outbox-prune. Bawaan 90 hari. L-7b: nilai di bawah batas aman 60 hari atau di atas 3650 hari tidak berlaku
    | (FmsConfig::retentionDays() memakai bawaan 90 dan perintah menampilkan peringatan); nilai kosong, nol, negatif, atau bukan angka
    | juga jatuh ke bawaan.
    */
    'retention_days' => (int) (env('FMS_RETENTION_DAYS') ?: 90),

    /*
    | L-7b (R1): probe OPSIONAL penahanan target (target ditahan karena FMS menolak kredensialnya). 0 = MATI (bawaan): target tetap
    | ditahan sampai konfigurasi berubah atau admin menindak baris penanda. Bila diisi (menit; 5 sampai 1440), tiap sekian menit HANYA
    | baris penanda dicoba ulang dengan satu permintaan: diterima FMS = penahanan lepas sendiri. Tidak ada baris lain yang dikorbankan.
    */
    'hold_probe_minutes' => (int) (env('FMS_HOLD_PROBE_MINUTES') ?: 0),

    /*
    | L-7: alamat penerima email ringkasan "ada baris perlu_ditinjau baru" (perintah fms:notify-review). KOSONG = MATI (tidak ada
    | email). Sengaja bukan FINANCE_EMAIL (kotak masuk permintaan invoice). Email hanya berisi hitungan, tanpa data pembeli.
    | Jeda minimal antar email (menit) mencegah banjir.
    */
    'review_notify_email' => (string) env('FMS_REVIEW_NOTIFY_EMAIL', ''),
    'review_notify_interval' => (int) (env('FMS_REVIEW_NOTIFY_INTERVAL') ?: 60),
];
