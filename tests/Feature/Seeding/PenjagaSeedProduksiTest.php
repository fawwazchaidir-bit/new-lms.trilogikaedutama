<?php

namespace Tests\Feature\Seeding;

use App\Models\User;
use Database\Seeders\RoleMigrationSeeder;
use Database\Seeders\Support\SeedGuard;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Penjaga db:seed (fail-closed): hanya lingkungan 'local' dan 'testing', dan hanya bila tabel users tidak berisi
 * akun non-demo. Penolakan tidak boleh menulis satu baris pun.
 */
class PenjagaSeedProduksiTest extends TestCase
{
    use MembantuTesSeed;
    use RefreshDatabase;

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

    /** @return array<string, array{string}> */
    public static function lingkunganDitolak(): array
    {
        return [
            'production' => ['production'],
            'Production' => ['Production'],
            'PRODUCTION' => ['PRODUCTION'],
            'production berspasi' => [' production '],
            'production + newline' => ["production\n"],
            'staging' => ['staging'],
            'prod' => ['prod'],
            'kosong' => [''],
            'development' => ['development'],
            'nilai aneh' => ['lokal; production'],
            'mirip local' => ['local-prod'],
        ];
    }

    #[DataProvider('lingkunganDitolak')]
    public function test_semua_seeder_demo_menolak_di_lingkungan_selain_local_dan_testing(string $label): void
    {
        $this->app['env'] = $label;
        $sebelum = $this->hitungSemuaBaris();

        foreach ($this->seederDemo() as $kelas) {
            $e = $this->tangkapPenolakan(fn () => $this->jalankanSeeder($kelas));
            $this->assertNotNull($e, "$kelas TIDAK menolak di lingkungan ".json_encode($label));
            $this->assertStringContainsString('db:seed hanya untuk database lokal/uji', $e->getMessage(), $kelas);
            $this->assertStringContainsString('produksi', $e->getMessage(), $kelas);
        }

        $this->assertSame($sebelum, $this->hitungSemuaBaris(), 'Penolakan tidak boleh menulis satu baris pun.');
    }

    public function test_pemanggilan_run_langsung_juga_ditolak_di_produksi(): void
    {
        $this->app['env'] = 'production';
        $sebelum = $this->hitungSemuaBaris();

        foreach ($this->seederDemo() as $kelas) {
            $seeder = $this->app->make($kelas);
            $e = $this->tangkapPenolakan(fn () => $seeder->run());
            $this->assertNotNull($e, "$kelas::run() langsung TIDAK menolak di produksi");
            $this->assertStringContainsString('db:seed hanya untuk database lokal/uji', $e->getMessage(), $kelas);
        }

        $this->assertSame($sebelum, $this->hitungSemuaBaris());
    }

    public function test_db_seed_dengan_force_dan_class_ditolak_di_produksi(): void
    {
        $this->app['env'] = 'production';
        $sebelum = $this->hitungSemuaBaris();

        // Tanpa kelas (DatabaseSeeder bawaan) dan dengan --class=...; --force melewati pertanyaan konfirmasi bawaan
        // Laravel, tetapi penjaga kita tetap menolak.
        $perintah = [['--force' => true]];
        foreach ($this->seederDemo() as $kelas) {
            $perintah[] = ['--class' => $kelas, '--force' => true];
        }

        foreach ($perintah as $opsi) {
            $e = $this->tangkapPenolakan(fn () => Artisan::call('db:seed', $opsi + ['--no-interaction' => true]));
            $this->assertNotNull($e, 'db:seed '.json_encode($opsi).' TIDAK ditolak di produksi');
            $this->assertStringContainsString('db:seed hanya untuk database lokal/uji', $e->getMessage());
        }

        $this->assertSame($sebelum, $this->hitungSemuaBaris());
    }

    public function test_seed_dari_tes_ditolak_di_lingkungan_produksi_berlabel_lain(): void
    {
        // Label persis 'production' dicegat lebih dulu oleh pertanyaan konfirmasi bawaan Laravel (ConfirmableTrait,
        // yang membandingkan huruf besar-kecil secara tepat). 'Production' lolos dari pertanyaan itu, jadi inilah
        // yang membuktikan penjaga kita sendiri bekerja lewat $this->seed().
        $this->app['env'] = 'Production';
        $sebelum = $this->hitungSemuaBaris();

        $e = $this->tangkapPenolakan(fn () => $this->seed());

        $this->assertNotNull($e, '$this->seed() TIDAK ditolak di produksi');
        $this->assertStringContainsString('db:seed hanya untuk database lokal/uji', $e->getMessage());
        $this->assertSame($sebelum, $this->hitungSemuaBaris());
    }

