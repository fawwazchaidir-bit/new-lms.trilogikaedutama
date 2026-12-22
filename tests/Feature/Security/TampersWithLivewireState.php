<?php

namespace Tests\Feature\Security;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Peniru browser jahat untuk tes keamanan komponen Livewire admin: properti publik bisa diubah klien lewat
 * payload /livewire/update tanpa melewati tombol atau formulir mana pun.
 */
trait TampersWithLivewireState
{
    /**
     * Ubah properti publik seperti yang bisa dilakukan klien. Mengembalikan true bila perubahan diterima komponen,
     * false bila komponen menolaknya karena properti itu #[Locked] (itulah pertahanan lapis pertama).
     */
    protected function tamper(Testable $component, string $property, mixed $value): bool
    {
        try {
            $component->set($property, $value);

            return true;
        } catch (CannotUpdateLockedPropertyException) {
            return false;
        }
    }

    /**
     * Status HTTP yang akan diterima klien dari sebuah panggilan komponen. Closure harus mengembalikan hasil call()
     * (komponen uji). abort(403) di Livewire uji tidak dilempar ulang melainkan dijadikan respons, jadi statusnya dibaca
     * dari respons terakhir; ModelNotFoundException dilempar ulang (404 untuk klien); galat lain (TypeError, QueryException,
     * dsb.) berarti 500.
     */
    protected function statusOf(\Closure $call): int
    {
        try {
            $hasil = $call();
        } catch (ModelNotFoundException) {
            return 404;
        } catch (HttpExceptionInterface $e) {
            return $e->getStatusCode();
        } catch (\Throwable) {
            return 500;
        }

        return $hasil instanceof Testable
            ? (fn () => $this->lastState->getResponse()->getStatusCode())->call($hasil)
            : 200;
    }
}
