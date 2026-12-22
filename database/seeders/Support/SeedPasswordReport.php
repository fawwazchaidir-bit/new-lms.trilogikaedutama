<?php

namespace Database\Seeders\Support;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Menayangkan kata sandi akun demo yang BARU dibuat, sekali, ke konsol. Tidak menyimpan apa pun.
 */
final class SeedPasswordReport
{
    /**
     * Cetak ke $command: tabel email | peran | kata sandi (atau pemberitahuan bila SEED_USER_PASSWORD dipakai, atau
     * pemberitahuan bahwa tidak ada akun baru). $command == null (pemanggilan programatik) -> tidak mencetak apa pun;
     * kata sandi tetap dapat dibaca pemanggil lewat SeedPasswords::issued().
     */
    public static function tayangkan(?Command $command): void
    {
        // Selalu ambil (dan tandai sudah tayang) supaya tidak pernah tercetak dua kali di proses yang sama.
        $baru = SeedPasswords::ambilBelumDitayangkan();

        if ($command === null) {
            return;
        }

        if ($baru === []) {
            $command->newLine();
            $command->info('Tidak ada akun demo baru: akun yang sudah ada tidak diubah kata sandinya.');

            return;
        }

        $acak = array_filter($baru, fn (array $c) => ! $c['konfigurasi']);
        $dariKonfigurasi = count($baru) - count($acak);

        $command->newLine();

        if ($dariKonfigurasi > 0) {
            $command->info(
                "$dariKonfigurasi akun demo baru dibuat dengan kata sandi dari SEED_USER_PASSWORD "
                .'(nilainya tidak ditampilkan). Akun yang sudah ada tidak diubah kata sandinya.'
            );
        }

        if ($acak === []) {
            return;
        }

        $peran = self::peranPerEmail(array_keys($acak));
        $baris = [];
        foreach ($acak as $email => $catatan) {
            $baris[] = [$email, $peran[strtolower($email)] ?? '-', $catatan['password']];
        }

        $command->warn(
            'KATA SANDI AKUN DEMO BARU: ditampilkan sekali, tidak disimpan di mana pun; simpan sendiri bila perlu. '
            .'Akun yang sudah ada tidak diubah kata sandinya.'
        );
        $command->table(['Email', 'Peran', 'Kata sandi'], $baris);
    }

    /**
     * @param  list<string>  $email
     * @return array<string, string> email huruf kecil => nama peran
     */
    private static function peranPerEmail(array $email): array
    {
        $hasil = [];
        foreach (User::query()->with('roles:id,name')->whereIn('email', $email)->get() as $user) {
            $hasil[strtolower($user->email)] = $user->roles->pluck('name')->implode(', ');
        }

        return $hasil;
    }
}
