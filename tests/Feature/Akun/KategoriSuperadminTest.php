<?php

namespace Tests\Feature\Akun;

use Tests\Feature\Kewenangan\KategoriAdminSajaTest;

/**
 * L-13b: seluruh `KategoriAdminSajaTest` (L-13a, tidak diubah) dijalankan ulang dengan aktor `admin` = SUPERADMIN. Superadmin selalu juga memegang
 * peran admin, jadi semua baris non-akun matriks harus berperilaku sama persis dengan admin.
 */
class KategoriSuperadminTest extends KategoriAdminSajaTest
{
    use AdminSebagaiSuperadmin;
}
