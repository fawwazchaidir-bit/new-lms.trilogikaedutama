<?php

namespace Tests\Feature\Kewenangan;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * N5 (L-13b): penjaga struktur jalur isi KELAS. Akar celah N5 adalah idiom `hasRole(['admin', 'instructor'])` yang disalin ke
 * banyak tempat (kelas, hook Livewire, dua controller unduhan, tautan layout), sehingga tiap salinan meloloskan SEMUA instruktur ke
 * kelas draf milik instruktur lain. Tes ini memutus pembuatan salinan baru, dan memastikan setiap jalur isi kelas lewat
 * App\Support\AksesKelas (Gate `kursus.lihat-kelas`).
 */
class PenjagaStrukturKelasTest extends TestCase
{
    use RefreshDatabase;

    /** Berkas jalur kelas: tidak boleh memuat pemeriksaan peran langsung (hanya Kewenangan yang boleh memanggil Spatie). */
    private const BERKAS_JALUR_KELAS = [
        'app/Livewire/Classroom/Show.php',
        'app/Livewire/Hooks/EnforceCourseAccess.php',
        'app/Http/Controllers/LessonDocumentController.php',
        'app/Http/Controllers/LessonTaskDownloadController.php',
        'app/Http/Controllers/SubmissionDownloadController.php',
        'app/Http/Controllers/Auth/AuthenticatedSessionController.php',
        'app/Support/AksesKelas.php',
        'resources/views/livewire/classroom/show.blade.php',
        'resources/views/layouts/classroom.blade.php',
        'resources/views/layouts/program.blade.php',
        'resources/views/components/frontend/navbar.blade.php',
        'resources/views/components/frontend/mobile-menu.blade.php',
    ];

    private const POLA_PERAN_BLADE = '/hasRole\(|hasAnyRole\(|hasAllRoles\(|@role\b|@hasrole\b|@hasanyrole\b|@unlessrole\b/i';

    /** Kode yang dijalankan, tanpa komentar: PHP lewat token, Blade tanpa {{-- --}} dan <!-- -->. */
    private function kodeTanpaKomentar(string $jalur): string
    {
        $isi = file_get_contents(base_path($jalur));
        $this->assertNotFalse($isi, $jalur);

        if (str_ends_with($jalur, '.blade.php')) {
            return preg_replace(['/\{\{--.*?--\}\}/s', '/<!--.*?-->/s'], '', $isi);
        }

        $kode = '';

        foreach (token_get_all($isi) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $kode .= is_array($token) ? $token[1] : $token;
        }

        return $kode;
    }

    /** @return list<string> jalur relatif semua berkas PHP dan Blade di $folder */
    private function berkasDi(string $folder): array
    {
        $hasil = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $berkas) {
            if (str_ends_with($berkas->getPathname(), '.php')) {
                $hasil[] = substr($berkas->getPathname(), strlen(base_path()) + 1);
            }
        }

        sort($hasil);

