<?php

namespace Tests\Feature\Kewenangan;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * N5 (L-13b, usulan N26): tautan "Dasbor" di layout dan navbar serta alihan setelah login tidak lagi memakai
 * `hasRole(['admin', 'instructor'])`, tetapi Gate `panel.masuk` (= admin atau instruktur AKTIF). Perilaku akun aktif identik:
 * staf ke panel admin, peserta ke dasbor peserta.
 */
class TautanPanelGateTest extends TestCase
{
    use RefreshDatabase;
    use BangunDataKelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bangunDuniaKelas();
    }

    protected function tearDown(): void
    {
        $this->resetKeadaanLivewire();
        parent::tearDown();
    }

    public function test_alihan_setelah_masuk_staf_ke_panel_dan_peserta_ke_dasbor(): void
    {
        foreach (['pemilik' => 'admin.dashboard', 'instruktur_lain' => 'admin.dashboard', 'admin' => 'admin.dashboard', 'peserta_terdaftar' => 'dashboard'] as $pelaku => $rute) {
            $this->post('/logout');
            $this->app['auth']->forgetGuards();

            $this->post('/login', ['email' => $this->pelaku[$pelaku]->email, 'password' => 'password'])
                ->assertRedirect(route($rute, absolute: false));
        }
    }

    public function test_tautan_dasbor_di_layout_kelas_mengikuti_gate_panel(): void
    {
        $slug = $this->dunia['tayang']['kursus']->slug;
        $admin = route('admin.dashboard');
        $peserta = route('dashboard');

        foreach (['pemilik', 'instruktur_lain', 'admin'] as $pelaku) {
            $this->bukaKelas($this->pelaku[$pelaku], route('classroom.show', ['course' => $slug]))->assertOk()->assertSee('href="'.$admin.'"', false);
        }

        $halaman = $this->bukaKelas($this->pelaku['peserta_terdaftar'], route('classroom.show', ['course' => $slug]))->assertOk();
        $halaman->assertSee('href="'.$peserta.'"', false);
        $halaman->assertDontSee('href="'.$admin.'"', false);
    }

    public function test_tautan_dasbor_di_layout_program_dan_navbar_mengikuti_gate_panel(): void
    {
        $slug = $this->dunia['tayang']['kursus']->slug;
        $admin = route('admin.dashboard');

        foreach (['courses.show' => ['slug' => $slug], 'courses.index' => []] as $rute => $parameter) {
            $this->resetKeadaanLivewire();
            $this->bertindakSebagai($this->pelaku['pemilik']);
            $this->get(route($rute, $parameter))->assertOk()->assertSee('href="'.$admin.'"', false);

            $this->resetKeadaanLivewire();
            $this->bertindakSebagai($this->pelaku['peserta_terdaftar']);
            $this->get(route($rute, $parameter))->assertOk()->assertDontSee('href="'.$admin.'"', false);
        }
    }
}
