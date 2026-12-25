<?php

namespace Tests\Feature\Akun;

use App\Services\PengelolaAkun;
use App\Support\Kewenangan;
use Spatie\Permission\PermissionRegistrar;

/**
 * L-13b (instruksi butir 5.1, kolom Superadmin matriks): "superadmin sama dengan admin di semua baris non-akun". Kelas uji L-13a ditulis
 * untuk aktor `admin` dan TIDAK diubah; subkelasnya memakai trait ini sehingga aktor `admin` di seluruh tes warisan itu adalah SUPERADMIN
 * (dua peran tersimpan, dijadikan lewat layanan seperti perintah artisan). Seluruh tes warisan berjalan ulang tanpa menyalin satu baris pun.
 */
trait AdminSebagaiSuperadmin
{
    protected function setUp(): void
    {
        parent::setUp();

        app(PengelolaAkun::class)->jadikanSuperadmin(null, $this->admin);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = $this->admin->fresh();
    }

    public function test_aktor_admin_di_kelas_ini_adalah_superadmin_dengan_dua_peran(): void
    {
        $this->assertTrue(Kewenangan::superadmin($this->admin));
        $this->assertTrue(Kewenangan::admin($this->admin));
        $this->assertEqualsCanonicalizing(['admin', 'superadmin'], $this->admin->roles->pluck('name')->all());
    }
}
