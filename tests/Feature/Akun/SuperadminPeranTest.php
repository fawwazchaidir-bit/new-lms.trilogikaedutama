<?php

namespace Tests\Feature\Akun;

use App\Livewire\Admin\UserManager;
use App\Models\User;
use App\Services\GuestAccountService;
use App\Support\Kewenangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * L-13b (instruksi 3.2 dan butir 5.5): superadmin selalu juga memegang peran admin; mencabut superadmin tidak mencabut admin; tidak ada
 * superadmin otomatis bagi siapa pun; semua perubahan peran tercatat; dan superadmin lolos SEMUA pemeriksaan admin yang sudah ada.
 */
class SuperadminPeranTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
    }

    private function panel(User $pelaku): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs($pelaku)->test(UserManager::class);
    }

    /** @return list<array{0: string, 1: array}> semua baris log yang ditulis selama $aksi */
    private function tangkapLog(callable $aksi): array
    {
        $log = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$log) {
            $log[] = [$e->message, $e->context];
        });

        $aksi();

        return $log;
    }

    // ------------------------------------------------------------------ memasang dan mencabut

    public function test_jadikan_superadmin_memasang_dua_peran_dan_mencatat_pelaku_target_lama_baru(): void
    {
        $log = $this->tangkapLog(fn () => $this->panel($this->superadmin)->call('jadikanSuperadmin', $this->adminLain->id)->assertOk());

        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->adminLain));
        $this->assertTrue(Kewenangan::superadmin($this->segarkan($this->adminLain)));

        $catatan = collect($log)->first(fn ($l) => $l[0] === 'user.superadmin_granted');
        $this->assertSame(
            ['pelaku' => $this->superadmin->id, 'target' => $this->adminLain->id, 'peran_lama' => 'admin', 'peran_baru' => 'admin,superadmin'],
            $catatan[1],
        );
    }

    public function test_cabut_superadmin_hanya_melepas_superadmin_dan_admin_tetap(): void
    {
        $log = $this->tangkapLog(fn () => $this->panel($this->superadmin)->call('cabutSuperadmin', $this->superadminLain->id)->assertOk());

        $this->assertSame(['admin'], $this->peranTersimpan($this->superadminLain));

        $akun = $this->segarkan($this->superadminLain);
        $this->assertTrue(Kewenangan::admin($akun), 'mencabut superadmin: admin tetap');
        $this->assertFalse(Kewenangan::superadmin($akun));
        $this->assertTrue(Gate::forUser($akun)->allows('pengguna.kelola'), 'tetap boleh mengelola peserta dan instruktur');
        $this->assertFalse(Gate::forUser($akun)->allows('admin.kelola'));

        $catatan = collect($log)->first(fn ($l) => $l[0] === 'user.superadmin_revoked');
        $this->assertSame(
            ['pelaku' => $this->superadmin->id, 'target' => $this->superadminLain->id, 'peran_lama' => 'admin,superadmin', 'peran_baru' => 'admin'],
            $catatan[1],
        );
    }

    public function test_jadikan_superadmin_berulang_idempoten_dan_cabut_berulang_ditolak_403(): void
    {
        // Sesudah dijadikan superadmin, ia bertingkat superadmin: "jadikan" lagi bukan kemampuan yang ada (403, tanpa efek).
        $this->panel($this->superadmin)->call('jadikanSuperadmin', $this->adminLain->id);
        $this->panel($this->superadmin)->call('jadikanSuperadmin', $this->adminLain->id)->assertForbidden();
        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->adminLain));

        $this->panel($this->superadmin)->call('cabutSuperadmin', $this->adminLain->id);
        $this->panel($this->superadmin)->call('cabutSuperadmin', $this->adminLain->id)->assertForbidden();
        $this->assertSame(['admin'], $this->peranTersimpan($this->adminLain));
    }

    public function test_peserta_dan_instruktur_tidak_bisa_langsung_dijadikan_superadmin_dua_langkah(): void
    {
        $sebelum = $this->hitungBaris();

        foreach ([$this->peserta, $this->tanpaPeran, $this->pemilik] as $target) {
            $this->panel($this->superadmin)->call('jadikanSuperadmin', $target->id)->assertForbidden();
        }

        $this->assertSame($sebelum, $this->hitungBaris());
        $this->assertFalse($this->segarkan($this->peserta)->roles->contains('name', 'superadmin'));

        // Langkah kedua sah: jadikan admin dulu, lalu superadmin.
        $this->panel($this->superadmin)->call('edit', $this->peserta->id)->set('role', 'admin')->call('store')->assertHasNoErrors();
        $this->panel($this->superadmin)->call('jadikanSuperadmin', $this->peserta->id)->assertOk();
        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->peserta));
    }

    public function test_akun_nonaktif_tidak_bisa_dijadikan_superadmin_dengan_pesan_jelas(): void
    {
        $this->nonaktifkanLangsung($this->adminLain);
        $sebelum = $this->hitungBaris();

        $this->panel($this->superadmin)->call('jadikanSuperadmin', $this->adminLain->id)->assertOk()
            ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'error' && str_contains($p['message'], 'Akun nonaktif tidak dapat dijadikan superadmin'));

        $this->assertSame($sebelum, $this->hitungBaris());
        $this->assertSame(['admin'], $this->peranTersimpan($this->adminLain));
    }

    public function test_perubahan_peran_biasa_tercatat_dengan_pelaku_target_lama_dan_baru(): void
    {
        $log = $this->tangkapLog(function () {
            $this->panel($this->admin)->call('edit', $this->peserta->id)->set('role', 'instructor')->call('store');
            $this->panel($this->superadmin)->call('edit', $this->adminLain->id)->set('role', 'student')->call('store');
        });

        $perubahan = collect($log)->where(0, 'user.role_changed')->pluck(1)->values()->all();

        $this->assertContains(['pelaku' => $this->admin->id, 'target' => $this->peserta->id, 'peran_lama' => 'student', 'peran_baru' => 'instructor'], $perubahan);
        $this->assertContains(['pelaku' => $this->superadmin->id, 'target' => $this->adminLain->id, 'peran_lama' => 'admin', 'peran_baru' => 'student'], $perubahan);
    }

    public function test_superadmin_menurunkan_admin_dan_admin_tidak_lagi_admin(): void
    {
        $this->panel($this->superadmin)->call('edit', $this->adminLain->id)->set('role', 'instructor')->call('store')->assertHasNoErrors();

        $akun = $this->segarkan($this->adminLain);
        $this->assertFalse(Kewenangan::admin($akun));
        $this->assertTrue(Kewenangan::instruktur($akun));
        $this->assertSame(['instructor'], $this->peranTersimpan($akun));
    }

    // ------------------------------------------------------------------ tidak ada superadmin otomatis

    public function test_tidak_ada_superadmin_otomatis_dari_factory_registrasi_atau_akun_tamu(): void
    {
        $this->assertFalse($this->segarkan(User::factory()->create())->roles->contains('name', 'superadmin'));

        $this->post('/register', ['name' => 'Pendaftar', 'email' => 'pendaftar@example.test', 'password' => 'Sandi-Uji-12345', 'password_confirmation' => 'Sandi-Uji-12345']);
        $pendaftar = User::where('email', 'pendaftar@example.test')->first();
        $this->assertNotNull($pendaftar, 'registrasi berjalan');
        $this->assertFalse(Kewenangan::admin($this->segarkan($pendaftar)));
        $this->assertSame([], $this->peranTersimpan($pendaftar));

        [$tamu] = app(GuestAccountService::class)->findOrCreateStudent('Tamu', 'tamu@example.test');
        $this->assertSame(['student'], $this->peranTersimpan($tamu));
    }

    public function test_data_akun_demo_tidak_memuat_peran_superadmin(): void
    {
        foreach (glob(database_path('seeders/data/*.json')) as $berkas) {
            $this->assertStringNotContainsString('superadmin"', strtolower((string) file_get_contents($berkas)), basename($berkas).' tidak memberi peran superadmin kepada siapa pun');
        }
    }

    // ------------------------------------------------------------------ superadmin lolos semua pemeriksaan admin

    public function test_superadmin_lolos_rute_role_admin_policy_transaksi_login_api_dan_peran_admin_di_basis_data(): void
    {
        $this->bertindakSebagai($this->superadmin);

        foreach (['admin.dashboard', 'admin.users.index', 'admin.transactions.index', 'admin.enrollments.index', 'admin.promo-codes.index', 'admin.categories.index', 'admin.fms-outbox.index'] as $rute) {
            $this->get(route($rute))->assertOk();
        }

        // Policy transaksi (pemilik atau admin) dan pemeriksaan peran admin di database (notifikasi admin memakai User::role('admin')).
        $kursus = $this->makeCourse($this->pemilik);
        $transaksi = $this->tambahTransaksi($kursus, $this->peserta, 'pending');
        $this->assertTrue(Gate::forUser($this->superadmin)->allows('view', $transaksi));
        $this->assertTrue(User::role('admin')->get()->contains('id', $this->superadmin->id));
        $this->assertTrue($this->superadmin->hasRole('admin'));

        // Login API admin berlaku bagi superadmin.
        $this->bertindakSebagai(null);
        config(['services.api_auth.allow_get' => true]);
        $this->postJson('/api/v1/auth', ['email' => $this->superadmin->email, 'password' => 'password'])->assertOk()->assertJson(['status' => 'success']);
    }

    public function test_superadmin_yang_dicabut_tetap_lolos_semua_pemeriksaan_admin_karena_admin_tetap(): void
    {
        $this->panel($this->superadmin)->call('cabutSuperadmin', $this->superadminLain->id);
        $this->bertindakSebagai($this->segarkan($this->superadminLain));

        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.transactions.index'))->assertOk();
        $this->assertFalse(Gate::allows('admin.kelola'));
    }
}
