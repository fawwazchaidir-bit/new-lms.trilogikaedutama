<?php

namespace Tests\Feature\Akun;

use App\Models\User;
use App\Policies\UserPolicy;
use App\Support\Kewenangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * L-13b (instruksi L-13 butir 5.4 dan matriks bagian 2, baris akun): kemampuan atas akun lain sebagai tes berdata,
 * setiap aktor x setiap target x setiap kemampuan. Tabel MATRIKS di bawah ditulis tangan dari instruksi (bukan dihitung dari
 * kebijakan), jadi perubahan kebijakan yang menyimpang dari matriks memutus tes ini.
 *
 * Aktor: tamu, peserta, instruktur, admin, superadmin, admin nonaktif, superadmin nonaktif. Target: peserta, tanpa peran (dihitung
 * peserta), instruktur, admin, superadmin, dan diri sendiri. Yang BUKAN otorisasi (diri sendiri, superadmin terakhir) ada di
 * PengelolaAkun dan diuji di NonaktifkanAkunTest dan SuperadminPeranTest.
 */
class UserPolicyTest extends TestCase
{
    use RefreshDatabase;
    use BangunAkun;

    /** Urutan sel pada MATRIKS. */
    public const KEMAMPUAN = ['lihat', 'ubah', 'nonaktifkan', 'aktifkan', 'ke_student', 'ke_instructor', 'ke_admin', 'ke_superadmin', 'jadikan_sa', 'cabut_sa'];

    /**
     * Y = boleh, - = tidak. Kunci: kelas aktor, lalu kelas target. Aktor yang tidak tercantum (tamu, peserta, instruktur, admin
     * nonaktif, superadmin nonaktif) tidak boleh apa pun. Kelas target 'rendah' = peserta, tanpa peran, dan instruktur.
     */
    public const MATRIKS = [
        'admin' => ['rendah' => 'YYYYYY----', 'admin' => '----------', 'superadmin' => '----------'],
        'superadmin' => ['rendah' => 'YYYYYYY---', 'admin' => 'YYYYYYY-Y-', 'superadmin' => '--YY-----Y'],
    ];

