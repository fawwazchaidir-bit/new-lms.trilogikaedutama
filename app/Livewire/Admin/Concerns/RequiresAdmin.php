<?php

namespace App\Livewire\Admin\Concerns;

/**
 * Middleware `role:admin` pada route hanya berjalan saat halaman dimuat. Request lanjutan
 * Livewire (/livewire/update) tidak melewatinya, jadi komponen admin-only juga harus mengecek
 * sendiri. Hook `boot{NamaTrait}` pada trait Livewire 3 berjalan di setiap request
 * (muat awal maupun update), sehingga satu `use RequiresAdmin;` sudah cukup.
 */
trait RequiresAdmin
{
    public function bootRequiresAdmin(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }
}
