<?php
// L-16c (T17): membuat ikon situs dari public/img/TE.png dengan GD. BUKAN bagian aplikasi: dijalankan developer, hasilnya DI-COMMIT
// (produksi cPanel tidak punya Node dan tidak perlu GD untuk melayani ikon).
//
//   php docs/paket-e/harness-l16c/make-icons.php          membuat/memperbarui public/favicon.ico dan public/apple-touch-icon.png
//   php docs/paket-e/harness-l16c/make-icons.php --cek    hanya memeriksa (keluar 1 bila ada yang hilang/rusak); tidak menulis apa pun
//
// Rupa: huruf "TE" putih di atas latar marun merek (#8C1C1C = warna `primary` di tailwind.config.js), latar OPAK. Sumbernya (TE.png)
// berhuruf hitam di latar transparan; di layar utama iOS latar transparan diisi HITAM sehingga huruf hitam akan hilang, dan di tab
// peramban gelap juga tak terbaca. favicon.ico = ICO berisi tiga gambar PNG (16, 32, 48 px); apple-touch-icon.png = PNG 180x180 opak.
// Keluaran deterministik: dijalankan dua kali menghasilkan byte yang sama (berkas yang sama tidak ditulis ulang).

const WARNA_MERK = [0x8C, 0x1C, 0x1C];
// Ukuran => bagian kanvas yang diisi huruf (ikon kecil butuh huruf lebih besar supaya terbaca).
const ISI_HURUF = [16 => 0.72, 32 => 0.66, 48 => 0.64, 180 => 0.56];
const UKURAN_ICO = [16, 32, 48];

$akar = realpath(__DIR__ . '/../../..');
$sumber = $akar . '/public/img/TE.png';
$fav = $akar . '/public/favicon.ico';
$apple = $akar . '/public/apple-touch-icon.png';
$cek = in_array('--cek', $argv, true);

/** Memeriksa berkas ikon yang ada; mengembalikan daftar galat (kosong = sah). */
function periksa(string $fav, string $apple): array
{
    $galat = [];
    if (! is_file($fav) || filesize($fav) < 22) {
        $galat[] = 'favicon.ico hilang atau kosong';
    } else {
        $b = file_get_contents($fav);
        $kepala = unpack('vcadangan/vjenis/vjumlah', $b);
        if ($kepala['cadangan'] !== 0 || $kepala['jenis'] !== 1 || $kepala['jumlah'] < 1) {
            $galat[] = 'kepala ICO tidak sah';
        } else {
            for ($i = 0; $i < $kepala['jumlah']; $i++) {
                $e = unpack('Clebar/Ctinggi/Cwarna/Ccadangan/vbidang/vbit/Vukuran/Vgeser', substr($b, 6 + 16 * $i, 16));
                $info = @getimagesizefromstring(substr($b, $e['geser'], $e['ukuran']));
                if ($info === false || $info[2] !== IMAGETYPE_PNG || $info[0] !== $e['lebar'] || $info[1] !== $e['tinggi']) {
                    $galat[] = 'entri ICO ke-' . ($i + 1) . ' bukan PNG berukuran sama dengan direktorinya';
                }
            }
        }
    }
    $info = is_file($apple) ? @getimagesize($apple) : false;
    if ($info === false || $info[2] !== IMAGETYPE_PNG || $info[0] !== 180 || $info[1] !== 180) {
        $galat[] = 'apple-touch-icon.png hilang atau bukan PNG 180x180';
    }

    return $galat;
}

if ($cek) {
    $galat = periksa($fav, $apple);
    foreach ($galat as $g) {
        fwrite(STDERR, "GAGAL: $g\n");
    }
    echo $galat === [] ? "ikon sah (favicon.ico " . filesize($fav) . " B, apple-touch-icon.png " . filesize($apple) . " B)\n" : '';
    exit($galat === [] ? 0 : 1);
}

if (! extension_loaded('gd')) {
    fwrite(STDERR, "Ekstensi GD tidak ada.\n");
    exit(2);
}
$te = imagecreatefrompng($sumber);
imagealphablending($te, false);
imagesavealpha($te, true);
imagefilter($te, IMG_FILTER_COLORIZE, 255, 255, 255, 0); // hitam -> putih; alfa tetap

// Kotak batas huruf (piksel yang tidak transparan penuh), supaya huruf selalu terpusat dan terskala terhadap kanvas.
$lebarSumber = imagesx($te);
$tinggiSumber = imagesy($te);
$minX = $lebarSumber; $minY = $tinggiSumber; $maxX = 0; $maxY = 0;
for ($y = 0; $y < $tinggiSumber; $y++) {
    for ($x = 0; $x < $lebarSumber; $x++) {
        if (((imagecolorat($te, $x, $y) >> 24) & 0x7f) < 127) {
            $minX = min($minX, $x); $maxX = max($maxX, $x);
            $minY = min($minY, $y); $maxY = max($maxY, $y);
        }
    }
}
$lebarHuruf = $maxX - $minX + 1;
$tinggiHuruf = $maxY - $minY + 1;

$png = [];
foreach (ISI_HURUF as $n => $isi) {
    $kanvas = imagecreatetruecolor($n, $n);
    imagealphablending($kanvas, true);
    imagefilledrectangle($kanvas, 0, 0, $n, $n, imagecolorallocate($kanvas, ...WARNA_MERK));
    $lebar = (int) round($n * $isi);
    $tinggi = (int) round($lebar * $tinggiHuruf / $lebarHuruf);
    imagecopyresampled($kanvas, $te, (int) round(($n - $lebar) / 2), (int) round(($n - $tinggi) / 2), $minX, $minY, $lebar, $tinggi, $lebarHuruf, $tinggiHuruf);
    imagesavealpha($kanvas, true);
    ob_start();
    imagepng($kanvas, null, 9);
    $png[$n] = ob_get_clean();
}

// ICO: kepala (0, jenis 1, jumlah) + satu entri 16 byte per gambar + data PNG berurutan.
$ico = pack('vvv', 0, 1, count(UKURAN_ICO));
$geser = 6 + 16 * count(UKURAN_ICO);
$data = '';
foreach (UKURAN_ICO as $n) {
    $ico .= pack('CCCCvvVV', $n, $n, 0, 0, 1, 32, strlen($png[$n]), $geser + strlen($data));
    $data .= $png[$n];
}

foreach ([$fav => $ico . $data, $apple => $png[180]] as $jalur => $isi) {
    $sama = is_file($jalur) && hash_equals(hash('sha256', file_get_contents($jalur)), hash('sha256', $isi));
    if (! $sama) {
        file_put_contents($jalur, $isi);
    }
    printf("%-22s %5d byte  sha256 %s  %s\n", basename($jalur), strlen($isi), substr(hash('sha256', $isi), 0, 16), $sama ? 'tetap' : 'ditulis');
}
clearstatcache(); // filesize() memakai cache stat: tanpa ini ukuran lama (0 byte) terbaca sesudah menulis
$galat = periksa($fav, $apple);
foreach ($galat as $g) {
    fwrite(STDERR, "GAGAL: $g\n");
}
exit($galat === [] ? 0 : 1);
