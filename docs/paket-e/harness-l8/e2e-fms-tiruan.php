<?php

// FMS TIRUAN untuk bukti perilaku L-8 email (e2e-alur.php). Hanya untuk uji lokal, BUKAN FMS asli dan tidak ikut deploy.
// Dijalankan sebagai router server bawaan PHP oleh e2e-alur.php (jangan dijalankan sendiri tanpa lingkungan di bawah):
//
//     E2E_STATE=<direktori> E2E_FMS_KEY_ID=<id> E2E_FMS_SECRET=<rahasia> php -S 127.0.0.1:8287 docs/paket-e/harness-l8/e2e-fms-tiruan.php
//
// Berdiri sendiri (tanpa Laravel dan tanpa kode LMS), supaya tanda tangan FMS1-HMAC-SHA256 diperiksa oleh implementasi TERPISAH dari
// FmsSignature milik LMS: bila LMS menandatangani salah, tiruan ini menjawab 401 dan alur gagal. Yang dilayani, mengikuti instruksi L-8:
//
//   POST /api/integration/v1/lms-sales            -> 201 {"data":{"receipt_number":"KW-LMS-2027-nnnnnn"}} (nomor tetap per lms_transaction_id)
//   GET  /api/integration/v1/lms-sales/{id}/pdf   -> 200 {"invoiceNumber","documentType","fileName","pdfBase64"}; 404 bila belum ada
//
// Perilaku diatur lewat berkas "mode" di $E2E_STATE (ditulis oleh e2e-alur.php, dibaca di tiap permintaan):
//   ok      sehat
//   pdf404  POST sehat, tetapi GET PDF dijawab 404 (kwitansi belum terbit)
//   mati    semua permintaan dijawab 503 (FMS mati)
//
// Tiap permintaan dicatat di "ledger.jsonl" (metode, jenis, id transaksi, mode, status, apakah tanda tangan sah). Rahasia, tanda tangan, nonce,
// dan badan permintaan TIDAK dicatat. PDF yang dilayani adalah PDF kecil sah buatan berkas ini (bukan kwitansi sungguhan); sha256-nya dicatat
// di ledger supaya lampiran email dapat dicocokkan byte demi byte.

$state = rtrim((string) getenv('E2E_STATE'), '/');
$keyId = (string) getenv('E2E_FMS_KEY_ID');
$secret = (string) getenv('E2E_FMS_SECRET');
$scopes = array_filter(explode(',', (string) (getenv('E2E_FMS_SCOPES') ?: 'write,read')));

if ($state === '' || ! is_dir($state) || $keyId === '' || $secret === '') {
    http_response_code(500);
    echo 'tiruan FMS tidak dikonfigurasi';

    return true;
}

function jawab(int $status, array $isi): bool
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($isi, JSON_UNESCAPED_UNICODE);

    return true;
}

