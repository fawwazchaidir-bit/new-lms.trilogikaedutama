<?php
/**
 * L-16c: membuat salinan WebP gambar besar halaman publik (beranda, tentang, masuk, daftar) dengan GD.
 * BUKAN bagian aplikasi: dijalankan pengembang sekali per perubahan gambar, hasilnya DI-COMMIT (produksi cPanel tanpa Node/CLI gambar).
 *
 *   php docs/paket-e/harness-l16c/make-webp.php          # buat/perbarui semua salinan (idempoten: berkas yang isinya sama tidak ditulis ulang)
 *   php docs/paket-e/harness-l16c/make-webp.php --cek    # hanya periksa: berkas ada, lebar benar, tidak ada yang diperbesar; keluar 1 bila ada yang kurang
 *
 * Aturan: berkas asli TIDAK disentuh dan TIDAK dihapus; keluaran `<nama>-<lebar>.webp` di folder yang sama; lebar tidak pernah
 * melebihi lebar asli (gambar tidak diperbesar); PNG berlatar transparan diskalakan TERKALI-ALFA (premultiplied): piksel transparan
 * PNG ini berwarna hitam, jadi skala biasa menimbulkan halo gelap di tepi potongan. Kualitas 85 dipilih dari ukur ukuran vs SSIM
 * (docs/paket-e/L16C-KERANGKA-GAMBAR-FORMULIR-HP.md).
 */
const MUTU = 85;
const DASAR = __DIR__.'/../../../public/img/symposium/images/';
/** sumber (relatif DASAR) => lebar keluaran. Lebar di atas lebar asli dipotong menjadi lebar asli. */
const DAFTAR = [
    'hero/hero1.png' => [640, 960, 1440],
    'hero/hero2.png' => [640, 960, 1440],
    'hero/hero22.png' => [640, 960, 1440],
    'hero/hero3.jpeg' => [640, 960, 1024],
    'hero/about1.jpeg' => [640, 960],
    'contact-page/contact.jpg' => [526],
];

$cek = in_array('--cek', $argv, true);
// --cek hanya membaca ukuran berkas (getimagesize), jadi tidak butuh GD/WebP: tes PHPUnit dan CI boleh memanggilnya di mesin tanpa GD WebP.
if (! $cek && ! function_exists('imagewebp')) { fwrite(STDERR, "GD tanpa dukungan WebP.\n"); exit(2); }

/** Komposit di atas satu warna (hitam/putih): hasil skala keduanya cukup untuk memulihkan warna DAN alfa tanpa halo. */
function di_atas(GdImage $im, int $w, int $h, int $rgb): GdImage
{
    $c = imagecreatetruecolor($w, $h);
    imagealphablending($c, true);
    imagefilledrectangle($c, 0, 0, $w, $h, $rgb);
    imagecopy($c, $im, 0, 0, 0, 0, $w, $h);
    return $c;
}

function berlatar_transparan(string $jalur, int $tipe): bool
{
    if ($tipe !== IMAGETYPE_PNG) return false;
    $b = file_get_contents($jalur);
    return in_array(ord($b[25]), [4, 6], true) || str_contains($b, 'tRNS'); // gray+alfa, RGBA, atau palet/warna dengan tRNS
}

function skala(GdImage $im, int $ow, int $oh, int $w, bool $alfa): GdImage
{
    $h = (int) round($oh * $w / $ow);
    if (! $alfa) {
        $d = imagecreatetruecolor($w, $h);
        imagecopyresampled($d, $im, 0, 0, 0, 0, $w, $h, $ow, $oh);
        return $d;
    }
    $sh = imagecreatetruecolor($w, $h); $sp = imagecreatetruecolor($w, $h);
    $hitam = di_atas($im, $ow, $oh, 0x000000); $putih = di_atas($im, $ow, $oh, 0xFFFFFF);
    imagecopyresampled($sh, $hitam, 0, 0, 0, 0, $w, $h, $ow, $oh);
    imagecopyresampled($sp, $putih, 0, 0, 0, 0, $w, $h, $ow, $oh);
    $d = imagecreatetruecolor($w, $h); imagealphablending($d, false); imagesavealpha($d, true);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $p = imagecolorat($sh, $x, $y); $q = imagecolorat($sp, $x, $y);
            $pr = ($p >> 16) & 255; $pg = ($p >> 8) & 255; $pb = $p & 255;
            $a = 1 - ((($q >> 16 & 255) - $pr) + (($q >> 8 & 255) - $pg) + (($q & 255) - $pb)) / (3 * 255);
            $a = max(0.0, min(1.0, $a));
            if ($a < 0.002) { imagesetpixel($d, $x, $y, 0x7F000000); continue; }
            imagesetpixel($d, $x, $y, ((int) round((1 - $a) * 127) << 24) | ((int) min(255, round($pr / $a)) << 16) | ((int) min(255, round($pg / $a)) << 8) | (int) min(255, round($pb / $a)));
        }
    }
    imagealphablending($d, false); imagesavealpha($d, true);
    return $d;
}

$kurang = 0; $total = 0;
foreach (DAFTAR as $rel => $lebarLebar) {
    $jalur = DASAR.$rel;
    [$ow, $oh, $tipe] = getimagesize($jalur);
    $nama = pathinfo($rel, PATHINFO_FILENAME); $dir = dirname($jalur);
    $im = null;
    foreach (array_unique(array_map(fn ($w) => min($w, $ow), $lebarLebar)) as $w) {
        $keluar = "$dir/$nama-$w.webp";
        if ($cek) {
            if (! is_file($keluar)) { echo "KURANG  $keluar\n"; $kurang++; continue; }
            [$kw] = getimagesize($keluar);
            if ($kw !== $w || $kw > $ow) { echo "SALAH   $keluar (lebar $kw, harus $w)\n"; $kurang++; }
            $total += filesize($keluar);
            continue;
        }
        if ($im === null) {
            $im = $tipe === IMAGETYPE_PNG ? imagecreatefrompng($jalur) : imagecreatefromjpeg($jalur);
            if (! imageistruecolor($im)) imagepalettetotruecolor($im);
        }
        $d = skala($im, $ow, $oh, $w, berlatar_transparan($jalur, $tipe));
        $tmp = tempnam(sys_get_temp_dir(), 'webp');
        imagewebp($d, $tmp, MUTU);
        $baru = file_get_contents($tmp); unlink($tmp);
        $lama = is_file($keluar) ? file_get_contents($keluar) : null;
        if ($lama !== $baru) file_put_contents($keluar, $baru);
        $total += strlen($baru);
        printf("%-9s %s  %6.1f KB\n", $lama === $baru ? 'tetap' : ($lama === null ? 'baru' : 'diubah'), substr($keluar, strlen(DASAR)), strlen($baru) / 1024);
    }
}
printf("Total WebP: %.1f KB\n", $total / 1024);
exit($kurang > 0 ? 1 : 0);
