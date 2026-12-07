<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Galat checkout yang pesannya AMAN ditampilkan ke pembeli (mis. "Kode promo sudah kadaluarsa.").
 *
 * Exception lain (QueryException, galat SDK Midtrans, dll.) memuat SQL, binding, atau isi respons gateway
 * dan tidak boleh diteruskan ke browser; controller mencatatnya ke log dan menampilkan pesan umum.
 */
class CheckoutException extends RuntimeException
{
}
