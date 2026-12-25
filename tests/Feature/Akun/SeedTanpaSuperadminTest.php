<?php

namespace Tests\Feature\Akun;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Feature\Seeding\MembantuTesSeed;
use Tests\TestCase;

/**
 * L-13b (instruksi 3.2): tidak ada peran superadmin otomatis bagi siapa pun. Seeder demo ikut membuat PERAN superadmin (supaya
 * instalasi baru punya empat peran) tetapi tidak membuat satu pun pengguna superadmin; superadmin pertama hanya lewat perintah artisan.
 * Berkas terpisah karena penjaga seeding menolak basis data yang sudah berisi akun non-demo.
 */
class SeedTanpaSuperadminTest extends TestCase
{
    use RefreshDatabase;
    use MembantuTesSeed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bersihkanCatatanKataSandi();
        config(['seeding.password' => null]);
    }

    protected function tearDown(): void
    {
        $this->lupakanCatatanKataSandi();
        parent::tearDown();
    }

    public function test_seeder_membuat_peran_superadmin_tanpa_membuat_pengguna_superadmin(): void
    {
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->run();

        $this->assertEqualsCanonicalizing(['admin', 'instructor', 'student', 'superadmin'], Role::pluck('name')->all());
        $this->assertGreaterThan(0, User::count(), 'akun demo ada');
        $this->assertSame(
            0,
            User::query()->whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->count(),
            'seeder TIDAK membuat pengguna superadmin',
        );

        // Akun demo bernama "Super Admin" hanya berperan admin (namanya menyesatkan, perannya bukan superadmin).
        $demo = User::where('name', 'Super Admin')->first();
        $this->assertNotNull($demo);
        $this->assertSame(['admin'], $demo->roles->pluck('name')->all());
    }
}
