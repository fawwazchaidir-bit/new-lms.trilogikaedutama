<?php
// Generator PDF uji L-16b (PHP murni, tanpa pustaka; berkas hasil TIDAK dikomit). PDF 1.4, A4 (595.28 x 841.89 pt), font standar Helvetica/Courier.
// Pemakaian: php docs/paket-e/harness-l16b/make-pdf.php <keluaran.pdf> <jumlah-halaman> [judul] [padding-byte]
//  - tiap halaman: nomor halaman SANGAT BESAR (mudah dilihat pada thumbnail dan setelah zoom), tepi halaman berbingkai tipis,
//    kisi garis rambut 0,25 pt (uji ketajaman), lingkaran konsentris, bagan resolusi garis (jarak makin rapat), teks 12/9/7/5,5/4 pt.
//  - padding-byte: tambah objek aliran acak yang tidak dirujuk (agar berkas jadi besar, mis. 6 MB, tetap PDF sah) untuk uji unggah.
if ($argc < 3) { fwrite(STDERR, "pakai: php make-pdf.php keluaran.pdf jumlah [judul] [padding]\n"); exit(1); }
[$_, $out, $n] = $argv; $n = (int) $n; $title = $argv[3] ?? 'Materi Uji L-16b'; $pad = (int) ($argv[4] ?? 0);

$W = 595.28; $H = 841.89;
$objs = []; // nomor => isi
$add = function (string $body) use (&$objs): int { $objs[] = $body; return count($objs); };
// 1 = Catalog, 2 = Pages (diisi belakangan), 3 = Helvetica, 4 = Helvetica-Bold, 5 = Courier
$objs[1] = ''; $objs[2] = '';
$f1 = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
$f2 = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
$f3 = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';
$objs[3] = $f1; $objs[4] = $f2; $objs[5] = $f3;

$esc = fn (string $s): string => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
// Lebar rata-rata Helvetica-Bold digit = 556/1000
$digitW = fn (string $s, float $size): float => strlen($s) * 0.556 * $size;

$lorem = [
    'Menyusun rencana pelatihan berbasis kompetensi sesuai SKKNI memerlukan analisis kebutuhan, perumusan tujuan, dan pemilihan metode yang tepat.',
    'Peserta mempelajari unit kompetensi, elemen, dan kriteria unjuk kerja, lalu menerapkannya pada studi kasus yang disiapkan fasilitator.',
    'Penilaian dilakukan melalui pre-test, post-test, tugas harian, dan tugas akhir; nilai akhir dihitung dari bobot yang ditetapkan kursus.',
    'Dokumen ini hanya berkas uji untuk mengukur tampilan viewer PDF di HP dan desktop. Isinya tidak mewakili materi sungguhan.',
];

