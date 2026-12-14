<?php

namespace Tests\Feature\Seeding;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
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

    public function test_dokumen_pemilik_memuat_tepat_daftar_email_demo_dan_menyebut_akun_integrasi(): void
    {
        $dokumen = strtolower((string) file_get_contents(base_path('docs/paket-d/SEEDER-TANPA-KATA-SANDI.md')));

        foreach (SeedGuard::emailDemo() as $email) {
            $this->assertStringContainsString("'$email'", $dokumen, "Kueri pemilik di dokumen belum memuat $email.");
        }

        // Kueri harus daftar persis, bukan pola domain yang juga menjaring akun nyata.
        $this->assertStringNotContainsString("like '%@trilogika.id'", $dokumen);
        $this->assertStringContainsString('integration@trilogika.id', $dokumen);
        $this->assertStringContainsString('personal_access_tokens', $dokumen);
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
            $this->assertTrue(
                $this->menjagaBarisPertama($this->semuaBerkasSeeder()[$kelas]),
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

    // --- Lingkungan ganda: app()->environment() DAN config('app.env') -------------------------------------------

    /** @return array<string, array{string, mixed}> [lingkungan terdeteksi proses, nilai config('app.env')] */
    public static function lingkunganBerbeda(): array
    {
        // Meniru `php artisan db:seed --env=local` ketika APP_ENV sebenarnya 'production': app()->environment() menjadi
        // 'local' (ditimpa opsi), tetapi config('app.env') tetap nilai APP_ENV.
        return [
            'local tetapi config production' => ['local', 'production'],
            'testing tetapi config production' => ['testing', 'production'],
            'local tetapi config Production' => ['local', 'Production'],
            'local tetapi config berspasi' => ['local', ' production '],
            'local tetapi config staging' => ['local', 'staging'],
            'local tetapi config kosong' => ['local', ''],
            'local tetapi config null' => ['local', null],
            'local tetapi config bukan teks' => ['local', ['local']],
            'production tetapi config local' => ['production', 'local'],
            'production tetapi config testing' => ['production', 'testing'],
        ];
    }

    #[DataProvider('lingkunganBerbeda')]
    public function test_penjaga_menolak_bila_salah_satu_sumber_lingkungan_bukan_local_atau_testing(string $terdeteksi, mixed $config): void
    {
        $this->app['env'] = $terdeteksi;
        config(['app.env' => $config]);
        $sebelum = $this->hitungSemuaBaris();

        foreach ($this->seederDemo() as $kelas) {
            $e = $this->tangkapPenolakan(fn () => $this->jalankanSeeder($kelas));
            $this->assertNotNull($e, "$kelas TIDAK menolak (terdeteksi=".json_encode($terdeteksi).', config='.json_encode($config).')');
            $this->assertStringContainsString('db:seed hanya untuk database lokal/uji', $e->getMessage(), $kelas);
        }

        $this->assertSame($sebelum, $this->hitungSemuaBaris(), 'Penolakan tidak boleh menulis satu baris pun.');
    }

    public function test_db_seed_force_ditolak_walau_lingkungan_terdeteksi_local_dan_config_production(): void
    {
        // Persis kasus `APP_ENV=production php artisan db:seed --env=local --force`: pertanyaan konfirmasi Laravel
        // tidak muncul (lingkungan terdeteksi 'local'), jadi hanya penjaga kita yang menahan.
        $this->app['env'] = 'local';
        config(['app.env' => 'production']);
        $sebelum = $this->hitungSemuaBaris();

        foreach ([['--force' => true], ['--class' => DatabaseSeeder::class, '--force' => true]] as $opsi) {
            $e = $this->tangkapPenolakan(fn () => Artisan::call('db:seed', $opsi + ['--no-interaction' => true]));
            $this->assertNotNull($e, 'db:seed '.json_encode($opsi).' TIDAK ditolak.');
            $this->assertStringContainsString('db:seed hanya untuk database lokal/uji', $e->getMessage());
        }

        $this->assertSame($sebelum, $this->hitungSemuaBaris());
        $this->assertSame(0, User::count());
    }

    public function test_pesan_menyebut_kedua_label_dan_bahwa_opsi_env_tidak_membuka_penjaga(): void
    {
        $this->app['env'] = 'local';
        config(['app.env' => 'production']);

        $e = $this->tangkapPenolakan(fn () => SeedGuard::pastikan());

        $this->assertNotNull($e);
        $this->assertStringContainsString('"local"', $e->getMessage());
        $this->assertStringContainsString('config app.env "production"', $e->getMessage());
        $this->assertStringContainsString('--env', $e->getMessage());
    }

    public function test_kedua_sumber_lingkungan_boleh_huruf_besar_atau_berspasi_selama_local_atau_testing(): void
    {
        foreach ([['Local', ' TESTING '], ['testing', 'local'], [' LOCAL ', 'Testing']] as [$terdeteksi, $config]) {
            $this->app['env'] = $terdeteksi;
            config(['app.env' => $config]);
            SeedGuard::pastikan();
        }

        $this->assertTrue(true); // tidak ada pengecualian
    }

    public function test_sumber_penjaga_tidak_membaca_env_atau_flag_lain_selain_config_app_env(): void
    {
        $kode = $this->kodeTanpaKomentar(database_path('seeders/Support/SeedGuard.php'));

        // Tidak ada jalan pintas berbasis variabel lingkungan dengan NAMA APA PUN (bukan hanya empat nama yang dicoba tes lain).
        $this->assertSame(0, preg_match('/\b(?:getenv|putenv|env)\s*\(/i', $kode), 'SeedGuard tidak boleh memanggil getenv()/putenv()/env().');
        $this->assertSame(0, preg_match('/\$_(?:ENV|SERVER|GET|POST|REQUEST|COOKIE)\b/', $kode), 'SeedGuard tidak boleh membaca superglobal.');
        $this->assertSame(0, preg_match('/\bargv\b/', $kode), 'SeedGuard tidak boleh membaca argv.');

        preg_match_all('/\bconfig\s*\(\s*([^)]*)\)/', $kode, $cocok);
        $this->assertNotEmpty($cocok[1], 'SeedGuard harus membaca config(\'app.env\').');
        foreach ($cocok[1] as $argumen) {
            $this->assertSame("'app.env'", trim($argumen), 'SeedGuard hanya boleh membaca config(\'app.env\'), bukan konfigurasi lain.');
        }
    }

    // --- Pesan penolakan ---------------------------------------------------------------------------------------

    public function test_pesan_penolakan_lingkungan_memberi_langkah_untuk_developer_lokal(): void
    {
        $this->app['env'] = 'development';

        $e = $this->tangkapPenolakan(fn () => SeedGuard::pastikan());

        $this->assertNotNull($e);
        $this->assertStringContainsString('APP_ENV=local', $e->getMessage());
        $this->assertStringContainsString('jangan lanjutkan', $e->getMessage());
    }

    public function test_pesan_sabuk_kedua_tidak_menyarankan_migrate_fresh_yang_menghapus_data(): void
    {
        User::factory()->create(['email' => 'nyata@contoh.test']);

        $e = $this->tangkapPenolakan(fn () => SeedGuard::pastikan());

        $this->assertNotNull($e);
        $pesan = $e->getMessage();
        // Pada database nyata berlabel salah, migrate:fresh menjatuhkan semua tabel LALU seeding lolos: jangan disarankan.
        $this->assertStringNotContainsString('migrate:fresh --seed', $pesan);
        $this->assertStringNotContainsString('Gunakan database kosong', $pesan);
        $this->assertStringContainsString('jangan menjalankan migrate:fresh', $pesan);
        $this->assertStringContainsString('db:wipe', $pesan);
        $this->assertStringContainsString('DB_DATABASE', $pesan);
        $this->assertStringContainsString('BERHENTI', $pesan);
    }

    // --- Daftar demo fail-closed ---------------------------------------------------------------------------------

    public function test_daftar_demo_tak_terbaca_membuat_penjaga_menolak_bukan_meloloskan(): void
    {
        $dir = sys_get_temp_dir().'/seedtes_demo_'.bin2hex(random_bytes(4));
        mkdir($dir.'/seeders/data', 0777, true);

        try {
            $this->app->useDatabasePath($dir);

            // (a) berkas tidak ada
            $e = $this->tangkapPenolakan(fn () => SeedGuard::emailDemo());
            $this->assertNotNull($e, 'emailDemo() harus melempar bila users.json tidak ada.');
            $this->assertStringContainsString('tidak terbaca', $e->getMessage());

            $e = $this->tangkapPenolakan(fn () => SeedGuard::pastikan());
            $this->assertNotNull($e, 'pastikan() harus menolak (bukan meloloskan) bila daftar demo tidak ada.');

            // (b) berkas ada tetapi bukan JSON yang valid / bukan daftar
            foreach (['bukan json {', '"teks"', '42', 'null'] as $isi) {
                file_put_contents($dir.'/seeders/data/users.json', $isi);
                $e = $this->tangkapPenolakan(fn () => SeedGuard::emailDemo());
                $this->assertNotNull($e, 'emailDemo() harus melempar untuk isi '.json_encode($isi));
                $this->assertStringContainsString('tidak terbaca', $e->getMessage());
            }
        } finally {
            @unlink($dir.'/seeders/data/users.json');
            @rmdir($dir.'/seeders/data');
            @rmdir($dir.'/seeders');
            @rmdir($dir);
        }
    }

    // --- Penemuan seeder tidak boleh melewati folder mana pun --------------------------------------------------------

    public function test_penemuan_seeder_mencakup_support_dan_concerns_tetapi_menyaring_non_seeder(): void
    {
        $akar = sys_get_temp_dir().'/seedtes_temu_'.bin2hex(random_bytes(4));
        $nama = 'TesPenemuanSementara'.bin2hex(random_bytes(3));
        mkdir($akar.'/Support', 0777, true);
        mkdir($akar.'/Concerns', 0777, true);
        mkdir($akar.'/Dalam/Lagi', 0777, true);

        $berkas = [
            "$akar/Support/$nama.php" => "<?php\nnamespace Database\\Seeders\\Support;\nclass $nama extends \\Illuminate\\Database\\Seeder { public function run(): void {} }\n",
            "$akar/Concerns/{$nama}Dua.php" => "<?php\nnamespace Database\\Seeders\\Concerns;\nclass {$nama}Dua extends \\Illuminate\\Database\\Seeder { public function run(): void {} }\n",
            "$akar/Dalam/Lagi/{$nama}Tiga.php" => "<?php\nnamespace Database\\Seeders\\Dalam\\Lagi;\nclass {$nama}Tiga extends \\Illuminate\\Database\\Seeder { public function run(): void {} }\n",
            "$akar/Concerns/{$nama}Sifat.php" => "<?php\nnamespace Database\\Seeders\\Concerns;\ntrait {$nama}Sifat {}\n",
            "$akar/Support/{$nama}Pembantu.php" => "<?php\nnamespace Database\\Seeders\\Support;\nfinal class {$nama}Pembantu {}\n",
        ];

        try {
            foreach ($berkas as $path => $isi) {
                file_put_contents($path, $isi);
                require_once $path;
            }

            $ditemukan = $this->seederDemo($akar);
            sort($ditemukan);

            $this->assertSame([
                "Database\\Seeders\\Concerns\\{$nama}Dua",
                "Database\\Seeders\\Dalam\\Lagi\\{$nama}Tiga",
                "Database\\Seeders\\Support\\$nama",
            ], $ditemukan, 'Seeder di folder mana pun (termasuk Support/ dan Concerns/) wajib ikut diperiksa penjaganya.');

            // Seeder palsu itu tidak memanggil penjaga: pemeriksa baris-pertama harus menolaknya (tes utama akan gagal).
            foreach (["$akar/Support/$nama.php", "$akar/Concerns/{$nama}Dua.php", "$akar/Dalam/Lagi/{$nama}Tiga.php"] as $path) {
                $this->assertFalse($this->menjagaBarisPertama($path), basename($path).' tanpa penjaga harus terdeteksi.');
            }
        } finally {
            foreach (array_keys($berkas) as $path) {
                @unlink($path);
            }
            foreach (["$akar/Dalam/Lagi", "$akar/Dalam", "$akar/Concerns", "$akar/Support", $akar] as $dir) {
                @rmdir($dir);
            }
        }
    }

    public function test_semua_berkas_di_database_seeders_dapat_dimuat_agar_tidak_lolos_dari_penemuan(): void
    {
        // Berkas yang namespace/nama kelasnya salah tidak termuat sehingga diam-diam lolos dari penemuan otomatis.
        foreach ($this->semuaBerkasSeeder() as $kelas => $path) {
            $this->assertTrue(
                class_exists($kelas) || trait_exists($kelas) || interface_exists($kelas) || enum_exists($kelas),
                "$path tidak mendefinisikan $kelas (namespace/nama kelas tidak sesuai PSR-4); penemuan seeder bisa melewatkannya."
            );
        }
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
