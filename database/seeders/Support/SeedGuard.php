<?php

namespace Database\Seeders\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Penjaga db:seed (FAIL-CLOSED, tanpa jalan pintas lewat env/flag).
 *
 * Seeder demo membuat akun (termasuk admin) dan data contoh; ia hanya boleh menyentuh database lokal/uji.
 * Dua lapis:
 *  1. APP_ENV (setelah dinormalisasi) harus 'local' atau 'testing'. Apa pun yang lain ditolak.
 *  2. Sabuk kedua bila APP_ENV salah label: tabel users tidak boleh berisi akun yang BUKAN akun demo.
 *
 * Penolakan berupa RuntimeException sebelum ada yang ditulis.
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
        $label = app()->environment();
        $lingkungan = is_string($label) ? strtolower(trim($label)) : '';

        if (! in_array($lingkungan, self::LINGKUNGAN_DIIZINKAN, true)) {
            throw new RuntimeException(
                'db:seed hanya untuk database lokal/uji (APP_ENV local atau testing); lingkungan '
                .self::tampilkanLabel($label).' ditolak. Seeder demo membuat akun (termasuk admin) dan data contoh: '
                .'jangan pernah menjalankannya di produksi. Tidak ada data yang ditulis.'
            );
        }

        $nonDemo = self::hitungAkunNonDemo();

        if ($nonDemo > 0) {
            throw new RuntimeException(
                "Seeding ditolak: tabel users berisi $nonDemo akun yang bukan akun demo, jadi database ini tampaknya "
                .'bukan database lokal/uji (mungkin produksi dengan APP_ENV yang salah). '
                .'Gunakan database kosong (php artisan migrate:fresh --seed). Tidak ada data yang ditulis.'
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

    /** Label lingkungan untuk pesan: JSON, dipotong, supaya spasi/karakter aneh terlihat jelas. */
    private static function tampilkanLabel(mixed $label): string
    {
        $teks = is_string($label) ? $label : get_debug_type($label);

        return json_encode(mb_substr($teks, 0, 40), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '"?"';
    }
}
