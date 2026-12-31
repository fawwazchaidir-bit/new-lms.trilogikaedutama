<?php

/**
 * Harness L-8 email (tinjauan TSU-03 dan TSU-06): membuktikan batas unduhan GET PDF terhadap SERVER HTTP NYATA dan handler cURL Guzzle
 * nyata (tes PHPUnit memakai Http::fake dan tidak dapat memperlihatkan perilaku handler). Hanya untuk developer; tidak ikut deploy.
 *
 * Satu berkas, tiga peran:
 *   php docs/paket-e/harness-l8/probe-batas-unduhan.php [port]      peran INDUK: menyalakan `php -S 127.0.0.1:<port>` dengan berkas ini sebagai
 *                                                                   router, menjalankan tiap skenario sebagai proses anak dengan
 *                                                                   memory_limit=128M, mencetak tabel, lalu mematikan server (hanya yang ia mulai)
 *   (php -S ... probe-batas-unduhan.php)                            peran ROUTER (PHP_SAPI = cli-server): FMS tiruan, id menentukan skenario
 *   php probe-batas-unduhan.php anak <id> <port>                    peran ANAK: boot aplikasi, FmsClient::receiptPdf(<id>), cetak hasil
 *
 * Skenario (id): 1 badan kecil sah; 2 Content-Length 300 MB diumumkan; 3 badan 300 MB tanpa Content-Length; 4 PDF 2 MiB sah (base64 sekitar
 * 2,8 MB, di bawah batas tetapi di atas ambang 2 MiB php://temp). Hasil yang benar: 1 dan 4 `ok`; 2 dan 3 `invalid` (FMS_RESPONS_TIDAK_SAH)
 * tanpa fatal memori. Tambahkan `strace -f -e trace=openat` di depan perintah anak untuk memeriksa berkas sementara (skenario 4: nol berkas
 * dibuat; sebelum perbaikan satu berkas /tmp/php* dibuat). Tidak memakai database, `.env` produksi, atau jaringan luar: semua nilai FMS palsu.
 * Butuh APP_KEY (dari .env atau lingkungan) agar aplikasi dapat di-boot.
 */
if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

    if (! preg_match('#/lms-sales/(\d+)/pdf$#', (string) $path, $m)) {
        http_response_code(404);
        echo '{}';

        return true;
    }

    header('Content-Type: application/json');
    $besar = function (int $mb): void {
        echo '{"data":{"invoiceNumber":"KW-1","pdfBase64":"';
        for ($i = 0; $i < $mb; $i++) {
            echo str_repeat('A', 1048576);
            flush();
        }
        echo '"}}';
    };

    switch ((int) $m[1]) {
        case 1:
            echo json_encode(['data' => ['invoiceNumber' => 'KW-1', 'documentType' => 'RECEIPT', 'fileName' => 'k.pdf', 'pdfBase64' => base64_encode('%PDF-1.4 kecil')]]);
            break;
        case 2:
            header('Content-Length: '.(300 * 1048576));
            $besar(300);
            break;
        case 3:
            $besar(300);
            break;
        case 4:
            echo json_encode(['data' => ['invoiceNumber' => 'KW-1', 'documentType' => 'RECEIPT', 'fileName' => 'k.pdf', 'pdfBase64' => base64_encode('%PDF-'.str_repeat('A', 2 * 1048576 - 5))]]);
            break;
        default:
            http_response_code(404);
            echo '{}';
    }

    return true;
}

$akar = dirname(__DIR__, 3);

if (($argv[1] ?? '') === 'anak') {
    [, , $id, $port] = $argv;
    chdir($akar);
    require $akar.'/vendor/autoload.php';
    $app = require $akar.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    config([
        'fms.connections.staging' => ['url' => "http://127.0.0.1:{$port}/api/integration/v1/lms-sales", 'key_id' => 'fmsk_0123456789abcdef0123', 'secret' => 'fmss_palsu-uji'],
        'fms.http_timeout' => 20,
    ]);
    $mulai = microtime(true);
    $hasil = App\Services\Fms\FmsClient::forTarget('staging')->receiptPdf((int) $id);
    printf("id=%d jenis=%s kode=%s detik=%.1f puncak_memori=%.1fMB\n", $id, $hasil->kind, $hasil->code ?? '-', microtime(true) - $mulai, memory_get_peak_usage(true) / 1048576);
    exit(0);
}

$port = (int) ($argv[1] ?? 8281);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", __FILE__], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
usleep(800_000);

try {
    foreach ([1 => 'badan kecil sah', 4 => 'PDF 2 MiB sah (di atas ambang php://temp)', 2 => 'Content-Length 300 MB', 3 => '300 MB tanpa Content-Length'] as $id => $nama) {
        echo str_pad($nama, 46).' => ';
        $keluaran = [];
        exec(escapeshellarg(PHP_BINARY).' -d memory_limit=128M '.escapeshellarg(__FILE__)." anak {$id} {$port} 2>&1", $keluaran, $kode);
        $teks = trim((string) preg_replace('/\s+/', ' ', implode(' ', $keluaran)));
        echo $kode === 0 ? $teks : "PROSES MATI (kode keluar {$kode}): ".mb_substr($teks, 0, 120);
        echo PHP_EOL;
    }
} finally {
    proc_terminate($server);
    proc_close($server);
}
