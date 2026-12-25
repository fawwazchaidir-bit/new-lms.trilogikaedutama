<?php

namespace App\Livewire\Admin\Concerns;

use Illuminate\Support\Facades\Gate;

/**
 * L-13a: penjaga komponen Livewire admin yang cukup dijaga SATU Gate tanpa model (mis. `kategori.kelola`, `panel.masuk`).
 * Pola sama dengan RequiresAdmin: hook `boot{NamaTrait}` berjalan di SETIAP permintaan, termasuk muat awal tanpa rute dan
 * /livewire/update dari pemegang snapshot orang lain. Pengguna yang tidak berwenang mendapat 403 sebelum aksi apa pun berjalan.
 *
 * Komponen mendefinisikan `gateWajib()` yang mengembalikan nama Gate dari App\Support\Kewenangan. Tidak untuk Gate yang
 * butuh model (kursus): gunakan MengotorisasiKursus.
 */
trait MewajibkanGate
{
    /** Nama Gate yang wajib lolos di setiap permintaan. */
    abstract protected function gateWajib(): string;

    public function bootMewajibkanGate(): void
    {
        Gate::authorize($this->gateWajib());
    }
}
