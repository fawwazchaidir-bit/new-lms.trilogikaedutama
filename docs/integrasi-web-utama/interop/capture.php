<?php
// Jalankan dari root repo LMS:  php docs/integrasi-web-utama/interop/capture.php [berkas-keluaran.json]
// Menjalankan pengirim webhook LMS yang ASLI (App\Services\WebUtamaWebhook) dengan HTTP palsu, lalu menyimpan
// request yang dihasilkan (header + body persis) untuk diuji di repo web utama (lihat LmsRealRequestTest.php).
chdir(dirname(__DIR__, 3));
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

$out = $argv[1] ?? getcwd().'/lms-out.json';
$secret = 'interop-secret-'.bin2hex(random_bytes(8));
config([
    'services.web_utama.webhook_url' => 'https://web.example.test/api/webhooks/lms/course-update',
    'services.web_utama.webhook_secret' => $secret,
]);

$captured = [];
Http::fake(function (Request $r) use (&$captured) {
    $captured[] = [
        'headers' => ['X-LMS-Timestamp' => $r->header('X-LMS-Timestamp')[0], 'X-LMS-Signature' => $r->header('X-LMS-Signature')[0]],
        'body' => $r->body(),
        'content_type' => $r->header('Content-Type')[0],
    ];

    return Http::response(['message' => 'ok'], 200);
});

$svc = new App\Services\WebUtamaWebhook([]);
$svc->send('course.created', ['id' => 424242, 'title' => 'Kursus Interop “Pemasaran” — Dasar / Level 1 ✓', 'slug' => 'kursus-interop', 'description' => '<p>Deskripsi</p>', 'price' => 150000, 'thumbnail' => null, 'status' => 'published', 'category_name' => 'Kategori Interop']);
$svc->send('course.updated', ['id' => 424242, 'title' => 'Kursus Interop Diubah', 'slug' => 'kursus-interop', 'description' => 'x', 'price' => 175000, 'thumbnail' => null, 'status' => 'published', 'category_name' => 'Kategori Interop']);

file_put_contents($out, json_encode(['secret' => $secret, 'requests' => $captured], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo count($captured)." request ditangkap -> {$out}\n";
