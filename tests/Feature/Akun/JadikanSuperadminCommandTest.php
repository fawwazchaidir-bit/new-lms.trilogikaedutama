<?php

namespace Tests\Feature\Akun;

use App\Models\User;
use App\Support\Kewenangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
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

    public function test_peserta_diizinkan_tetapi_diperingatkan_dan_peran_lain_tidak_dilepas(): void
    {
        $peserta = $this->makeUser('student');
        $instruktur = $this->makeUser('instructor');

        $this->artisan('pengguna:jadikan-superadmin', ['email' => $peserta->email, '--force' => true])
            ->expectsOutputToContain('bukan admin')
            ->assertExitCode(0);
        $this->assertSame(['admin', 'student', 'superadmin'], $this->peranTersimpan($peserta), 'peran lama tidak dilepas; admin dan superadmin ditambahkan');

        $this->artisan('pengguna:jadikan-superadmin', ['email' => $instruktur->email, '--force' => true])->assertExitCode(0);
        $this->assertSame(['admin', 'instructor', 'superadmin'], $this->peranTersimpan($instruktur));

        $this->assertTrue(Kewenangan::superadmin($this->segarkan($peserta)));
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
    }
}