        return $hasil;
    }

    public function test_jalur_kelas_tidak_memanggil_has_role_atau_has_any_role_langsung(): void
    {
        foreach (self::BERKAS_JALUR_KELAS as $jalur) {
            $kode = $this->kodeTanpaKomentar($jalur);

            if (str_ends_with($jalur, '.blade.php')) {
                $this->assertDoesNotMatchRegularExpression(self::POLA_PERAN_BLADE, $kode, "{$jalur} memakai pemeriksaan peran langsung; pakai @can/Gate");

                continue;
            }

            foreach (token_get_all(file_get_contents(base_path($jalur))) as $token) {
                if (is_array($token) && $token[0] === T_STRING && in_array(strtolower($token[1]), ['hasrole', 'hasanyrole', 'hasallroles'], true)) {
                    $this->fail("{$jalur} memanggil {$token[1]}() langsung; pakai AksesKelas, Gate::allows, atau Kewenangan");
                }
            }
        }
    }

    public function test_tidak_ada_pasangan_admin_instruktur_pada_has_role_di_seluruh_app_dan_resources(): void
    {
        // GLOBAL, tanpa daftar pengecualian: idiom penyebab N5 tidak boleh ada di mana pun. Yang tersisa hanya pemeriksaan admin-saja
        // domain lain (pusat bantuan, FMS, ekspor transaksi dan In-House, TransactionPolicy, peringatan antrean dan Midtrans).
        $diperiksa = 0;

        foreach ([...$this->berkasDi('app'), ...$this->berkasDi('resources')] as $jalur) {
            $kode = $this->kodeTanpaKomentar($jalur);
            $diperiksa++;

            $this->assertSame(
                '',
                $this->hanyaPemanggilanPasangan($kode),
                "{$jalur}: hasRole/hasAnyRole dengan pasangan admin dan instruktur; pakai Gate `kursus.lihat-kelas`/`panel.masuk` atau Kewenangan"
            );
            $this->assertDoesNotMatchRegularExpression('/@(role|hasrole|hasanyrole)\([^)]*admin[^)]*instructor|@(role|hasrole|hasanyrole)\([^)]*instructor[^)]*admin/i', $kode, "{$jalur}: @role dengan pasangan admin dan instruktur");
        }

        $this->assertGreaterThan(300, $diperiksa, 'pemindaian harus mencakup seluruh app dan resources');
    }

    /** Hanya potongan pemanggilan hasRole/hasAnyRole yang memuat KEDUA nama peran; lainnya dikosongkan supaya pola di atas tidak mencocokkan yang sah. */
    private function hanyaPemanggilanPasangan(string $kode): string
    {
        preg_match_all('/(hasRole|hasAnyRole|hasAllRoles)\(([^)]*)\)/s', $kode, $cocok, PREG_SET_ORDER);

        $pasangan = '';

        foreach ($cocok as [$utuh, , $argumen]) {
            $menyebutAdmin = (bool) preg_match('/[\'"]admin[\'"]|PERAN_ADMIN/', $argumen);
            $menyebutInstruktur = (bool) preg_match('/[\'"]instructor[\'"]|PERAN_INSTRUKTUR/', $argumen);

            if ($menyebutAdmin && $menyebutInstruktur) {
                $pasangan .= $utuh."\n";
            }
        }

        return $pasangan;
    }

    public function test_pemindai_pasangan_benar_benar_menangkap_idiom_lama(): void
    {
        // Bukti bahwa pemindai di atas tidak buta: idiom lama dalam berbagai bentuk tertangkap, pemeriksaan admin-saja tidak.
        foreach ([
            "\$user->hasRole(['admin', 'instructor'])",
            "auth()->user()?->hasRole([\"admin\", \"instructor\"])",
            "\$u->hasAnyRole('admin', 'instructor')",
            "\$u->hasRole(['instructor','admin'])",
        ] as $contoh) {
            $this->assertNotSame('', $this->hanyaPemanggilanPasangan($contoh), $contoh);
        }

        foreach (["\$u->hasRole('admin')", "\$u->hasRole('instructor')", "\$u->hasRole(['admin'])"] as $contoh) {
            $this->assertSame('', $this->hanyaPemanggilanPasangan($contoh), $contoh);
        }
    }

    public function test_setiap_komponen_livewire_kelas_tercakup_oleh_aksesKelas_atau_hook(): void
    {
        $hook = file_get_contents(base_path('app/Livewire/Hooks/EnforceCourseAccess.php'));
        $komponen = [];

        foreach (glob(base_path('app/Livewire/Classroom/*.php')) as $berkas) {
            $nama = basename($berkas, '.php');
            $komponen[] = $nama;
            $sumber = file_get_contents($berkas);

            if ($nama === 'Show') {
                // Pintu masuk kelas: mount memakai AksesKelas, hydrate memeriksa ulang Gate untuk pratinjau staf.
                $this->assertStringContainsString('AksesKelas::untuk(', $sumber, 'Show::mount wajib memakai AksesKelas');
                $this->assertStringContainsString("Gate::allows('kursus.lihat-kelas'", $sumber, 'Show::hydrate wajib memeriksa ulang pratinjau staf lewat Gate');

                continue;
            }

            $this->assertMatchesRegularExpression('/\$this->component instanceof '.$nama.'\b/', $hook, "Komponen {$nama} wajib terdaftar di EnforceCourseAccess::courseOfComponent()");
        }

        // Komponen kelas yang ada hari ini (komponen baru memutus tes ini sampai ditinjau dan didaftarkan).
        $this->assertSame(['PostTestPlayer', 'PreTestPlayer', 'QuizPlayer', 'Show', 'SubmissionForm'], $komponen);
        $this->assertStringContainsString('AksesKelas::untuk(', $hook);
    }

    public function test_hook_terdaftar_di_service_provider(): void
    {
        $this->assertStringContainsString('EnforceCourseAccess::class', file_get_contents(base_path('app/Providers/AppServiceProvider.php')));
    }

    /** @return array<string, array{0: string, 1: string}> nama rute, potongan yang wajib ada di berkas kelas penangannya */
    public static function rute(): array
    {
        return [
            'halaman kelas' => ['classroom.show', 'AksesKelas::untuk('],
            'unduh dokumen pelajaran' => ['lesson.document', 'AksesKelas::untuk('],
            'unduh berkas tugas pelajaran' => ['lesson.task.download', 'AksesKelas::untuk('],
            'unduh kiriman tugas akhir' => ['submission.download', 'kursus.nilai-peserta'],
        ];
    }

    #[DataProvider('rute')]
    public function test_rute_isi_kelas_menunjuk_ke_penangan_yang_memeriksa_akses(string $nama, string $wajib): void
    {
        $rute = Route::getRoutes()->getByName($nama);
        $this->assertNotNull($rute, $nama);

        $penangan = explode('@', (string) $rute->getAction('uses'))[0];
        $this->assertTrue(class_exists($penangan), "{$nama}: penangan {$penangan}");

        $sumber = file_get_contents((new \ReflectionClass($penangan))->getFileName());
        $this->assertStringContainsString($wajib, $sumber, "{$nama}: {$penangan} wajib memuat {$wajib}");

        $middleware = $rute->gatherMiddleware();
        $this->assertContains('auth', $middleware, "{$nama} wajib di balik auth");
    }

    public function test_tautan_ke_panel_di_layout_dan_navbar_memakai_gate(): void
    {
        foreach ([
            'resources/views/layouts/classroom.blade.php',
            'resources/views/layouts/program.blade.php',
            'resources/views/components/frontend/navbar.blade.php',
            'resources/views/components/frontend/mobile-menu.blade.php',
        ] as $jalur) {
            $this->assertStringContainsString("'panel.masuk'", file_get_contents(base_path($jalur)), "{$jalur}: tautan panel memakai Gate panel.masuk");
        }

        $this->assertStringContainsString('Kewenangan::stafPanel(', file_get_contents(base_path('app/Http/Controllers/Auth/AuthenticatedSessionController.php')));
    }

    public function test_view_kelas_tidak_menurunkan_pratinjau_dari_peran(): void
    {
        $kode = $this->kodeTanpaKomentar('resources/views/livewire/classroom/show.blade.php');

        $this->assertStringContainsString('$canAccessPostTest = $allLessonsCompleted || $isPreviewMode;', $kode);
    }
}
