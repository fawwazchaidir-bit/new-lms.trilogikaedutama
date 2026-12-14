<?php

namespace Database\Seeders\Concerns;

use Database\Seeders\Support\SeedGuard;
use Database\Seeders\Support\SeedPasswordReport;
use Database\Seeders\Support\SeedPasswords;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Dipakai SETIAP seeder demo (semua seeder di database/seeders kecuali RoleMigrationSeeder, yang dikecualikan
 * secara eksplisit karena hanya memigrasikan peran lama dan tidak membuat akun/kata sandi).
 *
 * Aturan: baris PERTAMA run() wajib `$this->pastikanSeedAman();`. Tes (tests/Feature/Seeding) menemukan seeder
 * secara otomatis dari berkas dan gagal bila ada yang lupa.
 */
trait SeederDemo
{
    /**
     * Penjaga fail-closed: hanya APP_ENV local/testing dan hanya bila users tidak berisi akun non-demo.
     * Melempar RuntimeException sebelum ada yang ditulis.
     */
    protected function pastikanSeedAman(): void
    {
        SeedGuard::pastikan();
    }

    /**
     * Terbitkan kata sandi untuk akun BARU dan kembalikan hash-nya. Panggil hanya tepat sebelum akun dibuat.
     *
     * Mode senyap (-q/--quiet) menyembunyikan tabel kata sandi; kata sandi acak lalu hilang selamanya padahal akunnya
     * sudah dibuat. Karena itu, tanpa SEED_USER_PASSWORD, seeding ditolak SEBELUM akun dibuat (pesan tanpa nilai apa pun).
     * Pemanggilan programatik ($this->command null) tidak terpengaruh: kata sandi dibaca lewat SeedPasswords::issued().
     */
    protected function hashKataSandiBaru(string $email): string
    {
        $output = $this->command?->getOutput();

        if ($output !== null && $output->isQuiet() && ! SeedPasswords::memakaiKonfigurasi()) {
            $pesan = 'Mode senyap (-q/--quiet) menyembunyikan kata sandi akun demo baru, dan kata sandi acak tidak dapat '
                .'dipulihkan. Jalankan tanpa -q, atau isi SEED_USER_PASSWORD (minimal 12 karakter) di .env lokal. '
                .'Tidak ada akun yang dibuat.';

            // Mode senyap juga menyembunyikan galat; pesan ini tidak rahasia, jadi tetap ditulis agar penolakannya terbaca.
            $output->writeln('<error>'.$pesan.'</error>', OutputInterface::VERBOSITY_QUIET);

            throw new RuntimeException($pesan);
        }

        return Hash::make(SeedPasswords::issue($email));
    }

    /**
     * Seeder yang memanggil seeder lain menandai dirinya sebagai induk selama pemanggilan, sehingga seeder anak tidak
     * menayangkan kata sandi sendiri-sendiri: hanya seeder terluar yang menayangkannya, sekali.
     */
    public function call($class, $silent = false, array $parameters = [])
    {
        SeedPasswords::masukSeederInduk();

        try {
            return parent::call($class, $silent, $parameters);
        } finally {
            SeedPasswords::keluarSeederInduk();
        }
    }

    /**
     * Tayangkan kata sandi akun baru bila seeder ini yang terluar (dijalankan langsung oleh db:seed atau pemanggil).
     * $this->command bisa null pada pemanggilan programatik.
     */
    protected function tayangkanKataSandiBaru(): void
    {
        if (SeedPasswords::kedalaman() > 0) {
            return;
        }

        SeedPasswordReport::tayangkan($this->command ?? null);
    }
}
