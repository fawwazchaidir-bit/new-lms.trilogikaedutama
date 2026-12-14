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
}
