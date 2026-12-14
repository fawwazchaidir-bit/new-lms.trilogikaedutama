<?php

namespace Database\Seeders\Support;

use RuntimeException;

/**
 * Penerbit kata sandi untuk akun demo yang dibuat seeder.
 *
 * Kata sandi TIDAK PERNAH berasal dari repo: bila config('seeding.password') (env SEED_USER_PASSWORD) terisi, nilai
 * itulah yang dipakai (minimal 12 karakter); selain itu dibuat acak kriptografis, unik per akun.
 *
 * Catatan hanya hidup di memori proses PHP ini. Kelas ini tidak menulis ke berkas, log, cache, sesi, atau database.
 */
final class SeedPasswords
{
    /** Panjang minimal nilai SEED_USER_PASSWORD. */
    public const PANJANG_MINIMAL_KONFIGURASI = 12;

    /** Panjang kata sandi acak (huruf besar, huruf kecil, angka; sekitar 119 bit entropi). */
    public const PANJANG_ACAK = 20;

    private const ALFABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    /** @var array<string, array{password: string, konfigurasi: bool, tayang: bool}> email => catatan */
    private static array $catatan = [];

    /** Kedalaman pemanggilan seeder-dalam-seeder: hanya seeder terluar yang menayangkan kata sandi. */
    private static int $kedalaman = 0;

    /**
     * Terbitkan kata sandi teks biasa untuk akun BARU. Panggil hanya saat akun benar-benar akan dibuat.
     */
    public static function issue(string $email): string
    {
        $konfigurasi = self::nilaiKonfigurasi();
        $password = $konfigurasi ?? self::acakUnik();

        self::$catatan[$email] = [
            'password' => $password,
            'konfigurasi' => $konfigurasi !== null,
            'tayang' => false,
        ];

        return $password;
    }

    /**
     * Semua kata sandi yang diterbitkan di proses ini.
     *
     * @return array<string, string> email => kata sandi teks biasa
     */
    public static function issued(): array
    {
        return array_map(fn (array $c) => $c['password'], self::$catatan);
    }

    /** Lupakan semua catatan (dan kedalaman). Dipakai tes dan pemanggil programatik. */
    public static function reset(): void
    {
        self::$catatan = [];
        self::$kedalaman = 0;
    }

    /**
     * Tolak lebih awal (sebelum ada yang ditulis) bila SEED_USER_PASSWORD terisi tetapi tidak layak.
     * Pesan tidak pernah memuat nilainya.
     */
    public static function pastikanKonfigurasiValid(): void
    {
        self::nilaiKonfigurasi();
    }

    /**
     * Apakah SEED_USER_PASSWORD terisi (dan valid)? Bila ya, konsol tidak perlu menampilkan kata sandi akun baru.
     * Nilai yang terisi tetapi tidak layak melempar RuntimeException (tanpa memuat nilainya).
     */
    public static function memakaiKonfigurasi(): bool
    {
        return self::nilaiKonfigurasi() !== null;
    }

    /**
     * Ambil catatan yang belum ditayangkan lalu tandai sudah ditayangkan (tayang sekali, tidak diulang).
     *
     * @return array<string, array{password: string, konfigurasi: bool}>
     */
    public static function ambilBelumDitayangkan(): array
    {
        $hasil = [];
        foreach (self::$catatan as $email => &$catatan) {
            if (! $catatan['tayang']) {
                $hasil[$email] = ['password' => $catatan['password'], 'konfigurasi' => $catatan['konfigurasi']];
                $catatan['tayang'] = true;
            }
        }
        unset($catatan);

        return $hasil;
    }

    public static function masukSeederInduk(): void
    {
        self::$kedalaman++;
    }

    public static function keluarSeederInduk(): void
    {
        self::$kedalaman = max(0, self::$kedalaman - 1);
    }

    /** 0 = seeder terluar (yang berhak menayangkan); lebih dari 0 = sedang dipanggil dari seeder lain. */
    public static function kedalaman(): int
    {
        return self::$kedalaman;
    }

    /**
     * Nilai SEED_USER_PASSWORD, atau null bila tidak diisi. Bila diisi tetapi kurang dari 12 karakter -> RuntimeException
     * (pesan sengaja tanpa nilainya, bahkan tanpa panjangnya).
     */
    private static function nilaiKonfigurasi(): ?string
    {
        $nilai = config('seeding.password');

        if ($nilai === null || $nilai === '') {
            return null;
        }

        if (! is_string($nilai) && ! is_int($nilai)) {
            throw new RuntimeException('Pengaturan SEED_USER_PASSWORD harus berupa teks; seeding dibatalkan.');
        }

        $nilai = (string) $nilai;

        if (mb_strlen($nilai) < self::PANJANG_MINIMAL_KONFIGURASI) {
            throw new RuntimeException(
                'SEED_USER_PASSWORD terlalu pendek: minimal '.self::PANJANG_MINIMAL_KONFIGURASI.' karakter. '
                .'Perpanjang nilainya atau kosongkan agar kata sandi acak dipakai. Seeding dibatalkan; nilainya tidak ditampilkan.'
            );
        }

        return $nilai;
    }

    /** Kata sandi acak yang belum pernah diterbitkan di proses ini dan memuat huruf kecil, huruf besar, dan angka. */
    private static function acakUnik(): string
    {
        $terpakai = array_column(self::$catatan, 'password');

        do {
            $kandidat = self::acak();
        } while (
            in_array($kandidat, $terpakai, true)
            || ! preg_match('/[a-z]/', $kandidat)
            || ! preg_match('/[A-Z]/', $kandidat)
            || ! preg_match('/[0-9]/', $kandidat)
        );

        return $kandidat;
    }

    private static function acak(): string
    {
        $hasil = '';
        $maks = strlen(self::ALFABET) - 1;

        for ($i = 0; $i < self::PANJANG_ACAK; $i++) {
            $hasil .= self::ALFABET[random_int(0, $maks)];
        }

        return $hasil;
    }
}
