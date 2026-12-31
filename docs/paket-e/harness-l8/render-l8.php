<?php

/**
 * Harness pratinjau L-8 email: merender dua email L-8 dari KODE REPO (layout, templat, Mailable) ke HTML, teks polos, dan .eml,
 * TANPA DB, TANPA jaringan, TANPA mengirim ke siapa pun. Hanya untuk developer; tidak ikut deploy.
 *
 *   php docs/paket-e/harness-l8/render-l8.php <direktori-keluaran> [--aset=img]
 *
 * --aset  basis URL gambar (bawaan "img": jalur relatif ke direktori keluaran, supaya Chromium memuatnya dari file://). Ketiga PNG
 *         dari public/img/email disalin otomatis ke <direktori-keluaran>/img bila --aset berupa jalur relatif.
 *
 * Mem-boot aplikasi repo dengan lingkungan sementara (APP_ENV=testing, sqlite :memory: tanpa satu tabel pun, MAIL_MAILER=array,
 * storage sementara yang dihapus saat selesai). Bila ada kode yang menyentuh DB, render gagal keras: itu bukti templat murni tampilan.
 * Data contoh dari Tests\Feature\Fms\Concerns\MembuatDataEmailL8 (butuh autoload-dev, yaitu vendor hasil `composer install` biasa).
 */

use App\Mail\KwitansiSusulanMail;
use App\Mail\PendaftaranTerkonfirmasiMail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Fms\Concerns\MembuatDataEmailL8;

$raiz = dirname(__DIR__, 3);
$aset = 'img';
$keluaran = null;
foreach (array_slice($argv, 1) as $argumen) {
    if (preg_match('/^--aset=(.*)$/', $argumen, $cocok)) {
        $aset = $cocok[1];
    } elseif ($keluaran === null) {
        $keluaran = $argumen;
    }
}
if ($keluaran === null) {
    fwrite(STDERR, "pakai: php render-l8.php <direktori-keluaran> [--aset=img]\n");
    exit(2);
}
if (! is_dir($keluaran) && ! mkdir($keluaran, 0777, true) && ! is_dir($keluaran)) {
    fwrite(STDERR, "tidak dapat membuat $keluaran\n");
    exit(2);
}
$keluaran = realpath($keluaran);

// ---- lingkungan sementara (tidak menyentuh .env, DB, atau storage repo)
$sementara = sys_get_temp_dir().'/l8-render-'.getmypid();
register_shutdown_function(static function () use ($sementara): void {
    if (is_dir($sementara)) {
        $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sementara, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iter as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($sementara);
    }
});
foreach (['framework/views', 'framework/cache/data', 'framework/sessions', 'framework/testing', 'logs', 'app'] as $d) {
    @mkdir("$sementara/$d", 0777, true);
}
foreach ([
    'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_URL' => 'https://lms.contoh.test', 'APP_DEBUG' => 'false',
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array', 'LARAVEL_STORAGE_PATH' => $sementara, 'ADMIN_WHATSAPP' => '6285701246319',
    'APP_PACKAGES_CACHE' => "$sementara/packages.php", 'APP_SERVICES_CACHE' => "$sementara/services.php",
] as $kunci => $nilai) {
    putenv("$kunci=$nilai");
    $_ENV[$kunci] = $_SERVER[$kunci] = $nilai;
}

require $raiz.'/vendor/autoload.php';
$app = require $raiz.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config(['email_brand.aset_url' => $aset, 'program_pages.admin_whatsapp' => '6285701246319']);
Carbon::setTestNow(Carbon::parse('2027-01-12 02:45:00', 'UTC'));

if (! str_contains($aset, '://') && ! str_starts_with($aset, '/')) {
    @mkdir("$keluaran/$aset", 0777, true);
    foreach (App\Support\EmailBrand::BERKAS_ASET as $berkas) {
        copy("$raiz/public/img/email/$berkas", "$keluaran/$aset/$berkas");
    }
}

$data = new class
{
    use MembuatDataEmailL8;
};
$pdf = $data::pdfContoh(); // tiruan HANYA supaya ukuran lampiran tampil ("84 KB"); bukan PDF sungguhan

$set = [
    'pendaftaran-terkonfirmasi' => new PendaftaranTerkonfirmasiMail($data::kelasTunggal(), $pdf),
    'pendaftaran-terkonfirmasi-tanpa-lampiran' => new PendaftaranTerkonfirmasiMail($data::tanpaNomor(), null),
    'pendaftaran-terkonfirmasi-bundel' => new PendaftaranTerkonfirmasiMail($data::paket(3), $pdf),
    'kwitansi-susulan' => new KwitansiSusulanMail($data::kelasTunggal(), $pdf),
];

foreach ($set as $nama => $mail) {
    // Tautan sosial mati adalah bawaan; varian paket menampilkannya hanya untuk memperlihatkan opsi EMAIL_BRAND_SOSIAL=true.
    config(['email_brand.sosial_tampil' => $nama === 'pendaftaran-terkonfirmasi-bundel']);

    Mail::mailer('array')->to('rina.kusumawardani@contoh.test')->send($mail);
    $terkirim = Mail::mailer('array')->getSymfonyTransport()->messages()->last();
    $pesan = $terkirim->getOriginalMessage();

    file_put_contents("$keluaran/$nama.html", (string) $pesan->getHtmlBody());
    file_put_contents("$keluaran/$nama.txt", (string) $pesan->getTextBody());
    file_put_contents("$keluaran/$nama.eml", $pesan->toString());

    $lampiran = array_map(static fn ($p): string => $p->getFilename().' ('.$p->getMediaType().'/'.$p->getMediaSubtype().')', $pesan->getAttachments());
    printf(
        "%-44s html %6d byte  teks %5d byte  lampiran: %s\n  subjek: %s\n",
        $nama, strlen((string) $pesan->getHtmlBody()), strlen((string) $pesan->getTextBody()), $lampiran === [] ? '-' : implode(', ', $lampiran), $pesan->getSubject()
    );
}
