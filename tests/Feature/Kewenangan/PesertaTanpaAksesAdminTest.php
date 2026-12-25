<?php

namespace Tests\Feature\Kewenangan;

use App\Models\Category;
use App\Models\Course;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Component;
use Livewire\Livewire;
use ReflectionClass;
use Tests\TestCase;

/**
 * L-13a (instruksi L-13 butir 3.6 dan 5): peserta TIDAK berubah, dan wajib 403 di setiap rute /admin/* dan setiap komponen Livewire
 * admin, termasuk lewat /livewire/update langsung. Daftar rute dan komponen ditemukan SECARA DINAMIS (Route::getRoutes() dan
 * app/Livewire/Admin), sehingga rute atau komponen admin baru otomatis ikut diuji.
 */
class PesertaTanpaAksesAdminTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKewenangan;

    private Lesson $pelajaran;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAktor();
        $this->pelajaran = $this->makeQuizLesson($this->kursus, 1);
    }

    /** @return array<string, mixed> parameter rute berdasarkan namanya; gagal bila ada parameter baru yang tidak dikenal. */
    private function parameterUntuk(\Illuminate\Routing\Route $rute): array
    {
        $nilai = [];

        foreach ($rute->parameterNames() as $nama) {
            $nilai[$nama] = match ($nama) {
                'course' => $this->kursus,
                'lesson' => $this->pelajaran,
                'user' => $this->peserta,
                'outbox' => 1,
                default => $this->fail("Parameter rute {$nama} di {$rute->getName()} belum dikenal PesertaTanpaAksesAdminTest: tambahkan."),
            };
        }

        return $nilai;
    }

    /** @return list<\Illuminate\Routing\Route> */
    private function ruteAdmin(): array
    {
        $hasil = [];

        foreach (Route::getRoutes() as $rute) {
            if (str_starts_with((string) $rute->getName(), 'admin.') && in_array('GET', $rute->methods(), true)) {
                $hasil[] = $rute;
            }
        }

        return $hasil;
    }

    public function test_setiap_rute_admin_403_bagi_peserta_dan_dialihkan_bagi_tamu(): void
    {
        $rute = $this->ruteAdmin();
        $this->assertGreaterThanOrEqual(24, count($rute), 'semua rute admin ditemukan secara dinamis');

        // Tamu dulu: Livewire mengganti Redirector kontainer setelah komponen pertama dirender (artefak uji, bukan perilaku produksi).
        foreach ($rute as $r) {
            $this->bertindakSebagai(null)->get(route($r->getName(), $this->parameterUntuk($r)))
                ->assertRedirect(null, "tamu di {$r->getName()}");
        }

        foreach ($rute as $r) {
            $this->bertindakSebagai($this->peserta)->get(route($r->getName(), $this->parameterUntuk($r)))
                ->assertForbidden("peserta di {$r->getName()}");
        }
    }

    /** @return list<class-string<Component>> setiap komponen konkret di App\Livewire\Admin (rekursif) */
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

    private function parameterMount(string $kelas): array
    {
        $parameter = [];

        if (! method_exists($kelas, 'mount')) {
            return $parameter;
        }

        foreach ((new ReflectionClass($kelas))->getMethod('mount')->getParameters() as $p) {
            $parameter[$p->getName()] = match ($p->getName()) {
                'course' => $this->kursus,
                'lesson' => $this->pelajaran,
                'outbox' => 1,
                default => $this->fail("Parameter mount {$p->getName()} di {$kelas} belum dikenal: tambahkan."),
            };
        }

        return $parameter;
    }

    public function test_setiap_komponen_livewire_admin_ditolak_403_saat_dimuat_peserta(): void
    {
        $komponen = $this->komponenAdmin();
        $this->assertGreaterThanOrEqual(25, count($komponen), 'semua komponen admin ditemukan secara dinamis');

        foreach ($komponen as $kelas) {
            Livewire::actingAs($this->peserta)->test($kelas, $this->parameterMount($kelas))->assertForbidden();
        }
    }

    public function test_setiap_komponen_livewire_admin_ditolak_403_pada_snapshot_admin_yang_dipegang_peserta(): void
    {
        foreach ($this->komponenAdmin() as $kelas) {
            // Komponen yang butuh baris database (rincian outbox) tidak bisa dimuat admin tanpa data: dilewati di sini, sudah
            // tercakup pemuatan langsung di atas dan tes FMS-nya sendiri.
            if (str_ends_with($kelas, 'FmsOutboxDetail')) {
                continue;
            }

            $komponen = Livewire::actingAs($this->admin)->test($kelas, $this->parameterMount($kelas));
            $this->bertindakSebagai($this->peserta);

            $this->assertSame(403, $this->statusOf(fn () => $komponen->call('$refresh')), "{$kelas} pada snapshot admin yang dipegang peserta");
        }
    }

    public function test_replay_snapshot_admin_ke_livewire_update_nyata_ditolak_403_tanpa_efek_samping(): void
    {
        $kategori = Category::factory()->create();
        $kursusKosong = $this->makeCourse($this->pemilik, ['title' => 'Kursus Replay', 'slug' => 'kursus-replay']);

        // [rute, parameter rute, nama komponen, metode, parameter metode]
        $skenario = [
            ['admin.categories.index', [], 'admin.category-manager', 'delete', [$kategori->id]],
            ['admin.courses.index', [], 'admin.course-manager', 'delete', [$kursusKosong->id]],
            ['admin.courses.index', [], 'admin.course-manager', 'toggleStatus', [$kursusKosong->id]],
            ['admin.courses.grades', ['course' => $this->kursus], 'admin.course-grade-viewer', 'recalculateAll', []],
            ['admin.courses.curriculum', ['course' => $this->kursus], 'admin.course-curriculum', 'deleteModule', [$this->pelajaran->module_id]],
            ['admin.dashboard', [], 'admin.dashboard', '$refresh', []],
            ['admin.users.index', [], 'admin.user-manager', '$refresh', []],
            ['admin.promo-codes.index', [], 'admin.promo-code-manager', '$refresh', []],
            ['admin.transactions.index', [], 'admin.transaction-manager', '$refresh', []],
        ];

        $sebelum = $this->hitungBaris();

        foreach ($skenario as [$rute, $parameter, $nama, $metode, $argumen]) {
            $snapshot = $this->snapshotDariHalaman($this->admin, $rute, $parameter, $nama);

            $this->kirimLivewire($this->peserta, $snapshot, $metode, $argumen)->assertForbidden("{$nama}::{$metode} oleh peserta");
        }

        $this->assertSame($sebelum, $this->hitungBaris(), 'tidak ada baris yang berubah oleh replay peserta');
        $this->assertTrue(Category::whereKey($kategori->id)->exists());
        $this->assertTrue(Course::whereKey($kursusKosong->id)->exists());
    }

    public function test_dasbor_peserta_pemegang_snapshot_tidak_mendapat_tampilan_admin_atau_pendapatan(): void
    {
        $this->tambahTransaksi($this->kursus, $this->peserta, 'paid');
        $snapshot = $this->snapshotDariHalaman($this->admin, 'admin.dashboard', [], 'admin.dashboard');

        $respons = $this->kirimLivewire($this->peserta, $snapshot, '$refresh');

        $respons->assertForbidden();
        $this->assertStringNotContainsString('Total Pemasukan', $respons->getContent());
    }

    public function test_peserta_tetap_bisa_memakai_dasbor_kelas_dan_profil_sendiri(): void
    {
        $terbit = $this->makeCourse($this->pemilik, ['title' => 'Kursus Terbit Peserta', 'slug' => 'kursus-terbit-peserta']);
        $this->makeQuizLesson($terbit, 1);
        $this->enroll($this->peserta, $terbit);

        $this->bertindakSebagai($this->peserta);

        $this->get(route('dashboard'))->assertOk();
        $this->get(route('profile.edit'))->assertOk();
        $this->get(route('classroom.show', ['course' => $terbit->slug]))->assertSuccessful();
    }

    public function test_peserta_tanpa_peran_apa_pun_juga_ditolak_di_rute_admin(): void
    {
        $tanpaPeran = \App\Models\User::factory()->create();

        $this->bertindakSebagai($tanpaPeran)->get(route('admin.dashboard'))->assertForbidden();
        $this->bertindakSebagai($tanpaPeran)->get(route('admin.categories.index'))->assertForbidden();
        $this->bertindakSebagai($tanpaPeran)->get(route('admin.courses.index'))->assertForbidden();
    }
}