$pageIds = [];
for ($p = 1; $p <= $n; $p++) {
    $c = [];
    $c[] = '0.8 w 0.6 G ' . sprintf('%.2f %.2f %.2f %.2f re S', 14, 14, $W - 28, $H - 28);           // bingkai tepi
    // Kisi garis rambut 0,25 pt tiap 20 pt di bagian bawah (uji ketajaman garis tipis)
    $c[] = '0.25 w 0.75 G';
    for ($x = 40; $x <= $W - 40; $x += 20) { $c[] = sprintf('%.2f %.2f m %.2f %.2f l S', $x, 40, $x, 200); }
    for ($y = 40; $y <= 200; $y += 20) { $c[] = sprintf('%.2f %.2f m %.2f %.2f l S', 40, $y, $W - 40, $y); }
    // Lingkaran konsentris (kurva Bezier) di kanan, di atas kisi
    $cx = $W - 100; $cy = 262; $k = 0.5522847498;
    $c[] = '0.35 w 0.2 G';
    for ($r = 5; $r <= 40; $r += 5) {
        $c[] = sprintf('%.2f %.2f m %.2f %.2f %.2f %.2f %.2f %.2f c %.2f %.2f %.2f %.2f %.2f %.2f c %.2f %.2f %.2f %.2f %.2f %.2f c %.2f %.2f %.2f %.2f %.2f %.2f c S',
            $cx + $r, $cy, $cx + $r, $cy + $k * $r, $cx + $k * $r, $cy + $r, $cx, $cy + $r,
            $cx - $k * $r, $cy + $r, $cx - $r, $cy + $k * $r, $cx - $r, $cy,
            $cx - $r, $cy - $k * $r, $cx - $k * $r, $cy - $r, $cx, $cy - $r,
            $cx + $k * $r, $cy - $r, $cx + $r, $cy - $k * $r, $cx + $r, $cy);
    }
    // Bagan resolusi: kelompok garis vertikal dengan jarak 4, 3, 2, 1,5, 1 pt
    $c[] = '0 G'; $x0 = 44;
    foreach ([4, 3, 2, 1.5, 1] as $sp) {
        $c[] = sprintf('%.2f w', $sp / 2);
        for ($i = 0; $i < 10; $i++) { $c[] = sprintf('%.2f %.2f m %.2f %.2f l S', $x0 + $i * $sp, 240, $x0 + $i * $sp, 285); }
        $x0 += 10 * $sp + 14;
    }
    // Header
    $c[] = 'BT /F2 16 Tf 0.1 0.1 0.35 rg 36 ' . ($H - 48) . ' Td (' . $esc("$title  -  Halaman $p dari $n") . ') Tj ET';
    $c[] = 'BT /F1 9 Tf 0.35 g 36 ' . ($H - 64) . ' Td (' . $esc('Berkas uji: teks 12/9/7/5,5/4 pt, garis rambut 0,25 pt, bagan resolusi, lingkaran konsentris.') . ') Tj ET';
    // Teks kecil bertingkat DI ATAS nomor, dibungkus agar tidak keluar tepi
    $ty = $H - 92; $c[] = '0 g';
    foreach ([[12, 'F1'], [9, 'F1'], [7, 'F1'], [5.5, 'F1'], [4, 'F1'], [7, 'F3'], [5.5, 'F3']] as $i => [$fs, $fn]) {
        $txt = sprintf('[%s %.1f pt] %s', $fn === 'F3' ? 'Courier' : 'Helvetica', $fs, $lorem[($p + $i) % count($lorem)]);
        $maxChars = (int) floor(($W - 80) / ($fs * ($fn === 'F3' ? 0.6 : 0.5)));
        foreach (explode("\n", wordwrap($txt, $maxChars, "\n", true)) as $line) {
            $c[] = sprintf('BT /%s %.1f Tf 40 %.2f Td (%s) Tj ET', $fn, $fs, $ty, $esc($line));
            $ty -= $fs + 3;
        }
        $ty -= 5;
    }
    // Nomor halaman raksasa di tengah-bawah teks
    $num = (string) $p; $size = 240; while ($digitW($num, $size) > $W - 120) { $size -= 10; }
    $tx = ($W - $digitW($num, $size)) / 2;
    $c[] = sprintf('BT /F2 %d Tf 0.55 0.1 0.1 rg %.2f %.2f Td (%s) Tj ET', $size, $tx, 320, $num);
    $c[] = sprintf('BT /F1 8 Tf 0.4 g 40 22 Td (%s) Tj ET', $esc("Kaki halaman $p / $n  |  tepi kiri-bawah. Jika bingkai tampak utuh di keempat sisi, seluruh halaman terlihat."));
    $stream = gzcompress(implode("\n", $c), 9);
    $content = $add("<< /Length " . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream");
    $page = $add("<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $W $H] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents $content 0 R >>");
    $pageIds[] = $page;
}
if ($pad > 0) { // objek aliran tak dirujuk berisi byte acak
    $junk = random_bytes($pad);
    $add("<< /Length $pad >>\nstream\n" . $junk . "\nendstream");
}
$objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
$objs[2] = '<< /Type /Pages /Kids [' . implode(' ', array_map(fn ($i) => "$i 0 R", $pageIds)) . "] /Count $n >>";
ksort($objs);

$pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off = [];
foreach ($objs as $i => $body) { $off[$i] = strlen($pdf); $pdf .= "$i 0 obj\n$body\nendobj\n"; }
$xref = strlen($pdf); $cnt = count($objs) + 1;
$pdf .= "xref\n0 $cnt\n0000000000 65535 f \n";
foreach ($objs as $i => $_b) { $pdf .= sprintf("%010d 00000 n \n", $off[$i]); }
$pdf .= "trailer\n<< /Size $cnt /Root 1 0 R /Info << /Title (" . $esc($title) . ") >> >>\nstartxref\n$xref\n%%EOF\n";
file_put_contents($out, $pdf);
echo basename($out), ' ', $n, ' halaman, ', strlen($pdf), " byte\n";
