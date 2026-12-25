<?php

/*
 * validasi-env.php: periksa sintaks salinan .env SEBELUM menimpa .env produksi.
 *
 * Pemakaian (di folder aplikasi, tempat vendor/autoload.php berada):
 *     cd <APP> && php /jalur/ke/validasi-env.php .env.baru
 *
 * Mengapa: 10 Des 2026, nilai SMTP berspasi tanpa tanda kutip membuat .env gagal di-parse dan LMS 500
 * sampai nilainya dikembalikan. Skrip ini memakai parser yang sama dengan aplikasi (vlucas/phpdotenv).
 *
 * Keluaran SENGAJA tidak memuat nilai apa pun dan tidak mencetak pesan galat parser (pesan itu bisa memuat
 * potongan baris .env, termasuk kata sandi): hanya nama kunci yang kosong, APP_ENV, dan APP_DEBUG.
 * Kode keluar 0 = aman ditimpa; 1 = jangan ditimpa; 2 = salah pakai.
 */

$berkas = $argv[1] ?? '';
if ($berkas === '' || strpbrk($berkas, "/\\") !== false) {
    fwrite(STDERR, "Pemakaian: php validasi-env.php <nama-berkas-di-folder-ini>, mis. .env.baru\n");
    exit(2);
}
if (! is_file(getcwd().'/vendor/autoload.php') || ! is_file(getcwd().'/'.$berkas)) {
    fwrite(STDERR, "Jalankan dari folder aplikasi (harus ada vendor/autoload.php dan $berkas).\n");
    exit(2);
}

require getcwd().'/vendor/autoload.php';

try {
    $nilai = Dotenv\Dotenv::createArrayBacked(getcwd(), $berkas)->load();
} catch (Throwable $e) {
    echo 'GALAT SINTAKS ('.get_class($e)."): perbaiki $berkas, JANGAN timpa .env.\n";
    echo "Penyebab umum: nilai berspasi atau berisi # atau \$ tanpa tanda kutip (tulis dengan \"...\").\n";
    exit(1);
}

$gagal = false;
foreach (['APP_KEY', 'DB_DATABASE', 'DB_USERNAME'] as $kunci) {
    if (($nilai[$kunci] ?? '') === '') {
        echo "KOSONG: $kunci\n";
        $gagal = true;
    }
}
echo 'APP_ENV='.($nilai['APP_ENV'] ?? '(kosong)').' APP_DEBUG='.($nilai['APP_DEBUG'] ?? '(kosong)')."\n";
if (($nilai['APP_ENV'] ?? '') === 'production' && in_array(strtolower((string) ($nilai['APP_DEBUG'] ?? '')), ['true', '1'], true)) {
    echo "PERINGATAN: APP_DEBUG menyala di production.\n";
    $gagal = true;
}
echo $gagal ? "TIDAK AMAN ditimpa.\n" : "Sintaks $berkas OK.\n";
exit($gagal ? 1 : 0);
