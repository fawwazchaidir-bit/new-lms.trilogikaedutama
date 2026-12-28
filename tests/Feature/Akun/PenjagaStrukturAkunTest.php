<?php

namespace Tests\Feature\Akun;

use App\Livewire\Admin\Concerns\MewajibkanGate;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Livewire\Admin\UserManager;
use App\Policies\UserPolicy;
use App\Support\Kewenangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * L-13b: penjaga struktur kewenangan akun, pelengkap PenjagaStrukturKewenanganTest (L-13a, tidak diubah). Pelanggaran di masa depan
 * (Gate akun tanpa baris matriks, pemeriksaan peran langsung di berkas akun, penulis peran liar, rute pengguna tanpa Gate, middleware
 * sesi nonaktif lepas dari grup web) memutus tes ini.
 */
class PenjagaStrukturAkunTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
    }

    public function test_setiap_gate_akun_terdaftar_punya_baris_matriks_dan_nama_sesuai_konvensi(): void
    {
        $gateAkun = array_merge(
            array_keys(UserPolicy::GATE),
            array_keys(Kewenangan::GATE_KHUSUS_SUPERADMIN),
        );
        $this->assertGreaterThanOrEqual(10, count($gateAkun));

        $daftar = Kewenangan::daftarGate();

        foreach ($gateAkun as $nama) {
            $this->assertTrue(Gate::has($nama), "Gate {$nama} terdaftar");
            $this->assertArrayHasKey($nama, $daftar, "Gate {$nama} ada di daftarGate()");
            $this->assertNotSame('', trim($daftar[$nama]), "Gate {$nama} menjelaskan baris matriks");
            $this->assertMatchesRegularExpression('/^[a-z]+(-[a-z]+)*\.[a-z]+(-[a-z]+)*$/', $nama);
        }

        // Semua Gate berawalan akun. wajib lewat Kewenangan (PenjagaStrukturKewenanganTest juga memeriksa ini untuk seluruh domain).
        $akun = array_filter(array_keys(Gate::abilities()), fn ($n) => str_starts_with($n, 'akun.'));
        $this->assertSame([], array_values(array_diff($akun, array_keys($daftar))));
    }

    public function test_tidak_ada_permission_spatie_bernama_sama_dengan_gate_akun(): void
    {
        $this->assertSame(0, Permission::count(), 'kewenangan ditulis di kode (U1), bukan tabel permission');

        // Larangan itu berlaku juga bagi nama Gate baru: Gate::before Spatie akan MENANG atas Gate kita bila ada Permission sebangsa.
        foreach (['akun.ubah', 'akun.nonaktifkan', 'admin.kelola', 'superadmin.kelola', 'akun.jadikan-superadmin'] as $nama) {
            $this->assertNull(Permission::where('name', $nama)->first(), $nama);
        }
    }

    public function test_user_manager_memakai_mewajibkan_gate_pengguna_kelola_dan_bukan_requires_admin(): void
    {
        $pakai = array_keys(class_uses_recursive(UserManager::class));

        $this->assertContains(MewajibkanGate::class, $pakai);
        $this->assertNotContains(RequiresAdmin::class, $pakai, 'satu nama Gate dipakai rute, menu, dan komponen');

        $contoh = (new \ReflectionClass(UserManager::class))->newInstanceWithoutConstructor();
        $this->assertSame('pengguna.kelola', (new \ReflectionMethod($contoh, 'gateWajib'))->invoke($contoh));
        $this->assertTrue(Gate::has('pengguna.kelola'));
    }

    public function test_rute_pengguna_memakai_can_pengguna_kelola_bukan_role_admin(): void
    {
        foreach (['admin.users.index', 'admin.users.create', 'admin.users.edit'] as $nama) {
            $rute = Route::getRoutes()->getByName($nama);
            $this->assertNotNull($rute, $nama);

            $middleware = $rute->gatherMiddleware();
            $this->assertContains('can:pengguna.kelola', $middleware, "{$nama} memakai Gate yang sama dengan menu dan komponen");
            $this->assertNotContains('role:admin', $middleware, "{$nama} tidak lagi memakai role:admin");
            $this->assertContains('auth', $middleware);
        }
    }

    /** Berkas L-13b yang tidak boleh memanggil pemeriksaan peran langsung (hasRole/hasAnyRole/@role); hanya Kewenangan yang boleh. */
    private const BERKAS_BEBAS_HASROLE = [
        'app/Livewire/Admin/UserManager.php',
        'resources/views/livewire/admin/user-manager.blade.php',
        'app/Services/PengelolaAkun.php',
        'app/Policies/UserPolicy.php',
        'app/Support/AkunNonaktif.php',
        'app/Http/Middleware/TolakAkunNonaktif.php',
        'app/Console/Commands/JadikanSuperadmin.php',
        'app/Http/Controllers/Api/AuthController.php',
        'app/Services/MagicLinkService.php',
        'app/Http/Controllers/ProfileController.php',
        'resources/views/profile/edit.blade.php',
        'app/Livewire/Admin/CourseManager.php',
        'resources/views/livewire/admin/course-manager.blade.php',
        'app/Http/Requests/Auth/LoginRequest.php',
        'app/Notifications/InstructorNewEnrollmentNotification.php',
        'app/Notifications/InstructorNewSubmissionNotification.php',
    ];

    public function test_berkas_l13b_tidak_memuat_hasrole_hasanyrole_atau_role_langsung(): void
    {
        foreach (self::BERKAS_BEBAS_HASROLE as $jalur) {
            $isi = file_get_contents(base_path($jalur));
            $this->assertNotFalse($isi, $jalur);

            if (str_ends_with($jalur, '.blade.php')) {
                $isi = preg_replace(['/\{\{--.*?--\}\}/s', '/<!--.*?-->/s'], '', $isi);
                $this->assertDoesNotMatchRegularExpression('/hasRole\(|hasAnyRole\(|hasAllRoles\(|@role\b|@hasrole\b|@hasanyrole\b|@unlessrole\b/i', $isi, "{$jalur} memakai pemeriksaan peran langsung; pakai @can/Gate");

                continue;
            }

            foreach (token_get_all($isi) as $token) {
                if (is_array($token) && $token[0] === T_STRING && in_array(strtolower($token[1]), ['hasrole', 'hasanyrole', 'hasallroles'], true)) {
                    $this->fail("{$jalur} memanggil {$token[1]}() langsung; pakai Gate::authorize/Kewenangan");
                }
            }
        }
    }

    /**
     * Penulis peran yang SAH. Menambah penulis baru berarti menambah baris di sini dengan alasan; itulah yang menjaga invarian
     * "superadmin selalu juga admin" (usulan N11): hanya PengelolaAkun yang memasang atau mencabut `superadmin`.
     */
    private const PENULIS_PERAN = [
        'app/Services/PengelolaAkun.php' => 'satu-satunya penulis peran lewat UI dan perintah artisan (student, instructor, admin, superadmin)',
        'app/Services/GuestAccountService.php' => 'akun checkout tamu dan API enroll: hanya peran student',
        'database/seeders/UserSeeder.php' => 'akun demo dari users.json (tidak berisi superadmin; dijaga tes lain)',
        'database/seeders/LMSContentSeeder.php' => 'instruktur demo',
        'database/seeders/RoleMigrationSeeder.php' => 'migrasi data peran lama (kolom users.role): admin, instructor, student',
        'database/factories/UserFactory.php' => 'state superadmin() untuk tes; hanya bila dipanggil',
    ];

    public function test_penulis_peran_hanya_dari_daftar_putih(): void
    {
        $ditemukan = [];

        foreach (['app', 'database'] as $akar) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($akar), \FilesystemIterator::SKIP_DOTS)) as $berkas) {
                if ($berkas->getExtension() !== 'php') {
                    continue;
                }

                $relatif = str_replace(base_path().'/', '', $berkas->getPathname());
                $tokens = token_get_all((string) file_get_contents($berkas->getPathname()));

                foreach ($tokens as $token) {
                    if (is_array($token) && $token[0] === T_STRING && in_array(strtolower($token[1]), ['assignrole', 'syncroles', 'removerole', 'givepermissionto', 'syncpermissions', 'revokepermissionto'], true)) {
                        $ditemukan[$relatif] = true;
                    }
                }
            }
        }

        // Metode kebijakan UserPolicy::assignRole adalah NAMA kemampuan (bukan penulis); dikecualikan berdasarkan jalurnya.
        unset($ditemukan['app/Policies/UserPolicy.php']);

        $liar = array_values(array_diff(array_keys($ditemukan), array_keys(self::PENULIS_PERAN)));
        $this->assertSame([], $liar, 'penulis peran di luar daftar putih: '.implode(', ', $liar));

        foreach (array_keys(self::PENULIS_PERAN) as $jalur) {
            $this->assertFileExists(base_path($jalur), "daftar putih tidak boleh berisi berkas yang sudah hilang: {$jalur}");
            $this->assertArrayHasKey($jalur, $ditemukan, "entri daftar putih basi (tidak lagi menulis peran): {$jalur}");
        }
    }

    public function test_hanya_pengelola_akun_dan_factory_menyebut_peran_superadmin_sebagai_nilai_tulis(): void
    {
        // Selain PengelolaAkun (penulis), UserFactory (tes), dan migrasi/seeder yang membuat PERANnya, tidak ada kode yang memasang
        // peran superadmin kepada siapa pun: tidak ada pemanggilan assignRole/syncRoles dengan konstanta atau teks superadmin.
        foreach (['app', 'database'] as $akar) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($akar), \FilesystemIterator::SKIP_DOTS)) as $berkas) {
                if ($berkas->getExtension() !== 'php') {
                    continue;
                }

                $relatif = str_replace(base_path().'/', '', $berkas->getPathname());

                // UserPolicy::assignRole adalah NAMA kemampuan (bukan penulis); dua berkas lain memang penulis yang sah.
                if (in_array($relatif, ['app/Services/PengelolaAkun.php', 'database/factories/UserFactory.php', 'app/Policies/UserPolicy.php'], true)) {
                    continue;
                }

                // Komentar dibuang: yang dicari adalah kode yang berjalan.
                $kode = '';
                foreach (token_get_all((string) file_get_contents($berkas->getPathname())) as $token) {
                    $kode .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
                }

                $this->assertDoesNotMatchRegularExpression('/(assignRole|syncRoles)\s*\([^;]*superadmin/i', $kode, "{$relatif} memasang peran superadmin");
            }
        }
    }

    public function test_middleware_penolak_akun_nonaktif_ada_di_grup_web_dan_menjangkau_livewire_update(): void
    {
        $grup = $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups()['web'];
        $this->assertContains(\App\Http\Middleware\TolakAkunNonaktif::class, $grup);

        $update = Route::getRoutes()->getByName('livewire.update');
        $this->assertNotNull($update, 'rute livewire.update');
        $this->assertContains('web', $update->gatherMiddleware(), '/livewire/update memakai grup web, jadi middleware ini berlaku di sana');
    }

    public function test_kewenangan_tetap_satu_satunya_pemanggil_has_any_role(): void
    {
        // Sama dengan penjaga L-13a, ditegaskan lagi karena L-13b menambah banyak helper peran di berkas yang sama.
        $isi = file_get_contents(base_path('app/Support/Kewenangan.php'));

        $this->assertSame(1, preg_match_all('/->hasAnyRole\(/', $isi));
        $this->assertStringNotContainsString('->hasRole(', $isi);

        foreach (['app/Policies/UserPolicy.php', 'app/Policies/CoursePolicy.php', 'app/Services/PengelolaAkun.php'] as $jalur) {
            $this->assertStringNotContainsString('->hasAnyRole(', (string) file_get_contents(base_path($jalur)), $jalur);
        }
    }

    public function test_hapus_gate_hapus_akun_dan_tidak_ada_metode_hapus_permanen_di_kebijakan_atau_layanan(): void
    {
        $this->assertFalse(Gate::has('akun.hapus-sendiri'));

        foreach ([UserPolicy::class, \App\Services\PengelolaAkun::class] as $kelas) {
            foreach ((new \ReflectionClass($kelas))->getMethods() as $metode) {
                // L-18b (keputusan U1/U2): satu-satunya kebijakan hapus akun; pelaksananya App\Support\HapusAkunAman (akun kosong saja).
                if ($kelas === UserPolicy::class && $metode->getName() === 'delete') {
                    continue;
                }

                $this->assertDoesNotMatchRegularExpression('/^(delete|destroy|forceDelete|hapus)/i', $metode->getName(), "{$kelas}::{$metode->getName()}");
            }
        }
    }
}