    public function test_lingkungan_local_dan_testing_diizinkan_walau_huruf_besar_atau_berspasi(): void
    {
        foreach (['local', 'testing', 'Local', ' LOCAL ', 'Testing'] as $label) {
            $this->app['env'] = $label;
            SeedGuard::pastikan();
        }

        $this->assertTrue(true); // tidak ada pengecualian
    }

    public function test_pesan_penolakan_jelas_dan_berbahasa_indonesia(): void
    {
        $this->app['env'] = 'production';

        $e = $this->tangkapPenolakan(fn () => SeedGuard::pastikan());

        $this->assertNotNull($e, 'Seharusnya menolak.');
        $this->assertStringContainsString('db:seed hanya untuk database lokal/uji', $e->getMessage());
        $this->assertStringContainsString('jangan pernah', strtolower($e->getMessage()));
        $this->assertStringContainsString('production', $e->getMessage()); // label lingkungan yang ditolak
    }

    public function test_tidak_ada_jalan_pintas_lewat_env_atau_flag(): void
    {
        $this->app['env'] = 'production';

        // Mencoba "membuka" penjaga lewat konfigurasi/env apa pun tidak boleh berpengaruh.
        foreach (['SEED_ALLOW_PRODUCTION', 'ALLOW_SEED', 'SEED_FORCE', 'FORCE_SEED'] as $nama) {
            putenv("$nama=true");
            $_ENV[$nama] = 'true';
        }
        config(['seeding.allow_production' => true, 'seeding.force' => true, 'app.debug' => true]);

        try {
            $e = $this->tangkapPenolakan(fn () => SeedGuard::pastikan());
        } finally {
            foreach (['SEED_ALLOW_PRODUCTION', 'ALLOW_SEED', 'SEED_FORCE', 'FORCE_SEED'] as $nama) {
                putenv($nama);
                unset($_ENV[$nama]);
            }
        }

        $this->assertNotNull($e, 'Penjaga tidak boleh bisa dibuka lewat env/config/flag.');
    }

    public function test_akun_non_demo_membuat_seluruh_seeding_ditolak_tanpa_membocorkan_identitas(): void
    {
        User::factory()->create(['email' => 'warga.satu@contoh.test', 'name' => 'Warga Rahasia Satu']);
        User::factory()->create(['email' => 'warga.dua@contoh.test', 'name' => 'Warga Rahasia Dua']);
        User::factory()->create(['email' => 'warga.tiga@contoh.test', 'name' => 'Warga Rahasia Tiga']);
        $sebelum = $this->hitungSemuaBaris();

        $this->assertSame('testing', app()->environment(), 'Skenario ini membuktikan sabuk kedua di lingkungan yang DIIZINKAN.');

        $semua = array_merge($this->seederDemo());
        foreach ($semua as $kelas) {
            $e = $this->tangkapPenolakan(fn () => $this->jalankanSeeder($kelas));
            $this->assertNotNull($e, "$kelas TIDAK menolak walau ada akun non-demo");
            $pesan = $e->getMessage();
            $this->assertMatchesRegularExpression('/\b3\b/', $pesan, "$kelas: pesan harus menyebut jumlah akun non-demo");
            $this->assertStringNotContainsStringIgnoringCase('contoh.test', $pesan, $kelas);
            $this->assertStringNotContainsStringIgnoringCase('warga', $pesan, $kelas);
            $this->assertStringNotContainsStringIgnoringCase('rahasia', $pesan, $kelas);
        }

        // Lewat jalur CLI juga.
        $e = $this->tangkapPenolakan(fn () => Artisan::call('db:seed', ['--no-interaction' => true]));
        $this->assertNotNull($e, 'db:seed seharusnya menolak.');
        $this->assertStringNotContainsStringIgnoringCase('contoh.test', $e->getMessage());

        $this->assertSame(3, User::count(), 'Jumlah user tidak boleh berubah.');
        $this->assertSame($sebelum, $this->hitungSemuaBaris(), 'Nol baris ditulis.');
    }

    public function test_satu_akun_non_demo_saja_sudah_cukup_untuk_menolak(): void
    {
        User::factory()->create(['email' => 'satu@contoh.test']);

        $e = $this->tangkapPenolakan(fn () => SeedGuard::pastikan());

        $this->assertNotNull($e);
        $this->assertMatchesRegularExpression('/\b1\b/', $e->getMessage());
    }

