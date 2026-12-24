<?php

namespace Tests\Feature\Akun;

use Tests\Feature\Kewenangan\CoursePolicyTest;

/**
 * L-13b: seluruh `CoursePolicyTest` (L-13a, tidak diubah) dijalankan ulang dengan aktor `admin` = SUPERADMIN. Superadmin selalu juga memegang
 * peran admin, jadi semua baris non-akun matriks harus berperilaku sama persis dengan admin.
 */
class CoursePolicySuperadminTest extends CoursePolicyTest
{
    use AdminSebagaiSuperadmin;
}
