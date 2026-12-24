<?php

namespace Tests\Feature\Kewenangan;

use App\Http\Controllers\Admin\CourseController;
use App\Livewire\Admin\Concerns\MengotorisasiKursus;
use App\Livewire\Admin\Concerns\MewajibkanGate;
use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\Course;
use App\Policies\CoursePolicy;
use App\Support\Kewenangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Component;
use ReflectionClass;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * L-13a: penjaga struktur supaya kewenangan tetap SATU sumber dan tidak ada komponen/rute admin yang lolos tanpa penjaga.
 * Setiap pelanggaran di masa depan (komponen admin baru tanpa penjaga, rute admin tanpa middleware, hasRole baru di berkas yang
 * sudah dipindah ke Gate, Gate tanpa baris matriks) memutus tes ini.
 */
class PenjagaStrukturKewenanganTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    private const PENJAGA = [RequiresAdmin::class, MewajibkanGate::class, MengotorisasiKursus::class];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAktor();
    }

    /** @return list<class-string<Component>> */
    private function komponenAdmin(): array
    {
        $dasar = app_path('Livewire/Admin');
        $hasil = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dasar, \FilesystemIterator::SKIP_DOTS)) as $berkas) {
            if ($berkas->getExtension() !== 'php' || str_contains($berkas->getPathname(), '/Concerns/')) {
                continue;
            }

            $kelas = 'App\\Livewire\\Admin\\'.str_replace(['/', '.php'], ['\\', ''], substr($berkas->getPathname(), strlen($dasar) + 1));
            $refleksi = new ReflectionClass($kelas);

            if ($refleksi->isInstantiable() && $refleksi->isSubclassOf(Component::class)) {
                $hasil[] = $kelas;
            }
        }

        sort($hasil);

        return $hasil;
    }

    public function test_setiap_komponen_livewire_admin_memakai_salah_satu_penjaga(): void
    {
        $komponen = $this->komponenAdmin();
        $this->assertGreaterThanOrEqual(25, count($komponen));

        foreach ($komponen as $kelas) {
            $this->assertNotEmpty(
                array_intersect(self::PENJAGA, array_keys(class_uses_recursive($kelas))),
                "{$kelas} wajib memakai RequiresAdmin, MewajibkanGate, atau MengotorisasiKursus (diperiksa di setiap permintaan Livewire)."
            );
        }
    }

    public function test_gate_yang_dipakai_komponen_penjaga_terdaftar(): void
    {
        foreach ($this->komponenAdmin() as $kelas) {
            $pakai = array_keys(class_uses_recursive($kelas));
            $contoh = (new ReflectionClass($kelas))->newInstanceWithoutConstructor();
            $panggil = fn (string $metode) => (new \ReflectionMethod($contoh, $metode))->invoke($contoh);

            if (in_array(MewajibkanGate::class, $pakai, true)) {
                $this->assertTrue(Gate::has($panggil('gateWajib')), "{$kelas}: Gate {$panggil('gateWajib')} belum terdaftar");
            }

            if (in_array(MengotorisasiKursus::class, $pakai, true)) {
                $this->assertTrue(Gate::has($panggil('gateKursus')), "{$kelas}: Gate {$panggil('gateKursus')} belum terdaftar");
            }
        }
    }

    public function test_setiap_rute_admin_dilindungi_middleware_peran_atau_gate(): void
    {
        $diperiksa = 0;

        foreach (Route::getRoutes() as $rute) {
            if (! str_starts_with((string) $rute->getName(), 'admin.')) {
                continue;
            }

            $diperiksa++;
            $middleware = $rute->gatherMiddleware();
            $dijaga = collect($middleware)->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'can:') || str_starts_with($m, 'role:')));
            $this->assertTrue($dijaga, "Rute {$rute->getName()} tidak punya middleware can: atau role:");
            $this->assertContains('auth', $middleware, "Rute {$rute->getName()} wajib di balik auth");
        }

        $this->assertGreaterThanOrEqual(24, $diperiksa);
    }

    public function test_setiap_middleware_can_pada_rute_menunjuk_ke_gate_yang_terdaftar(): void
    {
        foreach (Route::getRoutes() as $rute) {
            foreach ($rute->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                    $kemampuan = explode(',', substr($middleware, 4))[0];
                    $this->assertTrue(Gate::has($kemampuan), "Rute {$rute->getName()}: Gate {$kemampuan} tidak terdaftar");
                }
            }
        }
    }

    public function test_setiap_gate_di_daftar_kewenangan_terdaftar_dan_punya_baris_matriks(): void
    {
        $daftar = Kewenangan::daftarGate();
        $this->assertGreaterThanOrEqual(20, count($daftar));

        foreach ($daftar as $nama => $barisMatriks) {
            $this->assertTrue(Gate::has($nama), "Gate {$nama} ada di daftarGate() tetapi tidak terdaftar");
            $this->assertNotSame('', trim($barisMatriks), "Gate {$nama} wajib menjelaskan baris matriks yang diwakilinya");
            $this->assertMatchesRegularExpression('/^[a-z]+(-[a-z]+)*\.[a-z]+(-[a-z]+)*$/', $nama, "Nama Gate {$nama} mengikuti konvensi objek.kata-kerja");
        }
    }

    public function test_tidak_ada_gate_terdaftar_di_luar_daftar_kewenangan(): void
    {
        $terdaftar = array_keys(Gate::abilities());
        $dikenal = array_keys(Kewenangan::daftarGate());

        // Gate lain (mis. dari paket pihak ketiga) boleh ada, tetapi yang berawalan objek domain LMS wajib lewat Kewenangan.
        $domain = array_filter($terdaftar, fn ($n) => preg_match('/^(kursus|kategori|keuangan|promo|enrollment|kode-alumni|inhouse|pusat-bantuan|pengguna|panel|akun)\./', $n));

        $this->assertSame([], array_values(array_diff($domain, $dikenal)), 'Gate domain harus didaftarkan lewat App\Support\Kewenangan');
    }

    public function test_peta_gate_kursus_menunjuk_metode_policy_yang_ada(): void
    {
        $this->assertSame(array_keys(CoursePolicy::GATE), array_keys(CoursePolicy::BARIS_MATRIKS));

        foreach (CoursePolicy::GATE as $nama => $metode) {
            $this->assertTrue(method_exists(CoursePolicy::class, $metode), "CoursePolicy::{$metode} untuk Gate {$nama}");
        }

        $this->assertInstanceOf(CoursePolicy::class, Gate::getPolicyFor(Course::class));
    }

    public function test_tidak_ada_permission_spatie_bernama_sama_dengan_gate(): void
    {
        // spatie/laravel-permission memasang Gate::before yang mencari Permission bernama sama dan akan MENANG atas Gate kita.
        $nama = Permission::query()->pluck('name')->all();

        $this->assertSame([], array_values(array_intersect($nama, array_keys(Kewenangan::daftarGate()))));
        $this->assertSame(0, Permission::count(), 'kewenangan ditulis di kode (U1), bukan tabel permission');
    }

    public function test_permission_spatie_bernama_sama_mengalahkan_gate_makanya_dilarang(): void
    {
        // Bukti bahaya, bukan pertahanan: Gate::before Spatie MENANG atas Gate kita. Peserta yang diberi Permission bernama
        // `kursus.hapus` lolos, sehingga ini memperlihatkan mengapa larangan membuat Permission bernama sama ada. Tes
        // test_tidak_ada_permission_spatie_bernama_sama_dengan_gate (di atas) menjaga agar Permission itu tidak pernah ada.
        Permission::create(['name' => 'kursus.hapus', 'guard_name' => 'web']);
        $this->peserta->givePermissionTo('kursus.hapus');

        $this->assertTrue(Gate::forUser($this->peserta->fresh())->allows('kursus.hapus', $this->kursus), 'Permission bernama sama MENANG atas Gate (inilah bahayanya)');
    }

    public function test_admin_course_controller_hanya_punya_edit(): void
    {
        $metode = collect((new ReflectionClass(CourseController::class))->getMethods(\ReflectionMethod::IS_PUBLIC))
            ->filter(fn ($m) => $m->class === CourseController::class)
            ->map(fn ($m) => $m->getName())
            ->all();

        $this->assertSame(['edit'], array_values($metode), 'metode mati (store/update/destroy tanpa penjaga) tidak boleh hidup lagi');
    }

    /** Berkas yang dipindahkan ke Gate oleh L-13a: tidak boleh memuat hasRole/hasAnyRole/@role baru. */
    private const BERKAS_BEBAS_HASROLE = [
        'app/Policies/CoursePolicy.php',
        'app/Support/HapusKursusAman.php',
        'app/Livewire/Admin/Concerns/RequiresAdmin.php',
        'app/Livewire/Admin/Concerns/MewajibkanGate.php',
        'app/Livewire/Admin/Concerns/MengotorisasiKursus.php',
        'app/Livewire/Admin/CategoryManager.php',
        'app/Livewire/Admin/CourseManager.php',
        'app/Livewire/Admin/CourseEdit.php',
        'app/Livewire/Admin/CourseCurriculum.php',
        'app/Livewire/Admin/PreTestManager.php',
        'app/Livewire/Admin/PostTestManager.php',
        'app/Livewire/Admin/QuestionManager.php',
        'app/Livewire/Admin/SubmissionManager.php',
        'app/Livewire/Admin/LessonSubmissionManager.php',
        'app/Livewire/Admin/CourseGradeViewer.php',
        'app/Livewire/Admin/Dashboard.php',
        'app/Livewire/Admin/NotificationSettings.php',
        'app/Http/Controllers/Admin/CourseController.php',
        'app/Http/Controllers/ProfileController.php',
        'resources/views/components/admin/sidebar.blade.php',
        'resources/views/livewire/admin/dashboard.blade.php',
        'resources/views/livewire/admin/course-manager.blade.php',
        'resources/views/livewire/admin/course-edit.blade.php',
    ];

    public function test_berkas_yang_dipindah_ke_gate_tidak_memuat_hasrole_atau_role_baru(): void
    {
        foreach (self::BERKAS_BEBAS_HASROLE as $jalur) {
            $isi = file_get_contents(base_path($jalur));
            $this->assertNotFalse($isi, $jalur);

            if (str_ends_with($jalur, '.blade.php')) {
                // Komentar Blade {{-- --}} dan komentar HTML dibuang: yang dicari adalah kode yang dijalankan.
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

    public function test_hanya_kewenangan_yang_memanggil_has_any_role_untuk_kewenangan(): void
    {
        $isi = file_get_contents(base_path('app/Support/Kewenangan.php'));

        $this->assertSame(1, preg_match_all('/->hasAnyRole\(/', $isi), 'Kewenangan::punyaPeran adalah satu-satunya pemanggil Spatie');
        $this->assertStringNotContainsString('->hasRole(', $isi);
    }
}
