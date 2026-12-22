<?php

namespace Tests\Feature\Seeding;

use Tests\TestCase;

/**
 * Kata sandi tidak boleh tinggal di repo: berkas data seeder hanya berisi data non-rahasia, kode seeder tidak
 * memuat literal kata sandi, dan konfigurasi dibaca lewat config() (bukan env() di seeder).
 */
class DataSeederTanpaKataSandiTest extends TestCase
{
    use MembantuTesSeed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bersihkanCatatanKataSandi();
    }

    protected function tearDown(): void
    {
        $this->lupakanCatatanKataSandi();
        parent::tearDown();
    }

    private function bacaJson(string $relatif): array
    {
        return json_decode((string) file_get_contents(database_path($relatif)), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Kumpulkan semua kunci (rekursif) dari struktur JSON. */
    private function semuaKunci(mixed $data): array
    {
        $kunci = [];
        if (is_array($data)) {
            foreach ($data as $k => $v) {
                if (is_string($k)) {
                    $kunci[] = $k;
                }
                $kunci = array_merge($kunci, $this->semuaKunci($v));
            }
        }

        return $kunci;
    }

    public function test_users_json_hanya_berisi_name_email_dan_role(): void
    {
        $baris = $this->bacaJson('seeders/data/users.json');

        $this->assertCount(14, $baris);

        foreach ($baris as $i => $satu) {
            $kunci = array_keys($satu);
            sort($kunci);
            // Hanya NAMA kunci yang dibandingkan, jadi bila gagal pesan tidak pernah memuat nilai rahasia.
            $this->assertSame(['email', 'name', 'role'], $kunci, "Baris ke-$i memuat kunci selain name/email/role");
        }
    }

    public function test_users_json_email_unik_domain_trilogika_dan_komposisi_peran(): void
    {
        $baris = $this->bacaJson('seeders/data/users.json');
        $email = array_map(fn ($b) => strtolower($b['email']), $baris);

        $this->assertCount(14, array_unique($email), 'Email di users.json harus unik (tak peka huruf besar).');
        foreach ($email as $e) {
            $this->assertStringEndsWith('@trilogika.id', $e);
        }

        $peran = array_count_values(array_column($baris, 'role'));
        ksort($peran);
        $this->assertSame(['admin' => 1, 'instructor' => 3, 'student' => 10], $peran);
    }

    public function test_tidak_ada_berkas_data_seeder_dengan_kunci_rahasia(): void
    {
        $dilarang = '/^(password|passwd|pwd|kata_?sandi|secret|api_?key|token|hash|remember_token)$/i';

        $berkas = glob(database_path('seeders/data/*.json')) ?: [];
        $this->assertNotEmpty($berkas);

        foreach ($berkas as $path) {
            $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            foreach ($this->semuaKunci($data) as $kunci) {
                $this->assertDoesNotMatchRegularExpression(
                    $dilarang,
                    $kunci,
                    basename($path).' memuat kunci rahasia (nilainya sengaja tidak ditampilkan)'
                );
            }
        }
    }

    public function test_tidak_ada_literal_kata_sandi_di_kode_seeder(): void
    {
        $pola = [
            'Hash::make dengan literal' => '/Hash::make\(\s*[\'"]/',
            'bcrypt dengan literal' => '/\bbcrypt\(\s*[\'"]/',
            'kunci password berisi literal' => '/[\'"]password[\'"]\s*=>\s*[\'"]/i',
            'password_hash dengan literal' => '/password_hash\(\s*[\'"]/',
        ];

        $berkas = $this->semuaBerkasSeeder();
        $this->assertNotEmpty($berkas);

        foreach ($berkas as $kelas => $path) {
            $kode = $this->kodeTanpaKomentar($path);
            foreach ($pola as $nama => $regex) {
                $this->assertSame(0, preg_match($regex, $kode), "$kelas: ditemukan $nama");
            }
        }
    }

    public function test_pemeriksa_literal_benar_benar_mendeteksi_pelanggaran(): void
    {
        // Menjaga tes di atas tidak "lulus karena regex salah": contoh pelanggaran harus tertangkap.
        $pelanggaran = [
            "Hash::make('contoh-literal')",
            'bcrypt("contoh-literal")',
            "'password' => 'contoh-literal'",
            '"password" => "contoh-literal"',
        ];
        $pola = [
            '/Hash::make\(\s*[\'"]/', '/\bbcrypt\(\s*[\'"]/', '/[\'"]password[\'"]\s*=>\s*[\'"]/i',
        ];

        foreach ($pelanggaran as $contoh) {
            $kena = 0;
            foreach ($pola as $regex) {
                $kena += preg_match($regex, $contoh);
            }
            $this->assertGreaterThan(0, $kena, "Contoh pelanggaran tidak terdeteksi: $contoh");
        }
    }

    public function test_seeder_membaca_pengaturan_lewat_config_bukan_env(): void
    {
        foreach ($this->semuaBerkasSeeder() as $kelas => $path) {
            $token = token_get_all($this->kodeTanpaKomentar($path));
            foreach ($token as $i => $t) {
                if (is_array($t) && $t[0] === T_STRING && strtolower($t[1]) === 'env') {
                    // abaikan nama method/properti bernama env (mis. ->env); yang dilarang adalah pemanggilan fungsi env().
                    $berikut = $token[$i + 1] ?? null;
                    $sebelum = $token[$i - 1] ?? null;
                    $dipanggil = $berikut === '(' || (is_array($berikut) && trim($berikut[1]) === '' && ($token[$i + 2] ?? null) === '(');
                    $anggota = is_array($sebelum) && in_array($sebelum[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true);
                    $this->assertFalse($dipanggil && ! $anggota, "$kelas memanggil env() langsung; pakai config('seeding.password').");
                }
            }
        }

        $this->assertStringContainsString("config('seeding.password')", $this->kodeTanpaKomentar(database_path('seeders/Support/SeedPasswords.php')));
    }

    public function test_config_seeding_hanya_punya_kunci_password_yang_bersumber_dari_env(): void
    {
        $this->assertSame(['password'], array_keys(config('seeding')));

        $kode = $this->kodeTanpaKomentar(config_path('seeding.php'));
        $this->assertStringContainsString("env('SEED_USER_PASSWORD')", $kode);
        $this->assertDoesNotMatchRegularExpression('/[\'"]password[\'"]\s*=>\s*[\'"]/', $kode, 'config/seeding.php tidak boleh memuat nilai bawaan.');
    }

    public function test_config_seeding_tidak_punya_nilai_bawaan_di_sumbernya(): void
    {
        $kode = $this->kodeTanpaKomentar(config_path('seeding.php'));

        // env() tepat satu argumen: env('SEED_USER_PASSWORD', 'nilai') adalah nilai bawaan yang ikut ke repo.
        $this->assertSame(1, preg_match_all('/\benv\s*\(/', $kode), 'Hanya satu pemanggilan env() yang diizinkan.');
        $this->assertSame(1, preg_match('/\benv\s*\(\s*\'SEED_USER_PASSWORD\'\s*\)/', $kode), "Harus persis env('SEED_USER_PASSWORD') tanpa argumen kedua.");

        // Tanpa operator yang menyuntikkan nilai bawaan (?: atau ??) dan tanpa fungsi pembungkus lain.
        foreach (token_get_all($kode) as $token) {
            $this->assertNotSame('?', $token, "config/seeding.php tidak boleh memakai operator ternary/?: (nilai bawaan).");
            if (is_array($token)) {
                $this->assertNotSame(T_COALESCE, $token[0], 'config/seeding.php tidak boleh memakai ?? (nilai bawaan).');
            }
        }

        $this->assertDoesNotMatchRegularExpression('/[\'"]password[\'"]\s*=>\s*+(?!env\()/', $kode, "Nilai 'password' harus langsung env(...).");
    }

    public function test_config_seeding_bernilai_null_bila_env_tidak_diisi(): void
    {
        // Evaluasi berkas config yang SEBENARNYA (bukan config() yang ditimpa setUp tes lain): tanpa SEED_USER_PASSWORD
        // nilainya harus null. Menangkap nilai bawaan literal yang disisipkan dengan cara apa pun.
        $hasil = $this->denganEnv('SEED_USER_PASSWORD', null, fn () => require config_path('seeding.php'));

        $this->assertSame(['password' => null], $hasil);
    }

    public function test_config_seeding_mengikuti_env_bila_diisi(): void
    {
        // Pasangan tes di atas: membuktikan mekanisme pembersihan env bekerja (bukan lulus karena sebab lain).
        $nilai = bin2hex(random_bytes(10));

        $hasil = $this->denganEnv('SEED_USER_PASSWORD', $nilai, fn () => require config_path('seeding.php'));

        $this->assertSame($nilai, $hasil['password']);
    }

    public function test_env_example_dan_phpunit_xml_tidak_memuat_nilai_seed_user_password(): void
    {
        $contoh = (string) file_get_contents(base_path('.env.example'));
        preg_match_all('/^[ \t]*#?[ \t]*SEED_USER_PASSWORD[ \t]*=(.*)$/m', $contoh, $cocok);
        foreach ($cocok[1] as $nilai) {
            $this->assertSame('', trim($nilai, " \t\"'"), '.env.example tidak boleh memuat nilai SEED_USER_PASSWORD (nilainya sengaja tidak ditampilkan).');
        }

        foreach (['phpunit.xml', 'phpunit.xml.dist'] as $nama) {
            if (is_file(base_path($nama))) {
                $this->assertStringNotContainsString('SEED_USER_PASSWORD', (string) file_get_contents(base_path($nama)), "$nama tidak boleh menyetel SEED_USER_PASSWORD.");
            }
        }
    }

    public function test_tidak_ada_literal_kata_sandi_di_config_seeding(): void
    {
        $pola = [
            'Hash::make dengan literal' => '/Hash::make\(\s*[\'"]/',
            'bcrypt dengan literal' => '/\bbcrypt\(\s*[\'"]/',
            'kunci password berisi literal' => '/[\'"]password[\'"]\s*=>\s*[\'"]/i',
        ];

        $kode = $this->kodeTanpaKomentar(config_path('seeding.php'));
        foreach ($pola as $nama => $regex) {
            $this->assertSame(0, preg_match($regex, $kode), "config/seeding.php: ditemukan $nama");
        }
    }

    /**
     * Jalankan $aksi dengan variabel lingkungan $nama dihapus ($nilai null) atau diisi $nilai di SEMUA tempat Laravel
     * membacanya ($_ENV, $_SERVER, getenv), lalu pulihkan.
     */
    private function denganEnv(string $nama, ?string $nilai, callable $aksi): mixed
    {
        $semula = [
            'env' => [array_key_exists($nama, $_ENV), $_ENV[$nama] ?? null],
            'server' => [array_key_exists($nama, $_SERVER), $_SERVER[$nama] ?? null],
            'getenv' => getenv($nama),
        ];

        unset($_ENV[$nama], $_SERVER[$nama]);
        putenv($nama);
        if ($nilai !== null) {
            $_ENV[$nama] = $_SERVER[$nama] = $nilai;
            putenv("$nama=$nilai");
        }

        try {
            return $aksi();
        } finally {
            unset($_ENV[$nama], $_SERVER[$nama]);
            putenv($nama);
            if ($semula['env'][0]) {
                $_ENV[$nama] = $semula['env'][1];
            }
            if ($semula['server'][0]) {
                $_SERVER[$nama] = $semula['server'][1];
            }
            if ($semula['getenv'] !== false) {
                putenv("$nama={$semula['getenv']}");
            }
        }
    }
}
