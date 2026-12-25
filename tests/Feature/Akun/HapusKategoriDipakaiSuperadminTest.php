<?php

namespace Tests\Feature\Akun;

use Tests\Feature\Kewenangan\HapusKategoriDipakaiTest;

/**
 * L-13b: seluruh `HapusKategoriDipakaiTest` (N6) dijalankan ulang dengan aktor `admin` = SUPERADMIN. Superadmin selalu juga memegang peran
 * admin, jadi penolakan hapus kategori yang masih dipakai kursus harus berperilaku sama persis dengan admin.
 */
class HapusKategoriDipakaiSuperadminTest extends HapusKategoriDipakaiTest
{
    use AdminSebagaiSuperadmin;
}
