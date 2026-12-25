<?php

namespace Tests\Feature\Akun;

use App\Exceptions\AturanAkunDilanggar;
use App\Livewire\Admin\UserManager;
use App\Models\Course;
use App\Models\User;
use App\Services\PengelolaAkun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * L-13b (instruksi 3.3 dan butir 5.4): akun dinonaktifkan, bukan dihapus. Siapa menonaktifkan siapa, aturan diri sendiri dan
 * superadmin terakhir, data tetap utuh (termasuk sertifikat yang tetap terverifikasi di halaman publik), dan jejak log.
 */
class NonaktifkanAkunTest extends TestCase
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

    /** Peserta dengan SEMUA jenis data yang bisa berantai ke akunnya. @return array{peserta: User, kursus: Course} */
    private function pesertaBerdata(): array
    {
        $kursus = $this->makeCourse($this->pemilik, ['title' => 'Kursus Berdata', 'slug' => 'kursus-berdata', 'status' => 'published']);
        $peserta = $this->makeUser('student');
        $this->enroll($peserta, $kursus);
        $this->tambahTransaksi($kursus, $peserta, 'paid');
        $this->tambahTransaksi($kursus, $peserta, 'expired');
        $this->tambahSertifikat($kursus, $peserta);
        $pelajaran = $this->makeQuizLesson($kursus, 2);
        $this->tambahProgres($pelajaran, $peserta);

        return ['peserta' => $peserta, 'kursus' => $kursus];
    }

    // ------------------------------------------------------------------ siapa menonaktifkan siapa

    public function test_admin_menonaktifkan_peserta_dan_instruktur_dengan_pelaku_tercatat(): void
    {
        foreach ([$this->peserta, $this->tanpaPeran, $this->pemilik] as $target) {
            $this->panel($this->admin)->call('nonaktifkan', $target->id)->assertOk()
                ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'success' && str_contains($p['message'], 'Akun dinonaktifkan'));

            $segar = $target->fresh();
            $this->assertNotNull($segar->deactivated_at);
            $this->assertSame($this->admin->id, (int) $segar->deactivated_by);
            $this->assertSame($this->admin->id, $segar->penonaktif->id);
        }
    }

    public function test_superadmin_menonaktifkan_admin_dan_superadmin_lain_dan_peserta(): void
    {
        foreach ([$this->adminLain, $this->superadminLain, $this->peserta] as $target) {
            $this->panel($this->superadmin)->call('nonaktifkan', $target->id)->assertOk();

            $this->assertNotNull($target->fresh()->deactivated_at, 'superadmin menonaktifkan akun tingkat apa pun kecuali dirinya');
            $this->assertSame($this->superadmin->id, (int) $target->fresh()->deactivated_by);
        }
    }

    public function test_admin_tidak_bisa_menonaktifkan_admin_atau_superadmin_403_tanpa_efek(): void
    {
        $sebelum = $this->hitungBaris();

        foreach ([$this->adminLain, $this->superadminLain] as $target) {
            $this->panel($this->admin)->call('nonaktifkan', $target->id)->assertForbidden();
            $this->assertNull($target->fresh()->deactivated_at);
        }

        $this->assertSame($sebelum, $this->hitungBaris());
    }

    public function test_aktifkan_kembali_memulihkan_akun_dan_membersihkan_pelaku(): void
    {
        $this->panel($this->admin)->call('nonaktifkan', $this->peserta->id);
        $this->assertNotNull($this->peserta->fresh()->deactivated_at);

        $this->panel($this->admin)->call('aktifkan', $this->peserta->id)->assertDispatched('toast', fn (string $e, array $p) => str_contains($p['message'], 'diaktifkan kembali'));

        $segar = $this->peserta->fresh();
        $this->assertNull($segar->deactivated_at);
        $this->assertNull($segar->deactivated_by);
    }

    public function test_menonaktifkan_dan_mengaktifkan_berulang_idempoten_dan_tidak_menimpa_pelaku_pertama(): void
    {
        $this->panel($this->admin)->call('nonaktifkan', $this->peserta->id);
        $waktu = $this->peserta->fresh()->deactivated_at;

        // Superadmin menekan lagi (daftar sudah usang): info, bukan galat, dan penonaktif pertama tetap tercatat.
        $this->panel($this->superadmin)->call('nonaktifkan', $this->peserta->id)->assertOk()
            ->assertDispatched('toast', fn (string $e, array $p) => str_contains($p['message'], 'sudah nonaktif'));
        $this->assertSame($this->admin->id, (int) $this->peserta->fresh()->deactivated_by);
        $this->assertEquals($waktu, $this->peserta->fresh()->deactivated_at);

        $this->panel($this->admin)->call('aktifkan', $this->peserta->id);
        $this->panel($this->admin)->call('aktifkan', $this->peserta->id)->assertDispatched('toast', fn (string $e, array $p) => str_contains($p['message'], 'sudah aktif'));
        $this->assertNull($this->peserta->fresh()->deactivated_at);
    }

    // ------------------------------------------------------------------ diri sendiri dan superadmin terakhir

    public function test_tidak_ada_yang_bisa_menonaktifkan_dirinya_sendiri_pesan_jelas_tanpa_efek(): void
    {
        $sebelum = $this->hitungBaris();

        // Superadmin lolos kebijakan atas dirinya (tingkat superadmin boleh dinonaktifkan superadmin), lalu ditolak aturan layanan.
        $this->panel($this->superadmin)->call('nonaktifkan', $this->superadmin->id)->assertOk()
            ->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'error' && $p['message'] === 'Akun Anda sendiri tidak dapat dinonaktifkan.');

        $this->assertNull($this->superadmin->fresh()->deactivated_at);
        $this->assertSame($sebelum, $this->hitungBaris());

        // Admin dan semua yang lain: 403 sejak kebijakan (akun admin bukan target admin).
        $this->panel($this->admin)->call('nonaktifkan', $this->admin->id)->assertForbidden();
        $this->assertNull($this->admin->fresh()->deactivated_at);
    }

    public function test_layanan_menolak_diri_sendiri_meski_kebijakan_dilonggarkan(): void
    {
        // Bukti lapisan kedua: bila kebijakan suatu hari dilonggarkan (Gate::before meloloskan semuanya), layanan tetap menolak.
        Gate::before(fn () => true);

        foreach (['nonaktifkan' => 'Akun Anda sendiri tidak dapat dinonaktifkan.', 'cabutSuperadmin' => 'Anda tidak dapat mencabut peran superadmin Anda sendiri.'] as $metode => $pesan) {
            try {
                app(PengelolaAkun::class)->{$metode}($this->superadmin, $this->superadmin);
                $this->fail("{$metode} atas diri sendiri harus ditolak");
            } catch (AturanAkunDilanggar $e) {
                $this->assertSame($pesan, $e->getMessage());
            }
        }

        foreach (['perbarui' => [['name' => 'X']], 'tetapkanPeran' => ['student']] as $metode => $argumen) {
            try {
                app(PengelolaAkun::class)->{$metode}($this->admin, $this->admin, ...$argumen);
                $this->fail("{$metode} atas diri sendiri harus ditolak");
            } catch (AturanAkunDilanggar $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }

        $this->assertNull($this->superadmin->fresh()->deactivated_at);
        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->superadmin));
        $this->assertSame(['admin'], $this->peranTersimpan($this->admin));
    }

    public function test_superadmin_terakhir_tidak_bisa_dinonaktifkan_atau_dicabut_siapa_pun(): void
    {
        // Hanya SATU superadmin aktif yang tersisa.
        $this->nonaktifkanLangsung($this->superadminLain);
        $sebelum = $this->hitungBaris();

        // (1) Dirinya sendiri: pesan.
        $this->panel($this->superadmin)->call('nonaktifkan', $this->superadmin->id)->assertDispatched('toast', fn (string $e, array $p) => $p['type'] === 'error');
        $this->panel($this->superadmin)->call('cabutSuperadmin', $this->superadmin->id)
            ->assertDispatched('toast', fn (string $e, array $p) => $p['message'] === 'Anda tidak dapat mencabut peran superadmin Anda sendiri.');

        // (2) Pihak lain tanpa kewenangan: 403.
        $this->panel($this->admin)->call('nonaktifkan', $this->superadmin->id)->assertForbidden();
        $this->panel($this->admin)->call('cabutSuperadmin', $this->superadmin->id)->assertForbidden();

        foreach ([$this->lain, $this->peserta] as $pelaku) {
            $this->panel($pelaku)->assertForbidden(); // tidak sampai ke aksi: penjaga kelas menolak sejak muat awal
        }

        $this->assertSame($sebelum, $this->hitungBaris());
        $this->assertNull($this->superadmin->fresh()->deactivated_at);
        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->superadmin));
    }

    public function test_aturan_superadmin_terakhir_di_layanan_berdiri_sendiri_meski_kebijakan_dilonggarkan(): void
    {
        // Lapisan kedua: secara normal hanya superadmin AKTIF yang bisa bertindak atas superadmin lain, jadi "terakhir" tak tercapai.
        // Dengan kebijakan dilonggarkan (admin biasa meloloskan Gate), layanan tetap menjaga superadmin tunggal.
        $this->nonaktifkanLangsung($this->superadminLain);
        Gate::before(fn () => true);

        try {
            app(PengelolaAkun::class)->nonaktifkan($this->admin, $this->superadmin);
            $this->fail('menonaktifkan superadmin terakhir harus ditolak');
        } catch (AturanAkunDilanggar $e) {
            $this->assertStringContainsString('Superadmin terakhir tidak dapat dinonaktifkan', $e->getMessage());
        }

        $this->assertNull($this->superadmin->fresh()->deactivated_at);
    }

    public function test_aturan_superadmin_terakhir_pada_pencabutan_di_layanan(): void
    {
        $this->nonaktifkanLangsung($this->superadminLain);
        Gate::before(fn () => true);

        try {
            app(PengelolaAkun::class)->cabutSuperadmin($this->admin, $this->superadmin);
            $this->fail('pencabutan superadmin terakhir harus ditolak');
        } catch (AturanAkunDilanggar $e) {
            $this->assertStringContainsString('Superadmin terakhir tidak dapat dicabut', $e->getMessage());
        }

        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($this->superadmin));
    }

    public function test_dua_superadmin_saling_menonaktifkan_berurutan_hanya_satu_yang_berhasil(): void
    {
        // A menonaktifkan B; sesudahnya B (model basi di tangan penelepon, seolah permintaannya sudah berjalan) mencoba menonaktifkan A.
        // Pelaku dimuat ulang di dalam transaksi: B kini nonaktif, jadi ditolak 403 dan A tetap aktif (selalu tersisa satu superadmin).
        $a = $this->superadmin;
        $b = $this->superadminLain;
        $basiB = User::find($b->id);

        app(PengelolaAkun::class)->nonaktifkan($a, $b);
        $this->assertNotNull($b->fresh()->deactivated_at);

        try {
            app(PengelolaAkun::class)->nonaktifkan($basiB, $a);
            $this->fail('superadmin yang sudah dinonaktifkan tidak boleh bertindak');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            // 403
        }

        $this->assertNull($a->fresh()->deactivated_at);
        $this->assertSame(['admin', 'superadmin'], $this->peranTersimpan($a));
    }

    public function test_pelaku_yang_perannya_dicabut_sesaat_sebelumnya_ditolak_di_dalam_layanan(): void
    {
        $basi = User::find($this->admin->id);
        $basi->load('roles'); // keputusan Gate dari data basi akan lolos
        $this->assertTrue(Gate::forUser($basi)->allows('akun.nonaktifkan', $this->peserta));

        $this->gantiPeran($this->admin, 'student');

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(PengelolaAkun::class)->nonaktifkan($basi, $this->peserta);
    }

    // ------------------------------------------------------------------ data tetap utuh

    public function test_data_akun_tetap_utuh_dan_sertifikat_tetap_terverifikasi_di_halaman_publik(): void
    {
        ['peserta' => $peserta, 'kursus' => $kursus] = $this->pesertaBerdata();
        $sertifikat = $peserta->certificates()->firstOrFail();
        $sebelum = $this->hitungBaris();

        $this->panel($this->admin)->call('nonaktifkan', $peserta->id)->assertOk();

        $this->assertSame($sebelum, $this->hitungBaris(), 'tidak ada baris tabel mana pun yang hilang atau bertambah');
        $this->assertSame(1, $peserta->enrollments()->count());
        $this->assertSame(2, \App\Models\Transaction::where('user_id', $peserta->id)->count());
        $this->assertSame(1, $peserta->certificates()->count());

        // Sertifikat tetap terverifikasi untuk publik (tamu).
        $this->bertindakSebagai(null)->get(route('certificate.validate', $sertifikat->uuid))->assertOk()->assertSee('Kursus Berdata');
        $this->assertTrue(Course::whereKey($kursus->id)->exists());
    }

    public function test_menonaktifkan_instruktur_tidak_menghapus_kursus_transaksi_dan_enrollment_nya(): void
    {
        ['peserta' => $peserta, 'kursus' => $kursus] = $this->pesertaBerdata();
        $sebelum = $this->hitungBaris();

        $this->panel($this->admin)->call('nonaktifkan', $this->pemilik->id)->assertOk();

        $this->assertSame($sebelum, $this->hitungBaris(), 'berbeda dengan hapus akun lama: semua kursus, transaksi, dan enrollment tetap');
        $this->assertSame($this->pemilik->id, (int) $kursus->fresh()->instructor_id);
        $this->assertSame('published', $kursus->fresh()->status);
        $this->assertSame(1, $kursus->enrollments()->count());
    }

    public function test_pengguna_yang_menonaktifkan_dihapus_maka_deactivated_by_menjadi_null_dan_status_tetap(): void
    {
        $this->panel($this->admin)->call('nonaktifkan', $this->peserta->id);
        $waktu = $this->peserta->fresh()->deactivated_at;

        DB::table('model_has_roles')->where('model_id', $this->admin->id)->delete();
        DB::table('users')->where('id', $this->admin->id)->delete();

        $segar = $this->peserta->fresh();
        $this->assertNull($segar->deactivated_by, 'FK nullOnDelete: hanya identitas pelaku yang hilang');
        $this->assertEquals($waktu, $segar->deactivated_at, 'akun tetap nonaktif');
    }

    // ------------------------------------------------------------------ jejak log

    public function test_log_peristiwa_akun_memuat_id_saja_tanpa_email_nama_atau_token(): void
    {
        $log = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$log) {
            $log[] = [$e->message, $e->context];
        });

        $this->panel($this->admin)->call('nonaktifkan', $this->peserta->id);
        $this->panel($this->admin)->call('aktifkan', $this->peserta->id);
        $this->panel($this->superadmin)->call('jadikanSuperadmin', $this->adminLain->id);
        $this->panel($this->superadmin)->call('cabutSuperadmin', $this->adminLain->id);

        $pesan = array_column($log, 0);
        foreach (['user.deactivated', 'user.reactivated', 'user.superadmin_granted', 'user.superadmin_revoked'] as $peristiwa) {
            $this->assertContains($peristiwa, $pesan, "log {$peristiwa}");
        }

        $diri = collect($log)->first(fn ($l) => $l[0] === 'user.deactivated');
        $this->assertSame(['pelaku' => $this->admin->id, 'target' => $this->peserta->id], $diri[1]);

        $semua = json_encode($log);
        foreach ([$this->peserta->email, $this->peserta->name, $this->admin->email, $this->adminLain->email] as $rahasia) {
            $this->assertStringNotContainsString($rahasia, $semua, 'log tidak memuat data pribadi');
        }
    }

    // ------------------------------------------------------------------ daftar pengguna

    public function test_daftar_menandai_akun_nonaktif_dan_penyaring_status_dan_peran_bekerja(): void
    {
        $this->panel($this->admin)->call('nonaktifkan', $this->peserta->id);

        $c = $this->panel($this->admin);
        $c->assertSeeHtml('data-status-akun="nonaktif"')->assertSee('Nonaktif');

        $c->set('statusFilter', 'nonaktif')->assertSee($this->peserta->email)->assertDontSee($this->tanpaPeran->email);
        $c->set('statusFilter', 'aktif')->assertDontSee($this->peserta->email)->assertSee($this->tanpaPeran->email);
        $c->set('statusFilter', '')->assertSee($this->peserta->email)->assertSee($this->tanpaPeran->email);

        // Penyaring peran: "Admin" = admin biasa (tanpa superadmin); Superadmin hanya superadmin; nilai sampah tidak melempar.
        $c->set('statusFilter', '')->set('roleFilter', 'admin')->assertSee($this->adminLain->email)->assertDontSee($this->superadminLain->email);
        $c->set('roleFilter', 'superadmin')->assertSee($this->superadminLain->email)->assertDontSee($this->adminLain->email);
        $c->set('roleFilter', 'tidak-ada-peran-ini')->assertOk();
    }

    public function test_baris_diri_sendiri_tanpa_tombol_dan_tombol_per_baris_mengikuti_kewenangan(): void
    {
        $this->nonaktifkanLangsung($this->superadminLain);

        $html = $this->panel($this->admin)->html();
        $this->assertStringContainsString('data-akun-anda', $html, 'baris sendiri diberi label "Anda"');

        // Admin biasa: tombol nonaktifkan untuk peserta, tetapi TIDAK untuk akun admin dan superadmin.
        $this->assertStringContainsString("wire:click=\"nonaktifkan({$this->peserta->id})\"", $html);
        $this->assertStringNotContainsString("wire:click=\"nonaktifkan({$this->adminLain->id})\"", $html);
        $this->assertStringNotContainsString("wire:click=\"nonaktifkan({$this->superadmin->id})\"", $html);
        $this->assertStringNotContainsString("wire:click=\"edit({$this->adminLain->id})\"", $html);
        $this->assertStringNotContainsString('jadikanSuperadmin', $html);
        $this->assertStringNotContainsString('wire:click="delete(', $html, 'tombol hapus tidak ada lagi');

        // Superadmin: bisa nonaktifkan admin, aktifkan kembali superadmin nonaktif, jadikan/cabut superadmin; tidak ada tombol di baris sendiri.
        $html = $this->panel($this->superadmin)->html();
        $this->assertStringContainsString("wire:click=\"nonaktifkan({$this->adminLain->id})\"", $html);
        $this->assertStringContainsString("wire:click=\"aktifkan({$this->superadminLain->id})\"", $html);
        $this->assertStringContainsString("wire:click=\"jadikanSuperadmin({$this->adminLain->id})\"", $html);
        $this->assertStringContainsString("wire:click=\"cabutSuperadmin({$this->superadminLain->id})\"", $html);
        $this->assertStringNotContainsString("wire:click=\"nonaktifkan({$this->superadmin->id})\"", $html);
        $this->assertStringNotContainsString("wire:click=\"edit({$this->superadmin->id})\"", $html);
    }

    public function test_konfirmasi_nonaktifkan_instruktur_menyebut_jumlah_kursus_yang_tetap_tayang(): void
    {
        $html = $this->panel($this->admin)->html();

        $this->assertStringContainsString('1 kursus miliknya (tetap tayang; pindahkan instrukturnya di menu Kursus)', html_entity_decode($html));
    }
}