function catat(string $state, array $baris): void
{
    file_put_contents($state.'/ledger.jsonl', json_encode($baris, JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND | LOCK_EX);
}

/** Baca-ubah-tulis berkas JSON dengan kunci eksklusif. */
function ubahJson(string $berkas, callable $ubah): mixed
{
    $f = fopen($berkas, 'c+');
    flock($f, LOCK_EX);
    $data = json_decode((string) stream_get_contents($f), true);
    $data = is_array($data) ? $data : [];
    $hasil = $ubah($data);
    ftruncate($f, 0);
    rewind($f);
    fwrite($f, json_encode($data));
    fflush($f);
    flock($f, LOCK_UN);
    fclose($f);

    return $hasil;
}

/** PDF satu halaman yang sah (xref dihitung benar), tanpa data pembeli. */
function pdfKwitansi(string $nomor, int $idTransaksi): string
{
    $esc = fn (string $s) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    $isi = "BT /F1 18 Tf 72 760 Td (KWITANSI TIRUAN - FMS UJI LOKAL) Tj ET\n"
        ."BT /F1 12 Tf 72 730 Td (Nomor: {$esc($nomor)}) Tj ET\n"
        ."BT /F1 12 Tf 72 712 Td (Transaksi LMS: {$idTransaksi}) Tj ET\n"
        ."BT /F1 10 Tf 72 680 Td (Dibuat oleh e2e-fms-tiruan.php (harness L-8 email); bukan kwitansi resmi.) Tj ET\n";
    $objek = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 5 0 R /Resources << /Font << /F1 4 0 R >> >> >>',
        4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        5 => '<< /Length '.strlen($isi)." >>\nstream\n{$isi}endstream",
    ];
    $pdf = "%PDF-1.4\n";
    $offset = [];
    foreach ($objek as $no => $badan) {
        $offset[$no] = strlen($pdf);
        $pdf .= "{$no} 0 obj\n{$badan}\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objek) + 1)."\n0000000000 65535 f \n";
    foreach ($offset as $o) {
        $pdf .= sprintf("%010d 00000 n \n", $o);
    }
    $pdf .= "trailer\n<< /Size ".(count($objek) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

    return $pdf;
}

// ----------------------------------------------------------------------------------------------------------------- permintaan

$metode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = (string) parse_url($uri, PHP_URL_PATH);
$query = (string) parse_url($uri, PHP_URL_QUERY);
$badan = (string) file_get_contents('php://input');
$mode = trim((string) @file_get_contents($state.'/mode')) ?: 'ok';

$jenis = 'lain';
$idTransaksi = 0;
if ($metode === 'POST' && $path === '/api/integration/v1/lms-sales') {
    $jenis = 'penjualan';
} elseif ($metode === 'GET' && preg_match('#^/api/integration/v1/lms-sales/(\d+)/pdf$#', $path, $m) === 1) {
    $jenis = 'pdf';
    $idTransaksi = (int) $m[1];
}

// Tanda tangan FMS1-HMAC-SHA256 (docs/INTEGRATION.md FMS): METHOD, PATH, QUERY kanonik, TIMESTAMP, NONCE, sha256(badan), dipisah "\n".
$ts = (string) ($_SERVER['HTTP_X_FMS_TIMESTAMP'] ?? '');
$nonce = (string) ($_SERVER['HTTP_X_FMS_NONCE'] ?? '');
$pairs = [];
foreach (explode('&', $query) as $kv) {
    if ($kv !== '') {
        [$k, $v] = array_pad(explode('=', $kv, 2), 2, '');
        $pairs[] = [rawurlencode(rawurldecode($k)), rawurlencode(rawurldecode($v))];
    }
}
usort($pairs, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
$kanonik = implode("\n", ['FMS1-HMAC-SHA256', strtoupper($metode), $path, implode('&', array_map(fn ($p) => $p[0].'='.$p[1], $pairs)), $ts, $nonce, hash('sha256', $badan)]);
$tandaTangan = hash_hmac('sha256', $kanonik, $secret);

$kunciSah = hash_equals($keyId, (string) ($_SERVER['HTTP_X_FMS_KEY'] ?? ''));
$ttdSah = $kunciSah && hash_equals($tandaTangan, (string) ($_SERVER['HTTP_X_FMS_SIGNATURE'] ?? ''));
$waktuSah = ctype_digit($ts) && abs(time() - (int) $ts) <= 300;
$nonceSah = preg_match('/^[A-Za-z0-9_-]{16,64}$/', $nonce) === 1;
$nonceBaru = $nonceSah && ubahJson($state.'/nonce.json', function (array &$n) use ($nonce) {
    if (isset($n[$nonce])) {
        return false;
    }
    $n[$nonce] = 1;

    return true;
});

$rekam = fn (int $status, array $tambahan = []) => catat($state, array_merge([
    'metode' => $metode, 'jenis' => $jenis, 'transaksi' => $idTransaksi, 'mode' => $mode, 'status' => $status,
    'tanda_tangan_sah' => $ttdSah, 'idempotency_key' => $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null,
], $tambahan));

if ($mode === 'mati') {
    $rekam(503);

    return jawab(503, ['error' => ['code' => 'UNAVAILABLE', 'message' => 'FMS tiruan: mode mati']]);
}

if (! $ttdSah || ! $waktuSah || ! $nonceBaru) {
    $kode = ! $ttdSah ? 'BAD_SIGNATURE' : (! $waktuSah ? 'TIMESTAMP_SKEW' : 'NONCE_REPLAYED');
    $rekam(401);

    return jawab(401, ['error' => ['code' => $kode, 'message' => 'tanda tangan ditolak']]);
}

if ($jenis === 'penjualan') {
    if (! in_array('write', $scopes, true)) {
        $rekam(403);

        return jawab(403, ['error' => ['code' => 'FORBIDDEN_SCOPE']]);
    }

    $id = (int) ((json_decode($badan, true)['lms_transaction_id'] ?? 0));
    if ($id <= 0) {
        $rekam(400);

        return jawab(400, ['error' => ['code' => 'VALIDATION_ERROR']]);
    }

    $nomor = ubahJson($state.'/receipts.json', function (array &$r) use ($id) {
        $r['n'] ??= 0;
        $r['tx'][$id] ??= 'KW-LMS-2027-'.sprintf('%06d', ++$r['n']);

        return $r['tx'][$id];
    });
    $rekam(201);

    return jawab(201, ['data' => ['receipt_number' => $nomor]]);
}

if ($jenis === 'pdf') {
    if (! in_array('read', $scopes, true)) {
        $rekam(403);

        return jawab(403, ['error' => ['code' => 'FORBIDDEN_SCOPE']]);
    }

    $nomor = ubahJson($state.'/receipts.json', fn (array &$r) => $r['tx'][$idTransaksi] ?? null);

    if ($mode === 'pdf404' || $nomor === null) {
        $rekam(404);

        return jawab(404, ['error' => ['code' => 'NOT_FOUND', 'message' => 'kwitansi belum ada']]);
    }

    $pdf = pdfKwitansi($nomor, $idTransaksi);
    $rekam(200, ['pdf_sha256' => hash('sha256', $pdf), 'pdf_bytes' => strlen($pdf)]);

    return jawab(200, ['data' => [
        'invoiceNumber' => $nomor,
        'documentType' => 'RECEIPT',
        'fileName' => "{$nomor}.pdf",
        'pdfBase64' => base64_encode($pdf),
    ]]);
}

$rekam(404);

return jawab(404, ['error' => ['code' => 'NOT_FOUND']]);
