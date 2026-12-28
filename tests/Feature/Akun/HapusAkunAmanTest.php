<?php

namespace Tests\Feature\Akun;

use App\Exceptions\AturanAkunDilanggar;
use App\Livewire\Admin\UserManager;
use App\Models\InstructorProfile;
use App\Models\User;
use App\Support\HapusAkunAman;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** L-18b bagian B (keputusan U1 sampai U4): hapus permanen dari panel admin hanya untuk akun kosong. */
class HapusAkunAmanTest extends TestCase
{
    use BangunAkun;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->siapkanAkun();
    }

    protected function tearDown(): void
    {
        // Livewire tidak mengembalikan tampilan paginasi bawaan bila komponennya berhenti di 403; jangan bocor ke tes berikutnya.
        Paginator::defaultView('pagination::tailwind');
        Paginator::defaultSimpleView('pagination::simple-tailwind');
        parent::tearDown();
    }

    private function buka(User $pelaku, User $target): Testable
    {
        return Livewire::actingAs($pelaku)->test(UserManager::class)->call('konfirmasiHapus', $target->id);
    }

    private function ada(User $user): bool
    {
        return User::whereKey($user->id)->exists();
    }

    // ------------------------------------------------------------------ berhasil

    public function test_admin_menghapus_peserta_kosong_beserta_data_teknisnya_dan_log_tanpa_data_pribadi(): void
    {
        $id = $this->peserta->id;
        $email = $this->peserta->email;
        $lainnya = User::whereKeyNot($id)->count();

        DB::table('sessions')->insert(['id' => 'sesi-uji', 'user_id' => $id, 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => $email, 'token' => 'x', 'created_at' => now()]);
        DB::table('login_links')->insert(array_intersect_key(
            ['user_id' => $id, 'token_hash' => str_repeat('a', 64), 'token' => str_repeat('a', 64), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()],
            array_flip(Schema::getColumnListing('login_links')),
        ));
        $this->peserta->createToken('uji');
        DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => 'X', 'notifiable_type' => User::class, 'notifiable_id' => $id, 'data' => '{}']);
        Log::spy();

        $this->buka($this->admin, $this->peserta)
            ->assertSet('hapusId', $id)
            ->assertSee('Tindakan ini tidak bisa dibatalkan.')
            ->set('konfirmasiEmail', ' '.strtoupper($email).' ')
            ->call('hapusPermanen')
            ->assertHasNoErrors()
            ->assertSet('hapusId', null)
            ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'success');

        $this->assertFalse($this->ada($this->peserta));
        $this->assertSame($lainnya, User::count(), 'akun lain tidak tersentuh');
        foreach (['sessions' => 'user_id', 'login_links' => 'user_id', 'personal_access_tokens' => 'tokenable_id', 'notifications' => 'notifiable_id', 'model_has_roles' => 'model_id'] as $tabel => $kolom) {
            $this->assertSame(0, DB::table($tabel)->where($kolom, $id)->count(), $tabel);
        }
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $email)->count());

        Log::shouldHaveReceived('info')->once()->with('user.deleted', ['pelaku' => $this->admin->id, 'target' => $id, 'peran' => 'student']);
    }

    public function test_instruktur_kosong_terhapus_beserta_profil_dan_berkas_fotonya(): void
    {
        Storage::disk('public')->put('program/instructors/foto.jpg', 'x');
        InstructorProfile::create(['user_id' => $this->lain->id, 'photo_path' => 'storage/program/instructors/foto.jpg']);

        $this->buka($this->admin, $this->lain)->set('konfirmasiEmail', $this->lain->email)->call('hapusPermanen')->assertHasNoErrors();

        $this->assertFalse($this->ada($this->lain));
        $this->assertSame(0, InstructorProfile::where('user_id', $this->lain->id)->count());
        Storage::disk('public')->assertMissing('program/instructors/foto.jpg');
    }

    public function test_akun_nonaktif_yang_kosong_dapat_dihapus(): void
    {
        $this->nonaktifkanLangsung($this->tanpaPeran);

        $this->buka($this->admin, $this->tanpaPeran)->set('konfirmasiEmail', $this->tanpaPeran->email)->call('hapusPermanen')->assertHasNoErrors();

        $this->assertFalse($this->ada($this->tanpaPeran));
    }

    // ------------------------------------------------------------------ riwayat

    /**
     * Satu baris di SETIAP kolom penghalang (FK dan tanpa FK) menahan penghapusan. Baris disisipkan langsung dengan pemeriksaan FK
     * dimatikan: yang diuji pemeriksaan riwayat, bukan isi barisnya.
     */
    public function test_satu_baris_di_setiap_kolom_penghalang_menahan_penghapusan_dan_data_utuh(): void
    {
        $kasus = [...HapusAkunAman::PENGHALANG, ...HapusAkunAman::PENGHALANG_TANPA_FK, ['alumni_codes', 'redeemed_by']];

        foreach ($kasus as [$tabel, $kolom]) {
            $target = $this->makeUser('student');
            $nilai = $kolom === 'redeemed_by' ? 'admin:'.$target->id : $target->id;
            $this->sisipkan($tabel, $kolom, $nilai);
            $sebelum = $this->hitungBaris();

            $this->buka($this->admin, $target)->assertSet('hapusId', null)
                ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'error' && $p['message'] === HapusAkunAman::PESAN_RIWAYAT);

            try {
                HapusAkunAman::hapus($this->admin, $target, $target->email);
                $this->fail("{$tabel}.{$kolom} harus menahan penghapusan");
            } catch (AturanAkunDilanggar $e) {
                $this->assertSame(HapusAkunAman::PESAN_RIWAYAT, $e->getMessage());
            }

            $this->assertTrue($this->ada($target), "{$tabel}.{$kolom}");
            $this->assertSame($sebelum, $this->hitungBaris(), "{$tabel}.{$kolom}: data utuh");
        }
    }

    /** Sisipkan satu baris dengan nilai minimal untuk kolom wajib. */
    private function sisipkan(string $tabel, string $kolom, int|string $nilai): void
    {
        $baris = [$kolom => $nilai];

        foreach (DB::select('SELECT column_name AS nama, data_type AS tipe, column_type AS penuh FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND is_nullable = "NO" AND column_default IS NULL AND extra NOT LIKE "%auto_increment%"', [$tabel]) as $k) {
            $baris[$k->nama] ??= match (true) {
                $k->tipe === 'enum' => explode("'", $k->penuh)[1],
                in_array($k->tipe, ['timestamp', 'datetime', 'date'], true) => now()->toDateString(),
                $k->tipe === 'json' => '{}',
                in_array($k->tipe, ['varchar', 'char', 'text', 'longtext', 'mediumtext'], true) => substr(uniqid('x'), -10),
                default => random_int(100000, 9000000),
            };
        }

        // Mode longgar sementara: batas nilai kolom kecil (persen, urutan) tidak penting bagi yang diuji.
        $mode = DB::selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::statement("SET SESSION sql_mode=''");
        try {
            DB::table($tabel)->insert($baris);
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
            DB::statement('SET SESSION sql_mode=?', [$mode]);
        }
        $this->assertTrue(DB::table($tabel)->where($kolom, $nilai)->exists(), "{$tabel}.{$kolom} tersiapkan");
    }

    public function test_peserta_dengan_satu_transaksi_kedaluwarsa_ditolak(): void
    {
        $transaksi = $this->tambahTransaksi($this->kursus, $this->peserta, 'expired');

        $this->buka($this->admin, $this->peserta)->assertSet('hapusId', null)
            ->assertDispatched('toast', fn (string $e, array $p) => $p['message'] === HapusAkunAman::PESAN_RIWAYAT);

        $this->assertTrue($this->ada($this->peserta));
        $this->assertModelExists($transaksi);
    }

    public function test_instruktur_yang_masih_memiliki_kursus_ditolak(): void
    {
        $this->buka($this->superadmin, $this->pemilik)->assertSet('hapusId', null);

        $this->assertTrue($this->ada($this->pemilik));
        $this->assertModelExists($this->kursus);
    }

    public function test_riwayat_yang_muncul_sesudah_modal_dibuka_tetap_menahan(): void
    {
        $komponen = $this->buka($this->admin, $this->peserta)->assertSet('hapusId', $this->peserta->id);
        $this->tambahTransaksi($this->kursus, $this->peserta, 'pending');

        $komponen->set('konfirmasiEmail', $this->peserta->email)->call('hapusPermanen')
            ->assertHasErrors('konfirmasiEmail')->assertSee(HapusAkunAman::PESAN_RIWAYAT);

        $this->assertTrue($this->ada($this->peserta));
    }

    // ------------------------------------------------------------------ konfirmasi email (server)

    public function test_email_konfirmasi_salah_atau_kosong_tidak_menghapus(): void
    {
        foreach (['', 'salah@example.test', $this->admin->email, ['larik']] as $ketikan) {
            $this->buka($this->admin, $this->peserta)->set('konfirmasiEmail', $ketikan)->call('hapusPermanen')
                ->assertHasErrors('konfirmasiEmail')->assertSet('hapusId', $this->peserta->id);
            $this->assertTrue($this->ada($this->peserta));
        }
    }

    // ------------------------------------------------------------------ kewenangan

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    public static function matriks(): array
    {
        $boleh = ['admin' => ['peserta', 'tanpa_peran', 'instruktur'], 'superadmin' => ['peserta', 'tanpa_peran', 'instruktur', 'admin']];
        $kasus = [];

        foreach (self::AKTOR_AKUN as $aktor) {
            foreach (self::TARGET_AKUN as $target) {
                $kasus["{$aktor} atas {$target}"] = [$aktor, $target, in_array($target, $boleh[$aktor] ?? [], true)];
            }
        }

        return $kasus;
    }

    #[DataProvider('matriks')]
    public function test_matriks_gate_hapus_akun(string $kunciAktor, string $kunciTarget, bool $boleh): void
    {
        $aktor = $this->aktorAkun($kunciAktor);
        $target = $this->targetAkun($kunciTarget, $aktor);

        $this->assertSame($boleh, Gate::forUser($aktor)->allows('akun.hapus', $target));
        $this->assertSame($boleh, Gate::forUser($aktor)->allows('delete', $target));
    }

    public function test_admin_atas_admin_403_dan_superadmin_menghapus_admin_kosong(): void
    {
        $this->buka($this->admin, $this->adminLain)->assertForbidden();
        $this->assertTrue($this->ada($this->adminLain));

        $this->buka($this->superadmin, $this->adminLain)->set('konfirmasiEmail', $this->adminLain->email)->call('hapusPermanen')->assertHasNoErrors();
        $this->assertFalse($this->ada($this->adminLain));
    }

    public function test_diri_sendiri_dan_superadmin_tidak_pernah_terhapus_lewat_panel_atau_layanan(): void
    {
        foreach ([[$this->admin, $this->admin], [$this->superadmin, $this->superadmin], [$this->superadmin, $this->superadminLain], [$this->admin, $this->superadminLain]] as [$pelaku, $target]) {
            $this->buka($pelaku, $target)->assertForbidden();

            try {
                HapusAkunAman::hapus($pelaku, $target, $target->email);
                $this->fail('harus 403');
            } catch (AuthorizationException) {
                $this->assertTrue($this->ada($target));
            }
        }
    }

    public function test_pelaku_yang_perannya_dicabut_atau_target_yang_dipromosikan_ditolak_dengan_data_segar(): void
    {
        $komponen = $this->buka($this->admin, $this->peserta)->set('konfirmasiEmail', $this->peserta->email);
        $this->gantiPeran($this->peserta, 'admin');
        $komponen->call('hapusPermanen')->assertForbidden();
        $this->assertTrue($this->ada($this->peserta));

        $usang = User::with('roles')->find($this->admin->id);
        $this->gantiPeran($this->admin, 'student');
        $this->expectException(AuthorizationException::class);
        HapusAkunAman::hapus($usang, $this->tanpaPeran, $this->tanpaPeran->email);
    }

    public function test_payload_livewire_palsu_tetap_melewati_gate_dan_pemeriksaan_riwayat(): void
    {
        $snapshot = $this->snapshotDariHalaman($this->superadmin, 'admin.users.index', [], 'admin.user-manager');
        $this->tambahTransaksi($this->kursus, $this->peserta, 'expired');
        $sebelum = $this->hitungBaris();

        // hapusPermanen tanpa konfirmasi, id berriwayat, id staf, dan id sampah.
        $this->kirimLivewire($this->admin, $snapshot, 'hapusPermanen', [$this->tanpaPeran->id])->assertOk();
        foreach ([$this->peserta->id, 99999, 'abc', [1], null] as $id) {
            $this->kirimLivewire($this->admin, $snapshot, 'konfirmasiHapus', [$id])->assertOk();
        }
        foreach ([$this->adminLain->id, $this->superadmin->id, (string) $this->admin->id] as $id) {
            $this->kirimLivewire($this->admin, $snapshot, 'konfirmasiHapus', [$id])->assertForbidden();
        }
        foreach ([$this->peserta, $this->lain] as $pelaku) {
            $this->kirimLivewire($pelaku, $snapshot, 'konfirmasiHapus', [$this->tanpaPeran->id])->assertForbidden();
            $this->kirimLivewire($pelaku, $snapshot, 'hapusPermanen', [])->assertForbidden();
        }
        $this->assertSame($sebelum, $this->hitungBaris());

        // Target yang dipilih server terkunci: menulisnya dari klien ditolak Livewire.
        foreach (['hapusId' => $this->tanpaPeran->id, 'hapusEmail' => 'x@example.test'] as $properti => $nilai) {
            try {
                Livewire::actingAs($this->admin)->test(UserManager::class)->set($properti, $nilai);
                $this->fail("{$properti} harus terkunci");
            } catch (\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ------------------------------------------------------------------ tampilan

    public function test_tombol_hapus_mengikuti_gate_dan_tidak_menambah_kueri_per_baris(): void
    {
        $html = Livewire::actingAs($this->admin)->test(UserManager::class)->html();
        foreach ([[$this->peserta, 1], [$this->pemilik, 1], [$this->adminLain, 0], [$this->superadmin, 0], [$this->admin, 0]] as [$target, $jumlah]) {
            $this->assertSame($jumlah, substr_count($html, 'wire:click="konfirmasiHapus('.$target->id.')"'));
        }

        $hitung = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($this->admin)->test(UserManager::class)->set('search', 'Hitung Kueri');

            return count(DB::getQueryLog());
        };
        User::factory()->create(['name' => 'Hitung Kueri'])->assignRole('student');
        $hitung();
        $satu = $hitung();
        User::factory()->count(8)->create(['name' => 'Hitung Kueri'])->each->assignRole('student');
        $this->assertSame($satu, $hitung());
    }

    // ------------------------------------------------------------------ penjaga: FK baru wajib diklasifikasi

    public function test_setiap_fk_ke_users_terklasifikasi_dan_daftarnya_tidak_basi(): void
    {
        $fk = collect(DB::select("select table_name as t, column_name as k from information_schema.key_column_usage where table_schema = database() and referenced_table_name = 'users'"))
            ->map(fn ($b) => strtolower("{$b->t}.{$b->k}"))->all();

        $this->assertEqualsCanonicalizing(
            array_map(fn ($p) => implode('.', $p), [...HapusAkunAman::PENGHALANG, ...HapusAkunAman::IKUT_TERHAPUS]),
            $fk,
            'FK ke users wajib dipilih di HapusAkunAman (PENGHALANG atau IKUT_TERHAPUS)'
        );

        // Kolom bernama user_id tanpa FK juga harus sudah dipikirkan.
        $tanpaFk = collect(DB::select("select table_name as t, column_name as k from information_schema.columns where table_schema = database() and column_name = 'user_id'"))
            ->map(fn ($b) => strtolower("{$b->t}.{$b->k}"))->diff($fk)->values()->all();
        $this->assertEqualsCanonicalizing(['fms_tindakan_admin.user_id', 'sessions.user_id'], $tanpaFk);
    }
}
