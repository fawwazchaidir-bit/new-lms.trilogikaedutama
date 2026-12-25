<?php

namespace Tests\Feature\Akun;

use App\Livewire\Admin\UserManager;
use App\Models\User;
use App\Services\PengelolaAkun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-13b (aturan keras 3, "eskalasi hak adalah ancaman utama"): admin tidak boleh menjadikan dirinya atau orang lain admin atau
 * superadmin lewat payload, mass assignment, atau urutan aksi. Semua dicoba lewat Livewire seperti klien jahat.
 */
class EskalasiHakTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
    }

    private function sebagaiAdmin(): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::actingAs($this->admin)->test(UserManager::class);
    }

    // ------------------------------------------------------------------ payload peran palsu

    #[DataProvider('peranTerlarangBagiAdmin')]
    public function test_admin_membuat_akun_dengan_peran_palsu_ditolak_validasi_tanpa_efek(string $peranPalsu): void
    {
        $sebelum = $this->hitungBaris();

        $this->sebagaiAdmin()->call('create')
            ->set('name', 'Penyusup')->set('email', 'penyusup@example.test')
            ->set('password', 'Sandi-Uji-12345')->set('password_confirmation', 'Sandi-Uji-12345')
            ->set('role', $peranPalsu)->call('store')
            ->assertHasErrors(['role']);

        $this->assertNull(User::where('email', 'penyusup@example.test')->first());
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    #[DataProvider('peranTerlarangBagiAdmin')]
    public function test_admin_mengubah_peran_peserta_menjadi_peran_palsu_ditolak_validasi_dan_peran_tidak_berubah(string $peranPalsu): void
    {
        $sebelum = $this->hitungBaris();

        $this->sebagaiAdmin()->call('edit', $this->peserta->id)->set('role', $peranPalsu)->call('store')->assertHasErrors(['role']);

        $this->assertSame(['student'], $this->peranTersimpan($this->peserta));
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public static function peranTerlarangBagiAdmin(): array
    {
        return ['admin' => ['admin'], 'superadmin' => ['superadmin'], 'owner' => ['owner'], 'kosong' => [''], 'huruf besar' => ['ADMIN'], 'dengan spasi' => ['admin ']];
    }

    public function test_admin_menurunkan_atau_menaikkan_diri_sendiri_lewat_modal_ditolak_403(): void
    {
        // Diri sendiri bukan target yang boleh dibuka admin (akun admin hanya milik superadmin; N13). Komponen baru tiap panggilan:
        // komponen yang baru saja menjawab 403 tidak bisa dipakai lagi.
        $this->sebagaiAdmin()->call('edit', $this->admin->id)->assertForbidden();
        $this->sebagaiAdmin()->call('nonaktifkan', $this->admin->id)->assertForbidden();
        $this->sebagaiAdmin()->call('jadikanSuperadmin', $this->admin->id)->assertForbidden();

        $this->assertSame(['admin'], $this->peranTersimpan($this->admin));
        $this->assertNull($this->segarkan($this->admin)->deactivated_at);
    }

    public function test_admin_memberi_peran_tidak_valid_lewat_payload_mentah_tetap_tidak_menetapkan_apa_pun(): void
    {
        // Larik dan objek sebagai peran: bukan string, jadi validasi in: menolaknya.
        $c = $this->sebagaiAdmin()->call('edit', $this->peserta->id);

        $c->set('role', ['admin'])->call('store')->assertHasErrors(['role']);
        $this->assertSame(['student'], $this->peranTersimpan($this->peserta));
    }

    // ------------------------------------------------------------------ properti terkunci dan urutan aksi

    public function test_user_id_terkunci_dan_tidak_bisa_dialihkan_klien_ke_akun_admin(): void
    {
        $c = $this->sebagaiAdmin()->call('edit', $this->peserta->id);

        $this->assertFalse($this->tamper($c, 'userId', $this->adminLain->id), 'userId #[Locked]: klien tidak bisa menulisnya');
        $this->assertSame($this->peserta->id, $c->get('userId'));

        $c->set('name', 'Nama Sah')->call('store');
        $this->assertSame('Nama Sah', $this->peserta->fresh()->name);
        $this->assertNotSame('Nama Sah', $this->adminLain->fresh()->name);
    }

    public function test_target_dipromosikan_antara_membuka_modal_dan_menyimpan_ditolak_403_tanpa_perubahan(): void
    {
        $c = $this->sebagaiAdmin()->call('edit', $this->peserta->id)->set('name', 'Dibajak')->set('password', 'Sandi-Baru-12345')->set('password_confirmation', 'Sandi-Baru-12345');
        $kataSandiLama = $this->peserta->fresh()->password;

        // Antara edit dan store, superadmin menjadikannya admin: keputusan admin sudah kedaluwarsa.
        app(PengelolaAkun::class)->tetapkanPeran($this->superadmin, $this->peserta, 'admin');
        $this->bertindakSebagai($this->admin);

        $c->call('store')->assertForbidden();

        $akun = $this->peserta->fresh();
        $this->assertNotSame('Dibajak', $akun->name);
        $this->assertSame($kataSandiLama, $akun->password, 'kata sandi admin baru tidak boleh diganti admin biasa');
        $this->assertSame(['admin'], $this->peranTersimpan($this->peserta));
    }

    public function test_urutan_ubah_peran_lalu_simpan_lalu_ubah_lagi_tidak_membuka_jalan_ke_admin(): void
    {
        $c = $this->sebagaiAdmin()->call('edit', $this->peserta->id)->set('role', 'instructor')->call('store')->assertHasNoErrors();
        $this->assertSame(['instructor'], $this->peranTersimpan($this->peserta));

        // Langkah kedua pada akun yang sama: tetap tidak bisa ke admin, dengan modal lama maupun modal baru.
        $c->call('edit', $this->peserta->id)->set('role', 'admin')->call('store')->assertHasErrors(['role']);
        $this->assertSame(['instructor'], $this->peranTersimpan($this->peserta));
    }

    public function test_admin_mengganti_kata_sandi_admin_lain_ditolak_dan_kata_sandi_peserta_diizinkan(): void
    {
        $lama = $this->adminLain->fresh()->password;

        // Modal akun admin tidak bisa dibuka admin biasa; pemegang modal yang dibuka superadmin pun ditolak saat menyimpan.
        $this->sebagaiAdmin()->call('edit', $this->adminLain->id)->assertForbidden();

        $c = Livewire::actingAs($this->superadmin)->test(UserManager::class)->call('edit', $this->adminLain->id)
            ->set('password', 'Sandi-Rebut-12345')->set('password_confirmation', 'Sandi-Rebut-12345');
        $this->bertindakSebagai($this->admin);
        $c->call('store')->assertForbidden();
        $this->assertSame($lama, $this->adminLain->fresh()->password);

        // Kata sandi PESERTA boleh diganti admin.
        $this->sebagaiAdmin()->call('edit', $this->peserta->id)->set('password', 'Sandi-Baru-12345')->set('password_confirmation', 'Sandi-Baru-12345')->call('store')->assertHasNoErrors();
        $this->assertTrue(Hash::check('Sandi-Baru-12345', $this->peserta->fresh()->password));
    }

    // ------------------------------------------------------------------ U7 dan pembuatan oleh superadmin

    public function test_admin_boleh_mengubah_peserta_menjadi_instruktur_dan_sebaliknya_u7(): void
    {
        $c = $this->sebagaiAdmin()->call('edit', $this->peserta->id)->set('role', 'instructor')->call('store')->assertHasNoErrors();
        $this->assertSame(['instructor'], $this->peranTersimpan($this->peserta));

        $c->call('edit', $this->peserta->id)->set('role', 'student')->call('store')->assertHasNoErrors();
        $this->assertSame(['student'], $this->peranTersimpan($this->peserta));

        // Instruktur pemilik kursus diturunkan: kursus tetap ada (data tidak berantai), hanya hak kelolanya yang hilang.
        $c->call('edit', $this->pemilik->id)->set('role', 'student')->call('store')->assertHasNoErrors()
            ->assertDispatched('toast', fn (string $e, array $p) => str_contains($p['message'], 'pindahkan instrukturnya'));
        $this->assertTrue(\App\Models\Course::whereKey($this->kursus->id)->exists());
    }

    public function test_superadmin_boleh_membuat_admin_dan_mengubah_peserta_menjadi_admin(): void
    {
        $c = Livewire::actingAs($this->superadmin)->test(UserManager::class)->call('create')
            ->set('name', 'Admin Baru')->set('email', 'admin-baru@example.test')
            ->set('password', 'Sandi-Uji-12345')->set('password_confirmation', 'Sandi-Uji-12345')
            ->set('role', 'admin')->call('store')->assertHasNoErrors();

        $baru = User::where('email', 'admin-baru@example.test')->firstOrFail();
        $this->assertSame(['admin'], $this->peranTersimpan($baru), 'admin baru memegang admin saja, BUKAN superadmin');
        $this->assertTrue(Hash::check('Sandi-Uji-12345', $baru->password));

        $c->call('edit', $this->peserta->id)->set('role', 'admin')->call('store')->assertHasNoErrors();
        $this->assertSame(['admin'], $this->peranTersimpan($this->peserta));

        // Peran superadmin tidak pernah bisa dipilih lewat formulir, juga oleh superadmin.
        $c->call('edit', $this->tanpaPeran->id)->set('role', 'superadmin')->call('store')->assertHasErrors(['role']);
        $this->assertSame([], $this->peranTersimpan($this->tanpaPeran));
    }

    public function test_pilihan_peran_di_formulir_dihitung_dari_kewenangan_pelaku(): void
    {
        $this->assertSame(['student', 'instructor'], $this->sebagaiAdmin()->call('create')->viewData('peranBolehDipilih'));

        $this->assertSame(
            ['student', 'instructor', 'admin'],
            Livewire::actingAs($this->superadmin)->test(UserManager::class)->call('create')->viewData('peranBolehDipilih'),
        );
    }

    // ------------------------------------------------------------------ mass assignment

    public function test_kolom_nonaktif_dan_peran_bukan_fillable_dan_diabaikan_pada_pengisian_massal(): void
    {
        $this->assertSame([], array_intersect(['deactivated_at', 'deactivated_by', 'role', 'roles', 'is_admin'], (new User)->getFillable()));

        $user = User::create(['name' => 'Massal', 'email' => 'massal@example.test', 'password' => 'x', 'deactivated_at' => now(), 'deactivated_by' => $this->admin->id, 'role' => 'admin']);
        $segar = $user->fresh();

        $this->assertNull($segar->deactivated_at);
        $this->assertNull($segar->deactivated_by);
        $this->assertSame([], $this->peranTersimpan($segar));
    }

    public function test_pembaruan_profil_sendiri_tidak_bisa_menyelipkan_peran_atau_kolom_nonaktif(): void
    {
        $this->bertindakSebagai($this->peserta)->patch('/profile', [
            'name' => 'Peserta Nakal', 'email' => $this->peserta->email,
            'role' => 'admin', 'roles' => ['admin', 'superadmin'], 'deactivated_at' => null, 'deactivated_by' => $this->admin->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Peserta Nakal', $this->peserta->fresh()->name);
        $this->assertSame(['student'], $this->peranTersimpan($this->peserta));
        $this->assertNull($this->peserta->fresh()->deactivated_by);
    }

    // ------------------------------------------------------------------ id dari klien

    #[DataProvider('idTidakSah')]
    public function test_id_dari_klien_yang_tidak_sah_dianggap_tidak_ada_dan_tidak_menyentuh_apa_pun(mixed $id): void
    {
        $sebelum = $this->hitungBaris();
        $c = $this->sebagaiAdmin();

        foreach (['edit', 'nonaktifkan', 'aktifkan', 'jadikanSuperadmin', 'cabutSuperadmin', 'delete'] as $metode) {
            $c->call($metode, $id)->assertOk();
        }

        $this->assertSame($sebelum, $this->hitungBaris());
        $this->assertSame([], array_filter([
            User::whereNotNull('deactivated_at')->whereNotIn('id', [$this->adminNonaktif->id, $this->superadminNonaktif->id])->first(),
        ]));
    }

    public static function idTidakSah(): array
    {
        return [
            'teks sampah' => ['5abc'], 'larik' => [[1, 2]], 'nol' => [0], 'negatif' => [-1], 'kosong' => [''], 'null' => [null],
            'sangat besar' => [99999999], 'pecahan' => [1.5], 'sqli' => ["1 OR 1=1"], 'boolean' => [true],
        ];
    }

    public function test_id_berupa_teks_angka_milik_diri_sendiri_tidak_menghapus_atau_menonaktifkan_siapa_pun(): void
    {
        // Bug lama: penjaga `$id === auth()->id()` membandingkan teks dengan int sehingga admin bisa menghapus dirinya lewat id teks.
        $sebelum = $this->hitungBaris();

        $this->sebagaiAdmin()->call('delete', (string) $this->admin->id)->assertOk();
        $this->sebagaiAdmin()->call('nonaktifkan', (string) $this->admin->id)->assertForbidden();

        $this->assertNotNull(User::find($this->admin->id));
        $this->assertSame($sebelum, $this->hitungBaris());
    }
}
