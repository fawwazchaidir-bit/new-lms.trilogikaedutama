<?php

namespace Tests\Feature\Seeding;

use Database\Seeders\Support\SeedPasswords;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Kelas SeedPasswords: penerbit kata sandi seeding yang hanya menyimpan catatan di memori proses.
 */
class SeedPasswordsTest extends TestCase
{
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

    public function test_issue_tanpa_konfigurasi_menghasilkan_20_karakter_huruf_angka_unik_per_akun(): void
    {
        $semua = [];
        for ($i = 0; $i < 60; $i++) {
            $sandi = SeedPasswords::issue("akun$i@contoh.test");
            $this->assertSame(20, strlen($sandi));
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{20}$/', $sandi);
            $this->assertMatchesRegularExpression('/[a-z]/', $sandi);
            $this->assertMatchesRegularExpression('/[A-Z]/', $sandi);
            $this->assertMatchesRegularExpression('/[0-9]/', $sandi);
            $semua[] = $sandi;
        }

        $this->assertCount(60, array_unique($semua), 'Setiap akun harus mendapat kata sandi berbeda.');
    }

    public function test_issued_mencatat_email_ke_sandi_dan_reset_menghapusnya(): void
    {
        $a = SeedPasswords::issue('a@contoh.test');
        $b = SeedPasswords::issue('b@contoh.test');

        $this->assertSame(['a@contoh.test' => $a, 'b@contoh.test' => $b], SeedPasswords::issued());

        SeedPasswords::reset();

        $this->assertSame([], SeedPasswords::issued());
    }

    public function test_dengan_konfigurasi_semua_akun_memakai_nilai_yang_sama(): void
    {
        $nilai = 'Uji'.bin2hex(random_bytes(8)); // 19 karakter, dibuat acak saat tes jalan
        config(['seeding.password' => $nilai]);

        $this->assertSame($nilai, SeedPasswords::issue('a@contoh.test'));
        $this->assertSame($nilai, SeedPasswords::issue('b@contoh.test'));
        $this->assertSame(['a@contoh.test' => $nilai, 'b@contoh.test' => $nilai], SeedPasswords::issued());
    }

    public function test_konfigurasi_pendek_menolak_dengan_pesan_tanpa_nilai(): void
    {
        foreach ([8, 10, 11] as $panjang) {
            $pendek = Str::random($panjang);
            config(['seeding.password' => $pendek]);

            $e = $this->tangkapPenolakan(fn () => SeedPasswords::issue('a@contoh.test'));
            $this->assertNotNull($e, "Nilai $panjang karakter seharusnya ditolak.");
            $this->assertStringNotContainsString($pendek, $e->getMessage());
            $this->assertStringContainsString('SEED_USER_PASSWORD', $e->getMessage());
            $this->assertStringContainsString('12', $e->getMessage());

            $this->assertSame([], SeedPasswords::issued(), 'Penolakan tidak boleh meninggalkan catatan.');
        }
    }

    public function test_pastikan_konfigurasi_valid_menolak_nilai_pendek_tetapi_menerima_kosong_dan_panjang(): void
    {
        SeedPasswords::pastikanKonfigurasiValid(); // null: acak

        config(['seeding.password' => '']);
        SeedPasswords::pastikanKonfigurasiValid();

        config(['seeding.password' => bin2hex(random_bytes(6))]); // 12 karakter
        SeedPasswords::pastikanKonfigurasiValid();

        config(['seeding.password' => bin2hex(random_bytes(5))]); // 10 karakter
        $this->expectException(RuntimeException::class);
        SeedPasswords::pastikanKonfigurasiValid();
    }

    public function test_kelas_ini_tidak_menulis_ke_berkas_log_atau_cache(): void
    {
        $sebelum = $this->isiSemuaLog();
        $sandi = SeedPasswords::issue('a@contoh.test');

        $this->assertSame($sebelum, $this->isiSemuaLog());
        $this->assertStringNotContainsString($sandi, $this->isiSemuaLog());
        $this->assertNull(cache()->get('a@contoh.test'));
    }

    public function test_sumber_tidak_menyimpan_ke_berkas_log_cache_atau_database(): void
    {
        $kode = $this->kodeTanpaKomentar(database_path('seeders/Support/SeedPasswords.php'));

        foreach (['file_put_contents', 'fwrite', 'fopen', 'Log::', 'logger(', 'cache(', 'Cache::', 'DB::', 'Storage::', 'File::put', 'session('] as $terlarang) {
            $this->assertStringNotContainsString($terlarang, $kode, "SeedPasswords tidak boleh memakai $terlarang");
        }
    }
}
