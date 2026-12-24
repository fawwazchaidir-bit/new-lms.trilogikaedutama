<?php

namespace App\Livewire\Admin\Concerns;

use App\Support\Kewenangan;

/**
 * Middleware `role:admin` pada route hanya berjalan saat halaman dimuat. Request lanjutan
 * Livewire (/livewire/update) tidak melewatinya, jadi komponen admin-only juga harus mengecek
 * sendiri. Hook `boot{NamaTrait}` pada trait Livewire 3 berjalan di setiap request
 * (muat awal maupun update), sehingga satu `use RequiresAdmin;` sudah cukup.
 *
 * L-13a: pemeriksaan peran lewat Kewenangan::admin() (satu sumber kewenangan), bukan hasRole langsung.
 * Tiga penjaga komponen admin: RequiresAdmin (khusus admin), MewajibkanGate (satu Gate tanpa model), dan
 * MengotorisasiKursus (Gate berargumen Course). Setiap komponen di App\Livewire\Admin wajib memakai salah satunya
 * (dikunci PenjagaStrukturKewenanganTest).
 */
trait RequiresAdmin
{
    public function bootRequiresAdmin(): void
    {
        abort_unless(Kewenangan::admin(auth()->user()), 403);
    }
}