    /** Membuat akun dengan peran (student, instructor, admin, superadmin), tanpa target. */
    public const BUAT = ['admin' => 'YY--', 'superadmin' => 'YYY-'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanAkun();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function kombinasi(): array
    {
        $hasil = [];

        foreach (self::AKTOR_AKUN as $aktor) {
            foreach (self::TARGET_AKUN as $target) {
                if ($aktor === 'tamu' && $target === 'diri') {
                    continue;
                }

                $hasil["{$aktor} -> {$target}"] = [$aktor, $target];
            }
        }

        return $hasil;
    }

    private function kelasTarget(string $aktor, string $target): string
    {
        return match ($target) {
            'peserta', 'tanpa_peran', 'instruktur' => 'rendah',
            'admin' => 'admin',
            'superadmin' => 'superadmin',
            'diri' => $aktor === 'superadmin' ? 'superadmin' : 'admin',
        };
    }

    private function harapan(string $aktor, string $target): string
    {
        // Pelaku diri sendiri bagi aktor yang bukan admin/superadmin aktif tidak relevan: semuanya tidak boleh.
        return self::MATRIKS[$aktor][$this->kelasTarget($aktor, $target)] ?? str_repeat('-', count(self::KEMAMPUAN));
    }

    private function izin(?User $aktor, string $kemampuan, User $target): bool
    {
        $gate = Gate::forUser($aktor);

        return match ($kemampuan) {
            'lihat' => $gate->allows('akun.lihat', $target),
            'ubah' => $gate->allows('akun.ubah', $target),
            'nonaktifkan' => $gate->allows('akun.nonaktifkan', $target),
            'aktifkan' => $gate->allows('akun.aktifkan', $target),
            'ke_student' => $gate->allows('akun.tetapkan-peran', [$target, 'student']),
            'ke_instructor' => $gate->allows('akun.tetapkan-peran', [$target, 'instructor']),
            'ke_admin' => $gate->allows('akun.tetapkan-peran', [$target, 'admin']),
            'ke_superadmin' => $gate->allows('akun.tetapkan-peran', [$target, 'superadmin']),
            'jadikan_sa' => $gate->allows('akun.jadikan-superadmin', $target),
            'cabut_sa' => $gate->allows('akun.cabut-superadmin', $target),
        };
    }

    #[DataProvider('kombinasi')]
    public function test_kemampuan_atas_akun_lain_sesuai_matriks(string $kunciAktor, string $kunciTarget): void
    {
        $aktor = $this->aktorAkun($kunciAktor);
        $target = $this->targetAkun($kunciTarget, $aktor);
        $harapan = $this->harapan($kunciAktor, $kunciTarget);

        foreach (self::KEMAMPUAN as $i => $kemampuan) {
            $this->assertSame(
                $harapan[$i] === 'Y',
                $this->izin($aktor, $kemampuan, $target),
                "{$kunciAktor} -> {$kunciTarget}: kemampuan {$kemampuan} seharusnya ".($harapan[$i] === 'Y' ? 'boleh' : 'ditolak'),
            );
        }
    }

    #[DataProvider('kombinasi')]
    public function test_metode_kebijakan_dan_gate_berbahasa_indonesia_sepakat(string $kunciAktor, string $kunciTarget): void
    {
        $aktor = $this->aktorAkun($kunciAktor);
        $target = $this->targetAkun($kunciTarget, $aktor);
        $gate = Gate::forUser($aktor);

        // Dua pintu, satu logika: $this->authorize('update', $user) dan Gate akun.ubah memanggil metode yang sama.
        foreach (['view' => 'akun.lihat', 'update' => 'akun.ubah', 'deactivate' => 'akun.nonaktifkan', 'reactivate' => 'akun.aktifkan', 'grantSuperadmin' => 'akun.jadikan-superadmin', 'revokeSuperadmin' => 'akun.cabut-superadmin'] as $metode => $nama) {
            $this->assertSame($gate->allows($nama, $target), $gate->allows($metode, $target), "{$kunciAktor} -> {$kunciTarget}: {$metode} dan {$nama} harus sama");
        }
    }

    public static function aktorSaja(): array
    {
        return array_combine(self::AKTOR_AKUN, array_map(fn ($a) => [$a], self::AKTOR_AKUN));
    }

    #[DataProvider('aktorSaja')]
    public function test_membuat_akun_dengan_peran_tertentu(string $kunciAktor): void
    {
        $aktor = $this->aktorAkun($kunciAktor);
        $harapan = self::BUAT[$kunciAktor] ?? '----';

        foreach (['student', 'instructor', 'admin', 'superadmin'] as $i => $peran) {
            $this->assertSame($harapan[$i] === 'Y', Gate::forUser($aktor)->allows('akun.buat', $peran), "{$kunciAktor} membuat {$peran}");
        }

        // Peran tak dikenal dan argumen kosong tidak pernah lolos.
        $this->assertFalse(Gate::forUser($aktor)->allows('akun.buat', 'owner'));
        $this->assertFalse(Gate::forUser($aktor)->allows('akun.buat'));
    }

    #[DataProvider('aktorSaja')]
    public function test_gate_tanpa_model_menu_admin_dan_superadmin(string $kunciAktor): void
    {
        $aktor = $this->aktorAkun($kunciAktor);
        $adaAdmin = in_array($kunciAktor, ['admin', 'superadmin'], true);

        $this->assertSame($adaAdmin, Gate::forUser($aktor)->allows('pengguna.kelola'), 'menu dan rute pengguna: admin dan superadmin aktif');
        $this->assertSame($kunciAktor === 'superadmin', Gate::forUser($aktor)->allows('admin.kelola'), 'akun admin: hanya superadmin aktif');
        $this->assertSame($kunciAktor === 'superadmin', Gate::forUser($aktor)->allows('superadmin.kelola'), 'akun superadmin: hanya superadmin aktif');
        $this->assertSame($adaAdmin, Gate::forUser($aktor)->allows('akun.buat', 'student') || Gate::forUser($aktor)->allows('akun.buat', 'instructor'));
    }

    public function test_semua_gate_akun_terdaftar_dan_peta_menunjuk_metode_yang_ada(): void
    {
        $this->assertSame(array_keys(UserPolicy::GATE), array_keys(UserPolicy::BARIS_MATRIKS));

        foreach (UserPolicy::GATE as $nama => $metode) {
            $this->assertTrue(Gate::has($nama), "Gate {$nama} terdaftar");
            $this->assertTrue(method_exists(UserPolicy::class, $metode), "UserPolicy::{$metode} untuk Gate {$nama}");
        }

        foreach (['admin.kelola', 'superadmin.kelola', 'pengguna.kelola'] as $nama) {
            $this->assertTrue(Gate::has($nama));
        }

        $this->assertInstanceOf(UserPolicy::class, Gate::getPolicyFor(User::class));
        $this->assertFalse(Gate::has('akun.hapus-sendiri'), 'Gate hapus akun mandiri dihapus: tidak ada hapus permanen (U4)');
        $this->assertTrue(Gate::has('akun.hapus'), 'L-18b (keputusan U1/U2): hapus akun KOSONG lewat panel admin; matriksnya di HapusAkunAmanTest');
    }

    // ------------------------------------------------------------------ tingkat akun dan peran

    public function test_tingkat_akun_tertinggi_menang_dan_tanpa_peran_dihitung_peserta(): void
    {
        $this->assertSame(Kewenangan::TINGKAT_PESERTA, Kewenangan::tingkatAkun($this->peserta));
        $this->assertSame(Kewenangan::TINGKAT_PESERTA, Kewenangan::tingkatAkun($this->tanpaPeran));
        $this->assertSame(Kewenangan::TINGKAT_INSTRUKTUR, Kewenangan::tingkatAkun($this->pemilik));
        $this->assertSame(Kewenangan::TINGKAT_ADMIN, Kewenangan::tingkatAkun($this->adminLain));
        $this->assertSame(Kewenangan::TINGKAT_SUPERADMIN, Kewenangan::tingkatAkun($this->superadmin));

        // Peran ganda: tertinggi menang (admin yang juga instruktur tetap tingkat admin).
        $ganda = $this->makeUser('instructor');
        $ganda->assignRole('admin');
        $this->assertSame(Kewenangan::TINGKAT_ADMIN, Kewenangan::tingkatAkun($this->segarkan($ganda)));

        $this->assertSame('student', Kewenangan::namaPeran($this->tanpaPeran));
        $this->assertSame('student', Kewenangan::namaPeran($this->peserta));
        $this->assertSame('instructor', Kewenangan::namaPeran($this->pemilik));
        $this->assertSame('admin', Kewenangan::namaPeran($this->adminLain));
        $this->assertSame('superadmin', Kewenangan::namaPeran($this->superadmin));
    }

    public function test_tingkat_akun_mengabaikan_status_nonaktif_agar_akun_admin_nonaktif_tetap_di_luar_jangkauan_admin(): void
    {
        $this->assertSame(Kewenangan::TINGKAT_ADMIN, Kewenangan::tingkatAkun($this->adminNonaktif));
        $this->assertSame(Kewenangan::TINGKAT_SUPERADMIN, Kewenangan::tingkatAkun($this->superadminNonaktif));

        // Admin biasa tidak bisa mengaktifkan atau menyentuh admin/superadmin yang sudah nonaktif.
        foreach ([$this->adminNonaktif, $this->superadminNonaktif] as $target) {
            $this->assertFalse(Gate::forUser($this->admin)->allows('akun.aktifkan', $target));
            $this->assertFalse(Gate::forUser($this->admin)->allows('akun.nonaktifkan', $target));
        }

        // Superadmin boleh mengaktifkan keduanya.
        foreach ([$this->adminNonaktif, $this->superadminNonaktif] as $target) {
            $this->assertTrue(Gate::forUser($this->superadmin)->allows('akun.aktifkan', $target));
        }
    }

    public function test_akun_nonaktif_tidak_memegang_peran_apa_pun_sebagai_pelaku(): void
    {
        foreach ([$this->adminNonaktif, $this->superadminNonaktif] as $akun) {
            $this->assertFalse(Kewenangan::admin($akun));
            $this->assertFalse(Kewenangan::stafPanel($akun));
            $this->assertFalse(Kewenangan::punyaPeran($akun, 'admin', 'superadmin', 'instructor', 'student'));
            $this->assertFalse(Kewenangan::superadmin($akun));
            $this->assertFalse(Gate::forUser($akun)->allows('panel.masuk'));
            $this->assertFalse(Gate::forUser($akun)->allows('pengguna.kelola'));
            $this->assertFalse(Gate::forUser($akun)->allows('kursus.buat'));
        }

        // Instruktur nonaktif bukan pemilik kursus (CoursePolicy mengikuti): tidak bisa mengelola kursusnya.
        $this->nonaktifkanLangsung($this->pemilik);
        $this->assertFalse(Kewenangan::pemilikKursus($this->segarkan($this->pemilik), $this->kursus));
        $this->assertFalse(Gate::forUser($this->segarkan($this->pemilik))->allows('kursus.kelola-isi', $this->kursus));
    }

    public function test_superadmin_gagal_tutup_bila_data_menyimpang(): void
    {
        // Peran superadmin tanpa peran admin: bukan superadmin (dan bukan admin), jadi tidak lolos apa pun.
        $menyimpang = User::factory()->create();
        Role::findOrCreate('superadmin', 'web');
        $menyimpang->assignRole('superadmin');
        $menyimpang = $this->segarkan($menyimpang);

        $this->assertFalse(Kewenangan::superadmin($menyimpang));
        $this->assertFalse(Kewenangan::admin($menyimpang));
        $this->assertFalse(Gate::forUser($menyimpang)->allows('admin.kelola'));
        $this->assertFalse(Gate::forUser($menyimpang)->allows('akun.jadikan-superadmin', $this->adminLain));

        // Sebagai TARGET ia tetap bertingkat superadmin (tidak diturunkan): admin biasa tidak bisa menyentuhnya.
        $this->assertSame(Kewenangan::TINGKAT_SUPERADMIN, Kewenangan::tingkatAkun($menyimpang));
        $this->assertFalse(Gate::forUser($this->admin)->allows('akun.nonaktifkan', $menyimpang));
    }

    public function test_tamu_tidak_lolos_gate_akun_mana_pun(): void
    {
        foreach (array_keys(UserPolicy::GATE) as $nama) {
            $this->assertFalse(Gate::forUser(null)->allows($nama, [$this->peserta, 'student']), "tamu: {$nama}");
        }

        $this->assertFalse(Kewenangan::superadmin(null));
        $this->assertFalse(Kewenangan::admin(null));
    }
}
