<?php

namespace Tests\Feature\Akun;

use Tests\Feature\Kewenangan\PenguatanMutasiKewenanganTest;

/**
 * L-13b: seluruh `PenguatanMutasiKewenanganTest` (L-13a, tidak diubah) dijalankan ulang dengan aktor `admin` = SUPERADMIN. Superadmin selalu juga memegang
 * peran admin, jadi semua baris non-akun matriks harus berperilaku sama persis dengan admin.
 */
class PenguatanMutasiSuperadminTest extends PenguatanMutasiKewenanganTest
{
    use AdminSebagaiSuperadmin;
}
