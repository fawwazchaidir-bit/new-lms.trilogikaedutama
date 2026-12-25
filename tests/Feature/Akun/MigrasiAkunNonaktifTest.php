<?php

namespace Tests\Feature\Akun;

use App\Livewire\Admin\CourseManager;
use App\Livewire\Admin\UserManager;
use App\Models\User;
use App\Services\PengelolaAkun;
use App\Support\AkunNonaktif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * L-13b (instruksi bagian 4 dan 6): kedua migrasi bersifat ADITIF dan aman, diuji di MariaDB dan MySQL 8; dan kode yang terpasang SEBELUM
 * `php artisan migrate` (urutan SOP cPanel: kode dulu, baru migrasi) tidak merusak login dan tidak menjalankan fitur nonaktif.
 *
 * Tes yang menjalankan DDL meng-commit transaksi tes (MySQL), jadi di akhir skema dipulihkan dari nol dengan migrate:fresh dan memo
 * penjaga skema dilupakan (pola ArsipSoalMigrasiTest). Tidak ada kolom JSON sehingga ComparesJsonColumns tidak diperlukan.
 */
class MigrasiAkunNonaktifTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    private const TABEL = 'users';

    private const BERKAS_KOLOM = 'database/migrations/2026_12_29_100000_add_deactivation_columns_to_users_table.php';

    private const BERKAS_PERAN = 'database/migrations/2026_12_29_100100_create_superadmin_role.php';

    /** Kolom tabel users sebelum L-13b, berurutan. */
    private const KOLOM_LAMA = [
        'id', 'name', 'email', 'phone', 'birth_date', 'gender', 'address', 'city', 'province', 'postal_code', 'occupation', 'company',
        'bio', 'email_verified_at', 'password', 'avatar', 'remember_token', 'created_at', 'updated_at', 'created_via',
    ];

    protected function tearDown(): void
    {
        AkunNonaktif::forget();
        parent::tearDown();
    }

    private function migrasiKolom(): object
    {
        return require base_path(self::BERKAS_KOLOM);
    }

    private function migrasiPeran(): object
    {
        return require base_path(self::BERKAS_PERAN);
    }

    private function pulihkanSkema(): void
    {
        AkunNonaktif::forget();
        $this->artisan('migrate:fresh', ['--force' => true]);
    }

    /** @return list<string> */
    private function namaKolom(): array
    {
        return array_column(Schema::getColumns(self::TABEL), 'name');
    }

    /** @return array<string,mixed>|null */
    private function fkPenonaktif(): ?array
    {
        return collect(Schema::getForeignKeys(self::TABEL))->first(fn ($fk) => $fk['columns'] === ['deactivated_by']);
    }

    /** Sidik semua kolom LAMA seluruh baris: bukti bahwa data lama tidak berubah. */
    private function sidikDataLama(): string
    {
        $kolom = implode(',', array_map(fn ($k) => "`{$k}`", self::KOLOM_LAMA));

        return md5(json_encode(DB::select("SELECT {$kolom} FROM `".self::TABEL.'` ORDER BY id')));
    }

    // ------------------------------------------------------------------ bentuk kolom

    public function test_kolom_nonaktif_nullable_tanpa_default_fk_set_null_dan_tanpa_indeks_tambahan(): void
    {
        $kolom = collect(Schema::getColumns(self::TABEL))->keyBy('name');

        foreach (['deactivated_at', 'deactivated_by'] as $nama) {
            $this->assertTrue($kolom->has($nama), "kolom {$nama} ada");
            $this->assertTrue($kolom[$nama]['nullable'], "kolom {$nama} nullable (NULL = aktif)");
            // MariaDB melaporkan default kolom nullable tanpa default sebagai teks 'NULL'; MySQL 8 sebagai null.
            $this->assertContains(strtolower((string) $kolom[$nama]['default']), ['', 'null'], "kolom {$nama} tanpa default");
        }

        $this->assertStringContainsString('timestamp', strtolower($kolom['deactivated_at']['type_name']));
        $this->assertStringContainsString('bigint', strtolower($kolom['deactivated_by']['type_name']));

        $fk = $this->fkPenonaktif();
        $this->assertNotNull($fk);
        $this->assertSame('users_deactivated_by_fk', $fk['name']);
        $this->assertSame('users', $fk['foreign_table']);
        $this->assertSame('set null', strtolower($fk['on_delete']));

        // Kolom lama tidak disentuh dan tidak ada indeks pada deactivated_at; satu-satunya indeks ber-deactivated_by adalah indeks FK otomatis.
        $this->assertSame(self::KOLOM_LAMA, array_values(array_intersect($this->namaKolom(), self::KOLOM_LAMA)));
        $this->assertSame([], collect(Schema::getIndexes(self::TABEL))->filter(fn ($i) => in_array('deactivated_at', $i['columns'], true))->all());
        $this->assertTrue(collect(Schema::getIndexes(self::TABEL))->contains(fn ($i) => $i['unique'] && $i['columns'] === ['email']), 'indeks unik email tetap');
    }

    public function test_fk_cascade_lain_tidak_diubah_u6(): void
    {
        // U6: FK cascade lama (transaksi, enrollment ikut terhapus) TIDAK diubah; migrasi ini tidak menyentuh tabel lain.
        $cascade = fn (string $tabel, string $kolom) => strtolower(collect(Schema::getForeignKeys($tabel))->first(fn ($fk) => $fk['columns'] === [$kolom])['on_delete']);

        $this->assertSame('cascade', $cascade('transactions', 'user_id'));
        $this->assertSame('cascade', $cascade('enrollments', 'user_id'));
        $this->assertSame('cascade', $cascade('courses', 'instructor_id'));
        $this->assertSame('cascade', $cascade('certificates', 'user_id'));
    }

    public function test_penonaktif_dihapus_maka_deactivated_by_null_dan_deactivated_at_tetap(): void
    {
        $this->siapkanAkun();
        $this->nonaktifkanLangsung($this->peserta, $this->admin);
        $waktu = $this->peserta->fresh()->deactivated_at;
        $this->assertSame($this->admin->id, (int) $this->peserta->fresh()->deactivated_by);

        DB::table('model_has_roles')->where('model_id', $this->admin->id)->delete();
        DB::table('users')->where('id', $this->admin->id)->delete();

        $this->assertNull($this->peserta->fresh()->deactivated_by);
        $this->assertEquals($waktu, $this->peserta->fresh()->deactivated_at);
    }

    // ------------------------------------------------------------------ naik, turun, idempoten

    public function test_down_hanya_membuang_struktur_baru_dengan_data_lama_utuh_dan_aman_diulang(): void
    {
        $this->siapkanAkun();
        $this->nonaktifkanLangsung($this->peserta, $this->admin);
        DB::table('sessions')->insert(['id' => 'sesi-uji', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $sidik = $this->sidikDataLama();
        $lain = [DB::table('courses')->count(), DB::table('roles')->count(), DB::table('model_has_roles')->count(), DB::table('sessions')->count()];

        try {
            $this->migrasiKolom()->down();

            $this->assertNull($this->fkPenonaktif(), 'FK dilepas');
            $this->assertSame(self::KOLOM_LAMA, $this->namaKolom(), 'hanya kolom baru yang dibuang; kolom lama utuh');
            $this->assertSame($sidik, $this->sidikDataLama(), 'data lama tidak berubah');
            $this->assertSame($lain, [DB::table('courses')->count(), DB::table('roles')->count(), DB::table('model_has_roles')->count(), DB::table('sessions')->count()]);
            $this->assertSame(
                'cascade',
                strtolower(collect(Schema::getForeignKeys('transactions'))->first(fn ($fk) => $fk['columns'] === ['user_id'])['on_delete']),
                'tabel lain tidak tersentuh',
            );

            $this->migrasiKolom()->down(); // diulang: tidak ada galat, tidak ada perubahan
            $this->assertSame(self::KOLOM_LAMA, $this->namaKolom());
            $this->assertSame($sidik, $this->sidikDataLama());

            // Naik lagi: kolom kembali dan SEMUA akun aktif (NULL): status nonaktif tidak bertahan lewat turun (peringatan di dokumen rilis).
            $this->migrasiKolom()->up();
            $this->assertContains('deactivated_at', $this->namaKolom());
            $this->assertContains('deactivated_by', $this->namaKolom());
            $this->assertNotNull($this->fkPenonaktif());
            $this->assertSame($sidik, $this->sidikDataLama());
            $this->assertSame(0, DB::table(self::TABEL)->whereNotNull('deactivated_at')->count());
        } finally {
            $this->pulihkanSkema();
        }
    }

    public function test_up_aman_diulang_dan_melengkapi_keadaan_separuh(): void
    {
        $this->siapkanAkun();

        try {
            $sebelum = $this->namaKolom();
            $this->migrasiKolom()->up(); // sudah dimigrasi: tidak ada yang berubah, tidak ada galat
            $this->assertSame($sebelum, $this->namaKolom());
            $this->assertNotNull($this->fkPenonaktif());

            // Migrasi terhenti sesudah kolom ditambah tetapi sebelum FK (DDL MySQL tidak transaksional): up() melengkapi.
            Schema::table(self::TABEL, fn ($t) => $t->dropForeign($this->fkPenonaktif()['name']));
            $this->assertNull($this->fkPenonaktif());
            $this->migrasiKolom()->up();
            $fk = $this->fkPenonaktif();
            $this->assertNotNull($fk, 'FK dilengkapi');
            $this->assertSame('set null', strtolower($fk['on_delete']));
            $this->assertSame('users', $fk['foreign_table']);

            // Terhenti sesudah kolom pertama saja: up() melengkapi kolom kedua dan FK.
            $this->migrasiKolom()->down();
            Schema::table(self::TABEL, fn ($t) => $t->timestamp('deactivated_at')->nullable());
            $this->assertContains('deactivated_at', $this->namaKolom());
            $this->assertNotContains('deactivated_by', $this->namaKolom());
            $this->migrasiKolom()->up();
            $this->assertContains('deactivated_by', $this->namaKolom());
            $this->assertNotNull($this->fkPenonaktif());

            // Terhenti sesudah kolom kedua tanpa FK, dan down() dari keadaan separuh juga bersih.
            Schema::table(self::TABEL, fn ($t) => $t->dropForeign($this->fkPenonaktif()['name']));
            $this->migrasiKolom()->down();
            $this->assertSame(self::KOLOM_LAMA, $this->namaKolom());
        } finally {
            $this->pulihkanSkema();
        }
    }

    public function test_migrate_pretend_hanya_menambah_tanpa_perintah_yang_merusak(): void
    {
        try {
            $this->migrasiKolom()->down();
            $this->migrasiPeran()->down();
            // Catatan "sudah dijalankan" dihapus supaya --pretend menampilkan perintah yang akan dikirim (down() langsung tidak menghapusnya).
            DB::table('migrations')->whereIn('migration', ['2026_12_29_100000_add_deactivation_columns_to_users_table', '2026_12_29_100100_create_superadmin_role'])->delete();

            Artisan::call('migrate', ['--pretend' => true, '--force' => true, '--path' => self::BERKAS_KOLOM]);
            $keluaran = strtolower(Artisan::output());

            $this->assertStringContainsString('alter table `users` add `deactivated_at`', $keluaran);
            $this->assertStringContainsString('add `deactivated_by`', $keluaran);
            $this->assertStringContainsString('on delete set null', $keluaran);
            $this->assertStringNotContainsString('drop ', $keluaran);
            $this->assertStringNotContainsString('truncate', $keluaran);
            $this->assertStringNotContainsString('delete from', $keluaran);
            $this->assertStringNotContainsString('update `', $keluaran);
        } finally {
            $this->pulihkanSkema();
        }
    }

    // ------------------------------------------------------------------ migrasi data peran

    public function test_migrasi_peran_tidak_membuat_peran_di_basis_data_kosong_dan_membuatnya_sekali_di_instalasi_berjalan(): void
    {
        // Instalasi baru (tabel roles kosong): peran dibuat seeder/perintah, bukan migrasi (usulan N15; PenjagaSeedProduksiTest).
        $this->assertSame(0, Role::count());
        $this->migrasiPeran()->up();
        $this->assertSame(0, Role::count());

        // Instalasi berjalan seperti produksi: sudah ada peran. Migrasi menambah superadmin, idempoten.
        $this->seedRoles();
        $this->migrasiPeran()->up();
        $this->migrasiPeran()->up();

        $this->assertSame(1, Role::where('name', 'superadmin')->where('guard_name', 'web')->count());
        $this->assertSame(4, Role::count());
        $this->assertSame(0, DB::table('model_has_roles')->where('role_id', Role::findByName('superadmin', 'web')->id)->count(), 'tidak memberi peran kepada siapa pun');
    }

    public function test_down_peran_melepas_pemegang_tetapi_peran_admin_tetap(): void
    {
        $this->siapkanAkun();
        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->superadmin));

        $this->migrasiPeran()->down();

        $this->assertFalse($this->peranSuperadminAda());
        $this->assertSame(['admin'], $this->peranTersimpan($this->superadmin), 'pemegangnya tetap admin');
        $this->assertSame(['admin'], $this->peranTersimpan($this->adminLain));
        $this->assertSame(0, DB::table('model_has_roles')->whereNotIn('role_id', Role::pluck('id'))->count(), 'tidak ada baris pivot yatim');

        $this->migrasiPeran()->down(); // diulang: aman
        $this->assertSame(3, Role::count());
    }

    // ------------------------------------------------------------------ kode terpasang SEBELUM migrasi (usulan N16)

    public function test_sebelum_migrasi_login_normal_fitur_nonaktif_ditolak_dengan_pesan_dan_hapus_permanen_tetap_tertutup(): void
    {
        $this->siapkanAkun();

        try {
            $this->migrasiKolom()->down();
            AkunNonaktif::forget();
            // DDL MySQL meng-commit transaksi pembungkus tes; Laravel masih mengira satu transaksi terbuka. Disetel ulang supaya
            // DB::transaction milik layanan memulai transaksi sungguhan (di produksi tidak ada pembungkus: bukan masalah nyata).
            DB::rollBack();

            $this->assertFalse(AkunNonaktif::skemaSiap());

            // Login dan sesi berjalan normal: tidak ada SQL ke kolom baru.
            $user = User::query()->findOrFail($this->peserta->id);
            $this->assertFalse(AkunNonaktif::nonaktif($user));
            $this->post('/login', ['email' => $this->peserta->email, 'password' => 'password'])->assertRedirect();
            $this->assertAuthenticatedAs($this->peserta);
            $this->bertindakSebagai($user)->get('/dashboard')->assertOk();

            // Daftar pengguna tetap tampil; penyaring status dan tombol nonaktifkan tersembunyi (belum ada kolomnya).
            $html = Livewire::actingAs($this->admin)->test(UserManager::class)->html();
            $this->assertStringNotContainsString('Semua Status', $html);
            $this->assertStringNotContainsString('wire:click="nonaktifkan(', $html);

            // Aksi nonaktifkan ditolak dengan pesan yang jelas, tanpa efek.
            Livewire::actingAs($this->admin)->test(UserManager::class)->call('nonaktifkan', $this->peserta->id)
                ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'error' && str_contains($p['message'], 'migrasi basis data belum dijalankan'));

            // Hapus permanen sudah tertutup sejak kode terpasang (bahaya utama), apa pun urutan deploy.
            Livewire::actingAs($this->admin)->test(UserManager::class)->call('delete', $this->peserta->id)->assertDispatched('toast');
            $this->bertindakSebagai($this->peserta)->delete('/profile', ['password' => 'password'])->assertForbidden();
            $this->assertTrue(User::whereKey($this->peserta->id)->exists());

            // Pilihan instruktur kursus seperti sebelum L-13b (semua admin/instruktur), tanpa galat SQL.
            $pilihan = Livewire::actingAs($this->admin)->test(CourseManager::class)->call('create')->viewData('instructors');
            $this->assertTrue($pilihan->contains('id', $this->pemilik->id));
            $this->assertTrue($pilihan->contains('id', $this->superadmin->id));

            // Menyaring lewat scope aktif tidak melempar.
            $this->assertSame(User::count(), User::aktif()->count());

            // Perintah artisan menolak dengan petunjuk migrasi.
            $this->artisan('pengguna:jadikan-superadmin', ['email' => $this->adminLain->email, '--force' => true])
                ->expectsOutputToContain('Migrasi basis data belum dijalankan')
                ->assertExitCode(1);
            $this->assertSame(['admin'], $this->peranTersimpan($this->adminLain));

            // Layanan (pemanggil langsung) menolak nonaktifkan dengan pengecualian aturan, bukan galat SQL.
            $this->expectException(\App\Exceptions\AturanAkunDilanggar::class);
            app(PengelolaAkun::class)->nonaktifkan($this->admin, $this->peserta);
        } finally {
            $this->pulihkanSkema();
        }
    }
}
