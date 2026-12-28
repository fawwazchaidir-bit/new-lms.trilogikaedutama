<?php

namespace Tests\Feature\Akun;

use App\Livewire\Admin\UserManager;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-13b (keputusan U4 dan U5, instruksi 3.3 dan butir 5.6): tidak seorang pun menghapus permanen akun di aplikasi. Hapus akun adalah
 * hapus permanen berantai (FK cascade, tidak diubah: U6), jadi jalurnya ditutup di SERVER: UserManager::delete (aksi lama yang bisa
 * dipanggil klien), DELETE /profile (hapus akun mandiri), dan Admin\UserController (kode mati). Baris users dan semua data berantainya
 * tetap.
 */
class HapusPermanenDihilangkanTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
    }

    /** Data berantai yang dulu ikut terhapus: transaksi, kode transaksi, enrollment, sertifikat, progres, kursus. */
    private function beriData(): void
    {
        $kursus = $this->makeCourse($this->pemilik, ['title' => 'Kursus Berantai', 'slug' => 'kursus-berantai', 'status' => 'published']);
        $this->enroll($this->peserta, $kursus);
        $this->tambahTransaksi($kursus, $this->peserta, 'paid');
        $this->tambahSertifikat($kursus, $this->peserta);
        $this->tambahProgres($this->makeQuizLesson($kursus, 1), $this->peserta);
    }

    // ------------------------------------------------------------------ UserManager::delete

    public static function pelakuPanel(): array
    {
        return ['admin' => ['admin'], 'superadmin' => ['superadmin']];
    }

    #[DataProvider('pelakuPanel')]
    public function test_aksi_hapus_lama_tidak_menghapus_baris_users_atau_data_berantainya_untuk_siapa_pun(string $kunciPelaku): void
    {
        $this->beriData();
        $pelaku = $this->aktorAkun($kunciPelaku);
        $sebelum = $this->hitungBaris();

        // Semua jenis target: peserta berdata, instruktur pemilik kursus, tanpa peran, admin, superadmin, dan diri sendiri.
        foreach ([$this->peserta, $this->pemilik, $this->tanpaPeran, $this->adminLain, $this->superadminLain, $pelaku] as $target) {
            Livewire::actingAs($pelaku)->test(UserManager::class)->call('delete', $target->id)->assertOk()
                ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'error' && str_contains($p['message'], 'Akun tidak dapat dihapus. Gunakan Nonaktifkan'));

            $this->assertTrue(User::whereKey($target->id)->exists(), 'baris users tetap');
        }

        $this->assertSame($sebelum, $this->hitungBaris(), 'tidak ada baris tabel mana pun yang hilang (kursus, transaksi, enrollment, sertifikat)');
    }

    public function test_aksi_hapus_lama_lewat_http_nyata_tidak_menghapus_dan_nonadmin_403(): void
    {
        $this->beriData();
        $snapshot = $this->snapshotDariHalaman($this->superadmin, 'admin.users.index', [], 'admin.user-manager');
        $sebelum = $this->hitungBaris();

        foreach ([$this->admin, $this->superadmin] as $pelaku) {
            foreach ([$this->peserta->id, $this->pemilik->id, (string) $pelaku->id, 99999, 'abc', [1]] as $id) {
                $this->kirimLivewire($pelaku, $snapshot, 'delete', [$id])->assertOk();
            }
        }

        foreach ([$this->peserta, $this->lain, $this->pemilik] as $pelaku) {
            $this->kirimLivewire($pelaku, $snapshot, 'delete', [$this->peserta->id])->assertForbidden();
        }

        // Admin nonaktif: sesinya diputus (jawaban Livewire berisi efek redirect ke halaman masuk), aksinya tidak berjalan.
        $this->kirimLivewire($this->adminNonaktif, $snapshot, 'delete', [$this->peserta->id])->assertOk()
            ->assertJsonPath('components.0.effects.redirect', route('login'));

        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public function test_tidak_ada_lagi_metode_atau_tombol_hapus_di_tampilan_daftar(): void
    {
        $html = Livewire::actingAs($this->superadmin)->test(UserManager::class)->html();

        $this->assertStringNotContainsString('wire:click="delete(', $html);
        $this->assertStringNotContainsString('Are you sure you want to delete', $html);
        $this->assertStringContainsString('Nonaktifkan', $html);
    }

    // ------------------------------------------------------------------ DELETE /profile

    /** @return array<string, array{0: string}> */
    public static function semuaPeran(): array
    {
        return array_combine(
            ['peserta', 'tanpa_peran', 'instruktur', 'admin', 'superadmin'],
            array_map(fn ($k) => [$k], ['peserta', 'tanpa_peran', 'instruktur', 'admin', 'superadmin']),
        );
    }

    private function akunPeran(string $kunci): User
    {
        return match ($kunci) {
            'peserta' => $this->peserta,
            'tanpa_peran' => $this->tanpaPeran,
            'instruktur' => $this->pemilik,
            'admin' => $this->admin,
            'superadmin' => $this->superadmin,
        };
    }

    #[DataProvider('semuaPeran')]
    public function test_hapus_akun_mandiri_403_untuk_semua_peran_sebelum_validasi_kata_sandi_tanpa_efek(string $kunci): void
    {
        $this->beriData();
        $akun = $this->akunPeran($kunci);
        $sebelum = $this->hitungBaris();

        foreach (['password', 'salah-total', ''] as $kataSandi) {
            $this->bertindakSebagai($akun)->delete('/profile', ['password' => $kataSandi])->assertForbidden()->assertSessionHasNoErrors();
        }

        $this->assertTrue(User::whereKey($akun->id)->exists());
        $this->assertAuthenticatedAs($akun, 'web');
        $this->assertSame($sebelum, $this->hitungBaris(), 'tidak ada transaksi, enrollment, sertifikat, atau kursus yang hilang');
    }

    public function test_hapus_akun_mandiri_oleh_tamu_dialihkan_ke_halaman_masuk(): void
    {
        $this->bertindakSebagai(null)->delete('/profile', ['password' => 'password'])->assertRedirect(route('login'));
    }

    #[DataProvider('semuaPeran')]
    public function test_profil_tanpa_tombol_atau_modal_hapus_akun_dan_dengan_penjelasan_serta_tautan_bantuan(string $kunci): void
    {
        $this->bertindakSebagai($this->akunPeran($kunci))->get('/profile')->assertOk()
            ->assertDontSee('Hapus Akun Saya')->assertDontSee('Hapus Akun Permanen')->assertDontSee('HAPUS AKUN')->assertDontSee('Zona Bahaya')
            ->assertDontSeeHtml('showDeleteModal')->assertDontSeeHtml('profile.destroy')->assertDontSeeHtml('name="_method" value="delete"')
            ->assertSeeHtml('data-profil-akun-staf')
            ->assertSee('Akun ini tidak dapat dihapus sendiri. Hubungi admin')
            ->assertSee('penghapusan data pribadi')
            ->assertSee(route('help-center.index'));
    }

    // ------------------------------------------------------------------ kode mati

    public function test_admin_user_controller_tidak_ada_dan_tidak_ada_rute_yang_menunjuk_ke_hapus_akun(): void
    {
        // Berkas, bukan class_exists(): classmap composer yang sudah dibuat (vendor bersama) masih mengingat kelas lama.
        $this->assertFileDoesNotExist(app_path('Http/Controllers/Admin/UserController.php'), 'kode mati penghapus akun dihapus');

        foreach (Route::getRoutes() as $rute) {
            $this->assertStringNotContainsString('Admin\\UserController', (string) $rute->getActionName(), "rute {$rute->uri()} tidak menunjuk Admin\\UserController");
        }

        foreach (['admin/users/index', 'admin/users/create', 'admin/users/edit'] as $view) {
            $this->assertFileDoesNotExist(resource_path("views/{$view}.blade.php"), 'view yatim dihapus');
        }

        $this->assertFileDoesNotExist(resource_path('views/profile/partials/delete-user-form.blade.php'));
    }

    public function test_tidak_ada_rute_http_yang_menghapus_baris_users(): void
    {
        // (a) Rute DELETE yang menyangkut pengguna/profil/akun hanya `profile` (penolak 403, N12). Rute baru yang bisa menghapus akun
        // (mis. closure di routes/web.php) harus lolos tinjauan U4 lebih dulu, jadi tes ini sengaja pecah.
        $deleteTerkait = [];
        foreach (Route::getRoutes() as $rute) {
            if (in_array('DELETE', $rute->methods(), true) && preg_match('#(^|/)(\{?users?\}?|profile|akun|pengguna|account)(/|$)#i', $rute->uri()) === 1) {
                $deleteTerkait[] = $rute->uri();
            }
        }
        $this->assertSame(['profile'], $deleteTerkait, 'satu-satunya rute DELETE terkait akun adalah /profile');

        // (b) Perilaku: apa pun metodenya, rute pengguna lama tidak menghapus baris untuk peran mana pun.
        $this->beriData();
        $sebelum = $this->hitungBaris();

        foreach ([$this->admin, $this->superadmin, $this->peserta, $this->pemilik] as $pelaku) {
            foreach ([$this->peserta, $this->pemilik, $this->adminLain, $this->superadminLain, $pelaku] as $target) {
                foreach (["/admin/users/{$target->id}", '/admin/users', "/admin/users/{$target->id}/edit"] as $alamat) {
                    foreach (['delete', 'post', 'put', 'patch'] as $metode) {
                        $this->bertindakSebagai($pelaku)->{$metode}($alamat);
                        $this->assertTrue(User::whereKey($target->id)->exists(), "{$metode} {$alamat} oleh #{$pelaku->id} tidak boleh menghapus baris users");
                    }
                }
            }
        }

        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public function test_tidak_ada_kode_aplikasi_yang_menghapus_baris_users_selain_pangkas_akun_tamu_konsol(): void
    {
        // Daftar putih dengan alasan: (1) App\Support\HapusAkunAman (L-18b, keputusan U1 sampai U3): panel admin, hanya akun tanpa riwayat,
        // di dalam kunci DB, dengan email diketik ulang (HapusAkunAmanTest). (2) users:prune-guest (konsol, dry-run bawaan, butuh --force dan konfirmasi) hanya menghapus akun
        // tamu yang tidak pernah dipakai dan tanpa enrollment/transaksi bernilai (usulan N20). Tidak dipanggil dari web.
        $putih = ['app/Console/Commands/PruneGuestUsers.php', 'app/Support/HapusAkunAman.php'];
        $pola = [
            '/\$(?:user|akun|target|pengguna|student|instruktur)\s*->\s*(?:delete|forceDelete)\s*\(/i',
            '/\bUser::[^;]*->\s*(?:delete|forceDelete)\s*\(/i',
            '/\bUser::\s*destroy\s*\(/i',
            '/(?:auth\(\)|Auth::|request\(\)|\$request)\s*(?:->|::)\s*user\(\)\s*->\s*(?:delete|forceDelete)\s*\(/i',
            "/table\\(\\s*['\"]users['\"]\\s*\\)[^;]*->\\s*delete\\s*\\(/i",
        ];

        $ditemukan = [];

        // app/ dan routes/ (closure rute yang memanggil ->delete() pada pengguna sama berbahayanya dengan kontroler).
        $berkasKode = [];
        foreach (['app', 'routes'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $berkas) {
                $berkasKode[] = $berkas;
            }
        }

        foreach ($berkasKode as $berkas) {
            if ($berkas->getExtension() !== 'php') {
                continue;
            }

            $relatif = str_replace(base_path().'/', '', $berkas->getPathname());
            $isi = file_get_contents($berkas->getPathname());
            // Komentar dibuang: yang dicari adalah kode yang berjalan.
            $kode = '';
            foreach (token_get_all($isi) as $token) {
                $kode .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
            }

            foreach ($pola as $regex) {
                if (preg_match($regex, $kode) === 1 && ! in_array($relatif, $putih, true)) {
                    $ditemukan[] = "{$relatif} cocok {$regex}";
                }
            }
        }

        $this->assertSame([], $ditemukan, 'penghapus baris users tak terdaftar di app/ atau routes/');
        foreach ($putih as $jalur) {
            $this->assertStringContainsString('->delete()', (string) file_get_contents(base_path($jalur)), 'daftar putih masih relevan (bukan entri basi)');
        }
    }

    public function test_kursus_dan_akun_instruktur_tetap_ada_walau_semua_jalur_hapus_dicoba(): void
    {
        $this->beriData();
        $kursusId = Course::where('slug', 'kursus-berantai')->value('id');

        Livewire::actingAs($this->superadmin)->test(UserManager::class)->call('delete', $this->pemilik->id);
        $this->bertindakSebagai($this->pemilik)->delete('/profile', ['password' => 'password'])->assertForbidden();

        $this->assertTrue(Course::whereKey($kursusId)->exists(), 'kursus milik instruktur tidak ikut hilang');
        $this->assertTrue(User::whereKey($this->pemilik->id)->exists());
    }
}
