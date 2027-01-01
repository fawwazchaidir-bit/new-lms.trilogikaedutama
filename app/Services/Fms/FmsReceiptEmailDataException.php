<?php

namespace App\Services\Fms;

use RuntimeException;

/**
 * L-8 email: data transaksi tidak dapat disusun menjadi email (pengguna, kelas, atau alamat hilang atau rusak). Pesan = KODE saja
 * (FmsReceiptEmailCodes), tidak pernah nama, email, atau judul.
 */
final class FmsReceiptEmailDataException extends RuntimeException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
