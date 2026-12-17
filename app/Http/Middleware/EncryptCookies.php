<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as BaseEncryptCookies;
use Illuminate\Support\Str;

/**
 * Paket E (audit E3-1): EncryptCookies bawaan hanya mengenal nama cookie persis (tanpa wildcard), sedangkan GA4 memasang
 * `_ga_<ID-STREAM>` (nama bergantung pada Measurement ID). Cookie pihak ketiga yang dipasang JavaScript tidak terenkripsi
 * Laravel, jadi tanpa pengecualian ini ia dibuang saat didekripsi dan server tidak bisa membaca session_id GA4.
 * Daftar nama persis tetap dari bootstrap/app.php (encryptCookies(except: [...])).
 */
class EncryptCookies extends BaseEncryptCookies
{
    public function isDisabled($name)
    {
        return parent::isDisabled($name) || Str::startsWith((string) $name, '_ga_');
    }
}
