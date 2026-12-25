<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * L-13b: peran `superadmin` (guard web), lewat migrasi data supaya ada di produksi (bukan hanya seeder).
 *
 * Idempoten (firstOrCreate) dan BERSYARAT: peran dibuat hanya bila tabel `roles` sudah berisi, yaitu instalasi yang sudah berjalan
 * seperti produksi (peran admin, instructor, student dibuat RoleMigrationSeeder). Instalasi baru (tabel roles masih kosong)
 * memperoleh peran dari DatabaseSeeder, atau dari App\Services\PengelolaAkun / perintah `pengguna:jadikan-superadmin` yang memakai
 * findOrCreate. Alasan syarat: PenjagaSeedProduksiTest mengunci bahwa migrasi tidak membuat satu pun peran pada basis data kosong
 * (usulan N15 di docs/paket-e/USULAN-KEPUTUSAN-L13.md; cara membalik tertulis di sana).
 *
 * Migrasi ini TIDAK memberi peran kepada siapa pun. Superadmin pertama hanya ditetapkan lewat `php artisan pengguna:jadikan-superadmin`.
 * Superadmin selalu juga memegang peran `admin` (dijaga App\Services\PengelolaAkun).
 *
 * down(): melepas peran dari semua pemegangnya lalu menghapus baris peran. Pemegangnya TETAP `admin` (peran itu tidak disentuh).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('roles')->exists()) {
            Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        $id = DB::table('roles')->where('name', 'superadmin')->where('guard_name', 'web')->value('id');

        if ($id !== null) {
            DB::table('model_has_roles')->where('role_id', $id)->delete();
            DB::table('role_has_permissions')->where('role_id', $id)->delete();
            DB::table('roles')->where('id', $id)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
