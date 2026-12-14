<?php

namespace Database\Seeders\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Penjaga db:seed (FAIL-CLOSED, tanpa jalan pintas lewat env/flag).
 *
 * Seeder demo membuat akun (termasuk admin) dan data contoh; ia hanya boleh menyentuh database lokal/uji.
 * Dua lapis:
 *  1. Lingkungan harus 'local' atau 'testing' menurut KEDUA sumber: app()->environment() dan config('app.env').
 *     Opsi artisan --env=<nama> hanya menimpa app()->environment() pada proses itu, sedangkan config('app.env')
 *     tetap bernilai APP_ENV sebenarnya; karena itu kedua nilai wajib lolos (bila salah satu ditolak, seeding ditolak).
 *  2. Sabuk kedua bila APP_ENV salah label: tabel users tidak boleh berisi akun yang BUKAN akun demo.
 *
 * Penolakan berupa RuntimeException sebelum ada yang ditulis. Penjaga hanya menjaga langkah seeding: perintah
 * lain seperti migrate:fresh atau db:wipe di luar jangkauannya.
 */
final class SeedGuard
{
    /** Satu-satunya lingkungan yang boleh di-seed. */
    public const LINGKUNGAN_DIIZINKAN = ['local', 'testing'];

    /** Akun instruktur yang dibuat LMSContentSeeder (di luar users.json). */
    public const EMAIL_INSTRUKTUR_KONTEN = 'instructor@lms.com';

    /** Berkas daftar akun demo (relatif terhadap database_path()). */
    private const BERKAS_AKUN_DEMO = 'seeders/data/users.json';

    /**
     * @throws RuntimeException bila seeding tidak boleh berjalan.
     */
    public static function pastikan(): void
    {
        // Dua sumber: lingkungan yang terdeteksi proses ini (bisa ditimpa --env=...) dan config('app.env') (APP_ENV).
        $label = app()->environment();
        $labelConfig = config('app.env');

        if (! self::diizinkan($label) || ! self::diizinkan($labelConfig)) {
            throw new RuntimeException(
                'db:seed hanya untuk database lokal/uji (APP_ENV local atau testing); lingkungan '
                .self::tampilkanLabel($label)
                .(self::normalisasi($label) === self::normalisasi($labelConfig)
                    ? ''
                    : ' dengan config app.env '.self::tampilkanLabel($labelConfig))
                .' ditolak (opsi --env tidak dapat membuka penjaga ini: keduanya wajib local/testing). '
                .'Seeder demo membuat akun (termasuk admin) dan data contoh: jangan pernah menjalankannya di produksi. '
                .'Bila ini mesin lokal Anda, set APP_ENV=local di .env lokal lalu ulangi; bila ini server, jangan lanjutkan. '
                .'Tidak ada data yang ditulis.'
            );
        }

        $nonDemo = self::hitungAkunNonDemo();

        if ($nonDemo > 0) {
            throw new RuntimeException(
                "Seeding ditolak: tabel users berisi $nonDemo akun yang bukan akun demo, jadi database ini tampaknya "
                .'bukan database lokal/uji (mungkin produksi dengan APP_ENV yang salah). '
                .'BERHENTI: jangan menjalankan migrate:fresh atau db:wipe pada database ini; keduanya menghapus semua tabel, '
                .'lalu seeding berjalan karena tabel sudah kosong. '
                .'Periksa APP_ENV dan DB_DATABASE di .env: untuk seeding, arahkan ke database lokal KOSONG yang baru dibuat. '
                .'Tidak ada data yang ditulis.'
            );
        }
    }

    /**
     * Email akun demo (huruf kecil): semua email di users.json ditambah instruktur konten.
     *
     * @return list<string>
     */
    public static function emailDemo(): array
    {
        $path = database_path(self::BERKAS_AKUN_DEMO);
        $json = is_file($path) ? file_get_contents($path) : false;
        $data = $json === false ? null : json_decode($json, true);

        if (! is_array($data)) {
            // Fail-closed: tanpa daftar demo, penjaga tidak bisa membedakan akun nyata dari akun demo.
            throw new RuntimeException('Daftar akun demo (database/seeders/data/users.json) tidak terbaca; seeding ditolak.');
        }

        $email = [self::EMAIL_INSTRUKTUR_KONTEN];
        foreach ($data as $baris) {
            if (is_array($baris) && isset($baris['email']) && is_string($baris['email'])) {
                $email[] = $baris['email'];
            }
        }

        return array_values(array_unique(array_map('strtolower', $email)));
    }

    /** Jumlah akun di tabel users yang emailnya bukan akun demo (banding tak peka huruf besar). */
    private static function hitungAkunNonDemo(): int
    {
        $demo = self::emailDemo();
        $placeholder = implode(',', array_fill(0, count($demo), '?'));

        return DB::table('users')->whereRaw("LOWER(email) NOT IN ($placeholder)", $demo)->count();
    }

    /** Lingkungan tersebut (setelah dinormalisasi) termasuk yang boleh di-seed? */
    private static function diizinkan(mixed $label): bool
    {
        return in_array(self::normalisasi($label), self::LINGKUNGAN_DIIZINKAN, true);
    }

    /** strtolower(trim(label)); nilai yang bukan teks menjadi '' (ditolak). */
    private static function normalisasi(mixed $label): string
    {
        return is_string($label) ? strtolower(trim($label)) : '';
    }

    /** Label lingkungan untuk pesan: JSON, dipotong, supaya spasi/karakter aneh terlihat jelas. */
    private static function tampilkanLabel(mixed $label): string
    {
        $teks = is_string($label) ? $label : get_debug_type($label);

        return json_encode(mb_substr($teks, 0, 40), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '"?"';
    }
}
