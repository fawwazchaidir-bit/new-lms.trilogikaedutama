<?php

namespace App\Services;

use App\Models\LoginLink;
use App\Models\User;
use App\Support\AkunNonaktif;
use App\Support\Kewenangan;
use Illuminate\Support\Str;

/**
 * Paket E (E1, bagian 2.4): tautan masuk lewat email ("magic link") untuk pembeli yang emailnya sudah terdaftar.
 *
 * Syarat dari pemilik (semuanya diuji):
 *  - token acak 64 karakter; yang disimpan hanya HASH-nya (SHA-256);
 *  - berlaku 15 menit, SEKALI pakai (penandaan dipakai bersifat atomik: dua klik bersamaan tidak keduanya masuk);
 *  - tautan lama milik pengguna yang sama dibatalkan saat tautan baru dibuat;
 *  - TIDAK berlaku untuk akun admin dan instruktur (tautan masuk di email admin = pintu pengambilalihan akun bernilai
 *    tinggi; mereka tetap masuk dengan kata sandi);
 *  - `redirect_to` wajib jalur internal.
 */
class MagicLinkService
{
    public const TTL_MINUTES = 15;

    /**
     * Pengguna yang boleh memakai tautan masuk: bukan admin, bukan instruktur, dan (L-13b) bukan akun nonaktif. send(), show(), dan
     * consume() semuanya memanggil ini, jadi tautan yang diterbitkan SEBELUM akunnya dinonaktifkan pun tidak bisa dipakai. Akun
     * nonaktif tidak memegang peran apa pun di Kewenangan, jadi pemeriksaan staf (stafPanel) tidak boleh dipakai sendirian di sini:
     * admin yang dinonaktifkan akan lolos. Peran dibaca langsung dari tingkat akun.
     */
    public static function eligible(User $user): bool
    {
        return ! AkunNonaktif::nonaktif($user)
            && Kewenangan::tingkatAkun($user) === Kewenangan::TINGKAT_PESERTA;
    }

    /**
     * Buat tautan baru dan kembalikan token mentah (hanya ada di memori dan di email; tidak pernah disimpan).
     * Tautan lama yang belum dipakai milik pengguna ini dihapus.
     */
    public function issue(User $user, ?string $redirectTo, ?string $ip): string
    {
        LoginLink::where('user_id', $user->id)->whereNull('used_at')->delete();

        $token = Str::random(64);

        LoginLink::create([
            'user_id' => $user->id,
            'token_hash' => self::hash($token),
            'redirect_to' => self::safeRedirect($redirectTo),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'ip' => $ip,
        ]);

        return $token;
    }

    /**
     * Audit E1-5: lihat tautan TANPA menandainya dipakai. Dipakai halaman konfirmasi (GET) supaya pemindai tautan email
     * (Outlook Safelinks, antivirus, pratinjau pesan) yang membuka URL tidak menghanguskan tautan sebelum pembeli
     * mengkliknya. Hanya POST yang mengonsumsi.
     */
    public function peek(string $token): ?LoginLink
    {
        if (strlen($token) !== 64) {
            return null;
        }

        $link = LoginLink::where('token_hash', self::hash($token))->first();

        if (! $link || $link->used_at !== null || $link->expires_at->isPast()) {
            return null;
        }

        return $link->load('user');
    }

    /**
     * Tukar token menjadi pengguna: sekali pakai dan belum kedaluwarsa. Mengembalikan tautan (dengan pengguna) atau null.
     * Penandaan "dipakai" lewat UPDATE bersyarat: hanya satu dari beberapa klik serentak yang mendapat baris terubah.
     */
    public function consume(string $token): ?LoginLink
    {
        if (strlen($token) !== 64) {
            return null;
        }

        $link = LoginLink::where('token_hash', self::hash($token))->first();

        if (! $link || $link->used_at !== null || $link->expires_at->isPast()) {
            return null;
        }

        $won = LoginLink::whereKey($link->id)->whereNull('used_at')->update(['used_at' => now()]);

        return $won === 1 ? $link->load('user') : null;
    }

    /** Hanya jalur internal: diawali "/", bukan "//" atau "/\", tanpa karakter kontrol, maksimal 500 karakter. */
    public static function safeRedirect(?string $path): ?string
    {
        $path = trim((string) $path);

        if ($path === '' || strlen($path) > 500 || $path[0] !== '/' || preg_match('#^/[/\\\\]#', $path) === 1 || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return null;
        }

        return $path;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
