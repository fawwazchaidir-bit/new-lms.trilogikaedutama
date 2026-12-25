<?php

namespace Tests\Feature\Akun;

use App\Models\User;
use App\Services\PengelolaAkun;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Kewenangan\BangunDataKewenangan;

/**
 * L-13b: pembantu tes akun. Menambah aktor dan target bagi pembantu L-13a (BangunDataKewenangan: peserta, pemilik, lain, admin, kursus):
 *
 *  - $superadmin, $superadminLain: superadmin aktif, dijadikan LEWAT LAYANAN (jalur konsol), jadi invarian "superadmin juga admin" diuji.
 *  - $adminLain: admin biasa kedua (target yang tidak boleh disentuh admin).
 *  - $tanpaPeran: akun tanpa peran (dihitung peserta).
 *  - $adminNonaktif, $superadminNonaktif: pelaku yang sudah dinonaktifkan (tidak berwenang apa pun).
 *
 * Kunci aktor dan target dipakai penyedia data. 'instruktur' = $lain (instruktur tanpa kursus); target 'instruktur' = $pemilik
 * (instruktur pemilik kursus: akunnya membawa kursus, jadi data berantainya terlihat bila ada yang salah).
 */
trait BangunAkun
{
    use BangunDataKewenangan;

    protected User $superadmin;

    protected User $superadminLain;

    protected User $adminLain;

    protected User $tanpaPeran;

    protected User $adminNonaktif;

    protected User $superadminNonaktif;

    /** Aktor yang dicoba pada setiap kemampuan (kunci penyedia data). */
    protected const AKTOR_AKUN = ['tamu', 'peserta', 'instruktur', 'admin', 'superadmin', 'admin_nonaktif', 'superadmin_nonaktif'];

    /** Target akun (kunci penyedia data); 'diri' = target adalah pelakunya sendiri. */
    protected const TARGET_AKUN = ['peserta', 'tanpa_peran', 'instruktur', 'admin', 'superadmin', 'diri'];

    protected function siapkanAkun(): void
    {
        $this->siapkanAktor();

        $this->adminLain = $this->makeUser('admin');
        $this->tanpaPeran = User::factory()->create();
        $this->superadmin = $this->buatSuperadmin();
        $this->superadminLain = $this->buatSuperadmin();

        $this->adminNonaktif = $this->makeUser('admin');
        $this->nonaktifkanLangsung($this->adminNonaktif);

        $this->superadminNonaktif = $this->buatSuperadmin();
        $this->nonaktifkanLangsung($this->superadminNonaktif);
    }

    /** Superadmin aktif baru, dijadikan lewat layanan (jalur konsol: tanpa Gate), jadi kedua peran terpasang. */
    protected function buatSuperadmin(array $atribut = []): User
    {
        $this->seedRoles();
        $user = User::factory()->create($atribut);

        app(PengelolaAkun::class)->jadikanSuperadmin(null, $user);

        return $this->segarkan($user);
    }

    /** Menonaktifkan LANGSUNG di basis data (tanpa aturan layanan), untuk menyiapkan keadaan. */
    protected function nonaktifkanLangsung(User $user, ?User $oleh = null): User
    {
        $user->forceFill(['deactivated_at' => now(), 'deactivated_by' => $oleh?->getKey()])->save();

        return $this->segarkan($user);
    }

    /** Muat ulang akun beserta peran segar (cache izin dibuang). */
    protected function segarkan(User $user): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return User::query()->findOrFail($user->getKey());
    }

    /** Pelaku untuk kunci penyedia data. */
    protected function aktorAkun(string $kunci): ?User
    {
        return match ($kunci) {
            'tamu' => null,
            'peserta' => $this->peserta,
            'instruktur' => $this->lain,
            'admin' => $this->admin,
            'superadmin' => $this->superadmin,
            'admin_nonaktif' => $this->adminNonaktif,
            'superadmin_nonaktif' => $this->superadminNonaktif,
        };
    }

    /** Target untuk kunci penyedia data ($aktor dipakai oleh 'diri'). */
    protected function targetAkun(string $kunci, ?User $aktor): User
    {
        return match ($kunci) {
            'peserta' => $this->peserta,
            'tanpa_peran' => $this->tanpaPeran,
            'instruktur' => $this->pemilik,
            'admin' => $this->adminLain,
            'superadmin' => $this->superadminLain,
            'diri' => $aktor ?? $this->peserta,
        };
    }

    /** Daftar nama peran tersimpan (terurut) langsung dari basis data, tanpa cache relasi. @return list<string> */
    protected function peranTersimpan(User $user): array
    {
        return $this->segarkan($user)->roles->pluck('name')->sort()->values()->all();
    }

    protected function peranSuperadminAda(): bool
    {
        return Role::query()->where('name', 'superadmin')->exists();
    }
}
