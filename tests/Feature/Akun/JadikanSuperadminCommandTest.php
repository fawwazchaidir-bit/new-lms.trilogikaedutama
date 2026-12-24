<?php

namespace Tests\Feature\Akun;

use App\Models\User;
use App\Services\PengelolaAkun;
use App\Support\Kewenangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * L-13b (instruksi 3.2 dan butir 5.5): `php artisan pengguna:jadikan-superadmin {email}`, satu-satunya jalan menetapkan superadmin
 * pertama (tanpa UI). Konfirmasi interaktif, --force untuk non-interaktif, log `user.superadmin_granted` dengan pelaku `console`.
 */
class JadikanSuperadminCommandTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    private const KONFIRMASI = 'Jadikan akun di atas superadmin?';

    private User $calon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->calon = User::factory()->create(['email' => 'calon.superadmin@example.test']);
        $this->calon->assignRole('admin');
    }

    /** @return list<array{0: string, 1: array}> */
    private function tangkapLog(callable $aksi): array
    {
        $log = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$log) {
            $log[] = [$e->message, $e->context];
        });
        $aksi();

        return $log;
    }

    public function test_konfirmasi_ya_menjadikan_superadmin_dengan_admin_ikut_terpasang_dan_mencatat_log_konsol(): void
    {
        $log = $this->tangkapLog(function () {
            $this->artisan('pengguna:jadikan-superadmin', ['email' => $this->calon->email])
                ->expectsConfirmation(self::KONFIRMASI, 'yes')
                ->expectsOutputToContain('kini superadmin')
                ->assertExitCode(0);
        });

        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->calon));
        $this->assertTrue(Kewenangan::superadmin($this->segarkan($this->calon)));

        $catatan = collect($log)->first(fn ($l) => $l[0] === 'user.superadmin_granted');
        $this->assertNotNull($catatan, 'log user.superadmin_granted');
        $this->assertSame(['pelaku' => 'console', 'target' => $this->calon->id, 'peran_lama' => 'admin', 'peran_baru' => 'admin,superadmin'], $catatan[1]);
        $this->assertStringNotContainsString($this->calon->email, json_encode($log), 'email tidak ditulis ke log');
    }

    public function test_konfirmasi_tidak_dan_tanpa_terminal_interaktif_tidak_mengubah_apa_pun(): void
    {
        $sebelum = $this->hitungBaris();

        $this->artisan('pengguna:jadikan-superadmin', ['email' => $this->calon->email])
            ->expectsConfirmation(self::KONFIRMASI, 'no')
            ->expectsOutputToContain('Dibatalkan')
            ->assertExitCode(1);

        // Tanpa terminal interaktif dan tanpa --force (cron, --no-interaction): konfirmasi bawaan "tidak".
        $this->assertSame(1, Artisan::call('pengguna:jadikan-superadmin', ['email' => $this->calon->email, '--no-interaction' => true]));

        $this->assertSame(['admin'], $this->peranTersimpan($this->calon));
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public function test_force_melewati_konfirmasi(): void
    {
        $this->artisan('pengguna:jadikan-superadmin', ['email' => $this->calon->email, '--force' => true, '--no-interaction' => true])->assertExitCode(0);

        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->calon));
    }

    public function test_email_tidak_ada_atau_kosong_ditolak_dan_tidak_membuat_akun(): void
    {
        $sebelum = $this->hitungBaris();

        foreach (['tidak.ada@example.test', '', '   '] as $email) {
            $this->artisan('pengguna:jadikan-superadmin', ['email' => $email, '--force' => true])
                ->expectsOutputToContain('Tidak ada akun dengan email itu')
                ->assertExitCode(1);
        }

        $this->assertSame($sebelum, $this->hitungBaris(), 'perintah tidak membuat akun');
    }

    public function test_akun_nonaktif_ditolak_dengan_petunjuk_mengaktifkan_dulu(): void
    {
        $this->nonaktifkanLangsung($this->calon);

        $this->artisan('pengguna:jadikan-superadmin', ['email' => $this->calon->email, '--force' => true])
            ->expectsOutputToContain('dinonaktifkan')
            ->assertExitCode(1);

        $this->assertSame(['admin'], $this->peranTersimpan($this->calon));
    }

    public function test_email_dicocokkan_tanpa_peduli_huruf_besar_dan_spasi(): void
    {
        $this->artisan('pengguna:jadikan-superadmin', ['email' => '  Calon.Superadmin@EXAMPLE.test ', '--force' => true])->assertExitCode(0);

        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->calon));
    }

    public function test_peserta_instruktur_dan_akun_tanpa_peran_ditolak_secara_bawaan_walau_dengan_force(): void
    {
        // Salah ketik email yang kebetulan milik peserta tidak boleh memberi superadmin (usulan N14, bawaan konservatif).
        $peserta = $this->makeUser('student');
        $instruktur = $this->makeUser('instructor');
        $tanpaPeran = User::factory()->create();
        $sebelum = $this->hitungBaris();

        foreach ([$peserta, $instruktur, $tanpaPeran] as $akun) {
            $peranSebelum = $this->peranTersimpan($akun);

            $this->assertSame(1, Artisan::call('pengguna:jadikan-superadmin', ['email' => $akun->email, '--force' => true, '--no-interaction' => true]));
            $keluaran = Artisan::output();
            $this->assertStringContainsString('bukan admin', $keluaran);
            $this->assertStringContainsString('--izinkan-bukan-admin', $keluaran, 'pesan menunjuk jalan keluarnya');

            $this->assertSame($peranSebelum, $this->peranTersimpan($akun), 'peran tidak berubah');
            $this->assertFalse(Kewenangan::superadmin($this->segarkan($akun)));
        }

        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public function test_penolakan_akun_bukan_admin_terjadi_sebelum_konfirmasi_dan_tanpa_log(): void
    {
        $peserta = $this->makeUser('student');

        $log = $this->tangkapLog(function () use ($peserta) {
            // Tidak ada pertanyaan konfirmasi: ditolak lebih dulu (expectsConfirmation yang tak terpakai akan gagal).
            $this->artisan('pengguna:jadikan-superadmin', ['email' => $peserta->email])->assertExitCode(1);
        });

        $this->assertSame(['student'], $this->peranTersimpan($peserta));
        $this->assertCount(0, collect($log)->where(0, 'user.superadmin_granted'));
    }

    public function test_opsi_izinkan_bukan_admin_menambah_admin_dan_superadmin_dengan_peringatan_dan_tanpa_melepas_peran_lain(): void
    {
        $peserta = $this->makeUser('student');
        $instruktur = $this->makeUser('instructor');

        $this->artisan('pengguna:jadikan-superadmin', ['email' => $peserta->email, '--force' => true, '--izinkan-bukan-admin' => true])
            ->expectsOutputToContain('bukan admin')
            ->assertExitCode(0);
        $this->assertSame(['admin', 'student', 'superadmin'], $this->peranTersimpan($peserta), 'peran lama tidak dilepas; admin dan superadmin ditambahkan');

        // Tanpa --force opsi ini tetap meminta konfirmasi.
        $this->artisan('pengguna:jadikan-superadmin', ['email' => $instruktur->email, '--izinkan-bukan-admin' => true])
            ->expectsConfirmation(self::KONFIRMASI, 'no')
            ->assertExitCode(1);
        $this->assertSame(['instructor'], $this->peranTersimpan($instruktur));

        $this->artisan('pengguna:jadikan-superadmin', ['email' => $instruktur->email, '--izinkan-bukan-admin' => true])
            ->expectsConfirmation(self::KONFIRMASI, 'yes')
            ->assertExitCode(0);
        $this->assertSame(['admin', 'instructor', 'superadmin'], $this->peranTersimpan($instruktur));

        $this->assertTrue(Kewenangan::superadmin($this->segarkan($peserta)));
    }

    public function test_opsi_izinkan_bukan_admin_tidak_melonggarkan_penolakan_akun_nonaktif_dan_email_tak_ada(): void
    {
        $nonaktif = $this->nonaktifkanLangsung($this->makeUser('student'));

        $this->artisan('pengguna:jadikan-superadmin', ['email' => $nonaktif->email, '--force' => true, '--izinkan-bukan-admin' => true])
            ->expectsOutputToContain('dinonaktifkan')
            ->assertExitCode(1);
        $this->artisan('pengguna:jadikan-superadmin', ['email' => 'tidak.ada@example.test', '--force' => true, '--izinkan-bukan-admin' => true])
            ->expectsOutputToContain('Tidak ada akun dengan email itu')
            ->assertExitCode(1);

        $this->assertSame(['student'], $this->peranTersimpan($nonaktif));
    }

    public function test_nilai_kembali_false_dari_layanan_tidak_dicetak_sebagai_selesai(): void
    {
        // Balapan dua proses: proses yang kalah mendapat false (akun sudah dijadikan superadmin proses lain). Pesannya jujur.
        $this->mock(PengelolaAkun::class, function (MockInterface $m) {
            $m->shouldReceive('jadikanSuperadmin')->once()->andReturn(false);
        });

        $this->artisan('pengguna:jadikan-superadmin', ['email' => $this->calon->email, '--force' => true])
            ->doesntExpectOutputToContain('Selesai')
            ->expectsOutputToContain('Tidak ada yang diubah')
            ->assertExitCode(0);
    }

    public function test_idempoten_kedua_kali_tanpa_perubahan_dan_tanpa_log_kedua(): void
    {
        $log = $this->tangkapLog(function () {
            $this->artisan('pengguna:jadikan-superadmin', ['email' => $this->calon->email, '--force' => true])->assertExitCode(0);
            $this->artisan('pengguna:jadikan-superadmin', ['email' => $this->calon->email, '--force' => true])
                ->expectsOutputToContain('sudah superadmin')
                ->assertExitCode(0);
        });

        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->calon));
        $this->assertCount(1, collect($log)->where(0, 'user.superadmin_granted'));
    }

    public function test_memperbaiki_superadmin_tanpa_peran_admin(): void
    {
        // Data menyimpang: superadmin tanpa admin (bukan superadmin menurut Kewenangan). Perintah memulihkan invarian.
        $menyimpang = User::factory()->create();
        Role::findOrCreate('superadmin', 'web');
        $menyimpang->assignRole('superadmin');
        $this->assertFalse(Kewenangan::superadmin($this->segarkan($menyimpang)));

        $log = $this->tangkapLog(fn () => $this->artisan('pengguna:jadikan-superadmin', ['email' => $menyimpang->email, '--force' => true])->assertExitCode(0));

        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($menyimpang));
        $this->assertTrue(Kewenangan::superadmin($this->segarkan($menyimpang)));
        $this->assertCount(1, collect($log)->where(0, 'user.role_changed'), 'perbaikan dicatat sebagai perubahan peran');
    }

    public function test_peran_superadmin_dibuat_bila_belum_ada_instalasi_baru_atau_migrasi_bersyarat(): void
    {
        Role::where('name', 'superadmin')->delete();
        $this->assertFalse($this->peranSuperadminAda());

        $this->artisan('pengguna:jadikan-superadmin', ['email' => $this->calon->email, '--force' => true])->assertExitCode(0);

        $this->assertTrue($this->peranSuperadminAda());
        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->calon));
    }

    public function test_perintah_terdaftar_dengan_tanda_tangan_yang_disepakati(): void
    {
        $perintah = Artisan::all()['pengguna:jadikan-superadmin'] ?? null;

        $this->assertNotNull($perintah);
        $this->assertTrue($perintah->getDefinition()->hasArgument('email'));
        $this->assertTrue($perintah->getDefinition()->hasOption('force'));
        $this->assertTrue($perintah->getDefinition()->hasOption('izinkan-bukan-admin'));
    }
}
