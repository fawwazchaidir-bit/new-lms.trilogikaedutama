<?php

namespace Tests\Feature\Seeding;

use App\Models\User;
use App\Models\Category;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Support\SeedPasswords;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Kata sandi akun demo dibuat saat seeding (acak per akun, atau satu nilai dari SEED_USER_PASSWORD), ditampilkan
 * sekali di konsol, dan tidak pernah berasal dari repo. Semua nilai kata sandi di tes ini dibuat acak saat tes jalan.
 */
class KataSandiSeedTest extends TestCase
{
    use MembantuTesSeed;
    use RefreshDatabase;

    private const EMAIL_INSTRUKTUR_KONTEN = 'instructor@lms.com';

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

    /** Jalankan db:seed lewat artisan dan kembalikan keluaran konsolnya. */
    private function seedLewatKonsol(array $opsi = []): string
    {
        $kode = Artisan::call('db:seed', $opsi + ['--no-interaction' => true]);
        $this->assertSame(0, $kode);

        return Artisan::output();
    }

    private function hashPerEmail(): array
    {
        return User::query()->orderBy('email')->pluck('password', 'email')->all();
    }

    // (5) Jalur bahagia -----------------------------------------------------------------------------------------

    public function test_db_seed_membuat_14_akun_plus_instruktur_konten_dan_kata_sandi_tercetak_benar(): void
    {
        $keluaran = $this->seedLewatKonsol();
        $tabel = $this->bacaTabelKataSandi($keluaran);

        $this->assertSame(15, User::count());
        $this->assertCount(15, $tabel, 'Tabel konsol harus memuat 14 akun users.json + instructor@lms.com.');
        $this->assertArrayHasKey(self::EMAIL_INSTRUKTUR_KONTEN, $tabel);

        $sandi = array_column($tabel, 'sandi');
        $this->assertCount(15, array_unique($sandi), 'Kata sandi harus unik per akun.');

        foreach ($tabel as $email => $baris) {
            $user = User::where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check($baris['sandi'], $user->password), "Kata sandi tercetak untuk $email tidak lolos Hash::check.");
            $this->assertGreaterThanOrEqual(20, strlen($baris['sandi']));
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+$/', $baris['sandi']);
            $this->assertTrue($user->hasRole($baris['peran']), "Peran tercetak untuk $email tidak cocok dengan peran di database.");
            // dicetak tepat sekali di seluruh keluaran
            $this->assertSame(1, substr_count($keluaran, $baris['sandi']), "Kata sandi $email tercetak lebih dari sekali.");
        }

