<?php

namespace Database\Seeders\Concerns;

use Database\Seeders\Support\SeedGuard;
use Database\Seeders\Support\SeedPasswordReport;
use Database\Seeders\Support\SeedPasswords;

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
