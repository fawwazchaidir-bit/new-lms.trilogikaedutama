<?php

/**
 * Harness pratinjau L-8 email: merender dua email L-8 dari KODE REPO (layout, templat, Mailable) ke HTML, teks polos, dan .eml,
 * TANPA DB, TANPA jaringan, TANPA mengirim ke siapa pun. Hanya untuk developer; tidak ikut deploy.
 *
 *   php docs/paket-e/harness-l8/render-l8.php <direktori-keluaran> [--aset=img]
 *
 * --aset   basis URL gambar (bawaan "img": jalur relatif ke direktori keluaran, supaya Chromium memuatnya dari file://). Ketiga PNG
 *          dari public/img/email disalin otomatis ke <direktori-keluaran>/img bila --aset berupa jalur relatif.
 * --varian  selain empat surat contoh, render juga surat UJI TEKANAN (berkas `v-*.html`): email 48 dan 90 karakter, judul dan nama 108 huruf
 *          tanpa spasi, nomor kwitansi 19, 20, 22, dan 80 karakter, URL kelas panjang, paket 40 kelas, dan gabungan semuanya. Dipakai `shots.cjs ... gerbang`
 *          untuk membuktikan tidak ada luapan mendatar pada layar 320 sampai 700 px (tinjauan RE-2, RE-4, RE-5, RE-6).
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
$varian = false;
$keluaran = null;
foreach (array_slice($argv, 1) as $argumen) {
    if (preg_match('/^--aset=(.*)$/', $argumen, $cocok)) {
        $aset = $cocok[1];
    } elseif ($argumen === '--varian') {
        $varian = true;
    } elseif ($keluaran === null) {
        $keluaran = $argumen;
    }
}
if ($keluaran === null) {
    fwrite(STDERR, "pakai: php render-l8.php <direktori-keluaran> [--aset=img] [--varian]\n");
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

if ($varian) {
    // Surat uji tekanan: data yang lazim di dunia nyata (email korporat dan instansi) dan yang ekstrem (tanpa spasi). Semua pakai data contoh
    // dengan domain `contoh.test` (termasuk subdomainnya), tidak ada data nyata.
    $email48 = 'muhammad.fadhlurrahman.nugroho@dinas.contoh.test';
    $email90 = substr(str_repeat('muhammad.fadhlurrahman.', 3), 0, 52).'@direktorat-jenderal.dinas.contoh.test';
    $huruf108 = str_repeat('Pelatihan', 12);
    $nomor80 = 'KW-LMS-2027-'.str_repeat('0123456789', 6).'01234567';
    $slug = rtrim(str_repeat('kelas-panjang-', 6), '-');
    $urlPanjang = route('classroom.show', ['course' => $slug]);
    $ekstrem = ['email' => $email90, 'nama' => $huruf108, 'judul' => $huruf108, 'metode' => $huruf108, 'nomor' => $nomor80, 'url' => $urlPanjang, 'masaAkses' => $huruf108];
    $set += [
        'v-email-48' => new PendaftaranTerkonfirmasiMail($data::kelasTunggal(['email' => $email48]), $pdf),
        'v-email-48-akun-baru' => new PendaftaranTerkonfirmasiMail($data::tanpaNomor(['email' => $email48]), null),
        'v-email-90' => new PendaftaranTerkonfirmasiMail($data::kelasTunggal(['email' => $email90]), $pdf),
        'v-judul-108' => new PendaftaranTerkonfirmasiMail($data::kelasTunggal(['judul' => $huruf108, 'nama' => $huruf108, 'metode' => $huruf108]), $pdf),
        'v-nomor-80' => new PendaftaranTerkonfirmasiMail($data::kelasTunggal(['nomor' => $nomor80]), $pdf),
        // Nomor 19 sampai 22 karakter: bentuk yang masuk akal dari FMS ('KW-LMS-2027-0000001' dan kerabatnya) dan dulu lolos dari ambang nowrap 22 karakter,
        // sehingga meluap di layar 320 px tanpa <style> (tinjauan ronde 2, R2E-1).
        'v-nomor-19' => new PendaftaranTerkonfirmasiMail($data::kelasTunggal(['nomor' => 'KW-LMS-2027-0000001']), $pdf),
        'v-nomor-20' => new PendaftaranTerkonfirmasiMail($data::kelasTunggal(['nomor' => 'KW-LMS-2027-00000123']), $pdf),
        'v-nomor-22' => new PendaftaranTerkonfirmasiMail($data::kelasTunggal(['nomor' => 'KW-LMS-2027-0000123456']), $pdf),
        'v-susulan-nomor-22' => new KwitansiSusulanMail($data::kelasTunggal(['nomor' => 'KW-LMS-2027-0000123456']), $pdf),
        'v-url-panjang' => new PendaftaranTerkonfirmasiMail($data::kelasTunggal(['url' => $urlPanjang]), $pdf),
        'v-paket-judul-108' => new PendaftaranTerkonfirmasiMail($data::paket(3, ['judul' => $huruf108, 'nama' => $huruf108]), $pdf),
        'v-paket-40' => new PendaftaranTerkonfirmasiMail($data::paket(40), $pdf),
        'v-susulan-nomor-80' => new KwitansiSusulanMail($data::kelasTunggal(['nomor' => $nomor80]), $pdf),
        'v-susulan-judul-108' => new KwitansiSusulanMail($data::kelasTunggal(['judul' => $huruf108, 'nama' => $huruf108]), $pdf),
        'v-gabungan-ekstrem' => new PendaftaranTerkonfirmasiMail($data::kelasTunggal($ekstrem + ['akunBaru' => true]), $pdf),
        'v-susulan-ekstrem' => new KwitansiSusulanMail($data::kelasTunggal($ekstrem), $pdf),
    ];
}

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