        $this->assertSame(1, substr_count($keluaran, 'ditampilkan sekali'), 'Peringatan "ditampilkan sekali" harus muncul sekali.');
        $this->assertStringContainsString('tidak disimpan di mana pun', $keluaran);
        $this->assertStringContainsString('simpan sendiri bila perlu', $keluaran);
    }

    public function test_peran_akun_demo_sesuai_users_json_dan_instruktur_konten_bernama_instructor(): void
    {
        $this->seedLewatKonsol();

        $this->assertSame(1, User::role('admin')->count());
        $this->assertSame(4, User::role('instructor')->count()); // 3 dari users.json + instructor@lms.com
        $this->assertSame(10, User::role('student')->count());
    }

    public function test_kata_sandi_dan_hash_tidak_bocor_ke_log_dan_tidak_ada_catatan_di_berkas(): void
    {
        $logSebelum = $this->isiSemuaLog();

        $keluaran = $this->seedLewatKonsol();
        $tabel = $this->bacaTabelKataSandi($keluaran);
        $logSesudah = $this->isiSemuaLog();

        $this->assertNotEmpty($tabel);
        foreach ($tabel as $email => $baris) {
            $this->assertStringNotContainsString($baris['sandi'], $logSesudah, "Kata sandi $email ada di storage/logs.");
        }
        foreach ($this->hashPerEmail() as $hash) {
            $this->assertStringNotContainsString($hash, $logSesudah, 'Hash kata sandi ada di storage/logs.');
        }
        $this->assertSame($logSebelum, $logSesudah, 'Seeding tidak boleh menulis apa pun ke storage/logs.');
    }

    public function test_kata_sandi_baru_dapat_dipakai_masuk_lewat_hash_dan_issued_sama_dengan_tabel(): void
    {
        $tabel = $this->bacaTabelKataSandi($this->seedLewatKonsol());

        $diterbitkan = SeedPasswords::issued();
        ksort($diterbitkan);
        $dariTabel = array_map(fn ($b) => $b['sandi'], $tabel);
        ksort($dariTabel);

        $this->assertSame($dariTabel, $diterbitkan);
    }

    public function test_seeder_dijalankan_sendiri_menayangkan_tabelnya_sekali(): void
    {
        $keluaran = $this->seedLewatKonsol(['--class' => UserSeeder::class]);
        $tabel = $this->bacaTabelKataSandi($keluaran);

        $this->assertCount(14, $tabel);
        $this->assertSame(1, substr_count($keluaran, 'ditampilkan sekali'));
        $this->assertArrayNotHasKey(self::EMAIL_INSTRUKTUR_KONTEN, $tabel);

        $keluaran2 = $this->seedLewatKonsol(['--class' => 'Database\\Seeders\\LMSContentSeeder']);
        $tabel2 = $this->bacaTabelKataSandi($keluaran2);

        $this->assertSame([self::EMAIL_INSTRUKTUR_KONTEN], array_keys($tabel2));
        $this->assertSame(1, substr_count($keluaran2, 'ditampilkan sekali'));
        $this->assertTrue(Hash::check($tabel2[self::EMAIL_INSTRUKTUR_KONTEN]['sandi'], User::where('email', self::EMAIL_INSTRUKTUR_KONTEN)->value('password')));
    }

    // (6) Idempoten ----------------------------------------------------------------------------------------------

    public function test_run_kedua_tidak_membuat_akun_tidak_mengubah_hash_dan_tidak_mencetak_kata_sandi(): void
    {
        $pertama = $this->seedLewatKonsol();
        $sandiPertama = array_column($this->bacaTabelKataSandi($pertama), 'sandi');
        $hash = $this->hashPerEmail();
        $this->assertCount(15, $sandiPertama);

        $kedua = $this->seedLewatKonsol();

        $this->assertSame(15, User::count());
        $this->assertSame($hash, $this->hashPerEmail(), 'Hash kata sandi akun yang sudah ada tidak boleh berubah.');
        $this->assertSame([], $this->bacaTabelKataSandi($kedua), 'Run kedua tidak boleh mencetak tabel kata sandi.');
        foreach ($sandiPertama as $sandi) {
            $this->assertStringNotContainsString($sandi, $kedua);
        }
        $this->assertStringNotContainsString('ditampilkan sekali', $kedua);
        $this->assertStringContainsString('tidak diubah', $kedua);
    }

    public function test_run_kedua_di_proses_baru_juga_tidak_mencetak_apa_pun(): void
    {
        $this->seedLewatKonsol();
        $hash = $this->hashPerEmail();

        SeedPasswords::reset(); // meniru proses PHP baru: tidak ada catatan di memori

        $kedua = $this->seedLewatKonsol();

        $this->assertSame([], $this->bacaTabelKataSandi($kedua));
        $this->assertSame([], SeedPasswords::issued(), 'Tidak ada akun baru, jadi tidak ada kata sandi yang diterbitkan.');
        $this->assertSame($hash, $this->hashPerEmail());
        $this->assertStringContainsString('tidak diubah', $kedua);
    }

    public function test_akun_yang_sudah_ada_tidak_diubah_kata_sandinya_dan_tidak_ikut_tercetak(): void
    {
        $hashLama = Hash::make(Str::random(32));
        $ada = User::factory()->create(['email' => 'student1@trilogika.id', 'name' => 'Sudah Ada', 'password' => $hashLama]);

        $tabel = $this->bacaTabelKataSandi($this->seedLewatKonsol(['--class' => UserSeeder::class]));

        $this->assertCount(13, $tabel);
        $this->assertArrayNotHasKey('student1@trilogika.id', $tabel);
        $this->assertSame($hashLama, $ada->fresh()->password, 'Hash akun yang sudah ada harus tetap.');
        $this->assertSame('Sudah Ada', $ada->fresh()->name);
        $this->assertTrue($ada->fresh()->hasRole('student'), 'Peran tetap ditetapkan untuk akun yang sudah ada.');
        $this->assertSame(14, User::count());
    }

    // (7) SEED_USER_PASSWORD -------------------------------------------------------------------------------------

    public function test_seed_user_password_dipakai_untuk_semua_akun_baru_dan_nilainya_tidak_tercetak(): void
    {
        $nilai = Str::random(24).'aZ9';
        config(['seeding.password' => $nilai]);

        $keluaran = $this->seedLewatKonsol();

        $this->assertSame(15, User::count());
        foreach (User::all() as $user) {
            $this->assertTrue(Hash::check($nilai, $user->password), 'Semua akun baru harus memakai nilai dari config.');
        }
        $this->assertStringNotContainsString($nilai, $keluaran, 'Nilai SEED_USER_PASSWORD tidak boleh tercetak.');
        $this->assertSame([], $this->bacaTabelKataSandi($keluaran));
        $this->assertStringContainsString('SEED_USER_PASSWORD', $keluaran);
        $this->assertStringContainsString('15', $keluaran);
        $this->assertStringNotContainsString($nilai, $this->isiSemuaLog());
    }

    public function test_seed_user_password_lebih_pendek_dari_12_karakter_ditolak_tanpa_membocorkan_nilai(): void
    {
        $pendek = Str::random(11);
        config(['seeding.password' => $pendek]);
        $sebelum = $this->hitungSemuaBaris();

        foreach ([[], ['--class' => UserSeeder::class]] as $opsi) {
            $e = $this->tangkapPenolakan(fn () => Artisan::call('db:seed', $opsi + ['--no-interaction' => true]));
            $this->assertNotNull($e, 'Seharusnya menolak nilai < 12 karakter.');
            $this->assertStringNotContainsString($pendek, $e->getMessage());
            $this->assertStringContainsString('SEED_USER_PASSWORD', $e->getMessage());
            $this->assertStringContainsString('12', $e->getMessage());
        }

        $this->assertSame($sebelum, $this->hitungSemuaBaris(), 'Konfigurasi tak valid harus ditolak sebelum ada yang ditulis.');
    }

    public function test_seed_user_password_tepat_12_karakter_diterima(): void
    {
        $nilai = Str::random(12);
        config(['seeding.password' => $nilai]);

        $this->seedLewatKonsol(['--class' => UserSeeder::class]);

        $this->assertTrue(Hash::check($nilai, User::where('email', 'superadmin@trilogika.id')->value('password')));
    }

    public function test_seed_user_password_kosong_dianggap_tidak_diisi_dan_kata_sandi_acak_dipakai(): void
    {
        config(['seeding.password' => '']);

        $tabel = $this->bacaTabelKataSandi($this->seedLewatKonsol(['--class' => UserSeeder::class]));

        $this->assertCount(14, $tabel);
        $this->assertCount(14, array_unique(array_column($tabel, 'sandi')));
    }

    // (8) Data berkunci rahasia ----------------------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function kunciRahasia(): array
    {
        return [
            'password' => ['password'], 'Password' => ['Password'], 'PASSWORD' => ['PASSWORD'], 'pass' => ['pass'],
            'passwd' => ['passwd'], 'password_hash' => ['password_hash'], 'user_secret' => ['user_secret'],
            'api_token' => ['api_token'], 'hash' => ['hash'], 'Hash' => ['Hash'], 'secret' => ['secret'],
            // Nama yang tidak berbau 'pass/secret/token/hash' tetapi tetap tempat menyimpan kata sandi: daftar putih menolaknya.
            'pwd' => ['pwd'], 'pw' => ['pw'], 'sandi' => ['sandi'], 'kata_sandi' => ['kata_sandi'], 'credential' => ['credential'],
            'cred' => ['cred'], 'login' => ['login'], 'api_key' => ['api_key'], 'lainnya' => ['lainnya'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('kunciRahasia')]
    public function test_baris_data_berkunci_rahasia_ditolak_sebelum_menulis_apa_pun(string $kunci): void
    {
        $nilaiAcak = Str::random(20);
        $path = $this->tulisDataUji([
            ['name' => 'Aman Satu', 'email' => 'aman1@trilogika.id', 'role' => 'student'],
            ['name' => 'Berkunci', 'email' => 'bermasalah@trilogika.id', 'role' => 'student', $kunci => $nilaiAcak],
        ]);

        try {
            $seeder = $this->seederDenganData($path);
            $sebelum = $this->hitungSemuaBaris();

            $e = $this->tangkapPenolakan(fn () => $seeder->run());
            $this->assertNotNull($e, "Baris berkunci '$kunci' TIDAK ditolak.");
            $this->assertStringNotContainsString($nilaiAcak, $e->getMessage(), 'Pesan tidak boleh memuat nilai rahasia.');
            $this->assertStringContainsString('users.json', $e->getMessage());

            $this->assertSame($sebelum, $this->hitungSemuaBaris(), 'Baris sehat sebelum baris bermasalah pun tidak boleh sempat ditulis.');
            $this->assertSame(0, User::count());
        } finally {
            @unlink($path);
        }
    }

    public function test_data_bersih_dari_dataPath_yang_ditimpa_diproses_tanpa_command_dan_tanpa_cetakan(): void
    {
        $path = $this->tulisDataUji([
            ['name' => 'Satu', 'email' => 'satu@trilogika.id', 'role' => 'student'],
            ['name' => 'Dua', 'email' => 'dua@trilogika.id', 'role' => 'instructor'],
        ]);

        try {
            ob_start();
            $this->seederDenganData($path)->run(); // $this->command == null: tidak boleh error
            $cetakan = ob_get_clean();
        } finally {
            @unlink($path);
        }

        $this->assertSame('', $cetakan, 'Tanpa command, tidak ada yang dicetak.');
        $this->assertSame(2, User::count());
        $issued = SeedPasswords::issued();
        $this->assertCount(2, $issued);
        $this->assertTrue(Hash::check($issued['satu@trilogika.id'], User::where('email', 'satu@trilogika.id')->value('password')));
        $this->assertTrue(User::where('email', 'dua@trilogika.id')->firstOrFail()->hasRole('instructor'));
    }

    public function test_pemanggilan_programatik_tanpa_command_tidak_error_dan_kata_sandi_hanya_di_memori(): void
    {
        $seeder = $this->app->make(DatabaseSeeder::class)->setContainer($this->app);

        ob_start();
        $seeder->run();
        $cetakan = ob_get_clean();

        $this->assertSame('', $cetakan);
        $this->assertSame(15, User::count());
        $issued = SeedPasswords::issued();
        $this->assertCount(15, $issued);
        foreach ($issued as $email => $sandi) {
            $this->assertTrue(Hash::check($sandi, User::where('email', $email)->value('password')));
        }
    }

    // (9) Kata sandi bawaan factory tidak lagi dipakai ----------------------------------------------------------

    public function test_instruktur_konten_tidak_memakai_kata_sandi_bawaan_factory(): void
    {
        $tabel = $this->bacaTabelKataSandi($this->seedLewatKonsol());
        $hash = User::where('email', self::EMAIL_INSTRUKTUR_KONTEN)->value('password');

        // 'password' adalah nilai bawaan UserFactory yang sudah publik; tidak boleh menjadi kata sandi akun mana pun.
        $this->assertFalse(Hash::check('password', $hash));
        $this->assertTrue(Hash::check($tabel[self::EMAIL_INSTRUKTUR_KONTEN]['sandi'], $hash));

        foreach (User::all() as $user) {
            $this->assertFalse(Hash::check('password', $user->password), "{$user->email} memakai kata sandi bawaan factory.");
        }
    }

    public function test_instruktur_konten_yang_sudah_ada_tidak_diubah(): void
    {
        $hashLama = Hash::make(Str::random(32));
        User::factory()->create(['email' => self::EMAIL_INSTRUKTUR_KONTEN, 'password' => $hashLama]);
        Role::firstOrCreate(['name' => 'instructor', 'guard_name' => 'web']);

        $tabel = $this->bacaTabelKataSandi($this->seedLewatKonsol(['--class' => 'Database\\Seeders\\LMSContentSeeder']));

        $this->assertSame([], $tabel);
        $this->assertSame($hashLama, User::where('email', self::EMAIL_INSTRUKTUR_KONTEN)->value('password'));
    }

    public function test_kunci_rahasia_bersarang_di_bawah_kunci_lain_juga_ditolak(): void
    {
        $nilaiAcak = Str::random(20);
        $path = $this->tulisDataUji([
            ['name' => 'Aman', 'email' => 'aman@trilogika.id', 'role' => 'student'],
            ['name' => 'Bersarang', 'email' => 'bersarang@trilogika.id', 'role' => 'student', 'meta' => ['password' => $nilaiAcak]],
        ]);

        try {
            $e = $this->tangkapPenolakan(fn () => $this->seederDenganData($path)->run());
        } finally {
            @unlink($path);
        }

        $this->assertNotNull($e, 'Kunci password di dalam objek bersarang harus ditolak.');
        $this->assertStringNotContainsString($nilaiAcak, $e->getMessage());
        $this->assertSame(0, User::count());
    }

    // (8b) Validasi bentuk data: ditolak sebelum menulis apa pun ---------------------------------------------------

    /** @return array<string, array{array}> */
    public static function barisTidakValid(): array
    {
        $baik = ['name' => 'Baik', 'email' => 'baik@trilogika.id', 'role' => 'student'];

        return [
            'tanpa email' => [[$baik, ['name' => 'Tanpa Email', 'role' => 'student']]],
            'tanpa name' => [[$baik, ['email' => 'tanpa.nama@trilogika.id', 'role' => 'student']]],
            'email kosong' => [[$baik, ['name' => 'Kosong', 'email' => '   ', 'role' => 'student']]],
            'email bukan teks' => [[$baik, ['name' => 'Array', 'email' => ['a@b.c'], 'role' => 'student']]],
            'name bukan teks' => [[$baik, ['name' => 123, 'email' => 'angka@trilogika.id', 'role' => 'student']]],
            'baris bukan objek' => [[$baik, 'teks biasa']],
            'baris berupa daftar' => [[$baik, ['Daftar', 'daftar@trilogika.id', 'student']]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('barisTidakValid')]
    public function test_baris_data_tidak_valid_ditolak_sebelum_menulis_apa_pun(array $baris): void
    {
        $path = $this->tulisDataUji($baris);
        $sebelum = $this->hitungSemuaBaris();

        try {
            $e = $this->tangkapPenolakan(fn () => $this->seederDenganData($path)->run());
        } finally {
            @unlink($path);
        }

        $this->assertNotNull($e, 'Baris tidak valid harus ditolak.');
        $this->assertStringContainsString('users.json', $e->getMessage());
        $this->assertSame(0, User::count(), 'Baris sehat sebelum baris bermasalah pun tidak boleh sempat ditulis.');
        $this->assertSame($sebelum, $this->hitungSemuaBaris());
        $this->assertSame([], SeedPasswords::issued(), 'Tidak ada kata sandi yang boleh diterbitkan.');
    }

    /** @return array<string, array{string}> */
    public static function isiBukanDaftar(): array
    {
        return [
            'JSON rusak' => ['bukan json {'],
            'teks' => ['"abc"'],
            'angka' => ['42'],
            'null' => ['null'],
            'satu objek akun (bukan daftar)' => ['{"name":"Satu","email":"satu@trilogika.id","role":"student"}'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('isiBukanDaftar')]
    public function test_users_json_yang_bukan_daftar_akun_ditolak_sebelum_menulis_apa_pun(string $isi): void
    {
        $path = tempnam(sys_get_temp_dir(), 'seed');
        file_put_contents($path, $isi);
        $sebelum = $this->hitungSemuaBaris();

        try {
            $e = $this->tangkapPenolakan(fn () => $this->seederDenganData($path)->run());
        } finally {
            @unlink($path);
        }

        $this->assertNotNull($e, 'Isi yang bukan daftar akun harus ditolak.');
        $this->assertStringContainsString('users.json', $e->getMessage());
        $this->assertSame($sebelum, $this->hitungSemuaBaris());
    }

    // (11) Mode senyap (-q) tidak boleh menghilangkan kata sandi acak --------------------------------------------

    public function test_mode_senyap_tanpa_seed_user_password_ditolak_sebelum_akun_dibuat(): void
    {
        $sebelum = $this->hitungSemuaBaris();

        foreach ([['--quiet' => true], ['--quiet' => true, '--class' => UserSeeder::class], ['--quiet' => true, '--class' => 'Database\\Seeders\\LMSContentSeeder']] as $opsi) {
            $e = $this->tangkapPenolakan(fn () => Artisan::call('db:seed', $opsi + ['--no-interaction' => true]));
            $this->assertNotNull($e, 'db:seed '.json_encode($opsi).' seharusnya ditolak: kata sandi acak akan hilang tanpa jejak.');
            $this->assertStringContainsString('Mode senyap', $e->getMessage());
            $this->assertStringContainsString('SEED_USER_PASSWORD', $e->getMessage());
            $this->assertStringContainsString('Tidak ada akun yang dibuat', $e->getMessage());
            // Mode senyap menyembunyikan galat; penolakannya tetap harus terbaca di keluaran.
            $this->assertStringContainsString('Mode senyap', Artisan::output(), 'Penolakan di mode senyap harus tetap menjelaskan dirinya.');
        }

        $this->assertSame(0, User::count(), 'Tidak boleh ada akun yang sempat dibuat dengan kata sandi yang tak akan terlihat.');
        $this->assertSame([], SeedPasswords::issued());
        $this->assertSame($sebelum['users'], $this->hitungSemuaBaris()['users']);
    }

    public function test_mode_senyap_dengan_seed_user_password_berjalan_dan_tidak_mencetak_apa_pun(): void
    {
        $nilai = Str::random(24).'qZ7';
        config(['seeding.password' => $nilai]);

        $kode = Artisan::call('db:seed', ['--quiet' => true, '--no-interaction' => true]);
        $keluaran = Artisan::output();

        $this->assertSame(0, $kode);
        $this->assertSame('', $keluaran, 'Mode senyap tidak mencetak apa pun.');
        $this->assertSame(15, User::count());
        foreach (User::all() as $user) {
            $this->assertTrue(Hash::check($nilai, $user->password));
        }
    }

    public function test_mode_senyap_tanpa_akun_baru_tetap_berjalan(): void
    {
        $this->seedLewatKonsol();
        $hash = $this->hashPerEmail();

        $kode = Artisan::call('db:seed', ['--quiet' => true, '--no-interaction' => true]);

        $this->assertSame(0, $kode, 'Run ulang senyap tanpa akun baru tidak kehilangan kata sandi apa pun, jadi tidak perlu ditolak.');
        $this->assertSame($hash, $this->hashPerEmail());
    }

    // (12) Kata sandi tetap ditayangkan walau seeding gagal di tengah jalan -------------------------------------------

    public function test_databaseseeder_gagal_di_seeder_anak_tetap_menayangkan_kata_sandi_akun_yang_sempat_dibuat(): void
    {
        Category::creating(function () {
            throw new \RuntimeException('gagal disengaja untuk tes');
        });

        $e = $this->tangkapPenolakan(fn () => Artisan::call('db:seed', ['--no-interaction' => true]));
        $keluaran = Artisan::output();

        $this->assertNotNull($e, 'Seeding harus gagal pada CategorySeeder.');
        $this->assertStringContainsString('gagal disengaja untuk tes', $e->getMessage());

        $tabel = $this->bacaTabelKataSandi($keluaran);
        $this->assertCount(14, $tabel, 'Ke-14 akun yang sempat dibuat UserSeeder harus tetap ditayangkan kata sandinya.');
        foreach ($tabel as $email => $baris) {
            $this->assertTrue(Hash::check($baris['sandi'], User::where('email', $email)->value('password')), "Kata sandi $email tidak lolos Hash::check.");
            $this->assertSame(1, substr_count($keluaran, $baris['sandi']), 'Tercetak tepat sekali (tidak dobel oleh seeder anak).');
        }
        $this->assertSame(1, substr_count($keluaran, 'ditampilkan sekali'));
    }

    public function test_seeder_anak_yang_gagal_tidak_membuat_kedalaman_tersangkut_untuk_seeder_berikutnya(): void
    {
        Category::creating(function () {
            throw new \RuntimeException('gagal disengaja untuk tes');
        });
        $this->tangkapPenolakan(fn () => Artisan::call('db:seed', ['--no-interaction' => true]));

        $this->assertSame(0, SeedPasswords::kedalaman(), 'keluarSeederInduk() harus dipanggil walau seeder anak gagal.');
    }

    public function test_userseeder_gagal_di_tengah_jalan_tetap_menayangkan_kata_sandi_akun_yang_sempat_dibuat(): void
    {
        // Baris ke-3 gagal saat peran dibuat; baris 1 dan 2 sudah lengkap dan harus tetap ditayangkan.
        Role::creating(function ($peran) {
            if ($peran->name === 'peran-gagal') {
                throw new \RuntimeException('gagal disengaja untuk tes');
            }
        });
        $path = $this->tulisDataUji([
            ['name' => 'Satu', 'email' => 'satu@trilogika.id', 'role' => 'student'],
            ['name' => 'Dua', 'email' => 'dua@trilogika.id', 'role' => 'instructor'],
            ['name' => 'Tiga', 'email' => 'tiga@trilogika.id', 'role' => 'peran-gagal'],
        ]);
        $this->app->bind(UserSeeder::class, fn () => $this->seederDenganData($path));

        try {
            $e = $this->tangkapPenolakan(fn () => Artisan::call('db:seed', ['--class' => UserSeeder::class, '--no-interaction' => true]));
            $keluaran = Artisan::output();
        } finally {
            @unlink($path);
        }

        $this->assertNotNull($e);
        $tabel = $this->bacaTabelKataSandi($keluaran);
        $this->assertArrayHasKey('satu@trilogika.id', $tabel);
        $this->assertArrayHasKey('dua@trilogika.id', $tabel);
        foreach (['satu@trilogika.id', 'dua@trilogika.id'] as $email) {
            $this->assertTrue(Hash::check($tabel[$email]['sandi'], User::where('email', $email)->value('password')));
        }
        $this->assertSame(1, substr_count($keluaran, 'ditampilkan sekali'));
    }

    public function test_lmscontentseeder_gagal_setelah_instruktur_dibuat_tetap_menayangkan_kata_sandinya(): void
    {
        Role::firstOrCreate(['name' => 'instructor', 'guard_name' => 'web']);
        Category::creating(function () {
            throw new \RuntimeException('gagal disengaja untuk tes');
        });

        $e = $this->tangkapPenolakan(fn () => Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\LMSContentSeeder', '--no-interaction' => true]));
        $keluaran = Artisan::output();

        $this->assertNotNull($e, 'LMSContentSeeder harus gagal saat membuat kategori.');
        $tabel = $this->bacaTabelKataSandi($keluaran);
        $this->assertSame([self::EMAIL_INSTRUKTUR_KONTEN], array_keys($tabel));
        $this->assertTrue(Hash::check($tabel[self::EMAIL_INSTRUKTUR_KONTEN]['sandi'], User::where('email', self::EMAIL_INSTRUKTUR_KONTEN)->value('password')));
    }

    // Pembantu ---------------------------------------------------------------------------------------------------

    private function tulisDataUji(array $baris): string
    {
        $path = tempnam(sys_get_temp_dir(), 'seed');
        file_put_contents($path, json_encode($baris));

        return $path;
    }

    /** UserSeeder yang membaca data dari berkas lain (dataPath() sengaja dibuat bisa ditimpa). */
    private function seederDenganData(string $path): UserSeeder
    {
        return new class($path) extends UserSeeder
        {
            public function __construct(private string $berkas) {}

            protected function dataPath(): string
            {
                return $this->berkas;
            }
        };
    }
}
