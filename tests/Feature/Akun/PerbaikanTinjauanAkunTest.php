<?php

namespace Tests\Feature\Akun;

use App\Livewire\Admin\UserManager;
use App\Models\User;
use App\Services\MagicLinkService;
use App\Services\PengelolaAkun;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * L-13b (tinjauan dan audit mutasi): tes penguat untuk jaminan yang sebelumnya tidak dikunci tes mana pun, tiap tes terbukti gagal
 * pada mutan yang menghapus jaminannya:
 *  - otorisasi ULANG di layanan walau komponen sudah menjaga (RT-1);
 *  - semua peristiwa akun dicatat pada tingkat `info` (G03: tingkat di atas debug tidak boleh menelan jejak audit);
 *  - mutex baris peran `superadmin` dikunci SEBELUM baris pengguna pada setiap operasi status/peran (S15);
 *  - akun superadmin tanpa peran admin (data menyimpang) tidak layak tautan masuk (L03);
 *  - render/$refresh komponen Users ditolak untuk pemegang komponen yang kewenangannya baru hilang (U05).
 */
class PerbaikanTinjauanAkunTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
    }

    // ------------------------------------------------------------------ RT-1: otorisasi ulang di layanan

    public function test_layanan_perbarui_tanpa_peran_menolak_pelaku_tak_berwenang_tanpa_efek_samping(): void
    {
        $layanan = app(PengelolaAkun::class);
        $sebelum = $this->hitungBaris();

        // [pelaku, target]: admin atas admin/superadmin, superadmin atas superadmin lain (N14), peserta/instruktur, dan pelaku nonaktif.
        foreach ([
            [$this->admin, $this->adminLain],
            [$this->admin, $this->superadminLain],
            [$this->superadmin, $this->superadminLain],
            [$this->peserta, $this->tanpaPeran],
            [$this->lain, $this->peserta],
            [$this->adminNonaktif, $this->peserta],
            [$this->superadminNonaktif, $this->peserta],
        ] as [$pelaku, $target]) {
            try {
                $layanan->perbarui($pelaku, $target, ['name' => 'Disusupi', 'email' => 'disusupi@example.test'], null);
                $this->fail("pelaku #{$pelaku->id} seharusnya ditolak atas target #{$target->id}");
            } catch (AuthorizationException) {
                // diharapkan
            }

            $segar = User::query()->findOrFail($target->id);
            $this->assertNotSame('Disusupi', $segar->name);
            $this->assertNotSame('disusupi@example.test', $segar->email);
        }

        $this->assertSame($sebelum, $this->hitungBaris());

        // Pembanding: pelaku berwenang tetap berhasil lewat jalur yang sama (peran tidak diberikan = peran tidak disentuh).
        $hasil = $layanan->perbarui($this->superadmin, $this->adminLain, ['name' => 'Nama Sah'], null);
        $this->assertSame('Nama Sah', User::query()->findOrFail($this->adminLain->id)->name);
        $this->assertFalse($hasil['peran_berubah']);
        $this->assertSame(['admin'], $this->peranTersimpan($this->adminLain));
    }

    // ------------------------------------------------------------------ G03: tingkat log

    public function test_semua_peristiwa_akun_dicatat_pada_tingkat_info_agar_tidak_hilang_di_produksi(): void
    {
        $tingkat = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$tingkat) {
            if (str_starts_with($e->message, 'user.') || str_starts_with($e->message, 'admin.user_')) {
                $tingkat[$e->message] = $e->level;
            }
        });

        $layanan = app(PengelolaAkun::class);
        $baru = $layanan->buat($this->superadmin, ['name' => 'Baru', 'email' => 'baru@example.test', 'password' => 'password-kuat-1'], 'student');
        $layanan->tetapkanPeran($this->admin, $baru, 'instructor');
        $layanan->perbarui($this->admin, $baru, ['email' => 'baru2@example.test'], null);
        $layanan->nonaktifkan($this->admin, $baru);
        $layanan->aktifkan($this->admin, $baru);
        $layanan->jadikanSuperadmin($this->superadmin, $this->adminLain);
        $layanan->cabutSuperadmin($this->superadmin, $this->adminLain);
        $layanan->jadikanSuperadmin(null, $this->adminLain);

        $this->assertEqualsCanonicalizing(
            ['user.created', 'user.role_changed', 'admin.user_email_changed', 'user.deactivated', 'user.reactivated', 'user.superadmin_granted', 'user.superadmin_revoked'],
            array_keys($tingkat),
            'setiap peristiwa akun tercatat',
        );

        foreach ($tingkat as $pesan => $level) {
            $this->assertSame('info', $level, "{$pesan} harus berlevel info (di bawah info jejak audit hilang di produksi)");
        }
    }

    // ------------------------------------------------------------------ S15: mutex superadmin

    /** @return array<string, array{0: string}> */
    public static function operasiBermutex(): array
    {
        return array_combine(
            ['nonaktifkan', 'aktifkan', 'tetapkanPeran', 'jadikanSuperadmin', 'cabutSuperadmin', 'perbarui dengan peran'],
            array_map(fn ($k) => [$k], ['nonaktifkan', 'aktifkan', 'tetapkanPeran', 'jadikanSuperadmin', 'cabutSuperadmin', 'perbarui dengan peran']),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('operasiBermutex')]
    public function test_operasi_status_dan_peran_mengunci_baris_peran_superadmin_sebelum_baris_pengguna(string $operasi): void
    {
        $layanan = app(PengelolaAkun::class);
        $sql = [];
        DB::listen(function ($kueri) use (&$sql) {
            $sql[] = $kueri->sql;
        });

        match ($operasi) {
            'nonaktifkan' => $layanan->nonaktifkan($this->superadmin, $this->peserta),
            'aktifkan' => $layanan->aktifkan($this->superadmin, $this->adminNonaktif),
            'tetapkanPeran' => $layanan->tetapkanPeran($this->admin, $this->tanpaPeran, 'instructor'),
            'jadikanSuperadmin' => $layanan->jadikanSuperadmin($this->superadmin, $this->adminLain),
            'cabutSuperadmin' => $layanan->cabutSuperadmin($this->superadmin, $this->superadminLain),
            'perbarui dengan peran' => $layanan->perbarui($this->admin, $this->peserta, ['name' => 'Nama Baru'], 'instructor'),
        };

        $kunciPeran = array_keys(array_filter($sql, fn ($s) => preg_match('/from [`"]?roles[`"]? where [`"]?name[`"]? = \? and [`"]?guard_name[`"]? = \? .*for update/i', $s) === 1));
        $kunciPengguna = array_keys(array_filter($sql, fn ($s) => preg_match('/from [`"]?users[`"]? where [`"]?id[`"]? in .*for update/i', $s) === 1));

        $this->assertNotEmpty($kunciPeran, 'select ... for update atas baris peran superadmin (mutex tunggal)');
        $this->assertNotEmpty($kunciPengguna, 'select ... for update atas baris pelaku dan target');
        $this->assertLessThan($kunciPengguna[0], $kunciPeran[0], 'mutex peran dikunci SEBELUM baris pengguna (urutan kunci tetap, tanpa deadlock)');
    }

    // ------------------------------------------------------------------ L03: tautan masuk dan data menyimpang

    public function test_akun_superadmin_tanpa_peran_admin_tidak_layak_tautan_masuk(): void
    {
        // Data menyimpang: peran `superadmin` tanpa `admin`. Bukan peserta, jadi bukan sasaran tautan masuk (yang khusus peserta).
        Role::findOrCreate('superadmin', 'web');
        $menyimpang = User::factory()->create();
        $menyimpang->assignRole('superadmin');

        $this->assertFalse(MagicLinkService::eligible($this->segarkan($menyimpang)));
        $this->assertTrue(MagicLinkService::eligible($this->segarkan($this->peserta)), 'pembanding: peserta aktif layak');
    }

    // ------------------------------------------------------------------ U05: render dan refresh per permintaan

    public function test_pemegang_komponen_users_yang_kewenangannya_dicabut_ditolak_di_render_dan_refresh(): void
    {
        $admin = $this->makeUser('admin');
        $komponen = Livewire::actingAs($admin)->test(UserManager::class);
        $komponen->call('$refresh')->assertOk();

        $this->gantiPeran($admin, 'instructor');

        $komponen->call('$refresh')->assertForbidden();
    }

    public function test_pemegang_komponen_users_yang_dinonaktifkan_ditolak_di_render_dan_refresh(): void
    {
        $komponen = Livewire::actingAs($this->superadmin)->test(UserManager::class);
        $komponen->call('$refresh')->assertOk();

        // Instans yang sama dengan pengguna yang sedang bertindak: atributnya ikut berubah, seperti sesi yang baru dinonaktifkan.
        $this->nonaktifkanLangsung($this->superadmin);

        $komponen->call('$refresh')->assertForbidden();
    }
}
