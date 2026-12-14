<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Concerns\SeederDemo;
use Database\Seeders\Support\SeedPasswords;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;

class UserSeeder extends Seeder
{
    use SeederDemo;

    /**
     * Berkas data akun demo. Hanya berisi name/email/role: kata sandi TIDAK ada di repo, dibuat saat seeding
     * (lihat SeedPasswords). Metode ini protected supaya tes bisa menimpanya.
     */
    protected function dataPath(): string
    {
        return database_path('seeders/data/users.json');
    }

    public function run()
    {
        $this->pastikanSeedAman();
        // Tolak lebih awal (sebelum ada yang ditulis) bila SEED_USER_PASSWORD terisi tetapi tidak layak.
        SeedPasswords::pastikanKonfigurasiValid();

        $jsonPath = $this->dataPath();

        if (!File::exists($jsonPath)) {
            $this->command?->error("Berkas users.json tidak ditemukan di $jsonPath");
            return;
        }

        $usersData = json_decode(File::get($jsonPath), true);

        if (!is_array($usersData)) {
            throw new RuntimeException('Format users.json tidak valid: harus berupa daftar akun.');
        }

        // Periksa SEMUA baris dulu, baru menulis: satu baris bermasalah membatalkan seluruhnya.
        foreach ($usersData as $index => $userData) {
            $this->validasiBaris($userData, $index + 1);
        }

        try {
            foreach ($usersData as $userData) {
                $user = User::where('email', $userData['email'])->first();

                // Kata sandi HANYA dibuat untuk akun baru; akun yang sudah ada tidak diubah kata sandinya.
                if ($user === null) {
                    $user = User::create([
                        'name' => $userData['name'],
                        'email' => $userData['email'],
                        'password' => Hash::make(SeedPasswords::issue($userData['email'])),
                    ]);
                }

                // Assign Role
                if (isset($userData['role'])) {
                    $role = Role::firstOrCreate(['name' => $userData['role']]);
                    if (!$user->hasRole($userData['role'])) {
                        $user->assignRole($role);
                    }
                }
            }
        } finally {
            // Walau gagal di tengah jalan, kata sandi akun yang sempat dibuat tetap ditayangkan (sekali).
            $this->tayangkanKataSandiBaru();
        }
    }

    /**
     * Satu baris data akun: wajib punya name dan email, dan TIDAK boleh memuat kunci yang berbau rahasia
     * (pass, secret, token, hash; tak peka huruf besar). Ini mencegah kata sandi ditaruh kembali di repo.
     * Pesan tidak pernah memuat nilai apa pun dari baris tersebut.
     */
    private function validasiBaris(mixed $userData, int $nomor): void
    {
        if (!is_array($userData)) {
            throw new RuntimeException("users.json baris ke-$nomor tidak valid: harus berupa objek akun.");
        }

        foreach (array_keys($userData) as $kunci) {
            if (preg_match('/pass|secret|token|hash/i', (string) $kunci)) {
                throw new RuntimeException(
                    "users.json baris ke-$nomor memuat kunci yang berbau rahasia (pass/secret/token/hash). "
                    .'Kata sandi tidak boleh disimpan di repo: seeder membuatnya sendiri saat dijalankan. Tidak ada data yang ditulis.'
                );
            }
        }

        foreach (['name', 'email'] as $wajib) {
            if (!isset($userData[$wajib]) || !is_string($userData[$wajib]) || trim($userData[$wajib]) === '') {
                throw new RuntimeException("users.json baris ke-$nomor tidak punya \"$wajib\" yang valid.");
            }
        }
    }
}