    public function test_akun_demo_saja_atau_tabel_kosong_lolos_dan_pembandingan_email_tak_peka_huruf_besar(): void
    {
        SeedGuard::pastikan(); // tabel users kosong

        User::factory()->create(['email' => 'SUPERADMIN@Trilogika.ID']);
        User::factory()->create(['email' => 'Instructor@LMS.com']);
        User::factory()->create(['email' => 'student1@trilogika.id']);

        SeedGuard::pastikan(); // hanya akun demo (daftar demo = users.json + instructor@lms.com)

        $this->assertSame(3, User::count());
    }

    public function test_daftar_demo_adalah_users_json_ditambah_instruktur_konten(): void
    {
        $daftar = SeedGuard::emailDemo();

        $this->assertCount(15, $daftar);
        $this->assertContains('instructor@lms.com', $daftar);
        $this->assertContains('superadmin@trilogika.id', $daftar);
        foreach ($daftar as $e) {
            $this->assertSame(strtolower($e), $e, 'Daftar demo dinormalisasi ke huruf kecil.');
        }
    }

    public function test_role_migration_seeder_dikecualikan_eksplisit_dan_tetap_jalan_di_produksi(): void
    {
        $this->assertSame(['RoleMigrationSeeder'], self::SEEDER_DIKECUALIKAN);
        $this->assertNotContains(RoleMigrationSeeder::class, $this->seederDemo());

        $this->app['env'] = 'production';
        $this->assertSame(0, Role::count());

        $this->jalankanSeeder(RoleMigrationSeeder::class);

        $this->assertSame(['admin', 'instructor', 'student'], Role::orderBy('name')->pluck('name')->all());
        $this->assertSame(0, User::count(), 'Seeder pengecualian tidak membuat akun.');
    }

    public function test_seeder_pengecualian_tidak_memakai_penjaga_dan_tidak_membuat_akun_atau_kata_sandi(): void
    {
        $kode = $this->kodeTanpaKomentar(database_path('seeders/RoleMigrationSeeder.php'));

        $this->assertStringNotContainsString('pastikanSeedAman', $kode);
        $this->assertStringNotContainsString('SeedPasswords', $kode);
        $this->assertStringNotContainsString('User::create', $kode);
        $this->assertStringNotContainsString('factory', strtolower($kode));
    }

    public function test_penemuan_otomatis_mencakup_semua_seeder_demo_yang_diketahui(): void
    {
        $ditemukan = array_map(fn ($k) => substr($k, strlen('Database\\Seeders\\')), $this->seederDemo());

        foreach (self::SEEDER_DEMO_WAJIB as $nama) {
            $this->assertContains($nama, $ditemukan, "$nama tidak ditemukan otomatis; penemuan seeder rusak?");
        }
        foreach ($ditemukan as $nama) {
            $this->assertStringNotContainsString('Support', $nama);
            $this->assertStringNotContainsString('Concerns', $nama);
        }
    }

    public function test_setiap_seeder_demo_memanggil_penjaga_sebagai_baris_pertama_run(): void
    {
        foreach ($this->seederDemo() as $kelas) {
            $path = $this->semuaBerkasSeeder()[$kelas];
            $kode = $this->kodeTanpaKomentar($path);

            $this->assertMatchesRegularExpression(
                '/function\s+run\s*\([^)]*\)\s*(:\s*\w+)?\s*\{\s*\$this->pastikanSeedAman\(\)\s*;/',
                $kode,
                "$kelas: baris pertama run() harus \$this->pastikanSeedAman();"
            );
        }
    }

    public function test_seeder_baru_yang_lupa_penjaga_terdeteksi_oleh_pemeriksa(): void
    {
        $lupa = new class extends Seeder
        {
            public function run(): void
            {
                // sengaja tanpa penjaga
            }
        };
        $berjaga = new class extends Seeder
        {
            public function run(): void
            {
                SeedGuard::pastikan();
            }
        };

        $this->assertFalse($this->menolakDiProduksi($lupa), 'Seeder tanpa penjaga harus terdeteksi (tes penjaga akan gagal).');
        $this->assertTrue($this->menolakDiProduksi($berjaga));
    }

    private function menolakDiProduksi(Seeder $seeder): bool
    {
        $this->app['env'] = 'production';
        try {
            return $this->tangkapPenolakan(fn () => $this->jalankanSeeder($seeder)) !== null;
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
