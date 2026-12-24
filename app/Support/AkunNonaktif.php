<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * L-13b: satu tempat yang menjawab "apakah akun ini nonaktif?" untuk semua jalur masuk (kata sandi, tautan masuk, API, token Sanctum,
 * sesi yang sedang berjalan). Akun nonaktif (users.deactivated_at terisi) tidak bisa masuk, tetapi seluruh datanya tetap utuh.
 *
 * Dua kegunaan yang SENGAJA dipisah:
 *  - nonaktif(): membaca ATRIBUT model, tanpa SQL. Aman dipanggil di jalur masuk dan di setiap permintaan, juga sebelum migrasi
 *    kolom dijalankan (atribut tidak ada = aktif), sehingga kode yang terpasang sebelum `php artisan migrate` tidak pernah membuat
 *    login 500.
 *  - skemaSiap(): apakah kolom nonaktif sudah ada. Hanya dipakai di tempat yang MENULIS atau MENYARING kolom itu (aksi
 *    nonaktifkan/aktifkan, penyaring status, daftar instruktur aktif). Pola PostTestArchiveSchema (L-10): hanya hasil positif
 *    yang diingat (satu kueri skema per proses); hasil negatif tidak diingat karena `migrate` berlaku seketika di proses berikutnya.
 */
final class AkunNonaktif
{
    private const TABEL = 'users';

    private static bool $siap = false;

    /** Akun nonaktif. Tamu (null) bukan nonaktif. Hanya membaca atribut, tanpa kueri. */
    public static function nonaktif(?User $user): bool
    {
        return $user !== null && $user->getAttribute('deactivated_at') !== null;
    }

    /** Kedua kolom nonaktif ada (migrasi sudah dijalankan). */
    public static function skemaSiap(): bool
    {
        if (self::$siap) {
            return true;
        }

        $kolom = array_map('strtolower', Schema::getColumnListing(self::TABEL));

        return self::$siap = in_array('deactivated_at', $kolom, true) && in_array('deactivated_by', $kolom, true);
    }

    /** Lupakan hasil positif yang diingat (dipakai tes yang menjatuhkan kolom sungguhan, dan setelah rollback). */
    public static function forget(): void
    {
        self::$siap = false;
    }

    /**
     * Pesan galat untuk login kata sandi yang GAGAL. Pesan khusus akun nonaktif hanya bila kata sandinya benar (usulan N18): yang
     * tidak punya kata sandi tidak boleh tahu status akun. Selalu tepat satu Hash::check (hash dummy bila akun tidak ada) supaya waktu
     * respons tidak membedakan akun nonaktif, seperti Api\AuthController.
     *
     * @param  array{email?: mixed, password?: mixed}  $kredensial
     */
    public static function pesanLogin(array $kredensial): string
    {
        $dummy = '$2y$12$j0ZUS1GSKbBf11TgxIEMoe167t.DTJtJpbmsKC.gRlCPneJ1MC6/a';

        $email = is_string($kredensial['email'] ?? null) ? $kredensial['email'] : '';
        $sandi = is_string($kredensial['password'] ?? null) ? $kredensial['password'] : '';

        $user = $email === '' ? null : User::query()->where('email', $email)->first();
        $benar = Hash::check($sandi, $user?->password ?? $dummy);

        return ($user !== null && $benar && self::nonaktif($user)) ? trans('auth.nonaktif') : trans('auth.failed');
    }
}
