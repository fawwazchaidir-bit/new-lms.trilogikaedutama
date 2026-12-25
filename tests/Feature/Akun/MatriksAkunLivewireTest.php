<?php

namespace Tests\Feature\Akun;

use App\Livewire\Admin\UserManager;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-13b (instruksi L-13 butir 5.1 dan 5.4): matriks baris akun lewat AKSI NYATA di UserManager, setiap aktor x target x aksi.
 *
 * Diizinkan = ada efek di basis data. Ditolak = 403, tanpa efek apa pun (baris semua tabel dan sidik akun target identik). Modal
 * dibuka lebih dulu oleh superadmin (pemuat sah), lalu pengguna uji mengambil alih komponennya: snapshot Livewire tidak kedaluwarsa
 * dan tidak terikat pengguna, jadi inilah yang bisa dilakukan klien jahat yang memegang snapshot. Karena itu tiap aksi diuji di
 * SETIAP permintaan, bukan hanya saat modal dibuka.
 *
 * Kelas kewenangan diambil dari UserPolicyTest::MATRIKS (satu tabel untuk dua tes). Yang diputuskan layanan, bukan kebijakan
 * (diri sendiri, superadmin terakhir), ada di NonaktifkanAkunTest dan SuperadminPeranTest.
 */
class MatriksAkunLivewireTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    private const AKSI = ['edit', 'simpan_nama', 'simpan_peran', 'nonaktifkan', 'aktifkan', 'jadikan_sa', 'cabut_sa'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function kasus(): array
    {
        $hasil = [];

        foreach (self::AKSI as $aksi) {
            foreach (self::AKTOR_AKUN as $aktor) {
                foreach (self::TARGET_AKUN as $target) {
                    if ($aktor === 'tamu' && $target === 'diri') {
                        continue;
                    }

                    // Modal akun superadmin tidak bisa dibuka siapa pun (tidak ada pemuat sah): aksi simpan tidak punya keadaan awal.
                    if (in_array($aksi, ['simpan_nama', 'simpan_peran'], true) && ($target === 'superadmin' || ($target === 'diri' && in_array($aktor, ['superadmin', 'superadmin_nonaktif'], true)))) {
                        continue;
                    }

                    // Diri sendiri bagi superadmin lolos kebijakan tetapi ditolak aturan layanan dengan pesan (NonaktifkanAkunTest).
                    if ($target === 'diri' && $aktor === 'superadmin' && in_array($aksi, ['nonaktifkan', 'aktifkan', 'cabut_sa'], true)) {
                        continue;
                    }

                    // Akun nonaktif sebagai target 'diri' bagi aktor nonaktif: bukan skenario nyata (sesi mereka diputus), tetap 403 di tes lain.
                    $hasil["{$aksi}: {$aktor} -> {$target}"] = [$aksi, $aktor, $target];
                }
            }
        }

        return $hasil;
    }

    /** @return array<string, mixed> sidik akun target (nama, email, status, peran) untuk membuktikan nol efek samping */
    private function sidik(User $akun): array
    {
        $segar = $this->segarkan($akun);

        return [
            'nama' => $segar->name,
            'email' => $segar->email,
            'nonaktif' => $segar->deactivated_at?->toDateTimeString(),
            'oleh' => $segar->deactivated_by,
            'peran' => $segar->roles->pluck('name')->sort()->values()->all(),
        ];
    }

    private function peranBaruUji(User $target): string
    {
        return \App\Support\Kewenangan::tingkatAkun($target) === \App\Support\Kewenangan::TINGKAT_PESERTA ? 'instructor' : 'student';
    }

    private function diizinkan(string $aksi, string $kunciAktor, string $kunciTarget, User $target): bool
    {
        $kelas = match (true) {
            in_array($kunciTarget, ['peserta', 'tanpa_peran', 'instruktur'], true) => 'rendah',
            $kunciTarget === 'admin' => 'admin',
            $kunciTarget === 'superadmin' => 'superadmin',
            default => $kunciAktor === 'superadmin' ? 'superadmin' : 'admin',
        };

        $sel = UserPolicyTest::MATRIKS[$kunciAktor][$kelas] ?? str_repeat('-', 10);
        $y = fn (string $kemampuan) => $sel[array_search($kemampuan, UserPolicyTest::KEMAMPUAN, true)] === 'Y';

        return match ($aksi) {
            'edit' => $y('lihat'),
            'simpan_nama' => $y('ubah'),
            'simpan_peran' => $y('ubah') && $y('ke_'.$this->peranBaruUji($target)),
            'nonaktifkan' => $y('nonaktifkan'),
            'aktifkan' => $y('aktifkan'),
            'jadikan_sa' => $y('jadikan_sa'),
            'cabut_sa' => $y('cabut_sa'),
        };
    }

    #[DataProvider('kasus')]
    public function test_aksi_akun_sesuai_matriks(string $aksi, string $kunciAktor, string $kunciTarget): void
    {
        $pelaku = $this->aktorAkun($kunciAktor);
        $target = $this->targetAkun($kunciTarget, $pelaku);

        if ($aksi === 'aktifkan') {
            $target = $this->nonaktifkanLangsung($target);
        }

        // Pemuat sah: superadmin. Modal dibuka (dan formulir diisi) olehnya; aksi simpan lalu dijalankan pengguna uji.
        $komponen = Livewire::actingAs($this->superadmin)->test(UserManager::class);
        $peranBaru = $this->peranBaruUji($target);

        if (in_array($aksi, ['simpan_nama', 'simpan_peran'], true)) {
            $komponen->call('edit', $target->id);
            $aksi === 'simpan_nama' ? $komponen->set('name', 'Nama Diubah Uji') : $komponen->set('role', $peranBaru);
        }

        $diizinkan = $this->diizinkan($aksi, $kunciAktor, $kunciTarget, $target);
        $barisSebelum = $this->hitungBaris();
        $sidikSebelum = $this->sidik($target);

        $this->bertindakSebagai($pelaku);

        $status = $this->statusOf(fn () => match ($aksi) {
            'edit' => $komponen->call('edit', $target->id),
            'simpan_nama', 'simpan_peran' => $komponen->call('store'),
            'nonaktifkan' => $komponen->call('nonaktifkan', $target->id),
            'aktifkan' => $komponen->call('aktifkan', $target->id),
            'jadikan_sa' => $komponen->call('jadikanSuperadmin', $target->id),
            'cabut_sa' => $komponen->call('cabutSuperadmin', $target->id),
        });

        $sidikSesudah = $this->sidik($target);

        // Efek = PERUBAHAN dari keadaan sebelum aksi (bukan sekadar keadaan akhir yang kebetulan sama).
        $efek = match ($aksi) {
            'edit' => $status === 200 && $komponen->get('userId') === $target->id,
            'simpan_nama' => $sidikSebelum['nama'] !== 'Nama Diubah Uji' && $sidikSesudah['nama'] === 'Nama Diubah Uji',
            'simpan_peran' => $sidikSebelum['peran'] !== [$peranBaru] && $sidikSesudah['peran'] === [$peranBaru],
            'nonaktifkan' => $sidikSebelum['nonaktif'] === null && $sidikSesudah['nonaktif'] !== null,
            'aktifkan' => $sidikSebelum['nonaktif'] !== null && $sidikSesudah['nonaktif'] === null && $sidikSesudah['oleh'] === null,
            'jadikan_sa' => ! in_array('superadmin', $sidikSebelum['peran'], true) && in_array('superadmin', $sidikSesudah['peran'], true),
            'cabut_sa' => in_array('superadmin', $sidikSebelum['peran'], true) && ! in_array('superadmin', $sidikSesudah['peran'], true),
        };

        if ($diizinkan) {
            $this->assertSame(200, $status, "{$aksi}: {$kunciAktor} -> {$kunciTarget} seharusnya diizinkan");
            $this->assertTrue($efek, "{$aksi}: {$kunciAktor} -> {$kunciTarget} seharusnya berefek");

            return;
        }

        if ($aksi === 'edit' || $aksi === 'nonaktifkan' || $aksi === 'aktifkan' || $aksi === 'jadikan_sa' || $aksi === 'cabut_sa' || $aksi === 'simpan_nama') {
            $this->assertSame(403, $status, "{$aksi}: {$kunciAktor} -> {$kunciTarget} seharusnya 403");
        } else {
            // simpan_peran ditolak: 403 bila ubah data sendiri tidak diizinkan.
            $this->assertContains($status, [200, 403]);
        }

        $this->assertFalse($efek, "{$aksi}: {$kunciAktor} -> {$kunciTarget} yang ditolak tidak boleh berefek");
        $this->assertSame($sidikSebelum, $sidikSesudah, "{$aksi}: sidik akun target tidak boleh berubah");
        $this->assertSame($barisSebelum, $this->hitungBaris(), "{$aksi}: tidak ada baris tabel mana pun yang berubah");
    }

    // ------------------------------------------------------------------ pembuatan akun (store tanpa userId)

    /** @return array<string, array{0: string, 1: string}> */
    public static function pembuatan(): array
    {
        $hasil = [];

        foreach (['tamu', 'peserta', 'instruktur', 'admin', 'superadmin', 'admin_nonaktif', 'superadmin_nonaktif'] as $aktor) {
            foreach (['student', 'instructor', 'admin'] as $peran) {
                $hasil["{$aktor} membuat {$peran}"] = [$aktor, $peran];
            }
        }

        return $hasil;
    }

    #[DataProvider('pembuatan')]
    public function test_pembuatan_akun_per_peran_sesuai_matriks(string $kunciAktor, string $peran): void
    {
        $pelaku = $this->aktorAkun($kunciAktor);
        $diizinkan = ($kunciAktor === 'superadmin') || ($kunciAktor === 'admin' && $peran !== 'admin');

        // Pemuat sah: superadmin menyiapkan formulir kosong; pengguna uji mengisi (payload) dan menyimpan.
        $komponen = Livewire::actingAs($this->superadmin)->test(UserManager::class)->call('create')
            ->set('name', 'Akun Baru Uji')->set('email', 'baru-uji@example.test')
            ->set('password', 'Sandi-Uji-12345')->set('password_confirmation', 'Sandi-Uji-12345')->set('role', $peran);

        $sebelum = $this->hitungBaris();
        $this->bertindakSebagai($pelaku);

        $status = $this->statusOf(fn () => $komponen->call('store'));
        $dibuat = User::where('email', 'baru-uji@example.test')->first();

        if ($diizinkan) {
            $this->assertSame(200, $status);
            $this->assertNotNull($dibuat, "{$kunciAktor} seharusnya bisa membuat akun {$peran}");
            $this->assertSame([$peran], $this->peranTersimpan($dibuat));

            return;
        }

        // Admin yang memalsukan peran admin: lolos penjaga kelas, ditolak VALIDASI (200, tanpa efek). Yang lain 403.
        $this->assertContains($status, $kunciAktor === 'admin' ? [200, 403] : [403]);
        $this->assertNull($dibuat, "{$kunciAktor} tidak boleh membuat akun {$peran}");
        $this->assertSame($sebelum, $this->hitungBaris());
    }

    // ------------------------------------------------------------------ pemegang snapshot di SETIAP permintaan

    public function test_pemegang_snapshot_ditolak_di_setiap_aksi_bukan_hanya_saat_halaman_dimuat(): void
    {
        $snapshot = $this->snapshotDariHalaman($this->superadmin, 'admin.users.index', [], 'admin.user-manager');
        $sebelum = $this->hitungBaris();

        foreach ([$this->peserta, $this->lain, $this->pemilik, $this->adminNonaktif, $this->superadminNonaktif, null] as $pengguna) {
            foreach ([
                ['nonaktifkan', [$this->peserta->id]],
                ['aktifkan', [$this->peserta->id]],
                ['jadikanSuperadmin', [$this->adminLain->id]],
                ['cabutSuperadmin', [$this->superadminLain->id]],
                ['edit', [$this->peserta->id]],
                ['store', []],
                ['create', []],
                ['delete', [$this->peserta->id]],
                ['$refresh', []],
            ] as [$metode, $parameter]) {
                $respons = $this->kirimLivewire($pengguna, $snapshot, $metode, $parameter);

                // Tamu: middleware persisten `auth` Livewire menjawab 401 (belum masuk). Akun NONAKTIF: middleware TolakAkunNonaktif memutus
                // sesinya dan menjawab jawaban Livewire berisi efek redirect ke halaman masuk (AkunNonaktifLoginTest); tidak ada aksi berjalan.
                // Yang masuk tetapi tak berwenang: 403.
                if ($pengguna === null) {
                    $respons->assertUnauthorized();
                } elseif ($pengguna->deactivated_at !== null) {
                    $respons->assertOk();
                    $this->assertSame(route('login'), $respons->json('components.0.effects.redirect'));
                } else {
                    $respons->assertForbidden();
                }
            }
        }

        $this->assertSame($sebelum, $this->hitungBaris());
        $this->assertNull($this->peserta->fresh()->deactivated_at);
        $this->assertFalse($this->segarkan($this->adminLain)->roles->contains('name', 'superadmin'));
        $this->assertTrue($this->segarkan($this->superadminLain)->roles->contains('name', 'superadmin'));
    }

    public function test_admin_pemegang_snapshot_superadmin_tidak_bisa_menyentuh_akun_admin_atau_superadmin(): void
    {
        $snapshot = $this->snapshotDariHalaman($this->superadmin, 'admin.users.index', [], 'admin.user-manager');
        $sebelum = $this->hitungBaris();

        foreach ([
            ['nonaktifkan', [$this->adminLain->id]],
            ['nonaktifkan', [$this->superadminLain->id]],
            ['aktifkan', [$this->adminNonaktif->id]],
            ['jadikanSuperadmin', [$this->adminLain->id]],
            ['cabutSuperadmin', [$this->superadminLain->id]],
            ['edit', [$this->adminLain->id]],
            ['edit', [$this->superadminLain->id]],
        ] as [$metode, $parameter]) {
            // Replay HTTP NYATA /livewire/update oleh admin biasa.
            $this->kirimLivewire($this->admin, $snapshot, $metode, $parameter)->assertForbidden();
        }

        $this->assertSame($sebelum, $this->hitungBaris());
        $this->assertNull($this->segarkan($this->adminLain)->deactivated_at);
        $this->assertNull($this->segarkan($this->superadminLain)->deactivated_at);
    }

    public function test_replay_http_nyata_oleh_superadmin_sah_berhasil_dan_oleh_admin_atas_peserta_berhasil(): void
    {
        $snapshot = $this->snapshotDariHalaman($this->superadmin, 'admin.users.index', [], 'admin.user-manager');

        $this->kirimLivewire($this->admin, $snapshot, 'nonaktifkan', [$this->peserta->id])->assertOk();
        $this->assertNotNull($this->peserta->fresh()->deactivated_at);
        $this->assertSame($this->admin->id, (int) $this->peserta->fresh()->deactivated_by);

        $this->kirimLivewire($this->superadmin, $snapshot, 'nonaktifkan', [$this->adminLain->id])->assertOk();
        $this->assertNotNull($this->adminLain->fresh()->deactivated_at);
    }
}
